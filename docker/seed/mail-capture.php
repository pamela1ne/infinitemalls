<?php
/**
 * Plugin Name: LOCAL mail capture (test only)
 * Writes every email to uploads/mail-capture/ instead of sending.
 */
add_filter( 'pre_wp_mail', function ( $null, $atts ) {
	$dir = WP_CONTENT_DIR . '/uploads/mail-capture';
	wp_mkdir_p( $dir );
	$n = count( glob( $dir . '/*.json' ) ) + 1;
	file_put_contents( sprintf( '%s/%03d.json', $dir, $n ), wp_json_encode( array(
		'to' => $atts['to'], 'subject' => $atts['subject'], 'headers' => $atts['headers'], 'message' => $atts['message'],
	), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE ) );
	return true;
}, 10, 2 );
