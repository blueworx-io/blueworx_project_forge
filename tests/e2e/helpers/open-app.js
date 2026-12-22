import { test, expect } from '@playwright/test';

// Opens the Forge app and waits for it, and when it does not appear says why
// (#749).
//
// The Availability specs now and then waited a full minute for the app, failed,
// and ran the whole file again: one to two minutes of every pull request, and
// nothing in the log saying what the page had actually been doing. A page that
// is slow shows the app a little later; a page the server answered badly (an
// error page, a database that was busy at that moment) never will, and waiting
// longer on it is waiting for nothing. So the first wait is shorter, and when it
// runs out the page is asked for again once. The long wait is kept for the
// second ask, so an app that really cannot load still fails.
//
// What happened is written into the test's report (the annotation on a test
// that needed the second ask, and the failure of one that needed it and still
// failed), so the next time it happens there is something to read.

const FIRST_WAIT = 30_000;
const SECOND_WAIT = 60_000;

/** Starts noting what the page does, and returns how to read it back. */
function watch(page) {
  const seen = [];
  const note = (line) => seen.push(line.slice(0, 240));

  page.on('console', (message) => {
    if ('error' === message.type()) note(`console error: ${message.text()}`);
  });
  page.on('pageerror', (error) => note(`script error: ${error.message}`));
  page.on('requestfailed', (request) => note(`request failed: ${request.url()} (${request.failure()?.errorText})`));
  page.on('response', (response) => {
    // The 403 from the calendar sync is how the app says no Google account is
    // linked: expected on a test site, and nothing to do with loading.
    if (response.status() >= 400 && !response.url().includes('/me/google/sync')) {
      note(`answered ${response.status()}: ${response.url()}`);
    }
  });

  return async (response) => {
    const body = (await page.locator('body').innerText({ timeout: 2000 }).catch(() => '')).replace(/\s+/g, ' ').trim();

    return [
      `${response?.status() ?? 'no answer'} for ${page.url()}`,
      `title: ${await page.title().catch(() => '')}`,
      `page says: ${body.slice(0, 300) || '(nothing)'}`,
      ...seen.slice(-8),
    ].join('\n');
  };
}

/**
 * Goes to the Forge app page (or `path`) and waits for the app to draw itself.
 * Call it after signing in. The waits are for the test of this helper; a spec
 * has no reason to change them.
 */
export async function openApp(page, path = '/blueworx-forge/', { firstWait = FIRST_WAIT, secondWait = SECOND_WAIT } = {}) {
  const ready = page.getByTestId('bwx-forge-ready');
  const describe = watch(page);
  const response = await page.goto(path);

  try {
    await expect(ready).toBeVisible({ timeout: firstWait });

    return;
  } catch {
    // Fall through and ask again, having written down what was seen.
  }

  const first = await describe(response);

  test.info().annotations.push({ type: 'the app did not load the first time', description: first });
  console.warn(`The app did not load the first time.\n${first}`);

  await page.reload();
  await expect(ready, `the app did not load, even asked for twice. The first time:\n${first}`).toBeVisible({ timeout: secondWait });
}
