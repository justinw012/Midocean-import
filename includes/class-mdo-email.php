<?php
/**
 * E-mails van WooCommerce in de stijl van PromoFun:
 * logo bovenaan, kleurverloop, afgeronde blokken, productfoto/ontwerp per regel,
 * een vrolijke intro per soort mail en de factuur (pdf) als bijlage zodra er betaald is.
 */
defined( 'ABSPATH' ) || exit;

class MDO_Email {

	public static function init() {
		add_filter( 'option_woocommerce_email_header_image', array( __CLASS__, 'header_image' ) );
		add_filter( 'default_option_woocommerce_email_header_image', array( __CLASS__, 'header_image' ) );
		add_filter( 'option_woocommerce_email_base_color', array( __CLASS__, 'base_color' ) );
		add_filter( 'option_woocommerce_email_background_color', array( __CLASS__, 'bg_color' ) );
		add_filter( 'woocommerce_email_styles', array( __CLASS__, 'styles' ), 20 );
		add_filter( 'woocommerce_email_order_items_args', array( __CLASS__, 'items_args' ) );
		add_action( 'woocommerce_email_before_order_table', array( __CLASS__, 'intro' ), 5, 4 );
		add_filter( 'woocommerce_email_attachments', array( __CLASS__, 'attach_invoice' ), 10, 4 );
		add_filter( 'woocommerce_email_footer_text', array( __CLASS__, 'footer_text' ), 20 );
		// Mails over een offerte: overal "offerte" in plaats van "bestelling" (ook in de standaardteksten van WooCommerce).
		add_action( 'woocommerce_email_header', array( __CLASS__, 'quote_words_on' ), 1, 2 );
		add_action( 'woocommerce_email_footer', array( __CLASS__, 'quote_words_off' ), 99 );
		add_filter( 'woocommerce_order_item_get_formatted_meta_data', array( __CLASS__, 'setup_note' ), 20 );
	}

	/** Voor de klant: instelkosten zitten al in de prijs (geen los bedrag erbij). */
	public static function quote_words_on( $heading, $email = null ) {
		$o = $email && isset( $email->object ) && $email->object instanceof WC_Order ? $email->object : null;
		$q = $email && in_array( $email->id ?? '', array( 'mdo_quote_received', 'mdo_quote_new' ), true );
		if ( $o && class_exists( 'MDO_Quote' ) && in_array( $o->get_status(), array( MDO_Quote::REQ, MDO_Quote::SENT ), true ) ) {
			$q = true;
		}
		if ( $q ) {
			add_filter( 'gettext_woocommerce', array( __CLASS__, 'quote_words' ), 99 );
			add_filter( 'gettext', array( __CLASS__, 'quote_words' ), 99 );
		}
	}

	public static function quote_words_off() {
		remove_filter( 'gettext_woocommerce', array( __CLASS__, 'quote_words' ), 99 );
		remove_filter( 'gettext', array( __CLASS__, 'quote_words' ), 99 );
	}

	public static function quote_words( $t ) {
		$map = array( 'Bestellingen' => 'Offertes', 'bestellingen' => 'offertes', 'Bestelling' => 'Offerte', 'bestelling' => 'offerte', 'Bestelnummer' => 'Offertenummer', 'bestelnummer' => 'offertenummer', 'Besteldatum' => 'Datum', 'Besteloverzicht' => 'Aanvraagoverzicht', 'besteloverzicht' => 'aanvraagoverzicht', 'Bestelgegevens' => 'Offertegegevens', 'bestelgegevens' => 'offertegegevens', 'Bestelinformatie' => 'Offerte-informatie', 'Order' => 'Offerte', 'order' => 'offerte' );
		return preg_replace_callback( '/\\b(' . implode( '|', array_keys( $map ) ) . ')\\b/u', function ( $m ) use ( $map ) { return $map[ $m[1] ]; }, $t );
	}

	public static function setup_note( $meta ) {
		if ( is_admin() && ! wp_doing_ajax() && ! did_action( 'woocommerce_email_header' ) ) {
			return $meta;
		}
		foreach ( $meta as $m ) {
			if ( 0 === stripos( wp_strip_all_tags( (string) $m->display_key ), 'instelkosten' ) ) {
				$v = preg_replace( '/\s*\(excl\. btw, zit in de stukprijs\)/i', '', wp_strip_all_tags( (string) $m->display_value ) );
				$m->display_value = esc_html( trim( $v ) ) . ' (eenmalig, zit al in de prijs)';
			}
		}
		return $meta;
	}

	/** Logo van de site als er bij WooCommerce → E-mails geen kopafbeelding is ingesteld. */
	public static function header_image( $v ) {
		if ( $v ) {
			return $v;
		}
		$id = (int) get_theme_mod( 'custom_logo' );
		$u  = $id ? wp_get_attachment_image_url( $id, 'full' ) : '';
		return $u ? $u : $v;
	}

