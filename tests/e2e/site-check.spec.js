import { test, expect } from '@playwright/test';
import { signedIn } from './helpers/forge.js';
import { signIn } from '../helpers/sign-in.js';
import { installCloudwaysStub, removeCloudwaysStub, cloudwaysSays, server } from './helpers/cloudways.js';

// #629. Forge visits each client site's address on a schedule. A site that
// times out or answers with a 5xx is flagged on the Servers page while its
// server still shows as running, and the flag clears once the site loads
// again. The sites are answered by the stand-in in
// tests/support/cloudways-stub.php; the scheduled job is fired through its
// test route.
const ADMIN_USER = process.env.WP_ADMIN_USER ?? 'admin';
const ADMIN_PASS = process.env.WP_ADMIN_PASS ?? 'admin';
const RUN = `${Date.now()}${Math.floor(Math.random() * 1e4)}`;
const TOKEN = `good-${RUN}-site`;
const FIRE = '/wp-json/bwx-forge-test/v1/site-check';

const HOSTS = { loads: `loads-${RUN}.test`, slow: `slow-${RUN}.test`, broken: `broken-${RUN}.test` };

test.describe.configure({ mode: 'serial' });

/** Opens the Servers screen afresh: the app reads its hash once, as it loads. */
async function openServers(page) {
  await page.goto('about:blank');
  await page.goto('/blueworx-forge/#screen=servers');
}

let admin;
const siteIds = {};

/** What each client site's address answers: 'ok', 'timeout' or a status. */
async function sitesSay(answers) {
  await cloudwaysSays(admin.api.request, { site_answers: answers });
}

/** Fires a job, as WordPress cron would: the scheduled round, or the one-off look after Check now. */
async function visitSites(job = 'round') {
  const answer = await admin.api.request.post(`${FIRE}?job=${job}`);
  expect(answer.ok()).toBe(true);
}

/** Presses Check now, then fires the one-off job it has set going, as WordPress cron would. */
async function pressCheckNow(page) {
  const asked = page.waitForResponse((answer) => answer.url().includes('check=now'));
  await page.getByTestId('bwx-servers-check').click();
  expect((await asked).ok()).toBe(true);
  await visitSites('now');
}

/** The app as a site with plain permalinks has it: the REST route rides in a query. */
async function plainPermalinks(page) {
  await page.addInitScript(() => {
    let data;

    Object.defineProperty(window, 'bwxForgeData', {
      configurable: true,
      get: () => data,
      set: (value) => {
        data = { ...value, restUrl: `${window.location.origin}/?rest_route=/blueworx-forge/v1` };
      },
    });
  });
}

test.beforeAll(async ({ browser, baseURL }) => {
  test.setTimeout(600000);
  installCloudwaysStub();

  admin = await signedIn(browser, baseURL, ADMIN_USER, ADMIN_PASS);
  await admin.api.del('/connections/cloudways');

  const client = (await (await admin.api.post('/clients', { display_name: `Sitecheck ${RUN}`, timezone: 'Europe/London' })).json()).client;

  for (const [key, host] of Object.entries(HOSTS)) {
    const made = await admin.api.post(`/clients/${client.id}/sites`, { name: `Site ${key} ${RUN}`, url: `https://www.${host}/` });
    siteIds[key] = (await made.json()).site.id;
  }

  await sitesSay({ [HOSTS.loads]: 'ok', [HOSTS.slow]: 'timeout', [HOSTS.broken]: '503' });
  await cloudwaysSays(admin.api.request, {
    down: false,
    servers: [server(`run${RUN}`, `Running ${RUN}`, 'running', [{ id: '1', label: 'Slow live', cname: HOSTS.slow }])],
  });
  expect((await admin.api.post('/connections/cloudways', { token: TOKEN })).ok()).toBe(true);
});

test.afterAll(async () => {
  await admin?.api.del('/connections/cloudways');
  await admin?.context.close();
  removeCloudwaysStub();
});

test('a site that times out or returns a 5xx is flagged while its server is running, and one that loads is not', async ({ page }) => {
  test.slow();

  await visitSites();

  await signIn(page, ADMIN_USER, ADMIN_PASS);
  await openServers(page);

  const running = page.getByTestId('bwx-server').filter({ hasText: `Running ${RUN}` });
  await expect(running).toHaveAttribute('data-state', 'running', { timeout: 60000 });
  await expect(running.getByTestId('bwx-app-site-down')).toContainText('Timed out');

  const down = page.getByTestId('bwx-sites-down');
  await expect(down.locator(`[data-site="${siteIds.slow}"]`)).toContainText('Timed out');
  await expect(down.locator(`[data-site="${siteIds.broken}"]`)).toContainText('Error 503');
  await expect(down.locator(`[data-site="${siteIds.loads}"]`)).toHaveCount(0);
});

