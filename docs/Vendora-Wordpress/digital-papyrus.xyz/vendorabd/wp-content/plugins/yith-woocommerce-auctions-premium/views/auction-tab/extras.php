<?php
/**
 * General tab view
 *
 * @package YITH\Auctions\Views\Auction-tab
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
} // Exit if accessed directly

if ( apply_filters( 'yith_wcact_show_advanced_options_section', true, $product ) ) {
    ?>
    <div class="ywcact-advanced-options-section">
        <p><?php esc_html_e( 'Note: In this section, you can override the plugin\'s general settings and set specific settings for this auction product.', 'yith-auctions-for-woocommerce' ); ?></p>
    </div>
    <?php
}

yith_wcact_product_metabox_form_field(
    array(
        'class'  => 'form-field wc_auction_field yith-plugin-ui',
        'title'  => esc_html__( 'Override bid type options', 'yith-auctions-for-woocommerce' ),
        'desc'   => esc_html__( 'Enable to override the global options and set specific bid type options for this auction', 'yith-auctions-for-woocommerce' ),
        'fields' => array(
            'class'   => 'ywcact-product-metabox-onoff',
            'type'    => 'onoff',
            'value'   => $product && $auction_product ? yith_wcact_field_onoff_value( 'bid_type_onoff', 'bid_increment', $product ) : 'no',
            'id'      => '_yith_auction_bid_type_onoff',
            'name'    => '_yith_auction_bid_type_onoff',
            'default' => 'no',
        ),
    )
);

yith_wcact_product_metabox_form_field(
    array(
        'class'  => 'form-field wc_auction_field yith-plugin-ui ywcact_show_if_bid_up ywcact-product-metabox-radio-container',
        'title'  => esc_html__( 'Set bid type', 'yith-auctions-for-woocommerce' ),
        'desc'   => implode(
            '<br />',
            array(
                esc_html__( 'With the automatic bidding, the user enters the maximum amount it\'s willing to pay for the item.', 'yith-auctions-for-woocommerce' ),
                esc_html_x( 'The system will automatically bid for the user with the smallest amount possible every time, once his maximum limit is reached', 'The system will automatically bid for him with the smallest amount posible every time, once his maximun limit is reached', 'yith-auctions-for-woocommerce' ),
            )
        ),
        'fields' => array(
            'class'   => 'ywcact-product-metabox-radio',
            'type'    => 'radio',
            'value'   => $product && $auction_product ? yith_wcact_field_radio_value( 'bid_type_set_radio', 'bid_increment', $product, 'manual', 'automatic' ) : 'manual',
            'id'      => '_yith_wcact_bid_type_set_radio',
            'name'    => '_yith_wcact_bid_type_set_radio',
            'options' => array(
                'manual'    => esc_html__( 'Manual', 'yith-auctions-for-woocommerce' ),
                'automatic' => esc_html__( 'Automatic', 'yith-auctions-for-woocommerce' ),
            ),
            'default' => 'normal',
        ),
    )
);

yith_wcact_product_metabox_form_field(
    array(
        'class'  => 'form-field wc_auction_field yith-plugin-ui ywcact_show_if_bid_up ywcact_show_if_bid_up_set ywcact-product-metabox-radio-container',
        'title'  => esc_html__( 'Auction bid type', 'yith-auctions-for-woocommerce' ),
        'desc'   => implode(
            '<br />',
            array(
                esc_html_x( 'With the simple type you can set only one bid increment amount, independently from the current bid value.', 'The system will automatically bid for him with the smallest amount posible every time, once his maximun limit is reached', 'yith-auctions-for-woocommerce' ),
                esc_html__( 'With the advanced type you can set different auctomatic bid increments based on the current bid value.', 'yith-auctions-for-woocommerce' ),
            )
        ),
        'fields' => array(
            'class'   => 'ywcact-product-metabox-radio',
            'type'    => 'radio',
            'value'   => $product && $auction_product ? yith_wcact_field_radio_value( 'bid_type_radio', 'bid_increment', $product, 'simple' ) : 'simple',
            'id'      => '_yith_wcact_bid_type_radio',
            'name'    => '_yith_wcact_bid_type_radio',
            'options' => array(
                'simple'   => esc_html__( 'Simple', 'yith-auctions-for-woocommerce' ),
                'advanced' => esc_html__( 'Advanced', 'yith-auctions-for-woocommerce' ),
            ),
            'default' => 'normal',
        ),
    )
);

yith_wcact_product_metabox_form_field(
    array(
        'class'  => 'yith-plugin-ui ywcact_show_if_bid_up ywcact_show_if_bid_up_set',
        'title'  => esc_html__( 'Automatic bid increment', 'yith-auctions-for-woocommerce' ) . ' (' . get_woocommerce_currency_symbol() . ')',
        'desc'   => esc_html__( 'Set the bidding increment for automatic bidding. You can create more rules to set different bid increments based on the auction\'s current bid and then set a last rule to cover all the offers made after the last current bid step', 'yith-auctions-for-woocommerce' ),
        'fields' => array(
            'class'             => 'ywcact-product-metabox-custom',
            'type'              => 'custom',
            'yith-wcact-type'   => 'product-bid-increment',
            'yith-wcact-values' => array(
                'automatic_bid_type' => $product && $auction_product ? yith_wcact_field_radio_value( 'bid_type_radio', 'bid_increment', $product, 'simple' ) : 'simple',
                'automatic_bid_increment_simple' => $product && $auction_product ? $product->get_bid_increment() : 0,
                'automatic_bid_increment_advanced' => $product && $auction_product ? $product->get_bid_increment_advanced() : array(),
            ),
            'action'            => 'yith_wcact_product_custom_fields',
        ),
    )
);

yith_wcact_product_metabox_form_field(
    array(
        'class'  => 'form-field wc_auction_field yith-plugin-ui',
        'title'  => esc_html__( 'Override fee options', 'yith-auctions-for-woocommerce' ),
        'desc'   => esc_html__( 'Enable to override the global options and set specific fee options for this auction', 'yith-auctions-for-woocommerce' ),
        'fields' => array(
            'class'   => 'ywcact-product-metabox-onoff',
            'type'    => 'onoff',
            'value'   => $product && $auction_product ? $product->get_fee_onoff( 'edit' ) : 'no',
            'id'      => '_yith_auction_fee_onoff',
            'name'    => '_yith_auction_fee_onoff',
            'default' => 'no',
        ),
    )
);

yith_wcact_product_metabox_form_field(
    array(
        'class'  => 'form-field wc_auction_field yith-plugin-ui ywcact_show_if_fee',
        'title'  => esc_html__( 'Ask fee payment before bidding', 'yith-auctions-for-woocommerce' ),
        'desc'   => esc_html__( 'Enable to ask users to pay a fee before placing a bid.', 'yith-auctions-for-woocommerce' ),
        'fields' => array(
            'class'   => 'ywcact-product-metabox-onoff',
            'type'    => 'onoff',
            'value'   => $product && $auction_product ? $product->get_fee_ask_onoff( 'edit' ) : 'no',
            'id'      => '_yith_auction_fee_ask_onoff',
            'name'    => '_yith_auction_fee_ask_onoff',
            'default' => 'no',
        ),
    )
);

yith_wcact_product_metabox_form_field(
    array(
        'class'  => 'form-field wc_auction_field yith-plugin-ui ywcact_show_if_fee ywcact_show_if_ask_fee',
        'title'  => esc_html__( 'Fee amount', 'yith-auctions-for-woocommerce' ) . ' (' . get_woocommerce_currency_symbol() . ')',
        'desc'   => esc_html__( 'Set the fee for this auction, a user needs to pay, before being able to place a bid', 'yith-auctions-for-woocommerce' ),
        'fields' => array(
            'class'             => 'ywcact-product-metabox-price wc_input_price ywcact-data-validation',
            'type'              => 'text',
            'value'             => $product && $auction_product ? $product->get_fee_amount( 'edit' ) : '',
            'id'                => '_yith_auction_fee_amount',
            'name'              => '_yith_auction_fee_amount',
            'custom_attributes' => array(
                'data-title-field' => esc_html__( 'Fee amount', 'yith-auctions-for-woocommerce' ),
                'data-validation'  => 'has_dependencies',
                'data-dependency'  => '#_yith_auction_fee_ask_onoff',
                'data-value'       => 'yes',
            ),
        ),
    )
);

yith_wcact_product_metabox_form_field(
    array(
        'class'  => 'form-field wc_auction_field yith-plugin-ui',
        'title'  => esc_html__( 'Override commissions fee options', 'yith-auctions-for-woocommerce' ),
        'desc'   => esc_html__( 'Enable to override the global options and set specific commission fee options for this auction', 'yith-auctions-for-woocommerce' ),
        'fields' => array(
            'class'   => 'ywcact-product-metabox-onoff',
            'type'    => 'onoff',
            'value'   => $product && $auction_product ? $product->get_commission_fee_onoff( 'edit' ) : 'no',
            'id'      => '_yith_auction_commission_fee_onoff',
            'name'    => '_yith_auction_commission_fee_onoff',
            'default' => 'no',
        ),
    )
);

yith_wcact_product_metabox_form_field(
    array(
        'class'  => 'form-field wc_auction_field yith-plugin-ui ywcact_show_if_commission_fee',
        'title'  => esc_html__( 'Apply commission fee for winner auction', 'yith-auctions-for-woocommerce' ),
        'desc'   => esc_html__( 'Enable to apply a specific commission fee for auction winner', 'yith-auctions-for-woocommerce' ),
        'fields' => array(
            'class'   => 'ywcact-product-metabox-onoff',
            'type'    => 'onoff',
            'value'   => $product && $auction_product ? $product->get_commission_apply_fee_onoff( 'edit' ) : 'no',
            'id'      => '_yith_auction_commission_apply_fee_onoff',
            'name'    => '_yith_auction_commission_apply_fee_onoff',
            'default' => 'no',
        ),
    )
);

yith_wcact_product_metabox_form_field(
    array(
        'class'  => 'form-field wc_auction_field yith-plugin-ui ywcact_show_if_commission_fee ywcact_show_if_apply_commission_fee',
        'title'  => esc_html__( 'Commission fee', 'yith-auctions-for-woocommerce' ),
        'desc'   => esc_html__( 'Set the commission fee for auction winner', 'yith-auctions-for-woocommerce' ),
        'fields' => array(
            'type'    => 'inline-fields',
            'fields'  => array(
                'value' => array(
                    'std'  => '',
                    'type' => 'number',
                    'min'  => 0,
                ),
                'unit'  => array(
                    'std'     => 'px',
                    'type'    => 'select',
                    'options' => array(
                        'fixed'      => get_woocommerce_currency_symbol() . ' - ' . esc_html__( 'Fixed price', 'yith-auctions-for-woocommerce' ),
                        'percentage' => esc_html__( '% of winner bid', 'yith-auctions-for-woocommerce' ),
                    ),
                    'class'   => 'wc-enhanced-select',
                ),
            ),
            'value'   => array(
                'value' => $product && $auction_product ? $product->get_commission_fee( 'edit' )['value'] : '',
                'unit'  => $product && $auction_product ? $product->get_commission_fee( 'edit' )['unit'] : '',
            ),
            'id'      => '_yith_auction_commission_fee',
            'name'    => '_yith_auction_commission_fee',
            'default' => 'no',
        ),
    )
);

yith_wcact_product_metabox_form_field(
    array(
        'class'  => 'form-field wc_auction_field yith-plugin-ui ywcact_show_if_commission_fee ywcact_show_if_apply_commission_fee',
        'title'  => esc_html__( 'Commission label', 'yith-auctions-for-woocommerce' ),
        'desc'   => esc_html__( 'Enter a label to identify the commission in checkout and product page. This will override general option', 'yith-auctions-for-woocommerce' ),
        'fields' => array(
            'class'   => 'ywcact-product-metabox-onoff',
            'type'    => 'text',
            'value'   => $product && $auction_product ? $product->get_commission_fee_label( 'edit' ) : '',
            'id'      => '_yith_auction_commission_label',
            'name'    => '_yith_auction_commission_label',
            'default' => '',
        ),
    )
);

yith_wcact_product_metabox_form_field(
    array(
        'class'  => 'form-field wc_auction_field yith-plugin-ui',
        'title'  => esc_html__( 'Override rescheduling options', 'yith-auctions-for-woocommerce' ),
        'desc'   => esc_html__( 'Enable to override the global options and set specific rescheduling options for this auction.', 'yith-auctions-for-woocommerce' ),
        'fields' => array(
            'class'   => 'ywcact-product-metabox-onoff',
            'type'    => 'onoff',
            'value'   => $product && $auction_product ? yith_wcact_field_onoff_value( 'reschedule_onoff', 'automatic_reschedule', $product ) : apply_filters( 'yith_wcact_metabox_default_value', 'no', 'reschedule_onoff' ),
            'id'      => '_yith_auction_reschedule_onoff',
            'name'    => '_yith_auction_reschedule_onoff',
            'default' => 'no',
        ),
    )
);

yith_wcact_product_metabox_form_field(
    array(
        'class'  => 'form-field wc_auction_field yith-plugin-ui ywcact_show_if_reschedule',
        'title'  => esc_html__( 'Reschedule ended auctions without bids', 'yith-auctions-for-woocommerce' ),
        'desc'   => esc_html__( 'Enable to automatically reschedule ended auctions without bid.', 'yith-auctions-for-woocommerce' ),
        'fields' => array(
            'class'   => 'ywcact-product-metabox-onoff',
            'type'    => 'onoff',
            'value'   => $product && $auction_product ? yith_wcact_field_onoff_value( 'reschedule_closed_without_bids_onoff', 'automatic_reschedule', $product ) : apply_filters( 'yith_wcact_metabox_default_value', 'no', 'reschedule_closed_without_bids_onoff' ),
            'id'      => '_yith_auction_reschedule_closed_without_bids_onoff',
            'name'    => '_yith_auction_reschedule_closed_without_bids_onoff',
            'default' => 'no',
        ),
    )
);

yith_wcact_product_metabox_form_field(
    array(
        'class'  => 'form-field wc_auction_field yith-plugin-ui ywcact_show_if_reschedule yith-ywcact-reschedule-ended-auctions-wrap',
        'title'  => esc_html__( 'Reschedule ended auctions with the reserve price not reached', 'yith-auctions-for-woocommerce' ),
        'desc'   => esc_html__( 'Enable to automatically reschedule ended auctions if the reserve price was not reached by any submitted bids.', 'yith-auctions-for-woocommerce' ),
        'fields' => array(
            'class'   => 'ywcact-product-metabox-onoff',
            'type'    => 'onoff',
            'value'   => $product && $auction_product ? $product->get_reschedule_reserve_no_reached_onoff() : apply_filters( 'yith_wcact_metabox_default_value', 'no', 'reschedule_reserve_no_reached_onoff' ),
            'id'      => '_yith_auction_reschedule_reserve_no_reached_onoff',
            'name'    => '_yith_auction_reschedule_reserve_no_reached_onoff',
            /**
             * APPLY_FILTERS: yith_wcact_auction_reschedule_reserve_no_reached_onoff_default
             *
             * Filter the default value of the field to set whether reschedule ended auctions when the reserve price has not been reached.
             *
             * @param string $default_value Default value
             *
             * @return string
             */
            'default' => apply_filters( 'yith_wcact_auction_reschedule_reserve_no_reached_onoff_default', 'no' ),
        ),
    )
);

