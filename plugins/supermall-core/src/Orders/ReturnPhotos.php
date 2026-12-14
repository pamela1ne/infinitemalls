<?php
/**
 * Return photos (Phase 7 step 4b): checked, re-saved without metadata (location, camera), stored under random names
 * in a folder with a random name, never in the media library, and shown only through a permission check.
 *
 * - Accepted: JPEG, PNG or WebP, at most RequestRules::PHOTO_BYTES and RequestRules::PHOTO_SIDE pixels a side, at
 *   most RequestRules::PHOTOS_MAX per request. Each is opened with GD (which keeps no metadata), turned upright,
 *   shrunk to at most 1600 pixels a side and saved as a new JPEG. GD is required: without it photos are refused.
 * - Viewers: admins (manage_woocommerce) and the supplier whose part holds the returned items.
 * - Deleted with their order.
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Orders;

use Supermall\Suppliers\SupplierOrders;

/**
 * Storage and viewing.
 */
final class ReturnPhotos {

	/**
	 * Option holding the random part of the folder name.
	 */
	private const DIR_OPTION = 'supermall_return_photos_dir';

	/**
	 * Largest side after re-saving.
	 */
	private const MAX_SIDE = 1600;

	/**
	 * Hooks.
	 */
	public function register(): void {
		add_action( 'template_redirect', array( self::class, 'serve' ), 1 );
		add_action( 'woocommerce_before_delete_order', array( self::class, 'delete_for_order' ) );
	}

