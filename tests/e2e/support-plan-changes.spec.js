import { test, expect } from '@playwright/test';
import { signIn } from '../helpers/sign-in.js';
import { signedIn, makePerson, makeSite, PASSWORD } from './helpers/forge.js';
import { installSureCartStub, removeSureCartStub, setSureCartSubscriptions, STUB_TOKEN } from './helpers/surecart.js';

// #687. A client moves plan in SureCart and Forge follows: the year's hours
// are re-worked from the day SureCart applied it, with a ledger line and a
// history line saying why, and the six-month minimum term holds a cancel back.
// Nothing is approved by anybody; the sync does it all.

const RUN_ID = `${Date.now()}-${Math.floor(Math.random() * 1e6)}`;
const ADMIN_USER = process.env.WP_ADMIN_USER || 'admin';
const ADMIN_PASS = process.env.WP_ADMIN_PASS || 'admin';
const SCREEN = '/wp-admin/admin.php?page=blueworx-forge-connections';
const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];

test.describe.configure({ mode: 'serial' });

test.beforeAll(() => installSureCartStub());
test.afterAll(() => removeSureCartStub());

/** YYYY-MM-DD, UTC. */
function iso(date) {
  return date.toISOString().slice(0, 10);
}

/** A date some whole months before today, the day clamped to the month's length — as the studio counts them. */
function monthsAgo(months) {
  const now = new Date();
  const first = new Date(Date.UTC(now.getUTCFullYear(), now.getUTCMonth() - months, 1));
  const last = new Date(Date.UTC(first.getUTCFullYear(), first.getUTCMonth() + 1, 0)).getUTCDate();

  return iso(new Date(Date.UTC(first.getUTCFullYear(), first.getUTCMonth(), Math.min(now.getUTCDate(), last))));
}

/** "4 Dec", as the reason says it. */
function shortDay(date) {
  const [, month, day] = date.split('-').map(Number);

  return `${day} ${MONTHS[month - 1]}`;
}

const TODAY = iso(new Date());
const NOON = Math.floor(new Date(`${TODAY}T12:00:00Z`).getTime() / 1000);

/** A subscription as SureCart sends it. */
function subscription(id, priceId, extra = {}) {
  return {
    id,
    object: 'subscription',
    status: 'active',
    created_at: NOON - 86400 * 200,
    updated_at: NOON,
    current_period_start_at: NOON,
    current_period_end_at: NOON + 86400 * 20,
    customer: { id: `cus_${id}`, name: `Nobody ${id}`, email: `nobody-${id}@no-client.test` },
    price: {
      id: priceId,
      amount: 20000,
      currency: 'gbp',
      recurring_interval: 'month',
      recurring_interval_count: 1,
      product: { id: `prod_${priceId}`, name: 'Support' },
    },
    ...extra,
  };
}

let admin;
let growth;
let launch;
let connection;
const sites = {};

async function newPackage(name, hours, price, priceId) {
  const wrote = await admin.api.post('/packages', {
    name,
    hours,
    hours_per: 'year',
    price,
    price_per: 'month',
    currency: 'GBP',
    validity_months: 12,
    terms: '',
    surecart_price_id: priceId,
  });
  expect(wrote.status(), await wrote.text()).toBe(200);

  return (await wrote.json()).package;
}

/** A site on a package from a date, linked to a subscription in the stand-in store. */
async function siteOn(label, pkg, from, subId) {
  const where = await makeSite(admin.api, label, RUN_ID);
  const put = await admin.api.post(`/client-sites/${where.site.id}/support`, { package_version: pkg.current.id, starts_on: from });
  expect(put.status(), await put.text()).toBe(200);

  const linked = await admin.api.post(`/client-sites/${where.site.id}/support/surecart`, { subscription: `${connection.id}:${subId}` });
  expect(linked.status(), await linked.text()).toBe(200);
  sites[label] = where.site;

  return where.site;
}

async function support(site) {
  return admin.api.get(`/client-sites/${site.id}/support`);
}

async function refresh() {
  const done = await admin.api.post('/subscriptions/refresh', {});
  expect(done.status()).toBe(200);
}

