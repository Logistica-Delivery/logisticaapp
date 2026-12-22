<?php

namespace Tests\Feature\Api;

use App\Enums\Role;
use App\Models\BillingPlan;
use App\Models\CourierRemittance;
use App\Models\DirectionKey;
use App\Models\OrderEvent;
use App\Models\PricingGrid;
use App\Models\SecurityEvent;
use App\Models\UserAccountEvent;
use App\Models\Vehicle;
use App\Models\VehicleLog;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsDeliveryWorld;
use Tests\TestCase;

/**
 * Ce que Logistica Direction lit pour prévenir les dirigeants : toutes les alertes, et l'état « Sécurité et données ».
 */
class DirectionSecurityTest extends TestCase
{
    use BuildsDeliveryWorld, RefreshDatabase;

    private string $key;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $this->buildWorld();
        $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00', 'UTC'));
        [, $this->key] = DirectionKey::issue($this->company, 'Logistica Direction');
    }

    private function direction(string $path): array
    {
        Auth::forgetGuards();

        return $this->getJson("/api/direction/v1/{$path}", ['Authorization' => "Bearer {$this->key}"])->assertOk()->json('data');
    }

    private function login(string $device, string $agent = 'Mozilla/5.0 (Linux; Android 14) Chrome/120 Safari/537'): void
    {
        Auth::forgetGuards();
        $this->postJson('/api/v1/auth/login', ['login' => $this->admin->phone, 'password' => 'password'], ['X-Device' => $device, 'User-Agent' => $agent])
            ->assertOk()->assertJsonStructure(['token']);
    }

    private function passages(int $delivered, int $failed, string $day): void
    {
        for ($i = 0; $i < $delivered + $failed; $i++) {
            $order = $this->createOrder();
            $ok = $i < $delivered;
            $order->forceFill(['delivery_courier_id' => $this->courierA->id, 'status' => $ok ? 'delivered' : 'delivery_failed', 'delivered_at' => $ok ? "{$day} 12:00" : null])->saveQuietly();
            if (! $ok) {
                OrderEvent::create(['order_id' => $order->id, 'type' => 'incident', 'from_status' => 'out_for_delivery', 'to_status' => 'delivery_failed'])
                    ->forceFill(['created_at' => "{$day} 12:00"])->saveQuietly();
            }
        }
    }

    public function test_alerts_are_all_given_even_when_switched_off_in_logistica(): void
    {
        CourierRemittance::create(['company_id' => $this->company->id, 'courier_id' => $this->courierA->id, 'amount_expected' => 50000, 'amount_received' => 30000,
            'difference' => -20000, 'received_by' => $this->admin->id, 'received_at' => '2026-12-12 18:00']);

        $this->assertSame(["cash:{$this->courierA->id}"], array_column($this->direction('alerts')['alerts'], 'key'));
    }

    public function test_a_courier_going_down_gives_one_alert_with_its_reasons(): void
    {
        $this->passages(10, 0, '2026-11-25');
        $this->passages(9, 1, '2026-12-03');
        $this->assertSame(['courier_drop'], array_column($this->direction('alerts')['alerts'], 'event'));

        $this->passages(0, 5, '2026-12-12');
        $alerts = collect($this->direction('alerts')['alerts'])->where('key', "courier:{$this->courierA->id}")->values();
        $this->assertCount(1, $alerts);
        $this->assertSame('courier_drop', $alerts[0]['event']);
        foreach (['réussite de 60 % sur 14 jours', 'recul de 40 points', 'échecs au moins doublés'] as $reason) {
            $this->assertStringContainsString($reason, $alerts[0]['body']);
        }
    }

    public function test_a_courier_with_few_passages_is_left_alone(): void
    {
        $this->passages(1, 2, '2026-12-03');
        $this->assertSame([], $this->direction('alerts')['alerts']);
    }

    public function test_vehicles_stopped_too_long(): void
    {
        $vehicle = Vehicle::forceCreate(['company_id' => $this->company->id, 'plate' => 'AB-100-CI', 'type' => 'moto', 'status' => 'active']);
        Vehicle::forceCreate(['company_id' => $this->company->id, 'plate' => 'AB-200-CI', 'type' => 'moto', 'status' => 'active']);
        $this->assertSame([], $this->direction('alerts')['alerts']);

        VehicleLog::forceCreate(['company_id' => $this->company->id, 'vehicle_id' => $vehicle->id, 'kind' => 'repair', 'done_on' => '2026-12-10', 'immobilized_days' => 20]);
        $alert = $this->direction('alerts')['alerts'][0];
        $this->assertSame('fleet_low', $alert['event']);
        $this->assertStringContainsString('disponibles à 50 %', $alert['body']);
    }

    public function test_backups(): void
    {
        $this->assertSame(['status' => 'unknown', 'last_at' => null, 'offsite' => false], $this->direction('security')['backup']);

        $this->artisan('backup:report --offsite')->assertSuccessful();
        $this->assertSame(['status' => 'ok', 'last_at' => '2026-12-15T10:00:00+00:00', 'offsite' => true], $this->direction('security')['backup']);

        $this->travel(27)->hours();
        $this->assertSame('late', $this->direction('security')['backup']['status']);

        $this->artisan('backup:report --failed')->assertSuccessful();
        $this->assertSame(['status' => 'failed', 'last_at' => '2026-12-15T10:00:00+00:00', 'offsite' => true], $this->direction('security')['backup']);
    }

    public function test_unusual_logins_of_administrators(): void
    {
        // Première connexion relevée : point de départ, puis le même appareil
        $this->login('telephone');
        $this->login('telephone');
        $this->assertSame([], $this->direction('security')['logins']);

        $this->login('autre', 'Mozilla/5.0 (Windows NT 10.0) Firefox/130');
        $this->travelTo(CarbonImmutable::parse('2026-12-15 23:30', 'UTC'));
        $this->login('telephone');

        $logins = $this->direction('security')['logins'];
        $this->assertSame([[false, true, 'Connexion depuis Chrome sur Android'], [true, false, 'Connexion depuis Firefox sur Windows']],
            array_map(fn ($l) => [$l['new_device'], $l['night'], $l['text']], $logins));
        $this->assertSame($this->admin->name, $logins[0]['who']);
        // L'identifiant de l'appareil n'est gardé que haché, et ne sort pas
        $this->assertStringNotContainsString('telephone', SecurityEvent::pluck('data')->toJson());
        $this->assertArrayNotHasKey('device', $logins[0]);
    }

    public function test_only_administrators_are_followed(): void
    {
        Auth::forgetGuards();
        $this->postJson('/api/v1/auth/login', ['login' => $this->dispatcher->phone, 'password' => 'password'])->assertOk();
        $this->assertSame(0, SecurityEvent::count());
    }

    public function test_sensitive_changes_with_their_author(): void
    {
        Sanctum::actingAs($this->admin);
        $grid = PricingGrid::firstOrFail();
        // Un simple changement de nom n'est pas un changement de prix
        $this->patchJson("/api/v1/pricing-grids/{$grid->id}", ['name' => 'Grille A'])->assertOk();
        $this->assertSame(0, SecurityEvent::count());
        // Deux fois dans l'heure : une seule ligne
        $this->patchJson("/api/v1/pricing-grids/{$grid->id}", ['base_price' => 1500])->assertOk();
        $this->patchJson("/api/v1/pricing-grids/{$grid->id}", ['base_price' => 1600])->assertOk();
        // Refusé : rien n'est noté
        $this->patchJson("/api/v1/pricing-grids/{$grid->id}", ['base_price' => -1])->assertUnprocessable();
        $this->putJson('/api/v1/distribution-rates', ['rates' => [['delivery_delay' => '24h', 'shipment_type' => 'pli', 'price' => 900]]])->assertOk();

        $plan = BillingPlan::create(['company_id' => $this->company->id, 'merchant_id' => $this->merchant->id, 'formula' => 'distribution_contract', 'monthly_fee' => 31000,
            'included_quantity' => 10, 'overage_price' => 500, 'delivery_delay' => '24h', 'starts_on' => '2026-12-01']);
        $this->patchJson("/api/v1/billing-plans/{$plan->id}", ['notes' => 'Appeler avant de passer'])->assertOk();
        $this->assertSame(2, SecurityEvent::count());
        $this->patchJson("/api/v1/billing-plans/{$plan->id}", ['monthly_fee' => 28000])->assertOk();

        $this->patchJson("/api/v1/companies/{$this->company->id}", ['invoice_payment_info' => 'Compte 0102030405'])->assertOk();
        $this->postJson('/api/v1/roles', ['label' => 'Comptable', 'permissions' => ['finance.view']])->assertCreated();
        UserAccountEvent::record($this->dispatcher, $this->admin, UserAccountEvent::ROLE_CHANGED, ['from' => 'Dispatcher', 'to' => 'Administrateur']);

        $changes = collect($this->direction('security')['changes']);
        $this->assertEqualsCanonicalizing([
            'Grille de tarifs modifiée : Grille A', 'Tarifs de distribution modifiés : grille commune',
            "Prix ou durée d'un contrat modifiés : {$this->merchant->business_name}", 'Coordonnées de paiement de l\'entreprise modifiées',
            'Rôle créé : Comptable', "{$this->dispatcher->name} : Rôle changé : Dispatcher → Administrateur",
        ], $changes->pluck('text')->all());
        $this->assertSame([$this->admin->name], $changes->pluck('who')->unique()->values()->all());
        $this->assertStringNotContainsString('0102030405', $changes->toJson());
        $this->assertCount($changes->count(), $changes->pluck('key')->unique());
    }

    public function test_protected_accounts_and_old_lines_and_other_companies(): void
    {
        $this->userWithRole(Role::Admin)->forceFill(['two_factor_secret' => 'SECRET', 'two_factor_confirmed_at' => now()])->save();
        $accounts = $this->direction('security')['accounts'];
        $this->assertSame([2, 1, 1], [$accounts['admins'], $accounts['admins_protected'], $accounts['staff_protected']]);
        $this->assertGreaterThanOrEqual(3, $accounts['staff']);

        SecurityEvent::create(['company_id' => null, 'type' => 'rates', 'text' => 'Autre entreprise']);
        SecurityEvent::create(['company_id' => $this->company->id, 'type' => 'rates', 'text' => 'Trop ancienne'])->forceFill(['created_at' => now()->subDays(31)])->saveQuietly();
        SecurityEvent::create(['company_id' => $this->company->id, 'type' => 'rates', 'text' => 'À effacer'])->forceFill(['created_at' => now()->subMonths(14)])->saveQuietly();
        $this->assertSame([], $this->direction('security')['changes']);

        $this->artisan('model:prune', ['--model' => [SecurityEvent::class]])->assertSuccessful();
        $this->assertSame(['Autre entreprise', 'Trop ancienne'], SecurityEvent::orderBy('id')->pluck('text')->all());
    }
}
