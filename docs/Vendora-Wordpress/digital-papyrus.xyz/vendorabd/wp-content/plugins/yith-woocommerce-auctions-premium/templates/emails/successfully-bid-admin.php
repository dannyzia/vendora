<?php
/**
 * Email for user when another user just overbid your maximun bid
 *
 * @author  YITH <plugins@yithemes.com>
 * @package YITH\Auctions\Templates\Emails
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

$args_email = $object['args'];
$user_link  = add_query_arg( 'user_id', $args_email['user_id'], admin_url( 'user-edit.php' ) );

do_action( 'woocommerce_email_header', $email_heading, $email );

?>

<p>
	<?php
	// translators: %1$s is the bidder username. %2$s is the bid amount.
	echo wp_kses_post( __( 'Hi admin, ', 'yith-auctions-for-woocommerce' ) );
	?>
</p>
<p>
	<?php
	$user = '<a href=' . esc_url( $user_link ) . '>' . wp_kses_post( $object['user_name'] ) . '</a>';
	// translators: %1$s is the bidder username. %2$s is the bid amount.
	echo wp_kses_post( sprintf( __( 'The user %1$s added a bid of %2$s successfully for the auction:', 'yith-auctions-for-woocommerce' ), $user, wc_price( $args_email['bid'] ) ) );
	?>
</p>

<?php

$args = array(
	'product'      => $object['product'],
	'url'          => $object['url_product'],
	'product_name' => $object['product_name'],
);

wc_get_template( 'product-email.php', $args, '', YITH_WCACT_PATH . 'templates/emails/product-emails/' );
?>
<div style="padding-top: 10px; padding-bottom: 10px;">
	<p><?php echo esc_html__( 'Regards,', 'yith-auctions-for-woocommerce' ); ?></p>
	<p><?php echo wp_kses_post( get_bloginfo( 'name' ) . ' ' . esc_html__( 'Staff', 'yith-auctions-for-woocommerce' ) ); ?></p>
</div>

<?php
do_action( 'woocommerce_email_footer', $email );
