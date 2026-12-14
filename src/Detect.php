<?php
/**
 * First-visit browser language detection on the site root only.
 *
 * @package MG_Multilang
 */

namespace MG\Multilang;

defined( 'ABSPATH' ) || exit;

/**
 * Browser language detection.
 *
 * Server mode: a GET or HEAD of the exact site root, without a query string, from a
 * visitor who is not a bot and did not come from this site, gets a 302 to the
 * remembered (cookie) or preferred (Accept-Language) language home. Deep links are
 * never redirected. The root response and the redirect send
 * "Cache-Control: private, no-store" and "Vary: Accept-Language, Cookie".
 * Cloudflare ignores Vary on HTML, so the root needs a cache-bypass rule there
 * (see README), or use JS mode, which keeps the root cacheable.
 */
final class Detect {

	const COOKIE = 'mlang';

	const BOTS = '/bot\b|bot\/|crawl|spider|slurp|mediapartners|facebookexternalhit|facebot|embedly|quora link preview|outbrain|pinterest|vkshare|w3c_validator|lighthouse|pagespeed|bingpreview|yandex|baidu|duckduckgo|semrush|ahrefs|petalbot|applebot|ia_archiver|archive\.org|telegrambot|whatsapp|slackbot|discordbot|linkedinbot|skypeuripreview/i';

	/**
	 * Plugin container.
	 *
	 * @var Plugin
	 */
	private $plugin;

	/**
	 * Headers sent (kept for tests).
	 *
	 * @var string[]
	 */
	public $sent_headers = array();

