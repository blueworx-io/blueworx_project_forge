<?php
/**
 * A site's meetings: what the rules say, and what actually happened.
 *
 * @package Blueworx\Forge
 */

declare( strict_types = 1 );

namespace Blueworx\Forge\Meetings;

use Blueworx\Forge\Data\Formats;
use Blueworx\Forge\Data\Schema;
use Blueworx\Forge\Tenancy\Ids;
use Blueworx\Forge\Work\ListMemo;

/**
 * #153, MEET-2 and MEET-5. The writing half of {@see Occurrence}.
 *
 * Every rule about what a merged view contains is in the pure class. What is
 * here is the reads it needs, and the one write that matters: **acting on a
 * meeting writes an exception against the slot it came from, and never touches
 * the series.**
 *
 * That is why there is a single {@see except()} rather than a method per
 * action. Moving a meeting, cancelling it, marking it held and changing its
 * hours are the same write with different fields — the row is created on first
 * touch and updated afterwards — and splitting them into four would give four
 * chances to forget the audit entry that has to go with each.
 */
final class Diary {

	/**
	 * How far ahead a caller that does not say gets.
	 *
	 * Twelve weeks, matching MEET-4's reservation horizon, so the default view
	 * and the hours that are actually committed agree about what "coming up"
	 * means.
	 */
	public const HORIZON_DAYS = 84;

	/**
	 * One series' meetings in a window.
	 *
	 * @param array<string, mixed> $series The series, as stored.
	 * @param string               $from   YYYY-MM-DD, inclusive.
	 * @param string               $to     YYYY-MM-DD, inclusive.
	 * @return array<int, array<string, mixed>>
	 */
	public static function for_series( array $series, string $from, string $to ): array {
		return Occurrence::merge(
			Series::occurrences( $series, $from, $to ),
			self::stored_for( (string) ( $series['id'] ?? '' ), $from, $to ),
			$from,
			$to
		);
	}

	/**
	 * Every meeting a site has in a window, across all its series.
	 *
	 * @param string $client_site_id The site.
	 * @param string $from           YYYY-MM-DD, inclusive.
	 * @param string $to             YYYY-MM-DD, inclusive.
	 * @return array<int, array<string, mixed>>
	 */
	public static function for_site( string $client_site_id, string $from, string $to ): array {
		$meetings = array();

		foreach ( Series::for_site( $client_site_id ) as $series ) {
			$meetings = array_merge( $meetings, self::for_series( $series, $from, $to ) );
		}

		usort(
			$meetings,
			static fn( array $a, array $b ): int => array( $a['on'], $a['at'], $a['id'] ) <=> array( $b['on'], $b['at'], $b['id'] )
		);

		return $meetings;
	}

	/**
	 * Records something happening to one meeting.
	 *
	 * The row is created if this is the first thing to happen to that slot, and
	 * updated if it is not. Either way an entry goes in the history, and a
	 * write that cannot be attributed is refused rather than made quietly.
	 *
	 * @param array<string, mixed> $series  The series it belongs to.
	 * @param string               $slot    The date the rule put it on.
	 * @param array<string, mixed> $changes on, at, status, planned_hours,
	 *                                      meeting_link.
	 * @param string               $action  One of {@see Events::ACTIONS}.
	 * @param int                  $actor   Who did it.
	 * @param string               $reason  Why, where there is one.
	 * @return array<string, mixed>|null Null when it could not be written.
	 */
	public static function except( array $series, string $slot, array $changes, string $action, int $actor, string $reason = '' ): ?array {
		$series_id = (string) ( $series['id'] ?? '' );

		if ( '' === $series_id || '' === $slot || $actor <= 0 ) {
			return null;
		}

		$existing = self::slot( $series_id, $slot );
		$before   = null === $existing ? Occurrence::SCHEDULED : (string) $existing['status'];
		$was_on   = null === $existing ? $slot : (string) $existing['on'];

		$written = null === $existing
			? self::write( $series, $slot, $changes, $actor )
			: self::amend( $existing, $changes );

		if ( null === $written ) {
			return null;
		}

		Events::append(
			array(
				'occurrence_id'  => (string) $written['id'],
				'series_id'      => $series_id,
				'client_site_id' => (string) ( $series['client_site_id'] ?? '' ),
				'action'         => $action,
				'from_status'    => $before,
				'to_status'      => (string) $written['status'],
				'from_date'      => $was_on,
				'to_date'        => (string) $written['on'],
				'reason'         => $reason,
				'actor'          => $actor,
			)
		);

		return $written;
	}

