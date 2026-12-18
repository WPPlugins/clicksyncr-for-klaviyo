<?php
/**
 * @package   clicksyncr-for-klaviyo
 * @author    clicksyncr
 * @copyright 2026 ClickSyncr
 * @license   GPL-2.0-or-later
 */

declare(strict_types=1);

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

function syncr_kl_uninstall(): void {

	$syncr_uploads = wp_upload_dir( null, false );
	$syncr_klg_dir = is_array( $syncr_uploads ) && empty( $syncr_uploads['error'] ) && '' !== (string) ( $syncr_uploads['basedir'] ?? '' )
		? rtrim( (string) $syncr_uploads['basedir'], '/' ) . '/clicksyncr'
		: '';
	if ( '' !== $syncr_klg_dir ) {
		foreach ( (array) glob( $syncr_klg_dir . '/clicksyncr-for-klaviyo-*.log*' ) as $syncr_klg ) {
			if ( is_string( $syncr_klg ) && is_file( $syncr_klg ) ) {
				wp_delete_file( $syncr_klg );
			}
		}
	}
	delete_option( 'syncr_kl_log_token' );
	delete_option( 'syncr_kl_current' );
	delete_site_option( 'syncr_kl_current_default' );
}

syncr_kl_uninstall();
