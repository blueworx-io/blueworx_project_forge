<?php
/**
 * The client site's local copy of what it last read from the studio.
 *
 * @package Blueworx\Forge\Client
 */

declare( strict_types = 1 );

namespace Blueworx\Forge\Client;

/**
 * A stamped copy of the last answer the studio gave.
 *
 * ARCH-2 makes the studio canonical: nothing here is a record, it is a receipt
 * of one. It exists for two reasons, and neither is authority. Ordinary
 * browsing is served locally so every page view is not a network round trip,
 * and when the studio is unreachable the site degrades to a read-only view with
 * a visible stale-data notice rather than to an error page (ARCH-4).
 *
 * Stored as an option rather than a transient on purpose. A transient's whole
 * behaviour is to vanish at its expiry, which would take the stale copy with it
 * — and the stale copy is exactly what ARCH-4 needs to still be there when the
 * studio is down. Age is judged here instead, from the stamp.
 */
final class Cache {

	/**
	 * Option holding the cached payloads, keyed by route.
	 *
	 * Saved with autoload off (#712): it holds whole boards, and an autoloaded
	 * option is read into memory on every page of the client's site, whether
	 * or not the page shows Forge.
	 */
	public const OPTION = 'bwx_forge_client_cache';

	/**
	 * Set once the stored copy has been taken out of what WordPress loads on
	 * every page (#712).
	 */
	public const LEAN_FLAG = 'bwx_forge_client_cache_lean';

	/**
	 * How old a copy may be before it is refreshed.
	 *
	 * ARCH-5 sets acceptable staleness on a client site at 60 seconds.
	 */
	public const MAX_AGE = 60;

	/**
	 * How old a copy may be before it is refreshed, in seconds.
	 *
	 * Sixty unless a filter says otherwise. The filter is there for the test
	 * sites, which shorten it so a test does not have to sit out a minute; the
	 * plugin never changes it itself, and a value that is not a whole number of
	 * seconds above zero is ignored.
	 *
	 * @return int
	 */
	public static function max_age(): int {
		$age = apply_filters( 'bwx_forge_client_cache_max_age', self::MAX_AGE );

		return is_int( $age ) && $age > 0 ? $age : self::MAX_AGE;
	}

	/**
	 * Takes a copy saved before #712 out of what WordPress loads on every page,
	 * once, without touching what it holds. Saving with autoload off only
	 * changes the setting when the copy itself changes, so a site that rarely
	 * opens Forge would otherwise keep loading it. The copy that serves a studio
	 * outage (ARCH-4) is kept.
	 */
	public static function stop_autoloading(): void {
		if ( get_option( self::LEAN_FLAG ) ) {
			return;
		}

		if ( function_exists( 'wp_set_option_autoload' ) ) {
			wp_set_option_autoload( self::OPTION, false );

			// Done only once the copy is no longer among what loads on every
			// page. If WordPress could not change it, the next page tries again.
			if ( self::still_autoloads() ) {
				return;
			}
		}

		update_option( self::LEAN_FLAG, '1' );
	}

