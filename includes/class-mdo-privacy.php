<?php
/**
 * Privacyverklaring [promofun_privacy]: Nederlandse tekst in de stijl van de site,
 * te beheren via PromoFun → Privacy. Gegevens (bedrijf, adres, KvK, e-mail, telefoon,
 * betaalmethoden) vult de site zelf in.
 */
defined( 'ABSPATH' ) || exit;

class MDO_Privacy {
	const SLUG = 'mdo-privacy';

	public static function init() {
		add_shortcode( 'promofun_privacy', array( __CLASS__, 'render' ) );
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 61 );
		add_action( 'admin_post_mdo_privacy', array( __CLASS__, 'save' ) );
	}

	public static function default_text() {
		return '{bedrijf} verkoopt promotieartikelen met je eigen logo via {website}. In deze privacyverklaring lees je welke persoonsgegevens we daarvoor gebruiken, waarom, hoe lang we ze bewaren en welke rechten je hebt.

# Wie zijn wij
{gegevens}

# Welke gegevens we gebruiken
- Bij een bestelling: je naam, bedrijfsnaam, factuur- en afleveradres, e-mailadres, telefoonnummer, wat je bestelt en of de betaling gelukt is.
- Je ontwerp: het logo of de afbeelding die je uploadt, en de keuzes die je maakt (positie, techniek, kleur, aantal).
- Bij een offerteaanvraag: dezelfde gegevens als bij een bestelling, plus je opmerking.
- Bij het contactformulier: je naam, bedrijfsnaam, e-mailadres, telefoonnummer en je bericht.
- Als je een account aanmaakt: je inloggegevens en je eerdere bestellingen.

# Waarom we die gegevens gebruiken
- Om je bestelling of offerte uit te voeren: je logo drukken, de artikelen leveren en je op de hoogte houden. Dit is nodig voor de overeenkomst met jou.
- Om je vraag te beantwoorden als je contact met ons opneemt.
- Om te voldoen aan de wet, zoals de fiscale bewaarplicht voor facturen.

# Met wie we gegevens delen
We verkopen je gegevens nooit. We delen ze alleen als dat nodig is voor je bestelling:
- De leverancier die de artikelen bedrukt: zij krijgen je ontwerp, de bestelde artikelen en het afleveradres.
- De vervoerder die je pakket bezorgt: naam en afleveradres.
- De betaaldienst die je betaling verwerkt ({betaalmethoden}).
- Onze hostingpartij, waar de website en de gegevens op staan.
Met partijen die gegevens voor ons verwerken maken we afspraken over de beveiliging en het gebruik ervan.

# Hoe lang we gegevens bewaren
- Bestellingen en facturen: 7 jaar, omdat de wet dat verplicht.
- Offerteaanvragen en berichten via het contactformulier: zolang nodig om je verder te helpen.
- Geüploade logo\'s: we bewaren ze bij je bestelling of offerte, zodat we kunnen drukken en een nabestelling makkelijk is. Wil je dat we ze verwijderen? Laat het ons weten.

# Cookies en statistieken
We gebruiken cookies die nodig zijn om de webwinkel te laten werken, zoals je winkelwagen. Voor bezoekersstatistieken gebruiken we Koko Analytics. Die statistieken blijven op onze eigen server en worden niet met andere partijen gedeeld.

# Beveiliging
De website gebruikt een beveiligde verbinding (https). Alleen wie de gegevens nodig heeft voor zijn werk, kan erbij.

# Jouw rechten
Je mag je gegevens inzien, laten aanpassen of laten verwijderen. Je mag ook bezwaar maken tegen het gebruik, het gebruik laten beperken of je gegevens opvragen om mee te nemen. Stuur je verzoek naar {email}. We reageren binnen een maand. Gegevens die we volgens de wet moeten bewaren, zoals facturen, kunnen we pas na die termijn verwijderen.

# Klacht
Ben je niet tevreden over hoe we met je gegevens omgaan? Laat het ons eerst weten, dan zoeken we samen een oplossing. Je mag ook een klacht indienen bij de Autoriteit Persoonsgegevens (autoriteitpersoonsgegevens.nl).

# Wijzigingen
We kunnen deze privacyverklaring aanpassen. De nieuwste versie staat altijd op deze pagina.';
	}

	private static function opt() {
		$o = get_option( 'mdo_privacy', array() );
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
		$company = trim( (string) $o['company'] ) ? trim( (string) $o['company'] ) : get_bloginfo( 'name' );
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
		<div class="mdo-pg mdo-pv">
			<section class="mdo-pg-hero mdo-pg-hero-sm">
				<span class="mdo-pg-kicker">Privacy</span>
				<h2>Privacyverklaring</h2>
				<?php if ( $o['updated'] ) : ?><p class="mdo-pv-date">Laatst bijgewerkt: <?php echo esc_html( date_i18n( 'j F Y', strtotime( $o['updated'] ) ) ); ?></p><?php endif; ?>
			</section>
			<article class="mdo-pg-card mdo-pg-text"><?php echo $html; // phpcs:ignore -- ge-escaped in rich() en tokens() ?></article>
		</div>
		<?php
		return ob_get_clean();
	}

	// ---------- Beheer: PromoFun → Privacy ----------

	public static function menu() {
		add_submenu_page( MDO_Dashboard::SLUG, 'Privacyverklaring', 'Privacy', 'manage_woocommerce', self::SLUG, array( __CLASS__, 'page' ) );
	}

	private static function privacy_page() {
		$id = (int) get_option( 'wp_page_for_privacy_policy' );
		return ( $id && get_post( $id ) && 'trash' !== get_post_status( $id ) ) ? $id : 0;
	}

	public static function save() {
		if ( ! current_user_can( 'manage_woocommerce' ) || ! check_admin_referer( 'mdo_privacy' ) ) {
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
		update_option( 'mdo_privacy', $o, false );

		if ( ! empty( $_POST['place'] ) ) {
			$id = self::privacy_page();
			if ( ! $id ) {
				$id = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Privacyverklaring', 'post_name' => 'privacy' ) );
				if ( $id && ! is_wp_error( $id ) ) {
					update_option( 'wp_page_for_privacy_policy', (int) $id );
				}
			}
			if ( $id && ! is_wp_error( $id ) ) {
				wp_update_post( array(
					'ID'           => $id,
					'post_title'   => 'Privacyverklaring',
					'post_status'  => 'publish',
					'post_content' => "<!-- wp:shortcode -->\n[promofun_privacy]\n<!-- /wp:shortcode -->",
				) );
				$msg = 'Opgeslagen en op de privacypagina gezet.';
			}
		}
		wp_safe_redirect( add_query_arg( array( 'page' => self::SLUG, 'mdo_msg' => rawurlencode( $msg ) ), admin_url( 'admin.php' ) ) );
		exit;
	}

	public static function page() {
		$o    = self::opt();
		$msg  = isset( $_GET['mdo_msg'] ) ? sanitize_text_field( wp_unslash( $_GET['mdo_msg'] ) ) : '';
		$pid  = self::privacy_page();
		$uses = $pid && has_shortcode( (string) get_post_field( 'post_content', $pid ), 'promofun_privacy' );
		?>
		<div class="wrap">
			<h1>PromoFun – Privacyverklaring</h1>
			<?php if ( $msg ) : ?><div class="notice notice-success"><p><?php echo esc_html( $msg ); ?></p></div><?php endif; ?>
			<p style="max-width:820px">
				<?php if ( $uses ) : ?>
					De privacypagina <a href="<?php echo esc_url( get_permalink( $pid ) ); ?>" target="_blank"><?php echo esc_html( get_the_title( $pid ) ); ?></a> toont deze tekst.
				<?php elseif ( $pid ) : ?>
					Je privacypagina <a href="<?php echo esc_url( get_permalink( $pid ) ); ?>" target="_blank"><?php echo esc_html( get_the_title( $pid ) ); ?></a> toont deze tekst nog <strong>niet</strong>. Klik op <em>Opslaan en op privacypagina zetten</em>; de oude inhoud van die pagina wordt dan vervangen.
				<?php else : ?>
					Er is nog geen privacypagina ingesteld. <em>Opslaan en op privacypagina zetten</em> maakt de pagina Privacyverklaring aan.
				<?php endif; ?>
				De footer linkt vanzelf naar de privacypagina.
			</p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'mdo_privacy' ); ?>
				<input type="hidden" name="action" value="mdo_privacy">
				<table class="form-table">
					<tr><th><label for="mdo-pv-company">Officiële bedrijfsnaam</label></th><td>
						<input id="mdo-pv-company" type="text" name="company" value="<?php echo esc_attr( $o['company'] ); ?>" class="regular-text" placeholder="<?php echo esc_attr( get_bloginfo( 'name' ) ); ?>">
						<p class="description">Zoals ingeschreven bij de KvK, bijv. met de rechtsvorm. Leeg = de naam van de site. Adres, KvK, e-mail en telefoon komen uit PromoFun → Instellingen → Footer.</p>
					</td></tr>
					<tr><th><label for="mdo-pv-text">Tekst</label></th><td>
						<textarea id="mdo-pv-text" name="text" rows="30" class="large-text code"><?php echo esc_textarea( $o['text'] ); ?></textarea>
						<p class="description"><code># Kop</code> = nieuw kopje, <code>- tekst</code> = opsommingsteken, lege regel = nieuwe alinea. De site vult zelf in: <code>{bedrijf}</code>, <code>{website}</code>, <code>{gegevens}</code> (naam, adres, KvK, e-mail, telefoon), <code>{email}</code>, <code>{telefoon}</code> en <code>{betaalmethoden}</code> (de betaalmethoden die aan staan in WooCommerce).</p>
						<p class="description"><strong>Controleer voor je publiceert</strong> of alles klopt met hoe jullie werken, vooral: wie de artikelen bedrukt en verstuurt, de bewaartermijn van logo's en offertes, en of Koko Analytics cookies gebruikt (staat in de instellingen van Koko Analytics).</p>
					</td></tr>
				</table>
				<p>
					<button class="button button-primary" name="place" value="1">Opslaan en op privacypagina zetten</button>
					<button class="button">Alleen opslaan</button>
					<button class="button-link" name="reset" value="1" onclick="return confirm('Standaardtekst terugzetten? Je eigen aanpassingen gaan verloren.');" style="margin-left:12px">Standaardtekst terugzetten</button>
				</p>
			</form>
		</div>
		<?php
	}
}
