import { test, expect } from '@playwright/test';
import { signIn } from '../helpers/sign-in.js';
import { openApp } from './helpers/open-app.js';

// #749. A spec's wait for the app asks for the page a second time when the
// first answer is not the app, and says what the first one was.

test('a page that is not the app is asked for again, and what it said is written down', async ({ page }) => {
  await signIn(page);

  // The first answer is an error page, as the server gives one when it cannot
  // reach its database at that moment; every later one is the real page.
  let asked = 0;

  await page.route('**/blueworx-forge/', async (route) => {
    asked += 1;

    if (1 === asked) {
      await route.fulfill({ status: 500, contentType: 'text/html', body: '<html><head><title>Error</title></head><body><p>The database is busy.</p></body></html>' });

      return;
    }

    await route.continue();
  });

  await openApp(page, '/blueworx-forge/', { firstWait: 3000, secondWait: 60_000 });

  await expect(page.getByTestId('bwx-forge-ready')).toBeVisible();
  expect(asked, 'the page was asked for twice').toBeGreaterThanOrEqual(2);

  const note = test.info().annotations.find((one) => 'the app did not load the first time' === one.type);

  expect(note?.description).toContain('500');
  expect(note?.description).toContain('The database is busy.');
});

test('a page that loads is asked for once, and nothing is written down', async ({ page }) => {
  await signIn(page);

  let asked = 0;

  await page.route('**/blueworx-forge/', async (route) => {
    asked += 1;
    await route.continue();
  });

  await openApp(page);

  expect(asked).toBe(1);
  expect(test.info().annotations.filter((one) => 'the app did not load the first time' === one.type)).toHaveLength(0);
});
