<?php
/**
 * Mijn account in de stijl van de site:
 * - accounticoon in de kop (ook op mobiel) dat naar Mijn account gaat (niet meer meteen uitloggen);
 * - menu zonder Downloads, met duidelijke namen;
 * - overzicht met openstaande offertes (betalen), recente bestellingen en snelkoppelingen;
 * - productfoto's / ontwerp bij de regels van een bestelling;
 * - inloggen en registreren naast elkaar.
 */
defined( 'ABSPATH' ) || exit;

class MDO_Account {

	public static function init() {
		if ( ! function_exists( 'zigcy_lite_login_signup' ) ) {
			function zigcy_lite_login_signup() { // phpcs:ignore
				return MDO_Account::header_icon();
			}
		}
		if ( ! function_exists( 'zigcy_lite_mob_nav' ) ) {
			function zigcy_lite_mob_nav() { // phpcs:ignore
				MDO_Account::mob_nav();
			}
		}
		add_filter( 'woocommerce_account_menu_items', array( __CLASS__, 'menu' ), 20 );
		add_filter( 'woocommerce_endpoint_orders_title', function () {
			return 'Bestellingen en offertes';
		} );
		add_filter( 'woocommerce_endpoint_edit-account_title', function () {
			return 'Accountgegevens';
		} );
		add_action( 'woocommerce_account_dashboard', array( __CLASS__, 'dashboard' ), 5 );
		add_filter( 'woocommerce_order_item_name', array( __CLASS__, 'item_name' ), 20, 3 );
		add_filter( 'body_class', array( __CLASS__, 'body_class' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'assets' ), 30 );
		add_filter( 'woocommerce_my_account_my_orders_columns', array( __CLASS__, 'columns' ) );
		add_action( 'woocommerce_my_account_my_orders_column_order-status', array( __CLASS__, 'col_status' ) );
		add_action( 'woocommerce_my_account_my_orders_column_order-number', array( __CLASS__, 'col_number' ) );
		add_action( 'woocommerce_my_account_my_orders_column_order-date', array( __CLASS__, 'col_date' ) );
		add_action( 'woocommerce_my_account_my_orders_column_order-total', array( __CLASS__, 'col_total' ) );
		add_filter( 'woocommerce_my_account_my_orders_actions', array( __CLASS__, 'pay_first' ), 20, 2 );
		add_action( 'woocommerce_order_details_before_order_table', array( __CLASS__, 'pay_banner' ), 5 );
	}

	private static function on_account() {
		return function_exists( 'is_account_page' ) && ( is_account_page() || ( function_exists( 'is_order_received_page' ) && is_order_received_page() ) );
	}

	public static function assets() {
		if ( self::on_account() ) {
			wp_enqueue_style( 'mdo-account', MDO_URL . 'assets/account.css', array(), MDO_VERSION );
		}
	}

	public static function body_class( $c ) {
		if ( function_exists( 'is_account_page' ) && is_account_page() ) {
			$c[] = 'mdo-account';
			if ( is_user_logged_in() && ! is_wc_endpoint_url() ) {
				$c[] = 'mdo-acc-dash';
			}
		}
		return $c;
	}

	// ---------- kop ----------

	public static function header_icon() {
		if ( ! function_exists( 'wc_get_page_permalink' ) ) {
			return '';
		}
		$in  = is_user_logged_in();
		$url = wc_get_page_permalink( 'myaccount' );
		return '<div class="user-logout-wrap sm-icon-header mdo-acc-icon"><a href="' . esc_url( $url ) . '" aria-label="' . ( $in ? 'Mijn account' : 'Inloggen' ) . '">' .
			'<i class="lnr lnr-user" aria-hidden="true"></i><span>' . ( $in ? 'Mijn account' : 'Inloggen' ) . '</span></a></div>';
	}

