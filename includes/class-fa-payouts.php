<?php
defined( 'ABSPATH' ) || exit;

final class Fresh_Affiliate_Payouts {
	public function __construct() {
		add_action( 'admin_post_fresh_affiliate_request_payout', array( $this, 'request' ) );
		add_action( 'admin_post_fresh_affiliate_payout_action', array( $this, 'admin_action' ) );
		add_action( 'admin_post_fresh_affiliate_download_invoice', array( $this, 'download_invoice' ) );
	}

	public function request() {
		if ( ! is_user_logged_in() ) {
			wp_die( esc_html__( 'Nejprve se přihlaste.', 'fresh-affiliate' ) );
		}
		check_admin_referer( 'fresh_affiliate_request_payout' );
		$affiliate = Fresh_Affiliate_DB::get_affiliate_by_user( get_current_user_id() );
		$amount = round( max( 0, (float) wc_format_decimal( wp_unslash( $_POST['amount'] ?? 0 ) ) ), wc_get_price_decimals() );
		if ( ! $affiliate || 'active' !== $affiliate->status || $amount <= 0 || $amount > Fresh_Affiliate_Wallet::available( $affiliate->id ) + 0.0001 ) {
			$this->redirect_account( 'invalid_amount' );
		}
		$file = $this->store_invoice( $_FILES['invoice'] ?? array() );
		if ( is_wp_error( $file ) ) {
			$this->redirect_account( $file->get_error_code() );
		}
		global $wpdb;
		$now = current_time( 'mysql', true );
		$inserted = $wpdb->insert(
			Fresh_Affiliate_DB::table( 'payout_requests' ),
			array( 'affiliate_id' => $affiliate->id, 'amount' => $amount, 'currency' => substr( get_woocommerce_currency(), 0, 3 ), 'status' => 'pending', 'invoice_path' => $file['path'], 'invoice_name' => $file['name'], 'invoice_mime' => $file['mime'], 'user_note' => sanitize_textarea_field( wp_unslash( $_POST['note'] ?? '' ) ), 'admin_note' => '', 'created_at' => $now, 'updated_at' => $now ),
			array( '%d', '%f', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s' )
		);
		if ( ! $inserted ) {
			wp_delete_file( $file['path'] );
			$this->redirect_account( 'db_error' );
		}
		$payout_id = absint( $wpdb->insert_id );
		$transaction = Fresh_Affiliate_Wallet::reserve( $affiliate->id, $amount, 'payout', 0, $payout_id, __( 'Žádost o výplatu provizí.', 'fresh-affiliate' ) );
		if ( is_wp_error( $transaction ) ) {
			$wpdb->delete( Fresh_Affiliate_DB::table( 'payout_requests' ), array( 'id' => $payout_id ), array( '%d' ) );
			wp_delete_file( $file['path'] );
			$this->redirect_account( 'insufficient_balance' );
		}
		$this->redirect_account( 'requested' );
	}

	private function store_invoice( $file ) {
		if ( empty( $file['tmp_name'] ) || ! empty( $file['error'] ) || ! is_uploaded_file( $file['tmp_name'] ) ) {
			return new WP_Error( 'invoice_required', __( 'Přiložte daňový doklad.', 'fresh-affiliate' ) );
		}
		if ( (int) $file['size'] > 10 * MB_IN_BYTES ) {
			return new WP_Error( 'invoice_too_large', __( 'Doklad může mít nejvýše 10 MB.', 'fresh-affiliate' ) );
		}
		$allowed = array( 'pdf' => 'application/pdf', 'jpg|jpeg' => 'image/jpeg', 'png' => 'image/png' );
		$checked = wp_check_filetype_and_ext( $file['tmp_name'], sanitize_file_name( $file['name'] ), $allowed );
		if ( empty( $checked['ext'] ) || empty( $checked['type'] ) ) {
			return new WP_Error( 'invoice_type', __( 'Povolen je PDF, JPG nebo PNG.', 'fresh-affiliate' ) );
		}
		$uploads = wp_upload_dir();
		$dir = trailingslashit( $uploads['basedir'] ) . 'fresh-affiliate-private';
		if ( ! wp_mkdir_p( $dir ) ) {
			return new WP_Error( 'invoice_storage', __( 'Úložiště dokladů nelze vytvořit.', 'fresh-affiliate' ) );
		}
		$this->protect_directory( $dir );
		$name = wp_generate_uuid4() . '.' . $checked['ext'];
		$path = trailingslashit( $dir ) . $name;
		if ( ! move_uploaded_file( $file['tmp_name'], $path ) ) {
			return new WP_Error( 'invoice_storage', __( 'Doklad se nepodařilo uložit.', 'fresh-affiliate' ) );
		}
		@chmod( $path, 0640 );
		return array( 'path' => $path, 'name' => sanitize_file_name( $file['name'] ), 'mime' => $checked['type'] );
	}

	private function protect_directory( $dir ) {
		global $wp_filesystem;
		if ( ! function_exists( 'WP_Filesystem' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		WP_Filesystem();
		if ( $wp_filesystem ) {
			$wp_filesystem->put_contents( trailingslashit( $dir ) . '.htaccess', "Deny from all\n", FS_CHMOD_FILE );
			$wp_filesystem->put_contents( trailingslashit( $dir ) . 'index.php', "<?php\nhttp_response_code(404);\nexit;\n", FS_CHMOD_FILE );
			$wp_filesystem->put_contents( trailingslashit( $dir ) . 'web.config', '<configuration><system.webServer><security><authorization><remove users="*" roles="" verbs=""/><add accessType="Deny" users="*"/></authorization></security></system.webServer></configuration>', FS_CHMOD_FILE );
		}
	}

	public function admin_action() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Nemáte oprávnění.', 'fresh-affiliate' ) );
		}
		$id = absint( wp_unslash( $_POST['payout_id'] ?? 0 ) );
		check_admin_referer( 'fresh_affiliate_payout_action_' . $id );
		$status = sanitize_key( wp_unslash( $_POST['new_status'] ?? '' ) );
		if ( ! in_array( $status, array( 'approved', 'paid', 'rejected' ), true ) ) {
			wp_die( esc_html__( 'Neplatný stav.', 'fresh-affiliate' ) );
		}
		global $wpdb;
		$request = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . Fresh_Affiliate_DB::table( 'payout_requests' ) . ' WHERE id = %d', $id ) );
		if ( ! $request || in_array( $request->status, array( 'paid', 'rejected' ), true ) ) {
			wp_die( esc_html__( 'Žádost již nelze změnit.', 'fresh-affiliate' ) );
		}
		$tx_id = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM " . Fresh_Affiliate_DB::table( 'wallet_transactions' ) . " WHERE payout_request_id = %d AND type = 'payout'", $id ) );
		if ( 'paid' === $status ) {
			Fresh_Affiliate_Wallet::set_transaction_status( $tx_id, 'completed' );
		} elseif ( 'rejected' === $status ) {
			Fresh_Affiliate_Wallet::set_transaction_status( $tx_id, 'reversed' );
		}
		$data = array( 'status' => $status, 'admin_note' => sanitize_textarea_field( wp_unslash( $_POST['admin_note'] ?? '' ) ), 'updated_at' => current_time( 'mysql', true ) );
		$formats = array( '%s', '%s', '%s' );
		if ( in_array( $status, array( 'paid', 'rejected' ), true ) ) { $data['paid_at'] = 'paid' === $status ? current_time( 'mysql', true ) : null; $formats[] = '%s'; }
		$wpdb->update( Fresh_Affiliate_DB::table( 'payout_requests' ), $data, array( 'id' => $id ), $formats, array( '%d' ) );
		wp_safe_redirect( add_query_arg( 'updated', '1', admin_url( 'admin.php?page=fresh-affiliate-payouts' ) ) );
		exit;
	}

	public function download_invoice() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Nemáte oprávnění.', 'fresh-affiliate' ) );
		}
		$id = absint( wp_unslash( $_GET['payout_id'] ?? 0 ) );
		check_admin_referer( 'fresh_affiliate_download_invoice_' . $id );
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . Fresh_Affiliate_DB::table( 'payout_requests' ) . ' WHERE id = %d', $id ) );
		if ( ! $row || ! is_readable( $row->invoice_path ) ) {
			wp_die( esc_html__( 'Doklad nebyl nalezen.', 'fresh-affiliate' ) );
		}
		nocache_headers();
		header( 'Content-Type: ' . sanitize_mime_type( $row->invoice_mime ) );
		header( 'Content-Disposition: attachment; filename="' . rawurlencode( sanitize_file_name( $row->invoice_name ) ) . '"' );
		header( 'Content-Length: ' . filesize( $row->invoice_path ) );
		readfile( $row->invoice_path );
		exit;
	}

	private function redirect_account( $message ) {
		wp_safe_redirect( add_query_arg( 'fa_payout', sanitize_key( $message ), wc_get_account_endpoint_url( 'fresh-affiliate' ) ) );
		exit;
	}
}
