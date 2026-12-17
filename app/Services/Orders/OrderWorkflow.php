<?php

namespace App\Services\Orders;

use App\Enums\AssignmentStatus;
use App\Enums\AssignmentType;
use App\Enums\OrderEventType;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\Permission;
use App\Enums\ReturnCause;
use App\Exceptions\BusinessRuleException;
use App\Models\CashCollection;
use App\Models\Destination;
use App\Models\IncidentReason;
use App\Models\Order;
use App\Models\OrderAssignment;
use App\Models\OrderAttachment;
use App\Models\User;
use App\Services\Assignment\AutoAssigner;
use App\Services\Departments\DepartmentSettings;
use App\Services\Destinations\DestinationLocations;
use App\Services\Destinations\Destinations;
use App\Services\Destinations\DestinationSettings;
use App\Services\Finance\FinanceRecorder;
use App\Services\Merchants\MerchantLocation;
use App\Services\Stock\StockKeeper;
use App\Support\Money;
use App\Support\SignatureImage;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;

/**
 * Machine à états des courses : vérifie qui peut faire quelle transition,
 * applique les effets (assignations, tentatives, horodatages) et journalise.
 */
class OrderWorkflow
{
    public function __construct(
        private readonly OrderJournal $journal,
        private readonly FinanceRecorder $finance,
        private readonly StockKeeper $stock,
        private readonly MerchantLocation $locations,
        private readonly PickupGroups $pickups,
        private readonly AutoAssigner $autoAssigner,
        private readonly ActivityOptions $activityOptions,
    ) {}

