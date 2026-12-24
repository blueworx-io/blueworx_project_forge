import { test, expect } from '@playwright/test';
import { signIn } from '../helpers/sign-in.js';
import { signedIn, makePerson } from './helpers/forge.js';
import { installSureCartStub, removeSureCartStub, setSubscriptionNames, removeSubscriptionNames, STUB_TOKEN } from './helpers/surecart.js';

// Each subscription's name ("comsquash.club"), asked of the BlueWorx site
// plugin through the blueworx_subscription_name filter: shown on the
// Subscriptions list beside the product, and written into the title of a new
// renewal reminder. With nothing answering, everything reads as it did.

const RUN_ID = `${Date.now()}-${Math.floor(Math.random() * 1e6)}`;
const ADMIN_USER = process.env.WP_ADMIN_USER || 'admin';
const ADMIN_PASS = process.env.WP_ADMIN_PASS || 'admin';
const SCREEN = '/wp-admin/admin.php?page=blueworx-forge-connections';

test.describe.configure({ mode: 'serial' });

test.beforeAll(() => installSureCartStub());
test.afterAll(() => {
  removeSubscriptionNames();
  removeSureCartStub();
});

async function connectAndRefresh(page, checker, name) {
  await signIn(page, ADMIN_USER, ADMIN_PASS);
  await page.goto(SCREEN);
  const add = page.locator('form[data-bwx-add-store]');
  await add.locator('input[name="name"]').fill(name);
  await add.locator('input[name="token"]').fill(STUB_TOKEN);
  await add.locator('select[name="primary_user_id"]').selectOption(checker.id);
  await add.locator('input[type="submit"]').click();
  await expect(page.locator('[data-bwx-result="added"]')).toBeVisible();

  const store = page.locator('[data-bwx-store]', { hasText: name });
  await store.locator('[data-bwx-action="refresh"]').click();
  await expect(page.locator('[data-bwx-result="refreshed"]')).toBeVisible();

  return store;
}

async function acmeRow(admin, name) {
  const listing = await admin.api.get('/subscriptions');
  const connection = listing.connections.find((one) => one.name === name);

  return listing.subscriptions.find((one) => one.connection_id === connection?.id && 'Acme Ltd' === one.customer_name);
}

test('a named subscription shows its name on the list and in a new reminder', async ({ browser, baseURL, page }) => {
  test.slow();

  setSubscriptionNames({ sub_01: 'comsquash.club' });

  const admin = await signedIn(browser, baseURL, ADMIN_USER, ADMIN_PASS);
  const sites = await admin.api.get('/client-sites');
  const studio = sites.sites.find((one) => one.studio);
  const checker = await makePerson(admin.api, studio.client_id, 'staff', 'namer');
  const storeName = `Named Store ${RUN_ID}`;

  const store = await connectAndRefresh(page, checker, storeName);

  // The list says which website it is, next to the product.
  await page.goto('/blueworx-forge/');
  await page.getByTestId('bwx-screen-subscriptions').click();
  await expect(page.getByTestId('bwx-subscriptions')).toBeVisible({ timeout: 30_000 });
  const row = page.locator('[data-testid="bwx-subs-table"] tr', { hasText: 'Acme Ltd' }).filter({ hasText: storeName });
  await expect(row).toContainText('Care Plan');
  await expect(row.getByTestId('bwx-subs-name')).toHaveText('comsquash.club');

  // A subscription nobody named stays as it was.
  const other = page.locator('[data-testid="bwx-subs-table"] tr', { hasText: 'Jo Bloggs' }).filter({ hasText: storeName });
  await expect(other).toBeVisible();
  await expect(other.getByTestId('bwx-subs-name')).toHaveCount(0);

  // The new reminder carries the name in its title.
  const ran = await admin.api.post('/recurring/run', {});
  expect(ran.status()).toBe(200);

  await expect.poll(async () => (await acmeRow(admin, storeName))?.reminder ?? null, { timeout: 60_000 }).not.toBeNull();

  const named = await acmeRow(admin, storeName);
  expect(named.name).toBe('comsquash.club');
  const work = await admin.api.get(`/work-items?client_site_id=${studio.id}`);
  const reminder = work.items.find((one) => one.id === named.reminder.work_item_id);
  expect(reminder.title).toBe('Subscription Renewal: Acme Ltd - comsquash.club - (£120.00)');

  await page.goto(SCREEN);
  page.once('dialog', (dialog) => dialog.accept());
  await store.locator('[data-bwx-action="remove"]').click();
  await expect(page.locator('[data-bwx-result="removed"]')).toBeVisible();

  await admin.context.close();
});

test('with nothing answering, the list and the reminder read as they always did', async ({ browser, baseURL, page }) => {
  test.slow();

  // The plugin that names subscriptions is not there.
  setSubscriptionNames(null);

  const admin = await signedIn(browser, baseURL, ADMIN_USER, ADMIN_PASS);
  const sites = await admin.api.get('/client-sites');
  const studio = sites.sites.find((one) => one.studio);
  const checker = await makePerson(admin.api, studio.client_id, 'staff', 'unnamer');
  const storeName = `Unnamed Store ${RUN_ID}`;

  const store = await connectAndRefresh(page, checker, storeName);

  await page.goto('/blueworx-forge/');
  await page.getByTestId('bwx-screen-subscriptions').click();
  await expect(page.getByTestId('bwx-subscriptions')).toBeVisible({ timeout: 30_000 });
  const row = page.locator('[data-testid="bwx-subs-table"] tr', { hasText: 'Acme Ltd' }).filter({ hasText: storeName });
  await expect(row).toContainText('Care Plan');
  await expect(row.getByTestId('bwx-subs-name')).toHaveCount(0);

  const ran = await admin.api.post('/recurring/run', {});
  expect(ran.status()).toBe(200);

  await expect.poll(async () => (await acmeRow(admin, storeName))?.reminder ?? null, { timeout: 60_000 }).not.toBeNull();

  const plain = await acmeRow(admin, storeName);
  expect(plain.name).toBe('');
  const work = await admin.api.get(`/work-items?client_site_id=${studio.id}`);
  const reminder = work.items.find((one) => one.id === plain.reminder.work_item_id);
  expect(reminder.title).toBe('Subscription Renewal: Acme Ltd - (£120.00)');

  await page.goto(SCREEN);
  page.once('dialog', (dialog) => dialog.accept());
  await store.locator('[data-bwx-action="remove"]').click();
  await expect(page.locator('[data-bwx-result="removed"]')).toBeVisible();

  await admin.context.close();
});
