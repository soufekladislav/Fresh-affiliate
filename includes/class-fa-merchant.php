<?php
defined( 'ABSPATH' ) || exit;

final class Fresh_Affiliate_Merchant {
	const ENDPOINT = 'fresh-affiliate-merchant';
	const GATEWAY_ID = 'fresh_affiliate_advance';

	public function __construct() {
		add_action( 'init', array( $this, 'register_endpoint' ) );
		add_filter( 'woocommerce_account_menu_items', array( $this, 'account_menu' ), 30 );
		add_action( 'woocommerce_account_' . self::ENDPOINT . '_endpoint', array( $this, 'endpoint_content' ) );
		add_shortcode( 'fresh_affiliate_merchant', array( $this, 'shortcode' ) );
		add_filter( 'woocommerce_payment_gateways', array( $this, 'register_gateway' ) );
		add_action( 'admin_post_fresh_affiliate_request_merchant', array( $this, 'request_merchant' ) );
		add_action( 'admin_post_fresh_affiliate_create_merchant_order', array( $this, 'create_order' ) );
		add_action( 'woocommerce_email_after_order_table', array( $this, 'email_order_information' ), 12, 4 );
		add_action( 'woocommerce_order_details_after_order_table', array( $this, 'customer_order_information' ) );
		add_action( 'woocommerce_admin_order_data_after_billing_address', array( $this, 'admin_order_information' ) );
	}

	public function register_endpoint() {
		add_rewrite_endpoint( self::ENDPOINT, EP_ROOT | EP_PAGES );
	}

	public function register_gateway( $gateways ) {
		$gateways[] = 'Fresh_Affiliate_Advance_Gateway';
		return $gateways;
	}

	public function account_menu( $items ) {
		if ( ! self::is_enabled() ) {
			return $items;
		}
		$affiliate = is_user_logged_in() ? Fresh_Affiliate_DB::get_affiliate_by_user( get_current_user_id() ) : false;
		if ( ! $this->is_active_merchant( $affiliate ) ) {
			return $items;
		}
		$output = array();
		foreach ( $items as $key => $label ) {
			$output[ $key ] = $label;
			if ( 'fresh-affiliate' === $key ) {
				$output[ self::ENDPOINT ] = __( 'Obchodník', 'fresh-affiliate' );
			}
		}
		if ( ! isset( $output[ self::ENDPOINT ] ) ) {
			$output[ self::ENDPOINT ] = __( 'Obchodník', 'fresh-affiliate' );
		}
		return $output;
	}

	public function endpoint_content() {
		echo do_shortcode( '[fresh_affiliate_merchant]' );
	}

	public function shortcode() {
		$this->enqueue_assets();
		ob_start();
		$this->render();
		return ob_get_clean();
	}

	private function enqueue_assets() {
		wp_enqueue_style( 'fresh-affiliate-account', FRESH_AFFILIATE_URL . 'assets/css/frontend.css', array(), FRESH_AFFILIATE_VERSION );
		wp_enqueue_style( 'fresh-affiliate-account-v3', FRESH_AFFILIATE_URL . 'assets/css/frontend-v3.css', array( 'fresh-affiliate-account' ), FRESH_AFFILIATE_VERSION );
		wp_enqueue_style( 'fresh-affiliate-merchant', FRESH_AFFILIATE_URL . 'assets/css/merchant.css', array( 'fresh-affiliate-account-v3' ), FRESH_AFFILIATE_VERSION );
		wp_enqueue_script( 'fresh-affiliate-merchant', FRESH_AFFILIATE_URL . 'assets/js/merchant.js', array(), FRESH_AFFILIATE_VERSION, true );
	}

