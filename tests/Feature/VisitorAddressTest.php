<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Adresse du visiteur derrière Apache puis Nginx : Nginx la donne dans REMOTE_ADDR et laisse passer X-Forwarded-For, dont le début
 * est écrit par le visiteur lui-même.
 */
class VisitorAddressTest extends TestCase
{
    use RefreshDatabase;

    private const VISITOR = '203.0.113.9';

    protected function setUp(): void
    {
        parent::setUp();
        config(['trustedproxy.proxies' => '*']);
        Route::get('/api/essai-adresse', fn () => [request()->ip(), request()->getHost(), request()->isSecure()]);
    }

    private function visitor(string $address, string $forwarded): static
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $address])->withHeaders([
            'X-Forwarded-For' => $forwarded, 'X-Forwarded-Host' => 'faux.exemple.test', 'X-Forwarded-Proto' => 'https', 'X-Forwarded-Port' => '443',
        ]);
    }

    public function test_the_visitor_cannot_choose_their_address_or_the_host(): void
    {
        $this->visitor(self::VISITOR, '1.2.3.4, '.self::VISITOR)->getJson('/api/essai-adresse')
            ->assertOk()->assertExactJson([self::VISITOR, parse_url(config('app.url'), PHP_URL_HOST), true]);
    }

    public function test_a_false_address_does_not_get_around_the_login_limit(): void
    {
        for ($i = 1; $i <= 5; $i++) {
            $this->visitor(self::VISITOR, "1.2.3.{$i}, ".self::VISITOR)->postJson('/api/v1/auth/login', ['login' => 'essai@exemple.test', 'password' => 'faux'])->assertUnprocessable();
        }
        $this->visitor(self::VISITOR, '1.2.3.6, '.self::VISITOR)->postJson('/api/v1/auth/login', ['login' => 'essai@exemple.test', 'password' => 'faux'])->assertTooManyRequests();
    }

    public function test_behind_cloudflare_the_address_given_by_cloudflare_is_kept(): void
    {
        config(['trustedproxy.proxies' => ['172.64.0.0/13']]);
        $this->visitor('172.64.0.1', '1.2.3.4, '.self::VISITOR.', 172.64.0.1')->getJson('/api/essai-adresse')->assertOk()->assertJsonPath('0', self::VISITOR);
    }
}
