<?php
/**
 * Request language: which language the current request is in.
 *
 * @package MG_Multilang
 */

namespace MG\Multilang;

defined( 'ABSPATH' ) || exit;

/**
 * Directory-mode router: /en/... and /de/... are prefixed, the default language is not.
 *
 * The language is read off the request path before WordPress parses the request.
 * Rewrite rules stay language-independent: Links::filter_home_url() adds the
 * prefix to home_url(), so WP::parse_request() strips it like a home path.
 */
final class Router {

	/**
	 * Paths that never carry a language and are never redirected.
	 */
	const SYSTEM_PATHS = array( 'wp-admin', 'wp-json', 'wp-login.php', 'wp-content', 'wp-includes', 'wp-cron.php', 'xmlrpc.php', 'wp-signup.php', 'wp-activate.php', 'wp-trackback.php', 'wp-comments-post.php', 'wp-mail.php', 'favicon.ico', 'robots.txt' );

	/**
	 * Plugin container.
	 *
	 * @var Plugin
	 */
	private $plugin;

	/**
	 * Current language code.
	 *
	 * @var string
	 */
	private $current = '';

	/**
	 * Request context: frontend, admin, rest, ajax, cron or cli.
	 *
	 * @var string
	 */
	private $context = 'frontend';

	/**
	 * Whether the language was set explicitly (URL prefix, REST or AJAX lang parameter).
	 *
	 * @var bool
	 */
	private $explicit = false;

	/**
	 * Set when the default language was requested with its prefix (/pl/...).
	 *
	 * @var bool
	 */
	private $default_prefixed = false;

	/**
	 * Whether the request path is excluded from language handling.
	 *
	 * @var bool
	 */
	private $excluded = false;

	/**
	 * True between do_parse_request and parse_request.
	 *
	 * @var bool
	 */
	private $parsing = false;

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
		$this->detect_context();
		$this->detect_language();

