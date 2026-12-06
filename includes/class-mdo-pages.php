<?php
/**
 * Pagina's "Over ons" [promofun_over] en "Contact" [promofun_contact] in de stijl van de site,
 * met een eigen contactformulier (bericht gaat per mail naar de winkel).
 */
defined( 'ABSPATH' ) || exit;

class MDO_Pages {

	public static function init() {
		add_shortcode( 'promofun_over', array( __CLASS__, 'over' ) );
		add_shortcode( 'promofun_contact', array( __CLASS__, 'contact' ) );
		add_shortcode( 'promofun_faq', array( __CLASS__, 'faq' ) );
		add_shortcode( 'promofun_retour', array( __CLASS__, 'retour' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'wp_ajax_mdo_contact', array( __CLASS__, 'send' ) );
		add_action( 'wp_ajax_nopriv_mdo_contact', array( __CLASS__, 'send' ) );
	}

	public static function assets() {
		$post = get_post();
		if ( ! is_singular() || ! $post || ( ! has_shortcode( $post->post_content, 'promofun_over' ) && ! has_shortcode( $post->post_content, 'promofun_contact' ) && ! has_shortcode( $post->post_content, 'promofun_faq' ) && ! has_shortcode( $post->post_content, 'promofun_retour' ) && ! has_shortcode( $post->post_content, 'promofun_privacy' ) && ! has_shortcode( $post->post_content, 'promofun_voorwaarden' ) ) ) {
			return;
		}
		wp_enqueue_style( 'mdo-pages', MDO_URL . 'assets/pages.css', array(), MDO_VERSION );
		if ( has_shortcode( $post->post_content, 'promofun_faq' ) ) {
			wp_enqueue_script( 'mdo-faq', MDO_URL . 'assets/faq.js', array(), MDO_VERSION, true );
		}
		if ( has_shortcode( $post->post_content, 'promofun_contact' ) || has_shortcode( $post->post_content, 'promofun_faq' ) ) {
			wp_enqueue_script( 'mdo-pages', MDO_URL . 'assets/pages.js', array(), MDO_VERSION, true );
			wp_localize_script( 'mdo-pages', 'MDO_CONTACT', array(
				'ajax'  => admin_url( 'admin-ajax.php' ),
				'nonce' => wp_create_nonce( 'mdo_contact' ),
			) );
		}
	}

	private static function paras( $text ) {
		$out = '';
		foreach ( preg_split( "/\n\s*\n/", trim( (string) $text ) ) as $p ) {
			if ( '' !== trim( $p ) ) {
				$out .= '<p>' . nl2br( esc_html( trim( $p ) ) ) . '</p>';
			}
		}
		return $out;
	}

	private static function initials( $name ) {
		$parts = preg_split( '/\s+/', trim( $name ) );
		$i     = mb_substr( $parts[0], 0, 1 );
		if ( count( $parts ) > 1 ) {
			$i .= mb_substr( end( $parts ), 0, 1 );
		}
		return mb_strtoupper( $i );
	}

	// ---------- Over ons ----------

	public static function over() {
		$s    = MDO_Settings::all();
		$shop = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) : home_url( '/' );
		$cpage = self::find_page( 'promofun_contact' );
		$team = array();
		foreach ( preg_split( "/\r?\n/", (string) $s['over_team'] ) as $l ) {
			$bits = array_map( 'trim', explode( '|', $l, 2 ) );
			if ( '' !== $bits[0] ) {
				$team[] = array( $bits[0], $bits[1] ?? '' );
			}
		}
		ob_start();
		?>
		<div class="mdo-pg mdo-over">
			<section class="mdo-pg-hero">
				<span class="mdo-pg-kicker">Over ons</span>
				<h2><?php echo esc_html( $s['over_title'] ); ?></h2>
				<div class="mdo-pg-lead"><?php echo self::paras( $s['over_intro'] ); // phpcs:ignore ?></div>
			</section>

			<section class="mdo-pg-grid">
				<?php if ( trim( $s['over_story'] ) ) : ?>
				<article class="mdo-pg-card mdo-pg-story">
					<span class="mdo-pg-kicker">Onze geschiedenis</span>
					<h3><?php echo esc_html( $s['over_story_title'] ); ?></h3>
					<?php echo self::paras( $s['over_story'] ); // phpcs:ignore ?>
				</article>
				<?php endif; ?>
				<div class="mdo-pg-stack">
					<?php if ( trim( $s['over_mission'] ) ) : ?>
					<article class="mdo-pg-card mdo-pg-tint1"><h3>Onze missie</h3><?php echo self::paras( $s['over_mission'] ); // phpcs:ignore ?></article>
					<?php endif; ?>
					<?php if ( trim( $s['over_values'] ) ) : ?>
					<article class="mdo-pg-card mdo-pg-tint2"><h3>Onze waarden</h3><?php echo self::paras( $s['over_values'] ); // phpcs:ignore ?></article>
					<?php endif; ?>
				</div>
			</section>

			<?php if ( $team ) : ?>
			<section class="mdo-pg-team">
				<span class="mdo-pg-kicker">Ons team</span>
				<h2>De mensen achter PromoFun</h2>
				<div class="mdo-pg-people">
					<?php foreach ( $team as $i => $m ) : ?>
					<div class="mdo-pg-person">
						<span class="mdo-pg-avatar mdo-pg-av<?php echo (int) ( $i % 3 ); ?>" aria-hidden="true"><?php echo esc_html( self::initials( $m[0] ) ); ?></span>
						<strong><?php echo esc_html( $m[0] ); ?></strong>
						<?php if ( $m[1] ) : ?><span><?php echo esc_html( $m[1] ); ?></span><?php endif; ?>
					</div>
					<?php endforeach; ?>
				</div>
			</section>
			<?php endif; ?>

			<section class="mdo-pg-cta">
				<h2>Klaar om je merk te laten stralen?</h2>
				<p>Kies een product, upload je logo en zie direct de prijs. Liever eerst advies of een offerte op maat? Neem gerust contact op.</p>
				<div class="mdo-pg-btns">
					<a class="mdo-pg-btn mdo-pg-btn-main" href="<?php echo esc_url( $shop ); ?>">Bekijk de producten</a>
					<?php if ( $cpage ) : ?><a class="mdo-pg-btn" href="<?php echo esc_url( get_permalink( $cpage ) ); ?>">Neem contact op</a><?php endif; ?>
				</div>
			</section>
		</div>
		<?php
		return ob_get_clean();
	}

