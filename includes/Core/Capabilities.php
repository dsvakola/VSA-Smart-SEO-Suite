<?php
/**
 * Role and capability manager for VSA Smart SEO Suite.
 *
 * @package VSA\SmartSeoSuite\Core
 */

namespace VSA\SmartSeoSuite\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Class Capabilities
 */
final class Capabilities {

	/**
	 * All custom capabilities registered by this plugin.
	 *
	 * @return array<string, array<string, string>>
	 */
	public static function get_all_capabilities() {
		return array(
			'vsa_seo_manage_options'   => array(
				'label'       => __( 'Change the settings', 'vsa-smart-seo-suite' ),
				'description' => __( 'Open every page of this plugin and change everything.', 'vsa-smart-seo-suite' ),
			),
			'vsa_seo_edit_advanced'    => array(
				'label'       => __( 'Use the advanced SEO fields of a post', 'vsa-smart-seo-suite' ),
				'description' => __( 'Hide a post from search engines, and change its canonical address, social cards, schema and redirect.', 'vsa-smart-seo-suite' ),
			),
			'vsa_seo_manage_redirects' => array(
				'label'       => __( 'Manage redirects and the 404 Monitor', 'vsa-smart-seo-suite' ),
				'description' => __( 'Add, change and delete redirects, and see which missing pages were opened.', 'vsa-smart-seo-suite' ),
			),
			'vsa_seo_view_analytics'   => array(
				'label'       => __( 'See the website statistics', 'vsa-smart-seo-suite' ),
				'description' => __( 'See how many visitors the site has and what they read.', 'vsa-smart-seo-suite' ),
			),
			'vsa_seo_use_ai'           => array(
				'label'       => __( 'Use Content AI', 'vsa-smart-seo-suite' ),
				'description' => __( 'Ask for suggestions in the editor. This uses the key of the site.', 'vsa-smart-seo-suite' ),
			),
		);
	}

	/**
	 * Gives the standard roles their rights on a new installation. Later changes in the Role Manager are kept.
	 *
	 * @return void
	 */
	public static function maybe_register_defaults() {
		$administrator = get_role( 'administrator' );
		if ( $administrator && ! $administrator->has_cap( 'vsa_seo_manage_options' ) ) {
			self::register_defaults();
		}
	}

	/**
	 * Assigns default plugin capabilities to standard WordPress roles.
	 *
	 * @return void
	 */
	public static function register_defaults() {
		$defaults = array(
			'administrator' => array(
				'vsa_seo_manage_options',
				'vsa_seo_edit_advanced',
				'vsa_seo_manage_redirects',
				'vsa_seo_view_analytics',
				'vsa_seo_use_ai',
			),
			'editor'        => array(
				'vsa_seo_edit_advanced',
				'vsa_seo_manage_redirects',
				'vsa_seo_view_analytics',
				'vsa_seo_use_ai',
			),
		);

		foreach ( $defaults as $role_slug => $caps ) {
			$role = get_role( $role_slug );
			if ( ! $role ) {
				continue;
			}
			foreach ( $caps as $cap ) {
				if ( ! $role->has_cap( $cap ) ) {
					$role->add_cap( $cap );
				}
			}
		}
	}

	/**
	 * Removes all plugin capabilities from all WordPress roles.
	 *
	 * @return void
	 */
	public static function remove_all() {
		$wp_roles = wp_roles();
		$all_caps = array_keys( self::get_all_capabilities() );

		foreach ( array_keys( $wp_roles->roles ) as $role_slug ) {
			$role = get_role( $role_slug );
			if ( ! $role ) {
				continue;
			}
			foreach ( $all_caps as $cap ) {
				$role->remove_cap( $cap );
			}
		}
	}

	/**
	 * Returns capability matrix for all editable WP roles.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function get_role_matrix() {
		$wp_roles = wp_roles();
		$all_caps = array_keys( self::get_all_capabilities() );
		$matrix   = array();

		foreach ( $wp_roles->role_names as $role_slug => $role_name ) {
			$role = get_role( $role_slug );
			if ( ! $role ) {
				continue;
			}
			$caps_map = array();
			foreach ( $all_caps as $cap ) {
				$caps_map[ $cap ] = $role->has_cap( $cap );
			}
			$matrix[ $role_slug ] = array(
				'name' => translate_user_role( $role_name ),
				'caps' => $caps_map,
			);
		}

		return $matrix;
	}

	/**
	 * Updates capability assignments for WordPress roles.
	 *
	 * @param array<string, array<string, mixed>> $matrix Role => capability map.
	 * @return array<string, array<string, mixed>>
	 */
	public static function update_role_matrix( array $matrix ) {
		$all_caps = array_keys( self::get_all_capabilities() );
		$wp_roles = wp_roles();

		foreach ( array_keys( $wp_roles->role_names ) as $role_slug ) {
			$role = get_role( $role_slug );
			if ( ! $role || ! isset( $matrix[ $role_slug ] ) || ! is_array( $matrix[ $role_slug ] ) ) {
				continue;
			}

			foreach ( $all_caps as $cap ) {
				// Always keep administrator able to manage options so admins cannot lock themselves out.
				if ( 'administrator' === $role_slug && 'vsa_seo_manage_options' === $cap ) {
					$role->add_cap( $cap );
					continue;
				}

				if ( ! empty( $matrix[ $role_slug ][ $cap ] ) ) {
					$role->add_cap( $cap );
				} else {
					$role->remove_cap( $cap );
				}
			}
		}

		return self::get_role_matrix();
	}
}
