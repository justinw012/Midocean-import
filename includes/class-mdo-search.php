<?php
/**
 * Zoeken met suggesties: tijdens het typen verschijnen categorieën (met filters, bijv. "Mokken · zwart"),
 * producten met foto en prijs, en "Alle resultaten". Werkt op elk zoekveld van de site (name="s").
 * Gegevens via ?mdo_suggest=… op de eigen site (zelfde toegang als de pagina's).
 */

defined( 'ABSPATH' ) || exit;

class MDO_Search {

	/** Woorden die een filter betekenen (shop-adres ?druk=… / ?gerecycled=1). */
	const TECH = array(
		'gravure' => 'eng', 'graveren' => 'eng', 'laser' => 'eng', 'gegraveerd' => 'eng',
		'full colour' => 'fc', 'fullcolour' => 'fc', 'full color' => 'fc', 'kleurendruk' => 'fc', 'foto' => 'fc',
		'zeefdruk' => 'scr', 'tampondruk' => 'scr', 'borduren' => 'emb', 'geborduurd' => 'emb', 'rondom' => 'wrap', '360' => 'wrap',
	);
	const TECH_LABEL = array( 'eng' => 'gravure', 'fc' => 'full colour', 'scr' => 'zeef-/tampondruk', 'emb' => 'borduren', 'wrap' => 'rondom bedrukt' );

