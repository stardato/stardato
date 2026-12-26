<?php

declare(strict_types=1);

namespace Omephy;

use Closure;

final class Renderer
{
    /** @var array<string, mixed>|null */
    private ?array $assetManifest = null;

    private bool $manifestLoaded = false;

    public function __construct(
        private readonly string $layoutsDir,
        private readonly string $componentsDir,
        private readonly string $basePath = '',
        private readonly ?string $manifestPath = null,
        private readonly ?string $cspNonce = null,
    ) {}

    /**
     * Executes a page file in an isolated scope and returns its rendered HTML and metadata.
     *
     * @param array<string, mixed> $context
     * @return array{html: string, title: string, layout: ?string, deferred: list<array{id:string,html:string,producer:callable}>, response: ?Response}
     */
    public function renderPage(string $file, array $context = []): array
    {
        $title = 'Omephy App';
        $layout = null;
        $deferred = [];
        $page = (function (string $__file, array $__ctx) use (&$title, &$layout, &$deferred): mixed {
            $request = $__ctx['request'] ?? null;
            $params = $__ctx['params'] ?? [];
            $datastar = $__ctx['datastar'] ?? null;
            $api = $__ctx['api'] ?? null;
            $errorStatus = $__ctx['errorStatus'] ?? null;
            $errorMessage = $__ctx['errorMessage'] ?? null;

            $e = fn(mixed $val): string => $this->escape($val);
            $url = fn(string $path): string => $this->url($path);
            $component = fn(string $name, array $props = [], string|array|Closure $slot = '', array $defaults = []): string => $this->component($name, $props, $slot, $defaults);
            $attrs = fn(array $user = [], array $defaults = []): string => $this->mergeAttributes($user, $defaults);
            $asset = fn(string $path): string => $this->asset($path);
            $assetCss = fn(string $path): string => $this->assetCss($path);
            $importMap = fn(array $map): string => $this->importMap($map);
            $jsonData = fn(string $id, mixed $data): string => $this->jsonData($id, $data);
            $cspNonce = $this->cspNonce ?? '';
            $setTitle = static function (string $newTitle) use (&$title): void {
                $title = $newTitle;
            };
            $setLayout = static function (string $name) use (&$layout): void {
                $layout = $name;
            };
            // Fase 3 Streaming SSR (Suspense-like): $defer() renders a
            // placeholder now and registers a producer that resolves the
            // region later (streamed patch in SPA mode, inline resolve in
            // full documents). The producer must return the replacement
            // fragment rooted at an element with the same id.
            $defer = static function (string $id, callable $producer, string $fallback = '') use (&$deferred): string {
                if (!preg_match('/^[a-zA-Z][a-zA-Z0-9_-]*$/', $id)) {
                    throw new \InvalidArgumentException("Invalid deferred region id: $id");
                }

                $placeholder = $fallback !== ''
                    ? $fallback
                    : '<div id="' . $id . '" data-omephy-deferred>Loading…</div>';

                if (!str_contains($placeholder, 'id="' . $id . '"')) {
                    $placeholder = '<div id="' . $id . '" data-omephy-deferred>' . $placeholder . '</div>';
                }

                $deferred[] = ['id' => $id, 'html' => $placeholder, 'producer' => $producer];

                return $placeholder;
            };
            // Fase 3 shared-element transitions: sanitized
            // `view-transition-name: <name>` style declaration.
            $vtName = static fn(string $name): string => 'view-transition-name: '
                . (string) preg_replace('/[^a-zA-Z0-9_-]/', '-', $name);

            $level = ob_get_level();
            ob_start();
            try {
                $result = require $__file;
                $html = (string) ob_get_clean();
            } finally {
                while (ob_get_level() > $level) {
                    ob_end_clean();
                }
            }

            return $result instanceof Response ? $result : $html;
        })($file, $context);

        if ($page instanceof Response) {
            return ['html' => '', 'title' => $title, 'layout' => $layout, 'deferred' => [], 'response' => $page];
        }

        return ['html' => (string) $page, 'title' => $title, 'layout' => $layout, 'deferred' => $deferred, 'response' => null];
    }

