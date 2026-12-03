import { test, expect } from '@playwright/test';
import * as Forge from './helpers/forge.js';

// Reminders (2026-09-25): a task on a day or over a few, for one or more
// people on a client, one copy each, on the calendar and in My tasks.

const RUN_ID = `${Date.now()}-${Math.floor(Math.random() * 1e6)}`;
const ADMIN_USER = process.env.WP_ADMIN_USER || 'admin';
const ADMIN_PASS = process.env.WP_ADMIN_PASS || 'admin';

function plus(date, days) {
  return new Date(Date.parse(`${date}T00:00:00Z`) + days * 86400000).toISOString().slice(0, 10);
}

test('a three-day reminder gives each person a copy, and edits reach only the unticked one', async ({ browser, baseURL }) => {
  test.slow();

  const admin = await Forge.signedIn(browser, baseURL, ADMIN_USER, ADMIN_PASS);
  const { client, site } = await Forge.makeSite(admin.api, 'Remind', RUN_ID);
  const today = (await admin.api.get('/standup')).today;
  const one = await Forge.makePerson(admin.api, client.id, 'staff', 'remindera');
  const two = await Forge.makePerson(admin.api, client.id, 'staff', 'reminderb');
  const title = `Renew the domain ${RUN_ID}`;

  const made = await admin.api.post('/reminders', {
    client_site_id: site.id,
    title,
    assignees: [one.id, two.id],
    starts_on: today,
    ends_on: plus(today, 2),
  });
  expect(made.status(), await made.text()).toBe(200);
  const reminder = (await made.json()).reminder;
  expect(reminder.id.startsWith('rem_')).toBe(true);
  expect(reminder.copies).toHaveLength(2);
  expect(reminder.category).toBe('general');

  const badType = await admin.api.post('/reminders', {
    client_site_id: site.id,
    title: `Bad type ${RUN_ID}`,
    assignees: [one.id],
    starts_on: today,
    category: 'party',
  });
  expect(badType.status()).toBe(400);
  expect((await badType.json()).data.fields.category).toBe('Pick a type.');

  const work = await admin.api.get(`/work-items?client_site_id=${site.id}`);
  const tasks = work.items.filter((item) => item.title === title);
  expect(tasks).toHaveLength(2);
  for (const task of tasks) {
    expect(task.assignees).toHaveLength(1);
    expect(task.planned_start).toBe(today);
    expect(task.planned_due).toBe(plus(today, 2));
    expect(task.commercial_class).toBe('free-general');
    expect(task.stage).toBe('up-next');
  }
  const mine = tasks.find((task) => task.assignees[0] === one.id);
  const theirs = tasks.find((task) => task.assignees[0] === two.id);

  // Person one ticks theirs; it is done, the other is untouched.
  const asOne = await Forge.signedIn(browser, baseURL, one.login, Forge.PASSWORD);
  const ticked = await asOne.api.post(`/work-items/${mine.id}/tick`, { done: true });
  expect(ticked.status(), await ticked.text()).toBe(200);
  expect((await admin.api.get(`/work-items/${theirs.id}`)).item.stage).toBe('up-next');

  // An edit renames and re-dates only the copy nobody ticked, and never makes more.
  const edited = await admin.api.patch(`/reminders/${reminder.id}`, {
    title: `${title} (moved)`,
    starts_on: plus(today, 1),
    ends_on: plus(today, 3),
    record_version: reminder.record_version,
  });
  expect(edited.status(), await edited.text()).toBe(200);
  expect((await admin.api.get(`/work-items/${mine.id}`)).item.title).toBe(title);
  const moved = (await admin.api.get(`/work-items/${theirs.id}`)).item;
  expect(moved.title).toBe(`${title} (moved)`);
  expect(moved.planned_start).toBe(plus(today, 1));
  await admin.api.post('/recurring/run', {});
  const after = await admin.api.get(`/work-items?client_site_id=${site.id}`);
  expect(after.items.filter((item) => item.title.startsWith(title))).toHaveLength(2);

  // Deleting removes the unticked copy and keeps the ticked one.
  const removed = await admin.api.del(`/reminders/${reminder.id}`);
  expect(removed.status(), await removed.text()).toBe(200);
  const left = (await admin.api.get(`/work-items?client_site_id=${site.id}`)).items.filter((item) => item.title.startsWith(title));
  expect(left.map((item) => item.id)).toEqual([mine.id]);
});

test('a title that looks like a script does not reach a copy as live HTML', async ({ browser, baseURL }) => {
  const admin = await Forge.signedIn(browser, baseURL, ADMIN_USER, ADMIN_PASS);
  const { client, site } = await Forge.makeSite(admin.api, 'RemindXss', RUN_ID);
  const today = (await admin.api.get('/standup')).today;
  const person = await Forge.makePerson(admin.api, client.id, 'staff', 'remindxss');
  const title = `<img src=x onerror=alert(1)> ${RUN_ID}`;

  const made = await admin.api.post('/reminders', {
    client_site_id: site.id,
    title,
    assignees: [person.id],
    starts_on: today,
  });
  expect(made.status(), await made.text()).toBe(200);
  const reminder = (await made.json()).reminder;
  const copyId = reminder.copies[0].item_id;

  const item = (await admin.api.get(`/work-items/${copyId}`)).item;
  expect(item.problem).not.toContain('<img');
});

