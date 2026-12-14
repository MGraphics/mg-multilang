<?php
/**
 * Query filtering by language.
 *
 * @package MG_Multilang
 */

class QueryTest extends MG_Multilang_TestCase {

	public function test_home_lists_current_language_only() {
		$pl = $this->post_in( 'pl' );
		$en = $this->post_in( 'en' );
		$this->visit( '/' );
		$this->assertSame( array( $pl ), wp_list_pluck( $GLOBALS['wp_query']->posts, 'ID' ) );
		$this->visit( '/en/' );
		$this->assertSame( array( $en ), wp_list_pluck( $GLOBALS['wp_query']->posts, 'ID' ) );
	}

	public function test_secondary_queries_follow_current_language() {
		$pl = $this->post_in( 'pl' );
		$de = $this->post_in( 'de' );
		$this->visit( '/de/' );
		$ids = get_posts( array( 'fields' => 'ids' ) );
		$this->assertSame( array( $de ), $ids );
		$all = get_posts( array( 'fields' => 'ids', 'lang' => 'all', 'orderby' => 'ID', 'order' => 'ASC' ) );
		$this->assertSame( array( $pl, $de ), $all );
		$this->assertSame( array( $pl ), get_posts( array( 'fields' => 'ids', 'lang' => 'pl' ) ) );
	}

	public function test_mixed_post_types_keep_untranslated_types() {
		register_post_type( 'mg_untranslated', array( 'public' => true, 'exclude_from_search' => false ) );
		$pl    = $this->post_in( 'pl', array( 'post_title' => 'zebra pl' ) );
		$en    = $this->post_in( 'en', array( 'post_title' => 'zebra en' ) );
		$other = self::factory()->post->create( array( 'post_type' => 'mg_untranslated', 'post_title' => 'zebra other' ) );
		$this->visit( '/en/?s=zebra' );
		$ids = wp_list_pluck( $GLOBALS['wp_query']->posts, 'ID' );
		sort( $ids );
		$this->assertSame( array( $en, $other ), $ids );
		$this->assertNotContains( $pl, $ids );
		_unregister_post_type( 'mg_untranslated' );
	}

	public function test_existing_tax_query_is_combined() {
		$cat  = self::factory()->category->create();
		$pl   = $this->post_in( 'pl', array( 'post_category' => array( $cat ) ) );
		$en   = $this->post_in( 'en', array( 'post_category' => array( $cat ) ) );
		$this->post_in( 'en' );
		$this->visit( '/en/' );
		$ids = get_posts(
			array(
				'fields'    => 'ids',
				'tax_query' => array(
					'relation' => 'OR',
					array( 'taxonomy' => 'category', 'terms' => array( $cat ) ),
					array( 'taxonomy' => 'post_tag', 'terms' => array( 999999 ) ),
				),
			)
		);
		$this->assertSame( array( $en ), $ids );
		unset( $pl );
	}

	public function test_explicit_ids_are_not_filtered() {
		$pl = $this->post_in( 'pl' );
		$this->visit( '/en/' );
		$this->assertSame( array( $pl ), get_posts( array( 'fields' => 'ids', 'post__in' => array( $pl ) ) ) );
	}

	public function test_admin_is_not_filtered_by_default() {
		$pl = $this->post_in( 'pl' );
		$en = $this->post_in( 'en' );
		$this->plugin->router()->set_context( 'admin' );
		$q   = new WP_Query( array( 'fields' => 'ids', 'orderby' => 'ID', 'order' => 'ASC' ) );
		$this->assertSame( array( $pl, $en ), $q->posts );
	}

	public function test_terms_are_filtered_on_front_end() {
		$cat_pl = self::factory()->category->create( array( 'name' => 'Kategoria' ) );
		$cat_en = $this->plugin->terms()->with_pending_language(
			'en',
			function () {
				return self::factory()->category->create( array( 'name' => 'Category' ) );
			}
		);
		$this->visit( '/en/' );
		$ids = get_terms( array( 'taxonomy' => 'category', 'hide_empty' => false, 'fields' => 'ids' ) );
		$this->assertContains( $cat_en, $ids );
		$this->assertNotContains( $cat_pl, $ids );
		$all = get_terms( array( 'taxonomy' => 'category', 'hide_empty' => false, 'fields' => 'ids', 'lang' => 'all' ) );
		$this->assertContains( $cat_pl, $all );
	}

	public function test_term_link_carries_term_language() {
		$cat_en = $this->plugin->terms()->with_pending_language(
			'en',
			function () {
				return self::factory()->category->create( array( 'slug' => 'news' ) );
			}
		);
		$this->assertSame( 'http://example.org/en/category/news/', get_term_link( $cat_en ) );
	}

	public function test_category_archive_in_language() {
		$cat_en = $this->plugin->terms()->with_pending_language(
			'en',
			function () {
				return self::factory()->category->create( array( 'slug' => 'news' ) );
			}
		);
		$en = $this->post_in( 'en', array( 'post_category' => array( $cat_en ) ) );
		$this->visit( '/en/category/news/' );
		$this->assertQueryTrue( 'is_archive', 'is_category' );
		$this->assertSame( array( $en ), wp_list_pluck( $GLOBALS['wp_query']->posts, 'ID' ) );
	}
}
