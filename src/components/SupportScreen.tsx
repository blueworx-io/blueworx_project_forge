import { useEffect, useRef, useState } from 'react';
import { alphabetical } from '../alphabetical.mjs';
import { ledgerLines } from '../ledgerLines.mjs';
import { csvText, fileName, statementRows } from '../hoursExport.mjs';
import { downloadText } from '../download';
import { LifeBuoy, Receipt } from 'lucide-react';
import type { LedgerEntry, PlanChangeRow, SupportAnswer, SupportExportAnswer, SupportOffer, SupportPeriod, SupportPreview, SupportState, SupportSummaryAnswer, SupportSummaryRow } from '../types';
import { api, forgeData, isDenied, messageFor } from '../api';
import { useLiveReload } from '../live';
import { Button, DataView, EmptyState, Field, Modal, Panel, Select, Stat, Tag, TextArea, TextInput } from '../kit';
import type { Column } from '../kit';
import type { Subscription } from '../types';
import { hoursLabel, priceLabel } from './PackagesScreen';
import { ALL_SITES } from '../sites';
import { useClientChoice } from '../ClientChoice';
import { failed, NOTHING_SAID, Notice, ok, Screen } from './States';
import type { Said } from './States';

/**
 * A site's support (PR 5 of spec 2026-09-16), in the app: what it is on,
 * every period it has been in, every hour it has, and the six things that
 * can be done to it. Reads and writes `/client-sites/<id>/support` and
 * nothing else; the admin page stays beside it until every screen has moved.
 *
 * Two rules from the admin page are kept whole. COMM-2: the sum somebody
 * agrees to is the sum the ledger receives, so the assign form shows the
 * server's own preview and cannot be saved until it has. COMM-4: nothing
 * here voids hours — suspending and cancelling leave the balance alone, and
 * taking hours away is an adjustment with a reason on it.
 */

/** What a period's state means, toned as the admin page tones it: nothing is danger. */
function stateTag( state: SupportState ) {
  return <Tag tone={ 'active' === state ? 'ok' : 'neutral' }>{ STATE_LABELS[ state ] ?? state }</Tag>;
}

/** `Commerce\Support::label()`, for a period's own state; the position carries its label from the server. */
const STATE_LABELS: Record< SupportState, string > = {
  none: 'No support package',
  scheduled: 'Starts later',
  active: 'On support',
  suspended: 'Suspended',
  lapsed: 'Lapsed — hours frozen, pending renewal',
};

/** What each kind of ledger entry is, in words. The raw kind stands in for one not named here. */
const ENTRY_LABELS: Record< string, string > = {
  'allocation': 'Package hours',
  'top-up': 'Bought hours',
  'work-reservation': 'Work reserved',
  'work-usage': 'Work done',
  'work-release': 'Work released',
  'meeting-reservation': 'Meeting reserved',
  'meeting-usage': 'Meeting held',
  'meeting-release': 'Meeting released',
  'adjustment': 'Adjustment',
  'expiry': 'Expired',
  'rollover': 'Carried over',
};

/** A line on the ledger table (#568): an entry, or a task or meeting with its entries folded under it. */
type LedgerLine = {
  id: string;
  key: string;
  when: string;
  hours: number;
  event_type?: string;
  label?: string;
  about?: string;
  reason?: string;
  history: LedgerEntry[];
};

/** +5 → "+5h", −2 → "-2h": the sign is the point of a ledger line. */
function signedHours( value: number ): string {
  return `${ 0 <= value ? '+' : '' }${ hoursLabel( value ) }`;
}

/** The number itself, for a test to read without parsing the label. */
function plain( value: number ): string {
  return String( Number( value.toFixed( 2 ) ) );
}

function today(): string {
  return new Date().toISOString().slice( 0, 10 );
}

