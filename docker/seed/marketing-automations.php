<?php
/**
 * LOCAL ONLY: builds the three approved marketing automations (docs/content/marketing-email-drafts.md) the way the
 * owner will build them in MailPoet → Automations (DEPLOYMENT.md), then activates them through MailPoet's own update
 * path, so supermall-core's activation check runs. Re-running replaces them.
 * Run: wp eval-file /seed/marketing-automations.php
 */
use MailPoet\Automation\Engine\Builder\UpdateAutomationController;
use MailPoet\Automation\Engine\Storage\AutomationStorage;
use MailPoet\Automation\Engine\Templates\AutomationBuilder;
use MailPoet\Automation\Integrations\MailPoet\Templates\EmailFactory;
use MailPoet\DI\ContainerWrapper;

if ( ! in_array( wp_parse_url( home_url(), PHP_URL_HOST ), array( 'localhost', '127.0.0.1' ), true ) ) {
	WP_CLI::error( 'Local test store only.' );
}
global $wpdb;
$c       = ContainerWrapper::getInstance();
$storage = $c->get( AutomationStorage::class );
$update  = $c->get( UpdateAutomationController::class );
$emails  = $c->get( EmailFactory::class );
$builder = $c->get( AutomationBuilder::class );

// Remove earlier copies.
foreach ( $wpdb->get_col( "SELECT id FROM {$wpdb->prefix}mailpoet_automations WHERE name LIKE 'Supermall:%'" ) as $old ) {
	$update->updateAutomation( (int) $old, array( 'status' => 'trash' ) );
	$c->get( \MailPoet\Automation\Engine\Builder\DeleteAutomationController::class )->deleteAutomation( (int) $old );
}

$p      = static fn( string $html ): array => array( 'type' => 'text', 'text' => '<p>' . $html . '</p>' );
$h      = static fn( string $text ): array => array( 'type' => 'text', 'text' => '<h1 style="text-align: center;"><strong>' . $text . '</strong></h1>' );
$button = static fn( string $text, string $url ): array => array(
	'type'   => 'button',
	'text'   => $text,
	'url'    => $url,
	'styles' => array(
		'block' => array(
			'backgroundColor' => '#1f6f43',
			'borderColor'     => '#1f6f43',
			'borderWidth'     => '0px',
			'borderRadius'    => '6px',
			'borderStyle'     => 'solid',
			'width'           => '240px',
			'lineHeight'      => '48px',
			'fontColor'       => '#ffffff',
			'fontFamily'      => 'Arial',
			'fontSize'        => '17px',
			'fontWeight'      => 'bold',
			'textAlign'       => 'center',
		),
	),
);
$hi     = 'Hi [subscriber:firstname | default:there],';
$body   = static function ( array $blocks ): array {
	$section = static fn( string $bg, array $inner ): array => array(
		'type'        => 'container',
		'orientation' => 'horizontal',
		'styles'      => array( 'block' => array( 'backgroundColor' => $bg ) ),
		'blocks'      => array(
			array(
				'type'        => 'container',
				'orientation' => 'vertical',
				'styles'      => array( 'block' => array( 'backgroundColor' => 'transparent' ) ),
				'blocks'      => $inner,
			),
		),
	);
	$footer  = array(
		'type'   => 'footer',
		'text'   => '<p><a href="[link:subscription_unsubscribe_url]">Unsubscribe</a> | <a href="[link:subscription_manage_url]">Manage subscription</a><br />[site:title]<br />[OWNER business address]</p>',
		'styles' => array(
			'block' => array( 'backgroundColor' => 'transparent' ),
			'text'  => array( 'fontColor' => '#222222', 'fontFamily' => 'Arial', 'fontSize' => '12px', 'textAlign' => 'center' ),
			'link'  => array( 'fontColor' => '#1f6f43', 'textDecoration' => 'underline' ),
		),
	);
	return array(
		'content'      => array(
			'type'        => 'container',
			'orientation' => 'vertical',
			'styles'      => array( 'block' => array( 'backgroundColor' => 'transparent' ) ),
			'blocks'      => array( $section( '#ffffff', $blocks ), $section( '#f6f6f6', array( $footer ) ) ),
		),
		'globalStyles' => array(
			'text'    => array( 'fontColor' => '#1d1d1d', 'fontFamily' => 'Arial', 'fontSize' => '16px' ),
			'h1'      => array( 'fontColor' => '#1d1d1d', 'fontFamily' => 'Arial', 'fontSize' => '26px' ),
			'h2'      => array( 'fontColor' => '#1d1d1d', 'fontFamily' => 'Arial', 'fontSize' => '22px' ),
			'h3'      => array( 'fontColor' => '#1d1d1d', 'fontFamily' => 'Arial', 'fontSize' => '20px' ),
			'link'    => array( 'fontColor' => '#1f6f43', 'textDecoration' => 'underline' ),
			'wrapper' => array( 'backgroundColor' => '#ffffff' ),
			'body'    => array( 'backgroundColor' => '#eeeeee' ),
		),
	);
};
$cart_products = array(
	'type'                     => 'abandonedCartContent',
	'withLayout'               => true,
	'amount'                   => '10',
	'contentType'              => 'product',
	'postStatus'               => 'publish',
	'inclusionType'            => 'include',
	'displayType'              => 'titleOnly',
	'titleFormat'              => 'h3',
	'titleAlignment'           => 'left',
	'titleIsLink'              => false,
	'imageFullWidth'           => false,
	'titlePosition'            => 'abovePost',
	'featuredImagePosition'    => 'left',
	'pricePosition'            => 'below',
	'readMoreType'             => 'none',
	'readMoreText'             => '',
	'readMoreButton'           => array(),
	'sortBy'                   => 'newest',
	'showDivider'              => true,
	'divider'                  => array(
		'type'    => 'divider',
		'styles'  => array( 'block' => array( 'backgroundColor' => 'transparent', 'padding' => '13px', 'borderStyle' => 'solid', 'borderWidth' => '1px', 'borderColor' => '#dddddd' ) ),
		'context' => 'abandonedCartContent.divider',
	),
	'backgroundColor'          => '#ffffff',
	'backgroundColorAlternate' => '#ffffff',
);

