<?php
/**
 * What Forge makes of a SureCart subscription.
 *
 * @package Blueworx\Forge
 */

declare( strict_types = 1 );

use Blueworx\Forge\Commerce\SureCart\Subscriptions;
use Blueworx\Forge\Commerce\SureCart\Sync;
use PHPUnit\Framework\TestCase;

final class SureCartSyncTest extends TestCase {

	private function fixture(): array {
		return (array) json_decode( (string) file_get_contents( __DIR__ . '/fixtures/surecart-subscriptions.json' ), true );
	}

	public function test_a_subscription_is_read_into_the_shape_forge_keeps(): void {
		$row = Sync::normalise( $this->fixture()['data'][0] );

		self::assertSame( 'sub_01', $row['id'] );
		self::assertSame( 'active', $row['status'] );
		self::assertSame( 'Acme Ltd', $row['customer_name'] );
		self::assertSame( 'billing@acme.test', $row['customer_email'] );
		self::assertSame( 'Care Plan', $row['product_name'] );
		self::assertSame( 12000, $row['amount'] );
		self::assertSame( 'GBP', $row['currency'] );
		self::assertSame( 'monthly', $row['interval'] );
		self::assertSame( '2026-09-15', $row['renews_on'] );
	}

	public function test_a_customer_with_only_first_and_last_names_is_named(): void {
		$row = Sync::normalise( $this->fixture()['data'][1] );

		self::assertSame( 'Jo Bloggs', $row['customer_name'] );
		self::assertSame( 'yearly', $row['interval'] );
		self::assertSame( 'USD', $row['currency'] );
	}

	public function test_an_odd_interval_is_spelled_out(): void {
		$row = Sync::normalise( $this->fixture()['data'][2] );

		self::assertSame( 'every 3 months', $row['interval'] );
		self::assertSame( 'canceled', $row['status'] );
	}

	public function test_missing_fields_become_nothing_rather_than_errors(): void {
		$row = Sync::normalise( array( 'id' => 'sub_x' ) );

		self::assertSame( 'sub_x', $row['id'] );
		self::assertSame( '', $row['customer_name'] );
		self::assertSame( 0, $row['amount'] );
		self::assertSame( '', $row['renews_on'] );
	}

	public function test_the_reminder_title_names_the_customer_and_the_money(): void {
		self::assertSame( 'Subscription Renewal: Acme Ltd - (£120.00)', Sync::title( 'Acme Ltd', 12000, 'GBP' ) );
		self::assertSame( 'Subscription Renewal: Jo Bloggs - ($499.00)', Sync::title( 'Jo Bloggs', 49900, 'USD' ) );
		self::assertSame( 'Subscription Renewal: Gone Co - (€10.00)', Sync::title( 'Gone Co', 1000, 'EUR' ) );
		self::assertSame( 'Subscription Renewal: Someone - (CHF 5.50)', Sync::title( 'Someone', 550, 'CHF' ) );
		self::assertSame( 'Subscription Renewal: Nobody - (£0.00)', Sync::title( '', 0, 'GBP' ) );
	}

	public function test_the_reminder_title_carries_the_subscriptions_name_when_it_has_one(): void {
		self::assertSame( 'Subscription Renewal: Acme Ltd - comsquash.club - (£120.00)', Sync::title( 'Acme Ltd', 12000, 'GBP', 'comsquash.club' ) );
		self::assertSame( 'Subscription Renewal: Acme Ltd - (£120.00)', Sync::title( 'Acme Ltd', 12000, 'GBP', '  ' ) );
	}

	public function test_a_long_name_gives_way_so_the_title_still_fits_and_keeps_the_amount(): void {
		$title = Sync::title( 'Acme Ltd', 12000, 'GBP', str_repeat( 'é', 400 ) . '.example.com' );

		self::assertSame( 191, mb_strlen( $title ) );
		self::assertStringStartsWith( 'Subscription Renewal: Acme Ltd - éé', $title );
		self::assertStringEndsWith( '… - (£120.00)', $title );

		// A customer so long there is no room for any name keeps the plain title.
		$customer = str_repeat( 'a', 180 );
		self::assertSame( Sync::title( $customer, 12000, 'GBP' ), Sync::title( $customer, 12000, 'GBP', 'comsquash.club' ) );
	}

	public function test_a_very_long_customer_name_gives_way_so_the_reminder_is_still_made(): void {
		$title = Sync::title( str_repeat( 'é', 400 ), 12000, 'GBP', 'comsquash.club' );

		self::assertSame( 191, mb_strlen( $title ) );
		self::assertStringStartsWith( 'Subscription Renewal: é', $title );
		self::assertStringEndsWith( '… - (£120.00)', $title );
	}

	public function test_a_subscription_is_named_by_whoever_answers_the_filter(): void {
		$GLOBALS['bwx_forge_test_filters']['blueworx_subscription_name'] = static fn ( string $name, string $id ): string => 'sub_01' === $id ? ' comsquash.club ' : $name;

		try {
			self::assertSame( 'comsquash.club', Subscriptions::name_for( 'sub_01' ) );
			self::assertSame( '', Subscriptions::name_for( 'sub_02' ) );
			self::assertSame( '', Subscriptions::name_for( '' ) );
		} finally {
			unset( $GLOBALS['bwx_forge_test_filters']['blueworx_subscription_name'] );
		}
	}

	public function test_a_name_reads_as_plain_words_on_one_line(): void {
		$GLOBALS['bwx_forge_test_filters']['blueworx_subscription_name'] = static fn (): string => "Smith &amp; Sons\r\nemail  account";

		try {
			self::assertSame( 'Smith & Sons email account', Subscriptions::name_for( 'sub_01' ) );
		} finally {
			unset( $GLOBALS['bwx_forge_test_filters']['blueworx_subscription_name'] );
		}
	}

	public function test_with_nobody_answering_a_subscription_has_no_name(): void {
		self::assertSame( '', Subscriptions::name_for( 'sub_01' ) );

		$GLOBALS['bwx_forge_test_filters']['blueworx_subscription_name'] = static fn (): array => array( 'not', 'a name' );

		try {
			self::assertSame( '', Subscriptions::name_for( 'sub_01' ) );
		} finally {
			unset( $GLOBALS['bwx_forge_test_filters']['blueworx_subscription_name'] );
		}
	}
}
