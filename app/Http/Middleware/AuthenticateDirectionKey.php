<?php

namespace App\Http\Middleware;

use App\Enums\CompanyStatus;
use App\Models\DirectionKey;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Authentifie l'API de direction par sa clé (Authorization: Bearer ld_…). Lecture seule : toute autre méthode est
 * refusée, sauf avec le droit « objectives » donné à la route des objectifs et à la clé.
 */
class AuthenticateDirectionKey
{
    public function handle(Request $request, Closure $next, ?string $write = null): Response
    {
        $plain = $request->bearerToken();
        $key = $plain ? DirectionKey::findValid(trim($plain)) : null;

        if ($key === null) {
            return response()->json(['message' => 'Clé de direction manquante, invalide, expirée ou révoquée.'], 401);
        }
        if ($key->company?->status !== CompanyStatus::Active) {
            return response()->json(['message' => 'Ce compte est suspendu.'], 403);
        }
        if (! $request->isMethodSafe() && ! ($write === 'objectives' && $key->can_write_objectives)) {
            return response()->json(['message' => 'Cette clé permet seulement de lire.'], 403);
        }

        // Compte technique, jamais enregistré, sans rôle ni permission : il ne sert qu'à limiter toutes les requêtes
        // à l'entreprise de la clé (CompanyScope)
        $reader = (new User)->forceFill(['company_id' => $key->company_id, 'name' => 'Logistica Direction']);
        $reader->setRelation('company', $key->company);
        Auth::setUser($reader);
        $request->setUserResolver(fn () => $reader);
        $request->attributes->set('direction_key', $key);

        // Dernière utilisation, au plus une écriture par minute
        if ($key->last_used_at === null || $key->last_used_at->lt(now()->subMinute())) {
            $key->forceFill(['last_used_at' => now()])->saveQuietly();
        }

        return $next($request);
    }
}
