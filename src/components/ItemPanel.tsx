import { useEffect, useRef, useState } from 'react';
import { ExternalLink } from 'lucide-react';
import { alphabetical } from '../alphabetical.mjs';
import { CopyLink } from './CopyLink';
import { SitsUnder } from './SitsUnder';
import { RepoPicker } from './RepoPicker';
import type { GitHubView } from './RepoPicker';
import type { ReactNode } from 'react';
import type {
  ChecklistRow,
  Comment,
  GateCheck,
  GateRecord,
  LinkRow,
  Person,
  Readiness,
  Requirement,
  Stage,
  WorkEvent,
  WorkItem,
} from '../types';
import { CLIENT_REVIEWER } from '../types';
import { isAgent, withoutAgents } from '../agents';
import { api, ApiError, forgeData, GateError, isDenied, messageFor } from '../api';
import { phaseOf } from '../phases';
import { waitingOn } from '../turn';
import { useLiveReload } from '../live';
import { HoursSelect } from '../hours';
import { RichText, Select } from '../kit';
import type { SiteOption } from '../sites';
import { Inline, NOTHING_SAID, Notice, Screen } from './States';
import type { Said, SaidTone } from './States';
import { convertReminder, fromReminder, hasOpen, ReminderFields, ReminderNote, saveReminder, useReminder } from './ReminderForm';
import type { ReminderDraft } from './ReminderForm';

interface Detail {
  item: WorkItem;
  children: WorkItem[];
  history: WorkEvent[];
  available: string[];
  readiness: Record< string, Readiness >;
  returns: string[];
  outcomes: string[];
  can_archive: boolean;
  can_override: boolean;
  records: Record< string, GateRecord >;
  comments: Comment[];
  scope: string;
  /** The name behind each filled seat, for our own people (#393). */
  seat_names?: Record< string, string >;
  dependencies: {
    upstream: DependencyRow[];
    downstream: DependencyRow[];
  };
  /** Whether the client has a support package (#642). */
  on_support?: boolean;
  /** #681. The repo choices and the task's issue; for our own people only. */
  github?: GitHubView | null;
}

/** One item this one waits on, or one waiting on it. */
interface DependencyRow {
  dependency_id: string;
  id: string;
  title: string;
  stage: string;
}

const EDITABLE = [
  { field: 'title', label: 'Title', lines: 1 },
  { field: 'problem', label: 'Item description', lines: 3 },
] as const;

/** How many lines a checklist holds, as the server bounds it. */
const CHECKLIST_ROWS = 10;

/**
 * The definition boxes, shown once the item has reached the stage that
 * wants them or when they hold something. The design link arrives at
 * Design Process. Reference material went (#523): the reference links
 * list does its job, and what was already written stays in the database.
 */
const DEFINITION_BOXES = [
  { field: 'design_url', label: 'Design link', shown: 'design-process', lines: 1 },
] as const;

/** The plain text fields the draft holds beside the editable ones. */
const TEXT_FIELDS = [ 'test_description' ] as const;

/** What Save says. It stays until the next thing happens rather than closing itself (#505). */
const SAVED = 'Saved.';

/** The pick whose item choice is what End it → duplicate uses. */
const DUPLICATE_PICK = 'G-TRIAGE-6';

/** The pick whose other answers hand over to End it. */
const TRIAGE_OUTCOME_PICK = 'G-TRIAGE-7';

/** What the reviewer seat holds when the client reviews (#391). */
const CLIENT = CLIENT_REVIEWER;

/** Whose a requirement is, when it is not anybody's. */
/**
 * #468. Whether a reviewer's row is part of the review itself. The client
 * answers those by approving; the approvals before it are an admin's to give
 * for them.
 */
const inReview = ( requirement: Requirement ) => requirement.id.startsWith( 'G-IN-REVIEW' );

const FOR_WHOM: Record< string, string > = {
  PU: 'For the person doing the work',
  REV: 'For the reviewer',
  DEL: 'For the deliverer',
};

const OUTCOME_LABEL: Record< string, string > = {
  rejected: 'Reject',
  duplicate: 'Mark duplicate',
  cancelled: 'Cancel',
  deferred: 'Defer',
};


/**
 * The three seats, named for what the person does.
 *
 * "Primary User" is what the field is called; "doing the work" is the question
 * being answered, and the second is what belongs on a screen. Each carries the
 * hours planned against it, because who is reviewing this and how long we said
 * the review would take are one conversation (#98).
 */
const SEATS = [
  // #409. Optional: with nobody here the task skips Design. Hours once
  // somebody is in it (#421). First, because design is where the work starts (#663).
  { field: 'designer_id', hours: 'hours_designer', label: 'Designer' },
  { field: 'primary_user_id', hours: 'hours_primary', label: 'Doing the work' },
  { field: 'reviewer_id', hours: 'hours_review', label: 'Reviewing it' },
  { field: 'deliverer_id', hours: 'hours_delivery', label: 'Delivering it' },
] as const;

/**
 * Who pays (COMM-5). A site bug is one we delivered the cause of, so choosing
 * it is the "delivered by Forge" answer and the server records that itself.
 */
const CLASSES = [
  { value: 'unclassified', label: 'To be confirmed' },
  { value: 'free-bug', label: 'Site bug — no charge to client' },
  { value: 'chargeable', label: 'Client — charge to client' },
  { value: 'free-general', label: 'No charge — general item' },
] as const;

const PRIORITIES = [ 'low', 'normal', 'high', 'urgent' ] as const;

// #513. One date per person, in the order they come. Forge sets the start
// itself from the earliest, so nobody is asked for it.
// #547. All of them before the work leaves Up Next.
const DATES = [
  { field: 'design_target', label: 'Design by', needed: 'up-next' },
  { field: 'planned_due', label: 'Deliver by', needed: 'up-next' },
  { field: 'review_target', label: 'Review by', needed: 'up-next' },
  { field: 'release_target', label: 'Release by', needed: 'up-next' },
] as const;

/** #567. The dates a draft shows: Design by only when there is a designer. */
function shownDates( held: Record< string, string > ): Record< string, string > {
  return Object.fromEntries(
    DATES.filter( ( date ) => 'design_target' !== date.field || '' !== ( held.designer_id ?? '' ) ).map( ( date ) => [ date.field, held[ date.field ] ?? '' ] )
  );
}

/** #567. Whether every date set is no earlier than the ones set before it. */
function datesInOrder( dates: Record< string, string > ): boolean {
  let latest = '';

  for ( const { field } of DATES ) {
    const own = dates[ field ] ?? '';

    if ( '' === own ) {
      continue;
    }

    if ( own < latest ) {
      return false;
    }

    latest = own;
  }

  return true;
}

/**
 * Everything this section writes, and every field the draft therefore holds.
 *
 * Kept as one list so the draft, the save and the reset cannot disagree about
 * what the section owns.
 */
const ASSIGNMENT = [
  'commercial_class',
  'priority',
  ...SEATS.flatMap( ( seat ) => [ seat.field, seat.hours ] ),
  // #663. Ticked: each person's time runs along their stretch in Capacity.
  'spread_time',
  ...DATES.map( ( date ) => date.field ),
] as const;

/**
 * Which stage a field has to be filled in by, from Work\Fields::REQUIRED_FROM.
 *
 * Repeated here rather than sent, because the server enforces it and this only
 * says so out loud — a copy that drifted would mislabel a field, never let one
 * through. The gates remain the thing that refuses.
 */
const NEEDED_FROM: Record< string, string > = {
  commercial_class: 'triage',
  priority: 'triage',
  primary_user_id: 'future-idea',
  reviewer_id: 'future-idea',
  deliverer_id: 'up-next',
  planned_due: 'up-next',
  // #547. Every person's date before the work is booked; Design by only
  // shows when there is a designer, so it is only ever flagged then.
  design_target: 'up-next',
  review_target: 'up-next',
  release_target: 'up-next',
  // #550. The reviewer needs something to go on.
  test_description: 'in-development',
};

/**
 * The studio's people, fetched once and shared by every panel.
 *
 * The seat pickers want the same list every time an item is opened, and it
 * changes about as often as somebody is hired — so one request, held here,
 * rather than one per panel. A failed read is not cached, so the next panel
 * tries again.
 */
let roster: Promise< Person[] > | null = null;

/**
 * Every requirement there is, by id, fetched once. A box answered at an
 * earlier stage is still shown with what it holds, and only the definition
 * knows what kind of box it was.
 */
let rulebook: Promise< Record< string, Requirement > > | null = null;

function requirements(): Promise< Record< string, Requirement > > {
  if ( null === rulebook ) {
    rulebook = api< { gates: Record< string, Requirement[] > } >( '/gates' )
      .then( ( answer ) => Object.fromEntries( Object.values( answer.gates ).flat().map( ( row ) => [ row.id, row ] ) ) )
      .catch( () => {
        rulebook = null;

        return {};
      } );
  }

  return rulebook;
}

/**
 * Our people, once, for every picker (2026-09-20): the seats, who does a
 * chore, who a date is about. Read from /people, which any staff member may
 * read and which leaves out a client's own people — /users is the
 * administrator's and lists everyone, and a staff member opening a task was
 * getting an empty list from it.
 */
export function everybody(): Promise< Person[] > {
  if ( null === roster ) {
    roster = api< { people: Person[] } >( '/people' )
      .then( ( answer ) => answer.people )
      .catch( () => {
        roster = null;

        return [];
      } );
  }

  return roster;
}

/**
 * The item's editable values, as the strings its inputs hold.
 *
 * Zero becomes empty on purpose. Every item starts with no planned hours, and a
 * box reading "0" says somebody decided the review would take no time; empty
 * says what is actually true, which is that nobody has said yet.
 */
function asDraft( item: WorkItem ): Record< string, string > {
  const draft: Record< string, string > = Object.fromEntries(
    [ ...EDITABLE.map( ( { field } ) => field ), ...DEFINITION_BOXES.map( ( { field } ) => field ), ...TEXT_FIELDS ].map( ( field ) => [ field, String( item[ field ] ?? '' ) ] )
  );

  for ( const field of ASSIGNMENT ) {
    const value = ( item as unknown as Record< string, unknown > )[ field ];

    if ( 'number' === typeof value ) {
      draft[ field ] = 0 === value ? '' : String( value );
    } else if ( 'boolean' === typeof value ) {
      draft[ field ] = value ? '1' : '';
    } else {
      draft[ field ] = String( value ?? '' );
    }
  }

  return draft;
}

/**
 * Why a save was refused, in the words the server used.
 *
 * The API answers a bad value with a message for each field it rejected — "a
 * reviewer has to be somebody other than the person who did the work" — and
 * losing those behind "that change could not be saved" is how somebody clicks
 * Save twice and then goes and asks somebody.
 */
function refusal( error: unknown ): string {
  const fields = error instanceof ApiError ? error.data.fields : null;

  const said =
    'object' === typeof fields && null !== fields
      ? Object.values( fields as Record< string, string > )
      : [];

  return 0 < said.length ? said.join( ' ' ) : messageFor( error, 'That change could not be saved.' );
}

function when( seconds: number ): string {
  return new Date( seconds * 1000 ).toLocaleString();
}

/** A week, said the way somebody planning a week would say it. */
function weekOf( date: string ): string {
  return new Date( `${ date }T00:00:00Z` ).toLocaleDateString( 'en-GB', {
    day: 'numeric',
    month: 'short',
    timeZone: 'UTC',
  } );
}

/** Hours, without a trailing decimal nobody needs. */
function hours( value: number ): string {
  return `${ Math.round( value * 10 ) / 10 }`;
}

/** A link worth opening: a web address, never javascript: or the like (#619). */
function openable( url: string ): boolean {
  return /^https?:\/\/\S+$/i.test( url.trim() );
}

/** Blocked time, said the way a person would say it. */
function forHowLong( seconds: number ): string {
  if ( seconds < 3600 ) {
    return `${ Math.max( 1, Math.round( seconds / 60 ) ) } minutes`;
  }

  if ( seconds < 86400 ) {
    return `${ Math.round( seconds / 3600 ) } hours`;
  }

  return `${ Math.round( seconds / 86400 ) } days`;
}

/**
 * One item, opened.
 *
 * This panel carries every way work moves, as buttons rather than as gestures.
 * Drag is the quick way to move a card forward; this is the way that always
 * works — with a keyboard, on a phone, when the next stage is off the side of a
 * twelve-column board, and for every move that is not a drag at all: sending
 * work back, blocking it, ending it.
 *
 * It also shows the gate **before** it refuses anybody. A person who can see
 * the four things still outstanding does those four things; a person who finds
 * out one at a time by being refused does something else instead.
 */
export function ItemPanel( props: { itemId: string; stages: Stage[]; onClose: () => void; onChanged: () => void } ) {
  // A sub-task picked from the panel opens in its place, from scratch, so
  // nothing typed into one task carries over to another.
  const [ shown, setShown ] = useState( props.itemId );
  useEffect( () => {
    // eslint-disable-next-line react-hooks/set-state-in-effect
    setShown( props.itemId );
  }, [ props.itemId ] );

  return <OneItem key={ shown } { ...props } itemId={ shown } onOpenItem={ setShown } />;
}

