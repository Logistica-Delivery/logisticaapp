<?php

namespace Tests\Feature\Api;

use App\Enums\OrderStatus;
use App\Models\OrderEvent;
use App\Notifications\OrderAlert;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsDeliveryWorld;
use Tests\TestCase;

/**
 * Modification d'une course : ce qui reste modifiable selon le statut, aperçu du nouveau prix.
 */
class OrderEditTest extends TestCase
{
    use BuildsDeliveryWorld, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildWorld();
    }

    public function test_order_says_everything_is_editable_before_pickup(): void
    {
        $order = $this->createOrder();
        Sanctum::actingAs($this->dispatcher);

        $this->getJson("/api/v1/orders/{$order->id}")->assertOk()
            ->assertJsonPath('data.edit.allowed', true)
            ->assertJsonPath('data.edit.reason', null)
            ->assertJsonPath('data.edit.locked', []);
    }

    public function test_after_pickup_only_delivery_stays_editable(): void
    {
        $order = $this->createOrder();
        $order->forceFill(['status' => OrderStatus::PickedUp])->save();
        Sanctum::actingAs($this->dispatcher);

        $locked = $this->getJson("/api/v1/orders/{$order->id}")->assertOk()
            ->assertJsonPath('data.edit.allowed', true)
            ->json('data.edit.locked');

        $this->assertArrayHasKey('pickup_address', $locked);
        $this->assertArrayHasKey('items_amount', $locked);
        $this->assertArrayHasKey('weight_kg', $locked);
        $this->assertArrayNotHasKey('recipient_phone', $locked);
        $this->assertArrayNotHasKey('delivery_zone_id', $locked);

        $this->patchJson("/api/v1/orders/{$order->id}", ['items_amount' => 1])->assertUnprocessable();
        $this->patchJson("/api/v1/orders/{$order->id}", ['recipient_name' => 'Awa Koné'])->assertOk()
            ->assertJsonPath('data.recipient.name', 'Awa Koné');
    }

    public function test_finished_order_is_not_editable(): void
    {
        $order = $this->createOrder();
        $order->forceFill(['status' => OrderStatus::Delivered])->save();
        Sanctum::actingAs($this->admin);

        $this->getJson("/api/v1/orders/{$order->id}")->assertOk()
            ->assertJsonPath('data.edit.allowed', false)
            ->assertJsonPath('data.edit.reason', 'Une course « '.OrderStatus::Delivered->label().' » ne peut plus être modifiée.');
        $this->patchJson("/api/v1/orders/{$order->id}", ['recipient_name' => 'x'])->assertUnprocessable();
    }

    public function test_preview_gives_the_new_amounts_without_saving(): void
    {
        $order = $this->createOrder(['fee_payer' => 'merchant']);
        $fees = $order->totalFees();
        Sanctum::actingAs($this->dispatcher);

        $this->postJson("/api/v1/orders/{$order->id}/edit-preview", ['items_amount' => 25000, 'fee_payer' => 'recipient'])
            ->assertOk()
            ->assertJsonPath('data.before.cod_amount', 10000)
            ->assertJsonPath('data.after.total_fees', $fees)
            ->assertJsonPath('data.after.cod_amount', 25000 + $fees);

        $order->refresh();
        $this->assertSame(10000, (int) $order->items_amount);
        $this->assertSame(10000, (int) $order->cod_amount);
        $this->assertSame(0, OrderEvent::where('order_id', $order->id)->where('type', 'edited')->count());
    }

    public function test_preview_follows_the_same_rules_as_the_update(): void
    {
        $order = $this->createOrder();
        $order->forceFill(['status' => OrderStatus::PickedUp])->save();
        Sanctum::actingAs($this->dispatcher);

        $this->postJson("/api/v1/orders/{$order->id}/edit-preview", ['items_amount' => 1])->assertUnprocessable();
    }

    public function test_client_edits_parcel_and_amounts_before_pickup_only_on_its_own_orders(): void
    {
        $order = $this->createOrder(['fee_payer' => 'merchant']);
        Sanctum::actingAs($this->merchantUser);

        $this->patchJson("/api/v1/orders/{$order->id}", [
            'description' => '2 robes',
            'pickup_address' => 'Boutique, rue des Jardins',
            'items_amount' => 15000,
        ])->assertOk()
            ->assertJsonPath('data.package.description', '2 robes')
            ->assertJsonPath('data.pickup.address', 'Boutique, rue des Jardins')
            ->assertJsonPath('data.amounts.cod_amount', 15000);

        $this->assertSame(1, OrderEvent::where('order_id', $order->id)->where('type', 'edited')->count());
    }

    public function test_edit_is_refused_when_someone_changed_the_same_field_meanwhile(): void
    {
        $order = $this->createOrder();
        Sanctum::actingAs($this->dispatcher);

        // L'écran affichait l'ancienne adresse ; entre-temps, quelqu'un l'a corrigée
        $order->forceFill(['delivery_address' => 'Yopougon Maroc'])->save();

        $this->patchJson("/api/v1/orders/{$order->id}", [
            'delivery_address' => 'Yopougon Niangon',
            'expected' => ['delivery_address' => 'Yopougon Siporex'],
        ])->assertUnprocessable()->assertJsonValidationErrors('stale');
        $this->assertSame('Yopougon Maroc', $order->fresh()->delivery_address);

        // Un autre champ changé entre-temps ne bloque pas
        $this->patchJson("/api/v1/orders/{$order->id}", [
            'recipient_name' => 'Awa Koné',
            'expected' => ['recipient_name' => 'Jean Kouadio'],
        ])->assertOk()->assertJsonPath('data.recipient.name', 'Awa Koné');
    }

    public function test_history_tells_the_changes_in_plain_words(): void
    {
        $order = $this->createOrder(['fee_payer' => 'merchant']);
        Sanctum::actingAs($this->dispatcher);

        $events = $this->patchJson("/api/v1/orders/{$order->id}", [
            'delivery_zone_id' => $this->cocody->id,
            'items_amount' => 15000,
        ])->assertOk()->json('data.events');

        $lines = collect(collect($events)->firstWhere('type', 'edited')['meta']['changes_text'])->keyBy('field');
        $this->assertSame('Lieu de livraison', $lines['delivery_zone_id']['label']);
        $this->assertSame('Yopougon', $lines['delivery_zone_id']['from']);
        $this->assertSame('Cocody', $lines['delivery_zone_id']['to']);
        $this->assertSame('Montant des articles', $lines['items_amount']['label']);
        $this->assertStringContainsString('15', $lines['items_amount']['to']);
        $this->assertArrayNotHasKey('recipient_id', $lines->all());
    }

    public function test_courier_on_the_mission_is_told_about_the_new_address(): void
    {
        Notification::fake();
        $order = $this->createOrder();
        $order->forceFill(['status' => OrderStatus::Confirmed])->save();
        Sanctum::actingAs($this->dispatcher);
        $this->postJson("/api/v1/orders/{$order->id}/assign", ['type' => 'pickup', 'courier_id' => $this->courierA->id])->assertSuccessful();
        Notification::fake();

        $this->patchJson("/api/v1/orders/{$order->id}", ['delivery_address' => 'Yopougon Niangon'])->assertOk();
        Notification::assertSentTo($this->courierA->user, OrderAlert::class, fn (OrderAlert $a) => $a->kind === 'order_edited'
            && str_contains($a->body, 'adresse de livraison'));

        // Une référence corrigée ne dérange pas le livreur
        Notification::fake();
        $this->patchJson("/api/v1/orders/{$order->id}", ['merchant_reference' => 'CMD-77'])->assertOk();
        Notification::assertNotSentTo($this->courierA->user, OrderAlert::class);
    }

    public function test_bulk_edit_changes_the_day_and_reports_refused_orders(): void
    {
        $open = $this->createOrder();
        $done = $this->createOrder();
        $done->forceFill(['status' => OrderStatus::Delivered])->save();
        $day = now()->addDays(2)->toDateString();
        Sanctum::actingAs($this->dispatcher);

        $this->postJson('/api/v1/orders/bulk-edit', ['order_ids' => [$open->id, $done->id], 'delivery_scheduled_date' => $day, 'delivery_time_slot' => '08-12'])
            ->assertOk()
            ->assertJsonPath('data.updated', [$open->id])
            ->assertJsonStructure(['data' => ['errors' => [$done->id]]]);

        $this->assertSame($day, $open->fresh()->delivery_scheduled_date->toDateString());
        $this->assertSame('08-12', $open->fresh()->delivery_time_slot);

        $this->postJson('/api/v1/orders/bulk-edit', ['order_ids' => [$open->id]])->assertUnprocessable();
        Sanctum::actingAs($this->merchantUser);
        $this->postJson('/api/v1/orders/bulk-edit', ['order_ids' => [$open->id], 'delivery_scheduled_date' => $day])->assertForbidden();
    }
}
