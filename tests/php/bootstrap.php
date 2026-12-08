<?php
/**
 * PHPUnit bootstrap. These tests run without a WordPress runtime: anything that
 * needs a real site belongs in the Playwright suite. The stubs below are the
 * WordPress functions the units under test call, and each records its calls in
 * $GLOBALS so a test can assert on them.
 *
 * @package Blueworx\Forge
 */

declare( strict_types = 1 );

define( 'ABSPATH', __DIR__ . '/' );
define( 'BWX_FORGE_PATH', dirname( __DIR__, 2 ) . '/' );
define( 'BWX_FORGE_FILE', dirname( __DIR__, 2 ) . '/blueworx-forge.php' );
define( 'BWX_FORGE_CLIENT_FILE', dirname( __DIR__, 2 ) . '/client/blueworx-forge-client.php' );

// Core's own, and the units under test do date arithmetic with it.
define( 'DAY_IN_SECONDS', 86400 );

$GLOBALS['bwx_forge_test_calls'] = array();

/**
 * Records a stubbed call so a test can assert it happened.
 *
 * @param string $name Function name.
 * @param mixed  $arg  First argument.
 */
function bwx_forge_test_record( string $name, $arg ): void {
	$GLOBALS['bwx_forge_test_calls'][] = array( $name, $arg );
}

/**
 * Stub. Records the deleted option name.
 *
 * @param string $option Option name.
 * @return bool
 */
function delete_option( string $option ): bool {
	bwx_forge_test_record( 'delete_option', $option );
	if ( isset( $GLOBALS['bwx_forge_test_on_delete'] ) ) {
		( $GLOBALS['bwx_forge_test_on_delete'] )( $option );
	}
	// Records the call *and* deletes: a unit that deletes an option and then
	// reads it back has to see it gone, or a cache that is never really cleared
	// passes its own test.
	unset( $GLOBALS['bwx_forge_test_options'][ $option ] );
	return true;
}

/**
 * Stub of the two things this plugin's schema asks $wpdb for.
 */
class BWX_Forge_Test_Wpdb {

	/**
	 * Table prefix.
	 *
	 * @var string
	 */
	public string $prefix = 'wp_';

	/**
	 * Charset and collation clause.
	 *
	 * @return string
	 */
	public function get_charset_collate(): string {
		return 'DEFAULT CHARACTER SET utf8mb4';
	}

	/**
	 * Stub. A %s-only sprintf, which is all Schema's own queries need. As in
	 * core, a single array argument is unpacked to one value per placeholder.
	 *
	 * @param string $query Query with %s placeholders.
	 * @param mixed  ...$args Values to interpolate, or one array of them.
	 * @return string
	 */
	public function prepare( string $query, ...$args ): string {
		if ( 1 === count( $args ) && is_array( $args[0] ) ) {
			$args = $args[0];
		}

		foreach ( $args as $arg ) {
			$query = preg_replace( '/%s/', "'" . (string) $arg . "'", $query, 1 );
		}

		return $query;
	}

	/**
	 * Stub. Answers a `SHOW TABLES LIKE '...'` query from
	 * $GLOBALS['bwx_forge_test_existing_tables'], which a test populates to say
	 * which tables its dbDelta() stub is standing in for having built.
	 *
	 * @param string $query Prepared query.
	 * @return string|null The table name, when it "exists"; null otherwise.
	 */
	public function get_var( string $query ) {
		bwx_forge_test_record( 'get_var', $query );

		// #689. Whether the site already has an agent, as a test stages it.
		if ( false !== strpos( $query, 'is_agent' ) ) {
			return $GLOBALS['bwx_forge_test_agent_id'] ?? null;
		}

		if ( 1 !== preg_match( "/LIKE '([^']+)'/", $query, $matches ) ) {
			return null;
		}

		$existing = $GLOBALS['bwx_forge_test_existing_tables'] ?? array();

		return in_array( $matches[1], $existing, true ) ? $matches[1] : null;
	}

