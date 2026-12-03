import { test, expect } from '@playwright/test';
import * as Forge from './helpers/forge.js';

// #467. Every rule Forge follows, in plain English, for administrators.
// #528. One topic at a time: the topics are tabs.

const ADMIN_USER = process.env.WP_ADMIN_USER ?? 'admin';
const ADMIN_PASS = process.env.WP_ADMIN_PASS ?? 'admin';
const SECTIONS = [ 'journey', 'triage', 'review', 'blocked', 'back', 'recurring', 'meetings', 'capacity', 'reminders', 'requests', 'people' ];

test('an administrator reads the rules one topic at a time, from tabs', async ({ browser, baseURL }) => {
  const admin = await Forge.signedIn(browser, baseURL, ADMIN_USER, ADMIN_PASS);
  const page = await admin.context.newPage();
  await page.goto('/blueworx-forge/');
  await expect(page.getByTestId('bwx-forge-ready')).toBeVisible({ timeout: 15_000 });

  await page.getByTestId('bwx-screen-settings').click();
  const screen = page.getByTestId('bwx-settings');
  await expect(screen).toBeVisible();
  await page.getByTestId('bwx-settings-tab-rules').click();

  // Every topic is a tab, and the first is open.
  const tabs = page.getByTestId('bwx-rules-tabs');
  for (const id of SECTIONS) {
    await expect(tabs.getByTestId(`bwx-rules-tab-${id}`)).toHaveRole('tab');
  }
  await expect(tabs.getByTestId('bwx-rules-tab-journey')).toHaveAttribute('aria-selected', 'true');
  await expect(page.getByTestId('bwx-rules-journey')).toBeVisible();
  await expect(page.locator('[data-testid^="bwx-rules-"][role="tabpanel"]')).toHaveCount(1);

  // Picking a tab shows only that topic, with rules in it.
  await tabs.getByRole('tab', { name: 'Reminders' }).click();
  await expect(tabs.getByTestId('bwx-rules-tab-reminders')).toHaveAttribute('aria-selected', 'true');
  await expect(page.getByTestId('bwx-rules-reminders')).toBeVisible();
  await expect(page.getByTestId('bwx-rules-journey')).toHaveCount(0);
  expect(await page.getByTestId('bwx-rules-reminders').locator('li').count(), 'reminders has no rules').toBeGreaterThan(0);

  // The keyboard moves along the tabs too.
  await tabs.getByTestId('bwx-rules-tab-reminders').focus();
  await page.keyboard.press('ArrowRight');
  await expect(tabs.getByTestId('bwx-rules-tab-requests')).toBeFocused();
  await expect(page.getByTestId('bwx-rules-requests')).toBeVisible();

  await admin.context.close();
});

test('a link to one topic opens Settings on that tab', async ({ browser, baseURL }) => {
  const admin = await Forge.signedIn(browser, baseURL, ADMIN_USER, ADMIN_PASS);
  const page = await admin.context.newPage();
  await page.goto('/blueworx-forge/#screen=settings&rules=capacity');

  await expect(page.getByTestId('bwx-settings')).toBeVisible({ timeout: 15_000 });
  await expect(page.getByTestId('bwx-settings-tab-rules')).toHaveAttribute('aria-selected', 'true');
  await expect(page.getByTestId('bwx-rules-tab-capacity')).toHaveAttribute('aria-selected', 'true');
  await expect(page.getByTestId('bwx-rules-capacity')).toBeVisible();
  await expect(page.getByTestId('bwx-rules-journey')).toHaveCount(0);

  await admin.context.close();
});

// #529. Settings is a cog, in the menu and on its page, not a scroll.
test('Settings carries a cog icon in the menu and on its header', async ({ browser, baseURL }) => {
  const admin = await Forge.signedIn(browser, baseURL, ADMIN_USER, ADMIN_PASS);
  const page = await admin.context.newPage();
  await page.goto('/blueworx-forge/');
  await expect(page.getByTestId('bwx-forge-ready')).toBeVisible({ timeout: 15_000 });

  const entry = page.getByTestId('bwx-screen-settings');
  await expect(entry.locator('svg.lucide-settings')).toHaveCount(1);

  await entry.click();
  await expect(page.getByTestId('bwx-settings')).toBeVisible();
  await expect(page.locator('.fk-tile svg.lucide-settings')).toHaveCount(1);

  await admin.context.close();
});

