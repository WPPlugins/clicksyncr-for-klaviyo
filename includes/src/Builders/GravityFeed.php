<?php
/**
 * @package   clicksyncr-for-klaviyo
 * @author    clicksyncr
 * @copyright 2026 ClickSyncr
 * @license   GPL-2.0-or-later
 */

declare(strict_types=1);

namespace ClickSyncr\Klaviyo\Builders;

use ClickSyncr\Klaviyo\Core\Builder;
use ClickSyncr\Klaviyo\Core\Brand;
use ClickSyncr\Klaviyo\Core\Assets;
use ClickSyncr\Klaviyo\Core\Catalog;
use ClickSyncr\Klaviyo\Core\Dispatch;
use ClickSyncr\Klaviyo\Core\Credentials;
use ClickSyncr\Klaviyo\Core\Edition;
use ClickSyncr\Klaviyo\Core\Panel;
use ClickSyncr\Klaviyo\Core\Provider;
use ClickSyncr\Klaviyo\Core\StatusPreference;
use ClickSyncr\Klaviyo\Core\StatusResolver;
use ClickSyncr\Klaviyo\Core\SubscriberSync;
use ClickSyncr\Klaviyo\Core\Val;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'GFFeedAddOn' ) ) {
	return;
}


final class GravityFeed extends \GFFeedAddOn {

	public const SLUG = 'clicksyncr_klaviyo';

	/**
	 * @var bool
	 */
	protected $_async_feed_processing = false; // phpcs:ignore PSR2.Classes.PropertyDeclaration.Underscore -- Gravity Forms add-on API.

	protected $_version                  = SYNCR_KL_VER; // phpcs:ignore PSR2.Classes.PropertyDeclaration.Underscore -- Gravity Forms add-on API.
	protected $_min_gravityforms_version = '2.5'; // phpcs:ignore PSR2.Classes.PropertyDeclaration.Underscore -- Gravity Forms add-on API.
	protected $_slug                     = self::SLUG; // phpcs:ignore PSR2.Classes.PropertyDeclaration.Underscore -- Gravity Forms add-on API.
	protected $_path                     = 'clicksyncr-for-klaviyo/clicksyncr-for-klaviyo.php'; // phpcs:ignore PSR2.Classes.PropertyDeclaration.Underscore -- Gravity Forms add-on API.
	protected $_full_path                = __FILE__; // phpcs:ignore PSR2.Classes.PropertyDeclaration.Underscore -- Gravity Forms add-on API.
	protected $_title                    = 'ClickSyncr for Klaviyo'; // phpcs:ignore PSR2.Classes.PropertyDeclaration.Underscore -- Gravity Forms add-on API.
	protected $_short_title              = 'ClickSyncr for Klaviyo'; // phpcs:ignore PSR2.Classes.PropertyDeclaration.Underscore -- Gravity Forms add-on API.

	/** @var list<string> */
	protected $_capabilities_settings_page = array( 'gravityforms_edit_settings' ); // phpcs:ignore PSR2.Classes.PropertyDeclaration.Underscore -- Gravity Forms add-on API.

	private static ?self $_instance = null; // phpcs:ignore PSR2.Classes.PropertyDeclaration.Underscore -- Gravity Forms add-on API.

	/** @return list<string> */
	public function get_form_settings_capabilities() {
		$form = Val::arr( $this->get_current_form() );
		return array( \ClickSyncr\Klaviyo\Core\Access::form( 'gravity', Val::int( $form['id'] ?? 0 ) ) ? 'exist' : 'do_not_allow' );
	}

	public static function get_instance(): self {
		if ( null === self::$_instance ) {
			self::$_instance = new self();
		}

		return self::$_instance;
	}



