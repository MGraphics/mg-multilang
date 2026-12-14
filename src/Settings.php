<?php
/**
 * Plugin settings, stored as one JSON option.
 *
 * @package MG_Multilang
 */

namespace MG\Multilang;

defined( 'ABSPATH' ) || exit;

/**
 * Settings store.
 */
final class Settings {

	const OPTION = 'mg_multilang_settings';

	/**
	 * Fields that sync between translations when enabled.
	 */
	const SYNC_FIELDS = array( 'taxonomies', 'custom_fields', 'featured_image', 'template', 'menu_order', 'parent', 'post_date', 'comment_status', 'ping_status', 'sticky', 'post_format' );

	/**
	 * Allowed DeepL formality values.
	 */
	const FORMALITY = array( 'default', 'more', 'less', 'prefer_more', 'prefer_less' );

	/**
	 * Cached settings.
	 *
	 * @var array<string, mixed>|null
	 */
	private $settings = null;

	/**
	 * Constructor.
	 *
	 * @param Plugin|null $plugin Plugin container (unused).
	 */
	public function __construct( $plugin = null ) {
		unset( $plugin );
	}

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'update_option_' . self::OPTION, array( $this, 'reload' ) );
		add_action( 'add_option_' . self::OPTION, array( $this, 'reload' ) );
	}

	/**
	 * Default values.
	 *
	 * @return array<string, mixed>
	 */
	public static function defaults() {
		return array(
			'post_types'      => array( 'post', 'page' ),
			'taxonomies'      => array( 'category', 'post_tag' ),
			'detect'          => 'off',
			'excluded_paths'  => array( 'activate', '.well-known' ),
			'sync'            => array(),
			'shared_slugs'    => false,
			'slugs'           => array(),
			'media'           => false,
			'sitemaps'        => true,
			'text_domains'    => array(),
			'deepl_formality' => 'default',
			'deepl_glossary'  => array(),
			'delete_data'     => false,
		);
	}

	/**
	 * Forgets the cached copy.
	 *
	 * @return void
	 */
	public function reload() {
		$this->settings = null;
	}

	/**
	 * All settings, merged over the defaults.
	 *
	 * @return array<string, mixed>
	 */
	public function all() {
		if ( null === $this->settings ) {
			$raw            = get_option( self::OPTION, '' );
			$data           = is_string( $raw ) && '' !== $raw ? json_decode( $raw, true ) : array();
			$this->settings = self::sanitize( is_array( $data ) ? $data : array() );
		}
		return $this->settings;
	}

	/**
	 * One setting.
	 *
	 * @param string $key Setting name.
	 * @return mixed
	 */
	public function get( $key ) {
		$all = $this->all();
		return array_key_exists( $key, $all ) ? $all[ $key ] : null;
	}

	/**
	 * Saves the given keys over the current settings.
	 *
	 * @param array<string, mixed> $changes Raw values for the keys to change.
	 * @return array<string, mixed> The stored settings.
	 */
	public function update( array $changes ) {
		$merged = array_merge( $this->all(), array_intersect_key( $changes, self::defaults() ) );
		$clean  = self::sanitize( $merged );
		update_option( self::OPTION, (string) wp_json_encode( $clean ), true );
		$this->settings = $clean;
		update_option( 'mg_multilang_flush_rewrite', '1', true );

		/**
		 * Fires after the settings changed.
		 *
		 * @param array $clean The stored settings.
		 */
		do_action( 'mg_multilang_settings_saved', $clean );
		return $clean;
	}

	/**
	 * Validates every key; unknown keys are dropped, invalid values fall back to defaults.
	 *
	 * @param array<string, mixed> $data Raw settings.
	 * @return array<string, mixed>
	 */
	public static function sanitize( array $data ) {
		$defaults = self::defaults();
		$out      = $defaults;

		foreach ( array( 'post_types', 'taxonomies', 'text_domains' ) as $key ) {
			if ( isset( $data[ $key ] ) && is_array( $data[ $key ] ) ) {
				$out[ $key ] = self::key_list( $data[ $key ], 40 );
			}
		}
		$out['post_types'] = array_values( array_diff( $out['post_types'], array( 'attachment', 'revision', 'nav_menu_item', 'wp_template', 'wp_global_styles', 'wp_navigation', 'wp_font_family', 'wp_font_face', 'customize_changeset', 'oembed_cache', 'user_request', 'custom_css' ) ) );
		$out['taxonomies'] = array_values( array_diff( $out['taxonomies'], array( 'nav_menu', 'link_category', 'post_format', 'wp_theme', 'wp_template_part_area', 'mlang_language' ) ) );

		if ( isset( $data['detect'] ) && in_array( $data['detect'], array( 'off', 'server', 'js' ), true ) ) {
			$out['detect'] = $data['detect'];
		}

		if ( isset( $data['excluded_paths'] ) && is_array( $data['excluded_paths'] ) ) {
			$paths = array();
			foreach ( $data['excluded_paths'] as $path ) {
				if ( ! is_string( $path ) ) {
					continue;
				}
				$path = trim( trim( $path ), '/' );
				if ( '' !== $path && strlen( $path ) <= 100 && preg_match( '#^[A-Za-z0-9._~\-/]+$#', $path ) ) {
					$paths[] = $path;
				}
			}
			$out['excluded_paths'] = array_slice( array_values( array_unique( $paths ) ), 0, 50 );
		}

		if ( isset( $data['sync'] ) && is_array( $data['sync'] ) ) {
			$out['sync'] = array_values( array_intersect( self::SYNC_FIELDS, $data['sync'] ) );
		}

		foreach ( array( 'shared_slugs', 'media', 'sitemaps', 'delete_data' ) as $key ) {
			if ( isset( $data[ $key ] ) ) {
				$out[ $key ] = (bool) $data[ $key ] && 'false' !== $data[ $key ] && '0' !== $data[ $key ];
			}
		}

		if ( isset( $data['slugs'] ) && is_array( $data['slugs'] ) ) {
			$slugs = array();
			foreach ( $data['slugs'] as $key => $per_lang ) {
				if ( ! is_string( $key ) || ! preg_match( '/^(?:post_type|archive|taxonomy):[a-z0-9_\-]{1,32}$|^(?:author|page|search|feed)$/', $key ) || ! is_array( $per_lang ) ) {
					continue;
				}
				foreach ( $per_lang as $lang => $slug ) {
					if ( ! is_string( $lang ) || ! preg_match( Languages::CODE_PATTERN, $lang ) || ! is_string( $slug ) ) {
						continue;
					}
					$slug = self::sanitize_slug_path( $slug );
					if ( '' !== $slug ) {
						$slugs[ $key ][ $lang ] = $slug;
					}
				}
			}
			$out['slugs'] = $slugs;
		}

		if ( isset( $data['deepl_formality'] ) && in_array( $data['deepl_formality'], self::FORMALITY, true ) ) {
			$out['deepl_formality'] = $data['deepl_formality'];
		}
		if ( isset( $data['deepl_glossary'] ) && is_array( $data['deepl_glossary'] ) ) {
			$glossaries = array();
			foreach ( $data['deepl_glossary'] as $lang => $id ) {
				if ( is_string( $lang ) && preg_match( Languages::CODE_PATTERN, $lang ) && is_string( $id ) && preg_match( '/^[a-f0-9\-]{36}$/', $id ) ) {
					$glossaries[ $lang ] = $id;
				}
			}
			$out['deepl_glossary'] = $glossaries;
		}

		return $out;
	}

	/**
	 * Sanitizes a slug path such as "produkty" or "sklep/produkty".
	 *
	 * @param string $slug Raw slug.
	 * @return string
	 */
	public static function sanitize_slug_path( $slug ) {
		$parts = array();
		foreach ( explode( '/', substr( $slug, 0, 200 ) ) as $part ) {
			$part = sanitize_title( $part );
			if ( '' !== $part ) {
				$parts[] = $part;
			}
		}
		return implode( '/', array_slice( $parts, 0, 4 ) );
	}

	/**
	 * Sanitizes a list of keys.
	 *
	 * @param array<int|string, mixed> $list  Raw list.
	 * @param int                      $limit Maximum entries.
	 * @return string[]
	 */
	private static function key_list( array $list, $limit ) {
		$out = array();
		foreach ( $list as $item ) {
			if ( is_string( $item ) ) {
				$key = sanitize_key( $item );
				if ( '' !== $key ) {
					$out[] = $key;
				}
			}
		}
		return array_slice( array_values( array_unique( $out ) ), 0, $limit );
	}
}
