import test from 'node:test';
import assert from 'node:assert/strict';
import { mkdtempSync, mkdirSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';

// #749. The CI runners are given slices of the suite that take the same time,
// not the same number of tests.

import { cuts, estimateSeconds, evenShards, featuresOf, partial, shardOf, spans, specFiles, suite, summary, weightsFor } from '../../bin/shard-plan.mjs';

const spec = (name, tests, seconds) => ({ name, tests, seconds });

test('shardOf reads both ways of writing the runner, and nothing else', () => {
  assert.deepEqual(shardOf(['node', 'playwright', 'test', '--shard=3/6']), { current: 3, total: 6 });
  assert.deepEqual(shardOf(['node', 'playwright', 'test', '--shard', '2/4']), { current: 2, total: 4 });
  assert.equal(shardOf(['node', 'playwright', 'test']), null);
  assert.equal(shardOf(['node', 'playwright', 'test', '--shard=banana']), null);
});

test('the cuts give every runner the same time, and keep the specs in order', () => {
  // Ten quick specs, then two slow ones: by test count the slow ones would sit
  // with the quick ones; by time they stand nearly alone.
  const specs = [
    ...Array.from({ length: 10 }, (_, i) => spec(`quick-${i}`, 5, 10)),
    spec('slow-a', 2, 100),
    spec('slow-b', 2, 100),
  ];
  const runs = cuts(specs, 3);

  assert.deepEqual(runs.flat().map((s) => s.name), specs.map((s) => s.name), 'every spec once, in order');
  assert.equal(runs.length, 3);

  const seconds = runs.map((run) => run.reduce((sum, s) => sum + s.seconds, 0));

  assert.ok(Math.max(...seconds) - Math.min(...seconds) <= 20, `runs of ${seconds.join(', ')} seconds`);
});

test('the weights are how many tests each run holds, so Playwright cuts where the runs end', () => {
  const specs = [spec('a', 4, 10), spec('b', 1, 40), spec('c', 3, 10), spec('d', 2, 40)];
  const weights = weightsFor(specs, 2);

  assert.equal(weights.length, 2);
  assert.equal(weights.reduce((a, b) => a + b, 0), 10);
  assert.deepEqual(weights, [5, 5]);
});

test('fewer specs than runners still gives one weight for every runner', () => {
  const weights = weightsFor([spec('a', 3, 10), spec('b', 2, 10)], 4);

  assert.equal(weights.length, 4);
  assert.equal(weights.reduce((a, b) => a + b, 0), 5);
});

test('featuresOf counts tests, sign-ins and calls to the API, and not hooks or describes', () => {
  const source = `
    test.describe('group', () => {
      test.beforeEach(async ({ page }) => { await signIn(page); });
      test('one', async ({ api }) => { await api.post('/x'); await api.get('/y'); });
      test.skip('two', async () => {});
      test.slow();
    });
  `;

  assert.deepEqual(featuresOf(source), { tests: 2, signIns: 1, requests: 2 });
  assert.ok(estimateSeconds({ tests: 1, signIns: 1, requests: 1 }) > estimateSeconds({ tests: 1, signIns: 0, requests: 0 }));
});

test('summary and cuts agree, and the specs are read in the order Playwright runs them', () => {
  const dir = mkdtempSync(join(tmpdir(), 'bwx-shards-'));

  mkdirSync(join(dir, 'zz'));
  writeFileSync(join(dir, 'b.spec.js'), "test('b', () => {});");
  writeFileSync(join(dir, 'a.spec.js'), "test('a1', () => {}); test('a2', () => {});");
  writeFileSync(join(dir, 'zz', 'c.spec.js'), "test('c', () => {});");
  writeFileSync(join(dir, 'helper.js'), "test('not a spec', () => {});");

  assert.deepEqual(specFiles(dir).map((f) => f.slice(dir.length + 1).replaceAll('\\', '/')), ['a.spec.js', 'b.spec.js', 'zz/c.spec.js']);

  const specs = suite({ dir, timings: { files: { 'b.spec.js': 90 }, extraTests: { 'a.spec.js': 1 } } });

  assert.deepEqual(specs.map((s) => [s.name, s.tests, s.recorded]), [['a.spec.js', 3, false], ['b.spec.js', 1, true], ['zz/c.spec.js', 1, false]]);
  assert.equal(specs[1].seconds, 90, 'a recorded time is used as it is');
  assert.deepEqual(summary(specs, 2).map((run) => run.tests), weightsFor(specs, 2));
});

test('a run that is not one runner of several is left alone', () => {
  for (const argv of [['node', 'playwright', 'test'], ['node', 'playwright', 'test', '--shard=1/1']]) {
    const env = {};

    assert.equal(evenShards({ argv, env }), null);
    assert.equal(env.PWTEST_SHARD_WEIGHTS, undefined);
  }
});

test('BWX_FORGE_COUNT_SHARDS=1 goes back to the plain split by test count', () => {
  const env = { BWX_FORGE_COUNT_SHARDS: '1' };

  assert.equal(evenShards({ argv: ['node', 'playwright', 'test', '--shard=1/6'], env }), null);
  assert.equal(env.PWTEST_SHARD_WEIGHTS, undefined);
});

test('one runner of six gets six weights that add up to every test in the suite', () => {
  const env = {};
  const weights = evenShards({ argv: ['node', 'playwright', 'test', '--shard=2/6'], env });
  const all = suite().reduce((sum, s) => sum + s.tests, 0);

  assert.equal(weights.length, 6);
  assert.equal(weights.reduce((a, b) => a + b, 0), all);
  assert.equal(env.PWTEST_SHARD_WEIGHTS, weights.join(':'));
});

test('the real suite is split to within a minute of the best it can be', () => {
  const specs = suite();
  const slowest = Math.max(...specs.map((s) => s.seconds));

  for (const runners of [2, 3, 4, 5, 6]) {
    const seconds = summary(specs, runners).map((run) => run.seconds);
    const mean = seconds.reduce((a, b) => a + b, 0) / runners;
    // No runner can take less than the slowest spec, which is never split.
    const best = Math.max(mean, slowest);

    assert.ok(Math.max(...seconds) - best <= 60, `${runners} runners: ${seconds.map((s) => Math.round(s)).join(', ')} seconds, best possible ${Math.round(best)}`);
  }
});

test('spans gives each test the time until the next one starts, so setup and cleanup belong to the spec that ran them', () => {
  const at = (file, workerIndex, start, duration) => ({ file, tests: [{ results: [{ workerIndex, startTime: `2026-01-01T00:${start}Z`, duration }] }] });
  const report = {
    stats: { startTime: '2026-01-01T00:00:00.000Z', duration: 100_000 },
    suites: [{
      specs: [],
      suites: [{
        specs: [
          at('x.spec.js', 0, '00:10.000', 5000),
          at('x.spec.js', 0, '00:20.000', 10_000),
          // A test that never reached a worker has no real start.
          at('skipped.spec.js', -1, '00:30.000', 0),
          at('y.spec.js', 0, '01:00.000', 2500),
        ],
      }],
    }],
  };

  // x: 10 s until its second test, then 40 s until y starts (its own 10 s and
  // 30 s of cleanup). y: from its start to the end of the run, at 100 s.
  assert.deepEqual([...spans(report)], [['x.spec.js', 50], ['y.spec.js', 40]]);
});

test('spans follows a replaced worker into the new one on its slot, and stops a slot that ran out of work at its last test', () => {
  const at = (file, workerIndex, parallelIndex, start, duration) => ({ file, tests: [{ results: [{ workerIndex, parallelIndex, startTime: `2026-01-01T00:${start}Z`, duration }] }] });
  const report = {
    stats: { startTime: '2026-01-01T00:00:00.000Z', duration: 300_000 },
    suites: [{
      specs: [
        // Its setup failed: the reported 5 s leave out the setup and the restart.
        at('failed.spec.js', 0, 0, '00:10.000', 5000),
        // The new worker on the same slot, which ran on to the end.
        at('later.spec.js', 1, 0, '00:20.000', 10_000),
        // A second slot that ran out of work early.
        at('other.spec.js', 2, 1, '00:05.000', 4000),
      ],
    }],
  };

  assert.deepEqual([...spans(report)], [['failed.spec.js', 10], ['later.spec.js', 280], ['other.spec.js', 4]]);
});

test('partial names the specs a report holds only part of', () => {
  const spec = (file, ...tests) => ({ file, tests: tests.map(([status, expectedStatus]) => ({ status, expectedStatus })) });
  const report = {
    suites: [{
      specs: [
        spec('whole.spec.js', ['expected', 'passed'], ['skipped', 'skipped']),
        // A serial spec that stopped at its first failure.
        spec('stopped.spec.js', ['unexpected', 'passed'], ['skipped', 'passed']),
        // A filtered run: one of its two tests.
        spec('filtered.spec.js', ['expected', 'passed']),
      ],
    }],
  };
  const specs = [{ name: 'whole.spec.js', tests: 2 }, { name: 'stopped.spec.js', tests: 2 }, { name: 'filtered.spec.js', tests: 2 }, { name: 'absent.spec.js', tests: 3 }];

  assert.deepEqual([...partial(report, specs)].sort(), ['filtered.spec.js', 'stopped.spec.js']);
});