	/**
	 * Stub. Returns rows a test staged for the upgrade step Schema runs (#409):
	 * $GLOBALS['bwx_forge_test_designer_rows'] for the work items query,
	 * $GLOBALS['bwx_forge_test_designer_na'] for the gate records one. Neither
	 * staged, the table "has" no rows.
	 *
	 * @param string $query Prepared query.
	 * @return array<int, array<string, mixed>>
	 */
	public function get_results( string $query ): array {
		bwx_forge_test_record( 'get_results', $query );

		if ( false !== strpos( $query, 'bwx_forge_work_items' ) ) {
			return $GLOBALS['bwx_forge_test_designer_rows'] ?? array();
		}

		if ( false !== strpos( $query, 'bwx_forge_gate_records' ) ) {
			return $GLOBALS['bwx_forge_test_designer_na'] ?? array();
		}

		return array();
	}

	/**
	 * Stub. Records a write query so a test can assert what it says, without
	 * touching a database.
	 *
	 * @param string $query Prepared query.
	 * @return int|false
	 */
	public function query( string $query ) {
		bwx_forge_test_record( 'query', $query );

		return 0;
	}

	/**
	 * Stub. Records an insert, as table and row, and reports it as not
	 * written, so whatever would follow a real insert (#689's agent hours)
	 * is not reached without a database.
	 *
	 * @param string               $table Table.
	 * @param array<string, mixed> $row   Row.
	 * @return int
	 */
	public function insert( string $table, array $row ): int {
		bwx_forge_test_record( 'insert', $table );
		$GLOBALS['bwx_forge_test_inserts'][] = array( $table, $row );

		return 0;
	}
}

/**
 * Stub. Records the call; does not touch a database. Schema's own test controls
 * whether a table "exists" afterwards through $wpdb->get_var()'s stub above,
 * independently of this call, so a test can simulate dbDelta() only partly
 * succeeding.
 *
 * @param string $sql CREATE TABLE statement.
 * @return array<int, string>
 */
function dbDelta( string $sql ): array {
	bwx_forge_test_record( 'dbDelta', $sql );

	return array();
}

if ( ! defined( 'ARRAY_A' ) ) {
	define( 'ARRAY_A', 'ARRAY_A' );
}

$GLOBALS['wpdb'] = new BWX_Forge_Test_Wpdb();

/**
 * Stub of the request object WordPress hands a permission callback.
 *
 * Only what the callback reads. The identity of the object matters as much as
 * its contents: WordPress passes the same instance when it calls a permission
 * callback a second time to build the Allow header, which is how a callback can
 * tell one request asked twice from two requests that look alike.
 */
class WP_REST_Request {

	/**
	 * Headers, keyed by name.
	 *
	 * @var array<string, string>
	 */
	private array $headers;

	/**
	 * HTTP method.
	 *
	 * @var string
	 */
	private string $method;

	/**
	 * Route.
	 *
	 * @var string
	 */
	private string $route;

	/**
	 * Raw body.
	 *
	 * @var string
	 */
	private string $body;

	/**
	 * @param array<string, string> $headers Headers.
	 * @param string                $method  HTTP method.
	 * @param string                $route   Route.
	 * @param string                $body    Raw body.
	 */
	public function __construct( array $headers = array(), string $method = 'GET', string $route = '/', string $body = '' ) {
		$this->headers = $headers;
		$this->method  = $method;
		$this->route   = $route;
		$this->body    = $body;
	}

	/**
	 * @param string $name Header name.
	 * @return string
	 */
	public function get_header( string $name ): string {
		return $this->headers[ $name ] ?? '';
	}

	/**
	 * @return string
	 */
	public function get_method(): string {
		return $this->method;
	}

	/**
	 * @return string
	 */
	public function get_route(): string {
		return $this->route;
	}

	/**
	 * @return string
	 */
	public function get_body(): string {
		return $this->body;
	}
}

/**
 * Stub. Records the deleted transient name.
 *
 * @param string $transient Transient name.
 * @return bool
 */
function delete_transient( string $transient ): bool {
	bwx_forge_test_record( 'delete_transient', $transient );
	// Records the call *and* deletes, for the same reason delete_option() does:
	// this stub used to only record, so a unit that deleted a transient and read
	// it straight back still saw it, and "shown once" passed while showing twice.
	unset( $GLOBALS['bwx_forge_test_transients'][ $transient ] );
	return true;
}

