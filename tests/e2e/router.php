<?php
/**
 * Router for PHP's built-in server: real files as they are, everything else to WordPress.
 * (The plugin folder is a symlink, so paths are checked for "..", not with realpath.)
 *
 * @package MG_Multilang
 */

$mg_path = rawurldecode( (string) parse_url( $_SERVER['REQUEST_URI'], PHP_URL_PATH ) );
$mg_file = $_SERVER['DOCUMENT_ROOT'] . $mg_path;
if ( false === strpos( $mg_path, '..' ) && false === strpos( $mg_path, "\0" ) ) {
	if ( '/' !== $mg_path && is_file( $mg_file ) ) {
		return false;
	}
	if ( '/' !== $mg_path && is_dir( $mg_file ) && is_file( rtrim( $mg_file, '/' ) . '/index.php' ) ) {
		return false;
	}
}
$_SERVER['SCRIPT_NAME']     = '/index.php';
$_SERVER['SCRIPT_FILENAME'] = $_SERVER['DOCUMENT_ROOT'] . '/index.php';
require $_SERVER['DOCUMENT_ROOT'] . '/index.php';
