<?php
/**
 * The two one-minute limits on a client site, and the way a test site shortens them.
 *
 * @package Blueworx\Forge\Client
 */

declare( strict_types = 1 );

use Blueworx\Forge\Client\Cache;
use Blueworx\Forge\Client\Notifications;
use PHPUnit\Framework\TestCase;

/**
 * ARCH-5 puts acceptable staleness on a client site at a minute, and a page load
 * triggers at most one check for email a minute. Both stay a minute on a live
 * site. The test sites shorten them through a filter, so the tests that wait for
 * the client to see what the studio just did do not sit a minute out.
 */
final class ClientTimingTest extends TestCase {

	/**
	 * Starts with no filters and the clock at a known time.
	 */
	protected function setUp(): void {
		unset( $GLOBALS['bwx_forge_test_filters'] );

		$GLOBALS['bwx_forge_test_options']    = array();
		$GLOBALS['bwx_forge_client_test_now'] = 2000000;
	}

	/**
	 * Leaves no filter behind for the next test.
	 */
	protected function tearDown(): void {
		unset( $GLOBALS['bwx_forge_test_filters'] );
	}

	/**
	 * Sets what one hook answers.
	 *
	 * @param string $hook  Hook name.
	 * @param mixed  $value What it returns.
	 */
	private function answer( string $hook, $value ): void {
		$GLOBALS['bwx_forge_test_filters'][ $hook ] = static fn() => $value;
	}

	/**
	 * Nothing changes the time, so a live site holds a copy for a minute.
	 */
	public function test_the_cache_holds_a_copy_for_a_minute_by_default(): void {
		$this->assertSame( 60, Cache::max_age() );

		$entry = array( 'fetched_at' => bwx_forge_client_now() - 59 );
		$this->assertFalse( Cache::is_expired( $entry ) );

		$entry = array( 'fetched_at' => bwx_forge_client_now() - 60 );
		$this->assertTrue( Cache::is_expired( $entry ) );
	}

	/**
	 * A test site's filter shortens it, and the age check follows.
	 */
	public function test_the_cache_follows_the_filter(): void {
		$this->answer( 'bwx_forge_client_cache_max_age', 2 );

		$this->assertSame( 2, Cache::max_age() );
		$this->assertFalse( Cache::is_expired( array( 'fetched_at' => bwx_forge_client_now() - 1 ) ) );
		$this->assertTrue( Cache::is_expired( array( 'fetched_at' => bwx_forge_client_now() - 2 ) ) );
	}

	/**
	 * Nonsense from a filter cannot switch the cache off or make it hold for ever.
	 */
	public function test_the_cache_ignores_a_value_that_is_not_a_positive_number_of_seconds(): void {
		foreach ( array( 0, -5, '2', 1.5, null, array() ) as $bad ) {
			$this->answer( 'bwx_forge_client_cache_max_age', $bad );

			$this->assertSame( 60, Cache::max_age() );
		}
	}

	/**
	 * A page load triggers a check, and the next one waits the gap out.
	 */
	public function test_the_page_load_gap_is_a_minute_by_default(): void {
		$this->assertSame( 60, Notifications::page_load_gap() );
	}

	/**
	 * A test site's filter shortens the gap.
	 */
	public function test_the_page_load_gap_follows_the_filter(): void {
		$this->answer( 'bwx_forge_client_notifications_gap', 2 );

		$this->assertSame( 2, Notifications::page_load_gap() );
	}

	/**
	 * Nonsense from a filter leaves the gap at a minute.
	 */
	public function test_the_page_load_gap_ignores_a_value_that_is_not_a_positive_number_of_seconds(): void {
		foreach ( array( 0, -5, '2', 1.5, null, array() ) as $bad ) {
			$this->answer( 'bwx_forge_client_notifications_gap', $bad );

			$this->assertSame( 60, Notifications::page_load_gap() );
		}
	}
}
