<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Clé de l'API de direction, pour l'application Logistica Direction. Format : ld_<préfixe>_<secret>.
 * Lecture seule ; le droit de fixer les objectifs se donne à la création. Seule l'empreinte SHA-256 est gardée.
 * Voir docs/API-DIRECTION.md.
 */
class DirectionKey extends Model
{
    use BelongsToCompany;

    protected $fillable = ['company_id', 'name', 'key_prefix', 'key_hash', 'can_write_objectives', 'expires_at'];

    protected $hidden = ['key_hash'];

    protected function casts(): array
    {
        return [
            'can_write_objectives' => 'boolean',
            'last_used_at' => 'datetime',
            'expires_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    /**
     * Crée une clé et renvoie sa valeur en clair (à montrer une seule fois).
     *
     * @return array{0: self, 1: string}
     */
    public static function issue(Company $company, string $name, bool $canWriteObjectives = false, ?DateTimeInterface $expiresAt = null): array
    {
        do {
            $prefix = Str::lower(Str::random(8));
        } while (static::withoutGlobalScopes()->where('key_prefix', $prefix)->exists());

        $plain = "ld_{$prefix}_".Str::random(40);
        $key = static::create([
            'company_id' => $company->id,
            'name' => $name,
            'key_prefix' => $prefix,
            'key_hash' => hash('sha256', $plain),
            'can_write_objectives' => $canWriteObjectives,
            'expires_at' => $expiresAt,
        ]);

        return [$key, $plain];
    }

    /** Retrouve une clé utilisable (ni révoquée, ni expirée) à partir de sa valeur en clair */
    public static function findValid(string $plain): ?self
    {
        if (! preg_match('/^ld_([a-z0-9]{8})_[A-Za-z0-9]{40}$/', $plain, $m)) {
            return null;
        }
        $key = static::withoutGlobalScopes()->with('company')->where('key_prefix', $m[1])->first();

        return $key && hash_equals($key->key_hash, hash('sha256', $plain)) && $key->isUsable() ? $key : null;
    }

    public function isUsable(): bool
    {
        return $this->revoked_at === null && ($this->expires_at === null || $this->expires_at->isFuture());
    }

    public function maskedKey(): string
    {
        return "ld_{$this->key_prefix}_••••••••";
    }
}
