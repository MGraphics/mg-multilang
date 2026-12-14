<?php
/**
 * Admin page views. Every value is escaped at the point of output.
 *
 * @package MG_Multilang
 */

namespace MG\Multilang\Admin;

use MG\Multilang\Languages;
use MG\Multilang\Plugin;
use MG\Multilang\Settings;
use MG\Multilang\Switcher;
use MG\Multilang\Xliff;

defined( 'ABSPATH' ) || exit;

/**
 * Renders the tabs of the Languages screen.
 */
final class Views {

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
	 * Opens a form to admin-post.php with action and nonce.
	 *
	 * @param string $action  Action (without prefix).
	 * @param string $css_class CSS class.
	 * @param bool   $upload  Whether the form uploads a file.
	 * @return void
	 */
	private function form_open( $action, $css_class = '', $upload = false ) {
		printf( '<form method="post" action="%s" class="%s"%s>', esc_url( admin_url( 'admin-post.php' ) ), esc_attr( $css_class ), $upload ? ' enctype="multipart/form-data"' : '' );
		printf( '<input type="hidden" name="action" value="%s">', esc_attr( 'mg_multilang_' . $action ) );
		wp_nonce_field( 'mg_multilang_' . $action );
	}

	/**
	 * Languages tab: list and add/edit form.
	 *
	 * @return void
	 */
	public function languages() {
		$languages = $this->plugin->languages();
		$default   = $languages->default_code();
		$posts     = $this->plugin->groups()->count_by_language( 'post' );
		$terms     = $this->plugin->groups()->count_by_language( 'term' );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- selects which language the form edits.
		$edit_code = isset( $_GET['edit'] ) && is_string( $_GET['edit'] ) ? sanitize_key( wp_unslash( $_GET['edit'] ) ) : '';
		$editing   = $languages->get( $edit_code, true );
		?>
		<div class="mg-multilang-columns">
			<div class="mg-multilang-main">
				<h2><?php esc_html_e( 'Configured languages', 'mg-multilang' ); ?></h2>
				<table class="widefat striped mg-multilang-languages">
					<thead><tr>
						<th><?php esc_html_e( 'Language', 'mg-multilang' ); ?></th>
						<th><?php esc_html_e( 'Code (URL)', 'mg-multilang' ); ?></th>
						<th><?php esc_html_e( 'Locale', 'mg-multilang' ); ?></th>
						<th><?php esc_html_e( 'Content', 'mg-multilang' ); ?></th>
						<th><?php esc_html_e( 'Status', 'mg-multilang' ); ?></th>
						<th><?php esc_html_e( 'Actions', 'mg-multilang' ); ?></th>
					</tr></thead>
					<tbody>
					<?php foreach ( $languages->all( true ) as $code => $language ) : ?>
						<tr>
							<td>
								<span aria-hidden="true"><?php echo esc_html( Switcher::flag_emoji( $language['flag'] ) ); ?></span>
								<strong><?php echo esc_html( $language['name'] ); ?></strong>
								<?php if ( $code === $default ) : ?>
									<span class="mg-multilang-badge"><?php esc_html_e( 'Default', 'mg-multilang' ); ?></span>
								<?php endif; ?>
								<?php if ( $language['rtl'] ) : ?>
									<span class="mg-multilang-badge">RTL</span>
								<?php endif; ?>
							</td>
							<td><code><?php echo esc_html( $code === $default ? '/' : '/' . $code . '/' ); ?></code></td>
							<td><code><?php echo esc_html( $language['locale'] ); ?></code></td>
							<td>
								<?php
								/* translators: 1: number of posts, 2: number of terms */
								echo esc_html( sprintf( __( '%1$d posts, %2$d terms', 'mg-multilang' ), (int) ( $posts[ $code ] ?? 0 ), (int) ( $terms[ $code ] ?? 0 ) ) );
								?>
							</td>
							<td><?php echo $language['active'] ? esc_html__( 'Active', 'mg-multilang' ) : esc_html__( 'Inactive', 'mg-multilang' ); ?></td>
							<td class="mg-multilang-actions">
								<a class="button button-small" href="<?php echo esc_url( Admin::url( 'languages', array( 'edit' => $code ) ) ); ?>"><?php esc_html_e( 'Edit', 'mg-multilang' ); ?></a>
								<?php if ( $code !== $default ) : ?>
									<?php $this->form_open( 'set_default', 'mg-multilang-inline' ); ?>
										<input type="hidden" name="code" value="<?php echo esc_attr( $code ); ?>">
										<button class="button button-small" type="submit"><?php esc_html_e( 'Make default', 'mg-multilang' ); ?></button>
									</form>
									<?php if ( empty( $posts[ $code ] ) && empty( $terms[ $code ] ) ) : ?>
										<?php $this->form_open( 'delete_language', 'mg-multilang-inline' ); ?>
											<input type="hidden" name="code" value="<?php echo esc_attr( $code ); ?>">
											<button class="button button-small button-link-delete" type="submit"><?php esc_html_e( 'Delete', 'mg-multilang' ); ?></button>
										</form>
									<?php endif; ?>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
				<p class="description"><?php esc_html_e( 'The default language has no URL prefix: its pages keep their current addresses. Other languages live under /code/.', 'mg-multilang' ); ?></p>
			</div>
			<div class="mg-multilang-side">
				<h2><?php echo $editing ? esc_html__( 'Edit language', 'mg-multilang' ) : esc_html__( 'Add a language', 'mg-multilang' ); ?></h2>
				<?php $this->form_open( 'save_language', 'mg-multilang-card' ); ?>
					<?php if ( $editing ) : ?>
						<input type="hidden" name="original_code" value="<?php echo esc_attr( $editing['code'] ); ?>">
					<?php else : ?>
						<p>
							<label for="mg-preset"><?php esc_html_e( 'Choose a language', 'mg-multilang' ); ?></label><br>
							<select id="mg-preset" class="mg-multilang-preset">
								<option value=""><?php esc_html_e( '— or fill in the fields —', 'mg-multilang' ); ?></option>
								<?php foreach ( Languages::presets() as $preset ) : ?>
									<option value="<?php echo esc_attr( (string) wp_json_encode( $preset ) ); ?>"><?php echo esc_html( $preset['name'] . ' (' . $preset['locale'] . ')' ); ?></option>
								<?php endforeach; ?>
							</select>
						</p>
					<?php endif; ?>
					<p>
						<label for="mg-code"><?php esc_html_e( 'Code (URL prefix)', 'mg-multilang' ); ?></label><br>
						<input id="mg-code" name="code" type="text" class="regular-text" pattern="[a-z]{2,3}(-[a-z0-9]{2,8})?" maxlength="15" required value="<?php echo esc_attr( $editing ? $editing['code'] : '' ); ?>" <?php disabled( (bool) $editing ); ?>>
						<?php if ( $editing ) : ?>
							<span class="description"><?php esc_html_e( 'The code cannot change once content uses it.', 'mg-multilang' ); ?></span>
						<?php endif; ?>
					</p>
					<p>
						<label for="mg-locale"><?php esc_html_e( 'WordPress locale', 'mg-multilang' ); ?></label><br>
						<input id="mg-locale" name="locale" type="text" class="regular-text" maxlength="30" required value="<?php echo esc_attr( $editing ? $editing['locale'] : '' ); ?>">
					</p>
					<p>
						<label for="mg-name"><?php esc_html_e( 'Name', 'mg-multilang' ); ?></label><br>
						<input id="mg-name" name="name" type="text" class="regular-text" maxlength="50" required value="<?php echo esc_attr( $editing ? $editing['name'] : '' ); ?>">
					</p>
					<p>
						<label for="mg-hreflang"><?php esc_html_e( 'hreflang (optional)', 'mg-multilang' ); ?></label><br>
						<input id="mg-hreflang" name="hreflang" type="text" class="small-text" maxlength="20" value="<?php echo esc_attr( $editing ? $editing['hreflang'] : '' ); ?>">
					</p>
					<p>
						<label for="mg-flag"><?php esc_html_e( 'Flag (country code, e.g. gb)', 'mg-multilang' ); ?></label><br>
						<input id="mg-flag" name="flag" type="text" class="small-text" maxlength="2" value="<?php echo esc_attr( $editing ? $editing['flag'] : '' ); ?>">
					</p>
					<p>
						<label for="mg-order"><?php esc_html_e( 'Order', 'mg-multilang' ); ?></label><br>
						<input id="mg-order" name="order" type="number" class="small-text" value="<?php echo esc_attr( (string) ( $editing ? $editing['order'] : count( $languages->all( true ) ) ) ); ?>">
					</p>
					<p>
						<label><input name="rtl" type="checkbox" value="1" <?php checked( $editing && $editing['rtl'] ); ?>> <?php esc_html_e( 'Right-to-left script', 'mg-multilang' ); ?></label><br>
						<label><input name="active" type="checkbox" value="1" <?php checked( ! $editing || $editing['active'] ); ?>> <?php esc_html_e( 'Active (visible on the site)', 'mg-multilang' ); ?></label>
					</p>
					<p>
						<button type="submit" class="button button-primary"><?php echo $editing ? esc_html__( 'Save language', 'mg-multilang' ) : esc_html__( 'Add language', 'mg-multilang' ); ?></button>
						<?php if ( $editing ) : ?>
							<a class="button" href="<?php echo esc_url( Admin::url( 'languages' ) ); ?>"><?php esc_html_e( 'Cancel', 'mg-multilang' ); ?></a>
						<?php endif; ?>
					</p>
				</form>
			</div>
		</div>
		<script>
		( function () {
			var preset = document.getElementById( 'mg-preset' );
			if ( ! preset ) { return; }
			preset.addEventListener( 'change', function () {
				if ( ! preset.value ) { return; }
				var p = JSON.parse( preset.value );
				[ 'code', 'locale', 'name', 'flag' ].forEach( function ( k ) {
					var input = document.getElementById( 'mg-' + k );
					if ( input && typeof p[ k ] === 'string' ) { input.value = p[ k ]; }
				} );
				var rtl = document.querySelector( 'input[name="rtl"]' );
				if ( rtl ) { rtl.checked = !! p.rtl; }
			} );
		} )();
		</script>
		<?php
	}

