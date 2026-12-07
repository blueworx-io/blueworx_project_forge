<?php
/**
 * Work item records.
 *
 * @package Blueworx\Forge
 */

declare( strict_types = 1 );

namespace Blueworx\Forge\Work;

use Blueworx\Forge\Commerce\WorkLedger;
use Blueworx\Forge\Data\Formats;
use Blueworx\Forge\Data\Schema;
use Blueworx\Forge\Tenancy\Ids;

/**
 * Every rung of WORK-1 in one table (#96, #97).
 *
 * Two rules live here rather than in callers:
 *
 * - **The stage is not writable.** `update()` will not set it whatever it is
 *   handed. Stage changes go through Work\Transition, which is the only place
 *   that also records the move — a stage set by an ordinary edit would move
 *   work with no history of it having moved.
 * - **No delete in the ordinary course of work** (NOTIF-5). Work is cancelled
 *   or archived, and the row stays. The one exception is `delete()`, which only
 *   an administrator can reach: it is for clearing out what should never have
 *   been there, and even it leaves the hour ledger and the notification record
 *   alone, because those say what actually happened.
 */
final class Items {

	/**
	 * Id prefix for a work item.
	 */
	public const PREFIX = 'wrk';

	/**
	 * Stores a new item, at the only stage work may start in.
	 *
	 * @param string               $client_site_id The site it belongs to.
	 * @param string               $client_id      That site's client, denormalised.
	 * @param array<string, mixed> $values         Validated values.
	 * @param int                  $author         WordPress user id of the author.
	 * @param bool                 $confirmed      Whether the client is confirmed
	 *                                             already (#390): true for the
	 *                                             paths that choose the client
	 *                                             deliberately, never from a
	 *                                             request body.
	 * @return array<string, mixed>|null Null when the insert failed.
	 */
	public static function create( string $client_site_id, string $client_id, array $values, int $author, bool $confirmed = false ): ?array {
		global $wpdb;

		$now = bwx_forge_now();

		$row = array_merge(
			self::defaults(),
			// #468. A new task can start with the client reviewing: no review
			// hours and no stand-in, as on an edit.
			// #513. The start, from the earliest date, unless a chore names its own.
			StartDate::settle(
				ClientReviewer::settle( RoleHours::seed( self::typed( self::writable( $values ) ) ) ),
				array( 'assignees' => (array) ( $values['assignees'] ?? array() ) )
			),
			$confirmed ? array(
				'client_confirmed_at' => $now,
				'client_confirmed_by' => $author,
			) : array(),
			array(
				'id'             => Ids::create( self::PREFIX ),
				// Only the recurring engine names one, at creation and never
				// afterwards: which arrangement this task came from, who does
				// it, and the hours each of them spends.
				'recurring_id'   => (string) ( $values['recurring_id'] ?? '' ),
				// #564. Likewise named only at creation: the release whose
				// review this was raised in. Moving it elsewhere leaves it
				// naming a release it no longer sits under, which is what
				// stops it holding that review.
				'review_of'      => (string) ( $values['review_of'] ?? '' ),
				// #680, #681. The repo the work belongs in: the one an issue
				// brought in from GitHub came from, or the one somebody who may
				// plan the work chose when adding it.
				'github_repo'    => (string) ( $values['github_repo'] ?? '' ),
				'assignees'      => (string) wp_json_encode( array_values( array_map( 'strval', (array) ( $values['assignees'] ?? array() ) ) ) ),
				'hours_each'     => (string) (float) ( $values['hours_each'] ?? 0 ),
				'client_site_id' => $client_site_id,
				'client_id'      => $client_id,
				'stage'          => Stages::FIRST,
				'cycle'          => 1,
				'created_at'     => $now,
				'updated_at'     => $now,
				'created_by'     => $author,
				'record_version' => 1,
			)
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table; there is no core API for it.
		$inserted = $wpdb->insert( Schema::work_items_table(), $row, Formats::for_row( $row ) );

		if ( ! $inserted ) {
			return null;
		}

		return self::hydrate( $row );
	}

	/**
	 * One item.
	 *
	 * @param string $id Item id.
	 * @return array<string, mixed>|null
	 */
	public static function get( string $id ): ?array {
		global $wpdb;

		$table = Schema::work_items_table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name cannot be a placeholder.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %s", $id ), ARRAY_A );

		return is_array( $row ) ? self::hydrate( $row ) : null;
	}

	/**
	 * The items on a site, newest first, optionally narrowed.
	 *
	 * Every filter is matched against a fixed list of columns. A caller does not
	 * get to name the column it filters on: that is how a filter becomes a way
	 * to read a column somebody was never meant to query.
	 *
	 * Archived work is left out unless it is asked for (#111). "Hidden from
	 * default views, never from reports" is enforced by the default here rather
	 * than by every caller remembering: a report asks for it explicitly, and a
	 * board never has to.
	 *
	 * @param string               $client_site_id The site.
	 * @param array<string, mixed> $filters        stage, level, work_type,
	 *                                             parent_id, include_archived.
	 * @return array<int, array<string, mixed>>
	 */
	public static function for_site( string $client_site_id, array $filters = array() ): array {
		global $wpdb;

		$table  = Schema::work_items_table();
		$where  = array( 'client_site_id = %s' );
		$values = array( $client_site_id );

		self::narrowing_clauses( $filters, $where, $values );

		$clause = implode( ' AND ', $where );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Table name and the WHERE columns are this class's own literals; the placeholders are counted by the loop above.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE {$clause} ORDER BY created_at DESC", $values ), ARRAY_A );

		return array_map( array( self::class, 'hydrate' ), is_array( $rows ) ? $rows : array() );
	}

	/**
	 * The WHERE clauses a narrowing adds, and their values (#712). One place
	 * for one site and for many, so the two cannot mean different things.
	 *
	 * @param array<string, mixed> $filters stage, level, work_type, parent_id, include_archived.
	 * @param array<int, string>   $where   Clauses so far; added to.
	 * @param array<int, string>   $values  Values so far; added to.
	 */
	private static function narrowing_clauses( array $filters, array &$where, array &$values ): void {
		foreach ( array( 'stage', 'level', 'work_type', 'parent_id' ) as $column ) {
			if ( ! array_key_exists( $column, $filters ) ) {
				continue;
			}

			// #609. Several values, such as projects and releases at once.
			if ( is_array( $filters[ $column ] ) ) {
				$wanted = array_values( array_filter( array_map( 'strval', $filters[ $column ] ), 'strlen' ) );

				if ( array() === $wanted ) {
					continue;
				}

				$where[] = $column . ' IN (' . implode( ', ', array_fill( 0, count( $wanted ), '%s' ) ) . ')';
				$values  = array_merge( $values, $wanted );
				continue;
			}

			$where[]  = $column . ' = %s';
			$values[] = (string) $filters[ $column ];
		}

		if ( empty( $filters['include_archived'] ) ) {
			$where[]  = 'archived = %s';
			$values[] = '0';
		}
	}

	/**
	 * The columns that hold a person's writing. A list only needs these on the
	 * cards it shows, never on the rest of a site's work that it reads to work
	 * out what children make a parent (#712).
	 */
	public const LONG_TEXT = array(
		'problem',
		'scope',
		'non_goals',
		'requirements',
		'acceptance_criteria',
		'references_text',
		'test_description',
		'test_steps',
		'links',
		'images',
		'documents',
		'checklist',
	);

	/**
	 * Every column of the table but the long text, read as nothing instead
	 * (#712). The select list for a read whose rows are only counted, grouped
	 * and checked, never shown.
	 *
	 * @param array<int, string> $columns Every column of the table.
	 * @return string
	 */
	public static function lean_select( array $columns ): string {
		return implode(
			', ',
			array_map(
				static fn( string $column ): string => in_array( $column, self::LONG_TEXT, true ) ? "'' AS {$column}" : $column,
				$columns
			)
		);
	}

	/**
	 * The work on many sites with the narrowing done by the database, keyed by
	 * site and newest first within each (#712). What
	 * {@see self::every_on_sites()} followed by {@see self::narrow()} gives,
	 * without reading what is then thrown away.
	 *
	 * @param array<int, string>   $client_site_ids The sites.
	 * @param array<string, mixed> $filters         stage, level, work_type, parent_id, include_archived.
	 * @return array<string, array<int, array<string, mixed>>>
	 */
	public static function on_sites( array $client_site_ids, array $filters = array() ): array {
		global $wpdb;

		$wanted = array_values( array_unique( array_filter( array_map( 'strval', $client_site_ids ) ) ) );

		if ( array() === $wanted ) {
			return array();
		}

		$table  = Schema::work_items_table();
		$where  = array( 'client_site_id IN (' . implode( ', ', array_fill( 0, count( $wanted ), '%s' ) ) . ')' );
		$values = $wanted;

		self::narrowing_clauses( $filters, $where, $values );

		$clause = implode( ' AND ', $where );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Table name and the WHERE columns are this class's own literals; the placeholders are counted above.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE {$clause} ORDER BY created_at DESC", $values ), ARRAY_A );

		$by_site = array();

		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$by_site[ (string) $row['client_site_id'] ][] = self::hydrate( $row );
		}

		return $by_site;
	}

