<?php
/**
 * Abstract for all plugin emails
 *
 * @author YITH <plugins@yithemes.com>
 * @package YITH\Stripe\Classes\Emails
 */

if ( ! class_exists( 'YITH_WCACT_Auction_Email' ) ) {
	/**
	 * YITH_WCACT_Auction_Email class
	 */
	abstract class YITH_WCACT_Auction_Email extends WC_Email {

		/**
		 * Constructor.
		 */
		public function __construct() {
			parent::__construct();

			$this->email_type = 'html';
		}

		/**
		 * Check if the request is for the email preview
		 */
		protected function is_email_preview() {
			return has_filter( 'woocommerce_is_email_preview' );
		}

		/**
		 * Get dummy auction data
		 *
		 * @return array
		 */
		protected function get_dummy_auction_data() {
			$product = $this->get_dummy_product();

			return array(
				'user_email'           => 'johndoe@test.com',
				'user_name'            => 'johndoe',
				'user'                 => $this->get_dummy_user(),
				'user_id'              => false,
				'product_name'         => $product->get_title(),
				'product'              => $product,
				'product_id'           => $product->get_id(),
				'url_product'          => '',
				'max_bidder'           => $this->get_dummy_max_bidder_data(),
				'reschedule_options'   => get_option( 'ywcact_settings_reschedule_auction_not_paid', array() ),
				'pay_now_button_label' => __( 'Pay order', 'yith-auctions-for-woocommerce' ),
				'url_redirect'         => '',
				'gateway_response'     => array(
					'action' => '',
				),
				'args'                 => array(
					'bid'     => 25,
					'date'    => gmdate( 'now' ),
					'user_id' => 1,
				),
			);
		}

		/**
		 * Get a dummy product.
		 *
		 * @return WC_Product_Auction_Premium
		 */
		protected function get_dummy_product() {
			$product = new WC_Product_Auction_Premium();

			$product->set_id( 62345 );
			$product->set_name( __( 'Dummy Auction', 'woocommerce' ) );
			$product->set_price( 25 );
			$product->set_auction_sealed( false );

			return $product;
		}

		/**
		 * Get dummy user
		 *
		 * @return WP_User
		 */
		protected function get_dummy_user() {
			$user = new WP_User( 85746 );

			return $user;
		}

		/**
		 * Get dummy max bidder data
		 *
		 * @return stdClass
		 */
		protected function get_dummy_max_bidder_data() {
			$max_bidder = new stdClass();

			$max_bidder->user_id    = 85746;
			$max_bidder->auction_id = 62345;
			$max_bidder->bid        = 20;

			return $max_bidder;
		}
	}
}
