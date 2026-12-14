<?php
/**
 * XLIFF 1.2 and 2.0 export and import of posts and strings.
 *
 * @package MG_Multilang
 */

namespace MG\Multilang;

defined( 'ABSPATH' ) || exit;

/**
 * XLIFF files for translators.
 *
 * A post exports as one <file original="mg-multilang:post:{ID}"> with units for the
 * title, the excerpt, each top-level block of the content and the translatable meta.
 * Strings export as <file original="mg-multilang:strings">.
 *
 * Import (security rule 9): size cap, DOCTYPE and entities refused, parsed with
 * LIBXML_NONET and no entity substitution; segment text is passed through wp_kses_post
 * and lands as a draft, or as a revision when the translation is published. Only scalar
 * values are accepted; nothing is unserialized.
 */
// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM properties.
final class Xliff {

	const MAX_BYTES = 5242880;
	const NS_20     = 'urn:oasis:names:tc:xliff:document:2.0';
	const NS_12     = 'urn:oasis:names:tc:xliff:document:1.2';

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
	public function register() {}

	/**
	 * Meta keys exported for translation (SEO titles and descriptions by default).
	 *
	 * @return string[]
	 */
	public function translatable_meta_keys() {
		$keys = array( '_yoast_wpseo_title', '_yoast_wpseo_metadesc', 'rank_math_title', 'rank_math_description', 'rank_math_focus_keyword' );
		/**
		 * Filters the meta keys exported in XLIFF files and translated by DeepL.
		 *
		 * @param string[] $keys Meta keys.
		 */
		return array_values( array_filter( (array) apply_filters( 'mg_multilang_translatable_meta', $keys ), 'is_string' ) );
	}

	/**
	 * Units of a post: id => source text.
	 *
	 * @param \WP_Post $post Post.
	 * @return array<string, string>
	 */
	public function post_units( \WP_Post $post ) {
		$units = array( 'title' => $post->post_title );
		if ( '' !== $post->post_excerpt ) {
			$units['excerpt'] = $post->post_excerpt;
		}
		$blocks = has_blocks( $post->post_content ) ? parse_blocks( $post->post_content ) : array();
		if ( $blocks ) {
			$i = 0;
			foreach ( $blocks as $block ) {
				$markup = serialize_block( $block );
				if ( null === $block['blockName'] && '' === trim( $markup ) ) {
					continue; // Whitespace between blocks.
				}
				$units[ 'content-' . $i ] = $markup;
				++$i;
			}
		} elseif ( '' !== $post->post_content ) {
			$units['content-0'] = $post->post_content;
		}
		foreach ( $this->translatable_meta_keys() as $key ) {
			$value = get_post_meta( $post->ID, $key, true );
			if ( is_string( $value ) && '' !== $value ) {
				$units[ 'meta-' . $key ] = $value;
			}
		}
		return $units;
	}

	/**
	 * XLIFF language tag of one of our languages.
	 *
	 * @param string $lang Code.
	 * @return string
	 */
	private function bcp47( $lang ) {
		$language = $this->plugin->languages()->get( $lang, true );
		return $language ? str_replace( '_', '-', $language['locale'] ) : $lang;
	}

	/**
	 * Exports posts (callers check edit_post on each).
	 *
	 * @param int[]  $post_ids Posts.
	 * @param string $lang     Target language.
	 * @param string $version  "2.0" or "1.2".
	 * @return string|\WP_Error XML.
	 */
	public function export_posts( array $post_ids, $lang, $version = '2.0' ) {
		if ( ! $this->plugin->languages()->is_valid( $lang, true ) ) {
			return new \WP_Error( 'mg_multilang_invalid_language', __( 'Unknown language.', 'mg-multilang' ) );
		}
		$files = array();
		$src   = null;
		foreach ( $post_ids as $id ) {
			$post = get_post( (int) $id );
			if ( ! $post || ! $this->plugin->posts()->is_translated_type( $post->post_type ) ) {
				continue;
			}
			$from = $this->plugin->posts()->get_language( $post );
			if ( ! $from || $from === $lang ) {
				continue;
			}
			$src     = null === $src ? $from : $src;
			$targets = array();
			$tid     = $this->plugin->posts()->get_translation( $post, $lang );
			if ( $tid && current_user_can( 'read_post', $tid ) ) {
				$target_post = get_post( $tid );
				if ( $target_post ) {
					$targets = $this->post_units( $target_post );
				}
			}
			$units = array();
			foreach ( $this->post_units( $post ) as $unit_id => $text ) {
				$units[ $unit_id ] = array( $text, isset( $targets[ $unit_id ] ) && 0 !== strpos( $unit_id, 'content-' ) ? $targets[ $unit_id ] : null );
			}
			$files[] = array(
				'original' => 'mg-multilang:post:' . $post->ID,
				'units'    => $units,
			);
		}
		if ( ! $files ) {
			return new \WP_Error( 'mg_multilang_nothing', __( 'Nothing to export.', 'mg-multilang' ) );
		}
		return $this->write( $files, (string) $src, $lang, $version );
	}

