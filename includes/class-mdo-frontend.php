<?php
/**
 * Vervangt op Midocean-producten het standaard bestelblok door de configurator.
 * De rest van de productpagina (thema, galerij, tabbladen) blijft ongewijzigd.
 */

defined( 'ABSPATH' ) || exit;

class MDO_Frontend {
	const TIERS = array( 50, 100, 250, 500, 1000, 2500 );

	public static function init() {
		add_action( 'woocommerce_before_single_product', array( __CLASS__, 'maybe_replace' ) );
		add_filter( 'body_class', array( __CLASS__, 'body_class' ) );
		add_filter( 'woocommerce_product_tabs', array( __CLASS__, 'specs_tab' ), 20 );
		// Minder tabbladen: "Aanvullende informatie" gaat in Specificaties, beoordelingen staan los onder de tabs.
		add_filter( 'woocommerce_product_tabs', array( __CLASS__, 'slim_tabs' ), 98 );
		add_action( 'woocommerce_after_single_product_summary', array( __CLASS__, 'reviews_block' ), 14 );
		add_action( 'wp_ajax_mdo_doc', array( __CLASS__, 'doc' ) );
		add_action( 'wp_ajax_nopriv_mdo_doc', array( __CLASS__, 'doc' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'pdf_assets' ) );
	}

	public static function configurable( $product ) {
		return $product
			&& MDO_Settings::get( 'configurator' )
			&& $product->is_type( 'variable' )
			&& $product->get_meta( '_mdo_master_code' )
			&& $product->get_meta( MDO_Printdata::META )
			&& get_option( 'mdo_printprices' );
	}

	public static function body_class( $classes ) {
		if ( is_product() ) {
			$product = wc_get_product( get_queried_object_id() );
			if ( self::configurable( $product ) ) {
				$classes[] = 'mdo-configured';
			}
		}
		return $classes;
	}

	public static function maybe_replace() {
		global $product;
		if ( ! self::configurable( $product ) ) {
			return;
		}
		// Het standaard bestelblok weghalen, ook als het thema het op een andere plek of
		// prioriteit heeft gezet (Zigcy Lite toonde het anders onder de configurator).
		global $wp_filter;
		foreach ( $wp_filter as $hook => $obj ) {
			if ( 0 !== strpos( $hook, 'woocommerce_' ) || ! is_object( $obj ) || empty( $obj->callbacks ) ) {
				continue;
			}
			foreach ( $obj->callbacks as $prio => $cbs ) {
				foreach ( $cbs as $cb ) {
					if ( 'woocommerce_template_single_add_to_cart' === $cb['function'] ) {
						remove_action( $hook, 'woocommerce_template_single_add_to_cart', $prio );
					}
				}
			}
		}
		add_action( 'woocommerce_single_product_summary', array( __CLASS__, 'render' ), 30 );
		// Eén prijs: de "vanaf"-prijs van de configurator (incl. bedrukking) in plaats van de kale productprijs.
		remove_action( 'woocommerce_single_product_summary', 'woocommerce_template_single_price', 10 );
		// Artikelnummer en categorieën niet onder de prijzen, maar in het tabblad Specificaties.
		remove_action( 'woocommerce_single_product_summary', 'woocommerce_template_single_meta', 40 );

		// Fotogalerij vervangen door een galerij die per kleur alle foto's toont.
		// (De standaardgalerij en Variation Gallery luisteren naar het oude bestelformulier.)
		remove_all_actions( 'woocommerce_before_single_product_summary', 20 );
		add_action( 'woocommerce_before_single_product_summary', array( __CLASS__, 'render_gallery' ), 20 );
		wp_enqueue_style( 'mdo-configurator', MDO_URL . 'assets/configurator.css', array(), MDO_VERSION );
		wp_enqueue_script( 'mdo-logofix', MDO_URL . 'assets/logofix.js', array(), MDO_VERSION, true );
		wp_enqueue_script( 'mdo-configurator', MDO_URL . 'assets/configurator.js', array( 'mdo-logofix' ), MDO_VERSION, true );
	}

	/** Verkoopprijzen (al met opslag) van de technieken die dit product gebruikt. */
	public static function techniques_for( array $faces ) {
		$pp    = get_option( 'mdo_printprices', array() );
		$names = array_merge( get_option( 'mdo_technique_names', array() ), array_filter( (array) get_option( 'mdo_technique_labels', array() ) ) );
		$infos = array_filter( (array) get_option( 'mdo_technique_info', array() ) );
		$s     = MDO_Settings::all();
		$out   = array();
		foreach ( $faces as $f ) {
			foreach ( $f['positions'] as $pos ) {
				foreach ( $pos['techs'] as $t ) {
					$id = $t['id'];
					if ( isset( $out[ $id ] ) || empty( $pp['techniques'][ $id ] ) ) {
						continue;
					}
					$tech   = $pp['techniques'][ $id ];
					$ranges = array();
					foreach ( $tech['ranges'] as $r ) {
						$scales = array();
						foreach ( $r[2] as $sc ) {
							$scales[] = array( $sc[0], round( $sc[1] * $s['margin_print'], 4 ), round( $sc[2] * $s['margin_print'], 4 ) );
						}
						$ranges[] = array( $r[0], $r[1] >= 1e9 ? null : $r[1], $scales );
					}
					$out[ $id ] = array(
						'name'   => ! empty( $names[ $id ] ) ? $names[ $id ] : ( $tech['name'] ? $tech['name'] : $id ),
						'info'   => (string) ( $infos[ $id ] ?? '' ),
						'type'   => $tech['type'],
						'next'   => (bool) $tech['next'],
						'setup'  => round( $tech['setup'] * $s['margin_setup'], 2 ),
						'ranges' => $ranges,
					);
				}
			}
		}
		return $out;
	}

