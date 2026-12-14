<?php
/**
 * URL routing in directory mode and language-aware links.
 *
 * @package MG_Multilang
 */

class RoutingTest extends MG_Multilang_TestCase {

	public function test_unprefixed_url_is_default_language() {
		$id = $this->post_in( 'pl', array( 'post_name' => 'polityka-prywatnosci', 'post_type' => 'page' ) );
		$this->visit( '/polityka-prywatnosci/' );
		$this->assertSame( 'pl', $this->plugin->router()->current() );
		$this->assertQueryTrue( 'is_page', 'is_singular' );
		$this->assertSame( $id, get_queried_object_id() );
		$this->assertSame( 'pl_PL', get_locale() );
	}

	public function test_prefixed_url_sets_language_and_resolves() {
		$id = $this->post_in( 'en', array( 'post_name' => 'privacy-policy', 'post_type' => 'page' ) );
		$this->visit( '/en/privacy-policy/' );
		$this->assertSame( 'en', $this->plugin->router()->current() );
		$this->assertQueryTrue( 'is_page', 'is_singular' );
		$this->assertSame( $id, get_queried_object_id() );
		$this->assertSame( 'en_GB', get_locale() );
		$this->assertSame( 'http://example.org/en/', home_url( '/' ) );
	}

	public function test_language_home() {
		$this->visit( '/de/' );
		$this->assertSame( 'de', $this->plugin->router()->current() );
		$this->assertQueryTrue( 'is_home', 'is_front_page' );
	}

	public function test_permalinks_carry_post_language() {
		$pl = $this->post_in( 'pl', array( 'post_name' => 'witaj' ) );
		$en = $this->post_in( 'en', array( 'post_name' => 'hello' ) );
		$this->assertSame( 'http://example.org/witaj/', get_permalink( $pl ) );
		$this->assertSame( 'http://example.org/en/hello/', get_permalink( $en ) );
		// Independent of the current language.
		$this->visit( '/de/' );
		$this->assertSame( 'http://example.org/witaj/', get_permalink( $pl ) );
		$this->assertSame( 'http://example.org/en/hello/', get_permalink( $en ) );
	}

	public function test_excluded_paths_never_get_a_language() {
		$router = $this->plugin->router();
		$this->assertTrue( $router->is_excluded_path( 'activate' ) );
		$this->assertTrue( $router->is_excluded_path( '.well-known/assetlinks.json' ) );
		$this->assertTrue( $router->is_excluded_path( 'wp-json/wp/v2/posts' ) );
		$this->assertTrue( $router->is_excluded_path( 'wp-login.php' ) );
		$this->assertFalse( $router->is_excluded_path( 'activated-page' ) );
		$this->assertFalse( $router->is_excluded_path( 'en/about' ) );

		$this->visit( '/de/' );
		$this->assertSame( 'http://example.org/activate', home_url( 'activate' ) );
		$this->assertSame( 'http://example.org/wp-login.php', wp_login_url() );
		$this->assertStringStartsWith( 'http://example.org/wp-json/', get_rest_url() );
		$this->assertStringStartsWith( 'http://example.org/wp-admin/', admin_url() );
	}

	public function test_activate_is_default_language_even_with_query() {
		$_SERVER['REQUEST_URI'] = '/activate?mode=resetPassword&oobCode=abc';
		$this->plugin->router()->detect_language();
		$this->assertTrue( $this->plugin->router()->is_excluded() );
		$this->assertSame( 'pl', $this->plugin->router()->current() );
	}