    /**
     * @param  array{
     *     incident_reason_id?: int|null,
     *     note?: string|null,
     *     rescheduled_to?: string|null,
     *     delivery_code?: string|null,
     *     collected_amount?: int|null,
     *     cancel_reason?: string|null,
     *     cancel_reason_code?: string|null,
     *     lat?: float|null,
     *     lng?: float|null,
     *     offline?: bool,
     *     occurred_at?: Carbon,
     * }  $context
     */
    public function transition(User $actor, Order $order, OrderStatus $to, array $context = []): Order
    {
        return DB::transaction(function () use ($actor, $order, $to, $context) {
            $order = Order::query()->lockForUpdate()->findOrFail($order->id);
            $from = $order->status;

            $reason = $this->resolveReason($order, $context['incident_reason_id'] ?? null);

            // Report ou retour du livreur avec un motif « à valider » : la course reste en échec jusqu'à ce que
            // l'équipe ou le client confirme (OrderProposals)
            $proposal = $reason?->validates() && $actor->isCourier()
                && in_array($to, [OrderStatus::DeliveryFailed, OrderStatus::Rescheduled], true);
            // Avant le départ (client joint au téléphone) : rien ne change sur la course tant que ce n'est pas validé
            if ($proposal && $from !== OrderStatus::OutForDelivery) {
                return $this->proposeBeforeDeparture($actor, $order, $reason, $context);
            }
            if ($proposal) {
                $to = OrderStatus::DeliveryFailed;
                $context['proposal'] = true;
                if ($reason->requires_date) {
                    $this->validateRescheduleDate($context['rescheduled_to'] ?? null);
                }
            }

            // Un échec avec un motif « report » devient directement un report daté
            if ($to === OrderStatus::DeliveryFailed && $reason?->requires_date && ! $proposal) {
                $to = OrderStatus::Rescheduled;
            }

            if (! $from->canTransitionTo($to)) {
                throw new BusinessRuleException("Transition impossible : « {$from->label()} » → « {$to->label()} ».", 'status');
            }

            // Demande d'un agent pas encore validée par le chef de son service : elle ne part pas
            if ($order->awaitingApproval() && in_array($to, [OrderStatus::Confirmed, OrderStatus::PickupAssigned], true)) {
                throw new BusinessRuleException('Cette course attend la validation du chef de service du client.', 'status');
            }

            $this->authorizeActor($actor, $order, $from, $to, $context);
            $this->validate($order, $from, $to, $reason, $context);

            // La course avance (nouvelle date, départ en livraison, dépôt…) : le report ou retour à valider est remplacé
            if ($to !== OrderStatus::DeliveryFailed) {
                app(OrderProposals::class)->settle($order, $actor);
            }

            $assignment = $this->applyEffects($order, $from, $to, $reason, $context);
            if (in_array($to, [OrderStatus::Cancelled, OrderStatus::Rejected], true)) {
                // Qui a annulé : le client ou l'équipe, et la personne
                $order->cancelled_by_type = $actor->merchant_id !== null ? 'merchant' : 'company';
                $order->cancelled_by_id = $actor->id;
            }

            $order->status = $to;
            $order->save();

            $this->finance->onTransition($order, $to, $assignment, $context, $actor);
            $this->stock->onTransition($order, $to, $actor);

            $event = $this->journal->record($order, $actor, $reason ? OrderEventType::Incident : OrderEventType::StatusChanged, [
                // Action faite hors connexion : à son heure réelle dans le journal
                ...(isset($context['occurred_at']) ? ['created_at' => $context['occurred_at']] : []),
                'assignment_id' => $assignment?->id,
                'from_status' => $from,
                'to_status' => $to,
                'incident_reason_id' => $reason?->id,
                'rescheduled_to' => $context['rescheduled_to'] ?? null,
                'note' => $context['note'] ?? $context['cancel_reason'] ?? $this->defaultNote($order, $from, $to),
                'lat' => $context['lat'] ?? null,
                'lng' => $context['lng'] ?? null,
                'meta' => array_filter([
                    'collected_amount' => $to === OrderStatus::Delivered ? $order->collected_amount : null,
                    'payment_method' => $to === OrderStatus::Delivered && $order->collected_amount > 0 ? ($context['payment_method'] ?? 'cash') : null,
                    'attempts_count' => $order->attempts_count,
                    'shipping_fee' => $to === OrderStatus::Delivered && $order->is_shipping ? $order->shipping_fee : null,
                    'shipping_carrier' => $to === OrderStatus::Delivered && $order->is_shipping ? $order->shipping_carrier : null,
                    'shipping_reference' => $to === OrderStatus::Delivered && $order->is_shipping ? $order->shipping_reference : null,
                    'offline' => ! empty($context['offline']) ? true : null,
                    'delivery_code_unverified' => $to === OrderStatus::Delivered && $order->delivery_code_unverified_at ? true : null,
                    'received_by_name' => $to === OrderStatus::Delivered ? $order->received_by_name : null,
                    'pickup_check' => $to === OrderStatus::PickedUp ? ($context['pickup_check'] ?? null) : null,
                ], fn ($v) => $v !== null),
            ]);

            if ($proposal) {
                app(OrderProposals::class)->propose($actor, $order, $event, $reason, $context['rescheduled_to'] ?? null, $context['delivery_time'] ?? null);
            }

            // Distribution, MAD : signature de la personne qui a reçu (ou qui a remis au ramassage), gardée avec la course
            if (in_array($to, [OrderStatus::Delivered, OrderStatus::PickedUp], true) && ($signature = $this->decodeSignature($context['signature'] ?? null)) !== null) {
                $kind = $to === OrderStatus::Delivered ? 'delivery' : 'pickup';
                $path = "orders/{$order->id}/signature-{$kind}-".now()->format('YmdHis').'.png';
                Storage::disk('local')->put($path, $signature);
                OrderAttachment::create([
                    'order_id' => $order->id,
                    'event_id' => $event->id,
                    'type' => "signature_{$kind}",
                    'disk' => 'local',
                    'path' => $path,
                    'mime_type' => 'image/png',
                    'uploaded_by' => $actor->id,
                ]);
            }

            // Annuaire : motif qui touche la fiche (entreprise disparue, nom, adresse ou numéro à vérifier)
            if ($reason !== null && in_array($to, [OrderStatus::DeliveryFailed, OrderStatus::Rescheduled], true)) {
                app(Destinations::class)->flag($order, $reason);
            }

            // Annuaire : une livraison de plus ; position du livreur gardée comme celle de l'adresse s'il l'a demandé
            if ($to === OrderStatus::Delivered) {
                app(Destinations::class)->delivered($order);
                if ($actor !== null && ! empty($context['locate']) && isset($context['lat'], $context['lng'])) {
                    app(DestinationLocations::class)->fromOrder($order, $actor, (float) $context['lat'], (float) $context['lng'], isset($context['accuracy']) ? (int) $context['accuracy'] : null);
                }
            }

            // Course validée : le colis va au livreur déjà prévu chez ce client, sinon au livreur du planning
            if ($from === OrderStatus::Pending && $to === OrderStatus::Confirmed
                && ($this->pickups->attachToRunningPickup($order) || $this->autoAssigner->pickup($order))) {
                $order = $order->fresh();
            }

            // Colis prêt (récupéré ou au dépôt) : livraison du jour même confiée automatiquement, si l'entreprise le veut
            if (in_array($to, [OrderStatus::PickedUp, OrderStatus::AtHub], true) && $this->autoAssigner->delivery($order)) {
                $order = $order->fresh();
            }

            // Colis récupéré avec la position du livreur : la position du client s'affine
            if ($to === OrderStatus::PickedUp && isset($context['lat'], $context['lng']) && $order->merchant) {
                $this->locations->learn($order->merchant);
            }

            // Course partie en livraison ou terminée : la note de suivi de l'équipe est levée
            app(OrderFollowUps::class)->clearOnProgress($order);

            return $order;
        });
    }

