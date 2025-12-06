<?php // phpcs:ignore WordPress.NamingConventions
/**
 * YITH_Auction_Admin_Premium Class.
 *
 * @package YITH\Auctions\Includes
 */

if ( ! defined( 'YITH_WCACT_VERSION' ) ) {
	exit( 'Direct access forbidden.' );
}

/**
 * Premium Admin Class.
 *
 * @class   YITH_Auction_Admin_Premium
 * @package Yithemes
 * @since   Version 1.0.0
 * @author  YITH <plugins@yithemes.com>
 */

if ( ! class_exists( 'YITH_Auction_Admin_Premium' ) ) {
	/**
	 * Class YITH_Auction_Admin_Premium
	 */
	class YITH_Auction_Admin_Premium extends YITH_Auction_Admin {

		/**
		 * Construct
		 *
		 * @since  1.0
		 */
		public function __construct() {
			/* === Register Panel Settings === */
			$this->show_premium_landing = false;

			// Tab panels.
			add_action( 'yith_wcact_tab_panel_general', array( $this, 'print_acution_tab' ), 10, 3 );
			add_action( 'yith_wcact_tab_panel_prices', array( $this, 'print_acution_tab' ), 10, 3 );
			add_action( 'yith_wcact_tab_panel_extras', array( $this, 'print_acution_tab' ), 10, 3 );
			add_action( 'yith_wcact_tab_panel_status', array( $this, 'print_acution_tab' ), 10, 3 );

			// Save data products.
			add_action( 'woocommerce_admin_process_product_object', array( $this, 'set_product_meta_before_saving' ) );
			add_action( 'woocommerce_process_product_meta_' . self::$prod_type, array( $this, 'save_auction_data' ) );

			add_action( 'pre_get_posts', array( $this, 'auction_orderby' ) );

			add_action( 'pre_get_posts', array( $this, 'filter_by_auction_status' ) );

			add_action( 'add_meta_boxes', array( $this, 'admin_list_bid' ), 30 );

			/*Duplicate products*/
			add_action( 'woocommerce_product_duplicate', array( $this, 'duplicate_products' ), 10, 2 );

			// Profile Screen Update methods.
			add_action( 'show_user_profile', array( $this, 'render_auction_extra_fields' ), 20 );
			add_action( 'edit_user_profile', array( $this, 'render_auction_extra_fields' ), 20 );
			add_action( 'personal_options_update', array( $this, 'save_auction_extra_fields' ) );
			add_action( 'edit_user_profile_update', array( $this, 'save_auction_extra_fields' ) );

			if ( isset( $_REQUEST['yith-wcact-action-resend-email'] ) && 'send_auction_winner_email' === $_REQUEST['yith-wcact-action-resend-email'] ) {  // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				add_action( 'admin_init', array( $this, 'yith_wcact_send_auction_winner_email' ) );
			}

			add_action( 'woocommerce_process_product_meta', array( $this, 'check_if_an_auction_product' ), 10, 2 );

			add_action( 'woocommerce_admin_field_yith_wcact_html', array( $this, 'yith_regenerate_prices' ) );

			add_action( 'init', array( $this, 'gutengerg_support' ) );

			add_action( 'yith_wcact_general_custom_fields', array( $this, 'general_custom_fields' ) );
			add_action( 'yith_wcact_product_custom_fields', array( $this, 'product_custom_fields' ) );

			add_action( 'yith_wcact_auction_list_tab', array( $this, 'auction_list_tab' ) );

			add_action( 'yit_panel_wc_after_update', array( $this, 'save_general_settings' ) );

			/**
			 * Add an option to let the admin set the auction as a physical good or digital goods
			 */
			add_filter( 'product_type_options', array( $this, 'add_type_option' ) );

			add_action( 'admin_init', array( $this, 'export_csv' ) );

			parent::__construct();
		}

		/**
		 * Create gutenberg blocks
		 *
		 * @since  1.0
		 */
		public function gutengerg_support() {
			/* === Gutenberg Support === */
			$blocks = array(
				'yith-wcact-auction-products'      => array(
					'style'          => 'yith-wcact-frontend-css',
					'script'         => 'yith_wcact_frontend_shop_premium',
					'title'          => esc_html_x( 'Auction products', '[gutenberg]: block name', 'yith-auctions-for-woocommerce' ),
					'label'          => esc_html_x( 'Print auction products', '[gutenberg]: block description', 'yith-auctions-for-woocommerce' ),
					'shortcode_name' => 'yith_auction_products',
					'keywords'       => array(),
				),
				'yith-wcact-auction-out-of-date'   => array(
					'style'          => 'yith-wcact-frontend-css',
					'script'         => 'yith_wcact_frontend_shop_premium',
					'title'          => esc_html_x( 'Auction Ended Products', '[gutenberg]: block name', 'yith-auctions-for-woocommerce' ),
					'label'          => esc_html_x( 'Print out of date auction products ', '[gutenberg]: block description', 'yith-auctions-for-woocommerce' ),
					'shortcode_name' => 'yith_auction_out_of_date',
					'keywords'       => array(),
				),
				'yith-wcact-auction-current'       => array(
					'style'          => 'yith-wcact-frontend-css',
					'script'         => 'yith_wcact_frontend_shop_premium',
					'title'          => esc_html_x( 'Auction Active Products', '[gutenberg]: block name', 'yith-auctions-for-woocommerce' ),
					'label'          => esc_html_x( 'Print current auction products ', '[gutenberg]: block description', 'yith-auctions-for-woocommerce' ),
					'shortcode_name' => 'yith_auction_current',
					'keywords'       => array(),
				),
				'yith-wcact-auction-show-list-bid' => array(
					'style'          => 'yith-wcact-auction-show-list-bid',
					'title'          => esc_html_x( 'Auction Show bidding list', '[gutenberg]: block name', 'yith-auctions-for-woocommerce' ),
					'label'          => esc_html_x( 'Show the  bidding list of an auction product', '[gutenberg]: block description', 'yith-auctions-for-woocommerce' ),
					'shortcode_name' => 'yith_auction_show_list_bid',
					'keywords'       => array(),
					'attributes'     => array(
						'id' => array(
							'type'    => 'text',
							'label'   => esc_html_x( 'Product id to show list bid', '[gutenberg]: Option title', 'yith-auctions-for-woocommerce' ),
							'default' => '',
						),
					),
				),
			);

			yith_plugin_fw_gutenberg_add_blocks( $blocks );
		}

		/**
		 * Save the data input into the auction product box
		 *
		 * @param  int $post_id Post id.
		 * @since  1.0.11
		 */
		public function save_auction_data( $post_id ) {
			$product = wc_get_product( $post_id );

			if ( isset( $_POST['yith_wcact_auction_form'] ) && wp_verify_nonce( sanitize_key( wp_unslash( $_POST['yith_wcact_auction_form'] ) ), 'yith-wcact-auction-form' ) ) {
				if ( $product && 'auction' === $product->get_type() ) {
					if ( ! $product->get_is_closed_by_buy_now() ) {
						if ( isset( $_POST['_yith_auction_to'] ) ) {
							$bids           = YITH_Auctions()->bids;
							$exist_auctions = $bids->get_max_bid( $post_id );

							// Clear all Product CronJob.
							if ( wp_next_scheduled( 'yith_wcact_send_emails', array( $post_id ) ) ) {
								wp_clear_scheduled_hook( 'yith_wcact_send_emails', array( $post_id ) );
							}

							// Create the CronJob //when the auction is about to end.
							/**
							 * DO_ACTION: yith_wcact_register_cron_email
							 *
							 * Allow to register the cron event to send the emails.
							 *
							 * @param int $post_id Product ID
							 */
							do_action( 'yith_wcact_register_cron_email', $post_id );

							// Clear all Product CronJob.
							if ( wp_next_scheduled( 'yith_wcact_send_emails_auction', array( $post_id ) ) ) {
								wp_clear_scheduled_hook( 'yith_wcact_send_emails_auction', array( $post_id ) );
							}

							// Create the CronJob //when the auction end, winner and vendors.
							/**
							 * DO_ACTION: yith_wcact_register_cron_email_auction
							 *
							 * Allow to register the cron event to send the emails.
							 *
							 * @param int $post_id Product ID
							 */
							do_action( 'yith_wcact_register_cron_email_auction', $post_id );

							// Prevent issues with orderby in shop loop.
							if ( ! $exist_auctions && isset( $_POST['_yith_auction_start_price'] ) ) {
								yit_save_prop( $product, '_price', sanitize_text_field( wp_unslash( $_POST['_yith_auction_start_price'] ) ) );

								$product->update_meta_data( 'current_bid', sanitize_text_field( wp_unslash( $_POST['_yith_auction_start_price'] ) ) );
							}

							$product->set_stock_status( 'instock' );
						}
					}

					// Update auction status taxonomy.
					$product->update_auction_status( true );

					$product->save();
				}
			}
		}

		/**
		 * Auction Order By
		 *
		 * Order by start date or end date in datatable products
		 *
		 * @param WP_Query $query query database.
		 * @since  1.0
		 */
		public function auction_orderby( $query ) {
			if ( ! is_admin() ) {
				return;
			}

			$orderby = $query->get( 'orderby' );

			switch ( $orderby ) {
				case 'yith_auction_start_date':
					$query->set( 'meta_key', '_yith_auction_for' );
					$query->set( 'orderby', 'meta_value' );
					break;

				case 'yith_auction_end_date':
					$query->set( 'meta_key', '_yith_auction_to' );
					$query->set( 'orderby', 'meta_value' );
					break;
			}
		}

		/**
		 * Filter by auction status
		 *
		 * @param WP_Query $query query database.
		 * @return void
		 * @since  1.0.7
		 */
		public function filter_by_auction_status( $query ) {
			global $post_type;

			if ( ! is_admin() ) {
				return;
			}

			if ( 'product' === $post_type ) {
				if ( isset( $_GET['auction_type'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
					$orderby = sanitize_key( wp_unslash( $_GET['auction_type'] ) ); // phpcs:ignore WordPress.Security.NonceVerification

					switch ( $orderby ) {
						case 'non-started':
							$query->set(
								'meta_query',
								array(
									array(
										'key'     => '_yith_auction_for',
										'value'   => strtotime( 'now' ),
										'compare' => '>',
									),
								)
							);
							break;

						case 'started':
							$query->set(
								'meta_query',
								array(
									'relation' => 'AND',
									array(
										'key'     => '_yith_auction_for',
										'value'   => strtotime( 'now' ),
										'compare' => '<',
									),
									array(
										'key'     => '_yith_auction_to',
										'value'   => strtotime( 'now' ),
										'compare' => '>',
									),
								)
							);
							break;

						case 'finished':
							$query->set(
								'meta_query',
								array(
									array(
										'key'     => '_yith_auction_to',
										'value'   => strtotime( 'now' ),
										'compare' => '<',
									),
								)
							);
							break;
					}
				}
			}
		}

		/**
		 * Create metabox for auction product
		 *
		 * @param string $post_type current post type.
		 * @return void
		 * @since  1.0.14
		 */
		public function admin_list_bid( $post_type ) {
			global $post;

			if ( isset( $post ) ) {
				$post_types = array( 'product' );     // limit meta box to certain post types.
				$product    = wc_get_product( $post->ID );

				if ( in_array( $post_type, $post_types, true ) && ( 'auction' === $product->get_type() ) ) {
					//add_meta_box( 'yith-wcgpf-auction-information', esc_html__( 'Auction status', 'yith-auctions-for-woocommerce' ), array( $this, 'auction_bid_status' ), $post_type, 'side', 'low' );
				}
			}
		}

		/**
		 * Create metabox with Auction information
		 *
		 * @param WP_Post $post current post object.
		 * @return void
		 * @since  2.0.1
		 */
		public function auction_bid_status( $post ) {
			$args = array(
				'post_id' => $post->ID,
				'post'    => $post,
			);

			wc_get_template( 'admin-auction-status.php', $args, '', YITH_WCACT_TEMPLATE_PATH . 'admin/' );
		}

		/**
		 * Control overtime product
		 *
		 * @param WC_Product $product_new New Product.
		 * @param WC_Product $product Product duplicated.
		 * @return void
		 * @since  1.0.14
		 */
		public function duplicate_products( $product_new, $product ) {
			if ( $product_new && 'auction' === $product_new->get_type() ) {
				$product_new->set_is_closed_by_buy_now( false );
				$product_new->set_is_in_overtime( false );
				$product_new->set_auction_paid_order( false );

				$product_new->set_send_winner_email( false );
				$product_new->set_send_admin_winner_email( false );
				yit_delete_prop( $product_new, 'yith_wcact_send_admin_not_reached_reserve_price', false );
				yit_delete_prop( $product_new, 'yith_wcact_send_admin_without_any_bids', false );

				// delete winner email user prop (since v2.0.1).
				yit_delete_prop( $product_new, 'yith_wcact_winner_email_is_send', false );
				yit_delete_prop( $product_new, 'yith_wcact_winner_email_send_custoner', false );
				yit_delete_prop( $product_new, '_yith_wcact_winner_email_max_bidder', false );
				yit_delete_prop( $product_new, 'yith_wcact_winner_email_is_not_send', false );
				yit_delete_prop( $product_new, 'current_bid', false );

				$product_new->save();
			}
		}

		/**
		 * Regenerate auction prices
		 *
		 * Regenerate auction prices for each product
		 *
		 * @return void
		 * @since  1.2.2
		 */
		public function yith_wcact_send_auction_winner_email() {
			if ( current_user_can( 'manage_options' ) ) {
				$args = array(
					'post_type'   => 'product',
					'numberposts' => -1,
					'fields'      => 'ids',
					'meta_query'  => array( // phpcs:ignore WordPress.DB.SlowDBQuery
						'relation' => 'AND',
						array(
							'key'     => 'yith_wcact_winner_email_is_not_send',
							'value'   => '1',
							'compare' => '=',
						),
						array(
							'key'     => '_yith_auction_to',
							'value'   => strtotime( 'now' ),
							'compare' => '<=',
						),
					),
				);

				// Get all Auction ids.
				$auction_ids = get_posts( $args );

				if ( $auction_ids ) {
					foreach ( $auction_ids as $auction_id ) {
						$product    = wc_get_product( $auction_id );
						$instance   = YITH_Auctions()->bids;
						$max_bidder = $instance->get_max_bid( $product->get_id() );

						if ( 'auction' === $product->get_type() && $max_bidder && $product->is_closed() ) {
							$user = get_user_by( 'id', $max_bidder->user_id );
							$product->set_send_winner_email( false );
							yit_delete_prop( $product, 'yith_wcact_winner_email_is_not_send', false );

							$product->save();

							WC()->mailer();

							/**
							 * DO_ACTION: yith_wcact_auction_winner
							 *
							 * Allow to fire some action when the auction has ended and has a winner.
							 *
							 * @param WC_Product $product Product object
							 * @param WP_User    $user    User object
							 * @param object     $max_bid Max bid object
							 */
							do_action( 'yith_wcact_auction_winner', $product, $user, $max_bidder );
						}
					}
				}
			}
		}

		/**
		 * Plugin Row Meta
		 *
		 * @param array  $new_row_meta_args Meta args.
		 * @param array  $plugin_meta Plugin meta.
		 * @param string $plugin_file Plugin file.
		 * @param string $plugin_data Plugin data.
		 * @param string $status status.
		 * @param string $init_file Init file.
		 * @return array
		 * @since  1.2.3
		 */
		public function plugin_row_meta( $new_row_meta_args, $plugin_meta, $plugin_file, $plugin_data, $status, $init_file = 'YITH_WCACT_INIT' ) {
			$new_row_meta_args = parent::plugin_row_meta( $new_row_meta_args, $plugin_meta, $plugin_file, $plugin_data, $status, $init_file );

			if ( defined( $init_file ) && constant( $init_file ) === $plugin_file ) {
				$new_row_meta_args['is_premium'] = true;
			}

			return $new_row_meta_args;
		}

		/**
		 * Action links
		 *
		 * @param  array $links links.
		 * @return array
		 * @since  1.2.3
		 */
		public function action_links( $links ) {
			$links = yith_add_action_links( $links, $this->panel_page, true, YITH_WCACT_SLUG );

			return $links;
		}

		/* === EDIT PROFILE METHODS === */

		/**
		 * Render auction fields on user profile
		 *
		 * @param  WP_User $user \WP_User User object.
		 * @return void
		 * @since  1.0.0
		 */
		public function render_auction_extra_fields( $user ) {
			/**
			 * APPLY_FILTERS: yith_wcact_panel_capability
			 *
			 * Filter the capability for the plugin panel.
			 *
			 * @param string $capability Capability
			 *
			 * @return string
			 */
			if ( ! current_user_can( apply_filters( 'yith_wcact_panel_capability', 'manage_woocommerce' ) ) ) {
				return;
			}

			$is_banned   = get_user_meta( $user->ID, '_yith_wcact_user_ban', true );
			$ban_message = get_user_meta( $user->ID, '_yith_wcact_ban_message', true );

			?>
			<hr />
			<h3><?php esc_html_e( 'Auction details', 'yith-auctions-for-woocommerce' ); ?></h3>
			<table class="form-table">
				<tr>
					<th><label for="banned"><?php esc_html_e( 'Banned', 'yith-auctions-for-woocommerce' ); ?></label></th>
					<td>
						<input type="checkbox" name="yith_wcact_banned" id="yith_wcact_banned" value="1" <?php checked( $is_banned, true ); ?> />
						<span class="description"><?php esc_html_e( 'Check this option if you want to ban user from bidding', 'yith-auctions-for-woocommerce' ); ?></span>
					</td>
				</tr>
				<tr>
					<th><label for="yith_wcact_banned_message"><?php esc_html_e( 'Ban Message', 'yith-auctions-for-woocommerce' ); ?></label></th>
					<td>
						<textarea name="yith_wcact_banned_message" id="yith_wcact_banned_message" cols="50" rows="10"><?php echo esc_textarea( $ban_message ); ?></textarea>
						<p class="description"><?php esc_html_e( 'Optionally you can show a message, explaining why the user has been banned', 'yith-auctions-for-woocommerce' ); ?></p>
					</td>
				</tr>
			</table>
			<?php
			wp_nonce_field( 'yith-wcact-banned-customer-form', 'yith_wcact_banned_customer_form' );
		}

		/**
		 * Save auction fields on user profile
		 *
		 * @param int $user_id int User id.
		 * @return bool Whether method actually saved option or not
		 * @since  1.0.0
		 */
		public function save_auction_extra_fields( $user_id ) {
			if ( ! current_user_can( apply_filters( 'yith_wcact_panel_capability', 'manage_woocommerce' ) ) ) {
				return;
			}

			if ( isset( $_POST['yith_wcact_banned_customer_form'] ) && wp_verify_nonce( sanitize_key( wp_unslash( $_POST['yith_wcact_banned_customer_form'] ) ), 'yith-wcact-banned-customer-form' ) ) {
				$is_banned      = isset( $_POST['yith_wcact_banned'] ) ? sanitize_key( wp_unslash( $_POST['yith_wcact_banned'] ) ) : 0;
				$banned_message = isset( $_POST['yith_wcact_banned_message'] ) ? wp_kses_post( wp_unslash( $_POST['yith_wcact_banned_message'] ) ) : false;

				update_user_meta( $user_id, '_yith_wcact_user_ban', $is_banned );
				update_user_meta( $user_id, '_yith_wcact_ban_message', $banned_message );
			}
		}

		/**
		 * If product is not an auction product, remove meta related to _yith_is_an_auction_product
		 *
		 * @param int     $post_id Post id.
		 * @param WP_Post $post post object.
		 * @since 1.3.1
		 */
		public function check_if_an_auction_product( $post_id, $post ) {
			$product = wc_get_product( $post_id );

			if ( $product ) {
				$is_an_auction_product = get_post_meta( $post_id, '_yith_is_an_auction_product', true );

				if ( 'auction' !== $product->get_type() && $is_an_auction_product ) {
					delete_post_meta( $post_id, '_yith_is_an_auction_product', true );

					wp_delete_object_term_relationships( $post_id, 'yith_wcact_auction_status' ); // Remove auction status relationships if product is not an auction.
				} else {
					if ( 'auction' === $product->get_type() && ! $is_an_auction_product ) {
						update_post_meta( $post_id, '_yith_is_an_auction_product', true );
					}
				}
			}
		}

		/**
		 * Set the product meta before saving the product
		 *
		 * @param WC_Product_Auction $product Auction product.
		 * @since 1.3.4
		 */
		public function set_product_meta_before_saving( $product ) {
			if ( ! $product instanceof WC_Product ) {
				$product = wc_get_product( $product );
			}

			if ( isset( $_POST['yith_wcact_auction_form'] ) && wp_verify_nonce( sanitize_key( wp_unslash( $_POST['yith_wcact_auction_form'] ) ), 'yith-wcact-auction-form' ) ) {
				if ( $product->is_type( self::$prod_type ) && ! $product->get_is_closed_by_buy_now() ) {
					try {
						/**
						 *  Data store object for auction product.
						 *
						 * @var YITH_WCACT_Product_Auction_Data_Store_CPT $data_store
						 */
						$data_store        = WC_Data_Store::load( 'product-auction' );
						$meta_key_to_props = $data_store->get_auction_meta_key_to_props();

						foreach ( $meta_key_to_props as $key => $prop ) {
							$setter = "set_{$prop}";

							if ( is_callable( array( $product, $setter ) ) ) {
								if ( $data_store->is_date_prop( $prop ) ) {
									$gmt_date = ( isset( $_POST[ $key ] ) ? strtotime( get_gmt_from_date( $_POST[ $key ] ) ) : '' ); // phpcs:ignore
									$product->$setter( $gmt_date );
								} elseif ( $data_store->is_decimal_prop( $prop ) ) {
									if ( isset( $_POST[ $key ] ) ) {
										$product->$setter( wc_format_decimal( wc_clean( $_POST[ $key ] ) ) ); // phpcs:ignore
									}
								} elseif ( $data_store->is_yes_no_prop( $prop ) ) {
									$value = isset( $_POST[ $key ] ) && ! empty( $_POST[ $key ] ) ? 'yes' : 'no';

									$product->$setter( $value );
								} elseif ( isset( $_POST[ $key ] ) ) {
									$product->$setter( $_POST[ $key ] ); // phpcs:ignore
								}
							}
						}
					} catch ( Exception $e ) {
						$message = sprintf( 'Error when trying to set product meta before saving for auction product with id %s1. Exception: %s2', $product->get_id(), $e->getMessage() );
					}

					$product->save();
				}
			}
		}

		/**
		 * Print custom fields for general tab.
		 *
		 * @param array $field field type for show general custom field.
		 */
		public function general_custom_fields( $field ) {
			$path = YITH_WCACT_PATH . 'views/fields/' . $field['yith-wcact-type'] . '.php';

			if ( file_exists( $path ) ) {
				include $path;
			}
		}

		/**
		 * Print custom fields for product tab.
		 *
		 * @param array $field field type for show custom field on edit product page.
		 */
		public function product_custom_fields( $field ) {
			$path = YITH_WCACT_PATH . 'views/fields/product/' . $field['yith-wcact-type'] . '.php';

			if ( file_exists( $path ) ) {
				include $path;
			}
		}

		/**
		 * Print auction list table.
		 */
		public function auction_list_tab() {
			$query_args = array(
				'type' => 'auction',
			);
			$items      = wc_get_products( $query_args );

			if ( ! empty( $items ) ) {
				$path = YITH_WCACT_PATH . 'views/panel/auction-list-tab.php';
			} else {
				$path = YITH_WCACT_PATH . 'views/panel/create-your-first-auction-product.php';
			}

			if ( file_exists( $path ) ) {
				include $path;
			}
		}

		/**
		 * Save general fields custom
		 */
		public function save_general_settings() {
			// phpcs:disable WordPress.Security.NonceVerification.Missing

			if ( isset( $_POST['yith_wcact_settings_bid_type'] ) && isset( $_POST['yith_wcact_settings_automatic_bid_type'] ) && 'automatic' === $_POST['yith_wcact_settings_bid_type'] ) {
				$bid_type = sanitize_text_field( wp_unslash( $_POST['yith_wcact_settings_automatic_bid_type'] ) );
				$value    = false;

				switch ( $bid_type ) {
					case 'simple':
						$value = isset( $_POST['ywcact_automatic_bid_simple'] ) ? intval( wp_unslash( $_POST['ywcact_automatic_bid_simple'] ) ) : 0;
						break;

					case 'advanced':
						$value = isset( $_POST['ywcact_automatic_bid_advanced'] ) && is_array( $_POST['ywcact_automatic_bid_advanced'] ) ? serialize( wp_unslash( $_POST['ywcact_automatic_bid_advanced'] ) ) : serialize( array() ); // phpcs:ignore
						break;
				}

				if ( $value ) {
					update_option( 'yith_wcact_settings_automatic_bid_increment', $value );
				}
			}

			if ( isset( $_POST['ywcact_general_overtime_before'] ) && ! empty( $_POST['ywcact_general_overtime_before'] ) ) {
				update_option( 'yith_wcact_settings_overtime_option', sanitize_text_field( wp_unslash( $_POST['ywcact_general_overtime_before'] ) ) );
			}

			if ( isset( $_POST['ywcact_general_overtime'] ) && ! empty( $_POST['ywcact_general_overtime'] ) ) {
				update_option( 'yith_wcact_settings_overtime', sanitize_text_field( wp_unslash( $_POST['ywcact_general_overtime'] ) ) );
			}

			if ( isset( $_POST['ywcact_settings_cron_number'] ) && ! empty( $_POST['ywcact_settings_cron_number'] ) ) {
				update_option( 'yith_wcact_settings_cron_auction_number_days', sanitize_text_field( wp_unslash( $_POST['ywcact_settings_cron_number'] ) ) );
			}

			if ( isset( $_POST['yith_wcact_settings_cron_auction_type_numbers'] ) && ! empty( $_POST['yith_wcact_settings_cron_auction_type_numbers'] ) ) {
				update_option( 'yith_wcact_settings_cron_auction_type_numbers', sanitize_text_field( wp_unslash( $_POST['yith_wcact_settings_cron_auction_type_numbers'] ) ) );
			}

			if ( isset( $_POST['ywcact_settings_reschedule_number'] ) && ! empty( $_POST['ywcact_settings_reschedule_number'] ) ) {
				update_option( 'yith_wcact_settings_automatic_reschedule_auctions_number', sanitize_text_field( wp_unslash( $_POST['ywcact_settings_reschedule_number'] ) ) );
			}

			if ( isset( $_POST['ywcact_settings_reschedule_unit'] ) && ! empty( $_POST['ywcact_settings_reschedule_unit'] ) ) {
				update_option( 'yith_wcact_settings_automatic_reschedule_auctions_unit', sanitize_text_field( wp_unslash( $_POST['ywcact_settings_reschedule_unit'] ) ) );
			}

			if ( isset( $_POST['ywcact_settings_reschedule_not_paid_number'] ) && ! empty( $_POST['ywcact_settings_reschedule_not_paid_number'] ) ) {
				update_option( 'ywcact_settings_reschedule_not_paid_number', sanitize_text_field( wp_unslash( $_POST['ywcact_settings_reschedule_not_paid_number'] ) ) );
			}

			if ( isset( $_POST['ywcact_settings_reschedule_not_paid_number_unit'] ) && ! empty( $_POST['ywcact_settings_reschedule_not_paid_number_unit'] ) ) {
				update_option( 'ywcact_settings_reschedule_not_paid_number_unit', sanitize_text_field( wp_unslash( $_POST['ywcact_settings_reschedule_not_paid_number_unit'] ) ) );
			}

			if ( isset( $_POST['yith_wcact_general_time_format'] ) && isset( $_POST['yith_wcact_general_time_format_text'] ) && 'yith_wcact_custom_value' === $_POST['yith_wcact_general_time_format'] ) {
				update_option( 'yith_wcact_general_time_format', sanitize_text_field( wp_unslash( $_POST['yith_wcact_general_time_format_text'] ) ) );
			}

			if ( isset( $_POST['yith_wcact_customization_countdown_color_unit'] ) && ! empty( $_POST['yith_wcact_customization_countdown_color_unit'] ) ) {
				update_option( 'yith_wcact_customization_countdown_color_unit', sanitize_text_field( wp_unslash( $_POST['yith_wcact_customization_countdown_color_unit'] ) ) );
			}

			if ( isset( $_POST['yith_wcact_customization_countdown_color_numbers'] ) && ! empty( $_POST['yith_wcact_customization_countdown_color_numbers'] ) ) {
				update_option( 'yith_wcact_customization_countdown_color_numbers', sanitize_text_field( wp_unslash( $_POST['yith_wcact_customization_countdown_color_numbers'] ) ) );
			}

			if ( isset( $_POST['yith_wcact_customization_countdown_color_style'] ) && ! empty( $_POST['yith_wcact_customization_countdown_color_style'] ) ) {
				update_option( 'yith_wcact_customization_countdown_color_style', sanitize_text_field( wp_unslash( $_POST['yith_wcact_customization_countdown_color_style'] ) ) );
			}

			if ( isset( $_POST['ywcact_settings_reschedule_auction_not_paid'] ) && ! empty( $_POST['ywcact_settings_reschedule_auction_not_paid'] ) ) {
				update_option( 'ywcact_settings_reschedule_auction_not_paid', array_map( 'sanitize_text_field', wp_unslash( $_POST['ywcact_settings_reschedule_auction_not_paid'] ) ) );
			}
			// phpcs:enable WordPress.Security.NonceVerification.Missing
		}

		/**
		 * Add an option to let the admin set the Auction as a physical good or digital goods.
		 *
		 * @param array $options option array.
		 *
		 * @return mixed
		 * @since  2.0.0
		 */
		public function add_type_option( $options ) {
			$options['virtual']['wrapper_class']      .= ' show_if_auction';
			$options['downloadable']['wrapper_class'] .= ' show_if_auction';

			/**
			 * APPLY_FILTERS: yith_wcact_auction_type_options
			 *
			 * Filter the auction product type options.
			 *
			 * @param array $product_type_options Product type options
			 *
			 * @return array
			 */
			return apply_filters( 'yith_wcact_auction_type_options', $options );
		}

		/**
		 * Process export, and generate csv file to download with auction information
		 *
		 * @return void
		 * @since  2.0.9
		 */
		public function export_csv() {
			$query_arg = array();

			if ( isset( $_REQUEST['yith_wcact_auction_product_list'] ) && wp_verify_nonce( sanitize_key( wp_unslash( $_REQUEST['yith_wcact_auction_product_list'] ) ), 'yith-wcact-auction-product-list' ) ) {
				if ( ! isset( $_REQUEST['page'] ) || 'yith_wcact_panel_product_auction' !== $_REQUEST['page'] || ! isset( $_REQUEST['tab'] ) || 'auction-list' !== $_REQUEST['tab'] || ! isset( $_REQUEST['export_action'] ) ) {
					return;
				}

				if ( ! empty( $_GET['status'] ) && 'all' !== $_GET['status'] ) {
					$query_arg['status'] = sanitize_text_field( wp_unslash( $_GET['status'] ) );
				}

				/**
				 * APPLY_FILTERS: yith_wcact_auction_amount_export_csv_per_page
				 *
				 * Filter the number of items that will be exported per page in the CSV.
				 *
				 * @param int $per_page Number of items per page
				 *
				 * @return int
				 */
				$per_page     = apply_filters( 'yith_wcact_auction_amount_export_csv_per_page', 15 );
				$current_page = isset( $_REQUEST['paged'] ) ? max( 1, absint( $_REQUEST['paged'] ) ) : 1;

				/**
				 * APPLY_FILTERS: yith_wcact_auction_list_columns
				 *
				 * Filter the columns of the auctions table.
				 *
				 * @param array $columns Columns
				 *
				 * @return array
				 */
				$headings = apply_filters(
					'yith_wcact_auction_list_columns',
					array(
						'auction'       => esc_html__( 'Auction', 'yith-auctions-for-woocommerce' ),
						'started_on'    => esc_html__( 'Started on', 'yith-auctions-for-woocommerce' ),
						'start_price'   => esc_html__( 'Start price', 'yith-auctions-for-woocommerce' ),
						'current_bid'   => esc_html__( 'Current bid', 'yith-auctions-for-woocommerce' ),
						'bids'          => esc_html__( 'Bids', 'yith-auctions-for-woocommerce' ),
						'bidders'       => esc_html__( 'Bidders', 'yith-auctions-for-woocommerce' ),
						'followers'     => esc_html__( 'Followers', 'yith-auctions-for-woocommerce' ),
						'watchers'      => esc_html__( 'Watchers', 'yith-auctions-for-woocommerce' ),
						'reserve_price' => esc_html__( 'Reserve price', 'yith-auctions-for-woocommerce' ),
						'end_on'        => esc_html__( 'End on', 'yith-auctions-for-woocommerce' ),
						'status'        => esc_html__( 'Status', 'yith-auctions-for-woocommerce' ),
					)
				);

				$query_args = array();

				$auction_type = isset( $_REQUEST['auction_type'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['auction_type'] ) ) : '';

				if ( ! empty( $auction_type ) ) {
					$query_args['ywcact_auction_type'] = $auction_type;
				}

				$products = wc_get_products(
					array_merge(
						array(
							'type'   => 'auction',
							'limit'  => $per_page,
							'offset' => ( ( $current_page - 1 ) * $per_page ),
							's'      => isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '',
						),
						$query_args
					)
				);

				if ( ! empty( $products ) ) {
					$instance = YITH_Auctions()->bids;

					$sitename  = sanitize_key( get_bloginfo( 'name' ) );
					$sitename .= ( ! empty( $sitename ) ) ? '-' : '';
					$filename  = $sitename . 'auction-products-' . gmdate( 'Y-m-d' ) . '.csv';

					header( 'Content-Description: File Transfer' );
					header( 'Content-Disposition: attachment; filename=' . $filename );
					header( 'Content-Type: text/xml; charset=' . get_option( 'blog_charset' ), true );

					$df = fopen( 'php://output', 'w' );

					fputcsv( $df, $headings );

					foreach ( $products as $product ) {
						$values = array();

						foreach ( $headings as $key => $heading ) {
							switch ( $key ) {
								case 'auction':
									$output = $product->get_title();
									break;

								case 'started_on':
									$format_date = get_option( 'yith_wcact_general_date_format', 'j/n/Y' );
									$format_time = get_option( 'yith_wcact_general_time_format', 'h:i:s' );

									$format = $format_date . ' ' . $format_time;

									$output = get_date_from_gmt( gmdate( 'Y-m-d H:i:s', $product->get_start_date() ), $format );
									break;

								case 'start_price':
									$output = $product->get_start_price();
									break;

								case 'current_bid':
									$output = $product->get_current_bid();
									break;

								case 'bids':
									$bids = $instance->get_bids_auction( $product->get_id() );

									if ( $bids && is_array( $bids ) && ! empty( $bids ) ) {
										$bids_value = count( $bids );
									} else {
										$bids_value = 0;
									}

									$output = $bids_value;
									break;

								case 'bidders':
									$users = $instance->get_bidders( $product->get_id() );

									$output = ! empty( $users ) ? $users : 0;
									break;

								case 'followers':
									$followers = $instance->get_users_count_product_on_follower_list( $product->get_id() );

									if ( $followers && is_array( $followers ) && ! empty( $followers ) ) {
										$output = count( $followers );
									} else {
										$output = 0;
									}
									break;

								case 'watchers':
									$users_watchlist = $instance->get_users_count_product_on_watchlist( $product->get_id() );
									$output          = ! empty( $users_watchlist ) ? $users_watchlist : 0;
									break;

								case 'reserve_price':
									$reserve_price = $product->get_reserve_price();

									if ( $reserve_price > 0 ) {
										$output = $reserve_price;
									} else {
										$output = esc_html( '-' );
									}
									break;

								case 'end_on':
									$end_date = $product->get_end_date();
									$time_now = time();

									if ( $end_date > $time_now ) {
										$format_date = get_option( 'yith_wcact_general_date_format', 'j/n/Y' );
										$format_time = get_option( 'yith_wcact_general_time_format', 'h:i:s' );
										$format      = $format_date . ' ' . $format_time;

										$output = get_date_from_gmt( gmdate( 'Y-m-d H:i:s', $product->get_end_date() ), $format );
									} else {
										$output = esc_html__( 'Ended', 'yith-auctions-for-woocommerce' );
									}
									break;

								case 'status':
									$product_status = $product->get_status();

									if ( 'draft' === $product_status ) {
										$output = esc_html__( 'Draft', 'yith-auctions-for-woocommerce' );
										break;
									} else {
										$value_type = '';
										$type       = $product->get_auction_status();

										switch ( $type ) {
											case 'non-started':
												$value_type = esc_attr__( 'Scheduled', 'yith-auctions-for-woocommerce' );
												break;

											case 'started':
												$value_type = esc_attr__( 'In progress', 'yith-auctions-for-woocommerce' );
												break;

											case 'finished':
												$value_type = esc_attr__( 'Ended', 'yith-auctions-for-woocommerce' );
												break;

											case 'started-reached-reserve':
												$value_type = esc_attr__( 'Started and not exceeded the reserve price', 'yith-auctions-for-woocommerce' );
												break;

											case 'finished-reached-reserve':
												$value_type = esc_attr__( 'Ended and not exceeded the reserve price', 'yith-auctions-for-woocommerce' );
												break;

											case 'finnish-buy-now':
												$value_type = esc_attr__( 'Purchased through buy now', 'yith-auctions-for-woocommerce' );
												break;
										}

										$output = $value_type;
									}
									break;

								default:
									/**
									 * APPLY_FILTERS: yith_wcact_auction_list_output_column
									 *
									 * Filter the content of the default column in the auctions table.
									 *
									 * @param string     $output      Column output
									 * @param string     $column_name Column name
									 * @param WC_Product $product     Product object
									 */
									$output = apply_filters( 'yith_wcact_auction_list_output_column', '', $key, $product );
							}

							$values[] = $output;
						}

						fputcsv( $df, $values );
					}

					fclose( $df ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose

					die();
				}
			}
		}
		/**
		 * Print auction tab
		 *
		 * @param string     $tab     Tab.
		 * @param WC_Product $product Product object.
		 * @param int        $post_id Post ID.
		 *
		 * @return void
		 * @since  2.0.9
		 */
		public function print_acution_tab( $tab, $product, $post_id ) {
			$auction_product = ( $product && 'auction' === $product->get_type() ) ? true : false;

			$path = YITH_WCACT_PATH . 'views/auction-tab/' . $tab . '.php';

			if ( file_exists( $path ) ) {
				include $path;
			}
		}
	}
}