test('an administrator checks for updates from Settings, and nobody else can (#603)', async ({ browser, baseURL }) => {
  test.slow();

  const { version } = JSON.parse(await import('node:fs').then((fs) => fs.readFileSync('package.json', 'utf8')));
  const admin = await Forge.signedIn(browser, baseURL, ADMIN_USER, ADMIN_PASS);
  const page = await admin.context.newPage();
  await page.goto('/blueworx-forge/#screen=settings&tab=updates');

  const updates = page.getByTestId('bwx-updates');
  await expect(updates).toBeVisible({ timeout: 30_000 });
  await expect(page.getByTestId('bwx-updates-summary')).toContainText(`Forge ${version} is installed.`, { timeout: 60_000 });

  await page.getByTestId('bwx-updates-check').click();
  await expect(page.getByTestId('bwx-updates-check')).toHaveText('Check for updates', { timeout: 60_000 });
  await expect(page.getByTestId('bwx-updates-summary')).toContainText(`Forge ${version} is installed.`);

  // A branch's version is never behind the latest release, so there is nothing to install.
  const answer = await admin.api.get('/updates');
  expect(answer.installed).toBe(version);
  expect(answer.update_available).toBe(false);
  const install = await admin.api.post('/updates/install', {});
  expect(install.status()).toBe(409);

  // Somebody signed out is refused every route.
  const anon = await browser.newContext({ baseURL });
  for (const [method, path] of [['get', '/updates'], ['post', '/updates/check'], ['post', '/updates/install']]) {
    const refused = await anon.request[method](`/wp-json/blueworx-forge/v1${path}`);
    expect([401, 403], `${method} ${path}`).toContain(refused.status());
  }

  await anon.close();
  await admin.context.close();
});

// Settings is one set of tabs, one section at a time, and the tab is in the address.
test('Settings shows one section at a time and keeps the tab in the address', async ({ browser, baseURL }) => {
  const admin = await Forge.signedIn(browser, baseURL, ADMIN_USER, ADMIN_PASS);
  const page = await admin.context.newPage();
  await page.goto('/blueworx-forge/#screen=settings');
  await expect(page.getByTestId('bwx-settings')).toBeVisible({ timeout: 15_000 });

  const tabs = page.getByTestId('bwx-settings-tabs');
  for (const id of ['connections', 'updates', 'google', 'rules']) {
    await expect(tabs.getByTestId(`bwx-settings-tab-${id}`)).toHaveRole('tab');
  }
  await expect(tabs.getByRole('tab')).toHaveText(['Connections', 'Updates', 'Google Calendar', 'How Forge behaves']);

  // The first tab is open, and only its section is on the page.
  const OPENS = { connections: 'bwx-connections', updates: 'bwx-updates', google: 'bwx-google-settings', rules: 'bwx-rules-tabs' };
  const only = async (id) => {
    await expect(tabs.getByTestId(`bwx-settings-tab-${id}`)).toHaveAttribute('aria-selected', 'true');
    await expect(page.locator('[data-testid^="bwx-settings-panel-"]')).toHaveCount(1);
    await expect(page.getByTestId(`bwx-settings-panel-${id}`)).toBeVisible();
    for (const [other, testId] of Object.entries(OPENS)) {
      await expect(page.getByTestId(testId)).toHaveCount(other === id ? 1 : 0);
    }
  };
  await only('connections');

  for (const id of ['updates', 'google', 'rules', 'connections']) {
    await tabs.getByTestId(`bwx-settings-tab-${id}`).click();
    await only(id);
    // The tab is in the address, so a refresh keeps it.
    await expect.poll(() => page.url()).toContain(`tab=${id}`);
  }

  await tabs.getByTestId('bwx-settings-tab-google').click();
  await page.reload();
  await expect(page.getByTestId('bwx-settings')).toBeVisible({ timeout: 15_000 });
  await only('google');

  // The keyboard moves along the tabs.
  await tabs.getByTestId('bwx-settings-tab-google').focus();
  await page.keyboard.press('ArrowRight');
  await expect(tabs.getByTestId('bwx-settings-tab-rules')).toBeFocused();
  await only('rules');
  await page.keyboard.press('Home');
  await only('connections');

  // Leaving Settings takes the tab out of the address.
  await page.getByTestId('bwx-screen-work').click();
  await expect(page.getByTestId('bwx-settings')).toHaveCount(0);
  expect(page.url()).not.toContain('tab=');

  await admin.context.close();
});

