<?php
/**
 * @package   clicksyncr-for-klaviyo
 * @author    clicksyncr
 * @copyright 2026 ClickSyncr
 * @license   GPL-2.0-or-later
 */

declare(strict_types=1);

namespace ClickSyncr\Klaviyo\API;

use ClickSyncr\Klaviyo\Core\SubscriberStatus;
use ClickSyncr\Klaviyo\Core\Val;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class KlaviyoClient {

	/**
	 * @readonly
	 */
	private string $api_key;
	private const API_BASE        = 'https://a.klaviyo.com/api';
	private const API_REVISION    = '2024-10-15';
	private const LIST_PAGE_LIMIT = 10;
	private const PAGE_MAX_ITER   = 50;

	/**
	 * @var string[]
	 */
	private const STANDARD_FIELDS = array(
		'first_name',
		'last_name',
		'phone_number',
		'organization',
		'title',
		'locale',
		'external_id',
	);

	private const CUSTOM_FIELDS = array(
		'address_street' => 'text',
		'address_city'   => 'text',
		'address_state'  => 'text',
		'address_zip'    => 'text',
		'country'        => 'text',
		'birthday'       => 'date',
		'age'            => 'number',
		'website'        => 'text',
		'message'        => 'text',
		'industry'       => 'text',
		'interests'      => 'array',
		'contact_method' => 'text',
		'consent'        => 'text',
		'utm_source'     => 'text',
	);

	/**
	 * @param mixed $value
	 * @return mixed
	 */
	private function property_value( $value, string $type ) {
		if ( 'array' === $type ) {
			$values = is_array( $value ) ? $value : explode( ', ', Val::flat( $value ) );
			return array_values( array_filter( array_map( static fn ( $item ): string => sanitize_text_field( Val::flat( $item ) ), $values ), static fn ( string $item ): bool => '' !== $item ) );
		}
		$value = sanitize_text_field( Val::flat( $value ) );
		if ( 'number' === $type ) {
			if ( ! is_numeric( $value ) || ! is_finite( (float) $value ) ) {
				return null;
			}
			$number = (float) $value;
			return floor( $number ) === $number ? (int) $number : $number;
		}
		if ( 'date' === $type && '' !== $value ) {
			$date = \DateTimeImmutable::createFromFormat( '!Y-m-d', $value );
			return false !== $date && $date->format( 'Y-m-d' ) === $value ? $value : null;
		}
		return $value;
	}

	public function __construct( string $api_key ) {
		$this->api_key = $api_key;
	}

	/**
	 * @return array{success:bool,message:string,data:array<mixed>}
	 */
	public function test(): array {
		$response = $this->get( '/lists/?page[size]=1' );

		return array(
			'success' => $response['success'],
			'message' => $response['success']
				? __( 'Successfully connected to Klaviyo', 'clicksyncr-for-klaviyo' )
				: Val::str_or( $response['message'], __( 'Failed to connect to Klaviyo', 'clicksyncr-for-klaviyo' ) ),
			'data'    => $response['data'],
		);
	}

	/**
	 * @return array{success:bool,message:string,data:array<mixed>}
	 */
	public function get_groups(): array {
		$rows     = array();
		$endpoint = '/lists/?fields[list]=name,opt_in_process&page[size]=' . self::LIST_PAGE_LIMIT;

		for ( $page = 0; $page < self::PAGE_MAX_ITER; $page++ ) {
			$response = $this->get( $endpoint );
			if ( ! $response['success'] ) {
				return array(
					'success' => false,
					'message' => $response['message'],
					'data'    => array(),
				);
			}

			$body = $response['data'];
			foreach ( Val::arr( $body['data'] ?? null ) as $list ) {
				$list = Val::arr( $list );
				$id   = Val::str( $list['id'] ?? '' );
				if ( '' === $id ) {
					continue;
				}
				$attributes = Val::arr( $list['attributes'] ?? null );
				$rows[]     = array(
					'id'     => $id,
					'name'   => Val::str( $attributes['name'] ?? '' ),
					'opt_in' => Val::str( $attributes['opt_in_process'] ?? '' ),
				);
			}

			$next = Val::str( Val::arr( $body['links'] ?? null )['next'] ?? '' );
			if ( '' === $next ) {
				break;
			}
			$parsed = wp_parse_url( $next );
			$path   = Val::str( is_array( $parsed ) ? ( $parsed['path'] ?? '' ) : '' );
			if ( '' === $path ) {
				break;
			}
			$endpoint = (string) substr( $path, strlen( '/api' ) );
			$query    = Val::str( is_array( $parsed ) ? ( $parsed['query'] ?? '' ) : '' );
			if ( '' !== $query ) {
				$endpoint .= '?' . $query;
			}
		}

		return array(
			'success' => true,
			'message' => '',
			'data'    => array( 'data' => $rows ),
		);
	}

	/**
	 * @return array{success:bool,message:string,data:array<mixed>}
	 */
	public function get_fields( string $group_id = '' ): array {
		unset( $group_id );
		$rows = array(
			array(
				'key'  => 'first_name',
				'name' => __( 'First Name', 'clicksyncr-for-klaviyo' ),
				'type' => 'text',
			),
			array(
				'key'  => 'last_name',
				'name' => __( 'Last Name', 'clicksyncr-for-klaviyo' ),
				'type' => 'text',
			),
			array(
				'key'  => 'phone_number',
				'name' => __( 'Phone Number', 'clicksyncr-for-klaviyo' ),
				'type' => 'phone',
			),
			array(
				'key'  => 'organization',
				'name' => __( 'Organization', 'clicksyncr-for-klaviyo' ),
				'type' => 'text',
			),
			array(
				'key'  => 'title',
				'name' => __( 'Title', 'clicksyncr-for-klaviyo' ),
				'type' => 'text',
			),
		);
		foreach ( self::CUSTOM_FIELDS as $key => $type ) {
			$rows[] = array(
				'key'  => $key,
				'name' => ucwords( str_replace( '_', ' ', $key ) ),
				'type' => $type,
			);
		}
		return array(
			'success' => true,
			'message' => '',
			'data'    => array( 'data' => $rows ),
		);
	}

	/**
	 * @param array<array-key,mixed> $subscriber_data
	 * @return array<array-key,mixed>
	 */
	public function keep( string $group_id, array $subscriber_data ): array {
		return $this->subscribe( $group_id, $subscriber_data, array(), SubscriberStatus::Unconfirmed, true );
	}

	/**
	 * @param array<array-key,mixed>  $subscriber_data Keyed by field key, plus 'email'.
	 * @param array<string,string> $field_names     Unused: Klaviyo keys are the wire names.
	 * @return array<array-key,mixed>
	 */
	public function subscribe(
		string $group_id,
		array $subscriber_data,
		array $field_names = array(),
		?string $status = SubscriberStatus::Active,
		bool $keep = false
	): array {
		unset( $field_names );

		$email = sanitize_email( Val::str( $subscriber_data['email'] ?? '' ) );
		if ( '' === $email ) {
			return array(
				'success' => false,
				'message' => __( 'Email is required', 'clicksyncr-for-klaviyo' ),
			);
		}

		if ( '' === $group_id ) {
			return array(
				'success' => false,
				'message' => __( 'No Klaviyo list selected', 'clicksyncr-for-klaviyo' ),
			);
		}

		$attributes = array( 'email' => $email );
		$properties = array();
		foreach ( $subscriber_data as $key => $value ) {
			if ( 'email' === $key ) {
				continue;
			}
			$value = $this->property_value( $value, self::CUSTOM_FIELDS[ $key ] ?? 'text' );
			if ( null === $value || '' === $value || array() === $value ) {
				continue;
			}
			if ( in_array( $key, self::STANDARD_FIELDS, true ) ) {
				$attributes[ (string) $key ] = $value;
			} else {
				$properties[ (string) $key ] = $value;
			}
		}

		if ( array() !== $properties ) {
			$attributes['properties'] = $properties;
		}

		$step1 = $this->post(
			'/profile-import/',
			array(
				'data' => array(
					'type'       => 'profile',
					'attributes' => $attributes,
				),
			)
		);
		if ( ! $step1['success'] ) {
			return $step1;
		}

		$profile_id = Val::str( Val::arr( $step1['data']['data'] ?? null )['id'] ?? '' );
		if ( '' === $profile_id ) {
			return array(
				'success' => false,
				'message' => __( 'Klaviyo profile-import did not return a profile ID', 'clicksyncr-for-klaviyo' ),
				'data'    => $step1['data'],
			);
		}

		if ( $keep ) {
			return array(
				'success' => true,
				'kept'    => true,
				'message' => 'Saved as a profile with no list and no consent. The consent box was not ticked.',
				'data'    => array( 'profile_id' => $profile_id ),
			);
		}

		$step2 = $this->post(
			'/lists/' . rawurlencode( $group_id ) . '/relationships/profiles/',
			array(
				'data' => array(
					array(
						'type' => 'profile',
						'id'   => $profile_id,
					),
				),
			)
		);
		if ( ! $step2['success'] ) {
			return array(
				'success' => false,
				'message' => sprintf(
					/* translators: 1: profile id, 2: error detail */
					__( 'Profile %1$s created but failed to add to list: %2$s', 'clicksyncr-for-klaviyo' ),
					$profile_id,
					$step2['message']
				),
				'data'    => array( 'profile_id' => $profile_id ),
			);
		}

		if ( SubscriberStatus::Unconfirmed !== $status ) {
			$job = $this->post(
				'/profile-subscription-bulk-create-jobs/',
				array(
					'data' => array(
						'type'          => 'profile-subscription-bulk-create-job',
						'attributes'    => array(
							'custom_source' => 'ClickSyncr',
							'profiles'      => array(
								'data' => array(
									array(
										'type'       => 'profile',
										'attributes' => array(
											'email' => $email,
											'subscriptions' => array(
												'email' => array(
													'marketing' => array( 'consent' => 'SUBSCRIBED' ),
												),
											),
										),
									),
								),
							),
						),
						'relationships' => array(
							'list' => array(
								'data' => array(
									'type' => 'list',
									'id'   => $group_id,
								),
							),
						),
					),
				)
			);
			if ( ! $job['success'] ) {
				return array(
					'success' => false,
					'message' => sprintf(
						/* translators: %s: error detail */
						__( 'Added to the list, but recording consent failed: %s', 'clicksyncr-for-klaviyo' ),
						$job['message']
					),
					'data'    => array( 'profile_id' => $profile_id ),
				);
			}
		}

		return array(
			'success' => true,
			'message' => '',
			'data'    => array(
				'profile_id' => $profile_id,
				'list_id'    => $group_id,
			),
		);
	}

	/**
	 * @return array{success:bool,message:string,data:array<mixed>}
	 */
	private function get( string $endpoint ): array {
		return $this->request( 'GET', $endpoint );
	}

	/**
	 * @param array<array-key,mixed> $data
	 * @return array{success:bool,message:string,data:array<mixed>}
	 */
	private function post( string $endpoint, array $data = array() ): array {
		return $this->request( 'POST', $endpoint, $data );
	}

	/**
	 * @param array<array-key,mixed> $data
	 * @return array{success:bool,message:string,data:array<mixed>}
	 */
	private function request( string $method, string $endpoint, array $data = array() ): array {
		$args = array(
			'method'     => $method,
			'headers'    => array(
				'Authorization' => 'Klaviyo-API-Key ' . $this->api_key,
				'revision'      => self::API_REVISION,
				'Content-Type'  => 'application/vnd.api+json',
				'Accept'        => 'application/vnd.api+json',
			),
			'timeout'    => 30,
			'user-agent' => 'ClickSyncr-Klaviyo/' . SYNCR_KL_VER . ' (WordPress)',
		);

		if ( array() !== $data && in_array( $method, array( 'POST', 'PUT' ), true ) ) {
			$body = wp_json_encode( $data );
			if ( ! is_string( $body ) ) {
				return array(
					'success' => false,
					'message' => __( 'Failed to encode request', 'clicksyncr-for-klaviyo' ),
					'data'    => array(),
				);
			}
			$args['body'] = $body;
		}

		$url      = self::API_BASE . $endpoint;
		$response = wp_remote_request( $url, $args );

		return $this->parse_response( $response );
	}

	/**
	 * @param array<mixed>|\WP_Error $response
	 * @return array{success:bool,message:string,data:array<mixed>}
	 */
	private function parse_response( $response ): array {
		if ( is_wp_error( $response ) ) {
			return array(
				'success' => false,
				'message' => $response->get_error_message(),
				'data'    => array(),
			);
		}

		$status_code = wp_remote_retrieve_response_code( $response );
		$body        = (string) wp_remote_retrieve_body( $response );
		$data        = Val::arr( '' !== $body ? json_decode( $body, true ) : array() );

		if ( in_array( $status_code, array( 200, 201, 202, 204 ), true ) ) {
			return array(
				'success' => true,
				'message' => '',
				'data'    => $data,
			);
		}

		$first   = Val::arr( $data['errors'] ?? null )[0] ?? null;
		$message = is_array( $first )
			? Val::str( $first['detail'] ?? $first['title'] ?? '' )
			: Val::str( $first );

		return array(
			'success' => false,
			'message' => Val::str_or( $message, __( 'API request failed', 'clicksyncr-for-klaviyo' ) ),
			'data'    => $data,
		);
	}
}