	/**
	 * Cookies set (kept for tests): name => value.
	 *
	 * @var array<string, string>
	 */
	public $sent_cookies = array();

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
		add_action( 'template_redirect', array( $this, 'maybe_redirect' ), 0 );
		add_action( 'wp_head', array( $this, 'print_js_detection' ), 0 );
	}

	/**
	 * Detection mode: off, server or js.
	 *
	 * @return string
	 */
	public function mode() {
		$mode = (string) $this->plugin->settings()->get( 'detect' );
		return count( $this->plugin->languages()->all() ) > 1 ? $mode : 'off';
	}

	/**
	 * Whether the request is a plain visit of the site root.
	 *
	 * @return bool
	 */
	public function is_root_visit() {
		$router = $this->plugin->router();
		if ( ! $router->is_frontend() || $router->is_excluded() || '' !== $router->request_path() ) {
			return false;
		}
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';
		if ( ! in_array( $method, array( 'GET', 'HEAD' ), true ) ) {
			return false;
		}
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- only checked for "?".
		return false === strpos( $uri, '?' );
	}

	/**
	 * Whether the visitor is a known crawler or preview bot.
	 *
	 * @return bool
	 */
	public function is_bot() {
		$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? substr( (string) wp_unslash( $_SERVER['HTTP_USER_AGENT'] ), 0, 512 ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- matched, never output.
		return '' === $ua || (bool) preg_match( self::BOTS, $ua );
	}

	/**
	 * Whether the visitor came from a page of this site.
	 *
	 * @return bool
	 */
	public function has_same_site_referer() {
		$referer = isset( $_SERVER['HTTP_REFERER'] ) ? (string) wp_unslash( $_SERVER['HTTP_REFERER'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- host compared only.
		if ( '' === $referer ) {
			return false;
		}
		$host = wp_parse_url( substr( $referer, 0, 2048 ), PHP_URL_HOST );
		return is_string( $host ) && strtolower( $host ) === strtolower( (string) wp_parse_url( (string) get_option( 'home' ), PHP_URL_HOST ) );
	}

	/**
	 * Language stored in the cookie, if it is an active language.
	 *
	 * @return string|null
	 */
	public function cookie_language() {
		if ( ! isset( $_COOKIE[ self::COOKIE ] ) || ! is_string( $_COOKIE[ self::COOKIE ] ) ) {
			return null;
		}
		$value = sanitize_key( wp_unslash( $_COOKIE[ self::COOKIE ] ) );
		return $this->plugin->languages()->is_valid( $value ) ? $value : null;
	}

	/**
	 * The language a root visit should land in.
	 *
	 * @return string
	 */
	public function preferred_language() {
		$cookie = $this->cookie_language();
		if ( null !== $cookie ) {
			return $cookie;
		}
		$header = isset( $_SERVER['HTTP_ACCEPT_LANGUAGE'] ) ? wp_unslash( $_SERVER['HTTP_ACCEPT_LANGUAGE'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- parsed with bounded patterns.
		$match  = Accept_Language::match( $header, $this->plugin->languages()->all() );
		return null !== $match ? $match : $this->plugin->languages()->default_code();
	}

	/**
	 * Server mode: redirects a first root visit to the preferred language home.
	 *
	 * @return void
	 */
	public function maybe_redirect() {
		if ( 'server' !== $this->mode() || ! $this->is_root_visit() ) {
			return;
		}
		$this->header( 'Cache-Control: private, no-store, max-age=0' );
		$this->header( 'Vary: Accept-Language, Cookie' );
		if ( defined( 'DONOTCACHEPAGE' ) === false ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- standard page-cache constant.
		}
		if ( $this->is_bot() || $this->has_same_site_referer() ) {
			return;
		}
		$lang = $this->preferred_language();
		if ( null === $this->cookie_language() ) {
			$this->set_cookie( $lang );
		}
		if ( $lang === $this->plugin->languages()->default_code() ) {
			return;
		}
		$target = $this->plugin->links()->home_url( $lang );
		if ( wp_safe_redirect( $target, 302, 'MG Multilang' ) ) {
			/** This filter is documented in src/Router.php */
			if ( apply_filters( 'mg_multilang_exit_after_redirect', true ) ) {
				exit;
			}
		}
	}

	/**
	 * Sets the language cookie (1 year, SameSite=Lax, Secure on HTTPS).
	 *
	 * @param string $lang Language code.
	 * @return void
	 */
	public function set_cookie( $lang ) {
		if ( ! $this->plugin->languages()->is_valid( $lang ) ) {
			return;
		}
		$this->sent_cookies[ self::COOKIE ] = $lang;
		if ( headers_sent() ) {
			return;
		}
		setcookie(
			self::COOKIE,
			$lang,
			array(
				'expires'  => time() + YEAR_IN_SECONDS,
				'path'     => defined( 'COOKIEPATH' ) && COOKIEPATH ? COOKIEPATH : '/',
				'secure'   => is_ssl(),
				'httponly' => false,
				'samesite' => 'Lax',
			)
		);
	}

	/**
	 * Sends a header (recorded for tests).
	 *
	 * @param string $header Header line.
	 * @return void
	 */
	private function header( $header ) {
		$this->sent_headers[] = $header;
		if ( ! headers_sent() ) {
			header( $header );
		}
	}

	/**
	 * JS mode: a small inline script on the root page redirects a first visit.
	 * The HTML stays cacheable; the script reads the cookie and navigator.languages.
	 *
	 * @return void
	 */
	public function print_js_detection() {
		if ( 'js' !== $this->mode() || ! $this->is_root_visit() ) {
			return;
		}
		$map = array();
		foreach ( $this->plugin->languages()->all() as $code => $language ) {
			$map[] = array(
				'code' => $code,
				'tags' => array_values( array_unique( array( strtolower( $code ), strtolower( $language['hreflang'] ), strtolower( str_replace( '_', '-', $language['locale'] ) ) ) ) ),
				'url'  => $this->plugin->links()->home_url( $code ),
			);
		}
		$config = array(
			'cookie'  => self::COOKIE,
			'default' => $this->plugin->languages()->default_code(),
			'langs'   => $map,
			'secure'  => is_ssl(),
		);
		$script = 'window.mgMultilangDetect=' . wp_json_encode( $config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES ) . ';' . $this->js_source();
		wp_print_inline_script_tag( $script, array( 'id' => 'mg-multilang-detect' ) );
	}

	/**
	 * Source of the JS detection snippet.
	 *
	 * @return string
	 */
	private function js_source() {
		$file   = MG_MULTILANG_DIR . '/assets/js/detect.js';
		$source = is_readable( $file ) ? (string) file_get_contents( $file ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file.
		return $source;
	}
}
