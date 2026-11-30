<?php
defined('ABSPATH') || exit;

/**
 * Partner-bound WooCommerce discount coupons. WooCommerce owns coupon storage
 * and totals; Fresh Affiliate only checks customer membership and attribution.
 */
final class Fresh_Affiliate_Network_Coupons {
    const META_PARTNER = '_fresh_affiliate_network_partner_id';

    public static function boot() {
        add_action('admin_menu', [self::class, 'menu']);
        add_action('admin_post_fresh_affiliate_create_network_coupon', [self::class, 'create']);
        add_filter('woocommerce_coupon_is_valid', [self::class, 'validate_coupon'], 10, 3);
        add_filter('woocommerce_coupon_error', [self::class, 'coupon_error'], 10, 3);
        add_action('woocommerce_after_checkout_validation', [self::class, 'classic_checkout_validation'], 20, 2);
        // Checkout Blocks / Store API: validate against final order billing identity.
        add_action('woocommerce_checkout_validate_order_before_payment', [self::class, 'block_checkout_validation'], 20, 2);
    }

    private static function admin_capable() {
        return current_user_can('manage_woocommerce');
    }

    public static function menu() {
        add_submenu_page(
            'fresh-affiliate', 'Síťové kupóny', 'Síťové kupóny',
            'manage_woocommerce', 'fresh-affiliate-network-coupons', [self::class, 'page']
        );
    }

    public static function page() {
        if (!self::admin_capable()) wp_die('Nemáte oprávnění.');
        global $wpdb;
        $partners = $wpdb->get_results(
            'SELECT id, user_id, code FROM ' . Fresh_Affiliate_DB::table('affiliates')
            . " WHERE is_partner = 1 AND status = 'active' ORDER BY id DESC LIMIT 500"
        ) ?: [];
        echo '<div class="wrap"><h1>Síťové kupóny Fresh Affiliate</h1>';
        echo '<p>Kupón může využít nový zákazník bez předchozího zaplaceného nákupu a bez lifetime vazby, případně kterýkoli zákazník se lifetime vazbou k vybranému partnerovi. Zákazník přiřazený do jiné sítě jej použít nemůže. Kupón při první objednávce zakládá lifetime vazbu ke svému partnerovi.</p>';
        if (isset($_GET['created'])) echo '<div class="notice notice-success"><p>Kupón byl vytvořen.</p></div>';
        if (isset($_GET['error'])) echo '<div class="notice notice-error"><p>Kupón se nepodařilo vytvořit. Zkontrolujte kód, výši slevy a stav partnera.</p></div>';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="fresh_affiliate_create_network_coupon">';
        wp_nonce_field('fresh_affiliate_create_network_coupon');
        echo '<table class="form-table"><tr><th><label for="fa-network-partner">Partner</label></th><td><select id="fa-network-partner" name="partner_id" required><option value="">— vyberte partnera —</option>';
        foreach ($partners as $partner) {
            $user = get_userdata((int) $partner->user_id);
            echo '<option value="' . (int) $partner->id . '">' . esc_html(($user ? $user->display_name : $partner->code) . ' (#' . $partner->id . ')') . '</option>';
        }
        echo '</select></td></tr><tr><th><label for="fa-network-code">Kód kupónu</label></th><td><input id="fa-network-code" name="coupon_code" type="text" maxlength="60" required placeholder="NAPR-TOMAS10"></td></tr>';
        echo '<tr><th><label for="fa-network-rate">Sleva (%)</label></th><td><input id="fa-network-rate" name="discount" type="number" value="10" min="0.01" max="100" step="0.01" required></td></tr></table>';
        echo '<p>Standardní WooCommerce procentní kupón. Slevu, platnost a omezení sortimentu lze dále upravovat ve WooCommerce → Kupóny; síťová podmínka zůstává aktivní.</p>';
        echo '<p><button class="button button-primary">Vytvořit síťový kupón</button></p></form>';
        echo '<h2>Existující síťové kupóny</h2><table class="widefat striped"><thead><tr><th>Kód</th><th>Partner</th><th>Sleva</th><th>Stav</th></tr></thead><tbody>';
        $items = get_posts([
            'post_type' => 'shop_coupon', 'post_status' => ['publish', 'draft', 'private'],
            'posts_per_page' => 100, 'meta_key' => self::META_PARTNER, 'orderby' => 'date', 'order' => 'DESC',
        ]);
        if (!$items) echo '<tr><td colspan="4">Zatím žádné síťové kupóny.</td></tr>';
        foreach ($items as $item) {
            $coupon = new WC_Coupon($item->ID);
            $affiliate = self::coupon_partner($coupon);
            $partner_id = absint($coupon->get_meta(self::META_PARTNER, true));
            $user = $affiliate ? get_userdata((int) $affiliate->user_id) : false;
            $link = get_edit_post_link($item->ID);
            echo '<tr><td><a href="' . esc_url($link ?: '#') . '"><code>' . esc_html($coupon->get_code()) . '</code></a></td><td>'
                . esc_html($user ? $user->display_name : '#' . $partner_id) . '</td><td>'
                . esc_html($coupon->get_amount() . ' %') . '</td><td>'
                . esc_html($affiliate ? $item->post_status : 'Partner není aktivní') . '</td></tr>';
        }
        echo '</tbody></table></div>';
    }

