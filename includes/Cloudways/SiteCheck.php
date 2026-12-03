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
	 * Where Check now is kept: the visit it is waiting for, and when it was pressed.
	 */
	public const ASKED = 'bwx_forge_site_checks_asked';

	/**
	 * How many visits have been made, ever. Each saved result carries its number,
	 * so "seen since" is a matter of order and never of two visits landing in the
	 * same second.
	 */
	public const COUNT = 'bwx_forge_site_checks_count';

	/**
	 * The visit number the current round started at: every site last seen at or
	 * before it is still to be visited in this round.
	 */
	public const ROUND = 'bwx_forge_site_checks_round';

	/**
	 * The scheduled job: every active site.
	 */
	public const HOOK = 'bwx_forge_site_check';

	/**
	 * The one-off job Check now, and a round that ran out of time, set going.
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
	 * How many redirects a visit follows.
	 */
	private const REDIRECTS = 3;

	/**
	 * How long after WordPress took its cron lock a job may still start a
	 * visit, in seconds. The lock lasts sixty seconds from when the cron run
	 * began, not from when this job did, and the jobs before it in the run may
	 * have used most of that. So the clock starts at the lock: this, plus the
	 * longest one visit can take (the timeout for the address and for each of
	 * its redirects, forty seconds), plus five to save, stays inside it, and no
	 * second run can start while a job is still visiting. What a job leaves is
	 * picked up by another one-off job, in a fresh run.
	 */
	private const BUDGET = 15;

	/**
	 * Whether this cron run left sites for another, so one is started once
	 * this one has ended.
	 *
	 * @var bool
	 */
	private static bool $carry_on = false;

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
	 * saves what a visit found, a request from the screen only asks, and no job
	 * starts a visit that could outlast the sixty seconds WordPress holds its
	 * cron lock for, counted from when the run took it.
	 */
	public static function register(): void {
		add_filter( 'cron_schedules', array( self::class, 'schedules' ) );
		add_action( self::HOOK, array( self::class, 'scheduled' ) );
		add_action( self::HOOK_NOW, array( self::class, 'asked' ) );
		add_action( 'shutdown', array( self::class, 'carry_on' ) );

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
	 * The recurring job: starts a round, which visits every active site. A
	 * parameter that may be an empty string, because WordPress hands a hooked
	 * function one when an action has no arguments.
	 *
	 * @param mixed $sites Client sites to visit; the active ones unless an array.
	 */
	public static function scheduled( $sites = null ): void {
		update_option( self::ROUND, (int) get_option( self::COUNT, 0 ), false );

		self::asked( $sites );
	}

	/**
	 * What both jobs do: visit what is still to be visited. A round that runs
	 * out of time, or a Check now with more flagged sites than one job can look
	 * at, sets another one-off job going for the rest.
	 *
	 * @param mixed $sites Client sites; the active ones unless an array.
	 */
	public static function asked( $sites = null ): void {
		$sites = self::with_address( is_array( $sites ) ? $sites : ClientSites::all( 'active' ) );

		self::forget_gone( $sites );

		$visited = self::visit_all( $sites, self::pending( $sites ) );

		// A job that visited nothing began too late in its cron run, and a fresh
		// run will have time. Only when no job could ever visit is no run started,
		// so it cannot set off one run after another.
		if ( array() !== self::pending( $sites ) && ! self::schedule_now( $visited > 0 || self::budget() > 0 ) ) {
			// Not set going: the sites are left for the next round. A Check now that
			// was waiting on them is no longer waited for, and says so, so it can be
			// pressed again.
			$asked = get_option( self::ASKED, array() );

			if ( is_array( $asked ) && isset( $asked['count'] ) && array() !== self::flagged( $sites, (int) $asked['count'] ) ) {
				update_option( self::ASKED, array_merge( $asked, array( 'failed' => true ) ), false );
			}
		}
	}

	/**
	 * Asks for the flagged sites to be looked at again now, rather than at the
	 * next round. Nothing is visited here: the request leaves a note and sets
	 * the one-off job going, so a slow site never holds a request up.
	 *
	 * @param array<int, array<string, mixed>>|null $sites Client sites; the active ones when null.
	 * @return bool False when the job could not be set going, so the note was not left.
	 */
	public static function ask( ?array $sites = null ): bool {
		$sites = self::with_address( is_array( $sites ) ? $sites : ClientSites::all( 'active' ) );

		// One is already on its way.
		if ( self::waiting( $sites ) ) {
			return true;
		}

		$count = (int) get_option( self::COUNT, 0 );

		// Nothing is flagged, so nothing to look at again.
		if ( array() === self::flagged( $sites, $count ) ) {
			return true;
		}

		// The note first: the job is free to start the moment it is set going.
		update_option(
			self::ASKED,
			array(
				'count' => $count,
				'at'    => bwx_forge_now(),
			),
			false
		);

		if ( self::schedule_now() ) {
			return true;
		}

		delete_option( self::ASKED );

		return false;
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
	 * Whether the last Check now left sites unvisited, because the job to carry
	 * on with them could not be set going.
	 */
	public static function failed(): bool {
		$asked = get_option( self::ASKED, array() );

		return is_array( $asked ) && ! empty( $asked['failed'] ) && bwx_forge_now() - (int) ( $asked['at'] ?? 0 ) <= self::WAIT;
	}

	/**
	 * Whether a Check now is still to be done, for sites that have an address.
	 *
	 * @param array<string, array<string, mixed>> $sites Client sites with an address, by id.
	 */
	private static function waiting( array $sites ): bool {
		$asked = get_option( self::ASKED, array() );

		return is_array( $asked )
			&& isset( $asked['count'], $asked['at'] )
			&& empty( $asked['failed'] )
			&& bwx_forge_now() - (int) $asked['at'] <= self::WAIT
			&& array() !== self::flagged( $sites, (int) $asked['count'] );
	}

	/**
	 * Sets the one-off job going.
	 *
	 * @param bool $start Start a cron run for it, rather than leave it to the next.
	 * @return bool Whether one is set going.
	 */
	private static function schedule_now( bool $start = true ): bool {
		wp_schedule_single_event( time(), self::HOOK_NOW );

		// An identical one already waiting makes scheduling say no, and is as good.
		if ( false === wp_next_scheduled( self::HOOK_NOW ) ) {
			return false;
		}

		if ( ! $start ) {
			return true;
		}

		// WordPress starts no cron run from inside one, so from a job the next
		// run is started once this one has ended and let go of its lock.
		if ( wp_doing_cron() ) {
			self::$carry_on = true;
		} else {
			spawn_cron();
		}

		return true;
	}

	/**
	 * At the end of a cron run that left sites for another, starts that run.
	 * WordPress has let go of its lock by now, so wp-cron.php takes it afresh
	 * and runs the one-off job straight away, not at the next page visit.
	 */
	public static function carry_on(): void {
		if ( ! self::$carry_on ) {
			return;
		}

		self::$carry_on = false;

		wp_remote_post(
			site_url( 'wp-cron.php' ),
			array(
				'timeout'   => 0.01,
				'blocking'  => false,
				// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's own filter, the one spawn_cron() asks for the same call.
				'sslverify' => apply_filters( 'https_local_ssl_verify', false ),
			)
		);
	}

	/**
	 * How long after the cron lock was taken a visit may still start, in
	 * seconds; a filter, so a test can end a job early.
	 */
	private static function budget(): int {
		return (int) apply_filters( 'bwx_forge_site_check_budget', self::BUDGET );
	}

	/**
	 * When the cron lock this job runs under was taken: the run's own key,
	 * which is the time WordPress set the lock. A job run any other way, such
	 * as from WP-CLI, counts from now.
	 */
	private static function lock_taken(): float {
		global $doing_wp_cron;

		return is_numeric( $doing_wp_cron ?? null ) ? (float) $doing_wp_cron : microtime( true );
	}

	/**
	 * The sites that were not loading when last seen, and not seen since the
	 * visit numbered `$count`.
	 *
	 * @param array<string, array<string, mixed>> $sites Client sites with an address, by id.
	 * @param int                                 $count The visit number to be seen after.
	 * @return array<int, string>
	 */
	private static function flagged( array $sites, int $count ): array {
		$flagged = array();

		foreach ( self::stored() as $id => $seen ) {
			if ( isset( $sites[ $id ] ) && (string) $sites[ $id ]['url'] === (string) $seen['url'] && ! $seen['loads'] && (int) ( $seen['seq'] ?? 0 ) <= $count ) {
				$flagged[] = (string) $id;
			}
		}

		return $flagged;
	}

	/**
	 * What is still to be visited: the flagged sites Check now was pressed for,
	 * and every site the current round has not got to.
	 *
	 * @param array<string, array<string, mixed>> $sites Client sites with an address, by id.
	 * @return array<int, string>
	 */
	private static function pending( array $sites ): array {
		$round   = (int) get_option( self::ROUND, 0 );
		$asked   = get_option( self::ASKED, array() );
		$stored  = self::stored();
		$pending = is_array( $asked ) && isset( $asked['count'] ) ? self::flagged( $sites, (int) $asked['count'] ) : array();

		foreach ( array_keys( $sites ) as $id ) {
			$seen = $stored[ $id ] ?? null;

			if ( null === $seen || (int) ( $seen['seq'] ?? 0 ) <= $round ) {
				$pending[] = (string) $id;
			}
		}

		return array_values( array_unique( $pending ) );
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
		$started = self::lock_taken();
		$count   = 0;
		$stored  = self::stored();

		// Never-visited sites before any.
		usort(
			$ids,
			static function ( string $a, string $b ) use ( $stored ): int {
				return (int) ( $stored[ $a ]['seq'] ?? 0 ) <=> (int) ( $stored[ $b ]['seq'] ?? 0 );
			}
		);

		foreach ( $ids as $id ) {
			// Asked each time round, so a test can stop a job after one visit without waiting.
			if ( microtime( true ) - $started >= self::budget() ) {
				break;
			}

			$was = self::stored( true )[ $id ] ?? null;

			// A result for an address the site no longer has says nothing about it.
			if ( null !== $was && (string) $was['url'] !== (string) $sites[ $id ]['url'] ) {
				$was = null;
			}

			$result = self::visit( $sites[ $id ], $was );

			// Read again before saving, so a result saved meanwhile by anything else
			// that got in (a job that outlived WordPress's cron lock) is never
			// written over: this sets this one site's result and nothing more.
			wp_cache_delete( self::COUNT, 'options' );

			$result['seq'] = (int) get_option( self::COUNT, 0 ) + 1;

			update_option( self::COUNT, $result['seq'], false );

			$latest        = self::stored( true );
			$latest[ $id ] = $result;

			update_option( self::OPTION, $latest, false );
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
					'redirection'         => self::REDIRECTS,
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
	 * @param bool $fresh Read it again, past any copy this request is holding.
	 * @return array<string, array<string, mixed>>
	 */
	private static function stored( bool $fresh = false ): array {
		if ( $fresh ) {
			wp_cache_delete( self::OPTION, 'options' );
		}

		$stored = get_option( self::OPTION, array() );

		return is_array( $stored ) ? $stored : array();
	}
}
