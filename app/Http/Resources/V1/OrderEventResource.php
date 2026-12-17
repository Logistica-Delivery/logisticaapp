<?php

namespace App\Http\Resources\V1;

use App\Models\OrderEvent;
use App\Services\Orders\EditLabels;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin OrderEvent
 */
class OrderEventResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $meta = $this->meta ?? [];

        // Le client ne voit pas les identifiants internes
        if ($request->user()?->merchant_id !== null) {
            $meta = array_intersect_key($meta, array_flip(['type', 'type_label', 'courier_name', 'changes', 'collected_amount', 'source', 'shipping_fee', 'shipping_carrier', 'shipping_reference', 'channel']));
        }

        // Modifications en clair : libellés, zones par leur nom, montants en francs
        if (is_array($meta['changes'] ?? null)) {
            $meta['changes_text'] = EditLabels::describe($meta['changes']);
        }

        return [
            'id' => $this->id,
            'type' => $this->type,
            'from_status' => $this->from_status,
            'from_status_label' => $this->from_status?->label(),
            'to_status' => $this->to_status,
            'to_status_label' => isset($meta['shipping_carrier']) ? 'Expédié' : $this->to_status?->label(),
            'incident_reason' => $this->incident_reason_id ? [
                'id' => $this->incident_reason_id,
                'label' => $this->incidentReason?->label,
            ] : null,
            'rescheduled_to' => $this->rescheduled_to?->toDateString(),
            'note' => $this->note,
            'actor_type' => $this->actor_type,
            'actor_name' => $this->actor_name,
            'actor_role' => $this->actor_role,
            'lat' => $this->lat,
            'lng' => $this->lng,
            'meta' => (object) $meta,
            'attachments' => $this->whenLoaded('attachments', fn () => $this->attachments->map(fn ($a) => [
                'id' => $a->id,
                'type' => $a->type,
                'url' => route('v1.orders.attachments.show', [$this->order_id, $a->id], false),
                // Photo d'origine, avant le scanner : pour l'équipe seulement (valeur de preuve)
                'original_url' => $a->original_path !== null && $request->user()?->merchant_id === null
                    ? route('v1.orders.attachments.show', [$this->order_id, $a->id, 'original' => 1], false) : null,
                'scan' => $a->meta ? collect($a->meta)->only(['scanned', 'mode', 'quality', 'taken_at', 'overridden'])->all() : null,
                // Lieu de la prise (position du téléphone) : pour l'équipe seulement
                'taken_where' => isset($a->meta['lat'], $a->meta['lng']) && $request->user()?->merchant_id === null
                    ? ['lat' => $a->meta['lat'], 'lng' => $a->meta['lng'], 'accuracy' => $a->meta['accuracy'] ?? null] : null,
            ])),
            'visible_to_merchant' => $this->visible_to_merchant,
            'created_at' => $this->created_at,
        ];
    }
}
