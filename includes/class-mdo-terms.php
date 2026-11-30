<?php
/**
 * Algemene voorwaarden [promofun_voorwaarden] (consumenten en bedrijven),
 * te beheren via PromoFun → Voorwaarden. Gegevens (bedrijf, adres, KvK, e-mail, telefoon,
 * betaalmethoden) vult de site zelf in.
 */
defined( 'ABSPATH' ) || exit;

class MDO_Terms {
	const SLUG = 'mdo-voorwaarden';

	public static function init() {
		add_shortcode( 'promofun_voorwaarden', array( __CLASS__, 'render' ) );
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 62 );
		add_action( 'admin_post_mdo_voorwaarden', array( __CLASS__, 'save' ) );
	}

	public static function default_text() {
		return (string) file_get_contents( __DIR__ . '/voorwaarden-standaard.txt' );
	}

	private static function opt() {
		$o = get_option( 'mdo_voorwaarden', array() );
		return wp_parse_args( is_array( $o ) ? $o : array(), array(
			'company' => '',
			'text'    => self::default_text(),
			'updated' => '',
		) );
	}

	/** Woorden die de site zelf invult; waarden al ge-escaped (HTML). */
	private static function tokens() {
		$s       = MDO_Settings::all();
		$o       = self::opt();
		$pv      = get_option( 'mdo_privacy', array() );
		$company = trim( (string) $o['company'] ) ? trim( (string) $o['company'] ) : ( ! empty( $pv['company'] ) ? trim( (string) $pv['company'] ) : get_bloginfo( 'name' ) );
		$email   = sanitize_email( (string) $s['footer_email'] );
		$phone   = trim( (string) $s['footer_phone'] );
		$pays    = array();
		if ( function_exists( 'WC' ) && WC()->payment_gateways() ) {
			foreach ( WC()->payment_gateways()->get_available_payment_gateways() as $g ) {
				$pays[] = wp_strip_all_tags( $g->get_title() );
			}
		}
		$lines = array( '<strong>' . esc_html( $company ) . '</strong>' );
		if ( trim( (string) $s['footer_address'] ) ) {
			$lines[] = nl2br( esc_html( trim( $s['footer_address'] ) ) );
		}
		if ( $s['footer_kvk'] ) {
			$lines[] = 'KvK ' . esc_html( $s['footer_kvk'] );
		}
		if ( $email ) {
			$lines[] = 'E-mail: <a href="mailto:' . esc_attr( $email ) . '">' . esc_html( $email ) . '</a>';
		}
		if ( $phone ) {
			$lines[] = 'Telefoon: <a href="tel:' . esc_attr( preg_replace( '/[^0-9+]/', '', $phone ) ) . '">' . esc_html( $phone ) . '</a>';
		}
		$host = wp_parse_url( home_url(), PHP_URL_HOST );
		return array(
			'{bedrijf}'        => esc_html( $company ),
			'{website}'        => esc_html( preg_replace( '/^www\./', '', (string) $host ) ),
			'{gegevens}'       => implode( '<br>', $lines ),
			'{email}'          => $email ? '<a href="mailto:' . esc_attr( $email ) . '">' . esc_html( $email ) . '</a>' : 'ons e-mailadres',
			'{telefoon}'       => $phone ? esc_html( $phone ) : '',
			'{privacy}'        => get_privacy_policy_url() ? '<a href="' . esc_url( get_privacy_policy_url() ) . '">privacyverklaring</a>' : 'privacyverklaring',
			'{betaalmethoden}' => $pays ? esc_html( implode( ', ', array_unique( $pays ) ) ) : 'de betaalmethode die je kiest',
		);
	}

	/** Tekst → HTML: "# Kop", "- punt", lege regel = nieuwe alinea. */
	private static function rich( $text ) {
		$out  = '';
		$list = false;
		$para = array();
		$flush = function () use ( &$out, &$para ) {
			if ( $para ) {
				$out .= '<p>' . implode( '<br>', $para ) . '</p>';
				$para = array();
			}
		};
		foreach ( preg_split( "/\r?\n/", (string) $text ) as $line ) {
			$t = trim( $line );
			$is_li = ( 0 === strpos( $t, '- ' ) );
			if ( $list && ! $is_li ) {
				$out .= '</ul>';
				$list = false;
			}
			if ( '' === $t ) {
				$flush();
			} elseif ( 0 === strpos( $t, '# ' ) ) {
				$flush();
				$out .= '<h3>' . esc_html( substr( $t, 2 ) ) . '</h3>';
			} elseif ( $is_li ) {
				$flush();
				if ( ! $list ) {
					$out .= '<ul>';
					$list = true;
				}
				$out .= '<li>' . esc_html( substr( $t, 2 ) ) . '</li>';
			} else {
				$para[] = esc_html( $t );
			}
		}
		$flush();
		if ( $list ) {
			$out .= '</ul>';
		}
		return $out;
	}

	public static function render() {
		$o    = self::opt();
		$html = strtr( self::rich( $o['text'] ), self::tokens() );
		ob_start();
		?>
		<div class="mdo-pg mdo-pv mdo-av">
			<section class="mdo-pg-hero mdo-pg-hero-sm">
				<span class="mdo-pg-kicker">Voorwaarden</span>
				<h2>Algemene voorwaarden</h2>
				<?php if ( $o['updated'] ) : ?><p class="mdo-pv-date">Laatst bijgewerkt: <?php echo esc_html( date_i18n( 'j F Y', strtotime( $o['updated'] ) ) ); ?></p><?php endif; ?>
			</section>
			<article class="mdo-pg-card mdo-pg-text"><?php echo $html; // phpcs:ignore -- ge-escaped in rich() en tokens() ?></article>
		</div>
		<?php
		return ob_get_clean();
	}

	// ---------- Beheer: PromoFun → Voorwaarden ----------

	public static function menu() {
		add_submenu_page( MDO_Dashboard::SLUG, 'Algemene voorwaarden', 'Voorwaarden', 'manage_woocommerce', self::SLUG, array( __CLASS__, 'page' ) );
	}

	private static function terms_page() {
		$id = (int) get_option( 'woocommerce_terms_page_id' );
		return ( $id && get_post( $id ) && 'trash' !== get_post_status( $id ) ) ? $id : 0;
	}

	public static function save() {
		if ( ! current_user_can( 'manage_woocommerce' ) || ! check_admin_referer( 'mdo_voorwaarden' ) ) {
			wp_die( 'Geen toegang.' );
		}
		$o   = self::opt();
		$msg = 'Opgeslagen.';
		if ( ! empty( $_POST['reset'] ) ) {
			$o['text'] = self::default_text();
			$msg       = 'De standaardtekst is teruggezet.';
		} else {
			$o['company'] = sanitize_text_field( wp_unslash( $_POST['company'] ?? '' ) );
			$o['text']    = sanitize_textarea_field( wp_unslash( $_POST['text'] ?? '' ) );
		}
		$o['updated'] = current_time( 'Y-m-d' );
		update_option( 'mdo_voorwaarden', $o, false );

		if ( ! empty( $_POST['place'] ) ) {
			$id = self::terms_page();
			if ( ! $id ) {
				$id = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Algemene voorwaarden', 'post_name' => 'algemene-voorwaarden' ) );
				if ( $id && ! is_wp_error( $id ) ) {
					update_option( 'woocommerce_terms_page_id', (int) $id );
				}
			}
			if ( $id && ! is_wp_error( $id ) ) {
				wp_update_post( array(
					'ID'           => $id,
					'post_title'   => 'Algemene voorwaarden',
					'post_status'  => 'publish',
					'post_content' => "<!-- wp:shortcode -->\n[promofun_voorwaarden]\n<!-- /wp:shortcode -->",
				) );
				$msg = 'Opgeslagen en op de voorwaardenpagina gezet.';
			}
		}
		wp_safe_redirect( add_query_arg( array( 'page' => self::SLUG, 'mdo_msg' => rawurlencode( $msg ) ), admin_url( 'admin.php' ) ) );
		exit;
	}

	public static function page() {
		$o    = self::opt();
		$msg  = isset( $_GET['mdo_msg'] ) ? sanitize_text_field( wp_unslash( $_GET['mdo_msg'] ) ) : '';
		$pid  = self::terms_page();
		$uses = $pid && has_shortcode( (string) get_post_field( 'post_content', $pid ), 'promofun_voorwaarden' );
		?>
		<div class="wrap">
			<h1>PromoFun – Algemene voorwaarden</h1>
			<?php if ( $msg ) : ?><div class="notice notice-success"><p><?php echo esc_html( $msg ); ?></p></div><?php endif; ?>
			<p style="max-width:820px">
				<?php if ( $uses ) : ?>
					De voorwaardenpagina <a href="<?php echo esc_url( get_permalink( $pid ) ); ?>" target="_blank"><?php echo esc_html( get_the_title( $pid ) ); ?></a> toont deze tekst.
				<?php elseif ( $pid ) : ?>
					Je voorwaardenpagina <a href="<?php echo esc_url( get_permalink( $pid ) ); ?>" target="_blank"><?php echo esc_html( get_the_title( $pid ) ); ?></a> toont deze tekst nog <strong>niet</strong>. Klik op <em>Opslaan en op voorwaardenpagina zetten</em>; de oude inhoud van die pagina wordt dan vervangen.
				<?php else : ?>
					Er is nog geen voorwaardenpagina ingesteld. <em>Opslaan en op voorwaardenpagina zetten</em> maakt de pagina Algemene voorwaarden aan en stelt hem in bij WooCommerce.
				<?php endif; ?>
				De footer en het vinkje bij afrekenen linken vanzelf naar deze pagina.
			</p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'mdo_voorwaarden' ); ?>
				<input type="hidden" name="action" value="mdo_voorwaarden">
				<table class="form-table">
					<tr><th><label for="mdo-pv-company">Officiële bedrijfsnaam</label></th><td>
						<input id="mdo-pv-company" type="text" name="company" value="<?php echo esc_attr( $o['company'] ); ?>" class="regular-text" placeholder="<?php echo esc_attr( get_bloginfo( 'name' ) ); ?>">
						<p class="description">Zoals ingeschreven bij de KvK, bijv. met de rechtsvorm. Leeg = de naam die bij PromoFun → Privacy staat, anders de naam van de site. Adres, KvK, e-mail en telefoon komen uit PromoFun → Instellingen → Footer.</p>
					</td></tr>
					<tr><th><label for="mdo-pv-text">Tekst</label></th><td>
						<textarea id="mdo-pv-text" name="text" rows="30" class="large-text code"><?php echo esc_textarea( $o['text'] ); ?></textarea>
						<p class="description"><code># Kop</code> = nieuw kopje, <code>- tekst</code> = opsommingsteken, lege regel = nieuwe alinea. De site vult zelf in: <code>{bedrijf}</code>, <code>{website}</code>, <code>{gegevens}</code> (naam, adres, KvK, e-mail, telefoon), <code>{email}</code>, <code>{telefoon}</code> en <code>{betaalmethoden}</code> (de betaalmethoden die aan staan in WooCommerce).</p>
						<p class="description"><strong>Laat dit concept nalezen</strong> voor je het publiceert, bijv. door een jurist. Controleer vooral de termijnen, de aansprakelijkheid en de retourregels.</p>
					</td></tr>
				</table>
				<p>
					<button class="button button-primary" name="place" value="1">Opslaan en op voorwaardenpagina zetten</button>
					<button class="button">Alleen opslaan</button>
					<button class="button-link" name="reset" value="1" onclick="return confirm('Standaardtekst terugzetten? Je eigen aanpassingen gaan verloren.');" style="margin-left:12px">Standaardtekst terugzetten</button>
				</p>
			</form>
		</div>
		<?php
	}
}
