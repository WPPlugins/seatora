<?php
/**
 * Main plugin bootstrap.
 *
 * @package Seatora
 */

namespace Seatora;

defined( 'ABSPATH' ) || exit;

/**
 * Wires every module into WordPress.
 */
final class Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var Plugin|null
	 */
	private static $instance = null;

	/**
	 * Get (and on first call boot) the plugin.
	 *
	 * @return Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
			self::$instance->boot();
		}
		return self::$instance;
	}

	/**
	 * Register hooks.
	 */
	private function boot() {
		// On init: install() builds translated labels/defaults, which must not run before init.
		add_action( 'init', array( Install\Installer::class, 'maybe_upgrade' ), 0 );
		Menu\Menu_Post_Type::init();
		Reservations\Notifications::init();
		Customers\Privacy::init();

		if ( is_admin() ) {
			Admin\Admin::init();
		}
	}
}
