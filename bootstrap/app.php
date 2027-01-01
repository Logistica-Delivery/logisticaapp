<?php

use App\Http\Middleware\AuthenticateApiKey;
use App\Http\Middleware\AuthenticateDirectionKey;
use App\Http\Middleware\EnsureActivity;
use App\Http\Middleware\EnsureApiScope;
use App\Http\Middleware\EnsureIdempotency;
use App\Http\Middleware\EnsureTwoFactorEnabled;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\LogSensitiveChange;
use App\Http\Middleware\PreprodGate;
use App\Http\Middleware\PreventIndexing;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\TrustProxies;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Sentry\Laravel\Integration;
use Spatie\Permission\Exceptions\UnauthorizedException;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleMiddleware;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    // Les canaux privés sont authentifiés par jeton Sanctum (SPA et applications mobiles)
    ->withBroadcasting(
        __DIR__.'/../routes/channels.php',
        ['prefix' => 'api', 'middleware' => ['auth:sanctum', 'active']],
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Préproduction : fermée au public par un code d'accès, jamais indexée
        $middleware->prepend(PreprodGate::class);
        $middleware->replace(Illuminate\Http\Middleware\TrustProxies::class, TrustProxies::class);
        $middleware->append(PreventIndexing::class);
        $middleware->append(SecurityHeaders::class);
        $middleware->encryptCookies(except: [PreprodGate::COOKIE]);
        $middleware->alias([
            'active' => EnsureUserIsActive::class,
            'two-factor' => EnsureTwoFactorEnabled::class,
            'activity' => EnsureActivity::class,
            'api.key' => AuthenticateApiKey::class,
            'direction.key' => AuthenticateDirectionKey::class,
            'api.scope' => EnsureApiScope::class,
            'idempotent' => EnsureIdempotency::class,
            'sensitive' => LogSensitiveChange::class,
            'role' => RoleMiddleware::class,
            'permission' => PermissionMiddleware::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Erreurs de production envoyées à Sentry (sans effet si SENTRY_LARAVEL_DSN est vide)
        Integration::handles($exceptions);

        // Toujours répondre en JSON sur l'API, au format { message, errors? }
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $json = fn (string $message, int $status) => response()->json(['message' => $message], $status);
        $isApi = fn (Request $request) => $request->is('api/*') || $request->expectsJson();

        $exceptions->render(fn (AuthenticationException $e, Request $request) => $isApi($request) ? $json('Non authentifié.', 401) : null);

        $exceptions->render(function (AuthorizationException|AccessDeniedHttpException|UnauthorizedException $e, Request $request) use ($json, $isApi) {
            if (! $isApi($request)) {
                return null;
            }

            // Conserve un message métier explicite (ex. abort(403, '...')), sinon message générique
            $message = $e->getMessage();
            $generic = $message === '' || $message === 'This action is unauthorized.' || $e instanceof UnauthorizedException;

            return $json($generic ? 'Action non autorisée.' : $message, 403);
        });

        $exceptions->render(fn (ModelNotFoundException|NotFoundHttpException $e, Request $request) => $isApi($request) ? $json('Ressource introuvable.', 404) : null);

        $exceptions->render(fn (ThrottleRequestsException $e, Request $request) => $isApi($request)
            ? $json('Trop de tentatives. Réessayez dans quelques instants.', 429)->withHeaders($e->getHeaders())
            : null);
    })->create();
