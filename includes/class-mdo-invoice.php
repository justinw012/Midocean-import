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
	}

	public static function available( $order ) {
		return $order && is_a( $order, 'WC_Order' ) && $order->is_paid() && $order->get_total() > 0;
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
		return add_query_arg( array( 'mdo_invoice' => $order->get_id(), 'key' => $order->get_order_key() ), home_url( '/' ) );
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
		if ( self::quote_available( $order ) ) {
			echo '<p class="form-field form-field-wide"><a class="button" target="_blank" href="' . esc_url( self::quote_url( $order ) ) . '">Offerte (pdf)</a></p>';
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

	/** De factuur als pdf. */
	public static function pdf( $order, $quote = false ) {
		$p   = new MDO_Pdf();
		$me  = self::seller();
		$L   = 48;
		$R   = MDO_Pdf::W - 48;
		$acc = '6123E0';
		$mut = '6B6880';
		$p->add_page();

		// Kop
		$p->rect( 0, 0, MDO_Pdf::W, 6, $acc );
		$p->text( $L, 60, strtoupper( $me['web'] ? $me['web'] : $me['name'] ), 20, true, $acc );
		$y = 78;
		foreach ( array_merge( array( $me['name'] ), $me['lines'] ) as $l ) {
			$p->text( $L, $y, $l, 9, false, $mut );
			$y += 12;
		}
		foreach ( array_filter( array( $me['email'], $me['phone'], $me['kvk'] ? 'KvK ' . $me['kvk'] : '', $me['btw'] ? 'Btw ' . $me['btw'] : '' ) ) as $l ) {
			$p->text( $L, $y, $l, 9, false, $mut );
			$y += 12;
		}
		$p->text( $R, 60, $quote ? 'Offerte' : 'Factuur', 24, true, '16181D', 'R' );
		$paid  = $order->get_date_paid() ? $order->get_date_paid() : $order->get_date_created();
		$idate = $order->get_meta( '_mdo_invoice_date' ) ? strtotime( $order->get_meta( '_mdo_invoice_date' ) ) : ( $paid ? $paid->getTimestamp() : time() );
		$created = $order->get_date_created() ? date_i18n( 'j F Y', $order->get_date_created()->getTimestamp() ) : '';
		$meta    = $quote ? array(
			'Offertenummer' => '#' . $order->get_order_number(),
			'Datum'         => $created,
		) : array(
			'Factuurnummer' => (string) $order->get_meta( '_mdo_invoice_no' ),
			'Factuurdatum'  => date_i18n( 'j F Y', $idate ),
			'Bestelnummer'  => '#' . $order->get_order_number(),
			'Besteldatum'   => $created,
		);
		$yy = 84;
		foreach ( $meta as $k => $v ) {
			$p->text( $R - 120, $yy, $k, 9, false, $mut, 'R' );
			$p->text( $R, $yy, $v, 9, true, '16181D', 'R' );
			$yy += 13;
		}

		// Adressen
		$y   = max( $y, $yy ) + 22;
		$bil = self::address( $order, 'billing' );
		$shp = $order->has_shipping_address() ? self::address( $order, 'shipping' ) : array();
		$p->text( $L, $y, 'Factuuradres', 9, true, $acc );
		if ( $shp && $shp !== $bil ) {
			$p->text( 320, $y, 'Afleveradres', 9, true, $acc );
		}
		$y1 = $y + 15;
		foreach ( $bil as $l ) {
			$p->text( $L, $y1, $l, 10 );
			$y1 += 13;
		}
		$vat = self::vat_number( $order );
		if ( $vat ) {
			$p->text( $L, $y1, 'Btw-nummer: ' . $vat, 9, false, $mut );
			$y1 += 13;
		}
		$y2 = $y + 15;
		if ( $shp && $shp !== $bil ) {
			foreach ( $shp as $l ) {
				$p->text( 320, $y2, $l, 10 );
				$y2 += 13;
			}
		}
		$y = max( $y1, $y2 ) + 20;

		// Tabel
		$cols = array( 'qty' => 330, 'unit' => 410, 'vat' => 455, 'tot' => $R );
		$head = function ( $y ) use ( $p, $L, $R, $cols ) {
			$p->rect( $L, $y, $R - $L, 24, 'F3EFFC' );
			$p->text( $L + 10, $y + 16, 'Omschrijving', 9, true );
			$p->text( $cols['qty'], $y + 16, 'Aantal', 9, true, '16181D', 'R' );
			$p->text( $cols['unit'], $y + 16, 'Stukprijs', 9, true, '16181D', 'R' );
			$p->text( $cols['vat'], $y + 16, 'Btw', 9, true, '16181D', 'R' );
			$p->text( $cols['tot'] - 10, $y + 16, 'Bedrag', 9, true, '16181D', 'R' );
			return $y + 24;
		};
		$p->text( $R, $y - 6, 'Bedragen exclusief btw', 8, false, $mut, 'R' );
		$y      = $head( $y );
		$rows   = array();
		foreach ( $order->get_items() as $item ) {
			$qty  = max( 1, (int) $item->get_quantity() );
			$net  = (float) $item->get_total();
			$tax  = (float) $item->get_total_tax();
			$sub  = array();
			foreach ( $item->get_formatted_meta_data( '_', true ) as $m ) {
				if ( 0 === stripos( wp_strip_all_tags( $m->display_key ), 'instelkosten' ) ) {
					continue;
				}
				$sub[] = wp_strip_all_tags( $m->display_key ) . ': ' . trim( wp_strip_all_tags( $m->display_value ) );
			}
			$rows[] = array( $item->get_name(), $sub, $qty, $net / $qty, $net, $net > 0 ? round( $tax / $net * 100 ) : 0 );
		}
		foreach ( $order->get_fees() as $fee ) {
			$net    = (float) $fee->get_total();
			$rows[] = array( $fee->get_name(), array(), 1, $net, $net, $net > 0 ? round( (float) $fee->get_total_tax() / $net * 100 ) : 0 );
		}
		foreach ( $order->get_shipping_methods() as $sm ) {
			$net    = (float) $sm->get_total();
			$rows[] = array( 'Verzendkosten' . ( $sm->get_name() && 'Verzendkosten' !== $sm->get_name() ? ' (' . $sm->get_name() . ')' : '' ), array(), 1, $net, $net, $net > 0 ? round( (float) $sm->get_total_tax() / $net * 100 ) : 0 );
		}
		foreach ( $rows as $r ) {
			$name  = MDO_Pdf::wrap( $r[0], 250, 10, true );
			$sub   = array();
			foreach ( $r[1] as $s ) {
				$sub = array_merge( $sub, MDO_Pdf::wrap( $s, 250, 8.5 ) );
			}
			$h = 10 + count( $name ) * 13 + count( $sub ) * 11 + 6;
			if ( $y + $h > MDO_Pdf::H - 150 ) {
				$p->add_page();
				$p->rect( 0, 0, MDO_Pdf::W, 6, $acc );
				$y = $head( 50 );
			}
			$ty = $y + 17;
			foreach ( $name as $i => $l ) {
				$p->text( $L + 10, $ty, $l, 10, true );
				$ty += 13;
			}
			foreach ( $sub as $l ) {
				$p->text( $L + 10, $ty - 1, $l, 8.5, false, $mut );
				$ty += 11;
			}
			$p->text( $cols['qty'], $y + 17, number_format_i18n( $r[2] ), 10, false, '16181D', 'R' );
			$p->text( $cols['unit'], $y + 17, self::unit( $r[3] ), 10, false, '16181D', 'R' );
			$p->text( $cols['vat'], $y + 17, $r[5] . '%', 10, false, $mut, 'R' );
			$p->text( $cols['tot'] - 10, $y + 17, self::eur( $r[4] ), 10, false, '16181D', 'R' );
			$y += $h;
			$p->line( $L, $y, $R, $y );
		}

		// Totalen
		if ( $y > MDO_Pdf::H - 200 ) {
			$p->add_page();
			$p->rect( 0, 0, MDO_Pdf::W, 6, $acc );
			$y = 50;
		}
		$y    += 22;
		$net   = (float) $order->get_total() - (float) $order->get_total_tax();
		$tl    = $R - 160;
		$p->text( $tl, $y, 'Totaal exclusief btw', 10, false, $mut );
		$p->text( $R - 10, $y, self::eur( $net ), 10, false, '16181D', 'R' );
		foreach ( $order->get_tax_totals() as $t ) {
			$y += 16;
			$label = preg_replace( '/\s*\(.*$/', '', wp_strip_all_tags( $t->label ) );
			$rate  = $net > 0 ? round( (float) $t->amount / $net * 100 ) : 0;
			$p->text( $tl, $y, 'Btw' . ( $rate ? ' ' . $rate . '%' : '' ), 10, false, $mut );
			$p->text( $R - 10, $y, self::eur( $t->amount ), 10, false, '16181D', 'R' );
		}
		if ( ! $order->get_tax_totals() && $vat ) {
			$y += 16;
			$p->text( $tl, $y, 'Btw verlegd', 10, false, $mut );
			$p->text( $R - 10, $y, self::eur( 0 ), 10, false, '16181D', 'R' );
		}
		$y += 12;
		$p->rect( $tl - 12, $y, $R - $tl + 12, 30, '6123E0' );
		$p->text( $tl, $y + 20, 'Totaal', 12, true, 'FFFFFF' );
		$p->text( $R - 10, $y + 20, self::eur( $order->get_total() ), 12, true, 'FFFFFF', 'R' );
		$y += 48;
		if ( $quote ) {
			$p->text( $L, $y, 'Akkoord?', 11, true, $acc );
			$y += 15;
			$txt = class_exists( 'MDO_Quote' ) && MDO_Quote::SENT === $order->get_status()
				? 'Betaal de offerte via de link in de e-mail of in Mijn account op ' . $me['web'] . '. Daarna gaan we voor je aan de slag.'
				: 'We bekijken je aanvraag en sturen je de offerte met een betaallink. Je betaalt pas als je akkoord bent.';
			foreach ( MDO_Pdf::wrap( $txt, $R - $L, 9.5 ) as $l ) {
				$p->text( $L, $y, $l, 9.5, false, '40434A' );
				$y += 13;
			}
			$note = trim( (string) $order->get_customer_note() );
			if ( $note ) {
				$y += 6;
				$p->text( $L, $y, 'Opmerking', 9, true, $mut );
				$y += 13;
				foreach ( MDO_Pdf::wrap( $note, $R - $L, 9 ) as $l ) {
					$p->text( $L, $y, $l, 9, false, $mut );
					$y += 12;
				}
			}
			$fy = MDO_Pdf::H - 52;
			$p->line( $L, $fy - 16, $R, $fy - 16 );
			$p->text( MDO_Pdf::W / 2, $fy, 'Bedankt voor je aanvraag!', 10, true, $acc, 'C' );
			$foot = implode( '  ·  ', array_filter( array( $me['name'], $me['email'], $me['phone'], $me['kvk'] ? 'KvK ' . $me['kvk'] : '', $me['btw'] ? 'Btw ' . $me['btw'] : '' ) ) );
			$p->text( MDO_Pdf::W / 2, $fy + 14, $foot, 8, false, $mut, 'C' );
			return $p->output();
		}
		$pm   = wp_strip_all_tags( $order->get_payment_method_title() );
		$paid = $order->get_date_paid();
		$p->text( $R - 10, $y, 'Betaald' . ( $paid ? ' op ' . date_i18n( 'j F Y', $paid->getTimestamp() ) : '' ) . ( $pm ? ' via ' . $pm : '' ) . '.', 9, false, '14804A', 'R' );
		if ( ! $order->get_tax_totals() && $vat ) {
			$y += 14;
			$p->text( $R - 10, $y, 'Btw verlegd naar de afnemer (art. 196 btw-richtlijn).', 9, false, $mut, 'R' );
		}

		// Voet
		$fy = MDO_Pdf::H - 52;
		$p->line( $L, $fy - 16, $R, $fy - 16 );
		$p->text( MDO_Pdf::W / 2, $fy, 'Bedankt voor je bestelling!', 10, true, $acc, 'C' );
		$foot = implode( '  ·  ', array_filter( array( $me['name'], $me['email'], $me['phone'], $me['kvk'] ? 'KvK ' . $me['kvk'] : '', $me['btw'] ? 'Btw ' . $me['btw'] : '' ) ) );
		$p->text( MDO_Pdf::W / 2, $fy + 14, $foot, 8, false, $mut, 'C' );
		return $p->output();
	}
}
