<?php
/**
 * The admin UI ships in Polish and English.
 *
 * @package MG_Multilang
 */

class I18nTest extends MG_Multilang_TestCase {

	public function tear_down() {
		unload_textdomain( 'mg-multilang' );
		parent::tear_down();
	}

	public function test_polish_translation_loads() {
		$file = dirname( __DIR__, 2 ) . '/languages/mg-multilang-pl_PL.mo';
		$this->assertFileExists( $file );
		$this->assertTrue( load_textdomain( 'mg-multilang', $file, 'pl_PL' ) );
		$this->assertSame( 'Języki', __( 'Languages', 'mg-multilang' ) );
		$this->assertSame( 'Zaimportowano 5 tekstów.', sprintf( _n( '%d string imported.', '%d strings imported.', 5, 'mg-multilang' ), 5 ) );
		$this->assertSame( 'Zaimportowano 3 teksty.', sprintf( _n( '%d string imported.', '%d strings imported.', 3, 'mg-multilang' ), 3 ) );
	}

	public function test_every_source_string_is_translated() {
		$po = (string) file_get_contents( dirname( __DIR__, 2 ) . '/languages/mg-multilang-pl_PL.po' );
		$this->assertSame( 0, preg_match_all( '/^msgstr(?:\[\d\])? ""\n(?!")/m', $po . "\n" ), 'every message has a translation' );
	}
}
