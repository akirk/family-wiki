<?php
namespace Family_Wiki;

class Settings {
	const PAGE = 'family-wiki';
	const INFOBOX_OPTION = 'familypedia_infobox_settings';
	const APP_PAGES_OPTION = 'familypedia_app_pages';

	public function __construct() {
		add_action( 'admin_menu', array( $this, 'admin_menu' ) );
		add_action( 'wp_loaded', array( $this, 'maybe_save' ) );
	}

	public function admin_menu() {
		$hook = add_options_page(
			__( 'Familypedia', 'family-wiki' ),
			__( 'Familypedia', 'family-wiki' ),
			'manage_options',
			self::PAGE,
			array( $this, 'redirect_legacy_page' )
		);
		add_action( 'load-' . $hook, array( $this, 'redirect_legacy_page' ) );
	}

	public static function url() {
		return home_url( '/' . App::URL_PATH . '/settings/' );
	}

	public function redirect_legacy_page() {
		if ( current_user_can( 'manage_options' ) ) {
			wp_safe_redirect( self::url() );
			exit;
		}
	}

	public function maybe_save() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- The nonce is checked before any changes below.
		if ( 'POST' !== ( isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '' ) || ! isset( $_POST['familypedia_save_settings'] ) ) {
			return;
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to manage settings.', 'family-wiki' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'familypedia_save_settings' );

		update_option( Homepage::OPTION, ! empty( $_POST[ Homepage::OPTION ] ) );
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- The custom sanitizer validates and sanitizes every setting below.
		update_option( self::INFOBOX_OPTION, $this->sanitize_infobox_settings( isset( $_POST[ self::INFOBOX_OPTION ] ) ? wp_unslash( $_POST[ self::INFOBOX_OPTION ] ) : array() ) );
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- The custom sanitizer validates and sanitizes every setting below.
		update_option( self::APP_PAGES_OPTION, $this->sanitize_app_pages_settings( isset( $_POST[ self::APP_PAGES_OPTION ] ) ? wp_unslash( $_POST[ self::APP_PAGES_OPTION ] ) : array() ) );

		Editor::set_notice( __( 'Settings saved.', 'family-wiki' ), 'success' );
		wp_safe_redirect( self::url() );
		exit;
	}

	public static function get_infobox_settings() {
		$settings = get_option( self::INFOBOX_OPTION, array() );
		if ( ! is_array( $settings ) ) {
			$settings = array();
		}

		return array_merge( self::get_default_infobox_settings(), $settings );
	}

	public static function get_default_infobox_settings() {
		return array(
			'show_related_pages' => true,
			'collapse_mobile'    => true,
		);
	}

	public static function get_app_pages_settings() {
		$settings = get_option( self::APP_PAGES_OPTION, array() );
		if ( ! is_array( $settings ) ) {
			$settings = array();
		}

		return array_merge( self::get_default_app_pages_settings(), $settings );
	}

	public static function get_default_app_pages_settings() {
		return array(
			'calendar'  => true,
			'birthdays' => true,
		);
	}

	public static function app_page_enabled( $page ) {
		$settings = self::get_app_pages_settings();

		return ! empty( $settings[ $page ] );
	}

	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$infobox   = self::get_infobox_settings();
		$app_pages = self::get_app_pages_settings();
		?>
		<div class="familypedia-settings">
			<h2><?php esc_html_e( 'Wiki settings', 'family-wiki' ); ?></h2>
			<form method="post" action="<?php echo esc_url( self::url() ); ?>">
				<?php
				wp_nonce_field( 'familypedia_save_settings' );
				?>
				<input type="hidden" name="familypedia_save_settings" value="1" />

				<section class="familypedia-settings__section">
					<h2><?php esc_html_e( 'Member homepage', 'family-wiki' ); ?></h2>
					<label>
						<input type="checkbox" name="<?php echo esc_attr( Homepage::OPTION ); ?>" value="1" <?php checked( get_option( Homepage::OPTION, false ) ); ?> />
						<?php esc_html_e( 'Show Familypedia instead of the site homepage for signed-in wiki members.', 'family-wiki' ); ?>
					</label>
					<p class="familypedia-settings__help"><?php esc_html_e( 'Other visitors will continue to see the usual site homepage.', 'family-wiki' ); ?></p>
				</section>

				<section class="familypedia-settings__section">
					<h2><?php esc_html_e( 'Infoboxes', 'family-wiki' ); ?></h2>
					<p class="familypedia-settings__help"><?php esc_html_e( 'Choose which optional sections and behaviors appear in person infoboxes.', 'family-wiki' ); ?></p>
					<div class="familypedia-settings__choices">
						<label>
							<input type="checkbox" name="<?php echo esc_attr( self::INFOBOX_OPTION ); ?>[show_related_pages]" value="1" <?php checked( $infobox['show_related_pages'] ); ?> />
							<?php esc_html_e( 'Show related child pages in the infobox', 'family-wiki' ); ?>
						</label>
						<label>
							<input type="checkbox" name="<?php echo esc_attr( self::INFOBOX_OPTION ); ?>[collapse_mobile]" value="1" <?php checked( $infobox['collapse_mobile'] ); ?> />
							<?php esc_html_e( 'Collapse infoboxes by default on mobile screens', 'family-wiki' ); ?>
						</label>
					</div>
				</section>

				<section class="familypedia-settings__section">
					<h2><?php esc_html_e( 'App pages', 'family-wiki' ); ?></h2>
					<p class="familypedia-settings__help"><?php esc_html_e( 'Familypedia serves these pages from the app. They do not need to be created as WordPress pages.', 'family-wiki' ); ?></p>
					<div class="familypedia-settings__choices">
						<label>
							<input type="checkbox" name="<?php echo esc_attr( self::APP_PAGES_OPTION ); ?>[calendar]" value="1" <?php checked( $app_pages['calendar'] ); ?> />
							<?php esc_html_e( 'Enable the family calendar page', 'family-wiki' ); ?>
						</label>
						<label>
							<input type="checkbox" name="<?php echo esc_attr( self::APP_PAGES_OPTION ); ?>[birthdays]" value="1" <?php checked( $app_pages['birthdays'] ); ?> />
							<?php esc_html_e( 'Enable the birthdays page', 'family-wiki' ); ?>
						</label>
					</div>
				</section>

				<p><button type="submit" class="familypedia-button familypedia-button--primary"><?php esc_html_e( 'Save Changes', 'family-wiki' ); ?></button></p>
			</form>
		</div>
		<?php
	}

	public function sanitize_infobox_settings( $settings ) {
		if ( ! is_array( $settings ) ) {
			$settings = array();
		}

		return array(
			'show_related_pages' => ! empty( $settings['show_related_pages'] ),
			'collapse_mobile'    => ! empty( $settings['collapse_mobile'] ),
		);
	}

	public function sanitize_app_pages_settings( $settings ) {
		if ( ! is_array( $settings ) ) {
			$settings = array();
		}

		return array(
			'calendar'  => ! empty( $settings['calendar'] ),
			'birthdays' => ! empty( $settings['birthdays'] ),
		);
	}
}
