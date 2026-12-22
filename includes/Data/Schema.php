<?php
/**
 * The plugin's own tables.
 *
 * @package Blueworx\Forge
 */

declare( strict_types = 1 );

namespace Blueworx\Forge\Data;

/**
 * Forge holds canonical records (ARCH-2), so it owns tables rather than option
 * blobs: scoping, the hour ledger and every later report need columns, indexes
 * and a WHERE clause.
 *
 * The version below is the schema's, not the plugin's. It is bumped whenever a
 * definition here changes, and that bump is what makes an existing site rebuild
 * its tables — activation alone would not, because a plugin updated in place
 * never runs it.
 */
final class Schema {

	/**
	 * The schema's own version. Bump on any change to definitions().
	 */
	public const VERSION = 61;

	/**
	 * Option holding the version a site has actually built.
	 */
	public const OPTION = 'bwx_forge_schema_version';

	/**
	 * The clients table's full name.
	 *
	 * @return string
	 */
	public static function clients_table(): string {
		global $wpdb;

		return $wpdb->prefix . 'bwx_forge_clients';
	}

	/**
	 * The client sites table's full name.
	 *
	 * @return string
	 */
	public static function sites_table(): string {
		global $wpdb;

		return $wpdb->prefix . 'bwx_forge_client_sites';
	}

	/**
	 * The site integrations table's full name.
	 *
	 * @return string
	 */
	public static function integrations_table(): string {
		global $wpdb;

		return $wpdb->prefix . 'bwx_forge_site_integrations';
	}

	/**
	 * The users table's full name.
	 *
	 * @return string
	 */
	public static function users_table(): string {
		global $wpdb;

		return $wpdb->prefix . 'bwx_forge_users';
	}

	/**
	 * The client contacts table's full name.
	 *
	 * @return string
	 */
	public static function contacts_table(): string {
		global $wpdb;

		return $wpdb->prefix . 'bwx_forge_client_contacts';
	}

	/**
	 * The memberships table's full name.
	 *
	 * @return string
	 */
	public static function memberships_table(): string {
		global $wpdb;

		return $wpdb->prefix . 'bwx_forge_memberships';
	}

	/**
	 * The work items table's full name.
	 *
	 * @return string
	 */
	public static function work_items_table(): string {
		global $wpdb;

		return $wpdb->prefix . 'bwx_forge_work_items';
	}

	/**
	 * The work events table's full name.
	 *
	 * @return string
	 */
	public static function work_events_table(): string {
		global $wpdb;

		return $wpdb->prefix . 'bwx_forge_work_events';
	}

	/**
	 * The gate records table's full name.
	 *
	 * @return string
	 */
	public static function gate_records_table(): string {
		global $wpdb;

		return $wpdb->prefix . 'bwx_forge_gate_records';
	}

	/**
	 * The work dependencies table's full name.
	 *
	 * @return string
	 */
	public static function dependencies_table(): string {
		global $wpdb;

		return $wpdb->prefix . 'bwx_forge_work_dependencies';
	}

	/**
	 * The request submissions table's full name.
	 *
	 * @return string
	 */
	public static function submissions_table(): string {
		global $wpdb;

		return $wpdb->prefix . 'bwx_forge_submissions';
	}

	/**
	 * The comments table's full name.
	 *
	 * @return string
	 */
	public static function comments_table(): string {
		global $wpdb;

		return $wpdb->prefix . 'bwx_forge_comments';
	}

	/**
	 * The availability patterns table's full name.
	 *
	 * @return string
	 */
	public static function availability_patterns_table(): string {
		global $wpdb;

		return $wpdb->prefix . 'bwx_forge_availability_patterns';
	}

	/**
	 * The unavailability table's full name.
	 *
	 * @return string
	 */
	public static function unavailability_table(): string {
		global $wpdb;

		return $wpdb->prefix . 'bwx_forge_unavailability';
	}

	/**
	 * The onboarding template versions table's full name.
	 *
	 * Global, and the only table here that is. A template is the studio's, not
	 * a client's: every site is assigned one of these and none of them owns it.
	 * So there is deliberately no client or site column, and anything reading
	 * this table is crossing the tenant boundary knowingly rather than by
	 * accident.
	 *
	 * @return string
	 */
	public static function onboarding_templates_table(): string {
		global $wpdb;

		return $wpdb->prefix . 'bwx_forge_onboarding_templates';
	}

	/**
	 * The onboarding template steps table's full name.
	 *
	 * @return string
	 */
	public static function onboarding_template_steps_table(): string {
		global $wpdb;

		return $wpdb->prefix . 'bwx_forge_onboarding_template_steps';
	}

	/**
	 * The site onboarding table's full name.
	 *
	 * @return string
	 */
	public static function site_onboarding_table(): string {
		global $wpdb;

		return $wpdb->prefix . 'bwx_forge_site_onboarding';
	}

	/**
	 * The onboarding steps table's full name.
	 *
	 * @return string
	 */
	public static function onboarding_steps_table(): string {
		global $wpdb;

		return $wpdb->prefix . 'bwx_forge_onboarding_steps';
	}

	/**
	 * The onboarding step events table's full name.
	 *
	 * @return string
	 */
	public static function onboarding_step_events_table(): string {
		global $wpdb;

		return $wpdb->prefix . 'bwx_forge_onboarding_step_events';
	}

	/**
	 * The onboarding evidence table's full name.
	 *
	 * @return string
	 */
	public static function onboarding_evidence_table(): string {
		global $wpdb;

		return $wpdb->prefix . 'bwx_forge_onboarding_evidence';
	}

	/**
	 * The site package periods table's full name.
	 *
	 * @return string
	 */
	public static function site_packages_table(): string {
		global $wpdb;

		return $wpdb->prefix . 'bwx_forge_site_packages';
	}

	/**
	 * The hour ledger table's full name.
	 *
	 * @return string
	 */
	public static function hour_ledger_table(): string {
		global $wpdb;

		return $wpdb->prefix . 'bwx_forge_hour_ledger';
	}

	/**
	 * The support package catalogue table's full name.
	 *
	 * @return string
	 */
	public static function packages_table(): string {
		global $wpdb;

		return $wpdb->prefix . 'bwx_forge_packages';
	}

	/**
	 * The package versions table's full name.
	 *
	 * @return string
	 */
	public static function package_versions_table(): string {
		global $wpdb;

		return $wpdb->prefix . 'bwx_forge_package_versions';
	}

	/**
	 * The support meeting series table's full name.
	 *
	 * @return string
	 */
	public static function meeting_series_table(): string {
		global $wpdb;

		return $wpdb->prefix . 'bwx_forge_meeting_series';
	}

	/**
	 * The meeting occurrences table's full name.
	 *
	 * @return string
	 */
	public static function meeting_occurrences_table(): string {
		global $wpdb;

		return $wpdb->prefix . 'bwx_forge_meeting_occurrences';
	}

	/**
	 * The meeting events table's full name.
	 *
	 * @return string
	 */
	public static function meeting_events_table(): string {
		global $wpdb;

		return $wpdb->prefix . 'bwx_forge_meeting_events';
	}

	/**
	 * The Slack people table's full name.
	 *
	 * @return string
	 */
	public static function slack_people_table(): string {
		global $wpdb;

		return $wpdb->prefix . 'bwx_forge_slack_people';
	}

	/**
	 * The staff roles table's full name.
	 *
	 * @return string
	 */
	public static function staff_roles_table(): string {
		global $wpdb;

		return $wpdb->prefix . 'bwx_forge_staff_roles';
	}

	/**
	 * The Slack events table's full name.
	 *
	 * @return string
	 */
	public static function slack_events_table(): string {
		global $wpdb;

		return $wpdb->prefix . 'bwx_forge_slack_events';
	}

	/**
	 * The connections table's full name.
	 *
	 * @return string
	 */
	public static function connections_table(): string {
		global $wpdb;

		return $wpdb->prefix . 'bwx_forge_connections';
	}

	/**
	 * The plan changes table's full name: what each move between support
	 * packages did to a site's hours, kept for its history.
	 *
	 * @return string
	 */
	public static function plan_changes_table(): string {
		global $wpdb;

		return $wpdb->prefix . 'bwx_forge_plan_changes';
	}

	/**
	 * The subscriptions table's full name.
	 *
	 * @return string
	 */
	public static function subscriptions_table(): string {
		global $wpdb;

		return $wpdb->prefix . 'bwx_forge_subscriptions';
	}

	/**
	 * The recurring sources table's full name.
	 *
	 * @return string
	 */
	public static function recurring_table(): string {
		global $wpdb;

		return $wpdb->prefix . 'bwx_forge_recurring';
	}

	/**
	 * The recurring occurrences table's full name.
	 *
	 * @return string
	 */
	public static function recurring_occurrences_table(): string {
		global $wpdb;

		return $wpdb->prefix . 'bwx_forge_recurring_occurrences';
	}

	/**
	 * The notification events table's full name.
	 *
	 * @return string
	 */
	public static function notification_events_table(): string {
		global $wpdb;

		return $wpdb->prefix . 'bwx_forge_notification_events';
	}

	/**
	 * The calendar dates table's full name: company days, birthdays,
	 * campaigns (2026-09-18).
	 *
	 * @return string
	 */
	public static function calendar_dates_table(): string {
		global $wpdb;

		return $wpdb->prefix . 'bwx_forge_calendar_dates';
	}

	/**
	 * People's Google Calendar connections (#606).
	 *
	 * @return string
	 */
	public static function google_connections_table(): string {
		global $wpdb;

		return $wpdb->prefix . 'bwx_forge_google_connections';
	}

	/**
	 * Meetings that came from Google Calendar (#606).
	 *
	 * @return string
	 */
	public static function google_meetings_table(): string {
		global $wpdb;

		return $wpdb->prefix . 'bwx_forge_google_meetings';
	}

	/**
	 * Who is on each meeting from Google Calendar (#606).
	 *
	 * @return string
	 */
	public static function google_people_table(): string {
		global $wpdb;

		return $wpdb->prefix . 'bwx_forge_google_people';
	}

	/**
	 * The client remembered for each recurring Google meeting (#657).
	 *
	 * @return string
	 */
	public static function google_series_table(): string {
		global $wpdb;

		return $wpdb->prefix . 'bwx_forge_google_series';
	}

