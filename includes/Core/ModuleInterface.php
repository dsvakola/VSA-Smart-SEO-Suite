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
	 * Boots the module hooks when enabled.
	 *
	 * @return void
	 */
	public function boot();
}
