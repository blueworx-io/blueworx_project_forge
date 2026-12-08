<?php
/**
 * Reads shared by every card on one list.
 *
 * @package Blueworx\Forge
 */

declare( strict_types = 1 );

namespace Blueworx\Forge\Work;

/**
 * #702. The board, all work and the standup each work out, card by card,
 * whether the work is ready to move — and for work at Up Next and in design
 * that means a capacity check and a support-hours check. Each of those reads
 * the same rows for every card: every booking over the same days, the same
 * site's balance. This keeps each read for the rest of one list request, so
 * forty cards on one site read its balance once rather than forty times.
 *
 * Off unless a list turns it on, and only lists that read and never write do:
 * a move reads, writes and may read again, and must never be handed what it
 * read before it wrote.
 */
final class ListMemo {

	/**
	 * Whether this request is drawing a list.
	 *
	 * @var bool
	 */
	private static $on = false;

	/**
	 * What has been read, by key.
	 *
	 * @var array<string, mixed>
	 */
	private static $kept = array();

	/**
	 * The cards this list checks, by id (#712). A read made for the whole list
	 * is made for these and no others, so one small board does not read the
	 * history of every other site.
	 *
	 * @var array<string, bool>
	 */
	private static $covered = array();

	/**
	 * How many times the covered cards have grown, so a read made for fewer is
	 * never taken for a read made for more.
	 *
	 * @var int
	 */
	private static $revision = 0;

	/**
	 * The stretches of calendar the list's cards are weighed over (#730), each
	 * as [from, to], so one read of everybody's commitments and hours answers
	 * for every card inside it.
	 *
	 * @var array<int, array{0: string, 1: string}>
	 */
	private static $reaches = array();

	/**
	 * The people those cards put in their seats (#730), by id.
	 *
	 * @var array<string, bool>
	 */
	private static $people = array();

	/**
	 * How many cards' own workloads are kept at once (#730). Enough for cards on
	 * the same days, which a list tends to show together.
	 */
	public const RECENT = 8;

	/**
	 * The last few cards' own workloads, oldest first, by key.
	 *
	 * @var array<string, mixed>
	 */
	private static $recent = array();

	/**
	 * The one answer last worked out by {@see self::remember_latest()}, by key.
	 *
	 * @var array<string, mixed>
	 */
	private static $latest = array();

	/**
	 * The cards whose next move checks support hours (#730), by id.
	 *
	 * @var array<string, bool>
	 */
	private static $charged = array();

	/**
	 * Says which of the list's cards will check support hours, so their ledger
	 * entries are read together (#730). Does nothing when no list is being
	 * drawn.
	 *
	 * @param array<int, string> $ids Item ids.
	 */
	public static function charge( array $ids ): void {
		if ( ! self::$on ) {
			return;
		}

		foreach ( $ids as $id ) {
			if ( '' !== (string) $id ) {
				self::$charged[ (string) $id ] = true;
			}
		}
	}

	/**
	 * Whether a card was said to check support hours.
	 *
	 * @param string $id Item id.
	 * @return bool
	 */
	public static function is_charged( string $id ): bool {
		return self::$on && isset( self::$charged[ $id ] );
	}

	/**
	 * The ids of the cards that check support hours.
	 *
	 * @return array<int, string>
	 */
	public static function charged(): array {
		return array_map( 'strval', array_keys( self::$charged ) );
	}

	/**
	 * Starts keeping reads, for the rest of this request.
	 */
	public static function start(): void {
		self::$on       = true;
		self::$kept     = array();
		self::$covered  = array();
		self::$revision = 0;
		self::$reaches  = array();
		self::$people   = array();
		self::$recent   = array();
		self::$latest   = array();
		self::$charged  = array();
	}

	/**
	 * Stops keeping reads and forgets them.
	 */
	public static function stop(): void {
		self::$on       = false;
		self::$kept     = array();
		self::$covered  = array();
		self::$revision = 0;
		self::$reaches  = array();
		self::$people   = array();
		self::$recent   = array();
		self::$latest   = array();
		self::$charged  = array();
	}

	/**
	 * Says over which days, and for which people, the list's cards are weighed
	 * for capacity (#730), so a read of commitments and availability is made
	 * once for a stretch of days rather than once for each card's own days.
	 * Does nothing when no list is being drawn.
	 *
	 * @param array<int, array{0: string, 1: string}> $reaches Stretches of days, each [from, to].
	 * @param array<int, string>                      $people  Person ids.
	 */
	public static function reach( array $reaches, array $people ): void {
		if ( ! self::$on ) {
			return;
		}

		self::$reaches = $reaches;

		foreach ( $people as $person ) {
			self::$people[ (string) $person ] = true;
		}
	}

