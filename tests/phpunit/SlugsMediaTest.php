<?php
/**
 * Translated slugs, shared slugs and media translation.
 *
 * @package MG_Multilang
 */

class SlugsMediaTest extends MG_Multilang_TestCase {

	public function set_up() {
		parent::set_up();
		register_post_type(
			'book',
			array(
				'public'      => true,
				'has_archive' => true,
				'rewrite'     => array( 'slug' => 'ksiazki' ),
			)
		);
		add_filter( 'mg_multilang_post_types', array( $this, 'add_book' ) );
		$this->plugin->settings()->update( array( 'media' => true ) );
	}

	public function tear_down() {
		remove_filter( 'mg_multilang_post_types', array( $this, 'add_book' ) );
		unregister_post_type( 'book' );
		parent::tear_down();
	}

	public function add_book( $types ) {
		$types[] = 'book';
		return array_unique( $types );
	}

	private function translate_bases() {
		$this->plugin->settings()->update(
			array(
				'slugs' => array(
					'post_type:book' => array( 'en' => 'books', 'de' => 'buecher' ),
					'page'           => array( 'en' => 'page', 'de' => 'seite' ),
				),
			)
		);
		flush_rewrite_rules( false );
	}

	public function test_translated_post_type_base_in_links_and_rules() {
		$this->translate_bases();
		$pl = $this->post_in( 'pl', array( 'post_type' => 'book', 'post_name' => 'wiedzmin' ) );
		$en = $this->post_in( 'en', array( 'post_type' => 'book', 'post_name' => 'witcher' ) );
		$de = $this->post_in( 'de', array( 'post_type' => 'book', 'post_name' => 'hexer' ) );
		$this->assertSame( 'http://example.org/ksiazki/wiedzmin/', get_permalink( $pl ) );
		$this->assertSame( 'http://example.org/en/books/witcher/', get_permalink( $en ) );
		$this->assertSame( 'http://example.org/de/buecher/hexer/', get_permalink( $de ) );

		$rules = get_option( 'rewrite_rules' );
		$this->assertArrayHasKey( 'books/([^/]+)(?:/([0-9]+))?/?$', $rules );
		$this->assertArrayHasKey( 'buecher/?$', $rules );
		$this->assertArrayHasKey( 'buecher/seite/([0-9]{1,})/?$', $rules );
		$this->assertArrayHasKey( 'seite/?([0-9]{1,})/?$', $rules );
		$this->assertArrayHasKey( 'buecher/[^/]+/attachment/([^/]+)/?$', $rules );

		$this->visit( '/de/buecher/hexer/' );
		$this->assertQueryTrue( 'is_single', 'is_singular' );
		$this->assertSame( $de, get_queried_object_id() );

		$this->visit( '/de/buecher/' );
		$this->assertTrue( is_post_type_archive( 'book' ) );
		$this->assertSame( 'http://example.org/de/buecher/', get_post_type_archive_link( 'book' ) );
		$this->assertSame( 'http://example.org/en/books/', $this->plugin->switcher()->url_for( 'en' )['url'] );
		$this->assertSame( 'http://example.org/ksiazki/', $this->plugin->switcher()->url_for( 'pl' )['url'] );

		update_option( 'posts_per_page', 1 );
		$this->post_in( 'de', array( 'post_type' => 'book', 'post_name' => 'zweites' ) );
		$this->visit( '/de/buecher/seite/2/' );
		$this->assertTrue( is_post_type_archive( 'book' ) );
		$this->assertSame( 2, (int) get_query_var( 'paged' ) );
		$this->assertSame( 'http://example.org/de/buecher/seite/3/', get_pagenum_link( 3 ) );
		$this->assertSame( 'http://example.org/de/buecher/', get_pagenum_link( 1 ) );
	}

	public function test_translated_bases_are_sanitized() {
		$this->plugin->settings()->update( array( 'slugs' => array( 'post_type:book' => array( 'en' => '(.*)"><script>' ) ) ) );
		$value = $this->plugin->settings()->get( 'slugs' )['post_type:book']['en'] ?? '';
		$this->assertDoesNotMatchRegularExpression( '/[()"<>*.]/', $value );
	}

