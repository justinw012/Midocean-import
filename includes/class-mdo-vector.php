<?php
/**
 * Vectorbestand (SVG uit de logo-editor) omzetten naar PDF en EPS, zonder extra software.
 * Leest alleen de eenvoudige paden die de editor maakt (M, L, Q, Z met een vulkleur) en schrijft die als echte
 * vectorpaden weg. Drukkers (ook Midocean) werken liever met PDF/EPS/AI dan met SVG.
 */
defined( 'ABSPATH' ) || exit;

class MDO_Vector {

	/** Langste zijde van de tekening in de PDF/EPS, in punten (200 mm). */
	const SIZE = 566.93;

	/**
	 * Maakt naast $svg_file een .pdf en .eps (als die er nog niet zijn). Geeft array( 'pdf' => pad, 'eps' => pad ) terug, of leeg.
	 */
	public static function ensure( $svg_file ) {
		if ( ! is_file( $svg_file ) || ! preg_match( '/\.svg$/i', $svg_file ) ) {
			return array();
		}
		$out = array( 'pdf' => $svg_file . '.pdf', 'eps' => $svg_file . '.eps' );
		if ( is_file( $out['pdf'] ) && is_file( $out['eps'] ) ) {
			return $out;
		}
		$shapes = self::parse( (string) file_get_contents( $svg_file ) ); // phpcs:ignore
		if ( ! $shapes ) {
			return array();
		}
		file_put_contents( $out['pdf'], self::pdf( $shapes ) ); // phpcs:ignore
		file_put_contents( $out['eps'], self::eps( $shapes ) ); // phpcs:ignore
		return $out;
	}

	/** Paden uit de SVG: array( 'w', 'h', 'paths' => array( array( rgb, ops ) ) ). Coördinaten al geschaald en gespiegeld (y omhoog). */
	private static function parse( $svg ) {
		if ( ! preg_match( '/viewBox="\s*([-\d.]+)[\s,]+([-\d.]+)[\s,]+([\d.]+)[\s,]+([\d.]+)\s*"/i', $svg, $vb ) ) {
			return null;
		}
		$vw = (float) $vb[3];
		$vh = (float) $vb[4];
		if ( $vw <= 0 || $vh <= 0 ) {
			return null;
		}
		$k = self::SIZE / max( $vw, $vh );
		$W = $vw * $k;
		$H = $vh * $k;
		$paths = array();
		preg_match_all( '/<path\b([^>]*)>/i', $svg, $m );
		foreach ( $m[1] as $attr ) {
			if ( preg_match( '/opacity="0(\.0+)?"/', $attr ) || ! preg_match( '/\sd="([^"]+)"/', $attr, $d ) ) {
				continue;
			}
			$rgb = array( 0, 0, 0 );
			if ( preg_match( '/fill="rgb\((\d+),\s*(\d+),\s*(\d+)\)"/', $attr, $f ) ) {
				$rgb = array( (int) $f[1], (int) $f[2], (int) $f[3] );
			} elseif ( preg_match( '/fill="#([0-9a-f]{6})"/i', $attr, $f ) ) {
				$rgb = array( hexdec( substr( $f[1], 0, 2 ) ), hexdec( substr( $f[1], 2, 2 ) ), hexdec( substr( $f[1], 4, 2 ) ) );
			} elseif ( preg_match( '/fill="none"/', $attr ) ) {
				continue;
			}
			preg_match_all( '/[MLQZ]|-?[\d.]+(?:e-?\d+)?/i', $d[1], $tk );
			$t = $tk[0];
			$ops = array();
			$cx = 0;
			$cy = 0;
			$X = function ( $v ) use ( $k ) { return (float) $v * $k; };
			$Y = function ( $v ) use ( $k, $H ) { return $H - (float) $v * $k; };
			for ( $i = 0, $n = count( $t ); $i < $n; ) {
				$c = strtoupper( $t[ $i++ ] );
				if ( 'M' === $c || 'L' === $c ) {
					$cx = $X( $t[ $i ] ?? 0 );
					$cy = $Y( $t[ $i + 1 ] ?? 0 );
					$i += 2;
					$ops[] = array( $c, $cx, $cy );
				} elseif ( 'Q' === $c ) {
					$qx = $X( $t[ $i ] ?? 0 );
					$qy = $Y( $t[ $i + 1 ] ?? 0 );
					$x  = $X( $t[ $i + 2 ] ?? 0 );
					$y  = $Y( $t[ $i + 3 ] ?? 0 );
					$i += 4;
					// Kwadratische curve als kubische (zelfde vorm).
					$ops[] = array( 'C', $cx + 2 / 3 * ( $qx - $cx ), $cy + 2 / 3 * ( $qy - $cy ), $x + 2 / 3 * ( $qx - $x ), $y + 2 / 3 * ( $qy - $y ), $x, $y );
					$cx = $x;
					$cy = $y;
				} elseif ( 'Z' === $c ) {
					$ops[] = array( 'Z' );
				}
			}
			if ( $ops ) {
				$paths[] = array( $rgb, $ops );
			}
		}
		return $paths ? array( 'w' => $W, 'h' => $H, 'paths' => $paths ) : null;
	}

