<?php
/**
 * Logo later aanleveren / ontwerp van een bestelregel aanpassen.
 * Onder een bestelling (Mijn account én de bedankpagina, dus ook voor gasten via de link met sleutel):
 *  1. per drukpositie zonder logo een knop "Logo uploaden";
 *  2. "Ontwerp aanpassen": de configurator opent met deze regel; opslaan werkt de regel bij.
 * Prijsregel: zolang de offerte nog niet verstuurd is (Offerteaanvraag) mag alles, ook aantal en techniek.
 * Daarna (verstuurde offerte, betaalde bestelling) alleen wijzigingen die de prijs niet veranderen.
 */
defined( 'ABSPATH' ) || exit;

class MDO_Orderedit {

	public static function init() {
		add_action( 'woocommerce_order_details_after_order_table', array( __CLASS__, 'tools' ), 3 );
		add_action( 'wp_ajax_mdo_order_logo', array( __CLASS__, 'ajax_logo' ) );
		add_action( 'wp_ajax_nopriv_mdo_order_logo', array( __CLASS__, 'ajax_logo' ) );
		add_action( 'wp_ajax_mdo_order_line', array( __CLASS__, 'ajax_line' ) );
		add_action( 'wp_ajax_mdo_line_price', array( __CLASS__, 'ajax_price' ) );
		add_action( 'wp_ajax_nopriv_mdo_order_line', array( __CLASS__, 'ajax_line' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'assets' ), 40 );
		// Beheer: per regel "Product aanpassen" (beheerdersbewerking; prijs en aantal mogen dan altijd veranderen).
		add_action( 'woocommerce_after_order_itemmeta', array( __CLASS__, 'admin_button' ), 20, 3 );
		add_action( 'admin_notices', array( __CLASS__, 'admin_saved' ) );
	}

	public static function admin_saved() {
		if ( isset( $_GET['mdo_saved'] ) && 'copy' === $_GET['mdo_saved'] && current_user_can( 'edit_shop_orders' ) ) { // phpcs:ignore
			echo '<div class="notice notice-success is-dismissible"><p>Nieuwe regel toegevoegd; de oorspronkelijke regel staat er nog. Totaal is opnieuw berekend. Klopt alles, verstuur de offerte dan (opnieuw).</p></div>';
			return;
		}
		if ( isset( $_GET['mdo_saved'] ) && current_user_can( 'edit_shop_orders' ) ) { // phpcs:ignore
			echo '<div class="notice notice-success is-dismissible"><p>Product aangepast. Prijs en totaal zijn opnieuw berekend; kijk ze even na. Wil je de klant een nieuwe offerte sturen, gebruik dan <strong>Opnieuw versturen</strong>.</p></div>';
		}
	}

	/** Is dit een beheerder die via het beheer een regel bewerkt? */
	public static function is_admin_edit() {
		return ! empty( $_REQUEST['mdo_admin'] ) && current_user_can( 'edit_shop_orders' ); // phpcs:ignore
	}

	/** Beheerder maakt een kopie als nieuwe regel (de oorspronkelijke regel blijft staan). */
	public static function is_copy() {
		return self::is_admin_edit() && ! empty( $_REQUEST['mdo_copy'] ); // phpcs:ignore
	}

	/** Knop onder een bestelregel in het beheer. */
	public static function admin_button( $item_id, $item, $product ) {
		if ( ! is_admin() || ! is_a( $item, 'WC_Order_Item_Product' ) || ! current_user_can( 'edit_shop_orders' ) || ! ( is_array( $item->get_meta( '_mdo_config' ) ) || self::is_mdo_product( $item ) ) ) {
			return;
		}
		$order = $item->get_order();
		if ( ! $order || $order->has_status( array( 'cancelled', 'refunded', 'trash' ) ) ) {
			return;
		}
		$url = self::edit_url( $order, $item );
		if ( $url ) {
			echo '<p style="margin:6px 0 0;display:flex;gap:6px;flex-wrap:wrap"><a class="button button-small mdo-admin-edit" href="' . esc_url( add_query_arg( 'mdo_admin', 1, $url ) ) . '">Product aanpassen</a>' .
				'<a class="button button-small mdo-admin-copy" href="' . esc_url( add_query_arg( array( 'mdo_admin' => 1, 'mdo_copy' => 1 ), $url ) ) . '" title="Zelfde product als extra regel, bijv. in een andere kleur of met een andere opdruk">Kopie als nieuwe regel</a></p>';
		}
	}

