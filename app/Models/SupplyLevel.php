<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Quantité d'un article à un emplacement : cache, recalculable depuis les mouvements.
 */
class SupplyLevel extends Model
{
    protected $fillable = ['supply_item_id', 'supply_location_id', 'quantity'];

    protected function casts(): array
    {
        return ['quantity' => 'integer'];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(SupplyItem::class, 'supply_item_id');
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(SupplyLocation::class, 'supply_location_id');
    }
}
