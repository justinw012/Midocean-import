<?php
/**
 * Bestelscherm: blok "Midocean" met per regel de gegevens die Midocean nodig heeft
 * (artikelnummer, aantal, positie- en techniekcodes, formaat, kleuren, logo).
 * Automatisch doorsturen volgt zodra de Order API-specificatie van Midocean verwerkt is.
 */

defined( 'ABSPATH' ) || exit;

class MDO_Order {

	/** PDF en EPS bij een SVG-vectorbestand (Midocean en drukkers willen liever PDF/EPS/AI). URL's per extensie. */
	private static function vec_files( $url ) {
		if ( ! $url || ! class_exists( 'MDO_Vector' ) ) {
			return array();
		}
		$up   = MDO_Settings::upload_dir();
		$rel  = preg_replace( '#^.*?/logos/#', 'logos/', (string) $url );
		if ( ! preg_match( '#^logos/\d{6}/[a-f0-9]{32}\.svg$#', $rel ) ) {
			return array();
		}
		$made = MDO_Vector::ensure( $up['base'] . $rel );
		$out  = array();
		foreach ( $made as $ext => $f ) {
			$out[ $ext ] = $up['url'] . $rel . '.' . $ext;
		}
		return $out;
	}

	public static function init() {
		add_action( 'add_meta_boxes', array( __CLASS__, 'add_box' ) );
	}

	public static function add_box() {
		$screens = array( 'shop_order' );
		if ( function_exists( 'wc_get_page_screen_id' ) ) {
			$screens[] = wc_get_page_screen_id( 'shop-order' );
		}
		foreach ( array_unique( $screens ) as $screen ) {
			add_meta_box( 'mdo-order', 'Midocean', array( __CLASS__, 'render' ), $screen, 'normal', 'high' );
		}
	}

	/** Alle Midocean-regels van een bestelling, als leesbare tekst en als gestructureerde data. */
	public static function lines( $order ) {
		$out = array();
		foreach ( $order->get_items() as $item ) {
			$cfg = $item->get_meta( '_mdo_config' );
			if ( ! is_array( $cfg ) ) {
				continue;
			}
			$product = $item->get_product();
			$prints  = array();
			foreach ( (array) $cfg['prints'] as $p ) {
				$prints[] = array(
					'face'     => $p['face'],
					'position' => $p['position'],
					'tech'     => $p['tech'],
					'techname' => $p['techname'],
					'colours'  => $p['full'] ? 'full colour' : (int) $p['colours'],
					'size'     => $p['w'] . ' × ' . $p['h'] . ' mm' . ( ! empty( $p['rot'] ) ? ' (' . $p['rot'] . '° gedraaid)' : '' ) . ( MDO_Cart::align_text( $p ) ? ', ' . MDO_Cart::align_text( $p ) : '' ),
					'mode'     => $p['mode'],
					'text'     => $p['text'],
					'font'     => isset( MDO_Cart::FONTS[ $p['font'] ] ) ? MDO_Cart::FONTS[ $p['font'] ] : $p['font'],
					'ink'      => $p['ink'] ?? '',
					'pms'      => $p['pms'] ?? '',
					'logo'     => $item->get_meta( '_mdo_logo_' . sanitize_key( $p['position'] ) ),
					'logo_orig' => $item->get_meta( '_mdo_logoorig_' . sanitize_key( $p['position'] ) ),
					'logo_vec'  => $item->get_meta( '_mdo_logovec_' . sanitize_key( $p['position'] ) ),
					'logo_vfx'  => self::vec_files( $item->get_meta( '_mdo_logovec_' . sanitize_key( $p['position'] ) ) ),
					'edits'     => (string) ( $p['logo_edits'] ?? '' ),
					'logoname' => $p['logoname'] ?? '',
				);
			}
			$out[] = array(
				'name'   => $item->get_name(),
				'sku'    => $product ? $product->get_sku() : '',
				'sizes'  => $cfg['sizes'] ?? array(),
				'qty'    => $item->get_quantity(),
				'prints' => $prints,
				'note'   => $cfg['note'] ?? '',
			);
		}
		return $out;
	}

