<?php
/**
 * Gathering what the day's list is worked out from.
 *
 * @package Blueworx\Forge
 */

declare( strict_types = 1 );

namespace Blueworx\Forge\Standup;

use Blueworx\Forge\Capacity\Impact;
use Blueworx\Forge\Capacity\Position;
use Blueworx\Forge\Cloudways\Status as Servers;
use Blueworx\Forge\Commerce\WorkLedger;
use Blueworx\Forge\Notifications\Register;
use Blueworx\Forge\Onboarding\Steps;
use Blueworx\Forge\Tenancy\Clients;
use Blueworx\Forge\Tenancy\ClientSites;
use Blueworx\Forge\Tenancy\Reach;
use Blueworx\Forge\Tenancy\Sync;
use Blueworx\Forge\Tenancy\Users;
use Blueworx\Forge\Work\GateRecords;
use Blueworx\Forge\Work\Items;
use Blueworx\Forge\Work\ListMemo;
use Blueworx\Forge\Work\Stages;
use Blueworx\Forge\Work\Submissions;
use Blueworx\Forge\Work\Transition;
use Blueworx\Forge\Work\Transitions;

/**
 * #169. The reading half: {@see Rules} decides, this fetches.
 *
 * The split is the point of both files. Rules is pure and can be argued with in
 * a test; this knows about tables and knows nothing about what any of it means.
 * When the two are one class, "why is this on my list" can only be answered by
 * running it against a real database.
 *
 * **Reach is applied before anything else and on its own.** Standup spans
 * clients by design — that is what a daily list is — so the scoping is the only
 * thing standing between one person's board and every client's work. It filters
 * the records first, and the rules run over what survived; never one combined
 * pass where a mistake in a rule could widen what is visible rather than narrow
 * it. The same order the request queue uses, for the same reason.
 *
 * **This is not cheap, and that is known rather than overlooked.** Working out
 * whether a piece of work is stuck at a gate means asking the workflow engine.
 * The gate records it reads are fetched for every item at once and handed to
 * it (#388); what else a gate asks about is still looked up per item. The
 * alternative was a second, cheaper implementation of the gates inside the
 * standup rules, which is exactly the disagreement this product keeps refusing
 * to create: a board saying an item is ready while the transition route refuses
 * it. A board drawn a few times a day can afford the queries; #183 is where the
 * count gets looked at properly.
 */
final class Board {

	/**
	 * The day's list for whoever is asking.
	 *
	 * @param array<string, mixed> $reach The caller's reach.
	 * @param string               $today   YYYY-MM-DD, the real day.
	 * @param string|null          $read_on YYYY-MM-DD the list is read for (#572); null for today.
	 * @param string|null          $through Last day a look-ahead covers; null for just that day.
	 * @return array<int, array<string, mixed>>
	 */
	public static function for_reach( array $reach, string $today, ?string $read_on = null, ?string $through = null ): array {
		if ( Reach::is_nothing( $reach ) ) {
			return array();
		}

		return Rules::evaluate( self::state( $reach, $today ), $read_on ?? $today, $through );
	}

	/**
	 * Everything the rules are worked out from.
	 *
	 * @param array<string, mixed> $reach The caller's reach.
	 * @param string               $today YYYY-MM-DD.
	 * @return array<string, mixed>
	 */
	public static function state( array $reach, string $today ): array {
		$sites    = Reach::keep_sites( $reach, ClientSites::all( 'active' ), 'id' );
		$site_ids = array_column( $sites, 'id' );

		return array(
			'items'            => self::items( $sites ),
			'submissions'      => Reach::keep_sites( $reach, Submissions::waiting() ),
			'onboarding_steps' => self::steps( $site_ids ),
			'capacity'         => self::capacity( $today ),
			'interventions'    => array_merge(
				self::interventions( $reach, $site_ids ),
				// #621. A server down is the studio's to deal with, and only
				// those who may see the Servers page are told: administrators.
				current_user_can( 'manage_options' ) ? Servers::problems() : array()
			),
		);
	}

