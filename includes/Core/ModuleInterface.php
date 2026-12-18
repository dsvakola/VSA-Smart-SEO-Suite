<?php
/**
 * Module contract for VSA Smart SEO Suite.
 *
 * @package VSA\SmartSeoSuite\Core
 */

namespace VSA\SmartSeoSuite\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Interface ModuleInterface
 */
interface ModuleInterface {

	/**
	 * Returns unique module identifier (slug).
	 *
	 * @return string
	 */
	public function get_id();

	/**
	 * Returns human-readable module title.
	 *
	 * @return string
	 */
	public function get_name();

	/**
	 * Returns concise module description.
	 *
	 * @return string
	 */
	public function get_description();

	/**
	 * Returns module category key ('on_page', 'technical', 'integrations', 'tools').
	 *
	 * @return string
	 */
	public function get_category();

	/**
	 * Whether the module is enabled by default for beginners.
	 *
	 * @return bool
	 */
	public function is_default_enabled();

	/**
	 * Boots the module hooks when enabled.
	 *
	 * @return void
	 */
	public function boot();
}
