<?php

declare(strict_types=1);

namespace Omephy\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Omephy\ApiClient;
use Omephy\ApiResponse;
use Omephy\Request;

final class ApiClientTest extends TestCase
{
    /**
     * Fake transport: records every batch of requests and answers from a
     * queue of raw transport responses, in order. No live server (AGENTS §6.3).
     *
     * @param list<array{status:int,headers:array<string,string>,body:string,error:?string}> $queue
     * @param list<array> $calls Recorded requests (transport-level arrays).
     */
    private function fakeTransport(array $queue, array &$calls, ?int &$invocations = null): callable
    {
        return static function (array $requests) use (&$queue, &$calls, &$invocations): array {
            $invocations++;
            $responses = [];

            foreach ($requests as $request) {
                $calls[] = $request;
                $responses[] = array_shift($queue) ?? self::raw(200, ['ok' => true]);
            }

            return $responses;
        };
    }

    /**
     * @return array{status:int,headers:array<string,string>,body:string,error:?string}
     */
    private static function raw(int $status, mixed $body = '', array $headers = [], ?string $error = null): array
    {
        return [
            'status' => $status,
            'headers' => $headers,
            'body' => is_array($body) ? (string) json_encode($body) : (string) $body,
            'error' => $error,
        ];
    }

    public function testGetDecodesJsonAndBuildsUrlWithQuery(): void
    {
        $calls = [];
        $client = new ApiClient('http://api.test/v1', transport: $this->fakeTransport([
            self::raw(200, ['products' => [['id' => 1]]], ['content-type' => 'application/json']),
        ], $calls));

        $response = $client->get('/products', ['query' => ['page' => 1, 'q' => 'a b']]);

        $this->assertTrue($response->ok());
        $this->assertSame(200, $response->status());
        $this->assertSame([['id' => 1]], $response->data()['products']);
        $this->assertSame('http://api.test/v1/products?page=1&q=a+b', $calls[0]['url']);
        $this->assertSame('GET', $calls[0]['method']);
        $this->assertSame('application/json', $calls[0]['headers']['accept']);
        $this->assertSame('application/json', $response->header('Content-Type'));
    }

    public function testPostEncodesJsonBodyAndContentType(): void
    {
        $calls = [];
        $client = new ApiClient('http://api.test', transport: $this->fakeTransport([
            self::raw(201, ['id' => 9]),
        ], $calls));

        $response = $client->post('/items', ['name' => 'Mesa', 'qty' => 2]);

        $this->assertSame(201, $response->status());
        $this->assertSame(['id' => 9], $response->data());
        $this->assertSame('POST', $calls[0]['method']);
        $this->assertSame('{"name":"Mesa","qty":2}', $calls[0]['body']);
        $this->assertSame('application/json', $calls[0]['headers']['content-type']);
    }

    public function testForwardsOnlyAllowlistedContextHeaders(): void
    {
        $calls = [];
        $client = (new ApiClient('http://api.test', transport: $this->fakeTransport([
            self::raw(200, ['ok' => true]),
        ], $calls)))->forRequest(new Request(
            method: 'GET',
            path: '/',
            headers: [
                'authorization' => 'Bearer token-1',
                'cookie' => 'sid=abc',
                'accept-language' => 'es-ES',
                'host' => 'evil.example',
                'x-custom' => 'must-not-forward',
                'x-omephy-navigation' => '1',
            ],
        ));

        $client->get('/me');

        $headers = $calls[0]['headers'];
        $this->assertSame('Bearer token-1', $headers['authorization']);
        $this->assertSame('sid=abc', $headers['cookie']);
        $this->assertSame('es-ES', $headers['accept-language']);
        $this->assertArrayNotHasKey('host', $headers);
        $this->assertArrayNotHasKey('x-custom', $headers);
        $this->assertArrayNotHasKey('x-omephy-navigation', $headers);
    }

    public function testPerRequestHeaderOverridesForwardedContext(): void
    {
        $calls = [];
        $client = (new ApiClient('http://api.test', transport: $this->fakeTransport([
            self::raw(200, ['ok' => true]),
        ], $calls)))->forRequest(new Request(
            method: 'GET',
            path: '/',
            headers: ['authorization' => 'Bearer old'],
        ));

        $client->get('/me', ['headers' => ['Authorization' => 'Bearer new']]);

        $this->assertSame('Bearer new', $calls[0]['headers']['authorization']);
    }

    public function testConcurrentReturnsKeyedResponsesInOneTransportCall(): void
    {
        $calls = [];
        $invocations = 0;
        $client = new ApiClient('http://api.test', transport: $this->fakeTransport([
            self::raw(200, ['name' => 'Ada']),
            self::raw(200, ['items' => [1, 2]]),
            self::raw(404, ['message' => 'Not Found']),
        ], $calls, $invocations));

        $results = $client->concurrent([
            'user' => ['GET', '/me'],
            'products' => ['method' => 'GET', 'path' => '/products', 'query' => ['page' => 2]],
            'missing' => ['GET', '/missing'],
        ]);

        $this->assertSame(1, $invocations);
        $this->assertCount(3, $calls);
        $this->assertSame('http://api.test/products?page=2', $calls[1]['url']);

        $this->assertSame('Ada', $results['user']->data()['name']);
        $this->assertSame([1, 2], $results['products']->data()['items']);
        $this->assertSame(404, $results['missing']->status());
        $this->assertTrue($results['missing']->failed());
    }