	/**
	 * Exports the strings of a language (callers check manage_options).
	 *
	 * @param string $lang    Target language.
	 * @param string $version "2.0" or "1.2".
	 * @return string|\WP_Error
	 */
	public function export_strings( $lang, $version = '2.0' ) {
		if ( ! $this->plugin->languages()->is_valid( $lang, true ) ) {
			return new \WP_Error( 'mg_multilang_invalid_language', __( 'Unknown language.', 'mg-multilang' ) );
		}
		$units = array();
		foreach ( $this->plugin->strings()->all() as $string ) {
			$units[ self::string_unit_id( $string['context'], $string['name'] ) ] = array( $string['source'], '' !== $string['translations'][ $lang ] ? $string['translations'][ $lang ] : null, $string['context'] . '::' . $string['name'] );
		}
		if ( ! $units ) {
			return new \WP_Error( 'mg_multilang_nothing', __( 'Nothing to export.', 'mg-multilang' ) );
		}
		return $this->write(
			array(
				array(
					'original' => 'mg-multilang:strings',
					'units'    => $units,
				),
			),
			$this->plugin->languages()->default_code(),
			$lang,
			$version
		);
	}

	/**
	 * Unit ID of a string.
	 *
	 * @param string $context Context.
	 * @param string $name    Name.
	 * @return string
	 */
	public static function string_unit_id( $context, $name ) {
		return 's-' . md5( $context . "\0" . $name );
	}

	/**
	 * Writes XLIFF.
	 *
	 * @param array<int, array<string, mixed>> $files   Files.
	 * @param string                           $src     Source language code.
	 * @param string                           $trg     Target language code.
	 * @param string                           $version Version.
	 * @return string
	 */
	private function write( array $files, $src, $trg, $version ) {
		$dom               = new \DOMDocument( '1.0', 'UTF-8' );
		$dom->formatOutput = true;
		if ( '1.2' === $version ) {
			$root = $dom->createElementNS( self::NS_12, 'xliff' );
			$root->setAttribute( 'version', '1.2' );
			$dom->appendChild( $root );
			foreach ( $files as $file ) {
				$f = $dom->createElementNS( self::NS_12, 'file' );
				$f->setAttribute( 'original', $file['original'] );
				$f->setAttribute( 'source-language', $this->bcp47( $src ) );
				$f->setAttribute( 'target-language', $this->bcp47( $trg ) );
				$f->setAttribute( 'datatype', 'html' );
				$body = $dom->createElementNS( self::NS_12, 'body' );
				foreach ( $file['units'] as $id => $unit ) {
					$tu = $dom->createElementNS( self::NS_12, 'trans-unit' );
					$tu->setAttribute( 'id', (string) $id );
					if ( isset( $unit[2] ) ) {
						$tu->setAttribute( 'resname', (string) $unit[2] );
					}
					$s = $dom->createElementNS( self::NS_12, 'source' );
					$s->appendChild( $dom->createTextNode( (string) $unit[0] ) );
					$tu->appendChild( $s );
					$t = $dom->createElementNS( self::NS_12, 'target' );
					$t->appendChild( $dom->createTextNode( null === $unit[1] ? '' : (string) $unit[1] ) );
					$tu->appendChild( $t );
					$body->appendChild( $tu );
				}
				$f->appendChild( $body );
				$root->appendChild( $f );
			}
			return (string) $dom->saveXML();
		}
		$root = $dom->createElementNS( self::NS_20, 'xliff' );
		$root->setAttribute( 'version', '2.0' );
		$root->setAttribute( 'srcLang', $this->bcp47( $src ) );
		$root->setAttribute( 'trgLang', $this->bcp47( $trg ) );
		$dom->appendChild( $root );
		$file_index = 0;
		foreach ( $files as $file ) {
			$f = $dom->createElementNS( self::NS_20, 'file' );
			$f->setAttribute( 'id', 'f' . ( ++$file_index ) );
			$f->setAttribute( 'original', $file['original'] );
			foreach ( $file['units'] as $id => $unit ) {
				$u = $dom->createElementNS( self::NS_20, 'unit' );
				$u->setAttribute( 'id', (string) $id );
				if ( isset( $unit[2] ) ) {
					$u->setAttribute( 'name', (string) $unit[2] );
				}
				$seg = $dom->createElementNS( self::NS_20, 'segment' );
				$s   = $dom->createElementNS( self::NS_20, 'source' );
				$s->appendChild( $dom->createTextNode( (string) $unit[0] ) );
				$seg->appendChild( $s );
				if ( null !== $unit[1] ) {
					$t = $dom->createElementNS( self::NS_20, 'target' );
					$t->appendChild( $dom->createTextNode( (string) $unit[1] ) );
					$seg->appendChild( $t );
				}
				$u->appendChild( $seg );
				$f->appendChild( $u );
			}
			$root->appendChild( $f );
		}
		return (string) $dom->saveXML();
	}

