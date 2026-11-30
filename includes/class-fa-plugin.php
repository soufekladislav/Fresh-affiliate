<?php
defined( 'ABSPATH' ) || exit;

final class Fresh_Affiliate_Plugin {
	private static $instance;
	public $tracker;
	public $woocommerce;
	public $account;
	public $admin;
	public $wallet;
	public $payouts;
	public $campaigns;
	public $merchant;

	public static function instance() {
		if ( ! self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	public function boot() {
		load_plugin_textdomain( 'fresh-affiliate', false, dirname( plugin_basename( FRESH_AFFILIATE_FILE ) ) . '/languages' );

		/*
		 * Never touch WP_Rewrite from plugins_loaded. WordPress does not guarantee
		 * that the global rewrite object already exists there (notably on some
		 * frontend/cron requests). Account and merchant endpoints register on init.
		 * Database schema upgrades are also deferred to init, after WordPress has
		 * finished bootstrapping its core globals.
		 */
		add_action( 'init', array( $this, 'maybe_upgrade_schema' ), 1 );
		add_action( 'init', array( $this, 'maybe_flush_rewrite_rules' ), 99 );

		add_filter( 'fresh_affiliate_allow_tracking', static function ( $allowed ) {
			if ( function_exists( 'cmplz_has_consent' ) ) {
				return (bool) $allowed && (bool) cmplz_has_consent( 'marketing' );
			}
			return $allowed;
		}, 20 );

		$this->tracker     = new Fresh_Affiliate_Tracker();
		$this->wallet      = new Fresh_Affiliate_Wallet();
		$this->payouts     = new Fresh_Affiliate_Payouts();
		$this->campaigns   = new Fresh_Affiliate_Campaigns();
		$this->woocommerce = new Fresh_Affiliate_WooCommerce( $this->tracker );
		$this->account     = new Fresh_Affiliate_Account();
		$this->merchant    = new Fresh_Affiliate_Merchant();
		if ( is_admin() ) {
			$this->admin = new Fresh_Affiliate_Admin();
		}
	}

	/**
	 * Apply schema-only upgrades once. Legacy customer migration is intentionally
	 * not run here; it is a separate, recoverable admin action.
	 */
	public function maybe_upgrade_schema() {
		$schema_version = (string) get_option( 'fresh_affiliate_schema_version', '' );
		if ( FRESH_AFFILIATE_VERSION === $schema_version ) {
			return;
		}

		Fresh_Affiliate_DB::create_tables();
		update_option( 'fresh_affiliate_schema_version', FRESH_AFFILIATE_VERSION, false );
		update_option( 'fresh_affiliate_version', FRESH_AFFILIATE_VERSION, false );
		update_option( 'fresh_affiliate_flush_rewrite', 'yes', false );
	}

	/**
	 * Flush only after endpoint callbacks have run on init. Never flush from
	 * plugins_loaded, where $wp_rewrite may still be null.
	 */
	public function maybe_flush_rewrite_rules() {
		if ( 'yes' !== get_option( 'fresh_affiliate_flush_rewrite' ) ) {
			return;
		}
		flush_rewrite_rules( false );
		delete_option( 'fresh_affiliate_flush_rewrite' );
	}
}
