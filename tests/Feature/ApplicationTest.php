<?php

declare(strict_types=1);

namespace Omephy\Tests\Feature;

use PHPUnit\Framework\TestCase;
use Omephy\ApiClient;
use Omephy\Application;
use Omephy\Request;
use Omephy\Response;

final class ApplicationTest extends TestCase
{
    private Application $app;

    private ?string $demoDataFile = null;

    protected function setUp(): void
    {
        $this->app = new Application(dirname(__DIR__, 2));

        // Isolate the demo TaskStore (plan-build-demoSPA) in a temp copy of
        // the seed so mutations never touch the shipped data file.
        $this->demoDataFile = sys_get_temp_dir() . DIRECTORY_SEPARATOR
            . 'omephy-demo-' . str_replace('.', '', uniqid('', true)) . '.json';
        copy(dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'demo' . DIRECTORY_SEPARATOR . 'tasks.seed.json', $this->demoDataFile);
        putenv('OMEPHY_DEMO_DATA=' . $this->demoDataFile);
    }

    protected function tearDown(): void
    {
        putenv('OMEPHY_DEMO_DATA');

        if ($this->demoDataFile !== null && is_file($this->demoDataFile)) {
            unlink($this->demoDataFile);
        }

        parent::tearDown();
    }

    public function testFullDocumentOnDirectLoad(): void
    {
        $response = $this->app->handle($this->request('GET', '/'));

        $this->assertSame(200, $response->status());
        $this->assertStringContainsString('<!DOCTYPE html>', $response->content());
        $this->assertStringContainsString('id="omephy-app"', $response->content());
        $this->assertStringContainsString('id="omephy-page"', $response->content());
        $this->assertStringContainsString('Omephy Hypermedia SPA', $response->content());
    }

    public function testSpaNavigationReturnsDatastarPatchElementsAndTitleHeader(): void
    {
        $response = $this->app->handle($this->request('GET', '/', spa: true));

        $this->assertSame(200, $response->status());

        $headers = $response->headers();
        $this->assertSame('text/event-stream', $headers['Content-Type'] ?? null);
        $this->assertArrayHasKey('X-Omephy-Title', $headers);
        $this->assertSame('Home — Omephy SPA', rawurldecode($headers['X-Omephy-Title']));

        $output = $this->captureStream($response);

        $this->assertStringContainsString('event: datastar-patch-elements', $output);
        $this->assertStringContainsString('data: selector #omephy-page', $output);
        $this->assertStringContainsString('<main id="omephy-page">', $output);
        $this->assertStringContainsString('Omephy Hypermedia SPA', $output);
        $this->assertStringNotContainsString('<!DOCTYPE html>', $output);
        $this->assertStringNotContainsString('id="omephy-app"', $output);
    }

    public function testNotFoundFullDocument(): void
    {
        $response = $this->app->handle($this->request('GET', '/definitely-missing'));

        $this->assertSame(404, $response->status());
        $this->assertStringContainsString('<!DOCTYPE html>', $response->content());
        $this->assertStringContainsString('404', $response->content());
    }

    public function testNotFoundSpaReturnsDatastarPatchElements(): void
    {
        $response = $this->app->handle($this->request('GET', '/definitely-missing', spa: true));

        $this->assertSame(404, $response->status());

        $headers = $response->headers();
        $this->assertSame('text/event-stream', $headers['Content-Type'] ?? null);
        $this->assertArrayHasKey('X-Omephy-Title', $headers);
        $this->assertStringContainsString('Error 404', rawurldecode($headers['X-Omephy-Title']));

        $output = $this->captureStream($response);

        $this->assertStringContainsString('event: datastar-patch-elements', $output);
        $this->assertStringContainsString('<main id="omephy-page">', $output);
        $this->assertStringContainsString('omephy-error', $output);
        $this->assertStringContainsString('404', $output);
        $this->assertStringNotContainsString('<!DOCTYPE html>', $output);
        $this->assertStringNotContainsString('id="omephy-app"', $output);
    }

    public function testMethodNotAllowedFullDocumentHasAllowHeader(): void
    {
        $response = $this->app->handle($this->request('HEAD', '/about'));

        $this->assertSame(405, $response->status());
        $this->assertStringContainsString('405', $response->content());
        $this->assertSame('GET, POST, PUT, PATCH, DELETE', $response->headers()['Allow'] ?? null);
    }

    public function testMethodNotAllowedSpaReturnsDatastarPatchElementsWithAllowAndTitleHeaders(): void
    {
        $response = $this->app->handle($this->request('HEAD', '/about', spa: true));

        $this->assertSame(405, $response->status());

        $headers = $response->headers();
        $this->assertSame('text/event-stream', $headers['Content-Type'] ?? null);
        $this->assertSame('GET, POST, PUT, PATCH, DELETE', $headers['Allow'] ?? null);
        $this->assertArrayHasKey('X-Omephy-Title', $headers);
        $this->assertStringContainsString('Error 405', rawurldecode($headers['X-Omephy-Title']));

        $output = $this->captureStream($response);

        $this->assertStringContainsString('event: datastar-patch-elements', $output);
        $this->assertStringContainsString('<main id="omephy-page">', $output);
        $this->assertStringContainsString('405', $output);
        $this->assertStringNotContainsString('<!DOCTYPE html>', $output);
        $this->assertStringNotContainsString('id="omephy-app"', $output);
    }

    public function testPostIsAllowedOnExistingRoute(): void
    {
        $response = $this->app->handle($this->request('POST', '/about'));

        $this->assertSame(200, $response->status());
        $this->assertStringContainsString('About Omephy', $response->content());
    }

    public function testServerPingSsePatchesElementsAndSignals(): void
    {
        $previousMethod = $_SERVER['REQUEST_METHOD'] ?? null;
        $previousGet = $_GET;

        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_GET['datastar'] = json_encode(['count' => 7]);

        try {
            $response = $this->app->handle(
                $this->request('GET', '/api/server-ping', query: ['datastar' => json_encode(['count' => 7])]),
            );

            $this->assertSame(200, $response->status());
            $this->assertSame('text/event-stream', $response->headers()['Content-Type'] ?? null);

            $output = $this->captureStream($response);
        } finally {
            if ($previousMethod === null) {
                unset($_SERVER['REQUEST_METHOD']);
            } else {
                $_SERVER['REQUEST_METHOD'] = $previousMethod;
            }
            $_GET = $previousGet;
        }

        $this->assertStringContainsString('event: datastar-patch-elements', $output);
        $this->assertStringContainsString('id="server-output"', $output);
        $this->assertStringContainsString('New count: <strong>8</strong>', $output);
        $this->assertStringContainsString('event: datastar-patch-signals', $output);
        $this->assertStringContainsString('data: signals {"count":8}', $output);
    }

    public function testInternalServerErrorFullDocumentHidesExceptionMessage(): void
    {
        [$app, $baseDir] = $this->makeThrowingApp();

        try {
            $response = $app->handle($this->request('GET', '/boom'));

            $this->assertSame(500, $response->status());
            $this->assertStringContainsString('<!DOCTYPE html>', $response->content());
            $this->assertStringContainsString('500', $response->content());
            $this->assertStringContainsString('Internal Server Error', $response->content());
            $this->assertStringNotContainsString('boom-secret', $response->content());
        } finally {
            $this->deleteDirectory($baseDir);
        }
    }