	/** Pagina met een bepaalde shortcode (voor knoppen tussen de pagina's). */
	private static function find_page( $code ) {
		$ids = get_posts( array( 'post_type' => 'page', 'post_status' => 'publish', 's' => '[' . $code, 'fields' => 'ids', 'numberposts' => 1 ) );
		return $ids ? (int) $ids[0] : 0;
	}

	// ---------- Veelgestelde vragen ----------

	/** Woorden die de site zelf invult. */
	private static function faq_tokens() {
		$s    = MDO_Settings::all();
		$ship = class_exists( 'MDO_Shipping' ) ? MDO_Shipping::get() : array( 'cost' => '', 'free_from' => '' );
		$cost = (float) $ship['cost'];
		$vk   = $cost > 0 ? 'We rekenen ' . wp_strip_all_tags( wc_price( $cost ) ) . ' verzendkosten per bestelling' : 'Verzenden is gratis';
		if ( $cost > 0 && '' !== (string) $ship['free_from'] ) {
			$vk .= '; vanaf ' . wp_strip_all_tags( wc_price( (float) $ship['free_from'] ) ) . ' verzenden we gratis';
		}
		$vk .= '. Je ziet het bedrag ook in de winkelwagen.';
		$pay = array();
		if ( function_exists( 'WC' ) && WC()->payment_gateways() ) {
			foreach ( WC()->payment_gateways()->get_available_payment_gateways() as $g ) {
				$pay[] = wp_strip_all_tags( $g->get_title() );
			}
		}
		$pay = array_values( array_unique( array_filter( $pay ) ) );
		if ( $pay ) {
			$last = array_pop( $pay );
			$pm   = 'Je kunt betalen met ' . ( $pay ? implode( ', ', $pay ) . ' of ' : '' ) . $last . '. Bij een offerte betaal je via de betaallink in de mail.';
		} else {
			$pm = 'Je ziet de betaalmogelijkheden bij het afrekenen.';
		}
		return array(
			'{verzendkosten}'  => $vk,
			'{betaalmethoden}' => $pm,
			'{hoeveelheid}'    => trim( (string) $s['qty_note'] ) ? trim( $s['qty_note'] ) : 'Ja, je krijgt het aantal dat je bestelt.',
			'{email}'          => (string) $s['footer_email'],
			'{telefoon}'       => (string) $s['footer_phone'],
		);
	}

