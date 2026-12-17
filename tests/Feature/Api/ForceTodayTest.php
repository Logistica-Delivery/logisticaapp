<?php

namespace Tests\Feature\Api;

use App\Models\User;
use App\Services\Orders\DeliveryDay;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsDeliveryWorld;
use Tests\TestCase;

/**
 * Après l'heure limite (ou la journée fermée par le dispatch), l'administrateur et le dispatch peuvent quand
 * même livrer une course aujourd'hui, après confirmation : elle est marquée « après l'heure limite » au lieu
 * d'être reportée. Le client et le reste de l'équipe ne le peuvent pas.
 */
class ForceTodayTest extends TestCase
{
    use BuildsDeliveryWorld, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildWorld();
        $this->company->update(['validation_mode' => 'rules', 'daily_cutoff_time' => '16:00', 'timezone' => 'Africa/Abidjan']);
        $this->travelTo(now('Africa/Abidjan')->setTime(17, 40));
    }

    public function test_dispatch_and_admin_keep_the_order_today_after_the_cutoff(): void
    {
        foreach ([$this->dispatcher, $this->admin] as $actor) {
            $order = $this->createOrder(['deliver_today_anyway' => true], $actor)->fresh();

            $this->assertSame(today()->toDateString(), $order->delivery_scheduled_date->toDateString());
            $this->assertTrue($order->after_cutoff);
            $this->assertTrue($order->events()->where('note', 'like', '%Prévue aujourd\'hui malgré la fermeture (livraisons du jour closes depuis 16:00)%')->exists());

            Sanctum::actingAs($this->dispatcher);
            $this->getJson("/api/v1/orders/{$order->id}")->assertOk()->assertJsonPath('data.after_cutoff', true);
        }
    }

    public function test_it_also_works_when_dispatch_closed_the_day(): void
    {
        $this->travelTo(now()->setTime(11, 0));
        app(DeliveryDay::class)->close($this->company->fresh(), $this->dispatcher, postpone: false);

        $order = $this->createOrder(['deliver_today_anyway' => true, 'delivery_scheduled_date' => today()->toDateString()], $this->dispatcher)->fresh();
        $this->assertSame(today()->toDateString(), $order->delivery_scheduled_date->toDateString());
        $this->assertTrue($order->after_cutoff);
        $this->assertTrue($order->events()->where('note', 'like', '%fermées par l\'agence%')->exists());
    }

    public function test_without_confirmation_or_without_the_right_the_order_goes_to_tomorrow(): void
    {
        $tomorrow = today()->addDay()->toDateString();

        // Dispatch sans confirmation
        $plain = $this->createOrder([], $this->dispatcher)->fresh();
        $this->assertSame($tomorrow, $plain->delivery_scheduled_date->toDateString());
        $this->assertFalse($plain->after_cutoff);

        // Le client ne peut pas forcer, même en envoyant le champ
        $merchant = $this->createOrder(['deliver_today_anyway' => true], $this->merchantUser)->fresh();
        $this->assertSame($tomorrow, $merchant->delivery_scheduled_date->toDateString());
        $this->assertFalse($merchant->after_cutoff);

        Sanctum::actingAs($this->merchantUser);
        $this->getJson("/api/v1/orders/{$merchant->id}")->assertOk()->assertJsonPath('data.after_cutoff', false);
    }

    public function test_with_the_day_open_the_field_changes_nothing(): void
    {
        $this->travelTo(now()->setTime(10, 0));
        $order = $this->createOrder(['deliver_today_anyway' => true], $this->dispatcher)->fresh();

        $this->assertFalse($order->after_cutoff);
        $this->assertSame(0, $order->events()->where('note', 'like', '%malgré la fermeture%')->count());
    }

    public function test_the_screen_knows_who_may_force_today(): void
    {
        foreach ([[$this->dispatcher, true], [$this->admin, true], [$this->merchantUser, false]] as [$user, $may]) {
            Sanctum::actingAs($user);
            $this->getJson('/api/v1/delivery-day')->assertOk()
                ->assertJsonPath('data.closed', true)
                ->assertJsonPath('data.can_force_today', $may);
        }

        // Un autre rôle de l'équipe (caissier) : non
        $cashier = User::factory()->create(['company_id' => $this->company->id]);
        $cashier->assignRole('cashier');
        $this->assertFalse(app(DeliveryDay::class)->canForceToday($cashier));
    }
}
