<?php
/**
 * WP-CLI stand-ins for command tests.
 *
 * @package MCLV_410_Plugin
 */

if ( ! class_exists( 'WP_CLI' ) ) {
	/**
	 * Collects WP-CLI output and turns errors into exceptions.
	 */
	class WP_CLI {

		/**
		 * Lines written by WP_CLI::line().
		 *
		 * @var string[]
		 */
		public static $lines = array();

		/**
		 * Success messages.
		 *
		 * @var string[]
		 */
		public static $successes = array();

		/**
		 * Warning messages.
		 *
		 * @var string[]
		 */
		public static $warnings = array();

		/**
		 * Registered commands.
		 *
		 * @var array<string,mixed>
		 */
		public static $commands = array();

		/**
		 * Reset collected output between tests.
		 *
		 * @return void
		 */
		public static function reset() {
			self::$lines     = array();
			self::$successes = array();
			self::$warnings  = array();
		}

		/**
		 * Register a command.
		 *
		 * @param string $name          Command name.
		 * @param mixed  $command_class Command class or callable.
		 * @return void
		 */
		public static function add_command( $name, $command_class ) {
			self::$commands[ $name ] = $command_class;
		}

		/**
		 * Record a line of output.
		 *
		 * @param string $message Message to write.
		 * @return void
		 */
		public static function line( $message ) {
			self::$lines[] = (string) $message;
		}

		/**
		 * Record a success message.
		 *
		 * @param string $message Message to write.
		 * @return void
		 */
		public static function success( $message ) {
			self::$successes[] = (string) $message;
		}

		/**
		 * Record a warning message.
		 *
		 * @param string $message Message to write.
		 * @return void
		 */
		public static function warning( $message ) {
			self::$warnings[] = (string) $message;
		}

		/**
		 * Abort the command with an error.
		 *
		 * @param string $message Error message.
		 * @return void
		 * @throws MCLV_410_CLI_Exception Always thrown so tests can assert the failure.
		 */
		public static function error( $message ) {
			throw new MCLV_410_CLI_Exception( (string) $message ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
		}

		/**
		 * Confirm a destructive action.
		 *
		 * @param string $question   Prompt text.
		 * @param array  $assoc_args Associative arguments.
		 * @return void
		 * @throws MCLV_410_CLI_Exception When --yes is not present.
		 */
		public static function confirm( $question, $assoc_args = array() ) {
			unset( $question );

			if ( empty( $assoc_args['yes'] ) ) {
				throw new MCLV_410_CLI_Exception( 'Cancelled.' );
			}
		}
	}
}

if ( ! class_exists( 'MCLV_410_CLI_Exception' ) ) {
	/**
	 * Exception used to intercept WP_CLI::error() and cancelled confirms.
	 */
	class MCLV_410_CLI_Exception extends Exception {}
}