test('only the author or an administrator changes a reminder, and only on a client they reach', async ({ browser, baseURL }) => {
  test.slow();

  const admin = await Forge.signedIn(browser, baseURL, ADMIN_USER, ADMIN_PASS);
  const { client, site } = await Forge.makeSite(admin.api, 'RemindAuth', RUN_ID);
  const elsewhere = await Forge.makeSite(admin.api, 'RemindElse', RUN_ID);
  const today = (await admin.api.get('/standup')).today;
  const author = await Forge.makePerson(admin.api, client.id, 'staff', 'remauthor');
  const other = await Forge.makePerson(admin.api, client.id, 'staff', 'remother');

  const asAuthor = await Forge.signedIn(browser, baseURL, author.login, Forge.PASSWORD);
  const made = await asAuthor.api.post('/reminders', { client_site_id: site.id, title: `Theirs ${RUN_ID}`, assignees: [other.id], starts_on: today });
  expect(made.status(), await made.text()).toBe(200);
  const reminder = (await made.json()).reminder;
  expect(reminder.can_edit).toBe(true);

  const outside = await asAuthor.api.post('/reminders', { client_site_id: elsewhere.site.id, title: 'No', assignees: [other.id], starts_on: today });
  expect(outside.status()).toBe(400);
  expect((await outside.json()).data.fields.client_site_id).toBe('Choose a client.');

  const asOther = await Forge.signedIn(browser, baseURL, other.login, Forge.PASSWORD);
  const listed = (await asOther.api.get('/reminders')).reminders.find((one) => one.id === reminder.id);
  expect(listed.can_edit).toBe(false);
  const refused = await asOther.api.patch(`/reminders/${reminder.id}`, { title: 'Mine now', record_version: reminder.record_version });
  expect(refused.status()).toBe(403);

  const early = await asAuthor.api.patch(`/reminders/${reminder.id}`, { ends_on: plus(today, -1), record_version: reminder.record_version });
  expect(early.status()).toBe(400);
  expect((await early.json()).data.fields.ends_on).toBe('The end date is before the start date.');
});

test('the calendar shows a reminder as a Reminder, over its days', async ({ browser, baseURL }) => {
  const admin = await Forge.signedIn(browser, baseURL, ADMIN_USER, ADMIN_PASS);
  const { client, site } = await Forge.makeSite(admin.api, 'RemindCal', RUN_ID);
  const today = (await admin.api.get('/standup')).today;
  const person = await Forge.makePerson(admin.api, client.id, 'staff', 'remcal');

  for (const [title, ends, category] of [[`Span ${RUN_ID}`, plus(today, 2), 'campaign'], [`One day ${RUN_ID}`, '', undefined]]) {
    const body = { client_site_id: site.id, title, assignees: [person.id], starts_on: plus(today, 1), ends_on: ends };
    if (category) {
      body.category = category;
    }
    const made = await admin.api.post('/reminders', body);
    expect(made.status(), await made.text()).toBe(200);
  }

  // A window that starts inside the span still finds it.
  const feed = await admin.api.get(`/calendar?from=${plus(today, 2)}&to=${plus(today, 5)}`);
  const span = feed.entries.filter((entry) => entry.title === `Span ${RUN_ID}`);
  expect(span).toHaveLength(1);
  expect(span[0].kind).toBe('reminder');
  expect(span[0].label).toBe('Reminder');
  expect(span[0].date).toBe(plus(today, 1));
  expect(span[0].ends_on).toBe(plus(today, 2));
  expect(span[0].detail).toBe('Campaign · To do');

  const whole = await admin.api.get(`/calendar?from=${today}&to=${plus(today, 5)}`);
  const single = whole.entries.find((entry) => entry.title === `One day ${RUN_ID}`);
  expect(single.kind).toBe('reminder');
  expect(single.ends_on).toBe('');
  expect(single.detail).toBe('General · To do');
  expect(whole.entries.some((entry) => 'recurring' === entry.kind && entry.title.includes(RUN_ID))).toBe(false);

  // A reminder for two people is one entry, not one per copy.
  const one = await Forge.makePerson(admin.api, client.id, 'staff', 'remcalone');
  const two = await Forge.makePerson(admin.api, client.id, 'staff', 'remcaltwo');
  const pairTitle = `Pair ${RUN_ID}`;
  const pairMade = await admin.api.post('/reminders', { client_site_id: site.id, title: pairTitle, assignees: [one.id, two.id], starts_on: plus(today, 1) });
  expect(pairMade.status(), await pairMade.text()).toBe(200);

  const beforeTick = await admin.api.get(`/calendar?from=${today}&to=${plus(today, 5)}`);
  const pairEntry = beforeTick.entries.find((entry) => entry.title === pairTitle);
  expect(pairEntry.kind).toBe('reminder');
  expect(pairEntry.people.sort()).toEqual([one.id, two.id].sort());
  expect(pairEntry.detail).toBe('General · To do');

  const work = await admin.api.get(`/work-items?client_site_id=${site.id}`);
  const mine = work.items.find((item) => item.title === pairTitle && item.assignees[0] === one.id);
  const asOne = await Forge.signedIn(browser, baseURL, one.login, Forge.PASSWORD);
  const ticked = await asOne.api.post(`/work-items/${mine.id}/tick`, { done: true });
  expect(ticked.status(), await ticked.text()).toBe(200);

  const afterTick = await admin.api.get(`/calendar?from=${today}&to=${plus(today, 5)}`);
  const pairAfter = afterTick.entries.find((entry) => entry.title === pairTitle);
  expect(pairAfter.detail).toBe('General · 1 of 2 done');
});

test('in My tasks a reminder waits by its start, then sits in Today until ticked', async ({ browser, baseURL }) => {
  test.slow();

  const admin = await Forge.signedIn(browser, baseURL, ADMIN_USER, ADMIN_PASS);
  const { client, site } = await Forge.makeSite(admin.api, 'RemindMine', RUN_ID);
  const today = (await admin.api.get('/standup')).today;
  const person = await Forge.makePerson(admin.api, client.id, 'staff', 'remmine');

  const reminders = [
    [`Started ${RUN_ID}`, plus(today, -2), plus(today, 20)],
    [`In five ${RUN_ID}`, plus(today, 5), ''],
    [`In ten ${RUN_ID}`, plus(today, 10), plus(today, 12)],
  ];
  for (const [title, starts, ends] of reminders) {
    const made = await admin.api.post('/reminders', { client_site_id: site.id, title, assignees: [person.id], starts_on: starts, ends_on: ends });
    expect(made.status(), await made.text()).toBe(200);
  }

  const me = await Forge.signedIn(browser, baseURL, person.login, Forge.PASSWORD);
  const page = await me.context.newPage();
  await page.goto('/blueworx-forge/#screen=mytasks');
  const table = page.getByTestId('bwx-mytasks-table');
  await expect(table).toBeVisible({ timeout: 60_000 });

  // Today (the default): the one that has started, though it is not due for weeks.
  await expect(page.getByTestId('bwx-mytasks').locator('tbody tr', { hasText: `Started ${RUN_ID}` })).toHaveCount(1);
  await expect(table).not.toContainText(`In five ${RUN_ID}`);
  await expect(table).not.toContainText(`In ten ${RUN_ID}`);

  await table.getByRole('button', { name: /^Next seven days/ }).click();
  await expect(table.locator('tbody tr', { hasText: `In five ${RUN_ID}` })).toHaveCount(1);

  await table.getByRole('button', { name: /^Further out/ }).click();
  await expect(table.locator('tbody tr', { hasText: `In ten ${RUN_ID}` })).toHaveCount(1);

  await table.getByRole('button', { name: /^Everything/ }).click();
  for (const [title] of reminders) {
    await expect(table.locator('tbody tr', { hasText: title })).toHaveCount(1);
  }
  await page.close();
});

