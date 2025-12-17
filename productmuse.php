<?php
/**
 * Plugin Name:          ProductMuse – AI Product Descriptions for WooCommerce
 * Description:          Drafts product descriptions and short descriptions with Claude, from the product's own title, attributes and your notes. You review before saving.
 * Version:              1.0.0
 * Requires at least:    6.4
 * Requires PHP:         7.4
 * Requires Plugins:     woocommerce
 * Author:               Kazim Ali
 * License:              GPL-2.0-or-later
 * Text Domain:          productmuse
 * WC requires at least: 8.0
 */

defined( 'ABSPATH' ) || exit;

define( 'PRODUCTMUSE_VERSION', '1.0.0' );

require_once __DIR__ . '/includes/claude.php';

if ( is_admin() ) {
	require_once __DIR__ . '/includes/settings.php';
	require_once __DIR__ . '/includes/metabox.php';
}

add_action( 'before_woocommerce_init', function () {
	if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
	}
} );

/**
 * Store voice used in every prompt (Settings → ProductMuse).
 */
function productmuse_tone_options() {
	return array(
		'friendly'     => __( 'Friendly and clear', 'productmuse' ),
		'premium'      => __( 'Premium and refined', 'productmuse' ),
		'technical'    => __( 'Technical and precise', 'productmuse' ),
		'playful'      => __( 'Playful', 'productmuse' ),
	);
}

/**
 * Everything the store already knows about a product, as plain text for the prompt.
 */
function productmuse_product_facts( WC_Product $product ) {
	$lines   = array();
	$lines[] = 'Name: ' . $product->get_name();
	if ( $product->get_sku() ) {
		$lines[] = 'SKU: ' . $product->get_sku();
	}
	$cats = wp_get_post_terms( $product->get_id(), 'product_cat', array( 'fields' => 'names' ) );
	if ( $cats && ! is_wp_error( $cats ) ) {
		$lines[] = 'Categories: ' . implode( ', ', $cats );
	}
	if ( $product->get_price() !== '' ) {
		$lines[] = 'Price: ' . wp_strip_all_tags( wc_price( $product->get_price() ) );
	}
	foreach ( $product->get_attributes() as $attr ) {
		$values = $attr->is_taxonomy()
			? wc_get_product_terms( $product->get_id(), $attr->get_name(), array( 'fields' => 'names' ) )
			: $attr->get_options();
		if ( $values ) {
			$lines[] = wc_attribute_label( $attr->get_name() ) . ': ' . implode( ', ', array_map( 'strval', $values ) );
		}
	}
	foreach ( array( 'weight' => 'Weight', 'length' => 'Length', 'width' => 'Width', 'height' => 'Height' ) as $prop => $label ) {
		$getter = 'get_' . $prop;
		if ( $product->$getter() ) {
			$lines[] = $label . ': ' . $product->$getter();
		}
	}
	$current = trim( wp_strip_all_tags( $product->get_description() ) );
	if ( $current ) {
		$lines[] = "Current description (rewrite and improve, keep every fact):\n" . mb_substr( $current, 0, 4000 );
	}
	return implode( "\n", $lines );
}

/**
 * Ask Claude for a description and short description.
 *
 * @return array|WP_Error { description: string (HTML), short_description: string (HTML) }
 */
function productmuse_write( WC_Product $product, $notes = '', $tone = '' ) {
	$tones = productmuse_tone_options();
	$tone  = isset( $tones[ $tone ] ) ? $tone : get_option( 'productmuse_tone', 'friendly' );
	$store = get_option( 'productmuse_store_notes', '' );

	$system = "You write product copy for an online store called \"" . get_bloginfo( 'name' ) . "\".\n"
		. 'Voice: ' . ( isset( $tones[ $tone ] ) ? $tones[ $tone ] : $tones['friendly'] ) . ".\n"
		. "Rules:\n"
		. "- Use only facts given to you. Never invent materials, sizes, certifications, awards or reviews. If a useful fact is missing, leave it out.\n"
		. "- description: 120 to 250 words of HTML using only <p>, <ul>, <li> and <strong>. Open with what the product is and who it's for, then a short list of the key features.\n"
		. "- short_description: one or two sentences of HTML in a single <p>, for the top of the product page.\n"
		. "- No headings, no emojis, no prices, no shipping promises.\n"
		. ( $store ? "About the store:\n" . $store . "\n" : '' );

	$user = "Product details:\n" . productmuse_product_facts( $product );
	if ( $notes ) {
		$user .= "\n\nNotes from the shop owner:\n" . $notes;
	}

	$out = productmuse_claude_json(
		array(
			'system'   => $system,
			'messages' => array( array( 'role' => 'user', 'content' => $user ) ),
		),
		array(
			'type'                 => 'object',
			'properties'           => array(
				'description'       => array( 'type' => 'string' ),
				'short_description' => array( 'type' => 'string' ),
			),
			'required'             => array( 'description', 'short_description' ),
			'additionalProperties' => false,
		),
		'medium'
	);
	if ( is_wp_error( $out ) ) {
		return $out;
	}

	$allowed = array(
		'p'      => array(),
		'ul'     => array(),
		'li'     => array(),
		'strong' => array(),
	);
	return array(
		'description'       => wp_kses( $out['description'], $allowed ),
		'short_description' => wp_kses( $out['short_description'], $allowed ),
	);
}
