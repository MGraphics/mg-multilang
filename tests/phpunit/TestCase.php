<?php
/**
 * Base test case: three languages (pl default, en, de) like hbgo.app.
 *
 * @package MG_Multilang
 */

use MG\Multilang\Plugin;

/**
 * Shared helpers.
 */
abstract class MG_Multilang_TestCase extends WP_UnitTestCase {

	/**
	 * Plugin container.
	 *
	 * @var Plugin
	 */
	protected $plugin;

	public function set_up() {
		parent::set_up();
		$this->plugin = Plugin::instance();
		$this->plugin->languages()->save(
			array(
				array( 'code' => 'pl', 'locale' => 'pl_PL', 'name' => 'Polski', 'flag' => 'pl', 'order' => 0 ),
				array( 'code' => 'en', 'locale' => 'en_GB', 'name' => 'English', 'flag' => 'gb', 'order' => 1 ),
				array( 'code' => 'de', 'locale' => 'de_DE', 'name' => 'Deutsch', 'flag' => 'de', 'order' => 2 ),
			),
			'pl'
		);
		$this->plugin->settings()->reload();
		$this->plugin->posts()->forget_terms();
		$this->plugin->router()->set_context( 'frontend' );
		$this->plugin->router()->detect_language();
		add_filter( 'mg_multilang_exit_after_redirect', '__return_false' );
		$this->set_permalink_structure( '/%postname%/' );
		create_initial_taxonomies();
		$this->plugin->posts()->register_taxonomy();
	}

	public function tear_down() {
		$_SERVER['REQUEST_URI'] = '';
		unset( $_GET['lang'], $_COOKIE['mlang'], $_SERVER['HTTP_ACCEPT_LANGUAGE'], $_SERVER['HTTP_USER_AGENT'], $_SERVER['HTTP_REFERER'] );
		$this->plugin->router()->set_context( 'frontend' );
		$this->plugin->router()->detect_language();
		parent::tear_down();
	}

	/**
	 * Creates a published post in a language.
	 *
	 * @param string $lang Language.
	 * @param array  $args Post args.
	 * @return int
	 */
	protected function post_in( $lang, array $args = array() ) {
		return $this->plugin->posts()->with_pending_language(
			$lang,
			function () use ( $args ) {
				return self::factory()->post->create( $args );
			}
		);
	}

	/**
	 * Visits a front-end URL path.
	 *
	 * @param string $path Path such as /en/about/.
	 * @return void
	 */
	protected function visit( $path ) {
		$this->plugin->router()->set_context( 'frontend' );
		$this->go_to( 'http://example.org' . $path );
	}

	/**
	 * Logs in a new user with a role.
	 *
	 * @param string $role Role.
	 * @return int
	 */
	protected function login_as( $role ) {
		if ( 'anonymous' === $role ) {
			wp_set_current_user( 0 );
			return 0;
		}
		$id = self::factory()->user->create( array( 'role' => $role ) );
		wp_set_current_user( $id );
		return $id;
	}
}
