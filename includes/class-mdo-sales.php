<?php
/**
 * Verkoopscore: per product wat er echt mee gebeurd is (offertes, betaalde bestellingen, aantallen), uit de eigen bestellingen.
 * Het zegt niets over producten die nog nooit zijn aangevraagd; daarom staan die apart ("nog niets") en wordt er niets geschat.
 * Eigen menu "Verkoopscore" onder PromoFun; verbergen gaat op dezelfde manier als bij Assortiment.
 */
defined( 'ABSPATH' ) || exit;

class MDO_Sales {
	const SLUG = 'mdo-sales';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 65 );
		add_action( 'admin_post_mdo_sales_hide', array( __CLASS__, 'hide' ) );
	}

	public static function menu() {
		add_menu_page( 'Verkoopscore', 'Verkoopscore', 'manage_woocommerce', self::SLUG, array( __CLASS__, 'page' ), 'dashicons-chart-bar', 5 );
	}

	/** [ product_id => [ paid_orders, paid_qty, quotes, quote_qty, last ] ] uit alle bestellingen en offertes. */
	public static function stats() {
		$out  = array();
		$page = 1;
		do {
			$ids = wc_get_orders( array( 'limit' => 200, 'paged' => $page, 'return' => 'ids', 'status' => array_keys( wc_get_order_statuses() ), 'orderby' => 'date', 'order' => 'DESC' ) );
			foreach ( $ids as $oid ) {
				$o = wc_get_order( $oid );
				if ( ! $o || $o->has_status( array( 'cancelled', 'failed', 'refunded', 'trash', 'checkout-draft', 'auto-draft' ) ) ) {
					continue;
				}
				$paid = $o->has_status( array( 'processing', 'completed', 'on-hold' ) ) || $o->get_date_paid();
				$ts   = $o->get_date_created() ? $o->get_date_created()->getTimestamp() : 0;
				$seen = array();
				foreach ( $o->get_items() as $it ) {
					$pid = (int) $it->get_product_id();
					if ( ! $pid ) {
						continue;
					}
					$r = $out[ $pid ] ?? array( 'paid' => 0, 'paid_qty' => 0, 'quotes' => 0, 'quote_qty' => 0, 'last' => 0 );
					if ( $paid ) {
						$r['paid_qty'] += (int) $it->get_quantity();
						$r['paid']     += isset( $seen[ $pid ] ) ? 0 : 1;
					} else {
						$r['quote_qty'] += (int) $it->get_quantity();
						$r['quotes']    += isset( $seen[ $pid ] ) ? 0 : 1;
					}
					$r['last']     = max( $r['last'], $ts );
					$seen[ $pid ]  = 1;
					$out[ $pid ]   = $r;
				}
			}
			$page++;
		} while ( 200 === count( $ids ) && $page < 60 );
		return $out;
	}

	public static function page() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$st   = self::stats();
		$cat  = absint( $_GET['cat'] ?? 0 ); // phpcs:ignore
		$show = sanitize_key( $_GET['show'] ?? 'sold' ); // phpcs:ignore
		$args = array( 'post_type' => 'product', 'post_status' => 'publish', 'posts_per_page' => 1500, 'fields' => 'ids', 'no_found_rows' => true );
		if ( $cat ) {
			$args['tax_query'] = array( array( 'taxonomy' => 'product_cat', 'field' => 'term_id', 'terms' => $cat ) ); // phpcs:ignore
		}
		$rows = array();
		foreach ( get_posts( $args ) as $id ) {
			$s    = $st[ $id ] ?? array( 'paid' => 0, 'paid_qty' => 0, 'quotes' => 0, 'quote_qty' => 0, 'last' => 0 );
			$none = ! $s['paid'] && ! $s['quotes'];
			if ( ( 'sold' === $show && $none ) || ( 'none' === $show && ! $none ) ) {
				continue;
			}
			$p = wc_get_product( $id );
			if ( ! $p ) {
				continue;
			}
			$terms = wp_get_post_terms( $id, 'product_cat', array( 'fields' => 'names' ) );
			$rows[] = array( 'id' => $id, 'name' => html_entity_decode( $p->get_name() ), 's' => $s, 'cat' => is_wp_error( $terms ) ? '' : implode( ', ', $terms ), 'img' => wp_get_attachment_image_url( $p->get_image_id(), 'thumbnail' ), 'hidden' => 'hidden' === $p->get_catalog_visibility(), 'rel' => (string) $p->get_meta( '_mdo_release' ) );
		}
		usort( $rows, function ( $a, $b ) {
			return array( $b['s']['paid'], $b['s']['paid_qty'], $b['s']['quotes'], $b['s']['quote_qty'] ) <=> array( $a['s']['paid'], $a['s']['paid_qty'], $a['s']['quotes'], $a['s']['quote_qty'] );
		} );
		$cats = get_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => true, 'parent' => 0 ) );
		echo '<div class="wrap"><h1>Verkoopscore</h1><p>Wat er per product echt gebeurd is in je eigen bestellingen en offertes. Dit is geen schatting: producten die nog nooit zijn aangevraagd staan onder "Nog niets", daar valt niets over te zeggen.</p>';
		echo '<form method="get" style="margin:10px 0"><input type="hidden" name="page" value="' . esc_attr( self::SLUG ) . '"><select name="show">';
		foreach ( array( 'sold' => 'Met bestellingen of offertes', 'none' => 'Nog niets (nooit aangevraagd)', 'all' => 'Alles' ) as $k => $l ) {
			echo '<option value="' . esc_attr( $k ) . '"' . selected( $show, $k, false ) . '>' . esc_html( $l ) . '</option>';
		}
		echo '</select> <select name="cat"><option value="0">Alle categorieën</option>';
		foreach ( is_wp_error( $cats ) ? array() : $cats as $t ) {
			echo '<option value="' . (int) $t->term_id . '"' . selected( $cat, $t->term_id, false ) . '>' . esc_html( html_entity_decode( $t->name ) ) . '</option>';
		}
		echo '</select> <button class="button">Tonen</button></form>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="mdo_sales_hide">';
		wp_nonce_field( 'mdo_sales_hide' );
		echo '<table class="widefat striped" style="max-width:1100px"><thead><tr><th style="width:26px"></th><th>Product</th><th>Categorie</th><th>Betaald (bestellingen / stuks)</th><th>Offertes (aanvragen / stuks)</th><th>Laatst</th></tr></thead><tbody>';
		if ( ! $rows ) {
			echo '<tr><td colspan="6">Niets gevonden.</td></tr>';
		}
		foreach ( array_slice( $rows, 0, 400 ) as $r ) {
			echo '<tr><td><input type="checkbox" name="ids[]" value="' . (int) $r['id'] . '"></td><td>' . ( $r['img'] ? '<img src="' . esc_url( $r['img'] ) . '" style="width:36px;height:36px;object-fit:cover;vertical-align:middle;margin-right:8px;border-radius:6px">' : '' ) .
				'<a href="' . esc_url( get_edit_post_link( $r['id'] ) ) . '">' . esc_html( $r['name'] ) . '</a>' . ( $r['hidden'] ? ' <em>(verborgen)</em>' : '' ) . '</td><td>' . esc_html( $r['cat'] ) . '</td><td>' .
				( $r['s']['paid'] ? (int) $r['s']['paid'] . ' / ' . (int) $r['s']['paid_qty'] : '–' ) . '</td><td>' . ( $r['s']['quotes'] ? (int) $r['s']['quotes'] . ' / ' . (int) $r['s']['quote_qty'] : '–' ) . '</td><td>' . ( $r['s']['last'] ? esc_html( date_i18n( 'j M Y', $r['s']['last'] ) ) : '–' ) . '</td></tr>';
		}
		echo '</tbody></table>';
		if ( count( $rows ) > 400 ) {
			echo '<p class="description">Eerste 400 van ' . count( $rows ) . ' getoond; kies een categorie om te verfijnen.</p>';
		}
		echo '<p><button class="button" name="do" value="hide" onclick="return confirm(\'Geselecteerde producten verbergen in de winkel?\')">Verberg geselecteerde</button> <button class="button" name="do" value="show">Toon geselecteerde weer</button></p></form></div>';
		if ( ! empty( $_GET['done'] ) ) { // phpcs:ignore
			echo '<div class="notice notice-success"><p>' . (int) $_GET['done'] . ' producten aangepast.</p></div>'; // phpcs:ignore
		}
	}

	public static function hide() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( 'Geen toegang' );
		}
		check_admin_referer( 'mdo_sales_hide' );
		$hide = 'hide' === ( $_POST['do'] ?? '' ); // phpcs:ignore
		$n    = 0;
		foreach ( array_map( 'absint', (array) ( $_POST['ids'] ?? array() ) ) as $id ) { // phpcs:ignore
			$p = wc_get_product( $id );
			if ( ! $p ) {
				continue;
			}
			if ( $hide ) {
				$p->update_meta_data( MDO_Curate::META, 1 );
				$p->set_catalog_visibility( 'hidden' );
			} else {
				$p->delete_meta_data( MDO_Curate::META );
				if ( ! $p->get_meta( '_mdo_hidden' ) ) {
					$p->set_catalog_visibility( 'visible' );
				}
			}
			$p->save();
			$n++;
		}
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::SLUG . '&done=' . $n ) );
		exit;
	}
}
