<?php
/**
 * Duplicate as translation, copy on create, and synchronization between translations.
 *
 * @package MG_Multilang
 */

namespace MG\Multilang;

defined( 'ABSPATH' ) || exit;

/**
 * Copies data between translations.
 *
 * Meta is read with get_post_meta( $id, $key, false ), which core unserializes once,
 * and written back as the same PHP value (security rule 4): we never unserialize.
 * Every write targets only posts the current user can edit_post (rule 1).
 */
final class Sync {

	const CONTENT_SYNC_META = '_mg_multilang_sync_content';

	/**
	 * Meta keys never copied or synced (exact keys).
	 */
	const EXCLUDED_META = array( '_edit_lock', '_edit_last', '_wp_old_slug', '_wp_old_date', '_wp_trash_meta_status', '_wp_trash_meta_time', '_wp_desired_post_slug', '_encloseme', '_pingme', '_thumbnail_id', '_wp_page_template', self::CONTENT_SYNC_META );

	/**
	 * Meta key prefixes never copied or synced: per-language SEO data and our own keys.
	 */
	const EXCLUDED_META_PREFIXES = array( '_mg_multilang_', '_yoast_wpseo_', 'rank_math_', '_wp_attachment_' );

	/**
	 * Plugin container.
	 *
	 * @var Plugin
	 */
	private $plugin;

