<?php
defined( 'ABSPATH' ) || exit;

final class Fresh_Affiliate_Wallet {
	const COUPON_PREFIX = 'fresh-credit-';

	public function __construct() {
		add_filter( 'woocommerce_get_shop_coupon_data', array( $this, 'virtual_coupon' ), 10, 3 );
		add_filter( 'woocommerce_cart_totals_coupon_label', array( $this, 'coupon_label' ), 10, 2 );
		add_action( 'woocommerce_review_order_before_payment', array( $this, 'classic_box' ) );
		add_action( 'wp_ajax_fresh_affiliate_wallet', array( $this, 'ajax_update' ) );
		add_action( 'woocommerce_blocks_loaded', array( $this, 'register_store_api' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'checkout_assets' ), 30 );
		add_action( 'woocommerce_checkout_create_order', array( $this, 'add_order_meta' ), 20, 2 );
		add_action( 'woocommerce_store_api_checkout_update_order_meta', array( $this, 'add_store_order_meta' ) );
		add_action( 'woocommerce_after_checkout_validation', array( $this, 'validate_minimum_payment' ), 20, 2 );
		add_action( 'woocommerce_checkout_order_created', array( $this, 'reserve_for_order' ), 20 );
		add_action( 'woocommerce_checkout_order_processed', array( $this, 'reserve_order_credit' ), 5, 3 );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( $this, 'reserve_block_order_credit' ), 5 );
		add_action( 'woocommerce_order_status_changed', array( $this, 'order_status_changed' ), 30, 4 );
	}

	public static function earned( $affiliate_id ) {
		global $wpdb;
		return (float) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(SUM(amount),0) FROM " . Fresh_Affiliate_DB::table( 'referrals' ) . " WHERE affiliate_id = %d AND status = 'approved'", absint( $affiliate_id ) ) );
	}

	public static function reserved_or_spent( $affiliate_id ) {
		global $wpdb;
		return (float) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(SUM(amount),0) FROM " . Fresh_Affiliate_DB::table( 'wallet_transactions' ) . " WHERE affiliate_id = %d AND status IN ('reserved','completed')", absint( $affiliate_id ) ) );
	}

	public static function available( $affiliate_id ) {
		return max( 0, round( self::earned( $affiliate_id ) - self::reserved_or_spent( $affiliate_id ), wc_get_price_decimals() ) );
	}

	public static function reserve( $affiliate_id, $amount, $type, $order_id = 0, $payout_id = 0, $note = '' ) {
		global $wpdb;
		$affiliate_id = absint( $affiliate_id );
		$amount = round( (float) $amount, wc_get_price_decimals() );
		if ( ! $affiliate_id || $amount <= 0 ) {
			return new WP_Error( 'insufficient_balance', __( 'Požadovaná částka převyšuje dostupné provize.', 'fresh-affiliate' ) );
		}
		$lock = 'fresh_affiliate_wallet_' . get_current_blog_id() . '_' . $affiliate_id;
		if ( 1 !== (int) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 5)', $lock ) ) ) {
			return new WP_Error( 'wallet_busy', __( 'Zůstatek je právě aktualizován. Zkuste to znovu.', 'fresh-affiliate' ) );
		}
		if ( $amount > self::available( $affiliate_id ) + 0.0001 ) {
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
			return new WP_Error( 'insufficient_balance', __( 'Požadovaná částka převyšuje dostupné provize.', 'fresh-affiliate' ) );
		}
		$now = current_time( 'mysql', true );
		$ok = $wpdb->insert(
			Fresh_Affiliate_DB::table( 'wallet_transactions' ),
			array( 'affiliate_id' => $affiliate_id, 'order_id' => absint( $order_id ), 'payout_request_id' => absint( $payout_id ), 'type' => sanitize_key( $type ), 'amount' => $amount, 'status' => 'reserved', 'note' => sanitize_textarea_field( $note ), 'created_at' => $now, 'updated_at' => $now ),
			array( '%d', '%d', '%d', '%s', '%f', '%s', '%s', '%s', '%s' )
		);
		$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
		return $ok ? absint( $wpdb->insert_id ) : new WP_Error( 'wallet_db', __( 'Částku se nepodařilo rezervovat.', 'fresh-affiliate' ) );
	}

	public static function set_transaction_status( $id, $status ) {
		global $wpdb;
		if ( ! in_array( $status, array( 'reserved', 'completed', 'reversed' ), true ) ) {
			return false;
		}
		return false !== $wpdb->update( Fresh_Affiliate_DB::table( 'wallet_transactions' ), array( 'status' => $status, 'updated_at' => current_time( 'mysql', true ) ), array( 'id' => absint( $id ) ), array( '%s', '%s' ), array( '%d' ) );
	}

	private function affiliate() {
		return is_user_logged_in() ? Fresh_Affiliate_DB::get_affiliate_by_user( get_current_user_id() ) : false;
	}

	private function coupon_code() {
		return self::COUPON_PREFIX . get_current_user_id();
	}

	private function session_amount() {
		return WC()->session ? max( 0, (float) WC()->session->get( 'fresh_affiliate_credit', 0 ) ) : 0;
	}

	/** The customer enters a GROSS amount of credit, including any cart tax. */
	private function coupon_nominal_amount() {
		return WC()->session ? max( 0, (float) WC()->session->get( 'fresh_affiliate_coupon_net_amount', $this->session_amount() ) ) : 0;
	}

	/** WooCommerce coupons may separately discount products and their tax. */
	private function actual_cart_credit( $coupon_code ) {
		return ( WC()->cart && WC()->cart->has_discount( $coupon_code ) )
			? max( 0, (float) WC()->cart->get_coupon_discount_amount( $coupon_code, false ) )
			: 0.0;
	}

	/** Use the current shop name so Fresh Affiliate remains reusable on other sites. */
	private static function minimum_info_message( $minimum ) {
		$shop = wp_strip_all_tags( get_bloginfo( 'name' ) );
		$minimum_text = html_entity_decode( wp_strip_all_tags( wc_price( $minimum ) ), ENT_QUOTES, 'UTF-8' );
		return sprintf(
			__( 'Interním pravidlem e-shopu %1$s je uhradit z objednávky alespoň %2$s vlastní platbou, nikoli získanými provizemi. Provizní kredit se započítává proti celkové ceně zboží včetně případné DPH. U neplátce DPH jde o konečnou cenu bez samostatně vyčíslené daně. Minimální doplatek není obecnou zákonnou povinností.', 'fresh-affiliate' ),
			$shop,
			$minimum_text
		);
	}

	private function max_for_cart( $affiliate ) {
		if ( ! WC()->cart ) {
			return 0;
		}
		$current = $this->session_amount();
		$total_before_credit = max( 0, (float) WC()->cart->get_total( 'edit' ) + $current );
		$minimum = max( 0.01, (float) Fresh_Affiliate_DB::settings()['minimum_checkout_payment'] );
		return max( 0, min( self::available( $affiliate->id ), $total_before_credit - $minimum ) );
	}

	public function virtual_coupon( $data, $code, $coupon = null ) {
		if ( 0 !== strpos( (string) $code, self::COUPON_PREFIX ) || $code !== $this->coupon_code() ) {
			return $data;
		}
		$affiliate = $this->affiliate();
		// The coupon API accepts a nominal discount; taxes are discounted separately.
		// Keep its nominal value separate from the GROSS credit charged to the wallet.
		$amount = $affiliate ? min( $this->coupon_nominal_amount(), $this->session_amount(), self::available( $affiliate->id ) ) : 0;
		return $amount > 0 ? array( 'amount' => $amount, 'discount_type' => 'fixed_cart', 'individual_use' => false, 'virtual' => true ) : false;
	}

	public function coupon_label( $label, $coupon ) {
		return 0 === strpos( $coupon->get_code(), self::COUPON_PREFIX ) ? __( 'Uplatněné provize (kredit)', 'fresh-affiliate' ) : $label;
	}

	public function classic_box() {
		$affiliate = $this->affiliate();
		if ( ! $affiliate || 'active' !== $affiliate->status || self::available( $affiliate->id ) <= 0 ) {
			return;
		}
		$minimum = max( 0.01, (float) Fresh_Affiliate_DB::settings()['minimum_checkout_payment'] );
		$balance_html = wc_price( self::available( $affiliate->id ) );
		$minimum_html = wc_price( $minimum );
		echo '<div class="fresh-affiliate-checkout"><h3>' . esc_html__( 'Použít provize jako slevu', 'fresh-affiliate' ) . '</h3>';
		echo '<p class="fa-credit-balance">' . wp_kses_post( sprintf( __( 'Dostupný zůstatek: %s. Minimální vlastní úhrada: %s.', 'fresh-affiliate' ), $balance_html, '<strong>' . $minimum_html . '</strong>' ) ) . '</p>';
		echo '<details class="fa-credit-info"><summary>' . esc_html__( 'Proč je vyžadován minimální doplatek?', 'fresh-affiliate' ) . '</summary><p>' . esc_html( self::minimum_info_message( $minimum ) ) . '</p></details>';
		echo '<div class="fa-credit-controls"><input type="number" min="0" step="0.01" class="fa-credit-amount" aria-label="' . esc_attr__( 'Částka provizí k uplatnění', 'fresh-affiliate' ) . '" value="' . esc_attr( $this->session_amount() ) . '"><button type="button" class="button elementor-button fa-credit-apply">' . esc_html__( 'Použít', 'fresh-affiliate' ) . '</button><button type="button" class="button elementor-button fa-credit-remove">' . esc_html__( 'Odebrat', 'fresh-affiliate' ) . '</button></div><span class="fa-credit-feedback" role="status" aria-live="polite" style="display:none"></span></div>';
	}

	public function ajax_update() {
		check_ajax_referer( 'fresh_affiliate_wallet', 'nonce' );
		$affiliate = $this->affiliate();
		if ( ! $affiliate || ! WC()->session || ! WC()->cart ) {
			wp_send_json_error( array( 'message' => __( 'Provize nelze použít.', 'fresh-affiliate' ) ), 400 );
		}
		$remove = ! empty( $_POST['remove'] );
		$amount = $remove ? 0 : max( 0, (float) wc_format_decimal( wp_unslash( $_POST['amount'] ?? 0 ) ) );
		$amount = min( $amount, $this->max_for_cart( $affiliate ) );
		$this->apply_to_cart( $amount );
		$applied = $amount > 0 && WC()->cart->has_discount( $this->coupon_code() );
		if ( $amount > 0 && ! $applied ) {
			wp_send_json_error( array( 'message' => __( 'Slevu se nepodařilo uplatnit. Zkuste to znovu.', 'fresh-affiliate' ) ), 409 );
		}
		wp_send_json_success( array( 'amount' => $this->session_amount(), 'message' => $amount > 0 ? __( 'Provize byly odečteny z ceny objednávky.', 'fresh-affiliate' ) : __( 'Uplatnění provizí bylo odebráno.', 'fresh-affiliate' ) ) );
	}

	private function apply_to_cart( $amount ) {
		$code = $this->coupon_code();
		$decimals = wc_get_price_decimals();
		$amount = round( max( 0, (float) $amount ), $decimals );
		if ( WC()->cart->has_discount( $code ) ) {
			WC()->cart->remove_coupon( $code );
		}
		WC()->session->set( 'fresh_affiliate_credit', $amount );
		WC()->session->set( 'fresh_affiliate_coupon_net_amount', $amount );
		if ( $amount > 0 ) {
			WC()->cart->apply_coupon( $code );
		}
		WC()->cart->calculate_totals();

		$minimum = max( 0.01, (float) Fresh_Affiliate_DB::settings()['minimum_checkout_payment'] );
		// A fixed-cart coupon can reduce BOTH net and tax. Never discount more
		// from the customer's GROSS order than the earned credit being used.
		// In a non-VAT-registered shop this normally converges immediately.
		for ( $attempt = 0; $amount > 0 && $attempt < 7; $attempt++ ) {
			$actual = $this->actual_cart_credit( $code );
			$remaining = (float) WC()->cart->get_total( 'edit' );
			$target = max( 0, min( $amount, $actual + $remaining - $minimum ) );
			if ( $actual <= $target + 0.0049 ) {
				break;
			}
			$nominal = $this->coupon_nominal_amount();
			if ( $nominal <= 0 || $actual <= 0 ) {
				break;
			}
			$corrected = round( max( 0, $nominal * $target / $actual ), $decimals );
			if ( $corrected >= $nominal ) {
				$corrected = max( 0, $nominal - pow( 10, -$decimals ) );
			}
			WC()->cart->remove_coupon( $code );
			WC()->session->set( 'fresh_affiliate_coupon_net_amount', $corrected );
			if ( $corrected > 0 ) {
				WC()->cart->apply_coupon( $code );
			}
			WC()->cart->calculate_totals();
		}
		$actual = round( $this->actual_cart_credit( $code ), $decimals );
		$remaining = (float) WC()->cart->get_total( 'edit' );
		if ( $actual > $amount + 0.005 || ( $actual > 0 && $remaining + 0.005 < $minimum ) ) {
			// Fail closed instead of giving a discount larger than the reserved credit.
			WC()->cart->remove_coupon( $code );
			WC()->session->set( 'fresh_affiliate_credit', 0 );
			WC()->session->set( 'fresh_affiliate_coupon_net_amount', 0 );
			WC()->cart->calculate_totals();
			return;
		}
		// From this point forward, the wallet uses the *actual gross order
		// reduction* including tax (not the coupon's nominal pre-tax value).
		WC()->session->set( 'fresh_affiliate_credit', $actual );
	}

	public function validate_minimum_payment( $data, $errors ) {
		if ( $this->session_amount() <= 0 || ! WC()->cart ) {
			return;
		}
		$minimum = max( 0.01, (float) Fresh_Affiliate_DB::settings()['minimum_checkout_payment'] );
		if ( (float) WC()->cart->get_total( 'edit' ) + 0.0001 < $minimum ) {
			$errors->add( 'fresh_affiliate_minimum', sprintf( __( 'Po použití provizí musí zbývat k úhradě alespoň %s.', 'fresh-affiliate' ), wp_strip_all_tags( wc_price( $minimum ) ) ) );
		}
	}

	public function register_store_api() {
		if ( function_exists( 'woocommerce_store_api_register_update_callback' ) ) {
			woocommerce_store_api_register_update_callback( array( 'namespace' => 'fresh-affiliate', 'callback' => array( $this, 'store_api_update' ) ) );
		}
	}

	public function store_api_update( $data ) {
		$affiliate = $this->affiliate();
		if ( ! $affiliate || ! WC()->cart || ! WC()->session ) {
			throw new Exception( esc_html__( 'Provize nelze použít.', 'fresh-affiliate' ) );
		}
		$amount = isset( $data['amount'] ) ? max( 0, (float) wc_format_decimal( $data['amount'] ) ) : 0;
		if ( ! empty( $data['remove'] ) ) {
			$amount = 0;
		}
		$this->apply_to_cart( min( $amount, $this->max_for_cart( $affiliate ) ) );
	}

	public function checkout_assets() {
		if ( ! is_checkout() || ! is_user_logged_in() ) {
			return;
		}
		$affiliate = $this->affiliate();
		if ( ! $affiliate ) {
			return;
		}
		wp_enqueue_style( 'fresh-affiliate-account', FRESH_AFFILIATE_URL . 'assets/css/frontend.css', array(), FRESH_AFFILIATE_VERSION );
		wp_enqueue_style( 'fresh-affiliate-account-v3', FRESH_AFFILIATE_URL . 'assets/css/frontend-v3.css', array( 'fresh-affiliate-account' ), FRESH_AFFILIATE_VERSION );
		// Classic checkout requires only jQuery. A hard dependency on wc-blocks-checkout
		// prevents this script from loading on sites using Woo's shortcode checkout.
		$deps = array( 'jquery' );
		$post = get_post();
		if ( $post && function_exists( 'has_block' ) && has_block( 'woocommerce/checkout', $post ) ) {
			if ( wp_script_is( 'wp-element', 'registered' ) ) { $deps[] = 'wp-element'; }
			if ( wp_script_is( 'wc-blocks-checkout', 'registered' ) ) { $deps[] = 'wc-blocks-checkout'; }
		}
		wp_enqueue_script( 'fresh-affiliate-checkout', FRESH_AFFILIATE_URL . 'assets/js/checkout.js', $deps, FRESH_AFFILIATE_VERSION, true );
		$minimum = max( 0.01, (float) Fresh_Affiliate_DB::settings()['minimum_checkout_payment'] );
		wp_localize_script( 'fresh-affiliate-checkout', 'FreshAffiliateWallet', array( 'ajaxUrl' => admin_url( 'admin-ajax.php' ), 'nonce' => wp_create_nonce( 'fresh_affiliate_wallet' ), 'balance' => self::available( $affiliate->id ), 'minimum' => $minimum, 'minimumText' => html_entity_decode( wp_strip_all_tags( wc_price( $minimum ) ), ENT_QUOTES, 'UTF-8' ), 'minimumInfoText' => self::minimum_info_message( $minimum ), 'currency' => get_woocommerce_currency_symbol(), 'current' => $this->session_amount() ) );
	}

	public function add_order_meta( $order, $data ) {
		$this->write_order_meta( $order );
	}

	public function add_store_order_meta( $order ) {
		$this->write_order_meta( $order );
	}

	/** Actual discount applied to this order, including saved VAT, for the affiliate wallet coupon only. */
	private function applied_coupon_amount( $order, $coupon_code ) {
		$applied = 0.0;
		foreach ( $order->get_items( 'coupon' ) as $coupon_item ) {
			if ( wc_format_coupon_code( $coupon_item->get_code() ) === wc_format_coupon_code( $coupon_code ) ) {
				$applied += max( 0, (float) $coupon_item->get_discount() + (float) $coupon_item->get_discount_tax() );
			}
		}
		return round( $applied, wc_get_price_decimals() );
	}

	private function write_order_meta( $order ) {
		$affiliate = $this->affiliate();
		$requested = $this->session_amount();
		if ( ! $affiliate || $requested <= 0 ) {
			return;
		}
		// Never reserve more credit than WooCommerce actually deducted from this order.
		// This also prevents a wallet debit if the coupon silently failed to apply.
		$actual = $this->applied_coupon_amount( $order, $this->coupon_code() );
		$amount = min( $requested, self::available( $affiliate->id ), $actual );
		if ( $amount > 0 ) {
			$order->update_meta_data( '_fresh_affiliate_credit', $amount );
			$order->update_meta_data( '_fresh_affiliate_credit_affiliate_id', $affiliate->id );
		}
	}

	public function reserve_order_credit( $order_id, $posted_data = array(), $order = null ) {
		$this->reserve_for_order( $order instanceof WC_Order ? $order : wc_get_order( $order_id ) );
	}

	public function reserve_block_order_credit( $order ) {
		$this->reserve_for_order( $order );
	}

	public function reserve_for_order( $order ) {
		if ( ! $order instanceof WC_Order || $order->get_meta( '_fresh_affiliate_wallet_transaction_id' ) ) {
			return;
		}
		global $wpdb;
		$existing = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM " . Fresh_Affiliate_DB::table( 'wallet_transactions' ) . " WHERE order_id = %d AND type = 'order_discount' LIMIT 1", $order->get_id() ) );
		if ( $existing ) {
			$order->update_meta_data( '_fresh_affiliate_wallet_transaction_id', absint( $existing ) );
			$order->save();
			return;
		}
		$amount = (float) $order->get_meta( '_fresh_affiliate_credit' );
		$affiliate_id = absint( $order->get_meta( '_fresh_affiliate_credit_affiliate_id' ) );
		if ( $amount <= 0 || ! $affiliate_id ) {
			return;
		}
		// Recheck persisted coupon totals before locking wallet funds.
		$credit_user = Fresh_Affiliate_DB::get_affiliate( $affiliate_id );
		if ( ! $credit_user ) { return; }
		$effective_credit = $this->applied_coupon_amount( $order, self::COUPON_PREFIX . absint( $credit_user->user_id ) );
		$amount = min( $amount, $effective_credit );
		if ( $amount <= 0 ) { return; }
		if ( (float) $order->get_total() < max( 0.01, (float) Fresh_Affiliate_DB::settings()['minimum_checkout_payment'] ) ) {
			throw new Exception( esc_html__( 'Objednávka po slevě nesplňuje minimální vlastní úhradu.', 'fresh-affiliate' ) );
		}
		$transaction = self::reserve( $affiliate_id, $amount, 'order_discount', $order->get_id(), 0, __( 'Sleva použitá v objednávce.', 'fresh-affiliate' ) );
		if ( is_wp_error( $transaction ) ) {
			throw new Exception( esc_html( $transaction->get_error_message() ) );
		}
		$order->update_meta_data( '_fresh_affiliate_wallet_transaction_id', $transaction );
		$order->update_meta_data( '_fresh_affiliate_credit', $amount );
		$order->save();
		$order->add_order_note( sprintf( __( 'Fresh Affiliate: z provizí byla použita sleva %s.', 'fresh-affiliate' ), wp_strip_all_tags( wc_price( $amount, array( 'currency' => $order->get_currency() ) ) ) ) );
		if ( WC()->session ) {
			WC()->session->set( 'fresh_affiliate_credit', 0 );
		}
	}

	public function order_status_changed( $order_id, $old_status, $new_status, $order ) {
		$order = $order instanceof WC_Order ? $order : wc_get_order( $order_id );
		$transaction_id = $order ? absint( $order->get_meta( '_fresh_affiliate_wallet_transaction_id' ) ) : 0;
		if ( ! $transaction_id ) {
			return;
		}
		if ( in_array( $new_status, array( 'processing', 'completed' ), true ) ) {
			self::set_transaction_status( $transaction_id, 'completed' );
		} elseif ( in_array( $new_status, array( 'cancelled', 'failed', 'refunded' ), true ) ) {
			self::set_transaction_status( $transaction_id, 'reversed' );
		}
	}
}
