import { useEffect, useRef, useState } from 'react';
import type { KeyboardEvent } from 'react';
import { ApiError, api, forgeData, messageFor } from '../api';
import { Button, Field, Panel, Tag, TextInput } from '../kit';
import { RULES } from '../rules';
import { whenOf } from '../signals';
import { CopyField } from './ClientsScreen';
import { ConnectionsPanel } from './ConnectionsPanel';

interface UpdateStatus {
  installed: string;
  latest: string;
  state: string;
  message: string;
  update_available: boolean;
}

/**
 * #603. Checks for and installs a newer Forge, for an administrator, without
 * going into WordPress admin. The install is WordPress's own plugin updater.
 */
function Updates() {
  const [ status, setStatus ] = useState< UpdateStatus | null >( null );
  const [ busy, setBusy ] = useState< '' | 'check' | 'install' >( '' );
  const [ notice, setNotice ] = useState( '' );
  const [ updated, setUpdated ] = useState( false );

  useEffect( () => {
    void api< UpdateStatus >( '/updates', { cache: 'fresh' } )
      .then( setStatus )
      .catch( ( error ) => setNotice( messageFor( error, 'Updates could not be checked.' ) ) );
  }, [] );

  async function run( what: 'check' | 'install' ) {
    if ( 'install' === what && ! window.confirm( `Install Forge ${ status?.latest }? The page reloads once it is done.` ) ) {
      return;
    }

    setBusy( what );
    setNotice( '' );

    try {
      const answer = await api< UpdateStatus >( `/updates/${ what }`, { method: 'POST' } );

      setStatus( answer );

      if ( 'install' === what ) {
        setUpdated( true );
        setNotice( `Forge ${ answer.installed } is installed.` );
      }
    } catch ( error ) {
      setNotice( messageFor( error, 'install' === what ? 'The update did not install.' : 'Updates could not be checked.' ) );
    } finally {
      setBusy( '' );
    }
  }

  return (
    <Panel title="Updates">
      <div className="bwx-settings-updates" data-testid="bwx-updates">
        { status && (
          <p data-testid="bwx-updates-summary">
            { `Forge ${ status.installed } is installed. ` }
            { '' === status.latest ? status.message : status.update_available ? `Forge ${ status.latest } is available.` : 'This is the latest release.' }
          </p>
        ) }
        { '' !== notice && (
          <p className="bwx-notice" role="status" data-testid="bwx-updates-notice">
            { notice }
          </p>
        ) }
        <div className="bwx-moves">
          { updated ? (
            <Button size="sm" data-testid="bwx-updates-reload" onClick={ () => window.location.reload() }>
              Reload to use it
            </Button>
          ) : (
            <>
              { status?.update_available && (
                <Button size="sm" data-testid="bwx-updates-install" disabled={ '' !== busy } onClick={ () => void run( 'install' ) }>
                  { 'install' === busy ? 'Installing…' : `Install ${ status.latest }` }
                </Button>
              ) }
              <Button size="sm" variant="secondary" data-testid="bwx-updates-check" disabled={ '' !== busy } onClick={ () => void run( 'check' ) }>
                { 'check' === busy ? 'Checking…' : 'Check for updates' }
              </Button>
            </>
          ) }
        </div>
      </div>
    </Panel>
  );
}

interface GoogleSetup {
  configured: boolean;
  client_id: string;
  secret_hint: string;
  redirect_uri: string;
  people: Array< { user_id: string; display_name: string; email: string; synced_at: number; last_error: string } >;
}

/**
 * #606. The studio's Google OAuth client, entered once, and who has connected
 * their calendar. The secret is never shown back beyond its last characters.
 */