	/**
	 * Strings tab.
	 *
	 * @return void
	 */
	public function strings() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only filters.
		$search  = isset( $_GET['s'] ) && is_string( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		$context = isset( $_GET['context'] ) && is_string( $_GET['context'] ) ? sanitize_text_field( wp_unslash( $_GET['context'] ) ) : '';
		// phpcs:enable
		$strings   = $this->plugin->strings()->all( $search, $context );
		$languages = $this->plugin->languages()->all( true );
		$default   = $this->plugin->languages()->default_code();
		?>
		<form method="get" class="mg-multilang-filters">
			<input type="hidden" name="page" value="<?php echo esc_attr( Admin::SLUG ); ?>">
			<input type="hidden" name="tab" value="strings">
			<label class="screen-reader-text" for="mg-string-search"><?php esc_html_e( 'Search strings', 'mg-multilang' ); ?></label>
			<input id="mg-string-search" type="search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Search…', 'mg-multilang' ); ?>">
			<select name="context">
				<option value=""><?php esc_html_e( 'All groups', 'mg-multilang' ); ?></option>
				<?php foreach ( $this->plugin->strings()->contexts() as $ctx ) : ?>
					<option value="<?php echo esc_attr( $ctx ); ?>" <?php selected( $context, $ctx ); ?>><?php echo esc_html( $ctx ); ?></option>
				<?php endforeach; ?>
			</select>
			<button class="button" type="submit"><?php esc_html_e( 'Filter', 'mg-multilang' ); ?></button>
		</form>
		<?php if ( ! $strings ) : ?>
			<p><?php esc_html_e( 'No strings yet. Themes and plugins register them with mg_multilang_register_string(); the site title and tagline are always here.', 'mg-multilang' ); ?></p>
			<?php
			return;
		endif;
		$this->form_open( 'save_strings' );
		?>
			<table class="widefat striped mg-multilang-strings">
				<thead><tr>
					<th><?php esc_html_e( 'String', 'mg-multilang' ); ?></th>
					<?php foreach ( $languages as $code => $language ) : ?>
						<?php if ( $code !== $default ) : ?>
							<th><?php echo esc_html( $language['name'] ); ?></th>
						<?php endif; ?>
					<?php endforeach; ?>
				</tr></thead>
				<tbody>
				<?php foreach ( $strings as $string ) : ?>
					<?php $id = Xliff::string_unit_id( $string['context'], $string['name'] ); ?>
					<tr>
						<td class="mg-multilang-string-source">
							<span class="mg-multilang-context"><?php echo esc_html( $string['context'] ); ?></span>
							<code><?php echo esc_html( $string['name'] ); ?></code>
							<div><?php echo esc_html( $string['source'] ); ?></div>
						</td>
						<?php foreach ( $languages as $code => $language ) : ?>
							<?php
							if ( $code === $default ) {
								continue;
							}
							$field = 'strings[' . $id . '][' . $code . ']';
							$value = $string['translations'][ $code ];
							?>
							<td>
								<label class="screen-reader-text" for="<?php echo esc_attr( $id . '-' . $code ); ?>"><?php echo esc_html( $language['name'] ); ?></label>
								<?php if ( $string['multiline'] ) : ?>
									<textarea id="<?php echo esc_attr( $id . '-' . $code ); ?>" name="<?php echo esc_attr( $field ); ?>" rows="3" lang="<?php echo esc_attr( $language['hreflang'] ); ?>" dir="<?php echo esc_attr( $language['rtl'] ? 'rtl' : 'ltr' ); ?>"><?php echo esc_textarea( $value ); ?></textarea>
								<?php else : ?>
									<input id="<?php echo esc_attr( $id . '-' . $code ); ?>" type="text" name="<?php echo esc_attr( $field ); ?>" value="<?php echo esc_attr( $value ); ?>" lang="<?php echo esc_attr( $language['hreflang'] ); ?>" dir="<?php echo esc_attr( $language['rtl'] ? 'rtl' : 'ltr' ); ?>">
								<?php endif; ?>
							</td>
						<?php endforeach; ?>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Save translations', 'mg-multilang' ); ?></button></p>
		</form>
		<?php
	}

