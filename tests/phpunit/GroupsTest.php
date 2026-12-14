<?php
/**
 * Translation groups: invariants of the groups table.
 *
 * @package MG_Multilang
 */

class GroupsTest extends MG_Multilang_TestCase {

	public function test_new_post_gets_default_language() {
		$id = self::factory()->post->create();
		$this->assertSame( 'pl', $this->plugin->posts()->get_language( $id ) );
		$this->assertSame( array( 'pl' => $id ), $this->plugin->posts()->get_translations( $id ) );
	}

	public function test_pending_language() {
		$id = $this->post_in( 'en' );
		$this->assertSame( 'en', $this->plugin->posts()->get_language( $id ) );
		$this->assertTrue( has_term( 'en', 'mlang_language', $id ) );
	}

	public function test_link_and_unlink() {
		$pl = $this->post_in( 'pl' );
		$en = $this->post_in( 'en' );
		$de = $this->post_in( 'de' );
		$this->assertTrue( $this->plugin->posts()->link( $pl, $en ) );
		$this->assertTrue( $this->plugin->posts()->link( $pl, $de ) );
		$expected = array( 'pl' => $pl, 'en' => $en, 'de' => $de );
		$this->assertSame( $expected, $this->plugin->posts()->get_translations( $pl ) );
		$this->assertSame( $expected, $this->plugin->posts()->get_translations( $de ) );

		$this->assertTrue( $this->plugin->posts()->unlink( $pl ) );
		$this->assertSame( array( 'pl' => $pl ), $this->plugin->posts()->get_translations( $pl ) );
		$this->assertSame( array( 'en' => $en, 'de' => $de ), $this->plugin->posts()->get_translations( $en ) );

		// The founder left; relinking it must not collide with the remaining group.
		$this->assertTrue( $this->plugin->posts()->unlink( $en ) );
		$this->assertSame( array( 'de' => $de ), $this->plugin->posts()->get_translations( $de ) );
		$this->assertTrue( $this->plugin->posts()->link( $pl, $en ) );
		$this->assertSame( array( 'pl' => $pl, 'en' => $en ), $this->plugin->posts()->get_translations( $en ) );
		$this->assertSame( array( 'de' => $de ), $this->plugin->posts()->get_translations( $de ) );
	}

	public function test_one_object_per_language_per_group() {
		$pl  = $this->post_in( 'pl' );
		$en  = $this->post_in( 'en' );
		$en2 = $this->post_in( 'en' );
		$this->assertTrue( $this->plugin->posts()->link( $pl, $en ) );
		$this->assertWPError( $this->plugin->posts()->link( $pl, $en2 ) );
		$this->assertWPError( $this->plugin->posts()->set_language( $pl, 'en' ), 'Changing to a language taken in the group fails.' );
		$this->assertSame( 'pl', $this->plugin->posts()->get_language( $pl ) );
	}

	public function test_cannot_link_different_types() {
		$post = $this->post_in( 'pl' );
		$page = $this->post_in( 'en', array( 'post_type' => 'page' ) );
		$this->assertWPError( $this->plugin->posts()->link( $post, $page ) );
	}

	public function test_deleting_a_member_keeps_the_group() {
		$pl = $this->post_in( 'pl' );
		$en = $this->post_in( 'en' );
		$de = $this->post_in( 'de' );
		$this->plugin->posts()->link( $pl, $en );
		$this->plugin->posts()->link( $pl, $de );
		wp_delete_post( $pl, true );
		$this->assertSame( array( 'en' => $en, 'de' => $de ), $this->plugin->posts()->get_translations( $en ) );
	}

	public function test_trash_and_untrash_keep_the_group() {
		$pl = $this->post_in( 'pl' );
		$en = $this->post_in( 'en' );
		$this->plugin->posts()->link( $pl, $en );
		wp_trash_post( $en );
		$this->assertSame( array( 'pl' => $pl, 'en' => $en ), $this->plugin->posts()->get_translations( $pl ) );
		wp_untrash_post( $en );
		$this->assertSame( 'en', $this->plugin->posts()->get_language( $en ) );
		$this->assertSame( array( 'pl' => $pl, 'en' => $en ), $this->plugin->posts()->get_translations( $pl ) );
	}