    /**
     * Replaces every deferred placeholder in $html with its producer's
     * fragment (full-document mode, where no stream is available).
     *
     * @param list<array{id:string,html:string,producer:callable}> $deferred
     */
    public function resolveDeferred(string $html, array $deferred): string
    {
        foreach ($deferred as $region) {
            $html = str_replace(
                $region['html'],
                $this->runDeferredProducer($region['producer'], $region['id']),
                $html,
            );
        }

        return $html;
    }

    /**
     * Runs one deferred producer, capturing echo output when it returns
     * nothing. Failures degrade to a generic error region (no leaks).
     */
    public function runDeferredProducer(callable $producer, string $id): string
    {
        $level = ob_get_level();
        ob_start();
        try {
            $result = $producer();
            $echoed = (string) ob_get_clean();
        } catch (\Throwable) {
            while (ob_get_level() > $level) {
                ob_end_clean();
            }

            return $this->deferredErrorHtml($id);
        }

        $fragment = is_string($result) && $result !== '' ? $result : $echoed;

        return $fragment !== '' ? $fragment : $this->deferredErrorHtml($id);
    }

    private function deferredErrorHtml(string $id): string
    {
        return '<div id="' . $id . '" data-omephy-deferred-error>'
            . '<p class="form-error" role="alert">Error al cargar el contenido.</p></div>';
    }

    public function renderLayout(string $layoutName, string $slot, string $title, array $context = []): string
    {
        $file = $this->resolveSafe($this->layoutsDir, $layoutName . '.php');
        if ($file === null) {
            return $slot;
        }

        return $this->renderLayoutFile($file, $slot, $title, $context);
    }

    /**
     * Wraps $slot with `_layout.php` files (Fase 2 nested layouts),
     * innermost first; $files must be outermost-first as returned by
     * Router::layoutChain().
     *
     * @param list<string> $files
     * @param array<string, mixed> $context
     */
    public function renderNestedLayouts(array $files, string $slot, string $title, array $context = []): string
    {
        foreach (array_reverse($files) as $file) {
            $slot = $this->renderLayoutFile($file, $slot, $title, $context);
        }

        return $slot;
    }

    /**
     * @param array<string, mixed> $context
     */
    public function renderLayoutFile(string $file, string $slot, string $title, array $context = []): string
    {
        return (function (string $__file, string $slot, string $title, array $__ctx): string {
            $basePath = $this->basePath;
            $request = $__ctx['request'] ?? null;
            $params = $__ctx['params'] ?? [];
            $e = fn(mixed $val): string => $this->escape($val);
            $url = fn(string $path): string => $this->url($path);
            $component = fn(string $name, array $props = [], string|array|Closure $slot = '', array $defaults = []): string => $this->component($name, $props, $slot, $defaults);
            $attrs = fn(array $user = [], array $defaults = []): string => $this->mergeAttributes($user, $defaults);
            $asset = fn(string $path): string => $this->asset($path);
            $assetCss = fn(string $path): string => $this->assetCss($path);
            $importMap = fn(array $map): string => $this->importMap($map);
            $jsonData = fn(string $id, mixed $data): string => $this->jsonData($id, $data);
            $cspNonce = $this->cspNonce ?? '';
            $vtName = static fn(string $name): string => 'view-transition-name: '
                . (string) preg_replace('/[^a-zA-Z0-9_-]/', '-', $name);

            $level = ob_get_level();
            ob_start();
            try {
                require $__file;
                $html = (string) ob_get_clean();
            } finally {
                while (ob_get_level() > $level) {
                    ob_end_clean();
                }
            }

            return $html;
        })($file, $slot, $title, $context);
    }

