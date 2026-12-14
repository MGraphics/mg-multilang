<?php
/**
 * Role matrix for every REST route (report §3 rules 1–3): anonymous → administrator.
 *
 * @package MG_Multilang
 */

/**
 * @group security
 */
class SecurityRestTest extends MG_Multilang_TestCase {

	const ROLES = array( 'anonymous', 'subscriber', 'contributor', 'author', 'editor', 'administrator' );

	/** @var WP_REST_Server */
	private $server;

	/** @var array<string, int> */
	private $ids = array();

	public function set_up() {
		parent::set_up();
		$this->plugin->router()->set_context( 'rest' );
		global $wp_rest_server;
		$wp_rest_server = new WP_REST_Server();
		$this->server   = $wp_rest_server;
		do_action( 'rest_api_init', $this->server );

		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$this->ids['admin']   = $admin;
		$this->ids['pub']     = $this->post_in( 'pl', array( 'post_author' => $admin, 'post_title' => 'Publiczny' ) );
		$this->ids['pub_en']  = $this->post_in( 'en', array( 'post_author' => $admin, 'post_title' => 'Public EN' ) );
		$this->ids['pub_de']  = $this->post_in( 'de', array( 'post_author' => $admin, 'post_title' => 'Öffentlich' ) );
		$this->ids['draft']   = $this->post_in( 'pl', array( 'post_author' => $admin, 'post_status' => 'draft', 'post_title' => 'Szkic admina' ) );
		$this->ids['private'] = $this->post_in( 'en', array( 'post_author' => $admin, 'post_status' => 'private', 'post_title' => 'SECRET PRIVATE TITLE' ) );
		$this->plugin->posts()->link( $this->ids['draft'], $this->ids['private'] );

		$this->ids['cat']    = $this->plugin->terms()->with_pending_language( 'pl', function () { return self::factory()->category->create( array( 'name' => 'Kategoria' ) ); } );
		$this->ids['cat_en'] = $this->plugin->terms()->with_pending_language( 'en', function () { return self::factory()->category->create( array( 'name' => 'Category' ) ); } );

		add_filter( 'pre_http_request', array( $this, 'fake_deepl' ), 10, 3 );
	}

	public function tear_down() {
		remove_filter( 'pre_http_request', array( $this, 'fake_deepl' ), 10 );
		global $wp_rest_server;
		$wp_rest_server = null;
		parent::tear_down();
	}

	public function fake_deepl( $pre, $args, $url ) {
		if ( false === strpos( $url, 'deepl.com' ) ) {
			return $pre;
		}
		$body  = json_decode( $args['body'], true );
		$texts = array();
		foreach ( (array) $body['text'] as $text ) {
			$texts[] = array( 'text' => 'DE: ' . $text, 'billed_characters' => strlen( $text ) );
		}
		return array(
			'headers'  => array(),
			'body'     => wp_json_encode( array( 'translations' => $texts ) ),
			'response' => array( 'code' => 200, 'message' => 'OK' ),
			'cookies'  => array(),
		);
	}

	private function request( $method, $path, array $params = array() ) {
		$request = new WP_REST_Request( $method, '/mg-multilang/v1' . $path );
		foreach ( $params as $key => $value ) {
			$request->set_param( $key, $value );
		}
		return $this->server->dispatch( $request );
	}

	/**
	 * Route, method, params and roles that may call it.
	 *
	 * @return array<string, array{0:string,1:string,2:callable,3:string[]}>
	 */
	private function cases() {
		$ids    = $this->ids;
		$staff  = array( 'editor', 'administrator' );
		return array(
			'languages'               => array( 'GET', '/languages', array(), self::ROLES ),
			'translations of public'  => array( 'GET', '/posts/' . $ids['pub'] . '/translations', array(), self::ROLES ),
			'translations of draft'   => array( 'GET', '/posts/' . $ids['draft'] . '/translations', array(), $staff ),
			'create translation'      => array( 'POST', '/posts/' . $ids['pub'] . '/translations', array( 'lang' => 'en', 'mode' => 'duplicate' ), $staff ),
			'create deepl'            => array( 'POST', '/posts/' . $ids['pub'] . '/translations', array( 'lang' => 'de', 'mode' => 'deepl' ), $staff ),
			'set language'            => array( 'POST', '/posts/' . $ids['pub'] . '/language', array( 'lang' => 'de' ), $staff ),
			'link'                    => array( 'POST', '/posts/' . $ids['pub'] . '/link', array( 'target' => $ids['pub_en'] ), $staff ),
			'unlink'                  => array( 'DELETE', '/posts/' . $ids['draft'] . '/link', array(), $staff ),
			'candidates'              => array( 'GET', '/posts/' . $ids['pub'] . '/candidates', array( 'lang' => 'en' ), $staff ),
			'machine translate'       => array( 'POST', '/posts/' . $ids['pub'] . '/machine-translate', array( 'lang' => 'de' ), $staff ),
			'content sync'            => array( 'POST', '/posts/' . $ids['pub'] . '/sync', array( 'enabled' => true ), $staff ),
			'translation-of'          => array( 'POST', '/posts/' . $ids['pub_de'] . '/translation-of', array( 'source' => $ids['pub'], 'lang' => 'de' ), $staff ),
			'term language'           => array( 'POST', '/terms/' . $ids['cat'] . '/language', array( 'lang' => 'en' ), $staff ),
			'term link'               => array( 'POST', '/terms/' . $ids['cat'] . '/link', array( 'target' => $ids['cat_en'] ), $staff ),
			'term unlink'             => array( 'DELETE', '/terms/' . $ids['cat'] . '/link', array(), $staff ),
		);
	}

