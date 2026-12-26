# Plan — Upgrade Omephy a Framework Hypermedia SPA de Última Generación (v2)

**Status:** verified
**Source:** `rfc-002.md` (§2–§4), `rfc-003.md` (§3–§6), `AGENTS.md` (§2–§3)

## Context

Omephy cuenta con un MVP funcional (`v0.1.0`) validado con PHPUnit y Playwright: router basado en archivos (`pages/`), `Renderer` aislado, `DatastarAdapter` oficial, navegación SPA con morphing en `#omephy-page`, `View Transitions` y contrato para Web Components nativos.
Para alcanzar una experiencia de desarrollo (DX) y fluidez equivalentes a React/Next.js —conectándose además como frontend desacoplado contra backends externos (Laravel, Symfony, PHP MVC vanilla, ASP.NET Core)— sin abandonar el paradigma Hypermedia ni violar las fronteras UI-only de `AGENTS.md`, se requiere una evolución por fases.

## Requirements

- **UI-only estricto:** Ninguna fase puede introducir bases de datos, ORMs, modelos de negocio, autenticación propia, ni un segundo motor de reactividad/morphing (solo Datastar + APIs nativas del navegador).
- **Conectividad API agnóstica (BFF):** Capacidad de consumir APIs REST/JSON externas en paralelo, propagar credenciales del cliente (cookies/Bearer) y mapear errores `422` a señales/fragmentos Datastar.
- **DX estilo Next.js:** Layouts anidados/múltiples, métodos HTTP completos (`GET`, `POST`, `PUT`, `PATCH`, `DELETE`), catch-all `[...slug]`, páginas `404`/`500` personalizables, estados de carga e interceptación de `<form>`.
- **Hypermedia de vanguardia:** Streaming SSR/Suspense vía SSE, prefetching (`hover`/Speculation Rules) y transiciones compartidas con View Transitions API.
- **Ergonomía de componentes y assets:** Props con defaults, merge seguro de atributos, *named slots*, patrón estándar PHP ↔ Web Components y soporte opcional de Vite `manifest.json` / Import Maps (sin Node.js en producción).
- **Seguridad y observabilidad:** Protección CSRF/Origin en mutaciones, soporte de nonces CSP y Error Overlay en modo `debug`.

## Out of scope

- Bases de datos, migraciones, ORMs o query builders.
- Gestión de usuarios, login interno o sesiones propias (la auth vive en el backend externo; Omephy solo reenvía contexto HTTP).
- Compiladores de plantillas propietarios (tipo Blade/JSX) o frameworks JS competidores (HTMX, Alpine, React, Vue).
- Requerir Node.js en producción.

## Tasks

### Fase 0 — Prerrequisito de validación
- [x] Completar [`plan-build-demoSPA.md`](../archive-done/plan-build-demoSPA.md) para validar el MVP actual con una app real antes de ampliar `core/`.

### Fase 1 — Capa BFF / Consumo de APIs Externas
- [x] Crear `core/ApiClient.php` ligero (cURL / `curl_multi`) con `baseUrl` configurable en `config/app.php`, timeouts y reintentos idempotentes en `GET`.
- [x] Implementar peticiones concurrentes (`$api->concurrent([...])`) para evitar cascadas secuenciales al componer páginas desde múltiples endpoints (Laravel, Symfony, ASP.NET).
- [x] Añadir propagación controlada de headers de contexto (`Authorization`, `Cookie`, `Accept-Language`) y mapeo estándar de errores `422` hacia señales Datastar (`patchSignals`) o fragmentos HTML.

### Fase 2 — Routing, Layouts y Formularios (DX tipo Next.js)
- [x] Ampliar `core/Router.php` para soportar `PUT`, `PATCH`, `DELETE`, rutas catch-all (`[...slug].php`) y grupos de rutas (`(grupo)/`) sin impacto en la URL.
- [x] Soportar múltiples layouts y layouts anidados (`_layout.php` por directorio + `$setLayout()` en página) preservando shells padre entre subrutas.
- [x] Permitir páginas de error personalizables (`pages/404.php`, `pages/500.php`) con fallback al comportamiento actual de `Application::errorResponse()`.
- [x] Mejorar `public/assets/navigation.js`: interceptación de `<form>` (progressive enhancement), redirecciones SPA vía header `X-Omephy-Redirect` y estado global `data-omephy-loading` durante el `fetch`.