	/**
	 * Folder for the photos (created with an empty index.php on first use).
	 */
	private static function dir(): string {
		$key = (string) get_option( self::DIR_OPTION, '' );
		if ( 1 !== preg_match( '/^[a-f0-9]{32}\z/', $key ) ) {
			$key = bin2hex( random_bytes( 16 ) );
			update_option( self::DIR_OPTION, $key, false );
		}
		$dir = trailingslashit( wp_upload_dir( null, false )['basedir'] ) . 'supermall-returns-' . $key;
		if ( ! is_dir( $dir ) && wp_mkdir_p( $dir ) ) {
			file_put_contents( $dir . '/index.php', "<?php\n// Silence.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- one empty index file.
		}
		return $dir;
	}

	/**
	 * Path of a stored photo, or '' for a name this plugin did not make.
	 *
	 * @param string $name File name.
	 */
	public static function path( string $name ): string {
		return RequestRules::is_photo_name( $name ) ? self::dir() . '/' . $name : '';
	}

	/**
	 * Uploaded files of one form field as a list.
	 *
	 * @param mixed $field The $_FILES entry.
	 * @return list<array{tmp: string, size: int, error: int}>
	 */
	public static function uploaded( $field ): array {
		$out = array();
		if ( ! is_array( $field ) || ! isset( $field['tmp_name'], $field['size'], $field['error'] ) ) {
			return $out;
		}
		$tmp   = (array) $field['tmp_name'];
		$size  = (array) $field['size'];
		$error = (array) $field['error'];
		foreach ( $tmp as $i => $path ) {
			if ( UPLOAD_ERR_NO_FILE === (int) ( $error[ $i ] ?? UPLOAD_ERR_NO_FILE ) ) {
				continue;
			}
			$out[] = array(
				'tmp'   => (string) $path,
				'size'  => (int) ( $size[ $i ] ?? 0 ),
				'error' => (int) ( $error[ $i ] ?? 0 ),
			);
		}
		return $out;
	}

	/**
	 * Checks and stores uploaded photos. Nothing is kept when any photo is refused.
	 *
	 * @param list<array{tmp: string, size: int, error: int}> $files Uploaded files.
	 * @return array{ok: bool, problem: string, names: list<string>}
	 */
	public static function store( array $files ): array {
		$fail = static fn( string $problem ): array => array(
			'ok'      => false,
			'problem' => $problem,
			'names'   => array(),
		);
		if ( count( $files ) > RequestRules::PHOTOS_MAX ) {
			return $fail( 'photo_count' );
		}
		foreach ( $files as $file ) {
			if ( UPLOAD_ERR_INI_SIZE === $file['error'] || UPLOAD_ERR_FORM_SIZE === $file['error'] || $file['size'] > RequestRules::PHOTO_BYTES ) {
				return $fail( 'photo_size' );
			}
			if ( UPLOAD_ERR_OK !== $file['error'] || ! is_uploaded_file( $file['tmp'] ) ) {
				return $fail( 'photo_failed' );
			}
			$info = @getimagesize( $file['tmp'] ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a non-image is refused below.
			if ( ! is_array( $info ) || ! in_array( $info['mime'] ?? '', array( 'image/jpeg', 'image/png', 'image/webp' ), true ) ) {
				return $fail( 'photo_type' );
			}
			if ( (int) $info[0] < 1 || (int) $info[1] < 1 || (int) $info[0] > RequestRules::PHOTO_SIDE || (int) $info[1] > RequestRules::PHOTO_SIDE ) {
				return $fail( 'photo_type' );
			}
		}
		$names = array();
		foreach ( $files as $file ) {
			$name = self::resave( $file['tmp'] );
			if ( '' === $name ) {
				self::delete( $names );
				return $fail( 'photo_failed' );
			}
			$names[] = $name;
		}
		return array(
			'ok'      => true,
			'problem' => '',
			'names'   => $names,
		);
	}

	/**
	 * Opens a photo with GD and saves a new JPEG without metadata. Returns the new name, or '' on failure.
	 *
	 * @param string $tmp Uploaded file.
	 */
	private static function resave( string $tmp ): string {
		if ( ! function_exists( 'wp_get_image_editor' ) ) {
			require_once ABSPATH . 'wp-admin/includes/image.php';
		}
		$only_gd = static fn(): array => array( 'WP_Image_Editor_GD' );
		add_filter( 'wp_image_editors', $only_gd, PHP_INT_MAX );
		$editor  = wp_get_image_editor( $tmp );
		remove_filter( 'wp_image_editors', $only_gd, PHP_INT_MAX );
		if ( is_wp_error( $editor ) || ! $editor instanceof \WP_Image_Editor_GD ) {
			return '';
		}
		$editor->maybe_exif_rotate();
		$size = $editor->get_size();
		if ( max( (int) $size['width'], (int) $size['height'] ) > self::MAX_SIDE ) {
			$editor->resize( self::MAX_SIDE, self::MAX_SIDE, false );
		}
		$editor->set_quality( 82 );
		$name  = bin2hex( random_bytes( 16 ) ) . '.jpg';
		$saved = $editor->save( self::dir() . '/' . $name, 'image/jpeg' );
		return is_wp_error( $saved ) ? '' : $name;
	}

	/**
	 * Deletes stored photos.
	 *
	 * @param string[] $names File names.
	 */
	public static function delete( array $names ): void {
		foreach ( $names as $name ) {
			$path = self::path( (string) $name );
			if ( '' !== $path && is_file( $path ) ) {
				wp_delete_file( $path );
			}
		}
	}

	/**
	 * Deletes the photos of an order's requests when the order is deleted.
	 *
	 * @param mixed $order_id Order ID.
	 */
	public static function delete_for_order( $order_id ): void {
		$order = wc_get_order( (int) $order_id );
		if ( ! $order instanceof \WC_Order || $order instanceof \WC_Order_Refund ) {
			return;
		}
		foreach ( RequestRules::requests( $order->get_meta( RequestRules::META ) ) as $request ) {
			self::delete( $request['photos'] );
		}
	}

	/**
	 * Address that shows a photo (only to someone allowed to see it).
	 *
	 * @param int    $order_id Customer order ID.
	 * @param string $name     Photo name.
	 */
	public static function url( int $order_id, string $name ): string {
		return add_query_arg(
			array(
				'supermall_return_photo' => $name,
				'order'                  => $order_id,
			),
			home_url( '/' )
		);
	}

	/**
	 * Whether the current user may see the photos of a request: admins, and the supplier whose part holds its items.
	 *
	 * @param \WC_Order            $order   Customer order.
	 * @param array<string, mixed> $request Request.
	 */
	public static function can_view( \WC_Order $order, array $request ): bool {
		if ( current_user_can( 'manage_woocommerce' ) ) {
			return true;
		}
		if ( ! is_user_logged_in() || ! class_exists( SupplierOrders::class ) ) {
			return false;
		}
		$lines = CancelRequests::lines( $order );
		foreach ( array_keys( $request['items'] ) as $item ) {
			$part = $lines[ $item ]['part'] ?? null;
			if ( $part instanceof \WC_Order && $part->get_id() !== $order->get_id() && null !== SupplierOrders::supplier_order( $part->get_id() ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Sends a photo to someone allowed to see it; everyone else gets 404.
	 */
	public static function serve(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only; permission checked below.
		if ( ! isset( $_GET['supermall_return_photo'] ) ) {
			return;
		}
		$name     = sanitize_file_name( wp_unslash( $_GET['supermall_return_photo'] ) );
		$order_id = isset( $_GET['order'] ) ? absint( $_GET['order'] ) : 0;
		// phpcs:enable
		$order = $order_id > 0 ? wc_get_order( $order_id ) : false;
		$found = false;
		if ( RequestRules::is_photo_name( $name ) && $order instanceof \WC_Order && ! $order instanceof \WC_Order_Refund ) {
			foreach ( RequestRules::requests( $order->get_meta( RequestRules::META ) ) as $request ) {
				if ( in_array( $name, $request['photos'], true ) && self::can_view( $order, $request ) ) {
					$found = true;
				}
			}
		}
		$path = $found ? self::path( $name ) : '';
		if ( '' === $path || ! is_file( $path ) ) {
			status_header( 404 );
			nocache_headers();
			exit;
		}
		nocache_headers();
		header( 'Content-Type: image/jpeg' );
		header( 'Content-Length: ' . (string) filesize( $path ) );
		header( 'Content-Disposition: inline; filename="return-photo.jpg"' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'X-Robots-Tag: noindex' );
		readfile( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- streams a checked file.
		exit;
	}
}
