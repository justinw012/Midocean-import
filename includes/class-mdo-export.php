<?php
/**
 * Export van de Midocean-productfeed (alle producten, ook niet-geïmporteerde) als CSV, voor analyse.
 * Bevat alleen productgegevens: geen klanten, bestellingen of API-sleutel.
 */
defined( 'ABSPATH' ) || exit;

class MDO_Export {
	public static function init() {
		add_action( 'admin_post_mdo_export', array( __CLASS__, 'run' ) );
		add_action( 'admin_post_mdo_export_labels', array( __CLASS__, 'labels' ) );
	}

	public static function labels_url() {
		return wp_nonce_url( admin_url( 'admin-post.php?action=mdo_export_labels' ), 'mdo_export_labels' );
	}

	/** Alle drukposities, onbekende woorden en technieken met de automatische en eigen vertaling. */
	public static function labels() {
		if ( ! current_user_can( 'manage_woocommerce' ) || ! check_admin_referer( 'mdo_export_labels' ) ) {
			wp_die( 'Geen toegang.' );
		}
		list( $pos, $tech ) = MDO_Admin::seen();
		$own_pos  = get_option( MDO_Printdata::LABELS_OPTION, array() );
		$own_tech = get_option( 'mdo_technique_labels', array() );
		$tech_nl  = get_option( 'mdo_technique_names', array() );
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="promofun-vertalingen-' . gmdate( 'Y-m-d' ) . '.csv"' );
		$out = fopen( 'php://output', 'w' );
		fwrite( $out, "\xEF\xBB\xBF" );
		fputcsv( $out, array( 'soort', 'midocean', 'automatisch', 'zekerheid', 'toelichting', 'eigen_vertaling', 'gebruikt', 'voorbeeldproducten' ), ';' );
		foreach ( $pos as $id ) {
			$ex = MDO_Printdata::explain( $id );
			fputcsv( $out, array( 'drukpositie', $id, MDO_Printdata::auto_label( $id ), $ex['status'], implode( ' | ', $ex['notes'] ), $own_pos[ $id ] ?? '', MDO_Printdata::label( $id ), implode( ' ', MDO_Admin::used_codes( 'pos', $id ) ) ), ';' );
		}
		foreach ( MDO_Printdata::unknown_words( $pos ) as $w => $info ) {
			fputcsv( $out, array( 'onbekend woord', $w, '', 'onbekend', $info['count'] . ' posities', '', '', $info['example'] ), ';' );
		}
		foreach ( MDO_Printdata::own_words() as $w => $nl ) {
			fputcsv( $out, array( 'eigen woord', $w, '', 'eigen', '', $nl, $nl, '' ), ';' );
		}
		foreach ( $tech as $id ) {
			fputcsv( $out, array( 'techniek', $id, $tech_nl[ $id ] ?? '', '', '', $own_tech[ $id ] ?? '', ( $own_tech[ $id ] ?? '' ) ?: ( $tech_nl[ $id ] ?? '' ), implode( ' ', MDO_Admin::used_codes( 'tech', $id ) ) ), ';' );
		}
		fclose( $out );
		exit;
	}

	public static function url() {
		return wp_nonce_url( admin_url( 'admin-post.php?action=mdo_export' ), 'mdo_export' );
	}

	public static function available() {
		return file_exists( MDO_Settings::cache_dir() . 'products.json' );
	}

	public static function run() {
		if ( ! current_user_can( 'manage_woocommerce' ) || ! check_admin_referer( 'mdo_export' ) ) {
			wp_die( 'Geen toegang.' );
		}
		$f = MDO_Settings::cache_dir() . 'products.json';
		if ( ! file_exists( $f ) ) {
			wp_die( 'Nog geen productfeed op de server. Klik eerst op "Nu alles bijwerken" of "Categorieën ophalen" en probeer het daarna opnieuw.' );
		}
		@set_time_limit( 600 ); // phpcs:ignore
		global $wpdb;
		$wc = array();
		foreach ( $wpdb->get_results( "SELECT pm.meta_value AS code, p.ID, p.post_status FROM {$wpdb->postmeta} pm JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE pm.meta_key = '_mdo_master_code' AND p.post_type = 'product'" ) as $r ) { // phpcs:ignore
			$wc[ strtoupper( $r->code ) ] = array( (int) $r->ID, $r->post_status );
		}
		$s     = MDO_Settings::all();
		$extra = MDO_Sync::extra_codes();
		$start = MDO_Json_Stream::find_array_start( $f );
		if ( false === $start ) {
			$start = MDO_Json_Stream::find_array_start( $f, 'products' );
		}
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="midocean-producten-' . gmdate( 'Y-m-d' ) . '.csv"' );
		$out = fopen( 'php://output', 'w' );
		fwrite( $out, "\xEF\xBB\xBF" ); // Excel herkent UTF-8
		fputcsv( $out, array( 'master_code', 'naam', 'korte_omschrijving', 'lange_omschrijving', 'commercieel', 'materiaal', 'afmetingen', 'gewicht', 'categorie', 'varianten', 'kleuren', 'maten', 'status_midocean', 'uit_assortiment', 'categorie_geimporteerd', 'categorie_verborgen', 'los_artikelnummer', 'in_winkel', 'wc_status', 'wc_id' ), ';' );
		$offset = $start;
		do {
			$r      = MDO_Json_Stream::each( $f, $offset, time() + 60, function ( $raw ) use ( $out, $wc, $s, $extra ) {
				$p = MDO_Normalize::product( $raw );
				if ( ! $p['master_code'] || ! $p['variants'] ) {
					return;
				}
				$v0     = $p['variants'][0];
				$code   = strtoupper( $p['master_code'] );
				$colors = array_unique( array_filter( wp_list_pluck( $p['variants'], 'color_name' ) ) );
				$sizes  = array_unique( array_filter( wp_list_pluck( $p['variants'], 'size' ) ) );
				$plc    = array_unique( array_filter( wp_list_pluck( $p['variants'], 'plc' ) ) );
				$disc   = array_filter( wp_list_pluck( $p['variants'], 'discontinued' ) );
				$clean  = function ( $t ) {
					return trim( preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( (string) $t ) ) ) );
				};
				fputcsv( $out, array(
					$p['master_code'],
					$clean( $p['name'] ),
					$clean( $p['short'] ),
					$clean( $p['long'] ),
					$clean( $p['commercial'] ),
					$clean( $p['material'] ),
					$clean( $p['dimensions'] ),
					$p['weight'],
					$v0['category'],
					count( $p['variants'] ),
					implode( ', ', $colors ),
					implode( ', ', $sizes ),
					implode( ', ', $plc ),
					$disc && count( $disc ) === count( $p['variants'] ) ? min( $disc ) : '',
					MDO_Sync::in_list( $v0['category'], $s['categories'] ) ? 'ja' : 'nee',
					MDO_Sync::in_list( $v0['category'], $s['hidden_categories'] ) ? 'ja' : 'nee',
					isset( $extra[ $code ] ) ? 'ja' : 'nee',
					isset( $wc[ $code ] ) ? 'ja' : 'nee',
					$wc[ $code ][1] ?? '',
					$wc[ $code ][0] ?? '',
				), ';' );
			} );
			$offset = $r['offset'];
		} while ( ! $r['done'] );
		fclose( $out );
		exit;
	}
}
