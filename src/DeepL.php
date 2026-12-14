<?php
/**
 * Machine translation with DeepL.
 *
 * @package MG_Multilang
 */

namespace MG\Multilang;

defined( 'ABSPATH' ) || exit;

/**
 * DeepL client (security rule 8).
 *
 * The API key is read only from the MG_MULTILANG_DEEPL_KEY constant in wp-config.php.
 * It is never stored in the database, never sent to the browser, REST or HTML, and
 * never written to logs: the admin screen only says whether a key is present.
 * Calls go server-side through wp_remote_post with TLS verification and a timeout.
 * Results land as a draft, or as a revision when the translation is already published.
 */
final class DeepL {

	const CONSTANT      = 'MG_MULTILANG_DEEPL_KEY';
	const API_FREE      = 'https://api-free.deepl.com/v2/';
	const API_PRO       = 'https://api.deepl.com/v2/';
	const MAX_CHARS     = 120000;
	const BILLED_OPTION = 'mg_multilang_deepl_billed';

	/**
	 * Plugin container.
	 *
	 * @var Plugin
	 */
	private $plugin;

	/**
	 * Constructor.
	 *
	 * @param Plugin $plugin Plugin container.
	 */
	public function __construct( $plugin ) {
		$this->plugin = $plugin;
	}

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public function register() {}

	/**
	 * Whether a key is configured.
	 *
	 * @return bool
	 */
	public function has_key() {
		return '' !== $this->key();
	}

	/**
	 * The key. Private: never return it from any public method.
	 *
	 * @return string
	 */
	private function key() {
		if ( ! defined( self::CONSTANT ) ) {
			return '';
		}
		$key = constant( self::CONSTANT );
		return is_string( $key ) ? trim( $key ) : '';
	}

	/**
	 * API base URL (free keys end with ":fx").
	 *
	 * @return string
	 */
	public function endpoint() {
		return ':fx' === substr( $this->key(), -3 ) ? self::API_FREE : self::API_PRO;
	}

	/**
	 * Removes the key from a message.
	 *
	 * @param string $message Message.
	 * @return string
	 */
	private function redact( $message ) {
		$key = $this->key();
		return '' === $key ? (string) $message : str_replace( $key, '***', (string) $message );
	}

	/**
	 * DeepL target language code for one of our languages.
	 *
	 * @param string $lang Language code.
	 * @return string|null
	 */
	public static function target_code( $lang ) {
		$language = Plugin::instance()->languages()->get( $lang, true );
		if ( ! $language ) {
			return null;
		}
		$locale  = $language['locale'];
		$special = array(
			'en_GB' => 'EN-GB',
			'en_US' => 'EN-US',
			'en_AU' => 'EN-GB',
			'en_CA' => 'EN-US',
			'pt_BR' => 'PT-BR',
			'pt_PT' => 'PT-PT',
			'zh_CN' => 'ZH-HANS',
			'zh_TW' => 'ZH-HANT',
		);
		if ( isset( $special[ $locale ] ) ) {
			return $special[ $locale ];
		}
		$primary = strtoupper( (string) strtok( $locale, '_' ) );
		$map     = array(
			'EN' => 'EN-GB',
			'PT' => 'PT-PT',
			'NB' => 'NB',
		);
		return isset( $map[ $primary ] ) ? $map[ $primary ] : $primary;
	}

	/**
	 * DeepL source language code.
	 *
	 * @param string $lang Language code.
	 * @return string|null
	 */
	public static function source_code( $lang ) {
		$target = self::target_code( $lang );
		return null === $target ? null : (string) strtok( $target, '-' );
	}