    public function testGetRetriesOnTransportErrorThenSucceeds(): void
    {
        $calls = [];
        $client = new ApiClient(
            'http://api.test',
            options: ['retries' => 2, 'retry_delay_ms' => 0],
            transport: $this->fakeTransport([
                self::raw(0, '', [], 'Connection reset'),
                self::raw(200, ['ok' => true]),
            ], $calls),
        );

        $response = $client->get('/products');

        $this->assertTrue($response->ok());
        $this->assertCount(2, $calls);
    }

    public function testGetRetriesOnRetryableStatus(): void
    {
        $calls = [];
        $client = new ApiClient(
            'http://api.test',
            options: ['retries' => 1, 'retry_delay_ms' => 0],
            transport: $this->fakeTransport([
                self::raw(503, ['message' => 'Unavailable']),
                self::raw(200, ['ok' => true]),
            ], $calls),
        );

        $response = $client->get('/products');

        $this->assertTrue($response->ok());
        $this->assertCount(2, $calls);
    }

    public function testGetExhaustsRetriesAndReturnsStatusZero(): void
    {
        $calls = [];
        $client = new ApiClient(
            'http://api.test',
            options: ['retries' => 2, 'retry_delay_ms' => 0],
            transport: $this->fakeTransport([
                self::raw(0, '', [], 'Timeout 1'),
                self::raw(0, '', [], 'Timeout 2'),
                self::raw(0, '', [], 'Timeout 3'),
            ], $calls),
        );

        $response = $client->get('/products');

        $this->assertSame(0, $response->status());
        $this->assertSame('Timeout 3', $response->error());
        $this->assertTrue($response->failed());
        $this->assertCount(3, $calls);
    }

    public function testPostIsNeverRetried(): void
    {
        $calls = [];
        $client = new ApiClient(
            'http://api.test',
            options: ['retries' => 3, 'retry_delay_ms' => 0],
            transport: $this->fakeTransport([
                self::raw(0, '', [], 'Connection reset'),
            ], $calls),
        );

        $response = $client->post('/items', ['name' => 'x']);

        $this->assertSame(0, $response->status());
        $this->assertCount(1, $calls);
    }

    public function testTimeoutsArePassedToTransport(): void
    {
        $calls = [];
        $client = new ApiClient(
            'http://api.test',
            options: ['timeout' => 1.5, 'connect_timeout' => 0.25],
            transport: $this->fakeTransport([self::raw(200, ['ok' => true])], $calls),
        );

        $client->get('/ping', ['timeout' => 9.0]);

        $this->assertSame(9.0, $calls[0]['timeout']);
        $this->assertSame(0.25, $calls[0]['connect_timeout']);
    }

    public function testRejectsAbsoluteUrlsAndMissingBaseUrl(): void
    {
        $calls = [];
        $client = new ApiClient('http://api.test', transport: $this->fakeTransport([], $calls));

        try {
            $client->get('https://evil.example/steal');
            $this->fail('Expected InvalidArgumentException for absolute URL.');
        } catch (\InvalidArgumentException) {
            $this->assertCount(0, $calls);
        }

        $unconfigured = new ApiClient('', transport: $this->fakeTransport([], $calls));

        try {
            $unconfigured->get('/products');
            $this->fail('Expected InvalidArgumentException for missing base URL.');
        } catch (\InvalidArgumentException) {
            $this->assertCount(0, $calls);
        }
    }

    public function testFromConfigUsesEnvBaseUrlOverConfig(): void
    {
        $previous = getenv('OMEPHY_API_BASE_URL');
        putenv('OMEPHY_API_BASE_URL=http://env.test/api');

        try {
            $calls = [];
            $client = ApiClient::fromConfig(
                ['api' => ['base_url' => 'http://config.test', 'retries' => 0]],
                $this->fakeTransport([self::raw(200, ['ok' => true])], $calls),
            );

            $client->get('/ping');

            $this->assertSame('http://env.test/api/ping', $calls[0]['url']);
        } finally {
            if ($previous === false) {
                putenv('OMEPHY_API_BASE_URL');
            } else {
                putenv('OMEPHY_API_BASE_URL=' . $previous);
            }
        }
    }

