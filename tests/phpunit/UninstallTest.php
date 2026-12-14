<?php
/**
 * uninstall.php removes data only when the owner opted in.
 *
 * @package MG_Multilang
 */

/**
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class UninstallTest extends MG_Multilang_TestCase {

	private function tables() {
		global $wpdb;
		return array(
			(bool) $wpdb->get_var( $wpdb->prepare( 'SELECT name FROM sqlite_master WHERE type = %s AND name = %s', 'table', $wpdb->prefix . 'mlang_groups' ) ),
			(bool) $wpdb->get_var( $wpdb->prepare( 'SELECT name FROM sqlite_master WHERE type = %s AND name = %s', 'table', $wpdb->prefix . 'mlang_strings' ) ),
		);
	}

	public function test_keeps_everything_by_default() {
		$this->post_in( 'en' );
		define( 'WP_UNINSTALL_PLUGIN', 'mg-multilang/mg-multilang.php' );
		include dirname( __DIR__, 2 ) . '/uninstall.php';
		$this->assertSame( array( true, true ), $this->tables() );
		$this->assertNotFalse( get_option( 'mg_multilang_languages' ) );
	}

	public function test_deletes_data_when_opted_in() {
		$this->plugin->settings()->update( array( 'delete_data' => true ) );
		$post = $this->post_in( 'en' );
		update_post_meta( $post, '_mg_multilang_sync_content', '1' );
		$drops = array();
		// The test framework turns DROP TABLE into DROP TEMPORARY TABLE, so record the statements.
		add_filter(
			'query',
			function ( $query ) use ( &$drops ) {
				if ( preg_match( '/^\s*DROP\b/i', $query ) ) {
					$drops[] = $query;
				}
				return $query;
			},
			1
		);
		define( 'WP_UNINSTALL_PLUGIN', 'mg-multilang/mg-multilang.php' );
		include dirname( __DIR__, 2 ) . '/uninstall.php';
		global $wpdb;
		$this->assertCount( 2, $drops );
		$this->assertStringContainsString( $wpdb->prefix . 'mlang_groups', $drops[0] );
		$this->assertStringContainsString( $wpdb->prefix . 'mlang_strings', $drops[1] );
		$this->assertFalse( get_option( 'mg_multilang_languages' ) );
		$this->assertFalse( get_option( 'mg_multilang_settings' ) );
		$this->assertSame( '', get_post_meta( $post, '_mg_multilang_sync_content', true ) );
		$this->assertSame( '0', (string) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->term_taxonomy} WHERE taxonomy = %s", 'mlang_language' ) ) );
		$this->assertNotNull( get_post( $post ), 'posts themselves are never deleted' );
	}
}
