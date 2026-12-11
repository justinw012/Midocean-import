<?php
/**
 * Logo-ontwerper: aparte schermvullende pagina (/logo-ontwerper/) om een logo samen te stellen met tekst en plaatjes,
 * te slepen, schalen en draaien. Het resultaat komt als variant bij "Mijn logo's" (zelfde opslag als de logo-editor).
 */
defined( 'ABSPATH' ) || exit;

class MDO_Designer {

	const PATH = 'logo-ontwerper';

	public static function init() {
		add_action( 'template_redirect', array( __CLASS__, 'maybe_render' ), 1 );
	}

	public static function url( $args = array() ) {
		return add_query_arg( $args, home_url( '/' . self::PATH . '/' ) );
	}

	public static function maybe_render() {
		if ( is_admin() ) {
			return;
		}
		$req  = trim( (string) wp_parse_url( isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '', PHP_URL_PATH ), '/' ); // phpcs:ignore
		$base = trim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
		$want = trim( $base . '/' . self::PATH, '/' );
		if ( $req !== $want ) {
			return;
		}
		status_header( 200 );
		nocache_headers();
		header( 'Content-Type: text/html; charset=utf-8' );
		$fonts = array();
		foreach ( MDO_Cart::FONTS as $k => $name ) {
			$fonts[] = array( 'k' => $k, 'name' => 'MDO ' . $name, 'label' => $name );
		}
		$cfg = array(
			'fonts' => $fonts,
			'shop'  => function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) : home_url( '/' ),
			'home'  => home_url( '/' ),
		);
		$v = rawurlencode( MDO_VERSION );
		?>
<!doctype html>
<html lang="nl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1,maximum-scale=1,user-scalable=no,viewport-fit=cover">
<meta name="robots" content="noindex">
<title>Logo-ontwerper – <?php echo esc_html( get_bloginfo( 'name' ) ); ?></title>
<link rel="stylesheet" href="<?php echo esc_url( MDO_URL . 'assets/designer.css?ver=' . $v ); ?>">
</head>
<body>
<div id="mdo-dz" class="dz"></div>
<script>window.MDO_DESIGNER = <?php echo wp_json_encode( $cfg ); ?>;</script>
<script src="<?php echo esc_url( MDO_URL . 'assets/designer.js?ver=' . $v ); ?>"></script>
</body>
</html>
		<?php
		exit;
	}
}
