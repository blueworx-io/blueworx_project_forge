<?php
/**
 * Whether each client site's address loads.
 *
 * @package Blueworx\Forge
 */

declare( strict_types = 1 );

namespace Blueworx\Forge\Cloudways;

use Blueworx\Forge\Tenancy\ClientSites;

/**
 * #629. A server can be running while the site on it is not: a crashed PHP
 * pool, a broken update and a lapsed certificate all leave Cloudways green.
 * So Forge also visits each active client site's own address on a schedule
 * and keeps what came back.
 *
 * A site does not load when nothing answers, the request times out, or it
 * answers with a 5xx. Any other answer, including a 404 or a login
 * redirect, is the site loading: it is up and talking, and what it says is
 * its own business. The flag is the last visit's answer, so it clears by
 * itself the next time the site loads.
 *
 * The visit is made with the safe request functions, which refuse addresses
 * that point inside the studio's own network.
 */
final class SiteCheck {

	/**
	 * Where the last visit to each site is kept.
	 */
	public const OPTION = 'bwx_forge_site_checks';

	/**
	 * The scheduled job.
	 */
	public const HOOK = 'bwx_forge_site_check';

	/**
	 * The job's interval.
	 */
	public const INTERVAL = 'bwx_forge_quarter_hour';

	/**
	 * How long a site has to answer, in seconds.
	 */
	private const TIMEOUT = 10;

	/**
	 * How long one scheduled run keeps visiting before it leaves the rest for
	 * the next, in seconds. The sites visited longest ago go first, so every
	 * site comes round.
	 */
	private const BUDGET = 240;

	/**
	 * How many flagged sites Check now looks at again, so one press stays short.
	 */
	private const RETRY_BATCH = 5;

	/**
	 * Whether this request has already queued its retry.
	 *
	 * @var bool
	 */
	private static $retry_queued = false;

