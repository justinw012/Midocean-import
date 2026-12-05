<?php
/**
 * Assortiment opschonen: per categorie een fotolijst om producten te verbergen,
 * gesorteerd op een voorstel (uit het assortiment, geen foto, bijna-dubbel, geen voorraad).
 * Verborgen = WooCommerce-zichtbaarheid "verborgen" + _mdo_manual_hide; de import laat dat staan.
 */
defined( 'ABSPATH' ) || exit;

class MDO_Curate {
	const SLUG = 'mdo-curate';
	const META = '_mdo_manual_hide';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 64 );
		add_action( 'admin_post_mdo_curate', array( __CLASS__, 'save' ) );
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
				'score'  => $score,
				'hide'   => false,
				'why'    => '',
				'hidden' => self::is_hidden( $id ),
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
				if ( ! $rows[ $id ]['hide'] ) {
					$rows[ $id ]['hide'] = true;
					$rows[ $id ]['why']  = 'Bijna hetzelfde als ' . $rows[ $best ]['code'] . ' (die heeft ' . ( $rows[ $best ]['score'] > $rows[ $id ]['score'] ? 'meer foto\'s/voorraad/drukposities' : 'een lagere prijs' ) . ')';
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
		$n     = 0;
		foreach ( $shown as $id ) {
			$p = wc_get_product( $id );
			if ( ! $p ) {
				continue;
			}
			$want = isset( $hide[ $id ] );
			if ( $want === self::is_hidden( $id ) ) {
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
				.mdo-cur label{display:flex;gap:10px;align-items:flex-start;background:#fff;border:1px solid #dcdcde;border-radius:10px;padding:8px;cursor:pointer}
				.mdo-cur label.is-sugg{border-color:#dba617;background:#fffbea}
				.mdo-cur label.is-hidden{opacity:.55}
				.mdo-cur img{width:64px;height:64px;object-fit:contain;background:#f6f7f7;border-radius:8px;flex:none}
				.mdo-cur b{display:block;font-size:12.5px;line-height:1.3}
				.mdo-cur small{display:block;color:#646970;font-size:11.5px;margin-top:2px}
				.mdo-cur .why{color:#996800}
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
					<label class="<?php echo $r['hide'] ? 'is-sugg' : ''; ?> <?php echo $r['hidden'] ? 'is-hidden' : ''; ?>">
						<input type="hidden" name="ids[]" value="<?php echo (int) $r['id']; ?>">
						<input type="checkbox" class="mdo-cur-h<?php echo $r['hide'] ? ' is-sugg' : ''; ?>" name="hide[]" value="<?php echo (int) $r['id']; ?>" <?php checked( $r['hidden'] ); ?> title="Verbergen">
						<?php if ( $r['img'] ) : ?><img src="<?php echo esc_url( $r['img'] ); ?>" alt="" loading="lazy"><?php endif; ?>
						<span>
							<b><?php echo esc_html( $r['name'] ); ?></b>
							<small><?php echo esc_html( $r['code'] ); ?> · vanaf <?php echo esc_html( html_entity_decode( wp_strip_all_tags( wc_price( $r['price'] ) ) ) ); ?> · <?php echo (int) $r['photos']; ?> foto's · <?php echo (int) $r['pos']; ?> drukposities<?php echo $r['stock'] ? '' : ' · geen voorraad'; ?></small>
							<?php if ( $r['why'] ) : ?><small class="why"><?php echo esc_html( $r['why'] ); ?></small><?php endif; ?>
							<small><a href="<?php echo esc_url( get_permalink( $r['id'] ) ); ?>" target="_blank" rel="noopener">Bekijk ↗</a></small>
						</span>
					</label>
				<?php endforeach; ?>
				</div>
				<p><?php submit_button( 'Opslaan', 'primary', 'submit', false ); ?> <span class="description">Aangevinkt = verborgen.</span></p>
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
