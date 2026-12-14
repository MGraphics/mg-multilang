<?php
/**
 * Yoast SEO and Rank Math: per-language sitemaps and translated home titles.
 *
 * @package MG_Multilang
 */

namespace MG\Multilang\Integrations;

use MG\Multilang\Plugin;

defined( 'ABSPATH' ) || exit;

/**
 * Adapter for the two SEO plugins used on MGraphics sites.
 *
 * Sitemaps: their sitemap URLs carry the language prefix (/en/sitemap_index.xml), so the
 * current language is known; we add a language condition to their post queries (their
 * term queries go through get_terms, which Query already filters). Rank Math's sitemap
 * cache is turned off, because its cache keys do not know the language.
 *
 * Head: both plugins print canonical and og:locale from get_permalink() and get_locale(),
 * which are already language-aware; Seo prints only hreflang then. Neither prints
 * hreflang, so there is nothing to de-duplicate.
 *
 * Home page title and description of a blog-style front page are registered as strings.
 */
final class Seo_Plugins {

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
	 * Hooks (they only fire when the SEO plugin runs).
	 *
	 * @return void
	 */
	public function register() {
		add_filter( 'wpseo_posts_where', array( $this, 'yoast_where' ), 10, 2 );
		add_filter( 'wpseo_typecount_where', array( $this, 'yoast_where' ), 10, 2 );
		add_filter( 'rank_math/sitemap/get_posts/where', array( $this, 'rank_math_where' ), 10, 2 );
		add_filter( 'rank_math/sitemap/post_count/where', array( $this, 'rank_math_where' ), 10, 2 );
		add_filter( 'rank_math/sitemap/enable_caching', array( $this, 'rank_math_caching' ) );
		add_filter( 'robots_txt', array( $this, 'robots_txt' ), 30, 2 );
		add_action( 'init', array( $this, 'register_strings' ), 30 );
		add_filter( 'wpseo_title', array( $this, 'home_title' ) );
		add_filter( 'wpseo_metadesc', array( $this, 'home_description' ) );
		add_filter( 'rank_math/frontend/title', array( $this, 'home_title' ) );
		add_filter( 'rank_math/frontend/description', array( $this, 'home_description' ) );
	}

	/**
	 * Whether sitemaps are split per language.
	 *
	 * @return bool
	 */
	private function split() {
		return (bool) $this->plugin->settings()->get( 'sitemaps' ) && count( $this->plugin->languages()->all() ) > 1 && $this->plugin->router()->is_frontend();
	}

	/**
	 * SQL condition limiting posts to the current language.
	 *
	 * @param string $id_column Column holding the post ID.
	 * @return string
	 */
	private function condition( $id_column ) {
		return ' AND ' . $id_column . ' IN (' . $this->plugin->groups()->ids_subquery( 'post', $this->plugin->router()->current() ) . ')';
	}

	/**
	 * Yoast post sitemaps.
	 *
	 * @param string|false $where     WHERE fragment.
	 * @param string       $post_type Post type.
	 * @return string|false
	 */
	public function yoast_where( $where, $post_type ) {
		if ( ! $this->split() || ! $this->plugin->posts()->is_translated_type( (string) $post_type ) ) {
			return $where;
		}
		global $wpdb;
		return ( is_string( $where ) ? $where : '' ) . $this->condition( $wpdb->posts . '.ID' );
	}

	/**
	 * Rank Math post sitemaps (its queries alias the posts table as "p").
	 *
	 * @param string       $where      WHERE fragment.
	 * @param string|array $post_types Post type(s).
	 * @return string
	 */
	public function rank_math_where( $where, $post_types ) {
		$types = (array) $post_types;
		if ( ! $this->split() || ! $types || array_diff( $types, $this->plugin->posts()->translated_types() ) ) {
			return $where;
		}
		return ( is_string( $where ) ? $where : '' ) . $this->condition( 'p.ID' );
	}