	/**
	 * Gives a meeting a row of its own, without claiming anything happened.
	 *
	 * A meeting inside the reservation horizon has hours committed against it,
	 * and a ledger entry has to name what it is against — so a meeting that
	 * costs something needs a row whether or not anybody has touched it.
	 *
	 * Deliberately writes no history entry. {@see Events} is the record of what
	 * *people* did to a meeting, and filling it with rows the bookkeeping
	 * created would bury the three entries somebody actually wants to read.
	 *
	 * @param array<string, mixed> $series  The series it belongs to.
	 * @param array<string, mixed> $meeting One merged occurrence.
	 * @param int                  $actor   Whose action caused this.
	 * @return array<string, mixed>|null The stored row.
	 */
	public static function materialise( array $series, array $meeting, int $actor ): ?array {
		if ( '' !== (string) ( $meeting['id'] ?? '' ) ) {
			return self::get( (string) $meeting['id'] );
		}

		$slot = (string) ( $meeting['on'] ?? '' );

		if ( '' === $slot ) {
			return null;
		}

		return self::write(
			$series,
			$slot,
			array(
				'on'            => $slot,
				'at'            => (string) ( $meeting['at'] ?? '' ),
				'starts_at'     => (int) ( $meeting['starts_at'] ?? 0 ),
				'ends_at'       => (int) ( $meeting['ends_at'] ?? 0 ),
				'status'        => (string) ( $meeting['status'] ?? Occurrence::SCHEDULED ),
				'planned_hours' => (float) ( $meeting['planned_hours'] ?? 0 ),
			),
			$actor
		);
	}

	/**
	 * Brings a series' coming meetings into line after the series is edited.
	 *
	 * A meeting holding hours has a row of its own ({@see self::materialise()}),
	 * and that row keeps the hours and time the rule had on the day it was
	 * written. Editing the series changes the rule, not the rows, so a meeting
	 * shortened to half an hour went on holding an hour (2026-09-27, #427).
	 *
	 * Only rows still scheduled are touched: one held, cancelled or missed is a
	 * record of what happened. A moved meeting keeps the day somebody moved it
	 * to, and takes the new hours and time — a move only ever chose the day.
	 * A row whose slot the new rule no longer lands on is {@see self::strays()}'
	 * to find, and {@see Hours::let_go()}'s to take away (2026-09-28, #432).
	 *
	 * @param array<string, mixed> $series The series, as stored after the edit.
	 * @param string               $from   YYYY-MM-DD; rows before it are history.
	 * @return int How many rows changed.
	 */
	public static function follow_series( array $series, string $from ): int {
		$hours   = Validate::hours_for( $series );
		$changed = 0;

		foreach ( self::stored_for( (string) $series['id'], $from, '9999-12-31' ) as $row ) {
			if ( Occurrence::SCHEDULED !== (string) $row['status'] || (string) $row['on'] < $from ) {
				continue;
			}

			$changes = array(
				'planned_hours' => $hours,
				'at'            => (string) ( $series['time_of_day'] ?? $row['at'] ),
			);
			$slot    = (string) $row['excepted_from'];

			if ( '' === $slot || $slot === (string) $row['on'] ) {
				$fresh = Recurrence::expand( $series, (string) $row['on'], (string) $row['on'] );

				if ( isset( $fresh[0] ) ) {
					$changes['at']        = (string) $fresh[0]['at'];
					$changes['starts_at'] = (int) $fresh[0]['starts_at'];
					$changes['ends_at']   = (int) $fresh[0]['ends_at'];
				}
			}

			// Only a row whose length or time actually moved is rewritten, so
			// renaming a series leaves its meetings alone (2026-09-28, #445).
			$changes = self::differences( $row, $changes );

			if ( array() !== $changes && null !== self::amend( $row, $changes ) ) {
				++$changed;
			}
		}

		return $changed;
	}

