<?php
/**
 * Afwerking van losse WooCommerce-/themaschermen: lege winkelwagen, 404-pagina en inloggen.
 */
defined( 'ABSPATH' ) || exit;

class MDO_Polish {

	public static function init() {
		add_filter( 'wc_empty_cart_message', array( __CLASS__, 'empty_cart' ) );
		add_filter( 'woocommerce_return_to_shop_text', function () {
			return 'Bekijk de producten';
		} );
		add_filter( 'get_search_form', array( __CLASS__, 'search_404' ), 20 );
		add_filter( 'gettext_woocommerce', array( __CLASS__, 'words' ), 20, 2 );
		add_action( 'woocommerce_after_customer_login_form', array( __CLASS__, 'login_side' ) );
		add_filter( 'body_class', array( __CLASS__, 'body_class' ) );
		add_action( 'wp_head', array( __CLASS__, 'meta' ), 2 );
	}

	/** Korte beschrijving en deelafbeelding voor Google en social media (alleen als er geen SEO-plugin is). */
	public static function meta() {
		if ( defined( 'WPSEO_VERSION' ) || class_exists( 'RankMath' ) || defined( 'AIOSEO_VERSION' ) || defined( 'SEOPRESS_VERSION' ) || is_admin() ) {
			return;
		}
		$desc  = '';
		$img   = '';
		$title = wp_get_document_title();
		if ( is_front_page() ) {
			$desc = (string) MDO_Settings::get( 'footer_text' );
		} elseif ( function_exists( 'is_product' ) && is_product() ) {
			$p    = wc_get_product( get_queried_object_id() );
			$desc = $p ? wp_strip_all_tags( $p->get_short_description() ? $p->get_short_description() : $p->get_description() ) : '';
			$desc = $desc ? $desc . ' Met je eigen logo, prijs incl. bedrukking direct zichtbaar.' : '';
			$img  = $p && $p->get_image_id() ? wp_get_attachment_image_url( $p->get_image_id(), 'large' ) : '';
		} elseif ( is_tax( 'product_cat' ) ) {
			$t    = get_queried_object();
			$desc = $t ? ( trim( wp_strip_all_tags( term_description( $t ) ) ) ? trim( wp_strip_all_tags( term_description( $t ) ) ) : html_entity_decode( $t->name ) . ' bedrukken met je eigen logo. Je ziet direct een voorbeeld en de prijs inclusief bedrukking.' ) : '';
		} elseif ( function_exists( 'is_shop' ) && is_shop() ) {
			$desc = 'Alle promotieartikelen van PromoFun: bedruk ze met je eigen logo en zie direct de prijs inclusief bedrukking.';
		}
		$desc = trim( preg_replace( '/\s+/', ' ', $desc ) );
		if ( mb_strlen( $desc ) > 158 ) {
			$desc = rtrim( mb_substr( $desc, 0, 155 ), " ,.;:-" ) . '…';
		}
		if ( ! $img ) {
			$lid = (int) get_theme_mod( 'custom_logo' );
			$img = $lid ? wp_get_attachment_image_url( $lid, 'full' ) : '';
		}
		if ( $desc ) {
			echo '<meta name="description" content="' . esc_attr( $desc ) . '">' . "\n";
			echo '<meta property="og:description" content="' . esc_attr( $desc ) . '">' . "\n";
		}
		echo '<meta property="og:title" content="' . esc_attr( $title ) . '">' . "\n";
		echo '<meta property="og:type" content="' . ( function_exists( 'is_product' ) && is_product() ? 'product' : 'website' ) . '">' . "\n";
		echo '<meta property="og:site_name" content="' . esc_attr( get_bloginfo( 'name' ) ) . '">' . "\n";
		echo '<meta property="og:locale" content="nl_NL">' . "\n";
		if ( $img ) {
			echo '<meta property="og:image" content="' . esc_url( $img ) . '">' . "\n";
		}
	}

	public static function body_class( $c ) {
		if ( function_exists( 'is_account_page' ) && is_account_page() && ! is_user_logged_in() ) {
			$c[] = 'mdo-acc-login';
			if ( 'yes' !== get_option( 'woocommerce_enable_myaccount_registration' ) ) {
				$c[] = 'mdo-acc-noreg';
			}
		}
		return $c;
	}

	public static function words( $t, $orig ) {
		$map = array(
			'Login'    => 'Inloggen',
			'Register' => 'Account aanmaken',
		);
		return $map[ $orig ] ?? $t;
	}

	public static function empty_cart( $msg ) {
		return '<span class="mdo-empty-ic" aria-hidden="true"><svg width="34" height="34" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"/><path d="M3 6h18M16 10a4 4 0 0 1-8 0"/></svg></span>' .
			'<strong>Je winkelwagen is nog leeg</strong>Kies een product, upload je logo en je ziet direct de prijs inclusief bedrukking.';
	}

	public static function search_404( $form ) {
		if ( ! is_404() ) {
			return $form;
		}
		$shop = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) : home_url( '/' );
		return '<form role="search" method="get" class="mdo-404-search" action="' . esc_url( home_url( '/' ) ) . '">' .
			'<input type="search" name="s" placeholder="Zoek een product, bijv. pen of mok" aria-label="Zoek een product">' .
			'<input type="hidden" name="post_type" value="product"><button type="submit">Zoeken</button></form>' .
			'<p class="mdo-404-shop"><a href="' . esc_url( $shop ) . '">Alle producten bekijken ›</a></p>';
	}

	public static function login_side() {
		if ( is_user_logged_in() || 'yes' === get_option( 'woocommerce_enable_myaccount_registration' ) ) {
			return;
		}
		$shop = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) : home_url( '/' );
		echo '<div class="mdo-login-side"><h3>Nog geen account?</h3><p>Je hebt geen account nodig om te bestellen of een offerte aan te vragen. Je bestelling en je factuur krijg je gewoon per e-mail.</p><a class="mdo-acc-btn mdo-acc-btn-main" href="' . esc_url( $shop ) . '">Bekijk de producten</a></div>';
	}
}
