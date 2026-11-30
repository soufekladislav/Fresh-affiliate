<?php
defined( 'ABSPATH' ) || exit;

final class Fresh_Affiliate_Install {
	public static function activate() {
		Fresh_Affiliate_DB::create_tables();

		if ( ! get_option( 'fresh_affiliate_settings' ) ) {
			add_option(
				'fresh_affiliate_settings',
				array(
					'commission_type'          => 'percent',
					'commission_rate'          => '15',
					'cookie_days'              => 30,
					'attribution'              => 'first',
					'exclude_shipping'         => 'yes',
					'exclude_tax'              => 'yes',
					'auto_register_customer'   => 'yes',
					'auto_approve'             => 'yes',
					'merchant_enabled'         => 'no',
					'referral_var'             => 'fa_ref',
					'minimum_checkout_payment' => '1',
				)
			);
		}

		update_option( 'fresh_affiliate_schema_version', FRESH_AFFILIATE_VERSION, false );
		update_option( 'fresh_affiliate_version', FRESH_AFFILIATE_VERSION, false );
		/* Endpoints are registered on init by their owning classes. */
		update_option( 'fresh_affiliate_flush_rewrite', 'yes', false );
	}

	public static function deactivate() {
		flush_rewrite_rules( false );
	}
}
