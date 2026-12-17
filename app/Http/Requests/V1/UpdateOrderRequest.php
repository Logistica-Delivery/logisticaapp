<?php

namespace App\Http\Requests\V1;

use App\Enums\Activity;
use App\Enums\DeliveryDelay;
use App\Enums\FeePayer;
use App\Enums\Permission;
use App\Enums\ShipmentType;
use App\Rules\PhoneNumber;
use App\Services\Orders\OrderService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Autre client ou autre activité : autorisation à part (administrateur par défaut), jamais le client lui-même
        if ($this->hasAny(OrderService::SENSITIVE_FIELDS)
            && ($this->user()->merchant_id !== null || ! $this->user()->can(Permission::OrdersEditSensitive->value))) {
            return false;
        }

        return $this->user()->can('update', $this->route('order'));
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $zone = Rule::exists('zones', 'id')->where('company_id', $this->user()->company_id)->where('is_active', true);

        return [
            'merchant_reference' => ['sometimes', 'nullable', 'string', 'max:100'],
            'pickup_zone_id' => ['sometimes', 'required', 'integer', $zone],
            'pickup_address' => ['sometimes', 'nullable', 'string', 'max:500'],
            'pickup_landmark' => ['sometimes', 'nullable', 'string', 'max:255'],
            'pickup_contact_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'pickup_phone' => ['sometimes', 'nullable', 'string', new PhoneNumber],
            'pickup_lat' => ['sometimes', 'nullable', 'numeric', 'between:-90,90'],
            'pickup_lng' => ['sometimes', 'nullable', 'numeric', 'between:-180,180'],
            'recipient_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'recipient_phone' => ['sometimes', 'required', 'string', new PhoneNumber],
            'recipient_phone2' => ['sometimes', 'nullable', 'string', new PhoneNumber],
            'delivery_zone_id' => ['sometimes', 'required', 'integer', $zone],
            'delivery_address' => ['sometimes', 'nullable', 'string', 'max:500'],
            'delivery_landmark' => ['sometimes', 'nullable', 'string', 'max:255'],
            'delivery_lat' => ['sometimes', 'nullable', 'numeric', 'between:-90,90'],
            'delivery_lng' => ['sometimes', 'nullable', 'numeric', 'between:-180,180'],
            'delivery_scheduled_date' => ['sometimes', 'nullable', 'date', 'after_or_equal:today'],
            'delivery_time_slot' => ['sometimes', 'nullable', 'string', 'max:20'],
            'description' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'package_size' => ['sometimes', 'nullable', Rule::in(['S', 'M', 'L', 'XL'])],
            'weight_kg' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:500'],
            'shipment_type' => ['sometimes', 'nullable', Rule::enum(ShipmentType::class)],
            // Nombre de plis ou de chèques remis ensemble
            'shipment_quantity' => ['sometimes', 'integer', 'min:1', 'max:10000'],
            'pli_kind' => ['sometimes', 'nullable', 'string', 'max:60'],
            'declared_value' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:1000000000'],
            'delivery_delay' => ['sometimes', 'nullable', Rule::enum(DeliveryDelay::class)],
            'is_fragile' => ['sometimes', 'boolean'],
            'is_express' => ['sometimes', 'boolean'],
            'requires_discharge' => ['sometimes', 'boolean'],
            'discharge_note' => ['sometimes', 'nullable', 'string', 'max:255'],
            'merchant_note' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'items_amount' => ['sometimes', 'integer', 'min:0', 'max:100000000'],
            'fee_payer' => ['sometimes', Rule::enum(FeePayer::class)],
            // Avant le ramassage : départ, demandeur, courrier interne, destination de l'annuaire, articles
            'department_id' => ['sometimes', 'nullable', 'integer'],
            'from_headquarters' => ['sometimes', 'nullable', 'boolean'],
            'requested_by' => ['sometimes', 'nullable', 'string', 'max:120'],
            'to_department_id' => ['sometimes', 'nullable', 'integer'],
            'to_headquarters' => ['sometimes', 'nullable', 'boolean'],
            'destination_id' => ['sometimes', 'nullable', 'integer'],
            'items' => ['sometimes', 'array', 'max:50'],
            'items.*.product_id' => ['nullable', 'integer'],
            'items.*.label' => ['nullable', 'required_without:items.*.product_id', 'string', 'max:255'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:10000'],
            'items.*.unit_price' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            // Autre client, autre activité (autorisation « Changer le client ou l'activité »)
            'merchant_id' => ['sometimes', 'required', 'integer', Rule::exists('merchants', 'id')->where('company_id', $this->user()->company_id)],
            'activity' => ['sometimes', 'required', Rule::enum(Activity::class)],
            // Valeurs affichées à l'écran pour les champs modifiés (refus si quelqu'un les a changées entre-temps)
            'expected' => ['sometimes', 'array', 'max:40'],
        ];
    }

    public function attributes(): array
    {
        return (new StoreOrderRequest)->attributes();
    }
}