test.beforeAll(async ({ browser, baseURL }) => {
  admin = await signedIn(browser, baseURL, ADMIN_USER, ADMIN_PASS);
  growth = await newPackage(`Growth ${RUN_ID}`, 140, 500, `pri_growth_${RUN_ID}`);
  launch = await newPackage(`Launch ${RUN_ID}`, 48, 200, `pri_launch_${RUN_ID}`);
});

test.afterAll(async () => {
  await admin?.context.close();
});

test('a package says which SureCart price it is sold as, without writing a new version', async () => {
  expect(growth.surecart_price_id).toBe(`pri_growth_${RUN_ID}`);
  expect(growth.versions).toHaveLength(1);

  const saved = await admin.api.post(`/packages/${launch.id}/versions`, {
    name: launch.current.name,
    hours: 48,
    hours_per: 'year',
    price: 200,
    price_per: 'month',
    currency: 'GBP',
    validity_months: 12,
    terms: '',
    surecart_price_id: `pri_launch_${RUN_ID}`,
    surecart_product_id: `prod_launch_${RUN_ID}`,
    record_version: launch.record_version,
  });
  expect(saved.status(), await saved.text()).toBe(200);
  const body = await saved.json();

  expect(body.changed).toBe(false);
  expect(body.package.surecart_product_id).toBe(`prod_launch_${RUN_ID}`);
  expect(body.package.versions).toHaveLength(1);
  launch = body.package;
});

test('the store is connected', async ({ page }) => {
  const everySite = await admin.api.get('/client-sites');
  const studio = everySite.sites.find((one) => one.studio);
  const checker = await makePerson(admin.api, studio.client_id, 'staff', 'planchecker');

  await signIn(page, ADMIN_USER, ADMIN_PASS);
  await page.goto(SCREEN);
  const add = page.locator('form[data-bwx-add-store]');
  await add.locator('input[name="name"]').fill(`Plans Store ${RUN_ID}`);
  await add.locator('input[name="token"]').fill(STUB_TOKEN);
  await add.locator('select[name="primary_user_id"]').selectOption(checker.id);
  await add.locator('input[type="submit"]').click();
  await expect(page.locator('[data-bwx-result="added"]')).toBeVisible();

  setSureCartSubscriptions([]);
  const listing = await admin.api.get('/subscriptions');
  connection = listing.connections.find((one) => one.name === `Plans Store ${RUN_ID}`);
  expect(connection).toBeTruthy();
});

test('Hiraste: Growth to Launch three months in works out to 71 hours, in the same term', async () => {
  const started = monthsAgo(3);
  const site = await siteOn('Hiraste', growth, started, 'sub_hiraste');
  const before = await support(site);
  const term = before.periods[0].term_ends_on;

  expect(before.position.balance).toBe(140);

  setSureCartSubscriptions([subscription('sub_hiraste', `pri_launch_${RUN_ID}`)]);
  await refresh();

  const after = await support(site);

  // The same year's term, now on the other package.
  expect(after.periods).toHaveLength(2);
  expect(after.periods[0].ended_because).toBe('replaced');
  expect(after.periods[1].package_name).toBe(`Launch ${RUN_ID}`);
  expect(after.periods[1].term_ends_on).toBe(term);
  expect(after.periods[1].starts_on).toBe(TODAY);
  expect(after.periods[1].hours_granted).toBe(71);

  // 140 become 71: the ledger says so, in words.
  const reason = `Moved from Growth ${RUN_ID} to Launch ${RUN_ID} on ${shortDay(TODAY)}. Hours adjusted from 140 to 71 for this year.`;
  expect(after.position.balance).toBe(71);
  const line = after.ledger.find((entry) => 'adjustment' === entry.event_type);
  expect(line.hours).toBe(-69);
  expect(line.reason).toBe(reason);

  expect(after.plan_changes).toHaveLength(1);
  expect(after.plan_changes[0]).toMatchObject({ kind: 'downgrade', hours_before: 140, hours_after: 71, adjustment: -69, settle_hours: 0, reason });

  // Not applied twice by the next refresh.
  await refresh();
  const again = await support(site);
  expect(again.periods).toHaveLength(2);
  expect(again.position.balance).toBe(71);
  expect(again.plan_changes).toHaveLength(1);
});

