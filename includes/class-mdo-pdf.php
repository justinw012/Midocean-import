<?php
/**
 * Kleine PDF-schrijver zonder externe bibliotheek: A4-pagina's met tekst (Helvetica / Helvetica-Bold),
 * lijnen en gevulde rechthoeken. Genoeg voor een nette factuur.
 * Coördinaten in punten, (0,0) linksboven (wordt intern omgerekend).
 */
defined( 'ABSPATH' ) || exit;

class MDO_Pdf {
	const W = 595.28;
	const H = 841.89;

	private $pages = array();
	private $cur   = -1;
	private $imgs  = array(); // [data, w, h]
	private $links = array(); // per pagina: [x, y, w, h, url]

	/** Breedtes van Helvetica (normaal en vet) per teken 32..126, in 1/1000 em. */
	private static $wr = array( 278,278,355,556,556,889,667,191,333,333,389,584,278,333,278,278,556,556,556,556,556,556,556,556,556,556,278,278,584,584,584,556,1015,667,667,722,722,667,611,778,722,278,500,667,556,833,722,778,667,778,722,667,611,722,667,944,667,667,611,278,278,278,469,556,333,556,556,500,556,556,278,556,556,222,222,500,222,833,556,556,556,556,333,500,278,556,500,722,500,500,500,334,260,334,584 );
	private static $wb = array( 278,333,474,556,556,889,722,238,333,333,389,584,278,333,278,278,556,556,556,556,556,556,556,556,556,556,333,333,584,584,584,611,975,722,722,722,722,667,611,778,722,278,556,722,611,833,722,778,667,778,722,667,611,722,667,944,667,667,611,333,278,333,584,556,333,556,611,556,611,556,333,611,611,278,278,556,278,889,611,611,611,611,389,556,333,611,556,778,556,556,500,389,280,389,584 );

	public function add_page() {
		$this->pages[] = '';
		$this->cur     = count( $this->pages ) - 1;
		$this->links[ $this->cur ] = array();
	}

	/** Klikbaar gebied (bijv. een knop) naar een webadres. */
	public function link( $x, $y, $w, $h, $url ) {
		$this->links[ $this->cur ][] = array( $x, $y, $w, $h, $url );
	}

	private function out( $s ) {
		$this->pages[ $this->cur ] .= $s . "\n";
	}

	/** UTF-8 → Windows-1252 (de codering van de standaardlettertypen). */
	private static function enc( $s ) {
		$s = str_replace( array( "\xC2\xA0", '’', '‘', '“', '”' ), array( ' ', "'", "'", '"', '"' ), (string) $s );
		$r = function_exists( 'iconv' ) ? @iconv( 'UTF-8', 'Windows-1252//TRANSLIT', $s ) : false; // phpcs:ignore
		if ( false === $r && function_exists( 'mb_convert_encoding' ) ) {
			$r = mb_convert_encoding( $s, 'Windows-1252', 'UTF-8' );
		}
		return false === $r ? preg_replace( '/[^\x20-\x7E]/', '?', $s ) : $r;
	}

	public static function width( $s, $size, $bold = false ) {
		$t = self::enc( $s );
		$w = 0;
		$n = strlen( $t );
		for ( $i = 0; $i < $n; $i++ ) {
			$c  = ord( $t[ $i ] );
			$w += ( $c >= 32 && $c <= 126 ) ? ( $bold ? self::$wb[ $c - 32 ] : self::$wr[ $c - 32 ] ) : 556;
		}
		return $w * $size / 1000;
	}

	private static function rgb( $hex ) {
		$hex = ltrim( (string) $hex, '#' );
		return sprintf( '%.3F %.3F %.3F', hexdec( substr( $hex, 0, 2 ) ) / 255, hexdec( substr( $hex, 2, 2 ) ) / 255, hexdec( substr( $hex, 4, 2 ) ) / 255 );
	}

	/** Tekst; $align: L, R (x = rechterkant) of C (x = midden). $y = basislijn vanaf boven. */
	public function text( $x, $y, $s, $size = 10, $bold = false, $color = '16181D', $align = 'L' ) {
		if ( '' === (string) $s ) {
			return;
		}
		if ( 'R' === $align ) {
			$x -= self::width( $s, $size, $bold );
		} elseif ( 'C' === $align ) {
			$x -= self::width( $s, $size, $bold ) / 2;
		}
		$t = strtr( self::enc( $s ), array( '\\' => '\\\\', '(' => '\\(', ')' => '\\)', "\r" => '', "\n" => ' ' ) );
		$this->out( sprintf( 'BT %s rg /%s %.2F Tf %.2F %.2F Td (%s) Tj ET', self::rgb( $color ), $bold ? 'F2' : 'F1', $size, $x, self::H - $y, $t ) );
	}