function OneItem( {
  itemId,
  stages,
  onClose,
  onChanged,
  onOpenItem,
}: {
  itemId: string;
  stages: Stage[];
  onClose: () => void;
  onChanged: () => void;
  onOpenItem: ( id: string ) => void;
} ) {
  const [ detail, setDetail ] = useState< Detail | null >( null );
  const [ loadState, setLoadState ] = useState< 'loading' | 'ready' | 'error' | 'denied' >( 'loading' );
  const [ draft, setDraft ] = useState< Record< string, string > >( {} );
  const [ banner, setSaid ] = useState< Said >( NOTHING_SAID );
  const [ unmet, setUnmet ] = useState< Requirement[] >( [] );

  /** Red unless said otherwise: a confirmation is green, a refusal yellow. */
  const setNotice = ( text: string, tone: SaidTone = 'danger' ) => setSaid( '' === text ? NOTHING_SAID : { text, tone } );
  const notice = banner.text;
  const [ checks, setChecks ] = useState< GateCheck[] >( [] );
  const [ busy, setBusy ] = useState( false );
  const [ showing, setShowing ] = useState( '' );
  const [ back, setBack ] = useState( { to: '', reason: '', feedback: '' } );
  // #391. What the client said needs changing, recorded for them.
  const [ clientNote, setClientNote ] = useState( '' );

  /**
   * The move the capacity check refused, and the reason offered for going ahead
   * anyway. Held against the stage that was attempted, because the reason
   * belongs to that one crossing — it is not a setting on the item.
   */
  const [ overrun, setOverrun ] = useState( { to: '', reason: '' } );

  /** Whether the refusal we are showing includes somebody having no room. */
  const overBooked = unmet.some( ( requirement ) => 0 < ( requirement.over?.length ?? 0 ) );
  const [ blocker, setBlocker ] = useState< Record< string, string > >( {} );

  /** #544. What a refused auto-save said, by field, shown under it. */
  const [ fieldErrors, setFieldErrors ] = useState< Record< string, string > >( {} );
  // #642. Why a paying client's work is free, asked before it is saved.
  const [ freeReason, setFreeReason ] = useState< string | null >( null );
  const [ checklist, setChecklist ] = useState< ChecklistRow[] >( [] );

  /** Review and testing (2026-09-19): the steps beside how to test. */
  const [ testSteps, setTestSteps ] = useState< ChecklistRow[] >( [] );

  /** The links on the task, drafted with everything else. */
  const [ links, setLinks ] = useState< LinkRow[] >( [] );

  /** Whether the dependencies card is open; on when there are any. */
  const [ waiting, setWaiting ] = useState( false );

  /*
   * Every section folds (2026-09-19). Comments, the comment form and the
   * history start folded: they are for reading back, not for doing the work.
   */
  const [ folded, setFolded ] = useState< Record< string, boolean > >( { comments: true, evidence: true } );
  const fold = ( id: string ) => setFolded( { ...folded, [ id ]: ! ( folded[ id ] ?? false ) } );
  const isFolded = ( id: string ) => folded[ id ] ?? false;
  const [ dropping, setDropping ] = useState( false );

  /*
   * The before-items answered here and saved with Save changes (2026-09-18):
   * a pick is a dropdown on its row, a box is a box on the Task card. Both
   * are keyed by requirement id and become gate records when saved.
   */
  const [ picks, setPicks ] = useState< Record< string, string > >( {} );
  const [ boxes, setBoxes ] = useState< Record< string, string > >( {} );

  /** The site's other open items, for the picks that choose one. */
  const [ siteItems, setSiteItems ] = useState< WorkItem[] >( [] );

  /** Every requirement by id, for the boxes answered at an earlier stage. */
  const [ rules, setRules ] = useState< Record< string, Requirement > >( {} );
  const [ resolution, setResolution ] = useState( '' );
  const [ ending, setEnding ] = useState( { outcome: '', reason: '', duplicate_of: '' } );
  const [ comment, setComment ] = useState( {
    body: '',
    url: '',
    visibility: 'internal',

    /*
     * Whether this is an information request rather than a remark (#133).
     * A question is always client-visible — one they cannot see is a note to
     * ourselves — so turning this on takes the visibility choice away rather
     * than leaving a control that can only be set one way.
     */
    asking: false,
  } );
  const closer = useRef< HTMLButtonElement >( null );

  /** Who can hold a seat. Empty until the list arrives, and harmless if it never does. */
  const [ staffList, setStaffList ] = useState< Person[] >( [] );

  /**
   * Who can hold a seat on this item: our people who reach its client (#393).
   * Null until the list arrives, so nobody is flagged while it is on its way.
   */
  const [ siteStaff, setSiteStaff ] = useState< Person[] | null >( null );

  /*
   * The task's client (#390): the sites this person reaches, to name the
   * client and to offer somewhere else; whether the picker is open and what
   * it holds; and who the last move took off the task.
   */
  const [ sites, setSites ] = useState< SiteOption[] | null >( null );
  const [ moving, setMoving ] = useState< string | null >( null );
  const [ takenOff, setTakenOff ] = useState< string[] >( [] );

  const label = ( id: string ) => stages.find( ( stage ) => stage.id === id )?.label ?? id;
  const staff = 'staff' === detail?.scope;

  // #662. A reminder's copy is changed as the reminder itself: its fields in
  // Task, saved by Save changes, and every unticked copy follows.
  const reminderId = staff && ( detail?.item.recurring_id ?? '' ).startsWith( 'rem_' ) ? detail?.item.recurring_id ?? '' : '';
  const { reminder, reload: reloadReminder } = useReminder( reminderId );
  const [ reminderDraft, setReminderDraft ] = useState< ReminderDraft | null >( null );

  useEffect( () => {
    setReminderDraft( reminder ? fromReminder( reminder ) : null );
  }, [ reminder ] );

  async function load( fresh = false ) {
    reads.current += 1;

    try {
      // After a write the kept answer is behind: read past it (#544).
      const loaded = await api< Detail >( `/work-items/${ itemId }`, fresh ? { cache: 'fresh' } : {} );

      // A read that set off before a write landed is older than what is
      // held: taking it would roll the version back and refuse the next
      // save as stale (#544). The newer record stays.
      if ( latest.current && loaded.item.record_version < latest.current.item.record_version ) {
        return;
      }

      // What was on screen when this read started, so a field somebody typed
      // in while it was on its way is kept rather than emptied under them
      // (#544): only fields left as they were take the fresh value.
      const before = latest.current ? asDraft( latest.current.item ) : null;

      setDetail( loaded );
      setLoadState( 'ready' );
      setDraft( ( held ) => {
        const fresh = asDraft( loaded.item );

        if ( null === before ) {
          return fresh;
        }

        return { ...fresh, ...Object.fromEntries( Object.entries( held ).filter( ( [ field, value ] ) => value !== before[ field ] ) ) };
      } );
      setChecklist( loaded.item.checklist ?? [] );
      setTestSteps( loaded.item.test_steps ?? [] );
      setLinks( loaded.item.links ?? [] );
      setWaiting( 0 < ( loaded.dependencies?.upstream.length ?? 0 ) );
      setPicks( {} );
      setBoxes( {} );

      // The site's other open items, for the picks that choose one. Read
      // after the item so a slow list never holds the panel up.
      void api< { items: WorkItem[] } >( `/work-items?client_site_id=${ loaded.item.client_site_id }` )
        .then( ( answer ) => setSiteItems( alphabetical( answer.items, 'title' ).filter( ( one ) => one.id !== loaded.item.id && ! one.archived && ( '' === one.terminal_outcome || 'deferred' === one.terminal_outcome ) ) ) )
        .catch( () => setSiteItems( [] ) );

      // The seats offer only the people who reach this client (#393). If the
      // list cannot be read the pickers fall back to everybody, and the save
      // still refuses anybody without access.
      void api< { people: Person[] } >( `/people?client_site_id=${ loaded.item.client_site_id }` )
        .then( ( answer ) => setSiteStaff( answer.people ) )
        .catch( () => everybody().then( setSiteStaff ) );

      // The sites this person reaches: the client's name, and where else
      // the task could go (#390).
      void api< { sites: SiteOption[] } >( '/client-sites' )
        .then( ( answer ) => setSites( answer.sites ) )
        .catch( () => setSites( [] ) );
    } catch ( error ) {
      // Told apart deliberately: "we could not load this" and "this is not
      // yours to read" are different problems with different next steps.
      setLoadState( isDenied( error ) ? 'denied' : 'error' );
      setNotice( messageFor( error, 'That item could not be loaded.' ) );
    }
  }

  /**
   * Deleting is the one thing here that leaves no history, which is why only
   * the site's administrator is offered it and the server refuses everyone
   * else regardless. It is for clearing out what should never have existed;
   * work that happened is cancelled or archived instead, and keeps its record.
   */
  async function remove() {
    if ( ! detail ) {
      return;
    }

    const below = detail.children.length;
    const question = 0 < below
      ? `Delete this and the ${ below } item${ 1 === below ? '' : 's' } under it? This cannot be undone.`
      : 'Delete this item? This cannot be undone.';

    if ( ! window.confirm( question ) ) {
      return;
    }

    setBusy( true );

    try {
      await api( `/work-items/${ itemId }`, { method: 'DELETE' } );
      onChanged();
      onClose();
    } catch ( error ) {
      setNotice( messageFor( error, 'That could not be deleted.' ) );
    } finally {
      setBusy( false );
    }
  }

  useEffect( () => {
    // Every state change inside load() happens after an await, which the rule
    // cannot see. Reading the item when the panel opens is what an effect is
    // for.
    void load();

    // The people who could hold a seat, so the pickers have names in them.
    void everybody().then( setStaffList );
    void requirements().then( setRules );

    // Focus lands in the panel when it opens, so a keyboard user is not left
    // behind on the board underneath it.
    closer.current?.focus();

    // load() is rebuilt every render, so naming it as a dependency would reload
    // the panel forever. The item's id is the only thing that should reopen it.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [ itemId ] );

  // A re-check that found something new reloads the panel — unless somebody
  // is mid-edit, in which case their draft wins and the reload waits for the
  // next change. load() replaces the draft, and a field emptying under a
  // person's cursor is worse than a panel a minute behind.
  useLiveReload( () => {
    // A pick or a box not yet saved is an edit too: load() would clear it.
    const unsaved = 0 < Object.keys( picks ).length || 0 < Object.keys( boxes ).length;

    if ( ! detail || ( ! unsaved && JSON.stringify( draft ) === JSON.stringify( asDraft( detail.item ) ) ) ) {
      void load();
    }
  } );

  /**
   * Every write goes through here, so a gate failure is handled once. A refusal
   * lists what is missing rather than saying no, which is the difference #107
   * exists to make.
   */
  async function act( path: string, body: Record< string, unknown >, done: string ) {
    if ( ! detail ) {
      return;
    }

    setBusy( true );
    setNotice( '' );
    setUnmet( [] );
    setChecks( [] );

    try {
      await api( `/work-items/${ itemId }${ path }`, {
        method: 'POST',
        body: { ...body, record_version: detail.item.record_version },
      } );
      await load( true );
      onChanged();
      setShowing( '' );
      setOverrun( { to: '', reason: '' } );
      setNotice( done, 'ok' );
    } catch ( error ) {
      if ( error instanceof GateError ) {
        setUnmet( error.unmet );
        setChecks( error.checks );

        // Which crossing was refused, so a reason given now is given about the
        // move that was actually attempted.
        setOverrun( { to: error.attempted, reason: '' } );
        setNotice( error.message, 'warn' );
      } else {
        setNotice( messageFor( error, 'That did not work.' ) );
      }
    } finally {
      setBusy( false );
    }
  }

  /** A list of lines, only when it differs from what was read — an unchanged list is not an edit. */
  function linesChange( field: 'checklist' | 'test_steps', rows: ChecklistRow[], from: Detail | null = detail ): Record< string, ChecklistRow[] > {
    const kept = rows.filter( ( row ) => '' !== row.text.trim() ).map( ( row ) => ( { text: row.text.trim(), done: row.done } ) );

    return JSON.stringify( kept ) === JSON.stringify( from?.item[ field ] ?? [] ) ? {} : { [ field ]: kept };
  }

  // The last record read or written, and a queue so quick changes to the
  // checklist are written one after another, each quoting the version the
  // one before left.
  const latest = useRef< Detail | null >( null );
  useEffect( () => {
    latest.current = detail;
  }, [ detail ] );
  const queue = useRef< Promise< void > >( Promise.resolve() );
  // #736. How many times the task has been read from outside the queued saves,
  // so a design approval can tell its own panel's saves from somebody else's change.
  const reads = useRef( 0 );
  // How many list changes are waiting behind the one being written (#566).
  const waitingLines = useRef( 0 );
  // Whether a list write is still owed a fresh read of the gate (#566).
  const readOwed = useRef( false );

  // #567. Dates typed and not saved yet, with the task they were typed on.
  const pendingDates = useRef< { id: string; dates: Record< string, string > } | null >( null );
  const flushDates = useRef( (): void => undefined );

  /*
   * #567. Dates still waiting when the panel closes or moves to another task
   * — Escape, back, a route change, a reload that swaps the item — are saved
   * then, if they are in order, so leaving never loses them. Written against
   * the task they were typed on, through the same queue as every other
   * auto-save; the panel may be gone, so nothing on screen is touched.
   */
  useEffect( () => {
    flushDates.current = () => {
      const held = pendingDates.current;

      pendingDates.current = null;

      if ( ! held || ! datesInOrder( held.dates ) ) {
        return;
      }

      queue.current = queue.current.then( async () => {
        const current = held.id === latest.current?.item.id
          ? latest.current
          : await api< Detail >( `/work-items/${ held.id }`, { cache: 'fresh' } ).catch( () => null );

        if ( ! current ) {
          return;
        }

        const saved = asDraft( current.item );
        const changed = Object.fromEntries( Object.entries( held.dates ).filter( ( [ field, value ] ) => value !== saved[ field ] ) );

        if ( 0 === Object.keys( changed ).length ) {
          return;
        }

        await api( `/work-items/${ held.id }`, { method: 'PATCH', body: { ...changed, record_version: current.item.record_version } } )
          .then( () => onChanged() )
          .catch( () => undefined );
      } );
    };
  } );

  useEffect( () => () => flushDates.current(), [ itemId ] );

  /**
   * #451. A checklist change is written as soon as it is made, on its own:
   * nothing else in the panel goes with it, and the held version moves on so
   * a later Save changes does not meet a conflict. A refusal says so and the
   * rows stay as they are, for Save changes to try again. #544: the test
   * steps the same way.
   *
   * #566. The task is then read again, as every other auto-save does: the
   * gates are worked out from the list, so a tick that finishes it has to
   * reach "Checklist complete" too. Only the record is replaced — the rows
   * on screen are left as they are, so a line being typed is not touched.
   * Read once, after the last of a quick run of changes, not after each.
   */
  function saveLines( field: 'checklist' | 'test_steps', rows: ChecklistRow[] ) {
    waitingLines.current += 1;

    queue.current = queue.current.then( async () => {
      waitingLines.current -= 1;

      const current = latest.current;
      const change = linesChange( field, rows, current );

      if ( current && change[ field ] ) {
        try {
          const answer = await api< { item: WorkItem } >( `/work-items/${ itemId }`, {
            method: 'PATCH',
            body: { [ field ]: change[ field ], record_version: current.item.record_version },
          } );

          latest.current = { ...current, item: { ...current.item, [ field ]: answer.item[ field ], record_version: answer.item.record_version } };
          setDetail( latest.current );
          readOwed.current = true;
          onChanged();
          setNotice( SAVED, 'ok' );
        } catch ( error ) {
          setNotice( `${ 'checklist' === field ? 'The checklist was' : 'The test steps were' } not saved. ${ refusal( error ) }` );
        }
      }

      // Whatever this one did — wrote, found nothing to write, or was
      // refused — the last of the run reads the gate if any write is owed it.
      if ( 0 === waitingLines.current && readOwed.current ) {
        readOwed.current = false;

        // A read that fails keeps what the writes answered.
        const fresh = await api< Detail >( `/work-items/${ itemId }`, { cache: 'fresh' } ).catch( () => null );

        if ( fresh ) {
          latest.current = fresh;
          setDetail( fresh );
        }
      }
    } );
  }

  const saveChecklist = ( rows: ChecklistRow[] ) => saveLines( 'checklist', rows );

  /**
   * #544. A pick, a date or an hours choice is written the moment it is
   * made, on its own, quoting the version the last write left. What came
   * back is read again so the before-items agree with it; the rest of the
   * draft (anything typed) is left exactly as it was, for Save changes.
   *
   * A refusal is shown under the field, and the field goes back to what is
   * saved rather than holding a value the server would not take.
   */
  function saveNow( patch: Record< string, string > ) {
    const fields = Object.keys( patch );
    // #567. Only the fields still holding what was sent take the answer: one
    // changed again while this was on its way keeps the newer value.
    const untouched = ( held: Record< string, string > ) => fields.filter( ( field ) => held[ field ] === patch[ field ] );

    queue.current = queue.current.then( async () => {
      const current = latest.current;

      if ( ! current ) {
        return;
      }

      const saved = asDraft( current.item );
      const changed = Object.fromEntries( fields.filter( ( field ) => patch[ field ] !== saved[ field ] ).map( ( field ) => [ field, patch[ field ] ] ) );

      if ( 0 === Object.keys( changed ).length ) {
        return;
      }

      try {
        await api( `/work-items/${ itemId }`, {
          method: 'PATCH',
          body: { ...changed, record_version: current.item.record_version },
        } );

        const loaded = await api< Detail >( `/work-items/${ itemId }`, { cache: 'fresh' } );
        const now = asDraft( loaded.item );

        latest.current = loaded;
        setDetail( loaded );
        setDraft( ( held ) => ( { ...held, ...Object.fromEntries( untouched( held ).map( ( field ) => [ field, now[ field ] ] ) ) } ) );
        setFieldErrors( ( held ) => Object.fromEntries( Object.entries( held ).filter( ( [ field ] ) => ! fields.includes( field ) ) ) );
        onChanged();
        setNotice( SAVED, 'ok' );
      } catch ( error ) {
        setDraft( ( held ) => ( { ...held, ...Object.fromEntries( untouched( held ).map( ( field ) => [ field, saved[ field ] ] ) ) } ) );
        // Under the first field that changed: several are sent together (#567).
        setFieldErrors( ( held ) => ( { ...held, [ Object.keys( changed )[ 0 ] ]: refusal( error ) } ) );
      }
    } );
  }

  /**
   * #562. What the item sits under, written through the same queue as every
   * other auto-save (#544), quoting the version the last write left, then read
   * again fresh. Not through saveNow: the parent is not part of the draft. A
   * refusal is thrown, for the picker to show under itself; the queue goes on.
   */
  function saveParent( parentId: string ): Promise< void > {
    const run = queue.current.then( async () => {
      const current = latest.current;

      if ( ! current || current.item.parent_id === parentId ) {
        return;
      }

      await api( `/work-items/${ itemId }`, {
        method: 'PATCH',
        body: { parent_id: parentId, record_version: current.item.record_version },
      } );

      const loaded = await api< Detail >( `/work-items/${ itemId }`, { cache: 'fresh' } );

      latest.current = loaded;
      setDetail( loaded );
      onChanged();
      setNotice( SAVED, 'ok' );
    } );

    queue.current = run.catch( () => undefined );

    return run;
  }

  /** A draft change that is also saved at once (#544). */
  const saveDraft = ( patch: Record< string, string > ) => {
    setDraft( ( held ) => ( { ...held, ...patch } ) );
    saveNow( patch );
  };

  /** What a refused auto-save said about a field, under it. */
  const fieldError = ( field: string ) =>
    fieldErrors[ field ] ? (
      <p className="bwx-hint bwx-field-error" role="alert" data-testid="bwx-field-error" data-field={ field }>
        { fieldErrors[ field ] }
      </p>
    ) : null;

  /**
   * #544. A pick on a before-row is recorded the moment it is made, and the
   * task read again so the row shows it. The draft is left alone.
   */
  function recordPick( id: string, value: string ) {
    // #736. The version on screen when it was chosen. Saves queued ahead of
    // this one are this panel's own and each moves the version on, so when the
    // task has not been read afresh since, the version they left is the one
    // this answer is for. If it has been read afresh, the one chosen on is kept:
    // that read may have brought somebody else's change.
    const chosen = latest.current?.item.record_version;
    const readsThen = reads.current;

    queue.current = queue.current.then( async () => {
      try {
        const version = reads.current === readsThen ? latest.current?.item.record_version ?? chosen : chosen;

        await api( `/work-items/${ itemId }/gate`, { method: 'POST', body: { requirement: id, value, evidence: '', record_version: version } } );

        const loaded = await api< Detail >( `/work-items/${ itemId }`, { cache: 'fresh' } );

        latest.current = loaded;
        setDetail( loaded );
        setPicks( ( held ) => Object.fromEntries( Object.entries( held ).filter( ( [ one ] ) => one !== id ) ) );
        onChanged();
        setNotice( SAVED, 'ok' );
      } catch ( error ) {
        setPicks( ( held ) => Object.fromEntries( Object.entries( held ).filter( ( [ one ] ) => one !== id ) ) );
        setNotice( messageFor( error, 'That could not be recorded.' ) );
      }
    } );
  }

  /**
   * #681. The repo the task goes in, written through the same queue as every
   * other auto-save (#544) and read again fresh. A refusal is thrown for the
   * picker to show under itself.
   */
  function saveRepo( repo: string ): Promise< void > {
    const run = queue.current.then( async () => {
      const current = latest.current;

      if ( ! current || current.item.github_repo === repo ) {
        return;
      }

      await api( `/work-items/${ itemId }`, {
        method: 'PATCH',
        body: { github_repo: repo, record_version: current.item.record_version },
      } );

      const loaded = await api< Detail >( `/work-items/${ itemId }`, { cache: 'fresh' } );

      latest.current = loaded;
      setDetail( loaded );
      onChanged();
      setNotice( SAVED, 'ok' );
    } );

    queue.current = run.catch( () => undefined );

    return run;
  }

  /** The links, only when they changed. */
  function linksChange(): { links?: LinkRow[] } {
    const kept = links.filter( ( row ) => '' !== row.url.trim() || '' !== row.label.trim() ).map( ( row ) => ( { label: row.label.trim(), url: row.url.trim() } ) );

    return JSON.stringify( kept ) === JSON.stringify( detail?.item.links ?? [] ) ? {} : { links: kept };
  }

  /** What a pick or box already holds on the item, as recorded. */
  const recorded = ( id: string ) => detail?.records[ id ]?.value ?? '';

  /**
   * The picks and boxes that changed, each as a gate record with the answer
   * as its value.
   */
  async function saveAnswers( version: number ) {
    for ( const [ id, value ] of Object.entries( picks ) ) {
      if ( '' === value || value === recorded( id ) ) {
        continue;
      }

      await api( `/work-items/${ itemId }/gate`, { method: 'POST', body: { requirement: id, value, evidence: '', record_version: version } } );
    }

    for ( const [ id, value ] of Object.entries( boxes ) ) {
      if ( '' === value.trim() || value === recorded( id ) ) {
        continue;
      }

      await api( `/work-items/${ itemId }/gate`, { method: 'POST', body: { requirement: id, value, evidence: '', record_version: version } } );
    }
  }

  /** #574. This copy's reminder, turned into one task once asked; the panel closes on it. */
  async function convert() {
    if ( ! reminder ) {
      return;
    }

    setBusy( true );
    setNotice( '' );

    try {
      if ( '' !== await convertReminder( reminder ) ) {
        onChanged();
        onClose();
      }
    } catch ( error ) {
      setNotice( messageFor( error, 'That did not work.' ) );
    } finally {
      setBusy( false );
    }
  }

  async function save() {
    if ( ! detail ) {
      return;
    }

    setBusy( true );
    setNotice( '' );

    // #662. A reminder's copy saves the reminder, and nothing else here is
    // edited on one. Whoever is taken off it loses this copy with it.
    if ( reminder && reminderDraft ) {
      const why = reminder.can_edit ? await saveReminder( reminder, reminderDraft ) : '';

      if ( '' !== why ) {
        setNotice( why );
      } else if ( ! reminderDraft.assignees.includes( detail.item.assignees?.[ 0 ] ?? '' ) ) {
        onChanged();
        onClose();
      } else {
        await reloadReminder();
        await load( true );
        onChanged();
        setNotice( SAVED, 'ok' );
      }

      setBusy( false );

      return;
    }

    // A checklist change still on its way to the server lands first, so this
    // save quotes the version it left.
    await queue.current;

    const current = latest.current ?? detail;

    const edits = {
      ...draft,
      ...linesChange( 'checklist', checklist, current ),
      ...linesChange( 'test_steps', testSteps, current ),
      ...linksChange(),
    };

    // Only an edit is written as an edit. A save that only answered a pick
    // writes the answer and nothing else, so there is no empty edit in the
    // history and no refusal about a change nobody made.
    const edited = JSON.stringify( edits ) !== JSON.stringify( asDraft( current.item ) );

    try {
      let version = current.item.record_version;

      if ( edited ) {
        const answer = await api< { item?: { record_version?: number } } >( `/work-items/${ itemId }`, {
          method: 'PATCH',
          body: { ...edits, record_version: current.item.record_version },
        } );

        // The edit moved the task on a version; the answers go with that one.
        version = answer?.item?.record_version ?? version + 1;
      }

      await saveAnswers( version );
      await load( true );
      onChanged();
      setNotice( SAVED, 'ok' );
    } catch ( error ) {
      setNotice( refusal( error ) );
    } finally {
      setBusy( false );
    }
  }

  /**
   * A pick changing. #544: recorded the moment it is made. Two also hand
   * over: a triage outcome other than Proceed opens End it with that
   * outcome, and a duplicate found is what End it → duplicate will use.
   */
  function choose( id: string, value: string ) {
    if ( TRIAGE_OUTCOME_PICK === id && '' !== value && 'proceed' !== value ) {
      setShowing( 'end' );
      setEnding( { ...ending, outcome: value } );

      return;
    }

    if ( DUPLICATE_PICK === id && value.startsWith( 'wrk_' ) ) {
      setEnding( { ...ending, duplicate_of: value } );
    }

    setPicks( { ...picks, [ id ]: value } );

    if ( '' !== value ) {
      recordPick( id, value );
    }
  }

  /** Every row the next stages want, once each. */
  function stageRows(): Requirement[] {
    const seen = new Set< string >();
    const rows: Requirement[] = [];

    for ( const to of detail?.available ?? [] ) {
      for ( const row of detail?.readiness[ to ]?.all ?? [] ) {
        if ( ! seen.has( row.id ) ) {
          seen.add( row.id );
          rows.push( row );
        }
      }
    }

    return rows;
  }

  /**
   * The boxes to show on the task: what a next stage wants, and what was
   * answered at an earlier stage and is still worth reading.
   */
  function boxRows(): Requirement[] {
    // #391. The reviewer's boxes are not asked for while the client reviews.
    const clientRow = ( row: Requirement ) => 'REV' === row.who && CLIENT === detail?.item.reviewer_id && ! row.met;
    const wanted = stageRows().filter( ( row ) => 'box' === row.control && ( ! row.met || '' !== recorded( row.id ) ) && ! clientRow( row ) );
    const shown = new Set( wanted.map( ( row ) => row.id ) );
    const held = Object.keys( detail?.records ?? {} )
      .filter( ( id ) => ! shown.has( id ) && '' !== recorded( id ) && 'box' === rules[ id ]?.control )
      .map( ( id ) => rules[ id ] );

    return [ ...wanted, ...held ];
  }

  /**
   * Whether the signed-in person may answer a requirement that belongs to a
   * seat. Somebody with no Forge person behind them (an administrator) is
   * offered everything and the server decides.
   */
  function allowed( requirement: Requirement ): boolean {
    const me = forgeData()?.person?.id ?? '';
    const it = detail?.item;

    // #391. The client's review rows are the client's, whoever is looking.
    // #468. Before review, an administrator signs off for them.
    if ( 'REV' === requirement.who && CLIENT === it?.reviewer_id ) {
      return ! inReview( requirement ) && ( forgeData()?.canManage ?? false );
    }

    // An administrator acts for anyone (2026-09-19); the server agrees.
    if ( '' === me || ! it || ( forgeData()?.canManage ?? false ) ) {
      return true;
    }

    // #689. Where the agent holds the seat, its deliverer answers for it.
    const actsAs = ( holder: string | undefined ) => ( isAgent( holder ) ? it.deliverer_id : holder ) === me;

    switch ( requirement.who ) {
      case 'PU':
        return actsAs( it.primary_user_id );
      case 'REV':
        return actsAs( it.reviewer_id ) || it.reviewer_substitute_id === me;
      case 'DEL':
        return it.deliverer_id === me || it.deliverer_substitute_id === me;
      default:
        return true;
    }
  }

  /** Marks one gate requirement done, with the signed-in person's name on it. */
  async function complete( requirement: Requirement, value: string, evidence: string ) {
    // Read at the click, before anything else can refresh the task.
    const version = latest.current?.item.record_version;

    setBusy( true );

    try {
      await api( `/work-items/${ itemId }/gate`, {
        method: 'POST',
        // #736. The version shown, so an approval from a stale panel is refused.
        body: { requirement: requirement.id, value, evidence, record_version: version },
      } );
      await load( true );
    } catch ( error ) {
      setNotice( messageFor( error, 'That could not be recorded.' ) );
    } finally {
      setBusy( false );
    }
  }

  /**
   * Moves the task to the client picked (#390). Choosing a client confirms
   * it. Anybody in a seat who does not work on the new client is taken off,
   * and named here so nobody is surprised by an empty seat.
   */
  async function moveClient( siteId: string ) {
    if ( ! detail || '' === siteId ) {
      return;
    }

    setBusy( true );
    setNotice( '' );

    try {
      const answer = await api< { taken_off: Array< { id: string; name: string } > } >( `/work-items/${ itemId }/move-client`, {
        method: 'POST',
        body: { client_site_id: siteId, record_version: detail.item.record_version },
      } );
      setMoving( null );
      setTakenOff( answer.taken_off.map( ( person ) => person.name || 'Somebody' ) );
      await load( true );
      onChanged();
      setNotice( 'Moved to the new client.', 'ok' );
    } catch ( error ) {
      setNotice( messageFor( error, 'The task could not be moved.' ) );
    } finally {
      setBusy( false );
    }
  }

  /** Connects this item to one it waits on; written at once, not drafted. */
  async function waitOn( id: string ) {
    if ( '' === id ) {
      return;
    }

    setBusy( true );

    try {
      await api( `/work-items/${ itemId }/dependencies`, { method: 'POST', body: { depends_on_id: id } } );
      await load( true );
    } catch ( error ) {
      setNotice( messageFor( error, 'That could not be connected.' ) );
    } finally {
      setBusy( false );
    }
  }

  /** Disconnects one dependency, or all of them when the card is switched off. */
  async function stopWaiting( rows: DependencyRow[] ) {
    setBusy( true );

    try {
      for ( const row of rows ) {
        await api( `/work-items/${ itemId }/dependencies/${ row.dependency_id }`, { method: 'DELETE' } );
      }

      await load( true );
    } catch ( error ) {
      setNotice( messageFor( error, 'That could not be disconnected.' ) );
    } finally {
      setBusy( false );
    }
  }

  /** Adds dropped or chosen images, one upload each. */
  async function addImages( files: FileList | File[] ) {
    const chosen = Array.from( files ).filter( ( file ) => file.type.startsWith( 'image/' ) );

    if ( 0 === chosen.length ) {
      return;
    }

    setBusy( true );

    try {
      for ( const file of chosen ) {
        const form = new FormData();
        form.append( 'image', file, file.name );
        await api( `/work-items/${ itemId }/images`, { method: 'POST', body: form } );
      }

      await load( true );
    } catch ( error ) {
      setNotice( messageFor( error, 'That image could not be added.' ) );
    } finally {
      setBusy( false );
    }
  }

  /** Adds chosen documents, one upload each (#569). */
  async function addDocuments( files: FileList | File[] ) {
    const chosen = Array.from( files );

    if ( 0 === chosen.length ) {
      return;
    }

    if ( chosen.some( ( file ) => file.size > 15 * 1024 * 1024 ) ) {
      setNotice( 'A document can be at most 15 MB.' );
      return;
    }

    if ( chosen.length > CHECKLIST_ROWS - ( item.documents ?? [] ).length ) {
      setNotice( `A task holds at most ${ CHECKLIST_ROWS } documents.` );
      return;
    }

    setBusy( true );

    try {
      for ( const file of chosen ) {
        const form = new FormData();
        form.append( 'document', file, file.name );
        await api( `/work-items/${ itemId }/documents`, { method: 'POST', body: form } );
      }
    } catch ( error ) {
      setNotice( messageFor( error, 'That document could not be added.' ) );
    } finally {
      // Show whatever did go up, even when a later file was refused.
      await load( true );
      setBusy( false );
    }
  }

  async function removeDocument( id: number ) {
    setBusy( true );

    try {
      await api( `/work-items/${ itemId }/documents/${ id }`, { method: 'DELETE' } );
      await load( true );
    } catch ( error ) {
      setNotice( messageFor( error, 'That document could not be removed.' ) );
    } finally {
      setBusy( false );
    }
  }

  async function removeImage( id: number ) {
    setBusy( true );

    try {
      await api( `/work-items/${ itemId }/images/${ id }`, { method: 'DELETE' } );
      await load( true );
    } catch ( error ) {
      setNotice( messageFor( error, 'That image could not be removed.' ) );
    } finally {
      setBusy( false );
    }
  }

  /** One person's tick on a chore. */
  async function tickFor( who: string, done: boolean ) {
    setBusy( true );

    try {
      await api( `/work-items/${ itemId }/tick`, { method: 'POST', body: { user_id: who, done } } );
      await load( true );
      onChanged();
    } catch ( error ) {
      setNotice( messageFor( error, 'That could not be ticked.' ) );
    } finally {
      setBusy( false );
    }
  }

  async function addComment() {
    if ( '' === comment.body.trim() && '' === comment.url.trim() ) {
      return;
    }

    setBusy( true );

    try {
      await api( `/work-items/${ itemId }/comments`, {
        method: 'POST',
        body: {
          body: comment.body,
          url: comment.url,
          kind: kindOf( comment ),
          visibility: comment.visibility,
        },
      } );
      setComment( { body: '', url: '', visibility: comment.visibility, asking: false } );
      await load( true );
    } catch ( error ) {
      setNotice( messageFor( error, 'That comment could not be saved.' ) );
    } finally {
      setBusy( false );
    }
  }

  const item = detail?.item;
  const blocked = 'blocked' === item?.stage;

  // A recurring chore moves by its ticks (2026-09-18): no gate to read, no
  // stage to choose. Up Next until everyone has done it, then Completed.
  const chore = 0 < ( item?.assignees?.length ?? 0 );
  // Who the Done button ticks for: you, if it is yours and not done; else, for
  // an administrator, the first person on it who has not.
  const undone = ( item?.assignees ?? [] ).filter( ( who ) => undefined === ( item?.ticks ?? {} )[ who ] );
  const myId = forgeData()?.person?.id ?? '';
  const choreTicker = undone.includes( myId ) ? myId : forgeData()?.canManage ? undone[ 0 ] ?? '' : '';
  const ended = undefined !== item && '' !== item.terminal_outcome && 'deferred' !== item.terminal_outcome;
  // A project or release is archived from its own page, not from here (#590).
  const archivable = Boolean( detail?.can_archive ) && ! [ 'project', 'milestone' ].includes( item?.level ?? '' );
  // #391. In review with the client: only the client, or an admin for them, decides.
  const clientReviewing = undefined !== item && CLIENT === item.reviewer_id && 'in-review' === item.stage && ! ended;
  const lines = detail ? historyLines( detail.history, label ) : [];
  // The latest move into Released.
  const releasedAt = ( detail?.history ?? [] )
    .filter( ( event ) => 'released' === event.to_stage )
    .reduce( ( latest, event ) => Math.max( latest, event.occurred_at ), 0 );
  // #420. Who it waits on, read-only, while it still has somewhere to go.
  const names: Record< string, string > = { ...Object.fromEntries( staffList.map( ( person ) => [ person.id, person.display_name ] ) ), ...detail?.seat_names };
  const clientSite = ( sites ?? [] ).find( ( site ) => site.id === item?.client_site_id && ! site.studio && '' !== ( site.url ?? '' ) );
  let waitingFor: string | null = null;
  if ( item && ! ended && chore ) {
    // #462. A recurring task waits on whoever on it has not done it yet.
    waitingFor = 'released' === item.stage || 0 === undone.length ? null : undone.map( ( id ) => names[ id ] ?? 'Somebody' ).join( ', ' );
  } else if ( item && ! ended ) {
    waitingFor = waitingOn( item, names );
  }

  /*
   * The stages work passes through, in order, with Blocked left out — it is an
   * exception state rather than a step, so an item sitting in it is measured
   * from the stage it came out of.
   */
  const order = stages.filter( ( stage ) => 'exception' !== stage.kind ).map( ( stage ) => stage.id );
  const standing = ( blocked ? item?.prior_stage : item?.stage ) ?? '';

  /** Whether the item has got as far as a given stage. */
  const reached = ( stage: string ) =>
    -1 !== order.indexOf( standing ) && order.indexOf( standing ) >= order.indexOf( stage );

  /** Whether a field is still waiting to be filled in, as its own rules count empty. */
  const blank = ( field: string ) => {
    const value = draft[ field ] ?? '';

    if ( 'commercial_class' === field ) {
      // The column's default means nobody has classified it, which is the
      // opposite of an answer — Gates counts it as empty and so does this.
      return '' === value || 'unclassified' === value;
    }

    if ( 'test_description' === field ) {
      return '' === value.replace( /<[^>]+>/g, '' ).trim();
    }

    return '' === value;
  };

  /**
   * The stage a field is holding up, if it is holding one up now.
   *
   * Only once the item has reached the stage that wants it. Warning somebody at
   * Triage that Up Next will want three seats and two dates would put a marker
   * on almost every field of a brand-new item, and a screen where everything is
   * flagged flags nothing.
   */
  const holdingUp = ( field: string ) => {
    const by = NEEDED_FROM[ field ] ?? '';

    return '' !== by && blank( field ) && reached( by ) ? label( by ) : '';
  };

  /**
   * Takes the person to a field's control (2026-09-19): a before-row says
   * what is missing, and this unfolds the section holding it and lands on
   * it, so nobody has to know which card the answer lives on.
   */
  const reveal = ( field: string ) => {
    const section = DATES.some( ( date ) => date.field === field )
      ? 'dates'
      : ( ASSIGNMENT as readonly string[] ).includes( field )
      ? 'assign'
      : [ 'test_description', 'test_steps' ].includes( field )
        ? 'testing'
        : 'comment-url' === field ? 'evidence' : 'task';

    setFolded( { ...folded, [ section ]: false } );
    window.setTimeout( () => {
      const target = document.getElementById( `bwx-${ field }` );
      target?.scrollIntoView( { block: 'center', behavior: 'smooth' } );
      ( target as HTMLElement | null )?.focus?.( { preventScroll: true } );
    }, 50 );
  };

  /** A section's head: its name, and the fold. */
  const head = ( id: string, title: ReactNode ) => (
    <button
      type="button"
      className="bwx-eyebrow bwx-section-head"
      aria-expanded={ ! isFolded( id ) }
      data-testid={ `bwx-section-${ id }` }
      onClick={ () => fold( id ) }
    >
      <span className="bwx-section-caret" aria-hidden="true" />
      { title }
    </button>
  );

  /** A field's label, plus the stage it is holding up. */
  const naming = ( field: string, name: string ) => (
    <label htmlFor={ `bwx-${ field }` }>
      { name }
      { '' !== holdingUp( field ) && (
        <span className="bwx-needed" data-testid="bwx-needed" data-field={ field }>
          { `(needed to leave ${ holdingUp( field ) })` }
        </span>
      ) }
    </label>
  );

  /**
   * One seat's picker, with the people who could sit in it (#393). Somebody
   * already in the seat who no longer reaches the client stays in the list,
   * flagged, so the picker shows who is there and why a save is refused.
   */
  const pick = ( field: string, name: string ) => {
    // #689. The agent can sit in any seat but this one.
    const offered = 'deliverer_id' === field ? withoutAgents( siteStaff ?? [] ) : siteStaff ?? [];
    const current = draft[ field ] ?? '';
    // #391. The client can review, at any stage (#468).
    const reviewing = 'reviewer_id' === field;
    const stale = '' !== current && CLIENT !== current && null !== siteStaff && ! offered.some( ( person ) => person.id === current );
    // The item carries the name behind each seat, so somebody deactivated
    // since is still named rather than left anonymous.
    const who = detail?.seat_names?.[ current ]
      ?? staffList.find( ( person ) => person.id === current )?.display_name
      ?? 'Somebody';

    return (
      <div className="bwx-field">
        { naming( field, name ) }
        <select
          id={ `bwx-${ field }` }
          className="bwx-select"
          value={ current }
          onChange={ ( event ) =>
            // #544. Saved as soon as it is picked, with what goes with it.
            saveDraft( {
              [ field ]: event.target.value,
              // The client's review takes nobody's hours.
              ...( reviewing && CLIENT === event.target.value ? { hours_review: '' } : {} ),
              // No design required is no design time (#421).
              // and no Design by (#513).
              ...( 'designer_id' === field && '' === event.target.value ? { hours_designer: '0', design_target: '' } : {} ),
            } )
          }
        >
          <option value="">{ 'designer_id' === field ? 'No design required' : 'Nobody yet' }</option>
          { reviewing && (
            <option value={ CLIENT } data-testid="bwx-reviewer-client">
              The client
            </option>
          ) }
          { stale && (
            <option value={ current } data-testid="bwx-seat-no-access">
              { `${ who } (no access to this client)` }
            </option>
          ) }
          { offered.map( ( person ) => (
            <option key={ person.id } value={ person.id }>
              { person.display_name }
            </option>
          ) ) }
        </select>
        { fieldError( field ) }
      </div>
    );
  };

  /**
   * The task's client (#390). A new idea shows it in a box with Confirm and
   * Change, because triage waits for it. Once confirmed it is a quiet line
   * that can still be changed until work starts; from In Development on the
   * hours are counted against it, and it is only shown.
   */
  const clientBox = () => {
    if ( ! item ) {
      return null;
    }

    const here = ( sites ?? [] ).find( ( site ) => site.id === item.client_site_id );
    // Until the list arrives it says so; if it never does, or the site is
    // not on it, a plain label rather than a wait that never ends.
    const named = here
      ? ( '' === here.client_name ? here.name : `${ here.client_name } · ${ here.name }` )
      : null === sites ? 'Loading…' : item.client_name || item.site_name || 'Not available';
    const unconfirmed = 'future-idea' === item.stage && ! item.client_confirmed_at;
    const changeable = ! reached( 'in-development' ) && ! ended;
    const elsewhere = ( sites ?? [] ).filter( ( site ) => site.id !== item.client_site_id && 'active' === site.status );

    const picker = null !== moving && (
      <div className="bwx-client-move">
        <div className="bwx-field">
          <label htmlFor="bwx-client-site">Move to</label>
          <select
            id="bwx-client-site"
            className="bwx-select"
            data-testid="bwx-client-site"
            value={ moving }
            onChange={ ( event ) => setMoving( event.target.value ) }
          >
            <option value="">Choose a client</option>
            { elsewhere.map( ( site ) => (
              <option key={ site.id } value={ site.id }>
                { '' === site.client_name ? site.name : `${ site.client_name } · ${ site.name }` }
              </option>
            ) ) }
          </select>
        </div>
        <div className="bwx-moves">
          <button
            type="button"
            className="bwx-button"
            data-testid="bwx-client-save"
            disabled={ busy || '' === moving }
            onClick={ () => void moveClient( moving ) }
          >
            Save
          </button>
          <button type="button" className="bwx-button" data-variant="quiet" onClick={ () => setMoving( null ) }>
            Cancel
          </button>
        </div>
      </div>
    );

    const gone = 0 < takenOff.length && (
      <p className="bwx-client-taken-off" data-testid="bwx-client-taken-off">
        { `Taken off: ${ takenOff.join( ', ' ) } — they don't work on this client.` }
      </p>
    );

    if ( unconfirmed ) {
      return (
        <div className="bwx-client-confirm" id="bwx-client_confirmed_at" data-testid="bwx-client-confirm" tabIndex={ -1 }>
          <p className="bwx-client-confirm-text">
            Client: <strong>{ named }</strong>
          </p>
          <p className="bwx-client-confirm-hint">Confirm this is the right client, or change it, before triage.</p>
          <div className="bwx-moves">
            <button
              type="button"
              className="bwx-button"
              disabled={ busy }
              onClick={ () => {
                setTakenOff( [] );
                void act( '/confirm-client', {}, 'Client confirmed.' );
              } }
            >
              Confirm
            </button>
            <button
              type="button"
              className="bwx-button"
              data-variant="quiet"
              disabled={ busy }
              onClick={ () => {
                setTakenOff( [] );
                setMoving( '' );
              } }
            >
              Change
            </button>
          </div>
          { picker }
          { gone }
        </div>
      );
    }

    return (
      <div className="bwx-client-line" data-testid="bwx-client-line">
        <p className="bwx-client-line-text">
          Client: <strong>{ named }</strong>
          { changeable && null === moving && (
            <>
              { ' · ' }
              <button
                type="button"
                className="bwx-button"
                data-variant="quiet"
                disabled={ busy }
                onClick={ () => {
                  setTakenOff( [] );
                  setMoving( '' );
                } }
              >
                Change
              </button>
            </>
          ) }
        </p>
        { changeable && picker }
        { gone }
      </div>
    );
  };

  /**
   * The earliest a date may be: the latest of the dates before it that are
   * set. The server refuses dates out of order; this stops the picker
   * offering them.
   */
  /** The latest of the dates before this one in the order, where any is set. */
  const latestBefore = ( field: string ): ( typeof DATES )[ number ] | null => {
    const before = DATES.slice( 0, DATES.findIndex( ( date ) => date.field === field ) );
    const set = before.filter( ( date ) => '' !== ( draft[ date.field ] ?? '' ) );

    return 0 < set.length ? set.sort( ( a, b ) => ( draft[ a.field ] ?? '' ).localeCompare( draft[ b.field ] ?? '' ) ).at( -1 ) ?? null : null;
  };

  const earliestFor = ( field: string ): string | undefined => {
    const latest = latestBefore( field );

    return null === latest ? undefined : draft[ latest.field ];
  };

  /**
   * #522. A date that has fallen behind the one before it — moving an earlier
   * date past a later one — is said so on the spot, not only on Save.
   */
  const outOfOrder = ( field: string ): string => {
    const own = draft[ field ] ?? '';
    const latest = latestBefore( field );

    if ( '' === own || null === latest || own >= ( draft[ latest.field ] ?? '' ) ) {
      return '';
    }

    return `${ DATES.find( ( date ) => date.field === field )?.label ?? field } cannot be before ${ latest.label.toLowerCase() }.`;
  };

  /**
   * #567. Every date on show, saved in one write once focus has left the
   * dates — and only when they are in order. Out of order they stay as
   * typed, flagged, for the person to finish; Save changes would be refused
   * the same way.
   */
  const saveDates = () => {
    const dates = shownDates( draft );

    if ( ! datesInOrder( dates ) ) {
      return;
    }

    pendingDates.current = null;
    saveNow( dates );
  };

  return (
    <div
      className="bwx-panel-scrim"
      onClick={ ( event ) => {
        if ( event.target === event.currentTarget ) {
          onClose();
        }
      } }
    >
      <aside
        className="bwx-panel bwx-panel--framed"
        role="dialog"
        aria-modal="true"
        aria-label="Work item"
        data-testid="bwx-panel"
        onKeyDown={ ( event ) => 'Escape' === event.key && onClose() }
      >
        <header className="bwx-panel-head">
          <div style={ { flex: 1, minWidth: 0 } }>
            <h2 className="bwx-panel-title">{ item?.title ?? '' }</h2>
            <div className="bwx-panel-marks">
              <p className="fk-chip bwx-panel-stage" data-phase={ item ? phaseOf( item.stage ) : undefined } data-testid="bwx-panel-stage">
                <span className="fk-dot" aria-hidden="true" />
                { item ? label( item.stage ) : 'Loading' }
                { ended && ` · ${ item.terminal_label }` }
                { item?.archived && ' · archived' }
              </p>
              { item && (
                <span className="bwx-mono bwx-panel-meta">
                  { item.id.replace( 'wrk_', '' ).slice( 0, 8 ) }
                  { item.planned_due && ` · due ${ item.planned_due }` }
                  { 0 < item.blocked_elapsed && ` · blocked ${ forHowLong( item.blocked_elapsed ) }` }
                </span>
              ) }
              { /* When it went, from the move itself: nobody types it in (#418). */ }
              { 'released' === item?.stage && releasedAt && (
                <span className="bwx-mono bwx-panel-meta" data-testid="bwx-panel-released">
                  released { new Date( releasedAt * 1000 ).toLocaleString( 'en-GB', { day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' } ) }
                </span>
              ) }
              { null !== waitingFor && (
                <span className="bwx-panel-waiting" data-testid="bwx-panel-waiting">
                  Waiting on <strong>{ waitingFor }</strong>
                </span>
              ) }
            </div>
          </div>
          { item && <CopyLink itemId={ item.id } /> }
          { /* #671. The link to send the client, when the task is on a client's site. */ }
          { item && clientSite && <CopyLink itemId={ item.id } clientSiteUrl={ clientSite.url } /> }
          <button
            type="button"
            className="bwx-icon-button"
            ref={ closer }
            onClick={ onClose }
            aria-label="Close"
          >
            ✕
          </button>
        </header>

        <div className="bwx-panel-body">

        { 'loading' === loadState && <Screen state="loading" testId="bwx-panel-state" /> }

        { 'denied' === loadState && (
          <Screen
            state="denied"
            testId="bwx-panel-state"
            detail="This work belongs to a client you do not have access to. Ask for a membership on it, or open something on a site you work with."
          />
        ) }

        { 'error' === loadState && (
          <Screen
            state="error"
            testId="bwx-panel-state"
            detail={ notice }
            action={
              <button type="button" className="bwx-button" onClick={ () => void load() }>
                Try again
              </button>
            }
          />
        ) }

        { '' !== notice && 'ready' === loadState && (
          <Notice
            said={ banner }
            testId="bwx-panel-notice"
            stays={ SAVED === notice }
            onClose={ () => {
              setSaid( NOTHING_SAID );
              setUnmet( [] );
              setChecks( [] );
            } }
          />
        ) }

        { 0 < unmet.length && (
          <div>
            <p className="bwx-eyebrow">Still needed</p>
            <ul className="bwx-unmet" data-testid="bwx-unmet">
              { unmet.map( ( requirement ) => (
                <li key={ requirement.id } data-requirement={ requirement.id }>
                  <span className="bwx-unmet-label">{ requirement.label }</span>
                  <span className="bwx-unmet-how">{ requirement.satisfied_by }</span>
                  { 0 < ( requirement.over?.length ?? 0 ) && (
                    <ul className="bwx-over" data-testid="bwx-over">
                      { requirement.over?.map( ( person ) => (
                        <li key={ `${ person.user_id }-${ person.week_from }` } data-user={ person.user_id }>
                          <span className="bwx-over-who">{ person.display_name }</span>
                          <span className="bwx-over-when">week of { weekOf( person.week_from ) }</span>
                          <span className="bwx-mono bwx-over-much">
                            { hours( person.committed ) } of { hours( person.available ) } hours
                          </span>
                        </li>
                      ) ) }
                    </ul>
                  ) }
                  { requirement.hours && ! requirement.hours.sufficient && (
                    <p className="bwx-short" data-testid="bwx-short" data-because={ requirement.hours.because }>
                      { 'no_package' === requirement.hours.because
                        ? 'This site cannot draw on support hours yet.'
                        : `${ hours( requirement.hours.shortfall ) } hours short of the ${ hours(
                            requirement.hours.needed
                          ) } this work needs.` }
                    </p>
                  ) }
                </li>
              ) ) }
            </ul>
            { checks.map( ( check ) => (
              <p className="bwx-check" key={ check.id } data-testid="bwx-check" data-result={ check.result }>
                <span>{ check.label }</span>
                <span className="bwx-mono">{ check.result }</span>
              </p>
            ) ) }

            { /*
                CAP-4: over-booking somebody does not block, it costs a reason.
                Shown only where there is an over-allocation to explain and the
                person may explain it — being offered a way through and then
                refused is worse than never being offered one.
             */ }
            { overBooked && detail?.can_override && (
              <div className="bwx-overrun" data-testid="bwx-overrun">
                <div className="bwx-field">
                  <label htmlFor="bwx-overrun-reason">Why this week will take it</label>
                  <input
                    id="bwx-overrun-reason"
                    className="bwx-input"
                    data-testid="bwx-overrun-reason"
                    value={ overrun.reason }
                    onChange={ ( event ) => setOverrun( { ...overrun, reason: event.target.value } ) }
                  />
                </div>
                <button
                  type="button"
                  className="bwx-button"
                  data-testid="bwx-overrun-go"
                  disabled={ busy || '' === overrun.reason.trim() }
                  onClick={ () =>
                    void act(
                      '/transition',
                      { to: overrun.to, capacity_reason: overrun.reason.trim() },
                      `Moved to ${ label( overrun.to ) }, over-booked on purpose.`
                    )
                  }
                >
                  Go ahead anyway
                </button>
              </div>
            ) }
          </div>
        ) }

        { detail && item && (
          <>
            { staff && clientBox() }

            { /* #562. Where it sits, saved as soon as it is picked (#544). */ }
            { staff && (
              <SitsUnder item={ item } siteItems={ siteItems } save={ saveParent } />
            ) }

            { blocked && (
              <div>
                <p className="bwx-eyebrow">Blocked</p>
                <Inline state="empty" testId="bwx-blocked-note">
                  Waiting since it left { label( item.prior_stage ) }. It goes back there and
                  nowhere else.
                </Inline>
                <div className="bwx-field">
                  <label htmlFor="bwx-resolution">How was it resolved</label>
                  <input
                    id="bwx-resolution"
                    className="bwx-input"
                    data-testid="bwx-resolution"
                    value={ resolution }
                    onChange={ ( event ) => setResolution( event.target.value ) }
                  />
                </div>
                <div className="bwx-moves bwx-form-foot">
                  <button
                    type="button"
                    className="bwx-button"
                    data-testid="bwx-unblock"
                    disabled={ busy }
                    onClick={ () =>
                      void act( '/unblock', { resolution }, `Back in ${ label( item.prior_stage ) }.` )
                    }
                  >
                    Unblock
                  </button>
                </div>
              </div>
            ) }

            { ended && (
              <Inline state="empty" testId="bwx-ended-note">
                This work ended as { item.terminal_label.toLowerCase() }. It stays in the reports and
                does not move again.
              </Inline>
            ) }

            { ! blocked && ! ended && ! chore && detail.available.map( ( to ) => (
              <GateList
                key={ to }
                heading={ `Before ${ label( to ) }` }
                readiness={ detail.readiness[ to ] }
                records={ detail.records }
                busy={ busy }
                onComplete={ complete }
                picks={ picks }
                onPick={ choose }
                items={ siteItems }
                people={ staffList }
                allowed={ allowed }
                onReveal={ reveal }
                clientReviews={ CLIENT === item.reviewer_id }
              />
            ) ) }

            { /* #610. A reminder's copy, for anyone who cannot change it: whose it is. */ }
            { reminder && <ReminderNote reminder={ reminder } /> }

            { /*
                One place for everything that moves the work (2026-09-19):
                forward on the right, the other directions on the left. Each
                button appears only when it applies.
             */ }
            { ( ! ended || archivable ) && (
              <div className="bwx-actions" data-testid="bwx-actions" data-collapsed={ isFolded( 'actions' ) ? 'true' : 'false' }>
                { head( 'actions', 'Actions' ) }
                <div className="bwx-action-row">
                <div className="bwx-moves bwx-toggles bwx-action-left">
                  { ! ended && ! blocked && 0 < detail.returns.length && (
                    <button
                      type="button"
                      className="bwx-button bwx-toggle"
                      data-tone="return"
                      data-testid="bwx-show-return"
                      aria-pressed={ 'return' === showing }
                      onClick={ () => setShowing( 'return' === showing ? '' : 'return' ) }
                    >
                      <span aria-hidden="true">←</span> Send back
                    </button>
                  ) }
                  { ! ended && ! blocked && (
                    <button
                      type="button"
                      className="bwx-button bwx-toggle"
                      data-tone="block"
                      data-testid="bwx-show-block"
                      aria-pressed={ 'block' === showing }
                      onClick={ () => setShowing( 'block' === showing ? '' : 'block' ) }
                    >
                      <span aria-hidden="true">⏸</span> Block
                    </button>
                  ) }
                  { ! ended && 0 < detail.outcomes.length && (
                    <button
                      type="button"
                      className="bwx-button bwx-toggle"
                      data-tone="end"
                      data-testid="bwx-show-end"
                      aria-pressed={ 'end' === showing }
                      onClick={ () => setShowing( 'end' === showing ? '' : 'end' ) }
                    >
                      End it <span aria-hidden="true">→</span>
                    </button>
                  ) }
                  { clientReviewing && detail.can_override && (
                    <>
                      <button
                        type="button"
                        className="bwx-button"
                        data-testid="bwx-client-approved"
                        disabled={ busy }
                        onClick={ () => void act( '/client-review', { decision: 'approve' }, 'Recorded: the client approved it.' ) }
                      >
                        Client approved (recorded for them)
                      </button>
                      <button
                        type="button"
                        className="bwx-button bwx-toggle"
                        data-tone="return"
                        data-testid="bwx-show-client-back"
                        aria-pressed={ 'client-back' === showing }
                        onClick={ () => setShowing( 'client-back' === showing ? '' : 'client-back' ) }
                      >
                        Client sent it back
                      </button>
                    </>
                  ) }
                  { archivable && (
                    <button
                      type="button"
                      className="bwx-button"
                      data-variant="quiet"
                      data-testid="bwx-archive"
                      disabled={ busy }
                      onClick={ () => void act( '/archive', {}, 'Archived. It stays in the reports.' ) }
                    >
                      Archive
                    </button>
                  ) }
                </div>
                { /*
                    A recurring task is done with one press (2026-09-24): each
                    person has their own copy, so there is no list of people
                    to tick. Yours if you are on it; an administrator may mark
                    it done for whoever is.
                 */ }
                { ! blocked && ! ended && chore && '' !== choreTicker && (
                  <div className="bwx-moves bwx-action-right">
                    <button
                      type="button"
                      className="bwx-button bwx-move"
                      data-testid="bwx-chore-done"
                      disabled={ busy }
                      onClick={ () => void tickFor( choreTicker, true ) }
                    >
                      Done <span aria-hidden="true">→</span>
                    </button>
                  </div>
                ) }
                { ! blocked && ! ended && ! chore && (
                  <div className="bwx-moves bwx-action-right">
                    { clientReviewing && (
                      <Inline state="empty" testId="bwx-client-reviewing">Waiting on the client to review.</Inline>
                    ) }
                    { detail.available.filter( ( to ) => ! ( clientReviewing && 'completed' === to ) ).map( ( to ) => (
                      <button
                        key={ to }
                        type="button"
                        className="bwx-button bwx-move"
                        data-testid="bwx-move"
                        data-to={ to }
                        data-ready={ 0 === ( detail.readiness[ to ]?.unmet.length ?? 0 ) ? 'true' : 'false' }
                        disabled={ busy }
                        style={
                          { borderColor: `var(--phase-${ phaseOf( to ) })` } as React.CSSProperties
                        }
                        onClick={ () => void act( '/transition', { to }, `Moved to ${ label( to ) }.` ) }
                      >
                        { label( to ) } <span aria-hidden="true">→</span>
                        { 0 < ( detail.readiness[ to ]?.unmet.length ?? 0 ) && (
                          <span className="bwx-mono"> · { detail.readiness[ to ].unmet.length } to do</span>
                        ) }
                      </button>
                    ) ) }
                    { 0 === detail.available.length && (
                      <Inline state="empty">This is the end of the road.</Inline>
                    ) }
                  </div>
                ) }
                </div>

            { 'client-back' === showing && (
              <div className="bwx-actions-form" data-testid="bwx-client-back">
                <div className="bwx-field">
                  <label htmlFor="bwx-client-note">What the client wants changed</label>
                  <textarea
                    id="bwx-client-note"
                    className="bwx-textarea"
                    data-testid="bwx-client-note"
                    value={ clientNote }
                    onChange={ ( event ) => setClientNote( event.target.value ) }
                  />
                </div>
                <div className="bwx-moves bwx-form-foot">
                  <button
                    type="button"
                    className="bwx-button"
                    data-testid="bwx-client-send-back"
                    disabled={ busy || '' === clientNote.trim() }
                    onClick={ () =>
                      void act( '/client-review', { decision: 'send_back', note: clientNote }, 'Recorded: the client sent it back.' )
                    }
                  >
                    Send back for the client
                  </button>
                </div>
              </div>
            ) }

            { 'return' === showing && (
              <div className="bwx-actions-form" data-testid="bwx-return">
                <div className="bwx-field">
                  <label htmlFor="bwx-return-to">Back to</label>
                  <select
                    id="bwx-return-to"
                    className="bwx-select"
                    value={ back.to }
                    onChange={ ( event ) => setBack( { ...back, to: event.target.value } ) }
                  >
                    <option value="">Choose a stage</option>
                    { detail.returns.map( ( stage ) => (
                      <option key={ stage } value={ stage }>
                        { label( stage ) }
                      </option>
                    ) ) }
                  </select>
                </div>
                { /* #549. One box: the feedback is the reason, and the review feedback, and what the history shows. */ }
                <div className="bwx-field">
                  <label htmlFor="bwx-return-feedback">Feedback</label>
                  <textarea
                    id="bwx-return-feedback"
                    className="bwx-textarea"
                    data-testid="bwx-return-feedback"
                    value={ back.feedback }
                    onChange={ ( event ) => setBack( { ...back, feedback: event.target.value, reason: event.target.value } ) }
                  />
                </div>
                <div className="bwx-moves bwx-form-foot">
                  <button
                    type="button"
                    className="bwx-button"
                    data-testid="bwx-return"
                    disabled={ busy || '' === back.to || '' === back.feedback.trim() }
                    onClick={ () => void act( '/return', back, `Sent back to ${ label( back.to ) }.` ) }
                  >
                    Send back
                  </button>
                </div>
              </div>
            ) }

            { 'block' === showing && (
              <div className="bwx-actions-form" data-testid="bwx-block">
                { /*
                    The Block form picks (2026-09-18): the blocker and what it
                    waits on are one of the site's items or something else in
                    words; the owner is one of our people or the client. The
                    server stores the label either way. The owner comes first and
                    is the only answer needed; there is no next action
                    (2026-09-24).
                 */ }
                <div className="bwx-field">
                  <label htmlFor="bwx-blocker-owner">Who owns the blocker</label>
                  <select
                    id="bwx-blocker-owner"
                    className="bwx-select"
                    data-testid="bwx-blocker-owner"
                    required
                    value={ blocker.owner ?? '' }
                    onChange={ ( event ) => setBlocker( { ...blocker, owner: event.target.value } ) }
                  >
                    <option value="">Choose</option>
                    <option value="client">The client</option>
                    { withoutAgents( staffList ).map( ( person ) => (
                      <option key={ person.id } value={ person.id }>
                        { person.display_name }
                      </option>
                    ) ) }
                  </select>
                </div>
                { [
                  { field: 'reason', name: 'What is blocking it' },
                  { field: 'dependency', name: 'What it is waiting on' },
                ].map( ( { field, name } ) => (
                  <div className="bwx-field" key={ field }>
                    <label htmlFor={ `bwx-blocker-${ field }` }>{ name } (optional)</label>
                    <select
                      id={ `bwx-blocker-${ field }` }
                      className="bwx-select"
                      data-testid={ `bwx-blocker-${ field }` }
                      value={ blocker[ field ] ?? '' }
                      onChange={ ( event ) => setBlocker( { ...blocker, [ field ]: event.target.value } ) }
                    >
                      <option value="">Choose</option>
                      <option value="other">Something else</option>
                      { siteItems.map( ( one ) => (
                        <option key={ one.id } value={ one.id }>
                          { one.title }
                        </option>
                      ) ) }
                    </select>
                    { 'other' === blocker[ field ] && (
                      <input
                        className="bwx-input"
                        data-testid={ `bwx-blocker-${ field }-text` }
                        aria-label={ `${ name } — what` }
                        placeholder="Say what"
                        value={ blocker[ `${ field }_text` ] ?? '' }
                        onChange={ ( event ) => setBlocker( { ...blocker, [ `${ field }_text` ]: event.target.value } ) }
                      />
                    ) }
                  </div>
                ) ) }
                <div className="bwx-field">
                  <label htmlFor="bwx-blocker-target_date">Target resolution date (optional)</label>
                  <input
                    id="bwx-blocker-target_date"
                    className="bwx-input"
                    data-testid="bwx-blocker-target_date"
                    type="date"
                    value={ blocker.target_date ?? '' }
                    onChange={ ( event ) => setBlocker( { ...blocker, target_date: event.target.value } ) }
                  />
                </div>
                <div className="bwx-moves bwx-form-foot">
                  <button
                    type="button"
                    className="bwx-button"
                    data-testid="bwx-block"
                    disabled={ busy || '' === ( blocker.owner ?? '' ) }
                    onClick={ () =>
                      void act(
                        '/block',
                        {
                          reason: 'other' === blocker.reason ? blocker.reason_text ?? '' : blocker.reason ?? '',
                          owner: blocker.owner ?? '',
                          dependency: 'other' === blocker.dependency ? blocker.dependency_text ?? '' : blocker.dependency ?? '',
                          target_date: blocker.target_date ?? '',
                        },
                        'Blocked. Its place is kept.'
                      )
                    }
                  >
                    Block it
                  </button>
                </div>
              </div>
            ) }

            { 'end' === showing && (
              <div className="bwx-actions-form" data-testid="bwx-end">
                <div className="bwx-field">
                  <label htmlFor="bwx-outcome">Outcome</label>
                  <select
                    id="bwx-outcome"
                    className="bwx-select"
                    value={ ending.outcome }
                    onChange={ ( event ) => setEnding( { ...ending, outcome: event.target.value } ) }
                  >
                    <option value="">Choose an outcome</option>
                    { detail.outcomes.map( ( outcome ) => (
                      <option key={ outcome } value={ outcome }>
                        { OUTCOME_LABEL[ outcome ] ?? outcome }
                      </option>
                    ) ) }
                  </select>
                </div>
                { 'duplicate' === ending.outcome ? (
                  <div className="bwx-field">
                    <label htmlFor="bwx-duplicate">Which item survives</label>
                    <select
                      id="bwx-duplicate"
                      className="bwx-select"
                      data-testid="bwx-duplicate"
                      value={ ending.duplicate_of }
                      onChange={ ( event ) =>
                        setEnding( { ...ending, duplicate_of: event.target.value } )
                      }
                    >
                      <option value="">Choose the item</option>
                      { siteItems.map( ( one ) => (
                        <option key={ one.id } value={ one.id }>
                          { one.title }
                        </option>
                      ) ) }
                    </select>
                  </div>
                ) : (
                  <div className="bwx-field">
                    <label htmlFor="bwx-end-reason">Why</label>
                    <input
                      id="bwx-end-reason"
                      className="bwx-input"
                      data-testid="bwx-end-reason"
                      value={ ending.reason }
                      onChange={ ( event ) => setEnding( { ...ending, reason: event.target.value } ) }
                    />
                  </div>
                ) }
                { 'deferred' === ending.outcome && (
                  <Inline state="empty">
                    Deferring puts this back to Future Idea. It stays open, and stays in the
                    reports as deferred.
                  </Inline>
                ) }
                <div className="bwx-moves bwx-form-foot">
                  <button
                    type="button"
                    className="bwx-button"
                    data-testid="bwx-end"
                    disabled={ busy || '' === ending.outcome }
                    onClick={ () => void act( '/outcome', ending, 'Recorded.' ) }
                  >
                    Record it
                  </button>
                </div>
              </div>
            ) }
              </div>
            ) }

            <div className="bwx-task" data-testid="bwx-task" data-collapsed={ isFolded( 'task' ) ? 'true' : 'false' }>
            { head( 'task', 'Task' ) }
            { reminder && reminderDraft && (
              <ReminderFields draft={ reminderDraft } onChange={ setReminderDraft } people={ staffList } readOnly={ ! reminder.can_edit } />
            ) }
            { ! reminder && EDITABLE.map( ( { field, label: name, lines } ) => (
              <div className="bwx-field" key={ field }>
                <label htmlFor={ `bwx-${ field }` }>{ name }</label>
                { 1 === lines ? (
                  <input
                    id={ `bwx-${ field }` }
                    className="bwx-input"
                    value={ draft[ field ] ?? '' }
                    onChange={ ( event ) => setDraft( { ...draft, [ field ]: event.target.value } ) }
                  />
                ) : (
                  <RichText
                    id={ `bwx-${ field }` }
                    testId={ `bwx-${ field }` }
                    label={ name }
                    value={ draft[ field ] ?? '' }
                    onChange={ ( html ) => setDraft( { ...draft, [ field ]: html } ) }
                  />
                ) }
              </div>
            ) ) }

            { /*
                The checklist: up to ten one-line items, saved as soon as they
                change (#451), unlike the rest. Enter on a line starts the next; the
                count says how many of the ten are used.
             */ }
            { ! reminder && <LineList name="Checklist" testId="bwx-checklist" rows={ checklist } onChange={ setChecklist } onCommit={ saveChecklist } /> }

            { /*
                The definition boxes, once the item has got as far as the
                stage that wants them or when they hold something already.
             */ }
            { DEFINITION_BOXES.filter( ( box ) => ( ! chore && reached( box.shown ) ) || '' !== ( draft[ box.field ] ?? '' ) ).map( ( { field, label: name, lines } ) => (
              <div className="bwx-field" key={ field }>
                { naming( field, name ) }
                { 1 === lines ? (
                  <input
                    id={ `bwx-${ field }` }
                    className="bwx-input"
                    data-testid={ `bwx-${ field }` }
                    type="url"
                    placeholder="https://"
                    value={ draft[ field ] ?? '' }
                    onChange={ ( event ) => setDraft( { ...draft, [ field ]: event.target.value } ) }
                  />
                ) : (
                  <textarea
                    id={ `bwx-${ field }` }
                    className="bwx-textarea"
                    data-testid={ `bwx-${ field }` }
                    value={ draft[ field ] ?? '' }
                    onChange={ ( event ) => setDraft( { ...draft, [ field ]: event.target.value } ) }
                  />
                ) }
              </div>
            ) ) }

            { /*
                The stage boxes (2026-09-18): every before-item that wants
                words, a number or a date, shown only while a next stage asks
                for it or once it holds an answer. Saved with Save changes as
                a gate record, so who answered and when is kept.
             */ }
            { ! chore && boxRows().map( ( row ) => (
              <StageBox
                key={ row.id }
                row={ row }
                value={ boxes[ row.id ] ?? recorded( row.id ) }
                allowed={ allowed( row ) }
                onChange={ ( value ) => setBoxes( { ...boxes, [ row.id ]: value } ) }
              />
            ) ) }
            </div>

            { /*
                Attachments (#570), a section of its own: documents, links and
                images (2026-09-19), from the documentation period
                on. Both optional: a link is a label and an address, saved
                with everything else; an image goes up as soon as it is
                dropped, because a file is not a draft.
             */ }
            { staff && ! chore && ( reached( 'documentation-period' ) || 0 < links.length || 0 < item.images.length || 0 < ( item.documents ?? [] ).length ) && (
              <div className="bwx-attachments" data-testid="bwx-attachments" data-collapsed={ isFolded( 'attachments' ) ? 'true' : 'false' }>
                { head( 'attachments', 'Attachments' ) }

                { /* Images first, then documents, then links (#615). */ }
              <div className="bwx-field" data-testid="bwx-images">
                <span className="bwx-checklist-head">
                  <span>Images</span>
                  { 0 < item.images.length && <span className="bwx-mono">{ `${ item.images.length } of ${ CHECKLIST_ROWS }` }</span> }
                </span>
                { 0 < item.images.length && (
                  <ul className="bwx-image-list">
                    { item.images.map( ( image ) => (
                      <li key={ image.id } data-testid="bwx-image">
                        <a href={ image.url } target="_blank" rel="noreferrer noopener">
                          <img src={ image.url } alt={ image.name } />
                        </a>
                        <button
                          type="button"
                          className="bwx-icon-button"
                          aria-label={ `Remove ${ image.name || 'image' }` }
                          disabled={ busy }
                          onClick={ () => void removeImage( image.id ) }
                        >
                          ✕
                        </button>
                      </li>
                    ) ) }
                  </ul>
                ) }
                { item.images.length < CHECKLIST_ROWS && (
                  <label
                    className="bwx-drop"
                    data-testid="bwx-image-drop"
                    data-over={ dropping ? 'true' : 'false' }
                    onDragOver={ ( event ) => {
                      event.preventDefault();
                      setDropping( true );
                    } }
                    onDragLeave={ () => setDropping( false ) }
                    onDrop={ ( event ) => {
                      event.preventDefault();
                      setDropping( false );
                      void addImages( event.dataTransfer.files );
                    } }
                  >
                    <input
                      type="file"
                      accept="image/*"
                      multiple
                      data-testid="bwx-image-input"
                      disabled={ busy }
                      onChange={ ( event ) => {
                        if ( event.target.files ) {
                          void addImages( event.target.files );
                        }

                        event.target.value = '';
                      } }
                    />
                    <span>Drop images or screenshots here, or choose some.</span>
                  </label>
                ) }
              </div>

                { /* Documents (#569): uploaded to the media library, opened from here. */ }
                <div className="bwx-field" data-testid="bwx-documents">
                  <span className="bwx-checklist-head">
                    <span>Documents</span>
                    { 0 < ( item.documents ?? [] ).length && <span className="bwx-mono">{ `${ ( item.documents ?? [] ).length } of ${ CHECKLIST_ROWS }` }</span> }
                  </span>
                  { 0 < ( item.documents ?? [] ).length && (
                    <ul className="bwx-document-list">
                      { ( item.documents ?? [] ).map( ( doc ) => (
                        <li key={ doc.id } data-testid="bwx-document">
                          <a href={ doc.url } target="_blank" rel="noreferrer noopener">{ doc.name || 'Document' }</a>
                          <button
                            type="button"
                            className="bwx-icon-button"
                            aria-label={ `Remove ${ doc.name || 'document' }` }
                            disabled={ busy }
                            onClick={ () => void removeDocument( doc.id ) }
                          >
                            ✕
                          </button>
                        </li>
                      ) ) }
                    </ul>
                  ) }
                  { ( item.documents ?? [] ).length < CHECKLIST_ROWS && (
                    <label
                      className="bwx-drop"
                      data-testid="bwx-document-drop"
                      data-over={ dropping ? 'true' : 'false' }
                      onDragOver={ ( event ) => {
                        event.preventDefault();
                        setDropping( true );
                      } }
                      onDragLeave={ () => setDropping( false ) }
                      onDrop={ ( event ) => {
                        event.preventDefault();
                        setDropping( false );
                        void addDocuments( event.dataTransfer.files );
                      } }
                    >
                      <input
                        type="file"
                        accept=".pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.odt,.ods,.odp,.rtf,.txt,.csv"
                        multiple
                        data-testid="bwx-document-input"
                        aria-label="Add documents"
                        disabled={ busy }
                        onChange={ ( event ) => {
                          if ( event.target.files ) {
                            void addDocuments( event.target.files );
                          }

                          event.target.value = '';
                        } }
                      />
                      <span>Drop documents here, or choose some (PDF, Office, text or CSV).</span>
                    </label>
                  ) }
                </div>

              <div className="bwx-field bwx-links" data-testid="bwx-links">
                <span className="bwx-checklist-head">
                  <span>Links</span>
                  { 0 < links.length && <span className="bwx-mono">{ `${ links.length } of ${ CHECKLIST_ROWS }` }</span> }
                </span>
                { links.map( ( row, at ) => (
                  <div className="bwx-link-row" data-testid="bwx-link-row" key={ at }>
                    <input
                      className="bwx-input"
                      data-testid="bwx-link-label"
                      aria-label={ `Link ${ at + 1 } label` }
                      placeholder="What it is"
                      maxLength={ 191 }
                      value={ row.label }
                      onChange={ ( event ) => setLinks( links.map( ( one, i ) => ( i === at ? { ...one, label: event.target.value } : one ) ) ) }
                    />
                    <input
                      className="bwx-input"
                      data-testid="bwx-link-url"
                      aria-label={ `Link ${ at + 1 } address` }
                      type="url"
                      placeholder="https://"
                      value={ row.url }
                      onChange={ ( event ) => setLinks( links.map( ( one, i ) => ( i === at ? { ...one, url: event.target.value } : one ) ) ) }
                    />
                    { /* #619. Opens in a new tab, and only a web address does. */ }
                    { openable( row.url ) ? (
                      <a
                        className="bwx-icon-button"
                        data-testid="bwx-link-open"
                        href={ row.url.trim() }
                        target="_blank"
                        rel="noopener noreferrer"
                        aria-label={ `Open ${ row.label.trim() || row.url.trim() } in a new tab` }
                      >
                        <ExternalLink size={ 16 } aria-hidden="true" />
                      </a>
                    ) : (
                      <span />
                    ) }
                    <button
                      type="button"
                      className="bwx-icon-button"
                      aria-label={ `Remove link ${ at + 1 }` }
                      onClick={ () => setLinks( links.filter( ( _, i ) => i !== at ) ) }
                    >
                      ✕
                    </button>
                  </div>
                ) ) }
                { links.length < CHECKLIST_ROWS && (
                  <div className="bwx-moves">
                    <button
                      type="button"
                      className="bwx-button"
                      data-variant="quiet"
                      data-testid="bwx-link-add"
                      onClick={ () => setLinks( [ ...links, { label: '', url: '' } ] ) }
                    >
                      Add a link
                    </button>
                  </div>
                ) }
              </div>

              { /* #681. Next to the links: the repo, or the issue once there is one. */ }
              { detail.github && [ 'feature', 'sub-feature' ].includes( item.level ) && (
                <RepoPicker repo={ item.github_repo } github={ detail.github } save={ saveRepo } />
              ) }
              </div>
            ) }

            { /*
                Who does the work, what it costs and when it happens.

                Every field here has been in the record and in the API since
                M3, and until now none of them had a control anywhere: the
                panel listed what a stage was waiting for and gave nobody a
                place to put it, so no item could be moved past Triage without
                calling the API by hand.

                All of it is shown from the start, rather than only the fields
                the current stage wants, because planning happens before it is
                demanded — you set a due date when you know it, not when a gate
                asks. What changes with the stage is only the marker saying
                which field is holding the work up now.

                Staff only. The seats are who answers for the work, and ARCH-7
                keeps that the studio's own answer.
             */ }
            { /*
                Review and testing (2026-09-19): how the reviewer tests it,
                written during development and read at review. A card of its
                own so the reviewer finds it without reading the task.
             */ }
            { staff && ! chore && ( reached( 'in-development' ) || '' !== ( draft.test_description ?? '' ) ) && (
              <div className="bwx-testing" data-testid="bwx-testing" data-collapsed={ isFolded( 'testing' ) ? 'true' : 'false' }>
                { head(
                  'testing',
                  <>
                    Review and testing
                    { 'in-review' === item.stage && <span className="bwx-mono"> · for the reviewer</span> }
                  </>
                ) }
                <div className="bwx-field">
                  { naming( 'test_description', 'How to test it' ) }
                  <RichText
                    id="bwx-test_description"
                    testId="bwx-test_description"
                    label="How to test it"
                    value={ draft.test_description ?? '' }
                    onChange={ ( html ) => setDraft( { ...draft, test_description: html } ) }
                  />
                </div>
                <LineList name="Test steps" testId="bwx-test-steps" rows={ testSteps } onChange={ setTestSteps } onCommit={ ( rows ) => saveLines( 'test_steps', rows ) } />
              </div>
            ) }

            { /*
                Sub-tasks: what sits under this, with each one's stage, so
                work that holds this back from release is in plain sight.
                Picking one opens it here in place of this one.
             */ }
            { 0 < detail.children.length && (
              <div className="bwx-waiting" data-testid="bwx-subtasks">
                <div className="bwx-switch-row">
                  <p className="bwx-eyebrow">Sub-tasks</p>
                  <span className="bwx-hint">
                    { `${ detail.children.filter( ( one ) => 'completed' === one.stage || 'released' === one.stage ).length } of ${ detail.children.length } completed` }
                  </span>
                </div>
                <ul className="bwx-waiting-list bwx-subtask-list">
                  { detail.children.map( ( one ) => (
                    <li key={ one.id } data-testid="bwx-subtask" data-item={ one.id }>
                      <span className="fk-chip" data-phase={ phaseOf( one.stage ) }>
                        <span className="fk-dot" aria-hidden="true" />
                        { label( one.stage ) }
                      </span>
                      <button type="button" className="bwx-row-open bwx-waiting-title" onClick={ () => onOpenItem( one.id ) }>
                        { one.title }
                      </button>
                    </li>
                  ) ) }
                </ul>
              </div>
            ) }

            { /*
                Dependencies (2026-09-19): a switch, off until this waits on
                something. On, it lists what this waits on and offers the
                site's other items; off again, it lets go of them all.
             */ }
            { staff && ! chore && ! ended && (
              <div className="bwx-waiting" data-testid="bwx-dependencies">
                <div className="bwx-switch-row">
                  <p className="bwx-eyebrow">Dependencies</p>
                  <label className="bwx-switch">
                    <input
                      type="checkbox"
                      role="switch"
                      data-testid="bwx-dependencies-toggle"
                      checked={ waiting }
                      disabled={ busy }
                      onChange={ ( event ) => {
                        setWaiting( event.target.checked );

                        if ( ! event.target.checked && 0 < detail.dependencies.upstream.length ) {
                          void stopWaiting( detail.dependencies.upstream );
                        }
                      } }
                    />
                    <span className="bwx-switch-track" aria-hidden="true" />
                    <span className="bwx-switch-text">{ waiting ? 'Waits on other work' : 'Nothing to wait on' }</span>
                  </label>
                </div>
                { waiting && (
                  <div className="bwx-waiting-body">
                    { 0 < detail.dependencies.upstream.length && (
                      <ul className="bwx-waiting-list" data-testid="bwx-dependency-list">
                        { detail.dependencies.upstream.map( ( row ) => (
                          <li key={ row.dependency_id } data-testid="bwx-dependency" data-item={ row.id }>
                            <span className="fk-chip" data-phase={ phaseOf( row.stage ) }>
                              <span className="fk-dot" aria-hidden="true" />
                              { label( row.stage ) }
                            </span>
                            <span className="bwx-waiting-title">{ row.title }</span>
                            <button
                              type="button"
                              className="bwx-icon-button"
                              aria-label={ `Stop waiting on ${ row.title }` }
                              disabled={ busy }
                              onClick={ () => void stopWaiting( [ row ] ) }
                            >
                              ✕
                            </button>
                          </li>
                        ) ) }
                      </ul>
                    ) }
                    <div className="bwx-field">
                      <label htmlFor="bwx-dependency-add">Waits on</label>
                      <select
                        id="bwx-dependency-add"
                        className="bwx-select"
                        data-testid="bwx-dependency-add"
                        value=""
                        disabled={ busy }
                        onChange={ ( event ) => void waitOn( event.target.value ) }
                      >
                        <option value="">Choose an item on this site</option>
                        { siteItems
                          .filter( ( one ) => ! detail.dependencies.upstream.some( ( row ) => row.id === one.id ) )
                          .map( ( one ) => (
                            <option key={ one.id } value={ one.id }>
                              { one.title }
                            </option>
                          ) ) }
                      </select>
                    </div>
                    { 0 < detail.dependencies.downstream.length && (
                      <p className="bwx-hint">
                        { `Waited on by ${ detail.dependencies.downstream.map( ( row ) => row.title ).join( ', ' ) }.` }
                      </p>
                    ) }
                  </div>
                ) }
              </div>
            ) }

            { /*
                Not for a recurring task (2026-09-24): who does it, when, and
                its hours were set when the recurring task was, it is free, and
                nothing about it is released.
             */ }
            { /* #525. Who pays and the priority, in a section of their own above the people. */ }
            { staff && ! ended && ! chore && (
              <div className="bwx-assign" data-testid="bwx-billing" data-collapsed={ isFolded( 'billing' ) ? 'true' : 'false' }>
                { head( 'billing', 'Billing and priority' ) }

                <div className="bwx-pair">
                  <div className="bwx-field">
                    { naming( 'commercial_class', 'Who pays for it' ) }
                    <select
                      id="bwx-commercial_class"
                      className="bwx-select"
                      value={ draft.commercial_class ?? '' }
                      onChange={ ( event ) => {
                        const value = event.target.value;

                        // #642. A paying client's work made free waits for a reason.
                        if ( 'free-general' === value && detail?.on_support && 'free-general' !== detail.item.commercial_class ) {
                          setDraft( ( held ) => ( { ...held, commercial_class: value } ) );
                          setFreeReason( '' );

                          return;
                        }

                        setFreeReason( null );
                        saveDraft( { commercial_class: value } );
                      } }
                    >
                      { CLASSES.map( ( option ) => (
                        <option key={ option.value } value={ option.value }>
                          { option.label }
                        </option>
                      ) ) }
                    </select>
                    { null !== freeReason && (
                      <div className="bwx-free-reason" data-testid="bwx-free-reason">
                        <label htmlFor="bwx-free-reason-text">This client has a support package. Why is this free?</label>
                        <input
                          id="bwx-free-reason-text"
                          className="bwx-input"
                          data-testid="bwx-free-reason-text"
                          value={ freeReason }
                          onChange={ ( event ) => setFreeReason( event.target.value ) }
                        />
                        <button
                          type="button"
                          className="bwx-button"
                          data-testid="bwx-free-reason-save"
                          disabled={ '' === freeReason.trim() }
                          onClick={ () => {
                            saveNow( { commercial_class: 'free-general', reason: freeReason.trim() } );
                            setFreeReason( null );
                          } }
                        >
                          Make it free
                        </button>
                      </div>
                    ) }
                    { fieldError( 'commercial_class' ) }
                  </div>

                  <div className="bwx-field">
                    { naming( 'priority', 'Priority' ) }
                    <select
                      id="bwx-priority"
                      className="bwx-select"
                      value={ draft.priority ?? '' }
                      onChange={ ( event ) => saveDraft( { priority: event.target.value } ) }
                    >
                      <option value="">Not set</option>
                      { PRIORITIES.map( ( value ) => (
                        <option key={ value } value={ value }>
                          { value.charAt( 0 ).toUpperCase() + value.slice( 1 ) }
                        </option>
                      ) ) }
                    </select>
                    { fieldError( 'priority' ) }
                  </div>
                </div>
              </div>
            ) }

            { staff && ! ended && ! chore && (
              <div className="bwx-assign" data-testid="bwx-assign" data-collapsed={ isFolded( 'assign' ) ? 'true' : 'false' }>
                { head( 'assign', 'Who and hours' ) }

                { 0 === ( item.assignees?.length ?? 0 ) && null !== siteStaff && 0 === siteStaff.length && (
                  <p className="bwx-hint" data-testid="bwx-seats-empty">Nobody on this client can be assigned yet</p>
                ) }

                { 0 === ( item.assignees?.length ?? 0 ) && SEATS.map( ( seat ) => (
                  <div className="bwx-seat" key={ seat.field }>
                    { pick( seat.field, seat.label ) }
                    { /*
                       #512. No design needed, or the client reviewing, takes
                       nobody's time: the same drop-down, fixed at 0 hours.
                     */ }
                    { ( 'hours_designer' === seat.hours && ! draft.designer_id ) || ( 'hours_review' === seat.hours && CLIENT === draft.reviewer_id ) ? (
                      <div className="bwx-field">
                        { naming( seat.hours, 'Hours' ) }
                        <Select
                          id={ `bwx-${ seat.hours }` }
                          className="bwx-select"
                          data-testid="bwx-no-hours"
                          value="0"
                          options={ [ { value: '0', label: '0 hours' } ] }
                          disabled
                        />
                      </div>
                    ) : (
                      <div className="bwx-field">
                        { naming( seat.hours, 'Hours' ) }
                        <HoursSelect
                          id={ `bwx-${ seat.hours }` }
                          className="bwx-select"
                          value={ draft[ seat.hours ] ?? '' }
                          onChange={ ( value ) => saveDraft( { [ seat.hours ]: value } ) }
                        />
                        { fieldError( seat.hours ) }
                      </div>
                    ) }
                  </div>
                ) ) }

                { /*
                    #663. Off, each person's hours sit on their own day. On,
                    they are spread across the stretch from each date to the
                    next: Design to Build, Build to Review, Review to Release.
                 */ }
                { 0 === ( item.assignees?.length ?? 0 ) && (
                  <div className="bwx-field">
                    <label htmlFor="bwx-spread_time">
                      <input
                        id="bwx-spread_time"
                        type="checkbox"
                        data-testid="bwx-spread-time"
                        checked={ '' !== ( draft.spread_time ?? '' ) }
                        onChange={ ( event ) => saveDraft( { spread_time: event.target.checked ? '1' : '' } ) }
                      />{ ' ' }
                      Spread time
                    </label>
                    <p className="bwx-hint">
                      Spreads the hours across Design to Build, Build to Review and Review to Release in Capacity, instead of putting each person&apos;s on a single day.
                    </p>
                    { fieldError( 'spread_time' ) }
                  </div>
                ) }

              </div>
            ) }

            { /* #513. The dates in a section of their own, one per person. */ }
            { staff && ! ended && ! chore && (
              <div className="bwx-assign" data-testid="bwx-dates" data-collapsed={ isFolded( 'dates' ) ? 'true' : 'false' }>
                { head( 'dates', 'Dates' ) }

                { /*
                    #567. The dates are saved together once focus leaves
                    them, not one by one: moving all of them takes several
                    changes, and a date out of order part-way is not a
                    mistake yet. Left out of order, they stay as typed with
                    the reason under them, and nothing is sent.
                 */ }
                <div
                  className="bwx-pair"
                  onBlur={ ( event ) => {
                    if ( ! event.currentTarget.contains( event.relatedTarget as Node | null ) ) {
                      saveDates();
                    }
                  } }
                >
                  { /* No design needed, no Design by. */ }
                  { DATES.filter( ( date ) => 'design_target' !== date.field || '' !== ( draft.designer_id ?? '' ) ).map( ( date ) => (
                    <div className="bwx-field" key={ date.field }>
                      { naming( date.field, date.label ) }
                      <input
                        id={ `bwx-${ date.field }` }
                        className="bwx-input"
                        type="date"
                        min={ earliestFor( date.field ) }
                        value={ draft[ date.field ] ?? '' }
                        aria-invalid={ '' !== outOfOrder( date.field ) ? 'true' : undefined }
                        onChange={ ( event ) => {
                          const next = { ...draft, [ date.field ]: event.target.value };

                          setDraft( next );
                          pendingDates.current = { id: itemId, dates: shownDates( next ) };
                        } }
                      />
                      { '' !== outOfOrder( date.field ) && (
                        <p className="bwx-hint bwx-date-order" role="alert" data-testid="bwx-date-order" data-field={ date.field }>
                          { outOfOrder( date.field ) }
                        </p>
                      ) }
                      { fieldError( date.field ) }
                    </div>
                  ) ) }
                </div>
              </div>
            ) }

            <div className="bwx-comments-card" data-testid="bwx-comments-card" data-collapsed={ isFolded( 'comments' ) ? 'true' : 'false' }>
              { head(
                'comments',
                <>
                  Comments
                  <span className="bwx-mono"> · { detail.comments.length }</span>
                  { staff && <span className="bwx-mono"> · you see internal notes</span> }
                </>
              ) }

              { 0 === detail.comments.length ? (
                <Inline state="empty" testId="bwx-comments-empty">
                  Nothing said about this yet.
                </Inline>
              ) : (
                <ul className="bwx-comments" data-testid="bwx-comments">
                  { detail.comments.map( ( each ) => (
                    <li key={ each.id } className="bwx-comment" data-visibility={ each.visibility }>
                      { '' !== each.body && <span>{ each.body }</span> }
                      { '' !== each.url && (
                        <span>
                          <a href={ each.url } rel="noreferrer noopener" target="_blank">
                            { each.url }
                          </a>
                        </span>
                      ) }
                      <span className="bwx-comment-meta bwx-mono">
                        { said( each ) } · { each.author_name || 'the client' } ·{ ' ' }
                        { when( each.created_at ) }
                      </span>
                    </li>
                  ) ) }
                </ul>
              ) }
            </div>

            <div className="bwx-evidence-card" data-testid="bwx-comment-form" data-collapsed={ isFolded( 'evidence' ) ? 'true' : 'false' }>
              { head( 'evidence', 'Comments and evidence' ) }

              <div className="bwx-field">
                <label htmlFor="bwx-comment">Add a comment</label>
                <textarea
                  id="bwx-comment"
                  className="bwx-textarea"
                  data-testid="bwx-comment"
                  value={ comment.body }
                  onChange={ ( event ) => setComment( { ...comment, body: event.target.value } ) }
                />
              </div>
              <div className="bwx-field">
                <label htmlFor="bwx-comment-url">Link to evidence, if there is any</label>
                <input
                  id="bwx-comment-url"
                  className="bwx-input"
                  data-testid="bwx-comment-url"
                  value={ comment.url }
                  onChange={ ( event ) => setComment( { ...comment, url: event.target.value } ) }
                />
              </div>
              { staff && (
                <div className="bwx-field">
                  <label>
                    <input
                      type="checkbox"
                      data-testid="bwx-comment-asking"
                      checked={ comment.asking }
                      onChange={ ( event ) =>
                        setComment( { ...comment, asking: event.target.checked } )
                      }
                    />{ ' ' }
                    I am asking the client for something
                  </label>
                  <p className="bwx-hint">
                    It shows on their own site as waiting for an answer, until they give one.
                  </p>
                </div>
              ) }

              { /*
                 The visibility choice disappears once this is a question,
                 because a question the client cannot see is not a question. A
                 select that can only be set one way is the dead control #134
                 exists to get rid of.
               */ }
              { staff && ! comment.asking && (
                <div className="bwx-field">
                  <label htmlFor="bwx-comment-visibility">Who can read it</label>
                  <select
                    id="bwx-comment-visibility"
                    className="bwx-select"
                    data-testid="bwx-comment-visibility"
                    value={ comment.visibility }
                    onChange={ ( event ) =>
                      setComment( { ...comment, visibility: event.target.value } )
                    }
                  >
                    <option value="internal">Internal only</option>
                    <option value="client">The client too</option>
                  </select>
                </div>
              ) }
              <div className="bwx-moves bwx-form-foot">
                <button
                  type="button"
                  className="bwx-button"
                  data-testid="bwx-add-comment"
                  disabled={ busy }
                  onClick={ () => void addComment() }
                >
                  Add
                </button>
              </div>
            </div>

            <details className="bwx-history-wrap" data-testid="bwx-history-wrap">
              <summary className="bwx-eyebrow">
                History
                <span className="bwx-mono"> · { lines.length }</span>
              </summary>
              <ul className="bwx-history" data-testid="bwx-history">
                { lines.map( ( line ) => (
                  <li key={ line.id }>
                    <span className="bwx-history-what">
                      { line.text }
                      { '' !== line.reason && <span> — { line.reason }</span> }
                      <span className="bwx-mono"> { when( line.at ) }</span>
                    </span>
                    <span className="bwx-history-who" data-testid="bwx-history-who">
                      { line.who }
                    </span>
                  </li>
                ) ) }
              </ul>
              { 0 < item.blocked_elapsed && (
                <p className="bwx-mono" data-testid="bwx-blocked-elapsed">
                  Blocked for { forHowLong( item.blocked_elapsed ) } in total.
                </p>
              ) }
            </details>
          </>
        ) }
        </div>

        <footer className="bwx-panel-foot" data-testid="bwx-panel-foot">
          { detail && forgeData()?.canManage && ! [ 'project', 'milestone' ].includes( detail.item.level ) ? (
            <button
              type="button"
              className="bwx-button"
              data-variant="danger"
              data-testid="bwx-item-delete"
              disabled={ busy }
              onClick={ () => void remove() }
            >
              Delete
            </button>
          ) : (
            <span />
          ) }
          { detail && item && staff && ! ended && (
            <div className="bwx-moves">
              { /* #662. A reminder is turned into a task from beside its Save. */ }
              { reminder?.can_edit && hasOpen( reminder ) && (
                <button
                  type="button"
                  className="bwx-button"
                  data-variant="quiet"
                  data-testid="bwx-reminder-convert"
                  disabled={ busy }
                  onClick={ () => void convert() }
                >
                  Convert to task
                </button>
              ) }
              <button
                type="button"
                className="bwx-button"
                data-testid="bwx-save"
                disabled={ busy }
                onClick={ () => void save() }
              >
                Save changes
              </button>
            </div>
          ) }
        </footer>
      </aside>
    </div>
  );
}

/** What the panel calls a field when history says it was edited. */
const FIELD_LABELS: Record< string, string > = {
  title: 'title',
  problem: 'description',
  acceptance_criteria: 'completed when',
  commercial_class: 'who pays',
  delivered_by_forge: 'who pays',
  priority: 'priority',
  primary_user_id: 'who does it',
  designer_id: 'designer',
  reviewer_id: 'who reviews it',
  deliverer_id: 'who delivers it',
  hours_primary: 'hours',
  hours_review: 'review hours',
  hours_delivery: 'delivery hours',
  design_target: 'design by',
  planned_start: 'start',
  planned_due: 'deliver by',
  review_target: 'review by',
  release_target: 'release by',
  spread_time: 'spread time',
  design_url: 'design link',
  test_description: 'how to test it',
  test_steps: 'test steps',
  links: 'links',
  release_method: 'how it was released',
  release_destination: 'where it went',
  dependencies: 'dependencies',
  checklist: 'checklist',
};

interface HistoryLine {
  id: string;
  text: string;
  reason: string;
  at: number;
  who: string;
}

/**
 * History as lines to read: every real event on its own, and the field edits
 * of one save folded into one line — a save that touched five fields is one
 * thing that happened, not five, and none of them was a move.
 */
function historyLines( events: WorkEvent[], label: ( id: string ) => string ): HistoryLine[] {
  const lines: HistoryLine[] = [];
  let open: { line: HistoryLine; fields: string[] } | null = null;

  // #391. The client's own decision has no studio person behind it.
  // The Forge Runner works as the Agent, with a key rather than a login.
  const who = ( event: WorkEvent ) => event.actor_name || ( CLIENT === event.via ? 'The client' : 'runner' === event.via ? 'Agent, by the runner' : 'Forge' );
  const wording = ( fields: string[] ) => {
    const names = Array.from( new Set( fields.map( ( field ) => FIELD_LABELS[ field ] ?? field.replace( /_/g, ' ' ) ) ) );
    const shown = names.slice( 0, 4 );
    const more = names.length - shown.length;

    return `Edited ${ shown.join( ', ' ) }${ 0 < more ? ` and ${ more } more` : '' }`;
  };

  for ( const event of events ) {
    if ( 'edited' === event.action ) {
      if ( open && open.line.who === who( event ) && 2 >= Math.abs( event.occurred_at - open.line.at ) ) {
        open.fields.push( event.field );
        open.line.text = wording( open.fields );
        continue;
      }

      open = { line: { id: event.id, text: wording( [ event.field ] ), reason: '', at: event.occurred_at, who: who( event ) }, fields: [ event.field ] };
      lines.push( open.line );
      continue;
    }

    open = null;
    lines.push( { id: event.id, text: describe( event, label ), reason: event.reason, at: event.occurred_at, who: who( event ) } );
  }

  return lines;
}

/** One line of history, in words rather than in field names. */
function describe( event: WorkEvent, label: ( id: string ) => string ): string {
  switch ( event.action ) {
    case 'created':
      // #680. An issue opened on GitHub: the detail names the repository,
      // the issue and who opened it.
      if ( 'github' === event.via ) {
        return event.detail
          ? `Created in ${ label( event.to_stage ) }. ${ event.detail }`
          : `Created in ${ label( event.to_stage ) } from GitHub`;
      }

      return `Created in ${ label( event.to_stage ) }`;
    case 'returned':
      // #391. The client's note is what needs doing, so it is shown.
      return CLIENT === event.via && event.detail
        ? `Sent back to ${ label( event.to_stage ) }: ${ event.detail }`
        : `Sent back to ${ label( event.to_stage ) }`;
    case 'blocked':
      return `Blocked, out of ${ label( event.from_stage ) }`;
    case 'unblocked':
      return `Unblocked, back to ${ label( event.to_stage ) }`;
    case 'ended':
      return `Ended as ${ event.outcome }`;
    case 'archived':
      return 'Archived';
    case 'restored':
      return 'Restored';
    case 'placed':
      // A recurring task or a renewal reminder, put straight where it is
      // worked from. The reason beside it says which and for what day.
      return `Placed in ${ label( event.to_stage ) } by the schedule`;
    case 'client-confirmed':
      // #390. The reason beside it names the client.
      return 'Client confirmed';
    case 'client-moved':
      // The reason says from which client to which; the detail, who was
      // taken off on the way.
      return '' === ( event.detail ?? '' ) ? 'Moved to another client' : `Moved to another client. ${ event.detail }`;
    case 'over-allocated':
      // CAP-4. The reason sits beside it in the entry, so the line says what
      // was done and the reason says why.
      return 'Somebody was over-booked on purpose';
    default:
      // #682. A move GitHub made, by the issue being closed: the detail
      // says who closed it.
      if ( 'github' === event.via ) {
        return event.detail
          ? `${ label( event.from_stage ) } → ${ label( event.to_stage ) }. ${ event.detail }`
          : `${ label( event.from_stage ) } → ${ label( event.to_stage ) }, from GitHub`;
      }

      return `${ label( event.from_stage ) } → ${ label( event.to_stage ) }`;
  }
}

/**
 * Where a before-row's "Go to" lands: the first field it names, the comment
 * form for evidence, the hours boxes for the planned hours. Empty when there
 * is nowhere to go — a pick answers on its row, a system check answers itself.
 */
function goesTo( requirement: Requirement ): string {
  if ( requirement.evidence ) {
    return 'comment-url';
  }

  if ( 'hours' === requirement.check ) {
    return 'hours_primary';
  }

  return 'field' === requirement.by && 0 < requirement.fields.length ? requirement.fields[ 0 ] : '';
}

/**
 * A gate, shown before it refuses anybody.
 *
 * Every requirement is listed, met and unmet, because the useful question is
 * "what does this stage want" rather than "what is left" — and a person who can
 * see the two things already recorded knows the list is being kept.
 */
export function GateList( {
  heading,
  readiness,
  records,
  busy,
  onComplete,
  picks = {},
  onPick,
  items = [],
  people = [],
  allowed = () => true,
  onReveal,
  clientReviews = false,
}: {
  heading: string;
  readiness?: Readiness;
  records: Record< string, GateRecord >;
  busy: boolean;
  onComplete: ( requirement: Requirement, value: string, evidence: string ) => Promise< void >;
  /** Picks drafted and not yet saved; with onPick, a pick waits for Save changes. */
  picks?: Record< string, string >;
  /** Where a pick goes. Absent, it is recorded the moment it is made. */
  onPick?: ( id: string, value: string ) => void;
  /** The site's other items, for the picks that choose one. */
  items?: WorkItem[];
  /** Our people, for the picks that choose one. */
  people?: Person[];
  /** Whether the signed-in person may answer a requirement that belongs to a seat. */
  allowed?: ( requirement: Requirement ) => boolean;
  /** Where a field-answered row takes the person, when the panel can. */
  onReveal?: ( field: string ) => void;
  /** Whether the client is the reviewer (#391): their rows wait on them. */
  clientReviews?: boolean;
} ) {
  if ( ! readiness || 0 === readiness.unmet.length ) {
    return null;
  }

  // Every row when the gate came whole, otherwise only what is left of it.
  const rows = readiness.all ?? readiness.unmet;

  return (
    <div data-testid="bwx-gate">
      <p className="bwx-eyebrow">{ heading }</p>
      <ul className="bwx-unmet">
        { rows.map( ( requirement ) => {
          const met = requirement.met ?? false;
          const isPick = 'record' === requirement.by && 'pick' === requirement.control;
          const value = picks[ requirement.id ] ?? records[ requirement.id ]?.value ?? '';
          // #391. A reviewer's row the client answers by approving.
          const clientsRow = ! met && clientReviews && 'REV' === requirement.who && 'record' === requirement.by;
          const theirs = clientsRow && inReview( requirement );

          // #468. Before review, an admin signs off for the client.
          if ( clientsRow && ! theirs && ! allowed( requirement ) ) {
            return (
              <li key={ requirement.id } data-requirement={ requirement.id } data-met="false">
                <span className="bwx-unmet-label">{ requirement.label }</span>
                <span className="bwx-unmet-who" data-testid="bwx-waiting-on-admin">
                  An admin signs this off for the client
                </span>
              </li>
            );
          }

          if ( theirs ) {
            return (
              <li key={ requirement.id } data-requirement={ requirement.id } data-met="false">
                <span className="bwx-unmet-label">{ requirement.label }</span>
                <span className="bwx-unmet-who" data-testid="bwx-waiting-on-client">
                  Waiting on the client to review
                </span>
              </li>
            );
          }

          return (
            <li key={ requirement.id } data-requirement={ requirement.id } data-met={ met ? 'true' : 'false' }>
              <span className="bwx-unmet-label">{ requirement.label }</span>
              { ! met && <span className="bwx-unmet-how">{ requirement.satisfied_by }</span> }

              { /*
                  A pick is answered on its row. A box is answered on the
                  Task card and a field further up the form; an auto item is
                  answered by the task itself — none of those gets a control
                  here, and their sentence says what would meet them.
               */ }
              { ! met && isPick && ! allowed( requirement ) && (
                <span className="bwx-unmet-who">{ FOR_WHOM[ requirement.who ] ?? '' }</span>
              ) }
              { ! met && onReveal && '' !== goesTo( requirement ) && (
                <button
                  type="button"
                  className="bwx-button"
                  data-variant="quiet"
                  data-testid="bwx-unmet-go"
                  aria-label={ `Go to ${ requirement.label }` }
                  onClick={ () => onReveal( goesTo( requirement ) ) }
                >
                  Go to
                </button>
              ) }
              { ! met && isPick && allowed( requirement ) && (
                <select
                  className="bwx-select"
                  data-testid="bwx-pick"
                  aria-label={ requirement.label }
                  disabled={ busy }
                  value={ value }
                  onChange={ ( event ) => {
                    if ( onPick ) {
                      onPick( requirement.id, event.target.value );
                    } else if ( '' !== event.target.value ) {
                      void onComplete( requirement, event.target.value, '' );
                    }
                  } }
                >
                  <option value="">{ 1 === ( requirement.options?.length ?? 0 ) ? 'Not yet' : 'Choose' }</option>
                  { ( requirement.options ?? [] ).map( ( option ) => (
                    <option key={ option.value } value={ option.value }>
                      { option.label }
                    </option>
                  ) ) }
                  { 'items' === requirement.source && items.map( ( one ) => (
                    <option key={ one.id } value={ one.id }>
                      { one.title }
                    </option>
                  ) ) }
                  { 'people' === requirement.source && withoutAgents( people ).map( ( person ) => (
                    <option key={ person.id } value={ person.id }>
                      { person.display_name }
                    </option>
                  ) ) }
                </select>
              ) }
            </li>
          );
        } ) }
      </ul>

      { readiness.checks.map( ( check ) => (
        <p className="bwx-check" key={ check.id } data-result={ check.result }>
          <span>{ check.label }</span>
          <span className="bwx-mono">{ check.result }</span>
        </p>
      ) ) }
    </div>
  );
}

/**
 * One stage box: a before-item answered in words, a number, a date, a date and
 * time, or a low and a high estimate.
 */
function StageBox( {
  row,
  value,
  allowed,
  onChange,
}: {
  row: Requirement;
  value: string;
  allowed: boolean;
  onChange: ( value: string ) => void;
} ) {
  const id = `bwx-box-${ row.id }`;
  const kind = row.input ?? 'text';

  if ( 'range' === kind ) {
    const [ low = '', high = '' ] = value.split( '-' );

    return (
      <div className="bwx-field">
        <label htmlFor={ id }>{ row.label }</label>
        <div className="bwx-pair">
          <input
            id={ id }
            className="bwx-input"
            data-testid={ id }
            type="number"
            min="0"
            step="0.5"
            aria-label={ `${ row.label } — low` }
            placeholder="Low"
            disabled={ ! allowed }
            value={ low }
            onChange={ ( event ) => onChange( `${ event.target.value }-${ high }` ) }
          />
          <input
            className="bwx-input"
            data-testid={ `${ id }-high` }
            type="number"
            min="0"
            step="0.5"
            aria-label={ `${ row.label } — high` }
            placeholder="High"
            disabled={ ! allowed }
            value={ high }
            onChange={ ( event ) => onChange( `${ low }-${ event.target.value }` ) }
          />
        </div>
      </div>
    );
  }

  const type = { number: 'number', date: 'date', datetime: 'datetime-local' }[ kind ];

  return (
    <div className="bwx-field">
      <label htmlFor={ id }>
        { row.label }
        { ! allowed && <span className="bwx-needed">{ `(${ ( FOR_WHOM[ row.who ] ?? '' ).toLowerCase() })` }</span> }
      </label>
      { type ? (
        <input
          id={ id }
          className="bwx-input"
          data-testid={ id }
          type={ type }
          step={ 'number' === type ? '0.5' : undefined }
          disabled={ ! allowed }
          value={ value }
          onChange={ ( event ) => onChange( event.target.value ) }
        />
      ) : (
        <textarea
          id={ id }
          className="bwx-textarea"
          data-testid={ id }
          disabled={ ! allowed }
          value={ value }
          onChange={ ( event ) => onChange( event.target.value ) }
        />
      ) }
    </div>
  );
}

/**
 * What one entry on an item is, in a few words.
 *
 * Four states rather than the two visibility gave us, because since #133 an
 * entry can also be a question we asked or an answer a client sent back, and
 * "client can see this" says nothing useful about either. Whether the studio is
 * waiting on somebody is the thing worth reading at a glance.
 */
function said( entry: Comment ): string {
  if ( 'question' === entry.kind ) {
    return 'asked the client';
  }

  if ( entry.from_client ) {
    return '' === ( entry.answers ?? '' ) ? 'from the client' : 'the client answered';
  }

  if ( entry.from_runner ) {
    return 'internal, by the runner';
  }

  return 'internal' === entry.visibility ? 'internal' : 'client can see this';
}

/** Which kind of entry the comment form is about to write. */
function kindOf( draft: { url: string; asking: boolean } ): string {
  if ( draft.asking ) {
    return 'question';
  }

  return '' === draft.url.trim() ? 'comment' : 'evidence';
}

/**
 * A list of up to ten one-line items, each with a tick: the task's checklist,
 * or the steps that test it. Enter on a line starts the next; Backspace on an
 * empty one removes it; the count says how many lines are ticked.
 */
export function LineList( {
  name,
  testId,
  rows,
  onChange,
  onCommit,
}: {
  name: string;
  testId: string;
  rows: ChecklistRow[];
  onChange: ( rows: ChecklistRow[] ) => void;
  /** Called with the new rows when a change is complete: a tick, an add, a removal, or leaving a line. */
  onCommit?: ( rows: ChecklistRow[] ) => void;
} ) {
  const change = ( next: ChecklistRow[] ) => {
    onChange( next );
    onCommit?.( next );
  };

  return (
    <div className="bwx-field bwx-checklist" data-testid={ testId }>
      <span className="bwx-checklist-head">
        <span>{ name }</span>
        { 0 < rows.length && (
          <span className="bwx-mono" data-testid={ `${ testId }-count` }>
            { `${ rows.filter( ( row ) => row.done ).length } of ${ rows.length } done` }
          </span>
        ) }
      </span>
      { rows.map( ( row, at ) => (
        <div className="bwx-checklist-row" data-testid={ `${ testId }-row` } key={ at }>
          <input
            type="checkbox"
            data-testid={ `${ testId }-done` }
            aria-label={ `Done: ${ row.text || 'line ' + ( at + 1 ) }` }
            checked={ row.done }
            onChange={ ( event ) => change( rows.map( ( one, i ) => ( i === at ? { ...one, done: event.target.checked } : one ) ) ) }
          />
          <input
            className="bwx-input"
            data-testid={ `${ testId }-text` }
            aria-label={ `${ name } line ${ at + 1 }` }
            maxLength={ 191 }
            value={ row.text }
            onBlur={ () => onCommit?.( rows ) }
            data-done={ row.done ? 'true' : undefined }
            onChange={ ( event ) => onChange( rows.map( ( one, i ) => ( i === at ? { ...one, text: event.target.value } : one ) ) ) }
            onKeyDown={ ( event ) => {
              if ( 'Enter' === event.key && rows.length < CHECKLIST_ROWS ) {
                event.preventDefault();
                change( [ ...rows.slice( 0, at + 1 ), { text: '', done: false }, ...rows.slice( at + 1 ) ] );
              } else if ( 'Backspace' === event.key && '' === row.text && 1 < rows.length ) {
                event.preventDefault();
                change( rows.filter( ( _, i ) => i !== at ) );
              }
            } }
          />
          <button
            type="button"
            className="bwx-icon-button"
            aria-label={ `Remove line ${ at + 1 }` }
            data-testid={ `${ testId }-remove` }
            onClick={ () => change( rows.filter( ( _, i ) => i !== at ) ) }
          >
            ✕
          </button>
        </div>
      ) ) }
      { rows.length < CHECKLIST_ROWS && (
        <div className="bwx-moves">
          <button
            type="button"
            className="bwx-button"
            data-variant="quiet"
            data-testid={ `${ testId }-add` }
            onClick={ () => change( [ ...rows, { text: '', done: false } ] ) }
          >
            Add a line
          </button>
        </div>
      ) }
    </div>
  );
}
