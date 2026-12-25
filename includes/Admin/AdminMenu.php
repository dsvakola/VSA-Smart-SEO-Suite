<?php
/**
 * WordPress admin menu and tabbed shell renderer.
 *
 * @package VSA\SmartSeoSuite\Admin
 */

namespace VSA\SmartSeoSuite\Admin;

use VSA\SmartSeoSuite\Core\RestApi;
use VSA\SmartSeoSuite\Core\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Class AdminMenu
 */
final class AdminMenu {

	/**
	 * Top-level menu slug.
	 */
	public const MENU_SLUG = 'vsa-smart-seo-suite';

	/**
	 * Option that exists until a new user has seen where to start.
	 */
	public const OPTION_WELCOME = 'vsa_seo_show_welcome';

	/**
	 * Registers admin menu hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'register_menus' ) );
		add_action( 'admin_notices', array( __CLASS__, 'render_notices' ) );
		add_filter( 'plugin_action_links_' . VSA_SEO_BASENAME, array( __CLASS__, 'add_action_links' ) );
		add_filter( 'submenu_file', array( __CLASS__, 'filter_submenu_file' ) );
	}

	/**
	 * Returns the tabs that the current user may open, in the order of the menu.
	 *
	 * @return array<string, array{0: string, 1: string}> Label and capability by tab.
	 */
	private static function get_tabs() {
		$tabs      = array();
		$manage    = current_user_can( 'manage_options' ) ? 'manage_options' : '';
		$manage    = current_user_can( 'vsa_seo_manage_options' ) ? 'vsa_seo_manage_options' : $manage;
		$redirects = current_user_can( 'vsa_seo_manage_redirects' ) ? 'vsa_seo_manage_redirects' : $manage;
		$analytics = current_user_can( 'vsa_seo_view_analytics' ) ? 'vsa_seo_view_analytics' : $manage;

		$tabs['dashboard']    = array( __( 'Dashboard', 'vsa-smart-seo-suite' ), $manage );
		$tabs['wizard']       = array( __( 'Setup Wizard', 'vsa-smart-seo-suite' ), $manage );
		$tabs['general']      = array( __( 'General Settings', 'vsa-smart-seo-suite' ), $manage );
		$tabs['titles']       = array( __( 'Titles & Meta', 'vsa-smart-seo-suite' ), $manage );
		$tabs['sitemaps']     = array( __( 'Sitemaps & IndexNow', 'vsa-smart-seo-suite' ), $manage );
		$tabs['audit']        = array( __( 'Auto SEO Audit', 'vsa-smart-seo-suite' ), $manage );
		$tabs['statistics']   = array( __( 'Website Statistics', 'vsa-smart-seo-suite' ), $analytics );
		$tabs['related']      = array( __( 'Related Posts', 'vsa-smart-seo-suite' ), $manage );
		$tabs['redirections'] = array( __( 'Redirections', 'vsa-smart-seo-suite' ), $redirects );
		$tabs['monitor404']   = array( __( '404 Monitor', 'vsa-smart-seo-suite' ), $redirects );
		$tabs['integrations'] = array( __( 'Content AI', 'vsa-smart-seo-suite' ), $manage );
		$tabs['import']       = array( __( 'Import & Export', 'vsa-smart-seo-suite' ), $manage );
		if ( Settings::is_module_enabled( 'role_manager' ) ) {
			$tabs['roles'] = array( __( 'Role Manager', 'vsa-smart-seo-suite' ), $manage );
		}
		$tabs['credits'] = array( __( 'Credits & Support', 'vsa-smart-seo-suite' ), $manage );

		return array_filter(
			$tabs,
			static function ( $tab ) {
				return '' !== $tab[1];
			}
		);
	}

	/**
	 * Registers the menu. Users who may only see the statistics or manage redirects get a menu with these pages.
	 *
	 * @return void
	 */
	public static function register_menus() {
		$tabs = self::get_tabs();
		if ( ! $tabs ) {
			return;
		}

		add_menu_page(
			__( 'VSA Smart SEO Suite', 'vsa-smart-seo-suite' ),
			__( 'VSA Smart SEO', 'vsa-smart-seo-suite' ),
			reset( $tabs )[1], // phpcs:ignore WordPress.WP.Capabilities.Undetermined -- See get_tabs().
			self::MENU_SLUG,
			array( __CLASS__, 'render_page' ),
			'dashicons-chart-line',
			58
		);

		$modules = array(
			'redirections' => 'redirections',
			'monitor404'   => 'monitor_404',
		);
		foreach ( $tabs as $tab => list( $label, $capability ) ) {
			if ( isset( $modules[ $tab ] ) && ! Settings::is_module_enabled( $modules[ $tab ] ) ) {
				continue;
			}
			// phpcs:ignore WordPress.WP.Capabilities.Undetermined -- See get_tabs().
			add_submenu_page( self::MENU_SLUG, $label, $label, $capability, self::get_slug( $tab, $tabs ), array( __CLASS__, 'render_page' ) );
		}
	}