$order_products                   = $cart_products;
$order_products['type']           = 'dynamicProducts';
$order_products['dynamicProductsType'] = 'order';
$order_products['titleIsLink']    = true;
$order_products['readMoreType']   = 'link';
$order_products['readMoreText']   = 'Write a review';
$order_products['pricePosition']  = 'hidden';
$order_products['divider']['context'] = 'dynamicProducts.divider';

$defs = array(
	'welcome' => array(
		'name'    => 'Supermall: Welcome',
		'subject' => 'Welcome to infinitemalls',
		'blocks'  => array(
			$h( 'Welcome to infinitemalls' ),
			$p( $hi ),
			$p( 'You’re on the list. We’ll email you about new products, offers and practical tips. Not every day, and only things we think are useful.' ),
			$p( '• Delivery across the Philippines; pay by [OWNER payment methods live at launch]<br />• Returns within 7 days of delivery (see our Returns page)<br />• Questions? Reply to this email or write to [OWNER customer-service email]' ),
			$button( 'Shop now', '[site:homepage_url]' ),
		),
		'steps'   => fn( int $email ) => array(
			array( 'key' => 'mailpoet:someone-subscribes' ),
			array( 'key' => 'core:delay', 'args' => array( 'delay' => 10, 'delay_type' => 'MINUTES' ) ),
			array( 'key' => 'mailpoet:send-email', 'args' => array( 'email_id' => $email, 'name' => 'Welcome', 'subject' => 'Welcome to infinitemalls' ) ),
		),
		'meta'    => array( 'mailpoet:run-once-per-subscriber' => true ),
	),
	'cart'    => array(
		'name'    => 'Supermall: Abandoned cart',
		'subject' => 'Still thinking it over?',
		'blocks'  => array(
			$p( $hi ),
			$p( 'You left these items in your cart:' ),
			$cart_products,
			$p( 'Your cart is saved. Prices and stock can change, so the price at checkout is the one that counts.' ),
			$button( 'Go to my cart', '[site:homepage_url]/cart/' ),
		),
		'steps'   => fn( int $email ) => array(
			array( 'key' => 'woocommerce:abandoned-cart', 'args' => array( 'wait' => 30 ) ),
			array( 'key' => 'core:delay', 'args' => array( 'delay' => 30, 'delay_type' => 'MINUTES' ) ),
			array( 'key' => 'mailpoet:send-email', 'args' => array( 'email_id' => $email, 'name' => 'Abandoned cart', 'subject' => 'Still thinking it over?' ) ),
		),
		'meta'    => array(),
	),
	'review'  => array(
		'name'    => 'Supermall: Review request',
		'subject' => 'How was your recent order?',
		'blocks'  => array(
			$p( $hi ),
			$p( 'Your order arrived a week ago. Would you tell other customers what you think? It takes a minute and helps them choose.' ),
			$order_products,
			$p( 'Something not right? Reply to this email and we’ll help.' ),
		),
		'steps'   => fn( int $email ) => array(
			array( 'key' => 'woocommerce:order-status-changed', 'args' => array( 'from' => 'any', 'to' => 'wc-completed' ) ),
			array( 'key' => 'core:delay', 'args' => array( 'delay' => 8, 'delay_type' => 'DAYS' ) ),
			array( 'key' => 'mailpoet:send-email', 'args' => array( 'email_id' => $email, 'name' => 'Review request', 'subject' => 'How was your recent order?' ) ),
		),
		'meta'    => array(),
	),
);

$out = array();
foreach ( $defs as $slug => $def ) {
	$email_id   = $emails->createEmail( array( 'subject' => $def['subject'], 'preheader' => '', 'content' => $body( $def['blocks'] ) ) );
	$automation = $builder->createFromSequence( $def['name'], ( $def['steps'] )( (int) $email_id ), $def['meta'] );
	$id         = $storage->createAutomation( $automation );
	$emails->setAutomationIdForEmails( $storage->getAutomation( $id ) );
	try {
		// Saving the steps through MailPoet's update path stores each email's settings, as its editor does.
		$steps = array_map( static fn( $step ) => $step->toArray(), $storage->getAutomation( $id )->getSteps() );
		$update->updateAutomation( $id, array( 'steps' => $steps, 'status' => 'active' ) );
		$out[ $slug ] = array( 'id' => $id, 'email' => (int) $email_id, 'status' => 'active' );
	} catch ( \Throwable $e ) {
		$out[ $slug ] = array( 'id' => $id, 'error' => $e->getMessage() . ' ' . wp_json_encode( method_exists( $e, 'getErrors' ) ? $e->getErrors() : null ) );
	}
}
echo wp_json_encode( $out ) . "\n";
