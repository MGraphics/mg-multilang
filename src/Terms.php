<?php
/**
 * Term language model: language of a category, tag or custom term and its translations.
 *
 * @package MG_Multilang
 */

namespace MG\Multilang;

defined( 'ABSPATH' ) || exit;

/**
 * Term languages, stored in the groups table (object_type "term").
 */
final class Terms {

	/**
	 * Plugin container.
	 *
	 * @var Plugin
	 */
	private $plugin;

	/**
	 * Language requested for the next created term.
	 *
	 * @var string|null
	 */
	private $pending_language = null;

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
		add_action( 'created_term', array( $this, 'on_create' ), 5, 3 );
		add_action( 'pre_delete_term', array( $this, 'on_delete' ), 10, 2 );
	}

	/**
	 * Translated taxonomies.
	 *
	 * @return string[]
	 */
	public function translated_taxonomies() {
		$taxonomies = (array) $this->plugin->settings()->get( 'taxonomies' );
		/**
		 * Filters the translated taxonomies.
		 *
		 * @param string[] $taxonomies Taxonomy names.
		 */
		return array_values( array_unique( array_filter( (array) apply_filters( 'mg_multilang_taxonomies', $taxonomies ), 'is_string' ) ) );
	}

	/**
	 * Whether a taxonomy is translated.
	 *
	 * @param string $taxonomy Taxonomy.
	 * @return bool
	 */
	public function is_translated_taxonomy( $taxonomy ) {
		return is_string( $taxonomy ) && Posts::TAXONOMY !== $taxonomy && in_array( $taxonomy, $this->translated_taxonomies(), true );
	}

	/**
	 * Resolves a term.
	 *
	 * @param int|\WP_Term $term Term or ID.
	 * @return \WP_Term|null
	 */
	private function resolve( $term ) {
		$term = get_term( $term );
		return ( $term instanceof \WP_Term && $this->is_translated_taxonomy( $term->taxonomy ) ) ? $term : null;
	}

	/**
	 * Language of a term.
	 *
	 * @param int|\WP_Term $term Term or ID.
	 * @return string|null
	 */
	public function get_language( $term ) {
		$term = $this->resolve( $term );
		return $term ? $this->plugin->groups()->get_language( 'term', $term->term_id ) : null;
	}

	/**
	 * Translations of a term, itself included: lang => term ID.
	 *
	 * @param int|\WP_Term $term Term or ID.
	 * @return array<string, int>
	 */
	public function get_translations( $term ) {
		$term = $this->resolve( $term );
		if ( ! $term ) {
			return array();
		}
		$translations = $this->plugin->groups()->get_translations( 'term', $term->term_id );
		$out          = array();
		foreach ( $this->plugin->languages()->codes( true ) as $code ) {
			if ( isset( $translations[ $code ] ) ) {
				$out[ $code ] = $translations[ $code ];
			}
		}
		return $out;
	}

	/**
	 * Translation of a term in a language.
	 *
	 * @param int|\WP_Term $term Term or ID.
	 * @param string       $lang Language code.
	 * @return int|null
	 */
	public function get_translation( $term, $lang ) {
		$translations = $this->get_translations( $term );
		return isset( $translations[ $lang ] ) ? $translations[ $lang ] : null;
	}

	/**
	 * Sets the language of a term. Callers check capabilities first.
	 *
	 * @param int    $term_id Term ID.
	 * @param string $lang    Language code.
	 * @return true|\WP_Error
	 */
	public function set_language( $term_id, $lang ) {
		$term = $this->resolve( (int) $term_id );
		if ( ! $term ) {
			return new \WP_Error( 'mg_multilang_not_translatable', __( 'This taxonomy is not translated.', 'mg-multilang' ) );
		}
		$result = $this->plugin->groups()->set_language( 'term', $term->term_id, $lang );
		if ( true === $result ) {
			clean_term_cache( $term->term_id, $term->taxonomy );
		}
		return $result;
	}

	/**
	 * Links two terms of the same taxonomy as translations.
	 *
	 * @param int $term_id Term whose group is kept.
	 * @param int $other   Term that joins.
	 * @return true|\WP_Error
	 */
	public function link( $term_id, $other ) {
		$a = $this->resolve( (int) $term_id );
		$b = $this->resolve( (int) $other );
		if ( ! $a || ! $b || $a->taxonomy !== $b->taxonomy ) {
			return new \WP_Error( 'mg_multilang_type_mismatch', __( 'Translations must be terms of the same translated taxonomy.', 'mg-multilang' ) );
		}
		return $this->plugin->groups()->link( 'term', $a->term_id, $b->term_id );
	}

	/**
	 * Removes a term from its group.
	 *
	 * @param int $term_id Term ID.
	 * @return true|\WP_Error
	 */
	public function unlink( $term_id ) {
		return $this->plugin->groups()->unlink( 'term', (int) $term_id );
	}

	/**
	 * Runs $callback with a language that the next created term receives.
	 *
	 * @param string   $lang     Language code.
	 * @param callable $callback Callback that creates a term.
	 * @return mixed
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
	 * Gives every new term of a translated taxonomy a language.
	 *
	 * @param int    $term_id  Term ID.
	 * @param int    $tt_id    Term taxonomy ID.
	 * @param string $taxonomy Taxonomy.
	 * @return void
	 */
	public function on_create( $term_id, $tt_id, $taxonomy ) {
		if ( ! $this->is_translated_taxonomy( $taxonomy ) ) {
			return;
		}
		$lang = $this->pending_language;
		if ( null === $lang || ! $this->plugin->languages()->is_valid( $lang, true ) ) {
			$lang = $this->plugin->languages()->default_code();
		}
		if ( '' !== $lang ) {
			$this->plugin->groups()->set_language( 'term', (int) $term_id, $lang );
		}
		unset( $tt_id );
	}

	/**
	 * Removes a deleted term from its group.
	 *
	 * @param int    $term_id  Term ID.
	 * @param string $taxonomy Taxonomy.
	 * @return void
	 */
	public function on_delete( $term_id, $taxonomy ) {
		unset( $taxonomy );
		$this->plugin->groups()->delete( 'term', (int) $term_id );
	}

	/**
	 * Gives the default language to terms of translated taxonomies that have none.
	 *
	 * @param int $limit Maximum terms per call.
	 * @return int Number of terms updated.
	 */
	public function assign_default_language( $limit = 500 ) {
		$default    = $this->plugin->languages()->default_code();
		$taxonomies = array_filter( $this->translated_taxonomies(), 'taxonomy_exists' );
		if ( '' === $default || ! $taxonomies ) {
			return 0;
		}
		global $wpdb;
		$table        = Install::groups_table();
		$placeholders = implode( ',', array_fill( 0, count( $taxonomies ), '%s' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
		$ids   = $wpdb->get_col( $wpdb->prepare( "SELECT tt.term_id FROM {$wpdb->term_taxonomy} tt LEFT JOIN {$table} g ON g.object_type = 'term' AND g.object_id = tt.term_id WHERE g.object_id IS NULL AND tt.taxonomy IN ({$placeholders}) ORDER BY tt.term_id LIMIT %d", array_merge( $taxonomies, array( (int) $limit ) ) ) );
		$count = 0;
		foreach ( (array) $ids as $id ) {
			if ( true === $this->set_language( (int) $id, $default ) ) {
				++$count;
			}
		}
		return $count;
	}
}
