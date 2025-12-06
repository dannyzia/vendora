<?php
/**
 * Admin auction status template
 *
 * @package YITH\Auctions\Templates\Admin
 */

$product = wc_get_product( $post_id );

$datetime    = $product->get_end_date();
$to_auction  = $datetime ? absint( $datetime ) : '';
$date_format = get_option( 'yith_wcact_general_date_format', 'j/n/Y' );
$time_format = get_option( 'yith_wcact_general_time_format', 'H:i:s' );
$to_auction  = $to_auction ? gmdate( $date_format . ' ' . $time_format, $to_auction ) : '';
$instance    = YITH_Auctions()->bids;
$max_bidder  = $instance->get_max_bid( $product->get_id() );

if ( $max_bidder ) {
	$user     = get_user_by( 'id', $max_bidder->user_id );
	$username = ( $user ) ? $user->data->user_nicename : 'anonymous';
}

$auction_status = $product->get_auction_status();
switch ( $auction_status ) {
	case 'non-started':
		$auction_status_desc = esc_attr__( 'Scheduled', 'yith-auctions-for-woocommerce' );
		break;

	case 'started':
		$auction_status_desc = esc_attr__( 'In progress', 'yith-auctions-for-woocommerce' );
		break;

	case 'finished':
		$auction_status_desc = esc_attr__( 'Ended', 'yith-auctions-for-woocommerce' );
		break;

	case 'started-reached-reserve':
		$auction_status_desc = esc_attr__( 'In progress - Reserve price not exceeded yet', 'yith-auctions-for-woocommerce' );
		break;

	case 'finished-reached-reserve':
		$auction_status_desc = esc_attr__( 'Ended and not exceeded the reserve price', 'yith-auctions-for-woocommerce' );
		break;

	case 'finnish-buy-now':
		$auction_status_desc = esc_attr__( 'Purchased through buy now', 'yith-auctions-for-woocommerce' );
		break;
}


?>

<div class="yith-wcact-admin-auction-status <?php echo 'yith-wcact-status-' . esc_attr( $auction_status ); ?>">
	<div class="yith-wcact-status-section">
		<span class="yith-wcact-title"><?php esc_html_e( 'Auction status:', 'yith-auctions-for-woocommerce' ); ?></span> <span><?php echo wp_kses_post( $auction_status_desc ); ?></span>
	</div>
	<div class="yith-wcact-status-section">
		<span class="yith-wcact-title"><?php esc_html_e( 'End time:', 'yith-auctions-for-woocommerce' ); ?></span> <span><?php echo wp_kses_post( $to_auction ); ?></span>
	</div>
	<?php if ( ! $product->is_closed() ) { ?>
		<?php if ( $max_bidder ) { ?>
			<div class="yith-wcact-status-section">
				<span class="yith-wcact-title"><?php esc_html_e( 'Highest bid:', 'yith-auctions-for-woocommerce' ); ?></span> <span><a href="user-edit.php?user_id=<?php echo absint( $max_bidder->user_id ); ?>"><?php echo wp_kses_post( $username ); ?></a></span>
			</div>
			<?php
		} else {
			?>
			<div class="yith-wcact-status-section">
				<span class="yith-wcact-title"><?php esc_html_e( 'Highest bid:', 'yith-auctions-for-woocommerce' ); ?></span> <span id=""> <?php esc_html_e( 'There is no bid for this item', 'yith-auctions-for-woocommerce' ); ?> </span>
			</div>
			<?php
		}
	} else {
		$winner_email        = $product->get_send_winner_email();
		$check_email_is_send = $product->get_meta( 'yith_wcact_winner_email_is_send', true );

		$user_id = $product->get_meta( 'yith_wcact_winner_email_send_custoner', true );
		$user    = get_user_by( 'id', $user_id );

		if ( $winner_email ) {
			/**
			 * APPLY_FILTERS: yith_wcact_check_email_is_send
			 *
			 * Filter whether to show if the winner email has been sent.
			 *
			 * @param bool       $check_email_is_send Whether to show if the winner email has been sent or not
			 * @param WC_Product $product             Product object
			 *
			 * @return bool
			 */
			if ( apply_filters( 'yith_wcact_check_email_is_send', $check_email_is_send, $product ) ) {
				$max_bidder = $product->get_meta( '_yith_wcact_winner_email_max_bidder', true );

				if ( is_object( $max_bidder ) && isset( $max_bidder->bid ) && $user instanceof WP_User ) {
					?>
					<div class="yith-wcact-status-section">
						<span class="yith-wcact-title"><?php esc_html_e( 'Winner:', 'yith-auctions-for-woocommerce' ); ?> </span>
						<span><a href="user-edit.php?user_id=<?php echo absint( $user_id ); ?>"><?php echo wp_kses_post( $user->user_login ); ?></a> (<?php echo wp_kses_post( $user->data->user_email ); ?>) </span><span><?php echo wp_kses_post( wc_price( $product->get_price() ) ); ?></span>

						<?php echo '<input type="button" class="button yith-wcact-resend-winner-email" id="yith-wcact-send-winner-email" value="' . esc_html__( 'Send Winner Email', 'yith-auctions-for-woocommerce' ) . '">'; ?>
					</div>
					<?php
				}
			} elseif ( $product->get_meta( 'yith_wcact_winner_email_is_not_send', true ) ) {
				$why_is_not_send = $product->get_meta( 'yith_wcact_winner_email_is_not_send', true );
				?>
				<?php esc_html_e( 'Email is send to:', 'yith-auctions-for-woocommerce' ); ?>
				<span><?php esc_html_e( 'Error send the email', 'yith-auctions-for-woocommerce' ); ?></span>
				<p class="form-field"><?php echo wp_kses_post( $why_is_not_send ); ?> </p>
				<?php echo '<input type="button" class="button" id="yith-wcact-send-winner-email" value="' . esc_html__( 'Send Winner Email', 'yith-auctions-for-woocommerce' ) . '">'; ?>
				<?php
			}
		} else {
			if ( $max_bidder ) {
				echo esc_html( __( 'An error occurred while sending Winner email', 'yith-auctions-for-woocommerce' ) );
				echo '<input type="button" class="button" id="yith-wcact-send-winner-email" value="' . esc_html__( 'Send Winner Email', 'yith-auctions-for-woocommerce' ) . '">';
			} else {
				echo esc_html( __( 'Auction ended without bids', 'yith-auctions-for-woocommerce' ) );
			}
		} //Todo create an else in order to allow resend winner email if it's fail
		?>
	<?php } ?>
</div>
