#!/usr/bin/env node
// Splits the Playwright suite across CI runners by how long the specs take, not
// by how many tests they hold (#749).
//
// The shared CI workflow gives every runner `--shard=i/n`, and Playwright cuts
// the suite into n runs of the same number of tests. A test that opens the app
// costs several times a test that calls the REST API, so the runners finished
// minutes apart (9.0, 6.2, 7.1, 8.1, 10.6 and 7.0 minutes) and the pull request
// waited for the slowest.
//
// The workflow cannot be told about time, but Playwright can: it cuts the
// suite into n *consecutive* slices, in file order, and slice i's size is
// `weights[i] / sum(weights)` of the tests (`PWTEST_SHARD_WEIGHTS`, read after
// the config file has loaded). So this works out where the cuts should fall for
// each runner to take the same time, and hands Playwright those slice sizes.
// Every test still runs exactly once; only where the cuts fall moves.
//
//   node bin/shard-plan.mjs [runners]          show the split and what it costs
//   node bin/shard-plan.mjs update <report>    record real times from a run's
//                                              playwright-report.json
//
// What a spec costs: the real time, once `tests/shard-timings.json` has it (the
// `update` command writes it), and otherwise an estimate from what the file
// does. The estimate was fitted to the six runners' real times before this
// existed: each test, each sign-in and each call to the REST API costs a
// fixed number of seconds (COSTS). A spec's real time is always better than
// the estimate, so record them when a run's report is to hand.

import { readdirSync, readFileSync, writeFileSync, existsSync } from 'node:fs';
import { dirname, join, relative, sep } from 'node:path';
import { fileURLToPath } from 'node:url';

const HERE = dirname(fileURLToPath(import.meta.url));

export const ROOT = join(HERE, '..');
export const SPEC_DIR = join(ROOT, 'tests', 'e2e');
export const TIMINGS_FILE = join(ROOT, 'tests', 'shard-timings.json');

/** Seconds a spec costs for each of these, fitted to the six runners' real times. */
export const COSTS = { test: 1.47, signIn: 2.13, request: 0.43 };

