<?php
/**
 * Cleanup of affiliate membership when a WordPress user is deleted.
 * Independent of Fresh Community; historical commission, wallet and payout ledgers
 * are NEVER deleted or recalculated.
 */
defined('ABSPATH') || exit;
final class Fresh_Affiliate_User_Cleanup {
    public static function boot(): void {
        add_action('delete_user', [self::class, 'purge'], 8, 1);
        if (is_multisite()) add_action('wpmu_delete_user', [self::class, 'purge'], 8, 1);
    }
    private static function count(string $table, string $where, array $values): int {
        global $wpdb;
        return (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$table} WHERE {$where}", ...$values));
    }
    /** Count what will be unlinked and what remains in accounting archives. */
    public static function preview(int $uid): array {
        $result = ['affiliate_id'=>0,'incoming'=>0,'outgoing'=>0,'children'=>0,'financial'=>0,'customer_financial'=>0,'visits'=>0,'archived'=>false];
        if ($uid < 1 || !class_exists('Fresh_Affiliate_DB')) return $result;
        $user = get_userdata($uid);
        if (!$user) return $result;
        $email = strtolower(sanitize_email($user->user_email));
        $record = Fresh_Affiliate_DB::get_affiliate_record_by_user($uid);
        $aid = $record ? absint($record->id) : 0;
        $result['affiliate_id'] = $aid;
        $l = Fresh_Affiliate_DB::table('lifetime_customers');
        $result['incoming'] = self::count($l, 'customer_user_id=%d OR customer_email=%s', [$uid,$email]);
        $result['customer_financial'] = self::count(Fresh_Affiliate_DB::table('referrals'), 'customer_user_id=%d', [$uid]);
        if ($aid) {
            $result['outgoing'] = self::count($l, 'affiliate_id=%d AND customer_user_id<>%d', [$aid,$uid]);
            $result['children'] = self::count(Fresh_Affiliate_DB::table('affiliates'), 'parent_id=%d', [$aid]);
            $result['visits'] = self::count(Fresh_Affiliate_DB::table('visits'), 'affiliate_id=%d', [$aid]);
            $result['financial'] += self::count(Fresh_Affiliate_DB::table('referrals'), 'affiliate_id=%d OR customer_affiliate_id=%d', [$aid,$aid]);
            $result['financial'] += self::count(Fresh_Affiliate_DB::table('wallet_transactions'), 'affiliate_id=%d', [$aid]);
            $result['financial'] += self::count(Fresh_Affiliate_DB::table('payout_requests'), 'affiliate_id=%d', [$aid]);
            $result['financial'] += self::count(Fresh_Affiliate_DB::table('merchant_orders'), 'merchant_affiliate_id=%d', [$aid]);
        }
        // Customer's existing purchases/commissions remain in accounting independently of membership.
        $result['archived'] = $result['financial'] > 0;
        return $result;
    }
    public static function purge(int $uid): void {
        if ($uid < 1 || !class_exists('Fresh_Affiliate_DB')) return;
        $user = get_userdata($uid);
        if (!$user) return;
        global $wpdb;
        $email = strtolower(sanitize_email($user->user_email));
        $record = Fresh_Affiliate_DB::get_affiliate_record_by_user($uid);
        $aid = $record ? absint($record->id) : 0;
        $summary = self::preview($uid);

        // Release incoming and outgoing lifetime attribution so an account recreated
        // with the same email is treated as a NEW customer for affiliate purposes.
        $l = Fresh_Affiliate_DB::table('lifetime_customers');
        $wpdb->delete($l, ['customer_user_id'=>$uid], ['%d']);
        if ($email !== '') $wpdb->delete($l, ['customer_email'=>$email], ['%s']);
        if ($aid) $wpdb->delete($l, ['affiliate_id'=>$aid], ['%d']);

        if ($aid) {
            // An affiliate in a financial ledger cannot be physically removed:
            // keep its immutable ID for historical commissions/payouts, but disable
            // use, prevent fresh referrals and delete payment-contact information.
            if ($summary['archived']) {
                $wpdb->update(Fresh_Affiliate_DB::table('affiliates'), [
                    'is_partner'=>0, 'status'=>'inactive', 'merchant_status'=>'none',
                    'payment_email'=>'', 'updated_at'=>current_time('mysql',true),
                ], ['id'=>$aid], ['%d','%s','%s','%s','%s'], ['%d']);
            } else {
                $wpdb->delete(Fresh_Affiliate_DB::table('visits'), ['affiliate_id'=>$aid], ['%d']);
                $wpdb->delete(Fresh_Affiliate_DB::table('affiliates'), ['id'=>$aid], ['%d']);
            }
            // Downline members continue to exist independently but lose a deleted parent.
            $wpdb->update(Fresh_Affiliate_DB::table('affiliates'),
                ['parent_id'=>0,'updated_at'=>current_time('mysql',true)],
                ['parent_id'=>$aid], ['%d','%s'], ['%d']);
        }

        // Purely test/non-financial assignment events can be deleted. If money was
        // involved, retain events as historical audit alongside commission ledgers.
        if (!$summary['archived'] && !$summary['customer_financial']) {
            $events = Fresh_Affiliate_DB::table('lifetime_events');
            $wpdb->delete($events, ['customer_user_id'=>$uid], ['%d']);
            if ($email !== '') $wpdb->delete($events, ['customer_email'=>$email], ['%s']);
            if ($aid) {
                $wpdb->delete($events, ['old_affiliate_id'=>$aid], ['%d']);
                $wpdb->delete($events, ['new_affiliate_id'=>$aid], ['%d']);
            }
        }
        // Never delete referrals, wallet, payout_requests, merchant_orders or Woo orders.
    }
}
