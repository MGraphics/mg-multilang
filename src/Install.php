<?php
/**
 * Database tables, activation and upgrades.
 *
 * @package MG_Multilang
 */

namespace MG\Multilang;

defined( 'ABSPATH' ) || exit;

/**
 * Installs and upgrades the plugin's storage.
 *
 * Storage holds no PHP-serialized data: translation groups and strings sit in
 * our own tables (integers and plain text), languages and settings in JSON strings.
 */
final class Install {

	const DB_VERSION        = '1';
	const DB_VERSION_OPTION = 'mg_multilang_db_version';

	/**
	 * Name of the translation groups table.
	 *
	 * @return string
	 */
	public static function groups_table() {
		global $wpdb;
		return $wpdb->prefix . 'mlang_groups';
	}

	/**
	 * Name of the strings table.
	 *
	 * @return string
	 */
	public static function strings_table() {
		global $wpdb;
		return $wpdb->prefix . 'mlang_strings';
	}

	/**
	 * Creates or updates the tables.
	 *
	 * @return void
	 */
	public static function create_tables() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset = $wpdb->get_charset_collate();
		$groups  = self::groups_table();
		$strings = self::strings_table();

		dbDelta(
			"CREATE TABLE {$groups} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  group_id bigint(20) unsigned NOT NULL DEFAULT 0,
  object_type varchar(20) NOT NULL,
  object_id bigint(20) unsigned NOT NULL,
  lang varchar(15) NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY object (object_type,object_id),
  UNIQUE KEY group_lang (group_id,object_type,lang),
  KEY type_lang (object_type,lang)
) {$charset};"
		);

		dbDelta(
			"CREATE TABLE {$strings} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  context varchar(100) NOT NULL,
  name varchar(190) NOT NULL,
  lang varchar(15) NOT NULL,
  value longtext NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY string_lang (context,name,lang)
) {$charset};"
		);

		update_option( self::DB_VERSION_OPTION, self::DB_VERSION, true );
	}

	/**
	 * Runs on plugin load: installs tables on first run or after an upgrade.
	 *
	 * @return void
	 */
	public static function maybe_upgrade() {
		if ( get_option( self::DB_VERSION_OPTION ) !== self::DB_VERSION ) {
			self::create_tables();
		}
	}

	/**
	 * Activation hook.
	 *
	 * @return void
	 */
	public static function activate() {
		self::create_tables();
		$plugin = Plugin::instance();
		$plugin->languages()->ensure_defaults();
		$plugin->posts()->assign_default_language( 500 );
		$plugin->terms()->assign_default_language( 500 );
		update_option( 'mg_multilang_flush_rewrite', '1', true );
	}

	/**
	 * Gives the default language to every post and term without one, in batches.
	 *
	 * @param Plugin $plugin Plugin container.
	 * @return int Objects updated.
	 */
	public static function assign_defaults( $plugin ) {
		$total = 0;
		for ( $i = 0; $i < 200; $i++ ) {
			$done   = (int) $plugin->posts()->assign_default_language( 500 ) + (int) $plugin->terms()->assign_default_language( 500 );
			$total += $done;
			if ( 0 === $done ) {
				break;
			}
		}
		return $total;
	}

	/**
	 * Deactivation hook.
	 *
	 * @return void
	 */
	public static function deactivate() {
		flush_rewrite_rules( false );
	}
}
