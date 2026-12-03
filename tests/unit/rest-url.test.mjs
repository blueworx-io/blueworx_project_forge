import test from 'node:test';
import assert from 'node:assert/strict';

// #629. A route's query must reach WordPress as a query, with plain
// permalinks as much as with pretty ones, or Check now asks a route that
// does not exist.

import { restUrlFor } from '../../src/restUrl.mjs';

test('with pretty permalinks the path and its query follow the REST address', () => {
  assert.equal(restUrlFor('https://studio.test/wp-json/blueworx-forge/v1/', '/servers?check=now'), 'https://studio.test/wp-json/blueworx-forge/v1/servers?check=now');
  assert.equal(restUrlFor('https://studio.test/wp-json/blueworx-forge/v1', '/servers'), 'https://studio.test/wp-json/blueworx-forge/v1/servers');
});

test('with plain permalinks the query joins the route with &, so the route stays /servers', () => {
  const asked = new URL(restUrlFor('https://studio.test/?rest_route=/blueworx-forge/v1', '/servers?check=now'));

  assert.equal(asked.searchParams.get('rest_route'), '/blueworx-forge/v1/servers');
  assert.equal(asked.searchParams.get('check'), 'now');
});

test('with plain permalinks a path with no query is left alone, and a second query field still joins', () => {
  assert.equal(restUrlFor('https://studio.test/?rest_route=/blueworx-forge/v1', '/servers'), 'https://studio.test/?rest_route=/blueworx-forge/v1/servers');

  const asked = new URL(restUrlFor('https://studio.test/?rest_route=/blueworx-forge/v1', '/capacity?from=1&to=2'));
  assert.equal(asked.searchParams.get('rest_route'), '/blueworx-forge/v1/capacity');
  assert.equal(asked.searchParams.get('to'), '2');
});