// The same count Playwright's own sharding is sized from in the shared workflow:
// `test(`, `test.skip(`… with a title first. Hooks and `test.describe` are not
// counted. A count, not a parse; `extraTests` in the timings file covers the
// few specs that make tests in a loop.
const TEST_CALL = /(^|[^\w.])test(\.(only|skip|slow|fixme|fail))?\s*\(\s*['"`]/gm;
const SIGN_IN = /signIn\(|signedIn\(|signInWithForm\(/g;
const REQUEST = /api\.(get|post|patch|put|del)\(|request\.(get|post|patch|put|delete)\(/g;

/** What a spec's source says it does. */
export function featuresOf(source) {
  return {
    tests: source.match(TEST_CALL)?.length ?? 0,
    signIns: source.match(SIGN_IN)?.length ?? 0,
    requests: source.match(REQUEST)?.length ?? 0,
  };
}

/** Seconds a spec is expected to take, from what it does. */
export function estimateSeconds({ tests, signIns, requests }) {
  return tests * COSTS.test + signIns * COSTS.signIn + requests * COSTS.request;
}

/**
 * Every spec under a folder, in the order Playwright runs them: each folder's
 * entries by name (locale order), going into a folder where it is met.
 */
export function specFiles(dir) {
  const found = [];

  for (const entry of readdirSync(dir, { withFileTypes: true }).sort((a, b) => a.name.localeCompare(b.name))) {
    const path = join(dir, entry.name);

    if (entry.isDirectory()) {
      found.push(...specFiles(path));
    } else if (/\.(spec|test)\.[cm]?[jt]sx?$/.test(entry.name)) {
      found.push(path);
    }
  }

  return found;
}

/** The recorded times and counts, or nothing recorded. */
export function readTimings(file = TIMINGS_FILE) {
  if (!existsSync(file)) {
    return { files: {}, extraTests: {} };
  }

  const timings = JSON.parse(readFileSync(file, 'utf8'));

  return { files: timings.files ?? {}, extraTests: timings.extraTests ?? {} };
}

/**
 * The suite's specs, in run order, each with how many tests it holds and how
 * many seconds it is expected to take.
 */
export function suite({ dir = SPEC_DIR, timings = readTimings() } = {}) {
  return specFiles(dir).map((path) => {
    const name = relative(dir, path).split(sep).join('/');
    const features = featuresOf(readFileSync(path, 'utf8'));
    const tests = features.tests + (timings.extraTests[name] ?? 0);
    const recorded = timings.files[name];

    return { name, tests, seconds: typeof recorded === 'number' ? recorded : estimateSeconds({ ...features, tests }), recorded: typeof recorded === 'number' };
  });
}

/**
 * Cuts specs, in order, into `runners` consecutive runs of near-equal seconds,
 * and returns how many tests each run holds. The cuts minimise how far every
 * run is from the average, squared, so one heavy spec cannot be hidden by
 * making the others lighter.
 *
 * Each run gets at least one spec while there are specs enough to go round.
 */
export function cuts(specs, runners) {
  const n = specs.length;
  const total = specs.reduce((sum, spec) => sum + spec.seconds, 0);
  const mean = total / runners;
  const upTo = [0];

  for (const spec of specs) {
    upTo.push(upTo[upTo.length - 1] + spec.seconds);
  }

  // best[r][k]: the least squared distance from the mean when the first k specs
  // are split into r runs; from[r][k]: where the last of those runs starts.
  const best = Array.from({ length: runners + 1 }, () => new Array(n + 1).fill(Infinity));
  const from = Array.from({ length: runners + 1 }, () => new Array(n + 1).fill(0));

  best[0][0] = 0;

  for (let r = 1; r <= runners; r += 1) {
    for (let k = 0; k <= n; k += 1) {
      for (let j = 0; j <= k; j += 1) {
        // An empty run is only allowed when there are fewer specs than runs.
        if (j === k && n >= runners) {
          continue;
        }

        const cost = best[r - 1][j] + (upTo[k] - upTo[j] - mean) ** 2;

        if (cost < best[r][k]) {
          best[r][k] = cost;
          from[r][k] = j;
        }
      }
    }
  }

  const sizes = [];

  for (let r = runners, k = n; r >= 1; r -= 1) {
    const j = from[r][k];

    sizes.unshift(specs.slice(j, k));
    k = j;
  }

  return sizes;
}

/**
 * The slice sizes to give Playwright for `runners` runners: how many tests each
 * run holds, so slice i ends exactly where run i's last spec does.
 */
export function weightsFor(specs, runners) {
  return cuts(specs, runners).map((run) => run.reduce((sum, spec) => sum + spec.tests, 0));
}

/** `--shard=2/6` or `--shard 2/6` in the arguments, or nothing. */
export function shardOf(argv) {
  for (let i = 0; i < argv.length; i += 1) {
    const found = /^--shard(?:=(.*))?$/.exec(argv[i]);

    if (found) {
      const value = found[1] ?? argv[i + 1] ?? '';
      const pair = /^(\d+)\/(\d+)$/.exec(value);

      return pair ? { current: Number(pair[1]), total: Number(pair[2]) } : null;
    }
  }

  return null;
}

/**
 * Called from playwright.config.js. When this run is one runner of several,
 * sets the slice sizes Playwright cuts the suite by; otherwise leaves it alone,
 * so `npm test` and a one-runner run are what they always were.
 * BWX_FORGE_COUNT_SHARDS=1 goes back to the plain split by test count.
 *
 * Returns the weights it set, or null.
 */
export function evenShards({ argv = process.argv, env = process.env } = {}) {
  const shard = shardOf(argv);

  if (!shard || shard.total < 2 || '1' === env.BWX_FORGE_COUNT_SHARDS) {
    return null;
  }

  const weights = weightsFor(suite(), shard.total);

  // Playwright reads this after the config has loaded, and takes the sizes in
  // the order of the runners.
  env.PWTEST_SHARD_WEIGHTS = weights.join(':');

  return weights;
}

/** Seconds each run is expected to take, for a split into `runners`. */
export function summary(specs, runners) {
  return cuts(specs, runners).map((run) => ({
    specs: run.length,
    tests: run.reduce((sum, spec) => sum + spec.tests, 0),
    seconds: run.reduce((sum, spec) => sum + spec.seconds, 0),
  }));
}

/**
 * How long each spec took, in seconds, from a Playwright JSON report.
 *
 * The report has no times for `beforeAll` and `afterAll`, and for a spec that
 * signs in and makes its site once, that is most of its time. But a test's
 * start is stamped before its spec's `beforeAll` runs, and the next test on the
 * worker starts only after the previous spec's `afterAll`. So each test is
 * given the time from its own start to the next start on its worker: its
 * duration, its spec's setup before it, and its spec's cleanup after it. The
 * last test on a worker runs to the end of the run, so the last spec's cleanup
 * is counted too.
 *
 * Tests that never reached a worker (skipped, worker -1) did no work and have no
 * real start, so they are left out.
 *
 * Tests are followed by runner slot (`parallelIndex`), not by worker: a worker
 * replaced after a failure hands its slot to a new one, and the time until the
 * new one's first test is the failed spec's setup, cleanup and restart.
 */
export function spans(report) {
  const byWorker = new Map();

  const visit = (suite) => {
    for (const spec of suite.specs ?? []) {
      for (const test of spec.tests ?? []) {
        // Every attempt: a retry is time the runner really spent.
        for (const result of test.results ?? []) {
          if ((result.workerIndex ?? 0) < 0) {
            continue;
          }

          const worker = result.parallelIndex ?? result.workerIndex ?? 0;
          const start = Date.parse(result.startTime);

          byWorker.set(worker, [...(byWorker.get(worker) ?? []), { file: spec.file, start, end: start + result.duration }]);
        }
      }
    }

    for (const child of suite.suites ?? []) {
      visit(child);
    }
  };

  for (const suite of report.suites ?? []) {
    visit(suite);
  }

  // When the run ended, if the report says: where the last spec's cleanup stops.
  const runEnd = report.stats?.startTime ? Date.parse(report.stats.startTime) + (report.stats.duration ?? 0) : 0;
  const found = new Map();

  // Only the slot still going at the end ran until the run did. One that ran
  // out of work earlier stopped there, and its last test is its own time.
  let lastEnd = 0;

  for (const results of byWorker.values()) {
    results.sort((a, b) => a.start - b.start);
    lastEnd = Math.max(lastEnd, ...results.map((result) => result.end));
  }

  for (const results of byWorker.values()) {
    const finishing = Math.max(...results.map((result) => result.end)) === lastEnd;

    results.forEach((result, i) => {
      const next = results[i + 1];
      const until = next ? next.start : finishing ? Math.max(result.end, runEnd) : result.end;

      found.set(result.file, (found.get(result.file) ?? 0) + Math.max(until, result.end) - result.start);
    });
  }

  return new Map([...found].map(([file, ms]) => [file, Math.round(ms / 100) / 10]));
}

/**
 * Specs the report holds only part of, whose time is not the whole spec's: one
 * with a test that was meant to run and did not (a serial spec stopped by a
 * failure, a run cut short), or with fewer tests than the spec has (a filtered
 * run).
 */
export function partial(report, specs = suite()) {
  const held = new Map();
  const cut = new Set();

  const visit = (suite) => {
    for (const spec of suite.specs ?? []) {
      for (const test of spec.tests ?? []) {
        held.set(spec.file, (held.get(spec.file) ?? 0) + 1);

        if ('skipped' === test.status && 'skipped' !== test.expectedStatus) {
          cut.add(spec.file);
        }
      }
    }

    suite.suites?.forEach(visit);
  };

  report.suites?.forEach(visit);

  for (const spec of specs) {
    if (held.has(spec.name) && held.get(spec.name) < spec.tests) {
      cut.add(spec.name);
    }
  }

  return cut;
}

function show(runners) {
  const specs = suite();
  const by = summary(specs, runners);
  const mean = by.reduce((sum, run) => sum + run.seconds, 0) / runners;
  const measured = specs.filter((spec) => spec.recorded).length;

  console.log(`${specs.length} specs, ${specs.reduce((sum, spec) => sum + spec.tests, 0)} tests; ${measured} timed from a real run, the rest estimated.`);
  by.forEach((run, i) => {
    console.log(`  runner ${i + 1}: ${String(run.specs).padStart(3)} specs ${String(run.tests).padStart(4)} tests  ${(run.seconds / 60).toFixed(1)} min  (${run.seconds >= mean ? '+' : '-'}${(Math.abs(run.seconds - mean) / 60).toFixed(1)} from the ${(mean / 60).toFixed(1)} min average)`);
  });
}

function update(reportFile) {
  const timings = readTimings();
  const report = JSON.parse(readFileSync(reportFile, 'utf8'));
  const seconds = spans(report);
  const cut = partial(report);
  let recorded = 0;

  for (const [file, took] of seconds) {
    // Part of a spec is not its time: keep what was known before.
    if (!cut.has(file)) {
      timings.files[file] = took;
      recorded += 1;
    }
  }

  const files = Object.fromEntries(Object.entries(timings.files).sort(([a], [b]) => a.localeCompare(b)));

  writeFileSync(TIMINGS_FILE, `${JSON.stringify({ ...ABOUT, files, extraTests: timings.extraTests }, null, 2)}\n`);
  console.log(`Recorded ${recorded} spec(s) from ${reportFile}; left ${seconds.size - recorded} that only partly ran.`);
}

/** Kept at the head of the timings file, so whoever opens it knows what it is. */
export const ABOUT = {
  about: [
    'Real seconds each spec took, by bin/shard-plan.mjs, so CI can give every runner the same amount of time.',
    'A spec not listed here is estimated from what it does. Refresh with: node bin/shard-plan.mjs update <playwright-report.json>.',
    'extraTests: tests a spec makes in a loop, which the source count misses.',
  ],
};

if (process.argv[1] && fileURLToPath(import.meta.url) === process.argv[1]) {
  const [first, second] = process.argv.slice(2);

  if ('update' === first) {
    update(second);
  } else {
    show(Number(first) || 6);
  }
}
