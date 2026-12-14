<?php
/**
 * Media translation: per-language alternative text, caption and title on one attachment.
 *
 * @package MG_Multilang
 */

namespace MG\Multilang;

defined( 'ABSPATH' ) || exit;

/**
 * Stores translations as attachment meta _mg_multilang_{field}_{lang} (plain strings)
 * and applies them on the front end.
 */
final class Media {

	const FIELDS = array( 'alt', 'caption', 'title' );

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
	public function register() {
		add_filter( 'attachment_fields_to_edit', array( $this, 'fields_to_edit' ), 10, 2 );
		add_filter( 'attachment_fields_to_save', array( $this, 'fields_to_save' ), 10, 2 );
		add_filter( 'wp_get_attachment_image_attributes', array( $this, 'image_attributes' ), 10, 2 );
		add_filter( 'wp_get_attachment_caption', array( $this, 'caption' ), 10, 2 );
		add_filter( 'the_title', array( $this, 'title' ), 10, 2 );
		add_filter( 'render_block_core/image', array( $this, 'image_block' ), 10, 2 );
	}

	/**
	 * Whether media translation is on.
	 *
	 * @return bool
	 */
	private function enabled() {
		return (bool) $this->plugin->settings()->get( 'media' );
	}

	/**
	 * Meta key.
	 *
	 * @param string $field Field.
	 * @param string $lang  Language.
	 * @return string
	 */
	public static function meta_key( $field, $lang ) {
		return '_mg_multilang_' . $field . '_' . $lang;
	}

	/**
	 * Translation of a field in a language, '' when none.
	 *
	 * @param int    $attachment_id Attachment.
	 * @param string $field         alt|caption|title.
	 * @param string $lang          Language.
	 * @return string
	 */
	public function get( $attachment_id, $field, $lang ) {
		$value = get_post_meta( (int) $attachment_id, self::meta_key( $field, $lang ), true );
		return is_string( $value ) ? $value : '';
	}

	/**
	 * Language to apply on the front end, or null for the default language.
	 *
	 * @return string|null
	 */
	private function front_language() {
		if ( ! $this->enabled() || ! $this->plugin->router()->is_frontend() ) {
			return null;
		}
		$lang = $this->plugin->router()->current();
		return $lang === $this->plugin->languages()->default_code() ? null : $lang;
	}

	/**
	 * Fields in the media modal and on the attachment screen.
	 *
	 * @param array<string, mixed> $fields Fields.
	 * @param \WP_Post             $post   Attachment.
	 * @return array<string, mixed>
	 */
	public function fields_to_edit( $fields, $post ) {
		if ( ! $this->enabled() || ! current_user_can( 'edit_post', $post->ID ) ) {
			return $fields;
		}
		$labels = array(
			'alt'     => __( 'Alternative text', 'mg-multilang' ),
			'caption' => __( 'Caption', 'mg-multilang' ),
			'title'   => __( 'Title', 'mg-multilang' ),
		);
		foreach ( $this->plugin->languages()->all() as $code => $language ) {
			if ( $code === $this->plugin->languages()->default_code() ) {
				continue;
			}
			foreach ( self::FIELDS as $field ) {
				$fields[ 'mg_multilang_' . $field . '_' . $code ] = array(
					'label' => $labels[ $field ] . ' (' . $language['name'] . ')',
					'input' => 'text',
					'value' => $this->get( $post->ID, $field, $code ),
				);
			}
		}
		return $fields;
	}

	/**
	 * Saves the fields (core checked the nonce; we check edit_post again).
	 *
	 * @param array<string, mixed> $post       Attachment data.
	 * @param array<string, mixed> $attachment Submitted fields.
	 * @return array<string, mixed>
	 */
	public function fields_to_save( $post, $attachment ) {
		$id = isset( $post['ID'] ) ? (int) $post['ID'] : 0;
		if ( ! $this->enabled() || ! $id || ! current_user_can( 'edit_post', $id ) || ! is_array( $attachment ) ) {
			return $post;
		}
		foreach ( $this->plugin->languages()->codes() as $code ) {
			foreach ( self::FIELDS as $field ) {
				$key = 'mg_multilang_' . $field . '_' . $code;
				if ( ! isset( $attachment[ $key ] ) || ! is_scalar( $attachment[ $key ] ) ) {
					continue;
				}
				$value = sanitize_text_field( (string) $attachment[ $key ] );
				if ( '' === $value ) {
					delete_post_meta( $id, self::meta_key( $field, $code ) );
				} else {
					update_post_meta( $id, self::meta_key( $field, $code ), wp_slash( $value ) );
				}
			}
		}
		return $post;
	}

	/**
	 * Alternative text of images output by wp_get_attachment_image().
	 *
	 * @param array<string, string> $attr       Attributes.
	 * @param \WP_Post              $attachment Attachment.
	 * @return array<string, string>
	 */
	public function image_attributes( $attr, $attachment ) {
		$lang = $this->front_language();
		if ( $lang ) {
			$alt = $this->get( $attachment->ID, 'alt', $lang );
			if ( '' !== $alt ) {
				$attr['alt'] = $alt;
			}
		}
		return $attr;
	}

	/**
	 * Caption.
	 *
	 * @param string $caption Caption.
	 * @param int    $post_id Attachment.
	 * @return string
	 */
	public function caption( $caption, $post_id ) {
		$lang = $this->front_language();
		if ( $lang ) {
			$value = $this->get( (int) $post_id, 'caption', $lang );
			return '' !== $value ? $value : $caption;
		}
		return $caption;
	}

	/**
	 * Attachment title.
	 *
	 * @param string $title Title.
	 * @param int    $id    Post ID.
	 * @return string
	 */
	public function title( $title, $id = 0 ) {
		$lang = $this->front_language();
		if ( $lang && $id && 'attachment' === get_post_type( (int) $id ) ) {
			$value = $this->get( (int) $id, 'title', $lang );
			return '' !== $value ? esc_html( $value ) : $title;
		}
		return $title;
	}

	/**
	 * Image blocks that still carry the default alternative text get the translated one.
	 * The markup is rewritten with WP_HTML_Tag_Processor, never with regular expressions.
	 *
	 * @param string               $content Block HTML.
	 * @param array<string, mixed> $block   Block.
	 * @return string
	 */
	public function image_block( $content, $block ) {
		$lang = $this->front_language();
		$id   = isset( $block['attrs']['id'] ) ? (int) $block['attrs']['id'] : 0;
		if ( ! $lang || ! $id || ! class_exists( 'WP_HTML_Tag_Processor' ) ) {
			return $content;
		}
		$alt = $this->get( $id, 'alt', $lang );
		if ( '' === $alt ) {
			return $content;
		}
		$default   = (string) get_post_meta( $id, '_wp_attachment_image_alt', true );
		$processor = new \WP_HTML_Tag_Processor( $content );
		if ( $processor->next_tag( 'img' ) ) {
			$current = (string) $processor->get_attribute( 'alt' );
			if ( '' === $current || $current === $default ) {
				$processor->set_attribute( 'alt', $alt );
				return $processor->get_updated_html();
			}
		}
		return $content;
	}
}
