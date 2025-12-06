<?php
/**
 * Email for admin when without any bids
 *
 * @author  YITH <plugins@yithemes.com>
 * @package YITH\Auctions\Templates\Emails
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;// Exit if accessed directly.
}

do_action( 'woocommerce_email_header', $email_heading, $email );

?>

<p><?php printf( esc_html__( 'Hi,', 'yith-auctions-for-woocommerce' ) ); ?></p>
<p><?php printf( esc_html__( 'We would like to inform you that the auction for the item below has ended and has been won by: ', 'yith-auctions-for-woocommerce' ) ); ?><span><?php echo wp_kses_post( $object['user_name'] ); ?></span></p>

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