	/**
	 * Parses an XLIFF document safely.
	 *
	 * @param string $xml XML.
	 * @return array{target:string, files:array<int, array{original:string, units:array<string, string>}>}|\WP_Error
	 */
	public function parse( $xml ) {
		if ( ! is_string( $xml ) || '' === trim( $xml ) ) {
			return new \WP_Error( 'mg_multilang_xliff_empty', __( 'The file is empty.', 'mg-multilang' ) );
		}
		if ( strlen( $xml ) > self::MAX_BYTES ) {
			return new \WP_Error( 'mg_multilang_xliff_size', __( 'The file is too large (5 MB at most).', 'mg-multilang' ) );
		}
		if ( preg_match( '/<!(?:DOCTYPE|ENTITY)/i', $xml ) ) {
			return new \WP_Error( 'mg_multilang_xliff_dtd', __( 'Files with a DOCTYPE or entities are refused.', 'mg-multilang' ) );
		}
		$previous = libxml_use_internal_errors( true );
		$dom      = new \DOMDocument();
		$loaded   = $dom->loadXML( $xml, LIBXML_NONET | LIBXML_NOCDATA | LIBXML_COMPACT );
		libxml_clear_errors();
		libxml_use_internal_errors( $previous );
		if ( ! $loaded || ! $dom->documentElement || 'xliff' !== $dom->documentElement->localName ) {
			return new \WP_Error( 'mg_multilang_xliff_invalid', __( 'This is not a valid XLIFF file.', 'mg-multilang' ) );
		}
		$root    = $dom->documentElement;
		$version = $root->getAttribute( 'version' );
		$target  = $root->getAttribute( 'trgLang' );
		$files   = array();
		foreach ( $root->childNodes as $file ) {
			if ( ! $file instanceof \DOMElement || 'file' !== $file->localName ) {
				continue;
			}
			if ( '' === $target ) {
				$target = $file->getAttribute( 'target-language' );
			}
			$units = array();
			$names = array();
			$tag   = '1.2' === $version ? 'trans-unit' : 'unit';
			foreach ( $file->getElementsByTagName( $tag ) as $unit ) {
				$id = substr( $unit->getAttribute( 'id' ), 0, 200 );
				if ( '' === $id ) {
					continue;
				}
				$text = null;
				foreach ( $unit->getElementsByTagName( 'target' ) as $t ) {
					$text = ( null === $text ? '' : $text ) . $t->textContent;
				}
				if ( null !== $text ) {
					$units[ $id ] = $text;
					$names[ $id ] = substr( $unit->getAttribute( '1.2' === $version ? 'resname' : 'name' ), 0, 300 );
				}
			}
			$files[] = array(
				'original' => substr( $file->getAttribute( 'original' ), 0, 200 ),
				'units'    => $units,
				'names'    => $names,
			);
		}
		return array(
			'target' => substr( $target, 0, 40 ),
			'files'  => $files,
		);
	}