yith_wcact_product_metabox_form_field(
    array(
        'class'  => 'form-field wc_auction_field yith-plugin-ui ywcact_show_if_reschedule ywcact_show_if_reschedule_reserve_price ywcact_show_if_reschedule_without_bids',
        'title'  => esc_html__( 'Auctions will be rescheduled for another', 'yith-auctions-for-woocommerce' ),
        'desc'   => esc_html__( 'Set the length of time for which the auction will run again. The auction will reset itself to the original auction product settings and all previous bids will be removed.', 'yith-auctions-for-woocommerce' ),
        'fields' => array(
            'class'             => 'ywcact-product-metabox-custom',
            'type'              => 'custom',
            'yith-wcact-type'   => 'product-reschedule',
            'yith-wcact-values' => array(
                'automatic_reschedule'      => $product && $auction_product ? $product->get_automatic_reschedule( 'edit' ) : '',
                'automatic_reschedule_unit' => $product && $auction_product ? $product->get_automatic_reschedule_auction_unit( 'edit' ) : '',
                'options'                   => yith_wcact_get_select_time_values(),
            ),
            'action'            => 'yith_wcact_product_custom_fields',
        ),
    )
);

yith_wcact_product_metabox_form_field(
    array(
        'class'  => 'form-field wc_auction_field yith-plugin-ui',
        'title'  => esc_html__( 'Override overtime options', 'yith-auctions-for-woocommerce' ),
        'desc'   => esc_html__( 'Enable to override the global options and set specific overtime options for this auction.', 'yith-auctions-for-woocommerce' ),
        'fields' => array(
            'class'   => 'ywcact-product-metabox-onoff',
            'type'    => 'onoff',
            'value'   => $product && $auction_product ? yith_wcact_field_onoff_value( 'overtime_onoff', 'check_time_for_overtime_option', $product ) : 'no',
            'id'      => '_yith_auction_overtime_onoff',
            'name'    => '_yith_auction_overtime_onoff',
            'default' => 'no',
        ),
    )
);