/**
 * Stub. Returns whatever the test put in $GLOBALS['bwx_forge_test_can'].
 *
 * @param string $capability Capability being checked.
 * @return bool
 */
function current_user_can( string $capability ): bool {
	$allowed = $GLOBALS['bwx_forge_test_can'] ?? array();
	return in_array( $capability, $allowed, true );
}

$GLOBALS['bwx_forge_test_routes']     = array();
$GLOBALS['bwx_forge_test_transients'] = array();

/**
 * Stub of WordPress's error object, with only the parts the units use.
 */
class WP_Error {

	/**
	 * Error code.
	 *
	 * @var string
	 */
	private string $code;

	/**
	 * Human-readable message.
	 *
	 * @var string
	 */
	private string $message;

	/**
	 * Arbitrary error data.
	 *
	 * @var array<string, mixed>
	 */
	private array $data;

	/**
	 * Builds the error.
	 *
	 * @param string               $code    Error code.
	 * @param string               $message Message.
	 * @param array<string, mixed> $data    Error data.
	 */
	public function __construct( string $code = '', string $message = '', array $data = array() ) {
		$this->code    = $code;
		$this->message = $message;
		$this->data    = $data;
	}

	/**
	 * The error code.
	 *
	 * @return string
	 */
	public function get_error_code(): string {
		return $this->code;
	}

	/**
	 * The error message.
	 *
	 * @return string
	 */
	public function get_error_message(): string {
		return $this->message;
	}

	/**
	 * The error data.
	 *
	 * @return array<string, mixed>
	 */
	public function get_error_data(): array {
		return $this->data;
	}
}

/**
 * Stub of WordPress's REST response object.
 */
class WP_REST_Response {

	/**
	 * Response body.
	 *
	 * @var mixed
	 */
	private $data;

	/**
	 * HTTP status.
	 *
	 * @var int
	 */
	private int $status;

	/**
	 * Builds the response.
	 *
	 * @param mixed $data   Body.
	 * @param int   $status HTTP status.
	 */
	public function __construct( $data = null, int $status = 200 ) {
		$this->data   = $data;
		$this->status = $status;
	}

	/**
	 * The body.
	 *
	 * @return mixed
	 */
	public function get_data() {
		return $this->data;
	}

	/**
	 * The HTTP status.
	 *
	 * @return int
	 */
	public function get_status(): int {
		return $this->status;
	}
}

/**
 * Stub. Records the route instead of registering it.
 *
 * @param string               $route_namespace Namespace.
 * @param string               $route           Route.
 * @param array<string, mixed> $args            Route arguments.
 * @return bool
 */
function register_rest_route( string $route_namespace, string $route, array $args = array() ): bool {
	$GLOBALS['bwx_forge_test_routes'][] = array(
		'namespace' => $route_namespace,
		'route'     => $route,
		'args'      => $args,
	);

	return true;
}

/**
 * Stub. Reads from the in-memory transient store.
 *
 * @param string $transient Transient name.
 * @return mixed False when absent, matching WordPress.
 */
function get_transient( string $transient ) {
	return $GLOBALS['bwx_forge_test_transients'][ $transient ] ?? false;
}

/**
 * Stub. Writes to the in-memory transient store.
 *
 * @param string $transient  Transient name.
 * @param mixed  $value      Value.
 * @param int    $expiration Lifetime in seconds.
 * @return bool
 */
function set_transient( string $transient, $value, int $expiration = 0 ): bool {
	unset( $expiration );
	$GLOBALS['bwx_forge_test_transients'][ $transient ] = $value;

	return true;
}

/**
 * Stub. Identity — the units under test do not assert on translation.
 *
 * @param string $text        Text.
 * @param string $text_domain Text domain.
 * @return string
 */
function __( string $text, string $text_domain = 'default' ): string {
	unset( $text_domain );
	return $text;
}

/**
 * Stub. Escapes for real, because since Admin\Page there is something under
 * test that renders HTML, and a stub that returned its input unchanged would
 * let an escaping test pass without anything being escaped. Plain text is
 * unaffected, which is what every other test passes it.
 *
 * @param string $text Text.
 * @return string
 */
function esc_html( string $text ): string {
	return htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' );
}

/**
 * Stub. As esc_html, for attribute values.
 *
 * @param string $text Text.
 * @return string
 */