	/**
	 * Our language code for an XLIFF target tag (en-GB, en, de-DE ...).
	 *
	 * @param string $tag Tag.
	 * @return string|null
	 */
	private function language_from_tag( $tag ) {
		return Accept_Language::match( strtolower( (string) $tag ), $this->plugin->languages()->all( true ) );
	}

	/**
	 * Imports a file. Posts need edit_post on the translation (or the right to create it);
	 * strings need manage_options.
	 *
	 * @param string $xml XML.
	 * @return array<int, array<string, mixed>>|\WP_Error Report rows.
	 */
	public function import( $xml ) {
		$parsed = $this->parse( $xml );
		if ( is_wp_error( $parsed ) ) {
			return $parsed;
		}
		$lang = $this->language_from_tag( $parsed['target'] );
		if ( null === $lang ) {
			return new \WP_Error( 'mg_multilang_xliff_language', __( 'The target language of this file is not configured.', 'mg-multilang' ) );
		}
		$report = array();
		foreach ( $parsed['files'] as $file ) {
			if ( 'mg-multilang:strings' === $file['original'] ) {
				$report[] = $this->import_strings( $file, $lang );
				continue;
			}
			if ( ! preg_match( '/^mg-multilang:post:([0-9]{1,20})$/', $file['original'], $m ) ) {
				$report[] = array(
					'original' => $file['original'],
					'status'   => 'skipped',
					'message'  => __( 'Unknown file.', 'mg-multilang' ),
				);
				continue;
			}
			$report[] = $this->import_post( (int) $m[1], $lang, $file['units'] );
		}
		return $report;
	}