    public function testCollectedSetCookiesComeFromFinalResponsesOnly(): void
    {
        $calls = [];
        $client = new ApiClient(
            'http://api.test',
            options: ['retries' => 1, 'retry_delay_ms' => 0],
            transport: $this->fakeTransport([
                // First attempt is superseded by the retry: its cookie
                // must not leak into the collected list.
                self::raw(503, ['message' => 'Unavailable'], ['set-cookie' => 'retry-attempt=1; Path=/']),
                self::raw(200, ['ok' => true], ['set-cookie' => 'session=final; HttpOnly; Path=/']),
            ], $calls),
        );

        $response = $client->get('/ping');

        $this->assertTrue($response->ok());
        $this->assertSame(['session=final; HttpOnly; Path=/'], $client->collectedSetCookies());
        $this->assertSame(['session=final; HttpOnly; Path=/'], $response->setCookies());
    }

    public function testCollectedSetCookiesAccumulateAcrossCallsAndResetPerRequest(): void
    {
        $calls = [];
        $client = new ApiClient('http://api.test', transport: $this->fakeTransport([
            self::raw(200, ['ok' => true], ['set-cookie' => ['a=1; Path=/', 'b=2; Path=/']]),
            self::raw(200, ['ok' => true], ['set-cookie' => 'c=3; Path=/']),
        ], $calls));

        $client->get('/one');
        $client->get('/two');

        $this->assertSame([
            'a=1; Path=/',
            'b=2; Path=/',
            'c=3; Path=/',
        ], $client->collectedSetCookies());

        $scoped = $client->forRequest(new Request(method: 'GET', path: '/'));
        $this->assertSame([], $scoped->collectedSetCookies());
    }

    public function testValidationErrorsParseLaravelShape(): void
    {
        $response = new ApiResponse(422, ['content-type' => 'application/json'], (string) json_encode([
            'message' => 'The given data was invalid.',
            'errors' => [
                'title' => ['El título es obligatorio.'],
                'email' => ['El email no es válido.', 'El email ya está en uso.'],
            ],
        ]));

        $this->assertTrue($response->hasValidationErrors());
        $this->assertSame([
            'title' => ['El título es obligatorio.'],
            'email' => ['El email no es válido.', 'El email ya está en uso.'],
        ], $response->validationErrors());
        $this->assertSame('El título es obligatorio.', $response->firstValidationError());
        $this->assertCount(3, $response->validationMessages());
    }

    public function testValidationErrorsParseAspNetProblemDetailsShape(): void
    {
        $response = new ApiResponse(422, [], (string) json_encode([
            'title' => 'One or more validation errors occurred.',
            'status' => 422,
            'errors' => ['Title' => ['The Title field is required.']],
        ]));

        $this->assertSame(['Title' => ['The Title field is required.']], $response->validationErrors());
        $this->assertSame(
            'The Title field is required.',
            $response->validationSignals()['apiErrorMessage'],
        );
    }

    public function testValidationSignalsAreDatastarReady(): void
    {
        $response = new ApiResponse(422, [], (string) json_encode([
            'errors' => ['title' => ['El título es obligatorio.']],
        ]));

        $this->assertSame([
            'apiErrorMessage' => 'El título es obligatorio.',
            'apiFieldErrors' => ['title' => ['El título es obligatorio.']],
            'apiValidationErrors' => ['El título es obligatorio.'],
        ], $response->validationSignals());
    }

    public function testElapsedMsIsMeasuredOnResponses(): void
    {
        $calls = [];
        $client = new ApiClient('http://api.test', transport: $this->fakeTransport([
            self::raw(200, ['ok' => true]),
        ], $calls));

        $response = $client->get('/ping');

        $this->assertNotNull($response->elapsedMs());
        $this->assertGreaterThanOrEqual(0.0, $response->elapsedMs());
        $this->assertNull((new \Omephy\ApiResponse(200))->elapsedMs());
    }

    public function testTraceIsLoggedWhenEnabled(): void
    {
        $logFile = sys_get_temp_dir() . DIRECTORY_SEPARATOR
            . 'omephy-api-trace-' . str_replace('.', '', uniqid('', true)) . '.log';
        $previousLog = ini_set('error_log', $logFile);
        $previousErrors = ini_set('log_errors', '1');

        try {
            $calls = [];
            $client = new ApiClient(
                'http://api.test',
                options: ['trace' => true, 'retries' => 0],
                transport: $this->fakeTransport([self::raw(200, ['ok' => true])], $calls),
            );
            $client->get('/ping');
        } finally {
            ini_set('error_log', $previousLog === false ? '' : $previousLog);
            ini_set('log_errors', $previousErrors === false ? '0' : $previousErrors);
        }

        $contents = is_file($logFile) ? (string) file_get_contents($logFile) : '';
        if (is_file($logFile)) {
            unlink($logFile);
        }

        $this->assertStringContainsString('[omephy-api] GET http://api.test/ping -> 200', $contents);
        $this->assertStringContainsString('ms)', $contents);
    }

    public function testNonJsonAndEmptyBodiesDecodeToNull(): void
    {
        $this->assertNull((new ApiResponse(200, [], 'plain text'))->json());
        $this->assertNull((new ApiResponse(204))->json());
        $this->assertSame([], (new ApiResponse(200, [], 'plain text'))->data());
        $this->assertFalse((new ApiResponse(200, [], 'plain text'))->hasValidationErrors());
    }
}
