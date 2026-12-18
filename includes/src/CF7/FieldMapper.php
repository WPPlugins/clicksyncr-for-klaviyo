<?php
/**
 * @package   clicksyncr-for-klaviyo
 * @author    clicksyncr
 * @copyright 2026 ClickSyncr
 * @license   GPL-2.0-or-later
 */

declare(strict_types=1);

namespace ClickSyncr\Klaviyo\CF7;

use ClickSyncr\Klaviyo\Core\Val;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class FieldMapper {

	/**
	 * @param array<mixed> $field_map
	 */
	public static function has_email_mapping( array $field_map ): bool {
		foreach ( $field_map as $mapping ) {
			$mapping = Val::arr( $mapping );
			if ( 'email' === Val::str( $mapping['kl_field'] ?? '' ) && '' !== Val::str( $mapping['cf7_field'] ?? '' ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * @param array<mixed> $posted_data
	 * @param array<mixed> $field_map
	 * @return array<string,string>
	 */
	public static function map_fields( array $posted_data, array $field_map ): array {
		$subscriber_data = array();

		foreach ( $field_map as $mapping ) {
			$mapping   = Val::arr( $mapping );
			$provider_field  = Val::str( $mapping['kl_field'] ?? '' );
			$cf7_field = Val::str( $mapping['cf7_field'] ?? '' );
			if ( '' === $provider_field || '' === $cf7_field ) {
				continue;
			}

			$value = Val::flat( $posted_data[ $cf7_field ] ?? '' );
			if ( '' === $value ) {
				continue;
			}

			$subscriber_data[ $provider_field ] = sanitize_text_field( $value );
		}

		return $subscriber_data;
	}
}