	/**
	 * The open work on those sites, each carrying what is holding it up.
	 *
	 * Released work is left out here rather than filtered by the rules. It is
	 * the bulk of a mature site's records and none of it can ever match, so
	 * fetching it to discard it would be the whole cost of the board for
	 * nothing.
	 *
	 * @param array<int, array<string, mixed>> $sites Sites in reach.
	 * @return array<int, array<string, mixed>>
	 */
	private static function items( array $sites ): array {
		// Every site's work in one read, and every open item's gate records in
		// one more (2026-09-26, #388), rather than a query per site and another
		// per item — which on a studio with a few hundred clients was a
		// thousand queries a load, and enough to take a modest host's database
		// down.
		$by_site = Items::for_sites( array_column( $sites, 'id' ) );
		$open    = array();

		foreach ( $sites as $site ) {
			foreach ( $by_site[ (string) $site['id'] ] ?? array() as $item ) {
				if ( Stages::RELEASED !== (string) $item['stage'] ) {
					$open[] = $item;
				}
			}
		}

		$records = GateRecords::for_items( array_column( $open, 'id' ) );
		$items   = array();

		// #712. The cards checked below, whose evidence and open questions are
		// read in one go and for these cards only.
		ListMemo::cover( array_column( $open, 'id' ) );

		// #730. And the days they are weighed for capacity over, so everybody's
		// commitments and hours behind all of them are read once, and which of
		// them check support hours, so their ledger entries are read together.
		Impact::announce( $open );
		WorkLedger::announce( $open );

		foreach ( $open as $item ) {
			$item['unmet'] = self::unmet( $item, $records[ (string) $item['id'] ] ?? array() );

			$items[] = $item;
		}

		return $items;
	}

	/**
	 * What is standing between one item and its next step.
	 *
	 * Only where there is exactly one way forward. Work that could go two ways
	 * is not stuck — somebody has a choice to make, which is a different thing
	 * from a requirement nobody has met, and putting it on the list as though
	 * it were the same would fill the board with decisions rather than tasks.
	 *
	 * @param array<string, mixed>             $item    The item.
	 * @param array<int, array<string, mixed>> $records Every gate record on it, oldest first.
	 * @return array<int, array<string, mixed>>
	 */
	private static function unmet( array $item, array $records ): array {
		$next = Transitions::next_from( (string) $item['stage'], (string) $item['work_type'], Transitions::designed( $item ) );

		if ( 1 !== count( $next ) ) {
			return array();
		}

		return Transition::readiness( $item, (string) $next[0], array(), '', GateRecords::current_among( $item, $records ) )['unmet'];
	}

	/**
	 * The onboarding steps on those sites.
	 *
	 * @param array<int, string> $site_ids Sites in reach.
	 * @return array<int, array<string, mixed>>
	 */
	private static function steps( array $site_ids ): array {
		$steps = array();

		foreach ( Steps::for_sites( $site_ids ) as $of_site ) {
			foreach ( $of_site as $step ) {
				$steps[] = $step;
			}
		}

		return $steps;
	}

	/**
	 * Who is over their hours on any day in the next seven (#508).
	 *
	 * Seven days only. Somebody over-committed next month is a planning problem
	 * and belongs on the capacity screen; a daily list is about this week.
	 *
	 * Read over the capacity grid's own default fortnight and checked day by
	 * day, so each day reads exactly as its cell on that screen. Reading only
	 * the days checked would pile a long task's hours onto those few days.
	 *
	 * Not scoped by reach, and it is worth saying why: capacity is counted
	 * across every client by definition (#138), and a person committed on one
	 * client must not look free on another. The answer names the studio's own
	 * people and no client, so there is nothing here to leak.
	 *
	 * @param string $today YYYY-MM-DD.
	 * @return array<int, array<string, mixed>>
	 */
	private static function capacity( string $today ): array {
		$start  = new \DateTimeImmutable( $today );
		$to     = $start->modify( '+13 days' )->format( 'Y-m-d' );
		$until  = $start->modify( '+6 days' )->format( 'Y-m-d' );
		$people = Users::all( 'active' );

		$by_person = Position::over_days( array_column( $people, 'id' ), $today, $to, $until );
		$over      = array();

		foreach ( $people as $person ) {
			$id   = (string) $person['id'];
			$days = $by_person[ $id ] ?? array();

			if ( array() === $days ) {
				continue;
			}

			$over[] = array(
				'user_id'      => $id,
				'display_name' => (string) $person['display_name'],
				'band'         => Position::OVER,
				'from'         => $today,
				'days'         => $days,
			);
		}

		return $over;
	}