	/**
	 * Hooks up the scheduled visit, scheduling it lazily like the other jobs,
	 * so a site that updated into this feature gets it without being
	 * reactivated.
	 */
	public static function register(): void {
		add_filter( 'cron_schedules', array( self::class, 'schedules' ) );
		add_action( self::HOOK, array( self::class, 'scheduled' ) );

		// Not only from the admin: a studio that works in the app alone gets it too.
		if ( false === wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time() + 5 * MINUTE_IN_SECONDS, self::INTERVAL, self::HOOK );
		}
	}

	/**
	 * Adds the quarter-hour interval, unless something already has.
	 *
	 * @param mixed $schedules The intervals WordPress knows.
	 * @return mixed
	 */
	public static function schedules( $schedules ) {
		if ( is_array( $schedules ) && ! isset( $schedules[ self::INTERVAL ] ) ) {
			$schedules[ self::INTERVAL ] = array(
				'interval' => 15 * MINUTE_IN_SECONDS,
				'display'  => __( 'Every fifteen minutes', 'blueworx-forge' ),
			);
		}

		return $schedules;
	}

	/**
	 * Clears the scheduled visit.
	 */
	public static function unschedule(): void {
		wp_clear_scheduled_hook( self::HOOK );
	}

	/**
	 * The scheduled visit: every active site. A wrapper, because WordPress
	 * hands a hooked function an empty string it would take for its first
	 * argument.
	 */
	public static function scheduled(): void {
		self::run();
	}

	/**
	 * Visits the sites.
	 *
	 * What is saved is only what this run visited, laid over what is kept at
	 * the end, and a result never replaces a newer one. A scheduled round and
	 * a Check now that overlap therefore cannot undo each other.
	 *
	 * @param array<int, array<string, mixed>>|null $sites        Client sites to visit; the active ones when null.
	 * @param bool                                  $only_failing Visit only the sites last seen not loading, to see whether they are back.
	 * @param int                                   $limit        Most sites to visit; 0 for no limit but the time budget.
	 */
	public static function run( ?array $sites = null, bool $only_failing = false, int $limit = 0 ): void {
		$sites   = self::with_address( is_array( $sites ) ? $sites : ClientSites::all( 'active' ) );
		$started = time();
		$before  = self::stored();
		$order   = array_keys( $sites );
		$visited = array();

		// Visited longest ago first, never-visited ones before any.
		usort(
			$order,
			static function ( string $a, string $b ) use ( $before ): int {
				return (int) ( $before[ $a ]['checked_at'] ?? 0 ) <=> (int) ( $before[ $b ]['checked_at'] ?? 0 );
			}
		);

		foreach ( $order as $id ) {
			$was = $before[ $id ] ?? null;

			// A result for an address the site no longer has says nothing about it.
			if ( null !== $was && (string) $was['url'] !== (string) $sites[ $id ]['url'] ) {
				$was = null;
			}

			if ( $only_failing && ( null === $was || ! empty( $was['loads'] ) ) ) {
				continue;
			}

			if ( time() - $started > self::BUDGET || ( $limit > 0 && count( $visited ) >= $limit ) ) {
				break;
			}

			$visited[ $id ] = self::visit( $sites[ $id ], $was );
		}

		// What is no longer a site with an address is forgotten.
		$latest = array_intersect_key( self::stored(), $sites );

		foreach ( $visited as $id => $result ) {
			if ( (int) ( $latest[ $id ]['checked_at'] ?? 0 ) <= (int) $result['checked_at'] ) {
				$latest[ $id ] = $result;
			}
		}

		update_option( self::OPTION, $latest, false );
	}

	/**
	 * Looks again at the sites that were not loading, once the answer to the
	 * request in hand has gone, so Check now never waits on a slow site.
	 */
	public static function retry_after_response(): void {
		if ( ! self::$retry_queued ) {
			self::$retry_queued = true;
			add_action( 'shutdown', array( self::class, 'retry' ) );
		}
	}

	/**
	 * Looks again at a few of the sites that were not loading.
	 *
	 * Nothing here may reach the person who asked: whatever it prints is
	 * thrown away, and anything that goes wrong is left for the next round.
	 */
	public static function retry(): void {
		if ( function_exists( 'fastcgi_finish_request' ) ) {
			fastcgi_finish_request();
		} elseif ( function_exists( 'litespeed_finish_request' ) ) {
			litespeed_finish_request();
		}

		ob_start();

		try {
			self::run( null, true, self::RETRY_BATCH );
		} catch ( Throwable $thrown ) {
			unset( $thrown );
		} finally {
			ob_end_clean();
		}
	}

	/**
	 * What was last seen of each site, the ones not loading first.
	 *
	 * @param array<int, array<string, mixed>>|null $sites Client sites, for their names; the active ones when null.
	 * @return array<int, array<string, mixed>>
	 */
	public static function report( ?array $sites = null ): array {
		$sites  = self::with_address( is_array( $sites ) ? $sites : ClientSites::all( 'active' ) );
		$report = array();

		foreach ( self::stored() as $id => $seen ) {
			// Only what was seen at the address the site has now.
			if ( ! isset( $sites[ $id ] ) || (string) $sites[ $id ]['url'] !== (string) $seen['url'] ) {
				continue;
			}

			$report[] = array(
				'client_site_id' => (string) $id,
				'site_name'      => (string) ( $sites[ $id ]['name'] ?? '' ),
				'url'            => (string) $seen['url'],
				'loads'          => (bool) $seen['loads'],
				'detail'         => (string) $seen['detail'],
				'since'          => (int) $seen['since'],
				'checked_at'     => (int) $seen['checked_at'],
			);
		}

		usort(
			$report,
			static function ( array $a, array $b ): int {
				return array( $a['loads'], $a['site_name'] ) <=> array( $b['loads'], $b['site_name'] );
			}
		);

		return $report;
	}

	/**
	 * Visits one site.
	 *
	 * @param array<string, mixed>      $site The client site, with its address.
	 * @param array<string, mixed>|null $was  What was seen last time.
	 * @return array<string, mixed>
	 */
	private static function visit( array $site, ?array $was ): array {
		$url      = (string) $site['url'];
		$response = wp_safe_remote_get(
			$url,
			array(
				'timeout'             => self::TIMEOUT,
				'redirection'         => 3,
				'limit_response_size' => 1024,
				'user-agent'          => 'Blueworx Forge site check',
			)
		);
		$now      = bwx_forge_now();
		$detail   = self::failure( $response );
		$loads    = '' === $detail;

		// When it started being what it is now.
		$same  = null !== $was && (string) $was['url'] === $url && (bool) $was['loads'] === $loads;
		$since = $same ? (int) $was['since'] : $now;

		return array(
			'url'        => $url,
			'loads'      => $loads,
			'detail'     => $detail,
			'since'      => $since,
			'checked_at' => $now,
		);
	}

	/**
	 * What is wrong with an answer.
	 *
	 * @param mixed $response What the request returned.
	 * @return string '' when the site loaded.
	 */
	private static function failure( $response ): string {
		if ( is_wp_error( $response ) ) {
			return false !== stripos( $response->get_error_message(), 'timed out' )
				? __( 'Timed out', 'blueworx-forge' )
				: __( 'No answer', 'blueworx-forge' );
		}

		$code = (int) wp_remote_retrieve_response_code( $response );

		if ( $code >= 500 ) {
			/* translators: %d: the HTTP status the site answered with, such as 503. */
			return sprintf( __( 'Error %d', 'blueworx-forge' ), $code );
		}

		return 0 === $code ? __( 'No answer', 'blueworx-forge' ) : '';
	}

	/**
	 * Sites that have an address, by id, the address ready to visit.
	 *
	 * @param array<int, array<string, mixed>> $sites Client sites.
	 * @return array<string, array<string, mixed>>
	 */
	private static function with_address( array $sites ): array {
		$kept = array();

		foreach ( $sites as $site ) {
			$url = trim( (string) ( $site['url'] ?? '' ) );
			$id  = (string) ( $site['id'] ?? '' );

			if ( '' === $url || '' === $id ) {
				continue;
			}

			$site['url'] = false === strpos( $url, '://' ) ? 'https://' . $url : $url;
			$kept[ $id ] = $site;
		}

		return $kept;
	}

	/**
	 * What is kept.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function stored(): array {
		$stored = get_option( self::OPTION, array() );

		return is_array( $stored ) ? $stored : array();
	}
}