    /**
     * Report ou retour signalé par le livreur avant de partir livrer (le client a appelé) : la mission et le statut
     * restent tels quels, la proposition attend l'équipe ou le client. Validée, la mission est retirée.
     */
    private function proposeBeforeDeparture(User $actor, Order $order, IncidentReason $reason, array $context): Order
    {
        $assignment = $order->activeAssignment(AssignmentType::Delivery);
        if ($assignment === null || $assignment->courier_id !== $actor->courier?->id) {
            throw new AuthorizationException('Cette livraison ne vous est pas confiée.');
        }
        if (! $reason->appliesTo('delivery')) {
            throw new BusinessRuleException('Ce motif ne s\'applique pas à cette étape.', 'incident_reason_id');
        }
        $this->validateReason($order, $reason, $context);
        if ($reason->requires_date) {
            $this->validateRescheduleDate($context['rescheduled_to'] ?? null);
        }

        $event = $this->journal->record($order, $actor, OrderEventType::Incident, [
            ...(isset($context['occurred_at']) ? ['created_at' => $context['occurred_at']] : []),
            'assignment_id' => $assignment->id,
            'from_status' => $order->status,
            'incident_reason_id' => $reason->id,
            'rescheduled_to' => $reason->requires_date ? $context['rescheduled_to'] : null,
            'note' => $context['note'] ?? null,
            'lat' => $context['lat'] ?? null,
            'lng' => $context['lng'] ?? null,
            'meta' => array_filter(['before_departure' => true, 'delivery_time' => $context['delivery_time'] ?? null]),
        ]);
        app(OrderProposals::class)->propose($actor, $order, $event, $reason, $context['rescheduled_to'] ?? null, $context['delivery_time'] ?? null);

        return $order;
    }

    private function resolveReason(Order $order, ?int $reasonId): ?IncidentReason
    {
        if ($reasonId === null) {
            return null;
        }

        $reason = IncidentReason::availableTo($order->company_id)->find($reasonId);

        if ($reason === null) {
            throw new BusinessRuleException('Motif d\'incident inconnu.', 'incident_reason_id');
        }

        return $reason;
    }

