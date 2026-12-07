import { test, expect } from '@playwright/test';
import { signIn, signInWithForm } from '../helpers/sign-in.js';

// Reproduces the timing #294 describes: WordPress's login page moves focus to
// the username box on a 200ms timer, and on a slow server that timer fires
// between Playwright focusing the password box and typing into it.
//
// The timer is made to fire just after the password box takes focus — the
// worst possible instant — and at 1s if nothing has focused it, which is what
// a helper that waits for the focus to arrive will see.
test('signing in survives the login page focusing the username box mid-fill', async ({ page }) => {
  await page.addInitScript(() => {
    const original = window.setTimeout;
    window.setTimeout = (fn, ms, ...args) => {
      if (ms !== 200) return original(fn, ms, ...args);
      let fired = false;
      const fire = () => {
        if (fired) return;
        fired = true;
        fn();
      };
      document.addEventListener('focusin', (event) => {
        if (event.target?.id === 'user_pass') queueMicrotask(fire);
      }, true);
      return original(fire, 1000);
    };
  });

  await signInWithForm(page);

  await expect(page.locator('#adminmenu')).toBeVisible();
});

// #667. Each person is signed in through the form once per run, and every later
// sign-in reuses that session: the login form is never filled in again.
test('a second sign-in for the same person reuses the session, not the form', async ({ browser, baseURL }) => {
  const first = await browser.newContext({ baseURL });
  await signIn(await first.newPage());
  await first.close();

  const second = await browser.newContext({ baseURL });
  const page = await second.newPage();
  const logins = [];
  page.on('request', (request) => {
    if (request.method() === 'POST' && new URL(request.url()).pathname.endsWith('/wp-login.php')) logins.push(request.url());
  });

  await signIn(page);

  await expect(page.locator('#adminmenu')).toBeVisible();
  expect(logins, 'the login form was submitted again').toEqual([]);

  await second.close();
});

// A session WordPress no longer honours is noticed, and the form used instead.
test('a session that was signed out is replaced through the form', async ({ browser, baseURL }) => {
  const first = await browser.newContext({ baseURL });
  const page = await first.newPage();
  await signIn(page);

  // Signing out ends the session the helper holds.
  await page.goto('/wp-admin/');
  const logout = await page.locator('#wp-admin-bar-logout a').getAttribute('href');
  await page.goto(logout);
  await first.close();

  const second = await browser.newContext({ baseURL });
  const again = await second.newPage();
  await signIn(again);

  await expect(again.locator('#adminmenu')).toBeVisible();
  await second.close();
});