function esc_attr( string $text ): string {
	return htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' );
}

/**
 * Stub. Identity — this is the door a caller opens deliberately when the text
 * it is passing is markup, and nothing under test passes it markup that
 * WordPress would strip.
 *
 * @param string $text Text.
 * @return string
 */
function wp_kses_post( string $text ): string {
	return $text;
}

/**
 * Stub. Keeps only the tags named in the allowlist; attributes are not
 * checked. Close enough for the domain tests, which prove what is kept and
 * what is dropped by tag.
 *
 * @param string               $text    Text.
 * @param array<string, mixed> $allowed Allowed tags, as wp_kses() takes them.
 * @return string
 */
function wp_kses( string $text, array $allowed ): string {
	return strip_tags( $text, array_keys( $allowed ) );
}

$GLOBALS['bwx_forge_test_options'] = array();
$GLOBALS['bwx_forge_test_actions'] = array();
$GLOBALS['bwx_forge_test_now']     = 1000000;

/**
 * Stub. In-memory option store.
 *
 * @param string $option  Option name.
 * @param mixed  $default_value Returned when the option is unset.
 * @return mixed
 */
function get_option( string $option, $default_value = false ) {
	return $GLOBALS['bwx_forge_test_options'][ $option ] ?? $default_value;
}

/**
 * Stub. In-memory option store.
 *
 * @param string $option Option name.
 * @param mixed  $value  Value.
 * @return bool
 */
function update_option( string $option, $value ): bool {
	$GLOBALS['bwx_forge_test_options'][ $option ] = $value;
	return true;
}

/**
 * Stub. Records the fired action so a test can assert on it.
 *
 * @param string $hook Hook name.
 * @param mixed  ...$args Arguments.
 */
function do_action( string $hook, ...$args ): void {
	$GLOBALS['bwx_forge_test_actions'][] = array( $hook, $args );
}

/**
 * Stub. A plugin's folder and main file, as WordPress lists it. A test can
 * rename the folder with $GLOBALS['bwx_forge_test_plugin_folders'][ <file> ].
 *
 * @param string $file A plugin's main file.
 * @return string
 */
function plugin_basename( string $file ): string {
	$folder = $GLOBALS['bwx_forge_test_plugin_folders'][ $file ] ?? basename( $file, '.php' );

	return $folder . '/' . basename( $file );
}

/**
 * Stub. A clock the tests control, so a window can be tested without waiting.
 *
 * @return int
 */
function bwx_forge_now(): int {
	return (int) ( $GLOBALS['bwx_forge_test_now'] ?? 1000000 );
}

/**
 * Stub. Identity — nothing under test relies on WordPress URL escaping.
 *
 * @param string $url URL.
 * @return string
 */
function esc_url_raw( string $url ): string {
	return $url;
}

/**
 * Stub. Trims to the characters WordPress allows in a key.
 *
 * @param string $key Candidate key.
 * @return string
 */
function sanitize_key( string $key ): string {
	return strtolower( preg_replace( '/[^a-zA-Z0-9_-]/', '', $key ) ?? '' );
}

/**
 * Stub. Identity — nothing under test relies on WordPress text sanitising.
 *
 * @param string $text Text.
 * @return string
 */
function sanitize_text_field( string $text ): string {
	return trim( $text );
}

/**
 * Stub. Trims, as the text field does.
 *
 * @param string $text Text.
 * @return string
 */
function sanitize_textarea_field( string $text ): string {
	return trim( $text );
}

/**
 * Stub. Identity — the tests do not go through WordPress's slashing.
 *
 * @param string $value Value.
 * @return string
 */
function wp_unslash( string $value ): string {
	return $value;
}

require_once dirname( __DIR__, 2 ) . '/includes/autoload.php';
bwx_forge_register_autoloader( dirname( __DIR__, 2 ) . '/includes' );

/*
 * The client artifact ships separately and has its own autoloader, so the units
 * register both. BlueworxForgeClientX starts with the studio prefix, so the
 * studio autoloader is asked first, finds no file, and hands on — which is
 * exactly the behaviour its "ignore what is not ours" rule is there to give.
 */
