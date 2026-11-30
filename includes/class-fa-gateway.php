<?php
defined( 'ABSPATH' ) || exit;

/**
 * A merchant-order-only bank transfer method. It deliberately stays hidden
 * from the public checkout and reuses the bank details configured for BACS.
 */
final class Fresh_Affiliate_Advance_Gateway extends WC_Payment_Gateway {
	public function __construct() {
		$this->id = 'fresh_affiliate_advance';
		$this->method_title = __( 'Zálohová platba převodem', 'fresh-affiliate' );
		$this->method_description = __( 'Používá se pouze u závazných objednávek vytvořených obchodníkem Fresh Affiliate.', 'fresh-affiliate' );
		$this->title = __( 'Zálohová platba převodem', 'fresh-affiliate' );
		$this->description = __( 'Po vytvoření objednávky obdrží zákazník e-mailem podklady k platbě převodem.', 'fresh-affiliate' );
		$this->enabled = 'yes';
		$this->has_fields = false;
		$this->supports = array( 'products' );

		add_action( 'woocommerce_email_before_order_table', array( $this, 'email_instructions' ), 15, 4 );
	}

	public function is_available() {
		return false;
	}

	public function process_payment( $order_id ) {
		return array( 'result' => 'failure' );
	}

	public function email_instructions( $order, $sent_to_admin, $plain_text = false, $email = null ) {
		if ( $sent_to_admin || ! $order instanceof WC_Order || $this->id !== $order->get_payment_method() ) {
			return;
		}

		$settings = get_option( 'woocommerce_bacs_settings', array() );
		$instructions = ! empty( $settings['instructions'] ) ? $settings['instructions'] : __( 'Platbu odešlete na níže uvedený bankovní účet. Jako variabilní symbol použijte číslo objednávky.', 'fresh-affiliate' );
		$accounts = (array) get_option( 'woocommerce_bacs_accounts', array() );

		if ( $plain_text ) {
			echo "\n" . wp_strip_all_tags( $instructions ) . "\n";
			echo wp_strip_all_tags( sprintf( __( 'Variabilní symbol: %s', 'fresh-affiliate' ), $order->get_order_number() ) ) . "\n";
			foreach ( $accounts as $account ) {
				echo "\n" . wp_strip_all_tags( $this->account_text( $account ) ) . "\n";
			}
			return;
		}

		echo '<section class="fresh-affiliate-bank-details"><h2>' . esc_html__( 'Údaje k zálohové platbě', 'fresh-affiliate' ) . '</h2>';
		echo wp_kses_post( wpautop( wptexturize( $instructions ) ) );
		echo '<p><strong>' . esc_html__( 'Variabilní symbol:', 'fresh-affiliate' ) . '</strong> ' . esc_html( $order->get_order_number() ) . '</p>';
		foreach ( $accounts as $account ) {
			echo '<div class="fresh-affiliate-bank-account">' . wp_kses_post( nl2br( esc_html( $this->account_text( $account ) ) ) ) . '</div>';
		}
		echo '</section>';
	}

	private function account_text( $account ) {
		$labels = array(
			'account_name'   => __( 'Název účtu', 'fresh-affiliate' ),
			'bank_name'      => __( 'Banka', 'fresh-affiliate' ),
			'account_number' => __( 'Číslo účtu', 'fresh-affiliate' ),
			'sort_code'      => __( 'Kód banky', 'fresh-affiliate' ),
			'iban'           => 'IBAN',
			'bic'            => 'BIC/SWIFT',
		);
		$lines = array();
		foreach ( $labels as $key => $label ) {
			if ( ! empty( $account[ $key ] ) ) {
				$lines[] = $label . ': ' . sanitize_text_field( $account[ $key ] );
			}
		}
		return implode( "\n", $lines );
	}
}
