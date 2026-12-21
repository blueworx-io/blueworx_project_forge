import { useCallback, useEffect, useRef, useState } from 'react';
import type { KeyboardEvent } from 'react';
import type { Requirement, Stage, StandupCard, StandupList } from '../types';
import { api, forgeData, isDenied, messageFor } from '../api';
import { useLiveReload } from '../live';
import { SECTIONS, VIEWS, viewRange, cardDetail, cardTitle, cardsFor, cardsIn, isClientReview, inOrder, keyOf, overDayText, overDays, ruleTone, ruleWord, siteOf, toSettleFor } from '../standup';
import type { StandupView } from '../standup';
import { durationLabel } from '../duration.mjs';
import { PRIORITY_TONE } from '../priority';
import { Tag } from '../kit';
import { waitingOn } from '../turn';
import type { Seated } from '../turn';
import { DiaryLine } from './Diary';
import { fromGoogle, GoogleSettle } from './GoogleMeeting';
import { useClientChoice } from '../ClientChoice';
import { ALL_SITES } from '../sites';
import { GateList, ItemPanel } from './ItemPanel';
import { NOTHING_SAID, Notice, Screen } from './States';
import type { Said, SaidTone } from './States';

/**
 * The working surface for the day (#170).
 *
 * Four sections, in the order somebody reads them: the work that needs doing
 * something about, the things sitting on a person, what a client is waiting on
 * us for, and the studio's own problems. The last is smallest and most easily
 * missed, which is why it is a section rather than the end of a long list.
 *
 * **Dismissing a card cannot hide unresolved work, and this screen is where
 * that promise is kept.** Three things make it true, and all three matter:
 *
 * - A dismissal lives in this browser tab and nowhere else. There is no route
 *   to record one, and no field on any record to write it to — see #169. Reload
 *   the page and every card is back, because the list is worked out from the
 *   records rather than from a memory of what somebody has looked at.
 * - The count in each section header is the real one, always. A section reading
 *   "3 things · 1 hidden" cannot mislead anybody about how much there is.
 * - Nothing is dismissed silently. A section with hidden cards says so and
 *   offers them back.
 *
 * The alternative — remembering dismissals on the server — is the thing that
 * eventually hides a real problem, because a dismissal outlives the reason
 * somebody made it. Somebody clears a card on Monday knowing they will do it
 * that afternoon, does not, and the board never mentions it again.
 *
 * **You can fix the thing from here (#171), and there is no second way of doing
 * it.** Opening a card opens the same panel the board opens; recording an
 * outstanding requirement draws the same list and posts to the same route as
 * that panel does. That is the whole design: Standup adds no route and no
 * permission check of its own, so an action somebody may not take is refused
 * here by exactly the code that refuses it everywhere else, in exactly the same
 * words. A second, friendlier path would be a second answer to "may I", and the
 * two would disagree the first time either of them changed.
 */
/** What a meeting on the to-settle list can be marked as. */
const SETTLE_AS = [
  { status: 'held', label: 'Held' },
  { status: 'cancelled', label: 'Cancelled' },
  { status: 'no-show', label: 'Nobody came' },
];

/** Marking one outstanding requirement done, from wherever it was named. */
type Complete = (
  itemId: string,
  version: number,
  requirement: Requirement,
  value: string,
  evidence: string
) => Promise< void >;

