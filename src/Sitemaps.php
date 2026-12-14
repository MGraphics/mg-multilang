<?php
/**
 * Core wp-sitemap per language: /wp-sitemap.xml (default), /en/wp-sitemap.xml, ...
 *
 * @package MG_Multilang
 */

namespace MG\Multilang;

defined( 'ABSPATH' ) || exit;

/**
 * Splits the core sitemaps per language.
 *
 * Sitemap requests are ordinary front-end requests, so the language prefix sets the
 * current language and Query limits the posts and terms providers to it. Each language
 * thus has its own index; robots.txt lists all of them.
 */
final class Sitemaps {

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
		add_filter( 'wp_sitemaps_add_provider', array( $this, 'filter_provider' ), 10, 2 );
		add_filter( 'wp_sitemaps_posts_query_args', array( $this, 'filter_posts_args' ), 10, 2 );
		add_filter( 'wp_sitemaps_taxonomies_query_args', array( $this, 'filter_terms_args' ), 10, 2 );
		add_filter( 'robots_txt', array( $this, 'robots_txt' ), 20, 2 );
	}

	/**
	 * Whether per-language sitemaps are on.
	 *
	 * @return bool
	 */
	private function enabled() {
		return (bool) $this->plugin->settings()->get( 'sitemaps' ) && count( $this->plugin->languages()->all() ) > 1;
	}

	/**
	 * Users have no language: list them in the default language's sitemap only.
	 *
	 * @param mixed  $provider Provider.
	 * @param string $name     Provider name.
	 * @return mixed
	 */
	public function filter_provider( $provider, $name ) {
		if ( $this->enabled() && 'users' === $name && $this->plugin->router()->current() !== $this->plugin->languages()->default_code() ) {
			return false;
		}
		return $provider;
	}

	/**
	 * Posts of the current sitemap language (or all languages when the split is off).
	 *
	 * @param array<string, mixed> $args      Query args.
	 * @param string               $post_type Post type.
	 * @return array<string, mixed>
	 */
	public function filter_posts_args( $args, $post_type ) {
		unset( $post_type );
		$args['lang'] = $this->enabled() ? $this->plugin->router()->current() : 'all';
		return $args;
	}

	/**
	 * Terms of the current sitemap language.
	 *
	 * @param array<string, mixed> $args     Query args.
	 * @param string               $taxonomy Taxonomy.
	 * @return array<string, mixed>
	 */
	public function filter_terms_args( $args, $taxonomy ) {
		unset( $taxonomy );
		$args['lang'] = $this->enabled() ? $this->plugin->router()->current() : 'all';
		return $args;
	}

	/**
	 * Lists every language's sitemap index in robots.txt.
	 *
	 * @param string $output Robots.txt content.
	 * @param bool   $is_public Whether the site is public.
	 * @return string
	 */
	public function robots_txt( $output, $is_public ) {
		if ( ! $is_public || ! $this->enabled() || ! function_exists( 'wp_sitemaps_get_server' ) || ! wp_sitemaps_get_server()->sitemaps_enabled() ) {
			return $output;
		}
		foreach ( $this->plugin->languages()->all() as $code => $language ) {
			if ( $code === $this->plugin->languages()->default_code() ) {
				continue;
			}
			$output .= 'Sitemap: ' . esc_url_raw( $this->plugin->links()->home_url( $code ) . 'wp-sitemap.xml' ) . "\n";
		}
		return $output;
	}
}
