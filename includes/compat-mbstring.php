<?php
/**
 * Noodoplossing als de PHP-extensie mbstring ontbreekt (bijv. na een PHP-update bij de hosting).
 * WordPress zelf vangt mb_substr en mb_strlen al op; dit doet mb_strtolower, mb_strtoupper en mb_stripos.
 * Werkt voor gewone letters en de bekende Europese letters met accenten. Zet mbstring liefst gewoon aan.
 */
defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'mdo_mb_case_map' ) ) {
	function mdo_mb_case_map() {
		static $map = null;
		if ( null === $map ) {
			$up  = 'ÀÁÂÃÄÅÆÇÈÉÊËÌÍÎÏÐÑÒÓÔÕÖØÙÚÛÜÝÞŒŠŽŸĲ';
			$low = 'àáâãäåæçèéêëìíîïðñòóôõöøùúûüýþœšžÿĳ';
			$u   = preg_split( '//u', $up, -1, PREG_SPLIT_NO_EMPTY );
			$l   = preg_split( '//u', $low, -1, PREG_SPLIT_NO_EMPTY );
			$map = array( 'lower' => array_combine( $u, $l ), 'upper' => array_combine( $l, $u ) );
		}
		return $map;
	}
}
if ( ! function_exists( 'mb_strtolower' ) ) {
	function mb_strtolower( $s, $encoding = null ) {
		return strtr( strtolower( (string) $s ), mdo_mb_case_map()['lower'] );
	}
}
if ( ! function_exists( 'mb_strtoupper' ) ) {
	function mb_strtoupper( $s, $encoding = null ) {
		return strtr( strtoupper( (string) $s ), mdo_mb_case_map()['upper'] );
	}
}
if ( ! function_exists( 'mb_stripos' ) ) {
	function mb_stripos( $haystack, $needle, $offset = 0, $encoding = null ) {
		$p = strpos( mb_strtolower( (string) $haystack ), mb_strtolower( (string) $needle ) );
		return false === $p ? false : mb_strlen( substr( mb_strtolower( (string) $haystack ), 0, $p ) );
	}
}
