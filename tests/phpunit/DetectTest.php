<?php
/**
 * Accept-Language parsing and first-visit detection.
 *
 * @package MG_Multilang
 */

use MG\Multilang\Accept_Language;

class DetectTest extends MG_Multilang_TestCase {

	/**
	 * Captured redirect.
	 *
	 * @var array|null
	 */
	private $redirect;

	public function set_up() {
		parent::set_up();
		$this->plugin->settings()->update( array( 'detect' => 'server' ) );
		$this->redirect = null;
		add_filter(
			'wp_redirect',
			function ( $location, $status ) {
				$this->redirect = array( $location, $status );
				return false;
			},
			10,
			2
		);
		$this->plugin->get( 'detect' )->sent_headers = array();
		$this->plugin->get( 'detect' )->sent_cookies = array();
	}

	public function test_parse_orders_by_q() {
		$tags = Accept_Language::parse( 'de-DE,de;q=0.9,en-US;q=0.8,en;q=0.7,*;q=0.5' );
		$this->assertSame( array( 'de-de', 'de', 'en-us', 'en', '*' ), wp_list_pluck( $tags, 'tag' ) );
		$tags = Accept_Language::parse( 'en;q=0.5, pl' );
		$this->assertSame( array( 'pl', 'en' ), wp_list_pluck( $tags, 'tag' ) );
	}

	/**
	 * @dataProvider garbage
	 */
	public function test_parse_rejects_garbage( $header ) {
		$this->assertSame( array(), Accept_Language::parse( $header ) );
	}

	public function garbage() {
		return array(
			'too long'   => array( str_repeat( 'a', 300 ) ),
			'array'      => array( array( 'en' ) ),
			'script'     => array( '<script>' ),
			'q zero'     => array( 'de;q=0' ),
			'bad q'      => array( 'de;q=2' ),
			'long tag'   => array( 'abcdefghij' ),
			'empty'      => array( '' ),
		);
	}

	public function test_parse_caps_tag_count() {
		$header = implode( ',', array_fill( 0, 30, 'xx' ) ) . ',de';
		$this->assertCount( 10, Accept_Language::parse( $header ) );
		$this->assertNull( Accept_Language::match( $header, $this->plugin->languages()->all() ) );
	}

	public function test_match_with_region_fallback() {
		$languages = $this->plugin->languages()->all();
		$this->assertSame( 'de', Accept_Language::match( 'de-AT', $languages ) );
		$this->assertSame( 'en', Accept_Language::match( 'fr-FR,en-US;q=0.8', $languages ) );
		$this->assertSame( 'pl', Accept_Language::match( 'pl-PL,pl;q=0.9', $languages ) );
		$this->assertNull( Accept_Language::match( 'fr', $languages ) );
		$this->assertNull( Accept_Language::match( '*', $languages ) );
	}

	private function root_visit( $accept, $ua = 'Mozilla/5.0 (Macintosh) Chrome/130' ) {
		$_SERVER['HTTP_ACCEPT_LANGUAGE'] = $accept;
		$_SERVER['HTTP_USER_AGENT']      = $ua;
		$_SERVER['REQUEST_METHOD']       = 'GET';
		$this->visit( '/' );
		$this->plugin->get( 'detect' )->maybe_redirect();
	}

	public function test_first_visit_redirects_302_with_cookie_and_headers() {
		$this->root_visit( 'de-DE,de;q=0.9' );
		$this->assertSame( array( 'http://example.org/de/', 302 ), $this->redirect );
		$detect = $this->plugin->get( 'detect' );
		$this->assertSame( array( 'mlang' => 'de' ), $detect->sent_cookies );
		$this->assertContains( 'Cache-Control: private, no-store, max-age=0', $detect->sent_headers );
		$this->assertContains( 'Vary: Accept-Language, Cookie', $detect->sent_headers );
	}

	public function test_default_language_does_not_redirect() {
		$this->root_visit( 'pl' );
		$this->assertNull( $this->redirect );
		$this->assertSame( array( 'mlang' => 'pl' ), $this->plugin->get( 'detect' )->sent_cookies );
	}

