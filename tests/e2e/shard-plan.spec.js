import { test, expect } from '@playwright/test';
import { spawnSync } from 'node:child_process';
import { createRequire } from 'node:module';
import { fileURLToPath } from 'node:url';

import { suite } from '../../bin/shard-plan.mjs';

// #749. CI hands every runner `--shard=i/n`, and bin/shard-plan.mjs turns that
// into slices of equal time instead of equal test counts. This asks Playwright
// itself what each runner would take, which is the only way to know the hand-off
// still works: if a Playwright update stopped honouring the slice sizes, the
// runners would quietly go back to splitting by test count.
//
// It needs no WordPress and no browser: it only lists tests.

const RUNNERS = 6;
const ROOT = fileURLToPath(new URL('../..', import.meta.url));
const CLI = createRequire(import.meta.url).resolve('@playwright/test/cli');

/** The tests runner `current` of `RUNNERS` would run (all of them, for none), by spec file and by Playwright's own id. */
function listed(current) {
  // This spec may itself be running inside a runner, where the slice sizes are
  // already set for the environment of the run; the listing sets its own.
  const env = { ...process.env, CI: '' };

  delete env.PWTEST_SHARD_WEIGHTS;
  delete env.PLAYWRIGHT_JSON_OUTPUT_NAME;
  delete env.PLAYWRIGHT_JSON_OUTPUT_FILE;
  delete env.BWX_FORGE_COUNT_SHARDS;

  const run = spawnSync(process.execPath, [CLI, 'test', '--list', '--reporter=json', ...(current ? [`--shard=${current}/${RUNNERS}`] : [])], {
    cwd: ROOT,
    env,
    encoding: 'utf8',
    maxBuffer: 64 * 1024 * 1024,
    // A listing that hangs must fail on its own: while it runs, this test's
    // timeout cannot interrupt it.
    timeout: 60_000,
  });

  expect(run.status, run.error ? String(run.error) : run.stderr).toBe(0);

  const per = new Map();
  const ids = [];
  const visit = (node) => {
    for (const one of node.specs ?? []) {
      per.set(one.file, (per.get(one.file) ?? 0) + one.tests.length);
      ids.push(one.id);
    }

    node.suites?.forEach(visit);
  };

  JSON.parse(run.stdout).suites.forEach(visit);

  return { per, ids };
}

test('every test is on exactly one runner, and the runners each take their share of the time', async () => {
  test.setTimeout(240_000);

  const specs = suite();
  const by = new Map(specs.map((one) => [one.name, one]));
  const whole = listed(null);
  const runs = Array.from({ length: RUNNERS }, (_, i) => listed(i + 1));

  // Every test, by name, on exactly one runner: the runners' lists together are
  // the whole suite's, none left out and none twice.
  expect(runs.flatMap((run) => run.ids).sort()).toEqual([...whole.ids].sort());

  // The source count the plan is made from must match what Playwright finds.
  // A few off is a spec that makes tests in a loop; list it under extraTests in
  // tests/shard-timings.json so the cuts fall where they were meant to.
  const off = specs.reduce((sum, one) => sum + Math.abs(one.tests - (whole.per.get(one.name) ?? 0)), 0);

  expect(off, 'tests Playwright finds that bin/shard-plan.mjs does not count, or the reverse').toBeLessThanOrEqual(4);

  // The time each runner is expected to take: its tests, at their spec's pace.
  const seconds = runs.map(({ per }) => [...per].reduce((sum, [file, count]) => sum + (count * by.get(file).seconds) / by.get(file).tests, 0));
  const mean = seconds.reduce((a, b) => a + b, 0) / RUNNERS;
  // No runner can take less than the slowest spec, which is never split.
  const best = Math.max(mean, ...specs.map((one) => one.seconds));

  expect(
    Math.max(...seconds) - best,
    `runners expected to take ${seconds.map((s) => (s / 60).toFixed(1)).join(', ')} minutes, average ${(mean / 60).toFixed(1)}`
  ).toBeLessThanOrEqual(60);
});
