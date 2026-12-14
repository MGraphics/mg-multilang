<?php
/**
 * PHPUnit bootstrap: loads the WordPress test suite (wp-phpunit) and the plugin.
 *
 * The suite needs a wp-tests-config.php. bin/setup-test-env.sh builds one on SQLite
 * (no Docker, no MySQL) and records its folder in .env.test.
 *
 * @package MG_Multilang
 */

$mg_root = dirname( __DIR__, 2 );

if ( ! getenv( 'WP_PHPUNIT__TESTS_CONFIG' ) ) {
	$mg_env_dir = getenv( 'MG_MULTILANG_TEST_ENV' );
	if ( ! $mg_env_dir && is_readable( $mg_root . '/.env.test' ) ) {
		$mg_env = parse_ini_file( $mg_root . '/.env.test' );
		$mg_env_dir = is_array( $mg_env ) && isset( $mg_env['MG_MULTILANG_TEST_ENV'] ) ? $mg_env['MG_MULTILANG_TEST_ENV'] : '';
	}
	if ( ! $mg_env_dir || ! is_readable( $mg_env_dir . '/wp-tests-config.php' ) ) {
		fwrite( STDERR, "No test environment. Run: bin/setup-test-env.sh <dir>\n" );
		exit( 1 );
	}
	putenv( 'WP_PHPUNIT__TESTS_CONFIG=' . $mg_env_dir . '/wp-tests-config.php' );
}

require_once $mg_root . '/vendor/yoast/phpunit-polyfills/phpunitpolyfills-autoload.php';

$mg_tests_dir = getenv( 'WP_TESTS_DIR' ) ? getenv( 'WP_TESTS_DIR' ) : $mg_root . '/vendor/wp-phpunit/wp-phpunit';

require_once $mg_tests_dir . '/includes/functions.php';

tests_add_filter(
	'muplugins_loaded',
	static function () use ( $mg_root ) {
		if ( ! defined( 'MG_MULTILANG_DEEPL_KEY' ) ) {
			define( 'MG_MULTILANG_DEEPL_KEY', 'test-key-0000:fx' );
		}
		require $mg_root . '/mg-multilang.php';
	}
);

require $mg_tests_dir . '/includes/bootstrap.php';
require_once __DIR__ . '/TestCase.php';
