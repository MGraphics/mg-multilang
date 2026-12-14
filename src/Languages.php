<?php
/**
 * Languages registry, stored as one JSON option.
 *
 * @package MG_Multilang
 */

namespace MG\Multilang;

defined( 'ABSPATH' ) || exit;

/**
 * Registry of configured languages.
 *
 * Each language is an array:
 * code (URL prefix), locale, name, hreflang, flag (ISO 3166 country code or ''),
 * rtl, active, order.
 */
final class Languages {

	const OPTION = 'mg_multilang_languages';

	const CODE_PATTERN     = '/^[a-z]{2,3}(?:-[a-z0-9]{2,8})?$/';
	const LOCALE_PATTERN   = '/^[a-z]{2,3}(?:_[A-Z]{2})?(?:_[a-z0-9]{2,12})?$/';
	const HREFLANG_PATTERN = '/^[a-z]{2,3}(?:-[A-Z][a-z]{3})?(?:-(?:[A-Z]{2}|[0-9]{3}))?$/';

	/**
	 * Parsed languages, keyed by code, sorted by order. Null until loaded.
	 *
	 * @var array<string, array<string, mixed>>|null
	 */
	private $languages = null;

	/**
	 * Default language code.
	 *
	 * @var string
	 */
	private $default = '';

	/**
	 * Constructor.
	 *
	 * @param Plugin|null $plugin Plugin container (unused, kept for a uniform signature).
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
	 * Forgets the parsed copy so the next call reads the option again.
	 *
	 * @return void
	 */
	public function reload() {
		$this->languages = null;
		$this->default   = '';
	}

	/**
	 * Loads the option once per request.
	 *
	 * @return void
	 */
	private function load() {
		if ( null !== $this->languages ) {
			return;
		}
		$this->languages = array();
		$raw             = get_option( self::OPTION, '' );
		$data            = is_string( $raw ) && '' !== $raw ? json_decode( $raw, true ) : null;
		if ( ! is_array( $data ) || empty( $data['languages'] ) || ! is_array( $data['languages'] ) ) {
			return;
		}
		foreach ( $data['languages'] as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$language = self::sanitize_language( $item );
			if ( is_wp_error( $language ) ) {
				continue;
			}
			$this->languages[ $language['code'] ] = $language;
		}
		uasort(
			$this->languages,
			static function ( $a, $b ) {
				return $a['order'] <=> $b['order'];
			}
		);
		$default = isset( $data['default'] ) && is_string( $data['default'] ) ? $data['default'] : '';
		if ( ! isset( $this->languages[ $default ] ) || ! $this->languages[ $default ]['active'] ) {
			$default = '';
			foreach ( $this->languages as $code => $language ) {
				if ( $language['active'] ) {
					$default = $code;
					break;
				}
			}
		}
		$this->default = $default;
	}

	/**
	 * All languages, keyed by code.
	 *
	 * @param bool $include_inactive Whether to include inactive languages.
	 * @return array<string, array<string, mixed>>
	 */
	public function all( $include_inactive = false ) {
		$this->load();
		if ( $include_inactive ) {
			return $this->languages;
		}
		return array_filter(
			$this->languages,
			static function ( $language ) {
				return $language['active'];
			}
		);
	}

	/**
	 * Language codes.
	 *
	 * @param bool $include_inactive Whether to include inactive languages.
	 * @return string[]
	 */
	public function codes( $include_inactive = false ) {
		return array_map( 'strval', array_keys( $this->all( $include_inactive ) ) );
	}

	/**
	 * One language.
	 *
	 * @param string $code             Language code.
	 * @param bool   $include_inactive Whether an inactive language may be returned.
	 * @return array<string, mixed>|null
	 */
	public function get( $code, $include_inactive = false ) {
		if ( ! is_string( $code ) ) {
			return null;
		}
		$all = $this->all( $include_inactive );
		return isset( $all[ $code ] ) ? $all[ $code ] : null;
	}

	/**
	 * Whether the code is a configured language.
	 *
	 * @param mixed $code             Candidate.
	 * @param bool  $include_inactive Whether inactive languages count.
	 * @return bool
	 */
	public function is_valid( $code, $include_inactive = false ) {
		return is_string( $code ) && null !== $this->get( $code, $include_inactive );
	}

	/**
	 * Default language code ('' when no language is configured).
	 *
	 * @return string
	 */
	public function default_code() {
		$this->load();
		return $this->default;
	}

	/**
	 * Whether at least one language is configured.
	 *
	 * @return bool
	 */
	public function is_configured() {
		return '' !== $this->default_code();
	}

	/**
	 * Language for a WordPress locale, if any.
	 *
	 * @param string $locale Locale such as de_DE.
	 * @return string|null Code.
	 */
	public function code_for_locale( $locale ) {
		foreach ( $this->all() as $code => $language ) {
			if ( $language['locale'] === $locale ) {
				return $code;
			}
		}
		return null;
	}

