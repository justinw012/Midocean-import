<?php
/**
 * Alle mail van de site via de SMTP-server van PromoFun, met twee accounts:
 * "Sales" (bestellingen en offertes) en "Info" (al het andere). Per soort mail is in te stellen welk account hij gebruikt.
 * PromoFun → E-mail: server, poort, beveiliging, per account inlog en afzender, routering, testmail per account en een logboek.
 * Het logboek bewaart geen e-mailadressen, namen of inhoud: alleen tijd, soort mail, account en of het lukte.
 * Wachtwoorden kunnen ook in wp-config.php: define( 'MDO_SMTP_PASS', '...' ); (Sales) en define( 'MDO_SMTP_PASS_INFO', '...' ); (Info).
 */
defined( 'ABSPATH' ) || exit;

class MDO_Mail {

	const SLUG = 'promofun-mail';
	const OPT  = 'mdo_smtp';
	const LOG  = 'mdo_mail_log';

	/** Soort mail die nu verstuurd wordt (sleutel uit kinds()), of null. */
	private static $ctx = null;
	/** Account dat de testknop afdwingt. */
	private static $force = null;
	/** Account dat bij de laatste mail echt gebruikt is ('sales', 'info' of '' = webserver). */
	private static $used = '';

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
		add_action( 'admin_init', array( __CLASS__, 'migrate' ) );