test('anyone on the team adds a reminder from its page', async ({ browser, baseURL }) => {
  test.slow();

  const admin = await Forge.signedIn(browser, baseURL, ADMIN_USER, ADMIN_PASS);
  const { client, site } = await Forge.makeSite(admin.api, 'RemindPage', RUN_ID);
  const today = (await admin.api.get('/standup')).today;
  const person = await Forge.makePerson(admin.api, client.id, 'staff', 'rempage');
  const title = `From the page ${RUN_ID}`;

  const me = await Forge.signedIn(browser, baseURL, person.login, Forge.PASSWORD);
  const page = await me.context.newPage();
  await page.goto('/blueworx-forge/');
  await page.getByTestId('bwx-screen-reminders').click();
  await expect(page.getByTestId('bwx-reminders')).toBeVisible({ timeout: 60_000 });

  await page.getByTestId('bwx-reminders-add').click();
  await page.getByTestId('bwx-reminder-title').fill(title);
  await page.getByTestId('bwx-reminder-client').selectOption(site.id);
  await page.getByTestId(`bwx-reminder-person-${person.id}`).check();
  await page.getByTestId('bwx-reminder-starts').fill(plus(today, 1));
  await page.getByTestId('bwx-reminder-ends').fill(plus(today, 3));
  await page.getByTestId('bwx-reminder-category').selectOption('deadline');
  await page.getByTestId('bwx-reminder-save').click();

  const row = page.getByTestId('bwx-reminders-table').locator('tbody tr', { hasText: title });
  await expect(row).toHaveCount(1, { timeout: 30_000 });
  await expect(row).toContainText(client.display_name);
  await expect(row).toContainText('0 of 1 done');
  await expect(row).toContainText('Deadline');

  // Its author may edit it.
  await expect(row.getByTestId('bwx-reminder-edit')).toBeVisible();
  await page.close();
});

test('a reminder added on its page is titled with its type in front', async ({ browser, baseURL }) => {
  test.slow();

  const admin = await Forge.signedIn(browser, baseURL, ADMIN_USER, ADMIN_PASS);
  const { client, site } = await Forge.makeSite(admin.api, 'RemindPrefix', RUN_ID);
  const today = (await admin.api.get('/standup')).today;
  const person = await Forge.makePerson(admin.api, client.id, 'staff', 'remprefix');
  const title = `Catch up ${RUN_ID}`;

  const me = await Forge.signedIn(browser, baseURL, person.login, Forge.PASSWORD);
  const page = await me.context.newPage();
  await page.goto('/blueworx-forge/#screen=reminders');
  await expect(page.getByTestId('bwx-reminders')).toBeVisible({ timeout: 60_000 });

  await page.getByTestId('bwx-reminders-add').click();
  await page.getByTestId('bwx-reminder-title').fill(title);
  await page.getByTestId('bwx-reminder-client').selectOption(site.id);
  await page.getByTestId(`bwx-reminder-person-${person.id}`).check();
  await page.getByTestId('bwx-reminder-starts').fill(today);
  await page.getByTestId('bwx-reminder-save').click();

  const saved = async () => (await admin.api.get('/reminders')).reminders.find((one) => one.client_site_id === site.id);
  await expect.poll(async () => (await saved())?.title, { timeout: 30_000 }).toBe(`General: ${title}`);

  // Edit opens the same panel as anywhere else (#662): the bare title, and a
  // new type replaces the old prefix.
  const row = page.getByTestId('bwx-reminders-table').locator('tbody tr', { hasText: title });
  await row.getByTestId('bwx-reminder-edit').click();
  const task = page.getByTestId('bwx-panel').getByTestId('bwx-task');
  await expect(task.getByTestId('bwx-reminder-title')).toHaveValue(title, { timeout: 30_000 });
  await expect(page.getByTestId('bwx-reminder-form')).toHaveCount(0);
  await task.getByTestId('bwx-reminder-category').selectOption('sales');
  await page.getByTestId('bwx-save').click();
  await expect.poll(async () => (await saved())?.title, { timeout: 30_000 }).toBe(`Sales: ${title}`);
  await page.close();
});

test('Sales and Finance are reminder types, and the type still shows after a reload', async ({ browser, baseURL }) => {
  test.slow();

  const admin = await Forge.signedIn(browser, baseURL, ADMIN_USER, ADMIN_PASS);
  const { client, site } = await Forge.makeSite(admin.api, 'RemindSalesFin', RUN_ID);
  const today = (await admin.api.get('/standup')).today;
  const person = await Forge.makePerson(admin.api, client.id, 'staff', 'remsalesfin');
  const salesTitle = `Sales one ${RUN_ID}`;
  const financeTitle = `Finance one ${RUN_ID}`;

  for (const [title, category] of [[salesTitle, 'sales'], [financeTitle, 'finance']]) {
    const made = await admin.api.post('/reminders', { client_site_id: site.id, title, assignees: [person.id], starts_on: today, category });
    expect(made.status(), await made.text()).toBe(200);
    expect((await made.json()).reminder.category).toBe(category);
  }

  const me = await Forge.signedIn(browser, baseURL, person.login, Forge.PASSWORD);
  const page = await me.context.newPage();
  await page.goto('/blueworx-forge/');
  await page.getByTestId('bwx-screen-reminders').click();
  await expect(page.getByTestId('bwx-reminders')).toBeVisible({ timeout: 60_000 });

  const table = page.getByTestId('bwx-reminders-table');
  await expect(table.locator('tbody tr', { hasText: salesTitle })).toContainText('Sales');
  await expect(table.locator('tbody tr', { hasText: financeTitle })).toContainText('Finance');

  // A bare reload lands on the default screen, so land on Reminders by its hash first.
  await page.goto('/blueworx-forge/#screen=reminders');
  await page.reload();
  await expect(page.getByTestId('bwx-reminders')).toBeVisible({ timeout: 60_000 });
  await expect(table.locator('tbody tr', { hasText: salesTitle })).toContainText('Sales');
  await expect(table.locator('tbody tr', { hasText: financeTitle })).toContainText('Finance');
  await page.close();
});

