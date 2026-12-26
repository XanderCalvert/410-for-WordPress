<?php
/**
 * WP-CLI format_items() stand-in for command tests.
 *
 * @package MCLV_410_Plugin
 */

namespace WP_CLI\Utils;

if ( ! function_exists( __NAMESPACE__ . '\format_items' ) ) {
	/**
	 * Format items for table, json, csv, ids, or count output.
	 *
	 * @param string                   $format Output format.
	 * @param array<int,array>         $items  Items to display.
	 * @param array<int,string>|string $fields Fields to display.
	 * @return void
	 */
	function format_items( $format, $items, $fields ) {
		if ( is_string( $fields ) ) {
			$fields = explode( ',', $fields );
		}

		if ( 'json' === $format ) {
			echo wp_json_encode( array_values( $items ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			return;
		}

		if ( 'count' === $format ) {
			echo count( $items ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			return;
		}

		if ( 'ids' === $format ) {
			$ids = array();
			foreach ( $items as $item ) {
				$ids[] = isset( $item['id'] ) ? $item['id'] : '';
			}
			echo implode( ' ', $ids ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			return;
		}

		$separator = ( 'csv' === $format ) ? ',' : "\t";
		echo implode( $separator, $fields ) . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

		foreach ( $items as $item ) {
			$row = array();
			foreach ( $fields as $field ) {
				$row[] = isset( $item[ $field ] ) ? $item[ $field ] : '';
			}
			echo implode( $separator, $row ) . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
	}
}