	public function test_shared_slugs_allow_one_slug_per_language() {
		$this->plugin->settings()->update( array( 'shared_slugs' => true ) );
		$pl  = $this->post_in( 'pl', array( 'post_type' => 'page', 'post_name' => 'kontakt', 'post_title' => 'Kontakt' ) );
		$de  = $this->post_in( 'de', array( 'post_type' => 'page', 'post_name' => 'kontakt', 'post_title' => 'Kontakt' ) );
		$pl2 = $this->post_in( 'pl', array( 'post_type' => 'page', 'post_name' => 'kontakt', 'post_title' => 'Kontakt 2' ) );
		$this->assertSame( 'kontakt', get_post( $de )->post_name );
		$this->assertSame( 'kontakt-2', get_post( $pl2 )->post_name, 'same language still gets a unique slug' );

		$this->visit( '/de/kontakt/' );
		$this->assertSame( $de, get_queried_object_id() );
		$this->visit( '/kontakt/' );
		$this->assertSame( $pl, get_queried_object_id() );
	}

	public function test_without_shared_slugs_core_suffix_stays() {
		$this->post_in( 'pl', array( 'post_type' => 'page', 'post_name' => 'o-nas' ) );
		$de = $this->post_in( 'de', array( 'post_type' => 'page', 'post_name' => 'o-nas' ) );
		$this->assertSame( 'o-nas-2', get_post( $de )->post_name );
	}

	public function test_hbgo_paths_keep_their_addresses() {
		$privacy = $this->post_in( 'pl', array( 'post_type' => 'page', 'post_name' => 'polityka-prywatnosci' ) );
		$delete  = $this->post_in( 'pl', array( 'post_type' => 'page', 'post_name' => 'usuniecie-konta' ) );
		$this->translate_bases();
		$this->assertSame( 'http://example.org/polityka-prywatnosci/', get_permalink( $privacy ) );
		$this->assertSame( 'http://example.org/usuniecie-konta/', get_permalink( $delete ) );
		$this->visit( '/polityka-prywatnosci/' );
		$this->assertSame( $privacy, get_queried_object_id() );
	}

	private function attachment() {
		$id = self::factory()->attachment->create_object(
			array(
				'file'           => 'photo.jpg',
				'post_mime_type' => 'image/jpeg',
				'post_title'     => 'Zdjęcie',
				'post_excerpt'   => 'Podpis',
			)
		);
		update_post_meta( $id, '_wp_attachment_image_alt', 'Opis PL' );
		update_post_meta( $id, '_wp_attachment_metadata', array( 'width' => 10, 'height' => 10, 'file' => 'photo.jpg', 'sizes' => array() ) );
		return $id;
	}

	public function test_media_translations_are_applied_on_the_front_end() {
		$id = $this->attachment();
		$this->login_as( 'editor' );
		$this->plugin->media()->fields_to_save( array( 'ID' => $id ), array( 'mg_multilang_alt_en' => 'Alt EN <b>', 'mg_multilang_caption_en' => 'Caption EN' ) );
		wp_set_current_user( 0 );

		$this->visit( '/en/' );
		$this->assertStringContainsString( 'alt="Alt EN"', wp_get_attachment_image( $id ) );
		$this->assertSame( 'Caption EN', wp_get_attachment_caption( $id ) );
		$block = do_blocks( '<!-- wp:image {"id":' . $id . '} --><figure class="wp-block-image"><img src="x.jpg" alt="Opis PL" class="wp-image-' . $id . '"/></figure><!-- /wp:image -->' );
		$this->assertStringContainsString( 'alt="Alt EN"', $block );

		$this->visit( '/' );
		$this->assertStringContainsString( 'alt="Opis PL"', wp_get_attachment_image( $id ) );
	}

	public function test_media_fields_need_edit_post() {
		$id = $this->attachment();
		$this->login_as( 'contributor' );
		$this->plugin->media()->fields_to_save( array( 'ID' => $id ), array( 'mg_multilang_alt_en' => 'hacked' ) );
		$this->assertSame( '', $this->plugin->media()->get( $id, 'alt', 'en' ) );
	}

	public function test_image_block_keeps_custom_alt() {
		$id = $this->attachment();
		update_post_meta( $id, '_mg_multilang_alt_en', 'Alt EN' );
		$this->visit( '/en/' );
		$block = do_blocks( '<!-- wp:image {"id":' . $id . '} --><figure class="wp-block-image"><img src="x.jpg" alt="Hand-written" class="wp-image-' . $id . '"/></figure><!-- /wp:image -->' );
		$this->assertStringContainsString( 'alt="Hand-written"', $block );
	}
}