	/**
	 * Settings tab.
	 *
	 * @return void
	 */
	public function settings() {
		$s          = $this->plugin->settings()->all();
		$post_types = get_post_types( array( 'public' => true ), 'objects' );
		$taxonomies = get_taxonomies( array( 'public' => true ), 'objects' );
		$deepl      = $this->plugin->deepl();
		$this->form_open( 'save_settings', 'mg-multilang-settings' );
		?>
			<input type="hidden" name="section" value="general">
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Translated content', 'mg-multilang' ); ?></th>
					<td><fieldset>
						<?php foreach ( $post_types as $type ) : ?>
							<?php
							if ( 'attachment' === $type->name ) {
								continue;
							}
							?>
							<label><input type="checkbox" name="post_types[]" value="<?php echo esc_attr( $type->name ); ?>" <?php checked( in_array( $type->name, $s['post_types'], true ) ); ?>> <?php echo esc_html( $type->labels->name ); ?></label><br>
						<?php endforeach; ?>
					</fieldset></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Translated taxonomies', 'mg-multilang' ); ?></th>
					<td><fieldset>
						<?php foreach ( $taxonomies as $taxonomy ) : ?>
							<?php
							if ( 'post_format' === $taxonomy->name ) {
								continue;
							}
							?>
							<label><input type="checkbox" name="taxonomies[]" value="<?php echo esc_attr( $taxonomy->name ); ?>" <?php checked( in_array( $taxonomy->name, $s['taxonomies'], true ) ); ?>> <?php echo esc_html( $taxonomy->labels->name ); ?></label><br>
						<?php endforeach; ?>
					</fieldset></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Browser language detection', 'mg-multilang' ); ?></th>
					<td><fieldset>
						<label><input type="radio" name="detect" value="off" <?php checked( $s['detect'], 'off' ); ?>> <?php esc_html_e( 'Off', 'mg-multilang' ); ?></label><br>
						<label><input type="radio" name="detect" value="server" <?php checked( $s['detect'], 'server' ); ?>> <?php esc_html_e( 'Server redirect (302) on the first visit of the home page', 'mg-multilang' ); ?></label><br>
						<label><input type="radio" name="detect" value="js" <?php checked( $s['detect'], 'js' ); ?>> <?php esc_html_e( 'JavaScript redirect (keeps the home page cacheable)', 'mg-multilang' ); ?></label>
						<p class="description"><?php esc_html_e( 'Only the home page is redirected, never deep links, bots or visitors coming from this site. Behind Cloudflare, server mode needs a cache rule that bypasses the cache for the exact home path.', 'mg-multilang' ); ?></p>
					</fieldset></td>
				</tr>
				<tr>
					<th scope="row"><label for="mg-excluded"><?php esc_html_e( 'Paths without language', 'mg-multilang' ); ?></label></th>
					<td>
						<textarea id="mg-excluded" name="excluded_paths" rows="4" class="large-text code"><?php echo esc_textarea( implode( "\n", $s['excluded_paths'] ) ); ?></textarea>
						<p class="description"><?php esc_html_e( 'One path per line, e.g. activate or .well-known. These paths are never prefixed or redirected. wp-admin, wp-json and wp-login.php are always excluded.', 'mg-multilang' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Synchronize between translations', 'mg-multilang' ); ?></th>
					<td><fieldset>
						<?php foreach ( self::sync_labels() as $key => $label ) : ?>
							<label><input type="checkbox" name="sync[]" value="<?php echo esc_attr( $key ); ?>" <?php checked( in_array( $key, $s['sync'], true ) ); ?>> <?php echo esc_html( $label ); ?></label><br>
						<?php endforeach; ?>
						<p class="description"><?php esc_html_e( 'Saving a post copies these fields to its translations that you can edit. SEO titles and descriptions are never synchronized.', 'mg-multilang' ); ?></p>
					</fieldset></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Media', 'mg-multilang' ); ?></th>
					<td><label><input type="checkbox" name="media" value="1" <?php checked( $s['media'] ); ?>> <?php esc_html_e( 'Translate alternative text, caption and title of media files', 'mg-multilang' ); ?></label></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Sitemaps', 'mg-multilang' ); ?></th>
					<td><label><input type="checkbox" name="sitemaps" value="1" <?php checked( $s['sitemaps'] ); ?>> <?php esc_html_e( 'One sitemap per language (/wp-sitemap.xml, /en/wp-sitemap.xml …)', 'mg-multilang' ); ?></label></td>
				</tr>
				<tr>
					<th scope="row"><label for="mg-domains"><?php esc_html_e( 'Text domains', 'mg-multilang' ); ?></label></th>
					<td>
						<input id="mg-domains" name="text_domains" type="text" class="regular-text code" value="<?php echo esc_attr( implode( ', ', $s['text_domains'] ) ); ?>">
						<p class="description"><?php esc_html_e( 'Strings registered with one of these text domains as group override the theme translation files (.mo).', 'mg-multilang' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'DeepL', 'mg-multilang' ); ?></th>
					<td>
						<?php if ( $deepl->has_key() ) : ?>
							<p><span class="mg-multilang-badge mg-multilang-badge--ok"><?php esc_html_e( 'Key present', 'mg-multilang' ); ?></span>
							<?php
							$usage = $deepl->usage();
							if ( ! is_wp_error( $usage ) ) {
								/* translators: 1: characters used, 2: character limit */
								echo ' ' . esc_html( sprintf( __( '%1$s of %2$s characters used this period.', 'mg-multilang' ), number_format_i18n( $usage['count'] ), number_format_i18n( $usage['limit'] ) ) );
							}
							?>
							</p>
						<?php else : ?>
							<p><span class="mg-multilang-badge"><?php esc_html_e( 'Key absent', 'mg-multilang' ); ?></span></p>
							<p class="description"><?php echo wp_kses( __( 'Add <code>define( \'MG_MULTILANG_DEEPL_KEY\', \'…\' );</code> to wp-config.php. The key is never stored in the database or shown here.', 'mg-multilang' ), array( 'code' => array() ) ); ?></p>
						<?php endif; ?>
						<p>
							<label for="mg-formality"><?php esc_html_e( 'Formality', 'mg-multilang' ); ?></label>
							<select id="mg-formality" name="deepl_formality">
								<?php foreach ( self::formality_labels() as $key => $label ) : ?>
									<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $s['deepl_formality'], $key ); ?>><?php echo esc_html( $label ); ?></option>
								<?php endforeach; ?>
							</select>
						</p>
						<?php foreach ( $this->plugin->languages()->all() as $code => $language ) : ?>
							<?php
							if ( $code === $this->plugin->languages()->default_code() ) {
								continue;
							}
							?>
							<p>
								<label for="<?php echo esc_attr( 'mg-glossary-' . $code ); ?>">
									<?php
									/* translators: %s: language name */
									echo esc_html( sprintf( __( 'Glossary ID for %s', 'mg-multilang' ), $language['name'] ) );
									?>
								</label><br>
								<input id="<?php echo esc_attr( 'mg-glossary-' . $code ); ?>" name="<?php echo esc_attr( 'deepl_glossary[' . $code . ']' ); ?>" type="text" class="regular-text code" maxlength="36" value="<?php echo esc_attr( $s['deepl_glossary'][ $code ] ?? '' ); ?>">
							</p>
						<?php endforeach; ?>
						<p class="description">
							<?php
							/* translators: %s: number of characters */
							echo esc_html( sprintf( __( 'Characters billed by this site so far: %s', 'mg-multilang' ), number_format_i18n( (int) get_option( \MG\Multilang\DeepL::BILLED_OPTION, 0 ) ) ) );
							?>
						</p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Uninstall', 'mg-multilang' ); ?></th>
					<td><label><input type="checkbox" name="delete_data" value="1" <?php checked( $s['delete_data'] ); ?>> <?php esc_html_e( 'Delete languages, translation links and strings when the plugin is deleted', 'mg-multilang' ); ?></label></td>
				</tr>
			</table>
			<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Save settings', 'mg-multilang' ); ?></button></p>
		</form>
		<?php
	}

