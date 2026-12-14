<?php
/**
 * Classic menus: one menu location per language, and a language switcher menu item.
 *
 * @package MG_Multilang
 */

namespace MG\Multilang;

defined( 'ABSPATH' ) || exit;

/**
 * Menu locations per language ("primary" for the default language, plus "primary___en",
 * "primary___de", ...) and the "#mg-multilang-switcher" menu item, which expands into one
 * link per language. Add the CSS class "mg-hide-current" to the item to hide the current
 * language, "mg-show-flags" to show flags.
 */
final class Menus {

	const SWITCHER_URL = '#mg-multilang-switcher';
	const SEPARATOR    = '___';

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
		add_action( 'after_setup_theme', array( $this, 'register_locations' ), 999 );
		add_filter( 'theme_mod_nav_menu_locations', array( $this, 'filter_locations' ) );
		add_filter( 'wp_nav_menu_objects', array( $this, 'expand_switcher' ), 10, 2 );
		add_filter( 'nav_menu_link_attributes', array( $this, 'link_attributes' ), 10, 2 );
		add_action( 'admin_head-nav-menus.php', array( $this, 'add_meta_box' ) );
	}

	/**
	 * Registers a copy of every theme location for each non-default language.
	 *
	 * @return void
	 */
	public function register_locations() {
		$default   = $this->plugin->languages()->default_code();
		$locations = get_registered_nav_menus();
		$extra     = array();
		foreach ( $locations as $location => $label ) {
			if ( false !== strpos( $location, self::SEPARATOR ) ) {
				continue;
			}
			foreach ( $this->plugin->languages()->all() as $code => $language ) {
				if ( $code === $default ) {
					continue;
				}
				/* translators: 1: menu location name, 2: language name */
				$extra[ $location . self::SEPARATOR . $code ] = sprintf( __( '%1$s (%2$s)', 'mg-multilang' ), $label, $language['name'] );
			}
		}
		if ( $extra ) {
			register_nav_menus( $extra );
		}
	}

	/**
	 * Front end: a location shows the menu assigned to its copy for the current language.
	 *
	 * @param mixed $locations Location => menu ID.
	 * @return mixed
	 */
	public function filter_locations( $locations ) {
		if ( ! is_array( $locations ) || ! $this->plugin->router()->is_frontend() ) {
			return $locations;
		}
		$lang = $this->plugin->router()->current();
		if ( $lang === $this->plugin->languages()->default_code() ) {
			return $locations;
		}
		foreach ( array_keys( $locations ) as $location ) {
			if ( false !== strpos( (string) $location, self::SEPARATOR ) ) {
				continue;
			}
			$copy = $location . self::SEPARATOR . $lang;
			if ( ! empty( $locations[ $copy ] ) ) {
				$locations[ $location ] = $locations[ $copy ];
			}
		}
		return $locations;
	}

	/**
	 * Replaces the switcher item with one item per language.
	 *
	 * @param array<int, object> $items Menu items.
	 * @param object             $args  Menu arguments.
	 * @return array<int, object>
	 */
	public function expand_switcher( $items, $args ) {
		unset( $args );
		$out = array();
		foreach ( $items as $item ) {
			if ( ! isset( $item->url ) || self::SWITCHER_URL !== $item->url ) {
				$out[] = $item;
				continue;
			}
			$classes = is_array( $item->classes ) ? $item->classes : array();
			$options = array(
				'hide_current' => in_array( 'mg-hide-current', $classes, true ),
				'show'         => in_array( 'mg-show-flags', $classes, true ) ? 'flag_name' : 'name',
			);
			foreach ( $this->plugin->switcher()->items( $options ) as $index => $lang_item ) {
				$copy                   = clone $item;
				$copy->ID               = (int) $item->ID * 100 + $index; // Unique within the menu.
				$copy->db_id            = $copy->ID;
				$copy->title            = ( 'flag_name' === $options['show'] && '' !== $lang_item['flag'] ? $lang_item['flag'] . ' ' : '' ) . $lang_item['name'];
				$copy->url              = $lang_item['url'];
				$copy->classes          = array_merge( $classes, array( 'mg-multilang-item', 'mg-multilang-item-' . $lang_item['code'] ), $lang_item['current'] ? array( 'current-lang' ) : array() );
				$copy->mg_multilang     = $lang_item;
				$copy->attr_title       = '';
				$copy->current          = false;
				$copy->menu_item_parent = $item->menu_item_parent;
				$out[]                  = $copy;
			}
			wp_enqueue_script( 'mg-multilang-switcher' );
		}
		return $out;
	}

	/**
	 * hreflang, lang and data-mg-lang on switcher menu links.
	 *
	 * @param array<string, string> $atts Attributes.
	 * @param object                $item Menu item.
	 * @return array<string, string>
	 */
	public function link_attributes( $atts, $item ) {
		if ( isset( $item->mg_multilang ) && is_array( $item->mg_multilang ) ) {
			$atts['hreflang']     = $item->mg_multilang['hreflang'];
			$atts['lang']         = $item->mg_multilang['hreflang'];
			$atts['data-mg-lang'] = $item->mg_multilang['code'];
			if ( $item->mg_multilang['current'] ) {
				$atts['aria-current'] = 'true';
			}
		}
		return $atts;
	}

	/**
	 * Adds the "Language switcher" box on Appearance > Menus.
	 *
	 * @return void
	 */
	public function add_meta_box() {
		add_meta_box( 'mg-multilang-menu-switcher', __( 'Language switcher', 'mg-multilang' ), array( $this, 'render_meta_box' ), 'nav-menus', 'side', 'low' );
	}

	/**
	 * The meta box uses the same markup as core boxes, so core's "Add to Menu" script works.
	 *
	 * @return void
	 */
	public function render_meta_box() {
		?>
		<div id="posttype-mg-multilang" class="posttypediv">
			<div id="tabs-panel-mg-multilang" class="tabs-panel tabs-panel-active">
				<ul id="mg-multilang-checklist" class="categorychecklist form-no-clear">
					<li>
						<label class="menu-item-title">
							<input type="checkbox" class="menu-item-checkbox" name="menu-item[-1][menu-item-object-id]" value="-1">
							<?php esc_html_e( 'Language switcher', 'mg-multilang' ); ?>
						</label>
						<input type="hidden" class="menu-item-type" name="menu-item[-1][menu-item-type]" value="custom">
						<input type="hidden" class="menu-item-title" name="menu-item[-1][menu-item-title]" value="<?php esc_attr_e( 'Languages', 'mg-multilang' ); ?>">
						<input type="hidden" class="menu-item-url" name="menu-item[-1][menu-item-url]" value="<?php echo esc_attr( self::SWITCHER_URL ); ?>">
					</li>
				</ul>
			</div>
			<p class="description"><?php esc_html_e( 'Expands into one link per language. CSS classes: mg-hide-current, mg-show-flags.', 'mg-multilang' ); ?></p>
			<p class="button-controls">
				<span class="add-to-menu">
					<input type="submit" class="button submit-add-to-menu right" value="<?php esc_attr_e( 'Add to Menu', 'mg-multilang' ); ?>" name="add-post-type-menu-item" id="submit-posttype-mg-multilang">
					<span class="spinner"></span>
				</span>
			</p>
		</div>
		<?php
	}
}
