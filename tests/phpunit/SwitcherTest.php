<?php
/**
 * Language switcher, block and widget: context, fallbacks and escaping.
 *
 * @package MG_Multilang
 */

class SwitcherTest extends MG_Multilang_TestCase {

	private function linked_pages() {
		$pl = $this->post_in( 'pl', array( 'post_type' => 'page', 'post_name' => 'o-nas' ) );
		$en = $this->post_in( 'en', array( 'post_type' => 'page', 'post_name' => 'about' ) );
		$this->plugin->posts()->link( $pl, $en );
		return array( $pl, $en );
	}

	public function test_switcher_keeps_page_context_and_falls_back_to_language_home() {
		$this->linked_pages();
		$this->visit( '/o-nas/' );
		$items = mg_multilang_switcher_items();
		$by    = array_column( $items, null, 'code' );
		$this->assertSame( 'http://example.org/o-nas/', $by['pl']['url'] );
		$this->assertTrue( $by['pl']['current'] );
		$this->assertSame( 'http://example.org/en/about/', $by['en']['url'] );
		$this->assertTrue( $by['en']['translated'] );
		$this->assertSame( 'http://example.org/de/', $by['de']['url'] );
		$this->assertFalse( $by['de']['translated'] );
	}

	public function test_hide_options() {
		$this->linked_pages();
		$this->visit( '/en/about/' );
		$codes = wp_list_pluck( mg_multilang_switcher_items( array( 'hide_current' => true, 'hide_untranslated' => true ) ), 'code' );
		$this->assertSame( array( 'pl' ), $codes );
	}

	public function test_drafts_and_private_translations_are_not_linked() {
		list( $pl ) = $this->linked_pages();
		$de = $this->post_in( 'de', array( 'post_type' => 'page', 'post_status' => 'draft', 'post_name' => 'ueber' ) );
		$this->plugin->posts()->link( $pl, $de );
		$this->visit( '/o-nas/' );
		$by = array_column( mg_multilang_switcher_items(), null, 'code' );
		$this->assertSame( 'http://example.org/de/', $by['de']['url'] );
		$this->assertFalse( $by['de']['translated'] );
		wp_update_post( array( 'ID' => $de, 'post_status' => 'private' ) );
		$this->visit( '/o-nas/' );
		$by = array_column( mg_multilang_switcher_items(), null, 'code' );
		$this->assertFalse( $by['de']['translated'] );
	}

	public function test_trashed_translation_is_skipped() {
		list( $pl, $en ) = $this->linked_pages();
		wp_trash_post( $en );
		$this->visit( '/o-nas/' );
		$by = array_column( mg_multilang_switcher_items(), null, 'code' );
		$this->assertSame( 'http://example.org/en/', $by['en']['url'] );
		unset( $pl );
	}

	public function test_html_is_escaped_and_links_carry_lang() {
		$this->linked_pages();
		$this->visit( '/o-nas/' );
		$html = mg_multilang_switcher();
		$this->assertStringContainsString( 'hreflang="en"', $html );
		$this->assertStringContainsString( 'lang="en"', $html );
		$this->assertStringContainsString( 'data-mg-lang="en"', $html );
		$this->assertStringContainsString( 'aria-current="true"', $html );
		$dropdown = mg_multilang_switcher( array( 'display' => 'dropdown', 'show' => 'flag_code' ) );
		$this->assertStringContainsString( '<details>', $dropdown );
		$this->assertStringContainsString( '🇬🇧', $dropdown );
	}

	public function test_language_name_is_escaped() {
		$all                = array_values( $this->plugin->languages()->all( true ) );
		$all[1]['name']     = 'Eng"lish & <b>x</b>';
		$this->plugin->languages()->save( $all, 'pl' );
		$this->visit( '/' );
		$html = mg_multilang_switcher();
		$this->assertStringNotContainsString( '<b>', $html );
		$this->assertStringContainsString( 'Eng&quot;lish &amp; x', $html );
	}

	public function test_request_uri_never_reaches_output() {
		$this->visit( '/?s=' . rawurlencode( '[audio src=x]"><script>alert(1)</script>' ) );
		$html = mg_multilang_switcher();
		$this->assertStringNotContainsString( '<script>', $html );
		$this->assertStringNotContainsString( '[audio', $html, 'Brackets are encoded, so no shortcode can expand.' );
		$this->assertSame( $html, do_shortcode( $html ) );

		$_SERVER['REQUEST_URI'] = '/[audio src=x]/"><img src=x onerror=alert(1)>';
		$this->plugin->router()->detect_language();
		$this->assertStringNotContainsString( 'onerror', mg_multilang_switcher() );
	}

	public function test_block_attributes_are_allowlisted() {
		$this->visit( '/' );
		$html = do_blocks( '<!-- wp:mg-multilang/language-switcher {"display":"\\"><script>x</script>","show":"<img>","hideCurrent":"yes"} /-->' );
		$this->assertStringContainsString( 'mg-multilang-switcher--list', $html );
		$this->assertStringNotContainsString( '<script>', $html );
		$this->assertStringNotContainsString( '<img', $html );
		$args = \MG\Multilang\Switcher::sanitize_args( array( 'display' => 'evil', 'show' => 'evil' ) );
		$this->assertSame( 'list', $args['display'] );
		$this->assertSame( 'name', $args['show'] );
	}

	public function test_block_is_registered() {
		$this->assertTrue( WP_Block_Type_Registry::get_instance()->is_registered( 'mg-multilang/language-switcher' ) );
	}

	public function test_widget_output() {
		$this->visit( '/' );
		ob_start();
		the_widget( 'MG\\Multilang\\Switcher_Widget', array( 'title' => '<b>Języki</b>', 'show' => 'code' ) );
		$html = ob_get_clean();
		$this->assertStringContainsString( '&lt;b&gt;Języki&lt;/b&gt;', $html );
		$this->assertStringContainsString( '>EN<', $html );
	}

	public function test_term_archive_switches_to_term_translation() {
		$pl = self::factory()->category->create( array( 'slug' => 'aktualnosci' ) );
		$en = $this->plugin->terms()->with_pending_language(
			'en',
			function () {
				return self::factory()->category->create( array( 'slug' => 'news' ) );
			}
		);
		$this->plugin->terms()->link( $pl, $en );
		$this->post_in( 'pl', array( 'post_category' => array( $pl ) ) );
		$this->visit( '/category/aktualnosci/' );
		$by = array_column( mg_multilang_switcher_items(), null, 'code' );
		$this->assertSame( 'http://example.org/en/category/news/', $by['en']['url'] );
	}
}
