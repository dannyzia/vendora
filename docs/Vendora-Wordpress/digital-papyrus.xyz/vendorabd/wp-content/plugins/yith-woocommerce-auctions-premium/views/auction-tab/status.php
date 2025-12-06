<?php
/**
 * General tab view
 *
 * @package YITH\Auctions\Views\Auction-tab
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
} // Exit if accessed directly


$args = array(
    'post_id' => $post_id,
    'post'    => $product,
);

wc_get_template( 'admin-auction-status.php', $args, '', YITH_WCACT_TEMPLATE_PATH . 'admin/' );




$instance     = YITH_Auctions()->bids;
$current_page = isset( $_POST['current_page'] ) ? (int) sanitize_text_field( wp_unslash( $_POST['current_page'] ) ) : 1;
$per_page     = apply_filters( 'yith_wcact_admin_auction_bid_limit', 10, $product );
$offset       = ( ( $current_page - 1 ) * $per_page );
$auction_list = $instance->get_bids_auction( $product->get_id(), false, $offset, $per_page );
$all_auctions = count( $instance->get_bids_auction( $product->get_id() ) );

$args = array(
    'post_id'           => $post_id,
    'auction_list'      => $auction_list,
    'product'           => $product,
    'pagination'        => $all_auctions > $per_page,
    'pagination_style'  => 'load-more',
    'current_page'      => $current_page,
    'total_pages'       => ceil( $all_auctions / $per_page ),
    'bidders_count'     => isset( $_POST['bidders_count'] ) ? (int) sanitize_text_field( wp_unslash( $_POST['bidders_count'] ) ) : 0,

);

wc_get_template( 'admin-list-bids.php', $args, '', YITH_WCACT_TEMPLATE_PATH . 'admin/' );