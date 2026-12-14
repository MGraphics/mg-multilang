<?php
/**
 * Editing screens: block editor panel, classic meta box, list tables, bulk actions
 * and term screens.
 *
 * @package MG_Multilang
 */

namespace MG\Multilang\Admin;

use MG\Multilang\Plugin;
use MG\Multilang\Switcher;

defined( 'ABSPATH' ) || exit;

/**
 * Language UI on the content screens.
 *
 * "Add translation" links open post-new.php with mlang_from and mlang_lang; that GET
 * changes nothing. The new post joins the group only on a nonce-checked POST: the block
 * editor panel calls the REST route translation-of, the classic meta box saves with
 * its own nonce. Every link and save checks edit_post on each post involved.
 */
final class Content {

	const NONCE = 'mg_multilang_meta';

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
		add_action( 'enqueue_block_editor_assets', array( $this, 'enqueue_editor' ) );
		add_action( 'add_meta_boxes', array( $this, 'add_meta_box' ), 10, 2 );
		add_action( 'save_post', array( $this, 'save_meta_box' ), 10, 2 );
		add_action( 'admin_init', array( $this, 'register_list_hooks' ) );
		add_action( 'restrict_manage_posts', array( $this, 'language_filter' ), 10, 1 );
		add_filter( 'get_terms_args', array( $this, 'filter_term_list' ), 10, 2 );
	}

	/**
	 * Hooks per translated type and taxonomy.
	 *
	 * @return void
	 */
	public function register_list_hooks() {
		foreach ( $this->plugin->posts()->translated_types() as $type ) {
			add_filter( 'manage_' . $type . '_posts_columns', array( $this, 'add_column' ) );
			add_action( 'manage_' . $type . '_posts_custom_column', array( $this, 'render_column' ), 10, 2 );
			add_filter( 'bulk_actions-edit-' . $type, array( $this, 'bulk_actions' ) );
			add_filter( 'handle_bulk_actions-edit-' . $type, array( $this, 'handle_bulk_actions' ), 10, 3 );
		}
		add_action( 'admin_notices', array( $this, 'bulk_notice' ) );
		foreach ( $this->plugin->terms()->translated_taxonomies() as $taxonomy ) {
			add_action( $taxonomy . '_add_form_fields', array( $this, 'term_add_fields' ) );
			add_action( $taxonomy . '_edit_form_fields', array( $this, 'term_edit_fields' ), 10, 2 );
			add_action( 'created_' . $taxonomy, array( $this, 'save_term' ), 10, 2 );
			add_action( 'edited_' . $taxonomy, array( $this, 'save_term' ), 10, 2 );
			add_filter( 'manage_edit-' . $taxonomy . '_columns', array( $this, 'add_column' ) );
			add_filter( 'manage_' . $taxonomy . '_custom_column', array( $this, 'render_term_column' ), 10, 3 );
			add_filter( 'views_edit-' . $taxonomy, array( $this, 'term_views' ) );
		}
	}

	/**
	 * Validated mlang_from / mlang_lang from the post-new.php URL (read-only).
	 *
	 * @param string $kind "post" or "term".
	 * @return array{from:int, lang:string}|null
	 */
	private function translation_request( $kind = 'post' ) {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- pre-fills a form; nothing changes on GET.
		$from = isset( $_GET['mlang_from'] ) ? absint( wp_unslash( $_GET['mlang_from'] ) ) : 0;
		$lang = isset( $_GET['mlang_lang'] ) && is_string( $_GET['mlang_lang'] ) ? sanitize_key( wp_unslash( $_GET['mlang_lang'] ) ) : '';
		// phpcs:enable
		if ( ! $from || ! $this->plugin->languages()->is_valid( $lang, true ) ) {
			return null;
		}
		if ( 'term' === $kind ) {
			return current_user_can( 'edit_term', $from ) ? array(
				'from' => $from,
				'lang' => $lang,
			) : null;
		}
		return current_user_can( 'edit_post', $from ) ? array(
			'from' => $from,
			'lang' => $lang,
		) : null;
	}

	/**
	 * Block editor panel.
	 *
	 * @return void
	 */
	public function enqueue_editor() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'post' !== $screen->base || ! $this->plugin->posts()->is_translated_type( $screen->post_type ) ) {
			return;
		}
		wp_enqueue_script(
			'mg-multilang-editor',
			plugins_url( 'assets/js/editor.js', MG_MULTILANG_FILE ),
			array( 'wp-plugins', 'wp-element', 'wp-components', 'wp-data', 'wp-api-fetch', 'wp-i18n', 'wp-url', 'wp-editor', 'wp-edit-post', 'wp-notices' ),
			MG_MULTILANG_VERSION,
			true
		);
		wp_set_script_translations( 'mg-multilang-editor', 'mg-multilang', MG_MULTILANG_DIR . '/languages' );
		$languages = array();
		foreach ( $this->plugin->languages()->all( true ) as $code => $language ) {
			$languages[] = array(
				'code'   => $code,
				'name'   => $language['name'],
				'flag'   => Switcher::flag_emoji( $language['flag'] ),
				'active' => $language['active'],
			);
		}
		$request = $this->translation_request();
		wp_localize_script(
			'mg-multilang-editor',
			'mgMultilangEditor',
			array(
				'languages' => $languages,
				'default'   => $this->plugin->languages()->default_code(),
				'deepl'     => $this->plugin->deepl()->has_key(),
				'from'      => $request ? $request['from'] : 0,
				'fromLang'  => $request ? $request['lang'] : '',
				'newUrl'    => admin_url( 'post-new.php?post_type=' . $screen->post_type ),
				'namespace' => \MG\Multilang\Rest::NS,
			)
		);
	}

	/**
	 * Classic editor meta box (the block editor uses the panel instead).
	 *
	 * @param string   $post_type Post type.
	 * @param \WP_Post $post      Post.
	 * @return void
	 */
	public function add_meta_box( $post_type, $post ) {
		unset( $post );
		if ( ! $this->plugin->posts()->is_translated_type( $post_type ) ) {
			return;
		}
		add_meta_box(
			'mg-multilang',
			__( 'Language', 'mg-multilang' ),
			array( $this, 'render_meta_box' ),
			$post_type,
			'side',
			'high',
			array( '__back_compat_meta_box' => true )
		);
	}

	/**
	 * Meta box content.
	 *
	 * @param \WP_Post $post Post.
	 * @return void
	 */
	public function render_meta_box( $post ) {
		$posts   = $this->plugin->posts();
		$request = $this->translation_request();
		$current = $posts->get_language( $post );
		if ( ! $current && $request ) {
			$current = $request['lang'];
		}
		if ( ! $current ) {
			$current = $this->plugin->languages()->default_code();
		}
		wp_nonce_field( self::NONCE, self::NONCE . '_nonce' );
		if ( $request ) {
			printf( '<input type="hidden" name="mlang_from" value="%d">', (int) $request['from'] );
		}
		echo '<p><label for="mg-multilang-lang">' . esc_html__( 'Language', 'mg-multilang' ) . '</label><br>';
		echo '<select id="mg-multilang-lang" name="mlang_lang" class="widefat">';
		foreach ( $this->plugin->languages()->all( true ) as $code => $language ) {
			printf( '<option value="%s"%s>%s</option>', esc_attr( $code ), selected( $current, $code, false ), esc_html( $language['name'] ) );
		}
		echo '</select></p>';
		$this->render_translation_list( $post, $current );
	}

	/**
	 * Translations of a post with edit and add links.
	 *
	 * @param \WP_Post $post    Post.
	 * @param string   $current Language of the post.
	 * @return void
	 */
	private function render_translation_list( $post, $current ) {
		$translations = $this->plugin->posts()->get_translations( $post );
		echo '<ul class="mg-multilang-translations">';
		foreach ( $this->plugin->languages()->all( true ) as $code => $language ) {
			if ( $code === $current ) {
				continue;
			}
			echo '<li><strong>' . esc_html( $language['name'] ) . '</strong>: ';
			if ( isset( $translations[ $code ] ) ) {
				$id = $translations[ $code ];
				if ( current_user_can( 'edit_post', $id ) ) {
					printf( '<a href="%s">%s</a>', esc_url( (string) get_edit_post_link( $id ) ), esc_html( get_the_title( $id ) ) );
				} elseif ( current_user_can( 'read_post', $id ) ) {
					echo esc_html( get_the_title( $id ) );
				} else {
					esc_html_e( 'exists', 'mg-multilang' );
				}
			} elseif ( 'auto-draft' !== $post->post_status && current_user_can( 'edit_post', $post->ID ) ) {
				printf( '<a href="%s">%s</a>', esc_url( $this->new_translation_url( $post, $code ) ), esc_html__( 'Add', 'mg-multilang' ) );
			} else {
				echo '—';
			}
			echo '</li>';
		}
		echo '</ul>';
	}

	/**
	 * URL of the "add translation" screen (a plain GET that only pre-fills the form).
	 *
	 * @param \WP_Post $post Source post.
	 * @param string   $lang Language.
	 * @return string
	 */
	private function new_translation_url( $post, $lang ) {
		return add_query_arg(
			array(
				'post_type'  => $post->post_type,
				'mlang_from' => $post->ID,
				'mlang_lang' => $lang,
			),
			admin_url( 'post-new.php' )
		);
	}

	/**
	 * Saves the classic meta box: nonce, then edit_post on this post and on the source.
	 *
	 * @param int      $post_id Post ID.
	 * @param \WP_Post $post    Post.
	 * @return void
	 */
	public function save_meta_box( $post_id, $post ) {
		if ( ! isset( $_POST[ self::NONCE . '_nonce' ] ) || ! is_string( $_POST[ self::NONCE . '_nonce' ] ) ) {
			return;
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ self::NONCE . '_nonce' ] ) ), self::NONCE ) ) {
			return;
		}
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		if ( ! $post instanceof \WP_Post || ! $this->plugin->posts()->is_translated_type( $post->post_type ) ) {
			return;
		}
		$lang = isset( $_POST['mlang_lang'] ) && is_string( $_POST['mlang_lang'] ) ? sanitize_key( wp_unslash( $_POST['mlang_lang'] ) ) : '';
		$from = isset( $_POST['mlang_from'] ) ? absint( wp_unslash( $_POST['mlang_from'] ) ) : 0;
		if ( $this->plugin->languages()->is_valid( $lang, true ) && $lang !== $this->plugin->posts()->get_language( $post_id ) ) {
			$this->plugin->posts()->set_language( $post_id, $lang );
		}
		if ( $from && $from !== $post_id && current_user_can( 'edit_post', $from ) && count( $this->plugin->posts()->get_translations( $post_id ) ) <= 1 ) {
			if ( true === $this->plugin->posts()->link( $from, $post_id ) ) {
				$this->plugin->sync()->copy_on_create( $from, $post_id );
			}
		}
	}

	/**
	 * Adds the language column.
	 *
	 * @param array<string, string> $columns Columns.
	 * @return array<string, string>
	 */
	public function add_column( $columns ) {
		$out = array();
		foreach ( $columns as $key => $label ) {
			$out[ $key ] = $label;
			if ( 'title' === $key || 'name' === $key ) {
				$out['mg_multilang'] = __( 'Languages', 'mg-multilang' );
			}
		}
		if ( ! isset( $out['mg_multilang'] ) ) {
			$out['mg_multilang'] = __( 'Languages', 'mg-multilang' );
		}
		return $out;
	}

	/**
	 * Language column of a post row.
	 *
	 * @param string $column  Column.
	 * @param int    $post_id Post ID.
	 * @return void
	 */
	public function render_column( $column, $post_id ) {
		if ( 'mg_multilang' !== $column ) {
			return;
		}
		$post = get_post( $post_id );
		if ( ! $post ) {
			return;
		}
		$own          = $this->plugin->posts()->get_language( $post );
		$translations = $this->plugin->posts()->get_translations( $post );
		echo '<span class="mg-multilang-column">';
		foreach ( $this->plugin->languages()->all( true ) as $code => $language ) {
			$label = strtoupper( $code );
			if ( $code === $own ) {
				printf( '<span class="mg-multilang-pill is-own" title="%s">%s</span>', esc_attr( $language['name'] ), esc_html( $label ) );
			} elseif ( isset( $translations[ $code ] ) && current_user_can( 'edit_post', $translations[ $code ] ) ) {
				printf( '<a class="mg-multilang-pill is-done" href="%s" title="%s">%s</a>', esc_url( (string) get_edit_post_link( $translations[ $code ] ) ), esc_attr( sprintf( /* translators: %s: language */ __( 'Edit the %s translation', 'mg-multilang' ), $language['name'] ) ), esc_html( $label ) );
			} elseif ( isset( $translations[ $code ] ) ) {
				printf( '<span class="mg-multilang-pill is-done" title="%s">%s</span>', esc_attr( $language['name'] ), esc_html( $label ) );
			} elseif ( current_user_can( 'edit_post', $post->ID ) ) {
				printf( '<a class="mg-multilang-pill is-missing" href="%s" title="%s">+%s</a>', esc_url( $this->new_translation_url( $post, $code ) ), esc_attr( sprintf( /* translators: %s: language */ __( 'Add a %s translation', 'mg-multilang' ), $language['name'] ) ), esc_html( $label ) );
			}
		}
		echo '</span>';
	}

	/**
	 * Language filter above post lists (a read-only GET parameter).
	 *
	 * @param string $post_type Post type.
	 * @return void
	 */
	public function language_filter( $post_type ) {
		if ( ! $this->plugin->posts()->is_translated_type( $post_type ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- list filter.
		$current = isset( $_GET['lang'] ) && is_string( $_GET['lang'] ) ? sanitize_key( wp_unslash( $_GET['lang'] ) ) : '';
		echo '<label class="screen-reader-text" for="mg-multilang-filter">' . esc_html__( 'Filter by language', 'mg-multilang' ) . '</label>';
		echo '<select id="mg-multilang-filter" name="lang"><option value="">' . esc_html__( 'All languages', 'mg-multilang' ) . '</option>';
		foreach ( $this->plugin->languages()->all( true ) as $code => $language ) {
			printf( '<option value="%s"%s>%s</option>', esc_attr( $code ), selected( $current, $code, false ), esc_html( $language['name'] ) );
		}
		echo '</select>';
	}

	/**
	 * Bulk actions: duplicate as translation, export XLIFF.
	 *
	 * @param array<string, mixed> $actions Actions.
	 * @return array<string, mixed>
	 */
	public function bulk_actions( $actions ) {
		foreach ( $this->plugin->languages()->all( true ) as $code => $language ) {
			/* translators: %s: language name */
			$actions[ 'mg_multilang_duplicate_' . $code ] = sprintf( __( 'Duplicate as translation: %s', 'mg-multilang' ), $language['name'] );
		}
		foreach ( $this->plugin->languages()->all( true ) as $code => $language ) {
			/* translators: %s: language name */
			$actions[ 'mg_multilang_xliff_' . $code ] = sprintf( __( 'Export XLIFF for translation into: %s', 'mg-multilang' ), $language['name'] );
		}
		return $actions;
	}

	/**
	 * Runs our bulk actions (core has verified the bulk-posts nonce). Each post needs
	 * edit_post; others are skipped and counted.
	 *
	 * @param string $redirect Redirect URL.
	 * @param string $action   Action.
	 * @param int[]  $ids      Post IDs.
	 * @return string
	 */
	public function handle_bulk_actions( $redirect, $action, $ids ) {
		if ( ! preg_match( '/^mg_multilang_(duplicate|xliff)_([a-z0-9\-]{2,15})$/', (string) $action, $m ) || ! $this->plugin->languages()->is_valid( $m[2], true ) ) {
			return $redirect;
		}
		$lang    = $m[2];
		$allowed = array();
		$skipped = 0;
		foreach ( array_map( 'intval', (array) $ids ) as $id ) {
			if ( current_user_can( 'edit_post', $id ) ) {
				$allowed[] = $id;
			} else {
				++$skipped;
			}
		}
		if ( 'xliff' === $m[1] ) {
			$xml = $this->plugin->xliff()->export_posts( $allowed, $lang );
			if ( ! is_wp_error( $xml ) ) {
				Admin::download( 'translation-' . $lang . '-' . gmdate( 'Ymd-His' ) . '.xliff', $xml );
				/** This filter is documented in src/Router.php */
				if ( apply_filters( 'mg_multilang_exit_after_redirect', true ) ) {
					exit;
				}
				return $redirect;
			}
			return add_query_arg( array( 'mg_bulk' => 'export_failed' ), $redirect );
		}
		$created = 0;
		foreach ( $allowed as $id ) {
			if ( true !== $this->plugin->sync()->can_create_translation( $id ) ) {
				++$skipped;
				continue;
			}
			$result = $this->plugin->sync()->duplicate( $id, $lang, array( 'copy_content' => true ) );
			if ( is_wp_error( $result ) ) {
				++$skipped;
			} else {
				++$created;
			}
		}
		return add_query_arg(
			array(
				'mg_bulk'    => 'duplicated',
				'mg_created' => $created,
				'mg_skipped' => $skipped,
			),
			$redirect
		);
	}

	/**
	 * Result of a bulk action.
	 *
	 * @return void
	 */
	public function bulk_notice() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- display only, numbers and a fixed code.
		$code = isset( $_GET['mg_bulk'] ) && is_string( $_GET['mg_bulk'] ) ? sanitize_key( wp_unslash( $_GET['mg_bulk'] ) ) : '';
		if ( 'duplicated' === $code ) {
			$created = isset( $_GET['mg_created'] ) ? absint( $_GET['mg_created'] ) : 0;
			$skipped = isset( $_GET['mg_skipped'] ) ? absint( $_GET['mg_skipped'] ) : 0;
			/* translators: 1: created drafts, 2: skipped posts */
			printf( '<div class="notice notice-success is-dismissible"><p>%s</p></div>', esc_html( sprintf( __( '%1$d translation drafts created, %2$d skipped (already translated or not allowed).', 'mg-multilang' ), $created, $skipped ) ) );
		} elseif ( 'export_failed' === $code ) {
			printf( '<div class="notice notice-error is-dismissible"><p>%s</p></div>', esc_html__( 'Nothing to export.', 'mg-multilang' ) );
		}
		// phpcs:enable
	}

	/**
	 * Fields on the "Add term" form.
	 *
	 * @param string $taxonomy Taxonomy.
	 * @return void
	 */
	public function term_add_fields( $taxonomy ) {
		unset( $taxonomy );
		$request = $this->translation_request( 'term' );
		$current = $request ? $request['lang'] : $this->plugin->languages()->default_code();
		wp_nonce_field( self::NONCE, self::NONCE . '_nonce' );
		if ( $request ) {
			printf( '<input type="hidden" name="mlang_from" value="%d">', (int) $request['from'] );
		}
		echo '<div class="form-field"><label for="mg-multilang-lang">' . esc_html__( 'Language', 'mg-multilang' ) . '</label>';
		$this->term_language_select( $current );
		if ( $request ) {
			$from = get_term( $request['from'] );
			if ( $from instanceof \WP_Term ) {
				/* translators: %s: term name */
				echo '<p>' . esc_html( sprintf( __( 'This term will be the translation of "%s".', 'mg-multilang' ), $from->name ) ) . '</p>';
			}
		}
		echo '</div>';
	}

	/**
	 * Language select of term forms.
	 *
	 * @param string $current Selected code.
	 * @return void
	 */
	private function term_language_select( $current ) {
		echo '<select id="mg-multilang-lang" name="mlang_lang">';
		foreach ( $this->plugin->languages()->all( true ) as $code => $language ) {
			printf( '<option value="%s"%s>%s</option>', esc_attr( $code ), selected( $current, $code, false ), esc_html( $language['name'] ) );
		}
		echo '</select>';
	}

	/**
	 * Fields on the "Edit term" form.
	 *
	 * @param \WP_Term $term     Term.
	 * @param string   $taxonomy Taxonomy.
	 * @return void
	 */
	public function term_edit_fields( $term, $taxonomy ) {
		$current      = (string) $this->plugin->terms()->get_language( $term );
		$translations = $this->plugin->terms()->get_translations( $term );
		echo '<tr class="form-field"><th scope="row"><label for="mg-multilang-lang">' . esc_html__( 'Language', 'mg-multilang' ) . '</label></th><td>';
		wp_nonce_field( self::NONCE, self::NONCE . '_nonce' );
		$this->term_language_select( $current );
		echo '<ul class="mg-multilang-translations">';
		foreach ( $this->plugin->languages()->all( true ) as $code => $language ) {
			if ( $code === $current ) {
				continue;
			}
			echo '<li><strong>' . esc_html( $language['name'] ) . '</strong>: ';
			if ( isset( $translations[ $code ] ) && current_user_can( 'edit_term', $translations[ $code ] ) ) {
				$other = get_term( $translations[ $code ] );
				printf( '<a href="%s">%s</a>', esc_url( (string) get_edit_term_link( $translations[ $code ], $taxonomy ) ), esc_html( $other instanceof \WP_Term ? $other->name : '' ) );
			} elseif ( isset( $translations[ $code ] ) ) {
				esc_html_e( 'exists', 'mg-multilang' );
			} else {
				$url = add_query_arg(
					array(
						'taxonomy'   => $taxonomy,
						'mlang_from' => $term->term_id,
						'mlang_lang' => $code,
					),
					admin_url( 'edit-tags.php' )
				);
				printf( '<a href="%s">%s</a>', esc_url( $url ), esc_html__( 'Add', 'mg-multilang' ) );
			}
			echo '</li>';
		}
		echo '</ul></td></tr>';
	}

	/**
	 * Saves term language and link: our nonce, then edit_term on both terms.
	 *
	 * @param int $term_id Term ID.
	 * @param int $tt_id   Term taxonomy ID.
	 * @return void
	 */
	public function save_term( $term_id, $tt_id ) {
		unset( $tt_id );
		if ( ! isset( $_POST[ self::NONCE . '_nonce' ] ) || ! is_string( $_POST[ self::NONCE . '_nonce' ] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ self::NONCE . '_nonce' ] ) ), self::NONCE ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_term', $term_id ) ) {
			return;
		}
		$lang = isset( $_POST['mlang_lang'] ) && is_string( $_POST['mlang_lang'] ) ? sanitize_key( wp_unslash( $_POST['mlang_lang'] ) ) : '';
		$from = isset( $_POST['mlang_from'] ) ? absint( wp_unslash( $_POST['mlang_from'] ) ) : 0;
		if ( $this->plugin->languages()->is_valid( $lang, true ) ) {
			$this->plugin->terms()->set_language( $term_id, $lang );
		}
		if ( $from && $from !== $term_id && current_user_can( 'edit_term', $from ) ) {
			$this->plugin->terms()->link( $from, $term_id );
		}
	}

	/**
	 * Language column of a term row.
	 *
	 * @param string $content Content.
	 * @param string $column  Column.
	 * @param int    $term_id Term ID.
	 * @return string
	 */
	public function render_term_column( $content, $column, $term_id ) {
		if ( 'mg_multilang' !== $column ) {
			return $content;
		}
		$own          = $this->plugin->terms()->get_language( $term_id );
		$translations = $this->plugin->terms()->get_translations( $term_id );
		$out          = '<span class="mg-multilang-column">';
		foreach ( $this->plugin->languages()->all( true ) as $code => $language ) {
			$class = $code === $own ? 'is-own' : ( isset( $translations[ $code ] ) ? 'is-done' : 'is-missing' );
			$out  .= '<span class="mg-multilang-pill ' . esc_attr( $class ) . '" title="' . esc_attr( $language['name'] ) . '">' . esc_html( strtoupper( $code ) ) . '</span>';
		}
		return $out . '</span>';
	}

	/**
	 * Language links above term lists.
	 *
	 * @param array<string, string> $views Views.
	 * @return array<string, string>
	 */
	public function term_views( $views ) {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- list filter.
		$current  = isset( $_GET['lang'] ) && is_string( $_GET['lang'] ) ? sanitize_key( wp_unslash( $_GET['lang'] ) ) : '';
		$taxonomy = isset( $_GET['taxonomy'] ) && is_string( $_GET['taxonomy'] ) ? sanitize_key( wp_unslash( $_GET['taxonomy'] ) ) : '';
		// phpcs:enable
		$base         = remove_query_arg( array( 'lang', 'paged' ), add_query_arg( 'taxonomy', $taxonomy, admin_url( 'edit-tags.php' ) ) );
		$views['all'] = sprintf( '<a href="%s"%s>%s</a>', esc_url( $base ), '' === $current ? ' class="current"' : '', esc_html__( 'All languages', 'mg-multilang' ) );
		foreach ( $this->plugin->languages()->all( true ) as $code => $language ) {
			$views[ 'mg_' . $code ] = sprintf( '<a href="%s"%s>%s</a>', esc_url( add_query_arg( 'lang', $code, $base ) ), $code === $current ? ' class="current"' : '', esc_html( $language['name'] ) );
		}
		return $views;
	}

	/**
	 * Applies the term list language filter on edit-tags.php.
	 *
	 * @param array<string, mixed> $args       Args.
	 * @param string[]             $taxonomies Taxonomies.
	 * @return array<string, mixed>
	 */
	public function filter_term_list( $args, $taxonomies ) {
		unset( $taxonomies );
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'edit-tags' !== $screen->base || isset( $args['lang'] ) ) {
			return $args;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- list filter.
		$lang = isset( $_GET['lang'] ) && is_string( $_GET['lang'] ) ? sanitize_key( wp_unslash( $_GET['lang'] ) ) : '';
		if ( $this->plugin->languages()->is_valid( $lang, true ) ) {
			$args['lang'] = $lang;
		}
		return $args;
	}
}
