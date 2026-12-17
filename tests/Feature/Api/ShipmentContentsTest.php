<?php

namespace Tests\Feature\Api;

use App\Enums\Activity;
use App\Models\BillingPlan;
use App\Models\DistributionRate;
use App\Models\Merchant;
use App\Models\Order;
use App\Services\Finance\ClientInvoicing;
use App\Services\Finance\ClientSpace;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsDeliveryWorld;
use Tests\TestCase;

/**
 * Chèques, plis et colis remis ensemble par le client : une seule course qui garde le détail des envois. En
 * distribution, chaque type est facturé avec sa règle ; plusieurs colis comptent pour un, sur leur poids total.
 */
class ShipmentContentsTest extends TestCase
{
    use BuildsDeliveryWorld;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildWorld();
        $this->travelTo('2026-11-10 10:00:00');
        foreach ([$this->cocody, $this->yopougon, $this->plateau] as $zone) {
            $zone->update(['in_forfait' => true]);
        }
    }

    private function plan(Merchant $merchant, array $attributes): BillingPlan
    {
        $merchant->syncActivities([str_starts_with($attributes['formula'], 'mad') ? 'mad' : 'distribution']);
        Sanctum::actingAs($this->admin);
        $id = $this->postJson("/api/v1/merchants/{$merchant->id}/billing-plans", [
            'monthly_fee' => 50000,
            'included_quantity' => 50,
            'overage_price' => 800,
            'delivery_delay' => '48h',
            'cheque_price' => 1500,
            'extra_kg_price' => 300,
            'starts_on' => '2026-11-01',
            ...$attributes,
        ])->assertCreated()->json('data.id');

        return BillingPlan::findOrFail($id);
    }

    private function payload(string $activity, array $contents, array $extra = []): array
    {
        return [
            'merchant_id' => $this->merchant->id,
            'activity' => $activity,
            'recipient_name' => 'Jean Kouadio',
            'recipient_phone' => '0707070707',
            'delivery_zone_id' => $this->yopougon->id,
            'delivery_address' => 'Yopougon Siporex',
            'shipment_contents' => $contents,
            ...$extra,
        ];
    }

    public function test_distribution_keeps_cheques_plis_and_colis_on_a_single_course_billed_line_by_line(): void
    {
        $this->plan($this->merchant, ['formula' => 'distribution_contract']);
        Sanctum::actingAs($this->admin);

        $response = $this->postJson('/api/v1/orders', $this->payload('distribution', [
            ['type' => 'colis', 'quantity' => 4],
            ['type' => 'pli', 'quantity' => 5],
            ['type' => 'cheque', 'quantity' => 3],
        ], ['weight_kg' => 7, 'declared_value' => 20000, 'description' => 'Dossiers', 'pli_kind' => 'Facture']))->assertCreated()
            ->assertJsonPath('group', [])
            ->assertJsonPath('data.package.shipment_contents.0.type', 'cheque')
            ->assertJsonPath('data.package.shipment_contents.2.quantity', 4)
            ->assertJsonPath('data.billing.lines.2.type', 'colis');

        $order = Order::sole();
        $this->assertSame($response->json('data.id'), $order->id);
        $this->assertNull($order->shipment_group);
        $this->assertSame(['cheque', 3, 'Facture', 20000, 'Dossiers'], [$order->shipment_type->value, $order->shipment_quantity, $order->pli_kind, $order->declared_value, $order->description]);
        $this->assertEquals(7, $order->weight_kg);

        // Chaque type avec sa règle : chèques à l'unité, plis un à un dans le forfait, les 4 colis pour un
        // (2 kg au-delà de 5 kg sur leur poids total)
        $lines = collect($order->pricing_details['billing']['lines'])->keyBy('type');
        $this->assertSame(['cheque', 3, 4500], [$lines['cheque']['basis'], $lines['cheque']['units'], $lines['cheque']['amount']]);
        $this->assertSame(['forfait', 5, 0], [$lines['pli']['basis'], $lines['pli']['units'], $lines['pli']['amount']]);
        $this->assertSame(['forfait', 1, 600, 2], [$lines['colis']['basis'], $lines['colis']['units'], $lines['colis']['amount'], $lines['colis']['extra_kg']]);
        $this->assertSame(['forfait', 9, 5100], [$order->billing_basis, $order->billing_units, $order->billing_amount]);

        // Facture du mois : 6 envois dans le forfait (5 plis + les colis), 2 kg en plus, 3 chèques
        $lines = app(ClientInvoicing::class)->lines($this->merchant->fresh(), Activity::Distribution, CarbonImmutable::parse('2026-11-01'), CarbonImmutable::parse('2026-12-01'));
        $byKind = collect($lines)->keyBy('kind');
        $this->assertSame(50000, $byKind['forfait']['amount']);
        $this->assertSame(6, $byKind['included']['quantity']);
        $this->assertSame([2, 300], [$byKind['extra_kg']['quantity'], $byKind['extra_kg']['unit_price']]);
        $this->assertSame([3, 1500], [$byKind['cheque']['quantity'], $byKind['cheque']['unit_price']]);
        $this->assertSame(50000 + 600 + 4500, (int) array_sum(array_column($lines, 'amount')));

        // Décompte du forfait du client : les 6 envois
        $this->assertSame(6, app(ClientSpace::class)->usage($this->merchant->fresh(), Activity::Distribution)['used']);
    }

    public function test_several_colis_are_billed_as_one_on_their_total_weight(): void
    {
        $this->plan($this->merchant, ['formula' => 'distribution_contract']);
        Sanctum::actingAs($this->admin);

        // 3 colis, 4 kg en tout : un colis, rien en plus
        $this->postJson('/api/v1/orders', $this->payload('distribution', [['type' => 'colis', 'quantity' => 3]], ['weight_kg' => 4]))->assertCreated()
            ->assertJsonPath('data.package.shipment_quantity', 3);
        $light = Order::query()->latest('id')->first();
        $this->assertSame(['forfait', 1, 0], [$light->billing_basis, $light->billing_units, $light->billing_amount]);

        // 3 colis, 8 kg en tout : un colis + 3 kg au-delà de 5 kg (pas 3 franchises de 5 kg)
        $this->postJson('/api/v1/orders', $this->payload('distribution', [['type' => 'colis', 'quantity' => 3]], ['weight_kg' => 8]))->assertCreated();
        $heavy = Order::query()->latest('id')->first();
        $this->assertSame([1, 900, 3], [$heavy->billing_units, $heavy->billing_amount, $heavy->pricing_details['billing']['extra_kg']]);
    }

    public function test_unit_formula_prices_each_type_and_several_colis_once(): void
    {
        $this->plan($this->merchant, ['formula' => 'distribution_unit', 'monthly_fee' => 0, 'included_quantity' => 0, 'overage_price' => 0, 'delivery_delay' => '24h']);
        foreach (['pli' => 1500, 'colis' => 2500, 'cheque' => 2000] as $type => $price) {
            DistributionRate::withoutGlobalScopes()->create(['company_id' => $this->merchant->company_id, 'merchant_id' => null, 'delivery_delay' => '24h', 'shipment_type' => $type, 'price' => $price]);
        }
        Sanctum::actingAs($this->admin);

        // 2 plis + 1 chèque + 3 colis (6,5 kg) : 2 × 1 500 + 2 000 + 2 500 + 2 kg × 300
        $this->postJson('/api/v1/orders', $this->payload('distribution', [
            ['type' => 'pli', 'quantity' => 2],
            ['type' => 'cheque', 'quantity' => 1],
            ['type' => 'colis', 'quantity' => 3],
        ], ['weight_kg' => 6.5, 'delivery_delay' => '24h']))->assertCreated();

        $order = Order::sole();
        $this->assertSame(3000 + 2000 + 2500 + 600, $order->billing_amount);
        $this->assertSame('unit', $order->billing_basis);

        // Devis pendant la saisie : même calcul, une ligne par type
        $this->postJson('/api/v1/quotes', [
            'merchant_id' => $this->merchant->id,
            'activity' => 'distribution',
            'delivery_zone_id' => $this->yopougon->id,
            'delivery_delay' => '24h',
            'weight_kg' => 6.5,
            'shipment_contents' => [['type' => 'pli', 'quantity' => 2], ['type' => 'cheque'], ['type' => 'colis', 'quantity' => 3]],
        ])->assertOk()
            ->assertJsonPath('data.billing.amount', 8100)
            ->assertJsonCount(3, 'data.billing.lines');
    }

    public function test_mad_keeps_cheques_plis_and_colis_on_a_single_course(): void
    {
        $this->plan($this->merchant, ['formula' => 'mad_contract']);
        Sanctum::actingAs($this->admin);

        $response = $this->postJson('/api/v1/orders', $this->payload('mad', [
            ['type' => 'pli', 'quantity' => 5],
            ['type' => 'colis', 'quantity' => 1],
            ['type' => 'cheque', 'quantity' => 2],
        ], ['pli_kind' => 'Courrier']))->assertCreated()
            ->assertJsonPath('group', [])
            ->assertJsonPath('data.package.shipment_contents.0.type', 'cheque')
            ->assertJsonPath('data.package.shipment_contents.1.quantity', 5)
            ->assertJsonPath('data.package.shipment_contents.2.label', 'Colis');

        $order = Order::sole();
        $this->assertSame($response->json('data.id'), $order->id);
        $this->assertSame('cheque', $order->shipment_type->value);
        $this->assertSame(2, $order->shipment_quantity);
        // Le type de pli est gardé : la course contient des plis
        $this->assertSame('Courrier', $order->pli_kind);
        $this->assertNull($order->shipment_group);

        // Type changé à la main : le détail n'est plus à jour
        $order->update(['shipment_type' => 'colis']);
        $this->assertNull($order->fresh()->shipment_contents);
    }

    public function test_single_type_or_ecommerce_creates_an_ordinary_course(): void
    {
        $this->plan($this->merchant, ['formula' => 'distribution_contract']);
        Sanctum::actingAs($this->admin);

        $this->postJson('/api/v1/orders', $this->payload('distribution', [['type' => 'pli', 'quantity' => 4]]))->assertCreated()
            ->assertJsonPath('data.package.shipment_type', 'pli')
            ->assertJsonPath('data.package.shipment_quantity', 4)
            ->assertJsonPath('data.package.shipment_contents', []);
        $this->assertNull(Order::sole()->shipment_group);

        // Deux fois le même type : refusé
        $this->postJson('/api/v1/orders', $this->payload('distribution', [['type' => 'pli'], ['type' => 'pli']]))
            ->assertUnprocessable()->assertJsonValidationErrors('shipment_contents.0.type');
    }
}