	/**
	 * Kleurcode van een variant, zoals in de printdata (bijv. "03").
	 * Uit de opgeslagen code, anders uit het artikelnummer: AR1804-03 → 03, S01194-BK-L → BK.
	 */
	public static function color_code( $v, $master ) {
		$code = (string) $v->get_meta( '_mdo_color_code' );
		if ( '' !== $code ) {
			return $code;
		}
		$sku = (string) $v->get_sku();
		if ( $master && 0 === stripos( $sku, $master . '-' ) ) {
			$rest = substr( $sku, strlen( $master ) + 1 );
			$part = explode( '-', $rest );
			return (string) $part[0];
		}
		return '';
	}

	public static function config( $product ) {
		$s      = MDO_Settings::all();
		$print  = $product->get_meta( MDO_Printdata::META );
		MDO_Printdata::set_context( MDO_Printdata::product_context( $product ) );
		$faces  = MDO_Printdata::faces( $print['positions'] );
		MDO_Printdata::set_context( '' );
		$pp     = get_option( 'mdo_printprices', array() );
		$manip  = ( $print['manipulation'] && isset( $pp['manipulations'][ $print['manipulation'] ] ) ) ? $pp['manipulations'][ $print['manipulation'] ] : 0;
		$colors = array();
		foreach ( $product->get_children() as $vid ) {
			$v = wc_get_product( $vid );
			if ( ! $v || ! $v->is_purchasable() ) {
				continue;
			}
			$scales = $v->get_meta( '_mdo_scales' );
			if ( ! $scales ) {
				continue;
			}
			$sell = array();
			foreach ( $scales as $sc ) {
				$sell[] = array( (int) $sc[0], round( $sc[1] * $s['margin_product'], 4 ) );
			}
			$img      = wp_get_attachment_image_src( $v->get_image_id(), 'woocommerce_single' );
			$thumb    = wp_get_attachment_image_src( $v->get_image_id(), 'woocommerce_gallery_thumbnail' );
			$colors[] = array(
				'id'      => $vid,
				'sku'     => $v->get_sku(),
				'name'    => wp_strip_all_tags( wc_get_formatted_variation( $v, true, false, false ) ),
				'code'    => self::color_code( $v, $product->get_meta( '_mdo_master_code' ) ),
				'attrs'   => $v->get_variation_attributes(),
				'image'   => $img ? $img[0] : '',
				'thumb'   => $thumb ? $thumb[0] : '',
				'gallery' => self::gallery_for( $v, $product ),
				'stock'   => $v->managing_stock() ? (int) $v->get_stock_quantity() : null,
				'backorders' => $v->backorders_allowed(),
				'scales'  => $sell,
				'size'    => (string) $v->get_meta( '_mdo_size' ),
				'pms'     => (string) $v->get_meta( '_mdo_pms' ),
				'arrivals' => array_values( (array) $v->get_meta( '_mdo_arrivals' ) ),
				'cname'   => self::colour_name( $v ),
			);
		}
		$colors = self::group_sizes( $colors );
		$out_faces = array();
		foreach ( $faces as $f ) {
			$positions = array();
			foreach ( $f['positions'] as $pos ) {
				$positions[] = array(
					'id'     => $pos['id'],
					'w'      => $pos['w'],
					'h'      => $pos['h'],
					'box'    => $pos['box'],
					'shape'  => isset( $pos['type'] ) ? (string) $pos['type'] : '',
					'techs'  => $pos['techs'],
					'images' => $pos['images'],
				);
			}
			$out_faces[] = array( 'key' => $f['key'], 'label' => $f['label'], 'positions' => $positions );
		}
		return array(
			'productId'      => $product->get_id(),
			'colors'         => $colors,
			'faces'          => $out_faces,
			'techniques'     => self::techniques_for( $faces ),
			'manip'          => round( $manip * $s['margin_print'], 4 ),
			'setupPerColour' => (bool) $s['setup_per_colour'],
			'tiers'          => self::TIERS,
			'currency'       => html_entity_decode( get_woocommerce_currency_symbol() ),
			'decimalSep'     => wc_get_price_decimal_separator(),
			'thousandSep'    => wc_get_price_thousand_separator(),
			'ajaxUrl'        => admin_url( 'admin-ajax.php' ),
			'nonce'          => wp_create_nonce( 'mdo_logo' ),
			'demoLogo'       => class_exists( 'MDO_Shop' ) ? MDO_Shop::logo_url() : '',
			'diameter'       => self::diameter( $product ),
			'sizeChart'      => self::size_chart( $product ),
			'qtyNote'        => (string) $s['qty_note'],
			'name'           => html_entity_decode( wp_strip_all_tags( $product->get_name() ) ),
			'adminQuote'     => class_exists( 'MDO_Quote' ) && MDO_Quote::is_admin_mode(),
			'tax'            => self::tax_factor( $product ),
			'taxLabel'       => self::tax_label(),
			'taxRate'        => self::tax_rate( $product ),
			'btw'            => class_exists( 'MDO_Tax' ) ? MDO_Tax::html() : '',
			'lead'           => self::lead_table(),
			'leadExtra'      => array( (int) $s['lead_proof'], (int) $s['lead_transport'], (int) $s['lead_margin'] ),
		);
	}