test('moving up gives the months left the bigger plan\'s hours', async () => {
  const site = await siteOn('Upgrader', launch, monthsAgo(3), 'sub_up');

  setSureCartSubscriptions([subscription('sub_up', `pri_growth_${RUN_ID}`)]);
  await refresh();

  const after = await support(site);

  expect(after.position.balance).toBe(117);
  expect(after.plan_changes[0]).toMatchObject({ kind: 'upgrade', hours_before: 48, hours_after: 117, adjustment: 69 });
});

test('a downgrade into a negative balance holds at zero and shows what to settle', async ({ browser, baseURL }) => {
  const site = await siteOn('Overspent', growth, monthsAgo(3), 'sub_over');

  // 100 hours used, 40 left; the year drops by 69, so 29 hours are over.
  const used = await admin.api.post(`/client-sites/${site.id}/support/adjust`, { hours: -100, reason: 'Hours used before the move' });
  expect(used.status(), await used.text()).toBe(200);

  setSureCartSubscriptions([subscription('sub_over', `pri_launch_${RUN_ID}`)]);
  await refresh();

  const after = await support(site);
  const change = after.plan_changes[0];

  expect(after.position.balance).toBe(0);
  expect(change.kind).toBe('downgrade');
  expect(change.settle_hours).toBe(29);
  // Launch is GBP 200 a month over 48 hours a year: GBP 50 an hour.
  expect(change.settle_amount).toBe(1450);
  expect(change.reason).toContain('29 hours were used beyond the new total');
  // Hours only: what they come to is the price, kept out of the reason and the ledger.
  expect(change.reason).not.toMatch(/£|GBP|1,?450/);
  expect(after.ledger.map((entry) => entry.reason).join(' ')).not.toMatch(/£|GBP|1,?450/);

  // A Manager reads the hours and the reason, never the price (#406).
  const manager = await makePerson(admin.api, site.client_id, 'staff', `planmgr${RUN_ID.replace('-', '')}`);
  const theirs = await signedIn(browser, baseURL, manager.login, PASSWORD);
  const read = await theirs.api.request.get(`/wp-json/blueworx-forge/v1/client-sites/${site.id}/support`, { headers: theirs.api.headers });
  expect(read.status()).toBe(200);
  const seen = (await read.json()).plan_changes[0];
  expect(seen.settle_hours).toBe(29);
  expect(seen).not.toHaveProperty('settle_amount');
  expect(seen).not.toHaveProperty('currency');
  await theirs.context.close();
});

test('a downgrade is worked out to the end of the cover the period was sold for', async () => {
  // Sold to a shared renewal six months away: pro-rated hours, not a full year.
  const until = new Date(Date.now() + 180 * 86400000).toISOString().slice(0, 10);
  const where = await makeSite(admin.api, 'Aligned', RUN_ID);
  const put = await admin.api.post(`/client-sites/${where.site.id}/support`, { package_version: growth.current.id, starts_on: TODAY, ends_on: until });
  expect(put.status(), await put.text()).toBe(200);
  await admin.api.post(`/client-sites/${where.site.id}/support/surecart`, { subscription: `${connection.id}:sub_aligned` });

  setSureCartSubscriptions([subscription('sub_aligned', `pri_launch_${RUN_ID}`)]);
  await refresh();

  const after = await support(where.site);

  // No hours used, so nothing is over and nothing is to settle.
  expect(after.plan_changes[0].kind).toBe('downgrade');
  expect(after.plan_changes[0].settle_hours).toBe(0);
  expect(after.position.balance).toBeGreaterThan(0);
  expect(after.plan_changes[0].adjustment).toBeGreaterThan(-60);
});

test('a subscription the site has been moved off cannot cancel what the new one pays for', async () => {
  const site = await siteOn('Replaced', growth, monthsAgo(7), 'sub_old');
  const relinked = await admin.api.post(`/client-sites/${site.id}/support/surecart`, { subscription: `${connection.id}:sub_new` });
  expect(relinked.status(), await relinked.text()).toBe(200);
  expect((await support(site)).surecart_ref).toBe(`${connection.id}:sub_new`);

  setSureCartSubscriptions([
    subscription('sub_old', `pri_growth_${RUN_ID}`, { status: 'canceled', ended_at: NOON }),
    subscription('sub_new', `pri_growth_${RUN_ID}`),
  ]);
  await refresh();

  const after = await support(site);

  expect(after.position.state).toBe('active');
  expect(after.plan_changes).toEqual([]);
});

