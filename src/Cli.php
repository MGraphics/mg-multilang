<?php
/**
 * WP-CLI commands: wp mlang …
 *
 * @package MG_Multilang
 */

namespace MG\Multilang;

defined( 'ABSPATH' ) || exit;

/**
 * Manages languages, translations, strings, XLIFF and DeepL from the command line.
 *
 * WP-CLI runs with full site access, like an administrator. Files are read and written
 * only at the paths given on the command line.
 */
final class Cli {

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
	 * Stops with an error (separate method so tests can catch it).
	 *
	 * @param string|\WP_Error $error Error.
	 * @return never
	 */
	private function fail( $error ) {
		\WP_CLI::error( is_wp_error( $error ) ? $error->get_error_message() : (string) $error );
		throw new \RuntimeException( 'unreachable' ); // @codeCoverageIgnore
	}

	/**
	 * Lists, adds, updates or removes languages.
	 *
	 * ## OPTIONS
	 *
	 * <action>
	 * : list, add, update, delete or default.
	 *
	 * [<code>]
	 * : Language code (URL prefix), e.g. en.
	 *
	 * [--locale=<locale>]
	 * : WordPress locale, e.g. en_GB.
	 *
	 * [--name=<name>]
	 * : Display name.
	 *
	 * [--flag=<flag>]
	 * : Two-letter country code of the flag.
	 *
	 * [--hreflang=<hreflang>]
	 * : hreflang value (defaults to the code).
	 *
	 * [--order=<order>]
	 * : Sort order.
	 *
	 * [--rtl]
	 * : Right-to-left script.
	 *
	 * [--inactive]
	 * : Add or keep the language hidden on the site.
	 *
	 * [--default]
	 * : Make it the default language.
	 *
	 * [--format=<format>]
	 * : table, json, csv or yaml.
	 * ---
	 * default: table
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp mlang lang add pl --locale=pl_PL --name=Polski --flag=pl --default
	 *     wp mlang lang add en --locale=en_GB --name=English --flag=gb
	 *     wp mlang lang list
	 *
	 * @param string[]             $args       Positional.
	 * @param array<string, mixed> $assoc_args Options.
	 * @return void
	 */
	public function lang( $args, $assoc_args ) {
		$action    = $args[0] ?? 'list';
		$code      = isset( $args[1] ) ? strtolower( (string) $args[1] ) : '';
		$languages = $this->plugin->languages();
		$all       = $languages->all( true );
		$default   = $languages->default_code();
		switch ( $action ) {
			case 'list':
				$rows   = array();
				$counts = $this->plugin->groups()->count_by_language( 'post' );
				foreach ( $all as $c => $l ) {
					$rows[] = array(
						'code'    => $c,
						'locale'  => $l['locale'],
						'name'    => $l['name'],
						'default' => $c === $default ? 'yes' : '',
						'active'  => $l['active'] ? 'yes' : 'no',
						'posts'   => (int) ( $counts[ $c ] ?? 0 ),
					);
				}
				\WP_CLI\Utils\format_items( (string) ( $assoc_args['format'] ?? 'table' ), $rows, array( 'code', 'locale', 'name', 'default', 'active', 'posts' ) );
				return;
			case 'add':
			case 'update':
				if ( 'add' === $action && isset( $all[ $code ] ) ) {
					$this->fail( sprintf( 'Language %s exists; use "update".', $code ) );
				}
				if ( 'update' === $action && ! isset( $all[ $code ] ) ) {
					$this->fail( sprintf( 'Unknown language %s.', $code ) );
				}
				$base  = $all[ $code ] ?? array();
				$data  = array(
					'code'     => $code,
					'locale'   => $assoc_args['locale'] ?? ( $base['locale'] ?? '' ),
					'name'     => $assoc_args['name'] ?? ( $base['name'] ?? '' ),
					'flag'     => $assoc_args['flag'] ?? ( $base['flag'] ?? '' ),
					'hreflang' => $assoc_args['hreflang'] ?? ( $base['hreflang'] ?? '' ),
					'order'    => isset( $assoc_args['order'] ) ? (int) $assoc_args['order'] : ( $base['order'] ?? count( $all ) ),
					'rtl'      => isset( $assoc_args['rtl'] ) ? true : ( $base['rtl'] ?? false ),
					'active'   => isset( $assoc_args['inactive'] ) ? false : ( 'add' === $action ? true : ( $base['active'] ?? true ) ),
				);
				$clean = Languages::sanitize_language( $data );
				if ( is_wp_error( $clean ) ) {
					$this->fail( $clean );
				}
				$all[ $clean['code'] ] = $clean;
				$new_default           = ! empty( $assoc_args['default'] ) || '' === $default ? $clean['code'] : $default;
				$saved                 = $languages->save( $all, $new_default );
				if ( is_wp_error( $saved ) ) {
					$this->fail( $saved );
				}
				if ( $new_default !== $default ) {
					Install::assign_defaults( $this->plugin );
				}
				\WP_CLI::success( sprintf( 'Language %s saved.', $clean['code'] ) );
				return;
			case 'default':
				if ( ! isset( $all[ $code ] ) ) {
					$this->fail( sprintf( 'Unknown language %s.', $code ) );
				}
				$saved = $languages->save( $all, $code );
				if ( is_wp_error( $saved ) ) {
					$this->fail( $saved );
				}
				\WP_CLI::success( sprintf( 'Default language is now %s.', $code ) );
				return;
			case 'delete':
				if ( ! isset( $all[ $code ] ) ) {
					$this->fail( sprintf( 'Unknown language %s.', $code ) );
				}
				if ( $code === $default ) {
					$this->fail( 'The default language cannot be deleted.' );
				}
				$posts = $this->plugin->groups()->count_by_language( 'post' );
				$terms = $this->plugin->groups()->count_by_language( 'term' );
				if ( ! empty( $posts[ $code ] ) || ! empty( $terms[ $code ] ) ) {
					$this->fail( 'The language still has content. Move or delete it first.' );
				}
				unset( $all[ $code ] );
				$saved = $languages->save( $all, $default );
				if ( is_wp_error( $saved ) ) {
					$this->fail( $saved );
				}
				\WP_CLI::success( sprintf( 'Language %s deleted.', $code ) );
				return;
		}
		$this->fail( 'Unknown action. Use list, add, update, delete or default.' );
	}