function GoogleCalendar() {
  const [ setup, setSetup ] = useState< GoogleSetup | null >( null );
  const [ clientId, setClientId ] = useState( '' );
  const [ secret, setSecret ] = useState( '' );
  const [ busy, setBusy ] = useState( false );
  const [ notice, setNotice ] = useState( '' );

  function landed( fresh: GoogleSetup ) {
    setSetup( fresh );
    setClientId( fresh.client_id );
    setSecret( '' );
  }

  useEffect( () => {
    void api< GoogleSetup >( '/google/settings', { cache: 'fresh' } )
      .then( landed )
      .catch( ( error ) => setNotice( messageFor( error, 'Google Calendar settings could not be read.' ) ) );
  }, [] );

  async function save() {
    setBusy( true );
    setNotice( '' );

    try {
      landed( await api< GoogleSetup >( '/google/settings', { method: 'POST', body: { client_id: clientId, client_secret: secret } } ) );
      setNotice( 'Saved. Staff can now connect their calendars from their own page.' );
    } catch ( error ) {
      setNotice( messageFor( error, 'That could not be saved.' ) );
    } finally {
      setBusy( false );
    }
  }

  async function cut( person: GoogleSetup[ 'people' ][ number ] ) {
    if ( ! window.confirm( `Disconnect ${ person.display_name }'s Google Calendar? Their meetings nobody has settled yet are taken out of Forge.` ) ) {
      return;
    }

    setBusy( true );

    try {
      landed( await api< GoogleSetup >( `/google/connections/${ person.user_id }`, { method: 'DELETE' } ) );
    } catch ( error ) {
      setNotice( messageFor( error, 'That could not be done.' ) );
    } finally {
      setBusy( false );
    }
  }

  return (
    <Panel title="Google Calendar">
      <div className="bwx-settings-google" data-testid="bwx-google-settings">
        <p className="bwx-hint">
          The studio&apos;s Google Cloud OAuth client. Add this exact address to the client&apos;s authorised redirect URIs:
        </p>
        <p className="fk-mono" data-testid="bwx-google-redirect">{ setup?.redirect_uri ?? '' }</p>

        <Field label="Client id">
          { ( id ) => <TextInput id={ id } data-testid="bwx-google-client-id" autoComplete="off" value={ clientId } onChange={ ( event ) => setClientId( event.target.value ) } /> }
        </Field>
        <Field label="Client secret" help={ setup?.secret_hint ? `Saved (${ setup.secret_hint }). Leave empty to keep it.` : 'Kept sealed, and never shown again.' }>
          { ( id ) => <TextInput id={ id } type="password" data-testid="bwx-google-secret" autoComplete="off" value={ secret } onChange={ ( event ) => setSecret( event.target.value ) } /> }
        </Field>

        { '' !== notice && (
          <p className="bwx-notice" role="status" data-testid="bwx-google-settings-notice">
            { notice }
          </p>
        ) }

        <div className="bwx-moves bwx-form-foot">
          <Button size="sm" data-testid="bwx-google-save" disabled={ busy } onClick={ () => void save() }>
            Save Google client
          </Button>
        </div>

        { setup && 0 < setup.people.length && (
          <ul className="bwx-rules" data-testid="bwx-google-people">
            { setup.people.map( ( person ) => (
              <li key={ person.user_id } className="bwx-moves">
                <span>
                  { `${ person.display_name } · ${ person.email }` }
                  { '' !== person.last_error && ` · ${ person.last_error }` }
                </span>
                <Button variant="ghost" size="sm" disabled={ busy } onClick={ () => void cut( person ) }>
                  Disconnect
                </Button>
              </li>
            ) ) }
          </ul>
        ) }
      </div>
    </Panel>
  );
}

interface RunnerKeyStatus {
  exists: boolean;
  /** Tells one key from the next; nothing to do with the key itself. */
  id: string;
  enabled: boolean;
  created_at: number;
  last_used_at: number;
  key?: string;
}

/**
 * The Forge Runner's key, for an administrator. The runner on Luke's PC
 * sends it instead of a login, and it reaches only the cards the Agent is
 * doing. Shown once when it is made, kept only in memory,
 * and never read back from Forge, which keeps a hash of it and nothing else.
 * Its state is held by the Settings screen, not by the section, so switching
 * tabs, even while the key is being made, loses neither the key nor the
 * buttons' state. It is read from Forge each time the Connections tab is
 * opened, so a key made elsewhere, or a read that failed, does not linger.
 * The key made here is offered to copy only while a read says it is still
 * the site's own: replaced or removed in another tab, it goes, and while the
 * key's state is not known it is held back.
 */
