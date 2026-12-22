<?php
/**
 * A site's support: its position, its periods, its hours, over REST.
 *
 * @package Blueworx\Forge
 */

declare( strict_types = 1 );

namespace Blueworx\Forge\Rest;

use Blueworx\Forge\Commerce\Assignments;
use Blueworx\Forge\Commerce\Ledger;
use Blueworx\Forge\Commerce\MinimumTerm;
use Blueworx\Forge\Commerce\PlanChanges;
use Blueworx\Forge\Commerce\Packages;
use Blueworx\Forge\Commerce\ProRata;
use Blueworx\Forge\Commerce\Sales;
use Blueworx\Forge\Commerce\Statement;
use Blueworx\Forge\Commerce\Support;
use Blueworx\Forge\Commerce\Terms;
use Blueworx\Forge\Commerce\WorkHours;
use Blueworx\Forge\Google\Hours as GoogleHours;
use Blueworx\Forge\Google\Meetings as GoogleMeetings;
use Blueworx\Forge\Meetings\Diary;
use Blueworx\Forge\Meetings\MeetingHours;
use Blueworx\Forge\Meetings\Series;
use Blueworx\Forge\Tenancy\Clients;
use Blueworx\Forge\Tenancy\ClientSites;
use Blueworx\Forge\Tenancy\Reach;
use Blueworx\Forge\Work\Items;
use Blueworx\Forge\Work\Lineage;
use WP_REST_Request;

/**
 * What the Support admin page did, as routes, so the studio app is the one
 * place it is done (PR 5 of spec 2026-09-16). The writes are the ones that
 * page made; the rules are `Commerce\Assignments`', `Commerce\Sales`' and
 * `Commerce\Entries`' own, and nothing is checked here that they do not
 * check themselves — a null from the domain becomes the sentence the page
 * showed, and that is all. Every answer is the whole picture for one site,
 * so a screen that has just written never has to read again.
 *
 * COMM-2 is visible in the shape: the preview route and the assign route
 * call the same `ProRata::preview()`, so the figure somebody agreed to and
 * the figure the ledger receives are one figure.
 *
 * Administrators only, reads included: the admin page it replaces requires
 * the same, and a site's commercial record is configuration, not work.
 */
final class SupportController {

	/**
	 * The idempotency operations for the three writes a replay would double —
	 * a period, or a ledger entry. Each is scoped by site when used, so one
	 * retry key cannot answer another site's replay. Suspend, resume and
	 * cancel carry no key: each is idempotent by nature, because a second
	 * call finds nothing to do and is refused.
	 */
	private const ASSIGN_OPERATION = 'support.assign';
	private const TOP_UP_OPERATION = 'support.top_up';
	private const ADJUST_OPERATION = 'support.adjust';