require_once dirname( __DIR__, 2 ) . '/client/includes/autoload.php';
bwx_forge_client_register_autoloader( dirname( __DIR__, 2 ) . '/client/includes' );

$GLOBALS['bwx_forge_test_http']          = array();
$GLOBALS['bwx_forge_test_http_requests'] = array();
$GLOBALS['bwx_forge_client_test_now']    = 2000000;

/**
 * Stub. A clock the client artifact's tests control, so a cache can be aged
 * without waiting a minute for it.
 *
 * @return int
 */
function bwx_forge_client_now(): int {
	return (int) ( $GLOBALS['bwx_forge_client_test_now'] ?? 2000000 );
}

/**
 * Stub. Returns whatever the test queued, and records the request.
 *
 * A queued WP_Error stands for the studio being unreachable; a queued array
 * stands for an answer, in WordPress's own response shape.
 *
 * @param string               $url  Request URL.
 * @param array<string, mixed> $args Request arguments.
 * @return array<string, mixed>|WP_Error
 */
function wp_remote_get( string $url, array $args = array() ) {
	$GLOBALS['bwx_forge_test_http_requests'][] = array(
		'url'  => $url,
		'args' => $args,
	);

	$queued = array_shift( $GLOBALS['bwx_forge_test_http'] );

	return null === $queued
		? new WP_Error( 'bwx_forge_test_no_response_queued', 'No response queued.' )
		: $queued;
}

/**
 * Stub. The write half of the pair above, drawing on the same queue.
 *
 * One queue rather than two, so a test that expects a send followed by a read
 * has to queue them in the order the code makes them. Two queues would let a
 * test pass while the code called them the other way round.
 *
 * @param string               $url  Request URL.
 * @param array<string, mixed> $args Request arguments.
 * @return array<string, mixed>|WP_Error
 */
function wp_remote_post( string $url, array $args = array() ) {
	$GLOBALS['bwx_forge_test_http_requests'][] = array(
		'url'  => $url,
		'args' => $args,
	);

	$queued = array_shift( $GLOBALS['bwx_forge_test_http'] );

	return null === $queued
		? new WP_Error( 'bwx_forge_test_no_response_queued', 'No response queued.' )
		: $queued;
}

/**
 * Stub. Where a REST route of this site answers.
 *
 * @param string $path Route path.
 * @return string
 */
function rest_url( string $path = '' ): string {
	return 'https://forge.test/wp-json/' . ltrim( $path, '/' );
}

/**
 * Stub. Any method, drawing on the same queue as the pair above.
 *
 * @param string               $url  Request URL.
 * @param array<string, mixed> $args Request arguments.
 * @return array<string, mixed>|WP_Error
 */
function wp_remote_request( string $url, array $args = array() ) {
	$GLOBALS['bwx_forge_test_http_requests'][] = array(
		'url'  => $url,
		'args' => $args,
	);

	$queued = array_shift( $GLOBALS['bwx_forge_test_http'] );

	return null === $queued
		? new WP_Error( 'bwx_forge_test_no_response_queued', 'No response queued.' )
		: $queued;
}

/**
 * Stub. Records the one-off jobs Forge sets going (#629).
 *
 * @param int    $timestamp When.
 * @param string $hook      The action.
 * @return bool
 */
function wp_schedule_single_event( int $timestamp, string $hook ): bool {
	if ( ! empty( $GLOBALS['bwx_forge_test_schedule_fails'] ) ) {
		return false;
	}

	$GLOBALS['bwx_forge_test_single_events'][] = array( $timestamp, $hook );
	return true;
}

/**
 * Stub. When the next job on a hook is due, from the one-off jobs recorded (#629).
 *
 * @param string $hook The action.
 * @return int|false
 */
function wp_next_scheduled( string $hook ) {
	foreach ( $GLOBALS['bwx_forge_test_single_events'] ?? array() as $event ) {
		if ( $event[1] === $hook ) {
			return $event[0];
		}
	}

	return false;
}

/**
 * Stub. There is no object cache in the unit tests, so nothing to clear (#629).
 *
 * @param string $key   Cache key.
 * @param string $group Cache group.
 * @return bool
 */
function wp_cache_delete( string $key, string $group = '' ): bool {
	unset( $key, $group );
	return true;
}