function useRunnerKey( wanted: boolean ) {
  const [ status, setStatus ] = useState< RunnerKeyStatus | null >( null );
  const [ made, setMade ] = useState< { key: string; id: string } | null >( null );
  const [ busy, setBusy ] = useState( false );
  const [ notice, setNotice ] = useState( '' );
  // Counts the starts and ends of changes made here, so a read that overlapped
  // one is dropped rather than landed over it.
  const changes = useRef( 0 );
  // How many reads are under way. While any is, and when the last one failed,
  // the buttons are away: what they would act on is not known to be true.
  const reads = useRef( 0 );
  const [ reading, setReading ] = useState( false );

  async function read() {
    const before = changes.current;

    reads.current += 1;
    setReading( true );

    try {
      const fresh = await api< RunnerKeyStatus >( '/runner/key', { cache: 'fresh' } );

      if ( before === changes.current && 0 === before % 2 ) {
        setStatus( fresh );
        setNotice( '' );

        // A key replaced or removed elsewhere is no use to copy.
        setMade( ( held ) => ( held && fresh.exists && held.id === fresh.id ? held : null ) );
      }
    } catch ( error ) {
      if ( before === changes.current && 0 === before % 2 ) {
        setStatus( null );
        setNotice( messageFor( error, 'The runner key could not be read.' ) );
      }
    } finally {
      reads.current -= 1;
      setReading( 0 < reads.current );
    }
  }

  useEffect( () => {
    // One microtask on, so the read's own state changes are not made inside the effect itself.
    if ( wanted ) {
      void Promise.resolve().then( read );
    } else {
      // Away from Connections the key may change elsewhere, so the buttons
      // come back disabled, until the read on return lands.
      void Promise.resolve().then( () => setReading( true ) );
    }
  }, [ wanted ] );

  async function change( method: 'POST' | 'PATCH' | 'DELETE', body?: unknown, ask?: string ) {
    if ( ask && ! window.confirm( ask ) ) {
      return;
    }

    changes.current += 1;
    setBusy( true );
    setNotice( '' );

    try {
      const answer = await api< RunnerKeyStatus >( '/runner/key', { method, body } );

      setMade( answer.key ? { key: answer.key, id: answer.id } : null );
      setStatus( { ...answer, key: undefined } );
    } catch ( error ) {
      setNotice( messageFor( error, 'That could not be done.' ) );

      // Refused because a key was made elsewhere: show that key's state.
      if ( error instanceof ApiError && error.data.key ) {
        setStatus( error.data.key as RunnerKeyStatus );
      }
    } finally {
      changes.current += 1;
      setBusy( false );
    }
  }

  const shown = made && status?.exists && status.id === made.id ? made.key : '';

  return { status, shown, busy, reading, notice, change, read };
}

function RunnerKeySection( { runner }: { runner: ReturnType< typeof useRunnerKey > } ) {
  const { status, shown, busy: changing, reading, notice, change, read } = runner;
  const busy = changing || reading;
  const exists = status?.exists ?? false;
  const used = status && 0 < status.last_used_at ? `Last used ${ whenOf( status.last_used_at ) }.` : 'Not used yet.';

  return (
    <Panel title="Runner key">
      <div className="bwx-settings-runner" data-testid="bwx-runner-key">
        <p className="bwx-hint">
          The Forge Runner on your PC sends this key instead of signing in. It can only read and move the cards the Agent is doing, comment on them as the Agent, and nothing else in Forge.
        </p>

        { status && (
          <p className="bwx-moves" data-testid="bwx-runner-key-status">
            { exists ? (
              <>
                <Tag tone={ status.enabled ? 'ok' : 'warn' } dot>{ status.enabled ? 'On' : 'Off' }</Tag>
                <span>{ used }</span>
              </>
            ) : (
              <span>There is no runner key yet.</span>
            ) }
          </p>
        ) }

        { '' !== shown && (
          <div className="bwx-notice" data-tone="warn" role="status" data-testid="bwx-runner-key-shown">
            <p>Copy this key into the runner now. You will not see it again: Forge keeps only a fingerprint of it.</p>
            <CopyField label="Runner key" value={ shown } testId="bwx-runner-key-value" copyTestId="bwx-runner-key-copy" />
          </div>
        ) }

        { '' !== notice && (
          <p className="bwx-notice" role="status" data-testid="bwx-runner-key-notice">
            { notice }
          </p>
        ) }

        { ! status && ! reading && (
          <div className="bwx-moves">
            <Button size="sm" variant="secondary" data-testid="bwx-runner-key-reread" onClick={ () => void read() }>
              Try again
            </Button>
          </div>
        ) }

        { status && (
          <div className="bwx-moves">
            { exists ? (
              <>
                <Button
                  size="sm"
                  variant="secondary"
                  data-testid="bwx-runner-key-replace"
                  disabled={ busy }
                  onClick={ () => void change( 'POST', undefined, 'Replace the runner key? The old key stops working straight away.' ) }
                >
                  Replace key
                </Button>
                <Button size="sm" variant="secondary" data-testid="bwx-runner-key-toggle" disabled={ busy } onClick={ () => void change( 'PATCH', { enabled: ! status.enabled } ) }>
                  { status.enabled ? 'Turn off' : 'Turn on' }
                </Button>
                <Button
                  size="sm"
                  variant="danger"
                  data-testid="bwx-runner-key-remove"
                  disabled={ busy }
                  onClick={ () => void change( 'DELETE', undefined, 'Remove the runner key? The runner stops working until you make a new one.' ) }
                >
                  Remove key
                </Button>
              </>
            ) : (
              <Button size="sm" data-testid="bwx-runner-key-make" disabled={ busy } onClick={ () => void change( 'POST', { only_new: true } ) }>
                Make key
              </Button>
            ) }
          </div>
        ) }
      </div>
    </Panel>
  );
}

