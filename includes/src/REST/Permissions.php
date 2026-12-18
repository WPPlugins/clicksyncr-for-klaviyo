<?php

declare(strict_types=1);

namespace ClickSyncr\Klaviyo\REST;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait Permissions {
	/** @return true|\WP_Error */
	public function check_permissions( \WP_REST_Request $request ) {
		return \ClickSyncr\Klaviyo\Core\Access::rest_permission( $request );
	}
	/** @return true|\WP_Error */
	public function check_credential_permissions( \WP_REST_Request $request ) {
		return \ClickSyncr\Klaviyo\Core\Access::rest_permission( $request );
	}
}
