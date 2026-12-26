<?php

declare(strict_types=1);

namespace Omephy;

final class Application
{
    /** @var array<string, mixed> */
    private readonly array $config;

    public function __construct(
        private readonly string $basePath,
        private readonly ?ApiClient $apiClient = null,
    ) {
        $configFile = $this->basePath . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'app.php';
        $this->config = is_file($configFile) ? (array) require $configFile : [];
    }

    public function run(): void
    {
        $request = Request::fromGlobals();
        $response = $this->handle($request);
        $response->send();
    }

    public function handle(Request $request): Response
    {
        $paths = $this->config['paths'] ?? [];
        $pagesDir = $this->basePath . DIRECTORY_SEPARATOR . ($paths['pages'] ?? 'pages');
        $layoutsDir = $this->basePath . DIRECTORY_SEPARATOR . ($paths['layouts'] ?? 'layouts');
        $componentsDir = $this->basePath . DIRECTORY_SEPARATOR . ($paths['components'] ?? 'components');

        $router = new Router($pagesDir);
        $manifest = $this->config['assets']['manifest'] ?? null;
        $manifestPath = is_string($manifest) && $manifest !== ''
            ? (str_starts_with($manifest, '/') || preg_match('/^[a-zA-Z]:[\\\\\/]/', $manifest)
                ? $manifest
                : $this->basePath . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $manifest))
            : null;
        // Fase 5 CSP nonce: fixed string, or a fresh random value per
        // request when configured as `true`.
        $nonceConfig = $this->config['security']['csp_nonce'] ?? '';
        $cspNonce = $nonceConfig === true
            ? bin2hex(random_bytes(16))
            : (is_string($nonceConfig) && $nonceConfig !== '' ? $nonceConfig : null);
        $renderer = new Renderer($layoutsDir, $componentsDir, $request->basePath(), $manifestPath, $cspNonce);
        $datastar = new DatastarAdapter(trace: (bool) ($this->config['debug'] ?? false));
        // BFF client scoped to this request: forwards the allowlisted
        // inbound context headers (Fase 1); an injected client (tests)
        // keeps its transport but gains the same request context.
        $api = ($this->apiClient ?? ApiClient::fromConfig($this->config))->forRequest($request);

