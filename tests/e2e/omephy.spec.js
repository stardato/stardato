// @ts-check
const { test, expect } = require('@playwright/test');

// Scenario map (rfc-002.md:163-169 mandatory browser scenarios):
//  1. SPA navigation + history + title + layout node persistence
//  2. Scroll restoration on popstate
//  3. SSE patch of elements + signals (Datastar)
//  4. Web Component state survives a Datastar patch; events up consumed
//  5. No-JS fallback (real URLs, full documents)
//  6. Errors 404/405 in full and SPA modes (500 is covered by PHPUnit:
//     ApplicationTest::testInternalServerError*, without shipping a
//     deliberately broken route in production)
//  7. Reference Demo SPA (plan-build-demoSPA.md): live filtering, create
//     validation/success, toggle, detail edit, priority slider survival,
//     settings theme signal and classic-HTTP task forms without JS.
//  8. Upgrade v2 Fase 2: catch-all + nested docs layout persistence,
//     intercepted GET form, data-omephy-loading and X-Omephy-Redirect;
//     PUT/PATCH/DELETE are accepted methods (405 now only for HEAD).

test.describe('SPA navigation', () => {
  test('navigates without destroying #omephy-app; back/forward restore URL and title', async ({ page }) => {
    await page.goto('/');
    await expect(page).toHaveTitle(/Home/);

    const sameLayoutNode = async () =>
      page.evaluate(() => window.__omephyAppNode === document.getElementById('omephy-app'));

    await page.evaluate(() => {
      window.__omephyAppNode = document.getElementById('omephy-app');
    });
    expect(await sameLayoutNode()).toBe(true);

    await page.getByRole('link', { name: 'About', exact: true }).click();
    await expect(page).toHaveURL(/\/about$/);
    await expect(page).toHaveTitle(/About/);
    await expect(page.getByText('About Omephy')).toBeVisible();
    expect(await sameLayoutNode()).toBe(true);

    await page.goBack();
    await expect(page).toHaveURL(/\/$/);
    await expect(page).toHaveTitle(/Home/);
    expect(await sameLayoutNode()).toBe(true);

    await page.goForward();
    await expect(page).toHaveURL(/\/about$/);
    await expect(page).toHaveTitle(/About/);
    expect(await sameLayoutNode()).toBe(true);
  });

  test('restores scroll position on popstate', async ({ page }) => {
    await page.setViewportSize({ width: 800, height: 350 });
    await page.goto('/');
    await expect(page).toHaveTitle(/Home/);

    await page.evaluate(() => window.scrollTo(0, 600));
    await page.waitForFunction(() => (history.state?.scrollY ?? 0) > 100);

    await page.evaluate(() => document.querySelector('a[href$="/about"]')?.click());
    await expect(page).toHaveURL(/\/about$/);

    await page.goBack();
    await expect(page).toHaveURL(/\/$/);
    await page.waitForFunction(() => window.scrollY > 100);
  });
});

test.describe('Datastar SSE', () => {
  test('server ping patches elements and signals', async ({ page }) => {
    await page.goto('/');

    await page.getByRole('button', { name: /Query the PHP server/ }).click();

    await expect(page.locator('#server-output')).toContainText('SSE response from PHP');
    await expect(page.locator('#server-output')).toContainText('New count:');
    await expect(page.locator('[data-text="$count"]')).toHaveText('1');
  });

  test('web component state survives a Datastar patch and pad-change is consumed', async ({ page }) => {
    await page.goto('/');

    const pad = page.locator('omephy-pad');
    await expect(pad).toBeVisible();

    await pad.evaluate((el) => {
      const input = el.shadowRoot.querySelector('#wc-input');
      input.value = 'hola wc';
      input.dispatchEvent(new Event('input', { bubbles: true }));
      el.shadowRoot.querySelector('#wc-btn').click();
    });

    await expect(page.locator('[data-text="$padNote"]')).toHaveText('hola wc');

    await page.getByRole('button', { name: /Query the PHP server/ }).click();
    await expect(page.locator('#server-output')).toContainText('SSE response from PHP');

    const preserved = await pad.evaluate((el) => ({
      count: el.shadowRoot.querySelector('#wc-count')?.textContent,
      note: el.shadowRoot.querySelector('#wc-input')?.value,
    }));
    expect(preserved.count).toBe('1');
    expect(preserved.note).toBe('hola wc');
    await expect(page.locator('[data-text="$padNote"]')).toHaveText('hola wc');
  });
});

