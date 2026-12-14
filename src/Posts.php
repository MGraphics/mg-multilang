<?php
/**
 * Post language model: language of a post and its translations.
 *
 * @package MG_Multilang
 */

namespace MG\Multilang;

defined( 'ABSPATH' ) || exit;

/**
 * Post languages.
 *
 * The language lives in two places, both written only by set_language():
 * - the groups table (source of truth, also holds the translation group);
 * - the private taxonomy mlang_language, an index that gives WP_Query a cheap,
 *   cacheable tax_query filter.
 */
final class Posts {

	const TAXONOMY = 'mlang_language';

	/**
	 * Plugin container.
	 *
	 * @var Plugin
	 */
	private $plugin;

	/**
	 * True while our own code writes the taxonomy (see guard_taxonomy()).
	 *
	 * @var bool
	 */
	private $writing_terms = false;

	/**
	 * Language requested for the next inserted post (see with_pending_language()).
	 *
	 * @var string|null
	 */
	private $pending_language = null;

	/**
	 * Term taxonomy IDs per language code.
	 *
	 * @var array<string, int>
	 */
	private $tt_ids = array();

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
		add_action( 'init', array( $this, 'register_taxonomy' ), 0 );
		add_action( 'registered_post_type', array( $this, 'attach_taxonomy' ) );
		add_action( 'wp_insert_post', array( $this, 'on_insert' ), 5, 3 );
		add_action( 'set_object_terms', array( $this, 'guard_taxonomy' ), 10, 6 );
		add_action( 'before_delete_post', array( $this, 'on_delete' ) );
		add_action( 'mg_multilang_languages_saved', array( $this, 'forget_terms' ) );
	}

	/**
	 * Registers the private language taxonomy, locked down (security rule 5):
	 * not public, not in REST, no UI, every term capability mapped to manage_options.
	 *
	 * @return void
	 */
	public function register_taxonomy() {
		register_taxonomy(
			self::TAXONOMY,
			$this->translated_types(),
			array(
				'public'             => false,
				'publicly_queryable' => false,
				'show_ui'            => false,
				'show_in_menu'       => false,
				'show_in_nav_menus'  => false,
				'show_in_rest'       => false,
				'show_tagcloud'      => false,
				'show_admin_column'  => false,
				'show_in_quick_edit' => false,
				'hierarchical'       => false,
				'query_var'          => false,
				'rewrite'            => false,
				'meta_box_cb'        => false,
				'capabilities'       => array(
					'manage_terms' => 'manage_options',
					'edit_terms'   => 'manage_options',
					'delete_terms' => 'manage_options',
					'assign_terms' => 'manage_options',
				),
			)
		);
	}

	/**
	 * Attaches the taxonomy to translated post types registered after ours.
	 *
	 * @param string $post_type Post type.
	 * @return void
	 */
	public function attach_taxonomy( $post_type ) {
		if ( taxonomy_exists( self::TAXONOMY ) && $this->is_translated_type( $post_type ) ) {
			register_taxonomy_for_object_type( self::TAXONOMY, $post_type );
		}
	}

	/**
	 * Translated post types (configured and registered).
	 *
	 * @return string[]
	 */
	public function translated_types() {
		$types = (array) $this->plugin->settings()->get( 'post_types' );
		/**
		 * Filters the translated post types.
		 *
		 * @param string[] $types Post type names.
		 */
		return array_values( array_unique( array_filter( (array) apply_filters( 'mg_multilang_post_types', $types ), 'is_string' ) ) );
	}

	/**
	 * Whether a post type is translated.
	 *
	 * @param string $post_type Post type.
	 * @return bool
	 */
	public function is_translated_type( $post_type ) {
		return is_string( $post_type ) && in_array( $post_type, $this->translated_types(), true );
	}

	/**
	 * Resolves revisions and autosaves to their parent post.
	 *
	 * @param int|\WP_Post $post Post or ID.
	 * @return \WP_Post|null
	 */
	private function resolve( $post ) {
		$post = get_post( $post );
		if ( ! $post ) {
			return null;
		}
		if ( 'revision' === $post->post_type && $post->post_parent ) {
			$post = get_post( $post->post_parent );
		}
		return $post instanceof \WP_Post ? $post : null;
	}

	/**
	 * Language of a post (revisions and autosaves inherit the parent's).
	 *
	 * @param int|\WP_Post $post Post or ID.
	 * @return string|null
	 */
	public function get_language( $post ) {
		$post = $this->resolve( $post );
		if ( ! $post || ! $this->is_translated_type( $post->post_type ) ) {
			return null;
		}
		return $this->plugin->groups()->get_language( 'post', $post->ID );
	}

	/**
	 * Translations of a post, itself included: lang => post ID.
	 *
	 * @param int|\WP_Post $post Post or ID.
	 * @return array<string, int>
	 */
	public function get_translations( $post ) {
		$post = $this->resolve( $post );
		if ( ! $post || ! $this->is_translated_type( $post->post_type ) ) {
			return array();
		}
		$translations = $this->plugin->groups()->get_translations( 'post', $post->ID );
		// Keep configured languages only, in registry order.
		$out = array();
		foreach ( $this->plugin->languages()->codes( true ) as $code ) {
			if ( isset( $translations[ $code ] ) ) {
				$out[ $code ] = $translations[ $code ];
			}
		}
		return $out;
	}

	/**
	 * The translation of a post in a language.
	 *
	 * @param int|\WP_Post $post Post or ID.
	 * @param string       $lang Language code.
	 * @return int|null Post ID.
	 */
	public function get_translation( $post, $lang ) {
		$translations = $this->get_translations( $post );
		return isset( $translations[ $lang ] ) ? $translations[ $lang ] : null;
	}

	/**
	 * Sets the language of a post. Callers check capabilities first; this is the only
	 * code path that writes a post language.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $lang    Language code.
	 * @return true|\WP_Error
	 */
	public function set_language( $post_id, $lang ) {
		$post = get_post( $post_id );
		if ( ! $post || 'revision' === $post->post_type || ! $this->is_translated_type( $post->post_type ) ) {
			return new \WP_Error( 'mg_multilang_not_translatable', __( 'This content type is not translated.', 'mg-multilang' ) );
		}
		$result = $this->plugin->groups()->set_language( 'post', $post->ID, $lang );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$tt_id = $this->term_for( $lang );
		if ( $tt_id ) {
			$this->writing_terms = true;
			wp_set_object_terms( $post->ID, array( $tt_id ), self::TAXONOMY, false );
			$this->writing_terms = false;
		}
		clean_post_cache( $post->ID );

		/**
		 * Fires after a post language was set.
		 *
		 * @param int    $post_id Post ID.
		 * @param string $lang    Language code.
		 */
		do_action( 'mg_multilang_post_language_set', $post->ID, $lang );
		return true;
	}

	/**
	 * Links two posts as translations of each other.
	 *
	 * @param int $post_id Post whose group is kept.
	 * @param int $other   Post that joins.
	 * @return true|\WP_Error
	 */
	public function link( $post_id, $other ) {
		$a = get_post( $post_id );
		$b = get_post( $other );
		if ( ! $a || ! $b || ! $this->is_translated_type( $a->post_type ) || $a->post_type !== $b->post_type ) {
			return new \WP_Error( 'mg_multilang_type_mismatch', __( 'Translations must be of the same, translated content type.', 'mg-multilang' ) );
		}
		$result = $this->plugin->groups()->link( 'post', $a->ID, $b->ID );
		if ( true === $result ) {
			clean_post_cache( $a->ID );
			clean_post_cache( $b->ID );
		}
		return $result;
	}

	/**
	 * Removes a post from its translation group.
	 *
	 * @param int $post_id Post ID.
	 * @return true|\WP_Error
	 */
	public function unlink( $post_id ) {
		$result = $this->plugin->groups()->unlink( 'post', (int) $post_id );
		clean_post_cache( (int) $post_id );
		return $result;
	}

	/**
	 * Runs $callback with a language that the next inserted post receives.
	 *
	 * @param string   $lang     Language code.
	 * @param callable $callback Callback that inserts a post.
	 * @return mixed The callback's return value.
	 */
	public function with_pending_language( $lang, callable $callback ) {
		$previous               = $this->pending_language;
		$this->pending_language = $lang;
		try {
			return $callback();
		} finally {
			$this->pending_language = $previous;
		}
	}

	/**
	 * Language waiting for the post being inserted, if any.
	 *
	 * @return string|null
	 */
	public function pending_language() {
		return $this->pending_language;
	}

	/**
	 * Gives every new post of a translated type a language.
	 *
	 * @param int      $post_id Post ID.
	 * @param \WP_Post $post    Post.
	 * @param bool     $update  Whether this is an update.
	 * @return void
	 */
	public function on_insert( $post_id, $post, $update ) {
		if ( ! $post instanceof \WP_Post || 'revision' === $post->post_type || ! $this->is_translated_type( $post->post_type ) ) {
			return;
		}
		if ( null !== $this->plugin->groups()->get_language( 'post', $post_id ) ) {
			return;
		}
		$lang = $this->pending_language;
		if ( null === $lang || ! $this->plugin->languages()->is_valid( $lang, true ) ) {
			$lang = $this->plugin->languages()->default_code();
		}
		if ( '' !== $lang ) {
			$this->set_language( $post_id, $lang );
		}
		unset( $update );
	}

	/**
	 * Keeps the taxonomy index in step with the table when anything else writes it
	 * (tax_input, REST, wp_set_object_terms by another plugin).
	 *
	 * @param int    $object_id  Object ID.
	 * @param array  $terms      Terms.
	 * @param array  $tt_ids     Term taxonomy IDs.
	 * @param string $taxonomy   Taxonomy.
	 * @param bool   $append     Append flag.
	 * @param array  $old_tt_ids Previous term taxonomy IDs.
	 * @return void
	 */
	public function guard_taxonomy( $object_id, $terms, $tt_ids, $taxonomy, $append, $old_tt_ids ) {
		if ( self::TAXONOMY !== $taxonomy || $this->writing_terms ) {
			return;
		}
		$lang                = $this->plugin->groups()->get_language( 'post', (int) $object_id );
		$tt_id               = $lang ? $this->term_for( $lang ) : 0;
		$this->writing_terms = true;
		wp_set_object_terms( (int) $object_id, $tt_id ? array( $tt_id ) : array(), self::TAXONOMY, false );
		$this->writing_terms = false;
		unset( $terms, $tt_ids, $append, $old_tt_ids );
	}

	/**
	 * Removes a deleted post from its group. Trash keeps the group.
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	public function on_delete( $post_id ) {
		$this->plugin->groups()->delete( 'post', (int) $post_id );
	}

	/**
	 * Forgets cached term IDs.
	 *
	 * @return void
	 */
	public function forget_terms() {
		$this->tt_ids = array();
	}

	/**
	 * Term taxonomy ID of the language term, created on first use.
	 *
	 * @param string $lang Language code.
	 * @return int
	 */
	public function term_for( $lang ) {
		if ( isset( $this->tt_ids[ $lang ] ) ) {
			return $this->tt_ids[ $lang ];
		}
		if ( ! taxonomy_exists( self::TAXONOMY ) ) {
			$this->register_taxonomy();
		}
		$term = get_term_by( 'slug', $lang, self::TAXONOMY );
		if ( ! $term ) {
			$created = wp_insert_term( $lang, self::TAXONOMY, array( 'slug' => $lang ) );
			if ( is_wp_error( $created ) ) {
				$existing = $created->get_error_data( 'term_exists' );
				$tt       = $existing ? get_term( (int) $existing, self::TAXONOMY ) : null;
				if ( ! $tt instanceof \WP_Term ) {
					return 0;
				}
				$this->tt_ids[ $lang ] = (int) $tt->term_taxonomy_id;
				return $this->tt_ids[ $lang ];
			}
			$this->tt_ids[ $lang ] = (int) $created['term_taxonomy_id'];
			return $this->tt_ids[ $lang ];
		}
		$this->tt_ids[ $lang ] = (int) $term->term_taxonomy_id;
		return $this->tt_ids[ $lang ];
	}

	/**
	 * Gives the default language to posts of translated types that have none.
	 *
	 * @param int $limit Maximum posts per call.
	 * @return int Number of posts updated.
	 */
	public function assign_default_language( $limit = 500 ) {
		$default = $this->plugin->languages()->default_code();
		$types   = array_filter( $this->translated_types(), 'post_type_exists' );
		if ( '' === $default || ! $types ) {
			return 0;
		}
		global $wpdb;
		$table        = Install::groups_table();
		$placeholders = implode( ',', array_fill( 0, count( $types ), '%s' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
		$ids   = $wpdb->get_col( $wpdb->prepare( "SELECT p.ID FROM {$wpdb->posts} p LEFT JOIN {$table} g ON g.object_type = 'post' AND g.object_id = p.ID WHERE g.object_id IS NULL AND p.post_type IN ({$placeholders}) AND p.post_status NOT IN ('auto-draft','inherit') ORDER BY p.ID LIMIT %d", array_merge( $types, array( (int) $limit ) ) ) );
		$count = 0;
		foreach ( (array) $ids as $id ) {
			if ( true === $this->set_language( (int) $id, $default ) ) {
				++$count;
			}
		}
		return $count;
	}
}
