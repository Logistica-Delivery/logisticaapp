<?php

namespace App\Http\Resources\V1;

use App\Enums\OrderEventType;
use App\Enums\OrderStatus;
use App\Enums\ShipmentType;
use App\Models\Department;
use App\Models\Order;
use App\Services\Departments\Departments;
use App\Services\Departments\DepartmentSettings;
use App\Services\Labels\LabelSettings;
use App\Services\Orders\ActivityOptions;
use App\Services\Orders\AwaitingCourier;
use App\Services\Orders\Cancellations;
use App\Services\Orders\OrderProposals;
use App\Services\Orders\OrderService;
use App\Services\Orders\Reschedules;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Order
 */
class OrderResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $user = $request->user();
        $isCourier = $user?->isCourier() ?? false;

        return [
            'id' => $this->id,
            'tracking_code' => $this->tracking_code,
            // Clé du lien de suivi public (« /suivi/… ») : le numéro de course seul n'ouvre pas la page
            'tracking_key' => $this->trackingKey(),
            // Colis sur un bon de retour : remis depuis l'écran du bon
            'return_slip_id' => $this->return_slip_id,
            'merchant_reference' => $this->merchant_reference,
            'source' => $this->source,
            // E-commerce, distribution ou MAD
            'activity' => $this->activity?->value,
            'activity_label' => $this->activity?->label(),
            // Délai interne (équipe seulement) : échéance, risque de retard, en retard
            ...($request->user()?->merchant_id === null && $this->internal_due_at ? [
                'internal_due_at' => $this->internal_due_at,
                'internal_late' => ! $this->status->isFinal() && $this->internal_due_at->isPast(),
                'internal_risk' => ! $this->status->isFinal() && ! $this->internal_due_at->isPast() && (int) $this->internal_alert >= 1,
            ] : []),
            'status' => $this->status,
            'status_label' => $this->statusLabel(),
            'merchant_id' => $this->merchant_id,
            'merchant' => $this->whenLoaded('merchant', fn () => [
                'id' => $this->merchant->id,
                'business_name' => $this->merchant->business_name,
                'phone' => $this->merchant->phone,
            ]),

            'pickup' => [
                'hub_id' => $this->pickup_hub_id,
                'hub_name' => $this->whenLoaded('pickupHub', fn () => $this->pickupHub?->name),
                'zone_id' => $this->pickup_zone_id,
                'zone_name' => $this->whenLoaded('pickupZone', fn () => $this->pickupZone->name),
                'address' => $this->pickup_address,
                'landmark' => $this->pickup_landmark,
                'contact_name' => $this->pickup_contact_name,
                'phone' => $this->pickup_phone,
                'lat' => $this->pickup_lat,
                'lng' => $this->pickup_lng,
            ],
            'recipient' => [
                'id' => $this->recipient_id,
                'name' => $this->recipient_name,
                'phone' => $this->recipient_phone,
                'phone2' => $this->recipient_phone2,
            ],
            'delivery' => [
                'zone_id' => $this->delivery_zone_id,
                'zone_name' => $this->whenLoaded('deliveryZone', fn () => $this->deliveryZone->name),
                'address' => $this->delivery_address,
                'landmark' => $this->delivery_landmark,
                'lat' => $this->delivery_lat,
                'lng' => $this->delivery_lng,
                'scheduled_date' => $this->delivery_scheduled_date?->toDateString(),
                // Première date prévue, figée (la date de livraison suit les reports et devient le jour de la livraison)
                'first_date' => $this->first_delivery_date?->toDateString(),
                'time_slot' => $this->delivery_time_slot,
                // Heure précise demandée par le client (« 17:30 »)
                'time' => $this->delivery_time,
            ],
            // Commande préparée à l'entrepôt : pas de ramassage
            'from_warehouse' => $this->fromWarehouse(),
            'prepared_at' => $this->prepared_at,
            'items' => $this->whenLoaded('items', fn () => $this->items->map(fn ($item) => [
                'id' => $item->id,
                'product_id' => $item->product_id,
                'label' => $item->label,
                'quantity' => $item->quantity,
                'unit_price' => $item->unit_price,
                'stock_state' => $item->stock_state,
            ])),
            // Zone d'expédition : colis déposé à une gare ou chez un transporteur
            'is_shipping' => $this->is_shipping,
            'shipping' => $this->when($this->is_shipping, fn () => [
                'fee' => $this->shipping_fee,
                'carrier' => $this->shipping_carrier,
                'reference' => $this->shipping_reference,
                'fee_estimate' => $this->relationLoaded('deliveryZone') ? $this->deliveryZone?->shipping_fee_estimate : null,
            ]),
            'package' => [
                'description' => $this->description,
                'size' => $this->package_size,
                'weight_kg' => $this->weight_kg,
                'is_fragile' => $this->is_fragile,
                'is_express' => $this->is_express,
                // Distribution, MAD : décharge à faire signer au destinataire, puis rendue au client
                'requires_discharge' => (bool) $this->requires_discharge,
                'discharge_note' => $this->discharge_note,
                'discharge_returned_at' => $this->discharge_returned_at,
                'discharge_slip_id' => $this->discharge_slip_id,
                'merchant_note' => $this->merchant_note,
                // Clients sous formule : pli, colis ou chèque, délai souhaité
                'shipment_type' => $this->shipment_type?->value,
                'shipment_type_label' => $this->shipment_type?->label(),
                // Plis ou chèques remis ensemble (1 : un seul envoi)
                'shipment_quantity' => (int) ($this->shipment_quantity ?? 1),
                // Chèques, plis et colis remis dans la même course (vide : un seul type)
                'shipment_contents' => array_map(fn (array $c) => [
                    'type' => $c['type'],
                    'label' => ShipmentType::tryFrom($c['type'])?->label(),
                    'quantity' => (int) $c['quantity'],
                ], $this->shipment_contents ?? []),
                // Anciennes courses de distribution saisies ensemble (une par type d'envoi)
                'shipment_group' => $this->shipment_group,
                // Pli : ce que c'est (facture, courrier, carte d'invitation…)
                'pli_kind' => $this->pli_kind,
                // Valeur déclarée du colis (F CFA)
                'declared_value' => $this->declared_value,
                'delivery_delay' => $this->delivery_delay?->value,
            ],
            // Distribution, MAD : rien à encaisser, la course passe sur la facture du mois
            // Gardée aujourd'hui malgré l'heure limite (administrateur, dispatch) et toujours prévue ce jour-là
            'after_cutoff' => (bool) $this->after_cutoff
                && $this->delivery_scheduled_date?->toDateString() === $this->first_delivery_date?->toDateString(),
            'billed_monthly' => in_array($this->activity, ActivityOptions::ACTIVITIES, true),
            // Preuve de remise demandée au livreur (réglages de l'entreprise ou du contrat), et celle reçue
            // (accusé de réception sur l'étiquette : sa photo est demandée)
            // Étiquette : imprimée (quand, combien de fois) ; fiche de la course : réglages (qui imprime, champs, format)
            'label' => [
                'printed_at' => $this->label_printed_at,
                'print_count' => (int) $this->label_print_count,
                'settings' => $this->relationLoaded('events')
                    ? app(LabelSettings::class)->for($this->company, $this->merchant) : null,
            ],
            'proof' => $this->when(in_array($this->activity, ActivityOptions::ACTIVITIES, true), fn () => app(ActivityOptions::class)->proof($this->resource) ?? []),
            'received_by_name' => $this->received_by_name,
            // Départements du client : qui envoie, vers lequel (courrier interne), qui a demandé, remis et reçu ;
            // ce que le livreur doit relever (réglages du client)
            'department' => $this->department_id ? $this->departmentBrief($this->resource->loadMissing('department')->department) : null,
            'to_department' => $this->to_department_id ? $this->departmentBrief($this->resource->loadMissing('toDepartment')->toDepartment) : null,
            // Destination de l'annuaire : position confirmée sur place (le livreur va droit à la porte)
            'destination' => $this->destination_id ? $this->destinationBrief() : null,
            'requested_by' => $this->requested_by,
            'handed_by_name' => $this->handed_by_name,
            'handed_by_role' => $this->handed_by_role,
            'received_by_role' => $this->received_by_role,
            'department_proof' => $this->when($this->department_id !== null || $this->to_department_id !== null, fn () => array_intersect_key(
                app(DepartmentSettings::class)->for($this->resource->loadMissing('merchant')->merchant),
                array_flip(['handover_name', 'handover_signature', 'received_role', 'slips']),
            )),
            // Distribution ponctuelle : le lot de la course (missions du livreur regroupées)
            'lot' => $this->when($this->relationLoaded('billingPlan') && $this->billingPlan?->formula->isLot(), fn () => [
                'id' => $this->billingPlan->id,
                'name' => $this->billingPlan->lotName(),
            ]),
            // Facturée sur la facture du mois du client (distribution, MAD) : comment
            'billing' => $this->billing_plan_id ? [
                'basis' => $this->billing_basis,
                'label' => $this->pricing_details['billing']['label'] ?? null,
                'amount' => $this->billing_amount,
                // Plusieurs types d'envoi : une ligne par type (envoi, base, libellé, montant, envois comptés)
                'lines' => array_map(fn (array $l) => [
                    'type' => $l['type'] ?? null,
                    'quantity' => (int) ($l['quantity'] ?? 1),
                    'basis' => $l['basis'] ?? null,
                    'label' => $l['label'] ?? null,
                    'amount' => (int) ($l['amount'] ?? 0),
                    'units' => (int) ($l['units'] ?? 1),
                ], $this->pricing_details['billing']['lines'] ?? []),
            ] : null,
            'amounts' => [
                'delivery_fee' => $this->delivery_fee,
                'surcharges_total' => $this->surcharges_total,
                'total_fees' => $this->totalFees(),
                'surcharges' => $this->pricing_details['surcharges'] ?? [],
                'fee_payer' => $this->fee_payer,
                'items_amount' => $this->items_amount,
                'cod_amount' => $this->cod_amount,
                'collected_amount' => $this->collected_amount,
            ],
            // Le code de livraison est communiqué au destinataire par le client
            // (puis par WhatsApp en phase 3) ; jamais au livreur.
            'delivery_code' => $this->when(! $isCourier, fn () => $this->delivery_code),

            'pickup_courier' => $this->whenLoaded('pickupCourier', fn () => $this->courierSummary($this->pickupCourier)),
            'delivery_courier' => $this->whenLoaded('deliveryCourier', fn () => $this->courierSummary($this->deliveryCourier)),
            'return_courier' => $this->whenLoaded('returnCourier', fn () => $this->courierSummary($this->returnCourier)),
            // Garde du colis : visible du personnel uniquement
            'held_by' => $this->when($user?->merchant_id === null && $this->relationLoaded('holder'), fn () => $this->holder ? [
                ...$this->courierSummary($this->holder),
                'since' => $this->held_since,
            ] : null),
            // Sans livreur de ramassage ou de livraison : depuis quand, en retard ou non (dispatch)
            'awaiting_courier' => $this->when(
                $user?->merchant_id === null && ! $isCourier && $user?->company !== null,
                fn () => app(AwaitingCourier::class)->describe($this->resource, $user->company),
            ),
            'attempts_count' => $this->attempts_count,
            'max_attempts' => $this->max_attempts,
            // Colis non livré : décision attendue, ou décision déjà prise par le client
            'needs_decision' => $this->needsDecision(),
            // Consignes du destinataire signalées par le livreur : heure, tiers, lieu de rencontre, repère…
            'instructions' => $this->whenLoaded('instructionEvents', fn () => $this->instructionEvents
                ->filter(fn ($e) => $user?->merchant_id === null || $e->visible_to_merchant)
                ->map(fn ($e) => [
                    'id' => $e->id,
                    'label' => $e->incidentReason?->label,
                    'note' => $e->note,
                    'by' => $e->actor_name,
                    'at' => $e->created_at,
                ])->values()),
            // Report ou retour signalé par le livreur, à valider par l'équipe ou le client (fiche de la course)
            'proposal' => $this->whenLoaded('pendingProposal', fn () => $this->pendingProposal ? [
                ...$this->pendingProposal->present(),
                'can_decide' => $request->user() !== null && OrderProposals::canDecide($request->user(), $this->resource),
            ] : null),
            // Note de suivi de l'équipe : tout pour l'équipe ; au client, seulement celles qu'on lui montre
            'follow_up' => $this->followUp($request),
            // Course reconduite à partir d'une autre
            'renewed_from' => $this->renewed_from_id ? ['id' => $this->renewed_from_id, 'tracking_code' => $this->resource->loadMissing('renewedFrom')->renewedFrom?->tracking_code] : null,
            // Demande d'un agent : validation par le chef de son service (départements)
            'approval' => $this->approval_requested_at ? [
                'awaiting' => $this->resource->awaitingApproval(),
                'requested_at' => $this->approval_requested_at,
                'approved_at' => $this->approved_at,
                'approved_by' => $this->approved_by ? $this->resource->loadMissing('approver')->approver?->name : null,
                'can_decide' => $request->user() && $this->resource->awaitingApproval() && app(Departments::class)->canApprove($request->user(), $this->resource),
            ] : null,
            // Modification : possible ou non (statut), et champs verrouillés avec leur raison (après le ramassage, entrepôt)
            'edit' => $this->editability(),
            'decision_editable' => $this->decisionEditable(),
            'merchant_decision' => $this->whenLoaded('merchantDecision', fn () => $this->merchantDecisionSummary()),
            'return_requested' => $this->return_requested,
            // Pourquoi le colis repart : refusé, tentatives épuisées, décidé par l'agence, demandé par le client
            'return_cause' => $this->return_requested ? $this->return_cause?->value : null,
            'return_cause_label' => $this->return_requested ? ($request->user()?->merchant_id !== null ? $this->return_cause?->merchantLabel() : $this->return_cause?->label()) : null,
            'last_incident' => $this->whenLoaded('lastIncidentReason', fn () => $this->lastIncidentReason ? [
                'id' => $this->lastIncidentReason->id,
                'label' => $this->lastIncidentReason->label,
            ] : null),
            'cancel_reason' => $this->cancel_reason,
            // Qui a annulé (client ou équipe, personne, rôle) et pourquoi
            'cancellation' => Cancellations::describe($this->resource),
            // Colis pas ramassé à sa date : à reporter, et demande de nouvelle date en cours
            'to_reschedule' => $this->resource->needsReschedule(today()->toDateString()),
            'reschedule' => Reschedules::describe($this->resource),
            'lost_at' => $this->lost_at,
            'lost_reason' => $this->lost_reason,

            'events' => OrderEventResource::collection($this->whenLoaded('events')),
            'expenses' => OrderExpenseResource::collection($this->whenLoaded('expenses')),
            'assignments' => $this->when(
                $user?->merchant_id === null,
                fn () => OrderAssignmentResource::collection($this->whenLoaded('assignments')),
            ),

            'confirmed_at' => $this->confirmed_at,
            'picked_up_at' => $this->picked_up_at,
            'delivered_at' => $this->delivered_at,
            // Livrée hors connexion avec un code client incorrect, pas encore vérifiée
            'delivery_code_unverified_at' => $this->when($user?->merchant_id === null, fn () => $this->delivery_code_unverified_at),
            'returned_at' => $this->returned_at,
            'cancelled_at' => $this->cancelled_at,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }

    /**
     * Décision du client encore d'actualité (report en cours, retour pas encore parti).
     *
     * @return array{kind: string, date: ?string, by: ?string, at: mixed}|null
     */
    private function merchantDecisionSummary(): ?array
    {
        $event = $this->merchantDecision;
        if (! $event) {
            return null;
        }

        $redeliver = $event->to_status === OrderStatus::Rescheduled && $this->status === OrderStatus::Rescheduled;
        $return = $event->type === OrderEventType::ReturnRequested && $this->return_requested
            && ! in_array($this->status, [OrderStatus::ReturnAssigned, OrderStatus::Returning, OrderStatus::Returned], true);

        return $redeliver || $return ? [
            'kind' => $redeliver ? 'redeliver' : 'return',
            'date' => $redeliver ? $event->rescheduled_to?->toDateString() : null,
            'by' => $event->actor_name,
            'at' => $event->created_at,
        ] : null;
    }

    /**
     * @return array{allowed: bool, reason: ?string, locked: object}
     */
    private function editability(): array
    {
        $edit = OrderService::editability($this->resource);

        return [...$edit, 'locked' => (object) $edit['locked']];
    }

    private function courierSummary($courier): ?array
    {
        return $courier ? [
            'id' => $courier->id,
            'name' => $courier->user?->name,
            'phone' => $courier->user?->phone,
        ] : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function departmentBrief(?Department $department): ?array
    {
        return $department ? [
            'id' => $department->id,
            'name' => $department->name,
            'code' => $department->code,
            'label' => $department->label(),
            'location' => $department->location,
            'manager_name' => $department->manager_name,
            'phone' => $department->phone,
            'cost_center' => $department->cost_center,
        ] : null;
    }

    /** @return array<string, mixed>|null */
    private function followUp(Request $request): ?array
    {
        $reason = $this->follow_up_reason_id ? $this->resource->loadMissing('followUpReason')->followUpReason : null;
        if ($reason === null) {
            return null;
        }
        $staff = $request->user()?->merchant_id === null && ! $request->user()?->isCourier();
        if (! $staff && ! $reason->visible_to_client) {
            return null;
        }

        return [
            'reason_id' => $reason->id,
            'label' => $reason->label,
            'note' => $this->follow_up_note,
            'holds' => (bool) $reason->holds,
            'at' => $this->follow_up_at,
            'by' => $staff ? $this->resource->loadMissing('followUpAuthor')->followUpAuthor?->name : null,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function destinationBrief(): ?array
    {
        $d = $this->resource->loadMissing('destination')->destination;

        return $d ? [
            'id' => $d->id,
            'label' => $d->label(),
            'has_location' => $d->hasLocation() && ! $d->location_conflict,
            'located_at' => $d->located_at,
            'location_source' => $d->location_source,
            'deliveries_count' => $d->deliveries_count,
            // Consignes permanentes de l'adresse, rappelées au livreur à chaque livraison
            'instructions' => $d->instructions,
        ] : null;
    }
}