	public static function init() {
		// Zoeken zonder post_type (bijv. het zoekveld in het mobiele menu van het thema) gaf de
		// blogweergave van het thema. Altijd naar de productzoekpagina.
		add_action( 'template_redirect', function () {
			if ( is_admin() || ! is_search() || isset( $_GET['post_type'] ) || ! function_exists( 'wc_get_page_permalink' ) ) { // phpcs:ignore
				return;
			}
			wp_safe_redirect( add_query_arg( array( 's' => get_search_query( false ), 'post_type' => 'product' ), home_url( '/' ) ), 302 );
			exit;
		}, 1 );
		if ( is_admin() ) {
			return;
		}
		add_action( 'pre_get_posts', array( __CLASS__, 'sku_query' ), 5 );
		add_action( 'template_redirect', array( __CLASS__, 'sku_redirect' ), 2 );
		add_action( 'wp', array( __CLASS__, 'maybe_json' ), 1 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'assets' ) );
	}

	/**
	 * Zoeken op artikelnummer (Midocean-nummer, bijv. MO8973 of MO8973-03): de producten met die code (ook via een variant).
	 */
	public static function sku_ids( $q ) {
		$q = strtoupper( trim( (string) $q ) );
		if ( ! preg_match( '/^[A-Z]{1,4}\s?-?\d{3,6}(-\d{1,3})?$/', $q ) ) {
			return array();
		}
		$q = str_replace( ' ', '', $q );
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( // phpcs:ignore
			"SELECT p.ID, p.post_type, p.post_parent FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID = m.post_id
			 WHERE m.meta_key = '_sku' AND ( m.meta_value = %s OR m.meta_value LIKE %s ) AND p.post_status = 'publish' LIMIT 60",
			$q, $wpdb->esc_like( $q ) . '%'
		) );
		$ids = array();
		foreach ( $rows as $r ) {
			$id = 'product_variation' === $r->post_type ? (int) $r->post_parent : (int) $r->ID;
			if ( $id && 'publish' === get_post_status( $id ) ) {
				$ids[ $id ] = $id;
			}
		}
		return array_values( $ids );
	}

	/** Zoekpagina: op artikelnummer de juiste producten tonen in plaats van "niets gevonden". */
	public static function sku_query( $wq ) {
		if ( ! $wq->is_main_query() || ! $wq->is_search() ) {
			return;
		}
		$ids = self::sku_ids( $wq->get( 's' ) );
		if ( $ids ) {
			$wq->set( 'post__in', $ids );
			$wq->set( 'mdo_sku_s', $wq->get( 's' ) );
			$wq->set( 's', '' );
			$wq->set( 'post_type', 'product' );
		}
	}

	/** Precies één product met dat nummer: meteen naar het product. */
	public static function sku_redirect() {
		if ( ! is_search() && ! get_query_var( 'mdo_sku_s' ) ) {
			return;
		}
		global $wp_query;
		if ( $wp_query->get( 'mdo_sku_s' ) && 1 === (int) $wp_query->found_posts && ! empty( $wp_query->posts[0] ) ) {
			wp_safe_redirect( get_permalink( $wp_query->posts[0] ), 302 );
			exit;
		}
	}

	public static function assets() {
		wp_enqueue_script( 'mdo-search', MDO_URL . 'assets/search.js', array(), MDO_VERSION, true );
		wp_localize_script( 'mdo-search', 'MDO_SEARCH', array(
			'url'  => home_url( '/' ),
			'shop' => function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) : home_url( '/' ),
		) );
		wp_enqueue_style( 'mdo-brand', MDO_URL . 'assets/brand.css', array(), MDO_VERSION );
	}

	public static function maybe_json() {
		if ( ! isset( $_GET['mdo_suggest'] ) ) {
			return;
		}
		$q = mb_substr( trim( sanitize_text_field( wp_unslash( $_GET['mdo_suggest'] ) ) ), 0, 60 );
		nocache_headers();
		wp_send_json( self::suggest( $q ) );
	}

	private static function norm( $s ) {
		return mb_strtolower( remove_accents( $s ) );
	}

	public static function suggest( $q ) {
		$out = array( 'cats' => array(), 'products' => array(), 'q' => $q );
		if ( mb_strlen( $q ) < 2 ) {
			return $out;
		}
		$text  = ' ' . self::norm( $q ) . ' ';
		$extra = array();
		$label = array();

		// Filterwoorden eruit halen: kleur, bedrukking, gerecycled.
		foreach ( self::TECH as $w => $k ) {
			if ( preg_match( '/(?<![a-z])' . preg_quote( $w, '/' ) . '(?![a-z])/', $text ) ) {
				$extra['druk'] = $k;
				$label[]       = self::TECH_LABEL[ $k ];
				$text          = str_replace( $w, ' ', $text );
			}
		}
		if ( preg_match( '/(?<![a-z])(gerecycled|gerecyclede|recycled|duurzaam|duurzame)(?![a-z])/', $text, $m ) ) {
			$extra['gerecycled'] = '1';
			$label[]             = 'gerecycled';
			$text                = str_replace( $m[1], ' ', $text );
		}
		foreach ( MDO_Filter::GROUPS as $key => $g ) {
			// Ook bijvoeglijke vorm: zwarte, witte, blauwe, rode, groene …
			$forms = array( $key, $key . 'e', rtrim( $key, 'd' ) . 'de', mb_strtolower( $g[0] ) );
			if ( 'wit' === $key ) {
				$forms[] = 'witte';
			}
			if ( 'rood' === $key ) {
				$forms[] = 'rode';
			}
			foreach ( array_unique( $forms ) as $f ) {
				if ( preg_match( '/(?<![a-z])' . preg_quote( $f, '/' ) . '(?![a-z])/', $text ) ) {
					$extra['kleur'] = $key;
					$label[]        = mb_strtolower( $g[0] );
					$text           = preg_replace( '/(?<![a-z])' . preg_quote( $f, '/' ) . '(?![a-z])/', ' ', $text );
					break 2;
				}
			}
		}
		$rest = trim( preg_replace( '/\s+/', ' ', $text ) );

		// Categorieën die op de (overgebleven) woorden lijken; bij lege rest de hele winkel met filter.
		$cats = array();
		if ( '' !== $rest ) {
			$words = array_filter( explode( ' ', $rest ), function ( $w ) {
				return mb_strlen( $w ) >= 3;
			} );
			$seen  = array();
			foreach ( $words ?: array( $rest ) as $w ) {
				$stem  = preg_replace( '/(en|s)$/', '', $w ); // mokken → mok, flessen → fless
				$stem  = mb_strlen( $stem ) >= 3 ? $stem : $w;
				$terms = get_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => true, 'name__like' => $stem, 'number' => 6, 'orderby' => 'count', 'order' => 'DESC' ) );
				foreach ( is_wp_error( $terms ) ? array() : $terms as $t ) {
					if ( isset( $seen[ $t->term_id ] ) || in_array( $t->slug, array( 'uncategorized', 'geen-categorie' ), true ) ) {
						continue;
					}
					$seen[ $t->term_id ] = 1;
					$parent              = $t->parent ? get_term( $t->parent, 'product_cat' ) : null;
					$cats[]              = array(
						'name'   => html_entity_decode( $t->name ),
						'parent' => ( $parent && ! is_wp_error( $parent ) ) ? html_entity_decode( $parent->name ) : '',
						'count'  => (int) $t->count,
						'url'    => add_query_arg( $extra, get_term_link( $t ) ),
						'filter' => implode( ', ', $label ),
					);
				}
			}
		} elseif ( $extra && function_exists( 'wc_get_page_permalink' ) ) {
			$cats[] = array( 'name' => 'Alle producten', 'parent' => '', 'count' => 0, 'url' => add_query_arg( $extra, wc_get_page_permalink( 'shop' ) ), 'filter' => implode( ', ', $label ) );
		}
		$out['cats'] = array_slice( $cats, 0, 4 );

		// Producten (zoeken op de woorden zonder de filterwoorden; anders op alles).
		$ids = self::sku_ids( $q );
		$ids = $ids ? array_slice( $ids, 0, 6 ) : get_posts( array(
			'post_type'      => 'product',
			'post_status'    => 'publish',
			's'              => '' !== $rest ? $rest : $q,
			'posts_per_page' => 6,
			'fields'         => 'ids',
			'no_found_rows'  => true,
			'tax_query'      => array( array( 'taxonomy' => 'product_visibility', 'field' => 'name', 'terms' => array( 'exclude-from-search' ), 'operator' => 'NOT IN' ) ),
		) );
		foreach ( $ids as $id ) {
			$p = wc_get_product( $id );
			if ( ! $p ) {
				continue;
			}
			$src   = wp_get_attachment_image_src( $p->get_image_id(), 'woocommerce_gallery_thumbnail' );
			$price = '';
			if ( $p->get_meta( '_mdo_master_code' ) && class_exists( 'MDO_Filter' ) ) {
				$built = 0;
				$row   = MDO_Filter::row( $id, $built );
				if ( $row && empty( $row['x'] ) && ! empty( $row['pr'] ) ) {
					$i     = array_search( 250, MDO_Frontend::TIERS, true );
					$tx    = 'incl' === get_option( 'woocommerce_tax_display_shop' ) ? (float) ( $row['tx'] ?? 1 ) : 1.0;
					$price = 'Vanaf ' . html_entity_decode( wp_strip_all_tags( wc_price( (float) $row['pr'][ $i ] * $tx ) ) ) . ' p/st';
				}
			}
			if ( '' === $price ) {
				$price = html_entity_decode( wp_strip_all_tags( $p->get_price_html() ) );
			}
			$out['products'][] = array(
				'name'  => html_entity_decode( wp_strip_all_tags( $p->get_name() ) ),
				'url'   => get_permalink( $id ),
				'img'   => $src ? $src[0] : '',
				'price' => $price,
			);
		}
		$out['all'] = add_query_arg( array( 's' => $q, 'post_type' => 'product' ), home_url( '/' ) );
		return $out;
	}
}