	/** Snel prijzen aanpassen zoals op een Midocean-orderbevestiging: per stuk, bedrukking (totaal), regeltotaal en verzending. */
	private static function price_box( $item ) {
		$q     = max( 1, (int) $item->get_quantity() );
		$t     = (float) $item->get_total();
		$print = (float) $item->get_meta( '_mdo_print_cost' );
		$print = min( $print, $t );
		$ship  = 0.0;
		$order = $item->get_order();
		if ( $order ) {
			foreach ( $order->get_items( 'shipping' ) as $sh ) {
				$ship += (float) $sh->get_total();
			}
		}
		$f = function ( $cls, $label, $val, $w = 90 ) {
			return '<label style="display:inline-flex;flex-direction:column;gap:2px;font-size:12px">' . $label . '<input type="number" step="0.01" min="0" class="' . $cls . '" value="' . esc_attr( number_format( (float) $val, 2, '.', '' ) ) . '" style="width:' . $w . 'px"></label>';
		};
		return '<details class="mdo-qp" style="margin:8px 0 0" data-qty="' . $q . '" data-item="' . (int) $item->get_id() . '" data-order="' . (int) $item->get_order_id() . '" data-nonce="' . esc_attr( wp_create_nonce( 'mdo_line_price' ) ) . '">' .
			'<summary style="cursor:pointer;font-weight:600">Prijs aanpassen</summary>' .
			'<p style="margin:8px 0;display:flex;gap:12px;align-items:flex-end;flex-wrap:wrap">' .
			$f( 'mdo-qp-pc', 'Per stuk, product (&euro;)', ( $t - $print ) / $q ) .
			$f( 'mdo-qp-print', 'Bedrukking totaal (&euro;)', $print ) .
			$f( 'mdo-qp-sub', 'Voor korting, totaal (&euro;)', max( $t, (float) $item->get_subtotal() ), 100 ) .
			$f( 'mdo-qp-tot', 'Totaal regel (&euro;)', $t, 100 ) .
			'<span style="font-size:12px;padding-bottom:6px">Korting: <strong class="mdo-qp-disc">&euro; ' . esc_html( number_format( max( 0, (float) $item->get_subtotal() - $t ), 2, ',', '.' ) ) . '</strong> <a href="#" class="mdo-qp-nodisc">geen korting</a></span>' .
			$f( 'mdo-qp-ship', 'Verzending order (&euro;)', $ship ) .
			'</p><p style="margin:0 0 8px" class="description">Alles excl. btw, aantal ' . $q . '. Totaal = aantal &times; per stuk + bedrukking. Pas een van de drie aan, de rest rekent mee.</p>' .
			'<button type="button" class="button button-primary button-small mdo-qp-save">Prijzen opslaan</button> <span class="mdo-qp-msg"></span></details>';
	}

