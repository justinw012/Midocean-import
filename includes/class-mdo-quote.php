<?php
/**
 * Offertes als WooCommerce-bestellingen.
 *
 * - Klant vraagt vanuit de configurator een offerte aan: er ontstaat een bestelling met status
 *   "Offerteaanvraag" (nog niet te betalen), met dezelfde product- en bedrukkingsgegevens als een gewone bestelling.
 * - Jullie passen eventueel prijzen aan en zetten de status op "Offerte verstuurd": de klant krijgt
 *   automatisch een mail met de offerte en een betaallink. Na betalen wordt het een gewone bestelling.
 * - Zelf een offerte maken: WooCommerce → Nieuwe offerte zet de configurator in "offertestand".
 */
defined( 'ABSPATH' ) || exit;

class MDO_Quote {

	const REQ    = 'mdo-aanvraag'; // aangevraagd, nog niet te betalen
	const SENT   = 'mdo-offerte';  // verstuurd, klant kan betalen
	const COOKIE = 'mdo_offertestand';

	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_filter( 'wc_order_statuses', array( __CLASS__, 'statuses' ) );
		add_filter( 'woocommerce_valid_order_statuses_for_payment', array( __CLASS__, 'payable' ) );
		add_filter( 'wc_order_is_editable', array( __CLASS__, 'editable' ), 10, 2 );
		add_action( 'woocommerce_order_status_' . self::SENT, array( __CLASS__, 'send_to_customer' ), 10, 2 );
		add_filter( 'woocommerce_email_subject_customer_invoice', array( __CLASS__, 'mail_subject' ), 10, 2 );
		add_filter( 'woocommerce_email_heading_customer_invoice', array( __CLASS__, 'mail_heading' ), 10, 2 );
		add_action( 'woocommerce_email_before_order_table', array( __CLASS__, 'mail_intro' ), 5, 4 );
		add_filter( 'woocommerce_email_classes', array( __CLASS__, 'email_classes' ) );
		add_action( 'wp_ajax_mdo_quote', array( __CLASS__, 'submit' ) );
		add_action( 'wp_ajax_nopriv_mdo_quote', array( __CLASS__, 'submit' ) );
		add_action( 'woocommerce_proceed_to_checkout', array( __CLASS__, 'cart_button' ), 30 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'cart_assets' ), 20 );
		add_action( 'init', array( __CLASS__, 'mode_switch' ) );
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 60 );
		add_action( 'wp_footer', array( __CLASS__, 'mode_banner' ) );
		// Duidelijke knop "Offerte versturen" in het bestelscherm.
		add_action( 'add_meta_boxes', array( __CLASS__, 'order_box' ), 30 );
		add_action( 'woocommerce_process_shop_order_meta', array( __CLASS__, 'order_box_save' ), 60 );
		add_filter( 'woocommerce_order_actions', array( __CLASS__, 'order_actions' ), 10, 2 );
		add_action( 'woocommerce_order_action_mdo_send_quote', array( __CLASS__, 'order_action_send' ) );
		add_filter( 'woocommerce_order_needs_payment', array( __CLASS__, 'not_expired' ), 20, 2 );
		add_filter( 'woocommerce_pay_order_button_text', array( __CLASS__, 'pay_button_text' ) );
		add_action( 'before_woocommerce_pay', array( __CLASS__, 'pay_intro' ), 5 );
	}

	// ---------- geldigheid ----------

	/** Geldig-tot-datum (Y-m-d) van een verstuurde offerte, of ''. */
	public static function valid_until( $order ) {
		return $order ? (string) $order->get_meta( '_mdo_quote_valid' ) : '';
	}

	public static function expired( $order ) {
		$v = self::valid_until( $order );
		return $order && $order->has_status( self::SENT ) && $v && current_time( 'Y-m-d' ) > $v;
	}

	public static function is_open_quote( $order ) {
		return $order && is_a( $order, 'WC_Order' ) && $order->has_status( self::SENT ) && ! self::expired( $order );
	}

	public static function not_expired( $needs, $order ) {
		return ( $needs && self::expired( $order ) ) ? false : $needs;
	}

	public static function pay_button_text( $t ) {
		$o = self::pay_order();
		return self::is_open_quote( $o ) ? 'Offerte accepteren en betalen' : $t;
	}

	private static function pay_order() {
		global $wp;
		$id = isset( $wp->query_vars['order-pay'] ) ? absint( $wp->query_vars['order-pay'] ) : 0;
		return $id ? wc_get_order( $id ) : null;
	}

	/** Bovenaan de betaalpagina van een offerte: wat de klant hier doet. */
	public static function pay_intro() {
		$o = self::pay_order();
		if ( ! $o || ! $o->has_status( self::SENT ) ) {
			return;
		}
		if ( self::expired( $o ) ) {
			echo '<div class="mdo-pay-intro is-expired"><strong>Deze offerte is verlopen</strong><span>Hij was geldig tot ' . esc_html( date_i18n( 'j F Y', strtotime( self::valid_until( $o ) ) ) ) . '. Neem contact met ons op, dan sturen we je een nieuwe.</span></div>';
			return;
		}
		$v = self::valid_until( $o );
		echo '<div class="mdo-pay-intro"><strong>Offerte #' . esc_html( $o->get_order_number() ) . ' accepteren</strong><span>Controleer de offerte, ga akkoord met de voorwaarden en betaal. Daarna gaan we direct voor je aan de slag.' . ( $v ? ' Geldig tot ' . esc_html( date_i18n( 'j F Y', strtotime( $v ) ) ) . '.' : '' ) . '</span></div>';
	}

	public static function order_box() {
		foreach ( array( 'shop_order', 'woocommerce_page_wc-orders' ) as $screen ) {
			add_meta_box( 'mdo_quote_send', 'Offerte', array( __CLASS__, 'order_box_html' ), $screen, 'side', 'high' );
		}
	}

	public static function order_box_html( $obj ) {
		$order = wc_get_order( $obj instanceof WP_Post ? $obj->ID : ( is_object( $obj ) && method_exists( $obj, 'get_id' ) ? $obj->get_id() : 0 ) );
		if ( ! $order ) {
			return;
		}
		if ( $order->has_status( self::REQ ) ) {
			echo '<p>Controleer de prijzen (pas ze eventueel aan en klik op <em>Opnieuw berekenen</em>). Daarna:</p>' .
				( class_exists( 'MDO_Invoice' ) ? '<p><a class="button" style="width:100%;text-align:center" href="' . esc_url( MDO_Invoice::quote_url( $order ) ) . '">Offerte (pdf) bekijken</a></p>' : '' ) .
				'<p><button type="submit" class="button button-primary button-large" name="mdo_send_quote" value="1" style="width:100%">Offerte versturen naar klant</button></p>' .
				'<p class="description">De klant (' . esc_html( $order->get_billing_email() ) . ') krijgt de offerte met een betaallink. De status wordt "Offerte verstuurd".</p>';
		} elseif ( $order->has_status( self::SENT ) ) {
			echo '<p>Offerte verstuurd. Betaalt de klant, dan wordt het vanzelf een gewone bestelling.</p>' .
				( class_exists( 'MDO_Invoice' ) ? '<p><a class="button" style="width:100%;text-align:center" href="' . esc_url( MDO_Invoice::quote_url( $order ) ) . '">Offerte (pdf) bekijken</a></p>' : '' ) .
				'<p><button type="submit" class="button" name="mdo_send_quote" value="1" style="width:100%">Opnieuw versturen</button></p>';
		} else {
			echo '<p class="description">Dit is nu een gewone bestelling, geen offerte. Wil je er een offerte van maken (bijv. een bestelling die je zelf hebt ingevoerd)?</p>' .
				'<p><button type="submit" class="button" name="mdo_make_quote" value="1" style="width:100%">Maak hier een offerte van</button></p>' .
				'<p><button type="submit" class="button button-primary" name="mdo_make_quote" value="2" style="width:100%">Maak offerte en verstuur naar klant</button></p>' .
				'<p class="description">De bestelling wordt opgeslagen met alles wat je hierboven hebt ingevuld. Bij een nieuwe bestelling heeft de klant eerst een e-mailadres nodig voor het versturen.</p>';
		}
	}

	/** Na opslaan: status op "Offerte verstuurd" (stuurt de mail), of bij een verstuurde offerte opnieuw mailen. */
	public static function order_box_save( $order_id ) {
		if ( ! empty( $_POST['mdo_make_quote'] ) && current_user_can( 'edit_shop_orders' ) ) { // phpcs:ignore
			$o = wc_get_order( $order_id );
			if ( $o && ! $o->has_status( array( self::REQ, self::SENT ) ) ) {
				$o->update_status( self::REQ, 'Door het beheer omgezet naar offerte.' );
				if ( '2' === (string) $_POST['mdo_make_quote'] ) { // phpcs:ignore
					$o = wc_get_order( $order_id );
					$o->update_status( self::SENT, 'Offerte verstuurd.' );
				}
			}
			return;
		}
		if ( empty( $_POST['mdo_send_quote'] ) || ! current_user_can( 'edit_shop_orders' ) ) { // phpcs:ignore -- WooCommerce controleert de nonce van dit formulier
			return;
		}
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}
		if ( $order->has_status( self::SENT ) ) {
			self::send_to_customer( $order_id, $order );
		} else {
			$order->update_status( self::SENT, 'Offerte verstuurd.' );
		}
	}

	public static function order_actions( $actions, $order = null ) {
		if ( $order && is_a( $order, 'WC_Order' ) && $order->has_status( array( self::REQ, self::SENT ) ) ) {
			$actions['mdo_send_quote'] = 'Offerte versturen naar klant';
		}
		return $actions;
	}

	public static function order_action_send( $order ) {
		if ( $order->has_status( self::SENT ) ) {
			self::send_to_customer( $order->get_id(), $order );
		} else {
			$order->update_status( self::SENT, 'Offerte verstuurd.' );
		}
	}

	public static function register() {
		register_post_status( 'wc-' . self::REQ, array(
			'label'                     => 'Offerteaanvraag',
			'public'                    => false,
			'exclude_from_search'       => true,
			'show_in_admin_all_list'    => true,
			'show_in_admin_status_list' => true,
			/* translators: %s: aantal */
			'label_count'               => _n_noop( 'Offerteaanvraag <span class="count">(%s)</span>', 'Offerteaanvragen <span class="count">(%s)</span>' ),
		) );
		register_post_status( 'wc-' . self::SENT, array(
			'label'                     => 'Offerte verstuurd',
			'public'                    => false,
			'exclude_from_search'       => true,
			'show_in_admin_all_list'    => true,
			'show_in_admin_status_list' => true,
			/* translators: %s: aantal */
			'label_count'               => _n_noop( 'Offerte verstuurd <span class="count">(%s)</span>', 'Offertes verstuurd <span class="count">(%s)</span>' ),
		) );
	}

	public static function statuses( $list ) {
		$out = array();
		foreach ( $list as $k => $v ) {
			$out[ $k ] = $v;
			if ( 'wc-pending' === $k ) {
				$out[ 'wc-' . self::REQ ]  = 'Offerteaanvraag';
				$out[ 'wc-' . self::SENT ] = 'Offerte verstuurd';
			}
		}
		if ( ! isset( $out[ 'wc-' . self::REQ ] ) ) {
			$out[ 'wc-' . self::REQ ]  = 'Offerteaanvraag';
			$out[ 'wc-' . self::SENT ] = 'Offerte verstuurd';
		}
		return $out;
	}

	public static function payable( $s ) {
		$s[] = self::SENT;
		return $s;
	}

	public static function editable( $ok, $order ) {
		return $ok || $order->has_status( array( self::REQ, self::SENT ) );
	}

	// ---------- offerte versturen ----------

	/** Status "Offerte verstuurd": klant krijgt de offerte met betaallink (WooCommerce-mail met bestelgegevens). */
	public static function send_to_customer( $order_id, $order = null ) {
		$order = $order ? $order : wc_get_order( $order_id );
		if ( ! $order || ! $order->get_billing_email() || ! function_exists( 'WC' ) ) {
			return;
		}
		$days = max( 1, (int) MDO_Settings::get( 'quote_days' ) );
		$order->update_meta_data( '_mdo_quote_valid', gmdate( 'Y-m-d', strtotime( current_time( 'Y-m-d' ) . ' +' . $days . ' days' ) ) );
		$order->save();
		// Ontbreekt bij een regel het plaatje "product met logo", maak het dan nu (komt in de mail en in de pdf).
		if ( method_exists( 'MDO_Cart', 'ensure_thumb' ) ) {
			foreach ( $order->get_items() as $it ) {
				MDO_Cart::ensure_thumb( $it );
			}
		}
		$mails = WC()->mailer()->get_emails();
		if ( ! empty( $mails['WC_Email_Customer_Invoice'] ) ) {
			$err = '';
			$cb  = function ( $e ) use ( &$err ) {
				$err = is_wp_error( $e ) ? $e->get_error_message() : 'onbekende fout';
			};
			add_action( 'wp_mail_failed', $cb );
			$mails['WC_Email_Customer_Invoice']->trigger( $order->get_id(), $order );
			remove_action( 'wp_mail_failed', $cb );
			$order->add_order_note( '' === $err
				? 'Offerte met betaallink gemaild naar ' . $order->get_billing_email() . ', met de offerte-pdf (nieuw gemaakt, met de laatste wijzigingen).'
				: 'Offerte mailen is MISLUKT (' . $err . '). Controleer PromoFun → E-mail.' );
		}
	}

	private static function is_quote( $order ) {
		return $order && is_a( $order, 'WC_Order' ) && $order->has_status( self::SENT );
	}

	public static function mail_subject( $subject, $order ) {
		return self::is_quote( $order ) ? 'Je offerte van ' . get_bloginfo( 'name' ) . ' (#' . $order->get_order_number() . ')' : $subject;
	}

	public static function mail_heading( $heading, $order ) {
		return self::is_quote( $order ) ? 'Je offerte' : $heading;
	}

	public static function mail_intro( $order, $sent_to_admin, $plain, $email ) {
		if ( class_exists( 'MDO_Email' ) ) {
			return; // de mail-intro staat in MDO_Email
		}
		if ( $sent_to_admin || ! self::is_quote( $order ) || ! $email || 'customer_invoice' !== $email->id ) {
			return;
		}
		$t = 'Hieronder staat je offerte. Akkoord? Via de betaallink bestel je hem direct. Vragen of iets aanpassen? Beantwoord deze mail.';
		echo $plain ? esc_html( $t ) . "\n\n" : '<p>' . esc_html( $t ) . '</p>';
	}

	// ---------- aanvraag vanuit de configurator ----------

	private static function admin_mode() {
		return ! empty( $_COOKIE[ self::COOKIE ] ) && current_user_can( 'edit_shop_orders' );
	}

	public static function submit() {
		if ( ! check_ajax_referer( 'mdo_logo', 'nonce', false ) ) {
			wp_send_json_error( array( 'msg' => 'De pagina is verlopen. Ververs de pagina en probeer het opnieuw.' ) );
		}
		if ( ! empty( $_POST['website'] ) ) { // honeypot
			wp_send_json_success( array( 'msg' => 'Bedankt!' ) );
		}
		$admin = self::admin_mode();
		$ip    = isset( $_SERVER['REMOTE_ADDR'] ) ? md5( sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) ) : 'x';
		$key   = 'mdo_quote_' . $ip;
		if ( ! $admin && (int) get_transient( $key ) >= 5 ) {
			wp_send_json_error( array( 'msg' => 'Je hebt net al een paar aanvragen verstuurd. Probeer het over een uur opnieuw of neem contact met ons op.' ) );
		}
		$name    = sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) );
		$company = sanitize_text_field( wp_unslash( $_POST['company'] ?? '' ) );
		$email   = sanitize_email( wp_unslash( $_POST['email'] ?? '' ) );
		$phone   = sanitize_text_field( wp_unslash( $_POST['phone'] ?? '' ) );
		$note    = sanitize_textarea_field( wp_unslash( $_POST['note'] ?? '' ) );
		$ref     = mb_substr( sanitize_text_field( wp_unslash( $_POST['reference'] ?? '' ) ), 0, 60 );
		$cc_ok   = array( 'NL', 'BE' );
		$addr    = array(
			'address_1' => sanitize_text_field( wp_unslash( $_POST['address'] ?? '' ) ),
			'postcode'  => strtoupper( sanitize_text_field( wp_unslash( $_POST['postcode'] ?? '' ) ) ),
			'city'      => sanitize_text_field( wp_unslash( $_POST['city'] ?? '' ) ),
			'country'   => in_array( $_POST['country'] ?? '', $cc_ok, true ) ? $_POST['country'] : 'NL', // phpcs:ignore
		);
		$ship    = null;
		if ( ! empty( $_POST['ship_diff'] ) ) {
			$ship = array(
				'name'      => sanitize_text_field( wp_unslash( $_POST['s_name'] ?? '' ) ),
				'address_1' => sanitize_text_field( wp_unslash( $_POST['s_address'] ?? '' ) ),
				'postcode'  => strtoupper( sanitize_text_field( wp_unslash( $_POST['s_postcode'] ?? '' ) ) ),
				'city'      => sanitize_text_field( wp_unslash( $_POST['s_city'] ?? '' ) ),
				'country'   => in_array( $_POST['s_country'] ?? '', $cc_ok, true ) ? $_POST['s_country'] : 'NL', // phpcs:ignore
			);
			if ( '' === $ship['address_1'] || '' === $ship['city'] ) {
				$ship = null;
			}
		}
		if ( '' === $name || ! is_email( $email ) ) {
			wp_send_json_error( array( 'msg' => 'Vul de naam en een geldig e-mailadres in.' ) );
		}
		if ( ! $admin && ( '' === $addr['address_1'] || '' === $addr['postcode'] || '' === $addr['city'] ) ) {
			wp_send_json_error( array( 'msg' => 'Vul je adres in (straat en huisnummer, postcode en plaats).' ) );
		}
		if ( function_exists( 'wc_load_cart' ) && ( ! WC()->cart ) ) {
			wc_load_cart();
		}
		$cart = WC()->cart;
		if ( ! $cart || $cart->is_empty() ) {
			wp_send_json_error( array( 'msg' => 'Je winkelwagen is leeg.' ) );
		}
		$cart->calculate_totals(); // zet de staffelprijzen van de configurator

		$order = wc_create_order( array(
			'customer_id' => $admin ? 0 : get_current_user_id(),
			'created_via' => 'mdo-offerte',
		) );
		if ( is_wp_error( $order ) ) {
			wp_send_json_error( array( 'msg' => 'Opslaan lukte niet. Probeer het later opnieuw.' ) );
		}
		$first = '';
		$pcs   = 0;
		foreach ( $cart->get_cart() as $ckey => $values ) {
			$product = $values['data'];
			$item    = new WC_Order_Item_Product();
			$item->set_props( array(
				'quantity'     => $values['quantity'],
				'variation'    => $values['variation'] ?? array(),
				'subtotal'     => $values['line_subtotal'],
				'total'        => $values['line_total'],
				'subtotal_tax' => $values['line_subtotal_tax'],
				'total_tax'    => $values['line_tax'],
				'taxes'        => $values['line_tax_data'],
			) );
			$item->set_product( $product );
			MDO_Cart::order_meta( $item, $ckey, $values, $order );
			$order->add_item( $item );
			$first = $first ? $first : $product->get_name();
			$pcs  += (int) $values['quantity'];
		}
		$lines = count( $cart->get_cart() );
		// Verzendkosten meenemen, net als bij een gewone bestelling.
		$ship_cost = (float) $cart->get_shipping_total();
		if ( $ship_cost <= 0 && $cart->needs_shipping() && class_exists( 'MDO_Shipping' ) ) {
			$cfg  = MDO_Shipping::get();
			$free = '' !== (string) $cfg['free_from'] && (float) $cart->get_subtotal() >= (float) $cfg['free_from'];
			$ship_cost = $free ? 0 : (float) $cfg['cost'];
		}
		if ( $cart->needs_shipping() ) {
			$si = new WC_Order_Item_Shipping();
			$si->set_method_title( 'Verzendkosten' );
			$si->set_method_id( 'flat_rate' );
			$si->set_total( wc_format_decimal( $ship_cost ) );
			$order->add_item( $si );
		}

		$parts = preg_split( '/\s+/', $name, 2 );
		$order->set_billing_first_name( $parts[0] );
		$order->set_billing_last_name( $parts[1] ?? '' );
		$order->set_billing_company( $company );
		$order->set_billing_email( $email );
		$order->set_billing_phone( $phone );
		$order->set_billing_address_1( $addr['address_1'] );
		$order->set_billing_postcode( $addr['postcode'] );
		$order->set_billing_city( $addr['city'] );
		$order->set_billing_country( $addr['country'] );
		if ( $ship ) {
			$sp = preg_split( '/\s+/', $ship['name'], 2 );
			$order->set_shipping_first_name( $ship['name'] ? $sp[0] : $parts[0] );
			$order->set_shipping_last_name( $ship['name'] ? ( $sp[1] ?? '' ) : ( $parts[1] ?? '' ) );
			$order->set_shipping_address_1( $ship['address_1'] );
			$order->set_shipping_postcode( $ship['postcode'] );
			$order->set_shipping_city( $ship['city'] );
			$order->set_shipping_country( $ship['country'] );
		}
		if ( $ref ) {
			$order->update_meta_data( '_mdo_reference', $ref );
		}
		if ( $note ) {
			$order->set_customer_note( $note );
		}
		$order->calculate_totals( true );
		$order->set_status( self::REQ, $admin ? 'Offerte aangemaakt door ' . wp_get_current_user()->display_name . '.' : 'Offerteaanvraag via de website.' );
		$order->save();

		$cart->empty_cart();
		if ( $admin ) {
			wp_send_json_success( array(
				'msg'  => 'Offerte aangemaakt.',
				'edit' => $order->get_edit_order_url(),
			) );
		}
		set_transient( $key, (int) get_transient( $key ) + 1, HOUR_IN_SECONDS );

		// Melding aan de winkel en bevestiging aan de klant, in de opmaak van de WooCommerce-mails.
		try {
		$m_new = self::quote_mail( 'MDO_Email_Quote_New' );
		$m_rec = self::quote_mail( 'MDO_Email_Quote_Received' );
		if ( $m_new && $m_rec ) {
			$m_new->trigger( $order );
			$m_rec->trigger( $order );
		} else {
			$to  = sanitize_email( (string) MDO_Settings::get( 'footer_email' ) );
			$to  = $to ? $to : get_option( 'admin_email' );
			$sum = self::summary( $order );
			MDO_Mail::set_kind( 'mdo_quote_new' );
			wp_mail( $to, 'Offerteaanvraag #' . $order->get_order_number() . ': ' . ( 1 === $lines ? $first . ', ' . number_format_i18n( $pcs ) . ' stuks' : $lines . ' producten' ), "Nieuwe offerteaanvraag via de website.\n\n" . $sum . "\n\nOpenen in WooCommerce: " . $order->get_edit_order_url(), array( 'Reply-To: ' . $name . ' <' . $email . '>' ) );
			MDO_Mail::set_kind( 'mdo_quote_received' );
			wp_mail( $email, 'We hebben je offerteaanvraag ontvangen (#' . $order->get_order_number() . ')', 'Hallo ' . $parts[0] . ",\n\nBedankt voor je aanvraag. We bekijken hem en sturen je zo snel mogelijk de offerte.\n\n" . $sum . "\n\nMet vriendelijke groet,\n" . get_bloginfo( 'name' ) );
		}
		} catch ( \Throwable $e ) {
			$order->add_order_note( 'Bevestigingsmail versturen lukte niet: ' . $e->getMessage() );
		}

		wp_send_json_success( array( 'msg' => 'Bedankt! We hebben je aanvraag ontvangen (nummer ' . $order->get_order_number() . ') en sturen je zo snel mogelijk de offerte.' ) );
	}

	/**
	 * Offertemail ophalen. Heeft een andere plugin de WooCommerce-mails al opgebouwd vóórdat wij ons
	 * hebben aangemeld, dan staan ze niet in de lijst: maak ze dan zelf aan (anders kwam de kale tekstmail).
	 */
	private static function quote_mail( $cls ) {
		WC()->mailer(); // laadt WC_Email
		$mails = WC()->mailer()->get_emails();
		if ( ! empty( $mails[ $cls ] ) ) {
			return $mails[ $cls ];
		}
		if ( class_exists( 'WC_Email' ) ) {
			require_once MDO_DIR . 'includes/class-mdo-quote-mails.php';
		}
		return class_exists( $cls ) ? new $cls() : null;
	}

	public static function email_classes( $classes ) {
		require_once MDO_DIR . 'includes/class-mdo-quote-mails.php';
		if ( class_exists( 'MDO_Email_Quote_Received' ) ) {
			$classes['MDO_Email_Quote_Received'] = new MDO_Email_Quote_Received();
			$classes['MDO_Email_Quote_New']      = new MDO_Email_Quote_New();
		}
		return $classes;
	}

	private static function summary( $order ) {
		$out = 'Naam: ' . trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() ) . "\n";
		foreach ( array( 'Bedrijf' => $order->get_billing_company(), 'E-mail' => $order->get_billing_email(), 'Telefoon' => $order->get_billing_phone() ) as $k => $v ) {
			if ( $v ) {
				$out .= $k . ': ' . $v . "\n";
			}
		}
		foreach ( $order->get_items() as $it ) {
			$out .= "\n" . $it->get_name() . ' – ' . number_format_i18n( $it->get_quantity() ) . " stuks\n";
			foreach ( $it->get_formatted_meta_data( '_', true ) as $m ) {
				$out .= html_entity_decode( wp_strip_all_tags( $m->display_key . ': ' . $m->display_value ), ENT_QUOTES, 'UTF-8' ) . "\n";
			}
		}
		$out .= "\nTotaal: " . html_entity_decode( wp_strip_all_tags( wc_price( $order->get_total() ) ) ) . ' (excl. eventuele verzendkosten)';
		if ( $order->get_customer_note() ) {
			$out .= "\nOpmerking: " . $order->get_customer_note();
		}
		return trim( $out );
	}

	// ---------- knop in de winkelwagen ----------

	public static function cart_button() {
		$admin = self::admin_mode();
		echo '<div class="mdo-cq"><span class="mdo-cq-or">of</span><button type="button" class="button mdo-cq-btn" data-mdo-quote>' . ( $admin ? 'Offerte aanmaken' : 'Offerte aanvragen' ) . '</button>' .
			'<p class="mdo-cq-note">' . ( $admin ? 'Offertestand: dit wordt een offerte voor een klant.' : 'Voor alles in je winkelwagen. Je betaalt pas als je akkoord bent.' ) . '</p></div>';
	}

	public static function cart_assets() {
		if ( ! function_exists( 'is_cart' ) || ! is_cart() ) {
			return;
		}
		wp_enqueue_script( 'mdo-quote', MDO_URL . 'assets/quote.js', array(), MDO_VERSION, true );
		$pre = array();
		if ( ! self::admin_mode() && is_user_logged_in() && WC()->customer ) {
			$c   = WC()->customer;
			$pre = array(
				'name'     => trim( $c->get_billing_first_name() . ' ' . $c->get_billing_last_name() ),
				'company'  => $c->get_billing_company(),
				'email'    => $c->get_billing_email(),
				'phone'    => $c->get_billing_phone(),
				'address'  => $c->get_billing_address_1(),
				'postcode' => $c->get_billing_postcode(),
				'city'     => $c->get_billing_city(),
				'country'  => in_array( $c->get_billing_country(), array( 'NL', 'BE' ), true ) ? $c->get_billing_country() : 'NL',
			);
		}
		wp_localize_script( 'mdo-quote', 'MDO_QUOTE', array(
			'ajax'    => admin_url( 'admin-ajax.php' ),
			'nonce'   => wp_create_nonce( 'mdo_logo' ),
			'admin'   => self::admin_mode(),
			'prefill' => $pre,
		) );
	}

	// ---------- zelf een offerte maken (offertestand) ----------

	public static function mode_switch() {
		if ( ! isset( $_GET['mdo_offertestand'] ) || ! current_user_can( 'edit_shop_orders' ) ) { // phpcs:ignore
			return;
		}
		$on = '1' === $_GET['mdo_offertestand']; // phpcs:ignore
		setcookie( self::COOKIE, $on ? '1' : '', $on ? time() + DAY_IN_SECONDS : time() - 3600, COOKIEPATH ? COOKIEPATH : '/', COOKIE_DOMAIN, is_ssl(), true );
		$_COOKIE[ self::COOKIE ] = $on ? '1' : '';
		wp_safe_redirect( $on ? wc_get_page_permalink( 'shop' ) : admin_url( 'admin.php?page=wc-orders' ) );
		exit;
	}

	public static function menu() {
		add_submenu_page( 'woocommerce', 'Nieuwe offerte', 'Nieuwe offerte', 'edit_shop_orders', 'mdo-nieuwe-offerte', array( __CLASS__, 'page' ) );
	}

	public static function page() {
		echo '<div class="wrap"><h1>Nieuwe offerte</h1>' .
			'<p>Je stelt de producten in de webshop zelf samen en legt ze in de winkelwagen, net als een klant. In de winkelwagen klik je op <strong>Offerte aanmaken</strong> en vul je de klantgegevens in. De offerte staat dan bij Bestellingen met status <strong>Offerteaanvraag</strong>.</p>' .
			'<p><a class="button button-primary button-hero" href="' . esc_url( home_url( '/?mdo_offertestand=1' ) ) . '">Start offertestand in de webshop</a></p>' .
			'<h2>Een offerte versturen</h2><ol><li>Open de offerte bij Bestellingen (status Offerteaanvraag).</li><li>Pas zo nodig prijzen aan of voeg verzendkosten toe, en klik op <em>Opnieuw berekenen</em>.</li>' .
			'<li>Klik rechts in het blok <strong>Offerte</strong> op <strong>Offerte versturen naar klant</strong>. De klant krijgt de offerte met een betaallink.</li><li>Na betalen wordt het vanzelf een gewone bestelling.</li></ol></div>';
	}

	public static function mode_banner() {
		if ( ! self::admin_mode() ) {
			return;
		}
		echo '<div class="mdo-qmode">Offertestand: leg producten in de winkelwagen en klik daar op <strong>Offerte aanmaken</strong>. <a href="' . esc_url( home_url( '/?mdo_offertestand=0' ) ) . '">Stoppen</a></div>';
	}

	/** Voor de configurator. */
	public static function is_admin_mode() {
		return self::admin_mode();
	}
}