    public static function create() {
        if (!self::admin_capable()) wp_die('Nemáte oprávnění.', '', ['response' => 403]);
        check_admin_referer('fresh_affiliate_create_network_coupon');
        $url = admin_url('admin.php?page=fresh-affiliate-network-coupons');
        $partner_id = absint($_POST['partner_id'] ?? 0);
        $partner = Fresh_Affiliate_DB::get_affiliate($partner_id);
        $code = wc_format_coupon_code(sanitize_text_field((string) wp_unslash($_POST['coupon_code'] ?? '')));
        $discount = (float) wc_format_decimal(wp_unslash($_POST['discount'] ?? '0'));
        if (!$partner || empty($partner->is_partner) || $partner->status !== 'active'
            || $code === '' || strlen($code) > 60 || wc_get_coupon_id_by_code($code)
            || $discount <= 0 || $discount > 100) {
            wp_safe_redirect(add_query_arg('error', 'invalid', $url)); exit;
        }
        try {
            $coupon = new WC_Coupon();
            $coupon->set_code($code);
            $coupon->set_discount_type('percent');
            $coupon->set_amount($discount);
            $coupon->set_individual_use(true);
            $coupon->set_description('Síťový kupón Fresh Affiliate, partner #' . $partner_id);
            $coupon->update_meta_data(self::META_PARTNER, $partner_id);
            $id = $coupon->save();
        } catch (Exception $exception) {
            $id = 0;
        }
        wp_safe_redirect(add_query_arg($id ? 'created' : 'error', '1', $url)); exit;
    }

    public static function coupon_partner($coupon) {
        if (!$coupon instanceof WC_Coupon || !$coupon->get_id()) return false;
        $id = absint($coupon->get_meta(self::META_PARTNER, true));
        if (!$id) return false;
        $affiliate = Fresh_Affiliate_DB::get_affiliate($id);
        return $affiliate && !empty($affiliate->is_partner) && $affiliate->status === 'active' ? $affiliate : false;
    }

    private static function is_network_coupon($coupon) {
        return $coupon instanceof WC_Coupon && $coupon->get_id()
            && absint($coupon->get_meta(self::META_PARTNER, true)) > 0;
    }

    private static function paid_before(int $uid, array $emails, int $exclude_order_id = 0): bool {
        if (!function_exists('wc_get_orders')) return true; // Fail closed without WooCommerce.
        $base = [
            'status' => wc_get_is_paid_statuses(),
            'limit' => 10, 'return' => 'ids', 'orderby' => 'date', 'order' => 'ASC',
        ];
        $queries = [];
        if ($uid) $queries[] = ['customer_id' => $uid];
        foreach ($emails as $email) $queries[] = ['billing_email' => $email];
        foreach ($queries as $query) {
            $ids = wc_get_orders(array_merge($base, $query));
            foreach ($ids as $id) {
                if (absint($id) !== $exclude_order_id) return true;
            }
        }
        return false;
    }

