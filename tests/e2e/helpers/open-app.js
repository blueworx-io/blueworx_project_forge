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
// runs out the page is asked for again once (the navigation itself included). The long wait is kept for the
// second ask, so an app that really cannot load still fails.
//
// What happened is written into the test's report (the annotation on a test
// that needed the second ask, and the failure of one that needed it and still
// failed), so the next time it happens there is something to read.

const FIRST_WAIT = 30_000;
const SECOND_WAIT = 60_000;

/** What `promise` gives, or `fallback` if it has not by then: a frozen page must not hold up the retry. */
function within(ms, promise, fallback) {
  let timer;

  return Promise.race([
    promise.catch(() => fallback),
    new Promise((resolve) => {
      timer = setTimeout(() => resolve(fallback), ms);
    }),
  ]).finally(() => clearTimeout(timer));
}

/** Starts noting what the page does, and returns how to read it back and how to start afresh. */
function watch(page) {
  let seen = [];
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

  return {
    // Each look is short, and gives up rather than wait: a page that froze
    // while loading answers none of them.
    async describe(response) {
      // No answer to this attempt: what the page shows is an earlier attempt's,
      // and would read as this one's.
      if (!response) {
        return [`no answer for ${page.url()}`, ...seen.slice(-8)].join('\n');
      }

      const body = (await within(2000, page.locator('body').innerText({ timeout: 2000 }), '')).replace(/\s+/g, ' ').trim();
      const title = await within(2000, page.title(), '');

      return [
        `${response?.status() ?? 'no answer'} for ${page.url()}`,
        `title: ${title}`,
        `page says: ${body.slice(0, 300) || '(nothing)'}`,
        ...seen.slice(-8),
      ].join('\n');
    },
    /** What is seen from here on is the next attempt's. */
    startAgain() {
      seen = [];
    },
  };
}

/**
 * One go at it: to the page, and the app on it, inside one `wait` between them.
 * Returns the page's answer; throws if the app did not appear in time.
 */
async function attempt(page, path, wait, got) {
  const until = Date.now() + wait;

  // Only until the page starts to arrive ('commit'), not until every image and
  // font has: the app is ready when its marker is, and a stalled asset must
  // not count against it.
  got.response = await page.goto(path, { waitUntil: 'commit', timeout: wait });
  await expect(page.getByTestId('bwx-forge-ready')).toBeVisible({ timeout: Math.max(1, until - Date.now()) });
}

/**
 * Goes to the Forge app page (or `path`) and waits for the app to draw itself.
 * Call it after signing in. The waits are for the test of this helper; a spec
 * has no reason to change them.
 */
export async function openApp(page, path = '/blueworx-forge/', { firstWait = FIRST_WAIT, secondWait = SECOND_WAIT } = {}) {
  const { describe, startAgain } = watch(page);
  const got = {};

  // The page's own answer is inside the wait too: a server that resets the
  // connection or never answers is the same as one that answers with something
  // that is not the app.
  let failure;

  try {
    await attempt(page, path, firstWait, got);

    return;
  } catch (error) {
    failure = error;
  }

  const reasonOf = (error) => String(error?.message ?? error).split('\n')[0];
  const first = [await describe(got.response), `first attempt: ${reasonOf(failure)}`].join('\n');

  test.info().annotations.push({ type: 'the app did not load the first time', description: first });
  console.warn(`The app did not load the first time.\n${first}`);

  // A page that failed to load is replaced by the browser's own error page, and
  // going straight to the address again can collide with that. Leave it first,
  // briefly: a frozen page may not let go, and the retry must still happen.
  await page.goto('about:blank', { timeout: 3000 }).catch(() => undefined);
  await page.waitForURL('about:blank', { timeout: 3000 }).catch(() => undefined);

  // Asked for afresh, not reloaded: after a failed navigation there may be no
  // page to reload. The notes start again only now, so requests the first page
  // still had open, cancelled by leaving it, stay with the first attempt.
  startAgain();
  got.response = undefined;

  try {
    await attempt(page, path, secondWait, got);
  } catch (error) {
    const second = [await describe(got.response), `second attempt: ${reasonOf(error)}`].join('\n');

    throw new Error(`the app did not load, even asked for twice.\nThe first time:\n${first}\nThe second time:\n${second}`);
  }
}
