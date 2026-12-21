<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Double authentification obligatoire (administrateurs, caisse, factures) mais pas encore activée :
 * seule la page qui l'active reste ouverte, avec le profil, le mot de passe et la déconnexion.
 */
class EnsureTwoFactorEnabled
{
    /** Routes ouvertes tant que la double authentification n'est pas activée */
    private const OPEN = ['v1.auth.me', 'v1.auth.logout', 'v1.auth.password', 'v1.auth.two-factor.*', 'v1.notifications.index', 'v1.push.show'];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user !== null && config('auth.two_factor.enforce') && ! $user->hasTwoFactor() && $user->requiresTwoFactor() && ! $request->routeIs(...self::OPEN)) {
            return response()->json([
                'message' => 'Activez la double authentification pour continuer (Mon compte › Sécurité).',
                'code' => 'two_factor_setup_required',
            ], 403);
        }

        return $next($request);
    }
}
