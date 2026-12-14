<?php
/**
 * Strings, menus, block visibility and template parts.
 *
 * @package MG_Multilang
 */

class StringsMenusBlocksTest extends MG_Multilang_TestCase {

	public function test_register_and_translate_string() {
		mg_multilang_register_string( 'cta', 'Pobierz aplikację', 'hbgo' );
		$this->assertTrue( $this->plugin->strings()->save_translation( 'hbgo', 'cta', 'en', 'Get the app' ) );
		$this->visit( '/en/' );
		$this->assertSame( 'Get the app', mg_multilang__( 'cta', 'hbgo' ) );
		$this->assertSame( 'Get the app', mlang__( 'cta', 'hbgo' ) );
		$this->visit( '/de/' );
		$this->assertSame( 'Pobierz aplikację', mg_multilang__( 'cta', 'hbgo' ), 'Falls back to the source.' );
		$this->visit( '/' );
		$this->assertSame( 'Pobierz aplikację', mg_multilang__( 'cta', 'hbgo' ) );
		$this->assertSame( 'unknown-key', mg_multilang__( 'unknown-key', 'hbgo' ) );
	}

	public function test_strings_are_stored_as_plain_rows() {
		mg_multilang_register_string( 'k', 'v', 'ctx' );
		$this->plugin->strings()->save_translation( 'ctx', 'k', 'de', 'w' );
		global $wpdb;
		$value = $wpdb->get_var( "SELECT value FROM {$wpdb->prefix}mlang_strings WHERE context = 'ctx' AND name = 'k' AND lang = 'de'" );
		$this->assertSame( 'w', $value );
	}

	public function test_unknown_string_or_language_is_rejected() {
		$this->assertWPError( $this->plugin->strings()->save_translation( 'ctx', 'nope', 'en', 'x' ) );
		mg_multilang_register_string( 'k2', 'v', 'ctx' );
		$this->assertWPError( $this->plugin->strings()->save_translation( 'ctx', 'k2', 'xx', 'x' ) );
	}

	public function test_translation_is_kses_filtered_and_mlang_e_escapes() {
		mg_multilang_register_string( 'k3', 'v', 'ctx' );
		$this->plugin->strings()->save_translation( 'ctx', 'k3', 'en', '<script>alert(1)</script><strong>ok</strong>' );
		$this->visit( '/en/' );
		$this->assertSame( '<strong>ok</strong>', mg_multilang__( 'k3', 'ctx' ) );
		ob_start();
		mlang_e( 'k3', 'ctx' );
		$this->assertSame( '&lt;strong&gt;ok&lt;/strong&gt;', ob_get_clean() );
	}

	public function test_site_title_per_language() {
		update_option( 'blogname', 'HomeBudget' );
		$this->plugin->strings()->register_core_strings();
		$this->plugin->strings()->save_translation( 'WordPress', 'blogname', 'en', 'HomeBudget EN' );
		$this->visit( '/en/' );
		$this->assertSame( 'HomeBudget EN', get_bloginfo( 'name' ) );
		$this->visit( '/' );
		$this->assertSame( 'HomeBudget', get_bloginfo( 'name' ) );
	}

	public function test_gettext_override_for_configured_text_domain() {
		$this->plugin->settings()->update( array( 'text_domains' => array( 'hbgo' ) ) );
		$this->plugin->strings()->hook_text_domains();
		mg_multilang_register_string( 'Download', 'Download', 'hbgo' );
		$this->plugin->strings()->save_translation( 'hbgo', 'Download', 'de', 'Herunterladen' );
		$this->visit( '/de/' );
		$this->assertSame( 'Herunterladen', __( 'Download', 'hbgo' ) );
		$this->assertSame( 'Download', __( 'Download', 'other-domain' ) );
	}

	public function test_menu_location_per_language() {
		register_nav_menus( array( 'primary' => 'Primary' ) );
		$this->plugin->get( 'menus' )->register_locations();
		$locations = get_registered_nav_menus();
		$this->assertArrayHasKey( 'primary___en', $locations );
		$this->assertArrayHasKey( 'primary___de', $locations );
		$this->assertArrayNotHasKey( 'primary___pl', $locations );

		$pl_menu = wp_create_nav_menu( 'Menu PL' );
		$en_menu = wp_create_nav_menu( 'Menu EN' );
		set_theme_mod( 'nav_menu_locations', array( 'primary' => $pl_menu, 'primary___en' => $en_menu ) );
		$this->visit( '/en/' );
		$this->assertSame( $en_menu, get_nav_menu_locations()['primary'] );
		$this->visit( '/de/' );
		$this->assertSame( $pl_menu, get_nav_menu_locations()['primary'], 'No German menu: the default menu stays.' );
	}

