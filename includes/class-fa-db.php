<?php
defined( 'ABSPATH' ) || exit;

final class Fresh_Affiliate_DB {
	public static function table( $name ) {
		global $wpdb;
		return $wpdb->prefix . 'fresh_affiliate_' . $name;
	}

	public static function create_tables() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset = $wpdb->get_charset_collate();
		$affiliates = self::table( 'affiliates' );
		$visits = self::table( 'visits' );
		$referrals = self::table( 'referrals' );
		$wallet = self::table( 'wallet_transactions' );
		$payouts = self::table( 'payout_requests' );
		$campaigns = self::table( 'campaigns' );
		$merchant_orders = self::table( 'merchant_orders' );
		$lifetime_customers = self::table( 'lifetime_customers' );
		$lifetime_events = self::table( 'lifetime_events' );

		dbDelta( "CREATE TABLE {$affiliates} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			user_id bigint(20) unsigned NOT NULL,
			is_partner tinyint(1) unsigned NOT NULL DEFAULT 1,
			code varchar(64) NOT NULL,
			parent_id bigint(20) unsigned NOT NULL DEFAULT 0,
			status varchar(20) NOT NULL DEFAULT 'active',
			merchant_status varchar(20) NOT NULL DEFAULT 'none',
			commission_rate decimal(10,4) DEFAULT NULL,
			payment_email varchar(190) NOT NULL DEFAULT '',
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY (id),
			UNIQUE KEY user_id (user_id),
			UNIQUE KEY code (code),
			KEY parent_id (parent_id),
			KEY is_partner (is_partner),
			KEY status (status),
			KEY merchant_status (merchant_status)
		) {$charset};" );

		dbDelta( "CREATE TABLE {$visits} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			affiliate_id bigint(20) unsigned NOT NULL,
			url text NOT NULL,
			referrer text NOT NULL,
			campaign varchar(100) NOT NULL DEFAULT '',
			ip_hash char(64) NOT NULL DEFAULT '',
			order_id bigint(20) unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL,
			PRIMARY KEY (id),
			KEY affiliate_id (affiliate_id),
			KEY order_id (order_id),
			KEY created_at (created_at)
		) {$charset};" );

		dbDelta( "CREATE TABLE {$referrals} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			affiliate_id bigint(20) unsigned NOT NULL,
			customer_user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			customer_affiliate_id bigint(20) unsigned NOT NULL DEFAULT 0,
			visit_id bigint(20) unsigned NOT NULL DEFAULT 0,
			order_id bigint(20) unsigned NOT NULL,
			amount decimal(18,4) NOT NULL DEFAULT 0,
			order_total decimal(18,4) NOT NULL DEFAULT 0,
			commission_rate decimal(10,4) NOT NULL DEFAULT 0,
			commission_type varchar(20) NOT NULL DEFAULT 'percent',
			currency char(3) NOT NULL DEFAULT '',
			status varchar(20) NOT NULL DEFAULT 'pending',
			source varchar(20) NOT NULL DEFAULT 'cookie',
			campaign varchar(100) NOT NULL DEFAULT '',
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			paid_at datetime DEFAULT NULL,
			PRIMARY KEY (id),
			UNIQUE KEY order_id (order_id),
			KEY affiliate_id (affiliate_id),
			KEY customer_affiliate_id (customer_affiliate_id),
			KEY status (status),
			KEY campaign (campaign),
			KEY created_at (created_at)
		) {$charset};" );

		dbDelta( "CREATE TABLE {$wallet} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			affiliate_id bigint(20) unsigned NOT NULL,
			order_id bigint(20) unsigned NOT NULL DEFAULT 0,
			payout_request_id bigint(20) unsigned NOT NULL DEFAULT 0,
			type varchar(30) NOT NULL,
			amount decimal(18,4) NOT NULL DEFAULT 0,
			status varchar(20) NOT NULL DEFAULT 'reserved',
			note text NOT NULL,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY (id),
			KEY order_type (order_id,type),
			KEY affiliate_status (affiliate_id,status),
			KEY payout_request_id (payout_request_id)
		) {$charset};" );

		dbDelta( "CREATE TABLE {$payouts} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			affiliate_id bigint(20) unsigned NOT NULL,
			amount decimal(18,4) NOT NULL DEFAULT 0,
			currency char(3) NOT NULL DEFAULT '',
			status varchar(20) NOT NULL DEFAULT 'pending',
			invoice_path text NOT NULL,
			invoice_name varchar(255) NOT NULL DEFAULT '',
			invoice_mime varchar(100) NOT NULL DEFAULT '',
			user_note text NOT NULL,
			admin_note text NOT NULL,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			paid_at datetime DEFAULT NULL,
			PRIMARY KEY (id),
			KEY affiliate_id (affiliate_id),
			KEY status (status),
			KEY created_at (created_at)
		) {$charset};" );