/**
 * Every rule Forge follows, in plain English (#467): what happens, and why.
 * One topic at a time (#528): the topics are tabs, and only the chosen one's
 * rules are on the page.
 *
 * Read-only by design. The rules are written in src/rules.ts, and a change to
 * how Forge behaves changes that file in the same pull request.
 */
function Rules( { active, onActive }: { active: string; onActive: ( id: string ) => void } ) {
  const tabs = useRef< Map< string, HTMLButtonElement > >( new Map() );

  const shown = RULES.find( ( one ) => one.id === active ) ?? RULES[ 0 ];

  /** Arrow keys move between the tabs, as a tab list is expected to. */
  const onKey = ( event: KeyboardEvent< HTMLButtonElement >, index: number ) => {
    const step = { ArrowRight: 1, ArrowLeft: -1, Home: -index, End: RULES.length - 1 - index }[ event.key ];

    if ( undefined === step ) {
      return;
    }

    event.preventDefault();
    const next = RULES[ ( index + step + RULES.length ) % RULES.length ];

    onActive( next.id );
    tabs.current.get( next.id )?.focus();
  };

  return (
    <>
      <p className="bwx-hint">How Forge behaves, and why. The rules cannot be changed from this page.</p>

      <div className="fk-tabs bwx-rules-tabs" role="tablist" aria-label="Rule topics" data-testid="bwx-rules-tabs">
        { RULES.map( ( one, index ) => (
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
            id={ `rules-tab-${ one.id }` }
            className="fk-tab"
            aria-selected={ one.id === shown.id }
            aria-controls={ `rules-${ one.id }` }
            tabIndex={ one.id === shown.id ? 0 : -1 }
            data-testid={ `bwx-rules-tab-${ one.id }` }
            onClick={ () => onActive( one.id ) }
            onKeyDown={ ( event ) => onKey( event, index ) }
          >
            { one.title }
          </button>
        ) ) }
      </div>

      <div
        key={ shown.id }
        id={ `rules-${ shown.id }` }
        role="tabpanel"
        aria-labelledby={ `rules-tab-${ shown.id }` }
        className="bwx-rules-section"
        data-testid={ `bwx-rules-${ shown.id }` }
      >
        <Panel title={ shown.title }>
          <ul className="bwx-rules">
            { shown.rules.map( ( rule ) => (
              <li key={ rule.what }>
                <p className="bwx-rule-what">{ rule.what }</p>
                <p className="bwx-hint">{ rule.why }</p>
              </li>
            ) ) }
          </ul>
        </Panel>
      </div>
    </>
  );
}

/** The sections of Settings, in order. Only administrators get the first three. */
const SECTIONS = [
  { id: 'connections', label: 'Connections', admin: true },
  { id: 'updates', label: 'Updates', admin: true },
  { id: 'google', label: 'Google Calendar', admin: true },
  { id: 'rules', label: 'How Forge behaves', admin: false },
];

/** One value out of the address, such as `tab` in `#screen=settings&tab=updates`. */
function inAddress( name: string ): string {
  return new RegExp( `(?:^|[#&])${ name }=([a-z]+)` ).exec( window.location.hash )?.[ 1 ] ?? '';
}

/**
 * Settings is one set of tabs, one section at a time (#655). The open tab is
 * kept in the address (`#screen=settings&tab=updates`), so a refresh or a
 * shared link lands on it. Leaving Settings takes it out again.
 *
 * A link with only a rules topic (`&rules=capacity`, #528) opens that topic
 * on the How Forge behaves tab.
 */
