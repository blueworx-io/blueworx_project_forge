<?php
/**
 * A report that is still being saved when its site is replaced.
 *
 * @package Blueworx\Forge
 */

declare( strict_types = 1 );

use Blueworx\Forge\Tenancy\Integrations;
use PHPUnit\Framework\TestCase;

/**
 * #718. A client site's report is looked up, then saved. If the site is
 * replaced between the two, the save must not put the old install's plugin
 * list back, or the runner would take it for proof of what the new site runs.
 * Over HTTP the old key is refused before the save is reached, so the window is
 * only reachable here, with a database that answers the way it would mid-race.
 */
final class IntegrationReportRaceTest extends TestCase {

	/**
	 * The database the plugin was handed, put back after each test.
	 *
	 * @var mixed
	 */
	private $original_wpdb;

	/**
	 * Swaps in a database that still knows the old site on the first look, and
	 * not the second.
	 */
	protected function setUp(): void {
		$this->original_wpdb = $GLOBALS['wpdb'];

		$GLOBALS['wpdb'] = new class() extends BWX_Forge_Test_Wpdb {

			/**
			 * Rows get_row has been asked for so far.
			 *
			 * @var int
			 */
			public int $lookups = 0;

			/**
			 * Where clauses update() was given.
			 *
			 * @var array<int, array<string, string>>
			 */
			public array $wheres = array();

			/**
			 * Statements run through query().
			 *
			 * @var array<int, string>
			 */
			public array $queries = array();

			/**
			 * The first lookup finds the old site; after the replacement, none does.
			 *
			 * @param string $query  Prepared query.
			 * @param string $output Output type.
			 * @return array<string, mixed>|null
			 */
			public function get_row( $query, $output = 'ARRAY_A' ) {
				++$this->lookups;

				if ( $this->lookups > 1 ) {
					return null;
				}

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
						'registry_site_id'    => 'old-site',
						'key_state'           => 'active',
						'key_issued_at'       => 1,
						'plugins'             => null,
						'plugins_reported_at' => 0,
					)
				);
			}

			/**
			 * Records the where clause and matches no row: the record now holds
			 * a different site id.
			 *
			 * @param string                $table  Table.
			 * @param array<string, mixed>  $data   Values.
			 * @param array<string, string> $where  Where clause.
			 * @param mixed                 $format Value formats.
			 * @param mixed                 $where_format Where formats.
			 * @return int
			 */
			public function update( $table, $data, $where, $format = null, $where_format = null ) {
				$this->wheres[] = $where;

				return 0;
			}

			/**
			 * Records what ran.
			 *
			 * @param string $query Prepared query.
			 * @return int
			 */
			public function query( string $query ): int {
				$this->queries[] = $query;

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
	 * The late report writes nothing and says so.
	 */
	public function test_a_report_from_a_replaced_site_is_not_saved(): void {
		$saved = Integrations::note_report(
			'old-site',
			array( 'plugins' => array( array( 'slug' => 'akismet', 'version' => '5.3' ) ) )
		);

		$this->assertNull( $saved );
		$this->assertSame(
			array( 'client_site_id' => 'site1', 'registry_site_id' => 'old-site' ),
			$GLOBALS['wpdb']->wheres[0],
			'The save is tied to the site that sent the report.'
		);
		$this->assertSame( array(), $GLOBALS['wpdb']->queries, 'No version bump for a write that did not happen.' );
	}
}
