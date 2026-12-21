<?php
/**
 * Who satisfied which requirement, and when.
 *
 * @package Blueworx\Forge
 */

declare( strict_types = 1 );

namespace Blueworx\Forge\Work;

use Blueworx\Forge\Data\Formats;
use Blueworx\Forge\Data\Schema;
use Blueworx\Forge\Tenancy\Ids;

/**
 * #105's second half: a gate requirement is only satisfied by a record, and a
 * record without an actor and a completion time cannot be stored.
 *
 * That refusal is the point of the class. A completion with nobody's name on it
 * is indistinguishable from nobody having done it, and a gate whose records can
 * be anonymous is a gate that proves nothing after the fact — which is exactly
 * when anybody looks.
 *
 * Records are scoped to a **cycle** and an **attempt**. A reopen (WF-4) starts
 * a new cycle and a failed review starts a new attempt; in both cases the older
 * records stay exactly where they are and stop counting towards the gate. That
 * is how #108 keeps the earlier review attempt without letting it satisfy the
 * next one.
 */
final class GateRecords {

	/**
	 * Id prefix for a gate record.
	 */
	public const PREFIX = 'gat';

	/**
	 * Longest a recorded value may be. It lands in a text column, but a person
	 * typing into a box does not need a novel's worth of room.
	 */
	public const MAX_VALUE = 2000;

	/**
	 * The attempt a record is moved to when it stops counting (#736). Real
	 * attempts start at 1, so nothing written by complete() is ever this.
	 */
	public const SUPERSEDED = 0;

	/**
	 * Stops one record counting, keeping it on the item (#736). Used to undo a
	 * design approval that was written just as the task was sent back.
	 *
	 * @param string $record_id Record id.
	 * @return bool Whether the write went through.
	 */
	public static function withdraw( string $record_id ): bool {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table; there is no core API for it.
		$done = $wpdb->update( Schema::gate_records_table(), array( 'attempt' => self::SUPERSEDED ), array( 'id' => $record_id ), array( '%d' ), array( '%s' ) );

		return false !== $done;
	}

	/**
	 * Stops this cycle's design approvals counting, keeping them on the item.
	 *
	 * Called when work leaves Design Review backwards (#736): the design is
	 * being changed, so the reviewer signs off the revised one afresh. Same
	 * idea as a failed review starting a new attempt, kept apart from it so the
	 * review attempt count the client and the reviewer see is not disturbed.
	 *
	 * @param string $item_id Item id.
	 * @param int    $cycle   The item's current cycle.
	 * @return bool Whether the write went through.
	 */
	public static function supersede_design_review( string $item_id, int $cycle ): bool {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table; there is no core API for it.
		$done = $wpdb->update(
			Schema::gate_records_table(),
			array( 'attempt' => self::SUPERSEDED ),
			array(
				'item_id' => $item_id,
				'gate'    => 'G-DESIGN-REVIEW',
				'cycle'   => $cycle,
			),
			array( '%d' ),
			array( '%s', '%s', '%d' )
		);

		// Zero rows changed is fine (nothing was approved); false is a failed write.
		return false !== $done;
	}

