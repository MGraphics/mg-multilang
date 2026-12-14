<?php
/**
 * Minimal WP-CLI stand-in so the command class can run inside PHPUnit.
 *
 * @package MG_Multilang
 */

namespace {
	if ( ! class_exists( 'WP_CLI' ) ) {
		class MG_Multilang_Cli_Error extends Exception {}

		class WP_CLI {
			public static $out = array();

			public static function error( $message ) {
				self::$out[] = 'error: ' . $message;
				throw new MG_Multilang_Cli_Error( $message );
			}

			public static function success( $message ) {
				self::$out[] = 'success: ' . $message;
			}

			public static function warning( $message ) {
				self::$out[] = 'warning: ' . $message;
			}

			public static function line( $message = '' ) {
				self::$out[] = $message;
			}

			public static function log( $message ) {
				self::$out[] = $message;
			}
		}
	}
}

namespace WP_CLI\Utils {
	if ( ! function_exists( 'WP_CLI\Utils\format_items' ) ) {
		function format_items( $format, $items, $fields ) {
			\WP_CLI::$out[] = wp_json_encode( array( 'format' => $format, 'items' => array_values( $items ), 'fields' => $fields ) );
		}
	}
}
