<?php
/**
 * Translation groups: which objects translate each other, in our own table.
 *
 * @package MG_Multilang
 */

namespace MG\Multilang;

defined( 'ABSPATH' ) || exit;

/**
 * Table-backed store of object languages and translation groups.
 *
 * One row per object: (group_id, object_type, object_id, lang). Invariants,
 * enforced by unique keys and by this class:
 * - an object belongs to exactly one group;
 * - a group holds at most one object per language.
 *
 * Only integers and validated language codes are stored; nothing is serialized.
 */
final class Groups {

	const TYPES       = array( 'post', 'term' );
	const CACHE_GROUP = 'mg_multilang';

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
	 * Object cache key.
	 *
	 * @param string $type Object type.
	 * @param int    $id   Object ID.
	 * @return string
	 */
	private static function key( $type, $id ) {
		return $type . ':' . $id;
	}

	/**
	 * Clears the cached rows of an object and of its whole group.
	 *
	 * @param string $type Object type.
	 * @param int    $id   Object ID.
	 * @return void
	 */
	private function flush( $type, $id ) {
		$row = $this->row( $type, $id );
		wp_cache_delete( self::key( $type, $id ), self::CACHE_GROUP );
		if ( $row ) {
			foreach ( $this->group_rows( $type, (int) $row['group_id'] ) as $member ) {
				wp_cache_delete( self::key( $type, (int) $member['object_id'] ), self::CACHE_GROUP );
			}
			wp_cache_delete( 'group:' . $type . ':' . $row['group_id'], self::CACHE_GROUP );
		}
	}

