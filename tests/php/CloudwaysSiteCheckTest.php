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
		$GLOBALS['bwx_forge_test_single_events'] = array();
		$GLOBALS['bwx_forge_test_spawned']       = 0;
		unset(
			$GLOBALS['bwx_forge_test_options'][ SiteCheck::ASKED ],
			$GLOBALS['bwx_forge_test_options'][ SiteCheck::COUNT ],
			$GLOBALS['bwx_forge_test_options'][ SiteCheck::ROUND ],
			$GLOBALS['bwx_forge_test_filters'],
			$GLOBALS['bwx_forge_test_schedule_fails'],
			$GLOBALS['bwx_forge_test_doing_cron'],
			$GLOBALS['doing_wp_cron']
		);
		unset( $GLOBALS['bwx_forge_test_options'][ SiteCheck::OPTION ] );

		// Nothing left over from another test's cron run.
		SiteCheck::carry_on();
		$GLOBALS['bwx_forge_test_http_requests'] = array();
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

		SiteCheck::scheduled( $this->sites );
		$report = SiteCheck::report( $this->sites );

		$this->assertCount( 1, $report );
		$this->assertTrue( $report[0]['loads'] );
		$this->assertSame( '', $report[0]['detail'] );
		$this->assertSame( 'cst_acme', $report[0]['client_site_id'] );
		$this->assertSame( 'https://acme.test/', $GLOBALS['bwx_forge_test_http_requests'][0]['url'] );
	}

	public function test_a_site_that_answers_with_a_404_or_a_redirect_still_loads(): void {
		$this->site_says( 404 );
		SiteCheck::scheduled( $this->sites );
		$this->assertTrue( SiteCheck::report( $this->sites )[0]['loads'] );

		$this->site_says( 302 );
		SiteCheck::scheduled( $this->sites );
		$this->assertTrue( SiteCheck::report( $this->sites )[0]['loads'] );
	}

	public function test_a_site_that_times_out_is_flagged(): void {
		$this->site_says( new WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out after 10001 milliseconds' ) );

		SiteCheck::scheduled( $this->sites );
		$report = SiteCheck::report( $this->sites );

		$this->assertFalse( $report[0]['loads'] );
		$this->assertSame( 'Timed out', $report[0]['detail'] );
	}

	public function test_a_site_that_does_not_answer_is_flagged(): void {
		$this->site_says( new WP_Error( 'http_request_failed', 'cURL error 6: Could not resolve host' ) );

		SiteCheck::scheduled( $this->sites );

		$this->assertFalse( SiteCheck::report( $this->sites )[0]['loads'] );
		$this->assertSame( 'No answer', SiteCheck::report( $this->sites )[0]['detail'] );
	}

	public function test_a_site_that_returns_a_5xx_is_flagged_with_the_error(): void {
		$this->site_says( 503 );

		SiteCheck::scheduled( $this->sites );
		$report = SiteCheck::report( $this->sites );

		$this->assertFalse( $report[0]['loads'] );
		$this->assertSame( 'Error 503', $report[0]['detail'] );
	}

	public function test_the_flag_clears_when_the_site_loads_again_and_keeps_when_it_started(): void {
		$this->site_says( 500 );
		SiteCheck::scheduled( $this->sites );

		$GLOBALS['bwx_forge_test_now'] += 900;
		$this->site_says( 502 );
		SiteCheck::scheduled( $this->sites );
		$still = SiteCheck::report( $this->sites )[0];

		$this->assertFalse( $still['loads'] );
		$this->assertSame( 1000000, $still['since'] );
		$this->assertSame( 1000900, $still['checked_at'] );

		$GLOBALS['bwx_forge_test_now'] += 900;
		$this->site_says( 200 );
		SiteCheck::scheduled( $this->sites );
		$back = SiteCheck::report( $this->sites )[0];

		$this->assertTrue( $back['loads'] );
		$this->assertSame( 1001800, $back['since'] );
	}

	/**
	 * Gets two sites flagged and the clock moved on, ready for Check now.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function two_flagged_and_one_loading(): array {
		$sites = array();

		for ( $i = 1; $i <= 3; $i++ ) {
			$sites[] = array(
				'id'   => 'cst_' . $i,
				'name' => 'Site ' . $i,
				'url'  => "https://site{$i}.test/",
			);
		}

		$this->site_says( 500 );
		$this->site_says( 200 );
		$this->site_says( 500 );
		SiteCheck::scheduled( $sites );
		$GLOBALS['bwx_forge_test_http_requests'] = array();
		$GLOBALS['bwx_forge_test_now']          += 60;

		return $sites;
	}

	public function test_check_now_visits_nothing_itself_and_sets_one_job_going(): void {
		$sites = $this->two_flagged_and_one_loading();

		SiteCheck::ask( $sites );
		SiteCheck::ask( $sites );

		$this->assertSame( array(), $GLOBALS['bwx_forge_test_http_requests'] );
		$this->assertCount( 1, $GLOBALS['bwx_forge_test_single_events'] );
		$this->assertSame( SiteCheck::HOOK_NOW, $GLOBALS['bwx_forge_test_single_events'][0][1] );
		$this->assertSame( 1, $GLOBALS['bwx_forge_test_spawned'] );
		$this->assertTrue( SiteCheck::checking( $sites ) );
	}

	public function test_check_now_with_nothing_flagged_does_nothing(): void {
		$this->site_says( 200 );
		SiteCheck::scheduled( $this->sites );
		$GLOBALS['bwx_forge_test_now'] += 60;

		SiteCheck::ask( $this->sites );

		$this->assertSame( array(), $GLOBALS['bwx_forge_test_single_events'] ?? array() );
		$this->assertFalse( SiteCheck::checking( $this->sites ) );
	}

	public function test_the_job_after_check_now_looks_again_only_at_the_flagged_sites_and_keeps_every_result(): void {
		$sites = $this->two_flagged_and_one_loading();
		SiteCheck::ask( $sites );

		// Site 1 comes back, site 3 is still down; site 2 was loading and is left alone.
		$this->site_says( 200 );
		$this->site_says( 502 );
		SiteCheck::asked( $sites );

		$requested = array_column( $GLOBALS['bwx_forge_test_http_requests'], 'url' );
		sort( $requested );
		$this->assertSame( array( 'https://site1.test/', 'https://site3.test/' ), $requested );

		$report = array_column( SiteCheck::report( $sites ), null, 'client_site_id' );
		$this->assertCount( 3, $report );
		$this->assertTrue( $report['cst_1']['loads'] );
		$this->assertTrue( $report['cst_2']['loads'] );
		$this->assertSame( 1000000, $report['cst_2']['checked_at'] );
		$this->assertFalse( $report['cst_3']['loads'] );
		$this->assertSame( 'Error 502', $report['cst_3']['detail'] );
		$this->assertSame( 1000000, $report['cst_3']['since'] );

		// Seen again, so the screen can stop waiting, and nothing more is set going.
		$this->assertFalse( SiteCheck::checking( $sites ) );
		$this->assertCount( 1, $GLOBALS['bwx_forge_test_single_events'] );
	}

	public function test_a_check_now_is_not_waited_for_for_ever(): void {
		$sites = $this->two_flagged_and_one_loading();
		SiteCheck::ask( $sites );
		$this->assertTrue( SiteCheck::checking( $sites ) );

		$GLOBALS['bwx_forge_test_now'] += 601;

		$this->assertFalse( SiteCheck::checking( $sites ) );
	}

	public function test_a_site_whose_address_changed_is_not_looked_at_again_for_its_old_flag(): void {
		$sites = $this->two_flagged_and_one_loading();
		SiteCheck::ask( $sites );

		$sites[0]['url'] = 'https://moved.test/';
		$this->site_says( 200 );
		SiteCheck::asked( $sites );

		$requested = array_column( $GLOBALS['bwx_forge_test_http_requests'], 'url' );
		$this->assertSame( array( 'https://site3.test/' ), $requested );
	}

	public function test_check_now_in_the_same_second_a_site_was_flagged_still_looks_again(): void {
		$sites = $this->two_flagged_and_one_loading();

		// The flag was made in this very second.
		$GLOBALS['bwx_forge_test_now'] -= 60;
		SiteCheck::ask( $sites );

		$this->site_says( 200 );
		$this->site_says( 200 );
		SiteCheck::asked( $sites );

		$this->assertCount( 2, $GLOBALS['bwx_forge_test_http_requests'] );
		$this->assertFalse( SiteCheck::checking( $sites ) );
	}

	public function test_check_now_says_so_when_the_job_cannot_be_queued_and_can_be_pressed_again(): void {
		$sites = $this->two_flagged_and_one_loading();

		$GLOBALS['bwx_forge_test_schedule_fails'] = true;
		$this->assertFalse( SiteCheck::ask( $sites ) );
		$this->assertFalse( SiteCheck::checking( $sites ) );
		$this->assertArrayNotHasKey( SiteCheck::ASKED, $GLOBALS['bwx_forge_test_options'] );

		unset( $GLOBALS['bwx_forge_test_schedule_fails'] );
		$this->assertTrue( SiteCheck::ask( $sites ) );
		$this->assertTrue( SiteCheck::checking( $sites ) );
	}

	public function test_a_round_that_runs_out_of_time_sets_another_job_going_for_the_rest(): void {
		$sites = $this->two_flagged_and_one_loading();
		$calls = 0;

		// Time is up after the first visit.
		$GLOBALS['bwx_forge_test_filters']['bwx_forge_site_check_budget'] = static function ( $budget ) use ( &$calls ) {
			return 0 === $calls++ ? $budget : -1;
		};

		for ( $i = 0; $i < 3; $i++ ) {
			$this->site_says( 200 );
		}

		SiteCheck::scheduled( $sites );

		$this->assertCount( 1, $GLOBALS['bwx_forge_test_http_requests'] );
		$this->assertCount( 1, $GLOBALS['bwx_forge_test_single_events'] );

		// The next job carries on with the sites the round has not got to, and ends the round.
		unset( $GLOBALS['bwx_forge_test_filters'] );
		SiteCheck::asked( $sites );
		SiteCheck::asked( $sites );

		$this->assertCount( 3, $GLOBALS['bwx_forge_test_http_requests'] );
		$this->assertCount( 1, $GLOBALS['bwx_forge_test_single_events'] );
	}

	public function test_a_site_is_followed_through_three_redirects(): void {
		$this->site_says( 200 );
		SiteCheck::scheduled( $this->sites );

		$this->assertSame( 3, $GLOBALS['bwx_forge_test_http_requests'][0]['args']['redirection'] );
	}

	public function test_a_follow_up_that_cannot_be_set_going_does_not_leave_check_now_waiting(): void {
		$sites = $this->two_flagged_and_one_loading();
		SiteCheck::ask( $sites );

		$calls = 0;
		$GLOBALS['bwx_forge_test_filters']['bwx_forge_site_check_budget'] = static function ( $budget ) use ( &$calls ) {
			return 0 === $calls++ ? $budget : -1;
		};
		$GLOBALS['bwx_forge_test_single_events']  = array();
		$GLOBALS['bwx_forge_test_schedule_fails'] = true;

		$this->site_says( 200 );
		SiteCheck::asked( $sites );

		$this->assertFalse( SiteCheck::checking( $sites ) );
		$this->assertTrue( SiteCheck::failed() );
		$this->assertFalse( SiteCheck::ask( $sites ) );
	}

	public function test_a_round_that_cannot_carry_on_is_not_reported_against_a_check_now_that_finished(): void {
		$sites = $this->two_flagged_and_one_loading();
		SiteCheck::ask( $sites );

		// Check now's two flagged sites are seen again; then a round runs out of time.
		$this->site_says( 200 );
		$this->site_says( 200 );
		SiteCheck::asked( $sites );
		$this->assertFalse( SiteCheck::checking( $sites ) );

		$calls = 0;
		$GLOBALS['bwx_forge_test_filters']['bwx_forge_site_check_budget'] = static function ( $budget ) use ( &$calls ) {
			return 0 === $calls++ ? $budget : -1;
		};
		$GLOBALS['bwx_forge_test_schedule_fails'] = true;
		$this->site_says( 200 );
		SiteCheck::scheduled( $sites );

		$this->assertFalse( SiteCheck::failed() );
	}

	public function test_a_job_starts_no_visit_once_the_cron_run_it_is_part_of_has_used_its_time(): void {
		$sites = $this->two_flagged_and_one_loading();
		SiteCheck::ask( $sites );
		$GLOBALS['bwx_forge_test_single_events'] = array();
		$GLOBALS['bwx_forge_test_spawned']       = 0;

		// The jobs before this one in the run took most of WordPress's sixty-second
		// lock: a visit started now could outlast it, and a second run could start
		// a job beside this one.
		$GLOBALS['bwx_forge_test_doing_cron'] = true;
		$GLOBALS['doing_wp_cron']             = sprintf( '%.22F', microtime( true ) - 50 );

		SiteCheck::asked( $sites );

		$this->assertSame( array(), $GLOBALS['bwx_forge_test_http_requests'] );
		$this->assertTrue( SiteCheck::checking( $sites ) );

		// Handed on to a fresh run, started once this one ends.
		$this->assertCount( 1, $GLOBALS['bwx_forge_test_single_events'] );
		SiteCheck::carry_on();
		$this->assertSame( 'https://forge.test/wp-cron.php', $GLOBALS['bwx_forge_test_http_requests'][0]['url'] );
		$GLOBALS['bwx_forge_test_http_requests'] = array();

		// The fresh run took its lock just now, so its job visits.
		$GLOBALS['doing_wp_cron'] = sprintf( '%.22F', microtime( true ) );
		$this->site_says( 200 );
		$this->site_says( 200 );
		SiteCheck::asked( $sites );

		$this->assertCount( 2, $GLOBALS['bwx_forge_test_http_requests'] );
		$this->assertFalse( SiteCheck::checking( $sites ) );
	}

	public function test_a_cron_job_that_leaves_sites_starts_a_fresh_run_once_it_has_ended(): void {
		$sites = $this->two_flagged_and_one_loading();
		$calls = 0;

		// Time is up after the first visit.
		$GLOBALS['bwx_forge_test_filters']['bwx_forge_site_check_budget'] = static function ( $budget ) use ( &$calls ) {
			return 0 === $calls++ ? $budget : -1;
		};
		$GLOBALS['bwx_forge_test_doing_cron'] = true;
		$GLOBALS['bwx_forge_test_spawned']    = 0;
		$this->site_says( 200 );

		SiteCheck::scheduled( $sites );

		// WordPress refuses to start a run from inside one, so it is not asked to.
		$this->assertSame( 0, $GLOBALS['bwx_forge_test_spawned'] );
		$this->assertCount( 1, $GLOBALS['bwx_forge_test_http_requests'] );

		// Once the run has ended and let go of its lock, wp-cron.php is called afresh, once.
		SiteCheck::carry_on();
		SiteCheck::carry_on();

		$this->assertCount( 2, $GLOBALS['bwx_forge_test_http_requests'] );
		$this->assertSame( 'https://forge.test/wp-cron.php', $GLOBALS['bwx_forge_test_http_requests'][1]['url'] );
		$this->assertFalse( $GLOBALS['bwx_forge_test_http_requests'][1]['args']['blocking'] );
	}

	public function test_a_job_that_could_never_visit_starts_no_run_after_run(): void {
		$sites = $this->two_flagged_and_one_loading();
		SiteCheck::ask( $sites );

		$GLOBALS['bwx_forge_test_filters']['bwx_forge_site_check_budget'] = static function () {
			return 0;
		};
		$GLOBALS['bwx_forge_test_doing_cron'] = true;

		SiteCheck::asked( $sites );
		SiteCheck::carry_on();

		$this->assertSame( array(), $GLOBALS['bwx_forge_test_http_requests'] );
	}

	public function test_the_scheduled_job_saves_each_site_as_it_is_visited_and_forgets_none_it_still_has(): void {
		$sites = $this->two_flagged_and_one_loading();

		$this->site_says( 200 );
		$this->site_says( 200 );
		$this->site_says( 200 );
		SiteCheck::scheduled( $sites );

		$this->assertCount( 3, SiteCheck::report( $sites ) );
		$this->assertCount( 3, $GLOBALS['bwx_forge_test_http_requests'] );
		$this->assertSame( array( true ), array_values( array_unique( array_column( SiteCheck::report( $sites ), 'loads' ) ) ) );
	}

	public function test_a_site_that_is_gone_is_forgotten(): void {
		$this->site_says( 500 );
		SiteCheck::scheduled( $this->sites );

		$this->assertSame( array(), SiteCheck::report( array() ) );
		SiteCheck::scheduled( array() );
		$this->assertSame( array(), SiteCheck::report( $this->sites ) );
	}

	public function test_a_result_for_an_old_address_is_not_reported_for_the_new_one(): void {
		$this->site_says( 500 );
		SiteCheck::scheduled( $this->sites );

		$moved           = $this->sites;
		$moved[0]['url'] = 'https://new-acme.test/';

		$this->assertSame( array(), SiteCheck::report( $moved ) );

	}

	public function test_an_address_without_a_scheme_is_visited_over_https(): void {
		$this->site_says( 200 );

		SiteCheck::scheduled(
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
