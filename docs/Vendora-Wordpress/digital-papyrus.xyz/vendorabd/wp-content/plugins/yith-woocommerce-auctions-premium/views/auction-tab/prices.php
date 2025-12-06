<?php
/**
 * General tab view
 *
 * @package YITH\Auctions\Views\Auction-tab
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
} // Exit if accessed directly

/**
 * APPLY_FILTERS: yith_wcact_min_amount_label
 *
 * Filter the auction min amount label.
 *
 * @param string Label text
 *
 * @return string
 */
$minimun_increment_amount_title       = apply_filters( 'yith_wcact_auction_min_amount_label', ( $auction_product && 'reverse' === $product->get_auction_type() ) ? esc_html__( 'Minimum decrement amount', 'yith-auctions-for-woocommerce' ) : esc_html__( 'Minimum increment amount', 'yith-auctions-for-woocommerce' ) );
/**
 * APPLY_FILTERS: yith_wcact_min_amount_desc
 *
 * Filter the auction min amount desc.
 *
 * @param string Label text
 *
 * @return string
 */
$minimun_increment_amount_description = apply_filters( 'yith_wcact_auction_min_amount_desc', ( $auction_product && 'reverse' === $product->get_auction_type() ) ? esc_html__( 'Set the minimum decrement amount for manual bids', 'yith-auctions-for-woocommerce' ) : esc_html__( 'Set the minimum increment amount for manual bids', 'yith-auctions-for-woocommerce' ) );


yith_wcact_product_metabox_form_field(
    array(
        'class'  => 'form-field wc_auction_field yith-plugin-ui',
        /**
         * APPLY_FILTERS: yith_wcact_starting_price_label
         *
         * Filter the auction starting price label.
         *
         * @param string Label text
         *
         * @return string
         */
        'title'  => apply_filters( 'yith_wcact_starting_price_label', esc_html__( 'Starting Price', 'yith-auctions-for-woocommerce' ) ) . ' (' . get_woocommerce_currency_symbol() . ') <span class="required ywcact-required">*</span>',
        /**
         * APPLY_FILTERS: yith_wcact_starting_price_desc
         *
         * Filter the auction starting price desc.
         *
         * @param string Label text
         *
         * @return string
         */
        'desc'   => apply_filters( 'yith_wcact_starting_price_desc', esc_html__( 'Set a starting price for this auction', 'yith-auctions-for-woocommerce' ) ),
        'fields' => array(
            'class'             => 'ywcact-product-metabox-price wc_input_price ywcact-data-validation',
            'type'              => 'text',
            'value'             => $product && $auction_product ? $product->get_start_price( 'edit' ) : '',
            'id'                => '_yith_auction_start_price',
            'name'              => '_yith_auction_start_price',
            'custom_attributes' => array(
                'data-title-field' => esc_html__( 'Starting Price', 'yith-auctions-for-woocommerce' ),
                'data-validation'  => 'has_value',
            ),

        ),
    )
);

yith_wcact_product_metabox_form_field(
    array(
        'class'  => 'form-field wc_auction_field yith-plugin-ui ywcact-minimun-increment-amount',
        'title'  => $minimun_increment_amount_title . ' (' . get_woocommerce_currency_symbol() . ')',
        'desc'   => implode(
            '<br />',
            array(
                '<span class="ywcact-min-incr-amount">' . $minimun_increment_amount_description . '</span>',
                /**
                 * APPLY_FILTERS: yith_wcact_automatic_bidding_note
                 *
                 * Filter the auction automatic bidding note.
                 *
                 * @param string Label text
                 *
                 * @return string
                 */
                apply_filters( 'yith_wcact_automatic_bidding_note', esc_html__( 'Note: If you set automatic bidding, this value will be overridden by the value of "Automatic bid increment".', 'yith-auctions-for-woocommerce' ) ),
            )
        ),
        'fields' => array(
            'class' => 'ywcact-product-metabox-price wc_input_price',
            'type'  => 'text',
            'value' => $product && $auction_product ? $product->get_minimum_increment_amount( 'edit' ) : '',
            'id'    => '_yith_auction_minimum_increment_amount',
            'name'  => '_yith_auction_minimum_increment_amount',
        ),
    )
);

yith_wcact_product_metabox_form_field(
    array(
        'class'  => 'form-field wc_auction_field yith-plugin-ui ywcact_show_if_auction_normal',
        'title'  => esc_html__( 'Reserve price', 'yith-auctions-for-woocommerce' ) . ' (' . get_woocommerce_currency_symbol() . ')',
        'desc'   => esc_html__( 'Set the reserve price for this auction.', 'yith-auctions-for-woocommerce' ),
        'fields' => array(
            'class' => 'ywcact-product-metabox-price wc_input_price',
            'type'  => 'text',
            'value' => $product && $auction_product ? $product->get_reserve_price( 'edit' ) : '',
            'id'    => '_yith_auction_reserve_price',
            'name'  => '_yith_auction_reserve_price',
        ),
    )
);

yith_wcact_product_metabox_form_field(
    array(
        'class'  => 'form-field wc_auction_field yith-plugin-ui ywcact_show_if_auction_normal',
        'title'  => esc_html__( 'Show \'Buy Now\' button', 'yith-auctions-for-woocommerce' ),
        'desc'   => esc_html__( 'Enable to show a \'Buy Now\' button to allow users to buy this product without to bid', 'yith-auctions-for-woocommerce' ),
        'fields' => array(
            'class'   => 'ywcact-product-metabox-onoff',
            'type'    => 'onoff',
            'value'   => $product && $auction_product ? yith_wcact_field_onoff_value( 'buy_now_onoff', 'buy_now', $product ) : apply_filters( 'yith_wcact_metabox_default_value', 'no', 'buy_now_onoff' ),
            'id'      => '_yith_auction_buy_now_onoff',
            'name'    => '_yith_auction_buy_now_onoff',
            'default' => 'no',
        ),
    )
);

yith_wcact_product_metabox_form_field(
    array(
        'class'  => 'form-field wc_auction_field yith-plugin-ui ywcact_show_if_buy_now',
        'title'  => esc_html__( 'Buy it now price', 'yith-auctions-for-woocommerce' ) . ' (' . get_woocommerce_currency_symbol() . ')',
        'desc'   => esc_html__( 'Set the \'Buy Now\' price for this auction.', 'yith-auctions-for-woocommerce' ),
        'fields' => array(
            'class'             => 'ywcact-product-metabox-price wc_input_price ywcact-data-validation',
            'type'              => 'text',
            'value'             => $product && $auction_product ? $product->get_buy_now( 'edit' ) : '',
            'id'                => '_yith_auction_buy_now',
            'name'              => '_yith_auction_buy_now',
            'custom_attributes' => array(
                'data-title-field' => esc_html__( 'Buy it now price', 'yith-auctions-for-woocommerce' ),
                'data-validation'  => 'has_dependencies',
                'data-dependency'  => '#_yith_auction_buy_now_onoff',
                'data-value'       => 'yes',
            ),
        ),
    )
);