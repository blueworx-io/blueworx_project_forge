// The one way a spec signs in to WordPress.
//
// Each person is signed in through the login form once per run; after that the
// same session is handed to every later browser context that asks for them
// (#667). A login through the form is a page load, a password check and a
// redirect, and a suite signs in several hundred times; with the session
// already held, only the screen a login lands on is left to load.
//
// WordPress's login page focuses and selects the username box 200ms after it
// starts loading. Playwright fills a box in two steps — focus it, then type —
// and when the test server is slow that timer lands between the two, so the
// password is typed into the username box and the login never happens (#294).
// Waiting for the focus to arrive before touching the form removes the race.

const ADMIN_USER = process.env.WP_ADMIN_USER ?? 'admin';
const ADMIN_PASS = process.env.WP_ADMIN_PASS ?? 'admin';

// The session cookies of each person already signed in, keyed by site, login
// and password. It lives as long as the worker, which is as long as the run:
// a new run, a new worker or a restarted one simply signs in again. A
// different password is a different key, so changing somebody's password in a
// spec never hands the old session to the new one.
const sessions = new Map();

/**
 * Which WordPress a sign-in is for, as its address and path. A browser
 * context's baseURL cannot be read back, and the pair suite signs the same
 * admin in to two sites on one host, so the site is asked: one request for a
 * small static file, far cheaper than the login it may save.
 */
async function siteOf(context, site) {
  const file = '/wp-includes/images/blank.gif';
  const response = await context.request.head(`${site}${file}`);
  const url = new URL(response.url());

  return url.origin + url.pathname.slice(0, -file.length);
}

/**
 * Signs `page` in, as the site's admin unless told otherwise, and leaves it on
 * the screen WordPress lands that person's login on (wp-admin, or Forge for a
 * Manager). The session this run already holds for that person is reused while
 * WordPress still honours it; when it does not (they logged out, their
 * password changed, they were deleted) the login form is used and its session
 * kept instead. `site` is for a page whose baseURL is not the WordPress being
 * signed in to.
 */
export async function signIn(page, user = ADMIN_USER, pass = ADMIN_PASS, site = '') {
  const context = page.context();
  const key = JSON.stringify([await siteOf(context, site), user, pass]);
  const held = sessions.get(key);

  if (held) {
    await context.addCookies(held.cookies);

    // Straight to where their first login landed, and that page says whether
    // the session still holds: no separate check, which cost a full WordPress
    // request of its own and ate most of what reusing the session saves. A
    // stale session is sent from wp-admin to the login form; the Forge page
    // does not redirect, but says who it sees in `bwxForgeData`. A page that
    // now turns them away (a Manager who has lost the role is refused Forge)
    // answers 400 or more: then the form says where a login lands them today.
    const landed = await page.goto(held.landing);

    if (landed && landed.status() < 400 && (await signedIn(page))) {
      return;
    }

    sessions.delete(key);
  }

  // Only what this login set: a context may hold another site's cookies too,
  // and they are not this person's to hand on.
  const before = await context.cookies();

  await signInWithForm(page, user, pass, site);
  sessions.set(key, {
    cookies: (await context.cookies()).filter((c) => !before.some((b) => b.name === c.name && b.value === c.value)),
    landing: page.url(),
  });
}

/**
 * Whether the page `page` is on was served to a signed-in person: a wp-admin
 * screen (WordPress sends anybody else to the login form), the Forge page when
 * it says so, or any other page WordPress marks `logged-in`.
 */
async function signedIn(page) {
  const path = new URL(page.url()).pathname;

  if (path.endsWith('/wp-login.php')) {
    return false;
  }

  if (path.includes('/wp-admin')) {
    return true;
  }

  return page.evaluate(() => window.bwxForgeData?.isLoggedIn === true || document.body?.classList.contains('logged-in') === true);
}

/**
 * Signs `page` in through the login form, every time. For a spec that is about
 * logging in, and for the first sign-in of everybody else.
 */
export async function signInWithForm(page, user = ADMIN_USER, pass = ADMIN_PASS, site = '') {
  await page.goto(`${site}/wp-login.php?loggedout=true`);
  // A site can turn the autofocus off (`enable_login_autofocus`), so a page
  // where it never arrives is filled after a short wait rather than failed.
  await page
    .waitForFunction(() => document.activeElement?.id === 'user_login', null, { timeout: 5000 })
    .catch(() => {});
  await page.fill('#user_login', user);
  await page.fill('#user_pass', pass);
  await page.click('#wp-submit');
  await page.waitForURL((url) => !url.pathname.endsWith('/wp-login.php'));
}