	public static function as_text( array $lines ) {
		$t = array();
		foreach ( $lines as $l ) {
			if ( ! empty( $l['sizes'] ) ) {
				// Kleding: één regel per maat (eigen artikelnummer), de bedrukking geldt voor allemaal.
				$t[] = $l['name'] . ' – totaal ' . $l['qty'] . ' stuks:';
				foreach ( $l['sizes'] as $sz ) {
					$t[] = '  ' . $sz['sku'] . ' × ' . $sz['qty'] . ' (maat ' . $sz['size'] . ')';
				}
			} else {
				$t[] = $l['sku'] . ' × ' . $l['qty'] . ' (' . $l['name'] . ')';
			}
			if ( ! $l['prints'] ) {
				$t[] = '  Blanco';
			}
			foreach ( $l['prints'] as $p ) {
				$t[] = '  ' . $p['face'] . ' – positie ' . $p['position'] . ', techniek ' . $p['tech'] . ' (' . $p['techname'] . '), ' . $p['colours'] . ( is_int( $p['colours'] ) ? ' kleur(en)' : '' ) . ', ' . $p['size'];
				if ( 'text' === $p['mode'] ) {
					$t[] = '    Tekst: "' . $p['text'] . '", lettertype ' . $p['font'] . ( $p['ink'] ? ', kleur ' . $p['ink'] : '' ) . ( $p['pms'] ? ', PMS ' . $p['pms'] : '' );
				} else {
					$t[] = '    Logo: ' . ( $p['logo'] ? $p['logo'] : 'nog niet aangeleverd' ) . ( $p['pms'] ? ', PMS ' . $p['pms'] : '' );
					foreach ( self::vec_files( $p['logo'] ) as $ext => $u ) {
						$t[] = '    Logo als ' . strtoupper( $ext ) . ': ' . $u;
					}
					if ( ! empty( $p['logo_vec'] ) ) {
						$t[] = '    Vectorbestand (SVG): ' . $p['logo_vec'];
						foreach ( $p['logo_vfx'] as $ext => $u ) {
							$t[] = '    Vectorbestand (' . strtoupper( $ext ) . '): ' . $u;
						}
					}
					if ( ! empty( $p['logo_orig'] ) ) {
						$t[] = '    Aangepast door klant: ' . ( $p['edits'] ? $p['edits'] : 'ja' ) . '. Origineel: ' . $p['logo_orig'];
					}
				}
			}
			if ( $l['note'] ) {
				$t[] = '  Opmerking klant: ' . $l['note'];
			}
			$t[] = '';
		}
		return trim( implode( "\n", $t ) );
	}

