<?php
/**
 * Compacte afrekenpagina: alleen de nodige velden in een logische volgorde,
 * links je gegevens, rechts (meeschuivend) het overzicht met totaal, betaalmethoden en één duidelijke knop.
 * Werkt met de klassieke WooCommerce-afrekenpagina; staat het afrekenblok op de pagina,
 * dan tonen we daar de klassieke afrekenpagina (die we hier kunnen vormgeven).
 */
defined( 'ABSPATH' ) || exit;

class MDO_Checkout {

	public static function init() {
		add_filter( 'render_block', array( __CLASS__, 'block_to_classic' ), 10, 2 );
		add_filter( 'woocommerce_checkout_fields', array( __CLASS__, 'fields' ), 20 );
		add_filter( 'woocommerce_default_address_fields', array( __CLASS__, 'address_priorities' ), 20 );
		add_filter( 'woocommerce_get_country_locale', array( __CLASS__, 'locale' ), 20 );
		add_filter( 'woocommerce_order_button_text', array( __CLASS__, 'button_text' ) );
		add_filter( 'woocommerce_ship_to_different_address_checked', '__return_false' );
		// Altijd een apart afleveradres kunnen invullen (WooCommerce-instelling "alleen naar factuuradres" uitschakelen).
		add_filter( 'pre_option_woocommerce_ship_to_destination', function () {
			return 'billing';
		} );
		add_filter( 'pre_option_woocommerce_enable_guest_checkout', array( __CLASS__, 'yes' ) );
		add_filter( 'pre_option_woocommerce_enable_checkout_login_reminder', array( __CLASS__, 'yes' ) );
		add_action( 'woocommerce_before_checkout_form', array( __CLASS__, 'steps' ), 1 );
		add_action( 'woocommerce_before_cart', array( __CLASS__, 'steps_cart' ), 1 );
		add_action( 'before_woocommerce_pay', array( __CLASS__, 'steps_pay' ), 1 );
		add_action( 'woocommerce_before_thankyou', array( __CLASS__, 'steps_done' ), 1 );
		add_action( 'woocommerce_checkout_before_order_review_heading', array( __CLASS__, 'side_open' ), 1 );
		add_action( 'woocommerce_checkout_after_order_review', array( __CLASS__, 'side_close' ), 99 );
		add_action( 'woocommerce_review_order_after_submit', array( __CLASS__, 'trust' ) );
		// Totalen: excl. btw, btw en incl. btw onder elkaar (ook als de prijzen incl. btw getoond worden).
		add_action( 'woocommerce_cart_totals_before_order_total', array( __CLASS__, 'vat_rows' ) );
		add_action( 'woocommerce_review_order_before_order_total', array( __CLASS__, 'vat_rows' ) );
		add_filter( 'woocommerce_cart_totals_order_total_html', array( __CLASS__, 'total_plain' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'assets' ), 30 );
		add_filter( 'body_class', array( __CLASS__, 'body_class' ) );
		add_filter( 'gettext', array( __CLASS__, 'texts' ), 20, 3 );
		add_action( 'woocommerce_checkout_create_order', array( __CLASS__, 'save_reference' ), 10, 2 );
		add_action( 'woocommerce_admin_order_data_after_billing_address', array( __CLASS__, 'admin_reference' ) );
		add_filter( 'woocommerce_email_order_meta_fields', array( __CLASS__, 'mail_reference' ), 10, 3 );
		add_action( 'wp_footer', array( __CLASS__, 'company_refresh' ) );
	}

	/** Kopjes op de afrekenpagina in gewone taal. */
	public static function texts( $t, $orig, $domain ) {
		if ( 'woocommerce' !== $domain ) {
			return $t;
		}
		switch ( $orig ) {
			case 'Billing details':
			case 'Billing &amp; Shipping':
				return 'Je gegevens';
			case 'Your order':
				return 'Je bestelling';
			case 'Ship to a different address?':
				return 'Op een ander adres bezorgen?';
		}
		return $t;
	}

	public static function save_reference( $order, $data ) {
		$ref = isset( $_POST['mdo_reference'] ) ? mb_substr( sanitize_text_field( wp_unslash( $_POST['mdo_reference'] ) ), 0, 60 ) : ''; // phpcs:ignore
		if ( $ref ) {
			$order->update_meta_data( '_mdo_reference', $ref );
		}
	}

	public static function admin_reference( $order ) {
		$ref = (string) $order->get_meta( '_mdo_reference' );
		if ( $ref ) {
			echo '<p><strong>Referentie klant:</strong> ' . esc_html( $ref ) . '</p>';
		}
	}

	public static function mail_reference( $fields, $sent_to_admin, $order ) {
		$ref = $order ? (string) $order->get_meta( '_mdo_reference' ) : '';
		if ( $ref ) {
			$fields['mdo_reference'] = array( 'label' => 'Je referentie', 'value' => $ref );
		}
		return $fields;
	}

