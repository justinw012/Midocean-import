<?php
/**
 * Collecties: eigen shoppagina's met een selectie producten (bijv. baby), met de gewone filters.
 * Beheer: PromoFun → Collecties. Op een pagina: [promofun_collectie naam="baby"].
 * Selectie werkt als bij de kerstmodus: woorden in de naam (optioneel omschrijving), categorieën,
 * losse artikelnummers, min uitgesloten producten.
 */
defined( 'ABSPATH' ) || exit;

class MDO_Collections {
	const OPT  = 'mdo_collections';
	const SLUG = 'mdo-collections';

	const PRESETS = array(
		'baby' => array( 'name' => "Baby's", 'words' => "baby\nslabbetje\nslab\nromper\nrammelaar\nbijtring\nspeen\nknuffel\nkraam\nspuugdoek\nhydrofiel\nbadcape" ),
	);

	public static function init() {
		add_shortcode( 'promofun_collectie', array( __CLASS__, 'shortcode' ) );
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 63 );
		add_action( 'admin_post_mdo_collection', array( __CLASS__, 'save' ) );
	}

	public static function all() {
		$c = get_option( self::OPT, array() );
		return is_array( $c ) ? $c : array();
	}

	public static function get( $slug ) {
		$all = self::all();
		$slug = sanitize_title( $slug );
		if ( empty( $all[ $slug ] ) ) {
			return null;
		}
		return wp_parse_args( $all[ $slug ], array( 'name' => $slug, 'words' => '', 'desc' => 0, 'cats' => array(), 'include' => '', 'exclude' => array(), 'xmas_ok' => 0 ) );
	}

	/** Product-ID's van een collectie (leeg als hij niet bestaat). */
	public static function ids( $slug ) {
		$c = self::get( $slug );
		if ( ! $c ) {
			return array();
		}
		$ids = MDO_Xmas::ids( $c );
		// Kerstartikelen horen niet in een gewone collectie (kerstman-knuffel bij "baby"), tenzij aangevinkt.
		if ( empty( $c['xmas_ok'] ) && 'kerst' !== $slug ) {
			// Losse artikelnummers die je zelf toevoegt, blijven er altijd in.
			$keep = array_flip( MDO_Xmas::include_ids( $c ) );
			$xmas = array_flip( MDO_Xmas::ids() );
			$ids  = array_values( array_filter( $ids, function ( $id ) use ( $keep, $xmas ) {
				return isset( $keep[ $id ] ) || ! isset( $xmas[ $id ] );
			} ) );
		}
		return $ids;
	}

	/** Collectie op de huidige pagina (via de shortcode), of ''. */
	public static function on_page() {
		if ( ! is_singular() ) {
			return '';
		}
		$post = get_post();
		if ( ! $post || ! has_shortcode( $post->post_content, 'promofun_collectie' ) ) {
			return '';
		}
		if ( preg_match( '/\[promofun_collectie[^\]]*naam=["\']?([^"\'\s\]]+)/', $post->post_content, $m ) ) {
			return sanitize_title( $m[1] );
		}
		return '';
	}

	public static function shortcode( $atts ) {
		$a = shortcode_atts( array( 'naam' => '' ), $atts );
		$c = self::get( $a['naam'] );
		if ( ! $c ) {
			return current_user_can( 'manage_woocommerce' ) ? '<p><em>Collectie "' . esc_html( $a['naam'] ) . '" bestaat niet (PromoFun → Collecties).</em></p>' : '';
		}
		if ( ! MDO_Settings::get( 'filter_on' ) ) {
			return '<p>Deze pagina heeft de productfilters nodig (PromoFun → Instellingen).</p>';
		}
		ob_start();
		MDO_Filter::root();
		return ob_get_clean();
	}

	/* ---------- Beheer ---------- */

	public static function menu() {
		add_submenu_page( MDO_Dashboard::SLUG, 'Collecties', 'Collecties', 'manage_woocommerce', self::SLUG, array( __CLASS__, 'page' ) );
	}

	public static function save() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( 'Geen toegang' );
		}
		check_admin_referer( 'mdo_collection' );
		$in     = wp_unslash( $_POST ); // phpcs:ignore
		$all    = self::all();
		$before = MDO_Sync::extra_codes();
		$slug = sanitize_title( $in['slug'] ?? '' );
		if ( ! empty( $in['delete'] ) && $slug ) {
			unset( $all[ $slug ] );
			update_option( self::OPT, $all, false );
			wp_safe_redirect( admin_url( 'admin.php?page=' . self::SLUG . '&deleted=1' ) );
			exit;
		}
		$name = sanitize_text_field( $in['name'] ?? '' );
		if ( ! $slug ) {
			$slug = sanitize_title( $name );
		}
		if ( ! $slug ) {
			wp_safe_redirect( admin_url( 'admin.php?page=' . self::SLUG ) );
			exit;
		}
		$old   = $all[ $slug ] ?? array();
		$words = isset( $in['words'] ) ? sanitize_textarea_field( $in['words'] ) : ( $old['words'] ?? ( self::PRESETS[ $slug ]['words'] ?? $slug ) );
		$all[ $slug ] = array(
			'name'    => $name ? $name : ( $old['name'] ?? $slug ),
			'words'   => $words,
			'desc'    => empty( $in['desc'] ) ? 0 : 1,
			'cats'    => array_values( array_filter( array_map( 'absint', (array) ( $in['cats'] ?? array() ) ) ) ),
			'include' => sanitize_textarea_field( $in['include'] ?? '' ),
			'exclude' => array_values( array_filter( array_map( 'absint', (array) ( $in['exclude'] ?? array() ) ) ) ),
			'xmas_ok' => empty( $in['xmas_ok'] ) ? 0 : 1,
		);
		update_option( self::OPT, $all, false );
		MDO_Xmas::flush();
		MDO_Sync::extra_changed( $before, MDO_Sync::extra_codes() );
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::SLUG . '&edit=' . $slug . '&saved=1' ) );
		exit;
	}

	public static function page() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$edit = sanitize_title( wp_unslash( $_GET['edit'] ?? '' ) ); // phpcs:ignore
		echo '<div class="wrap mdo-sel-admin">';
		MDO_Xmas::selection_style();
		if ( isset( $_GET['saved'] ) ) { // phpcs:ignore
			echo '<div class="notice notice-success is-dismissible"><p>Opgeslagen.</p></div>';
		}
		if ( isset( $_GET['deleted'] ) ) { // phpcs:ignore
			echo '<div class="notice notice-success is-dismissible"><p>Collectie verwijderd.</p></div>';
		}
		$c = $edit ? self::get( $edit ) : null;
		if ( $c ) {
			self::edit_page( $edit, $c );
		} else {
			self::list_page();
		}
		echo '</div>';
	}

	private static function list_page() {
		$all = self::all();
		?>
		<h1>Collecties</h1>
		<p>Een collectie is een eigen shoppagina met een selectie producten en de gewone filters. Maak een collectie, en zet de shortcode op een pagina.</p>
		<?php if ( $all ) : ?>
			<table class="widefat striped" style="max-width:980px">
				<thead><tr><th>Naam</th><th>Shortcode</th><th>Producten</th><th></th></tr></thead>
				<tbody>
				<?php foreach ( $all as $slug => $def ) : ?>
					<tr>
						<td><strong><?php echo esc_html( $def['name'] ?? $slug ); ?></strong></td>
						<td><code>[promofun_collectie naam="<?php echo esc_html( $slug ); ?>"]</code></td>
						<td><?php echo (int) count( self::ids( $slug ) ); ?></td>
						<td><a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::SLUG . '&edit=' . $slug ) ); ?>">Bewerken</a></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>
		<h2>Nieuwe collectie</h2>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php wp_nonce_field( 'mdo_collection' ); ?>
			<input type="hidden" name="action" value="mdo_collection">
			<p><label>Naam <input type="text" name="name" placeholder="bijv. Baby" required></label>
			<button class="button button-primary">Maken</button></p>
			<p class="description">Bij "Baby" vul ik alvast babywoorden in (baby, slabbetje, rammelaar, bijtring…). Daarna kun je alles aanpassen.</p>
		</form>
		<?php
	}

	private static function edit_page( $slug, $c ) {
		$all  = MDO_Xmas::ids( array_merge( $c, array( 'exclude' => array() ) ) );
		if ( empty( $c['xmas_ok'] ) ) {
			$keep = array_flip( MDO_Xmas::include_ids( $c ) );
			$xmas = array_flip( MDO_Xmas::ids() );
			$all  = array_values( array_filter( $all, function ( $id ) use ( $keep, $xmas ) {
				return isset( $keep[ $id ] ) || ! isset( $xmas[ $id ] );
			} ) );
		}
		$excl = array_map( 'intval', (array) $c['exclude'] );
		$kids = MDO_Xmas::cat_kids();
		$o    = $c;
		$page = self::page_with( $slug );
		?>
		<h1>Collectie: <?php echo esc_html( $c['name'] ); ?></h1>
		<p><a href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::SLUG ) ); ?>">‹ Alle collecties</a></p>
		<div class="mdo-x-state">
			<strong><?php echo esc_html( sprintf( '%d producten', count( array_diff( $all, $excl ) ) ) ); ?></strong>
			<span>Shortcode: <code>[promofun_collectie naam="<?php echo esc_html( $slug ); ?>"]</code></span>
			<?php if ( $page ) : ?>
				<a class="button" href="<?php echo esc_url( get_permalink( $page ) ); ?>" target="_blank" rel="noopener">Bekijk pagina</a>
			<?php else : ?>
				<span class="description">Nog op geen enkele pagina. Maak een pagina en zet de shortcode erin.</span>
			<?php endif; ?>
		</div>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php wp_nonce_field( 'mdo_collection' ); ?>
			<input type="hidden" name="action" value="mdo_collection">
			<input type="hidden" name="slug" value="<?php echo esc_attr( $slug ); ?>">
			<table class="form-table" role="presentation">
				<tr><th>Naam</th><td><input type="text" name="name" value="<?php echo esc_attr( $c['name'] ); ?>" class="regular-text"></td></tr>
				<tr><th>Kerstartikelen</th><td><label><input type="checkbox" name="xmas_ok" value="1" <?php checked( $c['xmas_ok'] ); ?>> Kerstartikelen mogen in deze collectie</label>
					<p class="description">Standaard uit: wat in de kerstmodus valt, komt niet in deze collectie. Eén kerstartikel wel? Zet het artikelnummer bij "Losse producten toevoegen", dat gaat altijd voor.</p></td></tr>
				<?php MDO_Xmas::selection_rows( $o, $all, $excl, $kids, 'Woorden' ); ?>
			</table>
			<?php submit_button( 'Opslaan' ); ?>
		</form>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return confirm('Collectie verwijderen? De pagina zelf blijft bestaan.');">
			<?php wp_nonce_field( 'mdo_collection' ); ?>
			<input type="hidden" name="action" value="mdo_collection">
			<input type="hidden" name="slug" value="<?php echo esc_attr( $slug ); ?>">
			<button class="button-link-delete" name="delete" value="1">Collectie verwijderen</button>
		</form>
		<?php
	}

	private static function page_with( $slug ) {
		global $wpdb;
		$like = '%' . $wpdb->esc_like( 'promofun_collectie' ) . '%' . $wpdb->esc_like( $slug ) . '%';
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type IN ('page','post') AND post_content LIKE %s LIMIT 1", $like ) );
	}
}
