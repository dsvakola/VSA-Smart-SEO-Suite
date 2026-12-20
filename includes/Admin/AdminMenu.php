<?php
/**
 * WordPress admin menu and tabbed shell renderer.
 *
 * @package VSA\SmartSeoSuite\Admin
 */

namespace VSA\SmartSeoSuite\Admin;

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
	 * Registers admin menu hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'register_menus' ) );
		add_filter( 'plugin_action_links_' . VSA_SEO_BASENAME, array( __CLASS__, 'add_action_links' ) );
		add_filter( 'submenu_file', array( __CLASS__, 'filter_submenu_file' ) );
	}

	/**
	 * Registers top-level menu and submenus.
	 *
	 * @return void
	 */
	public static function register_menus() {
		$full_access = current_user_can( 'vsa_seo_manage_options' ) || current_user_can( 'manage_options' );
		$cap         = current_user_can( 'vsa_seo_manage_options' ) ? 'vsa_seo_manage_options' : 'manage_options';

		// Users who hold only the Redirects or Statistics capability still get a working menu.
		if ( ! $full_access ) {
			$limited_cap = '';
			if ( current_user_can( 'vsa_seo_manage_redirects' ) ) {
				$limited_cap = 'vsa_seo_manage_redirects';
			} elseif ( current_user_can( 'vsa_seo_view_analytics' ) ) {
				$limited_cap = 'vsa_seo_view_analytics';
			}
			if ( '' === $limited_cap ) {
				return;
			}
			add_menu_page(
				__( 'VSA Smart SEO Suite', 'vsa-smart-seo-suite' ),
				__( 'VSA Smart SEO', 'vsa-smart-seo-suite' ),
				$limited_cap,
				self::MENU_SLUG,
				array( __CLASS__, 'render_page' ),
				'dashicons-chart-line',
				58
			);
			if ( current_user_can( 'vsa_seo_manage_redirects' ) && Settings::is_module_enabled( 'redirections' ) ) {
				add_submenu_page( self::MENU_SLUG, __( 'Redirections', 'vsa-smart-seo-suite' ), __( 'Redirections', 'vsa-smart-seo-suite' ), 'vsa_seo_manage_redirects', self::MENU_SLUG, array( __CLASS__, 'render_page' ) );
			}
			if ( current_user_can( 'vsa_seo_manage_redirects' ) && Settings::is_module_enabled( 'monitor_404' ) ) {
				add_submenu_page( self::MENU_SLUG, __( '404 Monitor', 'vsa-smart-seo-suite' ), __( '404 Monitor', 'vsa-smart-seo-suite' ), 'vsa_seo_manage_redirects', self::MENU_SLUG . '&tab=monitor404', array( __CLASS__, 'render_page' ) );
			}
			if ( current_user_can( 'vsa_seo_view_analytics' ) ) {
				add_submenu_page( self::MENU_SLUG, __( 'Website Statistics', 'vsa-smart-seo-suite' ), __( 'Website Statistics', 'vsa-smart-seo-suite' ), 'vsa_seo_view_analytics', self::MENU_SLUG . '&tab=statistics', array( __CLASS__, 'render_page' ) );
			}
			return;
		}

		add_menu_page(
			__( 'VSA Smart SEO Suite', 'vsa-smart-seo-suite' ),
			__( 'VSA Smart SEO', 'vsa-smart-seo-suite' ),
			$cap,
			self::MENU_SLUG,
			array( __CLASS__, 'render_page' ),
			'dashicons-chart-line',
			58
		);

		add_submenu_page(
			self::MENU_SLUG,
			__( 'Dashboard & Modules', 'vsa-smart-seo-suite' ),
			__( 'Dashboard', 'vsa-smart-seo-suite' ),
			$cap,
			self::MENU_SLUG,
			array( __CLASS__, 'render_page' )
		);

		add_submenu_page(
			self::MENU_SLUG,
			__( 'General Settings', 'vsa-smart-seo-suite' ),
			__( 'General Settings', 'vsa-smart-seo-suite' ),
			$cap,
			self::MENU_SLUG . '&tab=general',
			array( __CLASS__, 'render_page' )
		);

		add_submenu_page(
			self::MENU_SLUG,
			__( 'Titles & Meta', 'vsa-smart-seo-suite' ),
			__( 'Titles & Meta', 'vsa-smart-seo-suite' ),
			$cap,
			self::MENU_SLUG . '&tab=titles',
			array( __CLASS__, 'render_page' )
		);

		add_submenu_page(
			self::MENU_SLUG,
			__( 'Website Statistics', 'vsa-smart-seo-suite' ),
			__( 'Website Statistics', 'vsa-smart-seo-suite' ),
			current_user_can( 'vsa_seo_view_analytics' ) ? 'vsa_seo_view_analytics' : $cap,
			self::MENU_SLUG . '&tab=statistics',
			array( __CLASS__, 'render_page' )
		);

		add_submenu_page(
			self::MENU_SLUG,
			__( 'Auto SEO Audit', 'vsa-smart-seo-suite' ),
			__( 'Auto SEO Audit', 'vsa-smart-seo-suite' ),
			$cap,
			self::MENU_SLUG . '&tab=audit',
			array( __CLASS__, 'render_page' )
		);

		add_submenu_page(
			self::MENU_SLUG,
			__( 'Related Posts', 'vsa-smart-seo-suite' ),
			__( 'Related Posts', 'vsa-smart-seo-suite' ),
			$cap,
			self::MENU_SLUG . '&tab=related',
			array( __CLASS__, 'render_page' )
		);

		add_submenu_page(
			self::MENU_SLUG,
			__( 'Sitemaps & IndexNow', 'vsa-smart-seo-suite' ),
			__( 'Sitemaps & IndexNow', 'vsa-smart-seo-suite' ),
			$cap,
			self::MENU_SLUG . '&tab=sitemaps',
			array( __CLASS__, 'render_page' )
		);

		$red_cap = current_user_can( 'vsa_seo_manage_redirects' ) ? 'vsa_seo_manage_redirects' : $cap;

		if ( Settings::is_module_enabled( 'redirections' ) ) {
			add_submenu_page(
				self::MENU_SLUG,
				__( 'Redirections', 'vsa-smart-seo-suite' ),
				__( 'Redirections', 'vsa-smart-seo-suite' ),
				$red_cap,
				self::MENU_SLUG . '&tab=redirections',
				array( __CLASS__, 'render_page' )
			);
		}

		if ( Settings::is_module_enabled( 'monitor_404' ) ) {
			add_submenu_page(
				self::MENU_SLUG,
				__( '404 Monitor', 'vsa-smart-seo-suite' ),
				__( '404 Monitor', 'vsa-smart-seo-suite' ),
				$red_cap,
				self::MENU_SLUG . '&tab=monitor404',
				array( __CLASS__, 'render_page' )
			);
		}

		add_submenu_page(
			self::MENU_SLUG,
			__( 'Integrations (BYOK)', 'vsa-smart-seo-suite' ),
			__( 'Content AI', 'vsa-smart-seo-suite' ),
			$cap,
			self::MENU_SLUG . '&tab=integrations',
			array( __CLASS__, 'render_page' )
		);

		if ( Settings::is_module_enabled( 'role_manager' ) ) {
			add_submenu_page(
				self::MENU_SLUG,
				__( 'Role Manager', 'vsa-smart-seo-suite' ),
				__( 'Role Manager', 'vsa-smart-seo-suite' ),
				$cap,
				self::MENU_SLUG . '&tab=roles',
				array( __CLASS__, 'render_page' )
			);
		}

		add_submenu_page(
			self::MENU_SLUG,
			__( 'Import & Setup Wizard', 'vsa-smart-seo-suite' ),
			__( 'Import & Wizard', 'vsa-smart-seo-suite' ),
			$cap,
			self::MENU_SLUG . '&tab=import',
			array( __CLASS__, 'render_page' )
		);

		add_submenu_page(
			self::MENU_SLUG,
			__( 'Credits & Support', 'vsa-smart-seo-suite' ),
			__( 'Credits & Support', 'vsa-smart-seo-suite' ),
			$cap,
			self::MENU_SLUG . '&tab=credits',
			array( __CLASS__, 'render_page' )
		);
	}

	/**
	 * Tabs the current user may open, based on their capabilities.
	 *
	 * @return string[]
	 */
	private static function get_allowed_tabs() {
		if ( current_user_can( 'vsa_seo_manage_options' ) || current_user_can( 'manage_options' ) ) {
			return array( 'dashboard', 'statistics', 'audit', 'wizard', 'general', 'titles', 'related', 'sitemaps', 'redirections', 'monitor404', 'integrations', 'import', 'roles', 'credits' );
		}
		$tabs = array();
		if ( current_user_can( 'vsa_seo_manage_redirects' ) ) {
			$tabs[] = 'redirections';
			$tabs[] = 'monitor404';
		}
		if ( current_user_can( 'vsa_seo_view_analytics' ) ) {
			$tabs[] = 'statistics';
		}
		return $tabs;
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
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
			return '' === $tab || 'dashboard' === $tab ? self::MENU_SLUG : self::MENU_SLUG . '&tab=' . $tab;
		}
		return $submenu_file;
	}

	/**
	 * Adds quick Settings link on Plugins list screen.
	 *
	 * @param array<int, string> $links Existing plugin action links.
	 * @return array<int, string>
	 */
	public static function add_action_links( array $links ) {
		$settings_link = sprintf(
			'<a href="%s">%s</a>',
			esc_url( admin_url( 'admin.php?page=' . self::MENU_SLUG ) ),
			esc_html__( 'Dashboard', 'vsa-smart-seo-suite' )
		);
		array_unshift( $links, $settings_link );
		return $links;
	}

	/**
	 * Renders the tabbed admin application container.
	 *
	 * @return void
	 */
	public static function render_page() {
		$allowed_tabs = self::get_allowed_tabs();
		if ( empty( $allowed_tabs ) ) {
			wp_die( esc_html__( 'You do not have permission to access VSA Smart SEO Suite settings.', 'vsa-smart-seo-suite' ) );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$active_tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'dashboard';
		$allowed    = array( 'dashboard', 'statistics', 'audit', 'wizard', 'general', 'titles', 'related', 'sitemaps', 'redirections', 'monitor404', 'integrations', 'import', 'roles', 'credits' );
		if ( ! in_array( $active_tab, $allowed, true ) ) {
			$active_tab = 'dashboard';
		}
		if ( ! in_array( $active_tab, $allowed_tabs, true ) ) {
			$active_tab = reset( $allowed_tabs );
		}

		$tabs = array(
			'dashboard'    => __( 'Dashboard & Modules', 'vsa-smart-seo-suite' ),
			'statistics'   => __( 'Website Statistics', 'vsa-smart-seo-suite' ),
			'audit'        => __( 'Auto SEO Audit', 'vsa-smart-seo-suite' ),
			'wizard'       => __( 'Setup Wizard', 'vsa-smart-seo-suite' ),
			'general'      => __( 'General Settings', 'vsa-smart-seo-suite' ),
			'titles'       => __( 'Titles & Meta', 'vsa-smart-seo-suite' ),
			'related'      => __( 'Related Posts', 'vsa-smart-seo-suite' ),
			'sitemaps'     => __( 'Sitemaps & IndexNow', 'vsa-smart-seo-suite' ),
			'redirections' => __( 'Redirections', 'vsa-smart-seo-suite' ),
			'monitor404'   => __( '404 Monitor', 'vsa-smart-seo-suite' ),
			'integrations' => __( 'Content AI (BYOK)', 'vsa-smart-seo-suite' ),
			'import'       => __( 'Import & Export', 'vsa-smart-seo-suite' ),
			'roles'        => __( 'Role Manager', 'vsa-smart-seo-suite' ),
			'credits'      => __( 'Credits & Support', 'vsa-smart-seo-suite' ),
		);

		if ( ! Settings::is_module_enabled( 'role_manager' ) ) {
			unset( $tabs['roles'] );
			if ( 'roles' === $active_tab ) {
				$active_tab = 'dashboard';
			}
		}
		$tabs = array_intersect_key( $tabs, array_flip( $allowed_tabs ) );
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
							<span class="vsa-seo-badge vsa-seo-badge-free"><?php esc_html_e( '100% Free & Unlocked', 'vsa-smart-seo-suite' ); ?></span>
							<span class="vsa-seo-badge vsa-seo-badge-ver">v<?php echo esc_html( VSA_SEO_VERSION ); ?></span>
						</div>
						<p class="vsa-seo-subtitle">
							<?php esc_html_e( 'By Prof. Dattaraj S. Vidyasagar & Prof. Yash Vidyasagar — Vidyasagar Academy', 'vsa-smart-seo-suite' ); ?>
						</p>
					</div>
				</div>
				<div class="vsa-seo-header-actions">
					<a href="https://vsa.edu.in/" target="_blank" rel="noopener noreferrer" class="button button-secondary">
						<?php esc_html_e( 'Vidyasagar Academy', 'vsa-smart-seo-suite' ); ?>
					</a>
					<a href="https://github.com/dsvakola/VSA-Smart-SEO-Suite" target="_blank" rel="noopener noreferrer" class="button button-secondary">
						<?php esc_html_e( 'GitHub Repo', 'vsa-smart-seo-suite' ); ?>
					</a>
				</div>
			</header>

			<nav class="vsa-seo-tabs" aria-label="<?php esc_attr_e( 'VSA Smart SEO Suite sections', 'vsa-smart-seo-suite' ); ?>">
				<?php foreach ( $tabs as $tab_slug => $tab_label ) : ?>
					<a
						href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::MENU_SLUG . ( 'dashboard' === $tab_slug ? '' : '&tab=' . $tab_slug ) ) ); ?>"
						class="vsa-seo-tab <?php echo $active_tab === $tab_slug ? 'is-active' : ''; ?>"
						data-tab="<?php echo esc_attr( $tab_slug ); ?>"
					>
						<?php echo esc_html( $tab_label ); ?>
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
