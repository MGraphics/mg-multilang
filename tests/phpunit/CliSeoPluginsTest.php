<?php
/**
 * WP-CLI commands and the Yoast / Rank Math adapters.
 *
 * @package MG_Multilang
 */

require_once __DIR__ . '/stubs/wp-cli.php';

use MG\Multilang\Cli;

class CliSeoPluginsTest extends MG_Multilang_TestCase {

	/** @var Cli */
	private $cli;

	public function set_up() {
		parent::set_up();
		$this->cli    = new Cli( $this->plugin );
		WP_CLI::$out = array();
	}

	private function run_cli( $method, array $args, array $assoc = array() ) {
		try {
			$this->cli->$method( $args, $assoc );
			return true;
		} catch ( MG_Multilang_Cli_Error $e ) {
			return false;
		}
	}

	public function test_lang_commands() {
		$this->assertTrue( $this->run_cli( 'lang', array( 'add', 'fr' ), array( 'locale' => 'fr_FR', 'name' => 'Français', 'flag' => 'fr' ) ) );
		$this->assertTrue( $this->plugin->languages()->is_valid( 'fr' ) );
		$this->assertFalse( $this->run_cli( 'lang', array( 'add', 'fr' ), array( 'locale' => 'fr_FR', 'name' => 'x' ) ) );
		$this->assertFalse( $this->run_cli( 'lang', array( 'add', 'x"y' ), array( 'locale' => 'fr_FR', 'name' => 'x' ) ) );
		$this->assertTrue( $this->run_cli( 'lang', array( 'update', 'fr' ), array( 'inactive' => true ) ) );
		$this->assertFalse( $this->plugin->languages()->is_valid( 'fr' ) );
		$this->assertTrue( $this->run_cli( 'lang', array( 'list' ), array( 'format' => 'json' ) ) );
		$this->assertStringContainsString( '"code":"fr"', end( WP_CLI::$out ) );
		$this->post_in( 'de' );
		$this->assertFalse( $this->run_cli( 'lang', array( 'delete', 'de' ) ), 'languages with content stay' );
		$this->assertFalse( $this->run_cli( 'lang', array( 'delete', 'pl' ) ), 'the default stays' );
		$this->assertTrue( $this->run_cli( 'lang', array( 'delete', 'fr' ) ) );
	}

	public function test_post_and_term_commands() {
		$a = $this->post_in( 'pl' );
		$b = $this->post_in( 'pl' );
		$this->assertTrue( $this->run_cli( 'post', array( 'set-lang', (string) $b, 'en' ) ) );
		$this->assertTrue( $this->run_cli( 'post', array( 'link', (string) $a, (string) $b ) ) );
		$this->assertSame( $b, $this->plugin->posts()->get_translation( $a, 'en' ) );
		$this->assertTrue( $this->run_cli( 'post', array( 'duplicate', (string) $a, 'de' ), array( 'copy-content' => true ) ) );
		$this->assertNotNull( $this->plugin->posts()->get_translation( $a, 'de' ) );
		$this->assertTrue( $this->run_cli( 'post', array( 'unlink', (string) $b ) ) );
		$this->assertNull( $this->plugin->posts()->get_translation( $a, 'en' ) );
		$this->assertFalse( $this->run_cli( 'post', array( 'set-lang', '999999', 'en' ) ) );

		$t = $this->plugin->terms()->with_pending_language( 'pl', function () { return self::factory()->category->create(); } );
		$this->assertTrue( $this->run_cli( 'term', array( 'set-lang', (string) $t, 'de' ) ) );
		$this->assertSame( 'de', $this->plugin->terms()->get_language( $t ) );
	}

	public function test_strings_and_xliff_commands() {
		$this->plugin->strings()->register_string( 'cta', 'Zacznij', 'theme' );
		$this->assertTrue( $this->run_cli( 'strings', array( 'set', 'theme', 'cta', 'en', 'Start' ) ) );
		$this->assertSame( 'Start', $this->plugin->strings()->get_translation( 'cta', 'theme', 'en' ) );

		$file = get_temp_dir() . 'mg-multilang-cli-' . wp_generate_password( 6, false ) . '.json';
		$this->assertTrue( $this->run_cli( 'strings', array( 'export', $file ) ) );
		$this->assertStringContainsString( 'Start', (string) file_get_contents( $file ) );
		$this->plugin->strings()->save_translation( 'theme', 'cta', 'en', '' );
		$this->assertTrue( $this->run_cli( 'strings', array( 'import', $file ) ) );
		$this->assertSame( 'Start', $this->plugin->strings()->get_translation( 'cta', 'theme', 'en' ) );
		unlink( $file );

		$post = $this->post_in( 'pl', array( 'post_title' => 'Tytuł' ) );
		$xliff = get_temp_dir() . 'mg-multilang-cli-' . wp_generate_password( 6, false ) . '.xliff';
		$this->assertTrue( $this->run_cli( 'xliff', array( 'export', $xliff ), array( 'posts' => (string) $post, 'to' => 'de' ) ) );
		$this->assertStringContainsString( 'Tytuł', (string) file_get_contents( $xliff ) );
		wp_set_current_user( 0 );
		$this->assertFalse( $this->run_cli( 'xliff', array( 'import', $xliff ) ), 'imports need --user' );
		unlink( $xliff );
	}

	public function test_deepl_command_needs_a_user_and_valid_language() {
		$this->assertFalse( $this->run_cli( 'deepl', array( 'translate', '1' ), array( 'to' => 'de' ) ) );
		$this->login_as( 'administrator' );
		$this->assertFalse( $this->run_cli( 'deepl', array( 'translate', '1' ), array( 'to' => 'xx' ) ) );
		foreach ( WP_CLI::$out as $line ) {
			$this->assertStringNotContainsString( 'test-key', $line );
		}
	}

	public function test_yoast_and_rank_math_sitemap_queries_follow_language() {
		global $wpdb;
		$pl = $this->post_in( 'pl' );
		$en = $this->post_in( 'en' );
		$this->visit( '/en/' );
		$seo = $this->plugin->get( 'seo_plugins' );

		$where = $seo->yoast_where( false, 'post' );
		$ids   = $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'post' AND post_status = 'publish' {$where}" );
		$this->assertSame( array( (string) $en ), $ids );

		$where = $seo->rank_math_where( '', 'post' );
		$ids   = $wpdb->get_col( "SELECT p.ID FROM {$wpdb->posts} AS p WHERE p.post_type = 'post' AND p.post_status = 'publish' {$where}" );
		$this->assertSame( array( (string) $en ), $ids );

		$this->assertSame( '', $seo->rank_math_where( '', 'product' ), 'untranslated types are untouched' );
		$this->assertFalse( $seo->rank_math_caching( true ) );

		$this->plugin->settings()->update( array( 'sitemaps' => false ) );
		$this->assertFalse( $seo->yoast_where( false, 'post' ) );
		$this->assertTrue( $seo->rank_math_caching( true ) );
		unset( $pl );
	}

	public function test_seo_home_strings_are_translated_on_the_home_page() {
		$seo = $this->plugin->get( 'seo_plugins' );
		$this->plugin->strings()->register_string( 'home_title', 'Strona główna', 'SEO' );
		$this->plugin->strings()->save_translation( 'SEO', 'home_title', 'en', 'Home <b>page</b>' );
		$this->visit( '/en/' );
		$this->assertSame( 'Home page', $seo->home_title( 'Strona główna' ) );
		$this->visit( '/' );
		$this->assertSame( 'Strona główna', $seo->home_title( 'Strona główna' ) );
	}
}
