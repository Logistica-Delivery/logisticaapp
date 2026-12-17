<?php

namespace App\Models;

use App\Enums\Activity;
use App\Enums\AssignmentStatus;
use App\Enums\AssignmentType;
use App\Enums\DeliveryDelay;
use App\Enums\FeePayer;
use App\Enums\OrderEventType;
use App\Enums\OrderStatus;
use App\Enums\ReturnCause;
use App\Enums\Role;
use App\Enums\ShipmentType;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Scopes\ActivityScope;
use App\Models\Scopes\PerimeterScope;
use App\Services\Departments\Departments;
use App\Services\Orders\DeliveryDayRule;
use App\Support\PhoneNumber;
use Database\Factories\OrderFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class Order extends Model
{
    /** @use HasFactory<OrderFactory> */
    use BelongsToCompany, HasFactory, SoftDeletes;

    /** Numéro de course : lettre de l'activité, tiret, compteur sur 6 chiffres au moins */
    public const NUMBER_PATTERN = '[EDM]-\\d{6,}';

    /** Ancien code de suivi (courses d'avant les numéros simples) */
    public const LEGACY_CODE_PATTERN = 'LV-[A-Z0-9]{4}-[A-Z0-9]{4}';

    // Alphabet sans caractères ambigus (0/O, 1/I/L) pour les clés des liens de suivi
    private const TRACKING_ALPHABET = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';

    protected $fillable = [
        'company_id',
        'merchant_id',
        'merchant_reference',
        'source',
        'activity',
        'merchant_alerts_muted',
        'received_by_name',
        // Départements du client : qui envoie, vers qui (courrier interne), qui a demandé, remis, reçu
        'department_id',
        'to_department_id',
        'requested_by',
        'handed_by_name',
        'handed_by_role',
        'received_by_role',
        // Destination de l'annuaire (distribution, MAD)
        'destination_id',
        'created_by',
        'pickup_zone_id',
        'pickup_hub_id',
        'pickup_address',
        'pickup_landmark',
        'pickup_contact_name',
        'pickup_phone',
        'pickup_lat',
        'pickup_lng',
        'recipient_id',
        'recipient_name',
        'recipient_phone',
        'recipient_phone2',
        'delivery_zone_id',
        'delivery_address',
        'delivery_landmark',
        'delivery_time',
        'delivery_lat',
        'delivery_lng',
        'delivery_scheduled_date',
        'delivery_time_slot',
        'is_shipping',
        'description',
        'package_size',
        'shipment_type',
        // Plis ou chèques remis ensemble, et envois facturés (le nombre de plis, ou 1 à la course)
        'shipment_quantity',
        // MAD : chèques, plis et colis remis dans la même course [{type, quantity}]
        'shipment_contents',
        // Distribution : courses saisies ensemble (une par type d'envoi)
        'shipment_group',
        // Gardée aujourd'hui malgré l'heure limite ou la journée fermée (administrateur, dispatch)
        'after_cutoff',
        // Pli : ce que c'est (facture, courrier, carte d'invitation…)
        'pli_kind',
        // Valeur déclarée du colis (F CFA) : en cas de perte ou de dommage
        'declared_value',
        'billing_units',
        'delivery_delay',
        'weight_kg',
        'is_fragile',
        'is_express',
        // Distribution, MAD : décharge à faire signer au destinataire, photographiée, puis rendue au client
        'requires_discharge',
        'discharge_note',
        'merchant_note',
        'delivery_fee',
        'surcharges_total',
        'pricing_details',
        'billing_plan_id',
        'billing_basis',
        // Délai interne de distribution (équipe) : échéance calculée à la création
        'internal_due_at',
        'billing_amount',
        'fee_payer',
        'items_amount',
        'cod_amount',
        'max_attempts',
        'delivery_code',
        // Note de suivi de l'équipe, course reconduite
        'follow_up_reason_id',
        'follow_up_note',
        'follow_up_at',
        'follow_up_by',
        'renewed_from_id',
        // Validation par le chef de service (départements)
        'approval_requested_at',
        'approved_at',
        'approved_by',
    ];

    protected $hidden = ['delivery_code'];

    protected function casts(): array
    {
        return [
            'merchant_alerts_muted' => 'boolean',
            'approval_requested_at' => 'datetime',
            'follow_up_at' => 'datetime',
            'label_printed_at' => 'datetime',
            'approved_at' => 'datetime',
            'status' => OrderStatus::class,
            'fee_payer' => FeePayer::class,
            'pricing_details' => 'array',
            'activity' => Activity::class,
            'shipment_type' => ShipmentType::class,
            'delivery_delay' => DeliveryDelay::class,
            'billing_amount' => 'integer',
            'shipment_quantity' => 'integer',
            'shipment_contents' => 'array',
            'after_cutoff' => 'boolean',
            'declared_value' => 'integer',
            'billing_units' => 'integer',
            'internal_due_at' => 'datetime',
            'internal_alert' => 'integer',
            'delivery_code' => 'encrypted',
            'pickup_lat' => 'float',
            'pickup_lng' => 'float',
            'delivery_lat' => 'float',
            'delivery_lng' => 'float',
            'weight_kg' => 'float',
            'is_fragile' => 'boolean',
            'is_express' => 'boolean',
            'requires_discharge' => 'boolean',
            'discharge_returned_at' => 'datetime',
            'is_shipping' => 'boolean',
            'shipping_fee' => 'integer',
            'return_requested' => 'boolean',
            'first_delivery_date' => 'date:Y-m-d',
            'return_cause' => ReturnCause::class,
            'is_test' => 'boolean',
            'delivery_fee' => 'integer',
            'surcharges_total' => 'integer',
            'items_amount' => 'integer',
            'cod_amount' => 'integer',
            'collected_amount' => 'integer',
            'attempts_count' => 'integer',
            'max_attempts' => 'integer',
            'delivery_scheduled_date' => 'date:Y-m-d',
            'confirmed_at' => 'datetime',
            'prepared_at' => 'datetime',
            'picked_up_at' => 'datetime',
            'delivered_at' => 'datetime',
            'delivery_code_unverified_at' => 'datetime',
            'held_since' => 'datetime',
            'lost_at' => 'datetime',
            'hold_escalated_at' => 'datetime',
            'hold_alerted_at' => 'datetime',
            'returned_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'status_changed_at' => 'datetime',
            'unassigned_alerted_at' => 'datetime',
            'unassigned_escalated_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // Périmètre de l'équipe (activités visibles)
        static::addGlobalScope(new ActivityScope);
        static::addGlobalScope(new PerimeterScope);
        static::creating(function (Order $order) {
            $order->tracking_code ??= static::nextNumber($order->activity);
            $order->tracking_token ??= static::generateTrackingToken();
            $order->delivery_code ??= str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT);
            $order->status ??= OrderStatus::Pending;
        });

        // Heure d'entrée dans le statut : base du délai « sans livreur » ; un nouveau statut
        // relance le décompte et les alertes
        static::saving(function (Order $order) {
            // Première date de livraison prévue : fixée une fois, jamais changée par les reports ni la livraison
            $order->first_delivery_date ??= ($order->delivery_scheduled_date ?? $order->created_at ?? now())->toDateString();
            if (! $order->exists || $order->isDirty('status')) {
                $order->status_changed_at = now();
                $order->unassigned_alerted_at = null;
                $order->unassigned_escalated_at = null;
            }
            // Type ou nombre changé à la main : le détail des envois de la course n'est plus à jour
            if ($order->exists && $order->isDirty(['shipment_type', 'shipment_quantity']) && ! $order->isDirty('shipment_contents')) {
                $order->shipment_contents = null;
            }
            // Décharge : distribution et MAD seulement ; sa précision n'a de sens qu'avec elle
            if ($order->activity === Activity::Ecommerce) {
                $order->requires_discharge = false;
            }
            if (! $order->requires_discharge) {
                $order->discharge_note = null;
            }
            // Ce qu'est le pli : seulement pour un pli (ou une course qui en contient)
            if ($order->shipment_type !== ShipmentType::Pli && ! collect($order->shipment_contents ?? [])->contains('type', ShipmentType::Pli->value)) {
                $order->pli_kind = null;
            }
        });
    }

    /**
     * Numéro suivant de l'activité (E-000427) : compteur verrouillé, une ligne par activité.
     * Dans la transaction de la création : une course annulée en cours de route ne laisse pas de trou.
     */
    public static function nextNumber(Activity|string|null $activity): string
    {
        $activity = $activity instanceof Activity ? $activity : (Activity::tryFrom((string) $activity) ?? Activity::Ecommerce);

        $number = DB::transaction(function () use ($activity) {
            DB::table('order_number_counters')->insertOrIgnore(['activity' => $activity->value, 'last_number' => 0]);
            $last = (int) DB::table('order_number_counters')->where('activity', $activity->value)->lockForUpdate()->value('last_number');
            DB::table('order_number_counters')->where('activity', $activity->value)->update(['last_number' => $last + 1]);

            return $last + 1;
        });

        return sprintf('%s-%06d', $activity->orderLetter(), $number);
    }

    /** Clé aléatoire du lien de suivi public : le numéro de course, lui, se devine */
    public static function generateTrackingToken(): string
    {
        do {
            $token = '';
            for ($i = 0; $i < 12; $i++) {
                $token .= self::TRACKING_ALPHABET[random_int(0, strlen(self::TRACKING_ALPHABET) - 1)];
            }
        } while (static::withoutGlobalScopes()->where('tracking_token', $token)->exists());

        return $token;
    }

    /** Ce qui suit « /suivi/ » dans le lien : la clé, ou l'ancien code (aléatoire lui aussi) */
    public function trackingKey(): string
    {
        return $this->tracking_token ?: $this->tracking_code;
    }

    public function trackingPath(): string
    {
        return '/suivi/'.$this->trackingKey();
    }

    /**
     * Course d'un lien de suivi : par sa clé, ou par son ancien code si elle n'a pas de clé.
     * Un numéro de course seul n'ouvre rien (voir matchesRecipientPhone).
     *
     * @param  Builder<Order>  $query
     */
    public function scopeTrackingKey(Builder $query, string $key): void
    {
        $key = mb_strtoupper(trim($key));
        $query->where(fn (Builder $q) => $q->where('tracking_token', $key)
            ->orWhere(fn (Builder $q) => $q->whereNull('tracking_token')->where('tracking_code', $key)));
    }

    /** Les 4 derniers chiffres donnés sont-ils ceux d'un téléphone du destinataire ? */
    public function matchesRecipientPhone(?string $lastDigits): bool
    {
        $given = preg_replace('/\D/', '', (string) $lastDigits);
        if (strlen($given) !== 4) {
            return false;
        }
        foreach ([$this->recipient_phone, $this->recipient_phone2] as $phone) {
            $digits = preg_replace('/\D/', '', (string) $phone);
            if (strlen($digits) >= 8 && hash_equals(substr($digits, -4), $given)) {
                return true;
            }
        }

        return false;
    }

    protected function recipientPhone(): Attribute
    {
        return Attribute::make(set: fn (?string $value) => PhoneNumber::normalize($value) ?? $value);
    }

    protected function recipientPhone2(): Attribute
    {
        return Attribute::make(set: fn (?string $value) => PhoneNumber::normalize($value) ?? $value);
    }

    protected function pickupPhone(): Attribute
    {
        return Attribute::make(set: fn (?string $value) => PhoneNumber::normalize($value) ?? $value);
    }

    public function billingPlan(): BelongsTo
    {
        return $this->belongsTo(BillingPlan::class);
    }

    public function merchant(): BelongsTo
    {
        return $this->belongsTo(Merchant::class);
    }

    /** Département du client qui envoie la course */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /** Destination de l'annuaire */
    public function destination(): BelongsTo
    {
        return $this->belongsTo(Destination::class);
    }

    /** Département destinataire (courrier interne) */
    public function toDepartment(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'to_department_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function recipient(): BelongsTo
    {
        return $this->belongsTo(Recipient::class);
    }

    public function pickupZone(): BelongsTo
    {
        return $this->belongsTo(Zone::class, 'pickup_zone_id');
    }

    public function deliveryZone(): BelongsTo
    {
        return $this->belongsTo(Zone::class, 'delivery_zone_id');
    }

    /** Note de suivi de l'équipe (« En attente de l'adresse »…) */
    public function followUpReason(): BelongsTo
    {
        return $this->belongsTo(IncidentReason::class, 'follow_up_reason_id');
    }

    public function followUpAuthor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'follow_up_by');
    }

    /** Course dont celle-ci est la reconduction */
    public function renewedFrom(): BelongsTo
    {
        return $this->belongsTo(self::class, 'renewed_from_id');
    }

    /** Mise en attente par une note de suivi : pas d'assignation automatique */
    public function isOnHold(): bool
    {
        return $this->follow_up_reason_id !== null && (bool) $this->loadMissing('followUpReason')->followUpReason?->holds;
    }

    /** Compte du client qui a validé la demande (chef de service, gérant) */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /** Demande d'un agent qui attend l'accord du chef de son service */
    public function awaitingApproval(): bool
    {
        return $this->approval_requested_at !== null && $this->approved_at === null && $this->status === OrderStatus::Pending;
    }

    public function pickupHub(): BelongsTo
    {
        return $this->belongsTo(Hub::class, 'pickup_hub_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class)->orderBy('id');
    }

    public function pickupCourier(): BelongsTo
    {
        return $this->belongsTo(Courier::class, 'pickup_courier_id');
    }

    public function deliveryCourier(): BelongsTo
    {
        return $this->belongsTo(Courier::class, 'delivery_courier_id');
    }

    public function returnCourier(): BelongsTo
    {
        return $this->belongsTo(Courier::class, 'return_courier_id');
    }

    public function returnSlip(): BelongsTo
    {
        return $this->belongsTo(ReturnSlip::class);
    }

    /** Bon de remise des décharges (décharge signée rendue au client) */
    public function dischargeSlip(): BelongsTo
    {
        return $this->belongsTo(DischargeSlip::class);
    }

    /**
     * Livreur qui a le colis en main (pas encore rendu au dépôt, livré ou retourné).
     */
    public function holder(): BelongsTo
    {
        return $this->belongsTo(Courier::class, 'held_by_courier_id');
    }

    /**
     * Le colis passe dans les mains d'un livreur, ou revient au dépôt (null).
     */
    public function handTo(?int $courierId): void
    {
        if ($courierId === $this->held_by_courier_id) {
            return;
        }

        $this->held_by_courier_id = $courierId;
        $this->held_since = $courierId ? now() : null;
        $this->hold_alerted_at = null;
        $this->hold_escalated_at = null;
    }

    /**
     * Le colis repart chez le client. La première raison reste (un colis refusé par le destinataire reste
     * « refusé » même si l'agence organise ensuite le retour).
     */
    public function markForReturn(ReturnCause $cause): void
    {
        if (! $this->return_requested || $this->return_cause === null) {
            $this->return_cause = $cause;
        }
        $this->return_requested = true;
    }

    public function cancelledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by_id');
    }

    public function lastIncidentReason(): BelongsTo
    {
        return $this->belongsTo(IncidentReason::class, 'last_incident_reason_id');
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(OrderAssignment::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(OrderEvent::class);
    }

    /** Reports et retours signalés par les livreurs, à valider ou déjà décidés */
    public function proposals(): HasMany
    {
        return $this->hasMany(OrderProposal::class);
    }

    /** Consignes du destinataire signalées par le livreur (événements « information » : heure, repère, tiers…) */
    public function instructionEvents(): HasMany
    {
        return $this->hasMany(OrderEvent::class)->where('type', 'note')
            ->whereIn('incident_reason_id', IncidentReason::query()->withoutGlobalScopes()->where('effect', 'note')->select('id'))
            ->orderBy('id');
    }

    /** Report ou retour du livreur en attente de validation (équipe ou client) */
    public function pendingProposal(): HasOne
    {
        return $this->hasOne(OrderProposal::class)->where('status', OrderProposal::PENDING)->latestOfMany();
    }

    public function cashCollection(): HasOne
    {
        return $this->hasOne(CashCollection::class);
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(OrderExpense::class);
    }

    /** Notes du livreur sur cette course (client, équipe, destinataire) */
    public function courierRatings(): HasMany
    {
        return $this->hasMany(CourierRating::class);
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(OrderAttachment::class);
    }

    /**
     * Dernière décision prise par le client sur un colis non livré : report ou retour demandé.
     */
    public function merchantDecision(): HasOne
    {
        return $this->hasOne(OrderEvent::class)->ofMany(['id' => 'max'], fn (Builder $q) => $q
            ->whereIn('actor_role', Role::values(Role::merchant()))
            ->where(fn (Builder $q) => $q->where('type', OrderEventType::ReturnRequested->value)
                ->orWhere(fn (Builder $q) => $q->where('type', OrderEventType::StatusChanged->value)->where('to_status', OrderStatus::Rescheduled->value))));
    }

    /**
     * Une décision est-elle attendue ? Échec de livraison sans retour demandé, sans report
     * et sans livreur reparti : la file « À décider » de l'agence et « À régler » du client.
     */
    public function needsDecision(): bool
    {
        return $this->status === OrderStatus::DeliveryFailed
            && ! $this->return_requested
            && ! $this->assignments()->active()->exists();
    }

    /**
     * Report encore modifiable (nouvelle date ou retour) : aucun livreur n'est reparti avec le colis.
     */
    public function decisionEditable(): bool
    {
        return $this->status === OrderStatus::Rescheduled && ! $this->assignments()->active()->exists();
    }

    /** Même règle, en requête */
    public function scopeNeedingDecision(Builder $query): Builder
    {
        return $query->where('status', OrderStatus::DeliveryFailed)
            ->where('return_requested', false)
            ->whereDoesntHave('assignments', fn ($q) => $q->active());
    }

    /** Jour de livraison : la date prévue, sinon le jour de création */
    public const DELIVERY_DAY_SQL = 'COALESCE(DATE(orders.delivery_scheduled_date), DATE(orders.created_at))';

    /**
     * Courses d'une période, selon leur jour de livraison (« delivery ») ou leur jour de création (« created ») :
     * une course reportée de lundi à mercredi passe au mercredi.
     */
    public function scopeForPeriod(Builder $query, ?string $from, ?string $to, string $basis = 'created'): Builder
    {
        if ($basis !== 'delivery') {
            // Bornes sur created_at lui-même (et non DATE(created_at)) : l'index (company_id, created_at) sert
            return $query
                ->when($from, fn ($q) => $q->where('orders.created_at', '>=', Carbon::parse($from)->startOfDay()))
                ->when($to, fn ($q) => $q->where('orders.created_at', '<', Carbon::parse($to)->addDay()->startOfDay()));
        }

        // Comparaison sur l'expression exacte : index fonctionnel orders_company_delivery_day_index (PostgreSQL)
        return $query
            ->when($from, fn ($q) => $q->whereRaw(self::DELIVERY_DAY_SQL.' >= ?', [$from]))
            ->when($to, fn ($q) => $q->whereRaw(self::DELIVERY_DAY_SQL.' <= ?', [$to]));
    }

    /**
     * Courses dues au plus tard ce jour-là (jour de livraison passé ou égal) : le travail du jour et les retards.
     */
    public function scopeDueBy(Builder $query, string $day): Builder
    {
        return $query->whereRaw(self::DELIVERY_DAY_SQL.' <= ?', [$day]);
    }

    /**
     * Courses d'un jour pour la liste de l'agence : celles à livrer ce jour-là. Aujourd'hui, s'y ajoutent les
     * courses d'avant encore dans leur règle (lot pas échu, MAD) ; les autres retards sont dans « Courses non traitées ».
     */
    public function scopeOfDay(Builder $query, string $day, ?Company $company = null): Builder
    {
        $today = today()->toDateString();

        return $query->where(fn (Builder $q) => $q->whereRaw(self::DELIVERY_DAY_SQL.' = ?', [$day])
            ->when($day === $today, fn (Builder $q) => $q->orWhere(fn (Builder $q) => $q->carried($company, $today))));
    }

    /**
     * Non traitées : jour de livraison dépassé, course pas terminée et plus dans la règle de son activité
     * (Réglages › Courses, « Livraisons du jour ») : jour même (e-commerce) dès le lendemain, distribution après
     * l'échéance de son lot (sans lot : dès le lendemain), sans limite (MAD) jamais.
     */
    public function scopeUntreated(Builder $query, ?Company $company = null, ?string $today = null): Builder
    {
        $today ??= today()->toDateString();

        return $query->whereRaw(self::DELIVERY_DAY_SQL.' < ?', [$today])
            ->whereNotIn('orders.status', self::finalStatuses())
            ->whereNot(fn (Builder $q) => self::stillInRule($q, $company, $today));
    }

    /** Statuts d'un colis pas encore parti chez le livreur (ramassage pas commencé) */
    public const NOT_PICKED_STATUSES = [OrderStatus::Confirmed, OrderStatus::PickupAssigned];

    /**
     * À reporter : jour de livraison passé et colis pas encore ramassé (ramassage pas commencé). Cachées chez les
     * livreurs et hors de l'assignation tant que la date n'est pas actualisée (dispatch ou e-commerçant).
     */
    public function scopeToReschedule(Builder $query, string $today): Builder
    {
        return $query->whereIn('orders.status', OrderStatus::values(self::NOT_PICKED_STATUSES))
            ->whereNull('orders.pickup_hub_id')
            ->where('orders.return_requested', false)
            ->whereRaw(self::DELIVERY_DAY_SQL.' < ?', [$today]);
    }

    /** Tout sauf les courses à reporter (voir scopeToReschedule) */
    public function scopeWithoutToReschedule(Builder $query, string $today): Builder
    {
        return $query->where(fn ($q) => $q->whereNotIn('orders.status', OrderStatus::values(self::NOT_PICKED_STATUSES))
            ->orWhereNotNull('orders.pickup_hub_id')
            ->orWhere('orders.return_requested', true)
            ->orWhereRaw(self::DELIVERY_DAY_SQL.' >= ?', [$today]));
    }

    /** Colis ramassés (chez un livreur ou au dépôt) : à renvoyer ou à reporter quand leur date est dépassée */
    public const PICKED_LATE_STATUSES = [
        OrderStatus::PickedUp, OrderStatus::AtHub, OrderStatus::DeliveryAssigned, OrderStatus::DeliveryFailed, OrderStatus::Rescheduled,
    ];

    /**
     * À décider : ramassé, date de livraison dépassée selon la règle de son activité (lot de distribution échu,
     * jamais la MAD), retour pas encore décidé, hors commandes d'entrepôt.
     */
    public function scopePickedLate(Builder $query, ?Company $company = null): Builder
    {
        return $query->untreated($company)
            ->whereIn('orders.status', OrderStatus::values(self::PICKED_LATE_STATUSES))
            ->where('orders.return_requested', false)
            ->whereNull('orders.pickup_hub_id');
    }

    /** Colis récupéré dont le retour peut être organisé (jamais une course livrée, annulée, perdue ou déjà rendue) */
    public const RETURNABLE_STATUSES = [
        OrderStatus::PickedUp, OrderStatus::AtHub, OrderStatus::DeliveryAssigned,
        OrderStatus::DeliveryFailed, OrderStatus::Rescheduled, OrderStatus::ReturnAssigned,
    ];

    /**
     * Colis à rendre : retour demandé, colis récupéré, pas encore sur un bon de retour, hors commandes d'entrepôt.
     * Même règle partout : Retours clients, file « À retourner », compteurs.
     */
    public function scopeToGiveBack(Builder $query): Builder
    {
        return $query->where('orders.return_requested', true)
            ->whereNull('orders.return_slip_id')
            ->whereNull('orders.pickup_hub_id')
            ->whereIn('orders.status', OrderStatus::values(self::RETURNABLE_STATUSES));
    }

    /** Colis à reporter (voir scopeToReschedule) */
    public function needsReschedule(string $today): bool
    {
        return in_array($this->status, self::NOT_PICKED_STATUSES, true) && $this->pickup_hub_id === null && ! $this->return_requested
            && ($this->delivery_scheduled_date ?? $this->created_at)->toDateString() < $today;
    }

    public function rescheduleRequest(): BelongsTo
    {
        return $this->belongsTo(RescheduleRequest::class);
    }

    /**
     * Encore dans sa règle malgré un jour de livraison passé : lot de distribution pas encore échu, MAD.
     * Ces courses restent dans le travail du jour.
     */
    public function scopeCarried(Builder $query, ?Company $company = null, ?string $today = null): Builder
    {
        $today ??= today()->toDateString();

        return $query->whereRaw(self::DELIVERY_DAY_SQL.' < ?', [$today])
            ->whereNotIn('orders.status', self::finalStatuses())
            ->where(fn (Builder $q) => self::stillInRule($q, $company, $today));
    }

    /** @return list<string> */
    public static function finalStatuses(): array
    {
        return OrderStatus::values(array_filter(OrderStatus::cases(), fn (OrderStatus $s) => $s->isFinal()));
    }

    // Activités sans limite, ou distribution d'un lot dont l'échéance n'est pas passée (jamais NULL : NOT reste sûr)
    private static function stillInRule(Builder $query, ?Company $company, string $today): void
    {
        $company ??= ($id = auth()->user()?->company_id) ? Company::query()->find($id) : null;
        $rules = app(DeliveryDayRule::class)->for($company);
        $free = array_keys(array_filter($rules, fn (string $r) => $r === 'none'));
        $lot = array_keys(array_filter($rules, fn (string $r) => $r === 'within_delay'));

        $query->whereRaw('1 = 0')
            ->when($free !== [], fn (Builder $q) => $q->orWhereIn('orders.activity', $free))
            ->when($lot !== [], fn (Builder $q) => $q->orWhere(fn (Builder $q) => $q->whereIn('orders.activity', $lot)
                ->whereNotNull('orders.billing_plan_id')
                ->whereIn('orders.billing_plan_id', BillingPlan::withoutGlobalScopes()->lots()->whereDate('lot_due_on', '>=', $today)->select('id'))));
    }

    public function activeAssignment(AssignmentType $type): ?OrderAssignment
    {
        return $this->assignments()->active()->where('type', $type->value)->latest('id')->first();
    }

    /**
     * Courses visibles par un utilisateur : toute l'entreprise pour le personnel,
     * celles du client pour ses comptes, celles qui lui ont été assignées pour un livreur.
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->merchant_id !== null) {
            // Employé limité à ses départements : les courses qu'ils envoient ou reçoivent, et celles qu'il a créées
            // (parties du siège, par exemple)
            $departments = app(Departments::class)->scopeFor($user);

            return $query->where('merchant_id', $user->merchant_id)
                ->when($departments !== null, fn ($q) => $q->where(fn ($q) => $q->whereIn('department_id', $departments)->orWhereIn('to_department_id', $departments)->orWhere('created_by', $user->id)));
        }

        if ($user->isCourier()) {
            return $query->whereHas('assignments', fn ($q) => $q->where('courier_id', $user->courier?->id ?? 0)
                ->whereNotIn('status', [AssignmentStatus::Refused->value, AssignmentStatus::Cancelled->value]));
        }

        return $query;
    }

    /**
     * Total à encaisser auprès du destinataire.
     */
    public static function computeCodAmount(int $itemsAmount, int $fees, FeePayer $payer): int
    {
        return $itemsAmount + ($payer === FeePayer::Recipient ? $fees : 0);
    }

    /**
     * Libellé du statut : un colis d'une zone d'expédition « livré » a été remis au transporteur.
     */
    public function statusLabel(): string
    {
        return match (true) {
            $this->is_shipping && $this->status === OrderStatus::Delivered => 'Expédié',
            $this->fromWarehouse() && $this->status === OrderStatus::Confirmed => 'À préparer',
            $this->fromWarehouse() && $this->status === OrderStatus::AtHub => 'Préparé au dépôt',
            $this->fromWarehouse() && $this->status === OrderStatus::Returned => 'Remis en stock',
            default => $this->status->label(),
        };
    }

    /**
     * Commande préparée dans un entrepôt de l'entreprise : pas de ramassage chez le client.
     */
    public function fromWarehouse(): bool
    {
        return $this->pickup_hub_id !== null;
    }

    public function totalFees(): int
    {
        return $this->delivery_fee + $this->surcharges_total;
    }
}
