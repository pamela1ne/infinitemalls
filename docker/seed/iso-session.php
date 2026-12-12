<?php
/**
 * LOCAL TEST ONLY (wp eval-file): signs in the given user for one hour and prints JSON
 * {"cookie": "...", "nonces": {action: nonce}} on one line. The nonces are minted for that browser session, so
 * the isolation tests can send requests with valid nonces (the worst case: a supplier who copies a nonce from
 * their own dashboard and reuses it on another supplier's product or order).
 *
 * Usage: wp eval-file /seed/iso-session.php <user-id> <nonce-action> [<nonce-action> ...]
 *
 * @package Supermall
 */

$supermall_uid = isset( $args[0] ) ? (int) $args[0] : 0;
if ( ! $supermall_uid || ! get_userdata( $supermall_uid ) ) {
	WP_CLI::error( 'Unknown user ID.' );
}
if ( ! in_array( wp_parse_url( home_url(), PHP_URL_HOST ), array( 'localhost', '127.0.0.1' ), true ) ) {
	WP_CLI::error( 'Local test store only.' );
}
$supermall_exp       = time() + HOUR_IN_SECONDS;
$supermall_token     = WP_Session_Tokens::get_instance( $supermall_uid )->create( $supermall_exp );
$supermall_logged_in = wp_generate_auth_cookie( $supermall_uid, $supermall_exp, 'logged_in', $supermall_token );

// wp_create_nonce() ties the nonce to the session token read from the logged-in cookie.
$_COOKIE[ LOGGED_IN_COOKIE ] = $supermall_logged_in;
wp_set_current_user( $supermall_uid );

$supermall_nonces = array();
foreach ( array_slice( $args, 1 ) as $supermall_action ) {
	$supermall_nonces[ $supermall_action ] = wp_create_nonce( $supermall_action );
}
echo wp_json_encode(
	array(
		'cookie' => AUTH_COOKIE . '=' . wp_generate_auth_cookie( $supermall_uid, $supermall_exp, 'auth', $supermall_token ) . '; '
			. LOGGED_IN_COOKIE . '=' . $supermall_logged_in,
		'nonces' => $supermall_nonces,
	)
) . "\n";
