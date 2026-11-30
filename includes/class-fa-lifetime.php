<?php
defined( 'ABSPATH' ) || exit;

/**
 * Lifetime customer -> partner attribution.
 *
 * Fresh Affiliate 0.5 separates customers from affiliate accounts. A customer
 * can have exactly one lifetime partner, while only users who join the partner
 * programme have a row in fresh_affiliate_affiliates.
 */
final class Fresh_Affiliate_Lifetime {
    /** Read attribution without claiming or rewriting a customer identity. */
    public static function peek($uid=0,$email='') {
        global $wpdb;$uid=absint($uid);$email=strtolower(sanitize_email($email));$table=Fresh_Affiliate_DB::table('lifetime_customers');
        if($uid){$row=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE customer_user_id=%d ORDER BY id ASC LIMIT 1",$uid));if($row)return $row;}
        if($email){$row=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE customer_email=%s ORDER BY id ASC LIMIT 1",$email));if($row && (!$uid||!absint($row->customer_user_id)||absint($row->customer_user_id)===$uid))return $row;}
        return false;
    }
    /** Registered customer identity is the WP account, not an arbitrary checkout billing address. */
    private static function identity_email(int $uid,string $email): string {
        if($uid && ($user=get_userdata($uid)))$email=$user->user_email;
        return strtolower(sanitize_email($email));
    }
    public static function get($user_id=0,$email='') {
        global $wpdb;$uid=absint($user_id);$email=self::identity_email($uid,(string)$email);$table=Fresh_Affiliate_DB::table('lifetime_customers');
        if($uid){
            $row=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE customer_user_id=%d ORDER BY id ASC LIMIT 1",$uid));
            if($row){
                // Do not steal a different row's email, and do not report an unsuccessful write as successful.
                if($email && $row->customer_email!==$email && !self::peek(0,$email)){
                    $saved=$wpdb->update($table,['customer_email'=>$email,'updated_at'=>current_time('mysql',true)],['id'=>$row->id],['%s','%s'],['%d']);
                    if($saved!==false)$row->customer_email=$email;
                }
                return $row;
            }
        }
        if(!$email)return false;
        $row=self::peek(0,$email);if(!$row)return false;
        if($uid && absint($row->customer_user_id) && absint($row->customer_user_id)!==$uid)return false;
        if($uid && !absint($row->customer_user_id)){
            $saved=$wpdb->update($table,['customer_user_id'=>$uid,'updated_at'=>current_time('mysql',true)],['id'=>$row->id,'customer_user_id'=>0],['%d','%s'],['%d','%d']);
            if($saved===1)$row->customer_user_id=$uid;
            else { $row=self::peek(0,$email);if(!$row || absint($row->customer_user_id)!==$uid)return false; }
        }
        return $row;
    }


	/**
	 * Najde první smysluplnou WooCommerce objednávku zákazníka podle účtu
	 * a případně i fakturačního e-mailu. Používá wc_get_orders, takže funguje
	 * i s HPOS.
	 */
	public static function find_first_order_id( $user_id = 0, $email = '' ) {
		if ( ! function_exists( 'wc_get_orders' ) ) {
			return 0;
		}
		$user_id = absint( $user_id );
		$email = strtolower( sanitize_email( $email ) );
		$statuses = array_values( array_diff( array_keys( wc_get_order_statuses() ), array( 'wc-cancelled', 'wc-failed', 'wc-refunded', 'wc-checkout-draft' ) ) );
		$candidates = array();
		$base = array(
			'limit'   => 1,
			'orderby' => 'date',
			'order'   => 'ASC',
			'status'  => $statuses,
			'return'  => 'objects',
		);
		if ( $user_id ) {
			$orders = wc_get_orders( array_merge( $base, array( 'customer_id' => $user_id ) ) );
			if ( $orders ) { $candidates[] = $orders[0]; }
		}
		if ( $email ) {
			$orders = wc_get_orders( array_merge( $base, array( 'billing_email' => $email ) ) );
			if ( $orders ) { $candidates[] = $orders[0]; }
		}
		if ( ! $candidates ) {
			return 0;
		}
		usort( $candidates, static function ( $a, $b ) {
			$ad = $a->get_date_created();
			$bd = $b->get_date_created();
			$at = $ad ? $ad->getTimestamp() : PHP_INT_MAX;
			$bt = $bd ? $bd->getTimestamp() : PHP_INT_MAX;
			return $at <=> $bt;
		} );
		return absint( $candidates[0]->get_id() );
	}

	/**
	 * Doplní chybějící první objednávku do existující lifetime vazby.
	 */
	public static function backfill_first_order( $row ) {
		global $wpdb;
		if ( ! $row || empty( $row->id ) ) {
			return 0;
		}
		if ( ! empty( $row->first_order_id ) ) {
			return absint( $row->first_order_id );
		}
		$order_id = self::find_first_order_id( absint( $row->customer_user_id ?? 0 ), (string) ( $row->customer_email ?? '' ) );
		if ( $order_id ) {
			$wpdb->update(
				Fresh_Affiliate_DB::table( 'lifetime_customers' ),
				array( 'first_order_id' => $order_id, 'updated_at' => current_time( 'mysql', true ) ),
				array( 'id' => absint( $row->id ) ),
				array( '%d', '%s' ),
				array( '%d' )
			);
		}
		return $order_id;
	}

	public static function affiliate( $user_id = 0, $email = '' ) {
		$row = self::get( $user_id, $email );
		if ( ! $row ) {
			return false;
		}
		if ( ! self::is_active_binding( $row ) ) {
			return false;
		}
		$affiliate = Fresh_Affiliate_DB::get_affiliate( absint( $row->affiliate_id ) );
		return $affiliate && ! empty( $affiliate->is_partner ) && 'active' === (string) $affiliate->status ? $affiliate : false;
	}

	/**
	 * First-touch lifetime assignment. Existing relationships are never replaced.
	 */
	public static function assign( $user_id, $email, $affiliate_id, $source = 'cookie', $first_order_id = 0 ) {
		global $wpdb;
		$user_id = absint( $user_id );
		$email = self::identity_email($user_id,(string)$email);
		$affiliate_id = absint( $affiliate_id );
		$first_order_id = absint( $first_order_id );
		if ( ! $affiliate_id || ( ! $user_id && ! $email ) ) {
			return new WP_Error( 'invalid_lifetime_customer', __( 'Chybí zákazník nebo partner pro lifetime vazbu.', 'fresh-affiliate' ) );
		}
		$affiliate = Fresh_Affiliate_DB::get_affiliate( $affiliate_id );
		if ( ! $affiliate || empty( $affiliate->is_partner ) || 'active' !== (string) $affiliate->status ) {
			return new WP_Error( 'invalid_lifetime_affiliate', __( 'Lifetime partner není aktivní.', 'fresh-affiliate' ) );
		}
		$owner=get_userdata(absint($affiliate->user_id));
        if ( ($user_id && absint( $affiliate->user_id ) === $user_id) || ($email && $owner && strtolower(sanitize_email($owner->user_email))===$email) ) {
			return new WP_Error( 'self_lifetime', __( 'Partner nemůže být lifetime partnerem sám sobě.', 'fresh-affiliate' ) );
		}
		$existing = self::get( $user_id, $email );
		if ( $existing ) {
			if ( ! self::is_active_binding( $existing ) ) {
				// Community/registration must not reclaim an expired relation.
				// Only the paid-order path can do this safely.
				return new WP_Error( 'expired_lifetime_requires_paid_order', __( 'Původní lifetime vazba vypršela; nového partnera lze přiřadit až při zaplacené referenční objednávce.', 'fresh-affiliate' ) );
			}
			if ( ! absint( $existing->first_order_id ) && $first_order_id ) {
				$wpdb->update(
					Fresh_Affiliate_DB::table( 'lifetime_customers' ),
					array( 'first_order_id' => $first_order_id, 'updated_at' => current_time( 'mysql', true ) ),
					array( 'id' => absint( $existing->id ) ),
					array( '%d', '%s' ),
					array( '%d' )
				);
				$existing->first_order_id = $first_order_id;
			}
			return $existing;
		}
		$now = current_time( 'mysql', true );
		$inserted = $wpdb->insert(
			Fresh_Affiliate_DB::table( 'lifetime_customers' ),
			array(
				'customer_user_id' => $user_id,
				'customer_email'   => $email,
				'affiliate_id'     => $affiliate_id,
				'first_order_id'   => $first_order_id,
				'source'           => substr( sanitize_key( $source ), 0, 30 ),
				'created_at'       => $now,
				'updated_at'       => $now,
			),
			array( '%d', '%s', '%d', '%d', '%s', '%s', '%s' )
		);
		if ( ! $inserted ) {
			// Race-safe fallback: another request may have inserted the row first.
			$existing = self::get( $user_id, $email );
			return $existing ?: new WP_Error( 'lifetime_db_error', __( 'Lifetime vazbu se nepodařilo uložit.', 'fresh-affiliate' ) );
		}
		$row = self::get( $user_id, $email );
		do_action( 'fresh_affiliate_lifetime_assigned', $row, $affiliate );
		return $row;
	}

	/**
	 * Return whether the current partner retains the protected lifetime attribution.
	 * When qualification is switched off, 0.5.x behavior is preserved unchanged.
	 * Paid WooCommerce orders count per CUSTOMER in a rolling window.
	 */
	public static function is_active_binding( $row, $exclude_order_id = 0 ) {
		if ( ! $row ) {
			return false;
		}
		$settings = Fresh_Affiliate_DB::settings();
		if ( 'yes' !== $settings['lifetime_qualification'] ) {
			return true;
		}
		if ( 'expired' === (string) ( $row->binding_status ?? 'active' ) ) {
			return false;
		}
		if ( ! function_exists( 'wc_get_orders' ) ) {
			return true; // WooCommerce offline: fail-safe; never steal a customer's partner.
		}
		$window_days = max( 1, min( 3650, absint( $settings['lifetime_window_days'] ) ) );
		$since = time() - $window_days * DAY_IN_SECONDS;
		// Previous partner's orders must not qualify a newly assigned partner.
		$assigned_since = strtotime( (string) $row->created_at . ' UTC' );
		if ( $assigned_since ) {
			$since = max( $since, $assigned_since - 60 );
		}
		$qualified = self::qualified_order_stats( absint( $row->customer_user_id ), (string) $row->customer_email, $since, absint( $exclude_order_id ), $settings );
		if ( null === $qualified ) {
			return true; // Query overflow or backend failure must never revoke attribution.
		}
		$min_orders = max( 1, absint( $settings['lifetime_min_orders'] ) );
		$min_turnover = max( 0, (float) $settings['lifetime_min_turnover'] );
		$orders_met = $qualified['orders'] >= $min_orders;
		$revenue_met = $qualified['turnover'] >= $min_turnover;
		$rule = (string) $settings['lifetime_rule'];
		$meets = 'both' === $rule ? $orders_met && $revenue_met : ( 'either' === $rule ? $orders_met || $revenue_met : ( 'turnover' === $rule ? $revenue_met : $orders_met ) );
		if ( $meets ) {
			return true;
		}
		// New registrations and existing bindings on first activation have a full
		// qualification period; do not expire them at the moment policy is enabled.
		$assigned = strtotime( (string) $row->created_at . ' UTC' ) ?: time();
		$policy_started = strtotime( (string) get_option( 'fresh_affiliate_lifetime_policy_started_gmt', '' ) . ' UTC' ) ?: time();
		$grace_started = max( $assigned, $policy_started );
		return time() <= $grace_started + $window_days * DAY_IN_SECONDS;
	}

	/**
	 * Only paid Woo orders count. Net paid value subtracts refunded amounts;
	 * other currencies are not added as if they were the store base currency.
	 * HPOS-safe wc_get_orders() is used, not direct wp_posts SQL.
	 * Returns null on failure to prevent accidental loss of lifetime status.
	 */
	private static function qualified_order_stats( $user_id, $email, $since, $exclude_order_id, $settings ) {
		$email = strtolower( sanitize_email( $email ) );
		$selectors = array();
		if ( $user_id ) {
			$selectors[] = array( 'customer_id' => $user_id );
		}
		if ( $email ) {
			$selectors[] = array( 'billing_email' => $email );
		}
		if ( ! $selectors ) {
			return array( 'orders' => 0, 'turnover' => 0.0 );
		}
		$seen = array();
		$orders_count = 0;
		$turnover = 0.0;
		$currency = function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : '';
		foreach ( $selectors as $filter ) {
			for ( $page = 1; $page <= 30; $page++ ) {
				$args = array_merge( array(
					'limit' => 100,
					'page' => $page,
					'orderby' => 'date',
					'order' => 'DESC',
					'status' => array( 'processing', 'completed' ),
					'date_paid' => '>=' . absint( $since ),
					'return' => 'objects',
				), $filter );
				$orders = wc_get_orders( $args );
				if ( ! is_array( $orders ) ) {
					return null;
				}
				foreach ( $orders as $order ) {
					if ( ! $order instanceof WC_Order ) {
						continue;
					}
					$id = absint( $order->get_id() );
					if ( $id === $exclude_order_id || isset( $seen[ $id ] ) ) {
						continue;
					}
					$seen[ $id ] = true;
					$paid = $order->get_date_paid();
					if ( ! $paid || $paid->getTimestamp() < $since || ( $currency && $currency !== $order->get_currency() ) ) {
						continue;
					}
					$net = max( 0, (float) $order->get_total() - (float) $order->get_total_refunded() );
					if ( $net <= 0 ) {
						continue;
					}
					++$orders_count;
					$turnover += $net;
				}
				if ( count( $orders ) < 100 ) {
					break;
				}
				if ( 30 === $page ) {
					return null;
				}
			}
		}
		return array( 'orders' => $orders_count, 'turnover' => round( $turnover, 2 ) );
	}

	/** Persist expiration only after checking it against orders BEFORE the current one. */
	public static function expire_if_needed( $row, $exclude_order_id = 0 ) {
		if ( ! $row || self::is_active_binding( $row, $exclude_order_id ) ) {
			return $row;
		}
		if ( 'expired' === (string) ( $row->binding_status ?? 'active' ) ) {
			return $row;
		}
		global $wpdb;
		$table = Fresh_Affiliate_DB::table( 'lifetime_customers' );
		$changed = $wpdb->update( $table,
			array( 'binding_status' => 'expired', 'expired_at' => current_time( 'mysql', true ) ),
			array( 'id' => absint( $row->id ), 'affiliate_id' => absint( $row->affiliate_id ), 'binding_status' => 'active' ),
			array( '%s', '%s' ), array( '%d', '%d', '%s' )
		);
		if ( 1 === (int) $changed ) {
			self::record_event( $row, absint( $row->affiliate_id ), 0, 0, 'expired', 'Roční kvalifikační podmínky nebyly splněny.' );
		}
		return self::get( absint( $row->customer_user_id ), (string) $row->customer_email );
	}

	/**
	 * Reassign an EXPIRED relationship only on a qualified, already paid order.
	 * The original referral commissions are immutable and history is retained.
	 */
	public static function claim_expired_on_paid_order( $row, $affiliate_id, $order ) {
		if ( ! $row || ! $order instanceof WC_Order || ! $order->is_paid() || ! in_array( $order->get_status(), array( 'processing', 'completed' ), true ) ) {
			return new WP_Error( 'fa_claim_requires_paid_order', __( 'Převod lifetime vyžaduje zaplacenou objednávku.', 'fresh-affiliate' ) );
		}
		$old = self::expire_if_needed( $row, $order->get_id() );
		if ( ! $old || 'expired' !== (string) ( $old->binding_status ?? 'active' ) || self::is_active_binding( $old ) ) {
			return new WP_Error( 'fa_claim_not_expired', __( 'Lifetime vazba není uvolněná.', 'fresh-affiliate' ) );
		}
		$affiliate = Fresh_Affiliate_DB::get_affiliate( $affiliate_id );
		if ( ! $affiliate || 'active' !== (string) $affiliate->status || ! $affiliate->is_partner || absint( $affiliate->user_id ) === absint( $order->get_customer_id() ) ) {
			return new WP_Error( 'fa_claim_invalid_partner', __( 'Partner není aktivní.', 'fresh-affiliate' ) );
		}
		$user_id = absint( $order->get_customer_id() );
		$email = strtolower( sanitize_email( $order->get_billing_email() ) );
		if ( $user_id && absint( $old->customer_user_id ) && $user_id !== absint( $old->customer_user_id ) ) {
			return new WP_Error( 'fa_claim_customer_mismatch', __( 'Zákaznický účet nesouhlasí.', 'fresh-affiliate' ) );
		}
		if ( $email && $old->customer_email && $email !== strtolower( (string) $old->customer_email ) ) {
			return new WP_Error( 'fa_claim_email_mismatch', __( 'E-mail objednávky nesouhlasí.', 'fresh-affiliate' ) );
		}
		global $wpdb;
		$table = Fresh_Affiliate_DB::table( 'lifetime_customers' );
		$generation = max( 1, absint( $old->assignment_generation ?? 1 ) );
		$now = current_time( 'mysql', true );
		$affected = $wpdb->query( $wpdb->prepare(
			"UPDATE {$table} SET affiliate_id = %d, first_order_id = %d, source = %s, binding_status = 'active', expired_at = NULL, created_at = %s, updated_at = %s, assignment_generation = assignment_generation + 1 WHERE id = %d AND affiliate_id = %d AND binding_status = 'expired' AND assignment_generation = %d",
			absint( $affiliate_id ), absint( $order->get_id() ), 'qualified_order', $now, $now, absint( $old->id ), absint( $old->affiliate_id ), $generation
		) );
		if ( 1 !== (int) $affected ) {
			return new WP_Error( 'fa_claim_race', __( 'Lifetime vazba se mezitím změnila.', 'fresh-affiliate' ) );
		}
		self::record_event( $old, absint( $old->affiliate_id ), absint( $affiliate_id ), $order->get_id(), 'reassigned', 'Změna partnera po expiraci na základě zaplacené objednávky.' );
		$new = self::get( absint( $old->customer_user_id ), (string) $old->customer_email );
		do_action( 'fresh_affiliate_lifetime_reassigned', $new, $old, $order );
		return $new;
	}

	/**
	 * Explicit administrator reassignment. This is NEVER invoked from referrals,
	 * registration or community invites. Historical commissions are immutable.
	 * For safety require the current generation and partner to be unchanged.
	 */
	public static function admin_transfer( $binding_id, $new_affiliate_id, $expected_affiliate_id, $expected_generation, $reason, $actor_user_id ) {
		global $wpdb;
		$binding_id = absint( $binding_id );
		$new_affiliate_id = absint( $new_affiliate_id );
		$expected_affiliate_id = absint( $expected_affiliate_id );
		$expected_generation = absint( $expected_generation );
		$actor_user_id = absint( $actor_user_id );
		$reason = trim( sanitize_textarea_field( $reason ) );
		if ( ! $actor_user_id || ! user_can( $actor_user_id, 'manage_options' ) ) {
			return new WP_Error( 'fa_transfer_permission', __( 'Změnit lifetime partnera smí pouze administrátor webu.', 'fresh-affiliate' ) );
		}
		if ( strlen( $reason ) < 8 || strlen( $reason ) > 1000 ) {
			return new WP_Error( 'fa_transfer_reason', __( 'Zadejte důvod změny (alespoň 8 znaků, nejvýše 1000).', 'fresh-affiliate' ) );
		}
		if ( ! $binding_id || ! $new_affiliate_id || ! $expected_affiliate_id || ! $expected_generation || $new_affiliate_id === $expected_affiliate_id ) {
			return new WP_Error( 'fa_transfer_invalid', __( 'Neplatný zákazník nebo nový partner je shodný s původním.', 'fresh-affiliate' ) );
		}
		$new_partner = Fresh_Affiliate_DB::get_affiliate( $new_affiliate_id );
		if ( ! $new_partner || 'active' !== (string) $new_partner->status || ! absint( $new_partner->is_partner ) ) {
			return new WP_Error( 'fa_transfer_invalid_partner', __( 'Nový partner musí být aktivní v provizním programu.', 'fresh-affiliate' ) );
		}
		$table = Fresh_Affiliate_DB::table( 'lifetime_customers' );
		$wpdb->query( 'START TRANSACTION' );
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d FOR UPDATE", $binding_id ) );
		if ( ! $row || absint( $row->affiliate_id ) !== $expected_affiliate_id || max( 1, absint( $row->assignment_generation ?? 1 ) ) !== $expected_generation ) {
			$wpdb->query( 'ROLLBACK' );
			return new WP_Error( 'fa_transfer_changed', __( 'Vazba se mezitím změnila. Obnovte stránku a zkuste to znovu.', 'fresh-affiliate' ) );
		}
		if ( absint( $row->customer_user_id ) && absint( $row->customer_user_id ) === absint( $new_partner->user_id ) ) {
			$wpdb->query( 'ROLLBACK' );
			return new WP_Error( 'fa_transfer_self', __( 'Zákazník nemůže být svým vlastním partnerem.', 'fresh-affiliate' ) );
		}
		$partner_user = get_userdata( absint( $new_partner->user_id ) );
		if ( $partner_user && strtolower( sanitize_email( $partner_user->user_email ) ) === strtolower( sanitize_email( $row->customer_email ) ) ) {
			$wpdb->query( 'ROLLBACK' );
			return new WP_Error( 'fa_transfer_self', __( 'Zákazník nemůže být svým vlastním partnerem.', 'fresh-affiliate' ) );
		}
		$now = current_time( 'mysql', true );
		$changed = $wpdb->query( $wpdb->prepare(
			"UPDATE {$table} SET affiliate_id = %d, source = 'admin-transfer', binding_status = 'active', expired_at = NULL, assignment_generation = assignment_generation + 1, created_at = %s, updated_at = %s WHERE id = %d AND affiliate_id = %d AND assignment_generation = %d",
			$new_affiliate_id, $now, $now, $binding_id, $expected_affiliate_id, $expected_generation
		) );
		if ( 1 !== (int) $changed ) {
			$wpdb->query( 'ROLLBACK' );
			return new WP_Error( 'fa_transfer_conflict', __( 'Převod se nepodařilo bezpečně uložit.', 'fresh-affiliate' ) );
		}
		$recorded = self::record_event( $row, $expected_affiliate_id, $new_affiliate_id, 0, 'manual_transfer', $reason, $actor_user_id );
		if ( ! $recorded ) {
			$wpdb->query( 'ROLLBACK' );
			return new WP_Error( 'fa_transfer_audit', __( 'Nepodařilo se vytvořit auditní záznam; převod byl vrácen zpět.', 'fresh-affiliate' ) );
		}
		$wpdb->query( 'COMMIT' );
		$updated = self::get( absint( $row->customer_user_id ), (string) $row->customer_email );
		do_action( 'fresh_affiliate_lifetime_admin_transferred', $updated, $row, $actor_user_id, $reason );
		return $updated;
	}

	private static function record_event( $row, $old_affiliate_id, $new_affiliate_id, $order_id, $type, $note, $actor_user_id = 0 ) {
		global $wpdb;
		return $wpdb->insert( Fresh_Affiliate_DB::table( 'lifetime_events' ), array(
			'customer_user_id' => absint( $row->customer_user_id ),
			'customer_email' => (string) $row->customer_email,
			'old_affiliate_id' => absint( $old_affiliate_id ),
			'new_affiliate_id' => absint( $new_affiliate_id ),
			'order_id' => absint( $order_id ),
			'actor_user_id' => absint( $actor_user_id ),
			'event_type' => sanitize_key( $type ),
			'note' => sanitize_text_field( $note ),
			'created_at' => current_time( 'mysql', true ),
		), array( '%d', '%s', '%d', '%d', '%d', '%d', '%s', '%s', '%s' ) );
	}

	/**
	 * One-time migration from 0.4.x, where customers were represented as affiliate
	 * rows and parent_id held both partner-parent and customer lifetime relationships.
	 * We preserve every direct parent relationship as a lifetime customer mapping.
	 * This also means a registered partner may itself remain a customer of the partner
	 * who originally referred it, which preserves first-touch purchase attribution.
	 * Old affiliate rows are kept so genuine partner accounts and history are not lost.
	 */
	public static function migrate_legacy_customer_links() {
		if ( get_option( 'fresh_affiliate_lifetime_migrated_050' ) ) {
			return array( 'status' => 'already_done', 'migrated' => 0, 'skipped' => 0 );
		}

		global $wpdb;
		$affiliates = Fresh_Affiliate_DB::table( 'affiliates' );
		$rows = $wpdb->get_results(
			"SELECT user_id, parent_id FROM {$affiliates} WHERE user_id > 0 AND parent_id > 0 ORDER BY id ASC"
		) ?: array();

		$migrated = 0;
		$skipped  = 0;
		foreach ( $rows as $row ) {
			$user = get_userdata( absint( $row->user_id ) );
			if ( ! $user ) {
				$skipped++;
				continue;
			}
			$result = self::assign( $user->ID, $user->user_email, absint( $row->parent_id ), 'legacy-0.4', 0 );
			if ( is_wp_error( $result ) ) {
				$skipped++;
			} else {
				$migrated++;
			}
		}

		/*
		 * Do not automatically demote any legacy affiliate rows. In 0.4.x the same
		 * table represented both true partners and customer placeholders, and that
		 * distinction cannot always be reconstructed safely. Cleanup remains an
		 * explicit admin action so no genuine partner can disappear during upgrade.
		 */
		update_option( 'fresh_affiliate_lifetime_migrated_050', current_time( 'mysql', true ), false );
		return array( 'status' => 'done', 'migrated' => $migrated, 'skipped' => $skipped );
	}

}