    public function testInternalServerErrorSpaReturnsDatastarPatchElements(): void
    {
        [$app, $baseDir] = $this->makeThrowingApp();

        try {
            $response = $app->handle($this->request('GET', '/boom', spa: true));

            $this->assertSame(500, $response->status());
            $headers = $response->headers();
            $this->assertSame('text/event-stream', $headers['Content-Type'] ?? null);
            $this->assertStringContainsString('Error 500', rawurldecode($headers['X-Omephy-Title'] ?? ''));

            $output = $this->captureStream($response);
            $this->assertStringContainsString('event: datastar-patch-elements', $output);
            $this->assertStringContainsString('500', $output);
            $this->assertStringContainsString('Internal Server Error', $output);
            $this->assertStringNotContainsString('boom-secret', $output);
            $this->assertStringNotContainsString('<!DOCTYPE html>', $output);
        } finally {
            $this->deleteDirectory($baseDir);
        }
    }

    public function testFullDocumentHasVaryHeader(): void
    {
        $response = $this->app->handle($this->request('GET', '/'));

        $this->assertSame(200, $response->status());
        $this->assertSame('X-Omephy-Navigation', $response->headers()['Vary'] ?? null);
    }

    public function testSpaNavigationHasVaryHeader(): void
    {
        $response = $this->app->handle($this->request('GET', '/', spa: true));

        $this->assertSame(200, $response->status());
        $this->assertSame('X-Omephy-Navigation', $response->headers()['Vary'] ?? null);
    }

    public function testErrorResponsesHaveVaryHeader(): void
    {
        $full = $this->app->handle($this->request('GET', '/definitely-missing'));
        $this->assertSame(404, $full->status());
        $this->assertSame('X-Omephy-Navigation', $full->headers()['Vary'] ?? null);

        $spa = $this->app->handle($this->request('GET', '/definitely-missing', spa: true));
        $this->assertSame(404, $spa->status());
        $this->assertSame('X-Omephy-Navigation', $spa->headers()['Vary'] ?? null);
    }

    public function testErrorResponseFallsBackToMinimalHtmlWhenLayoutThrows(): void
    {
        [$app, $baseDir] = $this->makeBrokenLayoutApp();

        try {
            $response = $app->handle($this->request('GET', '/definitely-missing'));

            $this->assertSame(404, $response->status());
            $this->assertSame('X-Omephy-Navigation', $response->headers()['Vary'] ?? null);
            $this->assertStringContainsString('<!DOCTYPE html>', $response->content());
            $this->assertStringContainsString('omephy-error', $response->content());
            $this->assertStringContainsString('404', $response->content());
            $this->assertStringNotContainsString('layout-secret', $response->content());
        } finally {
            $this->deleteDirectory($baseDir);
        }
    }

    public function testInternalServerErrorFallsBackToMinimalHtmlWhenLayoutThrows(): void
    {
        [$app, $baseDir] = $this->makeBrokenLayoutApp();

        try {
            $response = $app->handle($this->request('GET', '/boom'));

            $this->assertSame(500, $response->status());
            $this->assertSame('X-Omephy-Navigation', $response->headers()['Vary'] ?? null);
            $this->assertStringContainsString('<!DOCTYPE html>', $response->content());
            $this->assertStringContainsString('Internal Server Error', $response->content());
            $this->assertStringNotContainsString('boom-secret', $response->content());
            $this->assertStringNotContainsString('layout-secret', $response->content());
        } finally {
            $this->deleteDirectory($baseDir);
        }
    }

    // --- Reference Demo SPA (plan-build-demoSPA.md) ---

    public function testDashboardShowsMetricsAndRecentActivity(): void
    {
        $response = $this->app->handle($this->request('GET', '/'));

        $this->assertSame(200, $response->status());
        $this->assertStringContainsString('Total tasks', $response->content());
        $this->assertStringContainsString('Pending', $response->content());
        $this->assertStringContainsString('Completed', $response->content());
        $this->assertStringContainsString('Recent activity', $response->content());
        $this->assertStringContainsString('Prepare the weekly report', $response->content());
        $this->assertStringContainsString('/tasks', $response->content());
    }

    public function testTasksPageListsTasksWithLiveFilterAndCreateForm(): void
    {
        $response = $this->app->handle($this->request('GET', '/tasks'));

        $this->assertSame(200, $response->status());
        $this->assertStringContainsString('<title>Tasks — Omephy Workspace</title>', $response->content());
        $this->assertStringContainsString('id="task-list"', $response->content());
        $this->assertStringContainsString('Prepare the weekly report', $response->content());
        $this->assertStringContainsString('data-on:input__debounce.500ms', $response->content());
        $this->assertStringContainsString('>Pending</button>', $response->content());
        $this->assertStringContainsString('id="task-create-errors"', $response->content());
        $this->assertStringContainsString('omephy-priority-slider', $response->content());
        $this->assertStringContainsString('data-ignore-morph', $response->content());
    }

    public function testTasksPageFiltersByQueryParamsWithoutJavaScript(): void
    {
        $pending = $this->app->handle($this->request('GET', '/tasks', query: ['q' => 'weekly', 'status' => 'pending']));
        $this->assertStringContainsString('Prepare the weekly report', $pending->content());

        $completed = $this->app->handle($this->request('GET', '/tasks', query: ['q' => 'weekly', 'status' => 'completed']));
        $this->assertStringNotContainsString('Prepare the weekly report', $completed->content());
        $this->assertStringContainsString('No tasks for this filter', $completed->content());
    }

    public function testSpaNavigationToTasksReturnsPatchFragmentAndTitle(): void
    {
        $response = $this->app->handle($this->request('GET', '/tasks', spa: true));

        $this->assertSame(200, $response->status());
        $this->assertSame('Tasks — Omephy Workspace', rawurldecode($response->headers()['X-Omephy-Title'] ?? ''));

        $output = $this->captureStream($response);
        $this->assertStringContainsString('event: datastar-patch-elements', $output);
        $this->assertStringContainsString('Task board', $output);
        $this->assertStringNotContainsString('<!DOCTYPE html>', $output);
    }

    public function testTaskDetailShowsTaskNotesAndPrioritySlider(): void
    {
        $response = $this->app->handle($this->request('GET', '/tasks/4'));

        $this->assertSame(200, $response->status());
        $this->assertStringContainsString('<title>Task #4 — Omephy Workspace</title>', $response->content());
        $this->assertStringContainsString('Test live filtering with Datastar', $response->content());
        $this->assertStringContainsString('id="task-detail"', $response->content());
        $this->assertStringContainsString('Save changes', $response->content());
        $this->assertStringContainsString('omephy-priority-slider', $response->content());
        $this->assertStringContainsString('value="5"', $response->content());
    }

    public function testTaskDetailNotFoundInFullAndSpaModes(): void
    {
        $full = $this->app->handle($this->request('GET', '/tasks/9999'));
        $this->assertSame(404, $full->status());
        $this->assertStringContainsString('404', $full->content());
        $this->assertStringContainsString('Task not found.', $full->content());

        $spa = $this->app->handle($this->request('GET', '/tasks/9999', spa: true));
        $this->assertSame(404, $spa->status());
        $output = $this->captureStream($spa);
        $this->assertStringContainsString('event: datastar-patch-elements', $output);
        $this->assertStringContainsString('Task not found.', $output);
    }

    public function testSettingsPageShowsPreferences(): void
    {
        $response = $this->app->handle($this->request('GET', '/settings'));

        $this->assertSame(200, $response->status());
        $this->assertStringContainsString('<title>Settings — Omephy Workspace</title>', $response->content());
        $this->assertStringContainsString('Settings & preferences', $response->content());
        $this->assertStringContainsString('Dark theme', $response->content());
    }

    public function testCreateTaskViaPlainPostRedirectsAndPersists(): void
    {
        $response = $this->app->handle($this->request('POST', '/tasks', input: [
            'action' => 'create',
            'title' => 'Tarea sin JavaScript',
            'notes' => 'Nota creada por POST clásico',
            'priority' => '2',
        ]));

        $this->assertSame(303, $response->status());
        $this->assertSame('/tasks', $response->headers()['Location'] ?? null);

        $list = $this->app->handle($this->request('GET', '/tasks'));
        $this->assertStringContainsString('Tarea sin JavaScript', $list->content());
    }

