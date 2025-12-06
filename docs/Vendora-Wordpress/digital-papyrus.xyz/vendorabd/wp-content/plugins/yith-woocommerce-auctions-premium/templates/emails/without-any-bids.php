<?php
/**
 * Email for admin when without any bids
 *
 * @author  YITH <plugins@yithemes.com>
 * @package YITH\Auctions\Templates\Emails
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

do_action( 'woocommerce_email_header', $email_heading, $email );

?>

<p><?php printf( esc_html__( 'Hi admin, ', 'yith-auctions-for-woocommerce' ) ); ?></p>
<p><?php printf( esc_html__( 'we would like to inform you that the auction below doesn\'t have any bids:', 'yith-auctions-for-woocommerce' ) ); ?></p>

<?php

$args = array(
	'product'      => $object['product'],
	'url'          => $object['url_product'],
	'product_name' => $object['product_name'],
);

wc_get_template( 'product-email.php', $args, '', YITH_WCACT_PATH . 'templates/emails/product-emails/' );

?>

<div>
	<p><?php esc_html_e( 'If you want to take another action with the item, click this', 'yith-auctions-for-woocommerce' ); ?> <a href="<?php echo esc_url( $object['url_product'] ); ?>"><?php esc_html_e( 'link', 'yith-auctions-for-woocommerce' ); ?></a></p>
</div>
<div style="padding-top: 10px; padding-bottom: 10px;">
	<p><?php echo esc_html__( 'Regards,', 'yith-auctions-for-woocommerce' ); ?></p>
	<p>
		<?php
		// translators: %s is the blog name.
		printf( esc_html__( '%s Staff ', 'yith-auctions-for-woocommerce' ), esc_html( wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) ) );
		?>
	</p>
</div>
<?php

do_action( 'woocommerce_email_footer', $email );
