<?php
/**
 * PHPStan bootstrap for the HTTP 410 plugin.
 *
 * Defines uninstall-time constants so uninstall.php can be analysed without
 * changing plugin runtime behaviour.
 *
 * @package MCLV_410_Plugin
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	define( 'WP_UNINSTALL_PLUGIN', true );
}