/**
 * Stub. Counts the nudges to run cron (#629).
 */
function spawn_cron(): void {
	$GLOBALS['bwx_forge_test_spawned'] = (int) ( $GLOBALS['bwx_forge_test_spawned'] ?? 0 ) + 1;
}

/**
 * Stub. Whether this is a cron run; a test says so with
 * $GLOBALS['bwx_forge_test_doing_cron'] (#629).
 *
 * @return bool
 */
function wp_doing_cron(): bool {
	return ! empty( $GLOBALS['bwx_forge_test_doing_cron'] );
}

/**
 * Stub. Where a file of this site's WordPress is.
 *
 * @param string $path Path.
 * @return string
 */
function site_url( string $path = '' ): string {
	return 'https://forge.test/' . ltrim( $path, '/' );
}

/**
 * Stub. The safe read (#629), drawing on the same queue as the rest.
 *
 * @param string               $url  Request URL.
 * @param array<string, mixed> $args Request arguments.
 * @return array<string, mixed>|WP_Error
 */
function wp_safe_remote_get( string $url, array $args = array() ) {
	return wp_remote_get( $url, $args );
}

/**
 * Stub.
 *
 * @param mixed $thing Anything.
 * @return bool
 */
function is_wp_error( $thing ): bool {
	return $thing instanceof WP_Error;
}

/**
 * Stub.
 *
 * @param array<string, mixed> $response Response.
 * @return int
 */
function wp_remote_retrieve_response_code( $response ): int {
	return (int) ( $response['response']['code'] ?? 0 );
}

/**
 * Stub.
 *
 * @param array<string, mixed> $response Response.
 * @return string
 */
function wp_remote_retrieve_body( $response ): string {
	return (string) ( $response['body'] ?? '' );
}

/**
 * Stub. JSON encoding, as WordPress's own wrapper does it.
 *
 * @param mixed $data Anything encodable.
 * @return string|false
 */
