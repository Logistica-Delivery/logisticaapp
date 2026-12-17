<?php

namespace Tests\Feature\Api;

use App\Enums\Activity;
use App\Models\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsDeliveryWorld;
use Tests\TestCase;

/**
 * Numéros de course : une lettre par activité, un compteur sur 6 chiffres (E-000427),
 * et un lien de suivi public que le numéro seul n'ouvre pas.
 */
class OrderNumberTest extends TestCase
{
    use BuildsDeliveryWorld, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildWorld();
    }

    public function test_numbers_follow_each_other(): void
    {
        $first = $this->createOrder();
        $second = $this->createOrder();

        $this->assertSame('E-000001', $first->tracking_code);
        $this->assertSame('E-000002', $second->tracking_code);
        // La clé du lien est aléatoire, sans rapport avec le numéro
        $this->assertMatchesRegularExpression('/^[2-9A-Z]{12}$/', $first->tracking_token);
        $this->assertNotSame($first->tracking_token, $second->tracking_token);
        $this->assertSame('/suivi/'.$first->tracking_token, $first->trackingPath());
    }

    public function test_each_activity_has_its_letter_and_its_own_counter(): void
    {
        $this->assertSame('E-000001', Order::nextNumber(Activity::Ecommerce));
        $this->assertSame('D-000001', Order::nextNumber(Activity::Distribution));
        $this->assertSame('M-000001', Order::nextNumber('mad'));
        $this->assertSame('D-000002', Order::nextNumber(Activity::Distribution));
        // Course sans activité : comptée en e-commerce
        $this->assertSame('E-000002', Order::nextNumber(null));
    }

    public function test_length_stays_the_same_up_to_a_million(): void
    {
        DB::table('order_number_counters')->insert(['activity' => 'ecommerce', 'last_number' => 999998]);

        $this->assertSame('E-999999', Order::nextNumber(Activity::Ecommerce));
        $this->assertSame('E-1000000', Order::nextNumber(Activity::Ecommerce));
    }

    public function test_the_number_alone_does_not_open_public_tracking(): void
    {
        $order = $this->createOrder(['recipient_phone' => '0707070712', 'recipient_phone2' => '0505059988']);
        $url = '/api/v1/tracking/'.$order->tracking_code;

        // Le lien reçu ouvre la page sans rien demander
        $this->getJson('/api/v1/tracking/'.$order->tracking_token)->assertOk()
            ->assertJsonPath('data.tracking_code', $order->tracking_code)
            ->assertJsonPath('data.tracking_key', $order->tracking_token);

        // Le numéro seul : il faut les 4 derniers chiffres du téléphone du destinataire
        $this->getJson($url)->assertUnprocessable()->assertJsonValidationErrors('phone');
        $this->getJson($url.'?phone=0000')->assertUnprocessable()->assertJsonValidationErrors('phone');
        $this->getJson($url.'?phone=0712')->assertOk()->assertJsonPath('data.tracking_key', $order->tracking_token);
        // Le second téléphone convient aussi
        $this->getJson(strtolower($url).'?phone=9988')->assertOk();

        // Numéro jamais attribué : même réponse qu'avec de mauvais chiffres
        $this->getJson('/api/v1/tracking/E-000999?phone=0712')->assertUnprocessable()->assertJsonValidationErrors('phone');

        // Position et note : par la clé du lien seulement
        $this->postJson($url.'/location', ['lat' => 5.3, 'lng' => -4])->assertNotFound();
        $this->postJson($url.'/rating', ['stars' => 5, 'delivery_code' => $order->delivery_code])->assertNotFound();
    }

    public function test_wrong_digits_are_limited_per_number(): void
    {
        $order = $this->createOrder(['recipient_phone' => '0707070712']);
        $url = '/api/v1/tracking/'.$order->tracking_code;

        foreach (range(1, 5) as $i) {
            $this->getJson($url.'?phone=000'.$i)->assertUnprocessable();
        }

        // Cinq essais ratés : même les bons chiffres attendent
        $this->getJson($url.'?phone=0712')->assertUnprocessable()
            ->assertJsonPath('errors.phone.0', 'Trop d\'essais pour ce numéro. Réessayez dans une heure, ou ouvrez le lien reçu par message.');
        // Le lien, lui, marche toujours
        $this->getJson('/api/v1/tracking/'.$order->tracking_token)->assertOk();
    }

    public function test_old_codes_keep_working(): void
    {
        $order = $this->createOrder();
        // Course d'avant les numéros simples : code aléatoire, pas de clé
        $order->forceFill(['tracking_code' => 'LV-7K2M-9PQX', 'tracking_token' => null])->save();

        $this->assertSame('/suivi/LV-7K2M-9PQX', $order->trackingPath());
        $this->getJson('/api/v1/tracking/lv-7k2m-9pqx')->assertOk()->assertJsonPath('data.tracking_key', 'LV-7K2M-9PQX');
        $this->postJson('/api/v1/tracking/LV-7K2M-9PQX/location', ['lat' => 95, 'lng' => -4])->assertUnprocessable();
    }
}
