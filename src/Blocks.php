<?php
/**
 * Blocks: the language switcher block, per-block language visibility and
 * per-language template parts.
 *
 * @package MG_Multilang
 */

namespace MG\Multilang;

defined( 'ABSPATH' ) || exit;

/**
 * Block editor and Site Editor integration.
 *
 * - mg-multilang/language-switcher: server-rendered switcher block.
 * - mgMultilangLang: a block attribute ("" = all languages) offered in the Site Editor
 *   and the widget editors; a block with a language renders only in that language.
 * - Template parts: in language "en", a template part "header" is replaced by
 *   "header-en" when the theme or the Site Editor has one.
 */
final class Blocks {

	const ATTR = 'mgMultilangLang';

	/**
	 * Plugin container.
	 *
	 * @var Plugin
	 */
	private $plugin;

	/**
	 * Cache of template part lookups.
	 *
	 * @var array<string, bool>
	 */
	private $parts = array();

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
		add_action( 'init', array( $this, 'register_blocks' ), 20 );
		add_filter( 'register_block_type_args', array( $this, 'add_language_attribute' ), 10, 2 );
		add_filter( 'render_block', array( $this, 'filter_render' ), 10, 2 );
		add_filter( 'render_block_data', array( $this, 'swap_template_part' ), 10, 1 );
		add_action( 'enqueue_block_editor_assets', array( $this, 'enqueue_language_control' ) );
	}

	/**
	 * Registers assets and the switcher block.
	 *
	 * @return void
	 */
	public function register_blocks() {
		if ( ! wp_script_is( 'mg-multilang-switcher', 'registered' ) ) {
			$this->plugin->switcher()->register_assets();
		}
		register_block_type(
			MG_MULTILANG_DIR . '/blocks/language-switcher',
			array(
				'render_callback' => array( $this, 'render_switcher' ),
			)
		);
		wp_set_script_translations( 'mg-multilang-language-switcher-editor-script', 'mg-multilang', MG_MULTILANG_DIR . '/languages' );
	}

	/**
	 * Server render of the switcher block. Attributes are re-validated against the allowlist.
	 *
	 * @param array<string, mixed> $attributes Block attributes.
	 * @return string
	 */
	public function render_switcher( $attributes ) {
		$html = $this->plugin->switcher()->render( Switcher::sanitize_args( $attributes ) );
		if ( '' === $html ) {
			return '';
		}
		$wrapper = function_exists( 'get_block_wrapper_attributes' ) && \WP_Block_Supports::$block_to_render ? get_block_wrapper_attributes( array( 'class' => 'mg-multilang-block' ) ) : 'class="mg-multilang-block"';
		return '<div ' . $wrapper . '>' . $html . '</div>';
	}

	/**
	 * Declares the visibility attribute on every block, so server-side rendering accepts it.
	 *
	 * @param array<string, mixed> $args Block type args.
	 * @param string               $name Block name.
	 * @return array<string, mixed>
	 */
	public function add_language_attribute( $args, $name ) {
		unset( $name );
		if ( ! isset( $args['attributes'] ) || ! is_array( $args['attributes'] ) ) {
			$args['attributes'] = array();
		}
		if ( ! isset( $args['attributes'][ self::ATTR ] ) ) {
			$args['attributes'][ self::ATTR ] = array(
				'type'    => 'string',
				'default' => '',
			);
		}
		return $args;
	}

	/**
	 * Hides blocks meant for another language.
	 *
	 * @param string               $content Rendered block.
	 * @param array<string, mixed> $block   Parsed block.
	 * @return string
	 */
	public function filter_render( $content, $block ) {
		if ( empty( $block['attrs'][ self::ATTR ] ) || ! is_string( $block['attrs'][ self::ATTR ] ) ) {
			return $content;
		}
		$lang = $block['attrs'][ self::ATTR ];
		if ( ! $this->plugin->languages()->is_valid( $lang, true ) ) {
			return $content;
		}
		$router = $this->plugin->router();
		if ( ! $router->is_frontend() && ! $router->is_explicit() ) {
			return $content; // Editor previews show every block.
		}
		return $lang === $router->current() ? $content : '';
	}

	/**
	 * Uses "{slug}-{lang}" template parts in non-default languages when they exist.
	 *
	 * @param array<string, mixed> $block Parsed block.
	 * @return array<string, mixed>
	 */
	public function swap_template_part( $block ) {
		if ( ! isset( $block['blockName'] ) || 'core/template-part' !== $block['blockName'] || empty( $block['attrs']['slug'] ) || ! is_string( $block['attrs']['slug'] ) ) {
			return $block;
		}
		$router = $this->plugin->router();
		if ( ! $router->is_frontend() ) {
			return $block;
		}
		$lang = $router->current();
		if ( $lang === $this->plugin->languages()->default_code() ) {
			return $block;
		}
		$theme = isset( $block['attrs']['theme'] ) && is_string( $block['attrs']['theme'] ) ? $block['attrs']['theme'] : get_stylesheet();
		$slug  = sanitize_title( $block['attrs']['slug'] ) . '-' . $lang;
		$key   = $theme . '//' . $slug;
		if ( ! isset( $this->parts[ $key ] ) ) {
			$this->parts[ $key ] = null !== get_block_template( $key, 'wp_template_part' );
		}
		if ( $this->parts[ $key ] ) {
			$block['attrs']['slug'] = $slug;
		}
		return $block;
	}

	/**
	 * Loads the "Language" block control in the Site Editor and the widget editors.
	 *
	 * @return void
	 */
	public function enqueue_language_control() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || ! in_array( $screen->base, array( 'site-editor', 'widgets', 'customize', 'appearance_page_gutenberg-widgets' ), true ) ) {
			return;
		}
		wp_enqueue_script( 'mg-multilang-block-language', plugins_url( 'assets/js/block-language.js', MG_MULTILANG_FILE ), array( 'wp-hooks', 'wp-compose', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n' ), MG_MULTILANG_VERSION, true );
		$languages = array();
		foreach ( $this->plugin->languages()->all() as $code => $language ) {
			$languages[] = array(
				'code' => $code,
				'name' => $language['name'],
			);
		}
		wp_localize_script( 'mg-multilang-block-language', 'mgMultilangBlockLanguage', array( 'languages' => $languages ) );
		wp_set_script_translations( 'mg-multilang-block-language', 'mg-multilang', MG_MULTILANG_DIR . '/languages' );
	}
}