    public function testCreateTaskValidationErrorPreservesInputOnRedirect(): void
    {
        $response = $this->app->handle($this->request('POST', '/tasks', input: [
            'action' => 'create',
            'title' => '   ',
            'notes' => 'borrador que no debe perderse',
            'priority' => '3',
        ]));

        $this->assertSame(303, $response->status());
        $location = (string) ($response->headers()['Location'] ?? '');
        $this->assertStringContainsString('/tasks?', $location);
        $this->assertStringContainsString('error=', $location);

        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);
        $form = $this->app->handle($this->request('GET', '/tasks', query: $query));

        $this->assertStringContainsString('The task title is required.', $form->content());
        $this->assertStringContainsString('borrador que no debe perderse', $form->content());
    }

    public function testFilterEndpointPatchesListAndCounterSignals(): void
    {
        $output = $this->withDatastarSignals('GET', ['q' => 'Datastar', 'filter' => 'pending'], function (): string {
            $response = $this->app->handle($this->request(
                'GET',
                '/api/tasks-filter',
                query: ['datastar' => json_encode(['q' => 'Datastar', 'filter' => 'pending'])],
                headers: ['datastar-request' => 'true'],
            ));
            $this->assertSame(200, $response->status());
            $this->assertSame('text/event-stream', $response->headers()['Content-Type'] ?? null);

            return $this->captureStream($response);
        });

        $this->assertStringContainsString('event: datastar-patch-elements', $output);
        $this->assertStringContainsString('data: selector #task-list', $output);
        $this->assertStringContainsString('Test live filtering with Datastar', $output);
        $this->assertStringNotContainsString('Prepare the weekly report', $output);
        $this->assertStringContainsString('event: datastar-patch-signals', $output);
        $this->assertStringContainsString('"taskShown":1', $output);
        $this->assertStringContainsString('"taskTotal":8', $output);
        $this->assertStringContainsString('"taskPending":5', $output);
    }

    public function testCreateEndpointValidationErrorPatchesOnlyTheErrorBlock(): void
    {
        $output = $this->withDatastarSignals('POST', ['newTitle' => '   ', 'newNotes' => 'x', 'newPriority' => 3], function (): string {
            $response = $this->app->handle($this->request(
                'POST',
                '/api/tasks-create',
                headers: ['datastar-request' => 'true'],
            ));

            return $this->captureStream($response);
        });

        $this->assertStringContainsString('data: selector #task-create-errors', $output);
        $this->assertStringContainsString('The task title is required.', $output);
        $this->assertStringNotContainsString('data: selector #task-list', $output);

        $list = $this->app->handle($this->request('GET', '/tasks'));
        $this->assertStringContainsString('data-signals', $list->content());
        $this->assertStringContainsString('&quot;taskTotal&quot;:8', $list->content());
    }

    public function testCreateEndpointSuccessPatchesListAndResetsTitleSignal(): void
    {
        $output = $this->withDatastarSignals('POST', [
            'newTitle' => 'Tarea creada por SSE',
            'newNotes' => 'Alta vía Datastar',
            'newPriority' => 4,
            'q' => '',
            'filter' => 'all',
        ], function (): string {
            $response = $this->app->handle($this->request(
                'POST',
                '/api/tasks-create',
                headers: ['datastar-request' => 'true'],
            ));

            return $this->captureStream($response);
        });

        $this->assertStringContainsString('data: selector #task-list', $output);
        $this->assertStringContainsString('Tarea creada por SSE', $output);
        $this->assertStringContainsString('"newTitle":""', $output);
        $this->assertStringContainsString('"taskTotal":9', $output);
    }

    public function testToggleEndpointFlipsStatusPatchesCountersAndPersists(): void
    {
        $output = $this->withDatastarSignals('POST', ['q' => '', 'filter' => 'all'], function (): string {
            $response = $this->app->handle($this->request(
                'POST',
                '/api/tasks-toggle/1',
                headers: ['datastar-request' => 'true'],
            ));

            return $this->captureStream($response);
        });

        $this->assertStringContainsString('data: selector #task-list', $output);
        $this->assertStringContainsString('"taskCompleted":4', $output);
        $this->assertStringContainsString('"taskPending":4', $output);

        $detail = $this->app->handle($this->request('GET', '/tasks/1'));
        $this->assertStringContainsString('Completed', $detail->content());
    }

    public function testUpdateEndpointValidationErrorPatchesOnlyTheErrorBlock(): void
    {
        $output = $this->withDatastarSignals('POST', [
            'taskId' => 2,
            'editTitle' => '',
            'editNotes' => 'notas',
            'editStatus' => 'pending',
            'editPriority' => 3,
        ], function (): string {
            $response = $this->app->handle($this->request(
                'POST',
                '/api/tasks-update',
                headers: ['datastar-request' => 'true'],
            ));

            return $this->captureStream($response);
        });

        $this->assertStringContainsString('data: selector #task-detail-errors', $output);
        $this->assertStringContainsString('The task title is required.', $output);
        $this->assertDoesNotMatchRegularExpression('/selector #task-detail\r?\n/', $output);
    }

    public function testUpdateEndpointSuccessPatchesDetailAndSignals(): void
    {
        $output = $this->withDatastarSignals('POST', [
            'taskId' => 2,
            'editTitle' => 'Navegación SPA revisada a fondo',
            'editNotes' => 'Notas actualizadas vía SSE',
            'editStatus' => 'pending',
            'editPriority' => 5,
        ], function (): string {
            $response = $this->app->handle($this->request(
                'POST',
                '/api/tasks-update',
                headers: ['datastar-request' => 'true'],
            ));

            return $this->captureStream($response);
        });

        $this->assertStringContainsString('data: selector #task-detail', $output);
        $this->assertStringContainsString('Navegación SPA revisada a fondo', $output);
        $this->assertStringContainsString('High (5)', $output);
        $this->assertStringContainsString('"editPriority":5', $output);

        $detail = $this->app->handle($this->request('GET', '/tasks/2'));
        $this->assertStringContainsString('Navegación SPA revisada a fondo', $detail->content());
        $this->assertStringContainsString('Notas actualizadas vía SSE', $detail->content());
    }

    // --- Fase 1 (v2): ApiClient BFF ---

    public function testApiValidationErrorsBecomeDatastarSignals(): void
    {
        $calls = [];
        $transport = static function (array $requests) use (&$calls): array {
            $calls = array_merge($calls, $requests);

            return [[
                'status' => 422,
                'headers' => ['content-type' => 'application/json'],
                'body' => (string) json_encode([
                    'message' => 'The given data was invalid.',
                    'errors' => ['title' => ['El título de la tarea es obligatorio.']],
                ]),
                'error' => null,
            ]];
        };
        [$app, $baseDir] = $this->makeApiApp($transport);

        try {
            $response = $app->handle($this->request('POST', '/submit', headers: [
                'datastar-request' => 'true',
                'authorization' => 'Bearer feature-token',
                'cookie' => 'sid=feature',
            ]));
            $this->assertSame(200, $response->status());
            $this->assertSame('text/event-stream', $response->headers()['Content-Type'] ?? null);

            $output = $this->captureStream($response);
        } finally {
            $this->deleteDirectory($baseDir);
        }

        $this->assertStringContainsString('event: datastar-patch-signals', $output);
        // The SDK encodes non-ASCII as \uXXXX in the SSE payload.
        $this->assertStringContainsString('t\u00edtulo de la tarea es obligatorio.', $output);
        $this->assertStringContainsString('"apiValidationErrors":["El t\u00edtulo de la tarea es obligatorio."]', $output);
        $this->assertStringContainsString('"apiFieldErrors":{"title":["El t\u00edtulo de la tarea es obligatorio."]}', $output);

        $this->assertCount(1, $calls);
        $this->assertSame('POST', $calls[0]['method']);
        $this->assertSame('http://external.test/validate', $calls[0]['url']);
        $this->assertSame('Bearer feature-token', $calls[0]['headers']['authorization']);
        $this->assertSame('sid=feature', $calls[0]['headers']['cookie']);
    }

    public function testPageCanRenderDataFromExternalApi(): void
    {
        $calls = [];
        $transport = static function (array $requests) use (&$calls): array {
            $calls = array_merge($calls, $requests);

            return [[
                'status' => 200,
                'headers' => [],
                'body' => (string) json_encode(['name' => 'Ada desde la API externa']),
                'error' => null,
            ]];
        };
        [$app, $baseDir] = $this->makeApiApp($transport);

        try {
            $response = $app->handle($this->request('GET', '/home'));
            $this->assertSame(200, $response->status());
            $this->assertStringContainsString('Ada desde la API externa', $response->content());
        } finally {
            $this->deleteDirectory($baseDir);
        }

        $this->assertSame('http://external.test/ping', $calls[0]['url']);
    }

    // --- plan-streaming-BFF: opt-in Set-Cookie relay ---

    private function cookieTransport(array &$calls): callable
    {
        return static function (array $requests) use (&$calls): array {
            $calls = array_merge($calls, $requests);

            return [[
                'status' => 200,
                'headers' => ['set-cookie' => 'session=abc; HttpOnly; Path=/; SameSite=Lax'],
                'body' => (string) json_encode(['name' => 'Ada desde la API externa']),
                'error' => null,
            ]];
        };
    }

    private function assertNoSetCookieHeader(Response $response): void
    {
        foreach (array_keys($response->headers()) as $name) {
            $this->assertNotSame('set-cookie', strtolower((string) $name), 'API Set-Cookie must not be relayed when disabled.');
        }
    }

    public function testForwardSetCookieEnabledRelaysApiCookieOnFullDocument(): void
    {
        $calls = [];
        [$app, $baseDir] = $this->makeApiApp($this->cookieTransport($calls), forwardSetCookie: true);

        try {
            $response = $app->handle($this->request('GET', '/home'));
            $this->assertSame(200, $response->status());
            $this->assertStringContainsString('Ada desde la API externa', $response->content());
            $this->assertSame(
                'session=abc; HttpOnly; Path=/; SameSite=Lax',
                $response->headers()['Set-Cookie'] ?? null,
            );
        } finally {
            $this->deleteDirectory($baseDir);
        }
    }

    public function testForwardSetCookieEnabledRelaysApiCookieOnSpaPatch(): void
    {
        $calls = [];
        [$app, $baseDir] = $this->makeApiApp($this->cookieTransport($calls), forwardSetCookie: true);

        try {
            $response = $app->handle($this->request('GET', '/home', spa: true));
            $this->assertSame(200, $response->status());
            $this->assertSame(
                'session=abc; HttpOnly; Path=/; SameSite=Lax',
                $response->headers()['Set-Cookie'] ?? null,
            );
            $output = $this->captureStream($response);
            $this->assertStringContainsString('Ada desde la API externa', $output);
        } finally {
            $this->deleteDirectory($baseDir);
        }
    }

    public function testForwardSetCookieDisabledByDefaultDoesNotRelayApiCookie(): void
    {
        $calls = [];
        // Default is opt-in off: makeApiApp() without forwardSetCookie.
        [$app, $baseDir] = $this->makeApiApp($this->cookieTransport($calls));

        try {
            $full = $app->handle($this->request('GET', '/home'));
            $this->assertSame(200, $full->status());
            $this->assertStringContainsString('Ada desde la API externa', $full->content());
            $this->assertNoSetCookieHeader($full);

            $spa = $app->handle($this->request('GET', '/home', spa: true));
            $this->assertSame(200, $spa->status());
            $this->assertNoSetCookieHeader($spa);
        } finally {
            $this->deleteDirectory($baseDir);
        }
    }

    public function testForwardSetCookieRelaysMultipleCookiesAsList(): void
    {
        $calls = [];
        $transport = static function (array $requests) use (&$calls): array {
            $calls = array_merge($calls, $requests);

            return [[
                'status' => 200,
                'headers' => ['set-cookie' => ['a=1; Path=/', 'b=2; HttpOnly; Path=/']],
                'body' => (string) json_encode(['name' => 'Ada desde la API externa']),
                'error' => null,
            ]];
        };
        [$app, $baseDir] = $this->makeApiApp($transport, forwardSetCookie: true);

        try {
            $response = $app->handle($this->request('GET', '/home'));
            $this->assertSame(
                ['a=1; Path=/', 'b=2; HttpOnly; Path=/'],
                $response->headers()['Set-Cookie'] ?? null,
            );
        } finally {
            $this->deleteDirectory($baseDir);
        }
    }

    // --- Fase 2 (v2): methods, catch-all, nested layouts, custom errors ---

    public function testPutAndDeleteResolveExistingRoute(): void
    {
        $put = $this->app->handle($this->request('PUT', '/about'));
        $this->assertSame(200, $put->status());
        $this->assertStringContainsString('About Omephy', $put->content());

        $delete = $this->app->handle($this->request('DELETE', '/about', spa: true));
        $this->assertSame(200, $delete->status());
        $output = $this->captureStream($delete);
        $this->assertStringContainsString('About Omephy', $output);
    }

    public function testCatchAllDocsRouteRendersSlugInsideNestedLayout(): void
    {
        $response = $this->app->handle($this->request('GET', '/docs/guia/instalacion'));

        $this->assertSame(200, $response->status());
        $this->assertStringContainsString('guia/instalacion', $response->content());
        $this->assertStringContainsString('data-docs-layout', $response->content());
    }

    public function testNestedLayoutsWrapPageInsideOuterShell(): void
    {
        [$app, $baseDir] = $this->makeNestedLayoutApp();

        try {
            $response = $app->handle($this->request('GET', '/admin/panel'));
            $this->assertSame(200, $response->status());
            $html = $response->content();

            $shell = strpos($html, 'data-outer-shell');
            $root = strpos($html, 'data-root-layout');
            $admin = strpos($html, 'data-admin-layout');
            $page = strpos($html, 'Panel de administración');

            $this->assertNotFalse($shell);
            $this->assertNotFalse($root);
            $this->assertNotFalse($admin);
            $this->assertNotFalse($page);
            $this->assertTrue($shell < $root && $root < $admin && $admin < $page);
        } finally {
            $this->deleteDirectory($baseDir);
        }
    }

    public function testNestedLayoutsAreIncludedInSpaPatchWithoutOuterShell(): void
    {
        [$app, $baseDir] = $this->makeNestedLayoutApp();

        try {
            $response = $app->handle($this->request('GET', '/admin/panel', spa: true));
            $this->assertSame(200, $response->status());
            $output = $this->captureStream($response);
        } finally {
            $this->deleteDirectory($baseDir);
        }

        $this->assertStringContainsString('data-root-layout', $output);
        $this->assertStringContainsString('data-admin-layout', $output);
        $this->assertStringContainsString('Panel de administración', $output);
        $this->assertStringNotContainsString('data-outer-shell', $output);
        $this->assertStringNotContainsString('<!DOCTYPE html>', $output);
    }

    public function testSetLayoutSelectsOuterLayoutOnFullDocument(): void
    {
        [$app, $baseDir] = $this->makeNestedLayoutApp();

        try {
            $response = $app->handle($this->request('GET', '/plain'));
            $this->assertSame(200, $response->status());
            $this->assertStringContainsString('data-bare-shell', $response->content());
            $this->assertStringNotContainsString('data-outer-shell', $response->content());
        } finally {
            $this->deleteDirectory($baseDir);
        }
    }

    public function testLayoutFileIsNotDirectlyRoutable(): void
    {
        [$app, $baseDir] = $this->makeNestedLayoutApp();

        try {
            $response = $app->handle($this->request('GET', '/_layout'));
            $this->assertSame(404, $response->status());
        } finally {
            $this->deleteDirectory($baseDir);
        }
    }

    public function testAssetManifestResolvesHashedUrlWithFallback(): void
    {
        [$app, $baseDir] = $this->makeNestedLayoutApp();

        try {
            $hashed = $app->handle($this->request('GET', '/admin/panel'));
            $this->assertStringContainsString('href="/assets/site-abc123.css"', $hashed->content());

            $plain = $app->handle($this->request('GET', '/plain'));
            $this->assertStringContainsString('/assets/other.css', $plain->content());
        } finally {
            $this->deleteDirectory($baseDir);
        }
    }

    public function testSpaRedirectHeaderIsPassedThroughFromPageResponse(): void
    {
        [$app, $baseDir] = $this->makeNestedLayoutApp();

        try {
            $response = $app->handle($this->request('POST', '/redirect', spa: true));
            $this->assertSame(200, $response->status());
            $this->assertSame('/admin/panel', $response->headers()['X-Omephy-Redirect'] ?? null);
        } finally {
            $this->deleteDirectory($baseDir);
        }
    }

    public function testCustom404PageIsUsedInFullAndSpaModes(): void
    {
        [$app, $baseDir] = $this->makeCustomErrorApp();

        try {
            $full = $app->handle($this->request('GET', '/missing'));
            $this->assertSame(404, $full->status());
            $this->assertStringContainsString('custom-404-marker', $full->content());
            $this->assertStringContainsString('Page not found.', $full->content());

            $spa = $app->handle($this->request('GET', '/missing', spa: true));
            $this->assertSame(404, $spa->status());
            $this->assertStringContainsString('No encontrado a medida', rawurldecode($spa->headers()['X-Omephy-Title'] ?? ''));
            $output = $this->captureStream($spa);
            $this->assertStringContainsString('custom-404-marker', $output);
            $this->assertStringNotContainsString('<!DOCTYPE html>', $output);
        } finally {
            $this->deleteDirectory($baseDir);
        }
    }

    public function testCustom500PageIsUsedAndHidesExceptionMessage(): void
    {
        [$app, $baseDir] = $this->makeCustomErrorApp();

        try {
            $response = $app->handle($this->request('GET', '/boom'));
            $this->assertSame(500, $response->status());
            $this->assertStringContainsString('custom-500-marker', $response->content());
            $this->assertStringNotContainsString('boom-secret', $response->content());
        } finally {
            $this->deleteDirectory($baseDir);
        }
    }

    public function testBrokenCustomErrorPageFallsBackToDefaultBody(): void
    {
        [$app, $baseDir] = $this->makeCustomErrorApp(broken404: true);

        try {
            $response = $app->handle($this->request('GET', '/missing'));
            $this->assertSame(404, $response->status());
            $this->assertStringContainsString('omephy-error', $response->content());
            $this->assertStringContainsString('404', $response->content());
            $this->assertStringNotContainsString('error-page-secret', $response->content());
        } finally {
            $this->deleteDirectory($baseDir);
        }
    }

    // --- Fase 3 (v2): Streaming SSR (Suspense-like) ---

    public function testStreamingSpaEmitsShellThenResolvedRegionsInOrder(): void
    {
        [$app, $baseDir] = $this->makeStreamingApp();

        try {
            $response = $app->handle($this->request('GET', '/stream', spa: true));
            $this->assertSame(200, $response->status());
            $this->assertSame('text/event-stream', $response->headers()['Content-Type'] ?? null);
            $this->assertSame('Stream', rawurldecode($response->headers()['X-Omephy-Title'] ?? ''));

            $output = $this->captureStream($response);
        } finally {
            $this->deleteDirectory($baseDir);
        }

        $shellPos = strpos($output, 'Shell inmediato');
        $fallbackPos = strpos($output, 'cargando A');
        $resolvedPos = strpos($output, 'A-OK');

        $this->assertNotFalse($shellPos);
        $this->assertNotFalse($fallbackPos);
        $this->assertNotFalse($resolvedPos);
        $this->assertTrue($shellPos < $fallbackPos && $fallbackPos < $resolvedPos);
        $this->assertStringContainsString('data: selector #part-a', $output);
        $this->assertStringContainsString('data: selector #part-b', $output);
        $this->assertStringContainsString('Error al cargar el contenido.', $output);
        $this->assertStringNotContainsString('stream-secret', $output);
    }

    public function testStreamingFullDocumentResolvesDeferredRegionsInline(): void
    {
        [$app, $baseDir] = $this->makeStreamingApp();

        try {
            $response = $app->handle($this->request('GET', '/stream'));
            $this->assertSame(200, $response->status());
            $this->assertStringContainsString('<title>Stream</title>', $response->content());
            $this->assertStringContainsString('A-OK', $response->content());
            $this->assertStringContainsString('Error al cargar el contenido.', $response->content());
            $this->assertStringNotContainsString('cargando A', $response->content());
            $this->assertStringNotContainsString('stream-secret', $response->content());
        } finally {
            $this->deleteDirectory($baseDir);
        }
    }

    public function testStreamingDemoPageResolvesDeferredRegionsOnDirectLoad(): void
    {
        $response = $this->app->handle($this->request('GET', '/streaming'));

        $this->assertSame(200, $response->status());
        $this->assertStringContainsString('Fast block resolved', $response->content());
        $this->assertStringContainsString('Slow block resolved', $response->content());
        $this->assertStringNotContainsString('Resolving block', $response->content());
    }

    public function testDeferredProducersRunInOrderAndFanOutConcurrentlyInsideEachProducer(): void
    {
        $GLOBALS['omephy_defer_order'] = [];
        $batches = [];
        $transport = static function (array $requests) use (&$batches): array {
            $batches[] = array_map(static fn(array $r): string => $r['url'], $requests);

            return array_map(static function (array $r): array {
                $path = (string) parse_url($r['url'], PHP_URL_PATH);
                $headers = [];
                if ($path === '/shell') {
                    $headers['set-cookie'] = 'shell=1; Path=/';
                }
                if ($path === '/a1') {
                    $headers['set-cookie'] = 'producer-a=1; Path=/';
                }

                return [
                    'status' => 200,
                    'headers' => $headers,
                    'body' => (string) json_encode(['label' => strtoupper(ltrim($path, '/'))]),
                    'error' => null,
                ];
            }, $requests);
        };
        [$app, $baseDir] = $this->makeStreamingApiApp($transport);

        try {
            $response = $app->handle($this->request('GET', '/stream', spa: true));
            $this->assertSame(200, $response->status());
            // Streaming frontier: headers go out with the shell, so only
            // the shell-phase cookie is relayed; the producer cookie set
            // mid-stream cannot be added afterwards.
            $this->assertSame('shell=1; Path=/', $response->headers()['Set-Cookie'] ?? null);
            $output = $this->captureStream($response);
        } finally {
            $this->deleteDirectory($baseDir);
        }

        // Producers ran sequentially in registration order...
        $this->assertSame(['a', 'b'], $GLOBALS['omephy_defer_order']);
        unset($GLOBALS['omephy_defer_order']);

        // ...and each producer's concurrent() fan-out was a single
        // transport round-trip (one batch carrying both requests).
        $this->assertSame([
            ['http://external.test/shell'],
            ['http://external.test/a1', 'http://external.test/a2'],
            ['http://external.test/b1', 'http://external.test/b2'],
        ], $batches);

        $this->assertStringContainsString('A:A1+A2', $output);
        $this->assertStringContainsString('B:B1+B2', $output);
        $this->assertTrue(
            strpos($output, 'Shell API inmediato') < strpos($output, 'A:A1+A2')
            && strpos($output, 'A:A1+A2') < strpos($output, 'B:B1+B2'),
        );
    }

    // --- Fase 5 (v2): CSRF/Origin, CSP nonce, debug overlay ---

    public function testMutationWithoutOriginIsRejectedAndNotExecuted(): void
    {
        $response = $this->app->handle($this->request('POST', '/tasks', input: [
            'action' => 'create',
            'title' => 'Tarea bloqueada por CSRF',
            'notes' => '',
            'priority' => '3',
        ], headers: ['origin' => null]));

        $this->assertSame(403, $response->status());
        $this->assertStringContainsString('403', $response->content());
        $this->assertStringContainsString('Request origin not allowed.', $response->content());

        $list = $this->app->handle($this->request('GET', '/tasks'));
        $this->assertStringNotContainsString('Tarea bloqueada por CSRF', $list->content());
    }

    public function testMutationWithCrossOriginIsRejected(): void
    {
        $response = $this->app->handle($this->request('POST', '/tasks', input: [
            'action' => 'create',
            'title' => 'Tarea cross-site',
            'notes' => '',
            'priority' => '3',
        ], headers: ['origin' => 'https://evil.example']));

        $this->assertSame(403, $response->status());
    }

    public function testSpaMutationWithCrossOriginReturns403Patch(): void
    {
        $response = $this->app->handle($this->request(
            'POST',
            '/tasks',
            spa: true,
            headers: ['origin' => 'http://evil.example'],
        ));

        $this->assertSame(403, $response->status());
        $output = $this->captureStream($response);
        $this->assertStringContainsString('event: datastar-patch-elements', $output);
        $this->assertStringContainsString('403', $output);
    }

    public function testMutationWithSecFetchSiteSameOriginIsAllowed(): void
    {
        $response = $this->app->handle($this->request('POST', '/tasks', input: [
            'action' => 'create',
            'title' => 'Tarea por Sec-Fetch-Site',
            'notes' => '',
            'priority' => '3',
        ], headers: ['origin' => null, 'sec-fetch-site' => 'same-origin']));

        $this->assertSame(303, $response->status());
    }

    public function testMutationWithSecFetchSiteCrossSiteIsRejected(): void
    {
        $response = $this->app->handle($this->request('POST', '/tasks', input: [
            'action' => 'create',
            'title' => 'Tarea cross-site fetch',
            'notes' => '',
            'priority' => '3',
        ], headers: ['origin' => null, 'sec-fetch-site' => 'cross-site']));

        $this->assertSame(403, $response->status());
    }

    public function testCsrfProtectionCanBeDisabledInConfig(): void
    {
        [$app, $baseDir] = $this->makeSecurityApp(csrf: false);

        try {
            $response = $app->handle($this->request('POST', '/submit', headers: ['origin' => null]));
            $this->assertSame(200, $response->status());
            $this->assertStringContainsString('ok-mutated', $response->content());
        } finally {
            $this->deleteDirectory($baseDir);
        }
    }

    public function testCspNonceFromConfigIsExposedToLayout(): void
    {
        [$app, $baseDir] = $this->makeSecurityApp(csrf: true, nonce: 'test-nonce-123');

        try {
            $response = $app->handle($this->request('GET', '/submit'));
            $this->assertSame(200, $response->status());
            $this->assertStringContainsString('nonce="test-nonce-123"', $response->content());
        } finally {
            $this->deleteDirectory($baseDir);
        }

        [$app2, $baseDir2] = $this->makeSecurityApp(csrf: true);

        try {
            $response = $app2->handle($this->request('GET', '/submit'));
            $this->assertStringNotContainsString('test-nonce-123', $response->content());
        } finally {
            $this->deleteDirectory($baseDir2);
        }
    }

    public function testDebugErrorOverlayOnlyRenderedInDebugMode(): void
    {
        [$app, $baseDir] = $this->makeThrowingApp(debug: true);

        try {
            $response = $app->handle($this->request('GET', '/boom'));
            $this->assertSame(500, $response->status());
            $this->assertStringContainsString('omephy-error-overlay', $response->content());
            $this->assertStringContainsString('RuntimeException', $response->content());
            $this->assertStringContainsString('boom-secret', $response->content());
        } finally {
            $this->deleteDirectory($baseDir);
        }

        [$app2, $baseDir2] = $this->makeThrowingApp(debug: false);

        try {
            $response = $app2->handle($this->request('GET', '/boom'));
            $this->assertSame(500, $response->status());
            $this->assertStringNotContainsString('omephy-error-overlay', $response->content());
            $this->assertStringNotContainsString('boom-secret', $response->content());
        } finally {
            $this->deleteDirectory($baseDir2);
        }
    }

    /**
     * Throwaway app for security tests (Fase 5): CSRF gate + CSP nonce
     * exposed to the layout via $cspNonce.
     *
     * @return array{Application, string}
     */
    private function makeSecurityApp(bool $csrf, string $nonce = ''): array
    {
        $baseDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR
            . 'omephy-security-' . str_replace('.', '', uniqid('', true));

        foreach (['config', 'pages', 'layouts', 'components'] as $dir) {
            mkdir($baseDir . DIRECTORY_SEPARATOR . $dir, 0777, true);
        }

        $config = [
            'debug' => false,
            'paths' => ['pages' => 'pages', 'layouts' => 'layouts', 'components' => 'components'],
            'security' => ['csrf' => $csrf, 'csp_nonce' => $nonce],
        ];
        $ds = DIRECTORY_SEPARATOR;
        file_put_contents(
            $baseDir . $ds . 'config' . $ds . 'app.php',
            '<?php return ' . var_export($config, true) . ';'
        );
        file_put_contents(
            $baseDir . $ds . 'pages' . $ds . 'submit.php',
            '<h1>ok-mutated</h1>'
        );
        file_put_contents(
            $baseDir . $ds . 'layouts' . $ds . 'app.php',
            '<!DOCTYPE html><html><head><title><?= $e($title) ?></title><script src="/x.js" nonce="<?= $e($cspNonce) ?>"></script></head><body><main id="omephy-page"><?= $slot ?></main></body></html>'
        );

        return [new Application($baseDir), $baseDir];
    }

    /**
     * Throwaway app with a `$defer()` streaming page (Fase 3).
     *
     * @return array{Application, string}
     */
    private function makeStreamingApp(): array
    {
        $baseDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR
            . 'omephy-streaming-' . str_replace('.', '', uniqid('', true));

        foreach (['config', 'pages', 'layouts', 'components'] as $dir) {
            mkdir($baseDir . DIRECTORY_SEPARATOR . $dir, 0777, true);
        }

        $ds = DIRECTORY_SEPARATOR;
        file_put_contents(
            $baseDir . $ds . 'config' . $ds . 'app.php',
            "<?php return ['debug' => false, 'paths' => ['pages' => 'pages', 'layouts' => 'layouts', 'components' => 'components']];"
        );
        file_put_contents(
            $baseDir . $ds . 'pages' . $ds . 'stream.php',
            <<<'PHP'
<?php $setTitle('Stream'); ?>
<h1>Shell inmediato</h1>
<?= $defer('part-a', static fn(): string => '<div id="part-a">A-OK</div>', '<div id="part-a">cargando A</div>') ?>
<?= $defer('part-b', static function (): string { throw new RuntimeException('stream-secret'); }, '<div id="part-b">cargando B</div>') ?>
PHP
        );
        file_put_contents(
            $baseDir . $ds . 'layouts' . $ds . 'app.php',
            '<!DOCTYPE html><html><head><title><?= $e($title) ?></title></head><body><main id="omephy-page"><?= $slot ?></main></body></html>'
        );

        return [new Application($baseDir), $baseDir];
    }

    /**
     * Throwaway streaming app whose shell and `$defer` producers consume
     * an injected ApiClient (plan-streaming-BFF): the shell GETs /shell,
     * each producer fans out with a single concurrent() call.
     *
     * @return array{Application, string}
     */
    private function makeStreamingApiApp(callable $transport): array
    {
        $baseDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR
            . 'omephy-streaming-api-' . str_replace('.', '', uniqid('', true));

        foreach (['config', 'pages', 'layouts', 'components'] as $dir) {
            mkdir($baseDir . DIRECTORY_SEPARATOR . $dir, 0777, true);
        }

        $ds = DIRECTORY_SEPARATOR;
        file_put_contents(
            $baseDir . $ds . 'config' . $ds . 'app.php',
            "<?php return ['debug' => false, 'paths' => ['pages' => 'pages', 'layouts' => 'layouts', 'components' => 'components'], 'api' => ['base_url' => 'http://external.test', 'retry_delay_ms' => 0, 'forward_set_cookie' => true]];"
        );
        file_put_contents(
            $baseDir . $ds . 'pages' . $ds . 'stream.php',
            <<<'PHP'
<?php $setTitle('Stream API'); ?>
<?php $api->get('/shell'); ?>
<h1>Shell API inmediato</h1>
<?= $defer('part-a', static function () use ($api, $e): string {
    $GLOBALS['omephy_defer_order'][] = 'a';
    $r = $api->concurrent([
        'a1' => ['GET', '/a1'],
        'a2' => ['GET', '/a2'],
    ]);

    return '<div id="part-a">A:' . $e($r['a1']->data()['label'] ?? '') . '+' . $e($r['a2']->data()['label'] ?? '') . '</div>';
}, '<div id="part-a">cargando A</div>') ?>
<?= $defer('part-b', static function () use ($api, $e): string {
    $GLOBALS['omephy_defer_order'][] = 'b';
    $r = $api->concurrent([
        'b1' => ['GET', '/b1'],
        'b2' => ['GET', '/b2'],
    ]);

    return '<div id="part-b">B:' . $e($r['b1']->data()['label'] ?? '') . '+' . $e($r['b2']->data()['label'] ?? '') . '</div>';
}, '<div id="part-b">cargando B</div>') ?>
PHP
        );
        file_put_contents(
            $baseDir . $ds . 'layouts' . $ds . 'app.php',
            '<!DOCTYPE html><html><head><title><?= $e($title) ?></title></head><body><main id="omephy-page"><?= $slot ?></main></body></html>'
        );

        $client = new ApiClient('http://external.test', options: ['retry_delay_ms' => 0], transport: $transport);

        return [new Application($baseDir, $client), $baseDir];
    }

    /**
     * Throwaway app with nested `_layout.php` wrappers, an alternative
     * outer shell (`bare`) and a redirect-header page (Fase 2).
     *
     * @return array{Application, string}
     */
    private function makeNestedLayoutApp(): array
    {
        $baseDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR
            . 'omephy-nested-' . str_replace('.', '', uniqid('', true));

        foreach (['config', 'pages/admin', 'layouts', 'components'] as $dir) {
            mkdir($baseDir . DIRECTORY_SEPARATOR . $dir, 0777, true);
        }

        $ds = DIRECTORY_SEPARATOR;
        $manifestPath = $baseDir . $ds . 'manifest.json';
        file_put_contents($manifestPath, (string) json_encode([
            'assets/site.css' => ['file' => 'assets/site-abc123.css', 'css' => []],
        ]));
        file_put_contents(
            $baseDir . $ds . 'config' . $ds . 'app.php',
            "<?php return ['debug' => false, 'paths' => ['pages' => 'pages', 'layouts' => 'layouts', 'components' => 'components'], 'assets' => ['manifest' => " . var_export($manifestPath, true) . "]];"
        );
        file_put_contents(
            $baseDir . $ds . 'pages' . $ds . '_layout.php',
            '<div data-root-layout><?= $slot ?></div>'
        );
        file_put_contents(
            $baseDir . $ds . 'pages' . $ds . 'admin' . $ds . '_layout.php',
            '<section data-admin-layout><?= $slot ?></section>'
        );
        file_put_contents(
            $baseDir . $ds . 'pages' . $ds . 'admin' . $ds . 'panel.php',
            "<?php \$setTitle('Panel'); ?><h1>Panel de administración</h1>"
        );
        file_put_contents(
            $baseDir . $ds . 'pages' . $ds . 'plain.php',
            "<?php \$setLayout('bare'); ?>Página con shell bare <?= \$e(\$asset('assets/other.css')) ?>"
        );
        file_put_contents(
            $baseDir . $ds . 'pages' . $ds . 'redirect.php',
            "<?php return new \\Omephy\\Response('', 200, ['X-Omephy-Redirect' => '/admin/panel']);"
        );
        file_put_contents(
            $baseDir . $ds . 'layouts' . $ds . 'app.php',
            '<!DOCTYPE html><html data-outer-shell><head><title><?= $e($title) ?></title><link rel="stylesheet" href="<?= $e($asset(\'assets/site.css\')) ?>"></head><body><div id="omephy-app"><main id="omephy-page"><?= $slot ?></main></div></body></html>'
        );
        file_put_contents(
            $baseDir . $ds . 'layouts' . $ds . 'bare.php',
            '<!DOCTYPE html><html data-bare-shell><head><title><?= $e($title) ?></title></head><body><main id="omephy-page"><?= $slot ?></main></body></html>'
        );

        return [new Application($baseDir), $baseDir];
    }

    /**
     * Throwaway app with custom pages/404.php and pages/500.php (Fase 2).
     *
     * @return array{Application, string}
     */
    private function makeCustomErrorApp(bool $broken404 = false): array
    {
        $baseDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR
            . 'omephy-custom-error-' . str_replace('.', '', uniqid('', true));

        foreach (['config', 'pages', 'layouts', 'components'] as $dir) {
            mkdir($baseDir . DIRECTORY_SEPARATOR . $dir, 0777, true);
        }

        $ds = DIRECTORY_SEPARATOR;
        file_put_contents(
            $baseDir . $ds . 'config' . $ds . 'app.php',
            "<?php return ['debug' => false, 'paths' => ['pages' => 'pages', 'layouts' => 'layouts', 'components' => 'components']];"
        );
        file_put_contents(
            $baseDir . $ds . 'pages' . $ds . 'boom.php',
            "<?php throw new \\RuntimeException('boom-secret');"
        );
        file_put_contents(
            $baseDir . $ds . 'pages' . $ds . '404.php',
            $broken404
                ? "<?php throw new \\RuntimeException('error-page-secret');"
                : "<?php \$setTitle('No encontrado a medida'); ?><section class=\"custom-404-marker\">Error <?= \$e(\$errorStatus) ?>: <?= \$e(\$errorMessage) ?></section>"
        );
        file_put_contents(
            $baseDir . $ds . 'pages' . $ds . '500.php',
            '<section class="custom-500-marker">Error interno a medida</section>'
        );
        file_put_contents(
            $baseDir . $ds . 'layouts' . $ds . 'app.php',
            '<!DOCTYPE html><html><head><title><?= $e($title) ?></title></head><body><main id="omephy-page"><?= $slot ?></main></body></html>'
        );

        return [new Application($baseDir), $baseDir];
    }

    /**
     * Builds a throwaway app whose pages consume an injected ApiClient
     * (Fase 1): /submit maps an external 422 to Datastar signals, /home
     * renders data fetched from the external API.
     *
     * @return array{Application, string}
     */
    private function makeApiApp(callable $transport, bool $forwardSetCookie = false): array
    {
        $baseDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR
            . 'omephy-api-' . str_replace('.', '', uniqid('', true));

        foreach (['config', 'pages', 'layouts', 'components'] as $dir) {
            mkdir($baseDir . DIRECTORY_SEPARATOR . $dir, 0777, true);
        }

        file_put_contents(
            $baseDir . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'app.php',
            "<?php return ['debug' => false, 'paths' => ['pages' => 'pages', 'layouts' => 'layouts', 'components' => 'components'], 'api' => ['base_url' => 'http://external.test', 'retry_delay_ms' => 0, 'forward_set_cookie' => " . var_export($forwardSetCookie, true) . "]];"
        );
        file_put_contents(
            $baseDir . DIRECTORY_SEPARATOR . 'pages' . DIRECTORY_SEPARATOR . 'submit.php',
            <<<'PHP'
<?php
$response = $api->post('/validate', ['title' => '']);
if ($response->status() === 422) {
    return $datastar->patchSignals($response->validationSignals());
}
return $datastar->patchSignals(['apiOk' => true]);
PHP
        );
        file_put_contents(
            $baseDir . DIRECTORY_SEPARATOR . 'pages' . DIRECTORY_SEPARATOR . 'home.php',
            <<<'PHP'
<?php
$setTitle('Home API');
$data = $api->get('/ping')->data();
?>
<h1><?= $e($data['name'] ?? 'sin datos') ?></h1>
PHP
        );
        file_put_contents(
            $baseDir . DIRECTORY_SEPARATOR . 'layouts' . DIRECTORY_SEPARATOR . 'app.php',
            '<!DOCTYPE html><html><head><title><?= $e($title) ?></title></head><body><main id="omephy-page"><?= $slot ?></main></body></html>'
        );

        $client = new ApiClient('http://external.test', options: ['retry_delay_ms' => 0], transport: $transport);

        return [new Application($baseDir, $client), $baseDir];
    }

    /**
     * Builds a throwaway Omephy app whose page throws and whose layout also
     * throws, so the minimal-HTML fallback in errorResponse() is exercised.
     *
     * @return array{Application, string}
     */
    private function makeBrokenLayoutApp(): array
    {
        $baseDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR
            . 'omephy-broken-layout-' . str_replace('.', '', uniqid('', true));

        foreach (['config', 'pages', 'layouts', 'components'] as $dir) {
            mkdir($baseDir . DIRECTORY_SEPARATOR . $dir, 0777, true);
        }

        file_put_contents(
            $baseDir . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'app.php',
            "<?php return ['debug' => false, 'paths' => ['pages' => 'pages', 'layouts' => 'layouts', 'components' => 'components']];"
        );
        file_put_contents(
            $baseDir . DIRECTORY_SEPARATOR . 'pages' . DIRECTORY_SEPARATOR . 'boom.php',
            "<?php echo 'partial'; throw new \\RuntimeException('boom-secret');"
        );
        file_put_contents(
            $baseDir . DIRECTORY_SEPARATOR . 'layouts' . DIRECTORY_SEPARATOR . 'app.php',
            "<?php throw new \\RuntimeException('layout-secret');"
        );

        return [new Application($baseDir), $baseDir];
    }

    /**
     * Builds a throwaway Omephy app (in a temp dir) whose only page throws,
     * so the 500 path can be characterized without shipping a broken route.
     *
     * @return array{Application, string}
     */
    private function makeThrowingApp(bool $debug = false): array
    {
        $baseDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR
            . 'omephy-500-' . str_replace('.', '', uniqid('', true));

        foreach (['config', 'pages', 'layouts', 'components'] as $dir) {
            mkdir($baseDir . DIRECTORY_SEPARATOR . $dir, 0777, true);
        }

        file_put_contents(
            $baseDir . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'app.php',
            "<?php return ['debug' => " . var_export($debug, true) . ", 'paths' => ['pages' => 'pages', 'layouts' => 'layouts', 'components' => 'components']];"
        );
        file_put_contents(
            $baseDir . DIRECTORY_SEPARATOR . 'pages' . DIRECTORY_SEPARATOR . 'boom.php',
            "<?php echo 'partial'; throw new \\RuntimeException('boom-secret');"
        );
        file_put_contents(
            $baseDir . DIRECTORY_SEPARATOR . 'layouts' . DIRECTORY_SEPARATOR . 'app.php',
            '<!DOCTYPE html><html><head><title><?= $e($title) ?></title></head><body><main id="omephy-page"><?= $slot ?></main></body></html>'
        );

        return [new Application($baseDir), $baseDir];
    }

    private function deleteDirectory(string $dir): void
    {
        $entries = scandir($dir) ?: [];

        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }

            $path = $dir . DIRECTORY_SEPARATOR . $entry;

            if (is_dir($path)) {
                $this->deleteDirectory($path);
            } else {
                unlink($path);
            }
        }

        rmdir($dir);
    }

    /**
     * @param array<string, mixed> $query
     * @param array<string, mixed> $input
     * @param array<string, string> $headers
     */
    private function request(string $method, string $path, bool $spa = false, array $query = [], array $input = [], array $headers = []): Request
    {
        // Fase 5: mutating requests carry a same-origin Origin/Host by
        // default, like a browser. Pass 'origin' => null to omit it.
        $defaults = in_array(strtoupper($method), ['POST', 'PUT', 'PATCH', 'DELETE'], true)
            ? ['origin' => 'http://localhost', 'host' => 'localhost']
            : [];
        $merged = array_merge($defaults, $spa ? ['x-omephy-navigation' => '1'] : [], $headers);

        if (($merged['origin'] ?? null) === null) {
            unset($merged['origin']);
        }
        if (($merged['host'] ?? null) === null) {
            unset($merged['host']);
        }

        return new Request(
            method: $method,
            path: $path,
            basePath: '',
            query: $query,
            input: $input,
            headers: $merged,
        );
    }

    /**
     * Runs $fn with Datastar signals injected as the `datastar` query
     * parameter, mirroring how Datastar sends them on GET requests. The
     * demo endpoints also accept this channel on POST (see demo/Signals).
     *
     * @param array<string, mixed> $signals
     */
    private function withDatastarSignals(string $method, array $signals, callable $fn): mixed
    {
        $previousMethod = $_SERVER['REQUEST_METHOD'] ?? null;
        $previousGet = $_GET;

        $_SERVER['REQUEST_METHOD'] = $method;
        $_GET['datastar'] = json_encode($signals);

        try {
            return $fn();
        } finally {
            if ($previousMethod === null) {
                unset($_SERVER['REQUEST_METHOD']);
            } else {
                $_SERVER['REQUEST_METHOD'] = $previousMethod;
            }
            $_GET = $previousGet;
        }
    }

    /**
     * The Datastar SDK echoes each SSE event and flushes the top output
     * buffer. A sacrificial top buffer absorbs that flush so the captured
     * buffer below it keeps the full stream for assertions.
     */
    private function captureStream(Response $response): string
    {
        $level = ob_get_level();

        ob_start();
        ob_start();

        try {
            $response->send();
            ob_end_clean();

            return (string) ob_get_clean();
        } catch (\Throwable $e) {
            while (ob_get_level() > $level) {
                ob_end_clean();
            }

            throw $e;
        }
    }
}