	public static function ajax_price() {
		check_ajax_referer( 'mdo_line_price', 'nonce' );
		if ( ! current_user_can( 'edit_shop_orders' ) ) {
			wp_send_json_error( 'Geen toegang' );
		}
		$order = wc_get_order( absint( $_POST['order'] ?? 0 ) ); // phpcs:ignore
		$item  = $order ? $order->get_item( absint( $_POST['item'] ?? 0 ) ) : null; // phpcs:ignore
		if ( ! $order || ! $item || ! is_a( $item, 'WC_Order_Item_Product' ) ) {
			wp_send_json_error( 'Regel niet gevonden.' );
		}
		$num   = function ( $k ) {
			return round( (float) str_replace( ',', '.', (string) wp_unslash( $_POST[ $k ] ?? '' ) ), 2 ); // phpcs:ignore
		};
		$total = $num( 'total' );
		$sub   = max( $total, $num( 'sub' ) );
		$print = $num( 'print' );
		$ship  = $num( 'ship' );
		if ( $total < 0 || $print < 0 || $ship < 0 || $print > $total ) {
			wp_send_json_error( 'Ongeldig bedrag (bedrukking kan niet hoger zijn dan het regeltotaal).' );
		}
		$old = round( (float) $item->get_total(), 2 );
		$item->set_subtotal( $sub );
		$item->set_total( $total );
		$item->update_meta_data( '_mdo_print_cost', $print );
		$item->save();
		$ships = array_values( $order->get_items( 'shipping' ) );
		$oldsh = 0.0;
		foreach ( $ships as $sh ) {
			$oldsh += (float) $sh->get_total();
		}
		if ( abs( $oldsh - $ship ) > 0.004 ) {
			if ( $ships ) {
				$first = array_shift( $ships );
				$first->set_total( $ship );
				$first->save();
				foreach ( $ships as $sh ) {
					$sh->set_total( 0 );
					$sh->save();
				}
			} elseif ( $ship > 0 ) {
				$sh = new WC_Order_Item_Shipping();
				$sh->set_method_title( 'Verzendkosten' );
				$sh->set_method_id( 'other' );
				$sh->set_total( $ship );
				$order->add_item( $sh );
			}
		}
		$order->calculate_totals( true );
		$who = wp_get_current_user();
		$order->add_order_note( 'Prijzen van "' . $item->get_name() . '" aangepast (excl. btw): regel ' . wp_strip_all_tags( wc_price( $old ) ) . ' → ' . wp_strip_all_tags( wc_price( $total ) ) . ' (voor korting ' . wp_strip_all_tags( wc_price( $sub ) ) . '), waarvan bedrukking ' . wp_strip_all_tags( wc_price( $print ) ) . '; verzending ' . wp_strip_all_tags( wc_price( $ship ) ) . ' (door ' . ( $who && $who->display_name ? $who->display_name : 'een beheerder' ) . ').' );
		$order->save();
		wp_send_json_success();
	}

	/** Regel met een Midocean-product dat het beheer er zelf bij heeft gezet (zonder opdruk-configuratie). */
	public static function is_mdo_product( $item ) {
		$p  = $item->get_product();
		$pp = $p && $p->get_parent_id() ? wc_get_product( $p->get_parent_id() ) : $p;
		return $pp && $pp->get_meta( '_mdo_master_code' );
	}

	/** Mag de klant aan deze bestelling nog iets aanleveren/aanpassen? */
	public static function editable( $order ) {
		return $order && ! $order->has_status( array( 'completed', 'cancelled', 'refunded', 'failed', 'trash' ) );
	}

	/** Mag de prijs nog veranderen? Alleen bij een offerteaanvraag die we nog niet hebben verstuurd. */
	public static function price_free( $order ) {
		return class_exists( 'MDO_Quote' ) && $order->has_status( MDO_Quote::REQ );
	}

	/** Bestelling + regel uit een verzoek, met controle van de sleutel. */
	private static function load( $order_id, $item_id, $key ) {
		$order = wc_get_order( absint( $order_id ) );
		if ( ! $order || ! hash_equals( $order->get_order_key(), (string) $key ) ) {
			return new WP_Error( 'mdo', 'Deze bestelling kunnen we niet vinden.' );
		}
		$item = $order->get_item( absint( $item_id ) );
		if ( ! $item || ! is_a( $item, 'WC_Order_Item_Product' ) ) {
			return new WP_Error( 'mdo', 'Deze regel kunnen we niet vinden.' );
		}
		if ( ! self::editable( $order ) && ! ( self::is_admin_edit() && ! $order->has_status( array( 'cancelled', 'refunded', 'trash' ) ) ) ) {
			return new WP_Error( 'mdo', 'Deze bestelling is al afgerond. Neem contact met ons op.' );
		}
		return array( $order, $item );
	}

