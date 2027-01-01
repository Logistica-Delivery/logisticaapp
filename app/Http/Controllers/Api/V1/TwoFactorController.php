<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\Role;
use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Auth\TwoFactor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;

/**
 * Double authentification : code demandé à la connexion, activation dans Mon compte,
 * réinitialisation par un administrateur (téléphone perdu).
 */
class TwoFactorController extends Controller
{
    public function __construct(private readonly TwoFactor $twoFactor) {}

    /** Connexion, deuxième étape : le code de l'application ou un code de secours */
    public function verify(Request $request): JsonResponse
    {
        $data = $request->validate([
            'challenge' => ['required', 'string', 'max:100'],
            'code' => ['required', 'string', 'max:20'],
        ], [], ['code' => 'code']);

        [$user, $device] = $this->twoFactor->answer($data['challenge'], $data['code']);

        return response()->json(AuthController::session($user, $device));
    }

    /** État pour la page Mon compte */
    public function show(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json(['data' => [
            'available' => $user->isStaff(),
            'enabled' => $user->hasTwoFactor(),
            'required' => $user->requiresTwoFactor(),
            'confirmed_at' => $user->two_factor_confirmed_at,
            'recovery_codes_left' => $this->twoFactor->recoveryCodesLeft($user),
        ]]);
    }

    /** Activation, étape 1 : secret et QR code (mot de passe redemandé si le compte en a un) */
    public function setup(Request $request): JsonResponse
    {
        $user = $request->user();
        $data = $request->validate(['password' => [$user->password !== null ? 'required' : 'nullable', 'string']], [], ['password' => 'mot de passe']);
        if ($user->password !== null && ! Hash::check($data['password'], $user->password)) {
            throw new BusinessRuleException('Mot de passe incorrect.', 'password');
        }

        return response()->json(['data' => $this->twoFactor->start($user)]);
    }

    /** Activation, étape 2 : premier code juste ; codes de secours montrés une seule fois */
    public function confirm(Request $request): JsonResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:20']]);

        return response()->json(['data' => ['recovery_codes' => $this->twoFactor->confirm($request->user(), $data['code'])]]);
    }

    public function recoveryCodes(Request $request): JsonResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:20']]);

        return response()->json(['data' => ['recovery_codes' => $this->twoFactor->regenerateRecoveryCodes($request->user(), $data['code'])]]);
    }

    public function destroy(Request $request): JsonResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:20']]);
        $this->twoFactor->disable($request->user(), $data['code']);

        return response()->json(['data' => ['enabled' => false]]);
    }

    /** Téléphone perdu : un autre administrateur efface la double authentification du compte */
    public function reset(Request $request, User $user): JsonResponse
    {
        Gate::authorize('update', $user);
        $actor = $request->user();
        abort_unless($actor->roleKey() === Role::Admin->value, 403, 'Seul un administrateur peut réinitialiser la double authentification.');
        abort_if($actor->is($user), 422, 'Utilisez vos codes de secours, ou demandez à un autre administrateur.');
        abort_unless($user->hasTwoFactor(), 422, 'La double authentification n\'est pas activée sur ce compte.');

        $this->twoFactor->reset($user, $actor);

        return response()->json(['data' => ['reset' => true]]);
    }
}
