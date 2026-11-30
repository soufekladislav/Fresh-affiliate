<?php
defined( 'ABSPATH' ) || exit;

final class Fresh_Affiliate_Admin {
	private $capability = 'manage_woocommerce';

	public function __construct() {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'admin_post_fresh_affiliate_save_settings', array( $this, 'save_settings' ) );
		add_action( 'admin_post_fresh_affiliate_save_lifetime_rules', array( $this, 'save_lifetime_rules' ) );
		add_action( 'admin_post_fresh_affiliate_manual_transfer', array( $this, 'manual_transfer' ) );
		add_action( 'admin_post_fresh_affiliate_bulk_transfer', array( $this, 'bulk_transfer' ) );
		add_action( 'admin_post_fresh_affiliate_update_partner', array( $this, 'update_partner' ) );
		add_action( 'admin_post_fresh_affiliate_activate_partner', array( $this, 'activate_partner' ) );
		add_action( 'admin_post_fresh_affiliate_bulk_referrals', array( $this, 'bulk_referrals' ) );
		add_action( 'admin_post_fresh_affiliate_run_lifetime_migration', array( $this, 'run_lifetime_migration' ) );
		add_action( 'admin_post_fresh_affiliate_assign_customer', array( $this, 'assign_customer' ) );
		add_action( 'admin_post_fresh_affiliate_referral_action', array( $this, 'referral_action' ) );