    private function authorizeActor(User $actor, Order $order, OrderStatus $from, OrderStatus $to, array $context = []): void
    {
        // Report proposé par le livreur et validé par l'équipe ou le client (OrderProposals vérifie qui valide)
        if (! empty($context['proposal_approved']) && $to === OrderStatus::Rescheduled) {
            return;
        }

        // Déclarer un colis perdu engage la caisse : administrateur (dispatch + finance) uniquement
        if ($to === OrderStatus::Lost) {
            if ($actor->can(Permission::OrdersDispatch->value) && $actor->can(Permission::FinanceManage->value)) {
                return;
            }

            throw new AuthorizationException('Seul un administrateur peut déclarer un colis perdu.');
        }

        // Annuler une course de l'équipe : droit à part (le client annule la sienne avant ramassage, plus bas)
        if ($to === OrderStatus::Cancelled && $actor->merchant_id === null && ! $actor->isCourier()) {
            if ($actor->can(Permission::OrdersCancel->value)) {
                return;
            }

            throw new AuthorizationException('Vous n\'avez pas le droit d\'annuler une course.');
        }

        if ($actor->can(Permission::OrdersDispatch->value)) {
            return;
        }

        if ($actor->merchant_id !== null) {
            // Lecteur du client : il suit les courses sans agir
            $merchantAllowed = $actor->merchant_id === $order->merchant_id && $actor->can(Permission::OrdersCreate->value) && match ($to) {
                OrderStatus::Cancelled => $from->isBeforePickup(),
                // Report, ou nouvelle date tant qu'aucun livreur n'est reparti avec le colis
                OrderStatus::Rescheduled => $from === OrderStatus::DeliveryFailed
                    || ($from === OrderStatus::Rescheduled && ! $order->activeAssignment(AssignmentType::Delivery)),
                default => false,
            };

            if ($merchantAllowed) {
                return;
            }

            throw new AuthorizationException('Cette action est réservée à l\'entreprise de livraison.');
        }

        if ($actor->isCourier()) {
            $courierId = $actor->courier?->id;
            $holds = fn (AssignmentType $type) => $order->assignments()->active()
                ->where('type', $type->value)->where('courier_id', $courierId)->exists();

            $allowed = match ($to) {
                OrderStatus::PickupInProgress, OrderStatus::PickedUp => $holds(AssignmentType::Pickup),
                OrderStatus::Confirmed => in_array($from, [OrderStatus::PickupAssigned, OrderStatus::PickupInProgress], true)
                    && $holds(AssignmentType::Pickup),
                OrderStatus::OutForDelivery, OrderStatus::Delivered, OrderStatus::DeliveryFailed => $holds(AssignmentType::Delivery),
                OrderStatus::Rescheduled => $from === OrderStatus::OutForDelivery && $holds(AssignmentType::Delivery),
                // Dépôt au hub : par le livreur qui a le colis en main
                OrderStatus::AtHub => ($from === OrderStatus::PickedUp && $order->pickup_courier_id === $courierId)
                    || $order->delivery_courier_id === $courierId,
                OrderStatus::Returning, OrderStatus::Returned => $holds(AssignmentType::Return),
                default => false,
            };

            // Remise au client confirmée par lui (ou remise de secours) quand l'entreprise l'exige : jamais par la simple
            // étape « rendu » (la preuve est un bon de retour ou une remise, jamais une valeur venue de la requête)
            if ($allowed && $to === OrderStatus::Returned && $order->company?->return_confirmation
                && ! (($context['return_proof'] ?? null) instanceof Model)) {
                throw new BusinessRuleException('Faites confirmer la remise par le client : touchez « Remettre au client ».', 'status');
            }

            // Livraison prévue un autre jour (réglage par activité) : à régler avec l'agence
            if ($allowed && in_array($to, [OrderStatus::OutForDelivery, OrderStatus::Delivered, OrderStatus::DeliveryFailed, OrderStatus::Rescheduled], true)
                && ($refusal = app(DeliveryDayRule::class)->refusal($order, $context['occurred_at'] ?? null)) !== null) {
                throw new BusinessRuleException($refusal, 'status');
            }

            if ($allowed) {
                return;
            }

            throw new AuthorizationException('Cette course ne vous est pas assignée pour cette étape.');
        }

        // Agent de dépôt : réception au hub, préparation des commandes d'entrepôt
        if ($to === OrderStatus::AtHub && $actor->can(Permission::OrdersUpdateStatus->value)) {
            return;
        }

        // Caissier : colis ramassé rendu par le livreur lors du point de caisse
        if ($to === OrderStatus::AtHub && $from === OrderStatus::PickedUp && $order->held_by_courier_id !== null
            && $actor->can(Permission::FinanceManage->value)) {
            return;
        }

        // Remise en stock d'une commande d'entrepôt
        if ($to === OrderStatus::Returned && $order->fromWarehouse() && $actor->can(Permission::StockManage->value)) {
            return;
        }

        throw new AuthorizationException;
    }

    /**
     * Motif choisi : proposé pour l'activité de la course ; note ou photo demandée par le motif (hors connexion,
     * l'échec est gardé tel quel).
     */
    private function validateReason(Order $order, IncidentReason $reason, array $context): void
    {
        if (! $reason->forActivity($order->activity)) {
            throw new BusinessRuleException('Ce motif ne s\'applique pas à ce type de course.', 'incident_reason_id');
        }
        if (! empty($context['offline'])) {
            return;
        }
        if ($reason->requires_note && blank($context['note'] ?? null)) {
            throw new BusinessRuleException("« {$reason->label} » : précisez ce qui se passe dans la note.", 'note');
        }
        if ($reason->photo === 'required'
            && ! $order->attachments()->where('type', 'photo_incident')->where('created_at', '>=', now()->subHours(12))->exists()) {
            throw new BusinessRuleException("« {$reason->label} » : prenez une photo avant d'envoyer.", 'photo');
        }
    }