test('only staff add a reminder, and only for people on its client', async ({ browser, baseURL }) => {
  test.slow();

  const admin = await Forge.signedIn(browser, baseURL, ADMIN_USER, ADMIN_PASS);
  const { client, site } = await Forge.makeSite(admin.api, 'RemindWho', RUN_ID);
  const elsewhere = await Forge.makeSite(admin.api, 'RemindWhoElse', RUN_ID);
  const today = (await admin.api.get('/standup')).today;
  const staff = await Forge.makePerson(admin.api, client.id, 'staff', 'remwhostaff');
  const outsider = await Forge.makePerson(admin.api, elsewhere.client.id, 'staff', 'remwhoout');
  const offClient = 'Everyone on a reminder must work on its client.';

  // A client's own people reach their site, and still add no work to it.
  for (const role of ['client_viewer', 'client_admin']) {
    const theirs = await Forge.makePerson(admin.api, client.id, role, `remwho${role.replace('_', '')}`);
    const asThem = await Forge.signedIn(browser, baseURL, theirs.login, Forge.PASSWORD);
    const refused = await asThem.api.post('/reminders', { client_site_id: site.id, title: `Not theirs ${RUN_ID}`, assignees: [staff.id], starts_on: today });
    expect(refused.status(), `${role}: ${await refused.text()}`).toBe(403);

    // Recurring tasks are the studio's own business, not a client's.
    // Since #406 they are kept out of the studio altogether.
    const recurring = await asThem.api.request.get('/wp-json/blueworx-forge/v1/recurring', { headers: asThem.api.headers });
    expect(recurring.status(), role).toBe(403);
    await asThem.context.close();
  }

  // Nobody off the client, and nobody who does not exist, is put on one.
  for (const assignees of [[staff.id, outsider.id], ['usr_nobody0000']]) {
    const refused = await admin.api.post('/reminders', { client_site_id: site.id, title: `Off client ${RUN_ID}`, assignees, starts_on: today });
    expect(refused.status(), await refused.text()).toBe(400);
    expect((await refused.json()).data.fields.assignees).toBe(offClient);
  }

  const made = await admin.api.post('/reminders', { client_site_id: site.id, title: `On client ${RUN_ID}`, assignees: [staff.id], starts_on: today });
  expect(made.status(), await made.text()).toBe(200);
  const reminder = (await made.json()).reminder;

  const moved = await admin.api.patch(`/reminders/${reminder.id}`, { assignees: [outsider.id], record_version: reminder.record_version });
  expect(moved.status(), await moved.text()).toBe(400);
  expect((await moved.json()).data.fields.assignees).toBe(offClient);

  // Staff on another client cannot change or delete it.
  const asOutsider = await Forge.signedIn(browser, baseURL, outsider.login, Forge.PASSWORD);
  const patched = await asOutsider.api.patch(`/reminders/${reminder.id}`, { title: 'Mine now', record_version: reminder.record_version });
  expect(patched.status()).toBe(404);
  const deleted = await asOutsider.api.del(`/reminders/${reminder.id}`);
  expect(deleted.status()).toBe(404);
  await asOutsider.context.close();

  // A reminder is changed through /reminders, never /recurring.
  const viaRecurring = await admin.api.patch(`/recurring/${reminder.id}`, { title: 'Sideways', record_version: reminder.record_version });
  expect(viaRecurring.status()).toBe(404);
  const endedViaRecurring = await admin.api.del(`/recurring/${reminder.id}`);
  expect(endedViaRecurring.status()).toBe(404);

  const still = (await admin.api.get('/reminders')).reminders.find((one) => one.id === reminder.id);
  expect(still.title).toBe(`On client ${RUN_ID}`);
  expect(still.copies).toHaveLength(1);
});

test('a reminder everybody has ticked leaves the list until "Show completed" is pressed', async ({ browser, baseURL }) => {
  test.slow();

  const admin = await Forge.signedIn(browser, baseURL, ADMIN_USER, ADMIN_PASS);
  const { client, site } = await Forge.makeSite(admin.api, 'RemindDone', RUN_ID);
  const today = (await admin.api.get('/standup')).today;
  const person = await Forge.makePerson(admin.api, client.id, 'staff', 'remdone');
  const finished = `All ticked ${RUN_ID}`;
  const open = `Still open ${RUN_ID}`;

  for (const title of [finished, open]) {
    const made = await admin.api.post('/reminders', { client_site_id: site.id, title, assignees: [person.id], starts_on: today });
    expect(made.status(), await made.text()).toBe(200);
  }
  const work = await admin.api.get(`/work-items?client_site_id=${site.id}`);
  const copy = work.items.find((item) => item.title === finished);
  const asPerson = await Forge.signedIn(browser, baseURL, person.login, Forge.PASSWORD);
  const ticked = await asPerson.api.post(`/work-items/${copy.id}/tick`, { done: true });
  expect(ticked.status(), await ticked.text()).toBe(200);

  const page = await admin.context.newPage();
  await page.goto('/blueworx-forge/');
  await page.getByTestId('bwx-screen-reminders').click();
  await expect(page.getByTestId('bwx-reminders')).toBeVisible({ timeout: 60_000 });

  const rows = page.getByTestId('bwx-reminders-table').locator('tbody tr');
  await expect(rows.filter({ hasText: open })).toHaveCount(1, { timeout: 30_000 });
  await expect(rows.filter({ hasText: finished })).toHaveCount(0);

  await page.getByTestId('bwx-reminders-completed').click();
  await expect(rows.filter({ hasText: finished })).toHaveCount(1);
  await expect(rows.filter({ hasText: finished })).toContainText('1 of 1 done');
  await expect(rows.filter({ hasText: open })).toHaveCount(1);

  await page.getByTestId('bwx-reminders-completed').click();
  await expect(rows.filter({ hasText: finished })).toHaveCount(0);
  await page.close();
});

