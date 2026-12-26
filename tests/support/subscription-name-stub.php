<?php
/**
 * A stand-in for the BlueWorx site plugin's subscription names, for the test
 * suite only.
 *
 * The real answer comes from the BlueWorx plugin on blueworx.io, through the
 * `blueworx_subscription_name` filter. This answers the same filter from a
 * small file beside it, so a spec decides what the names are by writing the
 * file, and with no file nothing answers, which is the plugin not being there.
 *
 * Copied into the test WordPress's mu-plugins directory by
 * tests/e2e/helpers/surecart.js. Never shipped: tests/ is outside every build
 * allowlist.
 *
 * @package Blueworx\Forge
 */

declare( strict_types = 1 );

add_filter(
	'blueworx_subscription_name',
	/**
	 * Answers with the name the spec wrote for a subscription, if it wrote one.
	 *
	 * @param string $name        What an earlier filter decided.
	 * @param string $external_id SureCart's subscription id.
	 * @return string
	 */
	static function ( $name, $external_id ) {
		$file = __DIR__ . '/subscription-names.json';

		if ( ! is_readable( $file ) ) {
			return $name;
		}

		$names = json_decode( (string) file_get_contents( $file ), true );

		return is_array( $names ) && isset( $names[ $external_id ] ) ? (string) $names[ $external_id ] : $name;
	},
	10,
	2
);
