<?php
/**
 * Alle mail van de site via de SMTP-server van PromoFun (WordPress, WooCommerce, contactformulier, offertes).
 * PromoFun → E-mail: server, poort, beveiliging, inlog, afzender, testmail en een logboek.
 * Het logboek bewaart geen e-mailadressen, namen of inhoud: alleen tijd, soort mail en of het lukte.
 * Het wachtwoord kan ook in wp-config.php: define( 'MDO_SMTP_PASS', '...' );
 */
defined( 'ABSPATH' ) || exit;

class MDO_Mail {

	const SLUG = 'promofun-mail';
	const OPT  = 'mdo_smtp';
	const LOG  = 'mdo_mail_log';

	public static function init() {
		add_action( 'phpmailer_init', array( __CLASS__, 'phpmailer' ), 99 );
		add_filter( 'wp_mail_from', array( __CLASS__, 'from' ), 99 );
		add_filter( 'wp_mail_from_name', array( __CLASS__, 'from_name' ), 99 );
		add_filter( 'woocommerce_email_from_address', array( __CLASS__, 'from' ), 99 );
		add_filter( 'woocommerce_email_from_name', array( __CLASS__, 'from_name' ), 99 );
		add_action( 'wp_mail_succeeded', array( __CLASS__, 'log_ok' ) );
		add_action( 'wp_mail_failed', array( __CLASS__, 'log_fail' ) );
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 40 );
		add_action( 'admin_post_mdo_smtp', array( __CLASS__, 'save' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
		add_action( 'admin_bar_menu', array( __CLASS__, 'webmail_bar' ), 90 );
	}

	/** Webmail (Roundcube van de hosting) op het eigen domein. */
	public static function webmail_url() {
		return home_url( '/webmail/' );
	}

	public static function webmail_bar( $bar ) {
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$bar->add_node( array(
			'id'    => 'mdo-webmail',
			'title' => '<span class="ab-icon dashicons dashicons-email-alt" style="margin-top:2px"></span><span class="ab-label">Webmail</span>',
			'href'  => self::webmail_url(),
			'meta'  => array( 'target' => '_blank', 'rel' => 'noopener', 'title' => 'Je PromoFun-mailbox openen' ),
		) );
	}

	/** Melding in het beheer zolang de mail niet via de SMTP-server van PromoFun gaat. */
	public static function notice() {
		if ( self::active() || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$scr = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$id  = $scr ? (string) $scr->id : '';
		if ( false === strpos( $id, 'shop_order' ) && false === strpos( $id, 'wc-orders' ) && false === strpos( $id, 'promofun' ) && 'dashboard' !== $id ) {
			return;
		}
		if ( false !== strpos( $id, self::SLUG ) ) {
			return;
		}
		echo '<div class="notice notice-warning"><p><strong>Mail gaat nog niet via de mailserver van PromoFun.</strong> Offertes en bestelmails worden nu door de webserver verstuurd (als <code>wordpress@…</code>) en komen vaak niet aan. <a href="' . esc_url( admin_url( 'admin.php?page=' . self::SLUG ) ) . '">Stel de SMTP-server in</a>.</p></div>';
	}

	public static function opt() {
		$o = get_option( self::OPT, array() );
		return wp_parse_args( is_array( $o ) ? $o : array(), array(
			'on'        => 0,
			'host'      => '',
			'port'      => 587,
			'secure'    => 'tls',
			'user'      => '',
			'pass'      => '',
			'from'      => '',
			'from_name' => 'PromoFun',
		) );
	}

	private static function pass( $o ) {
		return defined( 'MDO_SMTP_PASS' ) ? (string) MDO_SMTP_PASS : (string) $o['pass'];
	}

	private static function active( $o = null ) {
		$o = $o ? $o : self::opt();
		return ! empty( $o['on'] ) && '' !== $o['host'];
	}

	public static function phpmailer( $m ) {
		$o = self::opt();
		if ( ! self::active( $o ) ) {
			return;
		}
		$m->isSMTP();
		$m->Host       = $o['host'];
		$m->Port       = (int) $o['port'];
		$m->SMTPSecure = in_array( $o['secure'], array( 'tls', 'ssl' ), true ) ? $o['secure'] : '';
		$m->SMTPAutoTLS = 'none' !== $o['secure'];
		$m->SMTPAuth   = '' !== $o['user'];
		if ( $m->SMTPAuth ) {
			$m->Username = $o['user'];
			$m->Password = self::pass( $o );
		}
		$m->Timeout = 20;
		// Afzender gelijk aan het inlogadres, anders weigeren veel mailservers of komt het in de spam.
		$from = self::from( $m->From );
		if ( is_email( $from ) ) {
			$m->From   = $from;
			$m->Sender = $from;
		}
	}

	public static function from( $v ) {
		$o = self::opt();
		if ( ! self::active( $o ) ) {
			// Zonder SMTP: liever het eigen winkeladres dan wordpress@…, als dat op het eigen domein staat.
			if ( 0 === strpos( (string) $v, 'wordpress@' ) ) {
				$host = strtolower( preg_replace( '/^www\./', '', (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) );
				foreach ( array( $o['from'], get_option( 'woocommerce_email_from_address' ), class_exists( 'MDO_Settings' ) ? MDO_Settings::get( 'footer_email' ) : '' ) as $c ) {
					$c = sanitize_email( (string) $c );
					if ( is_email( $c ) && $host && strtolower( substr( strrchr( $c, '@' ), 1 ) ) === $host ) {
						return $c;
					}
				}
			}
			return $v;
		}
		if ( is_email( $o['from'] ) ) {
			return $o['from'];
		}
		return is_email( $o['user'] ) ? $o['user'] : $v;
	}

	public static function from_name( $v ) {
		$o = self::opt();
		if ( '' !== trim( $o['from_name'] ) && ( self::active( $o ) || 'WordPress' === $v ) ) {
			return $o['from_name'];
		}
		return $v;
	}

	// ---------- logboek (geanonimiseerd) ----------

	/** Alleen de soort mail: alles na de dubbele punt (namen, producten) en e-mailadressen eruit. */
	private static function kind( $subject ) {
		$s = (string) $subject;
		$s = preg_replace( '/[^\s@<>]+@[^\s@<>]+/', '[e-mail]', $s );
		$s = preg_replace( '/:.*$/s', '', $s );
		$s = preg_replace( '/\s*\((?![#\d])[^)]*\)/', '', $s ); // "(Bedrijf)" weg, "(#123)" blijft
		return mb_substr( trim( $s ), 0, 80 );
	}

	private static function add( $ok, $subject, $err = '' ) {
		$log = get_option( self::LOG, array() );
		$log = is_array( $log ) ? $log : array();
		array_unshift( $log, array(
			't'   => time(),
			'ok'  => $ok ? 1 : 0,
			'k'   => self::kind( $subject ),
			'via' => self::active() ? 'smtp' : 'server',
			'err' => mb_substr( preg_replace( '/[^\s@<>]+@[^\s@<>]+/', '[e-mail]', (string) $err ), 0, 200 ),
		) );
		update_option( self::LOG, array_slice( $log, 0, 40 ), false );
	}

	public static function log_ok( $data ) {
		self::add( true, $data['subject'] ?? '' );
	}

	public static function log_fail( $error ) {
		$d = is_wp_error( $error ) ? (array) $error->get_error_data() : array();
		self::add( false, $d['subject'] ?? '', is_wp_error( $error ) ? $error->get_error_message() : '' );
	}

	// ---------- beheer ----------

	public static function menu() {
		add_submenu_page( MDO_Dashboard::SLUG, 'E-mail', 'E-mail', 'manage_options', self::SLUG, array( __CLASS__, 'page' ) );
		global $submenu;
		if ( current_user_can( 'manage_woocommerce' ) || current_user_can( 'manage_options' ) ) {
			$submenu[ MDO_Dashboard::SLUG ][] = array( 'Webmail ↗', 'manage_woocommerce', self::webmail_url() ); // phpcs:ignore
		}
	}

	public static function save() {
		if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'mdo_smtp' ) ) {
			wp_die( 'Geen toegang.' );
		}
		$o = self::opt();
		$o['on']        = empty( $_POST['on'] ) ? 0 : 1;
		$o['host']      = sanitize_text_field( wp_unslash( $_POST['host'] ?? '' ) );
		$o['port']      = max( 1, absint( $_POST['port'] ?? 587 ) );
		$sec            = sanitize_key( wp_unslash( $_POST['secure'] ?? 'tls' ) );
		$o['secure']    = in_array( $sec, array( 'tls', 'ssl', 'none' ), true ) ? $sec : 'tls';
		$o['user']      = sanitize_text_field( wp_unslash( $_POST['user'] ?? '' ) );
		$o['from']      = sanitize_email( wp_unslash( $_POST['from'] ?? '' ) );
		$o['from_name'] = sanitize_text_field( wp_unslash( $_POST['from_name'] ?? '' ) );
		$pw             = (string) wp_unslash( $_POST['pass'] ?? '' ); // phpcs:ignore -- wachtwoord niet aanpassen
		if ( '' !== $pw ) {
			$o['pass'] = $pw;
		}
		update_option( self::OPT, $o, false );
		$msg = 'Opgeslagen.';
		if ( ! empty( $_POST['test'] ) ) {
			$to  = sanitize_email( wp_unslash( $_POST['test_to'] ?? '' ) );
			$to  = $to ? $to : wp_get_current_user()->user_email;
			$err = '';
			$cb  = function ( $e ) use ( &$err ) {
				$err = $e->get_error_message();
			};
			add_action( 'wp_mail_failed', $cb );
			$ok = wp_mail( $to, 'Testmail van ' . get_bloginfo( 'name' ), "Deze testmail is verstuurd via de instellingen onder PromoFun → E-mail.\n\nKomt hij goed binnen (niet in de spam)? Dan werkt het." );
			remove_action( 'wp_mail_failed', $cb );
			$msg = $ok ? 'Opgeslagen. Testmail verstuurd; kijk ook even in de map Ongewenst.' : 'Opgeslagen, maar de testmail lukte niet: ' . preg_replace( '/[^\s@<>]+@[^\s@<>]+/', '[e-mail]', $err );
		}
		wp_safe_redirect( add_query_arg( array( 'page' => self::SLUG, 'mdo_msg' => rawurlencode( $msg ) ), admin_url( 'admin.php' ) ) );
		exit;
	}

	public static function page() {
		$o   = self::opt();
		$msg = isset( $_GET['mdo_msg'] ) ? sanitize_text_field( wp_unslash( $_GET['mdo_msg'] ) ) : '';
		$log = get_option( self::LOG, array() );
		$has = defined( 'MDO_SMTP_PASS' ) || '' !== (string) $o['pass'];
		$err = $msg && false !== strpos( $msg, 'lukte niet' );
		?>
		<div class="wrap">
			<h1>PromoFun – E-mail</h1>
			<?php if ( $msg ) : ?><div class="notice notice-<?php echo $err ? 'error' : 'success'; ?>"><p><?php echo esc_html( $msg ); ?></p></div><?php endif; ?>
			<p style="max-width:820px">Alle mail van de site (bestellingen, offertes, contactformulier, wachtwoord vergeten) gaat via deze mailserver en met dit afzenderadres. Zonder deze instelling verstuurt de webserver zelf de mail als <code>wordpress@…</code>; die komt vaak in de spam of helemaal niet aan. De gegevens vind je bij je mailprovider (bijv. in het beheer van je hosting onder E-mail).</p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'mdo_smtp' ); ?>
				<input type="hidden" name="action" value="mdo_smtp">
				<table class="form-table">
					<tr><th>Gebruiken</th><td><label><input type="checkbox" name="on" value="1" <?php checked( $o['on'] ); ?>> Alle mail via deze SMTP-server versturen</label></td></tr>
					<tr><th><label for="mdo-h">SMTP-server</label></th><td><input id="mdo-h" name="host" class="regular-text" value="<?php echo esc_attr( $o['host'] ); ?>" placeholder="bijv. mail.promofun.nl of smtp.office365.com"></td></tr>
					<tr><th><label for="mdo-p">Poort en beveiliging</label></th><td>
						<input id="mdo-p" name="port" type="number" class="small-text" value="<?php echo esc_attr( $o['port'] ); ?>">
						<select name="secure">
							<option value="tls" <?php selected( $o['secure'], 'tls' ); ?>>STARTTLS (meestal poort 587)</option>
							<option value="ssl" <?php selected( $o['secure'], 'ssl' ); ?>>SSL/TLS (meestal poort 465)</option>
							<option value="none" <?php selected( $o['secure'], 'none' ); ?>>Geen</option>
						</select></td></tr>
					<tr><th><label for="mdo-u">Gebruikersnaam</label></th><td><input id="mdo-u" name="user" class="regular-text" value="<?php echo esc_attr( $o['user'] ); ?>" autocomplete="off" placeholder="meestal het volledige e-mailadres"></td></tr>
					<tr><th><label for="mdo-pw">Wachtwoord</label></th><td>
						<?php if ( defined( 'MDO_SMTP_PASS' ) ) : ?>
							<em>Staat in wp-config.php (MDO_SMTP_PASS).</em>
						<?php else : ?>
							<input id="mdo-pw" name="pass" type="password" class="regular-text" value="" autocomplete="new-password" placeholder="<?php echo $has ? '•••••••• (opgeslagen, leeg laten om te houden)' : ''; ?>">
							<p class="description">Veiliger: zet het in wp-config.php met <code>define( 'MDO_SMTP_PASS', '…' );</code> Dan staat het niet in de database.</p>
						<?php endif; ?>
					</td></tr>
					<tr><th><label for="mdo-f">Afzender</label></th><td>
						<input id="mdo-fn" name="from_name" class="regular-text" value="<?php echo esc_attr( $o['from_name'] ); ?>" placeholder="PromoFun"><br>
						<input id="mdo-f" name="from" class="regular-text" value="<?php echo esc_attr( $o['from'] ); ?>" placeholder="leeg = de gebruikersnaam" style="margin-top:6px">
						<p class="description">Gebruik hetzelfde adres als de gebruikersnaam (of een alias daarvan), anders weigert de mailserver het vaak.</p>
					</td></tr>
					<tr><th><label for="mdo-t">Testmail naar</label></th><td><input id="mdo-t" name="test_to" class="regular-text" value="" placeholder="leeg = jouw eigen adres"></td></tr>
				</table>
				<p>
					<button class="button button-primary" name="save" value="1">Opslaan</button>
					<button class="button" name="test" value="1">Opslaan en testmail sturen</button>
				</p>
			</form>

			<h2>Mail lezen</h2>
			<p style="max-width:820px">Webmail: <a href="<?php echo esc_url( self::webmail_url() ); ?>" target="_blank" rel="noopener"><?php echo esc_html( self::webmail_url() ); ?></a> (inloggen met je volledige e-mailadres en het wachtwoord van de mailbox; staat ook bovenin de beheerbalk).<br>
			Op iPad of iPhone: Instellingen → Apps → Mail → Mailaccounts → Nieuwe account → Andere → E-mailaccount. Kies IMAP, en gebruik voor inkomend én uitgaand <code>mail.promofun.nl</code> met je volledige e-mailadres als gebruikersnaam.</p>

			<h2>Laatst verstuurde mails</h2>
			<p class="description">Zonder adressen, namen of inhoud: alleen het soort mail en of het versturen lukte. "Gelukt" betekent dat de mailserver hem heeft aangenomen; niet dat hij niet in de spam belandde.</p>
			<?php if ( ! $log ) : ?>
				<p>Nog niets.</p>
			<?php else : ?>
				<table class="widefat striped" style="max-width:900px">
					<thead><tr><th>Tijd</th><th>Soort</th><th>Via</th><th>Resultaat</th></tr></thead>
					<tbody>
					<?php foreach ( (array) $log as $l ) : ?>
						<tr>
							<td><?php echo esc_html( wp_date( 'j M H:i', (int) $l['t'] ) ); ?></td>
							<td><?php echo esc_html( $l['k'] ); ?></td>
							<td><?php echo 'smtp' === $l['via'] ? 'SMTP' : 'Webserver'; ?></td>
							<td><?php echo $l['ok'] ? '<span style="color:#1a7f37">Gelukt</span>' : '<span style="color:#b32d2e">Mislukt</span> ' . esc_html( $l['err'] ); ?></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</div>
		<?php
	}
}