	/** Alle foto's van een kleur: hoofdfoto + extra foto's (Variation Gallery), anders die van het product. */
	public static function gallery_for( $v, $product ) {
		$ids = array();
		if ( $v->get_image_id() ) {
			$ids[] = (int) $v->get_image_id();
		}
		$extra = get_post_meta( $v->get_id(), 'woo_variation_gallery_images', true );
		if ( is_array( $extra ) ) {
			$ids = array_merge( $ids, array_map( 'intval', $extra ) );
		}
		if ( count( $ids ) < 2 ) {
			if ( ! $ids && $product->get_image_id() ) {
				$ids[] = (int) $product->get_image_id();
			}
			$ids = array_merge( $ids, array_map( 'intval', $product->get_gallery_image_ids() ) );
		}
		$out = array();
		foreach ( array_values( array_unique( array_filter( $ids ) ) ) as $id ) {
			$large = wp_get_attachment_image_src( $id, 'woocommerce_single' );
			$full  = wp_get_attachment_image_src( $id, 'full' );
			$thumb = wp_get_attachment_image_src( $id, 'woocommerce_gallery_thumbnail' );
			if ( $large ) {
				$out[] = array(
					'large' => $large[0],
					'full'  => $full ? $full[0] : $large[0],
					'thumb' => $thumb ? $thumb[0] : $large[0],
					'alt'   => (string) get_post_meta( $id, '_wp_attachment_image_alt', true ),
				);
			}
		}
		return $out;
	}

	public static function render_gallery() {
		global $product;
		$img = wp_get_attachment_image_src( $product->get_image_id(), 'woocommerce_single' );
		echo '<div class="images mdo-gallery" id="mdo-gallery">';
		if ( $img ) {
			echo '<div class="mdo-gallery-main"><img src="' . esc_url( $img[0] ) . '" alt="' . esc_attr( $product->get_name() ) . '"></div>';
		}
		echo '</div>';
	}

	public static function render() {
		global $product;
		$cfg = self::config( $product );
		if ( ! $cfg['colors'] ) {
			woocommerce_template_single_add_to_cart();
			return;
		}
		$edit = class_exists( 'MDO_Orderedit' ) ? MDO_Orderedit::edit_data( $product->get_id() ) : null;
		if ( ! $edit && class_exists( 'MDO_Cart' ) ) {
			$edit = MDO_Cart::edit_data( $product->get_id() );
		}
		if ( $edit ) {
			$cfg['edit'] = $edit;
		}
		?>
		<form class="mdo-form cart" method="post" enctype="multipart/form-data" action="<?php echo esc_url( apply_filters( 'woocommerce_add_to_cart_form_action', $product->get_permalink() ) ); ?>">
			<div id="mdo-configurator" class="mdo" data-config="<?php echo esc_attr( wp_json_encode( $cfg ) ); ?>">
				<p class="mdo-loading">Configurator laden…</p>
			</div>
			<input type="hidden" name="add-to-cart" value="<?php echo esc_attr( $product->get_id() ); ?>">
			<input type="hidden" name="product_id" value="<?php echo esc_attr( $product->get_id() ); ?>">
			<input type="hidden" name="variation_id" value="">
			<input type="hidden" name="quantity" value="100">
			<input type="hidden" name="mdo_config" value="">
			<?php wp_nonce_field( 'mdo_add', 'mdo_nonce' ); ?>
			<noscript><p>Zet JavaScript aan om dit product samen te stellen.</p></noscript>
		</form>
		<?php
	}

	/** Tabblad "Specificaties & downloads": materiaal, afmetingen, gewicht en de pdf's van Midocean. */
	public static function specs_tab( $tabs ) {
		global $product;
		if ( ! $product || ! $product->get_meta( '_mdo_master_code' ) ) {
			return $tabs;
		}
		$tabs['mdo_specs'] = array(
			'title'    => 'Specificaties &amp; downloads',
			'priority' => 15,
			'callback' => array( __CLASS__, 'specs_html' ),
		);
		return $tabs;
	}

