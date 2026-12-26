<?php
/**
 * Candidate for WordPress Trac #64481. Not a standalone plugin.
 */

/**
 * Extracts a comparable HTTP(S) origin.
 *
 * @since 7.3.0
 *
 * @param string $url         URL to parse.
 * @param bool   $origin_only Whether paths, queries and fragments are forbidden.
 * @return string|null Canonical origin or null on invalid input.
 */
function rest_fetch_metadata_origin( $url, $origin_only = false ) {
	if ( ! is_string( $url ) || '' === $url || preg_match( '/[\x00-\x20\x7f,\\\\]/', $url ) ) {
		return null;
	}

	if ( $origin_only && ! preg_match( '~^https?://(?:\[[0-9a-f:.]+\]|[a-z0-9.-]+)(?::[0-9]+)?$~iD', $url ) ) {
		return null;
	}

	$parts = wp_parse_url( $url );
	if ( ! is_array( $parts ) || empty( $parts['scheme'] ) || empty( $parts['host'] )
		|| isset( $parts['user'] ) || isset( $parts['pass'] )
		|| ( $origin_only && ( isset( $parts['path'] ) || isset( $parts['query'] ) || isset( $parts['fragment'] ) ) ) ) {
		return null;
	}

	$scheme = strtolower( $parts['scheme'] );
	if ( ! in_array( $scheme, array( 'https', 'http' ), true ) ) {
		return null;
	}

	$host = strtolower( $parts['host'] );
	if ( '[' === substr( $host, 0, 1 ) && ']' === substr( $host, -1 ) ) {
		$ip = inet_pton( substr( $host, 1, -1 ) );
		if ( false === $ip || 16 !== strlen( $ip ) ) {
			return null;
		}
		$host = '[' . bin2hex( $ip ) . ']';
	} elseif ( ! preg_match( '/^[a-z0-9.-]+$/D', $host ) ) {
		return null;
	}

	$port = isset( $parts['port'] ) ? $parts['port'] : ( 'https' === $scheme ? 443 : 80 );
	if ( $port < 1 || $port > 65535 ) {
		return null;
	}

	return $scheme . '://' . $host . ':' . $port;
}

/**
 * Evaluates browser request metadata without authenticating a user.
 *
 * @since 7.3.0
 *
 * @param string      $method HTTP method after overrides.
 * @param string|null $site   Sec-Fetch-Site request header.
 * @param string|null $origin Origin request header.
 * @param string      $target Configured REST URL.
 * @return string Decision reason.
 */
function rest_fetch_metadata_decision( $method, $site, $origin, $target ) {
	if ( in_array( strtoupper( $method ), array( 'GET', 'HEAD', 'OPTIONS' ), true ) ) {
		return 'not_applicable';
	}

	// Do not assume sibling subdomains share the same trust boundary.
	if ( in_array( $site, array( 'cross-site', 'same-site' ), true ) ) {
		return 'cross_site';
	}

	if ( null !== $origin ) {
		$source = rest_fetch_metadata_origin( $origin, true );
		$target = rest_fetch_metadata_origin( $target );
		if ( null === $source || null === $target ) {
			return 'origin_invalid';
		}
		if ( $source !== $target ) {
			return 'origin_mismatch';
		}

		return 'same_origin';
	}

	if ( 'same-origin' === $site ) {
		return 'same_origin';
	}

	// Legacy clients and unknown values retain existing authentication checks.
	return 'no_signal';
}

/**
 * Adds opt-in Fetch Metadata protection to authenticated REST HTTP requests.
 *
 * Authentication must already have succeeded. This is not a replacement for
 * nonces, authentication, permission callbacks or route validation.
 *
 * @since 7.3.0
 *
 * @global mixed $wp_rest_auth_cookie
 * @global mixed $wp_rest_application_password_status
 *
 * @param WP_REST_Request $request Incoming HTTP request.
 * @return WP_Error|null Error in enforcement mode, null otherwise.
 */
function rest_check_fetch_metadata( $request ) {
	global $wp_rest_auth_cookie, $wp_rest_application_password_status;

	if ( true !== $wp_rest_auth_cookie || ! is_user_logged_in()
		|| $wp_rest_application_password_status instanceof WP_User
		|| in_array( $request->get_method(), array( 'GET', 'HEAD', 'OPTIONS' ), true ) ) {
		return null;
	}

	/**
	 * Filters the Fetch Metadata mode for a cookie-authenticated REST request.
	 *
	 * Enable only for reviewed, same-origin routes. "report" observes rejected
	 * decisions without blocking; "enforce" rejects them. Other values are off.
	 *
	 * @since 7.3.0
	 *
	 * @param string          $mode    Protection mode. Default 'off'.
	 * @param WP_REST_Request $request REST request.
	 */
	$mode = apply_filters( 'rest_fetch_metadata_mode', 'off', $request );

	if ( ! in_array( $mode, array( 'report', 'enforce' ), true ) ) {
		return null;
	}

	// This response depends on request metadata and must not be shared-cached.
	add_filter( 'rest_send_nocache_headers', '__return_true', 20 );

	$decision = rest_fetch_metadata_decision(
		$request->get_method(),
		$request->get_header( 'sec-fetch-site' ),
		$request->get_header( 'origin' ),
		rest_url()
	);

	if ( ! in_array( $decision, array( 'cross_site', 'origin_invalid', 'origin_mismatch' ), true ) ) {
		return null;
	}

	/**
	 * Fires when the Fetch Metadata policy would reject a REST request.
	 *
	 * The reason is a fixed token; no request body, nonce or origin is passed.
	 *
	 * @since 7.3.0
	 *
	 * @param string $decision Reason for the decision.
	 * @param string $mode     Current mode.
	 */
	do_action( 'rest_fetch_metadata_rejected', $decision, $mode );

	if ( 'enforce' === $mode ) {
		return new WP_Error( 'rest_fetch_metadata_rejected', __( 'Request origin is not allowed.' ), array( 'status' => 403 ) );
	}

	return null;
}
