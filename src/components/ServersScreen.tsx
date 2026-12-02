import { useEffect, useRef, useState } from 'react';
import { api, messageFor } from '../api';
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

/**
 * #629. The Check now in progress, if any. Kept outside the screen so that a
 * screen opened while it runs (the app's refresh replaces this one) waits for
 * it to finish before it reads, rather than showing what it was about to change.
 */
let checking: Promise< void > | null = null;

/** What the last Check now could not do, for a screen opened before it ended. */
let checkFailed = '';

/**
 * #621. Every server on the studio's Cloudways account and what it is doing,
 * with the applications on each matched to their client. Cloudways is asked
 * when this page opens (unless it was asked a few minutes ago) and when Check
 * now is pressed — nothing checks Cloudways in the background. Whether each
 * client site loads is checked on a schedule (#629) and shown here as last seen.
 */
export function ServersScreen() {
  const [ status, setStatus ] = useState< Servers | null >( null );
  const [ busy, setBusy ] = useState( true );
  const [ notice, setNotice ] = useState( '' );

  const mounted = useRef( true );

  /** Reads the servers, as they were last seen. Busy is set by whoever starts it. */
  function read() {
    return ( checking ?? Promise.resolve() )
      .then( () => api< Servers >( '/servers', { cache: 'fresh' } ) )
      .then( ( next ) => {
        if ( ! mounted.current ) return;

        setStatus( next );

        // A Check now that ended while no screen was here to say so.
        if ( '' !== checkFailed ) setNotice( checkFailed );
        checkFailed = '';
      } )
      .catch( ( error ) => mounted.current && setNotice( messageFor( error, 'The servers could not be read.' ) ) )
      .finally( () => mounted.current && setBusy( false ) );
  }

  /**
   * Check now asks Cloudways, then looks again at every site that was not
   * loading, one request each (#629), so no request waits on more than a slow
   * site or two. Each answer carries what the last one found. A site that
   * cannot be looked at is said so at the end and the rest go on.
   */
  function check() {
    setBusy( true );
    setNotice( '' );
    checkFailed = '';

    const work = ( async () => {
      let failed = '';

      try {
        const first = await api< Servers >( '/servers?check=now', { cache: 'fresh' } );

        if ( mounted.current ) setStatus( first );

        for ( const site of ( first.sites ?? [] ).filter( ( seen ) => ! seen.loads ) ) {
          try {
            const next = await api< Servers >( `/servers?retry=${ encodeURIComponent( site.client_site_id ) }`, { cache: 'fresh' } );

            if ( mounted.current ) setStatus( next );
          } catch ( error ) {
            failed = messageFor( error, 'The servers could not be read.' );
          }
        }
      } catch ( error ) {
        failed = messageFor( error, 'The servers could not be read.' );
      } finally {
        if ( mounted.current ) {
          if ( '' !== failed ) setNotice( failed );
          setBusy( false );
        } else {
          checkFailed = failed;
        }
      }
    } )();

    checking = work.finally( () => {
      checking = null;
    } );
  }

  // Opening the page is a check (busy starts true), unless one was made a few minutes ago.
  useEffect( () => {
    // Set again: in development React runs the cleanup once as the screen opens.
    mounted.current = true;
    void read();

    return () => {
      mounted.current = false;
    };
  }, [] );

  if ( null === status && busy ) {
    return <Screen state="loading" detail="Asking Cloudways about the servers." />;
  }

  if ( null !== status && ! status.connected ) {
    return (
      <div className="bwx-settings bwx-servers" data-testid="bwx-servers">
        { ( status.sites ?? [] ).some( ( site ) => ! site.loads ) && (
          <div className="bwx-moves bwx-servers-head">
            <p className="bwx-hint" aria-live="polite">
              { busy ? 'Checking…' : 'Sites that were not loading can be checked again.' }
            </p>
            <Button size="sm" variant="secondary" disabled={ busy } data-testid="bwx-servers-check" onClick={ check }>
              Check now
            </Button>
          </div>
        ) }
        <Screen state="empty" title="Cloudways is not connected" detail="Connect it in Settings, under Connections, to see the servers here." />
        { '' !== notice && (
          <p className="bwx-notice" role="alert">
            { notice }
          </p>
        ) }
        <SitesNotLoading sites={ status.sites ?? [] } />
      </div>
    );
  }

  const siteFor = ( id: string ) => ( status?.sites ?? [] ).find( ( site ) => site.client_site_id === id );

  return (
    <div className="bwx-settings bwx-servers" data-testid="bwx-servers">
      <div className="bwx-moves bwx-servers-head">
        <p className="bwx-hint" data-testid="bwx-servers-checked" aria-live="polite">
          { busy ? 'Checking…' : `Checked ${ since( status?.checked_at ).toLowerCase() }` }
        </p>
        <Button size="sm" variant="secondary" disabled={ busy } data-testid="bwx-servers-check" onClick={ check }>
          Check now
        </Button>
      </div>

      { '' !== ( status?.error ?? '' ) && (
        <p className="bwx-notice" role="alert" data-testid="bwx-servers-error">
          { `Cloudways could not be asked: ${ status?.error ?? '' } The standup still shows what Cloudways last reported.` }
        </p>
      ) }
      { '' !== notice && (
        <p className="bwx-notice" role="alert">
          { notice }
        </p>
      ) }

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