	/**
	 * The announced stretch of days that holds a window, if there is one.
	 *
	 * @param string $from YYYY-MM-DD, inclusive.
	 * @param string $to   YYYY-MM-DD, inclusive.
	 * @return array{0: string, 1: string}|null
	 */
	public static function reach_of( string $from, string $to ): ?array {
		if ( ! self::$on ) {
			return null;
		}

		foreach ( self::$reaches as $reach ) {
			if ( $reach[0] <= $from && $to <= $reach[1] ) {
				return $reach;
			}
		}

		return null;
	}

	/**
	 * Whether every one of these people was announced with the list's cards.
	 *
	 * @param array<int, string> $ids Person ids.
	 * @return bool
	 */
	public static function knows_people( array $ids ): bool {
		if ( ! self::$on ) {
			return false;
		}

		foreach ( $ids as $id ) {
			if ( ! isset( self::$people[ (string) $id ] ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * The people announced with the list's cards.
	 *
	 * @return array<int, string>
	 */
	public static function people(): array {
		return array_map( 'strval', array_keys( self::$people ) );
	}

	/**
	 * Whether a list is being drawn, so a read may be made for every card at
	 * once instead of one card at a time (#712).
	 *
	 * @return bool
	 */
	public static function is_on(): bool {
		return self::$on;
	}

	/**
	 * Says which cards this list is about to check, so reads made for the whole
	 * list are made for them alone (#712). Does nothing when no list is being
	 * drawn.
	 *
	 * @param array<int, string> $ids Item ids.
	 */
	public static function cover( array $ids ): void {
		if ( ! self::$on ) {
			return;
		}

		$added = false;

		foreach ( $ids as $id ) {
			if ( ! isset( self::$covered[ (string) $id ] ) ) {
				self::$covered[ (string) $id ] = true;
				$added                         = true;
			}
		}

		if ( $added ) {
			++self::$revision;
		}
	}

	/**
	 * Whether a read made for the list's cards answers for this one.
	 *
	 * @param string $id Item id.
	 * @return bool
	 */
	public static function covers( string $id ): bool {
		return self::$on && isset( self::$covered[ $id ] );
	}

	/**
	 * The ids of the cards the list checks.
	 *
	 * @return array<int, string>
	 */
	public static function covered(): array {
		return array_map( 'strval', array_keys( self::$covered ) );
	}

	/**
	 * A key for a read made for the cards covered so far.
	 *
	 * @param string $name What is being read.
	 * @return string
	 */
	public static function key_for_covered( string $name ): string {
		return $name . '|' . self::$revision;
	}

	/**
	 * Something worked out for one card's own days (#730).
	 *
	 * Kept for the whole list when no stretch of days was announced to hold
	 * them. Inside an announced stretch the reads behind it are already shared,
	 * so working it out again costs no query, and only the last few are kept:
	 * keeping every one held the same days once for each card that overlaps
	 * them, which on a long list ran out of memory.
	 *
	 * @param string   $key  What is being worked out, and for what.
	 * @param string   $from YYYY-MM-DD, inclusive.
	 * @param string   $to   YYYY-MM-DD, inclusive.
	 * @param callable $work Works it out.
	 * @return mixed
	 */
	public static function remember_unless_shared( string $key, string $from, string $to, callable $work ) {
		if ( null === self::reach_of( $from, $to ) ) {
			return self::remember( $key, $work );
		}

		if ( array_key_exists( $key, self::$recent ) ) {
			return self::$recent[ $key ];
		}

		$answer = $work();

		self::$recent[ $key ] = $answer;

		if ( count( self::$recent ) > self::RECENT ) {
			array_shift( self::$recent );
		}

		return $answer;
	}

	/**
	 * Something worked out for one window, kept only until a different one is
	 * asked for (#730). Cards on the same days, one after another, share it;
	 * nothing is kept for every window the list has seen.
	 *
	 * @param string   $key  What is being worked out, and for what.
	 * @param callable $work Works it out.
	 * @return mixed
	 */
	public static function remember_latest( string $key, callable $work ) {
		if ( ! self::$on ) {
			return $work();
		}

		if ( ! array_key_exists( $key, self::$latest ) ) {
			// Let the last window go before working the next out, so two are
			// never held at once.
			self::$latest = array();
			$answer       = $work();

			self::$latest = array( $key => $answer );
		}

		return self::$latest[ $key ];
	}

	/**
	 * A read, once per list.
	 *
	 * @param string   $key  What is being read, and for what.
	 * @param callable $read Reads it.
	 * @return mixed
	 */
	public static function remember( string $key, callable $read ) {
		if ( ! self::$on ) {
			return $read();
		}

		if ( ! array_key_exists( $key, self::$kept ) ) {
			self::$kept[ $key ] = $read();
		}

		return self::$kept[ $key ];
	}
}
