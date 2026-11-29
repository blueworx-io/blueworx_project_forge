<?php
/**
 * What the studio knows about a client site's connection.
 *
 * @package Blueworx\Forge
 */

declare( strict_types = 1 );

namespace Blueworx\Forge\Tenancy;

use Blueworx\Forge\Data\Formats;
use Blueworx\Forge\Data\Schema;

/**
 * The Client Site Integration record (#89): which WordPress belongs to which
 * client site, what state its key is in, when it was last heard from, and
 * whether it can send mail.
 *
 * It is the join M1 and #88 left open. `Sites\Registry` knew about keys and not
 * about clients; `Tenancy\ClientSites` knew about clients and not about keys.
 *
 * The key itself is not here (ARCH-6): the registry remains the one place a key
 * is stored and checked, and this record mirrors its *state* so the studio can
 * answer "is that site connected" without reading a credential to find out.
 *
 * No version is quoted on the stamping methods below, deliberately. They record
 * something that happened — a request arrived, a site reported itself — not
 * somebody's edit, and a fact about the past must not be refusable because the
 * row moved while it was being written. `record_version` still increments, so a
 * later human edit of this record can still be refused for being stale.
 */
final class Integrations {

	/**
	 * Id prefix for an integration record.
	 */
	public const PREFIX = 'int';

	/**
	 * No key has been issued for this site.
	 */
	public const KEY_UNISSUED = 'unissued';

	/**
	 * A key exists and may sign.
	 */
	public const KEY_ACTIVE = 'active';

	/**
	 * The key has been cut off.
	 */
	public const KEY_REVOKED = 'revoked';

	/**
	 * The site has not said whether it can send mail.
	 */
	public const MAIL_UNKNOWN = 'unknown';

	/**
	 * It can.
	 */
	public const MAIL_YES = 'yes';

	/**
	 * It cannot.
	 */
	public const MAIL_NO = 'no';

	/**
	 * Every column but the plugin list (#718).
	 *
	 * The list can be long and only the runner's card shows it. The lookups that
	 * serve many sites at once (Standup, Sync, the clients screen) and the signed
	 * request path read this instead, so they never load or decode it.
	 */
	private const LIGHT_COLUMNS = 'id, client_site_id, client_id, registry_site_id, key_state, key_issued_at, key_rotated_at, key_revoked_at, last_seen_at, last_report_at, last_error_code, last_error_at, mail_capable, mail_checked_at, mail_detail, home_url, wp_version, php_version, plugin_version, plugins_reported_at, created_at, updated_at, created_by, record_version';

	/**
	 * The integration for a client site, creating it if this is the first time
	 * anybody asked.
	 *
	 * Every site has an integration conceptually — most of them in the state
	 * "nobody has connected this yet" — so a caller should never have to decide
	 * whether to create one.
	 *
	 * @param string $client_site_id Client site id.
	 * @param string $client_id      Owning client id.
	 * @param int    $author         WordPress user id of whoever caused it.
	 * @return array<string, mixed>|null Null when the row could not be written.
	 */
	public static function ensure( string $client_site_id, string $client_id, int $author = 0 ): ?array {
		global $wpdb;

		$existing = self::for_site( $client_site_id );

		if ( null !== $existing ) {
			return $existing;
		}

		$now = bwx_forge_now();

		$row = array(
			'id'               => Ids::create( self::PREFIX ),
			'client_site_id'   => $client_site_id,
			'client_id'        => $client_id,
			'registry_site_id' => '',
			'key_state'        => self::KEY_UNISSUED,
			'mail_capable'     => self::MAIL_UNKNOWN,
			'created_at'       => $now,
			'updated_at'       => $now,
			'created_by'       => $author,
			'record_version'   => 1,
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table; there is no core API for it.
		$wpdb->insert( Schema::integrations_table(), $row, Formats::for_row( $row ) );

		/*
		 * Read back rather than trusting the insert. A refused insert is most
		 * likely the unique index doing its job because a second request asked
		 * at the same moment, and that is a success from here: there is exactly
		 * one integration, which is the point of the index. A genuinely failed
		 * write reads back as null and is reported as one.
		 */
		return self::for_site( $client_site_id );
	}

	/**
	 * The integration for a client site, or null when there is not one yet.
	 *
	 * @param string $client_site_id Client site id.
	 * @return array<string, mixed>|null
	 */
	public static function for_site( string $client_site_id ): ?array {
		global $wpdb;

		$table = Schema::integrations_table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name cannot be a placeholder.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE client_site_id = %s", $client_site_id ), ARRAY_A );

		return is_array( $row ) ? self::hydrate( $row ) : null;
	}

	/**
	 * The integration a registered site id belongs to.
	 *
	 * This is the lookup the signed-request path uses: the only identity a
	 * signed request proves is the registry's site id.
	 *
	 * @param string $site_id Registry site id.
	 * @return array<string, mixed>|null
	 */
	public static function by_site_id( string $site_id ): ?array {
		global $wpdb;

		if ( '' === $site_id ) {
			return null;
		}

		$table   = Schema::integrations_table();
		$columns = self::LIGHT_COLUMNS;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name cannot be a placeholder.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT {$columns} FROM {$table} WHERE registry_site_id = %s", $site_id ), ARRAY_A );

		return is_array( $row ) ? self::hydrate( $row ) : null;
	}

	/**
	 * Every integration under a client, keyed by client site id.
	 *
	 * Keyed rather than listed so a screen showing a client's sites can look
	 * each one up without a query per site.
	 *
	 * @param string $client_id Client id.
	 * @return array<string, array<string, mixed>>
	 */
	public static function for_client( string $client_id ): array {
		global $wpdb;

		$table   = Schema::integrations_table();
		$columns = self::LIGHT_COLUMNS;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name cannot be a placeholder.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT {$columns} FROM {$table} WHERE client_id = %s", $client_id ), ARRAY_A );

		$found = array();

		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$record                             = self::hydrate( $row );
			$found[ $record['client_site_id'] ] = $record;
		}

		return $found;
	}

