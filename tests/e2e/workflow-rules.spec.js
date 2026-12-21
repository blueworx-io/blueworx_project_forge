import { test, expect } from '@playwright/test';
import * as Forge from './helpers/forge.js';

// The workflow rules of 2026-09-19: two people before triage, approvals that
// are the reviewer's, dates that keep their order, a checklist that has to be
// finished (how to test and the design link optional since 2026-09-24), links, images and a
// dependencies card.

const RUN_ID = `${Date.now()}-${Math.floor(Math.random() * 1e6)}`;
const ADMIN_USER = process.env.WP_ADMIN_USER || 'admin';
const ADMIN_PASS = process.env.WP_ADMIN_PASS || 'admin';

let admin;
let client;
let site;

test.beforeAll(async ({ browser, baseURL }) => {
  admin = await Forge.signedIn(browser, baseURL, ADMIN_USER, ADMIN_PASS);
  ({ client, site } = await Forge.makeSite(admin.api, 'Rules Co', RUN_ID));
  await Forge.onSupport(admin, site.id, 200);
});

test.afterAll(async () => {
  await admin?.context.close();
});

async function fresh(title, extra = {}) {
  return (await (await Forge.makeItem(admin.api, site.id, { title, ...extra })).json()).item;
}

async function patch(item, values) {
  const current = (await admin.api.get(`/work-items/${item.id}`)).item;

  return admin.api.patch(`/work-items/${item.id}`, { ...values, record_version: current.record_version });
}

test('an idea cannot leave Captured until somebody is doing it and somebody is reviewing it', async () => {
  const item = await fresh(`Two people ${RUN_ID}`);
  const detail = await admin.api.get(`/work-items/${item.id}`);
  const ids = detail.readiness.triage.unmet.map((row) => row.id);

  expect(ids).toContain('G-FUTURE-IDEA-5');
  expect(ids).toContain('G-FUTURE-IDEA-6');

  // Nothing at triage asks about a parent any more.
  expect(Object.values(detail.readiness).flatMap((one) => one.all.map((row) => row.id))).not.toContain('G-TRIAGE-3');

  const triaged = await Forge.walkTo(admin.api, item, ['triage']);
  expect(triaged.primary_user_id).not.toBe('');
  expect(triaged.reviewer_id).not.toBe('');
});

test('the approvals belong to the reviewer, and an administrator may stand in', async ({ browser, baseURL }) => {
  test.slow();

  const crew = await Forge.team(admin.api, browser, baseURL, client.id);
  const item = await fresh(`Reviewer signs ${RUN_ID}`);
  const atDocs = await Forge.walkTo(admin.api, item, ['triage', 'documentation-period'], { seats: crew.seats });

  // #546. Documentation Period goes straight to Up Next: the description and the reviewer's approval.
  const detail = await admin.api.get(`/work-items/${atDocs.id}`);
  expect(detail.available).toEqual(['up-next']);
  expect(detail.readiness['up-next'].all.find((row) => 'G-DOCUMENTATION-9' === row.id).who).toBe('REV');

  // The person doing the work is refused; the reviewer is not.
  const asPrimary = await Forge.signedIn(browser, baseURL, crew.primary.login, Forge.PASSWORD);
  const refused = await asPrimary.api.post(`/work-items/${atDocs.id}/gate`, { requirement: 'G-DOCUMENTATION-9', value: 'approved', evidence: '' });
  expect(refused.status()).toBe(403);
  expect(await refused.text()).toContain('reviewer');
  await asPrimary.context.close();

  const asReviewer = await Forge.signedIn(browser, baseURL, crew.reviewer.login, Forge.PASSWORD);
  const approved = await asReviewer.api.post(`/work-items/${atDocs.id}/gate`, { requirement: 'G-DOCUMENTATION-9', value: 'approved', evidence: '' });
  expect(approved.status(), await approved.text()).toBe(200);
  await asReviewer.context.close();

  // An administrator may stand in for the reviewer's design approval.
  const designer = crew.primary.id;
  const atDesign = await Forge.walkTo(admin.api, atDocs, ['up-next', 'design-process', 'design-review'], { seats: { ...crew.seats, designer_id: designer } });
  const after = await admin.api.get(`/work-items/${atDesign.id}`);
  expect(after.readiness['in-development'].all.find((row) => 'G-DESIGN-REVIEW-1' === row.id).who).toBe('REV');
  const stoodIn = await admin.api.post(`/work-items/${atDesign.id}/gate`, { requirement: 'G-DESIGN-REVIEW-1', value: 'approved', evidence: '', record_version: atDesign.record_version });
  expect(stoodIn.status(), await stoodIn.text()).toBe(200);

  await crew.close();
});