	/** Paars i.p.v. de standaardkleuren van WooCommerce (een eigen gekozen kleur blijft staan). */
	public static function base_color( $v ) {
		return in_array( strtolower( (string) $v ), array( '', '#720eec', '#7f54b3', '#96588a', '#8a2be2' ), true ) ? '#6123E0' : $v;
	}

	public static function bg_color( $v ) {
		return in_array( strtolower( (string) $v ), array( '', '#f7f7f7', '#f5f5f5', '#ffffff' ), true ) ? '#F4F1FB' : $v;
	}

	public static function items_args( $args ) {
		$args['show_image'] = true;
		$args['image_size'] = array( 64, 64 );
		return $args;
	}

	public static function styles( $css ) {
		return $css . '
#wrapper{padding:28px 0 !important;}
#template_container{border-radius:22px !important;overflow:hidden !important;border:0 !important;box-shadow:0 12px 32px rgba(97,35,224,.12) !important;background-color:#ffffff !important;}
:root{color-scheme:light only;supported-color-schemes:light;}
#template_header_image{background-color:#ffffff !important;text-align:center !important;padding:26px 20px 22px !important;border-radius:22px 22px 0 0 !important;}
#template_header_image p{margin:0 !important;text-align:center !important;}
#template_header_image img{max-width:260px !important;width:260px;height:auto !important;margin:0 auto !important;display:inline-block !important;}
#template_header{background-color:#6123E0 !important;background-image:linear-gradient(120deg,#2EC5EE 0%,#6123E0 52%,#E048C8 100%) !important;border-radius:0 !important;border:0 !important;}
#template_header h1,#template_header h1 a{color:#ffffff !important;font-weight:800 !important;font-size:28px !important;line-height:1.2 !important;text-shadow:none !important;}
#header_wrapper{padding:30px 40px !important;}
#body_content{background-color:#ffffff !important;}
#body_content_inner{font-size:15px !important;line-height:1.6 !important;color:#16181D !important;}
#body_content_inner p{margin:0 0 14px !important;}
h2{color:#6123E0 !important;font-size:19px !important;font-weight:800 !important;}
h3{color:#16181D !important;}
a{color:#6123E0 !important;font-weight:600;}
table.td{border-radius:16px !important;border-collapse:separate !important;border-spacing:0 !important;overflow:hidden !important;border:1px solid #ECEAE5 !important;}
table.td th,table.td td{border-color:#F1EFEA !important;padding:12px 14px !important;}
table.td thead th{background-color:#F6F3FC !important;color:#40434A !important;}
table.td tfoot tr:last-child th,table.td tfoot tr:last-child td{font-size:17px !important;color:#16181D !important;background-color:#F6F3FC !important;}
.order_item td img{border-radius:12px !important;}
.wc-item-meta{font-size:12.5px !important;color:#6b6880 !important;}
#addresses address,address.address{border-radius:16px !important;border:1px solid #ECEAE5 !important;padding:14px !important;}
.mdo-mail-hi{background-color:#F6F3FC;border-radius:16px;padding:16px 18px;margin:0 0 20px;}
.mdo-mail-hi p{margin:0 0 6px !important;}
.mdo-mail-hi p:last-child{margin:0 !important;}
.mdo-mail-btn{display:inline-block;background-color:#6123E0;color:#ffffff !important;border-radius:999px;padding:15px 34px;text-decoration:none;font-weight:800;font-size:17px;margin-top:8px;}
#template_footer #credit{color:#8E939C !important;font-size:12px !important;}
#template_footer #credit p{margin:0 0 4px !important;}
';
	}

	/** Een korte, vrolijke intro bovenaan de klantmails. */
	public static function intro( $order, $sent_to_admin, $plain_text, $email = null ) {
		if ( $sent_to_admin || ! $email || ! is_a( $order, 'WC_Order' ) ) {
			return;
		}
		$id    = $email->id;
		$first = $order->get_billing_first_name();
		$hi    = $first ? 'Hoi ' . $first . ',' : 'Hoi,';
		$lines = array();
		$btn   = '';
		$label = 'Nu betalen';
		switch ( $id ) {
			case 'customer_processing_order':
				$lines = array( 'Gaaf, je bestelling is binnen en betaald! 🎉', 'Bij bedrukte artikelen sturen we je eerst een drukproef ter goedkeuring. Pas als jij akkoord bent, gaan we drukken.', 'Je factuur zit als pdf bij deze mail en staat ook in Mijn account.' );
				break;
			case 'customer_on_hold_order':
				if ( class_exists( 'MDO_Invoice' ) && MDO_Invoice::on_account( $order ) ) {
					$days  = class_exists( 'MDO_Gateway_Invoice' ) ? MDO_Gateway_Invoice::days() : 14;
					$lines = array( 'Top, bedankt voor je akkoord! 🎉 We gaan voor je aan de slag.', 'Je factuur zit als pdf bij deze mail. Je betaalt op rekening, binnen ' . $days . ' dagen per bankoverschrijving.', 'Bij bedrukte artikelen sturen we je eerst een drukproef ter goedkeuring.' );
				} else {
					$lines = array( 'Bedankt voor je bestelling! We hebben hem goed ontvangen en zetten alles voor je klaar.', 'Je factuur (pdf) ontvang je zodra je betaling binnen is. Je kunt hem dan ook downloaden in Mijn account.' );
				}
				break;
			case 'customer_completed_order':
				$lines = array( 'Je bestelling is afgerond. 📦 We hopen dat je er blij mee bent!', 'Je factuur zit als pdf bij deze mail.' );
				break;
			case 'customer_invoice':
				if ( $order->needs_payment() && class_exists( 'MDO_Quote' ) && MDO_Quote::is_open_quote( $order ) ) {
					$v     = MDO_Quote::valid_until( $order );
					$lines = array(
						'Hier is je offerte. De pdf zit ook in de bijlage.',
						'Akkoord? Klik op Offerte accepteren. Je ziet dan alles nog een keer op een rij, gaat akkoord met de voorwaarden en betaalt. Daarna gaan we direct voor je aan de slag.' . ( $v ? ' De offerte is geldig tot ' . date_i18n( 'j F Y', strtotime( $v ) ) . '.' : '' ),
						'Wil je iets aanpassen? Beantwoord gewoon deze mail.',
					);
					$btn   = $order->get_checkout_payment_url();
					$label = 'Offerte accepteren';
				} elseif ( $order->needs_payment() ) {
					$lines = array( 'Hier zijn de gegevens van je bestelling. Met de knop hieronder betaal je direct.' );
					$btn   = $order->get_checkout_payment_url();
				}
				break;
		}
		if ( ! $lines ) {
			return;
		}
		if ( $lines && class_exists( 'MDO_Orderedit' ) && MDO_Orderedit::editable( $order ) && MDO_Orderedit::needs_logo( $order ) ) {
			$lines[] = 'Je logo hebben we nog niet. Upload het eenvoudig hier: ' . MDO_Orderedit::upload_url( $order );
		}
		if ( $plain_text ) {
			echo esc_html( $hi ) . "\n" . esc_html( implode( "\n", $lines ) ) . ( $btn ? "\n" . esc_url_raw( $btn ) : '' ) . "\n\n";
			return;
		}
		echo '<div class="mdo-mail-hi"><p><strong>' . esc_html( $hi ) . '</strong></p>';
		foreach ( $lines as $l ) {
			$h = esc_html( $l );
			$h = preg_replace( '#(https?://[^\s<]+)#', '<a href="$1">Logo uploaden</a>', $h );
			echo '<p>' . $h . '</p>'; // phpcs:ignore -- ge-escaped
		}
		if ( $btn ) {
			echo '<p><a class="mdo-mail-btn" href="' . esc_url( $btn ) . '">' . esc_html( $label ) . '</a></p>';
		}
		echo '</div>';
	}

	public static function footer_text( $t ) {
		return 'PromoFun · Speels &amp; onvergetelijk<br>' . $t;
	}

	/** Factuur als pdf meesturen bij betaalde bestellingen. */
	public static function attach_invoice( $attachments, $email_id, $order, $email = null ) {
		if ( ! in_array( $email_id, array( 'customer_processing_order', 'customer_completed_order', 'customer_invoice', 'customer_on_hold_order' ), true ) ) {
			return $attachments;
		}
		if ( ! is_a( $order, 'WC_Order' ) || ! class_exists( 'MDO_Invoice' ) ) {
			return $attachments;
		}
		$quote = 'customer_invoice' === $email_id && MDO_Invoice::quote_available( $order );
		if ( ! $quote && ! MDO_Invoice::available( $order ) ) {
			return $attachments;
		}
		$dir = trailingslashit( MDO_Settings::upload_dir()['base'] ) . 'invoices/';
		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
			@file_put_contents( $dir . '.htaccess', "Require all denied\nDeny from all\n" ); // phpcs:ignore
			@file_put_contents( $dir . 'index.php', '<?php // stil' ); // phpcs:ignore
		}
		$name = $quote ? 'Offerte-' . $order->get_order_number() : 'Factuur-' . MDO_Invoice::assign( $order );
		$file = $dir . sanitize_file_name( $name ) . '.pdf';
		if ( false !== @file_put_contents( $file, MDO_Invoice::pdf( $order, $quote ) ) ) { // phpcs:ignore
			$attachments[] = $file;
		}
		return $attachments;
	}
}
