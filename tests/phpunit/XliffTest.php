<?php
/**
 * XLIFF export and hardened import.
 *
 * @package MG_Multilang
 */

class XliffTest extends MG_Multilang_TestCase {

	public function set_up() {
		parent::set_up();
		$this->plugin->router()->set_context( 'admin' );
	}

	/**
	 * Fills every <target> of an export with a translation of its <source>.
	 */
	private function translate_file( $xml, callable $fn ) {
		$dom = new DOMDocument();
		$dom->loadXML( $xml );
		$xpath = new DOMXPath( $dom );
		foreach ( $dom->getElementsByTagName( 'source' ) as $source ) {
			$segment = $source->parentNode;
			$target  = null;
			foreach ( $segment->childNodes as $child ) {
				if ( $child instanceof DOMElement && 'target' === $child->localName ) {
					$target = $child;
				}
			}
			if ( ! $target ) {
				$target = $dom->createElementNS( $source->namespaceURI, 'target' );
				$segment->appendChild( $target );
			}
			$target->textContent = $fn( $source->textContent );
		}
		unset( $xpath );
		return $dom->saveXML();
	}

	public function test_export_and_import_roundtrip_creates_draft() {
		$this->login_as( 'editor' );
		$source = $this->post_in( 'pl', array( 'post_title' => 'Tytuł', 'post_excerpt' => 'Zajawka', 'post_content' => "<!-- wp:paragraph -->\n<p>Akapit</p>\n<!-- /wp:paragraph -->\n\n<!-- wp:heading -->\n<h2 class=\"wp-block-heading\">Nagłówek</h2>\n<!-- /wp:heading -->" ) );
		foreach ( array( '2.0', '1.2' ) as $version ) {
			$xml = $this->plugin->xliff()->export_posts( array( $source ), 'de', $version );
			$this->assertIsString( $xml );
			$this->assertStringContainsString( 'mg-multilang:post:' . $source, $xml );
			$this->assertStringContainsString( 'Nagłówek', $xml );
			$translated = $this->translate_file(
				$xml,
				function ( $text ) {
					return strtr( $text, array( 'Tytuł' => 'Titel', 'Zajawka' => 'Auszug', 'Akapit' => 'Absatz', 'Nagłówek' => 'Überschrift' ) );
				}
			);
			$report = $this->plugin->xliff()->import( $translated );
			$this->assertIsArray( $report, is_wp_error( $report ) ? $report->get_error_message() : '' );
			$this->assertContains( $report[0]['status'], array( 'draft', 'updated' ), $version );
		}
		$target = get_post( $this->plugin->posts()->get_translation( $source, 'de' ) );
		$this->assertSame( 'draft', $target->post_status );
		$this->assertSame( 'Titel', $target->post_title );
		$this->assertSame( 'Auszug', $target->post_excerpt );
		$this->assertStringContainsString( '<!-- wp:heading -->', $target->post_content );
		$this->assertStringContainsString( 'Überschrift', $target->post_content );
		$this->assertStringContainsString( 'Absatz', $target->post_content );
	}

	public function test_doctype_and_entities_are_refused() {
		$xxe = '<?xml version="1.0"?><!DOCTYPE x [<!ENTITY e SYSTEM "file:///etc/passwd">]><xliff version="2.0" xmlns="urn:oasis:names:tc:xliff:document:2.0" srcLang="pl" trgLang="de"><file id="f" original="mg-multilang:strings"><unit id="u"><segment><source>a</source><target>&e;</target></segment></unit></file></xliff>';
		$this->assertSame( 'mg_multilang_xliff_dtd', $this->plugin->xliff()->import( $xxe )->get_error_code() );
		$this->assertSame( 'mg_multilang_xliff_dtd', $this->plugin->xliff()->parse( '<!doctype xliff><xliff/>' )->get_error_code() );
	}

	public function test_size_cap_and_garbage() {
		$this->assertSame( 'mg_multilang_xliff_size', $this->plugin->xliff()->parse( str_repeat( 'a', MG\Multilang\Xliff::MAX_BYTES + 1 ) )->get_error_code() );
		$this->assertSame( 'mg_multilang_xliff_invalid', $this->plugin->xliff()->parse( '<html><body/></html>' )->get_error_code() );
		$this->assertSame( 'mg_multilang_xliff_invalid', $this->plugin->xliff()->parse( 'not xml' )->get_error_code() );
	}

