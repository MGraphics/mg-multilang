<?php
/**
 * Translated URL bases and shared slugs.
 *
 * @package MG_Multilang
 */

namespace MG\Multilang;

defined( 'ABSPATH' ) || exit;

/**
 * Translated slugs: per-language bases for custom post types, their archives,
 * taxonomies, author, pagination, search and feeds. Links get the translated base;
 * rewrite rules get a copy of each rule with the translated base, inserted right
 * after the original so it is not shadowed by catch-all rules.
 *
 * Shared slugs: the same post slug may be used once per language.
 *
 * Slugs are sanitized with sanitize_title and quoted with preg_quote before they reach
 * a rewrite pattern (security rule 10).
 */
final class Slugs {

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
		add_filter( 'rewrite_rules_array', array( $this, 'rewrite_rules' ), 20 );
		add_filter( 'post_type_link', array( $this, 'filter_post_type_link' ), 30, 2 );
		add_filter( 'post_type_archive_link', array( $this, 'filter_current_link' ), 30 );
		add_filter( 'term_link', array( $this, 'filter_term_link' ), 30, 3 );
		add_filter( 'author_link', array( $this, 'filter_current_link' ), 30 );
		add_filter( 'search_link', array( $this, 'filter_current_link' ), 30 );
		add_filter( 'get_pagenum_link', array( $this, 'filter_pagenum_link' ), 30 );
		add_filter( 'feed_link', array( $this, 'filter_current_link' ), 30 );
		add_filter( 'post_comments_feed_link', array( $this, 'filter_current_link' ), 30 );
		add_filter( 'wp_unique_post_slug', array( $this, 'unique_post_slug' ), 20, 6 );
	}

	/**
	 * Translatable bases: key => label, original slug and kind (leading or segment).
	 *
	 * @return array<string, array{label:string, slug:string, kind:string}>
	 */
	public function bases() {
		global $wp_rewrite;
		$bases = array();
		foreach ( $this->plugin->posts()->translated_types() as $type ) {
			$object = get_post_type_object( $type );
			if ( ! $object || ! $object->public || in_array( $type, array( 'post', 'page' ), true ) || ! is_array( $object->rewrite ) || empty( $object->rewrite['slug'] ) ) {
				continue;
			}
			$bases[ 'post_type:' . $type ] = array(
				/* translators: %s: post type name */
				'label' => sprintf( __( '%s (single)', 'mg-multilang' ), $object->labels->name ),
				'slug'  => trim( (string) $object->rewrite['slug'], '/' ),
				'kind'  => 'leading',
			);
			if ( $object->has_archive ) {
				$archive = true === $object->has_archive ? (string) $object->rewrite['slug'] : (string) $object->has_archive;
				if ( trim( $archive, '/' ) !== $bases[ 'post_type:' . $type ]['slug'] ) {
					$bases[ 'archive:' . $type ] = array(
						/* translators: %s: post type name */
						'label' => sprintf( __( '%s (archive)', 'mg-multilang' ), $object->labels->name ),
						'slug'  => trim( $archive, '/' ),
						'kind'  => 'leading',
					);
				}
			}
		}
		foreach ( $this->plugin->terms()->translated_taxonomies() as $taxonomy ) {
			$object = get_taxonomy( $taxonomy );
			if ( ! $object || ! $object->public || ! is_array( $object->rewrite ) || empty( $object->rewrite['slug'] ) ) {
				continue;
			}
			$bases[ 'taxonomy:' . $taxonomy ] = array(
				'label' => $object->labels->name,
				'slug'  => trim( (string) $object->rewrite['slug'], '/' ),
				'kind'  => 'leading',
			);
		}
		$wp_rewrite      = $wp_rewrite instanceof \WP_Rewrite ? $wp_rewrite : null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		$bases['author'] = array(
			'label' => __( 'Author archives', 'mg-multilang' ),
			'slug'  => $wp_rewrite ? (string) $wp_rewrite->author_base : 'author',
			'kind'  => 'leading',
		);
		$bases['search'] = array(
			'label' => __( 'Search', 'mg-multilang' ),
			'slug'  => $wp_rewrite ? (string) $wp_rewrite->search_base : 'search',
			'kind'  => 'leading',
		);
		$bases['page']   = array(
			'label' => __( 'Pagination', 'mg-multilang' ),
			'slug'  => $wp_rewrite ? (string) $wp_rewrite->pagination_base : 'page',
			'kind'  => 'segment',
		);
		$bases['feed']   = array(
			'label' => __( 'Feeds', 'mg-multilang' ),
			'slug'  => $wp_rewrite ? (string) $wp_rewrite->feed_base : 'feed',
			'kind'  => 'segment',
		);
		return $bases;
	}

	/**
	 * Translated base of a key in a language, if set.
	 *
	 * @param string $key  Base key.
	 * @param string $lang Language.
	 * @return string|null
	 */
	public function translated( $key, $lang ) {
		$slugs = (array) $this->plugin->settings()->get( 'slugs' );
		return isset( $slugs[ $key ][ $lang ] ) && '' !== $slugs[ $key ][ $lang ] ? (string) $slugs[ $key ][ $lang ] : null;
	}

	/**
	 * Replaces a base in the path of a local URL (after the language prefix).
	 *
	 * @param string $url        URL.
	 * @param string $original   Original base.
	 * @param string $translated Translated base.
	 * @param string $kind       leading|segment.
	 * @return string
	 */
	private function replace_base( $url, $original, $translated, $kind ) {
		$home_nos = (string) preg_replace( '#^https?:#i', '', untrailingslashit( (string) get_option( 'home' ) ) );
		$url_nos  = (string) preg_replace( '#^https?:#i', '', (string) $url );
		if ( 0 !== stripos( $url_nos, $home_nos ) ) {
			return $url;
		}
		$rest = (string) substr( $url_nos, strlen( $home_nos ) );
		$head = (string) substr( $url, 0, strlen( $url ) - strlen( $rest ) );
		if ( '' !== $rest && '/' !== $rest[0] ) {
			return $url;
		}
		// Keep the language prefix as it is.
		$prefix = '';
		$end    = strcspn( $rest, '/?#', 1 ) + 1;
		$first  = strtolower( (string) substr( $rest, 1, $end - 1 ) );
		if ( '' !== $first && $this->plugin->languages()->is_valid( $first ) ) {
			$prefix = (string) substr( $rest, 0, $end );
			$rest   = (string) substr( $rest, $end );
		}
		$cut   = strcspn( $rest, '?#' );
		$path  = (string) substr( $rest, 0, $cut );
		$query = (string) substr( $rest, $cut );
		$added = '/' !== substr( $path, -1 );
		$path  = $added ? $path . '/' : $path;
		$from  = '/' . $original . '/';
		$to    = '/' . $translated . '/';
		if ( 'leading' === $kind ) {
			if ( 0 === strpos( $path, $from ) ) {
				$path = $to . substr( $path, strlen( $from ) );
			}
		} else {
			$path = str_replace( $from, $to, $path );
		}
		if ( $added ) {
			$path = (string) substr( $path, 0, -1 );
		}
		return $head . $prefix . $path . $query;
	}

	/**
	 * Applies every translated base of a language that matches the URL.
	 *
	 * @param string   $url  URL.
	 * @param string   $lang Language.
	 * @param string[] $only Restrict to these keys (empty: all).
	 * @return string
	 */
	public function translate_url( $url, $lang, $only = array() ) {
		if ( ! is_string( $url ) || ! $this->plugin->settings()->get( 'slugs' ) ) {
			return $url;
		}
		foreach ( $this->bases() as $key => $base ) {
			if ( $only && ! in_array( $key, $only, true ) ) {
				continue;
			}
			$translated = $this->translated( $key, $lang );
			if ( null !== $translated && '' !== $base['slug'] ) {
				$url = $this->replace_base( $url, $base['slug'], $translated, $base['kind'] );
			}
		}
		return $url;
	}

	/**
	 * Custom post type permalinks.
	 *
	 * @param string   $link URL.
	 * @param \WP_Post $post Post.
	 * @return string
	 */
	public function filter_post_type_link( $link, $post ) {
		$lang = $this->plugin->posts()->get_language( $post );
		return $lang ? $this->translate_url( $link, $lang, array( 'post_type:' . $post->post_type ) ) : $link;
	}

	/**
	 * Term links.
	 *
	 * @param string   $link     URL.
	 * @param \WP_Term $term     Term.
	 * @param string   $taxonomy Taxonomy.
	 * @return string
	 */
	public function filter_term_link( $link, $term, $taxonomy ) {
		$lang = $this->plugin->terms()->get_language( $term );
		return $lang ? $this->translate_url( $link, $lang, array( 'taxonomy:' . $taxonomy, 'page', 'feed' ) ) : $link;
	}

	/**
	 * Links built in the current language (archives, author, search, pagination, feeds).
	 *
	 * @param string $link URL.
	 * @return string
	 */
	public function filter_current_link( $link ) {
		$lang = $this->plugin->links()->url_language( $link );
		return $lang ? $this->translate_url( $link, $lang ) : $link;
	}

	/**
	 * Pagination links. Core removes only "page/N" from the current URL, so on
	 * /de/buecher/seite/2/ it keeps "seite/2"; remove it before translating.
	 *
	 * @param string $link URL as core built it.
	 * @return string
	 */
	public function filter_pagenum_link( $link ) {
		$lang = $this->plugin->links()->url_language( $link );
		if ( ! $lang ) {
			return $link;
		}
		$translated = $this->translated( 'page', $lang );
		if ( null !== $translated ) {
			global $wp_rewrite;
			$base   = $wp_rewrite instanceof \WP_Rewrite ? (string) $wp_rewrite->pagination_base : 'page';
			$quoted = preg_quote( $translated, '#' );
			$link   = (string) preg_replace( '#/' . $quoted . '/[0-9]{1,9}(?=/' . preg_quote( $base, '#' ) . '/[0-9]|/?(?:\?|\#|$))#', '', $link, 1 );
		}
		return $this->translate_url( $link, $lang );
	}

	/**
	 * Adds a copy of each rewrite rule with the translated bases.
	 *
	 * @param array<string, string> $rules Rules.
	 * @return array<string, string>
	 */
	public function rewrite_rules( $rules ) {
		if ( ! is_array( $rules ) ) {
			return $rules;
		}
		// One copy of each rule per language, with all of that language's bases applied.
		$by_lang = array();
		foreach ( $this->bases() as $key => $base ) {
			if ( '' === $base['slug'] ) {
				continue;
			}
			foreach ( $this->plugin->languages()->codes( true ) as $lang ) {
				$translated = $this->translated( $key, $lang );
				if ( null !== $translated && $translated !== $base['slug'] ) {
					$by_lang[ $lang ][] = array( preg_quote( $base['slug'], '#' ), preg_quote( $translated, '#' ), $base['kind'] );
				}
			}
		}
		if ( ! $by_lang ) {
			return $rules;
		}
		$out = array();
		foreach ( $rules as $regex => $query ) {
			$out[ $regex ] = $query;
			foreach ( $by_lang as $replacements ) {
				$copy = (string) $regex;
				foreach ( $replacements as $r ) {
					list( $from, $to, $kind ) = $r;
					if ( 'leading' === $kind ) {
						if ( 0 === strpos( $copy, $from . '/' ) ) {
							$copy = $to . substr( $copy, strlen( $from ) );
						}
					} else {
						$copy = (string) preg_replace( '#(^|/|\()' . $from . '/#', '${1}' . str_replace( array( '\\', '$' ), array( '\\\\', '\\$' ), $to ) . '/', $copy );
					}
				}
				if ( $copy !== $regex && ! isset( $rules[ $copy ] ) && ! isset( $out[ $copy ] ) ) {
					$out[ $copy ] = $query;
				}
			}
		}
		return $out;
	}

	/**
	 * Shared slugs: core added "-2" because another language uses the slug. Keep the
	 * original slug when every conflicting post is in another language.
	 *
	 * @param string $slug          Unique slug.
	 * @param int    $post_id       Post ID.
	 * @param string $post_status   Status.
	 * @param string $post_type     Post type.
	 * @param int    $post_parent   Parent.
	 * @param string $original_slug Requested slug.
	 * @return string
	 */
	public function unique_post_slug( $slug, $post_id, $post_status, $post_type, $post_parent, $original_slug ) {
		unset( $post_status );
		if ( $slug === $original_slug || ! $this->plugin->settings()->get( 'shared_slugs' ) || ! $this->plugin->posts()->is_translated_type( $post_type ) ) {
			return $slug;
		}
		$lang = $post_id ? $this->plugin->posts()->get_language( $post_id ) : null;
		if ( null === $lang ) {
			$lang = $this->plugin->posts()->pending_language();
		}
		if ( null === $lang ) {
			return $slug;
		}
		global $wpdb;
		$hierarchical = is_post_type_hierarchical( $post_type );
		$sql          = "SELECT ID FROM {$wpdb->posts} WHERE post_name = %s AND post_type = %s AND ID != %d AND post_status NOT IN ('trash','auto-draft','inherit')";
		$args         = array( $original_slug, $post_type, (int) $post_id );
		if ( $hierarchical ) {
			$sql   .= ' AND post_parent = %d';
			$args[] = (int) $post_parent;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
		$conflicts = $wpdb->get_col( $wpdb->prepare( $sql, $args ) );
		if ( ! $conflicts ) {
			return $slug; // Core changed the slug for another reason (reserved word, attachment).
		}
		foreach ( $conflicts as $id ) {
			if ( $this->plugin->groups()->get_language( 'post', (int) $id ) === $lang ) {
				return $slug;
			}
		}
		return $original_slug;
	}

	/**
	 * Finds a page by its path within a language.
	 *
	 * @param string $path Page path such as "about/team".
	 * @param string $lang Language.
	 * @return int Page ID or 0.
	 */
	public function find_page_by_path( $path, $lang ) {
		$path = trim( rawurldecode( (string) $path ), '/' );
		if ( '' === $path || strlen( $path ) > 500 ) {
			return 0;
		}
		$parts = explode( '/', $path );
		$leaf  = sanitize_title( (string) end( $parts ) );
		$types = array_values( array_filter( $this->plugin->posts()->translated_types(), 'is_post_type_hierarchical' ) );
		if ( '' === $leaf || ! $types ) {
			return 0;
		}
		$query = new \WP_Query(
			array(
				'name'             => $leaf,
				'post_type'        => $types,
				'post_status'      => array( 'publish', 'private', 'draft', 'pending', 'future' ),
				'lang'             => $lang,
				'fields'           => 'ids',
				'posts_per_page'   => 20,
				'no_found_rows'    => true,
				'suppress_filters' => false,
			)
		);
		foreach ( $query->posts as $id ) {
			if ( trim( get_page_uri( (int) $id ), '/' ) === $path ) {
				return (int) $id;
			}
		}
		return 0;
	}
}
