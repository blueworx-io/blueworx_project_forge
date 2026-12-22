/**
 * Every rule Forge follows, in plain English (#467): what happens, and why.
 * Read by the Settings screen. A change to how Forge behaves changes this
 * file in the same pull request as its changelog entry.
 */

/** One rule Forge follows: what happens, and why. */
export interface Rule {
  what: string;
  why: string;
}

/** A group of rules, one heading on the Settings screen. */
export interface RuleSection {
  id: string;
  title: string;
  rules: Rule[];
}

export const RULES: RuleSection[] = [
  {
    id: 'journey',
    title: 'The task journey',
    rules: [
      {
        what: 'Milestones are called releases, and a release shows the weeks it runs, such as Weeks 27 → 30, on the board and in the list.',
        why: 'People plan and talk about releases by week, so the weeks are there without opening the release.',
      },
      {
        what: 'On the board, the Released column shows what went live in the last two weeks, newest first, with Show older for the rest. Any other column shows its first thirty cards, with Show more for the rest. Each column\'s count is always the full number.',
        why: 'Long columns were hard to scan and slowed the board down, and older work is still one click away.',
      },
      {
        what: 'The Schedule leaves out released work, here and on the client\'s Schedule. It opens by the day, with every day in its own column and today marked, and can be switched to weeks. On the studio\'s Schedule, one click on a bar opens its work, and hovering or tabbing onto a name shows it in full; on the client\'s Schedule, the name is what opens it. It shows two weeks back and six weeks ahead at most (the weeks view draws the week at each end whole); work dated outside that is named, with its year and whether it is overdue, but not drawn. On the client\'s Schedule, today is marked once there is work with both a start and a due date to draw; until then there is no chart.',
        why: 'The Schedule is for work still in progress, and a chart that stretches to fit one distant date is too wide to read.',
      },
      {
        what: 'A card dragged to another column settles there straight away, and the board catches up in the background. Several cards can be moved one after another without any of them jumping back.',
        why: 'Waiting for the whole board to reload after every move made moving work slow, and a second quick move could be refused.',
      },
      {
        what: 'Projects, releases and features nest inside each other, and bugs, tasks and feedback can sit under any of them or on their own. Bugs, tasks and feedback never have anything under them. A project or release is always a feature, whatever type it was given, so it can always hold work. A level can only be changed if it still fits what it sits under and what sits under it.',
        why: 'A client\'s work reads as projects made of releases, and the order of the levels keeps anything from ending up inside itself.',
      },
      {
        what: 'The Projects page lists every project, the active ones first and the released or closed ones behind Completed. Its dates and progress come from the releases inside, its Releases count is only the releases in it, and a project with none reads Ongoing and No work yet.',
        why: 'A project has no dates or progress of its own, so it never shows a made-up zero.',
      },
      {
        what: 'Work already on the site can be added to a project or a release from the project page. It moves inside, so it counts towards that progress and those dates, and only what may sit there by the level rules is offered. The cross beside a piece of work takes it out again, leaving it on the site under nothing.',
        why: 'Work is often made before anyone knows which release it belongs to, and it has to be gathered in without making it again.',
      },
      {
        what: 'A project or release can be archived at any phase, from its own page, and its phase is left as it was. It leaves the Projects lists, the client\'s page and the pickers, and is found under Archived on the Projects page, where it can be restored. Nothing new can be added under it while it is archived, and work already under it stays on the boards and in capacity, with the count shown beside an archived release. Only an archived project or release can be deleted, after a confirmation, and only an admin can delete. Deleting removes only that project or release: whatever was under it is kept and moves up to its parent, or is left with no parent, and any support hours it was holding go back to the client. Anyone who can move or end work can archive and restore.',
        why: 'Finished or unwanted projects stop cluttering the lists without losing any work, and nothing is deleted by accident.',
      },
      {
        what: 'A project or release\'s own hours are the work on it as a whole, such as planning it, the release review and delivering it. They are counted once, like any other item\'s hours, and never as a total of the work inside it. A project\'s own hours only reach capacity once it has a Deliver by date; until then they sit on no one\'s week.',
        why: 'The work inside already carries its own hours, so adding them up again would count the same time twice.',
      },
      {
        what: 'A project doesn\'t need Deliver by, Review by, Release by or Design by dates to leave Up Next. Its dates come from its releases, and a project with no dated releases reads Ongoing.',
        why: 'A project can run for as long as its releases do, so its dates are worked out rather than typed in.',
      },
      {
        what: 'Work that ended without being done, such as cancelled or deferred work, still shows on a project\'s page, a client\'s page and the client\'s Projects, tagged Ended, and is left out of the progress beside it. Clients see the tag, but not how it ended.',
        why: 'So a count like 2 of 2 done next to a third piece of work makes sense, and nobody waits on work that has stopped.',
      },
      {
        what: 'A task\'s Attachments section, a section of its own on the task, holds its images, documents and links, in that order. Documents can be PDFs, Office files, plain text or CSV, up to ten per task and 15 MB each; each opens from the task and can be removed again. Images and documents are kept out of the public media library, under names nobody can guess, and each link opens in a new tab.',
        why: 'So everything attached to a task is in one place, and only safe kinds of file get in.',
      },
      {
        what: 'Every item has its own link, and the Copy link button beside Close copies it. Opening the link brings up that item.',
        why: 'So you can point a colleague at the exact piece of work instead of describing where to find it.',
      },
      {
        what: 'A task on a client\'s site also has a Copy client link button. That link opens the item on the client\'s own site, after they sign in. There the client sees its description, type, stage, dates, checklist and who it is waiting on, all read-only, and can comment. They never see hours or internal notes.',
        why: 'So a client can see exactly what a piece of work is and be asked to review or comment at any point, without being able to change it.',
      },
      {
        what: 'Every task starts as a Future Idea and moves forward one stage at a time: Future Idea, Triage, Bug Tracking (bugs only), Documentation Period, Up Next, Design Process (only with a designer), Design Review (only with a designer), In Development, In Review, Completed, Released. Design comes after Up Next, so a task is planned and booked before design starts, and the design is reviewed and signed off in Design Review before the build begins; a task with no designer goes straight from Up Next to In Development.',
        why: 'No stage can be jumped, because jumping one would skip the checks that stage is there for; Design Process and Design Review are only stops for tasks that have a design.',
      },
      {
        what: 'To leave Future Idea a task needs a description, where it came from, someone doing the work, a different person reviewing it, and its client confirmed.',
        why: 'The reviewer\'s approvals later on need somebody to belong to, and work added under the wrong client is caught before anyone plans it.',
      },
      {
        what: 'To leave Triage a task needs its type, a priority, a duplicate check, the decision to go ahead and who pays; bugs then go to Bug Tracking and everything else to Documentation Period.',
        why: 'Triage is where we decide whether and how the work happens, before anyone spends time on it.',
      },
      {
        what: 'To leave Bug Tracking a bug needs its kind, what was expected against what happened, steps to reproduce it, where it was seen, how serious it is, a first diagnosis, who pays, and a comment with a link to evidence added during this stage.',
        why: 'A bug has to be understood and shown to be real before anyone plans a fix.',
      },
      {
        what: 'To leave Documentation Period a task needs its description and the reviewer\'s documentation approval.',
        why: 'Everyone agrees what is being built before the work is planned.',
      },
      {
        what: 'To leave Design Process a task with a designer needs its responsive states and its empty, loading, error and no-access states marked done. To leave Design Review it needs the reviewer\'s design approval; a task with no designer is asked for none of that, and a design link is always optional. A design sent back for changes needs its approval given again once it returns to Design Review, and the designer\'s hours are still to do while it is back in Design Process. Leaving Design Review starts the work, so either way the client must still be on a package they can spend from.',
        why: 'Not every task has a design, so only tasks with a designer go through the design checks.',
      },
      {
        what: 'To leave Up Next (into Design Process, then Design Review, with a designer, or straight into In Development without one) a task needs the doer, reviewer and deliverer named, hours for each of them, its Deliver by, Review by and Release by dates (and Design by when it has a designer), a priority, room in everyone\'s week, and enough of the client\'s support hours.',
        why: 'Work only starts once it is fully planned, staffed and paid for.',
      },
      {
        what: 'To go to In Review every line of the task\'s checklist must be ticked, and \'How to test it\' must be written; a task with no checklist goes straight through, and the test steps are optional.',
        why: 'The checklist is the doer\'s own list of what done means, and the reviewer needs to know how to test it.',
      },
      {
        what: 'Review does not ask for a post-review hours adjustment.',
        why: 'Hours are planned and charged as the work goes, so review has nothing to add.',
      },
      {
        what: 'In the task panel every drop-down (who pays, priority, people, hours), every before-item pick, and the checklist and test steps save as soon as they change, and the dates save together once you move out of them, with the same quiet "Saved." the button shows. Typed text (title, description, how to test it, comments) still waits for Save changes. A refused auto-save says why under the field and keeps the saved value.',
        why: 'A pick, a date or a tick is too easy to lose by closing the task, while a half-typed sentence should not be sent mid-word.',
      },
      {
        what: 'A task\'s dates must stay in order (design by, then deliver by, then review by, then release by), though any of them may be in the past. Design by only shows when the task has a designer. The pickers don\'t offer a day earlier than the date before it, and a date left out of order is flagged under its field straight away. Nothing is saved or put back while you are still changing the dates: they are checked once you move out of them, and dates left out of order stay as typed, flagged, until you fix them.',
        why: 'Dates that run backwards make the plan and the timeline meaningless.',
      },
      {
        what: 'Each person on a task has their own date, and all their hours on it land on that day in Capacity: design on Design by, the work on Deliver by, the review on Review by, delivery on Release by. A person with no date of their own lands on Deliver by. Forge sets the task\'s start itself from the earliest date, and clearing every date leaves none.',
        why: 'Every assignment is at most five hours and done in a single day, so spreading hours across days showed load where there was none.',
      },
      {
        what: 'Spread time is a tick box in Who and hours, off unless ticked. On, that task\'s hours are not put on a single day: each person\'s are spread across their stretch, from their own date to the day before the next person\'s (Design to Build, Build to Review, Review to Release), over the days they work. The last person, and anybody with no date of their own, stays on one day. Who and hours lists Designer first, then Doing the work, Reviewing it and Delivering it.',
        why: 'Some work really is done over days, and one day of load for it hides the weeks it takes; the tick makes that the exception for that task alone.',
      },
      {
        what: 'A task with work beneath it takes its progress and dates from that work, and can only reach Released once everything beneath it is Completed; cancelled, rejected and duplicate work beneath it doesn\'t count.',
        why: 'A parent can\'t claim to be finished while its parts aren\'t, and work that was deliberately stopped shouldn\'t hold it open forever.',
      },
      {
        what: 'When a move is refused nothing changes, and the task lists everything still missing at once.',
        why: 'Being told one missing thing at a time means fixing it, trying again and being refused for the next.',
      },
    ],
  },
  {
    id: 'triage',
    title: 'Triage',
    rules: [
      {
        what: 'A new idea\'s client has to be confirmed on purpose before it can go to Triage; work made from a client request, a recurring task or a reminder counts as confirmed already.',
        why: 'Picking a client when adding work isn\'t a check that it\'s the right one.',
      },
      {
        what: 'Who pays must be Client, Site bug or No charge before a task leaves Triage; \'To be confirmed\' doesn\'t count as an answer.',
        why: 'Nobody should plan work until it\'s settled whether the client is paying for it.',
      },
      {
        what: 'Only an administrator can set or change who pays.',
        why: 'It decides what a client is charged, so it isn\'t left to whoever can edit the task.',
      },
      {
        what: 'A Site bug is something we delivered that broke: it uses none of the client\'s hours but still goes through every stage and still takes our people\'s time.',
        why: 'We don\'t charge clients for fixing our own mistakes, but the fix still has to be done properly.',
      },
      {
        what: 'Apart from who pays, any staff member on the client can answer the triage questions; no separate triage approver is needed.',
        why: 'Triage never waits on one particular person being available.',
      },
      {
        what: 'Triage can end a task instead of going ahead: Rejected needs a reason, Duplicate needs the task it duplicates on the same client, and Deferred needs a reason and sends it back to Future Idea.',
        why: 'Every \'no\' or \'not now\' is kept with its reason, so it can be found when the idea comes up again.',
      },
      {
        what: 'Deferred can also be chosen from Up Next, and a deferred task stays open as an idea.',
        why: 'Planned work sometimes has to wait without being thrown away.',
      },
      {
        what: 'A task\'s client can be changed until work starts, unless it is linked to other work, came from the client\'s own request, has comments the client can see, or was made by a recurring task or reminder.',
        why: 'Once hours are being spent or the client is involved, the task belongs to that client for good.',
      },
      {
        what: 'When a task moves to another client, anyone who can\'t work on that client is taken off it, and any hours it was holding move with it.',
        why: 'Nobody should hold a task they can\'t open, and the hours should sit with the client the work is for.',
      },
    ],
  },
  {
    id: 'review',
    title: 'Review and release',
    rules: [
      {
        what: 'An administrator can tick the review checks for anyone, but only the named reviewer, or a stand-in an administrator has named, can move the task to Completed; an administrator who isn\'t the reviewer has to use an override.',
        why: 'A review only means something if it\'s done by the person chosen to do it.',
      },
      {
        what: 'To pass review the reviewer marks the review checklist done, confirms every line of the task\'s checklist, records any extra hours spent fixing things after review (0 for none) and gives review approval.',
        why: 'Sign-off is a set of deliberate checks, not a single click.',
      },
      {
        what: 'Every open question to the client must be answered before a review can pass, even when the client is the reviewer.',
        why: 'Work shouldn\'t be signed off while the client is still waiting for an answer.',
      },
      {
        what: 'Sending work back from review to In Development needs a reason and a note of what was wrong, and starts a fresh review in which the earlier review\'s ticks no longer count.',
        why: 'Each review judges the work as it now is, while the earlier attempt stays in the history.',
      },
      {
        what: 'A release can only go into review once every feature in it has reached Completed. Bugs, tasks and feedback under it don\'t hold it back, and a feature can be released on its own before its release is.',
        why: 'The release review looks at the release as a whole, so it comes after each feature has had its own review.',
      },
      {
        what: 'While a release is in review, its reviewer can raise bugs and feedback straight into it from the release review box on the project page. Only bugs and feedback can be raised there, and only while the release is in review. They are ordinary items with their own people and hours, and they count toward the release\'s progress.',
        why: 'Problems found when looking at the release as a whole belong to that release, and the box keeps them apart from other work under it.',
      },
      {
        what: 'A release\'s review can\'t be approved until everything raised in it has reached Completed. Anything raised there that is cancelled, archived or moved to another release stops holding it.',
        why: 'A release shouldn\'t go out with problems its own review found still open.',
      },
      {
        what: 'Only the named deliverer, or their stand-in, can release a Completed task.',
        why: 'Releasing is a deliberate act by the person responsible for delivering the work.',
      },
      {
        what: 'To release, the delivery checklist must be marked done, everything the task waits on must have reached Completed, and this round\'s review approval must still be on the task.',
        why: 'Nothing goes live ahead of what it depends on, and never with its delivery checklist still open.',
      },
      {
        what: 'Releasing doesn\'t ask how, where or when the work was released; the release time is recorded automatically.',
        why: 'Those questions added typing without telling anyone anything they used.',
      },
      {
        what: 'A client site\'s very first release is refused until its launch-critical onboarding steps, such as domain, hosting, email and legal, are done.',
        why: 'A site shouldn\'t go live before the basics it depends on are settled.',
      },
      {
        what: 'The client is emailed when their task reaches Completed, worded as approved and ready, and again when it is Released, which is the final confirmation.',
        why: 'Clients only hear that work is done once it is actually live.',
      },
      {
        what: 'A client with a Client email on their record gets a daily email on weekdays, from 8am their time, but only on days when we have work booked for them or something is waiting on them: a question to answer, work to review, work on hold until they reply, or an onboarding step due or overdue. A day with neither sends nothing.',
        why: 'An email every morning stops being read, so it only arrives when the day involves them.',
      },
      {
        what: 'The same client gets a weekly email at the start of each week: what was finished last week, what is booked or due this week, and their support hours left. It is skipped only when all of that is empty.',
        why: 'So a client always knows where things stand without having to ask.',
      },
      {
        what: 'The daily and weekly emails go only to the Client email, which we set on the Clients screen, and are sent by the client\'s own site like every other client email. A client with no Client email gets neither.',
        why: 'Who the studio writes to at a client is ours to decide, and nobody is emailed by accident.',
      },
    ],
  },
  {
    id: 'blocked',
    title: 'Blocked work',
    rules: [
      {
        what: 'Any task still in progress (not Released or ended) can be blocked, and the only thing you must say is who owns the blocker: one of our people or the client.',
        why: 'A block should be quick to record at the moment you find out about it.',
      },
      {
        what: 'What is blocking it, what it is waiting on and a target date are optional extras.',
        why: 'They help, but not knowing them yet shouldn\'t stop you recording the block.',
      },
      {
        what: 'Unblocking needs a note of how it was resolved, and the task goes back to exactly the stage it was blocked from, with no choice of stage.',
        why: 'Unblocking can\'t be used as a way round a stage\'s checks.',
      },
      {
        what: 'While a task is blocked it can\'t be moved on, sent back or ended; unblock it first, unless an administrator overrides.',
        why: 'A blocked task is paused where it was, so its place in the journey stays clear.',
      },
      {
        what: 'The time a task spends blocked is added up across every block and kept for reporting.',
        why: 'It shows how long work really waited.',
      },
      {
        what: 'A task blocked at Up Next or later keeps its people\'s time booked and its client hours held.',
        why: 'When it unblocks it still needs that time, so the week shouldn\'t look free.',
      },
      {
        what: 'Blocked tasks show on the daily standup for whoever\'s turn it was.',
        why: 'Stuck work needs chasing every day.',
      },
    ],
  },
  {
    id: 'back',
    title: 'Going back and reopening',
    rules: [
      {
        what: 'A task can be sent back to any earlier stage, including stages it skipped and including from Completed or Released, but always with feedback: one text box saying what needs to change, which the history, the standup and the person it goes back to all see. A send-back with nothing written is refused.',
        why: 'Work that goes backwards without a written reason leaves nobody able to explain it later.',
      },
      {
        what: 'Bug Tracking is only ever offered for bugs, going forwards or back.',
        why: 'Its checks only make sense for a bug.',
      },
      {
        what: 'Sending a task back keeps everything already answered at earlier stages; only the review starts again.',
        why: 'Going back to fix one thing shouldn\'t undo approvals that still stand.',
      },
      {
        what: 'A Completed or Released task can be reopened to Documentation Period or In Development with a reason, which starts a new round where every check is asked again.',
        why: 'Reopening never rewrites history: the finished round stays on record as it was.',
      },
      {
        what: 'A task that goes back before Up Next gives back any client hours it was holding, but hours already spent once work started stay spent.',
        why: 'Held hours follow the plan, but work that was done can\'t be undone.',
      },
      {
        what: 'A task can be cancelled, with a reason, from any stage except Blocked and Released, and cancelling before work starts gives back its held hours.',
        why: 'Stopping work is a decision worth recording, and the client shouldn\'t pay for work that never started.',
      },
      {
        what: 'Rejected, duplicate and cancelled tasks never move again; they and released tasks can be archived, which hides them from everyday views but keeps them in reports.',
        why: 'Ended work is part of the record, and reports need it.',
      },
      {
        what: 'An administrator can move a task to any stage with a reason, and the task is permanently marked as overridden.',
        why: 'There has to be a way out of a genuinely stuck task, and it should always be visible that one was used.',
      },
      {
        what: 'Even an override can\'t put a task that isn\'t a bug into Bug Tracking, move archived work, or let a client move work.',
        why: 'Some limits protect the record and the client boundary rather than the workflow.',
      },
    ],
  },
  {
    id: 'recurring',
    title: 'Recurring tasks',
    rules: [
      {
        what: 'Only administrators can create, change, pause or end recurring tasks.',
        why: 'They create work for people automatically, so they are treated as setup rather than everyday work.',
      },
      {
        what: 'A recurring task needs a title, what to do, a type, how often it repeats, a start date, a client, at least one person and the hours each person spends.',
        why: 'Every copy it makes has to be clear, belong to a client and count properly against people\'s time.',
      },
      {
        what: 'It can repeat every day, every weekday, on chosen days of the week, or on a day of the month, with an optional end date.',
        why: 'Those cover the routines we actually run without a complicated schedule to set up.',
      },
      {
        what: 'Each due day makes one dated copy per person, placed straight into Up Next without going through the earlier stages or their checks.',
        why: 'A chore is due because of the date, not because anyone planned it.',
      },
      {
        what: 'Nobody gets a copy on a day they have time off recorded, and missed days are not made up when they return; a subscription\'s renewal check-in is still made.',
        why: 'Nobody should come back from leave to a pile of chores to tick off, but a renewal only comes once.',
      },
      {
        what: 'A recurring task has no checklist, reviewer or deliverer: each person\'s one tick finishes their own copy and sends it straight to Released. On the board, a copy\'s card shows the people assigned, and its check is green unless one of them is over capacity.',
        why: 'A chore has nothing to review or deliver; doing it is the whole job.',
      },
      {
        what: 'Only the person a copy belongs to can tick it, though an administrator can tick for anyone.',
        why: 'Each person answers for their own part.',
      },
      {
        what: 'A recurring task brought back out of Released, by sending it back or reopening it, loses its ticks and shows on the task list again with nobody ticked.',
        why: 'It is open again, so ticks left from before would hide it as though it were still done.',
      },
      {
        what: 'Each copy of a recurring task is made free, so it uses none of the client\'s support hours unless an administrator changes who pays on that copy.',
        why: 'They are our own routine work, not something a client asked for.',
      },
      {
        what: 'The hours each person spends count against their capacity for the days ahead, before the copies exist.',
        why: 'Otherwise next week would look emptier than it really is.',
      },
      {
        what: 'Days missed while nobody opened Forge are still made the next time anyone does, while a paused recurring task skips its days. A day\'s copies are made as soon as that day has begun where you are, even while the site\'s own clock is still on the day before.',
        why: 'Missed chores stay visible instead of quietly disappearing.',
      },
      {
        what: 'Changing how often a recurring task repeats makes its next copy on the first day of the new pattern, from today on, and never a day already made.',
        why: 'Otherwise a monthly task changed to weekly would wait for the old monthly date and skip every week before it.',
      },
      {
        what: 'A copy\'s client can\'t be changed on the copy; change it on the recurring task instead.',
        why: 'Otherwise the next copy would be made on the old client again.',
      },
    ],
  },
  {
    id: 'meetings',
    title: 'Meetings and the standup',
    rules: [
      {
        what: 'Standing meetings are set up and changed by administrators, and each one names a host.',
        why: 'The host is the person who confirms each meeting happened, so every meeting needs one.',
      },
      {
        what: 'A meeting repeats weekly, fortnightly, every four weeks or monthly on a date, with an optional end date, and a single meeting can be moved or cancelled without touching the rest.',
        why: 'One-off changes shouldn\'t break the standing arrangement.',
      },
      {
        what: 'A meeting\'s hours are its length rounded up to the next half hour; the host and each person attending carry those hours in their capacity, while the client is charged once.',
        why: 'Everyone in the room is busy for that time, but the client pays for one meeting.',
      },
      {
        what: 'Client hours are held for meetings in the next twelve weeks that fall inside the client\'s current term; later ones are only forecast.',
        why: 'The balance shows what is really coming without locking up a whole year of hours.',
      },
      {
        what: 'Only a meeting marked held uses the client\'s hours; a cancelled meeting or one nobody came to costs nothing, and a meeting left unsettled after its day gives its hours back.',
        why: 'Clients pay for meetings that happened, never for ones that didn\'t.',
      },
      {
        what: 'Only an administrator or the meeting\'s host can mark a meeting held, cancelled or \'nobody came\', and past meetings can still be settled later from the standup.',
        why: 'The person who was there is the one who knows what happened.',
      },
      {
        what: 'A meeting marked held counts as done in capacity, and a held meeting or one nobody came to leaves Today\'s diary on My tasks; the calendar still shows it.',
        why: 'Once it has happened it is not still to do, but the calendar is a record of what took place.',
      },
      {
        what: 'Changing a standing meeting\'s length or time updates its coming meetings; changing its day, how often it runs or bringing its end date forward replaces them and gives back their hours; meetings already moved or dealt with stay as they are, and a rename changes nothing else.',
        why: 'Coming meetings should match the arrangement without undoing changes somebody made by hand.',
      },
      {
        what: 'Once a standing meeting has been ended, an administrator can delete it after a warning; every meeting it had, past and future, goes from capacity, calendars, the standup and reports, but hours the client was charged for held meetings stay charged.',
        why: 'A meeting set up by mistake shouldn\'t linger, but what a client paid for can\'t be undone.',
      },
      {
        what: 'Each staff member can connect their own Google work calendar from their profile, and every event on it comes into Forge and follows Google when it is moved, changed or deleted. Forge only reads Google and never changes anything there.',
        why: 'Most meetings live in Google Calendar, so capacity and support hours would miss them otherwise.',
      },
      {
        what: 'A meeting from Google counts against the time of each connected person on it who hasn\'t declined, from the moment it arrives. Declined events, all-day events, out-of-office and focus time, and events marked free in Google show but take no time and never need settling.',
        why: 'A holiday or a meeting somebody turned down shouldn\'t fill their week.',
      },
      {
        what: 'A meeting on several connected calendars shows once, with everyone on it, and is settled and charged once. A Google event on the same day as a standing meeting, overlapping its time, with one of its people as host or attendee, is left out until somebody settles it, so the standing meeting counts once.',
        why: 'One meeting must never charge a client twice.',
      },
      {
        what: 'A meeting from Google arrives with no client and is settled by its people or an administrator: pick the client, or no client for studio time, and whether its time comes off their support hours. Picking a client ahead holds their hours as a standing meeting does, and they are only used when it is marked held. Once it has used hours its client can\'t change.',
        why: 'Only a person knows who a meeting was for and whether the client pays for it.',
      },
      {
        what: 'Nothing from before the day a person first connected Google comes into Forge, and disconnecting and connecting again doesn\'t move that day.',
        why: 'Meetings before then were already accounted for by hand, and would otherwise be charged twice.',
      },
      {
        what: 'Once a client is picked for one date of a recurring Google meeting, the later dates arrive with that client already filled in. Changing the client on a later date carries forward from there; changing only the support-hours tick stays on that one date. Each date is still marked held, cancelled or nobody came, and a date already marked keeps its client.',
        why: 'A weekly meeting is almost always for the same client, and asking every week is busywork.',
      },
      {
        what: 'A Google meeting where everyone invited is BlueWorx staff arrives as studio time, charging no client but still counting in each person\'s time. If someone from outside is added later, it goes back to asking for a client.',
        why: 'An internal meeting plainly isn\'t a client\'s, and a guest from outside means it might be.',
      },
      {
        what: 'The Meetings page lists every client with meetings, with how many have been held and their hours, all time. A client\'s page shows its Google meetings among the manual ones, and they are settled from there.',
        why: 'With meetings moving to Google, this is where to see how much meeting time each client has had.',
      },
      {
        what: 'A settled meeting keeps its client when Google moves it, and its hours follow the new length. A meeting deleted in Google is removed and its held hours given back, unless it was marked held. Disconnecting removes only meetings nobody has settled.',
        why: 'Google owns when a meeting is; Forge owns what it cost.',
      },
      {
        what: 'Today\'s diary on My tasks shows only your meetings for the day, on every tab. Chores, reminders and tasks are in the list beneath it, like any other work.',
        why: 'The list is where the work is; the diary is for the times you have to be somewhere.',
      },
      {
        what: 'Colleagues see a Google meeting\'s title, time and who is on it; an event marked private in Google shows to them as Busy. Google sign-in details are kept sealed and never shown to anyone, and only an administrator enters the studio\'s Google client.',
        why: 'Somebody\'s calendar is theirs, and Forge only needs enough of it to plan time.',
      },
      {
        what: 'The daily standup is worked out fresh from what is true right now, and nothing is flagged or cleared by hand.',
        why: 'An item leaves the standup the moment its problem is fixed, and can\'t be hidden without fixing it.',
      },
      {
        what: 'The standup shows work with something outstanding before Up Next, plus overdue and due-today work, blocked work, reviews and releases waiting, work sent back, unanswered client requests, onboarding steps waiting or late, people over their hours, sites or emails needing attention, and meetings to settle.',
        why: 'One screen should answer what needs attention today.',
      },
      {
        what: 'Each task is on the standup once, under its most pressing reason: overdue, then due today, blocked, waiting on something, to review, ready to ship, then sent back. Its other reasons are listed on the same row. When it moves on, it shows under whatever reason still holds until none does.',
        why: 'The same task listed three times reads as three problems.',
      },
      {
        what: 'Cancelled, rejected and duplicate work is not on the standup, and neither is a reminder everyone on it has ticked. Deferred work stays, and so does a reminder with someone still to tick.',
        why: 'The standup reads done work the same way My tasks does, so the two never disagree.',
      },
      {
        what: 'Work waiting on the client to review shows only under Requires Client Review on the standup, with no other cards. Work with a team member as reviewer stays under Work needing attention, and so do work waiting to be released and work sent back. A client review that was sent back or is overdue carries that as a tag on its card, and shows whatever its date.',
        why: 'What waits on the client is kept apart from what the team can act on.',
      },
      {
        what: 'The standup can look at Today (the default), Tomorrow, or the Next seven days. Work due on those days is listed, and Over hours shows only the days covered.',
        why: 'The team can look ahead, not just at today.',
      },
      {
        what: 'Over hours on the standup flags anyone with a day in the next seven that is over their hours, however little, using the same day-by-day figures as Capacity. It names each day, the tasks filling it, and links to their capacity.',
        why: 'A warning is only useful if it says where the problem is and matches what Capacity shows.',
      },
      {
        what: 'My tasks, Daily standup and Agents show a count in the sidebar: the number on My tasks\' Today tab, the standup\'s items plus meetings to settle, and the number on Agents\' Today tab, for the client picked at the top. Nothing shows at zero.',
        why: 'You can see what waits for you without opening each screen.',
      },
      {
        what: 'From Up Next to Completed, recurring tasks and reminders included, work only shows on the standup once it is due today or late, or when it is Urgent; then everything about it shows. Blocked work always shows, and an urgent reminder shows as Urgent before its day.',
        why: 'Work that is planned and moving doesn\'t need talking about every morning until its date arrives.',
      },
      {
        what: 'Each task on the standup says who it is waiting on, or \'Pending\' when nobody is in that seat yet.',
        why: 'Everyone can see whose move it is without opening the task.',
      },
      {
        what: 'Each task on the standup shows its priority, and each section runs by due date, then priority, urgent first. Undated items come last.',
        why: 'The most pressing work of the day is at the top.',
      },
      {
        what: 'Work in Future idea, Triage, Bug tracking or Documentation period that nothing else puts on the standup (nothing outstanding for its next step, sent back, late or blocked) shows as \'Not triaged\' from the day after it was added, until it reaches Up Next. Recurring tasks and reminders are left out.',
        why: 'New work gets looked at the next morning instead of sitting out of sight until its date.',
      },
      {
        what: 'Unfinished work that nothing else puts on the standup comes back as \'Untouched 30 days\' once nobody has changed it for 30 days, recurring tasks and reminders included.',
        why: 'Work that was triaged and then forgotten gets looked at again rather than sitting there for good.',
      },
    ],
  },
  {
    id: 'capacity',
    title: 'Capacity and hours',
    rules: [
      {
        what: 'A task counts against its people\'s time from Up Next until it is finished, each person\'s hours on their own date. A recurring task\'s hours all sit on its due date, even after that date is moved.',
        why: 'Ideas that may never be built shouldn\'t make anyone look busy.',
      },
      {
        what: 'Days off and non-working days carry none of a task\'s hours; if nobody works any day in its window, the hours land on the first day.',
        why: 'The hours still exist and somebody still owes them, so they are never allowed to vanish.',
      },
      {
        what: 'Unfinished work\'s hours on days that have passed, including all of an overdue task\'s, move onto today for everyone on it, and count as still to do until the task is finished.',
        why: 'The work still has to be done, so today should show it rather than a day that has gone.',
      },
      {
        what: 'Finished work stays on the days it was planned for up to today, shown in its own colour, and a day or week whose time is all finished work says done. Planned days after an early finish become free again, and the work is not listed against them.',
        why: 'A day that was used shouldn\'t look free, but time given back should.',
      },
      {
        what: 'While the client is reviewing a task, its hours count as used up to today, like finished work, and nobody carries the rest; its delivery hours are not booked against anyone until the client approves, and if the client sends it back the hours count again.',
        why: 'The work is in the client\'s hands, so nobody here should look busy with it.',
      },
      {
        what: 'Opening a day or week on the capacity screen lists only the hours booked inside it, so what is listed adds up to the figure it opened from.',
        why: 'A panel that listed work booked on other days would never agree with the cell behind it.',
      },
      {
        what: 'Standing meetings, the days ahead of recurring tasks and the time on reminders count too, and capacity always adds up every client, whichever client is picked.',
        why: 'A person can\'t look free for one client while they are busy for another.',
      },
      {
        what: 'Starting work is refused if it would put anyone on the task over their hours in any single week, unless an administrator gives a reason, which is recorded on the task and asked for again on every move.',
        why: 'Over-booking someone should be a deliberate decision by a person, never something that happens silently.',
      },
      {
        what: 'A week shows as tight from 80% of someone\'s hours and as over once it goes past 100%.',
        why: 'Tight weeks get noticed before they become over-booked ones.',
      },
      {
        what: 'Each person has a working week that can start or stop on a date, and no day can hold more than 12 hours; staff set their own, and only an administrator can set someone else\'s.',
        why: 'Changes to hours don\'t rewrite the past, and nobody is planned for an impossible day.',
      },
      {
        what: 'The reviewer\'s and deliverer\'s hours are suggested as 20% and 10% of the doer\'s and can be changed; a client reviewer and a task with no designer take no hours for those seats.',
        why: 'Planning is quick for the usual case and still right for the unusual one.',
      },
      {
        what: 'Only work where the client pays uses their support hours: it holds them from Up Next and spends them when work starts. Work sent back after it started is not charged again. Hours added after work started are not held while it waits; they are checked and spent when it starts again. Lowering the hours of work already charged gives the client the difference back, shown under that task. The client\'s hours list shows each task or meeting once, with what it used, and its history folded beneath it.',
        why: 'The balance shows what is committed as well as what has been used.',
      },
      {
        what: 'Paid work can\'t enter Up Next unless the client has enough hours left, and can\'t leave Up Next, or start, unless they are also on a package they can spend from; work can never take a balance below zero.',
        why: 'We don\'t commit to work a client hasn\'t got the hours for.',
      },
      {
        what: 'Making work free with "No charge — general item" on a client with a support package needs a reason, kept in the task\'s history, and the task\'s card says No charge.',
        why: 'Client work should never end up free by accident.',
      },
      {
        what: 'A Manager sees only their own row on Capacity; administrators see everyone.',
        why: 'A person\'s load is their own business and the administrators\'.',
      },
    ],
  },
  {
    id: 'reminders',
    title: 'Reminders',
    rules: [
      {
        what: 'A reminder is a task for one day or a few days, for one or more people, on one client. Both dates are optional: with only an end date it runs from today to that day, and with no dates it waits under No date in My tasks until ticked, off the calendar and counting on no day in Capacity.',
        why: 'Some things just need doing on a date, without a repeat or a full journey.',
      },
      {
        what: 'Anyone on the team can add a reminder, but only the person who added it or an administrator can change or delete it.',
        why: 'Reminders are everyday work, but one person shouldn\'t rewrite another\'s.',
      },
      {
        what: 'Everyone named on a reminder must be able to work on its client.',
        why: 'Nobody should be given a task they can\'t open.',
      },
      {
        what: 'Each person gets their own copy, placed in Up Next, and ticking it finishes only their copy.',
        why: 'Everyone answers for their own part, and one person\'s tick doesn\'t hide it from the rest.',
      },
      {
        what: 'Every reminder has a type (General, Campaign, Marketing, Sales, Finance, Deadline or Other, General by default), and its title starts with that type.',
        why: 'Reminders can be told apart and sorted at a glance.',
      },
      {
        what: 'Every reminder has a priority, like a task (Low, Normal, High or Urgent, Normal by default), and each person\'s copy carries it. An urgent reminder is in Today and on the standup straight away, before its first day.',
        why: 'Some reminders can\'t wait for their day, and urgent should mean the same thing everywhere.',
      },
      {
        what: 'Reminders are free, so they never count against a client\'s support hours.',
        why: 'A reminder is a nudge, not paid work.',
      },
      {
        what: 'A reminder can take a time, from 5 minutes to 5 hours. Everyone on it carries the full time, all on its first day, in Capacity and Day by day. A reminder with no time set counts as nothing.',
        why: 'Time spent on reminders is real time, and like any assignment it is done in a day.',
      },
      {
        what: 'Convert to task turns a reminder into one task for everyone who hasn\'t ticked it yet, with the same title, client, people and time, due on the reminder\'s first day, or today if that has passed. Their copies close as turned into that task, and the reminder leaves Reminders altogether, completed ones included. Anyone who had already ticked it keeps it as done.',
        why: 'Once it is a task, the task is the one thing to follow, and the time is never counted twice.',
      },
      {
        what: 'A reminder can\'t be converted while anyone\'s copy of it is blocked; nothing changes until it is unblocked or that person is taken off. Converting is done once, however many times it is pressed at once.',
        why: 'Half a conversion would leave somebody\'s time counted twice, or lost.',
      },
      {
        what: 'A reminder shows on the calendar on every day it covers, and moves into Today in My tasks when its first day arrives, or at once if it is urgent. Copies turned into a task are left off the calendar, as cancelled work is.',
        why: 'It is visible ahead of time and becomes a to-do when it matters.',
      },
      {
        what: 'A reminder opened anywhere, from My tasks, the calendar or its own page, opens in the same panel, where whoever added it or an administrator edits its fields in place and saves them with Save changes, or turns it into a task. Anyone else sees the same fields read-only, and whose it is to change.',
        why: 'Nobody should have to go to the Reminders page to change something they already have open.',
      },
      {
        what: 'Editing a reminder updates the copies nobody has ticked; removing a person removes their unticked copy, and deleting the reminder keeps ticked copies as the record.',
        why: 'Changes reach the people who still have it to do, without rewriting what was already done.',
      },
      {
        what: 'Once everyone named on a reminder has ticked it, it leaves the Reminders list. \'Show completed\' brings finished ones back.',
        why: 'The list is what is still to do, and the record stays a click away.',
      },
    ],
  },
  {
    id: 'requests',
    title: 'Client requests',
    rules: [
      {
        what: 'A client can send a bug, a request, an idea or a suggestion at any time, even with no support package.',
        why: 'A client who can\'t report a problem in Forge tells us by email, and then it isn\'t tracked at all.',
      },
      {
        what: 'A client can attach one image or PDF to what they send. It is kept on their own site and we are sent the link. Any other file is not attached, the rest is still sent, and the client is told to email the file instead.',
        why: 'A file that disappears without a word is worse than one that is refused: nobody knows to send it another way.',
      },
      {
        what: 'What the client wrote is kept exactly as sent and can never be edited.',
        why: 'What was asked for mustn\'t drift to match what was delivered.',
      },
      {
        what: 'A request is received, in review, accepted, declined or converted, and only our staff can set that or write the reply the client sees on their own site.',
        why: 'Answering a request is our job, not the client answering themselves.',
      },
      {
        what: 'A request\'s waiting time counts working days only, up to its answer: weekends never add to it, and one sent at the weekend starts counting on Monday.',
        why: 'A request sent on Friday and answered on Monday was answered the next working day.',
      },
      {
        what: 'Turning a request into work makes a new task on the same client, or links it to an existing task there, starting at Future Idea or Triage; no parent task is asked for.',
        why: 'Work always lands with the client who asked, and doesn\'t need a bigger project around it.',
      },
      {
        what: 'A request sent straight to Triage only gets there if the new task already has what Triage needs, such as the two people named; otherwise it waits in Future Idea.',
        why: 'Converting records what the request already answered, but never skips a check.',
      },
      {
        what: 'Work made from a client\'s request counts its client as confirmed, and its client can never be changed.',
        why: 'The request stays linked to the work, so moving it would carry one client\'s words to another.',
      },
      {
        what: 'The client is emailed when we receive their request.',
        why: 'They know it arrived without having to chase us.',
      },
      {
        what: 'Clients get guides on how Forge works: a Guides tab in their workspace, and the same guides on the BlueWorx Guides page for anyone who can open it. Only people who can use Forge see them.',
        why: 'A client shouldn\'t need to ask us how to send a request or review finished work, and a Forge manager can\'t open the BlueWorx Guides page, so the workspace has them too.',
      },
      {
        what: 'Client accounts never move tasks by any route; the one exception is approving or sending back a task they are reviewing.',
        why: 'Where work is in its journey is our decision, and that line is a security boundary rather than a preference.',
      },
      {
        what: 'Clients see their own projects and releases, read only, on Projects in their workspace: each one\'s dates, how far along it is, and the work in it. Bugs and feedback raised in a release review show to them as ordinary work in that release.',
        why: 'The client sees the same picture of their work that we plan it by, and never another client\'s.',
      },
    ],
  },
  {
    id: 'hours',
    title: 'Support hours',
    rules: [
      {
        what: 'From a site\'s Support screen, Export CSV downloads a statement of the client\'s hours for a date range: hours added and hours used, one line per task or meeting, opening and closing balances, and the hours held for work in progress. Every sheet ends with the total hours used. Pick a project or release to get only the work under it; meetings, top-ups and adjustments are then left off. Holds are never on the sheet.',
        why: 'A client asking where their hours went needs something they can open and keep, and it has to add up to what the screen shows.',
      },
      {
        what: 'A package can be linked to the SureCart product or price it is sold as, and a site\'s support to the SureCart subscription paying for it. When the client moves plan in SureCart, Forge follows on the day SureCart applied it, with nothing to approve: the year\'s hours become the months already used at the old plan\'s hours plus the months left at the new plan\'s, the term dates stay as they were, the new package name shows on the period, and the ledger and the client\'s hours page each get a line saying why, such as "Moved from Growth to Launch on 4 Dec. Hours adjusted from 140 to 71 for this year." A renewal in SureCart starts the next term with the full year\'s hours, and a subscription that SureCart ends ends the cover.',
        why: 'Hours used to be corrected by hand when a client changed plan, which was slow and easy to get wrong.',
      },
      {
        what: 'If a move to a smaller package would take the balance below zero, the balance is held at zero and the extra hours used are shown as an amount to settle, at the new package\'s hourly rate. They never carry into the new plan. A client who cancels having used more hours than they paid for settles nothing.',
        why: 'The client pays for the hours they used, once, and starts the new plan clean.',
      },
      {
        what: 'Support has a six-month minimum term, counted from the original start date. A change of package, a renewal or a suspension does not restart it. Cancelling before it ends is refused in Forge with the date it opens, and a cancellation that arrives from SureCart early is written down and the cover carries on; the client\'s hours page says the same.',
        why: 'Clients are given their whole year of hours up front, so the studio is only covered if they stay for at least six months.',
      },
    ],
  },
  {
    id: 'people',
    title: 'Who can do what',
    rules: [
      {
        what: 'An administrator can check for a newer Forge and install it from Settings, on the Updates tab, without going into WordPress admin. It installs the same release WordPress would offer under Plugins, and only when it is newer.',
        why: 'Keeping Forge up to date should not mean leaving it.',
      },
      {
        what: 'Forge and the Forge client plugin install their own new releases without anybody pressing Update, on the studio and on every client site. It is not a setting, and it applies to these two plugins only: no other plugin on the site has its update setting changed. It relies on the background updates built into WordPress, so a site that blocks them, or never runs its scheduled tasks, still needs its updates pressed by hand. A site that has not already turned on automatic updates for Forge installs the first of these by hand; every release after it installs itself.',
        why: 'A release should reach every site on its own; one that waits for a person to press Update can sit unseen on a site nobody opens.',
      },
      {
        what: 'A lead is a business we are talking to, kept on the Leads page under Clients. Only administrators add, edit, move or archive leads. A lead moves Lead → Opportunity → Client, or into the archive, from where it can be restored.',
        why: 'Prospects need somewhere to live before they are clients, without anyone mistaking them for one.',
      },
      {
        what: 'A lead or opportunity never appears anywhere a client does: not in client lists or pickers, work, support, meetings, onboarding, people, the standup, sales or sync health. It can be given a contact, but no staff, sites or meetings until it is a client.',
        why: 'Nothing can be planned or billed against a business that has not signed.',
      },
      {
        what: '"Make client" turns an opportunity into a normal client with every detail kept and All staff turned on, and it leaves the Leads page. Only an opportunity can be made a client.',
        why: 'The same record becomes the client, so nothing is typed twice, and a new client is workable at once.',
      },
      {
        what: 'Only administrators and Forge: Managers can open Forge; our existing staff were given the Manager role automatically.',
        why: 'Forge holds every client\'s work, so only our own people get in.',
      },
      {
        what: 'Administrators see every client, set up clients, people, packages, support, meetings and recurring tasks, can answer any seat\'s checks on a task, and are the only ones who can delete a task and everything beneath it.',
        why: 'Setup and irreversible actions sit with the people accountable for the whole studio.',
      },
      {
        what: 'Only an administrator can delete a client, after being shown how much goes with it; its sites, tasks, requests, meetings, recurring tasks, reminders, onboarding, hours, alerts and its own people all go too, and nothing of it shows in reports again. The studio\'s own client can\'t be deleted.',
        why: 'A test client shouldn\'t skew the numbers, and a delete can\'t be undone, so it is deliberate and complete.',
      },
      {
        what: 'A Manager sees and works on their own clients\' work only, and can read those clients\' details, meetings and support but not change them.',
        why: 'People work on what they are assigned to, and configuration stays with administrators.',
      },
      {
        what: 'Each person has a Role: a title, weekly hours, contract dates, a description and regular duties. Administrators set it on the People screen and each person can read their own on their profile; the hours are a note and change nothing about capacity.',
        why: 'Everyone can see what they are there to do, without it changing how time is counted.',
      },
      {
        what: 'Each client is worked on by All staff or by chosen people, set on the client\'s Edit screen, and only those people can be put on its tasks or reminders.',
        why: 'Nobody should be given work they can\'t open.',
      },
      {
        what: 'Every task has someone doing the work, a reviewer and a deliverer, plus an optional designer; the deliverer can be the same person as either of the others, and stand-ins can only be named by an administrator.',
        why: 'Each part of the job has a named owner, and cover is a deliberate decision.',
      },
      {
        what: 'The person doing the work can\'t also be the reviewer unless they hold the Principal permission for that client, and this applies to administrators too.',
        why: 'A review only counts if someone else looked, except for people who genuinely work alone.',
      },
      {
        what: 'The documentation and design approvals belong to the task\'s reviewer, not to the designer or anyone else.',
        why: 'One person signs off the work from start to finish.',
      },
      {
        what: '\'The client\' can be picked as reviewer at any stage, including on a new task, stays reviewer if the task goes back, and their review takes nobody\'s hours.',
        why: 'Some work needs the client\'s own sign-off, and their time isn\'t ours to plan or charge.',
      },
      {
        what: 'The Agent can be picked for any seat except deliverer, and its hours count on its own row in capacity, starting at 12 a day Monday to Friday. A task with the Agent on it needs a person as deliverer, who looks after it whenever it is the Agent\'s turn: it shows on the Agents screen, tagged Agent, with them as who looks after it, and never in anyone\'s My tasks; the standup and the task say it waits on the Agent; they are told when it is ready, and they can approve for the Agent unless the work is their own. The Agent can\'t be put on recurring tasks or payment checks, or named when a request becomes a task.',
        why: 'When an AI agent does the work, the hours are the agent\'s, not those of the people who only design or review it, and somebody with a login still has to move it along.',
      },
      {
        what: 'When the client reviews, nobody at the studio can approve as them: the client approves or sends back from their Forge page once the task is In Review, they are emailed each time, and an administrator can record their answer for them.',
        why: 'The sign-off has to be genuinely the client\'s, even when they give it by email or phone.',
      },
      {
        what: 'With the client as reviewer, an administrator gives the documentation and design approvals for them; staff can\'t.',
        why: 'The client only signs off at review, and the earlier checks still need someone accountable to give them.',
      },
      {
        what: 'The Agents screen lists every task where it is the Agent\'s turn on the clients you can see, with who looks after each, named even after they have left, under the same tabs as My tasks. The Agent\'s work is never on anyone\'s My tasks.',
        why: 'My tasks is what you do yourself; the Agent\'s work is watched in one place.',
      },
      {
        what: 'A task shows in someone\'s My tasks only while it is their turn: the doer\'s until review, the designer\'s at Design Process, the reviewer\'s at Design Review and in review, and the deliverer\'s once Completed. Recurring tasks, reminders and tasks made from a reminder are their named people\'s until review, then the reviewer\'s and the deliverer\'s like any other work, staying with their people when there is nobody in that seat. While the client reviews it, it is in nobody\'s My tasks and stays on the Daily standup until it comes back. Cancelled work is in nobody\'s My tasks.',
        why: 'Each person\'s list shows what they need to act on now, and each task appears once. Work in the client\'s hands, or that has been stopped, is not anyone\'s to act on.',
      },
      {
        what: 'My tasks sorts by due date: Today is due today or late, then Tomorrow, the next seven days, and further out. Undated work is further out. Within a tab, work runs by due date, then priority, urgent first.',
        why: 'Today should be the day\'s work, not everything in progress.',
      },
      {
        what: 'An urgent task or reminder is in Today on My tasks whatever its date, at the top, for whoever\'s turn it is.',
        why: 'Urgent work should never be sitting under Further out.',
      },
    ],
  },
  {
    id: 'connections',
    title: 'Connections',
    rules: [
      {
        what: 'Outside services are connected in Settings, under Connections, by an administrator. A key is checked with the service before it is saved, kept sealed, and only its last four characters are ever shown again.',
        why: 'A key that reaches the browser, a log or a backup in the clear is a key someone else can use.',
      },
      {
        what: 'Cloudways is connected with an access token made in Cloudways, under Account, then API; Read-Only is enough. When the token expires, Forge says Cloudways did not accept it, and a new one is connected the same way.',
        why: 'Forge only reads from Cloudways, and Cloudways now gives every token an expiry date.',
      },
      {
        what: 'Forge asks Cloudways about the servers only when an administrator opens Servers or presses Check now. Opening the page again within five minutes, or pressing Check now within fifteen seconds, shows the last answer.',
        why: 'Cloudways is not checked in the background, and asking it over and over says nothing new.',
      },
      {
        what: 'Each application on a server is matched to a client by its address, ignoring https, www and anything after the domain. Applications that match no client are listed as not matched.',
        why: 'It shows which clients a server problem affects.',
      },
      {
        what: 'A server Cloudways last reported as anything but running is on the Daily standup, under The studio itself, for administrators only. If Cloudways can\'t be reached, servers show as unreachable and the standup keeps what Cloudways last reported.',
        why: 'Only administrators can see the servers, and an outage at Cloudways shouldn\'t hide a server that was down or flag every one that wasn\'t.',
      },
      {
        what: 'Every fifteen minutes Forge visits the address of each active client site. A site that gives no answer, times out or answers with a 5xx error is listed under Sites not loading on Servers, and marked on its application, even while its server shows as running. The flag clears by itself the next time the site loads; Check now asks for the sites that were flagged to be looked at again, in the background, and the page shows the answers as they come in. Only one site is checked at a time, and a round that runs long carries straight on with the sites it did not reach.',
        why: 'A server can be running while the site on it is broken, and the client would be the first to notice.',
      },
      {
        what: 'Once the WordPress multisite network is connected, an administrator can create a client\'s site on it from the client\'s page, on any of their sites that has no WordPress site connected yet. The address and title are theirs to choose; the site gets whatever plugins are switched on across the network.',
        why: 'The Forge site that work, hours and onboarding already hang off is the one that gets filled in, rather than a second one being made.',
      },
      {
        what: 'Creating a site runs three steps in order: the site is made, it is linked to Forge with a new key nobody has to copy, and the client\'s people get their logins. A step that fails says so, keeps what was done, and can be tried again from there.',
        why: 'A half-made site should be finished, not started again.',
      },
      {
        what: 'On the new site, the client\'s admins get Editor and Forge: Manager, and the client\'s viewers get Forge: Manager only. Studio staff and anyone limited to another of the client\'s sites get nothing; the network\'s own administrators already have access. Nobody is made an administrator.',
        why: 'Admins look after their site\'s content; viewers only follow the work in Forge.',
      },
      {
        what: 'Somebody who already has an account on the network is added to the new site rather than given a second one. New accounts get WordPress\'s own email to set a password; no password is ever sent or shown.',
        why: 'A password in an email is a password anyone with that email can read.',
      },
      {
        what: 'Forge only talks to the network over https, with every call signed by the network\'s key, timed, and usable once. The network will only link or add people to a site it made for that same Forge site.',
        why: 'A route that makes sites and logins must not answer anyone else, or let the studio\'s key reach other sites on the network.',
      },
    ],
  },
  {
    id: 'github',
    title: 'GitHub',
    rules: [
      {
        what: 'A new issue in a linked repo comes in as a loose item in Future Idea, recorded under the administrator who connected GitHub.',
        why: 'Forge needs a real person on every item, and moving it to Triage needs a primary person and a reviewer.',
      },
      {
        what: 'Only issues opened after a repo is linked come across.',
        why: 'Old issues would flood Future Idea.',
      },
      {
        what: 'A repo belongs to one site.',
        why: 'An issue has to land in one place.',
      },
      {
        what: "The issue carries one \"forge:\" label naming the task's stage. Labels that aren't Forge's are left alone.",
        why: 'Anyone in GitHub can see where the work is.',
      },
      {
        what: 'Releasing the work closes the issue. Ending a task any other way closes it as not planned, and reopening the task reopens the issue.',
        why: 'Forge decides the stage, and GitHub follows.',
      },
      {
        what: 'Closing the issue in GitHub moves work from In development to In review, never further. At any other stage it leaves a note and nothing moves.',
        why: 'Only the reviewer can release work.',
      },
      {
        what: 'Title edits cross both ways.',
        why: 'The two sides should always name the work the same.',
      },
      {
        what: 'Description edits made in GitHub only reach tasks that came from GitHub.',
        why: "A Forge task's description is several fields, and one block of text can't safely overwrite them.",
      },
      {
        what: "A rename, description edit, close or reopen made in GitHub by someone who isn't on the repo never changes the task. The team gets a note saying what they changed.",
        why: 'Anyone can open an issue in a public repo, and can always edit and close their own.',
      },
      {
        what: 'Reopening an issue in GitHub never reopens the task. The team gets a note, unless Forge reopened it itself.',
        why: 'Forge decides the stage, and the team should know the two sides differ.',
      },
      {
        what: 'If an issue is deleted or moved in GitHub, Forge stops sending it changes and the Connections page says which task lost its issue.',
        why: 'Trying again would only fail again.',
      },
      {
        what: 'Comments never sync.',
        why: 'Some Forge comments are internal.',
      },
      {
        what: 'An issue for a site that is closed is skipped.',
        why: 'Nothing should land on a site that is no longer worked on.',
      },
      {
        what: 'Messages that say they are from GitHub are only accepted when signed with the secret, and none are accepted until GitHub is connected.',
        why: 'Anyone could otherwise create items in Forge.',
      },
      {
        what: 'Forge makes the secret itself and adds its webhook to each repo you link, and takes it off when you unlink. A repo GitHub won\'t add the webhook to is not linked.',
        why: 'Nobody has to copy secrets or set up webhooks by hand, and a linked repo is always one Forge can hear from.',
      },
      {
        what: 'A feature or sub-feature needs a repo, or "No repo needed", before it leaves Documentation period.',
        why: 'Every build starts from a GitHub issue, and not every task is a build.',
      },
      {
        what: 'Choosing a repo creates the GitHub issue straight away.',
        why: 'So the work can start from it.',
      },
      {
        what: 'A repo linked to another client\'s site can still be chosen, but it is shown with that site\'s name.',
        why: 'So nobody puts one client\'s task in another client\'s repo without seeing it.',
      },
      {
        what: 'Once the issue exists, the repo can\'t be changed.',
        why: 'Moving issues is GitHub\'s job.',
      },
      {
        what: 'Forge comments once on an issue raised in GitHub, with a link back, and never edits what the person wrote.',
        why: 'Their words stay theirs.',
      },
      {
        what: 'If GitHub is down, changes wait and are retried. The task says while its issue is being made, and the Connections page shows any that failed.',
        why: 'A slow GitHub must never stop work being saved.',
      },
      {
        what: 'Forge only links an issue back to a task when the connected account opened it in the task\'s own repo.',
        why: 'Task numbers are not secret, so a copied marker must not move a task\'s issue.',
      },
      {
        what: 'If GitHub refuses or the token has expired, changes wait, and reconnecting sends them.',
        why: 'Nothing is lost when a token runs out.',
      },
    ],
  },
  {
    id: 'runner',
    title: 'Forge Runner',
    rules: [
      {
        what: 'The Forge Runner builds the tasks the Agent is doing. It signs in with a runner key, not a login. An administrator makes the key in Settings, on the Connections tab, under Runner key, and sees it once. There is one key per site, and it can be replaced, turned off or removed there at any time. Making a key never replaces one made in the meantime, say in another tab: only Replace key does that, and it asks first.',
        why: 'The Agent never gets a login, and an administrator\'s login would let the runner reach the whole site.',
      },
      {
        what: 'The key only reaches tasks where the Agent is the person doing the work, and that are not archived. Any other task answers as if it did not exist.',
        why: 'The runner has no business with anyone else\'s work, and should not learn which other tasks exist.',
      },
      {
        what: 'With the key, the runner can list the Agent\'s tasks in Up Next, In development or In review, read one task\'s own details and comments, see which plugin versions the task\'s client site last reported running, move it from Up Next to In development, hand it over from In development to In review, and leave internal comments as the Agent. It can do nothing else: the key opens no other page or screen in Forge, and no other move.',
        why: 'The runner needs to pick up work, do it and hand it back, and nothing more.',
      },
      {
        what: 'Both moves go through the same checks as anybody\'s. The runner can\'t override them or give a reason for over-booking someone; if a task isn\'t ready, the runner is told what Forge still needs.',
        why: 'The checks are what make the work fit to move, whoever moves it.',
      },
      {
        what: 'On hand-over the runner gives the real hours spent, more than 0 and no more than 8, and how to test it, and can add test steps and tick checklist lines. Everything is checked before anything is saved, so a hand-over Forge refuses saves nothing.',
        why: 'The reviewer needs to know how to test the work, a stolen key must not be able to book unlimited time against a client\'s support hours, and a half-saved hand-over would leave the task saying something that never happened.',
      },
      {
        what: 'Everything the runner does shows in the task\'s history as "Agent, by the runner", and its comments as "internal, by the runner". They are never shown to the client.',
        why: 'Anyone looking back can see what the runner did, and the client only sees what the studio chooses to tell them.',
      },
      {
        what: 'The key is only accepted over a secure (https) connection, and only in a request header. There is no lockout after wrong keys.',
        why: 'A key sent in the clear, or in a web address, can end up in logs. The key is too long to guess, and a lockout would let anyone stop the runner.',
      },
      {
        what: 'Forge keeps only a fingerprint of the key, never the key itself. A lost key can\'t be shown again, only replaced.',
        why: 'Nobody reading the database or a backup can use the key.',
      },
    ],
  },
];