	public static function edit_url( $order, $item ) {
		$p = $item->get_product();
		$pid = $p ? ( $p->get_parent_id() ? $p->get_parent_id() : $p->get_id() ) : 0;
		return $pid ? add_query_arg( array( 'mdo_oedit' => $item->get_id(), 'mdo_order' => $order->get_id(), 'k' => $order->get_order_key() ), get_permalink( $pid ) ) : '';
	}

	/** Configurator-gegevens om een bestelregel te bewerken (voor MDO_Frontend). */
	public static function edit_data( $product_id ) {
		if ( empty( $_GET['mdo_oedit'] ) || empty( $_GET['mdo_order'] ) ) { // phpcs:ignore
			return null;
		}
		$r = self::load( wp_unslash( $_GET['mdo_order'] ), wp_unslash( $_GET['mdo_oedit'] ), sanitize_text_field( wp_unslash( $_GET['k'] ?? '' ) ) ); // phpcs:ignore
		if ( is_wp_error( $r ) ) {
			return null;
		}
		list( $order, $item ) = $r;
		$mdo = $item->get_meta( '_mdo_config' );
		if ( ! is_array( $mdo ) && self::is_admin_edit() && self::is_mdo_product( $item ) ) {
			$mdo = array( 'prints' => array(), 'sizes' => array() ); // door het beheer toegevoegd: nog geen opdruk, wel invullen
		}
		if ( (int) $item->get_product_id() !== (int) $product_id || ! is_array( $mdo ) ) {
			return null;
		}
		return array(
			'key'       => '',
			'variation' => (int) $item->get_variation_id(),
			'qty'       => (int) $item->get_quantity(),
			'mdo'       => $mdo,
			'logoBase'  => MDO_Settings::upload_dir()['url'] . 'logos/',
			'order'     => array(
				'id'    => $order->get_id(),
				'item'  => $item->get_id(),
				'key'   => $order->get_order_key(),
				'free'  => self::is_admin_edit() || self::price_free( $order ),
				'admin' => self::is_admin_edit(),
				'copy'  => self::is_copy(),
				'num'   => $order->get_order_number(),
				'back'  => self::is_admin_edit() ? $order->get_edit_order_url() : self::back_url( $order ),
				'ajax'  => admin_url( 'admin-ajax.php' ),
				'nonce' => wp_create_nonce( 'mdo_order_edit' ),
			),
		);
	}

	private static function back_url( $order ) {
		if ( is_user_logged_in() && (int) $order->get_customer_id() === get_current_user_id() ) {
			return $order->get_view_order_url();
		}
		return $order->get_checkout_order_received_url();
	}

	public static function assets() {
		if ( ! function_exists( 'is_account_page' ) || ! ( is_account_page() || is_order_received_page() ) ) {
			return;
		}
		wp_enqueue_script( 'mdo-orderedit', MDO_URL . 'assets/orderedit.js', array(), MDO_VERSION, true );
		wp_localize_script( 'mdo-orderedit', 'MDO_OE', array(
			'ajax'   => admin_url( 'admin-ajax.php' ),
			'nonce'  => wp_create_nonce( 'mdo_logo' ),
			'nonce2' => wp_create_nonce( 'mdo_order_edit' ),
		) );
	}

