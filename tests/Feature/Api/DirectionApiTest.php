<?php

namespace Tests\Feature\Api;

use App\Enums\Role;
use App\Models\ApiKey;
use App\Models\BillingPlan;
use App\Models\ClientInvoice;
use App\Models\Company;
use App\Models\DirectionKey;
use App\Models\FieldEvent;
use App\Models\FixedCost;
use App\Models\Merchant;
use App\Models\MerchantLedgerEntry;
use App\Models\Order;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsDeliveryWorld;
use Tests\TestCase;

/**
 * API de direction (application Logistica Direction) : clé à part, lecture seule sauf les objectifs, mêmes chiffres que
 * les statistiques, jamais de coordonnées, une seule entreprise.
 */
class DirectionApiTest extends TestCase
{
    use BuildsDeliveryWorld, RefreshDatabase;

    private const READ = [
        'me', 'overview', 'forecast', 'simulator', 'activities/ecommerce', 'activities/distribution', 'activities/mad', 'teams', 'objectives', 'alerts', 'security',
        'finances', 'profitability', 'performance', 'fixed-costs', 'governance/overview', 'governance/deliveries', 'governance/quality',
        'governance/zones', 'governance/merchants', 'governance/clients', 'governance/vehicles', 'governance/field-events',
    ];

    private string $plain;