test('a term SureCart has not billed into is not renewed', async () => {
  const site = await siteOn('Unbilled', growth, monthsAgo(13), 'sub_unbilled');

  // Active, but its current billing period began before the new term would.
  setSureCartSubscriptions([subscription('sub_unbilled', `pri_growth_${RUN_ID}`, { current_period_start_at: NOON - 86400 * 90 })]);
  await refresh();

  const after = await support(site);

  expect(after.periods).toHaveLength(1);
  expect(after.plan_changes).toEqual([]);
});

test('a cancellation found after the term has run out is put against the period it ended', async () => {
  const site = await siteOn('Late finder', growth, monthsAgo(13), 'sub_latefind');
  const endedAt = NOON - 86400 * 60;

  setSureCartSubscriptions([subscription('sub_latefind', `pri_growth_${RUN_ID}`, { status: 'canceled', ended_at: endedAt })]);
  await refresh();

  const after = await support(site);
  const ended = iso(new Date(endedAt * 1000));

  expect(after.plan_changes[0].kind).toBe('cancelled');
  expect(after.plan_changes[0].effective_on).toBe(ended);
  expect(after.periods[0].ended_because).toBe('cancelled');
  expect(after.periods[0].ends_on < ended).toBe(true);
});

test('a cancel from SureCart inside the first six months is held, with the reason', async () => {
  const site = await siteOn('Early', growth, monthsAgo(2), 'sub_early');

  setSureCartSubscriptions([subscription('sub_early', `pri_growth_${RUN_ID}`, { status: 'canceled', ended_at: NOON })]);
  await refresh();

  const after = await support(site);

  expect(after.position.state).toBe('active');
  expect(after.plan_changes[0].kind).toBe('cancel-held');
  expect(after.plan_changes[0].reason).toContain('six-month minimum term');
  expect(after.minimum_term.can_cancel).toBe(false);

  // And the same refusal when somebody cancels it in Forge.
  const refused = await admin.api.post(`/client-sites/${site.id}/support/cancel`, { from: TODAY });
  expect(refused.status()).toBe(409);
  const error = await refused.json();
  expect(error.code).toBe('bwx_forge_minimum_term');
  expect(error.message).toContain('six-month minimum term');
  expect((await support(site)).position.state).toBe('active');
});

test('the minimum term does not restart when the plan changes', async () => {
  const site = await siteOn('Restart', growth, monthsAgo(7), 'sub_restart');

  setSureCartSubscriptions([subscription('sub_restart', `pri_launch_${RUN_ID}`)]);
  await refresh();

  const after = await support(site);

  expect(after.periods).toHaveLength(2);
  expect(after.minimum_term.started_on).toBe(monthsAgo(7));
  expect(after.minimum_term.can_cancel).toBe(true);
});

test('a cancel after six months ends the cover and leaves the hours', async () => {
  const site = await siteOn('Late', growth, monthsAgo(7), 'sub_late');

  setSureCartSubscriptions([subscription('sub_late', `pri_growth_${RUN_ID}`, { status: 'canceled', ended_at: NOON })]);
  await refresh();

  const after = await support(site);

  expect(after.position.state).toBe('lapsed');
  expect(after.position.balance).toBe(140);
  expect(after.plan_changes[0].kind).toBe('cancelled');
  expect(after.plan_changes[0].settle_hours).toBe(0);
});

test('a renewal in SureCart starts the next term with the full year\'s hours', async () => {
  // Thirteen months on: the first term ended a month ago.
  const site = await siteOn('Renewer', growth, monthsAgo(13), 'sub_renew');

  setSureCartSubscriptions([subscription('sub_renew', `pri_growth_${RUN_ID}`)]);
  await refresh();

  const after = await support(site);

  expect(after.periods).toHaveLength(2);
  expect(after.periods[1].began_because).toBe('renewed');
  expect(after.periods[1].hours_granted).toBe(140);
  expect(after.position.state).toBe('active');
  expect(after.plan_changes[0].kind).toBe('renewed');
  expect(after.plan_changes[0].reason).toContain('140 hours added for the new year');
  // The ledger says why the hours came, not only the history.
  expect(after.ledger.find((entry) => 'allocation' === entry.event_type && entry.reason.includes('Renewed on'))).toBeTruthy();
});

