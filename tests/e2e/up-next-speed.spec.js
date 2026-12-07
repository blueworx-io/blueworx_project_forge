import { test, expect } from '@playwright/test';
import * as Forge from './helpers/forge.js';

// #730. Cloudways' slow-pages report showed the Up next list (stage=up-next)
// taking 40 seconds on average and once 272. Work waiting at Up Next is the
// work whose readiness asks the most — the people's capacity over its dates,
// the site's support hours, its own ledger — and each of those used to be read
// again for every card whose dates or people differed from the last.
//
// Like #712, what this guards is a loop, not a slow query: the number of
// queries the list makes must not climb with the number of cards on it. The
// count comes from the must-use plugin tests/global-setup.js writes, and so do
// the copies: walking three hundred cards up the board one request at a time
// would take hours, so one is walked and the rest are copies on days of their
// own, which is what makes each card's window different.

const ADMIN_USER = process.env.WP_ADMIN_USER ?? 'admin';
const ADMIN_PASS = process.env.WP_ADMIN_PASS ?? 'admin';
const RUN_ID = `${ Date.now() }-${ Math.floor( Math.random() * 1e6 ) }`;

// Dates made from the run, so the fixture never ages into the past (where
// Forge moves unfinished hours onto today): the Monday about three months
// ahead, and the Friday three weeks and four days later.
function ahead( days ) {
  return new Date( Date.now() + days * 86_400_000 ).toISOString().slice( 0, 10 );
}

const START = ( () => {
  const date = new Date( `${ ahead( 90 ) }T00:00:00Z` );

  date.setUTCDate( date.getUTCDate() + ( ( 8 - date.getUTCDay() ) % 7 ) );

  return date.toISOString().slice( 0, 10 );
} )();
const DUE = new Date( Date.parse( `${ START }T00:00:00Z` ) + 25 * 86_400_000 ).toISOString().slice( 0, 10 );

const FEW = 3;
const MANY = 300;

/** One read, with what it cost and what it said. */
async function read( api, path ) {
  const response = await api.request.get( `/wp-json/blueworx-forge/v1${ path }`, { headers: api.headers } );

  expect( response.status(), `${ path }: ${ await response.text() }` ).toBe( 200 );

  const counted = response.headers()['x-bwx-queries'];

  expect( counted, `${ path } did not report a query count — is the harness must-use plugin installed?` ).toBeTruthy();

  return { queries: Number( counted ), body: await response.json() };
}

/** Copies one card, each copy on days of its own. */
async function copies( api, id, count, otherPrimary = '' ) {
  const response = await api.request.post( '/wp-json/bwx-test/v1/clone-work', {
    headers: api.headers,
    data: { id, count, other_primary: otherPrimary },
  } );

  expect( response.status(), await response.text() ).toBe( 200 );

  return ( await response.json() ).ids;
}

test.describe( 'the Up next list does not ask about every card on its own', () => {
  test( 'queries stay level as cards are added, and each card says what it says alone', async ( { browser, baseURL } ) => {
    test.setTimeout( 900_000 );

    const admin = await Forge.signedIn( browser, baseURL, ADMIN_USER, ADMIN_PASS );
    const { site } = await Forge.makeSite( admin.api, 'Up next speed', RUN_ID );

    try {
      await Forge.onSupport( admin, site.id, 100_000 );

      const made = await ( await Forge.makeItem( admin.api, site.id, { title: `Waiting ${ RUN_ID }` } ) ).json();
      const walked = await Forge.walkTo( admin.api, made.item, [ 'triage', 'documentation-period', 'up-next' ], {
        seats: {
          planned_start: START,
          planned_due: DUE,
          hours_primary: 6,
          hours_review: 0.5,
          hours_delivery: 0.5,
        },
      } );

      // Its hours and dates filled in, as the move out of Up Next asks, so that
      // it is weighed against everybody's capacity like the real thing.
      const first = await Forge.satisfy( admin.api, walked, 'in-development' );

      expect( first.stage ).toBe( 'up-next' );

      // Real working weeks for the three people in the seats, so copies stacked
      // on the same days really do leave some of them over-booked and others not.
      const other = await Forge.makePerson( admin.api, first.client_id, 'staff', `other-${ RUN_ID }` );

      for ( const person of [ first.primary_user_id, first.reviewer_id, first.deliverer_id, other.id ] ) {
        await Forge.setHours( admin.api, person, 8 );
      }

      const all = '/work-items-all?stage=up-next';
      const one = `/work-items?client_site_id=${ site.id }&stage=up-next`;

      const ids = [ first.id, ...( await copies( admin.api, first.id, FEW ) ) ];

      const few = {
        all: await read( admin.api, all ),
        one: await read( admin.api, one ),
      };

      // Every one of them is on the list, and nothing but work at Up Next is.
      for ( const key of [ 'all', 'one' ] ) {
        expect( few[ key ].body.items.map( ( item ) => item.id ) ).toEqual( expect.arrayContaining( ids ) );
        expect( few[ key ].body.items.every( ( item ) => 'up-next' === item.stage ) ).toBe( true );
      }

      ids.push( ...( await copies( admin.api, first.id, MANY, other.id ) ) );

      const many = {
        all: await read( admin.api, all ),
        one: await read( admin.api, one ),
      };

      for ( const key of [ 'all', 'one' ] ) {
        const listed = many[ key ].body.items.map( ( item ) => item.id );

        expect( listed ).toEqual( expect.arrayContaining( ids ) );
        expect( many[ key ].body.items.every( ( item ) => 'up-next' === item.stage ) ).toBe( true );
        expect( many[ key ].body.total ).toBe( many[ key ].body.items.length );
      }

      // What the list says about a card's next move is what the card says on its
      // own, which is read without any of the list's shortcuts.
      const over = [];

      // Every thirteenth card, and some of the quieter person's.
      const sampled = ids.filter( ( id, at ) => 0 < at && 0 === at % 13 );
      const quiet = many.one.body.items.filter( ( item ) => item.primary_user_id === other.id ).slice( 0, 6 );

      for ( const id of [ ...sampled, ...quiet.map( ( item ) => item.id ) ] ) {
        for ( const key of [ 'one', 'all' ] ) {
          const alone = await admin.api.get( `/work-items/${ id }` );
          const card = many[ key ].body.items.find( ( item ) => item.id === id );
          const on = alone.readiness[ card.next_step.to ];

          expect( card.next_step.ready, id ).toBe( 0 === on.unmet.length );
          expect( card.next_step.missing, id ).toEqual( on.unmet.map( ( requirement ) => requirement.label ) );

          over.push( card.next_step.missing.includes( 'Capacity check' ) );
        }
      }

      // The cards sampled are not all the same answer, or the comparison above
      // proves less than it seems to.
      expect( over, 'some cards are over-booked' ).toContain( true );
      expect( over, 'and some are not' ).toContain( false );

      // Three hundred more cards, each of which used to cost its own queries,
      // cost next to nothing.
      for ( const key of [ 'all', 'one' ] ) {
        expect(
          many[ key ].queries,
          `${ key }: ${ few[ key ].queries } queries for a few cards, ${ many[ key ].queries } for ${ MANY } more`
        ).toBeLessThanOrEqual( few[ key ].queries + 4 );
      }
    } finally {
      // The copies go again, so the next run reads a list of its own.
      await admin.api.request.post( '/wp-json/bwx-test/v1/clear-work', {
        headers: admin.api.headers,
        data: { client_site_id: site.id },
      } );

      await admin.context.close();
    }
  } );
} );
