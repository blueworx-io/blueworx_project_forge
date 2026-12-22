<?php
/**
 * The six-month minimum term.
 *
 * @package Blueworx\Forge
 */

declare( strict_types = 1 );

use Blueworx\Forge\Commerce\MinimumTerm;
use PHPUnit\Framework\TestCase;

final class MinimumTermTest extends TestCase {

	private function period( string $starts, string $ended = '' ): array {
		return array(
			'starts_on'     => $starts,
			'ended_because' => $ended,
		);
	}

	public function test_cancelling_opens_six_months_after_the_start(): void {
		self::assertSame( '2027-03-04', MinimumTerm::allowed_from( '2026-09-04' ) );
		self::assertSame( '2027-02-28', MinimumTerm::allowed_from( '2026-08-31' ) );
	}

	public function test_a_cancel_before_that_is_blocked_and_on_it_is_not(): void {
		self::assertTrue( MinimumTerm::blocks( '2026-09-04', '2027-03-03' ) );
		self::assertFalse( MinimumTerm::blocks( '2026-09-04', '2027-03-04' ) );
		self::assertFalse( MinimumTerm::blocks( '2026-09-04', '2028-01-01' ) );
	}

	public function test_a_site_with_no_start_is_never_blocked(): void {
		self::assertFalse( MinimumTerm::blocks( '', '2026-09-04' ) );
	}

	public function test_the_start_is_the_original_one_through_changes_and_renewals(): void {
		$periods = array(
			$this->period( '2026-09-04', 'replaced' ),
			$this->period( '2026-12-04', 'renewed' ),
			$this->period( '2027-09-04' ),
		);

		self::assertSame( '2026-09-04', MinimumTerm::started_on( $periods ) );
	}

	public function test_a_suspension_does_not_restart_it(): void {
		$periods = array(
			$this->period( '2026-09-04', 'suspended' ),
			$this->period( '2026-10-04' ),
		);

		self::assertSame( '2026-09-04', MinimumTerm::started_on( $periods ) );
	}

	public function test_coming_back_after_a_cancellation_starts_a_new_minimum_term(): void {
		$periods = array(
			$this->period( '2025-01-10', 'cancelled' ),
			$this->period( '2026-09-04' ),
		);

		self::assertSame( '2026-09-04', MinimumTerm::started_on( $periods ) );
	}

	public function test_the_reason_names_the_date_cancelling_opens(): void {
		self::assertSame(
			'Support has a six-month minimum term from 4 Sep 2026, so it cannot be cancelled before 4 Mar 2027.',
			MinimumTerm::reason( '2026-09-04' )
		);
	}
}