		dbDelta( "CREATE TABLE {$campaigns} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			name varchar(190) NOT NULL,
			slug varchar(100) NOT NULL,
			description text NOT NULL,
			target_url text NOT NULL,
			image_id bigint(20) unsigned NOT NULL DEFAULT 0,
			button_text varchar(100) NOT NULL DEFAULT '',
			status varchar(20) NOT NULL DEFAULT 'active',
			starts_at datetime DEFAULT NULL,
			ends_at datetime DEFAULT NULL,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY (id),
			UNIQUE KEY slug (slug),
			KEY status_dates (status,starts_at,ends_at)
		) {$charset};" );


		dbDelta( "CREATE TABLE {$lifetime_customers} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			customer_user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			customer_email varchar(190) NOT NULL DEFAULT '',
			affiliate_id bigint(20) unsigned NOT NULL,
			first_order_id bigint(20) unsigned NOT NULL DEFAULT 0,
			source varchar(30) NOT NULL DEFAULT 'cookie',
			binding_status varchar(20) NOT NULL DEFAULT 'active',
			expired_at datetime DEFAULT NULL,
			assignment_generation bigint(20) unsigned NOT NULL DEFAULT 1,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY (id),
			UNIQUE KEY customer_email (customer_email),
			KEY customer_user_id (customer_user_id),
			KEY affiliate_id (affiliate_id),
			KEY first_order_id (first_order_id),
			KEY binding_status (binding_status)
		) {$charset};" );

