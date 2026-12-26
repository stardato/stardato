<?php

declare(strict_types=1);

namespace Omephy;

use Closure;

// BFF client for external REST/JSON APIs (Fase 1, v2): Laravel, Symfony,
// vanilla PHP backends, ASP.NET Core, ... Omephy stays UI-only — this
// client only performs outbound HTTP calls from pages and forwards a
// controlled allowlist of inbound context headers. It owns no auth and
// no business logic.
//
// All requests (single and concurrent) go through one transport callable
// with this shape, which keeps the class testable without a live server:
//
//   fn(list<array{method:string,url:string,headers:array<string,string>,
//                 body:?string,connect_timeout:float,timeout:float}>
//   ): list<array{status:int,headers:array<string,string|list<string>>,
//                 body:string,error:?string}>
//
// The default transport runs on curl_multi; tests inject a fake transport.
// Responses may carry several `set-cookie` values (list form); ApiClient
// collects them per request (see collectedSetCookies()) so Application can
// relay them to the browser when `api.forward_set_cookie` opts in.
final class ApiClient
{
    /** @var list<string> */
    private const METHODS = ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'];

    /** @var list<int> */
    private const RETRYABLE_STATUSES = [502, 503, 504];

    /** @var array<string, string> */
    private array $contextHeaders = [];

    /** @var list<string> Set-Cookie values from final responses of this client. */
    private array $collectedSetCookies = [];

    /** @var Closure */
    private readonly Closure $transport;

    /**
     * @param array{timeout?:float|int,connect_timeout?:float|int,retries?:int,
     *              retry_delay_ms?:int,headers?:array<string,string>,
     *              forward_headers?:list<string>} $options
     */
    public function __construct(
        private readonly string $baseUrl = '',
        private readonly array $options = [],
        ?callable $transport = null,
    ) {
        $this->transport = $transport !== null
            ? Closure::fromCallable($transport)
            : fn(array $requests): array => $this->curlTransport($requests);
    }

    /**
     * Builds a client from the `api` section of config/app.php.
     * OMEPHY_API_BASE_URL (env) overrides `api.base_url`.
     *
     * @param array<string, mixed> $config
     */
    public static function fromConfig(array $config, ?callable $transport = null): self
    {
        $api = isset($config['api']) && is_array($config['api']) ? $config['api'] : [];
        $fromEnv = getenv('OMEPHY_API_BASE_URL');
        $baseUrl = (is_string($fromEnv) && $fromEnv !== '')
            ? $fromEnv
            : (string) ($api['base_url'] ?? '');
        unset($api['base_url']);

        return new self($baseUrl, $api, $transport);
    }

    /**
     * Clone carrying the allowlisted inbound headers (Authorization,
     * Cookie, Accept-Language by default) to forward to the API. The
     * clone also starts with an empty collectedSetCookies() list, so
     * cookies are scoped to a single browser request; Application
     * decides whether to relay them back (api.forward_set_cookie).
     */
    public function forRequest(Request $request): self
    {
        $clone = clone $this;
        $clone->contextHeaders = [];
        $clone->collectedSetCookies = [];

        foreach ($this->forwardHeaders() as $name) {
            $value = $request->header($name);
            if ($value !== null && $value !== '') {
                $clone->contextHeaders[$name] = $value;
            }
        }

        return $clone;
    }

    /**
     * `Set-Cookie` values returned by the API to calls made through this
     * client, in call order, from final responses only (a retry attempt
     * superseded by a later one does not contribute). Application reads
     * this on the request-scoped clone (see forRequest()) and relays the
     * cookies to the browser only when `api.forward_set_cookie => true`.
     *
     * @return list<string>
     */
    public function collectedSetCookies(): array
    {
        return $this->collectedSetCookies;
    }

    public function get(string $path, array $options = []): ApiResponse
    {
        return $this->request('GET', $path, null, $options);
    }

    public function post(string $path, mixed $body = null, array $options = []): ApiResponse
    {
        return $this->request('POST', $path, $body, $options);
    }

    public function put(string $path, mixed $body = null, array $options = []): ApiResponse
    {
        return $this->request('PUT', $path, $body, $options);
    }

    public function patch(string $path, mixed $body = null, array $options = []): ApiResponse
    {
        return $this->request('PATCH', $path, $body, $options);
    }

    public function delete(string $path, mixed $body = null, array $options = []): ApiResponse
    {
        return $this->request('DELETE', $path, $body, $options);
    }

    public function request(string $method, string $path, mixed $body = null, array $options = []): ApiResponse
    {
        $responses = $this->execute([$this->build($method, $path, $body, $options)]);

        return $responses[0];
    }