function wp_json_encode( $data ) {
	return json_encode( $data ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode
}

/**
 * Stub. Identity by default — nothing is hooked in a unit run, so a filtered
 * value is its default.
 *
 * A test that needs to prove the *hook itself* is offered, rather than what a
 * caller does with the value, registers a callable in
 * `$GLOBALS['bwx_forge_test_filters']` under the hook name. That is how #168
 * shows a host with a malware scanner can refuse an upload: there is no way to
 * demonstrate an extension point exists except by extending it.
 *
 * @param string $hook  Hook name.
 * @param mixed  $value Value being filtered.
 * @param mixed  ...$args Further arguments passed to the callback.
 * @return mixed
 */
function apply_filters( string $hook, $value, ...$args ) {
	$registered = $GLOBALS['bwx_forge_test_filters'][ $hook ] ?? null;

	if ( is_callable( $registered ) ) {
		return $registered( $value, ...$args );
	}

	return $value;
}

/**
 * Stub. Records the call, so a unit that must not send mail can be proven not
 * to have sent any. Nothing under test sends.
 *
 * @param string|array<int, string> $to      Recipient.
 * @param string                    $subject Subject.
 * @param string                    $message Body.
 * @return bool
 */
function wp_mail( $to, string $subject = '', string $message = '' ): bool {
	unset( $subject, $message );
	bwx_forge_test_record( 'wp_mail', $to );
	return true;
}

/**
 * Stub of WordPress's own address check, close enough for the rules under test:
 * something, an @, a domain with a dot in it.
 *
 * @param string $email Candidate address.
 * @return string|false The address when it is usable.
 */
function is_email( string $email ) {
	return 1 === preg_match( '/^[^@\s]+@[^@\s.]+(\.[^@\s.]+)+$/', $email ) ? $email : false;
}

$GLOBALS['bwx_forge_test_user_meta'] = array();

/**
 * Stub. Reads from the in-memory user meta store.
 *
 * @param int    $user_id User id.
 * @param string $key     Meta key.
 * @param bool   $single  Whether one value is wanted.
 * @return mixed
 */
function get_user_meta( int $user_id, string $key = '', bool $single = false ) {
	$value = $GLOBALS['bwx_forge_test_user_meta'][ $user_id ][ $key ] ?? '';

	return $single ? $value : array( $value );
}

/**
 * Stub. Writes to the in-memory user meta store.
 *
 * @param int    $user_id User id.
 * @param string $key     Meta key.
 * @param mixed  $value   Value.
 * @return bool
 */
function update_user_meta( int $user_id, string $key, $value ): bool {
	$GLOBALS['bwx_forge_test_user_meta'][ $user_id ][ $key ] = $value;

	return true;
}

/**
 * Stub. No users at all: a step that needs an administrator finds none and
 * leaves the site alone (#568).
 *
 * @param array<string, mixed> $args Query arguments.
 * @return array<int, mixed>
 */
function get_users( array $args = array() ): array {
	return array();
}

/**
 * Stub. The site's timezone, which for a unit test is UTC.
 *
 * @return DateTimeZone
 */
function wp_timezone(): DateTimeZone {
	return new DateTimeZone( 'UTC' );
}

/**
 * Stub. A date in the site's timezone, which for a unit test is UTC.
 *
 * @param string   $format    Date format.
 * @param int|null $timestamp When; now when empty.
 * @return string
 */
function wp_date( string $format, ?int $timestamp = null ): string {
	return gmdate( $format, $timestamp ?? time() );
}

if ( ! function_exists( 'admin_url' ) ) {
	/**
	 * Stub. The studio's admin address, for the Google redirect (#606).
	 *
	 * @param string $path Path under wp-admin.
	 * @return string
	 */
	function admin_url( string $path = '' ): string {
		return 'https://studio.test/wp-admin/' . ltrim( $path, '/' );
	}
}

// WordPress's own secret, which Tenancy\Secrets derives its key from.
if ( ! defined( 'AUTH_KEY' ) ) {
	define( 'AUTH_KEY', 'unit-test-auth-key-not-a-secret' );
}

// Core's own, for the hourly SureCart refresh.
if ( ! defined( 'HOUR_IN_SECONDS' ) ) {
	define( 'HOUR_IN_SECONDS', 3600 );
}

/**
 * Stub. Strips tags, as core does, without the rest of core.
 *
 * @param string $text Text.
 * @return string
 */
function wp_strip_all_tags( string $text, bool $remove_breaks = false ): string {
	$stripped = strip_tags( $text );

	if ( $remove_breaks ) {
		$stripped = (string) preg_replace( '/[\r\n\t ]+/', ' ', $stripped );
	}

	return trim( $stripped );
}

/**
 * Stub. Picks the singular or plural form; no translation.
 *
 * @param string $single      Singular.
 * @param string $plural      Plural.
 * @param int    $number      Count.
 * @param string $text_domain Text domain.
 * @return string
 */
function _n( string $single, string $plural, int $number, string $text_domain = 'default' ): string {
	unset( $text_domain );
	return 1 === $number ? $single : $plural;
}

if ( ! function_exists( 'wp_parse_url' ) ) {
	/**
	 * Stub. WordPress's wrapper over parse_url().
	 *
	 * @param string $url       The address.
	 * @param int    $component A PHP_URL_* constant, or -1 for all parts.
	 * @return mixed
	 */
	function wp_parse_url( string $url, int $component = -1 ) {
		return parse_url( $url, $component ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url
	}
}

if ( ! function_exists( 'untrailingslashit' ) ) {
	/**
	 * Stub.
	 *
	 * @param string $value A path or address.
	 * @return string
	 */
	function untrailingslashit( string $value ): string {
		return rtrim( $value, '/' );
	}
}

/**
 * Stub. Whether the request came over https, as a test stages it.
 *
 * @return bool
 */
function is_ssl(): bool {
	return ! empty( $GLOBALS['bwx_forge_test_ssl'] );
}

/**
 * Stub. The site's environment type, as a test stages it; production, as
 * WordPress itself defaults to, when it does not.
 *
 * @return string
 */
function wp_get_environment_type(): string {
	return (string) ( $GLOBALS['bwx_forge_test_environment'] ?? 'production' );
}

/**
 * Stub. The site's address, as a test stages it.
 *
 * @param string $path Path to append.
 * @return string
 */
function home_url( string $path = '' ): string {
	return (string) ( $GLOBALS['bwx_forge_test_home'] ?? 'https://studio.example.test' ) . $path;
}