	/**
	 * Registers this controller's routes.
	 *
	 * @param string $route_namespace REST namespace.
	 */
	public static function register_routes( string $route_namespace ): void {
		$scope = array(
			'kind'   => Boundary::SCOPE_OPEN,
			'reason' => 'Support is administrator configuration of a site\'s commercial record, made from the studio for any site.',
		);

		$site = '/client-sites/(?P<site_id>[A-Za-z0-9_\-]+)/support';

		$routes = array(
			array( 'GET', '', 'read' ),
			array( 'GET', '/preview', 'preview' ),
			array( 'GET', '/export', 'export' ),
			array( 'POST', '', 'assign' ),
			array( 'POST', '/top-up', 'top_up' ),
			array( 'POST', '/adjust', 'adjust' ),
			array( 'POST', '/suspend', 'suspend' ),
			array( 'POST', '/resume', 'resume' ),
			array( 'POST', '/cancel', 'cancel' ),
			array( 'POST', '/surecart', 'link' ),
		);

		foreach ( $routes as list( $method, $path, $callback ) ) {
			// #406. A Manager reads the hours of a site they reach; every
			// change here stays the administrator's.
			$read = in_array( $callback, array( 'read', 'export' ), true );

			Server::register_route(
				$route_namespace,
				$site . $path,
				array(
					'methods'             => $method,
					'callback'            => array( self::class, $callback ),
					'permission_callback' => $read ? array( Permissions::class, 'signed_in' ) : array( Permissions::class, 'manage' ),
					'scope'               => $read ? array(
						'kind'   => Boundary::SCOPE_SITE,
						'param'  => 'site_id',
						'record' => 'client_site',
					) : $scope,
				)
			);
		}

		/*
		 * Every client's hours on one table, for Support's All clients
		 * (#402). Open to a Manager like the one-site
		 * read (#406); a set the callback narrows with Reach, like /meetings.
		 */
		Server::register_route(
			$route_namespace,
			'/support-summary',
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'summary' ),
				'permission_callback' => array( Permissions::class, 'signed_in' ),
				'scope'               => array(
					'kind'   => Boundary::SCOPE_LIST,
					'reason' => 'Every client\'s support hours, for the Client picker\'s All clients (#402). Reach::keep_sites() narrows the set the way the site picker does.',
				),
			)
		);
	}

	/**
	 * The whole picture for one site.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function read( WP_REST_Request $request ) {
		$site = ClientSites::get( (string) $request['site_id'] );

		if ( null === $site ) {
			return Boundary::absent( 'client_site' );
		}

		return rest_ensure_response( self::answer( $site ) );
	}

	/**
	 * A site's ledger over a range, for the hours statement (#669): holds
	 * left out, each task named with the milestone and project above it, and
	 * optionally only the work under one project or release.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function export( WP_REST_Request $request ) {
		$site = ClientSites::get( (string) $request['site_id'] );

		if ( null === $site ) {
			return Boundary::absent( 'client_site' );
		}

		$id     = (string) $site['id'];
		$today  = gmdate( 'Y-m-d', bwx_forge_now() );
		$all    = Ledger::for_site( $id );
		$period = Support::entitlement_on( Assignments::for_site( $id ), $today );
		$starts = (string) $period['starts_on'];
		$first  = array() === $all ? '' : gmdate( 'Y-m-d', (int) $all[0]['occurred_at'] );
		$from   = sanitize_text_field( (string) $request->get_param( 'from' ) );
		$to     = sanitize_text_field( (string) $request->get_param( 'to' ) );

		if ( '' === $from ) {
			$from = '' !== $starts ? $starts : ( '' !== $first ? $first : $today );
		}

		if ( '' === $to ) {
			$to = $today;
		}

		$range = Statement::range( $from, $to );

		if ( is_wp_error( $range ) ) {
			return $range;
		}

		$rows  = Lineage::for_site( $id );
		$items = array();

		foreach ( $rows as $row ) {
			if ( in_array( $row['level'], array( 'project', 'milestone' ), true ) ) {
				$items[] = array(
					'id'        => $row['id'],
					'title'     => $row['title'],
					'level'     => $row['level'],
					'parent_id' => $row['parent_id'],
					'archived'  => $row['archived'],
				);
			}
		}

		$under = sanitize_text_field( (string) $request->get_param( 'under' ) );
		$scope = null;

		if ( '' !== $under ) {
			$root = $rows[ $under ] ?? null;

			if ( null === $root || ! in_array( $root['level'], array( 'project', 'milestone' ), true ) ) {
				return new \WP_Error( 'bwx_forge_invalid_scope', 'Pick a project or release on this site.', array( 'status' => 400 ) );
			}

			$scope = array(
				'id'    => $root['id'],
				'title' => $root['title'],
				'level' => $root['level'],
			);
		}

		$entries = array();

		foreach ( Statement::in_range( $all, $range['from'], $range['to'] ) as $entry ) {
			$is_task = WorkHours::SOURCE === (string) $entry['source_type'];

			if ( null !== $scope && ( ! $is_task || ! Lineage::under( $rows, $under, (string) $entry['source_id'] ) ) ) {
				continue;
			}

			$shaped = self::entry( $entry );

			if ( $is_task ) {
				$source_id      = (string) $entry['source_id'];
				$shaped['task'] = array_merge(
					array(
						'id'    => $source_id,
						'title' => (string) ( $rows[ $source_id ]['title'] ?? '' ),
					),
					Lineage::of( $rows, $source_id )
				);
			}

			$entries[] = $shaped;
		}

		$client = Clients::get( (string) $site['client_id'] );

		return rest_ensure_response(
			array(
				'site'             => array(
					'id'   => $id,
					'name' => (string) $site['name'],
				),
				'client'           => array(
					'id'   => (string) $site['client_id'],
					'name' => null === $client ? '' : (string) $client['display_name'],
				),
				'from'             => $from,
				'to'               => $to,
				'opening'          => Statement::sum_through( $all, $range['from'] - 1 ),
				'closing'          => Statement::sum_through( $all, $range['to'] ),
				'held'             => Statement::held_at( $all, $range['to'] ),
				'first_entry_on'   => $first,
				'period_starts_on' => '' !== $starts ? $starts : null,
				'scope'            => $scope,
				'entries'          => $entries,
				'items'            => $items,
			)
		);
	}

	/**
	 * What assigning would write, before it is written (COMM-2).
	 *
	 * With an end date, the pro-rata sum; without one, the whole package to
	 * the end of its own term. Either way these are exactly the numbers
	 * {@see self::assign()} then hands to the domain.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function preview( WP_REST_Request $request ) {
		$site = ClientSites::get( (string) $request['site_id'] );

		if ( null === $site ) {
			return Boundary::absent( 'client_site' );
		}

		$version = Packages::version( sanitize_text_field( (string) $request->get_param( 'package_version' ) ) );

		if ( null === $version ) {
			return Errors::rest( 'unknown_package', __( 'There is no such package.', 'blueworx-forge' ), 404 );
		}

		$from  = sanitize_text_field( (string) $request->get_param( 'from' ) );
		$until = sanitize_text_field( (string) $request->get_param( 'until' ) );

		// The admin form's From field defaults to today, so the preview of
		// nothing typed is the preview of today.
		if ( '' === $from ) {
			$from = gmdate( 'Y-m-d', bwx_forge_now() );
		}

		return rest_ensure_response( array_merge( array( 'ok' => true ), self::grant( $version, $from, $until ) ) );
	}

	/**
	 * Puts the site on a package.
	 *
	 * Replay-safe under an idempotency key: a resend that assigned again
	 * would close the period it just opened and grant the hours twice.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function assign( WP_REST_Request $request ) {
		$site = ClientSites::get( (string) $request['site_id'] );

		if ( null === $site ) {
			return Boundary::absent( 'client_site' );
		}

		$key       = (string) $request->get_header( Idempotency::HEADER );
		$operation = self::ASSIGN_OPERATION . ':' . (string) $site['id'];
		$replay    = self::replay( $key, $operation );

		if ( null !== $replay ) {
			return $replay;
		}

		$body    = (array) $request->get_json_params();
		$version = Packages::version( sanitize_text_field( (string) ( $body['package_version'] ?? '' ) ) );
		$from    = sanitize_text_field( (string) ( $body['starts_on'] ?? '' ) );
		$until   = sanitize_text_field( (string) ( $body['ends_on'] ?? '' ) );

		if ( null === $version || '' === $from ) {
			return self::refused();
		}

		$values = array(
			'client_site_id'     => (string) $site['id'],
			'client_id'          => (string) $site['client_id'],
			'package_version_id' => (string) $version['id'],
			'starts_on'          => $from,
			'note'               => sanitize_text_field( (string) ( $body['note'] ?? '' ) ),

			// #687. Changing the package by hand leaves the site paid for by
			// the same SureCart subscription.
			'surecart_ref'       => self::linked_ref( (string) $site['id'] ),
		);

		/*
		 * COMM-1: an ordinary assignment starts its own twelve-month term and
		 * gets the whole package. A date here means the client asked to align
		 * with a shared renewal, which is the only case pro-rata applies to.
		 * The figures come from the same call the preview route made, so the
		 * two cannot differ.
		 */
		if ( '' !== $until ) {
			$sum = self::grant( $version, $from, $until );

			$values['ends_on']       = $until;
			$values['hours_granted'] = (float) $sum['hours'];
			$values['price_charged'] = (int) $sum['price'];
			$values['prorated']      = true;
		}

		$assigned = Assignments::assign( $values, get_current_user_id() );

		if ( null === $assigned ) {
			return self::refused();
		}

		$response = array_merge( array( 'assignment' => self::period( $assigned ) ), self::answer( $site ) );

		self::remember( $key, $operation, $response );

		return rest_ensure_response( $response );
	}

	/**
	 * Sells the site more hours (#157).
	 *
	 * Replay-safe under an idempotency key: a resend would sell them twice.
	 * Hours of nought or fewer are the domain's refusal, not this route's.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function top_up( WP_REST_Request $request ) {
		$site = ClientSites::get( (string) $request['site_id'] );

		if ( null === $site ) {
			return Boundary::absent( 'client_site' );
		}

		$key       = (string) $request->get_header( Idempotency::HEADER );
		$operation = self::TOP_UP_OPERATION . ':' . (string) $site['id'];
		$replay    = self::replay( $key, $operation );

		if ( null !== $replay ) {
			return $replay;
		}

		$body  = (array) $request->get_json_params();
		$added = Sales::top_up(
			(string) $site['id'],
			(float) ( $body['hours'] ?? 0 ),
			sanitize_text_field( (string) ( $body['reason'] ?? '' ) ),
			get_current_user_id()
		);

		if ( null === $added ) {
			return self::refused();
		}

		$response = array_merge( array( 'entry' => self::entry( $added ) ), self::answer( $site ) );

		self::remember( $key, $operation, $response );

		return rest_ensure_response( $response );
	}

	/**
	 * Corrects the balance by hand, for a stated reason (#157, CAP-3).
	 *
	 * Replay-safe under an idempotency key: a resend would correct it twice.
	 * The missing reason is refused here as well as in the ledger, so the
	 * person gets a sentence about the reason rather than a flat "that could
	 * not be done" — the ledger is still the thing that enforces it.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function adjust( WP_REST_Request $request ) {
		$site = ClientSites::get( (string) $request['site_id'] );

		if ( null === $site ) {
			return Boundary::absent( 'client_site' );
		}

		$key       = (string) $request->get_header( Idempotency::HEADER );
		$operation = self::ADJUST_OPERATION . ':' . (string) $site['id'];
		$replay    = self::replay( $key, $operation );

		if ( null !== $replay ) {
			return $replay;
		}

		$body   = (array) $request->get_json_params();
		$reason = sanitize_text_field( (string) ( $body['reason'] ?? '' ) );

		if ( '' === $reason ) {
			return Errors::rest( 'reason_required', __( 'Say why.', 'blueworx-forge' ), 400 );
		}

		$made = Sales::adjust( (string) $site['id'], (float) ( $body['hours'] ?? 0 ), $reason, get_current_user_id() );

		if ( null === $made ) {
			return self::refused();
		}

		$response = array_merge( array( 'entry' => self::entry( $made ) ), self::answer( $site ) );

		self::remember( $key, $operation, $response );

		return rest_ensure_response( $response );
	}

	/**
	 * Stops the site's cover from a date, leaving its hours alone.
	 *
	 * Idempotent by nature, so it carries no retry key: a second call finds
	 * the site already suspended and is refused.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function suspend( WP_REST_Request $request ) {
		$site = ClientSites::get( (string) $request['site_id'] );

		if ( null === $site ) {
			return Boundary::absent( 'client_site' );
		}

		$body = (array) $request->get_json_params();
		$bad  = self::bad_date( $body );

		if ( null !== $bad ) {
			return $bad;
		}

		$stopped = Assignments::suspend(
			(string) $site['id'],
			self::from( $body ),
			get_current_user_id(),
			sanitize_text_field( (string) ( $body['note'] ?? '' ) )
		);

		return null === $stopped ? self::refused() : rest_ensure_response( self::answer( $site ) );
	}

	/**
	 * Puts a suspended site back on cover from a date.
	 *
	 * Idempotent by nature, so it carries no retry key: a second call finds
	 * nothing suspended and is refused.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function resume( WP_REST_Request $request ) {
		$site = ClientSites::get( (string) $request['site_id'] );

		if ( null === $site ) {
			return Boundary::absent( 'client_site' );
		}

		$body = (array) $request->get_json_params();
		$bad  = self::bad_date( $body );

		if ( null !== $bad ) {
			return $bad;
		}

		$back = Assignments::resume( (string) $site['id'], self::from( $body ), get_current_user_id() );

		return null === $back ? self::refused() : rest_ensure_response( self::answer( $site ) );
	}

	/**
	 * Ends the site's cover for good from a date. The hours stay (COMM-4).
	 *
	 * Idempotent by nature, so it carries no retry key: a second call finds
	 * nothing running and is refused.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function cancel( WP_REST_Request $request ) {
		$site = ClientSites::get( (string) $request['site_id'] );

		if ( null === $site ) {
			return Boundary::absent( 'client_site' );
		}

		$body = (array) $request->get_json_params();
		$bad  = self::bad_date( $body );

		// A date that does not parse as one must not slip past the minimum
		// term below and then be read by the write as something earlier.
		if ( null !== $bad ) {
			return $bad;
		}

		$from    = self::from( $body );
		$started = MinimumTerm::started_on( Assignments::for_site( (string) $site['id'] ) );

		// #687. Clients get the year's hours up front, so there is no cancelling
		// inside the first six months — said here, and said why.
		if ( MinimumTerm::blocks( $started, $from ) ) {
			return Errors::rest( 'minimum_term', MinimumTerm::reason( $started ), 409 );
		}

		$done = Assignments::cancel( (string) $site['id'], $from, get_current_user_id(), Support::CANCELLED );

		return $done ? rest_ensure_response( self::answer( $site ) ) : self::refused();
	}

	/**
	 * Says which SureCart subscription pays for the site's running period, so
	 * a change of plan in SureCart changes its hours (#687). An empty one
	 * unlinks it.
	 *
	 * Idempotent by nature, so it carries no retry key.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function link( WP_REST_Request $request ) {
		$site = ClientSites::get( (string) $request['site_id'] );

		if ( null === $site ) {
			return Boundary::absent( 'client_site' );
		}

		$body = (array) $request->get_json_params();
		$ref  = sanitize_text_field( (string) ( $body['subscription'] ?? '' ) );
		$user = '' === $ref ? '' : Assignments::site_for_ref( $ref );

		// One subscription pays for one site; moving it is unlinking it first.
		if ( '' !== $user && (string) $site['id'] !== $user ) {
			return Errors::rest( 'subscription_in_use', __( 'That subscription already pays for another site. Unlink it there first.', 'blueworx-forge' ), 409 );
		}

		return Assignments::link( (string) $site['id'], $ref ) ? rest_ensure_response( self::answer( $site ) ) : self::refused();
	}

	/**
	 * Every reachable site's hours on one table, for Support's All clients
	 * (#402): what it is on, what the running period gave, what has been
	 * spent since it started, and what is left.
	 *
	 * A handful of queries whatever the number of sites — the periods, the
	 * balances, the spend and the package names are each read once for all
	 * of them.
	 *
	 * @return \WP_REST_Response
	 */
	public static function summary() {
		$sites = Reach::keep_sites( Boundary::current(), ClientSites::all( 'active' ), 'id' );
		$ids   = array_map( 'strval', array_column( $sites, 'id' ) );
		$today = gmdate( 'Y-m-d', bwx_forge_now() );

		$names = array();

		foreach ( Clients::all( null ) as $client ) {
			$names[ (string) $client['id'] ] = (string) $client['display_name'];
		}

		$periods  = Assignments::for_sites( $ids );
		$balances = Ledger::balances( $ids );
		$running  = array();
		$since    = array();

		foreach ( $ids as $id ) {
			$running[ $id ] = Support::entitlement_on( $periods[ $id ] ?? array(), $today );

			if ( '' !== (string) $running[ $id ]['starts_on'] ) {
				$since[ $id ] = (int) strtotime( $running[ $id ]['starts_on'] . ' 00:00:00 UTC' );
			}
		}

		$used     = Ledger::used_since( $since );
		$versions = Packages::versions( array_column( $running, 'package_version_id' ) );
		$rows     = array();

		foreach ( $sites as $site ) {
			$id      = (string) $site['id'];
			$now     = $running[ $id ];
			$state   = (string) $now['state'];
			$version = $versions[ (string) $now['package_version_id'] ] ?? null;

			$rows[] = array(
				'site_id'         => $id,
				'site_name'       => (string) $site['name'],
				'client_id'       => (string) $site['client_id'],
				'client_name'     => $names[ (string) $site['client_id'] ] ?? '',
				'state'           => $state,
				'label'           => Support::label( $state ),
				'package_name'    => null === $version ? '' : (string) $version['name'],
				'package_version' => null === $version ? 0 : (int) $version['version'],
				'hours'           => (float) $now['hours_granted'],
				'used'            => $used[ $id ] ?? 0.0,
				'left'            => $balances[ $id ] ?? 0.0,
			);
		}

		usort(
			$rows,
			static function ( array $a, array $b ): int {
				return strcasecmp( $a['client_name'] . ' ' . $a['site_name'], $b['client_name'] . ' ' . $b['site_name'] );
			}
		);

		return rest_ensure_response(
			array(
				'ok'    => true,
				'sites' => $rows,
			)
		);
	}

	/* ------------------------------------------------------------ private */

	/**
	 * The refusal for a date that is not a real YYYY-MM-DD, or null when it is
	 * one or none was sent.
	 *
	 * @param array<string, mixed> $body The request body.
	 * @return \WP_Error|null
	 */
	private static function bad_date( array $body ): ?\WP_Error {
		$from = sanitize_text_field( (string) ( $body['from'] ?? '' ) );

		if ( '' === $from ) {
			return null;
		}

		$real = 1 === preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $from, $m ) && checkdate( (int) $m[2], (int) $m[3], (int) $m[1] );

		return $real ? null : Errors::rest( 'invalid_date', __( 'Give the date as YYYY-MM-DD.', 'blueworx-forge' ), 400 );
	}

	/**
	 * The date an action takes effect from, defaulting to today — as the
	 * admin page's forms do.
	 *
	 * @param array<string, mixed> $body The request body.
	 * @return string YYYY-MM-DD.
	 */
	private static function from( array $body ): string {
		$from = sanitize_text_field( (string) ( $body['from'] ?? '' ) );

		return '' === $from ? gmdate( 'Y-m-d', bwx_forge_now() ) : $from;
	}

	/**
	 * What a package version grants from a date: pro-rated to an end date
	 * when one is given, the whole package to its own term end when not.
	 *
	 * One method for both the preview and the write (COMM-2).
	 *
	 * @param array<string, mixed> $version The package version.
	 * @param string               $from    YYYY-MM-DD, the first day covered.
	 * @param string               $until   YYYY-MM-DD, the last day covered, or '' for a full term.
	 * @return array<string, mixed> hours, price, currency, ends_on, prorated.
	 */
	private static function grant( array $version, string $from, string $until ): array {
		if ( '' !== $until ) {
			$sum = ProRata::preview( $version, $from, $until );

			return array(
				'hours'    => (float) $sum['hours'],
				'price'    => (int) $sum['price'],
				'currency' => (string) $sum['currency'],
				'ends_on'  => $until,
				'prorated' => true,
			);
		}

		return array(
			'hours'    => Terms::total_hours( $version ),
			'price'    => Terms::total_price( $version ),
			'currency' => (string) $version['currency'],
			'ends_on'  => ProRata::term_end( $from, (int) $version['validity_months'] ),
			'prorated' => false,
		);
	}

	/**
	 * The refusal for anything the domain would not do from where the site
	 * is: an unknown package, a missing date, a suspension of a site already
	 * suspended, an adjustment below nought.
	 *
	 * @return \WP_Error
	 */
	private static function refused() {
		return Errors::rest( 'support_refused', __( 'That could not be done from the site\'s current position.', 'blueworx-forge' ), 400 );
	}

	/**
	 * The remembered answer for a retry key, if there is one; an error when
	 * the key cannot be used; null when there is nothing to replay.
	 *
	 * @param string $key       The Idempotency-Key header, or ''.
	 * @param string $operation The operation, scoped by site.
	 * @return \WP_REST_Response|\WP_Error|null
	 */
	private static function replay( string $key, string $operation ) {
		if ( '' === $key ) {
			return null;
		}

		if ( ! Idempotency::is_valid_key( $key ) ) {
			return Errors::rest( 'invalid_idempotency_key', __( 'That retry key cannot be used.', 'blueworx-forge' ), 400 );
		}

		$replay = Idempotency::replay( $operation, $key );

		return null === $replay ? null : rest_ensure_response( $replay );
	}

	/**
	 * Keeps an answer for its retry key, when there was one.
	 *
	 * @param string               $key       The Idempotency-Key header, or ''.
	 * @param string               $operation The operation, scoped by site.
	 * @param array<string, mixed> $response  What was answered.
	 */
	private static function remember( string $key, string $operation, array $response ): void {
		if ( '' !== $key ) {
			Idempotency::remember( $operation, $key, $response );
		}
	}

	/**
	 * What every route answers with: the site, its position today, every
	 * period it has been in, every hour it has, and the packages it could be
	 * put on — the four panels of the admin page, as one answer.
	 *
	 * @param array<string, mixed> $site The site.
	 * @return array<string, mixed>
	 */
	private static function answer( array $site ): array {
		$id     = (string) $site['id'];
		$today  = gmdate( 'Y-m-d', bwx_forge_now() );
		$answer = Assignments::entitlement_on( $id, $today );
		$state  = (string) $answer['state'];

		return array(
			'ok'           => true,
			'site'         => array(
				'id'        => $id,
				'name'      => (string) $site['name'],
				'client_id' => (string) $site['client_id'],
			),
			'position'     => array(
				'state'         => $state,
				'label'         => Support::label( $state ),
				'may_use_hours' => (bool) $answer['may_use_hours'],
				'covered_until' => '' !== (string) $answer['ends_on'] ? (string) $answer['ends_on'] : null,
				'balance'       => Ledger::balance( $id ),
			),
			'periods'      => array_map( array( self::class, 'period' ), Assignments::for_site( $id ) ),

			// #687. What each move between packages did to the hours, and the
			// minimum term a cancel is held against.
			'plan_changes' => self::plan_changes( $id ),
			'surecart_ref' => self::linked_ref( $id ),
			'minimum_term' => self::minimum_term( $id, $today ),
			'ledger'       => array_map( array( self::class, 'entry' ), Ledger::for_site( $id ) ),
			// #406. What is sold, and for what, is the administrator's.
			'packages'     => Permissions::manage() ? self::packages() : array(),
		);
	}

	/**
	 * The SureCart subscription paying for a site now: the link on its running
	 * period or, with none running, on its last one.
	 *
	 * @param string $site_id The site.
	 * @return string '' when it is not linked.
	 */
	public static function linked_ref( string $site_id ): string {
		$periods = Assignments::for_site( $site_id );
		$current = Assignments::current( $site_id ) ?? ( array() === $periods ? null : end( $periods ) );

		return null === $current ? '' : (string) $current['surecart_ref'];
	}

	/**
	 * A site's plan changes as the caller may see them: what they cost is the
	 * administrator's, like every other price here (#406), so anybody else
	 * gets the hours and the reason, which carries none.
	 *
	 * @param string $site_id The site.
	 * @return array<int, array<string, mixed>>
	 */
	private static function plan_changes( string $site_id ): array {
		$changes = PlanChanges::for_site( $site_id );

		if ( ! Permissions::manage() ) {
			foreach ( $changes as $at => $change ) {
				unset( $changes[ $at ]['settle_amount'], $changes[ $at ]['currency'] );
			}
		}

		return $changes;
	}

	/**
	 * Where a site stands against the six-month minimum term.
	 *
	 * @param string $site_id The site.
	 * @param string $today   YYYY-MM-DD.
	 * @return array<string, mixed>
	 */
	public static function minimum_term( string $site_id, string $today ): array {
		$started = MinimumTerm::started_on( Assignments::for_site( $site_id ) );

		return array(
			'started_on'   => '' === $started ? null : $started,
			'allowed_from' => '' === $started ? null : MinimumTerm::allowed_from( $started ),
			'can_cancel'   => ! MinimumTerm::blocks( $started, $today ),
			'reason'       => '' === $started ? '' : MinimumTerm::reason( $started ),
		);
	}

	/**
	 * One period as the screen shows it: the row, with the package named.
	 *
	 * @param array<string, mixed> $period The period.
	 * @return array<string, mixed>
	 */
	private static function period( array $period ): array {
		$version = Packages::version( (string) $period['package_version_id'] );

		// #406. What was charged is the administrator's too.
		if ( ! Permissions::manage() ) {
			unset( $period['price_charged'], $period['currency'] );
		}

		return array_merge(
			$period,
			array(
				'package_name'    => null === $version ? '' : (string) $version['name'],
				'package_version' => null === $version ? 0 : (int) $version['version'],
			)
		);
	}

	/**
	 * One ledger entry as the screen shows it: the row, with the day it
	 * counts from, what it was against (#158), and what that thing is called
	 * (2026-09-20) — "Weekly check-in on 2026-09-26", or the task's title —
	 * because a column of "Meeting reserved" lines with nothing to tell them
	 * apart explains no balance to anybody.
	 *
	 * @param array<string, mixed> $entry The entry.
	 * @return array<string, mixed>
	 */
	private static function entry( array $entry ): array {
		// Not said twice where the line's own reason already says it (#432).
		$about = self::about( (string) $entry['source_type'], (string) $entry['source_id'] );

		return array_merge(
			$entry,
			array(
				'when'   => gmdate( 'Y-m-d', (int) $entry['occurred_at'] ),
				'source' => (string) $entry['source_type'] . ':' . (string) $entry['source_id'],
				'about'  => (string) ( $entry['reason'] ?? '' ) === $about ? '' : $about,
			)
		);
	}

	/**
	 * What a ledger line was for, in words.
	 *
	 * Looked up once per thing, not once per line: a year's ledger names the
	 * same weekly meeting fifty times.
	 *
	 * @param string $type The source type.
	 * @param string $id   The source id.
	 * @return string The name, or '' where there is nothing to name.
	 */
	private static function about( string $type, string $id ): string {
		static $names = array();

		$key = $type . ':' . $id;

		if ( isset( $names[ $key ] ) ) {
			return $names[ $key ];
		}

		$names[ $key ] = '';

		if ( MeetingHours::SOURCE === $type ) {
			$meeting = Diary::get( $id );
			$series  = null === $meeting ? null : Series::get( (string) $meeting['series_id'] );

			if ( null !== $meeting && null !== $series ) {
				$names[ $key ] = sprintf(
					/* translators: 1: the meeting's title, 2: its date. */
					__( '%1$s on %2$s', 'blueworx-forge' ),
					(string) $series['title'],
					(string) $meeting['on']
				);
			} elseif ( null === $meeting ) {
				// Taken away when its series changed (2026-09-28, #432). Its
				// release named it, so the lines before that still can.
				foreach ( Ledger::for_source( $type, $id ) as $line ) {
					if ( '' !== (string) ( $line['reason'] ?? '' ) ) {
						$names[ $key ] = (string) $line['reason'];
						break;
					}
				}
			}
		} elseif ( GoogleHours::SOURCE === $type ) {
			// #606. A meeting from Google Calendar; once gone, its lines
			// still name it.
			$meeting = GoogleMeetings::get( $id );

			if ( null !== $meeting ) {
				$names[ $key ] = GoogleHours::name( $meeting );
			} else {
				foreach ( Ledger::for_source( $type, $id ) as $line ) {
					if ( '' !== (string) ( $line['reason'] ?? '' ) ) {
						$names[ $key ] = (string) $line['reason'];
						break;
					}
				}
			}
		} elseif ( WorkHours::SOURCE === $type ) {
			$item = Items::get( $id );

			$names[ $key ] = null === $item ? '' : (string) $item['title'];
		}

		return $names[ $key ];
	}

	/**
	 * What the site could be put on: every package on the shelf, with the
	 * version in force. A package with no version yet is not an offer and is
	 * left out, as the admin page leaves it out.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function packages(): array {
		$packages = Packages::all( Terms::ACTIVE );
		$versions = Packages::current_versions( array_column( $packages, 'id' ) );
		$offered  = array();

		foreach ( $packages as $package ) {
			$version = $versions[ (string) $package['id'] ] ?? null;

			if ( null === $version ) {
				continue;
			}

			$offered[] = array(
				'id'      => (string) $package['id'],
				'name'    => (string) $package['name'],
				'current' => array(
					'id'              => (string) $version['id'],
					// The whole term's figures, since the picker reads
					// "12h for 12 months, GBP 1,200" (2026-09-21).
					'hours'           => Terms::total_hours( $version ),
					'price'           => Terms::total_price( $version ),
					'currency'        => (string) $version['currency'],
					'validity_months' => (int) $version['validity_months'],
				),
			);
		}

		return $offered;
	}
}