	/**
	 * The row of one object.
	 *
	 * @param string $type Object type.
	 * @param int    $id   Object ID.
	 * @return array{group_id:int, object_id:int, lang:string}|null
	 */
	public function row( $type, $id ) {
		$id = (int) $id;
		if ( $id <= 0 || ! in_array( $type, self::TYPES, true ) ) {
			return null;
		}
		$cached = wp_cache_get( self::key( $type, $id ), self::CACHE_GROUP );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		if ( 'none' === $cached ) {
			return null;
		}
		global $wpdb;
		$table = Install::groups_table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- own table, cached below.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT group_id, object_id, lang FROM {$table} WHERE object_type = %s AND object_id = %d", $type, $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( ! is_array( $row ) ) {
			wp_cache_set( self::key( $type, $id ), 'none', self::CACHE_GROUP );
			return null;
		}
		$row = array(
			'group_id'  => (int) $row['group_id'],
			'object_id' => (int) $row['object_id'],
			'lang'      => (string) $row['lang'],
		);
		wp_cache_set( self::key( $type, $id ), $row, self::CACHE_GROUP );
		return $row;
	}

	/**
	 * Rows of one group.
	 *
	 * @param string $type     Object type.
	 * @param int    $group_id Group ID.
	 * @return array<int, array{object_id:int, lang:string}>
	 */
	private function group_rows( $type, $group_id ) {
		$cache_key = 'group:' . $type . ':' . $group_id;
		$cached    = wp_cache_get( $cache_key, self::CACHE_GROUP );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		global $wpdb;
		$table = Install::groups_table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT object_id, lang FROM {$table} WHERE object_type = %s AND group_id = %d", $type, $group_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$out  = array();
		foreach ( (array) $rows as $row ) {
			$out[] = array(
				'object_id' => (int) $row['object_id'],
				'lang'      => (string) $row['lang'],
			);
		}
		wp_cache_set( $cache_key, $out, self::CACHE_GROUP );
		return $out;
	}

	/**
	 * A group ID no current row uses. The unique key (group_id, object_type, lang)
	 * makes a concurrent duplicate fail, and the callers retry.
	 *
	 * @return int
	 */
	private function next_group_id() {
		global $wpdb;
		$table = Install::groups_table();
		return 1 + (int) $wpdb->get_var( "SELECT MAX(group_id) FROM {$table}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Language of an object.
	 *
	 * @param string $type Object type.
	 * @param int    $id   Object ID.
	 * @return string|null
	 */
	public function get_language( $type, $id ) {
		$row = $this->row( $type, $id );
		return $row ? $row['lang'] : null;
	}

	/**
	 * Group ID of an object.
	 *
	 * @param string $type Object type.
	 * @param int    $id   Object ID.
	 * @return int|null
	 */
	public function get_group_id( $type, $id ) {
		$row = $this->row( $type, $id );
		return $row ? $row['group_id'] : null;
	}

	/**
	 * Translations of an object, the object itself included: lang => object ID.
	 *
	 * @param string $type Object type.
	 * @param int    $id   Object ID.
	 * @return array<string, int>
	 */
	public function get_translations( $type, $id ) {
		$row = $this->row( $type, $id );
		if ( ! $row ) {
			return array();
		}
		$out = array();
		foreach ( $this->group_rows( $type, $row['group_id'] ) as $member ) {
			$out[ $member['lang'] ] = $member['object_id'];
		}
		return $out;
	}

	/**
	 * Members of a group: lang => object ID.
	 *
	 * @param string $type     Object type.
	 * @param int    $group_id Group ID.
	 * @return array<string, int>
	 */
	public function get_group( $type, $group_id ) {
		$out = array();
		foreach ( $this->group_rows( $type, (int) $group_id ) as $member ) {
			$out[ $member['lang'] ] = $member['object_id'];
		}
		return $out;
	}

	/**
	 * Sets the language of an object. A new object starts in its own group.
	 *
	 * @param string $type Object type.
	 * @param int    $id   Object ID.
	 * @param string $lang Language code (must be configured).
	 * @return true|\WP_Error
	 */
	public function set_language( $type, $id, $lang ) {
		$id = (int) $id;
		if ( $id <= 0 || ! in_array( $type, self::TYPES, true ) ) {
			return new \WP_Error( 'mg_multilang_invalid_object', __( 'Invalid object.', 'mg-multilang' ) );
		}
		if ( ! $this->plugin->languages()->is_valid( $lang, true ) ) {
			return new \WP_Error( 'mg_multilang_invalid_language', __( 'Unknown language.', 'mg-multilang' ) );
		}
		global $wpdb;
		$table = Install::groups_table();
		$row   = $this->row( $type, $id );

		if ( $row ) {
			if ( $row['lang'] === $lang ) {
				return true;
			}
			$translations = $this->get_translations( $type, $id );
			if ( isset( $translations[ $lang ] ) && $translations[ $lang ] !== $id ) {
				return new \WP_Error( 'mg_multilang_language_taken', __( 'Another translation in this group already uses that language.', 'mg-multilang' ) );
			}
			$this->flush( $type, $id );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->update(
				$table,
				array( 'lang' => $lang ),
				array(
					'object_type' => $type,
					'object_id'   => $id,
				),
				array( '%s' ),
				array( '%s', '%d' )
			);
			$this->flush( $type, $id );
			return true;
		}

		$inserted = false;
		for ( $attempt = 0; $attempt < 3 && ! $inserted; $attempt++ ) {
			$suppress = $wpdb->suppress_errors( true );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$inserted = (bool) $wpdb->insert(
				$table,
				array(
					'group_id'    => $this->next_group_id(),
					'object_type' => $type,
					'object_id'   => $id,
					'lang'        => $lang,
				),
				array( '%d', '%s', '%d', '%s' )
			);
			$wpdb->suppress_errors( $suppress );
			if ( ! $inserted && $this->row( $type, $id ) ) {
				// A concurrent request stored this object meanwhile.
				wp_cache_delete( self::key( $type, $id ), self::CACHE_GROUP );
				return $this->set_language( $type, $id, $lang );
			}
		}
		if ( ! $inserted ) {
			return new \WP_Error( 'mg_multilang_db', __( 'The language could not be saved.', 'mg-multilang' ) );
		}
		$this->flush( $type, $id );
		return true;
	}

	/**
	 * Links $other into the group of $id. Both need a language; languages must not collide.
	 *
	 * If $other already belongs to a group with other members, it leaves that group alone.
	 *
	 * @param string $type  Object type.
	 * @param int    $id    Object whose group is kept.
	 * @param int    $other Object to add.
	 * @return true|\WP_Error
	 */
	public function link( $type, $id, $other ) {
		$id    = (int) $id;
		$other = (int) $other;
		$row_a = $this->row( $type, $id );
		$row_b = $this->row( $type, $other );
		if ( ! $row_a || ! $row_b ) {
			return new \WP_Error( 'mg_multilang_no_language', __( 'Both objects need a language before they can be linked.', 'mg-multilang' ) );
		}
		if ( $id === $other ) {
			return new \WP_Error( 'mg_multilang_same_object', __( 'An object cannot be its own translation.', 'mg-multilang' ) );
		}
		if ( $row_a['group_id'] === $row_b['group_id'] ) {
			return true;
		}
		$translations = $this->get_translations( $type, $id );
		if ( isset( $translations[ $row_b['lang'] ] ) ) {
			return new \WP_Error( 'mg_multilang_language_taken', __( 'This group already has a translation in that language.', 'mg-multilang' ) );
		}
		$this->flush( $type, $id );
		$this->flush( $type, $other );
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->update(
			Install::groups_table(),
			array( 'group_id' => $row_a['group_id'] ),
			array(
				'object_type' => $type,
				'object_id'   => $other,
			),
			array( '%d' ),
			array( '%s', '%d' )
		);
		$this->flush( $type, $id );
		$this->flush( $type, $other );

		/**
		 * Fires after two objects were linked as translations.
		 *
		 * @param string $type  Object type.
		 * @param int    $id    Object whose group was kept.
		 * @param int    $other Object that joined.
		 */
		do_action( 'mg_multilang_linked', $type, $id, $other );
		return true;
	}

	/**
	 * Removes an object from its group; it keeps its language in a group of its own.
	 *
	 * @param string $type Object type.
	 * @param int    $id   Object ID.
	 * @return true|\WP_Error
	 */
	public function unlink( $type, $id ) {
		$row = $this->row( $type, $id );
		if ( ! $row ) {
			return new \WP_Error( 'mg_multilang_no_language', __( 'This object has no language.', 'mg-multilang' ) );
		}
		$members = $this->get_translations( $type, $id );
		if ( count( $members ) <= 1 ) {
			return true;
		}
		$this->flush( $type, $id );
		global $wpdb;
		$moved = false;
		for ( $attempt = 0; $attempt < 3 && ! $moved; $attempt++ ) {
			$suppress = $wpdb->suppress_errors( true );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$moved = (bool) $wpdb->update(
				Install::groups_table(),
				array( 'group_id' => $this->next_group_id() ),
				array(
					'object_type' => $type,
					'object_id'   => (int) $id,
				),
				array( '%d' ),
				array( '%s', '%d' )
			);
			$wpdb->suppress_errors( $suppress );
		}
		wp_cache_delete( 'group:' . $type . ':' . $row['group_id'], self::CACHE_GROUP );
		foreach ( $members as $member_id ) {
			wp_cache_delete( self::key( $type, $member_id ), self::CACHE_GROUP );
		}
		$this->flush( $type, $id );
		return true;
	}

	/**
	 * Forgets an object (when it is deleted). The rest of its group stays linked.
	 *
	 * @param string $type Object type.
	 * @param int    $id   Object ID.
	 * @return void
	 */
	public function delete( $type, $id ) {
		$row = $this->row( $type, $id );
		if ( ! $row ) {
			return;
		}
		$members = $this->get_translations( $type, $id );
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->delete(
			Install::groups_table(),
			array(
				'object_type' => $type,
				'object_id'   => (int) $id,
			),
			array( '%s', '%d' )
		);
		wp_cache_delete( 'group:' . $type . ':' . $row['group_id'], self::CACHE_GROUP );
		foreach ( $members as $member_id ) {
			wp_cache_delete( self::key( $type, $member_id ), self::CACHE_GROUP );
		}
	}

	/**
	 * Object IDs of a type with the given language (used by sitemaps of SEO plugins).
	 *
	 * @param string $type Object type.
	 * @param string $lang Language code.
	 * @return string SQL sub-select returning object IDs, safe to embed.
	 */
	public function ids_subquery( $type, $lang ) {
		global $wpdb;
		$table = Install::groups_table();
		return $wpdb->prepare( "SELECT object_id FROM {$table} WHERE object_type = %s AND lang = %s", $type, $lang ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Counts rows per language (for the admin overview).
	 *
	 * @param string $type Object type.
	 * @return array<string, int>
	 */
	public function count_by_language( $type ) {
		global $wpdb;
		$table = Install::groups_table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT lang, COUNT(*) AS n FROM {$table} WHERE object_type = %s GROUP BY lang", $type ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$out  = array();
		foreach ( (array) $rows as $row ) {
			$out[ (string) $row['lang'] ] = (int) $row['n'];
		}
		return $out;
	}
}