	/**
	 * @return array<int,array<array-key,mixed>>
	 */
	public function plugin_settings_fields() {
		return array(
			array(
				/* translators: %s: provider name */
				'title'       => esc_html( sprintf( __( '%s account', 'clicksyncr-for-klaviyo' ), Provider::label() ) ),
				'fields'      => array(
					array(
						'name' => 'kl_per_form_keys',
						'type' => 'html',
						'html' => '<p>' . esc_html( Provider::per_form_line() ) . '</p>',
					),
				),
			),
		);
	}

	/**
	 * @param array<array-key,mixed> $settings
	 * @return mixed
	 */
	public function update_plugin_settings( $settings ) {
		if ( ! \ClickSyncr\Klaviyo\Core\Access::credentials() ) {
			return $this->get_plugin_settings();
		}
		$settings                       = (array) $settings;
		$settings['kl_api_key'] = '';
		unset( $settings['kl_disconnect'] );

		return parent::update_plugin_settings( $settings );
	}

	/**
	 * @return array<mixed>
	 */
	public function get_plugin_settings() {
		$settings = parent::get_plugin_settings();
		$settings = is_array( $settings ) ? $settings : array();

		$legacy = Val::str( $settings['kl_api_key'] ?? '' );
		if ( '' !== $legacy && \ClickSyncr\Klaviyo\Core\Access::credentials() ) {
			if ( '' === Credentials::shared() ) {
				Credentials::store_shared( $legacy, true, 'gravity' );
			}
			$settings['kl_api_key'] = '';
			parent::update_plugin_settings( $settings );
		}

		$settings['kl_api_key'] = '';
		return $settings;
	}

	/**
	 * @return bool
	 */
	public function can_create_feed() {
		return true;
	}



	/**
	 * @return array<mixed>
	 */
	public function scripts() {
		if ( $this->is_form_settings( self::SLUG ) ) {
			Assets::panel( 'gravity' );
		}

		return parent::scripts();
	}

	/**
	 * @param array<array-key,mixed> $values
	 * @return list<array<array-key,mixed>>
	 */
	public function describe( int $form_id, array $values ): array {
		$adapter = new Gravity();
		$key     = $adapter->key( $form_id );

		return Panel::describe(
			'' !== $key ? Catalog::group_options( $key ) : array(),
			$adapter->fields( $form_id ),
			$values,
			$form_id,
			'gravity',
			$adapter->consent_kinds(),
			Panel::rule_targets_for( $key )
		);
	}

	/**
	 * @return array<int,array<array-key,mixed>>
	 */
	public function feed_settings_fields() {
		$form    = $this->get_current_form();
		$form_id = Val::int( is_array( $form ) ? ( $form['id'] ?? 0 ) : 0 );
		$feed    = $this->get_current_feed();
		$values  = Gravity::values_from( Val::arr( is_array( $feed ) ? ( $feed['meta'] ?? null ) : null ) );
		$pro     = Edition::pro_active();
		return array(
			array(
				'title'  => __( 'Feed details', 'clicksyncr-for-klaviyo' ),
				'fields' => array(
					array(
						'name'          => 'name',
						'label'         => __( 'Feed Name', 'clicksyncr-for-klaviyo' ),
						'type'          => 'text',
						'required'      => true,
						'class'         => 'medium',
						'default_value' => $this->get_default_feed_name(),
					),
				),
			),
			array(
				'title'  => '',
				'fields' => array(
					array(
						'name' => 'syncr_kl_panel',
						'type' => 'html',
						'html' => function () use ( $form_id ) {
							$feed   = $this->get_current_feed();
							$values = Gravity::values_from( Val::arr( is_array( $feed ) ? ( $feed['meta'] ?? null ) : null ) );
							return \ClickSyncr\Klaviyo\Core\BuilderPanel::render( new Gravity(), $form_id, $values );
						},
					),
				),
			),
			array(
				'title'  => __( 'Conditional Logic', 'clicksyncr-for-klaviyo' ),
				'fields' => array(
					array(
						'name'  => 'feed_condition',
						'label' => __( 'Conditional Logic', 'clicksyncr-for-klaviyo' ),
						'type'  => 'feed_condition',
					),
				),
			),
		);
	}

