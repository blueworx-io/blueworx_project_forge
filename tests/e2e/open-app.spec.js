import { test, expect } from '@playwright/test';
import { openApp } from './helpers/open-app.js';

// #749. A spec's wait for the app asks for the page a second time when the
// first answer is not the app, and says what the first one was. Every answer
// here is served from the test itself, so this checks the helper and not how
// fast WordPress is that day.

const APP = '<html><head><title>Forge</title></head><body><div data-testid="bwx-forge-ready">Forge</div></body></html>';
const ERROR_PAGE = '<html><head><title>Error</title></head><body><p>The database is busy.</p></body></html>';
const SECOND_ERROR_PAGE = '<html><head><title>Error again</title></head><body><p>The cache is cold.</p></body></html>';
const NOTE ='the app did not load the first time';
const WAITS = { firstWait: 2000, secondWait: 5000 };

/** Serves the app page from the answers given, in turn; the last one repeats. */
async function serve(page, ...answers) {
  const state = { asked: 0 };

  await page.route('**/blueworx-forge/', async (route) => {
    const answer = answers[Math.min(state.asked, answers.length - 1)];

    state.asked += 1;

    if ('reset' === answer) {
      await route.abort('connectionreset');
    } else if (APP === answer) {
      await route.fulfill({ status: 200, contentType: 'text/html', body: answer });
    } else {
      await route.fulfill({ status: 500, contentType: 'text/html', body: answer });
    }
  });

  return state;
}

const notes = () => test.info().annotations.filter((one) => NOTE === one.type);

test('a page that is not the app is asked for again, and what it said is written down', async ({ page }) => {
  const state = await serve(page, ERROR_PAGE, APP);

  await openApp(page, '/blueworx-forge/', WAITS);

  await expect(page.getByTestId('bwx-forge-ready')).toBeVisible();
  expect(state.asked).toBe(2);
  expect(notes()).toHaveLength(1);
  expect(notes()[0].description).toContain('500');
  expect(notes()[0].description).toContain('The database is busy.');
});

test('a connection the server resets is asked for again, and written down', async ({ page }) => {
  const state = await serve(page, 'reset', APP);

  await openApp(page, '/blueworx-forge/', WAITS);

  await expect(page.getByTestId('bwx-forge-ready')).toBeVisible();
  expect(state.asked).toBe(2);
  expect(notes()).toHaveLength(1);
  expect(notes()[0].description).toContain('first attempt:');
});

test('a page that loads is asked for once, and nothing is written down', async ({ page }) => {
  const state = await serve(page, APP);

  await openApp(page);

  expect(state.asked).toBe(1);
  expect(notes()).toHaveLength(0);
});

test('a page that never loads still fails, and says what both answers were', async ({ page }) => {
  await serve(page, ERROR_PAGE, SECOND_ERROR_PAGE);

  await expect(openApp(page, '/blueworx-forge/', WAITS)).rejects.toThrow(
    /even asked for twice[\s\S]*The first time:[\s\S]*The database is busy\.[\s\S]*The second time:[\s\S]*The cache is cold\./
  );
});

test('a retry that gets no answer is not shown the first page', async ({ page }) => {
  await serve(page, ERROR_PAGE, 'reset');

  const failure = await openApp(page, '/blueworx-forge/', WAITS).then(
    () => null,
    (error) => String(error.message)
  );

  expect(failure).toContain('The first time:');
  expect(failure).toContain('The database is busy.');

  // What follows "The second time:" is about the second attempt alone.
  const second = failure.slice(failure.indexOf('The second time:'));

  expect(second).toContain('no answer');
  expect(second).not.toContain('The database is busy.');
});