    private function validate(Order $order, OrderStatus $from, OrderStatus $to, ?IncidentReason $reason, array $context): void
    {
        $stage = $from->isBeforePickup() ? 'pickup' : 'delivery';

        if ($reason?->isNote()) {
            throw new BusinessRuleException("« {$reason->label} » est une simple information : envoyez-la comme note, la course continue.", 'incident_reason_id');
        }
        if ($reason !== null && ! $reason->appliesTo($stage)) {
            throw new BusinessRuleException('Ce motif ne s\'applique pas à cette étape.', 'incident_reason_id');
        }
        if ($reason !== null) {
            $this->validateReason($order, $reason, $context);
        }

        $returnStatuses = [OrderStatus::ReturnAssigned, OrderStatus::Returning];

        if ($to === OrderStatus::AtHub && $from === OrderStatus::Confirmed && ! $order->fromWarehouse()) {
            throw new BusinessRuleException('Le colis doit d\'abord être ramassé chez le client.', 'status');
        }

        if ($to === OrderStatus::Returned && ! in_array($from, $returnStatuses, true) && ! $order->fromWarehouse()) {
            throw new BusinessRuleException('Assignez d\'abord un livreur pour le retour du colis au client.', 'status');
        }

        match ($to) {
            OrderStatus::OutForDelivery => $this->validateOutForDelivery($order),
            OrderStatus::DeliveryFailed => $reason ?? throw new BusinessRuleException('Indiquez le motif de l\'échec.', 'incident_reason_id'),
            OrderStatus::Rescheduled => $this->validateRescheduleDate($context['rescheduled_to'] ?? null),
            // Retour à « Validée » depuis le ramassage = échec du ramassage, motif obligatoire
            OrderStatus::Confirmed => $from === OrderStatus::Pending
                ? null
                : ($reason ?? throw new BusinessRuleException('Indiquez le motif de l\'échec du ramassage.', 'incident_reason_id')),
            OrderStatus::Delivered => $this->validateDelivery($order, $context),
            OrderStatus::PickedUp => $this->validateHandover($order, $context),
            OrderStatus::Lost => filled($context['lost_reason'] ?? null) ? null
                : throw new BusinessRuleException('Déclarez la perte depuis l\'action « Colis perdu ».', 'status'),
            default => null,
        };
    }

    private function validateOutForDelivery(Order $order): void
    {
        if ($order->activeAssignment(AssignmentType::Delivery) === null) {
            throw new BusinessRuleException('Assignez d\'abord un livreur pour la livraison.', 'status');
        }

        if ($order->attempts_count >= $order->max_attempts) {
            throw new BusinessRuleException('Nombre maximal de tentatives atteint : organisez le retour du colis.', 'status');
        }
    }

    private function validateRescheduleDate(?string $date): void
    {
        if ($date === null || ! strtotime($date)) {
            throw new BusinessRuleException('Indiquez la nouvelle date de livraison.', 'rescheduled_to');
        }

        if (Carbon::parse($date)->isBefore(today())) {
            throw new BusinessRuleException('La date de report ne peut pas être passée.', 'rescheduled_to');
        }
    }