export function SupportScreen() {
  // The client is the top bar's (#402). All clients is the summary table.
  const { siteId, setSiteId, label } = useClientChoice();
  // #406. A Manager reads the hours; changing them is the administrator's.
  const admin = forgeData()?.canManage ?? false;
  const [ answer, setAnswer ] = useState< SupportAnswer | null >( null );
  const [ summary, setSummary ] = useState< SupportSummaryAnswer | null >( null );
  const [ state, setState ] = useState< 'loading' | 'ready' | 'denied' | 'error' >( 'loading' );
  // The last site asked for; an answer for another is dropped (#402).
  const latest = useRef( '' );
  const [ notice, setNotice ] = useState< Said >( NOTHING_SAID );
  const [ panel, setPanel ] = useState< 'assign' | 'topup' | 'adjust' | 'suspend' | 'export' | null >( null );
  const [ busy, setBusy ] = useState( false );

  /** A write's answer is the whole picture, so it is shown rather than re-read. */
  function landed( fresh: SupportAnswer, said = '' ) {
    // Another client was picked while this was saving: its answer is not for this screen.
    if ( fresh.site.id !== latest.current ) {
      return;
    }

    setAnswer( fresh );
    setPanel( null );
    setNotice( '' === said ? NOTHING_SAID : ok( said ) );
  }

  async function load( id: string = siteId ) {
    setNotice( NOTHING_SAID );
    latest.current = id;

    try {
      if ( ALL_SITES === id ) {
        const every = await api< SupportSummaryAnswer >( '/support-summary' );

        if ( id === latest.current ) {
          setSummary( every );
          setAnswer( null );
          setState( 'ready' );
        }

        return;
      }

      const fresh = await api< SupportAnswer >( `/client-sites/${ id }/support` );

      if ( id !== latest.current ) {
        return;
      }

      setAnswer( fresh );
      setSummary( null );
      setState( 'ready' );
    } catch ( error ) {
      if ( id !== latest.current ) {
        return;
      }

      setState( isDenied( error ) ? 'denied' : 'error' );
      setNotice( failed( messageFor( error, 'The site\'s support could not be read.' ) ) );
    }
  }

  // Each client picked in the top bar reads afresh, with no form left open.
  useEffect( () => {
    /* eslint-disable react-hooks/set-state-in-effect */
    setPanel( null );
    setState( 'loading' );
    /* eslint-enable react-hooks/set-state-in-effect */
    void load( siteId );
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [ siteId ] );

  useLiveReload( () => load() );

  /** One dated action from today, after a question: resume and cancel need no form. */
  async function act( path: 'resume' | 'cancel', question: string, said: string, fallback: string ) {
    if ( ! window.confirm( question ) ) {
      return;
    }

    setBusy( true );
    setNotice( NOTHING_SAID );

    try {
      landed( await api< SupportAnswer >( `/client-sites/${ siteId }/support/${ path }`, { method: 'POST', body: { from: today() } } ), said );
    } catch ( error ) {
      setNotice( failed( messageFor( error, fallback ) ) );
    } finally {
      setBusy( false );
    }
  }

  const periodColumns: Column< SupportPeriod >[] = [
    { key: 'from', label: 'From', mono: true, width: 120, render: ( p ) => p.starts_on },
    { key: 'to', label: 'To', mono: true, width: 120, render: ( p ) => p.ends_on || '—' },
    { key: 'state', label: 'Position', width: 140, render: ( p ) => stateTag( p.state ) },
    { key: 'package', label: 'Package', wrap: true, render: ( p ) => ( p.package_name ? `${ p.package_name } v${ p.package_version }` : '—' ) },
    { key: 'hours', label: 'Hours granted', mono: true, align: 'right', width: 120, render: ( p ) => hoursLabel( p.hours_granted ) },
    { key: 'ended', label: 'Why it ended', wrap: true, render: ( p ) => p.ended_because || '—' },
  ];

  // #568. One line per task or meeting, its reserved / released / done
  // entries folded under it; the hours are those entries added up.
  const ledgerColumns: Column< LedgerLine >[] = [
    { key: 'when', label: 'When', mono: true, width: 120, render: ( e ) => e.when },
    { key: 'what', label: 'What', width: 160, render: ( e ) => e.label ?? ENTRY_LABELS[ e.event_type ?? '' ] ?? e.event_type },
    { key: 'hours', label: 'Hours', mono: true, align: 'right', width: 90, render: ( e ) => <span data-testid="bwx-ledger-hours" data-hours={ plain( e.hours ) }>{ signedHours( e.hours ) }</span> },
    // What it was for: the meeting or task it names, and the reason given, where there was one (2026-09-20).
    {
      key: 'why',
      label: 'What for',
      wrap: true,
      render: ( e ) => (
        <>
          { [ e.about, e.reason ].filter( Boolean ).join( ' · ' ) || '—' }
          { 1 < e.history.length && (
            <details className="bwx-ledger-history" data-testid="bwx-ledger-history">
              <summary>{ `History, ${ e.history.length } entries` }</summary>
              <ul>
                { e.history.map( ( one ) => (
                  <li key={ one.id }>
                    <span className="fk-mono">{ one.when }</span>
                    { ` ${ ENTRY_LABELS[ one.event_type ] ?? one.event_type } ` }
                    <span className="fk-mono">{ signedHours( one.hours ) }</span>
                    { one.reason ? ` · ${ one.reason }` : '' }
                  </li>
                ) ) }
              </ul>
            </details>
          ) }
        </>
      ),
    },
  ];

  const position = answer?.position ?? null;
  const covered = position && 'none' !== position.state && 'lapsed' !== position.state;

  return (
    <div className="bwx-support" data-testid="bwx-support">
      { 'loading' === state && <Screen state="loading" testId="bwx-support-state-screen" /> }
      { 'denied' === state && <Screen state="denied" testId="bwx-support-state-screen" detail="A site's support is configuration, and configuration is the administrator's." /> }
      { 'error' === state && <Screen state="error" testId="bwx-support-state-screen" detail={ notice.text } /> }

      { 'ready' === state && ALL_SITES === siteId && summary && <Summary rows={ summary.sites } label={ label } onPick={ setSiteId } /> }

      { 'ready' === state && ALL_SITES !== siteId && answer && position && (
        <>
          <Notice said={ notice } testId="bwx-support-notice" />

          <Panel
            title="Position"
            right={ admin && (
              <div className="bwx-moves">
                { /*
                   * In every state, as the admin page offers it: a covered
                   * site can change package mid-term, and what that means
                   * for the running period is the domain's decision.
                   */ }
                <Button size="sm" data-testid="bwx-support-assign" disabled={ busy } onClick={ () => setPanel( 'assign' ) }>
                  { covered ? 'Change package' : 'Assign a package' }
                </Button>
                { covered && 'suspended' === position.state && (
                  <Button size="sm" variant="secondary" data-testid="bwx-support-resume" disabled={ busy } onClick={ () => void act( 'resume', `Put ${ answer.site.name } back on support from today?`, 'Back on support.', 'That site could not be resumed.' ) }>
                    Resume
                  </Button>
                ) }
                { covered && 'suspended' !== position.state && (
                  <Button size="sm" variant="secondary" data-testid="bwx-support-suspend" disabled={ busy } onClick={ () => setPanel( 'suspend' ) }>
                    Suspend
                  </Button>
                ) }
                { covered && (
                  <Button size="sm" variant="danger" data-testid="bwx-support-cancel" disabled={ busy } onClick={ () => void act( 'cancel', `Cancel ${ answer.site.name }'s support from today? The hours it has stay on the ledger.`, 'Cancelled. The remaining hours are untouched — write them off with an adjustment if that is what was agreed.', 'That site\'s support could not be cancelled.' ) }>
                    Cancel
                  </Button>
                ) }
                <Button size="sm" variant="secondary" data-testid="bwx-support-top-up" disabled={ busy } onClick={ () => setPanel( 'topup' ) }>
                  Sell hours
                </Button>
                <Button size="sm" variant="secondary" data-testid="bwx-support-adjust" disabled={ busy } onClick={ () => setPanel( 'adjust' ) }>
                  Adjust
                </Button>
              </div>
            ) }
          >
            <div className="bwx-support-position">
              <Stat
                label="Position"
                tone={ position.may_use_hours ? 'ok' : 'neutral' }
                value={
                  <span data-testid="bwx-support-state" data-state={ position.state }>
                    { position.label }
                  </span>
                }
                sub={ position.may_use_hours ? 'Hours can be spent.' : 'Hours cannot be spent.' }
              />
              <Stat
                label="Hours left"
                value={
                  <span className="fk-mono" data-testid="bwx-support-balance" data-balance={ plain( position.balance ) }>
                    { hoursLabel( position.balance ) }
                  </span>
                }
                sub={ position.covered_until ? `Covered until ${ position.covered_until }.` : 'No end date on the record.' }
              />
            </div>
          </Panel>

          { admin && <SureCartLink key={ `${ siteId }:${ answer.surecart_ref ?? '' }` } siteId={ siteId } current={ answer.surecart_ref ?? '' } covered={ Boolean( covered ) } disabled={ busy } onSaved={ landed } /> }

          { answer.minimum_term?.started_on && (
            <p className="bwx-hint" data-testid="bwx-support-minimum-term">
              { answer.minimum_term.can_cancel
                ? `The six-month minimum term, from ${ answer.minimum_term.started_on }, has passed.`
                : answer.minimum_term.reason }
            </p>
          ) }

          { ( answer.plan_changes ?? [] ).length > 0 && (
            <Panel title="Changes of plan" flush>
              <PlanChanges changes={ answer.plan_changes ?? [] } />
            </Panel>
          ) }

          <Panel title="Every period" flush>
            <DataView< SupportPeriod >
              bare
              fixed
              columns={ periodColumns }
              rows={ answer.periods }
              sortable={ false }
              empty={ <EmptyState icon={ LifeBuoy } dense title="Never on a package" body="This site has never been on a package." /> }
              footer={ `${ answer.periods.length } ${ 1 === answer.periods.length ? 'period' : 'periods' }, oldest first` }
              testId="bwx-support-periods"
            />
          </Panel>

          <Panel
            title="Every hour"
            flush
            right={ (
              <Button size="sm" variant="secondary" data-testid="bwx-support-export" onClick={ () => setPanel( 'export' ) }>
                Export CSV
              </Button>
            ) }
          >
            <DataView< LedgerLine >
              bare
              fixed
              columns={ ledgerColumns }
              rows={ ledgerLines( answer.ledger ) as LedgerLine[] }
              sortable={ false }
              empty={ <EmptyState icon={ Receipt } dense title="Nothing on the ledger" body="Nothing has happened to this site's hours yet." /> }
              footer={ `Left: ${ hoursLabel( position.balance ) }` }
              testId="bwx-support-ledger"
            />
          </Panel>

          { 'assign' === panel && <AssignForm siteId={ siteId } packages={ answer.packages } changing={ Boolean( covered ) } onClose={ () => setPanel( null ) } onSaved={ landed } /> }
          { 'topup' === panel && <TopUpForm siteId={ siteId } onClose={ () => setPanel( null ) } onSaved={ landed } /> }
          { 'adjust' === panel && <AdjustForm siteId={ siteId } onClose={ () => setPanel( null ) } onSaved={ landed } /> }
          { 'suspend' === panel && <SuspendForm siteId={ siteId } onClose={ () => setPanel( null ) } onSaved={ landed } /> }
          { 'export' === panel && <ExportDialog siteId={ siteId } onClose={ () => setPanel( null ) } /> }
        </>
      ) }
    </div>
  );
}

/** #687. Each change of plan and what it did to the year's hours, newest first. */
function PlanChanges( { changes }: { changes: PlanChangeRow[] } ) {
  return (
    <ul className="bwx-plan-changes" data-testid="bwx-support-plan-changes">
      { changes.map( ( change ) => (
        <li key={ change.id } data-testid="bwx-support-plan-change" data-kind={ change.kind }>
          <span className="fk-mono">{ change.effective_on }</span> { change.reason }
          { change.settle_hours > 0 && undefined !== change.settle_amount && undefined !== change.currency && (
            <strong data-testid="bwx-support-plan-settle">{ ` To settle: ${ priceLabel( change.settle_amount, change.currency ) } for ${ hoursLabel( change.settle_hours ) } used beyond the new total.` }</strong>
          ) }
        </li>
      ) ) }
    </ul>
  );
}

/**
 * #687. Which SureCart subscription pays for the site's support. Once it is
 * linked, a change of plan in SureCart changes the hours here by itself.
 */
function SureCartLink( { siteId, current, covered, disabled, onSaved }: { siteId: string; current: string; covered: boolean; disabled: boolean; onSaved: Saved } ) {
  const [ subscriptions, setSubscriptions ] = useState< Subscription[] >( [] );
  const [ chosen, setChosen ] = useState( current );
  const [ notice, setNotice ] = useState< Said >( NOTHING_SAID );

  useEffect( () => {
    let live = true;

    api< { subscriptions: Subscription[] } >( '/subscriptions' )
      .then( ( answer ) => live && setSubscriptions( answer.subscriptions ) )
      .catch( () => undefined );

    return () => {
      live = false;
    };
  }, [] );

  // Shown for lapsed support too when a link is still saved, so it can be cleared.
  if ( ! covered && ! current ) {
    return null;
  }

  async function save() {
    setNotice( NOTHING_SAID );

    try {
      onSaved( await api< SupportAnswer >( `/client-sites/${ siteId }/support/surecart`, { method: 'POST', body: { subscription: chosen } } ), chosen ? 'Linked to SureCart.' : 'Unlinked from SureCart.' );
    } catch ( error ) {
      setNotice( failed( messageFor( error, 'That could not be linked.' ) ) );
    }
  }

  return (
    <Panel title="SureCart subscription">
      <Notice said={ notice } />
      <Field label="Paid for by" help="A change of plan in SureCart then changes this site's hours by itself.">
        { ( id ) => (
          <Select
            id={ id }
            data-testid="bwx-support-surecart"
            value={ chosen }
            options={ [
              { value: '', label: 'Not linked' },
              // A subscription SureCart has ended is not in the active list, but the
              // link is still saved, and must be shown so it can be kept or cleared.
              ...( current && ! subscriptions.some( ( one ) => `${ one.connection_id }:${ one.external_id }` === current )
                ? [ { value: current, label: 'Linked subscription (no longer active in SureCart)' } ]
                : [] ),
              ...subscriptions.map( ( one ) => ( { value: `${ one.connection_id }:${ one.external_id }`, label: `${ one.customer_name } — ${ one.product_name }` } ) ),
            ] }
            onChange={ ( event ) => setChosen( event.target.value ) }
          />
        ) }
      </Field>
      <Button size="sm" variant="secondary" data-testid="bwx-support-surecart-save" disabled={ disabled || chosen === current } onClick={ () => void save() }>
        Save
      </Button>
    </Panel>
  );
}

/**
 * Every client's hours on one table (#402): what each is on, what this
 * period gave, what is spent and what is left. A row opens that client.
 */
function Summary( { rows, label, onPick }: { rows: SupportSummaryRow[]; label: ( id?: string ) => string; onPick: ( id: string ) => void } ) {
  const columns: Column< SupportSummaryRow & { id: string } >[] = [
    {
      key: 'client',
      label: 'Client',
      wrap: true,
      sortBy: ( r ) => label( r.site_id ) || r.client_name,
      render: ( r ) => (
        <span data-testid="bwx-support-summary-row" data-site={ r.site_id }>
          { label( r.site_id ) || r.client_name || r.site_name }
        </span>
      ),
    },
    { key: 'package', label: 'Package', wrap: true, sortBy: ( r ) => r.package_name, render: ( r ) => ( r.package_name ? `${ r.package_name } v${ r.package_version }` : '—' ) },
    { key: 'hours', label: 'Hours this period', mono: true, align: 'right', width: 150, sortBy: ( r ) => r.hours, render: ( r ) => ( 0 < r.hours ? hoursLabel( r.hours ) : '—' ) },
    {
      key: 'used',
      label: 'Used',
      mono: true,
      align: 'right',
      width: 150,
      sortBy: ( r ) => r.used,
      render: ( r ) => (
        <span className="bwx-support-sum-used">
          { 0 < r.hours && (
            <span className="bwx-support-sum-track" aria-hidden="true">
              <span style={ { width: `${ Math.min( 100, ( r.used / r.hours ) * 100 ) }%` } } />
            </span>
          ) }
          <span data-testid="bwx-support-summary-used" data-used={ plain( r.used ) }>{ hoursLabel( r.used ) }</span>
        </span>
      ),
    },
    {
      key: 'left',
      label: 'Left',
      mono: true,
      align: 'right',
      width: 100,
      sortBy: ( r ) => r.left,
      render: ( r ) => (
        <span className="bwx-support-sum-left" data-low={ r.left <= 0 ? 'true' : undefined } data-testid="bwx-support-summary-left" data-left={ plain( r.left ) }>
          { hoursLabel( r.left ) }
        </span>
      ),
    },
    { key: 'status', label: 'Status', width: 170, sortBy: ( r ) => r.state, render: ( r ) => <Tag tone={ 'active' === r.state ? 'ok' : 'neutral' }>{ r.label }</Tag> },
  ];

  return (
    <Panel title="Every client's hours" flush>
      <DataView< SupportSummaryRow & { id: string } >
        bare
        columns={ columns }
        rows={ rows.map( ( r ) => ( { ...r, id: r.site_id } ) ) }
        empty={ <EmptyState icon={ LifeBuoy } dense title="No clients yet" body="Add a client and a site, and its hours show here." /> }
        footer={ `${ rows.length } ${ 1 === rows.length ? 'site' : 'sites' }. Pick one to see its periods and ledger.` }
        onRowClick={ ( row ) => onPick( row.site_id ) }
        testId="bwx-support-summary"
      />
      <p className="bwx-support-sum-note" data-testid="bwx-support-summary-note">
        Left is today&apos;s balance, including any top-ups or adjustments.
      </p>
    </Panel>
  );
}

type Saved = ( answer: SupportAnswer, said?: string ) => void;

/**
 * Putting the site on a package. The sum is the server's, asked for on every
 * change and shown before Save is possible, so what is agreed to and what
 * the ledger receives are one figure (COMM-2).
 */
function AssignForm( { siteId, packages, changing, onClose, onSaved }: { siteId: string; packages: SupportOffer[]; changing: boolean; onClose: () => void; onSaved: Saved } ) {
  const [ version, setVersion ] = useState( '' );
  const [ from, setFrom ] = useState( today() );
  const [ until, setUntil ] = useState( '' );
  const [ note, setNote ] = useState( '' );
  const [ preview, setPreview ] = useState< SupportPreview | null >( null );
  const [ previewing, setPreviewing ] = useState( '' );
  const [ notice, setNotice ] = useState( '' );
  const [ busy, setBusy ] = useState( false );
  // Answers can land out of order; only the one for the latest ask is shown.
  const asked = useRef( 0 );

  useEffect( () => {
    const sequence = asked.current + 1;
    asked.current = sequence;

    // eslint-disable-next-line react-hooks/set-state-in-effect
    setPreview( null );

    if ( '' === version ) {
      setPreviewing( '' );

      return;
    }

    setPreviewing( 'Working out what this would grant…' );

    const query = new URLSearchParams( { package_version: version, from, until } );

    api< SupportPreview >( `/client-sites/${ siteId }/support/preview?${ query.toString() }` )
      .then( ( sum ) => {
        if ( sequence === asked.current ) {
          setPreview( sum );
          setPreviewing( '' );
        }
      } )
      .catch( ( error: unknown ) => {
        if ( sequence === asked.current ) {
          setPreviewing( messageFor( error, 'That could not be worked out.' ) );
        }
      } );
  }, [ siteId, version, from, until ] );

  async function save() {
    setBusy( true );
    setNotice( '' );

    try {
      onSaved(
        await api< SupportAnswer >( `/client-sites/${ siteId }/support`, { method: 'POST', body: { package_version: version, starts_on: from, ends_on: until, note } } ),
        'Assigned. The hours are on the ledger below.'
      );
    } catch ( error ) {
      setNotice( messageFor( error, 'That site could not be put on the package.' ) );
    } finally {
      setBusy( false );
    }
  }

  const line = preview
    ? `${ hoursLabel( preview.hours ) } for ${ priceLabel( preview.price, preview.currency ) }, until ${ preview.ends_on }${ preview.prorated ? ', pro-rated to that date' : '' }`
    : previewing;

  return (
    <Modal
      title={ changing ? 'Change package' : 'Assign a package' }
      width={ 560 }
      testId="bwx-support-assign-form"
      onClose={ onClose }
      footer={
        <div className="bwx-moves">
          <Button data-testid="bwx-support-assign-save" disabled={ busy || null === preview } onClick={ () => void save() }>
            { preview ? `Assign ${ hoursLabel( preview.hours ) }` : 'Assign' }
          </Button>
          <Button variant="ghost" data-testid="bwx-support-assign-cancel" onClick={ onClose }>
            Cancel
          </Button>
        </div>
      }
    >
      { '' !== notice && (
        <p className="bwx-notice" data-testid="bwx-support-assign-notice" role="status">
          { notice }
        </p>
      ) }

      { 0 === packages.length ? (
        <EmptyState icon={ Receipt } dense title="Nothing to put it on" body="There are no packages on offer. Add one on the Packages screen first." />
      ) : (
        <>
          <Field label="Package" required>
            { ( id ) => (
              <Select
                id={ id }
                data-testid="bwx-support-assign-package"
                value={ version }
                onChange={ ( event ) => setVersion( event.target.value ) }
                options={ [
                  { value: '', label: 'Choose a package' },
                  ...alphabetical( packages, 'name' ).map( ( one ) => ( {
                    value: one.current.id,
                    label: `${ one.name } — ${ hoursLabel( one.current.hours ) } for ${ one.current.validity_months } months, ${ priceLabel( one.current.price, one.current.currency ) }`,
                  } ) ),
                ] }
              />
            ) }
          </Field>
          <Field label="From" required>
            { ( id ) => <TextInput id={ id } type="date" data-testid="bwx-support-assign-from" value={ from } onChange={ ( event ) => setFrom( event.target.value ) } /> }
          </Field>
          <Field label="Aligned to a renewal date" help="Leave empty for a full term. Set a date to align this client with a shared renewal, and the hours and price are pro-rated to it.">
            { ( id ) => <TextInput id={ id } type="date" data-testid="bwx-support-assign-until" value={ until } onChange={ ( event ) => setUntil( event.target.value ) } /> }
          </Field>
          <Field label="Note">
            { ( id ) => <TextArea id={ id } rows={ 3 } maxLength={ 2000 } data-testid="bwx-support-assign-note" value={ note } onChange={ ( event ) => setNote( event.target.value ) } /> }
          </Field>
          <p className="bwx-hint" data-testid="bwx-support-assign-preview" role="status" aria-live="polite">
            { '' === line ? 'Choose a package to see what it would grant.' : line }
          </p>
        </>
      ) }
    </Modal>
  );
}

/** Selling hours on top of the package. They last a year and are spent last (COMM-4). */
function TopUpForm( { siteId, onClose, onSaved }: { siteId: string; onClose: () => void; onSaved: Saved } ) {
  const [ hours, setHours ] = useState( '' );
  const [ reason, setReason ] = useState( '' );
  const [ notice, setNotice ] = useState( '' );
  const [ busy, setBusy ] = useState( false );

  async function save() {
    setBusy( true );
    setNotice( '' );

    try {
      onSaved(
        await api< SupportAnswer >( `/client-sites/${ siteId }/support/top-up`, { method: 'POST', body: { hours: Number( hours ) || 0, reason } } ),
        'Hours added. They last twelve months.'
      );
    } catch ( error ) {
      setNotice( messageFor( error, 'Those hours could not be added.' ) );
    } finally {
      setBusy( false );
    }
  }

  return (
    <Modal
      title="Sell more hours"
      testId="bwx-support-topup-form"
      onClose={ onClose }
      footer={
        <div className="bwx-moves">
          <Button data-testid="bwx-support-topup-save" disabled={ busy } onClick={ () => void save() }>
            Add hours
          </Button>
          <Button variant="ghost" data-testid="bwx-support-topup-cancel" onClick={ onClose }>
            Cancel
          </Button>
        </div>
      }
    >
      { '' !== notice && (
        <p className="bwx-notice" data-testid="bwx-support-topup-notice" role="status">
          { notice }
        </p>
      ) }

      <Field label="Hours" required help="Bought hours last twelve months from today, and are used after the package's own (COMM-4).">
        { ( id ) => <TextInput id={ id } type="number" min="0.25" step="0.25" inputMode="decimal" data-testid="bwx-support-topup-hours" value={ hours } onChange={ ( event ) => setHours( event.target.value ) } /> }
      </Field>
      <Field label="What was bought">
        { ( id ) => <TextInput id={ id } maxLength={ 500 } data-testid="bwx-support-topup-reason" value={ reason } onChange={ ( event ) => setReason( event.target.value ) } /> }
      </Field>
    </Modal>
  );
}

/** Correcting the record, in either direction, with the reason the client will see (CAP-3). */
function AdjustForm( { siteId, onClose, onSaved }: { siteId: string; onClose: () => void; onSaved: Saved } ) {
  const [ hours, setHours ] = useState( '' );
  const [ reason, setReason ] = useState( '' );
  const [ notice, setNotice ] = useState( '' );
  const [ busy, setBusy ] = useState( false );

  async function save() {
    setBusy( true );
    setNotice( '' );

    try {
      onSaved(
        await api< SupportAnswer >( `/client-sites/${ siteId }/support/adjust`, { method: 'POST', body: { hours: Number( hours ) || 0, reason } } ),
        'Adjusted. The reason is on the entry.'
      );
    } catch ( error ) {
      setNotice( messageFor( error, 'That adjustment could not be made.' ) );
    } finally {
      setBusy( false );
    }
  }

  return (
    <Modal
      title="Correct the record"
      testId="bwx-support-adjust-form"
      onClose={ onClose }
      footer={
        <div className="bwx-moves">
          <Button data-testid="bwx-support-adjust-save" disabled={ busy } onClick={ () => void save() }>
            Adjust
          </Button>
          <Button variant="ghost" data-testid="bwx-support-adjust-cancel" onClick={ onClose }>
            Cancel
          </Button>
        </div>
      }
    >
      { '' !== notice && (
        <p className="bwx-notice" data-testid="bwx-support-adjust-notice" role="status">
          { notice }
        </p>
      ) }

      <Field label="Hours, negative to take away" required>
        { ( id ) => <TextInput id={ id } type="number" step="0.25" inputMode="decimal" data-testid="bwx-support-adjust-hours" value={ hours } onChange={ ( event ) => setHours( event.target.value ) } /> }
      </Field>
      <Field label="Reason" required help="The reason is not optional: it is what the client is shown, and what anybody asking six months later has to go on.">
        { ( id ) => <TextInput id={ id } maxLength={ 500 } data-testid="bwx-support-adjust-reason" value={ reason } onChange={ ( event ) => setReason( event.target.value ) } /> }
      </Field>
    </Modal>
  );
}

/** Stopping the cover from a date. The hours are left where they are. */
function SuspendForm( { siteId, onClose, onSaved }: { siteId: string; onClose: () => void; onSaved: Saved } ) {
  const [ from, setFrom ] = useState( today() );
  const [ note, setNote ] = useState( '' );
  const [ notice, setNotice ] = useState( '' );
  const [ busy, setBusy ] = useState( false );

  async function save() {
    setBusy( true );
    setNotice( '' );

    try {
      onSaved(
        await api< SupportAnswer >( `/client-sites/${ siteId }/support/suspend`, { method: 'POST', body: { from, note } } ),
        'Suspended. The remaining hours are untouched.'
      );
    } catch ( error ) {
      setNotice( messageFor( error, 'That site could not be suspended.' ) );
    } finally {
      setBusy( false );
    }
  }

  return (
    <Modal
      title="Suspend support"
      description="The remaining hours stay on the ledger; nothing can be spent from them until the site is resumed."
      testId="bwx-support-suspend-form"
      onClose={ onClose }
      footer={
        <div className="bwx-moves">
          <Button data-testid="bwx-support-suspend-save" disabled={ busy } onClick={ () => void save() }>
            Suspend
          </Button>
          <Button variant="ghost" data-testid="bwx-support-suspend-cancel" onClick={ onClose }>
            Cancel
          </Button>
        </div>
      }
    >
      { '' !== notice && (
        <p className="bwx-notice" data-testid="bwx-support-suspend-notice" role="status">
          { notice }
        </p>
      ) }

      <Field label="From" required>
        { ( id ) => <TextInput id={ id } type="date" data-testid="bwx-support-suspend-from" value={ from } onChange={ ( event ) => setFrom( event.target.value ) } /> }
      </Field>
      <Field label="Note">
        { ( id ) => <TextArea id={ id } rows={ 3 } maxLength={ 2000 } data-testid="bwx-support-suspend-note" value={ note } onChange={ ( event ) => setNote( event.target.value ) } /> }
      </Field>
    </Modal>
  );
}

/**
 * A statement of the site's hours for a date range, saved as a CSV (#669).
 * The route does the sums; this picks the range and the work to look at.
 */
function ExportDialog( { siteId, onClose }: { siteId: string; onClose: () => void } ) {
  const [ items, setItems ] = useState< SupportExportAnswer[ 'items' ] >( [] );
  const [ ready, setReady ] = useState( false );
  const [ periodFrom, setPeriodFrom ] = useState( '' );
  const [ firstEntry, setFirstEntry ] = useState( '' );
  const [ from, setFrom ] = useState( '' );
  const [ to, setTo ] = useState( today() );
  const [ scope, setScope ] = useState( '' );
  const [ notice, setNotice ] = useState( '' );
  const [ busy, setBusy ] = useState( false );
  const touched = useRef( false );

  // One read with no range: the work to pick from, and where the dates start.
  useEffect( () => {
    let live = true;

    api< SupportExportAnswer >( `/client-sites/${ siteId }/support/export`, { cache: 'fresh' } )
      .then( ( start ) => {
        if ( ! live ) {
          return;
        }

        setItems( start.items );
        setPeriodFrom( start.period_starts_on ?? '' );
        setFirstEntry( start.first_entry_on );
        if ( ! touched.current ) {
          setFrom( start.period_starts_on || start.first_entry_on || today() );
        }
        setReady( true );
      } )
      .catch( ( error: unknown ) => {
        if ( live ) {
          setNotice( messageFor( error, 'The hours could not be read.' ) );
        }
      } );

    return () => {
      live = false;
    };
  }, [ siteId ] );

  /** A project or release starts from its first entry; all work, from the period. */
  function pickScope( value: string ) {
    touched.current = true;
    setScope( value );
    setFrom( '' === value ? periodFrom || firstEntry || today() : firstEntry || from );
  }

  const projects = items.filter( ( one ) => 'project' === one.level );
  const milestones = items.filter( ( one ) => 'milestone' === one.level );
  const named = ( one: { title: string; archived: boolean } ) => `${ one.title }${ one.archived ? ' (archived)' : '' }`;
  const options = [
    { value: '', label: 'All work' },
    ...projects.flatMap( ( project ) => [
      { value: project.id, label: named( project ) },
      ...milestones.filter( ( one ) => one.parent_id === project.id ).map( ( one ) => ( { value: one.id, label: `— ${ named( one ) }` } ) ),
    ] ),
    ...milestones.filter( ( one ) => ! projects.some( ( project ) => project.id === one.parent_id ) ).map( ( one ) => ( { value: one.id, label: named( one ) } ) ),
  ];

  async function download() {
    setBusy( true );
    setNotice( '' );

    try {
      const query = new URLSearchParams( { from, to } );

      if ( '' !== scope ) {
        query.set( 'under', scope );
      }

      const statement = await api< SupportExportAnswer >( `/client-sites/${ siteId }/support/export?${ query.toString() }`, { cache: 'fresh' } );

      downloadText( fileName( statement ), csvText( statementRows( statement ) ) );
      onClose();
    } catch ( error ) {
      setNotice( messageFor( error, 'The statement could not be made.' ) );
      setBusy( false );
    }
  }

  return (
    <Modal
      title="Export hours as CSV"
      description="A statement of the hours added and used in a date range."
      testId="bwx-support-export-form"
      onClose={ onClose }
      footer={
        <div className="bwx-moves">
          <Button data-testid="bwx-export-download" disabled={ busy || ! ready || '' === from || '' === to } onClick={ () => void download() }>
            Download
          </Button>
          <Button variant="ghost" data-testid="bwx-export-cancel" onClick={ onClose }>
            Cancel
          </Button>
        </div>
      }
    >
      { '' !== notice && (
        <p className="bwx-notice" data-testid="bwx-export-error" role="status">
          { notice }
        </p>
      ) }

      <Field label="From" required>
        { ( id ) => <TextInput id={ id } type="date" data-testid="bwx-export-from" value={ from } onChange={ ( event ) => { touched.current = true; setFrom( event.target.value ); } } /> }
      </Field>
      <Field label="To" required>
        { ( id ) => <TextInput id={ id } type="date" data-testid="bwx-export-to" value={ to } onChange={ ( event ) => setTo( event.target.value ) } /> }
      </Field>
      <Field label="Scope">
        { ( id ) => <Select id={ id } data-testid="bwx-export-scope" value={ scope } onChange={ ( event ) => pickScope( event.target.value ) } options={ options } /> }
      </Field>
    </Modal>
  );
}
