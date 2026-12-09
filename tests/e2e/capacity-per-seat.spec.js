import { test, expect } from '@playwright/test';
import * as Forge from './helpers/forge.js';

// #513. Every assignment is done in a day: Capacity puts each person's hours
// on their own date, all of them on that day, and nothing on the days between.

const RUN = `seat${ Date.now() }`;

test( 'each person’s hours sit on their own date, and nowhere else', async ( { browser, baseURL } ) => {
  test.setTimeout( 240_000 );

  const admin = await Forge.signedIn( browser, baseURL, process.env.WP_ADMIN_USER ?? 'admin', process.env.WP_ADMIN_PASS ?? 'admin' );
  const { client, site } = await Forge.makeSite( admin.api, `Seat Co ${ RUN }`, RUN );
  const person = await Forge.makePerson( admin.api, client.id, 'staff', `seat${ RUN }` );
  await Forge.setHours( admin.api, person.id, 8 );

  // The site's today, and the days after it, as the server counts them.
  const today = ( await admin.api.get( '/standup' ) ).today;
  const day = ( offset ) => {
    const at = new Date( `${ today }T00:00:00Z` );
    at.setUTCDate( at.getUTCDate() + offset );
    return at.toISOString().slice( 0, 10 );
  };

  const made = await Forge.makeItem( admin.api, site.id, { title: `Per seat ${ RUN }` } );
  expect( made.status(), await made.text() ).toBe( 200 );
  const item = ( await made.json() ).item;
  const edited = await admin.api.patch( `/work-items/${ item.id }`, {
    primary_user_id: person.id,
    hours_primary: 3,
    deliverer_id: person.id,
    hours_delivery: 1,
    planned_due: day( 2 ),
    release_target: day( 3 ),
    record_version: item.record_version,
  } );
  expect( edited.status(), await edited.text() ).toBe( 200 );
  const moved = await admin.api.post( `/work-items/${ item.id }/override`, { to: 'in-development', reason: 'Set up for the test.', record_version: ( await edited.json() ).item.record_version } );
  expect( moved.status(), await moved.text() ).toBe( 200 );

  const answer = await admin.api.get( `/capacity/person/${ person.id }?from=${ day( 0 ) }&to=${ day( 6 ) }` );
  const ours = answer.allocations.filter( ( one ) => one.item_id === item.id );
  const byDay = {};
  for ( const one of ours ) {
    for ( const [ date, hours ] of Object.entries( one.by_day ) ) {
      byDay[ date ] = ( byDay[ date ] ?? 0 ) + hours;
    }
  }

  expect( byDay ).toEqual( { [ day( 2 ) ]: 3, [ day( 3 ) ]: 1 } );

  await admin.context.close();
} );

