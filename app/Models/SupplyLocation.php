<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Où se trouve un article : au magasin, ou dans la dotation d'une personne (mécanicien, livreur).
 */
class SupplyLocation extends Model
{
    use BelongsToCompany;

    public const STORE = 'store';

    public const HOLDER = 'holder';

    protected $fillable = ['company_id', 'kind', 'name', 'user_id'];

    public function isStore(): bool
    {
        return $this->kind === self::STORE;
    }

    /** « Magasin », ou le nom de la personne qui détient les articles */
    public function label(): string
    {
        return $this->isStore() ? 'Magasin' : ($this->user?->name ?? 'Compte supprimé');
    }

    public function levels(): HasMany
    {
        return $this->hasMany(SupplyLevel::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
