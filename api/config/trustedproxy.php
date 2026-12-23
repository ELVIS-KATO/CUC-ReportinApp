<?php

/*
 * Read at request time by Laravel's TrustProxies middleware (when no proxies are set in
 * bootstrap/app.php), so it works with `config:cache`. Off by default: X-Forwarded-* headers
 * are ignored and $request->ip() is REMOTE_ADDR, which is the client on a host that serves
 * PHP directly. Set TRUSTED_PROXIES only when the host puts a reverse proxy (CDN, load
 * balancer) in front of PHP and REMOTE_ADDR turns out to be the proxy: a comma-separated
 * list of the proxy IPs/CIDRs the host documents, or `*` to trust the calling peer. Never
 * set it otherwise: a trusted header lets any client choose its own IP and dodge the
 * per-IP sign-in and password-reset throttles.
 */
return [
    'proxies' => env('TRUSTED_PROXIES') ?: null,
];
