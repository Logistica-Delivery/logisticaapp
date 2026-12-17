<?php

namespace App\Services\Orders;

use App\Enums\Activity;
use App\Enums\FeePayer;
use App\Enums\OrderEventType;
use App\Enums\OrderStatus;
use App\Enums\ReturnCause;
use App\Enums\ShipmentType;
use App\Exceptions\BusinessRuleException;
use App\Models\Company;
use App\Models\Hub;
use App\Models\IncidentReason;
use App\Models\Merchant;
use App\Models\Order;
use App\Models\OrderProposal;
use App\Models\Product;
use App\Models\Recipient;
use App\Models\User;
use App\Models\Zone;
use App\Notifications\OrderAlert;
use App\Services\Assignment\AutoAssigner;
use App\Services\Departments\Departments;
use App\Services\Destinations\Destinations;
use App\Services\Finance\ClientSpace;
use App\Services\Pricing\ClientPricing;
use App\Services\Pricing\PricingService;
use App\Services\Stock\StockKeeper;
use App\Support\PhoneNumber;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Création et modification des courses. Le prix est toujours calculé ici,
 * côté serveur, puis figé sur la course.
 */
class OrderService
{
    private const PICKUP_FIELDS = [
        'pickup_zone_id', 'pickup_address', 'pickup_landmark', 'pickup_contact_name', 'pickup_phone', 'pickup_lat', 'pickup_lng',
    ];

    private const DELIVERY_FIELDS = [
        'recipient_name', 'recipient_phone', 'recipient_phone2', 'delivery_zone_id', 'delivery_address',
        'delivery_landmark', 'delivery_lat', 'delivery_lng', 'delivery_scheduled_date', 'delivery_time_slot',
    ];

    private const PACKAGE_FIELDS = [
        'merchant_reference', 'description', 'package_size', 'weight_kg', 'is_fragile', 'is_express', 'merchant_note',
        // Clients sous formule (distribution, MAD) : type d'envoi et délai
        'shipment_type', 'shipment_quantity', 'pli_kind', 'declared_value', 'delivery_delay',
        // Envois remis ensemble : détail (MAD, une course) ou courses de la même saisie (distribution)
        'shipment_contents', 'shipment_group',
        // Distribution, MAD : décharge à faire signer et à rendre au client (sans supplément)
        'requires_discharge', 'discharge_note',
    ];

    private const MONEY_FIELDS = ['items_amount', 'fee_payer'];

    // Départ, demandeur, courrier interne, destination de l'annuaire : avant le ramassage
    private const LINK_FIELDS = ['department_id', 'from_headquarters', 'requested_by', 'to_department_id', 'to_headquarters', 'destination_id'];

    // Client et activité : avant le ramassage, avec l'autorisation « Changer le client ou l'activité »
    public const SENSITIVE_FIELDS = ['merchant_id', 'activity'];

    public function __construct(
        private readonly PricingService $pricing,
        private readonly ClientPricing $clientPricing,
        private readonly OrderJournal $journal,
        private readonly StockKeeper $stock,
        private readonly PickupGroups $pickups,
        private readonly DeliveryDay $deliveryDay,
        private readonly AutoAssigner $autoAssigner,
        private readonly Departments $departments,
        private readonly Destinations $destinations,
    ) {}

    /**
     * Saisie avec plusieurs types d'envoi remis ensemble (shipment_contents : chèques, plis, colis) : une seule
     * course, qui garde le détail des envois. Distribution : chaque type est facturé avec sa règle (une ligne de
     * facturation par type, ClientPricing) ; MAD : facturation à la course, inchangée. E-commerce : une course
     * ordinaire.
     *
     * @param  array<string, mixed>  $data  données validées (StoreOrderRequest)
     * @return list<Order> la course créée (liste d'un élément)
     */
    public function createShipments(User $actor, Merchant $merchant, array $data, string $source = 'dashboard'): array
    {
        $contents = self::contents($data['shipment_contents'] ?? null);
        unset($data['shipment_contents'], $data['shipment_group']);
        if ($contents === [] || $this->activity($actor, $merchant, $data['activity'] ?? null) === Activity::Ecommerce) {
            return [$this->create($actor, $merchant, $data, $source)];
        }
        [$first] = $contents;

        return [$this->create($actor, $merchant, [
            ...$data,
            'shipment_type' => $first['type'],
            'shipment_quantity' => $first['quantity'],
            'shipment_contents' => count($contents) > 1 ? $contents : null,
        ], $source)];
    }

    /**
     * Envois remis ensemble, dans l'ordre chèque, pli, colis, avec leur nombre (plusieurs colis : facturés comme
     * un seul, sur leur poids total).
     *
     * @return list<array{type: string, quantity: int}>
     */
    public static function contents(mixed $lines): array
    {
        $byType = [];
        foreach (is_array($lines) ? $lines : [] as $line) {
            $type = ShipmentType::tryFrom((string) ($line['type'] ?? ''));
            if ($type !== null) {
                $byType[$type->value] = min(10000, max(1, (int) ($line['quantity'] ?? 1)));
            }
        }
        $ordered = [];
        foreach ([ShipmentType::Cheque, ShipmentType::Pli, ShipmentType::Colis] as $type) {
            if (isset($byType[$type->value])) {
                $ordered[] = ['type' => $type->value, 'quantity' => $byType[$type->value]];
            }
        }

        return $ordered;
    }