	public function test_every_route_is_in_the_matrix() {
		$routes = array_filter(
			array_keys( $this->server->get_routes() ),
			function ( $route ) {
				return 0 === strpos( $route, '/mg-multilang/v1/' );
			}
		);
		$covered = array();
		foreach ( $this->cases() as $case ) {
			$covered[] = preg_replace( '#/[0-9]+/#', '/(?P<id>[0-9]+)/', $case[1] );
		}
		foreach ( $routes as $route ) {
			$this->assertContains( '/mg-multilang/v1' === $route ? '' : substr( $route, strlen( '/mg-multilang/v1' ) ), $covered, $route . ' has no role-matrix case' );
		}
	}

	public function test_role_matrix() {
		$failures = array();
		foreach ( self::ROLES as $role ) {
			foreach ( $this->cases() as $name => $case ) {
				list( $method, $path, $params, $allowed ) = $case;
				// Each call runs on fresh fixtures so earlier calls cannot change the outcome.
				$this->reset_fixtures();
				$this->login_as( $role );
				$response = $this->request( $method, $this->rewrite_path( $path ), $this->rewrite_params( $params ) );
				$status   = $response->get_status();
				$ok       = in_array( $role, $allowed, true );
				if ( $ok && $status >= 400 ) {
					$failures[] = "$role should be allowed: $name ($status " . wp_json_encode( $response->get_data() ) . ')';
				}
				if ( ! $ok && ! in_array( $status, array( 401, 403 ), true ) ) {
					$failures[] = "$role should be denied: $name ($status)";
				}
				if ( ! $ok && 'anonymous' === $role && 401 !== $status ) {
					$failures[] = "anonymous should get 401: $name ($status)";
				}
			}
		}
		$this->assertSame( array(), $failures, implode( "\n", $failures ) );
	}

	/** @var array<string, int> */
	private $map = array();

	private function reset_fixtures() {
		$ids   = $this->ids;
		$admin = $ids['admin'];
		$fresh = array(
			'pub'     => $this->post_in( 'pl', array( 'post_author' => $admin, 'post_title' => 'Publiczny' ) ),
			'pub_en'  => $this->post_in( 'en', array( 'post_author' => $admin ) ),
			'pub_de'  => $this->post_in( 'de', array( 'post_author' => $admin ) ),
			'draft'   => $this->post_in( 'pl', array( 'post_author' => $admin, 'post_status' => 'draft' ) ),
			'private' => $this->post_in( 'en', array( 'post_author' => $admin, 'post_status' => 'private' ) ),
			'cat'     => $this->plugin->terms()->with_pending_language( 'pl', function () { return self::factory()->category->create(); } ),
			'cat_en'  => $this->plugin->terms()->with_pending_language( 'en', function () { return self::factory()->category->create(); } ),
		);
		$this->plugin->posts()->link( $fresh['draft'], $fresh['private'] );
		$this->plugin->terms()->link( $fresh['cat'], $this->plugin->terms()->with_pending_language( 'de', function () { return self::factory()->category->create(); } ) );
		$this->map = array();
		foreach ( $fresh as $key => $id ) {
			$this->map[ $ids[ $key ] ] = $id;
		}
	}

	private function rewrite_path( $path ) {
		return preg_replace_callback(
			'#/([0-9]+)/#',
			function ( $m ) {
				return '/' . ( $this->map[ (int) $m[1] ] ?? (int) $m[1] ) . '/';
			},
			$path
		);
	}