	/** Betaalmethoden opnieuw laden als de bedrijfsnaam verandert (op rekening is alleen voor bedrijven). */
	public static function company_refresh() {
		if ( ! self::on_checkout() ) {
			return;
		}
		echo '<script>jQuery(function($){var t;$(document.body).on("input change","#billing_company",function(){clearTimeout(t);t=setTimeout(function(){$(document.body).trigger("update_checkout");},600);});});</script>';
	}

	public static function yes() {
		return 'yes';
	}

	private static function on_checkout() {
		return function_exists( 'is_checkout' ) && is_checkout() && ! is_wc_endpoint_url( 'order-received' ) && ! is_wc_endpoint_url( 'order-pay' );
	}

	/** Pagina's met de stappenbalk (winkelwagen, afrekenen, betalen, bedankt). */
	private static function has_steps() {
		return ( function_exists( 'is_cart' ) && is_cart() ) || ( function_exists( 'is_checkout' ) && is_checkout() );
	}

	/** Afrekenblok → klassieke afrekenpagina. */
	public static function block_to_classic( $html, $block ) {
		if ( is_admin() || empty( $block['blockName'] ) || 'woocommerce/checkout' !== $block['blockName'] ) {
			return $html;
		}
		return do_shortcode( '[woocommerce_checkout]' );
	}

	public static function body_class( $c ) {
		if ( self::on_checkout() ) {
			$c[] = 'mdo-checkout';
		} elseif ( function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url( 'order-pay' ) ) {
			$c[] = 'mdo-checkout';
			$c[] = 'mdo-orderpay';
		}
		return $c;
	}

	public static function assets() {
		if ( ! self::has_steps() ) {
			return;
		}
		wp_enqueue_style( 'mdo-checkout', MDO_URL . 'assets/checkout.css', array(), MDO_VERSION );
	}

	/** Velden: e-mail en telefoon eerst, naam naast elkaar, bedrijf optioneel, NL-adresvolgorde, geen overbodige velden. */
	public static function fields( $f ) {
		$order = array(
			'email'      => array( 10, 'E-mailadres', 'form-row-wide', 'Hier sturen we de bevestiging en de drukproef naartoe' ),
			'phone'      => array( 20, 'Telefoonnummer', 'form-row-wide', 'Alleen voor vragen over je bestelling of de bezorging' ),
			'first_name' => array( 30, 'Voornaam', 'form-row-first', '' ),
			'last_name'  => array( 40, 'Achternaam', 'form-row-last', '' ),
			'company'    => array( 50, 'Bedrijfsnaam (optioneel)', 'form-row-wide', '' ),
			'country'    => array( 60, 'Land', 'form-row-wide', '' ),
			'address_1'  => array( 65, 'Straat en huisnummer', 'form-row-wide', '' ),
			'postcode'   => array( 70, 'Postcode', 'form-row-first', '' ),
			'city'       => array( 80, 'Plaats', 'form-row-last', '' ),
		);
		foreach ( array( 'billing', 'shipping' ) as $type ) {
			if ( empty( $f[ $type ] ) ) {
				continue;
			}
			unset( $f[ $type ][ $type . '_address_2' ], $f[ $type ][ $type . '_state' ] );
			foreach ( $order as $key => $o ) {
				$k = $type . '_' . $key;
				if ( ! isset( $f[ $type ][ $k ] ) ) {
					continue;
				}
				$f[ $type ][ $k ]['priority'] = $o[0];
				$f[ $type ][ $k ]['label']    = $o[1];
				$f[ $type ][ $k ]['class']    = array_values( array_diff( (array) ( $f[ $type ][ $k ]['class'] ?? array() ), array( 'form-row-first', 'form-row-last', 'form-row-wide' ) ) );
				$f[ $type ][ $k ]['class'][]  = $o[2];
				if ( $o[3] ) {
					$f[ $type ][ $k ]['description'] = $o[3];
				}
				unset( $f[ $type ][ $k ]['placeholder'] );
			}
			if ( isset( $f[ $type ][ $type . '_company' ] ) ) {
				$f[ $type ][ $type . '_company' ]['required'] = false;
			}
			if ( isset( $f[ $type ][ $type . '_postcode' ] ) ) {
				$f[ $type ][ $type . '_postcode' ]['placeholder'] = '1234 AB';
			}
			if ( isset( $f[ $type ][ $type . '_address_1' ] ) ) {
				$f[ $type ][ $type . '_address_1' ]['placeholder'] = 'Bijv. Dorpsstraat 12';
			}
		}
		$f['order'] = array( 'mdo_reference' => array(
			'type'              => 'text',
			'label'             => 'Je referentie of inkoopnummer (optioneel)',
			'required'          => false,
			'class'             => array( 'form-row-wide' ),
			'priority'          => 5,
			'custom_attributes' => array( 'maxlength' => 60 ),
			'description'       => 'Komt op je factuur te staan.',
		) ) + ( $f['order'] ?? array() );
		if ( isset( $f['order']['order_comments'] ) ) {
			$f['order']['order_comments']['label']             = 'Opmerking bij je bestelling (optioneel)';
			$f['order']['order_comments']['placeholder']       = 'Bijv. een gewenste leverdatum of iets over je logo';
			$f['order']['order_comments']['custom_attributes'] = array( 'rows' => 2 );
		}
		return $f;
	}

