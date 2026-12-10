<?php
/**
 * Facturen (pdf) voor betaalde bestellingen.
 * - Factuurnummer (PF-2026-0001, doorlopend per jaar) zodra een bestelling betaald is.
 * - Klant downloadt de factuur in Mijn account (overzicht en bestelling) en via de bedankpagina.
 * - Beheer: knop "Factuur (pdf)" op het bestelscherm.
 */
defined( 'ABSPATH' ) || exit;

class MDO_Invoice {

	public static function init() {
		add_action( 'woocommerce_order_status_processing', array( __CLASS__, 'assign' ) );
		add_action( 'woocommerce_order_status_completed', array( __CLASS__, 'assign' ) );
		add_action( 'template_redirect', array( __CLASS__, 'download' ) );
		add_filter( 'woocommerce_my_account_my_orders_actions', array( __CLASS__, 'list_action' ), 10, 2 );
		add_action( 'woocommerce_order_details_after_order_table', array( __CLASS__, 'order_button' ), 5 );
		add_action( 'woocommerce_admin_order_data_after_order_details', array( __CLASS__, 'admin_button' ) );
		add_action( 'woocommerce_process_shop_order_meta', array( __CLASS__, 'admin_paid_save' ), 70 );
		add_filter( 'woocommerce_payment_gateways', array( __CLASS__, 'gateway' ) );
	}

	public static function gateway( $g ) {
		if ( ! class_exists( 'MDO_Gateway_Invoice' ) && class_exists( 'WC_Payment_Gateway' ) ) {
			require_once __DIR__ . '/class-mdo-gateway-invoice.php';
		}
		if ( class_exists( 'MDO_Gateway_Invoice' ) ) {
			$g[] = 'MDO_Gateway_Invoice';
		}
		return $g;
	}

