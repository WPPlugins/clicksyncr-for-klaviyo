<?php
/**
 * @package   clicksyncr-for-klaviyo
 * @author    clicksyncr
 * @copyright 2026 ClickSyncr
 * @license   GPL-2.0-or-later
 */

declare(strict_types=1);

namespace ClickSyncr\Klaviyo\Core;

use ClickSyncr\Klaviyo\API\KlaviyoClient;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class SubscriberSync {

	/**
	 * @param array<string,string> $subscriber_data
	 * @param array<array-key,mixed>  $form_data The builder's posted values, when it has them.
	 * @return array<array-key,mixed>
	 */
	public static function push(
		string $api_key,
		string $group_id,
		array $subscriber_data,
		?string $status = SubscriberStatus::Active,
		?string $builder = null,
		int $form_id = 0,
		array $form_data = array()
	): array {

		$push = Val::arr(
			apply_filters(
				'clicksyncr_kl_push',
				array(
					'group_id'   => $group_id,
					'subscriber' => $subscriber_data,
					'status'     => $status,
					'form_data'  => $form_data,
				),
				$builder,
				$form_id
			)
		);

		$group_id = Val::str( $push['group_id'] ?? '' );

		$subscriber = array();
		foreach ( Val::arr( $push['subscriber'] ?? null ) as $field_key => $field_value ) {
			if ( is_scalar( $field_value ) ) {
				$subscriber[ (string) $field_key ] = (string) $field_value;
			}
		}
		$subscriber_data = $subscriber;

		$raw_status = $push['status'] ?? null;
		if ( ( is_string( $raw_status ) && in_array( $raw_status, SubscriberStatus::cases(), true ) ) || null === $raw_status ) {
			$status = $raw_status;
		}

		$email = $subscriber_data['email'] ?? '';

		if ( '' === $api_key ) {
			$result = array(
				'success' => false,
				'skipped' => true,
				'message' => 'Nothing was sent. This form has no API key.',
			);
		} elseif ( '' === $group_id || ! is_email( $email ) ) {
			$result = array(
				'success' => false,
				'skipped' => true,
				'message' => '' !== Val::str( $push['skip_reason'] ?? '' ) ? Val::str( $push['skip_reason'] ) : 'not configured or email missing/invalid',
			);
		} elseif ( DeliveryPolicy::blocked( $status, $builder, $form_id ) && ! empty( $push['keep_unticked'] ) ) {
			$result = ( new KlaviyoClient( $api_key ) )->keep( $group_id, $subscriber_data );
		} elseif ( DeliveryPolicy::blocked( $status, $builder, $form_id ) ) {
			$result = array(
				'success' => false,
				'skipped' => true,
				'message' => 'Nothing was sent. Consent was not given.',
			);
		} else {
			$client = new KlaviyoClient( $api_key );
			$result = $client->subscribe( $group_id, $subscriber_data, Catalog::field_names( $api_key, $group_id ), $status );
		}

		if ( null !== $builder ) {
			SyncStats::record( $result, $builder, $form_id );
		}

		self::log( $result, null !== $builder ? $builder . ' form ' . $form_id : '' );

		do_action( 'clicksyncr_kl_synced', $result, $subscriber_data, $builder, $form_id );

		return $result;
	}

	/**
	 * @param array<array-key,mixed> $result
	 */
	private static function log( array $result, string $context ): void {
		if ( ! defined( 'WP_DEBUG_LOG' ) || ! WP_DEBUG_LOG ) {
			return;
		}

		$tag = '[clicksyncr-for-klaviyo]' . ( '' !== $context ? " {$context}:" : '' );

		if ( empty( $result['success'] ) && empty( $result['skipped'] ) ) {
			$message = Val::str( $result['message'] ?? '' );
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- gated on WP_DEBUG_LOG.
			error_log( "{$tag} subscribe failed: " . ( '' !== $message ? $message : 'unknown error' ) );
		} elseif ( ! empty( $result['degraded'] ) ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- gated on WP_DEBUG_LOG.
			error_log( "{$tag} synced but dropped invalid field(s): " . implode( ', ', Val::str_list( $result['dropped_fields'] ?? null ) ) );
		}
	}
}