    /**
     * Renders a PHP UI component with props and slot in an isolated scope.
     *
     * Fase 4: $slot may be an associative array of named slots
     * (`['header' => ..., 'default' => ...]`); the template receives
     * `$slots` (name => rendered string) plus `$slot` as the default
     * slot content. $defaults are merged under $props; templates can
     * also call `$withDefaults([...])` for component-owned defaults.
     *
     * @param array<string, mixed> $props
     * @param array<string, mixed> $defaults
     */
    public function component(string $name, array $props = [], string|array|Closure $slot = '', array $defaults = []): string
    {
        $file = $this->resolveSafe($this->componentsDir, $name . '.php');
        if ($file === null) {
            throw new HttpException(500, "Component not found: $name");
        }

        $props = array_merge($defaults, $props);

        $slots = [];
        if (is_array($slot)) {
            foreach ($slot as $slotName => $slotValue) {
                if (!preg_match('/^[a-zA-Z][a-zA-Z0-9_-]*$/', (string) $slotName)) {
                    throw new \InvalidArgumentException("Invalid slot name: $slotName");
                }
                $slots[(string) $slotName] = $this->renderSlotContent($slotValue);
            }
            $slotContent = $slots['default'] ?? '';
        } else {
            $slotContent = $this->renderSlotContent($slot);
            $slots = ['default' => $slotContent];
        }

        return (function (string $__file, array $props, string $slot, array $slots): string {
            $e = fn(mixed $val): string => $this->escape($val);
            $url = fn(string $path): string => $this->url($path);
            $component = fn(string $n, array $p = [], string|array|Closure $s = '', array $d = []): string => $this->component($n, $p, $s, $d);
            $attrs = fn(array $user = [], array $defaults = []): string => $this->mergeAttributes($user, $defaults);
            $asset = fn(string $path): string => $this->asset($path);
            $assetCss = fn(string $path): string => $this->assetCss($path);
            $importMap = fn(array $map): string => $this->importMap($map);
            $jsonData = fn(string $id, mixed $data): string => $this->jsonData($id, $data);
            $cspNonce = $this->cspNonce ?? '';
            $withDefaults = static fn(array $componentDefaults): array => array_merge($componentDefaults, $props);
            $vtName = static fn(string $name): string => 'view-transition-name: '
                . (string) preg_replace('/[^a-zA-Z0-9_-]/', '-', $name);

            $level = ob_get_level();
            ob_start();
            try {
                require $__file;
                $html = (string) ob_get_clean();
            } finally {
                while (ob_get_level() > $level) {
                    ob_end_clean();
                }
            }

            return $html;
        })($file, $props, $slotContent, $slots);
    }

    private function renderSlotContent(string|Closure $slot): string
    {
        if (!$slot instanceof Closure) {
            return $slot;
        }

        $level = ob_get_level();
        ob_start();
        try {
            $slot();
            return (string) ob_get_clean();
        } finally {
            while (ob_get_level() > $level) {
                ob_end_clean();
            }
        }
    }

    /**
     * Merges HTML attributes safely (Fase 4): `class` values concatenate,
     * `style` values join with `;`, later sets win otherwise. Event
     * handler attributes (`on*`) and dangerous URL schemes are dropped,
     * names are validated, values are escaped. Boolean `true` renders a
     * bare attribute; `false`/`null`/`''` omit it.
     *
     * @param array<string, mixed> $attrs
     * @param array<string, mixed> $defaults
     */
    public function mergeAttributes(array $attrs, array $defaults = []): string
    {
        $merged = [];

        foreach ([$defaults, $attrs] as $set) {
            foreach ($set as $key => $value) {
                $name = strtolower((string) $key);

                if (!preg_match('/^[a-z][a-z0-9_:.\-]*$/', $name) || str_starts_with($name, 'on')) {
                    continue;
                }

                if (in_array($name, ['href', 'src', 'action'], true)
                    && is_string($value)
                    && preg_match('/^\s*(javascript|vbscript|data\s*:\s*text\/html)/i', $value)) {
                    continue;
                }

                if ($name === 'class' && is_string($value) && trim($value) !== '') {
                    $merged[$name] = trim((string) ($merged[$name] ?? '') . ' ' . trim($value));
                } elseif ($name === 'style' && is_string($value) && trim($value) !== '') {
                    $existing = rtrim(trim((string) ($merged[$name] ?? '')), ';');
                    $merged[$name] = $existing !== '' ? $existing . '; ' . trim($value) : trim($value);
                } else {
                    $merged[$name] = $value;
                }
            }
        }

        $parts = [];
        foreach ($merged as $name => $value) {
            if ($value === false || $value === null || $value === '') {
                continue;
            }
            $parts[] = $value === true
                ? $name
                : $name . '="' . $this->escape((string) $value) . '"';
        }

        return implode(' ', $parts);
    }