// #573. A reminder's time: everyone on it carries the full time, on its first day.
async function hoursByDay(api, personId, from, to, itemIds) {
  const answer = await api.get(`/capacity/person/${personId}?from=${from}&to=${to}`);
  const byDay = {};
  for (const one of answer.allocations.filter((allocation) => itemIds.includes(allocation.item_id))) {
    for (const [date, hours] of Object.entries(one.by_day)) {
      byDay[date] = (byDay[date] ?? 0) + hours;
    }
  }
  return byDay;
}

test('a 30-minute reminder for two people adds 30 minutes to each of them on its day', async ({ browser, baseURL }) => {
  test.slow();

  const admin = await Forge.signedIn(browser, baseURL, ADMIN_USER, ADMIN_PASS);
  const { client, site } = await Forge.makeSite(admin.api, 'RemindTime', RUN_ID);
  const today = (await admin.api.get('/standup')).today;
  const one = await Forge.makePerson(admin.api, client.id, 'staff', 'remtimea');
  const two = await Forge.makePerson(admin.api, client.id, 'staff', 'remtimeb');
  await Forge.setHours(admin.api, one.id, 8);
  await Forge.setHours(admin.api, two.id, 8);
  const title = `Check the ads ${RUN_ID}`;

  // Added on its page, with a time picked.
  const page = await admin.context.newPage();
  await page.goto('/blueworx-forge/#screen=reminders');
  await expect(page.getByTestId('bwx-reminders')).toBeVisible({ timeout: 60_000 });
  await page.getByTestId('bwx-reminders-add').click();
  await page.getByTestId('bwx-reminder-title').fill(title);
  await page.getByTestId('bwx-reminder-client').selectOption(site.id);
  await page.getByTestId(`bwx-reminder-person-${one.id}`).check();
  await page.getByTestId(`bwx-reminder-person-${two.id}`).check();
  await page.getByTestId('bwx-reminder-starts').fill(plus(today, 1));
  await page.getByTestId('bwx-reminder-ends').fill(plus(today, 3));
  await page.getByLabel('Time each (optional)').selectOption({ label: '30 min' });
  await page.getByTestId('bwx-reminder-save').click();

  const row = page.getByTestId('bwx-reminders-table').locator('tbody tr', { hasText: title });
  await expect(row).toHaveCount(1, { timeout: 30_000 });
  await expect(row).toContainText('30 min');
  await page.close();

  const reminder = (await admin.api.get('/reminders')).reminders.find((r) => r.client_site_id === site.id);
  expect(reminder.hours_each).toBe(0.5);
  const copies = reminder.copies.map((copy) => copy.item_id);
  expect(copies).toHaveLength(2);

  // Each of them carries the full 30 minutes, all on the first day.
  for (const person of [one, two]) {
    expect(await hoursByDay(admin.api, person.id, today, plus(today, 6), copies)).toEqual({ [plus(today, 1)]: 0.5 });
  }

  // A new time reaches the copies; no time at all counts as nothing.
  const longer = await admin.api.patch(`/reminders/${reminder.id}`, { hours_each: '1', record_version: reminder.record_version });
  expect(longer.status(), await longer.text()).toBe(200);
  expect(await hoursByDay(admin.api, one.id, today, plus(today, 6), copies)).toEqual({ [plus(today, 1)]: 1 });

  const none = await admin.api.patch(`/reminders/${reminder.id}`, { hours_each: '', record_version: (await longer.json()).reminder.record_version });
  expect(none.status(), await none.text()).toBe(200);
  expect(await hoursByDay(admin.api, two.id, today, plus(today, 6), copies)).toEqual({});

  const tooLong = await admin.api.post('/reminders', { client_site_id: site.id, title: `Too long ${RUN_ID}`, assignees: [one.id], starts_on: today, hours_each: 6 });
  expect(tooLong.status()).toBe(400);
  expect((await tooLong.json()).data.fields.hours_each).toBe('Pick a time from the list.');
});

// #574. Convert to task. #612: the reminder then leaves reminders altogether.
test('converting a reminder makes a task with its title, client, people and time, and the reminder goes', async ({ browser, baseURL }) => {
  test.slow();

  const admin = await Forge.signedIn(browser, baseURL, ADMIN_USER, ADMIN_PASS);
  const { client, site } = await Forge.makeSite(admin.api, 'RemindConvert', RUN_ID);
  const today = (await admin.api.get('/standup')).today;
  const one = await Forge.makePerson(admin.api, client.id, 'staff', 'remconva');
  const two = await Forge.makePerson(admin.api, client.id, 'staff', 'remconvb');
  const three = await Forge.makePerson(admin.api, client.id, 'staff', 'remconvc');
  await Forge.setHours(admin.api, two.id, 8);
  const title = `General: Plan the launch ${RUN_ID}`;

  const made = await admin.api.post('/reminders', {
    client_site_id: site.id,
    title,
    assignees: [one.id, two.id, three.id],
    starts_on: plus(today, 1),
    hours_each: 1,
  });
  expect(made.status(), await made.text()).toBe(200);
  const reminder = (await made.json()).reminder;
  const copyOf = (person) => reminder.copies.find((copy) => copy.person === person.id).item_id;

  // Person one has already done theirs.
  const asOne = await Forge.signedIn(browser, baseURL, one.login, Forge.PASSWORD);
  expect((await asOne.api.post(`/work-items/${copyOf(one)}/tick`, { done: true })).status()).toBe(200);

  const page = await admin.context.newPage();
  await page.goto('/blueworx-forge/#screen=reminders');
  await expect(page.getByTestId('bwx-reminders')).toBeVisible({ timeout: 60_000 });
  const row = page.getByTestId('bwx-reminders-table').locator('tbody tr', { hasText: title });
  await expect(row).toHaveCount(1, { timeout: 30_000 });
  page.once('dialog', (dialog) => dialog.accept());
  await row.getByTestId('bwx-reminder-convert').click();

  // The new task opens, and the reminder is gone from the list, completed ones included.
  await expect(page.getByTestId('bwx-panel')).toContainText(title, { timeout: 30_000 });
  await page.keyboard.press('Escape');
  await expect(row).toHaveCount(0, { timeout: 30_000 });
  await page.getByTestId('bwx-reminders-completed').click();
  await expect(row).toHaveCount(0);
  await page.close();

  const work = (await admin.api.get(`/work-items?client_site_id=${site.id}`)).items;
  const tasks = work.filter((item) => item.title === title && '' === (item.recurring_id ?? ''));
  expect(tasks, 'one task of its own').toHaveLength(1);
  const task = tasks[0];
  expect(task.client_site_id).toBe(site.id);
  expect([...task.assignees].sort()).toEqual([two.id, three.id].sort());
  expect(task.hours_each).toBe(1);
  expect(task.stage).toBe('up-next');
  expect(task.planned_due).toBe(plus(today, 1));

  // The open copies closed into it; the ticked one is as it was.
  for (const person of [two, three]) {
    const copy = (await admin.api.get(`/work-items/${copyOf(person)}`)).item;
    expect(copy.terminal_outcome).toBe('cancelled');
    expect(copy.duplicate_of).toBe(task.id);
  }
  expect((await admin.api.get(`/work-items/${copyOf(one)}`)).item.terminal_outcome).toBe('');

  // The time is counted once, on the task.
  expect(await hoursByDay(admin.api, two.id, today, plus(today, 6), [task.id, ...reminder.copies.map((copy) => copy.item_id)])).toEqual({ [plus(today, 1)]: 1 });

  // The reminder is no longer listed; person one keeps theirs, ticked.
  expect((await admin.api.get('/reminders')).reminders.find((r) => r.id === reminder.id)).toBeUndefined();
  expect(Object.keys((await admin.api.get(`/work-items/${copyOf(one)}`)).item.ticks)).toEqual([one.id]);

  // The calendar leaves the converted copies out: only person one's, done.
  const feed = await admin.api.get(`/calendar?from=${today}&to=${plus(today, 5)}`);
  const entry = feed.entries.find((each) => 'reminder' === each.kind && each.title === title);
  expect(entry.people).toEqual([one.id]);
  expect(entry.detail).toBe('General · Done');

  // Gone, so there is nothing left to edit or convert.
  const renamed = await admin.api.patch(`/reminders/${reminder.id}`, { title: `${title} again`, record_version: reminder.record_version });
  expect(renamed.status()).toBe(404);
  const again = await admin.api.post(`/reminders/${reminder.id}/convert`, {});
  expect(again.status()).toBe(404);
});

