/**
 * How full a Capacity cell is, as two shares for the bar: finished work
 * first, then what is still to do (#384). Together they run full and no
 * further; where there is more than fits, each keeps its proportion of the
 * whole.
 *
 * Plain JavaScript with no DOM, so it can be tested with node alone.
 *
 * @param {{ used?: number, available: number, committed: number, completed: number }} position A cell.
 * @returns {{ done: number, todo: number }}
 */
export function capacityFill(position) {
  const used = position.used ?? position.committed + position.completed;

  if (used <= 0) {
    return { done: 0, todo: 0 };
  }

  const whole = position.available <= 0 ? 1 : Math.min(1, used / position.available);

  // Shared out by the parts' own total, not by the combined figure: each part
  // is rounded on its own, so the two need not add up to it, and a full bar
  // would otherwise show part empty (#663).
  const parts = Math.max(0, position.completed) + Math.max(0, position.committed);

  if (parts <= 0) {
    return { done: 0, todo: whole };
  }

  return { done: whole * (Math.max(0, position.completed) / parts), todo: whole * (Math.max(0, position.committed) / parts) };
}

/**
 * Some time used, and none of it still to do (#650). Goes by whether the
 * server says work is left, since a few seconds still to do round to nothing
 * on screen but leave the day unfinished (#663).
 *
 * @param {{ committed: number, completed: number, open?: boolean }} position A cell.
 * @returns {boolean}
 */
export function capacityAllDone(position) {
  const left = position.open ?? position.committed > 0;

  return !left && 0 < position.completed;
}
