<?php

namespace App\Models;

use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Ligne du journal de sécurité (connexion d'un administrateur, modification sensible, sauvegarde). Écrite seulement,
 * jamais modifiée ; effacée au bout de treize mois.
 */
class SecurityEvent extends Model
{
    use MassPrunable;

    public const UPDATED_AT = null;

    public const LOGIN = 'login';

    public const RATES = 'rates';

    public const RIGHTS = 'rights';

    public const PAYMENT = 'payment';

    public const BACKUP = 'backup';

    public const KEEP_MONTHS = 13;

    protected $fillable = ['company_id', 'user_id', 'type', 'text', 'data'];

    protected function casts(): array
    {
        return ['data' => 'array', 'created_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withoutGlobalScopes();
    }

    public function prunable()
    {
        return static::where('created_at', '<', now()->subMonths(self::KEEP_MONTHS));
    }
}