export function StandupScreen() {
  // The top bar's client (#402); cards with no client always show.
  const { siteId, label } = useClientChoice();
  const [ list, setList ] = useState< StandupList | undefined >();
  const [ hidden, setHidden ] = useState< string[] >( [] );
  const [ said, setSaid ] = useState< Said >( NOTHING_SAID );
  const setNotice = ( text: string, tone: SaidTone = 'danger' ) => setSaid( '' === text ? NOTHING_SAID : { text, tone } );
  const notice = said.text;
  // #572. Which day(s) the date-based sections cover; Today unless asked.
  const [ view, setView ] = useState< StandupView >( 'today' );
  const tabs = useRef< Map< string, HTMLButtonElement > >( new Map() );
  // The view last asked for, so a slower answer to an earlier one is dropped.
  const latest = useRef< StandupView >( 'today' );
  const [ state, setState ] = useState< 'loading' | 'ready' | 'error' | 'denied' >( 'loading' );
  const [ stages, setStages ] = useState< Stage[] >( [] );
  const [ opened, setOpened ] = useState( '' );
  const [ busy, setBusy ] = useState( false );
  const settling = useRef( false );

  const load = useCallback( async ( fresh = false, asked: StandupView = view ) => {
    try {
      // Refresh asks the server (2026-09-19): a list somebody just pressed
      // Refresh on is one they expect to be the server's, not the kept copy.
      const answer = await api< StandupList >( 'today' === asked ? '/standup' : `/standup?view=${ asked }`, fresh ? { cache: 'fresh' } : {} );

      if ( asked !== latest.current ) {
        return;
      }

      if ( answer.denied ) {
        setState( 'denied' );
        return;
      }

      setList( answer );
      setState( 'ready' );
    } catch ( failure ) {
      if ( asked !== latest.current ) {
        return;
      }

      setNotice( messageFor( failure, 'The day’s list could not be read.' ) );
      setState( isDenied( failure ) ? 'denied' : 'error' );
    }
  }, [ view ] );

  useEffect( () => {
    // The first read of the day's list. load() sets state when the answer comes
    // back, which is what the rule warns about and what is wanted here: there
    // is no external system to synchronise with, only a read on mount.
    // eslint-disable-next-line react-hooks/set-state-in-effect
    void load();
  }, [ load ] );

  useLiveReload( load );

  /*
   * The stage list, for the panel this screen opens. Fetched on its own and
   * allowed to fail quietly: the day's list is worth reading whether or not a
   * panel can be opened over it, and losing the whole board because a
   * supporting call failed is the worse trade.
   */
  useEffect( () => {
    void api< { stages: Stage[] } >( '/stages' )
      .then( ( answer ) => setStages( answer.stages ?? [] ) )
      .catch( () => undefined );
  }, [] );

  /** Says what became of a meeting, from its line (admins or its host, 2026-09-24). */
  async function settle( entry: NonNullable< StandupList[ 'to_settle' ] >[ number ], status: string ) {
    // One settle at a time (#388). The buttons are shut while busy, but a
    // second press can land before that render; this catches it.
    if ( settling.current ) {
      return;
    }

    settling.current = true;
    setBusy( true );
    setNotice( '' );

    try {
      await api( `/client-sites/${ entry.site_id }/meetings/${ entry.series_id }/${ entry.slot }/settle`, { method: 'POST', body: { status } } );
      await load( true );
      setNotice( 'Settled.', 'ok' );
    } catch ( failure ) {
      setNotice( messageFor( failure, 'That meeting could not be settled.' ) );
    } finally {
      settling.current = false;
      setBusy( false );
    }
  }

  /** Settles a meeting from Google Calendar: its client, its support choice, and what became of it (#606). */
  async function settleGoogle( entry: NonNullable< StandupList[ 'to_settle' ] >[ number ], body: { client_site_id: string; off_support: boolean; status?: string } ) {
    if ( settling.current ) {
      return;
    }

    settling.current = true;
    setBusy( true );
    setNotice( '' );

    try {
      await api( `/google-meetings/${ entry.google_id }/settle`, { method: 'POST', body } );
      await load( true );
      setNotice( 'Settled.', 'ok' );
    } catch ( failure ) {
      setNotice( messageFor( failure, 'That meeting could not be settled.' ) );
    } finally {
      settling.current = false;
      setBusy( false );
    }
  }

  /**
   * Marks one outstanding requirement done, from the card that named it.
   *
   * The same route the panel uses, so the same capability decides it, and a
   * refusal is shown as it arrives rather than reworded. A kinder sentence here
   * would be this screen holding an opinion about permission, which is the one
   * thing it must not hold.
   */
  async function complete( itemId: string, version: number, requirement: Requirement, value: string, evidence: string ) {
    setBusy( true );
    setNotice( '' );

    try {
      await api( '/work-items/' + itemId + '/gate', {
        method: 'POST',
        // #736. The version the card showed, so a design approval from a stale card is refused.
        body: { requirement: requirement.id, value, evidence, record_version: version },
      } );

      // Reloaded rather than crossed off here. Whether that was the last thing
      // holding the work up is the server's answer, not this screen's.
      await load();
      setNotice( 'Recorded.', 'ok' );
    } catch ( failure ) {
      setNotice( messageFor( failure, 'That could not be recorded.' ) );
    } finally {
      setBusy( false );
    }
  }

  /** Arrow keys move between the tabs, as a tab list is expected to. */
  function onKey( event: KeyboardEvent< HTMLButtonElement >, index: number ) {
    const step = { ArrowRight: 1, ArrowLeft: -1, Home: -index, End: VIEWS.length - 1 - index }[ event.key ];

    if ( undefined === step ) {
      return;
    }

    event.preventDefault();
    const next = VIEWS[ ( index + step + VIEWS.length ) % VIEWS.length ];

    pick( next.id );
    tabs.current.get( next.id )?.focus();
  }

  function pick( next: StandupView ) {
    if ( next === view ) {
      return;
    }

    latest.current = next;
    setView( next );
    setState( 'loading' );
  }

  const cards = cardsFor( list, siteId );
  const toSettle = toSettleFor( list, siteId );

  function dismiss( card: StandupCard ) {
    setHidden( [ ...hidden, keyOf( card ) ] );
  }

  return (
    <>
      <header className="bwx-header" data-testid="bwx-standup-header">
        <span className="bwx-eyebrow">{ VIEWS.find( ( one ) => one.id === view )?.label }</span>

        <span className="bwx-mono" data-testid="bwx-standup-day">
          { viewRange( list?.today ?? '', view ) }
        </span>

        <span className="bwx-header-spacer" />

        { 0 < hidden.length && (
          <button
            type="button"
            className="bwx-button"
            data-variant="quiet"
            data-testid="bwx-standup-show-all"
            onClick={ () => setHidden( [] ) }
          >
            Show { hidden.length } hidden
          </button>
        ) }

        <button
          type="button"
          className="bwx-button"
          data-variant="quiet"
          data-testid="bwx-standup-refresh"
          onClick={ () => {
            setState( 'loading' );
            void load( true );
          } }
        >
          Refresh
        </button>

        <span className="bwx-mono" data-testid="bwx-standup-count">
          { cards.length } { 1 === cards.length ? 'thing' : 'things' }
        </span>
      </header>

      <div className="fk-tabs bwx-standup-views" role="tablist" aria-label="Which days to look at" data-testid="bwx-standup-views" style={ { margin: '12px 20px 0' } }>
        { VIEWS.map( ( one, index ) => (
          <button
            key={ one.id }
            ref={ ( element ) => {
              if ( element ) {
                tabs.current.set( one.id, element );
              } else {
                tabs.current.delete( one.id );
              }
            } }
            type="button"
            role="tab"
            id={ `bwx-standup-tab-${ one.id }` }
            aria-controls="bwx-standup-panel"
            className="fk-tab"
            aria-selected={ one.id === view }
            tabIndex={ one.id === view ? 0 : -1 }
            data-testid={ `bwx-standup-view-${ one.id }` }
            onClick={ () => pick( one.id ) }
            onKeyDown={ ( event ) => onKey( event, index ) }
          >
            { one.label }
          </button>
        ) ) }
      </div>

      <div id="bwx-standup-panel" role="tabpanel" aria-labelledby={ `bwx-standup-tab-${ view }` }>
      { '' !== notice && 'error' !== state && 'denied' !== state && (
        <div style={ { margin: '12px 20px 0' } }>
          <Notice said={ said } testId="bwx-standup-notice" onClose={ () => setSaid( NOTHING_SAID ) } />
        </div>
      ) }

      { 'loading' === state && <Screen state="loading" detail="Working out what needs attention." /> }

      { 'denied' === state && (
        <Screen
          state="denied"
          testId="bwx-standup-state-screen"
          detail="You are signed in, but not on any client whose work you may read. Ask for a membership, or for cross-client access."
        />
      ) }

      { 'error' === state && (
        <Screen
          state="error"
          testId="bwx-standup-state-screen"
          detail={ notice }
          action={
            <button
              type="button"
              className="bwx-button"
              onClick={ () => {
                setState( 'loading' );
                void load();
              } }
            >
              Try again
            </button>
          }
        />
      ) }

      { /*
          Meetings to settle (2026-09-24): ones that have happened, or happen
          today, that nobody has marked held, cancelled or a no-show. An admin
          or the meeting's host settles it here; an admin can also open the
          site's meetings.
       */ }
      { 'ready' === state && 0 < toSettle.length && (
        <section className="bwx-standup-diary bwx-standup-settle" data-testid="bwx-standup-settle">
          <p className="bwx-eyebrow">Meetings to settle</p>
          <ul className="bwx-diary-lines">
            { toSettle.map( ( entry ) => (
              <DiaryLine
                key={ entry.id }
                entry={ { ...entry, title: `${ entry.title } · ${ entry.date }` } }
                action={
                  fromGoogle( entry ) ? (
                    // #606. From Google Calendar: pick its client too.
                    entry.can_settle ? <GoogleSettle entry={ entry } statuses busy={ busy } onSettle={ ( body ) => void settleGoogle( entry, body ) } /> : undefined
                  ) : (
                  <span className="bwx-moves">
                    { entry.can_settle && SETTLE_AS.map( ( one ) => (
                      <button key={ one.status } type="button" className="bwx-button" data-size="sm" disabled={ busy } onClick={ () => void settle( entry, one.status ) }>
                        { one.label }
                      </button>
                    ) ) }
                    { forgeData()?.canManage && (
                      <a
                        className="bwx-button"
                        data-size="sm"
                        data-variant="quiet"
                        href={ `${ window.location.pathname }${ window.location.search }#screen=meetings&site=${ entry.site_id }` }
                        onClick={ ( event ) => {
                          // The app reads a link's screen once, on load.
                          event.preventDefault();
                          window.location.hash = `screen=meetings&site=${ entry.site_id }`;
                          window.location.reload();
                        } }
                      >
                        Open
                      </a>
                    ) }
                  </span>
                  )
                }
              />
            ) ) }
          </ul>
        </section>
      ) }

      { 'ready' === state && 0 === cards.length && (
        <Screen
          state="empty"
          testId="bwx-standup-state-screen"
          title={ ALL_SITES === siteId ? 'Nothing needs attention' : `Nothing for ${ label() } here.` }
          detail="Nothing is late, blocked, or waiting on anybody. This is worked out fresh each time, so it is genuinely clear rather than cleared."
        />
      ) }

      { 'ready' === state && 0 < cards.length && (
        <div className="bwx-standup" data-testid="bwx-standup">
          { SECTIONS.map( ( section ) => (
            <Section
              key={ section.id }
              id={ section.id }
              title={ section.title }
              blurb={ section.blurb }
              cards={ cardsIn( section, cards ) }
              view={ view }
              hidden={ hidden }
              busy={ busy }
              onDismiss={ dismiss }
              onOpen={ setOpened }
              onComplete={ complete }
              onShowAll={ () =>
                setHidden(
                  hidden.filter(
                    ( key ) => ! section.rules.includes( key.split( ':' )[ 0 ] as never )
                  )
                )
              }
            />
          ) ) }
        </div>
      ) }

      </div>

      { '' !== opened && (
        <ItemPanel
          itemId={ opened }
          stages={ stages }
          onClose={ () => setOpened( '' ) }
          onChanged={ () => void load() }
        />
      ) }
    </>
  );
}

