<?php
/**
 * Language switcher: one renderer for the block, the widget, menus and the theme API.
 *
 * @package MG_Multilang
 */

namespace MG\Multilang;

defined( 'ABSPATH' ) || exit;

/**
 * Builds switcher items and escaped HTML.
 *
 * URLs come from home_url and stored permalinks only, never from the request URI
 * (security rule 6). Options are validated against an allowlist; nothing free-text
 * from block attributes reaches the output.
 */
final class Switcher {

	const DISPLAY = array( 'list', 'dropdown' );
	const SHOW    = array( 'name', 'code', 'flag', 'flag_name', 'flag_code' );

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
		add_action( 'init', array( $this, 'register_assets' ), 5 );
		add_action( 'widgets_init', array( $this, 'register_widget' ) );
	}

	/**
	 * Registers the switcher script and style.
	 *
	 * @return void
	 */
	public function register_assets() {
		if ( wp_script_is( 'mg-multilang-switcher', 'registered' ) ) {
			return;
		}
		wp_register_script(
			'mg-multilang-switcher',
			plugins_url( 'assets/js/switcher.js', MG_MULTILANG_FILE ),
			array(),
			MG_MULTILANG_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		wp_register_style( 'mg-multilang-switcher', plugins_url( 'assets/css/switcher.css', MG_MULTILANG_FILE ), array(), MG_MULTILANG_VERSION );
	}

	/**
	 * Registers the classic widget.
	 *
	 * @return void
	 */
	public function register_widget() {
		register_widget( Switcher_Widget::class );
	}

	/**
	 * Validates switcher options.
	 *
	 * @param array<string, mixed> $args Raw options (snake_case or block camelCase).
	 * @return array{display:string, show:string, hide_current:bool, hide_untranslated:bool}
	 */
	public static function sanitize_args( $args ) {
		$args = is_array( $args ) ? $args : array();
		$map  = array(
			'hideCurrent'      => 'hide_current',
			'hideUntranslated' => 'hide_untranslated',
		);
		foreach ( $map as $camel => $snake ) {
			if ( isset( $args[ $camel ] ) && ! isset( $args[ $snake ] ) ) {
				$args[ $snake ] = $args[ $camel ];
			}
		}
		return array(
			'display'           => isset( $args['display'] ) && in_array( $args['display'], self::DISPLAY, true ) ? $args['display'] : 'list',
			'show'              => isset( $args['show'] ) && in_array( $args['show'], self::SHOW, true ) ? $args['show'] : 'name',
			'hide_current'      => ! empty( $args['hide_current'] ) && 'false' !== $args['hide_current'],
			'hide_untranslated' => ! empty( $args['hide_untranslated'] ) && 'false' !== $args['hide_untranslated'],
		);
	}

	/**
	 * URL of the current page in a language.
	 *
	 * @param string $lang Language code.
	 * @return array{url:string, translated:bool}
	 */
	public function url_for( $lang ) {
		$posts = $this->plugin->posts();
		$links = $this->plugin->links();
		$home  = array(
			'url'        => $links->home_url( $lang ),
			'translated' => false,
		);

		if ( is_front_page() ) {
			return array(
				'url'        => $links->home_url( $lang ),
				'translated' => true,
			);
		}

		if ( is_singular() || ( is_home() && get_queried_object() instanceof \WP_Post ) ) {
			$post = get_queried_object();
			if ( ! $post instanceof \WP_Post ) {
				return $home;
			}
			if ( ! $posts->is_translated_type( $post->post_type ) ) {
				return array(
					'url'        => $links->add_language( (string) get_permalink( $post ), $lang ),
					'translated' => true,
				);
			}
			$id = $posts->get_translation( $post, $lang );
			if ( $id && $this->is_public( $id ) ) {
				return array(
					'url'        => (string) get_permalink( $id ),
					'translated' => true,
				);
			}
			return $home;
		}

		if ( is_home() ) {
			return array(
				'url'        => $links->home_url( $lang ),
				'translated' => true,
			);
		}

		if ( is_category() || is_tag() || is_tax() ) {
			$term = get_queried_object();
			if ( $term instanceof \WP_Term ) {
				if ( ! $this->plugin->terms()->is_translated_taxonomy( $term->taxonomy ) ) {
					$link = get_term_link( $term );
					return is_wp_error( $link ) ? $home : array(
						'url'        => $links->add_language( $link, $lang ),
						'translated' => true,
					);
				}
				$id = $this->plugin->terms()->get_translation( $term, $lang );
				if ( $id ) {
					$link = get_term_link( (int) $id );
					if ( ! is_wp_error( $link ) ) {
						return array(
							'url'        => $link,
							'translated' => true,
						);
					}
				}
			}
			return $home;
		}

		if ( is_post_type_archive() ) {
			$type = get_query_var( 'post_type' );
			$type = is_array( $type ) ? reset( $type ) : $type;
			// Built in the target language, so the prefix and the translated base both follow it.
			$link = is_string( $type ) ? $this->plugin->router()->with_language(
				$lang,
				static function () use ( $type ) {
					return get_post_type_archive_link( $type );
				}
			) : false;
			if ( $link ) {
				return array(
					'url'        => $links->add_language( $link, $lang ),
					'translated' => true,
				);
			}
			return $home;
		}

		if ( is_search() ) {
			return array(
				'url'        => add_query_arg( 's', rawurlencode( (string) get_search_query( false ) ), $links->home_url( $lang ) ),
				'translated' => true,
			);
		}

		return $home;
	}

	/**
	 * Whether anyone may see a post (published, not password-protected matters not).
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	private function is_public( $post_id ) {
		$post = get_post( $post_id );
		return $post && 'publish' === $post->post_status && is_post_publicly_viewable( $post );
	}

	/**
	 * Switcher items for the current page.
	 *
	 * @param array<string, mixed> $args Options, see sanitize_args().
	 * @return array<int, array<string, mixed>>
	 */
	public function items( $args = array() ) {
		$args    = self::sanitize_args( $args );
		$current = $this->plugin->router()->current();
		$items   = array();
		foreach ( $this->plugin->languages()->all() as $code => $language ) {
			$is_current = $code === $current;
			if ( $is_current && $args['hide_current'] ) {
				continue;
			}
			$target = $is_current ? array(
				'url'        => $this->url_for( $code )['url'],
				'translated' => true,
			) : $this->url_for( $code );
			if ( ! $target['translated'] && $args['hide_untranslated'] ) {
				continue;
			}
			$items[] = array(
				'code'       => $code,
				'name'       => $language['name'],
				'locale'     => $language['locale'],
				'hreflang'   => $language['hreflang'],
				'flag'       => self::flag_emoji( $language['flag'] ),
				'url'        => self::encode_brackets( $target['url'] ),
				'current'    => $is_current,
				'translated' => $target['translated'],
			);
		}
		/**
		 * Filters the switcher items.
		 *
		 * @param array $items Items.
		 * @param array $args  Options.
		 */
		return (array) apply_filters( 'mg_multilang_switcher_items', $items, $args );
	}

	/**
	 * Escaped switcher HTML.
	 *
	 * @param array<string, mixed> $args Options, see sanitize_args().
	 * @return string
	 */
	public function render( $args = array() ) {
		$args  = self::sanitize_args( $args );
		$items = $this->items( $args );
		if ( ! $items ) {
			return '';
		}
		wp_enqueue_script( 'mg-multilang-switcher' );
		wp_enqueue_style( 'mg-multilang-switcher' );

		$list = '<ul class="mg-multilang-switcher__list">';
		foreach ( $items as $item ) {
			$list .= '<li class="' . esc_attr( 'mg-multilang-switcher__item' . ( $item['current'] ? ' is-current' : '' ) . ( $item['translated'] ? '' : ' is-untranslated' ) ) . '">';
			$list .= '<a class="mg-multilang-switcher__link" href="' . esc_url( $item['url'] ) . '" hreflang="' . esc_attr( $item['hreflang'] ) . '" lang="' . esc_attr( $item['hreflang'] ) . '" data-mg-lang="' . esc_attr( $item['code'] ) . '"' . ( $item['current'] ? ' aria-current="true"' : '' ) . '>';
			$list .= $this->label( $item, $args['show'] );
			$list .= '</a></li>';
		}
		$list .= '</ul>';

		$label = esc_attr__( 'Language', 'mg-multilang' );
		if ( 'dropdown' === $args['display'] ) {
			$current = null;
			foreach ( $this->items( array_merge( $args, array( 'hide_current' => false ) ) ) as $item ) {
				if ( $item['current'] ) {
					$current = $item;
				}
			}
			$summary = $current ? $this->label( $current, $args['show'] ) : esc_html__( 'Language', 'mg-multilang' );
			return '<nav class="mg-multilang-switcher mg-multilang-switcher--dropdown" aria-label="' . $label . '"><details><summary class="mg-multilang-switcher__toggle">' . $summary . '</summary>' . $list . '</details></nav>';
		}
		return '<nav class="mg-multilang-switcher mg-multilang-switcher--list" aria-label="' . $label . '">' . $list . '</nav>';
	}

	/**
	 * Escaped label of one item.
	 *
	 * @param array<string, mixed> $item Item.
	 * @param string               $show What to show.
	 * @return string
	 */
	private function label( array $item, $show ) {
		$flag = '' !== $item['flag'] ? '<span class="mg-multilang-switcher__flag" aria-hidden="true">' . esc_html( $item['flag'] ) . '</span>' : '';
		$name = '<span class="mg-multilang-switcher__name">' . esc_html( $item['name'] ) . '</span>';
		$code = '<span class="mg-multilang-switcher__code" aria-label="' . esc_attr( $item['name'] ) . '">' . esc_html( strtoupper( $item['code'] ) ) . '</span>';
		switch ( $show ) {
			case 'code':
				return $code;
			case 'flag':
				return '' !== $flag ? $flag . '<span class="screen-reader-text">' . esc_html( $item['name'] ) . '</span>' : $code;
			case 'flag_name':
				return $flag . $name;
			case 'flag_code':
				return $flag . $code;
			default:
				return $name;
		}
	}

	/**
	 * Flag emoji for an ISO 3166 country code.
	 *
	 * @param string $country Two-letter code.
	 * @return string
	 */
	public static function flag_emoji( $country ) {
		if ( ! is_string( $country ) || ! preg_match( '/^[a-z]{2}$/', $country ) ) {
			return '';
		}
		$out = '';
		foreach ( str_split( strtoupper( $country ) ) as $char ) {
			$out .= (string) mb_chr( 127397 + ord( $char ), 'UTF-8' );
		}
		return $out;
	}

	/**
	 * Encodes square brackets so no URL can ever be read as a shortcode.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	public static function encode_brackets( $url ) {
		return str_replace( array( '[', ']' ), array( '%5B', '%5D' ), (string) $url );
	}
}