	private function render() {
		if ( ! self::is_enabled() ) {
			echo '<div class="fa-merchant-access"><h2>' . esc_html__( 'Obchodnická sekce', 'fresh-affiliate' ) . '</h2><p>' . esc_html__( 'Obchodnický modul není na tomto webu aktivní.', 'fresh-affiliate' ) . '</p></div>';
			return;
		}
		if ( ! is_user_logged_in() ) {
			echo '<div class="fa-merchant-access"><h2>' . esc_html__( 'Obchodnická sekce', 'fresh-affiliate' ) . '</h2><p>' . esc_html__( 'Pro pokračování se přihlaste ke svému zákaznickému účtu.', 'fresh-affiliate' ) . '</p><a class="button elementor-button" href="' . esc_url( wc_get_page_permalink( 'myaccount' ) ) . '">' . esc_html__( 'Přihlásit se', 'fresh-affiliate' ) . '</a></div>';
			return;
		}

		$affiliate = Fresh_Affiliate_DB::get_affiliate_by_user( get_current_user_id() );
		if ( ! $this->is_active_merchant( $affiliate ) ) {
			$this->application( $affiliate );
			return;
		}

		$customers = $this->direct_customers( $affiliate->id );
		echo '<div class="fresh-affiliate-account fresh-affiliate-merchant" data-clear-cart="' . esc_attr( isset( $_GET['fa_merchant_order'] ) ? 'yes' : 'no' ) . '" data-currency="' . esc_attr( get_woocommerce_currency() ) . '" data-user="' . esc_attr( get_current_user_id() ) . '">';
		echo '<div class="fa-heading"><div><span class="fa-kicker">' . esc_html__( 'Fresh Affiliate', 'fresh-affiliate' ) . '</span><h2>' . esc_html__( 'Obchodnická objednávka', 'fresh-affiliate' ) . '</h2></div><span class="fa-code">' . esc_html( $affiliate->code ) . '</span></div>';
		$this->messages();
		if ( ! $customers ) {
			echo '<div class="fa-notice"><h3>' . esc_html__( 'Zatím nemáte zákazníky v lifetime struktuře', 'fresh-affiliate' ) . '</h3><p>' . esc_html__( 'Objednávku můžete vytvořit pouze zákazníkovi, který je přímo registrován pod vaším partnerským účtem.', 'fresh-affiliate' ) . '</p></div></div>';
			return;
		}
		$this->catalogue( $customers );
		$this->merchant_orders();
		echo '</div>';
	}

	private function application( $affiliate ) {
		$status = $affiliate->merchant_status ?? 'none';
		echo '<div class="fa-merchant-access"><h2>' . esc_html__( 'Staňte se obchodníkem', 'fresh-affiliate' ) . '</h2>';
		if ( 'pending' === $status ) {
			echo '<div class="woocommerce-info">' . esc_html__( 'Vaše žádost o status obchodníka čeká na schválení administrátorem.', 'fresh-affiliate' ) . '</div></div>';
			return;
		}
		if ( 'rejected' === $status ) {
			echo '<div class="woocommerce-error">' . esc_html__( 'Předchozí žádost nebyla schválena. Pokud se situace změnila, můžete ji odeslat znovu.', 'fresh-affiliate' ) . '</div>';
		}
		echo '<p>' . esc_html__( 'Obchodník může připravovat závazné objednávky pro své zákazníky evidované v lifetime struktuře. Objednávka se uloží přímo zákazníkovi a zákazník obdrží standardní souhrn e-mailem.', 'fresh-affiliate' ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="fresh_affiliate_request_merchant">';
		wp_nonce_field( 'fresh_affiliate_request_merchant' );
		echo '<button class="button elementor-button">' . esc_html__( 'Požádat o status obchodníka', 'fresh-affiliate' ) . '</button></form></div>';
	}

	private function messages() {
		if ( isset( $_GET['fa_merchant_order'] ) ) {
			$order_id = absint( wp_unslash( $_GET['fa_merchant_order'] ) );
			echo '<div class="woocommerce-message">' . wp_kses_post( sprintf( __( 'Objednávka č. %s byla závazně vytvořena a zákazníkovi byl odeslán e-mail.', 'fresh-affiliate' ), '<strong>' . esc_html( $order_id ) . '</strong>' ) ) . '</div>';
		}
		$key = 'fresh_affiliate_merchant_error_' . get_current_user_id();
		$error = get_transient( $key );
		if ( $error ) {
			delete_transient( $key );
			echo '<div class="woocommerce-error">' . esc_html( $error ) . '</div>';
		}
	}

	private function catalogue( $customers ) {
		$search = isset( $_GET['fa_msearch'] ) ? sanitize_text_field( wp_unslash( $_GET['fa_msearch'] ) ) : '';
		$category = isset( $_GET['fa_mcategory'] ) ? sanitize_title( wp_unslash( $_GET['fa_mcategory'] ) ) : '';
		$paged = max( 1, absint( wp_unslash( $_GET['fa_mpage'] ?? 1 ) ) );
		$args = array(
			'post_type'      => 'product',
			'post_status'    => 'publish',
			'posts_per_page' => 40,
			'paged'          => $paged,
			'fields'         => 'ids',
			'orderby'        => array( 'menu_order' => 'ASC', 'title' => 'ASC' ),
		);
		$search_filter = null;
		if ( $search ) {
			global $wpdb;
			$args['fresh_affiliate_merchant_search'] = 1;
			$search_filter = static function ( $sql, $wp_query ) use ( $search, $wpdb ) {
				if ( ! $wp_query->get( 'fresh_affiliate_merchant_search' ) ) {
					return $sql;
				}
				$like = '%' . $wpdb->esc_like( $search ) . '%';
				return $wpdb->prepare(
					" AND ({$wpdb->posts}.post_title LIKE %s OR EXISTS (SELECT 1 FROM {$wpdb->postmeta} fa_sku WHERE fa_sku.post_id = {$wpdb->posts}.ID AND fa_sku.meta_key = '_sku' AND fa_sku.meta_value LIKE %s))",
					$like,
					$like
				);
			};
			add_filter( 'posts_search', $search_filter, 10, 2 );
		}
		if ( $category ) {
			$args['tax_query'] = array( array( 'taxonomy' => 'product_cat', 'field' => 'slug', 'terms' => $category ) );
		}
		$query = new WP_Query( $args );
		if ( $search_filter ) {
			remove_filter( 'posts_search', $search_filter, 10 );
		}
		$categories = get_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => true ) );