    /**
     * @param  array<string, mixed>  $data  données validées (StoreOrderRequest)
     */
    public function create(User $actor, Merchant $merchant, array $data, string $source = 'dashboard'): Order
    {
        if (! $merchant->isActive()) {
            throw new BusinessRuleException('Ce compte marchand est suspendu.', 'merchant_id');
        }

        $activity = $this->activity($actor, $merchant, $data['activity'] ?? null);

        return DB::transaction(function () use ($actor, $merchant, $data, $source, $activity) {
            $company = $merchant->company;
            $hub = $this->hub($merchant, $data['pickup_hub_id'] ?? null);
            $items = $this->items($merchant, $data['items'] ?? [], $hub);

            // Commande préparée à l'entrepôt : le livreur part de l'entrepôt
            if ($hub) {
                $data = [
                    ...$data,
                    'pickup_zone_id' => $hub->zone_id,
                    'pickup_address' => $hub->address,
                    'pickup_landmark' => $hub->landmark,
                    'pickup_contact_name' => $hub->name,
                    'pickup_phone' => $hub->phone,
                    'pickup_lat' => null,
                    'pickup_lng' => null,
                ];
            }

            // Départements du client : qui envoie, adresse d'un autre site, courrier interne
            $data = $this->departments->prepare($actor, $merchant, $activity, $data);
            // Annuaire des destinations : la destination choisie remplit la fiche
            $data = $this->destinations->prepare($merchant, $activity->value, $data);

            // Détail des envois : course de distribution ou de MAD qui en contient de plusieurs types (createShipments)
            $contents = self::contents($data['shipment_contents'] ?? null);
            $data['shipment_contents'] = $activity !== Activity::Ecommerce && count($contents) > 1 ? $contents : null;

            // Distribution et MAD : rien à encaisser auprès du destinataire, la course passe sur la facture du mois
            if ($activity !== Activity::Ecommerce) {
                $this->assertNoCollection($activity, $data);
                $data['items_amount'] = 0;
                $data['fee_payer'] = FeePayer::Merchant->value;
            }

            // Montant et contenu déduits des articles quand ils ne sont pas indiqués
            if ($items !== []) {
                $data['items_amount'] ??= array_sum(array_map(fn ($i) => $i['quantity'] * $i['unit_price'], $items));
                $data['description'] = filled($data['description'] ?? null)
                    ? $data['description']
                    : implode(', ', array_map(fn ($i) => "{$i['quantity']} × {$i['label']}", $items));
            }

            // Adresse de ramassage du client par défaut
            if ($hub === null) {
                $data['pickup_zone_id'] ??= $merchant->pickup_zone_id;
                $data['pickup_address'] ??= $merchant->pickup_address;
                $data['pickup_contact_name'] ??= $merchant->contact_name ?? $merchant->business_name;
                $data['pickup_phone'] ??= $merchant->phone;
                // Repère et position GPS du client : seulement quand la course part de son adresse habituelle
                $usual = (int) $data['pickup_zone_id'] === (int) $merchant->pickup_zone_id
                    && trim((string) $data['pickup_address']) === trim((string) $merchant->pickup_address);
                if ($usual) {
                    $data['pickup_landmark'] ??= $merchant->pickup_landmark;
                    $data['pickup_lat'] ??= $merchant->pickup_lat;
                    $data['pickup_lng'] ??= $merchant->pickup_lng;
                }
            }

            if ($data['pickup_zone_id'] === null) {
                throw new BusinessRuleException('Indiquez la zone de ramassage.', 'pickup_zone_id');
            }
            // Zones et tarifs : commune où l'entreprise livre sans y collecter
            if ($hub === null && ($pickup = Zone::forCompany($merchant->company_id)->with('parent')->find($data['pickup_zone_id'])) && ! $pickup->acceptsPickup()) {
                throw new BusinessRuleException("Nous ne collectons pas à {$pickup->name}.", 'pickup_zone_id');
            }

            $feePayer = FeePayer::tryFrom($data['fee_payer'] ?? '') ?? $merchant->default_fee_payer;
            $itemsAmount = (int) ($data['items_amount'] ?? 0);
            $pricing = $this->price($merchant, $activity, $data);

            $order = new Order([
                ...Arr::only($data, [...self::PICKUP_FIELDS, ...self::DELIVERY_FIELDS, ...self::PACKAGE_FIELDS]),
                'company_id' => $merchant->company_id,
                'merchant_id' => $merchant->id,
                'source' => $source,
                'activity' => $activity,
                // L'application qui envoie la course prévient elle-même l'équipe du client
                'merchant_alerts_muted' => ($data['notify_merchant'] ?? true) === false,
                'created_by' => $actor->id,
                'pickup_hub_id' => $hub?->id,
                'department_id' => $data['department_id'] ?? null,
                'to_department_id' => $data['to_department_id'] ?? null,
                'requested_by' => $data['requested_by'] ?? null,
                'destination_id' => $data['destination_id'] ?? null,
                'fee_payer' => $feePayer,
                'items_amount' => $itemsAmount,
                'max_attempts' => $company->default_max_attempts,
                ...$pricing,
                // Délai interne de distribution (équipe) : du contrat, sinon de l'activité
                'internal_due_at' => app(InternalDelays::class)->dueAt($company, $activity, $pricing['billing_plan_id'] ?? null, now()),
            ]);
            $order->cod_amount = Order::computeCodAmount($itemsAmount, $order->totalFees(), $feePayer);
            $this->departments->assertQuota($actor, $order);
            // Courrier interne (département ou siège) : il n'entre pas dans le carnet des destinataires
            $order->recipient_id = empty($data['to_department_id']) && empty($data['to_headquarters']) ? $this->rememberRecipient($merchant, $data)->id : null;
            $order->save();
            // L'annuaire apprend de la course (destination reliée, corrigée ou ajoutée)
            if (empty($data['to_headquarters'])) {
                $this->destinations->learn($order, $actor);
            }

            $location = $items !== [] ? $this->stock->location($merchant, $hub) : null;
            foreach ($items as $item) {
                $orderItem = $order->items()->create([
                    'product_id' => $item['product']?->id,
                    'stock_location_id' => $item['product'] ? $location->id : null,
                    'label' => $item['label'],
                    'quantity' => $item['quantity'],
                    'unit_price' => $item['unit_price'],
                ]);

                if ($item['product']) {
                    $this->stock->reserve($order, $orderItem->setRelation('product', $item['product'])->setRelation('location', $location), $actor);
                }
            }

            $this->journal->record($order, $actor, OrderEventType::Created, [
                'to_status' => OrderStatus::Pending,
                'meta' => ['source' => $source],
            ]);

            // Règles de validation : journée fermée (heure limite ou dispatch) → livraison au prochain jour,
            // sauf si l'administrateur ou le dispatch a confirmé la livraison aujourd'hui
            $postponed = null;
            if (! empty($data['deliver_today_anyway']) && $this->deliveryDay->canForceToday($actor)) {
                if ($kept = $this->deliveryDay->keepToday($order, $company)) {
                    $this->journal->record($order, $actor, OrderEventType::Note, ['note' => "Prévue aujourd'hui malgré la fermeture ({$kept})"]);
                }
            } else {
                $postponed = $this->deliveryDay->postponeIfClosed($order, $company);
            }

            // Demande d'un agent : d'abord l'accord du chef de son service, puis la validation habituelle
            if ($this->departments->needsApproval($actor, $order)) {
                $order->forceFill(['approval_requested_at' => now()])->save();
                $this->journal->record($order, $actor, OrderEventType::Note, ['note' => 'En attente de validation par le chef de service']);
                $waiting = $order;
                DB::afterCommit(fn () => $this->departments->askApproval($waiting));
            } elseif ($company->validatesAutomatically()) {
                $order = $this->autoValidate($order, $postponed);
            }

            // Forfait du client bientôt épuisé : alerte à 80 % puis à 100 %
            $created = $order;
            DB::afterCommit(fn () => app(ClientSpace::class)->afterOrder($created));
            DB::afterCommit(fn () => $this->departments->afterOrder($created));

            return $order;
        });
    }

