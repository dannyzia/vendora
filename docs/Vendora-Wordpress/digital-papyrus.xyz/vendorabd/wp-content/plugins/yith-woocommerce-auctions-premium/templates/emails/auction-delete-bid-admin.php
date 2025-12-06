<?php
/**
 * Email for admin when the admin delete the bid for the customer
 *
 * @author  YITH <plugins@yithemes.com>
 * @package YITH\Auctions\Templates\Emails
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

do_action( 'woocommerce_email_header', $email_heading, $email );

$user_link = add_query_arg( 'user_id', $object['user_id'], admin_url( 'user-edit.php' ) );
$user      = '<a href=' . esc_url( $user_link ) . '>' . wp_kses_post( $object['user_name'] ) . '</a>';

?>

<p>
	<?php
	// translators: %1$s is the bidder username. %2$s is the bid amount.
	echo wp_kses_post( sprintf( __( 'The bid of %1$s made by %2$s was successfully removed for the following auction:', 'yith-auctions-for-woocommerce' ), wc_price( $object['args']['bid'] ), $user ) );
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
	<p>
		<?php
		// translators: %s is the blog name.
		printf( esc_html__( '%s Staff ', 'yith-auctions-for-woocommerce' ), esc_html( wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) ) );
		?>
	</p>
</div>

<?php
do_action( 'woocommerce_email_footer', $email );
