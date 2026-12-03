# Reminder Priority Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Reminders carry a task priority (Low, Normal, High, Urgent); urgent ones go into Today and onto the standup at once.

**Architecture:** A `priority` column on the recurring sources table, validated and stored like a reminder's `category`, written into each copy by `Reminders::values()` and re-synced by `Reminders::sync()`. The front end adds a select to the shared reminder form, a tag column to the Reminders list, and drops the "reminder waits for its first day" exception for urgent work in `viewOf()`.

**Tech Stack:** PHP 8 (WordPress, PHPUnit), React + TypeScript (Vite), Playwright.

**Spec:** `docs/superpowers/specs/2026-12-03-reminder-priority-design.md` (issue #732)

## Global Constraints

- Priorities are exactly `Fields::PRIORITIES`: `low`, `normal`, `high`, `urgent`. Default `normal`.
- Bad value message: "Pick a priority."
- Schema 58 → 59; column `priority varchar(20) NOT NULL DEFAULT 'normal'` on `bwx_forge_recurring`, after `category`.
- Version 2.234.1 → 2.235.0 (minor) in `package.json`, both plugin headers and version constants; changelog entry in plain words.
- `src/rules.ts` updated in the same PR.

## Review Focus

- An edit that changes only priority must still update every unticked copy (sync must include `priority` in the fields it writes). Pinned in Task 1's sync test via `values()`, and Task 2's e2e edit step.
- A ticked copy keeps the priority it had when ticked. Covered by `sync()`'s existing skip of ticked copies; no new test.
- An urgent reminder with no dates at all stays under No date (that branch runs before the urgent one in `viewOf()`); keep the order.
- A reminder saved before this change reads `normal` (column default; `shape()` falls back to `normal` on empty). Pinned in Task 1.
- Convert to task keeps priority, through `task_values()` → `values()`. Pinned in Task 1.

---

### Task 1: Store and copy a reminder's priority

**Files:**
- Modify: `includes/Data/Schema.php` (`VERSION` 59; `priority` column in the `$recurring` definition)
- Modify: `includes/Recurring/Sources.php` (`WRITABLE` gains `priority`; `create()` default `'priority' => 'normal'`; row shape gains `'priority' => '' === $p ? 'normal' : $p`)
- Modify: `includes/Recurring/Reminders.php` (`validate()`, `values()`, `sync()`)
- Modify: `includes/Rest/RemindersController.php` (`shape()` gains `priority`)
- Test: `tests/php/RemindersTest.php`

**Interfaces:**
- Produces: `GET/POST/PATCH /reminders` accept and answer `priority: 'low'|'normal'|'high'|'urgent'`. Each copy's work item `priority` equals the reminder's.

- [ ] **Step 1: Write the failing tests** in `RemindersTest.php`:
  - `test_priority_defaults_to_normal_and_must_be_one_of_the_four`: `validate( good(), false )['values']['priority'] === 'normal'`; with `'priority' => 'urgent'` it is `'urgent'`; with `'priority' => 'asap'`, `errors['priority'] === 'Pick a priority.'`; `validate( array( 'title' => 'x' ), true )` has no `priority` key in values.
  - `test_a_copy_and_a_converted_task_carry_the_priority`: a source with `'priority' => 'high'` gives `values( $source, 'usr_abc123' )['priority'] === 'high'` and `task_values( $source, array( 'usr_abc123' ), '2026-10-01' )['priority'] === 'high'`; a source with no `priority` key gives `'normal'`.
- [ ] **Step 2: Run** `vendor/bin/phpunit --filter RemindersTest` — expect both new tests to FAIL.
- [ ] **Step 3: Implement.** `validate()`: same pattern as `category`, checking against `Fields::PRIORITIES`. `values()`: `'priority' => in_array( $p, Fields::PRIORITIES, true ) ? $p : 'normal'` where `$p = (string) ( $source['priority'] ?? '' )`. `sync()`: add `'priority'` to the keys passed to `Items::update`. Schema, Sources and controller changes as listed under Files.
- [ ] **Step 4: Run** `vendor/bin/phpunit` — expect all PASS. Run `vendor/bin/phpcs` on the four PHP files — expect clean.
- [ ] **Step 5: Commit** `Store a reminder's priority and give it to every copy (#732)`.

### Task 2: Set and show it; urgent reminders go to Today

**Files:**
- Modify: `src/types.ts` (`Reminder.priority: 'low' | 'normal' | 'high' | 'urgent'`)
- Modify: `src/components/ReminderForm.tsx` (`ReminderDraft.priority`, `blank()` → `'normal'`, `fromReminder()`, `body()`; a Priority select after Type, `id`/`data-testid` `bwx-reminder-priority`, options Low/Normal/High/Urgent, disabled when `readOnly`)
- Modify: `src/components/RemindersScreen.tsx` (column `{ key: 'priority', label: 'Priority', width: 110 }` after Type, `sortBy: priorityRank`, rendered as `<Tag tone={ PRIORITY_TONE[...] }>` with `data-testid="bwx-reminder-priority-tag"`)
- Modify: `src/mytasks.ts` (`viewOf()`: urgent → `'today'` for reminders too; keep the No date branch first; update the comment)
- Modify: `src/rules.ts` (reminders section: new rule "A reminder has a priority, like a task: Low, Normal, High or Urgent, Normal by default. An urgent reminder is in Today and on the standup straight away, before its first day." with a why; and in the My tasks rule at "An urgent task is in Today…" drop "A reminder still waits for its first day.")
- Test: `tests/e2e/reminders.spec.js`

**Interfaces:**
- Consumes: Task 1's `priority` on `/reminders` and on each copy's work item.

- [ ] **Step 1: Write the failing test** `an urgent reminder is in Today and on the standup before its first day, and a priority change reaches the copy`:
  - admin makes a site and a staff person (pattern from the "in My tasks a reminder waits by its start" test); `POST /reminders` with `priority: 'urgent'`, `starts_on: plus(today, 7)`; expect 200 and `body.reminder.priority === 'urgent'` (use whatever key the existing POST answer uses).
  - as the person, `#screen=mytasks`: the Today tab has one row with the title.
  - as admin, `#screen=standup`, work section expanded: the copy's card (`data-subject` = the copy's `item_id`) is visible and its `bwx-standup-priority` reads `/urgent/i`.
  - admin opens `#screen=reminders`: the row's `bwx-reminder-priority-tag` reads `urgent`; opens the reminder, sets `bwx-reminder-priority` to `low`, saves; `GET /reminders` shows `low`, and the person's My tasks Today no longer lists it.
- [ ] **Step 2: Run** (studio instance up, `npm run build` first) `npx playwright test tests/e2e/reminders.spec.js -g "urgent reminder"` — expect FAIL.
- [ ] **Step 3: Implement** the Files list above.
- [ ] **Step 4: Run** `npm run build`, then the reminders spec, `my-tasks.spec.js`, `my-tasks-due-today.spec.js` and `priority-order.spec.js` — expect PASS.
- [ ] **Step 5: Commit** `Set a reminder's priority; urgent ones go straight to Today (#732)`.

### Task 3: Version and changelog

- [ ] Bump to 2.235.0 in `package.json`, `blueworx-forge.php` and `client/blueworx-forge-client.php` (headers and constants). Changelog: "### Added — Reminders now have a priority, like tasks. An urgent reminder goes into Today and onto the standup straight away."
- [ ] `npm run lint`, `composer lint`, `npm run build` — expect clean.
- [ ] Commit `Version 2.235.0 (#732)`.