	/**
	 * Sync field labels.
	 *
	 * @return array<string, string>
	 */
	public static function sync_labels() {
		return array(
			'taxonomies'     => __( 'Categories, tags and other taxonomies', 'mg-multilang' ),
			'custom_fields'  => __( 'Custom fields', 'mg-multilang' ),
			'featured_image' => __( 'Featured image', 'mg-multilang' ),
			'template'       => __( 'Page template', 'mg-multilang' ),
			'menu_order'     => __( 'Page order', 'mg-multilang' ),
			'parent'         => __( 'Page parent', 'mg-multilang' ),
			'post_date'      => __( 'Published date', 'mg-multilang' ),
			'comment_status' => __( 'Comment status', 'mg-multilang' ),
			'ping_status'    => __( 'Ping status', 'mg-multilang' ),
			'sticky'         => __( 'Sticky posts', 'mg-multilang' ),
			'post_format'    => __( 'Post format', 'mg-multilang' ),
		);
	}

	/**
	 * Formality labels.
	 *
	 * @return array<string, string>
	 */
	private static function formality_labels() {
		return array(
			'default'     => __( 'Default', 'mg-multilang' ),
			'more'        => __( 'More formal', 'mg-multilang' ),
			'less'        => __( 'Less formal', 'mg-multilang' ),
			'prefer_more' => __( 'More formal where available', 'mg-multilang' ),
			'prefer_less' => __( 'Less formal where available', 'mg-multilang' ),
		);
	}