test('the dates keep their order, whichever one is sent', async () => {
  const item = await fresh(`Dates ${RUN_ID}`);

  // #513. Deliver by, review by, release by; the start is Forge's own.
  const backwards = await patch(item, { planned_due: '2026-09-10', review_target: '2026-09-05' });
  expect(backwards.status()).toBe(400);
  expect((await backwards.json()).data.fields.review_target).toContain('before');

  expect((await patch(item, { planned_due: '2026-09-10', review_target: '2026-09-20' })).status()).toBe(200);

  // A single date is held against the ones already there.
  const early = await patch(item, { release_target: '2026-09-15' });
  expect(early.status()).toBe(400);
  expect((await early.json()).data.fields.release_target).toContain('before');

  // The same day is fine, and so is the past.
  expect((await patch(item, { review_target: '2026-09-20', release_target: '2026-09-20' })).status()).toBe(200);
  expect((await patch(item, { planned_due: '2020-01-01' })).status()).toBe(200);
});

test('leaving In Development takes a finished checklist and how to test it, and neither evidence nor hours still to do', async ({ browser, baseURL }) => {
  test.slow();

  const crew = await Forge.team(admin.api, browser, baseURL, client.id);
  const item = await fresh(`Finish it ${RUN_ID}`);
  const path = ['triage', 'documentation-period', 'up-next', 'design-process', 'in-development'];
  const developing = await Forge.walkTo(admin.api, item, path, { seats: crew.seats });

  await patch(developing, { checklist: [{ text: 'Wire it up', done: false }], test_description: '' });
  const before = await admin.api.get(`/work-items/${developing.id}`);
  const ids = before.readiness['in-review'].unmet.map((row) => row.id);
  expect(ids).toContain('G-IN-DEVELOPMENT-1');
  // How to test it is needed (#550); work evidence is not asked for (2026-09-24).
  expect(ids).toContain('G-IN-DEVELOPMENT-2');
  expect(before.readiness['in-review'].all.map((row) => row.id)).not.toContain('G-IN-DEVELOPMENT-3');
  expect(before.readiness['in-review'].all.map((row) => row.id)).not.toContain('G-IN-DEVELOPMENT-4');
  expect(before.readiness['in-review'].all.map((row) => row.id)).not.toContain('G-IN-DEVELOPMENT-5');
  expect(before.item.remaining_estimate).toBeUndefined();

  await patch(developing, {
    checklist: [{ text: 'Wire it up', done: true }],
    test_description: '<p>Open the page and press the button.</p>',
    test_steps: [{ text: 'Open the page', done: false }, { text: 'Press the button', done: false }],
  });

  const after = await admin.api.get(`/work-items/${developing.id}`);
  expect(after.readiness['in-review'].unmet).toEqual([]);
  expect(after.item.test_steps).toHaveLength(2);

  await crew.close();
});

