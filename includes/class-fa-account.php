<?php
defined( 'ABSPATH' ) || exit;

final class Fresh_Affiliate_Account {
	public function __construct() {
		add_action( 'init', array( $this, 'endpoint' ) );
		add_filter( 'woocommerce_account_menu_items', array( $this, 'menu_item' ) );
		add_action( 'woocommerce_account_fresh-affiliate_endpoint', array( $this, 'render' ) );
		add_action( 'woocommerce_account_dashboard', array( $this, 'account_dashboard_summary' ), 20 );
		add_action( 'wp_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'admin_post_fresh_affiliate_register', array( $this, 'register' ) );
	}

	public function endpoint() {
		add_rewrite_endpoint( 'fresh-affiliate', EP_ROOT | EP_PAGES );
	}

	public function menu_item( $items ) {
		$output = array();
		foreach ( $items as $key => $label ) {
			$output[ $key ] = $label;
			if ( 'orders' === $key ) {
				$output['fresh-affiliate'] = __( 'Referenční program', 'fresh-affiliate' );
			}
		}
		if ( ! isset( $output['fresh-affiliate'] ) ) {
			$output['fresh-affiliate'] = __( 'Referenční program', 'fresh-affiliate' );
		}
		return $output;
	}

	public function assets() {
		if ( ! is_account_page() ) {
			return;
		}
		wp_enqueue_style( 'fresh-affiliate-account', FRESH_AFFILIATE_URL . 'assets/css/frontend.css', array(), FRESH_AFFILIATE_VERSION );
		wp_enqueue_style( 'fresh-affiliate-account-v3', FRESH_AFFILIATE_URL . 'assets/css/frontend-v3.css', array( 'fresh-affiliate-account' ), FRESH_AFFILIATE_VERSION );
		wp_enqueue_script( 'fresh-affiliate-account', FRESH_AFFILIATE_URL . 'assets/js/account.js', array(), FRESH_AFFILIATE_VERSION, true );
	}

	public function register() {
		if ( ! is_user_logged_in() ) {
			wp_safe_redirect( wc_get_page_permalink( 'myaccount' ) );
			exit;
		}
		check_admin_referer( 'fresh_affiliate_register' );
		$user = wp_get_current_user();
        $binding=Fresh_Affiliate_Lifetime::peek($user->ID,$user->user_email);
        $affiliate = Fresh_Affiliate_DB::create_affiliate( $user->ID );
        $tracker = Fresh_Affiliate_Plugin::instance()->tracker;
        $parent = $binding ? Fresh_Affiliate_DB::get_affiliate((int)$binding->affiliate_id) : ($tracker ? $tracker->get_current_affiliate() : false);
        if (!is_wp_error($affiliate) && $affiliate && $parent && (int)$affiliate->id !== (int)$parent->id) {
            // A different cookie must never redirect an existing customer's partner ancestry.
            Fresh_Affiliate_DB::assign_parent_once($affiliate->id,$parent->id);
            if(!$binding)Fresh_Affiliate_Lifetime::assign($user->ID,$user->user_email,$parent->id,'partner-registration',0);
        }
		wp_safe_redirect( wc_get_account_endpoint_url( 'fresh-affiliate' ) );
		exit;
	}

	public function render() {
		if ( ! is_user_logged_in() ) {
			echo '<p>' . esc_html__( 'Pro zobrazení referenčního programu se přihlaste.', 'fresh-affiliate' ) . '</p>';
			return;
		}
		$affiliate = Fresh_Affiliate_DB::get_affiliate_by_user( get_current_user_id() );
		if ( ! $affiliate ) {
			$this->registration_prompt();
			return;
		}
		if ( 'active' !== $affiliate->status ) {
			echo '<div class="fa-notice"><h2>' . esc_html__( 'Registrace čeká na schválení', 'fresh-affiliate' ) . '</h2><p>' . esc_html__( 'Po schválení se zde zobrazí vaše odkazy, partneři a výdělky.', 'fresh-affiliate' ) . '</p></div>';
			return;
		}
		$this->dashboard( $affiliate );
	}

	public function account_dashboard_summary() {
		if ( ! is_user_logged_in() ) { return; }
		$affiliate = Fresh_Affiliate_DB::get_affiliate_by_user( get_current_user_id() );
		echo '<section class="fresh-affiliate-dashboard-summary"><div class="fa-section-head"><h2>' . esc_html__( 'Referenční program', 'fresh-affiliate' ) . '<a class="fa-summary-link" href="' . esc_url( wc_get_account_endpoint_url( 'fresh-affiliate' ) ) . '">' . esc_html__( 'Otevřít přehled', 'fresh-affiliate' ) . '</a></h2></div>';
		if ( ! $affiliate || 'active' !== $affiliate->status ) {
			echo '<p>' . esc_html__( 'Aktivujte referenční program a začněte získávat provize z doporučených objednávek.', 'fresh-affiliate' ) . '</p><a class="button elementor-button" href="' . esc_url( wc_get_account_endpoint_url( 'fresh-affiliate' ) ) . '">' . esc_html__( 'Přejít do referenčního programu', 'fresh-affiliate' ) . '</a></section>';
			return;
		}
		global $wpdb;
		$l = Fresh_Affiliate_DB::table( 'lifetime_customers' );
		$r = Fresh_Affiliate_DB::table( 'referrals' );
		$customer_count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$l} WHERE affiliate_id = %d", $affiliate->id ) );
		$order_count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$r} WHERE affiliate_id = %d AND status IN ('pending','unpaid','approved','paid')", $affiliate->id ) );
		$total = (float) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(SUM(amount),0) FROM {$r} WHERE affiliate_id = %d AND status IN ('approved','paid')", $affiliate->id ) );
		echo '<div class="fa-cards">';
		$this->card( __( 'Přivedení zákazníci', 'fresh-affiliate' ), $customer_count, 'users' );
		$this->card( __( 'Registrované objednávky', 'fresh-affiliate' ), $order_count, 'orders' );
		$this->card( __( 'Celková výše provizí', 'fresh-affiliate' ), wc_price( $total ), 'chart' );
		$this->card( __( 'Dostupné provize', 'fresh-affiliate' ), wc_price( Fresh_Affiliate_Wallet::available( $affiliate->id ) ), 'wallet' );
		echo '</div></section>';
	}

	private function registration_prompt() {
		echo '<div class="fa-welcome">';
		echo '<h2>' . esc_html__( 'Zapojte se do referenčního programu', 'fresh-affiliate' ) . '</h2>';
		echo '<p>' . esc_html__( 'Sdílejte produkty a získávejte provize z objednávek zákazníků, které přivedete.', 'fresh-affiliate' ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="fresh_affiliate_register">';
		wp_nonce_field( 'fresh_affiliate_register' );
		echo '<button type="submit" class="button alt">' . esc_html__( 'Aktivovat referenční program', 'fresh-affiliate' ) . '</button>';
		echo '</form></div>';
	}

	private function dashboard( $affiliate ) {
		global $wpdb;
		$affiliates_table = Fresh_Affiliate_DB::table( 'affiliates' );
		$visits_table = Fresh_Affiliate_DB::table( 'visits' );
		$referrals_table = Fresh_Affiliate_DB::table( 'referrals' );
		$lifetime_table = Fresh_Affiliate_DB::table( 'lifetime_customers' );

		$partners = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$affiliates_table} WHERE is_partner = 1 AND parent_id = %d ORDER BY created_at DESC LIMIT 100", $affiliate->id ) );
		$customers = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$lifetime_table} WHERE affiliate_id = %d ORDER BY created_at DESC LIMIT 100", $affiliate->id ) );
		$referrals = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$referrals_table} WHERE affiliate_id = %d ORDER BY created_at DESC LIMIT 100", $affiliate->id ) );
		$visits = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$visits_table} WHERE affiliate_id = %d ORDER BY created_at DESC LIMIT 50", $affiliate->id ) );
		$visit_count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$visits_table} WHERE affiliate_id = %d", $affiliate->id ) );
		$partner_count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$affiliates_table} WHERE is_partner = 1 AND parent_id = %d", $affiliate->id ) );
		$customer_count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$lifetime_table} WHERE affiliate_id = %d", $affiliate->id ) );
		$stats = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT COUNT(*) AS referrals, COALESCE(SUM(CASE WHEN status IN ('approved','paid') THEN amount ELSE 0 END),0) AS earnings, COALESCE(SUM(CASE WHEN status = 'approved' THEN amount ELSE 0 END),0) AS approved FROM {$referrals_table} WHERE affiliate_id = %d",
				$affiliate->id
			)
		);

		echo '<div class="fresh-affiliate-account">';
		echo '<div class="fa-heading"><div><span class="fa-kicker">' . esc_html__( 'Fresh Affiliate', 'fresh-affiliate' ) . '</span><h2>' . esc_html__( 'Referenční program', 'fresh-affiliate' ) . '</h2></div><span class="fa-code">' . esc_html( $affiliate->code ) . '</span></div>';
		echo '<div class="fa-cards">';
		$this->card( __( 'Návštěvy', 'fresh-affiliate' ), $visit_count, 'link' );
		$this->card( __( 'Přivedení zákazníci', 'fresh-affiliate' ), $customer_count, 'users' );
		$this->card( __( 'Výdělky celkem', 'fresh-affiliate' ), wc_price( (float) $stats->earnings ), 'chart' );
		$this->card( __( 'Dostupné provize', 'fresh-affiliate' ), wc_price( Fresh_Affiliate_Wallet::available( $affiliate->id ) ), 'wallet' );
		echo '</div>';

		$this->campaigns( $affiliate );
		$this->link_generator( $affiliate );
		$this->customers_table( $customers );
		if ( $partners ) { $this->partners_table( $partners ); }
		$this->earnings_table( $affiliate, $referrals );
		$this->payout_section( $affiliate );
		$this->visits_table( $visits );
		echo '</div>';
	}

	private function card( $label, $value, $icon ) {
		echo '<div class="fa-card"><span class="fa-card-label">' . esc_html( $label ) . '</span><strong>' . wp_kses_post( $value ) . '</strong></div>';
	}

	private function link_generator( $affiliate ) {
		$default_url = Fresh_Affiliate_Tracker::referral_url( $affiliate );
		echo '<section class="fa-section"><h3>' . esc_html__( 'Generátor referenčních odkazů', 'fresh-affiliate' ) . '</h3>';
		echo '<p>' . esc_html__( 'Vložte adresu libovolné stránky nebo produktu z tohoto e-shopu.', 'fresh-affiliate' ) . '</p>';
		echo '<div class="fa-generator" data-code="' . esc_attr( $affiliate->code ) . '" data-ref-var="' . esc_attr( Fresh_Affiliate_DB::settings()['referral_var'] ) . '">';
		echo '<label>' . esc_html__( 'Cílová adresa', 'fresh-affiliate' ) . '<input type="url" class="fa-target" value="' . esc_attr( home_url( '/' ) ) . '"></label>';
		echo '<label>' . esc_html__( 'Kampaň (volitelné)', 'fresh-affiliate' ) . '<input type="text" class="fa-campaign" maxlength="100" placeholder="facebook-srpen"></label>';
		echo '<button type="button" class="button fa-generate">' . esc_html__( 'Vytvořit odkaz', 'fresh-affiliate' ) . '</button>';
		echo '<div class="fa-output"><input type="text" readonly value="' . esc_attr( $default_url ) . '"><button type="button" class="button fa-copy">' . esc_html__( 'Kopírovat', 'fresh-affiliate' ) . '</button></div>';
		echo '<div class="fa-share" aria-label="' . esc_attr__( 'Sdílet referenční odkaz', 'fresh-affiliate' ) . '">';
		echo '<button type="button" class="button fa-share-button" data-network="facebook">Facebook</button><button type="button" class="button fa-share-button" data-network="whatsapp">WhatsApp</button><button type="button" class="button fa-share-button" data-network="tiktok">TikTok</button><button type="button" class="button fa-share-button" data-network="x">X</button><button type="button" class="button fa-share-button" data-network="email">' . esc_html__( 'E-mail', 'fresh-affiliate' ) . '</button></div>';
		echo '</div></section>';
	}

	private function campaigns( $affiliate ) {
		$campaigns = Fresh_Affiliate_Campaigns::active();
		if ( ! $campaigns ) { return; }
		echo '<section class="fa-section fa-campaigns"><h3>' . esc_html__( 'Aktuální kampaně', 'fresh-affiliate' ) . '</h3><p>' . esc_html__( 'Vyberte připravenou kampaň a sdílejte svůj osobní měřený odkaz.', 'fresh-affiliate' ) . '</p><div class="fa-campaign-grid">';
		foreach ( $campaigns as $campaign ) {
			$url = Fresh_Affiliate_Campaigns::referral_url( $campaign, $affiliate );
			$embed = Fresh_Affiliate_Campaigns::embed_code( $campaign, $affiliate );
			echo '<article class="fa-campaign-card">';
			if ( $campaign->image_id ) { echo '<a class="fa-campaign-image" href="' . esc_url( $url ) . '" target="_blank" rel="noopener sponsored">' . wp_get_attachment_image( $campaign->image_id, 'large' ) . '</a>'; }
			echo '<div class="fa-campaign-content"><h4>' . esc_html( $campaign->name ) . '</h4>';
			if ( $campaign->description ) { echo '<p>' . nl2br( esc_html( $campaign->description ) ) . '</p>'; }
			if ( $campaign->ends_at ) { echo '<small>' . esc_html( sprintf( __( 'Platí do %s', 'fresh-affiliate' ), get_date_from_gmt( $campaign->ends_at, get_option( 'date_format' ) ) ) ) . '</small>'; }
			echo '<a class="button elementor-button fa-campaign-open" href="' . esc_url( $url ) . '" target="_blank" rel="noopener sponsored">' . esc_html( $campaign->button_text ? $campaign->button_text : __( 'Zjistit více', 'fresh-affiliate' ) ) . '</a>';
			echo '<div class="fa-campaign-actions">';
			$this->share_icon( 'facebook', __( 'Sdílet na Facebooku', 'fresh-affiliate' ), $url );
			$this->share_icon( 'x', __( 'Sdílet na X', 'fresh-affiliate' ), $url );
			$this->share_icon( 'whatsapp', __( 'Sdílet přes WhatsApp', 'fresh-affiliate' ), $url );
			echo '<button type="button" class="fa-icon-button fa-embed-toggle" aria-label="' . esc_attr__( 'Zobrazit kód pro vložení', 'fresh-affiliate' ) . '" title="' . esc_attr__( 'Kód pro vložení', 'fresh-affiliate' ) . '">' . $this->icon_svg( 'code' ) . '</button>';
			echo '</div><div class="fa-embed-box" hidden><label>' . esc_html__( 'Kód pro vložení do stránky', 'fresh-affiliate' ) . '<textarea readonly rows="4">' . esc_textarea( $embed ) . '</textarea></label><button type="button" class="button elementor-button fa-embed-copy">' . esc_html__( 'Kopírovat kód', 'fresh-affiliate' ) . '</button></div></div></article>';
		}
		echo '</div></section>';
	}

	private function share_icon( $network, $label, $url ) {
		echo '<button type="button" class="fa-icon-button fa-share-button" data-network="' . esc_attr( $network ) . '" data-url="' . esc_url( $url ) . '" aria-label="' . esc_attr( $label ) . '" title="' . esc_attr( $label ) . '">' . $this->icon_svg( $network ) . '</button>';
	}

	private function icon_svg( $icon ) {
		$icons = array(
			'facebook' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M14 8h3V4h-3c-3 0-5 2-5 5v2H6v4h3v7h4v-7h3l1-4h-4V9c0-.7.3-1 1-1Z"/></svg>',
			'x' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 4h4.3l3.5 4.8L17 4h2l-5.3 6.2L20 20h-4.3l-4-5.5L7 20H5l5.8-6.9L5 4Zm3.2 2 8.5 12h1.2L9.4 6H8.2Z"/></svg>',
			'whatsapp' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3a9 9 0 0 0-7.7 13.6L3 21l4.5-1.2A9 9 0 1 0 12 3Zm0 2a7 7 0 0 1 0 14c-1.3 0-2.5-.3-3.6-1l-.5-.2-2.1.6.6-2.1-.3-.5A7 7 0 0 1 12 5Zm-3 3.2c-.2 0-.5.1-.7.4-.3.3-.9.9-.9 2.2s.9 2.5 1 2.7c.2.2 1.8 2.9 4.5 3.9 2.2.8 2.7.6 3.2.5.5-.1 1.6-.7 1.8-1.3.2-.6.2-1.1.1-1.2-.1-.2-.3-.2-.6-.4l-1.8-.8c-.3-.1-.5-.2-.7.2l-.8 1c-.2.2-.4.3-.7.1a7.4 7.4 0 0 1-2.1-1.3 8 8 0 0 1-1.5-1.9c-.2-.3 0-.5.1-.6l.5-.6.3-.5c.1-.2 0-.4 0-.6l-.8-1.8c-.2-.5-.4-.5-.7-.5H9Z"/></svg>',
			'code' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="m8.7 16.7-4.7-4.7 4.7-4.7 1.4 1.4L6.8 12l3.3 3.3-1.4 1.4Zm6.6 0-1.4-1.4 3.3-3.3-3.3-3.3 1.4-1.4 4.7 4.7-4.7 4.7Z"/></svg>',
		);
		return $icons[ $icon ] ?? '';
	}

	private function payout_section( $affiliate ) {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . Fresh_Affiliate_DB::table( 'payout_requests' ) . ' WHERE affiliate_id = %d ORDER BY created_at DESC LIMIT 50', $affiliate->id ) );
		$available = Fresh_Affiliate_Wallet::available( $affiliate->id );
		$message = isset( $_GET['fa_payout'] ) ? sanitize_key( wp_unslash( $_GET['fa_payout'] ) ) : '';
		echo '<section class="fa-section"><h3>' . esc_html__( 'Výplata provizí', 'fresh-affiliate' ) . '</h3>';
		if ( 'requested' === $message ) {
			echo '<div class="woocommerce-message">' . esc_html__( 'Žádost o výplatu byla odeslána.', 'fresh-affiliate' ) . '</div>';
		} elseif ( $message ) {
			echo '<div class="woocommerce-error">' . esc_html__( 'Žádost se nepodařilo odeslat. Zkontrolujte částku a přiložený doklad.', 'fresh-affiliate' ) . '</div>';
		}
		echo '<p>' . wp_kses_post( sprintf( __( 'Aktuálně můžete požádat až o %s. Částka se po odeslání žádosti rezervuje.', 'fresh-affiliate' ), wc_price( $available ) ) ) . '</p>';
		if ( $available > 0 ) {
			echo '<form class="fa-payout-form" method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="fresh_affiliate_request_payout">';
			wp_nonce_field( 'fresh_affiliate_request_payout' );
			echo '<label>' . esc_html__( 'Částka', 'fresh-affiliate' ) . '<input id="fa-payout-amount" type="number" name="amount" min="0.01" max="' . esc_attr( $available ) . '" step="0.01" value="' . esc_attr( $available ) . '" required><button type="button" class="button button-small" style="margin-top:8px" onclick="document.getElementById(\'fa-payout-amount\').value=\'' . esc_js( $available ) . '\';">' . esc_html__( 'Vyplnit maximum', 'fresh-affiliate' ) . '</button></label><label>' . esc_html__( 'Daňový doklad (PDF, JPG nebo PNG; max. 10 MB)', 'fresh-affiliate' ) . '<input type="file" name="invoice" accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png" required></label><label>' . esc_html__( 'Poznámka (volitelné)', 'fresh-affiliate' ) . '<textarea name="note" rows="2"></textarea></label><button class="button alt">' . esc_html__( 'Požádat o výplatu', 'fresh-affiliate' ) . '</button></form>';
		}
		if ( $rows ) {
			echo '<div class="fa-table-wrap"><table class="fa-table"><thead><tr><th>' . esc_html__( 'Datum', 'fresh-affiliate' ) . '</th><th>' . esc_html__( 'Částka', 'fresh-affiliate' ) . '</th><th>' . esc_html__( 'Doklad', 'fresh-affiliate' ) . '</th><th>' . esc_html__( 'Stav', 'fresh-affiliate' ) . '</th></tr></thead><tbody>';
			foreach ( $rows as $row ) {
				echo '<tr><td>' . esc_html( get_date_from_gmt( $row->created_at, get_option( 'date_format' ) ) ) . '</td><td>' . wp_kses_post( wc_price( $row->amount, array( 'currency' => $row->currency ) ) ) . '</td><td>' . esc_html( $row->invoice_name ) . '</td><td><span class="fa-status fa-status-' . esc_attr( $row->status ) . '">' . esc_html( $this->payout_status_label( $row->status ) ) . '</span></td></tr>';
			}
			echo '</tbody></table></div>';
		}
		echo '</section>';
	}

	private function customers_table( $customers ) {
		echo '<section class="fa-section"><h3>' . esc_html__( 'Přivedení zákazníci', 'fresh-affiliate' ) . '</h3>';
		if ( ! $customers ) {
			echo '<p class="fa-empty">' . esc_html__( 'Zatím nemáte přiřazeného žádného lifetime zákazníka.', 'fresh-affiliate' ) . '</p></section>';
			return;
		}
		echo '<div class="fa-table-wrap"><table class="fa-table"><thead><tr><th>' . esc_html__( 'Zákazník', 'fresh-affiliate' ) . '</th><th>' . esc_html__( 'Kontakt', 'fresh-affiliate' ) . '</th><th>' . esc_html__( 'První objednávka', 'fresh-affiliate' ) . '</th><th>' . esc_html__( 'Přiřazeno', 'fresh-affiliate' ) . '</th></tr></thead><tbody>';
		foreach ( $customers as $customer_row ) {
			$user = $customer_row->customer_user_id ? get_userdata( absint( $customer_row->customer_user_id ) ) : false;
			$name = $user && $user->display_name ? $user->display_name : __( 'Zákazník', 'fresh-affiliate' );
			$email = $customer_row->customer_email ? $this->mask_email( $customer_row->customer_email ) : '—';
			$first_order_id = absint( $customer_row->first_order_id );
			if ( ! $first_order_id ) { $first_order_id = Fresh_Affiliate_Lifetime::backfill_first_order( $customer_row ); }
			echo '<tr><td>' . esc_html( $name ) . '</td><td>' . esc_html( $email ) . '</td><td>' . ( $first_order_id ? '#' . esc_html( $first_order_id ) : '—' ) . '</td><td>' . esc_html( get_date_from_gmt( $customer_row->created_at, get_option( 'date_format' ) ) ) . '</td></tr>';
		}
		echo '</tbody></table></div></section>';
	}

	private function partners_table( $partners ) {
		echo '<section class="fa-section"><h3>' . esc_html__( 'Přivedení partneři', 'fresh-affiliate' ) . '</h3>';
		if ( ! $partners ) {
			echo '<p class="fa-empty">' . esc_html__( 'Zatím jste nepřivedli žádného dalšího partnera.', 'fresh-affiliate' ) . '</p></section>';
			return;
		}
		echo '<div class="fa-table-wrap"><table class="fa-table"><thead><tr><th>' . esc_html__( 'Partner', 'fresh-affiliate' ) . '</th><th>' . esc_html__( 'Kontakt', 'fresh-affiliate' ) . '</th><th>' . esc_html__( 'Registrace', 'fresh-affiliate' ) . '</th><th>' . esc_html__( 'Stav', 'fresh-affiliate' ) . '</th></tr></thead><tbody>';
		foreach ( $partners as $partner ) {
			$user = get_userdata( $partner->user_id );
			$name = $user ? ( $user->display_name ? $user->display_name : $user->user_login ) : __( 'Smazaný uživatel', 'fresh-affiliate' );
			$email = $user ? $this->mask_email( $user->user_email ) : '—';
			echo '<tr><td>' . esc_html( $name ) . '</td><td>' . esc_html( $email ) . '</td><td>' . esc_html( get_date_from_gmt( $partner->created_at, get_option( 'date_format' ) ) ) . '</td><td>' . esc_html( $this->status_label( $partner->status ) ) . '</td></tr>';
		}
		echo '</tbody></table></div></section>';
	}

	private function earnings_table( $affiliate, $referrals ) {
		echo '<section class="fa-section"><div class="fa-section-head"><h3>' . esc_html__( 'Přehled výdělků', 'fresh-affiliate' ) . '</h3></div>';
		if ( ! $referrals ) {
			echo '<p class="fa-empty">' . esc_html__( 'Zatím nejsou žádné provize.', 'fresh-affiliate' ) . '</p></section>';
			return;
		}
		echo '<div class="fa-table-wrap"><table class="fa-table"><thead><tr><th>' . esc_html__( 'Datum', 'fresh-affiliate' ) . '</th><th>' . esc_html__( 'Zákazník', 'fresh-affiliate' ) . '</th><th>' . esc_html__( 'Objednávka', 'fresh-affiliate' ) . '</th><th>' . esc_html__( 'Provize', 'fresh-affiliate' ) . '</th><th>' . esc_html__( 'Stav', 'fresh-affiliate' ) . '</th></tr></thead><tbody>';
		foreach ( $referrals as $referral ) {
			$customer = $referral->customer_user_id ? get_userdata( $referral->customer_user_id ) : false;
			$name = $customer ? $customer->display_name : __( 'Host', 'fresh-affiliate' );
			echo '<tr><td>' . esc_html( get_date_from_gmt( $referral->created_at, get_option( 'date_format' ) ) ) . '</td><td>' . esc_html( $name ) . '</td><td>#' . esc_html( $referral->order_id ) . '</td><td><strong>' . wp_kses_post( wc_price( $referral->amount, array( 'currency' => $referral->currency ) ) ) . '</strong></td><td><span class="fa-status fa-status-' . esc_attr( $referral->status ) . '">' . esc_html( $this->referral_status_label( $referral->status ) ) . '</span></td></tr>';
		}
		echo '</tbody></table></div></section>';
	}

	private function visits_table( $visits ) {
		echo '<section class="fa-section"><h3>' . esc_html__( 'Odeslané odkazy a návštěvy', 'fresh-affiliate' ) . '</h3>';
		if ( ! $visits ) {
			echo '<p class="fa-empty">' . esc_html__( 'Zatím nebyla zaznamenána žádná návštěva.', 'fresh-affiliate' ) . '</p></section>';
			return;
		}
		echo '<div class="fa-table-wrap"><table class="fa-table"><thead><tr><th>' . esc_html__( 'Datum', 'fresh-affiliate' ) . '</th><th>' . esc_html__( 'Cílová stránka', 'fresh-affiliate' ) . '</th><th>' . esc_html__( 'Kampaň', 'fresh-affiliate' ) . '</th><th>' . esc_html__( 'Konverze', 'fresh-affiliate' ) . '</th></tr></thead><tbody>';
		foreach ( $visits as $visit ) {
			$clean_url = remove_query_arg( array( Fresh_Affiliate_DB::settings()['referral_var'], 'fa_campaign' ), $visit->url );
			echo '<tr><td>' . esc_html( get_date_from_gmt( $visit->created_at, get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ) ) . '</td><td><a href="' . esc_url( $clean_url ) . '" target="_blank" rel="noopener">' . esc_html( wp_html_excerpt( $clean_url, 55, '…' ) ) . '</a></td><td>' . esc_html( $visit->campaign ? $visit->campaign : '—' ) . '</td><td>' . ( $visit->order_id ? '<span class="fa-success">' . esc_html__( 'Ano', 'fresh-affiliate' ) . '</span>' : esc_html__( 'Ne', 'fresh-affiliate' ) ) . '</td></tr>';
		}
		echo '</tbody></table></div></section>';
	}

	private function mask_email( $email ) {
		$parts = explode( '@', $email );
		if ( 2 !== count( $parts ) ) {
			return $email;
		}
		$local = $parts[0];
		return substr( $local, 0, min( 2, strlen( $local ) ) ) . str_repeat( '•', max( 2, strlen( $local ) - 2 ) ) . '@' . $parts[1];
	}

	private function status_label( $status ) {
		$labels = array(
			'active'   => __( 'Aktivní', 'fresh-affiliate' ),
			'pending'  => __( 'Čeká', 'fresh-affiliate' ),
			'rejected' => __( 'Zamítnuto', 'fresh-affiliate' ),
		);
		return isset( $labels[ $status ] ) ? $labels[ $status ] : ucfirst( $status );
	}

	private function referral_status_label( $status ) {
		$labels = array(
			'pending'  => __( 'Neschválená', 'fresh-affiliate' ),
			'unpaid'   => __( 'Neschválená', 'fresh-affiliate' ),
			'approved' => __( 'Schválená', 'fresh-affiliate' ),
			'paid'     => __( 'Schválená', 'fresh-affiliate' ),
			'rejected' => __( 'Zamítnutá', 'fresh-affiliate' ),
		);
		return isset( $labels[ $status ] ) ? $labels[ $status ] : ucfirst( $status );
	}

	private function payout_status_label( $status ) {
		$labels = array(
			'pending'  => __( 'Čeká na kontrolu', 'fresh-affiliate' ),
			'approved' => __( 'Schválená k výplatě', 'fresh-affiliate' ),
			'paid'     => __( 'Vyplacená', 'fresh-affiliate' ),
			'rejected' => __( 'Zamítnutá', 'fresh-affiliate' ),
		);
		return isset( $labels[ $status ] ) ? $labels[ $status ] : ucfirst( $status );
	}
}
