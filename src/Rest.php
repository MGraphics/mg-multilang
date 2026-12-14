<?php
/**
 * REST API: mg-multilang/v1 routes, and lang / translations on core routes.
 *
 * @package MG_Multilang
 */

namespace MG\Multilang;

defined( 'ABSPATH' ) || exit;

/**
 * REST endpoints (security rules 1 to 3).
 *
 * - Every route has a permission_callback with an object-level check
 *   (read_post / edit_post / edit_term on each ID); only the public list of active
 *   languages is open to everyone.
 * - Every argument has a schema, a sanitize_callback and a validate_callback.
 * - State changes are POST or DELETE only; WordPress verifies the X-WP-Nonce for
 *   cookie authentication before any callback runs.
 * - Translations are returned only for posts the requester can read_post.
 */
final class Rest {

	const NS = 'mg-multilang/v1';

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
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
		add_action( 'rest_api_init', array( $this, 'register_core_fields' ), 20 );
	}

	/**
	 * Argument schema helpers.
	 *
	 * @return array<string, mixed>
	 */
	private function id_arg() {
		return array(
			'type'              => 'integer',
			'minimum'           => 1,
			'required'          => true,
			'sanitize_callback' => 'absint',
			'validate_callback' => 'rest_validate_request_arg',
		);
	}

	/**
	 * Language argument.
	 *
	 * @param bool $required Whether it is required.
	 * @return array<string, mixed>
	 */
	private function lang_arg( $required = true ) {
		return array(
			'type'              => 'string',
			'required'          => $required,
			'sanitize_callback' => 'sanitize_key',
			'validate_callback' => function ( $value ) {
				return is_string( $value ) && $this->plugin->languages()->is_valid( $value, true );
			},
		);
	}

	/**
	 * Registers our routes.
	 *
	 * @return void
	 */
	public function register_routes() {
		register_rest_route(
			self::NS,
			'/languages',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_languages' ),
				'permission_callback' => '__return_true', // Public, read-only list of active languages.
				'args'                => array(),
			)
		);

		$post_id = array( 'id' => $this->id_arg() );

		register_rest_route(
			self::NS,
			'/posts/(?P<id>[0-9]+)/translations',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_translations' ),
					'permission_callback' => array( $this, 'can_read_post' ),
					'args'                => $post_id,
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create_translation' ),
					'permission_callback' => array( $this, 'can_create_translation' ),
					'args'                => $post_id + array(
						'lang' => $this->lang_arg(),
						'mode' => array(
							'type'              => 'string',
							'enum'              => array( 'empty', 'duplicate', 'deepl' ),
							'default'           => 'empty',
							'sanitize_callback' => 'sanitize_key',
							'validate_callback' => 'rest_validate_request_arg',
						),
					),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/posts/(?P<id>[0-9]+)/language',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'set_language' ),
				'permission_callback' => array( $this, 'can_edit_post' ),
				'args'                => $post_id + array( 'lang' => $this->lang_arg() ),
			)
		);

		register_rest_route(
			self::NS,
			'/posts/(?P<id>[0-9]+)/link',
			array(
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'link' ),
					'permission_callback' => array( $this, 'can_link' ),
					'args'                => $post_id + array( 'target' => $this->id_arg() ),
				),
				array(
					'methods'             => \WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'unlink' ),
					'permission_callback' => array( $this, 'can_edit_post' ),
					'args'                => $post_id,
				),
			)
		);

		register_rest_route(
			self::NS,
			'/posts/(?P<id>[0-9]+)/translation-of',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'translation_of' ),
				'permission_callback' => array( $this, 'can_translation_of' ),
				'args'                => $post_id + array(
					'source' => $this->id_arg(),
					'lang'   => $this->lang_arg(),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/posts/(?P<id>[0-9]+)/candidates',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_candidates' ),
				'permission_callback' => array( $this, 'can_edit_post' ),
				'args'                => $post_id + array(
					'lang'   => $this->lang_arg(),
					'search' => array(
						'type'              => 'string',
						'default'           => '',
						'maxLength'         => 100,
						'sanitize_callback' => 'sanitize_text_field',
						'validate_callback' => 'rest_validate_request_arg',
					),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/posts/(?P<id>[0-9]+)/machine-translate',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'machine_translate' ),
				'permission_callback' => array( $this, 'can_machine_translate' ),
				'args'                => $post_id + array( 'lang' => $this->lang_arg() ),
			)
		);

		register_rest_route(
			self::NS,
			'/posts/(?P<id>[0-9]+)/sync',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'set_content_sync' ),
				'permission_callback' => array( $this, 'can_edit_post' ),
				'args'                => $post_id + array(
					'enabled' => array(
						'type'              => 'boolean',
						'required'          => true,
						'sanitize_callback' => 'rest_sanitize_boolean',
						'validate_callback' => 'rest_validate_request_arg',
					),
				),
			)
		);

		$term_id = array( 'id' => $this->id_arg() );
		register_rest_route(
			self::NS,
			'/terms/(?P<id>[0-9]+)/language',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'set_term_language' ),
				'permission_callback' => array( $this, 'can_edit_term' ),
				'args'                => $term_id + array( 'lang' => $this->lang_arg() ),
			)
		);
		register_rest_route(
			self::NS,
			'/terms/(?P<id>[0-9]+)/link',
			array(
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'link_terms' ),
					'permission_callback' => array( $this, 'can_link_terms' ),
					'args'                => $term_id + array( 'target' => $this->id_arg() ),
				),
				array(
					'methods'             => \WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'unlink_term' ),
					'permission_callback' => array( $this, 'can_edit_term' ),
					'args'                => $term_id,
				),
			)
		);
	}

	/* ---------------------------------------------------------------- permissions */

	/**
	 * Post must exist and be of a translated type.
	 *
	 * @param int $id Post ID.
	 * @return \WP_Post|\WP_Error
	 */
	private function translated_post( $id ) {
		$post = get_post( (int) $id );
		if ( ! $post || ! $this->plugin->posts()->is_translated_type( $post->post_type ) ) {
			return new \WP_Error( 'rest_post_invalid_id', __( 'Invalid post ID.', 'mg-multilang' ), array( 'status' => 404 ) );
		}
		return $post;
	}

	/**
	 * Denial error.
	 *
	 * @return \WP_Error
	 */
	private function forbidden() {
		return new \WP_Error( 'rest_forbidden', __( 'Sorry, you are not allowed to do that.', 'mg-multilang' ), array( 'status' => rest_authorization_required_code() ) );
	}

	/**
	 * Whether the requester may see a post: published and public without a password
	 * (as core's REST controller decides), or read_post. Anonymous visitors do not
	 * have the "read" capability that read_post maps to.
	 *
	 * @param int $id Post ID.
	 * @return bool
	 */
	public static function can_read( $id ) {
		$post = get_post( (int) $id );
		if ( ! $post ) {
			return false;
		}
		if ( '' === $post->post_password && is_post_publicly_viewable( $post ) ) {
			return true;
		}
		return current_user_can( 'read_post', $post->ID );
	}

	/**
	 * read_post on the post.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return true|\WP_Error
	 */
	public function can_read_post( $request ) {
		$post = $this->translated_post( $request['id'] );
		if ( is_wp_error( $post ) ) {
			return self::can_read( (int) $request['id'] ) ? $post : $this->forbidden();
		}
		return self::can_read( $post->ID ) ? true : $this->forbidden();
	}

	/**
	 * edit_post on the post.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return true|\WP_Error
	 */
	public function can_edit_post( $request ) {
		if ( ! current_user_can( 'edit_post', (int) $request['id'] ) ) {
			return $this->forbidden();
		}
		$post = $this->translated_post( $request['id'] );
		return is_wp_error( $post ) ? $post : true;
	}

	/**
	 * edit_post on both posts.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return true|\WP_Error
	 */
	public function can_link( $request ) {
		if ( ! current_user_can( 'edit_post', (int) $request['id'] ) || ! current_user_can( 'edit_post', (int) $request['target'] ) ) {
			return $this->forbidden();
		}
		return true;
	}

	/**
	 * edit_post on the source and the right to create posts of its type.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return true|\WP_Error
	 */
	public function can_create_translation( $request ) {
		if ( ! current_user_can( 'edit_post', (int) $request['id'] ) ) {
			return $this->forbidden();
		}
		$can = $this->plugin->sync()->can_create_translation( (int) $request['id'] );
		if ( is_wp_error( $can ) ) {
			return $can;
		}
		if ( 'deepl' === $request['mode'] && ! $this->plugin->deepl()->has_key() ) {
			return new \WP_Error( 'mg_multilang_deepl_no_key', __( 'Machine translation is not configured.', 'mg-multilang' ), array( 'status' => 400 ) );
		}
		return true;
	}

	/**
	 * edit_post on the new post and on the source (it pulls the source's data).
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return true|\WP_Error
	 */
	public function can_translation_of( $request ) {
		if ( ! current_user_can( 'edit_post', (int) $request['id'] ) || ! current_user_can( 'edit_post', (int) $request['source'] ) || ! current_user_can( 'read_post', (int) $request['source'] ) ) {
			return $this->forbidden();
		}
		return true;
	}

	/**
	 * Machine translation: read_post on the source; edit_post on the existing translation,
	 * or the right to create one; and a configured key.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return true|\WP_Error
	 */
	public function can_machine_translate( $request ) {
		$post = $this->translated_post( $request['id'] );
		if ( is_wp_error( $post ) || ! current_user_can( 'read_post', $post->ID ) ) {
			return $this->forbidden();
		}
		$lang   = is_string( $request['lang'] ) ? $request['lang'] : '';
		$target = $this->plugin->posts()->get_translation( $post, $lang );
		if ( $target ) {
			if ( ! current_user_can( 'edit_post', $target ) ) {
				return $this->forbidden();
			}
		} else {
			$can = $this->plugin->sync()->can_create_translation( $post->ID );
			if ( is_wp_error( $can ) ) {
				return $can;
			}
		}
		if ( ! $this->plugin->deepl()->has_key() ) {
			return new \WP_Error( 'mg_multilang_deepl_no_key', __( 'Machine translation is not configured.', 'mg-multilang' ), array( 'status' => 400 ) );
		}
		return true;
	}

	/**
	 * edit_term on the term.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return true|\WP_Error
	 */
	public function can_edit_term( $request ) {
		$term = get_term( (int) $request['id'] );
		if ( ! $term instanceof \WP_Term || ! current_user_can( 'edit_term', $term->term_id ) ) {
			return $this->forbidden();
		}
		return $this->plugin->terms()->is_translated_taxonomy( $term->taxonomy ) ? true : new \WP_Error( 'rest_term_invalid', __( 'Term does not exist.', 'mg-multilang' ), array( 'status' => 404 ) );
	}

	/**
	 * edit_term on both terms.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return true|\WP_Error
	 */
	public function can_link_terms( $request ) {
		if ( ! current_user_can( 'edit_term', (int) $request['id'] ) || ! current_user_can( 'edit_term', (int) $request['target'] ) ) {
			return $this->forbidden();
		}
		return true;
	}

	/* ---------------------------------------------------------------- callbacks */

	/**
	 * Public list of active languages.
	 *
	 * @return \WP_REST_Response
	 */
	public function get_languages() {
		$out     = array();
		$default = $this->plugin->languages()->default_code();
		foreach ( $this->plugin->languages()->all() as $code => $language ) {
			$out[] = array(
				'code'     => $code,
				'locale'   => $language['locale'],
				'name'     => $language['name'],
				'hreflang' => $language['hreflang'],
				'flag'     => $language['flag'],
				'rtl'      => $language['rtl'],
				'default'  => $code === $default,
				'home_url' => $this->plugin->links()->home_url( $code ),
			);
		}
		return rest_ensure_response( $out );
	}

	/**
	 * One translation, as far as the requester may see it.
	 *
	 * @param int $id Post ID.
	 * @return array<string, mixed>
	 */
	private function describe( $id ) {
		if ( ! self::can_read( $id ) ) {
			return array( 'readable' => false ); // A slot is taken; nothing else is disclosed.
		}
		$post = get_post( $id );
		if ( ! $post ) {
			return array( 'readable' => false );
		}
		return array(
			'readable'  => true,
			'id'        => $post->ID,
			'title'     => get_the_title( $post ),
			'status'    => $post->post_status,
			'link'      => get_permalink( $post ),
			'edit_link' => current_user_can( 'edit_post', $post->ID ) ? get_edit_post_link( $post->ID, 'raw' ) : null,
			'sync'      => (bool) get_post_meta( $post->ID, Sync::CONTENT_SYNC_META, true ),
		);
	}

	/**
	 * Translations of a post.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function get_translations( $request ) {
		$post = $this->translated_post( $request['id'] );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		$translations = array();
		foreach ( $this->plugin->posts()->get_translations( $post ) as $lang => $id ) {
			$translations[ $lang ] = $this->describe( $id );
		}
		return rest_ensure_response(
			array(
				'id'           => $post->ID,
				'lang'         => $this->plugin->posts()->get_language( $post ),
				'translations' => (object) $translations,
			)
		);
	}

	/**
	 * Creates a translation draft.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function create_translation( $request ) {
		$lang = (string) $request['lang'];
		if ( 'deepl' === $request['mode'] ) {
			$result = $this->plugin->deepl()->translate_post( (int) $request['id'], $lang );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
			$new_id = $result['post_id'];
		} else {
			$new_id = $this->plugin->sync()->duplicate( (int) $request['id'], $lang, array( 'copy_content' => 'duplicate' === $request['mode'] ) );
			if ( is_wp_error( $new_id ) ) {
				return $new_id;
			}
		}
		$response = rest_ensure_response( $this->describe( $new_id ) + array( 'lang' => $lang ) );
		$response->set_status( 201 );
		return $response;
	}

	/**
	 * Sets a post's language.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function set_language( $request ) {
		$result = $this->plugin->posts()->set_language( (int) $request['id'], (string) $request['lang'] );
		if ( is_wp_error( $result ) ) {
			$result->add_data( array( 'status' => 409 ) );
			return $result;
		}
		return $this->get_translations( $request );
	}

	/**
	 * Links two posts.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function link( $request ) {
		$result = $this->plugin->posts()->link( (int) $request['id'], (int) $request['target'] );
		if ( is_wp_error( $result ) ) {
			$result->add_data( array( 'status' => 409 ) );
			return $result;
		}
		return $this->get_translations( $request );
	}

	/**
	 * Unlinks a post.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function unlink( $request ) {
		$result = $this->plugin->posts()->unlink( (int) $request['id'] );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return $this->get_translations( $request );
	}

	/**
	 * Makes a new post (the editor's auto-draft) the translation of a source.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function translation_of( $request ) {
		$id     = (int) $request['id'];
		$source = (int) $request['source'];
		$lang   = (string) $request['lang'];
		$posts  = $this->plugin->posts();
		$a      = get_post( $id );
		$b      = get_post( $source );
		if ( ! $a || ! $b || $a->post_type !== $b->post_type || ! $posts->is_translated_type( $a->post_type ) ) {
			return new \WP_Error( 'mg_multilang_type_mismatch', __( 'Translations must be of the same, translated content type.', 'mg-multilang' ), array( 'status' => 400 ) );
		}
		if ( count( $posts->get_translations( $a ) ) > 1 ) {
			return new \WP_Error( 'mg_multilang_already_linked', __( 'This post already has translations.', 'mg-multilang' ), array( 'status' => 409 ) );
		}
		$set = $posts->set_language( $id, $lang );
		if ( is_wp_error( $set ) ) {
			$set->add_data( array( 'status' => 409 ) );
			return $set;
		}
		$linked = $posts->link( $source, $id );
		if ( is_wp_error( $linked ) ) {
			$linked->add_data( array( 'status' => 409 ) );
			return $linked;
		}
		$this->plugin->sync()->copy_on_create( $source, $id );
		return $this->get_translations( $request );
	}

	/**
	 * Posts that could become the translation in a language: same type, that language,
	 * not yet translated, editable by the requester (WP_Query with perm=editable).
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function get_candidates( $request ) {
		$post = $this->translated_post( $request['id'] );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		$query = new \WP_Query(
			array(
				'post_type'      => $post->post_type,
				'post_status'    => array( 'publish', 'draft', 'pending', 'future', 'private' ),
				'perm'           => 'editable',
				'lang'           => (string) $request['lang'],
				's'              => (string) $request['search'],
				'posts_per_page' => 20,
				'no_found_rows'  => true,
				'post__not_in'   => array( $post->ID ),
			)
		);
		$out   = array();
		foreach ( $query->posts as $candidate ) {
			if ( ! current_user_can( 'edit_post', $candidate->ID ) || count( $this->plugin->posts()->get_translations( $candidate ) ) > 1 ) {
				continue;
			}
			$out[] = array(
				'id'     => $candidate->ID,
				'title'  => get_the_title( $candidate ),
				'status' => $candidate->post_status,
			);
		}
		return rest_ensure_response( $out );
	}

	/**
	 * Machine translation into a language.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function machine_translate( $request ) {
		$result = $this->plugin->deepl()->translate_post( (int) $request['id'], (string) $request['lang'] );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return rest_ensure_response( $result + $this->describe( $result['post_id'] ) );
	}

	/**
	 * Toggles content sync on a post.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function set_content_sync( $request ) {
		if ( $request['enabled'] ) {
			update_post_meta( (int) $request['id'], Sync::CONTENT_SYNC_META, '1' );
		} else {
			delete_post_meta( (int) $request['id'], Sync::CONTENT_SYNC_META );
		}
		return $this->get_translations( $request );
	}

	/**
	 * Term language.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function set_term_language( $request ) {
		$result = $this->plugin->terms()->set_language( (int) $request['id'], (string) $request['lang'] );
		if ( is_wp_error( $result ) ) {
			$result->add_data( array( 'status' => 409 ) );
			return $result;
		}
		return rest_ensure_response( $this->term_translations( (int) $request['id'] ) );
	}

	/**
	 * Links terms.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function link_terms( $request ) {
		$result = $this->plugin->terms()->link( (int) $request['id'], (int) $request['target'] );
		if ( is_wp_error( $result ) ) {
			$result->add_data( array( 'status' => 409 ) );
			return $result;
		}
		return rest_ensure_response( $this->term_translations( (int) $request['id'] ) );
	}

	/**
	 * Unlinks a term.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function unlink_term( $request ) {
		$result = $this->plugin->terms()->unlink( (int) $request['id'] );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return rest_ensure_response( $this->term_translations( (int) $request['id'] ) );
	}

	/**
	 * Term translations: lang => term ID.
	 *
	 * @param int $id Term ID.
	 * @return array<string, mixed>
	 */
	private function term_translations( $id ) {
		return array(
			'id'           => $id,
			'lang'         => $this->plugin->terms()->get_language( $id ),
			'translations' => (object) $this->plugin->terms()->get_translations( $id ),
		);
	}

	/* ---------------------------------------------------------------- core routes */

	/**
	 * Adds lang and translations fields and the ?lang= filter to core routes.
	 *
	 * @return void
	 */
	public function register_core_fields() {
		foreach ( $this->plugin->posts()->translated_types() as $type ) {
			$object = get_post_type_object( $type );
			if ( ! $object || ! $object->show_in_rest ) {
				continue;
			}
			register_rest_field(
				$type,
				'lang',
				array(
					'get_callback' => function ( $data ) {
						return $this->plugin->posts()->get_language( (int) $data['id'] );
					},
					'schema'       => array(
						'description' => __( 'Language code.', 'mg-multilang' ),
						'type'        => array( 'string', 'null' ),
						'context'     => array( 'view', 'edit', 'embed' ),
						'readonly'    => true,
					),
				)
			);
			register_rest_field(
				$type,
				'translations',
				array(
					'get_callback' => function ( $data ) {
						$out = array();
						foreach ( $this->plugin->posts()->get_translations( (int) $data['id'] ) as $lang => $id ) {
							if ( self::can_read( $id ) ) {
								$out[ $lang ] = $id;
							}
						}
						return (object) $out;
					},
					'schema'       => array(
						'description' => __( 'Translations the requester can read: language code => post ID.', 'mg-multilang' ),
						'type'        => 'object',
						'context'     => array( 'view', 'edit' ),
						'readonly'    => true,
					),
				)
			);
			add_filter( 'rest_' . $type . '_collection_params', array( $this, 'collection_params' ) );
			add_filter( 'rest_' . $type . '_query', array( $this, 'collection_query' ), 10, 2 );
		}
		foreach ( $this->plugin->terms()->translated_taxonomies() as $taxonomy ) {
			$object = get_taxonomy( $taxonomy );
			if ( ! $object || ! $object->show_in_rest ) {
				continue;
			}
			register_rest_field(
				$taxonomy,
				'lang',
				array(
					'get_callback' => function ( $data ) {
						return $this->plugin->terms()->get_language( (int) $data['id'] );
					},
					'schema'       => array(
						'type'     => array( 'string', 'null' ),
						'context'  => array( 'view', 'edit', 'embed' ),
						'readonly' => true,
					),
				)
			);
			add_filter( 'rest_' . $taxonomy . '_collection_params', array( $this, 'collection_params' ) );
			add_filter( 'rest_' . $taxonomy . '_query', array( $this, 'collection_query' ), 10, 2 );
		}
	}

	/**
	 * Declares ?lang= on collection routes.
	 *
	 * @param array<string, mixed> $params Params.
	 * @return array<string, mixed>
	 */
	public function collection_params( $params ) {
		$params['lang'] = array(
			'description'       => __( 'Limit results to a language code, or "all".', 'mg-multilang' ),
			'type'              => 'string',
			'enum'              => array_merge( $this->plugin->languages()->codes( true ), array( 'all' ) ),
			'sanitize_callback' => 'sanitize_key',
			'validate_callback' => 'rest_validate_request_arg',
		);
		return $params;
	}

	/**
	 * Applies ?lang= (WP_Query keeps the requester's permissions).
	 *
	 * @param array<string, mixed> $args    Query args.
	 * @param \WP_REST_Request     $request Request.
	 * @return array<string, mixed>
	 */
	public function collection_query( $args, $request ) {
		$lang         = $request->get_param( 'lang' );
		$args['lang'] = is_string( $lang ) && '' !== $lang ? $lang : 'all';
		return $args;
	}
}
