<?php

namespace Tests\Feature\Api;

use App\Enums\OrderEventType;
use App\Models\Merchant;
use App\Models\Order;
use App\Models\OrderAttachment;
use App\Services\Orders\OrderJournal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsDeliveryWorld;
use Tests\TestCase;

/**
 * Accès par objet imbriqué (IDOR) : dans /orders/{order}/attachments/{attachment}, l'autorisation porte sur la
 * course. L'attaquant met donc SA course (contrôle réussi) et la pièce jointe de la course d'un AUTRE client :
 * la pièce jointe doit appartenir à la course de l'adresse, sinon 404.
 */
class NestedResourceAccessTest extends TestCase
{
    use BuildsDeliveryWorld, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildWorld();
        Storage::fake('local');
    }

    private function photoOf(Order $order): OrderAttachment
    {
        $event = app(OrderJournal::class)->record($order, $this->dispatcher, OrderEventType::ProofAdded, ['visible_to_merchant' => true]);
        Storage::disk('local')->put("orders/{$order->id}/preuve.jpg", 'photo de la course '.$order->id);

        return OrderAttachment::create([
            'order_id' => $order->id,
            'event_id' => $event->id,
            'type' => 'photo_delivery',
            'disk' => 'local',
            'path' => "orders/{$order->id}/preuve.jpg",
            'mime_type' => 'image/jpeg',
            'uploaded_by' => $this->dispatcher->id,
        ]);
    }

    public function test_a_merchant_cannot_read_another_merchants_photo_through_its_own_order(): void
    {
        $mine = $this->createOrder();
        $other = Merchant::factory()->create(['company_id' => $this->company->id, 'pickup_zone_id' => $this->cocody->id]);
        $theirs = $this->createOrder(actor: $this->admin, merchant: $other);
        $theirPhoto = $this->photoOf($theirs);

        Sanctum::actingAs($this->merchantUser);

        // Accès direct : refusé par la politique d'accès de la course
        $this->get("/api/v1/orders/{$theirs->id}/attachments/{$theirPhoto->id}")->assertForbidden();

        // Substitution : ma course dans l'adresse, la photo de l'autre client au bout
        $this->get("/api/v1/orders/{$mine->id}/attachments/{$theirPhoto->id}")->assertNotFound();

        // Témoin : sa propre photo, il la voit (le test ne passe pas « parce que tout est refusé »)
        $myPhoto = $this->photoOf($mine);
        $this->get("/api/v1/orders/{$mine->id}/attachments/{$myPhoto->id}")->assertOk();
    }
}
