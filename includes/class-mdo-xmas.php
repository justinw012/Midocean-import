<?php
/**
 * Kerstmodus: de winkel in kerstkleuren en alleen kerstartikelen.
 * Aan/uit via PromoFun → Kerst. Kerstartikelen = productnaam met een kerstwoord
 * (optioneel ook de omschrijving), plus gekozen categorieën en handmatig toegevoegde producten,
 * min handmatig uitgesloten producten.
 * Beheerders kunnen vooraf kijken met ?mdo_xmas=1 (en ?mdo_xmas=0 om te stoppen).
 */
defined( 'ABSPATH' ) || exit;

class MDO_Xmas {
	const OPT     = 'mdo_xmas';
	const SLUG    = 'mdo-xmas';
	const PREVIEW = 'mdo_xmas_preview';
	const WORDS   = "kerst\nchristmas\nxmas\nx-mas\nrendier\nsneeuwpop\nsneeuwman\nsneeuwvlok\nadvent\nfeestdagen\nsanta";

	private static $busy   = false;
	private static $active = null;

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 62 );
		add_action( 'admin_post_mdo_xmas', array( __CLASS__, 'save' ) );
		add_action( 'admin_init', array( __CLASS__, 'preset_eoy' ) );
		add_action( 'init', array( __CLASS__, 'preview_switch' ) );
		add_action( 'init', array( __CLASS__, 'visitor_switch' ), 5 );
		add_action( 'admin_bar_menu', array( __CLASS__, 'admin_bar' ), 90 );
		add_action( 'admin_post_mdo_xmas_toggle', array( __CLASS__, 'toggle' ) );
		self::cache_vary();
		add_action( 'save_post_product', array( __CLASS__, 'flush' ) );
		add_action( 'pre_get_posts', array( __CLASS__, 'query' ), 20 );
		add_filter( 'get_terms', array( __CLASS__, 'terms' ), 20, 3 );
		add_filter( 'body_class', function ( $c ) {
			if ( self::filtering() ) {
				$c[] = 'mdo-xmas'; // kerstuiterlijk alleen als de bezoeker in de kerstweergave zit
			}
			return $c;
		} );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'assets' ), 40 );
		add_action( 'wp_footer', array( __CLASS__, 'banner' ), 5 );
	}

	/** Eenmalig: de kerstartikelen uit Midocean's End of Year-catalogus 2026 ("A Seasonal Touch") toevoegen. */
	public static function preset_eoy() {
		if ( get_option( 'mdo_xmas_eoy26' ) || ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		update_option( 'mdo_xmas_eoy26', 1, false );
		$codes = trim( (string) @file_get_contents( MDO_DIR . 'includes/xmas-eoy-2026.txt' ) ); // phpcs:ignore
		if ( '' === $codes ) {
			return;
		}
		$before = MDO_Sync::extra_codes();
		$o      = self::opt();
		$have   = preg_split( '/[\s,;]+/', trim( (string) $o['include'] ) );
		$o['include'] = trim( implode( ' ', array_unique( array_filter( array_merge( $have, preg_split( '/\s+/', $codes ) ) ) ) ) );
		update_option( self::OPT, $o, true );
		self::flush();
		MDO_Sync::extra_changed( $before, MDO_Sync::extra_codes() );
	}

	public static function opt() {
		$o = get_option( self::OPT, array() );
		return wp_parse_args( is_array( $o ) ? $o : array(), array(
			'on'      => 0,
			'words'   => self::WORDS,
			'desc'    => 0,
			'cats'    => array(),
			'include' => '',
			'exclude' => array(),
			'banner'  => 'Kerst bij PromoFun: je ziet nu alleen onze kerstartikelen',
			'hide_off' => 1,
		) );
	}

	/** Staat de kerstmodus aan voor dit verzoek (voorkant, of filter-AJAX van de voorkant)? */
	public static function active() {
		if ( null !== self::$active ) {
			return self::$active;
		}
		if ( ! did_action( 'init' ) ) {
			return false; // nog niet bekend wie er kijkt: niet onthouden
		}
		$front = ! is_admin() || ( wp_doing_ajax() && in_array( sanitize_key( wp_unslash( $_REQUEST['action'] ?? '' ) ), array( 'mdo_filter' ), true ) ); // phpcs:ignore
		if ( ! $front || wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI ) || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			self::$active = false;
			return false;
		}
		$o            = self::opt();
		$preview      = ! empty( $_COOKIE[ self::PREVIEW ] ) && current_user_can( 'manage_woocommerce' );
		// Voorbeeld werkt altijd (ook zonder gevonden artikelen: dan alleen het uiterlijk);
		// voor bezoekers alleen als er kerstartikelen zijn.
		self::$active = $preview || ( ! empty( $o['on'] ) && (bool) self::ids() );
		return self::$active;
	}

	const ALL = 'mdo_xmas_all';

	/** Kerstmodus aan én de bezoeker heeft niet gekozen voor "Bekijk alle producten". */
	public static function filtering() {
		return self::active() && empty( $_COOKIE[ self::ALL ] );
	}

	/** Bezoeker: ?mdo_xmas_all=1 toont alle producten (functioneel cookie), ?mdo_xmas_all=0 weer alleen kerst. */
	public static function visitor_switch() {
		if ( ! isset( $_GET[ self::ALL ] ) || is_admin() ) { // phpcs:ignore
			return;
		}
		$on = '1' === $_GET[ self::ALL ]; // phpcs:ignore
		setcookie( self::ALL, $on ? '1' : '', $on ? time() + 30 * DAY_IN_SECONDS : time() - 3600, COOKIEPATH ? COOKIEPATH : '/', COOKIE_DOMAIN, is_ssl(), true );
		nocache_headers();
		wp_safe_redirect( remove_query_arg( self::ALL ) );
		exit;
	}

	/** Schakelaar in de zwarte beheerbalk: "Kerstmodus: aan/uit". */
	public static function admin_bar( $bar ) {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$on = ! empty( self::opt()['on'] );
		$bar->add_node( array(
			'id'    => 'mdo-xmas',
			'title' => '<span style="display:inline-block;width:10px;height:10px;border-radius:50%;margin-right:6px;background:' . ( $on ? '#1F9D55' : '#8c8f94' ) . '"></span>Kerstmodus: ' . ( $on ? 'aan' : 'uit' ),
			'href'  => admin_url( 'admin.php?page=' . self::SLUG ),
		) );
		$bar->add_node( array(
			'parent' => 'mdo-xmas',
			'id'     => 'mdo-xmas-toggle',
			'title'  => $on ? 'Uitzetten' : 'Aanzetten',
			'href'   => wp_nonce_url( admin_url( 'admin-post.php?action=mdo_xmas_toggle' ), 'mdo_xmas_toggle' ),
		) );
		$bar->add_node( array(
			'parent' => 'mdo-xmas',
			'id'     => 'mdo-xmas-settings',
			'title'  => 'Instellingen',
			'href'   => admin_url( 'admin.php?page=' . self::SLUG ),
		) );
	}

	public static function toggle() {
		if ( ! current_user_can( 'manage_woocommerce' ) || ! check_admin_referer( 'mdo_xmas_toggle' ) ) {
			wp_die( 'Geen toegang' );
		}
		$o = self::opt();
		if ( empty( $o['on'] ) && ! self::ids( $o ) ) {
			wp_die( 'Er zijn nog geen kerstartikelen gevonden; aanzetten kan nog niet. <a href="' . esc_url( admin_url( 'admin.php?page=' . self::SLUG ) ) . '">Naar de kerstinstellingen</a>' );
		}
		$o['on'] = empty( $o['on'] ) ? 1 : 0;
		update_option( self::OPT, $o, true );
		self::flush();
		self::purge_page_cache();
		$back = wp_get_referer();
		wp_safe_redirect( $back ? remove_query_arg( 'mdo_xmas', $back ) : home_url( '/' ) );
		exit;
	}

	/** Paginacache: dit cookie verandert de pagina (LiteSpeed, WP Rocket). */
	public static function cache_vary() {
		add_filter( 'litespeed_vary_cookies', function ( $c ) {
			$c   = (array) $c;
			$c[] = MDO_Xmas::ALL;
			return $c;
		} );
		add_filter( 'rocket_cache_dynamic_cookies', function ( $c ) {
			$c   = (array) $c;
			$c[] = MDO_Xmas::ALL;
			return $c;
		} );
	}

	/** Beheerder: ?mdo_xmas=1 bekijkt de site in kerstmodus (alleen voor jezelf), ?mdo_xmas=0 stopt. */
	public static function preview_switch() {
		if ( ! isset( $_GET['mdo_xmas'] ) || ! current_user_can( 'manage_woocommerce' ) ) { // phpcs:ignore
			return;
		}
		$on = '1' === $_GET['mdo_xmas']; // phpcs:ignore
		setcookie( self::PREVIEW, $on ? '1' : '', $on ? time() + DAY_IN_SECONDS : time() - 3600, COOKIEPATH ? COOKIEPATH : '/', COOKIE_DOMAIN, is_ssl(), true );
		if ( $on ) {
			$_COOKIE[ self::PREVIEW ] = '1';
		} else {
			unset( $_COOKIE[ self::PREVIEW ] );
		}
	}

	private static function words( $o = null ) {
		$o = $o ? $o : self::opt();
		return array_values( array_unique( array_filter( array_map( function ( $w ) {
			return mb_strtolower( trim( $w ) );
		}, preg_split( '/[\r\n,;]+/', (string) $o['words'] ) ) ) ) );
	}

	/** Product-ID's of SKU's uit het veld "Toevoegen". */
	public static function include_ids( $o ) {
		$out = array();
		foreach ( preg_split( '/[\s,;]+/', (string) $o['include'] ) as $v ) {
			$v = trim( $v );
			if ( '' === $v ) {
				continue;
			}
			$id = ctype_digit( $v ) ? (int) $v : 0;
			if ( ! $id && function_exists( 'wc_get_product_id_by_sku' ) ) {
				$id = (int) wc_get_product_id_by_sku( $v );
			}
			if ( ! $id ) {
				global $wpdb;
				$id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_mdo_master_code' AND meta_value = %s LIMIT 1", $v ) );
			}
			if ( $id ) {
				$p = get_post( $id );
				if ( $p && 'product_variation' === $p->post_type ) {
					$id = (int) $p->post_parent;
				}
				$out[] = $id;
			}
		}
		return $out;
	}

	/** Alle kerstartikelen (gepubliceerde producten), zonder uitgesloten. */
	public static function ids( $o = null, $with_excluded = false ) {
		$o   = $o ? $o : self::opt();
		$key = 'mdo_xmas_ids_' . md5( wp_json_encode( array( $o['words'], $o['desc'], $o['cats'], $o['include'], $with_excluded ? array() : $o['exclude'] ) ) );
		static $memo = array();
		if ( isset( $memo[ $key ] ) ) {
			return $memo[ $key ];
		}
		$ids = get_transient( $key );
		if ( ! is_array( $ids ) ) {
			global $wpdb;
			self::$busy = true;
			$ids        = array();
			$words      = self::words( $o );
			if ( $words ) {
				$where = array();
				foreach ( $words as $w ) {
					$like    = '%' . $wpdb->esc_like( $w ) . '%';
					$where[] = $wpdb->prepare( 'post_title LIKE %s', $like );
					if ( ! empty( $o['desc'] ) ) {
						$where[] = $wpdb->prepare( 'post_excerpt LIKE %s', $like );
						$where[] = $wpdb->prepare( 'post_content LIKE %s', $like );
					}
				}
				$ids = array_map( 'intval', $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'product' AND post_status = 'publish' AND (" . implode( ' OR ', $where ) . ')' ) ); // phpcs:ignore
			}
			$cats = array_filter( array_map( 'absint', (array) $o['cats'] ) );
			if ( $cats ) {
				$ids = array_merge( $ids, array_map( 'intval', get_posts( array(
					'post_type'        => 'product',
					'post_status'      => 'publish',
					'fields'           => 'ids',
					'posts_per_page'   => -1,
					'no_found_rows'    => true,
					'suppress_filters' => true,
					'tax_query'        => array( array( 'taxonomy' => 'product_cat', 'field' => 'term_id', 'terms' => $cats, 'include_children' => true ) ),
				) ) ) );
			}
			foreach ( self::include_ids( $o ) as $id ) {
				if ( 'publish' === get_post_status( $id ) ) {
					$ids[] = $id;
				}
			}
			$ids = array_values( array_unique( $ids ) );
			if ( ! $with_excluded ) {
				$ids = array_values( array_diff( $ids, array_map( 'intval', (array) $o['exclude'] ) ) );
			}
			self::$busy = false;
			set_transient( $key, $ids, 12 * HOUR_IN_SECONDS );
			self::remember_key( $key );
		}
		$memo[ $key ] = $ids;
		return $ids;
	}

	/** Alleen de kerstartikelen uit een lijst, in dezelfde volgorde (lijst ongewijzigd als de modus uit staat). */
	public static function keep( array $ids ) {
		if ( ! self::filtering() || ! self::ids() ) {
			return $ids;
		}
		$set = array_flip( self::ids() );
		return array_values( array_filter( $ids, function ( $id ) use ( $set ) {
			return isset( $set[ (int) $id ] );
		} ) );
	}

	/** Aantal kerstartikelen per categorie, inclusief subcategorieën. */
	private static function counts() {
		$ids = self::ids();
		$key = 'mdo_xmas_cnt_' . md5( implode( ',', $ids ) );
		static $memo = array();
		if ( isset( $memo[ $key ] ) ) {
			return $memo[ $key ];
		}
		$cnt = get_transient( $key );
		if ( ! is_array( $cnt ) ) {
			self::$busy = true;
			$per        = array();
			foreach ( array_chunk( $ids, 400 ) as $chunk ) {
				$rows = wp_get_object_terms( $chunk, 'product_cat', array( 'fields' => 'all_with_object_id' ) );
				foreach ( is_wp_error( $rows ) ? array() : $rows as $t ) {
					$per[ (int) $t->object_id ][ (int) $t->term_id ] = 1;
					foreach ( get_ancestors( (int) $t->term_id, 'product_cat' ) as $a ) {
						$per[ (int) $t->object_id ][ (int) $a ] = 1;
					}
				}
			}
			$cnt = array();
			foreach ( $per as $terms ) {
				foreach ( array_keys( $terms ) as $tid ) {
					$cnt[ $tid ] = ( $cnt[ $tid ] ?? 0 ) + 1;
				}
			}
			self::$busy = false;
			set_transient( $key, $cnt, 12 * HOUR_IN_SECONDS );
			self::remember_key( $key );
		}
		$memo[ $key ] = $cnt;
		return $cnt;
	}

	/** Productlijsten op de voorkant: alleen kerstartikelen. Losse productpagina's blijven bereikbaar. */
	public static function query( $q ) {
		if ( self::$busy || $q->is_singular() || ! did_action( 'init' ) ) {
			return;
		}
		if ( ! self::active() ) {
			self::hide_when_off( $q );
			return;
		}
		if ( ! self::filtering() ) {
			return; // bezoeker koos "Bekijk alle producten"
		}
		$pt = $q->get( 'post_type' );
		$is = 'product' === $pt || ( is_array( $pt ) && in_array( 'product', $pt, true ) && 1 === count( $pt ) );
		if ( ! $is && $q->is_main_query() && ( $q->is_post_type_archive( 'product' ) || $q->is_tax( get_object_taxonomies( 'product' ) ) ) ) {
			$is = true;
		}
		if ( ! $is ) {
			return;
		}
		$ids = self::ids();
		if ( ! $ids ) {
			return; // niets gevonden: niet de hele winkel leeg maken
		}
		$in  = array_filter( array_map( 'intval', (array) $q->get( 'post__in' ) ) );
		if ( $in ) {
			$ids = array_values( array_intersect( $in, $ids ) );
		}
		$q->set( 'post__in', $ids ? $ids : array( 0 ) );
	}

	/** Kerstmodus uit: de losse kerstartikelen (artikelnummers) niet in de lijsten tonen. */
	private static function hide_when_off( $q ) {
		$o     = self::opt();
		$front = ! is_admin() || ( wp_doing_ajax() && 'mdo_filter' === sanitize_key( wp_unslash( $_REQUEST['action'] ?? '' ) ) ); // phpcs:ignore
		if ( empty( $o['hide_off'] ) || ! $front || wp_doing_cron() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || '' === trim( (string) $o['include'] ) ) {
			return;
		}
		$pt = $q->get( 'post_type' );
		$is = 'product' === $pt || ( is_array( $pt ) && array( 'product' ) === array_values( $pt ) );
		if ( ! $is && $q->is_main_query() && ( $q->is_post_type_archive( 'product' ) || $q->is_tax( get_object_taxonomies( 'product' ) ) ) ) {
			$is = true;
		}
		if ( ! $is ) {
			return;
		}
		static $hide = null;
		if ( null === $hide ) {
			self::$busy = true;
			$key        = 'mdo_xmas_hide_' . md5( $o['include'] );
			$hide       = get_transient( $key );
			if ( ! is_array( $hide ) ) {
				$hide = self::include_ids( $o );
				set_transient( $key, $hide, 12 * HOUR_IN_SECONDS );
				self::remember_key( $key );
			}
			self::$busy = false;
		}
		if ( $hide ) {
			$q->set( 'post__not_in', array_values( array_unique( array_merge( array_map( 'intval', (array) $q->get( 'post__not_in' ) ), $hide ) ) ) );
		}
	}

	/** Categorielijsten (menu, tegels): alleen categorieën met kerstartikelen, met dat aantal. */
	public static function terms( $terms, $taxonomies, $args ) {
		if ( self::$busy || ! in_array( 'product_cat', (array) $taxonomies, true ) || empty( $args['hide_empty'] ) || ! is_array( $terms ) || ! self::filtering() ) {
			return $terms;
		}
		if ( ! self::ids() ) {
			return $terms;
		}
		$cnt = self::counts();
		$out = array();
		foreach ( $terms as $t ) {
			if ( ! $t instanceof WP_Term ) {
				return $terms; // ander formaat (ids, namen): niet aankomen
			}
			if ( 'product_cat' !== $t->taxonomy ) {
				$out[] = $t;
				continue;
			}
			if ( empty( $cnt[ $t->term_id ] ) ) {
				continue;
			}
			$c        = clone $t;
			$c->count = (int) $cnt[ $t->term_id ];
			$out[]    = $c;
		}
		return $out;
	}

	public static function assets() {
		if ( ! self::active() ) {
			return;
		}
		if ( self::filtering() ) {
			wp_enqueue_style( 'mdo-xmas-colors', MDO_URL . 'assets/xmas-colors.css', array(), MDO_VERSION );
		}
		wp_enqueue_style( 'mdo-xmas', MDO_URL . 'assets/xmas.css', array(), MDO_VERSION );
	}

	public static function banner() {
		if ( ! self::active() ) {
			return;
		}
		$o    = self::opt();
		$shop = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) : home_url( '/' );
		$list = is_front_page() || ( function_exists( 'is_shop' ) && ( is_shop() || is_product_taxonomy() ) ) || is_search();
		if ( ! self::ids() ) {
			// Alleen het voorbeeld, nog niets gevonden: zeg dat eerlijk.
			$text = 'Voorbeeld kerstuiterlijk: er zijn nog geen kerstartikelen gevonden, je ziet alle producten';
			$link = '';
		} elseif ( ! self::filtering() ) {
			$text = 'Kerst bij PromoFun · je ziet nu alle producten';
			$link = ' <a href="' . esc_url( add_query_arg( self::ALL, '0' ) ) . '" rel="nofollow">Terug naar kerst ›</a>';
		} elseif ( $list ) {
			$text = trim( (string) $o['banner'] );
			$link = ' <a href="' . esc_url( add_query_arg( self::ALL, '1' ) ) . '" rel="nofollow">Bekijk alle producten ›</a>';
		} else {
			// Productpagina, winkelwagen, account…: hier filteren we niet, dus niet beweren dat het alleen kerst is.
			$text = 'Kerst bij PromoFun';
			$link = ' <a href="' . esc_url( $shop ) . '">Kerstartikelen</a> · <a href="' . esc_url( add_query_arg( self::ALL, '1', $shop ) ) . '" rel="nofollow">Alle producten ›</a>';
		}
		$prev = empty( $o['on'] ) ? ' <a href="' . esc_url( add_query_arg( 'mdo_xmas', '0' ) ) . '">Voorbeeld sluiten</a>' : '';
		if ( ! self::filtering() ) {
			// Bezoeker koos "alle producten": gewoon uiterlijk, alleen een rustige balk om terug te gaan.
			echo '<div class="mdo-xmas-bar is-plain" role="note"><p>' . esc_html( $text ) . $link . $prev . '</p></div>'; // phpcs:ignore
			echo '<script>(function(){var b=document.querySelector(".mdo-xmas-bar");if(b){document.body.insertBefore(b,document.body.firstChild);}})();</script>';
			return;
		}
		echo '<div class="mdo-xmas-bar" role="note"><span class="mdo-xmas-lights" aria-hidden="true"></span><p>' . esc_html( $text ) . $link . $prev . '</p></div>'; // phpcs:ignore
		echo '<div class="mdo-xmas-snow" aria-hidden="true"></div>';
		echo '<script>(function(){var b=document.querySelector(".mdo-xmas-bar");if(b){document.body.insertBefore(b,document.body.firstChild);}var h=document.querySelector("#masthead,header.site-header,.mob-nav-wrapper");var s=document.querySelector(".mdo-xmas-snow");if(h&&s){h.appendChild(s);}document.querySelectorAll("img.custom-logo").forEach(function(i){if(i.parentNode.classList.contains("mdo-xmas-logo"))return;var w=document.createElement("span");w.className="mdo-xmas-logo";i.parentNode.insertBefore(w,i);w.appendChild(i);});})();</script>';
	}

	/* ---------- Beheer ---------- */

	private static function remember_key( $key ) {
		$keys = get_option( 'mdo_xmas_keys', array() );
		if ( ! in_array( $key, (array) $keys, true ) ) {
			$keys   = array_slice( array_merge( (array) $keys, array( $key ) ), -40 );
			update_option( 'mdo_xmas_keys', $keys, false );
		}
	}

	public static function flush() {
		foreach ( (array) get_option( 'mdo_xmas_keys', array() ) as $k ) {
			delete_transient( $k );
		}
		delete_option( 'mdo_xmas_keys' );
	}

	/** Paginacache legen bij de bekende cacheplugins, zodat aan/uit meteen zichtbaar is. */
	private static function purge_page_cache() {
		do_action( 'litespeed_purge_all' );
		if ( function_exists( 'rocket_clean_domain' ) ) {
			rocket_clean_domain();
		}
		if ( function_exists( 'w3tc_flush_all' ) ) {
			w3tc_flush_all();
		}
		if ( function_exists( 'wp_cache_clear_cache' ) ) {
			wp_cache_clear_cache();
		}
		do_action( 'sg_cachepress_purge_cache' );
	}

	public static function menu() {
		add_submenu_page( MDO_Dashboard::SLUG, 'Kerstmodus', 'Kerst', 'manage_woocommerce', self::SLUG, array( __CLASS__, 'page' ) );
	}

	public static function save() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( 'Geen toegang' );
		}
		check_admin_referer( 'mdo_xmas' );
		$in     = wp_unslash( $_POST ); // phpcs:ignore
		$old    = self::opt();
		$before = MDO_Sync::extra_codes();
		$o   = array(
			'on'      => empty( $in['on'] ) ? 0 : 1,
			'words'   => sanitize_textarea_field( $in['words'] ?? '' ),
			'desc'    => empty( $in['desc'] ) ? 0 : 1,
			'cats'    => array_values( array_filter( array_map( 'absint', (array) ( $in['cats'] ?? array() ) ) ) ),
			'include' => sanitize_textarea_field( $in['include'] ?? '' ),
			'exclude' => array_values( array_filter( array_map( 'absint', (array) ( $in['exclude'] ?? array() ) ) ) ),
			'banner'  => sanitize_text_field( $in['banner'] ?? '' ),
			'hide_off' => empty( $in['hide_off'] ) ? 0 : 1,
		);
		if ( ! empty( $in['quick'] ) ) { // alleen de aan/uit-knop
			$o       = $old;
			$o['on'] = 'on' === $in['quick'] ? 1 : 0;
		}
		update_option( self::OPT, $o, true );
		self::flush();
		MDO_Sync::extra_changed( $before, MDO_Sync::extra_codes() );
		self::purge_page_cache();
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::SLUG . '&saved=1' ) );
		exit;
	}

	public static function page() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$o     = self::opt();
		$all   = self::ids( $o, true );
		$excl  = array_map( 'intval', (array) $o['exclude'] );
		$shown = count( array_diff( $all, $excl ) );
		$cats  = get_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => true, 'orderby' => 'name' ) );
		$kids  = array();
		foreach ( is_wp_error( $cats ) ? array() : $cats as $t ) {
			$kids[ (int) $t->parent ][] = $t;
		}
		?>
		<div class="wrap mdo-xmas-admin mdo-sel-admin">
			<h1>Kerstmodus</h1>
			<?php if ( isset( $_GET['saved'] ) ) : // phpcs:ignore ?>
				<div class="notice notice-success is-dismissible"><p>Opgeslagen.</p></div>
			<?php endif; ?>
			<?php self::selection_style(); ?>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="mdo-x-state <?php echo $o['on'] ? 'is-on' : ''; ?>">
				<?php wp_nonce_field( 'mdo_xmas' ); ?>
				<input type="hidden" name="action" value="mdo_xmas">
				<strong><span class="mdo-x-dot"></span><?php echo $o['on'] ? 'Kerstmodus staat AAN' : 'Kerstmodus staat uit'; ?></strong>
				<span><?php echo esc_html( sprintf( '%d kerstartikelen gevonden', $shown ) ); ?></span>
				<?php if ( $o['on'] ) : ?>
					<button class="button" name="quick" value="off">Uitzetten</button>
				<?php else : ?>
					<button class="button button-primary" name="quick" value="on" <?php disabled( 0 === $shown ); ?>>Aanzetten</button>
				<?php endif; ?>
				<a class="button" href="<?php echo esc_url( add_query_arg( 'mdo_xmas', '1', home_url( '/' ) ) ); ?>" target="_blank" rel="noopener">Bekijk voorbeeld</a>
				<span class="description">Het voorbeeld zie alleen jij (als beheerder). Stoppen kan via de balk bovenaan de site.</span>
			</form>
			<?php if ( 0 === $shown ) : ?>
				<div class="notice notice-warning inline"><p>Er zijn nog geen kerstartikelen gevonden. Probeer "Ook in de omschrijving zoeken", vink een categorie aan of voeg artikelnummers toe. Aanzetten kan pas als er kerstartikelen zijn; het voorbeeld laat zolang alleen het kerstuiterlijk zien met alle producten.</p></div>
			<?php endif; ?>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'mdo_xmas' ); ?>
				<input type="hidden" name="action" value="mdo_xmas">
				<input type="hidden" name="on" value="<?php echo (int) $o['on']; ?>">
				<table class="form-table" role="presentation">
					<tr>
						<th>Tekst in de balk</th>
						<td><input type="text" name="banner" value="<?php echo esc_attr( $o['banner'] ); ?>" class="large-text"><p class="description">Staat bovenaan elke pagina zolang de kerstmodus aan staat.</p></td>
					</tr>
					<tr>
						<th>Buiten kerst</th>
						<td><label><input type="checkbox" name="hide_off" value="1" <?php checked( $o['hide_off'] ); ?>> Losse kerstartikelen (artikelnummers hieronder) verbergen als de kerstmodus uit staat</label>
						<p class="description">Dan staan kersttruien en kerstballen niet het hele jaar in de winkel. Een directe link naar het product blijft werken.</p></td>
					</tr>
					<?php self::selection_rows( $o, $all, $excl, $kids ); ?>
				</table>
				<?php submit_button( 'Opslaan' ); ?>
			</form>
		</div>
		<?php
	}

	/** Gedeelde beheervelden voor een productselectie (kerst en collecties). */
	public static function selection_style() {
		?>
			<style>
				.mdo-sel-admin .mdo-x-state{display:flex;align-items:center;gap:16px;flex-wrap:wrap;background:#fff;border:1px solid #dcdcde;border-radius:12px;padding:16px 20px;margin:16px 0;max-width:980px}
				.mdo-sel-admin .mdo-x-dot{display:inline-block;width:12px;height:12px;border-radius:50%;background:#8c8f94;margin-right:6px;vertical-align:middle}
				.mdo-sel-admin .is-on .mdo-x-dot{background:#1F7A4D}
				.mdo-sel-admin .mdo-x-state strong{font-size:15px}
				.mdo-sel-admin .mdo-x-cats{max-height:260px;overflow:auto;background:#fff;border:1px solid #dcdcde;border-radius:8px;padding:8px 12px;max-width:520px}
				.mdo-sel-admin .mdo-x-cats ul{margin:2px 0 2px 18px}
				.mdo-sel-admin .mdo-x-list{display:grid;grid-template-columns:repeat(auto-fill,minmax(210px,1fr));gap:8px;max-width:980px;max-height:520px;overflow:auto;background:#fff;border:1px solid #dcdcde;border-radius:8px;padding:10px}
				.mdo-sel-admin .mdo-x-item{display:flex;gap:8px;align-items:center;padding:6px;border-radius:8px;border:1px solid #f0f0f1}
				.mdo-sel-admin .mdo-x-item img{width:44px;height:44px;object-fit:contain;flex:none;background:#f6f7f7;border-radius:6px}
				.mdo-sel-admin .mdo-x-item span{font-size:12px;line-height:1.3}
				.mdo-sel-admin .mdo-x-item.is-out{opacity:.45}
			</style>
		<?php
	}

	public static function selection_rows( $o, $all, $excl, $kids, $words_label = 'Kerstwoorden' ) {
		?>
					<tr>
						<th><?php echo esc_html( $words_label ); ?></th>
						<td><textarea name="words" rows="6" cols="30"><?php echo esc_textarea( $o['words'] ); ?></textarea>
						<p class="description">Eén per regel. Een product telt mee als de naam een van deze woorden bevat ("kerst" vindt ook "kerstbal" en "kerstmuts").</p>
						<label><input type="checkbox" name="desc" value="1" <?php checked( $o['desc'] ); ?>> Ook in de omschrijving zoeken</label>
						<p class="description">Let op: in omschrijvingen staat vaak "leuk als kerstcadeau" bij gewone producten.</p></td>
					</tr>
					<tr>
						<th>Hele categorieën</th>
						<td><div class="mdo-x-cats"><?php self::cat_list( $kids, 0, (array) $o['cats'] ); ?></div>
						<p class="description">Alle producten in een aangevinkte categorie (en de subcategorieën) tellen mee.</p></td>
					</tr>
					<tr>
						<th>Losse producten toevoegen</th>
						<td><textarea name="include" rows="3" cols="50" placeholder="Artikelnummers of product-ID's, gescheiden door spatie of komma"><?php echo esc_textarea( $o['include'] ); ?></textarea></td>
					</tr>
					<tr>
						<th>Gevonden producten</th>
						<td>
							<p class="description">Vink uit wat geen kerstartikel is. Opslaan werkt de lijst bij.</p>
							<div class="mdo-x-list">
							<?php
							$list = array_slice( $all, 0, 600 );
							foreach ( $list as $id ) :
								$p = wc_get_product( $id );
								if ( ! $p ) {
									continue;
								}
								$out = in_array( (int) $id, $excl, true );
								$img = wp_get_attachment_image_src( $p->get_image_id(), 'thumbnail' );
								?>
								<label class="mdo-x-item<?php echo $out ? ' is-out' : ''; ?>">
									<input type="checkbox" class="mdo-x-keep" data-id="<?php echo (int) $id; ?>" <?php checked( ! $out ); ?>>
									<?php if ( $img ) : ?><img src="<?php echo esc_url( $img[0] ); ?>" alt="" loading="lazy"><?php endif; ?>
									<span><?php echo esc_html( html_entity_decode( $p->get_name() ) ); ?><br><small><?php echo esc_html( (string) $p->get_meta( '_mdo_master_code' ) ); ?></small></span>
									<?php if ( $out ) : ?><input type="hidden" name="exclude[]" value="<?php echo (int) $id; ?>"><?php endif; ?>
								</label>
							<?php endforeach; ?>
							<?php if ( ! $list ) : ?><p>Nog niets gevonden.</p><?php endif; ?>
							</div>
							<?php if ( count( $all ) > 600 ) : ?><p class="description"><?php echo esc_html( sprintf( 'De eerste 600 van %d getoond.', count( $all ) ) ); ?></p><?php endif; ?>
						</td>
					</tr>
			<script>
			document.querySelectorAll('.mdo-x-keep').forEach(function (c) {
				c.addEventListener('change', function () {
					var l = c.closest('label'), h = l.querySelector('input[type=hidden]');
					l.classList.toggle('is-out', !c.checked);
					if (!c.checked && !h) { h = document.createElement('input'); h.type = 'hidden'; h.name = 'exclude[]'; h.value = c.getAttribute('data-id'); l.appendChild(h); }
					if (c.checked && h) { h.remove(); }
				});
			});
			</script>
		<?php
	}

	public static function cat_kids() {
		$cats = get_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => true, 'orderby' => 'name' ) );
		$kids = array();
		foreach ( is_wp_error( $cats ) ? array() : $cats as $t ) {
			$kids[ (int) $t->parent ][] = $t;
		}
		return $kids;
	}

	public static function cat_list( array $kids, $parent, array $on ) {
		if ( empty( $kids[ $parent ] ) ) {
			return;
		}
		echo '<ul>';
		foreach ( $kids[ $parent ] as $t ) {
			if ( in_array( $t->slug, array( 'uncategorized', 'geen-categorie' ), true ) ) {
				continue;
			}
			echo '<li><label><input type="checkbox" name="cats[]" value="' . (int) $t->term_id . '" ' . checked( in_array( (int) $t->term_id, array_map( 'intval', $on ), true ), true, false ) . '> ' . esc_html( html_entity_decode( $t->name ) ) . ' <small>(' . (int) $t->count . ')</small></label>';
			self::cat_list( $kids, (int) $t->term_id, $on );
			echo '</li>';
		}
		echo '</ul>';
	}
}
