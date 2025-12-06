<?php
/**
 * General tab view
 *
 * @package YITH\Auctions\Views\Auction-tab
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
} // Exit if accessed directly


yith_wcact_product_metabox_form_field(
	array(
		'class'  => 'form-field wc_auction_field yith-plugin-ui',
		/**
		 * APPLY_FILTERS: yith_wcact_item_condition_label
		 *
		 * Filter the item condition label.
		 *
		 * @param string Label text
		 *
		 * @return string
		 */
		'title'  =>  apply_filters( 'yith_wcact_item_condition_label', esc_html__( 'Item condition', 'yith-auctions-for-woocommerce' ) ),
		/**
		 * APPLY_FILTERS: yith_wcact_item_condition_desc
		 *
		 * Filter the item condition desc.
		 *
		 * @param string Label text
		 *
		 * @return string
		 */
		'desc'   => apply_filters( 'yith_wcact_item_condition_desc', esc_html__( 'Optional: Enter the item condition (new, used, damaged...)', 'yith-auctions-for-woocommerce' ) ),
		'fields' => array(
			'class' => 'ywcact-product-metabox-text',
			'type'  => 'text',
			'value' => $product && $auction_product ? $product->get_item_condition( 'edit' ) : '',
			'id'    => '_yith_wcact_item_condition',
			'name'  => '_yith_wcact_item_condition',
		),
	)
);
yith_wcact_product_metabox_form_field(
	array(
		'class'  => 'form-field wc_auction_field yith-plugin-ui ywcact-product-metabox-radio-container',
		/**
		 * APPLY_FILTERS: yith_wcact_auction_type_label
		 *
		 * Filter the auction type label.
		 *
		 * @param string Label text
		 *
		 * @return string
		 */
		'title'  => apply_filters( 'yith_wcact_auction_type_label', esc_html__( 'Auction type', 'yith-auctions-for-woocommerce' ) ),
		/**
		 * APPLY_FILTERS: yith_wcact_auction_type_desc
		 *
		 * Filter the auction type desc.
		 *
		 * @param string Label text
		 *
		 * @return string
		 */
		'desc'   => apply_filters( 'yith_wcact_auction_type_desc', esc_html__( 'Choose the auction type. In a normal auction, the higher bid wins, in a reverse auction, the lower bid wins.', 'yith-auctions-for-woocommerce' ) ),
		'fields' => array(
			'class'   => 'ywcact-product-metabox-radio',
			'type'    => 'radio',
			/**
			 * APPLY_FILTERS: yith_wcact_auction_type_product_options_default
			 *
			 * Filter the default auction type value.
			 *
			 * @param string $default_value Default value
			 *
			 * @return string
			 */
			'value'   => $product && $auction_product ? $product->get_auction_type( 'edit' ) : apply_filters( 'yith_wcact_auction_type_product_options_default', 'normal' ),
			'id'      => '_yith_wcact_auction_type',
			'name'    => '_yith_wcact_auction_type',
			/**
			 * APPLY_FILTERS: yith_wcact_auction_type_product_options
			 *
			 * Filter the array with the auction type options.
			 *
			 * @param array $auction_type_options Auction type options
			 *
			 * @return array
			 */
			'options' => apply_filters(
				'yith_wcact_auction_type_product_options',
				array(
					'normal'  => esc_html__( 'Normal', 'yith-auctions-for-woocommerce' ),
					'reverse' => esc_html__( 'Reverse', 'yith-auctions-for-woocommerce' ),
				)
			),
			'default' => 'normal',
		),
	)
);
yith_wcact_product_metabox_form_field(
	array(
		'class'  => 'form-field wc_auction_field yith-plugin-ui',
		'title'  => esc_html__( 'Make sealed', 'yith-auctions-for-woocommerce' ),
		'desc'   => esc_html__( 'Enable if you want to make this a sealed auction. All bids will be hidden.', 'yith-auctions-for-woocommerce' ),
		'fields' => array(
			'class'   => 'ywcact-product-metabox-onoff',
			'type'    => 'onoff',
			/**
			 * APPLY_FILTERS: yith_wcact_metabox_default_value
			 *
			 * Filter the default field value in the metabox.
			 *
			 * @param string $value Value
			 * @param string $field Field
			 *
			 * @return string
			 */
			'value'   => $product && $auction_product ? $product->get_auction_sealed( 'edit' ) : apply_filters( 'yith_wcact_metabox_default_value', 'no', 'auction_sealed' ),
			'id'      => '_yith_wcact_auction_sealed',
			'name'    => '_yith_wcact_auction_sealed',
			'default' => 'no',
		),
	)
);