	/**
	 * The coming meetings an edited series no longer has (2026-09-28, #432).
	 *
	 * Move a weekly Monday meeting to Tuesdays and the Mondays already holding
	 * hours kept their rows, so the next twelve weeks showed both days and the
	 * client's hours were held twice. These are those rows: still scheduled,
	 * on the day the rule first put them, and not on the new rule's days.
	 *
	 * Only rows nobody has touched. A meeting somebody moved, gave a link or
	 * did anything else to has history, and stays as it is.
	 *
	 * @param array<string, mixed> $series The series, as stored after the edit.
	 * @param string               $from   YYYY-MM-DD; rows before it are history.
	 * @return array<int, array<string, mixed>>
	 */
	public static function strays( array $series, string $from ): array {
		$strays = array();

		foreach ( self::stored_for( (string) $series['id'], $from, '9999-12-31' ) as $row ) {
			$on = (string) $row['on'];

			if ( Occurrence::SCHEDULED !== (string) $row['status'] || $on < $from || (string) $row['excepted_from'] !== $on ) {
				continue;
			}

			if ( '' !== (string) $row['meeting_link'] || array() !== Recurrence::expand( $series, $on, $on ) ) {
				continue;
			}

			if ( array() !== Events::for_occurrence( (string) $row['id'] ) ) {
				continue;
			}

			$strays[] = $row;
		}

		return $strays;
	}

	/**
	 * Removes a stored meeting.
	 *
	 * Only for a row that is bookkeeping and nothing else — see
	 * {@see self::strays()}. Anything a person did to a meeting is kept.
	 *
	 * @param string $id The occurrence.
	 * @return bool Whether it was removed.
	 */
	public static function forget( string $id ): bool {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		return (bool) $wpdb->delete( Schema::meeting_occurrences_table(), array( 'id' => $id ), array( '%s' ) );
	}

	/**
	 * The part of a change that is actually different from a stored row.
	 *
	 * Hours are compared to the penny and times as written, so a change that
	 * only restates what the row already holds comes back empty.
	 *
	 * @param array<string, mixed> $row     The stored occurrence.
	 * @param array<string, mixed> $changes planned_hours, at, starts_at, ends_at.
	 * @return array<string, mixed> Only the fields that differ.
	 */
	public static function differences( array $row, array $changes ): array {
		$different = array();

		foreach ( $changes as $field => $value ) {
			$now  = $row[ $field ] ?? null;
			$same = 'planned_hours' === $field
				? round( (float) $now, 2 ) === round( (float) $value, 2 )
				: (string) $now === (string) $value;

			if ( ! $same ) {
				$different[ $field ] = $value;
			}
		}

		return $different;
	}

	/**
	 * Every meeting on a site that is still holding hours, whenever it is.
	 *
	 * The date is deliberately not part of this. A meeting that has been and
	 * gone unheld still holds its reservation until something writes the
	 * release, and looking only at a window ahead would never find it — which
	 * is exactly how a client ends up with hours committed to a meeting that
	 * happened last March.
	 *
	 * @param string $client_site_id The site.
	 * @return array<int, array<string, mixed>>
	 */
	public static function holding( string $client_site_id ): array {
		global $wpdb;

		$table = Schema::meeting_occurrences_table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name cannot be a placeholder.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE client_site_id = %s AND ledger_state = %s ORDER BY on_date ASC, id ASC", $client_site_id, MeetingHours::RESERVED ), ARRAY_A );

		return array_map( array( self::class, 'hydrate' ), is_array( $rows ) ? $rows : array() );
	}