		// WooCommerce category-level commission overrides. Blank = inherit, 0 = no commission.
		add_action( 'product_cat_add_form_fields', array( $this, 'category_commission_add_field' ) );
		add_action( 'product_cat_edit_form_fields', array( $this, 'category_commission_edit_field' ), 10, 2 );
		add_action( 'created_product_cat', array( $this, 'save_category_commission' ) );
		add_action( 'edited_product_cat', array( $this, 'save_category_commission' ) );
		add_filter( 'manage_edit-product_cat_columns', array( $this, 'category_commission_column' ) );
		add_filter( 'manage_product_cat_custom_column', array( $this, 'category_commission_column_value' ), 10, 3 );
	}

	public function menu() {
		add_menu_page( __( 'Fresh Affiliate', 'fresh-affiliate' ), __( 'Fresh Affiliate', 'fresh-affiliate' ), $this->capability, 'fresh-affiliate', array( $this, 'overview' ), 'dashicons-networking', 56 );
		add_submenu_page( 'fresh-affiliate', __( 'Přehled', 'fresh-affiliate' ), __( 'Přehled', 'fresh-affiliate' ), $this->capability, 'fresh-affiliate', array( $this, 'overview' ) );
		add_submenu_page( 'fresh-affiliate', __( 'Partneři', 'fresh-affiliate' ), __( 'Partneři', 'fresh-affiliate' ), $this->capability, 'fresh-affiliate-partners', array( $this, 'partners' ) );
		add_submenu_page( 'fresh-affiliate', __( 'Lifetime pravidla', 'fresh-affiliate' ), __( 'Lifetime pravidla', 'fresh-affiliate' ), $this->capability, 'fresh-affiliate-lifetime-rules', array( $this, 'lifetime_rules' ) );
		add_submenu_page( 'fresh-affiliate', __( 'Lifetime zákazníci', 'fresh-affiliate' ), __( 'Lifetime zákazníci', 'fresh-affiliate' ), $this->capability, 'fresh-affiliate-customers', array( $this, 'customers' ) );
		add_submenu_page( 'fresh-affiliate', __( 'Provize', 'fresh-affiliate' ), __( 'Provize', 'fresh-affiliate' ), $this->capability, 'fresh-affiliate-referrals', array( $this, 'referrals' ) );
		add_submenu_page( 'fresh-affiliate', __( 'Žádosti o výplatu', 'fresh-affiliate' ), __( 'Žádosti o výplatu', 'fresh-affiliate' ), $this->capability, 'fresh-affiliate-payouts', array( $this, 'payouts' ) );
		add_submenu_page( 'fresh-affiliate', __( 'Návštěvy', 'fresh-affiliate' ), __( 'Návštěvy', 'fresh-affiliate' ), $this->capability, 'fresh-affiliate-visits', array( $this, 'visits' ) );
		add_submenu_page( 'fresh-affiliate', __( 'Kampaně', 'fresh-affiliate' ), __( 'Kampaně', 'fresh-affiliate' ), $this->capability, 'fresh-affiliate-campaigns', array( $this, 'campaigns' ) );
		add_submenu_page( 'fresh-affiliate', __( 'Nastavení', 'fresh-affiliate' ), __( 'Nastavení', 'fresh-affiliate' ), $this->capability, 'fresh-affiliate-settings', array( $this, 'settings' ) );
	}

	public function assets( $hook ) {
		if ( false === strpos( $hook, 'fresh-affiliate' ) ) {
			return;
		}
		wp_enqueue_style( 'fresh-affiliate-admin', FRESH_AFFILIATE_URL . 'assets/css/admin.css', array(), FRESH_AFFILIATE_VERSION );
		wp_enqueue_style( 'fresh-affiliate-admin-payouts', FRESH_AFFILIATE_URL . 'assets/css/admin-payouts.css', array( 'fresh-affiliate-admin' ), FRESH_AFFILIATE_VERSION );
		if ( false !== strpos( $hook, 'fresh-affiliate-campaigns' ) ) {
			wp_enqueue_media();
			wp_enqueue_script( 'fresh-affiliate-admin-campaigns', FRESH_AFFILIATE_URL . 'assets/js/admin-campaigns.js', array( 'jquery' ), FRESH_AFFILIATE_VERSION, true );
		}
	}


	public function category_commission_add_field() {
		if ( ! current_user_can( $this->capability ) ) {
			return;
		}
		wp_nonce_field( 'fresh_affiliate_category_commission', 'fresh_affiliate_category_commission_nonce' );
		echo '<div class="form-field term-fresh-affiliate-rate-wrap">';
		echo '<label for="fresh_affiliate_commission_rate">' . esc_html__( 'Affiliate provize (%)', 'fresh-affiliate' ) . '</label>';
		echo '<input type="number" min="0" max="100" step="0.01" name="fresh_affiliate_commission_rate" id="fresh_affiliate_commission_rate" value="">';
		echo '<p>' . esc_html__( 'Nechte prázdné pro výchozí sazbu. Hodnota 0 % provizi pro tuto kategorii vypne. Nastavení se dědí i do podkategorií, pokud nemají vlastní sazbu.', 'fresh-affiliate' ) . '</p>';
		echo '</div>';
	}

	public function category_commission_edit_field( $term, $taxonomy ) {
		if ( ! current_user_can( $this->capability ) || 'product_cat' !== $taxonomy ) {
			return;
		}
		$value = get_term_meta( $term->term_id, '_fresh_affiliate_commission_rate', true );
		wp_nonce_field( 'fresh_affiliate_category_commission', 'fresh_affiliate_category_commission_nonce' );
		echo '<tr class="form-field term-fresh-affiliate-rate-wrap"><th scope="row"><label for="fresh_affiliate_commission_rate">' . esc_html__( 'Affiliate provize (%)', 'fresh-affiliate' ) . '</label></th><td>';
		echo '<input type="number" min="0" max="100" step="0.01" name="fresh_affiliate_commission_rate" id="fresh_affiliate_commission_rate" value="' . esc_attr( $value ) . '">';
		echo '<p class="description">' . esc_html__( 'Nechte prázdné pro zděděnou/výchozí sazbu. Hodnota 0 % provizi pro tuto kategorii vypne. Podkategorie sazbu dědí, pokud nemají vlastní.', 'fresh-affiliate' ) . '</p>';
		echo '</td></tr>';
	}

	public function save_category_commission( $term_id ) {
		if ( ! current_user_can( $this->capability ) ) {
			return;
		}
		if ( ! isset( $_POST['fresh_affiliate_category_commission_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['fresh_affiliate_category_commission_nonce'] ) ), 'fresh_affiliate_category_commission' ) ) {
			return;
		}
		if ( ! isset( $_POST['fresh_affiliate_commission_rate'] ) ) {
			return;
		}
		$raw = trim( sanitize_text_field( wp_unslash( $_POST['fresh_affiliate_commission_rate'] ) ) );
		if ( '' === $raw ) {
			delete_term_meta( $term_id, '_fresh_affiliate_commission_rate' );
			return;
		}
		$rate = min( 100, max( 0, (float) str_replace( ',', '.', $raw ) ) );
		update_term_meta( $term_id, '_fresh_affiliate_commission_rate', (string) $rate );
	}

	public function category_commission_column( $columns ) {
		$columns['fresh_affiliate_commission'] = __( 'Affiliate provize', 'fresh-affiliate' );
		return $columns;
	}

	public function category_commission_column_value( $content, $column_name, $term_id ) {
		if ( 'fresh_affiliate_commission' !== $column_name ) {
			return $content;
		}
		$value = get_term_meta( $term_id, '_fresh_affiliate_commission_rate', true );
		if ( '' === $value ) {
			return '<span aria-hidden="true">—</span><span class="screen-reader-text">' . esc_html__( 'Zděděná nebo výchozí sazba', 'fresh-affiliate' ) . '</span>';
		}
		return esc_html( rtrim( rtrim( number_format( (float) $value, 2, '.', '' ), '0' ), '.' ) . ' %' );
	}

	private function guard() {
		if ( ! current_user_can( $this->capability ) ) {
			wp_die( esc_html__( 'K této stránce nemáte oprávnění.', 'fresh-affiliate' ) );
		}
	}

	private function header( $title, $description = '' ) {
		global $wpdb;
		$this->guard();
		echo '<div class="wrap fresh-affiliate-admin"><div class="fa-admin-head"><div><span>Fresh Crackers</span><h1>' . esc_html( $title ) . '</h1>';
		if ( $description ) {
			echo '<p>' . esc_html( $description ) . '</p>';
		}
		echo '</div><span class="fa-version">v' . esc_html( FRESH_AFFILIATE_VERSION ) . '</span></div>';
		if ( isset( $_GET['updated'] ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Změny byly uloženy.', 'fresh-affiliate' ) . '</p></div>';
		}
		if ( isset( $_GET['campaign_error'] ) ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Kampaň nebyla uložena. Zkontrolujte název a cílovou adresu v rámci tohoto e-shopu.', 'fresh-affiliate' ) . '</p></div>';
		}
		if ( ! get_option( 'fresh_affiliate_lifetime_migrated_050' ) ) {
			$url = wp_nonce_url( admin_url( 'admin-post.php?action=fresh_affiliate_run_lifetime_migration' ), 'fresh_affiliate_run_lifetime_migration' );
			echo '<div class="notice notice-warning"><p><strong>' . esc_html__( 'Fresh Affiliate 0.5: čeká převod lifetime vazeb z 0.4.x.', 'fresh-affiliate' ) . '</strong> ' . esc_html__( 'Převod pouze doplní novou tabulku zákazník → partner. Žádného partnera ani objednávku nemaže.', 'fresh-affiliate' ) . ' <a class="button button-secondary" href="' . esc_url( $url ) . '">' . esc_html__( 'Spustit bezpečný převod', 'fresh-affiliate' ) . '</a></p></div>';
		}
		if ( isset( $_GET['fa_migration'] ) && 'done' === sanitize_key( wp_unslash( $_GET['fa_migration'] ) ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Lifetime vazby byly převedeny. Původní záznamy zůstaly zachované.', 'fresh-affiliate' ) . '</p></div>';
		}
		$merchant_requests = absint( $wpdb->get_var( "SELECT COUNT(*) FROM " . Fresh_Affiliate_DB::table( 'affiliates' ) . " WHERE is_partner = 1 AND merchant_status = 'pending'" ) );
		if ( $merchant_requests ) {
			echo '<div class="notice notice-warning"><p>' . wp_kses_post( sprintf( _n( 'Čeká jedna žádost o status obchodníka.', 'Čekají %d žádosti o status obchodníka.', $merchant_requests, 'fresh-affiliate' ), $merchant_requests ) ) . ' <a href="' . esc_url( admin_url( 'admin.php?page=fresh-affiliate-partners' ) ) . '">' . esc_html__( 'Otevřít partnery', 'fresh-affiliate' ) . '</a></p></div>';
		}
	}

	private function footer() {
		echo '</div>';
	}

	public function run_lifetime_migration() {
		$this->guard();
		check_admin_referer( 'fresh_affiliate_run_lifetime_migration' );
		Fresh_Affiliate_DB::create_tables();
		Fresh_Affiliate_Lifetime::migrate_legacy_customer_links();
		wp_safe_redirect( add_query_arg( 'fa_migration', 'done', admin_url( 'admin.php?page=fresh-affiliate' ) ) );
		exit;
	}

	public function overview() {
		global $wpdb;
		$this->header( __( 'Přehled referenčního programu', 'fresh-affiliate' ), __( 'Rychlý pohled na partnery, návštěvy a provize.', 'fresh-affiliate' ) );
		$a = Fresh_Affiliate_DB::table( 'affiliates' );
		$l = Fresh_Affiliate_DB::table( 'lifetime_customers' );
		$v = Fresh_Affiliate_DB::table( 'visits' );
		$r = Fresh_Affiliate_DB::table( 'referrals' );
		$w = Fresh_Affiliate_DB::table( 'wallet_transactions' );
		$approved = (float) $wpdb->get_var( "SELECT COALESCE(SUM(amount),0) FROM {$r} WHERE status = 'approved'" );
		$debited = (float) $wpdb->get_var( "SELECT COALESCE(SUM(amount),0) FROM {$w} WHERE status IN ('reserved','completed')" );
		$cards = array(
			array( __( 'Aktivní partneři', 'fresh-affiliate' ), $wpdb->get_var( "SELECT COUNT(*) FROM {$a} WHERE is_partner = 1 AND status = 'active'" ) ),
			array( __( 'Lifetime zákazníci', 'fresh-affiliate' ), $wpdb->get_var( "SELECT COUNT(*) FROM {$l}" ) ),
			array( __( 'Návštěvy celkem', 'fresh-affiliate' ), $wpdb->get_var( "SELECT COUNT(*) FROM {$v}" ) ),
			array( __( 'Dostupné provize', 'fresh-affiliate' ), wc_price( max( 0, $approved - $debited ) ) ),
			array( __( 'Použité a rezervované', 'fresh-affiliate' ), wc_price( $debited ) ),
		);
		array_splice( $cards, 1, 0, array( array( __( 'Aktivní obchodníci', 'fresh-affiliate' ), $wpdb->get_var( "SELECT COUNT(*) FROM {$a} WHERE is_partner = 1 AND merchant_status = 'active'" ) ) ) );
		echo '<div class="fa-admin-cards">';
		foreach ( $cards as $card ) {
			echo '<div><span>' . esc_html( $card[0] ) . '</span><strong>' . wp_kses_post( $card[1] ) . '</strong></div>';
		}
		echo '</div>';
		$recent = $wpdb->get_results( "SELECT * FROM {$r} ORDER BY created_at DESC LIMIT 10" );
		echo '<div class="fa-panel"><h2>' . esc_html__( 'Poslední provize', 'fresh-affiliate' ) . '</h2>';
		$this->referral_table( $recent, false );
		echo '</div>';
		$this->footer();
	}

	public function partners() {
		global $wpdb;
		$this->header( __( 'Partneři', 'fresh-affiliate' ), __( 'Uživatelé, kteří se skutečně zapojili do partnerského programu.', 'fresh-affiliate' ) );
		if ( isset( $_GET['demoted'] ) ) { echo '<div class="notice notice-success inline"><p>' . esc_html__( 'Záznam byl převeden na běžného zákazníka. Uživatel ani objednávky nebyly smazány.', 'fresh-affiliate' ) . '</p></div>'; }
		if ( isset( $_GET['demote_error'] ) ) { echo '<div class="notice notice-error inline"><p>' . esc_html__( 'Záznam má partnerskou aktivitu a z bezpečnostních důvodů jej nelze automaticky převést.', 'fresh-affiliate' ) . '</p></div>'; }
        if (isset($_GET['activation_ok'])) echo '<div class="notice notice-success inline"><p>Partnerský program byl aktivován pro vybraného uživatele.</p></div>';
        if (isset($_GET['activation_error'])) echo '<div class="notice notice-error inline"><p>Aktivace se nezdařila. Zkontrolujte ID nebo e-mail existujícího uživatele.</p></div>';
        echo '<div class="fa-panel"><h2>Aktivovat partnera z administrace</h2>';
        echo '<p>Aktivace existujícího uživatele WordPressu nebo zákazníka WooCommerce. Uživatelský účet se neduplikuje.</p>';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="fresh_affiliate_activate_partner">';
        wp_nonce_field('fresh_affiliate_activate_partner');
        echo '<label>ID nebo e-mail uživatele <input type="text" name="user_identifier" required class="regular-text" placeholder="např. zakaznik@domena.cz"></label> ';
        echo '<label>Pevná sazba partnera (%) <input type="number" name="rate" min="0" max="100" step="0.01" placeholder="Dědit" title="0 % znamená bez provize; prázdné pole dědí pravidla sortimentu"></label> ';
        echo '<button type="submit" class="button button-primary">Aktivovat referenční program</button></form></div>';
		$table = Fresh_Affiliate_DB::table( 'affiliates' );
		$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		$sql = "SELECT a.* FROM {$table} a LEFT JOIN {$wpdb->users} u ON u.ID = a.user_id WHERE a.is_partner = 1";
		if ( $search ) {
			$like = '%' . $wpdb->esc_like( $search ) . '%';
			$sql .= $wpdb->prepare( ' AND (a.code LIKE %s OR u.user_login LIKE %s OR u.user_email LIKE %s OR u.display_name LIKE %s)', $like, $like, $like, $like );
		}
		$sql .= ' ORDER BY a.created_at DESC LIMIT 200';
		$partners = $wpdb->get_results( $sql );
		echo '<form method="get" class="fa-toolbar"><input type="hidden" name="page" value="fresh-affiliate-partners"><input type="search" name="s" value="' . esc_attr( $search ) . '" placeholder="' . esc_attr__( 'Jméno, e-mail nebo kód', 'fresh-affiliate' ) . '"><button class="button">' . esc_html__( 'Hledat', 'fresh-affiliate' ) . '</button></form>';
		echo '<div class="fa-panel fa-table-scroll"><table class="widefat striped"><thead><tr><th>ID</th><th>' . esc_html__( 'Uživatel', 'fresh-affiliate' ) . '</th><th>' . esc_html__( 'Kód', 'fresh-affiliate' ) . '</th><th>' . esc_html__( 'Lifetime partner', 'fresh-affiliate' ) . '</th><th>' . esc_html__( 'Stav, sazba a obchodník', 'fresh-affiliate' ) . '</th><th>' . esc_html__( 'Registrace', 'fresh-affiliate' ) . '</th></tr></thead><tbody>';
		if ( ! $partners ) {
			echo '<tr><td colspan="7">' . esc_html__( 'Nebyli nalezeni žádní partneři.', 'fresh-affiliate' ) . '</td></tr>';
		}
		foreach ( $partners as $partner ) {
			$user = get_userdata( $partner->user_id );
			$parent = $partner->parent_id ? Fresh_Affiliate_DB::get_affiliate( $partner->parent_id ) : false;
			$parent_user = $parent ? get_userdata( $parent->user_id ) : false;
			echo '<tr><td>#' . esc_html( $partner->id ) . '</td><td><strong>' . esc_html( $user ? $user->display_name : __( 'Smazaný uživatel', 'fresh-affiliate' ) ) . '</strong><br><small>' . esc_html( $user ? $user->user_email : '' ) . '</small></td><td><code>' . esc_html( $partner->code ) . '</code></td><td>' . esc_html( $parent_user ? $parent_user->display_name : '—' ) . '</td><td>';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="fa-inline-form"><input type="hidden" name="action" value="fresh_affiliate_update_partner"><input type="hidden" name="partner_id" value="' . esc_attr( $partner->id ) . '">';
			wp_nonce_field( 'fresh_affiliate_update_partner_' . $partner->id );
			echo '<select name="status"><option value="active" ' . selected( $partner->status, 'active', false ) . '>' . esc_html__( 'Aktivní', 'fresh-affiliate' ) . '</option><option value="pending" ' . selected( $partner->status, 'pending', false ) . '>' . esc_html__( 'Čeká', 'fresh-affiliate' ) . '</option><option value="rejected" ' . selected( $partner->status, 'rejected', false ) . '>' . esc_html__( 'Zamítnutý', 'fresh-affiliate' ) . '</option></select>';
			echo '<input type="number" name="rate" min="0" max="100" step="0.01" value="' . esc_attr( null === $partner->commission_rate ? '' : $partner->commission_rate ) . '" placeholder="' . esc_attr__( 'Výchozí', 'fresh-affiliate' ) . '" title="' . esc_attr__( 'Pevná provize partnera v % (přebíjí sazby kategorií, 0 % = nulová provize)', 'fresh-affiliate' ) . '">';
			echo '<select name="merchant_status" title="' . esc_attr__( 'Status obchodníka – tento stav je nezávislý na zobrazení portálu Obchodník a používá jej také Fresh Sales.', 'fresh-affiliate' ) . '"><option value="none" ' . selected( $partner->merchant_status ?? 'none', 'none', false ) . '>' . esc_html__( 'Není obchodník', 'fresh-affiliate' ) . '</option><option value="pending" ' . selected( $partner->merchant_status ?? 'none', 'pending', false ) . '>' . esc_html__( 'Žádost čeká', 'fresh-affiliate' ) . '</option><option value="active" ' . selected( $partner->merchant_status ?? 'none', 'active', false ) . '>' . esc_html__( 'Aktivní obchodník', 'fresh-affiliate' ) . '</option><option value="rejected" ' . selected( $partner->merchant_status ?? 'none', 'rejected', false ) . '>' . esc_html__( 'Žádost zamítnuta', 'fresh-affiliate' ) . '</option></select>';
			if ( Fresh_Affiliate_DB::can_demote_partner( $partner->id ) ) {
				echo ' <label title="' . esc_attr__( 'Použijte jen u starého zákaznického záznamu z verze 0.4.x, který se nikdy reálně nezapojil do partnerského programu.', 'fresh-affiliate' ) . '"><input type="checkbox" name="demote_partner" value="1"> ' . esc_html__( 'Převést na zákazníka', 'fresh-affiliate' ) . '</label>';
			}
			echo ' <button class="button button-small">' . esc_html__( 'Uložit', 'fresh-affiliate' ) . '</button></form>';
			echo '</td><td>' . esc_html( get_date_from_gmt( $partner->created_at, get_option( 'date_format' ) ) ) . '</td></tr>';
		}
		echo '</tbody></table></div>';
		$this->footer();
	}

	public function referrals() {
		global $wpdb;
		$this->header( __( 'Provize', 'fresh-affiliate' ), __( 'Schvalování provizí z objednávek. Výplaty jsou vedené samostatně v Žádostech o výplatu.', 'fresh-affiliate' ) );
		$table = Fresh_Affiliate_DB::table( 'referrals' );
		$status = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '';
		$affiliate_id = isset( $_GET['affiliate_id'] ) ? absint( wp_unslash( $_GET['affiliate_id'] ) ) : 0;
		$where = array( '1=1' );
		$args = array();
		if ( 'approved' === $status ) {
			$where[] = "status IN ('approved','paid')";
		} elseif ( 'pending' === $status ) {
			// 'unpaid' je legacy stav z 0.4/0.5.1. V 0.5.3 jej považujeme za dosud neschválenou provizi.
			$where[] = "status IN ('pending','unpaid')";
		} elseif ( 'rejected' === $status ) {
			$where[] = 'status = %s';
			$args[] = $status;
		}
		if ( $affiliate_id ) {
			$where[] = 'affiliate_id = %d';
			$args[] = $affiliate_id;
		}
		$sql = "SELECT * FROM {$table} WHERE " . implode( ' AND ', $where ) . ' ORDER BY created_at DESC LIMIT 300';
		$rows = $args ? $wpdb->get_results( $wpdb->prepare( $sql, $args ) ) : $wpdb->get_results( $sql );
		$partners = $wpdb->get_results( 'SELECT id, user_id, code FROM ' . Fresh_Affiliate_DB::table( 'affiliates' ) . " WHERE is_partner = 1 AND status = 'active' ORDER BY id DESC LIMIT 500" );
		echo '<form method="get" class="fa-toolbar"><input type="hidden" name="page" value="fresh-affiliate-referrals"><select name="status"><option value="">' . esc_html__( 'Všechny stavy', 'fresh-affiliate' ) . '</option>';
		foreach ( array( 'pending' => 'Neschválené', 'approved' => 'Schválené', 'rejected' => 'Zamítnuté' ) as $value => $label ) {
			echo '<option value="' . esc_attr( $value ) . '" ' . selected( $status, $value, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select><select name="affiliate_id"><option value="0">' . esc_html__( 'Všichni partneři', 'fresh-affiliate' ) . '</option>';
		foreach ( $partners as $partner ) {
			$user = get_userdata( $partner->user_id );
			echo '<option value="' . esc_attr( $partner->id ) . '" ' . selected( $affiliate_id, $partner->id, false ) . '>' . esc_html( $user ? $user->display_name : $partner->code ) . '</option>';
		}
		echo '</select><button class="button">' . esc_html__( 'Filtrovat', 'fresh-affiliate' ) . '</button></form>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="fresh_affiliate_bulk_referrals">';
		wp_nonce_field( 'fresh_affiliate_bulk_referrals' );
		echo '<div class="fa-toolbar"><select name="new_status" required><option value="">' . esc_html__( 'Hromadná akce', 'fresh-affiliate' ) . '</option><option value="approved">' . esc_html__( 'Schválit provizi', 'fresh-affiliate' ) . '</option><option value="rejected">' . esc_html__( 'Zamítnout provizi', 'fresh-affiliate' ) . '</option></select><button class="button action">' . esc_html__( 'Použít', 'fresh-affiliate' ) . '</button></div>';
		$this->referral_table( $rows, true );
		echo '</form>';
		$this->footer();
	}

	private function referral_table( $rows, $checkboxes ) {
		echo '<div class="fa-panel fa-table-scroll"><table class="widefat striped"><thead><tr>';
		if ( $checkboxes ) {
			echo '<td class="check-column"><input type="checkbox" onclick="document.querySelectorAll(\'.fa-referral-check\').forEach(function(c){c.checked=event.target.checked;})"></td>';
		}
		echo '<th>ID</th><th>' . esc_html__( 'Partner', 'fresh-affiliate' ) . '</th><th>' . esc_html__( 'Objednávka', 'fresh-affiliate' ) . '</th><th>' . esc_html__( 'Provize', 'fresh-affiliate' ) . '</th><th>' . esc_html__( 'Zdroj', 'fresh-affiliate' ) . '</th><th>' . esc_html__( 'Stav', 'fresh-affiliate' ) . '</th><th>' . esc_html__( 'Datum', 'fresh-affiliate' ) . '</th><th>' . esc_html__( 'Akce', 'fresh-affiliate' ) . '</th></tr></thead><tbody>';
		if ( ! $rows ) {
			echo '<tr><td colspan="9">' . esc_html__( 'Žádné provize.', 'fresh-affiliate' ) . '</td></tr>';
		}
		foreach ( $rows as $row ) {
			$affiliate = Fresh_Affiliate_DB::get_affiliate( $row->affiliate_id );
			$user = $affiliate ? get_userdata( $affiliate->user_id ) : false;
			$order = wc_get_order( $row->order_id );
			echo '<tr>';
			if ( $checkboxes ) {
				echo '<th class="check-column"><input class="fa-referral-check" type="checkbox" name="referral_ids[]" value="' . esc_attr( $row->id ) . '"></th>';
			}
			echo '<td>#' . esc_html( $row->id ) . '</td><td>' . esc_html( $user ? $user->display_name : '#' . $row->affiliate_id ) . '</td><td>';
			if ( $order ) {
				echo '<a href="' . esc_url( $order->get_edit_order_url() ) . '">#' . esc_html( $row->order_id ) . '</a>';
			} else {
				echo '#' . esc_html( $row->order_id );
			}
			$type = isset( $row->commission_type ) ? $row->commission_type : Fresh_Affiliate_DB::settings()['commission_type'];
			$sources = array( 'lifetime' => __( 'Lifetime', 'fresh-affiliate' ), 'merchant' => __( 'Obchodník', 'fresh-affiliate' ), 'cookie' => __( 'Odkaz', 'fresh-affiliate' ), 'coupon' => __( 'Síťový kupón', 'fresh-affiliate' ), 'registration' => __( 'Registrace', 'fresh-affiliate' ), 'fresh-sales' => __( 'Fresh Sales', 'fresh-affiliate' ), 'legacy-0-4' => __( 'Migrace 0.4', 'fresh-affiliate' ), 'legacy-0.4' => __( 'Migrace 0.4', 'fresh-affiliate' ), 'import' => __( 'Import', 'fresh-affiliate' ) );
			$rate_label = rtrim( rtrim( $row->commission_rate, '0' ), '.' ) . ( 'percent' === $type ? ' %' : '' );
			if ( $order && 'yes' === $order->get_meta( '_fresh_affiliate_mixed_rates', true ) ) {
				$rate_label .= ' · ' . __( 'mix kategorií', 'fresh-affiliate' );
			}
			echo '</td><td><strong>' . wp_kses_post( wc_price( $row->amount, array( 'currency' => $row->currency ) ) ) . '</strong><br><small>' . esc_html( $rate_label ) . '</small></td><td>' . esc_html( $sources[ $row->source ] ?? ucfirst( $row->source ) ) . '</td><td><span class="fa-admin-status is-' . esc_attr( $row->status ) . '">' . esc_html( $this->referral_status_label( $row->status ) ) . '</span></td><td>' . esc_html( get_date_from_gmt( $row->created_at, get_option( 'date_format' ) ) ) . '</td><td>';
			if ( $checkboxes && in_array( (string) $row->status, array( 'pending', 'unpaid' ), true ) ) {
				$approve = wp_nonce_url( admin_url( 'admin-post.php?action=fresh_affiliate_referral_action&referral_id=' . absint( $row->id ) . '&decision=approve' ), 'fresh_affiliate_referral_action_' . absint( $row->id ) );
				$reject  = wp_nonce_url( admin_url( 'admin-post.php?action=fresh_affiliate_referral_action&referral_id=' . absint( $row->id ) . '&decision=reject' ), 'fresh_affiliate_referral_action_' . absint( $row->id ) );
				echo '<a class="button button-small button-primary" href="' . esc_url( $approve ) . '">' . esc_html__( 'Schválit', 'fresh-affiliate' ) . '</a> ';
				echo '<a class="button button-small" href="' . esc_url( $reject ) . '">' . esc_html__( 'Zamítnout', 'fresh-affiliate' ) . '</a>';
			} else {
				echo '—';
			}
			echo '</td></tr>';
		}
		echo '</tbody></table></div>';
	}

	public function visits() {
		global $wpdb;
		$this->header( __( 'Návštěvy', 'fresh-affiliate' ), __( 'Poslední zaznamenaná použití referenčních odkazů.', 'fresh-affiliate' ) );
		$table = Fresh_Affiliate_DB::table( 'visits' );
		$rows = $wpdb->get_results( "SELECT * FROM {$table} ORDER BY created_at DESC LIMIT 300" );
		echo '<div class="fa-panel fa-table-scroll"><table class="widefat striped"><thead><tr><th>ID</th><th>' . esc_html__( 'Partner', 'fresh-affiliate' ) . '</th><th>URL</th><th>' . esc_html__( 'Kampaň', 'fresh-affiliate' ) . '</th><th>' . esc_html__( 'Objednávka', 'fresh-affiliate' ) . '</th><th>' . esc_html__( 'Datum', 'fresh-affiliate' ) . '</th></tr></thead><tbody>';
		foreach ( $rows as $row ) {
			$affiliate = Fresh_Affiliate_DB::get_affiliate( $row->affiliate_id );
			$user = $affiliate ? get_userdata( $affiliate->user_id ) : false;
			echo '<tr><td>#' . esc_html( $row->id ) . '</td><td>' . esc_html( $user ? $user->display_name : '#' . $row->affiliate_id ) . '</td><td><a href="' . esc_url( $row->url ) . '" target="_blank" rel="noopener">' . esc_html( wp_html_excerpt( $row->url, 70, '…' ) ) . '</a></td><td>' . esc_html( $row->campaign ? $row->campaign : '—' ) . '</td><td>' . ( $row->order_id ? '#' . esc_html( $row->order_id ) : '—' ) . '</td><td>' . esc_html( get_date_from_gmt( $row->created_at, get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ) ) . '</td></tr>';
		}
		echo '</tbody></table></div>';
		$this->footer();
	}

	public function payouts() {
		global $wpdb;
		$this->header( __( 'Žádosti o výplatu', 'fresh-affiliate' ), __( 'Kontrola daňových dokladů a zpracování výplat.', 'fresh-affiliate' ) );
		$table = Fresh_Affiliate_DB::table( 'payout_requests' );
		$status = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '';
		$allowed = array( 'pending', 'approved', 'paid', 'rejected' );
		$rows = in_array( $status, $allowed, true ) ? $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE status = %s ORDER BY created_at DESC LIMIT 300", $status ) ) : $wpdb->get_results( "SELECT * FROM {$table} ORDER BY created_at DESC LIMIT 300" );
		echo '<form method="get" class="fa-toolbar"><input type="hidden" name="page" value="fresh-affiliate-payouts"><select name="status"><option value="">' . esc_html__( 'Všechny stavy', 'fresh-affiliate' ) . '</option>';
		foreach ( array( 'pending' => 'Čekající', 'approved' => 'Schválené', 'paid' => 'Vyplacené', 'rejected' => 'Zamítnuté' ) as $value => $label ) { echo '<option value="' . esc_attr( $value ) . '" ' . selected( $status, $value, false ) . '>' . esc_html( $label ) . '</option>'; }
		echo '</select><button class="button">' . esc_html__( 'Filtrovat', 'fresh-affiliate' ) . '</button></form><div class="fa-panel fa-table-scroll"><table class="widefat striped"><thead><tr><th>ID</th><th>' . esc_html__( 'Partner', 'fresh-affiliate' ) . '</th><th>' . esc_html__( 'Částka', 'fresh-affiliate' ) . '</th><th>' . esc_html__( 'Doklad', 'fresh-affiliate' ) . '</th><th>' . esc_html__( 'Stav', 'fresh-affiliate' ) . '</th><th>' . esc_html__( 'Akce', 'fresh-affiliate' ) . '</th></tr></thead><tbody>';
		if ( ! $rows ) { echo '<tr><td colspan="7">' . esc_html__( 'Žádné žádosti.', 'fresh-affiliate' ) . '</td></tr>'; }
		foreach ( $rows as $row ) {
			$affiliate = Fresh_Affiliate_DB::get_affiliate( $row->affiliate_id ); $user = $affiliate ? get_userdata( $affiliate->user_id ) : false;
			$download = wp_nonce_url( add_query_arg( array( 'action' => 'fresh_affiliate_download_invoice', 'payout_id' => $row->id ), admin_url( 'admin-post.php' ) ), 'fresh_affiliate_download_invoice_' . $row->id );
			echo '<tr><td>#' . esc_html( $row->id ) . '<br><small>' . esc_html( get_date_from_gmt( $row->created_at, get_option( 'date_format' ) ) ) . '</small></td><td><strong>' . esc_html( $user ? $user->display_name : '#' . $row->affiliate_id ) . '</strong><br><small>' . esc_html( $user ? $user->user_email : '' ) . '</small></td><td><strong>' . wp_kses_post( wc_price( $row->amount, array( 'currency' => $row->currency ) ) ) . '</strong></td><td><a class="button button-small" href="' . esc_url( $download ) . '">' . esc_html__( 'Stáhnout doklad', 'fresh-affiliate' ) . '</a><br><small>' . esc_html( $row->invoice_name ) . '</small></td><td><span class="fa-admin-status is-' . esc_attr( $row->status ) . '">' . esc_html( $this->payout_status_label( $row->status ) ) . '</span></td><td>';
			if ( ! in_array( $row->status, array( 'paid', 'rejected' ), true ) ) {
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="fa-payout-admin"><input type="hidden" name="action" value="fresh_affiliate_payout_action"><input type="hidden" name="payout_id" value="' . esc_attr( $row->id ) . '">'; wp_nonce_field( 'fresh_affiliate_payout_action_' . $row->id ); echo '<textarea name="admin_note" rows="2" placeholder="' . esc_attr__( 'Interní poznámka', 'fresh-affiliate' ) . '">' . esc_textarea( $row->admin_note ) . '</textarea><select name="new_status"><option value="approved">' . esc_html__( 'Schválit', 'fresh-affiliate' ) . '</option><option value="paid">' . esc_html__( 'Označit vyplacené', 'fresh-affiliate' ) . '</option><option value="rejected">' . esc_html__( 'Zamítnout', 'fresh-affiliate' ) . '</option></select><button class="button">' . esc_html__( 'Uložit', 'fresh-affiliate' ) . '</button></form>';
			} else { echo esc_html( $row->admin_note ?: '—' ); }
			echo '</td></tr>';
		}
		echo '</tbody></table></div>';
		$this->footer();
	}

	public function campaigns() {
		global $wpdb;
		$table = Fresh_Affiliate_DB::table( 'campaigns' );
		$visits = Fresh_Affiliate_DB::table( 'visits' );
		$referrals = Fresh_Affiliate_DB::table( 'referrals' );
		$edit_id = isset( $_GET['campaign_id'] ) ? absint( wp_unslash( $_GET['campaign_id'] ) ) : 0;
		$edit = $edit_id ? $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $edit_id ) ) : false;
		$this->header( __( 'Kampaně', 'fresh-affiliate' ), __( 'Připravte partnerům hotové nabídky pro sdílení a sledujte jejich výsledky.', 'fresh-affiliate' ) );
		echo '<div class="fa-campaign-admin-grid"><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="fa-panel fa-settings"><input type="hidden" name="action" value="fresh_affiliate_save_campaign"><input type="hidden" name="campaign_id" value="' . esc_attr( $edit ? $edit->id : 0 ) . '">';
		wp_nonce_field( 'fresh_affiliate_save_campaign_' . ( $edit ? $edit->id : 0 ) );
		echo '<h2>' . esc_html( $edit ? __( 'Upravit kampaň', 'fresh-affiliate' ) : __( 'Nová kampaň', 'fresh-affiliate' ) ) . '</h2><table class="form-table">';
		echo '<tr><th><label for="fa-campaign-name">' . esc_html__( 'Název', 'fresh-affiliate' ) . '</label></th><td><input id="fa-campaign-name" name="name" class="regular-text" required value="' . esc_attr( $edit ? $edit->name : '' ) . '"></td></tr>';
		echo '<tr><th><label for="fa-campaign-slug">' . esc_html__( 'Kód kampaně', 'fresh-affiliate' ) . '</label></th><td><input id="fa-campaign-slug" name="slug" class="regular-text" value="' . esc_attr( $edit ? $edit->slug : '' ) . '" placeholder="letni-akce"><p class="description">' . esc_html__( 'Je součástí měřeného odkazu. Po zveřejnění jej raději neměňte.', 'fresh-affiliate' ) . '</p></td></tr>';
		echo '<tr><th><label for="fa-campaign-target">' . esc_html__( 'Cílová URL', 'fresh-affiliate' ) . '</label></th><td><input type="url" id="fa-campaign-target" name="target_url" class="large-text" required value="' . esc_attr( $edit ? $edit->target_url : home_url( '/' ) ) . '"></td></tr>';
		echo '<tr><th><label for="fa-campaign-description">' . esc_html__( 'Popis', 'fresh-affiliate' ) . '</label></th><td><textarea id="fa-campaign-description" name="description" class="large-text" rows="4">' . esc_textarea( $edit ? $edit->description : '' ) . '</textarea></td></tr>';
		echo '<tr><th>' . esc_html__( 'Obrázek kampaně', 'fresh-affiliate' ) . '</th><td><input type="hidden" name="image_id" class="fa-campaign-image-id" value="' . esc_attr( $edit ? $edit->image_id : 0 ) . '"><div class="fa-campaign-image-preview">' . ( $edit && $edit->image_id ? wp_get_attachment_image( $edit->image_id, 'medium' ) : '' ) . '</div><button type="button" class="button fa-campaign-image-select">' . esc_html__( 'Vybrat obrázek', 'fresh-affiliate' ) . '</button> <button type="button" class="button fa-campaign-image-remove">' . esc_html__( 'Odebrat', 'fresh-affiliate' ) . '</button></td></tr>';
		echo '<tr><th><label for="fa-campaign-button">' . esc_html__( 'Text odkazu', 'fresh-affiliate' ) . '</label></th><td><input id="fa-campaign-button" name="button_text" class="regular-text" value="' . esc_attr( $edit ? $edit->button_text : __( 'Zjistit více', 'fresh-affiliate' ) ) . '"></td></tr>';
		echo '<tr><th>' . esc_html__( 'Platnost', 'fresh-affiliate' ) . '</th><td><input type="datetime-local" name="starts_at" value="' . esc_attr( $this->datetime_local( $edit ? $edit->starts_at : '' ) ) . '"> — <input type="datetime-local" name="ends_at" value="' . esc_attr( $this->datetime_local( $edit ? $edit->ends_at : '' ) ) . '"></td></tr>';
		echo '<tr><th><label for="fa-campaign-status">' . esc_html__( 'Stav', 'fresh-affiliate' ) . '</label></th><td><select id="fa-campaign-status" name="status"><option value="active" ' . selected( $edit ? $edit->status : 'active', 'active', false ) . '>' . esc_html__( 'Aktivní', 'fresh-affiliate' ) . '</option><option value="inactive" ' . selected( $edit ? $edit->status : 'active', 'inactive', false ) . '>' . esc_html__( 'Neaktivní', 'fresh-affiliate' ) . '</option></select></td></tr></table>';
		echo '<p class="submit"><button class="button button-primary">' . esc_html__( 'Uložit kampaň', 'fresh-affiliate' ) . '</button>'; if ( $edit ) { echo ' <a class="button" href="' . esc_url( admin_url( 'admin.php?page=fresh-affiliate-campaigns' ) ) . '">' . esc_html__( 'Zrušit úpravy', 'fresh-affiliate' ) . '</a>'; } echo '</p></form>';

		$rows = $wpdb->get_results( "SELECT c.*, (SELECT COUNT(*) FROM {$visits} v WHERE v.campaign = c.slug) AS visit_count, (SELECT COUNT(*) FROM {$referrals} r WHERE r.campaign = c.slug AND r.status IN ('pending','unpaid','approved','paid')) AS order_count, (SELECT COALESCE(SUM(r.amount),0) FROM {$referrals} r WHERE r.campaign = c.slug AND r.status IN ('approved','paid')) AS commission_total FROM {$table} c ORDER BY c.created_at DESC" );
		echo '<div class="fa-panel fa-table-scroll"><h2>' . esc_html__( 'Vytvořené kampaně', 'fresh-affiliate' ) . '</h2><table class="widefat striped"><thead><tr><th>' . esc_html__( 'Kampaň', 'fresh-affiliate' ) . '</th><th>' . esc_html__( 'Platnost', 'fresh-affiliate' ) . '</th><th>' . esc_html__( 'Návštěvy', 'fresh-affiliate' ) . '</th><th>' . esc_html__( 'Objednávky', 'fresh-affiliate' ) . '</th><th>' . esc_html__( 'Provize', 'fresh-affiliate' ) . '</th><th>' . esc_html__( 'Stav', 'fresh-affiliate' ) . '</th><th></th></tr></thead><tbody>';
		if ( ! $rows ) { echo '<tr><td colspan="7">' . esc_html__( 'Zatím nebyla vytvořena žádná kampaň.', 'fresh-affiliate' ) . '</td></tr>'; }
		foreach ( $rows as $row ) {
			$period = ( $row->starts_at ? get_date_from_gmt( $row->starts_at, get_option( 'date_format' ) ) : '—' ) . ' / ' . ( $row->ends_at ? get_date_from_gmt( $row->ends_at, get_option( 'date_format' ) ) : '—' );
			$now = current_time( 'timestamp', true );
			if ( 'inactive' === $row->status ) { $state_label = __( 'Neaktivní', 'fresh-affiliate' ); $state_class = 'rejected'; }
			elseif ( $row->starts_at && strtotime( $row->starts_at ) > $now ) { $state_label = __( 'Naplánovaná', 'fresh-affiliate' ); $state_class = 'pending'; }
			elseif ( $row->ends_at && strtotime( $row->ends_at ) < $now ) { $state_label = __( 'Ukončená', 'fresh-affiliate' ); $state_class = 'rejected'; }
			else { $state_label = __( 'Aktivní', 'fresh-affiliate' ); $state_class = 'paid'; }
			echo '<tr><td><strong>' . esc_html( $row->name ) . '</strong><br><code>' . esc_html( $row->slug ) . '</code></td><td>' . esc_html( $period ) . '</td><td>' . esc_html( $row->visit_count ) . '</td><td>' . esc_html( $row->order_count ) . '</td><td>' . wp_kses_post( wc_price( $row->commission_total ) ) . '</td><td><span class="fa-admin-status is-' . esc_attr( $state_class ) . '">' . esc_html( $state_label ) . '</span></td><td><a class="button button-small" href="' . esc_url( add_query_arg( array( 'page' => 'fresh-affiliate-campaigns', 'campaign_id' => $row->id ), admin_url( 'admin.php' ) ) ) . '">' . esc_html__( 'Upravit', 'fresh-affiliate' ) . '</a></td></tr>';
		}
		echo '</tbody></table></div></div>';
		$this->footer();
	}


	/** Dedicated lifetime policy screen. The general settings page is kept
	 * backward-compatible, but this page is the primary administration UI. */
	public function lifetime_rules() {
		$this->header( __( 'Lifetime pravidla', 'fresh-affiliate' ), __( 'Nastavte, jak dlouho a za jakých podmínek si partner udrží zákazníka.', 'fresh-affiliate' ) );
		$s = Fresh_Affiliate_DB::settings();
		echo '<div class="fa-panel"><p><strong>' . esc_html__( 'Co se počítá:', 'fresh-affiliate' ) . '</strong> ' . esc_html__( 'Zaplacené objednávky konkrétního zákazníka za poslední nastavený počet dní. Obrat se počítá po odečtení refundací. Nejde o celkový obrat partnera.', 'fresh-affiliate' ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="fresh_affiliate_save_lifetime_rules">';
		wp_nonce_field( 'fresh_affiliate_save_lifetime_rules' );
		echo '<table class="form-table">';
		$this->checkbox_row( 'lifetime_qualification', __( 'Omezit lifetime podle aktivity', 'fresh-affiliate' ), $s['lifetime_qualification'], __( 'Po instalaci zůstává vypnuto. Zapnutím se spustí kvalifikační období; existující přiřazení se nepřepíší.', 'fresh-affiliate' ) );
		$this->number_row( 'lifetime_window_days', __( 'Počet dní', 'fresh-affiliate' ), $s['lifetime_window_days'], '1', __( 'Například 365 dní. Nová vazba má celé úvodní období na splnění podmínek.', 'fresh-affiliate' ) );
		$this->number_row( 'lifetime_min_orders', __( 'Minimální počet zaplacených objednávek', 'fresh-affiliate' ), $s['lifetime_min_orders'], '1' );
		$this->number_row( 'lifetime_min_turnover', __( 'Minimální utracená částka', 'fresh-affiliate' ), $s['lifetime_min_turnover'], '0.01', __( 'V měně aktuálního e-shopu, po odečtení vratek.', 'fresh-affiliate' ) );
		echo '<tr><th><label for="fa_lifetime_rule">' . esc_html__( 'Jak podmínky kombinovat', 'fresh-affiliate' ) . '</label></th><td><select name="lifetime_rule" id="fa_lifetime_rule">';
		foreach ( array( 'orders' => 'Jen počet objednávek', 'turnover' => 'Jen utracená částka', 'both' => 'Počet objednávek A částka', 'either' => 'Počet objednávek NEBO částka' ) as $code => $label ) {
			echo '<option value="' . esc_attr( $code ) . '" ' . selected( $s['lifetime_rule'], $code, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></td></tr></table>';
		echo '<p class="description">' . esc_html__( 'Příklad: 365 dní + alespoň 1 objednávka a 3 000 Kč. Při nesplnění zákazník ztratí aktivní lifetime přiřazení; automatický převod na jiného partnera vyžaduje novou zaplacenou referenční objednávku. Administrátor může převést ručně.', 'fresh-affiliate' ) . '</p>';
		echo '<p class="submit"><button class="button button-primary button-large">' . esc_html__( 'Uložit lifetime pravidla', 'fresh-affiliate' ) . '</button> <a class="button" href="' . esc_url( admin_url( 'admin.php?page=fresh-affiliate-customers' ) ) . '">' . esc_html__( 'Spravovat lifetime zákazníky', 'fresh-affiliate' ) . '</a></p></form></div>';
		$this->footer();
	}

	public function save_lifetime_rules() {
		$this->guard();
		check_admin_referer( 'fresh_affiliate_save_lifetime_rules' );
		$settings = Fresh_Affiliate_DB::settings();
		$previous = $settings['lifetime_qualification'];
		$rule = sanitize_key( wp_unslash( $_POST['lifetime_rule'] ?? '' ) );
		$settings['lifetime_qualification'] = isset( $_POST['lifetime_qualification'] ) ? 'yes' : 'no';
		$settings['lifetime_rule'] = in_array( $rule, array( 'orders', 'turnover', 'both', 'either' ), true ) ? $rule : 'orders';
		$settings['lifetime_min_orders'] = min( 9999, max( 1, absint( wp_unslash( $_POST['lifetime_min_orders'] ?? 1 ) ) ) );
		$settings['lifetime_min_turnover'] = max( 0, (float) wc_format_decimal( wp_unslash( $_POST['lifetime_min_turnover'] ?? 1000 ) ) );
		$settings['lifetime_window_days'] = min( 3650, max( 1, absint( wp_unslash( $_POST['lifetime_window_days'] ?? 365 ) ) ) );
		if ( 'yes' === $settings['lifetime_qualification'] && 'yes' !== $previous ) {
			update_option( 'fresh_affiliate_lifetime_policy_started_gmt', current_time( 'mysql', true ), false );
		}
		update_option( 'fresh_affiliate_settings', $settings );
		wp_safe_redirect( add_query_arg( 'updated', '1', admin_url( 'admin.php?page=fresh-affiliate-lifetime-rules' ) ) );
		exit;
	}

	public function customers() {
		global $wpdb;
		$this->header( __( 'Lifetime zákazníci', 'fresh-affiliate' ), __( 'Aktivní lifetime vazba je chráněna; po expiraci může novou vazbu založit další zaplacená referenční objednávka.', 'fresh-affiliate' ) );
		$table = Fresh_Affiliate_DB::table( 'lifetime_customers' );
		$affiliates = Fresh_Affiliate_DB::table( 'affiliates' );
		$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		$sql = "SELECT l.*, a.user_id AS affiliate_user_id, a.code AS affiliate_code FROM {$table} l LEFT JOIN {$affiliates} a ON a.id = l.affiliate_id";
		if ( $search ) {
			$like = '%' . $wpdb->esc_like( $search ) . '%';
			$sql .= $wpdb->prepare( ' WHERE l.customer_email LIKE %s OR a.code LIKE %s', $like, $like );
		}
		$sql .= ' ORDER BY l.created_at DESC LIMIT 300';
		$rows = $wpdb->get_results( $sql ) ?: array();
		if ( isset( $_GET['transfer_ok'] ) ) {
			echo '<div class="notice notice-success inline"><p>' . esc_html__( 'Lifetime zákazník byl převeden na nového partnera. Historie provizí zůstala beze změn.', 'fresh-affiliate' ) . '</p></div>';
		} elseif ( isset( $_GET['transfer_error'] ) ) {
			$code = sanitize_key( wp_unslash( $_GET['transfer_error'] ) );
			echo '<div class="notice notice-error inline"><p>' . esc_html( sprintf( __( 'Převod nebyl proveden (%s). Obnovte stránku a zkontrolujte zadání.', 'fresh-affiliate' ), $code ) ) . '</p></div>';
		}
		if ( isset( $_GET['bulk_ok'] ) ) {
			echo '<div class="notice notice-success inline"><p>' . esc_html( sprintf( __( 'Hromadně převedeno: %d zákazníků. Nepřevedeno: %d. Při větším počtu můžeš převod zopakovat.', 'fresh-affiliate' ), absint( $_GET['bulk_ok'] ), absint( $_GET['bulk_failed'] ?? 0 ) ) ) . '</p></div>';
		} elseif ( isset( $_GET['bulk_error'] ) ) {
			echo '<div class="notice notice-error inline"><p>' . esc_html__( 'Hromadný převod odmítnut. Zkontroluj správce, partnery, důvod a potvrzení.', 'fresh-affiliate' ) . '</p></div>';
		}
		if ( isset( $_GET['assigned'] ) ) {
			echo '<div class="notice notice-success inline"><p>' . esc_html__( 'Zákazník byl přiřazen k lifetime partnerovi.', 'fresh-affiliate' ) . '</p></div>';
		} elseif ( isset( $_GET['assign_error'] ) ) {
			$error = sanitize_key( wp_unslash( $_GET['assign_error'] ) );
			$message = 'already_assigned' === $error ? __( 'Zákazník už má lifetime partnera. Existující vazba se nepřepisuje.', 'fresh-affiliate' ) : __( 'Zákazníka se nepodařilo přiřadit. Zkontrolujte e-mail / ID a partnera.', 'fresh-affiliate' );
			echo '<div class="notice notice-error inline"><p>' . esc_html( $message ) . '</p></div>';
		}
		$active_partners = $wpdb->get_results( 'SELECT id, user_id, code FROM ' . $affiliates . " WHERE is_partner = 1 AND status = 'active' ORDER BY id DESC LIMIT 500" ) ?: array();

		if ( current_user_can( 'manage_options' ) ) {
			$group_rows = $wpdb->get_results( "SELECT affiliate_id, COUNT(*) AS total FROM {$table} GROUP BY affiliate_id ORDER BY total DESC LIMIT 500" ) ?: array();
			echo '<div class="fa-panel"><h2>' . esc_html__( 'Hromadný převod zákazníků jinému partnerovi', 'fresh-affiliate' ) . '</h2>';
			echo '<p>' . esc_html__( 'Pro opravu systémové chyby nebo po dohodě lze převést všechny zákazníky jednoho partnera. Zpracovává se maximálně 100 zákazníků na jedno potvrzení; ostatní se převedou opakováním. Historické provize se nemění.', 'fresh-affiliate' ) . '</p>';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="fresh_affiliate_bulk_transfer">';
			wp_nonce_field( 'fresh_affiliate_bulk_transfer' );
			echo '<table class="form-table"><tr><th>' . esc_html__( 'Z původního partnera', 'fresh-affiliate' ) . '</th><td><select name="from_affiliate_id" required><option value="">' . esc_html__( 'Vyberte zdroj', 'fresh-affiliate' ) . '</option>';
			foreach ( $group_rows as $group_row ) {
				$from_affiliate = Fresh_Affiliate_DB::get_affiliate( absint( $group_row->affiliate_id ) );
				$from_user = $from_affiliate ? get_userdata( absint( $from_affiliate->user_id ) ) : false;
				echo '<option value="' . esc_attr( $group_row->affiliate_id ) . '">' . esc_html( ( $from_user ? $from_user->display_name : '#' . $group_row->affiliate_id ) . ' (' . absint( $group_row->total ) . ' zákazníků)' ) . '</option>';
			}
			echo '</select></td></tr><tr><th>' . esc_html__( 'K novému partnerovi', 'fresh-affiliate' ) . '</th><td><select name="to_affiliate_id" required><option value="">' . esc_html__( 'Vyberte cíl', 'fresh-affiliate' ) . '</option>';
			foreach ( $active_partners as $new_partner ) {
				$new_partner_user = get_userdata( absint( $new_partner->user_id ) );
				echo '<option value="' . esc_attr( $new_partner->id ) . '">' . esc_html( $new_partner_user ? $new_partner_user->display_name . ' – ' . $new_partner_user->user_email : $new_partner->code ) . '</option>';
			}
			echo '</select></td></tr><tr><th>' . esc_html__( 'Důvod', 'fresh-affiliate' ) . '</th><td><textarea class="large-text" rows="2" name="bulk_reason" minlength="8" maxlength="1000" required></textarea></td></tr></table>';
			echo '<p><label><input type="checkbox" name="bulk_confirm" value="1" required> ' . esc_html__( 'Potvrzuji hromadný převod a zachování historie provizí.', 'fresh-affiliate' ) . '</label></p>';
			echo '<p><button type="submit" class="button button-secondary">' . esc_html__( 'Převést až 100 zákazníků', 'fresh-affiliate' ) . '</button></p></form></div>';
		}
		// Ruční změna partnera je vyhrazena administrátorovi, nikoliv obchodníkům.
		$transfer_id = absint( wp_unslash( $_GET['transfer'] ?? 0 ) );
		if ( $transfer_id && current_user_can( 'manage_options' ) ) {
			$binding = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $transfer_id ) );
			if ( $binding ) {
				$current_affiliate = Fresh_Affiliate_DB::get_affiliate( absint( $binding->affiliate_id ) );
				$current_user = $current_affiliate ? get_userdata( absint( $current_affiliate->user_id ) ) : false;
				echo '<div class="fa-panel" id="fa-transfer"><h2>' . esc_html__( 'Ruční převod lifetime zákazníka', 'fresh-affiliate' ) . '</h2>';
				echo '<p><strong>' . esc_html( $binding->customer_email ) . '</strong> — ' . esc_html__( 'aktuální partner:', 'fresh-affiliate' ) . ' ' . esc_html( $current_user ? $current_user->display_name : '#' . $binding->affiliate_id ) . '</p>';
				echo '<p class="description">' . esc_html__( 'Změna platí pouze pro budoucí objednávky. Existující vyúčtované i nevyúčtované provize a historie objednávek se nepřepisují. Doba kvalifikace nového partnera začne běžet od dne převodu.', 'fresh-affiliate' ) . '</p>';
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="fresh_affiliate_manual_transfer">';
				wp_nonce_field( 'fresh_affiliate_manual_transfer_' . $transfer_id );
				echo '<input type="hidden" name="binding_id" value="' . esc_attr( $transfer_id ) . '"><input type="hidden" name="expected_affiliate_id" value="' . esc_attr( $binding->affiliate_id ) . '"><input type="hidden" name="expected_generation" value="' . esc_attr( max( 1, absint( $binding->assignment_generation ) ) ) . '">';
				echo '<table class="form-table"><tr><th><label for="fa-transfer-partner">' . esc_html__( 'Nový aktivní partner', 'fresh-affiliate' ) . '</label></th><td><select id="fa-transfer-partner" name="new_affiliate_id" required><option value="">' . esc_html__( 'Vyberte partnera', 'fresh-affiliate' ) . '</option>';
				foreach ( $active_partners as $partner_row ) {
					if ( absint( $partner_row->id ) === absint( $binding->affiliate_id ) || absint( $partner_row->user_id ) === absint( $binding->customer_user_id ) ) { continue; }
					$partner_user = get_userdata( absint( $partner_row->user_id ) );
					if ( $partner_user && strtolower( $partner_user->user_email ) === strtolower( $binding->customer_email ) ) { continue; }
					echo '<option value="' . esc_attr( $partner_row->id ) . '">' . esc_html( $partner_user ? $partner_user->display_name . ' – ' . $partner_user->user_email : $partner_row->code ) . '</option>';
				}
				echo '</select></td></tr><tr><th><label for="fa-transfer-reason">' . esc_html__( 'Důvod převodu', 'fresh-affiliate' ) . '</label></th><td><textarea id="fa-transfer-reason" name="transfer_reason" class="large-text" rows="3" minlength="8" maxlength="1000" required placeholder="Např. změna na žádost zákazníka, oprava chybného přiřazení..."></textarea><p class="description">' . esc_html__( 'Důvod, datum i účet administrátora se uloží do historie změn.', 'fresh-affiliate' ) . '</p></td></tr></table>';
				echo '<p><label><input type="checkbox" name="transfer_confirm" value="1" required> ' . esc_html__( 'Potvrzuji změnu partnera. Historické provize zůstanou zachované.', 'fresh-affiliate' ) . '</label></p>';
				echo '<p><button type="submit" class="button button-primary">' . esc_html__( 'Potvrdit převod', 'fresh-affiliate' ) . '</button> <a class="button" href="' . esc_url( admin_url( 'admin.php?page=fresh-affiliate-customers' ) ) . '">' . esc_html__( 'Zrušit', 'fresh-affiliate' ) . '</a></p></form></div>';
			}
		}
		// Nabídneme také účty, které ještě nemají žádnou lifetime vazbu.
		$assigned_user_ids = array_map( 'absint', $wpdb->get_col( "SELECT customer_user_id FROM {$table} WHERE customer_user_id > 0" ) ?: array() );
		$assigned_lookup = array_fill_keys( $assigned_user_ids, true );
		$unassigned_users = array();
		foreach ( get_users( array( 'number' => 500, 'orderby' => 'registered', 'order' => 'DESC', 'fields' => array( 'ID', 'display_name', 'user_email' ) ) ) as $candidate_user ) {
			if ( ! isset( $assigned_lookup[ absint( $candidate_user->ID ) ] ) ) {
				$unassigned_users[] = $candidate_user;
			}
		}

		echo '<div class="fa-panel"><h2>' . esc_html__( 'Ručně přiřadit zákazníka', 'fresh-affiliate' ) . '</h2><p>' . esc_html__( 'Vyberte nepřiřazený účet, nebo zadejte e-mail / ID ručně. Existující lifetime vazba se nikdy nepřepíše.', 'fresh-affiliate' ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="fa-toolbar"><input type="hidden" name="action" value="fresh_affiliate_assign_customer">';
		wp_nonce_field( 'fresh_affiliate_assign_customer' );
		echo '<select name="customer_user_id"><option value="0">' . esc_html__( 'Vyberte nepřiřazený účet', 'fresh-affiliate' ) . '</option>';
		foreach ( $unassigned_users as $candidate_user ) {
			$label = trim( (string) $candidate_user->display_name );
			if ( '' === $label ) { $label = $candidate_user->user_email; }
			echo '<option value="' . esc_attr( $candidate_user->ID ) . '">' . esc_html( $label . ' – ' . $candidate_user->user_email ) . '</option>';
		}
		echo '</select>';
		echo '<input type="text" name="customer" placeholder="' . esc_attr__( 'Nebo e-mail zákazníka / ID uživatele', 'fresh-affiliate' ) . '">';
		echo '<select name="affiliate_id" required><option value="">' . esc_html__( 'Vyberte partnera', 'fresh-affiliate' ) . '</option>';
		foreach ( $active_partners as $partner_row ) { $partner_user = get_userdata( absint( $partner_row->user_id ) ); echo '<option value="' . esc_attr( $partner_row->id ) . '">' . esc_html( $partner_user ? $partner_user->display_name . ' – ' . $partner_user->user_email : $partner_row->code ) . '</option>'; }
		echo '</select><button class="button button-primary">' . esc_html__( 'Přiřadit zákazníka', 'fresh-affiliate' ) . '</button></form></div>';
		echo '<form method="get" class="fa-toolbar"><input type="hidden" name="page" value="fresh-affiliate-customers"><input type="search" name="s" value="' . esc_attr( $search ) . '" placeholder="' . esc_attr__( 'E-mail zákazníka nebo kód partnera', 'fresh-affiliate' ) . '"><button class="button">' . esc_html__( 'Hledat', 'fresh-affiliate' ) . '</button></form>';
		echo '<div class="fa-panel fa-table-scroll"><table class="widefat striped"><thead><tr><th>' . esc_html__( 'Zákazník', 'fresh-affiliate' ) . '</th><th>' . esc_html__( 'Lifetime partner', 'fresh-affiliate' ) . '</th><th>' . esc_html__( 'Zdroj', 'fresh-affiliate' ) . '</th><th>' . esc_html__( 'První objednávka', 'fresh-affiliate' ) . '</th><th>' . esc_html__( 'Přiřazeno', 'fresh-affiliate' ) . '</th><th>' . esc_html__( 'Lifetime status', 'fresh-affiliate' ) . '</th><th>' . esc_html__( 'Správa', 'fresh-affiliate' ) . '</th></tr></thead><tbody>';
		if ( ! $rows ) {
			echo '<tr><td colspan="7">' . esc_html__( 'Žádné lifetime vazby.', 'fresh-affiliate' ) . '</td></tr>';
		}
		foreach ( $rows as $row ) {
			$customer = $row->customer_user_id ? get_userdata( absint( $row->customer_user_id ) ) : false;
			$partner = $row->affiliate_user_id ? get_userdata( absint( $row->affiliate_user_id ) ) : false;
			$customer_name = $customer ? $customer->display_name : __( 'Zákazník', 'fresh-affiliate' );
			$partner_name = $partner ? $partner->display_name : __( 'Smazaný partner', 'fresh-affiliate' );
			$first_order_id = absint( $row->first_order_id );
			if ( ! $first_order_id ) {
				$first_order_id = Fresh_Affiliate_Lifetime::backfill_first_order( $row );
			}
			$order_html = '—';
			if ( $first_order_id ) {
				$first_order = wc_get_order( $first_order_id );
				$order_html = $first_order ? '<a href="' . esc_url( $first_order->get_edit_order_url() ) . '">#' . esc_html( $first_order_id ) . '</a>' : '#' . esc_html( $first_order_id );
			}
			echo '<tr><td><strong>' . esc_html( $customer_name ) . '</strong><br><small>' . esc_html( $row->customer_email ) . '</small></td><td><strong>' . esc_html( $partner_name ) . '</strong><br><code>' . esc_html( $row->affiliate_code ?: '#' . $row->affiliate_id ) . '</code></td><td>' . esc_html( $row->source ) . '</td><td>' . $order_html . '</td><td>' . esc_html( get_date_from_gmt( $row->created_at, 'j. n. Y H:i' ) ) . '</td><td>' . ( Fresh_Affiliate_Lifetime::is_active_binding( $row ) ? esc_html__( 'Aktivní', 'fresh-affiliate' ) : esc_html__( 'Expirace / volné pro nový nákup', 'fresh-affiliate' ) ) . '</td><td>' . ( current_user_can( 'manage_options' ) ? '<a class="button button-small" href="' . esc_url( add_query_arg( 'transfer', absint( $row->id ), admin_url( 'admin.php?page=fresh-affiliate-customers' ) ) ) . '#fa-transfer">' . esc_html__( 'Převést', 'fresh-affiliate' ) . '</a>' : '—' ) . '</td></tr>';
		}
		echo '</tbody></table></div>';
		if ( current_user_can( 'manage_options' ) ) {
			$event_table = Fresh_Affiliate_DB::table( 'lifetime_events' );
			$events = $wpdb->get_results( "SELECT * FROM {$event_table} WHERE event_type = 'manual_transfer' ORDER BY id DESC LIMIT 50" ) ?: array();
			echo '<div class="fa-panel fa-table-scroll"><h2>' . esc_html__( 'Historie ručních převodů (posledních 50)', 'fresh-affiliate' ) . '</h2><table class="widefat striped"><thead><tr><th>Datum</th><th>Zákazník</th><th>Z partnera</th><th>Na partnera</th><th>Administrátor</th><th>Důvod</th></tr></thead><tbody>';
			foreach ( $events as $event ) {
				$actor = ! empty( $event->actor_user_id ) ? get_userdata( absint( $event->actor_user_id ) ) : false;
				$from = Fresh_Affiliate_DB::get_affiliate( absint( $event->old_affiliate_id ) );
				$to = Fresh_Affiliate_DB::get_affiliate( absint( $event->new_affiliate_id ) );
				$from_user = $from ? get_userdata( absint( $from->user_id ) ) : false;
				$to_user = $to ? get_userdata( absint( $to->user_id ) ) : false;
				echo '<tr><td>' . esc_html( get_date_from_gmt( $event->created_at, 'j. n. Y H:i' ) ) . '</td><td>' . esc_html( $event->customer_email ) . '</td><td>' . esc_html( $from_user ? $from_user->display_name : '#' . $event->old_affiliate_id ) . '</td><td>' . esc_html( $to_user ? $to_user->display_name : '#' . $event->new_affiliate_id ) . '</td><td>' . esc_html( $actor ? $actor->display_name : '#' . $event->actor_user_id ) . '</td><td>' . esc_html( $event->note ) . '</td></tr>';
			}
			if ( ! $events ) { echo '<tr><td colspan="6">' . esc_html__( 'Zatím žádné ruční převody.', 'fresh-affiliate' ) . '</td></tr>'; }
			echo '</tbody></table></div>';
		}
		$this->footer();
	}

	private function datetime_local( $gmt ) {
		return $gmt ? get_date_from_gmt( $gmt, 'Y-m-d\TH:i' ) : '';
	}

	public function settings() {
		$this->header( __( 'Nastavení', 'fresh-affiliate' ), __( 'Výchozí pravidla provizí, registrace a měření odkazů.', 'fresh-affiliate' ) );
		$s = Fresh_Affiliate_DB::settings();
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="fa-settings"><input type="hidden" name="action" value="fresh_affiliate_save_settings">';
		wp_nonce_field( 'fresh_affiliate_save_settings' );
		echo '<div class="fa-panel"><h2>' . esc_html__( 'Provize', 'fresh-affiliate' ) . '</h2><table class="form-table"><tr><th><label for="commission_type">' . esc_html__( 'Typ provize', 'fresh-affiliate' ) . '</label></th><td><select name="commission_type" id="commission_type"><option value="percent" ' . selected( $s['commission_type'], 'percent', false ) . '>' . esc_html__( 'Procentní', 'fresh-affiliate' ) . '</option><option value="fixed" ' . selected( $s['commission_type'], 'fixed', false ) . '>' . esc_html__( 'Pevná částka za objednávku', 'fresh-affiliate' ) . '</option></select></td></tr>';
		$this->number_row( 'commission_rate', __( 'Výchozí sazba', 'fresh-affiliate' ), $s['commission_rate'], '0.01', __( 'Procento nebo pevná částka podle zvoleného typu.', 'fresh-affiliate' ) );
		$this->checkbox_row( 'exclude_shipping', __( 'Vyloučit dopravu', 'fresh-affiliate' ), $s['exclude_shipping'] );
		$this->checkbox_row( 'exclude_tax', __( 'Vyloučit DPH', 'fresh-affiliate' ), $s['exclude_tax'] );
		$this->number_row( 'minimum_checkout_payment', __( 'Minimální vlastní úhrada objednávky', 'fresh-affiliate' ), $s['minimum_checkout_payment'], '0.01', __( 'Částku lze změnit; v košíku se zobrazí aktuální minimum jako interní pravidlo e-shopu. Provizní kredit se používá z konečné zákaznické ceny včetně případné DPH. DPH z nákupu zboží od dodavatele není součástí tohoto výpočtu.', 'fresh-affiliate' ) );
		echo '</table></div>';
		echo '<div class="fa-panel"><h2>' . esc_html__( 'Registrace a lifetime vazba', 'fresh-affiliate' ) . '</h2><table class="form-table">';
		$this->checkbox_row( 'auto_register_customer', __( 'Automaticky vytvořit zákaznický účet z objednávky', 'fresh-affiliate' ), $s['auto_register_customer'], __( 'U nákupu hosta bude vytvořen zákaznický účet a odeslán standardní e-mail WooCommerce pro nastavení hesla.', 'fresh-affiliate' ) );
		$this->checkbox_row( 'auto_approve', __( 'Automaticky schvalovat nové partnery', 'fresh-affiliate' ), $s['auto_approve'] );
		echo '</table></div>';
		echo '<div class="fa-panel"><h2>' . esc_html__( 'Podmínky lifetime provizí', 'fresh-affiliate' ) . '</h2><table class="form-table">';
		$this->checkbox_row( 'lifetime_qualification', __( 'Zapnout roční podmínky lifetime vazeb', 'fresh-affiliate' ), $s['lifetime_qualification'], __( 'Výchozí stav vypnuto zachovává dosavadní neomezené lifetime vazby. Po zapnutí se kontroluje aktivita zákazníka, nikoli součet prodejů partnera.', 'fresh-affiliate' ) );
		echo '<tr><th><label for="lifetime_rule">' . esc_html__( 'Pravidlo', 'fresh-affiliate' ) . '</label></th><td><select id="lifetime_rule" name="lifetime_rule">';
		foreach ( array( 'orders' => 'Počet zaplacených objednávek', 'turnover' => 'Obrat zákazníka', 'both' => 'Objednávky A obrat', 'either' => 'Objednávky NEBO obrat' ) as $k => $label ) {
			echo '<option value="' . esc_attr( $k ) . '" ' . selected( $s['lifetime_rule'], $k, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></td></tr>';
		$this->number_row( 'lifetime_min_orders', __( 'Minimální počet zaplacených objednávek', 'fresh-affiliate' ), $s['lifetime_min_orders'], '1' );
		$this->number_row( 'lifetime_min_turnover', __( 'Minimální roční obrat v měně obchodu', 'fresh-affiliate' ), $s['lifetime_min_turnover'], '0.01', __( 'Součet zaplacených objednávek po odečtení refundací. Objednávky v jiné měně se nezapočítávají.', 'fresh-affiliate' ) );
		$this->number_row( 'lifetime_window_days', __( 'Období kontroly (dny)', 'fresh-affiliate' ), $s['lifetime_window_days'], '1', __( 'Výchozí 365 dní; nové a dosud nepřevedené vztahy mají úvodní ochranné období. Po expiraci lze přiřadit jiného partnera pouze při nové zaplacené objednávce z jeho odkazu.', 'fresh-affiliate' ) );
		echo '</table></div>';
		echo '<div class="fa-panel"><h2>' . esc_html__( 'Obchodnický modul', 'fresh-affiliate' ) . '</h2><table class="form-table">';
		$this->checkbox_row( 'merchant_enabled', __( 'Povolit obchodnický modul', 'fresh-affiliate' ), $s['merchant_enabled'], __( 'Zapíná pouze samostatnou záložku „Obchodník“ a objednávkový portál Fresh Affiliate. Vypnutí neruší status obchodníka, Fresh Sales, lifetime vazby ani provize.', 'fresh-affiliate' ) );
		echo '</table></div>';
		echo '<div class="fa-panel"><h2>' . esc_html__( 'Odkazy a cookie', 'fresh-affiliate' ) . '</h2><table class="form-table">';
		$this->number_row( 'cookie_days', __( 'Platnost cookie ve dnech', 'fresh-affiliate' ), $s['cookie_days'], '1' );
		echo '<tr><th><label for="attribution">' . esc_html__( 'Atribuce před registrací', 'fresh-affiliate' ) . '</label></th><td><select name="attribution" id="attribution"><option value="first" ' . selected( $s['attribution'], 'first', false ) . '>' . esc_html__( 'První partner', 'fresh-affiliate' ) . '</option><option value="last" ' . selected( $s['attribution'], 'last', false ) . '>' . esc_html__( 'Poslední partner', 'fresh-affiliate' ) . '</option></select><p class="description">' . esc_html__( 'Po přiřazení lifetime partnera se tato volba již neuplatní a vztah se automaticky nepřepisuje.', 'fresh-affiliate' ) . '</p></td></tr>';
		echo '<tr><th><label for="referral_var">' . esc_html__( 'Proměnná odkazu', 'fresh-affiliate' ) . '</label></th><td><input type="text" name="referral_var" id="referral_var" value="' . esc_attr( $s['referral_var'] ) . '" class="regular-text"><p class="description">' . wp_kses_post( sprintf( __( 'Například: %s', 'fresh-affiliate' ), '<code>?fa_ref=partner</code>' ) ) . '</p></td></tr>';
		echo '</table></div><p class="submit"><button class="button button-primary button-large">' . esc_html__( 'Uložit nastavení', 'fresh-affiliate' ) . '</button></p></form>';
		$this->footer();
	}

	private function number_row( $name, $label, $value, $step, $description = '' ) {
		echo '<tr><th><label for="' . esc_attr( $name ) . '">' . esc_html( $label ) . '</label></th><td><input type="number" min="0" step="' . esc_attr( $step ) . '" name="' . esc_attr( $name ) . '" id="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '">';
		if ( $description ) {
			echo '<p class="description">' . esc_html( $description ) . '</p>';
		}
		echo '</td></tr>';
	}

	private function checkbox_row( $name, $label, $value, $description = '' ) {
		echo '<tr><th>' . esc_html( $label ) . '</th><td><label><input type="checkbox" name="' . esc_attr( $name ) . '" value="yes" ' . checked( $value, 'yes', false ) . '> ' . esc_html__( 'Zapnuto', 'fresh-affiliate' ) . '</label>';
		if ( $description ) {
			echo '<p class="description">' . esc_html( $description ) . '</p>';
		}
		echo '</td></tr>';
	}

	public function save_settings() {
		$this->guard();
		check_admin_referer( 'fresh_affiliate_save_settings' );
		$rate = isset( $_POST['commission_rate'] ) ? max( 0, (float) wp_unslash( $_POST['commission_rate'] ) ) : 0;
		$type = isset( $_POST['commission_type'] ) && is_scalar( $_POST['commission_type'] ) && 'fixed' === wp_unslash( $_POST['commission_type'] ) ? 'fixed' : 'percent';
		if ( 'percent' === $type ) {
			$rate = min( 100, $rate );
		}
		$ref_var = isset( $_POST['referral_var'] ) ? sanitize_key( wp_unslash( $_POST['referral_var'] ) ) : 'fa_ref';
		$settings = array(
			'commission_type'        => $type,
			'commission_rate'        => (string) $rate,
			'cookie_days'            => min( 3650, max( 1, absint( wp_unslash( $_POST['cookie_days'] ?? 30 ) ) ) ),
			'attribution'            => isset( $_POST['attribution'] ) && is_scalar( $_POST['attribution'] ) && 'last' === wp_unslash( $_POST['attribution'] ) ? 'last' : 'first',
			'exclude_shipping'       => isset( $_POST['exclude_shipping'] ) ? 'yes' : 'no',
			'exclude_tax'            => isset( $_POST['exclude_tax'] ) ? 'yes' : 'no',
			'auto_register_customer' => isset( $_POST['auto_register_customer'] ) ? 'yes' : 'no',
			'auto_approve'            => isset( $_POST['auto_approve'] ) ? 'yes' : 'no',
			'merchant_enabled'        => isset( $_POST['merchant_enabled'] ) ? 'yes' : 'no',
			'referral_var'            => $ref_var ? $ref_var : 'fa_ref',
			'minimum_checkout_payment'=> max( 0.01, (float) wc_format_decimal( wp_unslash( $_POST['minimum_checkout_payment'] ?? 1 ) ) ),
			'lifetime_qualification' => isset( $_POST['lifetime_qualification'] ) ? 'yes' : 'no',
			'lifetime_rule' => in_array( sanitize_key( wp_unslash( $_POST['lifetime_rule'] ?? '' ) ), array( 'orders', 'turnover', 'both', 'either' ), true ) ? sanitize_key( wp_unslash( $_POST['lifetime_rule'] ) ) : 'orders',
			'lifetime_min_orders' => min( 9999, max( 1, absint( wp_unslash( $_POST['lifetime_min_orders'] ?? 1 ) ) ) ),
			'lifetime_min_turnover' => max( 0, (float) wc_format_decimal( wp_unslash( $_POST['lifetime_min_turnover'] ?? 1000 ) ) ),
			'lifetime_window_days' => min( 3650, max( 1, absint( wp_unslash( $_POST['lifetime_window_days'] ?? 365 ) ) ) ),
		);
		$previous = Fresh_Affiliate_DB::settings();
		if ( 'yes' === $settings['lifetime_qualification'] && 'yes' !== $previous['lifetime_qualification'] ) {
			update_option( 'fresh_affiliate_lifetime_policy_started_gmt', current_time( 'mysql', true ), false );
		}
		update_option( 'fresh_affiliate_settings', $settings );
		wp_safe_redirect( add_query_arg( 'updated', '1', admin_url( 'admin.php?page=fresh-affiliate-settings' ) ) );
		exit;
	}


    public function activate_partner() {
        global $wpdb;
        $this->guard();
        check_admin_referer('fresh_affiliate_activate_partner');
        $identifier = trim(sanitize_text_field((string) wp_unslash($_POST['user_identifier'] ?? '')));
        $user = is_email($identifier) ? get_user_by('email', $identifier)
            : (ctype_digit($identifier) ? get_userdata(absint($identifier)) : false);
        $url = admin_url('admin.php?page=fresh-affiliate-partners');
        if (!$user instanceof WP_User) {
            wp_safe_redirect(add_query_arg('activation_error', 'user', $url)); exit;
        }
        $binding=Fresh_Affiliate_Lifetime::peek((int)$user->ID,$user->user_email);
        $parent=$binding?absint($binding->affiliate_id):0;
        $record = Fresh_Affiliate_DB::create_affiliate((int) $user->ID, $parent, 'active');
        if (is_wp_error($record) || !$record) {
            wp_safe_redirect(add_query_arg('activation_error', 'db', $url)); exit;
        }
        if($parent)Fresh_Affiliate_DB::assign_parent_once((int)$record->id,$parent);
        if(class_exists('ARC_Member_Panel') && absint($_POST['arc_member_return']??0)===(int)$user->ID && current_user_can('edit_user',$user->ID))$url=ARC_Member_Panel::url((int)$user->ID,'affiliate');
        $rate_raw = trim(sanitize_text_field((string) wp_unslash($_POST['rate'] ?? '')));
        $rate = $rate_raw === '' ? null : min(100, max(0, (float) str_replace(',', '.', $rate_raw)));
        $saved = $wpdb->update(Fresh_Affiliate_DB::table('affiliates'), [
            'is_partner' => 1,
            'status' => 'active',
            'commission_rate' => $rate,
            'updated_at' => current_time('mysql', true),
        ], ['id' => (int) $record->id], ['%d', '%s', '%f', '%s'], ['%d']);
        wp_safe_redirect(add_query_arg($saved === false ? 'activation_error' : 'activation_ok', '1', $url));
        exit;
    }

	public function update_partner() {
		global $wpdb;
		$this->guard();
		$id = absint( wp_unslash( $_POST['partner_id'] ?? 0 ) );
		check_admin_referer( 'fresh_affiliate_update_partner_' . $id );
		$status = sanitize_key( wp_unslash( $_POST['status'] ?? 'pending' ) );
		if ( ! in_array( $status, array( 'active', 'pending', 'rejected' ), true ) ) {
			$status = 'pending';
		}
		$rate_raw = isset( $_POST['rate'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['rate'] ) ) ) : '';
		$rate = '' === $rate_raw ? null : min(100, max(0, (float) str_replace(',', '.', $rate_raw)) );
		$partner = Fresh_Affiliate_DB::get_affiliate( $id );
		$merchant_status = isset( $_POST['merchant_status'] ) ? sanitize_key( wp_unslash( $_POST['merchant_status'] ) ) : ( $partner ? ( $partner->merchant_status ?? 'none' ) : 'none' );
		if ( ! in_array( $merchant_status, array( 'none', 'pending', 'active', 'rejected' ), true ) ) {
			$merchant_status = 'none';
		}
		if ( ! empty( $_POST['demote_partner'] ) ) {
			$result = Fresh_Affiliate_DB::demote_partner( $id );
			$key = is_wp_error( $result ) ? 'demote_error' : 'demoted';
			wp_safe_redirect( add_query_arg( $key, '1', admin_url( 'admin.php?page=fresh-affiliate-partners' ) ) );
			exit;
		}
		$wpdb->update(
			Fresh_Affiliate_DB::table( 'affiliates' ),
			array( 'status' => $status, 'merchant_status' => $merchant_status, 'commission_rate' => $rate, 'updated_at' => current_time( 'mysql', true ) ),
			array( 'id' => $id ),
			array( '%s', '%s', '%f', '%s' ),
			array( '%d' )
		);
		wp_safe_redirect( add_query_arg( 'updated', '1', $partner && class_exists('ARC_Member_Panel') && absint($_POST['arc_member_return']??0)===(int)$partner->user_id && current_user_can('edit_user',$partner->user_id) ? ARC_Member_Panel::url((int)$partner->user_id,'affiliate') : admin_url( 'admin.php?page=fresh-affiliate-partners' ) ) );
		exit;
	}

	public function bulk_referrals() {
		global $wpdb;
		$this->guard();
		check_admin_referer( 'fresh_affiliate_bulk_referrals' );
		$ids = isset( $_POST['referral_ids'] ) ? array_filter( array_map( 'absint', (array) wp_unslash( $_POST['referral_ids'] ) ) ) : array();
		$decision = sanitize_key( wp_unslash( $_POST['new_status'] ?? '' ) );
		if ( $ids && in_array( $decision, array( 'approved', 'rejected' ), true ) ) {
			foreach ( $ids as $id ) {
				$this->set_referral_decision( $id, $decision );
			}
		}
		wp_safe_redirect( add_query_arg( 'updated', '1', admin_url( 'admin.php?page=fresh-affiliate-referrals' ) ) );
		exit;
	}

	public function referral_action() {
		$this->guard();
		$id = absint( wp_unslash( $_GET['referral_id'] ?? 0 ) );
		check_admin_referer( 'fresh_affiliate_referral_action_' . $id );
		$decision = sanitize_key( wp_unslash( $_GET['decision'] ?? '' ) );
		if ( $id && in_array( $decision, array( 'approve', 'reject' ), true ) ) {
			$this->set_referral_decision( $id, 'approve' === $decision ? 'approved' : 'rejected' );
		}
		wp_safe_redirect( add_query_arg( 'updated', '1', admin_url( 'admin.php?page=fresh-affiliate-referrals' ) ) );
		exit;
	}

	private function set_referral_decision( $id, $decision ) {
		global $wpdb;
		$table = Fresh_Affiliate_DB::table( 'referrals' );
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . $table . ' WHERE id = %d', absint( $id ) ) );
		if ( ! $row || ! in_array( (string) $row->status, array( 'pending', 'unpaid' ), true ) ) {
			return false;
		}
		if ( 'approved' === $decision ) {
			$order = $row->order_id ? wc_get_order( absint( $row->order_id ) ) : false;
			if ( $order && ! $order->is_paid() && ! in_array( $order->get_status(), array( 'processing', 'completed' ), true ) ) {
				return false;
			}
			return false !== $wpdb->update(
				$table,
				array( 'status' => 'approved', 'updated_at' => current_time( 'mysql', true ), 'paid_at' => null ),
				array( 'id' => absint( $id ) ),
				array( '%s', '%s', '%s' ),
				array( '%d' )
			);
		}
		if ( 'rejected' === $decision ) {
			return false !== $wpdb->update(
				$table,
				array( 'status' => 'rejected', 'updated_at' => current_time( 'mysql', true ), 'paid_at' => null ),
				array( 'id' => absint( $id ) ),
				array( '%s', '%s', '%s' ),
				array( '%d' )
			);
		}
		return false;
	}

	public function bulk_transfer() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Hromadné převody smí provádět pouze administrátor webu.', 'fresh-affiliate' ) );
		}
		check_admin_referer( 'fresh_affiliate_bulk_transfer' );
		$from = absint( wp_unslash( $_POST['from_affiliate_id'] ?? 0 ) );
		$to = absint( wp_unslash( $_POST['to_affiliate_id'] ?? 0 ) );
		$reason = trim( sanitize_textarea_field( wp_unslash( $_POST['bulk_reason'] ?? '' ) ) );
		$confirm = isset( $_POST['bulk_confirm'] ) && '1' === (string) wp_unslash( $_POST['bulk_confirm'] );
		$dest = Fresh_Affiliate_DB::get_affiliate( $to );
		if ( ! $confirm || ! $from || ! $to || $from === $to || strlen( $reason ) < 8 || strlen( $reason ) > 1000 || ! $dest || 'active' !== (string) $dest->status || ! absint( $dest->is_partner ) ) {
			wp_safe_redirect( add_query_arg( 'bulk_error', '1', admin_url( 'admin.php?page=fresh-affiliate-customers' ) ) );
			exit;
		}
		global $wpdb;
		$table = Fresh_Affiliate_DB::table( 'lifetime_customers' );
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, affiliate_id, assignment_generation FROM {$table} WHERE affiliate_id = %d ORDER BY id ASC LIMIT 100", $from ) );
		$success = 0;
		$failed = 0;
		foreach ( $rows ?: array() as $row ) {
			$result = Fresh_Affiliate_Lifetime::admin_transfer(
				absint( $row->id ), $to, $from, max( 1, absint( $row->assignment_generation ) ),
				'Hromadný převod: ' . substr( $reason, 0, 950 ), get_current_user_id()
			);
			if ( is_wp_error( $result ) ) {
				$failed++;
			} else {
				$success++;
			}
		}
		wp_safe_redirect( add_query_arg( array( 'bulk_ok' => $success, 'bulk_failed' => $failed ), admin_url( 'admin.php?page=fresh-affiliate-customers' ) ) );
		exit;
	}

	public function manual_transfer() {
		// More restrictive than ordinary affiliate administration: admin-only.
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Ruční převody může provádět pouze administrátor webu.', 'fresh-affiliate' ) );
		}
		$binding_id = absint( wp_unslash( $_POST['binding_id'] ?? 0 ) );
		check_admin_referer( 'fresh_affiliate_manual_transfer_' . $binding_id );
		$confirmed = isset( $_POST['transfer_confirm'] ) && '1' === (string) wp_unslash( $_POST['transfer_confirm'] );
		$result = $confirmed ? Fresh_Affiliate_Lifetime::admin_transfer(
			$binding_id,
			absint( wp_unslash( $_POST['new_affiliate_id'] ?? 0 ) ),
			absint( wp_unslash( $_POST['expected_affiliate_id'] ?? 0 ) ),
			absint( wp_unslash( $_POST['expected_generation'] ?? 0 ) ),
			(string) wp_unslash( $_POST['transfer_reason'] ?? '' ),
			get_current_user_id()
		) : new WP_Error( 'fa_transfer_no_confirmation', __( 'Převod nebyl potvrzen.', 'fresh-affiliate' ) );
		if ( is_wp_error( $result ) ) {
			wp_safe_redirect( add_query_arg( array( 'transfer' => $binding_id, 'transfer_error' => sanitize_key( $result->get_error_code() ) ), admin_url( 'admin.php?page=fresh-affiliate-customers' ) ) . '#fa-transfer' );
			exit;
		}
		wp_safe_redirect( add_query_arg( 'transfer_ok', '1', admin_url( 'admin.php?page=fresh-affiliate-customers' ) ) );
		exit;
	}

	public function assign_customer() {
		$this->guard();
		check_admin_referer( 'fresh_affiliate_assign_customer' );
		$affiliate_id = absint( wp_unslash( $_POST['affiliate_id'] ?? 0 ) );
		$selected_user_id = absint( wp_unslash( $_POST['customer_user_id'] ?? 0 ) );
		$raw = trim( sanitize_text_field( wp_unslash( $_POST['customer'] ?? '' ) ) );
		$user_id = 0;
		$email = '';

		if ( $selected_user_id ) {
			$user = get_userdata( $selected_user_id );
			if ( $user ) {
				$user_id = $user->ID;
				$email = sanitize_email( $user->user_email );
			}
		} elseif ( ctype_digit( $raw ) ) {
			$user = get_userdata( absint( $raw ) );
			if ( $user ) { $user_id = $user->ID; $email = sanitize_email( $user->user_email ); }
		} elseif ( is_email( $raw ) ) {
			$email = sanitize_email( $raw );
			$user = get_user_by( 'email', $email );
			if ( $user ) { $user_id = $user->ID; }
		}

		$existing = ( $user_id || $email ) ? Fresh_Affiliate_Lifetime::get( $user_id, $email ) : false;
		if ( $existing ) {
			wp_safe_redirect( add_query_arg( 'assign_error', 'already_assigned', admin_url( 'admin.php?page=fresh-affiliate-customers' ) ) );
			exit;
		}
		$first_order_id = Fresh_Affiliate_Lifetime::find_first_order_id( $user_id, $email );
		$result = Fresh_Affiliate_Lifetime::assign( $user_id, $email, $affiliate_id, 'admin-manual', $first_order_id );
		if ( is_wp_error( $result ) ) {
			wp_safe_redirect( add_query_arg( 'assign_error', 'invalid', admin_url( 'admin.php?page=fresh-affiliate-customers' ) ) );
			exit;
		}
		wp_safe_redirect( add_query_arg( 'assigned', '1', admin_url( 'admin.php?page=fresh-affiliate-customers' ) ) );
		exit;
	}

	private function referral_status_label( $status ) {
		$labels = array( 'pending' => __( 'Neschválená', 'fresh-affiliate' ), 'unpaid' => __( 'Neschválená', 'fresh-affiliate' ), 'approved' => __( 'Schválená', 'fresh-affiliate' ), 'paid' => __( 'Schválená', 'fresh-affiliate' ), 'rejected' => __( 'Zamítnutá', 'fresh-affiliate' ) );
		return $labels[ $status ] ?? ucfirst( $status );
	}

	private function payout_status_label( $status ) {
		$labels = array( 'pending' => __( 'Čeká na kontrolu', 'fresh-affiliate' ), 'approved' => __( 'Schválená k výplatě', 'fresh-affiliate' ), 'paid' => __( 'Vyplacená', 'fresh-affiliate' ), 'rejected' => __( 'Zamítnutá', 'fresh-affiliate' ) );
		return $labels[ $status ] ?? ucfirst( $status );
	}
}
