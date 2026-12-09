<?php
/**
 * Uitleg-pop-ups voor nieuwe beheerders: per scherm een korte rondleiding die de eerste keer verschijnt.
 * Met "Niet meer tonen" (of na de laatste stap) komt hij voor die gebruiker niet meer terug.
 * Onthouden per gebruiker (user meta), dus elke beheerder ziet hem één keer.
 * Opnieuw starten: PromoFun → Overzicht → "Rondleidingen opnieuw tonen".
 */
defined( 'ABSPATH' ) || exit;

class MDO_Tour {

	const META = 'mdo_tours_done';

	public static function init() {
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'admin' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'front' ) );
		add_action( 'wp_ajax_mdo_tour_done', array( __CLASS__, 'done' ) );
		add_action( 'admin_post_mdo_tour_reset', array( __CLASS__, 'reset' ) );
	}

	private static function seen() {
		$d = get_user_meta( get_current_user_id(), self::META, true );
		return is_array( $d ) ? $d : array();
	}

	public static function done() {
		check_ajax_referer( 'mdo_tour', 'nonce' );
		$id = sanitize_key( wp_unslash( $_POST['tour'] ?? '' ) );
		if ( $id && current_user_can( 'edit_shop_orders' ) ) {
			$d        = self::seen();
			$d[ $id ] = time();
			update_user_meta( get_current_user_id(), self::META, $d );
		}
		wp_send_json_success();
	}

	public static function reset() {
		if ( ! current_user_can( 'edit_shop_orders' ) || ! check_admin_referer( 'mdo_tour_reset' ) ) {
			wp_die( 'Geen toegang.' );
		}
		delete_user_meta( get_current_user_id(), self::META );
		wp_safe_redirect( admin_url( 'admin.php?page=' . MDO_Dashboard::SLUG ) );
		exit;
	}

	/** Link voor het Overzicht. */
	public static function reset_link() {
		return wp_nonce_url( admin_url( 'admin-post.php?action=mdo_tour_reset' ), 'mdo_tour_reset' );
	}

	private static function enqueue( $tours ) {
		$seen = self::seen();
		$tours = array_values( array_filter( $tours, function ( $t ) use ( $seen ) {
			return empty( $seen[ $t['id'] ] );
		} ) );
		if ( ! $tours ) {
			return;
		}
		wp_enqueue_style( 'mdo-tour', MDO_URL . 'assets/tour.css', array(), MDO_VERSION );
		wp_enqueue_script( 'mdo-tour', MDO_URL . 'assets/tour.js', array(), MDO_VERSION, true );
		wp_localize_script( 'mdo-tour', 'MDO_TOUR', array(
			'ajax'  => admin_url( 'admin-ajax.php' ),
			'nonce' => wp_create_nonce( 'mdo_tour' ),
			'tour'  => $tours[0], // één rondleiding tegelijk; de volgende komt bij een volgend bezoek
		) );
	}

	// ---------- beheer ----------

	public static function admin() {
		if ( ! current_user_can( 'edit_shop_orders' ) ) {
			return;
		}
		$scr  = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$id   = $scr ? (string) $scr->id : '';
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore
		$tours = array( self::tour_welcome() );

		if ( 'mdo-nieuwe-offerte' === $page ) {
			array_unshift( $tours, self::tour_new_quote() );
		}
		$is_orders = false !== strpos( $id, 'wc-orders' ) || 'edit-shop_order' === $id || 'shop_order' === $id;
		$editing   = $is_orders && ( 'shop_order' === $id || ( isset( $_GET['action'] ) && 'edit' === $_GET['action'] ) ); // phpcs:ignore
		if ( $editing ) {
			$order_id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : ( isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0 ); // phpcs:ignore
			$order    = $order_id ? wc_get_order( $order_id ) : null;
			if ( $order && class_exists( 'MDO_Quote' ) && $order->has_status( array( MDO_Quote::REQ, MDO_Quote::SENT ) ) ) {
				array_unshift( $tours, self::tour_edit_quote() );
			}
		} elseif ( $is_orders ) {
			array_unshift( $tours, self::tour_orders() );
		}
		self::enqueue( $tours );
	}

	private static function tour_welcome() {
		return array(
			'id'    => 'welkom',
			'steps' => array(
				array( 't' => 'Welkom in het beheer van PromoFun', 'x' => '<p>Een korte rondleiding langs de menu\'s. Elke stap wijst iets aan; klik op <strong>Volgende</strong> om verder te gaan.</p><p>Later opnieuw kijken? Dat kan via <strong>PromoFun → Overzicht → Rondleidingen opnieuw tonen</strong>.</p>' ),
				array( 'el' => '#toplevel_page_promofun', 't' => 'PromoFun', 'x' => '<p>Alles van de winkel zelf:</p><ul><li><strong>Overzicht</strong>: wat er te doen is en hoe de import van Midocean ervoor staat.</li><li><strong>E-mail</strong> en <strong>Webmail</strong>: de mailinstellingen en je mailbox.</li><li><strong>Instellingen</strong>: gegevens van de winkel en vertalingen.</li><li><strong>Kerst</strong>: kerstmodus aan of uit.</li><li><strong>Collecties</strong>: themapagina\'s, zoals baby.</li><li><strong>Assortiment</strong>: dubbele of overbodige producten verbergen of samenvoegen.</li><li><strong>Mockup maken</strong>: een voorbeeldplaatje van een product met een logo.</li><li><strong>Privacy</strong> en <strong>Voorwaarden</strong>: de teksten op de site.</li></ul>' ),
				array( 'el' => '#adminmenu a[href*="page=wc-orders"], #adminmenu a[href*="post_type=shop_order"]', 't' => 'Bestellingen', 'x' => '<p>Alle bestellingen <strong>en offertes</strong> staan hier. Offertes herken je aan de status <strong>Offerteaanvraag</strong> (nog te versturen) of <strong>Offerte verstuurd</strong> (wacht op de klant).</p>' ),
				array( 'el' => '#toplevel_page_woocommerce', 't' => 'Zelf een offerte maken', 'x' => '<p>Onder <strong>WooCommerce → Nieuwe offerte</strong> maak je zelf een offerte voor een klant. Daar staat ook stap voor stap hoe het werkt.</p>' ),
				array( 'el' => '#menu-posts-product', 't' => 'Producten', 'x' => '<p>De producten komen automatisch van Midocean en worden elke dag bijgewerkt. Je hoeft hier niets met de hand toe te voegen.</p>' ),
				array( 'el' => '#wp-admin-bar-mdo-webmail', 't' => 'Webmail', 'x' => '<p>Hier open je de mailbox van PromoFun, met de mails van klanten en de kopieën van offertes.</p>' ),
				array( 'el' => '#wp-admin-bar-site-name', 't' => 'Naar de winkel', 'x' => '<p>Hiermee ga je naar de webshop zelf, zoals een klant hem ziet.</p>' ),
				array( 't' => 'Klaar', 'x' => '<p>Wil je nu zien hoe je een offerte maakt?</p>', 'go' => array( admin_url( 'admin.php?page=mdo-nieuwe-offerte' ), 'Ja, laat zien' ) ),
			),
		);
	}

	private static function tour_new_quote() {
		return array(
			'id'    => 'offerte-nieuw',
			'steps' => array(
				array( 't' => 'Een offerte maken', 'x' => '<p>Je stelt de offerte samen <strong>in de webshop</strong>, net zoals een klant: kleur, aantal, logo en drukpositie kiezen, en in de winkelwagen leggen.</p><p>Het enige verschil: in de winkelwagen klik je op <strong>Offerte aanmaken</strong> in plaats van afrekenen.</p>' ),
				array( 'el' => '.button-hero[href*="mdo_offertestand=1"]', 't' => 'Start de offertestand', 'x' => '<p>Klik hierop. De webshop opent met bovenin een balk <strong>Offertestand</strong>. Zolang die balk er staat, maak je een offerte.</p>' ),
				array( 't' => 'Daarna', 'x' => '<ol><li>Zoek het product en stel het in.</li><li>Klik op <strong>In winkelwagen</strong>. Herhaal voor meer producten.</li><li>In de winkelwagen: <strong>Offerte aanmaken</strong>, vul de gegevens van de klant in en bevestig.</li><li>De offerte staat dan bij <strong>Bestellingen</strong> met status <strong>Offerteaanvraag</strong>. Daar controleer je hem en verstuur je hem.</li></ol><p>In de webshop krijg je onderweg ook uitleg.</p>' ),
			),
		);
	}

	private static function tour_orders() {
		return array(
			'id'    => 'bestellingen',
			'steps' => array(
				array( 'el' => '.subsubsub', 't' => 'Filteren op status', 'x' => '<p>Klik op <strong>Offerteaanvragen</strong> om alleen de offertes te zien die nog verstuurd moeten worden. <strong>Offerte verstuurd</strong> zijn de offertes waarop je wacht.</p>' ),
				array( 'el' => '.wp-list-table tbody tr:first-child .column-order_number, .wp-list-table tbody tr:first-child', 't' => 'Openen', 'x' => '<p>Klik op het nummer om een bestelling of offerte te openen. Daar zie je de producten, het logo van de klant en de knoppen om de offerte te versturen.</p>' ),
				array( 'el' => '.wp-list-table .column-wc_actions', 't' => 'Snelknoppen', 'x' => '<p>Bij een offerte staat hier <strong>Offerte (pdf)</strong>: zo bekijk je de offerte zoals de klant hem krijgt.</p>' ),
			),
		);
	}

	private static function tour_edit_quote() {
		return array(
			'id'    => 'offerte-bewerken',
			'steps' => array(
				array( 't' => 'Een offerte controleren en versturen', 'x' => '<p>Dit is een offerte. Loop hem van boven naar beneden na, pas aan wat nodig is, en verstuur hem.</p>' ),
				array( 'el' => '#order_data', 't' => 'Gegevens van de klant', 'x' => '<p>Naam, bedrijf, adres en e-mail. Klik op het potloodje bij <strong>Facturering</strong> of <strong>Verzending</strong> om iets te wijzigen.</p>' ),
				array( 'el' => '#woocommerce-order-items .woocommerce_order_items', 't' => 'Producten en bedrukking', 'x' => '<p>Per regel zie je het product, de kleur, de bedrukking en het logo van de klant (met een link om het te downloaden).</p><p><strong>Prijs of aantal aanpassen:</strong> ga met de muis over een regel en klik op het <strong>potloodje</strong> rechts.</p>' ),
				array( 'el' => '#woocommerce-order-items .add-line-item', 't' => 'Iets toevoegen', 'x' => '<p>Met <strong>Item(s) toevoegen</strong> voeg je een product, een vergoeding (bijv. extra kosten) of verzendkosten toe.</p>' ),
				array( 'el' => '#woocommerce-order-items .calculate-action', 't' => 'Opnieuw berekenen', 'x' => '<p>Heb je iets veranderd? Klik dan op <strong>Opnieuw berekenen</strong>, zodat btw en totaal kloppen. Daarna op <strong>Bijwerken</strong> (rechtsboven) om op te slaan.</p>' ),
				array( 'el' => '.mdo-quote-pdf', 't' => 'Offerte bekijken', 'x' => '<p>Met <strong>Offerte (pdf)</strong> zie je de offerte precies zoals de klant hem krijgt. Kijk hem even na voordat je verstuurt.</p>' ),
				array( 'el' => '#mdo_quote_send', 't' => 'Versturen', 'x' => '<p>Alles goed? Klik op <strong>Offerte versturen naar klant</strong>. De klant krijgt een mail met de offerte en een betaallink, en de status wordt <strong>Offerte verstuurd</strong>.</p><p>Iets vergeten na het versturen? Pas het aan en klik op <strong>Opnieuw versturen</strong>.</p>' ),
				array( 'el' => '#woocommerce-order-notes', 't' => 'Notities', 'x' => '<p>Hier zie je wat er met de offerte gebeurd is, bijvoorbeeld wanneer hij verstuurd is. Een notitie kan ook alleen voor jezelf zijn.</p>' ),
				array( 't' => 'En daarna?', 'x' => '<p>Betaalt de klant via de link, dan wordt de offerte vanzelf een gewone bestelling. Je hoeft dan niets om te zetten.</p>' ),
			),
		);
	}

	// ---------- webshop (alleen in de offertestand) ----------

	public static function front() {
		if ( ! is_user_logged_in() || ! current_user_can( 'edit_shop_orders' ) || ! class_exists( 'MDO_Quote' ) || ! MDO_Quote::is_admin_mode() ) {
			return;
		}
		if ( function_exists( 'is_cart' ) && is_cart() ) {
			self::enqueue( array( array(
				'id'    => 'offerte-winkelwagen',
				'steps' => array(
					array( 'el' => '.woocommerce-cart-form', 't' => 'Controleer de winkelwagen', 'x' => '<p>Dit komt op de offerte. Met <strong>Wijzigen</strong> bij een product pas je de bedrukking nog aan; met het kruisje haal je een regel weg.</p>' ),
					array( 'el' => '[data-mdo-quote]', 't' => 'Offerte aanmaken', 'x' => '<p>Klik hierop, vul de gegevens van de klant in en bevestig. Je komt dan bij de offerte in het beheer, waar je hem controleert en verstuurt.</p>' ),
				),
			) ) );
			return;
		}
		if ( function_exists( 'is_product' ) && is_product() ) {
			self::enqueue( array( array(
				'id'    => 'offerte-product',
				'steps' => array(
					array( 'el' => '#mdo-configurator', 't' => 'Stel het product in', 'x' => '<p>Kies kleur en aantal, en bij <strong>Bedrukking</strong> het logo van de klant (of laat het later aanleveren). De prijs rekent mee.</p><p>Klik daarna op <strong>In winkelwagen</strong>. Voor meer producten herhaal je dit.</p>' ),
				),
			) ) );
			return;
		}
		self::enqueue( array( array(
			'id'    => 'offerte-winkel',
			'steps' => array(
				array( 'el' => '.mdo-qmode', 't' => 'Je bent in de offertestand', 'x' => '<p>Zolang deze balk er staat, maak je een offerte. Zoek een product en open het. Met <strong>Stoppen</strong> ga je terug naar de gewone winkel.</p>' ),
			),
		) ) );
	}
}
