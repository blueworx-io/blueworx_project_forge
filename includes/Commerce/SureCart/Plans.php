<?php
/**
 * Turning what SureCart did to a subscription into a client's hours.
 *
 * @package Blueworx\Forge
 */

declare( strict_types = 1 );

namespace Blueworx\Forge\Commerce\SureCart;

use Blueworx\Forge\Commerce\Assignments;
use Blueworx\Forge\Commerce\Packages;
use Blueworx\Forge\Commerce\PlanMoves;
use Blueworx\Forge\Commerce\Support;
use Blueworx\Forge\Commerce\Terms;
use Blueworx\Forge\Tenancy\Clients;
use Blueworx\Forge\Tenancy\ClientSites;

/**
 * #687. A client moves between support plans in SureCart, using its Upgrade
 * groups, and Forge follows: each package is linked to the SureCart price it is
 * sold as, and each support period to the subscription paying for it.
 *
 * Each pass compares what SureCart says now with what Forge has, and acts on
 * the difference, so a change is applied once and when SureCart applied it
 * (the effective date comes from SureCart, not from when Forge noticed). There
 * is nothing to approve.
 *
 * - A subscription on a different package from the period running is an
 *   upgrade or downgrade: {@see PlanMoves::move()}.
 * - An active subscription whose term has run out is a renewal.
 * - A subscription SureCart has ended is a cancellation, held back if the
 *   six-month minimum term has not passed.
 * - A new active subscription for a package, whose customer is a client with
 *   one site and no support, starts that site on it.
 */
final class Plans {

	/**
	 * The SureCart statuses that mean the subscription is over.
	 *
	 * @var array<int, string>
	 */
	private const ENDED = array( 'canceled', 'completed' );

	/**
	 * Acts on a store's subscriptions.
	 *
	 * @param array<string, mixed>             $connection The connection.
	 * @param array<int, array<string, mixed>> $active     Its active subscriptions, normalised.
	 * @param string                           $token      The store's API token.
	 * @return string What went wrong reading the ended subscriptions, or '' when nothing did. The
	 *                active ones are acted on either way.
	 */
	public static function apply( array $connection, array $active, string $token ): string {
		$actor = self::actor( $connection );

		if ( $actor <= 0 ) {
			return '';
		}

		// Every package, retired ones too: a subscriber's exact price must match
		// the package it was sold as even after that is off the shelf. Whether
		// one may be sold or moved to is decided where it is used.
		$packages = Packages::all();
		$mapped   = array_filter(
			$packages,
			static fn( array $one ): bool => '' !== (string) $one['surecart_price_id'] || '' !== (string) $one['surecart_product_id']
		);

		// Nothing is linked to SureCart, either way round, so nothing to follow.
		// A cancellation needs no mapping, so existing links are still followed.
		if ( array() === $mapped && ! Assignments::has_links() ) {
			return '';
		}

		$ended   = array();
		$problem = '';

		if ( Assignments::has_links() ) {
			$answer = Client::subscriptions( $token, self::ENDED );

			if ( is_wp_error( $answer ) ) {
				$problem = $answer->get_error_message();
			}

			foreach ( is_array( $answer ) ? $answer : array() as $subscription ) {
				$row = Sync::normalise( (array) $subscription );

				if ( '' !== $row['id'] && in_array( $row['status'], self::ENDED, true ) ) {
					$ended[] = $row;
				}
			}
		}

		foreach ( array_merge( $active, $ended ) as $row ) {
			self::follow( $connection, $row, $packages, $actor );
		}

		return $problem;
	}

