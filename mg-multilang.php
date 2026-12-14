<?php
/**
 * Plugin Name:       MG Multilang
 * Plugin URI:        https://mgraphics.com.pl/
 * Description:       Multilingual content for WordPress: languages, translations, language URLs, switcher, hreflang, sitemaps, string translation, duplicate and sync, translated slugs, DeepL, XLIFF and WP-CLI.
 * Version:           1.0.0
 * Requires at least: 6.6
 * Requires PHP:      7.4
 * Author:            MGraphics
 * Author URI:        https://mgraphics.com.pl/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       mg-multilang
 * Domain Path:       /languages
 *
 * @package MG_Multilang
 */

defined( 'ABSPATH' ) || exit;

if ( defined( 'MG_MULTILANG_VERSION' ) ) {
	return;
}

define( 'MG_MULTILANG_VERSION', '1.0.0' );
define( 'MG_MULTILANG_FILE', __FILE__ );
define( 'MG_MULTILANG_DIR', __DIR__ );

spl_autoload_register(
	static function ( $class_name ) {
		$prefix = 'MG\\Multilang\\';
		if ( 0 !== strpos( $class_name, $prefix ) ) {
			return;
		}
		$relative = str_replace( '\\', '/', substr( $class_name, strlen( $prefix ) ) );
		$file     = __DIR__ . '/src/' . $relative . '.php';
		if ( is_readable( $file ) ) {
			require $file;
		}
	}
);

require __DIR__ . '/src/functions.php';

register_activation_hook( __FILE__, array( 'MG\\Multilang\\Install', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'MG\\Multilang\\Install', 'deactivate' ) );

MG\Multilang\Plugin::instance()->boot();
