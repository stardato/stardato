<?php

declare(strict_types=1);

return [
    'name' => 'Omephy Prototype',
    'debug' => false,
    'layout' => 'app',
    // Fase 5 (v2): mutation requests (POST/PUT/PATCH/DELETE) must carry a
    // same-origin Origin/Referer or Sec-Fetch-Site signal. Disable only
    // for machine-to-machine callers that cannot send Origin.
    'security' => [
        'csrf' => true,
        'allowed_origins' => [],
        // '' = disabled, true = random nonce per request, string = fixed.
        'csp_nonce' => '',
    ],
    'paths' => [
        'pages' => 'pages',
        'layouts' => 'layouts',
        'components' => 'components',
    ],
    // Optional Vite manifest for cache-busted asset URLs via $asset()
    // (Fase 4, v2). Empty = dev mode, plain URLs. Node is never required
    // at runtime; this only reads the build output when present.
    'assets' => [
        'manifest' => '',
    ],
    // BFF ApiClient (Fase 1, v2). base_url can be overridden with the
    // OMEPHY_API_BASE_URL environment variable.
    'api' => [
        'base_url' => '',
        'timeout' => 5.0,
        'connect_timeout' => 2.0,
        'retries' => 2,
        'retry_delay_ms' => 100,
        'forward_headers' => ['authorization', 'cookie', 'accept-language'],
        // Opt-in (disabled by default): relay `Set-Cookie` headers from
        // API responses to the browser, verbatim. Enable only when
        // Omephy proxies cookie-based auth for an external backend;
        // Omephy itself still owns no sessions or auth.
        'forward_set_cookie' => false,
        'headers' => ['accept' => 'application/json'],
        'trace' => false,
    ],
];
