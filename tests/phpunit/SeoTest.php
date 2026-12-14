<?php
/**
 * hreflang, x-default, canonical, og:locale and sitemaps.
 *
 * @package MG_Multilang
 */

class SeoTest extends MG_Multilang_TestCase {

	private function head() {
		ob_start();
		$this->plugin->get( 'seo' )->print_head();
		return ob_get_clean();
	}

	public function test_hreflang_with_x_default_on_singular() {
		$pl = $this->post_in( 'pl', array( 'post_type' => 'page', 'post_name' => 'polityka-prywatnosci' ) );
		$en = $this->post_in( 'en', array( 'post_type' => 'page', 'post_name' => 'privacy-policy' ) );
		$this->plugin->posts()->link( $pl, $en );
		$this->visit( '/en/privacy-policy/' );
		$head = $this->head();
		$this->assertStringContainsString( '<link rel="alternate" hreflang="pl" href="http://example.org/polityka-prywatnosci/" />', $head );
		$this->assertStringContainsString( '<link rel="alternate" hreflang="en" href="http://example.org/en/privacy-policy/" />', $head );
		$this->assertStringContainsString( '<link rel="alternate" hreflang="x-default" href="http://example.org/polityka-prywatnosci/" />', $head );
		$this->assertStringNotContainsString( 'hreflang="de"', $head );
		$this->assertStringContainsString( '<meta property="og:locale" content="en_GB" />', $head );
		$this->assertStringContainsString( '<meta property="og:locale:alternate" content="pl_PL" />', $head );
	}

	public function test_no_hreflang_for_untranslated_or_unpublished() {
		$pl = $this->post_in( 'pl', array( 'post_name' => 'sam' ) );
		$this->visit( '/sam/' );
		$this->assertStringNotContainsString( 'hreflang', $this->head() );

		$de = $this->post_in( 'de', array( 'post_status' => 'draft' ) );
		$this->plugin->posts()->link( $pl, $de );
		$this->visit( '/sam/' );
		$this->assertStringNotContainsString( 'hreflang', $this->head(), 'Draft translations are not announced.' );

		$fut = $this->post_in( 'en', array( 'post_status' => 'future', 'post_date' => gmdate( 'Y-m-d H:i:s', time() + 3600 ) ) );
		$this->plugin->posts()->link( $pl, $fut );
		$this->visit( '/sam/' );
		$this->assertStringNotContainsString( 'hreflang', $this->head(), 'Scheduled translations are not announced.' );
		wp_publish_post( $fut );
		$this->visit( '/sam/' );
		$this->assertStringContainsString( 'hreflang="en"', $this->head(), 'Once published, the translation appears.' );
	}

	public function test_language_homes_have_hreflang_and_canonical() {
		$this->visit( '/de/' );
		$head = $this->head();
		$this->assertStringContainsString( 'hreflang="pl" href="http://example.org/"', $head );
		$this->assertStringContainsString( 'hreflang="de" href="http://example.org/de/"', $head );
		$this->assertStringContainsString( 'hreflang="x-default" href="http://example.org/"', $head );
		$this->assertStringContainsString( '<link rel="canonical" href="http://example.org/de/" />', $head );
	}

	public function test_html_lang_follows_language() {
		$this->visit( '/de/' );
		$this->assertSame( 'de-DE', get_bloginfo( 'language' ) );
	}

	public function test_rtl_language_sets_direction() {
		$this->plugin->languages()->add( array( 'code' => 'ar', 'locale' => 'ar', 'name' => 'العربية', 'rtl' => true ) );
		$this->visit( '/ar/' );
		$this->plugin->router()->apply_text_direction();
		$this->assertTrue( is_rtl() );
		$GLOBALS['wp_locale']->text_direction = 'ltr';
	}

	public function test_sitemap_lists_posts_of_its_language_only() {
		$pl = $this->post_in( 'pl', array( 'post_name' => 'pl-post' ) );
		$en = $this->post_in( 'en', array( 'post_name' => 'en-post' ) );
		$this->post_in( 'en', array( 'post_name' => 'en-draft', 'post_status' => 'draft' ) );

		$this->visit( '/wp-sitemap-posts-post-1.xml' );
		$provider = wp_sitemaps_get_server()->registry->get_provider( 'posts' );
		$urls     = wp_list_pluck( $provider->get_url_list( 1, 'post' ), 'loc' );
		$this->assertSame( array( 'http://example.org/pl-post/' ), $urls );

		$this->visit( '/en/wp-sitemap-posts-post-1.xml' );
		$urls = wp_list_pluck( $provider->get_url_list( 1, 'post' ), 'loc' );
		$this->assertSame( array( 'http://example.org/en/en-post/' ), $urls );
		$this->assertSame( 'http://example.org/en/wp-sitemap.xml', get_sitemap_url( 'index' ) );
		unset( $pl, $en );
	}

	public function test_robots_txt_lists_every_language_index() {
		update_option( 'blog_public', '1' );
		$this->visit( '/robots.txt' );
		$robots = apply_filters( 'robots_txt', '', true );
		$this->assertStringContainsString( 'Sitemap: http://example.org/en/wp-sitemap.xml', $robots );
		$this->assertStringContainsString( 'Sitemap: http://example.org/de/wp-sitemap.xml', $robots );
	}

	public function test_users_sitemap_only_in_default_language() {
		$this->visit( '/en/wp-sitemap.xml' );
		$this->assertFalse( $this->plugin->get( 'sitemaps' )->filter_provider( new stdClass(), 'users' ) );
		$this->visit( '/wp-sitemap.xml' );
		$this->assertInstanceOf( 'stdClass', $this->plugin->get( 'sitemaps' )->filter_provider( new stdClass(), 'users' ) );
	}
}