	/**
	 * One site's unarchived work, newest first, with the long text read as
	 * nothing (#712): what the client's board draws is titles, stages, dates and
	 * who is on it. The archived rows are left out by the database, not read
	 * and thrown away.
	 *
	 * @param string $client_site_id The site.
	 * @return array<int, array<string, mixed>>
	 */
	public static function board_for_site( string $client_site_id ): array {
		global $wpdb;

		$table = Schema::work_items_table();
		$list  = self::lean_select( self::columns() );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name and columns are this class's own literals; the values are placeholders.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT {$list} FROM {$table} WHERE client_site_id = %s AND archived = %s ORDER BY created_at DESC", $client_site_id, '0' ), ARRAY_A );

		return array_map( array( self::class, 'hydrate' ), is_array( $rows ) ? $rows : array() );
	}

	/**
	 * The unarchived work on many sites, keyed by site, and only the fields that
	 * say what children make a parent (#712): which parent, which stage, what
	 * outcome, which dates, which type and which release's review raised it.
	 *
	 * A list reads this to fill in each parent's progress and to check what a
	 * card still needs, and for that neither a person's writing nor archived work
	 * is wanted: archived children never count towards a parent. The rows are
	 * small on purpose, so this second reading of a site costs little next to the
	 * cards the list shows whole.
	 *
	 * @param array<int, string> $client_site_ids The sites.
	 * @return array<string, array<int, array<string, mixed>>>
	 */
	public static function family_on_sites( array $client_site_ids ): array {
		global $wpdb;

		$wanted = array_values( array_unique( array_filter( array_map( 'strval', $client_site_ids ) ) ) );

		if ( array() === $wanted ) {
			return array();
		}

		$table = Schema::work_items_table();
		$slots = implode( ', ', array_fill( 0, count( $wanted ), '%s' ) );
		$args  = array_merge( $wanted, array( '0' ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Table name is this class's own literal; the slots are built from the count above.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, client_site_id, parent_id, review_of, work_type, stage, terminal_outcome, planned_start, planned_due FROM {$table} WHERE client_site_id IN ({$slots}) AND archived = %s", $args ), ARRAY_A );

		$by_site = array();

		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$by_site[ (string) $row['client_site_id'] ][] = array(
				'id'               => (string) $row['id'],
				'client_site_id'   => (string) $row['client_site_id'],
				'parent_id'        => (string) $row['parent_id'],
				'review_of'        => (string) $row['review_of'],
				'work_type'        => (string) $row['work_type'],
				'stage'            => (string) $row['stage'],
				'terminal_outcome' => (string) $row['terminal_outcome'],
				'archived'         => false,
				'planned_start'    => (string) $row['planned_start'],
				'planned_due'      => (string) $row['planned_due'],
			);
		}

		return $by_site;
	}

	/**
	 * Every column of the work table, read once from the database.
	 *
	 * @return array<int, string>
	 */
	private static function columns(): array {
		global $wpdb;

		static $columns = null;

		if ( null === $columns ) {
			$table = Schema::work_items_table();

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name cannot be a placeholder.
			$found   = $wpdb->get_col( "SHOW COLUMNS FROM {$table}" );
			$columns = array_values( array_map( 'strval', is_array( $found ) ? $found : array() ) );
		}

		return array() === $columns ? array( '*' ) : $columns;
	}

	/**
	 * Every item on many sites, archived included, in one query, keyed by site
	 * and newest first within each (#702). All work reads this once and
	 * narrows it with {@see self::narrow()}, where it used to read each site
	 * twice.
	 *
	 * @param array<int, string> $client_site_ids The sites.
	 * @return array<string, array<int, array<string, mixed>>>
	 */
	public static function every_on_sites( array $client_site_ids ): array {
		global $wpdb;

		$wanted = array_values( array_unique( array_filter( array_map( 'strval', $client_site_ids ) ) ) );

		if ( array() === $wanted ) {
			return array();
		}

		$table = Schema::work_items_table();
		$slots = implode( ', ', array_fill( 0, count( $wanted ), '%s' ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Table name cannot be a placeholder; the slots are built from the count above.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE client_site_id IN ({$slots}) ORDER BY created_at DESC", $wanted ), ARRAY_A );

		$by_site = array();

		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$by_site[ (string) $row['client_site_id'] ][] = self::hydrate( $row );
		}

		return $by_site;
	}

	/**
	 * What {@see self::for_site()} would have read, from items already read
	 * (#702): the same four columns, one value or any of several, and archived
	 * work only when asked for. Pure, so it can be held to the query.
	 *
	 * @param array<int, array<string, mixed>> $items   Items, as read.
	 * @param array<string, mixed>             $filters The narrowing.
	 * @return array<int, array<string, mixed>>
	 */
	public static function narrow( array $items, array $filters ): array {
		$kept = array();

		foreach ( $items as $item ) {
			if ( empty( $filters['include_archived'] ) && ! empty( $item['archived'] ) ) {
				continue;
			}

			foreach ( array( 'stage', 'level', 'work_type', 'parent_id' ) as $column ) {
				if ( ! array_key_exists( $column, $filters ) ) {
					continue;
				}

				$value = (string) ( $item[ $column ] ?? '' );

				if ( is_array( $filters[ $column ] ) ) {
					$wanted = array_values( array_filter( array_map( 'strval', $filters[ $column ] ), 'strlen' ) );

					if ( array() !== $wanted && ! in_array( $value, $wanted, true ) ) {
						continue 2;
					}

					continue;
				}

				if ( (string) $filters[ $column ] !== $value ) {
					continue 2;
				}
			}

			$kept[] = $item;
		}

		return $kept;
	}

	/**
	 * The unarchived items on many sites, in one query, keyed by site and
	 * newest first within each (2026-09-26, #388) — what {@see self::for_site()}
	 * answers with no filters, for every site at once. The standup reads its
	 * work this way rather than once per client site.
	 *
	 * @param array<int, string> $client_site_ids The sites.
	 * @return array<string, array<int, array<string, mixed>>>
	 */
	public static function for_sites( array $client_site_ids ): array {
		global $wpdb;

		$wanted = array_values( array_unique( array_filter( array_map( 'strval', $client_site_ids ) ) ) );

		if ( array() === $wanted ) {
			return array();
		}

		$table  = Schema::work_items_table();
		$slots  = implode( ', ', array_fill( 0, count( $wanted ), '%s' ) );
		$values = array_merge( $wanted, array( '0' ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Table name cannot be a placeholder; the slots are built from the count above.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE client_site_id IN ({$slots}) AND archived = %s ORDER BY created_at DESC", $values ), ARRAY_A );

		$by_site = array();

		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$by_site[ (string) $row['client_site_id'] ][] = self::hydrate( $row );
		}

		return $by_site;
	}

	/**
	 * Just enough about several items to name them, keyed by id.
	 *
	 * For lists built from something other than the items themselves — the
	 * in-product signals (#175) are built from the history, and a history entry
	 * knows which item it is about but not what that item is called. Fetching
	 * each one in turn would be a query per row of the list.
	 *
	 * Deliberately not the whole record. A caller that wants an item wants
	 * {@see self::get()}; this exists so a list can print a title without
	 * pulling a hundred rows of everything.
	 *
	 * @param array<int, string> $ids Item ids.
	 * @return array<string, array<string, mixed>> Keyed by id.
	 */
	public static function summaries_for( array $ids ): array {
		global $wpdb;

		$wanted = array_values( array_unique( array_filter( array_map( 'strval', $ids ) ) ) );

		if ( array() === $wanted ) {
			return array();
		}

		$table = Schema::work_items_table();
		$slots = implode( ', ', array_fill( 0, count( $wanted ), '%s' ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Table name cannot be a placeholder, and the id placeholders are built above from the ids themselves; every value is still prepared.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, title, stage, level, work_type, client_id, client_site_id FROM {$table} WHERE id IN ({$slots})", $wanted ), ARRAY_A );

		$summaries = array();

		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$summaries[ (string) $row['id'] ] = array(
				'id'             => (string) $row['id'],
				'title'          => (string) $row['title'],
				'stage'          => (string) $row['stage'],
				'level'          => (string) $row['level'],
				'work_type'      => (string) $row['work_type'],
				'client_id'      => (string) $row['client_id'],
				'client_site_id' => (string) $row['client_site_id'],
			);
		}

		return $summaries;
	}

	/**
	 * The children of one item.
	 *
	 * @param string $parent_id Parent item id.
	 * @return array<int, array<string, mixed>>
	 */
	public static function children( string $parent_id ): array {
		global $wpdb;

		if ( '' === $parent_id ) {
			return array();
		}

		$table = Schema::work_items_table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name cannot be a placeholder.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE parent_id = %s ORDER BY created_at ASC", $parent_id ), ARRAY_A );

		return array_map( array( self::class, 'hydrate' ), is_array( $rows ) ? $rows : array() );
	}

	/**
	 * Applies an edit, refusing one made against a version that has moved.
	 *
	 * @param string               $id           Item id.
	 * @param array<string, mixed> $values       Validated values.
	 * @param int                  $sent_version Version the edit was made against.
	 * @return array<string, mixed>|null Null when the version did not match.
	 */
	public static function update( string $id, array $values, int $sent_version ): ?array {
		global $wpdb;

		/*
		 * The item is read first so a seeded default cannot overwrite a figure
		 * already on it (CAP-2). One extra read on the rare write that changes
		 * an estimate, against silently re-deciding somebody's review time
		 * every time the estimate moves.
		 */
		$current = (array) self::get( $id );

		// #391. With the client reviewing, no review hours and no stand-in.
		$changes = ClientReviewer::settle( RoleHours::seed( self::typed( self::writable( $values ), $current ), $current ), $current );

		// #513. The start follows the earliest date.
		$changes = StartDate::settle( $changes, $current );

		if ( array() === $changes ) {
			// Nothing to write. Returning the row rather than a failure: an edit
			// that changes nothing succeeded at changing nothing.
			return self::get( $id );
		}

		$changes['updated_at']     = bwx_forge_now();
		$changes['record_version'] = $sent_version + 1;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		$changed = $wpdb->update(
			Schema::work_items_table(),
			$changes,
			array(
				'id'             => $id,
				'record_version' => $sent_version,
			),
			Formats::for_row( $changes ),
			array( '%s', '%d' )
		);

		if ( ! $changed ) {
			return null;
		}

		$after = self::get( $id );

		// #682. Only here, once a write really landed: not for a no-op, not for a stale version.
		do_action( 'bwx_forge_item_updated', $current, (array) $after );

		return $after;
	}

	/**
	 * Moves an item to a stage. Called only by Work\Transition, which is what
	 * also writes the event — hence the name, and hence its being the one
	 * method here that touches the stage.
	 *
	 * @param string               $id           Item id.
	 * @param string               $stage        The stage moved to.
	 * @param int                  $sent_version Version the move was made against.
	 * @param array<string, mixed> $also         Other columns the move sets.
	 * @return bool Whether the row moved.
	 */
	public static function apply_stage( string $id, string $stage, int $sent_version, array $also = array() ): bool {
		global $wpdb;

		$changes = array_merge(
			$also,
			array(
				'stage'          => $stage,
				'updated_at'     => bwx_forge_now(),
				'record_version' => $sent_version + 1,
			)
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		$changed = $wpdb->update(
			Schema::work_items_table(),
			$changes,
			array(
				'id'             => $id,
				'record_version' => $sent_version,
			),
			Formats::for_row( $changes ),
			array( '%s', '%d' )
		);

		return (bool) $changed;
	}

	/**
	 * Stamps an item's client as confirmed (#390), against the version the
	 * confirmation was made on.
	 *
	 * @param string $id           Item id.
	 * @param int    $actor        WordPress user id of whoever confirmed it.
	 * @param int    $sent_version Version the confirmation was made against.
	 * @return array<string, mixed>|null Null when the version did not match.
	 */
	public static function confirm_client( string $id, int $actor, int $sent_version ): ?array {
		return self::versioned(
			$id,
			array(
				'client_confirmed_at' => bwx_forge_now(),
				'client_confirmed_by' => $actor,
			),
			$sent_version
		);
	}

	/**
	 * Moves an item to another client's site (#390). The only write that sets
	 * the site after creation, and only the route that has checked the move
	 * calls it.
	 *
	 * Choosing the client counts as confirming it. The seats handed in are the
	 * item's seats as they are to be kept, with anybody who cannot work on the
	 * new site already emptied. The history, gate records and comments carry
	 * the site on each row for the reads that scope by it, so they are moved
	 * with the item; the hour ledger is the caller's, and never rewritten.
	 *
	 * @param string                $id             Item id.
	 * @param string                $client_site_id The new site.
	 * @param string                $client_id      That site's client.
	 * @param array<string, string> $seats          Seat field to person id.
	 * @param int                   $actor          WordPress user id of the mover.
	 * @param int                   $sent_version   Version the move was made against.
	 * @return array<string, mixed>|null|false Null when the version did not match,
	 *                                         false when moving its rows failed.
	 */
	public static function move_client( string $id, string $client_site_id, string $client_id, array $seats, int $actor, int $sent_version ) {
		global $wpdb;

		$changes = array(
			'client_site_id'      => $client_site_id,
			'client_id'           => $client_id,
			'client_confirmed_at' => bwx_forge_now(),
			'client_confirmed_by' => $actor,
		);

		foreach ( $seats as $field => $person ) {
			$changes[ (string) $field ] = (string) $person;
		}

		$moved = self::versioned( $id, $changes, $sent_version );

		if ( null === $moved ) {
			return null;
		}

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own tables; there is no core API for them.
		$rekeyed = array(
			$wpdb->update( Schema::work_events_table(), array( 'client_site_id' => $client_site_id ), array( 'item_id' => $id ), array( '%s' ), array( '%s' ) ),
			$wpdb->update( Schema::gate_records_table(), array( 'client_site_id' => $client_site_id ), array( 'item_id' => $id ), array( '%s' ), array( '%s' ) ),
			$wpdb->update(
				Schema::comments_table(),
				array(
					'client_site_id' => $client_site_id,
					'client_id'      => $client_id,
				),
				array( 'item_id' => $id ),
				array( '%s', '%s' ),
				array( '%s' )
			),
		);
		// phpcs:enable

		// Zero rows is fine, an item with no comments has none to move; false
		// is a failed write, and the caller rolls the whole move back.
		if ( in_array( false, $rekeyed, true ) ) {
			return false;
		}

		return $moved;
	}

	/**
	 * Writes columns against a version, moving the version on.
	 *
	 * @param string               $id           Item id.
	 * @param array<string, mixed> $changes      Columns to write.
	 * @param int                  $sent_version Version the write was made against.
	 * @return array<string, mixed>|null Null when the version did not match.
	 */
	private static function versioned( string $id, array $changes, int $sent_version ): ?array {
		global $wpdb;

		$changes['updated_at']     = bwx_forge_now();
		$changes['record_version'] = $sent_version + 1;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		$changed = $wpdb->update(
			Schema::work_items_table(),
			$changes,
			array(
				'id'             => $id,
				'record_version' => $sent_version,
			),
			Formats::for_row( $changes ),
			array( '%s', '%d' )
		);

		return $changed ? self::get( $id ) : null;
	}

	/**
	 * #665. The type a write leaves an item with: a project or release is
	 * always a Feature, so one made, raised or retyped as anything else is
	 * written as one, and one stored wrongly is put right by its next edit.
	 *
	 * @param array<string, mixed> $changes The columns being written.
	 * @param array<string, mixed> $current The item as stored; empty for a new one.
	 * @return array<string, mixed>
	 */
	private static function typed( array $changes, array $current = array() ): array {
		$type    = (string) ( $changes['work_type'] ?? $current['work_type'] ?? Types::TASK );
		$settled = Types::for_level( (string) ( $changes['level'] ?? $current['level'] ?? Levels::SUB_FEATURE ), $type );

		if ( array_key_exists( 'work_type', $changes ) || (string) ( $current['work_type'] ?? '' ) !== $settled ) {
			$changes['work_type'] = $settled;
		}

		return $changes;
	}

	/**
	 * The columns an edit may set — never the stage, and never the site.
	 *
	 * @param array<string, mixed> $values Validated values.
	 * @return array<string, mixed>
	 */
	private static function writable( array $values ): array {
		$changes = array();

		foreach ( Fields::writable() as $field ) {
			if ( ! array_key_exists( $field, $values ) ) {
				continue;
			}

			$column = 'references' === $field ? 'references_text' : $field;

			// Every field measured in hours goes to the column as a decimal
			// string, so the format map treats them all the same way.
			if ( in_array( $field, Fields::HOURS, true ) ) {
				$changes[ $column ] = (string) (float) $values[ $field ];
				continue;
			}

			if ( in_array( $field, array( 'delivered_by_forge', 'spread_time' ), true ) ) {
				$changes[ $column ] = (int) $values[ $field ];
				continue;
			}

			$changes[ $column ] = (string) $values[ $field ];
		}

		return $changes;
	}

	/**
	 * Records one assignee's tick on a recurring task, or takes it back.
	 *
	 * Not versioned: a tick is one person's own answer and cannot collide
	 * with anybody else's, and asking two people who tick within a second to
	 * retry would be asking them to fight over a checkbox.
	 *
	 * @param string $id      Item id.
	 * @param string $user_id Who ticked.
	 * @param bool   $done    Ticked, or not.
	 * @return array<string, mixed>|null The item as it now stands.
	 */
	public static function tick( string $id, string $user_id, bool $done ): ?array {
		global $wpdb;

		$item = self::get( $id );

		if ( null === $item ) {
			return null;
		}

		$ticks = (array) $item['ticks'];

		if ( $done ) {
			$ticks[ $user_id ] = bwx_forge_now();
		} else {
			unset( $ticks[ $user_id ] );
		}

		$changes = array(
			'ticks'      => (string) wp_json_encode( (object) $ticks ),
			'updated_at' => bwx_forge_now(),
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		$wpdb->update( Schema::work_items_table(), $changes, array( 'id' => $id ), Formats::for_row( $changes ), array( '%s' ) );

		return self::get( $id );
	}

	/**
	 * Replaces the images on an item (2026-09-19). Written by the upload
	 * route, never by an edit: an image is an attachment in the media
	 * library, and the list only says which ones.
	 *
	 * @param string                                                $id     Item id.
	 * @param array<int, array{id: int, url: string, name: string}> $images The list.
	 * @return array<string, mixed>|null The item, or null when it is gone.
	 */
	public static function set_images( string $id, array $images ): ?array {
		global $wpdb;

		$changes = array(
			'images'     => (string) wp_json_encode( array_values( $images ) ),
			'updated_at' => bwx_forge_now(),
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		$wpdb->update( Schema::work_items_table(), $changes, array( 'id' => $id ), Formats::for_row( $changes ), array( '%s' ) );

		return self::get( $id );
	}

	/**
	 * Replaces the documents on an item. Written by the upload route, never
	 * by an edit; each is an attachment in the media library, like an image.
	 *
	 * @param string                                                $id        Item id.
	 * @param array<int, array{id: int, url: string, name: string}> $documents The list.
	 * @return array<string, mixed>|null The item, or null when it is gone.
	 */
	public static function set_documents( string $id, array $documents ): ?array {
		global $wpdb;

		$changes = array(
			'documents'  => (string) wp_json_encode( array_values( $documents ) ),
			'updated_at' => bwx_forge_now(),
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		$wpdb->update( Schema::work_items_table(), $changes, array( 'id' => $id ), Formats::for_row( $changes ), array( '%s' ) );

		return self::get( $id );
	}

	/**
	 * Sets the hours each assignee spends (#573). Written only when a
	 * reminder's time changes and its copies follow, never by an edit to the
	 * item itself: the hours are the reminder's, as the people are.
	 *
	 * Not versioned, as a tick is not: the reminder's own sync is the only
	 * writer, and it has just read the row.
	 *
	 * @param string $id    Item id.
	 * @param float  $hours Hours each.
	 * @return array<string, mixed>|null The item, or null when it is gone.
	 */
	public static function set_hours_each( string $id, float $hours ): ?array {
		global $wpdb;

		$changes = array(
			'hours_each' => (string) round( max( 0.0, $hours ), 2 ),
			'updated_at' => bwx_forge_now(),
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		$wpdb->update( Schema::work_items_table(), $changes, array( 'id' => $id ), Formats::for_row( $changes ), array( '%s' ) );

		return self::get( $id );
	}

	/**
	 * Narrows who a task is for (#574). Written only when a reminder is
	 * turned into a task and one person's copy would not close: they stay on
	 * the reminder, so they come off the task, and their time is not counted
	 * on both.
	 *
	 * @param string             $id     Item id.
	 * @param array<int, string> $people Person ids.
	 * @return array<string, mixed>|null The item, or null when it is gone.
	 */
	public static function set_assignees( string $id, array $people ): ?array {
		global $wpdb;

		$changes = array(
			'assignees'  => (string) wp_json_encode( array_values( array_map( 'strval', $people ) ) ),
			'updated_at' => bwx_forge_now(),
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		$wpdb->update( Schema::work_items_table(), $changes, array( 'id' => $id ), Formats::for_row( $changes ), array( '%s' ) );

		return self::get( $id );
	}

	/**
	 * A stored list of ids.
	 *
	 * @param string $stored JSON, or nothing.
	 * @return array<int, string>
	 */
	private static function ids( string $stored ): array {
		$decoded = '' === $stored ? array() : json_decode( $stored, true );

		return array_values( array_map( 'strval', is_array( $decoded ) ? $decoded : array() ) );
	}

	/**
	 * Who has ticked a recurring task, and when.
	 *
	 * @param string $stored JSON, or nothing.
	 * @return array<string, int>
	 */
	private static function ticks( string $stored ): array {
		$decoded = '' === $stored ? array() : json_decode( $stored, true );
		$out     = array();

		foreach ( is_array( $decoded ) ? $decoded : array() as $user_id => $at ) {
			$out[ (string) $user_id ] = (int) $at;
		}

		return $out;
	}

	/**
	 * The checklist as the column holds it, as rows: text and whether it is done.
	 *
	 * @param string $stored The JSON, or nothing.
	 * @return array<int, array{text: string, done: bool}>
	 */
	/**
	 * The links on an item, each a label and an address.
	 *
	 * @param string $stored The column.
	 * @return array<int, array{label: string, url: string}>
	 */
	private static function links( string $stored ): array {
		$decoded = '' === $stored ? array() : json_decode( $stored, true );
		$rows    = array();

		foreach ( is_array( $decoded ) ? $decoded : array() as $row ) {
			if ( ! is_array( $row ) || '' === (string) ( $row['url'] ?? '' ) ) {
				continue;
			}

			$rows[] = array(
				'label' => (string) ( $row['label'] ?? '' ),
				'url'   => (string) $row['url'],
			);
		}

		return $rows;
	}

	/**
	 * The images on an item: each a media library attachment.
	 *
	 * @param string $stored The column.
	 * @return array<int, array{id: int, url: string, name: string}>
	 */
	public static function images( string $stored ): array {
		$decoded = '' === $stored ? array() : json_decode( $stored, true );
		$rows    = array();

		foreach ( is_array( $decoded ) ? $decoded : array() as $row ) {
			if ( ! is_array( $row ) || 0 >= (int) ( $row['id'] ?? 0 ) ) {
				continue;
			}

			$rows[] = array(
				'id'   => (int) $row['id'],
				'url'  => (string) ( $row['url'] ?? '' ),
				'name' => (string) ( $row['name'] ?? '' ),
			);
		}

		return $rows;
	}

	/**
	 * A stored list of ticked lines.
	 *
	 * @param string $stored JSON, or nothing.
	 * @return array<int, array{text: string, done: bool}>
	 */
	private static function checklist( string $stored ): array {
		$decoded = '' === $stored ? array() : json_decode( $stored, true );
		$rows    = array();

		foreach ( is_array( $decoded ) ? $decoded : array() as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}

			$rows[] = array(
				'text' => (string) ( $row['text'] ?? '' ),
				'done' => ! empty( $row['done'] ),
			);
		}

		return $rows;
	}

	/**
	 * What a row holds before anybody writes to it. Spelled out rather than
	 * left to the column defaults, so an insert names every column and
	 * Formats::for_row() can type every one of them.
	 *
	 * @return array<string, mixed>
	 */
	private static function defaults(): array {
		return array(
			'parent_id'                => '',
			'review_of'                => '',
			'level'                    => Levels::SUB_FEATURE,
			'work_type'                => Types::TASK,
			'title'                    => '',
			'problem'                  => '',
			'scope'                    => '',
			'non_goals'                => '',
			'requirements'             => '',
			'acceptance_criteria'      => '',
			'references_text'          => '',
			'design_url'               => '',
			'test_description'         => '',
			'test_steps'               => '[]',
			'links'                    => '[]',
			'images'                   => '[]',
			'documents'                => '[]',
			'checklist'                => '[]',
			'assignees'                => '[]',
			'ticks'                    => '{}',
			'hours_each'               => '0',
			'prior_stage'              => '',
			'blocked_at'               => 0,
			'blocked_elapsed'          => 0,
			'blocked_on_client'        => 0,
			'terminal_outcome'         => '',
			'duplicate_of'             => '',
			'archived'                 => 0,
			'recurring_id'             => '',
			'github_repo'              => '',
			'review_attempt'           => 1,
			'primary_user_id'          => '',
			'designer_id'              => '',
			'reviewer_id'              => '',
			'deliverer_id'             => '',
			'reviewer_substitute_id'   => '',
			'deliverer_substitute_id'  => '',
			'self_reviewed'            => 0,
			'override_used'            => 0,
			'override_reason'          => '',
			'capacity_override_used'   => 0,
			'capacity_override_reason' => '',
			'commercial_class'         => 'unclassified',
			'delivered_by_forge'       => 0,
			'priority'                 => '',
			'design_target'            => '',
			'planned_start'            => '',
			'planned_due'              => '',
			'review_target'            => '',
			'release_target'           => '',
			'spread_time'              => 0,
			'remaining_estimate'       => '0',
			'hours_primary'            => '0',
			'hours_designer'           => '0',
			'hours_review'             => '0',
			'hours_delivery'           => '0',
			'release_method'           => '',
			'release_destination'      => '',
			'client_confirmed_at'      => 0,
			'client_confirmed_by'      => 0,
		);
	}

	/**
	 * Turns a database row into the record the rest of the plugin uses.
	 *
	 * @param array<string, mixed> $row Row as stored.
	 * @return array<string, mixed>
	 */
	private static function hydrate( array $row ): array {
		return array(
			'id'                       => (string) $row['id'],
			'client_site_id'           => (string) $row['client_site_id'],
			'client_id'                => (string) $row['client_id'],
			'parent_id'                => (string) $row['parent_id'],
			// #564. The release whose review raised it, or '' for any other work.
			'review_of'                => (string) ( $row['review_of'] ?? '' ),
			'level'                    => (string) $row['level'],
			'level_label'              => Levels::label( (string) $row['level'] ),
			'work_type'                => (string) $row['work_type'],
			'work_type_label'          => Types::label( (string) $row['work_type'] ),
			'title'                    => (string) $row['title'],
			'problem'                  => (string) $row['problem'],
			'scope'                    => (string) $row['scope'],
			'non_goals'                => (string) $row['non_goals'],
			'requirements'             => (string) $row['requirements'],
			'acceptance_criteria'      => (string) $row['acceptance_criteria'],
			'references'               => (string) $row['references_text'],
			'design_url'               => (string) ( $row['design_url'] ?? '' ),
			'test_description'         => (string) ( $row['test_description'] ?? '' ),
			'test_steps'               => self::checklist( (string) ( $row['test_steps'] ?? '' ) ),
			'links'                    => self::links( (string) ( $row['links'] ?? '' ) ),
			'images'                   => self::images( (string) ( $row['images'] ?? '' ) ),
			'documents'                => self::images( (string) ( $row['documents'] ?? '' ) ),
			'checklist'                => self::checklist( (string) ( $row['checklist'] ?? '' ) ),
			'stage'                    => (string) $row['stage'],
			'stage_label'              => Stages::label( (string) $row['stage'] ),
			'prior_stage'              => (string) $row['prior_stage'],
			'blocked_at'               => (int) $row['blocked_at'],
			'blocked_elapsed'          => (int) $row['blocked_elapsed'],

			// #673. Whether the blocker is the client's to clear.
			'blocked_on_client'        => ! empty( $row['blocked_on_client'] ),
			'terminal_outcome'         => (string) $row['terminal_outcome'],
			'terminal_label'           => Outcomes::label( (string) $row['terminal_outcome'] ),
			'duplicate_of'             => (string) $row['duplicate_of'],
			'archived'                 => (bool) $row['archived'],
			'recurring_id'             => (string) ( $row['recurring_id'] ?? '' ),
			'github_repo'              => (string) ( $row['github_repo'] ?? '' ),
			'assignees'                => self::ids( (string) ( $row['assignees'] ?? '' ) ),
			'ticks'                    => self::ticks( (string) ( $row['ticks'] ?? '' ) ),
			'hours_each'               => (float) ( $row['hours_each'] ?? 0 ),
			'review_attempt'           => (int) $row['review_attempt'],
			'primary_user_id'          => (string) $row['primary_user_id'],
			'designer_id'              => (string) ( $row['designer_id'] ?? '' ),
			'reviewer_id'              => (string) $row['reviewer_id'],
			'deliverer_id'             => (string) $row['deliverer_id'],
			'reviewer_substitute_id'   => (string) $row['reviewer_substitute_id'],
			'deliverer_substitute_id'  => (string) $row['deliverer_substitute_id'],
			'cycle'                    => (int) $row['cycle'],
			'self_reviewed'            => (bool) $row['self_reviewed'],
			'override_used'            => (bool) $row['override_used'],
			'override_reason'          => (string) $row['override_reason'],
			'capacity_override_used'   => (bool) ( $row['capacity_override_used'] ?? 0 ),
			'capacity_override_reason' => (string) ( $row['capacity_override_reason'] ?? '' ),
			'commercial_class'         => (string) $row['commercial_class'],
			'delivered_by_forge'       => (bool) $row['delivered_by_forge'],
			'priority'                 => (string) $row['priority'],
			'design_target'            => (string) ( $row['design_target'] ?? '' ),
			'planned_start'            => (string) $row['planned_start'],
			'planned_due'              => (string) $row['planned_due'],
			'review_target'            => (string) $row['review_target'],
			'release_target'           => (string) $row['release_target'],
			'spread_time'              => (bool) ( $row['spread_time'] ?? 0 ),
			'hours_primary'            => (float) ( $row['hours_primary'] ?? 0 ),
			'hours_designer'           => (float) ( $row['hours_designer'] ?? 0 ),
			'hours_review'             => (float) ( $row['hours_review'] ?? 0 ),
			'hours_delivery'           => (float) ( $row['hours_delivery'] ?? 0 ),
			'release_method'           => (string) $row['release_method'],
			'release_destination'      => (string) $row['release_destination'],
			'client_confirmed_at'      => (int) ( $row['client_confirmed_at'] ?? 0 ),
			'client_confirmed_by'      => (int) ( $row['client_confirmed_by'] ?? 0 ),
			'created_at'               => (int) $row['created_at'],
			'updated_at'               => (int) $row['updated_at'],
			'created_by'               => (int) $row['created_by'],
			'record_version'           => (int) $row['record_version'],
		);
	}

	/**
	 * Every open item a person holds a seat on, across every site.
	 *
	 * For the morning Slack message, which is about one person rather than
	 * one site. Open means not archived, not ended, not released.
	 *
	 * @param string $user_id Forge person id.
	 * @return array<int, array<string, mixed>>
	 */
	public static function held_by( string $user_id ): array {
		global $wpdb;

		if ( '' === $user_id ) {
			return array();
		}

		$table = Schema::work_items_table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name cannot be a placeholder.
				"SELECT * FROM {$table} WHERE ( primary_user_id = %s OR designer_id = %s OR reviewer_id = %s OR deliverer_id = %s OR assignees LIKE %s ) AND archived = 0 AND terminal_outcome = '' AND stage <> %s ORDER BY planned_due ASC, created_at ASC",
				$user_id,
				$user_id,
				$user_id,
				$user_id,
				'%' . $wpdb->esc_like( '"' . $user_id . '"' ) . '%',
				Stages::RELEASED
			),
			ARRAY_A
		);

		return array_map( array( self::class, 'hydrate' ), is_array( $rows ) ? $rows : array() );
	}

	/**
	 * The cards the Agent is doing at one stage, across every site, in the
	 * order they are due: what the Forge Runner chooses its work from. One
	 * query, and only the Agent's own cards, because the runner asks every
	 * few minutes.
	 *
	 * @param array<int, string> $agent_ids Every agent.
	 * @param string             $stage     The stage.
	 * @return array<int, array<string, mixed>>
	 */
	public static function done_by_agent( array $agent_ids, string $stage ): array {
		global $wpdb;

		$agents = array_values( array_unique( array_filter( array_map( 'strval', $agent_ids ) ) ) );

		if ( array() === $agents || '' === $stage ) {
			return array();
		}

		$table = Schema::work_items_table();
		$slots = implode( ', ', array_fill( 0, count( $agents ), '%s' ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Table name cannot be a placeholder; the slots are built from the count above and every value is prepared.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE primary_user_id IN ({$slots}) AND stage = %s AND archived = %s ORDER BY planned_due ASC, created_at ASC", array_merge( $agents, array( $stage, '0' ) ) ), ARRAY_A );

		return array_map( array( self::class, 'hydrate' ), is_array( $rows ) ? $rows : array() );
	}

	/**
	 * The order to remove an item and everything under it: children first,
	 * the item itself last.
	 *
	 * Pure, over `[ id, parent_id ]` rows, so the order can be tested without a
	 * database. Children before parents means a delete that stops halfway
	 * leaves a parent that can be tried again, never an orphan nothing lists.
	 *
	 * @param array<int, array<string, mixed>> $rows Every item on the site, id and parent_id.
	 * @param string                           $root The item being deleted.
	 * @return array<int, string> Ids, deepest first.
	 */
	public static function delete_order( array $rows, string $root ): array {
		$children = array();

		foreach ( $rows as $row ) {
			$children[ (string) $row['parent_id'] ][] = (string) $row['id'];
		}

		$order = array();
		$walk  = static function ( string $id ) use ( &$walk, &$order, $children ): void {
			foreach ( $children[ $id ] ?? array() as $child ) {
				$walk( $child );
			}

			$order[] = $id;
		};

		$walk( $root );

		return $order;
	}

	/**
	 * Removes one project or release for good, keeping everything under it (#590).
	 *
	 * What sat directly under it moves up to its own parent, or is left with no
	 * parent when it had none, so no work is lost; each moved item gets a history
	 * entry saying so, and an item raised in the deleted release's review stops
	 * pointing at it. Its comments, history, gate records and dependencies go with
	 * it, as they do in {@see self::delete()}. Any support hours it was still
	 * holding are given back in the same step (usage stays: that time was worked).
	 * All of it happens in one transaction.
	 *
	 * @param string $id    The item.
	 * @param int    $actor Who is deleting it.
	 * @return bool Whether it was removed.
	 */
	public static function delete_keeping_children( string $id, int $actor = 0 ): bool {
		global $wpdb;

		$item = self::get( $id );

		if ( null === $item ) {
			return false;
		}

		$table = Schema::work_items_table();

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Own tables; the table name cannot be a placeholder.
		$wpdb->query( 'START TRANSACTION' );

		// Hours still reserved go back to the client's balance. Nothing is left for
		// a later reconcile to do it once the item is gone.
		$done = WorkLedger::release_all( $item, $actor );

		$wpdb->delete( Schema::dependencies_table(), array( 'item_id' => $id ), array( '%s' ) );
		$wpdb->delete( Schema::dependencies_table(), array( 'depends_on_id' => $id ), array( '%s' ) );
		$wpdb->delete( Schema::work_events_table(), array( 'item_id' => $id ), array( '%s' ) );
		$wpdb->delete( Schema::gate_records_table(), array( 'item_id' => $id ), array( '%s' ) );
		$wpdb->delete( Schema::comments_table(), array( 'item_id' => $id ), array( '%s' ) );
		$wpdb->delete( Schema::github_links_table(), array( 'item_id' => $id ), array( '%s' ) );
		$wpdb->delete( Schema::github_jobs_table(), array( 'item_id' => $id ), array( '%s' ) );
		$wpdb->update( Schema::submissions_table(), array( 'converted_item_id' => '' ), array( 'converted_item_id' => $id ), array( '%s' ), array( '%s' ) );

		// The children move last, read again here so one added a moment ago is not
		// left pointing at a parent that no longer exists.
		if ( $done ) {
			foreach ( self::children( $id ) as $child ) {
				$moved = $wpdb->update(
					$table,
					array(
						'parent_id'      => (string) $item['parent_id'],
						'review_of'      => '',
						'updated_at'     => bwx_forge_now(),
						'record_version' => (int) $child['record_version'] + 1,
					),
					array( 'id' => (string) $child['id'] ),
					array( '%s', '%s', '%s', '%d' ),
					array( '%s' )
				);

				$done = false !== $moved && Events::append(
					array(
						'item_id'        => (string) $child['id'],
						'client_site_id' => (string) $child['client_site_id'],
						'action'         => Events::EDITED,
						'from_stage'     => (string) $child['stage'],
						'to_stage'       => (string) $child['stage'],
						'cycle'          => (int) $child['cycle'],
						'attempt'        => (int) $child['review_attempt'],
						'actor'          => $actor,
						'field'          => 'parent_id',
						'previous_value' => $id,
						'new_value'      => (string) $item['parent_id'],
						'reason'         => __( 'The project or release it sat under was deleted.', 'blueworx-forge' ),
					)
				);

				if ( ! $done ) {
					break;
				}
			}
		}

		$removed = $done && false !== $wpdb->delete( $table, array( 'id' => $id ), array( '%s' ) );

		if ( $removed ) {
			$wpdb->query( 'COMMIT' );
		} else {
			$wpdb->query( 'ROLLBACK' );
		}
		// phpcs:enable

		return $removed;
	}

	/**
	 * Removes an item and everything under it, for good.
	 *
	 * Administrators only, and the route is the only caller. Comments, history,
	 * gate records and dependencies go with each item; a request that was
	 * converted into it is left in place with the link cleared, so the request
	 * itself is still on record. The hour ledger and the notification register
	 * are untouched.
	 *
	 * @param string $id The item.
	 * @return int How many items were removed, 0 when there was no such item.
	 */
	public static function delete( string $id ): int {
		global $wpdb;

		$item = self::get( $id );

		if ( null === $item ) {
			return 0;
		}

		$table = Schema::work_items_table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name cannot be a placeholder.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, parent_id FROM {$table} WHERE client_site_id = %s", (string) $item['client_site_id'] ), ARRAY_A );

		$removed = 0;

		foreach ( self::delete_order( is_array( $rows ) ? $rows : array(), $id ) as $doomed ) {
			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own tables; there is no core API for them.
			$wpdb->delete( Schema::dependencies_table(), array( 'item_id' => $doomed ), array( '%s' ) );
			$wpdb->delete( Schema::dependencies_table(), array( 'depends_on_id' => $doomed ), array( '%s' ) );
			$wpdb->delete( Schema::work_events_table(), array( 'item_id' => $doomed ), array( '%s' ) );
			$wpdb->delete( Schema::gate_records_table(), array( 'item_id' => $doomed ), array( '%s' ) );
			$wpdb->delete( Schema::comments_table(), array( 'item_id' => $doomed ), array( '%s' ) );
			// #680. Its GitHub issue is no longer anyone's, and nothing is left to send for it (#681).
			$wpdb->delete( Schema::github_links_table(), array( 'item_id' => $doomed ), array( '%s' ) );
			$wpdb->delete( Schema::github_jobs_table(), array( 'item_id' => $doomed ), array( '%s' ) );
			$wpdb->update( Schema::submissions_table(), array( 'converted_item_id' => '' ), array( 'converted_item_id' => $doomed ), array( '%s' ), array( '%s' ) );

			if ( false !== $wpdb->delete( $table, array( 'id' => $doomed ), array( '%s' ) ) ) {
				++$removed;
			}
			// phpcs:enable
		}

		return $removed;
	}
}
