<?php

namespace Tests\Feature\Api;

use App\Enums\Role;
use App\Models\BillingPlan;
use App\Models\ClientInvoice;
use App\Models\CourierEarning;
use App\Models\CourierShift;
use App\Models\Order;
use App\Models\OrderAssignment;
use App\Services\Reports\Pivot;
use App\Services\Reports\StatsQuestions;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsDeliveryWorld;
use Tests\TestCase;

/**
 * Statistiques de direction › Vue d'ensemble : les activités côte à côte (chiffre d'affaires, marge, qualité, factures en
 * retard), douze mois de chiffre d'affaires, points à décider ; réservé à l'autorisation « direction.view », dans le
 * périmètre d'activités de la personne.
 */
class DirectionBoardTest extends TestCase
{
    use BuildsDeliveryWorld, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $this->buildWorld();
        $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00', 'UTC'));
    }

    private function deliver(): Order
    {
        $order = $this->createOrder();
        Sanctum::actingAs($this->dispatcher);
        $this->postJson("/api/v1/orders/{$order->id}/assign", ['type' => 'pickup', 'courier_id' => $this->courierA->id]);
        $this->postJson("/api/v1/orders/{$order->id}/assign", ['type' => 'delivery', 'courier_id' => $this->courierB->id]);
        Sanctum::actingAs($this->courierA->user);
        $this->postJson("/api/v1/orders/{$order->id}/status", ['status' => 'picked_up'])->assertOk();
        Sanctum::actingAs($this->courierB->user);
        $this->postJson("/api/v1/orders/{$order->id}/status", ['status' => 'out_for_delivery'])->assertOk();
        $this->postJson("/api/v1/orders/{$order->id}/status", ['status' => 'delivered'])->assertOk();

        return $order->fresh();
    }

    public function test_activities_side_by_side_with_points_to_decide(): void
    {
        $order = $this->deliver();
        CourierEarning::query()->withoutGlobalScopes()->delete();
        CourierEarning::create(['company_id' => $this->company->id, 'courier_id' => $this->courierB->id, 'order_id' => $order->id, 'type' => 'delivery', 'amount' => 500]);
        // Contrat de distribution : forfait du mois, à échéance dans moins de 60 jours
        BillingPlan::create([
            'company_id' => $this->company->id, 'merchant_id' => $this->merchant->id, 'formula' => 'distribution_contract', 'monthly_fee' => 31000,
            'included_quantity' => 10, 'overage_price' => 500, 'delivery_delay' => '24h', 'starts_on' => '2026-12-01', 'ends_on' => '2027-01-10',
        ]);
        // Facture de distribution en retard de trois mois
        ClientInvoice::create(['company_id' => $this->company->id, 'merchant_id' => $this->merchant->id, 'activity' => 'distribution', 'number' => 'F-2',
            'period' => '2026-08-01', 'status' => 'issued', 'total' => 30000, 'amount_paid' => 10000, 'issued_at' => '2026-09-01', 'due_at' => '2026-09-15']);

        Sanctum::actingAs($this->admin);
        $data = $this->getJson('/api/v1/stats/direction?from=2026-12-01&to=2026-12-15')->assertOk()->json('data');

        $this->assertSame(['ecommerce', 'distribution', 'mad'], array_column($data['activities'], 'value'));
        $rows = collect($data['activities'])->keyBy('value');
        $fee = $order->delivery_fee + $order->surcharges_total;
        $this->assertSame($fee, $rows['ecommerce']['revenue']);
        $this->assertSame($fee - 500, $rows['ecommerce']['margin']);
        $this->assertSame(1, $rows['ecommerce']['delivered']);
        $this->assertSame('Taux de livraison', $rows['ecommerce']['quality']['label']);
        $this->assertNull($rows['ecommerce']['overdue']);
        // Forfait au prorata : 15 jours sur 31
        $this->assertSame(15000, $rows['distribution']['revenue']);
        $this->assertSame(20000, $rows['distribution']['overdue']);
        $this->assertSame(0, $rows['mad']['revenue']);

        $this->assertSame($fee + 15000, $data['totals']['revenue']);
        $this->assertSame($fee + 15000 - 500, $data['totals']['margin']);
        $this->assertSame(20000, $data['totals']['overdue']);
        $this->assertSame(['from' => '2026-11-16', 'to' => '2026-11-30'], $data['previous_period']);

        // Douze mois, le mois en cours en dernier
        $this->assertCount(12, $data['months']);
        $this->assertSame('2026-12', $data['months'][11]['month']);
        $this->assertSame($fee, $data['months'][11]['revenue']['ecommerce']);

        $topics = collect($data['decisions'])->map(fn ($d) => $d['activity'].'|'.$d['topic']);
        $this->assertContains('distribution|Trésorerie', $topics);
        $this->assertContains('distribution|Renouvellement', $topics);
        $this->assertContains('distribution|Forfait sous-utilisé', $topics);
        // Du plus grave au moins grave
        $order = ['critical' => 0, 'warning' => 1, 'info' => 2, 'good' => 3];
        $levels = collect($data['decisions'])->map(fn ($d) => $order[$d['level']])->all();
        $sorted = $levels;
        sort($sorted);
        $this->assertSame($sorted, $levels);
    }

    public function test_ecommerce_screen(): void
    {
        $order = $this->deliver();
        CourierEarning::query()->withoutGlobalScopes()->delete();
        CourierEarning::create(['company_id' => $this->company->id, 'courier_id' => $this->courierB->id, 'order_id' => $order->id, 'type' => 'delivery', 'amount' => 500]);

        Sanctum::actingAs($this->admin);
        $data = $this->getJson('/api/v1/stats/direction/ecommerce?from=2026-12-01&to=2026-12-15')->assertOk()->json('data');
        $fee = $order->delivery_fee + $order->surcharges_total;
        $this->assertSame([1, $fee, $fee - 500], [$data['kpis']['delivered'], $data['kpis']['revenue'], $data['kpis']['margin_per_delivery']]);
        $this->assertSame(['created' => 1, 'picked_up' => 1, 'first_attempt' => 1, 'delivered' => 1, 'returned' => 0], array_column($data['funnel'], 'count', 'key'));
        $this->assertSame([$this->yopougon->id, $fee - 500], [$data['zones'][0]['id'], $data['zones'][0]['margin_per_delivery']]);
        $this->assertSame([$this->merchant->id, 100.0], [$data['clients'][0]['id'], (float) $data['clients'][0]['share']]);
        $this->assertCount(12, $data['months']);
    }

    public function test_mad_and_distribution_screens(): void
    {
        $mad = BillingPlan::create([
            'company_id' => $this->company->id, 'merchant_id' => $this->merchant->id, 'formula' => 'mad_contract', 'monthly_fee' => 310000,
            'included_quantity' => 100, 'overage_price' => 500, 'starts_on' => '2026-12-01', 'ends_on' => '2027-01-10',
        ]);
        $mad->couriers()->attach($this->courierA->id);
        CourierShift::create(['company_id' => $this->company->id, 'courier_id' => $this->courierA->id, 'work_date' => '2026-12-02', 'kind' => 'mad',
            'billing_plan_id' => $mad->id, 'merchant_id' => $this->merchant->id, 'clocked_in_at' => '2026-12-02 08:10', 'late_minutes' => 10, 'method' => 'gps']);
        BillingPlan::create([
            'company_id' => $this->company->id, 'merchant_id' => $this->merchant->id, 'formula' => 'distribution_contract', 'monthly_fee' => 31000,
            'included_quantity' => 10, 'overage_price' => 500, 'delivery_delay' => '24h', 'starts_on' => '2026-12-01',
        ]);
        ClientInvoice::create(['company_id' => $this->company->id, 'merchant_id' => $this->merchant->id, 'activity' => 'distribution', 'number' => 'F-2',
            'period' => '2026-08-01', 'status' => 'issued', 'total' => 30000, 'amount_paid' => 10000, 'issued_at' => '2026-09-01', 'due_at' => '2026-09-15']);

        Sanctum::actingAs($this->admin);
        $data = $this->getJson('/api/v1/stats/direction/mad?from=2026-12-01&to=2026-12-15')->assertOk()->json('data');
        $this->assertSame([1, 1, 310000, 1, 10], [$data['kpis']['contracts'], $data['kpis']['couriers'], $data['kpis']['monthly_fees'], $data['kpis']['to_renew'], $data['kpis']['late_minutes']]);
        $contract = $data['contracts'][0];
        $this->assertSame([$mad->id, 1, 10, true, '2027-01-10', 'underused'], [$contract['id'], $contract['couriers'], $contract['late_minutes'], $contract['renew'], $contract['ends_on'], $contract['verdict']]);
        $this->assertSame(150000, $data['kpis']['revenue']);
        $this->assertContains('Renouvellement', array_column($data['decisions'], 'topic'));

        $data = $this->getJson('/api/v1/stats/direction/distribution?from=2026-12-01&to=2026-12-15')->assertOk()->json('data');
        $this->assertSame([15000, 20000, 20000], [$data['kpis']['revenue'], $data['kpis']['overdue'], $data['kpis']['outstanding']]);
        $this->assertSame(['underused', 10], [$data['contracts'][0]['verdict'], $data['contracts'][0]['included']]);
        $this->assertSame(20000, $data['payments']['buckets']['over_90']);
        $this->assertContains('Trésorerie', array_column($data['decisions'], 'topic'));
    }

    public function test_teams_screen(): void
    {
        $order = $this->deliver();
        // Livraison chronométrée : acceptée en 2 min, partie 8 min plus tard, faite en 30 min
        $mission = OrderAssignment::where('order_id', $order->id)->where('type', 'delivery')->first();
        $mission->forceFill(['assigned_at' => '2026-12-15 09:00', 'accepted_at' => '2026-12-15 09:02', 'started_at' => '2026-12-15 09:10', 'completed_at' => '2026-12-15 09:40'])->save();

        Sanctum::actingAs($this->admin);
        $data = $this->getJson('/api/v1/stats/direction/teams?from=2026-12-01&to=2026-12-15')->assertOk()->json('data');
        $courier = collect($data['couriers'])->firstWhere('id', $this->courierB->id);
        $this->assertSame([1, 30], [$courier['delivered'], $courier['minutes']]);
        $this->assertNull($courier['verdict']);
        $this->assertSame(2, $data['times']['missions']);
        $delivery = collect($data['times']['by_activity'])->firstWhere('activity', 'ecommerce');
        $this->assertGreaterThanOrEqual(30, $delivery['total']);
        $zone = collect($data['zones']['rows'])->firstWhere('id', $this->yopougon->id);
        $this->assertSame([1, 1, 30], [$zone['deliveries'], $zone['couriers'], $zone['minutes']]);
        $agent = collect($data['staff'])->firstWhere('id', $this->dispatcher->id);
        $this->assertSame(2, $agent['assigned']);
        $this->assertCount(6, $data['pay_months']);
        // Le livreur du ramassage et celui de la livraison ont travaillé
        $this->assertSame(2, $data['kpis']['couriers']);
    }

    public function test_objectives_by_activity_and_for_the_teams_against_results(): void
    {
        $order = $this->deliver();
        CourierEarning::query()->withoutGlobalScopes()->delete();
        CourierEarning::create(['company_id' => $this->company->id, 'courier_id' => $this->courierB->id, 'order_id' => $order->id, 'type' => 'delivery', 'amount' => 500]);
        $fee = $order->delivery_fee + $order->surcharges_total;

        Sanctum::actingAs($this->admin);
        $this->putJson('/api/v1/stats/direction/objectives', ['objectives' => [
            'ecommerce' => ['revenue' => $fee * 10, 'delivered' => 1, 'quality' => 90],
            'teams' => ['pay_per_delivery' => 400, 'success_rate' => 80],
        ]])->assertOk()->assertJsonPath('data.objectives.ecommerce.delivered', 1)->assertJsonPath('data.objectives.mad.revenue', null);

        $data = $this->getJson('/api/v1/stats/direction/objectives?month=2026-12')->assertOk()->json('data');
        $this->assertSame([true, 15, 31, true, 5], [$data['current'], $data['elapsed_days'], $data['days_in_month'], $data['can_edit'], $data['set']]);
        $this->assertSame(['ecommerce', 'distribution', 'mad', 'teams', 'global'], array_column($data['groups'], 'scope'));
        $rows = collect($data['groups'][0]['rows'])->keyBy('key');
        // Chiffre d'affaires : un dixième de l'objectif, loin du compte même au rythme actuel
        $this->assertSame([$fee * 10, $fee, 10, 'behind'], [$rows['revenue']['target'], $rows['revenue']['realized'], $rows['revenue']['percent'], $rows['revenue']['status']]);
        $this->assertSame([1, 100, 'ok'], [$rows['delivered']['realized'], $rows['delivered']['percent'], $rows['delivered']['status']]);
        $this->assertSame(['Taux de livraison', 'ok'], [$rows['quality']['label'], $rows['quality']['status']]);
        $this->assertNull($rows['margin']['status']);
        // Équipes : la paie par course est un plafond (500 F payés pour 400 F visés)
        $teams = collect($data['groups'][3]['rows'])->keyBy('key');
        $this->assertSame([400, 500, 80, 'behind', false], [$teams['pay_per_delivery']['target'], $teams['pay_per_delivery']['realized'], $teams['pay_per_delivery']['percent'], $teams['pay_per_delivery']['status'], $teams['pay_per_delivery']['higher_is_better']]);
        $this->assertSame('ok', $teams['success_rate']['status']);

        // Mois passé : résultat du mois entier, sans estimation ; mois à venir refusé
        $past = $this->getJson('/api/v1/stats/direction/objectives?month=2026-11')->assertOk()->json('data');
        $this->assertSame([false, 30], [$past['current'], $past['elapsed_days']]);
        $this->assertNull($past['groups'][0]['rows'][0]['projection']);
        $this->getJson('/api/v1/stats/direction/objectives?month=2027-01')->assertJsonValidationErrors('month');

        // Les autres réglages des statistiques n'effacent pas les objectifs
        $this->patchJson("/api/v1/companies/{$this->company->id}", ['stats_settings' => ['forfait_high' => 120]])->assertOk();
        $this->assertSame(1, $this->company->fresh()->stats_settings['objectives']['ecommerce']['delivered']);

        // Voir les objectifs : l'autorisation de direction ; les fixer : les réglages en plus
        $manager = $this->userWithRole(Role::ActivityManager);
        $manager->givePermissionTo('direction.view');
        Sanctum::actingAs($manager->fresh());
        $this->getJson('/api/v1/stats/direction/objectives')->assertOk()->assertJsonPath('data.can_edit', false);
        $this->putJson('/api/v1/stats/direction/objectives', ['objectives' => ['teams' => ['minutes' => 30]]])->assertForbidden();
        Sanctum::actingAs($this->dispatcher);
        $this->getJson('/api/v1/stats/direction/objectives')->assertForbidden();
    }

    public function test_forecast_follows_the_trend_and_never_goes_under_signed_contracts(): void
    {
        // Distribution : 100 000 F, 120 000 F puis 140 000 F de courses facturées sur les trois derniers mois terminés
        foreach (['2026-09-10' => 100000, '2026-10-10' => 120000, '2026-11-10' => 140000] as $day => $amount) {
            $order = $this->createOrder();
            $order->forceFill(['activity' => 'distribution', 'status' => 'delivered', 'delivered_at' => "{$day} 10:00", 'created_at' => "{$day} 08:00", 'billing_amount' => $amount])->saveQuietly();
        }
        // MAD : un contrat signé, sans historique
        BillingPlan::create(['company_id' => $this->company->id, 'merchant_id' => $this->merchant->id, 'formula' => 'mad_contract', 'monthly_fee' => 300000,
            'included_quantity' => 100, 'overage_price' => 500, 'starts_on' => '2026-12-01']);

        Sanctum::actingAs($this->admin);
        $data = $this->getJson('/api/v1/stats/direction/forecast')->assertOk()->json('data');
        $rows = collect($data['activities'])->keyBy('value');
        // Tendance régulière de +20 000 F par mois : décembre est le premier pas, janvier à mars suivent
        $this->assertSame(20000, $rows['distribution']['trend']);
        $this->assertSame(['2027-01', '2027-02', '2027-03'], array_column($rows['distribution']['forecast'], 'month'));
        $this->assertSame([180000, 200000, 220000], array_column($rows['distribution']['forecast'], 'value'));
        $this->assertSame([180000, 180000], [$rows['distribution']['forecast'][0]['low'], $rows['distribution']['forecast'][0]['high']]);
        $this->assertCount(12, $rows['distribution']['history']);
        // Pas assez d'historique : pas de prévision
        $this->assertSame([], $rows['ecommerce']['forecast']);
        $this->assertSame([], $rows['mad']['forecast']);
        $this->assertSame(3, $data['min_months']);

        Sanctum::actingAs($this->dispatcher);
        $this->getJson('/api/v1/stats/direction/forecast')->assertForbidden();
        $this->getJson('/api/v1/stats/direction/simulator')->assertForbidden();
    }

    public function test_simulator_starts_from_the_last_finished_month(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-20 10:00', 'UTC'));
        $order = $this->deliver();
        CourierEarning::query()->withoutGlobalScopes()->delete();
        CourierEarning::create(['company_id' => $this->company->id, 'courier_id' => $this->courierB->id, 'order_id' => $order->id, 'type' => 'delivery', 'amount' => 2000]);
        $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00', 'UTC'));
        $fee = $order->delivery_fee + $order->surcharges_total;

        Sanctum::actingAs($this->admin);
        $data = $this->getJson('/api/v1/stats/direction/simulator')->assertOk()->json('data');
        $this->assertSame(['2026-11', $fee, $fee - 2000], [$data['month'], $data['revenue'], $data['margin']]);
        $this->assertSame([1, $fee, 2000, 0], [$data['ecommerce']['delivered'], $data['ecommerce']['revenue_per_delivery'], $data['ecommerce']['direct_cost_per_delivery'], $data['ecommerce']['returned']]);
        // La seule zone livrée l'a été à perte (2 000 F de paie pour des frais inférieurs)
        $this->assertSame([1, 1, $fee - 2000], [$data['ecommerce']['loss_zones']['count'], $data['ecommerce']['loss_zones']['delivered'], $data['ecommerce']['loss_zones']['margin']]);
        $this->assertSame(0, $data['mad']['couriers']);
        $this->assertNull($data['mad']['revenue_per_courier']);
    }

    public function test_questions_are_translated_by_the_ai_and_computed_by_the_application(): void
    {
        $this->deliver();
        // Claude remplacé : il ne renvoie qu'une demande, jamais de chiffres
        $questions = new class(app(Pivot::class)) extends StatsQuestions
        {
            public ?array $plan = null;

            public ?string $asked = null;

            protected function interpret(string $question, CarbonImmutable $today): ?array
            {
                $this->asked = $question;

                return $this->plan;
            }
        };
        $this->app->instance(StatsQuestions::class, $questions);
        $plan = fn (array $over) => ['kind' => 'table', 'rows' => null, 'cols' => null, 'metric' => null, 'activity' => null, 'from' => null, 'to' => null,
            'order' => 'desc', 'limit' => null, 'view' => null, 'reason' => 'Vous demandez les zones.', ...$over];

        // Sans clé Anthropic : la fonction se dit inactive et refuse les questions
        config(['messaging.ai.api_key' => null]);
        Sanctum::actingAs($this->admin);
        $this->getJson('/api/v1/stats/direction/questions')->assertOk()->assertJsonPath('data.enabled', false);
        $this->postJson('/api/v1/stats/direction/questions', ['question' => 'Quelles zones livrent le plus ?'])->assertStatus(409);

        config(['messaging.ai.api_key' => 'sk-test']);
        $this->getJson('/api/v1/stats/direction/questions')->assertOk()->assertJsonPath('data.enabled', true);

        // Un tableau : calculé par l'application sur la période par défaut (le mois en cours)
        $questions->plan = $plan(['rows' => 'zone', 'metric' => 'delivered']);
        $data = $this->postJson('/api/v1/stats/direction/questions', ['question' => 'Quelles zones livrent le plus ?'])->assertOk()->json('data');
        $this->assertSame('Quelles zones livrent le plus ?', $questions->asked);
        $this->assertSame(['table', 'Livrées', 'Zone de livraison', 1], [$data['kind'], $data['metric_label'], $data['rows_label'], $data['table'][0]['total']]);
        $this->assertSame($this->yopougon->name, $data['table'][0]['label']);
        $this->assertSame(['from' => '2026-12-01', 'to' => '2026-12-15'], $data['period']);
        $this->assertContains('Du 01/12/2026 au 15/12/2026', $data['understood']);

        // Une période dans le futur ou trop longue est ramenée dans les bornes
        $questions->plan = $plan(['rows' => 'activity', 'metric' => 'courses', 'from' => '2020-01-01', 'to' => '2030-01-01']);
        $data = $this->postJson('/api/v1/stats/direction/questions', ['question' => 'Combien de courses par activité ?'])->assertOk()->json('data');
        $this->assertSame('2026-12-15', $data['period']['to']);
        $this->assertSame('2025-12-15', $data['period']['from']);

        // Une vue : renvoi vers l'écran qui répond ; une demande incohérente : pas de réponse inventée
        $questions->plan = $plan(['kind' => 'view', 'view' => 'mad:profitability']);
        $this->postJson('/api/v1/stats/direction/questions', ['question' => 'Quel contrat MAD est le plus rentable ?'])->assertOk()
            ->assertJsonPath('data.kind', 'view')->assertJsonPath('data.href', '/admin/statistiques?vue=mad&detail=profitability');
        $questions->plan = $plan(['rows' => 'planète', 'metric' => 'delivered']);
        $this->postJson('/api/v1/stats/direction/questions', ['question' => 'Une question étrange'])->assertOk()->assertJsonPath('data.kind', 'none');
        $questions->plan = null;
        $this->postJson('/api/v1/stats/direction/questions', ['question' => 'Une question refusée'])->assertOk()->assertJsonPath('data.kind', 'none');

        // Les droits de la personne s'appliquent : pas de montants sans la caisse, pas d'activité hors périmètre
        $manager = $this->userWithRole(Role::ActivityManager, ['activities' => ['distribution']]);
        $manager->givePermissionTo('direction.ask');
        Sanctum::actingAs($manager->fresh());
        $questions->plan = $plan(['rows' => 'zone', 'metric' => 'revenue']);
        $this->postJson('/api/v1/stats/direction/questions', ['question' => 'Quel chiffre par zone ?'])->assertOk()->assertJsonPath('data.kind', 'none');
        $questions->plan = $plan(['rows' => 'zone', 'metric' => 'delivered', 'activity' => 'ecommerce']);
        $this->postJson('/api/v1/stats/direction/questions', ['question' => 'Zones en e-commerce ?'])->assertOk()->assertJsonPath('data.kind', 'none');

        // Sans l'autorisation : refusé
        Sanctum::actingAs($this->dispatcher);
        $this->getJson('/api/v1/stats/direction/questions')->assertForbidden();
        $this->postJson('/api/v1/stats/direction/questions', ['question' => 'Quelles zones livrent le plus ?'])->assertForbidden();
    }

    public function test_reserved_to_the_permission_and_limited_to_the_scope(): void
    {
        // Sans l'autorisation : refusé, même avec les statistiques
        Sanctum::actingAs($this->dispatcher);
        $this->getJson('/api/v1/stats/direction')->assertForbidden();

        // Autorisation donnée à un responsable limité à la distribution : sa seule activité
        $manager = $this->userWithRole(Role::ActivityManager, ['activities' => ['distribution']]);
        $manager->givePermissionTo('direction.view');
        Sanctum::actingAs($manager->fresh());
        $data = $this->getJson('/api/v1/stats/direction')->assertOk()->json('data');
        $this->assertSame(['distribution'], array_column($data['activities'], 'value'));
        $this->assertSame(0, $data['totals']['unallocated_costs']);

        // Hors de son périmètre : l'écran d'une autre activité est refusé, le sien et les équipes ouverts
        $this->getJson('/api/v1/stats/direction/ecommerce')->assertForbidden();
        $this->getJson('/api/v1/stats/direction/distribution')->assertOk();
        $this->getJson('/api/v1/stats/direction/teams')->assertOk();
        Sanctum::actingAs($this->dispatcher);
        $this->getJson('/api/v1/stats/direction/teams')->assertForbidden();

        // Un client n'y a pas accès
        Sanctum::actingAs($this->merchantUser ?? $this->userWithRole(Role::MerchantOwner, ['merchant_id' => $this->merchant->id]));
        $this->getJson('/api/v1/stats/direction')->assertForbidden();
    }
}
