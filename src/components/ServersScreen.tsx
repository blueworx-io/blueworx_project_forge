import { useEffect, useRef, useState } from 'react';
import { api, forgetOne, messageFor } from '../api';
import { Button, Panel, Tag } from '../kit';
import type { Tone } from '../kit';
import { Screen } from './States';
import { since } from './ConnectionsPanel';

interface App {
  label: string;
  domains: string[];
  client_site_id: string;
  site_name: string;
}

interface Server {
  id: string;
  label: string;
  state: string;
  last_state: string;
  apps: App[];
}

/** #629. What the last visit to a client site's address found. */
interface SiteCheck {
  client_site_id: string;
  site_name: string;
  url: string;
  loads: boolean;
  detail: string;
  since: number;
  checked_at: number;
}

interface Servers {
  connected: boolean;
  sites: SiteCheck[];
  /** Sites that were not loading are being looked at again, in the background. */
  checking: boolean;
  /** Check now could not set the background job going. */
  queue_failed: boolean;
  checked_at: number;
  error: string;
  servers: Server[];
}

/** How a state reads: Cloudways' word, with a tone a glance can take in. */
function stateTone( state: string ): Tone {
  if ( 'running' === state ) return 'ok';
  if ( 'unreachable' === state ) return 'warn';

  return 'danger';
}

function stateWord( state: string ): string {
  if ( '' === state ) return 'Unknown';

  return state.charAt( 0 ).toUpperCase() + state.slice( 1 );
}

/** #629. The client sites that did not load when last visited, whatever their server says. */
function SitesNotLoading( { sites }: { sites: SiteCheck[] } ) {
  const down = sites.filter( ( site ) => ! site.loads );

  if ( 0 === down.length ) return null;

  return (
    <section data-testid="bwx-sites-down" aria-labelledby="bwx-sites-down-title">
      <Panel title={ <span id="bwx-sites-down-title">Sites not loading</span> }>
        <ul className="bwx-rules">
          { down.map( ( site ) => (
            <li key={ site.client_site_id } className="bwx-moves" data-testid="bwx-site-down" data-site={ site.client_site_id }>
              <span>
                <strong>{ site.site_name }</strong>
                <span className="bwx-hint">{ ` ${ site.url }` }</span>
              </span>
              <span data-testid="bwx-site-down-detail">
                <Tag tone="danger">{ `${ site.detail }, since ${ since( site.since ).toLowerCase() }` }</Tag>
              </span>
            </li>
          ) ) }
        </ul>
      </Panel>
    </section>
  );
}

/** #629. How often the screen asks whether the sites have been looked at again, and how long it waits for them, in milliseconds. */
const POLL_EVERY = 3000;
const WAIT_FOR = 180000;

/** #629. How long one read may take before the button is free again, in milliseconds. */
const READ_FOR = 30000;
/** The app shares one request per path, so a retry would be handed a stalled one: forget it first, and ask afresh. */
function fresh< T >( path: string ): Promise< T > {
  forgetOne( path );

  return api< T >( path, { cache: 'fresh' } );
}

const TOO_SLOW = 'The servers are taking too long to answer. Press Check now to try again.';

/** #629. What is said under the buttons when a check could not be queued or is taking long. */
function CheckNotes( { notice, status, gaveUp }: { notice: string; status: Servers | null; gaveUp: boolean } ) {
  return (
    <>
      { '' !== notice && (
        <p className="bwx-notice" role="alert">
          { notice }
        </p>
      ) }
      { true === status?.queue_failed && (
        <p className="bwx-notice" role="alert" data-testid="bwx-servers-queue-failed">
          Check now could not queue the sites to be looked at again. Press it again to retry.
        </p>
      ) }
      { gaveUp && (
        <p className="bwx-notice" role="status" data-testid="bwx-servers-gave-up">
          Some sites are still waiting to be checked, so what is shown may be out of date. What is found will show here when this page is next opened.
        </p>
      ) }
    </>
  );
}