	/** Mobiele kop: menu, logo, rechts account + winkelwagen. Zelfde opbouw als het thema. */
	public static function mob_nav() {
		?>
		<div class="mob-nav-wrapper">
			<div class="mob-hiriz-wrapp">
				<button class="btn-transparent-toggle menu-toggle" aria-label="Menu"><span class="lnr lnr-menu"></span></button>
				<?php if ( function_exists( 'zigcy_lite_mob_nav_logo' ) ) { zigcy_lite_mob_nav_logo(); } ?>
				<div class="mdo-mob-right">
					<?php
					if ( function_exists( 'wc_get_page_permalink' ) ) :
						?>
					<a class="mdo-mob-acc" href="<?php echo esc_url( wc_get_page_permalink( 'myaccount' ) ); ?>" aria-label="<?php echo is_user_logged_in() ? 'Mijn account' : 'Inloggen'; ?>"><span class="lnr lnr-user" aria-hidden="true"></span></a>
					<?php endif; ?>
					<?php
					if ( class_exists( 'WooCommerce' ) && function_exists( 'zigcy_lite_woocommerce_header_cart' ) ) {
						zigcy_lite_woocommerce_header_cart();
					}
					?>
				</div>
			</div>
			<div class="mob-side-nav-wrapp">
				<div class="top-close-wrapp">
					<?php if ( function_exists( 'zigcy_lite_mob_nav_logo' ) ) { zigcy_lite_mob_nav_logo(); } ?>
					<div class="mob-nav-close"><button class="btn-transparent" type="button" aria-label="Sluiten"><span class="lnr lnr-cross"></span></button></div>
				</div>
				<div class="search-wrapp"><?php get_search_form(); ?></div>
				<div class="menu-wrapp-outer">
					<?php
					wp_nav_menu( array(
						'link_before'    => '<span>',
						'link_after'     => '</span>',
						'theme_location' => 'menu-1',
						'container_class' => 'menu-primary-menu-container',
						'menu_id'        => 'primary-menu',
						'fallback_cb'    => 'false',
					) );
					?>
				</div>
				<?php if ( function_exists( 'wc_get_page_permalink' ) ) : ?>
				<a class="mdo-mob-acc-link" href="<?php echo esc_url( wc_get_page_permalink( 'myaccount' ) ); ?>"><span class="lnr lnr-user" aria-hidden="true"></span> <?php echo is_user_logged_in() ? 'Mijn account' : 'Inloggen of account aanmaken'; ?></a>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}

	// ---------- menu en overzicht ----------

	public static function menu( $items ) {
		unset( $items['downloads'] );
		$names = array(
			'dashboard'       => 'Overzicht',
			'orders'          => 'Bestellingen en offertes',
			'edit-address'    => 'Adressen',
			'edit-account'    => 'Accountgegevens',
			'customer-logout' => 'Uitloggen',
		);
		foreach ( $names as $k => $v ) {
			if ( isset( $items[ $k ] ) ) {
				$items[ $k ] = $v;
			}
		}
		return $items;
	}

	public static function columns( $cols ) {
		$out = array();
		foreach ( $cols as $k => $v ) {
			$out[ $k ] = array(
				'order-number'  => 'Nummer',
				'order-date'    => 'Datum',
				'order-status'  => 'Status',
				'order-total'   => 'Totaal',
				'order-actions' => '',
			)[ $k ] ?? $v;
		}
		return $out;
	}

	/** "Offerte accepteren" / "Nu betalen" vooraan in de lijst. */
	public static function pay_first( $actions, $order ) {
		if ( isset( $actions['pay'] ) ) {
			$pay = $actions['pay'];
			$pay['name'] = class_exists( 'MDO_Quote' ) && MDO_Quote::is_open_quote( $order ) ? 'Offerte accepteren' : 'Nu betalen';
			unset( $actions['pay'] );
			$actions = array( 'pay' => $pay ) + $actions;
		}
		return $actions;
	}

	/** Bovenaan een bestelling/offerte die betaald kan worden: één grote knop. */
	public static function pay_banner( $order ) {
		if ( ! $order || ! self::on_account() || ( function_exists( 'is_order_received_page' ) && is_order_received_page() ) ) {
			return;
		}
		$isq = class_exists( 'MDO_Quote' ) && MDO_Quote::SENT === $order->get_status();
		if ( $isq && MDO_Quote::expired( $order ) ) {
			echo '<div class="mdo-paybar is-expired"><div><strong>Deze offerte is verlopen</strong><span>Hij was geldig tot ' . esc_html( date_i18n( 'j F Y', strtotime( MDO_Quote::valid_until( $order ) ) ) ) . '. Neem contact met ons op voor een nieuwe offerte.</span></div></div>';
			return;
		}
		if ( ! $order->needs_payment() ) {
			return;
		}
		$v = $isq ? MDO_Quote::valid_until( $order ) : '';
		echo '<div class="mdo-paybar"><div><strong>' . ( $isq ? 'Je offerte staat klaar' : 'Deze bestelling is nog niet betaald' ) . '</strong><span>Totaal ' . wp_kses_post( wc_price( $order->get_total() ) ) . ( $v ? ' · geldig tot ' . esc_html( date_i18n( 'j F Y', strtotime( $v ) ) ) : '' ) . '</span></div>' .
			'<a class="mdo-acc-btn mdo-acc-btn-main mdo-paybar-btn" href="' . esc_url( $order->get_checkout_payment_url() ) . '">' . ( $isq ? 'Offerte accepteren' : 'Nu betalen' ) . '</a></div>';
	}

