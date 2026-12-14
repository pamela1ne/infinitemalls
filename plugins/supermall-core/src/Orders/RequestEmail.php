<?php
/**
 * Shared base of the request emails (Phase 7 step 4a): body built here with WooCommerce's header and footer, plain
 * text from the same lines. Only loaded through `woocommerce_email_classes` (needs WC_Email).
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Orders;

/**
 * Base email.
 */
abstract class RequestEmail extends \WC_Email {

	/**
	 * Body paragraphs (plain text, escaped when output).
	 *
	 * @var list<string>
	 */
	protected array $paragraphs = array();

	/**
	 * Optional link (url, text).
	 *
	 * @var array{0: string, 1: string}|null
	 */
	protected ?array $link = null;

	/**
	 * Sets common fields.
	 */
	public function __construct() {
		$this->placeholders = array(
			'{order_number}' => '',
			'{order_date}'   => '',
			'{request_kind}' => '',
		);
		parent::__construct();
	}

	/**
	 * Sends with the current subject, heading and body.
	 */
	protected function deliver(): void {
		if ( $this->is_enabled() && $this->get_recipient() ) {
			$this->send( $this->get_recipient(), $this->get_subject(), $this->get_content(), $this->get_headers(), $this->get_attachments() );
		}
	}

	/**
	 * HTML body.
	 */
	public function get_content_html() {
		ob_start();
		do_action( 'woocommerce_email_header', $this->get_heading(), $this );
		foreach ( $this->paragraphs as $paragraph ) {
			echo '<p>' . nl2br( esc_html( $paragraph ) ) . '</p>';
		}
		if ( null !== $this->link ) {
			echo '<p><a href="' . esc_url( $this->link[0] ) . '">' . esc_html( $this->link[1] ) . '</a></p>';
		}
		$extra = trim( (string) $this->get_additional_content() );
		if ( '' !== $extra ) {
			echo wp_kses_post( wpautop( wptexturize( $extra ) ) );
		}
		do_action( 'woocommerce_email_footer', $this );
		return (string) ob_get_clean();
	}

	/**
	 * Plain-text body.
	 */
	public function get_content_plain() {
		$out = wp_strip_all_tags( $this->get_heading() ) . "\n\n" . implode( "\n\n", $this->paragraphs ) . "\n\n";
		if ( null !== $this->link ) {
			$out .= $this->link[1] . ': ' . $this->link[0] . "\n\n";
		}
		return $out . wp_strip_all_tags( (string) $this->get_additional_content() );
	}
}
