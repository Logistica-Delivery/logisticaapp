<?php

namespace App\Models;

use App\Enums\SupplyMovementType;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Mouvement du magasin : journal immuable (une erreur se corrige par un inventaire).
 */
class SupplyMovement extends Model
{
    use BelongsToCompany;

    public const UPDATED_AT = null;

    protected $fillable = [
        'company_id', 'supply_item_id', 'supply_location_id', 'counterpart_location_id', 'repair_id', 'type', 'quantity_change', 'quantity_after', 'unit_cost',
        'supplier', 'receipt_path', 'user_id', 'note',
    ];

    protected function casts(): array
    {
        return [
            'type' => SupplyMovementType::class,
            'quantity_change' => 'integer',
            'quantity_after' => 'integer',
            'unit_cost' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Un mouvement du magasin ne peut pas être modifié.'));
        static::deleting(fn () => throw new LogicException('Un mouvement du magasin ne peut pas être supprimé.'));
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(SupplyItem::class, 'supply_item_id');
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(SupplyLocation::class, 'supply_location_id');
    }

    public function counterpart(): BelongsTo
    {
        return $this->belongsTo(SupplyLocation::class, 'counterpart_location_id');
    }

    public function repair(): BelongsTo
    {
        return $this->belongsTo(Repair::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
