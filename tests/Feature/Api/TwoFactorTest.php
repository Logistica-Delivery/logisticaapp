<?php

namespace Tests\Feature\Api;

use App\Enums\Role;
use App\Http\Controllers\Api\V1\AuthController;
use App\Models\User;
use App\Models\UserAccountEvent;
use App\Support\Totp;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Double authentification de l'équipe : activation, code à la connexion, codes de secours,
 * obligation pour les administrateurs, la caisse et les factures, réinitialisation.
 */
class TwoFactorTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    protected function setUp(): void
    {
        parent::setUp();
        config(['auth.two_factor.enforce' => true]);
    }

    private function staff(Role $role = Role::Admin, array $attributes = []): User
    {
        static $n = 10;
        $n++;

        return User::factory()->withRole($role)->create(['phone' => '07010203'.$n, 'email' => "staff{$n}@example.ci", ...$attributes]);
    }

    /** Active la double authentification comme le ferait la personne ; rend le secret et les codes de secours */
    private function enable(User $user): array
    {
        Sanctum::actingAs($user);
        $secret = str_replace(' ', '', $this->postJson('/api/v1/auth/two-factor/setup', ['password' => 'password'])->assertOk()->json('data.secret'));
        $codes = $this->postJson('/api/v1/auth/two-factor/confirm', ['code' => Totp::code($secret, Totp::currentStep())])
            ->assertOk()->json('data.recovery_codes');
        $this->app['auth']->forgetGuards();

        return [$secret, $codes];
    }

    public function test_totp_matches_the_rfc_6238_reference(): void
    {
        $secret = Totp::base32Encode('12345678901234567890');

        // RFC 6238, annexe B (SHA-1) : 94287082 à t = 59 s, 07081804 à t = 1111111109 s (6 derniers chiffres)
        $this->assertSame('287082', Totp::code($secret, Totp::currentStep(59)));
        $this->assertSame('081804', Totp::code($secret, Totp::currentStep(1111111109)));
        $this->assertSame('12345678901234567890', Totp::base32Decode($secret));
    }

    public function test_a_code_is_accepted_once_and_within_one_step(): void
    {
        $secret = Totp::secret();
        $now = 1_800_000_000;
        $step = Totp::currentStep($now);

        $this->assertSame($step - 1, Totp::verify($secret, Totp::code($secret, $step - 1), null, $now));
        $this->assertNull(Totp::verify($secret, Totp::code($secret, $step - 2), null, $now));
        $this->assertNull(Totp::verify($secret, Totp::code($secret, $step), $step, $now), 'un code déjà utilisé est refusé');
        $this->assertNull(Totp::verify($secret, 'abcdef', null, $now));
    }

    public function test_enabling_then_logging_in_asks_for_the_code(): void
    {
        $admin = $this->staff();
        [$secret] = $this->enable($admin);

        $this->assertTrue($admin->fresh()->hasTwoFactor());
        $this->assertDatabaseHas('user_account_events', ['user_id' => $admin->id, 'action' => UserAccountEvent::TWO_FACTOR_ENABLED]);
        // Le secret est chiffré dans la base
        $this->assertStringNotContainsString($secret, (string) DB::table('users')->where('id', $admin->id)->value('two_factor_secret'));

        $login = $this->postJson('/api/v1/auth/login', ['login' => $admin->email, 'password' => 'password'])
            ->assertOk()
            ->assertJsonPath('two_factor', true)
            ->assertJsonMissingPath('token');

        $this->postJson('/api/v1/auth/two-factor/verify', ['challenge' => $login->json('challenge'), 'code' => '000000'])
            ->assertUnprocessable();

        // Le code déjà utilisé à l'activation ne sert pas une seconde fois : on prend le suivant
        $code = Totp::code($secret, Totp::currentStep() + 1);
        $this->postJson('/api/v1/auth/two-factor/verify', ['challenge' => $login->json('challenge'), 'code' => $code])
            ->assertOk()
            ->assertJsonStructure(['token', 'user' => ['id', 'two_factor_enabled']])
            ->assertJsonPath('user.two_factor_enabled', true);

        // Défi à usage unique
        $this->postJson('/api/v1/auth/two-factor/verify', ['challenge' => $login->json('challenge'), 'code' => $code])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'La vérification a expiré. Reconnectez-vous.');
    }

    public function test_five_wrong_codes_end_the_challenge(): void
    {
        $admin = $this->staff();
        [$secret] = $this->enable($admin);
        $challenge = $this->postJson('/api/v1/auth/login', ['login' => $admin->email, 'password' => 'password'])->json('challenge');

        foreach (range(1, 4) as $i) {
            $this->postJson('/api/v1/auth/two-factor/verify', ['challenge' => $challenge, 'code' => '000000'])->assertUnprocessable();
        }
        $this->postJson('/api/v1/auth/two-factor/verify', ['challenge' => $challenge, 'code' => '000000'])
            ->assertJsonPath('message', 'Trop de codes incorrects. Reconnectez-vous avec votre mot de passe.');
        $this->postJson('/api/v1/auth/two-factor/verify', ['challenge' => $challenge, 'code' => Totp::code($secret, Totp::currentStep() + 1)])
            ->assertUnprocessable();
    }

    public function test_a_recovery_code_works_once(): void
    {
        $admin = $this->staff();
        [, $codes] = $this->enable($admin);
        $this->assertCount(10, $codes);

        $challenge = fn () => $this->postJson('/api/v1/auth/login', ['login' => $admin->email, 'password' => 'password'])->json('challenge');

        $this->postJson('/api/v1/auth/two-factor/verify', ['challenge' => $challenge(), 'code' => strtoupper($codes[0])])->assertOk();
        $this->postJson('/api/v1/auth/two-factor/verify', ['challenge' => $challenge(), 'code' => $codes[0]])->assertUnprocessable();
        $this->assertSame(9, count($admin->fresh()->two_factor_recovery_codes));
        $this->assertDatabaseHas('user_account_events', ['user_id' => $admin->id, 'action' => UserAccountEvent::TWO_FACTOR_RECOVERY_USED]);
    }

    public function test_required_accounts_are_blocked_until_enabled(): void
    {
        $cashier = $this->staff(Role::Cashier);
        $dispatcher = $this->staff(Role::Dispatcher);
        $this->assertTrue($cashier->requiresTwoFactor());
        $this->assertTrue($this->staff()->requiresTwoFactor());
        $this->assertFalse($dispatcher->requiresTwoFactor());

        Sanctum::actingAs($cashier);
        $this->getJson('/api/v1/users')->assertForbidden()->assertJsonPath('code', 'two_factor_setup_required');
        $this->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('data.two_factor_required', true);
        $this->getJson('/api/v1/auth/two-factor')->assertOk()->assertJsonPath('data.required', true);

        // Le dispatcher n'est pas concerné
        Sanctum::actingAs($dispatcher);
        $this->getJson('/api/v1/orders')->assertOk();
    }

    public function test_the_obligation_can_be_suspended(): void
    {
        config(['auth.two_factor.enforce' => false]);
        $admin = $this->staff();

        $this->assertFalse($admin->requiresTwoFactor());
        Sanctum::actingAs($admin);
        $this->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('data.two_factor_required', false);
        $this->getJson('/api/v1/users')->assertOk();
    }

    public function test_a_required_account_cannot_disable_it(): void
    {
        $admin = $this->staff();
        [$secret] = $this->enable($admin);

        Sanctum::actingAs($admin->fresh());
        $this->deleteJson('/api/v1/auth/two-factor', ['code' => Totp::code($secret, Totp::currentStep() + 1)])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'La double authentification est obligatoire pour votre rôle.');
    }

    public function test_an_optional_account_can_disable_it_with_a_code(): void
    {
        $dispatcher = $this->staff(Role::Dispatcher);
        [$secret] = $this->enable($dispatcher);

        Sanctum::actingAs($dispatcher->fresh());
        $this->deleteJson('/api/v1/auth/two-factor', ['code' => '123456'])->assertUnprocessable();
        $this->deleteJson('/api/v1/auth/two-factor', ['code' => Totp::code($secret, Totp::currentStep() + 1)])->assertOk();
        $this->assertFalse($dispatcher->fresh()->hasTwoFactor());
    }

    public function test_setup_asks_for_the_password_and_is_reserved_to_the_team(): void
    {
        Sanctum::actingAs($this->staff());
        $this->postJson('/api/v1/auth/two-factor/setup', ['password' => 'mauvais'])->assertUnprocessable();

        Sanctum::actingAs(User::factory()->withRole(Role::Courier)->create());
        $this->postJson('/api/v1/auth/two-factor/setup', ['password' => 'password'])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'La double authentification est réservée aux comptes de l\'équipe.');
    }

    public function test_another_admin_resets_it_and_closes_the_sessions(): void
    {
        $admin = $this->staff();
        $other = $this->staff(Role::Admin, ['company_id' => $admin->company_id]);
        $dispatcher = $this->staff(Role::Dispatcher, ['company_id' => $admin->company_id]);
        $this->enable($admin);
        $this->enable($other);
        $other->fresh()->createToken('web');

        // Un compte qui n'est pas administrateur ne réinitialise pas
        Sanctum::actingAs($dispatcher);
        $this->postJson("/api/v1/users/{$other->id}/two-factor/reset")->assertForbidden();

        Sanctum::actingAs($admin->fresh());
        $this->postJson("/api/v1/users/{$admin->id}/two-factor/reset")->assertUnprocessable();
        $this->postJson("/api/v1/users/{$other->id}/two-factor/reset")->assertOk();

        $other->refresh();
        $this->assertFalse($other->hasTwoFactor());
        $this->assertSame(0, $other->tokens()->count());
        $this->assertDatabaseHas('user_account_events', ['user_id' => $other->id, 'actor_id' => $admin->id, 'action' => UserAccountEvent::TWO_FACTOR_RESET]);
    }

    public function test_password_reset_and_invitation_do_not_skip_the_code(): void
    {
        $admin = $this->staff();
        $this->enable($admin);

        // Même passage que la connexion : la session ne s'ouvre qu'avec le code
        $open = AuthController::open($admin->fresh(), 'nouveau-mot-de-passe');
        $this->assertTrue($open['two_factor']);
        $this->assertArrayNotHasKey('token', $open);
    }

    public function test_server_command_resets_it(): void
    {
        $admin = $this->staff();
        $this->enable($admin);

        $this->artisan('user:two-factor-reset', ['login' => $admin->email])
            ->expectsConfirmation("Réinitialiser la double authentification de {$admin->name} ?", 'yes')
            ->assertSuccessful();

        $this->assertFalse($admin->fresh()->hasTwoFactor());
        Cache::flush();
    }
}