	private static function specs_rows( $product ) {
		$s    = (array) $product->get_meta( '_mdo_specs' );
		$rows = array();
		if ( ! empty( $s['material'] ) ) {
			$rows['Materiaal'] = $s['material'];
		}
		$ml = self::capacity( $product );
		if ( $ml ) {
			$rows['Inhoud'] = self::capacity_label( $ml );
		}
		$ts = self::text_specs( $product );
		if ( $ts['mah'] ) {
			$rows['Capaciteit'] = number_format_i18n( $ts['mah'] ) . ' mAh';
		}
		if ( $ts['inch'] ) {
			$rows['Geschikt voor laptop'] = 'tot ' . str_replace( '.', ',', (string) $ts['inch'] ) . ' inch';
		}
		if ( $ts['fmt'] ) {
			$rows['Formaat'] = $ts['fmt'];
		}
		if ( $ts['lines'] ) {
			$rows['Papier'] = $ts['lines'];
		}
		if ( $ts['sheets'] ) {
			$rows['Aantal vellen'] = $ts['sheets'];
		}
		if ( $ts['gsm'] ) {
			$rows[ ( $ts['fmt'] || $ts['lines'] || $ts['sheets'] ) ? 'Papiergewicht' : 'Stofgewicht' ] = $ts['gsm'] . ' g/m²';
		}
		if ( $ts['props'] ) {
			$rows['Eigenschappen'] = implode( ', ', $ts['props'] );
		}
		if ( ! empty( $s['dimensions'] ) ) {
			$rows['Afmetingen'] = $s['dimensions'];
		}
		if ( $product->get_weight() ) {
			$rows['Gewicht'] = wc_format_weight( $product->get_weight() );
		}
		if ( ! empty( $s['gender'] ) ) {
			$g = array( 'men' => 'Heren', 'man' => 'Heren', 'women' => 'Dames', 'woman' => 'Dames', 'unisex' => 'Unisex', 'kids' => 'Kinderen', 'children' => 'Kinderen' );
			$rows['Pasvorm'] = $g[ strtolower( $s['gender'] ) ] ?? $s['gender'];
		}
		if ( ! empty( $s['sleeve'] ) ) {
			$sl = array( 'short' => 'Korte mouw', 'long' => 'Lange mouw', 'sleeveless' => 'Mouwloos' );
			$rows['Mouw'] = $sl[ strtolower( $s['sleeve'] ) ] ?? $s['sleeve'];
		}
		$pms = array();
		foreach ( $product->get_children() as $vid ) {
			$v = wc_get_product( $vid );
			$p = $v ? (string) $v->get_meta( '_mdo_pms' ) : '';
			if ( $p ) {
				$pms[ self::colour_name( $v ) ?: $v->get_sku() ] = $p;
			}
		}
		if ( $pms ) {
			$rows['PMS-kleur'] = implode( ', ', array_map( function ( $k, $v ) {
				return $k . ': ' . $v;
			}, array_keys( $pms ), $pms ) );
		}
		if ( ! empty( $s['packaging'] ) ) {
			$rows['Verpakking na bedrukken'] = $s['packaging'];
		}
		// Midocean: inner_carton = kleine doos, outer_carton = grote (verzend)doos met daarin de kleine dozen.
		$in  = (int) ( $s['inner_qty'] ?? 0 );
		$out = (int) ( $s['outer_qty'] ?? 0 );
		if ( $in && $out && $in !== $out ) {
			$rows['Stuks per doos']      = $in;
			$rows['Stuks per grote doos'] = $out;
		} elseif ( $in || $out ) {
			$rows['Stuks per doos'] = $in ? $in : $out;
		}
		if ( ! empty( $s['origin'] ) ) {
			$c = function_exists( 'WC' ) && WC()->countries ? WC()->countries->get_countries() : array();
			$rows['Land van herkomst'] = $c[ strtoupper( $s['origin'] ) ] ?? $s['origin'];
		}
		return $rows;
	}

	/** Leesbare naam voor een documentsoort van Midocean. */
	public static function doc_label( $subtype ) {
		$t = strtolower( (string) $subtype );
		// Soorten zoals Midocean ze levert, specifiek eerst.
		$map = array(
			'declaration_of_conformity'     => 'Conformiteitsverklaring (CE)',
			'declaration_of_sustainability' => 'Duurzaamheidsverklaring',
			'test_reach'                    => 'Testrapport REACH (chemische stoffen)',
			'test_fca'                      => 'Testrapport voedselcontact',
			'test_performance'              => 'Testrapport prestaties',
			'size_chart'                    => 'Maattabel',
			'manual'                        => 'Handleiding',
			'conform'                       => 'Conformiteitsverklaring',
			'sustainab'                     => 'Duurzaamheidsverklaring',
			'reach'                         => 'Testrapport REACH',
			'fca'                           => 'Testrapport voedselcontact',
			'test'                          => 'Testrapport',
			'instruction'                   => 'Handleiding',
			'safety'                        => 'Veiligheidsinformatie',
			'certificat'                    => 'Certificaat',
		);
		foreach ( $map as $k => $label ) {
			if ( false !== strpos( $t, $k ) ) {
				return $label;
			}
		}
		return ucfirst( trim( str_replace( array( '_', '-' ), ' ', $t ) ) ) ?: 'Document';
	}

	/** Zichtbare producteigenschappen (wat WooCommerce onder "Aanvullende informatie" toont), zonder dubbele. */
	private static function attribute_rows( $product ) {
		$rows = array();
		foreach ( $product->get_attributes() as $attr ) {
			if ( ! $attr->get_visible() ) {
				continue;
			}
			$label = wc_attribute_label( $attr->get_name(), $product );
			if ( $attr->is_taxonomy() ) {
				$vals = wc_get_product_terms( $product->get_id(), $attr->get_name(), array( 'fields' => 'names' ) );
			} else {
				$vals = $attr->get_options();
			}
			$vals = array_filter( array_map( 'trim', (array) $vals ) );
			if ( $vals ) {
				$rows[ $label ] = implode( ', ', $vals );
			}
		}
		return $rows;
	}