	/**
	 * Returns the menu slug of a tab. The first one shares the slug of the menu itself.
	 *
	 * @param string               $tab  Tab.
	 * @param array<string, mixed> $tabs Tabs of the current user.
	 * @return string
	 */
	private static function get_slug( $tab, array $tabs ) {
		return array_key_first( $tabs ) === $tab ? self::MENU_SLUG : self::MENU_SLUG . '&tab=' . $tab;
	}

	/**
	 * Returns the address of a tab.
	 *
	 * @param string $tab Tab.
	 * @return string
	 */
	private static function get_url( $tab ) {
		return admin_url( 'admin.php?page=' . self::MENU_SLUG . ( 'dashboard' === $tab ? '' : '&tab=' . $tab ) );
	}

	/**
	 * Returns the tab that was asked for, or the first one if the user may not open it.
	 *
	 * @param array<string, mixed> $tabs Tabs of the current user.
	 * @return string
	 */
	private static function get_active_tab( array $tabs ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
		return isset( $tabs[ $tab ] ) ? $tab : (string) array_key_first( $tabs );
	}

	/**
	 * Keeps the matching submenu entry highlighted for tab-based pages.
	 *
	 * @param string|null $submenu_file Current submenu file.
	 * @return string|null
	 */
	public static function filter_submenu_file( $submenu_file ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['page'] ) && self::MENU_SLUG === sanitize_key( wp_unslash( $_GET['page'] ) ) ) {
			$tabs = self::get_tabs();
			return self::get_slug( self::get_active_tab( $tabs ), $tabs );
		}
		return $submenu_file;
	}

	/**
	 * Adds links to the row of the plugin on the Plugins screen.
	 *
	 * @param array<int|string, string> $links Existing plugin action links.
	 * @return array<int|string, string>
	 */
	public static function add_action_links( array $links ) {
		$ours = array( 'settings' => sprintf( '<a href="%s">%s</a>', esc_url( self::get_url( 'dashboard' ) ), esc_html__( 'Settings', 'vsa-smart-seo-suite' ) ) );
		if ( ! get_option( 'vsa_seo_wizard_completed' ) ) {
			$ours['wizard'] = sprintf( '<a href="%s">%s</a>', esc_url( self::get_url( 'wizard' ) ), esc_html__( 'Setup Wizard', 'vsa-smart-seo-suite' ) );
		}
		return $ours + $links;
	}

	/**
	 * Shows new users once where to start, and warns about a second SEO plugin. Both only on the Plugins screen.
	 *
	 * @return void
	 */
	public static function render_notices() {
		$screen = get_current_screen();
		if ( ! $screen || 'plugins' !== $screen->id || ! RestApi::can_manage_options() ) {
			return;
		}

		if ( get_option( self::OPTION_WELCOME ) ) {
			delete_option( self::OPTION_WELCOME );
			self::render_notice(
				'success',
				__( 'VSA Smart SEO Suite is ready', 'vsa-smart-seo-suite' ),
				__( 'It already gives your pages titles, descriptions, social cards and a sitemap. The Setup Wizard asks a few questions about your site and takes about two minutes.', 'vsa-smart-seo-suite' ),
				array(
					array(
						'label' => __( 'Start the Setup Wizard', 'vsa-smart-seo-suite' ),
						'tab'   => 'wizard',
					),
				)
			);
		}

		$conflict = SiteCheck::check_other_plugins();
		if ( $conflict && 'problem' === $conflict['status'] ) {
			self::render_notice( 'warning', $conflict['title'], $conflict['text'], array_filter( $conflict['links'], array( __CLASS__, 'is_tab_link' ) ) );
		}
	}

	/**
	 * Says whether a link leads to a tab of this plugin.
	 *
	 * @param array<string, string> $link Link.
	 * @return bool
	 */
	private static function is_tab_link( array $link ) {
		return isset( $link['tab'] );
	}

	/**
	 * Prints a notice.
	 *
	 * @param string                            $type  "success" or "warning".
	 * @param string                            $title Title.
	 * @param string                            $text  Text.
	 * @param array<int, array<string, string>> $links Links to tabs: "label" and "tab".
	 * @return void
	 */
	private static function render_notice( $type, $title, $text, array $links ) {
		echo '<div class="notice notice-' . esc_attr( $type ) . ' is-dismissible"><p><strong>' . esc_html( $title ) . '</strong><br />' . esc_html( $text ) . '</p>';
		foreach ( $links as $link ) {
			echo '<p><a class="button button-primary" href="' . esc_url( self::get_url( $link['tab'] ) ) . '">' . esc_html( $link['label'] ) . '</a></p>';
		}
		echo '</div>';
	}

	/**
	 * Renders the tabbed admin application container.
	 *
	 * @return void
	 */
	public static function render_page() {
		$tabs = self::get_tabs();
		if ( ! $tabs ) {
			wp_die( esc_html__( 'You do not have permission to access VSA Smart SEO Suite settings.', 'vsa-smart-seo-suite' ) );
		}
		$active_tab = self::get_active_tab( $tabs );
		delete_option( self::OPTION_WELCOME ); // The way here was found without it.
		?>
		<div class="wrap vsa-seo-wrap" data-active-tab="<?php echo esc_attr( $active_tab ); ?>">
			<div id="vsa-seo-notice-banner" class="vsa-seo-notice-banner" hidden role="status" aria-live="polite">
				<span class="vsa-seo-notice-icon dashicons dashicons-yes-alt" aria-hidden="true"></span>
				<span id="vsa-seo-notice-text"></span>
				<button type="button" id="vsa-seo-notice-close" class="vsa-seo-notice-close" aria-label="<?php esc_attr_e( 'Dismiss notice', 'vsa-smart-seo-suite' ); ?>">&times;</button>
			</div>

			<header class="vsa-seo-header">
				<div class="vsa-seo-brand">
					<img
						src="<?php echo esc_url( VSA_SEO_URL . 'assets/images/plugin-icon.png' ); ?>"
						alt="<?php esc_attr_e( 'VSA Smart SEO Suite Icon', 'vsa-smart-seo-suite' ); ?>"
						class="vsa-seo-logo"
						width="52"
						height="52"
					/>
					<div>
						<div class="vsa-seo-title-row">
							<h1><?php esc_html_e( 'VSA Smart SEO Suite', 'vsa-smart-seo-suite' ); ?></h1>
							<span class="vsa-seo-badge vsa-seo-badge-free"><?php esc_html_e( 'All Features Are Free', 'vsa-smart-seo-suite' ); ?></span>
							<span class="vsa-seo-badge vsa-seo-badge-ver">v<?php echo esc_html( VSA_SEO_VERSION ); ?></span>
						</div>
						<p class="vsa-seo-subtitle">
							<?php esc_html_e( 'By Prof. Dattaraj S. Vidyasagar & Prof. Yash D. Vidyasagar — Vidyasagar Academy', 'vsa-smart-seo-suite' ); ?>
						</p>
					</div>
				</div>
				<div class="vsa-seo-header-actions">
					<a href="https://vsa.edu.in/software/" target="_blank" rel="noopener noreferrer" class="button button-secondary">
						<?php esc_html_e( 'Vidyasagar Academy', 'vsa-smart-seo-suite' ); ?>
					</a>
					<a href="https://github.com/dsvakola/VSA-Smart-SEO-Suite" target="_blank" rel="noopener noreferrer" class="button button-secondary">
						<?php esc_html_e( 'GitHub Repo', 'vsa-smart-seo-suite' ); ?>
					</a>
				</div>
			</header>

			<nav class="vsa-seo-tabs" aria-label="<?php esc_attr_e( 'VSA Smart SEO Suite sections', 'vsa-smart-seo-suite' ); ?>">
				<?php foreach ( $tabs as $slug => $tab ) : ?>
					<a
						href="<?php echo esc_url( self::get_url( $slug ) ); ?>"
						class="vsa-seo-tab <?php echo $active_tab === $slug ? 'is-active' : ''; ?>"
						data-tab="<?php echo esc_attr( $slug ); ?>"
					>
						<?php echo esc_html( $tab[0] ); ?>
					</a>
				<?php endforeach; ?>
			</nav>

			<main id="vsa-seo-admin-root" class="vsa-seo-main">
				<noscript>
					<div class="notice notice-warning">
						<p><?php esc_html_e( 'JavaScript is required to use the VSA Smart SEO Suite settings interface.', 'vsa-smart-seo-suite' ); ?></p>
					</div>
				</noscript>
			</main>
		</div>
		<?php
	}
}
