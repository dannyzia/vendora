<?php
/**
 * Auction tab product template
 *
 * @package YITH\Auctions\Templates\ProductTabs
 */

if ( ! defined( 'YITH_WCACT_VERSION' ) ) {
	exit( 'Direct access forbidden.' );
}

global $post;

$auction_product = wc_get_product( $post );
$post_id         = ''; // phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited

if ( $auction_product instanceof WC_Product ) {
	$post_id = $auction_product->get_id();

} else {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended
	if ( ! empty( $_GET['product_id'] ) ) {
		$auction_product = wc_get_product( intval( $_GET['product_id'] ) );
		$post_id         = ( isset( $auction_product ) && $auction_product instanceof WC_Product ) ? $auction_product->get_id() : '';
	}
}


$sections = array(
    'general' => array(
            'title' => esc_html__( 'General', 'yith-auctions-for-woocommerce' ),
    ),
    'prices' => array(
        'title' => esc_html__( 'Prices', 'yith-auctions-for-woocommerce' ),
    ),
    'extras' => array(
        'title' => esc_html__( 'Extras', 'yith-auctions-for-woocommerce' ),
    ),
);

//Include status only if the auction is created.
if( $auction_product && 'auction' == $auction_product->get_type() ) {
   $sections['status'] = array(
        'title' => esc_html__( 'Status', 'yith-auctions-for-woocommerce' ),
    );
}


/**
 * DO_ACTION: yith_before_auction_tab
 *
 * Allow to render some content before the tab content in the product in the backend.
 *
 * @param int $post_id Product ID
 */
do_action( 'yith_before_auction_tab', $post_id );

?>

<div class="yith-plugin-ui">
    <div>
        <h3><?php esc_html_e( apply_filters( 'yith_wcact_auction_options_title', 'Auction options' ), 'yith-auctions-for-woocommerce' ); ?></h3>
    </div>
    <?php ywcact_tab_panels( $sections, $auction_product, $post_id ); ?>
</div>

<?php


/**
 * DO_ACTION: yith_after_auction_tab
 *
 * Allow to render some content after the tab content in the product in the backend.
 *
 * @param int $post_id Product ID
 */
do_action( 'yith_after_auction_tab', $post_id );

wp_nonce_field( 'yith-wcact-auction-form', 'yith_wcact_auction_form' );
