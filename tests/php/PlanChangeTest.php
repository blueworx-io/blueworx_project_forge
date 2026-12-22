<?php
/**
 * What a change of plan does to a year's hours.
 *
 * @package Blueworx\Forge
 */

declare( strict_types = 1 );

use Blueworx\Forge\Commerce\PlanChange;
use PHPUnit\Framework\TestCase;

final class PlanChangeTest extends TestCase {

	private function growth(): array {
		return array(
			'name'            => 'Growth',
			'hours'           => 140.0,
			'hours_per'       => 'year',
			'price'           => 500,
			'price_per'       => 'month',
			'currency'        => 'GBP',
			'validity_months' => 12,
		);
	}

	private function launch(): array {
		return array(
			'name'            => 'Launch',
			'hours'           => 48.0,
			'hours_per'       => 'year',
			'price'           => 200,
			'price_per'       => 'month',
			'currency'        => 'GBP',
			'validity_months' => 12,
		);
	}

	public function test_a_package_gives_its_hours_a_month(): void {
		self::assertEqualsWithDelta( 11.6667, PlanChange::monthly_hours( $this->growth() ), 0.0001 );
		self::assertSame( 4.0, PlanChange::monthly_hours( $this->launch() ) );
		self::assertSame( 10.0, PlanChange::monthly_hours( array_merge( $this->launch(), array( 'hours' => 10, 'hours_per' => 'month' ) ) ) );
	}

	public function test_whole_months_between_two_dates(): void {
		self::assertSame( 3, PlanChange::months_between( '2026-09-04', '2026-12-04' ) );
		self::assertSame( 2, PlanChange::months_between( '2026-09-04', '2026-12-03' ) );
		self::assertSame( 0, PlanChange::months_between( '2026-12-04', '2026-09-04' ) );
		// The thirty-first plus a month is the end of a short month, not the next one.
		self::assertSame( 1, PlanChange::months_between( '2026-01-31', '2026-02-28' ) );
	}

	public function test_a_part_month_left_counts_as_a_month_on_the_new_plan(): void {
		self::assertSame( 9, PlanChange::months_left( '2026-12-04', '2027-09-03' ) );
		self::assertSame( 9, PlanChange::months_left( '2026-12-05', '2027-09-03' ) );
		self::assertSame( 0, PlanChange::months_left( '2027-09-04', '2027-09-03' ) );
	}

	public function test_hiraste_moving_from_growth_to_launch_works_out_to_71_hours(): void {
		// Started 4 Sep 2026, a year's term, moved on 4 Dec 2026.
		$change = PlanChange::recalculate( 140.0, $this->growth(), $this->launch(), '2026-12-04', '2027-09-03' );

		self::assertSame( 9, $change['months_left'] );
		self::assertSame( -69.0, $change['adjustment'] );
		self::assertSame( 140.0, $change['year_before'] );
		self::assertSame( 71.0, $change['year_after'] );
	}

	public function test_moving_up_adds_hours_for_the_months_left(): void {
		$change = PlanChange::recalculate( 48.0, $this->launch(), $this->growth(), '2026-12-04', '2027-09-03' );

		self::assertSame( 69.0, $change['adjustment'] );
		self::assertSame( 117.0, $change['year_after'] );
	}

	public function test_a_change_in_the_last_month_of_a_term_changes_little(): void {
		$change = PlanChange::recalculate( 140.0, $this->growth(), $this->launch(), '2027-09-03', '2027-09-03' );

		self::assertSame( 1, $change['months_left'] );
		self::assertSame( -7.67, $change['adjustment'] );
	}

	public function test_pro_rata_support_is_worked_out_by_the_day_not_the_month(): void {
		// One day left of a pro-rata grant of 0.5 hours: a thirtieth of a month, not a month.
		$change = PlanChange::recalculate( 0.5, $this->growth(), $this->launch(), '2026-12-04', '2026-12-04', true );

		self::assertEqualsWithDelta( 0.0329, $change['months_left'], 0.0001 );
		self::assertSame( -0.25, $change['adjustment'] );
		self::assertSame( 0.25, $change['year_after'] );
	}

	public function test_the_reason_says_what_happened_in_plain_english(): void {
		$change = PlanChange::recalculate( 140.0, $this->growth(), $this->launch(), '2026-12-04', '2027-09-03' );

		self::assertSame(
			'Moved from Growth to Launch on 4 Dec. Hours adjusted from 140 to 71 for this year.',
			PlanChange::reason( 'Growth', 'Launch', '2026-12-04', $change )
		);
	}

	public function test_a_downgrade_into_a_negative_balance_posts_only_what_leaves_zero(): void {
		// Balance 60 now; the year drops by 69; that would leave -9.
		$landing = PlanChange::land( -69.0, 60.0 );

		self::assertSame( -60.0, $landing['post'] );
		self::assertSame( 9.0, $landing['settle_hours'] );
	}

	public function test_an_already_negative_balance_is_brought_to_zero_and_settled_with_the_rest(): void {
		// Owing 5 already, and the year drops by 69: 74 to settle, balance reset to zero.
		$landing = PlanChange::land( -69.0, -5.0 );

		self::assertSame( 5.0, $landing['post'] );
		self::assertSame( 74.0, $landing['settle_hours'] );
	}

	public function test_a_downgrade_that_stays_above_zero_settles_nothing(): void {
		$landing = PlanChange::land( -69.0, 100.0 );

		self::assertSame( -69.0, $landing['post'] );
		self::assertSame( 0.0, $landing['settle_hours'] );
	}

	public function test_an_upgrade_never_settles_anything(): void {
		$landing = PlanChange::land( 69.0, -5.0 );

		self::assertSame( 69.0, $landing['post'] );
		self::assertSame( 0.0, $landing['settle_hours'] );
	}

	public function test_what_to_settle_is_the_extra_hours_at_the_package_hourly_rate(): void {
		// Launch: GBP 200 a month over 48 hours a year is GBP 50 an hour.
		self::assertSame( 450, PlanChange::settle_amount( 9.0, $this->launch() ) );
		self::assertSame( 0, PlanChange::settle_amount( 0.0, $this->launch() ) );
	}
}
