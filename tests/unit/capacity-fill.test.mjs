import test from 'node:test';
import assert from 'node:assert/strict';

// #663. A Capacity cell's bar: finished work first, then what is still to do.
// It runs full and no further, and a cell that says Over is never part empty.

import { capacityAllDone, capacityFill } from '../../src/capacity-fill.mjs';

test('an overbooked cell fills the whole bar, even when its parts were rounded apart', () => {
  // 0.03 used against 0.02 available, its parts rounded to 0.01 each.
  const share = capacityFill({ used: 0.03, available: 0.02, committed: 0.01, completed: 0.01 });

  assert.equal(share.done + share.todo, 1);
  assert.equal(share.done, 0.5);
});

test('a cell with room fills as far as it is used', () => {
  const share = capacityFill({ used: 3, available: 6, committed: 2, completed: 1 });

  assert.equal(share.done, 1 / 6);
  assert.equal(share.todo, 2 / 6);
});

test('a cell with nothing used is empty', () => {
  assert.deepEqual(capacityFill({ used: 0, available: 6, committed: 0, completed: 0 }), { done: 0, todo: 0 });
});

test('time used with no hours set fills the bar', () => {
  const share = capacityFill({ used: 2, available: 0, committed: 2, completed: 0 });

  assert.equal(share.done + share.todo, 1);
});

test('a cell with work left too small to show is not all done', () => {
  assert.equal(capacityAllDone({ committed: 0, completed: 2, open: true }), false);
});

test('a cell with only finished work is all done', () => {
  assert.equal(capacityAllDone({ committed: 0, completed: 2, open: false }), true);
});

test('a cell from before the server said whether work is left goes by the hours', () => {
  assert.equal(capacityAllDone({ committed: 0, completed: 2 }), true);
  assert.equal(capacityAllDone({ committed: 1, completed: 2 }), false);
});