	/**
	 * URL slugs tab.
	 *
	 * @return void
	 */
	public function slugs() {
		$s         = $this->plugin->settings()->all();
		$languages = $this->plugin->languages()->all();
		$default   = $this->plugin->languages()->default_code();
		$bases     = $this->plugin->slugs()->bases();
		$this->form_open( 'save_settings', 'mg-multilang-settings' );
		?>
			<input type="hidden" name="section" value="slugs">
			<p><label><input type="checkbox" name="shared_slugs" value="1" <?php checked( $s['shared_slugs'] ); ?>> <?php esc_html_e( 'Allow the same slug in different languages (e.g. /kontakt/ and /de/kontakt/)', 'mg-multilang' ); ?></label></p>
			<h2><?php esc_html_e( 'Translated URL bases', 'mg-multilang' ); ?></h2>
			<p class="description"><?php esc_html_e( 'Leave a field empty to keep the original base. Changes take effect immediately; old URLs redirect to the new ones.', 'mg-multilang' ); ?></p>
			<table class="widefat striped mg-multilang-slugs">
				<thead><tr>
					<th><?php esc_html_e( 'Base', 'mg-multilang' ); ?></th>
					<th><?php echo esc_html( $languages[ $default ]['name'] ?? '' ); ?></th>
					<?php foreach ( $languages as $code => $language ) : ?>
						<?php if ( $code !== $default ) : ?>
							<th><?php echo esc_html( $language['name'] ); ?></th>
						<?php endif; ?>
					<?php endforeach; ?>
				</tr></thead>
				<tbody>
				<?php foreach ( $bases as $key => $base ) : ?>
					<tr>
						<td><?php echo esc_html( $base['label'] ); ?></td>
						<td><code><?php echo esc_html( $base['slug'] ); ?></code></td>
						<?php foreach ( $languages as $code => $language ) : ?>
							<?php
							if ( $code === $default ) {
								continue;
							}
							?>
							<td>
								<label class="screen-reader-text" for="<?php echo esc_attr( 'slug-' . $key . '-' . $code ); ?>"><?php echo esc_html( $base['label'] . ' — ' . $language['name'] ); ?></label>
								<input id="<?php echo esc_attr( 'slug-' . $key . '-' . $code ); ?>" type="text" name="<?php echo esc_attr( 'slugs[' . $key . '][' . $code . ']' ); ?>" value="<?php echo esc_attr( $s['slugs'][ $key ][ $code ] ?? '' ); ?>" placeholder="<?php echo esc_attr( $base['slug'] ); ?>">
							</td>
						<?php endforeach; ?>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Save URL slugs', 'mg-multilang' ); ?></button></p>
		</form>
		<?php
	}

