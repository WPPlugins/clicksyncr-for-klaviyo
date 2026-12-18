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

final class Catalog {

	private const TTL_SUCCESS  = 900;
	private const TTL_COOLDOWN = 120;
	private const TIMEOUT      = 8;

	/**
	 * @return array<int,mixed>
	 */
	public static function groups( string $api_key ): array {
		return array_values( self::cached( $api_key, 'groups' ) );
	}

	/**
	 * @return array<int,mixed>
	 */
	public static function fields( string $api_key, string $group_id = '' ): array {
		unset( $group_id );
		if ( '' === $api_key ) {
			return array();
		}

		$response = ( new KlaviyoClient( $api_key ) )->get_fields();

		return array_values( Val::arr( $response['data']['data'] ?? null ) );
	}

	public static function double_optin( string $api_key, string $group_id = '' ): ?bool {
		if ( '' === $api_key || '' === $group_id ) {
			return null;
		}

		foreach ( self::groups( $api_key ) as $group ) {
			$group = Val::arr( $group );
			if ( Val::str( $group['id'] ?? '' ) === $group_id ) {
				switch ( Val::str( $group['opt_in'] ?? '' ) ) {
					case 'double_opt_in':
						return true;
					case 'single_opt_in':
						return false;
					default:
						return null;
				}
			}
		}

		return null;
	}

	/**
	 * @return array<string,string>
	 */
	public static function group_options( string $api_key ): array {
		$field_count = count( self::fields( $api_key ) );

		$options = array();
		foreach ( self::groups( $api_key ) as $group ) {
			$group = Val::arr( $group );
			$id    = Val::str( $group['id'] ?? '' );
			if ( '' !== $id ) {
				$options[ $id ] = self::group_label(
					Val::str_or( $group['name'] ?? '', $id ),
					self::opt_in_label( Val::str( $group['opt_in'] ?? '' ) ),
					$field_count
				);
			}
		}
		return $options;
	}

	public static function opt_in_label( string $opt_in ): string {
		switch ( $opt_in ) {
			case 'double_opt_in':
				return __( 'double opt-in', 'clicksyncr-for-klaviyo' );
			case 'single_opt_in':
				return __( 'single opt-in', 'clicksyncr-for-klaviyo' );
			default:
				return __( 'opt-in unknown', 'clicksyncr-for-klaviyo' );
		}
	}

	public static function group_label( string $name, string $opt_in_label, int $fields ): string {
		return sprintf(
			/* translators: 1: list name, 2: opt-in mode phrase, 3: field count phrase */
			__( '%1$s (%2$s, %3$s)', 'clicksyncr-for-klaviyo' ),
			$name,
			$opt_in_label,
			sprintf(
				/* translators: %s: number of mappable Klaviyo fields */
				_n( '%s field', '%s fields', $fields, 'clicksyncr-for-klaviyo' ),
				number_format_i18n( $fields )
			)
		);
	}

	/**
	 * @return array<string,string>
	 */
	public static function mappable_fields( string $api_key, string $group_id = '' ): array {
		return array_map(
			static fn ( array $f ): string => $f['label'],
			self::mappable_fields_typed( $api_key, $group_id )
		);
	}

	/**
	 * @return array<string,array{label:string,type:string}>
	 */
	public static function mappable_fields_typed( string $api_key, string $group_id = '' ): array {
		$fields = array();
		foreach ( self::fields( $api_key, $group_id ) as $field ) {
			$field = Val::arr( $field );
			$key   = Val::str( $field['key'] ?? '' );
			if ( '' !== $key && 'email' !== $key ) {
				$fields[ $key ] = array(
					'label' => Val::str_or( $field['name'] ?? '', $key ),
					'type'  => Val::str_or( $field['type'] ?? '', 'text' ),
				);
			}
		}
		return $fields;
	}

	public static function label_with_type( string $label, string $type ): string {
		return $label . ' · [' . ( '' !== $type ? $type : 'text' ) . ']';
	}

	/**
	 * @return array<string,string>
	 */
	public static function field_types( string $api_key, string $group_id = '' ): array {
		$types = array();
		foreach ( self::fields( $api_key, $group_id ) as $field ) {
			$field = Val::arr( $field );
			$key   = Val::str( $field['key'] ?? '' );
			if ( '' !== $key ) {
				$types[ $key ] = Val::str_or( $field['type'] ?? '', 'text' );
			}
		}
		return $types;
	}

	/**
	 * @return array<string,string>
	 */
	public static function field_names( string $api_key, string $group_id = '' ): array {
		$names = array();
		foreach ( self::fields( $api_key, $group_id ) as $field ) {
			$field = Val::arr( $field );
			$key   = Val::str( $field['key'] ?? '' );
			if ( '' !== $key ) {
				$names[ $key ] = Val::str_or( $field['name'] ?? '', $key );
			}
		}
		return $names;
	}

	public static function cache_key( string $what, string $api_key ): string {
		return 'syncr_kl_cat_' . hash( 'sha256', $what . '|' . $api_key );
	}

	/**
	 * @return \Closure(array<string,mixed>):array<string,mixed>
	 */
	private static function timeout_cap(): \Closure {
		return static function ( array $args ): array {
			$args['timeout'] = min( (float) ( $args['timeout'] ?? self::TIMEOUT ), (float) self::TIMEOUT );
			return $args;
		};
	}

	/**
	 * @return array<mixed>
	 */
	private static function cached( string $api_key, string $what ): array {
		if ( '' === $api_key ) {
			return array();
		}

		$transient = self::cache_key( $what, $api_key );
		$cached    = get_transient( $transient );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		$cap = self::timeout_cap();
		add_filter( 'http_request_args', $cap, 99 );

		$response = ( new KlaviyoClient( $api_key ) )->get_groups();

		remove_filter( 'http_request_args', $cap, 99 );

		$success = ! empty( $response['success'] );
		$rows    = Val::arr( $response['data']['data'] ?? null );

		set_transient( $transient, $rows, $success ? self::TTL_SUCCESS : self::TTL_COOLDOWN );

		return $rows;
	}

	/**
	 * @return array{success:bool,message:string,data:array<mixed>}
	 */
	public static function panel_response( string $api_key, string $what ): array {
		$transient = self::cache_key( 'panel_' . $what, $api_key );
		$cached    = get_transient( $transient );
		if ( is_array( $cached ) && ! empty( $cached['success'] ) ) {
			return array(
				'success' => true,
				'message' => '',
				'data'    => Val::arr( $cached['data'] ?? null ),
			);
		}

		$cap = self::timeout_cap();
		add_filter( 'http_request_args', $cap, 99 );

		$client   = new KlaviyoClient( $api_key );
		$response = ( 'fields' === $what || strncmp( $what, 'fields_', strlen( 'fields_' ) ) === 0 )
			? $client->get_fields()
			: $client->get_groups();

		remove_filter( 'http_request_args', $cap, 99 );

		if ( ! empty( $response['success'] ) ) {
			set_transient( $transient, $response, self::TTL_SUCCESS );
			set_transient( self::cache_key( $what, $api_key ), Val::arr( $response['data']['data'] ?? null ), self::TTL_SUCCESS );
		}

		return $response;
	}

	/** @return list<array{value:string,label:string,group:string}> */
	public static function rule_targets( string $api_key ): array {
		unset( $api_key );
		return array();
	}
}