    /**
     * Validation automatique (réglage de l'entreprise) : course validée, livreur déjà prévu chez ce client ou planning.
     */
    public function autoValidate(Order $order, ?string $postponed = null): Order
    {
        $order->forceFill(['status' => OrderStatus::Confirmed, 'confirmed_at' => now()])->save();
        $this->journal->record($order, null, OrderEventType::StatusChanged, [
            'from_status' => OrderStatus::Pending,
            'to_status' => OrderStatus::Confirmed,
            'note' => $postponed
                ? "Validation automatique · livraison le {$order->delivery_scheduled_date->format('d/m')} ({$postponed})"
                : 'Validation automatique',
            // « auto » : le client reçoit « course reçue et validée »
            'meta' => ['auto' => true, ...($postponed ? ['postponed' => $postponed] : [])],
        ]);

        // Livreur déjà prévu chez ce client : le colis lui est ajouté ; sinon le planning des livreurs
        if ($this->pickups->attachToRunningPickup($order) || $this->autoAssigner->pickup($order)) {
            $order = $order->fresh();
        }

        return $order;
    }

    /**
     * Le chef de service (ou le gérant du client) valide ou refuse la demande d'un agent.
     */
    public function decideApproval(User $actor, Order $order, bool $approve, ?string $reason = null): Order
    {
        if (! $order->awaitingApproval()) {
            throw new BusinessRuleException('Cette course n\'attend pas de validation.');
        }
        if (! $this->departments->canApprove($actor, $order)) {
            throw new AuthorizationException('Seul le chef de ce service ou le gérant valide cette demande.');
        }

        if (! $approve) {
            return app(OrderWorkflow::class)->transition($actor, $order, OrderStatus::Cancelled, [
                'note' => 'Refusée par le chef de service'.($reason ? " : {$reason}" : ''),
            ]);
        }

        return DB::transaction(function () use ($actor, $order) {
            $order->forceFill(['approved_at' => now(), 'approved_by' => $actor->id])->save();
            $this->journal->record($order, $actor, OrderEventType::Note, ['note' => 'Validée par le chef de service']);
            $company = Company::query()->find($order->company_id);
            if ($company?->validatesAutomatically()) {
                $postponed = $this->deliveryDay->postponeIfClosed($order, $company);
                $order = $this->autoValidate($order, $postponed);
            }

            return $order->fresh();
        });
    }

    /**
     * Modifie une course. Les champs modifiables dépendent de l'avancement :
     * ramassage avant récupération, livraison tant que le colis n'est pas en chemin.
     *
     * @param  array<string, mixed>  $data  données validées (UpdateOrderRequest)
     */
    /**
     * Ce qui se modifie encore sur la course : rien une fois partie en livraison ou terminée ; après le ramassage,
     * seules les informations de livraison. Sert à l'écran (champs grisés, avec la raison) et à update().
     *
     * @return array{allowed: bool, reason: ?string, locked: array<string, string>}
     */
    public static function editability(Order $order): array
    {
        $status = $order->status;
        if ($status->isFinal() || $status === OrderStatus::OutForDelivery) {
            return ['allowed' => false, 'reason' => "Une course « {$status->label()} » ne peut plus être modifiée.", 'locked' => []];
        }

        $locked = [];
        if (! $status->isBeforePickup()) {
            $locked = array_fill_keys(
                [...self::PICKUP_FIELDS, ...self::MONEY_FIELDS, ...self::LINK_FIELDS, ...self::SENSITIVE_FIELDS, 'items', 'is_fragile', 'weight_kg', 'package_size'],
                'Le colis a déjà été récupéré : seules les informations de livraison sont modifiables.',
            );
        }
        if ($order->prepared_at !== null) {
            $locked['items'] ??= 'La commande est déjà préparée à l\'entrepôt : ses articles ne se modifient plus.';
        }
        if (str_starts_with((string) $order->billing_basis, 'lot')) {
            $locked = [...array_fill_keys(self::SENSITIVE_FIELDS, 'Cette course fait partie d\'un lot : son client et son activité ne se modifient pas.'), ...$locked];
        }
        if ($order->fromWarehouse()) {
            $locked = [...$locked, ...array_fill_keys(self::PICKUP_FIELDS, 'Cette commande part de l\'entrepôt : l\'adresse de ramassage ne se modifie pas.')];
        }

        return ['allowed' => true, 'reason' => null, 'locked' => $locked];
    }

