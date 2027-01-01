<?php

namespace App\Http\Controllers\Api;

use App\Enums\Activity;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\DirectionKey;
use App\Models\FixedCost;
use App\Services\FieldEvents\FieldEventStats;
use App\Services\Reports\ClientInsights;
use App\Services\Reports\DirectionActivities;
use App\Services\Reports\DirectionBoard;
use App\Services\Reports\DirectionForecast;
use App\Services\Reports\DirectionObjectives;
use App\Services\Reports\DirectionTeams;
use App\Services\Reports\Performance;
use App\Services\Reports\Profitability;
use App\Services\Reports\ServiceQuality;
use App\Services\Reports\Statistics;
use App\Services\Reports\StatsAlerts;
use App\Services\Reports\StatsSettings;
use App\Services\Security\SecurityReport;
use App\Services\Vehicles\VehicleStats;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * API de direction, lue par l'application Logistica Direction : les calculs des statistiques, tels quels, pour toute
 * l'entreprise. Lecture seule, sauf les objectifs. Contrat : docs/API-DIRECTION.md.
 */
class DirectionApiController extends Controller
{
    /** Jamais envoyés, à quelque niveau que ce soit : coordonnées des personnes et textes libres */
    private const PRIVATE_FIELDS = ['phone', 'contact_name', 'email', 'whatsapp', 'address', 'note', 'notes'];

    /** Identité de la clé : à appeler pour vérifier la liaison */
    public function me(Request $request): JsonResponse
    {
        $company = $this->company($request);
        /** @var DirectionKey $key */
        $key = $request->attributes->get('direction_key');

        return $this->data([
            'company' => ['name' => $company->name, 'timezone' => $this->timezone($company)],
            'app_url' => $company->url(),
            'key' => ['name' => $key->name, 'can_write_objectives' => $key->can_write_objectives, 'expires_at' => $key->expires_at?->toIso8601String()],
            'activities' => array_map(fn (Activity $a) => ['value' => $a->value, 'label' => $a->label()], Activity::cases()),
        ]);
    }

    /** Vue d'ensemble : activités côte à côte, douze mois, points à décider, factures en retard de plus de 30 jours */
    public function overview(Request $request, DirectionBoard $board, ClientInsights $insights): JsonResponse
    {
        $company = $this->company($request);
        [$from, $to] = $this->period($request);

        return $this->data([
            ...$board->overview($company, $from, $to, Activity::cases()),
            'overdue' => $insights->overdue($company, $this->now($company)),
        ]);
    }

    /** Prévision du chiffre d'affaires sur trois mois */
    public function forecast(Request $request, DirectionForecast $forecast): JsonResponse
    {
        return $this->data($forecast->forecast($this->company($request), Activity::cases()));
    }

    /** Point de départ du simulateur : chiffres du dernier mois terminé */
    public function simulator(Request $request, DirectionForecast $forecast): JsonResponse
    {
        return $this->data($forecast->baseline($this->company($request), Activity::cases()));
    }

    /** Une activité : ses indicateurs propres */
    public function activity(Request $request, string $activity, DirectionActivities $screens): JsonResponse
    {
        [$from, $to] = $this->period($request);
        $company = $this->company($request);

        return $this->data(match (Activity::from($activity)) {
            Activity::Ecommerce => $screens->ecommerce($company, $from, $to),
            Activity::Distribution => $screens->distribution($company, $from, $to),
            Activity::Mad => $screens->mad($company, $from, $to),
        });
    }

    /** Équipes : livreurs, charge par zone, paie, véhicules, agents du bureau */
    public function teams(Request $request, DirectionTeams $teams): JsonResponse
    {
        [$from, $to] = $this->period($request);

        return $this->data($teams->build($this->company($request), $from, $to));
    }

    /** Objectifs d'un mois face au réalisé */
    public function objectives(Request $request, DirectionObjectives $objectives): JsonResponse
    {
        $data = $request->validate(['month' => ['nullable', 'date_format:Y-m']], [], ['month' => 'mois']);
        $company = $this->company($request);
        $now = $this->now($company);
        $month = isset($data['month']) ? CarbonImmutable::createFromFormat('Y-m-d', $data['month'].'-01')->startOfDay() : $now->startOfMonth();
        if ($month->format('Y-m') > $now->format('Y-m')) {
            throw ValidationException::withMessages(['month' => 'Choisissez le mois en cours ou un mois passé.']);
        }

        return $this->data($objectives->build($company, $month, Activity::cases()));
    }

    /** Fixe des objectifs (seule écriture de cette API) : ceux qu'on n'envoie pas restent */
    public function saveObjectives(Request $request): JsonResponse
    {
        $input = $request->validate(StatsSettings::objectiveRules())['objectives'];

        return $this->data(['objectives' => StatsSettings::storeObjectives($this->company($request), $input)]);
    }

    /** Argent : revenus, dépenses, argent en circulation */
    public function finances(Request $request, Statistics $statistics): JsonResponse
    {
        [$from, $to] = $this->period($request);

        return $this->data($this->stats($request, $statistics)->finances($from, $to));
    }

    public function profitability(Request $request, Profitability $profitability): JsonResponse
    {
        [$from, $to] = $this->period($request);

        return $this->data($profitability->build($this->company($request), $from, $to, $this->activityFilter($request)));
    }

    /** Tendances sur 13 mois */
    public function performance(Request $request, Performance $performance): JsonResponse
    {
        return $this->data($performance->build($this->company($request), true, $this->activityFilter($request)));
    }