	/**
	 * Imports the strings file.
	 *
	 * @param array<string, mixed> $file File.
	 * @param string               $lang Language.
	 * @return array<string, mixed>
	 */
	private function import_strings( array $file, $lang ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return array(
				'original' => $file['original'],
				'status'   => 'forbidden',
				'message'  => __( 'You cannot change string translations.', 'mg-multilang' ),
			);
		}
		$known = array();
		foreach ( $this->plugin->strings()->all() as $string ) {
			$known[ self::string_unit_id( $string['context'], $string['name'] ) ] = $string;
		}
		$rows = array();
		foreach ( $file['units'] as $id => $text ) {
			if ( isset( $known[ $id ] ) && is_string( $text ) ) {
				$rows[] = array(
					'context' => $known[ $id ]['context'],
					'name'    => $known[ $id ]['name'],
					'lang'    => $lang,
					'value'   => $text,
				);
			}
		}
		$count = $this->plugin->strings()->import( $rows );
		return array(
			'original' => $file['original'],
			'status'   => 'updated',
			/* translators: %d: number of strings */
			'message'  => sprintf( _n( '%d string imported.', '%d strings imported.', $count, 'mg-multilang' ), $count ),
		);
	}

	/**
	 * Imports one post.
	 *
	 * @param int                   $source_id Source post.
	 * @param string                $lang      Target language.
	 * @param array<string, string> $units     Unit id => target text.
	 * @return array<string, mixed>
	 */
	private function import_post( $source_id, $lang, array $units ) {
		$row    = array( 'original' => 'mg-multilang:post:' . $source_id );
		$source = get_post( $source_id );
		if ( ! $source || ! current_user_can( 'read_post', $source_id ) ) {
			return $row + array(
				'status'  => 'forbidden',
				'message' => __( 'The source post does not exist or you cannot read it.', 'mg-multilang' ),
			);
		}
		$content_units = array();
		foreach ( $units as $id => $text ) {
			if ( preg_match( '/^content-([0-9]{1,5})$/', $id, $m ) ) {
				$content_units[ (int) $m[1] ] = (string) $text;
			}
		}
		ksort( $content_units );
		$fields = array();
		if ( isset( $units['title'] ) ) {
			$fields['title'] = wp_strip_all_tags( (string) $units['title'] );
		}
		if ( isset( $units['excerpt'] ) ) {
			$fields['excerpt'] = wp_kses_post( (string) $units['excerpt'] );
		}
		if ( $content_units ) {
			$fields['content'] = wp_kses_post( implode( "\n\n", $content_units ) );
		}
		$meta = array();
		foreach ( $this->translatable_meta_keys() as $key ) {
			if ( isset( $units[ 'meta-' . $key ] ) ) {
				$meta[ $key ] = sanitize_text_field( (string) $units[ 'meta-' . $key ] );
			}
		}
		$saved = $this->save_translation( $source, $lang, $fields, $meta );
		if ( is_wp_error( $saved ) ) {
			return $row + array(
				'status'  => 'error',
				'message' => $saved->get_error_message(),
			);
		}
		return $row + array(
			'status'  => $saved['mode'],
			'post_id' => $saved['post_id'],
			'message' => '',
		);
	}

	/**
	 * Saves translated fields into the translation of $source in $lang:
	 * - no translation yet: a new draft (needs the right to create the translation);
	 * - a draft or pending translation: updated in place (needs edit_post);
	 * - a published, scheduled or private translation: saved as a revision for review.
	 *
	 * @param \WP_Post              $source Source post.
	 * @param string                $lang   Target language.
	 * @param array<string, string> $fields title, content, excerpt (already sanitized).
	 * @param array<string, string> $meta   Translatable meta (already sanitized).
	 * @return array{post_id:int, mode:string}|\WP_Error
	 */
	public function save_translation( \WP_Post $source, $lang, array $fields, array $meta = array() ) {
		$posts = $this->plugin->posts();
		if ( ! $this->plugin->languages()->is_valid( $lang, true ) || $posts->get_language( $source ) === $lang ) {
			return new \WP_Error( 'mg_multilang_invalid_language', __( 'Choose another language than the source.', 'mg-multilang' ), array( 'status' => 400 ) );
		}
		$target_id = $posts->get_translation( $source, $lang );
		if ( ! $target_id ) {
			$can = $this->plugin->sync()->can_create_translation( $source->ID );
			if ( is_wp_error( $can ) ) {
				return $can;
			}
			$new_id = $this->plugin->sync()->duplicate( $source->ID, $lang, $fields + array( 'copy_content' => true ) );
			if ( is_wp_error( $new_id ) ) {
				return $new_id;
			}
			foreach ( $meta as $key => $value ) {
				update_post_meta( $new_id, $key, wp_slash( $value ) );
			}
			return array(
				'post_id' => $new_id,
				'mode'    => 'draft',
			);
		}
		if ( ! current_user_can( 'edit_post', $target_id ) ) {
			return new \WP_Error( 'mg_multilang_forbidden', __( 'You cannot edit the translation.', 'mg-multilang' ), array( 'status' => rest_authorization_required_code() ) );
		}
		$target = get_post( $target_id );
		if ( ! $target ) {
			return new \WP_Error( 'mg_multilang_not_found', __( 'Post not found.', 'mg-multilang' ), array( 'status' => 404 ) );
		}
		$data = array();
		if ( isset( $fields['title'] ) ) {
			$data['post_title'] = $fields['title'];
		}
		if ( isset( $fields['content'] ) ) {
			$data['post_content'] = $fields['content'];
		}
		if ( isset( $fields['excerpt'] ) ) {
			$data['post_excerpt'] = $fields['excerpt'];
		}
		if ( in_array( $target->post_status, array( 'publish', 'future', 'private' ), true ) ) {
			$revision = _wp_put_post_revision( array_merge( $target->to_array(), $data ) );
			if ( is_wp_error( $revision ) || ! $revision ) {
				return new \WP_Error( 'mg_multilang_revision', __( 'The revision could not be saved.', 'mg-multilang' ) );
			}
			return array(
				'post_id' => (int) $target_id,
				'mode'    => 'revision',
			);
		}
		if ( $data ) {
			$updated = wp_update_post( wp_slash( array( 'ID' => $target_id ) + $data ), true );
			if ( is_wp_error( $updated ) ) {
				return $updated;
			}
		}
		foreach ( $meta as $key => $value ) {
			update_post_meta( $target_id, $key, wp_slash( $value ) );
		}
		return array(
			'post_id' => (int) $target_id,
			'mode'    => 'updated',
		);
	}
}