	/**
	 * Sets the language of posts, links or unlinks translations, duplicates a post.
	 *
	 * ## OPTIONS
	 *
	 * <action>
	 * : get, set-lang, link, unlink or duplicate.
	 *
	 * <id>
	 * : Post ID.
	 *
	 * [<other>]
	 * : Language code (set-lang, duplicate) or post ID (link).
	 *
	 * [--copy-content]
	 * : With duplicate: copy title, content and excerpt too.
	 *
	 * ## EXAMPLES
	 *
	 *     wp mlang post set-lang 12 en
	 *     wp mlang post link 12 34
	 *     wp mlang post duplicate 12 de --copy-content
	 *
	 * @param string[]             $args       Positional.
	 * @param array<string, mixed> $assoc_args Options.
	 * @return void
	 */
	public function post( $args, $assoc_args ) {
		$action = $args[0] ?? '';
		$id     = isset( $args[1] ) ? (int) $args[1] : 0;
		$other  = $args[2] ?? '';
		$posts  = $this->plugin->posts();
		if ( ! $id || ! get_post( $id ) ) {
			$this->fail( 'Post not found.' );
		}
		switch ( $action ) {
			case 'get':
				\WP_CLI::line(
					(string) wp_json_encode(
						array(
							'lang'         => $posts->get_language( $id ),
							'translations' => $posts->get_translations( $id ),
						)
					)
				);
				return;
			case 'set-lang':
				$result = $posts->set_language( $id, strtolower( $other ) );
				break;
			case 'link':
				$result = $posts->link( $id, (int) $other );
				break;
			case 'unlink':
				$result = $posts->unlink( $id );
				break;
			case 'duplicate':
				$result = $this->plugin->sync()->duplicate( $id, strtolower( $other ), array( 'copy_content' => ! empty( $assoc_args['copy-content'] ) ) );
				if ( ! is_wp_error( $result ) ) {
					\WP_CLI::success( sprintf( 'Created draft %d.', (int) $result ) );
					return;
				}
				break;
			default:
				$this->fail( 'Unknown action. Use get, set-lang, link, unlink or duplicate.' );
		}
		if ( is_wp_error( $result ) ) {
			$this->fail( $result );
		}
		if ( false === $result ) {
			$this->fail( 'Nothing changed.' );
		}
		\WP_CLI::success( 'Done.' );
	}

	/**
	 * Sets the language of terms or links them.
	 *
	 * ## OPTIONS
	 *
	 * <action>
	 * : set-lang, link or unlink.
	 *
	 * <id>
	 * : Term ID.
	 *
	 * [<other>]
	 * : Language code (set-lang) or term ID (link).
	 *
	 * @param string[] $args Positional.
	 * @return void
	 */
	public function term( $args ) {
		$action = $args[0] ?? '';
		$id     = isset( $args[1] ) ? (int) $args[1] : 0;
		$other  = $args[2] ?? '';
		$terms  = $this->plugin->terms();
		if ( ! $id || ! get_term( $id ) instanceof \WP_Term ) {
			$this->fail( 'Term not found.' );
		}
		switch ( $action ) {
			case 'set-lang':
				$result = $terms->set_language( $id, strtolower( $other ) );
				break;
			case 'link':
				$result = $terms->link( $id, (int) $other );
				break;
			case 'unlink':
				$result = $terms->unlink( $id );
				break;
			default:
				$this->fail( 'Unknown action. Use set-lang, link or unlink.' );
		}
		if ( is_wp_error( $result ) ) {
			$this->fail( $result );
		}
		\WP_CLI::success( 'Done.' );
	}