	public function test_scheduled_post_keeps_group_when_published() {
		$pl = $this->post_in( 'pl' );
		$en = $this->post_in(
			'en',
			array(
				'post_status' => 'future',
				'post_date'   => gmdate( 'Y-m-d H:i:s', time() + 3600 ),
			)
		);
		$this->plugin->posts()->link( $pl, $en );
		$this->assertSame( 'future', get_post_status( $en ) );
		wp_publish_post( $en );
		$this->assertSame( 'publish', get_post_status( $en ) );
		$this->assertSame( 'en', $this->plugin->posts()->get_language( $en ) );
		$this->assertSame( array( 'pl' => $pl, 'en' => $en ), $this->plugin->posts()->get_translations( $pl ) );
	}

	public function test_revision_inherits_language_and_restore_keeps_group() {
		$pl = $this->post_in( 'pl', array( 'post_content' => 'v1' ) );
		$en = $this->post_in( 'en' );
		$this->plugin->posts()->link( $pl, $en );
		wp_update_post( array( 'ID' => $pl, 'post_content' => 'v2' ) );
		$revisions = wp_get_post_revisions( $pl );
		$this->assertNotEmpty( $revisions );
		$revision = array_pop( $revisions );
		$this->assertSame( 'pl', $this->plugin->posts()->get_language( $revision->ID ) );
		$this->assertNull( $this->plugin->groups()->row( 'post', $revision->ID ), 'Revisions have no row of their own.' );
		wp_restore_post_revision( $revision->ID );
		$this->assertSame( 'pl', $this->plugin->posts()->get_language( $pl ) );
		$this->assertSame( array( 'pl' => $pl, 'en' => $en ), $this->plugin->posts()->get_translations( $pl ) );
	}

	public function test_language_taxonomy_cannot_be_set_through_tax_input() {
		$this->login_as( 'administrator' );
		$id = $this->post_in( 'pl' );
		wp_update_post(
			array(
				'ID'        => $id,
				'tax_input' => array( 'mlang_language' => array( 'en' ) ),
			)
		);
		$this->assertSame( 'pl', $this->plugin->posts()->get_language( $id ) );
		$terms = wp_get_object_terms( $id, 'mlang_language', array( 'fields' => 'slugs' ) );
		$this->assertSame( array( 'pl' ), $terms );
		wp_set_object_terms( $id, array( 'de' ), 'mlang_language' );
		$this->assertSame( array( 'pl' ), wp_get_object_terms( $id, 'mlang_language', array( 'fields' => 'slugs' ) ) );
	}

	public function test_language_taxonomy_is_locked_down() {
		$tax = get_taxonomy( 'mlang_language' );
		$this->assertFalse( $tax->public );
		$this->assertFalse( $tax->show_in_rest );
		$this->assertFalse( $tax->show_ui );
		$this->assertFalse( $tax->rewrite );
		foreach ( (array) $tax->cap as $cap ) {
			$this->assertSame( 'manage_options', $cap );
		}
		$this->login_as( 'editor' );
		$this->assertFalse( current_user_can( 'assign_terms', 'mlang_language' ) );
		$this->assertFalse( current_user_can( $tax->cap->edit_terms ) );
	}

	public function test_terms_have_languages_and_groups() {
		$cat_pl = self::factory()->category->create( array( 'name' => 'Aktualności' ) );
		$cat_en = $this->plugin->terms()->with_pending_language(
			'en',
			function () {
				return self::factory()->category->create( array( 'name' => 'News' ) );
			}
		);
		$this->assertSame( 'pl', $this->plugin->terms()->get_language( $cat_pl ) );
		$this->assertSame( 'en', $this->plugin->terms()->get_language( $cat_en ) );
		$this->assertTrue( $this->plugin->terms()->link( $cat_pl, $cat_en ) );
		$this->assertSame( array( 'pl' => $cat_pl, 'en' => $cat_en ), $this->plugin->terms()->get_translations( $cat_en ) );
		wp_delete_term( $cat_pl, 'category' );
		$this->assertSame( array( 'en' => $cat_en ), $this->plugin->terms()->get_translations( $cat_en ) );
	}

	public function test_assign_default_language_to_existing_content() {
		$id = self::factory()->post->create();
		$this->plugin->groups()->delete( 'post', $id );
		$this->assertNull( $this->plugin->posts()->get_language( $id ) );
		$this->assertGreaterThanOrEqual( 1, $this->plugin->posts()->assign_default_language() );
		$this->assertSame( 'pl', $this->plugin->posts()->get_language( $id ) );
	}
}
