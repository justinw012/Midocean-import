<?php
/**
 * PromoFun → Plugin bijwerken: zip kiezen, klikken, klaar.
 * Controleert eerst of de zip echt deze plugin is (map midocean-import met midocean-import.php) en welke versie erin zit,
 * en vervangt dan de plugin via de gewone installatieroutine van WordPress. De plugin blijft actief; instellingen blijven staan.
 */
defined( 'ABSPATH' ) || exit;

class MDO_Selfupdate {

	const SLUG = 'promofun-update';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 60 );
		add_action( 'admin_post_mdo_selfupdate', array( __CLASS__, 'handle' ) );
	}

	public static function menu() {
		add_submenu_page( MDO_Dashboard::SLUG, 'Plugin bijwerken', 'Plugin bijwerken', 'update_plugins', self::SLUG, array( __CLASS__, 'page' ) );
	}

	/** Versie uit de zip lezen zonder hem uit te pakken. */
	private static function inspect( $file ) {
		if ( ! class_exists( 'ZipArchive' ) ) {
			return array( 'ok' => true, 'version' => '' ); // kan niet controleren; WordPress controleert de zip zelf ook
		}
		$z = new ZipArchive();
		if ( true !== $z->open( $file ) ) {
			return array( 'ok' => false, 'err' => 'Dit is geen geldig zip-bestand.' );
		}
		$main = $z->getFromName( 'midocean-import/midocean-import.php' );
		$z->close();
		if ( false === $main ) {
			return array( 'ok' => false, 'err' => 'Deze zip is niet de PromoFun-plugin (de map midocean-import ontbreekt). Kies het bestand midocean-import-x.y.z.zip.' );
		}
		return array( 'ok' => true, 'version' => preg_match( '/^\s*\*\s*Version:\s*([0-9.]+)/mi', $main, $m ) ? $m[1] : '' );
	}

	public static function handle() {
		if ( ! current_user_can( 'update_plugins' ) || ! check_admin_referer( 'mdo_selfupdate' ) ) {
			wp_die( 'Geen toegang.' );
		}
		$back = admin_url( 'admin.php?page=' . self::SLUG );
		$f    = $_FILES['zip'] ?? null; // phpcs:ignore
		if ( ! $f || ! empty( $f['error'] ) || empty( $f['tmp_name'] ) || ! is_uploaded_file( $f['tmp_name'] ) ) {
			self::back( $back, 'err', 'Er is geen bestand ontvangen. Kies de zip en probeer het opnieuw.' );
		}
		if ( ! preg_match( '/\.zip$/i', (string) $f['name'] ) ) {
			self::back( $back, 'err', 'Kies een .zip-bestand.' );
		}
		$info = self::inspect( $f['tmp_name'] );
		if ( ! $info['ok'] ) {
			self::back( $back, 'err', $info['err'] );
		}
		$old = MDO_VERSION;

		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/misc.php';
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';

		// Kopie buiten de tijdelijke uploadmap: WordPress ruimt de upload na het verzoek op.
		$tmp = wp_tempnam( 'midocean-import.zip' );
		if ( ! $tmp || ! @copy( $f['tmp_name'], $tmp ) ) { // phpcs:ignore
			self::back( $back, 'err', 'Het bestand kon niet worden opgeslagen op de server.' );
		}
		if ( ! WP_Filesystem() ) {
			wp_delete_file( $tmp );
			self::back( $back, 'err', 'WordPress kan niet in de pluginmap schrijven (bestandsrechten). Werk de plugin bij via Plugins → Nieuwe plugin → Plugin uploaden.' );
		}
		$skin     = new WP_Ajax_Upgrader_Skin();
		$upgrader = new Plugin_Upgrader( $skin );
		$res      = $upgrader->install( $tmp, array( 'overwrite_package' => true ) );
		wp_delete_file( $tmp );

		if ( is_wp_error( $res ) || ! $res ) {
			$err = is_wp_error( $res ) ? $res->get_error_message() : implode( ' ', array_map( 'wp_strip_all_tags', (array) $skin->get_error_messages() ) );
			self::back( $back, 'err', 'Bijwerken lukte niet: ' . ( $err ? $err : 'onbekende fout' ) );
		}
		// Was de plugin actief, dan blijft hij dat (zelfde map); voor de zekerheid nog even nagaan.
		$plugin = 'midocean-import/midocean-import.php';
		if ( ! is_plugin_active( $plugin ) ) {
			activate_plugin( $plugin );
		}
		wp_clean_plugins_cache( true );
		self::back( $back, 'ok', 'Bijgewerkt van ' . $old . ' naar ' . ( $info['version'] ? $info['version'] : 'de nieuwe versie' ) . '. Leeg eventueel de paginacache.' );
	}

	private static function back( $url, $type, $msg ) {
		wp_safe_redirect( add_query_arg( array( 'mdo_t' => $type, 'mdo_msg' => rawurlencode( $msg ) ), $url ) );
		exit;
	}

	public static function page() {
		$msg = isset( $_GET['mdo_msg'] ) ? sanitize_text_field( wp_unslash( $_GET['mdo_msg'] ) ) : '';
		$err = isset( $_GET['mdo_t'] ) && 'err' === $_GET['mdo_t'];
		$max = size_format( wp_max_upload_size() );
		?>
		<div class="wrap">
			<h1>Plugin bijwerken</h1>
			<?php if ( $msg ) : ?><div class="notice notice-<?php echo $err ? 'error' : 'success'; ?>"><p><?php echo esc_html( $msg ); ?></p></div><?php endif; ?>
			<div style="background:#fff;border:1px solid #DCDCDE;border-radius:12px;padding:18px 20px;max-width:640px">
				<p style="margin-top:0">Huidige versie: <strong><?php echo esc_html( MDO_VERSION ); ?></strong></p>
				<form method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="mdo-su">
					<?php wp_nonce_field( 'mdo_selfupdate' ); ?>
					<input type="hidden" name="action" value="mdo_selfupdate">
					<p><input type="file" name="zip" accept=".zip,application/zip" required></p>
					<p><button class="button button-primary" type="submit">Bijwerken</button></p>
				</form>
				<p class="description">Kies het bestand <code>midocean-import-x.y.z.zip</code>. De plugin wordt vervangen en blijft actief; je instellingen, producten en bestellingen blijven gewoon staan. Maximaal <?php echo esc_html( $max ); ?>.</p>
			</div>
			<script>document.getElementById('mdo-su').addEventListener('submit',function(){var b=this.querySelector('button');b.disabled=true;b.textContent='Bezig met bijwerken…';});</script>
		</div>
		<?php
	}
}