	/** Tekst afbreken op woorden binnen $w punten; geeft de regels terug. */
	public static function wrap( $s, $w, $size, $bold = false ) {
		$lines = array();
		foreach ( preg_split( "/\r?\n/", (string) $s ) as $para ) {
			$line = '';
			foreach ( preg_split( '/\s+/', trim( $para ) ) as $word ) {
				$try = '' === $line ? $word : $line . ' ' . $word;
				if ( '' !== $line && self::width( $try, $size, $bold ) > $w ) {
					$lines[] = $line;
					$line    = $word;
				} else {
					$line = $try;
				}
			}
			$lines[] = $line;
		}
		return $lines;
	}

	public function line( $x1, $y1, $x2, $y2, $color = 'E7E4EE', $w = 0.8 ) {
		$this->out( sprintf( '%s RG %.2F w %.2F %.2F m %.2F %.2F l S', self::rgb( $color ), $w, $x1, self::H - $y1, $x2, self::H - $y2 ) );
	}

	public function rect( $x, $y, $w, $h, $fill ) {
		$this->out( sprintf( '%s rg %.2F %.2F %.2F %.2F re f', self::rgb( $fill ), $x, self::H - $y - $h, $w, $h ) );
	}

	/** Afgeronde rechthoek (vulling en/of rand). */
	public function rrect( $x, $y, $w, $h, $r, $fill = null, $stroke = null, $lw = 0.8 ) {
		$this->out( self::rpath( $x, $y, $w, $h, $r ) . ' ' . ( $fill ? self::rgb( $fill ) . ' rg ' : '' ) . ( $stroke ? self::rgb( $stroke ) . ' RG ' . sprintf( '%.2F w ', $lw ) : '' ) . ( $fill && $stroke ? 'B' : ( $fill ? 'f' : 'S' ) ) );
	}

	private static function rpath( $x, $y, $w, $h, $r ) {
		$k  = 0.5523 * $r;
		$yb = self::H - $y - $h;
		$yt = self::H - $y;
		return sprintf(
			'%.2F %.2F m %.2F %.2F l %.2F %.2F %.2F %.2F %.2F %.2F c %.2F %.2F l %.2F %.2F %.2F %.2F %.2F %.2F c %.2F %.2F l %.2F %.2F %.2F %.2F %.2F %.2F c %.2F %.2F l %.2F %.2F %.2F %.2F %.2F %.2F c h',
			$x + $r, $yb, $x + $w - $r, $yb, $x + $w - $r + $k, $yb, $x + $w, $yb + $r - $k, $x + $w, $yb + $r,
			$x + $w, $yt - $r, $x + $w, $yt - $r + $k, $x + $w - $r + $k, $yt, $x + $w - $r, $yt,
			$x + $r, $yt, $x + $r - $k, $yt, $x, $yt - $r + $k, $x, $yt - $r,
			$x, $yb + $r, $x, $yb + $r - $k, $x + $r - $k, $yb, $x + $r, $yb
		);
	}

	/**
	 * Afbeelding (willekeurig formaat) als jpg op een witte achtergrond, passend in $w x $h (verhouding blijft).
	 * $r > 0: afgeronde hoeken. Geeft false als het niet lukt (geen GD of onleesbaar).
	 */
	public function image( $bytes, $x, $y, $w, $h, $r = 0, $align = 'C', $bg = 'FFFFFF' ) {
		$j = self::to_jpeg( $bytes, (int) max( $w, $h ) * 3, $bg );
		if ( ! $j ) {
			return false;
		}
		$this->imgs[] = $j;
		$n            = count( $this->imgs );
		$sc           = min( $w / $j[1], $h / $j[2] );
		$dw           = $j[1] * $sc;
		$dh           = $j[2] * $sc;
		$dx           = 'L' === $align ? $x : ( 'R' === $align ? $x + $w - $dw : $x + ( $w - $dw ) / 2 );
		$dy           = $y + ( $h - $dh ) / 2;
		$clip         = $r > 0 ? self::rpath( $x, $y, $w, $h, $r ) . ' W n ' : '';
		$this->out( sprintf( 'q %s%.2F 0 0 %.2F %.2F %.2F cm /Im%d Do Q', $clip, $dw, $dh, $dx, self::H - $dy - $dh, $n ) );
		return true;
	}

