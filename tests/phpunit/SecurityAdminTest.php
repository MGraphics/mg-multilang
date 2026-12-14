<?php
/**
 * Admin forms, editor screens, escaping and the serialization gate (report §3).
 *
 * @package MG_Multilang
 */

use MG\Multilang\Admin\Admin;
use MG\Multilang\Admin\Content;
use MG\Multilang\Admin\Handler_Done;

/**
 * @group security
 */
class SecurityAdminTest extends MG_Multilang_TestCase {

	/** @var Admin */
	private $admin;

	public function set_up() {
		parent::set_up();
		$this->plugin->router()->set_context( 'admin' );
		$this->admin = $this->plugin->get( 'admin' );
		add_filter( 'wp_redirect', array( $this, 'catch_redirect' ) );
	}

	/** @var string */
	public $redirect = '';

	public function catch_redirect( $location ) {
		$this->redirect = $location;
		return false;
	}

	public function tear_down() {
		$_POST    = array();
		$_REQUEST = array();
		$_FILES   = array();
		parent::tear_down();
	}

	/**
	 * Valid POST bodies for each handler.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function bodies() {
		return array(
			'save_language'   => array( 'code' => 'fr', 'locale' => 'fr_FR', 'name' => 'Français', 'active' => '1' ),
			'delete_language' => array( 'code' => 'de' ),
			'set_default'     => array( 'code' => 'en' ),
			'save_strings'    => array( 'strings' => array() ),
			'delete_string'   => array( 'context' => 'theme', 'name' => 'x' ),
			'save_settings'   => array( 'section' => 'general', 'detect' => 'server' ),
			'assign_default'  => array(),
			'export_strings'  => array( 'lang' => 'en' ),
			'import_xliff'    => array(),
			'refresh_usage'   => array(),
		);
	}

	/**
	 * Runs a handler; returns "done", "die" or "returned".
	 */
	private function run_handler( $action, array $body, $nonce ) {
		$_POST = $body;
		if ( $nonce ) {
			$_POST['_wpnonce'] = wp_create_nonce( 'mg_multilang_' . $action );
		}
		$_REQUEST = $_POST;
		ob_start();
		try {
			$this->admin->{'handle_' . $action}();
			$result = 'returned';
		} catch ( Handler_Done $e ) {
			$result = 'done';
		} catch ( WPDieException $e ) {
			$result = 'die';
		} finally {
			ob_end_clean();
		}
		return $result;
	}

	public function test_every_handler_is_hooked() {
		foreach ( Admin::actions() as $action ) {
			$this->assertNotFalse( has_action( 'admin_post_mg_multilang_' . $action ), $action );
			$this->assertFalse( has_action( 'admin_post_nopriv_mg_multilang_' . $action ), $action . ' must not run for visitors' );
			$this->assertArrayHasKey( $action, $this->bodies() );
		}
	}

	public function test_handlers_require_capability_and_nonce() {
		$failures = array();
		foreach ( array( 'anonymous', 'subscriber', 'contributor', 'author', 'editor', 'administrator' ) as $role ) {
			foreach ( $this->bodies() as $action => $body ) {
				$this->login_as( $role );
				$allowed = 'administrator' === $role || ( 'import_xliff' === $action && in_array( $role, array( 'contributor', 'author', 'editor' ), true ) );
				$before  = get_option( 'mg_multilang_languages' ) . get_option( 'mg_multilang_settings' );
				$with    = $this->run_handler( $action, $body, true );
				if ( $allowed && 'done' !== $with ) {
					$failures[] = "$role/$action with nonce: $with";
				}
				if ( ! $allowed ) {
					if ( 'die' !== $with ) {
						$failures[] = "$role/$action should die: $with";
					}
					if ( $before !== get_option( 'mg_multilang_languages' ) . get_option( 'mg_multilang_settings' ) ) {
						$failures[] = "$role/$action changed data";
					}
				}
				if ( $allowed ) {
					$this->set_up_languages();
					$before  = get_option( 'mg_multilang_languages' ) . get_option( 'mg_multilang_settings' );
					$without = $this->run_handler( $action, $body, false );
					if ( 'die' !== $without ) {
						$failures[] = "$role/$action without nonce: $without";
					}
					if ( $before !== get_option( 'mg_multilang_languages' ) . get_option( 'mg_multilang_settings' ) ) {
						$failures[] = "$role/$action without nonce changed data";
					}
				}
				$this->set_up_languages();
			}
		}
		$this->assertSame( array(), $failures, implode( "\n", $failures ) );
	}