// #612. Reminders turned into tasks before this change leave the list too.
test('a reminder whose open copies all became a task is not listed', async ({ browser, baseURL }) => {
  test.slow();

  const admin = await Forge.signedIn(browser, baseURL, ADMIN_USER, ADMIN_PASS);
  const { client, site } = await Forge.makeSite(admin.api, 'RemindOldConvert', RUN_ID);
  const today = (await admin.api.get('/standup')).today;
  const person = await Forge.makePerson(admin.api, client.id, 'staff', 'remoldconv');

  const made = await admin.api.post('/reminders', { client_site_id: site.id, title: `Old convert ${RUN_ID}`, assignees: [person.id], starts_on: today });
  expect(made.status(), await made.text()).toBe(200);
  const reminder = (await made.json()).reminder;
  const task = (await (await Forge.makeItem(admin.api, site.id, { title: `Its task ${RUN_ID}` })).json()).item;

  // Closed into a task the way a convert did, leaving the reminder itself as it was.
  const copy = (await admin.api.get(`/work-items/${reminder.copies[0].item_id}`)).item;
  const ended = await admin.api.post(`/work-items/${copy.id}/outcome`, { outcome: 'cancelled', reason: 'Turned into a task.', duplicate_of: task.id, record_version: copy.record_version });
  expect(ended.status(), await ended.text()).toBe(200);

  expect((await admin.api.get('/reminders')).reminders.find((r) => r.id === reminder.id)).toBeUndefined();
});

// #611. Both dates are optional.
test('a reminder may have no dates, or only an end, and My tasks files it to match', async ({ browser, baseURL }) => {
  test.slow();

  const admin = await Forge.signedIn(browser, baseURL, ADMIN_USER, ADMIN_PASS);
  const { client, site } = await Forge.makeSite(admin.api, 'RemindNoDate', RUN_ID);
  const today = (await admin.api.get('/standup')).today;
  const person = await Forge.makePerson(admin.api, client.id, 'staff', 'remnodate');
  const undated = `Whenever ${RUN_ID}`;
  const byEnd = `By the end ${RUN_ID}`;

  const none = await admin.api.post('/reminders', { client_site_id: site.id, title: undated, assignees: [person.id], hours_each: 1 });
  expect(none.status(), await none.text()).toBe(200);
  const noneCopy = (await admin.api.get(`/work-items/${(await none.json()).reminder.copies[0].item_id}`)).item;
  expect(noneCopy.planned_start).toBe('');
  expect(noneCopy.planned_due).toBe('');

  const end = await admin.api.post('/reminders', { client_site_id: site.id, title: byEnd, assignees: [person.id], ends_on: plus(today, 5) });
  expect(end.status(), await end.text()).toBe(200);
  const endCopy = (await admin.api.get(`/work-items/${(await end.json()).reminder.copies[0].item_id}`)).item;
  expect(endCopy.planned_start).toBe(today);
  expect(endCopy.planned_due).toBe(plus(today, 5));

  // The undated one takes nobody's time on any day, and is not on the calendar.
  expect(await hoursByDay(admin.api, person.id, today, plus(today, 6), [noneCopy.id])).toEqual({});
  const feed = await admin.api.get(`/calendar?from=${today}&to=${plus(today, 6)}`);
  expect(feed.entries.some((each) => each.title === undated)).toBe(false);
  expect(feed.entries.some((each) => each.title === byEnd)).toBe(true);

  const me = await Forge.signedIn(browser, baseURL, person.login, Forge.PASSWORD);
  const page = await me.context.newPage();
  await page.goto('/blueworx-forge/#screen=mytasks');
  const table = page.getByTestId('bwx-mytasks-table');
  await expect(table).toBeVisible({ timeout: 60_000 });

  // Only an end: Today until it is ticked. No dates: a No date group of its own.
  await expect(page.getByTestId('bwx-mytasks').locator('tbody tr', { hasText: byEnd })).toHaveCount(1);
  await expect(table).not.toContainText(undated);
  await table.getByRole('button', { name: /^No date/ }).click();
  await expect(table.locator('tbody tr', { hasText: undated })).toHaveCount(1);
  await expect(table).not.toContainText(byEnd);

  // On the Reminders page each says when it is, and one can be added with no dates.
  // Through about:blank, as a change of hash alone does not load the page again.
  await page.goto('about:blank');
  await page.goto('/blueworx-forge/#screen=reminders');
  const list = page.getByTestId('bwx-reminders-table');
  await expect(list.locator('tbody tr', { hasText: undated })).toContainText('No date', { timeout: 60_000 });
  await expect(list.locator('tbody tr', { hasText: byEnd })).toContainText('Until');

  await page.getByTestId('bwx-reminders-add').click();
  await page.getByTestId('bwx-reminder-title').fill(`Added undated ${RUN_ID}`);
  await page.getByTestId('bwx-reminder-client').selectOption(site.id);
  await page.getByTestId(`bwx-reminder-person-${person.id}`).check();
  await page.getByTestId('bwx-reminder-starts').fill('');
  await page.getByTestId('bwx-reminder-save').click();
  await expect(list.locator('tbody tr', { hasText: `Added undated ${RUN_ID}` })).toContainText('No date', { timeout: 30_000 });
  await page.close();
});

