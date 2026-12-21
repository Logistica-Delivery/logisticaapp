<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Models\DirectionKey;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Throwable;

/**
 * Clés de l'API de direction (application Logistica Direction), gérées sur le serveur seulement.
 */
class DirectionKeyCommand extends Command
{
    protected $signature = 'direction:key
        {action : create, list ou revoke}
        {name? : create : nom de la clé ; revoke : préfixe de la clé (8 caractères, voir list)}
        {--objectives : create : permet aussi de fixer les objectifs}
        {--expires= : create : date de fin (AAAA-MM-JJ), sans fin par défaut}';

    protected $description = 'Crée, liste ou révoque les clés de l\'API de direction';

    public function handle(): int
    {
        return match ($this->argument('action')) {
            'create' => $this->create(),
            'list' => $this->list(),
            'revoke' => $this->revoke(),
            default => $this->fail('Action inconnue : create, list ou revoke.'),
        };
    }

    private function create(): int
    {
        $name = trim((string) $this->argument('name'));
        if ($name === '' || mb_strlen($name) > 100) {
            $this->fail('Donnez un nom à la clé (100 caractères au plus), par exemple « Logistica Direction ».');
        }
        $company = Company::query()->orderBy('id')->first() ?? $this->fail('Aucune entreprise : lancez d\'abord app:install.');

        [$key, $plain] = DirectionKey::issue($company, $name, (bool) $this->option('objectives'), $this->expiry($company));

        $this->info('Clé créée : '.($key->can_write_objectives ? 'lecture et objectifs.' : 'lecture seule.'));
        $this->line($plain);
        $this->warn('Copiez-la maintenant : elle ne sera plus jamais affichée.');

        return self::SUCCESS;
    }

    /** Valable jusqu'à la fin du jour donné, heure de l'entreprise */
    private function expiry(Company $company): ?CarbonImmutable
    {
        $value = $this->option('expires');
        if ($value === null) {
            return null;
        }
        try {
            $date = CarbonImmutable::createFromFormat('!Y-m-d', $value, $company->timezone ?: config('app.timezone'));
        } catch (Throwable) {
            $date = null;
        }
        if (! $date || $date->format('Y-m-d') !== $value || $date->endOfDay()->isPast()) {
            $this->fail('Date de fin attendue : AAAA-MM-JJ, à venir.');
        }

        return $date->endOfDay()->utc();
    }

    private function list(): int
    {
        $this->table(['Préfixe', 'Nom', 'Droits', 'Dernière utilisation', 'Fin', 'État'], DirectionKey::query()->orderBy('id')->get()->map(fn (DirectionKey $k) => [
            $k->key_prefix, $k->name, $k->can_write_objectives ? 'lecture et objectifs' : 'lecture',
            $k->last_used_at?->format('d/m/Y H:i') ?? 'jamais', $k->expires_at?->format('d/m/Y') ?? '—',
            $k->revoked_at ? 'révoquée' : ($k->isUsable() ? 'active' : 'expirée'),
        ])->all());

        return self::SUCCESS;
    }

    private function revoke(): int
    {
        $key = DirectionKey::query()->where('key_prefix', (string) $this->argument('name'))->first()
            ?? $this->fail('Clé introuvable : donnez son préfixe (voir direction:key list).');
        if ($key->revoked_at === null) {
            $key->forceFill(['revoked_at' => now()])->save();
        }
        $this->info("Clé « {$key->name} » révoquée.");

        return self::SUCCESS;
    }
}