export function SettingsScreen( { section = '', tab = '', link = 0, onOpenServers }: { section?: string; tab?: string; link?: number; onOpenServers?: () => void } ) {
  const admin = forgeData()?.canManage ?? false;
  const tabsShown = SECTIONS.filter( ( one ) => admin || ! one.admin );
  /** The tab and rules topic a link asks for, or the first tab and topic when it asks for none that exist. */
  const startOf = ( wantedTab: string, wantedRule: string ) => {
    const named = '' !== wantedTab ? wantedTab : '' !== wantedRule ? 'rules' : '';

    return {
      tab: tabsShown.some( ( one ) => one.id === named ) ? named : tabsShown[ 0 ].id,
      rule: RULES.some( ( one ) => one.id === wantedRule ) ? wantedRule : RULES[ 0 ].id,
    };
  };
  // The address first: Refresh opens this screen again, and the address holds
  // the tab the person is on. A first visit has none, and uses the link's.
  const opened = /(?:^|[#&])screen=settings(?:&|$)/.test( window.location.hash );
  const startTab = opened ? inAddress( 'tab' ) : tab;
  const startRule = opened && '' !== inAddress( 'rules' ) ? inAddress( 'rules' ) : section;
  const [ active, setActive ] = useState( () => startOf( startTab, startRule ).tab );
  const [ rule, setRule ] = useState( () => startOf( startTab, startRule ).rule );
  // The runner key, shown once, is kept here so it survives a switch of tab.
  const runner = useRunnerKey( admin && 'connections' === active );

  // A link opened while Settings is showing moves it to that tab without
  // starting the screen over, so a key that is being made is not lost.
  const lastLink = useRef( link );
  useEffect( () => {
    if ( lastLink.current === link ) {
      return;
    }

    lastLink.current = link;
    const next = startOf( tab, section );

    setActive( next.tab );
    setRule( next.rule );
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [ link, tab, section ] );
  const tabRefs = useRef< Map< string, HTMLButtonElement > >( new Map() );

  // Keep the tab, and for the rules the topic, in the address.
  useEffect( () => {
    const rules = 'rules' === active ? `&rules=${ rule }` : '';

    window.history.replaceState( null, '', `${ window.location.pathname }${ window.location.search }#screen=settings&tab=${ active }${ rules }` );
  }, [ active, rule ] );

  // Leaving Settings takes it out of the address, so a refresh elsewhere stays elsewhere.
  useEffect( () => () => window.history.replaceState( null, '', window.location.pathname + window.location.search ), [] );

  const onKey = ( event: KeyboardEvent< HTMLButtonElement >, index: number ) => {
    const step = { ArrowRight: 1, ArrowLeft: -1, Home: -index, End: tabsShown.length - 1 - index }[ event.key ];

    if ( undefined === step ) {
      return;
    }

    event.preventDefault();
    const next = tabsShown[ ( index + step + tabsShown.length ) % tabsShown.length ];

    setActive( next.id );
    tabRefs.current.get( next.id )?.focus();
  };

  return (
    <div className="bwx-settings" data-testid="bwx-settings">
      <div className="fk-tabs bwx-settings-tabs" role="tablist" aria-label="Settings sections" data-testid="bwx-settings-tabs">
        { tabsShown.map( ( one, index ) => (
          <button
            key={ one.id }
            ref={ ( element ) => {
              if ( element ) {
                tabRefs.current.set( one.id, element );
              } else {
                tabRefs.current.delete( one.id );
              }
            } }
            type="button"
            role="tab"
            id={ `settings-tab-${ one.id }` }
            className="fk-tab"
            aria-selected={ one.id === active }
            aria-controls={ `settings-${ one.id }` }
            tabIndex={ one.id === active ? 0 : -1 }
            data-testid={ `bwx-settings-tab-${ one.id }` }
            onClick={ () => setActive( one.id ) }
            onKeyDown={ ( event ) => onKey( event, index ) }
          >
            { one.label }
          </button>
        ) ) }
      </div>

      <div
        key={ active }
        id={ `settings-${ active }` }
        role="tabpanel"
        aria-labelledby={ `settings-tab-${ active }` }
        className="bwx-settings-panel"
        tabIndex={ 0 }
        data-testid={ `bwx-settings-panel-${ active }` }
      >
        { 'connections' === active && (
          <>
            <ConnectionsPanel onOpenServers={ onOpenServers } />
            <RunnerKeySection runner={ runner } />
          </>
        ) }
        { 'updates' === active && <Updates /> }
        { 'google' === active && <GoogleCalendar /> }
        { 'rules' === active && <Rules active={ rule } onActive={ setRule } /> }
      </div>
    </div>
  );
}