    /**
     * @param  array<string, mixed>  $expected  valeurs que l'écran affichait pour les champs modifiés : si l'une a
     *                                          changé entre-temps (quelqu'un d'autre), rien n'est enregistré
     */
    public function update(User $actor, Order $order, array $data, array $expected = []): Order
    {
        return DB::transaction(function () use ($actor, $order, $data, $expected) {
            $order = Order::query()->lockForUpdate()->findOrFail($order->id);
            $this->assertNotStale($order, $data, $expected);
            $items = $this->applyEdit($actor, $order, $data);

            $changes = collect($order->getDirty())->except(['updated_at', 'pricing_details'])
                ->map(fn ($new, $field) => ['from' => $order->getRawOriginal($field), 'to' => $order->getAttributes()[$field]])
                ->all();

            if ($changes === [] && $items === null) {
                return $order;
            }

            if ($order->isDirty(['department_id', 'merchant_id'])) {
                $this->departments->assertQuota($actor, $order);
            }
            $learn = $order->isDirty('destination_id') && $order->destination_id !== null;

            // Courrier interne : hors du carnet des destinataires
            if ($order->to_department_id !== null) {
                $order->recipient_id = null;
            } elseif ($order->isDirty(['recipient_phone', 'delivery_zone_id', 'delivery_address', 'recipient_name', 'merchant_id', 'to_department_id'])) {
                $order->recipient_id = $this->rememberRecipient($order->merchant, $order->only([
                    'recipient_name', 'recipient_phone', 'recipient_phone2', 'delivery_zone_id',
                    'delivery_address', 'delivery_landmark', 'delivery_lat', 'delivery_lng',
                ]))->id;
            }

            // Nouvelle date : la demande de report en cours pour ce colis est réglée
            $rescheduleId = $order->isDirty('delivery_scheduled_date') ? $order->reschedule_request_id : null;
            if ($rescheduleId !== null) {
                $order->reschedule_request_id = null;
            }

            $order->save();
            if ($rescheduleId !== null) {
                Reschedules::closeIfEmpty($rescheduleId);
            }
            if ($items !== null) {
                $changes['items'] = $this->replaceItems($actor, $order, $items);
            }
            if ($learn) {
                $this->destinations->learn($order, $actor);
            }

            $this->journal->record($order, $actor, OrderEventType::Edited, [
                'meta' => ['changes' => $changes],
            ]);
            $this->tellCouriers($order, $actor, array_keys($changes));

            return $order;
        });
    }

    /**
     * Modification simultanée : l'écran envoie ce qu'il affichait ; une valeur changée entre-temps bloque tout.
     */
    private function assertNotStale(Order $order, array $data, array $expected): void
    {
        $changed = [];
        foreach (array_intersect_key($expected, $data) as $field => $shown) {
            if (! in_array($field, [...self::PICKUP_FIELDS, ...self::DELIVERY_FIELDS, ...self::PACKAGE_FIELDS, ...self::MONEY_FIELDS], true)) {
                continue;
            }
            $current = $order->getAttribute($field);
            $current = match (true) {
                $current instanceof \DateTimeInterface => $current->format('Y-m-d'),
                $current instanceof \BackedEnum => $current->value,
                default => $current,
            };
            $same = is_bool($current) || is_bool($shown)
                ? (bool) $current === (bool) $shown
                : (is_numeric($current) && is_numeric($shown) ? (float) $current === (float) $shown : (string) $current === (string) $shown);
            if (! $same) {
                $changed[] = $field;
            }
        }
        if ($changed !== []) {
            $what = mb_strtolower(implode(', ', EditLabels::labels($changed)));

            throw new BusinessRuleException("Cette course vient d'être modifiée par quelqu'un d'autre ({$what}). Rien n'a été enregistré : vérifiez les nouvelles valeurs, puis recommencez.", 'stale');
        }
    }

    /**
     * Adresse, téléphone, jour ou montant changés : les livreurs en mission sur la course sont prévenus.
     *
     * @param  list<string>  $fields  champs modifiés
     */
    private function tellCouriers(Order $order, User $actor, array $fields): void
    {
        $labels = EditLabels::labels(array_values(array_intersect($fields, EditLabels::COURIER_FIELDS)));
        if ($labels === []) {
            return;
        }
        $couriers = User::withoutGlobalScopes()
            ->whereIn('id', $order->assignments()->active()->with('courier:id,user_id')->get()->pluck('courier.user_id')->filter())
            ->where('id', '!=', $actor->id)
            ->get();
        if ($couriers->isEmpty()) {
            return;
        }
        $title = "✏️ Course {$order->tracking_code} modifiée";
        $body = 'Changé : '.mb_strtolower(implode(', ', $labels)).'. Ouvrez la mission pour voir les nouvelles informations.';
        DB::afterCommit(fn () => Notification::send($couriers, new OrderAlert($order, 'order_edited', $title, $body)));
    }

    /**
     * Ce que donnerait la modification, sans rien enregistrer : nouveau prix et nouveau montant à encaisser.
     */
    public function previewUpdate(User $actor, Order $order, array $data): Order
    {
        $order = Order::query()->findOrFail($order->id);
        $this->applyEdit($actor, $order, $data);

        return $order;
    }