	/**
	 * Translates texts.
	 *
	 * @param string[]    $texts  Texts.
	 * @param string      $target Target language code (ours).
	 * @param string|null $source Source language code (ours), null to let DeepL detect.
	 * @param bool        $html   Whether the texts are HTML.
	 * @return array{texts:string[], billed:int}|\WP_Error
	 */
	public function translate_texts( array $texts, $target, $source = null, $html = true ) {
		if ( ! $this->has_key() ) {
			return new \WP_Error( 'mg_multilang_deepl_no_key', __( 'No DeepL key. Define MG_MULTILANG_DEEPL_KEY in wp-config.php.', 'mg-multilang' ), array( 'status' => 400 ) );
		}
		$target_code = self::target_code( $target );
		if ( null === $target_code ) {
			return new \WP_Error( 'mg_multilang_invalid_language', __( 'Unknown language.', 'mg-multilang' ), array( 'status' => 400 ) );
		}
		$texts = array_map( 'strval', array_values( $texts ) );
		$size  = array_sum( array_map( 'strlen', $texts ) );
		if ( $size > self::MAX_CHARS ) {
			return new \WP_Error( 'mg_multilang_deepl_too_long', __( 'The text is too long for one DeepL request.', 'mg-multilang' ), array( 'status' => 400 ) );
		}
		if ( 0 === $size ) {
			return array(
				'texts'  => $texts,
				'billed' => 0,
			);
		}
		$body = array(
			'text'                   => $texts,
			'target_lang'            => $target_code,
			'show_billed_characters' => true,
		);
		if ( null !== $source && null !== self::source_code( $source ) ) {
			$body['source_lang'] = self::source_code( $source );
		}
		if ( $html ) {
			$body['tag_handling'] = 'html';
			$body['ignore_tags']  = array( 'mlang-keep', 'code', 'pre' );
		}
		$formality = (string) $this->plugin->settings()->get( 'deepl_formality' );
		if ( 'default' !== $formality ) {
			$body['formality'] = $formality;
		}
		$glossaries = (array) $this->plugin->settings()->get( 'deepl_glossary' );
		if ( isset( $glossaries[ $target ] ) && isset( $body['source_lang'] ) ) {
			$body['glossary_id'] = $glossaries[ $target ];
		}

		$response = wp_remote_post(
			$this->endpoint() . 'translate',
			array(
				'timeout'   => 45,
				'sslverify' => true,
				'headers'   => array(
					'Authorization' => 'DeepL-Auth-Key ' . $this->key(),
					'Content-Type'  => 'application/json',
					'User-Agent'    => 'mg-multilang/' . MG_MULTILANG_VERSION,
				),
				'body'      => (string) wp_json_encode( $body ),
			)
		);
		if ( is_wp_error( $response ) ) {
			$this->log( 'request failed: ' . $response->get_error_message() );
			return new \WP_Error( 'mg_multilang_deepl_http', __( 'DeepL could not be reached.', 'mg-multilang' ), array( 'status' => 502 ) );
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		$data = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( 200 !== $code || ! is_array( $data ) || ! isset( $data['translations'] ) || ! is_array( $data['translations'] ) ) {
			$message = is_array( $data ) && isset( $data['message'] ) && is_string( $data['message'] ) ? $data['message'] : '';
			$this->log( 'HTTP ' . $code . ' ' . $message );
			$errors = array(
				403 => __( 'DeepL rejected the key.', 'mg-multilang' ),
				456 => __( 'The DeepL quota is used up.', 'mg-multilang' ),
				429 => __( 'Too many DeepL requests; try again later.', 'mg-multilang' ),
			);
			return new \WP_Error( 'mg_multilang_deepl_api', isset( $errors[ $code ] ) ? $errors[ $code ] : __( 'DeepL returned an error.', 'mg-multilang' ), array( 'status' => 502 ) );
		}
		$out    = array();
		$billed = 0;
		foreach ( $data['translations'] as $item ) {
			$out[]   = is_array( $item ) && isset( $item['text'] ) && is_string( $item['text'] ) ? $item['text'] : '';
			$billed += is_array( $item ) && isset( $item['billed_characters'] ) ? (int) $item['billed_characters'] : 0;
		}
		if ( count( $out ) !== count( $texts ) ) {
			return new \WP_Error( 'mg_multilang_deepl_api', __( 'DeepL returned an incomplete answer.', 'mg-multilang' ), array( 'status' => 502 ) );
		}
		update_option( self::BILLED_OPTION, (int) get_option( self::BILLED_OPTION, 0 ) + $billed, false );
		return array(
			'texts'  => $out,
			'billed' => $billed,
		);
	}

	/**
	 * Account usage (characters used and limit), cached for ten minutes.
	 *
	 * @return array{count:int, limit:int}|\WP_Error
	 */
	public function usage() {
		if ( ! $this->has_key() ) {
			return new \WP_Error( 'mg_multilang_deepl_no_key', __( 'No DeepL key.', 'mg-multilang' ) );
		}
		$cached = get_transient( 'mg_multilang_deepl_usage' );
		if ( is_string( $cached ) ) {
			$data = json_decode( $cached, true );
			if ( is_array( $data ) && isset( $data['count'], $data['limit'] ) ) {
				return array(
					'count' => (int) $data['count'],
					'limit' => (int) $data['limit'],
				);
			}
		}
		$response = wp_remote_get(
			$this->endpoint() . 'usage',
			array(
				'timeout'   => 15,
				'sslverify' => true,
				'headers'   => array( 'Authorization' => 'DeepL-Auth-Key ' . $this->key() ),
			)
		);
		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			$this->log( 'usage request failed' );
			return new \WP_Error( 'mg_multilang_deepl_http', __( 'DeepL could not be reached.', 'mg-multilang' ) );
		}
		$data  = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		$usage = array(
			'count' => is_array( $data ) && isset( $data['character_count'] ) ? (int) $data['character_count'] : 0,
			'limit' => is_array( $data ) && isset( $data['character_limit'] ) ? (int) $data['character_limit'] : 0,
		);
		set_transient( 'mg_multilang_deepl_usage', (string) wp_json_encode( $usage ), 10 * MINUTE_IN_SECONDS );
		return $usage;
	}

