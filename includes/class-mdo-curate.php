<?php
/**
 * Assortiment opschonen: per categorie een fotolijst om producten te verbergen,
 * gesorteerd op een voorstel (uit het assortiment, geen foto, bijna-dubbel, geen voorraad).
 * Verborgen = WooCommerce-zichtbaarheid "verborgen" + _mdo_manual_hide; de import laat dat staan.
 */
defined( 'ABSPATH' ) || exit;

class MDO_Curate {
	const SLUG = 'mdo-curate';
	const META   = '_mdo_manual_hide';
	const PARENT = '_mdo_merge_parent'; // samengevoegd: dit product is een uitvoering van PARENT

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 64 );
		add_action( 'admin_post_mdo_curate', array( __CLASS__, 'save' ) );
		add_action( 'woocommerce_single_product_summary', array( __CLASS__, 'switcher' ), 8 );
	}

	/** Alle uitvoeringen van een samengevoegd product (hoofdproduct eerst), of [] als er niets samengevoegd is. */
	public static function family( $id ) {
		$root = (int) get_post_meta( $id, self::PARENT, true );
		$root = $root ? $root : (int) $id;
		$kids = get_posts( array(
			'post_type'        => 'product',
			'post_status'      => 'publish',
			'fields'           => 'ids',
			'posts_per_page'   => 20,
			'no_found_rows'    => true,
			'suppress_filters' => true,
			'meta_key'         => self::PARENT, // phpcs:ignore
			'meta_value'       => $root, // phpcs:ignore
		) );
		return $kids ? array_merge( array( $root ), array_map( 'intval', $kids ) ) : array();
	}

	/** Productpagina: "Uitvoering" met de samengevoegde producten, zodat het voor de klant één product is. */
	public static function switcher() {
		global $product;
		if ( ! $product ) {
			return;
		}
		$fam = self::family( $product->get_id() );
		if ( count( $fam ) < 2 ) {
			return;
		}
		echo '<div class="mdo-variant-switch"><span class="mdo-lbl">Uitvoering</span><div class="mdo-vs-row">';
		foreach ( $fam as $fid ) {
			$p = wc_get_product( $fid );
			if ( ! $p ) {
				continue;
			}
			$name  = html_entity_decode( $p->get_name() );
			$parts = preg_split( '/\s+[–—-]\s+/u', $name );
			$label = count( $parts ) > 1 ? end( $parts ) : $name;
			$img   = wp_get_attachment_image_src( $p->get_image_id(), 'thumbnail' );
			$on    = $fid === $product->get_id();
			echo '<a class="mdo-vs' . ( $on ? ' is-on' : '' ) . '" href="' . esc_url( get_permalink( $fid ) ) . '"' . ( $on ? ' aria-current="true"' : '' ) . ' title="' . esc_attr( $name ) . '">' .
				( $img ? '<img src="' . esc_url( $img[0] ) . '" alt="">' : '' ) . '<span>' . esc_html( ucfirst( mb_strtolower( $label ) ) ) . '</span></a>';
		}
		echo '</div></div>';
		echo '<style>.mdo-variant-switch{margin:10px 0 14px}.mdo-variant-switch .mdo-lbl{display:block;font-weight:700;margin-bottom:6px}.mdo-vs-row{display:flex;flex-wrap:wrap;gap:8px}.mdo-vs{display:inline-flex;align-items:center;gap:8px;padding:4px 12px 4px 4px;border:1px solid #E3DDF3;border-radius:999px;background:#fff;color:#16181D!important;text-decoration:none!important;font-size:14px}.mdo-vs img{width:34px;height:34px;object-fit:contain;border-radius:50%;background:#F6F3FC}.mdo-vs.is-on{border:2px solid var(--pf-purple,#6123E0);font-weight:600}</style>';
	}

	/** Gegevens om twee producten naast elkaar te zetten. */
	public static function compare_data( $id ) {
		$p = wc_get_product( $id );
		if ( ! $p ) {
			return array();
		}
		$spec   = (array) $p->get_meta( '_mdo_specs' );
		$print  = $p->get_meta( MDO_Printdata::META );
		$techs  = array();
		$tnames = get_option( 'mdo_technique_names', array() );
		foreach ( (array) ( $print['positions'] ?? array() ) as $ps ) {
			foreach ( (array) ( $ps['techs'] ?? array() ) as $t ) {
				$techs[ $t['id'] ] = $tnames[ $t['id'] ] ?? $t['id'];
			}
		}
		$colors = array();
		if ( $p->is_type( 'variable' ) ) {
			foreach ( $p->get_available_variations() as $v ) {
				foreach ( (array) $v['attributes'] as $k => $val ) {
					if ( false !== strpos( $k, 'kleur' ) || false !== strpos( $k, 'color' ) ) {
						$colors[ $val ] = 1;
					}
				}
			}
		}
		$ml = MDO_Frontend::capacity( $p );
		$ts = MDO_Frontend::text_specs( $p );
		$out = array(
			'Prijs vanaf'    => html_entity_decode( wp_strip_all_tags( wc_price( (float) $p->get_price() ) ) ),
			'Kleuren'        => $colors ? count( $colors ) . ' (' . implode( ', ', array_slice( array_keys( $colors ), 0, 6 ) ) . ( count( $colors ) > 6 ? '…' : '' ) . ')' : '–',
			'Voorraad'       => $p->is_in_stock() ? 'ja' : 'nee',
			'Foto\'s'        => ( $p->get_image_id() ? 1 : 0 ) + count( $p->get_gallery_image_ids() ),
			'Drukposities'   => count( (array) ( $print['positions'] ?? array() ) ),
			'Technieken'     => $techs ? implode( ', ', array_values( array_unique( $techs ) ) ) : '–',
			'Materiaal'      => (string) ( $spec['material'] ?? '' ),
			'Afmetingen'     => (string) ( $spec['dimensions'] ?? '' ),
			'Soort'          => MDO_Filter::class_label( $spec['class'] ?? '' ),
			'Verpakking'     => (string) ( $spec['packaging'] ?? '' ),
			'Herkomst'       => (string) ( $spec['origin'] ?? '' ),
			'Per doos'       => (string) ( $spec['outer_qty'] ?? '' ),
			'Nieuw sinds'    => (string) $p->get_meta( '_mdo_release' ),
			'Omschrijving'   => trim( preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( $p->get_description() ) ) ) ),
		);
		if ( $ml ) {
			$out['Inhoud'] = MDO_Frontend::capacity_label( $ml );
		}
		if ( $ts['mah'] ) {
			$out['Capaciteit'] = number_format_i18n( $ts['mah'] ) . ' mAh';
		}
		if ( $ts['props'] ) {
			$out['Eigenschappen'] = implode( ', ', $ts['props'] );
		}
		$disc = (string) $p->get_meta( '_mdo_discontinued' );
		if ( $disc ) {
			$out['Uit assortiment'] = $disc;
		}
		return $out;
	}

	private static function compare_html( $a, $b ) {
		$da = self::compare_data( $a );
		$db = self::compare_data( $b );
		$pa = wc_get_product( $a );
		$pb = wc_get_product( $b );
		$ia = wp_get_attachment_image_src( $pa->get_image_id(), 'thumbnail' );
		$ib = wp_get_attachment_image_src( $pb->get_image_id(), 'thumbnail' );
		$h  = '<table class="mdo-cmp"><thead><tr><th></th><th>' . ( $ia ? '<img src="' . esc_url( $ia[0] ) . '" alt="">' : '' ) . '<br>' . esc_html( $pa->get_meta( '_mdo_master_code' ) ) . '</th><th>' . ( $ib ? '<img src="' . esc_url( $ib[0] ) . '" alt="">' : '' ) . '<br>' . esc_html( $pb->get_meta( '_mdo_master_code' ) ) . ' (voorstel: houden)</th></tr></thead><tbody>';
		foreach ( array_unique( array_merge( array_keys( $da ), array_keys( $db ) ) ) as $k ) {
			$va   = (string) ( $da[ $k ] ?? '–' );
			$vb   = (string) ( $db[ $k ] ?? '–' );
			$diff = mb_strtolower( $va ) !== mb_strtolower( $vb );
			$h   .= '<tr' . ( $diff ? ' class="is-diff"' : '' ) . '><th>' . esc_html( $k ) . '</th><td>' . esc_html( $va ) . '</td><td>' . esc_html( $vb ) . '</td></tr>';
		}
		return $h . '</tbody></table><p class="description">Vetgedrukt = verschil. ' . ( count( array_filter( array_keys( $da ), function ( $k ) use ( $da, $db ) { return mb_strtolower( (string) ( $da[ $k ] ?? '' ) ) !== mb_strtolower( (string) ( $db[ $k ] ?? '' ) ); } ) ) ? '' : 'Geen verschillen gevonden.' ) . '</p>';
	}

	public static function is_hidden( $product_id ) {
		return (bool) get_post_meta( $product_id, self::META, true );
	}

	public static function menu() {
		add_submenu_page( MDO_Dashboard::SLUG, 'Assortiment', 'Assortiment', 'manage_woocommerce', self::SLUG, array( __CLASS__, 'page' ) );
	}

	/** Producten van een categorie met een voorstel: [ id, naam, prijs, foto, score, voorstel, reden, verborgen ]. */
	public static function rows( $cat ) {
		$ids = get_posts( array(
			'post_type'        => 'product',
			'post_status'      => 'publish',
			'fields'           => 'ids',
			'posts_per_page'   => 800,
			'no_found_rows'    => true,
			'suppress_filters' => true,
			'tax_query'        => array( array( 'taxonomy' => 'product_cat', 'field' => 'term_id', 'terms' => array( (int) $cat ), 'include_children' => true ) ),
		) );
		$rows = array();
		foreach ( $ids as $id ) {
			$p = wc_get_product( $id );
			if ( ! $p ) {
				continue;
			}
			$print  = $p->get_meta( MDO_Printdata::META );
			$npos   = is_array( $print ) && ! empty( $print['positions'] ) ? count( $print['positions'] ) : 0;
			$photos = ( $p->get_image_id() ? 1 : 0 ) + count( $p->get_gallery_image_ids() );
			$disc   = (string) $p->get_meta( '_mdo_discontinued' );
			$stock  = $p->is_in_stock();
			$spec   = (array) $p->get_meta( '_mdo_specs' );
			$name   = html_entity_decode( $p->get_name() );
			$base   = mb_strtolower( trim( preg_split( '/\s+[–—-]\s+/u', $name )[0] ) );
			$score  = ( $stock ? 3 : 0 ) + min( $photos, 4 ) + min( $npos, 3 ) - ( $disc ? 10 : 0 );
			$img    = wp_get_attachment_image_src( $p->get_image_id(), 'thumbnail' );
			$rows[ $id ] = array(
				'id'     => $id,
				'name'   => $name,
				'code'   => (string) $p->get_meta( '_mdo_master_code' ),
				'price'  => (float) $p->get_price(),
				'img'    => $img ? $img[0] : '',
				'photos' => $photos,
				'pos'    => $npos,
				'stock'  => $stock,
				'disc'   => $disc,
				'group'  => $base . '|' . mb_strtolower( (string) ( $spec['class'] ?? '' ) ),
				'mat'    => mb_strtolower( trim( (string) ( $spec['material'] ?? '' ) ) ),
				'dim'    => mb_strtolower( preg_replace( '/\s+/', '', (string) ( $spec['dimensions'] ?? '' ) ) ),
				'nvar'   => count( $p->get_children() ),
				'score'  => $score,
				'hide'   => false,
				'why'    => '',
				'hidden' => self::is_hidden( $id ),
				'best'   => 0,
				'parent' => (int) $p->get_meta( self::PARENT ),
			);
		}
		// Voorstellen.
		$groups = array();
		foreach ( $rows as $id => $r ) {
			$groups[ $r['group'] ][] = $id;
		}
		foreach ( $rows as $id => &$r ) {
			if ( $r['disc'] ) {
				$r['hide'] = true;
				$r['why']  = 'Gaat uit het assortiment (' . $r['disc'] . ')';
			} elseif ( ! $r['photos'] ) {
				$r['hide'] = true;
				$r['why']  = 'Geen productfoto';
			} elseif ( ! $r['pos'] ) {
				$r['hide'] = true;
				$r['why']  = 'Geen bedrukkingsmogelijkheden bekend';
			}
		}
		unset( $r );
		foreach ( $groups as $members ) {
			if ( count( $members ) < 2 ) {
				continue;
			}
			// Beste houden: hoogste score, bij gelijk de goedkoopste.
			usort( $members, function ( $a, $b ) use ( $rows ) {
				return $rows[ $b ]['score'] <=> $rows[ $a ]['score'] ?: $rows[ $a ]['price'] <=> $rows[ $b ]['price'];
			} );
			$best = $members[0];
			foreach ( array_slice( $members, 1 ) as $id ) {
				if ( $rows[ $id ]['hide'] ) {
					continue;
				}
				$rows[ $id ]['best'] = $best;
				// Alleen voorstellen om te verbergen als het echt hetzelfde is: zelfde materiaal en maat,
				// en het andere product heeft minstens evenveel uitvoeringen. Anders: alleen "vergelijk".
				$diff = array();
				if ( $rows[ $id ]['mat'] !== $rows[ $best ]['mat'] ) {
					$diff[] = 'materiaal';
				}
				if ( $rows[ $id ]['dim'] !== $rows[ $best ]['dim'] ) {
					$diff[] = 'afmetingen';
				}
				if ( $rows[ $id ]['nvar'] > $rows[ $best ]['nvar'] ) {
					$diff[] = 'meer kleuren/maten';
				}
				if ( $diff ) {
					$rows[ $id ]['why'] = 'Lijkt op ' . $rows[ $best ]['code'] . ', maar verschilt in ' . implode( ', ', $diff ) . ' – vergelijk zelf';
				} else {
					$rows[ $id ]['hide'] = true;
					$rows[ $id ]['why']  = 'Zelfde als ' . $rows[ $best ]['code'] . ' (zelfde materiaal en maat; die heeft ' . ( $rows[ $best ]['score'] > $rows[ $id ]['score'] ? 'meer foto\'s/voorraad/drukposities' : 'een lagere prijs' ) . ')';
				}
			}
		}
		foreach ( $rows as $id => &$r ) {
			if ( ! $r['hide'] && ! $r['stock'] ) {
				$r['why'] = 'Nu geen voorraad (niet per se verbergen)';
			}
		}
		unset( $r );
		// Sorteren: eerst de voorstellen om te verbergen, dan de rest van goed naar minder.
		uasort( $rows, function ( $a, $b ) {
			return ( (int) $b['hide'] <=> (int) $a['hide'] ) ?: ( $b['score'] <=> $a['score'] ) ?: ( $a['price'] <=> $b['price'] );
		} );
		return $rows;
	}

	public static function save() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( 'Geen toegang' );
		}
		check_admin_referer( 'mdo_curate' );
		$in    = wp_unslash( $_POST ); // phpcs:ignore
		$cat   = absint( $in['cat'] ?? 0 );
		$shown = array_map( 'absint', (array) ( $in['ids'] ?? array() ) );
		$hide  = array_flip( array_map( 'absint', (array) ( $in['hide'] ?? array() ) ) );
		$merge = array_map( 'absint', (array) ( $in['merge'] ?? array() ) );
		$n     = 0;
		foreach ( $shown as $id ) {
			$p = wc_get_product( $id );
			if ( ! $p ) {
				continue;
			}
			$par = (int) ( $merge[ $id ] ?? 0 );
			if ( $par && $par !== $id ) {
				$p->update_meta_data( self::PARENT, $par );
				$hide[ $id ] = 1; // een uitvoering staat niet los in de winkel
			} elseif ( $p->get_meta( self::PARENT ) ) {
				$p->delete_meta_data( self::PARENT );
			}
			$want = isset( $hide[ $id ] );
			if ( $want === self::is_hidden( $id ) ) {
				$p->save();
				continue;
			}
			if ( $want ) {
				$p->update_meta_data( self::META, 1 );
				$p->set_catalog_visibility( 'hidden' );
			} else {
				$p->delete_meta_data( self::META );
				if ( ! $p->get_meta( '_mdo_hidden' ) ) {
					$p->set_catalog_visibility( 'visible' );
				}
			}
			$p->save();
			$n++;
		}
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::SLUG . '&cat=' . $cat . '&saved=' . $n ) );
		exit;
	}

	public static function page() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$cat  = absint( $_GET['cat'] ?? 0 ); // phpcs:ignore
		$kids = MDO_Xmas::cat_kids();
		?>
		<div class="wrap">
			<h1>Assortiment</h1>
			<p style="max-width:900px">Kies een categorie. Bovenaan staan mijn voorstellen om te verbergen (uit het assortiment, geen foto, geen bedrukking, of bijna hetzelfde als een beter product), met de reden. Vink aan wat je verbergt. Verborgen producten staan niet meer in de winkel, het zoeken en de filters; een directe link en bestellingen blijven werken. De import zet ze niet terug.</p>
			<?php if ( isset( $_GET['saved'] ) ) : // phpcs:ignore ?>
				<div class="notice notice-success is-dismissible"><p><?php echo (int) $_GET['saved']; // phpcs:ignore ?> producten bijgewerkt.</p></div>
			<?php endif; ?>
			<form method="get" style="margin:12px 0">
				<input type="hidden" name="page" value="<?php echo esc_attr( self::SLUG ); ?>">
				<select name="cat" onchange="this.form.submit()" style="min-width:320px">
					<option value="">Kies een categorie…</option>
					<?php self::options( $kids, 0, 0, $cat ); ?>
				</select>
				<noscript><button class="button">Tonen</button></noscript>
			</form>
			<?php
			if ( ! $cat ) {
				echo '</div>';
				return;
			}
			$rows  = self::rows( $cat );
			$nsugg = count( array_filter( wp_list_pluck( $rows, 'hide' ) ) );
			$nhid  = count( array_filter( wp_list_pluck( $rows, 'hidden' ) ) );
			?>
			<style>
				.mdo-cur{display:grid;grid-template-columns:repeat(auto-fill,minmax(230px,1fr));gap:10px;max-width:1300px}
				.mdo-cur .mdo-ccard{display:flex;gap:10px;align-items:flex-start;background:#fff;border:1px solid #dcdcde;border-radius:10px;padding:8px}
				.mdo-cur .mdo-cpick{display:flex;flex-direction:column;align-items:center;gap:6px;cursor:pointer;flex:none}
				.mdo-cur .mdo-ccard.is-sugg{border-color:#dba617;background:#fffbea}
				.mdo-cur .mdo-ccard.is-hidden{opacity:.6}
				.mdo-cur .mdo-ccard.is-cmp{border-color:#72aee6;background:#f0f6fc}
				.mdo-cur .mdo-ccard.is-cmp .why{color:#135e96}
				.mdo-cur img{width:64px;height:64px;object-fit:contain;background:#f6f7f7;border-radius:8px;flex:none}
				.mdo-cur b{display:block;font-size:12.5px;line-height:1.3}
				.mdo-cur small{display:block;color:#646970;font-size:11.5px;margin-top:2px}
				.mdo-cur .why{color:#996800}
				.mdo-cur details{margin-top:4px;font-size:12px}
				.mdo-cur details[open]{grid-column:1/-1}
				.mdo-cur .mdo-ccard:has(details[open]){grid-column:1/-1}
				.mdo-cmp{border-collapse:collapse;margin:6px 0;background:#fff;width:100%;max-width:760px}
				.mdo-cmp th,.mdo-cmp td{border:1px solid #e3e3e3;padding:4px 8px;text-align:left;vertical-align:top;font-size:12px}
				.mdo-cmp thead img{width:72px;height:72px;object-fit:contain}
				.mdo-cmp tr.is-diff td{font-weight:700;background:#fffbea}
				.mdo-merge{display:inline-flex!important;gap:4px;border:0!important;padding:0!important;background:none!important;font-size:12px}
			</style>
			<p><strong><?php echo count( $rows ); ?> producten</strong> · <?php echo (int) $nsugg; ?> voorgesteld om te verbergen · <?php echo (int) $nhid; ?> nu verborgen
				&nbsp; <button type="button" class="button" id="mdo-cur-sugg">Vink alle voorstellen aan</button>
				<button type="button" class="button" id="mdo-cur-none">Alles weer tonen</button></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'mdo_curate' ); ?>
				<input type="hidden" name="action" value="mdo_curate">
				<input type="hidden" name="cat" value="<?php echo (int) $cat; ?>">
				<div class="mdo-cur">
				<?php foreach ( $rows as $r ) : ?>
					<div class="mdo-ccard <?php echo $r['hide'] ? 'is-sugg' : ( $r['best'] ? 'is-cmp' : '' ); ?> <?php echo $r['hidden'] ? 'is-hidden' : ''; ?>">
						<input type="hidden" name="ids[]" value="<?php echo (int) $r['id']; ?>">
						<label class="mdo-cpick" title="Verbergen"><input type="checkbox" class="mdo-cur-h<?php echo $r['hide'] ? ' is-sugg' : ''; ?>" name="hide[]" value="<?php echo (int) $r['id']; ?>" <?php checked( $r['hidden'] ); ?>>
						<?php if ( $r['img'] ) : ?><img src="<?php echo esc_url( $r['img'] ); ?>" alt="" loading="lazy"><?php endif; ?></label>
						<span>
							<b><?php echo esc_html( $r['name'] ); ?></b>
							<small><?php echo esc_html( $r['code'] ); ?> · vanaf <?php echo esc_html( html_entity_decode( wp_strip_all_tags( wc_price( $r['price'] ) ) ) ); ?> · <?php echo (int) $r['photos']; ?> foto's · <?php echo (int) $r['pos']; ?> drukposities<?php echo $r['stock'] ? '' : ' · geen voorraad'; ?></small>
							<?php if ( $r['why'] ) : ?><small class="why"><?php echo esc_html( $r['why'] ); ?></small><?php endif; ?>
							<?php $other = $r['parent'] ? $r['parent'] : $r['best']; ?>
							<?php if ( $other && get_post( $other ) ) : ?>
								<small><label class="mdo-merge"><input type="checkbox" name="merge[<?php echo (int) $r['id']; ?>]" value="<?php echo (int) $other; ?>" <?php checked( $r['parent'], $other ); ?>> Samenvoegen: uitvoering van <?php echo esc_html( get_post_meta( $other, '_mdo_master_code', true ) ); ?></label></small>
								<details><summary>Vergelijk met <?php echo esc_html( get_post_meta( $other, '_mdo_master_code', true ) ); ?></summary><?php echo self::compare_html( $r['id'], $other ); // phpcs:ignore ?></details>
							<?php endif; ?>
							<small><a href="<?php echo esc_url( get_permalink( $r['id'] ) ); ?>" target="_blank" rel="noopener">Bekijk ↗</a></small>
						</span>
					</div>
				<?php endforeach; ?>
				</div>
				<p><?php submit_button( 'Opslaan', 'primary', 'submit', false ); ?> <span class="description">Vinkje bij de foto = verborgen. "Samenvoegen" = verborgen in de winkel en als uitvoering te kiezen op de pagina van het andere product.</span></p>
			</form>
			<script>
			(function () {
				var s = document.getElementById('mdo-cur-sugg'), n = document.getElementById('mdo-cur-none');
				if (s) s.addEventListener('click', function () { document.querySelectorAll('.mdo-cur-h.is-sugg').forEach(function (c) { c.checked = true; }); });
				if (n) n.addEventListener('click', function () { document.querySelectorAll('.mdo-cur-h').forEach(function (c) { c.checked = false; }); });
			})();
			</script>
		</div>
		<?php
	}

	private static function options( array $kids, $parent, $depth, $sel ) {
		foreach ( $kids[ $parent ] ?? array() as $t ) {
			echo '<option value="' . (int) $t->term_id . '"' . selected( $sel, (int) $t->term_id, false ) . '>' . esc_html( str_repeat( '— ', $depth ) . html_entity_decode( $t->name ) . ' (' . (int) $t->count . ')' ) . '</option>';
			self::options( $kids, (int) $t->term_id, $depth + 1, $sel );
		}
	}
}