/** Where the sections opened this visit are kept. */
const OPENED = 'bwx-forge-standup-open';

function openedSections(): string[] {
  try {
    const raw = window.sessionStorage.getItem( OPENED );
    const list: unknown = raw ? JSON.parse( raw ) : [];

    return Array.isArray( list ) ? list.filter( ( one ): one is string => 'string' === typeof one ) : [];
  } catch {
    return [];
  }
}

function wasOpened( id: string ): boolean {
  return openedSections().includes( id );
}

function rememberOpened( id: string, open: boolean ): void {
  try {
    const rest = openedSections().filter( ( one ) => one !== id );

    window.sessionStorage.setItem( OPENED, JSON.stringify( open ? [ ...rest, id ] : rest ) );
  } catch {
    // Storage refused: the section still opens, it just is not remembered.
  }
}

/** One section: everything true of one kind, and how much of it is hidden. */
function Section( {
  id,
  title,
  blurb,
  cards,
  hidden,
  busy,
  view,
  onDismiss,
  onOpen,
  onComplete,
  onShowAll,
}: {
  id: string;
  view: StandupView;
  title: string;
  blurb: string;
  cards: StandupCard[];
  hidden: string[];
  busy: boolean;
  onDismiss: ( card: StandupCard ) => void;
  onOpen: ( itemId: string ) => void;
  onComplete: Complete;
  onShowAll: () => void;
} ) {
  /*
   * Folded until asked. The count in the head is the whole truth of a
   * section, and a standup that opens on every card of every section is a
   * wall; a person opens the one they are about to talk through. What was
   * opened is kept for the visit, so moving between screens does not fold
   * it all back up.
   */
  const [ open, setOpen ] = useState( () => wasOpened( id ) );

  if ( 0 === cards.length ) {
    return null;
  }

  const shown = inOrder( cards ).filter( ( card ) => ! hidden.includes( keyOf( card ) ) );
  const away = cards.length - shown.length;

  return (
    <section className="bwx-standup-section" data-testid="bwx-standup-section" data-section={ id } data-open={ open ? 'true' : 'false' }>
      <div className="bwx-standup-section-head">
        <h2 className="bwx-standup-section-title">
          <button
            type="button"
            className="bwx-standup-section-toggle"
            data-testid="bwx-standup-section-toggle"
            aria-expanded={ open }
            onClick={ () => {
              setOpen( ! open );
              rememberOpened( id, ! open );
            } }
          >
            <span className="bwx-standup-section-caret" aria-hidden="true">{ open ? '▾' : '▸' }</span>
            { title }
          </button>
        </h2>

        { /*
           The real count, always. This is the sentence that makes dismissing a
           card safe: whatever anybody has tidied away, the number here is how
           much there actually is.
         */ }
        <span className="bwx-mono" data-testid="bwx-standup-section-count">
          { cards.length } { 1 === cards.length ? 'thing' : 'things' }
          { 0 < away ? ` · ${ away } hidden` : '' }
        </span>

        { 0 < away && (
          <button
            type="button"
            className="bwx-button"
            data-variant="quiet"
            data-testid="bwx-standup-section-show"
            onClick={ onShowAll }
          >
            Show
          </button>
        ) }
      </div>

      <p className="bwx-standup-blurb">{ blurb }</p>

      { open && (
        <ul className="bwx-standup-cards">
          { shown.map( ( card ) => (
            <Card
              key={ keyOf( card ) }
              card={ card }
              busy={ busy }
              view={ view }
              onDismiss={ () => onDismiss( card ) }
              onOpen={ onOpen }
              onComplete={ onComplete }
            />
          ) ) }
        </ul>
      ) }
    </section>
  );
}

