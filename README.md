# Omephy

> **A Hypermedia-first UI framework for building next-generation Single Page Applications (SPAs) with PHP 8.3+, Datastar, native browser APIs, and native Web Components.**

[![PHP 8.3+](https://img.shields.io/badge/PHP-8.3%2B-777BB4?logo=php&logoColor=white)](https://www.php.net/)
[![Datastar](https://img.shields.io/badge/Hypermedia-Datastar-4F46E5)](https://data-star.dev/)
[![Packagist Version](https://img.shields.io/packagist/v/joelpaginasweb/omephy)](https://packagist.org/packages/joelpaginasweb/omephy)
[![License: MIT](https://img.shields.io/badge/License-MIT-green.svg)](LICENSE)
[![Status](https://img.shields.io/badge/status-v0.2.0-blue)](.agents/specs/tasks.md)


> **Status:** `v0.2.0` (post-`plan-upgrade-v2`, verified). Minimal core, Datastar SSE integration, SPA morphing navigation, Web Component isolation, BFF `ApiClient`, nested layouts, Streaming SSR, prefetch, CSRF/CSP guards, debug overlay, and PHPUnit + Playwright suites are verified. Ready for contributor feedback and production pilot projects.

⚠️ Development Status (Early Alpha — Not Production-Ready)
Omephy is currently under active development and has not been released for production use. While the core architecture (v0.2.0) is functional and verified with automated tests, the repository is currently structured as an all-in-one monolithic demo.  To install this version, consult the Quick Start section.

---

## Why Omephy?

Modern SPA development often forces teams into heavy client-side stacks—Virtual DOM reconciliation, JSON-to-HTML hydration, client-side routers, state libraries, and mandatory Node.js build pipelines.

**Omephy** takes a different path, returning to the **Hypermedia paradigm**:
- **The server renders HTML**; the browser updates only what changed.
- **React/Next.js-like developer experience** (file-based routing, persistent layouts, reusable components with props & slots, instant SPA navigation, reactive UI) without React, Virtual DOM, or Node.js in production.
- **Frontend / UI-only by design:** Omephy is **not** a full-stack backend framework. It has no ORM, no database layer, no authentication system, and no generic middleware pipeline. Your pages consume data from any PHP library (Laravel, Symfony, vanilla PHP) or any external API (ASP.NET Core, Go, Rust, Node)—just like React consumes an API.

---

## Architecture & Minimal Stack

**Golden Rule:** Datastar is the **only** mandatory browser library. Everything else relies on native web standards or minimal, transparent PHP code.

| Layer | Technology | Responsibility |
|---|---|---|
| **Server UI Engine** | PHP 8.3+ & [`starfederation/datastar-php`](https://github.com/starfederation/datastar-php) | File-based UI routing (`pages/`), persistent & nested layouts (`layouts/`), isolated PHP components (`components/`), SSE responses (`datastar-patch-elements`, `datastar-patch-signals`), and BFF outbound HTTP client (`ApiClient`) for external APIs. |
| **Browser Hypermedia Engine** | [Datastar](https://data-star.dev/) | Declarative requests (`@get`, `@post`), reactive signals (`data-signals`), SSE streams, and DOM morphing. |
| **SPA Navigation** | Vanilla JS (`public/assets/navigation.js`) | Link and `<form>` interception, `History API` (`pushState` / `popstate`), scroll restoration, `AbortController`, optional `View Transitions API`, global `data-omephy-loading` state and server-driven `X-Omephy-Redirect`. |
| **60 FPS Complex Controls** | Native Web Components | Isolated Custom Elements (`CustomEvent`, optional Shadow DOM) used **only on demand** (editors, canvas, charts, drag-and-drop), protected from morphing via `data-ignore-morph`. |
| **Styling & Bundling** | Modern CSS + optional Vite | Native CSS / Tailwind v4. Vite is strictly optional; **Node.js is never required in production**. |

### Three Server Response Modes
1. **Full Document:** Direct URL load, refresh, or JS disabled → complete HTML wrapped in `layouts/app.php`.
2. **SPA Navigation (`X-Omephy-Navigation: 1`):** Streams `datastar-patch-elements` targeting `#omephy-page` + `X-Omephy-Title`, keeping the `#omephy-app` persistent shell intact.
3. **Datastar Interaction:** Returns SSE (`datastar-patch-elements` / `datastar-patch-signals`) via `DatastarAdapter`.

### Routing, layouts & error pages (v2)

- **Methods:** `GET`, `POST`, `PUT`, `PATCH`, `DELETE` (others → `405` with `Allow`).
- **Catch-all:** `[...slug].php` captures the remaining path (`$params['slug']`), lower priority than static/`[param]` segments (see the demo at `/docs/...`).
- **Route groups:** `(group)/` directories organize pages without consuming a URL segment.
- **Nested layouts:** `_layout.php` files from `pages/` down to the page's directory wrap the page inside the shell; `$setLayout('name')` picks another outer shell from `layouts/` on full documents.
- **Custom error pages:** optional `pages/404.php` / `pages/500.php` (receive `$errorStatus` / `$errorMessage`), with the built-in fallback when absent or broken.

### Streaming SSR, prefetch & shared transitions (v2)

- **Streaming SSR (Suspense-like):** `$defer('id', fn() => ..., $fallback)` renders a placeholder immediately; on SPA navigation the shell patches first and each region patches over SSE as its producer resolves (see `/streaming`). On full-document loads regions resolve inline. Producer failures degrade to a generic error region. Producers run **sequentially in registration order** (PHP has no event loop in `core/`); to parallelize independent calls, fan out *inside* each producer with `$api->concurrent([...])` — one transport round-trip per producer, without delaying the already-streamed shell.
- **Prefetch:** `navigation.js` prefetches internal links on hover/focus (`data-prefetch` for eager links, `data-no-prefetch` to opt out) into a 30 s in-memory cache, and injects Speculation Rules (`moderate` eagerness) for Chromium.
- **Shared-element transitions:** `$vtName('task-1')` emits a sanitized `view-transition-name` (see task list → detail in the demo), animated by the existing View Transitions wrapper.

### Component ergonomics, WC bridge & assets (v2)

- **Named slots:** pass an associative array as the slot argument (`['header' => ..., 'default' => ...]`); templates read `$slots['header']` and `$slot`.
- **Prop defaults:** via the `$defaults` argument of `$component(...)` or `$withDefaults([...])` inside the template.
- **Safe attribute merging:** `$attrs($user, $defaults)` concatenates `class`/`style`, escapes values, renders booleans correctly and drops `on*` handlers and dangerous URL schemes.
- **PHP ↔ Web Components bridge:** `$jsonData('id', $data)` emits a breakout-safe `<script type="application/json">`; the element reads it with `window.OmephyProps.read(this)` (state *down*), emits `CustomEvent`s consumed by Datastar signals (events *up*), and receives signal-driven updates via `data-attr:*` + `attributeChangedCallback`.
- **Assets:** optional Vite `manifest.json` via `config/app.php` (`assets.manifest`) resolved by `$asset()` / `$assetCss()` with dev fallback; `$importMap([...])` emits native Import Maps. No Node.js required at runtime.

### Security & observability (v2)

- **CSRF/Origin guard:** mutating requests (`POST`/`PUT`/`PATCH`/`DELETE`) must carry a same-origin `Origin` (or `Referer` fallback), an allowlisted origin (`security.allowed_origins`), or `Sec-Fetch-Site: same-origin|same-site`; otherwise `403`. Disable only for machine-to-machine callers via `security.csrf => false`. (Sessionless by design: Omephy owns no sessions or auth.)
- **Set-Cookie forwarding (opt-in):** `ApiClient` forwards browser context headers (`Authorization`, `Cookie`, `Accept-Language` by default) to the API, and collects `Set-Cookie` values from the API's final responses (`ApiResponse::headers()` / `setCookies()`). By default they are **not** relayed to the browser. Enable the relay with `api.forward_set_cookie => true` in `config/app.php` only when Omephy acts as a cookie-based auth proxy for an external backend: cookies then reach the browser verbatim (separate headers, `HttpOnly`/`Secure`/`SameSite` preserved, never interpreted — Omephy owns no sessions) on full documents and SPA patches, including error responses. Values carrying CR/LF are dropped. For most setups, prefer Bearer tokens or auth calls directly from the browser to the API.
- **CSP nonces:** set `security.csp_nonce` (fixed string, or `true` for a random per-request value). `Renderer`-emitted scripts/styles (`$jsonData`, `$importMap`, `$assetCss`) carry it automatically; layouts can apply `$cspNonce` to their own tags.
- **Debug overlay:** with `debug => true`, unhandled `500`s render a clean overlay (exception class/message, throw point, bounded trace without argument values) instead of the generic page — only in debug mode.
- **Traces:** `ApiClient` measures `elapsedMs()` per response and can `error_log` timings (`api.trace => true`); with `debug => true`, SSE patch events are logged as `[omephy-sse] ...`.

---

## Quick Start

### Requirements
- **PHP 8.3+**
- **Composer 2.x**

### Installation & Local Run

Create a new Omephy project via Composer:

```bash
composer create-project joelpaginasweb/omephy my-app
cd my-app
```

*(For framework contributors cloning the repository directly: `git clone https://github.com/joelpaginasweb/omephy.git && cd omephy && composer install`)*


Run with PHP's built-in server:

```bash
php -S localhost:8000 -t public
```

Then open `http://localhost:8000` in your browser.

*(If using **WAMP / Apache**, make sure `mod_rewrite` is enabled—`public/.htaccess` handles clean URL routing automatically, including subdirectory setups.)*

### Run Automated Tests

```bash
vendor/bin/phpunit
```
*(Windows: `vendor\bin\phpunit`)*

Browser E2E tests (Playwright, dev-only — Node is never required in production):

```bash
cd tests/e2e
npm install
npx playwright install chromium
npm test
```

---

## Reference Demo SPA (TaskBoard)

A realistic workspace built only with PHP, Datastar, native browser APIs and one native Web Component — no framework additions in `core/`:

| Route | What it demonstrates |
|---|---|
| `/` | Dashboard: live counts from the demo store, recent activity, quick access (plus the original SSE/Web Component demos) |
| `/tasks` | Live search (`data-bind` + `data-on:input__debounce.500ms`) and status filters patched via SSE (`datastar-patch-elements`/`datastar-patch-signals`), hypermedia create form with server validation, priority slider Web Component |
| `/tasks/[id]` | Dynamic detail route: edit title/notes/status/priority with the same slider island (`data-ignore-morph`, *props down, events up*) |
| `/settings` | Local preference signal applied to the persistent `#omephy-app` shell |

Demo data lives outside the core in [`demo/`](demo/TaskStore.php): `demo/tasks.seed.json` is copied to the gitignored `data/tasks.json` on first use (delete it to reseed). Tests isolate the store with the `STARDATO_DEMO_DATA` env var. With JavaScript disabled, filtering and form submission keep working as classic HTTP requests (Post/Redirect/Get).

Total client JavaScript: **≈49 KB raw / ≈18.5 KB gzip** (Datastar bundle + `navigation.js` + two small Web Components), zero Node.js in production.

---

## Project Structure

```text
omephy/
├── core/               # Minimal PHP UI core (9 focused classes)
│   ├── Application.php
│   ├── Router.php
│   ├── Request.php
│   ├── Response.php
│   ├── Renderer.php
│   ├── DatastarAdapter.php
│   ├── HttpException.php
│   ├── ApiClient.php        # BFF outbound HTTP client (curl_multi, concurrent)
│   └── ApiResponse.php      # Value object for API responses (incl. validation signals)
├── pages/              # File-based UI routes (index.php dashboard, tasks/, settings.php, products/[id].php, api/* endpoints, docs/[...slug].php, streaming.php)
├── layouts/            # Persistent HTML shells (app.php with #omephy-app shell & #omephy-page)
├── components/         # Reusable PHP UI components (props + slots, incl. tasks/task-list.php, tasks/task-detail.php, tasks/priority-slider.php)
├── demo/               # Reference Demo SPA only: JSON TaskStore + seed (outside core/, not framework code)
├── public/             # Web root (index.php, .htaccess, assets/navigation.js, assets/omephy-*.js)
├── config/             # Minimal UI configuration (app.php)
├── tests/              # PHPUnit Unit & Feature suites; Playwright E2E in tests/e2e/
└── .agents/            # Agent knowledge base: rfcs/ (specs), specs/ (plans & tasks), archive-done/ (completed & verified)
```

---

## How It Works

A page in `pages/index.php` combines PHP components, Datastar reactive signals, and an isolated native Web Component:

```php
<?php $setTitle('Inicio — Omephy SPA'); ?>

<div data-signals="{ count: 0 }">
    <p>Contador: <strong data-text="$count"></strong></p>
    <button data-on:click="$count++">+1 Local</button>
    <button data-on:click="@get('<?= $e($url('/api/server-ping')) ?>')">
        Ping PHP Server (SSE)
    </button>
    <div id="server-output">Waiting for server...</div>
</div>

<!-- Stateful 60 FPS Web Component protected from DOM morphing ("Props down, events up") -->
<div data-signals="{ padNote: '' }" data-on:pad-change="$padNote = evt.detail.note">
    <omephy-pad data-ignore-morph label="Estado local 60 FPS"></omephy-pad>
    <strong data-text="$padNote"></strong>
</div>
```

And `pages/api/server-ping.php` streams DOM & signal patches using the official Datastar PHP SDK:

```php
<?php
$signals = $datastar->readSignals();
$next = (int) ($signals['count'] ?? 0) + 1;
$time = date('H:i:s');

return $datastar->sse(static function ($sse) use ($next, $time): void {
    $sse->patchElements("<div id=\"server-output\">PHP SSE at <strong>$time</strong> · count: <strong>$next</strong></div>");
    $sse->patchSignals(['count' => $next]);
});
```

---

## Consuming External APIs (BFF)

Pages act as a thin BFF over any external REST/JSON backend (Laravel, Symfony, ASP.NET Core, …) through `$api`, exposed by the renderer next to `$datastar`. Configure `api.base_url` in `config/app.php` (or the `STARDATO_API_BASE_URL` env var); Omephy itself still owns no database, auth or business logic.

```php
<?php $setTitle('Productos — Omephy SPA'); ?>

<?php $results = $api->concurrent([
    'user'     => ['GET', '/me'],
    'products' => ['GET', '/products', null, ['query' => ['page' => 1]]],
]); ?>

<h1><?= $e($results['products']->data()['title'] ?? 'Productos') ?></h1>
```

- Concurrent calls run through a single `curl_multi` round-trip; plain `$api->get/post/put/patch/delete()` work as expected.
- Context headers (`Authorization`, `Cookie`, `Accept-Language`) are forwarded from the current request — allowlist configurable via `api.forward_headers`.
- Idempotent `GET`s retry on transport errors/502/503/504 (configurable); mutations never retry. Network failures return `ApiResponse` with `status() === 0` instead of throwing.
- External `422` payloads (Laravel/ASP.NET shapes) map to Datastar signals: `return $datastar->patchSignals($response->validationSignals());`
- `Set-Cookie` from the API is **not** forwarded to the browser by default. Enable the relay with `api.forward_set_cookie => true` when Omephy proxies cookie auth from an external backend; `ApiResponse::headers()` always exposes what the API sent, and `ApiClient::collectedSetCookies()` gathers the final values per request.

---
### Known limitations & frontiers (see `.agents/archive-done/plan-streaming-BFF.md`)

- **Streaming `$defer` runs producers sequentially** within a single shell, in registration order. PHP has no Fibers/event-loop in `core()`; to keep independent API calls parallel, fan out inside each producer with `$api->concurrent([...])` (a single transport round-trip per producer).
- **BFF `Set-Cookie` relay is opt-in (`api.forward_set_cookie`, default off)** and, in streaming SPA mode, covers shell-phase API calls only: response headers are sent with the shell before deferred producers run, so cookies set by producers mid-stream cannot be relayed (on full-document loads producers resolve inline first, so their cookies are relayed when the opt-in is on).

---

## Contributing

We welcome contributors who share a passion for **Hypermedia, clean PHP, and web standards over bloat**.

**AI-Assisted Development: This project was architected, implemented, and tested using an AI-assisted agentic workflow under human direction, review, and verification (see AGENTS.md and .agents/).**

Before making changes, please read:
1. [`AGENTS.md`](AGENTS.md) — Core rules, strict boundaries (what Omephy is and is not), and coding conventions.
2. [`.agents/rfcs/rfc-001.md`](.agents/rfcs/rfc-001.md), [`.agents/rfcs/rfc-002.md`](.agents/rfcs/rfc-002.md), [`.agents/rfcs/rfc-003.md`](.agents/rfcs/rfc-003.md) — Vision, technical contracts, and MVP specification.



### Pull Requests
1. Fork the repository and create a branch for your change.
2. Run the tests with `vendor/bin/phpunit`.
3. Open a Pull Request describing what changed and why.

---

## License

Released under the [MIT License](LICENSE).
