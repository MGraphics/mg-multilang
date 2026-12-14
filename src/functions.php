<?php
/**
 * Public API for themes and other plugins.
 *
 * Every function is safe to call with the plugin inactive behind a function_exists()
 * check. Values returned as strings are raw: escape them on output (esc_html, esc_url).
 * The switcher functions return or print HTML that is already escaped.
 *
 * @package MG_Multilang
 */

defined( 'ABSPATH' ) || exit;

use MG\Multilang\Plugin;

if ( ! function_exists( 'mg_multilang' ) ) {
	/**
	 * The plugin container.
	 *
	 * @return Plugin
	 */
	function mg_multilang() {
		return Plugin::instance();
	}
}

/**
 * Current language.
 *
 * @param string $field "code" (default), "locale", "name", "hreflang" or "flag".
 * @return string Empty string when no language is configured.
 */
function mg_multilang_current_language( $field = 'code' ) {
	$code = Plugin::instance()->router()->current();
	if ( 'code' === $field ) {
		return $code;
	}
	$language = Plugin::instance()->languages()->get( $code );
	return $language && isset( $language[ $field ] ) && is_scalar( $language[ $field ] ) ? (string) $language[ $field ] : '';
}

/**
 * Default language code.
 *
 * @return string
 */
function mg_multilang_default_language() {
	return Plugin::instance()->languages()->default_code();
}

/**
 * Active languages: code => array( code, locale, name, hreflang, flag, rtl, active, order ).
 *
 * @return array<string, array<string, mixed>>
 */
function mg_multilang_languages() {
	return Plugin::instance()->languages()->all();
}

/**
 * Whether the current language is the default one.
 *
 * @return bool
 */
function mg_multilang_is_default_language() {
	return mg_multilang_current_language() === mg_multilang_default_language();
}

/**
 * Language of a post.
 *
 * @param int|WP_Post|null $post Post (default: current post).
 * @return string|null
 */
function mg_multilang_get_post_language( $post = null ) {
	$post = get_post( $post );
	return $post ? Plugin::instance()->posts()->get_language( $post ) : null;
}

/**
 * Translation of a post in a language.
 *
 * @param int|WP_Post|null $post Post (default: current post).
 * @param string|null      $lang Language (default: current language).
 * @return int|null Post ID.
 */
function mg_multilang_get_translation( $post = null, $lang = null ) {
	$post = get_post( $post );
	if ( ! $post ) {
		return null;
	}
	return Plugin::instance()->posts()->get_translation( $post, null === $lang ? mg_multilang_current_language() : (string) $lang );
}

/**
 * All translations of a post, itself included: lang => post ID.
 *
 * @param int|WP_Post|null $post Post (default: current post).
 * @return array<string, int>
 */
function mg_multilang_get_translations( $post = null ) {
	$post = get_post( $post );
	return $post ? Plugin::instance()->posts()->get_translations( $post ) : array();
}

/**
 * Translation of a term in a language.
 *
 * @param int|WP_Term $term Term.
 * @param string|null $lang Language (default: current language).
 * @return int|null Term ID.
 */
function mg_multilang_get_term_translation( $term, $lang = null ) {
	return Plugin::instance()->terms()->get_translation( $term, null === $lang ? mg_multilang_current_language() : (string) $lang );
}

/**
 * Permalink of the current-language translation of a post, falling back to the post itself.
 * Handy for hard-coded page IDs in themes (e.g. the privacy policy page).
 *
 * @param int|WP_Post $post Post in any language.
 * @param string|null $lang Language (default: current language).
 * @return string URL.
 */
function mg_multilang_translated_permalink( $post, $lang = null ) {
	$id = mg_multilang_get_translation( $post, $lang );
	return (string) get_permalink( $id ? $id : $post );
}

/**
 * Home URL of a language.
 *
 * @param string|null $lang Language (default: current language).
 * @return string
 */
function mg_multilang_home_url( $lang = null ) {
	return Plugin::instance()->links()->home_url( null === $lang ? mg_multilang_current_language() : (string) $lang );
}

/**
 * URL of the current page in a language (its translation, else that language's home).
 *
 * @param string $lang Language code.
 * @return string
 */
function mg_multilang_url( $lang ) {
	return Plugin::instance()->switcher()->url_for( (string) $lang )['url'];
}

/**
 * Switcher data for custom markup. Each item: code, name, locale, hreflang, flag, url,
 * current, translated. Escape every value on output.
 *
 * @param array<string, mixed> $args hide_current, hide_untranslated (booleans).
 * @return array<int, array<string, mixed>>
 */
function mg_multilang_switcher_items( $args = array() ) {
	return Plugin::instance()->switcher()->items( $args );
}

/**
 * Language switcher HTML (escaped).
 *
 * @param array<string, mixed> $args display (list|dropdown), show (name|code|flag|flag_name|flag_code),
 *                                   hide_current, hide_untranslated.
 * @return string
 */
function mg_multilang_switcher( $args = array() ) {
	return Plugin::instance()->switcher()->render( $args );
}

/**
 * Prints the language switcher.
 *
 * @param array<string, mixed> $args See mg_multilang_switcher().
 * @return void
 */
function mg_multilang_the_switcher( $args = array() ) {
	echo mg_multilang_switcher( $args ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in Switcher::render().
}

/**
 * Registers a translatable string (call it on every request, e.g. on "init").
 *
 * @param string $name      Unique name within the context.
 * @param string $source    Text in the default language.
 * @param string $context   Group, e.g. the theme text domain.
 * @param bool   $multiline Whether the admin field is a textarea.
 * @return void
 */
function mg_multilang_register_string( $name, $source, $context = 'theme', $multiline = false ) {
	Plugin::instance()->strings()->register_string( $name, $source, $context, $multiline );
}

/**
 * Translation of a registered string in the current language (raw: escape on output).
 *
 * @param string      $name    Name.
 * @param string      $context Context.
 * @param string|null $lang    Language (default: current language).
 * @return string
 */
function mg_multilang__( $name, $context = 'theme', $lang = null ) {
	return Plugin::instance()->strings()->translate( $name, $context, $lang );
}

if ( ! function_exists( 'mlang_register_string' ) ) {
	/**
	 * Short alias of mg_multilang_register_string().
	 *
	 * @param string $name      Name.
	 * @param string $source    Source text.
	 * @param string $context   Context.
	 * @param bool   $multiline Multiline.
	 * @return void
	 */
	function mlang_register_string( $name, $source, $context = 'theme', $multiline = false ) {
		mg_multilang_register_string( $name, $source, $context, $multiline );
	}
}

if ( ! function_exists( 'mlang__' ) ) {
	/**
	 * Short alias of mg_multilang__().
	 *
	 * @param string $name    Name.
	 * @param string $context Context.
	 * @return string
	 */
	function mlang__( $name, $context = 'theme' ) {
		return mg_multilang__( $name, $context );
	}
}

if ( ! function_exists( 'mlang_e' ) ) {
	/**
	 * Prints a translated string, HTML-escaped.
	 *
	 * @param string $name    Name.
	 * @param string $context Context.
	 * @return void
	 */
	function mlang_e( $name, $context = 'theme' ) {
		echo esc_html( mg_multilang__( $name, $context ) );
	}
}