	/**
	 * Every integration there is, keyed by client site id.
	 *
	 * Same reason as Memberships::by_client(): the clients screen shows every
	 * client at once, and asking per client made the page cost a query a row.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function all(): array {
		global $wpdb;

		$table   = Schema::integrations_table();
		$columns = self::LIGHT_COLUMNS;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name cannot be a placeholder.
		$rows = $wpdb->get_results( "SELECT {$columns} FROM {$table}", ARRAY_A );

		$found = array();

		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$record                             = self::hydrate( $row );
			$found[ $record['client_site_id'] ] = $record;
		}

		return $found;
	}

	/**
	 * Records that a key was issued for this site, and which registry site id it
	 * was issued against.
	 *
	 * @param string $client_site_id Client site id.
	 * @param string $site_id        Registry site id.
	 * @return array<string, mixed>|null
	 */
	public static function note_key_issued( string $client_site_id, string $site_id ): ?array {
		$changes = array(
			'registry_site_id' => $site_id,
			'key_state'        => self::KEY_ACTIVE,
			'key_issued_at'    => bwx_forge_now(),
			'key_revoked_at'   => 0,
			// A newly issued key has no history of failure. Leaving the old
			// error in place would show a freshly connected site as broken
			// because of something its predecessor did.
			'last_error_code'  => '',
			'last_error_at'    => 0,
			'last_seen_at'     => 0,
		);

		/*
		 * A different registry site id means a different WordPress install. The
		 * plugin list belongs to the one that reported it, so it must not stand
		 * as proof of what the replacement runs. The same id is the same site
		 * with a new key, and keeps its list.
		 */
		$current = self::for_site( $client_site_id );
		if ( null !== $current && $current['registry_site_id'] !== $site_id ) {
			$changes['plugins']             = null;
			$changes['plugins_reported_at'] = 0;
		}

		return self::stamp( $client_site_id, $changes );
	}

	/**
	 * Records a rotation. The site id does not change: it is the same site with
	 * a new key.
	 *
	 * @param string $client_site_id Client site id.
	 * @return array<string, mixed>|null
	 */
	public static function note_key_rotated( string $client_site_id ): ?array {
		return self::stamp(
			$client_site_id,
			array(
				'key_state'       => self::KEY_ACTIVE,
				'key_rotated_at'  => bwx_forge_now(),
				// Same reasoning as issuing: the failure belonged to the old key.
				'last_error_code' => '',
				'last_error_at'   => 0,
			)
		);
	}

	/**
	 * Records a revocation.
	 *
	 * @param string $client_site_id Client site id.
	 * @return array<string, mixed>|null
	 */
	public static function note_key_revoked( string $client_site_id ): ?array {
		return self::stamp(
			$client_site_id,
			array(
				'key_state'      => self::KEY_REVOKED,
				'key_revoked_at' => bwx_forge_now(),
			)
		);
	}

