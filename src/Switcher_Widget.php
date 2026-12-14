<?php
/**
 * Classic widget for the language switcher.
 *
 * @package MG_Multilang
 */

namespace MG\Multilang;

defined( 'ABSPATH' ) || exit;

/**
 * Language switcher widget.
 */
class Switcher_Widget extends \WP_Widget {

	/**
	 * Constructor.
	 */
	public function __construct() {
		parent::__construct(
			'mg_multilang_switcher',
			__( 'Language switcher', 'mg-multilang' ),
			array(
				'description'           => __( 'Links to this page in the other languages.', 'mg-multilang' ),
				'show_instance_in_rest' => true,
			)
		);
	}

	/**
	 * Front end.
	 *
	 * @param array<string, mixed> $args     Display arguments.
	 * @param array<string, mixed> $instance Settings.
	 * @return void
	 */
	public function widget( $args, $instance ) {
		$html = Plugin::instance()->switcher()->render( $instance );
		if ( '' === $html ) {
			return;
		}
		$title = isset( $instance['title'] ) ? (string) $instance['title'] : '';
		/** This filter is documented in wp-includes/widgets/class-wp-widget-pages.php */
		$title = apply_filters( 'widget_title', $title, $instance, $this->id_base );
		echo wp_kses_post( $args['before_widget'] ?? '' );
		if ( '' !== $title ) {
			echo wp_kses_post( ( $args['before_title'] ?? '' ) ) . esc_html( $title ) . wp_kses_post( ( $args['after_title'] ?? '' ) );
		}
		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts in Switcher::render().
		echo wp_kses_post( $args['after_widget'] ?? '' );
	}

	/**
	 * Settings form.
	 *
	 * @param array<string, mixed> $instance Settings.
	 * @return string
	 */
	public function form( $instance ) {
		$opts  = Switcher::sanitize_args( $instance );
		$title = isset( $instance['title'] ) ? (string) $instance['title'] : '';
		?>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>"><?php esc_html_e( 'Title:', 'mg-multilang' ); ?></label>
			<input class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'title' ) ); ?>" type="text" value="<?php echo esc_attr( $title ); ?>">
		</p>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'display' ) ); ?>"><?php esc_html_e( 'Display', 'mg-multilang' ); ?></label>
			<select class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'display' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'display' ) ); ?>">
				<option value="list" <?php selected( $opts['display'], 'list' ); ?>><?php esc_html_e( 'List', 'mg-multilang' ); ?></option>
				<option value="dropdown" <?php selected( $opts['display'], 'dropdown' ); ?>><?php esc_html_e( 'Dropdown', 'mg-multilang' ); ?></option>
			</select>
		</p>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'show' ) ); ?>"><?php esc_html_e( 'Show', 'mg-multilang' ); ?></label>
			<select class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'show' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'show' ) ); ?>">
				<?php foreach ( self::show_labels() as $value => $label ) : ?>
					<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $opts['show'], $value ); ?>><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select>
		</p>
		<p>
			<input type="checkbox" id="<?php echo esc_attr( $this->get_field_id( 'hide_current' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'hide_current' ) ); ?>" value="1" <?php checked( $opts['hide_current'] ); ?>>
			<label for="<?php echo esc_attr( $this->get_field_id( 'hide_current' ) ); ?>"><?php esc_html_e( 'Hide the current language', 'mg-multilang' ); ?></label><br>
			<input type="checkbox" id="<?php echo esc_attr( $this->get_field_id( 'hide_untranslated' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'hide_untranslated' ) ); ?>" value="1" <?php checked( $opts['hide_untranslated'] ); ?>>
			<label for="<?php echo esc_attr( $this->get_field_id( 'hide_untranslated' ) ); ?>"><?php esc_html_e( 'Hide languages without a translation of this page', 'mg-multilang' ); ?></label>
		</p>
		<?php
		return '';
	}

	/**
	 * Labels for the "show" option.
	 *
	 * @return array<string, string>
	 */
	public static function show_labels() {
		return array(
			'name'      => __( 'Language name', 'mg-multilang' ),
			'code'      => __( 'Language code', 'mg-multilang' ),
			'flag'      => __( 'Flag', 'mg-multilang' ),
			'flag_name' => __( 'Flag and name', 'mg-multilang' ),
			'flag_code' => __( 'Flag and code', 'mg-multilang' ),
		);
	}

	/**
	 * Saves settings.
	 *
	 * @param array<string, mixed> $new_instance New settings.
	 * @param array<string, mixed> $old_instance Old settings.
	 * @return array<string, mixed>
	 */
	public function update( $new_instance, $old_instance ) {
		unset( $old_instance );
		$clean          = Switcher::sanitize_args( $new_instance );
		$clean['title'] = isset( $new_instance['title'] ) ? sanitize_text_field( (string) $new_instance['title'] ) : '';
		return $clean;
	}
}