// #610. An opened reminder is changed, or turned into a task, where it opens.
test('an opened reminder can be edited and turned into a task by its author, and only read by others', async ({ browser, baseURL }) => {
  test.slow();

  const admin = await Forge.signedIn(browser, baseURL, ADMIN_USER, ADMIN_PASS);
  const { client, site } = await Forge.makeSite(admin.api, 'RemindOpen', RUN_ID);
  const today = (await admin.api.get('/standup')).today;
  const author = await Forge.makePerson(admin.api, client.id, 'staff', 'remopenauthor');
  const other = await Forge.makePerson(admin.api, client.id, 'staff', 'remopenother');
  const title = `Opened ${RUN_ID}`;

  const asAuthor = await Forge.signedIn(browser, baseURL, author.login, Forge.PASSWORD);
  const made = await asAuthor.api.post('/reminders', { client_site_id: site.id, title, assignees: [author.id, other.id], starts_on: today });
  expect(made.status(), await made.text()).toBe(200);
  const reminder = (await made.json()).reminder;

  // Somebody it is for, who did not write it, can read it but not change it.
  const asOther = await Forge.signedIn(browser, baseURL, other.login, Forge.PASSWORD);
  const theirs = await asOther.context.newPage();
  await theirs.goto('/blueworx-forge/#screen=mytasks');
  await theirs.getByTestId('bwx-mytasks').locator('tbody tr', { hasText: title }).getByTestId('bwx-mytasks-open').click({ timeout: 60_000 });
  await expect(theirs.getByTestId('bwx-reminder-note')).toBeVisible({ timeout: 30_000 });
  await expect(theirs.getByTestId('bwx-task').getByTestId('bwx-reminder-title')).toBeDisabled();
  await expect(theirs.getByTestId('bwx-reminder-convert')).toHaveCount(0);
  await theirs.close();

  // Its author opens it and changes it right there, as they would a task (#662).
  const page = await asAuthor.context.newPage();
  await page.goto('/blueworx-forge/#screen=mytasks');
  await page.getByTestId('bwx-mytasks').locator('tbody tr', { hasText: title }).getByTestId('bwx-mytasks-open').click({ timeout: 60_000 });
  const foot = page.getByTestId('bwx-panel-foot');
  const task = page.getByTestId('bwx-task');
  await expect(task.getByTestId('bwx-reminder-title')).toHaveValue(title, { timeout: 30_000 });
  await expect(page.getByTestId('bwx-reminder-edit')).toHaveCount(0);
  await task.getByTestId('bwx-reminder-ends').fill(plus(today, 2));
  await task.getByTestId('bwx-reminder-hours').selectOption('1');
  await page.getByTestId('bwx-save').click();
  await expect.poll(async () => (await admin.api.get('/reminders')).reminders.find((r) => r.id === reminder.id)?.ends_on, { timeout: 30_000 }).toBe(plus(today, 2));
  const edited = (await admin.api.get('/reminders')).reminders.find((r) => r.id === reminder.id);
  expect(edited.hours_each).toBe(1);

  // And turns it into a task from the same place.
  page.once('dialog', (dialog) => dialog.accept());
  await foot.getByTestId('bwx-reminder-convert').click();
  await expect.poll(async () => (await admin.api.get('/reminders')).reminders.some((r) => r.id === reminder.id), { timeout: 30_000 }).toBe(false);
  const work = (await admin.api.get(`/work-items?client_site_id=${site.id}`)).items;
  expect(work.filter((item) => item.title.endsWith(title) && '' === (item.recurring_id ?? ''))).toHaveLength(1);
  await page.close();
});

test('a reminder with a blocked copy is not converted, and nothing changes', async ({ browser, baseURL }) => {
  test.slow();

  const admin = await Forge.signedIn(browser, baseURL, ADMIN_USER, ADMIN_PASS);
  const { client, site } = await Forge.makeSite(admin.api, 'RemindBlocked', RUN_ID);
  const today = (await admin.api.get('/standup')).today;
  const one = await Forge.makePerson(admin.api, client.id, 'staff', 'remblocka');
  const two = await Forge.makePerson(admin.api, client.id, 'staff', 'remblockb');
  const title = `General: Waiting on the client ${RUN_ID}`;

  const made = await admin.api.post('/reminders', { client_site_id: site.id, title, assignees: [one.id, two.id], starts_on: plus(today, 1), hours_each: 0.5 });
  expect(made.status(), await made.text()).toBe(200);
  const reminder = (await made.json()).reminder;
  const stuckId = reminder.copies.find((copy) => copy.person === two.id).item_id;
  const freeId = reminder.copies.find((copy) => copy.person === one.id).item_id;

  const stuck = (await admin.api.get(`/work-items/${stuckId}`)).item;
  const blocked = await admin.api.post(`/work-items/${stuckId}/block`, { owner: 'The client', record_version: stuck.record_version });
  expect(blocked.status(), await blocked.text()).toBe(200);

  const refused = await admin.api.post(`/reminders/${reminder.id}/convert`, {});
  expect(refused.status()).toBe(409);
  const answer = await refused.json();
  expect(answer.code).toContain('copy_not_closable');
  expect(answer.message).toContain('Nothing was changed');

  // No task, and both copies exactly as they were.
  const work = (await admin.api.get(`/work-items?client_site_id=${site.id}`)).items;
  expect(work.filter((item) => item.title === title && '' === (item.recurring_id ?? ''))).toHaveLength(0);
  const free = (await admin.api.get(`/work-items/${freeId}`)).item;
  expect(free.terminal_outcome).toBe('');
  expect(Object.keys(free.ticks)).toEqual([]);
  const still = (await admin.api.get(`/work-items/${stuckId}`)).item;
  expect(still.stage).toBe('blocked');
  expect(Object.keys(still.ticks)).toEqual([]);
});

