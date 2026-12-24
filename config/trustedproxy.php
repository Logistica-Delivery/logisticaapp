<?php

/*
 * Mandataires de confiance (TrustProxies) : leurs en-têtes X-Forwarded-* donnent l'adresse IP
 * réelle du visiteur et le protocole. Indispensable derrière Cloudflare, sinon toutes les
 * requêtes semblent venir de Cloudflare (limites de tentatives partagées par tout le monde).
 *
 * TRUSTED_PROXIES : « cloudflare », une liste d'adresses séparées par des virgules, ou « * » quand
 * Nginx donne déjà la vraie adresse (installation habituelle). Voir App\Http\Middleware\TrustProxies.
 */
$cloudflare = [
    // https://www.cloudflare.com/ips/
    '173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22', '141.101.64.0/18',
    '108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20', '197.234.240.0/22', '198.41.128.0/17',
    '162.158.0.0/15', '104.16.0.0/13', '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
    '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32', '2405:8100::/32',
    '2a06:98c0::/29', '2c0f:f248::/32',
];

$setting = trim((string) env('TRUSTED_PROXIES', ''));

$proxies = match (true) {
    $setting === '' => null,
    $setting === '*' => '*',
    default => array_values(array_merge(...array_map(
        fn (string $entry) => $entry === 'cloudflare' ? $cloudflare : [$entry],
        array_filter(array_map('trim', explode(',', $setting))),
    ))),
};

return [
    'proxies' => $proxies,
];