	public function test_link_prefix_helpers() {
		$links = $this->plugin->links();
		$this->assertSame( 'http://example.org/en/about/', $links->add_language( 'http://example.org/about/', 'en' ) );
		$this->assertSame( 'http://example.org/de/about/', $links->add_language( 'http://example.org/en/about/', 'de' ) );
		$this->assertSame( 'http://example.org/about/', $links->add_language( 'http://example.org/en/about/', 'pl' ) );
		$this->assertSame( 'http://example.org/en/?s=x', $links->add_language( 'http://example.org/?s=x', 'en' ) );
		$this->assertSame( 'http://example.org/en', $links->add_language( 'http://example.org', 'en' ) );
		$this->assertSame( 'https://example.org/en/x/', $links->add_language( 'https://example.org/x/', 'en' ), 'Scheme is kept.' );
		$this->assertSame( '/en/x/', $links->add_language( '/x/', 'en' ), 'Relative URLs.' );
		$this->assertSame( 'http://other.org/x/', $links->add_language( 'http://other.org/x/', 'en' ), 'External URLs are left alone.' );
		$this->assertSame( 'http://example.org.evil.com/x/', $links->add_language( 'http://example.org.evil.com/x/', 'en' ) );
		$this->assertSame( 'http://example.org/english/', $links->add_language( 'http://example.org/english/', 'pl' ), 'Only whole segments are prefixes.' );
		$this->assertSame( 'en', $links->url_language( 'http://example.org/en/x/' ) );
		$this->assertSame( 'pl', $links->url_language( 'http://example.org/x/' ) );
		$this->assertNull( $links->url_language( 'http://other.org/en/' ) );
		$this->assertSame( 'http://example.org/', $links->home_url( 'pl' ) );
		$this->assertSame( 'http://example.org/de/', $links->home_url( 'de' ) );
	}

	public function test_default_language_prefix_redirects_to_unprefixed() {
		$id = $this->post_in( 'pl', array( 'post_name' => 'usuniecie-konta', 'post_type' => 'page' ) );
		$redirect = null;
		add_filter(
			'wp_redirect',
			function ( $location, $status ) use ( &$redirect ) {
				$redirect = array( $location, $status );
				return false;
			},
			10,
			2
		);
		$this->visit( '/pl/usuniecie-konta/' );
		$this->assertSame( $id, get_queried_object_id() );
		do_action( 'template_redirect' );
		$this->assertSame( array( 'http://example.org/usuniecie-konta/', 301 ), $redirect );
	}

	public function test_wrong_language_prefix_redirects_to_post_language() {
		$this->post_in( 'pl', array( 'post_name' => 'tylko-po-polsku' ) );
		$redirect = null;
		add_filter(
			'wp_redirect',
			function ( $location ) use ( &$redirect ) {
				$redirect = $location;
				return false;
			}
		);
		$this->visit( '/en/tylko-po-polsku/' );
		do_action( 'template_redirect' );
		$this->assertSame( 'http://example.org/tylko-po-polsku/', $redirect );
	}

	public function test_correct_language_does_not_redirect() {
		$this->post_in( 'en', array( 'post_name' => 'english-only' ) );
		$redirect = null;
		add_filter(
			'wp_redirect',
			function ( $location ) use ( &$redirect ) {
				$redirect = $location;
				return false;
			}
		);
		$this->visit( '/en/english-only/' );
		do_action( 'template_redirect' );
		$this->assertNull( $redirect );
	}

	public function test_static_front_page_per_language() {
		$front_pl = $this->post_in( 'pl', array( 'post_type' => 'page', 'post_name' => 'strona-glowna' ) );
		$front_en = $this->post_in( 'en', array( 'post_type' => 'page', 'post_name' => 'home' ) );
		$this->plugin->posts()->link( $front_pl, $front_en );
		update_option( 'show_on_front', 'page' );
		update_option( 'page_on_front', $front_pl );

		$this->assertSame( 'http://example.org/', get_permalink( $front_pl ) );
		$this->assertSame( 'http://example.org/en/', get_permalink( $front_en ) );

		$this->visit( '/en/' );
		$this->assertQueryTrue( 'is_front_page', 'is_page', 'is_singular' );
		$this->assertSame( $front_en, get_queried_object_id() );

		$this->visit( '/' );
		$this->assertSame( $front_pl, get_queried_object_id() );

		$this->visit( '/de/' );
		$this->assertSame( $front_pl, get_queried_object_id(), 'No German translation: falls back to the default front page.' );
	}

	public function test_rest_request_context_is_not_prefixed() {
		$this->plugin->router()->set_context( 'rest' );
		$this->plugin->router()->set_current( 'en' );
		$this->assertSame( 'http://example.org/', home_url( '/' ) );
		$en = $this->post_in( 'en', array( 'post_name' => 'hi' ) );
		$this->assertSame( 'http://example.org/en/hi/', get_permalink( $en ) );
	}
}
