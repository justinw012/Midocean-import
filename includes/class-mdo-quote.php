<?php
/**
 * Offerteaanvragen voor grote oplages: formulier in de configurator, opgeslagen in WordPress
 * (menu "Offertes") en een melding per e-mail aan de winkel.
 */
defined( 'ABSPATH' ) || exit;

class MDO_Quote {

	const TYPE = 'mdo_offerte';

	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_action( 'wp_ajax_mdo_quote', array( __CLASS__, 'submit' ) );
		add_action( 'wp_ajax_nopriv_mdo_quote', array( __CLASS__, 'submit' ) );
		add_filter( 'manage_' . self::TYPE . '_posts_columns', array( __CLASS__, 'columns' ) );
		add_action( 'manage_' . self::TYPE . '_posts_custom_column', array( __CLASS__, 'column' ), 10, 2 );
		add_action( 'add_meta_boxes', array( __CLASS__, 'boxes' ) );
		add_action( 'save_post_' . self::TYPE, array( __CLASS__, 'save_status' ) );
		add_filter( 'add_menu_classes', array( __CLASS__, 'menu_badge' ) );
	}

	public static function register() {
		register_post_type( self::TYPE, array(
			'labels'          => array(
				'name'          => 'Offertes',
				'singular_name' => 'Offerteaanvraag',
				'menu_name'     => 'Offertes',
				'all_items'     => 'Alle aanvragen',
				'edit_item'     => 'Offerteaanvraag',
				'search_items'  => 'Zoek aanvragen',
				'not_found'     => 'Nog geen offerteaanvragen.',
			),
			'public'          => false,
			'show_ui'         => true,
			'show_in_menu'    => true,
			'menu_position'   => 56,
			'menu_icon'       => 'dashicons-email-alt',
			'supports'        => array( 'title' ),
			'capability_type' => 'post',
			'capabilities'    => array( 'create_posts' => 'do_not_allow' ),
			'map_meta_cap'    => true,
		) );
	}

	/** Aanvraag ontvangen (AJAX vanuit de configurator). */
	public static function submit() {
		if ( ! check_ajax_referer( 'mdo_logo', 'nonce', false ) ) {
			wp_send_json_error( array( 'msg' => 'De pagina is verlopen. Ververs de pagina en probeer het opnieuw.' ) );
		}
		if ( ! empty( $_POST['website'] ) ) { // honeypot
			wp_send_json_success();
		}
		$ip  = isset( $_SERVER['REMOTE_ADDR'] ) ? md5( sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) ) : 'x';
		$key = 'mdo_quote_' . $ip;
		if ( (int) get_transient( $key ) >= 5 ) {
			wp_send_json_error( array( 'msg' => 'Je hebt net al een paar aanvragen verstuurd. Probeer het over een uur opnieuw of neem contact met ons op.' ) );
		}
		$f = array(
			'name'    => sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) ),
			'company' => sanitize_text_field( wp_unslash( $_POST['company'] ?? '' ) ),
			'email'   => sanitize_email( wp_unslash( $_POST['email'] ?? '' ) ),
			'phone'   => sanitize_text_field( wp_unslash( $_POST['phone'] ?? '' ) ),
			'note'    => sanitize_textarea_field( wp_unslash( $_POST['note'] ?? '' ) ),
			'qty'     => max( 1, (int) ( $_POST['qty'] ?? 0 ) ),
			'color'   => sanitize_text_field( wp_unslash( $_POST['color'] ?? '' ) ),
			'print'   => sanitize_textarea_field( wp_unslash( $_POST['print'] ?? '' ) ),
			'price'   => sanitize_text_field( wp_unslash( $_POST['price'] ?? '' ) ),
			'product' => (int) ( $_POST['product'] ?? 0 ),
		);
		if ( '' === $f['name'] || ! is_email( $f['email'] ) ) {
			wp_send_json_error( array( 'msg' => 'Vul je naam en een geldig e-mailadres in.' ) );
		}
		$product = $f['product'] ? wc_get_product( $f['product'] ) : null;
		$pname   = $product ? $product->get_name() : 'Onbekend product';
		$id      = wp_insert_post( array(
			'post_type'   => self::TYPE,
			'post_status' => 'publish',
			'post_title'  => wp_strip_all_tags( $f['name'] . ( $f['company'] ? ' (' . $f['company'] . ')' : '' ) . ' – ' . $pname . ' – ' . number_format_i18n( $f['qty'] ) . ' st.' ),
		), true );
		if ( is_wp_error( $id ) ) {
			wp_send_json_error( array( 'msg' => 'Versturen lukte niet. Probeer het later opnieuw.' ) );
		}
		foreach ( $f as $k => $v ) {
			update_post_meta( $id, '_q_' . $k, $v );
		}
		update_post_meta( $id, '_q_state', 'nieuw' );
		set_transient( $key, (int) get_transient( $key ) + 1, HOUR_IN_SECONDS );

		// Melding aan de winkel.
		$to = sanitize_email( (string) MDO_Settings::get( 'footer_email' ) );
		$to = $to ? $to : get_option( 'admin_email' );
		$body = "Nieuwe offerteaanvraag via de website.\n\n" . self::text( $id ) . "\n\nBekijk in WordPress: " . admin_url( 'post.php?post=' . $id . '&action=edit' );
		wp_mail( $to, 'Offerteaanvraag: ' . $pname . ', ' . number_format_i18n( $f['qty'] ) . ' stuks', $body, array( 'Reply-To: ' . $f['name'] . ' <' . $f['email'] . '>' ) );

		// Bevestiging aan de klant.
		wp_mail( $f['email'], 'We hebben je offerteaanvraag ontvangen', "Hallo " . $f['name'] . ",\n\nBedankt voor je aanvraag. We nemen zo snel mogelijk contact met je op.\n\n" . self::text( $id, false ) . "\n\nMet vriendelijke groet,\n" . get_bloginfo( 'name' ) );

		wp_send_json_success( array( 'msg' => 'Bedankt! We hebben je aanvraag ontvangen en nemen zo snel mogelijk contact met je op.' ) );
	}

	private static function m( $id, $k ) {
		return (string) get_post_meta( $id, '_q_' . $k, true );
	}

	/** Leesbare samenvatting voor mails en het beheerscherm. */
	private static function text( $id, $contact = true ) {
		$p    = (int) self::m( $id, 'product' );
		$rows = array(
			'Product'          => $p ? get_the_title( $p ) . "\n  " . get_permalink( $p ) : '',
			'Kleur'            => self::m( $id, 'color' ),
			'Aantal'           => number_format_i18n( (int) self::m( $id, 'qty' ) ) . ' stuks',
			'Bedrukking'       => self::m( $id, 'print' ),
			'Webshopprijs'     => self::m( $id, 'price' ),
			'Opmerking'        => self::m( $id, 'note' ),
		);
		if ( $contact ) {
			$rows = array(
				'Naam'     => self::m( $id, 'name' ),
				'Bedrijf'  => self::m( $id, 'company' ),
				'E-mail'   => self::m( $id, 'email' ),
				'Telefoon' => self::m( $id, 'phone' ),
			) + $rows;
		}
		$out = '';
		foreach ( $rows as $k => $v ) {
			if ( '' !== trim( (string) $v ) ) {
				$out .= $k . ': ' . $v . "\n";
			}
		}
		return trim( $out );
	}

	// ---------- beheer ----------

	public static function columns( $c ) {
		return array(
			'cb'        => $c['cb'] ?? '',
			'title'     => 'Aanvraag',
			'mdo_q_st'  => 'Status',
			'mdo_q_con' => 'Contact',
			'date'      => 'Datum',
		);
	}

	public static function column( $col, $id ) {
		if ( 'mdo_q_st' === $col ) {
			$st = self::m( $id, 'state' );
			echo 'behandeld' === $st ? '<span style="color:#1A7F4B">Behandeld</span>' : '<strong style="color:#6123E0">Nieuw</strong>';
		} elseif ( 'mdo_q_con' === $col ) {
			echo '<a href="mailto:' . esc_attr( self::m( $id, 'email' ) ) . '">' . esc_html( self::m( $id, 'email' ) ) . '</a>';
			if ( self::m( $id, 'phone' ) ) {
				echo '<br>' . esc_html( self::m( $id, 'phone' ) );
			}
		}
	}

	public static function boxes() {
		add_meta_box( 'mdo_quote_box', 'Aanvraag', array( __CLASS__, 'box' ), self::TYPE, 'normal', 'high' );
	}

	public static function box( $post ) {
		wp_nonce_field( 'mdo_quote_state', 'mdo_quote_state_nonce' );
		echo '<pre style="white-space:pre-wrap;font:14px/1.6 -apple-system,Segoe UI,sans-serif;margin:0 0 16px">' . esc_html( self::text( $post->ID ) ) . '</pre>';
		$st = self::m( $post->ID, 'state' );
		echo '<p><label><input type="checkbox" name="mdo_quote_done" value="1" ' . checked( 'behandeld', $st, false ) . '> Behandeld</label></p>';
		echo '<p><a class="button button-primary" href="mailto:' . esc_attr( self::m( $post->ID, 'email' ) ) . '?subject=' . rawurlencode( 'Offerte ' . get_the_title( (int) self::m( $post->ID, 'product' ) ) ) . '">Beantwoorden per e-mail</a></p>';
	}

	public static function save_status( $id ) {
		if ( ! isset( $_POST['mdo_quote_state_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['mdo_quote_state_nonce'] ) ), 'mdo_quote_state' ) || ! current_user_can( 'edit_post', $id ) ) {
			return;
		}
		update_post_meta( $id, '_q_state', empty( $_POST['mdo_quote_done'] ) ? 'nieuw' : 'behandeld' );
	}

	/** Aantal nieuwe aanvragen als bolletje in het menu. */
	public static function menu_badge( $menu ) {
		$n = get_posts( array( 'post_type' => self::TYPE, 'numberposts' => 99, 'fields' => 'ids', 'meta_key' => '_q_state', 'meta_value' => 'nieuw' ) );
		$n = count( $n );
		if ( ! $n ) {
			return $menu;
		}
		foreach ( $menu as $i => $item ) {
			if ( isset( $item[2] ) && 'edit.php?post_type=' . self::TYPE === $item[2] ) {
				$menu[ $i ][0] .= ' <span class="awaiting-mod"><span class="pending-count">' . $n . '</span></span>';
			}
		}
		return $menu;
	}
}