### Fase 3 — Hypermedia de Última Generación (0 ms percibidos)
- [x] Añadir soporte en `DatastarAdapter` / `Renderer` para **Streaming SSR (Suspense-like)**: responder shell inicial inmediato y emitir bloques `datastar-patch-elements` conforme resuelven las APIs externas.
- [x] Añadir prefetching en `navigation.js` (`pointerenter` / `focus` con caché breve en memoria o `data-prefetch`) y compatibilidad con `Speculation Rules API`.
- [x] Documentar y soportar `view-transition-name` dinámicos para transiciones compartidas entre listas y vistas `[id]`.

### Fase 4 — Ergonomía de Componentes y Pipeline de Assets
- [x] Enriquecer `Renderer::component()` con helpers de props por defecto, merge seguro de atributos HTML y *named slots*.
- [x] Estandarizar el puente PHP ↔ Web Components (hidratación JSON segura vía `<script type="application/json">` + sincronización declarativa con señales Datastar).
- [x] Añadir soporte opcional en `Renderer` para resolver assets mediante `manifest.json` de Vite (cache-busting en producción) e Import Maps nativos, sin requerir Node.js en runtime.

### Fase 5 — Seguridad, Resiliencia y DevTools
- [x] Implementar verificación CSRF / `Sec-Fetch-Site` + `Origin` para peticiones de mutación (`POST`, `PUT`, `PATCH`, `DELETE`).
- [x] Soportar nonces CSP opcionales en layouts/scripts emitidos por `Renderer`.
- [x] Crear un Error Overlay limpio para modo `debug => true` y trazas opcionales de latencia de `ApiClient` / eventos SSE en desarrollo.

## Acceptance criteria

- [x] **Fase 1:** Tests PHPUnit demuestran llamadas concurrentes con `ApiClient`, propagación de headers y transformación de un payload `422` externo en respuesta SSE `datastar-patch-signals`.
- [x] **Fase 2:** Tests PHPUnit + Playwright verifican rutas catch-all, métodos `PUT`/`DELETE`, nested layouts persistentes, envío de `<form>` con y sin JS, y redirección SPA (`X-Omephy-Redirect`).
- [x] **Fase 3:** Playwright verifica prefetch en hover y Streaming SSR progresivo con Datastar sin errores en consola.
- [x] **Fase 4:** Tests PHPUnit verifican *named slots*, merge seguro de atributos y resolución de `manifest.json` de Vite.
- [x] **Fase 5:** Tests PHPUnit verifican rechazo de mutaciones sin origen/CSRF válido y renderizado seguro del Error Overlay solo cuando `debug === true`.

## Verification evidence