test('a link to one Settings tab opens it', async ({ browser, baseURL }) => {
  const admin = await Forge.signedIn(browser, baseURL, ADMIN_USER, ADMIN_PASS);
  const page = await admin.context.newPage();
  await page.goto('/blueworx-forge/#screen=settings&tab=google');

  await expect(page.getByTestId('bwx-settings')).toBeVisible({ timeout: 15_000 });
  await expect(page.getByTestId('bwx-settings-tab-google')).toHaveAttribute('aria-selected', 'true');
  await expect(page.getByTestId('bwx-google-settings')).toBeVisible();
  await expect(page.getByTestId('bwx-updates')).toHaveCount(0);

  // A tab nobody has heard of opens the first one.
  await page.goto('about:blank');
  await page.goto('/blueworx-forge/#screen=settings&tab=nope');
  await expect(page.getByTestId('bwx-settings-tab-connections')).toHaveAttribute('aria-selected', 'true', { timeout: 15_000 });

  await admin.context.close();
});

// Review fixes for #655.
test('Refresh keeps the Settings tab, and a link pasted into an open Forge tab is honoured', async ({ browser, baseURL }) => {
  const admin = await Forge.signedIn(browser, baseURL, ADMIN_USER, ADMIN_PASS);
  const page = await admin.context.newPage();
  await page.goto('/blueworx-forge/');
  await expect(page.getByTestId('bwx-forge-ready')).toBeVisible({ timeout: 15_000 });
  await page.getByTestId('bwx-screen-settings').click();
  await expect(page.getByTestId('bwx-settings')).toBeVisible();

  // Refresh stays on the tab the person chose, not the one Settings first opened on.
  await page.getByTestId('bwx-settings-tab-google').click();
  await expect(page.getByTestId('bwx-google-settings')).toBeVisible();
  await page.getByTestId('bwx-refresh-all').click();
  await expect(page.getByTestId('bwx-settings-tab-google')).toHaveAttribute('aria-selected', 'true');
  await expect(page.getByTestId('bwx-google-settings')).toBeVisible();

  // A link pasted into this same tab changes only the address, and is still followed.
  await page.evaluate(() => { window.location.hash = '#screen=settings&tab=updates'; });
  await expect(page.getByTestId('bwx-settings-tab-updates')).toHaveAttribute('aria-selected', 'true');
  await expect(page.getByTestId('bwx-updates')).toBeVisible();

  // From another screen too.
  await page.getByTestId('bwx-screen-work').click();
  await expect(page.getByTestId('bwx-settings')).toHaveCount(0);
  await page.evaluate(() => { window.location.hash = '#screen=settings&tab=google'; });
  await expect(page.getByTestId('bwx-settings-tab-google')).toHaveAttribute('aria-selected', 'true');

  // The open panel can be tabbed into from its tab.
  await page.getByTestId('bwx-settings-tab-google').focus();
  await page.keyboard.press('Tab');
  await expect(page.getByTestId('bwx-settings-panel-google')).toBeFocused();

  await admin.context.close();
});