    private function validateDelivery(Order $order, array $context): void
    {
        if ($order->is_shipping) {
            // Expédition : le colis est confié à un transporteur, sans remise au destinataire
            if (blank($context['shipping_carrier'] ?? null)) {
                throw new BusinessRuleException('Indiquez la compagnie ou la gare d\'expédition.', 'shipping_carrier');
            }

            if (! isset($context['shipping_fee']) || ! is_int($context['shipping_fee']) || $context['shipping_fee'] < 0) {
                throw new BusinessRuleException('Indiquez les frais d\'expédition payés (0 si rien n\'a été payé).', 'shipping_fee');
            }
        } elseif ($order->company->require_delivery_code) {
            $code = (string) ($context['delivery_code'] ?? '');
            // 5 essais par demi-heure et par course : un code à 4 chiffres ne se devine pas en essayant
            $attempts = 'delivery-code:'.$order->id;
            if (empty($context['offline']) && RateLimiter::tooManyAttempts($attempts, 5)) {
                throw new BusinessRuleException('Trop de codes faux : réessayez dans '.(int) ceil(RateLimiter::availableIn($attempts) / 60).' min ou appelez le dispatch.', 'delivery_code');
            }

            if ($code === '' || ! hash_equals((string) $order->delivery_code, $code)) {
                // Livraison faite hors connexion : le client est déjà parti, la livraison est gardée
                // mais signalée à l'entreprise (code à vérifier)
                if (empty($context['offline'])) {
                    RateLimiter::hit($attempts, 1800);

                    throw new BusinessRuleException('Code de livraison incorrect.', 'delivery_code');
                }
                $order->delivery_code_unverified_at = now();
            }
        }

        $this->validateProof($order, $context);

        // Annuaire : position obligatoire pour une destination qui n'en a pas encore (réglage)
        if ($order->destination_id && empty($context['offline']) && empty($context['locate'])
            && app(DestinationSettings::class)->for($order->company)['courier_locate'] === 'required'
            && ! Destination::withoutGlobalScopes()->whereKey($order->destination_id)->whereNotNull('lat')->exists()) {
            throw new BusinessRuleException('Enregistrez la position de cette adresse : elle n\'en a pas encore.', 'locate');
        }

        $collected = $context['collected_amount'] ?? null;

        if ($collected !== null && (! is_int($collected) || $collected < 0)) {
            throw new BusinessRuleException('Montant encaissé invalide.', 'collected_amount');
        }

        // Pas plus que le montant à encaisser ; moins seulement avec une explication (le dispatch est prévenu)
        $cod = (int) $order->cod_amount;
        if ($collected !== null && $collected > $cod) {
            throw new BusinessRuleException('Le montant encaissé ne peut pas dépasser le montant à encaisser ('.Money::format($cod).').', 'collected_amount');
        }
        if ($collected !== null && $collected < $cod && blank($context['note'] ?? null)) {
            throw new BusinessRuleException('Montant encaissé inférieur à '.Money::format($cod).' : indiquez pourquoi dans la note.', 'note');
        }

        $method = PaymentMethod::tryFrom($context['payment_method'] ?? 'cash');

        if (! empty($context['received_by_company']) && $method === PaymentMethod::Cash) {
            throw new BusinessRuleException('Des espèces ne peuvent pas être reçues directement sur le compte de l\'entreprise.', 'received_by_company');
        }

        // Paiement reçu sur le compte de l'entreprise : référence obligatoire et jamais deux fois la même
        if (! empty($context['received_by_company'])) {
            $ref = trim((string) ($context['transaction_ref'] ?? ''));
            if (mb_strlen($ref) < 4) {
                throw new BusinessRuleException('Indiquez la référence de la transaction (reçue par SMS du client).', 'transaction_ref');
            }
            if (CashCollection::query()->where('company_id', $order->company_id)->where('received_by_company', true)->where('transaction_ref', $ref)->exists()) {
                throw new BusinessRuleException('Cette référence de transaction a déjà été utilisée pour une autre course.', 'transaction_ref');
            }
        }
    }

    /**
     * Distribution, MAD : preuve de remise demandée par les réglages (entreprise ou contrat) — nom de la
     * personne qui a reçu, signature, photo de la décharge. Hors connexion, la livraison est gardée telle quelle.
     */
    private function validateProof(Order $order, array $context): void
    {
        $options = $this->activityOptions->proof($order);
        if ($options === null || ! empty($context['offline'])) {
            return;
        }
        if ($options['proof_name'] && blank($context['received_by_name'] ?? null)) {
            throw new BusinessRuleException('Indiquez le nom de la personne qui a reçu la course.', 'received_by_name');
        }
        if ($options['proof_signature'] && $this->decodeSignature($context['signature'] ?? null) === null) {
            throw new BusinessRuleException('Faites signer la personne qui reçoit la course.', 'signature');
        }
        if ($options['proof_photo'] && ! $order->attachments()->where('type', 'photo_delivery')->exists()) {
            throw new BusinessRuleException(match (true) {
                $options['discharge'] => 'Prenez une photo de la décharge signée avant de valider.',
                $options['receipt_label'] => 'Prenez une photo de l\'accusé de réception signé et tamponné avant de valider.',
                default => 'Prenez une photo de la décharge (ou du cachet) avant de valider.',
            }, 'photo');
        }
        // Client à départements : fonction de la personne qui reçoit (réglage du client)
        if (($order->department_id !== null || $order->to_department_id !== null)
            && app(DepartmentSettings::class)->for($order->loadMissing('merchant')->merchant)['received_role'] === 'required' && blank($context['received_by_role'] ?? null)) {
            throw new BusinessRuleException('Indiquez la fonction de la personne qui a reçu la course.', 'received_by_role');
        }
    }