    private DirectionKey $key;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $this->buildWorld();
        $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00', 'UTC'));
        [$this->key, $this->plain] = DirectionKey::issue($this->company, 'Logistica Direction');
    }

    /** Appel avec une clé, sans compte resté connecté d'un appel précédent */
    private function api(string $method, string $path, array $data = [], ?string $key = null)
    {
        Auth::forgetGuards();

        return $this->json($method, "/api/direction/v1/{$path}", $data, ['Authorization' => 'Bearer '.($key ?? $this->plain)]);
    }

    private function invoice(Merchant $merchant, string $activity, string $number, int $total, string $due, int $paid = 0): ClientInvoice
    {
        return ClientInvoice::create(['company_id' => $merchant->company_id, 'merchant_id' => $merchant->id, 'activity' => $activity, 'number' => $number,
            'period' => CarbonImmutable::parse($due)->startOfMonth()->toDateString(), 'status' => 'issued', 'total' => $total, 'amount_paid' => $paid,
            'issued_at' => $due, 'due_at' => $due]);
    }

    public static function readPaths(): array
    {
        return collect(self::READ)->mapWithKeys(fn (string $p) => [$p => [$p]])->all();
    }

    #[DataProvider('readPaths')]
    public function test_every_reading_needs_a_direction_key_and_only_reads(string $path): void
    {
        $this->getJson("/api/direction/v1/{$path}")->assertUnauthorized();
        $this->api('GET', $path)->assertOk()->assertJsonStructure(['data']);
        $this->assertContains($this->api('POST', $path)->status(), [405]);
        $this->assertContains($this->api('DELETE', $path)->status(), [405]);
    }

    public function test_revoked_expired_unknown_and_client_keys_are_refused(): void
    {
        $this->api('GET', 'me')->assertOk()->assertJsonPath('data.key.can_write_objectives', false)->assertJsonPath('data.company.name', $this->company->name);
        $this->assertNotNull($this->key->fresh()->last_used_at);

        // Même préfixe, autre secret
        $this->api('GET', 'me', key: substr($this->plain, 0, -1).(str_ends_with($this->plain, 'a') ? 'b' : 'a'))->assertUnauthorized();

        // La clé d'un client n'ouvre pas la direction, et l'inverse non plus
        [, $client] = ApiKey::issue($this->merchant, 'Boutique', ['orders:read'], $this->merchantUser);
        $this->api('GET', 'me', key: $client)->assertUnauthorized();
        $this->getJson('/api/public/v1/zones', ['Authorization' => 'Bearer '.$this->plain])->assertUnauthorized();

        // Ni la clé pour l'application, ni un compte d'administrateur pour cette API
        Auth::forgetGuards();
        $this->getJson('/api/v1/stats/direction', ['Authorization' => 'Bearer '.$this->plain])->assertUnauthorized();
        Sanctum::actingAs($this->admin);
        $this->getJson('/api/direction/v1/me')->assertUnauthorized();

        [, $short] = DirectionKey::issue($this->company, 'Essai', false, now()->addDay());
        $this->api('GET', 'me', key: $short)->assertOk();
        $this->travel(2)->days();
        $this->api('GET', 'me', key: $short)->assertUnauthorized();

        $this->key->forceFill(['revoked_at' => now()])->save();
        $this->api('GET', 'me')->assertUnauthorized();
    }

    public function test_suspended_company_is_refused(): void
    {
        $this->company->forceFill(['status' => 'suspended'])->save();
        $this->api('GET', 'overview')->assertForbidden();
    }

    public function test_requests_are_limited_per_key(): void
    {
        config(['services.direction_api.rate_limit' => 2]);
        $this->api('GET', 'me')->assertOk();
        $this->api('GET', 'me')->assertOk();
        $this->api('GET', 'me')->assertTooManyRequests();
    }

    public function test_same_figures_as_the_statistics_screens(): void
    {
        $this->sampleData();
        $period = '?from=2026-12-01&to=2026-12-15';
        $screens = [
            'forecast' => 'stats/direction/forecast', 'simulator' => 'stats/direction/simulator', "activities/ecommerce{$period}" => "stats/direction/ecommerce{$period}",
            "activities/distribution{$period}" => "stats/direction/distribution{$period}", "activities/mad{$period}" => "stats/direction/mad{$period}",
            "teams{$period}" => "stats/direction/teams{$period}", "finances{$period}" => "stats/finances{$period}",
            "finances{$period}&activity=ecommerce" => "stats/finances{$period}&activity=ecommerce",
            "profitability{$period}" => "stats/profitability{$period}", 'performance' => 'stats/performance',
            "governance/overview{$period}" => "stats/overview{$period}", "governance/deliveries{$period}" => "stats/deliveries{$period}",
            "governance/quality{$period}" => "stats/quality{$period}", "governance/zones{$period}" => "stats/zones{$period}",
        ];
        foreach ($screens as $api => $screen) {
            $mine = $this->api('GET', $api)->assertOk()->json('data');
            Auth::forgetGuards();
            Sanctum::actingAs($this->admin);
            $this->assertEquals($this->getJson("/api/v1/{$screen}")->assertOk()->json('data'), $mine, $api);
        }

        $overview = $this->api('GET', "overview{$period}")->assertOk()->json('data');
        Sanctum::actingAs($this->admin);
        $board = $this->getJson("/api/v1/stats/direction{$period}")->assertOk()->json('data');
        $this->assertEquals($board, collect($overview)->except('overdue')->all());
    }

    public function test_overdue_invoices_by_activity_with_the_clients_concerned(): void
    {
        $other = Merchant::factory()->create(['company_id' => $this->company->id, 'business_name' => 'Pharmacie Test']);
        $this->invoice($this->merchant, 'distribution', 'F-1', 30000, '2026-09-15', 10000);
        $this->invoice($this->merchant, 'distribution', 'F-2', 5000, '2026-10-15');
        $this->invoice($other, 'ecommerce', 'F-3', 40000, '2026-11-01');
        // 30 jours tout juste, réglée, pas encore échue : pas de retard
        $this->invoice($other, 'mad', 'F-4', 7000, '2026-11-15');
        $this->invoice($other, 'mad', 'F-5', 7000, '2026-10-01', 7000);
        $this->invoice($other, 'distribution', 'F-6', 7000, '2026-12-31');

        $overdue = $this->api('GET', 'overview')->assertOk()->json('data.overdue');
        $this->assertSame(65000, $overdue['total']);
        $this->assertEquals(['ecommerce' => 40000, 'distribution' => 25000, 'mad' => 0], $overdue['by_activity']);
        $this->assertSame([['Pharmacie Test', 'ecommerce', 40000, '2026-11-01', 44], ['Boutique Test', 'distribution', 25000, '2026-09-15', 91]],
            array_map(fn ($c) => [$c['name'], $c['activity'], $c['amount'], $c['oldest_due_on'], $c['days_late']], $overdue['clients']));
    }

    public function test_only_a_key_with_the_right_sets_objectives(): void
    {
        $this->company->update(['stats_settings' => ['forfait_high' => 120, 'objectives' => ['mad' => ['revenue' => 900000]]]]);
        $input = ['objectives' => ['global' => ['revenue' => 5000000, 'margin' => -1000], 'ecommerce' => ['margin_per_delivery' => 300]]];
        $this->api('PUT', 'objectives', $input)->assertForbidden();
        $this->assertNull($this->company->fresh()->stats_settings['objectives']['global']['revenue'] ?? null);

        [, $writer] = DirectionKey::issue($this->company, 'Avec objectifs', true);
        $this->api('PUT', 'objectives', $input, $writer)->assertOk()
            ->assertJsonPath('data.objectives.global.revenue', 5000000)->assertJsonPath('data.objectives.global.margin', -1000)
            ->assertJsonPath('data.objectives.ecommerce.margin_per_delivery', 300)->assertJsonPath('data.objectives.mad.revenue', 900000);
        // Les autres réglages restent
        $this->assertSame(120, $this->company->fresh()->stats_settings['forfait_high']);

        // null retire un objectif ; indicateur ou valeur impossible refusé
        $this->api('PUT', 'objectives', ['objectives' => ['mad' => ['revenue' => null]]], $writer)->assertOk()->assertJsonPath('data.objectives.mad.revenue', null);
        $this->api('PUT', 'objectives', ['objectives' => ['mad' => ['margin_per_delivery' => 5]]], $writer)->assertUnprocessable();
        $this->api('PUT', 'objectives', ['objectives' => ['ecommerce' => ['quality' => 120]]], $writer)->assertUnprocessable();
        $this->api('PUT', 'objectives', ['objectives' => ['autre' => ['revenue' => 1]]], $writer)->assertUnprocessable();
        // Ce droit n'ouvre aucune autre écriture
        $this->api('POST', 'overview', [], $writer)->assertStatus(405);
    }

    public function test_objectives_for_the_whole_company_and_margin_per_parcel(): void
    {
        $order = $this->sampleData();
        [, $writer] = DirectionKey::issue($this->company, 'Avec objectifs', true);
        $this->api('PUT', 'objectives', ['objectives' => ['global' => ['revenue' => 1], 'ecommerce' => ['margin_per_delivery' => 1000000]]], $writer)->assertOk();

        $groups = collect($this->api('GET', 'objectives')->assertOk()->json('data.groups'))->keyBy('scope');
        $totals = $this->api('GET', 'overview')->json('data.totals');
        $global = collect($groups['global']['rows'])->keyBy('key');
        $this->assertSame([$totals['revenue'], $totals['margin']], [$global['revenue']['realized'], $global['margin']['realized']]);
        $this->assertSame('ok', $global['revenue']['status']);
        $rows = collect($groups['ecommerce']['rows'])->keyBy('key');
        $this->assertSame((int) round($rows['margin']['realized'] / $rows['delivered']['realized']), $rows['margin_per_delivery']['realized']);
        // Une moyenne ne se projette pas en fin de mois
        $this->assertNull($rows['margin_per_delivery']['projection']);
        $this->assertSame('behind', $rows['margin_per_delivery']['status']);
        $this->assertArrayNotHasKey('margin_per_delivery', collect($groups['mad']['rows'])->keyBy('key')->all());
        $this->assertNotNull($order->delivered_at);

        $this->api('GET', 'objectives?month=2027-01')->assertUnprocessable();

        // Une personne limitée à une activité ne voit ni ne fixe l'objectif de toute l'entreprise
        $manager = $this->userWithRole(Role::ActivityManager, ['activities' => ['mad']]);
        $manager->givePermissionTo('direction.view', 'settings.manage');
        Auth::forgetGuards();
        Sanctum::actingAs($manager->fresh());
        $this->assertSame(['mad', 'teams'], array_column($this->getJson('/api/v1/stats/direction/objectives')->assertOk()->json('data.groups'), 'scope'));
        $this->putJson('/api/v1/stats/direction/objectives', ['objectives' => ['global' => ['revenue' => 99], 'mad' => ['revenue' => 7]]])->assertOk();
        $saved = $this->company->fresh()->stats_settings['objectives'];
        $this->assertSame([1, 7], [$saved['global']['revenue'], $saved['mad']['revenue']]);
    }

    public function test_no_contact_details_and_nothing_from_another_company(): void
    {
        $this->sampleData();
        $this->merchant->update(['contact_name' => 'Contact Secret', 'phone' => '+2250700112233', 'email' => 'secret@exemple.test']);
        // Client en baisse, donc « à relancer » : là où l'écran de Logistica montre un téléphone
        foreach (range(1, 40) as $i) {
            $this->createOrder()->forceFill(['created_at' => '2026-10-10 08:00', 'activity' => 'ecommerce'])->saveQuietly();
        }
        Order::query()->withoutGlobalScopes()->where('created_at', '>', '2026-11-01')->update(['created_at' => '2026-10-11 08:00']);

        $foreign = Company::factory()->create();
        $stranger = Merchant::factory()->create(['company_id' => $foreign->id, 'business_name' => 'Client Étranger']);
        $this->invoice($stranger, 'distribution', 'X-1', 777777, '2026-08-01');
        MerchantLedgerEntry::forceCreate(['company_id' => $foreign->id, 'merchant_id' => $stranger->id, 'type' => 'adjustment', 'amount' => 888888, 'created_at' => now()]);
        FixedCost::create(['company_id' => $foreign->id, 'label' => 'Loyer étranger', 'category' => 'rent', 'amount' => 999999, 'frequency' => 'monthly', 'starts_on' => '2026-01-01']);

        // Le cas est bien là : l'écran de Logistica donne le téléphone
        Auth::forgetGuards();
        Sanctum::actingAs($this->admin);
        $this->assertStringContainsString('2250700112233', $this->getJson('/api/v1/stats/clients')->assertOk()->content());

        foreach (self::READ as $path) {
            $body = json_encode($this->api('GET', $path)->assertOk()->json(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            foreach (['2250700112233', 'Contact Secret', 'secret@exemple.test', 'Note privée', 'Client Étranger', 'Loyer étranger', '777777', '888888', '999999',
                $this->courierA->user->phone, $this->admin->email] as $secret) {
                if ($secret) {
                    $this->assertStringNotContainsString($secret, $body, "{$path} : {$secret}");
                }
            }
            $this->assertDoesNotMatchRegularExpression('/"(phone|email|contact_name|notes?|address|whatsapp)":/', $body, $path);
        }
        $this->assertNotEmpty($this->api('GET', 'governance/clients')->json('data.decline'));
        $this->assertNotEmpty($this->api('GET', 'governance/field-events')->json('data.recent'));
    }

    public function test_period_is_checked(): void
    {
        $this->api('GET', 'overview?from=2024-01-01&to=2026-12-01')->assertUnprocessable();
        $this->api('GET', 'overview?to=2026-11-01')->assertUnprocessable()->assertJsonValidationErrors('to');
        $this->api('GET', 'finances?from=hier')->assertUnprocessable();
        $this->api('GET', 'finances?activity=autre')->assertUnprocessable();
        $this->api('GET', 'activities/autre')->assertNotFound();
    }

    public function test_fixed_costs_with_their_share_of_the_period(): void
    {
        FixedCost::create(['company_id' => $this->company->id, 'label' => 'Loyer', 'category' => 'rent', 'amount' => 310000, 'frequency' => 'monthly', 'starts_on' => '2026-01-01', 'notes' => 'Bailleur']);
        $this->api('GET', 'fixed-costs?from=2026-12-01&to=2026-12-10')->assertOk()
            ->assertJsonPath('data.total', 100000)->assertJsonPath('data.costs.0.period_amount', 100000)->assertJsonPath('data.costs.0.category_label', 'Loyer et charges');
    }

    public function test_keys_are_managed_on_the_server(): void
    {
        $this->assertSame(0, Artisan::call('direction:key', ['action' => 'create', 'name' => 'Direction', '--objectives' => true, '--expires' => '2027-12-31']));
        $this->assertSame(1, preg_match('/ld_([a-z0-9]{8})_[A-Za-z0-9]{40}/', Artisan::output(), $m));
        $key = DirectionKey::where('key_prefix', $m[1])->firstOrFail();
        $this->assertTrue($key->can_write_objectives);
        $this->assertSame('2027-12-31', $key->expires_at->toDateString());
        $this->assertStringNotContainsString($m[0], json_encode($key->getAttributes()));
        $this->api('GET', 'me', key: $m[0])->assertOk();

        Artisan::call('direction:key', ['action' => 'list']);
        $list = Artisan::output();
        $this->assertStringContainsString($m[1], $list);
        $this->assertStringNotContainsString($m[0], $list);

        $this->artisan('direction:key', ['action' => 'revoke', 'name' => $m[1]])->assertSuccessful();
        $this->api('GET', 'me', key: $m[0])->assertUnauthorized();

        $this->artisan('direction:key', ['action' => 'revoke', 'name' => 'inconnue'])->assertFailed();
        $this->artisan('direction:key', ['action' => 'create'])->assertFailed();
        $this->artisan('direction:key', ['action' => 'create', 'name' => 'X', '--expires' => '2027-02-31'])->assertFailed();
        $this->artisan('direction:key', ['action' => 'create', 'name' => 'X', '--expires' => '2026-01-01'])->assertFailed();
    }

    /** Une course livrée, un contrat de chaque activité mensuelle, une facture en retard, un frais fixe, un événement terrain */
    private function sampleData(): Order
    {
        $order = $this->createOrder();
        $order->forceFill(['status' => 'delivered', 'delivered_at' => '2026-12-10 10:00', 'created_at' => '2026-12-09 08:00', 'delivery_courier_id' => $this->courierB->id])->saveQuietly();
        BillingPlan::create(['company_id' => $this->company->id, 'merchant_id' => $this->merchant->id, 'formula' => 'distribution_contract', 'monthly_fee' => 31000,
            'included_quantity' => 10, 'overage_price' => 500, 'delivery_delay' => '24h', 'starts_on' => '2026-12-01', 'ends_on' => '2027-01-10']);
        BillingPlan::create(['company_id' => $this->company->id, 'merchant_id' => $this->merchant->id, 'formula' => 'mad_contract', 'monthly_fee' => 300000,
            'included_quantity' => 100, 'overage_price' => 500, 'starts_on' => '2026-12-01']);
        $this->invoice($this->merchant, 'distribution', 'F-10', 30000, '2026-09-15');
        FixedCost::create(['company_id' => $this->company->id, 'label' => 'Loyer', 'category' => 'rent', 'amount' => 31000, 'frequency' => 'monthly', 'starts_on' => '2026-01-01', 'notes' => 'Note privée']);
        FieldEvent::forceCreate(['company_id' => $this->company->id, 'courier_id' => $this->courierB->id, 'type' => 'breakdown', 'type_label' => 'Panne', 'severity' => 'info', 'capacity' => 'continue', 'note' => 'Note privée']);

        return $order->fresh();
    }
}
