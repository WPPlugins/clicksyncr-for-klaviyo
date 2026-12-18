<?php
/**
 * Plugin Name: ClickSyncr for Klaviyo – Contact Form 7, WPForms, Gravity Forms, Ninja Forms, Fluent Forms, Formidable & Forminator
 * Plugin URI: https://clicksyncr.com/integrations/klaviyo
 * Description: Connect your forms to Klaviyo. Sync every submission from Contact Form 7, WPForms, Gravity Forms, Ninja Forms, Fluent Forms, Formidable, or Forminator to a Klaviyo list as a subscriber, with field mapping and consent control.
 * Version: 26.12.17.15
 * Author: ClickSyncr
 * Author URI: https://profiles.wordpress.org/clicksyncr
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: clicksyncr-for-klaviyo
 * Domain Path: /languages
 * Requires at least: 6.7
 * Requires PHP: 7.4
 *
 * @package ClickSyncr_Klaviyo
 * @since 26.05.12.02
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


define( 'SYNCR_KL_FILE', __FILE__ );
define( 'SYNCR_KL_DIR', plugin_dir_path( __FILE__ ) );
define( 'SYNCR_KL_URL', plugin_dir_url( __FILE__ ) );
define( 'SYNCR_KL_BASENAME', plugin_basename( __FILE__ ) );


require_once SYNCR_KL_DIR . 'includes/bootstrap.php';
