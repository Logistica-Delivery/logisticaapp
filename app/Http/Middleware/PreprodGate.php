<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Response;

/**
 * Préproduction fermée au public : avant toute page, un code d'accès (PREPROD_ACCESS_CODE), ou un lien ouvert
 * depuis Logistica Direction (PREPROD_LINK_SECRET), puis 30 jours sans rien demander. Restent ouverts : les
 * webhooks entrants (Meta) et la sonde /up. Jamais actif en production.
 * Application Android de préproduction : pas de cookie possible, le code saisi dans l'application arrive
 * dans l'en-tête X-Preprod-Access (même code, essais limités comme sur la page du code).
 */
class PreprodGate
{
    public const COOKIE = 'jibiat_preprod';

    public const PATH = '_acces-preproduction';

    public const HEADER = 'X-Preprod-Access';

    /** Manifestes, icônes et logo des applications : rien de privé (nom, couleurs, images) */
    private const APP_FILES = ['manifest/*', 'branding/icon/*', 'branding/logo'];

    public function handle(Request $request, Closure $next): Response
    {
        $code = (string) config('platform.preprod_access_code');
        // Fichiers publics des applications installables : le navigateur télécharge le manifeste et les
        // icônes sans cookie, la page du code rendrait l'application impossible à installer
        // Reprise de l'ancienne application : envoyée par son serveur, protégée par la clé de reprise
        // APK livreur : envoyé par GitHub, protégé par la clé d'envoi
        if ($code === '' || app()->isProduction() || $request->is('up', 'api/webhooks/*', 'api/legacy-import', 'api/internal/courier-app', ...self::APP_FILES)) {
            return $next($request);
        }

        // Vérification préalable du navigateur avant un appel de l'application (CORS) : sans en-tête ni
        // cookie par nature, elle ne renvoie aucune donnée
        if ($request->isMethod('OPTIONS') && $request->headers->has('Access-Control-Request-Method')) {
            return $next($request);
        }

        $pass = hash_hmac('sha256', $code, (string) config('app.key'));
        // Avant le cookie : un appareil déjà mémorisé qui suit un lien va aussi à l'accueil
        if ($request->is(self::PATH) && $request->isMethod('GET') && $request->query->has('signature')) {
            return $this->followLink($request, $pass);
        }
        if ($this->remembered($request, $pass)) {
            $response = $next($request);
            // Les 30 jours repartent à chaque page ouverte
            if ($request->isMethod('GET') && ! $request->is('api/*')) {
                $response->headers->setCookie($this->cookie($request, $pass));
            }

            return $response;
        }

        if ($request->headers->has(self::HEADER)) {
            return $this->checkHeader($request, $next, $code);
        }

        if ($request->is(self::PATH) && $request->isMethod('POST')) {
            return $this->check($request, $code, $pass);
        }
        if ($request->is('api/*') || $request->expectsJson()) {
            return response()->json(['message' => 'Code d\'accès requis.'], 403);
        }

        return $this->form($request->getRequestUri());
    }

    // Application Android de préproduction : le code dans chaque appel
    private function checkHeader(Request $request, Closure $next, string $code): Response
    {
        $key = 'preprod-gate:'.$request->ip();
        if (RateLimiter::tooManyAttempts($key, 10)) {
            return response()->json(['message' => 'Trop d\'essais. Réessayez dans une minute.'], 429);
        }
        if (! hash_equals($code, (string) $request->headers->get(self::HEADER))) {
            RateLimiter::hit($key, 60);

            return response()->json(['message' => 'Code d\'accès incorrect.'], 403);
        }

        return $next($request);
    }

    private function check(Request $request, string $code, string $pass): Response
    {
        $key = 'preprod-gate:'.$request->ip();
        $back = $this->back((string) $request->input('retour'));
        if (RateLimiter::tooManyAttempts($key, 10)) {
            return $this->form($back, 'Trop d\'essais. Réessayez dans une minute.', 429);
        }
        if (! hash_equals($code, (string) $request->input('code'))) {
            RateLimiter::hit($key, 60);

            return $this->form($back, 'Code incorrect.', 403);
        }
        RateLimiter::clear($key);

        return redirect($back)->withCookie($this->cookie($request, $pass));
    }

    /** Lien créé par Logistica Direction pour un compte connecté : signé pour ce site, une minute, une seule fois */
    private function followLink(Request $request, string $pass): Response
    {
        if ($this->remembered($request, $pass) || $this->validLink($request)) {
            return redirect('/')->withCookie($this->cookie($request, $pass))->header('Cache-Control', 'no-store');
        }

        return $this->form('/', 'Ce lien a expiré ou a déjà servi. Demandez-en un nouveau.', 403);
    }

    private function validLink(Request $request): bool
    {
        $secret = (string) config('platform.preprod_link_secret');
        [$expires, $id, $signature] = array_map(
            fn (string $name) => is_string($value = $request->query->all()[$name] ?? null) ? $value : '',
            ['expire', 'id', 'signature'],
        );
        $host = (string) parse_url((string) config('app.url'), PHP_URL_HOST);
        if ($secret === '' || ! hash_equals(hash_hmac('sha256', "{$host}|{$expires}|{$id}", $secret), $signature) || (int) $expires < now()->timestamp) {
            return false;
        }

        // Retenu plus longtemps que le lien n'est valable ; « add » : deux ouvertures simultanées, une seule passe
        return Cache::add("preprod-link:{$id}", true, (int) $expires - now()->timestamp + 60);
    }

    private function remembered(Request $request, string $pass): bool
    {
        return hash_equals($pass, (string) $request->cookies->get(self::COOKIE));
    }

    private function cookie(Request $request, string $pass): Cookie
    {
        return Cookie::create(self::COOKIE, $pass, now()->addDays(30), '/', null, $request->isSecure(), true, false, Cookie::SAMESITE_LAX);
    }

    // Retour seulement vers une page de ce site
    private function back(string $path): string
    {
        return str_starts_with($path, '/') && ! str_starts_with($path, '//') && ! str_starts_with($path, '/'.self::PATH) ? $path : '/';
    }

    private function form(string $back, ?string $error = null, int $status = 401): Response
    {
        return response()->view('platform.preprod-gate', ['back' => $this->back($back), 'error' => $error, 'action' => '/'.self::PATH], $status)
            ->header('Cache-Control', 'no-store')
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }
}
