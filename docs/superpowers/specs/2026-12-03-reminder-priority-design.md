# Reminder priority — design

Issue #732. Luke, 2026-12-03: "I want the ability to set priority for
Reminders … same as tasks, urgent goes in Today and on the standup."

## Shape

- A reminder has a priority: Low, Normal, High or Urgent, the same four as a
  task (`Fields::PRIORITIES`). Normal by default.
- Set on the reminder form and in the reminder panel; whoever may change the
  reminder (its author or an administrator) may change it.
- The Reminders list shows it as a coloured tag (`PRIORITY_TONE`), sortable by
  `priorityRank`.
- Every copy carries it (`Reminders::values()`), and an edit updates the
  copies nobody has ticked (`Reminders::sync()`). Convert to task keeps it,
  since `task_values()` builds on `values()`.
- Urgent is urgent as for a task: Today in My tasks whatever its dates, and on
  the standup. The exception in `viewOf()` that kept an urgent reminder waiting
  for its first day goes. The standup already shows urgent work from Up Next
  on, where a copy is placed, so it needs no change.
- `src/rules.ts` says so.

## Approaches

1. **Priority on the reminder, copied to each copy** (picked). One field on
   the source, like its type; the copies are written from it, as their title
   and dates already are.
2. Priority on each copy only, set per person. Rejected: one reminder could
   be urgent for one person and low for another, and the form edits the
   reminder, not a copy.

## Data

A `priority varchar(20) NOT NULL DEFAULT 'normal'` column on
`bwx_forge_recurring` (schema 58 → 59). Existing reminders read as Normal,
which is what their copies already hold. Recurring tasks share the table and
are left as they are.

## Builder's calls

- Validation message for a bad value: "Pick a priority."
- The list column sits after Type.