test('a new runner key is still there after switching Settings tabs', async ({ browser, baseURL }) => {
  const admin = await Forge.signedIn(browser, baseURL, ADMIN_USER, ADMIN_PASS);
  await admin.api.del('/runner/key');
  const page = await admin.context.newPage();
  await page.goto('/blueworx-forge/#screen=settings');

  const section = page.getByTestId('bwx-runner-key');
  await expect(section.getByTestId('bwx-runner-key-status')).toContainText('There is no runner key yet.', { timeout: 60_000 });
  await section.getByRole('button', { name: 'Make key' }).click();
  await expect(page.getByTestId('bwx-runner-key-shown')).toBeVisible({ timeout: 60_000 });
  const key = await section.getByLabel('Runner key', { exact: true }).inputValue();

  await page.getByTestId('bwx-settings-tab-updates').click();
  await expect(page.getByTestId('bwx-runner-key')).toHaveCount(0);
  await page.getByTestId('bwx-settings-tab-connections').click();
  await expect(page.getByTestId('bwx-runner-key-shown')).toBeVisible({ timeout: 60_000 });
  await expect(page.getByTestId('bwx-runner-key').getByLabel('Runner key', { exact: true })).toHaveValue(key);

  await admin.api.del('/runner/key');
  await admin.context.close();
});

test('a pasted link keeps a new runner key, a quick tab switch keeps its buttons true, and Back leaves Settings', async ({ browser, baseURL }) => {
  const admin = await Forge.signedIn(browser, baseURL, ADMIN_USER, ADMIN_PASS);
  await admin.api.del('/runner/key');
  const page = await admin.context.newPage();
  await page.goto('/blueworx-forge/#screen=settings');

  const section = page.getByTestId('bwx-runner-key');
  await expect(section.getByTestId('bwx-runner-key-status')).toContainText('There is no runner key yet.', { timeout: 60_000 });

  // Switch away and straight back while the key is still being made.
  await section.getByRole('button', { name: 'Make key' }).click();
  await page.getByTestId('bwx-settings-tab-updates').click();
  await page.getByTestId('bwx-settings-tab-connections').click();
  await expect(page.getByTestId('bwx-runner-key-shown')).toBeVisible({ timeout: 60_000 });
  const key = await page.getByTestId('bwx-runner-key').getByLabel('Runner key', { exact: true }).inputValue();
  await expect(page.getByTestId('bwx-runner-key-status')).not.toContainText('There is no runner key yet.');
  await expect(page.getByTestId('bwx-runner-key-make')).toHaveCount(0);

  // Another Settings link pasted in does not throw the key away.
  await page.evaluate(() => { window.location.hash = '#screen=settings&tab=updates'; });
  await expect(page.getByTestId('bwx-settings-tab-updates')).toHaveAttribute('aria-selected', 'true');
  await page.evaluate(() => { window.location.hash = '#screen=settings&tab=connections'; });
  await expect(page.getByTestId('bwx-settings-tab-connections')).toHaveAttribute('aria-selected', 'true');
  await expect(page.getByTestId('bwx-runner-key').getByLabel('Runner key', { exact: true })).toHaveValue(key);

  await admin.api.del('/runner/key');

  // A link opened from the board, then Back: the board again.
  await page.goto('about:blank');
  await page.goto('/blueworx-forge/');
  await expect(page.getByTestId('bwx-forge-ready')).toBeVisible({ timeout: 15_000 });
  await page.evaluate(() => { window.location.hash = '#screen=settings&tab=google'; });
  await expect(page.getByTestId('bwx-settings')).toBeVisible();
  await page.goBack();
  await expect(page.getByTestId('bwx-settings')).toHaveCount(0);
  await expect(page.getByTestId('bwx-screen-work')).toBeVisible();

  await admin.context.close();
});

test('Connections reads the runner key again on return, and Back leaves Settings even after the menu entry is used', async ({ browser, baseURL }) => {
  const admin = await Forge.signedIn(browser, baseURL, ADMIN_USER, ADMIN_PASS);
  await admin.api.del('/runner/key');
  const page = await admin.context.newPage();
  await page.goto('/blueworx-forge/#screen=settings');
  await expect(page.getByTestId('bwx-runner-key-status')).toContainText('There is no runner key yet.', { timeout: 60_000 });

  // A key made somewhere else (another browser tab) shows when Connections is opened again.
  await page.getByTestId('bwx-settings-tab-updates').click();
  expect((await admin.api.post('/runner/key', {})).ok()).toBe(true);
  await page.getByTestId('bwx-settings-tab-connections').click();
  await expect(page.getByTestId('bwx-runner-key-status')).not.toContainText('There is no runner key yet.', { timeout: 60_000 });
  await expect(page.getByTestId('bwx-runner-key-make')).toHaveCount(0);
  await admin.api.del('/runner/key');

  // A link from the board, the menu's Settings entry, then Back: the board.
  await page.goto('about:blank');
  await page.goto('/blueworx-forge/');
  await expect(page.getByTestId('bwx-forge-ready')).toBeVisible({ timeout: 15_000 });
  await page.evaluate(() => { window.location.hash = '#screen=settings&tab=google'; });
  await expect(page.getByTestId('bwx-settings')).toBeVisible();
  await page.getByTestId('bwx-screen-settings').click();
  await page.goBack();
  await expect(page.getByTestId('bwx-settings')).toHaveCount(0);

  // The spent link is forgotten: Settings from the menu opens its first tab.
  await page.getByTestId('bwx-screen-settings').click();
  await expect(page.getByTestId('bwx-settings-tab-connections')).toHaveAttribute('aria-selected', 'true');

  await admin.context.close();
});