- Command: `vendor/bin/phpunit` y `npx playwright test` (en `tests/e2e`)
- Tests: `tests/Unit/*`, `tests/Feature/ApplicationTest.php`, `tests/e2e/omephy.spec.js`
- Result:
  - **Fase 1 (2026-12-24):** `vendor\bin\phpunit` → **OK (71 tests, 271 assertions)**. Nuevos: `tests/Unit/ApiClientTest.php` (16 casos con transport fake inyectable: GET/POST, propagación allowlist de headers, override por petición, `concurrent()` indexado en un solo round-trip, reintentos solo-GET con agotamiento a `status 0`, timeouts al transport, rechazo de URLs absolutas/sin base, env `OMEPHY_API_BASE_URL` sobre config, parseo 422 Laravel/ASP.NET y `validationSignals()`) y 2 casos Feature en `ApplicationTest` (422 externo → SSE `datastar-patch-signals`; página que renderiza datos de la API externa). Smoke manual del transport real `curl_multi` contra fixture local no bloqueante: 2×600 ms en paralelo en **0,66 s**, headers propagados y 422 mapeado (el built-in server de PHP en Windows es monohilo y serializa; verificado aparte).
  - Decisiones Fase 1: fallo de red = `ApiResponse` con `status() === 0` (sin excepción); propagación de contexto solo de ida (browser → API); `base_url` por env con fallback a config; `ApiResponse` como clase separada en `core/`; `ext-curl` declarado en `composer.json`.
  - **Fase 2 (2026-12-24):** `vendor\bin\phpunit` → **OK (90 tests, 323 assertions)** y `npx playwright test` → **19 passed**. Router: métodos `PUT/PATCH/DELETE` (405 solo HEAD/OPTIONS, `Allow` actualizado), catch-all `[...slug].php` (menor prioridad que estático/`[param]`), grupos `(grupo)/` transparentes y cadena de layouts en `resolve()['layouts']`; `_layout`/`404`/`500` no son rutas directas. Renderer/Application: layouts anidados `_layout.php` aplicados dentro de `#omephy-page` en ambos modos (el shell externo persiste en SPA), `$setLayout()` solo en documento completo, y páginas de error personalizables `pages/404.php`/`pages/500.php` con fallback al cuerpo por defecto (status preservado). `navigation.js`: interceptación de `<form>` GET/POST (se omiten forms con `data-on:submit*` de Datastar), `X-Omephy-Redirect` y atributo global `data-omephy-loading` en `<html>` durante el fetch. Demo: sección `/docs` con catch-all real + `_layout.php` anidado.
  - **Fase 3 (2026-12-24):** `vendor\bin\phpunit` → **OK (96 tests, 353 assertions)** y `npx playwright test` → **23 passed**. Streaming SSR: helper `$defer(id, producer, fallback)` en `Renderer` (placeholders registrados; errores de productor degradan a región de error genérica sin filtrar mensajes); en navegación SPA `Application` emite el shell con fallbacks y parchea cada región vía SSE al resolverse (productores secuenciales en orden de registro), y en documento completo se resuelven en línea (`resolveDeferred`). `navigation.js` consume el stream de forma incremental (`reader.read()` + split por bloques SSE, primer bloque dentro de View Transition) en lugar de bufferizar la respuesta. Prefetch: hover/focus con caché en memoria de 30 s (reutilizada por `navigate()`), `data-prefetch`/`data-no-prefetch`, respeto a `saveData` e inyección de Speculation Rules (`moderate`). Transiciones compartidas: helper `$vtName()` (saneado) aplicado en lista de tareas (`task-<id>`) y detalle; documentado en README. Demo: página `/streaming` con regiones diferidas de ~300/~900 ms (en el test E2E el click se despacha sin hover previo, porque el hover prefetchea y pre-resuelve el stream).
  - **Fase 4 (2026-12-24):** `vendor\bin\phpunit` → **OK (104 tests, 378 assertions)** y `npx playwright test` → **24 passed**. Componentes: slot asociativo como slots nombrados (`$slots` + `$slot` default, nombres validados), defaults por parámetro `$defaults` y helper `$withDefaults()` en plantilla, y `$attrs()`/`mergeAttributes()` seguro (concatena `class`/`style`, escapa valores, booleanos correctos, descarta `on*` y esquemas peligrosos). Puente WC: `$jsonData(id, data)` emite `<script type="application/json">` con codificación HEX (sin breakout) y `public/assets/omephy-props.js` expone `OmephyProps.read(el)`; el pad de la home se hidrata desde PHP (verificado E2E) y el slider sincroniza señal→atributo vía `data-attr:value` (props down) además de sus eventos (events up). Assets: manifest de Vite opcional (`assets.manifest` en config, claves = rutas sin `/` inicial) resuelto por `$asset()`/`$assetCss()` con fallback dev, e `$importMap()` nativo; Node no se requiere en runtime.
  - **Fase 5 (2026-12-24):** `vendor\bin\phpunit` → **OK (117 tests, 414 assertions)** y `npx playwright test` → **25 passed**. Seguridad: gate CSRF sin sesiones en `Application` para `POST/PUT/PATCH/DELETE` (Origin/Referer same-origin, allowlist `security.allowed_origins`, o `Sec-Fetch-Site` same-origin/same-site; desactivable con `security.csrf => false`), con host/scheme capturados en `Request::fromGlobals()`; nonces CSP opcionales (`security.csp_nonce`: fijo o aleatorio por petición) aplicados a los scripts/estilos emitidos por `Renderer` y expuestos como `$cspNonce` en layouts; Error Overlay solo con `debug => true` (clase/mensaje/punto de throw y traza acotada sin valores de argumentos, escapado, con precedencia sobre la página 500 personalizada); trazas opcionales: `ApiResponse::elapsedMs()` + `error_log` por petición con `api.trace`, y eventos SSE registrados por `DatastarAdapter` cuando hay debug. **Con esto el plan v2 (Fases 1–5) queda completo y verificado.**
