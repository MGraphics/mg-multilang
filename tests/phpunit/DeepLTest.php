<?php
/**
 * DeepL client with a mocked API. The test key is defined in bootstrap.php.
 *
 * @package MG_Multilang
 */

class DeepLTest extends MG_Multilang_TestCase {

	/** @var array<int, array{url:string, args:array}> */
	private $calls = array();

	/** @var callable|null */
	private $responder;

	public function set_up() {
		parent::set_up();
		$this->plugin->router()->set_context( 'admin' );
		$this->calls     = array();
		$this->responder = null;
		add_filter( 'pre_http_request', array( $this, 'mock' ), 10, 3 );
	}

	public function tear_down() {
		remove_filter( 'pre_http_request', array( $this, 'mock' ), 10 );
		parent::tear_down();
	}

	public function mock( $pre, $args, $url ) {
		$this->calls[] = array( 'url' => $url, 'args' => $args );
		if ( $this->responder ) {
			return call_user_func( $this->responder, $args, $url );
		}
		if ( false !== strpos( $url, '/usage' ) ) {
			return $this->response( 200, array( 'character_count' => 10, 'character_limit' => 500000 ) );
		}
		$body  = json_decode( (string) $args['body'], true );
		$texts = array();
		foreach ( (array) $body['text'] as $text ) {
			$texts[] = array( 'text' => str_replace( array( 'Cześć', 'Treść' ), array( 'Hallo', 'Inhalt' ), $text ), 'billed_characters' => mb_strlen( $text ) );
		}
		return $this->response( 200, array( 'translations' => $texts ) );
	}

	private function response( $code, $data ) {
		return array(
			'headers'  => array(),
			'body'     => wp_json_encode( $data ),
			'response' => array( 'code' => $code, 'message' => '' ),
			'cookies'  => array(),
		);
	}

	public function test_request_uses_free_endpoint_tls_and_header_auth() {
		$result = $this->plugin->deepl()->translate_texts( array( '<p>Cześć</p>' ), 'de', 'pl' );
		$this->assertSame( array( '<p>Hallo</p>' ), $result['texts'] );
		$call = $this->calls[0];
		$this->assertStringStartsWith( 'https://api-free.deepl.com/v2/translate', $call['url'] );
		$this->assertTrue( $call['args']['sslverify'] );
		$this->assertGreaterThan( 0, $call['args']['timeout'] );
		$this->assertSame( 'DeepL-Auth-Key test-key-0000:fx', $call['args']['headers']['Authorization'] );
		$this->assertStringNotContainsString( 'test-key', $call['url'] );
		$this->assertStringNotContainsString( 'test-key', $call['args']['body'] );
		$body = json_decode( $call['args']['body'], true );
		$this->assertSame( 'DE', $body['target_lang'] );
		$this->assertSame( 'PL', $body['source_lang'] );
		$this->assertSame( 'html', $body['tag_handling'] );
	}

	public function test_english_target_uses_regional_variant() {
		$this->plugin->deepl()->translate_texts( array( 'x' ), 'en', 'pl' );
		$body = json_decode( $this->calls[0]['args']['body'], true );
		$this->assertSame( 'EN-GB', $body['target_lang'] );
	}

	public function test_errors_never_contain_the_key() {
		$this->responder = function () {
			return $this->response( 403, array( 'message' => 'Wrong key test-key-0000:fx' ) );
		};
		$error = $this->plugin->deepl()->translate_texts( array( 'x' ), 'de' );
		$this->assertWPError( $error );
		$this->assertStringNotContainsString( 'test-key', $error->get_error_message() );
		$this->assertStringNotContainsString( 'test-key', wp_json_encode( $error->get_all_error_data() ) );

		$this->responder = function () {
			return new WP_Error( 'http_request_failed', 'cURL error with test-key-0000:fx' );
		};
		$error = $this->plugin->deepl()->translate_texts( array( 'x' ), 'de' );
		$this->assertStringNotContainsString( 'test-key', $error->get_error_message() );
	}

	public function test_key_is_not_stored_or_exposed() {
		$this->plugin->deepl()->translate_texts( array( 'x' ), 'de' );
		$this->assertSame( array( 'count' => 10, 'limit' => 500000 ), $this->plugin->deepl()->usage() );
		global $wpdb;
		$this->assertSame( '0', (string) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_value LIKE '%test-key-0000%'" ) );
		$this->assertSame( '0', (string) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_value LIKE '%test-key-0000%'" ) );
		$methods = array_map(
			function ( $m ) {
				return $m->getName();
			},
			( new ReflectionClass( $this->plugin->deepl() ) )->getMethods( ReflectionMethod::IS_PUBLIC )
		);
		$this->assertNotContains( 'key', $methods );
		$this->assertFalse( ( new ReflectionMethod( $this->plugin->deepl(), 'key' ) )->isPublic() );
	}

	public function test_translate_post_keeps_block_markup_and_creates_draft() {
		$this->login_as( 'editor' );
		$source = $this->post_in( 'pl', array( 'post_title' => 'Cześć', 'post_content' => "<!-- wp:paragraph {\"align\":\"center\"} -->\n<p class=\"has-text-align-center\">Treść</p>\n<!-- /wp:paragraph -->" ) );
		$result = $this->plugin->deepl()->translate_post( $source, 'de' );
		$this->assertIsArray( $result, is_wp_error( $result ) ? $result->get_error_message() : '' );
		$this->assertSame( 'draft', $result['mode'] );
		$post = get_post( $result['post_id'] );
		$this->assertSame( 'Hallo', $post->post_title );
		$this->assertStringContainsString( '<!-- wp:paragraph {"align":"center"} -->', $post->post_content );
		$this->assertStringContainsString( 'Inhalt', $post->post_content );
		$this->assertSame( 'de', $this->plugin->posts()->get_language( $post ) );
		$body = json_decode( $this->calls[0]['args']['body'], true );
		$this->assertStringNotContainsString( 'wp:paragraph', $body['text'][0], 'block comments are not sent to DeepL' );
	}

	public function test_translate_into_published_translation_makes_revision() {
		$this->login_as( 'editor' );
		$source = $this->post_in( 'pl', array( 'post_title' => 'Cześć', 'post_content' => '<p>Treść</p>' ) );
		$target = $this->post_in( 'de', array( 'post_title' => 'Alt', 'post_content' => '<p>Alt</p>' ) );
		$this->plugin->posts()->link( $source, $target );
		$result = $this->plugin->deepl()->translate_post( $source, 'de' );
		$this->assertSame( 'revision', $result['mode'] );
		$this->assertSame( 'Alt', get_post( $target )->post_title, 'published content is not overwritten' );
		$revisions = wp_get_post_revisions( $target );
		$this->assertSame( 'Hallo', reset( $revisions )->post_title );
	}

	public function test_lost_placeholders_abort() {
		$this->responder = function ( $args ) {
			return $this->response( 200, array( 'translations' => array( array( 'text' => '<p>broken</p>' ), array( 'text' => '' ) ) ) );
		};
		$this->login_as( 'editor' );
		$source = $this->post_in( 'pl', array( 'post_content' => "<!-- wp:paragraph -->\n<p>x</p>\n<!-- /wp:paragraph -->" ) );
		$this->assertWPError( $this->plugin->deepl()->translate_post( $source, 'de' ) );
		$this->assertNull( $this->plugin->posts()->get_translation( $source, 'de' ) );
	}
}
