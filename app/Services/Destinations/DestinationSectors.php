<?php

namespace App\Services\Destinations;

use App\Exceptions\BusinessRuleException;
use App\Models\Company;
use App\Models\Destination;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Secteurs d'activité de l'annuaire : la liste déroulante des fiches (Réglages › Annuaire).
 * La fiche garde le nom du secteur ; renommer un secteur met à jour ses fiches. Les secteurs saisis
 * à la main auparavant (import de l'ancienne base) restent sur leurs fiches jusqu'à ce qu'on les rattache.
 */
class DestinationSectors
{
    public const DEFAULTS = [
        'Administration publique', 'Ambassade, organisation internationale', 'Banque, assurance', 'Commerce', 'Éducation',
        'Hôtellerie, restauration', 'Industrie', 'ONG, association', 'Santé', 'Télécoms', 'Transport, logistique',
    ];

    public const MAX = 120;

    /**
     * @return list<string>
     */
    public function names(Company $company): array
    {
        $saved = $company->destination_sectors;

        return self::sorted(is_array($saved) ? $saved : self::DEFAULTS);
    }

    /**
     * Secteurs de la liste et anciens secteurs encore sur des fiches, avec leur nombre de fiches.
     *
     * @return array{sectors: list<array{name: string, count: int}>, legacy: list<array{name: string, count: int}>}
     */
    public function overview(Company $company): array
    {
        $counts = Destination::query()->forCompany($company->id)->whereNotNull('sector')->where('sector', '!=', '')
            ->groupBy('sector')->selectRaw('sector, COUNT(*) as total')->pluck('total', 'sector')->map(fn ($n) => (int) $n);
        $names = $this->names($company);

        return [
            'sectors' => array_map(fn ($n) => ['name' => $n, 'count' => $counts[$n] ?? 0], $names),
            'legacy' => $counts->except($names)->sortKeys()->map(fn ($n, $name) => ['name' => (string) $name, 'count' => $n])->values()->all(),
        ];
    }

    /** Secteur de la liste portant ce nom (sans tenir compte des majuscules ni des accents) */
    public function find(Company $company, string $name): ?string
    {
        $key = self::key($name);

        return collect($this->names($company))->first(fn ($n) => self::key($n) === $key);
    }

    /** Ajoute un secteur (ou rend celui de la liste qui porte déjà ce nom) */
    public function add(Company $company, string $name): string
    {
        $name = self::clean($name);

        return DB::transaction(function () use ($company, $name) {
            $company = Company::query()->lockForUpdate()->findOrFail($company->id);
            if ($existing = $this->find($company, $name)) {
                return $existing;
            }
            $this->save($company, [...$this->names($company), $name]);

            return $name;
        });
    }

    /**
     * Renomme un secteur de la liste, ou rattache un ancien secteur à un secteur de la liste :
     * les fiches suivent. Un nom déjà dans la liste regroupe les deux secteurs.
     *
     * @return int fiches mises à jour
     */
    public function rename(Company $company, string $from, string $to): int
    {
        $to = self::clean($to);

        return DB::transaction(function () use ($company, $from, $to) {
            $company = Company::query()->lockForUpdate()->findOrFail($company->id);
            $target = $this->find($company, $to) ?? $to;
            $names = array_values(array_filter($this->names($company), fn ($n) => $n !== $from && $n !== $target));
            $this->save($company, [...$names, $target]);

            return $from === $target ? 0 : Destination::query()->forCompany($company->id)->where('sector', $from)->update(['sector' => $target]);
        });
    }

    /** Retire un secteur de la liste ; ses fiches le gardent (« anciens secteurs », à rattacher) */
    public function remove(Company $company, string $name): void
    {
        DB::transaction(function () use ($company, $name) {
            $company = Company::query()->lockForUpdate()->findOrFail($company->id);
            $this->save($company, array_values(array_filter($this->names($company), fn ($n) => $n !== $name)));
        });
    }

    /**
     * @param  list<string>  $names
     */
    private function save(Company $company, array $names): void
    {
        $company->forceFill(['destination_sectors' => self::sorted($names)])->save();
    }

    public static function clean(string $name): string
    {
        $name = trim((string) preg_replace('/\s+/u', ' ', $name));
        if ($name === '') {
            throw new BusinessRuleException('Indiquez le nom du secteur.', 'name');
        }
        if (mb_strlen($name) > self::MAX) {
            throw new BusinessRuleException('Nom du secteur trop long ('.self::MAX.' caractères au plus).', 'name');
        }

        return $name;
    }

    private static function key(string $name): string
    {
        return Str::lower(Str::ascii(trim((string) preg_replace('/\s+/u', ' ', $name))));
    }

    /**
     * @param  array<int, mixed>  $names
     * @return list<string>
     */
    private static function sorted(array $names): array
    {
        $names = array_values(array_unique(array_filter(array_map(fn ($n) => is_string($n) ? trim($n) : '', $names))));
        usort($names, fn ($a, $b) => strcmp(self::key($a), self::key($b)));

        return $names;
    }
}