	private function rewrite_params( array $params ) {
		foreach ( array( 'target', 'source' ) as $key ) {
			if ( isset( $params[ $key ] ) ) {
				$params[ $key ] = $this->map[ $params[ $key ] ] ?? $params[ $key ];
			}
		}
		return $params;
	}

	public function test_contributor_can_translate_own_draft_but_not_link_it_to_others_posts() {
		$me    = $this->login_as( 'contributor' );
		$own   = $this->post_in( 'pl', array( 'post_author' => $me, 'post_status' => 'draft' ) );
		$other = $this->post_in( 'en', array( 'post_author' => $this->ids['admin'], 'post_status' => 'draft' ) );

		$response = $this->request( 'POST', '/posts/' . $own . '/translations', array( 'lang' => 'en', 'mode' => 'duplicate' ) );
		$this->assertSame( 201, $response->get_status(), wp_json_encode( $response->get_data() ) );

		$response = $this->request( 'POST', '/posts/' . $own . '/link', array( 'target' => $other ) );
		$this->assertSame( 403, $response->get_status() );
		$this->assertNotContains( $other, $this->plugin->posts()->get_translations( $own ) );
	}

	public function test_contributor_cannot_pull_private_post_data_into_own_draft() {
		$me      = $this->login_as( 'contributor' );
		$own     = $this->post_in( 'en', array( 'post_author' => $me, 'post_status' => 'draft' ) );
		$private = $this->post_in( 'pl', array( 'post_author' => $this->ids['admin'], 'post_status' => 'private', 'post_content' => 'TOP SECRET' ) );
		$response = $this->request( 'POST', '/posts/' . $own . '/translation-of', array( 'source' => $private, 'lang' => 'en' ) );
		$this->assertSame( 403, $response->get_status() );
		$this->assertStringNotContainsString( 'TOP SECRET', get_post( $own )->post_content );
	}

	public function test_translations_of_public_post_hide_unreadable_ones() {
		$this->login_as( 'subscriber' );
		$pub     = $this->post_in( 'pl', array( 'post_author' => $this->ids['admin'] ) );
		$private = $this->post_in( 'en', array( 'post_author' => $this->ids['admin'], 'post_status' => 'private', 'post_title' => 'SECRET PRIVATE TITLE' ) );
		$this->plugin->posts()->link( $pub, $private );
		$response = $this->request( 'GET', '/posts/' . $pub . '/translations' );
		$this->assertSame( 200, $response->get_status() );
		$data = json_decode( wp_json_encode( $response->get_data() ), true );
		$this->assertStringNotContainsString( 'SECRET PRIVATE TITLE', wp_json_encode( $data ) );
		$this->assertSame( array( 'readable' => false ), $data['translations']['en'] );
	}

	public function test_core_rest_translations_field_lists_only_readable_ids() {
		$this->login_as( 'anonymous' );
		$pub     = $this->post_in( 'pl', array( 'post_author' => $this->ids['admin'] ) );
		$private = $this->post_in( 'en', array( 'post_author' => $this->ids['admin'], 'post_status' => 'private' ) );
		$this->plugin->posts()->link( $pub, $private );
		$response = $this->server->dispatch( new WP_REST_Request( 'GET', '/wp/v2/posts/' . $pub ) );
		$data     = $response->get_data();
		$this->assertSame( 'pl', $data['lang'] );
		$this->assertArrayNotHasKey( 'en', (array) $data['translations'] );
	}

	public function test_language_taxonomy_cannot_be_assigned_through_core_rest() {
		$me   = $this->login_as( 'contributor' );
		$post = $this->post_in( 'pl', array( 'post_author' => $me, 'post_status' => 'draft' ) );
		$this->assertFalse( (bool) get_taxonomy( 'mlang_language' )->show_in_rest );
		$request = new WP_REST_Request( 'POST', '/wp/v2/posts/' . $post );
		$request->set_param( 'mlang_language', array( 1 ) );
		$request->set_param( 'lang', 'en' );
		$this->server->dispatch( $request );
		$this->assertSame( 'pl', $this->plugin->posts()->get_language( $post ) );
		$this->assertFalse( current_user_can( 'assign_term', $this->plugin->posts()->term_for( 'pl' ) ) );
	}

	public function test_args_are_validated() {
		$this->login_as( 'administrator' );
		$response = $this->request( 'POST', '/posts/' . $this->ids['pub'] . '/language', array( 'lang' => '"><script>' ) );
		$this->assertSame( 400, $response->get_status() );
		$response = $this->request( 'POST', '/posts/' . $this->ids['pub'] . '/translations', array( 'lang' => 'en', 'mode' => 'evil' ) );
		$this->assertSame( 400, $response->get_status() );
	}
}