	/** "# Onderwerp", "V: vraag", "A: antwoord" → onderwerpen met vragen. */
	private static function faq_parse( $text ) {
		$tok    = self::faq_tokens();
		$groups = array();
		$g      = -1;
		$q      = null;
		foreach ( preg_split( "/\r?\n/", (string) $text ) as $line ) {
			$line = trim( $line );
			if ( '' === $line ) {
				continue;
			}
			if ( '#' === $line[0] ) {
				$groups[] = array( 'title' => trim( ltrim( $line, '#' ) ), 'items' => array() );
				$g        = count( $groups ) - 1;
				continue;
			}
			if ( $g < 0 ) {
				$groups[] = array( 'title' => 'Algemeen', 'items' => array() );
				$g        = 0;
			}
			if ( preg_match( '/^V:\s*(.+)$/iu', $line, $m ) ) {
				$groups[ $g ]['items'][] = array( 'q' => $m[1], 'a' => '' );
				$q                       = count( $groups[ $g ]['items'] ) - 1;
			} elseif ( null !== $q && isset( $groups[ $g ]['items'][ $q ] ) ) {
				$a = preg_replace( '/^A:\s*/iu', '', $line );
				$groups[ $g ]['items'][ $q ]['a'] .= ( $groups[ $g ]['items'][ $q ]['a'] ? "\n" : '' ) . strtr( $a, $tok );
			}
		}
		return array_values( array_filter( $groups, function ( $x ) {
			return ! empty( $x['items'] );
		} ) );
	}

