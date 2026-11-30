<?php
defined( 'ABSPATH' ) || exit;

final class Fresh_Affiliate_WooCommerce {
	private $tracker;
	private $processing = false;

	public function __construct( Fresh_Affiliate_Tracker $tracker ) {
		$this->tracker = $tracker;
		add_action( 'woocommerce_checkout_order_processed', array( $this, 'classic_checkout_processed' ), 20, 3 );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( $this, 'block_checkout_processed' ), 20, 1 );
		add_action( 'woocommerce_order_status_changed', array( $this, 'order_status_changed' ), 20, 4 );
		add_action( 'woocommerce_created_customer', array( $this, 'customer_created' ), 20, 1 );
		add_action( 'woocommerce_order_refunded', array( $this, 'order_refunded' ), 20, 2 );
	}

	public function classic_checkout_processed( $order_id, $posted_data = array(), $order = null ) {
		$order = $order instanceof WC_Order ? $order : wc_get_order( $order_id );
		$this->process_order( $order );
	}

	public function block_checkout_processed( $order ) {
		$this->process_order( $order );
	}

	public function customer_created( $customer_id ) {
		$user = get_userdata( absint( $customer_id ) );
		if ( ! $user ) {
			return;
		}
		$parent = current_user_can( 'manage_woocommerce' ) ? false : $this->tracker->get_current_affiliate();
		if ( $parent ) {
			Fresh_Affiliate_Lifetime::assign( $user->ID, $user->user_email, $parent->id, 'registration', 0 );
		}
	}

	public function process_order( $order ) {
		if ( $this->processing || ! $order instanceof WC_Order ) {
			return;
		}
		$this->processing = true;
		try {
			$settings = Fresh_Affiliate_DB::settings();
			$user_id = $this->ensure_customer_account( $order );
			$email = strtolower( sanitize_email( $order->get_billing_email() ) );
			$lifetime = Fresh_Affiliate_Lifetime::get( $user_id, $email );
			// Evaluate the previous relationship BEFORE counting this order.
			// Otherwise an expired relation can be silently reactivated by a new purchase.
			if ( $lifetime ) {
				$lifetime = Fresh_Affiliate_Lifetime::expire_if_needed( $lifetime, $order->get_id() );
			}
			if ( $lifetime && ! absint( $lifetime->first_order_id ) ) {
				$first_order_id = Fresh_Affiliate_Lifetime::backfill_first_order( $lifetime );
				if ( $first_order_id ) { $lifetime->first_order_id = $first_order_id; }
			}
			$source = $lifetime ? (string) $lifetime->source : 'lifetime';
			$referrer = $lifetime ? Fresh_Affiliate_Lifetime::affiliate( $user_id, $email ) : false;

			// Orders created by Fresh Sales / merchant mode explicitly carry the merchant affiliate.
			$merchant_affiliate_id = absint( $order->get_meta( '_fresh_affiliate_merchant_affiliate_id', true ) );
			$merchant_order = 'yes' === $order->get_meta( '_fresh_affiliate_merchant_order', true );
			$merchant_affiliate = $merchant_affiliate_id ? Fresh_Affiliate_DB::get_affiliate( $merchant_affiliate_id ) : false;

			$cookie_affiliate = ( $merchant_order || current_user_can( 'manage_woocommerce' ) ) ? false : $this->tracker->get_current_affiliate();
			$network_affiliate = $merchant_order ? false : Fresh_Affiliate_Network_Coupons::order_affiliate($order);
			if ( ! $referrer ) {
				$candidate = $merchant_affiliate && 'active' === (string) $merchant_affiliate->status ? $merchant_affiliate : ($network_affiliate ?: $cookie_affiliate);
				if ( $candidate && ( ! $user_id || absint( $candidate->user_id ) !== absint( $user_id ) ) ) {
					$source = $merchant_affiliate && absint( $candidate->id ) === absint( $merchant_affiliate->id ) ? 'merchant' : ( $network_affiliate && absint( $candidate->id ) === absint( $network_affiliate->id ) ? 'coupon' : 'cookie' );
					if ( $lifetime && 'expired' === (string) ( $lifetime->binding_status ?? 'active' ) ) {
						// Reassign only on a PAID order; registration or friendship is not sufficient.
						$claimed = Fresh_Affiliate_Lifetime::claim_expired_on_paid_order( $lifetime, $candidate->id, $order );
						if ( ! is_wp_error( $claimed ) ) {
							$lifetime = $claimed;
							$referrer = Fresh_Affiliate_Lifetime::affiliate( $user_id, $email );
							$source = 'qualified_order';
						}
					} else {
						$lifetime = Fresh_Affiliate_Lifetime::assign( $user_id, $email, $candidate->id, $source, $order->get_id() );
						if ( ! is_wp_error( $lifetime ) && $lifetime ) {
							$referrer = Fresh_Affiliate_Lifetime::affiliate( $user_id, $email );
							$source = (string) $lifetime->source;
						}
					}
				}
			}

			if ( $referrer && ! empty( $referrer->is_partner ) && 'active' === (string) $referrer->status ) {
				$this->create_referral( $order, $referrer, $user_id, $source );
			}
		} finally {
			$this->processing = false;
		}
	}

	private function ensure_customer_account( WC_Order $order ) {
		$user_id = absint( $order->get_customer_id() );
		if ( $user_id ) {
			return $user_id;
		}
		$settings = Fresh_Affiliate_DB::settings();
		if ( 'yes' !== $settings['auto_register_customer'] ) {
			return 0;
		}
		$email = sanitize_email( $order->get_billing_email() );
		if ( ! $email ) {
			return 0;
		}
		$user = get_user_by( 'email', $email );
		if ( $user ) {
			$user_id = $user->ID;
		} else {
			$user_id = wc_create_new_customer(
				$email,
				'',
				'',
				array(
					'first_name' => $order->get_billing_first_name(),
					'last_name'  => $order->get_billing_last_name(),
				)
			);
			if ( is_wp_error( $user_id ) ) {
				$order->add_order_note( __( 'Fresh Affiliate: zákaznický účet se nepodařilo automaticky vytvořit.', 'fresh-affiliate' ) );
				return 0;
			}
		}
		$order->set_customer_id( absint( $user_id ) );
		$order->save();
		return absint( $user_id );
	}

	private function create_referral( WC_Order $order, $affiliate, $user_id, $source ) {
		global $wpdb;
		$table = Fresh_Affiliate_DB::table( 'referrals' );
		$existing = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE order_id = %d", $order->get_id() ) );
		if ( $existing ) {
			return absint( $existing );
		}
        if ($user_id && (int)$affiliate->user_id===(int)$user_id) return 0;
        $owner=get_userdata((int)$affiliate->user_id);
        if($owner && strtolower(sanitize_email($order->get_billing_email()))===strtolower(sanitize_email($owner->user_email)))return 0;

		$settings = Fresh_Affiliate_DB::settings();
		if ( ! apply_filters( 'fresh_affiliate_order_eligible', true, $order, $affiliate, $settings ) ) {
			return 0;
		}
		$partner_rate_set = null !== $affiliate->commission_rate && '' !== $affiliate->commission_rate;
		$default_rate = $partner_rate_set ? (float) $affiliate->commission_rate : (float) $settings['commission_rate'];
		// An explicit partner rate must not be changed by category or global rate filters.
		if ( ! $partner_rate_set ) {
			$default_rate = (float) apply_filters( 'fresh_affiliate_commission_rate', $default_rate, $order, $affiliate, $settings );
		}
		$calculation = $this->calculate_commission( $order, $affiliate, $settings, $default_rate );
		$rate = (float) $calculation['effective_rate'];
		$base = (float) $calculation['base'];
		$amount = round( max( 0, (float) $calculation['amount'] ), wc_get_price_decimals() );
		if ( $amount <= 0 ) {
			return 0;
		}

		$now = current_time( 'mysql', true );
		$is_merchant_order = 'merchant' === $source;
		$visit_id = $is_merchant_order ? 0 : $this->tracker->get_visit_id();
		$campaign = $is_merchant_order ? '' : substr( sanitize_title( $this->tracker->get_campaign() ), 0, 100 );
		$inserted = $wpdb->insert(
			$table,
			array(
				'affiliate_id'          => absint( $affiliate->id ),
				'customer_user_id'      => absint( $user_id ),
				'customer_affiliate_id' => 0,
				'visit_id'              => $visit_id,
				'order_id'              => $order->get_id(),
				'amount'                => $amount,
				'order_total'           => (float) $order->get_total(),
				'commission_rate'       => $rate,
				'commission_type'       => $settings['commission_type'],
				'currency'              => substr( $order->get_currency(), 0, 3 ),
				'status'                => 'pending',
				'source'                => substr( sanitize_key( $source ), 0, 20 ),
				'campaign'              => $campaign,
				'created_at'            => $now,
				'updated_at'            => $now,
			),
			array( '%d', '%d', '%d', '%d', '%d', '%f', '%f', '%f', '%s', '%s', '%s', '%s', '%s', '%s', '%s' )
		);
		if ( ! $inserted ) {
			return 0;
		}
		$referral_id = absint( $wpdb->insert_id );
		$order->update_meta_data( '_fresh_affiliate_referral_id', $referral_id );
		$order->update_meta_data( '_fresh_affiliate_id', absint( $affiliate->id ) );
		if ( ! empty( $calculation['breakdown'] ) ) {
			$order->update_meta_data( '_fresh_affiliate_commission_breakdown', wp_json_encode( $calculation['breakdown'] ) );
			$order->update_meta_data( '_fresh_affiliate_mixed_rates', ! empty( $calculation['mixed_rates'] ) ? 'yes' : 'no' );
		}
		$order->save();
		$note = sprintf( __( 'Fresh Affiliate: vytvořena lifetime provize #%1$d ve výši %2$s.', 'fresh-affiliate' ), $referral_id, wp_strip_all_tags( wc_price( $amount, array( 'currency' => $order->get_currency() ) ) ) );
		if ( ! empty( $calculation['mixed_rates'] ) ) {
			$note .= ' ' . __( 'Objednávka obsahuje více provizních sazeb podle kategorií produktů.', 'fresh-affiliate' );
		}
		$order->add_order_note( $note );

		if ( $visit_id ) {
			$wpdb->update( Fresh_Affiliate_DB::table( 'visits' ), array( 'order_id' => $order->get_id() ), array( 'id' => $visit_id ), array( '%d' ), array( '%d' ) );
		}
		do_action( 'fresh_affiliate_referral_created', $referral_id, $order, $affiliate );
		return $referral_id;
	}


	/**
	 * Calculate the order commission item by item so product-category overrides
	 * can coexist with the global/partner rate in one WooCommerce order.
	 */
	private function calculate_commission( WC_Order $order, $affiliate, $settings, $default_rate ) {
		if ( 'fixed' === $settings['commission_type'] ) {
			$base = $this->commission_base( $order, $settings );
			$base = (float) apply_filters( 'fresh_affiliate_commission_base', $base, $order, $affiliate, $settings );
			return array(
				'amount'         => max( 0, (float) $default_rate ),
				'base'           => max( 0, $base ),
				'effective_rate' => max( 0, (float) $default_rate ),
				'breakdown'      => array(),
				'mixed_rates'    => false,
			);
		}

		$raw_base = 0.0;
		$amount = 0.0;
		$breakdown = array();
		$rates_used = array();
		$credit_ratios = $this->wallet_credit_restore_ratios( $order );

		foreach ( $order->get_items( 'line_item' ) as $item_id => $item ) {
			$product = $item->get_product();
			$product_id = $product ? $product->get_id() : $item->get_product_id();
			$lookup_product_id = $product && $product->is_type( 'variation' ) ? $product->get_parent_id() : $product_id;
			// Wallet credit is already earned remuneration used as partial payment.
			// Restore ONLY this coupon's share; ordinary sale coupons remain discounted.
			$item_base = $this->item_commission_base_with_credit( $item, $settings, $credit_ratios );
			// An explicit partner rate (including 0%) takes priority over all product categories.
			$partner_override = null !== $affiliate->commission_rate && '' !== $affiliate->commission_rate;
			$rule = $partner_override
				? array( 'rate' => $default_rate, 'term_id' => 0, 'term_name' => '', 'source' => 'partner' )
				: $this->category_commission_rule( $lookup_product_id, $default_rate );
			$item_rate = $partner_override
				? (float) $default_rate
				: (float) apply_filters( 'fresh_affiliate_item_commission_rate', $rule['rate'], $item, $order, $affiliate, $rule, $settings );
			$item_rate = min( 100, max( 0, $item_rate ) );
			$item_amount = $item_base * $item_rate / 100;
			$raw_base += $item_base;
			$amount += $item_amount;
			$rates_used[] = number_format( $item_rate, 4, '.', '' );
			$breakdown[] = array(
				'item_id'       => absint( $item_id ),
				'product_id'    => absint( $lookup_product_id ),
				'product_name'  => $item->get_name(),
				'base'          => round( $item_base, wc_get_price_decimals() ),
				'rate'          => $item_rate,
				'commission'    => round( $item_amount, wc_get_price_decimals() ),
				'category_id'   => absint( $rule['term_id'] ),
				'category_name' => (string) $rule['term_name'],
				'source'        => (string) $rule['source'],
			);
		}

		// Shipping has no product category, so it keeps the partner/global rate.
		if ( 'yes' !== $settings['exclude_shipping'] ) {
			$shipping_base = (float) $order->get_shipping_total();
			if ( 'yes' !== $settings['exclude_tax'] ) {
				$shipping_base += (float) $order->get_shipping_tax();
			}
			$shipping_base = max( 0, $shipping_base );
			if ( $shipping_base > 0 ) {
				$shipping_amount = $shipping_base * $default_rate / 100;
				$raw_base += $shipping_base;
				$amount += $shipping_amount;
				$rates_used[] = number_format( $default_rate, 4, '.', '' );
				$breakdown[] = array(
					'item_id'       => 0,
					'product_id'    => 0,
					'product_name'  => __( 'Doprava', 'fresh-affiliate' ),
					'base'          => round( $shipping_base, wc_get_price_decimals() ),
					'rate'          => $default_rate,
					'commission'    => round( $shipping_amount, wc_get_price_decimals() ),
					'category_id'   => 0,
					'category_name' => '',
					'source'        => 'default',
				);
			}
		}

		$filtered_base = (float) apply_filters( 'fresh_affiliate_commission_base', $raw_base, $order, $affiliate, $settings );
		$filtered_base = max( 0, $filtered_base );
		// Do not cap the commission by the remaining cash payment: the wallet
		// credit is part of the eligible purchase value, not an excluded discount.
		if ( $raw_base > 0 && abs( $filtered_base - $raw_base ) > 0.0001 ) {
			$scale = $filtered_base / $raw_base;
			$amount *= $scale;
			foreach ( $breakdown as &$part ) {
				$part['base'] = round( (float) $part['base'] * $scale, wc_get_price_decimals() );
				$part['commission'] = round( (float) $part['commission'] * $scale, wc_get_price_decimals() );
			}
			unset( $part );
		}

		$unique_rates = array_values( array_unique( $rates_used ) );
		$effective_rate = $filtered_base > 0 ? ( $amount / $filtered_base * 100 ) : 0;
		return array(
			'amount'         => max( 0, $amount ),
			'base'           => $filtered_base,
			'effective_rate' => $effective_rate,
			'breakdown'      => $breakdown,
			'mixed_rates'    => count( $unique_rates ) > 1,
		);
	}

	/**
	 * Category commission rule precedence:
	 * 1) nearest category rule assigned to the product,
	 * 2) inherited parent-category rule,
	 * 3) partner/global default rate.
	 * If equally specific categories contain different rules, the lower rate wins
	 * to avoid accidentally overpaying commission on multi-category products.
	 */
	private function category_commission_rule( $product_id, $default_rate ) {
		$product_id = absint( $product_id );
		if ( ! $product_id ) {
			return array( 'rate' => (float) $default_rate, 'term_id' => 0, 'term_name' => '', 'source' => 'default' );
		}
		$direct_terms = wp_get_post_terms( $product_id, 'product_cat', array( 'fields' => 'ids' ) );
		if ( is_wp_error( $direct_terms ) || ! $direct_terms ) {
			return array( 'rate' => (float) $default_rate, 'term_id' => 0, 'term_name' => '', 'source' => 'default' );
		}

		$candidates = array();
		foreach ( $direct_terms as $direct_term_id ) {
			$distance = 0;
			$term_id = absint( $direct_term_id );
			while ( $term_id ) {
				$value = get_term_meta( $term_id, '_fresh_affiliate_commission_rate', true );
				if ( '' !== $value ) {
					$term = get_term( $term_id, 'product_cat' );
					$candidates[] = array(
						'rate'      => min( 100, max( 0, (float) $value ) ),
						'term_id'   => $term_id,
						'term_name' => $term && ! is_wp_error( $term ) ? $term->name : '',
						'distance'  => $distance,
					);
					break;
				}
				$term = get_term( $term_id, 'product_cat' );
				if ( ! $term || is_wp_error( $term ) || ! $term->parent ) {
					break;
				}
				$term_id = absint( $term->parent );
				$distance++;
			}
		}
		if ( ! $candidates ) {
			return array( 'rate' => (float) $default_rate, 'term_id' => 0, 'term_name' => '', 'source' => 'default' );
		}
		usort(
			$candidates,
			static function ( $a, $b ) {
				if ( $a['distance'] === $b['distance'] ) {
					if ( (float) $a['rate'] === (float) $b['rate'] ) {
						return $a['term_id'] <=> $b['term_id'];
					}
					return (float) $a['rate'] < (float) $b['rate'] ? -1 : 1;
				}
				return $a['distance'] < $b['distance'] ? -1 : 1;
			}
		);
		$chosen = $candidates[0];
		return array(
			'rate'      => (float) $chosen['rate'],
			'term_id'   => absint( $chosen['term_id'] ),
			'term_name' => (string) $chosen['term_name'],
			'source'    => 0 === (int) $chosen['distance'] ? 'category' : 'category_inherited',
		);
	}

	/**
	 * Wallet coupon is a funding source from previously earned commissions. Woo
	 * applies it as an ordinary coupon, reducing item totals, so we reconstruct
	 * its share of the discounts for referral calculation. Other coupons remain
	 * discounted. The Woo order API exposes per-order coupon amounts, but not
	 * coupon-by-line allocations. If multiple coupons exist, prorate only the
	 * wallet coupon's share across the per-item discount deltas.
	 */
	private function wallet_credit_restore_ratios( WC_Order $order ) {
		$wallet_net = 0.0;
		$wallet_tax = 0.0;
		foreach ( $order->get_items( 'coupon' ) as $coupon ) {
			if ( 0 === strpos( wc_format_coupon_code( $coupon->get_code() ), Fresh_Affiliate_Wallet::COUPON_PREFIX ) ) {
				$wallet_net += max( 0, (float) $coupon->get_discount() );
				$wallet_tax += max( 0, (float) $coupon->get_discount_tax() );
			}
		}
		$discount_net = 0.0;
		$discount_tax = 0.0;
		foreach ( $order->get_items( 'line_item' ) as $item ) {
			$discount_net += max( 0, (float) $item->get_subtotal() - (float) $item->get_total() );
			$discount_tax += max( 0, (float) $item->get_subtotal_tax() - (float) $item->get_total_tax() );
		}
		return array(
			'net' => $discount_net > 0 ? min( 1.0, $wallet_net / $discount_net ) : 0.0,
			'tax' => $discount_tax > 0 ? min( 1.0, $wallet_tax / $discount_tax ) : 0.0,
		);
	}

	private function item_commission_base_with_credit( $item, $settings, $credit_ratios ) {
		$net = (float) $item->get_total();
		$net += max( 0, (float) $item->get_subtotal() - $net ) * $credit_ratios['net'];
		$base = $net;
		if ( 'yes' !== $settings['exclude_tax'] ) {
			$tax = (float) $item->get_total_tax();
			$base += $tax + max( 0, (float) $item->get_subtotal_tax() - $tax ) * $credit_ratios['tax'];
		}
		return max( 0, $base );
	}

	private function commission_base( WC_Order $order, $settings ) {
		$base = 0.0;
		$credit_ratios = $this->wallet_credit_restore_ratios( $order );
		foreach ( $order->get_items( 'line_item' ) as $item ) {
			$base += $this->item_commission_base_with_credit( $item, $settings, $credit_ratios );
		}
		if ( 'yes' !== $settings['exclude_shipping'] ) {
			$base += (float) $order->get_shipping_total();
			if ( 'yes' !== $settings['exclude_tax'] ) {
				$base += (float) $order->get_shipping_tax();
			}
		}
		return max( 0, $base );
	}

	public function order_status_changed( $order_id, $old_status, $new_status, $order ) {
		if ( ! $order instanceof WC_Order ) {
			$order = wc_get_order( $order_id );
		}
		if ( ! $order ) {
			return;
		}
		if ( in_array( $new_status, array( 'pending', 'on-hold', 'processing', 'completed' ), true ) ) {
			$this->process_order( $order );
		}
		// Provize se už automaticky neschvaluje pouze podle zaplacení objednávky.
		// Zůstává jako pending (Neschválená), dokud ji správce ručně neschválí
		// ve Fresh Affiliate → Provize. Storno/refund ji naopak může zamítnout.
		if ( in_array( $new_status, array( 'cancelled', 'failed', 'refunded' ), true ) ) {
			$this->reject_order_referral( $order );
		}
	}

	private function set_referral_status( $order_id, $new_status, $allowed_current ) {
		global $wpdb;
		$table = Fresh_Affiliate_DB::table( 'referrals' );
		$placeholders = implode( ',', array_fill( 0, count( $allowed_current ), '%s' ) );
		$args = array_merge( array( $new_status, current_time( 'mysql', true ), absint( $order_id ) ), $allowed_current );
		$sql = "UPDATE {$table} SET status = %s, updated_at = %s WHERE order_id = %d AND status IN ({$placeholders})";
		$wpdb->query( $wpdb->prepare( $sql, $args ) );
	}

	private function reject_order_referral( WC_Order $order ) {
		global $wpdb;
		$table = Fresh_Affiliate_DB::table( 'referrals' );
		$status = $wpdb->get_var( $wpdb->prepare( "SELECT status FROM {$table} WHERE order_id = %d", $order->get_id() ) );
		if ( 'paid' === $status ) {
			$order->add_order_note( __( 'Fresh Affiliate: objednávka byla stornována/refundována až po vyplacení provize. Je nutná ruční kontrola.', 'fresh-affiliate' ) );
			return;
		}
		$this->set_referral_status( $order->get_id(), 'rejected', array( 'pending', 'unpaid', 'approved' ) );
	}

	public function order_refunded( $order_id, $refund_id ) {
		global $wpdb;
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}
		$table = Fresh_Affiliate_DB::table( 'referrals' );
		$referral = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE order_id = %d", $order_id ) );
		if ( ! $referral || 'paid' === $referral->status ) {
			if ( $referral && 'paid' === $referral->status ) {
				$order->add_order_note( __( 'Fresh Affiliate: objednávka byla částečně refundována po vyplacení provize. Je nutná ruční kontrola.', 'fresh-affiliate' ) );
			}
			return;
		}
		$order_total = max( 0.01, (float) $referral->order_total );
		$remaining = max( 0, $order_total - abs( (float) $order->get_total_refunded() ) );
		$new_amount = round( (float) $referral->amount * ( $remaining / $order_total ), wc_get_price_decimals() );
		$wpdb->update(
			$table,
			array(
				'amount'     => $new_amount,
				'status'     => $new_amount > 0 ? $referral->status : 'rejected',
				'updated_at' => current_time( 'mysql', true ),
			),
			array( 'id' => $referral->id ),
			array( '%f', '%s', '%s' ),
			array( '%d' )
		);
	}
}
