<?php
/**
 * Betaalmethode "Op rekening" voor bedrijven: de klant gaat akkoord (bestelling of offerte),
 * krijgt direct de factuur en betaalt binnen de betaaltermijn per bankoverschrijving.
 * Alleen zichtbaar als er een bedrijfsnaam is ingevuld.
 */
defined( 'ABSPATH' ) || exit;

class MDO_Gateway_Invoice extends WC_Payment_Gateway {

	public function __construct() {
		$this->id                 = 'mdo_invoice';
		$this->has_fields         = false;
		$this->method_title       = 'Op rekening (bedrijven)';
		$this->method_description = 'Bedrijven gaan akkoord zonder direct te betalen. Ze krijgen de factuur meteen per e-mail (pdf) en betalen binnen de betaaltermijn naar het rekeningnummer van "Directe bankoverschrijving". Alleen zichtbaar als de klant een bedrijfsnaam invult.';
		$this->init_form_fields();
		$this->init_settings();
		$this->title       = $this->get_option( 'title' );
		$this->description = $this->get_option( 'description' );
		$this->enabled     = $this->get_option( 'enabled' );
		add_action( 'woocommerce_update_options_payment_gateways_' . $this->id, array( $this, 'process_admin_options' ) );
	}

	public function init_form_fields() {
		$this->form_fields = array(
			'enabled'     => array(
				'title'   => 'Aan/uit',
				'type'    => 'checkbox',
				'label'   => 'Op rekening betalen aanbieden aan bedrijven',
				'default' => 'yes',
			),
			'title'       => array(
				'title'   => 'Naam bij afrekenen',
				'type'    => 'text',
				'default' => 'Op rekening (zakelijk)',
			),
			'description' => array(
				'title'   => 'Uitleg bij afrekenen',
				'type'    => 'textarea',
				'default' => 'Je krijgt de factuur direct per e-mail en betaalt binnen {dagen} dagen per bankoverschrijving.',
			),
			'days'        => array(
				'title'   => 'Betaaltermijn (dagen)',
				'type'    => 'number',
				'default' => 14,
			),
			'quotes_only' => array(
				'title'   => 'Alleen bij offertes',
				'type'    => 'checkbox',
				'label'   => 'Op rekening alleen aanbieden bij het accepteren van een offerte (niet bij gewone bestellingen)',
				'default' => 'no',
			),
		);
	}

	public static function days() {
		$o = get_option( 'woocommerce_mdo_invoice_settings', array() );
		return max( 1, (int) ( $o['days'] ?? 14 ) );
	}

	public function get_description() {
		return str_replace( '{dagen}', (string) self::days(), (string) $this->description );
	}

	/** Bedrijfsnaam van de bestelling (betaalpagina) of van het afrekenformulier. */
	private function company() {
		global $wp;
		if ( ! empty( $wp->query_vars['order-pay'] ) ) {
			$o = wc_get_order( absint( $wp->query_vars['order-pay'] ) );
			return $o ? trim( (string) $o->get_billing_company() ) : '';
		}
		if ( isset( $_POST['post_data'] ) ) { // phpcs:ignore -- update_order_review
			parse_str( wp_unslash( $_POST['post_data'] ), $pd ); // phpcs:ignore
			if ( isset( $pd['billing_company'] ) ) {
				return trim( (string) $pd['billing_company'] );
			}
		}
		if ( isset( $_POST['billing_company'] ) ) { // phpcs:ignore -- afrekenen zelf
			return trim( sanitize_text_field( wp_unslash( $_POST['billing_company'] ) ) ); // phpcs:ignore
		}
		return WC()->customer ? trim( (string) WC()->customer->get_billing_company() ) : '';
	}

	public function is_available() {
		if ( ! parent::is_available() || '' === $this->company() ) {
			return false;
		}
		if ( 'yes' === $this->get_option( 'quotes_only' ) ) {
			global $wp;
			$o = ! empty( $wp->query_vars['order-pay'] ) ? wc_get_order( absint( $wp->query_vars['order-pay'] ) ) : null;
			return $o && class_exists( 'MDO_Quote' ) && $o->has_status( MDO_Quote::SENT );
		}
		return true;
	}

	public function process_payment( $order_id ) {
		$order = wc_get_order( $order_id );
		$days  = self::days();
		$order->update_meta_data( '_mdo_on_account', 1 );
		$order->update_meta_data( '_mdo_due', gmdate( 'Y-m-d', strtotime( current_time( 'Y-m-d' ) . ' +' . $days . ' days' ) ) );
		$order->save();
		if ( class_exists( 'MDO_Invoice' ) ) {
			MDO_Invoice::assign( $order );
		}
		$order->update_status( 'on-hold', 'Akkoord op rekening: betalen binnen ' . $days . ' dagen. Vink "Factuur betaald" aan (bij de bestelgegevens) zodra het geld binnen is.' );
		wc_reduce_stock_levels( $order_id );
		if ( WC()->cart ) {
			WC()->cart->empty_cart();
		}
		return array(
			'result'   => 'success',
			'redirect' => $this->get_return_url( $order ),
		);
	}
}