/** Opens the Support screen on one of this run's sites, in the app. */
async function openSupport(page, site) {
  await signIn(page, ADMIN_USER, ADMIN_PASS);
  await page.goto('/blueworx-forge/');
  await page.getByTestId('bwx-screen-support').click();
  const picker = page.getByTestId('bwx-client-choice');
  await expect(picker).toBeEnabled({ timeout: 30_000 });
  await picker.selectOption(site.id);
  await expect(page.getByTestId('bwx-support-state')).toBeVisible({ timeout: 30_000 });
}

test('the Support screen shows each change with its reason, and what to settle', async ({ page }) => {
  test.slow();

  await openSupport(page, sites.Overspent);

  const changes = page.getByTestId('bwx-support-plan-changes');
  await expect(changes).toContainText('Moved from Growth', { timeout: 30_000 });
  await expect(changes).toContainText('Hours adjusted from 140 to 71 for this year.');
  await expect(page.getByTestId('bwx-support-plan-settle')).toContainText('To settle: GBP 1,450');
  await expect(page.getByTestId('bwx-support-balance')).toHaveAttribute('data-balance', '0');
});

test('cancelling inside the minimum term is refused on the Support screen, with the reason', async ({ page }) => {
  test.slow();

  await openSupport(page, sites.Early);

  await expect(page.getByTestId('bwx-support-minimum-term')).toContainText('six-month minimum term');

  page.on('dialog', (dialog) => dialog.accept());
  await page.getByTestId('bwx-support-cancel').click();

  // The test server answers one request at a time, so the refusal can take a while.
  await expect(page.getByTestId('bwx-support-notice')).toContainText('cannot be cancelled before', { timeout: 30_000 });
  await expect(page.getByTestId('bwx-support-state')).toHaveAttribute('data-state', 'active');
});

function daysOn(days) {
  return iso(new Date(Date.now() + days * 86400000));
}

test('renewing closes the unused package hours, keeping what top-ups still hold', async () => {
  const site = await siteOn('Rollover', growth, monthsAgo(13), 'sub_rollover');

  // 40 bought as a top-up, still to run for a year; the package's 140 untouched.
  const sold = await admin.api.post(`/client-sites/${site.id}/support/top-up`, { hours: 40, reason: 'Extra' });
  expect(sold.status(), await sold.text()).toBe(200);

  setSureCartSubscriptions([subscription('sub_rollover', `pri_growth_${RUN_ID}`)]);
  await refresh();

  const after = await support(site);

  // 180 became 40 + 140: the old 140 closed, the new year's 140 granted, the top-up kept.
  expect(after.position.balance).toBe(180);
  const expiry = after.ledger.find((entry) => 'expiry' === entry.event_type);
  expect(expiry.hours).toBe(-140);
  expect(expiry.reason).toContain('closed at renewal');
});

test('a period sold to a shared renewal date renews on that date, not the term\'s', async () => {
  const until = daysOn(-10);
  const where = await makeSite(admin.api, 'Shared date', RUN_ID);
  const put = await admin.api.post(`/client-sites/${where.site.id}/support`, { package_version: growth.current.id, starts_on: monthsAgo(7), ends_on: until });
  expect(put.status(), await put.text()).toBe(200);
  await admin.api.post(`/client-sites/${where.site.id}/support/surecart`, { subscription: `${connection.id}:sub_shared` });

  setSureCartSubscriptions([subscription('sub_shared', `pri_growth_${RUN_ID}`)]);
  await refresh();

  const after = await support(where.site);

  expect(after.periods).toHaveLength(2);
  expect(after.periods[1].began_because).toBe('renewed');
  expect(after.periods[1].starts_on).toBe(daysOn(-9));
  expect(after.position.state).toBe('active');
});

test('a one-day pro-rata grant is not charged a month when it moves plan', async () => {
  const where = await makeSite(admin.api, 'One day', RUN_ID);
  const put = await admin.api.post(`/client-sites/${where.site.id}/support`, { package_version: growth.current.id, starts_on: TODAY, ends_on: daysOn(1) });
  expect(put.status(), await put.text()).toBe(200);
  await admin.api.post(`/client-sites/${where.site.id}/support/surecart`, { subscription: `${connection.id}:sub_oneday` });

  setSureCartSubscriptions([subscription('sub_oneday', `pri_launch_${RUN_ID}`)]);
  await refresh();

  const after = await support(where.site);

  expect(after.plan_changes[0].settle_hours).toBe(0);
  expect(after.position.balance).toBeGreaterThanOrEqual(0);
});

