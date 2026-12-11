<?php
/**
 * Delivery regions: NCR, Luzon, Visayas, Mindanao, by WooCommerce's Philippine province codes.
 *
 * Codes from WooCommerce 11.3.1 i18n/states.php ('PH', 82 entries; "00" is Metro Manila). Every code is in
 * exactly one region (checked by RegionsTest).
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Shipping;

/**
 * The four delivery regions and the free-delivery threshold (owner decision 2026-12-11).
 */
final class Regions {

	/**
	 * Free delivery from this order amount in pesos, after discount codes (owner: "Free over ₱1,500").
	 */
	public const FREE_DELIVERY_MIN = '1500';

	/**
	 * Region name => province codes. Order = WooCommerce zone order.
	 */
	public const REGIONS = array(
		'NCR (Metro Manila)' => array( '00' ),
		'Luzon'              => array(
			// CAR.
			'ABR',
			'APA',
			'BEN',
			'IFU',
			'KAL',
			'MOU',
			// Ilocos, Cagayan Valley.
			'ILN',
			'ILS',
			'LUN',
			'PAN',
			'BTN',
			'CAG',
			'ISA',
			'NUV',
			'QUI',
			// Central Luzon.
			'AUR',
			'BAN',
			'BUL',
			'NUE',
			'PAM',
			'TAR',
			'ZMB',
			// Calabarzon, Mimaropa.
			'BTG',
			'CAV',
			'LAG',
			'QUE',
			'RIZ',
			'MAD',
			'MDC',
			'MDR',
			'PLW',
			'ROM',
			// Bicol.
			'ALB',
			'CAN',
			'CAS',
			'CAT',
			'MAS',
			'SOR',
		),
		'Visayas'            => array(
			'AKL',
			'ANT',
			'CAP',
			'GUI',
			'ILI',
			'NEC',
			'NER',
			'BOH',
			'CEB',
			'SIQ',
			'BIL',
			'EAS',
			'LEY',
			'NSA',
			'WSA',
			'SLE',
		),
		'Mindanao'           => array(
			'ZAN',
			'ZAS',
			'ZSI',
			'BUK',
			'CAM',
			'LAN',
			'MSC',
			'MSR',
			'COM',
			'DAV',
			'DAS',
			'DAC',
			'DAO',
			'NCO',
			'SAR',
			'SCO',
			'SUK',
			'AGN',
			'AGS',
			'DIN',
			'SUN',
			'SUR',
			'BAS',
			'LAS',
			'MAG',
			'SLU',
			'TAW',
		),
	);
}
