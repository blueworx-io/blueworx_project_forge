import { test, expect } from '@playwright/test';
import * as Forge from './helpers/forge.js';

// Planning a piece of work from the panel it is opened in.
//
// Until now the item panel edited the prose and nothing else: the seats, the
// hours, the dates, the priority and the classification were in the record and
// in the API with no control anywhere, so the panel could list what a stage was
// waiting for and offer nowhere to put it. Nothing could be moved past Triage
// without somebody calling the API.
//
// So the first test is the whole point rather than a detail of it: take a piece
// of work to Up Next by clicking, which is the thing that was impossible.
//
// The instance is kept between runs, so every name carries a run id.

const ADMIN_USER = process.env.WP_ADMIN_USER ?? 'admin';
const ADMIN_PASS = process.env.WP_ADMIN_PASS ?? 'admin';
const RUN_ID = `${Date.now()}-${Math.floor(Math.random() * 1e6)}`;

// #546. Up Next follows Documentation Period; Design comes after it.
const TO_AUDIT = ['triage', 'documentation-period'];

/** A site with hours, a team, and one piece of work standing at a given stage. */
async function withWork(browser, baseURL, stages) {
  const admin = await Forge.signedIn(browser, baseURL, ADMIN_USER, ADMIN_PASS);
  const { site, client } = await Forge.makeSite(admin.api, `Assign Co ${RUN_ID}`, RUN_ID);

  await Forge.onSupport(admin, site.id, 200);

  const people = await Forge.team(admin.api, browser, baseURL, client.id);
  const made = await Forge.makeItem(admin.api, site.id, { title: `Planning ${RUN_ID}` });
  const item = await Forge.walkTo(admin.api, (await made.json()).item, stages, {});

  return { admin, site, people, item };
}

/** The board, on one site, with that site's single card open. */
async function openTheItem(admin, siteId) {
  const page = await admin.context.newPage();

  await page.goto('/blueworx-forge/');
  await page.waitForSelector('[data-testid="bwx-board"]');
  await page.selectOption('[data-testid="bwx-client-choice"]', siteId);
  await page.locator('[data-testid="bwx-card"]').click();
  await expect(page.locator('[data-testid="bwx-panel"]')).toBeVisible();

  return page;
}

/**
 * Answers every pick the next move is waiting on, and saves.
 *
 * By what is on the screen rather than by a list of ids: the requirements
 * belong to the stage the work is leaving, and hard-coding them here would tie
 * a test about the planning fields to whichever stage it happened to start in.
 * Since 2026-09-18 nothing is typed: each is a dropdown on its row, answered
 * with its first choice and saved with everything else.
 */
async function recordWhatIsAsked(page) {
  const picks = page.locator('[data-testid="bwx-pick"]');

  for (let at = 0, count = await picks.count(); at < count; at += 1) {
    await picks.nth(at).selectOption({ index: 1 });
  }

  if (0 < (await picks.count())) {
    await page.locator('[data-testid="bwx-save"]').click();
    await expect(page.locator('[data-testid="bwx-panel-notice"]')).toHaveText('Saved.', { timeout: 30_000 });
    await expect(picks).toHaveCount(0);
  }

  // Evidence is a comment with a link, worked out rather than ticked.
  const wantsEvidence = page.locator('li[data-met="false"]', { hasText: 'Add a comment with a link' });

  if (0 < (await wantsEvidence.count())) {
    await page.getByTestId('bwx-section-evidence').click();
    await page.getByTestId('bwx-comment').fill('The design.');
    await page.getByTestId('bwx-comment-url').fill('https://example.test/evidence');
    await page.getByTestId('bwx-add-comment').click();
    await expect(wantsEvidence).toHaveCount(0, { timeout: 30_000 });
  }
}

test('a piece of work can be planned and moved to Up Next without leaving the board', async ({
  browser,
  baseURL,
}) => {
  test.setTimeout(600_000);

  const { admin, site, people, item } = await withWork(browser, baseURL, TO_AUDIT);

  // #681. Leaving Documentation period also asks for a repo; this test is about the planning fields.
  const current = (await admin.api.get(`/work-items/${item.id}`)).item;
  expect((await admin.api.patch(`/work-items/${item.id}`, { github_repo: 'none', record_version: current.record_version })).status()).toBe(200);

  const page = await openTheItem(admin, site.id);

  // Everything Up Next wants, filled in on the screen it is asked for on.
  await page.selectOption('#bwx-primary_user_id', people.primary.id);
  await page.selectOption('#bwx-hours_primary', '3');
  await page.selectOption('#bwx-reviewer_id', people.reviewer.id);
  await page.selectOption('#bwx-hours_review', '1');
  await page.selectOption('#bwx-deliverer_id', people.deliverer.id);
  await page.selectOption('#bwx-hours_delivery', '1');
  // #513. Deliver by is the date asked for; Forge sets the start itself.
  await page.fill('#bwx-planned_due', '2026-10-09');
  await page.locator('[data-testid="bwx-save"]').click();

  await expect(page.locator('[data-testid="bwx-panel-notice"]')).toHaveText('Saved.', { timeout: 30_000 });

  // And the things the move asks somebody to confirm rather than to type.
  await recordWhatIsAsked(page);

  await page.locator('[data-testid="bwx-move"][data-to="up-next"]').click();

  /*
   * CAP-4. Nobody on a fresh instance has an availability pattern, so any
   * figure at all over-books them and the move costs a reason rather than
   * being refused. Tolerated rather than required: somebody with room would
   * pass straight through, and this test is about the planning fields.
   */
  const overrun = page.locator('[data-testid="bwx-overrun"]');

  await overrun.waitFor({ state: 'visible', timeout: 20000 }).catch(() => {});

  if (0 < (await overrun.count())) {
    await page.fill('[data-testid="bwx-overrun-reason"]', 'Planned deliberately over.');
    await page.locator('[data-testid="bwx-overrun-go"]').click();
  }

  await expect(page.locator('[data-testid="bwx-panel-stage"]')).toHaveText('Up next');

  // And the plan is on the record, not only on the screen it was typed into.
  const saved = await admin.api.get(`/work-items/${item.id}`);

  expect(saved.item.primary_user_id).toBe(people.primary.id);
  expect(saved.item.hours_primary).toBe(3);
  expect(saved.item.planned_due).toBe('2026-10-09');

  await page.close();
  await people.close();
  await admin.context.close();
});