	private static function to_jpeg( $bytes, $max, $bg = 'FFFFFF' ) {
		if ( ! $bytes || ! function_exists( 'imagecreatefromstring' ) ) {
			return null;
		}
		$im = @imagecreatefromstring( $bytes ); // phpcs:ignore
		if ( ! $im ) {
			return null;
		}
		$w  = imagesx( $im );
		$h  = imagesy( $im );
		$sc = min( 1, $max / max( $w, $h ) );
		$nw = max( 1, (int) round( $w * $sc ) );
		$nh = max( 1, (int) round( $h * $sc ) );
		$out = imagecreatetruecolor( $nw, $nh );
		imagefill( $out, 0, 0, imagecolorallocate( $out, hexdec( substr( $bg, 0, 2 ) ), hexdec( substr( $bg, 2, 2 ) ), hexdec( substr( $bg, 4, 2 ) ) ) );
		imagealphablending( $out, true );
		imagecopyresampled( $out, $im, 0, 0, 0, 0, $nw, $nh, $w, $h );
		ob_start();
		imagejpeg( $out, null, 88 );
		$data = ob_get_clean();
		imagedestroy( $im );
		imagedestroy( $out );
		return array( $data, $nw, $nh );
	}

	public function output() {
		$objs   = array();
		$objs[] = '<< /Type /Catalog /Pages 2 0 R >>';
		$objs[] = ''; // pagina-boom, later
		$objs[] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
		$objs[] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
		$imgref = array();
		foreach ( $this->imgs as $i => $im ) {
			$objs[]   = '<< /Type /XObject /Subtype /Image /Width ' . $im[1] . ' /Height ' . $im[2] . ' /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length ' . strlen( $im[0] ) . " >>\nstream\n" . $im[0] . "\nendstream";
			$imgref[] = '/Im' . ( $i + 1 ) . ' ' . count( $objs ) . ' 0 R';
		}
		$xobj   = $imgref ? ' /XObject << ' . implode( ' ', $imgref ) . ' >>' : '';
		$kids   = array();
		foreach ( $this->pages as $pi => $content ) {
			$annots = array();
			foreach ( $this->links[ $pi ] ?? array() as $ln ) {
				$u        = strtr( (string) $ln[4], array( '\\' => '\\\\', '(' => '\\(', ')' => '\\)' ) );
				$objs[]   = sprintf( '<< /Type /Annot /Subtype /Link /Rect [%.2F %.2F %.2F %.2F] /Border [0 0 0] /A << /S /URI /URI (%s) >> >>', $ln[0], self::H - $ln[1] - $ln[3], $ln[0] + $ln[2], self::H - $ln[1], $u );
				$annots[] = count( $objs ) . ' 0 R';
			}
			$annot = $annots ? ' /Annots [' . implode( ' ', $annots ) . ']' : '';
			$stream = function_exists( 'gzcompress' ) ? gzcompress( $content ) : $content;
			$filter = function_exists( 'gzcompress' ) ? ' /Filter /FlateDecode' : '';
			$objs[] = '<< /Length ' . strlen( $stream ) . $filter . " >>\nstream\n" . $stream . "\nendstream";
			$cid    = count( $objs );
			$objs[] = sprintf( '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2F %.2F] /Resources << /Font << /F1 3 0 R /F2 4 0 R >>%s >> /Contents %d 0 R%s >>', self::W, self::H, $xobj, $cid, $annot );
			$kids[] = count( $objs ) . ' 0 R';
		}
		$objs[1] = '<< /Type /Pages /Kids [' . implode( ' ', $kids ) . '] /Count ' . count( $kids ) . ' >>';
		$pdf     = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
		$offs    = array();
		foreach ( $objs as $i => $o ) {
			$offs[] = strlen( $pdf );
			$pdf   .= ( $i + 1 ) . " 0 obj\n" . $o . "\nendobj\n";
		}
		$xref = strlen( $pdf );
		$pdf .= 'xref' . "\n0 " . ( count( $objs ) + 1 ) . "\n0000000000 65535 f \n";
		foreach ( $offs as $o ) {
			$pdf .= sprintf( "%010d 00000 n \n", $o );
		}
		$pdf .= 'trailer' . "\n<< /Size " . ( count( $objs ) + 1 ) . " /Root 1 0 R >>\nstartxref\n" . $xref . "\n%%EOF";
		return $pdf;
	}
}
