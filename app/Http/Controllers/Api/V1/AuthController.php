<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\V1\LoginRequest;
use App\Http\Resources\V1\UserResource;
use App\Models\User;
use App\Services\Auth\TwoFactor;
use App\Services\Security\SecurityLog;
use App\Support\PhoneNumber;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

class AuthController extends Controller
{
    /** Compte d'un autre espace que la page de connexion utilisée */
    private const WRONG_SPACE = [
        'merchant' => 'Ce compte est un compte client : connectez-vous depuis l\'espace client.',
        'courier' => 'Ce compte est un compte livreur : connectez-vous depuis l\'espace livreur.',
        'mechanic' => 'Ce compte est un compte mécanicien : connectez-vous depuis l\'espace mécanicien.',
        'staff' => 'Ce compte est un compte de l\'équipe : connectez-vous depuis l\'espace équipe.',
    ];

    public function login(LoginRequest $request): JsonResponse
    {
        $login = trim($request->string('login'));

        // Plateforme : seulement les comptes de l'entreprise de l'adresse. Un même numéro peut
        // avoir un compte dans plusieurs entreprises : on garde celui dont le mot de passe correspond.
        $matches = (str_contains($login, '@')
            ? User::query()->where('email', mb_strtolower($login))
            : User::query()->where('phone', PhoneNumber::normalize($login)))
            ->with('company')
            ->get();
        // Même temps de réponse qu'un numéro soit ou non inscrit (pas de devinette des comptes par le délai)
        if ($matches->isEmpty()) {
            Hash::check($request->string('password'), self::dummyHash());
        }
        $matches = $matches->filter(fn (User $u) => Hash::check($request->string('password'), $u->password));

        // Chaque page de connexion n'ouvre que les comptes de son espace (client, livreur, équipe)
        $space = $request->input('space');
        if ($space !== null && $matches->isNotEmpty()) {
            $here = $matches->filter(fn (User $u) => $u->space() === $space);
            if ($here->isEmpty()) {
                $other = $matches->first()->space();

                return response()->json([
                    'message' => self::WRONG_SPACE[$other],
                    'space' => $other,
                ], 422);
            }
            $matches = $here;
        }

        if ($matches->count() > 1) {
            throw ValidationException::withMessages([
                'login' => 'Ce numéro a un compte dans plusieurs entreprises : connectez-vous depuis l\'adresse de votre entreprise.',
            ]);
        }

        // Rechargé seul : ses relations (permissions, entreprise) se chargent normalement
        $user = $matches->first()?->fresh();
        if (! $user) {
            throw ValidationException::withMessages([
                'login' => 'Identifiant ou mot de passe incorrect.',
            ]);
        }

        if (! $user->isActive()) {
            return response()->json(['message' => 'Compte suspendu. Contactez votre administrateur.'], 403);
        }

        return response()->json(self::open($user, $request->input('device_name') ?: 'api'));
    }

    /**
     * Après le mot de passe (ou un lien, ou un nouveau mot de passe) : session ouverte, ou, si la double
     * authentification est activée, un défi de 5 minutes à compléter par le code (auth/two-factor/verify).
     *
     * @return array<string, mixed>
     */
    public static function open(User $user, string $device = 'api'): array
    {
        if ($user->hasTwoFactor()) {
            return [
                'two_factor' => true,
                'challenge' => app(TwoFactor::class)->challenge($user, $device),
                'expires_in' => TwoFactor::CHALLENGE_MINUTES * 60,
            ];
        }

        return self::session($user, $device);
    }

    /**
     * Ouvre une session (jeton d'accès) : connexion, fin d'inscription, nouveau mot de passe.
     *
     * @return array<string, mixed>
     */
    public static function session(User $user, string $device = 'api'): array
    {
        $user->forceFill(['last_login_at' => now()])->save();
        app(SecurityLog::class)->login($user);

        // La réponse décrit l'espace de ce compte (droits, état de l'abonnement) : il est
        // l'utilisateur de la requête dès maintenant
        request()->setUserResolver(fn () => $user);

        // Équipe de l'entreprise (caisse, dispatch, administrateurs) : 7 jours ; livreurs, mécaniciens et clients : la durée par
        // défaut (30 jours)
        $expires = match (true) {
            $user->merchant_id === null && ! $user->isCourier() && ! $user->isMechanic() => now()->addDays(7),
            default => null,
        };

        return [
            'token' => $user->createToken($device, ['*'], $expires)->plainTextToken,
            'token_type' => 'Bearer',
            'user' => UserResource::make($user->load(['company', 'merchant', 'courier', 'mechanic']))->withPermissions(),
        ];
    }

    public function me(Request $request): UserResource
    {
        return UserResource::make($request->user()->load(['company', 'merchant', 'courier', 'mechanic']))->withPermissions();
    }

    public function logout(Request $request): JsonResponse
    {
        $token = $request->user()->currentAccessToken();

        // Ne révoque que l'appareil courant
        if ($token instanceof PersonalAccessToken) {
            $token->delete();
        }

        return response()->json(['message' => 'Déconnecté.']);
    }

    private static function dummyHash(): string
    {
        static $hash = null;

        return $hash ??= Hash::make('compte-inexistant');
    }
}
