<?php
/**
 * Plugin container: creates the components once and wires their hooks.
 *
 * @package MG_Multilang
 */

namespace MG\Multilang;

defined( 'ABSPATH' ) || exit;

/**
 * Main plugin object.
 */
final class Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var Plugin|null
	 */
	private static $instance = null;

	/**
	 * Components, keyed by name.
	 *
	 * @var array<string, object>
	 */
	private $components = array();

	/**
	 * Whether boot() already ran.
	 *
	 * @var bool
	 */
	private $booted = false;

	/**
	 * Returns the plugin instance.
	 *
	 * @return Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Component classes, keyed by name. Order matters for hook registration.
	 *
	 * @return array<string, string>
	 */
	private function component_classes() {
		return array(
			'languages'   => Languages::class,
			'settings'    => Settings::class,
			'groups'      => Groups::class,
			'posts'       => Posts::class,
			'terms'       => Terms::class,
			'router'      => Router::class,
			'links'       => Links::class,
			'query'       => Query::class,
			'detect'      => Detect::class,
			'switcher'    => Switcher::class,
			'seo'         => Seo::class,
			'sitemaps'    => Sitemaps::class,
			'strings'     => Strings::class,
			'menus'       => Menus::class,
			'blocks'      => Blocks::class,
			'slugs'       => Slugs::class,
			'sync'        => Sync::class,
			'media'       => Media::class,
			'deepl'       => DeepL::class,
			'xliff'       => Xliff::class,
			'rest'        => Rest::class,
			'seo_plugins' => Integrations\Seo_Plugins::class,
			'admin'       => Admin\Admin::class,
		);
	}

	/**
	 * Returns a component.
	 *
	 * @param string $name Component name.
	 * @return object
	 */
	public function get( $name ) {
		if ( ! isset( $this->components[ $name ] ) ) {
			$classes = $this->component_classes();
			if ( ! isset( $classes[ $name ] ) ) {
				throw new \InvalidArgumentException( 'Unknown component.' );
			}
			$class                     = $classes[ $name ];
			$this->components[ $name ] = new $class( $this );
		}
		return $this->components[ $name ];
	}

	/**
	 * Languages registry.
	 *
	 * @return Languages
	 */
	public function languages() {
		return $this->get( 'languages' );
	}

	/**
	 * Settings.
	 *
	 * @return Settings
	 */
	public function settings() {
		return $this->get( 'settings' );
	}

	/**
	 * Translation groups store.
	 *
	 * @return Groups
	 */
	public function groups() {
		return $this->get( 'groups' );
	}

	/**
	 * Post language model.
	 *
	 * @return Posts
	 */
	public function posts() {
		return $this->get( 'posts' );
	}

	/**
	 * Term language model.
	 *
	 * @return Terms
	 */
	public function terms() {
		return $this->get( 'terms' );
	}

	/**
	 * Request language router.
	 *
	 * @return Router
	 */
	public function router() {
		return $this->get( 'router' );
	}

	/**
	 * Link builder.
	 *
	 * @return Links
	 */
	public function links() {
		return $this->get( 'links' );
	}

	/**
	 * Language switcher.
	 *
	 * @return Switcher
	 */
	public function switcher() {
		return $this->get( 'switcher' );
	}

	/**
	 * String translation.
	 *
	 * @return Strings
	 */
	public function strings() {
		return $this->get( 'strings' );
	}

	/**
	 * Duplicate and sync.
	 *
	 * @return Sync
	 */
	public function sync() {
		return $this->get( 'sync' );
	}

	/**
	 * DeepL client.
	 *
	 * @return DeepL
	 */
	public function deepl() {
		return $this->get( 'deepl' );
	}

	/**
	 * XLIFF import and export.
	 *
	 * @return Xliff
	 */
	public function xliff() {
		return $this->get( 'xliff' );
	}

	/**
	 * Translated and shared slugs.
	 *
	 * @return Slugs
	 */
	public function slugs() {
		return $this->get( 'slugs' );
	}

	/**
	 * Media translation.
	 *
	 * @return Media
	 */
	public function media() {
		return $this->get( 'media' );
	}

	/**
	 * Registers every component's hooks once.
	 *
	 * @return void
	 */
	public function boot() {
		if ( $this->booted ) {
			return;
		}
		$this->booted = true;

		Install::maybe_upgrade();

		if ( class_exists( __NAMESPACE__ . '\\Updater', false ) ) {
			( new Updater() )->register(); // Only in the GitHub build.
		}

		foreach ( array_keys( $this->component_classes() ) as $name ) {
			$component = $this->get( $name );
			if ( method_exists( $component, 'register' ) ) {
				$component->register();
			}
		}

		add_action( 'init', array( $this, 'load_textdomain' ), 1 );

		if ( defined( 'WP_CLI' ) && WP_CLI && class_exists( 'WP_CLI' ) ) {
			\WP_CLI::add_command( 'mlang', new Cli( $this ) );
		}
	}

	/**
	 * Loads the plugin's own translations (admin UI in Polish and English).
	 *
	 * @return void
	 */
	public function load_textdomain() {
		load_plugin_textdomain( 'mg-multilang', false, dirname( plugin_basename( MG_MULTILANG_FILE ) ) . '/languages' );
	}
}
