<?php
/**
 * How a site's plugin list is written and read back.
 *
 * @package Blueworx\Forge
 */

declare( strict_types = 1 );

use Blueworx\Forge\Tenancy\Integrations;
use PHPUnit\Framework\TestCase;

/**
 * #718. Two reports can arrive out of order, and the older must not replace the
 * newer; and the reads that serve many sites at once must not load the list.
 */
final class IntegrationPluginsReadWriteTest extends TestCase {

	/**
	 * The database the plugin was handed, put back after each test.
	 *
	 * @var mixed
	 */
	private $original_wpdb;

	/**
	 * Swaps in a database that holds one integration and obeys the guard in the
	 * plugin-list statement the way MySQL would.
	 */
	protected function setUp(): void {
		$this->original_wpdb = $GLOBALS['wpdb'];

		$GLOBALS['wpdb'] = new class() extends BWX_Forge_Test_Wpdb {

			/**
			 * When the stored plugin list was reported.
			 *
			 * @var int
			 */
			public int $stored_at = 0;

			/**
			 * Whether the plugin-list statement fails.
			 *
			 * @var bool
			 */
			public bool $fail_plugins = false;

			/**
			 * Every statement that was read.
			 *
			 * @var array<int, string>
			 */
			public array $reads = array();

			/**
			 * Handles %s and %d.
			 *
			 * @param string $query   Query.
			 * @param mixed  ...$args Values.
			 * @return string
			 */
			public function prepare( string $query, ...$args ): string {
				foreach ( $args as $arg ) {
					$query = (string) preg_replace( '/%[sd]/', (string) $arg, $query, 1 );
				}

				return $query;
			}

			/**
			 * One integration.
			 *
			 * @return array<string, mixed>
			 */
			private function row(): array {
				return array_merge(
					array_fill_keys(
						array(
							'created_at',
							'created_by',
							'home_url',
							'key_revoked_at',
							'key_rotated_at',
							'last_error_at',
							'last_error_code',
							'last_report_at',
							'last_seen_at',
							'mail_capable',
							'mail_checked_at',
							'mail_detail',
							'php_version',
							'plugin_version',
							'record_version',
							'updated_at',
							'wp_version',
						),
						''
					),
					array(
						'id'                  => 'i1',
						'client_site_id'      => 'site1',
						'client_id'           => 'client1',
						'registry_site_id'    => 'reg1',
						'key_state'           => 'active',
						'key_issued_at'       => 1,
						'plugins'             => null,
						'plugins_reported_at' => $this->stored_at,
					)
				);
			}

			/**
			 * Answers every lookup with the one row.
			 *
			 * @param string $query  Prepared query.
			 * @param string $output Output type.
			 * @return array<string, mixed>
			 */
			public function get_row( $query, $output = 'ARRAY_A' ) {
				$this->reads[] = $query;

				return $this->row();
			}

			/**
			 * Answers a list read with the one row.
			 *
			 * @param string $query Prepared query.
			 * @return array<int, array<string, mixed>>
			 */
			public function get_results( string $query ): array {
				$this->reads[] = $query;

				return array( $this->row() );
			}

			/**
			 * An update that matches the row.
			 *
			 * @param string                $table  Table.
			 * @param array<string, mixed>  $data   Values.
			 * @param array<string, string> $where  Where clause.
			 * @param mixed                 $format Value formats.
			 * @param mixed                 $where_format Where formats.
			 * @return int
			 */
			public function update( $table, $data, $where, $format = null, $where_format = null ) {
				return 1;
			}

			/**
			 * Applies the plugin-list statement only when its guard holds.
			 *
			 * @param string $query Prepared query.
			 * @return int
			 */
			public function query( string $query ) {
				if ( 1 !== preg_match( '/SET plugins = .*, plugins_reported_at = (\d+), .*plugins_reported_at < (\d+)$/s', $query, $found ) ) {
					return 1;
				}

				if ( $this->fail_plugins ) {
					return false;
				}

				if ( $this->stored_at >= (int) $found[2] ) {
					return 0;
				}

				$this->stored_at = (int) $found[1];

				return 1;
			}
		};
	}

	/**
	 * Puts the original database back.
	 */
	protected function tearDown(): void {
		$GLOBALS['wpdb'] = $this->original_wpdb;
	}

	/**
	 * A report signed earlier than the stored list does not replace it.
	 */
	public function test_an_older_report_arriving_late_does_not_replace_a_newer_list(): void {
		$list = array( array( 'slug' => 'akismet', 'version' => '5.3' ) );

		Integrations::note_report( 'reg1', array( 'plugins' => $list ), 200 );
		$this->assertSame( 200, $GLOBALS['wpdb']->stored_at );

		Integrations::note_report( 'reg1', array( 'plugins' => $list ), 100 );
		$this->assertSame( 200, $GLOBALS['wpdb']->stored_at, 'The older report is left out.' );

		Integrations::note_report( 'reg1', array( 'plugins' => $list ), 300 );
		$this->assertSame( 300, $GLOBALS['wpdb']->stored_at, 'A newer one still lands.' );
	}

	/**
	 * A second report signed in the same second is not told apart from the first,
	 * so it does not replace it.
	 */
	public function test_a_report_signed_in_the_same_second_does_not_replace_the_stored_one(): void {
		$list = array( array( 'slug' => 'akismet', 'version' => '5.3' ) );

		Integrations::note_report( 'reg1', array( 'plugins' => $list ), 200 );
		Integrations::note_report( 'reg1', array( 'plugins' => $list ), 200 );

		$this->assertSame( 200, $GLOBALS['wpdb']->stored_at );
	}

	/**
	 * A site whose clock runs ahead of ours is still ordered by its own clock, so
	 * its older report cannot replace its newer one.
	 */
	public function test_a_site_clock_ahead_of_ours_still_orders_its_own_reports(): void {
		$list = array( array( 'slug' => 'akismet', 'version' => '5.3' ) );

		Integrations::note_report( 'reg1', array( 'plugins' => $list ), 1000000 + 240 );
		Integrations::note_report( 'reg1', array( 'plugins' => $list ), 1000000 + 230 );

		$this->assertSame( 1000240, $GLOBALS['wpdb']->stored_at );
	}

	/**
	 * A plugin list the database would not take is an error, not a success.
	 */
	public function test_a_failed_plugin_save_is_reported_as_a_failure(): void {
		$GLOBALS['wpdb']->fail_plugins = true;

		$this->assertFalse(
			Integrations::note_report( 'reg1', array( 'plugins' => array( array( 'slug' => 'akismet', 'version' => '5.3' ) ) ), 200 )
		);
	}

	/**
	 * The lookups that serve many sites never select the list.
	 */
	public function test_bulk_reads_leave_the_plugin_list_unread(): void {
		Integrations::all();
		Integrations::for_client( 'client1' );
		Integrations::by_site_id( 'reg1' );

		$this->assertCount( 3, $GLOBALS['wpdb']->reads );

		foreach ( $GLOBALS['wpdb']->reads as $read ) {
			$this->assertStringNotContainsString( 'SELECT *', $read );
			$this->assertSame( 0, preg_match( '/\bplugins\b/', $read ), 'The list column is not selected.' );
			$this->assertStringContainsString( 'plugins_reported_at', $read );
		}
	}

	/**
	 * The one-site lookup the runner card uses still carries it.
	 */
	public function test_the_single_site_read_still_carries_the_list(): void {
		Integrations::for_site( 'site1' );

		$this->assertStringContainsString( 'SELECT *', $GLOBALS['wpdb']->reads[0] );
	}
}