test.describe('Reference Demo SPA (TaskBoard)', () => {
  test('dashboard metrics link to /tasks without destroying the shell', async ({ page }) => {
    await page.goto('/');
    await expect(page.getByText('Recent activity')).toBeVisible();
    await expect(page.getByText('Total tasks')).toBeVisible();

    const bootTime = await page.locator('#layout-boot-time').textContent();
    await page.getByRole('link', { name: 'Open the task board' }).click();
    await expect(page).toHaveURL(/\/tasks$/);
    await expect(page).toHaveTitle(/Tasks/);
    await expect(page.locator('#task-list')).toContainText('Prepare the weekly report');
    expect(await page.locator('#layout-boot-time').textContent()).toBe(bootTime);
  });

  test('live search and status filters patch only the task list', async ({ page }) => {
    await page.goto('/tasks');

    await page.getByPlaceholder('Search tasks…').fill('weekly');
    await expect(page.locator('#task-list')).toContainText('Prepare the weekly report');
    await expect(page.locator('#task-list')).not.toContainText('Fix the About link');
    await expect(page.locator('[data-text="$taskShown"]')).toHaveText('1');

    await page.getByPlaceholder('Search tasks…').fill('');
    await page.getByRole('button', { name: 'Completed', exact: true }).click();
    await expect(page.locator('#task-list')).toContainText('Review SPA navigation');
    await expect(page.locator('#task-list')).not.toContainText('Prepare the weekly report');

    await page.getByRole('button', { name: 'Pending', exact: true }).click();
    await expect(page.locator('#task-list')).toContainText('Prepare the weekly report');
    await expect(page.locator('#task-list')).not.toContainText('Review SPA navigation');
  });

  test('create validation keeps typed input; success patches list and slider survives', async ({ page }) => {
    await page.goto('/tasks');

    // Validation error patches only the error block (SSE), typed notes survive.
    await page.getByPlaceholder('Optional notes').fill('borrador e2e');
    await page.getByRole('button', { name: 'Create task' }).click();
    await expect(page.locator('#task-create-errors')).toContainText('The task title is required.');
    await expect(page.getByPlaceholder('Optional notes')).toHaveValue('borrador e2e');

    // Priority slider: props-down value, events-up, survives a list patch.
    const slider = page.locator('omephy-priority-slider input[type="range"]').first();
    await slider.evaluate((el) => {
      el.value = '4';
      el.dispatchEvent(new Event('input', { bubbles: true }));
    });
    await expect(page.locator('omephy-priority-slider output').first()).toContainText('High (4)');

    await page.getByPlaceholder('Search tasks…').fill('weekly');
    await expect(page.locator('#task-list')).toContainText('Prepare the weekly report');
    await expect(slider).toHaveValue('4');
    await page.getByPlaceholder('Search tasks…').fill('');

    const title = `E2E task ${Date.now()}`;
    await page.getByPlaceholder('Task title').fill(title);
    await page.getByRole('button', { name: 'Create task' }).click();
    await expect(page.locator('#task-list')).toContainText(title);
    await expect(page.getByPlaceholder('Task title')).toHaveValue('');
    await expect(slider).toHaveValue('4');
  });

  test('toggle flips status in place and detail edit updates title, notes and priority', async ({ page }) => {
    await page.goto('/tasks');

    const item = page.locator('.task-item', { hasText: 'Prepare the weekly report' });
    await item.getByRole('button', { name: 'Complete' }).click();
    await expect(item).toContainText('Completed');

    await item.getByRole('link', { name: 'Prepare the weekly report' }).click();
    await expect(page).toHaveURL(/\/tasks\/1$/);
    await expect(page).toHaveTitle(/Task #1/);

    await page.locator('#task-detail textarea').fill('Notes edited in the detail');
    const slider = page.locator('#task-detail omephy-priority-slider input[type="range"]');
    await slider.evaluate((el) => {
      el.value = '5';
      el.dispatchEvent(new Event('input', { bubbles: true }));
    });
    await expect(page.locator('#task-detail omephy-priority-slider output')).toContainText('High (5)');

    await page.getByRole('button', { name: 'Save changes' }).click();
    await expect(page.locator('#task-detail')).toContainText('Priority High (5)');
    await expect(page.locator('#task-detail')).toContainText('Completed');
    await expect(page.locator('#task-detail textarea')).toHaveValue('Notes edited in the detail');
  });

  test('demo flows produce zero console/page errors', async ({ page }) => {
    const errors = [];
    page.on('console', (msg) => {
      if (msg.type() === 'error') errors.push(msg.text());
    });
    page.on('pageerror', (err) => errors.push(err.message));

    await page.goto('/');
    await page.getByRole('button', { name: /Query the PHP server/ }).click();
    await expect(page.locator('#server-output')).toContainText('SSE response from PHP');

    await page.getByRole('link', { name: 'Tasks', exact: true }).click();
    await expect(page).toHaveURL(/\/tasks$/);
    await page.getByPlaceholder('Search tasks…').fill('weekly');
    await expect(page.locator('#task-list')).toContainText('Prepare the weekly report');

    await page.locator('.task-item', { hasText: 'Fix the About link' }).getByRole('link').first().click();
    await expect(page).toHaveURL(/\/tasks\/6$/);
    await expect(page.locator('#task-detail')).toBeVisible();

    expect(errors).toEqual([]);
  });

  test('settings theme signal applies to the persistent document', async ({ page }) => {
    await page.goto('/settings');
    await page.getByRole('button', { name: 'Dark theme' }).click();
    await expect(page.locator('[data-text="$theme"]')).toHaveText('dark');
    await expect(page.locator('html')).toHaveAttribute('data-theme', 'dark');
  });

  test('web component hydrates its initial state from the JSON bridge', async ({ page }) => {
    await page.goto('/');
    const pad = page.locator('omephy-pad');
    const seeded = await pad.evaluate((el) => el.shadowRoot.querySelector('#wc-input')?.value);
    expect(seeded).toBe('Seed note from PHP (JSON)');
  });
});

test.describe('Upgrade v2 Fase 2', () => {
  test('catch-all docs route renders deep slugs inside the nested layout; shell persists', async ({ page }) => {
    await page.goto('/');
    await page.evaluate(() => {
      window.__omephyAppNode = document.getElementById('omephy-app');
    });

    await page.getByRole('link', { name: 'Docs', exact: true }).click();
    await expect(page).toHaveURL(/\/docs\/getting-started$/);
    await expect(page).toHaveTitle(/Docs: getting-started/);
    await expect(page.locator('[data-docs-layout]')).toBeVisible();
    await expect(page.locator('[data-docs-layout]')).toContainText('getting-started');

    await page.getByRole('link', { name: 'API reference' }).click();
    await expect(page).toHaveURL(/\/docs\/api-reference$/);
    await expect(page.locator('[data-docs-layout]')).toContainText('api-reference');

    const sameNode = await page.evaluate(() => window.__omephyAppNode === document.getElementById('omephy-app'));
    expect(sameNode).toBe(true);
  });

  test('deep catch-all URLs load directly as full documents', async ({ page }) => {
    await page.goto('/docs/guia/instalacion/linux');
    await expect(page).toHaveTitle(/Docs: guia\/instalacion\/linux/);
    await expect(page.locator('[data-docs-layout]')).toContainText('guia/instalacion/linux');
    await expect(page.locator('#omephy-app')).toBeVisible();
  });

  test('GET form submission is intercepted as SPA navigation', async ({ page }) => {
    await page.goto('/tasks');
    await page.evaluate(() => {
      window.__omephyAppNode = document.getElementById('omephy-app');
    });

    await page.getByPlaceholder('Search tasks…').fill('weekly');
    await page.getByRole('button', { name: 'Filter', exact: true }).click();

    await expect(page).toHaveURL(/\/tasks\?q=weekly/);
    await expect(page.locator('#task-list')).toContainText('Prepare the weekly report');
    const sameNode = await page.evaluate(() => window.__omephyAppNode === document.getElementById('omephy-app'));
    expect(sameNode).toBe(true);
  });

  test('exposes data-omephy-loading while a navigation fetch is in flight', async ({ page }) => {
    await page.goto('/');
    await page.route('**/about', async (route) => {
      await new Promise((resolve) => setTimeout(resolve, 500));
      await route.continue();
    });

    await page.getByRole('link', { name: 'About', exact: true }).click();
    await expect(page.locator('html')).toHaveAttribute('data-omephy-loading', 'true');
    await expect(page).toHaveURL(/\/about$/);
    await expect(page.locator('html')).not.toHaveAttribute('data-omephy-loading', 'true');
  });

  test('follows X-Omephy-Redirect from a navigation response', async ({ page }) => {
    await page.goto('/');
    await page.route('**/about', async (route) => {
      if (route.request().headers()['x-omephy-navigation'] === '1') {
        await route.fulfill({
          status: 200,
          headers: { 'Content-Type': 'text/event-stream', 'X-Omephy-Redirect': '/products' },
          body: '',
        });
        return;
      }
      await route.continue();
    });

    await page.getByRole('link', { name: 'About', exact: true }).click();
    await expect(page).toHaveURL(/\/products$/);
    await expect(page).toHaveTitle(/Products/);
    await expect(page.getByText('Products (File-Based Routing)')).toBeVisible();
  });
});

test.describe('Upgrade v2 Fase 3', () => {
  test('streaming SSR patches deferred regions progressively without console errors', async ({ page }) => {
    const errors = [];
    page.on('console', (msg) => {
      if (msg.type() === 'error') errors.push(msg.text());
    });
    page.on('pageerror', (err) => errors.push(err.message));

    await page.goto('/');
    // Synthetic click without a preceding hover: a real hover would
    // prefetch (and thus pre-resolve) the whole deferred stream.
    await page.evaluate(() => {
      document.querySelector('a[href$="/streaming"]')?.dispatchEvent(new MouseEvent('click', { bubbles: true, cancelable: true }));
    });

    // Shell arrives immediately with the slow region still pending
    // (producers run sequentially: fast ~300 ms, then slow ~900 ms).
    await expect(page.getByText('Streaming SSR (Suspense-like)')).toBeVisible();
    await expect(page.locator('#stream-slow')).toContainText('Resolving slow block');

    // Regions then patch in progressively over the same SSE stream.
    await expect(page.locator('#stream-fast')).toContainText('Fast block resolved');
    await expect(page.locator('#stream-slow')).toContainText('Slow block resolved');

    expect(errors).toEqual([]);
  });

  test('direct load of the streaming page resolves regions without fallbacks', async ({ page }) => {
    await page.goto('/streaming');
    await expect(page.locator('#stream-fast')).toContainText('Fast block resolved');
    await expect(page.locator('#stream-slow')).toContainText('Slow block resolved');
    await expect(page.locator('body')).not.toContainText('Resolving block');
  });

  test('hover prefetches the link target and click reuses the cache', async ({ page }) => {
    let aboutFetches = 0;
    page.on('request', (req) => {
      if (req.url().endsWith('/about') && req.headers()['x-omephy-navigation']) {
        aboutFetches++;
      }
    });

    await page.goto('/');
    await page.getByRole('link', { name: 'About', exact: true }).hover();
    await expect.poll(() => aboutFetches).toBeGreaterThan(0);

    await page.getByRole('link', { name: 'About', exact: true }).click();
    await expect(page).toHaveURL(/\/about$/);
    await expect(page.getByText('About Omephy')).toBeVisible();
    expect(aboutFetches).toBe(1);
  });

  test('task list and detail share the same view-transition-name', async ({ page }) => {
    await page.goto('/tasks');

    const item = page.locator('.task-item[style="view-transition-name: task-1"]');
    await expect(item).toBeVisible();

    await item.getByRole('link', { name: 'Prepare the weekly report' }).click();
    await expect(page).toHaveURL(/\/tasks\/1$/);
    await expect(page.locator('#task-detail[style="view-transition-name: task-1"]')).toBeVisible();
  });
});

test.describe('Upgrade v2 Fase 5', () => {
  test('mutations without a valid Origin are rejected with 403; same-origin passes', async ({ page }) => {
    const blocked = await page.request.post('/tasks', {
      form: { action: 'create', title: 'Blocked mutation', notes: '', priority: '3' },
      headers: { Origin: 'https://evil.example' },
    });
    expect(blocked.status()).toBe(403);

    const allowed = await page.request.post('/tasks', {
      form: { action: 'create', title: 'Allowed mutation', notes: '', priority: '3' },
      headers: { Origin: 'http://127.0.0.1:8765' },
      maxRedirects: 0,
    });
    expect(allowed.status()).toBe(303);
    expect(allowed.headers()['location']).toContain('/tasks');
  });
});

test.describe('No-JS fallback', () => {
  test.use({ javaScriptEnabled: false });

  test('direct URLs and links work without JavaScript', async ({ page }) => {
    await page.goto('/about');
    await expect(page.getByText('About Omephy')).toBeVisible();

    await page.getByRole('link', { name: 'Products', exact: true }).click();
    await expect(page).toHaveURL(/\/products$/);
    await expect(page.getByText('Products (File-Based Routing)')).toBeVisible();
  });

  test('tasks filtering and creation work as classic HTTP forms', async ({ page }) => {
    const title = `No-JS task ${Date.now()}`;

    // Independent of test order: earlier scenarios complete task #1, so
    // filter by a task that stays pending for the whole run.
    await page.goto('/tasks?q=accessibility&status=pending');
    await expect(page.locator('#task-list')).toContainText('Review board accessibility');
    await expect(page.locator('#task-list')).not.toContainText('Review SPA navigation');

    await page.getByPlaceholder('Task title').fill(title);
    await page.locator('omephy-priority-slider input[type="range"]').evaluate((el) => {
      el.value = '2';
    });
    await page.getByRole('button', { name: 'Create task' }).click();
    await expect(page).toHaveURL(/\/tasks$/);
    await expect(page.locator('#task-list')).toContainText(title);
  });
});

test.describe('Errors', () => {
  test('404 full document and SPA patch', async ({ page }) => {
    const full = await page.goto('/definitely-missing');
    expect(full?.status()).toBe(404);
    await expect(page.locator('body')).toContainText('404');

    const spa = await page.request.get('/definitely-missing', {
      headers: { 'X-Omephy-Navigation': '1' },
    });
    expect(spa.status()).toBe(404);
    expect(spa.headers()['content-type']).toContain('text/event-stream');
    expect(decodeURIComponent(spa.headers()['x-omephy-title'] ?? '')).toContain('Error 404');
    const body = await spa.text();
    expect(body).toContain('event: datastar-patch-elements');
    expect(body).toContain('404');
    expect(body).not.toContain('<!DOCTYPE html>');
  });

  test('405 with Allow header in full and SPA modes', async ({ page }) => {
    const full = await page.request.head('/about');
    expect(full.status()).toBe(405);
    expect(full.headers()['allow']).toBe('GET, POST, PUT, PATCH, DELETE');

    // OPTIONS (not HEAD) so the SSE body is not stripped by HTTP semantics.
    const spa = await page.request.fetch('/about', {
      method: 'OPTIONS',
      headers: { 'X-Omephy-Navigation': '1' },
    });
    expect(spa.status()).toBe(405);
    expect(spa.headers()['allow']).toBe('GET, POST, PUT, PATCH, DELETE');
    expect(decodeURIComponent(spa.headers()['x-omephy-title'] ?? '')).toContain('Error 405');
    expect(await spa.text()).toContain('event: datastar-patch-elements');

    // Fase 2: PUT/PATCH/DELETE are supported methods on existing routes.
    // Fase 5: mutations must carry a same-origin Origin header.
    const put = await page.request.put('/about', {
      headers: { Origin: 'http://127.0.0.1:8765' },
    });
    expect(put.status()).toBe(200);
    const del = await page.request.delete('/about', {
      headers: { 'X-Omephy-Navigation': '1', Origin: 'http://127.0.0.1:8765' },
    });
    expect(del.status()).toBe(200);
    expect(await del.text()).toContain('About Omephy');
  });
});