	/**
	 * Rank Math sitemap cache off when sitemaps are split per language.
	 *
	 * @param bool $enabled Enabled.
	 * @return bool
	 */
	public function rank_math_caching( $enabled ) {
		return ( (bool) $this->plugin->settings()->get( 'sitemaps' ) && count( $this->plugin->languages()->all() ) > 1 ) ? false : $enabled;
	}

	/**
	 * Lists the SEO plugin's sitemap index of every language in robots.txt.
	 *
	 * @param string $output Robots.txt.
	 * @param bool   $public Whether the site is public.
	 * @return string
	 */
	public function robots_txt( $output, $public ) {
		$yoast = defined( 'WPSEO_VERSION' ) && class_exists( 'WPSEO_Options' ) && \WPSEO_Options::get( 'enable_xml_sitemap' );
		$rank  = class_exists( 'RankMath\\Helper' ) && method_exists( 'RankMath\\Helper', 'is_module_active' ) && \RankMath\Helper::is_module_active( 'sitemap' );
		if ( ! $public || ( ! $yoast && ! $rank ) || ! $this->plugin->settings()->get( 'sitemaps' ) ) {
			return $output;
		}
		foreach ( $this->plugin->languages()->codes() as $code ) {
			if ( $code !== $this->plugin->languages()->default_code() ) {
				$output .= 'Sitemap: ' . esc_url_raw( $this->plugin->links()->home_url( $code ) . 'sitemap_index.xml' ) . "\n";
			}
		}
		return $output;
	}

	/**
	 * Registers the home title and description of the SEO plugin as strings.
	 *
	 * @return void
	 */
	public function register_strings() {
		$strings = $this->plugin->strings();
		if ( defined( 'WPSEO_VERSION' ) ) {
			$titles = get_option( 'wpseo_titles' );
			if ( is_array( $titles ) ) {
				$strings->register_string( 'home_title', isset( $titles['title-home-wpseo'] ) ? (string) $titles['title-home-wpseo'] : '', 'SEO' );
				$strings->register_string( 'home_description', isset( $titles['metadesc-home-wpseo'] ) ? (string) $titles['metadesc-home-wpseo'] : '', 'SEO', true );
			}
		}
		if ( defined( 'RANK_MATH_VERSION' ) ) {
			$titles = get_option( 'rank-math-options-titles' );
			if ( is_array( $titles ) ) {
				$strings->register_string( 'home_title', isset( $titles['homepage_title'] ) ? (string) $titles['homepage_title'] : '', 'SEO' );
				$strings->register_string( 'home_description', isset( $titles['homepage_description'] ) ? (string) $titles['homepage_description'] : '', 'SEO', true );
			}
		}
	}

	/**
	 * Translation of an SEO home string, if any.
	 *
	 * @param string $name  String name.
	 * @param string $value Current value.
	 * @return string
	 */
	private function home_string( $name, $value ) {
		if ( ! $this->plugin->router()->is_frontend() || ! is_home() || ! is_front_page() ) {
			return $value;
		}
		$lang = $this->plugin->router()->current();
		if ( $lang === $this->plugin->languages()->default_code() ) {
			return $value;
		}
		$translated = $this->plugin->strings()->get_translation( $name, 'SEO', $lang );
		if ( '' === $translated ) {
			return $value;
		}
		if ( function_exists( 'wpseo_replace_vars' ) && defined( 'WPSEO_VERSION' ) ) {
			$translated = (string) wpseo_replace_vars( $translated, array() );
		} elseif ( class_exists( 'RankMath\\Helper' ) && method_exists( 'RankMath\\Helper', 'replace_vars' ) ) {
			$translated = (string) \RankMath\Helper::replace_vars( $translated );
		}
		return wp_strip_all_tags( $translated );
	}

	/**
	 * Home title.
	 *
	 * @param string $title Title.
	 * @return string
	 */
	public function home_title( $title ) {
		return $this->home_string( 'home_title', (string) $title );
	}

	/**
	 * Home description.
	 *
	 * @param string $description Description.
	 * @return string
	 */
	public function home_description( $description ) {
		return $this->home_string( 'home_description', (string) $description );
	}
}