yith_wcact_product_metabox_form_field(
    array(
        'class'  => 'form-field wc_auction_field yith-plugin-ui ywcact_show_if_overtime',
        'title'  => esc_html__( 'Set overtime', 'yith-auctions-for-woocommerce' ),
        'desc'   => esc_html__( 'Enable to extend the auction duration if someone puts a bid when the auction is about to end.', 'yith-auctions-for-woocommerce' ),
        'fields' => array(
            'class'   => 'ywcact-product-metabox-onoff',
            'type'    => 'onoff',
            'value'   => $product && $auction_product ? yith_wcact_field_onoff_value( 'overtime_set_onoff', 'check_time_for_overtime_option', $product ) : 'no',
            'id'      => '_yith_auction_overtime_set_onoff',
            'name'    => '_yith_auction_overtime_set_onoff',
            'default' => 'no',
        ),
    )
);

yith_wcact_product_metabox_form_field(
    array(
        'class'  => 'form-field wc_auction_field yith-plugin-ui ywcact_show_if_overtime ywcact_show_if_overtime_set',
        'title'  => esc_html__( 'Override settings', 'yith-auctions-for-woocommerce' ),
        'desc'   => esc_html__( 'Set the overtime rule when the auction is about to end.', 'yith-auctions-for-woocommerce' ),
        'fields' => array(
            'class'             => 'ywcact-product-metabox-custom',
            'type'              => 'custom',
            'yith-wcact-type'   => 'product-overtime',
            'yith-wcact-values' => array(
                'minutes_before_overtime' => $product && $auction_product ? $product->get_check_time_for_overtime_option( 'edit' ) : '',
                'overtime_minutes'        => $product && $auction_product ? $product->get_overtime_option( 'edit' ) : '',
            ),
            'action'            => 'yith_wcact_product_custom_fields',
        ),
    )
);