	/**
	 * Validates and normalizes one language array.
	 *
	 * @param array<string, mixed> $raw Raw input.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function sanitize_language( array $raw ) {
		$code = isset( $raw['code'] ) && is_scalar( $raw['code'] ) ? strtolower( trim( (string) $raw['code'] ) ) : '';
		if ( strlen( $code ) > 15 || ! preg_match( self::CODE_PATTERN, $code ) ) {
			return new \WP_Error( 'mg_multilang_invalid_code', __( 'The language code must look like "en" or "pt-br".', 'mg-multilang' ) );
		}
		$locale = isset( $raw['locale'] ) && is_scalar( $raw['locale'] ) ? trim( (string) $raw['locale'] ) : '';
		if ( strlen( $locale ) > 30 || ! preg_match( self::LOCALE_PATTERN, $locale ) ) {
			return new \WP_Error( 'mg_multilang_invalid_locale', __( 'The locale must look like "en_GB" or "de_DE".', 'mg-multilang' ) );
		}
		$name = isset( $raw['name'] ) && is_scalar( $raw['name'] ) ? sanitize_text_field( (string) $raw['name'] ) : '';
		$name = function_exists( 'mb_substr' ) ? mb_substr( $name, 0, 50 ) : substr( $name, 0, 50 );
		if ( '' === $name ) {
			return new \WP_Error( 'mg_multilang_invalid_name', __( 'The language name is required.', 'mg-multilang' ) );
		}
		$hreflang = isset( $raw['hreflang'] ) && is_scalar( $raw['hreflang'] ) ? trim( (string) $raw['hreflang'] ) : '';
		if ( '' === $hreflang ) {
			$hreflang = self::hreflang_from_code( $code );
		}
		if ( strlen( $hreflang ) > 20 || ! preg_match( self::HREFLANG_PATTERN, $hreflang ) ) {
			return new \WP_Error( 'mg_multilang_invalid_hreflang', __( 'The hreflang value must look like "en" or "en-GB".', 'mg-multilang' ) );
		}
		$flag = isset( $raw['flag'] ) && is_scalar( $raw['flag'] ) ? strtolower( trim( (string) $raw['flag'] ) ) : '';
		if ( '' !== $flag && ! preg_match( '/^[a-z]{2}$/', $flag ) ) {
			return new \WP_Error( 'mg_multilang_invalid_flag', __( 'The flag must be a two-letter country code such as "gb".', 'mg-multilang' ) );
		}
		$order = isset( $raw['order'] ) && is_numeric( $raw['order'] ) ? (int) $raw['order'] : 0;

		return array(
			'code'     => $code,
			'locale'   => $locale,
			'name'     => $name,
			'hreflang' => $hreflang,
			'flag'     => $flag,
			'rtl'      => ! empty( $raw['rtl'] ) && 'false' !== $raw['rtl'],
			'active'   => ! isset( $raw['active'] ) || ( ! empty( $raw['active'] ) && 'false' !== $raw['active'] ),
			'order'    => max( -1000, min( 1000, $order ) ),
		);
	}

	/**
	 * Normalizes a code such as "pt-br" to an hreflang value such as "pt-BR".
	 *
	 * @param string $code Language code.
	 * @return string
	 */
	private static function hreflang_from_code( $code ) {
		$parts = explode( '-', $code, 2 );
		if ( 2 === count( $parts ) && 2 === strlen( $parts[1] ) ) {
			return $parts[0] . '-' . strtoupper( $parts[1] );
		}
		return $parts[0];
	}

	/**
	 * Validates and stores the whole registry.
	 *
	 * @param array<int|string, array<string, mixed>> $languages Raw languages.
	 * @param string                                  $default_code Default language code.
	 * @return true|\WP_Error
	 */
	public function save( array $languages, $default_code ) {
		$clean = array();
		foreach ( $languages as $raw ) {
			if ( ! is_array( $raw ) ) {
				return new \WP_Error( 'mg_multilang_invalid_language', __( 'Invalid language data.', 'mg-multilang' ) );
			}
			$language = self::sanitize_language( $raw );
			if ( is_wp_error( $language ) ) {
				return $language;
			}
			if ( isset( $clean[ $language['code'] ] ) ) {
				return new \WP_Error( 'mg_multilang_duplicate_code', __( 'Each language code can be used only once.', 'mg-multilang' ) );
			}
			$clean[ $language['code'] ] = $language;
		}
		if ( count( $clean ) > 50 ) {
			return new \WP_Error( 'mg_multilang_too_many', __( 'Too many languages.', 'mg-multilang' ) );
		}
		$default_code = is_string( $default_code ) ? $default_code : '';
		if ( ! isset( $clean[ $default_code ] ) ) {
			return new \WP_Error( 'mg_multilang_invalid_default', __( 'Choose a default language from the list.', 'mg-multilang' ) );
		}
		$clean[ $default_code ]['active'] = true;

		$json = wp_json_encode(
			array(
				'default'   => $default_code,
				'languages' => array_values( $clean ),
			)
		);
		if ( false === $json ) {
			return new \WP_Error( 'mg_multilang_encode', __( 'The languages could not be saved.', 'mg-multilang' ) );
		}
		update_option( self::OPTION, $json, true );
		$this->reload();
		update_option( 'mg_multilang_flush_rewrite', '1', true );

		/**
		 * Fires after the language registry changed.
		 */
		do_action( 'mg_multilang_languages_saved' );
		return true;
	}