	/**
	 * Records what the ledger now holds against a meeting.
	 *
	 * @param string $id    The occurrence.
	 * @param string $state One of {@see MeetingHours}' four.
	 * @return bool
	 */
	public static function set_ledger_state( string $id, string $state ): bool {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		return false !== $wpdb->update(
			Schema::meeting_occurrences_table(),
			array(
				'ledger_state' => $state,
				'updated_at'   => bwx_forge_now(),
			),
			array( 'id' => $id ),
			array( '%s', '%d' ),
			array( '%s' )
		);
	}

	/**
	 * One slot's stored exception, if it has one.
	 *
	 * @param string $series_id The series.
	 * @param string $slot      The date the rule put the meeting on.
	 * @return array<string, mixed>|null
	 */
	public static function slot( string $series_id, string $slot ): ?array {
		global $wpdb;

		$table = Schema::meeting_occurrences_table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name cannot be a placeholder.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE series_id = %s AND excepted_from = %s", $series_id, $slot ), ARRAY_A );

		return is_array( $row ) ? self::hydrate( $row ) : null;
	}

	/**
	 * One stored occurrence by its id.
	 *
	 * @param string $id The occurrence.
	 * @return array<string, mixed>|null
	 */
	public static function get( string $id ): ?array {
		global $wpdb;

		$table = Schema::meeting_occurrences_table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name cannot be a placeholder.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %s", $id ), ARRAY_A );

		return is_array( $row ) ? self::hydrate( $row ) : null;
	}