	public function test_cookie_wins_over_header() {
		$_COOKIE['mlang'] = 'pl';
		$this->root_visit( 'de' );
		$this->assertNull( $this->redirect );
		$_COOKIE['mlang'] = 'en';
		$this->root_visit( 'de' );
		$this->assertSame( 'http://example.org/en/', $this->redirect[0] );
		$this->assertSame( array(), $this->plugin->get( 'detect' )->sent_cookies, 'A valid cookie is not rewritten.' );
	}

	public function test_invalid_cookie_is_ignored() {
		$_COOKIE['mlang'] = '../evil';
		$this->root_visit( 'de' );
		$this->assertSame( 'http://example.org/de/', $this->redirect[0] );
		$_COOKIE['mlang'] = 'fr';
		$this->redirect   = null;
		$this->root_visit( 'en' );
		$this->assertSame( 'http://example.org/en/', $this->redirect[0] );
	}

	public function test_bots_are_never_redirected() {
		$this->root_visit( 'de', 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)' );
		$this->assertNull( $this->redirect );
		$this->root_visit( 'de', '' );
		$this->assertNull( $this->redirect );
	}

	public function test_same_site_referer_is_not_redirected() {
		$_SERVER['HTTP_REFERER'] = 'http://example.org/en/some-page/';
		$this->root_visit( 'de' );
		$this->assertNull( $this->redirect );
	}

	public function test_deep_links_and_query_strings_are_never_redirected() {
		$_SERVER['HTTP_ACCEPT_LANGUAGE'] = 'de';
		$_SERVER['HTTP_USER_AGENT']      = 'Mozilla/5.0';
		$this->post_in( 'en', array( 'post_name' => 'x' ) );
		$this->visit( '/en/x/' );
		$this->plugin->get( 'detect' )->maybe_redirect();
		$this->assertNull( $this->redirect );
		$this->visit( '/?utm_source=x' );
		$this->plugin->get( 'detect' )->maybe_redirect();
		$this->assertNull( $this->redirect );
		$this->visit( '/activate?mode=verifyEmail&oobCode=abc' );
		$this->plugin->get( 'detect' )->maybe_redirect();
		$this->assertNull( $this->redirect );
	}

	public function test_post_is_never_redirected() {
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_SERVER['HTTP_ACCEPT_LANGUAGE'] = 'de';
		$_SERVER['HTTP_USER_AGENT']      = 'Mozilla/5.0';
		$this->go_to( 'http://example.org/' );
		$this->plugin->get( 'detect' )->maybe_redirect();
		$this->assertNull( $this->redirect );
		$_SERVER['REQUEST_METHOD'] = 'GET';
	}

	public function test_off_mode_does_nothing() {
		$this->plugin->settings()->update( array( 'detect' => 'off' ) );
		$this->root_visit( 'de' );
		$this->assertNull( $this->redirect );
		$this->assertSame( array(), $this->plugin->get( 'detect' )->sent_headers );
	}

	public function test_js_mode_prints_escaped_config_on_root_only() {
		$this->plugin->settings()->update( array( 'detect' => 'js' ) );
		$this->visit( '/' );
		$this->plugin->get( 'detect' )->maybe_redirect();
		$this->assertNull( $this->redirect, 'JS mode never redirects on the server.' );
		ob_start();
		$this->plugin->get( 'detect' )->print_js_detection();
		$html = ob_get_clean();
		$this->assertStringContainsString( 'mgMultilangDetect', $html );
		$this->assertStringContainsString( 'http://example.org/de/', $html );
		$this->assertStringNotContainsString( '</script><', substr( $html, 0, strrpos( $html, '</script>' ) ) );

		$this->post_in( 'pl', array( 'post_name' => 'y' ) );
		$this->visit( '/y/' );
		ob_start();
		$this->plugin->get( 'detect' )->print_js_detection();
		$this->assertSame( '', ob_get_clean() );
	}
}
