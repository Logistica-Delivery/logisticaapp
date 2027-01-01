<?php

namespace Tests\Feature;

use App\Http\Middleware\PreprodGate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsDeliveryWorld;
use Tests\TestCase;

/**
 * Préproduction (preprod.jibiat.com) : fermée au public par un code d'accès, jamais indexée.
 */
class PreprodGateTest extends TestCase
{
    use BuildsDeliveryWorld, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildWorld();
        // Pages de l'application rendues sans l'interface compilée (absente en intégration continue)
        $this->withoutVite();
        config(['platform.preprod_access_code' => 'mangue-2026']);
    }

    public function test_every_page_asks_for_the_access_code(): void
    {
        $this->get('/')->assertUnauthorized()->assertSee('name="code"', false)
            ->assertHeader('Cache-Control')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        // Seulement la case du code : ni nom d'application, ni mention de la préproduction
        $this->get('/admin')->assertUnauthorized()->assertSee('name="code"', false)
            ->assertDontSee('Jibiat')->assertDontSee('Préproduction')->assertDontSee('<h1', false);
        $this->getJson('/api/v1/auth/me')->assertForbidden()
            ->assertJson(['message' => 'Code d\'accès requis.']);
    }

    public function test_the_right_code_opens_the_site_for_thirty_days(): void
    {
        $this->post('/'.PreprodGate::PATH, ['code' => 'faux', 'retour' => '/admin'])
            ->assertForbidden()->assertSee('Code incorrect.');

        $response = $this->post('/'.PreprodGate::PATH, ['code' => 'mangue-2026', 'retour' => '/admin'])
            ->assertRedirect('/admin');
        $cookie = $response->getCookie(PreprodGate::COOKIE, false);
        $this->assertNull($cookie->getDomain());
        $this->assertTrue($cookie->getExpiresTime() > now()->addDays(29)->getTimestamp());

        $this->withUnencryptedCookie(PreprodGate::COOKIE, $cookie->getValue())->get('/admin')->assertOk();
        $this->withUnencryptedCookie(PreprodGate::COOKIE, $cookie->getValue())->get('/')->assertOk();
        $this->withUnencryptedCookie(PreprodGate::COOKIE, 'invente')->get('/')->assertUnauthorized();
    }

    public function test_the_preprod_android_app_sends_the_code_in_a_header(): void
    {
        // Application Android (origine https://localhost) : pas de cookie, le code dans l'en-tête
        $this->getJson('/api/v1/branding', [PreprodGate::HEADER => 'mangue-2026', 'Origin' => 'https://localhost'])
            ->assertOk()->assertHeader('Access-Control-Allow-Origin', 'https://localhost');
        $this->getJson('/api/v1/branding', [PreprodGate::HEADER => 'faux'])
            ->assertForbidden()->assertJson(['message' => 'Code d\'accès incorrect.']);

        // Vérification préalable du navigateur (sans le code) : acceptée, sans données
        $this->call('OPTIONS', '/api/v1/auth/me', [], [], [], [
            'HTTP_ORIGIN' => 'https://localhost',
            'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'GET',
            'HTTP_ACCESS_CONTROL_REQUEST_HEADERS' => 'authorization,x-preprod-access',
        ])->assertNoContent()->assertHeader('Access-Control-Allow-Origin', 'https://localhost');
        // Un OPTIONS ordinaire reste derrière le code
        $this->call('OPTIONS', '/api/v1/auth/me', [], [], [], ['HTTP_ACCEPT' => 'application/json'])->assertForbidden();
    }

    public function test_wrong_header_codes_are_limited(): void
    {
        foreach (range(1, 10) as $i) {
            $this->getJson('/api/v1/branding', [PreprodGate::HEADER => "faux-$i"])->assertForbidden();
        }
        $this->getJson('/api/v1/branding', [PreprodGate::HEADER => 'mangue-2026'])->assertStatus(429);
    }

    public function test_a_link_from_logistica_direction_opens_the_site_once(): void
    {
        config(['app.url' => 'https://preprod.test', 'platform.preprod_link_secret' => 'secret-partage']);
        // Même signature que App\Services\PreprodLinks de Logistica Direction
        $link = function (string $id, string $host = 'preprod.test', string $secret = 'secret-partage', int $seconds = 60): string {
            $expires = now()->timestamp + $seconds;

            return '/'.PreprodGate::PATH.'?'.http_build_query(['expire' => $expires, 'id' => $id, 'signature' => hash_hmac('sha256', "{$host}|{$expires}|{$id}", $secret)]);
        };

        foreach ([$link('a', host: 'direction-preprod.test'), $link('a', secret: 'autre'), $link('a', seconds: -1), '/'.PreprodGate::PATH.'?signature[]=x'] as $refused) {
            $this->get($refused)->assertForbidden()->assertCookieMissing(PreprodGate::COOKIE);
        }
        $good = $link('a');
        $cookie = $this->get($good)->assertRedirect('/')->getCookie(PreprodGate::COOKIE, false);
        $this->get($good)->assertForbidden()->assertSee('déjà servi');

        // Les 30 jours repartent à chaque page
        $this->travel(20)->days();
        $renewed = $this->withUnencryptedCookie(PreprodGate::COOKIE, $cookie->getValue())->get('/admin')->assertOk()->getCookie(PreprodGate::COOKIE, false);
        $this->assertSame(now()->addDays(30)->timestamp, $renewed->getExpiresTime());
    }

    public function test_links_are_refused_without_a_secret(): void
    {
        config(['app.url' => 'https://preprod.test', 'platform.preprod_link_secret' => '']);
        $expires = now()->timestamp + 60;
        $signature = hash_hmac('sha256', "preprod.test|{$expires}|a", '');
        $this->get('/'.PreprodGate::PATH."?expire={$expires}&id=a&signature={$signature}")->assertForbidden();
    }

    public function test_the_return_address_stays_on_the_site(): void
    {
        $this->post('/'.PreprodGate::PATH, ['code' => 'mangue-2026', 'retour' => '//pirate.example/x'])->assertRedirect('/');
    }

    public function test_webhooks_and_health_check_stay_open(): void
    {
        $this->get('/up')->assertOk();
        // Webhook Meta : atteint (refusé faute de signature valide), pas la page du code
        $this->postJson('/api/webhooks/whatsapp', [])->assertDontSee('Saisissez le code', false);
    }

    public function test_apps_stay_installable_behind_the_code(): void
    {
        // Le navigateur télécharge le manifeste sans cookie : il doit le recevoir pour proposer l'installation
        $this->get('/manifest/livreur.webmanifest')
            ->assertOk()->assertHeader('Content-Type', 'application/manifest+json');
        // Les pages restent protégées
        $this->get('/livreur')->assertStatus(401);
    }

    public function test_preproduction_is_never_indexed(): void
    {
        config(['platform.preprod_access_code' => '', 'platform.indexable' => false]);

        $this->get('/robots.txt')->assertOk()->assertSee('Disallow: /', false);
        $this->get('/admin')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    }

    public function test_production_is_open_and_indexed(): void
    {
        config(['platform.indexable' => true]);
        $this->app->detectEnvironment(fn () => 'production');

        // Le code est ignoré en production
        $this->get('/admin')->assertOk()->assertHeaderMissing('X-Robots-Tag');
        $robots = $this->get('/robots.txt')->assertOk()->getContent();
        $this->assertSame("User-agent: *\nDisallow:\n", $robots);
    }
}