	private function set_up_languages() {
		$this->plugin->languages()->save(
			array(
				array( 'code' => 'pl', 'locale' => 'pl_PL', 'name' => 'Polski', 'flag' => 'pl', 'order' => 0 ),
				array( 'code' => 'en', 'locale' => 'en_GB', 'name' => 'English', 'flag' => 'gb', 'order' => 1 ),
				array( 'code' => 'de', 'locale' => 'de_DE', 'name' => 'Deutsch', 'flag' => 'de', 'order' => 2 ),
			),
			'pl'
		);
		$this->plugin->settings()->update( array( 'detect' => 'off' ) );
	}

	public function test_delete_language_with_content_is_refused() {
		$this->login_as( 'administrator' );
		$this->post_in( 'de' );
		$this->assertSame( 'done', $this->run_handler( 'delete_language', array( 'code' => 'de' ), true ) );
		$this->assertTrue( $this->plugin->languages()->is_valid( 'de', true ) );
		$this->assertStringContainsString( 'mg_notice=', $this->redirect );
	}

	public function test_notices_are_fixed_codes() {
		$this->login_as( 'administrator' );
		$_GET['page']      = 'mg-multilang';
		$_GET['mg_notice'] = '<script>alert(1)</script>';
		ob_start();
		$this->admin->notices();
		$html = ob_get_clean();
		unset( $_GET['page'], $_GET['mg_notice'] );
		$this->assertStringNotContainsString( '<script', $html );
	}

	public function test_admin_pages_escape_stored_values() {
		$this->login_as( 'administrator' );
		$this->plugin->strings()->register_string( 'evil', '"><img src=x onerror=alert(1)>', 'theme' );
		$this->plugin->strings()->save_translation( 'theme', 'evil', 'en', 'ok' );
		$views = new MG\Multilang\Admin\Views( $this->plugin );
		ob_start();
		$views->languages();
		$views->strings();
		$views->settings();
		$views->slugs();
		$views->tools();
		$html = ob_get_clean();
		$this->assertStringNotContainsString( '<img src=x', $html );
		$this->assertStringContainsString( '&quot;&gt;&lt;img src=x', $html );
		$this->assertStringNotContainsString( 'test-key-0000', $html, 'The DeepL key must never be printed.' );
		$this->assertStringContainsString( 'mg-multilang-badge--ok', $html );
	}

	public function test_meta_box_save_checks_nonce_and_both_posts() {
		$content = new Content( $this->plugin );
		$admin   = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$source  = $this->post_in( 'pl', array( 'post_author' => $admin, 'post_status' => 'private', 'post_content' => 'PRIVATE' ) );

		$me  = $this->login_as( 'contributor' );
		$own = $this->post_in( 'en', array( 'post_author' => $me, 'post_status' => 'draft' ) );

		// No nonce: nothing happens.
		$_POST = array( 'mlang_lang' => 'de', 'mlang_from' => $source );
		$content->save_meta_box( $own, get_post( $own ) );
		$this->assertSame( 'en', $this->plugin->posts()->get_language( $own ) );

		// Nonce, but the contributor cannot edit the source: language saved, no link.
		$_POST[ Content::NONCE . '_nonce' ] = wp_create_nonce( Content::NONCE );
		$content->save_meta_box( $own, get_post( $own ) );
		$this->assertSame( 'de', $this->plugin->posts()->get_language( $own ) );
		$this->assertCount( 1, $this->plugin->posts()->get_translations( $own ) );
		$this->assertStringNotContainsString( 'PRIVATE', get_post( $own )->post_content );

		// An editor may link them.
		$editor_post = $own;
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$_POST[ Content::NONCE . '_nonce' ] = wp_create_nonce( Content::NONCE );
		$content->save_meta_box( $editor_post, get_post( $editor_post ) );
		$this->assertSame( $source, $this->plugin->posts()->get_translation( $editor_post, 'pl' ) );
	}

	public function test_bulk_duplicate_skips_posts_the_user_cannot_edit() {
		$content = new Content( $this->plugin );
		$admin   = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$theirs  = $this->post_in( 'pl', array( 'post_author' => $admin ) );
		$me      = $this->login_as( 'author' );
		$mine    = $this->post_in( 'pl', array( 'post_author' => $me ) );
		$url     = $content->handle_bulk_actions( 'edit.php', 'mg_multilang_duplicate_en', array( $theirs, $mine ) );
		$this->assertStringContainsString( 'mg_created=1', $url );
		$this->assertStringContainsString( 'mg_skipped=1', $url );
		$this->assertNull( $this->plugin->posts()->get_translation( $theirs, 'en' ) );
		$this->assertNotNull( $this->plugin->posts()->get_translation( $mine, 'en' ) );
	}