	/**
	 * Lists, exports or imports translated strings.
	 *
	 * ## OPTIONS
	 *
	 * <action>
	 * : list, set, export or import.
	 *
	 * [<args>...]
	 * : set: <context> <name> <lang> <value>. export: <file.json>. import: <file.json>.
	 *
	 * [--format=<format>]
	 * : Output format of list.
	 * ---
	 * default: table
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp mlang strings list
	 *     wp mlang strings set theme cta_button en "Get started"
	 *     wp mlang strings export strings.json
	 *
	 * @param string[]             $args       Positional.
	 * @param array<string, mixed> $assoc_args Options.
	 * @return void
	 */
	public function strings( $args, $assoc_args ) {
		$action  = $args[0] ?? 'list';
		$strings = $this->plugin->strings();
		switch ( $action ) {
			case 'list':
				$rows = array();
				foreach ( $strings->all() as $row ) {
					$item = array(
						'context' => $row['context'],
						'name'    => $row['name'],
						'source'  => $row['source'],
					);
					foreach ( $row['translations'] as $code => $value ) {
						$item[ $code ] = $value;
					}
					$rows[] = $item;
				}
				$fields = array_merge( array( 'context', 'name', 'source' ), $this->plugin->languages()->codes( true ) );
				\WP_CLI\Utils\format_items( (string) ( $assoc_args['format'] ?? 'table' ), $rows, $fields );
				return;
			case 'set':
				if ( count( $args ) < 5 ) {
					$this->fail( 'Usage: wp mlang strings set <context> <name> <lang> <value>' );
				}
				$result = $strings->save_translation( $args[1], $args[2], strtolower( $args[3] ), $args[4] );
				if ( is_wp_error( $result ) ) {
					$this->fail( $result );
				}
				\WP_CLI::success( 'Saved.' );
				return;
			case 'export':
				$file = $args[1] ?? '';
				if ( '' === $file ) {
					$this->fail( 'Give a file name.' );
				}
				$this->write_file( $file, (string) wp_json_encode( $strings->all(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) );
				\WP_CLI::success( sprintf( 'Exported to %s.', $file ) );
				return;
			case 'import':
				$rows = json_decode( $this->read_file( $args[1] ?? '' ), true );
				if ( ! is_array( $rows ) ) {
					$this->fail( 'The file is not a JSON list of strings.' );
				}
				$count = $strings->import( $rows );
				\WP_CLI::success( sprintf( '%d translations imported.', (int) $count ) );
				return;
		}
		$this->fail( 'Unknown action. Use list, set, export or import.' );
	}

	/**
	 * Exports or imports XLIFF files.
	 *
	 * ## OPTIONS
	 *
	 * <action>
	 * : export or import.
	 *
	 * <file>
	 * : File to write (export) or read (import).
	 *
	 * [--to=<lang>]
	 * : Target language of the export.
	 *
	 * [--posts=<ids>]
	 * : Comma-separated post IDs to export. Without it the export holds the strings.
	 *
	 * [--version=<version>]
	 * : XLIFF version, 2.0 or 1.2.
	 * ---
	 * default: 2.0
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp mlang xliff export about-de.xliff --posts=12,14 --to=de
	 *     wp mlang xliff import about-de.xliff
	 *
	 * @param string[]             $args       Positional.
	 * @param array<string, mixed> $assoc_args Options.
	 * @return void
	 */
	public function xliff( $args, $assoc_args ) {
		$action = $args[0] ?? '';
		$file   = $args[1] ?? '';
		$xliff  = $this->plugin->xliff();
		if ( 'export' === $action ) {
			$lang    = strtolower( (string) ( $assoc_args['to'] ?? '' ) );
			$version = (string) ( $assoc_args['version'] ?? '2.0' );
			if ( isset( $assoc_args['posts'] ) ) {
				$ids = array_filter( array_map( 'intval', explode( ',', (string) $assoc_args['posts'] ) ) );
				$xml = $xliff->export_posts( $ids, $lang, $version );
			} else {
				$xml = $xliff->export_strings( $lang, $version );
			}
			if ( is_wp_error( $xml ) ) {
				$this->fail( $xml );
			}
			$this->write_file( $file, $xml );
			\WP_CLI::success( sprintf( 'Exported to %s.', $file ) );
			return;
		}
		if ( 'import' === $action ) {
			$this->require_user();
			$result = $xliff->import( $this->read_file( $file ) );
			if ( is_wp_error( $result ) ) {
				$this->fail( $result );
			}
			$failed = 0;
			foreach ( $result as $row ) {
				$status = (string) ( $row['status'] ?? '' );
				if ( in_array( $status, array( 'forbidden', 'error', 'skipped' ), true ) ) {
					++$failed;
				}
				\WP_CLI::log( sprintf( '%s: %s%s', (string) ( $row['original'] ?? '' ), $status, isset( $row['message'] ) ? ' — ' . $row['message'] : '' ) );
			}
			if ( $failed ) {
				$this->fail( sprintf( '%d files were not imported.', $failed ) );
			}
			\WP_CLI::success( 'Imported.' );
			return;
		}
		$this->fail( 'Unknown action. Use export or import.' );
	}

	/**
	 * Machine-translates posts with DeepL (key from MG_MULTILANG_DEEPL_KEY in wp-config.php).
	 *
	 * ## OPTIONS
	 *
	 * <action>
	 * : translate or usage.
	 *
	 * [<ids>...]
	 * : Post IDs.
	 *
	 * [--to=<lang>]
	 * : Target language.
	 *
	 * ## EXAMPLES
	 *
	 *     wp mlang deepl translate 12 14 --to=de
	 *     wp mlang deepl usage
	 *
	 * @param string[]             $args       Positional.
	 * @param array<string, mixed> $assoc_args Options.
	 * @return void
	 */
	public function deepl( $args, $assoc_args ) {
		$action = array_shift( $args );
		$deepl  = $this->plugin->deepl();
		if ( ! $deepl->has_key() ) {
			$this->fail( 'No DeepL key. Define MG_MULTILANG_DEEPL_KEY in wp-config.php.' );
		}
		if ( 'usage' === $action ) {
			$usage = $deepl->usage();
			if ( is_wp_error( $usage ) ) {
				$this->fail( $usage );
			}
			\WP_CLI::line( sprintf( '%d / %d characters', $usage['count'], $usage['limit'] ) );
			return;
		}
		if ( 'translate' !== $action ) {
			$this->fail( 'Unknown action. Use translate or usage.' );
		}
		$this->require_user();
		$lang = strtolower( (string) ( $assoc_args['to'] ?? '' ) );
		if ( ! $this->plugin->languages()->is_valid( $lang, true ) ) {
			$this->fail( 'Give a valid --to language.' );
		}
		$errors = 0;
		foreach ( array_map( 'intval', $args ) as $id ) {
			$result = $deepl->translate_post( $id, $lang );
			if ( is_wp_error( $result ) ) {
				++$errors;
				\WP_CLI::warning( sprintf( '#%d: %s', $id, $result->get_error_message() ) );
				continue;
			}
			\WP_CLI::log( sprintf( '#%d → #%d (%s, %d characters)', $id, $result['post_id'], $result['mode'], $result['billed'] ) );
		}
		if ( $errors ) {
			$this->fail( sprintf( '%d posts failed.', $errors ) );
		}
		\WP_CLI::success( 'Done.' );
	}

	/**
	 * Assigns the default language to content without one.
	 *
	 * @return void
	 */
	public function assign_default() {
		$count = Install::assign_defaults( $this->plugin );
		\WP_CLI::success( sprintf( '%d objects updated.', $count ) );
	}

	/**
	 * Commands that save posts check capabilities like the admin screens do, so they
	 * need a user: wp mlang … --user=<admin>.
	 *
	 * @return void
	 */
	private function require_user() {
		if ( ! get_current_user_id() ) {
			$this->fail( 'Run this command as a user, e.g. --user=admin.' );
		}
	}

	/**
	 * Reads a file given on the command line.
	 *
	 * @param string $file Path.
	 * @return string
	 */
	private function read_file( $file ) {
		if ( '' === $file || ! is_file( $file ) || ! is_readable( $file ) ) {
			$this->fail( 'File not readable.' );
		}
		if ( filesize( $file ) > Xliff::MAX_BYTES ) {
			$this->fail( 'File too large.' );
		}
		$data = file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		return false === $data ? '' : $data;
	}

	/**
	 * Writes a file given on the command line.
	 *
	 * @param string $file Path.
	 * @param string $data Data.
	 * @return void
	 */
	private function write_file( $file, $data ) {
		if ( '' === $file || false === file_put_contents( $file, $data ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			$this->fail( 'File not writable.' );
		}
	}
}