test('the flag clears when the site loads again, on Check now and on the next scheduled visit', async ({ page }) => {
  test.slow();

  // The broken site comes back; Check now looks again at what was flagged.
  await sitesSay({ [HOSTS.loads]: 'ok', [HOSTS.slow]: 'timeout', [HOSTS.broken]: 'ok' });

  await signIn(page, ADMIN_USER, ADMIN_PASS);
  await openServers(page);
  await expect(page.getByTestId('bwx-site-down').filter({ hasText: `Site broken ${RUN}` })).toBeVisible({ timeout: 60000 });

  await pressCheckNow(page);
  await expect(page.getByTestId('bwx-site-down').filter({ hasText: `Site broken ${RUN}` })).toHaveCount(0, { timeout: 60000 });
  await expect(page.locator(`[data-site="${siteIds.slow}"]`)).toContainText('Timed out');

  // The slow one comes back; the scheduled visit clears it.
  await sitesSay({ [HOSTS.loads]: 'ok', [HOSTS.slow]: 'ok', [HOSTS.broken]: 'ok' });
  await visitSites();
  await openServers(page);

  const running = page.getByTestId('bwx-server').filter({ hasText: `Running ${RUN}` });
  await expect(running).toHaveAttribute('data-state', 'running', { timeout: 60000 });
  await expect(running.getByTestId('bwx-app-site-down')).toHaveCount(0);
  await expect(page.locator(`[data-site="${siteIds.slow}"]`)).toHaveCount(0);
});

test('without Cloudways, flagged sites are still listed and Check now still clears them', async ({ page }) => {
  test.slow();

  await admin.api.del('/connections/cloudways');
  await sitesSay({ [HOSTS.loads]: 'ok', [HOSTS.slow]: 'ok', [HOSTS.broken]: '500' });
  await visitSites();

  await signIn(page, ADMIN_USER, ADMIN_PASS);
  await openServers(page);
  await expect(page.getByText('Cloudways is not connected')).toBeVisible({ timeout: 60000 });
  await expect(page.locator(`[data-site="${siteIds.broken}"]`)).toContainText('Error 500');

  await sitesSay({ [HOSTS.loads]: 'ok', [HOSTS.slow]: 'ok', [HOSTS.broken]: 'ok' });
  await pressCheckNow(page);
  await expect(page.locator(`[data-site="${siteIds.broken}"]`)).toHaveCount(0, { timeout: 60000 });
});

test('Check now works on a site with plain permalinks', async ({ page }) => {
  test.slow();

  await sitesSay({ [HOSTS.loads]: 'ok', [HOSTS.slow]: 'ok', [HOSTS.broken]: '503' });
  await visitSites();

  await plainPermalinks(page);
  await signIn(page, ADMIN_USER, ADMIN_PASS);
  await openServers(page);
  await expect(page.locator(`[data-site="${siteIds.broken}"]`)).toContainText('Error 503', { timeout: 60000 });

  await sitesSay({ [HOSTS.loads]: 'ok', [HOSTS.slow]: 'ok', [HOSTS.broken]: 'ok' });
  await pressCheckNow(page);
  await expect(page.locator(`[data-site="${siteIds.broken}"]`)).toHaveCount(0, { timeout: 60000 });
});

test('a Check now that fails after it was given up on does not stop the screen waiting for the sites', async ({ page }) => {
  test.slow();

  // The server's answers, held and let go by the test.
  const flagged = { client_site_id: `cst_late${RUN}`, site_name: `Late ${RUN}`, url: 'https://late.test/', loads: false, detail: 'Error 503', since: 1, checked_at: 1 };
  const answer = (sites) => ({ connected: false, sites, checking: 0 < sites.length, queue_failed: false, checked_at: 0, error: '', servers: [] });
  let reads = answer([flagged]);
  let failCheck;
  const checkHeld = new Promise((resolve) => { failCheck = resolve; });
  let releaseRead = null;
  let readHeld = null;

  await page.route(/\/blueworx-forge\/v1\/servers/, async (route) => {
    if (route.request().url().includes('check=now')) {
      await checkHeld;
      return route.fulfill({ status: 500, json: { code: 'broken', message: 'The check broke.' } });
    }

    const held = readHeld;
    const said = reads;
    if (held) await held;

    return route.fulfill({ json: said });
  });

  await signIn(page, ADMIN_USER, ADMIN_PASS);
  await page.clock.install();
  await openServers(page);

  const site = page.locator(`[data-site="${flagged.client_site_id}"]`);
  const button = page.getByTestId('bwx-servers-check');
  await expect(site).toContainText('Error 503', { timeout: 60000 });

  // Another check has been waited on for too long, so Check now can be pressed.
  await page.clock.fastForward(180_000);
  await expect(button).toBeEnabled();

  // Check now hangs, and is given up on.
  await button.click();
  await page.clock.fastForward(30_000);
  await expect(page.getByText('The servers are taking too long to answer.')).toBeVisible();

  // The screen reads again while the sites are being looked at; that read is out when Check now fails.
  readHeld = new Promise((resolve) => { releaseRead = resolve; });
  let polled = false;
  page.on('request', (request) => {
    if (/\/servers(?!.*check=now)/.test(request.url())) polled = true;
  });
  await expect(async () => {
    await page.clock.fastForward(3_000);
    expect(polled).toBe(true);
  }).toPass();

  failCheck();
  await expect(page.getByText('The check broke.')).toBeVisible();

  // The read lands, still waiting; a later one finds the site loading again.
  readHeld = null;
  reads = answer([]);
  releaseRead();
  await expect(async () => {
    await page.clock.fastForward(3_000);
    await expect(site).toHaveCount(0, { timeout: 1000 });
  }).toPass();
});