	/**
	 * The GitHub repos connected to a client site (#680).
	 *
	 * @return string
	 */
	public static function github_repos_table(): string {
		global $wpdb;

		return $wpdb->prefix . 'bwx_forge_github_repos';
	}

	/**
	 * The link between a work item and its GitHub issue (#680).
	 *
	 * @return string
	 */
	public static function github_links_table(): string {
		global $wpdb;

		return $wpdb->prefix . 'bwx_forge_github_links';
	}

	/**
	 * Webhook deliveries already seen, so a repeat is ignored (#680).
	 *
	 * @return string
	 */
	public static function github_deliveries_table(): string {
		global $wpdb;

		return $wpdb->prefix . 'bwx_forge_github_deliveries';
	}

	/**
	 * What Forge still has to tell GitHub, and how each try went (#681).
	 *
	 * @return string
	 */
	public static function github_jobs_table(): string {
		global $wpdb;

		return $wpdb->prefix . 'bwx_forge_github_jobs';
	}

	/**
	 * Every table this plugin owns, as dbDelta-shaped CREATE statements.
	 *
	 * Its formatting is fussy in ways that are silent when broken: dbDelta wants
	 * two spaces after PRIMARY KEY, one field per line, no backticks around field
	 * names. Changing the whitespace here changes whether an upgrade happens at
	 * all.
	 *
	 * **A column added to an existing table needs a default, or it has to be
	 * nullable.** dbDelta adds it with ALTER TABLE, and a NOT NULL column with
	 * no default cannot be added to a table that already has rows — the ALTER
	 * fails, everything else in the upgrade succeeds, and the site is recorded
	 * as current with one column missing. That is why `detail` below is NULL
	 * rather than NOT NULL: a `text` column cannot carry a default on MySQL 5.7,
	 * so nullable is the only way to add one later. Found by adding it and
	 * watching every write to that table fail.
	 *
	 * @return array<string, string> Table name to statement.
	 */
	public static function definitions(): array {
		global $wpdb;

		$collate = $wpdb->get_charset_collate();

		$clients      = self::clients_table();
		$sites        = self::sites_table();
		$integrations = self::integrations_table();
		$users        = self::users_table();
		$memberships  = self::memberships_table();
		$work_items   = self::work_items_table();
		$work_events  = self::work_events_table();
		$gate_records = self::gate_records_table();
		$comments     = self::comments_table();
		$contacts     = self::contacts_table();
		$dependencies = self::dependencies_table();
		$submissions  = self::submissions_table();
		$patterns     = self::availability_patterns_table();
		$unavailable  = self::unavailability_table();

		$templates       = self::onboarding_templates_table();
		$template_steps  = self::onboarding_template_steps_table();
		$site_onboarding = self::site_onboarding_table();
		$steps           = self::onboarding_steps_table();
		$step_events     = self::onboarding_step_events_table();
		$evidence        = self::onboarding_evidence_table();

		$notifications = self::notification_events_table();

		$packages         = self::packages_table();
		$package_versions = self::package_versions_table();
		$ledger           = self::hour_ledger_table();
		$site_packages    = self::site_packages_table();
		$plan_changes     = self::plan_changes_table();
		$meeting_series   = self::meeting_series_table();
		$occurrences      = self::meeting_occurrences_table();
		$meeting_events   = self::meeting_events_table();
		$recurring        = self::recurring_table();
		$occurrences_rec  = self::recurring_occurrences_table();
		$connections      = self::connections_table();
		$subscriptions    = self::subscriptions_table();
		$slack_people     = self::slack_people_table();
		$slack_events     = self::slack_events_table();
		$staff_roles      = self::staff_roles_table();
		$calendar_dates   = self::calendar_dates_table();

		$gcal_links    = self::google_connections_table();
		$gcal_meetings = self::google_meetings_table();
		$gcal_people   = self::google_people_table();
		$gcal_series   = self::google_series_table();

		$github_repos      = self::github_repos_table();
		$github_links      = self::github_links_table();
		$github_deliveries = self::github_deliveries_table();
		$github_jobs       = self::github_jobs_table();

		return array(
			$clients           => "CREATE TABLE {$clients} (
	id varchar(32) NOT NULL,
	display_name varchar(191) NOT NULL,
	legal_name varchar(191) NOT NULL DEFAULT '',
	status varchar(20) NOT NULL DEFAULT 'active',
	timezone varchar(64) NOT NULL DEFAULT 'UTC',
	email_domains text NOT NULL,
	staff_all tinyint(1) NOT NULL DEFAULT 0,
	contact_email varchar(191) NOT NULL DEFAULT '',
	created_at bigint(20) unsigned NOT NULL DEFAULT 0,
	updated_at bigint(20) unsigned NOT NULL DEFAULT 0,
	created_by bigint(20) unsigned NOT NULL DEFAULT 0,
	record_version int(11) unsigned NOT NULL DEFAULT 1,
	PRIMARY KEY  (id),
	KEY status (status)
) {$collate};",
			$sites             => "CREATE TABLE {$sites} (
	id varchar(32) NOT NULL,
	client_id varchar(32) NOT NULL,
	name varchar(191) NOT NULL,
	url varchar(255) NOT NULL DEFAULT '',
	status varchar(20) NOT NULL DEFAULT 'active',
	created_at bigint(20) unsigned NOT NULL DEFAULT 0,
	updated_at bigint(20) unsigned NOT NULL DEFAULT 0,
	created_by bigint(20) unsigned NOT NULL DEFAULT 0,
	record_version int(11) unsigned NOT NULL DEFAULT 1,
	PRIMARY KEY  (id),
	KEY client_id (client_id),
	KEY status (status)
) {$collate};",