    /**
     * Applique les champs modifiés sur la course (sans l'enregistrer) et recalcule le prix et le montant à encaisser.
     *
     * @return ?list<array{product: ?Product, label: string, quantity: int, unit_price: int}> nouveaux articles de
     *                                                                                        la course, s'ils changent
     */
    private function applyEdit(User $actor, Order $order, array $data): ?array
    {
        $edit = self::editability($order);
        if (! $edit['allowed']) {
            throw new BusinessRuleException($edit['reason'], 'status');
        }
        foreach (array_intersect_key($edit['locked'], $data) as $field => $reason) {
            throw new BusinessRuleException($reason, $order->fromWarehouse() && in_array($field, self::PICKUP_FIELDS, true) ? 'pickup_zone_id' : 'status');
        }

        $moved = $this->applyOwner($actor, $order, $data);
        $data = $this->applyLinks($actor, $order, $data, $moved);
        $items = $this->editedItems($order, $data);

        $order->fill(Arr::only($data, [...self::PICKUP_FIELDS, ...self::DELIVERY_FIELDS, ...self::PACKAGE_FIELDS]));

        if ($order->activity !== Activity::Ecommerce) {
            $this->assertNoCollection($order->activity, $data);
            unset($data['items_amount'], $data['fee_payer']);
            $order->items_amount = 0;
            $order->fee_payer = FeePayer::Merchant;
        } elseif ($order->isDirty('activity') && ! array_key_exists('fee_payer', $data)) {
            $order->fee_payer = $order->merchant->default_fee_payer;
        }

        if (array_key_exists('fee_payer', $data)) {
            $order->fee_payer = FeePayer::from($data['fee_payer']);
        }

        if (array_key_exists('items_amount', $data)) {
            $order->items_amount = (int) $data['items_amount'];
        } elseif ($items && $order->activity === Activity::Ecommerce) {
            // Articles changés : leur total devient le montant des articles (sauf montant saisi)
            $order->items_amount = array_sum(array_map(fn ($i) => $i['quantity'] * $i['unit_price'], $items));
        }

        if ($moved || $order->isDirty(['pickup_zone_id', 'delivery_zone_id', 'is_express', 'is_fragile', 'weight_kg', 'shipment_type', 'shipment_quantity', 'delivery_delay'])) {
            $order->fill($this->price($order->merchant, $order->activity, [
                ...$order->only(['pickup_zone_id', 'delivery_zone_id', 'is_express', 'is_fragile', 'weight_kg']),
                'shipment_type' => $order->shipment_type?->value,
                'shipment_quantity' => $order->shipment_quantity,
                'delivery_delay' => $order->delivery_delay?->value,
                // Plusieurs types d'envoi : chaque type garde sa ligne de facturation (sauf type ou nombre changé)
                'shipment_contents' => $moved || $order->isDirty(['shipment_type', 'shipment_quantity']) ? null : $order->shipment_contents,
                // Colis d'un lot : reste dans son lot (sans se compter lui-même)
                ...(! $moved && $order->billing_basis !== null && str_starts_with((string) $order->billing_basis, 'lot')
                    ? ['billing_plan_id' => $order->billing_plan_id, 'exclude_order_id' => $order->id] : []),
            ]));
            if ($moved) {
                $order->shipment_contents = null;
                $order->internal_due_at = app(InternalDelays::class)->dueAt($order->merchant->company, $order->activity, $order->billing_plan_id, $order->created_at ?? now());
            }
        }

        $order->cod_amount = Order::computeCodAmount($order->items_amount, $order->totalFees(), $order->fee_payer);

        return $items;
    }

    /**
     * Autre client ou autre activité (autorisation à part, avant le ramassage) : la course change de compte, son
     * ramassage devient celui du nouveau client et son prix est recalculé.
     *
     * @return bool la course a changé de client ou d'activité
     */
    private function applyOwner(User $actor, Order $order, array $data): bool
    {
        $merchantId = (int) ($data['merchant_id'] ?? $order->merchant_id);
        $wanted = Activity::tryFrom((string) ($data['activity'] ?? '')) ?? $order->activity;
        if ($merchantId === (int) $order->merchant_id && $wanted === $order->activity) {
            return false;
        }

        if ($merchantId !== (int) $order->merchant_id) {
            $merchant = Merchant::forCompany($order->company_id)->find($merchantId)
                ?? throw new BusinessRuleException('Client inconnu.', 'merchant_id');
            if (! $merchant->isActive()) {
                throw new BusinessRuleException('Ce compte marchand est suspendu.', 'merchant_id');
            }
            if ($order->fromWarehouse() || $order->items()->whereNotNull('product_id')->exists()) {
                throw new BusinessRuleException('Cette course contient des produits du stock de son client : retirez-les d\'abord, ou annulez-la et créez-la chez l\'autre client.', 'merchant_id');
            }
            $order->merchant_id = $merchant->id;
            $order->setRelation('merchant', $merchant);
        }
        $order->activity = $this->activity($actor, $order->merchant, $wanted);

        return true;
    }