	public function test_switcher_menu_item_expands() {
		$menu = wp_create_nav_menu( 'Lang' );
		wp_update_nav_menu_item(
			$menu,
			0,
			array(
				'menu-item-title'   => 'Languages',
				'menu-item-url'     => '#mg-multilang-switcher',
				'menu-item-status'  => 'publish',
				'menu-item-type'    => 'custom',
				'menu-item-classes' => 'mg-hide-current',
			)
		);
		$this->visit( '/en/' );
		$html = wp_nav_menu( array( 'menu' => $menu, 'echo' => false ) );
		$this->assertStringContainsString( 'href="http://example.org/"', $html );
		$this->assertStringContainsString( 'href="http://example.org/de/"', $html );
		$this->assertStringContainsString( 'hreflang="de"', $html );
		$this->assertStringContainsString( 'data-mg-lang="pl"', $html );
		$this->assertStringNotContainsString( 'data-mg-lang="en"', $html );
		$this->assertStringNotContainsString( '#mg-multilang-switcher', $html );
	}

	public function test_block_language_visibility() {
		$markup = '<!-- wp:paragraph {"mgMultilangLang":"en"} --><p>Only EN</p><!-- /wp:paragraph --><!-- wp:paragraph --><p>Everyone</p><!-- /wp:paragraph -->';
		$this->visit( '/en/' );
		$html = do_blocks( $markup );
		$this->assertStringContainsString( 'Only EN', $html );
		$this->visit( '/de/' );
		$html = do_blocks( $markup );
		$this->assertStringNotContainsString( 'Only EN', $html );
		$this->assertStringContainsString( 'Everyone', $html );
	}

	public function test_language_attribute_is_declared_for_dynamic_blocks() {
		$type = WP_Block_Type_Registry::get_instance()->get_registered( 'core/latest-posts' );
		$this->assertArrayHasKey( 'mgMultilangLang', $type->attributes );
	}

	public function test_template_part_swapped_per_language() {
		$theme = get_stylesheet();
		self::factory()->post->create(
			array(
				'post_type'    => 'wp_template_part',
				'post_name'    => 'header-en',
				'post_title'   => 'Header EN',
				'post_status'  => 'publish',
				'post_content' => '<p>EN header</p>',
				'tax_input'    => array( 'wp_theme' => array( $theme ) ),
			)
		);
		wp_set_object_terms( (int) get_page_by_path( 'header-en', OBJECT, 'wp_template_part' )->ID, $theme, 'wp_theme' );
		$block = array(
			'blockName' => 'core/template-part',
			'attrs'     => array( 'slug' => 'header', 'theme' => $theme ),
		);
		$this->visit( '/en/' );
		$this->assertSame( 'header-en', $this->plugin->get( 'blocks' )->swap_template_part( $block )['attrs']['slug'] );
		$this->visit( '/de/' );
		$this->assertSame( 'header', $this->plugin->get( 'blocks' )->swap_template_part( $block )['attrs']['slug'] );
	}

	public function test_theme_api() {
		$pl = $this->post_in( 'pl', array( 'post_type' => 'page', 'post_name' => 'usuniecie-konta' ) );
		$en = $this->post_in( 'en', array( 'post_type' => 'page', 'post_name' => 'delete-account' ) );
		$this->plugin->posts()->link( $pl, $en );
		$this->visit( '/en/' );
		$this->assertSame( 'en', mg_multilang_current_language() );
		$this->assertSame( 'en_GB', mg_multilang_current_language( 'locale' ) );
		$this->assertSame( 'English', mg_multilang_current_language( 'name' ) );
		$this->assertSame( 'pl', mg_multilang_default_language() );
		$this->assertFalse( mg_multilang_is_default_language() );
		$this->assertSame( array( 'pl', 'en', 'de' ), array_keys( mg_multilang_languages() ) );
		$this->assertSame( $en, mg_multilang_get_translation( $pl ) );
		$this->assertSame( 'http://example.org/en/delete-account/', mg_multilang_translated_permalink( $pl ) );
		$this->assertSame( 'http://example.org/usuniecie-konta/', mg_multilang_translated_permalink( $pl, 'de' ), 'No German translation: the post itself.' );
		$this->assertSame( 'http://example.org/de/', mg_multilang_home_url( 'de' ) );
		$this->assertSame( 'pl', mg_multilang_get_post_language( $pl ) );
		$this->assertSame( array( 'pl' => $pl, 'en' => $en ), mg_multilang_get_translations( $en ) );
	}
}