test('links are saved with the task, an image goes up on its own, and dependencies come from a switch', async () => {
  test.slow();

  const item = await fresh(`Extras ${RUN_ID}`);
  const other = await fresh(`Waited on ${RUN_ID}`);

  const linked = await patch(item, { links: [{ label: 'The brief', url: 'https://example.test/brief' }, { label: '', url: 'https://example.test/notes' }] });
  expect(linked.status(), await linked.text()).toBe(200);
  expect((await linked.json()).item.links).toEqual([
    { label: 'The brief', url: 'https://example.test/brief' },
    { label: '', url: 'https://example.test/notes' },
  ]);

  const notAnAddress = await patch(item, { links: [{ label: 'Nope', url: 'brief.pdf' }] });
  expect(notAnAddress.status()).toBe(400);

  // A one-pixel PNG, as a real upload.
  const png = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==', 'base64');
  const uploaded = await admin.api.request.post(`/wp-json/blueworx-forge/v1/work-items/${item.id}/images`, {
    headers: admin.api.headers,
    multipart: { image: { name: 'dot.png', mimeType: 'image/png', buffer: png } },
  });
  expect(uploaded.status(), await uploaded.text()).toBe(200);
  const withImage = (await uploaded.json()).item;
  expect(withImage.images).toHaveLength(1);
  expect(withImage.images[0].name).toBe('dot.png');

  // #598. Kept private, as documents are: not in the public media list, under a name that is not the file's own.
  expect(withImage.images[0].url).not.toContain('dot');
  const anon = await admin.context.browser().newContext({ baseURL: process.env.PLAYWRIGHT_BASE_URL });
  const publicMedia = await anon.request.get('/wp-json/wp/v2/media?per_page=100');
  expect(JSON.stringify(await publicMedia.json())).not.toContain(withImage.images[0].url);
  await anon.close();
  expect((await admin.api.request.get(withImage.images[0].url)).status()).toBe(200);

  const removed = await admin.api.request.delete(`/wp-json/blueworx-forge/v1/work-items/${item.id}/images/${withImage.images[0].id}`, { headers: admin.api.headers });
  expect(removed.status()).toBe(200);
  expect((await removed.json()).item.images).toEqual([]);

  // The dependencies card, on the panel.
  const page = await admin.context.newPage();
  await page.goto('/blueworx-forge/');
  await page.waitForSelector('[data-testid="bwx-board"]');
  await page.selectOption('[data-testid="bwx-client-choice"]', site.id);
  await page.getByTestId('bwx-card').filter({ hasText: `Extras ${RUN_ID}` }).click();
  await expect(page.getByTestId('bwx-save')).toBeVisible();

  const toggle = page.getByTestId('bwx-dependencies-toggle');
  await expect(toggle).not.toBeChecked();
  await expect(page.getByTestId('bwx-dependency-add')).toHaveCount(0);

  await toggle.click();
  await page.getByTestId('bwx-dependency-add').selectOption(other.id);
  await expect(page.getByTestId('bwx-dependency')).toHaveCount(1, { timeout: 30_000 });
  expect((await admin.api.get(`/work-items/${item.id}`)).dependencies.upstream.map((row) => row.id)).toEqual([other.id]);

  // The links the save carries.
  await expect(page.getByTestId('bwx-link-row')).toHaveCount(2);

  // #619. Each opens in a new tab.
  const open = page.getByTestId('bwx-link-open');
  await expect(open).toHaveCount(2);
  await expect(open.first()).toHaveAttribute('href', 'https://example.test/brief');
  await expect(open.first()).toHaveAttribute('target', '_blank');
  await expect(open.first()).toHaveAttribute('rel', /noopener/);
  await expect(open.first()).toHaveAccessibleName('Open The brief in a new tab');

  // One still being typed isn't a link yet.
  await page.getByTestId('bwx-link-add').click();
  await page.getByTestId('bwx-link-url').last().fill('javascript:alert(1)');
  await expect(open).toHaveCount(2);
  await page.getByRole('button', { name: 'Remove link 3' }).click();

  // Off again lets go of them.
  await toggle.click();
  await expect(page.getByTestId('bwx-dependency')).toHaveCount(0, { timeout: 30_000 });
  await expect.poll(async () => (await admin.api.get(`/work-items/${item.id}`)).dependencies.upstream.length, { timeout: 30_000 }).toBe(0);

  await page.close();
});

