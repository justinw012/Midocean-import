<?php
/**
 * Midocean-orderstatus per bestelling: ordernummer invullen, "Status ophalen" via de Order Details API
 * (GET /gateway/order/2.1/detail?order_number=...), resultaat bewaren en tonen in de bestelling en het overzicht.
 */
defined( 'ABSPATH' ) || exit;

class MDO_MoStatus {
	const NUM  = '_mdo_mo_number';
	const DATA = '_mdo_mo_data';

	public static function init() {
		add_action( 'add_meta_boxes', array( __CLASS__, 'add_box' ) );
		add_action( 'wp_ajax_mdo_mo_status', array( __CLASS__, 'ajax' ) );
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 66 );
		add_action( 'admin_post_mdo_mo_refresh', array( __CLASS__, 'refresh' ) );
		add_filter( 'manage_woocommerce_page_wc-orders_columns', array( __CLASS__, 'col' ) );
		add_filter( 'manage_edit-shop_order_columns', array( __CLASS__, 'col' ) );
		add_action( 'manage_woocommerce_page_wc-orders_custom_column', array( __CLASS__, 'col_html' ), 10, 2 );
		add_action( 'manage_shop_order_posts_custom_column', array( __CLASS__, 'col_html' ), 10, 2 );
	}

	public static function add_box() {
		$screens = array( 'shop_order' );
		if ( function_exists( 'wc_get_page_screen_id' ) ) {
			$screens[] = wc_get_page_screen_id( 'shop-order' );
		}
		foreach ( array_unique( $screens ) as $screen ) {
			add_meta_box( 'mdo-mostatus', 'Midocean-status', array( __CLASS__, 'render' ), $screen, 'normal', 'high' );
		}
	}

	private static function find( $j, $key ) {
		if ( ! is_array( $j ) ) {
			return null;
		}
		if ( isset( $j[ $key ] ) ) {
			return $j[ $key ];
		}
		foreach ( $j as $v ) {
			$r = self::find( $v, $key );
			if ( null !== $r ) {
				return $r;
			}
		}
		return null;
	}

	/** Haalt de status op en bewaart een compacte versie. Geeft array of WP_Error. */
	public static function request( $number ) {
		$key = MDO_Settings::get( 'api_key' );
		if ( ! $key ) {
			return new WP_Error( 'mdo', 'Geen API-sleutel ingesteld.' );
		}
		$number = preg_replace( '/[^0-9A-Za-z\-]/', '', (string) $number );
		if ( '' === $number ) {
			return new WP_Error( 'mdo', 'Vul het Midocean-ordernummer in.' );
		}
		$res = wp_remote_get( add_query_arg( 'order_number', rawurlencode( $number ), MDO_API::BASE . '/gateway/order/2.1/detail' ), array(
			'timeout' => 30,
			'headers' => array( 'x-Gateway-APIKey' => $key, 'Accept' => 'application/json' ),
		) );
		if ( is_wp_error( $res ) ) {
			return new WP_Error( 'mdo', 'Verbinding met Midocean mislukt.' );
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		$body = json_decode( wp_remote_retrieve_body( $res ), true );
		if ( 200 !== $code || ! is_array( $body ) ) {
			$txt = is_array( $body ) ? wp_json_encode( $body ) : wp_remote_retrieve_body( $res );
			return new WP_Error( 'mdo', 'Midocean gaf status ' . $code . '. ' . mb_substr( wp_strip_all_tags( (string) $txt ), 0, 200 ) );
		}
		$h = self::find( $body, 'order_header' );
		if ( ! is_array( $h ) || ( isset( $h['order_found'] ) && 'false' === strtolower( (string) $h['order_found'] ) ) ) {
			$info = array();
			foreach ( array( 'order_found', 'message', 'error', 'description', 'errorMessage', 'status' ) as $k ) {
				$v = self::find( $body, $k );
				if ( is_scalar( $v ) && '' !== (string) $v ) {
					$info[] = $k . '=' . mb_substr( wp_strip_all_tags( (string) $v ), 0, 120 );
				}
			}
			return new WP_Error( 'mdo', 'Midocean kent dit ordernummer ("' . $number . '") niet voor jouw account.' . ( $info ? ' Antwoord van Midocean: ' . implode( ', ', $info ) . '.' : ' Antwoord zonder orderkop.' ) );
		}
		$lines = array();
		foreach ( (array) self::find( $body, 'order_lines' ) as $l ) {
			if ( ! is_array( $l ) ) {
				continue;
			}
			$lines[] = array(
				'code'     => (string) ( $l['master_code'] ?? '' ),
				'qty'      => (string) ( $l['quantity'] ?? '' ),
				'ship'     => (string) ( $l['shipping_status'] ?? '' ),
				'date'     => (string) ( $l['shipping_date'] ?? '' ),
				'fwd'      => (string) ( $l['forwarder'] ?? '' ),
				'track'    => (string) ( $l['tracking_number'] ?? '' ),
				'turl'     => (string) ( $l['tracking_url'] ?? '' ),
				'proof'    => (string) ( $l['proof_status'] ?? '' ),
				'proofurl' => (string) ( $l['proof_url'] ?? '' ),
			);
		}
		$data = array(
			'time'   => time(),
			'number' => $number,
			'status' => (string) ( $h['order_status'] ?? '' ),
			'date'   => (string) ( $h['order_date'] ?? '' ),
			'po'     => (string) ( $h['po_number'] ?? '' ),
			'cur'    => (string) ( $h['currency'] ?? 'EUR' ),
			'items'  => (string) ( $h['total_item_price'] ?? '' ),
			'print'  => (string) ( $h['total_print_costs'] ?? '' ),
			'freight' => (string) ( $h['freight_charge'] ?? '' ),
			'net'    => (string) ( $h['total_net_price'] ?? '' ),
			'service' => (string) ( $h['delivery_service'] ?? '' ),
			'lines'  => $lines,
		);
		return $data;
	}

	public static function fetch( $order, $number ) {
		$data = self::request( $number );
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		$order->update_meta_data( self::NUM, $data['number'] );
		$order->update_meta_data( self::DATA, $data );
		$order->save();
		return $data;
	}

	// ---------- menu "Midocean" ----------

	public static function menu() {
		add_menu_page( 'Midocean', 'Midocean', 'manage_woocommerce', 'mdo-midocean', array( __CLASS__, 'page' ), 'dashicons-airplane', 6 );
	}

	public static function refresh() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( 'Geen toegang' );
		}
		check_admin_referer( 'mdo_mo_refresh' );
		$do    = sanitize_key( $_POST['do'] ?? '' ); // phpcs:ignore
		$extra = (array) get_option( 'mdo_mo_extra', array() );
		$err   = '';
		$n     = 0;
		if ( 'add' === $do ) {
			$d = self::request( sanitize_text_field( wp_unslash( $_POST['number'] ?? '' ) ) ); // phpcs:ignore
			if ( is_wp_error( $d ) ) {
				$err = $d->get_error_message();
			} else {
				$extra[ $d['number'] ] = $d;
				update_option( 'mdo_mo_extra', $extra, false );
				$n++;
			}
		} elseif ( 'remove' === $do ) {
			unset( $extra[ sanitize_text_field( wp_unslash( $_POST['number'] ?? '' ) ) ] ); // phpcs:ignore
			update_option( 'mdo_mo_extra', $extra, false );
		} else {
			$only = 'all' === $do ? '' : sanitize_text_field( wp_unslash( $_POST['number'] ?? '' ) ); // phpcs:ignore
			foreach ( self::linked() as $o ) {
				$num = (string) $o->get_meta( self::NUM );
				if ( ( $only && $only !== $num ) || ( 'one' !== $do && 'all' !== $do ) ) {
					continue;
				}
				$r = self::fetch( $o, $num );
				if ( is_wp_error( $r ) ) {
					$err = $r->get_error_message();
					break;
				}
				$n++;
			}
			if ( 'all' === $do || 'one' === $do ) {
				foreach ( array_keys( $extra ) as $k ) {
					if ( $only && $only !== (string) $k ) {
						continue;
					}
					$r = self::request( (string) $k );
					if ( ! is_wp_error( $r ) ) {
						$extra[ $k ] = $r;
						$n++;
					}
				}
				update_option( 'mdo_mo_extra', $extra, false );
			}
		}
		wp_safe_redirect( add_query_arg( array( 'page' => 'mdo-midocean', 'done' => $n, 'err' => rawurlencode( $err ) ), admin_url( 'admin.php' ) ) );
		exit;
	}

	/** Bestellingen met een Midocean-ordernummer. */
	private static function linked() {
		return wc_get_orders( array( 'limit' => 200, 'orderby' => 'date', 'order' => 'DESC', 'meta_key' => self::NUM, 'meta_compare' => 'EXISTS', 'status' => array_keys( wc_get_order_statuses() ) ) ); // phpcs:ignore
	}

	public static function page() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$act = esc_url( admin_url( 'admin-post.php' ) );
		$nf  = wp_nonce_field( 'mdo_mo_refresh', '_wpnonce', true, false );
		echo '<div class="wrap"><h1>Midocean</h1><p>Status van je bestellingen bij Midocean. Het ordernummer vul je in bij de bestelling (blok "Midocean-status"), of voeg hieronder een los ordernummer toe.</p>';
		if ( ! empty( $_GET['err'] ) ) { // phpcs:ignore
			echo '<div class="notice notice-error"><p>' . esc_html( rawurldecode( wp_unslash( $_GET['err'] ) ) ) . '</p></div>'; // phpcs:ignore
		} elseif ( isset( $_GET['done'] ) ) { // phpcs:ignore
			echo '<div class="notice notice-success"><p>' . (int) $_GET['done'] . ' bijgewerkt.</p></div>'; // phpcs:ignore
		}
		echo '<form method="post" action="' . $act . '" style="margin:10px 0;display:flex;gap:8px;align-items:center"><input type="hidden" name="action" value="mdo_mo_refresh">' . $nf . // phpcs:ignore
			'<input type="text" name="number" placeholder="Midocean-ordernummer" style="width:200px"><button class="button" name="do" value="add">Toevoegen en ophalen</button>' .
			'<button class="button button-primary" name="do" value="all">Alles vernieuwen</button></form>';
		$rows = array();
		foreach ( self::linked() as $o ) {
			$d = $o->get_meta( self::DATA );
			$rows[] = array( 'order' => $o, 'num' => (string) $o->get_meta( self::NUM ), 'd' => is_array( $d ) ? $d : array() );
		}
		foreach ( (array) get_option( 'mdo_mo_extra', array() ) as $k => $d ) {
			$rows[] = array( 'order' => null, 'num' => (string) $k, 'd' => (array) $d );
		}
		echo '<table class="widefat striped"><thead><tr><th>Bestelling</th><th>Midocean-nr</th><th>Status</th><th>Verzending / track &amp; trace</th><th>Proef</th><th>Inkoop (excl. btw)</th><th>Opgehaald</th><th></th></tr></thead><tbody>';
		if ( ! $rows ) {
			echo '<tr><td colspan="8">Nog geen Midocean-bestellingen gekoppeld.</td></tr>';
		}
		foreach ( $rows as $r ) {
			$d   = $r['d'];
			$o   = $r['order'];
			$cur = ( $d['cur'] ?? '' ) ?: 'EUR';
			$ship = array();
			$proof = array();
			foreach ( (array) ( $d['lines'] ?? array() ) as $l ) {
				$tr = $l['track'] ? ( $l['turl'] ? '<a href="' . esc_url( $l['turl'] ) . '" target="_blank" rel="noopener">' . esc_html( $l['track'] ) . '</a>' : esc_html( $l['track'] ) ) : '';
				$ship[] = esc_html( $l['code'] . ': ' . self::label( $l['ship'] ) ) . ( $l['date'] ? ' ' . esc_html( $l['date'] ) : '' ) . ( $tr ? ' · ' . esc_html( $l['fwd'] ) . ' ' . $tr : '' );
				if ( $l['proof'] ) {
					$proof[] = esc_html( self::label( $l['proof'] ) ) . ( $l['proofurl'] ? ' · <a href="' . esc_url( $l['proofurl'] ) . '" target="_blank" rel="noopener">bekijk</a>' : '' );
				}
			}
			echo '<tr><td>' . ( $o ? '<a href="' . esc_url( $o->get_edit_order_url() ) . '">#' . esc_html( $o->get_order_number() ) . '</a> ' . esc_html( trim( $o->get_billing_first_name() . ' ' . $o->get_billing_last_name() ) ) : '<em>los ordernummer</em>' ) . '</td><td>' . esc_html( $r['num'] ) . '</td><td><strong>' . esc_html( self::label( $d['status'] ?? '' ) ?: '–' ) . '</strong></td><td>' . ( $ship ? implode( '<br>', $ship ) : '–' ) . '</td><td>' . ( $proof ? implode( '<br>', $proof ) : '–' ) . '</td><td>' . ( ! empty( $d['net'] ) ? self::money( $d['net'], $cur ) : '–' ) . '</td><td>' . ( ! empty( $d['time'] ) ? esc_html( date_i18n( 'j M H:i', (int) $d['time'] ) ) : '–' ) . '</td><td>' . // phpcs:ignore
				'<form method="post" action="' . $act . '" style="display:inline"><input type="hidden" name="action" value="mdo_mo_refresh"><input type="hidden" name="number" value="' . esc_attr( $r['num'] ) . '">' . $nf . '<button class="button button-small" name="do" value="one">Vernieuwen</button>' . ( $o ? '' : ' <button class="button button-small" name="do" value="remove">Weg</button>' ) . '</form></td></tr>'; // phpcs:ignore
		}
		echo '</tbody></table></div>';
	}

	public static function ajax() {
		check_ajax_referer( 'mdo_mo_status', 'nonce' );
		if ( ! current_user_can( 'edit_shop_orders' ) ) {
			wp_send_json_error( 'Geen toegang' );
		}
		$order = wc_get_order( absint( $_POST['order'] ?? 0 ) ); // phpcs:ignore
		if ( ! $order ) {
			wp_send_json_error( 'Bestelling niet gevonden.' );
		}
		$d = self::fetch( $order, sanitize_text_field( wp_unslash( $_POST['number'] ?? '' ) ) ); // phpcs:ignore
		if ( is_wp_error( $d ) ) {
			wp_send_json_error( $d->get_error_message() );
		}
		wp_send_json_success();
	}

	private static function label( $s ) {
		$map = array( 'OPEN' => 'Open', 'COMPLETED' => 'Afgerond', 'CLOSED' => 'Gesloten', 'CANCELLED' => 'Geannuleerd', 'SHIPPED' => 'Verzonden', 'INPROGRESS' => 'Proef in bewerking', 'ARTWORKREQUIRED' => 'Artwork nodig', 'WAITINGAPPROVAL' => 'Proef wacht op jouw akkoord', 'APPROVED' => 'Proef goedgekeurd' );
		$k   = strtoupper( (string) $s );
		return $map[ $k ] ?? (string) $s;
	}

	private static function money( $v, $cur ) {
		return '' === $v ? '–' : esc_html( ( 'EUR' === $cur ? '€ ' : $cur . ' ' ) . number_format( (float) $v, 2, ',', '.' ) );
	}

	public static function render( $post_or_order ) {
		$order = ( $post_or_order instanceof WC_Order ) ? $post_or_order : wc_get_order( $post_or_order->ID );
		if ( ! $order ) {
			return;
		}
		$d   = $order->get_meta( self::DATA );
		$num = (string) $order->get_meta( self::NUM );
		echo '<div class="mdo-mos" data-order="' . (int) $order->get_id() . '" data-nonce="' . esc_attr( wp_create_nonce( 'mdo_mo_status' ) ) . '">';
		echo '<p style="display:flex;gap:8px;align-items:center;flex-wrap:wrap"><label>Midocean-ordernummer <input type="text" class="mdo-mos-num" value="' . esc_attr( $num ) . '" style="width:150px" placeholder="bijv. 519385116"></label>' .
			'<button type="button" class="button button-primary mdo-mos-go">Status ophalen</button> <span class="mdo-mos-msg"></span></p>';
		if ( is_array( $d ) && $d ) {
			$cur = $d['cur'] ?: 'EUR';
			echo '<p><strong>Status: ' . esc_html( self::label( $d['status'] ) ) . '</strong>' . ( $d['date'] ? ' · besteld ' . esc_html( $d['date'] ) : '' ) . ( $d['service'] ? ' · ' . esc_html( $d['service'] ) : '' ) . ( $d['po'] ? ' · referentie ' . esc_html( $d['po'] ) : '' ) . '<br><span class="description">Laatst opgehaald ' . esc_html( date_i18n( 'j M Y H:i', (int) $d['time'] ) ) . '</span></p>';
			echo '<table class="widefat striped" style="margin-bottom:8px"><thead><tr><th>Artikel</th><th>Aantal</th><th>Verzending</th><th>Proef</th></tr></thead><tbody>';
			foreach ( $d['lines'] as $l ) {
				$tr = $l['track'] ? ( $l['turl'] ? '<a href="' . esc_url( $l['turl'] ) . '" target="_blank" rel="noopener">' . esc_html( $l['track'] ) . '</a>' : esc_html( $l['track'] ) ) : '';
				echo '<tr><td>' . esc_html( $l['code'] ) . '</td><td>' . esc_html( $l['qty'] ) . '</td><td>' . esc_html( self::label( $l['ship'] ) ) . ( $l['date'] ? ' · ' . esc_html( $l['date'] ) : '' ) . ( $l['fwd'] ? '<br>' . esc_html( $l['fwd'] ) . ( $tr ? ' ' . $tr : '' ) : ( $tr ? '<br>' . $tr : '' ) ) . '</td><td>' . ( $l['proof'] ? esc_html( self::label( $l['proof'] ) ) : '–' ) . ( $l['proofurl'] ? ' · <a href="' . esc_url( $l['proofurl'] ) . '" target="_blank" rel="noopener">proef bekijken</a>' : '' ) . '</td></tr>';
			}
			echo '</tbody></table>';
			echo '<p>Inkoop Midocean (excl. btw): artikelen ' . self::money( $d['items'], $cur ) . ' · bedrukking ' . self::money( $d['print'], $cur ) . ' · verzending ' . self::money( $d['freight'], $cur ) . ' · totaal <strong>' . self::money( $d['net'], $cur ) . '</strong></p>'; // phpcs:ignore
		}
		echo '</div>';
		?>
		<script>
		(function(){
			if(window.mdoMos){return;}window.mdoMos=1;
			document.addEventListener('click',function(e){
				var b=e.target.closest&&e.target.closest('.mdo-mos-go');if(!b)return;
				var w=b.closest('.mdo-mos'),m=w.querySelector('.mdo-mos-msg'),fd=new FormData();
				fd.append('action','mdo_mo_status');fd.append('nonce',w.dataset.nonce);fd.append('order',w.dataset.order);fd.append('number',w.querySelector('.mdo-mos-num').value);
				m.textContent='Bezig…';
				fetch(window.ajaxurl,{method:'POST',body:fd,credentials:'same-origin'}).then(function(r){return r.json();}).then(function(r){
					if(r&&r.success){m.textContent='Opgehaald, pagina wordt ververst…';location.reload();}else{m.textContent=(r&&r.data)||'Mislukt.';}
				}).catch(function(){m.textContent='Mislukt.';});
			});
		})();
		</script>
		<?php
	}

	public static function col( $cols ) {
		$out = array();
		foreach ( $cols as $k => $v ) {
			$out[ $k ] = $v;
			if ( 'order_status' === $k ) {
				$out['mdo_mo'] = 'Midocean';
			}
		}
		if ( ! isset( $out['mdo_mo'] ) ) {
			$out['mdo_mo'] = 'Midocean';
		}
		return $out;
	}

	public static function col_html( $column, $order_or_id ) {
		if ( 'mdo_mo' !== $column ) {
			return;
		}
		$order = ( $order_or_id instanceof WC_Order ) ? $order_or_id : wc_get_order( $order_or_id );
		$d     = $order ? $order->get_meta( self::DATA ) : null;
		if ( ! is_array( $d ) || ! $d ) {
			echo '<span style="color:#999">–</span>';
			return;
		}
		$ship = '';
		foreach ( $d['lines'] as $l ) {
			if ( $l['ship'] && 'SHIPPED' === strtoupper( $l['ship'] ) ) {
				$ship = 'verzonden';
			}
		}
		echo esc_html( self::label( $d['status'] ) ) . ( $ship ? '<br><small>' . esc_html( $ship ) . '</small>' : '' ); // phpcs:ignore
	}
}