    /**
     * Never transfer a customer with a lifetime relation to another partner.
     * An unauthenticated cart visitor can preview the discount, but checkout
     * must supply a billing email and pass the same check before payment.
     */
    public static function eligible($affiliate, int $uid = 0, string $email = '', int $exclude_order_id = 0): bool {
        if (!$affiliate || empty($affiliate->is_partner) || $affiliate->status !== 'active') return false;
        $uid = absint($uid);
        $email = strtolower(sanitize_email($email));
        $user = $uid ? get_userdata($uid) : false;
        $emails = array_values(array_unique(array_filter([$email, $user ? strtolower(sanitize_email($user->user_email)) : ''])));
        if ($uid && $email && ($known=get_user_by('email',$email)) && (int)$known->ID!==$uid) return false;
        if (!$uid && $email) {
            $known = get_user_by('email', $email);
            if ($known) {
                $uid = (int) $known->ID;
                $alias = strtolower(sanitize_email($known->user_email));
                if ($alias && !in_array($alias, $emails, true)) $emails[] = $alias;
            }
        }
        // Partner purchases may be paid with earned wallet credit, not a network discount.
        if($uid && ($buyer=Fresh_Affiliate_DB::get_affiliate_by_user($uid)) && $buyer->status==='active')return false;
        $partner_user = get_userdata((int) $affiliate->user_id);
        if (!$partner_user instanceof WP_User) return false;
        $partner_email = strtolower(sanitize_email((string) $partner_user->user_email));
        if ($uid === (int) $affiliate->user_id || ($partner_email && in_array($partner_email, $emails, true))) {
            return false; // No self-discount.
        }
        $bindings = [];
        if ($uid) $bindings[] = Fresh_Affiliate_Lifetime::peek($uid,$user ? $user->user_email : $email);
        foreach ($emails as $addr) $bindings[] = Fresh_Affiliate_Lifetime::peek(0, $addr);
        $same_network = false;
        foreach ($bindings as $binding) {
            if (!$binding) continue;
            if ((int) $binding->affiliate_id !== (int) $affiliate->id) return false;
            // An expired lifetime record is not an active network membership.
            if (!Fresh_Affiliate_Lifetime::is_active_binding($binding, $exclude_order_id)) return false;
            $same_network = true;
        }
        if ($same_network) return true;

        // A different tracked first-touch referral must not be stolen by entering a discount code.
        $tracker = Fresh_Affiliate_Plugin::instance()->tracker;
        $tracked = $tracker ? $tracker->get_current_affiliate() : false;
        if ($tracked && (int) $tracked->id !== (int) $affiliate->id) return false;

        if (!$uid && !$emails) return $exclude_order_id === 0; // Provisional cart only.
        return !self::paid_before($uid, $emails, $exclude_order_id);
    }

    public static function validate_coupon($valid, $coupon, $discounts = null) {
        if (!$valid || !self::is_network_coupon($coupon)) return $valid;
        $affiliate = self::coupon_partner($coupon);
        $uid = get_current_user_id();
        $email = '';
        if (function_exists('WC') && WC()->customer) $email = (string) WC()->customer->get_billing_email();
        if (isset($_POST['billing_email']) && is_scalar($_POST['billing_email'])) {
            $email = sanitize_email(wp_unslash($_POST['billing_email']));
        }
        return self::eligible($affiliate, $uid, $email);
    }

    public static function coupon_error($message, $code, $coupon) {
        if (self::is_network_coupon($coupon) && (int) $code === WC_Coupon::E_WC_COUPON_INVALID_FILTERED) {
            return 'Tento kupón je určen pouze pro nové zákazníky nebo členy přidělené partnerské sítě.';
        }
        return $message;
    }

    public static function classic_checkout_validation($data, $errors) {
        if (!WC()->cart) return;
        $email = sanitize_email((string) ($data['billing_email'] ?? ''));
        foreach (WC()->cart->get_applied_coupons() as $code) {
            $coupon = new WC_Coupon($code);
            if (!self::is_network_coupon($coupon)) continue;
            if (!$email || !self::eligible(self::coupon_partner($coupon), get_current_user_id(), $email)) {
                $errors->add('fa_network_coupon', 'Síťový kupón neplatí pro tohoto zákazníka nebo jinou partnerskou síť.');
            }
        }
    }

    public static function block_checkout_validation($order, $errors = null) {
        if (!$order instanceof WC_Order || !$errors instanceof WP_Error) return;
        foreach ($order->get_coupon_codes() as $code) {
            $coupon = new WC_Coupon($code);
            if (!self::is_network_coupon($coupon)) continue;
            $email = (string) $order->get_billing_email();
            if (!$email || !self::eligible(self::coupon_partner($coupon), (int) $order->get_customer_id(), $email, (int) $order->get_id())) {
                $errors->add('fa_network_coupon', 'Síťový kupón neplatí pro tohoto zákazníka nebo jinou partnerskou síť.');
            }
        }
    }

    /** Return coupon partner for attribution on first checkout, no competitor reassignment. */
    public static function order_affiliate(WC_Order $order) {
        $chosen = false;
        foreach ($order->get_coupon_codes() as $code) {
            $coupon = new WC_Coupon($code);
            if (!self::is_network_coupon($coupon)) continue;
            $partner = self::coupon_partner($coupon);
            if (!$partner || ($chosen && (int) $chosen->id !== (int) $partner->id)) return false;
            $chosen = $partner;
        }
        return $chosen && self::eligible($chosen, (int) $order->get_customer_id(), (string) $order->get_billing_email(), (int) $order->get_id())
            ? $chosen : false;
    }
}