	/**
	 * Tools tab.
	 *
	 * @return void
	 */
	public function tools() {
		$languages = $this->plugin->languages()->all();
		$default   = $this->plugin->languages()->default_code();
		?>
		<div class="mg-multilang-cards">
			<div class="mg-multilang-card">
				<h2><?php esc_html_e( 'Content without a language', 'mg-multilang' ); ?></h2>
				<p><?php esc_html_e( 'Gives the default language to posts, pages and terms created before the plugin was active.', 'mg-multilang' ); ?></p>
				<?php $this->form_open( 'assign_default' ); ?>
					<button class="button" type="submit"><?php esc_html_e( 'Assign the default language', 'mg-multilang' ); ?></button>
				</form>
			</div>
			<div class="mg-multilang-card">
				<h2><?php esc_html_e( 'Export strings (XLIFF)', 'mg-multilang' ); ?></h2>
				<p><?php esc_html_e( 'Posts and pages export from their list with the bulk action "Export XLIFF".', 'mg-multilang' ); ?></p>
				<?php $this->form_open( 'export_strings' ); ?>
					<select name="lang">
						<?php foreach ( $languages as $code => $language ) : ?>
							<?php if ( $code !== $default ) : ?>
								<option value="<?php echo esc_attr( $code ); ?>"><?php echo esc_html( $language['name'] ); ?></option>
							<?php endif; ?>
						<?php endforeach; ?>
					</select>
					<select name="version">
						<option value="2.0">XLIFF 2.0</option>
						<option value="1.2">XLIFF 1.2</option>
					</select>
					<button class="button" type="submit"><?php esc_html_e( 'Download', 'mg-multilang' ); ?></button>
				</form>
			</div>
			<div class="mg-multilang-card">
				<h2><?php esc_html_e( 'Import XLIFF', 'mg-multilang' ); ?></h2>
				<p><?php esc_html_e( 'Translated posts land as drafts, or as revisions when the translation is already published.', 'mg-multilang' ); ?></p>
				<?php $this->form_open( 'import_xliff', '', true ); ?>
					<input type="file" name="xliff" accept=".xliff,.xlf,.xml" required>
					<button class="button" type="submit"><?php esc_html_e( 'Import', 'mg-multilang' ); ?></button>
				</form>
			</div>
		</div>
		<?php
	}
}
