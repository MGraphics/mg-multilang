<?php
/**
 * Admin screens: languages, strings, settings and tools.
 *
 * @package MG_Multilang
 */

namespace MG\Multilang\Admin;

use MG\Multilang\Languages;
use MG\Multilang\Plugin;
use MG\Multilang\Settings;
use MG\Multilang\Xliff;

defined( 'ABSPATH' ) || exit;

/**
 * Admin pages. Every form posts to admin-post.php; every handler checks the nonce
 * (check_admin_referer) and manage_options before it changes anything (rules 1 and 2).
 * Notices come from a fixed list of codes; request text is never echoed.
 */
final class Admin {

	const SLUG = 'mg-multilang';
	const CAP  = 'manage_options';

	/**
	 * Plugin container.
	 *
	 * @var Plugin
	 */
	private $plugin;

	/**
	 * Editor, list tables and term screens.
	 *
	 * @var Content
	 */
	private $content;

	/**
	 * Constructor.
	 *
	 * @param Plugin $plugin Plugin container.
	 */
	public function __construct( $plugin ) {
		$this->plugin  = $plugin;
		$this->content = new Content( $plugin );
	}

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public function register() {
		$this->content->register();
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'admin_init', array( $this, 'maybe_flush_rewrite' ) );
		add_action( 'init', array( $this, 'maybe_flush_rewrite' ), 99 );
		foreach ( self::actions() as $action ) {
			add_action( 'admin_post_mg_multilang_' . $action, array( $this, 'handle_' . $action ) );
		}
		add_filter( 'plugin_action_links_' . plugin_basename( MG_MULTILANG_FILE ), array( $this, 'action_links' ) );
	}

	/**
	 * Handled admin-post actions.
	 *
	 * @return string[]
	 */
	public static function actions() {
		return array( 'save_language', 'delete_language', 'set_default', 'save_strings', 'delete_string', 'save_settings', 'assign_default', 'export_strings', 'import_xliff', 'refresh_usage' );
	}

	/**
	 * Flushes rewrite rules once after settings or languages changed.
	 *
	 * @return void
	 */
	public function maybe_flush_rewrite() {
		if ( '1' === get_option( 'mg_multilang_flush_rewrite' ) && did_action( 'init' ) ) {
			delete_option( 'mg_multilang_flush_rewrite' );
			flush_rewrite_rules( false );
		}
	}

	/**
	 * Settings link on the plugins screen.
	 *
	 * @param string[] $links Links.
	 * @return string[]
	 */
	public function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Settings', 'mg-multilang' ) . '</a>' );
		return $links;
	}

	/**
	 * Admin URL of a tab.
	 *
	 * @param string               $tab  Tab.
	 * @param array<string, mixed> $args Extra query args.
	 * @return string
	 */
	public static function url( $tab = 'languages', $args = array() ) {
		return add_query_arg(
			array_merge(
				array(
					'page' => self::SLUG,
					'tab'  => $tab,
				),
				$args
			),
			admin_url( 'admin.php' )
		);
	}

	/**
	 * Menu.
	 *
	 * @return void
	 */
	public function menu() {
		add_menu_page( __( 'Languages', 'mg-multilang' ), __( 'Languages', 'mg-multilang' ), self::CAP, self::SLUG, array( $this, 'render' ), 'dashicons-translation', 81 );
		$tabs = $this->tabs();
		foreach ( $tabs as $tab => $label ) {
			add_submenu_page( self::SLUG, $label, $label, self::CAP, 'languages' === $tab ? self::SLUG : self::SLUG . '&tab=' . $tab, 'languages' === $tab ? array( $this, 'render' ) : '__return_null' );
		}
	}

	/**
	 * Tabs.
	 *
	 * @return array<string, string>
	 */
	private function tabs() {
		return array(
			'languages' => __( 'Languages', 'mg-multilang' ),
			'strings'   => __( 'Strings', 'mg-multilang' ),
			'settings'  => __( 'Settings', 'mg-multilang' ),
			'slugs'     => __( 'URL slugs', 'mg-multilang' ),
			'tools'     => __( 'Tools', 'mg-multilang' ),
		);
	}

	/**
	 * Admin CSS.
	 *
	 * @param string $hook Screen hook.
	 * @return void
	 */
	public function enqueue( $hook ) {
		wp_enqueue_style( 'mg-multilang-admin', plugins_url( 'assets/css/admin.css', MG_MULTILANG_FILE ), array(), MG_MULTILANG_VERSION );
		unset( $hook );
	}

	/**
	 * Current tab (allowlisted).
	 *
	 * @return string
	 */
	private function current_tab() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- navigation only.
		$tab = isset( $_GET['tab'] ) && is_string( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'languages';
		return array_key_exists( $tab, $this->tabs() ) ? $tab : 'languages';
	}

	/**
	 * Page.
	 *
	 * @return void
	 */
	public function render() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'mg-multilang' ), 403 );
		}
		$tab = $this->current_tab();
		echo '<div class="wrap mg-multilang-admin">';
		echo '<h1>' . esc_html__( 'Languages', 'mg-multilang' ) . '</h1>';
		$this->notices();
		echo '<nav class="nav-tab-wrapper">';
		foreach ( $this->tabs() as $key => $label ) {
			printf( '<a href="%s" class="nav-tab%s">%s</a>', esc_url( self::url( $key ) ), $key === $tab ? ' nav-tab-active' : '', esc_html( $label ) );
		}
		echo '</nav>';
		$view = new Views( $this->plugin );
		switch ( $tab ) {
			case 'strings':
				$view->strings();
				break;
			case 'settings':
				$view->settings();
				break;
			case 'slugs':
				$view->slugs();
				break;
			case 'tools':
				$view->tools();
				break;
			default:
				$view->languages();
		}
		echo '</div>';
	}

	/**
	 * Notice messages by code.
	 *
	 * @return array<string, array{0:string, 1:string}>
	 */
	private function notice_messages() {
		return array(
			'language_saved'   => array( 'success', __( 'Language saved.', 'mg-multilang' ) ),
			'language_deleted' => array( 'success', __( 'Language deleted.', 'mg-multilang' ) ),
			'language_in_use'  => array( 'error', __( 'This language still has content. Deactivate it instead, or move its content first.', 'mg-multilang' ) ),
			'language_default' => array( 'error', __( 'The default language cannot be deleted.', 'mg-multilang' ) ),
			'language_invalid' => array( 'error', __( 'The language was not saved: check the code, locale and name.', 'mg-multilang' ) ),
			'default_saved'    => array( 'success', __( 'Default language changed.', 'mg-multilang' ) ),
			'strings_saved'    => array( 'success', __( 'Translations saved.', 'mg-multilang' ) ),
			'string_deleted'   => array( 'success', __( 'String removed.', 'mg-multilang' ) ),
			'settings_saved'   => array( 'success', __( 'Settings saved.', 'mg-multilang' ) ),
			'assigned'         => array( 'success', __( 'Content without a language now has the default language.', 'mg-multilang' ) ),
			'import_done'      => array( 'success', __( 'XLIFF file imported. Translations land as drafts, or as revisions of published translations.', 'mg-multilang' ) ),
			'import_failed'    => array( 'error', __( 'The XLIFF file could not be imported.', 'mg-multilang' ) ),
			'export_failed'    => array( 'error', __( 'Nothing to export.', 'mg-multilang' ) ),
		);
	}

	/**
	 * Prints the notice named in the URL, and the last import report.
	 *
	 * @return void
	 */
	public function notices() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- code looked up in a fixed list.
		$code     = isset( $_GET['mg_notice'] ) && is_string( $_GET['mg_notice'] ) ? sanitize_key( wp_unslash( $_GET['mg_notice'] ) ) : '';
		$messages = $this->notice_messages();
		if ( isset( $messages[ $code ] ) ) {
			printf( '<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>', esc_attr( $messages[ $code ][0] ), esc_html( $messages[ $code ][1] ) );
		}
		$report = get_transient( 'mg_multilang_import_' . get_current_user_id() );
		if ( 'import_done' === $code && is_string( $report ) ) {
			$rows = json_decode( $report, true );
			if ( is_array( $rows ) ) {
				echo '<div class="notice notice-info"><ul>';
				foreach ( $rows as $row ) {
					if ( ! is_array( $row ) ) {
						continue;
					}
					$link = isset( $row['post_id'] ) && current_user_can( 'edit_post', (int) $row['post_id'] ) ? get_edit_post_link( (int) $row['post_id'] ) : '';
					echo '<li><code>' . esc_html( (string) ( $row['original'] ?? '' ) ) . '</code> — ' . esc_html( (string) ( $row['status'] ?? '' ) );
					if ( ! empty( $row['message'] ) ) {
						echo ': ' . esc_html( (string) $row['message'] );
					}
					if ( $link ) {
						echo ' <a href="' . esc_url( $link ) . '">' . esc_html__( 'Edit', 'mg-multilang' ) . '</a>';
					}
					echo '</li>';
				}
				echo '</ul></div>';
			}
			delete_transient( 'mg_multilang_import_' . get_current_user_id() );
		}
	}

	/**
	 * Common guard of every handler: capability, then nonce.
	 *
	 * @param string $action Action name.
	 * @return void
	 */
	private function guard( $action ) {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'mg-multilang' ), 403 );
		}
		check_admin_referer( 'mg_multilang_' . $action );
	}

	/**
	 * Redirects back with a notice.
	 *
	 * @param string $tab    Tab.
	 * @param string $notice Notice code.
	 * @return void
	 */
	private function back( $tab, $notice ) {
		wp_safe_redirect( self::url( $tab, array( 'mg_notice' => $notice ) ) );
		$this->stop();
	}

	/**
	 * Ends a handler (replaceable in tests).
	 *
	 * @return void
	 */
	private function stop() {
		/** This filter is documented in src/Router.php */
		if ( apply_filters( 'mg_multilang_exit_after_redirect', true ) ) {
			exit;
		}
		throw new Handler_Done();
	}

	/**
	 * POST field as string.
	 *
	 * @param string $key Field.
	 * @return string
	 */
	private static function field( $key ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in guard().
		return isset( $_POST[ $key ] ) && is_string( $_POST[ $key ] ) ? trim( sanitize_textarea_field( wp_unslash( $_POST[ $key ] ) ) ) : '';
	}

	/**
	 * POST field as array of strings.
	 *
	 * @param string $key Field.
	 * @return array<int|string, mixed>
	 */
	private static function field_array( $key ) {
		// Strings may hold HTML, so the common filter is wp_kses_post; callers narrow it further.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in guard().
		return isset( $_POST[ $key ] ) && is_array( $_POST[ $key ] ) ? (array) map_deep( wp_unslash( $_POST[ $key ] ), 'wp_kses_post' ) : array();
	}

	/**
	 * Adds or edits a language.
	 *
	 * @return void
	 */
	public function handle_save_language() {
		$this->guard( 'save_language' );
		$languages = $this->plugin->languages();
		$all       = $languages->all( true );
		$original  = sanitize_key( self::field( 'original_code' ) );
		$language  = array(
			'code'     => '' !== $original ? $original : self::field( 'code' ),
			'locale'   => self::field( 'locale' ),
			'name'     => self::field( 'name' ),
			'hreflang' => self::field( 'hreflang' ),
			'flag'     => self::field( 'flag' ),
			'rtl'      => '1' === self::field( 'rtl' ),
			'active'   => '1' === self::field( 'active' ) || '' === $original,
			'order'    => (int) self::field( 'order' ),
		);
		$clean     = Languages::sanitize_language( $language );
		if ( is_wp_error( $clean ) || ( '' === $original && isset( $all[ $clean['code'] ] ) ) || ( '' !== $original && ! isset( $all[ $original ] ) ) ) {
			$this->back( 'languages', 'language_invalid' );
			return;
		}
		$all[ $clean['code'] ] = $clean;
		$default               = $languages->default_code();
		$result                = $languages->save( array_values( $all ), '' !== $default ? $default : $clean['code'] );
		$this->back( 'languages', is_wp_error( $result ) ? 'language_invalid' : 'language_saved' );
	}

	/**
	 * Deletes a language that has no content.
	 *
	 * @return void
	 */
	public function handle_delete_language() {
		$this->guard( 'delete_language' );
		$code      = sanitize_key( self::field( 'code' ) );
		$languages = $this->plugin->languages();
		if ( $code === $languages->default_code() ) {
			$this->back( 'languages', 'language_default' );
			return;
		}
		$posts = $this->plugin->groups()->count_by_language( 'post' );
		$terms = $this->plugin->groups()->count_by_language( 'term' );
		if ( ! empty( $posts[ $code ] ) || ! empty( $terms[ $code ] ) ) {
			$this->back( 'languages', 'language_in_use' );
			return;
		}
		$all = $languages->all( true );
		unset( $all[ $code ] );
		$languages->save( array_values( $all ), $languages->default_code() );
		$this->back( 'languages', 'language_deleted' );
	}

	/**
	 * Changes the default language.
	 *
	 * @return void
	 */
	public function handle_set_default() {
		$this->guard( 'set_default' );
		$code      = sanitize_key( self::field( 'code' ) );
		$languages = $this->plugin->languages();
		$result    = $languages->is_valid( $code, true ) ? $languages->save( array_values( $languages->all( true ) ), $code ) : new \WP_Error( 'x', 'x' );
		$this->back( 'languages', is_wp_error( $result ) ? 'language_invalid' : 'default_saved' );
	}

	/**
	 * Saves string translations: strings[unit id][lang] = value.
	 *
	 * @return void
	 */
	public function handle_save_strings() {
		$this->guard( 'save_strings' );
		$posted = self::field_array( 'strings' );
		$known  = array();
		foreach ( $this->plugin->strings()->all() as $string ) {
			$known[ Xliff::string_unit_id( $string['context'], $string['name'] ) ] = $string;
		}
		foreach ( $posted as $id => $values ) {
			if ( ! is_string( $id ) || ! isset( $known[ $id ] ) || ! is_array( $values ) ) {
				continue;
			}
			foreach ( $values as $lang => $value ) {
				if ( is_string( $lang ) && is_string( $value ) && ( $known[ $id ]['translations'][ $lang ] ?? null ) !== $value ) {
					$this->plugin->strings()->save_translation( $known[ $id ]['context'], $known[ $id ]['name'], $lang, $value );
				}
			}
		}
		$this->back( 'strings', 'strings_saved' );
	}

	/**
	 * Removes a string from the registry.
	 *
	 * @return void
	 */
	public function handle_delete_string() {
		$this->guard( 'delete_string' );
		$id = self::field( 'string' );
		foreach ( $this->plugin->strings()->all() as $string ) {
			if ( Xliff::string_unit_id( $string['context'], $string['name'] ) === $id ) {
				$this->plugin->strings()->delete_string( $string['context'], $string['name'] );
			}
		}
		$this->back( 'strings', 'string_deleted' );
	}

	/**
	 * Saves the settings (and, from the slugs tab, the translated slugs).
	 *
	 * @return void
	 */
	public function handle_save_settings() {
		$this->guard( 'save_settings' );
		$section = self::field( 'section' );
		if ( 'slugs' === $section ) {
			$this->plugin->settings()->update(
				array(
					'slugs'        => self::field_array( 'slugs' ),
					'shared_slugs' => '1' === self::field( 'shared_slugs' ),
				)
			);
			$this->back( 'slugs', 'settings_saved' );
			return;
		}
		$lines = static function ( $text ) {
			return array_values( array_filter( array_map( 'trim', preg_split( '/[\r\n,]+/', (string) $text ) ) ) );
		};
		$this->plugin->settings()->update(
			array(
				'post_types'      => self::field_array( 'post_types' ),
				'taxonomies'      => self::field_array( 'taxonomies' ),
				'detect'          => self::field( 'detect' ),
				'excluded_paths'  => $lines( self::field( 'excluded_paths' ) ),
				'sync'            => self::field_array( 'sync' ),
				'media'           => '1' === self::field( 'media' ),
				'sitemaps'        => '1' === self::field( 'sitemaps' ),
				'text_domains'    => $lines( self::field( 'text_domains' ) ),
				'deepl_formality' => self::field( 'deepl_formality' ),
				'deepl_glossary'  => self::field_array( 'deepl_glossary' ),
				'delete_data'     => '1' === self::field( 'delete_data' ),
			)
		);
		$this->plugin->posts()->assign_default_language( 500 );
		$this->plugin->terms()->assign_default_language( 500 );
		$this->back( 'settings', 'settings_saved' );
	}

	/**
	 * Gives the default language to content without one.
	 *
	 * @return void
	 */
	public function handle_assign_default() {
		$this->guard( 'assign_default' );
		\MG\Multilang\Install::assign_defaults( $this->plugin );
		$this->back( 'tools', 'assigned' );
	}

	/**
	 * Downloads the strings of a language as XLIFF.
	 *
	 * @return void
	 */
	public function handle_export_strings() {
		$this->guard( 'export_strings' );
		$lang    = sanitize_key( self::field( 'lang' ) );
		$version = '1.2' === self::field( 'version' ) ? '1.2' : '2.0';
		$xml     = $this->plugin->xliff()->export_strings( $lang, $version );
		if ( is_wp_error( $xml ) ) {
			$this->back( 'tools', 'export_failed' );
			return;
		}
		self::download( 'strings-' . $lang . '.xliff', $xml );
		$this->stop();
	}

	/**
	 * Sends an XLIFF download.
	 *
	 * @param string $filename File name.
	 * @param string $xml      XML.
	 * @return void
	 */
	public static function download( $filename, $xml ) {
		if ( ! headers_sent() ) {
			nocache_headers();
			header( 'Content-Type: application/x-xliff+xml; charset=UTF-8' );
			header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( $filename ) . '"' );
			header( 'X-Content-Type-Options: nosniff' );
		}
		echo $xml; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- XML built with DOMDocument, served as a download.
	}

	/**
	 * Imports an uploaded XLIFF file (each post is checked with edit_post inside).
	 *
	 * @return void
	 */
	public function handle_import_xliff() {
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'mg-multilang' ), 403 );
		}
		check_admin_referer( 'mg_multilang_import_xliff' );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified above.
		$file = isset( $_FILES['xliff'] ) && is_array( $_FILES['xliff'] ) ? $_FILES['xliff'] : null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		if ( ! $file || ! isset( $file['tmp_name'], $file['size'], $file['error'] ) || UPLOAD_ERR_OK !== (int) $file['error'] || (int) $file['size'] > Xliff::MAX_BYTES || ! is_uploaded_file( (string) $file['tmp_name'] ) ) {
			$this->back( 'tools', 'import_failed' );
			return;
		}
		$xml    = (string) file_get_contents( (string) $file['tmp_name'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- uploaded temp file.
		$report = $this->plugin->xliff()->import( $xml );
		if ( is_wp_error( $report ) ) {
			$this->back( 'tools', 'import_failed' );
			return;
		}
		set_transient( 'mg_multilang_import_' . get_current_user_id(), (string) wp_json_encode( $report ), 10 * MINUTE_IN_SECONDS );
		$this->back( 'tools', 'import_done' );
	}

	/**
	 * Refreshes the DeepL usage figures.
	 *
	 * @return void
	 */
	public function handle_refresh_usage() {
		$this->guard( 'refresh_usage' );
		delete_transient( 'mg_multilang_deepl_usage' );
		$this->back( 'settings', 'settings_saved' );
	}
}
