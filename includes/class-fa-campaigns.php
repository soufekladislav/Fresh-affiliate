<?php
defined( 'ABSPATH' ) || exit;

final class Fresh_Affiliate_Campaigns {
	public function __construct() {
		add_action( 'admin_post_fresh_affiliate_save_campaign', array( $this, 'save' ) );
	}

	public static function active() {
		global $wpdb;
		$now = current_time( 'mysql', true );
		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM " . Fresh_Affiliate_DB::table( 'campaigns' ) . " WHERE status = 'active' AND (starts_at IS NULL OR starts_at <= %s) AND (ends_at IS NULL OR ends_at >= %s) ORDER BY created_at DESC",
				$now,
				$now
			)
		);
	}

	public static function referral_url( $campaign, $affiliate ) {
		return Fresh_Affiliate_Tracker::referral_url( $affiliate, $campaign->target_url, $campaign->slug );
	}

	public static function embed_code( $campaign, $affiliate ) {
		$url = self::referral_url( $campaign, $affiliate );
		$image = $campaign->image_id ? wp_get_attachment_image_url( $campaign->image_id, 'large' ) : '';
		if ( $image ) {
			return '<a href="' . esc_url( $url ) . '" target="_blank" rel="noopener sponsored"><img src="' . esc_url( $image ) . '" alt="' . esc_attr( $campaign->name ) . '" style="max-width:100%;height:auto"></a>';
		}
		return '<a href="' . esc_url( $url ) . '" target="_blank" rel="noopener sponsored">' . esc_html( $campaign->button_text ? $campaign->button_text : $campaign->name ) . '</a>';
	}

	public function save() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Nemáte oprávnění.', 'fresh-affiliate' ) );
		}
		$id = absint( wp_unslash( $_POST['campaign_id'] ?? 0 ) );
		check_admin_referer( 'fresh_affiliate_save_campaign_' . $id );
		global $wpdb;
		$table = Fresh_Affiliate_DB::table( 'campaigns' );
		$name = sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) );
		$target = esc_url_raw( wp_unslash( $_POST['target_url'] ?? '' ) );
		$target = wp_validate_redirect( $target, '' );
		if ( ! $name || ! $target || strtolower( (string) wp_parse_url( $target, PHP_URL_HOST ) ) !== strtolower( (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ) ) ) {
			wp_safe_redirect( add_query_arg( 'campaign_error', 'invalid', admin_url( 'admin.php?page=fresh-affiliate-campaigns' ) ) );
			exit;
		}
		$existing = $id ? $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ) ) : false;
		$requested_slug = sanitize_title( wp_unslash( $_POST['slug'] ?? '' ) );
		$slug = $requested_slug ? substr( $requested_slug, 0, 90 ) : ( $existing ? $existing->slug : substr( sanitize_title( $name ), 0, 90 ) );
		if ( ! $slug ) { $slug = 'kampan'; }
		$base = $slug;
		$counter = 2;
		while ( $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE slug = %s AND id != %d", $slug, $id ) ) ) {
			$slug = substr( $base, 0, 84 ) . '-' . $counter;
			++$counter;
		}
		$starts_at = $this->date_to_gmt( $_POST['starts_at'] ?? '' );
		$ends_at = $this->date_to_gmt( $_POST['ends_at'] ?? '' );
		if ( $starts_at && $ends_at && strtotime( $ends_at ) < strtotime( $starts_at ) ) {
			wp_safe_redirect( add_query_arg( 'campaign_error', 'dates', admin_url( 'admin.php?page=fresh-affiliate-campaigns' ) ) );
			exit;
		}
		$image_id = absint( wp_unslash( $_POST['image_id'] ?? 0 ) );
		if ( $image_id && 'attachment' !== get_post_type( $image_id ) ) { $image_id = 0; }
		$data = array(
			'name'        => $name,
			'slug'        => $slug,
			'description' => sanitize_textarea_field( wp_unslash( $_POST['description'] ?? '' ) ),
			'target_url'  => $target,
			'image_id'    => $image_id,
			'button_text' => sanitize_text_field( wp_unslash( $_POST['button_text'] ?? '' ) ),
			'status'      => isset( $_POST['status'] ) && 'inactive' === wp_unslash( $_POST['status'] ) ? 'inactive' : 'active',
			'starts_at'   => $starts_at,
			'ends_at'     => $ends_at,
			'updated_at'  => current_time( 'mysql', true ),
		);
		$formats = array( '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%s', '%s', '%s' );
		if ( $existing ) {
			$wpdb->update( $table, $data, array( 'id' => $id ), $formats, array( '%d' ) );
		} else {
			$data['created_at'] = current_time( 'mysql', true );
			$formats[] = '%s';
			$wpdb->insert( $table, $data, $formats );
		}
		wp_safe_redirect( add_query_arg( 'updated', '1', admin_url( 'admin.php?page=fresh-affiliate-campaigns' ) ) );
		exit;
	}

	private function date_to_gmt( $value ) {
		$value = sanitize_text_field( wp_unslash( $value ) );
		if ( ! $value ) { return null; }
		$local = str_replace( 'T', ' ', $value );
		if ( false === strtotime( $local ) ) { return null; }
		return get_gmt_from_date( $local, 'Y-m-d H:i:s' );
	}
}