	public static function render( $post_or_order ) {
		$order = ( $post_or_order instanceof WC_Order ) ? $post_or_order : wc_get_order( $post_or_order->ID );
		if ( ! $order ) {
			return;
		}
		$lines = self::lines( $order );
		if ( ! $lines ) {
			echo '<p>Geen Midocean-producten met bedrukking in deze bestelling.</p>';
			return;
		}
		echo '<table class="widefat striped"><thead><tr><th>Artikel</th><th>Aantal</th><th>Bedrukking (Midocean-codes)</th><th>Ontwerp</th></tr></thead><tbody>';
		foreach ( $lines as $l ) {
			$skus = $l['sizes'] ? implode( '<br>', array_map( function ( $s ) {
				return esc_html( $s['sku'] . ' × ' . $s['qty'] . ' (' . $s['size'] . ')' );
			}, $l['sizes'] ) ) : esc_html( $l['sku'] );
			echo '<tr><td><strong>' . $skus . '</strong><br>' . esc_html( $l['name'] ) . '</td><td>' . (int) $l['qty'] . '</td><td>'; // phpcs:ignore
			if ( ! $l['prints'] ) {
				echo 'Blanco';
			}
			foreach ( $l['prints'] as $p ) {
				echo '<div style="margin-bottom:6px"><strong>' . esc_html( $p['face'] ) . '</strong>: positie <code>' . esc_html( $p['position'] ) . '</code>, techniek <code>' . esc_html( $p['tech'] ) . '</code> (' . esc_html( $p['techname'] ) . '), ' . esc_html( (string) $p['colours'] ) . ( is_int( $p['colours'] ) ? ' kleur(en)' : '' ) . ', ' . esc_html( $p['size'] ) . '</div>';
			}
			echo '</td><td>';
			foreach ( $l['prints'] as $p ) {
				if ( 'text' === $p['mode'] ) {
					echo '<div style="margin-bottom:6px">Tekst “' . esc_html( $p['text'] ) . '”, ' . esc_html( $p['font'] ) . ( $p['ink'] ? ', <span style="display:inline-block;width:10px;height:10px;border-radius:50%;background:' . esc_attr( $p['ink'] ) . ';border:1px solid #ccc"></span> ' . esc_html( $p['ink'] ) : '' ) . ( $p['pms'] ? ', PMS ' . esc_html( $p['pms'] ) : '' ) . '</div>';
				} elseif ( $p['logo'] ) {
					echo '<div style="margin-bottom:6px"><a href="' . esc_url( $p['logo'] ) . '" target="_blank" rel="noopener">Logo downloaden</a>' . ( $p['pms'] ? ', PMS ' . esc_html( $p['pms'] ) : '' );
					foreach ( self::vec_files( $p['logo'] ) as $ext => $u ) {
						echo ' · <a href="' . esc_url( $u ) . '" target="_blank" rel="noopener" download>als ' . esc_html( strtoupper( $ext ) ) . '</a>';
					}
					if ( ! empty( $p['logo_vec'] ) ) {
						echo '<br>Vectorbestand downloaden: ';
						foreach ( $p['logo_vfx'] as $ext => $u ) {
							echo '<a href="' . esc_url( $u ) . '" target="_blank" rel="noopener" download>' . esc_html( strtoupper( $ext ) ) . '</a> · ';
						}
						echo '<a href="' . esc_url( $p['logo_vec'] ) . '" target="_blank" rel="noopener" download>SVG</a>';
					}
					if ( ! empty( $p['logo_orig'] ) ) {
						echo '<br><span style="color:#6123E0">Aangepast door klant: ' . esc_html( $p['edits'] ? $p['edits'] : 'ja' ) . '</span> · <a href="' . esc_url( $p['logo_orig'] ) . '" target="_blank" rel="noopener">origineel downloaden</a>';
					}
					echo '</div>';
				} else {
					echo '<div style="margin-bottom:6px;color:#B54708">Logo nog niet aangeleverd</div>';
				}
			}
			if ( $l['note'] ) {
				echo '<div><em>Opmerking: ' . esc_html( $l['note'] ) . '</em></div>';
			}
			echo '</td></tr>';
		}
		echo '</tbody></table>';
		echo '<p style="margin-top:10px"><label for="mdo-copy"><strong>Om over te nemen in Midocean</strong></label></p>';
		echo '<textarea id="mdo-copy" readonly rows="6" style="width:100%;font-family:monospace;font-size:12px">' . esc_textarea( self::as_text( $lines ) ) . '</textarea>';
		echo '<p><button type="button" class="button" onclick="var t=document.getElementById(\'mdo-copy\');t.select();navigator.clipboard&&navigator.clipboard.writeText(t.value);this.textContent=\'Gekopieerd\';">Kopiëren</button> ';
		echo '<button type="button" class="button button-primary" disabled title="Volgt zodra de Order API van Midocean is ingericht">Doorsturen naar Midocean</button></p>';
	}
}
