<?php
/**
 * Whether each client site's address loads.
 *
 * @package Blueworx\Forge
 */

declare( strict_types = 1 );

namespace Blueworx\Forge\Cloudways;

use Blueworx\Forge\Tenancy\ClientSites;
use Throwable;
use WP_Error;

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
	 * Held while results are saved, so two runs cannot save over each other.
	 */
	private const LOCK = 'bwx_forge_site_checks_lock';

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
	 * How many sites one Check now request looks at: a site can take its
	 * timeout again for each redirect it follows, so one is what stays well
	 * under a host's request limit.
	 */
	private const RETRY_BATCH = 1;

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
	 * @param array<int, array<string, mixed>>|null $sites Client sites to visit; the active ones when null.
	 * @param array<int, string>|null               $only  Visit only these sites, by id; every one when null.
	 */
	public static function run( ?array $sites = null, ?array $only = null ): void {
		$sites   = self::with_address( is_array( $sites ) ? $sites : ClientSites::all( 'active' ) );
		$started = time();
		$before  = self::stored();
		$order   = array_keys( null === $only ? $sites : array_intersect_key( $sites, array_flip( $only ) ) );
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

			if ( time() - $started > self::BUDGET ) {
				break;
			}

			$visited[ $id ] = self::visit( $sites[ $id ], $was );
		}

		self::locked(
			static function () use ( $visited, $sites ): void {
				// Read again, past any copy this request is holding: another run
				// may have saved while this one was visiting.
				wp_cache_delete( self::OPTION, 'options' );

				// What is no longer a site with an address is forgotten.
				$latest = array_intersect_key( self::stored(), $sites );

				foreach ( $visited as $id => $result ) {
					if ( (int) ( $latest[ $id ]['checked_at'] ?? 0 ) <= (int) $result['checked_at'] ) {
						$latest[ $id ] = $result;
					}
				}

				update_option( self::OPTION, $latest, false );
			}
		);
	}

	/**
	 * Runs something with the save lock held, so the read, the merge and the
	 * write of two runs cannot interleave. A lock is only trusted for thirty
	 * seconds, so a run that died cannot hold up the others for good; a run
	 * that still has no lock after that saves nothing.
	 *
	 * @param callable $work What to do.
	 */
	private static function locked( callable $work ): void {
		$held  = false;
		$began = time();

		while ( ! $held && time() - $began <= 35 ) {
			$held = add_option( self::LOCK, (string) time(), '', false );

			if ( ! $held ) {
				wp_cache_delete( self::LOCK, 'options' );

				if ( time() - (int) get_option( self::LOCK, 0 ) > 30 ) {
					delete_option( self::LOCK );
				} else {
					usleep( 200000 );
				}
			}
		}

		// Not saving beats writing over another run's results: the next round
		// visits these sites again.
		if ( ! $held ) {
			return;
		}

		try {
			$work();
		} finally {
			delete_option( self::LOCK );
		}
	}

	/**
	 * Looks again at some sites, for Check now: the screen names them, a few
	 * at a time, so no request waits on more than a few slow sites. Only
	 * sites that are active and have an address are visited.
	 *
	 * @param array<int, string>                    $ids   The sites' ids; only the first few are looked at.
	 * @param array<int, array<string, mixed>>|null $sites Client sites; the active ones when null.
	 */
	public static function retry( array $ids, ?array $sites = null ): void {
		$ids = array_slice( array_values( array_unique( array_map( 'strval', $ids ) ) ), 0, self::RETRY_BATCH );

		if ( array() !== $ids ) {
			self::run( $sites, $ids );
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
		$url = (string) $site['url'];

		try {
			$response = wp_safe_remote_get(
				$url,
				array(
					'timeout'             => self::TIMEOUT,
					'redirection'         => 3,
					'limit_response_size' => 1024,
					'user-agent'          => 'Blueworx Forge site check',
				)
			);
		} catch ( Throwable $thrown ) {
			// Something in the way of the request, such as an HTTP plugin,
			// threw: the site was not seen to load, and the rest go on.
			$response = new WP_Error( 'bwx_forge_site_check_failed', $thrown->getMessage() );
		}

		$now    = bwx_forge_now();
		$detail = self::failure( $response );
		$loads  = '' === $detail;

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