    /**
     * Département du client au ramassage : nom (et fonction) de la personne qui remet, sa signature, selon les
     * réglages du client. Hors connexion, le ramassage est gardé tel quel.
     */
    private function validateHandover(Order $order, array $context): void
    {
        if ($order->department_id === null || ! empty($context['offline'])) {
            return;
        }
        $settings = app(DepartmentSettings::class)->for($order->loadMissing('merchant')->merchant);
        if ($settings['handover_name'] === 'required' && blank($context['handed_by_name'] ?? null)) {
            throw new BusinessRuleException('Indiquez le nom de la personne du département qui vous remet la course.', 'handed_by_name');
        }
        if ($settings['handover_signature'] === 'required' && $this->decodeSignature($context['signature'] ?? null) === null) {
            throw new BusinessRuleException('Faites signer la personne qui vous remet la course.', 'signature');
        }
    }

    /** Signature dessinée sur le téléphone (image PNG en base64), ou null */
    private function decodeSignature(?string $signature): ?string
    {
        return SignatureImage::decode($signature);
    }

    /**
     * Met à jour assignations, horodatages et compteurs. Retourne l'assignation concernée.
     */
    private function applyEffects(Order $order, OrderStatus $from, OrderStatus $to, ?IncidentReason $reason, array $context): ?OrderAssignment
    {
        // Action faite hors connexion : horodatée à son heure réelle
        $now = $context['occurred_at'] ?? now();
        $pickup = $order->activeAssignment(AssignmentType::Pickup);
        $delivery = $order->activeAssignment(AssignmentType::Delivery);
        $return = $order->activeAssignment(AssignmentType::Return);

        if ($reason !== null) {
            $order->last_incident_reason_id = $reason->id;
        }

        switch ($to) {
            case OrderStatus::Confirmed:
                if ($from === OrderStatus::Pending) {
                    $order->confirmed_at = $now;
                } else {
                    // Échec du ramassage : l'assignation échoue, la course attend un nouveau ramasseur
                    $this->finish($pickup, AssignmentStatus::Failed);
                    $order->pickup_courier_id = null;
                }

                return $pickup;

            case OrderStatus::PickupInProgress:
                $this->start($pickup);

                return $pickup;

            case OrderStatus::PickedUp:
                $this->finish($pickup, AssignmentStatus::Completed);
                $order->picked_up_at = $now;
                $order->handTo($order->pickup_courier_id);
                // Département du client : qui a remis la course au livreur
                if (filled($context['handed_by_name'] ?? null)) {
                    $order->handed_by_name = trim((string) $context['handed_by_name']);
                    $order->handed_by_role = filled($context['handed_by_role'] ?? null) ? trim((string) $context['handed_by_role']) : null;
                }

                return $pickup;

            case OrderStatus::AtHub:
                if ($from === OrderStatus::Confirmed) {
                    // Commande d'entrepôt préparée : prête pour la livraison
                    $order->prepared_at = $now;

                    return null;
                }

                // Colis rapporté au dépôt sans tentative : la livraison prévue est annulée
                $this->finish($delivery, AssignmentStatus::Cancelled);
                $order->handTo(null);

                return null;

            case OrderStatus::OutForDelivery:
                $this->start($delivery);
                $order->handTo($order->delivery_courier_id);

                return $delivery;

            case OrderStatus::Delivered:
                $this->finish($delivery, AssignmentStatus::Completed);
                $order->delivered_at = $now;
                // La date de livraison devient le jour où la course est livrée (la première date prévue reste à part)
                $order->delivery_scheduled_date = Carbon::parse($now)->setTimezone($order->company?->timezone ?: config('app.timezone'))->toDateString();
                $order->handTo(null);
                $order->collected_amount = $context['collected_amount'] ?? $order->cod_amount;
                if (filled($context['received_by_name'] ?? null)) {
                    $order->received_by_name = trim((string) $context['received_by_name']);
                }
                if (filled($context['received_by_role'] ?? null)) {
                    $order->received_by_role = trim((string) $context['received_by_role']);
                }
                if ($order->is_shipping) {
                    $order->shipping_fee = $context['shipping_fee'];
                    $order->shipping_carrier = trim($context['shipping_carrier']);
                    $order->shipping_reference = filled($context['shipping_reference'] ?? null) ? trim($context['shipping_reference']) : null;
                }
                $order->recipient?->increment('deliveries_count');

                return $delivery;

            case OrderStatus::DeliveryFailed:
            case OrderStatus::Rescheduled:
                if ($from === OrderStatus::OutForDelivery) {
                    $this->finish($delivery, AssignmentStatus::Failed);

                    if ($reason?->counts_as_attempt ?? $to === OrderStatus::DeliveryFailed) {
                        $order->attempts_count++;
                        $order->recipient?->increment('failed_count');
                    }
                }

                if ($to === OrderStatus::Rescheduled) {
                    $order->delivery_scheduled_date = $context['rescheduled_to'];
                    // Heure précise demandée par le client avec la nouvelle date, sinon plus d'heure
                    $order->delivery_time = $context['delivery_time'] ?? null;
                }

                // Retour à valider : il ne part qu'une fois confirmé (OrderProposals)
                if ($reason?->triggers_return && empty($context['proposal'])) {
                    $order->markForReturn(ReturnCause::Refused);
                } elseif ($order->attempts_count >= $order->max_attempts) {
                    $order->markForReturn(ReturnCause::MaxAttempts);
                }

                return $delivery;

            case OrderStatus::Returning:
                $this->start($return);
                $order->handTo($order->return_courier_id);

                return $return;

            case OrderStatus::Returned:
                if ($return === null) {
                    // Remise en stock à l'entrepôt : plus aucune mission en cours
                    $order->assignments()->active()->update(['status' => AssignmentStatus::Cancelled, 'completed_at' => $now]);
                }
                $this->finish($return, AssignmentStatus::Completed);
                $order->returned_at = $now;
                $order->handTo(null);

                return $return;

            case OrderStatus::Lost:
                $order->assignments()->active()->update(['status' => AssignmentStatus::Cancelled, 'completed_at' => $now]);
                $order->lost_at = $now;
                $order->lost_reason = $context['lost_reason'];
                $order->handTo(null);

                return null;

            case OrderStatus::Cancelled:
            case OrderStatus::Rejected:
                $order->assignments()->active()->update(['status' => AssignmentStatus::Cancelled, 'completed_at' => $now]);
                $order->cancelled_at = $now;
                $order->handTo(null);
                // Motif de la liste (code) et précision écrite ; sans code (API publique), la note sert de motif
                if (array_key_exists('cancel_reason_code', $context)) {
                    $order->cancel_reason_code = $context['cancel_reason_code'];
                    $order->cancel_reason = $context['cancel_reason'] ?? null;
                } else {
                    $order->cancel_reason = $context['cancel_reason'] ?? $context['note'] ?? null;
                }

                return null;

            default:
                return null;
        }
    }

    private function defaultNote(Order $order, OrderStatus $from, OrderStatus $to): ?string
    {
        return match (true) {
            $to === OrderStatus::AtHub && $from === OrderStatus::Confirmed => 'Commande préparée à l\'entrepôt',
            $to === OrderStatus::Returned && $order->fromWarehouse() => 'Colis remis en stock à l\'entrepôt',
            default => null,
        };
    }

    private function start(?OrderAssignment $assignment): void
    {
        $assignment?->forceFill([
            'status' => AssignmentStatus::InProgress,
            'accepted_at' => $assignment->accepted_at ?? now(),
            'started_at' => now(),
        ])->save();
    }

    private function finish(?OrderAssignment $assignment, AssignmentStatus $status): void
    {
        $assignment?->forceFill(['status' => $status, 'completed_at' => now()])->save();
    }
}
