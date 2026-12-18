<?php
/** @package clicksyncr-for-klaviyo */
declare(strict_types=1);
namespace ClickSyncr\Klaviyo\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ApiHost {
	public static function allows( string $url ): bool {
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || 'https' !== ( $parts['scheme'] ?? '' ) || isset( $parts['user'] ) || isset( $parts['pass'] ) || ( isset( $parts['port'] ) && 443 !== $parts['port'] ) ) {
			return false;
		}
		$host = strtolower( Val::str( $parts['host'] ?? '' ) );
		return 'a.klaviyo.com' === $host || (bool) apply_filters( 'clicksyncr_kl_api_host_allowed', false, $host );
	}

	public static function base(): string {
		$base = Val::str( apply_filters( 'clicksyncr_kl_api_base_url', 'https://a.klaviyo.com' ) );
		return self::allows( $base ) ? rtrim( $base, '/' ) : 'https://a.klaviyo.com';
	}
}