test('moving back and forth in one day is three moves, not one retried', async () => {
  const site = await siteOn('Flipper', growth, monthsAgo(3), 'sub_flip');
  const prices = [`pri_launch_${RUN_ID}`, `pri_growth_${RUN_ID}`, `pri_launch_${RUN_ID}`];

  for (const price of prices) {
    setSureCartSubscriptions([subscription('sub_flip', price)]);
    await refresh();
  }

  const after = await support(site);

  expect(after.plan_changes).toHaveLength(3);
  expect(after.periods[after.periods.length - 1].package_name).toBe(`Launch ${RUN_ID}`);
});

test('a package scheduled for later survives a move in the meantime', async () => {
  const site = await siteOn('Scheduled', growth, monthsAgo(3), 'sub_sched');
  const later = await admin.api.post(`/client-sites/${site.id}/support`, { package_version: launch.current.id, starts_on: daysOn(30) });
  expect(later.status(), await later.text()).toBe(200);

  setSureCartSubscriptions([subscription('sub_sched', `pri_launch_${RUN_ID}`)]);
  await refresh();

  const after = await support(site);
  const scheduled = after.periods.find((period) => period.starts_on === daysOn(30));

  expect(scheduled.ended_because).toBe('');
  expect(scheduled.state).toBe('scheduled');
});

test('a subscription can pay for one site only, and a SureCart price for one package', async () => {
  const first = await siteOn('Holder', growth, monthsAgo(1), 'sub_one');
  const other = await makeSite(admin.api, 'Wanter', RUN_ID);
  await admin.api.post(`/client-sites/${other.site.id}/support`, { package_version: growth.current.id, starts_on: TODAY });

  const taken = await admin.api.post(`/client-sites/${other.site.id}/support/surecart`, { subscription: `${connection.id}:sub_one` });
  expect(taken.status()).toBe(409);
  expect((await taken.json()).code).toBe('bwx_forge_subscription_in_use');
  expect((await support(first)).surecart_ref).toBe(`${connection.id}:sub_one`);

  const twice = await admin.api.post('/packages', { name: `Twin ${RUN_ID}`, hours: 10, price: 100, currency: 'GBP', validity_months: 12, terms: '', surecart_price_id: `pri_growth_${RUN_ID}` });
  expect(twice.status()).toBe(409);
  expect((await twice.json()).code).toBe('bwx_forge_surecart_mapping_taken');
});

test('a date that is not a date cannot get past the minimum term', async () => {
  const where = await makeSite(admin.api, 'Bad date', RUN_ID);
  await admin.api.post(`/client-sites/${where.site.id}/support`, { package_version: growth.current.id, starts_on: TODAY });

  const refused = await admin.api.post(`/client-sites/${where.site.id}/support/cancel`, { from: '1999-13-45' });

  expect(refused.status()).toBe(400);
  expect((await refused.json()).code).toBe('bwx_forge_invalid_date');
  expect((await support(where.site)).position.state).toBe('active');
});

test('a late refresh closes what was unused on the renewal day, and leaves later hours alone', async () => {
  const site = await siteOn('Used first', growth, monthsAgo(13), 'sub_usedfirst');

  const used = await admin.api.post(`/client-sites/${site.id}/support/adjust`, { hours: -10, reason: 'Used before the top-up' });
  expect(used.status(), await used.text()).toBe(200);
  const bought = await admin.api.post(`/client-sites/${site.id}/support/top-up`, { hours: 40, reason: 'Extra' });
  expect(bought.status(), await bought.text()).toBe(200);

  setSureCartSubscriptions([subscription('sub_usedfirst', `pri_growth_${RUN_ID}`)]);
  await refresh();

  const after = await support(site);

  // The renewal day was a month ago, when all 140 were unused: those close.
  // The 10 used and the 40 bought since are after that day and are not touched.
  expect(after.ledger.find((entry) => 'expiry' === entry.event_type).hours).toBe(-140);
  expect(after.position.balance).toBe(170);
});

