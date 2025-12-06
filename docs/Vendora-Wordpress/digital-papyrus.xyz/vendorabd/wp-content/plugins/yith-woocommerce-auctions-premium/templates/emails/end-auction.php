<?php
/**
 * Email for user when end auction
 *
 * @author YITH <plugins@yithemes.com>
 * @package YITH\Auctions\Templates\Emails
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
$base      = get_option( 'woocommerce_email_base_color' );
$base_text = wc_light_or_dark( $base, '#202020', '#ffffff' );
do_action( 'woocommerce_email_header', $email_heading, $email );

?>

<p>
	<?php
	// translators: %s is the bidder username.
	echo wp_kses_post( sprintf( __( 'Hi %s,', 'yith-auctions-for-woocommerce' ), $object['user_name'] ) );
	?>
</p>
<p>
	<?php
	// translators: %1$s is the URL of the auction product. %2$s is the auction product name.
	echo wp_kses_post( sprintf( __( 'The auction for the item <a href="%1$s">%2$s</a> is about to end:', 'yith-auctions-for-woocommerce' ), $object['url_product'], $object['product_name'], ) );
	?>
</p>

<?php

$args = array(
	'product'            => $object['product'],
	'url'                => $object['url_product'],
	'product_name'       => $object['product_name'],
	'show_auction_end'   => true,
	'auction_end_number' => $object['number'],
	'auction_end_time'   => $object['time'],
);

wc_get_template( 'product-email.php', $args, '', YITH_WCACT_PATH . 'templates/emails/product-emails/' );

?>

<p><?php esc_html_e( 'You can still place a new bid:', 'yith-auctions-for-woocommerce' ); ?></p>
<div style="text-align: left; margin-top: 20px !important; margin-bottom: 10px !important;">
	<a style="padding:10px 50px !important;font-size: 12px !important; background: <?php echo esc_attr( $base ); ?> !important; color: <?php echo esc_attr( $base_text ); ?> !important; text-decoration: none!important; text-transform: uppercase!important; font-family: 'Helvetica Neue', Helvetica, Roboto, Arial, sans-serif !important;font-weight: 800 !important; border-radius: 3px !important; display: inline-block !important;" href="<?php echo esc_url( $object['url_product'] ); ?>"><?php esc_html_e( 'Place a new bid', 'yith-auctions-for-woocommerce' ); ?></a>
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