	public static function gf_name( string $key ): string {
		return str_replace( ':', '__', $key );
	}

	/**
	 * @param mixed $feed_id
	 * @param mixed $form_id
	 * @param mixed $settings
	 * @return mixed
	 */
	public function save_feed_settings( $feed_id, $form_id, $settings ) {
		$settings = (array) $settings;
		$form_id  = Val::int( $form_id );
		\ClickSyncr\Klaviyo\Core\Access::require_form( 'gravity', $form_id );
		$panel_posted = array();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Gravity verifies the feed settings nonce before this save callback.
		if ( isset( $_POST['syncr_kl'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- BuilderPanel::clean recursively sanitizes the panel values; Gravity verified the request.
			$panel_posted = \ClickSyncr\Klaviyo\Core\BuilderPanel::clean( wp_unslash( $_POST['syncr_kl'] ) );
			$current = Val::arr( $this->get_current_feed() );
			$base = Val::arr( $current['meta'] ?? null );
			$split_panel = Panel::split( $this->describe( $form_id, Gravity::values_from( $base ) ), $panel_posted );
			$settings = Gravity::apply( array_replace( $base, $settings ), \ClickSyncr\Klaviyo\Core\BuilderPanel::changed( Gravity::values_from( $base ), $split_panel['own'] ) );
			unset( $settings['syncr_kl_panel'] );
		}
		$own      = Gravity::values_from( $settings );
		$sections = $this->describe( $form_id, $own );
		$incoming = $own;
		$strip    = array();

		foreach ( $sections as $section ) {
			foreach ( Val::arr( $section['rows'] ?? null ) as $row ) {
				$row = Val::arr( $row );
				$key = Val::str( $row['key'] ?? '' );
				if ( strncmp( $key, 'pro:', strlen( 'pro:' ) ) !== 0 ) {
					continue;
				}
				$name = self::gf_name( $key );
				if ( 'checklist' === Val::str( $row['control'] ?? '' ) ) {
					$chosen = array();
					foreach ( array_keys( Val::arr( $row['options'] ?? null ) ) as $option_value ) {
						$choice = $name . '__' . (string) $option_value;
						if ( ! empty( $settings[ $choice ] ) ) {
							$chosen[] = (string) $option_value;
						}
						$strip[] = $choice;
					}
					$incoming[ $key ] = $chosen;
					$strip[]          = $name;
					continue;
				}
				if ( 'pair' === Val::str( $row['control'] ?? '' ) ) {
					$incoming[ $key ] = array(
						'mode'  => Val::str( $settings[ $name . '__mode' ] ?? '' ),
						'value' => Val::str( $settings[ $name . '__value' ] ?? '' ),
					);
					$strip[]          = $name . '__mode';
					$strip[]          = $name . '__value';
					continue;
				}
				if ( array_key_exists( $name, $settings ) ) {
					$incoming[ $key ] = $settings[ $name ];
					$strip[]          = $name;
				}
			}
		}

		foreach ( $strip as $name ) {
			unset( $settings[ $name ] );
		}
		$incoming = array_replace( $incoming, $panel_posted );
		$split  = Panel::split( $sections, $incoming );
		$result = parent::save_feed_settings( $feed_id, $form_id, $settings );

		do_action( 'clicksyncr_kl_pro_panel_save', $form_id, 'gravity', $split['pro'], $split['own'] );

		return $result;
	}

	/**
	 * @param array<array-key,mixed> $feed
	 * @param array<array-key,mixed> $entry
	 * @param array<array-key,mixed> $form
	 * @return void
	 */
	public function process_feed( $feed, $entry, $form ) {
		$subscriber_data = array();
		foreach ( \GFAddOn::get_field_map_fields( (array) $feed, 'clicksyncr_map' ) as $provider_key => $field_id ) {
			$value = Val::flat( $this->get_field_value( $form, $entry, Val::str( $field_id ) ) );
			if ( '' !== $value ) {
				$subscriber_data[ (string) $provider_key ] = $value;
			}
		}

		$consent_field = Val::str( rgars( (array) $feed, 'meta/consent_field' ) );
		$consent_kind  = '' === $consent_field ? '' : StatusResolver::kind( ( new Gravity() )->fields( Val::int( rgar( (array) $form, 'id' ) ) ), $consent_field );
		$answers       = array();
		foreach ( (array) $entry as $entry_key => $entry_value ) {
			if ( is_numeric( $entry_key ) ) {
				$answers[ (string) $entry_key ] = $entry_value;
			}
		}

		Dispatch::later(
			array( $this, 'deliver' ),
			array(
				( new Gravity() )->key( Val::int( rgar( (array) $form, 'id' ) ) ),
				Val::str( rgars( (array) $feed, 'meta/kl_group' ) ),
				$subscriber_data,
				StatusResolver::resolve_value(
					StatusPreference::from_setting( rgars( (array) $feed, 'meta/status_preference' ) ),
					$consent_field,
					self::answer( (array) $entry, $consent_field, $consent_kind ),
					$consent_kind
				),
				Val::int( rgar( (array) $form, 'id' ) ),
				$answers,
				Val::int( rgar( (array) $entry, 'id' ) ),
			)
		);
	}

	/**
	 * @param array<string,string>   $subscriber_data
	 * @param array<array-key,mixed> $answers
	 */
	public function deliver( string $api_key, string $group_id, array $subscriber_data, ?string $status, int $form_id, array $answers, int $entry_id ): void {
		$result = SubscriberSync::push( $api_key, $group_id, $subscriber_data, $status, Builder::Gravity, $form_id, $answers );
		if ( ! empty( $result['skipped'] ) ) {
			return;
		}
		$succeeded = ! empty( $result['success'] );
		$text = $succeeded
			/* translators: %s: provider name */
			? sprintf( __( 'Added to %s by ClickSyncr', 'clicksyncr-for-klaviyo' ), Provider::label() )
			/* translators: %s: provider name */
			: Val::str_or( Val::str( $result['message'] ?? '' ), sprintf( __( '%s sync failed', 'clicksyncr-for-klaviyo' ), Provider::label() ) );
		$this->add_note( $entry_id, $text, $succeeded ? 'success' : 'error' );
	}

	/**
	 * @return array<string,string>
	 */
	public function feed_list_columns() {
		return array(
			'name'                               => esc_html__( 'Name', 'clicksyncr-for-klaviyo' ),
			'kl_group' => esc_html( ucfirst( Provider::destination() ) ),
		);
	}

	/**
	 * @param array<array-key,mixed> $feed
	 */
	public function get_column_value_kl_group( $feed ): string {
		$group_id = Val::str( rgars( (array) $feed, 'meta/kl_group' ) );
		$options  = Catalog::group_options( ( new Gravity() )->key( Val::int( rgar( (array) $feed, 'form_id' ) ) ) );

		return Val::str( $options[ $group_id ] ?? $group_id );
	}

	/**
	 * @param array<array-key,mixed> $entry
	 * @return mixed
	 */
	public static function answer( array $entry, string $field_id, string $kind ) {
		if ( '' === $field_id ) {
			return '';
		}
		$value = $entry[ $field_id ] ?? '';
		if ( '' !== Val::flat( $value ) || false !== strpos( $field_id, '.' ) ) {
			return $value;
		}
		if ( 'consent' === $kind ) {
			return $entry[ $field_id . '.1' ] ?? '';
		}
		$picked = array();
		foreach ( $entry as $key => $item ) {
			if ( strncmp( (string) $key, $field_id . '.', strlen( $field_id ) + 1 ) === 0 ) {
				$picked[] = $item;
			}
		}

		return $picked;
	}
}