test('documents upload to a task, open from it, and come off again; unsafe files are refused (#569, #570)', async () => {
  test.slow();

  const item = await fresh(`Documents ${RUN_ID}`);
  const route = `/wp-json/blueworx-forge/v1/work-items/${item.id}/documents`;
  const send = (name, mimeType, buffer) => admin.api.request.post(route, { headers: admin.api.headers, multipart: { document: { name, mimeType, buffer } } });

  // A web page and a script are refused, even when the browser says they are text or a PDF.
  expect((await send('page.html', 'text/plain', Buffer.from('<script>alert(1)</script>'))).status()).toBe(400);
  expect((await send('shell.php', 'application/pdf', Buffer.from('<?php echo 1;'))).status()).toBe(400);
  expect((await send('fake.pdf.php', 'application/pdf', Buffer.from('%PDF-1.4'))).status()).toBe(400);

  // Not signed in, no upload.
  const anon = await admin.context.browser().newContext({ baseURL: process.env.PLAYWRIGHT_BASE_URL });
  const refused = await anon.request.post(route, { multipart: { document: { name: 'a.txt', mimeType: 'text/plain', buffer: Buffer.from('hi') } } });
  expect([401, 403]).toContain(refused.status());

  const uploaded = await send('Brief notes.txt', 'application/octet-stream', Buffer.from('Notes for the task'));
  expect(uploaded.status(), await uploaded.text()).toBe(200);
  const withDoc = (await uploaded.json()).item;
  expect(withDoc.documents).toHaveLength(1);
  expect(withDoc.documents[0].name).toBe('Brief notes.txt');
  expect(withDoc.images).toEqual([]);

  // Kept private: not in the public media list, and stored under a name that is not the file's own.
  expect(withDoc.documents[0].url).not.toContain('Brief');
  const publicMedia = await anon.request.get('/wp-json/wp/v2/media?per_page=100');
  expect(JSON.stringify(await publicMedia.json())).not.toContain(withDoc.documents[0].url);

  const opened = await admin.api.request.get(withDoc.documents[0].url);
  expect(opened.status()).toBe(200);
  expect(await opened.text()).toBe('Notes for the task');

  // On the task screen, in one Attachments section with links and images.
  const page = await admin.context.newPage();
  await page.goto('/blueworx-forge/');
  await page.waitForSelector('[data-testid="bwx-board"]');
  await page.selectOption('[data-testid="bwx-client-choice"]', site.id);
  await page.getByTestId('bwx-card').filter({ hasText: `Documents ${RUN_ID}` }).click();
  const section = page.getByTestId('bwx-attachments');
  await expect(section).toBeVisible();
  // Its own section, not part of the Task card, and it folds like the others.
  await expect(page.getByTestId('bwx-task').getByTestId('bwx-attachments')).toHaveCount(0);
  await expect(section.getByTestId('bwx-section-attachments')).toHaveText('Attachments');
  await expect(section.getByTestId('bwx-documents')).toBeVisible();
  await expect(section.getByTestId('bwx-links')).toBeVisible();
  await expect(section.getByTestId('bwx-images')).toBeVisible();
  // Images, then documents, then links (#615).
  const order = await section.locator('[data-testid="bwx-images"], [data-testid="bwx-documents"], [data-testid="bwx-links"]').evaluateAll((parts) => parts.map((part) => part.dataset.testid));
  expect(order).toEqual(['bwx-images', 'bwx-documents', 'bwx-links']);
  await expect(section.getByTestId('bwx-document')).toHaveCount(1);
  await expect(section.getByRole('link', { name: 'Brief notes.txt' })).toHaveAttribute('href', withDoc.documents[0].url);

  await section.getByRole('button', { name: 'Remove Brief notes.txt' }).click();
  await expect(section.getByTestId('bwx-document')).toHaveCount(0, { timeout: 30_000 });
  expect((await admin.api.get(`/work-items/${item.id}`)).item.documents).toEqual([]);
  expect((await admin.api.request.get(withDoc.documents[0].url)).status()).toBe(404);

  await page.close();
  await anon.close();
});

