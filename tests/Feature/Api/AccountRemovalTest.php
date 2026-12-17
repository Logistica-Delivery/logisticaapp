<?php

namespace Tests\Feature\Api;

use App\Enums\AssignmentStatus;
use App\Enums\AssignmentType;
use App\Enums\OrderStatus;
use App\Enums\Role;
use App\Models\CashCollection;
use App\Models\Courier;
use App\Models\OrderAssignment;
use App\Models\User;
use App\Models\UserAccountEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsDeliveryWorld;
use Tests\TestCase;

/**
 * Suppression d'un compte : définitive sans historique, sinon anonymisé et archivé ; refusée tant qu'il reste
 * des courses, des colis ou de l'argent à régler.
 */
class AccountRemovalTest extends TestCase
{
    use BuildsDeliveryWorld, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildWorld();
        Storage::fake('local');
        Sanctum::actingAs($this->admin);
    }

    private function newCourier(): Courier
    {
        return Courier::factory()->create(['company_id' => $this->company->id]);
    }

    public function test_a_courier_without_history_is_deleted_for_good_and_his_phone_is_free_again(): void
    {
        $courier = $this->newCourier();
        $user = $courier->user;
        Storage::disk('local')->put('couriers/photo.jpg', 'x');
        $courier->forceFill(['photo_path' => 'couriers/photo.jpg'])->save();
        $courier->zones()->attach($this->cocody->id);
        $user->createToken('app');

        $this->getJson("/api/v1/users/{$user->id}/removal")->assertOk()
            ->assertJsonPath('data.mode', 'delete')->assertJsonPath('data.blockers', [])->assertJsonPath('data.history', []);

        $this->deleteJson("/api/v1/users/{$user->id}")->assertOk()->assertJsonPath('data.mode', 'delete');

        $this->assertDatabaseMissing('users', ['id' => $user->id]);
        $this->assertDatabaseMissing('couriers', ['id' => $courier->id]);
        $this->assertDatabaseMissing('courier_zone', ['courier_id' => $courier->id]);
        $this->assertDatabaseMissing('personal_access_tokens', ['tokenable_id' => $user->id]);
        Storage::disk('local')->assertMissing('couriers/photo.jpg');

        // Le même numéro peut servir à recréer le livreur
        $this->postJson('/api/v1/users', ['name' => 'Revenu', 'phone' => $user->phone, 'password' => 'motdepasse', 'role' => 'courier'])->assertCreated();
    }

    public function test_a_courier_with_history_is_anonymized_and_archived_and_his_courses_stay(): void
    {
        $courier = $this->newCourier();
        $user = $courier->user;
        $order = $this->createOrder();
        $order->forceFill(['status' => OrderStatus::Delivered, 'delivery_courier_id' => $courier->id, 'delivered_at' => now()])->save();
        $assignment = OrderAssignment::create(['order_id' => $order->id, 'courier_id' => $courier->id, 'type' => AssignmentType::Delivery,
            'status' => AssignmentStatus::Completed, 'assigned_at' => now()]);
        $courier->forceFill(['id_number' => 'CNI-123', 'vehicle_plate' => 'AB-123', 'current_lat' => 5.3, 'current_lng' => -4.0])->save();
        UserAccountEvent::record($user, $this->admin, UserAccountEvent::RENAMED, ['from' => 'Ancien nom', 'to' => $user->name]);

        $preview = $this->getJson("/api/v1/users/{$user->id}/removal")->assertOk()->json('data');
        $this->assertSame('archive', $preview['mode']);
        $this->assertContains(['label' => 'courses attribuées', 'count' => 1], $preview['history']);

        $phone = $user->phone;
        $this->deleteJson("/api/v1/users/{$user->id}")->assertOk()->assertJsonPath('data.mode', 'archive');

        $user->refresh();
        $this->assertSame("Livreur supprimé n° {$user->id}", $user->name);
        $this->assertNull($user->phone);
        $this->assertNull($user->email);
        $this->assertSame('suspended', $user->status->value);
        $this->assertNotNull($user->archived_at);
        $this->assertSame($this->admin->id, $user->archived_by);
        $this->assertNull($courier->fresh()->id_number);
        $this->assertNull($courier->fresh()->current_lat);
        $this->assertFalse($courier->fresh()->is_available);
        // L'historique reste : la course, l'attribution ; plus d'ancien nom dans le journal du compte
        $this->assertDatabaseHas('order_assignments', ['id' => $assignment->id, 'courier_id' => $courier->id]);
        $this->assertSame($courier->id, $order->fresh()->delivery_courier_id);
        $this->assertNull(UserAccountEvent::where('user_id', $user->id)->where('action', UserAccountEvent::RENAMED)->value('data'));
        $this->assertTrue(UserAccountEvent::where('user_id', $user->id)->where('action', UserAccountEvent::ARCHIVED)->exists());

        // Plus modifiable, plus réactivable, ni supprimable une seconde fois
        $this->patchJson("/api/v1/users/{$user->id}", ['status' => 'active'])->assertForbidden();
        $this->deleteJson("/api/v1/users/{$user->id}")->assertForbidden();

        // Hors des onglets habituels, dans « Supprimés » ; hors de la liste des livreurs
        $this->assertNotContains($user->id, collect($this->getJson('/api/v1/users?scope=couriers')->json('data'))->pluck('id'));
        $this->assertNotContains($user->id, collect($this->getJson('/api/v1/users?scope=suspended')->json('data'))->pluck('id'));
        $this->assertContains($user->id, collect($this->getJson('/api/v1/users?scope=archived')->json('data'))->pluck('id'));
        $this->assertSame(1, $this->getJson('/api/v1/users/summary')->json('data.archived'));
        $this->assertNotContains($courier->id, collect($this->getJson('/api/v1/couriers')->json('data'))->pluck('id'));

        // L'ancien numéro est libre
        $this->postJson('/api/v1/users', ['name' => 'Revenu', 'phone' => $phone, 'password' => 'motdepasse', 'role' => 'courier'])->assertCreated();
    }

    public function test_a_team_account_that_created_orders_is_archived(): void
    {
        $agent = $this->userWithRole(Role::Dispatcher);
        $this->createOrder([], $agent);

        $this->deleteJson("/api/v1/users/{$agent->id}")->assertOk()->assertJsonPath('data.mode', 'archive');
        $this->assertSame("Compte supprimé n° {$agent->id}", $agent->fresh()->name);
    }

    public function test_removal_is_refused_while_courses_parcels_or_money_are_pending(): void
    {
        $courier = $this->newCourier();
        $user = $courier->user;
        $order = $this->createOrder();
        $order->forceFill(['status' => OrderStatus::OutForDelivery, 'held_by_courier_id' => $courier->id, 'held_since' => now()])->save();
        OrderAssignment::create(['order_id' => $order->id, 'courier_id' => $courier->id, 'type' => AssignmentType::Delivery,
            'status' => AssignmentStatus::Accepted, 'assigned_at' => now()]);
        CashCollection::create(['company_id' => $this->company->id, 'order_id' => $order->id, 'courier_id' => $courier->id,
            'amount_expected' => 5000, 'amount_collected' => 5000, 'collected_at' => now()]);

        $blockers = $this->getJson("/api/v1/users/{$user->id}/removal")->assertOk()->json('data.blockers');
        $this->assertCount(3, $blockers);
        $this->assertStringContainsString('course(s) en cours', $blockers[0]);
        $this->assertStringContainsString('colis encore en main', $blockers[1]);
        $this->assertStringContainsString('à la caisse', $blockers[2]);

        $this->deleteJson("/api/v1/users/{$user->id}")->assertStatus(422);
        $this->assertSame($user->name, $user->fresh()->name);
        $this->assertNull($user->fresh()->archived_at);
    }

    public function test_only_account_managers_can_remove_and_never_themselves_nor_the_last_admin(): void
    {
        $courier = $this->newCourier();

        Sanctum::actingAs($this->dispatcher);
        $this->getJson("/api/v1/users/{$courier->user_id}/removal")->assertForbidden();
        $this->deleteJson("/api/v1/users/{$courier->user_id}")->assertForbidden();

        Sanctum::actingAs($this->admin);
        $this->getJson("/api/v1/users/{$this->admin->id}/removal")->assertForbidden();
        $this->deleteJson("/api/v1/users/{$this->admin->id}")->assertForbidden();
        $this->assertDatabaseHas('users', ['id' => $this->admin->id]);
        $this->assertSame(1, DB::table('couriers')->where('id', $courier->id)->count());
    }

    public function test_deleting_does_not_touch_an_account_of_another_company(): void
    {
        $other = User::factory()->create();

        $this->deleteJson("/api/v1/users/{$other->id}")->assertForbidden();
        $this->assertDatabaseHas('users', ['id' => $other->id]);
    }
}
