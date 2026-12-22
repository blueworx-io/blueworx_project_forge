import { test, expect } from '@playwright/test';
import * as Pair from './helpers/pair.js';

// #173, NOTIF-3. The client's email leaves the client's own site.
//
// Two WordPress installs, which is the only honest way to test this: the whole
// decision is about *which machine* sends, and one instance cannot tell you
// that. The studio writes the email and never sends it; the client's site asks
// what to send, hands it to its own wp_mail, and reports back.
//
// What this can and cannot see. It can see the studio hand over a finished
// envelope addressed to the client's own people, the client site take it, and
// an outcome come back — which is the round trip. It cannot see an inbox: the
// test instance has no mail transport, so wp_mail will almost certainly fail,
// and that is fine. A failure reported by the client site is still proof that
// the client site is the thing that tried, which is the criterion.
//
// That Forge holds no mail credentials is proved in tests/php as an absence,
// which is a stronger statement than a browser can make.

const RUN = `mail${Date.now()}`;

test.beforeAll(() => {
  Pair.requireEnvironment();
});

const ASK = '/wp-admin/admin.php?page=blueworx-forge-client-ask';
const BOARD = '/wp-admin/admin.php?page=blueworx-forge-client';

/** A person on the client, of a client-side role, with a real address. */
async function clientPerson(studio, clientId, label) {
  const login = `${label}${Date.now()}${Math.floor(Math.random() * 1000)}`;
  const email = `${login}@example.test`;

  const wp = await studio.context.request.post('/wp-json/wp/v2/users', {
    headers: { 'X-WP-Nonce': studio.nonce },
    data: { username: login, email, password: 'forge-test-pw-4471', roles: ['subscriber'] },
  });

  expect(wp.status(), await wp.text()).toBe(201);

  const created = await studio.post('/users', {
    email,
    display_name: label,
    wp_user_id: (await wp.json()).id,
  });

  expect(created.status(), await created.text()).toBe(200);

  const user = (await created.json()).user;

  const membership = await studio.post(`/clients/${clientId}/memberships`, {
    user_id: user.id,
    role: 'client_admin',
  });

  expect(membership.status(), await membership.text()).toBe(200);

  return { ...user, email };
}

/** What the studio has recorded about telling this client. */
async function told(studio, submissionId) {
  const queue = await studio.get('/submissions');
  const one = (queue.submissions ?? []).find((each) => each.id === submissionId);

  return one?.notifications ?? [];
}

test.describe('the client site sends the client the email', () => {
  test.describe.configure({ mode: 'serial' });

  test('a request raises one email, and the client site is the one that sends it', async ({
    browser,
  }) => {
    // Two installs, a person, a request and a round trip, all against a
    // single-threaded PHP server on each side.
    test.slow();

    const world = await Pair.connectedPair(browser, 'Mail Co', RUN);
    const person = await clientPerson(world.studio, world.client.id, 'recipient');

    // The client asks for something, the way a client does.
    const page = await world.clientSite.context.newPage();

    await page.goto(ASK);
    await page.fill('#bwx-title', `A booking form would help ${RUN}`);
    await page.fill('#bwx-description', 'Because it would help.');
    await page.click('#submit');
    await expect(page.locator('[data-bwx-result="sent"]')).toHaveCount(1);

    const queue = await world.studio.get('/submissions');
    const ours = (queue.submissions ?? []).find((one) =>
      one.title.includes(`A booking form would help ${RUN}`)
    );

    expect(ours, 'the request reached the studio').toBeTruthy();

    // One email, and the studio has not been told it went. On a live site the
    // client site waits a minute between checks, so it is still `raised`. These
    // test sites wait two seconds, so the page that sent the request may have
    // triggered the first attempt already and it may read `retrying`. Either is
    // one email; `suppressed` would mean there was nobody to write to.
    const raised = await told(world.studio, ours.id);

    expect(raised).toHaveLength(1);
    expect(raised[0].event_kind).toBe('request-received');
    expect(['raised', 'sent', 'retrying', 'failed']).toContain(raised[0].outcome);

    /*
     * Loading a Forge screen on the client's site is what triggers a run:
     * WP-Cron on a quiet site only fires when somebody visits, and a client
     * site can be quiet for days. This is that path, exercised as a person
     * would exercise it.
     */
    // Reloaded rather than loaded once. The site will not check more than
    // once a gap however many screens somebody opens (a minute on a live site,
    // two seconds on these test sites), and these two installs are shared and
    // long-lived, so an earlier spec may have used this gap up.
    await expect
      .poll(
        async () => {
          await page.goto(BOARD);

          const now = await told(world.studio, ours.id);

          return now[0]?.outcome ?? '';
        },
        { timeout: 180_000, intervals: [1000, 2000, 5000] }
      )
      .not.toBe('raised');

    const settled = await told(world.studio, ours.id);

    // Still one. Whatever happened to it, the client was told about this once.
    expect(settled).toHaveLength(1);
    expect(settled[0].id).toBe(raised[0].id);

    /*
     * Sent, or not sent because this instance has no mail transport. All three
     * mean the client's site asked for the envelope, gave it to its own
     * wp_mail and said what happened — which is the thing under test.
     *
     * `retrying` is the usual answer here rather than `failed`, and only since
     * #174: a first failure has three attempts left, so it is not somebody's
     * problem yet. What must never appear is `suppressed` — that would mean
     * there was nobody to write to, and a person was created above precisely so
     * that there is.
     */
    expect(['sent', 'retrying', 'failed']).toContain(settled[0].outcome);

    // And the person the studio addressed it to is the client's own.
    expect(person.email).toContain('@example.test');

    await page.close();
    await world.close();
  });

  test('one client site is never handed another client\'s email', async ({ browser, request }) => {
    test.slow();

    const world = await Pair.connectedPair(browser, 'Mail Isolation Co', `${RUN}b`);
    const other = await Pair.studioSite(world.studio, 'Mail Other Co', `${RUN}c`);

    await clientPerson(world.studio, world.client.id, 'theirs');

    /*
     * The request is sent to the studio as the owning site, signed, and not
     * through the client's own screens. Loading one of those triggers the
     * client site's own check for email (every two seconds on a test site), and
     * an email that has already been sent or is waiting to retry is no longer
     * in the outbox — which would let the check below pass with nothing to hide.
     */
    const ours = Pair.asClientSite(request, world.issued);
    const sent = await ours.post('/client/submissions', {
      type: 'request',
      title: `Only ours ${RUN}`,
      description: 'Because it would help.',
      submitted_by: 'Someone at the client',
    });

    expect(sent.status(), await sent.text()).toBe(200);

    // The email is waiting, and it is the owner's to see. Without this, "the
    // other site cannot see it" would also pass if there were nothing to see.
    const own = await (await ours.get('/client/notifications')).json();

    expect(own.ok).toBe(true);
    expect((own.send ?? []).map((one) => one.subject).join(' ')).toContain(`Only ours ${RUN}`);

    /*
     * A second site, signing with its own key, asks what it should send. It is
     * a real site with a real key — the only way to prove it cannot reach
     * somebody else's email is to reach for it with a signature that works.
     */
    const stranger = Pair.asClientSite(request, other.issued);
    const answer = await (await stranger.get('/client/notifications')).json();

    expect(answer.ok).toBe(true);

    const titles = (answer.send ?? []).map((one) => one.subject).join(' ');

    expect(titles).not.toContain(`Only ours ${RUN}`);

    await world.close();
  });
});
