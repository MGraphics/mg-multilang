<?php
/**
 * Duplicate and synchronization.
 *
 * @package MG_Multilang
 */

class SyncTest extends MG_Multilang_TestCase {

	public function set_up() {
		parent::set_up();
		$this->plugin->router()->set_context( 'admin' );
	}

	public function test_duplicate_creates_linked_draft_with_translated_terms_and_meta() {
		$this->login_as( 'editor' );
		$cat_pl = $this->plugin->terms()->with_pending_language( 'pl', function () { return self::factory()->category->create( array( 'name' => 'Aktualności' ) ); } );
		$cat_en = $this->plugin->terms()->with_pending_language( 'en', function () { return self::factory()->category->create( array( 'name' => 'News' ) ); } );
		$this->plugin->terms()->link( $cat_pl, $cat_en );
		$source = $this->post_in( 'pl', array( 'post_title' => 'Cześć', 'post_content' => '<!-- wp:paragraph --><p>Treść</p><!-- /wp:paragraph -->', 'post_category' => array( $cat_pl ) ) );
		add_post_meta( $source, 'price', '10' );
		add_post_meta( $source, 'layout', array( 'cols' => 2 ) );
		add_post_meta( $source, '_yoast_wpseo_title', 'SEO PL' );
		add_post_meta( $source, '_edit_lock', '1:1' );

		$new = $this->plugin->sync()->duplicate( $source, 'en', array( 'copy_content' => true ) );
		$this->assertIsInt( $new );
		$this->assertSame( 'draft', get_post_status( $new ) );
		$this->assertSame( 'en', $this->plugin->posts()->get_language( $new ) );
		$this->assertSame( $new, $this->plugin->posts()->get_translation( $source, 'en' ) );
		$this->assertStringContainsString( '<!-- wp:paragraph -->', get_post( $new )->post_content );
		$this->assertSame( array( $cat_en ), wp_get_post_categories( $new ) );
		$this->assertSame( '10', get_post_meta( $new, 'price', true ) );
		$this->assertSame( array( 'cols' => 2 ), get_post_meta( $new, 'layout', true ) );
		$this->assertSame( '', get_post_meta( $new, '_yoast_wpseo_title', true ), 'SEO fields are per language' );
		$this->assertSame( '', get_post_meta( $new, '_edit_lock', true ) );

		$again = $this->plugin->sync()->duplicate( $source, 'en' );
		$this->assertWPError( $again );
	}

	public function test_serialized_string_meta_is_copied_as_a_string_not_an_object() {
		$this->login_as( 'editor' );
		$source  = $this->post_in( 'pl' );
		$payload = 'O:8:"stdClass":1:{s:1:"a";s:1:"b";}';
		// A contributor-stored string that looks serialized: core stores it serialized again.
		add_post_meta( $source, 'note', $payload );
		$new = $this->plugin->sync()->duplicate( $source, 'de' );
		$this->assertSame( $payload, get_post_meta( $new, 'note', true ) );
		$this->assertIsString( get_post_meta( $new, 'note', true ) );
	}

	public function test_sync_on_save_copies_selected_fields_only_to_editable_targets() {
		$this->plugin->settings()->update( array( 'sync' => array( 'custom_fields', 'taxonomies', 'menu_order' ) ) );
		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$me    = $this->login_as( 'author' );
		$mine  = $this->post_in( 'pl', array( 'post_author' => $me ) );
		$mine_en = $this->post_in( 'en', array( 'post_author' => $me ) );
		$theirs  = $this->post_in( 'de', array( 'post_author' => $admin ) );
		$this->plugin->posts()->link( $mine, $mine_en );
		$this->plugin->posts()->link( $mine, $theirs );

		update_post_meta( $mine, 'price', '20' );
		wp_update_post( array( 'ID' => $mine, 'menu_order' => 5 ) );

		$this->assertSame( '20', get_post_meta( $mine_en, 'price', true ) );
		$this->assertSame( 5, get_post( $mine_en )->menu_order );
		$this->assertSame( '', get_post_meta( $theirs, 'price', true ), 'the author cannot edit the admin post' );
		$this->assertSame( 0, get_post( $theirs )->menu_order );
	}

	public function test_content_sync_needs_the_flag_on_both_posts() {
		$this->login_as( 'editor' );
		$a = $this->post_in( 'pl', array( 'post_content' => 'A' ) );
		$b = $this->post_in( 'en', array( 'post_content' => 'B' ) );
		$c = $this->post_in( 'de', array( 'post_content' => 'C' ) );
		$this->plugin->posts()->link( $a, $b );
		$this->plugin->posts()->link( $a, $c );
		update_post_meta( $a, '_mg_multilang_sync_content', '1' );
		update_post_meta( $b, '_mg_multilang_sync_content', '1' );
		wp_update_post( array( 'ID' => $a, 'post_content' => 'SAME' ) );
		$this->assertSame( 'SAME', get_post( $b )->post_content );
		$this->assertSame( 'C', get_post( $c )->post_content );
	}

	public function test_sticky_sync_needs_edit_others_posts() {
		$this->plugin->settings()->update( array( 'sync' => array( 'sticky' ) ) );
		$me = $this->login_as( 'author' );
		$a  = $this->post_in( 'pl', array( 'post_author' => $me ) );
		$b  = $this->post_in( 'en', array( 'post_author' => $me ) );
		$this->plugin->posts()->link( $a, $b );
		stick_post( $a );
		wp_update_post( array( 'ID' => $a, 'post_title' => 'x' ) );
		$this->assertFalse( is_sticky( $b ) );
	}

	public function test_translated_parent_is_used() {
		$this->login_as( 'editor' );
		$parent    = $this->post_in( 'pl', array( 'post_type' => 'page' ) );
		$parent_en = $this->post_in( 'en', array( 'post_type' => 'page' ) );
		$this->plugin->posts()->link( $parent, $parent_en );
		$child = $this->post_in( 'pl', array( 'post_type' => 'page', 'post_parent' => $parent ) );
		$new   = $this->plugin->sync()->duplicate( $child, 'en' );
		$this->assertSame( $parent_en, get_post( $new )->post_parent );
	}
}
