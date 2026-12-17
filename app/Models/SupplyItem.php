<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Article du magasin : pièce détachée, consommable, équipement remis aux livreurs, téléphone, outil.
 */
class SupplyItem extends Model
{
    use BelongsToCompany;

    public const CATEGORIES = [
        'part' => 'Pièce détachée',
        'consumable' => 'Consommable',
        'equipment' => 'Équipement du livreur',
        'device' => 'Téléphone et appareil',
        'tool' => 'Outillage',
        'other' => 'Autre',
    ];

    public const UNITS = ['pièce', 'paire', 'litre', 'kg', 'mètre', 'boîte', 'jeu'];

    protected $fillable = [
        'company_id', 'category', 'name', 'reference', 'unit', 'unit_cost', 'low_stock_threshold', 'notes', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'unit_cost' => 'integer',
            'low_stock_threshold' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function levels(): HasMany
    {
        return $this->hasMany(SupplyLevel::class);
    }

    public function movements(): HasMany
    {
        return $this->hasMany(SupplyMovement::class);
    }

    /** Stock bas : seuil défini et quantité en magasin inférieure ou égale */
    public function isLow(int $inStore): bool
    {
        return $this->low_stock_threshold !== null && $inStore <= $this->low_stock_threshold;
    }
}
