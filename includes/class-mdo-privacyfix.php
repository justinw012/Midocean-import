<?php
/**
 * AVG-instellingen voor de voorkant:
 * - Google Fonts van het thema vervangen door dezelfde lettertypen vanaf de eigen server
 *   (anders gaat het IP-adres van elke bezoeker naar Google);
 * - "ordertoeschrijving" van WooCommerce uit (zet sbjs_-cookies die bezoekersbronnen volgen,
 *   daar is toestemming voor nodig).
 */
defined( 'ABSPATH' ) || exit;

class MDO_Privacyfix {

	public static function init() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'fonts' ), 100 );
		add_filter( 'wc_order_attribution_allow_tracking', '__return_false' );
		add_filter( 'pre_option_woocommerce_feature_order_attribution_enabled', function () {
			return 'no';
		} );
		add_filter( 'wp_resource_hints', array( __CLASS__, 'no_google_hints' ), 20, 2 );
	}

	public static function fonts() {
		global $wp_styles;
		$found = false;
		foreach ( (array) ( $wp_styles->queue ?? array() ) as $h ) {
			$src = isset( $wp_styles->registered[ $h ] ) ? (string) $wp_styles->registered[ $h ]->src : '';
			if ( false !== strpos( $src, 'fonts.googleapis.com' ) ) {
				wp_dequeue_style( $h );
				$found = true;
			}
		}
		if ( $found ) {
			wp_enqueue_style( 'mdo-fonts', MDO_URL . 'assets/fonts/fonts.css', array(), MDO_VERSION );
		}
	}

	public static function no_google_hints( $urls, $type ) {
		return array_values( array_filter( (array) $urls, function ( $u ) {
			$href = is_array( $u ) ? ( $u['href'] ?? '' ) : (string) $u;
			return false === strpos( $href, 'fonts.g' );
		} ) );
	}
}