/**
 * One thing needing attention, and what can be done about it from here (#171).
 *
 * Two actions, and each is only offered where it means something. A card about
 * a piece of work opens that work. A card about an outstanding requirement also
 * lists the requirements, because the shortest useful distance between finding
 * out something is missing and it not being missing any more is no distance at
 * all — and the alternative, going and finding the item on the board, is how a
 * list of things to do turns into a list of things to look at.
 *
 * Neither action is hidden from somebody who may not take it. Whether a person
 * may record a completion is a question with one answer and the server holds
 * it; this screen guessing would put a second answer next to it, and the two
 * would disagree the day either changed. So the control is drawn, the route
 * refuses whoever it refuses, and the refusal is shown in its own words.
 */
function Card( {
  card,
  busy,
  view,
  onDismiss,
  onOpen,
  onComplete,
}: {
  card: StandupCard;
  view: StandupView;
  busy: boolean;
  onDismiss: () => void;
  onOpen: ( itemId: string ) => void;
  onComplete: Complete;
} ) {
  const unmet = Array.isArray( card.detail?.unmet ) ? ( card.detail.unmet as Requirement[] ) : [];
  // A task shown under another reason still says what is outstanding, so its
  // list stays one Show away (2026-11-20).
  const detail = 'gate-unmet' !== card.rule && 0 < unmet.length
    ? [ cardDetail( card ), cardDetail( { ...card, rule: 'gate-unmet' } ) ].filter( ( part ) => '' !== part ).join( ' · ' )
    : cardDetail( card );
  const isWork = 'work_item' === card.subject_type;
  // The task's other reasons. Pending is left out: the line above already
  // says what is outstanding, and Show lists it.
  const also = ( card.also ?? [] ).filter( ( rule ) => 'gate-unmet' !== rule );
  // #490. Whose it is, by the name the Client picker uses; a dash for no one client.
  const { label } = useClientChoice();
  const site = siteOf( card );
  const client = '' === site ? '' : label( site );
  const priority = String( card.detail?.priority ?? '' );
  // #420. Who it waits on, for our own people: the names only come to them.
  const names = card.detail?.seat_names as Record< string, string > | undefined;
  // #455. A recurring task has people rather than seats: it waits on them.
  const assignees = Array.isArray( card.detail?.assignees ) ? ( card.detail.assignees as string[] ) : [];
  const chorePeople = assignees.map( ( id ) => names?.[ id ] ?? 'Somebody' ).join( ', ' );
  let waiting: string | null = null;
  if ( isWork && names && card.detail?.chore ) {
    waiting = '' === chorePeople ? null : chorePeople;
  } else if ( isWork && names ) {
    waiting = waitingOn( { stage: String( card.detail?.stage ?? '' ), prior_stage: String( card.detail?.prior_stage ?? '' ), ...( card.detail?.seats as Seated ) }, names );
  }
  // #508. The days somebody is over, each with the tasks that fill it.
  const over = overDays( card );
  // The outstanding list starts folded (Luke, 2026-09-20): the card says how
  // many, and Show opens them. A page of every requirement on every item was
  // a page nobody read.
  const [ shown, setShown ] = useState( false );

  return (
    <li
      className="bwx-standup-card"
      data-testid="bwx-standup-card"
      data-rule={ card.rule }
      data-subject={ card.subject_id }
      data-tone={ ruleTone( card.rule ) }
    >
      <div className="bwx-standup-card-head">
        <span className="bwx-chip" data-rule={ card.rule }>
          { 'today' !== view && 'due-today' === card.rule ? 'Due' : ruleWord( card.rule ) }
        </span>
      </div>

      <strong className="bwx-standup-card-title">{ cardTitle( card ) }</strong>

      { /* #571. What the client review would otherwise have lost. */ }
      { isClientReview( card ) && ( true === card.detail?.returned || true === card.detail?.overdue ) && (
        <span data-testid="bwx-standup-client-tags">
          { true === card.detail?.returned && <Tag tone="warn">Sent back</Tag> }
          { true === card.detail?.overdue && <Tag tone="danger">Overdue</Tag> }
        </span>
      ) }

      <span className="bwx-standup-client" data-testid="bwx-standup-client">
        { '' === client ? '—' : client }
      </span>

      { /* #483. Its priority, in a column of its own beside who it waits on; only work has one. */ }
      { isWork && (
        <span className="bwx-standup-priority" data-testid="bwx-standup-priority" data-priority={ priority }>
          { '' === priority ? '—' : <Tag tone={ PRIORITY_TONE[ priority ] ?? 'neutral' }>{ priority }</Tag> }
        </span>
      ) }

      { null !== waiting && (
        <span className="bwx-standup-waiting" data-testid="bwx-standup-waiting">
          Waiting on <strong>{ waiting }</strong>
        </span>
      ) }

      { ( '' !== detail || 0 < also.length ) && (
        <span className="bwx-standup-card-detail">
          { detail }
          { ( 0 < unmet.length || 0 < over.length || 0 < also.length ) && (
            <button
              type="button"
              className="bwx-standup-show"
              data-testid="bwx-standup-show"
              aria-expanded={ shown }
              onClick={ () => setShown( ! shown ) }
            >
              { shown ? 'Hide' : 'Show' }
            </button>
          ) }
        </span>
      ) }

      { /*
         The same list the panel draws, from the same component, so a
         requirement reads and behaves identically wherever somebody meets it.
         Field requirements come out as instructions rather than controls in
         there, which is what sends somebody to Open — exactly as it should.
       */ }
      { shown && ( 0 < also.length || 0 < unmet.length ) && (
        <div className="bwx-standup-more">
          { /* The task's other reasons, behind Show with the rest (2026-11-20). */ }
          { 0 < also.length && (
            <p className="bwx-standup-also" data-testid="bwx-standup-also">
              { `Also ${ also.map( ( rule ) => ruleWord( rule ).toLowerCase() ).join( ', ' ) }` }
            </p>
          ) }

          { 0 < unmet.length && (
            <GateList
              heading="Outstanding"
              readiness={ { unmet, checks: [] } }
              records={ {} }
              busy={ busy }
              onComplete={ ( requirement, value, evidence ) =>
                onComplete( card.subject_id, Number( card.detail?.record_version ?? 0 ), requirement, value, evidence )
              }
            />
          ) }
        </div>
      ) }

      { shown && 0 < over.length && (
        <div className="bwx-standup-over" data-testid="bwx-standup-over-days">
          { over.map( ( day ) => (
            <div key={ day.date } className="bwx-standup-over-day">
              <p className="bwx-standup-over-when">{ overDayText( day ) }</p>
              <ul>
                { day.tasks.map( ( task, at ) => (
                  <li key={ `${ task.item_id }:${ at }` }>
                    { /* Work opens in the panel; a meeting has nothing to open here. */ }
                    { task.item_id.startsWith( 'wrk_' ) ? (
                      <button type="button" className="bwx-standup-show" onClick={ () => onOpen( task.item_id ) }>
                        { task.title }
                      </button>
                    ) : (
                      <span>{ task.title }</span>
                    ) }
                    <span className="bwx-mono">{ durationLabel( task.hours ) }</span>
                  </li>
                ) ) }
              </ul>
            </div>
          ) ) }
          <a
            className="bwx-standup-show"
            data-testid="bwx-standup-capacity"
            href={ `${ window.location.pathname }${ window.location.search }#screen=capacity&person=${ card.subject_id }` }
            onClick={ ( event ) => {
              // The app reads a link's screen once, on load.
              event.preventDefault();
              window.location.hash = `screen=capacity&person=${ card.subject_id }`;
              window.location.reload();
            } }
          >
            See their capacity
          </a>
        </div>
      ) }

      { /* Hide beside Open, both in the card's top right corner (2026-09-19). */ }
      <div className="bwx-standup-card-actions">
        <button
          type="button"
          className="bwx-standup-dismiss"
          data-testid="bwx-standup-dismiss"
          aria-label={ `Hide ${ cardTitle( card ) } until this page is reloaded` }
          onClick={ onDismiss }
        >
          Hide
        </button>
        { isWork && (
          <button
            type="button"
            className="bwx-button"
            data-variant="quiet"
            data-testid="bwx-standup-open"
            aria-label={ `Open ${ cardTitle( card ) }` }
            onClick={ () => onOpen( card.subject_id ) }
          >
            Open
          </button>
        ) }
      </div>
    </li>
  );
}