	public static function slim_tabs( $tabs ) {
		global $product;
		if ( ! $product || ! $product->get_meta( '_mdo_master_code' ) ) {
			return $tabs;
		}
		if ( isset( $tabs['mdo_specs'] ) ) {
			unset( $tabs['additional_information'] );
		}
		unset( $tabs['reviews'] );
		return $tabs;
	}

	/** Beoordelingen altijd zichtbaar, compact: kop met sterren + knop; het formulier klapt open. */
	public static function reviews_block() {
		global $product;
		if ( ! $product || ! $product->get_meta( '_mdo_master_code' ) || 'yes' !== get_option( 'woocommerce_enable_reviews' ) || ! $product->get_reviews_allowed() ) {
			return;
		}
		$n   = (int) $product->get_review_count();
		$avg = (float) $product->get_average_rating();
		echo '<section class="mdo-reviews' . ( $n ? '' : ' is-empty' ) . '" id="mdo-reviews"><div class="mdo-rv-head"><h2>Beoordelingen</h2>';
		if ( $n ) {
			echo wc_get_rating_html( $avg, $n ); // phpcs:ignore
			echo '<span class="mdo-rv-sum">' . esc_html( number_format_i18n( $avg, 1 ) ) . ' van 5 · ' . esc_html( $n ) . ( 1 === $n ? ' beoordeling' : ' beoordelingen' ) . '</span>';
		} else {
			echo '<span class="mdo-rv-sum">Nog geen beoordelingen.</span>';
		}
		echo '<button type="button" class="mdo-rv-write" aria-expanded="false">' . ( $n ? 'Schrijf een beoordeling' : 'Schrijf de eerste' ) . '</button></div>';
		comments_template();
		echo '</section>';
		?>
		<script>
		(function () {
			var s = document.getElementById('mdo-reviews'); if (!s) return;
			var b = s.querySelector('.mdo-rv-write');
			b.addEventListener('click', function () {
				var on = s.classList.toggle('is-writing');
				b.setAttribute('aria-expanded', on ? 'true' : 'false');
				if (on) { var f = s.querySelector('#review_form_wrapper'); if (f) { f.scrollIntoView({ behavior: 'smooth', block: 'start' }); } }
			});
			if (/^#(reviews|comment|review_form)/.test(location.hash)) s.classList.add('is-writing');
		})();
		</script>
		<?php
	}

	public static function specs_html() {
		global $product;
		$rows = self::specs_rows( $product ) + self::attribute_rows( $product );
		$docs = (array) $product->get_meta( '_mdo_documents' );
		$sku  = $product->get_sku() ? $product->get_sku() : (string) $product->get_meta( '_mdo_master_code' );
		$cats = wc_get_product_category_list( $product->get_id(), ', ' );
		echo '<div class="mdo-specs">';
		if ( $rows || $sku || $cats ) {
			echo '<table class="woocommerce-product-attributes shop_attributes"><tbody>';
			if ( $sku ) {
				echo '<tr><th>Artikelnummer</th><td>' . esc_html( $sku ) . '</td></tr>';
			}
			if ( $cats ) {
				echo '<tr><th>Categorie</th><td>' . wp_kses_post( $cats ) . '</td></tr>';
			}
			foreach ( $rows as $k => $v ) {
				echo '<tr><th>' . esc_html( $k ) . '</th><td>' . esc_html( $v ) . '</td></tr>';
			}
			echo '</tbody></table>';
		}
		if ( $docs ) {
			echo '<h3 style="font-size:16px;margin:18px 0 8px">Downloads</h3><ul class="mdo-docs">';
			foreach ( $docs as $sub => $url ) {
				echo '<li><a class="mdo-pdf" href="' . esc_url( self::doc_url( $product->get_id(), $sub ) ) . '" data-title="' . esc_attr( self::doc_label( $sub ) ) . '" target="_blank" rel="noopener nofollow">' . esc_html( self::doc_label( $sub ) ) . '</a> <span style="color:#646970">(pdf)</span></li>';
			}
			echo '</ul>';
		}
		echo '</div>';
	}

	/** Alleen de kleur van een variant (zonder maat). */
	public static function colour_name( $v ) {
		foreach ( $v->get_variation_attributes( false ) as $key => $val ) {
			if ( false !== stripos( $key, 'kleur' ) || false !== stripos( $key, 'colo' ) ) {
				$term = taxonomy_exists( $key ) ? get_term_by( 'slug', $val, $key ) : null;
				return $term ? $term->name : (string) $val;
			}
		}
		return '';
	}

	/**
	 * Kleding: varianten per kleur samenvoegen tot één kleur met een lijst maten.
	 * Elke maat houdt zijn eigen variant-id, artikelnummer, voorraad en prijs.
	 */
	public static function group_sizes( array $colors ) {
		$has = false;
		foreach ( $colors as $c ) {
			if ( '' !== $c['size'] ) {
				$has = true;
				break;
			}
		}
		if ( ! $has ) {
			foreach ( $colors as &$c ) {
				unset( $c['size'], $c['cname'] );
			}
			return $colors;
		}
		$groups = array();
		foreach ( $colors as $c ) {
			$k = $c['code'] . '|' . $c['cname'];
			if ( ! isset( $groups[ $k ] ) ) {
				$g          = $c;
				$g['name']  = $c['cname'] ? $c['cname'] : $c['name'];
				$g['sizes'] = array();
				$g['stock'] = 0;
				$groups[ $k ] = $g;
			}
			$groups[ $k ]['sizes'][] = array(
				'size'       => $c['size'],
				'id'         => $c['id'],
				'sku'        => $c['sku'],
				'stock'      => $c['stock'],
				'backorders' => $c['backorders'],
				'scales'     => $c['scales'],
				'attrs'      => $c['attrs'],
				'arrivals'   => $c['arrivals'],
			);
			if ( null === $c['stock'] || null === $groups[ $k ]['stock'] ) {
				$groups[ $k ]['stock'] = null;
			} else {
				$groups[ $k ]['stock'] += $c['stock'];
			}
		}
		foreach ( $groups as &$g ) {
			usort( $g['sizes'], function ( $a, $b ) {
				return MDO_Importer::size_cmp( $a['size'], $b['size'] );
			} );
			// Variant-id en eigenschappen moeten bij dezelfde variant horen, anders weigert
			// WooCommerce het met "Ongeldige waarde voor Maat".
			$g['id']     = $g['sizes'][0]['id'];
			$g['sku']    = $g['sizes'][0]['sku'];
			$g['scales'] = $g['sizes'][0]['scales'];
			$g['attrs']  = $g['sizes'][0]['attrs'];
			foreach ( $g['sizes'] as &$sz ) {
				unset( $sz['attrs'] );
			}
			unset( $sz );
			unset( $g['size'], $g['cname'] );
		}
		return array_values( $groups );
	}

	/**
	 * Diameter van een rond product in mm, voor de kromming van rondom-opdrukken.
	 * Uit de afmetingen van Midocean ("Ø8X25 CM"), anders uit lengte = breedte.
	 */
	/**
	 * Inhoud in ml, uit de productnaam of anders de omschrijving ("Glazen drinkfles 470 ml", "Koeltas 10 L").
	 * Midocean levert geen apart veld voor de inhoud. 0 = onbekend.
	 */
	public static function capacity( $product ) {
		static $memo = array();
		$id = $product->get_id();
		if ( isset( $memo[ $id ] ) ) {
			return $memo[ $id ];
		}
		$ml = 0;
		foreach ( array( $product->get_name(), $product->get_short_description(), $product->get_description() ) as $txt ) {
			$txt = html_entity_decode( wp_strip_all_tags( (string) $txt ) );
			if ( preg_match( '/(?<![\d.,])(\d+(?:[.,]\d+)?)\s*(ml|cl|ltr|liter|litre|l)(?![a-z])/i', $txt, $m ) ) {
				$n    = (float) str_replace( ',', '.', $m[1] );
				$unit = strtolower( $m[2] );
				$v    = 'ml' === $unit ? $n : ( 'cl' === $unit ? $n * 10 : $n * 1000 );
				if ( $v >= 20 && $v <= 100000 ) {
					$ml = (int) round( $v );
					break;
				}
			}
		}
		return $memo[ $id ] = $ml;
	}

	/**
	 * Eigenschappen die Midocean alleen in de naam of omschrijving zet:
	 * mAh (powerbank), laptopformaat (inch), papierformaat, liniëring en aantal vellen (notitieboek),
	 * stofgewicht (g/m²) en kenmerken van drinkwaren. Ontbrekend = 0 / '' / leeg.
	 */
	public static function text_specs( $product ) {
		static $memo = array();
		$id = $product->get_id();
		if ( isset( $memo[ $id ] ) ) {
			return $memo[ $id ];
		}
		$name = mb_strtolower( html_entity_decode( wp_strip_all_tags( (string) $product->get_name() ) ) );
		$all  = $name . ' ' . mb_strtolower( html_entity_decode( wp_strip_all_tags( $product->get_short_description() . ' ' . $product->get_description() ) ) );
		// Categorienamen tellen ook mee (bijv. "Laptoptassen tot 15,6 inch").
		$cats = get_the_terms( $id, 'product_cat' );
		$catx = is_array( $cats ) ? mb_strtolower( html_entity_decode( implode( ' · ', wp_list_pluck( $cats, 'name' ) ) ) ) : '';
		$all  = preg_replace( '/\s+/u', ' ', $all . ' ' . $catx );
		$out  = array( 'mah' => 0, 'inch' => 0, 'fmt' => '', 'lines' => '', 'sheets' => 0, 'gsm' => 0, 'props' => array() );

		if ( preg_match( '/(?<![\d.,])(\d{1,2}[.\s]\d{3}|\d{3,5})\s*mah\b/u', $all, $m ) ) {
			$v = (int) preg_replace( '/\D/', '', $m[1] );
			if ( $v >= 500 && $v <= 50000 ) {
				$out['mah'] = $v;
			}
		}
		if ( preg_match( '/laptop|tablet|macbook|computer|notebookvak|notebook sleeve/u', $all ) && preg_match( '/(?<![\d.,])(\d{1,2}(?:[.,]\d{1,2})?)\s*(?:-?\s?inch|"|”|“|″|\'\'|’’|duim|in\.)/u', $all, $m ) ) {
			$v = (float) str_replace( ',', '.', $m[1] );
			if ( $v >= 7 && $v <= 18 ) {
				$out['inch'] = $v;
			}
		}
		if ( preg_match( '/notitie|notebook|schrift|blok|agenda|planner|dagboek|journal/u', $name ) ) {
			if ( preg_match( '/\b(a[4-7])\b/u', $all, $m ) ) {
				$out['fmt'] = strtoupper( $m[1] );
			}
			if ( preg_match( '/ongelinieerd|blanco|blank|plain/u', $all ) ) {
				$out['lines'] = 'Blanco';
			} elseif ( preg_match( '/gestippeld|dotted|stippen/u', $all ) ) {
				$out['lines'] = 'Gestippeld';
			} elseif ( preg_match( '/geruit|ruitjes|squared/u', $all ) ) {
				$out['lines'] = 'Geruit';
			} elseif ( preg_match( '/gelinieerd|lijntjes|lined|gelijnd/u', $all ) ) {
				$out['lines'] = 'Gelinieerd';
			}
			if ( preg_match( '/(?<![\d.,])(\d{2,3})\s*(?:gelinieerde |blanco |gestippelde )?(vellen|bladen|blaadjes|sheets|pagina|pages)/u', $all, $m ) ) {
				$n             = (int) $m[1];
				$out['sheets'] = in_array( $m[2], array( 'pagina', 'pages' ), true ) ? (int) round( $n / 2 ) : $n;
			}
		}
		if ( preg_match( '/(?<![\d.,])(\d{2,3})\s*(?:g\/m²|g\/m2|gr\/m2|gr\/m²|gsm|g\/m\^2)/u', $all, $m ) ) {
			$v = (int) $m[1];
			if ( $v >= 60 && $v <= 600 ) {
				$out['gsm'] = $v;
			}
		}
		$drink = preg_match( '/fles|beker|mok|thermos|drink|tumbler|karaf|lunchbox|broodtrommel|bidon|glas/u', $name );
		if ( $drink ) {
			$neg = function ( $re ) use ( $all ) {
				return (bool) preg_match( '/(niet|geen|not)\s+(\w+\s+)?(' . $re . ')/u', $all );
			};
			if ( preg_match( '/dubbelwandig|double[- ]wall|vacu[uü]m|ge[iï]soleerd|isolerend|insulated|thermo/u', $all ) ) {
				$out['props'][] = 'Dubbelwandig / isolerend';
			}
			$dw = 'vaatwasserbestendig|vaatwasser bestendig|vaatwasmachinebestendig|vaatwasserveilig|dishwasher safe|vaatwasser';
			if ( preg_match( '/' . $dw . '/u', $all ) && ! $neg( $dw ) && ! preg_match( '/met de hand|handwas|hand wash/u', $all ) ) {
				$out['props'][] = 'Vaatwasserbestendig';
			}
			if ( preg_match( '/bpa[- ]?vrij|bpa[- ]?free|zonder bpa/u', $all ) ) {
				$out['props'][] = 'BPA-vrij';
			}
			if ( preg_match( '/lekvrij|lekdicht|leak[- ]?proof|leak[- ]?free/u', $all ) && ! $neg( 'lekvrij|lekdicht|leak[- ]?proof' ) ) {
				$out['props'][] = 'Lekvrij';
			}
		}
		return $memo[ $id ] = $out;
	}

	public static function capacity_label( $ml ) {
		if ( $ml < 1000 ) {
			return $ml . ' ml';
		}
		$l = $ml / 1000;
		return str_replace( '.', ',', rtrim( rtrim( number_format( $l, 2, '.', '' ), '0' ), '.' ) ) . ' liter';
	}

	public static function diameter( $product ) {
		$own = (float) $product->get_meta( '_mdo_diameter' );
		if ( $own > 0 ) {
			return $own;
		}
		$s   = (array) $product->get_meta( '_mdo_specs' );
		$dim = strtoupper( (string) ( $s['dimensions'] ?? '' ) );
		if ( preg_match( '/(?:Ø|DIA\.?|DIAMETER)\s*([\d.,]+)/u', $dim, $m ) ) {
			$v = (float) str_replace( ',', '.', $m[1] );
			return false !== strpos( $dim, 'MM' ) ? $v : $v * 10;
		}
		$l = (float) $product->get_length();
		$w = (float) $product->get_width();
		if ( $l > 0 && $w > 0 && abs( $l - $w ) < 0.05 * max( $l, $w ) ) {
			return round( ( $l + $w ) / 2 * ( 'mm' === get_option( 'woocommerce_dimension_unit' ) ? 1 : 10 ), 1 );
		}
		return 0;
	}

	/** Maattabel (pdf) van Midocean, als die er is. */
	public static function size_chart( $product ) {
		foreach ( (array) $product->get_meta( '_mdo_documents' ) as $sub => $url ) {
			if ( false !== stripos( (string) $sub, 'size' ) ) {
				return self::doc_url( $product->get_id(), $sub );
			}
		}
		return '';
	}

	/** Link naar een document van Midocean via de eigen site (opent in de pdf-viewer van de winkel). */
	public static function doc_url( $product_id, $key ) {
		return add_query_arg( array( 'action' => 'mdo_doc', 'p' => (int) $product_id, 'k' => rawurlencode( (string) $key ) ), admin_url( 'admin-ajax.php' ) );
	}

	/** Pdf van Midocean doorgeven vanaf de eigen server (alleen documenten die bij het product horen). */
	public static function doc() {
		$product = wc_get_product( absint( $_GET['p'] ?? 0 ) );
		$key     = sanitize_text_field( rawurldecode( wp_unslash( $_GET['k'] ?? '' ) ) );
		$docs    = $product ? (array) $product->get_meta( '_mdo_documents' ) : array();
		$url     = isset( $docs[ $key ] ) ? (string) $docs[ $key ] : '';
		$host    = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		if ( ! $url || ! preg_match( '/(^|\.)midocean\.com$/', $host ) ) {
			status_header( 404 );
			exit;
		}
		$file = MDO_Settings::cache_dir( 'docs' ) . md5( $url ) . '.pdf';
		if ( ! file_exists( $file ) || filemtime( $file ) < time() - 30 * DAY_IN_SECONDS ) {
			$r = wp_safe_remote_get( $url, array( 'timeout' => 30 ) );
			if ( is_wp_error( $r ) || 200 !== wp_remote_retrieve_response_code( $r ) || 0 !== strpos( (string) wp_remote_retrieve_body( $r ), '%PDF' ) ) {
				wp_redirect( $url ); // valt terug op het origineel
				exit;
			}
			file_put_contents( $file, wp_remote_retrieve_body( $r ) ); // phpcs:ignore
		}
		header( 'Content-Type: application/pdf' );
		header( 'Content-Disposition: inline; filename="' . sanitize_file_name( $product->get_name() . ' - ' . self::doc_label( $key ) ) . '.pdf"' );
		header( 'Cache-Control: public, max-age=86400' );
		header( 'X-Robots-Tag: noindex' );
		readfile( $file ); // phpcs:ignore
		exit;
	}

	public static function pdf_assets() {
		if ( ! function_exists( 'is_product' ) || ! is_product() ) {
			return;
		}
		wp_enqueue_script( 'mdo-pdfview', MDO_URL . 'assets/pdfview.js', array(), MDO_VERSION, true );
		wp_localize_script( 'mdo-pdfview', 'MDO_PDF', array(
			'lib'    => MDO_URL . 'assets/pdfjs/pdf.min.js',
			'worker' => MDO_URL . 'assets/pdfjs/pdf.worker.min.js',
		) );
	}

	/** Productiedagen per techniek uit de instelling: [[ [trefwoorden], [dagen per 250 st.] ], ...]. */
	public static function lead_table() {
		$out = array();
		foreach ( preg_split( '/\r?\n/', (string) MDO_Settings::get( 'lead_table' ) ) as $line ) {
			if ( ! preg_match( '/^\s*(.+?)\s*=\s*([\d,\s]+)$/', $line, $m ) ) {
				continue;
			}
			$days = array_values( array_filter( array_map( 'intval', explode( ',', $m[2] ) ), function ( $d ) {
				return $d > 0;
			} ) );
			if ( $days ) {
				$out[] = array( array_map( 'trim', explode( '|', strtolower( $m[1] ) ) ), $days );
			}
		}
		return $out;
	}

	/** Btw-tarief (bijv. 0.21) voor dit product op het winkeladres; 0 als btw uit staat. */
	public static function tax_rate( $product ) {
		if ( ! function_exists( 'wc_tax_enabled' ) || ! wc_tax_enabled() || ! $product ) {
			return 0.0;
		}
		$rates = WC_Tax::get_base_tax_rates( $product->get_tax_class() );
		$sum   = 0.0;
		foreach ( $rates as $r ) {
			$sum += (float) $r['rate'];
		}
		return $sum / 100;
	}

	/** Factor waarmee de configurator zijn (exclusieve) bedragen toont: incl. btw als de winkel dat zo toont. */
	public static function tax_factor( $product ) {
		$rate = self::tax_rate( $product );
		return ( $rate > 0 && 'incl' === get_option( 'woocommerce_tax_display_shop' ) ) ? round( 1 + $rate, 4 ) : 1;
	}

	public static function tax_label() {
		if ( ! function_exists( 'wc_tax_enabled' ) || ! wc_tax_enabled() ) {
			return '';
		}
		return 'incl' === get_option( 'woocommerce_tax_display_shop' ) ? 'incl. btw' : 'excl. btw';
	}

	/**
	 * De plugin rekent alle prijzen exclusief btw (zoals Midocean). Staat WooCommerce op
	 * "prijzen invoeren inclusief btw", dan moet de btw er bij het opslaan nog bij.
	 */
	public static function to_store_price( $excl, $product ) {
		if ( function_exists( 'wc_prices_include_tax' ) && wc_prices_include_tax() ) {
			return $excl * ( 1 + self::tax_rate( $product ) );
		}
		return $excl;
	}
}
