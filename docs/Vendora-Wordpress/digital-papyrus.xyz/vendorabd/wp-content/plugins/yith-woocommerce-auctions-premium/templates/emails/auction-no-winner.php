<?php
/**
 * Email for user when the user is the winner of the auction
 *
 * @author  YITH <plugins@yithemes.com>
 * @package YITH\Auctions\Templates\Emails
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

do_action( 'woocommerce_email_header', $email_heading, $email );

?>

<p>
	<?php
	// translators: %s is the bidder username.
	echo wp_kses_post( $object['user_name'] );
	?>
</p>
<p>
	<?php
	// translators: %s is the bidder username.
	echo wp_kses_post( __( 'we\'re sorry but you are not the winner of the auction:', 'yith-auctions-for-woocommerce' ) );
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

<div>
	<p><?php esc_html_e( 'Thank you for your participation!', 'yith-auctions-for-woocommerce' ); ?></p>
</div>
<div style="padding-top: 10px; padding-bottom: 10px;">
	<p><?php echo esc_html__( 'Regards,', 'yith-auctions-for-woocommerce' ); ?></p>
	<p><?php echo wp_kses_post( get_bloginfo( 'name' ) ) . ' ' . esc_html__( 'Staff', 'yith-auctions-for-woocommerce' ); ?></p>
</div>
<?php

do_action( 'woocommerce_email_footer', $email );