	/**
	 * The exceptions that touch a window, either where they came from or where
	 * they landed.
	 *
	 * Both, because a meeting can move out of a window and another can move in,
	 * and {@see Occurrence::merge()} needs to see both to get either right.
	 *
	 * @param string $series_id The series.
	 * @param string $from      YYYY-MM-DD, inclusive.
	 * @param string $to        YYYY-MM-DD, inclusive.
	 * @return array<int, array<string, mixed>>
	 */
	public static function stored_for( string $series_id, string $from, string $to ): array {
		global $wpdb;

		if ( '' === $series_id ) {
			return array();
		}

		$table = Schema::meeting_occurrences_table();

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name cannot be a placeholder.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE series_id = %s AND ( ( excepted_from >= %s AND excepted_from <= %s ) OR ( on_date >= %s AND on_date <= %s ) ) ORDER BY on_date ASC, id ASC",
				$series_id,
				$from,
				$to,
				$from,
				$to
			),
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		return array_map( array( self::class, 'hydrate' ), is_array( $rows ) ? $rows : array() );
	}

	/**
	 * Every stored exception touching a window, on any series.
	 *
	 * One query rather than one per series. The cross-client capacity read asks
	 * this for every running series at once, and a query each would make the
	 * capacity screen cost a round trip per client with a standing meeting.
	 *
	 * Unscoped when no sites are named, for the reason
	 * {@see Series::running_between()} gives. A caller that only wants some
	 * sites names them (2026-09-26, #388), and gets only theirs: the standup
	 * and the hours sweep read one studio's or one site's meetings, and every
	 * client's rows were read and thrown away.
	 *
	 * @param string                  $from     YYYY-MM-DD, inclusive.
	 * @param string                  $to       YYYY-MM-DD, inclusive.
	 * @param array<int, string>|null $site_ids Only these sites; null for every site.
	 * @return array<string, array<int, array<string, mixed>>> Keyed by series id.
	 */
	public static function stored_between( string $from, string $to, ?array $site_ids = null ): array {
		if ( '' === $from || '' === $to || $to < $from ) {
			return array();
		}

		// #730. Read once for the stretch a list's cards fall in, then cut to this
		// window by the same test the query makes.
		$reach = null === $site_ids ? ListMemo::reach_of( $from, $to ) : null;

		if ( null !== $reach ) {
			$wide = ListMemo::remember( "stored|{$reach[0]}|{$reach[1]}", static fn(): array => self::read_stored( $reach[0], $reach[1], null ) );
			$out  = array();

			foreach ( $wide as $series_id => $rows ) {
				foreach ( $rows as $row ) {
					$excepted = (string) $row['excepted_from'] >= $from && (string) $row['excepted_from'] <= $to;
					$held_on  = (string) $row['on'] >= $from && (string) $row['on'] <= $to;

					if ( $excepted || $held_on ) {
						$out[ $series_id ][] = $row;
					}
				}
			}

			return $out;
		}

		return self::read_stored( $from, $to, $site_ids );
	}

	/**
	 * The stored occurrences touching a window, read from the database.
	 *
	 * @param string                  $from     YYYY-MM-DD, inclusive.
	 * @param string                  $to       YYYY-MM-DD, inclusive.
	 * @param array<int, string>|null $site_ids Only these sites; null for every site.
	 * @return array<string, array<int, array<string, mixed>>> Keyed by series id.
	 */
	private static function read_stored( string $from, string $to, ?array $site_ids ): array {
		global $wpdb;

		$table  = Schema::meeting_occurrences_table();
		$window = '( ( excepted_from >= %s AND excepted_from <= %s ) OR ( on_date >= %s AND on_date <= %s ) )';
		$values = array( $from, $to, $from, $to );

		if ( null !== $site_ids ) {
			$wanted = array_values( array_unique( array_filter( array_map( 'strval', $site_ids ) ) ) );

			if ( array() === $wanted ) {
				return array();
			}

			$window .= ' AND client_site_id IN (' . implode( ', ', array_fill( 0, count( $wanted ), '%s' ) ) . ')';
			$values  = array_merge( $values, $wanted );
		}

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Table name cannot be a placeholder; the slots are built from the count above.
		$rows = $wpdb->get_results(
			$wpdb->prepare( "SELECT * FROM {$table} WHERE {$window} ORDER BY on_date ASC, id ASC", $values ),
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare

		$by_series = array();

		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$by_series[ (string) $row['series_id'] ][] = self::hydrate( $row );
		}

		return $by_series;
	}

	/**
	 * Every site's meetings marked held: how many, and their hours (#657).
	 *
	 * @return array<string, array{meetings: int, held_hours: float}> By site id.
	 */
	public static function held_by_site(): array {
		global $wpdb;

		$table = Schema::meeting_occurrences_table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name cannot be a placeholder.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT client_site_id, COUNT(*) AS meetings, SUM(planned_hours) AS held_hours FROM {$table} WHERE status = %s GROUP BY client_site_id", Occurrence::HELD ), ARRAY_A );
		$out  = array();

		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$out[ (string) $row['client_site_id'] ] = array(
				'meetings'   => (int) $row['meetings'],
				'held_hours' => (float) $row['held_hours'],
			);
		}

		return $out;
	}

	/**
	 * Writes the first exception against a slot.
	 *
	 * @param array<string, mixed> $series  The series.
	 * @param string               $slot    The date the rule put it on.
	 * @param array<string, mixed> $changes What is different about it.
	 * @param int                  $actor   Who did it.
	 * @return array<string, mixed>|null
	 */
	private static function write( array $series, string $slot, array $changes, int $actor ): ?array {
		global $wpdb;

		$now    = bwx_forge_now();
		$status = self::status_of( $changes, Occurrence::SCHEDULED );
		$on     = (string) ( $changes['on'] ?? $slot );

		$row = array(
			'id'             => Ids::create( Occurrence::PREFIX ),
			'series_id'      => (string) $series['id'],
			'client_site_id' => (string) ( $series['client_site_id'] ?? '' ),
			'client_id'      => (string) ( $series['client_id'] ?? '' ),
			'excepted_from'  => $slot,
			'on_date'        => $on,
			'at_time'        => (string) ( $changes['at'] ?? ( $series['time_of_day'] ?? '09:00' ) ),
			'starts_at'      => (int) ( $changes['starts_at'] ?? 0 ),
			'ends_at'        => (int) ( $changes['ends_at'] ?? 0 ),
			'status'         => $status,
			'planned_hours'  => (float) ( $changes['planned_hours'] ?? Validate::hours_for( $series ) ),
			'ledger_state'   => (string) ( $changes['ledger_state'] ?? 'forecast' ),
			'meeting_link'   => (string) ( $changes['meeting_link'] ?? '' ),
			'held_marked_by' => Occurrence::HELD === $status ? $actor : 0,
			'held_at'        => Occurrence::HELD === $status ? $now : 0,
			'created_at'     => $now,
			'updated_at'     => $now,
			'created_by'     => $actor,
			'record_version' => 1,
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table; there is no core API for it.
		$written = $wpdb->insert( Schema::meeting_occurrences_table(), $row, Formats::for_row( $row ) );

		return $written ? self::hydrate( $row ) : null;
	}

	/**
	 * Changes an exception that already exists.
	 *
	 * @param array<string, mixed> $existing The stored occurrence.
	 * @param array<string, mixed> $changes  What is different about it.
	 * @return array<string, mixed>|null
	 */
	private static function amend( array $existing, array $changes ): ?array {
		global $wpdb;

		$fields = array(
			'on'            => 'on_date',
			'at'            => 'at_time',
			'starts_at'     => 'starts_at',
			'ends_at'       => 'ends_at',
			'status'        => 'status',
			'planned_hours' => 'planned_hours',
			'ledger_state'  => 'ledger_state',
			'meeting_link'  => 'meeting_link',
		);

		$update = array();

		foreach ( $fields as $given => $column ) {
			if ( array_key_exists( $given, $changes ) ) {
				$update[ $column ] = $changes[ $given ];
			}
		}

		if ( array() === $update ) {
			return $existing;
		}

		$update['updated_at']     = bwx_forge_now();
		$update['record_version'] = (int) $existing['record_version'] + 1;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		$changed = $wpdb->update(
			Schema::meeting_occurrences_table(),
			$update,
			array( 'id' => (string) $existing['id'] ),
			Formats::for_row( $update ),
			array( '%s' )
		);

		return false === $changed ? null : self::get( (string) $existing['id'] );
	}

	/**
	 * The status a change asks for, or a fallback when it does not ask.
	 *
	 * @param array<string, mixed> $changes  What is different.
	 * @param string               $fallback What it is now.
	 * @return string
	 */
	private static function status_of( array $changes, string $fallback ): string {
		$asked = (string) ( $changes['status'] ?? '' );

		return Occurrence::exists( $asked ) ? $asked : $fallback;
	}

	/**
	 * A stored row in the shape {@see Occurrence::merge()} reads.
	 *
	 * `on_date` becomes `on` here rather than everywhere downstream: the column
	 * is named around a reserved word and nothing above this should have to
	 * know that.
	 *
	 * @param array<string, mixed> $row As the database returned it.
	 * @return array<string, mixed>
	 */
	private static function hydrate( array $row ): array {
		return array(
			'id'             => (string) $row['id'],
			'series_id'      => (string) $row['series_id'],
			'client_site_id' => (string) $row['client_site_id'],
			'client_id'      => (string) $row['client_id'],
			'excepted_from'  => (string) $row['excepted_from'],
			'on'             => (string) $row['on_date'],
			'at'             => (string) $row['at_time'],
			'starts_at'      => (int) $row['starts_at'],
			'ends_at'        => (int) $row['ends_at'],
			'status'         => (string) $row['status'],
			'planned_hours'  => (float) $row['planned_hours'],
			'ledger_state'   => (string) $row['ledger_state'],
			'meeting_link'   => (string) $row['meeting_link'],
			'held_marked_by' => (int) $row['held_marked_by'],
			'held_at'        => (int) $row['held_at'],
			'created_at'     => (int) $row['created_at'],
			'updated_at'     => (int) $row['updated_at'],
			'created_by'     => (int) $row['created_by'],
			'record_version' => (int) $row['record_version'],
		);
	}
}