    /**
     * Départ (le siège ou un département), demandeur, courrier interne et destination de l'annuaire : mêmes règles
     * qu'à la création. Un nouveau départ donne son adresse de ramassage, une nouvelle destination son adresse de
     * livraison, sauf pour les champs saisis dans la même modification.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed> données complétées (adresses déduites)
     */
    private function applyLinks(User $actor, Order $order, array $data, bool $moved): array
    {
        $has = fn (string $key) => array_key_exists($key, $data);
        if (! $moved && array_intersect(self::LINK_FIELDS, array_keys($data)) === []) {
            return $data;
        }
        $merchant = $order->merchant;
        $delivery = Arr::only($data, self::DELIVERY_FIELDS);

        $departmentId = $has('department_id') ? $data['department_id'] : ($moved ? null : $order->department_id);
        $toId = $has('to_department_id') ? $data['to_department_id'] : ($moved ? null : $order->to_department_id);
        $prepared = $this->departments->prepare($actor, $merchant, $order->activity, [
            ...Arr::only($data, self::PICKUP_FIELDS),
            ...$delivery,
            'pickup_hub_id' => $order->pickup_hub_id,
            'department_id' => $departmentId,
            'from_headquarters' => $has('from_headquarters') ? $data['from_headquarters'] : ($departmentId === null && ($has('department_id') || ! $moved)),
            'requested_by' => $has('requested_by') ? $data['requested_by'] : ($moved ? null : $order->requested_by),
            'to_department_id' => $toId,
            'to_headquarters' => $data['to_headquarters'] ?? false,
        ]);

        $newDepartment = $prepared['department_id'] ?? null;
        $newTo = $prepared['to_department_id'] ?? null;
        $departure = $moved || (int) $newDepartment !== (int) $order->department_id;
        $internal = ! empty($prepared['to_headquarters']) || ($newTo !== null && (int) $newTo !== (int) $order->to_department_id);
        $order->department_id = $newDepartment;
        $order->to_department_id = $newTo;
        $order->requested_by = array_key_exists('requested_by', $prepared) ? $prepared['requested_by'] : ($moved ? null : $order->requested_by);

        // Nouveau départ : on ramasse chez le département, sinon chez le client
        if ($departure && ! $order->fromWarehouse()) {
            $pickup = Arr::only($prepared, self::PICKUP_FIELDS);
            $pickup['pickup_zone_id'] ??= $merchant->pickup_zone_id;
            $pickup['pickup_address'] ??= $merchant->pickup_address;
            $pickup['pickup_contact_name'] ??= $merchant->contact_name ?? $merchant->business_name;
            $pickup['pickup_phone'] ??= $merchant->phone;
            // Repère et position GPS du client : seulement quand la course part de son adresse habituelle
            if ((int) $pickup['pickup_zone_id'] === (int) $merchant->pickup_zone_id
                && trim((string) $pickup['pickup_address']) === trim((string) $merchant->pickup_address)) {
                $pickup['pickup_landmark'] ??= $merchant->pickup_landmark;
                $pickup['pickup_lat'] ??= $merchant->pickup_lat;
                $pickup['pickup_lng'] ??= $merchant->pickup_lng;
            }
            if ($pickup['pickup_zone_id'] === null) {
                throw new BusinessRuleException('Indiquez la zone de ramassage.', 'pickup_zone_id');
            }
            $data = [...$data, ...array_fill_keys(['pickup_landmark', 'pickup_lat', 'pickup_lng'], null), ...$pickup];
        }
        // Courrier interne : le département (ou le siège) destinataire donne l'adresse et le contact
        if ($internal) {
            $data = [...$data, ...Arr::only($prepared, self::DELIVERY_FIELDS)];
            $order->destination_id = null;
        }

        // Destination de l'annuaire : elle remplit la fiche (sauf ce qui est saisi en même temps)
        if ($has('destination_id') && ! $internal) {
            $found = $this->destinations->prepare($merchant, $order->activity->value, [
                ...$delivery, 'destination_id' => $data['destination_id'], 'to_department_id' => $newTo,
            ]);
            if (array_key_exists('destination_id', $found)) {
                $order->destination_id = $found['destination_id'];
                $data = [...$data, ...Arr::only($found, self::DELIVERY_FIELDS)];
            }
        }

        return $data;
    }

    /**
     * Articles envoyés avec la modification : null s'ils sont les mêmes que ceux de la course.
     *
     * @param  array<string, mixed>  $data
     * @return ?list<array{product: ?Product, label: string, quantity: int, unit_price: int}>
     */
    private function editedItems(Order $order, array $data): ?array
    {
        if (! array_key_exists('items', $data)) {
            return null;
        }
        $hub = $order->pickup_hub_id ? Hub::forCompany($order->company_id)->find($order->pickup_hub_id) : null;
        $items = $this->items($order->merchant, $data['items'] ?? [], $hub);
        $line = fn ($productId, $label, $quantity, $price) => implode('|', [(int) $productId, $label, (int) $quantity, (int) $price]);
        $before = $order->items()->orderBy('id')->get()->map(fn ($i) => $line($i->product_id, $i->label, $i->quantity, $i->unit_price))->all();
        $after = array_map(fn ($i) => $line($i['product']?->id, $i['label'], $i['quantity'], $i['unit_price']), $items);

        return $before === $after ? null : $items;
    }

    /**
     * Remplace les articles de la course : le stock réservé est libéré, les nouveaux produits sont réservés.
     *
     * @param  list<array{product: ?Product, label: string, quantity: int, unit_price: int}>  $items
     * @return array{from: ?string, to: ?string} pour l'historique
     */
    private function replaceItems(User $actor, Order $order, array $items): array
    {
        $text = fn (iterable $rows) => collect($rows)->map(fn ($i) => "{$i['quantity']} × {$i['label']}")->implode(', ') ?: null;
        $from = $text($order->items()->orderBy('id')->get());

        $this->stock->release($order, $actor, 'Articles de la course modifiés');
        $order->items()->delete();

        $hub = $order->pickup_hub_id ? Hub::forCompany($order->company_id)->find($order->pickup_hub_id) : null;
        $location = $items !== [] ? $this->stock->location($order->merchant, $hub) : null;
        foreach ($items as $item) {
            $orderItem = $order->items()->create([
                'product_id' => $item['product']?->id,
                'stock_location_id' => $item['product'] ? $location->id : null,
                'label' => $item['label'],
                'quantity' => $item['quantity'],
                'unit_price' => $item['unit_price'],
            ]);
            if ($item['product']) {
                $this->stock->reserve($order, $orderItem->setRelation('product', $item['product'])->setRelation('location', $location), $actor);
            }
        }
        $order->unsetRelation('items');

        return ['from' => $from, 'to' => $text($items)];
    }

    public function addNote(User $actor, Order $order, ?string $note, bool $visibleToMerchant = true, ?float $lat = null, ?float $lng = null, ?IncidentReason $reason = null): void
    {
        $this->journal->record($order, $actor, OrderEventType::Note, [
            'note' => $note,
            'incident_reason_id' => $reason?->id,
            'lat' => $lat,
            'lng' => $lng,
            // Une note du client est toujours visible par lui
            'visible_to_merchant' => $actor->merchant_id !== null || $visibleToMerchant,
        ]);
    }

