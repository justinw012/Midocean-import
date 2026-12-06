<?php
/**
 * WooCommerce-mails voor een offerteaanvraag, in dezelfde opmaak als de andere mails van de winkel:
 * bevestiging aan de klant en melding aan de winkel. Te vinden onder WooCommerce → Instellingen → E-mails.
 * Dit bestand wordt pas geladen als WooCommerce zijn mailklassen opbouwt (WC_Email bestaat dan).
 */
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'MDO_Email_Quote_Received' ) && class_exists( 'WC_Email' ) ) {

	/** Gemeenschappelijke opbouw: kop, intro, bestelregels (met ontwerpplaatje), klantgegevens, voet. */
	abstract class MDO_Email_Quote_Base extends WC_Email {

		protected function intro_lines() {
			return array();
		}

		protected function body( $plain ) {
			$order = $this->object;
			ob_start();
			if ( ! $plain ) {
				do_action( 'woocommerce_email_header', $this->get_heading(), $this );
				echo '<div class="mdo-mail-hi">';
				foreach ( $this->intro_lines() as $i => $l ) {
					echo 0 === $i ? '<p><strong>' . esc_html( $l ) . '</strong></p>' : '<p>' . wp_kses_post( $l ) . '</p>';
				}
				echo '</div>';
			} else {
				echo esc_html( wp_strip_all_tags( $this->get_heading() ) ) . "\n\n";
				foreach ( $this->intro_lines() as $l ) {
					echo esc_html( wp_strip_all_tags( $l ) ) . "\n";
				}
				echo "\n";
			}
			do_action( 'woocommerce_email_order_details', $order, $this->sent_to_admin(), $plain, $this );
			do_action( 'woocommerce_email_order_meta', $order, $this->sent_to_admin(), $plain, $this );
			do_action( 'woocommerce_email_customer_details', $order, $this->sent_to_admin(), $plain, $this );
			if ( ! $plain ) {
				do_action( 'woocommerce_email_footer', $this );
			}
			return ob_get_clean();
		}

		protected function sent_to_admin() {
			return false;
		}

		public function get_content_html() {
			return $this->body( false );
		}

		public function get_content_plain() {
			return $this->body( true );
		}

		public function trigger( $order ) {
			$this->setup_locale();
			$this->object = is_a( $order, 'WC_Order' ) ? $order : wc_get_order( $order );
			if ( $this->object ) {
				$this->placeholders['{order_number}'] = $this->object->get_order_number();
				$this->placeholders['{order_date}']   = wc_format_datetime( $this->object->get_date_created() );
				$this->set_recipient_for_order();
			}
			$ok = false;
			if ( $this->object && $this->is_enabled() && $this->get_recipient() ) {
				$ok = $this->send( $this->get_recipient(), $this->get_subject(), $this->get_content(), $this->get_headers(), $this->get_attachments() );
			}
			$this->restore_locale();
			return $ok;
		}

		abstract protected function set_recipient_for_order();
	}

	/** Klant: "We hebben je offerteaanvraag ontvangen". */
	class MDO_Email_Quote_Received extends MDO_Email_Quote_Base {

		public function __construct() {
			$this->id             = 'mdo_quote_received';
			$this->customer_email = true;
			$this->title          = 'Offerteaanvraag ontvangen (klant)';
			$this->description    = 'Bevestiging aan de klant direct na een offerteaanvraag via de website.';
			$this->placeholders   = array( '{order_number}' => '', '{order_date}' => '' );
			parent::__construct();
		}

		public function get_default_subject() {
			return 'We hebben je offerteaanvraag ontvangen (#{order_number})';
		}

		public function get_default_heading() {
			return 'Bedankt voor je aanvraag';
		}

		protected function set_recipient_for_order() {
			$this->recipient = $this->object->get_billing_email();
		}

		protected function intro_lines() {
			$first = $this->object->get_billing_first_name();
			return array(
				$first ? 'Hoi ' . $first . ',' : 'Hoi,',
				'Bedankt voor je offerteaanvraag! We bekijken hem en sturen je zo snel mogelijk de offerte.',
				'Hieronder zie je wat je hebt aangevraagd. Klopt er iets niet of wil je iets aanpassen? Beantwoord gewoon deze mail.',
			);
		}
	}

	/** Winkel: "Nieuwe offerteaanvraag". */
	class MDO_Email_Quote_New extends MDO_Email_Quote_Base {

		public function __construct() {
			$this->id           = 'mdo_quote_new';
			$this->title        = 'Nieuwe offerteaanvraag (winkel)';
			$this->description  = 'Melding aan de winkel bij een nieuwe offerteaanvraag via de website.';
			$this->placeholders = array( '{order_number}' => '', '{order_date}' => '' );
			parent::__construct();
			$this->recipient = $this->get_option( 'recipient', '' );
		}

		public function get_default_subject() {
			return 'Nieuwe offerteaanvraag #{order_number}';
		}

		public function get_default_heading() {
			return 'Nieuwe offerteaanvraag';
		}

		protected function sent_to_admin() {
			return true;
		}

		protected function set_recipient_for_order() {
			$to = $this->get_option( 'recipient', '' );
			if ( ! $to ) {
				$to = sanitize_email( (string) MDO_Settings::get( 'footer_email' ) );
			}
			$this->recipient = $to ? $to : get_option( 'admin_email' );
		}

		public function get_headers() {
			$h = parent::get_headers();
			if ( $this->object && is_email( $this->object->get_billing_email() ) ) {
				$name = trim( $this->object->get_billing_first_name() . ' ' . $this->object->get_billing_last_name() );
				$h   .= 'Reply-to: ' . ( $name ? str_replace( array( "\r", "\n", '<', '>' ), '', $name ) . ' ' : '' ) . '<' . $this->object->get_billing_email() . ">\r\n";
			}
			return $h;
		}

		protected function intro_lines() {
			return array(
				'Er is een nieuwe offerteaanvraag via de website.',
				'Controleer de prijzen en klik in de bestelling op <a href="' . esc_url( $this->object->get_edit_order_url() ) . '">Offerte versturen naar klant</a>. De klant krijgt dan de offerte met betaallink. Beantwoord je deze mail, dan gaat je antwoord naar de klant.',
			);
		}

		public function init_form_fields() {
			parent::init_form_fields();
			$this->form_fields = array_merge(
				array(
					'recipient' => array(
						'title'       => 'Ontvanger(s)',
						'type'        => 'text',
						'description' => 'Leeg = het e-mailadres uit de footer, anders het beheerdersadres.',
						'placeholder' => '',
						'default'     => '',
					),
				),
				$this->form_fields
			);
		}
	}
}
