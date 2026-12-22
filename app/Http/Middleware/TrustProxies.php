<?php

namespace App\Http\Middleware;

use Illuminate\Http\Middleware\TrustProxies as Middleware;
use Illuminate\Http\Request;

/**
 * Le visiteur peut envoyer lui-même X-Forwarded-For. Avec « * » (Apache puis Nginx, voir deploy/install.sh), Nginx a déjà mis la vraie
 * adresse dans REMOTE_ADDR : l'en-tête n'est pas lu, sinon chacun choisirait son adresse et passerait outre les limites de
 * tentatives. Avec une liste d'adresses (Cloudflare), il est lu en écartant ces mandataires. X-Forwarded-Host n'est jamais lu.
 */
class TrustProxies extends Middleware
{
    protected function headers(): int
    {
        $headers = Request::HEADER_X_FORWARDED_PROTO | Request::HEADER_X_FORWARDED_PORT;

        return config('trustedproxy.proxies') === '*' ? $headers : $headers | Request::HEADER_X_FORWARDED_FOR;
    }
}