    /**
     * Runs several requests in a single transport round-trip (curl_multi
     * for the default transport), avoiding sequential cascades when a page
     * composes data from multiple endpoints.
     *
     * Each spec is `[method, path, body?, options?]` or an associative
     * array with `method`/`path` and optional `body`/`query`/`headers`.
     *
     * @param array<string, array> $specs Keyed by a caller-chosen name.
     * @return array<string, ApiResponse> Keyed the same way.
     */
    public function concurrent(array $specs): array
    {
        $keys = array_keys($specs);
        $built = [];

        foreach ($specs as $spec) {
            [$method, $path, $body, $options] = $this->normalizeSpec($spec);
            $built[] = $this->build($method, $path, $body, $options);
        }

        $responses = $this->execute($built);
        $result = [];

        foreach ($keys as $index => $key) {
            $result[$key] = $responses[$index];
        }

        return $result;
    }

    /**
     * @param array<string, mixed> $options
     * @return array{string,string,mixed,array<string,mixed>}
     */
    private function normalizeSpec(array $spec): array
    {
        if (isset($spec['method'], $spec['path'])) {
            $options = $spec;
            unset($options['method'], $options['path'], $options['body']);

            return [
                (string) $spec['method'],
                (string) $spec['path'],
                $spec['body'] ?? null,
                $options,
            ];
        }

        return [
            (string) ($spec[0] ?? 'GET'),
            (string) ($spec[1] ?? '/'),
            $spec[2] ?? null,
            isset($spec[3]) && is_array($spec[3]) ? $spec[3] : [],
        ];
    }

    /**
     * @param array<string, mixed> $options
     * @return array{method:string,url:string,headers:array<string,string>,body:?string,connect_timeout:float,timeout:float}
     */
    private function build(string $method, string $path, mixed $body, array $options): array
    {
        $method = strtoupper($method);
        if (!in_array($method, self::METHODS, true)) {
            throw new \InvalidArgumentException("Unsupported API method: $method");
        }

        if (parse_url($path, PHP_URL_SCHEME) !== null || parse_url($path, PHP_URL_HOST) !== null) {
            throw new \InvalidArgumentException('ApiClient paths must be relative to the configured base URL.');
        }

        if (trim($this->baseUrl) === '') {
            throw new \InvalidArgumentException('ApiClient base URL is not configured (api.base_url / OMEPHY_API_BASE_URL).');
        }

        $url = rtrim($this->baseUrl, '/') . '/' . ltrim($path, '/');
        $query = $options['query'] ?? null;
        if (is_array($query) && $query !== []) {
            $url .= (str_contains($url, '?') ? '&' : '?') . http_build_query($query);
        }

        $payload = null;
        $headers = $this->mergedHeaders($options['headers'] ?? []);

        if (is_array($body)) {
            $payload = json_encode($body, JSON_UNESCAPED_UNICODE);
            $headers['content-type'] ??= 'application/json';
        } elseif (is_string($body) && $body !== '') {
            $payload = $body;
        } elseif ($body !== null && is_scalar($body)) {
            $payload = (string) $body;
        }

        return [
            'method' => $method,
            'url' => $url,
            'headers' => $headers,
            'body' => $payload,
            'connect_timeout' => (float) ($options['connect_timeout'] ?? $this->options['connect_timeout'] ?? 2.0),
            'timeout' => (float) ($options['timeout'] ?? $this->options['timeout'] ?? 5.0),
        ];
    }

    /**
     * @param array<string, mixed> $requestHeaders
     * @return array<string, string>
     */
    private function mergedHeaders(array $requestHeaders): array
    {
        $defaults = [];
        foreach (($this->options['headers'] ?? []) as $name => $value) {
            $defaults[strtolower((string) $name)] = (string) $value;
        }
        $defaults['accept'] ??= 'application/json';

        $perRequest = [];
        foreach ($requestHeaders as $name => $value) {
            $perRequest[strtolower((string) $name)] = (string) $value;
        }

        return array_merge($defaults, $this->contextHeaders, $perRequest);
    }

    /**
     * @return list<string>
     */
    private function forwardHeaders(): array
    {
        $configured = $this->options['forward_headers'] ?? ['authorization', 'cookie', 'accept-language'];

        return array_map(
            static fn(mixed $name): string => strtolower((string) $name),
            is_array($configured) ? $configured : [],
        );
    }