	public function test_imported_content_is_kses_filtered() {
		$this->login_as( 'administrator' );
		$source = $this->post_in( 'pl', array( 'post_title' => 'T', 'post_content' => '<p>x</p>' ) );
		$xml    = $this->plugin->xliff()->export_posts( array( $source ), 'en' );
		$evil   = $this->translate_file(
			$xml,
			function ( $text ) {
				return '<p>x</p>' === $text ? '<p onclick="alert(1)">ok</p><script>alert(1)</script>' : '<b>T</b>';
			}
		);
		$this->plugin->xliff()->import( $evil );
		$target = get_post( $this->plugin->posts()->get_translation( $source, 'en' ) );
		$this->assertStringNotContainsString( '<script', $target->post_content );
		$this->assertStringNotContainsString( 'onclick', $target->post_content );
		$this->assertSame( 'T', $target->post_title );
	}

	public function test_import_cannot_target_posts_the_user_cannot_read_or_edit() {
		$admin   = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$private = $this->post_in( 'pl', array( 'post_author' => $admin, 'post_status' => 'private' ) );
		$public  = $this->post_in( 'pl', array( 'post_author' => $admin ) );
		$public_de = $this->post_in( 'de', array( 'post_author' => $admin, 'post_status' => 'draft', 'post_title' => 'Original' ) );
		$this->plugin->posts()->link( $public, $public_de );
		wp_set_current_user( $admin );
		$xml_private = $this->plugin->xliff()->export_posts( array( $private ), 'de' );
		$xml_public  = $this->plugin->xliff()->export_posts( array( $public ), 'de' );

		$this->login_as( 'contributor' );
		$report = $this->plugin->xliff()->import( $this->translate_file( $xml_private, 'strtoupper' ) );
		$this->assertSame( 'forbidden', $report[0]['status'] );
		$this->assertNull( $this->plugin->posts()->get_translation( $private, 'de' ) );

		$report = $this->plugin->xliff()->import( $this->translate_file( $xml_public, function () { return 'Hacked'; } ) );
		$this->assertSame( 'error', $report[0]['status'] );
		$this->assertSame( 'Original', get_post( $public_de )->post_title );
	}

	public function test_published_translation_gets_a_revision() {
		$this->login_as( 'editor' );
		$source = $this->post_in( 'pl', array( 'post_title' => 'A' ) );
		$target = $this->post_in( 'en', array( 'post_title' => 'Live' ) );
		$this->plugin->posts()->link( $source, $target );
		$xml = $this->plugin->xliff()->export_posts( array( $source ), 'en' );
		$report = $this->plugin->xliff()->import( $this->translate_file( $xml, function () { return 'New'; } ) );
		$this->assertSame( 'revision', $report[0]['status'] );
		$this->assertSame( 'Live', get_post( $target )->post_title );
	}

	public function test_strings_roundtrip_needs_manage_options() {
		$this->plugin->strings()->register_string( 'cta', 'Zacznij', 'theme' );
		$this->login_as( 'administrator' );
		$xml        = $this->plugin->xliff()->export_strings( 'en' );
		$translated = $this->translate_file( $xml, function () { return 'Start'; } );

		$this->login_as( 'editor' );
		$report = $this->plugin->xliff()->import( $translated );
		$this->assertSame( 'forbidden', $report[0]['status'] );
		$this->assertSame( '', $this->plugin->strings()->get_translation( 'cta', 'theme', 'en' ) );

		$this->login_as( 'administrator' );
		$this->plugin->xliff()->import( $translated );
		$this->assertSame( 'Start', $this->plugin->strings()->get_translation( 'cta', 'theme', 'en' ) );
	}

	public function test_unknown_target_language_is_refused() {
		$xml = '<?xml version="1.0"?><xliff version="2.0" xmlns="urn:oasis:names:tc:xliff:document:2.0" srcLang="pl" trgLang="fr"><file id="f" original="mg-multilang:strings"></file></xliff>';
		$this->assertWPError( $this->plugin->xliff()->import( $xml ) );
	}
}
