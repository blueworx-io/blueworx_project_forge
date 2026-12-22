import test from 'node:test';
import assert from 'node:assert/strict';

// #748. The pair suite runs as two halves on two runners; PAIR_SHARD says which.

import { parsePairShard } from '../../bin/pair-shard.mjs';

test('unset or blank means the whole suite', () => {
  assert.equal(parsePairShard(undefined), undefined);
  assert.equal(parsePairShard(''), undefined);
  assert.equal(parsePairShard('  '), undefined);
});

test('reads part/of', () => {
  assert.deepEqual(parsePairShard('1/2'), { current: 1, total: 2 });
  assert.deepEqual(parsePairShard(' 2/2 '), { current: 2, total: 2 });
});

test('refuses anything it cannot read rather than running everything', () => {
  for (const bad of ['1', '0/2', '3/2', '1/0', 'a/b', '1/2/3', '-1/2', '1-2']) {
    assert.throws(() => parsePairShard(bad), /PAIR_SHARD/, bad);
  }
});