    /**
     * @param list<array{method:string,url:string,headers:array<string,string>,body:?string,connect_timeout:float,timeout:float}> $built
     * @return list<ApiResponse>
     */
    private function execute(array $built): array
    {
        $results = array_fill(0, count($built), null);
        $pending = array_keys($built);
        $retriesLeft = (int) ($this->options['retries'] ?? 2);
        $attempt = 0;
        $startedAt = [];
        foreach ($pending as $index) {
            $startedAt[$index] = microtime(true);
        }

        while ($pending !== []) {
            $batch = array_map(static fn(int $i): array => $built[$i], $pending);

            try {
                $raw = ($this->transport)($batch);
            } catch (\Throwable $e) {
                $raw = array_map(
                    static fn(): array => ['status' => 0, 'headers' => [], 'body' => '', 'error' => $e->getMessage()],
                    $batch,
                );
            }

            $retry = [];
            foreach ($pending as $position => $index) {
                $entry = isset($raw[$position]) && is_array($raw[$position]) ? $raw[$position] : null;
                $elapsedMs = isset($startedAt[$index]) ? (microtime(true) - $startedAt[$index]) * 1000 : null;
                $response = $entry === null
                    ? new ApiResponse(0, [], '', 'Transport returned no response.', $elapsedMs)
                    : new ApiResponse(
                        (int) ($entry['status'] ?? 0),
                        isset($entry['headers']) && is_array($entry['headers']) ? $entry['headers'] : [],
                        (string) ($entry['body'] ?? ''),
                        isset($entry['error']) ? (string) $entry['error'] : null,
                        $elapsedMs,
                    );

                $results[$index] = $response;

                if ($built[$index]['method'] === 'GET'
                    && $retriesLeft > 0
                    && ($response->error() !== null || in_array($response->status(), self::RETRYABLE_STATUSES, true))) {
                    $retry[] = $index;
                } elseif (!empty($this->options['trace'])) {
                    // Fase 5 optional latency trace (development only).
                    error_log(sprintf(
                        '[omephy-api] %s %s -> %d (%.1f ms)',
                        $built[$index]['method'],
                        $built[$index]['url'],
                        $response->status(),
                        $elapsedMs ?? 0.0,
                    ));
                }
            }

            if ($retry === []) {
                break;
            }

            $retriesLeft--;
            $attempt++;
            $delayMs = (int) ($this->options['retry_delay_ms'] ?? 100);
            if ($delayMs > 0) {
                usleep($delayMs * 1000 * $attempt);
            }
            $pending = $retry;
        }

        $responses = array_map(
            static fn(?ApiResponse $response): ApiResponse => $response ?? new ApiResponse(0, [], '', 'No response.'),
            $results,
        );

        // Collect cookies from final responses only: an attempt that was
        // retried and superseded must not leak its Set-Cookie downstream.
        foreach ($responses as $response) {
            foreach ($response->setCookies() as $cookie) {
                $this->collectedSetCookies[] = $cookie;
            }
        }

        return $responses;
    }

    /**
     * Default transport: all requests through one curl_multi handle.
     *
     * @param list<array{method:string,url:string,headers:array<string,string>,body:?string,connect_timeout:float,timeout:float}> $requests
     * @return list<array{status:int,headers:array<string,string|list<string>>,body:string,error:?string}>
     */
    private function curlTransport(array $requests): array
    {
        if ($requests === []) {
            return [];
        }

        $multi = curl_multi_init();
        $handles = [];
        $headersByIndex = [];

        foreach ($requests as $index => $request) {
            $headersByIndex[$index] = [];
            $handle = curl_init($request['url']);
            $headerLines = [];
            foreach ($request['headers'] as $name => $value) {
                $headerLines[] = $name . ': ' . $value;
            }

            curl_setopt_array($handle, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CUSTOMREQUEST => $request['method'],
                CURLOPT_HTTPHEADER => $headerLines,
                CURLOPT_CONNECTTIMEOUT_MS => (int) round($request['connect_timeout'] * 1000),
                CURLOPT_TIMEOUT_MS => (int) round($request['timeout'] * 1000),
                CURLOPT_HEADERFUNCTION => static function ($ch, string $line) use (&$headersByIndex, $index): int {
                    $length = strlen($line);
                    $trimmed = trim($line);
                    if ($trimmed !== '' && str_contains($trimmed, ':')) {
                        [$name, $value] = explode(':', $trimmed, 2);
                        $key = strtolower(trim($name));
                        // Repeated headers must not overwrite each other;
                        // `set-cookie` in particular arrives once per cookie.
                        if ($key === 'set-cookie') {
                            $headersByIndex[$index][$key][] = trim($value);
                        } else {
                            $headersByIndex[$index][$key] = trim($value);
                        }
                    }

                    return $length;
                },
            ]);

            if ($request['body'] !== null) {
                curl_setopt($handle, CURLOPT_POSTFIELDS, $request['body']);
            }

            curl_multi_add_handle($multi, $handle);
            $handles[$index] = $handle;
        }

        $running = 0;
        do {
            curl_multi_exec($multi, $running);
            if ($running > 0) {
                curl_multi_select($multi);
            }
        } while ($running > 0);

        $results = [];
        foreach ($handles as $index => $handle) {
            $error = curl_error($handle);
            $body = curl_multi_getcontent($handle);
            $results[$index] = [
                'status' => $error !== '' ? 0 : (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE),
                'headers' => $headersByIndex[$index],
                'body' => is_string($body) ? $body : '',
                'error' => $error !== '' ? $error : null,
            ];
            curl_multi_remove_handle($multi, $handle);
        }

        curl_multi_close($multi);

        return $results;
    }
}
