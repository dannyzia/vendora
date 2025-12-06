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

$user_link = add_query_arg( 'user_id', $object['user_id'], admin_url( 'user-edit.php' ) );

do_action( 'woocommerce_email_header', $email_heading, $email );

?>

<p><?php printf( esc_html__( 'Hi admin,', 'yith-auctions-for-woocommerce' ) ); ?></p>
<p><?php printf( esc_html__( 'We would like to inform you that the auction for the item below has ended and has been won by: ', 'yith-auctions-for-woocommerce' ) ); ?><a href="<?php echo esc_url( $user_link ); ?>"><?php echo wp_kses_post( $object['user_name'] ); ?></a></p>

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
	<p>
		<?php
		// translators: %s is the blog name.
		printf( esc_html__( '%s Staff ', 'yith-auctions-for-woocommerce' ), esc_html( wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) ) );
		?>
	</p>
</div>
<?php

do_action( 'woocommerce_email_footer', $email );