	/**
	 * Recursion guard for sync on save.
	 *
	 * @var bool
	 */
	private $syncing = false;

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
		add_action( 'wp_after_insert_post', array( $this, 'sync_on_save' ), 20, 4 );
		add_action( 'init', array( $this, 'register_meta' ) );
	}

	/**
	 * Registers the content-sync flag as protected post meta.
	 *
	 * @return void
	 */
	public function register_meta() {
		foreach ( $this->plugin->posts()->translated_types() as $type ) {
			register_post_meta(
				$type,
				self::CONTENT_SYNC_META,
				array(
					'type'          => 'boolean',
					'single'        => true,
					'show_in_rest'  => false,
					'auth_callback' => static function ( $allowed, $meta_key, $post_id ) {
						unset( $allowed, $meta_key );
						return current_user_can( 'edit_post', (int) $post_id );
					},
				)
			);
		}
	}

	/**
	 * Whether a meta key may be copied between translations.
	 *
	 * @param string $key Meta key.
	 * @return bool
	 */
	public function is_copyable_meta( $key ) {
		$copy = ! in_array( $key, self::EXCLUDED_META, true );
		foreach ( self::EXCLUDED_META_PREFIXES as $prefix ) {
			if ( 0 === strpos( $key, $prefix ) ) {
				$copy = false;
			}
		}
		/**
		 * Filters whether a meta key is copied when duplicating and synced between translations.
		 *
		 * @param bool   $copy Whether to copy.
		 * @param string $key  Meta key.
		 */
		return (bool) apply_filters( 'mg_multilang_copy_meta', $copy, $key );
	}

	/**
	 * Whether the current user may create a translation of a post.
	 *
	 * @param int $source_id Source post.
	 * @return true|\WP_Error
	 */
	public function can_create_translation( $source_id ) {
		$source = get_post( $source_id );
		if ( ! $source || ! $this->plugin->posts()->is_translated_type( $source->post_type ) ) {
			return new \WP_Error( 'mg_multilang_not_translatable', __( 'This content cannot be translated.', 'mg-multilang' ), array( 'status' => 404 ) );
		}
		$type = get_post_type_object( $source->post_type );
		if ( ! current_user_can( 'edit_post', $source->ID ) || ! $type || ! current_user_can( $type->cap->create_posts ) ) {
			return new \WP_Error( 'mg_multilang_forbidden', __( 'You cannot translate this content.', 'mg-multilang' ), array( 'status' => rest_authorization_required_code() ) );
		}
		return true;
	}

	/**
	 * Creates a draft translation of a post (callers check can_create_translation()).
	 *
	 * @param int                  $source_id Source post.
	 * @param string               $lang      Target language.
	 * @param array<string, mixed> $args      copy_content (bool), title, content, excerpt (strings).
	 * @return int|\WP_Error New post ID.
	 */
	public function duplicate( $source_id, $lang, $args = array() ) {
		$posts  = $this->plugin->posts();
		$source = get_post( $source_id );
		if ( ! $source || ! $posts->is_translated_type( $source->post_type ) || 'revision' === $source->post_type ) {
			return new \WP_Error( 'mg_multilang_not_translatable', __( 'This content cannot be translated.', 'mg-multilang' ) );
		}
		if ( ! $this->plugin->languages()->is_valid( $lang, true ) ) {
			return new \WP_Error( 'mg_multilang_invalid_language', __( 'Unknown language.', 'mg-multilang' ) );
		}
		if ( null === $posts->get_language( $source ) ) {
			return new \WP_Error( 'mg_multilang_no_language', __( 'The source has no language.', 'mg-multilang' ) );
		}
		if ( $posts->get_translation( $source, $lang ) ) {
			return new \WP_Error( 'mg_multilang_language_taken', __( 'A translation in this language already exists.', 'mg-multilang' ), array( 'status' => 409 ) );
		}
		$copy = ! empty( $args['copy_content'] );

		$data = array(
			'post_type'      => $source->post_type,
			'post_status'    => 'draft',
			'post_author'    => get_current_user_id() ? get_current_user_id() : $source->post_author,
			'post_title'     => isset( $args['title'] ) ? (string) $args['title'] : $source->post_title,
			'post_content'   => isset( $args['content'] ) ? (string) $args['content'] : ( $copy ? $source->post_content : '' ),
			'post_excerpt'   => isset( $args['excerpt'] ) ? (string) $args['excerpt'] : ( $copy ? $source->post_excerpt : '' ),
			'menu_order'     => $source->menu_order,
			'comment_status' => $source->comment_status,
			'ping_status'    => $source->ping_status,
			'post_parent'    => $this->translated_parent( $source, $lang ),
		);

		$this->syncing = true;
		$new_id        = $posts->with_pending_language(
			$lang,
			static function () use ( $data ) {
				return wp_insert_post( wp_slash( $data ), true );
			}
		);
		$this->syncing = false;
		if ( is_wp_error( $new_id ) ) {
			return $new_id;
		}
		$linked = $posts->link( $source->ID, $new_id );
		if ( is_wp_error( $linked ) ) {
			wp_delete_post( $new_id, true );
			return $linked;
		}

		$this->copy_terms( $source->ID, $new_id, $lang );
		$this->copy_meta( $source->ID, $new_id, true );
		$thumbnail = (int) get_post_thumbnail_id( $source );
		if ( $thumbnail ) {
			set_post_thumbnail( $new_id, $thumbnail );
		}
		$template = get_post_meta( $source->ID, '_wp_page_template', true );
		if ( is_string( $template ) && '' !== $template ) {
			update_post_meta( $new_id, '_wp_page_template', wp_slash( $template ) );
		}

		/**
		 * Fires after a translation was created.
		 *
		 * @param int    $new_id    New post.
		 * @param int    $source_id Source post.
		 * @param string $lang      Language.
		 */
		do_action( 'mg_multilang_translation_created', $new_id, $source->ID, $lang );
		return (int) $new_id;
	}

	/**
	 * Copies terms and meta from the source into a translation the user just created
	 * from post-new.php (the block editor's auto-draft).
	 *
	 * @param int $source_id Source.
	 * @param int $target_id Target.
	 * @return void
	 */
	public function copy_on_create( $source_id, $target_id ) {
		$lang = $this->plugin->posts()->get_language( $target_id );
		if ( ! $lang ) {
			return;
		}
		$this->copy_terms( $source_id, $target_id, $lang );
		$this->copy_meta( $source_id, $target_id, true );
		$thumbnail = (int) get_post_thumbnail_id( $source_id );
		if ( $thumbnail && ! get_post_thumbnail_id( $target_id ) ) {
			set_post_thumbnail( $target_id, $thumbnail );
		}
	}

	/**
	 * Parent of the translation: the parent's translation, if any.
	 *
	 * @param \WP_Post $source Source post.
	 * @param string   $lang   Target language.
	 * @return int
	 */
	private function translated_parent( \WP_Post $source, $lang ) {
		if ( ! $source->post_parent ) {
			return 0;
		}
		$parent = $this->plugin->posts()->get_translation( $source->post_parent, $lang );
		return $parent ? (int) $parent : 0;
	}

	/**
	 * Copies terms, mapping translated taxonomies to the term translations.
	 *
	 * @param int    $from Source post.
	 * @param int    $to   Target post.
	 * @param string $lang Target language.
	 * @return void
	 */
	public function copy_terms( $from, $to, $lang ) {
		$type = get_post_type( $from );
		if ( ! $type ) {
			return;
		}
		foreach ( get_object_taxonomies( $type ) as $taxonomy ) {
			if ( Posts::TAXONOMY === $taxonomy ) {
				continue;
			}
			$ids = wp_get_object_terms(
				$from,
				$taxonomy,
				array(
					'fields' => 'ids',
					'lang'   => 'all',
				)
			);
			if ( is_wp_error( $ids ) ) {
				continue;
			}
			if ( $this->plugin->terms()->is_translated_taxonomy( $taxonomy ) ) {
				$mapped = array();
				foreach ( $ids as $id ) {
					$translation = $this->plugin->terms()->get_translation( (int) $id, $lang );
					if ( $translation ) {
						$mapped[] = (int) $translation;
					}
				}
				$ids = $mapped;
			}
			wp_set_object_terms( $to, array_map( 'intval', $ids ), $taxonomy, false );
		}
	}

	/**
	 * Copies meta values unchanged.
	 *
	 * @param int  $from    Source post.
	 * @param int  $to      Target post.
	 * @param bool $replace Whether to replace the target's values of the same keys.
	 * @return void
	 */
	public function copy_meta( $from, $to, $replace ) {
		$keys = array_keys( (array) get_post_meta( $from ) );
		foreach ( $keys as $key ) {
			$key = (string) $key;
			if ( ! $this->is_copyable_meta( $key ) ) {
				continue;
			}
			$values = get_post_meta( $from, $key, false ); // Unserialized once by core.
			if ( $replace ) {
				delete_post_meta( $to, $key );
			}
			foreach ( (array) $values as $value ) {
				add_post_meta( $to, $key, wp_slash( $value ) ); // Same PHP value back.
			}
		}
	}

	/**
	 * Removes meta keys from the target that the source no longer has.
	 *
	 * @param int $from Source post.
	 * @param int $to   Target post.
	 * @return void
	 */
	private function prune_meta( $from, $to ) {
		$source_keys = array_keys( (array) get_post_meta( $from ) );
		foreach ( array_keys( (array) get_post_meta( $to ) ) as $key ) {
			$key = (string) $key;
			if ( $this->is_copyable_meta( $key ) && ! in_array( $key, $source_keys, true ) ) {
				delete_post_meta( $to, $key );
			}
		}
	}

	/**
	 * Syncs the configured fields (and, for posts flagged so, the content) into every
	 * translation the current user can edit.
	 *
	 * @param int           $post_id     Post ID.
	 * @param \WP_Post      $post        Post.
	 * @param bool          $update      Whether this is an update.
	 * @param \WP_Post|null $post_before Previous post.
	 * @return void
	 */
	public function sync_on_save( $post_id, $post, $update, $post_before ) {
		unset( $update, $post_before );
		if ( $this->syncing || ! $post instanceof \WP_Post || wp_is_post_revision( $post ) || wp_is_post_autosave( $post ) || 'auto-draft' === $post->post_status ) {
			return;
		}
		if ( ! $this->plugin->posts()->is_translated_type( $post->post_type ) ) {
			return;
		}
		$fields       = (array) $this->plugin->settings()->get( 'sync' );
		$sync_content = (bool) get_post_meta( $post_id, self::CONTENT_SYNC_META, true );
		if ( ! $fields && ! $sync_content ) {
			return;
		}
		$this->syncing = true;
		try {
			foreach ( $this->plugin->posts()->get_translations( $post ) as $lang => $target_id ) {
				if ( $target_id === $post->ID || ! current_user_can( 'edit_post', $target_id ) ) {
					continue;
				}
				$this->apply( $post, (int) $target_id, $lang, $fields, $sync_content && get_post_meta( $target_id, self::CONTENT_SYNC_META, true ) );
			}
		} finally {
			$this->syncing = false;
		}
	}

	/**
	 * Applies synced fields to one target.
	 *
	 * @param \WP_Post $source       Source post.
	 * @param int      $target_id    Target post.
	 * @param string   $lang         Target language.
	 * @param string[] $fields       Fields to sync.
	 * @param bool     $sync_content Whether title, content and excerpt sync too.
	 * @return void
	 */
	private function apply( \WP_Post $source, $target_id, $lang, array $fields, $sync_content ) {
		$update = array( 'ID' => $target_id );
		if ( in_array( 'menu_order', $fields, true ) ) {
			$update['menu_order'] = $source->menu_order;
		}
		if ( in_array( 'comment_status', $fields, true ) ) {
			$update['comment_status'] = $source->comment_status;
		}
		if ( in_array( 'ping_status', $fields, true ) ) {
			$update['ping_status'] = $source->ping_status;
		}
		if ( in_array( 'parent', $fields, true ) ) {
			$update['post_parent'] = $this->translated_parent( $source, $lang );
		}
		if ( in_array( 'post_date', $fields, true ) ) {
			$update['post_date']     = $source->post_date;
			$update['post_date_gmt'] = $source->post_date_gmt;
			$update['edit_date']     = true;
		}
		if ( $sync_content ) {
			$update['post_title']   = $source->post_title;
			$update['post_content'] = $source->post_content;
			$update['post_excerpt'] = $source->post_excerpt;
		}
		if ( count( $update ) > 1 ) {
			wp_update_post( wp_slash( $update ) );
		}
		if ( in_array( 'taxonomies', $fields, true ) ) {
			$this->copy_terms( $source->ID, $target_id, $lang );
		}
		if ( in_array( 'custom_fields', $fields, true ) ) {
			$this->copy_meta( $source->ID, $target_id, true );
			$this->prune_meta( $source->ID, $target_id );
		}
		if ( in_array( 'featured_image', $fields, true ) ) {
			$thumbnail = (int) get_post_thumbnail_id( $source );
			if ( $thumbnail ) {
				set_post_thumbnail( $target_id, $thumbnail );
			} else {
				delete_post_thumbnail( $target_id );
			}
		}
		if ( in_array( 'template', $fields, true ) ) {
			$template = get_post_meta( $source->ID, '_wp_page_template', true );
			if ( is_string( $template ) && '' !== $template ) {
				update_post_meta( $target_id, '_wp_page_template', wp_slash( $template ) );
			} else {
				delete_post_meta( $target_id, '_wp_page_template' );
			}
		}
		if ( in_array( 'post_format', $fields, true ) && post_type_supports( $source->post_type, 'post-formats' ) ) {
			$format = get_post_format( $source );
			set_post_format( $target_id, $format ? $format : '' );
		}
		if ( in_array( 'sticky', $fields, true ) && 'post' === $source->post_type && current_user_can( 'edit_others_posts' ) ) {
			if ( is_sticky( $source->ID ) ) {
				stick_post( $target_id );
			} else {
				unstick_post( $target_id );
			}
		}
	}
}