test('a before-row takes you to its field, and a checklist counts what is ticked', async () => {
  test.slow();

  await fresh(`Go to ${RUN_ID}`);
  const page = await admin.context.newPage();
  await page.goto('/blueworx-forge/');
  await page.waitForSelector('[data-testid="bwx-board"]');
  await page.selectOption('[data-testid="bwx-client-choice"]', site.id);
  await page.getByTestId('bwx-card').filter({ hasText: `Go to ${RUN_ID}` }).click();
  await expect(page.getByTestId('bwx-save')).toBeVisible();

  // Fold Who and when away, then let the row unfold it and land on the seat.
  await page.getByTestId('bwx-section-assign').click();
  await expect(page.locator('#bwx-primary_user_id')).toBeHidden();
  await page.locator('[data-requirement="G-FUTURE-IDEA-5"] [data-testid="bwx-unmet-go"]').click();
  await expect(page.locator('#bwx-primary_user_id')).toBeVisible();
  await expect(page.locator('#bwx-primary_user_id')).toBeFocused();

  // No count until there is a line; then it says how many are ticked.
  await expect(page.getByTestId('bwx-checklist-count')).toHaveCount(0);
  await page.getByTestId('bwx-checklist-add').click();
  await page.getByTestId('bwx-checklist-text').first().fill('One thing');
  await expect(page.getByTestId('bwx-checklist-count')).toHaveText('0 of 1 done');
  await page.getByTestId('bwx-checklist-done').first().check();
  await expect(page.getByTestId('bwx-checklist-count')).toHaveText('1 of 1 done');

  await page.close();
});

test('work with something outstanding is on the standup from the day it is captured', async () => {
  const item = await fresh(`Early bird ${RUN_ID}`);
  const board = await admin.api.get('/standup');
  const card = board.cards.find((one) => 'gate-unmet' === one.rule && one.subject_id === item.id);

  expect(card, 'a captured item with unmet requirements is on the board').toBeTruthy();
});

// #409. The Designer decides whether a task goes through Design.
// #511. Design follows Up Next.
const TO_DESIGN = ['triage', 'documentation-period', 'up-next', 'design-process'];
// The design checks themselves, asked on leaving Design for Design Review (#736)
// and on leaving Design Review for the build; G-DESIGN-REVIEW-2 is the
// start-of-work hours check (#511).
const designRows = (detail, to) => detail.readiness[to].all.map((row) => row.id).filter((id) => id.startsWith('G-DESIGN') && 'G-DESIGN-REVIEW-2' !== id);

test('with no Designer a task skips Design altogether (#548)', async () => {
  test.slow();

  // The walker steps past Design for a task nobody designs, so this lands at Up Next.
  const atUpNext = await Forge.walkTo(admin.api, await fresh(`No designer ${RUN_ID}`), TO_DESIGN);
  expect(atUpNext.designer_id).toBe('');
  expect(atUpNext.stage).toBe('up-next');

  const detail = await admin.api.get(`/work-items/${atUpNext.id}`);
  expect(detail.available).toEqual(['in-development']);
  expect(designRows(detail, 'in-development')).toEqual([]);

  const moved = await Forge.walkTo(admin.api, atUpNext, ['in-development']);
  expect(moved.stage).toBe('in-development');
});

test('with a Designer a task waits at Design and then Design Review, and clearing the Designer lets it go', async () => {
  test.slow();

  const made = await fresh(`Designer ${RUN_ID}`);
  const designer = (await Forge.seatsFor(admin.api, made)).primary_user_id;
  const atDesign = await Forge.walkTo(admin.api, made, TO_DESIGN, { seats: { designer_id: designer } });
  expect(atDesign.stage).toBe('design-process');

  const detail = await admin.api.get(`/work-items/${atDesign.id}`);
  expect(detail.item.designer_id).toBe(designer);
  // #736. Design leads to Design Review, never straight to the build.
  expect(detail.available).toEqual(['design-review']);
  expect(designRows(detail, 'design-review')).toEqual(expect.arrayContaining(['G-DESIGN-2', 'G-DESIGN-3']));

  const inReview = await Forge.walkTo(admin.api, atDesign, ['design-review']);
  expect(inReview.stage).toBe('design-review');
  const reviewing = await admin.api.get(`/work-items/${inReview.id}`);
  expect(reviewing.available).toEqual(['in-development']);
  expect(designRows(reviewing, 'in-development')).toContain('G-DESIGN-REVIEW-1');

  const refused = await admin.api.post(`/work-items/${inReview.id}/transition`, { to: 'in-development', record_version: reviewing.item.record_version });
  expect(refused.status()).toBe(409);
  expect((await refused.json()).unmet.map((row) => row.id)).toContain('G-DESIGN-REVIEW-1');

  // Removing the Designer counts from then on.
  expect((await patch(inReview, { designer_id: '' })).status()).toBe(200);
  const cleared = await admin.api.get(`/work-items/${inReview.id}`);
  expect(designRows(cleared, 'in-development')).toEqual([]);

  const moved = await admin.api.post(`/work-items/${inReview.id}/transition`, { to: 'in-development', record_version: cleared.item.record_version });
  expect(moved.status(), await moved.text()).toBe(200);
});

