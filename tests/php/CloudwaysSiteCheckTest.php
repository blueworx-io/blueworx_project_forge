<?php
/**
 * Whether each client site's address loads.
 *
 * @package Blueworx\Forge
 */

declare( strict_types = 1 );

use Blueworx\Forge\Cloudways\SiteCheck;
use PHPUnit\Framework\TestCase;

/**
 * #629. A site that does not answer, times out or returns a 5xx is flagged;
 * the flag clears when it loads again.
 */
final class CloudwaysSiteCheckTest extends TestCase {

	/**
	 * The client sites visited.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private $sites = array(
		array(
			'id'   => 'cst_acme',
			'name' => 'Acme',
			'url'  => 'https://acme.test/',
		),
		array(
			'id'   => 'cst_nourl',
			'name' => 'No address',
			'url'  => '',
		),
	);

	protected function setUp(): void {
		$GLOBALS['bwx_forge_test_http']          = array();
		$GLOBALS['bwx_forge_test_http_requests'] = array();
		$GLOBALS['bwx_forge_test_now']           = 1000000;
		unset( $GLOBALS['bwx_forge_test_options'][ SiteCheck::OPTION ] );
	}

	/**
	 * Queues what the next visit gets back.
	 *
	 * @param int|WP_Error $answer An HTTP status, or an error.
	 */
	private function site_says( $answer ): void {
		$GLOBALS['bwx_forge_test_http'][] = is_int( $answer )
			? array(
				'response' => array( 'code' => $answer ),
				'body'     => '',
			)
			: $answer;
	}

	public function test_a_site_that_loads_is_not_flagged(): void {
		$this->site_says( 200 );

		SiteCheck::run( $this->sites );
		$report = SiteCheck::report( $this->sites );

		$this->assertCount( 1, $report );
		$this->assertTrue( $report[0]['loads'] );
		$this->assertSame( '', $report[0]['detail'] );
		$this->assertSame( 'cst_acme', $report[0]['client_site_id'] );
		$this->assertSame( 'https://acme.test/', $GLOBALS['bwx_forge_test_http_requests'][0]['url'] );
	}

	public function test_a_site_that_answers_with_a_404_or_a_redirect_still_loads(): void {
		$this->site_says( 404 );
		SiteCheck::run( $this->sites );
		$this->assertTrue( SiteCheck::report( $this->sites )[0]['loads'] );

		$this->site_says( 302 );
		SiteCheck::run( $this->sites );
		$this->assertTrue( SiteCheck::report( $this->sites )[0]['loads'] );
	}