    /**
     * PHP <-> Web Components hydration data (Fase 4): a
     * `<script type="application/json">` block whose contents are
     * hex-encoded so payloads cannot break out of the script element.
     * The element reads it via `OmephyProps.read(this)` (see
     * public/assets/omephy-props.js) using `data-props="<id>"`.
     */
    public function jsonData(string $id, mixed $data): string
    {
        $safeId = (string) preg_replace('/[^a-zA-Z0-9_-]/', '-', $id);
        $json = json_encode($data, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP);

        return '<script type="application/json" id="' . $safeId . '"' . $this->nonceAttribute() . '>'
            . ($json === false ? 'null' : $json)
            . '</script>';
    }

    /**
     * ` nonce="..."` when a CSP nonce is configured (Fase 5), else ''.
     * Layouts can also apply it manually via the `$cspNonce` variable.
     */
    public function nonceAttribute(): string
    {
        return $this->cspNonce !== null && $this->cspNonce !== ''
            ? ' nonce="' . $this->escape($this->cspNonce) . '"'
            : '';
    }

    /**
     * Resolves an asset through the Vite manifest when configured
     * (`assets.manifest` in config/app.php), falling back to the plain
     * URL in development. Manifest keys are the paths as passed here,
     * without a leading slash (e.g. `assets/app.css`).
     */
    public function asset(string $path): string
    {
        $entry = $this->manifestEntry($path);
        if ($entry !== null && isset($entry['file']) && is_string($entry['file'])) {
            return $this->url('/' . ltrim($entry['file'], '/'));
        }

        return $this->url($path);
    }

    /**
     * `<link rel="stylesheet">` tags for the CSS files belonging to a
     * manifest entry (empty string when the entry has none).
     */
    public function assetCss(string $path): string
    {
        $entry = $this->manifestEntry($path);
        $css = $entry['css'] ?? null;
        if (!is_array($css)) {
            return '';
        }

        $tags = [];
        foreach ($css as $file) {
            if (is_string($file)) {
                $tags[] = '<link rel="stylesheet" href="' . $this->escape($this->url('/' . ltrim($file, '/'))) . '"' . $this->nonceAttribute() . '>';
            }
        }

        return implode("\n", $tags);
    }

    /**
     * Native Import Map script for bare-specifier module resolution
     * without any build step in production.
     *
     * @param array<string, string> $map Bare specifier => URL/path.
     */
    public function importMap(array $map): string
    {
        $imports = [];
        foreach ($map as $specifier => $target) {
            if (is_string($target) && $target !== '') {
                $imports[(string) $specifier] = $target;
            }
        }

        $json = json_encode(['imports' => $imports], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP);

        return '<script type="importmap"' . $this->nonceAttribute() . '>' . ($json === false ? '{}' : $json) . '</script>';
    }

    /**
     * @return array<string, mixed>|null
     */
    private function manifestEntry(string $path): ?array
    {
        if (!$this->manifestLoaded) {
            $this->manifestLoaded = true;
            $this->assetManifest = [];

            if ($this->manifestPath !== null && is_file($this->manifestPath)) {
                $decoded = json_decode((string) file_get_contents($this->manifestPath), true);
                if (is_array($decoded)) {
                    $this->assetManifest = $decoded;
                }
            }
        }

        $key = ltrim($path, '/');
        $entry = $this->assetManifest[$key] ?? $this->assetManifest[$path] ?? null;

        return is_array($entry) ? $entry : null;
    }

    public function escape(mixed $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    public function url(string $path): string
    {
        return $this->basePath . '/' . ltrim($path, '/');
    }

    private function resolveSafe(string $baseDir, string $relative): ?string
    {
        if (str_contains($relative, '..') || str_contains($relative, "\0")) {
            return null;
        }

        $realBase = realpath($baseDir);
        if ($realBase === false) {
            return null;
        }

        $full = realpath($realBase . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relative));
        if ($full === false || !str_starts_with($full, $realBase . DIRECTORY_SEPARATOR) || !is_file($full)) {
            return null;
        }

        return $full;
    }
}