		// Soort mail herkennen. WooCommerce: het id van de mail (komt vlak voor het versturen langs).
		add_filter( 'woocommerce_email_headers', array( __CLASS__, 'wc_kind' ), 1, 3 );
		// WordPress-accountmails.
		foreach ( array( 'retrieve_password_notification_email', 'wp_new_user_notification_email', 'wp_new_user_notification_email_admin', 'password_change_email', 'email_change_email', 'new_user_email_content', 'user_request_action_email_content' ) as $f ) {
			add_filter( $f, array( __CLASS__, 'wp_account_kind' ), 1 );
		}
	}

	// ---------- soorten mail en routering ----------

	/** Alle soorten met label en standaardaccount. */
	public static function kinds() {
		return array(
			'new_order'                 => array( 'Nieuwe bestelling (aan de winkel)', 'sales' ),
			'cancelled_order'           => array( 'Geannuleerde bestelling', 'sales' ),
			'failed_order'              => array( 'Mislukte bestelling', 'sales' ),
			'customer_on_hold_order'    => array( 'Bestelling in de wacht', 'sales' ),
			'customer_processing_order' => array( 'Bestelling in behandeling', 'sales' ),
			'customer_completed_order'  => array( 'Bestelling afgerond', 'sales' ),
			'customer_refunded_order'   => array( 'Bestelling terugbetaald', 'sales' ),
			'customer_invoice'          => array( 'Bestelgegevens / offerte met betaallink', 'sales' ),
			'customer_note'             => array( 'Notitie voor de klant', 'sales' ),
			'mdo_quote_received'        => array( 'Offerteaanvraag ontvangen (klant)', 'sales' ),
			'mdo_quote_new'             => array( 'Nieuwe offerteaanvraag (winkel)', 'sales' ),
			'mdo_order_change'          => array( 'Klant heeft bestelling aangepast (winkel)', 'sales' ),
			'contact'                   => array( 'Contactformulier', 'info' ),
			'customer_reset_password'   => array( 'Wachtwoord opnieuw instellen (winkelaccount)', 'info' ),
			'customer_new_account'      => array( 'Nieuw account (winkel)', 'info' ),
			'wp_account'                => array( 'WordPress: wachtwoord, nieuw account, e-mailadres bevestigen', 'info' ),
			'other'                     => array( 'Overig: systeemmails, betaalgateways, andere WooCommerce-mails', 'info' ),
		);
	}

	/** Zet de soort voor de volgende mail (voor eigen wp_mail-aanroepen). */
	public static function set_kind( $kind ) {
		self::$ctx = (string) $kind;
	}

	public static function wc_kind( $headers, $id = '', $object = null ) {
		$id        = (string) $id;
		self::$ctx = isset( self::kinds()[ $id ] ) ? $id : 'other';
		return $headers;
	}

	public static function wp_account_kind( $v ) {
		self::$ctx = 'wp_account';
		return $v;
	}

	private static function route( $o, $kind ) {
		$kinds = self::kinds();
		$kind  = isset( $kinds[ $kind ] ) ? $kind : 'other';
		$r     = (string) ( $o['route'][ $kind ] ?? $kinds[ $kind ][1] );
		return in_array( $r, array( 'sales', 'info' ), true ) ? $r : $kinds[ $kind ][1];
	}

	// ---------- instellingen ----------

	private static function acc_defaults( $name ) {
		return array( 'user' => '', 'pass' => '', 'from' => '', 'from_name' => $name );
	}

	public static function opt() {
		$o = get_option( self::OPT, array() );
		$o = is_array( $o ) ? $o : array();
		// Oude opzet (één account): automatisch het account Sales.
		if ( ! isset( $o['acc'] ) ) {
			$o['acc'] = array(
				'sales' => array(
					'user'      => (string) ( $o['user'] ?? '' ),
					'pass'      => (string) ( $o['pass'] ?? '' ),
					'from'      => (string) ( $o['from'] ?? '' ),
					'from_name' => (string) ( $o['from_name'] ?? 'PromoFun' ),
				),
			);
		}
		$o = wp_parse_args( $o, array(
			'on'     => 0,
			'host'   => '',
			'port'   => 587,
			'secure' => 'tls',
			'route'  => array(),
		) );
		$o['acc']['sales'] = wp_parse_args( (array) ( $o['acc']['sales'] ?? array() ), self::acc_defaults( 'PromoFun' ) );
		$o['acc']['info']  = wp_parse_args( (array) ( $o['acc']['info'] ?? array() ), self::acc_defaults( 'PromoFun' ) );
		$o['route']        = is_array( $o['route'] ) ? $o['route'] : array();
		unset( $o['user'], $o['pass'], $o['from'], $o['from_name'] );
		return $o;
	}

	/** Eenmalig: oude instellingen in de nieuwe opzet opslaan. */
	public static function migrate() {
		$raw = get_option( self::OPT, null );
		if ( is_array( $raw ) && ! isset( $raw['acc'] ) ) {
			update_option( self::OPT, self::opt(), false );
		}
	}

	private static function pass( $o, $acc ) {
		if ( 'info' === $acc ) {
			return defined( 'MDO_SMTP_PASS_INFO' ) ? (string) MDO_SMTP_PASS_INFO : (string) $o['acc']['info']['pass'];
		}
		return defined( 'MDO_SMTP_PASS' ) ? (string) MDO_SMTP_PASS : (string) $o['acc']['sales']['pass'];
	}

	private static function has_pass( $o, $acc ) {
		return '' !== self::pass( $o, $acc );
	}

	/** Bruikbaar account: inlognaam ingevuld. */
	private static function usable( $o, $acc ) {
		return '' !== (string) $o['acc'][ $acc ]['user'];
	}

	private static function active( $o = null ) {
		$o = $o ? $o : self::opt();
		return ! empty( $o['on'] ) && '' !== $o['host'] && ( self::usable( $o, 'sales' ) || self::usable( $o, 'info' ) );
	}

	/** Welk account de volgende mail gebruikt. Is het gekozen account niet ingevuld, dan het andere. */
	private static function pick( $o ) {
		$acc = self::$force ? self::$force : self::route( $o, self::$ctx ? self::$ctx : 'other' );
		if ( ! self::usable( $o, $acc ) && ! self::$force ) {
			$acc = 'sales' === $acc ? 'info' : 'sales';
		}
		return $acc;
	}

	private static function acc_from( $o, $acc ) {
		$a = $o['acc'][ $acc ];
		if ( is_email( $a['from'] ) ) {
			return $a['from'];
		}
		return is_email( $a['user'] ) ? $a['user'] : '';
	}

	// ---------- versturen ----------

	public static function phpmailer( $m ) {
		$o          = self::opt();
		self::$used = '';
		if ( ! self::active( $o ) ) {
			return;
		}
		$acc = self::pick( $o );
		if ( ! self::usable( $o, $acc ) ) {
			return;
		}
		$m->isSMTP();
		$m->Host        = $o['host'];
		$m->Port        = (int) $o['port'];
		$m->SMTPSecure  = in_array( $o['secure'], array( 'tls', 'ssl' ), true ) ? $o['secure'] : '';
		$m->SMTPAutoTLS = 'none' !== $o['secure'];
		$m->SMTPAuth    = true;
		$m->Username    = $o['acc'][ $acc ]['user'];
		$m->Password    = self::pass( $o, $acc );
		$m->Timeout     = 20;
		// Afzender gelijk aan het account, anders weigert de mailserver het of komt het in de spam.
		$from = self::acc_from( $o, $acc );
		if ( is_email( $from ) ) {
			$m->From   = $from;
			$m->Sender = $from;
			$name      = trim( (string) $o['acc'][ $acc ]['from_name'] );
			if ( '' !== $name ) {
				$m->FromName = $name;
			}
			// Antwoorden gaan naar hetzelfde account; behalve als de mail al een eigen Reply-To heeft
			// (melding van een offerteaanvraag of contactformulier: dan gaat je antwoord naar de klant).
			$own = array_filter( array( strtolower( self::acc_from( $o, 'sales' ) ), strtolower( self::acc_from( $o, 'info' ) ), strtolower( (string) get_option( 'woocommerce_email_from_address' ) ) ) );
			$rt  = array_map( 'strtolower', array_keys( (array) $m->getReplyToAddresses() ) );
			if ( ! $rt || ! array_diff( $rt, $own ) ) {
				// Geen Reply-To, of alleen een van onze eigen adressen (WooCommerce zet het afzenderadres): het gekozen account.
				try {
					$m->clearReplyTos();
					$m->addReplyTo( $from, $name );
				} catch ( \Throwable $e ) { // phpcs:ignore -- nooit een mail laten vastlopen op de Reply-To
				}
			}
		}
		self::$used = $acc;
	}

	public static function from( $v ) {
		$o = self::opt();
		if ( ! self::active( $o ) ) {
			// Zonder SMTP: liever het eigen winkeladres dan wordpress@…, als dat op het eigen domein staat.
			if ( 0 === strpos( (string) $v, 'wordpress@' ) ) {
				$host = strtolower( preg_replace( '/^www\./', '', (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) );
				foreach ( array( $o['acc']['sales']['from'], get_option( 'woocommerce_email_from_address' ), class_exists( 'MDO_Settings' ) ? MDO_Settings::get( 'footer_email' ) : '' ) as $c ) {
					$c = sanitize_email( (string) $c );
					if ( is_email( $c ) && $host && strtolower( substr( strrchr( $c, '@' ), 1 ) ) === $host ) {
						return $c;
					}
				}
			}
			return $v;
		}
		$f = self::acc_from( $o, self::pick( $o ) );
		return $f ? $f : $v;
	}

	public static function from_name( $v ) {
		$o    = self::opt();
		$name = trim( (string) $o['acc'][ self::active( $o ) ? self::pick( $o ) : 'sales' ]['from_name'] );
		if ( '' !== $name && ( self::active( $o ) || 'WordPress' === $v ) ) {
			return $name;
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
			'via' => self::$used ? 'smtp-' . self::$used : 'server',
			'err' => mb_substr( preg_replace( '/[^\s@<>]+@[^\s@<>]+/', '[e-mail]', (string) $err ), 0, 200 ),
		) );
		update_option( self::LOG, array_slice( $log, 0, 40 ), false );
		self::$ctx  = null;
		self::$used = '';
	}

	public static function log_ok( $data ) {
		self::add( true, $data['subject'] ?? '' );
	}

	public static function log_fail( $error ) {
		$d = is_wp_error( $error ) ? (array) $error->get_error_data() : array();
		self::add( false, $d['subject'] ?? '', is_wp_error( $error ) ? $error->get_error_message() : '' );
	}

	private static function via_label( $via ) {
		switch ( (string) $via ) {
			case 'smtp-sales':
				return 'SMTP sales';
			case 'smtp-info':
				return 'SMTP info';
			case 'smtp':
				return 'SMTP';
		}
		return 'Webserver';
	}

	// ---------- beheer ----------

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
		$o           = self::opt();
		$o['on']     = empty( $_POST['on'] ) ? 0 : 1;
		$o['host']   = sanitize_text_field( wp_unslash( $_POST['host'] ?? '' ) );
		$o['port']   = max( 1, absint( $_POST['port'] ?? 587 ) );
		$sec         = sanitize_key( wp_unslash( $_POST['secure'] ?? 'tls' ) );
		$o['secure'] = in_array( $sec, array( 'tls', 'ssl', 'none' ), true ) ? $sec : 'tls';
		foreach ( array( 'sales', 'info' ) as $acc ) {
			$in = isset( $_POST['acc'][ $acc ] ) && is_array( $_POST['acc'][ $acc ] ) ? wp_unslash( $_POST['acc'][ $acc ] ) : array(); // phpcs:ignore
			$o['acc'][ $acc ]['user']      = sanitize_text_field( (string) ( $in['user'] ?? '' ) );
			$o['acc'][ $acc ]['from']      = sanitize_email( (string) ( $in['from'] ?? '' ) );
			$o['acc'][ $acc ]['from_name'] = sanitize_text_field( (string) ( $in['from_name'] ?? '' ) );
			$pw = (string) ( $in['pass'] ?? '' ); // wachtwoord niet aanpassen
			if ( '' !== $pw ) {
				$o['acc'][ $acc ]['pass'] = $pw;
			}
		}
		$route = isset( $_POST['route'] ) && is_array( $_POST['route'] ) ? wp_unslash( $_POST['route'] ) : array(); // phpcs:ignore
		$o['route'] = array();
		foreach ( self::kinds() as $k => $def ) {
			$v = sanitize_key( (string) ( $route[ $k ] ?? $def[1] ) );
			$o['route'][ $k ] = in_array( $v, array( 'sales', 'info' ), true ) ? $v : $def[1];
		}
		update_option( self::OPT, $o, false );
		$msg = 'Opgeslagen.';
		$acc = sanitize_key( wp_unslash( $_POST['test'] ?? '' ) );
		if ( in_array( $acc, array( 'sales', 'info' ), true ) ) {
			$label = 'sales' === $acc ? 'Sales' : 'Info';
			$to    = sanitize_email( wp_unslash( $_POST['test_to'][ $acc ] ?? '' ) ); // phpcs:ignore
			$to    = $to ? $to : wp_get_current_user()->user_email;
			if ( ! self::active( $o ) ) {
				$msg = 'Opgeslagen, maar de testmail lukte niet: zet "Gebruiken" aan en vul de SMTP-server in.';
			} elseif ( ! self::usable( $o, $acc ) ) {
				$msg = 'Opgeslagen, maar de testmail lukte niet: vul bij ' . $label . ' de gebruikersnaam in.';
			} else {
				$err = '';
				$cb  = function ( $e ) use ( &$err ) {
					$err = $e->get_error_message();
				};
				add_action( 'wp_mail_failed', $cb );
				self::$force = $acc;
				$ok          = wp_mail( $to, 'Testmail ' . $label . ' van ' . get_bloginfo( 'name' ), "Deze testmail is verstuurd via het account " . $label . " onder PromoFun → E-mail.\n\nKomt hij goed binnen (niet in de spam)? Dan werkt het." );
				self::$force = null;
				remove_action( 'wp_mail_failed', $cb );
				$msg = $ok ? 'Opgeslagen. Testmail via ' . $label . ' verstuurd; kijk ook even in de map Ongewenst.' : 'Opgeslagen, maar de testmail via ' . $label . ' lukte niet: ' . preg_replace( '/[^\s@<>]+@[^\s@<>]+/', '[e-mail]', $err );
			}
		}
		wp_safe_redirect( add_query_arg( array( 'page' => self::SLUG, 'mdo_msg' => rawurlencode( $msg ) ), admin_url( 'admin.php' ) ) );
		exit;
	}

	private static function account_rows( $o, $acc, $label, $const ) {
		$a   = $o['acc'][ $acc ];
		$has = self::has_pass( $o, $acc );
		$f   = 'acc[' . $acc . ']';
		?>
		<h2 style="margin-top:28px">Account <?php echo esc_html( $label ); ?></h2>
		<table class="form-table">
			<tr><th><label for="mdo-<?php echo esc_attr( $acc ); ?>-u">Gebruikersnaam</label></th><td><input id="mdo-<?php echo esc_attr( $acc ); ?>-u" name="<?php echo esc_attr( $f ); ?>[user]" class="regular-text" value="<?php echo esc_attr( $a['user'] ); ?>" autocomplete="off" placeholder="het volledige e-mailadres"></td></tr>
			<tr><th><label for="mdo-<?php echo esc_attr( $acc ); ?>-p">Wachtwoord</label></th><td>
				<?php if ( defined( $const ) ) : ?>
					<em>Staat in wp-config.php (<?php echo esc_html( $const ); ?>).</em>
				<?php else : ?>
					<input id="mdo-<?php echo esc_attr( $acc ); ?>-p" name="<?php echo esc_attr( $f ); ?>[pass]" type="password" class="regular-text" value="" autocomplete="new-password" placeholder="<?php echo $has ? '•••••••• (opgeslagen, leeg laten om te houden)' : ''; ?>">
					<p class="description">Veiliger: zet het in wp-config.php met <code>define( '<?php echo esc_html( $const ); ?>', '…' );</code> Dan staat het niet in de database.</p>
				<?php endif; ?>
			</td></tr>
			<tr><th><label for="mdo-<?php echo esc_attr( $acc ); ?>-fn">Afzender</label></th><td>
				<input id="mdo-<?php echo esc_attr( $acc ); ?>-fn" name="<?php echo esc_attr( $f ); ?>[from_name]" class="regular-text" value="<?php echo esc_attr( $a['from_name'] ); ?>" placeholder="PromoFun"><br>
				<input id="mdo-<?php echo esc_attr( $acc ); ?>-f" name="<?php echo esc_attr( $f ); ?>[from]" class="regular-text" value="<?php echo esc_attr( $a['from'] ); ?>" placeholder="leeg = de gebruikersnaam" style="margin-top:6px">
				<p class="description">Gebruik hetzelfde adres als de gebruikersnaam (of een alias daarvan), anders weigert de mailserver het vaak. Antwoorden gaan ook naar dit adres.</p>
			</td></tr>
			<tr><th><label for="mdo-<?php echo esc_attr( $acc ); ?>-t">Testmail naar</label></th><td>
				<input id="mdo-<?php echo esc_attr( $acc ); ?>-t" name="test_to[<?php echo esc_attr( $acc ); ?>]" class="regular-text" value="" placeholder="leeg = jouw eigen adres">
				<button class="button" name="test" value="<?php echo esc_attr( $acc ); ?>">Opslaan en testmail via <?php echo esc_html( $label ); ?></button>
			</td></tr>
		</table>
		<?php
	}

	public static function page() {
		$o   = self::opt();
		$msg = isset( $_GET['mdo_msg'] ) ? sanitize_text_field( wp_unslash( $_GET['mdo_msg'] ) ) : '';
		$log = get_option( self::LOG, array() );
		$err = $msg && false !== strpos( $msg, 'lukte niet' );
		?>
		<div class="wrap">
			<h1>PromoFun – E-mail</h1>
			<?php if ( $msg ) : ?><div class="notice notice-<?php echo $err ? 'error' : 'success'; ?>"><p><?php echo esc_html( $msg ); ?></p></div><?php endif; ?>
			<p style="max-width:820px">Alle mail van de site gaat via de mailserver van PromoFun, met twee accounts: <strong>Sales</strong> voor bestellingen en offertes, <strong>Info</strong> voor de rest. Onderaan kies je per soort mail welk account hij gebruikt. Is een account niet ingevuld, dan gaat de mail via het andere. Zonder deze instelling verstuurt de webserver zelf de mail; die komt vaak in de spam of helemaal niet aan.</p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'mdo_smtp' ); ?>
				<input type="hidden" name="action" value="mdo_smtp">
				<h2>Mailserver (voor beide accounts)</h2>
				<table class="form-table">
					<tr><th>Gebruiken</th><td><label><input type="checkbox" name="on" value="1" <?php checked( $o['on'] ); ?>> Alle mail via deze SMTP-server versturen</label></td></tr>
					<tr><th><label for="mdo-h">SMTP-server</label></th><td><input id="mdo-h" name="host" class="regular-text" value="<?php echo esc_attr( $o['host'] ); ?>" placeholder="bijv. mail.promofun.nl"></td></tr>
					<tr><th><label for="mdo-p">Poort en beveiliging</label></th><td>
						<input id="mdo-p" name="port" type="number" class="small-text" value="<?php echo esc_attr( $o['port'] ); ?>">
						<select name="secure">
							<option value="tls" <?php selected( $o['secure'], 'tls' ); ?>>STARTTLS (meestal poort 587)</option>
							<option value="ssl" <?php selected( $o['secure'], 'ssl' ); ?>>SSL/TLS (meestal poort 465)</option>
							<option value="none" <?php selected( $o['secure'], 'none' ); ?>>Geen</option>
						</select></td></tr>
				</table>

				<?php self::account_rows( $o, 'sales', 'Sales', 'MDO_SMTP_PASS' ); ?>
				<?php self::account_rows( $o, 'info', 'Info', 'MDO_SMTP_PASS_INFO' ); ?>

				<h2 style="margin-top:28px">Welke mail via welk account</h2>
				<table class="widefat striped" style="max-width:760px">
					<thead><tr><th>Soort mail</th><th style="width:160px">Account</th></tr></thead>
					<tbody>
					<?php foreach ( self::kinds() as $k => $def ) : $cur = self::route( $o, $k ); ?>
						<tr>
							<td><?php echo esc_html( $def[0] ); ?></td>
							<td><select name="route[<?php echo esc_attr( $k ); ?>]">
								<option value="sales" <?php selected( $cur, 'sales' ); ?>>Sales</option>
								<option value="info" <?php selected( $cur, 'info' ); ?>>Info</option>
							</select></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
				<p style="margin-top:16px"><button class="button button-primary" name="save" value="1">Opslaan</button></p>
			</form>

			<h2>Mail lezen</h2>
			<p style="max-width:820px">Webmail: <a href="<?php echo esc_url( self::webmail_url() ); ?>" target="_blank" rel="noopener"><?php echo esc_html( self::webmail_url() ); ?></a> (inloggen met je volledige e-mailadres en het wachtwoord van de mailbox; staat ook bovenin de beheerbalk).<br>
			Op iPad of iPhone: Instellingen → Apps → Mail → Mailaccounts → Nieuwe account → Andere → E-mailaccount. Kies IMAP, en gebruik voor inkomend én uitgaand <code>mail.promofun.nl</code> met je volledige e-mailadres als gebruikersnaam.</p>

			<h2>Laatst verstuurde mails</h2>
			<p class="description">Zonder adressen, namen of inhoud: alleen het soort mail, het account en of het versturen lukte. "Gelukt" betekent dat de mailserver hem heeft aangenomen; niet dat hij niet in de spam belandde.</p>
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
							<td><?php echo esc_html( self::via_label( $l['via'] ?? '' ) ); ?></td>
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