	/**
	 * Records that a signed request from this site was accepted.
	 *
	 * @param string $site_id Registry site id.
	 * @return bool Whether there was an integration to stamp.
	 */
	public static function note_seen( string $site_id ): bool {
		$record = self::by_site_id( $site_id );

		if ( null === $record ) {
			return false;
		}

		return null !== self::stamp( $record['client_site_id'], array( 'last_seen_at' => bwx_forge_now() ) );
	}

	/**
	 * Records that a request claiming to be this site was refused.
	 *
	 * A site id nobody has registered stamps nothing: there is no record to
	 * write to, and creating one would let an unauthenticated caller make rows
	 * by guessing ids.
	 *
	 * @param string $site_id Registry site id.
	 * @param string $reason  Machine-readable reason.
	 * @return bool Whether there was an integration to stamp.
	 */
	public static function note_error( string $site_id, string $reason ): bool {
		$record = self::by_site_id( $site_id );

		if ( null === $record ) {
			return false;
		}

		$stamped = self::stamp(
			$record['client_site_id'],
			array(
				'last_error_code' => substr( $reason, 0, 64 ),
				'last_error_at'   => bwx_forge_now(),
			)
		);

		return null !== $stamped;
	}

	/**
	 * Records what a site said about itself.
	 *
	 * @param string               $site_id Registry site id.
	 * @param array<string, mixed> $report  Cleaned report values.
	 * @param int                  $signed_at When the site signed the report (Unix time); 0 for now.
	 * @return array<string, mixed>|false|null The record; null when the site has no integration (or was replaced); false when the plugin list could not be stored.
	 */
	public static function note_report( string $site_id, array $report, int $signed_at = 0 ): array|false|null {
		$record = self::by_site_id( $site_id );

		if ( null === $record ) {
			return null;
		}

		$changes = array( 'last_report_at' => bwx_forge_now() );

		foreach ( array( 'home_url', 'wp_version', 'php_version', 'plugin_version', 'mail_detail' ) as $field ) {
			if ( array_key_exists( $field, $report ) ) {
				$changes[ $field ] = (string) $report[ $field ];
			}
		}

		if ( array_key_exists( 'mail_capable', $report ) ) {
			$changes['mail_capable']    = (string) $report['mail_capable'];
			$changes['mail_checked_at'] = bwx_forge_now();
		}

		$stamped = self::stamp( $record['client_site_id'], $changes, $site_id );

		// A site on an older connector sends no list. That is not a site with no
		// plugins, so the last list stays.
		if ( null !== $stamped && isset( $report['plugins'] ) && is_array( $report['plugins'] ) ) {
			/*
			 * A signature may be dated a little ahead of this server's clock, and
			 * that would hold every later report back until the clock caught up.
			 * Nothing sent now was signed in the future.
			 */
			$now    = bwx_forge_now();
			$moment = $signed_at > 0 ? min( $signed_at, $now ) : $now;
			$saved  = self::save_plugins( $record, array_values( $report['plugins'] ), $moment );

			if ( null === $saved ) {
				return false;
			}

			if ( $saved ) {
				$stamped = self::for_site( $record['client_site_id'] );
			}
		}

		return $stamped;
	}

	/**
	 * Stores a site's plugin list unless one signed at the same moment or later is
	 * already stored (#718).
	 *
	 * Two reports can arrive out of order, and the older must not put back what
	 * the site has since changed: after a rollback the runner would read the old
	 * release as still live. The signed timestamp says which was sent later, and
	 * the comparison is in the statement so two reports landing together cannot
	 * both pass a check made beforehand. The stamp is whole seconds, so a second
	 * report in the same second as the stored one cannot be told apart from it and
	 * is left out; the site sends another soon enough.
	 *
	 * @param array<string, mixed>              $record    The integration the report is for.
	 * @param array<int, array<string, string>> $plugins   Cleaned plugin list.
	 * @param int                               $signed_at When the report was signed.
	 * @return bool|null True when stored, false when an equal or newer list was already there, null when the write failed.
	 */
	private static function save_plugins( array $record, array $plugins, int $signed_at ): ?bool {
		global $wpdb;

		$table = Schema::integrations_table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		$changed = $wpdb->query(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name cannot be a placeholder.
				"UPDATE {$table} SET plugins = %s, plugins_reported_at = %d, record_version = record_version + 1 WHERE client_site_id = %s AND registry_site_id = %s AND plugins_reported_at < %d",
				(string) wp_json_encode( $plugins ),
				$signed_at,
				$record['client_site_id'],
				$record['registry_site_id'],
				$signed_at
			)
		);