	/**
	 * Adds one language at the end of the registry.
	 *
	 * @param array<string, mixed> $language Raw language.
	 * @return true|\WP_Error
	 */
	public function add( array $language ) {
		$all = array_values( $this->all( true ) );
		if ( ! isset( $language['order'] ) ) {
			$language['order'] = count( $all );
		}
		$all[]   = $language;
		$default = $this->default_code();
		if ( '' === $default && isset( $language['code'] ) && is_string( $language['code'] ) ) {
			$default = strtolower( $language['code'] );
		}
		return $this->save( $all, $default );
	}

	/**
	 * Creates a first language from the site locale when none is configured.
	 *
	 * @return void
	 */
	public function ensure_defaults() {
		if ( $this->is_configured() ) {
			return;
		}
		$locale = get_locale();
		$preset = null;
		foreach ( self::presets() as $candidate ) {
			if ( $candidate['locale'] === $locale ) {
				$preset = $candidate;
				break;
			}
		}
		if ( null === $preset ) {
			$code   = strtolower( substr( $locale, 0, 2 ) );
			$preset = array(
				'code'   => preg_match( '/^[a-z]{2}$/', $code ) ? $code : 'en',
				'locale' => preg_match( self::LOCALE_PATTERN, $locale ) ? $locale : 'en_US',
				'name'   => $locale,
				'flag'   => '',
			);
		}
		$preset['order'] = 0;
		$this->save( array( $preset ), $preset['code'] );
	}

	/**
	 * Common languages offered in the "add language" form.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function presets() {
		return array(
			array(
				'code'   => 'pl',
				'locale' => 'pl_PL',
				'name'   => 'Polski',
				'flag'   => 'pl',
			),
			array(
				'code'   => 'en',
				'locale' => 'en_GB',
				'name'   => 'English',
				'flag'   => 'gb',
			),
			array(
				'code'   => 'en',
				'locale' => 'en_US',
				'name'   => 'English',
				'flag'   => 'us',
			),
			array(
				'code'   => 'de',
				'locale' => 'de_DE',
				'name'   => 'Deutsch',
				'flag'   => 'de',
			),
			array(
				'code'   => 'fr',
				'locale' => 'fr_FR',
				'name'   => 'Français',
				'flag'   => 'fr',
			),
			array(
				'code'   => 'es',
				'locale' => 'es_ES',
				'name'   => 'Español',
				'flag'   => 'es',
			),
			array(
				'code'   => 'it',
				'locale' => 'it_IT',
				'name'   => 'Italiano',
				'flag'   => 'it',
			),
			array(
				'code'   => 'pt',
				'locale' => 'pt_PT',
				'name'   => 'Português',
				'flag'   => 'pt',
			),
			array(
				'code'   => 'nl',
				'locale' => 'nl_NL',
				'name'   => 'Nederlands',
				'flag'   => 'nl',
			),
			array(
				'code'   => 'cs',
				'locale' => 'cs_CZ',
				'name'   => 'Čeština',
				'flag'   => 'cz',
			),
			array(
				'code'   => 'sk',
				'locale' => 'sk_SK',
				'name'   => 'Slovenčina',
				'flag'   => 'sk',
			),
			array(
				'code'   => 'uk',
				'locale' => 'uk',
				'name'   => 'Українська',
				'flag'   => 'ua',
			),
			array(
				'code'   => 'lt',
				'locale' => 'lt_LT',
				'name'   => 'Lietuvių',
				'flag'   => 'lt',
			),
			array(
				'code'   => 'sv',
				'locale' => 'sv_SE',
				'name'   => 'Svenska',
				'flag'   => 'se',
			),
			array(
				'code'   => 'da',
				'locale' => 'da_DK',
				'name'   => 'Dansk',
				'flag'   => 'dk',
			),
			array(
				'code'   => 'nb',
				'locale' => 'nb_NO',
				'name'   => 'Norsk bokmål',
				'flag'   => 'no',
			),
			array(
				'code'   => 'fi',
				'locale' => 'fi',
				'name'   => 'Suomi',
				'flag'   => 'fi',
			),
			array(
				'code'   => 'hu',
				'locale' => 'hu_HU',
				'name'   => 'Magyar',
				'flag'   => 'hu',
			),
			array(
				'code'   => 'ro',
				'locale' => 'ro_RO',
				'name'   => 'Română',
				'flag'   => 'ro',
			),
			array(
				'code'   => 'ar',
				'locale' => 'ar',
				'name'   => 'العربية',
				'flag'   => 'sa',
				'rtl'    => true,
			),
			array(
				'code'   => 'he',
				'locale' => 'he_IL',
				'name'   => 'עברית',
				'flag'   => 'il',
				'rtl'    => true,
			),
		);
	}
}