	public static function col_date( $order ) {
		$d = $order->get_date_created();
		echo $d ? '<time datetime="' . esc_attr( $d->date( 'c' ) ) . '">' . esc_html( date_i18n( 'j M Y', $d->getTimestamp() ) ) . '</time>' : '';
	}

	public static function col_total( $order ) {
		$n = $order->get_item_count();
		echo '<strong class="mdo-ol-tot">' . wp_kses_post( wc_price( $order->get_total() ) ) . '</strong><small class="mdo-ol-items">' . esc_html( number_format_i18n( $n ) . ( 1 === $n ? ' artikel' : ' artikelen' ) ) . '</small>';
	}

	public static function col_status( $order ) {
		echo self::status_badge( $order ); // phpcs:ignore
	}

	public static function col_number( $order ) {
		echo '<a class="mdo-ol-num" href="' . esc_url( $order->get_view_order_url() ) . '">' . self::thumbs( $order, 1 ) . '<span>#' . esc_html( $order->get_order_number() ) . '</span></a>'; // phpcs:ignore
	}

	private static function status_badge( $order ) {
		$st = $order->get_status();
		return '<span class="mdo-st mdo-st-' . esc_attr( $st ) . '">' . esc_html( wc_get_order_status_name( $st ) ) . '</span>';
	}

	private static function thumbs( $order, $max = 4 ) {
		$out = '';
		$n   = 0;
		foreach ( $order->get_items() as $item ) {
			if ( $n >= $max ) {
				break;
			}
			$src = self::thumb_src( $item );
			if ( $src ) {
				$out .= '<img src="' . esc_url( $src ) . '" alt="" loading="lazy">';
				$n++;
			}
		}
		$more = count( $order->get_items() ) - $n;
		if ( $more > 0 && $n ) {
			$out .= '<span class="mdo-od-more">+' . (int) $more . '</span>';
		}
		return $out ? '<span class="mdo-od-thumbs">' . $out . '</span>' : '';
	}

	/** Ontwerp (logo op product) als dat er is, anders de productfoto. */
	public static function thumb_src( $item ) {
		if ( ! is_object( $item ) || ! method_exists( $item, 'get_meta' ) ) {
			return '';
		}
		$url = (string) $item->get_meta( '_mdo_thumb' );
		if ( $url ) {
			return $url;
		}
		$p = method_exists( $item, 'get_product' ) ? $item->get_product() : null;
		if ( $p ) {
			$id = $p->get_image_id();
			if ( ! $id && $p->get_parent_id() ) {
				$parent = wc_get_product( $p->get_parent_id() );
				$id     = $parent ? $parent->get_image_id() : 0;
			}
			if ( $id ) {
				$src = wp_get_attachment_image_url( $id, 'woocommerce_thumbnail' );
				return $src ? $src : '';
			}
		}
		return '';
	}

	public static function item_name( $name, $item, $visible = true ) {
		if ( is_admin() || ! self::on_account() || did_action( 'woocommerce_email_header' ) ) {
			return $name;
		}
		$src = self::thumb_src( $item );
		return '<span class="mdo-oi">' . ( $src ? '<img class="mdo-oi-img" src="' . esc_url( $src ) . '" alt="" loading="lazy">' : '<span class="mdo-oi-img"></span>' ) . '<span class="mdo-oi-name">' . $name . '</span></span>';
	}

