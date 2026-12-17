<?php

namespace Tests\Feature\Api;

use App\Enums\OrderStatus;
use App\Models\DischargeSlip;
use App\Models\Merchant;
use App\Models\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsDeliveryWorld;
use Tests\TestCase;

/**
 * Décharge (distribution, MAD) : fournie par le client au ramassage, signée par le destinataire, photographiée par
 * le livreur pour valider la livraison, puis rendue au client sur un bon de remise des décharges.
 */
class DischargeTest extends TestCase
{
    use BuildsDeliveryWorld;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildWorld();
        $this->travelTo('2026-11-23 10:00:00');
        foreach ([$this->cocody, $this->yopougon, $this->plateau] as $zone) {
            $zone->update(['in_forfait' => true]);
        }
        $this->merchant->syncActivities(['ecommerce', 'distribution']);
        // Ni nom, ni photo demandés par les réglages : seule la décharge demande la photo
        $this->company->update(['activity_options' => ['distribution' => ['proof_name' => false, 'proof_photo' => false, 'receipt_label' => false]]]);
        Sanctum::actingAs($this->admin);
        $this->postJson("/api/v1/merchants/{$this->merchant->id}/billing-plans", [
            'formula' => 'distribution_contract', 'monthly_fee' => 50000, 'included_quantity' => 50, 'overage_price' => 800,
            'delivery_delay' => '48h', 'starts_on' => '2026-11-01',
        ])->assertCreated();
    }

    private function deliveredWithDischarge(?Merchant $merchant = null): Order
    {
        $order = $this->createOrder(['activity' => 'distribution', 'requires_discharge' => true], null, $merchant);
        $order->forceFill(['status' => OrderStatus::Delivered, 'delivered_at' => now(), 'delivery_courier_id' => $this->courierA->id])->save();

        return $order;
    }

    public function test_discharge_requires_the_signed_photo_to_deliver(): void
    {
        $order = $this->createOrder(['activity' => 'distribution', 'requires_discharge' => true, 'discharge_note' => '2 exemplaires']);
        $plain = $this->createOrder(['activity' => 'distribution', 'discharge_note' => 'ignorée sans décharge']);
        $this->assertNull($plain->discharge_note);
        foreach ([$order, $plain] as $o) {
            $o->forceFill(['status' => OrderStatus::OutForDelivery])->save();
        }
        Sanctum::actingAs($this->dispatcher);

        $this->getJson("/api/v1/orders/{$order->id}")->assertOk()
            ->assertJsonPath('data.package.requires_discharge', true)
            ->assertJsonPath('data.package.discharge_note', '2 exemplaires')
            ->assertJsonPath('data.proof.discharge', true)
            ->assertJsonPath('data.proof.proof_photo', true);

        // Sans photo : livraison refusée ; avec la photo de la décharge signée : livrée
        $this->postJson("/api/v1/orders/{$order->id}/status", ['status' => 'delivered'])->assertUnprocessable()
            ->assertJsonValidationErrors('photo')
            ->assertJsonFragment(['Prenez une photo de la décharge signée avant de valider.']);
        $this->post("/api/v1/orders/{$order->id}/attachments", ['type' => 'photo_delivery', 'file' => UploadedFile::fake()->image('d.jpg')], ['Accept' => 'application/json'])->assertCreated();
        $this->postJson("/api/v1/orders/{$order->id}/status", ['status' => 'delivered'])->assertOk();

        // Course sans décharge : pas de photo demandée
        $this->getJson("/api/v1/orders/{$plain->id}")->assertJsonPath('data.proof.discharge', false)->assertJsonPath('data.proof.proof_photo', false);
        $this->postJson("/api/v1/orders/{$plain->id}/status", ['status' => 'delivered'])->assertOk();
    }

    public function test_e_commerce_courses_never_ask_for_a_discharge(): void
    {
        $order = $this->createOrder(['requires_discharge' => true, 'discharge_note' => 'non']);

        $this->assertFalse($order->requires_discharge);
        $this->assertNull($order->discharge_note);
    }

    public function test_the_signed_discharges_go_back_to_the_client_on_a_slip(): void
    {
        $first = $this->deliveredWithDischarge();
        $second = $this->deliveredWithDischarge();
        $this->createOrder(['activity' => 'distribution'])->forceFill(['status' => OrderStatus::Delivered])->save();
        Sanctum::actingAs($this->dispatcher);

        $this->getJson('/api/v1/discharge-slips')->assertOk()
            ->assertJsonCount(1, 'candidates')
            ->assertJsonCount(2, 'candidates.0.orders')
            ->assertJsonPath('candidates.0.orders.0.delivery_courier.id', $this->courierA->id);

        $slipId = $this->postJson('/api/v1/discharge-slips', ['merchant_id' => $this->merchant->id, 'courier_id' => $this->courierA->id, 'order_ids' => [$first->id, $second->id]])
            ->assertCreated()->assertJsonPath('data.orders_count', 2)->json('data.id');
        $this->getJson('/api/v1/discharge-slips')->assertJsonCount(0, 'candidates');
        // Déjà sur un bon : refusée sur un second
        $this->postJson('/api/v1/discharge-slips', ['merchant_id' => $this->merchant->id, 'order_ids' => [$first->id]])->assertUnprocessable();
        $this->getJson("/api/v1/orders/{$first->id}")->assertJsonPath('data.package.discharge_slip_id', $slipId);

        // Un autre livreur ne peut pas remettre ce bon
        Sanctum::actingAs($this->courierB->user);
        $this->getJson('/api/v1/courier/discharge-slips')->assertOk()->assertJsonCount(0, 'data');
        $this->postJson("/api/v1/discharge-slips/{$slipId}/hand-over", ['received_by_name' => 'M. Yao', 'signature' => $this->signature()])->assertUnprocessable();

        // Le livreur du bon : une décharge remise, l'autre reste à rendre
        Sanctum::actingAs($this->courierA->user);
        $this->getJson('/api/v1/courier/discharge-slips')->assertOk()->assertJsonPath('data.0.id', $slipId);
        $this->postJson("/api/v1/discharge-slips/{$slipId}/hand-over", ['received_by_name' => 'M. Yao'])->assertUnprocessable()->assertJsonValidationErrors('signature');
        $this->postJson("/api/v1/discharge-slips/{$slipId}/hand-over", ['received_by_name' => 'M. Yao', 'signature' => $this->signature(), 'order_ids' => [$first->id]])
            ->assertOk()->assertJsonPath('data.status', DischargeSlip::HANDED)->assertJsonPath('data.received_by_name', 'M. Yao');

        $this->assertNotNull($first->fresh()->discharge_returned_at);
        $this->assertNull($second->fresh()->discharge_returned_at);
        $this->assertNull($second->fresh()->discharge_slip_id);

        // Le client voit la décharge rendue sur sa course
        Sanctum::actingAs($this->merchantUser);
        $this->getJson("/api/v1/discharge-slips/{$slipId}")->assertOk();
        $this->assertNotNull($this->getJson("/api/v1/orders/{$first->id}")->json('data.package.discharge_returned_at'));
    }

    public function test_the_agency_hands_over_or_cancels_a_slip(): void
    {
        $order = $this->deliveredWithDischarge();
        Sanctum::actingAs($this->dispatcher);

        // Annulé : la décharge redevient à rendre
        $slipId = $this->postJson('/api/v1/discharge-slips', ['merchant_id' => $this->merchant->id, 'order_ids' => [$order->id]])->assertCreated()->json('data.id');
        $this->postJson("/api/v1/discharge-slips/{$slipId}/cancel")->assertOk()->assertJsonPath('data.status', DischargeSlip::CANCELLED);
        $this->assertNull($order->fresh()->discharge_slip_id);

        // Sans livreur : le client vient à l'agence, l'équipe enregistre la remise signée
        $slipId = $this->postJson('/api/v1/discharge-slips', ['merchant_id' => $this->merchant->id, 'order_ids' => [$order->id]])->assertCreated()->json('data.id');
        $this->postJson("/api/v1/discharge-slips/{$slipId}/hand-over", ['received_by_name' => 'Mme Koné', 'signature' => $this->signature()])->assertOk()
            ->assertJsonPath('data.status', DischargeSlip::HANDED);
        $this->assertNotNull($order->fresh()->discharge_returned_at);

        // Le client et les livreurs ne gèrent pas les bons
        Sanctum::actingAs($this->merchantUser);
        $this->getJson('/api/v1/discharge-slips')->assertForbidden();
    }

    private function signature(): string
    {
        return 'data:image/png;base64,'.base64_encode(UploadedFile::fake()->image('s.png', 20, 10)->getContent());
    }
}
