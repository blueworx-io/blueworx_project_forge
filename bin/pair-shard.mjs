// Which half of the two-site suite this run is (#748).
//
// CI runs the pair suite on two runners, each with its own studio and client
// site, and tells each which half to take with PAIR_SHARD, e.g. "1/2".
// Unset means the whole suite, which is what a developer's machine runs.
//
// A value that cannot be read is an error, never "run everything": a typo
// that quietly ran the full suite on both runners would double the wait while
// looking fine, and one that ran nothing is caught by check-tests-ran.mjs.

/**
 * @param {string | undefined} value e.g. "2/2"
 * @returns {{ current: number, total: number } | undefined}
 */
export function parsePairShard(value) {
  const text = (value ?? '').trim();
  if (text === '') return undefined;

  const match = /^(\d+)\/(\d+)$/.exec(text);
  const current = match ? Number(match[1]) : 0;
  const total = match ? Number(match[2]) : 0;

  if (!match || current < 1 || total < 1 || current > total) {
    throw new Error(`PAIR_SHARD must look like "1/2" (part/of), got "${text}".`);
  }
  return { current, total };
}
