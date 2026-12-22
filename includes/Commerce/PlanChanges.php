<?php
/**
 * The history of moves between support packages.
 *
 * @package Blueworx\Forge
 */

declare( strict_types = 1 );

namespace Blueworx\Forge\Commerce;

use Blueworx\Forge\Data\Formats;
use Blueworx\Forge\Data\Schema;
use Blueworx\Forge\Tenancy\Ids;

/**
 * #687. One row for each thing SureCart did to a client's support that Forge
 * acted on — a start, an upgrade, a downgrade, a renewal, a cancellation, or a
 * cancellation held back by the minimum term — with the reason in the words
 * the client reads. Written once. The unique event key is what stops the same
 * SureCart change being applied twice when the sync runs again.
 */
final class PlanChanges {

	/**
	 * Id prefix.
	 */
	public const PREFIX = 'pch';

	public const STARTED   = 'started';
	public const UPGRADE   = 'upgrade';
	public const DOWNGRADE = 'downgrade';
	public const RENEWED   = 'renewed';
	public const CANCELLED = 'cancelled';
	public const HELD      = 'cancel-held';

	/**
	 * Writes one change.
	 *
	 * @param array<string, mixed> $values client_site_id, client_id, kind, event_key, effective_on and,
	 *                                     as they apply, from_package, to_package, hours_before,
	 *                                     hours_after, adjustment, settle_hours, settle_amount,
	 *                                     currency, reason.
	 * @param int                  $actor  Who it was done for.
	 * @return array<string, mixed>|null Null when this event was already written, or could not be.
	 */
	public static function record( array $values, int $actor ): ?array {
		global $wpdb;

		$row = array(
			'id'             => Ids::create( self::PREFIX ),
			'client_site_id' => (string) $values['client_site_id'],
			'client_id'      => (string) ( $values['client_id'] ?? '' ),
			'kind'           => (string) $values['kind'],
			'event_key'      => mb_substr( (string) $values['event_key'], 0, 150 ),
			'effective_on'   => (string) $values['effective_on'],
			'from_package'   => mb_substr( (string) ( $values['from_package'] ?? '' ), 0, 191 ),
			'to_package'     => mb_substr( (string) ( $values['to_package'] ?? '' ), 0, 191 ),
			'hours_before'   => round( (float) ( $values['hours_before'] ?? 0 ), 2 ),
			'hours_after'    => round( (float) ( $values['hours_after'] ?? 0 ), 2 ),
			'adjustment'     => round( (float) ( $values['adjustment'] ?? 0 ), 2 ),
			'settle_hours'   => round( (float) ( $values['settle_hours'] ?? 0 ), 2 ),
			'settle_amount'  => max( 0, (int) ( $values['settle_amount'] ?? 0 ) ),
			'currency'       => strtoupper( substr( (string) ( $values['currency'] ?? 'GBP' ), 0, 3 ) ),
			'reason'         => mb_substr( trim( (string) ( $values['reason'] ?? '' ) ), 0, 255 ),
			'created_at'     => bwx_forge_now(),
			'created_by'     => $actor,
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table. A duplicate event key is refused by the index, which is the point.
		$written = $wpdb->suppress_errors( true );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		$ok = $wpdb->insert( Schema::plan_changes_table(), $row, Formats::for_row( $row ) );
		$wpdb->suppress_errors( $written );

		return $ok ? self::hydrate( $row ) : null;
	}

	/**
	 * Whether an event has already been acted on.
	 *
	 * @param string $event_key The event's key.
	 * @return bool
	 */
	public static function exists( string $event_key ): bool {
		global $wpdb;

		$table = Schema::plan_changes_table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name cannot be a placeholder.
		return null !== $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE event_key = %s", mb_substr( $event_key, 0, 150 ) ) );
	}

	/**
	 * A site's changes, newest first.
	 *
	 * @param string $client_site_id The site.
	 * @return array<int, array<string, mixed>>
	 */
	public static function for_site( string $client_site_id ): array {
		global $wpdb;

		$table = Schema::plan_changes_table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name cannot be a placeholder.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE client_site_id = %s ORDER BY effective_on DESC, created_at DESC", $client_site_id ), ARRAY_A );

		return array_map( array( self::class, 'hydrate' ), is_array( $rows ) ? $rows : array() );
	}

	/**
	 * A change as a screen reads it.
	 *
	 * @param array<string, mixed> $row As stored.
	 * @return array<string, mixed>
	 */
	public static function hydrate( array $row ): array {
		return array(
			'id'            => (string) $row['id'],
			'kind'          => (string) $row['kind'],
			'effective_on'  => (string) $row['effective_on'],
			'from_package'  => (string) $row['from_package'],
			'to_package'    => (string) $row['to_package'],
			'hours_before'  => (float) $row['hours_before'],
			'hours_after'   => (float) $row['hours_after'],
			'adjustment'    => (float) $row['adjustment'],
			'settle_hours'  => (float) $row['settle_hours'],
			'settle_amount' => (int) $row['settle_amount'],
			'currency'      => (string) $row['currency'],
			'reason'        => (string) $row['reason'],
			'created_at'    => (int) $row['created_at'],
		);
	}
}
