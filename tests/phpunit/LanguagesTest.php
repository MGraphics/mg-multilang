<?php
/**
 * Languages registry.
 *
 * @package MG_Multilang
 */

class LanguagesTest extends MG_Multilang_TestCase {

	public function test_registry_is_json_not_serialized() {
		$raw = get_option( 'mg_multilang_languages' );
		$this->assertIsString( $raw );
		$this->assertFalse( is_serialized( $raw ) );
		$data = json_decode( $raw, true );
		$this->assertSame( 'pl', $data['default'] );
		$this->assertCount( 3, $data['languages'] );
	}

	public function test_default_and_codes() {
		$languages = $this->plugin->languages();
		$this->assertSame( 'pl', $languages->default_code() );
		$this->assertSame( array( 'pl', 'en', 'de' ), $languages->codes() );
		$this->assertSame( 'en_GB', $languages->get( 'en' )['locale'] );
		$this->assertSame( 'en', $languages->get( 'en' )['hreflang'] );
	}

	/**
	 * @dataProvider invalid_languages
	 */
	public function test_invalid_language_is_rejected( $language ) {
		$result = \MG\Multilang\Languages::sanitize_language( $language );
		$this->assertWPError( $result );
	}

	public function invalid_languages() {
		return array(
			'code with markup' => array( array( 'code' => '<b>', 'locale' => 'en_GB', 'name' => 'x' ) ),
			'code too long'    => array( array( 'code' => 'english', 'locale' => 'en_GB', 'name' => 'x' ) ),
			'path in code'     => array( array( 'code' => '../en', 'locale' => 'en_GB', 'name' => 'x' ) ),
			'bad locale'       => array( array( 'code' => 'en', 'locale' => 'en-GB"', 'name' => 'x' ) ),
			'empty name'       => array( array( 'code' => 'en', 'locale' => 'en_GB', 'name' => '' ) ),
			'bad flag'         => array( array( 'code' => 'en', 'locale' => 'en_GB', 'name' => 'x', 'flag' => 'gbr' ) ),
			'array code'       => array( array( 'code' => array( 'en' ), 'locale' => 'en_GB', 'name' => 'x' ) ),
		);
	}

	public function test_name_is_sanitized() {
		$result = \MG\Multilang\Languages::sanitize_language( array( 'code' => 'en', 'locale' => 'en_GB', 'name' => '<script>alert(1)</script>English' ) );
		$this->assertSame( 'English', $result['name'] );
	}

	public function test_hreflang_from_regional_code() {
		$result = \MG\Multilang\Languages::sanitize_language( array( 'code' => 'pt-br', 'locale' => 'pt_BR', 'name' => 'Português' ) );
		$this->assertSame( 'pt-BR', $result['hreflang'] );
	}

	public function test_duplicate_codes_and_unknown_default_are_rejected() {
		$languages = $this->plugin->languages();
		$this->assertWPError( $languages->save( array( array( 'code' => 'en', 'locale' => 'en_GB', 'name' => 'a' ), array( 'code' => 'en', 'locale' => 'en_US', 'name' => 'b' ) ), 'en' ) );
		$this->assertWPError( $languages->save( array( array( 'code' => 'en', 'locale' => 'en_GB', 'name' => 'a' ) ), 'fr' ) );
		$this->assertSame( 'pl', $languages->default_code(), 'Failed saves leave the registry alone.' );
	}

	public function test_inactive_language_is_hidden_but_default_stays_active() {
		$languages = $this->plugin->languages();
		$all       = array_values( $languages->all( true ) );
		$all[2]['active'] = false;
		$all[0]['active'] = false;
		$this->assertTrue( $languages->save( $all, 'pl' ) );
		$this->assertSame( array( 'pl', 'en' ), $languages->codes() );
		$this->assertTrue( $languages->is_valid( 'de', true ) );
		$this->assertFalse( $languages->is_valid( 'de' ) );
	}

	public function test_corrupt_option_degrades_gracefully() {
		update_option( 'mg_multilang_languages', 'O:8:"stdClass":0:{}' );
		$this->plugin->languages()->reload();
		$this->assertSame( '', $this->plugin->languages()->default_code() );
		$this->assertSame( array(), $this->plugin->languages()->all() );
	}
}
