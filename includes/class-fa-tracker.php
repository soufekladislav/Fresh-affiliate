<?php
defined( 'ABSPATH' ) || exit;

final class Fresh_Affiliate_Tracker {
	const COOKIE_AFFILIATE = 'fresh_affiliate_id';
	const COOKIE_VISIT     = 'fresh_affiliate_visit';
	const COOKIE_CAMPAIGN  = 'fresh_affiliate_campaign';

	public function __construct() {
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'template_redirect', array( $this, 'capture_query_fallback' ), 1 );
		add_action( 'wp_ajax_fresh_affiliate_track', array( $this, 'ajax_track' ) );
		add_action( 'wp_ajax_nopriv_fresh_affiliate_track', array( $this, 'ajax_track' ) );
	}

	public function enqueue() {
		wp_enqueue_script(
			'fresh-affiliate-tracking',
			FRESH_AFFILIATE_URL . 'assets/js/tracking.js',
			array(),
			FRESH_AFFILIATE_VERSION,
			true
		);
		$settings = Fresh_Affiliate_DB::settings();
		wp_localize_script(
			'fresh-affiliate-tracking',
			'FreshAffiliateTracking',
			array(
				'ajaxUrl'     => admin_url( 'admin-ajax.php' ),
				'referralVar' => sanitize_key( $settings['referral_var'] ),
				'nonce'       => wp_create_nonce( 'fresh_affiliate_track' ),
			)
		);
	}

	public function capture_query_fallback() {
		if ( is_admin() || wp_doing_ajax() ) {
			return;
		}
		// The OG preview URL is only a transport. Human visitors are redirected to the
		// original page, where the referral is captured once. Bots never count as visits.
		if ( isset( $_GET['fa_share'] ) && is_scalar( $_GET['fa_share'] ) && (string) $_GET['fa_share'] === '1' ) {
			return;
		}
		$settings = Fresh_Affiliate_DB::settings();
		$key = sanitize_key( $settings['referral_var'] );
		if ( empty( $_GET[ $key ] ) || ! is_scalar( $_GET[ $key ] ) ) {
			return;
		}
		$token = sanitize_text_field( wp_unslash( $_GET[ $key ] ) );
		$this->track( $token, $this->current_url(), wp_get_raw_referer(), isset( $_GET['fa_campaign'] ) ? sanitize_text_field( wp_unslash( $_GET['fa_campaign'] ) ) : '' );
	}

	public function ajax_track() {
		check_ajax_referer( 'fresh_affiliate_track', 'nonce' );
		$token = isset( $_POST['affiliate'] ) && is_scalar( $_POST['affiliate'] ) ? sanitize_text_field( wp_unslash( $_POST['affiliate'] ) ) : '';
		$url = isset( $_POST['url'] ) && is_scalar( $_POST['url'] ) ? esc_url_raw( wp_unslash( $_POST['url'] ) ) : '';
		$referrer = isset( $_POST['referrer'] ) && is_scalar( $_POST['referrer'] ) ? esc_url_raw( wp_unslash( $_POST['referrer'] ) ) : '';
		$campaign = isset( $_POST['campaign'] ) && is_scalar( $_POST['campaign'] ) ? sanitize_text_field( wp_unslash( $_POST['campaign'] ) ) : '';
		$visit_id = $this->track( $token, $url, $referrer, $campaign );
		if ( is_wp_error( $visit_id ) ) {
			wp_send_json_error( array( 'message' => $visit_id->get_error_message() ), 400 );
		}
		wp_send_json_success( array( 'visitId' => $visit_id ) );
	}

	public function track( $token, $url, $referrer = '', $campaign = '' ) {
		global $wpdb;
		if ( ! apply_filters( 'fresh_affiliate_allow_tracking', true ) ) {
			return new WP_Error( 'tracking_consent', __( 'Měření referenční návštěvy není povoleno.', 'fresh-affiliate' ) );
		}
		$affiliate = Fresh_Affiliate_DB::get_affiliate_by_token( $token );
		if ( ! $affiliate || 'active' !== $affiliate->status ) {
			return new WP_Error( 'invalid_affiliate', __( 'Neplatný nebo neaktivní partner.', 'fresh-affiliate' ) );
		}

		$current = $this->get_current_affiliate();
		$settings = Fresh_Affiliate_DB::settings();
		if ( $current && 'first' === $settings['attribution'] && absint( $current->id ) !== absint( $affiliate->id ) ) {
			return $this->get_visit_id();
		}
		if ( is_user_logged_in() ) {
			$self = Fresh_Affiliate_DB::get_affiliate_by_user( get_current_user_id() );
			if ( $self && absint( $self->id ) === absint( $affiliate->id ) ) {
				return new WP_Error( 'self_visit', __( 'Vlastní referenční návštěva se nezapočítává.', 'fresh-affiliate' ) );
			}
		}

		$url = esc_url_raw( $url ? $url : home_url( '/' ) );
		$referrer = esc_url_raw( $referrer );
		$campaign = substr( sanitize_text_field( $campaign ), 0, 100 );
		$ip_hash = $this->ip_hash();
		$recent = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT id FROM ' . Fresh_Affiliate_DB::table( 'visits' ) . ' WHERE affiliate_id = %d AND ip_hash = %s AND url = %s AND created_at >= %s ORDER BY id DESC LIMIT 1',
				$affiliate->id,
				$ip_hash,
				$url,
				gmdate( 'Y-m-d H:i:s', time() - 120 )
			)
		);

		if ( $recent ) {
			$visit_id = absint( $recent );
		} else {
			$wpdb->insert(
				Fresh_Affiliate_DB::table( 'visits' ),
				array(
					'affiliate_id' => absint( $affiliate->id ),
					'url'          => $url,
					'referrer'     => $referrer,
					'campaign'     => $campaign,
					'ip_hash'      => $ip_hash,
					'created_at'   => current_time( 'mysql', true ),
				),
				array( '%d', '%s', '%s', '%s', '%s', '%s' )
			);
			$visit_id = absint( $wpdb->insert_id );
		}

		if ( $visit_id ) {
			$this->set_tracking_cookies( $affiliate->id, $visit_id, $campaign );
		}
		return $visit_id;
	}

	public function get_current_affiliate() {
		if ( empty( $_COOKIE[ self::COOKIE_AFFILIATE ] ) || ! is_scalar( $_COOKIE[ self::COOKIE_AFFILIATE ] ) ) {
			return false;
		}
		$affiliate = Fresh_Affiliate_DB::get_affiliate( absint( wp_unslash( $_COOKIE[ self::COOKIE_AFFILIATE ] ) ) );
		return $affiliate && ! empty( $affiliate->is_partner ) && 'active' === (string) $affiliate->status ? $affiliate : false;
	}

	public function get_visit_id() {
		return empty( $_COOKIE[ self::COOKIE_VISIT ] ) || ! is_scalar( $_COOKIE[ self::COOKIE_VISIT ] ) ? 0 : absint( wp_unslash( $_COOKIE[ self::COOKIE_VISIT ] ) );
	}

	public function get_campaign() {
		return empty( $_COOKIE[ self::COOKIE_CAMPAIGN ] ) || ! is_scalar( $_COOKIE[ self::COOKIE_CAMPAIGN ] ) ? '' : sanitize_text_field( wp_unslash( $_COOKIE[ self::COOKIE_CAMPAIGN ] ) );
	}

	public static function referral_url( $affiliate, $target = '', $campaign = '' ) {
		$settings = Fresh_Affiliate_DB::settings();
		$target = $target ? esc_url_raw( $target ) : home_url( '/' );
		$args = array( sanitize_key( $settings['referral_var'] ) => $affiliate->code );
		if ( $campaign ) {
			$args['fa_campaign'] = sanitize_text_field( $campaign );
		}
		return add_query_arg( $args, $target );
	}

	private function set_tracking_cookies( $affiliate_id, $visit_id, $campaign ) {
		$settings = Fresh_Affiliate_DB::settings();
		$expires = time() + DAY_IN_SECONDS * max( 1, absint( $settings['cookie_days'] ) );
		$this->set_cookie( self::COOKIE_AFFILIATE, absint( $affiliate_id ), $expires );
		$this->set_cookie( self::COOKIE_VISIT, absint( $visit_id ), $expires );
		$this->set_cookie( self::COOKIE_CAMPAIGN, substr( sanitize_text_field( $campaign ), 0, 100 ), $expires );
		$_COOKIE[ self::COOKIE_AFFILIATE ] = (string) absint( $affiliate_id );
		$_COOKIE[ self::COOKIE_VISIT ] = (string) absint( $visit_id );
		$_COOKIE[ self::COOKIE_CAMPAIGN ] = (string) $campaign;
	}

	private function set_cookie( $name, $value, $expires ) {
		if ( headers_sent() ) {
			return;
		}
		setcookie(
			$name,
			(string) $value,
			array(
				'expires'  => $expires,
				'path'     => COOKIEPATH ? COOKIEPATH : '/',
				'domain'   => COOKIE_DOMAIN,
				'secure'   => is_ssl(),
				'httponly' => true,
				'samesite' => 'Lax',
			)
		);
	}

	private function current_url() {
		$scheme = is_ssl() ? 'https://' : 'http://';
		$host = isset( $_SERVER['HTTP_HOST'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ) ) : '';
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/';
		return esc_url_raw( $scheme . $host . $uri );
	}

	private function ip_hash() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		return hash_hmac( 'sha256', $ip, wp_salt( 'nonce' ) );
	}
}