if ( $product && 'auction' === $product->get_type() ) {
	yit_delete_prop( $product, 'yith_wcact_new_bid' );

	$datetime     = $product->get_start_date();
	$from_auction = $datetime ? absint( $datetime ) : '';
	$from_auction = $from_auction ? get_date_from_gmt( gmdate( 'Y-m-d H:i:s', $from_auction ) ) : '';
	$datetime     = $product->get_end_date();
	$to_auction   = $datetime ? absint( $datetime ) : '';
	$to_auction   = $to_auction ? get_date_from_gmt( gmdate( 'Y-m-d H:i:s', $to_auction ) ) : '';
} else {
	$from_auction = '';
	$to_auction   = '';
}

$start_date_field = array(
	'id'    => '_yith_auction_for',
	'name'  => '_yith_auction_for',
	'type'  => 'datepicker',
	'class' => 'yith-wcact-datetimepicker ywcact-data-validation',
	'data'  => array(
		'date-format' => 'yy-mm-dd',
		'min-date'    => 0,
		'placeholder' => __( 'From', 'yith-auctions-for-woocommerce' ),
		'title-field' => __( 'Start time', 'yith-auctions-for-woocommerce' ),
		'validation'  => 'has_value',
	),
	'value' => $from_auction,
);

$end_date_field = array(
	'id'    => '_yith_auction_to',
	'name'  => '_yith_auction_to',
	'type'  => 'datepicker',
	'class' => 'yith-wcact-datetimepicker ywcact-data-validation',
	'data'  => array(
		'date-format' => 'yy-mm-dd',
		'min-date'    => 0,
		'placeholder' => __( 'To', 'yith-auctions-for-woocommerce' ),
		'title-field' => __( 'End time', 'yith-auctions-for-woocommerce' ),
		'validation'  => 'has_value',
	),
	'value' => $to_auction,
);

/**
 * APPLY_FILTERS: yith_wcact_show_auction_dates
 *
 * Filter whether to show the auction date fields in the product in the backend.
 *
 * @param bool       $show_auction_dates Whether to show if the winner email has been sent or not
 * @param WC_Product $auction_product    Product object
 *
 * @return bool
 */
if ( apply_filters( 'yith_wcact_show_auction_dates', true, $product ) ) {
	?>
	<div class="yith-wcact-form-field form-field wc_auction_field yith-plugin-ui wc_auction_dates">
		<label for="wc_auction_dates_from">
			<?php 
			/**
			 * APPLY_FILTERS: yith_wcact_auction_dates_label
			 *
			 * Filter the auction dates label.
			 *
			 * @param string Label text
			 *
			 * @return string
			 */
			echo apply_filters( 'yith_wcact_auction_dates_label', esc_html__( 'Auction Dates', 'yith-auctions-for-woocommerce' ) ); ?>
			<span class="required ywcact-required">*</span>
		</label>
		<div class="yith-wcact-form-field__content">
			<div class="yith-wcact-auction-dates-start">
				<?php yith_plugin_fw_get_field( $start_date_field, true ); ?>
				<span class="yith-icon yith-icon-calendar yith-icon--right-overlay"></span>
			</div>
			<div class="yith-wcact-auction-dates-end">
				<?php yith_plugin_fw_get_field( $end_date_field, true ); ?>
				<span class="yith-icon yith-icon-calendar yith-icon--right-overlay"></span>
			</div>
		</div>
		<div class="yith-wcact-form-field__description">
			<?php
			/**
			 * APPLY_FILTERS: yith_wcact_auction_dates_desc
			 *
			 * Filter the auction dates desc.
			 *
			 * @param string Label text
			 *
			 * @return string
			 */
			echo apply_filters( 'yith_wcact_auction_dates_desc', esc_html__( 'Set a start and end time for this auction', 'yith-auctions-for-woocommerce' ) ); ?>
		</div>
	</div>
	<?php
}

if ( $product && 'auction' === $product->get_type() && ( $product->is_closed() || 'outofstock' === $product->get_stock_status() ) ) {
	echo '<div id="yith-reshedule">';
	echo '<p class="form-field wc_auction_reshedule"><input type="button" class="button yith-plugin-fw__button--primary" id="reshedule_button" value="' . esc_html__( 'Re-schedule', 'yith-auctions-for-woocommerce' ) . '"></p>';
	echo '<p class="form-field" id="yith-reshedule-notice-admin">' . esc_html__( ' Change the dates and click on the update button to re-schedule the auction', 'yith-auctions-for-woocommerce' ) . '</p>';
	echo '</div>';
}