test('the runner key buttons wait for a read, and a key removed elsewhere is no longer offered to copy', async ({ browser, baseURL }) => {
  const admin = await Forge.signedIn(browser, baseURL, ADMIN_USER, ADMIN_PASS);
  await admin.api.del('/runner/key');
  const page = await admin.context.newPage();
  await page.goto('/blueworx-forge/#screen=settings');
  await expect(page.getByTestId('bwx-runner-key-status')).toContainText('There is no runner key yet.', { timeout: 60_000 });
  await page.getByTestId('bwx-runner-key-make').click();
  await expect(page.getByTestId('bwx-runner-key-shown')).toBeVisible({ timeout: 60_000 });

  // Removed in another tab: back on Connections, there is nothing to copy.
  await page.getByTestId('bwx-settings-tab-updates').click();
  await admin.api.del('/runner/key');
  await page.getByTestId('bwx-settings-tab-connections').click();
  await expect(page.getByTestId('bwx-runner-key-status')).toContainText('There is no runner key yet.', { timeout: 60_000 });
  await expect(page.getByTestId('bwx-runner-key-shown')).toHaveCount(0);

  // A slow read: the button stays disabled until the key's state is known.
  // The read is held until the button has been looked at, so the check is
  // made while the read is still under way, not after it has landed.
  await page.getByTestId('bwx-settings-tab-updates').click();
  await admin.api.post('/runner/key', {});
  let release;
  const held = new Promise((resolve) => { release = resolve; });
  let asked;
  const reading = new Promise((resolve) => { asked = resolve; });
  await page.route('**/runner/key*', async (route) => {
    if (route.request().method() === 'GET') {
      asked();
      await held;
    }
    await route.continue();
  });
  await page.getByTestId('bwx-settings-tab-connections').click();
  await reading;
  await expect(page.getByTestId('bwx-runner-key-make')).toBeVisible();
  await expect(page.getByTestId('bwx-runner-key-make')).toBeDisabled();
  release();
  await expect(page.getByTestId('bwx-runner-key-status')).toContainText('Not used yet', { timeout: 60_000 });
  await expect(page.getByTestId('bwx-runner-key-make')).toHaveCount(0);
  await page.unroute('**/runner/key*');

  // A failed read hides the buttons and offers a retry, and the retry clears the error.
  await page.getByTestId('bwx-settings-tab-updates').click();
  await page.route('**/runner/key*', (route) => (route.request().method() === 'GET' ? route.abort() : route.continue()));
  await page.getByTestId('bwx-settings-tab-connections').click();
  await expect(page.getByTestId('bwx-runner-key-notice')).toBeVisible({ timeout: 60_000 });
  await expect(page.getByTestId('bwx-runner-key-replace')).toHaveCount(0);
  await page.unroute('**/runner/key*');
  await page.getByTestId('bwx-runner-key-reread').click();
  await expect(page.getByTestId('bwx-runner-key-status')).toContainText('Not used yet', { timeout: 60_000 });
  await expect(page.getByTestId('bwx-runner-key-notice')).toHaveCount(0);

  await admin.api.del('/runner/key');
  await admin.context.close();
});