    /**
     * Consigne du destinataire signalée par le livreur (événement « information ») : notée dans l'historique ; l'heure de
     * livraison demandée et le repère sont aussi enregistrés sur la course (affichés au livreur, à l'équipe, au client).
     */
    /** Consignes du destinataire gardées sur l'adresse de l'annuaire (distribution, MAD) */
    public const STANDING_INSTRUCTIONS = ['d_receiving_hours', 'd_reception_desk', 'd_other_department'];

    public function addInformation(User $actor, Order $order, IncidentReason $reason, ?string $note, ?string $time, ?float $lat = null, ?float $lng = null): void
    {
        $note = filled($note) ? trim($note) : null;
        $hour = $time ? OrderProposal::hour($time) : null;
        $text = match (true) {
            $reason->asks === 'delivery_time' && $hour !== null => "À {$hour}".($note ? " · {$note}" : ''),
            $reason->asks === 'time' && $hour !== null => "Vers {$hour}".($note ? " · {$note}" : ''),
            default => $note,
        };

        DB::transaction(function () use ($actor, $order, $reason, $note, $time, $text, $lat, $lng) {
            if ($reason->asks === 'delivery_time' && $time !== null) {
                $order->forceFill(['delivery_time' => $time])->save();
            }
            // Distribution, MAD : consigne permanente de l'adresse (heures de réception, accueil, autre service),
            // gardée sur la fiche de l'annuaire et rappelée aux prochaines livraisons ; même consigne : remplacée
            if (in_array($reason->code, self::STANDING_INSTRUCTIONS, true) && $note !== null && $order->destination) {
                $line = "{$reason->label} : {$note}";
                $kept = collect(preg_split('/\R/', (string) $order->destination->instructions))
                    ->filter(fn ($l) => trim($l) !== '' && ! str_starts_with($l, $reason->label.' :'))
                    ->push($line)->implode("\n");
                $order->destination->forceFill(['instructions' => mb_substr($kept, 0, 2000)])->save();
            }
            // Repère : gardé sur la course et dans le carnet du destinataire (prochaines livraisons)
            if ($reason->code === 'i_landmark' && $note !== null) {
                $landmark = mb_substr(trim(($order->delivery_landmark ? $order->delivery_landmark.' · ' : '').$note), 0, 255);
                $order->forceFill(['delivery_landmark' => $landmark])->save();
                $order->recipient?->forceFill(['landmark' => $landmark])->save();
            }
            $this->journal->record($order, $actor, OrderEventType::Note, [
                'note' => $text,
                'incident_reason_id' => $reason->id,
                'lat' => $lat,
                'lng' => $lng,
                'visible_to_merchant' => (bool) $reason->visible_to_client,
                'meta' => array_filter(['time' => $time]),
            ]);
        });
    }

    /** Le destinataire peut envoyer sa position depuis le lien de suivi tant que le colis n'est pas livré */
    public static function acceptsRecipientLocation(Order $order): bool
    {
        return ! $order->is_shipping && ! $order->status->isFinal();
    }

    /**
     * Position GPS envoyée par le destinataire depuis le lien de suivi : enregistrée sur la course et sur sa fiche
     * du carnet de destinataires (pour ses prochains colis) ; le livreur en mission est prévenu.
     */
    public function shareRecipientLocation(Order $order, float $lat, float $lng): Order
    {
        if (! self::acceptsRecipientLocation($order)) {
            throw new BusinessRuleException('Ce colis n\'attend plus de position.', 'status');
        }

        return DB::transaction(function () use ($order, $lat, $lng) {
            $order = Order::withoutGlobalScopes()->lockForUpdate()->findOrFail($order->id);
            $order->fill(['delivery_lat' => round($lat, 7), 'delivery_lng' => round($lng, 7)]);
            if (! $order->isDirty(['delivery_lat', 'delivery_lng'])) {
                return $order;
            }
            $order->save();
            if ($order->recipient_id !== null) {
                Recipient::withoutGlobalScopes()->whereKey($order->recipient_id)
                    ->update(['lat' => $order->delivery_lat, 'lng' => $order->delivery_lng]);
            }

            $this->journal->record($order, null, OrderEventType::Edited, [
                'actor_type' => 'recipient',
                'note' => 'Position envoyée par le destinataire depuis le lien de suivi.',
                'lat' => $order->delivery_lat,
                'lng' => $order->delivery_lng,
                'meta' => ['source' => 'tracking'],
            ]);

            // Livreur en mission sur la course : prévenu, il ouvre la carte depuis sa mission
            $couriers = User::withoutGlobalScopes()->whereIn('id', $order->assignments()->active()->with('courier:id,user_id')->get()->pluck('courier.user_id')->filter())->get();
            DB::afterCommit(fn () => Notification::send($couriers, new OrderAlert($order, 'recipient_location',
                "📍 Position du destinataire {$order->tracking_code}",
                ($order->recipient_name ?: 'Le destinataire').' a envoyé sa position. Ouvrez la mission pour la voir sur la carte.')));

            return $order;
        });
    }

    public function requestReturn(User $actor, Order $order, ?string $note = null): void
    {
        if ($order->status->isFinal() || $order->status->isBeforePickup()) {
            throw new BusinessRuleException('Le retour ne peut être demandé que pour un colis déjà récupéré. Avant le ramassage, annulez la course.', 'status');
        }

        DB::transaction(function () use ($actor, $order, $note) {
            // Report ou retour du livreur encore à valider : cette décision le remplace
            app(OrderProposals::class)->settle($order, $actor);
            $order->markForReturn($actor->merchant_id !== null ? ReturnCause::Merchant : ReturnCause::Company);
            $order->save();
            $this->journal->record($order, $actor, OrderEventType::ReturnRequested, ['note' => $note]);
        });
    }

    private function hub(Merchant $merchant, ?int $hubId): ?Hub
    {
        if ($hubId === null) {
            return null;
        }

        return Hub::forCompany($merchant->company_id)->active()->find($hubId)
            ?? throw new BusinessRuleException('Entrepôt inconnu.', 'pickup_hub_id');
    }

