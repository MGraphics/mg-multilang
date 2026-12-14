<?php
/**
 * Accept-Language parsing with bounded, anchored patterns (security rule 10).
 *
 * @package MG_Multilang
 */

namespace MG\Multilang;

defined( 'ABSPATH' ) || exit;

/**
 * Parses Accept-Language and maps it to a configured language.
 */
final class Accept_Language {

	const MAX_LENGTH = 256;
	const MAX_TAGS   = 10;
	const TAG        = '/^([a-z]{1,8}(?:-[a-z0-9]{1,8}){0,3}|\*)(?:;q=(0(?:\.[0-9]{0,3})?|1(?:\.0{0,3})?))?$/';

	/**
	 * Parses a header into tags ordered by preference.
	 *
	 * @param mixed $header Header value.
	 * @return array<int, array{tag:string, q:float}>
	 */
	public static function parse( $header ) {
		if ( ! is_string( $header ) || '' === $header || strlen( $header ) > self::MAX_LENGTH ) {
			return array();
		}
		$header = strtolower( str_replace( array( ' ', "\t" ), '', $header ) );
		$parts  = explode( ',', $header, self::MAX_TAGS + 1 );
		$parts  = array_slice( $parts, 0, self::MAX_TAGS );
		$tags   = array();
		foreach ( $parts as $index => $part ) {
			if ( '' === $part || ! preg_match( self::TAG, $part, $m ) ) {
				continue;
			}
			$q = isset( $m[2] ) ? (float) $m[2] : 1.0;
			if ( $q <= 0 ) {
				continue;
			}
			$tags[] = array(
				'tag'   => $m[1],
				'q'     => $q,
				'index' => $index,
			);
		}
		usort(
			$tags,
			static function ( $a, $b ) {
				$by_q = $b['q'] <=> $a['q'];
				return 0 !== $by_q ? $by_q : $a['index'] <=> $b['index'];
			}
		);
		return array_map(
			static function ( $t ) {
				return array(
					'tag' => $t['tag'],
					'q'   => $t['q'],
				);
			},
			$tags
		);
	}

	/**
	 * Best configured language for a header.
	 *
	 * Exact matches (code, hreflang or locale) win; then the primary subtag
	 * (de-AT matches de). "*" is ignored: it says nothing about preference.
	 *
	 * @param mixed                               $header    Header value.
	 * @param array<string, array<string, mixed>> $languages Active languages keyed by code.
	 * @return string|null Language code.
	 */
	public static function match( $header, array $languages ) {
		foreach ( self::parse( $header ) as $item ) {
			$tag = $item['tag'];
			if ( '*' === $tag ) {
				continue;
			}
			foreach ( $languages as $code => $language ) {
				$candidates = array(
					strtolower( (string) $code ),
					strtolower( (string) $language['hreflang'] ),
					strtolower( str_replace( '_', '-', (string) $language['locale'] ) ),
				);
				if ( in_array( $tag, $candidates, true ) ) {
					return (string) $code;
				}
			}
			$primary = strtok( $tag, '-' );
			foreach ( $languages as $code => $language ) {
				if ( strtok( strtolower( (string) $code ), '-' ) === $primary || strtok( strtolower( (string) $language['locale'] ), '_' ) === $primary ) {
					return (string) $code;
				}
			}
		}
		return null;
	}
}
