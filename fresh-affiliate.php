<?php
/**
 * Plugin Name: Fresh Affiliate
 * Plugin URI: https://freshcrackers.cz/
 * Description: Jednoduchý referenční program s lifetime provizemi pro WooCommerce.
 * Version: 0.6.10
 * Author: Fresh Crackers
 * Author URI: https://freshcrackers.cz/
 * Text Domain: fresh-affiliate
 * Domain Path: /languages
 * Requires at least: 6.4
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 * WC requires at least: 8.0
 * License: GPL-2.0-or-later
 * Update URI: https://www.freshcrackers.cz/fresh-affiliate
 * Fresh Console: yes
 * Fresh Icon: dashicons-groups
 * Fresh Description: Partneři a provize
 * Fresh Admin Slug: fresh-affiliate
 * Fresh Tabs: Přehled|admin.php?page=fresh-affiliate;Partneři|admin.php?page=fresh-affiliate-partners;Síťové kupóny|admin.php?page=fresh-affiliate-network-coupons;Nastavení|admin.php?page=fresh-affiliate-settings
 */

defined( 'ABSPATH' ) || exit;

define( 'FRESH_AFFILIATE_VERSION', '0.6.10' );
define( 'FRESH_AFFILIATE_FILE', __FILE__ );
define( 'FRESH_AFFILIATE_DIR', plugin_dir_path( __FILE__ ) );
define( 'FRESH_AFFILIATE_URL', plugin_dir_url( __FILE__ ) );

require_once FRESH_AFFILIATE_DIR . 'includes/class-fa-db.php';
require_once FRESH_AFFILIATE_DIR . 'includes/class-fa-install.php';
require_once FRESH_AFFILIATE_DIR . 'includes/class-fa-updates.php';
Fresh_Affiliate_Updates::boot();
require_once FRESH_AFFILIATE_DIR . 'includes/class-fa-tracker.php';
require_once FRESH_AFFILIATE_DIR . 'includes/class-fa-share.php';
require_once FRESH_AFFILIATE_DIR . 'includes/class-fa-lifetime.php';
require_once FRESH_AFFILIATE_DIR . 'includes/class-fa-network-coupons.php';
require_once FRESH_AFFILIATE_DIR . 'includes/class-fa-user-cleanup.php';
Fresh_Affiliate_User_Cleanup::boot();
require_once FRESH_AFFILIATE_DIR . 'includes/class-fa-wallet.php';
require_once FRESH_AFFILIATE_DIR . 'includes/class-fa-payouts.php';
require_once FRESH_AFFILIATE_DIR . 'includes/class-fa-campaigns.php';
require_once FRESH_AFFILIATE_DIR . 'includes/class-fa-woocommerce.php';
require_once FRESH_AFFILIATE_DIR . 'includes/class-fa-account.php';
require_once FRESH_AFFILIATE_DIR . 'includes/class-fa-admin.php';
require_once FRESH_AFFILIATE_DIR . 'includes/class-fa-plugin.php';

register_activation_hook( __FILE__, array( 'Fresh_Affiliate_Install', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Fresh_Affiliate_Install', 'deactivate' ) );

add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( '\\Automattic\\WooCommerce\\Utilities\\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
		}
	}
);

add_action(
	'plugins_loaded',
	static function () {
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action(
				'admin_notices',
				static function () {
					if ( current_user_can( 'activate_plugins' ) ) {
						echo '<div class="notice notice-error"><p>' . esc_html__( 'Fresh Affiliate vyžaduje aktivní WooCommerce.', 'fresh-affiliate' ) . '</p></div>';
					}
				}
			);
			return;
		}
		require_once FRESH_AFFILIATE_DIR . 'includes/class-fa-gateway.php';
		require_once FRESH_AFFILIATE_DIR . 'includes/class-fa-merchant.php';

		Fresh_Affiliate_Plugin::instance()->boot();
		Fresh_Affiliate_Share::boot();
		Fresh_Affiliate_Network_Coupons::boot();
        require_once FRESH_AFFILIATE_DIR . 'includes/class-fa-member-panel.php';
        Fresh_Affiliate_Member_Panel::boot();
	}
);


/** Public integration helpers for other Fresh modules. */
function fresh_affiliate_assign_lifetime_customer( $user_id, $email, $affiliate_id, $source = 'integration', $order_id = 0 ) {
	return Fresh_Affiliate_Lifetime::assign( $user_id, $email, $affiliate_id, $source, $order_id );
}

function fresh_affiliate_get_lifetime_customer( $user_id = 0, $email = '' ) {
	return Fresh_Affiliate_Lifetime::get( $user_id, $email );
}

function fresh_affiliate_get_lifetime_affiliate( $user_id = 0, $email = '' ) {
	return Fresh_Affiliate_Lifetime::affiliate( $user_id, $email );
}


/**
 * True when the user has an active affiliate account and an approved merchant status.
 * This intentionally does NOT depend on the optional Affiliate merchant portal toggle,
 * so external modules such as Fresh Sales can keep using merchant permissions safely.
 */
function fresh_affiliate_user_is_merchant( $user_id = 0 ) {
	$user_id = $user_id ? absint( $user_id ) : get_current_user_id();
	if ( ! $user_id || ! class_exists( 'Fresh_Affiliate_DB' ) ) {
		return false;
	}
	$affiliate = Fresh_Affiliate_DB::get_affiliate_by_user( $user_id );
	return $affiliate && 'active' === (string) $affiliate->status && 'active' === (string) ( $affiliate->merchant_status ?? 'none' );
}

/** Return whether the legacy Affiliate merchant portal/tab is enabled on this site. */
function fresh_affiliate_merchant_portal_enabled() {
	return class_exists( 'Fresh_Affiliate_DB' ) && 'yes' === (string) ( Fresh_Affiliate_DB::settings()['merchant_enabled'] ?? 'no' );
}