	/** Blok onder de bestelling: logo's aanleveren en ontwerpen aanpassen. */
	public static function tools( $order ) {
		if ( ! self::editable( $order ) ) {
			return;
		}
		$rows = '';
		foreach ( $order->get_items() as $item ) {
			$mdo = $item->get_meta( '_mdo_config' );
			if ( ! is_array( $mdo ) ) {
				continue;
			}
			$todo = '';
			foreach ( (array) ( $mdo['prints'] ?? array() ) as $i => $p ) {
				if ( 'logo' !== ( $p['mode'] ?? '' ) ) {
					continue;
				}
				$what = esc_html( $p['face'] . ': ' . $p['techname'] . ', ' . $p['w'] . ' × ' . $p['h'] . ' mm' );
				if ( empty( $p['logo'] ) ) {
					$todo .= '<div class="mdo-oe-pos" data-pos="' . (int) $i . '"><span>' . $what . '</span>' .
						'<label class="mdo-acc-btn mdo-acc-btn-main mdo-oe-up">Logo uploaden<input type="file" accept=".pdf,.eps,.ai,.svg,.png,.jpg,.jpeg" hidden></label></div>';
				} else {
					$todo .= '<div class="mdo-oe-pos is-done"><span>' . $what . '</span><span class="mdo-oe-ok">✓ ' . esc_html( $p['logoname'] ? $p['logoname'] : 'logo ontvangen' ) . '</span></div>';
				}
			}
			$src  = class_exists( 'MDO_Account' ) ? MDO_Account::thumb_src( $item ) : '';
			$edit = self::edit_url( $order, $item );
			$rows .= '<div class="mdo-oe-line" data-item="' . (int) $item->get_id() . '">' .
				'<div class="mdo-oe-head">' . ( $src ? '<img src="' . esc_url( $src ) . '" alt="">' : '' ) . '<strong>' . esc_html( $item->get_name() ) . '</strong>' .
				( $edit ? '<a class="mdo-acc-btn" href="' . esc_url( $edit ) . '">Ontwerp aanpassen</a>' : '' ) . '</div>' . $todo . '</div>';
		}
		if ( ! $rows ) {
			return;
		}
		$free = self::price_free( $order );
		if ( isset( $_GET['mdo_saved'] ) ) { // phpcs:ignore
			echo '<div class="mdo-oe-saved">✓ Je ontwerp is bijgewerkt. Bedankt, we gaan ermee aan de slag!</div>';
		}
		echo '<section class="mdo-oe" id="mdo-oe" data-order="' . (int) $order->get_id() . '" data-key="' . esc_attr( $order->get_order_key() ) . '">' .
			'<h2>Je ontwerp</h2><p class="mdo-oe-intro">Logo nog niet aangeleverd? Upload het hier. Wil je iets aan het ontwerp veranderen, zoals positie, formaat of tekst? Kies <strong>Ontwerp aanpassen</strong>: je komt in de configurator en slaat de wijziging op in deze ' . ( $free ? 'aanvraag' : 'bestelling' ) . '.' .
			( $free ? '' : ' Wijzigingen die de prijs veranderen (zoals aantal of techniek) gaan via ons: neem dan even contact op.' ) . '</p>' . $rows . '</section>';
	}

	/** Logo bij een drukpositie zonder logo zetten (bestand is al geüpload via mdo_logo). */
	public static function ajax_logo() {
		check_ajax_referer( 'mdo_order_edit', 'nonce' );
		$r = self::load( $_POST['order'] ?? 0, $_POST['item'] ?? 0, sanitize_text_field( wp_unslash( $_POST['key'] ?? '' ) ) ); // phpcs:ignore
		if ( is_wp_error( $r ) ) {
			wp_send_json_error( $r->get_error_message() );
		}
		list( $order, $item ) = $r;
		$mdo   = $item->get_meta( '_mdo_config' );
		$pos   = absint( $_POST['pos'] ?? -1 ); // phpcs:ignore
		$token = sanitize_text_field( wp_unslash( $_POST['token'] ?? '' ) ); // phpcs:ignore
		$name  = sanitize_file_name( wp_unslash( $_POST['name'] ?? '' ) ); // phpcs:ignore
		if ( ! is_array( $mdo ) || empty( $mdo['prints'][ $pos ] ) || ! preg_match( '#^\d{6}/[a-f0-9]{32}\.[a-z]{2,4}$#', $token ) || ! file_exists( MDO_Settings::upload_dir()['base'] . 'logos/' . $token ) ) {
			wp_send_json_error( 'Opslaan lukte niet. Probeer het opnieuw.' );
		}
		$mdo['prints'][ $pos ]['logo']     = $token;
		$mdo['prints'][ $pos ]['logoname'] = $name;
		MDO_Cart::apply_to_item( $item, $mdo, null, null );
		$item->save();
		$order->add_order_note( 'Klant heeft een logo aangeleverd voor "' . $item->get_name() . '" (' . $mdo['prints'][ $pos ]['face'] . ').' );
		self::notify( $order, 'Logo aangeleverd voor "' . $item->get_name() . '" (' . $mdo['prints'][ $pos ]['face'] . ').' );
		wp_send_json_success( array( 'name' => $name ) );
	}

