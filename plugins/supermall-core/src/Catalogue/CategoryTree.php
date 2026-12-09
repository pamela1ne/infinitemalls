<?php
/**
 * Launch category structure for a general-merchandise store (Philippines).
 *
 * Single source of truth for migration 0003 and the category icons. Slugs are permanent
 * (they are in URLs): add new entries freely, but never rename or remove a slug here.
 * Names can be changed later in wp-admin; the migration never overwrites existing terms.
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Catalogue;

/**
 * Two-level category tree: department => subcategories.
 */
final class CategoryTree {

	/**
	 * Ordered departments.
	 *
	 * @return array<string, array{name: string, icon: string, children: array<string, string>}>
	 */
	public static function definition(): array {
		return array(
			'mobiles-gadgets'        => array(
				'name'     => 'Mobiles & Gadgets',
				'icon'     => 'smartphone',
				'children' => array(
					'smartphones'             => 'Smartphones',
					'tablets'                 => 'Tablets',
					'wearables'               => 'Wearables & Smartwatches',
					'power-banks-chargers'    => 'Power Banks & Chargers',
					'phone-cases-accessories' => 'Phone Cases & Accessories',
					'earphones-headphones'    => 'Earphones & Headphones',
				),
			),
			'computers-laptops'      => array(
				'name'     => 'Computers & Laptops',
				'icon'     => 'laptop',
				'children' => array(
					'laptops'              => 'Laptops',
					'desktops'             => 'Desktops',
					'monitors'             => 'Monitors',
					'computer-accessories' => 'Keyboards, Mice & Accessories',
					'storage-memory'       => 'Storage & Memory',
					'networking'           => 'Networking & Wi-Fi',
					'printers-ink'         => 'Printers & Ink',
				),
			),
			'electronics'            => array(
				'name'     => 'Electronics',
				'icon'     => 'tv',
				'children' => array(
					'tvs-video'           => 'TVs & Video',
					'speakers-home-audio' => 'Speakers & Home Audio',
					'cameras-drones'      => 'Cameras & Drones',
					'gaming'              => 'Gaming Consoles & Accessories',
					'smart-home'          => 'Smart Home & Security',
					'batteries-cables'    => 'Batteries & Cables',
				),
			),
			'home-appliances'        => array(
				'name'     => 'Home Appliances',
				'icon'     => 'refrigerator',
				'children' => array(
					'kitchen-appliances' => 'Kitchen Appliances',
					'rice-cookers'       => 'Rice Cookers',
					'fans-cooling'       => 'Electric Fans & Cooling',
					'air-conditioners'   => 'Air Conditioners',
					'laundry-appliances' => 'Washing Machines & Laundry',
					'vacuums-floor-care' => 'Vacuums & Floor Care',
					'water-dispensers'   => 'Water Dispensers & Purifiers',
				),
			),
			'home-living'            => array(
				'name'     => 'Home & Living',
				'icon'     => 'sofa',
				'children' => array(
					'bedding'              => 'Bedding & Pillows',
					'bath'                 => 'Bath & Towels',
					'kitchen-dining'       => 'Kitchen & Dining',
					'furniture'            => 'Furniture',
					'home-decor'           => 'Home Décor',
					'storage-organization' => 'Storage & Organization',
					'lighting'             => 'Lighting',
					'garden-outdoor'       => 'Garden & Outdoor',
				),
			),
			'tools-home-improvement' => array(
				'name'     => 'Tools & Home Improvement',
				'icon'     => 'hammer',
				'children' => array(
					'power-tools'     => 'Power Tools',
					'hand-tools'      => 'Hand Tools',
					'electrical'      => 'Electrical',
					'plumbing'        => 'Plumbing & Bathroom Fixtures',
					'paint-hardware'  => 'Paint & Hardware',
					'safety-security' => 'Safety & Security',
				),
			),
			'groceries'              => array(
				'name'     => 'Groceries',
				'icon'     => 'shopping-basket',
				'children' => array(
					'beverages'          => 'Beverages',
					'coffee-tea'         => 'Coffee & Tea',
					'snacks-sweets'      => 'Snacks & Sweets',
					'rice-pantry'        => 'Rice & Pantry Staples',
					'canned-packaged'    => 'Canned & Packaged Food',
					'noodles-pasta'      => 'Noodles & Pasta',
					'condiments-sauces'  => 'Condiments & Sauces',
					'household-supplies' => 'Laundry & Household Supplies',
				),
			),
			'health-personal-care'   => array(
				'name'     => 'Health & Personal Care',
				'icon'     => 'heart-pulse',
				'children' => array(
					'vitamins-supplements' => 'Vitamins & Supplements',
					'medical-supplies'     => 'Medical Supplies & First Aid',
					'personal-hygiene'     => 'Personal Hygiene',
					'oral-care'            => 'Oral Care',
					'feminine-care'        => 'Feminine Care',
					'adult-care'           => 'Adult Care',
				),
			),
			'beauty'                 => array(
				'name'     => 'Beauty',
				'icon'     => 'sparkles',
				'children' => array(
					'skincare'      => 'Skincare',
					'makeup'        => 'Makeup',
					'hair-care'     => 'Hair Care',
					'fragrances'    => 'Fragrances',
					'bath-body'     => 'Bath & Body',
					'mens-grooming' => "Men's Grooming",
					'beauty-tools'  => 'Beauty Tools',
				),
			),
			'womens-fashion'         => array(
				'name'     => "Women's Fashion",
				'icon'     => 'handbag',
				'children' => array(
					'womens-clothing'    => 'Clothing',
					'womens-shoes'       => 'Shoes',
					'womens-bags'        => 'Bags',
					'womens-accessories' => 'Accessories & Jewelry',
					'womens-watches'     => 'Watches',
					'womens-underwear'   => 'Underwear & Sleepwear',
				),
			),
			'mens-fashion'           => array(
				'name'     => "Men's Fashion",
				'icon'     => 'shirt',
				'children' => array(
					'mens-clothing'     => 'Clothing',
					'mens-shoes'        => 'Shoes',
					'mens-bags-wallets' => 'Bags & Wallets',
					'mens-accessories'  => 'Accessories',
					'mens-watches'      => 'Watches',
					'mens-underwear'    => 'Underwear & Sleepwear',
				),
			),
			'babies-kids'            => array(
				'name'     => 'Babies & Kids',
				'icon'     => 'baby',
				'children' => array(
					'diapers-wipes'      => 'Diapers & Wipes',
					'feeding'            => 'Milk & Feeding',
					'baby-gear'          => 'Strollers & Baby Gear',
					'baby-clothing'      => 'Baby Clothing',
					'kids-clothing'      => "Kids' Clothing & Shoes",
					'nursery'            => 'Nursery',
					'baby-bath-skincare' => 'Baby Bath & Skincare',
				),
			),
			'toys-games'             => array(
				'name'     => 'Toys & Games',
				'icon'     => 'puzzle',
				'children' => array(
					'educational-toys'    => 'Educational Toys',
					'building-blocks'     => 'Building Blocks',
					'dolls-figures'       => 'Dolls & Action Figures',
					'board-games-puzzles' => 'Board Games & Puzzles',
					'outdoor-play'        => 'Outdoor Play',
					'rc-vehicles'         => 'RC & Toy Vehicles',
				),
			),
			'sports-outdoors'        => array(
				'name'     => 'Sports & Outdoors',
				'icon'     => 'dumbbell',
				'children' => array(
					'exercise-fitness'      => 'Exercise & Fitness',
					'ball-sports'           => 'Basketball & Ball Sports',
					'cycling'               => 'Cycling',
					'camping-hiking'        => 'Camping & Hiking',
					'swimming-water-sports' => 'Swimming & Water Sports',
					'sportswear'            => 'Sportswear & Shoes',
				),
			),
			'automotive-motorcycle'  => array(
				'name'     => 'Automotive & Motorcycle',
				'icon'     => 'car',
				'children' => array(
					'car-accessories'        => 'Car Accessories',
					'car-care'               => 'Car Care',
					'car-electronics'        => 'Car Electronics',
					'motorcycle-accessories' => 'Motorcycle Accessories',
					'motorcycle-parts'       => 'Motorcycle Parts',
					'helmets-riding-gear'    => 'Helmets & Riding Gear',
					'oils-fluids'            => 'Oils & Fluids',
				),
			),
			'pet-supplies'           => array(
				'name'     => 'Pet Supplies',
				'icon'     => 'paw-print',
				'children' => array(
					'dog-supplies'        => 'Dog Supplies',
					'cat-supplies'        => 'Cat Supplies',
					'pet-food'            => 'Pet Food & Treats',
					'fish-aquatics'       => 'Fish & Aquatics',
					'pet-grooming-health' => 'Grooming & Health',
				),
			),
			'books-office-school'    => array(
				'name'     => 'Books, Office & School',
				'icon'     => 'book-open',
				'children' => array(
					'books'           => 'Books',
					'school-supplies' => 'School Supplies',
					'office-supplies' => 'Office Supplies',
					'arts-crafts'     => 'Arts & Crafts',
					'party-supplies'  => 'Party & Gift Supplies',
				),
			),
			'poultry-farm-supplies'  => array(
				'name'     => 'Poultry & Farm Supplies',
				'icon'     => 'bird',
				'children' => array(
					'gamefowl-feeds'      => 'Gamefowl Feeds',
					'broiler-layer-feeds' => 'Broiler & Layer Feeds',
					'poultry-vitamins'    => 'Vitamins & Supplements',
					'poultry-feeders'     => 'Feeders & Drinkers',
					'poultry-equipment'   => 'Poultry Equipment',
				),
			),
		);
	}
}