	/**
	 * Acts on one subscription.
	 *
	 * @param array<string, mixed>             $connection The connection.
	 * @param array<string, mixed>             $row        The subscription, normalised.
	 * @param array<int, array<string, mixed>> $packages   The catalogue.
	 * @param int                              $actor      Who it is done for.
	 */
	private static function follow( array $connection, array $row, array $packages, int $actor ): void {
		$ref    = Sync::ref( (string) $connection['id'], (string) $row['id'] );
		$latest = Assignments::latest_for_ref( $ref );
		$today  = gmdate( 'Y-m-d', bwx_forge_now() );
		$active = 'active' === (string) $row['status'];
		$sold   = self::package_for( $packages, (string) $row['price_id'], (string) $row['product_id'] );

		// A retired package is not sold or moved to; clients already on it
		// carry on, and a price that is theirs does not fall to another package.
		if ( null !== $sold && Terms::ACTIVE !== (string) $sold['status'] ) {
			$sold = null;
		}

		if ( null === $latest ) {
			if ( $active && null !== $sold ) {
				self::start( $row, $sold, $ref, $actor );
			}

			return;
		}

		$periods = Assignments::for_site( (string) $latest['client_site_id'] );
		$last    = end( $periods );

		// A subscription the site has since been moved off — linked to another,
		// or unlinked — no longer speaks for it. The site's link is the running
		// period's, so a package scheduled for later does not hide it.
		if ( false === $last || Assignments::link_of( $periods ) !== $ref ) {
			return;
		}

		if ( ! $active ) {
			self::ended( $periods, $row, $ref, $actor, $today );

			return;
		}

		$running = Support::period_on( $periods, $today );

		if ( array() === $running ) {
			// Its term ran out. It renewed only if SureCart has billed a new
			// period since — an active subscription alone is not that.
			if ( '' === (string) $last['ended_because'] && PlanMoves::cover_ends( $last ) < $today ) {
				self::renew( $last, $sold, $ref, $actor, $today, (string) $row['period_started_on'] );
			}

			return;
		}

		// By the date, not the stored state: a scheduled period is active once
		// its day has come, and its row is never rewritten.
		if ( null !== $sold && Support::ACTIVE === Support::state_on( $periods, $today ) ) {
			$on = '' !== (string) $row['updated_on'] ? (string) $row['updated_on'] : $today;

			PlanMoves::move( $running, $sold, $on, $actor, $ref );
		}
	}

	/**
	 * Acts on a subscription SureCart has ended, against the period it ended
	 * — which may be one whose term has run out since, if the refresh was late.
	 *
	 * @param array<int, array<string, mixed>> $periods The site's periods.
	 * @param array<string, mixed>             $row     The subscription, normalised.
	 * @param string                           $ref     The subscription's reference.
	 * @param int                              $actor   Who it is done for.
	 * @param string                           $today   YYYY-MM-DD.
	 */
	private static function ended( array $periods, array $row, string $ref, int $actor, string $today ): void {
		$on = '' !== (string) $row['ended_on'] ? (string) $row['ended_on'] : ( '' !== (string) $row['updated_on'] ? (string) $row['updated_on'] : $today );

		if ( $on > $today ) {
			return;
		}

		$affected = Support::period_on( $periods, $on );

		if ( array() !== $affected ) {
			PlanMoves::cancel( $affected, $on, $actor, $ref );
		}
	}

	/**
	 * Renews a site's term, and any it missed, once SureCart has billed into it.
	 *
	 * @param array<string, mixed>      $latest     The period that ended with its term.
	 * @param array<string, mixed>|null $sold       The package SureCart says they are on.
	 * @param string                    $ref        The subscription's reference.
	 * @param int                       $actor      Who it is done for.
	 * @param string                    $today      YYYY-MM-DD.
	 * @param string                    $billed_from YYYY-MM-DD, when SureCart's current billing period began.
	 */
	private static function renew( array $latest, ?array $sold, string $ref, int $actor, string $today, string $billed_from ): void {
		$package = $sold;

		if ( null === $package ) {
			$version = Packages::version( (string) $latest['package_version_id'] );
			$package = null === $version ? null : Packages::get( (string) $version['package_id'] );
		}

		if ( null === $package || '' === $billed_from ) {
			return;
		}

		$tries = 0;

		while ( $tries < PlanMoves::MOST_RENEWALS && PlanMoves::cover_ends( $latest ) < $today ) {
			++$tries;

			$from = gmdate( 'Y-m-d', (int) strtotime( PlanMoves::cover_ends( $latest ) . ' 00:00:00 UTC' ) + DAY_IN_SECONDS );

			// SureCart has not billed into this term yet.
			if ( $billed_from < $from || null === PlanMoves::renew( $latest, $package, $actor, $ref ) ) {
				return;
			}

			$latest = Assignments::latest_for_ref( $ref );

			if ( null === $latest ) {
				return;
			}
		}
	}