test('a task with a Designer moves on once its design checks are done', async () => {
  test.slow();

  const made = await fresh(`Designed ${RUN_ID}`);
  const designer = (await Forge.seatsFor(admin.api, made)).primary_user_id;
  const atDesign = await Forge.walkTo(admin.api, made, TO_DESIGN, { seats: { designer_id: designer } });
  expect(atDesign.stage).toBe('design-process');

  const done = await Forge.walkTo(admin.api, atDesign, ['in-development']);
  expect(done.stage).toBe('in-development');
  expect(done.designer_id).toBe(designer);
});

test('a design sent back from Design Review needs a fresh approval (#736)', async () => {
  test.slow();

  const made = await fresh(`Re-approve ${RUN_ID}`);
  const designer = (await Forge.seatsFor(admin.api, made)).primary_user_id;
  const atDesign = await Forge.walkTo(admin.api, made, TO_DESIGN, { seats: { designer_id: designer } });

  // The design can only be approved from Design Review, not before it.
  const early = await admin.api.post(`/work-items/${atDesign.id}/gate`, { requirement: 'G-DESIGN-REVIEW-1', value: 'approved', evidence: '' });
  expect(early.status()).toBe(409);

  // Into review, and the reviewer's approval given.
  const reviewing = await Forge.walkTo(admin.api, atDesign, ['design-review']);
  const approved = await admin.api.post(`/work-items/${reviewing.id}/gate`, { requirement: 'G-DESIGN-REVIEW-1', value: 'approved', evidence: '', record_version: reviewing.record_version });
  expect(approved.status(), await approved.text()).toBe(200);
  const signed = await admin.api.get(`/work-items/${reviewing.id}`);
  expect(signed.readiness['in-development'].unmet.map((row) => row.id)).not.toContain('G-DESIGN-REVIEW-1');

  // Back to Design for changes, and on again to Design Review.
  const back = await admin.api.post(`/work-items/${reviewing.id}/return`, { to: 'design-process', reason: 'The header changes.', record_version: signed.item.record_version });
  expect(back.status(), await back.text()).toBe(200);
  const again = await Forge.walkTo(admin.api, (await back.json()).item, ['design-review']);
  expect(again.stage).toBe('design-review');

  // The old approval is not enough for the revised design.
  const revised = await admin.api.get(`/work-items/${again.id}`);
  expect(revised.readiness['in-development'].unmet.map((row) => row.id)).toContain('G-DESIGN-REVIEW-1');

  // An approval has to say which version of the task it is for.
  const unversioned = await admin.api.post(`/work-items/${again.id}/gate`, { requirement: 'G-DESIGN-REVIEW-1', value: 'approved', evidence: '' });
  expect(unversioned.status()).toBe(400);

  // And a panel left open from before cannot approve the revised one.
  const stale = await admin.api.post(`/work-items/${again.id}/gate`, { requirement: 'G-DESIGN-REVIEW-1', value: 'approved', evidence: '', record_version: signed.item.record_version });
  expect(stale.status()).toBe(409);
  const accepted = await admin.api.post(`/work-items/${again.id}/gate`, { requirement: 'G-DESIGN-REVIEW-1', value: 'approved', evidence: '', record_version: revised.item.record_version });
  expect(accepted.status(), await accepted.text()).toBe(200);
});