        try {
            $this->validateMutationOrigin($request);
            $route = $router->resolve($request->path(), $request->method());
            $rendered = $renderer->renderPage($route['file'], [
                'request' => $request,
                'params' => $route['params'],
                'datastar' => $datastar,
                'api' => $api,
            ]);

            if ($rendered['response'] instanceof Response) {
                return $this->withForwardedSetCookies($rendered['response'], $api);
            }

            // Fase 2 nested layouts (`_layout.php` chain from the route):
            // applied inside #omephy-page in both modes, so the outer
            // shell survives SPA navigation while wrappers swap with it.
            $contentHtml = $renderer->renderNestedLayouts(
                $route['layouts'] ?? [],
                $rendered['html'],
                $rendered['title'],
                ['request' => $request, 'params' => $route['params']],
            );

            if ($request->isSpaNavigation()) {
                $deferred = $rendered['deferred'] ?? [];

                if ($deferred !== []) {
                    // Fase 3 Streaming SSR: emit the shell (with deferred
                    // fallbacks) immediately, then patch each region as
                    // its producer resolves. Producers run sequentially
                    // in registration order; a producer can still fan out
                    // internally via $api->concurrent(). Frontier: in this
                    // streaming mode response headers are sent before any
                    // producer runs, so Set-Cookie relay (when opted in)
                    // covers shell-phase API calls only -- cookies set by
                    // deferred producers cannot be added mid-stream.
                    $title = $rendered['title'];

                    return $this->withForwardedSetCookies($datastar->sse(static function ($sse) use ($contentHtml, $deferred, $title, $renderer): void {
                        $sse->patchElements(
                            '<main id="omephy-page">' . $contentHtml . '</main>',
                            ['selector' => '#omephy-page'],
                        );
                        foreach ($deferred as $region) {
                            $sse->patchElements(
                                $renderer->runDeferredProducer($region['producer'], $region['id']),
                                ['selector' => '#' . $region['id']],
                            );
                        }
                    }, 200, ['X-Omephy-Title' => rawurlencode($title)]), $api);
                }

                return $this->withForwardedSetCookies($datastar->patchElements(
                    '<main id="omephy-page">' . $contentHtml . '</main>',
                    ['selector' => '#omephy-page'],
                    200,
                    ['X-Omephy-Title' => rawurlencode($rendered['title'])],
                ), $api);
            }

            $contentHtml = $renderer->resolveDeferred($contentHtml, $rendered['deferred'] ?? []);

            // $setLayout() only affects full documents: the persistent
            // outer shell cannot be swapped mid-SPA-session.
            $layoutName = $rendered['layout'] ?? (string) ($this->config['layout'] ?? 'app');
            $fullHtml = $renderer->renderLayout($layoutName, $contentHtml, $rendered['title']);

            return $this->withForwardedSetCookies(new Response(
                content: $fullHtml,
                status: 200,
                headers: ['Content-Type' => 'text/html; charset=UTF-8', 'Vary' => 'X-Omephy-Navigation'],
            ), $api);
        } catch (HttpException $e) {
            return $this->errorResponse($e->statusCode(), $e->getMessage(), $request, $renderer, $pagesDir, $api, $e->headers());
        } catch (\Throwable $e) {
            $debug = (bool) ($this->config['debug'] ?? false);
            $msg = $debug ? $e->getMessage() : 'Internal Server Error';
            return $this->errorResponse(500, $msg, $request, $renderer, $pagesDir, $api, [], $e);
        }
    }

    /**
     * Fase 5 CSRF guard for mutating requests, based on Fetch Metadata /
     * Origin (sessionless by design: Omephy owns no sessions). A
     * mutation passes with a same-origin Origin (or Referer fallback),
     * an allowlisted origin, or Sec-Fetch-Site same-origin/same-site.
     * Disable via `security.csrf => false` for machine-to-machine callers.
     */
    private function validateMutationOrigin(Request $request): void
    {
        if (!in_array(strtoupper($request->method()), ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            return;
        }

        if (($this->config['security']['csrf'] ?? true) === false) {
            return;
        }

        if (!$this->isAllowedOrigin($request)) {
            throw new HttpException(403, 'Request origin not allowed.');
        }
    }

    private function isAllowedOrigin(Request $request): bool
    {
        $candidate = $request->header('origin') ?? $request->header('referer');
        if ($candidate !== null && $candidate !== '') {
            return $this->originMatches($candidate, $request);
        }

        $fetchSite = $request->header('sec-fetch-site');

        return $fetchSite !== null
            && in_array(strtolower($fetchSite), ['same-origin', 'same-site'], true);
    }

    private function originMatches(string $origin, Request $request): bool
    {
        $normalized = $this->normalizeOrigin($origin);
        if ($normalized === null) {
            return false;
        }

        $allowed = $this->config['security']['allowed_origins'] ?? [];
        if (is_array($allowed)) {
            foreach ($allowed as $entry) {
                if (is_string($entry) && $this->normalizeOrigin($entry) === $normalized) {
                    return true;
                }
            }
        }

        [$scheme, $authority] = explode('://', $normalized, 2);
        $expectedHost = strtolower(trim($request->host() !== '' ? $request->host() : (string) ($request->header('host') ?? '')));

        if ($expectedHost === '') {
            // Request built without host context (manual/testing): any
            // well-formed http(s) origin is accepted.
            return true;
        }

        $expectedScheme = strtolower($request->scheme() !== '' ? $request->scheme() : 'http');

        return $scheme === $expectedScheme
            && $authority === $this->normalizeAuthority($expectedHost, $expectedScheme);
    }

    private function normalizeOrigin(string $origin): ?string
    {
        $parts = parse_url(trim($origin));
        if ($parts === false || empty($parts['scheme']) || empty($parts['host'])) {
            return null;
        }

        $scheme = strtolower((string) $parts['scheme']);
        if (!in_array($scheme, ['http', 'https'], true)) {
            return null;
        }

        $authority = strtolower((string) $parts['host']);
        if (isset($parts['port'])) {
            $authority .= ':' . (int) $parts['port'];
        }

        return $scheme . '://' . $this->normalizeAuthority($authority, $scheme);
    }

    private function normalizeAuthority(string $authority, string $scheme): string
    {
        if ($scheme === 'http' && str_ends_with($authority, ':80')) {
            return substr($authority, 0, -3);
        }
        if ($scheme === 'https' && str_ends_with($authority, ':443')) {
            return substr($authority, 0, -4);
        }

        return $authority;
    }

    /**
     * @param array<string, string> $headers
     */
    private function errorResponse(int $status, string $message, Request $request, Renderer $renderer, string $pagesDir, ApiClient $api, array $headers = [], ?\Throwable $throwable = null): Response
    {
        $safeMsg = $renderer->escape($message ?: "Error $status");
        $body = "<section class=\"omephy-error\"><h1>$status</h1><p>$safeMsg</p><a href=\""
            . $renderer->escape($renderer->url('/'))
            . "\">Back to home</a></section>";
        $title = "Error $status — Omephy";
        $debug = (bool) ($this->config['debug'] ?? false);

        // Fase 5 debug overlay: only in debug mode, takes precedence over
        // custom 500 pages so developers see the real failure point.
        if ($debug && $throwable !== null && $status === 500) {
            $body = $this->renderErrorOverlay($throwable, $request, $renderer);
        }

        // Fase 2 custom error pages: pages/404.php and pages/500.php, when
        // present, render in place of the default body (status preserved).
        // They receive $errorStatus/$errorMessage; any failure rendering
        // them falls back to the default body below.
        if (!($debug && $throwable !== null && $status === 500) && in_array($status, [404, 500], true)) {
            $customFile = $pagesDir . DIRECTORY_SEPARATOR . $status . '.php';
            if (is_file($customFile)) {
                try {
                    $rendered = $renderer->renderPage($customFile, [
                        'request' => $request,
                        'params' => [],
                        'datastar' => new DatastarAdapter(),
                        'api' => $api,
                        'errorStatus' => $status,
                        'errorMessage' => $message ?: "Error $status",
                    ]);
                    $customBody = $rendered['response'] instanceof Response
                        ? $rendered['response']->content()
                        : $rendered['html'];

                    if ($customBody !== '') {
                        $body = $customBody;
                        $title = $rendered['title'] !== 'Omephy App' ? $rendered['title'] : $title;
                    }
                } catch (\Throwable) {
                    // Fall back to the default error body.
                }
            }
        }

        if ($request->isSpaNavigation()) {
            // errorResponse() does not receive the handle() adapter.
            return $this->withForwardedSetCookies((new DatastarAdapter(trace: $debug))->patchElements(
                '<main id="omephy-page">' . $body . '</main>',
                ['selector' => '#omephy-page'],
                $status,
                array_merge([
                    'X-Omephy-Title' => rawurlencode($title),
                ], $headers),
            ), $api);
        }

        try {
            $html = $renderer->renderLayout('app', $body, $title);
        } catch (\Throwable) {
            $html = '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><title>Error ' . $status
                . '</title></head><body>' . $body . '</body></html>';
        }

        return $this->withForwardedSetCookies(new Response(
            content: $html,
            status: $status,
            headers: array_merge(['Content-Type' => 'text/html; charset=UTF-8', 'Vary' => 'X-Omephy-Navigation'], $headers),
        ), $api);
    }

    /**
     * BFF `Set-Cookie` relay (plan-streaming-BFF): opt-in via
     * `api.forward_set_cookie => true`, disabled by default. Collected
     * cookies are relayed verbatim (HttpOnly/Secure/SameSite preserved,
     * never interpreted -- Omephy owns no sessions), except values
     * carrying CR/LF/NUL, dropped as a header-injection guard.
     *
     * @return array<string, string|list<string>>
     */
    private function forwardSetCookieHeaders(ApiClient $api): array
    {
        if (($this->config['api']['forward_set_cookie'] ?? false) !== true) {
            return [];
        }

        $cookies = [];
        foreach ($api->collectedSetCookies() as $cookie) {
            $cookie = trim($cookie);
            if ($cookie !== '' && !preg_match('/[\r\n\0]/', $cookie)) {
                $cookies[] = $cookie;
            }
        }

        if ($cookies === []) {
            return [];
        }

        return ['Set-Cookie' => count($cookies) === 1 ? $cookies[0] : $cookies];
    }

    /**
     * Attaches relayed API cookies to a built response, appending to any
     * `Set-Cookie` the page itself set instead of replacing it. Returns
     * the response untouched when the relay is off or nothing was set.
     */
    private function withForwardedSetCookies(Response $response, ApiClient $api): Response
    {
        $forwarded = $this->forwardSetCookieHeaders($api);
        if ($forwarded === []) {
            return $response;
        }

        $cookies = is_array($forwarded['Set-Cookie']) ? $forwarded['Set-Cookie'] : [$forwarded['Set-Cookie']];
        $headerName = 'Set-Cookie';

        foreach ($response->headers() as $name => $value) {
            if (strtolower((string) $name) === 'set-cookie') {
                $headerName = (string) $name;
                $existing = is_array($value) ? $value : [$value];
                $cookies = array_merge($existing, $cookies);
                break;
            }
        }

        return $response->withHeaders([
            $headerName => count($cookies) === 1 ? $cookies[0] : $cookies,
        ]);
    }

    /**
     * Fase 5 debug overlay: exception identity and a bounded trace
     * (function names + file:line only, never argument values).
     * Only rendered when `debug => true`; all dynamic text is escaped.
     */
    private function renderErrorOverlay(\Throwable $throwable, Request $request, Renderer $renderer): string
    {
        $frames = '';
        foreach (array_slice($throwable->getTrace(), 0, 8) as $frame) {
            $where = (string) ($frame['file'] ?? 'no file') . ':' . (string) ($frame['line'] ?? '?');
            $fn = ((isset($frame['class']) ? $frame['class'] . ($frame['type'] ?? '::') : '') . ($frame['function'] ?? '{main}'));
            $frames .= '<li><code>' . $renderer->escape($fn) . '</code> en '
                . $renderer->escape($where) . '</li>';
        }

        return '<section class="omephy-error-overlay" role="alert">'
            . '<h1>500 — Server error (debug)</h1>'
            . '<p><strong>' . $renderer->escape($throwable::class) . '</strong>: '
            . $renderer->escape($throwable->getMessage()) . '</p>'
            . '<p>' . $renderer->escape($throwable->getFile()) . ':' . $throwable->getLine() . '</p>'
            . '<ul>' . $frames . '</ul>'
            . '<p>' . $renderer->escape(strtoupper($request->method())) . ' '
            . $renderer->escape($request->path()) . '</p>'
            . '</section>';
    }
}