	public static function admin_paid_save( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order || ! self::on_account( $order ) || ! isset( $_POST['mdo_account_paid_shown'] ) ) { // phpcs:ignore
			return;
		}
		$now = ! empty( $_POST['mdo_account_paid'] ); // phpcs:ignore
		$was = (bool) $order->get_meta( '_mdo_account_paid' );
		if ( $now !== $was ) {
			if ( $now ) {
				$order->update_meta_data( '_mdo_account_paid', current_time( 'Y-m-d' ) );
				$order->add_order_note( 'Factuur (op rekening) gemarkeerd als betaald.' );
			} else {
				$order->delete_meta_data( '_mdo_account_paid' );
				$order->add_order_note( 'Factuur (op rekening) weer op onbetaald gezet.' );
			}
			$order->save();
		}
	}

	public static function available( $order ) {
		if ( ! $order || ! is_a( $order, 'WC_Order' ) || $order->get_total() <= 0 ) {
			return false;
		}
		return $order->is_paid() || ( self::on_account( $order ) && ! $order->has_status( array( 'cancelled', 'failed', 'refunded' ) ) );
	}

	/** Op rekening (bedrijf) geaccepteerd. */
	public static function on_account( $order ) {
		return $order && (bool) $order->get_meta( '_mdo_on_account' );
	}

	/** Is de factuur betaald? Op rekening: pas als het vinkje "Factuur betaald" staat. */
	public static function paid( $order ) {
		return self::on_account( $order ) ? (bool) $order->get_meta( '_mdo_account_paid' ) : $order->is_paid();
	}

	/** Offerte als pdf: bij een offerteaanvraag of verstuurde offerte. */
	public static function quote_available( $order ) {
		return $order && is_a( $order, 'WC_Order' ) && class_exists( 'MDO_Quote' ) && in_array( $order->get_status(), array( MDO_Quote::REQ, MDO_Quote::SENT ), true );
	}

	public static function quote_url( $order ) {
		return add_query_arg( 'type', 'offerte', self::url( $order ) );
	}

	/** Factuurnummer toekennen (één keer). */
	public static function assign( $order ) {
		$order = is_numeric( $order ) ? wc_get_order( $order ) : $order;
		if ( ! $order || $order->get_meta( '_mdo_invoice_no' ) ) {
			return $order ? (string) $order->get_meta( '_mdo_invoice_no' ) : '';
		}
		$year = (int) current_time( 'Y' );
		$key  = 'mdo_invoice_counter_' . $year;
		$n    = (int) get_option( $key, 0 ) + 1;
		update_option( $key, $n, false );
		$no = sprintf( 'PF-%d-%04d', $year, $n );
		$order->update_meta_data( '_mdo_invoice_no', $no );
		$order->update_meta_data( '_mdo_invoice_date', current_time( 'Y-m-d' ) );
		$order->save();
		return $no;
	}

	public static function url( $order ) {
		// Werkt de site via https, dan de link ook (anders mist de browser de inlog en kom je niet bij de pdf).
		$home = is_ssl() || ( function_exists( 'wp_is_using_https' ) && wp_is_using_https() ) ? home_url( '/', 'https' ) : home_url( '/' );
		return add_query_arg( array( 'mdo_invoice' => $order->get_id(), 'key' => $order->get_order_key() ), $home );
	}

	public static function list_action( $actions, $order ) {
		if ( self::available( $order ) ) {
			$actions['mdo_invoice'] = array( 'url' => self::url( $order ), 'name' => 'Factuur' );
		} elseif ( self::quote_available( $order ) ) {
			$actions['mdo_quote_pdf'] = array( 'url' => self::quote_url( $order ), 'name' => 'Offerte (pdf)' );
		}
		return $actions;
	}

	public static function order_button( $order ) {
		$quote = ! self::available( $order ) && self::quote_available( $order );
		if ( ! self::available( $order ) && ! $quote ) {
			if ( $order && in_array( $order->get_status(), array( 'pending', 'on-hold' ), true ) ) {
				echo '<p class="mdo-inv-wait">Je factuur kun je hier downloaden zodra we je betaling hebben ontvangen.</p>';
			}
			return;
		}
		$label = $quote ? 'Offerte downloaden (pdf)' : 'Factuur downloaden (pdf)';
		echo '<p class="mdo-inv-btn"><a class="button mdo-inv-link" href="' . esc_url( $quote ? self::quote_url( $order ) : self::url( $order ) ) . '"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3v12m0 0-4-4m4 4 4-4M5 21h14"/></svg> ' . esc_html( $label ) . '</a></p>';
	}

	public static function admin_button( $order ) {
		if ( self::on_account( $order ) ) {
			$due = (string) $order->get_meta( '_mdo_due' );
			echo '<p class="form-field form-field-wide"><input type="hidden" name="mdo_account_paid_shown" value="1"><label style="display:flex;gap:6px;align-items:center"><input type="checkbox" name="mdo_account_paid" value="1"' . checked( (bool) $order->get_meta( '_mdo_account_paid' ), true, false ) . '> <strong>Factuur betaald</strong> (op rekening' . ( $due ? ', vervalt ' . esc_html( date_i18n( 'j M Y', strtotime( $due ) ) ) : '' ) . ')</label></p>';
		}
		if ( self::quote_available( $order ) ) {
			echo '<p class="form-field form-field-wide"><a class="button mdo-quote-pdf" href="' . esc_url( self::quote_url( $order ) ) . '">Offerte (pdf) bekijken</a></p>';
			return;
		}
		if ( ! self::available( $order ) ) {
			return;
		}
		echo '<p class="form-field form-field-wide"><a class="button" target="_blank" href="' . esc_url( self::url( $order ) ) . '">Factuur (pdf)' . ( $order->get_meta( '_mdo_invoice_no' ) ? ' ' . esc_html( $order->get_meta( '_mdo_invoice_no' ) ) : '' ) . '</a></p>';
	}

	public static function download() {
		if ( empty( $_GET['mdo_invoice'] ) ) { // phpcs:ignore
			return;
		}
		$order = wc_get_order( absint( $_GET['mdo_invoice'] ) ); // phpcs:ignore
		$key   = isset( $_GET['key'] ) ? sanitize_text_field( wp_unslash( $_GET['key'] ) ) : ''; // phpcs:ignore
		if ( ! $order ) {
			wp_die( 'Factuur niet gevonden.', '', array( 'response' => 404 ) );
		}
		$own = is_user_logged_in() && (int) $order->get_customer_id() === get_current_user_id();
		$ok  = current_user_can( 'edit_shop_orders' ) || $own || ( $key && hash_equals( $order->get_order_key(), $key ) );
		if ( ! $ok ) {
			wp_die( 'Je hebt geen toegang tot deze factuur.', '', array( 'response' => 403 ) );
		}
		$quote = isset( $_GET['type'] ) && 'offerte' === $_GET['type']; // phpcs:ignore
		if ( $quote ) {
			if ( ! self::quote_available( $order ) ) {
				wp_die( 'Deze offerte is er niet (meer): hij is al betaald of geannuleerd.', '', array( 'response' => 404 ) );
			}
			$no  = 'Offerte-' . $order->get_order_number();
			$pdf = self::pdf( $order, true );
		} else {
			if ( ! self::available( $order ) ) {
				wp_die( 'Er is nog geen factuur: de bestelling is nog niet betaald.', '', array( 'response' => 404 ) );
			}
			$no  = 'Factuur-' . self::assign( $order );
			$pdf = self::pdf( $order );
		}
		nocache_headers();
		header( 'Content-Type: application/pdf' );
		header( 'Content-Disposition: inline; filename="' . $no . '.pdf"' );
		header( 'Content-Length: ' . strlen( $pdf ) );
		echo $pdf; // phpcs:ignore
		exit;
	}

	/** Rekeningnummer uit de instellingen van "Directe bankoverschrijving". */
	private static function bank() {
		$acc = get_option( 'woocommerce_bacs_accounts', array() );
		$a   = is_array( $acc ) && $acc ? reset( $acc ) : array();
		return array(
			'iban' => trim( (string) ( $a['iban'] ?? '' ) ),
			'name' => trim( (string) ( $a['account_name'] ?? '' ) ),
		);
	}

	private static function eur( $n, $dec = 2 ) {
		return '€ ' . number_format( (float) $n, $dec, ',', '.' );
	}

	/** Stukprijs: 2 decimalen, of meer als dat nodig is om op het regelbedrag uit te komen. */
	private static function unit( $n ) {
		foreach ( array( 2, 3, 4 ) as $d ) {
			if ( abs( round( $n, $d ) - $n ) < 0.00005 ) {
				return self::eur( $n, $d );
			}
		}
		return self::eur( $n, 4 );
	}

	private static function seller() {
		$s  = MDO_Settings::all();
		$pv = get_option( 'mdo_privacy', array() );
		$tv = get_option( 'mdo_voorwaarden', array() );
		$co = ! empty( $tv['company'] ) ? $tv['company'] : ( ! empty( $pv['company'] ) ? $pv['company'] : get_bloginfo( 'name' ) );
		$l  = array_filter( array_map( 'trim', preg_split( "/\r?\n/", (string) $s['footer_address'] ) ) );
		return array(
			'name'  => $co,
			'lines' => $l,
			'kvk'   => trim( (string) $s['footer_kvk'] ),
			'btw'   => trim( (string) $s['footer_btw'] ),
			'email' => trim( strtolower( (string) $s['footer_email'] ) ),
			'phone' => trim( (string) $s['footer_phone'] ),
			'web'   => preg_replace( '/^www\./', '', (string) wp_parse_url( home_url(), PHP_URL_HOST ) ),
		);
	}

	private static function address( $order, $type ) {
		$get = function ( $f ) use ( $order, $type ) {
			$m = 'get_' . $type . '_' . $f;
			return method_exists( $order, $m ) ? trim( (string) $order->$m() ) : '';
		};
		$out = array_filter( array(
			trim( $get( 'first_name' ) . ' ' . $get( 'last_name' ) ),
			$get( 'company' ),
			$get( 'address_1' ),
			$get( 'address_2' ),
			trim( $get( 'postcode' ) . '  ' . $get( 'city' ) ),
		) );
		$cc = $get( 'country' );
		if ( $cc && 'NL' !== $cc && function_exists( 'WC' ) ) {
			$out[] = WC()->countries->get_countries()[ $cc ] ?? $cc;
		}
		return array_values( $out );
	}

	private static function vat_number( $order ) {
		foreach ( array( '_billing_eu_vat_number', 'billing_eu_vat_number', '_vat_number', 'vat_number', '_billing_vat_number' ) as $k ) {
			$v = trim( (string) $order->get_meta( $k ) );
			if ( $v ) {
				return $v;
			}
		}
		return '';
	}

	/**
	 * Verwachte levering van een regel (zelfde regel als de configurator): werkdagen voor drukproef,
	 * productie (levertijdtabel per techniek en aantal), transport en marge, vanaf vandaag.
	 */
	private static function eta( $item ) {
		if ( ! class_exists( 'MDO_Filter' ) || ! class_exists( 'MDO_Frontend' ) ) {
			return '';
		}
		foreach ( $item->get_formatted_meta_data( '_', true ) as $m ) {
			if ( false !== stripos( wp_strip_all_tags( $m->display_value ), 'leverdatum volgt' ) ) {
				return 'Verwachte levering: volgt (nu niet genoeg voorraad)';
			}
		}
		$s    = MDO_Settings::all();
		$lead = MDO_Frontend::lead_table();
		if ( ! $lead ) {
			return '';
		}
		$cfg  = $item->get_meta( '_mdo_config' );
		$prod = 0;
		foreach ( ( is_array( $cfg ) && ! empty( $cfg['prints'] ) ) ? $cfg['prints'] : array() as $pr ) {
			$prod = max( $prod, MDO_Filter::prod_days( $lead, (string) ( $pr['techname'] ?? '' ), (int) $item->get_quantity() ) );
		}
		$days = (int) $s['lead_proof'] + $prod + (int) $s['lead_transport'] + (int) $s['lead_margin'];
		$t    = strtotime( current_time( 'Y-m-d' ) );
		while ( (int) gmdate( 'N', $t ) >= 6 ) {
			$t = strtotime( '+1 day', $t );
		}
		while ( $days > 0 ) {
			$t = strtotime( '+1 day', $t );
			if ( (int) gmdate( 'N', $t ) < 6 ) {
				$days--;
			}
		}
		return 'Verwachte levering: rond ' . date_i18n( 'D j M', $t ) . ' (bij akkoord vandaag, na goedkeuring drukproef)';
	}

	/** Afbeeldingsbytes: ontwerp of productfoto van een regel. */
	private static function item_image( $item ) {
		if ( ! class_exists( 'MDO_Account' ) || ! class_exists( 'MDO_Cart' ) ) {
			return '';
		}
		// Nog geen plaatje met logo? Dan nu op de server maken.
		if ( ! $item->get_meta( '_mdo_thumb' ) && method_exists( 'MDO_Cart', 'ensure_thumb' ) ) {
			MDO_Cart::ensure_thumb( $item );
		}
		$src = MDO_Account::thumb_src( $item );
		return $src ? MDO_Cart::image_bytes( $src ) : '';
	}

	/** Per regel: de logo's (als plaatje) met een onderschrift. */
	private static function item_logos( $item ) {
		$mdo = $item->get_meta( '_mdo_config' );
		$out = array();
		$dir = MDO_Settings::upload_dir()['base'] . 'logos/';
		foreach ( is_array( $mdo ) ? (array) ( $mdo['prints'] ?? array() ) : array() as $pr ) {
			if ( 'logo' !== ( $pr['mode'] ?? '' ) ) {
				continue;
			}
			$cap = trim( ( $pr['face'] ?? '' ) . ( ! empty( $pr['techname'] ) ? ' · ' . $pr['techname'] : '' ) );
			if ( empty( $pr['logo'] ) ) {
				$out[] = array( $cap, '', 'Logo volgt nog' );
				continue;
			}
			$f = $dir . $pr['logo'];
			if ( preg_match( '/\.(pdf|eps|ai|svg)$/i', $f ) ) {
				// Vectorbestand: het PNG-voorbeeld gebruiken; ontbreekt dat nog (oudere upload), dan nu maken.
				if ( ! is_file( $f . '.png' ) && is_file( $f ) ) {
					MDO_Cart::vector_preview( $f );
				}
				if ( is_file( $f . '.png' ) ) {
					$f .= '.png';
				}
			}
			$bytes = preg_match( '/\.(png|jpe?g|gif|webp)$/i', $f ) && is_file( $f ) ? (string) file_get_contents( $f ) : ''; // phpcs:ignore
			$name  = (string) ( $pr['logoname'] ?? '' );
			$out[] = array( $cap, $bytes, ( $name ? $name : 'logo' ) . ( ! empty( $pr['logo_edits'] ) ? ' (aangepast: ' . $pr['logo_edits'] . ')' : '' ) );
		}
		return $out;
	}

	private static function logo_bytes() {
		$id = (int) get_theme_mod( 'custom_logo' );
		if ( ! $id ) {
			return '';
		}
		$path = get_attached_file( $id );
		return ( $path && is_file( $path ) ) ? (string) file_get_contents( $path ) : ''; // phpcs:ignore
	}

	/** Zachte bollen zoals op de homepage (achter de inhoud). */
	private static function decorate( $p, $first = true ) {
		$c = function ( $cx, $cy, $r, $col ) use ( $p ) {
			$p->rrect( $cx - $r, $cy - $r, 2 * $r, 2 * $r, $r, $col );
		};
		$c( MDO_Pdf::W + 30, 40, 120, 'FBE9F6' );
		$c( MDO_Pdf::W - 70, 118, 34, 'E6F6FD' );
		$c( -40, MDO_Pdf::H - 90, 110, 'E6F6FD' );
		$c( 70, MDO_Pdf::H - 30, 26, 'F3EDFD' );
		if ( $first ) {
			$c( MDO_Pdf::W - 20, MDO_Pdf::H - 170, 60, 'F3EDFD' );
		}
	}

	/** Factuur of offerte als pdf. */
	public static function pdf( $order, $quote = false ) {
		$p   = new MDO_Pdf();
		$me  = self::seller();
		$L   = 40;
		$R   = MDO_Pdf::W - 40;
		$W   = $R - $L;
		$acc = '6123E0';
		$mut = '6B6880';
		$ink = '16181D';
		$tint = 'F4F1FB';
		$line = 'ECEAE5';
		$p->add_page();
		self::decorate( $p );
		$footer = function () use ( $p, $L, $R, $line, $acc, $mut, $me, $quote ) {
			$fy = MDO_Pdf::H - 42;
			$p->line( $L, $fy - 18, $R, $fy - 18, $line );
			$p->text( MDO_Pdf::W / 2, $fy - 2, $quote ? 'Bedankt voor je aanvraag!' : 'Bedankt voor je bestelling!', 10, true, $acc, 'C' );
			$foot = implode( '  ·  ', array_filter( array( $me['name'], $me['web'], $me['email'], $me['phone'] ) ) );
			$p->text( MDO_Pdf::W / 2, $fy + 12, $foot, 8, false, $mut, 'C' );
		};

		// Kopband: logo links, titel rechts
		$p->rrect( $L, 24, $W, 84, 20, $tint );
		$logo = self::logo_bytes();
		if ( ! $logo || ! $p->image( $logo, $L + 18, 36, 190, 60, 0, 'L', $tint ) ) {
			$p->text( $L + 20, 74, strtoupper( $me['web'] ? $me['web'] : $me['name'] ), 20, true, $acc );
		}
		$isreq = $quote && class_exists( 'MDO_Quote' ) && MDO_Quote::REQ === $order->get_status();
		$p->text( $R - 20, 66, $quote ? ( $isreq ? 'Offerteaanvraag' : 'Offerte' ) : 'Factuur', $isreq ? 22 : 26, true, $ink, 'R' );
		$p->text( $R - 20, 86, $quote ? 'Nummer #' . $order->get_order_number() : (string) $order->get_meta( '_mdo_invoice_no' ), 11, true, $acc, 'R' );

		// Drie kaarten: klant, gegevens, wij
		$created = $order->get_date_created() ? date_i18n( 'j F Y', $order->get_date_created()->getTimestamp() ) : '';
		$paid    = $order->get_date_paid() ? $order->get_date_paid() : $order->get_date_created();
		$idate   = $order->get_meta( '_mdo_invoice_date' ) ? strtotime( $order->get_meta( '_mdo_invoice_date' ) ) : ( $paid ? $paid->getTimestamp() : time() );
		$cust    = self::address( $order, 'billing' );
		$vat     = self::vat_number( $order );
		$extra   = array_filter( array( $order->get_billing_email(), $order->get_billing_phone(), $vat ? 'Btw: ' . $vat : '' ) );
		$info    = $quote ? array(
			array( 'Offertenummer', '#' . $order->get_order_number() ),
			array( 'Datum', $created ),
		) : array(
			array( 'Factuurnummer', (string) $order->get_meta( '_mdo_invoice_no' ) ),
			array( 'Factuurdatum', date_i18n( 'j F Y', $idate ) ),
			array( 'Bestelnummer', '#' . $order->get_order_number() ),
			array( 'Besteldatum', $created ),
		);
		$valid = $quote && class_exists( 'MDO_Quote' ) ? MDO_Quote::valid_until( $order ) : '';
		if ( $valid ) {
			$info[] = array( 'Geldig tot', date_i18n( 'j F Y', strtotime( $valid ) ) );
		}
		$ref = (string) $order->get_meta( '_mdo_reference' );
		if ( $ref ) {
			$info[] = array( 'Je referentie', $ref );
		}
		$shp = $order->has_shipping_address() ? self::address( $order, 'shipping' ) : array();
		$us  = array_merge( $me['lines'], array_filter( array( $me['email'], $me['phone'], $me['kvk'] ? 'KvK ' . $me['kvk'] : '', $me['btw'] ? 'Btw ' . $me['btw'] : '' ) ) );
		$cp  = $quote ? trim( (string) MDO_Settings::get( 'quote_contact' ) ) : '';
		if ( $cp ) {
			$us[] = 'Contact: ' . $cp;
		}
		$cw  = ( $W - 20 ) / 3;
		$rows_c = count( $cust ) + count( $extra ) + 1;
		$rows_i = count( $info ) * 2 + 1;
		$rows_u = count( $us ) + 2;
		$ch  = 30 + max( $rows_c * 12.5, $rows_i * 11.5, $rows_u * 12 ) + 6;
		$cy  = 124;
		$cards = array( $L, $L + $cw + 10, $L + 2 * ( $cw + 10 ) );
		foreach ( $cards as $cx ) {
			$p->rrect( $cx, $cy, $cw, $ch, 16, 'FFFFFF', $line );
		}
		// klant
		$p->text( $cards[0] + 14, $cy + 22, $quote ? 'Offerte voor' : 'Factuur aan', 8.5, true, $acc );
		$yy = $cy + 38;
		foreach ( $cust as $i => $l ) {
			foreach ( MDO_Pdf::wrap( $l, $cw - 28, 9.5, 0 === $i ) as $w ) {
				$p->text( $cards[0] + 14, $yy, $w, 9.5, 0 === $i, $ink );
				$yy += 12.5;
			}
		}
		foreach ( $extra as $l ) {
			$p->text( $cards[0] + 14, $yy, $l, 8.5, false, $mut );
			$yy += 12;
		}
		// gegevens
		$p->text( $cards[1] + 14, $cy + 22, $quote ? 'Offerte' : 'Factuurgegevens', 8.5, true, $acc );
		$yy = $cy + 38;
		foreach ( $info as $kv ) {
			$p->text( $cards[1] + 14, $yy, $kv[0], 8, false, $mut );
			$p->text( $cards[1] + 14, $yy + 11, $kv[1], 9.5, true, $ink );
			$yy += 24;
		}
		// wij
		$p->text( $cards[2] + 14, $cy + 22, 'Van', 8.5, true, $acc );
		$p->text( $cards[2] + 14, $cy + 38, $me['name'], 9.5, true, $ink );
		$yy = $cy + 51;
		foreach ( $us as $l ) {
			$p->text( $cards[2] + 14, $yy, $l, 8.5, false, $mut );
			$yy += 12;
		}
		$y = $cy + $ch + 14;
		if ( $shp && $shp !== $cust ) {
			$p->text( $L + 2, $y + 4, 'Afleveradres: ' . implode( ', ', $shp ), 8.5, false, $mut );
			$y += 16;
		}

		// Tabel
		$rows = array();
		foreach ( $order->get_items() as $item ) {
			$qty = max( 1, (int) $item->get_quantity() );
			$net = (float) $item->get_total();
			$tax = (float) $item->get_total_tax();
			$sub = array();
			foreach ( $item->get_formatted_meta_data( '_', true ) as $m ) {
				$k = wp_strip_all_tags( $m->display_key );
				if ( 0 === stripos( $k, 'instelkosten' ) || 0 === stripos( $k, 'kleur' ) ) {
					continue;
				}
				$sub[] = $k . ': ' . trim( wp_strip_all_tags( $m->display_value ) );
			}
			// Afmetingen van het product (uit de specificaties).
			$prod = $item->get_product();
			$pp   = $prod && $prod->get_parent_id() ? wc_get_product( $prod->get_parent_id() ) : $prod;
			$spec = $pp ? (array) $pp->get_meta( '_mdo_specs' ) : array();
			if ( ! empty( $spec['dimensions'] ) ) {
				$sub[] = 'Afmetingen: ' . strtoupper( trim( (string) $spec['dimensions'] ) );
			}
			if ( $quote ) {
				$eta = self::eta( $item );
				if ( $eta ) {
					$sub[] = $eta;
				}
			}
			$rows[] = array( $item->get_name(), $sub, $qty, $net / $qty, $net, $net > 0 ? round( $tax / $net * 100 ) : 0, self::item_image( $item ), self::item_logos( $item ) );
		}
		foreach ( $order->get_fees() as $fee ) {
			$net    = (float) $fee->get_total();
			$rows[] = array( $fee->get_name(), array(), 1, $net, $net, $net > 0 ? round( (float) $fee->get_total_tax() / $net * 100 ) : 0, '' );
		}
		foreach ( $order->get_shipping_methods() as $sm ) {
			$net    = (float) $sm->get_total();
			$rows[] = array( 'Verzendkosten', array(), 1, $net, $net, $net > 0 ? round( (float) $sm->get_total_tax() / $net * 100 ) : 0, '' );
		}
		$rates = array();
		foreach ( $rows as $r ) {
			if ( $r[4] > 0 ) {
				$rates[ (int) $r[5] ] = true;
			}
		}
		$onevat = count( $rates ) <= 1;
		$vatpct = $rates ? (int) key( $rates ) : 0;
		$cX = $onevat
			? array( 'img' => $L + 10, 'desc' => $L + 62, 'qty' => $L + 335, 'unit' => $L + 425, 'vat' => 0, 'tot' => $R - 14 )
			: array( 'img' => $L + 10, 'desc' => $L + 62, 'qty' => $L + 305, 'unit' => $L + 385, 'vat' => $L + 428, 'tot' => $R - 14 );
		$head = function ( $y ) use ( $p, $L, $W, $cX, $tint, $ink, $onevat, $vatpct ) {
			$p->rrect( $L, $y, $W, 26, 13, $tint );
			$p->text( $cX['desc'], $y + 17, 'Product', 8.5, true, $ink );
			$p->text( $cX['qty'], $y + 17, 'Aantal', 8.5, true, $ink, 'R' );
			$p->text( $cX['unit'], $y + 17, 'Prijs per stuk', 8.5, true, $ink, 'R' );
			if ( ! $onevat ) {
				$p->text( $cX['vat'], $y + 17, 'Btw', 8.5, true, $ink, 'R' );
			}
			$p->text( $cX['tot'], $y + 17, 'Bedrag', 8.5, true, $ink, 'R' );
			$p->text( $cX['tot'], $y - 5, $onevat && $vatpct ? 'Alle bedragen exclusief ' . $vatpct . '% btw' : 'Bedragen exclusief btw', 7.5, false, '8E939C', 'R' );
			return $y + 32;
		};
		$y = $head( $y + 6 );
		foreach ( $rows as $r ) {
			$name = MDO_Pdf::wrap( $r[0], 200, 9.5, true );
			$sub  = array();
			foreach ( $r[1] as $s ) {
				$sub = array_merge( $sub, MDO_Pdf::wrap( $s, 225, 8 ) );
			}
			$h = max( $r[6] ? 56 : 30, 12 + count( $name ) * 12 + count( $sub ) * 10.5 + 8 );
			$logos  = $quote ? array_slice( (array) ( $r[7] ?? array() ), 0, 3 ) : array();
			$design = $quote && ( $logos || $r[6] ) ? 128 : 0; // ontwerp (groot voorbeeld + logo's) direct onder de regel
			if ( $y + $h + $design > MDO_Pdf::H - 120 ) {
				$footer();
				$p->add_page();
				self::decorate( $p, false );
				$y = $head( 36 );
			}
			if ( $r[6] && ! $design ) {
				$p->rrect( $cX['img'], $y + 6, 44, 44, 9, 'F3F1EC' );
				$p->image( $r[6], $cX['img'], $y + 6, 44, 44, 9 );
			}
			$ty = $y + 18;
			foreach ( $name as $l ) {
				$p->text( $r[6] ? $cX['desc'] : $cX['img'] + 2, $ty, $l, 9.5, true, $ink );
				$ty += 12;
			}
			foreach ( $sub as $l ) {
				$p->text( $r[6] ? $cX['desc'] : $cX['img'] + 2, $ty - 1, $l, 8, false, $mut );
				$ty += 10.5;
			}
			$p->text( $cX['qty'], $y + 18, number_format_i18n( $r[2] ), 9.5, false, $ink, 'R' );
			$p->text( $cX['unit'], $y + 18, self::unit( $r[3] ), 9.5, false, $ink, 'R' );
			if ( ! $onevat ) {
				$p->text( $cX['vat'], $y + 18, $r[5] . '%', 9, false, $mut, 'R' );
			}
			$p->text( $cX['tot'], $y + 18, self::eur( $r[4] ), 9.5, true, $ink, 'R' );
			$y += $h;
			if ( $design ) {
				$top = $y - 2;
				$lx  = $cX['desc'];
				if ( $r[6] ) {
					$p->rrect( $lx, $top, 116, 116, 12, 'F3F1EC' );
					$p->image( $r[6], $lx, $top, 116, 116, 12 );
					$lx += 128;
				}
				foreach ( $logos as $lg ) {
					if ( $lx + 106 > $R - 6 ) {
						break;
					}
					$p->rrect( $lx, $top, 106, 80, 10, 'EFEDE8' );
					if ( $lg[1] ) {
						// Lichte achtergrond, zodat ook witte delen van een logo zichtbaar zijn.
						$p->image( $lg[1], $lx + 6, $top + 6, 94, 68, 0, 'C', 'EFEDE8' );
					} else {
						$p->text( $lx + 53, $top + 44, $lg[2], 8.5, false, $mut, 'C' );
					}
					$cy = $top + 92;
					$p->text( $lx, $cy, MDO_Pdf::wrap( $lg[0], 106, 7.5, true )[0], 7.5, true, $ink );
					foreach ( array_slice( MDO_Pdf::wrap( $lg[1] ? $lg[2] : '', 106, 7 ), 0, 2 ) as $wl ) {
						$cy += 9.5;
						$p->text( $lx, $cy, $wl, 7, false, $mut );
					}
					$lx += 118;
				}
				$y += $design;
			}
			$p->line( $L + 8, $y, $R - 8, $y, $line );
		}

		// Totalen (rechts) + uitleg (links)
		if ( $y + 16 + ( $quote ? 160 : 130 ) > MDO_Pdf::H - 64 ) {
			$footer();
			$p->add_page();
			self::decorate( $p, false );
			$y = 36;
		}
		$y  += 16;
		$net = (float) $order->get_total() - (float) $order->get_total_tax();
		$tw  = 220;
		$tx  = $R - $tw;
		$lines = array( array( 'Totaal excl. btw', self::eur( $net ) ) );
		foreach ( $order->get_tax_totals() as $t ) {
			$rate    = $net > 0 ? round( (float) $t->amount / $net * 100 ) : 0;
			$lines[] = array( 'Btw' . ( $rate ? ' ' . $rate . '%' : '' ), self::eur( $t->amount ) );
		}
		if ( ! $order->get_tax_totals() && $vat ) {
			$lines[] = array( 'Btw verlegd', self::eur( 0 ) );
		}
		$th    = 16 + count( $lines ) * 18 + 44;
		$bw    = $W - $tw - 14;
		$steps = array();
		if ( $quote ) {
			$sent    = class_exists( 'MDO_Quote' ) && MDO_Quote::SENT === $order->get_status();
			$expired = $sent && MDO_Quote::expired( $order );
			$steps   = $expired ? array(
				'Deze offerte was geldig tot ' . date_i18n( 'j F Y', strtotime( $valid ) ) . '.',
				'Neem contact met ons op, dan sturen we je een nieuwe offerte.',
			) : ( $sent ? array(
				'Controleer de offerte: producten, aantallen en bedrukking.',
				'Akkoord? Klik op Offerte accepteren. Je ziet alles nog een keer op een rij, gaat akkoord met de voorwaarden en betaalt.',
				'Wij gaan direct aan de slag. Bij bedrukking krijg je eerst een drukproef.',
			) : array(
				'We bekijken je aanvraag en rekenen alles na.',
				'Je krijgt de offerte met een betaallink per e-mail.',
				'Je betaalt pas als je akkoord bent.',
			) );
			$need = $sent && ! $expired && $order->needs_payment() ? 76 : 40;
			foreach ( $steps as $st ) {
				$need += count( MDO_Pdf::wrap( $st, $bw - 56, 8.5 ) ) * 11 + 5;
			}
			$th = max( $th, $need + 6 );
		}
		$p->rrect( $tx, $y, $tw, $th, 16, 'FFFFFF', $line );
		$yy = $y + 22;
		foreach ( $lines as $l ) {
			$p->text( $tx + 16, $yy, $l[0], 9.5, false, $mut );
			$p->text( $R - 16, $yy, $l[1], 9.5, false, $ink, 'R' );
			$yy += 18;
		}
		$p->rrect( $tx + 6, $y + $th - 42, $tw - 12, 36, 18, $acc );
		$p->text( $tx + 20, $y + $th - 19, 'Totaal', 12, true, 'FFFFFF' );
		$p->text( $R - 20, $y + $th - 19, self::eur( $order->get_total() ), 13, true, 'FFFFFF', 'R' );

		if ( $quote ) {
			$p->rrect( $L, $y, $bw, $th, 16, $tint );
			$p->text( $L + 16, $y + 22, $expired ? 'Deze offerte is verlopen' : ( $sent ? 'Zo ga je akkoord' : 'Hoe nu verder?' ), 10.5, true, $expired ? 'B42318' : $acc );
			$yy = $y + 40;
			foreach ( $steps as $i => $st ) {
				$p->rrect( $L + 16, $yy - 10, 14, 14, 7, $acc );
				$p->text( $L + 23, $yy, (string) ( $i + 1 ), 8, true, 'FFFFFF', 'C' );
				foreach ( MDO_Pdf::wrap( $st, $bw - 56, 8.5 ) as $w ) {
					$p->text( $L + 38, $yy, $w, 8.5, false, '40434A' );
					$yy += 11;
				}
				$yy += 5;
			}
			if ( $sent && ! $expired && $order->needs_payment() ) {
				$p->rrect( $L + 16, $yy + 2, 168, 30, 15, $acc );
				$p->text( $L + 100, $yy + 21, 'Offerte accepteren  ›', 11, true, 'FFFFFF', 'C' );
				$p->link( $L + 16, $yy + 2, 168, 30, $order->get_checkout_payment_url() );
			}
		} elseif ( self::on_account( $order ) && ! self::paid( $order ) ) {
			$due  = (string) $order->get_meta( '_mdo_due' );
			$bank = self::bank();
			$p->rrect( $L, $y, $bw, $th, 16, 'FFF6E5' );
			$p->text( $L + 16, $y + 24, 'Te betalen', 11, true, '8A5300' );
			$msg = 'Graag ' . self::eur( $order->get_total() ) . ' overmaken' . ( $due ? ' vóór ' . date_i18n( 'j F Y', strtotime( $due ) ) : '' ) .
				( $bank['iban'] ? ' naar ' . $bank['iban'] . ( $bank['name'] ? ' t.n.v. ' . $bank['name'] : '' ) : '' ) .
				', onder vermelding van ' . (string) $order->get_meta( '_mdo_invoice_no' ) . '.';
			$yy  = $y + 40;
			foreach ( MDO_Pdf::wrap( $msg, $bw - 32, 9 ) as $w ) {
				$p->text( $L + 16, $yy, $w, 9, false, '5C3A00' );
				$yy += 12;
			}
		} else {
			$pm = wp_strip_all_tags( $order->get_payment_method_title() );
			$pd = $order->get_date_paid();
			if ( self::on_account( $order ) ) {
				$pm = 'bankoverschrijving';
				$pd = new WC_DateTime( (string) $order->get_meta( '_mdo_account_paid' ) );
			}
			$p->rrect( $L, $y, $bw, $th, 16, 'EAF8EF' );
			$p->text( $L + 16, $y + 24, 'Betaald', 11, true, '14804A' );
			$msg = ( $pd ? 'Op ' . date_i18n( 'j F Y', $pd->getTimestamp() ) : 'Ontvangen' ) . ( $pm ? ' via ' . $pm : '' ) . '. Je hoeft niets meer te doen.';
			$yy  = $y + 40;
			foreach ( MDO_Pdf::wrap( $msg, $bw - 32, 9 ) as $w ) {
				$p->text( $L + 16, $yy, $w, 9, false, '14532D' );
				$yy += 12;
			}
			if ( ! $order->get_tax_totals() && $vat ) {
				$p->text( $L + 16, $yy + 4, 'Btw verlegd naar de afnemer (art. 196 btw-richtlijn).', 8, false, $mut );
			}
		}
		$y += $th + 16;

		$note = trim( (string) $order->get_customer_note() );
		if ( $note && $y < MDO_Pdf::H - 110 ) {
			$p->text( $L + 2, $y + 4, 'Opmerking', 8.5, true, $mut );
			$y += 17;
			foreach ( array_slice( MDO_Pdf::wrap( $note, $W, 9 ), 0, 4 ) as $w ) {
				$p->text( $L + 2, $y, $w, 9, false, '40434A' );
				$y += 12;
			}
		}

		// Goed om te weten (offerte) + verwijzing naar de algemene voorwaarden (beide)
		$facts = array();
		if ( $quote ) {
			$printed = false;
			$later   = false;
			foreach ( $order->get_items() as $item ) {
				$cfg = $item->get_meta( '_mdo_config' );
				if ( is_array( $cfg ) && ! empty( $cfg['prints'] ) ) {
					$printed = true;
				}
				foreach ( $item->get_formatted_meta_data( '_', true ) as $m ) {
					if ( false !== stripos( wp_strip_all_tags( $m->display_value ), 'logo volgt later' ) ) {
						$later = true;
					}
				}
			}
			if ( $valid && empty( $expired ) ) {
				$facts[] = 'Deze offerte is geldig tot en met ' . date_i18n( 'j F Y', strtotime( $valid ) ) . '. Prijzen zijn inclusief bedrukking en instelkosten.';
			}
			if ( $later ) {
				$facts[] = 'Je logo hebben we nog niet. Upload het via de link hieronder (liefst als pdf, ai, eps of svg) of mail het naar ' . ( $me['email'] ? $me['email'] : 'ons' ) . '.';
			}
			if ( $printed ) {
				$facts[] = 'Na akkoord krijg je eerst een digitale drukproef. We drukken pas als jij die hebt goedgekeurd.';
				$qn = trim( (string) MDO_Settings::get( 'qty_note' ) );
				if ( $qn ) {
					$facts[] = $qn;
				}
			}

		}
		$tid  = function_exists( 'wc_terms_and_conditions_page_id' ) ? (int) wc_terms_and_conditions_page_id() : 0;
		$turl = $tid ? get_permalink( $tid ) : '';
		if ( $facts || $turl ) {
			$need = 24 + count( $facts ) * 13 + ( $turl ? 16 : 0 ) + ( ! empty( $later ) ? 30 : 0 );
			if ( $y + $need > MDO_Pdf::H - 70 ) {
				$footer();
				$p->add_page();
				self::decorate( $p, false );
				$y = 40;
			}
			if ( $facts ) {
				$p->text( $L + 2, $y + 4, 'Goed om te weten', 9, true, $acc );
				$y += 18;
				foreach ( $facts as $f ) {
					$p->rrect( $L + 3, $y - 6, 5, 5, 2.5, $acc );
					foreach ( MDO_Pdf::wrap( $f, $W - 20, 8.5 ) as $w ) {
						$p->text( $L + 14, $y, $w, 8.5, false, '40434A' );
						$y += 11.5;
					}
					$y += 2;
				}
				$y += 4;
				if ( ! empty( $later ) && class_exists( 'MDO_Orderedit' ) ) {
					$p->rrect( $L + 2, $y - 4, 150, 24, 12, $acc );
					$p->text( $L + 77, $y + 12, 'Logo uploaden  ›', 10, true, 'FFFFFF', 'C' );
					$p->link( $L + 2, $y - 4, 150, 24, MDO_Orderedit::upload_url( $order ) );
					$y += 30;
				}
			}
			if ( $turl ) {
				$short = preg_replace( '#^https?://(www\.)?#', '', untrailingslashit( $turl ) );
				$pre   = $quote ? 'Op deze offerte zijn onze algemene voorwaarden van toepassing: ' : 'Op deze bestelling zijn onze algemene voorwaarden van toepassing: ';
				$p->text( $L + 2, $y + 4, $pre, 8.5, false, $mut );
				$lx = $L + 2 + MDO_Pdf::width( $pre, 8.5 );
				$p->text( $lx, $y + 4, $short, 8.5, true, $acc );
				$p->link( $lx, $y - 6, MDO_Pdf::width( $short, 8.5, true ), 13, $turl );
				$y += 16;
			}
		}

		$footer();
		return $p->output();
	}
}
