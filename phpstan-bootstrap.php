<?php
/**
 * PHPStan bootstrap for the HTTP 410 plugin.
 *
 * Defines uninstall-time constants so uninstall.php can be analysed without
 * changing plugin runtime behaviour.
 *
 * @package MCLV_410_Plugin
 */

namespace {
	if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
		define( 'WP_UNINSTALL_PLUGIN', true );
	}

	if ( ! defined( 'WP_CLI' ) ) {
		define( 'WP_CLI', true );
	}

	if ( ! class_exists( 'WP_CLI' ) ) {
		/**
		 * Minimal WP-CLI stand-in so PHPStan can analyse the command class.
		 */
		class WP_CLI {
			/**
			 * Register a WP-CLI command.
			 *
			 * @param string $name  Command name.
			 * @param mixed  $class Command class or callable.
			 * @return void
			 */
			public static function add_command( $name, $class ) {}

			/**
			 * Write a line of output.
			 *
			 * @param string $message Message to write.
			 * @return void
			 */
			public static function line( $message ) {}

			/**
			 * Write a success message.
			 *
			 * @param string $message Message to write.
			 * @return void
			 */
			public static function success( $message ) {}

			/**
			 * Write a warning message.
			 *
			 * @param string $message Message to write.
			 * @return void
			 */
			public static function warning( $message ) {}

			/**
			 * Write an error and stop.
			 *
			 * @param string $message Message to write.
			 * @return void
			 */
			public static function error( $message ) {}

			/**
			 * Ask for confirmation before continuing.
			 *
			 * @param string $question   Prompt text.
			 * @param array  $assoc_args Associative arguments.
			 * @return void
			 */
			public static function confirm( $question, $assoc_args = array() ) {}
		}
	}
}

namespace WP_CLI\Utils {
	if ( ! function_exists( __NAMESPACE__ . '\format_items' ) ) {
		/**
		 * Format a list of items for WP-CLI output.
		 *
		 * @param string                   $format Output format.
		 * @param array<int,array>         $items  Items to display.
		 * @param array<int,string>|string $fields Fields to display.
		 * @return void
		 */
		function format_items( $format, $items, $fields ) {}
	}
}