	public static function dashboard() {
		$user = wp_get_current_user();
		$cid  = get_current_user_id();
		if ( ! $cid ) {
			return;
		}
		$orders  = wc_get_orders( array( 'customer_id' => $cid, 'limit' => 6, 'orderby' => 'date', 'order' => 'DESC', 'status' => array_keys( wc_get_order_statuses() ) ) );
		$quotes  = class_exists( 'MDO_Quote' ) ? array_values( array_filter( wc_get_orders( array( 'customer_id' => $cid, 'limit' => 10, 'status' => array( MDO_Quote::SENT ) ) ), array( 'MDO_Quote', 'is_open_quote' ) ) ) : array();
		$first   = $user->first_name ? $user->first_name : $user->display_name;
		$ourl    = wc_get_account_endpoint_url( 'orders' );
		$shop    = wc_get_page_permalink( 'shop' );
		$billing = WC()->customer ? WC()->customer->get_billing() : array();
		?>
		<div class="mdo-acc">
			<div class="mdo-acc-hello">
				<h2>Hoi <?php echo esc_html( $first ); ?>!</h2>
				<p>Hier zie je je bestellingen en offertes, en pas je je adres en gegevens aan.</p>
			</div>

			<?php if ( $quotes ) : ?>
			<section class="mdo-acc-card mdo-acc-quotes">
				<h3>Offerte klaar om te accepteren</h3>
				<?php foreach ( $quotes as $q ) : ?>
				<div class="mdo-od">
					<?php echo self::thumbs( $q, 3 ); // phpcs:ignore ?>
					<div class="mdo-od-main"><strong>Offerte #<?php echo esc_html( $q->get_order_number() ); ?></strong><span><?php echo wp_kses_post( wc_price( $q->get_total() ) ); ?><?php echo MDO_Quote::valid_until( $q ) ? ' · geldig tot ' . esc_html( date_i18n( 'j F Y', strtotime( MDO_Quote::valid_until( $q ) ) ) ) : ''; ?></span></div>
					<div class="mdo-od-btns">
						<a class="mdo-acc-btn" href="<?php echo esc_url( MDO_Invoice::quote_url( $q ) ); ?>">Offerte (pdf)</a>
						<a class="mdo-acc-btn mdo-acc-btn-main" href="<?php echo esc_url( $q->get_checkout_payment_url() ); ?>">Offerte accepteren</a>
					</div>
				</div>
				<?php endforeach; ?>
			</section>
			<?php endif; ?>

			<section class="mdo-acc-card">
				<div class="mdo-acc-head"><h3>Recente bestellingen</h3><?php if ( $orders ) : ?><a href="<?php echo esc_url( $ourl ); ?>">Alles bekijken ›</a><?php endif; ?></div>
				<?php if ( ! $orders ) : ?>
					<p class="mdo-acc-empty">Je hebt nog niets besteld. <a href="<?php echo esc_url( $shop ); ?>">Bekijk de producten</a></p>
				<?php else : ?>
					<?php foreach ( array_slice( $orders, 0, 5 ) as $o ) : ?>
					<div class="mdo-od">
						<?php echo self::thumbs( $o, 3 ); // phpcs:ignore ?>
						<div class="mdo-od-main">
							<strong>#<?php echo esc_html( $o->get_order_number() ); ?></strong>
							<span><?php echo esc_html( $o->get_date_created() ? date_i18n( 'j F Y', $o->get_date_created()->getTimestamp() ) : '' ); ?> · <?php echo wp_kses_post( wc_price( $o->get_total() ) ); ?></span>
						</div>
						<?php echo self::status_badge( $o ); // phpcs:ignore ?>
						<div class="mdo-od-btns">
							<?php if ( $o->needs_payment() ) : ?><a class="mdo-acc-btn mdo-acc-btn-main" href="<?php echo esc_url( $o->get_checkout_payment_url() ); ?>"><?php echo MDO_Quote::is_open_quote( $o ) ? 'Offerte accepteren' : 'Betalen'; ?></a><?php endif; ?>
							<a class="mdo-acc-btn" href="<?php echo esc_url( $o->get_view_order_url() ); ?>">Bekijken</a>
							<?php if ( class_exists( 'MDO_Invoice' ) && MDO_Invoice::available( $o ) ) : ?><a class="mdo-acc-btn" href="<?php echo esc_url( MDO_Invoice::url( $o ) ); ?>">Factuur</a><?php elseif ( class_exists( 'MDO_Invoice' ) && MDO_Invoice::quote_available( $o ) ) : ?><a class="mdo-acc-btn" href="<?php echo esc_url( MDO_Invoice::quote_url( $o ) ); ?>">Offerte (pdf)</a><?php endif; ?>
						</div>
					</div>
					<?php endforeach; ?>
				<?php endif; ?>
			</section>

			<div class="mdo-acc-grid">
				<a class="mdo-acc-tile" href="<?php echo esc_url( wc_get_account_endpoint_url( 'edit-address' ) ); ?>">
					<strong>Adressen</strong>
					<span><?php echo $billing && ! empty( $billing['address_1'] ) ? esc_html( trim( $billing['address_1'] . ', ' . $billing['city'] ) ) : 'Factuur- en afleveradres'; ?></span>
				</a>
				<a class="mdo-acc-tile" href="<?php echo esc_url( wc_get_account_endpoint_url( 'edit-account' ) ); ?>">
					<strong>Accountgegevens</strong>
					<span><?php echo esc_html( $user->user_email ); ?></span>
				</a>
				<a class="mdo-acc-tile" href="<?php echo esc_url( wc_get_cart_url() ); ?>">
					<strong>Offerte aanvragen</strong>
					<span>Leg producten in je winkelwagen en kies Offerte aanvragen</span>
				</a>
			</div>
		</div>
		<?php
	}
}