    /** Frais fixes, avec ce que chacun coûte sur la période */
    public function fixedCosts(Request $request): JsonResponse
    {
        [$from, $to] = $this->period($request);
        $costs = FixedCost::forCompany($this->company($request)->id)->orderByDesc('starts_on')->orderBy('label')->get()
            ->map(fn (FixedCost $c) => [
                'id' => $c->id, 'label' => $c->label,
                'category' => $c->category, 'category_label' => FixedCost::CATEGORIES[$c->category] ?? $c->category,
                'amount' => $c->amount, 'frequency' => $c->frequency,
                'starts_on' => $c->starts_on->toDateString(), 'ends_on' => $c->ends_on?->toDateString(),
                'period_amount' => $c->amountBetween($from, $to),
            ]);

        return $this->data([
            'period' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            'total' => (int) $costs->sum('period_amount'),
            'costs' => $costs,
        ]);
    }

    /** Gouvernance : courses créées et livrées, taux, heures de pointe */
    public function activityOverview(Request $request, Statistics $statistics): JsonResponse
    {
        [$from, $to] = $this->period($request);

        return $this->data($this->stats($request, $statistics)->overview($from, $to, true));
    }

    public function deliveries(Request $request, Statistics $statistics): JsonResponse
    {
        [$from, $to] = $this->period($request);

        return $this->data($this->stats($request, $statistics)->deliveries($from, $to));
    }

    public function quality(Request $request, ServiceQuality $quality): JsonResponse
    {
        [$from, $to] = $this->period($request);

        return $this->data($quality->build($this->company($request), $from, $to, $this->activityFilter($request)));
    }

    public function zones(Request $request, Statistics $statistics): JsonResponse
    {
        [$from, $to] = $this->period($request);

        return $this->data($this->stats($request, $statistics)->zones($from, $to, true));
    }

    public function merchants(Request $request, Statistics $statistics): JsonResponse
    {
        [$from, $to] = $this->period($request);

        return $this->data($this->stats($request, $statistics)->merchants($from, $to, true));
    }

    public function clients(Request $request, ClientInsights $insights): JsonResponse
    {
        [$from, $to] = $this->period($request);

        return $this->data($insights->build($this->company($request), $from, $to, true, $this->activityFilter($request)));
    }

    public function vehicles(Request $request, VehicleStats $vehicles): JsonResponse
    {
        [$from, $to] = $this->period($request);

        return $this->data($vehicles->summary($this->company($request)->id, $from->toDateString(), $to->toDateString()));
    }

    public function fieldEvents(Request $request, FieldEventStats $events): JsonResponse
    {
        [$from, $to] = $this->period($request);

        return $this->data($events->summary($from->toDateString(), $to->toDateString(), null, $this->company($request)->id));
    }

    /** Alertes du moment, selon les réglages de Logistica. Rien n'est envoyé : l'application de direction s'en charge */
    public function alerts(Request $request, StatsAlerts $alerts): JsonResponse
    {
        return $this->data(['alerts' => $alerts->forDirection($this->company($request))]);
    }

    /** Sauvegardes, comptes protégés, connexions inhabituelles, modifications sensibles */
    public function security(Request $request, SecurityReport $report): JsonResponse
    {
        return $this->data($report->build($this->company($request)));
    }

    private function company(Request $request): Company
    {
        return $request->attributes->get('direction_key')->company;
    }

    private function timezone(Company $company): string
    {
        return $company->timezone ?: (string) config('app.timezone', 'UTC');
    }

    private function now(Company $company): CarbonImmutable
    {
        return CarbonImmutable::now($this->timezone($company));
    }

    private function activityFilter(Request $request): ?string
    {
        return $request->validate(['activity' => ['nullable', Rule::enum(Activity::class)]], [], ['activity' => 'activité'])['activity'] ?? null;
    }

    private function stats(Request $request, Statistics $statistics): Statistics
    {
        return $statistics->for($this->company($request))->forActivity($this->activityFilter($request));
    }

    /**
     * Période demandée (dates du fuseau de l'entreprise) ; par défaut le mois en cours.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private function period(Request $request): array
    {
        $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
        ], [], ['from' => 'début', 'to' => 'fin']);

        $today = $this->now($this->company($request))->startOfDay();
        $from = $request->filled('from') ? CarbonImmutable::parse($request->input('from')) : $today->startOfMonth();
        $to = $request->filled('to') ? CarbonImmutable::parse($request->input('to')) : $today;

        // Contrôlé une fois les valeurs par défaut posées : une seule des deux dates peut être envoyée
        if ($from->toDateString() > $to->toDateString()) {
            throw ValidationException::withMessages(['to' => 'La fin doit suivre le début.']);
        }
        if (CarbonImmutable::parse($from->toDateString())->diffInDays(CarbonImmutable::parse($to->toDateString())) + 1 > Statistics::MAX_DAYS) {
            throw ValidationException::withMessages(['from' => 'Choisissez une période d\'un an au plus.']);
        }

        return [$from, $to];
    }

    /** @param  array<string, mixed>  $data */
    private function data(array $data): JsonResponse
    {
        // Passage par le JSON : collections et dates deviennent des tableaux, que l'on peut nettoyer à tous les niveaux
        $plain = json_decode(json_encode($data, JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR);

        return response()->json(['data' => $this->withoutPrivateFields($plain)])->header('Cache-Control', 'no-store, private');
    }

    /**
     * @param  array<mixed>  $data
     * @return array<mixed>
     */
    private function withoutPrivateFields(array $data): array
    {
        $out = [];
        foreach ($data as $key => $value) {
            if (is_string($key) && in_array($key, self::PRIVATE_FIELDS, true)) {
                continue;
            }
            $out[$key] = is_array($value) ? $this->withoutPrivateFields($value) : $value;
        }

        return $out;
    }
}
