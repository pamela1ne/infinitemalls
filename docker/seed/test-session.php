<?php
/**
 * LOCAL TEST ONLY (wp eval-file): prints a one-hour login cookie for the given user ID, as
 * "name=value; name=value" on one line, so end-to-end tests can act as that user without a password.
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
$supermall_exp   = time() + HOUR_IN_SECONDS;
$supermall_token = WP_Session_Tokens::get_instance( $supermall_uid )->create( $supermall_exp );
echo AUTH_COOKIE . '=' . wp_generate_auth_cookie( $supermall_uid, $supermall_exp, 'auth', $supermall_token ) . '; '
	. LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie( $supermall_uid, $supermall_exp, 'logged_in', $supermall_token ) . "\n";