// #663. Spread time is the one exception: ticked, a person's hours run along
// the stretch from their own date to the day before the next person's, and
// unticked they are back on a single day.
test( 'spread time puts the hours along the stretch, and unticking puts them back on one day', async ( { browser, baseURL } ) => {
  test.setTimeout( 240_000 );

  const admin = await Forge.signedIn( browser, baseURL, process.env.WP_ADMIN_USER ?? 'admin', process.env.WP_ADMIN_PASS ?? 'admin' );
  const { client, site } = await Forge.makeSite( admin.api, `Spread Co ${ RUN }`, `spread${ RUN }` );
  const person = await Forge.makePerson( admin.api, client.id, 'staff', `spread${ RUN }` );
  await Forge.setHours( admin.api, person.id, 8 );

  const today = ( await admin.api.get( '/standup' ) ).today;
  const day = ( offset ) => {
    const at = new Date( `${ today }T00:00:00Z` );
    at.setUTCDate( at.getUTCDate() + offset );
    return at.toISOString().slice( 0, 10 );
  };

  const made = await Forge.makeItem( admin.api, site.id, { title: `Spread ${ RUN }` } );
  expect( made.status(), await made.text() ).toBe( 200 );
  let item = ( await made.json() ).item;

  // Building from tomorrow, reviewed two weeks on: a stretch of ten working days at least.
  const edited = await admin.api.patch( `/work-items/${ item.id }`, {
    primary_user_id: person.id,
    hours_primary: 4,
    planned_due: day( 1 ),
    review_target: day( 15 ),
    record_version: item.record_version,
  } );
  expect( edited.status(), await edited.text() ).toBe( 200 );
  const moved = await admin.api.post( `/work-items/${ item.id }/override`, { to: 'in-development', reason: 'Set up for the test.', record_version: ( await edited.json() ).item.record_version } );
  expect( moved.status(), await moved.text() ).toBe( 200 );
  item = ( await moved.json() ).item;

  const read = async ( to = 20 ) => {
    const answer = await admin.api.get( `/capacity/person/${ person.id }?from=${ day( 0 ) }&to=${ day( to ) }` );
    const byDay = {};

    for ( const one of answer.allocations.filter( ( found ) => found.item_id === item.id ) ) {
      for ( const [ date, hours ] of Object.entries( one.by_day ) ) {
        byDay[ date ] = ( byDay[ date ] ?? 0 ) + hours;
      }
    }

    return byDay;
  };

  // Not ticked: all of it on the one day.
  expect( await read() ).toEqual( { [ day( 1 ) ]: 4 } );

  // Ticked: along the stretch from Deliver by to the day before Review by.
  const ticked = await admin.api.patch( `/work-items/${ item.id }`, { spread_time: true, record_version: item.record_version } );
  expect( ticked.status(), await ticked.text() ).toBe( 200 );
  item = ( await ticked.json() ).item;
  expect( item.spread_time ).toBe( true );

  const spread = await read();
  const dates = Object.keys( spread ).sort();
  expect( dates.length ).toBeGreaterThan( 1 );
  expect( dates[ 0 ] >= day( 1 ) && dates[ dates.length - 1 ] <= day( 14 ) ).toBe( true );
  expect( Object.values( spread ).reduce( ( sum, hours ) => sum + hours, 0 ) ).toBeCloseTo( 4, 2 );

  // A window cut short of the stretch shows the same hours on the days it holds,
  // not the whole of them squeezed into its own days.
  const narrow = await read( 4 );
  const expected = Object.fromEntries( Object.entries( spread ).filter( ( [ date ] ) => date <= day( 4 ) ) );
  expect( Object.keys( expected ).length ).toBeGreaterThan( 0 );
  expect( narrow ).toEqual( expected );

  // Unticked: back on the one day.
  const unticked = await admin.api.patch( `/work-items/${ item.id }`, { spread_time: false, record_version: item.record_version } );
  expect( unticked.status(), await unticked.text() ).toBe( 200 );
  expect( ( await unticked.json() ).item.spread_time ).toBe( false );
  expect( await read() ).toEqual( { [ day( 1 ) ]: 4 } );

  await admin.context.close();
} );

// #663. A stretch longer than three years still has its hours on the days past
// the old cutoff of 1,100 days, not only on the first stretch of it.
test( 'spread time books hours on the days of a very long stretch, past the old cutoff', async ( { browser, baseURL } ) => {
  test.setTimeout( 240_000 );

  const admin = await Forge.signedIn( browser, baseURL, process.env.WP_ADMIN_USER ?? 'admin', process.env.WP_ADMIN_PASS ?? 'admin' );
  const { client, site } = await Forge.makeSite( admin.api, `Long Co ${ RUN }`, `long${ RUN }` );
  const person = await Forge.makePerson( admin.api, client.id, 'staff', `long${ RUN }` );
  await Forge.setHours( admin.api, person.id, 8 );

  const today = ( await admin.api.get( '/standup' ) ).today;
  const day = ( offset ) => {
    const at = new Date( `${ today }T00:00:00Z` );
    at.setUTCDate( at.getUTCDate() + offset );
    return at.toISOString().slice( 0, 10 );
  };

  const made = await Forge.makeItem( admin.api, site.id, { title: `Long ${ RUN }` } );
  expect( made.status(), await made.text() ).toBe( 200 );
  const item = ( await made.json() ).item;

  // Forty hours from tomorrow to the day before a review about four years on.
  const edited = await admin.api.patch( `/work-items/${ item.id }`, {
    primary_user_id: person.id,
    hours_primary: 40,
    planned_due: day( 1 ),
    review_target: day( 1500 ),
    spread_time: true,
    record_version: item.record_version,
  } );
  expect( edited.status(), await edited.text() ).toBe( 200 );
  const moved = await admin.api.post( `/work-items/${ item.id }/override`, { to: 'in-development', reason: 'Set up for the test.', record_version: ( await edited.json() ).item.record_version } );
  expect( moved.status(), await moved.text() ).toBe( 200 );

  const booked = async ( from, to ) => {
    const answer = await admin.api.get( `/capacity/person/${ person.id }?from=${ day( from ) }&to=${ day( to ) }` );
    let sum = 0;

    for ( const one of answer.allocations.filter( ( found ) => found.item_id === item.id ) ) {
      sum += Object.values( one.by_day ).reduce( ( total, hours ) => total + hours, 0 );
    }

    return sum;
  };

  // Past day 1,100 the hours are still there, and the early days are not left empty.
  expect( await booked( 1150, 1400 ) ).toBeGreaterThan( 0 );
  expect( await booked( 2, 250 ) ).toBeGreaterThan( 0 );

  await admin.context.close();
} );