	public function test_a_site_that_times_out_is_flagged(): void {
		$this->site_says( new WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out after 10001 milliseconds' ) );

		SiteCheck::run( $this->sites );
		$report = SiteCheck::report( $this->sites );

		$this->assertFalse( $report[0]['loads'] );
		$this->assertSame( 'Timed out', $report[0]['detail'] );
	}

	public function test_a_site_that_does_not_answer_is_flagged(): void {
		$this->site_says( new WP_Error( 'http_request_failed', 'cURL error 6: Could not resolve host' ) );

		SiteCheck::run( $this->sites );

		$this->assertFalse( SiteCheck::report( $this->sites )[0]['loads'] );
		$this->assertSame( 'No answer', SiteCheck::report( $this->sites )[0]['detail'] );
	}

	public function test_a_site_that_returns_a_5xx_is_flagged_with_the_error(): void {
		$this->site_says( 503 );

		SiteCheck::run( $this->sites );
		$report = SiteCheck::report( $this->sites );

		$this->assertFalse( $report[0]['loads'] );
		$this->assertSame( 'Error 503', $report[0]['detail'] );
	}

	public function test_the_flag_clears_when_the_site_loads_again_and_keeps_when_it_started(): void {
		$this->site_says( 500 );
		SiteCheck::run( $this->sites );

		$GLOBALS['bwx_forge_test_now'] += 900;
		$this->site_says( 502 );
		SiteCheck::run( $this->sites );
		$still = SiteCheck::report( $this->sites )[0];

		$this->assertFalse( $still['loads'] );
		$this->assertSame( 1000000, $still['since'] );
		$this->assertSame( 1000900, $still['checked_at'] );

		$GLOBALS['bwx_forge_test_now'] += 900;
		$this->site_says( 200 );
		SiteCheck::run( $this->sites );
		$back = SiteCheck::report( $this->sites )[0];

		$this->assertTrue( $back['loads'] );
		$this->assertSame( 1001800, $back['since'] );
	}

	public function test_check_now_lines_up_flagged_sites_and_looks_again_a_batch_at_a_time(): void {
		$sites = array();

		for ( $i = 1; $i <= 5; $i++ ) {
			$sites[] = array(
				'id'   => 'cst_' . $i,
				'name' => 'Site ' . $i,
				'url'  => "https://site{$i}.test/",
			);
			$this->site_says( 500 );
		}

		SiteCheck::run( $sites );
		$this->assertSame( 5, SiteCheck::queue_retry( $sites ) );
		$this->assertSame( 5, SiteCheck::pending() );
		$GLOBALS['bwx_forge_test_http_requests'] = array();

		// Every batch is a few sites, and none is asked for twice.
		$this->site_says( 200 );
		$this->site_says( 200 );
		$this->assertSame( 3, SiteCheck::retry_next( $sites ) );
		$this->assertCount( 2, $GLOBALS['bwx_forge_test_http_requests'] );

		$this->site_says( 200 );
		$this->site_says( 200 );
		$this->assertSame( 1, SiteCheck::retry_next( $sites ) );

		$this->site_says( 500 );
		$this->assertSame( 0, SiteCheck::retry_next( $sites ) );
		$this->assertCount( 5, $GLOBALS['bwx_forge_test_http_requests'] );
		$this->assertSame( 0, SiteCheck::pending() );
		$this->assertCount( 1, array_filter( SiteCheck::report( $sites ), static fn ( array $site ): bool => ! $site['loads'] ) );
	}

	public function test_check_now_with_nothing_flagged_visits_nothing(): void {
		$this->site_says( 200 );
		SiteCheck::run( $this->sites );
		$GLOBALS['bwx_forge_test_http_requests'] = array();

		$this->assertSame( 0, SiteCheck::queue_retry( $this->sites ) );
		$this->assertSame( 0, SiteCheck::retry_next( $this->sites ) );
		$this->assertCount( 0, $GLOBALS['bwx_forge_test_http_requests'] );
	}

	public function test_a_site_that_is_gone_is_forgotten(): void {
		$this->site_says( 500 );
		SiteCheck::run( $this->sites );

		$this->assertSame( array(), SiteCheck::report( array() ) );
		SiteCheck::run( array() );
		$this->assertSame( array(), SiteCheck::report( $this->sites ) );
	}

	public function test_a_result_for_an_old_address_is_not_reported_for_the_new_one(): void {
		$this->site_says( 500 );
		SiteCheck::run( $this->sites );

		$moved           = $this->sites;
		$moved[0]['url'] = 'https://new-acme.test/';

		$this->assertSame( array(), SiteCheck::report( $moved ) );

		// And it is not lined up for another look as though it were the new address's.
		$this->assertSame( 0, SiteCheck::queue_retry( $moved ) );
	}

	public function test_a_run_does_not_undo_a_newer_result_for_a_site_it_visited_earlier(): void {
		$this->site_says( 200 );
		SiteCheck::run( $this->sites );

		// A newer check lands while an older run is still going.
		$GLOBALS['bwx_forge_test_now'] += 100;
		update_option(
			SiteCheck::OPTION,
			array(
				'cst_acme' => array(
					'url'        => 'https://acme.test/',
					'loads'      => false,
					'detail'     => 'Error 500',
					'since'      => 1000100,
					'checked_at' => 1000100,
				),
			)
		);

		$GLOBALS['bwx_forge_test_now'] = 1000000;
		$this->site_says( 200 );
		SiteCheck::run( $this->sites );

		$this->assertFalse( SiteCheck::report( $this->sites )[0]['loads'] );
	}

	public function test_an_address_without_a_scheme_is_visited_over_https(): void {
		$this->site_says( 200 );

		SiteCheck::run(
			array(
				array(
					'id'   => 'cst_bare',
					'name' => 'Bare',
					'url'  => 'bare.test',
				),
			)
		);

		$this->assertSame( 'https://bare.test', $GLOBALS['bwx_forge_test_http_requests'][0]['url'] );
	}
}
