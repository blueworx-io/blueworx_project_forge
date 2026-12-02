import { useEffect, useState } from 'react';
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
  sites_pending?: number;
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

  /** Reads the servers, as they were last seen. Busy is set by whoever starts it. */
  function read() {
    return api< Servers >( '/servers', { cache: 'fresh' } )
      .then( setStatus )
      .catch( ( error ) => setNotice( messageFor( error, 'The servers could not be read.' ) ) )
      .finally( () => setBusy( false ) );
  }

  /**
   * Check now asks Cloudways, then looks again at the sites that were not
   * loading, a couple at a time (#629): each answer carries what the last batch
   * found, and the next is asked for while any are waiting.
   */
  function check() {
    setBusy( true );
    setNotice( '' );

    void ( async () => {
      try {
        let next = await api< Servers >( '/servers?check=now', { cache: 'fresh' } );
        setStatus( next );

        // The bound is a guard: a batch always takes sites off the queue.
        for ( let batches = 0; 0 < ( next.sites_pending ?? 0 ) && batches < 100; batches++ ) {
          next = await api< Servers >( '/servers?retry=1', { cache: 'fresh' } );
          setStatus( next );
        }
      } catch ( error ) {
        setNotice( messageFor( error, 'The servers could not be read.' ) );
      } finally {
        setBusy( false );
      }
    } )();
  }

  // Opening the page is a check (busy starts true), unless one was made a few minutes ago.
  useEffect( () => {
    void read();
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