test('the panel says which field is holding the work up, and only that field', async ({
  browser,
  baseURL,
}) => {
  test.setTimeout(600_000);

  // At Triage, where the classification is what stands in the way. An item
  // arrives here unclassified, which the gate counts as unanswered.
  const { admin, site, people } = await withWork(browser, baseURL, ['triage']);
  const page = await openTheItem(admin, site.id);

  const marker = page.locator('[data-testid="bwx-needed"][data-field="commercial_class"]');

  await expect(marker).toContainText('needed to leave Triage');

  /*
   * And nothing is marked that is not wanted yet. A due date is wanted at Up
   * Next, four stages away — marking it here would put a warning on almost
   * every field of a new item, and a screen where everything is flagged flags
   * nothing.
   */
  await expect(page.locator('[data-testid="bwx-needed"][data-field="planned_due"]')).toHaveCount(0);

  // The marker goes when the field is answered, without waiting for a save.
  await page.selectOption('#bwx-commercial_class', 'chargeable');

  await expect(marker).toHaveCount(0);

  await page.close();
  await people.close();
  await admin.context.close();
});

// #409. The Designer can be named and cleared. #663: it comes first, before Doing the work.
test('the Designer sits first, before Doing the work, and can be named and cleared', async ({ browser, baseURL }) => {
  test.setTimeout(300_000);

  const { admin, site, people, item } = await withWork(browser, baseURL, ['triage']);
  const page = await openTheItem(admin, site.id);

  const labels = page.locator('.bwx-seat > .bwx-field:first-child > label');
  await expect(labels.nth(0)).toContainText('Designer');
  await expect(labels.nth(1)).toContainText('Doing the work');
  await expect(labels.nth(2)).toContainText('Reviewing it');
  await expect(labels.nth(3)).toContainText('Delivering it');
  // With no designer its hours are a greyed-out 0 (#512).
  await expect(page.locator('#bwx-hours_designer')).toBeDisabled();
  await expect(page.locator('#bwx-hours_designer option:checked')).toHaveText('0 hours');

  // Nobody in the seat means no design is needed (2026-09-27).
  await expect(page.locator('#bwx-designer_id option[value=""]')).toHaveText('No design required');
  await expect(page.locator('#bwx-primary_user_id option[value=""]')).toHaveText('Nobody yet');

  // Named, the designer is given hours like everybody else.
  await page.selectOption('#bwx-designer_id', people.primary.id);
  await page.selectOption('#bwx-hours_designer', '1');
  // #544. Picks save on their own, so the record is what is waited for.
  const read = () => admin.api.get(`/work-items/${item.id}`).then((answer) => answer.item);
  await expect.poll(() => read().then((now) => [now.designer_id, now.hours_designer]), { timeout: 30_000 }).toEqual([people.primary.id, 1]);

  // Cleared, the hours go with them.
  await page.selectOption('#bwx-designer_id', '');
  await expect(page.locator('#bwx-hours_designer')).toBeDisabled();
  await expect.poll(() => read().then((now) => [now.designer_id, now.hours_designer]), { timeout: 30_000 }).toEqual(['', 0]);

  await page.close();
  await people.close();
  await admin.context.close();
});

// #663. Spread time is a tick box in Who and hours, saved as soon as it is ticked.
test('Spread time can be ticked and unticked in Who and hours', async ({ browser, baseURL }) => {
  test.setTimeout(300_000);

  const { admin, site, people, item } = await withWork(browser, baseURL, ['triage']);
  const page = await openTheItem(admin, site.id);
  const read = () => admin.api.get(`/work-items/${item.id}`).then((answer) => answer.item);

  const box = page.locator('[data-testid="bwx-spread-time"]');
  await expect(box).not.toBeChecked();

  await box.check();
  await expect.poll(() => read().then((now) => now.spread_time), { timeout: 30_000 }).toBe(true);
  await expect(box).toBeChecked();

  await box.uncheck();
  await expect.poll(() => read().then((now) => now.spread_time), { timeout: 30_000 }).toBe(false);
  await expect(box).not.toBeChecked();

  await page.close();
  await people.close();
  await admin.context.close();
});
