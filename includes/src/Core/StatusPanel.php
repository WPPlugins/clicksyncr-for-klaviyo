<?php
/**
 * @package   clicksyncr-for-klaviyo
 * @author    clicksyncr
 * @copyright 2026 ClickSyncr
 * @license   GPL-2.0-or-later
 */

declare(strict_types=1);

namespace ClickSyncr\Klaviyo\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


final class StatusPanel {

	private const SETTINGS_URL = 'https://www.klaviyo.com/lists';
	private const LEARN_URL    = 'https://clicksyncr.com/integrations/klaviyo';

	public static function heading(): string {
		return __( 'Override for this form', 'clicksyncr-for-klaviyo' );
	}

	public static function status_label(): string {
		return __( 'Subscriber status', 'clicksyncr-for-klaviyo' );
	}

	public static function consent_label(): string {
		return __( 'Consent field', 'clicksyncr-for-klaviyo' );
	}

	public static function consent_placeholder(): string {
		return __( 'Not used', 'clicksyncr-for-klaviyo' );
	}

	public static function kept_state(): string {
		return 'Never subscribed';
	}

	public static function consent_description(): string {
		return __( 'Ticked subscribes them. Unticked is saved as Never subscribed when the rule above sends every submission; otherwise nothing is sent.', 'clicksyncr-for-klaviyo' );
	}

	public static function banner( string $api_key, string $group_id = '' ): string {
		return self::banner_for( Catalog::double_optin( $api_key, $group_id ) );
	}

	public static function intro( string $api_key, string $group_id = '' ): string {
		return self::banner( $api_key, $group_id ) . self::hinge_html();
	}

	public static function hinge_html(): string {
		return '<p style="margin:14px 0 2px;font-size:12px;font-weight:700;letter-spacing:.06em;text-transform:uppercase;color:#787c82">'
			. esc_html( self::heading() ) . '</p>';
	}

	/**
	 * @return array<string,string>
	 */
	public static function status_options( string $api_key, string $group_id = '' ): array {
		return self::status_options_for( Catalog::double_optin( $api_key, $group_id ) );
	}

	public static function banner_for( ?bool $double_optin ): string {
		switch ( true ) {
			case true === $double_optin:
				$state = __( 'On', 'clicksyncr-for-klaviyo' );
				break;
			case false === $double_optin:
				$state = __( 'Off', 'clicksyncr-for-klaviyo' );
				break;
			default:
				$state = __( 'No list selected', 'clicksyncr-for-klaviyo' );
				break;
		}

		switch ( true ) {
			case true === $double_optin:
				$outcome = __( 'New subscribers must confirm by email before they can be contacted.', 'clicksyncr-for-klaviyo' );
				break;
			case false === $double_optin:
				$outcome = __( 'New subscribers become subscribed right away.', 'clicksyncr-for-klaviyo' );
				break;
			default:
				$outcome = __( 'Select a list to see its opt-in setting. The list\'s own setting applies unless this form overrides the status below.', 'clicksyncr-for-klaviyo' );
				break;
		}

		$badge = true === $double_optin
			? 'background:#eafaf1;border-color:#b6ecd0;color:#068a4b'
			: 'background:#fff;border-color:#c3c4c7;color:#50575e';

		return '<div style="border:1px solid #c5d9ed;background:#f0f6fc;border-radius:6px;padding:12px 14px;margin:12px 0">'
			. '<div style="font-size:11px;font-weight:700;letter-spacing:.06em;text-transform:uppercase;color:#135e96">'
			. esc_html__( 'Your list\'s Klaviyo setting', 'clicksyncr-for-klaviyo' )
			. '</div>'
			. '<p style="margin:8px 0 0;font-size:14px"><strong>'
			. esc_html__( 'Double opt-in', 'clicksyncr-for-klaviyo' )
			. '</strong> <span style="' . esc_attr( $badge ) . ';border-width:1px;border-style:solid;border-radius:999px;padding:1px 9px;font-size:11px;font-weight:700">'
			. esc_html( $state )
			. '</span></p>'
			. '<p style="margin:6px 0 0;color:#50575e">' . esc_html( $outcome ) . '</p>'
			. '<p style="margin:9px 0 0">'
			. '<a href="' . esc_url( self::SETTINGS_URL ) . '" target="_blank" rel="noopener">'
			. esc_html__( 'Change in Klaviyo', 'clicksyncr-for-klaviyo' ) . ' &#8599;</a>'
			. '<span style="display:inline-block;width:16px"></span>'
			. '<a href="' . esc_url( self::LEARN_URL ) . '" target="_blank" rel="noopener">'
			. esc_html__( 'Learn more', 'clicksyncr-for-klaviyo' ) . ' &#8599;</a>'
			. '</p></div>';
	}

	/**
	 * @return array<string,string>
	 */
	public static function status_options_for( ?bool $double_optin ): array {
		return array(
			StatusPreference::Account     => ( function () use ( $double_optin ) {
				switch ( true ) {
					case true === $double_optin:
						return __( 'Use list setting (sends a confirmation email)', 'clicksyncr-for-klaviyo' );
					case false === $double_optin:
						return __( 'Use list setting (subscribed right away)', 'clicksyncr-for-klaviyo' );
					default:
						return __( 'Use list setting', 'clicksyncr-for-klaviyo' );
				}
			} )(),
			StatusPreference::Active      => ( function () use ( $double_optin ) {
				switch ( true ) {
					case true === $double_optin:
						return __( 'Subscribed - after they confirm (this list uses double opt-in)', 'clicksyncr-for-klaviyo' );
					case false === $double_optin:
						return __( 'Subscribed - emailable right away', 'clicksyncr-for-klaviyo' );
					default:
						return __( 'Subscribed - honoring the list\'s opt-in setting', 'clicksyncr-for-klaviyo' );
				}
			} )(),
			StatusPreference::Unconfirmed => __( 'Member only - added without marketing consent, not emailable', 'clicksyncr-for-klaviyo' ),
		);
	}

	public static function confirmation_setting(): string {
		return 'list';
	}

	public static function confirmation_managed(): string {
		return __( 'Double opt-in is a setting of each Klaviyo list.', 'clicksyncr-for-klaviyo' );
	}

	public static function confirmation_note(): string {
		return __( 'Klaviyo records email consent as Subscribed, Unsubscribed or Never subscribed. On a double opt-in list, Klaviyo sends a confirmation message and the profile is Subscribed only after confirming.', 'clicksyncr-for-klaviyo' );
	}

	public static function status_explanation(): string {
		return __( 'Use list setting and Subscribed both subscribe them with consent, which the list\'s double opt-in may hold until they confirm. Member only adds the profile without marketing consent, so it cannot be emailed. When a consent field is chosen, it decides instead: see Consent field.', 'clicksyncr-for-klaviyo' );
	}
}
