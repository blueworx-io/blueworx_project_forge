# Changelog

All notable changes to Forge Project Management are documented here.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

Releases before 1.37.0 predate this file; their history is in the repository's
commits and pull requests.

## [2.242.0] - 2026-12-24

### Added

- Each subscription's name (for example "comsquash.club") now shows on the Subscriptions list, under the product, so you can tell which website or email is renewing when a client has several. New renewal reminder cards carry it in their title: "Subscription Renewal: Acme Ltd - comsquash.club - (£120.00)". The name is asked of the BlueWorx site plugin on blueworx.io through the `blueworx_subscription_name` filter, using SureCart's subscription id. With no name, or without that plugin, the list and the reminders read exactly as before. Reminders already on the board keep the title they have (#754). A name with "&" or a line break in it reads as written, on one line.

## [2.241.3] - 2026-12-22

### Changed

- The automatic checks on a pull request split the tests across the six runners by how long each test file takes, not by how many tests it holds. Before, the runners finished 6 to 10 minutes apart (9.0, 6.2, 7.1, 8.1, 10.6 and 7.0), and the pull request waited for the slowest. `bin/shard-plan.mjs` now works out where each runner's share ends, so they should finish within about a minute of each other. Until real times are recorded in `tests/shard-timings.json` (`node bin/shard-plan.mjs update <report>`), it estimates a file's time from how many tests, sign-ins and calls to the server it makes, an estimate fitted to the six runners' real times. Every test still runs exactly once. Nothing in the product changes (#749).

### Fixed

- The Availability screen tests no longer wait a full minute for the app and then run the whole file again when the page is slow to come. They wait 30 seconds, ask for the page once more, and write down what the page showed and which requests failed, so a page that really cannot load still fails, and says why. The cause of the page not loading could not be reproduced here (the local test site answers one request at a time, where CI's answers four), so what the tests record on the next occurrence is what will find it (#749).

## [2.241.2] - 2026-12-22

### Changed

- The two-site test run no longer waits out the client site's one-minute limits. The client plugin now reads how old a saved copy may get, and how long to leave between page-load checks for email, through two filters that default to the same sixty seconds, so a live client site behaves exactly as before. The test client site sets both to two seconds from a file the test setup writes into that site only, and the tests that waited a minute for them (an onboarding step sent back, a checklist step sent back, the client email, told once) now check every second instead of every five to thirty. Those tests no longer assume the first email attempt has not happened yet, because on the test site the page that sends a request can already start it.

## [2.241.1] - 2026-12-22

### Changed

- The two-site test suite can now be run in two halves. Setting `PAIR_SHARD` to `1/2` or `2/2` makes a run take only that half of the spec files (79 and 78 of the 157 tests), so CI can run the halves on two runners at once, each with its own studio and client site. A value it cannot read stops the run rather than running everything, and a half that runs no tests still fails. Without it the whole suite runs, as before. The workflow change that uses this is still to be made (#748).

## [2.241.0] - 2026-12-21

### Added

- A Design Review stage between Design Process and In Development. A task with a designer now goes Design Process, then Design Review, then into development: the designer's checks are done on leaving Design Process, and the reviewer signs off the design in Design Review before the build starts. A task with no designer skips Design Review, the same way it skips Design Process, and cannot be sent back to it. Design Review shows on the Work Board, in reports and on the rules page. The reviewer (or the deliverer, when the Agent reviews) gets a Slack message when a design is ready for sign-off, an admin override cannot put a task with no designer into Design Review, and the designer's Capacity hours count as done once the design reaches Design Review (#736).

### Changed

- The reviewer's design approval and the support-hours check now belong to leaving Design Review rather than Design Process. A task that already had its design approval recorded while in Design Process is asked for it again in Design Review, and a design sent back from Design Review needs a fresh approval when it returns (the earlier one stays on the task's record). A design approval is only taken while the task is in Design Review, and from a task panel left open from before the design was sent back it is refused. A design approval must say which version of the task it is for, from the task panel and the Daily standup alike, and one that is written just as the task is sent back is taken straight back out (and if that cannot be done, the approval fails with an error rather than being quietly kept). An approval picked just after the reviewer's own edit uses the version that edit left, so it is not refused. Resuming a paused Design Review does not send the sign-off alert again, but a task moved into Design Review from a pause elsewhere does (#736). Who and hours already lists Designer first (#663), so that part needed no change (#736).

## [2.240.3] - 2026-12-21

### Fixed

- The rules page now says on the calendar rule that an urgent reminder moves into Today in My tasks at once, before its first day, as the priority rule above it already says. Nothing else changes: reminders already carry a priority, and an urgent one already shows in Today and on the standup (#732).

### Changed

- The settings-style admin screens on the studio and client sites take the shared design system's latest look: slightly larger buttons and boxes, field labels in normal case rather than capitals, and softer greys.

## [2.240.2] - 2026-12-08

### Fixed

- The Up next list no longer holds a running schedule's coming days again for every card it checks. Each card keeps only the stored work on its days, and the schedule and meeting days are worked out from reads the list already shares (cards on the same days share one answer, and only the latest is kept), so the list uses less memory and still shows the same items and the same capacity answers (#730).

## [2.240.1] - 2026-12-08

### Fixed

- A recurring task that was ticked off and then sent back or reopened now shows on your task list again. Before, the old ticks stayed on it, so Forge still treated it as done and hid it from Today (#741).

## [2.240.0] - 2026-12-07

### Added

- A "Spread time" tick box in Who and hours. Ticked, an item's time is spread across the stretches between its dates in Capacity: the designer's from Design by to the day before Deliver by, the doer's from Deliver by to the day before Review by, the reviewer's from Review by to the day before Release by. Whoever comes last stays on their own day. Unticked, every person's hours sit on a single day again, as before. It only changes the items that are ticked (#663).

### Changed

- Who and hours now lists Designer first, then Doing the work, Reviewing it and Delivering it, the order the work happens in (#663).

## [2.239.4] - 2026-12-07

### Changed

- The browser tests no longer make an extra WordPress request to check a reused sign-in is still good. The page the person lands on already says so, so each reused sign-in is one page load instead of two (#667).

## [2.239.3] - 2026-12-06

### Changed

- The test suite now signs each person in through the login form once per run and reuses that session for every later sign-in, so the browser tests spend far less time logging in. The tests that are about logging in still use the form every time (#667).

## [2.239.2] - 2026-12-06

### Fixed

- The Up next list no longer takes minutes to load. For each card it asked the database again who was free over that card's own days, what support hours the site had and who the over-booked people were, so a few hundred cards at Up next made thousands of queries and tied up the shared server. It now reads those once for the whole list. The same cards are listed, and each says the same about whether it is ready to move (#730).

## [2.239.1] - 2026-12-03

### Fixed

- A client site no longer marks its saved copy as taken out of every page's load when it could not confirm that. It tries again on the next page instead.

## [2.239.0] - 2026-12-03

### Added

- Reminders now have a priority, like tasks: Low, Normal, High or Urgent. An urgent reminder goes into Today on My tasks and onto the standup straight away, before its first day.

## [2.238.0] - 2026-12-03

### Added

- Forge now checks that each client site loads, not just its Cloudways server. Every fifteen minutes it visits each active client site's address. A site that gives no answer, times out or returns a 5xx error is flagged on the Servers page, under Sites not loading and on its application, even while its server shows as running. The flag clears by itself when the site loads again, and Check now asks for the flagged sites to be looked at again. Only one site is ever being checked at a time: the scheduled round and Check now go through the same background job (#629).

### Fixed

- On a site that uses plain permalinks, Check now on the Servers page, and other screens that ask for a filtered list such as Capacity, no longer fail with "not found" (#629).

## [2.237.0] - 2026-12-03

### Changed

- Settings is now one set of tabs: Connections, Updates, Google Calendar and How Forge behaves. Only the open section shows, instead of one long page. The open tab is kept in the address, so a refresh or a shared link opens the same one. The runner key sits under Connections (#655).
- "Make key" no longer replaces a runner key someone made in another tab, so the runner using it keeps working. A new key is offered to copy only while it is still the site's key (#655).

## [2.234.1] - 2026-11-30

### Changed

- Forge now fills in at most 10 minutes each for review and delivery time, instead of 20% and 10% of the estimate. Most review happens in the chat, so the bigger figures made the reviewer's capacity spike. You can still type more on a card that needs it.

## [2.234.0] - 2026-11-28

### Added

- Sites now tell Forge which plugin versions they run.

## [2.233.3] - 2026-11-28

### Fixed

- The Availability screen tests no longer fail now and then. They gave the app and the screen's own reads only five seconds, which a busy test run can exceed, so a slow load looked like a missing Availability entry in the rail. They now wait for the app and the screen to finish loading first. The screen was fine, and the tests still fail if the entry is really missing (#726).


## [2.233.3] - 2026-11-28

### Fixed

- The Gantt chart is easier to read and to use. In the Days view each day is now 264 pixels wide, six times what it was, and the chart still scrolls sideways with Today bringing today into view. Hovering a name in the left column, or tabbing onto it, shows the full name. One click on a bar now opens the item, as clicking its name does; it also still marks what the item waits on and what waits on it. The chart can be reached and scrolled from the keyboard (it takes focus and is named "Schedule, scrolls sideways"). A long name stays whole inside the chart even on the last row, a dated column always keeps a date in view while scrolling, the name keeps a visible focus ring, and closing an item opened from a bar puts focus back on that bar. A name taller than the chart is shown whole over the screen, and focus lands on the chart or the tray when the item it came from is deleted. On a phone a long name stays above the bottom bar, and closing an item with Escape returns focus to the item opened last, whether it came from a bar or the Blocked strip. Each day names its month, a bar is named after its item for screen readers, and a name put away with Escape stays away while the pointer is still on it. If the Blocked button you opened an item from has gone (the item was unblocked), Escape puts focus on the next Blocked item or the current view. A long Blocked item no longer pushes the work screen sideways on a phone. Clicking a bar again keeps its marks (clicking the empty chart clears them), Escape from an item opened on a row with no bar leaves the full name showing, and a name drawn over the screen follows its row when the chart scrolls. Pressing Escape on the chart clears a bar's marks, so the keyboard can. A name on a row half cut off by the chart now opens clear of the edge instead of losing its last line, and a name goes when its row scrolls out of view or behind the phone bar. A name too tall for a phone is shown across the screen width and scrolls inside itself, names are fitted again when the screen is resized, a click on blank chart (the strip after the last day too) clears the marks, a Blocked title with no spaces wraps inside its button, deleting an item opened from the Blocked strip leaves focus in the strip, a name on a row part behind the page's top bar opens below it, and scrolling inside a tall name keeps its place. (#720)

## [2.233.2] - 2026-11-28

### Fixed

- The daily standup no longer lists a reminder that everyone on it has ticked, or work that was cancelled, rejected or marked a duplicate, under Work needing attention. My tasks already treated both as done. Deferred work still shows, and so does a reminder with someone still to tick.

## [2.233.1] - 2026-11-27

### Fixed

- The phone menu test no longer fails now and then. It tapped the menu's close button while the menu was still sliding in, so the tap landed where the button had been a moment before. It now waits for the menu to settle first. The menu itself was fine, and the test still fails if the close button is really broken (#719).

## [2.233.0] - 2026-11-27

### Added

- Forge and the Forge client plugin now install their own new releases. Until now WordPress saw a release and waited for somebody to press Update, so one could sit unnoticed on a site nobody opens. Both plugins now tell WordPress to go ahead, the same way the BlueWorx Labs theme does, on the studio and on every client site. It is not a setting, and it covers these two plugins only: every other plugin keeps its own update setting. A site that has not already turned on WordPress's automatic updates for Forge has to install this release by hand once, because the switch only exists from this version on; every release after it installs itself. It uses the background updates built into WordPress, so a site that blocks them, or that never runs its scheduled tasks, still has to press Update by hand.

## [2.232.0] - 2026-11-26

### Changed

- The Schedule now opens in the day view, with today marked, on the studio and on the client's site. Weeks are one press away.
- The Schedule shows two weeks back and six weeks ahead at most. Work dated further out is not drawn, and says it is outside the weeks shown. The Earlier and Later buttons are gone, since there is no further to go.
- On a phone, the client's Schedule buttons wrap instead of running off the card, a task's name stays beside the days when you scroll, and the note for work outside the weeks wraps on the screen.
- Today on the Schedule is the date on the viewer's own device, not the UTC date.
- The weeks view no longer drops work that is inside the six weeks ahead or two weeks back just because it falls in a part-week at the edge: the week at each end is drawn whole, and work past the six weeks ahead or two weeks back is not drawn in either view, so Days and Weeks agree on what is shown.
- Work the Schedule does not draw because it is outside the weeks says so with its year, and still says Overdue when it is unfinished and past due.

## [2.231.1] - 2026-11-26

### Fixed

- Forge's lists of work no longer ask the database about every card on its own. All work, the Daily standup, a site's board and the client's board each checked every card for evidence and open questions with queries of their own, which is what made the Up next view and the pages built on it take tens of seconds and helped take the server down. They now read those once for the whole list, and only for the cards being checked, so the number of queries no longer grows with the number of cards and a small board does not read the history of every other site.
- All work and a site's board no longer read every word written on old and archived work just to count what a project's children add up to. They read only the few fields that count (stage, outcome, dates, type) from work that is not archived, and the full text only for the cards shown. The client's board no longer reads archived work at all, or the text of the rest.
- The client's board looks each person up once, not once for every seat they hold.
- A client's site keeps what it last read from the studio so that it is no longer loaded on every page of the site, only when Forge needs it. A copy saved by an earlier version is taken out of that load the first time the site runs this version, and is not deleted.

## [2.231.0] - 2026-11-24

### Added

- The Schedule can now be viewed by day as well as by week. The day view gives every day its own column and marks today. It works on the studio Schedule and on the client's Schedule.

### Changed

- Released work no longer appears on the Schedule, in the studio or on the client's site.

## [2.230.3] - 2026-11-24

### Changed

- Opening Forge no longer reads every client's board in the background. A client's board is read when you pick that client, so the first look at each one can take a moment.
- All work and each client's board answer faster: what work waits on, when it was released and its checks are read once for every client, not once per client.

## [2.230.2] - 2026-11-24

### Changed

- All work, the board, the Daily standup and Updates answer faster. Forge keeps each answer for under a minute and drops it as soon as anything is saved, checks capacity and support hours once per list instead of once per card, and reads every client's work in one go.
- Recurring tasks are now checked every 15 minutes instead of every minute. A new day's tasks still appear straight away.
- SureCart subscriptions are refreshed by an hourly background job instead of while someone is loading the board. The Subscriptions screen still refreshes when you open it.
- A client's daily or weekly email that has nothing in it is no longer rebuilt every time their site checks in. It is looked at again after anything is saved, or after an hour.

## [2.230.1] - 2026-11-24

### Fixed

- A Forge tab left open no longer keeps asking the server for updates. Screens only reload when something on them has changed, nothing is rechecked while the tab is hidden, and an open tab checks again at most every three minutes or when you move to another screen.
- Saving something, or opening Updates, no longer makes Forge re-read every screen and every client's board in the background. Other screens read again when you next open them.

## [2.230.0] - 2026-11-23

### Added

- A "Not triaged" card on the Daily standup. Work in Future idea, Triage, Bug tracking or Documentation period that has nothing outstanding for its next step shows from the day after it was added, until it reaches Up Next. Recurring tasks and reminders are left out.

## [2.229.0] - 2026-11-23

### Added

- A runner key, in Settings for administrators. The Forge Runner on your PC uses it instead of a login to pick up the tasks the Agent is doing, hand them over for review with the hours spent (up to 8) and leave notes on them. It can't reach any other task or anything else in Forge.

## [2.228.1] - 2026-11-20

### Changed

- On the Daily standup, a task's other reasons now sit behind Show with what is outstanding, instead of under its label.

## [2.228.0] - 2026-11-20

### Changed

- Each task shows once on the Daily standup, under its most pressing reason. Its other reasons are listed on the same row.
- When it's the Agent's turn on a task, the standup and the task say it's waiting on the Agent, not on the person looking after it.

## [2.227.0] - 2026-11-20

### Added

- A task's panel now lists its sub-tasks, each with its stage and how many are completed. Click one to open it.

## [2.226.2] - 2026-11-20

### Fixed

- Clients can now attach a PDF to a bug or request, as well as an image. Before, a PDF was dropped without a word.
- If a file can't be attached, the client is told to email it instead. What they wrote is still sent.

## [2.226.1] - 2026-11-20

### Fixed

- The Agents screen still shows the agent's work when the list of people can't be loaded.
- Someone who has left is still named as looking after the agent's tasks, instead of "Somebody".
- Two people with the same name are now separate choices in the "Looked after by" filter.

## [2.226.0] - 2026-11-20

### Added

- A new Agents screen, under Daily standup, lists every task where it's the Agent's turn, with who looks after each. It has the same tabs as My tasks and its own count in the sidebar.

### Changed

- The Agent's tasks no longer appear on anyone's My tasks.
- Today's diary on My tasks shows meetings only. Chores and reminders are in the list beneath it.

### Removed

- The day planner on My tasks' Today tab. Today is a plain list again.

## [2.225.0] - 2026-11-20

### Added

- You can now put the Agent on a task. Its hours show on its own row in capacity, not yours, and the deliverer looks after the task while the agent has it.
- The Agent is on the staff list, starting at 12 hours a day Monday to Friday. Change its hours there like anyone else's.
- The Agent's hours don't count towards the availability clients are shown.
- On the deliverer's My tasks, the Agent's tasks are marked "Agent's work" and add no hours to their day.
- The Agent isn't offered where it can't act: delivering, meetings, recurring tasks, reminders, a client's point of contact. It can't be given a login.

## [2.224.0] - 2026-11-18

### Added

- Every new client gets the full launch checklist: 12 sections covering access, people, brand, content, accounts, search, the design and build sign-offs, and launch. Our team's own steps sit alongside the client's.
- Sites already running Forge get the checklist on their first visit after updating, unless they've already made their own.

## [2.223.0] - 2026-11-17

### Added

- Linked GitHub issues now stay in step with their tasks: the issue shows the Forge stage, closes when the work is released and reopens with it, and titles match on both sides. Closing an issue in GitHub moves finished development to In review.
- Sending work back from review reopens its GitHub issue, even when the issue was closed in GitHub.
- Changes made in GitHub by people who aren't on the repo never change a task. The team gets a note saying what they changed.
- A move made from GitHub says who closed the issue, in the task's history.
- If a task's GitHub issue is deleted or moved, the Connections page says so.

## [2.222.0] - 2026-11-17

### Added

- Tasks now ask which GitHub repo they belong in before they leave Documentation period, or you can choose No repo needed. Choosing a repo creates the GitHub issue and links it to the task.
- The task shows when its GitHub issue is still being made, or couldn't be made, and repos linked to another client's site are named with that site.

## [2.221.0] - 2026-11-17

### Added

- Connect GitHub from Settings → Connections with just a token, then tick each client's repos on their page. Forge adds its own webhook to each repo you link, so there's nothing to set up in GitHub by hand. New issues raised in a linked repo now appear in Forge in Future Idea, ready to triage. If GitHub stops accepting the token or a webhook can't be added, the GitHub row says so. Setup steps are in docs/github-setup.md.

## [2.220.1] - 2026-11-13

### Fixed

- Meetings from Google Calendar now show their name and date on a site's hours list and hours export, instead of a dash. Each upcoming meeting holds its hour from the day it is synced, so several can appear on the same day; the name says which meeting each one is for.

## [2.220.0] - 2026-11-11

### Added

- Every hours export now ends with a "Total hours used" line: the work done and meetings held in the dates chosen. A project or release export already had a total; it now carries the same name.

## [2.219.1] - 2026-11-11

### Fixed

- Copy link and Copy client link now show that they worked: the button turns to a tick and "Link copied" appears under it for a few seconds.

## [2.219.0] - 2026-11-11

### Added

- A Client email on each client, on the Clients screen. Clients with one get two new emails; clients without get neither.
- A daily email, on weekday mornings from 8am the client's time, sent only when the studio has work booked for them that day or something is waiting on them: questions to answer, work to review, work on hold until they reply, or onboarding steps due or overdue. Each task has a link that opens it on their site.
- A weekly email at the start of each week: what was finished last week, what is booked or due this week, and their support hours left. It is skipped when there is nothing to say.
- Blocking a task now remembers when the client owns the blocker, so the daily email can tell them. Tasks blocked before this update are not included until they are blocked again.

## [2.218.0] - 2026-11-11

### Added

- Clients can open any item on their site and see what it is: its description, type, stage, dates, checklist and who it is waiting on. It opens as a side panel and is read-only; the conversation underneath works as before. Hours and internal notes are never shown.
- A Copy client link button on a task, beside Copy link. The link takes the client to that item on their own site, after signing in if they need to.

## [2.217.0] - 2026-11-10

### Added

- Export a client's hours as CSV from Support, for a date range or one project or release. The sheet shows hours added and hours used with opening and closing balances, and one line for hours held for work in progress; holds themselves are never on it.

## [2.216.1] - 2026-10-27

### Changed

- Nothing changes in the plugin. Claude Code sessions on Forge now load the Ponytail plugin, as a trial of whether it keeps new code smaller.

## [2.216.0] - 2026-10-27

### Changed

- A reminder is edited right where you open it, the same way as a task, from My tasks, the calendar or the Reminders page. There is no separate edit screen any more. Anyone who can't change it sees the same details, read-only.

## [2.215.1] - 2026-10-27

### Fixed

- New projects and releases can hold work again. They were being saved as a Task, which can't have anything under it. A project or release is now always a Feature, and ones already saved wrongly are put right when this update installs.

## [2.215.0] - 2026-10-26

### Added

- A recurring Google meeting remembers its client. Pick it once and the later dates arrive filled in; you still mark each one held, cancelled or nobody came.
- A Google meeting with only BlueWorx staff on it arrives as studio time, with no client to pick.
- The Meetings page lists every client with how many meetings they've had and the hours, all time. A client's page shows their Google meetings too, and you can settle them there.

### Changed

- Google meetings from before the day you first connected no longer come into Forge, and the ones already on Daily standup from before then are gone.

## [2.214.3] - 2026-10-26

### Fixed

- My tasks draws every task and meeting at its real time and length. Short tasks are slim lines and no longer push longer work into the wrong slot, and meetings that overlap sit side by side.
- On a phone, a Google meeting on Daily standup fits the screen even when client names are long.

## [2.214.2] - 2026-10-26

### Fixed

- Opening Updates clears its count straight away, instead of after a wait on a busy page.

## [2.214.1] - 2026-10-25

### Fixed

- My tasks now shows everything you're on that's due today or late, at every stage. Recurring tasks and reminders reach their reviewer and deliverer, cancelled work drops off, and today's recurring tasks are there from your own midnight.

## [2.214.0] - 2026-10-25

### Changed

- Today's plan now stays as you left it: new or finished work no longer moves your day, your edits hold, and a new Schedule button plans the day again from now when you want it.

## [2.213.2] - 2026-10-25

### Fixed

- A day on Capacity and the panel it opens now always show the same time, even for a chore whose date was moved, and a day whose time is all finished work says done.

## [2.213.1] - 2026-10-25

### Fixed

- Cloudways connects again, with an access token made in Cloudways under Account, then API (Read-Only is enough). Cloudways stopped accepting the old email and API key on 15 October; reconnect with a token to see your servers again.

## [2.213.0] - 2026-10-25

### Changed

- Setting a task to "No charge" for a client with a support package now asks why, and keeps the reason in the task's history. Free tasks say "No charge" on their card.

## [2.212.0] - 2026-10-25

### Changed

- Lowering the hours on a task the client has already been charged for now gives them the difference back, shown under that task in their hours list.

## [2.211.3] - 2026-10-25

### Fixed

- On Today, a task covers every hour it takes: a four-hour task at 11am fills 11am to 3pm instead of stretching one row and leaving the hours after it looking free. Every hour is drawn the same height, and a task of a few minutes still shows its title.

## [2.211.2] - 2026-10-24

### Fixed

- Beneath the day on Today, Needs attention, Doesn't fit today and No hours set each sit in a box of their own, in that order.
- Today always shows the whole day, 7am to 7pm, with nothing folded away.
- Recurring tasks and reminders are planned and listed like any other task.

## [2.211.1] - 2026-10-24

### Fixed

- Today's diary shows on the Today tab of My tasks again, instead of only on the other tabs.
- Urgent or overdue tasks that are not in the day, because they have no hours or are too long for the time left, now show in red under Needs attention at the top of Today instead of at the bottom of the page.
- Today is planned once, the first time you open it, and each task keeps its slot for the day even if its time passes. Editing the plan plans it again from then, and each new day is planned afresh.
- The hours before the day was planned are folded away, with a link to show them.
- Doesn't fit today and No hours set sit in their own box beneath the day.

## [2.211.0] - 2026-10-23

### Added

- Connect the studio's WordPress multisite network in Settings, under Connections, with its address and the key made on its Forge network screen (Network Admin, Settings, Forge network). The client plugin must be network-activated there.
- Create a client's WordPress site on the network from their page in Clients, on any of their sites with no WordPress site connected yet. Forge makes the site, links it to Forge, and gives the client's people their logins: admins get Editor and Forge: Manager, viewers get Forge: Manager. New accounts get WordPress's set-password email. Each step shows as it happens, and a failed step can be tried again.

## [2.210.0] - 2026-10-23

### Added

- Settings now has a Connections section listing each outside service, whether it is connected and when it last checked in. Cloudways is connected there with your account email and API key; the key is checked with Cloudways first, kept sealed, and never shown again beyond its last four characters. SureCart and Slack link to their existing screen in WordPress admin.
- A new Servers page, for administrators, shows every server on the Cloudways account, what it is doing, and which clients' sites are on it. It checks when you open it or press Check now; nothing checks in the background.
- A server that isn't running shows on the Daily standup under The studio itself, for administrators only, with the clients it affects.

## [2.209.0] - 2026-10-23

### Added

- Today on My tasks is now a planned day, 7am to 7pm. Your meetings sit at their times, your tasks fill the open time by priority and as tall as their hours, and open time is shown. Work that won't fit before 7pm, and work with no hours, are listed beneath.
- Edit plan lets you move tasks up or down, bring one up, or send one down. Your order holds for the day. Overlapping meetings and due work with no room today show in red and are counted at the top.

## [2.208.0] - 2026-10-23

### Added

- Staff can connect their own Google work calendar from their profile, and their meetings come into Forge on their own: on the calendar, My tasks, capacity and the standup. Declined and all-day events show but don't take anyone's time.
- A meeting from Google is settled from the standup or the calendar: pick the client (or no client) and whether its time comes off their support hours. It is charged once, only when marked held, however many staff were on it.
- An administrator adds the studio's Google client once, in Settings.

## [2.207.0] - 2026-10-23

### Added

- Clients now have guides on how Forge works: sending a request, following it up, reviewing finished work, answering the studio, onboarding, support hours and the emails they get. They are in a new Guides tab in the Forge workspace, and also on the BlueWorx Guides page for anyone who can open it.

## [2.206.2] - 2026-10-23

### Fixed

- The support hours list on a client now shows every entry, not just the first 500. A busy client's newest entries were missing, so the lines no longer added up to "Left".

## [2.206.1] - 2026-10-23

### Fixed

- Changing how often a recurring task repeats no longer skips days: a task changed from monthly to every Friday is made this Friday, not on the old monthly date.

## [2.206.0] - 2026-10-22

### Added

- Administrators can check for a Forge update and install it from Settings, without going into WordPress admin.

## [2.205.0] - 2026-10-22

### Added

- Existing work can be added to a project or release from the project page, and taken out again. It moves inside, so it counts towards the project's or release's progress and dates.

## [2.204.2] - 2026-10-22

### Changed

- The Released column on the board shows the last two weeks, with Show older for the rest. Other long columns show their first thirty cards, with Show more.

### Fixed

- The Projects page loads faster: it no longer works through every task on every client to show the projects.
- Moving a card on the board is quick and reliable. It settles straight away, and several cards moved one after another all stay where they were dropped.

## [2.204.1] - 2026-10-22

### Changed

- Forge has a new menu icon.

### Fixed

- A task's links can be clicked, and open in a new tab.
- New task images are kept out of the public media library, under names nobody can guess, the same as documents.

## [2.204.0] - 2026-10-22

### Added

- An opened reminder can be edited, or turned into a task, right where it opens, by whoever added it or an administrator.
- A reminder's dates are both optional. With only an end date it runs from today to that day; with none it waits under a new No date group in My tasks.

### Changed

- A reminder turned into a task now leaves Reminders altogether. Anyone who had already ticked it keeps it as done.

## [2.203.4] - 2026-10-22

### Changed

- A task's Attachments section now lists images first, then documents, then links.

### Fixed

- The staff filter now looks the same as the "Any kind" filter beside it.
- A client's profile page now has the same page margin as every other page.

## [2.203.3] - 2026-10-21

### Changed

- Attachments is now its own section on a task, folding like the others, instead of sitting inside the Task section.

### Removed

- Review no longer asks for a post-review hours adjustment.

## [2.203.2] - 2026-10-21

### Fixed

- A meeting marked held now counts as done in capacity, and leaves Today's diary on My tasks, instead of still showing as to do.

## [2.203.1] - 2026-10-21

### Fixed

- Ticking a task's checklist turns its row green and updates the gate straight away, without a reload.
- You can change several of a task's dates in a row without any snapping back. They save together once you move out of the dates, including when you close the task, and if they are out of order they stay as you typed them with the reason shown.
- Work sent back after it started is no longer charged again, and clients already affected have their hours put right on update. A client's hours list shows each task or meeting once with the hours it used, with its history folded beneath it.

## [2.203.0] - 2026-10-21

### Added

- Projects and releases can be archived from their own page, found again under Archived on the Projects page, and restored. An admin can then delete an archived project or release after a confirmation; anything under it is kept and moves up a level, and any support hours it was holding go back to the client.

### Fixed

- The project page and the Projects page now have the same page margin and spacing as the rest of Forge.

## [2.202.0] - 2026-10-21

### Added

- Reminders can have a time, from 5 minutes to 5 hours. Everyone on the reminder gets the full time on its first day in Capacity and Day by day. Reminders with no time still count as nothing.
- "Convert to task" on a reminder turns it into one task with the same title, client, people and time for everyone who hasn't ticked it yet. The reminder itself stays, marked as converted.

## [2.201.0] - 2026-10-21

### Added

- The daily standup can now switch between Today, Tomorrow and the Next seven days.

### Changed

- The daily standup's "Somebody's turn" is now "Requires Client Review". It holds only work waiting on the client, whatever its date, and a review that was sent back or is overdue shows a tag. Work with a team reviewer stays under Work needing attention.

## [2.200.0] - 2026-10-21

### Added

- Documents (PDF, Office files, text, CSV) can now be uploaded to a task, opened from it and removed again. They are kept private to signed-in staff.
- The task screen has one Attachments section holding Documents, Links and Images.

## [2.199.0] - 2026-10-20

### Added

- Clients have a Projects page in their workspace. It lists their projects with dates and how far along each is, and opening one shows its releases, the weeks each runs and the work in it. It is read only, and any piece of work opens the same record as on Your work.

### Fixed

- The Projects page's Releases column counts only releases, not every piece of work under a project.
- Cancelled, deferred and other ended work is tagged Ended on a project's page, a client's page and the client's Projects, so it is clear why it isn't in the count beside it.
- A project's page says Projects at the top, and Back returns to wherever you opened it from: the Projects page or the client's page.
- The Settings page now says that a project's own hours only reach capacity once it has a Deliver by date.
- The client's Key dates table heads its date column Release instead of Milestone.
- "Link copied" clears after a few seconds, so copying again is announced again.

## [2.198.0] - 2026-10-20

### Added

- A release in review shows a release review box on its project page. The reviewer can raise bugs and feedback straight into it, and it shows how many are done before the release can go out.
- A release's review can't be approved until everything raised in it is Completed.

### Changed

- A release can only go into review once every feature in it is Completed. A feature can still be released on its own before its release is.

## [2.197.0] - 2026-10-20

### Added

- A Projects page under Clients lists every project across your clients, with its dates, how many releases it has and how far along it is. It follows the client picker at the top, and Completed shows the ones that have been released or closed. Click a project to open it.

### Changed

- A project's page now lights Projects in the menu instead of Clients.

## [2.196.0] - 2026-10-20

### Added

- A client's page lists their projects, and "+ Add project" starts one. Each project has its own page showing its dates, progress and releases, and you can add releases, features, bugs, tasks and feedback right where they belong.
- An item's panel has a "Sits under" choice, so existing work can be moved under a project, release or feature.

### Changed

- Bugs, tasks and feedback can sit under anything, even a sub-feature, but nothing can sit under them.
- Changing an item's level is now checked against what it sits under and what sits under it.
- Projects no longer need dates to leave Up Next; their dates come from their releases.

## [2.195.0] - 2026-10-20

### Added

- Each client has a page of its own, opened with "Open profile" on Clients. It shows their contact and sites, with room for their projects.

## [2.194.0] - 2026-10-20

### Changed

- Milestones are now called releases, and show their weeks on the board and in the list.

## [2.193.0] - 2026-10-20

### Added

- Every item has a Copy link button beside Close. It copies a link that opens that item, and shows the link to copy by hand if your browser will not let it copy.

## [2.192.1] - 2026-10-20

### Fixed

- Capacity no longer shows your hours as still to do once you have handed the work on. When a task goes into review, the hours of the person who did it count as done on the day they were planned for, instead of sitting on today as overdue while somebody else reviews it. The designer's hours count as done once the build starts. Sending the work back puts them back on the to-do list.

## [2.192.0] - 2026-10-14

### Changed

- In the Capacity day panel, the "Still to do", "Done" and "With the client" headers now stand out from the tasks beneath them: small caps on a rule, with the section's hours on the right.

## [2.191.0] - 2026-10-14

### Changed

- In the task panel, drop-downs (who pays, priority, people, hours), dates, before-item picks and the test steps now save as soon as they change, like the checklist already did, with the same quiet "Saved.". Typed text still waits for Save changes. A refused auto-save says why under the field and keeps the saved value.

## [2.190.0] - 2026-10-14

### Changed

- Sending a task back asks for one thing: where it goes back to, and a Feedback box. What you write there is what the history, the standup and the person it goes back to see. A send-back with nothing written is refused.

## [2.189.0] - 2026-10-14

### Removed

- The Technical Audit stage. A task now goes straight from Documentation Period to Up Next with its description and the documentation approval; the technical approval went with the stage. Tasks that were sitting in Technical Audit move to Up Next once when the update installs, with a line in their history saying so.

## [2.188.0] - 2026-10-14

### Changed

- A task with no designer now goes straight from Up Next to In Development; Design Process is only a stop for tasks that have a designer. The room-in-the-week and support-hours checks still run on that move, and sending such a task back from In Development offers Up Next, not Design Process.

## [2.187.0] - 2026-10-14

### Changed

- A task can't leave Up Next until its Deliver by, Review by and Release by dates are set, plus Design by when it has a designer. The card's check and the task panel name whichever dates are missing.

## [2.186.0] - 2026-10-14

### Changed

- A task can't move from In Development to In Review until "How to test it" has something in it. The card's check and the task panel say so while it is empty. Test steps stay optional.

## [2.185.0] - 2026-10-14

### Removed

- Documentation Period no longer asks "Affected sites and data". A task leaves the stage with its description and the reviewer's approval; anything already answered on older tasks is kept.

## [2.184.0] - 2026-10-14

### Changed

- After sign-in, Forge quietly reads what every screen needs, one request at a time, so the first visit to a screen or the first look at a client on the board is as quick as the second. After a change it reads again in the background. The "All clients" board and My tasks now share one read instead of asking twice.

## [2.183.0] - 2026-10-14

### Added

- A Leads page under Clients, for businesses we are talking to. A lead holds the same details as a client, can be given a contact, and moves Lead → Opportunity → Client; "Make client" turns an opportunity into a normal client with everything kept. A lead that does not sign is archived, and can be restored. Leads never appear anywhere a client does.

## [2.182.0] - 2026-10-14

### Changed

- A task's date pickers won't offer a day earlier than the date before it (Design by first, or Deliver by when no design is needed), and a date left behind when an earlier one moves past it is flagged under the field straight away, not only on Save.

## [2.181.0] - 2026-10-14

### Added

- A Staff filter on Kanban, Gantt and Calendar: all staff, one person or several. A task shows when any picked person does, designs, reviews or delivers it, stands in for someone on it, or is assigned it as a recurring task. The choice carries between the views and can be kept in a saved view.

## [2.180.2] - 2026-10-14

### Fixed

- The capacity panel behind a day or week lists only the hours booked inside it, so its entries and totals match the cell it opened from. Work dated outside the window no longer shows there.

## [2.180.1] - 2026-10-14

### Fixed

- A recurring task's card on the board shows the people assigned instead of three empty seats, and its check is green unless someone is over capacity.

## [2.180.0] - 2026-10-14

### Changed

- The Settings rules page shows one topic at a time: the topics along the top are tabs, opening on The task journey, and a link can open straight to a topic.

## [2.179.0] - 2026-10-14

### Changed

- A task the client is reviewing no longer books its delivery time against anyone. The deliverer's hours are booked once the client approves it.

## [2.178.0] - 2026-10-14

### Changed

- A task the client is reviewing no longer sits in anyone's My tasks or its counts. It stays on the Daily standup, and returns to the doer's list once it leaves the client.

## [2.177.0] - 2026-10-14

### Changed

- Who pays for it and Priority now sit in their own "Billing and priority" section on a task, above Who and hours, which holds only the people and their hours.

## [2.176.1] - 2026-10-14

### Fixed

- A card due today no longer shows as a day late. "-1d" only appears from the day after the due date, and My Tasks counts days from the same today.

## [2.176.0] - 2026-10-14

### Removed

- The Reference material box on a task. The reference links list covers it; anything already written there is kept.

## [2.175.1] - 2026-10-14

### Fixed

- Meetings and recurring tasks in the capacity panel now read like every other entry: title on top, hours underneath.

## [2.175.0] - 2026-10-14

### Changed

- Settings shows a cog icon in the menu and on its page header.

## [2.174.0] - 2026-10-13

### Changed

- Design Process now comes after Up Next: a task is planned, checked for room and booked before design starts, then goes from Design Process into In Development. Work in Design counts in Capacity and keeps the client's hours held. Tasks already on the board stay where they are.

### Fixed

- A choice picked in a task's panel but not yet saved is no longer cleared when the task refreshes in the background.

## [2.173.0] - 2026-10-13

### Changed

- When the client reviews a task, or no design is needed, that person's hours show as a greyed-out "0 hours" in the same drop-down as everyone else's, instead of a message.

## [2.172.0] - 2026-10-13

### Changed

- A task's dates now have their own section: Design by (only when there is a designer), Deliver by, Review by and Release by. Starts and Due are gone; Forge sets the start itself.
- Capacity puts each person's hours on their own date, all on that day, instead of spreading them across the task's dates.
- Work brought in from ClickUp takes its due date as all four dates, ready to adjust. Clearing every date on a task leaves it with no dates at all.

## [2.171.1] - 2026-10-13

### Fixed

- Over hours on the daily standup now matches the Capacity screen. It checks the next seven days, names each day that is over, lists the tasks filling it, and links to that person's capacity.

## [2.171.0] - 2026-10-13

### Changed

- Urgent tasks now always show in Today on My tasks, at the top, for whoever's turn it is, whatever their due date.

## [2.170.1] - 2026-10-13

### Fixed

- After saving a task, "Saved." now stays on screen until the next thing you do, instead of disappearing before you can read it.

## [2.170.0] - 2026-10-12

### Added

- Administrators can delete a standing meeting once it has been ended. A warning explains what goes first. Every past and future meeting in it is removed, but hours the client was charged for held meetings stay charged.

## [2.169.0] - 2026-10-12

### Changed

- While the client is reviewing a task, it no longer counts against the staff member's capacity. Time already spent stays as used, delivery stays booked, and the hours come back if the client sends it back. Capacity lists it as "With the client".

## [2.168.0] - 2026-10-12

### Changed

- Waiting time on client requests counts working days only. A request sent on Friday and still open on Monday has waited 1 day, not 3.

## [2.167.0] - 2026-10-12

### Removed

- Tasks no longer have a "Not covered" or "Completed when" box, and neither is needed to leave Documentation Period. Anything already written in them is kept but no longer shown.
- Technical Audit no longer asks for the risks to be marked as listed; it only needs the reviewer's technical approval.

## [2.166.0] - 2026-10-12

### Changed

- Recurring tasks are no longer created for anyone on days they have time off, and missed days aren't made up when they return. Their capacity on those days stays free.

## [2.165.0] - 2026-10-12

### Changed

- Unfinished work on days that have passed, including overdue work, now counts against today's capacity for everyone on it.

## [2.164.0] - 2026-10-12

### Added

- The daily standup shows each row's client, in a new column before Priority.

## [2.163.0] - 2026-10-05

### Changed

- Releasing a completed task no longer asks for release notes.

## [2.162.0] - 2026-10-05

### Added

- Reminders everyone has ticked leave the Reminders list; "Show completed" brings them back.
- Unfinished work nobody has changed for 30 days, and that nothing else puts on the standup, comes back as "Untouched 30 days".

### Changed

- Dropdowns of clients, sites, people, work items, packages and types now read A to Z.

## [2.161.0] - 2026-10-01

### Added

- My tasks and the daily standup show each task's priority, and both list work by due date, then priority.

## [2.160.0] - 2026-09-30

### Added

- My tasks has a Tomorrow tab, and Today now shows only work due today or late.

## [2.159.0] - 2026-09-30

### Added

- Administrators can delete a client from the Clients screen, and everything attached to it goes too. A confirmation first names the client and shows how much will go.

## [2.158.0] - 2026-09-30

### Added

- Each person now has a Role section with their title, weekly hours, contract dates, a description and a list of regular duties. Admins set it from the People screen, and staff can see their own on their profile.

## [2.157.0] - 2026-09-30

### Added

- Each Kanban card now shows a green tick when it's ready to move to the next stage, or a red cross that says what's still missing.

## [2.156.1] - 2026-09-30

### Changed

- A task's checklist now saves as soon as you tick, add, edit or remove a line, without pressing Save changes. If it can't save, it says so.

## [2.156.0] - 2026-09-30

### Added

- My tasks and Daily standup now show a count in the sidebar, like Requests review, hidden when there is nothing to count.

## [2.155.1] - 2026-09-30

### Changed

- Design Process now sits under "In delivery" on the board and takes that group's colour everywhere a stage is shown.

## [2.155.0] - 2026-09-29

### Added

- A Settings page under Insight, for administrators, listing every rule Forge follows in plain English: what happens, and why.

## [2.154.0] - 2026-09-29

### Added

- A Changelog page in the Forge menu in WordPress admin, beside Updates. It lists every release, newest first, with what changed in each, and marks the version this site runs.

## [2.153.1] - 2026-09-29

### Changed

- The Daily standup no longer lists work from Up Next to Completed, recurring tasks and reminders included, until it is due today or late, or is Urgent. Work before Up Next, and blocked work, show as before.

## [2.153.0] - 2026-09-29

### Changed

- "The client" can be picked as a task's reviewer at any stage, including on a new task, not only from Up Next. The client stays the reviewer when a task goes back a stage. Before review, an admin gives the documentation, technical and design sign-offs for the client.

## [2.152.7] - 2026-09-28

### Fixed

- The top bar stays full height on long screens, on a phone and on a desktop.

## [2.152.6] - 2026-09-28

### Fixed

- Opening a recurring task now shows who it belongs to, like any other task.

## [2.152.5] - 2026-09-28

### Fixed

- On a phone, the bottom bar and its menu show again, so every screen can be reached.

## [2.152.4] - 2026-09-28

### Fixed

- Recurring tasks on the Daily standup now show who they belong to, like every other task, so two people's copies of the same chore can be told apart.

## [2.152.3] - 2026-09-28

### Fixed

- Opening the Kanban board no longer opens the new task panel. It only opens when you ask for a new task.

## [2.152.2] - 2026-09-28

### Fixed

- A screen that reloads straight after a change no longer sometimes shows the list from before it. On a busy site, making today's recurring tasks could look as though nothing had happened.

## [2.152.1] - 2026-09-28

### Fixed

- Moving a standing meeting to another day, changing how often it runs or bringing its end date forward no longer leaves the old meetings on the list holding the client's hours. They go, and their hours come back. Meetings somebody had already moved or dealt with stay as they are.
- Renaming a standing meeting no longer rewrites every meeting it has coming. Only a change to its length or time does.

## [2.152.0] - 2026-09-28

### Added

- On a phone, lists can be sorted from a "Sort by" choice above them.

### Fixed

- On a phone, the bottom bar comes back after the window has been widened and narrowed again.
- On a phone, notices appear above the bottom bar rather than over it.
- On a phone, buttons in a list card sit on the right, in line with the other values.
- Widening the window with the menu open keeps keyboard focus in the menu.
- The side menu no longer slides across the screen when a window is narrowed to phone size.
- With the side menu open, the screen behind it can't be reached by keyboard or screen reader.

## [2.151.0] - 2026-09-27

### Changed

- Every Forge screen now fits a phone. Wide views like Kanban and Gantt scroll sideways within the screen, and Gantt gives the timeline most of the width.

## [2.150.0] - 2026-09-27

### Changed

- Requests review works on a phone: each request is a card, and the actions for the ones you pick sit above the bottom bar.

## [2.149.0] - 2026-09-27

### Changed

- On a phone, lists show each row as a card, and My tasks and Daily standup fit the screen.

## [2.148.0] - 2026-09-27

### Added

- Forge works on a phone: the four screens you use every day — My tasks, Daily standup, Requests review and Calendar — sit along the bottom, and Menu opens everything else. New task and your profile are in the menu. The calendar opens on today on a phone.

### Changed

- The client picker now sits to the left of Updates in the top bar.

### Fixed

- The small labels on calendar entries are easier to read.

## [2.147.2] - 2026-09-27

### Fixed

- Changing a standing meeting's length or time now changes the meetings it has coming, and gives back any hours they no longer need.

## [2.147.1] - 2026-09-27

### Changed

- Releasing a completed task no longer asks how it was released.

## [2.147.0] - 2026-09-27

### Added

- The designer on a task has hours, like everyone else on it. They count on the designer's capacity and in the task's total. With no design required there are no designer hours.

## [2.146.0] - 2026-09-27

### Added

- The daily standup shows who each task is waiting on, or "Pending" when nobody is in that seat yet.
- A task that still needs action shows who it is waiting on, read-only, under its title.

## [2.145.0] - 2026-09-27

### Changed

- Requests review shows how long a request took to answer once it is answered, instead of counting on from when it was sent.

### Fixed

- The Client picker's text is easier to read once a client is chosen.

## [2.144.0] - 2026-09-27

### Changed

- Releasing a completed task asks for nothing more. Where it went, the release window, and the release date and time are no longer asked for; a released task shows when it was released, recorded automatically.

## [2.143.0] - 2026-09-27

### Added

- A reminder's title starts with its type, e.g. "General: Catch up with Client". Change the type and the start of the title follows.

### Changed

- My tasks no longer lists finished work, not even under Everything.
- A reminder in My tasks shows "Done 0 of 1" beside its title, with no tick box: open the task to tick it off.
- A task's Designer picker says "No design required" when nobody is chosen.

### Fixed

- The Client picker in the top bar showed two arrows; it now shows one.
- On a screen with little on it, the header and toolbars no longer stretch to fill the page.
- A client site that has gone quiet or is failing shows on the daily standup by name, with what is wrong, instead of an id.

## [2.142.0] - 2026-09-27

### Added

- A Forge: Manager role for staff: they see and edit their own clients' work, and nothing else.
- Managers go straight to Forge when they sign in, and wp-admin has a Forge link for them.

### Changed

- Only administrators and Managers can open Forge; existing staff accounts were given the Manager role.
- Managers can read Clients, Meetings and Support for their own clients; changing them stays with administrators. Capacity shows a Manager their own hours only.

## [2.141.0] - 2026-09-27

### Added

- Each client's Edit screen sets which staff work on it: All staff, or chosen people.

### Removed

- The Cross-client permission is gone; anyone who had it is now on every client, and can be taken off each one.

## [2.140.0] - 2026-09-27

### Added

- Tasks can name a Designer. With one, the Design checks apply; without one, the task skips Design.

## [2.139.0] - 2026-09-27

### Added

- Sales and Finance reminder types.

### Changed

- Recurring tasks no longer lists subscription renewals.
- Finished chores leave Today's diary on My tasks.

### Fixed

- The page no longer drags or bounces when you scroll past the end; only the content scrolls.

## [2.138.0] - 2026-09-26

### Added

- One Client picker in the top bar. Pick a client once and every screen follows it; Support with All clients lists every client's hours.

## [2.137.1] - 2026-09-26

### Fixed

- My tasks: overdue work now shows under Today, and released or ticked-off work no longer sits under Further out.
- Daily standup: shorter tags that stay on one line — To review, Ready to ship, Unanswered, Step waiting, Step overdue, Over hours.

## [2.137.0] - 2026-09-26

### Added

- A task can be sent to the client to review: they approve it or send it back from their Forge page, and an admin can record their answer for them.

## [2.136.0] - 2026-09-26

### Added

- New ideas need their client confirmed before they go to triage, and a task's client can be changed until work starts.

## [2.135.0] - 2026-09-26

### Changed

- Only staff who work on a client can be put on its tasks.

## [2.134.0] - 2026-09-26

### Changed

- Capacity keeps finished work in the day, in its own colour, so a day that was used doesn't look free.
- The Capacity day panel splits what's still to do from what's done, and each task opens when clicked.
- Capacity shows time as 10 min or 1h 30m, like tasks do.

## [2.133.0] - 2026-09-26

### Added

- Meetings has an "All Clients" option listing every client's standing meetings together.

## [2.132.0] - 2026-09-26

### Changed

- Recurring tasks no longer have a checklist: one tick marks them done.
- Today's diary is now on My tasks and shows only your own items.

## [2.131.1] - 2026-09-26

### Fixed

- Settling a meeting from the Daily standup works again and no longer brings the site down.
- Meetings to settle show one per row, so titles are readable.

## [2.131.0] - 2026-09-25

### Added

- Reminders: a task for a day or a few days, for one or more people on a client, typed as General, Campaign, Marketing, Deadline or Other. Each person gets their own copy to tick off, it shows on the calendar across its days, and in My tasks it moves into Today when it starts.

### Changed

- Recurring tasks now ask which client they are for.

## [2.130.0] - 2026-09-24

### Added

- Time estimates: 5 minutes, 4 hours and 5 hours can now be picked.
- Meetings: a standing meeting can be edited, not just ended. Its coming meetings follow the change.
- Meetings: a "Past meetings" table below the next twelve weeks shows the twelve weeks just gone, with Older and Newer to page back. Past meetings can still be settled.
- Daily standup: a "Meetings to settle" list shows every meeting that has happened, or happens today, and hasn't been marked held, cancelled or a no-show yet. An admin or the meeting's host can mark it held, cancelled or nobody came right there.

### Changed

- Recurring tasks and subscription reminders: each person gets their own copy to do and finish independently, instead of one shared task with a tick list. A "Done" button on the right finishes it. They are free, and the task no longer shows who pays, who and when, or how it was released. Tasks already made keep their old form.
- The design link is optional. Leaving Design no longer asks for one, since not every item has a design.
- "How to test" is optional. Leaving In Development no longer asks for it.
- My tasks shows a task only while it's at a stage you're responsible for: the owner's until review, the checker's in review, the builder's once completed. When it moves on, it leaves your list and appears on theirs. Each task appears once, not once per role.
- Blocking: "Who owns the blocker" comes first and is the only thing needed. What is blocking it, what it is waiting on and the target date are optional, and "Next action" is gone.

### Fixed

- Send back lists every stage before the one the item is in. Before, an item that had skipped stages could only go back to Future idea.

### Removed

- The "Work evidence" check on leaving In Development. Comments are just for comments now.

## [2.129.2] - 2026-09-21

### Fixed

- Packages: a price can now be per month as well as per year. The hourly rate, what an assignment charges, pro-rata sums and the price a client sees all use the whole term's price, so a 24-hour package at �100 a month reads �50 an hour, not �4.17. Existing packages stay per year until revised.
- Client site: package prices show in pounds as the studio set them, not divided by a hundred — £100 no longer reads £1.00.

## [2.129.1] - 2026-09-20

### Fixed

- People: each person's card now takes the full width, one per row, instead of two side by side.

## [2.129.0] - 2026-09-20

### Changed

- No site needs a token to update any more: the repository is public, so both plugins read its releases directly. The Updates screen on the studio and the Updates panel on a client site's Connection screen now only say whether a release can be seen and which version the site runs; the token fields, the "remove the stored token" buttons and the wp-config setting are gone, and any token a site still held is forgotten.

## [2.128.0] - 2026-09-20

### Changed

- The Gantt is redrawn on the kit: a month band over the weeks, a grid behind the rows, today marked and named, a legend for the colours, rows in date order, bars that say "21 Sep – 16 Oct" and carry the full detail on hover, and an empty state and "Without dates" tray in the same cards as everywhere else.

## [2.127.0] - 2026-09-20

### Fixed

- The people pickers — who is doing, reviewing and delivering work, who does a recurring task, who comes to a meeting, who a date is about — offer our own people only, never a client's administrator or viewer. Somebody added on People but not yet given access still appears.
- Staff members see names in those pickers and on the board's cards; before, only an administrator did.

## [2.126.2] - 2026-09-20

### Fixed

- Each line on a site's hours ledger says which meeting or task it was for — "Weekly check-in on 2026-09-26" — instead of a column of identical "Meeting reserved" lines.

## [2.126.1] - 2026-09-20

### Fixed

- `npm run wp:seed` fills a fresh local site with clients, people, packages, meetings, work at several stages, chores and diary dates, so a review site is one command away.
- The diary spec's staff test makes its own date rather than leaning on an earlier test's.

## [2.126.0] - 2026-09-20

### Changed

- Standup cards keep their outstanding list folded behind "3 things outstanding · Show", so the page is a list of work rather than every requirement on every item.
- A busy calendar day shows its first three entries and "+N more"; opening it shows them all, with "Show less" to fold it back.

### Fixed

- Recurring tasks no longer appear on the standup as "Pending" with seats and dates to fill; they move by their ticks, not by a gate.

## [2.125.2] - 2026-09-20

### Fixed

- Each "Go to" on a before-row says where it goes, for screen readers; the planned-hours row has one too.

## [2.125.1] - 2026-09-19

### Fixed

- My tasks loads in one read instead of one per client site, so it opens in a moment on a studio with hundreds of sites.
- A "before" row whose answer is a field lower down, or a piece of evidence, now has a "Go to" that opens the right section and lands on the field or the comment form.
- The count beside a checklist says how many lines are ticked, and the counts beside Links and Images only show once there is something to count.
- The numbers on the "Where work is sitting" report line up in a column at the right, whatever the length of the bar.
- A recurring task ticked for all seven days reads "Every day".
- Turning a request into work no longer asks what it sits under; new work stands alone.
- The workflow document's gate tables match what ships again.
- The Gantt's first week names its month, so a short schedule no longer reads as bare numbers.
- People are listed by name everywhere — pickers, Capacity, Who does it, Who else comes — rather than newest first.

## [2.125.0] - 2026-09-19

### Changed

- Banners mean what their colour says: green confirms and clears itself after five seconds, yellow warns and red says something failed, and both of those stay until closed. Every banner has a close button.
- Screen titles are 26px everywhere, with the header trimmed to match and "Refreshed" in its top right corner. The three pills in the top bar are one height, "Lately" is now "Updates", and a short rule sits before your name.
- Every side panel opens the same way: the close in the top right corner, a body that scrolls, and its buttons in a footer that stays put.
- The task panel: every section folds; Comments (now their own card), Comments and evidence, and History start folded. Spacing and alignment brought into line throughout.
- Cards carry the priority as a coloured tag in the top right corner.
- Dropdown arrows have room to their right. "Go to" on the calendar stays on one line.
- The standup: "Pending" and "Needs review" replace the old wording; Hide sits beside Open in each card's top right corner; Today's diary is redrawn with a picture, a chip and the details for each entry, in columns where there is room.
- The calendar's List range is a panel a day on the site's own components, with Add a date opening as a side panel.
- My tasks: the due column is red more than a day late, yellow a day late, plain for today and green ahead; your tick and the checklist's state sit beneath the task's title.
- Clients: "Start onboarding" is "Onboard", and a site's actions stay on one line.
- The report tables are the site's standard tables, and the count always sits to the right of its bar.
- Your profile: proper spacing, Slack last, tables using the full width, and two sentences dropped.
## [2.124.0] - 2026-09-19

### Added

- A package says whether its hours are per year (the whole term, as before) or per month, and shows what an hour costs. Per-month hours are granted for the whole term when the package is assigned.

### Changed

- The WordPress menu opens on Sync health, which is now its first entry; the old Forge client-sites page is off the menu (still reachable by its address).
- On your profile, History shows five rows a page and Time off ten.
- A time off's last day cannot be before its first; the same day is fine.
## [2.123.0] - 2026-09-19

### Changed

- A recurring task needs a title, what to do (now formatted text), a type, how often, a start date, at least one person and the hours each. It can carry a checklist, which every task it makes starts with.
- The days ahead of a recurring task count against each person's capacity before the tasks exist, the same as standing meetings.
- Subscription check-ins are ticked off like recurring tasks and go straight to Released.
- Meetings: "How long" is the hours for everyone attending. "Who else comes" is a list of staff to tick, and each of them carries the meeting's hours; the client is charged it once. The separate hours box has gone.
## [2.122.0] - 2026-09-19

### Changed

- The task panel: the "before" checklist comes first, then one Actions card with Send back, Block, End it and the move forward, each shown only when it applies.
- Somebody doing the work and somebody reviewing it have to be named before an item leaves Captured. The parent question at triage has gone.
- Documentation approval, technical approval and design approval are the reviewer's to give; the panel says so and the server refuses anyone else. An administrator can act for anyone, which also fixes In Development being impossible to pass.
- Technical Audit is the reviewer signing off the documentation: its write-in assessments (architecture, data and sync, security and privacy, test approach, estimate range) have gone. Accessibility considerations has gone from the design stage.
- Dates keep their order: start, due, review by, release by. Any can be in the past.
- An item's checklist has to be finished before it leaves In Development. "Hours still to do" has gone.
- Work with something outstanding stays on the daily standup from the day it is captured until it is released.
- Recurring tasks and subscription check-ins go straight to Released once everyone has ticked them, and cannot be ticked while their checklist has lines open.

### Added

- Review and testing on the task: how to test it (required before In Review) and optional test steps, shown to the reviewer.
- A design link on the task, required to leave Design Process, instead of a comment.
- Links (up to ten) and images (dropped or chosen, kept in the media library) on the task from the documentation period on. Reference material is now optional.
- A Dependencies card with a switch, off by default: on, it connects the item to the work it waits on.

## [2.121.0] - 2026-09-18

### Added

- Calendar dates: company days, birthdays, campaign days and the like, for all staff or for named people. Added and removed from the calendar's new List range (last in the switcher), which lists the next thirty days day by day.
- The calendar and the daily standup now show recurring chores, calendar dates, meetings, subscription renewals and who is away, alongside the work. The standup opens with Today's diary.

## [2.120.0] - 2026-09-18

### Changed

- Recurring tasks are for one or more people, with the hours each of them spends — no reviewer or deliverer. Each day's task is one card on the board ("1 of 3 done"); each person ticks their own from My tasks or the task itself, and when everyone has, it is Completed. Each person's hours count against their capacity. Repeats offers Every weekday.

## [2.119.0] - 2026-09-18

### Added

- Your profile: click your name in the top-right corner to see your details (with a link to edit them), connect Slack and choose what it tells you about, set your own working week and time off, and log out. Anyone on staff can set their own hours from here; only an administrator can set somebody else's.

## [2.118.0] - 2026-09-18

### Added

- A working week can be set until a date as well as from one. After the last day, the week that was in force before it applies again — so reduced hours for a month hand back to the usual week without a second entry.

### Changed

- No day may hold more than 12 hours; the form and the server both refuse it.

## [2.117.0] - 2026-09-18

### Changed

- Nothing on a task's "before" list asks you to type a record any more. Each check is either worked out from the task (the site, who pays, the hours, a ticked checklist, a comment with a link since the stage began, dependencies that are done), chosen from a dropdown on its row (source, parent, duplicate check, bug type, severity, approvals, done-or-not), or filled in a box on the task that appears only when the next stage wants it (reproduction steps, estimate range, release notes, dates). Picks and boxes save with Save changes. Three checks that asked for Scope or Requirements are gone with their boxes.
- The Block form picks the site's item that is in the way and who owns the blocker (a person, or the client) instead of taking typed names. End it → duplicate picks the surviving item from a list.

## [2.116.0] - 2026-09-18

### Added

- Item description and Completed when take bold, italics, underline, lists and links, from a small editor of Forge's own. Every task can carry a checklist of up to ten one-line items: tick them off, save, and the board card shows how many are done.

### Changed

- The short item codes are gone from the board cards, the list and My tasks; the panel still shows the code at the top.

## [2.115.0] - 2026-09-18

### Changed

- The task panel has a fixed header and footer — Delete on the left, Save changes on the right — with every block in its own card and its buttons on the right. Problem it solves is now Item description, Done when is Completed when, and Scope and Requirements are gone. Who pays for it offers To be confirmed, Site bug, Client, or No charge; Site bug means we delivered the thing that broke, so the separate tick is gone. History stays folded until opened, lists what actually happened with one line per save and who did it, and adding a comment never needed Save. New task asks which client it is for.

## [2.114.1] - 2026-09-18

### Changed

- A visual tidy-up across the app. Tables sit directly in their panel instead of a frame inside a frame; messages are green when something worked, yellow when something needs minding and red only when it failed; standing meetings take a full row each, and Move and Settle sit side by side under an Actions heading; the People cards lose the email and sign-in line, and show a "No account" mark only when someone cannot sign in; Availability's person picker sits at the top, its tables fill the width, and the working week is a row of tiles; Reports are cards; Intake sits above Delivery in the rail; the profile button is a pill like Lately and New task; List is last in the view switcher; Feature is no longer a task type; the days of a weekly recurring task are a row of pills; and the hours for a seat are picked from 10 minutes up to 3 hours.

## [2.114.0] - 2026-09-18

### Changed

- The six configuration screens — Clients, People, Availability, Packages, Support and Meetings — now live only in the app: Clients, Support and Meetings under Clients; People and Availability under Team; Packages under Insight. Their WordPress admin pages are gone; Sites, Connections, Onboarding templates, Sales, Sync health and Updates stay in WordPress admin.

## [2.113.0] - 2026-09-18

### Added

- Meetings are now in the app, under Clients: a site's standing meetings and the next twelve weeks of them; add a series, end one, move a meeting or settle it — without going to WordPress admin. The admin page stays for now.

## [2.112.0] - 2026-09-18

### Added

- Support is now in the app, under Clients: see what a site is on, its periods and its hours ledger; assign a package (the assign button shows the exact hours it will write), top up, adjust with a reason, suspend, resume or cancel — without going to WordPress admin. The admin page stays for now.

## [2.111.0] - 2026-09-18

### Added

- Clients are now in the app, first under Clients: add and edit clients and their sites, set who the contact is, start onboarding, issue or revoke a site's connection key, and rename the studio — without going to WordPress admin. The admin page stays for now.

## [2.110.0] - 2026-09-17

### Added

- People are now in the app, under Team: one card per person with every client they work with beneath it. Add somebody, give them an account, edit, offboard, set their access and grants — without going to WordPress admin. The admin page stays for now.

## [2.109.0] - 2026-09-17

### Added

- Support packages are now in the app, under Insight: see what is on offer, add a package, revise it as a new version with every earlier version still on record, retire or restore it, and put the catalogue in order — without going to WordPress admin. The admin page stays for now.

## [2.108.0] - 2026-09-16

### Added

- Availability is now in the app, under Team: pick a person, see their week, set their hours and record time off, without going to WordPress admin. The admin page stays for now.

## [2.107.0] - 2026-09-15

### Added

- The open BlueWorx work from ClickUp arrives on the studio board with this update, each item in the stage it was at. Runs once, on blueworx.io only.

## [2.106.2] - 2026-09-15

### Fixed

- The client site's Forge menu entry shows the Forge icon, not WordPress's hammer.

## [2.106.1] - 2026-09-15

### Changed

- The signed-in person's chip, top right, shows their name only.

## [2.106.0] - 2026-09-15

### Added

- The top right of every screen shows who is signed in — name and sign-in address — and opens their WordPress profile.
## [2.105.1] - 2026-09-15

### Fixed

- The Forge menu icon sits in line with the other menu icons on sites with a restyled admin menu, and follows the menu's hover and current colours the way every other icon does.

## [2.105.0] - 2026-09-15

### Added

- Staff can connect Slack on their WordPress profile by pasting an incoming webhook, and be told when work is assigned to them, when something is ready for their review or delivery, when a task of theirs is commented on, and each morning what is due today. Each of the four can be switched off. The morning time is set under Forge → Connections, and messages that could not be sent are listed on Sync health.

## [2.104.0] - 2026-09-15

### Added

- SureCart stores can be connected under Forge → Connections with an API token, choosing which staff look after each one. Active subscriptions appear under Insight › Subscriptions, and on each renewal day a "Subscription Renewal: Customer - (£Amount)" task lands on the studio's board for those staff, due that day — so My tasks and Daily standup carry it too.

## [2.103.0] - 2026-09-15

### Added

- A Recurring tasks screen for the studio's own site. Set a task to repeat daily, weekly on chosen days, or monthly, with the same seats and hours as any task. Each due day becomes a dated task in Up Next ("Weekly backups — 14 Sep"), and a missed day is still made the next time anyone opens Forge.

## [2.102.0] - 2026-09-14

### Added

- Switching between screens no longer reloads everything. Each screen shows what it already has at once and quietly checks for changes, updating in place if anything moved.
- Every page header says when its data was last refreshed, with a button to read everything again.

## [2.101.0] - 2026-09-14

### Added

- Forge has a client for the studio itself, created automatically and named after the site, so your own work can be added and tracked like any client's. Rename it at the top of the Clients screen.
- Administrators can delete a piece of work, and everything under it, from the item panel.
- The site picker has an "All clients" choice that shows every site's work together, each card saying whose it is. It opens on the studio's own site the first time and remembers your last choice.

### Changed

- The Forge menu uses an anvil icon.
- A client with one site is named once in the site picker, not twice.
- Daily standup sections start folded, showing their counts; open the ones you want and they stay open for the visit.

## [2.100.1] - 2026-09-14

### Fixed

- An offboarded person who was added before they had a WordPress account can be brought back again. Saving them used to be refused as a duplicate whenever any WordPress account held their address.

### Added

- An offboarded person with nothing under their name can be deleted from Forge on the People screen. Their WordPress account stays.

## [2.100.0] - 2026-09-13

### Added

- A "Forge: Manager" role on the client site. A manager can use every Forge
  screen, the workspace page and raise requests, but cannot see or change the
  site's connection to the studio. Administrators keep everything they had.
  Add someone through Users → Add New and pick the role.

### Fixed

- Someone signed in to the client site without Forge access who opens the
  workspace page is now told what they need, instead of being shown the
  sign-in form again.

## [2.99.1] - 2026-09-13

### Changed

- The client site's Forge menu links to the workspace the way the studio's
  links to the board: first in the menu, marked as leaving the admin, and
  opening in a new tab.

### Fixed

- The client workspace page asks a site plugin that dresses pages in the
  site's header and footer (Clubhouse) to leave it alone. It was coming out
  wrapped in an unstyled header and footer.

## [2.99.0] - 2026-09-12

### Changed

- Capacity opens on the next fourteen days, today first, with a day per
  column. A Days / Weeks switch brings the eight-week view back.
## [2.98.0] - 2026-09-12

### Changed

- The local test sites sign in as admin / admin, matching the shared harness.
- The client calendar is drawn from the design system's month grid: today is
  marked, days outside the month sit back, and each date is a tagged entry
  whose kind (starts, due, review, release) carries its own colour. On a phone
  the month reads as a list of the days that have something on them.
## [2.97.3] - 2026-09-12

### Changed

- The sentence under each studio screen's title is gone; the title and its
  eyebrow say enough.
## [2.97.2] - 2026-09-12

### Fixed

- Tests no longer fail at sign-in when the test server is slow: WordPress
  focuses the username box a moment after the login page loads, and the
  password could land there. Every spec now signs in through one helper that
  waits for that first.

## [2.97.1] - 2026-09-12

### Changed

- The Board / List / Schedule / Calendar switch on the studio's work screen
  is drawn as one pill track, the way the design draws its toggles.

## [2.97.0] - 2026-09-12

### Changed

- The studio's New task button is on every screen: it takes you to the
  Kanban and opens the form there.

## [2.96.0] - 2026-09-12

### Added

- The client workspace's strip across the top now counts the checklist
  steps waiting on you, on every screen, with a link to what needs you.

## [2.95.0] - 2026-09-12

### Added

- The client's Your work board has a Schedule view: each planned item as a
  bar on a time axis, with anything not yet scheduled listed underneath
  rather than hidden.

## [2.94.0] - 2026-09-12

### Added

- My tasks: every task that names you, on every client, in one list with
  Today, Next seven days, Further out and Everything — the counts always
  add up. Open a row to work on it. That completes the studio restyle.

## [2.93.0] - 2026-09-12

### Added

- The studio's request queue has saved views (Awaiting review, Decided,
  All), row selection and a bulk bar: pick several requests and decline
  them with one reason, recorded on every one of them word for word.

## [2.92.0] - 2026-09-12

### Changed

- The studio's Standup, Capacity and Onboarding board are on the new look:
  standup sections as panels with one row per thing, the capacity grid and
  every table in a card with a proper header and hairlines. Nothing behaves
  differently.

## [2.91.0] - 2026-09-12

### Changed

- The studio's task record is on the new look: wider, the stage as a chip
  with the id and due date beside the title, each section as its own panel,
  the checks as rows with a glyph for where each stands, and the history as
  a changelog. Every action works as before.

## [2.90.0] - 2026-09-11

### Changed

- The studio's Kanban, Gantt and Calendar are on the new look: 320px
  columns headed by the stage on its own wash, cards carrying the id,
  priority, what they sit under, their three seats and when they are due,
  and bars and calendar entries painted by phase. Nothing moves differently.

## [2.89.0] - 2026-09-11

### Changed

- The studio app has the new shell: a rail down the left with every screen
  in groups — Kanban, Gantt and Calendar as three entries — a count of
  requests waiting, links to Packages & hours and Sync health in WordPress
  admin, and a top bar with what has happened lately and a New task button.
  Every screen works as before.

## [2.88.0] - 2026-09-11

### Added

- The workspace page's Launch readiness is live: the checklist in its
  sections, each step's status, whose it is, what is launch-critical and
  what the reviewer said. Fill a step in, attach a file and send it to the
  studio from the page. That completes the five client screens.

## [2.87.0] - 2026-09-11

### Added

- The workspace page's Support & hours is live: your plan and the hours
  left on it, the packages on offer, what has been bought, and who to ask
  for more. Every figure is the studio's own; nothing on the page sells.

## [2.86.0] - 2026-09-11

### Added

- The workspace page's Bugs & requests is live: raise a bug, request, idea
  or suggestion with a screenshot, and see everything your organisation has
  sent with the studio's reply and the work it became. Views by state,
  search, and a "check again" that reads the studio afresh.

## [2.85.0] - 2026-09-11

### Added

- The workspace page's Your work board is live: every item in the stage the
  studio has it in, plus a Key dates list. Open a card to read the
  conversation, answer a question, leave a comment or link to evidence.
  Dragging a card is refused in words — moving work stays the studio's.

## [2.84.0] - 2026-09-11

### Added

- The workspace page's Dashboard is live: the checklist steps waiting on you,
  where you stand on hours, your point of contact, work that is blocked or
  late, what is coming up, and how launch is going. The same information as
  the WordPress overview, in the new look.

## [2.83.0] - 2026-09-11

### Added

- The client site now takes the workspace page's writes as well: a comment
  or evidence on an item, a new bug or request, and an answer or a file on a
  launch checklist step. Each goes through exactly what the WordPress form
  for it already does, so nothing can be sent from one that cannot be sent
  from the other.

## [2.82.0] - 2026-09-11

### Added

- The client site now answers the workspace page's reads — the board, the
  hours and packages, the launch checklist and the submissions — with exactly
  what its WordPress screens show. Only a signed-in administrator can ask.

## [2.81.0] - 2026-09-11

### Added

- Clients get a Forge workspace page on their own site, reached from the
  Open workspace link in their WordPress menu. It shows the new look's shell —
  the nav, who is signed in, and sign out — with each screen saying it is on
  its way. The existing WordPress screens are unchanged and still do the work
  until those screens land.

## [2.80.0] - 2026-09-11

### Added

- The shared component kit for the new look: buttons, tags, stage chips,
  cards, the list view with saved views, search, filters and bulk actions,
  dialogs, fields, the hours meter, people and toasts. Every piece is shown on
  one page (the app page with `#kit`) so it can be seen and checked in one
  place. Nothing on the working screens changes yet.

## [2.79.0] - 2026-09-11

### Added

- The groundwork for the new look, shared by both plugins: the design kit's
  token names now resolve everywhere, the two typefaces ship with the plugin
  instead of loading from Google, and the Lucide icon set is approved for use.

## [2.78.0] - 2026-09-11

### Changed

- Everybody on People is now somebody who can sign in. Add a person by picking
  them from the site's WordPress users, or type a name and address and they get
  an account here as a Subscriber. No email is sent either way.
- A person's name and address stay the same in both places: change them on
  People and the WordPress account follows, change them on the WordPress
  profile and the person follows.
- Deleting somebody's WordPress user offboards them in Forge — their access to
  every client ends, and their history stays.
- Anybody added before this change still works and their card says they have no
  account, with both ways of giving them one offered there.

## [2.77.2] - 2026-09-09

### Fixed

- The studio's admin screens started a gutter in from the left instead of
  filling the page.
- Updates now sits at the bottom of the Forge menu, where housekeeping belongs.
- On Clients, a client's details, contact, sites and people are four separate
  sections instead of one run-on column, and each site is its own card rather
  than a line of text with buttons trailing off it.
- The Edit panels on Clients are the design system's accordion rather than the
  browser's own disclosure triangle.
- Buttons and dropdowns that belong to one action now sit in a row with one
  spacing between them, on Clients, Availability and Support.
- A client's people are a table, so the names, roles and statuses line up.
- Availability is one narrow column with a panel per question, so a two-word
  label no longer sits beside a foot of empty input, and the buttons have room.
- On Sales, the client and site share one column and the Open button no longer
  ends up outside the table.
- On Support packages, a package's state and its Retire button sit beside its
  name, its version history is its own panel, and Save and Save order sit on a
  bar of their own instead of against the line above them.
- The same button bar on Add a package, Add a standing meeting, and the three
  forms on Onboarding template.
- Primary buttons on every studio screen were being drawn as secondary ones.

## [2.77.1] - 2026-09-08

### Fixed

- On the Timeline, work with no dates on it was listed with the cards touching,
  so several separate jobs read as one block. They are now spaced apart.

## [2.77.0] - 2026-09-08

### Added

- You can attach a screenshot to a new request. It is saved to your own site's
  media library and we are sent the link, so you no longer have to find
  somewhere to put a picture before you can show us what is wrong.

### Changed

- Support Details is no longer a separate page. Where you stand, what you have
  bought and what more is available are now on the Overview, with everything
  else about your account.
- Cards on the Work Board say what kind of work each item is and how big a piece
  it is, instead of showing only a title. Work with no dates or people on it no
  longer draws an empty box under the title.
- On Requests, what you sent is shown under the questions you answered, and a
  reply from us is clearly marked as ours rather than reading as one more line
  of your own request. Where a request became a piece of work, that now sits at
  the foot of the card.
- Links in a request are clickable, including the screenshot you attached.
- Your site's address on the Overview is a link, and its status reads as a
  label rather than as a raw system word.
- The standing notes on New Request and Requests are proper banners, so they are
  read rather than skipped as small print.

## [2.76.1] - 2026-09-08

### Changed

- The row of tabs across the top of the Forge screens is gone. Every page is
  still there in the Forge menu down the side, which is where you were already
  looking.
- The Forge menu has been renamed and reordered: Overview, New Request,
  Requests, Work Board, Timeline, Calendar, Onboarding, Support Details,
  Connection. Nothing has moved or been removed, only renamed and put in a more
  sensible order.
- Save buttons now sit on the right of a form, clear of the line above them.

### Fixed

- "Getting you live" and "Your hours" were showing as plain, unstyled pages.
  They now look like the rest of Forge.
- Work titles on the board are no longer underlined until you hover over them.
- The dates along the top of the timeline were too faint to read. They are now
  set in a darker grey.

## [2.76.0] - 2026-09-08

### Changed

- The Forge screens on your site have a new look, matching the rest of the
  Blueworx admin. Nothing about your work, your data or your permissions has
  changed.

### Fixed

- The hours and packages screen no longer breaks on a site that has not been
  connected to a studio yet.

## [2.75.0] - 2026-09-03

### Added

- Work can now be planned on the screen it is opened in. Who is doing it, who
  is reviewing it, who is delivering it, the hours against each of them, the
  dates, the priority, who pays for it and what was released are all set in the
  item itself, beside everything else about it. Each field says which stage it
  is holding up, once that stage is the one the work is in.

### Fixed

- An item could not be moved past Triage without calling the API by hand. The
  fields every stage after it asks for existed in the record and had no control
  anywhere, so the panel would say what was missing and offer nowhere to put
  it.
- A refused save now says which field was refused and why, instead of only
  that it could not be saved.

## [2.74.0] - 2026-09-03

### Added

- A **Board** link near the top of the Forge menu, so the board is reachable
  from the admin instead of being somewhere you had to know the address of. It
  opens in a new tab, and carries the arrow that says so before you click it.

## [2.73.0] - 2026-09-03

### Fixed

- A site being offered the wrong plugin when it updated itself. One release
  carries both the studio plugin and the client one, and each site was taking
  whichever of the two happened to be listed first — so a client site could
  have installed the studio plugin over itself and been switched off for it.
  Each now asks for its own file by name, and offers nothing at all rather than
  falling back to something else.

### Added

- A short note on moving work across from the old Forge by hand: what order to
  set things up in, what to copy, and what deliberately does not come with it.

## [2.72.0] - 2026-09-03

### Added

- The last of the commercial promises in the brief is now proved by a test on
  every change: a standing meeting holds a client’s hours before it happens,
  takes them only when the meeting is actually held, and gives them straight
  back when it is called off or nobody comes. With it, every promise the brief
  makes is a test rather than an intention.

## [2.71.0] - 2026-09-03

### Added

- Six more numbers on the reports screen: how full people are, how often we
  went past our own rules, where clients hours went, which sites are still
  getting live, what became of what clients asked for, and whether our email
  arrived. Like the others, none of them is stored — each is the records
  counted when you ask, so it cannot drift from what it is counting.

## [2.70.0] - 2026-09-03

### Added

- Four of the five commercial promises in the brief are now proved by tests
  that run against a real studio and a real client site on every change: a
  package granting exactly the hours it says, hours set aside and spent
  without drift, a client with no package being refused chargeable work while
  still able to report a bug and reach us, and both sides showing the same
  balance. The fifth, about meeting hours, arrives with the meetings screen.

## [2.69.0] - 2026-09-03

### Added

- The hour record is now checked against itself, and a disagreement fails the
  build rather than waiting to be found in an invoice query. The balance the
  studio shows and the one the client shows are compared at every step of a
  piece of work, and the entries behind each job have to hold together on
  their own — hours released twice, charged twice, or quietly handed back are
  each caught by name.
- Every hour entry now says what it was against, so a line on the ledger reads
  as the piece of work it came from rather than as a bare number.

## [2.68.0] - 2026-09-03

### Added

- Clients can now see their own hours on their own site: where they stand, how
  many are left, what they have been given or bought, and what else is
  available. The figure is the studio's — read from the same place, not kept
  in step — so the two can never quietly disagree. Nothing on the screen
  charges anybody for anything; asking for more hours starts a conversation.
  A balance that has never been read says so, rather than showing nought and
  telling a client with forty hours that they have none.

## [2.67.0] - 2026-09-03

### Added

- Sell a client more hours, or correct their balance by hand. A correction
  will not go through without a reason, and the reason is shown on the same
  screen the client's balance is queried from — a number nobody can account
  for is the one thing the hour record cannot survive.
- A Sales screen listing every client who needs something doing about their
  package: never bought one, let one lapse, running out of hours, or running
  out of term. Four different conversations, kept apart, because they are four
  different jobs. A site drops off the list when it no longer needs anything.

## [2.66.0] - 2026-09-02

### Added

- A screen for a client's standing meetings: set one up, see the next twelve
  weeks, move a single meeting without disturbing the rest, and say whether
  each one was held, cancelled or missed. Hours settle as you look, so the
  balance on screen is the balance the client has.

### Fixed

- Ending a standing meeting now gives back the hours its future meetings were
  holding. They stayed committed, against meetings that were never going to
  happen.

## [2.65.0] - 2026-09-02

### Added

- Standing meetings now count against the time their host has available. A
  meeting never appears on a board and nobody moves it through a workflow, so
  it was the easiest commitment to lose — and losing it made weeks look freer
  than they were. Two hours a fortnight is a working day a quarter. Cancelled
  meetings and no-shows take nobody's time; a meeting that was held still did.

## [2.64.0] - 2026-09-02

### Added

- Meetings now draw on the same hours as everything else, and only when they
  actually happen. Hours are set aside for meetings in the next twelve weeks
  and spent when the host says the meeting was held. A meeting that was
  cancelled, that nobody came to, or that everyone simply forgot all leave the
  balance untouched — there is no late-cancellation charge and no no-show
  charge. Meetings further out are shown but not held, so a client's balance
  is not spoken for by things a year away.
## [2.63.0] - 2026-09-02

### Added

- A single meeting can now be moved, cancelled or marked as held without
  touching the arrangement it came from. Moving one meeting moves one meeting:
  not the rule, not the ones after it. A cancelled meeting stays on the list
  saying it was cancelled rather than vanishing, and everything done to a
  meeting is kept — who moved it, when, and from what — so a question about
  something three months ago has an answer.

## [2.62.0] - 2026-09-02

### Added

- The standing meetings a client's package includes can now be described: how
  often, at what time, for how long, in the client's own clock, and who hosts
  them. Weekly, fortnightly, four-weekly or monthly on the same date. The
  arrangement is what gets stored, so the dates come out of it rather than
  being written down once and going stale — and a ten o'clock meeting stays at
  ten o'clock when the clocks change, which is the bug this was built to avoid.

## [2.61.0] - 2026-09-02

### Added

- A client with no support package is now told so on their own screen, and
  told what they can still do: report anything broken, ask for something, and
  talk to their contact about buying a package. Nothing is quietly hidden —
  the studio decides what the position allows and sends it, so a client site
  cannot show one thing while the studio believes another. New chargeable work
  is refused by the service itself, not just left off a menu.
- Clients can now report that something is broken, in those words. The intake
  offered a request, an idea or a suggestion, so a broken site had to be filed
  as a request and queued behind things people merely wanted.

## [2.60.0] - 2026-09-02

### Added

- Whether a client has the hours is now asked separately from whether anybody
  has the time, and both answers come back together. Work is refused if the
  site is short — and told by how many hours — or if its package has lapsed or
  was never bought, even though a lapsed client's hours are still sitting
  there. Free bugs are exempt. Agreeing to over-book a week no longer quietly
  authorises spending a client's hours as well; they are two decisions and
  they stay two decisions.

## [2.59.0] - 2026-09-02

### Added

- Hours now move on their own. Planning a piece of work sets its hours aside,
  starting it spends them, and stopping it hands back whatever had not been
  spent — including the paths nobody thinks about, like work sent back down the
  board or cancelled while it was blocked. Changing the plan writes the
  difference rather than the new total, so the record still adds up. Free bugs
  never touch a client's hours, and work a site has not got the hours for does
  not move at all rather than moving and leaving the sums short.

## [2.58.0] - 2026-09-02

### Added

- A site's commercial position, and every hour behind it, on one screen. Put a
  site on a package, suspend it, put it back, cancel it — each written as a
  dated period, so what a client was entitled to on any past date is a matter
  of looking rather than working out. Assigning grants the hours through the
  hour record, which is now visible with the reason on every entry; and a
  part-year assignment grants the pro-rated figure rather than a full year.
  Suspending and cancelling leave the remaining hours alone: hours a client
  paid for are theirs, and writing them off is a separate decision with a
  reason on it.

## [2.57.0] - 2026-09-02

### Added

- Part-year package assignments work out to exactly the right hours. Real
  calendar days rather than whole months, so February is however long it
  actually was and a leap day counts; hours to the nearest half hour and price
  by the same share, both rounded once at the end. The figure somebody is shown
  before agreeing is the figure the hour record receives — one sum, done once,
  carried forward. Upgrading mid-term credits what is left of the outgoing
  package, worked out the same way the charge was.

## [2.56.0] - 2026-09-02

### Added

- One record every support hour passes through. A site's balance is the sum of
  its entries and nothing else — there is no stored total to drift, and no way
  to change an entry once it is written. A correction is another entry with a
  reason on it, so "what did this client's balance look like in March" has an
  answer. Reserving work and then starting it charges the hours once rather
  than twice, hours about to lapse are spent before hours that never will, and
  a balance cannot go below nought without somebody saying why.

## [2.55.1] - 2026-09-02

### Fixed

- The PHP coding standard is checked again. The shared build had been skipping
  it since this repo was set up, so the code had drifted out of line with the
  standard it says it follows; everything it flagged is now fixed or has a
  written reason beside it. No behaviour changed.

## [2.55.0] - 2026-09-01

### Added

- The support packages you sell, set up in one place, with a rule the screen
  makes plain: editing a package writes a new version and leaves every earlier
  one exactly as it was. A client stays on the terms they were given, whatever
  the price does afterwards. Every version a package has ever had is listed
  underneath it. A save that changes nothing writes nothing, and retiring a
  package stops it being sold without touching anybody already on it.

## [2.54.1] - 2026-09-01

### Fixed

- The Reports screen was reading each client's work separately, which is fine
  on a handful of clients and slow on a lot of them. It now reads everything at
  once — around ten times less work for the database, and it no longer gets
  dearer as clients are added.

### Added

- Every screen that spans clients is now measured against a budget on each pull
  request, with eight clients' worth of data behind it, so this kind of thing
  fails the build rather than being noticed by whoever has the most clients.

## [2.54.0] - 2026-09-01

### Changed

- Quiet text and status labels are darker, so they can actually be read. The
  greys used for secondary text failed the readable-contrast standard against
  our own backgrounds, as did the green, red and pink used on status chips. The
  colours themselves are unchanged where they sit on white; only the versions
  that sit on a tinted background moved.

### Added

- Every screen of both plugins is now checked for accessibility on every pull
  request — readable contrast, real form labels, heading order, names on
  controls — plus checks that the whole app can be driven from the keyboard and
  that a client can complete a checklist step without a mouse. A screen added
  without being added to the check fails the build.

## [2.53.0] - 2026-09-01

### Added

- A Reports screen that answers whether delivery is working: how long work
  takes start to finish, how long reviews take, how long things sit blocked,
  where work is piling up, how long each stage takes, how often we hit the date
  we promised, and what shipped each week. Pick any window up to a year.
- The numbers are counted from the record of what actually happened, every time
  you open the screen, so a figure can never quietly disagree with the work
  behind it. That also means the reports already cover months of history rather
  than starting from today.
- Where there is not enough work behind a figure to mean anything, it says so
  instead of showing a number. A window with nothing in it says that too,
  rather than drawing a screen of zeroes.

## [2.52.0] - 2026-09-01

### Added

- The last six promises on the list are now tested too, so every one of them
  that can be tested today is: work appears on the day's list when it needs
  attention and goes when it no longer does, a client's answer to an onboarding
  step comes back to them with our decision and our reason, a site cannot go
  live while a step it needs is outstanding, a client is emailed once however
  many times their site asks, the same piece of work reads the same on every
  view of it, and a site that has stopped talking to us is visible with what to
  try and clears itself when it is fixed. Only the commercial promises are
  left, and they are waiting on the work that builds them.

## [2.51.0] - 2026-09-01

### Added

- The promises Forge is supposed to keep are now written down as a list, and the
  build fails if one of them stops being tested. Twelve of them are covered by
  new tests that run against a real studio and a real client site together:
  work cannot skip a step it is not ready for, every move is recorded with who
  made it, only the named reviewer approves and only the named deliverer
  releases, a failed review comes back with its feedback, blocked work returns
  to exactly where it paused, a client's request reaches us once however many
  times it is sent, our edits reach only that client's site, nobody else can see
  or guess at their work, a client cannot move work by any route, somebody's
  time is counted once across every client they work for, and overbooking
  somebody costs a written reason. The commercial promises are on the list too,
  marked as waiting on the work that builds them.

## [2.50.0] - 2026-08-31

### Added

- Forge now tells you what has happened lately, next to the wordmark on every
  screen. A colleague moving your work on, sending it back, blocking it, going
  through a gate or committing somebody past their hours, and a client asking
  for something — with a count of what is new since you last looked. Your own
  doing is left out, because a list of things you did an hour ago is a list you
  stop reading. Nothing is filed against you: the list is worked out each time
  from records you may read right now, so losing access to a client takes its
  history off your list with it.

## [2.49.0] - 2026-08-31

### Added

- A screen that says which client sites have stopped talking to us. The ones
  needing somebody come first, each saying what is wrong, how long it has been
  wrong and what to try; every site is listed underneath, so an empty queue
  reads as "all of them are fine" rather than "the check is broken". A site
  that has gone quiet for days, or is sitting on email it has not collected,
  now counts as needing somebody — not just one that is actively failing. The
  day's list reads the same answer, so the two cannot disagree.

## [2.48.0] - 2026-08-31

### Added

- You can fix the thing from the day's list. A card about a piece of work opens
  that work, and a card saying something is outstanding lists what is
  outstanding with a way to record it there and then. Nothing anybody may not do
  becomes possible: the day's list asks the same question of the same place as
  every other screen, so a refusal here is the refusal you would get anywhere,
  in the same words.

## [2.47.1] - 2026-08-31

### Fixed

- The day's list is readable again. "Waiting on a requirement" was appearing
  against nearly every piece of work, because work that is not finished usually
  has something it has not done yet. It now only appears on work somebody has
  committed to, and never on work that is already on the list as blocked, with a
  reviewer, waiting to go out or handed back — those already say what is holding
  them up. Nothing that needs a person has stopped appearing.

## [2.47.0] - 2026-08-31

### Added

- An email that does not go is tried again after five minutes, then thirty,
  then two hours. If it still has not gone, it stops being the product’s
  problem and appears on the Today list for somebody to deal with — carrying
  what the mail server actually said, so it is something you can act on.
- Every attempt is written on the work item’s own history, so “did the client
  ever hear about this” is answerable while looking at the work.
- An email with nobody to send it to is recorded as such rather than counted
  as a failure. No amount of retrying fixes a client with nobody set up.

## [2.46.0] - 2026-08-31

### Added

- A Today screen: everything needing attention, in four sections — work, what
  is sitting on a person, what clients are waiting on us for, and the studio’s
  own problems.
- Cards can be hidden to get them out of the way, and hiding one never hides
  the work. The count beside each section is always the real one and says how
  many are hidden, nothing is recorded anywhere, and a reload brings them all
  back. A card goes for good only when the thing that put it there is dealt
  with.

## [2.45.0] - 2026-08-31

### Added

- The rules behind a daily list of what needs attention: work that is late,
  due today, blocked, stuck at a requirement, waiting to be reviewed or
  released, or sent back; client requests nobody has answered; onboarding
  steps waiting on us or overdue; anybody over their hours this week; and
  emails or client sites that need somebody to step in.
- Nothing is marked as seen and nothing can be dismissed. An item is on the
  list because something is true about it, and it leaves when that stops
  being true — so the list can never quietly hide work that is still
  outstanding.

## [2.44.0] - 2026-08-31

### Added

- Clients now get emails, sent from their own site using their own mail
  settings — so it arrives from a domain they recognise, and we hold no mail
  passwords at all.
- Three of them: we have your request, your work is ready to go live, and your
  work is live. Ready and live are deliberately different messages.
- A client who has asked for something hears that we have it.
- The request queue now shows what each client has been told, and how it went.

## [2.43.0] - 2026-08-31

### Added

- Groundwork for client emails: each thing worth telling a client about now
  gets one record, and gets it once. A sync arriving twice, a send being
  retried, or work reaching the same point again after a failed review all
  produce the same single record, so none of them can turn into a second
  email.
- Work reopened and released a second time is a second thing worth telling
  them about, and is recorded as one.
- A work item now reports what the client has been told about it, and how each
  of those ended up.

## [2.42.0] - 2026-08-31

### Added

- An Onboarding screen showing every client we are onboarding at once: how far
  through each one is, whether it can go live yet, and what is waiting on us.
- It filters by client, checklist, point of contact, owner, step status, and
  whether something is overdue, blocked or ready to launch. Filtering changes
  what is listed and never what is counted, so a client's progress reads the
  same whatever is switched on.
- Steps a client has sent us are approved or sent back from here. Those
  decisions already worked and had nowhere to be made from.

## [2.41.0] - 2026-08-30

### Added

- A site cannot go live until the things its checklist marks as needed before
  launch are done. The refusal names them, so nobody has to go looking for what
  is in the way.
- Once a site is live, nothing after that is held up by its checklist. An
  unticked box should never stop a bug fix months later.

## [2.40.0] - 2026-08-30

### Added

- We can now approve a step a client has sent us, send it back saying what needs
  changing, or mark it as not applying to them. Sending one back without saying
  why is refused — the client sees whatever we write, and "have another look" on
  its own tells them nothing.
- Marking a step as not applicable needs a reason too, and only works where the
  checklist allows that step to be waived at all.

### Changed

- A returned step shows what we asked for on the client's own page, and stops
  showing it once the step moves on. Nobody sees last month's comment against
  work that has since been approved.

## [2.39.0] - 2026-08-30

### Added

- Clients now have a "Getting you live" page on their own site. It opens with
  the one thing waiting on them, groups the rest into when each happens, and
  lets them write what they did and attach something showing it.
- A step we send back shows what we asked to be changed, on their page, so
  nobody has to email to ask what we meant.

### Changed

- A client's page shows our steps as well as theirs, as text rather than
  something to fill in. Somebody waiting to go live wants to see that we are
  getting on with our half.

## [2.38.0] - 2026-08-30

### Added

- Clients can attach evidence to an onboarding step — a PDF, an image, or a text
  or CSV file. Files are kept where nobody outside that client can reach them,
  and they are never served from a web address anybody could guess.

### Security

- Anything that looks like a password, an access key or a card number is now
  refused when somebody tries to put it on an onboarding step, whichever side
  they are typing on. They are told to invite our account instead, which is how
  access was always meant to be handed over.
- Only a short list of file types is accepted, and a file has to be the kind of
  file it says it is. There is no promise of virus scanning: a plugin cannot
  keep that promise on ordinary hosting, so a host that has its own scanner can
  hook one in, and what we actually guarantee is not accepting the file at all.

## [2.37.1] - 2026-08-30

### Added

- A way to actually start a client's onboarding, from the clients screen. The
  checklist machinery shipped last release without anything to trigger it, so
  none of it was reachable. It is offered once per site and then shows how far
  along they are.

## [2.37.0] - 2026-08-30

### Added

- How far through a client's onboarding is, worked out from their own steps
  rather than typed in by anybody. There is no figure to edit, so it can never
  drift from the checklist it describes.
- Whether a site is ready to go live is asked separately from how far through
  it is. A client at 95% with their domain still unapproved is not nearly
  ready, and one number would say otherwise in exactly the case where being
  wrong costs the most. Steps that are in the way are named, not counted.

## [2.36.0] - 2026-08-29

### Added

- A launch checklist, written in one place and versioned. Correcting it is an
  edit rather than a release, so a checklist that turns out to be wrong gets
  fixed the same day.
- Once a version is issued it never changes again. A client working through
  theirs is never rewritten underneath them, and changing the checklist means
  opening a copy and issuing that as the next version.
- Giving a client their checklist fixes it there and then. What they see is
  what they were handed on the day, whatever the template does afterwards.
- Every change to a step records who made it and when, permanently, and a
  change with nobody's name on it is refused rather than stored.
- The checklist has nowhere to put a password or a key. Access is granted by
  inviting us to a provider, and what gets recorded is which account, what was
  asked for, and whether it was verified.

### Note

The starter checklist is not finished. Five of its twelve categories are
written — the ones that gate a launch — and it will not be issued to anybody
until the rest are supplied. Everything above works; only the starting content
is outstanding.

## [2.35.0] - 2026-08-29

### Added

- Work can no longer start when there is no room for it. Moving something into
  development now checks whether the people in its seats actually have the
  hours, week by week, and says who does not and which week — alongside
  everything else the move is still missing, so a plan is fixed in one pass
  rather than refused six times over.
- Over-booking somebody is still allowed. It is a call a manager makes on
  better information than a spreadsheet has, so it is not blocked — it costs a
  reason, it is limited to studio administrators, and the work says afterwards
  that it happened and why.
- The reason covers that one move and no more. Work sitting in the queue for a
  fortnight is weighed again when it finally starts, because by then the weeks
  have moved.
- Changing somebody's hours, booking their leave or cancelling it now leaves a
  note on every piece of live work it affects, so a week that has turned red
  can be traced to whatever turned it.

## [2.34.0] - 2026-08-28

### Added

- A Capacity screen, beside Work and Requests. People down the side, weeks
  across the top, and how much of each week is already spoken for. Every figure
  opens to the work behind it, so a number can always be taken apart.
- Somebody working for two clients now shows one combined commitment. Nobody
  can look free on one client while they are committed on another.
- Committed time is spread across the days somebody actually works, so a job
  running over a month reads as a month of steady load rather than a wall in
  week one, and a week of leave carries none of it.
- The reviewer's and deliverer's hours are filled in from the estimate when
  work is planned, and stay editable. A figure somebody has set is never
  overwritten, including a deliberate zero.
- A client site can now ask whether there is room. It gets an answer and, where
  there is none yet, the earliest date we expect some — and nothing at all
  about anybody else's work. The answer is the same whichever client asks.
- The client's own Ask screen shows that answer above the form, so somebody
  knows what is possible before they write, and is always told to ask anyway.

### Fixed

- Planned hours could not be saved. They were being checked against the rule
  that says a seat holds a person, so any figure was refused as "not a person",
  which meant no work could carry an estimate at all.

## [2.33.0] - 2026-08-27

### Added

- A new Availability screen under Forge, where each person's working week is
  set and their time off is recorded. This is the first half of capacity: what
  somebody's time actually is, before anything is committed against it.
- Hours are set from a date and leave everything before that date alone, so
  moving somebody to four days in March does not quietly rewrite what February
  was. Correcting a mistake records the correction rather than erasing what was
  believed at the time, and both are shown.
- Leave, public holidays and training take whole days out, counting the last
  day as time off — "away from the 3rd to the 7th" is five days. Two records
  covering the same day take it out once.
- A person nobody has set up says so, rather than showing no available time.
  Those are different things and only one of them needs acting on. The same
  goes for the days behind the total: a Saturday reads as a non-working day,
  not as leave.

## [2.32.1] - 2026-08-27

### Fixed

- The two-site test suite runs again from the two commands the project
  documents. It needed three settings that only the build server was passing,
  so on anyone's own machine every test failed before it did anything — which
  read as a run that started and then died partway through. The suite now
  defaults them from the same place it builds the sites.
- Stopping the two test sites now stops the right ones. It was reconciling
  against a port neither of them uses, so a server left over from an
  interrupted run survived being told to stop, and another project's test site
  was liable to be shut down instead.
- A test in that suite is no longer cut off while it is still working. The
  limit was close enough to how long these tests genuinely take that it was
  ending healthy runs, and which test it landed on varied.

### Added

- `npm run wp:pair:reset` rebuilds both test sites from empty databases. They
  are reused between runs on purpose, but what builds up in them makes runs
  slower over time, and there was no way back short of deleting directories by
  hand.

## [2.32.0] - 2026-08-27

### Added

- A site can now be given its update token in the dashboard instead of by
  editing `wp-config.php` on the server. The studio's is on a new Forge →
  Updates screen; a client site's is on the connection screen it already has.
  Setting it in `wp-config.php` still wins, and where that is done the field
  says so rather than quietly overriding it.
- Both screens now state whether updates can actually be fetched, and name the
  latest release when they can. A site without a token used to be
  indistinguishable from a site that was up to date — the releases are in a
  private repository, so it was told there was nothing to see rather than that
  it had been refused, and could sit months behind with nothing to notice. A
  token that has expired, or that was scoped to the wrong repository, now reads
  as a refusal instead of as silence.

## [2.31.0] - 2026-08-27

### Fixed

- A client site whose site record or client is closed can no longer read or
  write anything. Revoking its key already stopped it; ending the arrangement
  did not, because nothing on that path had ever read the status. What the site
  did while it was active is untouched and still attributed to it.

### Added

- The twenty-seven things a client must be refused are now each proved against
  the real client plugin on its own WordPress, rather than against a role set up
  on ours. Everything from reading another client's work to moving a card, and
  every route each could be tried through.
- The list of what must be refused now says which milestone proves each one, and
  a check fails the build if something this milestone owes has no test. A denial
  nobody has written a test for is now a failing count rather than nothing at
  all.

## [2.30.0] - 2026-08-26

### Changed

- Every client screen now says which kind of nothing it is showing. Not
  connected yet, cannot reach the studio, and turned away by the studio are
  three different problems with three different things to do about them, and
  they used to read as one.
- A screen with nothing to show because the site is not connected now says where
  to connect it, rather than leaving somebody looking at a blank section.
- The "ask for something" form is no longer drawn on a site with nowhere to send
  it. It used to accept three paragraphs and refuse them on send.
- "Check again" no longer appears where asking again gets the same answer.
- A refusal made to a client site is now recorded in the studio's security log —
  with the site, the item and the time — and a site asking for work that is not
  theirs is logged separately from one asking for work that does not exist, even
  though both are answered identically.

## [2.29.0] - 2026-08-26

### Added

- Clients can now open a piece of their work from their own board and say
  something about it — a comment, or a link to a page, a screenshot or an error
  message that helps.
- You can ask a client a question against a piece of work. It shows at the top
  of their screen as waiting for an answer, and stops asking once they give one.
- None of it moves anything. What a client adds reaches you without changing
  where the work sits, and there is no control on their site that could.
- A client never sees an internal note, and never sees another client's work —
  an id that is not theirs reads exactly like one that does not exist.

### Changed

- When the studio turns a client site away — a revoked key, or a record that is
  not theirs — their site now says so instead of reporting a connection problem,
  and stops showing the copy it had. Being refused and being offline were
  reading as the same thing.

## [2.28.0] - 2026-08-26

### Added

- A request you have accepted can now be turned into real work from the Requests
  screen, without retyping it into the board.
- Choose what it hangs under, or create a new parent on the way. Work that
  answers a request somebody has already started can be linked to it instead of
  making a second card for the same job.
- New work starts at Future Idea, or goes straight into Triage — where the three
  things the conversion has already decided are recorded against you, so nothing
  is waved through.
- What the client wrote stays exactly as they wrote it. The card can be called
  something else without touching their words, and they see what their request
  became on their own site.
- Work can only ever land in the pipeline of the client who asked. There is no
  way to point a conversion at another client's site, and anything belonging to
  one is answered as though it does not exist.

## [2.27.0] - 2026-08-26

### Added

- A Requests screen in Forge, listing everything every client has asked for in
  one place, so nothing sits waiting on somebody remembering to look.
- Each request opens to show exactly what the client sent, with two things you
  can do about it: say where it has got to, and write the reply they read back
  on their own site.
- Filter the queue by client, status, kind of request, or by searching what was
  written.
- Somebody who only works with certain clients sees only those clients'
  requests. Seeing all of them takes the cross-client access.

### Changed

- Forge now has two screens rather than four views of one. Work is the board,
  list, schedule and calendar as before; Requests is the new queue. The site
  picker and the work filters only appear where they mean something.
- A client's reply on their "What you asked for" page is now written by the
  studio rather than standing in as test data.

## [2.26.0] - 2026-08-23

### Added

- Clients can now see what happened to everything they have asked for, on a new
  "What you asked for" page on their own site.
- Each request shows the words it was sent in, how far it has got, the studio's
  reply once there is one, and a link through to the work it became.
- A client who has asked for nothing is told so, and shown where to ask. A site
  that cannot reach the studio says that instead, rather than showing an empty
  list that reads as though the requests had vanished.

## [2.25.0] - 2026-08-22

### Added

- Clients can now ask for things from their own site: a request, an idea or a
  suggestion, with what they want, what good would look like, and anything that
  helps.
- This works whether or not the client has a support package. Having one
  affects how quickly work can be scheduled, not whether they can ask.
- What a client sends is kept exactly as they wrote it and can never be edited
  afterwards — by them or by us. Changing your mind means sending another one,
  and both stay visible.
- A send that fails leaves the words in the boxes and says what went wrong, so
  nobody retypes three paragraphs because a connection dropped.

## [2.24.0] - 2026-08-22

### Added

- The client's first screen is now a landing view rather than a connection
  record: who their contact is, what needs attention, what is coming up, and
  where their support stands.
- Anything blocked or past its date is listed first, with the reason in words
  rather than left for the reader to work out by comparing dates.

### Changed

- A brand-new client with no work now reads as new rather than broken. Every
  section says which kind of empty it is — nobody assigned yet, nothing
  scheduled yet, no support package yet — instead of leaving a heading over a
  blank space.
- The connection details moved to the bottom of that screen. They matter to
  whoever set the site up and to nobody afterwards.

## [2.23.0] - 2026-08-22

### Added

- A client site now shows the work itself: a board, a timeline and a calendar,
  all read-only. It is the same work the studio sees, in the same stages, with
  the same dates.
- Work with no dates on it yet is listed on the timeline and the calendar
  rather than left off them, so a client is never shown a schedule that quietly
  omits half of what is going on.
- A card names who is working on an item, who is reviewing it and who is
  releasing it. It does not carry planned hours, priority or commercial class —
  each of those is a conversation to have with a client rather than something
  to spring on them from a screen.

### Changed

- When the studio cannot be reached, the client's views say so instead of
  drawing empty columns. Empty columns would tell a client their work had been
  deleted.

## [2.22.0] - 2026-08-21

### Added

- The plugin on a client site now has a frame of its own: it says whose
  workspace it is, and carries the navigation for the pages inside it. Somebody
  looking after several client sites can tell which one they are on before they
  act on it.
- Nothing in that frame can be pointed at another client. The links carry a
  page and nothing else, and a request that names somebody else is answered for
  the site that signed it — so a hand-edited address changes nothing.

## [2.21.0] - 2026-08-21

### Added

- A calendar, in month, week and day. Work appears on every date it carries —
  when it starts, when it is due, when it is meant to be reviewed and when it
  is meant to ship — and each entry says which of those it is, so a release day
  is visible as a release day rather than buried in an item.
- A busy day says how much it is not showing instead of quietly cutting the
  list short, and opens in full when asked.
- Work with no dates does not appear, which is the honest answer for a
  calendar. The schedule is where that work stays visible.

## [2.20.0] - 2026-08-21

### Added

- A third way of looking at the work, beside the board and the list: the
  schedule. It draws when each piece of work starts and is due, how far a
  parent has got, and what is already past its date.
- Work nobody has given dates to is kept in a tray under the schedule rather
  than dropped off it. It is open by default and says how much it holds even
  when closed, so unplanned work is visible instead of invisible.
- A parent with no dates of its own is drawn from the dates of the work
  beneath it, as an outline rather than a solid bar — so it is clear those
  dates were derived and not promised by anybody.
- Work that is waiting on other work is marked as waiting, and picking a bar
  shows what is immediately either side of it in the sequence.

## [2.19.1] - 2026-08-21

### Fixed

- An item history is shown in the order things actually happened. Anything
  recorded in the same second — the four entries one edit across four fields
  writes, or a move and the return that follows it — could previously come back
  in any order, so a history read as though events happened in an order they did
  not. Comments and the record of who did what at each gate were affected the
  same way.

## [2.19.0] - 2026-08-21

### Added

- A list view of the same work, alongside the board. It shows the columns a
  card cannot fit: when work starts, when it is due, and how far a parent's
  children have got.
- One filter bar above both views. Switching between them keeps what you were
  looking at, and the two can never show different totals for the same filters
  because they are two renderings of one answer.
- Saved views. Name the way you like to look at things and come back to it. A
  saved view can only change what is shown — never what you are allowed to do —
  and yours are not visible to anyone else.

## [2.18.0] - 2026-08-20

### Added

- Every change to a work item is now remembered as what changed, what it was
  before, what it became, who did it and from which side. One entry per field,
  so "when did the due date move" is a question with an answer.
- Work can be marked as waiting on other work. A dependency that nobody has
  scheduled, or that is itself blocked, is said out loud rather than left in a
  list of things you are waiting for.
- A parent now reads as what the work beneath it actually is — how far along,
  when it starts, when it is due — and none of it can be typed in by hand.
  A parent with nothing beneath it says "empty" rather than pretending to be
  work nobody has started.
- Planned hours for each of the three people named on a piece of work.

### Fixed

- Work that was cancelled no longer holds its parent open forever.
- Marking work as a duplicate of something on another client's site is
  refused, as is marking it a duplicate of itself.

## [2.17.0] - 2026-08-20

### Added

- People now see only the clients and sites they actually work with. Somebody
  brought in for one site of a two-site client gets that site and not its
  neighbour.
- Anything belonging to a client you have nothing to do with answers as though
  it does not exist, word for word — so nobody can work out which records are
  real by comparing refusals.
- Studio people who genuinely work across every client can be given that reach
  explicitly. Without it they are scoped exactly like a client's own people.
- The Principal and Approver authorities can be handed out on the people
  screen. Until now the column existed and nothing wrote to it, which meant
  nobody could approve their own work even when they should have been able to.
- Every client has a named point of contact, kept as history rather than
  overwritten. A contact who leaves is flagged for reassignment instead of
  quietly staying in place, and the client site shows their name and nothing
  else about them.

### Changed

- The board and the site picker no longer need a WordPress administrator
  account. A staff member signs in and sees their own work.

### Fixed

- A route that forgets to scope itself to a client can no longer be written: it
  refuses to register at all, so the mistake is a failed build rather than
  somebody else's data.

## [2.16.0] - 2026-08-20

### Added

- Who may do what is now written down and enforced, for every role, on both the
  studio and a client site. A refusal says which rule stopped it rather than
  only that something did.
- Work names the person doing it, the person checking it and the person
  shipping it. Only the named reviewer approves a review and only the named
  deliverer confirms a release — being an administrator is not a substitute for
  being the person.
- A stand-in can be named for a reviewer or a deliverer who is away, by you and
  nobody else, and anything they approve is recorded as having been done by a
  stand-in.
- Finished work can be picked up again. It starts a fresh round and keeps the
  record of having been finished the first time.
- You can move any item to any stage with a reason. The item says so
  permanently afterwards, and it still cannot be used to move a client's work
  or to put work in a stage its type has no business being in.

### Changed

- Client accounts are refused every way of moving work — nine routes, all
  refused, with the item untouched.
- Staff who are not WordPress administrators can now do their job. The screens
  that move work check what someone may do rather than whether they administer
  the site; reads stay administrator-only until they are properly scoped.

## [2.15.0] - 2026-08-20

### Added

- Every stage now has a written list of what must be true before work leaves it.
  Work does not move until those things are done.
- A refused move tells you everything that is missing, not the first thing, and
  the item stays exactly where it was.
- The item panel shows what a stage is waiting on before you try to move it, and
  each thing you tick off records who did it and when.
- Work can be sent back to a stage it has actually been in, and never without a
  reason. A failed review also has to say what was wrong, and keeps the earlier
  review attempt.
- Work can be blocked from wherever it is, with a reason, an owner, what it is
  waiting on, a target date and a next action. Resolving it puts the work back
  exactly where it was and remembers how long it waited.
- Work can be rejected, marked a duplicate, cancelled or deferred, and archived
  once it has ended. Ended work stops moving; archived work leaves the board and
  stays in the reports.
- Comments and evidence on a work item, with internal notes kept in a separate
  scope from anything a client can read.

### Changed

- Bug Tracking is now closed to anything that is not a bug by every route, not
  only the forward one.
- Loading, empty, broken and no-access each say which they are instead of
  showing a blank board.

## [2.14.0] - 2026-08-20

### Added

- The board. Every piece of work on a site, in a column for the stage it is at,
  grouped under whether it is still being captured, waiting on an approval, in
  delivery, or finished.
- Drag a card to move the work. A move the workflow does not allow puts the card
  straight back and says why, rather than leaving the board showing something
  that never happened.
- Click a card to open it: the same moves as buttons, the fields to fill in, and
  everything that has happened to it so far.
- Work can be added from the board.

## [2.13.0] - 2026-08-20

### Added

- Work is now a record: projects, milestones, features and sub-features, plus
  bugs, feedback and tasks that can hang anywhere or nowhere. A level can be
  skipped, and work can only ever belong to one site.
- The twelve stages, fixed. They cannot be renamed, reordered or added to,
  because everything else — the gates, the board, the reports — is written
  against them.
- Work moves one stage at a time, through one route that records every move and
  who made it. A move that fails leaves the item exactly as it was.

### Changed

- Settled where each screen lives: the ones you work in are the app, the ones
  that configure Forge stay in the WordPress admin. Nothing visible changes
  today — it stops the same screen being built twice.

## [2.12.0] - 2026-08-20

### Added

- People are now records of their own, on a new Forge → People screen. One
  person has one account however many clients they work with, so somebody can be
  staff on one client and a viewer on another without being two people — and
  offboarding them ends their access to every client in one action, keeping
  everything they ever did.
- Access to a client is given and ended from that client's row on Forge →
  Clients, either across the whole client or on one of its sites.
- A client that lists permitted email domains now has that enforced: its own
  people must use an address at one of them.

### Fixed

- The Clients screen was serving a very large page once a studio had a lot of
  clients, and became slow to use. It now loads in a fraction of the time.

## [2.11.0] - 2026-08-19

### Added

- Forge now shows whether each client site is actually connected, when it last
  called, and whether that site can send email. A site nobody has connected, one
  that has simply gone quiet, and one that has stopped working now read
  differently, so a quiet site is not mistaken for a broken one.
- Connection keys are issued, rotated and revoked from Forge → Clients, against
  the site they belong to. A new key is shown once, on the screen that issues it.

## [2.10.0] - 2026-08-19

### Added

- Clients and their sites are now records in their own right. A client can have
  more than one site, and each site is its own workspace — work, hours and
  onboarding will belong to the site rather than to the client. Add and manage
  them from Forge → Clients. Nothing is ever deleted: a client or site you
  finish with is made inactive and kept.

## [2.9.3] - 2026-08-19

### Changed

- The foundation decisions are signed off. Two changed in review: moving a job
  outside the normal rules, and booking someone past their capacity, can both be
  done by any administrator rather than by one named person.

## [2.9.2] - 2026-08-19

### Fixed

- The refused requests list no longer fills with replays that never happened.
  Every successful request from a client site was logging one, because
  WordPress asks a route's permission question twice and a signed request can
  only answer it once. A log of false alarms hides the real ones.

## [2.9.1] - 2026-08-19

### Changed

- The two plugins are now named "BlueWorx Labs | Forge Parent Site" and
  "BlueWorx Labs | Forge Client Site" in the WordPress plugins list, so it is
  obvious which is which on a site running one of them.

## [2.9.0] - 2026-08-19

### Added

- A Connection screen on the client plugin: paste in the site id and key the
  studio issued, see whether the studio accepts them, and disconnect. Setting a
  client site up no longer needs anyone to edit a file or call an API.
- Credentials set in wp-config.php are shown as such and left alone, so the
  safer way of storing them still works.

## [2.8.1] - 2026-08-19

### Fixed

- The studio plugin no longer ships a test configuration file to live sites.
  It reached the 2.8.0 release because the two workflows that decide what ships
  had drifted apart; a check now fails if they ever disagree again.

## [2.8.0] - 2026-08-18

### Added

- A Forge screen in the studio's dashboard for connecting a client site. It
  registers the site, shows its key once, issues a replacement key, and cuts a
  site off. Doing any of that previously meant hand-crafting an API call.
- The same screen lists recently refused requests, which is where you look when
  a client site says it cannot connect.

## [2.7.0] - 2026-08-18

### Fixed

- Forge's own screen now looks the same whatever theme a site uses. It was
  quietly picking up the theme's colours, fonts and spacing, which would have
  meant the app looking different on every site it was installed on.
- Forge no longer changes anything else on a site. Its styling loads on its own
  screens and nowhere else, and the admin bar no longer sits over the app.

## [2.6.0] - 2026-08-18

### Added

- Both interfaces now take their colours, type and spacing from one file. Change
  a colour once and it changes in the studio and on every client site — there is
  no second copy to keep in step, and a check fails the build if one ever
  appears.

### Changed

- The design system's token files moved out of the design intake folder, which
  never ships, to the top of the repository, which does. Re-imports from the
  design tool still arrive as a pull request rather than changing the product
  underneath it.

## [2.5.0] - 2026-08-18

### Added

- A client site now shows the details the studio holds for it, read from the
  studio each time rather than kept on the client's own site. Change them in
  one place and that is the only place they live.
- Every screen says when it last heard from the studio. If the studio cannot be
  reached, the site keeps showing what it last saw and says plainly that it is
  doing so — rather than an error page, or worse, an old page that looks
  current.
- A site that has been cut off says so rather than sitting there looking
  connected.
- A "check again" link, for when you have just fixed something and do not want
  to wait for the next refresh.

## [2.4.0] - 2026-08-18

### Added

- A client site can now prove which client it is. You register the site from
  the studio, which hands you a key once; the site uses it to sign every
  request it makes. Nothing else is accepted — a site you have not registered
  cannot connect, however it asks.
- You can cut a site off, from the studio, without touching the site itself.
  Revoking stops it immediately even though it still holds its key, which is
  the point: a site you want disconnected is not going to help you do it.
- You can also issue a site a fresh key, which stops the old one working the
  moment you do.
- Every refused attempt is recorded — which site it claimed to be, why it was
  turned away, and when — so a key being tried repeatedly is something you can
  see rather than something you find out about later.

## [2.3.0] - 2026-08-18

### Added

- One command now sets up both sides of Forge at once — the studio and a client
  site — as two separate, throwaway WordPress installs. Everything that follows
  needs the two talking to each other, and until now there was only ever one to
  test against.
- The checks on every change now prove the client site really is a client site:
  it has no command-centre code on it and cannot answer for one. That was
  previously only checked inside the zip file; it is now checked on a running
  site.

## [2.2.0] - 2026-08-17

### Added

- Forge now ships as two separate plugins: the one you run, and a smaller one
  that goes on a client's own site. A client's WordPress cannot contain the
  command-centre code at all — not "is set up not to show it", but the files
  are not there. The build refuses to produce a client plugin that has any of
  it, and that refusal is checked on every change.
- The client plugin installs, activates and updates itself independently. It
  does nothing yet; the client workspace follows once a site can prove which
  client it is.

## [2.1.0] - 2026-08-17

### Added

- The rules every part of the API follows from here on. Two of them you will
  notice: if somebody else changed an item since you opened it, your save is
  refused and you are shown what changed, instead of one of you quietly
  overwriting the other. And if a save is sent twice — a slow connection, a
  second click — it still only happens once.
- When an item cannot move to the next stage, the answer now lists everything
  that is missing, not just the first thing found. No more fixing one item,
  resubmitting, and being told about the next.

## [2.0.1] - 2026-08-17

### Fixed

- The server-side test suite can no longer report success without having run
  anything. A build where the tests fail to run at all now fails, instead of
  passing quietly — which is the failure that hides broken code for months.

## [2.0.0] - 2026-08-17

### Changed

- Forge has been rebuilt from the ground up and is now a separate plugin,
  **Blueworx Forge**. It installs alongside the old Forge Project Management
  rather than replacing it, so both can run on the same site while you move
  items across by hand. The old plugin is untouched and stays installable from
  its 1.37.2 release.
- This release is the new plugin's foundation: it installs, activates and
  updates itself, and nothing more. The screens follow, built from the new
  design.

## [1.39.0] - 2026-08-17

### Added

- The decision record: the forty-seven product and architecture questions the
  platform rebuild depends on, each with the question, what else was considered,
  the approved answer, and what would have to be rebuilt if it ever changes.
- A check that the record stays complete. Adding a new question to the list now
  fails the build until somebody answers it, so the rebuild cannot quietly start
  on a guess.
- The three documents the rebuild is built from: who is allowed to do what on
  each of the two sites, how a piece of work moves from idea to released and what
  it has to satisfy at each step, and what the system actually stores. Between
  them they say what gets built and, just as importantly, what must always be
  refused.

## [1.37.2] - 2026-08-17

### Changed

- The local test WordPress now runs on a port of its own, so it can no longer
  collide with another project's test site — which made every test fail at once
  while the site itself looked perfectly healthy.
- The seven long-standing linter warnings about the app's forms and search box
  are gone. Each was the linter objecting to a pattern that is correct here —
  a form field seeded from saved settings, a search box that has to follow a
  shared link — so each now says why it is deliberate. Nothing about the app
  behaves differently, and the linter is silent again, which means the next real
  warning will be noticed.

## [1.37.1] - 2026-08-17

### Fixed

- Four places on the Status screen printed diagnostic values without escaping
  them first, and the "Copy Status Report" button embedded the report in a way
  that could cut itself off mid-report. Both are fixed, and a test now proves the
  copied report is complete and the screen renders.

### Changed

- All of the plugin's PHP now follows the WordPress coding standards, checked on
  every pull request. Formatting only — nothing about how the plugin behaves
  changed, and the full test suite passes unchanged.

## [1.37.0] - 2026-08-17

### Added

- The plugin now updates itself on live sites. Once a release is published,
  WordPress offers it like any other plugin update — no more uploading a zip by
  hand. Each site needs a one-off access token in its `wp-config.php`.
- Automatic checks now run on every pull request: the code is linted and built,
  the version and changelog must be updated, no dependency can be added without
  being approved first, and a real WordPress site is created from scratch to test
  against.
- Tests that prove the plugin actually works after install — it activates
  cleanly, every item screen in the admin opens, the app page loads and the app
  itself starts up, and the public data endpoint answers.
- Uninstalling now clears the plugin's own settings, cached data and roles.
  Features, releases, bugs, feedback and the app page are deliberately left
  alone: they are the site's content, so a reinstall picks them straight back up.

### Changed

- Zips are now built by a script that lists exactly which files may be included
  and then checks the finished file before handing it over, so development files
  cannot reach a live site. `npm run zip` still works and does this.