	public function test_add_translation_link_is_read_only() {
		$content = new Content( $this->plugin );
		$admin   = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$source  = $this->post_in( 'pl', array( 'post_author' => $admin ) );
		$this->login_as( 'contributor' );
		$_GET['mlang_from'] = (string) $source;
		$_GET['mlang_lang'] = 'en';
		$draft              = self::factory()->post->create( array( 'post_status' => 'auto-draft' ) );
		ob_start();
		$content->render_meta_box( get_post( $draft ) );
		$html = ob_get_clean();
		unset( $_GET['mlang_from'], $_GET['mlang_lang'] );
		// The contributor cannot edit the source, so the request is ignored entirely.
		$this->assertStringNotContainsString( 'name="mlang_from"', $html );
		$this->assertCount( 1, $this->plugin->posts()->get_translations( $source ) );
	}

	public function test_term_save_checks_nonce_and_edit_term() {
		$content = new Content( $this->plugin );
		$cat     = $this->plugin->terms()->with_pending_language( 'pl', function () { return self::factory()->category->create(); } );
		$other   = $this->plugin->terms()->with_pending_language( 'en', function () { return self::factory()->category->create(); } );
		$this->login_as( 'author' );
		$_POST = array( 'mlang_lang' => 'de', 'mlang_from' => $other, Content::NONCE . '_nonce' => wp_create_nonce( Content::NONCE ) );
		$content->save_term( $cat, 0 );
		$this->assertSame( 'pl', $this->plugin->terms()->get_language( $cat ) );
		$this->login_as( 'editor' );
		$_POST[ Content::NONCE . '_nonce' ] = wp_create_nonce( Content::NONCE );
		$content->save_term( $cat, 0 );
		$this->assertSame( 'de', $this->plugin->terms()->get_language( $cat ) );
		$this->assertSame( $other, $this->plugin->terms()->get_translation( $cat, 'en' ) );
	}

	public function test_language_terms_cannot_be_assigned_with_tax_input() {
		$me   = $this->login_as( 'contributor' );
		$post = $this->post_in( 'pl', array( 'post_author' => $me, 'post_status' => 'draft' ) );
		wp_update_post(
			array(
				'ID'        => $post,
				'tax_input' => array( 'mlang_language' => array( $this->plugin->posts()->term_for( 'en' ) ) ),
			)
		);
		$this->assertSame( 'pl', $this->plugin->posts()->get_language( $post ) );
		wp_set_object_terms( $post, array( $this->plugin->posts()->term_for( 'en' ) ), 'mlang_language' );
		$this->assertSame( 'pl', $this->plugin->posts()->get_language( $post ) );
		foreach ( array( 'manage_terms', 'edit_terms', 'delete_terms', 'assign_terms' ) as $cap ) {
			$this->assertSame( 'manage_options', get_taxonomy( 'mlang_language' )->cap->$cap );
		}
	}

	public function test_search_form_action_is_language_home_and_attributes_stay_escaped() {
		$this->visit( '/en/' );
		$form = get_search_form( array( 'echo' => false ) );
		$this->assertStringContainsString( 'action="http://example.org/en/"', $form );
		$html = do_blocks( '<!-- wp:search {"label":"\"><script>alert(1)</script>","buttonText":"Go"} /-->' );
		$this->assertStringNotContainsString( '<script>alert(1)', $html );
		$this->assertStringContainsString( 'action="http://example.org/en/"', $html );
	}

	public function test_no_unserialize_in_plugin_code() {
		$dir   = dirname( __DIR__, 2 );
		$files = array_merge( glob( $dir . '/src/*.php' ), glob( $dir . '/src/*/*.php' ), array( $dir . '/mg-multilang.php', $dir . '/uninstall.php' ) );
		$this->assertNotEmpty( $files );
		foreach ( $files as $file ) {
			$code = (string) file_get_contents( $file );
			$this->assertDoesNotMatchRegularExpression( '/\b(?:maybe_)?unserialize\s*\(/', $code, basename( $file ) . ' calls unserialize' );
		}
	}

	public function test_settings_and_languages_are_json() {
		$this->plugin->settings()->update( array( 'detect' => 'js' ) );
		global $wpdb;
		$raw = $wpdb->get_var( "SELECT option_value FROM {$wpdb->options} WHERE option_name = 'mg_multilang_settings'" );
		$this->assertStringStartsWith( '{', (string) $raw );
		$this->assertIsArray( json_decode( (string) get_option( 'mg_multilang_languages' ), true ) );
		$this->assertIsArray( json_decode( (string) get_option( 'mg_multilang_settings' ), true ) );
	}
}