	/**
	 * Records a requirement as complete.
	 *
	 * @param array<string, mixed> $entry item_id, client_site_id, requirement,
	 *                                    value, evidence, cycle, attempt, actor.
	 * @return array<string, mixed>|null Null when it was refused or not written.
	 */
	public static function complete( array $entry ): ?array {
		global $wpdb;

		$actor = (int) ( $entry['actor'] ?? 0 );

		// No actor, no record. See the class comment: this is the rule, not a
		// tidiness check, and it is enforced here rather than at the route so
		// that no second caller can get round it.
		if ( $actor <= 0 ) {
			return null;
		}

		$requirement_id = (string) ( $entry['requirement'] ?? '' );
		$requirement    = Gates::requirement( $requirement_id );

		if ( null === $requirement ) {
			return null;
		}

		$evidence = trim( (string) ( $entry['evidence'] ?? '' ) );

		// A requirement whose specification says "Evidence: Yes" is not
		// satisfied by somebody ticking it.
		if ( ! empty( $requirement['evidence'] ) && '' === $evidence ) {
			return null;
		}

		$row = array(
			'id'             => Ids::create( self::PREFIX ),
			'item_id'        => (string) ( $entry['item_id'] ?? '' ),
			'client_site_id' => (string) ( $entry['client_site_id'] ?? '' ),
			'gate'           => Gates::gate_of( $requirement_id ),
			'requirement'    => $requirement_id,
			'value'          => mb_substr( trim( (string) ( $entry['value'] ?? '' ) ), 0, self::MAX_VALUE ),
			'evidence'       => mb_substr( $evidence, 0, self::MAX_VALUE ),
			'cycle'          => max( 1, (int) ( $entry['cycle'] ?? 1 ) ),
			'attempt'        => max( 1, (int) ( $entry['attempt'] ?? 1 ) ),
			'actor'          => $actor,
			'completed_at'   => bwx_forge_now(),
		);

		if ( '' === $row['item_id'] || 0 === $row['completed_at'] ) {
			return null;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table; there is no core API for it.
		$written = $wpdb->insert( Schema::gate_records_table(), $row, Formats::for_row( $row ) );

		return $written ? self::hydrate( $row ) : null;
	}

	/**
	 * The records that count towards an item's gates right now: this cycle, and
	 * for the review gate this attempt.
	 *
	 * Keyed by requirement id, because that is the question every caller asks —
	 * "is G-UP-NEXT-4 done" — and because the newest record for a requirement is
	 * the one that answers it.
	 *
	 * @param array<string, mixed> $item The item, as read.
	 * @return array<string, array<string, mixed>>
	 */
	public static function current_for( array $item ): array {
		return self::current_among( $item, self::for_item( (string) $item['id'] ) );
	}

	/**
	 * The records that count for an item, picked out of records already read
	 * (2026-09-26, #388). Pure, so the standup can read every item's records
	 * in one query and still answer exactly as {@see self::current_for()}.
	 *
	 * @param array<string, mixed>             $item    The item, as read.
	 * @param array<int, array<string, mixed>> $records Its records, oldest first.
	 * @return array<string, array<string, mixed>>
	 */
	public static function current_among( array $item, array $records ): array {
		$cycle   = max( 1, (int) ( $item['cycle'] ?? 1 ) );
		$attempt = max( 1, (int) ( $item['review_attempt'] ?? 1 ) );
		$current = array();

		foreach ( $records as $record ) {
			if ( $record['cycle'] !== $cycle ) {
				continue;
			}

			// Only the review gate resets per attempt. Everything else survives
			// a failed review, because a returned item has not undone its
			// documentation or its design.
			if ( 'G-IN-REVIEW' === $record['gate'] && $record['attempt'] !== $attempt ) {
				continue;
			}

			// #736. A design approval sent back for changes stays on the item
			// but no longer counts: the revised design needs its own.
			if ( 'G-DESIGN-REVIEW' === $record['gate'] && self::SUPERSEDED === $record['attempt'] ) {
				continue;
			}

			$current[ $record['requirement'] ] = $record;
		}

		return $current;
	}

	/**
	 * Every record on an item, oldest first.
	 *
	 * @param string $item_id Item id.
	 * @return array<int, array<string, mixed>>
	 */
	public static function for_item( string $item_id ): array {
		global $wpdb;

		$table = Schema::gate_records_table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name cannot be a placeholder.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE item_id = %s ORDER BY completed_at ASC, id ASC", $item_id ), ARRAY_A );

		return self::with_client_approvals(
			array_map( array( self::class, 'hydrate' ), is_array( $rows ) ? $rows : array() ),
			self::client_approvals( array( $item_id ) )[ $item_id ] ?? array()
		);
	}

	/**
	 * The reviewer's rows, met by the client's approval (#391).
	 *
	 * A gate record needs a studio user, and the client is not one, so their
	 * approval is the history entry for the move. This reads that entry as the
	 * reviewer's records for its attempt. Open client questions
	 * (G-IN-REVIEW-3) are not the reviewer's to record, so they still count.
	 * Pure.
	 *
	 * @param array<string, mixed> $approval The history entry: id, item_id,
	 *                                       reason, cycle, attempt, actor,
	 *                                       occurred_at.
	 * @return array<int, array<string, mixed>>
	 */
	public static function from_client_approval( array $approval ): array {
		$records = array();

		foreach ( Gates::requirements( 'G-IN-REVIEW' ) as $requirement ) {
			if ( Gates::BY_RECORD !== $requirement['by'] || Gates::REV !== $requirement['who'] ) {
				continue;
			}

			$records[] = array(
				'id'           => (string) ( $approval['id'] ?? '' ) . ':' . $requirement['id'],
				'item_id'      => (string) ( $approval['item_id'] ?? '' ),
				'gate'         => 'G-IN-REVIEW',
				'requirement'  => (string) $requirement['id'],
				// No hours adjustment: the client's review took nobody's time.
				'value'        => 'number' === $requirement['type'] ? '0' : (string) ( $approval['reason'] ?? '' ),
				'evidence'     => '',
				'cycle'        => max( 1, (int) ( $approval['cycle'] ?? 1 ) ),
				'attempt'      => max( 1, (int) ( $approval['attempt'] ?? 1 ) ),
				'actor'        => (int) ( $approval['actor'] ?? 0 ),
				'completed_at' => (int) ( $approval['occurred_at'] ?? 0 ),
				'by_client'    => true,
			);
		}

		return $records;
	}

	/**
	 * Records and client approvals as one list, oldest first. Pure.
	 *
	 * @param array<int, array<string, mixed>> $records   Gate records.
	 * @param array<int, array<string, mixed>> $approvals Client approval entries.
	 * @return array<int, array<string, mixed>>
	 */
	private static function with_client_approvals( array $records, array $approvals ): array {
		if ( array() === $approvals ) {
			return $records;
		}

		foreach ( $approvals as $approval ) {
			$records = array_merge( $records, self::from_client_approval( $approval ) );
		}

		usort(
			$records,
			static fn( array $a, array $b ): int => $a['completed_at'] <=> $b['completed_at']
		);

		return $records;
	}

	/**
	 * The client's approvals on these items, keyed by item: the history
	 * entries of moves out of review made through the client (#391).
	 *
	 * @param array<int, string> $item_ids Item ids.
	 * @return array<string, array<int, array<string, mixed>>>
	 */
	private static function client_approvals( array $item_ids ): array {
		global $wpdb;

		$wanted = array_values( array_unique( array_filter( array_map( 'strval', $item_ids ) ) ) );

		if ( array() === $wanted ) {
			return array();
		}

		$table = Schema::work_events_table();
		$slots = implode( ', ', array_fill( 0, count( $wanted ), '%s' ) );
		$args  = array_merge( $wanted, array( Events::MOVED, 'in-review', Events::VIA_CLIENT ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Table name cannot be a placeholder; the slots are built from the count above.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, item_id, reason, cycle, attempt, actor, occurred_at FROM {$table} WHERE item_id IN ({$slots}) AND action = %s AND from_stage = %s AND via = %s ORDER BY occurred_at ASC, id ASC", $args ), ARRAY_A );

		$by_item = array();

		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$by_item[ (string) $row['item_id'] ][] = $row;
		}

		return $by_item;
	}

	/**
	 * Every record on many items, in one query, keyed by item and oldest
	 * first within each (2026-09-26, #388). The standup asks this once for
	 * all its open work rather than once per item.
	 *
	 * @param array<int, string> $item_ids Item ids.
	 * @return array<string, array<int, array<string, mixed>>>
	 */
	public static function for_items( array $item_ids ): array {
		global $wpdb;

		$wanted = array_values( array_unique( array_filter( array_map( 'strval', $item_ids ) ) ) );

		if ( array() === $wanted ) {
			return array();
		}

		$table = Schema::gate_records_table();
		$slots = implode( ', ', array_fill( 0, count( $wanted ), '%s' ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Table name cannot be a placeholder; the slots are built from the count above.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE item_id IN ({$slots}) ORDER BY completed_at ASC, id ASC", $wanted ), ARRAY_A );

		$by_item = array();

		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$by_item[ (string) $row['item_id'] ][] = self::hydrate( $row );
		}

		// #391. One more query for every item's client approvals.
		foreach ( self::client_approvals( $wanted ) as $item_id => $approvals ) {
			$by_item[ $item_id ] = self::with_client_approvals( $by_item[ $item_id ] ?? array(), $approvals );
		}

		return $by_item;
	}

	/**
	 * Turns a row into the record the rest of the plugin uses.
	 *
	 * @param array<string, mixed> $row Row as stored.
	 * @return array<string, mixed>
	 */
	private static function hydrate( array $row ): array {
		return array(
			'id'           => (string) $row['id'],
			'item_id'      => (string) $row['item_id'],
			'gate'         => (string) $row['gate'],
			'requirement'  => (string) $row['requirement'],
			'value'        => (string) $row['value'],
			'evidence'     => (string) $row['evidence'],
			'cycle'        => (int) $row['cycle'],
			'attempt'      => (int) $row['attempt'],
			'actor'        => (int) $row['actor'],
			'completed_at' => (int) $row['completed_at'],
		);
	}
}