		$this->order_form( $customers );
		echo '<div class="fa-merchant-cart-dock" hidden><span class="fa-merchant-cart-dock-text"></span><a class="button" href="#fa-merchant-order">' . esc_html__( 'Zobrazit objednávku', 'fresh-affiliate' ) . '</a></div>';

		echo '<section class="fa-section fa-merchant-catalogue"><div class="fa-section-head"><div><h3>' . esc_html__( 'Katalog produktů', 'fresh-affiliate' ) . '</h3><p>' . esc_html__( 'Vyhledejte produkt, zvolte množství a přidejte jej do objednávky.', 'fresh-affiliate' ) . '</p></div></div>';
		echo '<form class="fa-merchant-filter" method="get"><label><span class="screen-reader-text">' . esc_html__( 'Hledat produkt', 'fresh-affiliate' ) . '</span><input type="search" name="fa_msearch" value="' . esc_attr( $search ) . '" placeholder="' . esc_attr__( 'Název nebo SKU…', 'fresh-affiliate' ) . '"></label><label><span class="screen-reader-text">' . esc_html__( 'Kategorie', 'fresh-affiliate' ) . '</span><select name="fa_mcategory"><option value="">' . esc_html__( 'Všechny kategorie', 'fresh-affiliate' ) . '</option>';
		foreach ( is_wp_error( $categories ) ? array() : $categories as $term ) {
			echo '<option value="' . esc_attr( $term->slug ) . '" ' . selected( $category, $term->slug, false ) . '>' . esc_html( $term->name ) . '</option>';
		}
		echo '</select></label><button class="button">' . esc_html__( 'Vyhledat', 'fresh-affiliate' ) . '</button>';
		if ( $search || $category ) {
			echo '<a class="fa-merchant-filter-reset" href="' . esc_url( remove_query_arg( array( 'fa_msearch', 'fa_mcategory', 'fa_mpage' ) ) ) . '">' . esc_html__( 'Zrušit filtr', 'fresh-affiliate' ) . '</a>';
		}
		echo '</form><div class="fa-merchant-result-count">' . esc_html( sprintf( _n( 'Nalezen %d produkt', 'Nalezeno %d produktů', $query->found_posts, 'fresh-affiliate' ), $query->found_posts ) ) . '</div><div class="fa-merchant-list">';
		$visible = 0;
		foreach ( $query->posts as $product_id ) {
			$product = wc_get_product( $product_id );
			if ( ! $product || $product->is_type( 'external' ) ) { continue; }
			if ( $this->product_card( $product ) ) { ++$visible; }
		}
		if ( ! $visible ) {
			echo '<p class="fa-empty">' . esc_html__( 'Pro zadaný filtr nebyly nalezeny dostupné produkty.', 'fresh-affiliate' ) . '</p>';
		}
		echo '</div>';
		if ( $query->max_num_pages > 1 ) {
			$big = 999999999;
			$base = str_replace( (string) $big, '%#%', add_query_arg( 'fa_mpage', $big ) );
			echo '<nav class="fa-merchant-pagination">' . wp_kses_post( paginate_links( array( 'base' => $base, 'current' => $paged, 'total' => $query->max_num_pages, 'type' => 'list' ) ) ) . '</nav>';
		}
		echo '</section>';
	}

	private function order_form( $customers ) {
		echo '<aside class="fa-merchant-cart" id="fa-merchant-order"><div class="fa-merchant-cart-content"><h3>' . esc_html__( 'Připravovaná objednávka', 'fresh-affiliate' ) . '</h3><div class="fa-merchant-cart-items"><p class="fa-empty">' . esc_html__( 'Košík je zatím prázdný.', 'fresh-affiliate' ) . '</p></div><div class="fa-merchant-cart-total"></div></div>';
		echo '<form class="fa-merchant-order-form" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="fresh_affiliate_create_merchant_order"><input type="hidden" name="merchant_cart" value="">';
		wp_nonce_field( 'fresh_affiliate_create_merchant_order' );
		echo '<label><strong>' . esc_html__( 'Zákazník z vaší lifetime struktury', 'fresh-affiliate' ) . '</strong><select name="lifetime_customer_id" required><option value="">' . esc_html__( 'Vyberte zákazníka', 'fresh-affiliate' ) . '</option>';
		foreach ( $customers as $item ) {
			echo '<option value="' . esc_attr( $item['lifetime']->id ) . '" data-address="' . esc_attr( $item['address'] ) . '">' . esc_html( $item['label'] ) . '</option>';
		}
		echo '</select></label><p class="fa-merchant-address">' . esc_html__( 'Fakturační údaje se načtou z účtu zákazníka a obchodník je nemůže měnit.', 'fresh-affiliate' ) . '</p>';
		echo '<p class="fa-merchant-binding"><strong>' . esc_html__( 'Objednávka je závazná.', 'fresh-affiliate' ) . '</strong> ' . esc_html__( 'Zákazník obdrží souhrn objednávky a údaje k zálohové platbě převodem.', 'fresh-affiliate' ) . '</p>';
		echo '<button class="button elementor-button fa-merchant-submit" disabled>' . esc_html__( 'Závazně vytvořit objednávku', 'fresh-affiliate' ) . '</button></form></aside>';
	}

	private function product_card( $product ) {
		$variations = array();
		if ( $product->is_type( 'variable' ) ) {
			foreach ( $product->get_children() as $variation_id ) {
				$variation = wc_get_product( $variation_id );
				if ( $variation && $variation->is_purchasable() && $variation->is_in_stock() ) {
					$variations[] = $variation;
				}
			}
			if ( ! $variations ) { return false; }
		} elseif ( ! $product->is_purchasable() || ! $product->is_in_stock() ) {
			return false;
		}

		echo '<article class="fa-merchant-product" data-product-id="' . esc_attr( $product->get_id() ) . '" data-name="' . esc_attr( $product->get_name() ) . '" data-price="' . esc_attr( wc_get_price_to_display( $product ) ) . '">';
		echo '<div class="fa-merchant-product-image">' . $product->get_image( 'woocommerce_thumbnail' ) . '</div><div class="fa-merchant-product-content"><div class="fa-merchant-product-info"><h4>' . esc_html( $product->get_name() ) . '</h4>';
		if ( $product->get_sku() ) {
			echo '<span class="fa-merchant-sku">' . esc_html( sprintf( __( 'SKU: %s', 'fresh-affiliate' ), $product->get_sku() ) ) . '</span>';
		}
		echo '<div class="fa-merchant-price">' . wp_kses_post( $product->get_price_html() ) . '</div></div><div class="fa-merchant-product-controls">';
		if ( $variations ) {
			echo '<select class="fa-merchant-variation"><option value="">' . esc_html__( 'Vyberte variantu', 'fresh-affiliate' ) . '</option>';
			foreach ( $variations as $variation ) {
				$label = wc_get_formatted_variation( $variation, true, false, true );
				echo '<option value="' . esc_attr( $variation->get_id() ) . '" data-name="' . esc_attr( $product->get_name() . ' – ' . wp_strip_all_tags( $label ) ) . '" data-price="' . esc_attr( wc_get_price_to_display( $variation ) ) . '">' . esc_html( wp_strip_all_tags( $label ) . ' — ' . wp_strip_all_tags( wc_price( wc_get_price_to_display( $variation ) ) ) ) . '</option>';
			}
			echo '</select>';
		}
		echo '<div class="fa-merchant-add"><input class="fa-merchant-qty" type="number" min="1" max="99" step="1" value="1" aria-label="' . esc_attr__( 'Množství', 'fresh-affiliate' ) . '"><button type="button" class="button fa-merchant-add-button">' . esc_html__( 'Přidat', 'fresh-affiliate' ) . '</button></div></div></div></article>';
		return true;
	}

	private function direct_customers( $merchant_id ) {
		global $wpdb;
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM ' . Fresh_Affiliate_DB::table( 'lifetime_customers' ) . ' WHERE affiliate_id = %d ORDER BY created_at DESC LIMIT 500',
				absint( $merchant_id )
			)
		);
		$result = array();
		foreach ( $rows as $row ) {
			$user = $row->customer_user_id ? get_userdata( absint( $row->customer_user_id ) ) : false;
			if ( ! $user && is_email( $row->customer_email ) ) {
				$user = get_user_by( 'email', $row->customer_email );
			}
			if ( ! $user ) { continue; }
			$customer = new WC_Customer( $user->ID );
			$name = trim( $customer->get_billing_first_name() . ' ' . $customer->get_billing_last_name() );
			if ( ! $name ) { $name = $user->display_name; }
			$address = array_filter( array( $customer->get_billing_address_1(), $customer->get_billing_address_2(), $customer->get_billing_postcode(), $customer->get_billing_city(), $customer->get_billing_country() ) );
			$result[] = array(
				'lifetime' => $row,
				'label'    => $name . ' — ' . $user->user_email,
				'address'  => implode( ', ', $address ),
			);
		}
		return $result;
	}

	public function request_merchant() {
		if ( ! is_user_logged_in() ) {
			wp_safe_redirect( wc_get_page_permalink( 'myaccount' ) );
			exit;
		}
		if ( ! self::is_enabled() ) {
			wp_die( esc_html__( 'Obchodnický modul není na tomto webu aktivní.', 'fresh-affiliate' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'fresh_affiliate_request_merchant' );
		$affiliate = Fresh_Affiliate_DB::get_affiliate_by_user( get_current_user_id() );
		if ( ! $affiliate ) {
			$affiliate = Fresh_Affiliate_DB::create_affiliate( get_current_user_id() );
		}
		if ( ! is_wp_error( $affiliate ) ) {
			global $wpdb;
			$wpdb->update( Fresh_Affiliate_DB::table( 'affiliates' ), array( 'merchant_status' => 'pending', 'updated_at' => current_time( 'mysql', true ) ), array( 'id' => $affiliate->id ), array( '%s', '%s' ), array( '%d' ) );
		}
		$url = wp_get_referer();
		$url = wp_validate_redirect( $url, wc_get_account_endpoint_url( 'fresh-affiliate' ) );
		wp_safe_redirect( $url );
		exit;
	}

	public function create_order() {
		if ( ! is_user_logged_in() ) {
			wp_safe_redirect( wc_get_page_permalink( 'myaccount' ) );
			exit;
		}
		check_admin_referer( 'fresh_affiliate_create_merchant_order' );
		if ( ! self::is_enabled() ) {
			$this->order_error( __( 'Obchodnický modul není na tomto webu aktivní.', 'fresh-affiliate' ) );
		}
		$merchant = Fresh_Affiliate_DB::get_affiliate_by_user( get_current_user_id() );
		if ( ! $this->is_active_merchant( $merchant ) ) {
			$this->order_error( __( 'Nemáte aktivní oprávnění obchodníka.', 'fresh-affiliate' ) );
		}

		$lifetime_customer_id = absint( wp_unslash( $_POST['lifetime_customer_id'] ?? 0 ) );
		global $wpdb;
		$lifetime = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM ' . Fresh_Affiliate_DB::table( 'lifetime_customers' ) . ' WHERE id = %d AND affiliate_id = %d LIMIT 1',
				$lifetime_customer_id,
				absint( $merchant->id )
			)
		);
		if ( ! $lifetime ) {
			$this->order_error( __( 'Vybraný zákazník nepatří do vaší lifetime struktury.', 'fresh-affiliate' ) );
		}
		$customer_user = $lifetime->customer_user_id ? get_userdata( absint( $lifetime->customer_user_id ) ) : false;
		if ( ! $customer_user && is_email( $lifetime->customer_email ) ) {
			$customer_user = get_user_by( 'email', $lifetime->customer_email );
		}
		if ( ! $customer_user ) {
			$this->order_error( __( 'Zákaznický účet již neexistuje.', 'fresh-affiliate' ) );
		}
		$payload = isset( $_POST['merchant_cart'] ) ? wp_unslash( $_POST['merchant_cart'] ) : '';
		$cart = json_decode( $payload, true );
		if ( ! is_array( $cart ) || ! $cart || count( $cart ) > 100 ) {
			$this->order_error( __( 'Objednávka neobsahuje platné produkty.', 'fresh-affiliate' ) );
		}

		$customer = new WC_Customer( $customer_user->ID );
		if ( ! is_email( $customer->get_billing_email() ?: $customer_user->user_email ) ) {
			$this->order_error( __( 'Zákazník nemá uložený platný fakturační e-mail.', 'fresh-affiliate' ) );
		}

		$order = wc_create_order( array( 'customer_id' => $customer_user->ID, 'created_via' => 'fresh-affiliate-merchant' ) );
		if ( is_wp_error( $order ) ) {
			$this->order_error( __( 'WooCommerce objednávku nedokázal vytvořit.', 'fresh-affiliate' ) );
		}

		try {
			$added = 0;
			foreach ( $cart as $line ) {
				$product_id = absint( $line['id'] ?? 0 );
				$quantity = min( 99, max( 1, absint( $line['qty'] ?? 1 ) ) );
				$product = wc_get_product( $product_id );
				$parent = $product && $product->is_type( 'variation' ) ? wc_get_product( $product->get_parent_id() ) : $product;
				if ( ! $product || ! $parent || 'publish' !== $parent->get_status() || ! $product->is_purchasable() || ! $product->is_in_stock() || ! $product->has_enough_stock( $quantity ) ) {
					throw new Exception( __( 'Jeden z produktů již není dostupný v požadovaném množství.', 'fresh-affiliate' ) );
				}
				$order->add_product( $product, $quantity );
				++$added;
			}
			if ( ! $added ) {
				throw new Exception( __( 'Objednávka je prázdná.', 'fresh-affiliate' ) );
			}

			$order->set_address( $this->customer_address( $customer, 'billing', $customer_user->user_email ), 'billing' );
			$order->set_address( $this->customer_address( $customer, 'shipping' ), 'shipping' );
			$shipping = $this->add_shipping( $order, $customer );
			if ( is_wp_error( $shipping ) ) {
				throw new Exception( $shipping->get_error_message() );
			}

			$gateways = WC()->payment_gateways()->payment_gateways();
			$gateway = $gateways[ self::GATEWAY_ID ] ?? new Fresh_Affiliate_Advance_Gateway();
			$order->set_payment_method( $gateway );
			$merchant_user = wp_get_current_user();
			$merchant_name = $merchant_user->display_name ?: $merchant_user->user_login;
			$order->update_meta_data( '_fresh_affiliate_merchant_user_id', get_current_user_id() );
			$order->update_meta_data( '_fresh_affiliate_merchant_affiliate_id', $merchant->id );
			$order->update_meta_data( '_fresh_affiliate_merchant_name', $merchant_name );
			$order->update_meta_data( '_fresh_affiliate_merchant_order', 'yes' );
			$order->calculate_totals( true );
			$order->save();
			global $wpdb;
			$indexed = $wpdb->replace(
				Fresh_Affiliate_DB::table( 'merchant_orders' ),
				array( 'order_id' => $order->get_id(), 'merchant_affiliate_id' => $merchant->id, 'merchant_user_id' => get_current_user_id(), 'customer_user_id' => $customer_user->ID, 'created_at' => current_time( 'mysql', true ) ),
				array( '%d', '%d', '%d', '%d', '%s' )
			);
			if ( false === $indexed ) {
				throw new Exception( __( 'Objednávku se nepodařilo zapsat do obchodnického archivu.', 'fresh-affiliate' ) );
			}
			$order->add_order_note( sprintf( __( 'Závaznou objednávku za zákazníka vytvořil obchodník %1$s (uživatel #%2$d, partner #%3$d). Fakturační údaje byly převzaty beze změny ze zákaznického účtu.', 'fresh-affiliate' ), $merchant_name, get_current_user_id(), $merchant->id ) );
			Fresh_Affiliate_Plugin::instance()->woocommerce->process_order( $order );
			$order->update_status( 'on-hold', __( 'Čeká na zálohovou platbu převodem.', 'fresh-affiliate' ), true );
		} catch ( Exception $exception ) {
			global $wpdb;
			$wpdb->delete( Fresh_Affiliate_DB::table( 'merchant_orders' ), array( 'order_id' => $order->get_id() ), array( '%d' ) );
			$wpdb->delete( Fresh_Affiliate_DB::table( 'referrals' ), array( 'order_id' => $order->get_id() ), array( '%d' ) );
			$order->delete( true );
			$this->order_error( $exception->getMessage() );
		}

		$this->redirect_order_page( array( 'fa_merchant_order' => $order->get_id() ) );
	}

	private function customer_address( WC_Customer $customer, $type, $fallback_email = '' ) {
		$prefix = 'get_' . $type . '_';
		$fields = 'billing' === $type ? array( 'first_name', 'last_name', 'company', 'address_1', 'address_2', 'city', 'state', 'postcode', 'country', 'phone', 'email' ) : array( 'first_name', 'last_name', 'company', 'address_1', 'address_2', 'city', 'state', 'postcode', 'country', 'phone' );
		$address = array();
		foreach ( $fields as $field ) {
			$method = $prefix . $field;
			if ( is_callable( array( $customer, $method ) ) ) {
				$address[ $field ] = $customer->{$method}();
			}
			if ( 'shipping' === $type && empty( $address[ $field ] ) ) {
				$fallback_method = 'get_billing_' . $field;
				if ( is_callable( array( $customer, $fallback_method ) ) ) {
					$address[ $field ] = $customer->{$fallback_method}();
				}
			}
		}
		if ( 'billing' === $type && empty( $address['email'] ) ) { $address['email'] = $fallback_email; }
		return $address;
	}

	private function add_shipping( WC_Order $order, WC_Customer $customer ) {
		$contents = array();
		$cost = 0;
		$needs_shipping = false;
		foreach ( $order->get_items( 'line_item' ) as $item_id => $item ) {
			$product = $item->get_product();
			if ( ! $product ) { continue; }
			$needs_shipping = $needs_shipping || $product->needs_shipping();
			$cost += (float) $item->get_subtotal();
			$contents[ $item_id ] = array(
				'key'          => (string) $item_id,
				'product_id'   => $product->get_parent_id() ?: $product->get_id(),
				'variation_id' => $product->is_type( 'variation' ) ? $product->get_id() : 0,
				'variation'    => $product->is_type( 'variation' ) ? $product->get_variation_attributes() : array(),
				'quantity'     => $item->get_quantity(),
				'data'         => $product,
				'line_total'   => $item->get_total(),
				'line_tax'     => $item->get_total_tax(),
				'line_subtotal'=> $item->get_subtotal(),
				'line_subtotal_tax' => $item->get_subtotal_tax(),
			);
		}
		if ( ! $needs_shipping ) { return true; }

		$destination = array(
			'country'   => $customer->get_shipping_country() ?: $customer->get_billing_country(),
			'state'     => $customer->get_shipping_state() ?: $customer->get_billing_state(),
			'postcode'  => $customer->get_shipping_postcode() ?: $customer->get_billing_postcode(),
			'city'      => $customer->get_shipping_city() ?: $customer->get_billing_city(),
			'address'   => $customer->get_shipping_address_1() ?: $customer->get_billing_address_1(),
			'address_1' => $customer->get_shipping_address_1() ?: $customer->get_billing_address_1(),
			'address_2' => $customer->get_shipping_address_2() ?: $customer->get_billing_address_2(),
		);
		$package = array( 'contents' => $contents, 'contents_cost' => $cost, 'applied_coupons' => array(), 'user' => array( 'ID' => $customer->get_id() ), 'destination' => $destination );
		$package = WC()->shipping()->calculate_shipping_for_package( $package );
		$rates = isset( $package['rates'] ) ? $package['rates'] : array();
		if ( ! $rates ) {
			return new WP_Error( 'shipping_unavailable', __( 'Pro doručovací adresu zákazníka není dostupný žádný způsob dopravy. Objednávka nebyla vytvořena.', 'fresh-affiliate' ) );
		}
		$rate = reset( $rates );
		$item = new WC_Order_Item_Shipping();
		$item->set_method_title( $rate->get_label() );
		$item->set_method_id( $rate->get_method_id() );
		$item->set_instance_id( $rate->get_instance_id() );
		$item->set_total( $rate->get_cost() );
		$item->set_taxes( array( 'total' => $rate->get_taxes() ) );
		$order->add_item( $item );
		return true;
	}

	private function merchant_orders() {
		global $wpdb;
		$order_ids = $wpdb->get_col( $wpdb->prepare( 'SELECT order_id FROM ' . Fresh_Affiliate_DB::table( 'merchant_orders' ) . ' WHERE merchant_user_id = %d ORDER BY created_at DESC LIMIT 20', get_current_user_id() ) );
		$orders = array_filter( array_map( 'wc_get_order', array_map( 'absint', $order_ids ) ) );
		echo '<section class="fa-section"><h3>' . esc_html__( 'Objednávky vytvořené obchodníkem', 'fresh-affiliate' ) . '</h3>';
		if ( ! $orders ) {
			echo '<p class="fa-empty">' . esc_html__( 'Zatím jste nevytvořili žádnou objednávku.', 'fresh-affiliate' ) . '</p></section>';
			return;
		}
		echo '<div class="fa-table-wrap"><table class="fa-table"><thead><tr><th>' . esc_html__( 'Objednávka', 'fresh-affiliate' ) . '</th><th>' . esc_html__( 'Zákazník', 'fresh-affiliate' ) . '</th><th>' . esc_html__( 'Datum', 'fresh-affiliate' ) . '</th><th>' . esc_html__( 'Celkem', 'fresh-affiliate' ) . '</th><th>' . esc_html__( 'Stav', 'fresh-affiliate' ) . '</th></tr></thead><tbody>';
		foreach ( $orders as $order ) {
			echo '<tr><td>#' . esc_html( $order->get_order_number() ) . '</td><td>' . esc_html( trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() ) ) . '</td><td>' . esc_html( wc_format_datetime( $order->get_date_created() ) ) . '</td><td>' . wp_kses_post( $order->get_formatted_order_total() ) . '</td><td>' . esc_html( wc_get_order_status_name( $order->get_status() ) ) . '</td></tr>';
		}
		echo '</tbody></table></div></section>';
	}

	public function email_order_information( $order, $sent_to_admin, $plain_text = false, $email = null ) {
		if ( $sent_to_admin || ! $order instanceof WC_Order || 'yes' !== $order->get_meta( '_fresh_affiliate_merchant_order', true ) ) { return; }
		$name = $order->get_meta( '_fresh_affiliate_merchant_name', true );
		$text = sprintf( __( 'Tuto objednávku pro vás připravil obchodník %s. V případě jakékoliv nepřesnosti nás kontaktujte. Objednávku můžeme upravit, stornovat a založit novou.', 'fresh-affiliate' ), $name );
		if ( $plain_text ) {
			echo "\n" . wp_strip_all_tags( $text ) . "\n";
		} else {
			echo '<section class="fresh-affiliate-merchant-email"><h2>' . esc_html__( 'Informace k objednávce', 'fresh-affiliate' ) . '</h2><p>' . esc_html( $text ) . '</p></section>';
		}
	}

	public function customer_order_information( $order ) {
		if ( $order instanceof WC_Order && 'yes' === $order->get_meta( '_fresh_affiliate_merchant_order', true ) ) {
			echo '<section class="fresh-affiliate-merchant-order-info"><h2>' . esc_html__( 'Objednávku připravil obchodník', 'fresh-affiliate' ) . '</h2><p>' . esc_html( sprintf( __( 'Tuto objednávku pro vás připravil obchodník %s. V případě nepřesnosti nás kontaktujte; objednávku můžeme upravit nebo stornovat a založit novou.', 'fresh-affiliate' ), $order->get_meta( '_fresh_affiliate_merchant_name', true ) ) ) . '</p></section>';
		}
	}

	public function admin_order_information( $order ) {
		if ( $order instanceof WC_Order && 'yes' === $order->get_meta( '_fresh_affiliate_merchant_order', true ) ) {
			echo '<p><strong>' . esc_html__( 'Objednávku vytvořil obchodník:', 'fresh-affiliate' ) . '</strong><br>' . esc_html( $order->get_meta( '_fresh_affiliate_merchant_name', true ) ) . ' (#' . esc_html( $order->get_meta( '_fresh_affiliate_merchant_user_id', true ) ) . ')</p>';
		}
	}

	private function is_active_merchant( $affiliate ) {
		// Portal UI remains independently switchable. Merchant entitlement itself is
		// exposed through fresh_affiliate_user_is_merchant() for integrations.
		return self::is_enabled() && $affiliate && 'active' === (string) $affiliate->status && 'active' === (string) ( $affiliate->merchant_status ?? 'none' );
	}

	public static function is_enabled() {
		return 'yes' === Fresh_Affiliate_DB::settings()['merchant_enabled'];
	}

	private function order_error( $message ) {
		set_transient( 'fresh_affiliate_merchant_error_' . get_current_user_id(), sanitize_text_field( $message ), MINUTE_IN_SECONDS );
		$this->redirect_order_page();
	}

	private function redirect_order_page( $args = array() ) {
		$url = wp_get_referer();
		if ( ! $url || false !== strpos( $url, 'admin-post.php' ) ) {
			$url = wc_get_account_endpoint_url( self::ENDPOINT );
		}
		$url = wp_validate_redirect( $url, wc_get_account_endpoint_url( self::ENDPOINT ) );
		wp_safe_redirect( add_query_arg( $args, $url ) );
		exit;
	}
}