		add_filter( 'do_parse_request', array( $this, 'on_parse_request' ), 1 );
		add_action( 'parse_request', array( $this, 'on_parsed_request' ), 0 );
		add_filter( 'locale', array( $this, 'filter_locale' ), 20 );
		add_action( 'rest_api_init', array( $this, 'on_rest_init' ), 0 );
		add_action( 'template_redirect', array( $this, 'canonical_redirect' ), 1 );
		add_action( 'after_setup_theme', array( $this, 'apply_text_direction' ), 1 );
		add_action( 'mg_multilang_languages_saved', array( $this, 'detect_language' ) );
	}

	/**
	 * Detects what kind of request this is.
	 *
	 * @return void
	 */
	private function detect_context() {
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			$this->context = 'cli';
		} elseif ( wp_doing_cron() ) {
			$this->context = 'cron';
		} elseif ( wp_doing_ajax() ) {
			$this->context = 'ajax';
		} elseif ( is_admin() ) {
			$this->context = 'admin';
		} elseif ( $this->is_rest_path( $this->request_path() ) ) {
			$this->context = 'rest';
		} else {
			$this->context = 'frontend';
		}
	}

	/**
	 * Request context.
	 *
	 * @return string
	 */
	public function context() {
		return $this->context;
	}

	/**
	 * Whether this is a front-end page request.
	 *
	 * @return bool
	 */
	public function is_frontend() {
		return 'frontend' === $this->context;
	}

	/**
	 * Overrides the context (tests and WP-CLI rendering).
	 *
	 * @param string $context Context.
	 * @return void
	 */
	public function set_context( $context ) {
		$this->context = $context;
	}

	/**
	 * Current language code (the default language when nothing else applies).
	 *
	 * @return string
	 */
	public function current() {
		if ( '' === $this->current || ! $this->plugin->languages()->is_valid( $this->current ) ) {
			return $this->plugin->languages()->default_code();
		}
		return $this->current;
	}

	/**
	 * Whether the current language came from the URL or a lang parameter.
	 *
	 * @return bool
	 */
	public function is_explicit() {
		return $this->explicit;
	}

	/**
	 * Whether the request path is excluded from language handling.
	 *
	 * @return bool
	 */
	public function is_excluded() {
		return $this->excluded;
	}

	/**
	 * Sets the current language.
	 *
	 * @param string $lang     Language code.
	 * @param bool   $explicit Whether it was requested explicitly.
	 * @return void
	 */
	public function set_current( $lang, $explicit = true ) {
		if ( $this->plugin->languages()->is_valid( $lang ) ) {
			$this->current  = $lang;
			$this->explicit = $explicit;
		}
	}

	/**
	 * Runs a callback with another current language.
	 *
	 * @param string   $lang     Language code.
	 * @param callable $callback Callback.
	 * @return mixed
	 */
	public function with_language( $lang, callable $callback ) {
		$previous          = array( $this->current, $this->explicit );
		$this->current     = $lang;
		$this->explicit    = true;
		try {
			return $callback();
		} finally {
			list( $this->current, $this->explicit ) = $previous;
		}
	}

	/**
	 * Path of the current request relative to the home path, without slashes at the ends.
	 *
	 * @return string
	 */
	public function request_path() {
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- parsed, never echoed.
		$uri = is_string( $uri ) ? substr( $uri, 0, 2048 ) : '';
		return self::relative_path( (string) wp_parse_url( $uri, PHP_URL_PATH ) );
	}

	/**
	 * Strips the home path from an absolute URL path.
	 *
	 * @param string $path URL path such as /blog/en/about/.
	 * @return string Path such as en/about.
	 */
	public static function relative_path( $path ) {
		$path      = trim( (string) $path, '/' );
		$home_path = trim( (string) wp_parse_url( (string) get_option( 'home' ), PHP_URL_PATH ), '/' );
		if ( '' !== $home_path ) {
			if ( $path === $home_path ) {
				return '';
			}
			if ( 0 === strpos( $path . '/', $home_path . '/' ) ) {
				$path = (string) substr( $path, strlen( $home_path ) + 1 );
			}
		}
		return trim( $path, '/' );
	}

	/**
	 * Whether a relative path is a REST API path.
	 *
	 * @param string $path Relative path.
	 * @return bool
	 */
	private function is_rest_path( $path ) {
		$prefix = function_exists( 'rest_get_url_prefix' ) ? rest_get_url_prefix() : 'wp-json';
		if ( 0 === strpos( $path . '/', trim( $prefix, '/' ) . '/' ) ) {
			return true;
		}
		return isset( $_GET['rest_route'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing.
	}

	/**
	 * Whether a relative path is excluded from language handling (system paths and the
	 * configured list, e.g. activate and .well-known).
	 *
	 * @param string $path Relative path.
	 * @return bool
	 */
	public function is_excluded_path( $path ) {
		$path = trim( (string) $path, '/' );
		if ( '' === $path ) {
			return false;
		}
		$excluded = array_merge( self::SYSTEM_PATHS, (array) $this->plugin->settings()->get( 'excluded_paths' ) );
		/**
		 * Filters the paths excluded from language handling and redirects.
		 *
		 * @param string[] $excluded Relative paths, e.g. "activate".
		 */
		$excluded = (array) apply_filters( 'mg_multilang_excluded_paths', $excluded );
		foreach ( $excluded as $prefix ) {
			$prefix = trim( (string) $prefix, '/' );
			if ( '' !== $prefix && ( $path === $prefix || 0 === strpos( $path, $prefix . '/' ) ) ) {
				return true;
			}
		}
		// PHP endpoints (wp-*.php and others) never carry a language.
		return (bool) preg_match( '/\.php$/', strtok( $path, '/' ) );
	}

	/**
	 * Language prefix of a relative path.
	 *
	 * @param string $path Relative path such as en/about.
	 * @return string|null Code of an active language, or null.
	 */
	public function path_language( $path ) {
		$first = strtok( trim( (string) $path, '/' ), '/' );
		if ( false === $first || strlen( $first ) > 15 ) {
			return null;
		}
		$first = strtolower( $first );
		return $this->plugin->languages()->is_valid( $first ) ? $first : null;
	}

	/**
	 * Reads the language off the request.
	 *
	 * @return void
	 */
	public function detect_language() {
		$this->current          = '';
		$this->explicit         = false;
		$this->default_prefixed = false;
		$this->excluded         = false;
		$default                = $this->plugin->languages()->default_code();

		if ( 'frontend' === $this->context ) {
			$path = $this->request_path();
			if ( $this->is_excluded_path( $path ) ) {
				$this->excluded = true;
				$this->current  = $default;
				return;
			}
			$lang = $this->path_language( $path );
			if ( null !== $lang ) {
				$this->current  = $lang;
				$this->explicit = true;
				if ( $lang === $default ) {
					$this->default_prefixed = true;
				}
				return;
			}
			$this->current = $default;
			return;
		}

		if ( in_array( $this->context, array( 'rest', 'ajax' ), true ) ) {
			$this->read_lang_param();
		}
	}

	/**
	 * Reads ?lang= on REST and AJAX requests.
	 *
	 * @return void
	 */
	private function read_lang_param() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only language choice, validated against the registry.
		$lang = isset( $_GET['lang'] ) && is_string( $_GET['lang'] ) ? sanitize_key( wp_unslash( $_GET['lang'] ) ) : '';
		if ( '' !== $lang && $this->plugin->languages()->is_valid( $lang ) ) {
			$this->current  = $lang;
			$this->explicit = true;
		}
	}

	/**
	 * Re-reads the language right before WordPress parses the request.
	 *
	 * @param bool $parse Whether to parse the request.
	 * @return bool Unchanged.
	 */
	public function on_parse_request( $parse ) {
		if ( 'frontend' === $this->context || 'rest' === $this->context ) {
			$this->context = $this->is_rest_path( $this->request_path() ) ? 'rest' : 'frontend';
			$this->detect_language();
			$this->parsing = true;
		}
		return $parse;
	}

	/**
	 * Request parsed.
	 *
	 * @return void
	 */
	public function on_parsed_request() {
		$this->parsing = false;
	}

	/**
	 * Whether WordPress is parsing the request right now.
	 *
	 * @return bool
	 */
	public function is_parsing() {
		return $this->parsing;
	}

	/**
	 * REST requests: the language comes from ?lang=.
	 *
	 * @return void
	 */
	public function on_rest_init() {
		if ( 'frontend' === $this->context && $this->is_rest_path( $this->request_path() ) ) {
			$this->context = 'rest';
			$this->current = '';
			$this->read_lang_param();
		}
	}

	/**
	 * Whether the default language prefix is being stripped during parsing.
	 *
	 * @return bool
	 */
	public function is_default_prefixed() {
		return $this->default_prefixed;
	}

	/**
	 * Front-end locale follows the current language.
	 *
	 * @param string $locale Locale.
	 * @return string
	 */
	public function filter_locale( $locale ) {
		if ( 'frontend' !== $this->context && ! ( $this->explicit && in_array( $this->context, array( 'rest', 'ajax' ), true ) ) ) {
			return $locale;
		}
		$language = $this->plugin->languages()->get( $this->current() );
		return $language ? $language['locale'] : $locale;
	}

	/**
	 * Applies the RTL flag of the current language.
	 *
	 * @return void
	 */
	public function apply_text_direction() {
		if ( 'frontend' !== $this->context ) {
			return;
		}
		$language = $this->plugin->languages()->get( $this->current() );
		if ( $language && $language['rtl'] && isset( $GLOBALS['wp_locale'] ) && $GLOBALS['wp_locale'] instanceof \WP_Locale ) {
			$GLOBALS['wp_locale']->text_direction = 'rtl';
		}
	}

	/**
	 * Canonical redirects (301), built from our own link map only:
	 * - /pl/x (default language with prefix) goes to /x;
	 * - a post or term requested under the wrong language prefix goes to its own URL.
	 *
	 * @return void
	 */
	public function canonical_redirect() {
		if ( 'frontend' !== $this->context || $this->excluded || is_preview() || is_customize_preview() ) {
			return;
		}
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';
		if ( ! in_array( $method, array( 'GET', 'HEAD' ), true ) ) {
			return;
		}
		$target = null;
		if ( is_singular() ) {
			$post = get_queried_object();
			if ( $post instanceof \WP_Post && 'publish' === $post->post_status ) {
				$lang = $this->plugin->posts()->get_language( $post );
				if ( $this->default_prefixed || ( $lang && $lang !== $this->current() && $this->plugin->languages()->is_valid( $lang ) ) ) {
					$target = get_permalink( $post );
				}
			}
		} elseif ( is_category() || is_tag() || is_tax() ) {
			$term = get_queried_object();
			if ( $term instanceof \WP_Term ) {
				$lang = $this->plugin->terms()->get_language( $term );
				if ( $this->default_prefixed || ( $lang && $lang !== $this->current() && $this->plugin->languages()->is_valid( $lang ) ) ) {
					$link   = get_term_link( $term );
					$target = is_wp_error( $link ) ? null : $link;
				}
			}
		} elseif ( $this->default_prefixed && ( is_front_page() || is_home() ) ) {
			$target = $this->plugin->links()->home_url( $this->plugin->languages()->default_code() );
		}
		if ( $target && wp_safe_redirect( $target, 301, 'MG Multilang' ) ) {
			$this->stop();
		}
	}

	/**
	 * Ends the request after a redirect (replaceable in tests).
	 *
	 * @return void
	 */
	private function stop() {
		/**
		 * Lets tests intercept the end of a redirect.
		 *
		 * @param bool $exit Whether to exit.
		 */
		if ( apply_filters( 'mg_multilang_exit_after_redirect', true ) ) {
			exit;
		}
	}
}