			/*
			 * The signing key is deliberately absent. ARCH-6 keeps it in
			 * Sites\Registry, issued once and never read back; this table is
			 * what the studio knows *about* the connection, not the credential
			 * itself.
			 *
			 * `registry_site_id` is that awkward name for a reason. WordPress
			 * core declares a global column-name-to-format map in
			 * wp-includes/load.php, and `site_id` is in it as '%d' — so a
			 * column called site_id has every $wpdb->insert() and ->update()
			 * cast to an integer whatever its declared type, storing 0 and
			 * reporting success. Do not rename it back.
			 */
			$integrations      => "CREATE TABLE {$integrations} (
	id varchar(32) NOT NULL,
	client_site_id varchar(32) NOT NULL,
	client_id varchar(32) NOT NULL,
	registry_site_id varchar(32) NOT NULL DEFAULT '',
	key_state varchar(20) NOT NULL DEFAULT 'unissued',
	key_issued_at bigint(20) unsigned NOT NULL DEFAULT 0,
	key_rotated_at bigint(20) unsigned NOT NULL DEFAULT 0,
	key_revoked_at bigint(20) unsigned NOT NULL DEFAULT 0,
	last_seen_at bigint(20) unsigned NOT NULL DEFAULT 0,
	last_report_at bigint(20) unsigned NOT NULL DEFAULT 0,
	last_error_code varchar(64) NOT NULL DEFAULT '',
	last_error_at bigint(20) unsigned NOT NULL DEFAULT 0,
	mail_capable varchar(20) NOT NULL DEFAULT 'unknown',
	mail_checked_at bigint(20) unsigned NOT NULL DEFAULT 0,
	mail_detail varchar(191) NOT NULL DEFAULT '',
	home_url varchar(255) NOT NULL DEFAULT '',
	wp_version varchar(32) NOT NULL DEFAULT '',
	php_version varchar(32) NOT NULL DEFAULT '',
	plugin_version varchar(32) NOT NULL DEFAULT '',
	plugins longtext DEFAULT NULL,
	plugins_reported_at bigint(20) unsigned NOT NULL DEFAULT 0,
	created_at bigint(20) unsigned NOT NULL DEFAULT 0,
	updated_at bigint(20) unsigned NOT NULL DEFAULT 0,
	created_by bigint(20) unsigned NOT NULL DEFAULT 0,
	record_version int(11) unsigned NOT NULL DEFAULT 1,
	PRIMARY KEY  (id),
	UNIQUE KEY client_site_id (client_site_id),
	KEY client_id (client_id),
	KEY registry_site_id (registry_site_id)
) {$collate};",

			/*
			 * One person, one row, whatever number of clients they work with
			 * (AUTH-6). The unique index on the address is what makes that true
			 * rather than intended — without it, the second invitation to
			 * somebody who already has an account quietly creates a second
			 * person, and capacity counts them twice for ever after.
			 */
			$users             => "CREATE TABLE {$users} (
	id varchar(32) NOT NULL,
	email varchar(191) NOT NULL,
	display_name varchar(191) NOT NULL,
	status varchar(20) NOT NULL DEFAULT 'active',
	grants varchar(191) NOT NULL DEFAULT '',
	wp_user_id bigint(20) unsigned NOT NULL DEFAULT 0,
	is_agent tinyint(1) NOT NULL DEFAULT 0,
	created_at bigint(20) unsigned NOT NULL DEFAULT 0,
	updated_at bigint(20) unsigned NOT NULL DEFAULT 0,
	created_by bigint(20) unsigned NOT NULL DEFAULT 0,
	record_version int(11) unsigned NOT NULL DEFAULT 1,
	PRIMARY KEY  (id),
	UNIQUE KEY email (email),
	KEY wp_user_id (wp_user_id),
	KEY status (status)
) {$collate};",

			/*
			 * #103. One row per "this work waits for that work".
			 *
			 * A row rather than a column on the item, because an item can wait
			 * on any number of things and a column would hold one. The site is
			 * carried so the tenant boundary applies without a join: a
			 * dependency across two sites would make an item reachable from two
			 * tenants at once, which is exactly what ARCH-3 exists to prevent.
			 *
			 * The unique index is the honest kind of duplicate prevention —
			 * saying the same thing twice is not two dependencies.
			 */
			$dependencies      => "CREATE TABLE {$dependencies} (
	id varchar(32) NOT NULL,
	item_id varchar(32) NOT NULL,
	depends_on_id varchar(32) NOT NULL,
	client_site_id varchar(32) NOT NULL,
	created_at bigint(20) unsigned NOT NULL DEFAULT 0,
	created_by bigint(20) unsigned NOT NULL DEFAULT 0,
	PRIMARY KEY  (id),
	UNIQUE KEY item_depends_on (item_id,depends_on_id),
	KEY depends_on_id (depends_on_id),
	KEY client_site_id (client_site_id)
) {$collate};",

			/*
			 * #95. Who our current contact is for a client, as a row with a
			 * start and an end rather than a column on the client.
			 *
			 * A column would answer "who is it now" and nothing else. The
			 * requirement is that history is not lost when it changes, so each
			 * assignment is appended and the current contact is the latest row.
			 * Nothing here is ever updated, which is why there is no version and
			 * no updated_at: this is a record of what happened, not a record of
			 * how things are.
			 *
			 * An empty user_id is a real answer — the contact left and nobody
			 * has been named yet. That state has to be storable, or a client
			 * with no contact is indistinguishable from a client whose contact
			 * was never set, and #95 asks for one of those to be flagged.
			 */
			$contacts          => "CREATE TABLE {$contacts} (
	id varchar(32) NOT NULL,
	client_id varchar(32) NOT NULL,
	user_id varchar(32) NOT NULL DEFAULT '',
	started_at bigint(20) unsigned NOT NULL DEFAULT 0,
	created_at bigint(20) unsigned NOT NULL DEFAULT 0,
	created_by bigint(20) unsigned NOT NULL DEFAULT 0,
	PRIMARY KEY  (id),
	KEY client_started (client_id,started_at),
	KEY user_id (user_id)
) {$collate};",

			/*
			 * The join, and the only place an access role lives. An empty
			 * client_site_id means every site under the client; a named one
			 * means that site alone. The unique index across the three is what
			 * stops one person holding two roles in one place, which #91 would
			 * then have to choose between.
			 */
			$memberships       => "CREATE TABLE {$memberships} (
	id varchar(32) NOT NULL,
	user_id varchar(32) NOT NULL,
	client_id varchar(32) NOT NULL,
	client_site_id varchar(32) NOT NULL DEFAULT '',
	role varchar(32) NOT NULL,
	grants varchar(191) NOT NULL DEFAULT '',
	status varchar(20) NOT NULL DEFAULT 'active',
	created_at bigint(20) unsigned NOT NULL DEFAULT 0,
	updated_at bigint(20) unsigned NOT NULL DEFAULT 0,
	created_by bigint(20) unsigned NOT NULL DEFAULT 0,
	record_version int(11) unsigned NOT NULL DEFAULT 1,
	PRIMARY KEY  (id),
	UNIQUE KEY user_client_site (user_id,client_id,client_site_id),
	KEY client_id (client_id),
	KEY client_site_id (client_site_id),
	KEY status (status)
) {$collate};",

			/*
			 * One table for all four rungs of WORK-1, because the hierarchy is a
			 * parent reference and the rung is a column — which is what lets a
			 * level be skipped and lets a Bug hang anywhere or nowhere. Five
			 * tables would make "skip a level" a schema change.
			 *
			 * `stage` is written only by the transition service. Nothing else
			 * has any business setting it, and Work\Validate refuses an edit
			 * that names it.
			 */
			$work_items        => "CREATE TABLE {$work_items} (
	id varchar(32) NOT NULL,
	client_site_id varchar(32) NOT NULL,
	client_id varchar(32) NOT NULL,
	parent_id varchar(32) NOT NULL DEFAULT '',
	review_of varchar(32) NOT NULL DEFAULT '',
	level varchar(20) NOT NULL,
	work_type varchar(20) NOT NULL,
	title varchar(191) NOT NULL,
	problem text NOT NULL,
	scope text NOT NULL,
	non_goals text NOT NULL,
	requirements text NOT NULL,
	acceptance_criteria text NOT NULL,
	references_text text NOT NULL,
	design_url varchar(2000) NOT NULL DEFAULT '',
	test_description text NULL,
	test_steps text NULL,
	links text NULL,
	images text NULL,
	documents text NULL,
	checklist text NULL,
	assignees text NULL,
	ticks text NULL,
	hours_each decimal(8,2) NOT NULL DEFAULT 0,
	stage varchar(32) NOT NULL DEFAULT 'future-idea',
	prior_stage varchar(32) NOT NULL DEFAULT '',
	blocked_at bigint(20) unsigned NOT NULL DEFAULT 0,
	blocked_elapsed bigint(20) unsigned NOT NULL DEFAULT 0,
	blocked_on_client tinyint(1) NOT NULL DEFAULT 0,
	terminal_outcome varchar(20) NOT NULL DEFAULT '',
	duplicate_of varchar(32) NOT NULL DEFAULT '',
	archived tinyint(1) NOT NULL DEFAULT 0,
	review_attempt int(11) unsigned NOT NULL DEFAULT 1,
	primary_user_id varchar(32) NOT NULL DEFAULT '',
	designer_id varchar(32) NOT NULL DEFAULT '',
	reviewer_id varchar(32) NOT NULL DEFAULT '',
	deliverer_id varchar(32) NOT NULL DEFAULT '',
	reviewer_substitute_id varchar(32) NOT NULL DEFAULT '',
	deliverer_substitute_id varchar(32) NOT NULL DEFAULT '',
	cycle int(11) unsigned NOT NULL DEFAULT 1,
	self_reviewed tinyint(1) NOT NULL DEFAULT 0,
	override_used tinyint(1) NOT NULL DEFAULT 0,
	override_reason varchar(191) NOT NULL DEFAULT '',
	capacity_override_used tinyint(1) NOT NULL DEFAULT 0,
	capacity_override_reason varchar(191) NOT NULL DEFAULT '',
	commercial_class varchar(20) NOT NULL DEFAULT 'unclassified',
	delivered_by_forge tinyint(1) NOT NULL DEFAULT 0,
	priority varchar(20) NOT NULL DEFAULT '',
	design_target varchar(10) NOT NULL DEFAULT '',
	planned_start varchar(10) NOT NULL DEFAULT '',
	planned_due varchar(10) NOT NULL DEFAULT '',
	review_target varchar(10) NOT NULL DEFAULT '',
	release_target varchar(10) NOT NULL DEFAULT '',
	spread_time tinyint(1) NOT NULL DEFAULT 0,
	remaining_estimate decimal(8,2) NOT NULL DEFAULT 0,
	hours_primary decimal(8,2) NOT NULL DEFAULT 0,
	hours_designer decimal(8,2) NOT NULL DEFAULT 0,
	hours_review decimal(8,2) NOT NULL DEFAULT 0,
	hours_delivery decimal(8,2) NOT NULL DEFAULT 0,
	release_method varchar(20) NOT NULL DEFAULT '',
	release_destination varchar(191) NOT NULL DEFAULT '',
	recurring_id varchar(32) NOT NULL DEFAULT '',
	github_repo varchar(191) NOT NULL DEFAULT '',
	client_confirmed_at bigint(20) unsigned NOT NULL DEFAULT 0,
	client_confirmed_by bigint(20) unsigned NOT NULL DEFAULT 0,
	created_at bigint(20) unsigned NOT NULL DEFAULT 0,
	updated_at bigint(20) unsigned NOT NULL DEFAULT 0,
	created_by bigint(20) unsigned NOT NULL DEFAULT 0,
	record_version int(11) unsigned NOT NULL DEFAULT 1,
	PRIMARY KEY  (id),
	KEY client_site_id (client_site_id),
	KEY client_id (client_id),
	KEY parent_id (parent_id),
	KEY stage (stage),
	KEY level (level),
	KEY archived (archived),
	KEY terminal_outcome (terminal_outcome),
	KEY recurring_id (recurring_id)
) {$collate};",

			/*
			 * What a client asked for, kept as they asked it (REQ-1, #129).
			 *
			 * Separate from work items rather than an early stage of one,
			 * because a question has no commercial life. Work has packages,
			 * hours and gates; "could we have a booking form" has none of
			 * those, and a client with no support package may still ask.
			 *
			 * The submitted text is never updated. converted_item_id is the
			 * two-way link to whatever the request became, and is indexed
			 * because the client's own status view reads it the other way
			 * round — from the work back to what was asked.
			 */
			$submissions       => "CREATE TABLE {$submissions} (
	id varchar(32) NOT NULL,
	client_site_id varchar(32) NOT NULL,
	client_id varchar(32) NOT NULL,
	type varchar(20) NOT NULL DEFAULT 'request',
	title varchar(191) NOT NULL,
	description text NOT NULL,
	desired_outcome text NOT NULL,
	evidence text NOT NULL,
	submitted_by varchar(191) NOT NULL DEFAULT '',
	intake_state varchar(20) NOT NULL DEFAULT 'received',
	response text NOT NULL,
	converted_item_id varchar(32) NOT NULL DEFAULT '',
	created_at bigint(20) unsigned NOT NULL DEFAULT 0,
	updated_at bigint(20) unsigned NOT NULL DEFAULT 0,
	decided_at bigint(20) unsigned NOT NULL DEFAULT 0,
	created_by bigint(20) unsigned NOT NULL DEFAULT 0,
	record_version int(11) unsigned NOT NULL DEFAULT 1,
	PRIMARY KEY  (id),
	KEY client_site_id (client_site_id),
	KEY client_id (client_id),
	KEY intake_state (intake_state),
	KEY converted_item_id (converted_item_id)
) {$collate};",

			/*
			 * Append-only. #99 expands this into the full changelog; it exists
			 * now because #106 promises a move is recorded atomically, and that
			 * is not true without somewhere for the record to go.
			 */
			$work_events       => "CREATE TABLE {$work_events} (
	id varchar(32) NOT NULL,
	item_id varchar(32) NOT NULL,
	client_site_id varchar(32) NOT NULL,
	action varchar(40) NOT NULL,
	from_stage varchar(32) NOT NULL DEFAULT '',
	to_stage varchar(32) NOT NULL DEFAULT '',
	gate varchar(40) NOT NULL DEFAULT '',
	outcome varchar(20) NOT NULL DEFAULT '',
	via varchar(20) NOT NULL DEFAULT '',
	field varchar(64) NOT NULL DEFAULT '',
	previous_value varchar(191) NOT NULL DEFAULT '',
	new_value varchar(191) NOT NULL DEFAULT '',
	source_interface varchar(20) NOT NULL DEFAULT '',
	timezone varchar(64) NOT NULL DEFAULT '',
	reason varchar(191) NOT NULL DEFAULT '',
	detail text NULL,
	cycle int(11) unsigned NOT NULL DEFAULT 1,
	attempt int(11) unsigned NOT NULL DEFAULT 1,
	actor bigint(20) unsigned NOT NULL DEFAULT 0,
	occurred_at bigint(20) unsigned NOT NULL DEFAULT 0,
	PRIMARY KEY  (id),
	KEY item_id (item_id),
	KEY client_site_id (client_site_id),
	KEY occurred_at (occurred_at)
) {$collate};",

			/*
			 * One row per gate requirement somebody has satisfied (#105). The
			 * actor and the completion time have no default, for the reason
			 * Work\GateRecords refuses to write without them: a completion with
			 * nobody's name on it proves nothing afterwards, which is the only
			 * time anybody reads one.
			 *
			 * Scoped by cycle and attempt rather than replaced. A failed review
			 * starts a new attempt and the earlier one stays exactly where it
			 * is — #108 requires it preserved, and deleting the old records to
			 * "reset" the gate is the obvious implementation and the wrong one.
			 */
			$gate_records      => "CREATE TABLE {$gate_records} (
	id varchar(32) NOT NULL,
	item_id varchar(32) NOT NULL,
	client_site_id varchar(32) NOT NULL,
	gate varchar(40) NOT NULL,
	requirement varchar(60) NOT NULL,
	value text NOT NULL,
	evidence text NOT NULL,
	cycle int(11) unsigned NOT NULL DEFAULT 1,
	attempt int(11) unsigned NOT NULL DEFAULT 1,
	actor bigint(20) unsigned NOT NULL,
	completed_at bigint(20) unsigned NOT NULL,
	PRIMARY KEY  (id),
	KEY item_id (item_id),
	KEY client_site_id (client_site_id),
	KEY requirement (requirement)
) {$collate};",

			/*
			 * Discussion and evidence on a work item (#100).
			 *
			 * `visibility` is this table's entire security surface. An internal
			 * note and a client-visible comment are the same shape and differ by
			 * one column, so every read filters on it and no caller is handed a
			 * query it could widen.
			 *
			 * `author_site` is how a contribution from a client's own site is
			 * attributed (#133). It is not a second way of saying who wrote
			 * something — `author` is a WordPress user on *our* install, and a
			 * person typing on their own site has no account here. So the two
			 * are different facts and both are stored: exactly one of them is
			 * set on any row, and which one says which side of the connection
			 * the words came from. Folding the client's site id into `author`
			 * would have meant a number that means a user id on some rows and
			 * something else on others.
			 *
			 * `answers` links a client's reply to the question it answers, so
			 * "has anybody come back on this" is a query rather than a person
			 * reading a thread (AUTH-2's information requests).
			 */
			$comments          => "CREATE TABLE {$comments} (
	id varchar(32) NOT NULL,
	item_id varchar(32) NOT NULL,
	client_site_id varchar(32) NOT NULL,
	client_id varchar(32) NOT NULL,
	kind varchar(20) NOT NULL DEFAULT 'comment',
	visibility varchar(20) NOT NULL DEFAULT 'internal',
	body text NOT NULL,
	url varchar(255) NOT NULL DEFAULT '',
	author bigint(20) unsigned NOT NULL,
	author_name varchar(191) NOT NULL DEFAULT '',
	author_site varchar(32) NOT NULL DEFAULT '',
	answers varchar(32) NOT NULL DEFAULT '',
	created_at bigint(20) unsigned NOT NULL,
	PRIMARY KEY  (id),
	KEY item_id (item_id),
	KEY client_site_id (client_site_id),
	KEY visibility (visibility),
	KEY answers (answers)
) {$collate};",

			/*
			 * #136, CAP-1. What somebody's working week is, from a date.
			 *
			 * Effective-dated rather than a single editable row, because hours
			 * change and history must not change with them. Somebody who went
			 * to four days in March was full time in February, and a capacity
			 * figure for February that quietly recalculates itself the moment
			 * their hours are edited is worse than no figure — it disagrees
			 * with what was decided at the time and nothing says why.
			 *
			 * A row is a weekly pattern rather than seven rows, because a week
			 * is the unit people actually state their hours in, and the seven
			 * days are always set together.
			 *
			 * Append-only, and there is no unique index on the person and date.
			 * Correcting hours writes another row rather than editing the one
			 * that was wrong: a table whose entire purpose is that history does
			 * not change is the last place to erase what was previously
			 * believed. The latest row wins when two share an effective date,
			 * which is what makes a correction a correction.
			 */
			$patterns          => "CREATE TABLE {$patterns} (
	id varchar(32) NOT NULL,
	user_id varchar(32) NOT NULL,
	effective_from varchar(10) NOT NULL,
	effective_to varchar(10) NULL,
	hours_mon decimal(5,2) NOT NULL DEFAULT 0,
	hours_tue decimal(5,2) NOT NULL DEFAULT 0,
	hours_wed decimal(5,2) NOT NULL DEFAULT 0,
	hours_thu decimal(5,2) NOT NULL DEFAULT 0,
	hours_fri decimal(5,2) NOT NULL DEFAULT 0,
	hours_sat decimal(5,2) NOT NULL DEFAULT 0,
	hours_sun decimal(5,2) NOT NULL DEFAULT 0,
	note varchar(191) NOT NULL DEFAULT '',
	created_at bigint(20) unsigned NOT NULL DEFAULT 0,
	created_by bigint(20) unsigned NOT NULL DEFAULT 0,
	PRIMARY KEY  (id),
	KEY user_effective (user_id, effective_from)
) {$collate};",

			/*
			 * #136, CAP-1. Dated time somebody is not available for.
			 *
			 * Leave, and anything else that takes a day out. Whole days: the
			 * decision says dated records, and a half day is expressible as an
			 * hours change if it ever needs to be. Both ends are inclusive,
			 * because "off from the 3rd to the 7th" is five days to everyone
			 * who says it.
			 *
			 * No unique index. Two records covering the same day is not a
			 * mistake to prevent — it is somebody on leave during a shutdown —
			 * and the calculation takes a day out once however many records
			 * cover it.
			 */
			$unavailable       => "CREATE TABLE {$unavailable} (
	id varchar(32) NOT NULL,
	user_id varchar(32) NOT NULL,
	starts_on varchar(10) NOT NULL,
	ends_on varchar(10) NOT NULL,
	kind varchar(20) NOT NULL DEFAULT 'leave',
	note varchar(191) NOT NULL DEFAULT '',
	created_at bigint(20) unsigned NOT NULL DEFAULT 0,
	created_by bigint(20) unsigned NOT NULL DEFAULT 0,
	PRIMARY KEY  (id),
	KEY user_dates (user_id, starts_on, ends_on)
) {$collate};",

			/*
			 * #159, ONB-1. One version of the launch checklist.
			 *
			 * A version is draft or published, and **published is for ever**.
			 * That is the whole reason a site's assignment (#160) is worth
			 * anything: a client's checklist points at a version, and a version
			 * that could be edited underneath them would make the pointer a
			 * lie. Editing a published version opens a draft copy, which
			 * becomes the next version when it is published.
			 */
			$templates         => "CREATE TABLE {$templates} (
	id varchar(32) NOT NULL,
	version smallint(5) unsigned NOT NULL DEFAULT 0,
	name varchar(191) NOT NULL DEFAULT '',
	status varchar(20) NOT NULL DEFAULT 'draft',
	published_at bigint(20) unsigned NOT NULL DEFAULT 0,
	published_by bigint(20) unsigned NOT NULL DEFAULT 0,
	created_at bigint(20) unsigned NOT NULL DEFAULT 0,
	updated_at bigint(20) unsigned NOT NULL DEFAULT 0,
	created_by bigint(20) unsigned NOT NULL DEFAULT 0,
	record_version bigint(20) unsigned NOT NULL DEFAULT 1,
	PRIMARY KEY  (id),
	KEY status_version (status, version)
) {$collate};",

			/*
			 * #159. One step, as the template defines it.
			 *
			 * `depends_on` names other template steps in the same version,
			 * comma separated. A join table would be tidier and would buy
			 * nothing: a version cannot change once published, so these
			 * references can never come to dangle, and nothing ever queries
			 * backwards from a dependency to the steps that named it.
			 */
			$template_steps    => "CREATE TABLE {$template_steps} (
	id varchar(32) NOT NULL,
	template_id varchar(32) NOT NULL,
	section varchar(20) NOT NULL DEFAULT 'foundations',
	category varchar(100) NOT NULL DEFAULT '',
	title varchar(191) NOT NULL DEFAULT '',
	description text NOT NULL,
	owner_side varchar(10) NOT NULL DEFAULT 'client',
	optional tinyint(1) NOT NULL DEFAULT 0,
	launch_critical tinyint(1) NOT NULL DEFAULT 0,
	allows_not_applicable tinyint(1) NOT NULL DEFAULT 0,
	depends_on text NOT NULL,
	position smallint(5) unsigned NOT NULL DEFAULT 0,
	created_at bigint(20) unsigned NOT NULL DEFAULT 0,
	updated_at bigint(20) unsigned NOT NULL DEFAULT 0,
	created_by bigint(20) unsigned NOT NULL DEFAULT 0,
	record_version bigint(20) unsigned NOT NULL DEFAULT 1,
	PRIMARY KEY  (id),
	KEY template_position (template_id, position)
) {$collate};",

			/*
			 * #160. Which version a site was given, and when.
			 *
			 * The version is recorded here as well as being copied into the
			 * steps, so "which checklist did this client actually get" is still
			 * answerable long after their own steps have diverged from it.
			 *
			 * One per site, enforced by the index rather than by whoever calls:
			 * a second assignment would silently give a client two checklists
			 * and no way to say which one counts.
			 */
			$site_onboarding   => "CREATE TABLE {$site_onboarding} (
	id varchar(32) NOT NULL,
	client_site_id varchar(32) NOT NULL,
	client_id varchar(32) NOT NULL,
	template_id varchar(32) NOT NULL,
	template_version smallint(5) unsigned NOT NULL DEFAULT 0,
	assigned_at bigint(20) unsigned NOT NULL DEFAULT 0,
	assigned_by bigint(20) unsigned NOT NULL DEFAULT 0,
	PRIMARY KEY  (id),
	UNIQUE KEY one_per_site (client_site_id)
) {$collate};",

			/*
			 * #161, ONB-3. A live step on a client's checklist.
			 *
			 * **There is no credential column, and that absence is the
			 * enforcement.** ONB-3 says Forge stores who the provider is, which
			 * account, what access was asked for and whether it was verified —
			 * never the secret itself. A rule written in a controller can be
			 * forgotten by the next caller; a column that does not exist cannot
			 * be written to by anybody.
			 *
			 * No `overdue` column either. It is worked out from `due_on`
			 * against today by Onboarding\Statuses, because a stored one needs
			 * a nightly sweep and is wrong in between.
			 */
			$steps             => "CREATE TABLE {$steps} (
	id varchar(32) NOT NULL,
	site_onboarding_id varchar(32) NOT NULL,
	client_site_id varchar(32) NOT NULL,
	template_step_id varchar(32) NOT NULL,
	section varchar(20) NOT NULL DEFAULT 'foundations',
	title varchar(191) NOT NULL DEFAULT '',
	status varchar(20) NOT NULL DEFAULT 'not-started',
	owner_side varchar(10) NOT NULL DEFAULT 'client',
	owner_id varchar(32) NOT NULL DEFAULT '',
	reviewer_id varchar(32) NOT NULL DEFAULT '',
	launch_critical tinyint(1) NOT NULL DEFAULT 0,
	optional tinyint(1) NOT NULL DEFAULT 0,
	allows_not_applicable tinyint(1) NOT NULL DEFAULT 0,
	due_on varchar(10) NOT NULL DEFAULT '',
	response text NOT NULL,
	provider varchar(191) NOT NULL DEFAULT '',
	account_identifier varchar(191) NOT NULL DEFAULT '',
	account_owner varchar(191) NOT NULL DEFAULT '',
	access_role varchar(100) NOT NULL DEFAULT '',
	invitation_status varchar(20) NOT NULL DEFAULT '',
	verification_outcome varchar(20) NOT NULL DEFAULT '',
	position smallint(5) unsigned NOT NULL DEFAULT 0,
	created_at bigint(20) unsigned NOT NULL DEFAULT 0,
	updated_at bigint(20) unsigned NOT NULL DEFAULT 0,
	created_by bigint(20) unsigned NOT NULL DEFAULT 0,
	record_version bigint(20) unsigned NOT NULL DEFAULT 1,
	PRIMARY KEY  (id),
	KEY site_position (client_site_id, position),
	KEY site_status (client_site_id, status)
) {$collate};",

			/*
			 * #161. What happened to a step, and who did it.
			 *
			 * Its own table rather than the work changelog: an onboarding step
			 * is not a work item, has no cycle or review attempt, and putting
			 * it in the work events table would leave an `item_id` that
			 * sometimes means a work item and sometimes does not — which every
			 * reader of that table would then have to know about.
			 *
			 * Nothing here is ever edited or deleted. A correction is a further
			 * entry, as everywhere else in this product.
			 */
			$step_events       => "CREATE TABLE {$step_events} (
	id varchar(32) NOT NULL,
	step_id varchar(32) NOT NULL,
	client_site_id varchar(32) NOT NULL,
	action varchar(30) NOT NULL DEFAULT '',
	from_status varchar(20) NOT NULL DEFAULT '',
	to_status varchar(20) NOT NULL DEFAULT '',
	reason text NOT NULL,
	actor bigint(20) unsigned NOT NULL DEFAULT 0,
	actor_site varchar(32) NOT NULL DEFAULT '',
	source_interface varchar(20) NOT NULL DEFAULT '',
	occurred_at bigint(20) unsigned NOT NULL DEFAULT 0,
	PRIMARY KEY  (id),
	KEY step_time (step_id, occurred_at)
) {$collate};",

			/*
			 * #168. A file attached to an onboarding step.
			 *
			 * `client_site_id` is on the row rather than reached through the
			 * step, and every read names it. Tenant isolation is then a WHERE
			 * clause instead of a check somebody has to remember to write, and
			 * a caller holding only an id gets nothing back.
			 *
			 * `stored_name` is the only thing that touches the filesystem, and
			 * the uploader never chooses it. `original_name` is a label shown
			 * beside a download and is read as a path by nothing.
			 *
			 * Append-only. Replacing evidence writes another row and leaves the
			 * first, which is what makes the submission history worth reading.
			 * `retention_until` records when a documented manual deletion
			 * becomes permitted (NOTIF-5) — nothing acts on it automatically,
			 * because a purge running through records with audit history is the
			 * foot-gun that decision exists to refuse.
			 */
			$evidence          => "CREATE TABLE {$evidence} (
	id varchar(32) NOT NULL,
	step_id varchar(32) NOT NULL,
	client_site_id varchar(32) NOT NULL,
	client_id varchar(32) NOT NULL DEFAULT '',
	original_name varchar(191) NOT NULL DEFAULT '',
	stored_name varchar(191) NOT NULL DEFAULT '',
	mime_type varchar(100) NOT NULL DEFAULT '',
	size_bytes bigint(20) unsigned NOT NULL DEFAULT 0,
	checksum varchar(64) NOT NULL DEFAULT '',
	uploaded_by bigint(20) unsigned NOT NULL DEFAULT 0,
	uploaded_site varchar(32) NOT NULL DEFAULT '',
	source_interface varchar(20) NOT NULL DEFAULT '',
	uploaded_at bigint(20) unsigned NOT NULL DEFAULT 0,
	retention_until bigint(20) unsigned NOT NULL DEFAULT 0,
	PRIMARY KEY  (id),
	KEY step_site (step_id, client_site_id),
	KEY site_time (client_site_id, uploaded_at)
) {$collate};",

			/*
			 * #146, COMM-1. A site's commercial position, as a run of dated periods.
			 *
			 * One row per period rather than one per assignment, and that is the
			 * whole design. "What was this client entitled to on the fourteenth
			 * of March" is then a question with one answer and no reasoning
			 * behind it: whichever period covers that date. Suspending ends a
			 * period and starts another; resuming does the same; so does
			 * renewing and replacing. Nothing is ever back-edited to make the
			 * past look different.
			 *
			 * The alternative — one row per assignment with a suspended flag on
			 * it — cannot answer the question at all once a client has been
			 * suspended twice, because the row only remembers the last time.
			 *
			 * `package_version_id` points at a frozen version (#145), never at
			 * the catalogue entry, so a price rise cannot reach back into what
			 * this client was sold. `hours_granted` and `price_charged` are
			 * copied in as well: they are the pro-rata result (#147) for this
			 * period specifically, and a full year's figures on the version
			 * cannot answer for a part year.
			 *
			 * `ends_on` empty means open — running now, with no end date set.
			 * Dates are calendar dates rather than timestamps because
			 * entitlement is a matter of days, and a client whose cover starts
			 * "at 14:32" is a client nobody can bill.
			 */
			$site_packages     => "CREATE TABLE {$site_packages} (
	id varchar(32) NOT NULL,
	client_site_id varchar(32) NOT NULL,
	client_id varchar(32) NOT NULL,
	package_version_id varchar(32) NOT NULL DEFAULT '',
	state varchar(20) NOT NULL DEFAULT 'active',
	starts_on varchar(10) NOT NULL DEFAULT '',
	ends_on varchar(10) NOT NULL DEFAULT '',
	term_ends_on varchar(10) NOT NULL DEFAULT '',
	began_because varchar(20) NOT NULL DEFAULT 'assigned',
	ended_because varchar(20) NOT NULL DEFAULT '',
	hours_granted decimal(10,2) NOT NULL DEFAULT 0,
	price_charged int(11) unsigned NOT NULL DEFAULT 0,
	currency varchar(3) NOT NULL DEFAULT 'GBP',
	prorated tinyint(1) NOT NULL DEFAULT 0,
	note varchar(191) NOT NULL DEFAULT '',
	surecart_ref varchar(100) NOT NULL DEFAULT '',
	created_at bigint(20) unsigned NOT NULL DEFAULT 0,
	updated_at bigint(20) unsigned NOT NULL DEFAULT 0,
	created_by bigint(20) unsigned NOT NULL DEFAULT 0,
	record_version bigint(20) unsigned NOT NULL DEFAULT 1,
	PRIMARY KEY  (id),
	KEY site_dates (client_site_id, starts_on),
	KEY client_id (client_id),
	KEY surecart_ref (surecart_ref)
) {$collate};",

			/*
			 * #687. What each move between support packages did to a site's
			 * hours, and each early cancellation that was held back, written
			 * once. The ledger line says what moved; this says why, in the
			 * words the client reads, and is what keeps a SureCart change from
			 * being applied twice (event_key is unique).
			 */
			$plan_changes      => "CREATE TABLE {$plan_changes} (
	id varchar(32) NOT NULL,
	client_site_id varchar(32) NOT NULL,
	client_id varchar(32) NOT NULL,
	kind varchar(20) NOT NULL DEFAULT '',
	event_key varchar(150) NOT NULL DEFAULT '',
	effective_on varchar(10) NOT NULL DEFAULT '',
	from_package varchar(191) NOT NULL DEFAULT '',
	to_package varchar(191) NOT NULL DEFAULT '',
	hours_before decimal(10,2) NOT NULL DEFAULT 0,
	hours_after decimal(10,2) NOT NULL DEFAULT 0,
	adjustment decimal(10,2) NOT NULL DEFAULT 0,
	settle_hours decimal(10,2) NOT NULL DEFAULT 0,
	settle_amount int(11) unsigned NOT NULL DEFAULT 0,
	currency varchar(3) NOT NULL DEFAULT 'GBP',
	reason varchar(255) NOT NULL DEFAULT '',
	created_at bigint(20) unsigned NOT NULL DEFAULT 0,
	created_by bigint(20) unsigned NOT NULL DEFAULT 0,
	PRIMARY KEY  (id),
	UNIQUE KEY event_key (event_key),
	KEY site_dates (client_site_id, effective_on)
) {$collate};",

			/*
			 * #148, COMM-3. Every hour a client has, and every hour they spend.
			 *
			 * Append-only, and more strictly than anything else here. A balance
			 * is the sum of its entries and nothing else — there is no stored
			 * total to drift, no correction that edits a row, and no way to
			 * reach a figure the entries do not add up to. A correction is
			 * another entry with a reason on it.
			 *
			 * So there is no record_version and no updated_at, and their
			 * absence is the mechanism rather than an omission: a column that
			 * says a row might be written again is an invitation to write it,
			 * and this is the record the studio and the client are both
			 * reading when they disagree about a bill.
			 *
			 * Scoped to the site, per ARCH-3: hours belong to a site, not to a
			 * client, so a client with three sites has three balances and no
			 * way for one site's work to quietly draw on another's.
			 *
			 * `expires_at` is meaningful on top-ups alone (COMM-4) and is
			 * indexed with the site because the consumption order — soonest to
			 * expire first — is a query over exactly those two columns.
			 */
			$ledger            => "CREATE TABLE {$ledger} (
	id varchar(32) NOT NULL,
	client_site_id varchar(32) NOT NULL,
	event_type varchar(30) NOT NULL,
	hours decimal(10,2) NOT NULL DEFAULT 0,
	source_type varchar(20) NOT NULL DEFAULT '',
	source_id varchar(32) NOT NULL DEFAULT '',
	reason varchar(191) NOT NULL DEFAULT '',
	expires_at bigint(20) unsigned NOT NULL DEFAULT 0,
	actor bigint(20) unsigned NOT NULL DEFAULT 0,
	occurred_at bigint(20) unsigned NOT NULL DEFAULT 0,
	created_at bigint(20) unsigned NOT NULL DEFAULT 0,
	created_by bigint(20) unsigned NOT NULL DEFAULT 0,
	PRIMARY KEY  (id),
	KEY site_time (client_site_id, occurred_at),
	KEY site_expiry (client_site_id, expires_at),
	KEY source (source_type, source_id)
) {$collate};",

			/*
			 * #145. A package as it stands today: what it is called, whether it
			 * is still on offer, and where it sits in the list.
			 *
			 * Deliberately thin. Everything a client is actually sold — hours,
			 * price, how long it runs, the terms — lives on the version below,
			 * and nothing on this row is ever quoted back to a client. That
			 * split is the whole feature: this row can be edited freely because
			 * editing it cannot change anybody's terms.
			 *
			 * Global rather than per client, like the onboarding template. A
			 * package is the studio's; every site is offered the same ones.
			 */
			$packages          => "CREATE TABLE {$packages} (
	id varchar(32) NOT NULL,
	name varchar(191) NOT NULL DEFAULT '',
	status varchar(20) NOT NULL DEFAULT 'active',
	position smallint(5) unsigned NOT NULL DEFAULT 0,
	surecart_product_id varchar(64) NOT NULL DEFAULT '',
	surecart_price_id varchar(64) NOT NULL DEFAULT '',
	retired_at bigint(20) unsigned NOT NULL DEFAULT 0,
	created_at bigint(20) unsigned NOT NULL DEFAULT 0,
	updated_at bigint(20) unsigned NOT NULL DEFAULT 0,
	created_by bigint(20) unsigned NOT NULL DEFAULT 0,
	record_version bigint(20) unsigned NOT NULL DEFAULT 1,
	PRIMARY KEY  (id),
	KEY status_position (status, position)
) {$collate};",

			/*
			 * #145, COMM-1. What a package *was*, frozen.
			 *
			 * Written once and never touched again. There is no updated_at and
			 * no record_version, and their absence is the point: an optimistic
			 * lock is for a row two people might write at once, and nothing may
			 * write this row twice. Editing a package appends the next version;
			 * an assignment points at whichever version was current when it was
			 * made, so a catalogue edit next year cannot rewrite what somebody
			 * bought last year.
			 *
			 * The name is copied in rather than left on the catalogue row for
			 * exactly that reason. Renaming "Standard" to "Essentials" must not
			 * change what a client's own paperwork says they are on.
			 *
			 * Price is whole currency units, per COMM-2's rounding: there are no
			 * fractional prices to store, and an integer cannot drift the way a
			 * float quietly does when a year of them are added up.
			 */
			$package_versions  => "CREATE TABLE {$package_versions} (
	id varchar(32) NOT NULL,
	package_id varchar(32) NOT NULL,
	version smallint(5) unsigned NOT NULL DEFAULT 1,
	name varchar(191) NOT NULL DEFAULT '',
	hours decimal(8,2) NOT NULL DEFAULT 0,
	price int(11) unsigned NOT NULL DEFAULT 0,
	currency varchar(3) NOT NULL DEFAULT 'GBP',
	validity_months smallint(5) unsigned NOT NULL DEFAULT 12,
	hours_per varchar(10) NOT NULL DEFAULT 'year',
	price_per varchar(10) NOT NULL DEFAULT 'year',
	terms text NOT NULL,
	created_at bigint(20) unsigned NOT NULL DEFAULT 0,
	created_by bigint(20) unsigned NOT NULL DEFAULT 0,
	PRIMARY KEY  (id),
	UNIQUE KEY package_version (package_id, version)
) {$collate};",

			$notifications     => "CREATE TABLE {$notifications} (
	id varchar(32) NOT NULL,
	event_kind varchar(40) NOT NULL,
	subject_type varchar(20) NOT NULL,
	subject_id varchar(32) NOT NULL,
	client_id varchar(32) NOT NULL DEFAULT '',
	client_site_id varchar(32) NOT NULL DEFAULT '',
	occurrence int(11) unsigned NOT NULL DEFAULT 1,
	outcome varchar(20) NOT NULL DEFAULT 'raised',
	attempts int(11) unsigned NOT NULL DEFAULT 0,
	next_attempt_at bigint(20) unsigned NOT NULL DEFAULT 0,
	last_detail varchar(191) NOT NULL DEFAULT '',
	raised_at bigint(20) unsigned NOT NULL DEFAULT 0,
	settled_at bigint(20) unsigned NOT NULL DEFAULT 0,
	PRIMARY KEY  (id),
	KEY subject (subject_type,subject_id),
	KEY outcome_due (outcome,next_attempt_at)
) {$collate};",

			/*
			 * #152, MEET-1 and MEET-2. The standing meetings a client's package
			 * includes: the arrangement, not the meetings themselves.
			 *
			 * The rule is stored, never the dates it implies. Occurrences are
			 * derived from it (#153), so changing "every Tuesday" to "every
			 * other Tuesday" is one edit rather than a rewrite of every future
			 * date — and a date that was moved by hand stays moved, because it
			 * is an exception recorded against the rule rather than a row the
			 * rule would overwrite.
			 *
			 * `timezone` is the series' own and is copied from the client when
			 * one is created rather than read from it afterwards. A client that
			 * moves office should not silently move every meeting it has ever
			 * held, and a past occurrence has to keep answering for the clock
			 * it actually happened on.
			 *
			 * `planned_hours` at nought means "work it out from the length"
			 * (MEET-3). Stored as an override rather than as a copy of the
			 * derived figure, so a series whose duration changes updates its
			 * cost unless somebody has deliberately said otherwise.
			 */
			$meeting_series    => "CREATE TABLE {$meeting_series} (
	id varchar(32) NOT NULL,
	client_site_id varchar(32) NOT NULL,
	client_id varchar(32) NOT NULL,
	title varchar(191) NOT NULL DEFAULT '',
	frequency varchar(20) NOT NULL DEFAULT 'weekly',
	starts_on varchar(10) NOT NULL DEFAULT '',
	ends_on varchar(10) NOT NULL DEFAULT '',
	time_of_day varchar(5) NOT NULL DEFAULT '09:00',
	duration_mins smallint(5) unsigned NOT NULL DEFAULT 60,
	timezone varchar(64) NOT NULL DEFAULT 'UTC',
	host_user_id varchar(32) NOT NULL DEFAULT '',
	attendees text NOT NULL,
	attendee_ids text NULL,
	planned_hours decimal(8,2) NOT NULL DEFAULT 0,
	state varchar(20) NOT NULL DEFAULT 'active',
	created_at bigint(20) unsigned NOT NULL DEFAULT 0,
	updated_at bigint(20) unsigned NOT NULL DEFAULT 0,
	created_by bigint(20) unsigned NOT NULL DEFAULT 0,
	record_version bigint(20) unsigned NOT NULL DEFAULT 1,
	PRIMARY KEY  (id),
	KEY site_state (client_site_id, state),
	KEY client_id (client_id)
) {$collate};",

			/*
			 * #153, MEET-2 and MEET-5. A meeting something has happened to.
			 *
			 * **Most meetings are not in here.** A weekly series running for two
			 * years is one row in the table above, and the hundred meetings it
			 * implies are worked out when somebody asks. A meeting earns a row
			 * only when it moves, is cancelled, is held, or has its hours
			 * changed by hand — which keeps this table proportional to what
			 * actually happened rather than to how long a client has been with
			 * us.
			 *
			 * `excepted_from` is the date the *rule* put the meeting on, and the
			 * unique key is on that rather than on where it ended up. Two things
			 * follow. One slot can only have one exception, so a meeting cannot
			 * be moved into existing twice. And a meeting stays tied to the slot
			 * it came from when the rule changes underneath it — keying on the
			 * date it landed would quietly re-point the exception at whichever
			 * meeting the new rule happens to put there.
			 *
			 * `ledger_state` is #154's and is here from the start rather than
			 * added later: an occurrence that reserved hours has to be able to
			 * say so, and a column added afterwards would have no answer for
			 * every row already written.
			 */
			$occurrences       => "CREATE TABLE {$occurrences} (
	id varchar(32) NOT NULL,
	series_id varchar(32) NOT NULL,
	client_site_id varchar(32) NOT NULL,
	client_id varchar(32) NOT NULL,
	excepted_from varchar(10) NOT NULL DEFAULT '',
	on_date varchar(10) NOT NULL DEFAULT '',
	at_time varchar(5) NOT NULL DEFAULT '',
	starts_at bigint(20) unsigned NOT NULL DEFAULT 0,
	ends_at bigint(20) unsigned NOT NULL DEFAULT 0,
	status varchar(20) NOT NULL DEFAULT 'scheduled',
	planned_hours decimal(8,2) NOT NULL DEFAULT 0,
	ledger_state varchar(20) NOT NULL DEFAULT 'forecast',
	meeting_link varchar(255) NOT NULL DEFAULT '',
	held_marked_by bigint(20) unsigned NOT NULL DEFAULT 0,
	held_at bigint(20) unsigned NOT NULL DEFAULT 0,
	created_at bigint(20) unsigned NOT NULL DEFAULT 0,
	updated_at bigint(20) unsigned NOT NULL DEFAULT 0,
	created_by bigint(20) unsigned NOT NULL DEFAULT 0,
	record_version bigint(20) unsigned NOT NULL DEFAULT 1,
	PRIMARY KEY  (id),
	UNIQUE KEY series_slot (series_id, excepted_from),
	KEY site_date (client_site_id, on_date),
	KEY series_date (series_id, on_date)
) {$collate};",

			/*
			 * #153. Everything that has been done to a meeting, in order.
			 *
			 * Append-only, like every other history here. The occurrence row
			 * says where a meeting is now; this says how it got there — moved
			 * twice, cancelled and reinstated, marked held by whom. Without it
			 * the row alone can only ever answer for the last thing that
			 * happened, and "when was this moved, and who agreed it" is exactly
			 * the question a client asks.
			 */
			$meeting_events    => "CREATE TABLE {$meeting_events} (
	id varchar(32) NOT NULL,
	occurrence_id varchar(32) NOT NULL,
	series_id varchar(32) NOT NULL,
	client_site_id varchar(32) NOT NULL,
	action varchar(30) NOT NULL DEFAULT '',
	from_status varchar(20) NOT NULL DEFAULT '',
	to_status varchar(20) NOT NULL DEFAULT '',
	from_date varchar(10) NOT NULL DEFAULT '',
	to_date varchar(10) NOT NULL DEFAULT '',
	reason text NOT NULL,
	actor bigint(20) unsigned NOT NULL DEFAULT 0,
	occurred_at bigint(20) unsigned NOT NULL DEFAULT 0,
	PRIMARY KEY  (id),
	KEY occurrence_time (occurrence_id, occurred_at),
	KEY series_time (series_id, occurred_at)
) {$collate};",

			/*
			 * Recurring tasks (PR 3). A source is the arrangement — what
			 * repeats, how often, who — and the occurrences table is the
			 * record of which due days have already become tasks. Its primary
			 * key is the claim: two callers racing to make Monday's task both
			 * insert (source, Monday) and the database lets one through.
			 */
			$recurring         => "CREATE TABLE {$recurring} (
	id varchar(32) NOT NULL,
	kind varchar(20) NOT NULL DEFAULT 'schedule',
	category varchar(20) NOT NULL DEFAULT '',
	priority varchar(20) NOT NULL DEFAULT 'normal',
	client_site_id varchar(32) NOT NULL,
	client_id varchar(32) NOT NULL,
	title varchar(191) NOT NULL DEFAULT '',
	description text NOT NULL,
	work_type varchar(20) NOT NULL DEFAULT 'task',
	primary_user_id varchar(32) NOT NULL DEFAULT '',
	reviewer_id varchar(32) NOT NULL DEFAULT '',
	deliverer_id varchar(32) NOT NULL DEFAULT '',
	hours_primary decimal(8,2) NOT NULL DEFAULT 0,
	hours_review decimal(8,2) NOT NULL DEFAULT 0,
	hours_delivery decimal(8,2) NOT NULL DEFAULT 0,
	assignees text NULL,
	hours_each decimal(8,2) NOT NULL DEFAULT 0,
	checklist text NULL,
	rule text NOT NULL,
	starts_on varchar(10) NOT NULL DEFAULT '',
	ends_on varchar(10) NOT NULL DEFAULT '',
	next_due varchar(10) NOT NULL DEFAULT '',
	last_created_at bigint(20) unsigned NOT NULL DEFAULT 0,
	status varchar(20) NOT NULL DEFAULT 'active',
	source_ref varchar(120) NOT NULL DEFAULT '',
	created_at bigint(20) unsigned NOT NULL DEFAULT 0,
	updated_at bigint(20) unsigned NOT NULL DEFAULT 0,
	created_by bigint(20) unsigned NOT NULL DEFAULT 0,
	record_version int(11) unsigned NOT NULL DEFAULT 1,
	PRIMARY KEY  (id),
	KEY site_status (client_site_id, status),
	KEY next_due (next_due),
	KEY source_ref (source_ref)
) {$collate};",

			$occurrences_rec   => "CREATE TABLE {$occurrences_rec} (
	id varchar(32) NOT NULL,
	recurring_id varchar(32) NOT NULL,
	due_on varchar(10) NOT NULL,
	work_item_id varchar(32) NOT NULL DEFAULT '',
	created_at bigint(20) unsigned NOT NULL DEFAULT 0,
	PRIMARY KEY  (id),
	UNIQUE KEY source_day (recurring_id, due_on),
	KEY work_item_id (work_item_id)
) {$collate};",

			/*
			 * Outside services (PR 4). A connection is a sealed token and
			 * who its reminders are for; the subscriptions table is Forge's
			 * copy of what the service last said, replaced on every refresh.
			 */
			$connections       => "CREATE TABLE {$connections} (
	id varchar(32) NOT NULL,
	kind varchar(20) NOT NULL DEFAULT 'surecart',
	name varchar(191) NOT NULL DEFAULT '',
	secret text NOT NULL,
	settings text NOT NULL,
	status varchar(20) NOT NULL DEFAULT 'active',
	last_ok_at bigint(20) unsigned NOT NULL DEFAULT 0,
	last_error varchar(191) NOT NULL DEFAULT '',
	last_count int(11) unsigned NOT NULL DEFAULT 0,
	created_at bigint(20) unsigned NOT NULL DEFAULT 0,
	updated_at bigint(20) unsigned NOT NULL DEFAULT 0,
	created_by bigint(20) unsigned NOT NULL DEFAULT 0,
	record_version int(11) unsigned NOT NULL DEFAULT 1,
	PRIMARY KEY  (id),
	KEY kind_status (kind, status)
) {$collate};",

			$subscriptions     => "CREATE TABLE {$subscriptions} (
	id varchar(32) NOT NULL,
	connection_id varchar(32) NOT NULL,
	external_id varchar(64) NOT NULL DEFAULT '',
	customer_name varchar(191) NOT NULL DEFAULT '',
	customer_email varchar(191) NOT NULL DEFAULT '',
	product_name varchar(191) NOT NULL DEFAULT '',
	amount int(11) NOT NULL DEFAULT 0,
	currency varchar(3) NOT NULL DEFAULT '',
	billing varchar(40) NOT NULL DEFAULT '',
	status varchar(20) NOT NULL DEFAULT '',
	renews_on varchar(10) NOT NULL DEFAULT '',
	fetched_at bigint(20) unsigned NOT NULL DEFAULT 0,
	PRIMARY KEY  (id),
	UNIQUE KEY store_subscription (connection_id, external_id),
	KEY renews_on (renews_on)
) {$collate};",

			/*
			 * Slack for staff (PR 5). One row per connected person, keyed by
			 * the person's own id, with the webhook sealed; and a register of every message raised, whose
			 * primary key is the claim — the same idea as the notification
			 * register, kept apart so a Slack ping can never be mistaken for
			 * an email a client site should send.
			 */
			$slack_people      => "CREATE TABLE {$slack_people} (
	id varchar(32) NOT NULL,
	secret text NOT NULL,
	prefs text NOT NULL,
	connected_at bigint(20) unsigned NOT NULL DEFAULT 0,
	last_ok_at bigint(20) unsigned NOT NULL DEFAULT 0,
	last_error varchar(191) NOT NULL DEFAULT '',
	updated_at bigint(20) unsigned NOT NULL DEFAULT 0,
	PRIMARY KEY  (id)
) {$collate};",

			/*
			 * #474. What a person does here, one row per person, keyed by the
			 * person's own id. Hours are a note; nothing reads them.
			 */
			$staff_roles       => "CREATE TABLE {$staff_roles} (
	id varchar(32) NOT NULL,
	title varchar(191) NOT NULL DEFAULT '',
	weekly_hours varchar(10) NOT NULL DEFAULT '',
	starts_on varchar(10) NOT NULL DEFAULT '',
	ends_on varchar(10) NOT NULL DEFAULT '',
	description text NOT NULL,
	duties text NOT NULL,
	updated_at bigint(20) unsigned NOT NULL DEFAULT 0,
	PRIMARY KEY  (id)
) {$collate};",

			$slack_events      => "CREATE TABLE {$slack_events} (
	id varchar(32) NOT NULL,
	kind varchar(20) NOT NULL,
	subject_id varchar(32) NOT NULL DEFAULT '',
	user_id varchar(32) NOT NULL,
	outcome varchar(20) NOT NULL DEFAULT 'raised',
	attempts int(11) unsigned NOT NULL DEFAULT 0,
	last_detail varchar(191) NOT NULL DEFAULT '',
	payload text NOT NULL,
	created_at bigint(20) unsigned NOT NULL DEFAULT 0,
	settled_at bigint(20) unsigned NOT NULL DEFAULT 0,
	PRIMARY KEY  (id),
	KEY user_outcome (user_id, outcome),
	KEY outcome_settled (outcome, settled_at)
) {$collate};",

			/*
			 * GitHub issue sync (#680). A repo belongs to one client site; an
			 * item links to at most one issue and an issue to at most one item
			 * (the unique key). Deliveries are an id-only seen-list.
			 */
			$github_repos      => "CREATE TABLE {$github_repos} (
	repo varchar(191) NOT NULL,
	client_site_id varchar(32) NOT NULL,
	hook_id bigint(20) unsigned NOT NULL DEFAULT 0,
	created_at bigint(20) unsigned NOT NULL DEFAULT 0,
	created_by bigint(20) unsigned NOT NULL DEFAULT 0,
	PRIMARY KEY  (repo),
	KEY client_site_id (client_site_id)
) {$collate};",

			$github_links      => "CREATE TABLE {$github_links} (
	item_id varchar(32) NOT NULL,
	repo varchar(191) NOT NULL,
	issue_number int(11) unsigned NOT NULL DEFAULT 0,
	issue_id bigint(20) unsigned NOT NULL DEFAULT 0,
	origin varchar(10) NOT NULL DEFAULT 'forge',
	title_seen varchar(191) NOT NULL DEFAULT '',
	body_hash varchar(64) NOT NULL DEFAULT '',
	state_seen varchar(10) NOT NULL DEFAULT '',
	updated_seen bigint(20) unsigned NOT NULL DEFAULT 0,
	created_at bigint(20) unsigned NOT NULL DEFAULT 0,
	PRIMARY KEY  (item_id),
	UNIQUE KEY issue_id (issue_id)
) {$collate};",

			$github_deliveries => "CREATE TABLE {$github_deliveries} (
	id varchar(64) NOT NULL,
	event varchar(32) NOT NULL DEFAULT '',
	action varchar(32) NOT NULL DEFAULT '',
	outcome varchar(20) NOT NULL DEFAULT '',
	received_at bigint(20) unsigned NOT NULL DEFAULT 0,
	PRIMARY KEY  (id),
	KEY received_at (received_at)
) {$collate};",

			/*
			 * #681. The outbox: one row per kind of change per item, so a newer
			 * request replaces an older one still waiting. Nothing a person
			 * saves waits on GitHub; these run after the request and every
			 * five minutes until they go or run out of tries.
			 */
			$github_jobs       => "CREATE TABLE {$github_jobs} (
	id varchar(32) NOT NULL,
	item_id varchar(32) NOT NULL DEFAULT '',
	kind varchar(20) NOT NULL DEFAULT '',
	payload text NOT NULL,
	status varchar(10) NOT NULL DEFAULT 'pending',
	attempts int(11) unsigned NOT NULL DEFAULT 0,
	last_error varchar(191) NOT NULL DEFAULT '',
	run_after bigint(20) unsigned NOT NULL DEFAULT 0,
	created_at bigint(20) unsigned NOT NULL DEFAULT 0,
	updated_at bigint(20) unsigned NOT NULL DEFAULT 0,
	PRIMARY KEY  (id),
	KEY status_run (status, run_after),
	KEY item_id (item_id)
) {$collate};",

			/*
			 * The studio's own dates (2026-09-18). people is 'all' or a JSON
			 * list of person ids; ends_on is empty for a single day.
			 */
			$calendar_dates    => "CREATE TABLE {$calendar_dates} (
	id varchar(32) NOT NULL,
	kind varchar(20) NOT NULL DEFAULT 'other',
	title varchar(191) NOT NULL DEFAULT '',
	on_date varchar(10) NOT NULL DEFAULT '',
	ends_on varchar(10) NOT NULL DEFAULT '',
	people text NULL,
	note varchar(191) NOT NULL DEFAULT '',
	created_at bigint(20) unsigned NOT NULL DEFAULT 0,
	updated_at bigint(20) unsigned NOT NULL DEFAULT 0,
	created_by bigint(20) unsigned NOT NULL DEFAULT 0,
	record_version int(11) unsigned NOT NULL DEFAULT 1,
	PRIMARY KEY  (id),
	KEY on_date (on_date)
) {$collate};",

			/*
			 * #606. A person's own Google Calendar connection, keyed by the
			 * person's id like a Slack row. The tokens are sealed in `secret`
			 * and never leave PHP; the sync token is Google's bookmark for the
			 * next incremental read.
			 */
			$gcal_links        => "CREATE TABLE {$gcal_links} (
	id varchar(32) NOT NULL,
	wp_user_id bigint(20) unsigned NOT NULL DEFAULT 0,
	email varchar(191) NOT NULL DEFAULT '',
	secret text NOT NULL,
	sync_token text NULL,
	full_synced_at bigint(20) unsigned NOT NULL DEFAULT 0,
	synced_at bigint(20) unsigned NOT NULL DEFAULT 0,
	last_error varchar(191) NOT NULL DEFAULT '',
	connected_at bigint(20) unsigned NOT NULL DEFAULT 0,
	updated_at bigint(20) unsigned NOT NULL DEFAULT 0,
	PRIMARY KEY  (id)
) {$collate};",

			/*
			 * #606. One row per meeting that came from Google, however many
			 * connected calendars it is on: `share_key` is the same for every
			 * copy of one invitation. It has no client until somebody settles
			 * it; then it carries the site, whether its time comes off support,
			 * and the same status and ledger state a standing meeting's
			 * occurrence does.
			 */
			$gcal_meetings     => "CREATE TABLE {$gcal_meetings} (
	id varchar(32) NOT NULL,
	share_key varchar(32) NOT NULL,
	series_key varchar(32) NOT NULL DEFAULT '',
	prefill varchar(10) NOT NULL DEFAULT '',
	title varchar(191) NOT NULL DEFAULT '',
	description text NULL,
	attendees text NULL,
	on_date varchar(10) NOT NULL DEFAULT '',
	ends_on varchar(10) NOT NULL DEFAULT '',
	at_time varchar(5) NOT NULL DEFAULT '',
	starts_at bigint(20) unsigned NOT NULL DEFAULT 0,
	ends_at bigint(20) unsigned NOT NULL DEFAULT 0,
	all_day tinyint(1) NOT NULL DEFAULT 0,
	private tinyint(1) NOT NULL DEFAULT 0,
	planned_hours decimal(8,2) NOT NULL DEFAULT 0,
	client_site_id varchar(32) NOT NULL DEFAULT '',
	client_id varchar(32) NOT NULL DEFAULT '',
	off_support tinyint(1) NOT NULL DEFAULT 0,
	settled_by bigint(20) unsigned NOT NULL DEFAULT 0,
	settled_at bigint(20) unsigned NOT NULL DEFAULT 0,
	status varchar(20) NOT NULL DEFAULT 'scheduled',
	ledger_state varchar(20) NOT NULL DEFAULT 'forecast',
	held_marked_by bigint(20) unsigned NOT NULL DEFAULT 0,
	held_at bigint(20) unsigned NOT NULL DEFAULT 0,
	created_at bigint(20) unsigned NOT NULL DEFAULT 0,
	updated_at bigint(20) unsigned NOT NULL DEFAULT 0,
	created_by bigint(20) unsigned NOT NULL DEFAULT 0,
	record_version bigint(20) unsigned NOT NULL DEFAULT 1,
	PRIMARY KEY  (id),
	UNIQUE KEY share_key (share_key),
	KEY on_date (on_date),
	KEY site_state (client_site_id, ledger_state),
	KEY series (series_key, on_date)
) {$collate};",

			/*
			 * #606. Who a synced meeting is on: one row per connected person's
			 * copy, with how they answered and whether it counts against their
			 * time.
			 */
			$gcal_people       => "CREATE TABLE {$gcal_people} (
	id varchar(32) NOT NULL,
	meeting_id varchar(32) NOT NULL,
	user_id varchar(32) NOT NULL,
	event_id varchar(191) NOT NULL,
	response varchar(20) NOT NULL DEFAULT 'accepted',
	counts tinyint(1) NOT NULL DEFAULT 0,
	private tinyint(1) NOT NULL DEFAULT 0,
	updated_at bigint(20) unsigned NOT NULL DEFAULT 0,
	PRIMARY KEY  (id),
	UNIQUE KEY person_event (user_id, event_id),
	KEY meeting (meeting_id)
) {$collate};",

			/*
			 * #657. The client somebody last picked for a recurring Google
			 * meeting, by its series key, so later dates arrive filled in.
			 */
			$gcal_series       => "CREATE TABLE {$gcal_series} (
	id varchar(32) NOT NULL,
	client_site_id varchar(32) NOT NULL DEFAULT '',
	client_id varchar(32) NOT NULL DEFAULT '',
	off_support tinyint(1) NOT NULL DEFAULT 0,
	from_on varchar(10) NOT NULL DEFAULT '',
	created_at bigint(20) unsigned NOT NULL DEFAULT 0,
	updated_at bigint(20) unsigned NOT NULL DEFAULT 0,
	created_by bigint(20) unsigned NOT NULL DEFAULT 0,
	record_version bigint(20) unsigned NOT NULL DEFAULT 1,
	PRIMARY KEY  (id),
	KEY site (client_site_id)
) {$collate};",
		);
	}

	/**
	 * Whether a site's built schema is behind the code's.
	 *
	 * @param int|null $installed The version a site has built, or null if none.
	 * @return bool
	 */
	public static function needs_upgrade( ?int $installed ): bool {
		return null === $installed || $installed < self::VERSION;
	}

	/**
	 * Builds or updates the tables when the site is behind.
	 *
	 * Safe to call on every request: the ordinary case is one option read.
	 */
	public static function maybe_upgrade(): void {
		$installed = get_option( self::OPTION, null );
		$installed = null === $installed ? null : (int) $installed;

		if ( ! self::needs_upgrade( $installed ) ) {
			return;
		}

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		foreach ( self::definitions() as $sql ) {
			dbDelta( $sql );
		}

		// A failed CREATE must not be remembered as a success: that is what
		// leaves a site marked current and never retrying.
		if ( self::tables_exist() ) {
			// #409. Once, on the step that adds the Designer: open work keeps
			// Design as it was. A fresh site has no work to keep.
			if ( null !== $installed && $installed < 35 ) {
				\Blueworx\Forge\Work\DesignerUpgrade::run();
			}

			// #405. Once: whoever held the cross-client grant is put on every
			// client, then the grant goes.
			if ( null !== $installed && $installed < 36 ) {
				\Blueworx\Forge\Tenancy\CrossClientUpgrade::run();
			}

			// #419. Once: requests answered before the answer's time was kept.
			if ( null !== $installed && $installed < 37 ) {
				\Blueworx\Forge\Work\Submissions::backfill_decided_at();
			}

			// #513. Once, on the step that adds Design by: work brought in
			// from ClickUp takes its due date as every person's date.
			if ( null !== $installed && $installed < 40 ) {
				\Blueworx\Forge\Work\ClickUpImport::spread_dates();
			}

			// #546. Once: work sitting in Technical Audit moves on to Up Next,
			// with a line in its history saying so.
			if ( null !== $installed && $installed < 41 ) {
				\Blueworx\Forge\Work\TechnicalAuditUpgrade::run();
			}

			// #568. Once: work sent back after it started, still holding the
			// hours it already spent, gives them back.
			if ( null !== $installed && $installed < 48 ) {
				\Blueworx\Forge\Commerce\SettleReservations::run();
			}

			// #665. Once: projects and releases stored as a task, bug or
			// feedback item become features, so work can go beneath them.
			if ( null !== $installed && $installed < 52 ) {
				\Blueworx\Forge\Work\ProjectTypeUpgrade::run();
			}

			update_option( self::OPTION, self::VERSION );
		}
	}

	/**
	 * Whether every table this plugin owns is actually present.
	 *
	 * @return bool
	 */
	private static function tables_exist(): bool {
		global $wpdb;

		foreach ( self::definitions() as $table => $ignored ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table; there is no core API for "does this table exist".
			$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );

			if ( $table !== $found ) {
				return false;
			}
		}

		return true;
	}
}
