<?php

namespace App\Services\Orders;

use App\Enums\Activity;
use App\Enums\DeliveryDelay;
use App\Enums\FeePayer;
use App\Enums\ShipmentType;
use App\Models\Department;
use App\Models\Destination;
use App\Models\Merchant;
use App\Models\Zone;
use App\Support\Money;
use Illuminate\Support\Carbon;

/**
 * Modifications d'une course en clair : « Téléphone : 07 … → 05 … » plutôt que le nom des colonnes.
 * Sert à l'historique de la course et à l'alerte envoyée au livreur.
 */
class EditLabels
{
    private const LABELS = [
        'merchant_id' => 'Client',
        'activity' => 'Activité',
        'department_id' => 'Départ',
        'requested_by' => 'Demandé par',
        'to_department_id' => 'Département destinataire',
        'destination_id' => 'Destination de l\'annuaire',
        'items' => 'Articles',
        'recipient_name' => 'Nom du destinataire',
        'recipient_phone' => 'Téléphone du destinataire',
        'recipient_phone2' => 'Second téléphone',
        'delivery_zone_id' => 'Lieu de livraison',
        'delivery_address' => 'Adresse de livraison',
        'delivery_landmark' => 'Repère de livraison',
        'delivery_scheduled_date' => 'Jour de livraison',
        'delivery_time_slot' => 'Créneau',
        'pickup_zone_id' => 'Lieu de ramassage',
        'pickup_address' => 'Adresse de ramassage',
        'pickup_landmark' => 'Repère de ramassage',
        'pickup_contact_name' => 'Personne à voir au ramassage',
        'pickup_phone' => 'Téléphone du ramassage',
        'merchant_reference' => 'Référence commande',
        'description' => 'Contenu',
        'package_size' => 'Taille',
        'weight_kg' => 'Poids (kg)',
        'is_fragile' => 'Fragile',
        'is_express' => 'Express',
        'merchant_note' => 'Instruction pour le livreur',
        'shipment_type' => 'Type d\'envoi',
        'shipment_quantity' => 'Nombre d\'envois',
        'pli_kind' => 'Nature du pli',
        'declared_value' => 'Valeur déclarée',
        'delivery_delay' => 'Délai de livraison',
        'requires_discharge' => 'Décharge',
        'discharge_note' => 'Précision sur la décharge',
        'items_amount' => 'Montant des articles',
        'fee_payer' => 'Frais payés par',
        'delivery_fee' => 'Frais de livraison',
        'surcharges_total' => 'Suppléments',
        'cod_amount' => 'À encaisser',
        'billing_amount' => 'Montant facturé',
    ];

    // Valeur vide qui veut dire quelque chose
    private const EMPTY = ['department_id' => 'le siège'];

    // Position GPS : une seule ligne, sans les coordonnées
    private const POSITIONS = ['delivery_lat' => 'Position GPS de la livraison', 'delivery_lng' => 'Position GPS de la livraison', 'pickup_lat' => 'Position GPS du ramassage', 'pickup_lng' => 'Position GPS du ramassage'];

    private const MONEY = ['items_amount', 'delivery_fee', 'surcharges_total', 'cod_amount', 'billing_amount', 'declared_value'];

    // Ce qui change pour le livreur en mission (il est prévenu)
    public const COURIER_FIELDS = [
        'recipient_name', 'recipient_phone', 'recipient_phone2', 'delivery_zone_id', 'delivery_address', 'delivery_landmark',
        'delivery_lat', 'delivery_lng', 'delivery_scheduled_date', 'delivery_time_slot',
        'pickup_zone_id', 'pickup_address', 'pickup_landmark', 'pickup_contact_name', 'pickup_phone', 'pickup_lat', 'pickup_lng',
        'merchant_note', 'cod_amount',
    ];

    /** @var array<int, string> */
    private static array $zones = [];

    /**
     * @param  array<string, array{from: mixed, to: mixed}>  $changes  modifications enregistrées dans l'historique
     * @return list<array{field: string, label: string, from: ?string, to: ?string}>
     */
    public static function describe(array $changes): array
    {
        $lines = [];
        foreach ($changes as $field => $change) {
            if (isset(self::POSITIONS[$field])) {
                $label = self::POSITIONS[$field];
                $lines[$label] ??= ['field' => $field, 'label' => $label, 'from' => null, 'to' => ($change['to'] ?? null) === null ? 'retirée' : 'mise à jour'];

                continue;
            }
            // Champs internes (carnet de destinataires, détail du tarif…) : pas dans l'historique en clair
            if (! isset(self::LABELS[$field])) {
                continue;
            }
            $lines[$field] = [
                'field' => $field,
                'label' => self::LABELS[$field],
                'from' => self::value($field, $change['from'] ?? null) ?? self::EMPTY[$field] ?? null,
                'to' => self::value($field, $change['to'] ?? null) ?? self::EMPTY[$field] ?? null,
            ];
        }

        return array_values($lines);
    }

    /**
     * Libellés des champs changés, pour une phrase courte (« Lieu de livraison, Jour de livraison »).
     *
     * @param  list<string>  $fields
     * @return list<string>
     */
    public static function labels(array $fields): array
    {
        return array_values(array_unique(array_filter(array_map(
            fn (string $f) => self::POSITIONS[$f] ?? self::LABELS[$f] ?? null,
            $fields,
        ))));
    }

    private static function value(string $field, mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return match (true) {
            in_array($field, ['delivery_zone_id', 'pickup_zone_id'], true) => self::zone((int) $value),
            $field === 'merchant_id' => Merchant::withoutGlobalScopes()->whereKey((int) $value)->value('business_name') ?? "client {$value}",
            $field === 'activity' => Activity::tryFrom((string) $value)?->label() ?? (string) $value,
            in_array($field, ['department_id', 'to_department_id'], true) => Department::withoutGlobalScopes()->whereKey((int) $value)->value('name') ?? "département {$value}",
            $field === 'destination_id' => Destination::withoutGlobalScopes()->whereKey((int) $value)->value('name') ?? "destination {$value}",
            in_array($field, self::MONEY, true) => Money::format((int) $value),
            in_array($field, ['is_fragile', 'is_express', 'requires_discharge'], true) => $value ? 'oui' : 'non',
            $field === 'fee_payer' => FeePayer::tryFrom((string) $value) === FeePayer::Recipient ? 'le destinataire' : 'le client',
            $field === 'shipment_type' => ShipmentType::tryFrom((string) $value)?->label() ?? (string) $value,
            $field === 'delivery_delay' => DeliveryDelay::tryFrom((string) $value)?->value ? str_replace('h', ' h', (string) $value) : (string) $value,
            $field === 'delivery_scheduled_date' => Carbon::parse($value)->format('d/m/Y'),
            $field === 'delivery_time_slot' => str_replace('-', ' h - ', (string) $value).' h',
            default => (string) $value,
        };
    }

    private static function zone(int $id): string
    {
        return self::$zones[$id] ??= Zone::withoutGlobalScopes()->whereKey($id)->value('name') ?? "zone {$id}";
    }
}