	private static function n( $v ) {
		return rtrim( rtrim( number_format( (float) $v, 2, '.', '' ), '0' ), '.' );
	}

	private static function body( $shapes, $ps ) {
		$o = '';
		foreach ( $shapes['paths'] as $p ) {
			list( $rgb, $ops ) = $p;
			$col = self::n( $rgb[0] / 255 ) . ' ' . self::n( $rgb[1] / 255 ) . ' ' . self::n( $rgb[2] / 255 );
			$o  .= $ps ? "newpath\n$col setrgbcolor\n" : "$col rg\n";
			foreach ( $ops as $op ) {
				switch ( $op[0] ) {
					case 'M':
						$o .= self::n( $op[1] ) . ' ' . self::n( $op[2] ) . ( $ps ? " moveto\n" : " m\n" );
						break;
					case 'L':
						$o .= self::n( $op[1] ) . ' ' . self::n( $op[2] ) . ( $ps ? " lineto\n" : " l\n" );
						break;
					case 'C':
						$o .= implode( ' ', array_map( array( __CLASS__, 'n' ), array_slice( $op, 1 ) ) ) . ( $ps ? " curveto\n" : " c\n" );
						break;
					default:
						$o .= $ps ? "closepath\n" : "h\n";
				}
			}
			$o .= $ps ? "fill\n" : "f\n";
		}
		return $o;
	}

	private static function pdf( $shapes ) {
		$w   = self::n( $shapes['w'] );
		$h   = self::n( $shapes['h'] );
		$cs  = self::body( $shapes, false );
		$obj = array(
			'<< /Type /Catalog /Pages 2 0 R >>',
			'<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
			"<< /Type /Page /Parent 2 0 R /MediaBox [0 0 $w $h] /TrimBox [0 0 $w $h] /Contents 4 0 R /Resources << >> >>",
			'<< /Length ' . strlen( $cs ) . " >>\nstream\n" . $cs . "endstream",
			'<< /Producer (PromoFun logo-editor) /Title (Logo) >>',
		);
		$out  = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
		$offs = array();
		foreach ( $obj as $i => $o ) {
			$offs[] = strlen( $out );
			$out   .= ( $i + 1 ) . " 0 obj\n" . $o . "\nendobj\n";
		}
		$x    = strlen( $out );
		$out .= "xref\n0 " . ( count( $obj ) + 1 ) . "\n0000000000 65535 f \n";
		foreach ( $offs as $o ) {
			$out .= sprintf( "%010d 00000 n \n", $o );
		}
		$out .= 'trailer << /Size ' . ( count( $obj ) + 1 ) . " /Root 1 0 R /Info 5 0 R >>\nstartxref\n$x\n%%EOF\n";
		return $out;
	}

	private static function eps( $shapes ) {
		$w = (int) ceil( $shapes['w'] );
		$h = (int) ceil( $shapes['h'] );
		return "%!PS-Adobe-3.0 EPSF-3.0\n%%BoundingBox: 0 0 $w $h\n%%HiResBoundingBox: 0 0 " . self::n( $shapes['w'] ) . ' ' . self::n( $shapes['h'] ) .
			"\n%%Title: Logo\n%%Creator: PromoFun logo-editor\n%%Pages: 1\n%%EndComments\n%%Page: 1 1\ngsave\n" . self::body( $shapes, true ) . "grestore\nshowpage\n%%EOF\n";
	}
}