		return is_int( $changed ) ? $changed > 0 : null;
	}

	/**
	 * Writes a change and moves the record version on.
	 *
	 * @param string               $client_site_id Client site id.
	 * @param array<string, mixed> $changes        Columns to set.
	 * @param string               $only_if_site   When set, write only while this registry site id is still the one on the record.
	 * @return array<string, mixed>|null Null when nothing was written.
	 */
	private static function stamp( string $client_site_id, array $changes, string $only_if_site = '' ): ?array {
		global $wpdb;

		$changes['updated_at'] = bwx_forge_now();

		$where   = array( 'client_site_id' => $client_site_id );
		$formats = array( '%s' );

		/*
		 * A report can still be in flight when its site is replaced. Tying the
		 * write to the site that sent it stops the old install putting its plugin
		 * list back after the reset.
		 */
		if ( '' !== $only_if_site ) {
			$where['registry_site_id'] = $only_if_site;
			$formats[]                 = '%s';
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		$changed = $wpdb->update(
			Schema::integrations_table(),
			$changes,
			$where,
			Formats::for_row( $changes ),
			$formats
		);

		if ( false === $changed ) {
			return null;
		}

		// Nothing matched: the site was replaced while this was in flight. An
		// unchanged row also reports 0, so look before deciding.
		if ( 0 === $changed && '' !== $only_if_site && null === self::by_site_id( $only_if_site ) ) {
			return null;
		}

		$table = Schema::integrations_table();

		/*
		 * The version moves in its own statement rather than in the array above,
		 * so it is an increment of whatever is stored rather than of whatever
		 * this process last read. Two stamps arriving together both count.
		 */
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		$wpdb->query(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name cannot be a placeholder.
				"UPDATE {$table} SET record_version = record_version + 1 WHERE client_site_id = %s",
				$client_site_id
			)
		);

		return self::for_site( $client_site_id );
	}

	/**
	 * The stored plugin list, as a list of slug and version.
	 *
	 * @param mixed $stored The column: JSON, or null before any report.
	 * @return array<int, array{slug: string, version: string}>
	 */
	private static function plugins( $stored ): array {
		$list = is_string( $stored ) && '' !== $stored ? json_decode( $stored, true ) : array();

		return is_array( $list ) ? array_values( $list ) : array();
	}

	/**
	 * Turns a database row into the record the rest of the plugin uses, with the
	 * derived health state on it — nothing should ever have to work that out for
	 * itself.
	 *
	 * @param array<string, mixed> $row Row as stored.
	 * @return array<string, mixed>
	 */
	private static function hydrate( array $row ): array {
		$record = array(
			'id'                  => (string) $row['id'],
			'client_site_id'      => (string) $row['client_site_id'],
			'client_id'           => (string) $row['client_id'],
			'registry_site_id'    => (string) $row['registry_site_id'],
			'key_state'           => (string) $row['key_state'],
			'key_issued_at'       => (int) $row['key_issued_at'],
			'key_rotated_at'      => (int) $row['key_rotated_at'],
			'key_revoked_at'      => (int) $row['key_revoked_at'],
			'last_seen_at'        => (int) $row['last_seen_at'],
			'last_report_at'      => (int) $row['last_report_at'],
			'last_error_code'     => (string) $row['last_error_code'],
			'last_error_at'       => (int) $row['last_error_at'],
			'mail_capable'        => (string) $row['mail_capable'],
			'mail_checked_at'     => (int) $row['mail_checked_at'],
			'mail_detail'         => (string) $row['mail_detail'],
			'home_url'            => (string) $row['home_url'],
			'wp_version'          => (string) $row['wp_version'],
			'php_version'         => (string) $row['php_version'],
			'plugin_version'      => (string) $row['plugin_version'],
			'plugins'             => self::plugins( $row['plugins'] ?? null ),
			'plugins_reported_at' => (int) ( $row['plugins_reported_at'] ?? 0 ),
			'created_at'          => (int) $row['created_at'],
			'updated_at'          => (int) $row['updated_at'],
			'created_by'          => (int) $row['created_by'],
			'record_version'      => (int) $row['record_version'],
		);

		$record['health']       = Health::state( $record );
		$record['health_label'] = Health::label( $record['health'] );

		return $record;
	}
}
