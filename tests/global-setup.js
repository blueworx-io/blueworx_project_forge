import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

import { stageArtifact } from '../bin/stage-artifact.mjs';

const HERE = path.dirname(fileURLToPath(import.meta.url));

// The plugin checks GitHub for updates on wp-admin screens, and WordPress itself
// calls api.wordpress.org. Both are blocking server-side requests on a
// single-threaded PHP test server: one slow answer, or none at all on a machine
// without network, and an admin page that normally takes two seconds takes
// thirty. Nothing in this suite tests those calls, so the harness is put offline
// for the duration by a must-use plugin — written here, alongside the tests that
// need it, rather than hidden in the shared harness every project uses.
const MU_PLUGIN = `<?php
/**
 * Test-only: written by tests/global-setup.js. Blocks outbound HTTP so the suite
 * neither waits on GitHub/WordPress.org nor depends on having a network at all.
 */

add_filter(
	'pre_http_request',
	static function () {
		return new WP_Error( 'bwx_forge_test_offline', 'Outbound HTTP is blocked during the test run.' );
	},
	0
);
`;

// #183 needs a query count per request, and a budget nobody can measure is a
// budget nobody keeps. WordPress can record every query with SAVEQUERIES, but
// that has to be defined before the database is touched, which is earlier than
// anything this repo controls in a harness it did not write.
//
// So this counts instead of records: the `query` filter runs for every query
// wpdb makes, and the count goes back on the REST response as a header. It
// misses the handful WordPress makes before must-use plugins load, which is
// core's own overhead and constant; what it captures is everything the request
// itself does, which is the thing under budget.
//
// Test-only, and written here beside the specs that read it, for the same
// reason the offline plugin is: nothing about this belongs in the product.
const MU_COUNTER = `<?php
/**
 * Test-only: written by tests/global-setup.js. Counts the queries a REST
 * request makes and returns the number as X-Bwx-Queries.
 */

$GLOBALS['bwx_forge_query_count'] = 0;

add_filter(
	'query',
	static function ( $query ) {
		++$GLOBALS['bwx_forge_query_count'];

		return $query;
	},
	0
);

add_filter(
	'rest_post_dispatch',
	static function ( $response ) {
		if ( $response instanceof WP_REST_Response ) {
			$response->header( 'X-Bwx-Queries', (string) ( $GLOBALS['bwx_forge_query_count'] ?? 0 ) );
		}

		return $response;
	},
	100
);
`;

// #730 needs a few hundred cards waiting at Up Next, each on days of its own.
// Walking that many up the board through the REST API takes hours on a
// single-threaded test server, so this copies one that is already there.
// Test-only, and only for somebody who may manage the site: it writes rows the
// product never would.
const MU_CLONE = `<?php
/**
 * Test-only: written by tests/global-setup.js. Copies a work item many times,
 * each copy on days of its own, so a list can be read with a lot on it.
 */

add_action(
	'rest_api_init',
	static function () {
		register_rest_route(
			'bwx-test/v1',
			'/clone-work',
			array(
				'methods'             => 'POST',
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'callback'            => static function ( WP_REST_Request $request ) {
					global $wpdb;

					$table = \\Blueworx\\Forge\\Data\\Schema::work_items_table();
					$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %s", (string) $request['id'] ), ARRAY_A );

					if ( ! is_array( $row ) ) {
						return new WP_Error( 'bwx_test_missing', 'No such item.', array( 'status' => 404 ) );
					}

					$made = array();

					for ( $i = 1; $i <= (int) $request['count']; $i++ ) {
						$copy          = $row;
						$shift         = $i % 150;
						$copy['id']    = \\Blueworx\\Forge\\Tenancy\\Ids::create( 'wrk' );
						$copy['title'] = $row['title'] . ' copy ' . $i;

						// Every tenth copy is somebody else's, so some of the people
						// are busy and some are not.
						if ( '' !== (string) $request['other_primary'] && 0 === $i % 10 ) {
							$copy['primary_user_id'] = (string) $request['other_primary'];
						}

						foreach ( array( 'planned_start', 'planned_due', 'design_target', 'review_target', 'release_target' ) as $field ) {
							if ( '' !== (string) $row[ $field ] ) {
								$copy[ $field ] = gmdate( 'Y-m-d', strtotime( $row[ $field ] . ' +' . $shift . ' days UTC' ) );
							}
						}

						$wpdb->insert( $table, $copy );
						$made[] = $copy['id'];
					}

					return array( 'ids' => $made );
				},
			)
		);

		// Takes the copies away again, so the next run reads a list of its own
		// and not the last run's three hundred as well.
		register_rest_route(
			'bwx-test/v1',
			'/clear-work',
			array(
				'methods'             => 'POST',
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'callback'            => static function ( WP_REST_Request $request ) {
					global $wpdb;

					$table = \\Blueworx\\Forge\\Data\\Schema::work_items_table();

					return array( 'deleted' => $wpdb->delete( $table, array( 'client_site_id' => (string) $request['client_site_id'] ) ) );
				},
			)
		);
	}
);
`;

export default function globalSetup() {
  const contentDir = path.resolve(HERE, '..', '.wp-test', 'wp', 'wp-content');
  const muDir = path.join(contentDir, 'mu-plugins');

  // Absent when the run targets something this repo did not provision. Nothing to
  // do then — the specs still assert the same things, just against a site whose
  // outbound calls are its own business.
  if (!fs.existsSync(contentDir)) return;

  fs.mkdirSync(muDir, { recursive: true });
  fs.writeFileSync(path.join(muDir, 'bwx-forge-test-offline.php'), MU_PLUGIN);
  fs.writeFileSync(path.join(muDir, 'bwx-forge-test-queries.php'), MU_COUNTER);
  fs.writeFileSync(path.join(muDir, 'bwx-forge-test-clone.php'), MU_CLONE);

  installClientArtifact(path.join(contentDir, 'plugins'));
}

// The harness links one plugin — the studio one. The client artifact is a
// separate plugin from the same repo, and the thing worth proving is that it
// installs and activates on the same WordPress without either one needing the
// other. Staged through bin/stage-artifact.mjs, the same code the two-instance
// harness uses, so there is one description of what a client site runs.
function installClientArtifact(pluginsDir) {
  const config = JSON.parse(
    fs.readFileSync(path.resolve(HERE, '..', 'bin', 'artifacts.json'), 'utf8')
  );

  stageArtifact('client', path.join(pluginsDir, config.artifacts.client.slug));
}