	/** Zelfde volgorde in de JavaScript-herordening van WooCommerce (die gebruikt deze prioriteiten). */
	private static $prio = array( 'first_name' => 30, 'last_name' => 40, 'company' => 50, 'country' => 60, 'address_1' => 65, 'postcode' => 70, 'city' => 80 );

	public static function address_priorities( $fields ) {
		foreach ( self::$prio as $k => $p ) {
			if ( isset( $fields[ $k ] ) ) {
				$fields[ $k ]['priority'] = $p;
			}
		}
		return $fields;
	}

	public static function locale( $locale ) {
		foreach ( array( 'NL', 'BE' ) as $cc ) {
			foreach ( array( 'postcode', 'city', 'address_1' ) as $k ) {
				if ( isset( $locale[ $cc ][ $k ] ) ) {
					$locale[ $cc ][ $k ]['priority'] = self::$prio[ $k ];
				}
			}
		}
		return $locale;
	}

	public static function button_text() {
		return 'Bestellen en betalen';
	}

	/** Stappenbalk: 1 Winkelwagen, 2 Gegevens, 3 Betalen ($cur = huidige stap, 4 = klaar). */
	public static function render_steps( $cur ) {
		$cart  = function_exists( 'wc_get_cart_url' ) ? wc_get_cart_url() : '';
		$names = array( 1 => 'Winkelwagen', 2 => 'Gegevens', 3 => 'Betalen' );
		$out   = '<ol class="mdo-co-steps' . ( $cur > 3 ? ' is-all-done' : '' ) . '" aria-label="Stappen">';
		foreach ( $names as $n => $label ) {
			if ( $n < $cur ) {
				$inner = '<span>✓</span>' . $label;
				$out  .= '<li class="is-done">' . ( 1 === $n && $cur <= 3 ? '<a href="' . esc_url( $cart ) . '">' . $inner . '</a>' : $inner ) . '</li>';
			} else {
				$out .= '<li class="' . ( $n === $cur ? 'is-on' : '' ) . '"' . ( $n === $cur ? ' aria-current="step"' : '' ) . '><span>' . $n . '</span>' . $label . '</li>';
			}
		}
		if ( $cur > 3 ) {
			$out .= '<li class="is-done is-final"><span>🎉</span>Besteld</li>';
		}
		echo $out . '</ol>'; // phpcs:ignore
	}

	public static function steps() {
		self::render_steps( 2 );
	}

	public static function steps_cart() {
		if ( function_exists( 'WC' ) && WC()->cart && ! WC()->cart->is_empty() ) {
			self::render_steps( 1 );
		}
	}

	public static function steps_pay() {
		self::render_steps( 3 );
	}

	public static function steps_done( $order_id = 0 ) {
		$o = $order_id ? wc_get_order( $order_id ) : null;
		if ( $o && ! $o->has_status( array( 'failed', 'cancelled' ) ) ) {
			self::render_steps( 4 );
		}
	}

	public static function side_open() {
		echo '<div class="mdo-co-side">';
	}

	public static function side_close() {
		echo '</div>';
	}

	public static function vat_rows() {
		// Bij weergave excl. btw toont WooCommerce zelf al een btw-regel.
		if ( ! WC()->cart || ! wc_tax_enabled() || 'incl' !== get_option( 'woocommerce_tax_display_cart' ) ) {
			return;
		}
		$total = (float) WC()->cart->get_total( 'edit' );
		$tax   = (float) WC()->cart->get_total_tax();
		echo '<tr class="mdo-total-ex"><th>Totaal excl. btw</th><td data-title="Totaal excl. btw">' . wp_kses_post( wc_price( $total - $tax ) ) . '</td></tr>';
		echo '<tr class="mdo-total-vat"><th>Btw</th><td data-title="Btw">' . wp_kses_post( wc_price( $tax ) ) . '</td></tr>';
	}

	/** "Totaal € 123 (inclusief € 21 btw)" → "€ 123": de btw staat al in een eigen regel. */
	public static function total_plain( $html ) {
		if ( ! WC()->cart || ! wc_tax_enabled() || 'incl' !== get_option( 'woocommerce_tax_display_cart' ) ) {
			return $html;
		}
		return '<strong>' . wc_price( (float) WC()->cart->get_total( 'edit' ) ) . '</strong>';
	}

	public static function trust() {
		echo '<p class="mdo-co-trust"><svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg> Veilig betalen via een beveiligde verbinding. Bij bedrukte artikelen krijg je eerst een drukproef ter goedkeuring.</p>';
	}
}
