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

/** The tests runner `current` of `RUNNERS` would run, by spec file. */
function listed(current) {
  // This spec may itself be running inside a runner, where the slice sizes are
  // already set for the environment of the run; the listing sets its own.
  const env = { ...process.env, CI: '' };

  delete env.PWTEST_SHARD_WEIGHTS;
  delete env.PLAYWRIGHT_JSON_OUTPUT_NAME;
  delete env.BWX_FORGE_COUNT_SHARDS;

  const run = spawnSync(process.execPath, [CLI, 'test', '--list', '--reporter=json', `--shard=${current}/${RUNNERS}`], {
    cwd: ROOT,
    env,
    encoding: 'utf8',
    maxBuffer: 64 * 1024 * 1024,
  });

  expect(run.status, run.stderr).toBe(0);

  const per = new Map();
  const visit = (node) => {
    for (const one of node.specs ?? []) {
      per.set(one.file, (per.get(one.file) ?? 0) + one.tests.length);
    }

    node.suites?.forEach(visit);
  };

  JSON.parse(run.stdout).suites.forEach(visit);

  return per;
}

test('the runners each take their share of the time, and the suite is run once between them', async () => {
  test.setTimeout(180_000);

  const specs = suite();
  const by = new Map(specs.map((one) => [one.name, one]));
  const runs = Array.from({ length: RUNNERS }, (_, i) => listed(i + 1));

  // Every test on exactly one runner.
  const total = new Map();

  for (const run of runs) {
    for (const [file, count] of run) {
      total.set(file, (total.get(file) ?? 0) + count);
    }
  }

  expect([...total.keys()].sort()).toEqual(specs.map((one) => one.name).sort());

  // The source count the plan is made from must match what Playwright finds.
  // A few off is a spec that makes tests in a loop; list it under extraTests in
  // tests/shard-timings.json so the cuts fall where they were meant to.
  const off = specs.reduce((sum, one) => sum + Math.abs(one.tests - (total.get(one.name) ?? 0)), 0);

  expect(off, 'tests Playwright finds that bin/shard-plan.mjs does not count, or the reverse').toBeLessThanOrEqual(4);

  // The time each runner is expected to take: its tests, at their spec's pace.
  const seconds = runs.map((run) => [...run].reduce((sum, [file, count]) => sum + (count * by.get(file).seconds) / by.get(file).tests, 0));
  const mean = seconds.reduce((a, b) => a + b, 0) / RUNNERS;

  expect(
    Math.max(...seconds) - mean,
    `runners expected to take ${seconds.map((s) => (s / 60).toFixed(1)).join(', ')} minutes, average ${(mean / 60).toFixed(1)}`
  ).toBeLessThanOrEqual(60);
});