	/**
	 * Whether the stored copy is still set to load on every page, read from its
	 * own row. WordPress's list of what loads on every page cannot answer this:
	 * when nothing is left to load, it hands back every option instead, so a
	 * copy that was the last one to load would look as if it still loaded.
	 *
	 * @return bool False when there is no stored copy; true when it cannot tell.
	 */
	private static function still_autoloads(): bool {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the cached list is what cannot be trusted here.
		$autoload = $wpdb->get_var( $wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", self::OPTION ) );

		// A check that failed proves nothing: the next page tries again.
		if ( '' !== (string) $wpdb->last_error ) {
			return true;
		}

		// No answer: either there is no copy, or the check was stopped before it
		// ran (another plugin can cancel a query). Only the first is done.
		if ( null === $autoload ) {
			return null !== get_option( self::OPTION, null );
		}

		$loads = function_exists( 'wp_autoload_values_to_autoload' ) ? wp_autoload_values_to_autoload() : array( 'yes', 'on', 'auto-on', 'auto' );

		return in_array( (string) $autoload, $loads, true );
	}

	/**
	 * The stored entry for a route, or null.
	 *
	 * @param string $route Route within the studio namespace.
	 * @return array{payload: array<string, mixed>, fetched_at: int, failed: array<string, mixed>}|null
	 */
	public static function get( string $route ): ?array {
		$stored = get_option( self::OPTION, array() );

		if ( ! is_array( $stored ) || ! isset( $stored[ $route ] ) ) {
			return null;
		}

		$entry = $stored[ $route ];

		if ( ! is_array( $entry ) || ! isset( $entry['payload'], $entry['fetched_at'] ) ) {
			return null;
		}

		return array(
			'payload'    => (array) $entry['payload'],
			'fetched_at' => (int) $entry['fetched_at'],
			'failed'     => is_array( $entry['failed'] ?? null ) ? $entry['failed'] : array(),
		);
	}

	/**
	 * Stores a fresh answer, stamped with the time it arrived.
	 *
	 * @param string               $route   Route within the studio namespace.
	 * @param array<string, mixed> $payload The studio's answer.
	 */
	public static function put( string $route, array $payload ): void {
		$stored = get_option( self::OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();

		$stored[ $route ] = array(
			'payload'    => $payload,
			'fetched_at' => bwx_forge_client_now(),
			// A success clears the last failure. What is recorded is always the
			// state of the most recent attempt, never a grievance the site keeps
			// showing after it has been fixed.
			'failed'     => array(),
		);

		update_option( self::OPTION, $stored, false );
	}

	/**
	 * Records that the last attempt to refresh this route failed.
	 *
	 * Kept next to the copy it failed to replace, because the two are only
	 * meaningful together: a copy from thirty seconds ago is fresh, and a copy
	 * from thirty seconds ago that could not be refreshed since is not. Without
	 * this the screen goes back to reporting itself up to date the moment the
	 * person reloads the page, which is the dishonest state ARCH-4 exists to
	 * avoid.
	 *
	 * @param string               $route   Route within the studio namespace.
	 * @param array<string, mixed> $failure Reason and HTTP status.
	 */
	public static function fail( string $route, array $failure ): void {
		$stored = get_option( self::OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();

		if ( ! isset( $stored[ $route ] ) || ! is_array( $stored[ $route ] ) ) {
			return;
		}

		$stored[ $route ]['failed'] = array_merge( $failure, array( 'at' => bwx_forge_client_now() ) );

		update_option( self::OPTION, $stored, false );
	}

	/**
	 * Throws one route's copy away.
	 *
	 * For the case where this site has just done something that it knows makes
	 * a record wrong — sending a submission, which adds a row to a list this
	 * site is also showing. Waiting out the window there would show somebody the
	 * list as it was before they pressed send, which reads as the send having
	 * failed.
	 *
	 * One route rather than everything, because the rest of what is cached is
	 * still perfectly good and a flush would make one write cost several reads.
	 *
	 * @param string $route Route within the studio namespace.
	 */
	public static function forget( string $route ): void {
		$stored = get_option( self::OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();

		if ( ! array_key_exists( $route, $stored ) ) {
			return;
		}

		unset( $stored[ $route ] );

		update_option( self::OPTION, $stored, false );
	}

	/**
	 * How many seconds old an entry is.
	 *
	 * @param array{fetched_at: int} $entry Stored entry.
	 * @return int
	 */
	public static function age( array $entry ): int {
		return max( 0, bwx_forge_client_now() - (int) $entry['fetched_at'] );
	}

	/**
	 * Whether an entry is old enough to be worth refreshing.
	 *
	 * @param array{fetched_at: int} $entry Stored entry.
	 * @return bool
	 */
	public static function is_expired( array $entry ): bool {
		return self::age( $entry ) >= self::max_age();
	}

	/**
	 * Throws everything away.
	 *
	 * Called whenever the site's credentials change: what is cached was read as
	 * one site, and after a re-connection this may be a different one. Serving
	 * the old copy would show a client another client's record.
	 */
	public static function flush(): void {
		delete_option( self::OPTION );
	}
}
