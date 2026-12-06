<?php
/**
 * Putting a work item's hours into the ledger, and keeping them there.
 *
 * @package Blueworx\Forge
 */

declare( strict_types = 1 );

namespace Blueworx\Forge\Commerce;

use Blueworx\Forge\Work\ListMemo;
use Blueworx\Forge\Work\Transition;

/**
 * #149, COMM-3. The writing half of {@see WorkHours}, and the only thing that
 * puts a work item's hours into the ledger.
 *
 * It does one thing: read what the ledger holds for an item, ask WorkHours what
 * it ought to hold, and append the difference. Every rule is in the pure class;
 * what is here is the read, the write, and the answer to whether the write
 * happened.
 *
 * **It is called on every move, not on the moves that sound commercial.** That
 * only works because it is idempotent: an item whose ledger already agrees with
 * it produces no entries at all, so calling it from Work\Transition's single
 * commit point costs one indexed read on a move that changes nothing. The
 * alternative — calling it from the three or four places somebody identifies as
 * hour-related — is how the fifth place gets missed.
 *
 * **A refused entry is a refused move.** #149 asks that the ledger and the item
 * never disagree, and the only way to keep that promise when the ledger says no
 * is for the move to not have happened either. So this reports failure and its
 * caller rolls back, rather than leaving the stage changed and the hours short.
 */
final class WorkLedger {

	/**
	 * Brings an item's ledger position into line with where the item stands.
	 *
	 * @param array<string, mixed> $item  The item, as it now stands.
	 * @param int                  $actor Who made the change that caused this.
	 * @return bool False when an entry was refused, and nothing may be kept.
	 */
	public static function reconcile( array $item, int $actor ): bool {
		$id   = (string) ( $item['id'] ?? '' );
		$site = (string) ( $item['client_site_id'] ?? '' );

		if ( '' === $id || '' === $site ) {
			return false;
		}

		foreach ( WorkHours::plan( $item, self::entries( $id ) ) as $entry ) {
			$written = Ledger::append(
				array(
					'client_site_id' => $site,
					'event_type'     => (string) $entry['event_type'],
					'hours'          => (float) $entry['hours'],
					'source_type'    => WorkHours::SOURCE,
					'source_id'      => $id,
					'actor'          => $actor,
				)
			);

			if ( null === $written ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Gives back spent hours an edit took off charged work (#641).
	 *
	 * @param array<string, mixed> $before The item before the edit.
	 * @param array<string, mixed> $after  The item after it.
	 * @param int                  $actor  Who made the edit.
	 * @return bool False when the ledger refused the entry.
	 */
	public static function refund( array $before, array $after, int $actor ): bool {
		$id   = (string) ( $after['id'] ?? '' );
		$back = WorkHours::refund( $before, $after, self::entries( $id ) );

		if ( $back <= 0 ) {
			return true;
		}

		return null !== Ledger::append(
			array(
				'client_site_id' => (string) ( $after['client_site_id'] ?? '' ),
				'event_type'     => Entries::ADJUSTMENT,
				'hours'          => $back,
				'source_type'    => WorkHours::SOURCE,
				'source_id'      => $id,
				'actor'          => $actor,
				'reason'         => sprintf(
					/* translators: 1: hours before, 2: hours after. */
					__( 'Hours lowered from %1$s to %2$s after they were charged.', 'blueworx-forge' ),
					WorkHours::planned( $before ),
					WorkHours::planned( $after )
				),
			)
		);
	}

	/**
	 * Gives back every hour an item is still holding, because it is going away (#590).
	 *
	 * Usage stays: that time was worked. Nothing is written when nothing is held.
	 *
	 * @param array<string, mixed> $item  The item, as it stands.
	 * @param int                  $actor Who is removing it.
	 * @return bool False when the ledger refused the entry.
	 */
	public static function release_all( array $item, int $actor ): bool {
		$id   = (string) ( $item['id'] ?? '' );
		$held = (float) self::position( $id )['reserved'];

		if ( $held <= 0 ) {
			return true;
		}

		return null !== Ledger::append(
			array(
				'client_site_id' => (string) ( $item['client_site_id'] ?? '' ),
				'event_type'     => Entries::WORK_RELEASE,
				'hours'          => $held,
				'source_type'    => WorkHours::SOURCE,
				'source_id'      => $id,
				'actor'          => $actor,
			)
		);
	}

	/**
	 * What the ledger holds against one item.
	 *
	 * @param string $item_id The item.
	 * @return array{reserved: float, used: float}
	 */
	private static function position( string $item_id ): array {
		return WorkHours::position( self::entries( $item_id ) );
	}

	/**
	 * The support-hours answer for one item, for the gate at Up Next (#150).
	 *
	 * The three readings {@see HoursGate} needs and cannot take for itself: what
	 * the site is entitled to today, what it has left, and what this item is
	 * already holding of that.
	 *
	 * @param array<string, mixed> $item The work, as read.
	 * @return array<string, mixed>
	 */
	public static function gate( array $item ): array {
		// Work that costs nothing has its answer already, and the three reads
		// below are per item on a screen that draws many of them.
		if ( ! HoursGate::chargeable( $item ) ) {
			return HoursGate::free();
		}

		$site     = (string) ( $item['client_site_id'] ?? '' );
		$position = self::position( (string) ( $item['id'] ?? '' ) );
		$today    = gmdate( 'Y-m-d' );

		// #702. The site's package and balance, once per list rather than per card.
		return HoursGate::assess(
			$item,
			ListMemo::remember( "entitlement|{$site}|{$today}", static fn() => Assignments::entitlement_on( $site, $today ) ),
			ListMemo::remember( "balance|{$site}", static fn() => Ledger::balance( $site ) ),
			(float) $position['reserved'],
			(float) $position['used']
		);
	}

	/**
	 * One item's ledger entries.
	 *
	 * @param string $item_id The item.
	 * @return array<int, array<string, mixed>>
	 */
	private static function entries( string $item_id ): array {
		// #730. On a list, the cards whose next move checks support hours have
		// their entries read together, not one card at a time.
		if ( ListMemo::is_charged( $item_id ) ) {
			$charged = ListMemo::charged();
			$among   = ListMemo::remember( 'ledger|' . count( $charged ), static fn(): array => Ledger::for_sources( WorkHours::SOURCE, $charged ) );

			return $among[ $item_id ] ?? array();
		}

		return Ledger::for_source( WorkHours::SOURCE, $item_id );
	}

	/**
	 * Says which of a list's cards will check support hours on their next move
	 * (#730), so their ledger entries are read in one go, and nobody else's.
	 * Does nothing when no list is being drawn.
	 *
	 * @param array<int, array<string, mixed>> $items The list's items.
	 */
	public static function announce( array $items ): void {
		if ( ! ListMemo::is_on() ) {
			return;
		}

		$ids = array();

		foreach ( $items as $item ) {
			if ( empty( $item['archived'] ) && HoursGate::chargeable( $item ) && Transition::next_asks( $item, 'support_hours' ) ) {
				$ids[] = (string) ( $item['id'] ?? '' );
			}
		}

		ListMemo::charge( $ids );
	}
}
