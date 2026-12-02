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
	 * Where the time of the last Check now is kept.
	 */
	public const ASKED = 'bwx_forge_site_checks_asked';

	/**
	 * The scheduled job: every active site.
	 */
	public const HOOK = 'bwx_forge_site_check';

	/**
	 * The one-off job Check now sets going: the sites that were flagged.
	 */
	public const HOOK_NOW = 'bwx_forge_site_check_now';

	/**
	 * The job's interval.
	 */
	public const INTERVAL = 'bwx_forge_quarter_hour';

	/**
	 * How long a site has to answer, in seconds.
	 */
	private const TIMEOUT = 10;

	/**
	 * How long one job keeps visiting before it leaves the rest for the next,
	 * in seconds. The sites visited longest ago go first, so every site comes
	 * round.
	 */
	private const BUDGET = 240;

	/**
	 * How long a Check now is waited for, in seconds. After that it is taken as
	 * not going to happen, so a job that never runs does not leave the screen
	 * waiting for good.
	 */
	private const WAIT = 600;

	/**
	 * Hooks up the visits, scheduling the recurring one lazily like the other
	 * jobs, so a site that updated into this feature gets it without being
	 * reactivated.
	 *
	 * Every visit is made by one of the two jobs below, and WordPress runs its
	 * jobs one after another, never side by side. That is all that keeps two
	 * visits from overlapping, and it is enough: nothing else visits a site or
	 * saves what a visit found, and a request from the screen only asks.
	 */
	public static function register(): void {
		add_filter( 'cron_schedules', array( self::class, 'schedules' ) );
		add_action( self::HOOK, array( self::class, 'scheduled' ) );
		add_action( self::HOOK_NOW, array( self::class, 'asked' ) );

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
	 * Clears the scheduled visits.
	 */
	public static function unschedule(): void {
		wp_clear_scheduled_hook( self::HOOK );
		wp_clear_scheduled_hook( self::HOOK_NOW );
	}

	/**
	 * The recurring job: every active site. A parameter that may be an empty
	 * string, because WordPress hands a hooked function one when an action has
	 * no arguments.
	 *
	 * @param mixed $sites Client sites to visit; the active ones unless an array.
	 */
	public static function scheduled( $sites = null ): void {
		$sites = self::with_address( is_array( $sites ) ? $sites : ClientSites::all( 'active' ) );

		self::forget_gone( $sites );
		self::visit_all( $sites, array_keys( $sites ) );
	}

	/**
	 * The one-off job after Check now: the sites that were flagged and have not
	 * been visited since it was pressed. What is left when the time runs out is
	 * picked up by another one-off job.
	 *
	 * @param mixed $sites Client sites; the active ones unless an array.
	 */
	public static function asked( $sites = null ): void {
		$sites = self::with_address( is_array( $sites ) ? $sites : ClientSites::all( 'active' ) );

		self::forget_gone( $sites );

		$pending = self::pending( $sites );

		if ( self::visit_all( $sites, $pending ) < count( $pending ) ) {
			self::run_soon();
		}
	}

	/**
	 * Asks for the flagged sites to be looked at again now, rather than at the
	 * next round. Nothing is visited here: the request leaves a note and sets
	 * the one-off job going, so a slow site never holds a request up.
	 *
	 * @param array<int, array<string, mixed>>|null $sites Client sites; the active ones when null.
	 */
	public static function ask( ?array $sites = null ): void {
		$sites = self::with_address( is_array( $sites ) ? $sites : ClientSites::all( 'active' ) );

		// One is already on its way.
		if ( self::waiting( $sites ) ) {
			return;
		}

		$asked = bwx_forge_now();

		// Nothing is flagged, so nothing to look at again.
		if ( array() === self::pending( $sites, $asked ) ) {
			return;
		}

		update_option( self::ASKED, $asked, false );
		self::run_soon();
	}

	/**
	 * Whether a Check now has been asked for and the sites it is for have not
	 * all been seen again.
	 *
	 * @param array<int, array<string, mixed>>|null $sites Client sites; the active ones when null.
	 */
	public static function checking( ?array $sites = null ): bool {
		return self::waiting( self::with_address( is_array( $sites ) ? $sites : ClientSites::all( 'active' ) ) );
	}

	/**
	 * Whether a Check now is still to be done, for sites that have an address.
	 *
	 * @param array<string, array<string, mixed>> $sites Client sites with an address, by id.
	 */
	private static function waiting( array $sites ): bool {
		$asked = (int) get_option( self::ASKED, 0 );

		return $asked > 0 && bwx_forge_now() - $asked <= self::WAIT && array() !== self::pending( $sites );
	}

	/**
	 * Sets the one-off job going.
	 */
	private static function run_soon(): void {
		wp_schedule_single_event( time(), self::HOOK_NOW );
		spawn_cron();
	}

	/**
	 * The flagged sites not visited since Check now was pressed.
	 *
	 * @param array<string, array<string, mixed>> $sites Client sites with an address, by id.
	 * @param int|null                            $asked When it was pressed; what is kept when null.
	 * @return array<int, string>
	 */
	private static function pending( array $sites, ?int $asked = null ): array {
		$asked   = $asked ?? (int) get_option( self::ASKED, 0 );
		$pending = array();

		foreach ( self::stored() as $id => $seen ) {
			if ( isset( $sites[ $id ] ) && (string) $sites[ $id ]['url'] === (string) $seen['url'] && ! $seen['loads'] && (int) $seen['checked_at'] < $asked ) {
				$pending[] = (string) $id;
			}
		}

		return $pending;
	}

	/**
	 * Visits sites one after another, the ones visited longest ago first, until
	 * the time is up, saving each answer as it comes. Only the two jobs call
	 * this, so nothing else is saving at the same time.
	 *
	 * @param array<string, array<string, mixed>> $sites Client sites with an address, by id.
	 * @param array<int, string>                  $ids   Which to visit.
	 * @return int How many were visited.
	 */
	private static function visit_all( array $sites, array $ids ): int {
		$started = time();
		$count   = 0;
		$stored  = self::stored();

		// Never-visited sites before any.
		usort(
			$ids,
			static function ( string $a, string $b ) use ( $stored ): int {
				return (int) ( $stored[ $a ]['checked_at'] ?? 0 ) <=> (int) ( $stored[ $b ]['checked_at'] ?? 0 );
			}
		);

		foreach ( $ids as $id ) {
			if ( time() - $started > self::BUDGET ) {
				break;
			}

			$was = $stored[ $id ] ?? null;

			// A result for an address the site no longer has says nothing about it.
			if ( null !== $was && (string) $was['url'] !== (string) $sites[ $id ]['url'] ) {
				$was = null;
			}

			$stored[ $id ] = self::visit( $sites[ $id ], $was );

			update_option( self::OPTION, $stored, false );
			++$count;
		}

		return $count;
	}

	/**
	 * Forgets what is no longer a site with an address.
	 *
	 * @param array<string, array<string, mixed>> $sites Client sites with an address, by id.
	 */
	private static function forget_gone( array $sites ): void {
		$stored = self::stored();
		$kept   = array_intersect_key( $stored, $sites );

		if ( count( $kept ) !== count( $stored ) ) {
			update_option( self::OPTION, $kept, false );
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