		dbDelta( "CREATE TABLE {$lifetime_events} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			customer_user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			customer_email varchar(190) NOT NULL DEFAULT '',
			old_affiliate_id bigint(20) unsigned NOT NULL DEFAULT 0,
			new_affiliate_id bigint(20) unsigned NOT NULL DEFAULT 0,
			order_id bigint(20) unsigned NOT NULL DEFAULT 0,
			actor_user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			event_type varchar(30) NOT NULL,
			note text NOT NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY (id),
			KEY customer_user_id (customer_user_id),
			KEY customer_email (customer_email),
			KEY old_affiliate_id (old_affiliate_id),
			KEY event_type (event_type)
		) {$charset};" );
		dbDelta( "CREATE TABLE {$merchant_orders} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			order_id bigint(20) unsigned NOT NULL,
			merchant_affiliate_id bigint(20) unsigned NOT NULL,
			merchant_user_id bigint(20) unsigned NOT NULL,
			customer_user_id bigint(20) unsigned NOT NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY (id),
			UNIQUE KEY order_id (order_id),
			KEY merchant_user_id (merchant_user_id),
			KEY merchant_affiliate_id (merchant_affiliate_id),
			KEY customer_user_id (customer_user_id)
		) {$charset};" );
	}

	public static function settings() {
		$defaults = array(
			'commission_type'        => 'percent',
			'commission_rate'        => '15',
			'cookie_days'            => 30,
			'attribution'            => 'first',
			'exclude_shipping'       => 'yes',
			'exclude_tax'            => 'yes',
			'auto_register_customer' => 'yes',
			'auto_approve'            => 'yes',
			'merchant_enabled'        => 'no',
			'referral_var'            => 'fa_ref',
			'minimum_checkout_payment'=> '1',
			'lifetime_qualification' => 'no',
			'lifetime_rule' => 'orders',
			'lifetime_min_orders' => 1,
			'lifetime_min_turnover' => '1000',
			'lifetime_window_days' => 365,
		);
		return wp_parse_args( get_option( 'fresh_affiliate_settings', array() ), $defaults );
	}

	public static function get_affiliate( $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::table( 'affiliates' ) . ' WHERE id = %d', absint( $id ) ) );
	}

	public static function get_affiliate_by_user( $user_id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::table( 'affiliates' ) . ' WHERE user_id = %d AND is_partner = 1', absint( $user_id ) ) );
	}

	public static function get_affiliate_record_by_user( $user_id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::table( 'affiliates' ) . ' WHERE user_id = %d', absint( $user_id ) ) );
	}

	public static function get_affiliate_by_token( $token ) {
		global $wpdb;
		$token = sanitize_text_field( wp_unslash( $token ) );
		$affiliate = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::table( 'affiliates' ) . ' WHERE code = %s AND is_partner = 1', $token ) );
		if ( $affiliate ) {
			return $affiliate;
		}
		if ( ctype_digit( $token ) ) {
			$affiliate = self::get_affiliate( absint( $token ) );
			return $affiliate && ! empty( $affiliate->is_partner ) ? $affiliate : null;
		}
		return null;
	}


	public static function create_affiliate( $user_id, $parent_id = 0, $status = '' ) {
		global $wpdb;
		$user_id = absint( $user_id );
		if ( ! $user_id ) {
			return new WP_Error( 'invalid_user', __( 'Neplatný uživatel.', 'fresh-affiliate' ) );
		}
		$existing = self::get_affiliate_record_by_user( $user_id );
		if ( $existing ) {
			if ( empty( $existing->is_partner ) ) {
				$settings = self::settings();
				$new_status = $status ? sanitize_key( $status ) : ( 'yes' === $settings['auto_approve'] ? 'active' : 'pending' );
				$wpdb->update( self::table( 'affiliates' ), array( 'is_partner' => 1, 'status' => $new_status, 'updated_at' => current_time( 'mysql', true ) ), array( 'id' => $existing->id ), array( '%d', '%s', '%s' ), array( '%d' ) );
				return self::get_affiliate( $existing->id );
			}
			return $existing;
		}

		$settings = self::settings();
		$status = $status ? sanitize_key( $status ) : ( 'yes' === $settings['auto_approve'] ? 'active' : 'pending' );
		$user = get_userdata( $user_id );
		if ( ! $user ) {
			return new WP_Error( 'invalid_user', __( 'Uživatel neexistuje.', 'fresh-affiliate' ) );
		}
		$base = sanitize_title( $user->user_login );
		$base = $base ? substr( $base, 0, 50 ) : 'partner-' . $user_id;
		if ( ctype_digit( $base ) ) {
			$base = 'p-' . $base;
		}
		$code = $base;
		$counter = 2;
		while ( self::get_affiliate_by_token( $code ) ) {
			$code = substr( $base, 0, 54 ) . '-' . $counter;
			++$counter;
		}
		$now = current_time( 'mysql', true );
		$inserted = $wpdb->insert(
			self::table( 'affiliates' ),
			array(
				'user_id'       => $user_id,
				'is_partner'    => 1,
				'code'          => $code,
				'parent_id'     => absint( $parent_id ),
				'status'        => $status,
				'payment_email' => sanitize_email( $user->user_email ),
				'created_at'    => $now,
				'updated_at'    => $now,
			),
			array( '%d', '%d', '%s', '%d', '%s', '%s', '%s', '%s' )
		);

		return $inserted ? self::get_affiliate( $wpdb->insert_id ) : new WP_Error( 'db_error', __( 'Partnera se nepodařilo uložit.', 'fresh-affiliate' ) );
	}

	public static function can_demote_partner( $affiliate_id ) {
		global $wpdb;
		$affiliate_id = absint( $affiliate_id );
		$affiliate = self::get_affiliate( $affiliate_id );
		if ( ! $affiliate || empty( $affiliate->is_partner ) || 'none' !== (string) ( $affiliate->merchant_status ?? 'none' ) ) {
			return false;
		}
		$checks = array(
			array( 'table' => 'referrals', 'column' => 'affiliate_id' ),
			array( 'table' => 'visits', 'column' => 'affiliate_id' ),
			array( 'table' => 'payout_requests', 'column' => 'affiliate_id' ),
			array( 'table' => 'wallet_transactions', 'column' => 'affiliate_id' ),
			array( 'table' => 'merchant_orders', 'column' => 'merchant_affiliate_id' ),
		);
		foreach ( $checks as $check ) {
			$count = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . self::table( $check['table'] ) . ' WHERE ' . $check['column'] . ' = %d', $affiliate_id ) );
			if ( $count > 0 ) { return false; }
		}
		$children = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . self::table( 'affiliates' ) . ' WHERE is_partner = 1 AND parent_id = %d', $affiliate_id ) );
		return 0 === $children;
	}

	public static function demote_partner( $affiliate_id ) {
		global $wpdb;
		$affiliate_id = absint( $affiliate_id );
		if ( ! self::can_demote_partner( $affiliate_id ) ) {
			return new WP_Error( 'partner_has_activity', __( 'Partnera s partnerskou nebo obchodnickou aktivitou nelze převést na běžného zákazníka.', 'fresh-affiliate' ) );
		}
		$updated = $wpdb->update(
			self::table( 'affiliates' ),
			array( 'is_partner' => 0, 'status' => 'rejected', 'merchant_status' => 'none', 'updated_at' => current_time( 'mysql', true ) ),
			array( 'id' => $affiliate_id ),
			array( '%d', '%s', '%s', '%s' ),
			array( '%d' )
		);
		return false !== $updated;
	}

	public static function assign_parent_once( $affiliate_id, $parent_id ) {
		global $wpdb;
		$affiliate_id = absint( $affiliate_id );
		$parent_id = absint( $parent_id );
		if ( ! $affiliate_id || ! $parent_id || $affiliate_id === $parent_id || self::would_create_cycle( $affiliate_id, $parent_id ) ) {
			return false;
		}
		return (bool) $wpdb->query(
			$wpdb->prepare(
				'UPDATE ' . self::table( 'affiliates' ) . ' SET parent_id = %d, updated_at = %s WHERE id = %d AND parent_id = 0',
				$parent_id,
				current_time( 'mysql', true ),
				$affiliate_id
			)
		);
	}

	private static function would_create_cycle( $affiliate_id, $parent_id ) {
		$cursor = absint( $parent_id );
		$seen = array();
		for ( $depth = 0; $cursor && $depth < 100; $depth++ ) {
			if ( $cursor === absint( $affiliate_id ) || isset( $seen[ $cursor ] ) ) {
				return true;
			}
			$seen[ $cursor ] = true;
			$parent = self::get_affiliate( $cursor );
			$cursor = $parent ? absint( $parent->parent_id ) : 0;
		}
		return false;
	}
}
