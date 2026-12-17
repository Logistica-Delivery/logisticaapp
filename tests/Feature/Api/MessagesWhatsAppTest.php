<?php

namespace Tests\Feature\Api;

use App\Enums\MessageChannel;
use App\Enums\MessageStatus;
use App\Enums\WhatsAppTemplate;
use App\Models\OutboundMessage;
use App\Models\WhatsAppAccount;
use App\Models\WhatsAppQrSession;
use App\Notifications\AlertWhatsAppDisconnected;
use App\Services\Messaging\MessagesWhatsApp;
use App\Services\Messaging\Messenger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsDeliveryWorld;
use Tests\TestCase;

/**
 * Messages ordinaires par QR code : numéro relié par QR code (conteneur « whatsapp-qr-messages ») qui
 * envoie les messages automatiques tant que la connexion officielle n'est pas branchée.
 */
class MessagesWhatsAppTest extends TestCase
{
    use BuildsDeliveryWorld, RefreshDatabase;

    private const BASE = 'http://whatsapp-qr-messages:3000';

    private const ALERTS = 'http://whatsapp-qr:3000';

    private string $status = 'STOPPED';

    private int $sent = 0;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'messaging.qr.url' => self::ALERTS,
            'messaging.qr.api_key' => 'cle-secrete',
            'messaging.qr_messages.url' => self::BASE,
            'messaging.qr_messages.api_key' => 'cle-secrete',
            'messaging.whatsapp.driver' => 'auto',
            'messaging.sms.driver' => 'log',
        ]);
        $this->buildWorld();
        $this->fakeWaha();
    }

    /** Conteneur des messages dans l'état $status ; Meta répond aussi (connexion officielle) */
    private function fakeWaha(): void
    {
        Http::fake(function (HttpRequest $r) {
            if (str_contains($r->url(), 'graph.facebook.com')) {
                return Http::response(['messages' => [['id' => 'wamid.REAL']]]);
            }
            if (! str_starts_with($r->url(), self::BASE)) {
                return Http::response(null, 404);
            }
            $path = substr($r->url(), strlen(self::BASE));

            return match (true) {
                $path === '/api/sessions/default' && $r->method() === 'DELETE' => Http::response(null, 204),
                $path === '/api/sessions/default' => Http::response(['name' => 'default', 'status' => $this->status,
                    'me' => $this->status === 'WORKING' ? ['id' => '2250700000009@c.us', 'pushName' => 'Logistica Messages'] : null]),
                $path === '/api/sessions/default/start' => Http::response(['name' => 'default', 'status' => 'STARTING']),
                $path === '/api/default/auth/qr' => Http::response(['mimetype' => 'image/png', 'data' => 'UVJDT0RF']),
                $path === '/api/sendText' => Http::response(['id' => 'true_'.$r['chatId'].'_'.(++$this->sent)], 201),
                default => Http::response(null, 404),
            };
        });
    }

    private function linked(): WhatsAppQrSession
    {
        $this->status = 'WORKING';

        return WhatsAppQrSession::create([
            'company_id' => $this->company->id, 'line' => WhatsAppQrSession::MESSAGES, 'status' => 'connected',
            'phone' => '+2250700000009', 'connected_at' => now()->subDay(),
        ]);
    }

    private function sendAutomatic(string $to = '0700000002'): OutboundMessage
    {
        return app(Messenger::class)->whatsapp($this->company->id, $to, 'recipient', WhatsAppTemplate::OutForDelivery, ['Awa', 'DEMO-1', 'Boutique'])->fresh();
    }

    private function sentToWaha(): int
    {
        return Http::recorded(fn (HttpRequest $r) => $r->url() === self::BASE.'/api/sendText')->count();
    }

    public function test_admin_links_a_separate_number_for_ordinary_messages(): void
    {
        Sanctum::actingAs($this->admin);

        $this->getJson('/api/v1/qr-whatsapp')
            ->assertOk()->assertJsonPath('data.available', true)->assertJsonPath('data.status', 'disconnected');

        $this->status = 'SCAN_QR_CODE';
        $this->postJson('/api/v1/qr-whatsapp/connect')
            ->assertOk()->assertJsonPath('data.status', 'scanning')->assertJsonPath('data.qr', 'UVJDT0RF');
        Http::assertSent(fn (HttpRequest $r) => $r->url() === self::BASE.'/api/sessions/default/start');

        $this->status = 'WORKING';
        $this->getJson('/api/v1/qr-whatsapp')
            ->assertJsonPath('data.status', 'connected')->assertJsonPath('data.phone', '+2250700000009')
            ->assertJsonPath('data.in_use', true);
        $this->getJson('/api/v1/whatsapp/settings')->assertJsonPath('data.mode', 'qr');

        // Le numéro des alertes reste à part : aucun appel à son conteneur, pas de session reliée
        Http::assertNotSent(fn (HttpRequest $r) => str_starts_with($r->url(), self::ALERTS));
        $this->assertFalse(WhatsAppQrSession::forCompanyId($this->company->id)->exists);

        // Essai au numéro de l'administrateur, par le conteneur des messages
        $this->postJson('/api/v1/qr-whatsapp/test')->assertOk();
        $test = OutboundMessage::query()->where('via', MessagesWhatsApp::VIA)->sole();
        $this->assertSame(MessageStatus::Sent, $test->status);
        $this->assertStringStartsWith('qr-', $test->provider_message_id);

        $this->status = 'STOPPED';
        $this->deleteJson('/api/v1/qr-whatsapp')->assertOk()->assertJsonPath('data.status', 'disconnected');
        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'DELETE' && $r->url() === self::BASE.'/api/sessions/default');
    }

    public function test_reserved_to_whatsapp_managers(): void
    {
        Sanctum::actingAs($this->dispatcher);
        $this->getJson('/api/v1/qr-whatsapp')->assertForbidden();
        Sanctum::actingAs($this->merchantUser);
        $this->postJson('/api/v1/qr-whatsapp/connect')->assertForbidden();
    }

    public function test_automatic_messages_go_through_the_qr_number_until_the_official_connection_is_live(): void
    {
        // Pas relié : simulation, rien ne part
        $simulated = $this->sendAutomatic();
        $this->assertNull($simulated->via);
        $this->assertSame(0, $this->sentToWaha());

        // Relié : texte du modèle envoyé par le numéro relié par QR code
        $this->linked();
        $message = $this->sendAutomatic();
        $this->assertSame(MessagesWhatsApp::VIA, $message->via);
        $this->assertSame(MessageStatus::Sent, $message->status);
        Http::assertSent(fn (HttpRequest $r) => $r->url() === self::BASE.'/api/sendText'
            && $r['chatId'] === '2250700000002@c.us' && $r['text'] === $message->body && str_contains($r['text'], 'DEMO-1'));

        // Connexion officielle branchée : elle reprend la main
        WhatsAppAccount::create([
            'company_id' => $this->company->id, 'owner_type' => 'company',
            'phone_number_id' => '1234', 'waba_id' => '987', 'access_token' => 'tok', 'status' => 'connected',
        ]);
        $official = $this->sendAutomatic();
        $this->assertNull($official->via);
        $this->assertSame('wamid.REAL', $official->provider_message_id);
        $this->assertSame(1, $this->sentToWaha());
    }

    public function test_hourly_cap_hands_over_to_the_sms_fallback(): void
    {
        $this->company->update(['sms_fallback' => true]);
        $this->linked();
        config(['messaging.qr_messages.max_per_hour' => 1]);

        $first = $this->sendAutomatic('0700000002');
        $second = $this->sendAutomatic('0700000003');

        $this->assertSame(MessageStatus::Sent, $first->status);
        $this->assertSame(MessageStatus::Failed, $second->status);
        $this->assertStringContainsString('Plafond horaire', $second->error);
        $this->assertSame(1, $this->sentToWaha());
        $sms = OutboundMessage::query()->where('channel', MessageChannel::Sms)->sole();
        $this->assertSame($second->id, $sms->fallback_for_id);
    }

    public function test_forced_simulation_keeps_automatic_messages_simulated(): void
    {
        config(['messaging.whatsapp.driver' => 'log']);
        $this->linked();

        $message = $this->sendAutomatic();

        $this->assertNull($message->via);
        $this->assertSame(0, $this->sentToWaha());
        $this->assertFalse(app(MessagesWhatsApp::class)->inUse($this->company->id));

        // L'essai demandé par l'administrateur part pour de vrai
        $test = app(MessagesWhatsApp::class)->test($this->company->id, $this->admin->phone)->fresh();
        $this->assertStringStartsWith('qr-', $test->provider_message_id);
        $this->assertSame(1, $this->sentToWaha());
    }

    public function test_admins_are_warned_when_the_messages_number_stays_disconnected(): void
    {
        Notification::fake();
        $this->linked();
        $this->status = 'FAILED';

        $this->artisan('whatsapp-qr:watch')->assertSuccessful();
        $this->travel(11)->minutes();
        $this->artisan('whatsapp-qr:watch');

        Notification::assertSentTo($this->admin, AlertWhatsAppDisconnected::class,
            fn (AlertWhatsAppDisconnected $n) => $n->toArray($this->admin)['title'] === 'WhatsApp par QR code déconnecté');
    }
}