	/** Regel bijwerken vanuit de configurator. */
	public static function ajax_line() {
		check_ajax_referer( 'mdo_order_edit', 'nonce' );
		$r = self::load( $_POST['order'] ?? 0, $_POST['item'] ?? 0, sanitize_text_field( wp_unslash( $_POST['key'] ?? '' ) ) ); // phpcs:ignore
		if ( is_wp_error( $r ) ) {
			wp_send_json_error( $r->get_error_message() );
		}
		list( $order, $item ) = $r;
		$pid = (int) $item->get_product_id();
		$vid = absint( $_POST['variation_id'] ?? 0 ); // phpcs:ignore
		$p   = MDO_Cart::parse( $pid, $vid, wp_unslash( $_POST['mdo_config'] ?? '' ) ); // phpcs:ignore
		if ( is_wp_error( $p ) ) {
			wp_send_json_error( $p->get_error_message() );
		}
		$qty = $p['sizes'] ? array_sum( wp_list_pluck( $p['sizes'], 'qty' ) ) : max( 1, absint( $_POST['quantity'] ?? 1 ) ); // phpcs:ignore
		$sz  = array();
		foreach ( $p['sizes'] as $s ) {
			$sz[ $s['size'] ] = (int) $s['qty'];
		}
		$q = MDO_Pricing::quote( $p['cfg'], $p['color'], $qty, $p['prints'], $sz );
		if ( is_wp_error( $q ) ) {
			wp_send_json_error( $q->get_error_message() );
		}
		$new_total = round( $q['per_pc'] * $qty, 2 );
		$old_total = round( (float) $item->get_total(), 2 );
		$admin     = self::is_admin_edit();
		$free      = $admin || self::price_free( $order );
		if ( ! $free ) {
			// Vergelijk met wat de oude configuratie volgens de prijslijst kost (een eventuele korting van ons blijft zo staan).
			$old_calc = $old_total;
			$old_mdo  = $item->get_meta( '_mdo_config' );
			foreach ( $p['cfg']['colors'] as $c ) {
				if ( (int) $c['id'] === (int) $item->get_variation_id() && is_array( $old_mdo ) ) {
					$osz = array();
					foreach ( (array) ( $old_mdo['sizes'] ?? array() ) as $s2 ) {
						$osz[ $s2['size'] ] = (int) $s2['qty'];
					}
					$oq = MDO_Pricing::quote( $p['cfg'], $c, (int) $item->get_quantity(), (array) ( $old_mdo['prints'] ?? array() ), $osz );
					if ( ! is_wp_error( $oq ) ) {
						$old_calc = round( $oq['per_pc'] * (int) $item->get_quantity(), 2 );
					}
				}
			}
			if ( $vid !== (int) $item->get_variation_id() || $qty !== (int) $item->get_quantity() || abs( $new_total - $old_calc ) > 0.01 ) {
				wp_send_json_error( 'Deze wijziging verandert de prijs of het aantal (' . wp_strip_all_tags( wc_price( $old_calc ) ) . ' → ' . wp_strip_all_tags( wc_price( $new_total ) ) . ' excl. btw). Dat kan niet zelf in een ' . ( class_exists( 'MDO_Quote' ) && $order->has_status( MDO_Quote::SENT ) ? 'verstuurde offerte' : 'betaalde bestelling' ) . '. Neem contact met ons op, dan passen we het aan.' );
			}
		}
		$mdo = array( 'prints' => $p['prints'], 'note' => $p['note'] );
		if ( $p['sizes'] ) {
			$mdo['sizes'] = $p['sizes'];
		}
		$thumb = ! empty( $_POST['mdo_thumb'] ) ? MDO_Cart::make_thumb( $p['cfg'], $p['color'], wp_unslash( $_POST['mdo_thumb'] ) ) : ''; // phpcs:ignore
		if ( self::is_copy() ) {
			$v = wc_get_product( $vid );
			if ( ! $v ) {
				wp_send_json_error( 'Deze kleur kunnen we niet vinden.' );
			}
			$new = new WC_Order_Item_Product();
			$new->set_product( $v ); // zet ook de kleur (variatie-eigenschappen); niet nog eens toevoegen
			$new->set_name( $v->get_name() );
			$new->set_quantity( $qty );
			$new->set_subtotal( $new_total );
			$new->set_total( $new_total );
			MDO_Cart::apply_to_item( $new, $mdo, $q['setup'], $thumb );
			$order->add_item( $new );
			$order->calculate_totals( true );
			$who = wp_get_current_user();
			$order->add_order_note( 'Extra regel toegevoegd in het beheer (kopie van "' . $item->get_name() . '", aangepast) door ' . ( $who && $who->display_name ? $who->display_name : 'een beheerder' ) . ': "' . $new->get_name() . '".' );
			$order->save();
			wp_send_json_success( array( 'redirect' => add_query_arg( 'mdo_saved', 'copy', $order->get_edit_order_url() ) ) );
		}
		if ( $free ) {
			$v = wc_get_product( $vid );
			if ( $v && $vid !== (int) $item->get_variation_id() ) {
				$item->set_product( $v );
				$item->set_name( $v->get_name() );
				foreach ( $v->get_attributes() as $k => $val ) {
					$item->update_meta_data( $k, $val );
				}
			}
			$item->set_quantity( $qty );
			$item->set_subtotal( $new_total );
			$item->set_total( $new_total );
		}
		MDO_Cart::apply_to_item( $item, $mdo, $free ? $q['setup'] : null, $thumb );
		$item->save();
		if ( $free ) {
			$order->calculate_totals( true );
		}
		if ( $admin ) {
			$who = wp_get_current_user();
			$order->add_order_note( 'Ontwerp van "' . $item->get_name() . '" aangepast in het beheer door ' . ( $who && $who->display_name ? $who->display_name : 'een beheerder' ) . '.' );
			$order->save();
			wp_send_json_success( array( 'redirect' => add_query_arg( 'mdo_saved', 1, $order->get_edit_order_url() ) ) );
		}
		$order->add_order_note( 'Klant heeft het ontwerp van "' . $item->get_name() . '" aangepast.' );
		$order->save();
		self::notify( $order, 'Ontwerp aangepast van "' . $item->get_name() . '".' );
		wp_send_json_success( array( 'redirect' => add_query_arg( 'mdo_saved', 1, self::back_url( $order ) ) ) );
	}

	/** Mist er bij een regel nog een logo? */
	public static function needs_logo( $order ) {
		foreach ( $order->get_items() as $item ) {
			$mdo = $item->get_meta( '_mdo_config' );
			foreach ( is_array( $mdo ) ? (array) ( $mdo['prints'] ?? array() ) : array() as $p ) {
				if ( 'logo' === ( $p['mode'] ?? '' ) && empty( $p['logo'] ) ) {
					return true;
				}
			}
		}
		return false;
	}

	/** Link waar de klant (ook zonder inloggen) logo's kan aanleveren. */
	public static function upload_url( $order ) {
		return $order->get_checkout_order_received_url() . '#mdo-oe';
	}

	/** Korte mail naar de winkel. */
	private static function notify( $order, $what ) {
		$to = sanitize_email( (string) MDO_Settings::get( 'footer_email' ) );
		$to = $to ? $to : get_option( 'admin_email' );
		MDO_Mail::set_kind( 'mdo_order_change' );
		wp_mail( $to, 'Bestelling #' . $order->get_order_number() . ': ' . $what, $what . "\n\nBekijk de bestelling: " . $order->get_edit_order_url() );
	}
}