	/**
	 * Logs a message without the key.
	 *
	 * @param string $message Message.
	 * @return void
	 */
	private function log( $message ) {
		if ( defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
			error_log( 'MG Multilang DeepL: ' . $this->redact( $message ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		}
	}

	/**
	 * Replaces block comments with placeholders DeepL keeps as they are.
	 *
	 * @param string $content Post content.
	 * @return array{0:string, 1:string[]} Protected HTML and the comments.
	 */
	public static function protect( $content ) {
		$kept = array();
		$html = preg_replace_callback(
			'/<!--.*?-->/s',
			static function ( $m ) use ( &$kept ) {
				$kept[] = $m[0];
				return '<mlang-keep i="' . ( count( $kept ) - 1 ) . '"></mlang-keep>';
			},
			(string) $content
		);
		return array( (string) $html, $kept );
	}

	/**
	 * Restores the block comments.
	 *
	 * @param string   $html Translated HTML.
	 * @param string[] $kept Comments from protect().
	 * @return string|\WP_Error
	 */
	public static function restore( $html, array $kept ) {
		$used = 0;
		$out  = preg_replace_callback(
			'/<mlang-keep\s+i="([0-9]{1,6})"\s*(?:\/>|>\s*<\/mlang-keep>)/',
			static function ( $m ) use ( $kept, &$used ) {
				++$used;
				return isset( $kept[ (int) $m[1] ] ) ? $kept[ (int) $m[1] ] : '';
			},
			(string) $html
		);
		if ( count( $kept ) !== $used ) {
			return new \WP_Error( 'mg_multilang_deepl_markup', __( 'DeepL changed the block markup, so the result was not saved.', 'mg-multilang' ), array( 'status' => 502 ) );
		}
		return (string) $out;
	}

	/**
	 * Machine-translates a post into a language (callers check capabilities and nonce).
	 *
	 * @param int    $source_id Source post.
	 * @param string $lang      Target language.
	 * @return array{post_id:int, billed:int, mode:string}|\WP_Error mode is draft|updated|revision.
	 */
	public function translate_post( $source_id, $lang ) {
		$source = get_post( $source_id );
		if ( ! $source ) {
			return new \WP_Error( 'mg_multilang_not_found', __( 'Post not found.', 'mg-multilang' ), array( 'status' => 404 ) );
		}
		$from                = $this->plugin->posts()->get_language( $source );
		list( $html, $kept ) = self::protect( $source->post_content );
		$result              = $this->translate_texts( array( $html, $source->post_excerpt ), $lang, $from, true );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$title = $this->translate_texts( array( $source->post_title ), $lang, $from, false );
		if ( is_wp_error( $title ) ) {
			return $title;
		}
		$content = self::restore( $result['texts'][0], $kept );
		if ( is_wp_error( $content ) ) {
			return $content;
		}
		$fields = array(
			'title'   => wp_strip_all_tags( $title['texts'][0] ),
			'content' => wp_kses_post( $content ),
			'excerpt' => wp_kses_post( $result['texts'][1] ),
		);
		$saved  = $this->plugin->xliff()->save_translation( $source, $lang, $fields );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}
		$saved['billed'] = $result['billed'] + $title['billed'];
		return $saved;
	}
}