test('the link a site is paid for by is the running one, even with a package scheduled behind it', async () => {
  const first = await siteOn('Linked running', growth, monthsAgo(1), 'sub_running');
  const later = await admin.api.post(`/client-sites/${first.id}/support`, { package_version: launch.current.id, starts_on: daysOn(30) });
  expect(later.status(), await later.text()).toBe(200);

  const other = await makeSite(admin.api, 'Claimer', RUN_ID);
  await admin.api.post(`/client-sites/${other.site.id}/support`, { package_version: growth.current.id, starts_on: TODAY });

  const taken = await admin.api.post(`/client-sites/${other.site.id}/support/surecart`, { subscription: `${connection.id}:sub_running` });
  expect(taken.status()).toBe(409);
});

async function newMapped(name, productId, priceId) {
  return admin.api.post('/packages', {
    name, hours: 10, hours_per: 'year', price: 100, price_per: 'month', currency: 'GBP', validity_months: 12, terms: '',
    surecart_product_id: productId, surecart_price_id: priceId,
  });
}

test('a mapping cannot be made to clash by clearing one half of it, or by putting a package back', async () => {
  const a = await (await newMapped(`Map A ${RUN_ID}`, `prod_shared_${RUN_ID}`, `pri_a_${RUN_ID}`)).json();
  const b = await (await newMapped(`Map B ${RUN_ID}`, `prod_shared_${RUN_ID}`, `pri_b_${RUN_ID}`)).json();
  expect(a.package.surecart_price_id).toBe(`pri_a_${RUN_ID}`);
  expect(b.package.surecart_price_id).toBe(`pri_b_${RUN_ID}`);

  // Clearing only B's price leaves it on the product A already holds a price of.
  const cleared = await admin.api.post(`/packages/${b.package.id}/versions`, {
    name: b.package.current.name, hours: 10, hours_per: 'year', price: 100, price_per: 'month', currency: 'GBP', validity_months: 12, terms: '',
    surecart_price_id: '', record_version: b.package.record_version,
  });
  expect(cleared.status()).toBe(409);

  // A retired package's mapping can be taken, but not then reclaimed by putting it back.
  const retired = await admin.api.patch(`/packages/${a.package.id}`, { status: 'retired', record_version: a.package.record_version });
  expect(retired.status(), await retired.text()).toBe(200);
  const reuse = await newMapped(`Map C ${RUN_ID}`, `prod_c_${RUN_ID}`, `pri_a_${RUN_ID}`);
  expect(reuse.status(), await reuse.text()).toBe(200);
  const fresh = (await retired.json()).package;
  const back = await admin.api.patch(`/packages/${a.package.id}`, { status: 'active', record_version: fresh.record_version });
  expect(back.status()).toBe(409);
});

test('a subscriber on a retired package stays on it when a product-only package would match', async () => {
  const old = await (await newMapped(`Old plan ${RUN_ID}`, `prod_old_${RUN_ID}`, `pri_old_${RUN_ID}`)).json();
  const retired = await admin.api.patch(`/packages/${old.package.id}`, { status: 'retired', record_version: old.package.record_version });
  expect(retired.status(), await retired.text()).toBe(200);
  const catchAll = await newMapped(`Catch all ${RUN_ID}`, `prod_old_${RUN_ID}`, '');
  expect(catchAll.status(), await catchAll.text()).toBe(200);

  const where = await makeSite(admin.api, 'Stays put', RUN_ID);
  const oldVersion = old.package.current.id;
  const put = await admin.api.post(`/client-sites/${where.site.id}/support`, { package_version: oldVersion, starts_on: monthsAgo(2) });
  expect(put.status(), await put.text()).toBe(200);
  await admin.api.post(`/client-sites/${where.site.id}/support/surecart`, { subscription: `${connection.id}:sub_stays` });

  setSureCartSubscriptions([{ ...subscription('sub_stays', `pri_old_${RUN_ID}`), price: { ...subscription('x', 'y').price, id: `pri_old_${RUN_ID}`, product: { id: `prod_old_${RUN_ID}`, name: 'Old' } } }]);
  await refresh();

  const after = await support(where.site);

  expect(after.plan_changes).toEqual([]);
  expect(after.periods).toHaveLength(1);
});
