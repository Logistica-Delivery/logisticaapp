<?php

namespace Tests\Feature\Api;

use App\Enums\OrderStatus;
use App\Models\BillingPlan;
use App\Models\Destination;
use App\Models\Merchant;
use App\Models\Product;
use App\Models\StockLevel;
use App\Services\Stock\StockKeeper;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsDeliveryWorld;
use Tests\TestCase;

/**
 * Modification d'une course, avant le ramassage : articles (stock réajusté), départ et demandeur, destination de
 * l'annuaire, et changement de client ou d'activité (autorisation à part).
 */
class OrderEditLinksTest extends TestCase
{
    use BuildsDeliveryWorld, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildWorld();
    }

    private function product(string $name, int $price, int $stock): Product
    {
        $product = Product::create(['company_id' => $this->company->id, 'merchant_id' => $this->merchant->id, 'name' => $name, 'price' => $price]);
        $keeper = app(StockKeeper::class);
        $keeper->receive($this->admin, $product, $keeper->location($this->merchant), $stock);

        return $product;
    }

    private function distribution(): void
    {
        $this->travelTo('2026-11-10 10:00:00');
        foreach ([$this->cocody, $this->yopougon, $this->plateau] as $zone) {
            $zone->update(['in_forfait' => true]);
        }
        Sanctum::actingAs($this->admin);
        $id = $this->postJson("/api/v1/merchants/{$this->merchant->id}/billing-plans", [
            'formula' => 'distribution_contract', 'monthly_fee' => 50000, 'included_quantity' => 100, 'overage_price' => 800,
            'delivery_delay' => '48h', 'cheque_price' => 1500, 'extra_kg_price' => 300, 'starts_on' => '2026-11-01',
        ])->assertCreated()->json('data.id');
        $this->merchant->syncActivities([BillingPlan::findOrFail($id)->activity]);
    }

    public function test_items_are_replaced_and_the_stock_follows(): void
    {
        $dress = $this->product('Robe wax', 12000, 10);
        $bag = $this->product('Sac', 5000, 4);
        $order = $this->createOrder(['items' => [['product_id' => $dress->id, 'quantity' => 2]], 'items_amount' => null, 'fee_payer' => 'merchant']);
        $this->assertSame(24000, $order->items_amount);
        $this->assertSame(2, StockLevel::where('product_id', $dress->id)->value('reserved'));

        Sanctum::actingAs($this->merchantUser);
        $this->patchJson("/api/v1/orders/{$order->id}", ['items' => [
            ['product_id' => $dress->id, 'quantity' => 1],
            ['product_id' => $bag->id, 'quantity' => 3],
            ['label' => 'Emballage cadeau', 'quantity' => 1, 'unit_price' => 500],
        ]])->assertOk()
            ->assertJsonPath('data.amounts.items_amount', 27500)
            ->assertJsonCount(3, 'data.items');

        $this->assertSame(1, StockLevel::where('product_id', $dress->id)->value('reserved'));
        $this->assertSame(3, StockLevel::where('product_id', $bag->id)->value('reserved'));

        // Stock insuffisant : rien ne change
        $this->patchJson("/api/v1/orders/{$order->id}", ['items' => [['product_id' => $bag->id, 'quantity' => 9]]])
            ->assertUnprocessable()->assertJsonValidationErrors('items');
        $this->assertSame(3, StockLevel::where('product_id', $bag->id)->value('reserved'));
        $this->assertSame(1, StockLevel::where('product_id', $dress->id)->value('reserved'));

        $event = $this->getJson("/api/v1/orders/{$order->id}")->assertOk()->collect('data.events')->last(fn ($e) => $e['type'] === 'edited');
        $line = collect($event['meta']['changes_text'])->firstWhere('field', 'items');
        $this->assertSame('2 × Robe wax', $line['from']);
        $this->assertSame('1 × Robe wax, 3 × Sac, 1 × Emballage cadeau', $line['to']);

        // Après le ramassage : les articles ne se modifient plus
        $order->forceFill(['status' => OrderStatus::PickedUp])->save();
        $this->patchJson("/api/v1/orders/{$order->id}", ['items' => []])->assertUnprocessable();
    }

    public function test_only_the_admin_moves_an_order_to_another_client(): void
    {
        $other = Merchant::factory()->create([
            'company_id' => $this->company->id, 'business_name' => 'Autre Boutique', 'pickup_zone_id' => $this->angre->id,
            'pickup_address' => 'Angré Château', 'phone' => '0505050505',
        ]);
        $order = $this->createOrder(['fee_payer' => 'merchant']);
        $this->assertSame(1500, $order->delivery_fee);

        Sanctum::actingAs($this->dispatcher);
        $this->patchJson("/api/v1/orders/{$order->id}", ['merchant_id' => $other->id])->assertForbidden();
        Sanctum::actingAs($this->merchantUser);
        $this->patchJson("/api/v1/orders/{$order->id}", ['merchant_id' => $other->id])->assertForbidden();

        Sanctum::actingAs($this->admin);
        $this->postJson("/api/v1/orders/{$order->id}/edit-preview", ['merchant_id' => $other->id])->assertOk();
        $this->assertSame($this->merchant->id, $order->fresh()->merchant_id);

        $this->patchJson("/api/v1/orders/{$order->id}", ['merchant_id' => $other->id])->assertOk()
            ->assertJsonPath('data.merchant_id', $other->id)
            ->assertJsonPath('data.pickup.zone_id', $this->angre->id)
            ->assertJsonPath('data.pickup.address', 'Angré Château');

        $order->refresh();
        $this->assertSame($other->id, $order->recipient->merchant_id);
        $event = $this->getJson("/api/v1/orders/{$order->id}")->collect('data.events')->last(fn ($e) => $e['type'] === 'edited');
        $line = collect($event['meta']['changes_text'])->firstWhere('field', 'merchant_id');
        $this->assertSame(['Boutique Test', 'Autre Boutique'], [$line['from'], $line['to']]);
    }

    public function test_an_order_with_stock_products_stays_with_its_client(): void
    {
        $dress = $this->product('Robe wax', 12000, 10);
        $other = Merchant::factory()->create(['company_id' => $this->company->id, 'pickup_zone_id' => $this->cocody->id, 'pickup_address' => 'Angré']);
        $order = $this->createOrder(['items' => [['product_id' => $dress->id, 'quantity' => 1]], 'fee_payer' => 'merchant']);

        Sanctum::actingAs($this->admin);
        $this->patchJson("/api/v1/orders/{$order->id}", ['merchant_id' => $other->id])
            ->assertUnprocessable()->assertJsonValidationErrors('merchant_id');
        $this->assertSame($this->merchant->id, $order->fresh()->merchant_id);
    }

    public function test_departure_and_requester_change_before_pickup(): void
    {
        $this->distribution();
        $make = fn (array $data) => $this->postJson("/api/v1/merchants/{$this->merchant->id}/departments", $data)->assertCreated()->json('data.id');
        $finance = $make(['name' => 'Finance', 'manager_name' => 'Mme Bamba', 'phone' => '0101010101']);
        $legal = $make(['name' => 'Juridique', 'manager_name' => 'M. Yao', 'phone' => '0202020202', 'pickup_zone_id' => $this->plateau->id, 'pickup_address' => 'Tour B']);

        $order = $this->createOrder(['activity' => 'distribution', 'shipment_type' => 'pli', 'department_id' => $finance, 'requested_by' => 'Awa'], $this->admin);
        $this->assertSame($finance, $order->department_id);
        $this->assertSame($this->cocody->id, $order->pickup_zone_id);

        Sanctum::actingAs($this->dispatcher);
        $this->patchJson("/api/v1/orders/{$order->id}", ['department_id' => $legal, 'requested_by' => 'Koné'])->assertOk()
            ->assertJsonPath('data.department.name', 'Juridique')
            ->assertJsonPath('data.requested_by', 'Koné')
            ->assertJsonPath('data.pickup.zone_id', $this->plateau->id)
            ->assertJsonPath('data.pickup.address', 'Tour B')
            ->assertJsonPath('data.pickup.phone', '+2250202020202');

        // Retour au siège : on ramasse de nouveau chez le client
        $this->patchJson("/api/v1/orders/{$order->id}", ['department_id' => null])->assertOk()
            ->assertJsonPath('data.department', null)
            ->assertJsonPath('data.pickup.zone_id', $this->cocody->id)
            ->assertJsonPath('data.pickup.address', 'Riviera 2');

        // Courrier interne : le département destinataire donne l'adresse de livraison
        $this->patchJson("/api/v1/orders/{$order->id}", ['to_department_id' => $legal])->assertOk()
            ->assertJsonPath('data.to_department.name', 'Juridique')
            ->assertJsonPath('data.delivery.zone_id', $this->plateau->id)
            ->assertJsonPath('data.recipient.name', 'M. Yao');
        $this->assertNull($order->fresh()->recipient_id);

        $order->forceFill(['status' => OrderStatus::PickedUp])->save();
        $this->patchJson("/api/v1/orders/{$order->id}", ['department_id' => $finance])->assertUnprocessable();
    }

    public function test_a_directory_destination_fills_the_delivery(): void
    {
        $this->distribution();
        $this->company->forceFill(['destination_settings' => ['enabled' => true, 'activities' => ['distribution', 'mad']]])->save();
        $bank = Destination::create(['company_id' => $this->company->id, 'name' => 'Banque Atlantique', 'zone_id' => $this->plateau->id, 'address' => 'Avenue Noguès', 'phone' => '+2250707000001', 'status' => 'active', 'source' => 'manual']);
        $order = $this->createOrder(['activity' => 'distribution', 'shipment_type' => 'pli'], $this->admin);

        Sanctum::actingAs($this->dispatcher);
        $this->patchJson("/api/v1/orders/{$order->id}", ['destination_id' => $bank->id])->assertOk()
            ->assertJsonPath('data.destination.id', $bank->id)
            ->assertJsonPath('data.recipient.phone', '+2250707000001')
            ->assertJsonPath('data.delivery.zone_id', $this->plateau->id)
            ->assertJsonPath('data.delivery.address', 'Avenue Noguès');
    }

    public function test_the_admin_moves_an_order_to_another_activity(): void
    {
        $this->distribution();
        $this->merchant->syncActivities(['ecommerce', 'distribution']);
        $order = $this->createOrder(['activity' => 'ecommerce', 'fee_payer' => 'recipient']);
        $this->assertSame(11500, $order->cod_amount);

        Sanctum::actingAs($this->dispatcher);
        $this->patchJson("/api/v1/orders/{$order->id}", ['activity' => 'distribution', 'shipment_type' => 'pli'])->assertForbidden();

        Sanctum::actingAs($this->admin);
        $this->patchJson("/api/v1/orders/{$order->id}", ['activity' => 'mad'])->assertUnprocessable()->assertJsonValidationErrors('activity');
        $this->patchJson("/api/v1/orders/{$order->id}", ['activity' => 'distribution', 'shipment_type' => 'pli'])->assertOk()
            ->assertJsonPath('data.activity', 'distribution')
            ->assertJsonPath('data.billed_monthly', true)
            ->assertJsonPath('data.amounts.items_amount', 0)
            ->assertJsonPath('data.amounts.cod_amount', 0);
        $this->assertNotNull($order->fresh()->billing_plan_id);

        // Retour en e-commerce : tarif de la course, frais payés selon le réglage du client
        $this->patchJson("/api/v1/orders/{$order->id}", ['activity' => 'ecommerce', 'items_amount' => 8000, 'fee_payer' => 'recipient'])->assertOk()
            ->assertJsonPath('data.activity', 'ecommerce')
            ->assertJsonPath('data.amounts.cod_amount', 9500);
        $this->assertNull($order->fresh()->billing_plan_id);
    }
}
