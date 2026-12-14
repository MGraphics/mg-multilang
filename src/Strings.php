<?php
/**
 * String translation: theme and plugin strings, site title and tagline.
 *
 * @package MG_Multilang
 */

namespace MG\Multilang;

defined( 'ABSPATH' ) || exit;

/**
 * Strings registry and translations, stored in the {prefix}mlang_strings table.
 *
 * Rows with lang = '' hold the registered source text (the registry, so the admin
 * screen also lists strings that are registered only on the front end). Rows with a
 * language code hold translations. Values are plain text; callers escape on output.
 */
final class Strings {

	const SOURCE      = '';
	const CACHE_GROUP = 'mg_multilang_strings';

	/**
	 * Plugin container.
	 *
	 * @var Plugin
	 */
	private $plugin;

	/**
	 * Strings registered during this request: context => name => [source, multiline].
	 *
	 * @var array<string, array<string, array{source:string, multiline:bool}>>
	 */
	private $registered = array();

	/**
	 * Loaded translations: lang => context => name => value.
	 *
	 * @var array<string, array<string, array<string, string>>>
	 */
	private $loaded = array();

	/**
	 * True while the raw blogname / blogdescription options are read.
	 *
	 * @var bool
	 */
	private $raw = false;

	/**
	 * Constructor.
	 *
	 * @param Plugin $plugin Plugin container.
	 */
	public function __construct( $plugin ) {
		$this->plugin = $plugin;
	}

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'init', array( $this, 'register_core_strings' ), 20 );
		add_filter( 'option_blogname', array( $this, 'filter_blogname' ) );
		add_filter( 'option_blogdescription', array( $this, 'filter_blogdescription' ) );
		add_action( 'init', array( $this, 'hook_text_domains' ), 0 );
	}

	/**
	 * Registers the site title and tagline.
	 *
	 * @return void
	 */
	public function register_core_strings() {
		$this->raw = true;
		$this->register_string( 'blogname', (string) get_option( 'blogname' ), 'WordPress' );
		$this->register_string( 'blogdescription', (string) get_option( 'blogdescription' ), 'WordPress' );
		$this->raw = false;
	}

	/**
	 * Lets translations of configured text domains override gettext on the front end.
	 *
	 * @return void
	 */
	public function hook_text_domains() {
		foreach ( (array) $this->plugin->settings()->get( 'text_domains' ) as $domain ) {
			add_filter( 'gettext_' . $domain, array( $this, 'filter_gettext' ), 10, 3 );
		}
	}

	/**
	 * Registers a string for translation.
	 *
	 * @param string $name      Unique name within the context.
	 * @param string $source    Text in the default language.
	 * @param string $context   Group, e.g. the theme or plugin text domain.
	 * @param bool   $multiline Whether the admin field is a textarea.
	 * @return void
	 */
	public function register_string( $name, $source, $context = 'theme', $multiline = false ) {
		$name    = self::clean_key( $name, 190 );
		$context = self::clean_key( $context, 100 );
		if ( '' === $name || '' === $context ) {
			return;
		}
		$source = (string) $source;

		$this->registered[ $context ][ $name ] = array(
			'source'    => $source,
			'multiline' => (bool) $multiline,
		);

		$stored = $this->load( self::SOURCE );
		if ( ! isset( $stored[ $context ][ $name ] ) || $stored[ $context ][ $name ] !== $source ) {
			$this->write( $context, $name, self::SOURCE, $source );
		}
	}

	/**
	 * Normalizes a name or context.
	 *
	 * @param mixed $value Raw value.
	 * @param int   $max   Maximum length.
	 * @return string
	 */
	private static function clean_key( $value, $max ) {
		if ( ! is_scalar( $value ) ) {
			return '';
		}
		$value = trim( wp_check_invalid_utf8( (string) $value ) );
		return function_exists( 'mb_substr' ) ? mb_substr( $value, 0, $max ) : substr( $value, 0, $max );
	}

	/**
	 * Translation of a registered string.
	 *
	 * @param string      $name    Name.
	 * @param string      $context Context.
	 * @param string|null $lang    Language (default: current).
	 * @return string The translation, else the source, else $name.
	 */
	public function translate( $name, $context = 'theme', $lang = null ) {
		$name    = self::clean_key( $name, 190 );
		$context = self::clean_key( $context, 100 );
		$lang    = null === $lang ? $this->plugin->router()->current() : $lang;
		$values  = $this->load( (string) $lang );
		if ( isset( $values[ $context ][ $name ] ) && '' !== $values[ $context ][ $name ] ) {
			return $values[ $context ][ $name ];
		}
		if ( isset( $this->registered[ $context ][ $name ] ) ) {
			return $this->registered[ $context ][ $name ]['source'];
		}
		$sources = $this->load( self::SOURCE );
		return isset( $sources[ $context ][ $name ] ) ? $sources[ $context ][ $name ] : (string) $name;
	}

	/**
	 * Stored translation only ('' when there is none).
	 *
	 * @param string $name    Name.
	 * @param string $context Context.
	 * @param string $lang    Language.
	 * @return string
	 */
	public function get_translation( $name, $context, $lang ) {
		$values = $this->load( (string) $lang );
		return isset( $values[ $context ][ $name ] ) ? (string) $values[ $context ][ $name ] : '';
	}

	/**
	 * Loads all values of one language (or the sources).
	 *
	 * @param string $lang Language or '' for sources.
	 * @return array<string, array<string, string>>
	 */
	private function load( $lang ) {
		if ( isset( $this->loaded[ $lang ] ) ) {
			return $this->loaded[ $lang ];
		}
		$cached = wp_cache_get( 'lang:' . $lang, self::CACHE_GROUP );
		if ( is_array( $cached ) ) {
			$this->loaded[ $lang ] = $cached;
			return $cached;
		}
		global $wpdb;
		$table = Install::strings_table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT context, name, value FROM {$table} WHERE lang = %s", $lang ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$out  = array();
		foreach ( (array) $rows as $row ) {
			$out[ (string) $row['context'] ][ (string) $row['name'] ] = (string) $row['value'];
		}
		$this->loaded[ $lang ] = $out;
		wp_cache_set( 'lang:' . $lang, $out, self::CACHE_GROUP );
		return $out;
	}

	/**
	 * Writes one value; an empty translation deletes the row.
	 *
	 * @param string $context Context.
	 * @param string $name    Name.
	 * @param string $lang    Language or '' for the source.
	 * @param string $value   Value.
	 * @return void
	 */
	private function write( $context, $name, $lang, $value ) {
		global $wpdb;
		$table = Install::strings_table();
		if ( '' === $value && self::SOURCE !== $lang ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->delete(
				$table,
				array(
					'context' => $context,
					'name'    => $name,
					'lang'    => $lang,
				),
				array( '%s', '%s', '%s' )
			);
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$exists = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE context = %s AND name = %s AND lang = %s", $context, $name, $lang ) );
			if ( $exists ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$wpdb->update( $table, array( 'value' => $value ), array( 'id' => (int) $exists ), array( '%s' ), array( '%d' ) );
			} else {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$wpdb->insert(
					$table,
					array(
						'context' => $context,
						'name'    => $name,
						'lang'    => $lang,
						'value'   => $value,
					),
					array( '%s', '%s', '%s', '%s' )
				);
			}
		}
		unset( $this->loaded[ $lang ] );
		wp_cache_delete( 'lang:' . $lang, self::CACHE_GROUP );
	}

	/**
	 * Saves a translation (callers check manage_options and the nonce).
	 *
	 * @param string $context Context.
	 * @param string $name    Name.
	 * @param string $lang    Language code.
	 * @param string $value   Translation ('' removes it).
	 * @return true|\WP_Error
	 */
	public function save_translation( $context, $name, $lang, $value ) {
		if ( ! $this->plugin->languages()->is_valid( $lang, true ) ) {
			return new \WP_Error( 'mg_multilang_invalid_language', __( 'Unknown language.', 'mg-multilang' ) );
		}
		$context = self::clean_key( $context, 100 );
		$name    = self::clean_key( $name, 190 );
		$sources = $this->load( self::SOURCE );
		if ( ! isset( $sources[ $context ][ $name ] ) && ! isset( $this->registered[ $context ][ $name ] ) ) {
			return new \WP_Error( 'mg_multilang_unknown_string', __( 'Unknown string.', 'mg-multilang' ) );
		}
		$value = is_scalar( $value ) ? wp_kses_post( wp_check_invalid_utf8( (string) $value ) ) : '';
		$this->write( $context, $name, $lang, $value );
		return true;
	}

	/**
	 * Removes a string and its translations from the registry.
	 *
	 * @param string $context Context.
	 * @param string $name    Name.
	 * @return void
	 */
	public function delete_string( $context, $name ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->delete(
			Install::strings_table(),
			array(
				'context' => (string) $context,
				'name'    => (string) $name,
			),
			array( '%s', '%s' )
		);
		$this->loaded = array();
		foreach ( array_merge( array( self::SOURCE ), $this->plugin->languages()->codes( true ) ) as $lang ) {
			wp_cache_delete( 'lang:' . $lang, self::CACHE_GROUP );
		}
	}

	/**
	 * All known strings with their translations, for the admin screen and exports.
	 *
	 * @param string $search  Optional search text.
	 * @param string $context Optional context filter.
	 * @return array<int, array{context:string, name:string, source:string, multiline:bool, translations:array<string, string>}>
	 */
	public function all( $search = '', $context = '' ) {
		$sources = $this->load( self::SOURCE );
		foreach ( $this->registered as $ctx => $names ) {
			foreach ( $names as $name => $info ) {
				$sources[ $ctx ][ $name ] = $info['source'];
			}
		}
		$langs = array();
		foreach ( $this->plugin->languages()->codes( true ) as $code ) {
			$langs[ $code ] = $this->load( $code );
		}
		$out = array();
		foreach ( $sources as $ctx => $names ) {
			if ( '' !== $context && $ctx !== $context ) {
				continue;
			}
			foreach ( $names as $name => $source ) {
				$translations = array();
				foreach ( $langs as $code => $values ) {
					$translations[ $code ] = isset( $values[ $ctx ][ $name ] ) ? $values[ $ctx ][ $name ] : '';
				}
				if ( '' !== $search ) {
					$haystack = $name . ' ' . $source . ' ' . implode( ' ', $translations );
					if ( false === stripos( $haystack, $search ) ) {
						continue;
					}
				}
				$out[] = array(
					'context'      => (string) $ctx,
					'name'         => (string) $name,
					'source'       => (string) $source,
					'multiline'    => isset( $this->registered[ $ctx ][ $name ] ) ? $this->registered[ $ctx ][ $name ]['multiline'] : ( false !== strpos( (string) $source, "\n" ) ),
					'translations' => $translations,
				);
			}
		}
		usort(
			$out,
			static function ( $a, $b ) {
				return array( $a['context'], $a['name'] ) <=> array( $b['context'], $b['name'] );
			}
		);
		return $out;
	}

	/**
	 * Contexts in use.
	 *
	 * @return string[]
	 */
	public function contexts() {
		return array_values( array_unique( wp_list_pluck( $this->all(), 'context' ) ) );
	}

	/**
	 * Front-end site title in the current language.
	 *
	 * @param mixed $value Option value.
	 * @return mixed
	 */
	public function filter_blogname( $value ) {
		return $this->filter_core_option( $value, 'blogname' );
	}

	/**
	 * Front-end tagline in the current language.
	 *
	 * @param mixed $value Option value.
	 * @return mixed
	 */
	public function filter_blogdescription( $value ) {
		return $this->filter_core_option( $value, 'blogdescription' );
	}

	/**
	 * Shared option filter.
	 *
	 * @param mixed  $value Option value.
	 * @param string $name  Option name.
	 * @return mixed
	 */
	private function filter_core_option( $value, $name ) {
		if ( $this->raw || ! $this->plugin->router()->is_frontend() ) {
			return $value;
		}
		$lang = $this->plugin->router()->current();
		if ( $lang === $this->plugin->languages()->default_code() ) {
			return $value;
		}
		$values = $this->load( $lang );
		return isset( $values['WordPress'][ $name ] ) && '' !== $values['WordPress'][ $name ] ? $values['WordPress'][ $name ] : $value;
	}

	/**
	 * Front-end gettext override for configured text domains: a string registered with
	 * context = text domain and name = original text uses our translation when there is one.
	 *
	 * @param string $translation Translated text.
	 * @param string $text        Original text.
	 * @param string $domain      Text domain.
	 * @return string
	 */
	public function filter_gettext( $translation, $text, $domain ) {
		if ( ! $this->plugin->router()->is_frontend() ) {
			return $translation;
		}
		$values = $this->load( $this->plugin->router()->current() );
		return isset( $values[ $domain ][ $text ] ) && '' !== $values[ $domain ][ $text ] ? $values[ $domain ][ $text ] : $translation;
	}

	/**
	 * Imports translations (from XLIFF or WP-CLI): only scalar values are accepted.
	 *
	 * Rows have context, name, lang and value; rows in the shape of all() (context, name,
	 * translations: lang => value), as "wp mlang strings export" writes them, work too.
	 * Empty values are skipped, so an import never wipes a translation.
	 *
	 * @param array<int, array<string, mixed>> $rows Rows.
	 * @return int Number of translations saved.
	 */
	public function import( array $rows ) {
		$flat = array();
		foreach ( $rows as $row ) {
			if ( is_array( $row ) && isset( $row['context'], $row['name'], $row['translations'] ) && is_array( $row['translations'] ) ) {
				foreach ( $row['translations'] as $lang => $value ) {
					$flat[] = array(
						'context' => $row['context'],
						'name'    => $row['name'],
						'lang'    => (string) $lang,
						'value'   => $value,
					);
				}
				continue;
			}
			$flat[] = $row;
		}
		$count = 0;
		foreach ( $flat as $row ) {
			if ( ! is_array( $row ) || ! isset( $row['context'], $row['name'], $row['lang'], $row['value'] ) ) {
				continue;
			}
			if ( ! is_scalar( $row['context'] ) || ! is_scalar( $row['name'] ) || ! is_string( $row['lang'] ) || ! is_scalar( $row['value'] ) ) {
				continue;
			}
			if ( '' === (string) $row['value'] ) {
				continue;
			}
			if ( true === $this->save_translation( (string) $row['context'], (string) $row['name'], $row['lang'], (string) $row['value'] ) ) {
				++$count;
			}
		}
		return $count;
	}
}
