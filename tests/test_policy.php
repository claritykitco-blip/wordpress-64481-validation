<?php
// Isolated candidate tests. No network, no real authentication, no WordPress server.
error_reporting( E_ALL );
function wp_parse_url( $url ) { return parse_url( $url ); }
function is_user_logged_in() { return $GLOBALS['logged_in']; }
function apply_filters( $name, $value, ...$args ) {
	if ( 'rest_fetch_metadata_mode' === $name ) {
		return $GLOBALS['mode'];
	}
	return $value;
}
function add_filter( $name, $callback, $priority ) {
	$GLOBALS['added_filters'][] = array( $name, $callback, $priority );
}
function do_action( $name, ...$args ) {
	$GLOBALS['actions'][] = array( $name, ...$args );
}
function rest_url() { return 'https://example.test/wp-json/'; }
function __( $message ) { return $message; }
class WP_User {}
class WP_Error {
	public $code;
	public $data;
	public function __construct( $code, $message, $data ) {
		$this->code = $code;
		$this->data = $data;
	}
}
class WP_REST_Request {
	private $method;
	private $headers;
	public function __construct( $method, $headers ) {
		$this->method = $method;
		$this->headers = $headers;
	}
	public function get_method() { return $this->method; }
	public function get_header( $key ) { return $this->headers[ $key ] ?? null; }
}
require __DIR__ . '/../prototype/defensive-policy.php';

$count = 0;
function check( $condition, $message ) {
	global $count;
	++$count;
	if ( ! $condition ) {
		fwrite( STDERR, 'FAIL: ' . $message . PHP_EOL );
		exit( 1 );
	}
}

$vectors = json_decode( file_get_contents( __DIR__ . '/vectors.json' ), true, 512, JSON_THROW_ON_ERROR );
foreach ( $vectors as $i => $vector ) {
	list( $method, $site, $origin, $target, $expected ) = $vector;
	$actual = rest_fetch_metadata_decision( $method, $site, $origin, $target );
	check( $expected === $actual, 'vector ' . ( $i + 1 ) . ': ' . $actual . ' != ' . $expected );
}

// Mode, auth and method checks. All inputs are synthetic.
function reset_case( $mode, $cookie = true, $logged = true, $app = null ) {
	$GLOBALS['mode'] = $mode;
	$GLOBALS['wp_rest_auth_cookie'] = $cookie;
	$GLOBALS['logged_in'] = $logged;
	$GLOBALS['wp_rest_application_password_status'] = $app;
	$GLOBALS['added_filters'] = array();
	$GLOBALS['actions'] = array();
}
$cross = new WP_REST_Request( 'POST', array( 'sec-fetch-site' => 'cross-site' ) );
$same = new WP_REST_Request( 'PATCH', array( 'sec-fetch-site' => 'same-origin', 'origin' => 'https://example.test' ) );
$legacy = new WP_REST_Request( 'DELETE', array() );
$read = new WP_REST_Request( 'GET', array( 'sec-fetch-site' => 'cross-site' ) );
foreach ( array( 'off', '', 'invalid' ) as $mode ) {
	reset_case( $mode );
	check( null === rest_check_fetch_metadata( $cross ), 'disabled mode does not interfere' );
	check( array() === $GLOBALS['actions'], 'disabled mode does not emit actions' );
	check( array() === $GLOBALS['added_filters'], 'disabled mode does not change caching' );
}
reset_case( 'report' );
check( null === rest_check_fetch_metadata( $cross ), 'report mode does not block' );
check( array( array( 'rest_fetch_metadata_rejected', 'cross_site', 'report' ) ) === $GLOBALS['actions'], 'report emits only fixed reason and mode' );
check( array( array( 'rest_send_nocache_headers', '__return_true', 20 ) ) === $GLOBALS['added_filters'], 'report requests no-cache' );

reset_case( 'enforce' );
$error = rest_check_fetch_metadata( $cross );
check( $error instanceof WP_Error, 'enforce rejects' );
check( 'rest_fetch_metadata_rejected' === $error->code && 403 === $error->data['status'], 'enforce returns 403' );
check( array( array( 'rest_fetch_metadata_rejected', 'cross_site', 'enforce' ) ) === $GLOBALS['actions'], 'enforce emits fixed reason' );
check( array( array( 'rest_send_nocache_headers', '__return_true', 20 ) ) === $GLOBALS['added_filters'], 'rejected response requests no-cache' );

foreach ( array( $same, $legacy ) as $request ) {
	reset_case( 'enforce' );
	check( null === rest_check_fetch_metadata( $request ), 'same-origin or no signal delegates to existing checks' );
	check( array() === $GLOBALS['actions'], 'no rejection action' );
	check( array( array( 'rest_send_nocache_headers', '__return_true', 20 ) ) === $GLOBALS['added_filters'], 'selected request requests no-cache' );
}

foreach ( array( array( false, true, null ), array( true, false, null ), array( true, true, new WP_User() ) ) as $auth ) {
	reset_case( 'enforce', ...$auth );
	check( null === rest_check_fetch_metadata( $cross ), 'non-cookie, anonymous or application-password request is not blocked' );
	check( array() === $GLOBALS['actions'] && array() === $GLOBALS['added_filters'], 'out-of-scope auth unchanged' );
}
reset_case( 'enforce' );
check( null === rest_check_fetch_metadata( $read ), 'safe method skipped' );
check( array() === $GLOBALS['actions'] && array() === $GLOBALS['added_filters'], 'safe method unchanged' );
echo "PASS: $count assertions (isolated PHP harness)." . PHP_EOL;
