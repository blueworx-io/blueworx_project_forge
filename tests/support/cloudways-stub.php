<?php
/**
 * A stand-in for the Cloudways API, for the test suite only (#621).
 *
 * Copied into the test WordPress's mu-plugins directory by
 * tests/e2e/helpers/cloudways.js before a spec that needs it, and removed
 * afterwards. Never shipped: tests/ is outside every build allowlist.
 *
 * Any access token starting `good-` is accepted (#645); any other token is
 * refused, and so is the old v1 API with its email-and-key exchange. The server list is whatever the spec put in through the route at
 * the bottom, and every server-list read is counted, so a spec can see that
 * opening the page twice asked once.
 *
 * It answers inside the same request rather than over HTTP: the suite blocks
 * outbound requests (tests/global-setup.js).
 *
 * @package Blueworx\Forge
 */

declare( strict_types = 1 );

const BWX_FORGE_CLOUDWAYS_STUB_OPTION = 'bwx_forge_cloudways_stub';

/**
 * The stub's state.
 *
 * @return array<string, mixed>
 */
function bwx_forge_cloudways_stub_state(): array {
	$state = get_option( BWX_FORGE_CLOUDWAYS_STUB_OPTION, array() );

	return array_merge(
		array(
			'servers'      => array(),
			'reads'        => 0,
			'down'         => false,
			// #629. Host => 'ok', 'timeout' or an HTTP status.
			'site_answers' => array(),
		),
		is_array( $state ) ? $state : array()
	);
}

/**
 * A response shaped the way wp_remote_* returns it.
 *
 * @param array<string, mixed> $body   JSON body.
 * @param int                  $status HTTP status.
 * @return array<string, mixed>
 */
function bwx_forge_cloudways_stub_response( array $body, int $status = 200 ): array {
	return array(
		'headers'  => array( 'content-type' => 'application/json' ),
		'body'     => (string) wp_json_encode( $body ),
		'response' => array(
			'code'    => $status,
			'message' => 200 === $status ? 'OK' : 'Error',
		),
		'cookies'  => array(),
		'filename' => null,
	);
}

add_filter(
	'pre_http_request',
	/**
	 * Answers Forge's calls to Cloudways before WordPress tries the network.
	 *
	 * @param false|array|WP_Error $answer What an earlier filter decided.
	 * @param array<string, mixed> $args   The request.
	 * @param string               $url    Where it was going.
	 * @return false|array|WP_Error
	 */
	static function ( $answer, array $args, string $url ) {
		if ( 0 !== strpos( $url, 'https://api.cloudways.com/api/' ) ) {
			return $answer;
		}

		$state = bwx_forge_cloudways_stub_state();

		if ( $state['down'] ) {
			return new WP_Error( 'http_request_failed', 'Cloudways stand-in is down.' );
		}

		// Retired with the legacy API keys.
		if ( 0 !== strpos( $url, 'https://api.cloudways.com/api/v2/' ) ) {
			return bwx_forge_cloudways_stub_response( array( 'error' => 'gone' ), 410 );
		}

		if ( 0 !== strpos( (string) ( $args['headers']['Authorization'] ?? '' ), 'Bearer good-' ) ) {
			return bwx_forge_cloudways_stub_response( array( 'error' => 'unauthorised' ), 401 );
		}

		++$state['reads'];
		update_option( BWX_FORGE_CLOUDWAYS_STUB_OPTION, $state, false );

		return bwx_forge_cloudways_stub_response(
			array(
				'status'  => true,
				'servers' => $state['servers'],
			)
		);
	},
	PHP_INT_MAX,
	3
);

add_filter(
	'pre_http_request',
	/**
	 * Answers Forge's visits to client sites (#629): whatever the spec set for
	 * that host in `site_answers` — 'ok', 'timeout' or a status such as '503'.
	 * A host the spec did not set is left to the suite's own outbound block.
	 *
	 * @param false|array|WP_Error $answer What an earlier filter decided.
	 * @param array<string, mixed> $args   The request.
	 * @param string               $url    Where it was going.
	 * @return false|array|WP_Error
	 */
	static function ( $answer, array $args, string $url ) {
		$host    = preg_replace( '/^www\./', '', strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) ) );
		$answers = (array) ( bwx_forge_cloudways_stub_state()['site_answers'] ?? array() );

		if ( ! isset( $answers[ $host ] ) ) {
			return $answer;
		}

		if ( 'timeout' === $answers[ $host ] ) {
			return new WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out after 10001 milliseconds' );
		}

		return bwx_forge_cloudways_stub_response( array(), 'ok' === $answers[ $host ] ? 200 : (int) $answers[ $host ] );
	},
	PHP_INT_MAX,
	3
);

add_action(
	'rest_api_init',
	static function (): void {
		register_rest_route(
			'bwx-forge-test/v1',
			'/site-check',
			array(
				'methods'             => 'POST',
				'permission_callback' => '__return_true',
				'callback'            => static function ( WP_REST_Request $request ) {
					// What WordPress cron does when a job is due: the fifteen-minute
					// round, or (job=now) the one-off look after Check now.
					do_action( 'now' === $request->get_param( 'job' ) ? 'bwx_forge_site_check_now' : 'bwx_forge_site_check' );

					return rest_ensure_response( array( 'ran' => true ) );
				},
			)
		);

		register_rest_route(
			'bwx-forge-test/v1',
			'/cloudways',
			array(
				'methods'             => 'POST',
				'permission_callback' => '__return_true',
				'callback'            => static function ( WP_REST_Request $request ) {
					$body  = (array) $request->get_json_params();
					$state = bwx_forge_cloudways_stub_state();

					foreach ( array( 'servers', 'down', 'site_answers' ) as $field ) {
						if ( array_key_exists( $field, $body ) ) {
							$state[ $field ] = $body[ $field ];
						}
					}

					if ( ! empty( $body['reset'] ) ) {
						$state['reads'] = 0;
					}

					update_option( BWX_FORGE_CLOUDWAYS_STUB_OPTION, $state, false );

					return rest_ensure_response( $state );
				},
			)
		);

		register_rest_route(
			'bwx-forge-test/v1',
			'/cloudways',
			array(
				'methods'             => 'GET',
				'permission_callback' => '__return_true',
				'callback'            => static function () {
					return rest_ensure_response( bwx_forge_cloudways_stub_state() );
				},
			)
		);
	}
);