    /**
     * Articles de la course : produits du stock du client ou articles libres.
     *
     * @param  list<array{product_id?: ?int, label?: ?string, quantity?: int, unit_price?: ?int}>  $rows
     * @return list<array{product: ?Product, label: string, quantity: int, unit_price: int}>
     */
    private function items(Merchant $merchant, array $rows, ?Hub $hub): array
    {
        $ids = array_filter(array_column($rows, 'product_id'));
        $products = Product::forCompany($merchant->company_id)
            ->where('merchant_id', $merchant->id)
            ->where('is_active', true)
            ->findMany($ids)
            ->keyBy('id');

        $items = [];
        foreach ($rows as $index => $row) {
            $product = null;
            if (! empty($row['product_id'])) {
                $product = $products->get($row['product_id'])
                    ?? throw new BusinessRuleException('Produit inconnu ou désactivé.', "items.{$index}.product_id");
            }

            $label = trim((string) ($row['label'] ?? '')) ?: $product?->name;
            if ($label === null || $label === '') {
                throw new BusinessRuleException('Indiquez le nom de l\'article.', "items.{$index}.label");
            }

            $items[] = [
                'product' => $product,
                'label' => mb_substr($label, 0, 255),
                'quantity' => max(1, (int) ($row['quantity'] ?? 1)),
                'unit_price' => (int) ($row['unit_price'] ?? $product?->price ?? 0),
            ];
        }

        if ($hub && ! collect($items)->contains(fn ($i) => $i['product'] !== null)) {
            throw new BusinessRuleException('Choisissez les produits à prendre à l\'entrepôt.', 'items');
        }

        return $items;
    }

    /**
     * Activité de la course : celle demandée (parmi celles du client), sinon l'unique activité du client,
     * sinon l'e-commerce s'il en fait (API, imports), sinon sa première. Toujours dans le périmètre de l'auteur.
     */
    /**
     * Distribution et MAD : aucun montant à encaisser auprès du destinataire.
     *
     * @param  array<string, mixed>  $data
     */
    private function assertNoCollection(Activity $activity, array $data): void
    {
        if ((int) ($data['items_amount'] ?? 0) > 0 || ($data['fee_payer'] ?? null) === FeePayer::Recipient->value) {
            throw new BusinessRuleException("Pas de montant à encaisser en {$activity->label()} : la course passe sur la facture du mois du client.", 'items_amount');
        }
    }

    public function activity(User $actor, Merchant $merchant, Activity|string|null $wanted): Activity
    {
        $list = $merchant->activityList();
        $wanted = $wanted instanceof Activity ? $wanted : Activity::tryFrom((string) $wanted);

        if ($wanted !== null && ! in_array($wanted, $list, true)) {
            throw new BusinessRuleException("Ce client n'a pas l'activité {$wanted->label()} : ajoutez-la sur sa fiche.", 'activity');
        }
        $allowed = array_values(array_filter($list, fn (Activity $a) => $actor->seesActivity($a)));
        $activity = $wanted ?? (in_array(Activity::Ecommerce, $allowed, true) ? Activity::Ecommerce : ($allowed[0] ?? $list[0]));

        if (! $actor->seesActivity($activity)) {
            throw new BusinessRuleException("Vous ne gérez pas l'activité {$activity->label()}.", 'activity');
        }

        return $activity;
    }

    /**
     * Client sous formule (distribution, MAD) : facturé au mois (ClientPricing) ; sinon tarif de la course.
     *
     * @return array{delivery_fee: int, surcharges_total: int, pricing_details: array}
     */
    private function price(Merchant $merchant, Activity $activity, array $data): array
    {
        $pickupZone = Zone::forCompany($merchant->company_id)->find($data['pickup_zone_id']);
        $deliveryZone = Zone::forCompany($merchant->company_id)->find($data['delivery_zone_id']);

        if (! $pickupZone || ! $deliveryZone) {
            throw new BusinessRuleException('Zone inconnue.', $pickupZone ? 'delivery_zone_id' : 'pickup_zone_id');
        }

        if ($billed = $this->clientPricing->price($merchant, $activity, $pickupZone, $deliveryZone, $data)) {
            return $billed;
        }

        $quote = $this->pricing->quote($merchant, $pickupZone, $deliveryZone, [
            'is_express' => (bool) ($data['is_express'] ?? false),
            'is_fragile' => (bool) ($data['is_fragile'] ?? false),
            'weight_kg' => isset($data['weight_kg']) ? (float) $data['weight_kg'] : null,
        ]);

        return [
            'delivery_fee' => $quote->basePrice,
            'surcharges_total' => $quote->surchargesTotal(),
            'pricing_details' => $quote->toArray(),
            'is_shipping' => $deliveryZone->is_shipping,
            'shipment_type' => null,
            'delivery_delay' => null,
            'billing_plan_id' => null,
            'billing_basis' => null,
            'billing_amount' => null,
            'billing_units' => 1,
        ];
    }

    /**
     * Carnet de destinataires : crée ou met à jour la fiche du destinataire.
     */
    private function rememberRecipient(Merchant $merchant, array $data): Recipient
    {
        $recipient = Recipient::forCompany($merchant->company_id)->firstOrNew([
            'merchant_id' => $merchant->id,
            'phone' => PhoneNumber::normalize($data['recipient_phone']) ?? $data['recipient_phone'],
        ]);

        $recipient->fill(array_filter([
            'company_id' => $merchant->company_id,
            'name' => $data['recipient_name'] ?? null,
            'phone2' => $data['recipient_phone2'] ?? null,
            'zone_id' => $data['delivery_zone_id'] ?? null,
            'address' => $data['delivery_address'] ?? null,
            'landmark' => $data['delivery_landmark'] ?? null,
            'lat' => $data['delivery_lat'] ?? null,
            'lng' => $data['delivery_lng'] ?? null,
        ], fn ($v) => $v !== null))->save();

        return $recipient;
    }
}