test('only the author or an administrator converts a reminder', async ({ browser, baseURL }) => {
  test.slow();

  const admin = await Forge.signedIn(browser, baseURL, ADMIN_USER, ADMIN_PASS);
  const { client, site } = await Forge.makeSite(admin.api, 'RemindConvAuth', RUN_ID);
  const today = (await admin.api.get('/standup')).today;
  const author = await Forge.makePerson(admin.api, client.id, 'staff', 'remconvauthor');
  const other = await Forge.makePerson(admin.api, client.id, 'staff', 'remconvother');

  const asAuthor = await Forge.signedIn(browser, baseURL, author.login, Forge.PASSWORD);
  const made = await asAuthor.api.post('/reminders', { client_site_id: site.id, title: `Theirs to convert ${RUN_ID}`, assignees: [other.id], starts_on: today });
  expect(made.status(), await made.text()).toBe(200);
  const reminder = (await made.json()).reminder;

  const asOther = await Forge.signedIn(browser, baseURL, other.login, Forge.PASSWORD);
  const refused = await asOther.api.post(`/reminders/${reminder.id}/convert`, {});
  expect(refused.status()).toBe(403);
  const copy = (await admin.api.get(`/work-items/${reminder.copies[0].item_id}`)).item;
  expect(copy.terminal_outcome).toBe('');

  const converted = await asAuthor.api.post(`/reminders/${reminder.id}/convert`, {});
  expect(converted.status(), await converted.text()).toBe(200);
});


// #732. A reminder's priority is a task's, and urgent is urgent at once.
test('an urgent reminder is in Today and on the standup before its first day, and a priority change reaches the copy', async ({ browser, baseURL }) => {
  // Four screens, each a page load of its own.
  test.setTimeout(360_000);

  const admin = await Forge.signedIn(browser, baseURL, ADMIN_USER, ADMIN_PASS);
  const { client, site } = await Forge.makeSite(admin.api, 'RemindPrio', RUN_ID);
  const today = (await admin.api.get('/standup')).today;
  const person = await Forge.makePerson(admin.api, client.id, 'staff', 'remurgent');
  const title = `Urgent ${RUN_ID}`;

  const made = await admin.api.post('/reminders', { client_site_id: site.id, title, assignees: [person.id], starts_on: plus(today, 7), priority: 'urgent' });
  expect(made.status(), await made.text()).toBe(200);
  const reminder = (await made.json()).reminder;
  expect(reminder.priority).toBe('urgent');
  const copy = reminder.copies[0].item_id;
  const undated = await admin.api.post('/reminders', { client_site_id: site.id, title: `Urgent undated ${RUN_ID}`, assignees: [person.id], priority: 'urgent' });
  expect(undated.status(), await undated.text()).toBe(200);

  // Their My tasks has it in Today, a week before it starts, and the undated one too.
  const me = await Forge.signedIn(browser, baseURL, person.login, Forge.PASSWORD);
  const mine = await me.context.newPage();
  await mine.goto('/blueworx-forge/#screen=mytasks');
  const table = mine.getByTestId('bwx-mytasks-table');
  await expect(table).toBeVisible({ timeout: 60_000 });
  await expect(mine.getByTestId('bwx-mytasks').locator('tbody tr', { hasText: title })).toHaveCount(1);
  await expect(mine.getByTestId('bwx-mytasks').locator('tbody tr', { hasText: `Urgent undated ${RUN_ID}` })).toHaveCount(1);
  await mine.close();

  // The standup has it, marked urgent.
  const page = await admin.context.newPage();
  await page.goto('/blueworx-forge/#screen=standup');
  await expect(page.getByTestId('bwx-standup')).toBeVisible({ timeout: 30_000 });
  const section = page.locator('[data-testid="bwx-standup-section"][data-section="work"]');
  const toggle = section.getByTestId('bwx-standup-section-toggle');
  if ('false' === (await toggle.getAttribute('aria-expanded'))) {
    await toggle.click();
  }
  const card = section.locator(`[data-testid="bwx-standup-card"][data-subject="${copy}"]`).first();
  await expect(card.getByTestId('bwx-standup-priority')).toHaveText(/urgent/i, { timeout: 30_000 });

  // The Reminders list shows it; lowered to Low in its panel, the copy follows.
  await page.close();
  const list = await admin.context.newPage();
  await list.goto('/blueworx-forge/#screen=reminders');
  const row = list.locator('tbody tr', { hasText: title });
  await expect(row.getByTestId('bwx-reminder-priority-tag')).toHaveText(/urgent/i, { timeout: 30_000 });
  await row.getByTestId('bwx-reminder-open').click();
  const task = list.getByTestId('bwx-task');
  await expect(task.getByTestId('bwx-reminder-priority')).toHaveValue('urgent', { timeout: 30_000 });
  await task.getByTestId('bwx-reminder-priority').selectOption('low');
  await list.getByTestId('bwx-save').click();
  await expect.poll(async () => (await admin.api.get('/reminders')).reminders.find((r) => r.id === reminder.id)?.priority, { timeout: 30_000 }).toBe('low');
  expect((await admin.api.get(`/work-items/${copy}`)).item.priority).toBe('low');

  await list.close();
  const again = await me.context.newPage();
  await again.goto('/blueworx-forge/#screen=mytasks');
  const after = again.getByTestId('bwx-mytasks-table');
  await expect(after).toBeVisible({ timeout: 60_000 });
  await expect(after.locator('tbody tr', { hasText: `Urgent undated ${RUN_ID}` })).toHaveCount(1);
  await expect(after).not.toContainText(title);
  await again.close();
});
