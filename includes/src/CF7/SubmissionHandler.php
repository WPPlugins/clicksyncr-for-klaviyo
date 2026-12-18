<?php
/**
 * @package   clicksyncr-for-klaviyo
 * @author    clicksyncr
 * @copyright 2026 ClickSyncr
 * @license   GPL-2.0-or-later
 */

declare(strict_types=1);

namespace ClickSyncr\Klaviyo\CF7;

use ClickSyncr\Klaviyo\Core\Advanced;
use ClickSyncr\Klaviyo\Core\Builder;
use ClickSyncr\Klaviyo\Core\Credentials;
use ClickSyncr\Klaviyo\Core\Dispatch;
use ClickSyncr\Klaviyo\Core\Settings;
use ClickSyncr\Klaviyo\Core\StatusPreference;
use ClickSyncr\Klaviyo\Core\StatusResolver;
use ClickSyncr\Klaviyo\Core\SubscriberSync;
use ClickSyncr\Klaviyo\Core\Val;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class SubmissionHandler {

	public function __construct() {
		add_action( 'wpcf7_before_send_mail', array( $this, 'handle_submission' ), 10, 3 );
	}

	/**
	 * @param \WPCF7_ContactForm $contact_form
	 * @param bool               $abort
	 * @param \WPCF7_Submission  $submission
	 */
	public function handle_submission( $contact_form, &$abort, $submission ): void {
		$form_id = (int) $contact_form->id();

		if ( ! Settings::is_configured( $form_id ) ) {
			return;
		}

		$field_map = Val::arr( Settings::get( $form_id, 'field_map', array() ) );
		if ( ! FieldMapper::has_email_mapping( $field_map ) ) {
			Advanced::log( 'warning', 'Nothing was sent for form ' . $form_id . ': no form field is matched to the email address.' );

			return;
		}

		$posted_data = Val::arr( $submission->get_posted_data() );

		Dispatch::later(
			array( SubscriberSync::class, 'push' ),
			array(
				Credentials::resolve( Val::str( Settings::get( $form_id, 'api_key' ) ) ),
				Val::str( Settings::get( $form_id, 'group_id' ) ),
				FieldMapper::map_fields( $posted_data, $field_map ),
				StatusResolver::resolve(
					StatusPreference::from_setting( Settings::get( $form_id, 'status_preference' ) ),
					Val::str( Settings::get( $form_id, 'consent_field', '' ) ),
					$posted_data,
					StatusResolver::kind( ( new \ClickSyncr\Klaviyo\Builders\CF7() )->fields( $form_id ), Val::str( Settings::get( $form_id, 'consent_field', '' ) ) )
				),
				Builder::CF7,
				$form_id,
				$posted_data,
			)
		);
	}
}