test('Make key never replaces a key made in another tab, and only the site\'s own key is offered to copy', async ({ browser, baseURL }) => {
  const admin = await Forge.signedIn(browser, baseURL, ADMIN_USER, ADMIN_PASS);
  await admin.api.del('/runner/key');
  const first = await admin.context.newPage();
  const second = await admin.context.newPage();
  for (const page of [first, second]) {
    await page.goto('/blueworx-forge/#screen=settings');
    await expect(page.getByTestId('bwx-runner-key-status')).toContainText('There is no runner key yet.', { timeout: 60_000 });
  }

  // Both tabs see no key. One makes it; Make key in the other is refused and the key kept.
  await first.getByTestId('bwx-runner-key-make').click();
  await expect(first.getByTestId('bwx-runner-key-shown')).toBeVisible({ timeout: 60_000 });
  const made = (await admin.api.get('/runner/key')).id;
  expect(made).toMatch(/^[0-9a-f]{16}$/);
  await second.getByTestId('bwx-runner-key-make').click();
  await expect(second.getByTestId('bwx-runner-key-notice')).toContainText('It has not been replaced', { timeout: 60_000 });
  await expect(second.getByTestId('bwx-runner-key-status')).not.toContainText('There is no runner key yet.');
  await expect(second.getByTestId('bwx-runner-key-make')).toHaveCount(0);
  await expect(second.getByTestId('bwx-runner-key-shown')).toHaveCount(0);
  expect((await admin.api.get('/runner/key')).id).toBe(made);
  await second.close();

  // A read that fails holds the key back; once a read says it is still the site's, it is offered again.
  const key = await first.getByTestId('bwx-runner-key').getByLabel('Runner key', { exact: true }).inputValue();
  await first.getByTestId('bwx-settings-tab-updates').click();
  await first.route('**/runner/key*', (route) => (route.request().method() === 'GET' ? route.abort() : route.continue()));
  await first.getByTestId('bwx-settings-tab-connections').click();
  await expect(first.getByTestId('bwx-runner-key-notice')).toBeVisible({ timeout: 60_000 });
  await expect(first.getByTestId('bwx-runner-key-shown')).toHaveCount(0);
  await first.unroute('**/runner/key*');
  await first.getByTestId('bwx-runner-key-reread').click();
  await expect(first.getByTestId('bwx-runner-key').getByLabel('Runner key', { exact: true })).toHaveValue(key, { timeout: 60_000 });

  // Replaced in another tab: back on Connections, the old key is not offered.
  await first.getByTestId('bwx-settings-tab-updates').click();
  expect((await admin.api.post('/runner/key', {})).ok()).toBe(true);
  await first.getByTestId('bwx-settings-tab-connections').click();
  await expect(first.getByTestId('bwx-runner-key-replace')).toBeEnabled({ timeout: 60_000 });
  await expect(first.getByTestId('bwx-runner-key-shown')).toHaveCount(0);

  // Removed in another tab while the read fails: still not offered.
  await admin.api.del('/runner/key');
  await first.getByTestId('bwx-settings-tab-updates').click();
  await first.getByTestId('bwx-settings-tab-connections').click();
  await expect(first.getByTestId('bwx-runner-key-status')).toContainText('There is no runner key yet.', { timeout: 60_000 });
  await first.getByTestId('bwx-runner-key-make').click();
  await expect(first.getByTestId('bwx-runner-key-shown')).toBeVisible({ timeout: 60_000 });
  await first.getByTestId('bwx-settings-tab-updates').click();
  await admin.api.del('/runner/key');
  await first.route('**/runner/key*', (route) => (route.request().method() === 'GET' ? route.abort() : route.continue()));
  await first.getByTestId('bwx-settings-tab-connections').click();
  await expect(first.getByTestId('bwx-runner-key-notice')).toBeVisible({ timeout: 60_000 });
  await expect(first.getByTestId('bwx-runner-key-shown')).toHaveCount(0);
  await first.unroute('**/runner/key*');
  await first.getByTestId('bwx-runner-key-reread').click();
  await expect(first.getByTestId('bwx-runner-key-status')).toContainText('There is no runner key yet.', { timeout: 60_000 });
  await expect(first.getByTestId('bwx-runner-key-shown')).toHaveCount(0);

  await admin.api.del('/runner/key');
  await admin.context.close();
});