	/**
	 * Starts a site on a package for a new subscription, when the customer is
	 * unmistakably one client with one site that has no support — running,
	 * scheduled or otherwise still to come.
	 *
	 * @param array<string, mixed> $row     The subscription, normalised.
	 * @param array<string, mixed> $package The catalogue package.
	 * @param string               $ref     The subscription's reference.
	 * @param int                  $actor   Who it is done for.
	 */
	private static function start( array $row, array $package, string $ref, int $actor ): void {
		$email = strtolower( trim( (string) $row['customer_email'] ) );

		if ( '' === $email ) {
			return;
		}

		$clients = array_values(
			array_filter(
				Clients::all(),
				static fn( array $client ): bool => strtolower( trim( (string) $client['contact_email'] ) ) === $email
			)
		);

		if ( 1 !== count( $clients ) ) {
			return;
		}

		$sites = ClientSites::for_client( (string) $clients[0]['id'] );

		if ( 1 !== count( $sites ) ) {
			return;
		}

		$today = gmdate( 'Y-m-d', bwx_forge_now() );
		$from  = '' !== (string) $row['started_on'] ? min( (string) $row['started_on'], $today ) : $today;

		foreach ( Assignments::for_site( (string) $sites[0]['id'] ) as $period ) {
			// Cover recorded from the day this would start, or after it — running,
			// scheduled, or a period that has since lapsed — is cover this would
			// start on top of, and grant the same days twice.
			if ( '' === (string) $period['ends_on'] || (string) $period['ends_on'] >= $from ) {
				return;
			}
		}

		PlanMoves::start( $sites[0], $package, $from, $actor, $ref );
	}

	/**
	 * The package a SureCart price or product is sold as. The price wins where
	 * a package names one.
	 *
	 * @param array<int, array<string, mixed>> $packages   The catalogue.
	 * @param string                           $price_id   SureCart's price id.
	 * @param string                           $product_id SureCart's product id.
	 * @return array<string, mixed>|null
	 */
	public static function package_for( array $packages, string $price_id, string $product_id ): ?array {
		$by_product = null;

		foreach ( $packages as $package ) {
			if ( '' !== $price_id && (string) $package['surecart_price_id'] === $price_id ) {
				return $package;
			}

			// By product only where the package names no price; one on the shelf
			// before one that is retired.
			if ( '' === (string) $package['surecart_price_id'] && '' !== $product_id && (string) $package['surecart_product_id'] === $product_id
				&& ( null === $by_product || ( Terms::ACTIVE !== (string) $by_product['status'] && Terms::ACTIVE === (string) $package['status'] ) ) ) {
				$by_product = $package;
			}
		}

		return $by_product;
	}

	/**
	 * The person the ledger names for what the sync does: whoever connected
	 * the store, or the first administrator when that account is gone.
	 *
	 * @param array<string, mixed> $connection The connection.
	 * @return int
	 */
	private static function actor( array $connection ): int {
		$by = (int) ( $connection['created_by'] ?? 0 );

		if ( $by > 0 && false !== get_userdata( $by ) ) {
			return $by;
		}

		$ids = get_users(
			array(
				'role'    => 'administrator',
				'number'  => 1,
				'fields'  => 'ID',
				'orderby' => 'ID',
				'order'   => 'ASC',
			)
		);

		return (int) ( $ids[0] ?? 0 );
	}
}
