// @ts-check
const fs = require('node:fs');
const path = require('node:path');
const { defineConfig } = require('@playwright/test');

// Isolate the demo TaskStore in a throwaway copy of the seed so E2E runs
// never mutate the developer's data/tasks.json (plan-build-demoSPA.md §2).
const demoData = path.join(__dirname, '.demo-tasks.json');
fs.copyFileSync(path.join(__dirname, '..', '..', 'demo', 'tasks.seed.json'), demoData);

module.exports = defineConfig({
  testDir: '.',
  timeout: 30_000,
  use: {
    baseURL: 'http://127.0.0.1:8765',
  },
  webServer: {
    // PHP built-in server with a tests-only router (static files served
    // as-is, clean URLs handled by public/index.php). Dev/test only.
    command: 'php -S 127.0.0.1:8765 -t public tests/e2e/router.php',
    cwd: '../..',
    url: 'http://127.0.0.1:8765/',
    reuseExistingServer: false,
    timeout: 30_000,
    env: {
      OMEPHY_DEMO_DATA: demoData,
    },
  },
});