	public static function faq() {
		$groups = self::faq_parse( MDO_Settings::get( 'faq_text' ) );
		$cpage  = self::find_page( 'promofun_contact' );
		$ld     = array();
		ob_start();
		?>
		<div class="mdo-pg mdo-faq" data-mdo-faq>
			<section class="mdo-pg-hero mdo-pg-hero-sm">
				<span class="mdo-pg-kicker">Veelgestelde vragen</span>
				<h2>Waarmee kunnen we je helpen?</h2>
				<label class="mdo-faq-search"><span class="screen-reader-text">Zoek een vraag</span>
					<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
					<input type="search" placeholder="Zoek een vraag, bijv. levertijd of logo" data-faq-q autocomplete="off">
				</label>
				<div class="mdo-faq-chips" role="tablist">
					<button type="button" class="is-on" data-faq-g="">Alles</button>
					<?php foreach ( $groups as $i => $gr ) : ?>
					<button type="button" data-faq-g="<?php echo (int) $i; ?>"><?php echo esc_html( $gr['title'] ); ?></button>
					<?php endforeach; ?>
				</div>
			</section>
			<?php foreach ( $groups as $i => $gr ) : ?>
			<section class="mdo-faq-group" data-faq-group="<?php echo (int) $i; ?>">
				<h3><?php echo esc_html( $gr['title'] ); ?></h3>
				<?php
				foreach ( $gr['items'] as $it ) :
					$ld[] = array( '@type' => 'Question', 'name' => $it['q'], 'acceptedAnswer' => array( '@type' => 'Answer', 'text' => $it['a'] ) );
					?>
				<details class="mdo-faq-item">
					<summary><?php echo esc_html( $it['q'] ); ?></summary>
					<div class="mdo-faq-a"><?php echo self::paras( $it['a'] ); // phpcs:ignore ?></div>
				</details>
				<?php endforeach; ?>
			</section>
			<?php endforeach; ?>
			<p class="mdo-faq-none" hidden>Geen vragen gevonden. Probeer een ander woord, of stel je vraag via het formulier hieronder.</p>
			<div class="mdo-faq-ask" id="vraag">
				<section class="mdo-pg-cta">
					<h2>Staat je vraag er niet bij?</h2>
					<p>Stel hem via het formulier, of neem direct contact op. We helpen je graag verder.</p>
					<div class="mdo-pg-btns">
						<?php if ( MDO_Settings::get( 'footer_phone' ) ) : ?><a class="mdo-pg-btn mdo-pg-btn-main" href="tel:<?php echo esc_attr( preg_replace( '/[^0-9+]/', '', MDO_Settings::get( 'footer_phone' ) ) ); ?>">Bel <?php echo esc_html( MDO_Settings::get( 'footer_phone' ) ); ?></a><?php endif; ?>
						<?php if ( sanitize_email( (string) MDO_Settings::get( 'footer_email' ) ) ) : ?><a class="mdo-pg-btn" href="mailto:<?php echo esc_attr( sanitize_email( (string) MDO_Settings::get( 'footer_email' ) ) ); ?>">Mail ons</a><?php endif; ?>
						<?php if ( $cpage ) : ?><a class="mdo-pg-btn" href="<?php echo esc_url( get_permalink( $cpage ) ); ?>">Contactpagina</a><?php endif; ?>
					</div>
				</section>
				<?php echo self::form( 'Stel je vraag' ); // phpcs:ignore ?>
			</div>
			<?php if ( $ld ) : ?>
			<script type="application/ld+json"><?php echo wp_json_encode( array( '@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => $ld ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ); ?></script>
			<?php endif; ?>
		</div>
		<?php
		return ob_get_clean();
	}

	// ---------- Retourneren ----------

	public static function retour() {
		$s     = MDO_Settings::all();
		$email = sanitize_email( (string) $s['footer_email'] );
		$phone = trim( (string) $s['footer_phone'] );
		$html  = self::paras( (string) $s['retour_text'] );
		$html  = strtr( $html, array(
			'{email}'    => $email ? '<a href="mailto:' . esc_attr( $email ) . '">' . esc_html( $email ) . '</a>' : 'e-mail',
			'{telefoon}' => $phone ? '<a href="tel:' . esc_attr( preg_replace( '/[^0-9+]/', '', $phone ) ) . '">' . esc_html( $phone ) . '</a>' : 'telefoon',
		) );
		$cpage = self::find_page( 'promofun_contact' );
		ob_start();
		?>
		<div class="mdo-pg mdo-retour">
			<section class="mdo-pg-hero mdo-pg-hero-sm">
				<span class="mdo-pg-kicker">Retourneren</span>
				<h2>Retourneren en klachten</h2>
			</section>
			<article class="mdo-pg-card mdo-pg-text"><?php echo $html; // phpcs:ignore -- opgebouwd uit esc_html en eigen links ?></article>
			<?php if ( $cpage ) : ?>
			<p class="mdo-pg-btns mdo-pg-left"><a class="mdo-pg-btn mdo-pg-btn-main" href="<?php echo esc_url( get_permalink( $cpage ) ); ?>">Neem contact op</a></p>
			<?php endif; ?>
		</div>
		<?php
		return ob_get_clean();
	}

	// ---------- Contact ----------

	public static function contact() {
		$s     = MDO_Settings::all();
		$email = sanitize_email( (string) $s['footer_email'] );
		$phone = trim( (string) $s['footer_phone'] );
		$tel   = preg_replace( '/[^0-9+]/', '', $phone );
		$cart  = function_exists( 'wc_get_cart_url' ) ? wc_get_cart_url() : '';
		ob_start();
		?>
		<div class="mdo-pg mdo-contact">
			<section class="mdo-pg-hero mdo-pg-hero-sm">
				<span class="mdo-pg-kicker">Contact</span>
				<h2>Vragen? We helpen je graag</h2>
				<div class="mdo-pg-lead"><p>Stuur ons een bericht of neem direct contact op. Voor een offerte van je producten: leg ze in de winkelwagen en kies daar <strong>Offerte aanvragen</strong>.</p></div>
			</section>

			<div class="mdo-pg-contact">
				<aside class="mdo-pg-info">
					<?php if ( $phone ) : ?>
					<a class="mdo-pg-item" href="tel:<?php echo esc_attr( $tel ); ?>"><span class="mdo-pg-ic" aria-hidden="true"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 16.9v3a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3.1 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.1 4.2 2 2 0 0 1 4.1 2h3a2 2 0 0 1 2 1.7c.1.9.4 1.8.7 2.7a2 2 0 0 1-.5 2.1L8 9.8a16 16 0 0 0 6 6l1.3-1.3a2 2 0 0 1 2.1-.4c.9.3 1.8.6 2.7.7a2 2 0 0 1 1.9 2z"/></svg></span><span><small>Telefoon</small><?php echo esc_html( $phone ); ?></span></a>
					<?php endif; ?>
					<?php if ( $email ) : ?>
					<a class="mdo-pg-item" href="mailto:<?php echo esc_attr( $email ); ?>"><span class="mdo-pg-ic" aria-hidden="true"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/></svg></span><span><small>E-mail</small><?php echo esc_html( $email ); ?></span></a>
					<?php endif; ?>
					<?php if ( trim( (string) $s['footer_address'] ) ) : ?>
					<a class="mdo-pg-item" href="<?php echo esc_url( 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode( preg_replace( '/\s+/', ' ', $s['footer_address'] ) ) ); ?>" target="_blank" rel="noopener"><span class="mdo-pg-ic" aria-hidden="true"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s7-6.2 7-12a7 7 0 1 0-14 0c0 5.8 7 12 7 12z"/><circle cx="12" cy="10" r="2.5"/></svg></span><span><small>Adres</small><?php echo nl2br( esc_html( $s['footer_address'] ) ); ?></span></a>
					<?php endif; ?>
					<?php if ( $s['footer_kvk'] || $s['footer_btw'] ) : ?>
					<div class="mdo-pg-item mdo-pg-item-plain"><span class="mdo-pg-ic" aria-hidden="true"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5M9 13h6M9 17h6"/></svg></span><span><small>Bedrijfsgegevens</small>
						<?php echo $s['footer_kvk'] ? 'KvK ' . esc_html( $s['footer_kvk'] ) : ''; ?><?php echo ( $s['footer_kvk'] && $s['footer_btw'] ) ? '<br>' : ''; ?><?php echo $s['footer_btw'] ? 'Btw ' . esc_html( $s['footer_btw'] ) : ''; ?></span></div>
					<?php endif; ?>
					<?php if ( $cart ) : ?>
					<div class="mdo-pg-card mdo-pg-tint1 mdo-pg-quote"><h3>Offerte nodig?</h3><p>Leg je producten in de winkelwagen en kies <strong>Offerte aanvragen</strong>. Je betaalt pas als je akkoord bent.</p><a class="mdo-pg-btn" href="<?php echo esc_url( $cart ); ?>">Naar de winkelwagen</a></div>
					<?php endif; ?>
				</aside>

				<?php echo self::form( 'Stuur ons een bericht' ); // phpcs:ignore ?>
			</div>
		</div>
		<?php
		return ob_get_clean();
	}

	/** Contactformulier (Contact- en FAQ-pagina). */
	private static function form( $title ) {
		ob_start();
		?>
		<form class="mdo-pg-card mdo-pg-form" novalidate data-mdo-contact>
			<h3><?php echo esc_html( $title ); ?></h3>
			<div class="mdo-pg-two">
				<label>Naam *<input name="name" autocomplete="name" required></label>
				<label>Bedrijf<input name="company" autocomplete="organization"></label>
			</div>
			<div class="mdo-pg-two">
				<label>E-mail *<input name="email" type="email" autocomplete="email" required></label>
				<label>Telefoon<input name="phone" type="tel" autocomplete="tel"></label>
			</div>
			<label>Bericht *<textarea name="message" rows="5" required></textarea></label>
			<input name="website" tabindex="-1" autocomplete="off" class="mdo-pg-hp" aria-hidden="true">
			<p class="mdo-pg-msg" role="status"></p>
			<button type="submit" class="mdo-pg-btn mdo-pg-btn-main">Versturen</button>
		</form>
		<?php
		return ob_get_clean();
	}

	/** Bericht van het contactformulier per mail naar de winkel. */
	public static function send() {
		if ( ! check_ajax_referer( 'mdo_contact', 'nonce', false ) ) {
			wp_send_json_error( array( 'msg' => 'De pagina is verlopen. Ververs de pagina en probeer het opnieuw.' ) );
		}
		if ( ! empty( $_POST['website'] ) ) { // honeypot
			wp_send_json_success( array( 'msg' => 'Bedankt voor je bericht!' ) );
		}
		$ip  = isset( $_SERVER['REMOTE_ADDR'] ) ? md5( sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) ) : 'x';
		$key = 'mdo_contact_' . $ip;
		if ( (int) get_transient( $key ) >= 5 ) {
			wp_send_json_error( array( 'msg' => 'Je hebt net al een paar berichten gestuurd. Probeer het later opnieuw of bel ons.' ) );
		}
		$name    = sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) );
		$company = sanitize_text_field( wp_unslash( $_POST['company'] ?? '' ) );
		$email   = sanitize_email( wp_unslash( $_POST['email'] ?? '' ) );
		$phone   = sanitize_text_field( wp_unslash( $_POST['phone'] ?? '' ) );
		$message = sanitize_textarea_field( wp_unslash( $_POST['message'] ?? '' ) );
		if ( '' === $name || ! is_email( $email ) || '' === trim( $message ) ) {
			wp_send_json_error( array( 'msg' => 'Vul je naam, een geldig e-mailadres en je bericht in.' ) );
		}
		$to   = sanitize_email( (string) MDO_Settings::get( 'footer_email' ) );
		$to   = $to ? $to : get_option( 'admin_email' );
		$body = "Nieuw bericht via het contactformulier.\n\nNaam: " . $name . ( $company ? "\nBedrijf: " . $company : '' ) . "\nE-mail: " . $email . ( $phone ? "\nTelefoon: " . $phone : '' ) . "\n\nBericht:\n" . $message;
		MDO_Mail::set_kind( 'contact' );
		$ok   = wp_mail( $to, 'Contactformulier: ' . $name . ( $company ? ' (' . $company . ')' : '' ), $body, array( 'Reply-To: ' . $name . ' <' . $email . '>' ) );
		if ( ! $ok ) {
			wp_send_json_error( array( 'msg' => 'Versturen lukte niet. Mail of bel ons gerust direct.' ) );
		}
		set_transient( $key, (int) get_transient( $key ) + 1, HOUR_IN_SECONDS );
		wp_send_json_success( array( 'msg' => 'Bedankt voor je bericht! We reageren zo snel mogelijk.' ) );
	}
}