/**
 * #621. Every server on the studio's Cloudways account and what it is doing,
 * with the applications on each matched to their client. Cloudways is asked
 * when this page opens (unless it was asked a few minutes ago) and when Check
 * now is pressed — nothing checks Cloudways in the background. Whether each
 * client site loads is checked on a schedule (#629) and shown here as last
 * seen; Check now also asks for the sites that were not loading to be looked at
 * again, which happens in the background, so the screen reads again until it has.
 */
export function ServersScreen() {
  const [ status, setStatus ] = useState< Servers | null >( null );
  const [ busy, setBusy ] = useState( true );
  const [ notice, setNotice ] = useState( '' );
  const [ gaveUp, setGaveUp ] = useState( false );
  const [ pressed, setPressed ] = useState( 0 );

  const mounted = useRef( true );

  // Numbers the reads, so an answer that comes back late, after a newer read began, is dropped.
  const latestRead = useRef( 0 );
  // Counts the reads whose answer was shown. One that failed showed nothing newer, so a poll out meanwhile still counts.
  const answered = useRef( 0 );

  /** Reads the servers; `now` is the Check now button. Busy is set by whoever starts it. */
  function read( now: boolean ) {
    const own = ++latestRead.current;
    const current = () => mounted.current && own === latestRead.current;

    // A read that never comes back does not hold the button for good.
    const gone = window.setTimeout( () => {
      if ( ! mounted.current || own !== latestRead.current ) return;

      setBusy( false );
      setNotice( TOO_SLOW );
    }, READ_FOR );

    return fresh< Servers >( now ? '/servers?check=now' : '/servers' )
      .then( ( next ) => {
        if ( ! current() ) return;

        answered.current += 1;
        setStatus( next );

        // It came after all: what said it was late is out of date.
        setNotice( ( said ) => ( TOO_SLOW === said ? '' : said ) );
      } )
      .catch( ( error ) => current() && setNotice( messageFor( error, 'The servers could not be read.' ) ) )
      .finally( () => {
        window.clearTimeout( gone );

        if ( mounted.current && own === latestRead.current ) setBusy( false );
      } );
  }

  function check() {
    setBusy( true );
    setNotice( '' );
    setGaveUp( false );
    setPressed( ( count ) => count + 1 );
    void read( true );
  }

  // Opening the page is a check (busy starts true), unless one was made a few minutes ago.
  useEffect( () => {
    // Set again: in development React runs the cleanup once as the screen opens.
    mounted.current = true;
    void read( false );

    return () => {
      mounted.current = false;
    };
  }, [] );

  const checking = true === status?.checking;

  // While the sites that were not loading are being looked at again, read again.
  // An answer that cannot be read is said so and ends the waiting.
  useEffect( () => {
    if ( ! checking || gaveUp || busy ) return undefined;

    const timer = window.setTimeout( () => {
      // Not an answer to keep if a read was started since: that read says more.
      // Nor one that was overtaken by a read whose answer was shown while it was out.
      const started = latestRead.current;
      const done = answered.current;
      const current = () => mounted.current && started === latestRead.current && done === answered.current;

      fresh< Servers >( '/servers' )
        .then( ( next ) => current() && setStatus( next ) )
        .catch( ( error ) => current() && setNotice( messageFor( error, 'The servers could not be read.' ) ) );
    }, POLL_EVERY );

    return () => window.clearTimeout( timer );
  }, [ status, checking, gaveUp, busy ] );

  // Waiting is for so long, by the clock: a read that never comes back cannot hold the button.
  useEffect( () => {
    if ( ! checking ) return undefined;

    const timer = window.setTimeout( () => setGaveUp( true ), WAIT_FOR );

    return () => window.clearTimeout( timer );
  }, [ checking, pressed ] );

  // Still waiting on the sites, unless the answer could not be read or it is taking too long.
  const waiting = busy || ( checking && '' === notice && ! gaveUp );

  if ( null === status && busy ) {
    return <Screen state="loading" detail="Asking Cloudways about the servers." />;
  }

  if ( null !== status && ! status.connected ) {
    return (
      <div className="bwx-settings bwx-servers" data-testid="bwx-servers">
        { ( status.sites ?? [] ).some( ( site ) => ! site.loads ) && (
          <div className="bwx-moves bwx-servers-head">
            <p className="bwx-hint" aria-live="polite">
              { waiting ? 'Checking…' : 'Sites that were not loading can be checked again.' }
            </p>
            <Button size="sm" variant="secondary" disabled={ waiting } data-testid="bwx-servers-check" onClick={ check }>
              Check now
            </Button>
          </div>
        ) }
        <Screen state="empty" title="Cloudways is not connected" detail="Connect it in Settings, under Connections, to see the servers here." />
        <CheckNotes notice={ notice } status={ status } gaveUp={ gaveUp && checking } />
        <SitesNotLoading sites={ status.sites ?? [] } />
      </div>
    );
  }

  const siteFor = ( id: string ) => ( status?.sites ?? [] ).find( ( site ) => site.client_site_id === id );

  return (
    <div className="bwx-settings bwx-servers" data-testid="bwx-servers">
      <div className="bwx-moves bwx-servers-head">
        <p className="bwx-hint" data-testid="bwx-servers-checked" aria-live="polite">
          { waiting ? 'Checking…' : `Checked ${ since( status?.checked_at ).toLowerCase() }` }
        </p>
        <Button size="sm" variant="secondary" disabled={ waiting } data-testid="bwx-servers-check" onClick={ check }>
          Check now
        </Button>
      </div>

      { '' !== ( status?.error ?? '' ) && (
        <p className="bwx-notice" role="alert" data-testid="bwx-servers-error">
          { `Cloudways could not be asked: ${ status?.error ?? '' } The standup still shows what Cloudways last reported.` }
        </p>
      ) }
      <CheckNotes notice={ notice } status={ status } gaveUp={ gaveUp && checking } />

      <SitesNotLoading sites={ status?.sites ?? [] } />

      { 0 === ( status?.servers.length ?? 0 ) && <Screen state="empty" title="No servers" detail="Cloudways lists no servers on this account." /> }

      { ( status?.servers ?? [] ).map( ( server ) => (
        <section key={ server.id } data-testid="bwx-server" data-state={ server.state } aria-labelledby={ `bwx-server-${ server.id }` }>
          <Panel
            title={ <span id={ `bwx-server-${ server.id }` }>{ server.label }</span> }
            right={
              <span data-testid="bwx-server-state">
                <Tag tone={ stateTone( server.state ) }>{ stateWord( server.state ) }</Tag>
                { 'unreachable' === server.state && '' !== server.last_state && (
                  <span className="bwx-hint">{ ` Last reported ${ server.last_state }` }</span>
                ) }
              </span>
            }
          >
            { 0 === server.apps.length ? (
              <p className="bwx-hint">No applications on this server.</p>
            ) : (
              <ul className="bwx-rules" data-testid="bwx-server-apps">
                { server.apps.map( ( app ) => (
                  <li key={ app.label + app.domains.join() } className="bwx-moves" data-testid="bwx-server-app">
                    <span>
                      <strong>{ app.label }</strong>
                      { 0 < app.domains.length && <span className="bwx-hint">{ ` ${ app.domains[ 0 ] }` }</span> }
                    </span>
                    { '' === app.client_site_id ? (
                      <Tag tone="neutral">Not matched to a client</Tag>
                    ) : (
                      <span className="bwx-moves">
                        <Tag tone="info">{ app.site_name }</Tag>
                        { false === siteFor( app.client_site_id )?.loads && (
                          <span data-testid="bwx-app-site-down">
                            <Tag tone="danger">{ `Site not loading: ${ siteFor( app.client_site_id )?.detail ?? '' }` }</Tag>
                          </span>
                        ) }
                      </span>
                    ) }
                  </li>
                ) ) }
              </ul>
            ) }
          </Panel>
        </section>
      ) ) }
    </div>
  );
}
