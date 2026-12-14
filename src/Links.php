<?php
/**
 * Language-aware URLs: home URL, permalinks and term links.
 *
 * @package MG_Multilang
 */

namespace MG\Multilang;

defined( 'ABSPATH' ) || exit;

/**
 * Builds and filters URLs in directory mode.
 */
final class Links {

	/**
	 * Plugin container.
	 *
	 * @var Plugin
	 */
	private $plugin;

	/**
	 * True while the raw (unfiltered) front page options are read.
	 *
	 * @var bool
	 */
	private $raw_options = false;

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
		add_filter( 'home_url', array( $this, 'filter_home_url' ), 10, 4 );
		add_filter( 'post_link', array( $this, 'filter_post_link' ), 20, 2 );
		add_filter( 'post_type_link', array( $this, 'filter_post_link' ), 20, 2 );
		add_filter( 'page_link', array( $this, 'filter_page_link' ), 20, 2 );
		add_filter( 'term_link', array( $this, 'filter_term_link' ), 20, 2 );
		add_filter( 'option_page_on_front', array( $this, 'filter_front_page_option' ) );
		add_filter( 'option_page_for_posts', array( $this, 'filter_front_page_option' ) );
	}

	/**
	 * Raw home URL without a trailing slash (never filtered by us).
	 *
	 * @return string
	 */
	private function raw_home() {
		return untrailingslashit( (string) get_option( 'home' ) );
	}

	/**
	 * Home URL of a language, with a trailing slash.
	 *
	 * @param string $lang Language code.
	 * @return string
	 */
	public function home_url( $lang ) {
		$default = $this->plugin->languages()->default_code();
		if ( $lang === $default || ! $this->plugin->languages()->is_valid( $lang ) ) {
			return $this->raw_home() . '/';
		}
		return $this->raw_home() . '/' . $lang . '/';
	}

	/**
	 * Adds the current language prefix to home_url() on the front end.
	 *
	 * @param string      $url         URL.
	 * @param string      $path        Requested path.
	 * @param string|null $orig_scheme Requested scheme.
	 * @param int|null    $blog_id     Site ID.
	 * @return string
	 */
	public function filter_home_url( $url, $path = '', $orig_scheme = null, $blog_id = null ) {
		unset( $blog_id );
		$router = $this->plugin->router();
		if ( ! $router->is_frontend() || in_array( $orig_scheme, array( 'rest', 'login', 'login_post', 'admin' ), true ) ) {
			return $url;
		}
		$lang    = $router->current();
		$default = $this->plugin->languages()->default_code();
		if ( $lang === $default && ! ( $router->is_default_prefixed() && $router->is_parsing() ) ) {
			return $url;
		}
		$path = is_string( $path ) ? ltrim( (string) wp_parse_url( $path, PHP_URL_PATH ), '/' ) : '';
		if ( '' !== $path && $router->is_excluded_path( $path ) ) {
			return $url;
		}
		if ( $lang === $default ) {
			// Parsing /pl/...: let WordPress strip the default prefix like a home path.
			return $this->replace_prefix( $url, $lang, true );
		}
		return $this->add_language( $url, $lang );
	}

	/**
	 * Rewrites a local URL into a language: strips any language prefix, then adds the
	 * prefix of $lang (none for the default language). External URLs are returned as is.
	 *
	 * @param string $url  URL.
	 * @param string $lang Language code.
	 * @return string
	 */
	public function add_language( $url, $lang ) {
		return $this->replace_prefix( $url, $lang, false );
	}

	/**
	 * Removes the language prefix of a local URL.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	public function strip_language( $url ) {
		return $this->replace_prefix( $url, $this->plugin->languages()->default_code(), false );
	}

	/**
	 * Language of a local URL (from its prefix); the default language when unprefixed.
	 *
	 * @param string $url URL.
	 * @return string|null Null for external URLs.
	 */
	public function url_language( $url ) {
		$rest = $this->local_rest( $url );
		if ( null === $rest ) {
			return null;
		}
		$lang = $this->plugin->router()->path_language( (string) wp_parse_url( 'http://x' . ( '' === $rest ? '/' : $rest ), PHP_URL_PATH ) );
		return $lang ? $lang : $this->plugin->languages()->default_code();
	}

	/**
	 * The part of a local URL after the home URL ('' or starting with /, ? or #).
	 *
	 * @param string $url URL.
	 * @return string|null Null for external URLs.
	 */
	private function local_rest( $url ) {
		if ( ! is_string( $url ) ) {
			return null;
		}
		$home     = $this->raw_home();
		$home_nos = preg_replace( '#^https?:#i', '', $home );
		$url_nos  = preg_replace( '#^https?:#i', '', $url );
		if ( 0 === stripos( $url_nos, $home_nos ) ) {
			$rest = (string) substr( $url_nos, strlen( $home_nos ) );
		} else {
			$home_path = (string) wp_parse_url( $home, PHP_URL_PATH );
			if ( '' !== $url && '/' === $url[0] && '/' !== substr( $url, 0, 2 ) && ( '' === $home_path || 0 === strpos( $url, $home_path ) ) ) {
				$rest = (string) substr( $url, strlen( $home_path ) ); // Relative URL.
			} else {
				return null;
			}
		}
		if ( '' !== $rest && ! in_array( $rest[0], array( '/', '?', '#' ), true ) ) {
			return null; // e.g. http://example.org.evil.com.
		}
		return $rest;
	}

	/**
	 * Shared implementation of add_language() and strip_language().
	 *
	 * @param string $url          URL.
	 * @param string $lang         Target language.
	 * @param bool   $force_prefix Whether to prefix the default language too.
	 * @return string
	 */
	private function replace_prefix( $url, $lang, $force_prefix ) {
		$rest = $this->local_rest( $url );
		if ( null === $rest ) {
			return $url;
		}
		$head = (string) substr( $url, 0, strlen( $url ) - strlen( $rest ) );
		$rest = $this->strip_prefix_from_rest( $rest );

		$default = $this->plugin->languages()->default_code();
		if ( ( $lang !== $default || $force_prefix ) && $this->plugin->languages()->is_valid( $lang ) ) {
			if ( '' === $rest ) {
				$rest = '/' . $lang;
			} elseif ( '/' === $rest[0] ) {
				$rest = '/' . $lang . $rest;
			} else {
				$rest = '/' . $lang . '/' . $rest;
			}
		}
		return $head . $rest;
	}

	/**
	 * Removes a leading /code segment from the part of a URL after home.
	 *
	 * @param string $rest URL rest.
	 * @return string
	 */
	private function strip_prefix_from_rest( $rest ) {
		if ( '' === $rest || '/' !== $rest[0] ) {
			return $rest;
		}
		$end   = strcspn( $rest, '/?#', 1 ) + 1;
		$first = strtolower( (string) substr( $rest, 1, $end - 1 ) );
		if ( '' !== $first && $this->plugin->languages()->is_valid( $first ) ) {
			$rest = (string) substr( $rest, $end );
		}
		return $rest;
	}

	/**
	 * Permalinks of posts and custom post types carry the post's language.
	 *
	 * @param string           $link URL.
	 * @param \WP_Post|int|null $post Post.
	 * @return string
	 */
	public function filter_post_link( $link, $post ) {
		$lang = $this->plugin->posts()->get_language( $post );
		return $lang ? $this->add_language( $link, $lang ) : $link;
	}

	/**
	 * Page links: language prefix, and a translated front page links to its language home.
	 *
	 * @param string $link    URL.
	 * @param int    $post_id Page ID.
	 * @return string
	 */
	public function filter_page_link( $link, $post_id ) {
		$lang = $this->plugin->posts()->get_language( $post_id );
		if ( ! $lang ) {
			return $link;
		}
		$front = $this->raw_option( 'page_on_front' );
		if ( $front && 'page' === get_option( 'show_on_front' ) ) {
			$translations = $this->plugin->posts()->get_translations( $front );
			if ( in_array( (int) $post_id, array_map( 'intval', $translations ), true ) ) {
				return $this->home_url( $lang );
			}
		}
		return $this->add_language( $link, $lang );
	}

	/**
	 * Term links carry the term's language.
	 *
	 * @param string   $link URL.
	 * @param \WP_Term $term Term.
	 * @return string
	 */
	public function filter_term_link( $link, $term ) {
		$lang = $this->plugin->terms()->get_language( $term );
		return $lang ? $this->add_language( $link, $lang ) : $link;
	}

	/**
	 * Front-end: the static front page and posts page follow the current language.
	 *
	 * @param mixed $value Page ID.
	 * @return mixed
	 */
	public function filter_front_page_option( $value ) {
		if ( $this->raw_options || ! $value || ! $this->plugin->router()->is_frontend() ) {
			return $value;
		}
		$lang = $this->plugin->router()->current();
		$id   = $this->plugin->posts()->get_translation( (int) $value, $lang );
		if ( $id && $id !== (int) $value && 'publish' === get_post_status( $id ) ) {
			return $id;
		}
		return $value;
	}

	/**
	 * Unfiltered page_on_front / page_for_posts.
	 *
	 * @param string $option Option name.
	 * @return int
	 */
	public function raw_option( $option ) {
		$this->raw_options = true;
		$value             = (int) get_option( $option );
		$this->raw_options = false;
		return $value;
	}
}
