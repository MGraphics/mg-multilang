<?php
/**
 * SEO head: hreflang alternates with x-default, canonical for language homes, og:locale.
 *
 * @package MG_Multilang
 */

namespace MG\Multilang;

defined( 'ABSPATH' ) || exit;

/**
 * Front-end head tags.
 *
 * x-default points at the default-language URL on every page that has translations
 * (unlike Polylang, which prints it on the front page only, and not at all when the
 * default language is unprefixed).
 */
final class Seo {

	/**
	 * Plugin container.
	 *
	 * @var Plugin
	 */
	private $plugin;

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
		add_action( 'wp_head', array( $this, 'print_head' ), 1 );
	}

	/**
	 * Whether an SEO plugin prints canonical and Open Graph tags itself.
	 *
	 * @return bool
	 */
	public function seo_plugin_active() {
		return defined( 'WPSEO_VERSION' ) || class_exists( 'RankMath', false ) || defined( 'RANK_MATH_VERSION' );
	}

	/**
	 * Alternate URLs of the current page: hreflang => URL, plus x-default.
	 *
	 * Only translations anyone can read are listed (published, public post types).
	 *
	 * @return array<string, string>
	 */
	public function alternates() {
		if ( ! $this->plugin->router()->is_frontend() || is_404() || is_search() || is_feed() ) {
			return array();
		}
		if ( is_singular() ) {
			$post = get_queried_object();
			if ( ! $post instanceof \WP_Post || 'publish' !== $post->post_status || ! is_post_publicly_viewable( $post ) ) {
				return array(); // Drafts, private posts and previews have no alternates.
			}
		}
		$switcher = $this->plugin->switcher();
		$out      = array();
		$default  = $this->plugin->languages()->default_code();
		$x        = null;
		foreach ( $this->plugin->languages()->all() as $code => $language ) {
			$target = $switcher->url_for( $code );
			if ( ! $target['translated'] ) {
				continue;
			}
			$url                          = Switcher::encode_brackets( $target['url'] );
			$out[ $language['hreflang'] ] = $url;
			if ( $code === $default ) {
				$x = $url;
			}
		}
		if ( count( $out ) < 2 ) {
			return array();
		}
		if ( null !== $x ) {
			$out['x-default'] = $x;
		}
		/**
		 * Filters the hreflang alternates of the current page.
		 *
		 * @param array<string, string> $out hreflang => URL.
		 */
		return (array) apply_filters( 'mg_multilang_hreflang', $out );
	}

	/**
	 * Prints the head tags.
	 *
	 * @return void
	 */
	public function print_head() {
		if ( ! $this->plugin->router()->is_frontend() || count( $this->plugin->languages()->all() ) < 2 ) {
			return;
		}
		foreach ( $this->alternates() as $hreflang => $url ) {
			printf( '<link rel="alternate" hreflang="%s" href="%s" />' . "\n", esc_attr( $hreflang ), esc_url( $url ) );
		}
		if ( $this->seo_plugin_active() ) {
			return;
		}
		if ( is_front_page() || ( is_home() && ! get_queried_object() ) ) {
			printf( '<link rel="canonical" href="%s" />' . "\n", esc_url( $this->plugin->links()->home_url( $this->plugin->router()->current() ) ) );
		}
		$current = $this->plugin->languages()->get( $this->plugin->router()->current() );
		if ( $current ) {
			printf( '<meta property="og:locale" content="%s" />' . "\n", esc_attr( $current['locale'] ) );
			foreach ( $this->plugin->languages()->all() as $code => $language ) {
				if ( $code !== $current['code'] ) {
					printf( '<meta property="og:locale:alternate" content="%s" />' . "\n", esc_attr( $language['locale'] ) );
				}
			}
		}
	}
}
