<?php
/**
 * @package   clicksyncr-for-klaviyo
 * @author    clicksyncr
 * @copyright 2026 ClickSyncr
 * @license   GPL-2.0-or-later
 */

declare(strict_types=1);

namespace ClickSyncr\Klaviyo\REST;

use ClickSyncr\Klaviyo\API\KlaviyoClient;
use ClickSyncr\Klaviyo\CF7\FieldService;
use ClickSyncr\Klaviyo\Core\Builder;
use ClickSyncr\Klaviyo\Core\Catalog;
use ClickSyncr\Klaviyo\Core\Credentials;
use ClickSyncr\Klaviyo\Core\Settings;
use ClickSyncr\Klaviyo\Core\StatusPreference;
use ClickSyncr\Klaviyo\Core\Val;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Controller {
	use Permissions;
	use Connection;

	private const REST_NAMESPACE = 'clicksyncr-kl/v1';

	private const FIELD_ORDER = array( 'email', 'name', 'last_name', 'phone', 'company', 'city', 'country', 'state', 'z_i_p' );

	public function __construct() {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	public function register_routes(): void {
		$routes = array(
			'/sync'          => array( 'connect', 'check_permissions' ),
			'/groups'        => array( 'get_groups', 'check_permissions' ),
			'/fields'        => array( 'get_fields', 'check_permissions' ),
			'/save-api-key'  => array( 'save_api_key', 'check_credential_permissions' ),
			'/save-settings' => array( 'save_settings', 'check_permissions' ),
		);

		foreach ( $routes as $route => $handlers ) {
			list( $callback, $permission ) = $handlers;
			register_rest_route(
				self::REST_NAMESPACE,
				$route,
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, $callback ),
					'permission_callback' => array( $this, $permission ),
				)
			);
		}

		register_rest_route(
			self::REST_NAMESPACE,
			'/cf7-fields/(?P<form_id>\d+)',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'get_cf7_fields' ),
				'permission_callback' => array( $this, 'check_permissions' ),
				'args'                => array(
					'form_id' => array(
						'required'          => true,
						'validate_callback' => static fn ( $param ): bool => is_numeric( $param ),
					),
				),
			)
		);
	}





	private function get_api_key( \WP_REST_Request $request ): string {
		$params = Val::arr( $request->get_json_params() );
		$key    = Val::str( $params['api_key'] ?? null );
		if ( '' === $key ) {
			$key = Val::str( $request->get_param( 'api_key' ) );
		}

		return '' !== $key ? $key : $this->saved_key( $request );
	}

	private function saved_key( \WP_REST_Request $request ): string {
		$params  = Val::arr( $request->get_json_params() );
		$form_id = Val::int( $params['form_id'] ?? $request->get_param( 'form_id' ) );
		if ( $form_id <= 0 ) {
			return '';
		}
		$adapter = $this->adapter( $request );

		return null !== $adapter ? $adapter->key( $form_id ) : ( new \ClickSyncr\Klaviyo\Builders\CF7() )->key( $form_id );
	}

	private function adapter( \WP_REST_Request $request ): ?\ClickSyncr\Klaviyo\Builders\Adapter {
		$params  = Val::arr( $request->get_json_params() );
		$builder = sanitize_key( Val::str( $params['builder'] ?? $request->get_param( 'builder' ) ) );
		$case    = '' === $builder ? null : Builder::tryFrom( $builder );
		if ( null === $case || Builder::CF7 === $case ) {
			return null;
		}
		$class = Builder::adapter( $case );

		return class_exists( $class ) ? new $class() : null;
	}

	public function connect( \WP_REST_Request $request ): \WP_REST_Response {
		$api_key = $this->get_api_key( $request );

		if ( '' === $api_key ) {
			return $this->error_missing_key();
		}

		$response = ( new KlaviyoClient( sanitize_text_field( $api_key ) ) )->test();

		return new \WP_REST_Response( $response, $response['success'] ? 200 : 400 );
	}

	public function get_groups( \WP_REST_Request $request ): \WP_REST_Response {
		$api_key = $this->get_api_key( $request );

		if ( '' === $api_key ) {
			return $this->error_missing_key();
		}

		$response = Catalog::panel_response( sanitize_text_field( $api_key ), 'groups' );

		if ( ! $response['success'] ) {
			return new \WP_REST_Response( $response, 400 );
		}

		$field_count = count( Catalog::fields( sanitize_text_field( $api_key ) ) );

		$groups = array();
		foreach ( Val::arr( $response['data']['data'] ?? null ) as $group ) {
			$group = Val::arr( $group );
			$id    = Val::str( $group['id'] ?? '' );

			$groups[] = array(
				'id'    => $id,
				'label' => Catalog::group_label(
					Val::str( $group['name'] ?? '' ),
					Catalog::opt_in_label( Val::str( $group['opt_in'] ?? '' ) ),
					$field_count
				),
			);
		}

		return new \WP_REST_Response(
			array(
				'success' => true,
				'data'    => $groups,
			),
			200
		);
	}

	public function get_fields( \WP_REST_Request $request ): \WP_REST_Response {
		$api_key = $this->get_api_key( $request );

		if ( '' === $api_key ) {
			return $this->error_missing_key();
		}

		$response = Catalog::panel_response( sanitize_text_field( $api_key ), 'fields' );

		if ( ! $response['success'] ) {
			return new \WP_REST_Response( $response, 400 );
		}

		$raw_fields = Val::arr( $response['data']['data'] ?? null );

		return new \WP_REST_Response(
			array(
				'success' => true,
				'data'    => $this->mappable_fields( $raw_fields ),
			),
			200
		);
	}

	/**
	 * @param array<mixed> $raw_fields
	 * @return list<array{id:string,label:string,type:string}>
	 */
	private function mappable_fields( array $raw_fields ): array {
		$all = array(
			array(
				'id'    => 'email',
				'label' => __( 'Email', 'clicksyncr-for-klaviyo' ),
				'type'  => 'text',
			),
		);

		foreach ( $raw_fields as $field ) {
			$field = Val::arr( $field );
			$key   = Val::str( $field['key'] ?? '' );
			if ( '' === $key ) {
				continue;
			}
			$label = Val::str( $field['name'] ?? '' );
			$type  = Val::str( $field['type'] ?? '' );
			$all[] = array(
				'id'    => $key,
				'label' => '' !== $label ? $label : $key,
				'type'  => '' !== $type ? $type : 'text',
			);
		}

		$order    = array_flip( self::FIELD_ORDER );
		$max_rank = count( self::FIELD_ORDER );

		usort(
			$all,
			static fn ( array $a, array $b ): int =>
				( $order[ $a['id'] ] ?? $max_rank ) <=> ( $order[ $b['id'] ] ?? $max_rank )
		);

		return $all;
	}

	public function get_cf7_fields( \WP_REST_Request $request ): \WP_REST_Response {
		return new \WP_REST_Response(
			array(
				'success' => true,
				'data'    => FieldService::get_form_fields( Val::int( $request->get_param( 'form_id' ) ) ),
			),
			200
		);
	}



	public function save_settings( \WP_REST_Request $request ): \WP_REST_Response {
		$params  = Val::arr( $request->get_json_params() );
		$form_id = Val::int( $params['form_id'] ?? 0 );

		if ( $form_id <= 0 ) {
			return $this->error( __( 'Form ID is required', 'clicksyncr-for-klaviyo' ) );
		}

		if ( isset( $params['group_id'] ) ) {
			Settings::update( $form_id, 'group_id', sanitize_text_field( Val::str( $params['group_id'] ) ) );
		}

		if ( array_key_exists( 'consent_field', $params ) ) {
			Settings::update( $form_id, 'consent_field', sanitize_text_field( Val::str( $params['consent_field'] ) ) );
		}

		if ( array_key_exists( 'status_preference', $params ) ) {
			Settings::update( $form_id, 'status_preference', StatusPreference::from_setting( $params['status_preference'] ) );
		}

		if ( isset( $params['field_map'] ) ) {
			$clean_map = array();
			foreach ( Val::arr( $params['field_map'] ) as $entry ) {
				$entry    = Val::arr( $entry );
				$kl_field = sanitize_text_field( Val::str( $entry['kl_field'] ?? '' ) );
				if ( '' === $kl_field ) {
					continue;
				}
				$clean_map[] = array(
					'kl_field'  => $kl_field,
					'cf7_field' => sanitize_text_field( Val::str( $entry['cf7_field'] ?? '' ) ),
				);
			}
			Settings::update( $form_id, 'field_map', $clean_map );
		}

		return new \WP_REST_Response(
			array(
				'success' => true,
				'message' => __( 'Settings saved', 'clicksyncr-for-klaviyo' ),
			),
			200
		);
	}

	private function error_missing_key(): \WP_REST_Response {
		return $this->error( __( 'API key is required', 'clicksyncr-for-klaviyo' ) );
	}

	private function error( string $message ): \WP_REST_Response {
		return new \WP_REST_Response(
			array(
				'success' => false,
				'message' => $message,
			),
			400
		);
	}
}