	/**
	 * What the product tried to do and could not.
	 *
	 * Two kinds, and both are things nobody would otherwise find out about: an
	 * email that failed on its way to a client, and a client site that has
	 * stopped talking to us. Each is invisible by nature — the failure is that
	 * nothing happened — so a list of what needs attention is exactly where
	 * they belong.
	 *
	 * The sites come from {@see Sync::all()} rather than from a check of
	 * their own (#177). There is one definition of a connection being in
	 * trouble, held in one place, and the daily list and the sync screen both
	 * read it — a board saying a site is fine while the screen next door says it
	 * has been silent for a week is the disagreement this product keeps refusing
	 * to create.
	 *
	 * @param array<string, mixed> $reach    The caller's reach.
	 * @param array<int, string>   $site_ids Sites in reach.
	 * @return array<int, array<string, mixed>>
	 */
	private static function interventions( array $reach, array $site_ids ): array {
		$problems = array();

		foreach ( Register::failed_for_sites( $site_ids ) as $event ) {
			$problems[] = array(
				'id'             => (string) $event['id'],
				'subject_type'   => 'notification',
				'about'          => (string) $event['subject_id'],
				// Which client's email it was, so the Client picker can narrow to it (#402).
				'client_site_id' => (string) ( $event['client_site_id'] ?? '' ),
				'kind'           => (string) $event['event_kind'],

				/*
				 * What the mailer complained about (#174). Carried onto the card
				 * because "an email failed" is not something anybody can act on
				 * and "SMTP connect() failed" is, and the person reading this
				 * list is the person who has to act on it.
				 */
				'detail'         => (string) $event['last_detail'],
				'attempts'       => (int) $event['attempts'],
				'since'          => (int) $event['settled_at'],
			);
		}

		foreach ( Sync::queue( Reach::keep_sites( $reach, Sync::all() ) ) as $site ) {
			$problems[] = array(
				'id'           => (string) $site['id'],
				'subject_type' => 'client_site',
				'about'        => (string) $site['client_site_id'],
				// The site by name, so the card never heads itself with an id (2026-09-27).
				'title'        => self::site_name( (string) $site['client_site_id'] ),

				/*
				 * The worst thing wrong with it, and the rest listed under it.
				 * A card has one heading and a site can be broken, silent and
				 * behind at once; naming only the first would send somebody to
				 * fix the smaller half of it, and naming all three in the
				 * heading would make the card unreadable.
				 */
				'kind'         => (string) ( $site['reasons'][0] ?? '' ),
				'detail'       => Sync::label( (string) ( $site['reasons'][0] ?? '' ) ),
				'reasons'      => (array) $site['reasons'],
				'waiting'      => (int) $site['waiting'],
				'since'        => (int) $site['last_seen_at'],
			);
		}

		return $problems;
	}

	/**
	 * A client site as a person reads it: the client, then the site where the
	 * two differ.
	 *
	 * @param string $site_id The client site's id.
	 * @return string Empty when the site is gone.
	 */
	private static function site_name( string $site_id ): string {
		$site = ClientSites::get( $site_id );

		if ( null === $site ) {
			return '';
		}

		$client = Clients::get( (string) $site['client_id'] );
		$name   = (string) ( $site['name'] ?? '' );
		$owner  = null === $client ? '' : (string) $client['display_name'];

		if ( '' === $owner || $owner === $name ) {
			return '' === $name ? $owner : $name;
		}

		return '' === $name ? $owner : $owner . ' · ' . $name;
	}
}
