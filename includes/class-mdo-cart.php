<?php
/**
 * Winkelwagen en bestelling: keuzes controleren, prijs aan de serverkant berekenen,
 * logo-uploads opslaan en alles bij de bestelregel bewaren.
 */

defined( 'ABSPATH' ) || exit;

class MDO_Cart {
	const MAX_LOGO = 20971520; // 20 MB
	const LOGO_EXT = array( 'pdf', 'eps', 'ai', 'svg', 'png', 'jpg', 'jpeg' );
	const FONTS    = array(
		'poppins'      => 'Poppins',
		'montserrat'   => 'Montserrat',
		'opensans'     => 'Open Sans',
		'oswald'       => 'Oswald',
		'anton'        => 'Anton',
		'bebasneue'    => 'Bebas Neue',
		'robotoslab'   => 'Roboto Slab',
		'playfair'     => 'Playfair Display',
		'courierprime' => 'Courier Prime',
		'pacifico'     => 'Pacifico',
		'lobster'      => 'Lobster',
		'dancing'      => 'Dancing Script',
		'marker'       => 'Permanent Marker',
	);

	public static function init() {
		add_filter( 'woocommerce_add_to_cart_validation', array( __CLASS__, 'validate' ), 10, 3 );
		add_filter( 'woocommerce_add_cart_item_data', array( __CLASS__, 'item_data' ), 10, 3 );
		add_action( 'woocommerce_before_calculate_totals', array( __CLASS__, 'set_prices' ), 9999 );
		add_filter( 'woocommerce_get_item_data', array( __CLASS__, 'show' ), 10, 2 );
		add_action( 'woocommerce_checkout_create_order_line_item', array( __CLASS__, 'order_meta' ), 10, 4 );
		add_filter( 'woocommerce_add_cart_item', array( __CLASS__, 'drop_size_attr' ), 10, 1 );
		add_filter( 'woocommerce_product_backorders_allowed', array( __CLASS__, 'allow_backorder' ), 10, 3 );
		add_filter( 'woocommerce_product_is_in_stock', array( __CLASS__, 'in_stock' ), 10, 2 );
		add_filter( 'woocommerce_cart_contents_count', array( __CLASS__, 'contents_count' ) );
		add_filter( 'woocommerce_widget_cart_item_quantity', array( __CLASS__, 'mini_qty' ), 10, 3 );
		add_action( 'woocommerce_before_cart', array( __CLASS__, 'stock_notice' ) );
		add_action( 'woocommerce_before_checkout_form', array( __CLASS__, 'stock_notice' ), 5 );
		add_action( 'woocommerce_checkout_order_created', array( __CLASS__, 'stock_order_note' ) );
		add_filter( 'woocommerce_get_cart_item_from_session', array( __CLASS__, 'drop_size_attr' ), 10, 1 );
		add_filter( 'woocommerce_cart_item_quantity', array( __CLASS__, 'fixed_qty' ), 10, 3 );
		add_action( 'wp_ajax_mdo_logo', array( __CLASS__, 'upload' ) );
		add_action( 'wp_ajax_nopriv_mdo_logo', array( __CLASS__, 'upload' ) );
		// Weergave in winkelwagen, afrekenen en bestelling.
		add_filter( 'woocommerce_cart_item_thumbnail', array( __CLASS__, 'thumb' ), 10, 3 );
		add_filter( 'woocommerce_store_api_cart_item_images', array( __CLASS__, 'block_images' ), 10, 3 );
		add_filter( 'woocommerce_admin_order_item_thumbnail', array( __CLASS__, 'order_thumb' ), 10, 3 );
		add_filter( 'woocommerce_order_item_thumbnail', array( __CLASS__, 'mail_thumb' ), 10, 2 );
		add_filter( 'woocommerce_hidden_order_itemmeta', array( __CLASS__, 'hidden_meta' ) );
		add_filter( 'woocommerce_order_item_display_meta_key', array( __CLASS__, 'meta_key_label' ), 10, 2 );
		add_filter( 'woocommerce_order_item_display_meta_value', array( __CLASS__, 'meta_value_label' ), 10, 2 );
		add_filter( 'woocommerce_cart_item_price', array( __CLASS__, 'item_price' ), 10, 3 );
		add_filter( 'woocommerce_cart_item_subtotal', array( __CLASS__, 'item_subtotal' ), 10, 3 );
		add_action( 'woocommerce_add_to_cart', array( __CLASS__, 'replace' ), 10, 1 );
		add_filter( 'woocommerce_add_to_cart_redirect', array( __CLASS__, 'replace_redirect' ), 20 );
		add_filter( 'wc_add_to_cart_message_html', array( __CLASS__, 'replace_message' ), 20 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'assets' ) );
	}

	public static function assets() {
		if ( ( function_exists( 'is_cart' ) && is_cart() ) || ( function_exists( 'is_checkout' ) && is_checkout() ) ) {
			wp_enqueue_style( 'mdo-cart', MDO_URL . 'assets/cart.css', array(), MDO_VERSION );
			wp_enqueue_script( 'mdo-cart', MDO_URL . 'assets/cart.js', array(), MDO_VERSION, true );
		}
	}

	/** Waar wordt de regel getoond: 'rest' (blok-winkelwagen), 'checkout', 'cart' (klassieke winkelwagen) of 'other' (minicart). */
	private static function context() {
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return 'rest';
		}
		if ( function_exists( 'is_checkout' ) && is_checkout() ) {
			return 'checkout';
		}
		if ( function_exists( 'is_cart' ) && is_cart() ) {
			return 'cart';
		}
		return 'other';
	}

	/** Leest en controleert de keuzes uit het formulier tegen de printdata van het product. */
	public static function parse( $product_id, $variation_id, $raw ) {
		$product = wc_get_product( $product_id );
		if ( ! MDO_Frontend::configurable( $product ) ) {
			return new WP_Error( 'mdo', 'Dit product kan niet samengesteld worden.' );
		}
		$cfg   = MDO_Frontend::config( $product );
		$color = null;
		foreach ( $cfg['colors'] as $c ) {
			if ( (int) $c['id'] === (int) $variation_id ) {
				$color = $c;
			}
		}
		if ( ! $color ) {
			return new WP_Error( 'mdo', 'Kies een kleur.' );
		}
		$data = json_decode( (string) $raw, true );
		$sels = array();
		foreach ( (array) ( $data['prints'] ?? array() ) as $p ) {
			$pos = null;
			foreach ( $cfg['faces'] as $f ) {
				foreach ( $f['positions'] as $cand ) {
					if ( $cand['id'] === ( $p['position'] ?? '' ) ) {
						$pos  = $cand;
						$face = $f;
					}
				}
			}
			if ( ! $pos ) {
				return new WP_Error( 'mdo', 'Onbekende drukpositie.' );
			}
			$tech = null;
			foreach ( $pos['techs'] as $t ) {
				if ( $t['id'] === ( $p['tech'] ?? '' ) ) {
					$tech = $t;
				}
			}
			if ( ! $tech || empty( $cfg['techniques'][ $tech['id'] ] ) ) {
				return new WP_Error( 'mdo', 'Deze techniek kan niet op deze positie.' );
			}
			$mode    = ( 'text' === ( $p['mode'] ?? '' ) ) ? 'text' : 'logo';
			$colours = ( 'text' === $mode ) ? 1 : max( 1, min( 8, (int) ( $p['colours'] ?? 1 ) ) );
			if ( $tech['max'] > 0 && $colours > $tech['max'] ) {
				return new WP_Error( 'mdo', 'Te veel kleuren voor deze techniek.' );
			}
			$w = max( 1, min( (float) $pos['w'], (float) ( $p['w'] ?? 0 ) ) );
			$h = max( 1, min( (float) $pos['h'], (float) ( $p['h'] ?? 0 ) ) );

			$logo = '';
			if ( 'logo' === $mode && ! empty( $p['logo'] ) && preg_match( '#^\d{6}/[a-f0-9]{32}\.[a-z]{2,4}$#', $p['logo'] ) ) {
				$logo = file_exists( MDO_Settings::upload_dir()['base'] . 'logos/' . $p['logo'] ) ? $p['logo'] : '';
			}
			// Door de klant aangepast logo: het origineel en wat er is veranderd gaan mee.
			// Vectorbestand (SVG) uit "Mijn logo", voor de drukker.
			$vec = '';
			if ( $logo && ! empty( $p['logo_vec'] ) && preg_match( '#^\d{6}/[a-f0-9]{32}\.svg$#', $p['logo_vec'] ) ) {
				$vec = file_exists( MDO_Settings::upload_dir()['base'] . 'logos/' . $p['logo_vec'] ) ? $p['logo_vec'] : '';
			}
			$orig = '';
			if ( $logo && ! empty( $p['logo_orig'] ) && preg_match( '#^\d{6}/[a-f0-9]{32}\.[a-z]{2,4}$#', $p['logo_orig'] ) ) {
				$orig = file_exists( MDO_Settings::upload_dir()['base'] . 'logos/' . $p['logo_orig'] ) ? $p['logo_orig'] : '';
			}
			$sels[] = array(
				'face'     => $face['label'],
				'position' => $pos['id'],
				'tech'     => $tech['id'],
				'techname' => $cfg['techniques'][ $tech['id'] ]['name'],
				'colours'  => $colours,
				'full'     => 0 === (int) $tech['max'],
				'w'        => round( $w, 1 ),
				'h'        => round( $h, 1 ),
				'mode'     => $mode,
				'rot'      => in_array( (int) ( $p['rot'] ?? 0 ), array( 0, 90, 180, 270 ), true ) ? (int) $p['rot'] : 0,
				'al'       => in_array( $p['al'] ?? 'c', array( 'l', 'c', 'r' ), true ) ? $p['al'] : 'c',
				'va'       => in_array( $p['va'] ?? 'm', array( 't', 'm', 'b' ), true ) ? $p['va'] : 'm',
				'logo'     => $logo,
				'logoname' => $logo ? sanitize_file_name( (string) ( $p['logoname'] ?? '' ) ) : '',
				'logo_vec'       => $vec,
				'logo_orig'      => $orig,
				'logo_orig_name' => $orig ? sanitize_file_name( (string) ( $p['logo_orig_name'] ?? '' ) ) : '',
				'logo_edits'     => $orig ? mb_substr( sanitize_text_field( (string) ( $p['logo_edits'] ?? '' ) ), 0, 160 ) : '',
				'text'     => 'text' === $mode ? mb_substr( sanitize_text_field( (string) ( $p['text'] ?? '' ) ), 0, 60 ) : '',
				'font'     => isset( self::FONTS[ $p['font'] ?? '' ] ) ? $p['font'] : 'poppins',
				'ink'      => preg_match( '/^#[0-9a-fA-F]{6}$/', (string) ( $p['ink'] ?? '' ) ) ? strtoupper( $p['ink'] ) : '',
				'pms'      => mb_substr( preg_replace( '/[^\p{L}\p{N} ,.\-\/]/u', '', (string) ( $p['pms'] ?? '' ) ), 0, 60 ),
			);
		}
		// Kleding: aantallen per maat, alleen maten die bij deze kleur bestaan.
		$sizes = array();
		if ( ! empty( $color['sizes'] ) ) {
			foreach ( $color['sizes'] as $sz ) {
				$q = (int) ( $data['sizes'][ $sz['size'] ] ?? 0 );
				if ( $q > 0 ) {
					$sizes[] = array( 'size' => $sz['size'], 'sku' => $sz['sku'], 'qty' => min( 100000, $q ) );
				}
			}
			if ( ! $sizes ) {
				return new WP_Error( 'mdo', 'Vul bij minstens één maat een aantal in.' );
			}
		}
		return array( 'cfg' => $cfg, 'color' => $color, 'prints' => $sels, 'sizes' => $sizes, 'note' => mb_substr( sanitize_textarea_field( (string) ( $data['note'] ?? '' ) ), 0, 500 ) );
	}

	public static function validate( $ok, $product_id, $qty ) {
		if ( ! isset( $_POST['mdo_config'] ) ) {
			return $ok;
		}
		if ( ! isset( $_POST['mdo_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['mdo_nonce'] ) ), 'mdo_add' ) ) {
			wc_add_notice( 'Je sessie is verlopen. Ververs de pagina en probeer het opnieuw.', 'error' );
			return false;
		}
		$r = self::parse( $product_id, absint( $_POST['variation_id'] ?? 0 ), wp_unslash( $_POST['mdo_config'] ) );
		if ( is_wp_error( $r ) ) {
			wc_add_notice( $r->get_error_message(), 'error' );
			return false;
		}
		return $ok;
	}

	public static function item_data( $data, $product_id, $variation_id ) {
		if ( ! isset( $_POST['mdo_config'] ) ) {
			return $data;
		}
		$r = self::parse( $product_id, $variation_id, wp_unslash( $_POST['mdo_config'] ) );
		if ( is_wp_error( $r ) ) {
			return $data;
		}
		$data['mdo'] = array( 'prints' => $r['prints'], 'note' => $r['note'] );
		if ( $r['sizes'] ) {
			$data['mdo']['sizes'] = $r['sizes'];
		}
		if ( ! empty( $_POST['mdo_thumb'] ) ) {
			$thumb = self::make_thumb( $r['cfg'], $r['color'], wp_unslash( $_POST['mdo_thumb'] ) ); // phpcs:ignore
			if ( $thumb ) {
				$data['mdo_thumb'] = $thumb;
			}
		}
		$data['mdo_key'] = md5( wp_json_encode( $data['mdo'] ) . microtime() );
		return $data;
	}

	public static function set_prices( $cart ) {
		if ( is_admin() && ! wp_doing_ajax() ) {
			return;
		}
		$cfg_cache = array();
		foreach ( $cart->get_cart() as $key => $item ) {
			if ( empty( $item['mdo'] ) ) {
				continue;
			}
			$pid = $item['product_id'];
			if ( ! isset( $cfg_cache[ $pid ] ) ) {
				$p                 = wc_get_product( $pid );
				$cfg_cache[ $pid ] = MDO_Frontend::configurable( $p ) ? MDO_Frontend::config( $p ) : null;
			}
			$cfg = $cfg_cache[ $pid ];
			if ( ! $cfg ) {
				continue;
			}
			$color = null;
			foreach ( $cfg['colors'] as $c ) {
				if ( (int) $c['id'] === (int) $item['variation_id'] ) {
					$color = $c;
				}
			}
			if ( ! $color ) {
				continue;
			}
			$sizes = array();
			if ( ! empty( $item['mdo']['sizes'] ) ) {
				$total = 0;
				foreach ( $item['mdo']['sizes'] as $sz ) {
					$sizes[ $sz['size'] ] = (int) $sz['qty'];
					$total               += (int) $sz['qty'];
				}
				// Aantal hoort bij de maten; zet het terug als het ergens anders veranderd is.
				if ( (int) $item['quantity'] !== $total ) {
					$cart->cart_contents[ $key ]['quantity'] = $total;
					$item['quantity']                        = $total;
				}
			}
			$q = MDO_Pricing::quote( $cfg, $color, $item['quantity'], $item['mdo']['prints'], $sizes );
			if ( is_wp_error( $q ) ) {
				continue;
			}
			// Instelkosten zitten verdeeld in de stukprijs, zodat ze meeschalen met het aantal.
			$item['data']->set_price( round( MDO_Frontend::to_store_price( $q['per_pc'], $item['data'] ), 4 ) );
			$quote = array( 'setup' => $q['setup'], 'unit' => $q['unit'] );
			// Volgende staffel: hoeveel goedkoper per stuk (niet bij kleding, daar volgt het aantal uit de maten).
			if ( ! $sizes ) {
				foreach ( (array) $cfg['tiers'] as $t ) {
					if ( (int) $t > (int) $item['quantity'] ) {
						$qn = MDO_Pricing::quote( $cfg, $color, (int) $t, $item['mdo']['prints'], array() );
						if ( ! is_wp_error( $qn ) && $qn['per_pc'] < $q['per_pc'] - 0.005 ) {
							$quote['next'] = array( (int) $t, $qn['per_pc'] );
						}
						break;
					}
				}
			}
			$cart->cart_contents[ $key ]['mdo_quote'] = $quote;
		}
	}

	private static function sizes_text( array $sizes ) {
		return implode( ', ', array_map( function ( $s ) {
			return $s['qty'] . '× ' . $s['size'];
		}, $sizes ) );
	}

	private static function lines( array $mdo ) {
		$out = array();
		if ( ! empty( $mdo['sizes'] ) ) {
			$out[] = array( 'key' => 'Maten', 'value' => self::sizes_text( $mdo['sizes'] ) );
		}
		foreach ( $mdo['prints'] as $p ) {
			$font = isset( self::FONTS[ $p['font'] ] ) ? self::FONTS[ $p['font'] ] : $p['font'];
			$pms  = ! empty( $p['pms'] ) ? 'PMS ' . $p['pms'] : '';
			if ( 'text' === $p['mode'] ) {
				$kleur = trim( ( $p['ink'] ? 'kleur ' . $p['ink'] : '' ) . ( $pms ? ( $p['ink'] ? ', ' : '' ) . $pms : '' ) );
				$what  = '“' . $p['text'] . '” (' . $font . ( $kleur ? ', ' . $kleur : '' ) . ')';
			} else {
				$what = ( $p['logo'] ? 'logo: ' . ( $p['logoname'] ? $p['logoname'] : 'bestand' ) : 'logo volgt later' ) . ( $pms ? ' (' . $pms . ')' : '' );
				if ( ! empty( $p['logo_vec'] ) ) {
					$what .= ' (vectorbestand bijgevoegd)';
				}
				if ( ! empty( $p['logo_orig'] ) ) {
					$what .= ' (aangepast: ' . ( $p['logo_edits'] ? $p['logo_edits'] : 'ja' ) . ')';
				}
			}
			$cols  = $p['full'] ? 'full colour' : ( $p['colours'] . ( 1 === $p['colours'] ? ' kleur' : ' kleuren' ) );
			$out[] = array(
				'key'   => $p['face'],
				'value' => $p['techname'] . ', ' . $cols . ', ' . $p['w'] . ' × ' . $p['h'] . ' mm' . ( ! empty( $p['rot'] ) ? ', ' . $p['rot'] . '° gedraaid' : '' ) . ( self::align_text( $p ) ? ', ' . self::align_text( $p ) : '' ) . ', ' . $what,
			);
		}
		if ( ! $mdo['prints'] ) {
			$out[] = array( 'key' => 'Bedrukking', 'value' => 'Blanco' );
		}
		if ( ! empty( $mdo['note'] ) ) {
			$out[] = array( 'key' => 'Opmerking', 'value' => $mdo['note'] );
		}
		return $out;
	}

	/** Korte samenvatting van de bedrukking: "Voorkant: Laser gravure, Achterkant: Zeefdruk". */
	private static function short( array $mdo ) {
		if ( empty( $mdo['prints'] ) ) {
			return 'Blanco';
		}
		return implode( ', ', array_map( function ( $p ) {
			return $p['face'] . ': ' . $p['techname'];
		}, $mdo['prints'] ) );
	}

	/** Bedrag in de prijsweergave van de winkel (incl./excl. btw zoals ingesteld). */
	/** Prijs als gewone tekst: geen tags en geen &euro;/&nbsp;-codes. */
	private static function plain( $html ) {
		return trim( str_replace( "\xc2\xa0", ' ', html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES, 'UTF-8' ) ) );
	}

	private static function money( $excl, $product ) {
		$store = MDO_Frontend::to_store_price( (float) $excl, $product );
		return wc_price( wc_get_price_to_display( $product, array( 'price' => $store, 'qty' => 1 ) ) );
	}

	/**
	 * Gegevens onder de productnaam. Winkelwagen: korte samenvatting met uitklapbare details en "Wijzigen".
	 * Afrekenen en minicart: alleen de korte samenvatting.
	 */
	public static function show( $data, $item ) {
		if ( empty( $item['mdo'] ) ) {
			return $data;
		}
		$ctx = self::context();
		if ( ! empty( $item['mdo']['sizes'] ) ) {
			$data[] = array( 'key' => 'Maten', 'value' => esc_html( self::sizes_text( $item['mdo']['sizes'] ) ) );
		}
		$data[] = array( 'key' => 'Bedrukking', 'value' => esc_html( self::short( $item['mdo'] ) ) );
		if ( self::shortage( $item ) > 0 ) {
			$data[] = array( 'key' => 'Levering', 'value' => 'Nu niet op voorraad, leverdatum volgt' );
		}
		if ( 'rest' === $ctx && ! empty( $item['mdo_quote']['setup'] ) && ! empty( $item['data'] ) ) {
			$data[] = array( 'key' => 'Instelkosten', 'value' => self::plain( self::money( $item['mdo_quote']['setup'], $item['data'] ) ) . ' (zit in de stukprijs)' );
		}
		if ( 'cart' === $ctx ) {
			$rows = '';
			foreach ( self::lines( $item['mdo'] ) as $l ) {
				if ( 'Maten' === $l['key'] ) {
					continue;
				}
				$rows .= '<li><strong>' . esc_html( $l['key'] ) . ':</strong> ' . esc_html( $l['value'] ) . '</li>';
			}
			$edit = ! empty( $item['key'] ) ? add_query_arg( 'mdo_edit', $item['key'], get_permalink( $item['product_id'] ) ) : '';
			// Blanco zonder opmerking: geen details, alleen "Wijzigen".
			$det = ( empty( $item['mdo']['prints'] ) && empty( $item['mdo']['note'] ) ) ? '' : '<details class="mdo-ci-det"><summary>Bekijk details</summary><ul>' . $rows . '</ul></details>';
			$data[] = array(
				'key'     => 'Ontwerp',
				'value'   => '',
				'display' => '<span class="mdo-ci">' . $det . ( $edit ? '<a class="mdo-ci-edit" href="' . esc_url( $edit ) . '">' . ( $det ? 'Wijzigen' : 'Bedrukking toevoegen' ) . '</a>' : '' ) . '</span>',
			);
		}
		return $data;
	}

	// ---------- prijzen in de winkelwagen ----------

	/** Kolom "Prijs": stukprijs met "p/st". */
	public static function item_price( $html, $item, $key ) {
		if ( empty( $item['mdo'] ) ) {
			return $html;
		}
		return $html . ' <span class="mdo-ci-pc">p/st</span>';
	}

	/** Kolom "Subtotaal": totaal groot, daaronder aantal × stukprijs en wat erin zit. */
	public static function item_subtotal( $html, $item, $key ) {
		if ( empty( $item['mdo'] ) || 'checkout' === self::context() || empty( $item['data'] ) ) {
			return $html;
		}
		$pc   = WC()->cart ? WC()->cart->get_product_price( $item['data'] ) : '';
		$line = (int) $item['quantity'] > 1 ? (int) $item['quantity'] . ' st. × ' . $pc : '';
		$inc  = empty( $item['mdo']['prints'] ) ? '' : 'incl. bedrukking';
		if ( ! empty( $item['mdo_quote']['setup'] ) ) {
			$inc .= ', waarvan ' . self::money( $item['mdo_quote']['setup'], $item['data'] ) . ' eenmalige instelkosten';
		}
		$sub = implode( '<br>', array_filter( array( $line, $inc ) ) );
		return '<strong class="mdo-ci-total">' . $html . '</strong>' . ( $sub ? '<span class="mdo-ci-sub">' . $sub . '</span>' : '' );
	}

	// ---------- plaatje van het ontwerp ----------

	private static function thumb_url( $token ) {
		if ( ! is_string( $token ) || ! preg_match( '#^thumbs/\d{6}/[a-f0-9]{32}\.jpg$#', $token ) ) {
			return '';
		}
		return file_exists( MDO_Settings::upload_dir()['base'] . $token ) ? MDO_Settings::upload_dir()['url'] . $token : '';
	}

	private static function thumb_img( $url, $alt ) {
		return '<img src="' . esc_url( $url ) . '" alt="' . esc_attr( $alt ) . '" class="attachment-woocommerce_thumbnail size-woocommerce_thumbnail mdo-design-thumb" width="300" height="300" style="max-width:100%;height:auto" loading="lazy">';
	}

	public static function thumb( $html, $item, $key ) {
		$url = self::thumb_url( $item['mdo_thumb'] ?? '' );
		return $url ? self::thumb_img( $url, 'Jouw ontwerp' ) : $html;
	}

	/** Blok-winkelwagen en -afrekenen (Store API). */
	public static function block_images( $images, $item, $key ) {
		$url = self::thumb_url( $item['mdo_thumb'] ?? '' );
		if ( ! $url ) {
			return $images;
		}
		return array(
			(object) array(
				'id'        => 0,
				'src'       => $url,
				'thumbnail' => $url,
				'srcset'    => '',
				'sizes'     => '',
				'name'      => 'Jouw ontwerp',
				'alt'       => 'Jouw ontwerp',
			),
		);
	}

	public static function order_thumb( $html, $item_id, $item ) {
		$url = is_object( $item ) ? (string) $item->get_meta( '_mdo_thumb' ) : '';
		return $url ? '<img src="' . esc_url( $url ) . '" alt="Ontwerp" width="150" height="150">' : $html;
	}

	public static function mail_thumb( $html, $item ) {
		$url = is_object( $item ) ? (string) $item->get_meta( '_mdo_thumb' ) : '';
		return $url ? '<div style="margin-bottom:5px"><img src="' . esc_url( $url ) . '" alt="Ontwerp" width="64" height="64" style="vertical-align:middle;margin-right:10px"></div>' : $html;
	}

	/** Beheer: interne gegevens niet tonen bij de bestelregel. */
	public static function hidden_meta( $keys ) {
		return array_merge( (array) $keys, array( '_mdo_short', '_mdo_thumb', '_mdo_config', '_mdo_setup' ) );
	}

	/** Beheer: "_mdo_logo_front" wordt "Logobestand (front)". */
	public static function meta_key_label( $key, $meta ) {
		$k = is_object( $meta ) ? (string) $meta->key : '';
		if ( 0 === strpos( $k, '_mdo_logovec_' ) ) {
			return 'Vectorbestand (' . esc_html( substr( $k, 13 ) ) . ')';
		}
		if ( 0 === strpos( $k, '_mdo_logoorig_' ) ) {
			return 'Origineel logo (' . esc_html( substr( $k, 14 ) ) . ')';
		}
		return 0 === strpos( $k, '_mdo_logo_' ) ? 'Logobestand (' . esc_html( substr( $k, 10 ) ) . ')' : $key;
	}

	public static function meta_value_label( $value, $meta ) {
		$k = is_object( $meta ) ? (string) $meta->key : '';
		if ( 0 !== strpos( $k, '_mdo_logo_' ) && 0 !== strpos( $k, '_mdo_logoorig_' ) && 0 !== strpos( $k, '_mdo_logovec_' ) ) {
			return $value;
		}
		$url = (string) $meta->value;
		return '<a href="' . esc_url( $url ) . '" target="_blank" rel="noopener">Downloaden (' . esc_html( strtoupper( (string) pathinfo( (string) wp_parse_url( $url, PHP_URL_PATH ), PATHINFO_EXTENSION ) ) ) . ')</a>';
	}

	/**
	 * Zet de opdruklaag (PNG uit de browser, al op de maat van het drukvlak) op de productfoto.
	 * De browser kan dit zelf niet: de foto's van Midocean mag hij niet als afbeelding opslaan.
	 */
	public static function make_thumb( $cfg, $color, $raw ) {
		if ( ! function_exists( 'imagecreatefromstring' ) || ! function_exists( 'imagecreatetruecolor' ) ) {
			return '';
		}
		$t   = json_decode( (string) $raw, true );
		$art = is_array( $t ) ? (string) ( $t['art'] ?? '' ) : '';
		if ( 0 !== strpos( $art, 'data:image/png;base64,' ) || strlen( $art ) > 4000000 ) {
			return '';
		}
		$pos = null;
		foreach ( $cfg['faces'] as $f ) {
			foreach ( $f['positions'] as $p ) {
				if ( $p['id'] === ( $t['pos'] ?? '' ) ) {
					$pos = $p;
				}
			}
		}
		if ( ! $pos || empty( $pos['box'] ) || count( $pos['box'] ) < 4 ) {
			return '';
		}
		$bytes = self::image_bytes( self::pos_img( $pos, $color ) );
		$photo = $bytes ? @imagecreatefromstring( $bytes ) : false; // phpcs:ignore
		$layer = @imagecreatefromstring( (string) base64_decode( substr( $art, 22 ), true ) ); // phpcs:ignore
		if ( ! $photo || ! $layer ) {
			return '';
		}
		$S   = 400;
		$out = imagecreatetruecolor( $S, $S );
		$hex = ltrim( (string) MDO_Settings::get( 'img_bg' ), '#' );
		$hex = preg_match( '/^[0-9a-fA-F]{6}$/', $hex ) ? $hex : 'FFFFFF';
		imagefill( $out, 0, 0, imagecolorallocate( $out, hexdec( substr( $hex, 0, 2 ) ), hexdec( substr( $hex, 2, 2 ) ), hexdec( substr( $hex, 4, 2 ) ) ) );
		$W = imagesx( $photo );
		$H = imagesy( $photo );
		$k = min( ( $S * 0.9 ) / $W, ( $S * 0.9 ) / $H );
		$dw = max( 1, (int) round( $W * $k ) );
		$dh = max( 1, (int) round( $H * $k ) );
		$dx = (int) round( ( $S - $dw ) / 2 );
		$dy = (int) round( ( $S - $dh ) / 2 );
		// Witte achtergrond van de foto wordt de beige winkelkleur (vermenigvuldigen, zoals in de shop).
		self::paste( $out, $photo, $dx, $dy, $dw, $dh, true );
		$b  = array_map( 'floatval', $pos['box'] );
		$bx = (int) round( $dx + $b[0] * $k );
		$by = (int) round( $dy + $b[1] * $k );
		$bw = max( 1, (int) round( ( $b[2] - $b[0] ) * $k ) );
		$bh = max( 1, (int) round( ( $b[3] - $b[1] ) * $k ) );
		self::paste( $out, $layer, $bx, $by, $bw, $bh, ! empty( $t['blend'] ) );
		$sub = gmdate( 'Ym' );
		$dir = MDO_Settings::upload_dir()['base'] . 'thumbs/' . $sub . '/';
		wp_mkdir_p( $dir );
		if ( ! file_exists( $dir . 'index.html' ) ) {
			file_put_contents( $dir . 'index.html', '' ); // phpcs:ignore
		}
		$token = 'thumbs/' . $sub . '/' . bin2hex( random_bytes( 16 ) ) . '.jpg';
		$ok    = imagejpeg( $out, MDO_Settings::upload_dir()['base'] . $token, 86 );
		imagedestroy( $out );
		imagedestroy( $photo );
		imagedestroy( $layer );
		return $ok ? $token : '';
	}

	/**
	 * Plaatje "product met logo" maken zonder browser (voor regels waar het ontbreekt, bijv. oudere bestellingen).
	 * Werkt voor logo's die als plaatje te lezen zijn (png/jpg/gif/webp, of het voorbeeld van een pdf/eps/ai).
	 * Slaat de link op in de regel en geeft hem terug ('' als het niet lukt).
	 */
	public static function ensure_thumb( $item, $force = false ) {
		if ( ! is_a( $item, 'WC_Order_Item_Product' ) ) {
			return '';
		}
		$have = (string) $item->get_meta( '_mdo_thumb' );
		if ( $have && ! $force ) {
			return $have;
		}
		$mdo = $item->get_meta( '_mdo_config' );
		$var = $item->get_product();
		$prod = $var && $var->get_parent_id() ? wc_get_product( $var->get_parent_id() ) : $var;
		if ( ! is_array( $mdo ) || ! $prod || ! class_exists( 'MDO_Frontend' ) || ! function_exists( 'imagecreatetruecolor' ) ) {
			return $have;
		}
		$cfg   = MDO_Frontend::config( $prod );
		$color = null;
		foreach ( (array) ( $cfg['colors'] ?? array() ) as $c ) {
			if ( (int) $c['id'] === (int) $item->get_variation_id() ) {
				$color = $c;
			}
		}
		if ( ! $color ) {
			return $have;
		}
		$base = MDO_Settings::upload_dir()['base'] . 'logos/';
		foreach ( (array) ( $mdo['prints'] ?? array() ) as $pr ) {
			if ( 'logo' !== ( $pr['mode'] ?? '' ) || empty( $pr['logo'] ) ) {
				continue;
			}
			$file = $base . $pr['logo'];
			if ( preg_match( '/\.(pdf|eps|ai)$/i', $file ) ) {
				$file .= '.png';
			}
			if ( ! preg_match( '/\.(png|jpe?g|gif|webp)$/i', $file ) || ! is_file( $file ) ) {
				continue;
			}
			$pos = null;
			foreach ( $cfg['faces'] as $f ) {
				foreach ( $f['positions'] as $pp ) {
					if ( $pp['id'] === $pr['position'] ) {
						$pos = $pp;
					}
				}
			}
			$art = $pos ? self::art_from_logo( $pos, $pr, $file ) : '';
			if ( ! $art ) {
				continue;
			}
			$token = self::make_thumb( $cfg, $color, wp_json_encode( array( 'pos' => $pos['id'], 'art' => $art, 'blend' => 0 ) ) );
			if ( $token ) {
				$url = self::thumb_url( $token );
				$item->update_meta_data( '_mdo_thumb', $url );
				$item->save_meta_data();
				return $url;
			}
		}
		return $have;
	}

	/** Zelfde als artLayer() in de configurator: logo op ware grootte, uitlijning en draaiing, in het drukvlak. */
	private static function art_from_logo( $pos, $pr, $file ) {
		$b = array_map( 'floatval', (array) ( $pos['box'] ?? array() ) );
		if ( count( $b ) < 4 ) {
			return '';
		}
		$bw = $b[2] - $b[0];
		$bh = $b[3] - $b[1];
		if ( $bw <= 0 || $bh <= 0 || empty( $pos['w'] ) || empty( $pos['h'] ) ) {
			return '';
		}
		$logo = @imagecreatefromstring( (string) file_get_contents( $file ) ); // phpcs:ignore
		if ( ! $logo ) {
			return '';
		}
		$k  = 600 / max( $bw, $bh );
		$W  = max( 1, (int) round( $bw * $k ) );
		$H  = max( 1, (int) round( $bh * $k ) );
		$aw = $W * min( 1, (float) $pr['w'] / (float) $pos['w'] );
		$ah = $H * min( 1, (float) $pr['h'] / (float) $pos['h'] );
		$x0 = 'l' === $pr['al'] ? 0 : ( 'r' === $pr['al'] ? $W - $aw : ( $W - $aw ) / 2 );
		$y0 = 't' === $pr['va'] ? 0 : ( 'b' === $pr['va'] ? $H - $ah : ( $H - $ah ) / 2 );
		$rot  = (int) ( $pr['rot'] ?? 0 );
		$vert = 90 === $rot || 270 === $rot;
		$cw   = $vert ? $ah : $aw;
		$ch   = $vert ? $aw : $ah;
		$lw   = imagesx( $logo );
		$lh   = imagesy( $logo );
		$sc   = min( $cw / $lw, $ch / $lh );
		$dw   = max( 1, (int) round( $lw * $sc ) );
		$dh   = max( 1, (int) round( $lh * $sc ) );
		$fit  = imagecreatetruecolor( $dw, $dh );
		imagealphablending( $fit, false );
		imagesavealpha( $fit, true );
		imagefill( $fit, 0, 0, imagecolorallocatealpha( $fit, 0, 0, 0, 127 ) );
		imagecopyresampled( $fit, $logo, 0, 0, 0, 0, $dw, $dh, $lw, $lh );
		imagedestroy( $logo );
		if ( $rot ) {
			$r = imagerotate( $fit, 360 - $rot, imagecolorallocatealpha( $fit, 0, 0, 0, 127 ) );
			if ( $r ) {
				imagedestroy( $fit );
				$fit = $r;
				imagealphablending( $fit, false );
				imagesavealpha( $fit, true );
			}
		}
		$out = imagecreatetruecolor( $W, $H );
		imagealphablending( $out, false );
		imagesavealpha( $out, true );
		imagefill( $out, 0, 0, imagecolorallocatealpha( $out, 0, 0, 0, 127 ) );
		imagealphablending( $out, true );
		$fx = (int) round( $x0 + $aw / 2 - imagesx( $fit ) / 2 );
		$fy = (int) round( $y0 + $ah / 2 - imagesy( $fit ) / 2 );
		imagecopy( $out, $fit, $fx, $fy, 0, 0, imagesx( $fit ), imagesy( $fit ) );
		imagedestroy( $fit );
		imagealphablending( $out, false );
		imagesavealpha( $out, true );
		ob_start();
		imagepng( $out );
		$png = ob_get_clean();
		imagedestroy( $out );
		return $png ? 'data:image/png;base64,' . base64_encode( $png ) : '';
	}

	/** Afbeelding geschaald op een plek zetten; met $multiply als "vermenigvuldigen" (glans en structuur blijven zichtbaar). */
	private static function paste( $dst, $src, $x, $y, $w, $h, $multiply ) {
		$tmp = imagecreatetruecolor( $w, $h );
		imagealphablending( $tmp, false );
		imagesavealpha( $tmp, true );
		imagefill( $tmp, 0, 0, imagecolorallocatealpha( $tmp, 255, 255, 255, 127 ) );
		imagecopyresampled( $tmp, $src, 0, 0, 0, 0, $w, $h, imagesx( $src ), imagesy( $src ) );
		if ( ! $multiply ) {
			imagealphablending( $dst, true );
			imagecopy( $dst, $tmp, $x, $y, 0, 0, $w, $h );
			imagedestroy( $tmp );
			return;
		}
		// Vermenigvuldigen met de doorzichtigheid erbij (GD's eigen effect gaat mis bij doorzichtige pixels).
		$dw = imagesx( $dst );
		$dh = imagesy( $dst );
		for ( $j = 0; $j < $h; $j++ ) {
			$yy = $y + $j;
			if ( $yy < 0 || $yy >= $dh ) {
				continue;
			}
			for ( $i = 0; $i < $w; $i++ ) {
				$xx = $x + $i;
				if ( $xx < 0 || $xx >= $dw ) {
					continue;
				}
				$c = imagecolorat( $tmp, $i, $j );
				$a = 1 - ( ( $c >> 24 ) & 127 ) / 127;
				if ( $a <= 0 ) {
					continue;
				}
				$d = imagecolorat( $dst, $xx, $yy );
				$r = ( $d >> 16 ) & 255;
				$g = ( $d >> 8 ) & 255;
				$b = $d & 255;
				$r = (int) round( $r + ( $r * ( ( $c >> 16 ) & 255 ) / 255 - $r ) * $a );
				$g = (int) round( $g + ( $g * ( ( $c >> 8 ) & 255 ) / 255 - $g ) * $a );
				$b = (int) round( $b + ( $b * ( $c & 255 ) / 255 - $b ) * $a );
				imagesetpixel( $dst, $xx, $yy, ( $r << 16 ) | ( $g << 8 ) | $b );
			}
		}
		imagedestroy( $tmp );
	}

	/** Dezelfde foto als het voorbeeld in de configurator (zie posImg in configurator.js). */
	private static function pos_img( $pos, $color ) {
		$imgs = (array) ( $pos['images'] ?? array() );
		if ( ! empty( $imgs[ $color['code'] ] ) ) {
			return $imgs[ $color['code'] ];
		}
		foreach ( $imgs as $k => $u ) {
			if ( '' !== (string) $k && preg_match( '/-' . preg_quote( (string) $k, '/' ) . '(-|$)/i', (string) $color['sku'] ) ) {
				return $u;
			}
		}
		return $imgs ? reset( $imgs ) : (string) $color['image'];
	}

	/** Foto ophalen: eigen uploads van schijf, Midocean via de cache van de mockup-maker. */
	public static function image_bytes( $url ) {
		$url = (string) $url;
		if ( '' === $url ) {
			return '';
		}
		$up   = wp_upload_dir();
		$bare = function ( $u ) {
			return preg_replace( '#^https?://(www\.)?#i', '', (string) $u );
		};
		if ( 0 === strpos( $bare( $url ), $bare( $up['baseurl'] ) ) ) {
			// Eigen bestand (ook als de link met http en de site met https werkt, of andersom).
			$path = realpath( $up['basedir'] . substr( $bare( $url ), strlen( $bare( $up['baseurl'] ) ) ) );
			return ( $path && 0 === strpos( $path, realpath( $up['basedir'] ) ) && is_file( $path ) ) ? (string) file_get_contents( $path ) : ''; // phpcs:ignore
		}
		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		if ( ! $host || ! preg_match( '/(^|\.)midocean\.com$/', $host ) || 'https' !== wp_parse_url( $url, PHP_URL_SCHEME ) ) {
			return '';
		}
		$file = self::fetch_cached( $url, 15 );
		if ( '' === $file ) {
			return '';
		}
		return (string) file_get_contents( $file ); // phpcs:ignore
	}

	/**
	 * Midocean-foto in de cache zetten; geeft het bestandspad terug ('' als het niet lukt).
	 * Midocean stuurt opdrukfoto's als application/octet-stream, dus we kijken naar de inhoud, niet naar de kop.
	 */
	public static function fetch_cached( $url, $timeout = 15 ) {
		$file = MDO_Settings::cache_dir( 'img' ) . md5( $url );
		if ( file_exists( $file ) && filesize( $file ) > 0 ) {
			return $file;
		}
		$r = wp_safe_remote_get( $url, array( 'timeout' => $timeout ) );
		if ( is_wp_error( $r ) || 200 !== wp_remote_retrieve_response_code( $r ) ) {
			return '';
		}
		$body = (string) wp_remote_retrieve_body( $r );
		$info = '' !== $body ? @getimagesizefromstring( $body ) : false; // phpcs:ignore
		if ( ! $info || empty( $info['mime'] ) || 0 !== strpos( $info['mime'], 'image/' ) ) {
			return '';
		}
		file_put_contents( $file, $body ); // phpcs:ignore
		file_put_contents( $file . '.type', $info['mime'] ); // phpcs:ignore
		return $file;
	}

	// ---------- ontwerp wijzigen vanuit de winkelwagen ----------

	/** Gegevens om de configurator met een bestaande winkelwagenregel te vullen (?mdo_edit=sleutel). */
	public static function edit_data( $product_id ) {
		$key = isset( $_GET['mdo_edit'] ) ? sanitize_key( wp_unslash( $_GET['mdo_edit'] ) ) : ''; // phpcs:ignore
		if ( ! $key || ! function_exists( 'WC' ) || ! WC()->cart ) {
			return null;
		}
		$item = WC()->cart->get_cart_item( $key );
		if ( ! $item || empty( $item['mdo'] ) || (int) $item['product_id'] !== (int) $product_id ) {
			return null;
		}
		return array(
			'key'       => $key,
			'variation' => (int) $item['variation_id'],
			'qty'       => (int) $item['quantity'],
			'mdo'       => $item['mdo'],
			'logoBase'  => MDO_Settings::upload_dir()['url'] . 'logos/',
		);
	}

	/** Na "Wijziging opslaan": de oude regel weghalen. */
	public static function replace( $new_key ) {
		if ( empty( $_POST['mdo_replace'] ) || ! WC()->cart ) { // phpcs:ignore
			return;
		}
		$old = sanitize_key( wp_unslash( $_POST['mdo_replace'] ) ); // phpcs:ignore
		if ( $old && $old !== $new_key && WC()->cart->get_cart_item( $old ) ) {
			WC()->cart->remove_cart_item( $old );
		}
	}

	public static function replace_redirect( $url ) {
		return empty( $_POST['mdo_replace'] ) ? $url : wc_get_cart_url(); // phpcs:ignore
	}

	public static function replace_message( $msg ) {
		return empty( $_POST['mdo_replace'] ) ? $msg : 'Je ontwerp is bijgewerkt.'; // phpcs:ignore
	}

	public static function order_meta( $item, $cart_key, $values, $order ) {
		$short = self::shortage( $values );
		if ( $short > 0 ) {
			$item->add_meta_data( 'Levering', 'Nu niet op voorraad, leverdatum volgt' );
			$item->add_meta_data( '_mdo_short', $short );
		}
		if ( empty( $values['mdo'] ) ) {
			return;
		}
		self::apply_to_item( $item, $values['mdo'], $values['mdo_quote']['setup'] ?? 0, $values['mdo_thumb'] ?? '' );
	}

	/**
	 * Ontwerpgegevens op een bestelregel zetten (nieuw of bijwerken).
	 * $setup: instelkosten (excl. btw); null = bestaande regel laten staan.
	 * $thumb: token van het plaatje (thumbs/…); null of '' = bestaand plaatje laten staan.
	 */
	public static function apply_to_item( $item, array $mdo, $setup = null, $thumb = null ) {
		$old = $item->get_meta( '_mdo_config' );
		if ( is_array( $old ) ) {
			foreach ( self::lines( $old ) as $l ) {
				$item->delete_meta_data( $l['key'] );
			}
			foreach ( (array) ( $old['prints'] ?? array() ) as $p ) {
				$item->delete_meta_data( '_mdo_logo_' . sanitize_key( $p['position'] ) );
				$item->delete_meta_data( '_mdo_logoorig_' . sanitize_key( $p['position'] ) );
				$item->delete_meta_data( '_mdo_logovec_' . sanitize_key( $p['position'] ) );
			}
			$item->delete_meta_data( '_mdo_config' );
		}
		foreach ( self::lines( $mdo ) as $l ) {
			$item->add_meta_data( $l['key'], $l['value'] );
		}
		if ( null !== $setup ) {
			$item->delete_meta_data( 'Instelkosten' );
			if ( $setup > 0 ) {
				$item->add_meta_data( 'Instelkosten', self::plain( wc_price( $setup ) ) . ' (excl. btw, zit in de stukprijs)' );
			}
		}
		$url = $thumb ? self::thumb_url( $thumb ) : '';
		if ( $url ) {
			$item->update_meta_data( '_mdo_thumb', $url );
		}
		$base = MDO_Settings::upload_dir()['url'] . 'logos/';
		foreach ( $mdo['prints'] as $p ) {
			if ( $p['logo'] ) {
				$item->add_meta_data( '_mdo_logo_' . sanitize_key( $p['position'] ), $base . $p['logo'] );
				if ( ! empty( $p['logo_orig'] ) ) {
					$item->add_meta_data( '_mdo_logoorig_' . sanitize_key( $p['position'] ), $base . $p['logo_orig'] );
				}
				if ( ! empty( $p['logo_vec'] ) ) {
					$item->add_meta_data( '_mdo_logovec_' . sanitize_key( $p['position'] ), $base . $p['logo_vec'] );
				}
			}
		}
		$item->add_meta_data( '_mdo_config', $mdo );
	}

	/** Logo-upload vanuit de configurator. Bestanden krijgen een willekeurige naam. */
	public static function upload() {
		check_ajax_referer( 'mdo_logo', 'nonce' );
		if ( empty( $_FILES['file'] ) || ! empty( $_FILES['file']['error'] ) ) {
			wp_send_json_error( 'Upload mislukt.' );
		}
		$f    = $_FILES['file'];
		$name = sanitize_file_name( wp_unslash( $f['name'] ) );
		$ext  = strtolower( pathinfo( $name, PATHINFO_EXTENSION ) );
		if ( ! in_array( $ext, self::LOGO_EXT, true ) ) {
			wp_send_json_error( 'Dit bestandstype kan niet. Gebruik PDF, EPS, AI, SVG, PNG of JPG.' );
		}
		if ( (int) $f['size'] > self::MAX_LOGO ) {
			wp_send_json_error( 'Bestand is groter dan 20 MB.' );
		}
		$sub = gmdate( 'Ym' );
		$dir = MDO_Settings::upload_dir()['base'] . 'logos/' . $sub . '/';
		wp_mkdir_p( $dir );
		if ( ! file_exists( $dir . 'index.html' ) ) {
			file_put_contents( $dir . 'index.html', '' );
		}
		// SVG kan scripts bevatten: alleen een schone tekening accepteren (anders kan een bestand code uitvoeren bij openen).
		if ( 'svg' === $ext ) {
			$svg = (string) file_get_contents( $f['tmp_name'] ); // phpcs:ignore
			if ( ! preg_match( '/<svg[\s>]/i', $svg ) || preg_match( '/<script|<foreignObject|<iframe|<embed|<object|\son[a-z]+\s*=|javascript:|data:text\/html|<!ENTITY/i', $svg ) ) {
				wp_send_json_error( 'Dit SVG-bestand kunnen we niet gebruiken. Probeer een PNG of PDF.' );
			}
		}
		$token = $sub . '/' . bin2hex( random_bytes( 16 ) ) . '.' . $ext;
		if ( ! move_uploaded_file( $f['tmp_name'], MDO_Settings::upload_dir()['base'] . 'logos/' . $token ) ) {
			wp_send_json_error( 'Upload mislukt.' );
		}
		$preview = in_array( $ext, array( 'png', 'jpg', 'jpeg' ), true ) ? MDO_Settings::upload_dir()['url'] . 'logos/' . $token : '';
		// PDF, EPS en AI: met Imagick een PNG-voorbeeld maken (het originele bestand blijft voor de drukker).
		if ( in_array( $ext, array( 'pdf', 'eps', 'ai', 'svg' ), true ) && self::vector_preview( MDO_Settings::upload_dir()['base'] . 'logos/' . $token ) ) {
			$preview = MDO_Settings::upload_dir()['url'] . 'logos/' . $token . '.png';
		}
		wp_send_json_success( array( 'token' => $token, 'name' => $name, 'preview' => $preview ) );
	}

	/** Eerste pagina van een PDF/EPS/AI als PNG met doorzichtige achtergrond, lege rand eraf, max. 1600 px. */
	public static function vector_preview( $file ) {
		if ( ! class_exists( 'Imagick' ) ) {
			return false;
		}
		$out = $file . '.png';
		try {
			$im = new Imagick();
			$im->setResolution( 300, 300 );
			$im->setBackgroundColor( new ImagickPixel( 'transparent' ) );
			$im->readImage( $file . '[0]' );
			if ( Imagick::COLORSPACE_CMYK === $im->getImageColorspace() ) {
				$im->transformImageColorspace( Imagick::COLORSPACE_SRGB );
			}
			$im->setImageBackgroundColor( new ImagickPixel( 'transparent' ) );
			$im = $im->mergeImageLayers( Imagick::LAYERMETHOD_MERGE );
			$im->trimImage( 0 );
			$im->setImagePage( 0, 0, 0, 0 );
			if ( max( $im->getImageWidth(), $im->getImageHeight() ) > 1600 ) {
				$im->thumbnailImage( 1600, 1600, true );
			}
			if ( $im->getImageWidth() < 2 || $im->getImageHeight() < 2 ) {
				$im->clear();
				return false;
			}
			$im->setImageFormat( 'png32' );
			$ok = $im->writeImage( $out );
			$im->clear();
			return $ok && file_exists( $out ) && filesize( $out ) > 0;
		} catch ( \Throwable $e ) {
			MDO_Log::error( 'Logo-voorbeeld maken lukte niet (' . strtoupper( pathinfo( $file, PATHINFO_EXTENSION ) ) . '): ' . $e->getMessage() );
			if ( file_exists( $out ) ) {
				wp_delete_file( $out );
			}
			return false;
		}
	}

	/** "uitgelijnd links boven", of leeg bij midden. */
	public static function align_text( $p ) {
		$parts = array();
		$h     = array( 'l' => 'links', 'r' => 'rechts' );
		$v     = array( 't' => 'boven', 'b' => 'onder' );
		if ( isset( $h[ $p['al'] ?? '' ] ) ) {
			$parts[] = $h[ $p['al'] ];
		}
		if ( isset( $v[ $p['va'] ?? '' ] ) ) {
			$parts[] = $v[ $p['va'] ];
		}
		return $parts ? 'uitgelijnd ' . implode( ' ', $parts ) : '';
	}

	/** Kleding: de maat van de eerste variant niet tonen; de maten staan in de regel "Maten". */
	public static function drop_size_attr( $item ) {
		if ( ! empty( $item['mdo']['sizes'] ) && ! empty( $item['variation'] ) ) {
			foreach ( array_keys( $item['variation'] ) as $k ) {
				if ( false !== stripos( $k, 'maat' ) || false !== stripos( $k, 'size' ) ) {
					unset( $item['variation'][ $k ] );
				}
			}
		}
		return $item;
	}

	/** Kleding: aantal in de winkelwagen niet los aanpasbaar (het hoort bij de maten). */
	public static function fixed_qty( $html, $key, $item ) {
		if ( ! empty( $item['mdo']['sizes'] ) ) {
			return '<span class="mdo-fixed-qty">' . (int) $item['quantity'] . '</span><input type="hidden" name="cart[' . esc_attr( $key ) . '][qty]" value="' . (int) $item['quantity'] . '">';
		}
		// Tip: bij de volgende staffel per stuk goedkoper (klik zet het aantal en werkt de winkelwagen bij).
		if ( ! empty( $item['mdo_quote']['next'] ) && ! empty( $item['data'] ) && 'cart' === self::context() ) {
			$n     = $item['mdo_quote']['next'];
			$html .= '<a href="#" class="mdo-ci-tip" data-mdo-qty="' . (int) $n[0] . '" data-mdo-key="' . esc_attr( $key ) . '">Bij ' . esc_html( number_format_i18n( (int) $n[0] ) ) . ' st. ' . wp_strip_all_tags( self::money( $n[1], $item['data'] ) ) . ' p/st</a>';
		}
		return $html;
	}

	/**
	 * Nabestellen toestaan als Midocean al een levering gepland heeft, en bij kleding
	 * (daar controleert de configurator de voorraad per maat; WooCommerce ziet alleen één maat).
	 */
	/** Minicart: "250 st. · € 1.554,24" (totaal) in plaats van "250 × € 6,22". */
	public static function mini_qty( $html, $item, $key ) {
		if ( empty( $item['mdo'] ) || ! WC()->cart || empty( $item['data'] ) ) {
			return $html;
		}
		return '<span class="quantity">' . (int) $item['quantity'] . ' st. · ' . WC()->cart->get_product_subtotal( $item['data'], (int) $item['quantity'] ) . '</span>';
	}

	/** Teller bij het winkelmandje: een bedrukt product telt als 1, niet als 50 stuks. */
	public static function contents_count( $count ) {
		if ( ! WC()->cart ) {
			return $count;
		}
		$n = 0;
		foreach ( WC()->cart->get_cart() as $item ) {
			$n += empty( $item['mdo'] ) ? (int) $item['quantity'] : 1;
		}
		return $n;
	}

	// ---------- niet op voorraad: toch bestellen en betalen, leverdatum volgt ----------

	private static function is_mdo( $product ) {
		if ( ! $product || ! is_object( $product ) ) {
			return false;
		}
		if ( $product->is_type( 'variation' ) ) {
			return '' !== (string) $product->get_meta( '_mdo_color_code' ) || (bool) get_post_meta( $product->get_parent_id(), '_mdo_master_code', true );
		}
		return (bool) $product->get_meta( '_mdo_master_code' );
	}

	public static function allow_backorder( $allowed, $product_id, $product = null ) {
		return $allowed || self::is_mdo( $product );
	}

	public static function in_stock( $in, $product ) {
		return $in || self::is_mdo( $product );
	}

	/** Tekort voor deze regel (0 = genoeg voorraad). */
	private static function shortage( $item ) {
		$p = $item['data'] ?? null;
		if ( ! $p || ! is_object( $p ) || ! $p->managing_stock() || null === $p->get_stock_quantity() ) {
			return 0;
		}
		if ( ! empty( $item['mdo']['sizes'] ) ) {
			return 0; // maten: voorraad per maat wordt in de configurator al getoond
		}
		return max( 0, (int) $item['quantity'] - max( 0, (int) $p->get_stock_quantity() ) );
	}

	public static function stock_notice() {
		if ( ! WC()->cart ) {
			return;
		}
		foreach ( WC()->cart->get_cart() as $item ) {
			if ( self::shortage( $item ) > 0 ) {
				echo '<p class="mdo-stock-info">Niet alles is nu op voorraad. Je kunt gewoon bestellen; we laten je daarna weten wanneer het geleverd wordt.</p>';
				return;
			}
		}
	}

	public static function stock_order_note( $order ) {
		$lines = array();
		foreach ( $order->get_items() as $it ) {
			$short = (int) $it->get_meta( '_mdo_short' );
			if ( $short > 0 ) {
				$lines[] = $it->get_name() . ': ' . $short . ' st. tekort';
			}
		}
		if ( $lines ) {
			$order->add_order_note( 'Niet op voorraad – leverdatum doorgeven aan klant. ' . implode( '; ', $lines ) . '.' );
		}
	}
}
