<?php
/**
 * Query filtering: front-end posts and terms are limited to the current language.
 *
 * @package MG_Multilang
 */

namespace MG\Multilang;

defined( 'ABSPATH' ) || exit;

/**
 * Adds language clauses to WP_Query and WP_Term_Query.
 *
 * WP_Query accepts a "lang" argument: a language code, or "all" to disable filtering.
 * On the front end every query of translated post types defaults to the current language.
 */
final class Query {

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
		add_action( 'pre_get_posts', array( $this, 'filter_posts' ), 5 );
		add_filter( 'posts_where', array( $this, 'singular_where' ), 10, 2 );
		add_filter( 'terms_clauses', array( $this, 'filter_terms' ), 10, 3 );
		add_filter( 'request', array( $this, 'resolve_shared_page_path' ), 5 );
	}

	/**
	 * The language a query should be limited to, or null.
	 *
	 * @param mixed $requested Value of the "lang" argument.
	 * @param bool  $is_main   Whether this is the main admin query.
	 * @return string|null
	 */
	private function query_language( $requested, $is_main ) {
		if ( 'all' === $requested ) {
			return null;
		}
		$languages = $this->plugin->languages();
		if ( is_string( $requested ) && '' !== $requested ) {
			return $languages->is_valid( $requested, true ) ? $requested : null;
		}
		$router = $this->plugin->router();
		if ( $router->is_frontend() ) {
			return $router->current();
		}
		if ( in_array( $router->context(), array( 'rest', 'ajax' ), true ) && $router->is_explicit() ) {
			return $router->current();
		}
		if ( $is_main && 'admin' === $router->context() ) {
			// Read-only list-table filter, validated against the registry.
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$lang = isset( $_GET['lang'] ) && is_string( $_GET['lang'] ) ? sanitize_key( wp_unslash( $_GET['lang'] ) ) : '';
			return $languages->is_valid( $lang, true ) ? $lang : null;
		}
		return null;
	}

	/**
	 * Adds the language clause to a posts query.
	 *
	 * @param \WP_Query $query Query.
	 * @return void
	 */
	public function filter_posts( $query ) {
		if ( ! $query instanceof \WP_Query ) {
			return;
		}
		$requested = $query->get( 'lang' );
		$explicit  = is_string( $requested ) && '' !== $requested;
		$lang      = $this->query_language( $requested, $query->is_main_query() );
		if ( null === $lang ) {
			return;
		}

		// Explicit IDs win over the language unless the caller also asked for a language.
		if ( ! $explicit && ( $query->get( 'p' ) || $query->get( 'page_id' ) || $query->get( 'post__in' ) || $query->get( 'attachment_id' ) || $query->get( 'post_parent__in' ) ) ) {
			return;
		}

		if ( $query->is_singular() || $query->is_preview() ) {
			// WP_Query ignores tax_query for singular requests. Shared slugs need the
			// language in the WHERE clause (see singular_where()).
			if ( $explicit || ( $this->plugin->settings()->get( 'shared_slugs' ) && $query->is_main_query() && $this->plugin->router()->is_frontend() ) ) {
				$query->set( 'mg_multilang_singular', $lang );
			}
			return;
		}

		$mode = $this->post_type_mode( $query );
		if ( 'none' === $mode ) {
			return;
		}
		$tt_id = $this->plugin->posts()->term_for( $lang );
		$query->set( 'mg_multilang_lang', $lang );

		$clause = array(
			'taxonomy'         => Posts::TAXONOMY,
			'field'            => 'term_taxonomy_id',
			'terms'            => array( $tt_id ),
			'include_children' => false,
		);
		if ( 'mixed' === $mode ) {
			$clause = array(
				'relation' => 'OR',
				$clause,
				array(
					'taxonomy' => Posts::TAXONOMY,
					'operator' => 'NOT EXISTS',
				),
			);
		}

		$tax_query = $query->get( 'tax_query' );
		if ( ! is_array( $tax_query ) || ! $tax_query ) {
			$tax_query = array( $clause );
		} else {
			$tax_query = array(
				'relation' => 'AND',
				$tax_query,
				$clause,
			);
		}
		$query->set( 'tax_query', $tax_query );
	}

	/**
	 * Whether the query targets translated types only ("uniform"), a mix ("mixed") or none.
	 *
	 * @param \WP_Query $query Query.
	 * @return string uniform|mixed|none
	 */
	private function post_type_mode( $query ) {
		$types = $query->get( 'post_type' );
		if ( empty( $types ) ) {
			if ( $query->is_search() || $query->is_tax() || $query->is_category() || $query->is_tag() ) {
				$types = 'any';
			} elseif ( $query->is_attachment() ) {
				return 'none';
			} else {
				$types = 'post';
			}
		}
		if ( 'any' === $types ) {
			return array() === $this->plugin->posts()->translated_types() ? 'none' : 'mixed';
		}
		$types      = (array) $types;
		$translated = array_filter( $types, array( $this->plugin->posts(), 'is_translated_type' ) );
		if ( ! $translated ) {
			return 'none';
		}
		return count( $translated ) === count( $types ) ? 'uniform' : 'mixed';
	}

	/**
	 * Language condition for singular queries.
	 *
	 * @param string    $where WHERE clause.
	 * @param \WP_Query $query Query.
	 * @return string
	 */
	public function singular_where( $where, $query ) {
		if ( ! $query instanceof \WP_Query ) {
			return $where;
		}
		$lang = $query->get( 'mg_multilang_singular' );
		if ( ! is_string( $lang ) || '' === $lang || ! $this->plugin->languages()->is_valid( $lang, true ) ) {
			return $where;
		}
		global $wpdb;
		$types = $this->plugin->posts()->translated_types();
		if ( ! $types ) {
			return $where;
		}
		$in = implode( ',', array_map( array( $this, 'quote' ), $types ) );
		return $where . " AND ( {$wpdb->posts}.post_type NOT IN ({$in}) OR {$wpdb->posts}.ID IN (" . $this->plugin->groups()->ids_subquery( 'post', $lang ) . ') )';
	}

	/**
	 * Quotes a key for SQL.
	 *
	 * @param string $value Value.
	 * @return string
	 */
	private function quote( $value ) {
		global $wpdb;
		return $wpdb->prepare( '%s', $value );
	}

	/**
	 * With shared slugs, /en/about/ and /about/ are different pages with the same slug:
	 * resolve the page path within the current language.
	 *
	 * @param array<string, mixed> $vars Query vars.
	 * @return array<string, mixed>
	 */
	public function resolve_shared_page_path( $vars ) {
		if ( empty( $vars['pagename'] ) || ! is_string( $vars['pagename'] ) || ! $this->plugin->settings()->get( 'shared_slugs' ) || ! $this->plugin->router()->is_frontend() ) {
			return $vars;
		}
		$id = $this->plugin->slugs()->find_page_by_path( $vars['pagename'], $this->plugin->router()->current() );
		if ( $id ) {
			unset( $vars['pagename'] );
			$vars['page_id'] = $id;
		}
		return $vars;
	}

	/**
	 * Adds the language clause to term queries of translated taxonomies.
	 *
	 * @param array<string, string> $clauses    Query clauses.
	 * @param string[]              $taxonomies Taxonomies.
	 * @param array<string, mixed>  $args       Query arguments.
	 * @return array<string, string>
	 */
	public function filter_terms( $clauses, $taxonomies, $args ) {
		if ( ! empty( $args['object_ids'] ) || ! empty( $args['include'] ) || ! empty( $args['term_taxonomy_id'] ) ) {
			return $clauses;
		}
		$requested = isset( $args['lang'] ) ? $args['lang'] : null;
		$screen    = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$is_main   = $screen && 'edit-tags' === $screen->base && ! empty( $args['mg_multilang_list'] );
		$lang      = $this->query_language( $requested, $is_main );
		if ( null === $lang ) {
			return $clauses;
		}
		$translated = array_values( array_filter( (array) $taxonomies, array( $this->plugin->terms(), 'is_translated_taxonomy' ) ) );
		if ( ! $translated ) {
			return $clauses;
		}
		$in                = implode( ',', array_map( array( $this, 'quote' ), $translated ) );
		$clauses['where'] .= " AND ( tt.taxonomy NOT IN ({$in}) OR t.term_id IN (" . $this->plugin->groups()->ids_subquery( 'term', $lang ) . ') )';
		return $clauses;
	}
}
