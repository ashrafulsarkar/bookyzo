<?php
/**
 * The "confirm your email address" page a new customer account's email
 * links to. Standalone, like manage-booking.php, and overridable via a
 * theme's own bookyzo/confirm-email.php.
 *
 * @var string $state     'confirm' | 'login' | 'done' | 'error'
 * @var string $email     The account's email address ('' for 'error').
 * @var int    $user_id
 * @var int    $expires
 * @var string $token
 * @var string $action    admin-post.php action name for the confirm form.
 * @var string $login_url Logs in and comes back to this page.
 */

defined( 'ABSPATH' ) || exit;

$byzo_business_name = BYZO_Settings::get()['business_name'];
$byzo_contact_email = get_option( 'admin_email' );
?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<meta name="robots" content="noindex, nofollow">
	<meta name="referrer" content="same-origin">
	<title><?php esc_html_e( 'Confirm your email address', 'bookyzo' ); ?></title>
	<?php wp_print_styles( 'byzo-standalone-page' ); ?>
</head>
<body>
	<div class="byzo-manage-card">
		<p class="byzo-manage-business"><?php echo esc_html( $byzo_business_name ); ?></p>

		<?php if ( 'done' === $state ) : ?>
			<div class="byzo-manage-icon">✓</div>
			<h1><?php esc_html_e( 'Email address confirmed', 'bookyzo' ); ?></h1>
			<p><?php esc_html_e( 'Your bookings now show in your account.', 'bookyzo' ); ?></p>

		<?php elseif ( 'confirm' === $state ) : ?>
			<h1><?php esc_html_e( 'Confirm your email address', 'bookyzo' ); ?></h1>
			<?php /* translators: %s: the account's email address */ ?>
			<p><?php printf( esc_html__( 'Bookings made with %s will show in your account.', 'bookyzo' ), '<strong>' . esc_html( $email ) . '</strong>' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="<?php echo esc_attr( $action ); ?>">
				<input type="hidden" name="uid" value="<?php echo esc_attr( $user_id ); ?>">
				<input type="hidden" name="expires" value="<?php echo esc_attr( $expires ); ?>">
				<input type="hidden" name="token" value="<?php echo esc_attr( $token ); ?>">
				<?php wp_nonce_field( $action ); ?>
				<button type="submit" class="byzo-manage-btn byzo-manage-btn--primary"><?php esc_html_e( 'Confirm', 'bookyzo' ); ?></button>
			</form>

		<?php elseif ( 'login' === $state ) : ?>
			<h1><?php esc_html_e( 'Log in to confirm', 'bookyzo' ); ?></h1>
			<?php /* translators: %s: the account's email address */ ?>
			<p><?php printf( esc_html__( 'Log in as %s to confirm this email address.', 'bookyzo' ), '<strong>' . esc_html( $email ) . '</strong>' ); ?></p>
			<p><a class="byzo-manage-btn byzo-manage-btn--primary" style="text-decoration:none" href="<?php echo esc_url( $login_url ); ?>"><?php esc_html_e( 'Log in', 'bookyzo' ); ?></a></p>
			<p><?php esc_html_e( "Didn't create this account? You can close this page: the account can't see any of your bookings.", 'bookyzo' ); ?></p>

		<?php else : ?>
			<h1><?php esc_html_e( 'This link has expired', 'bookyzo' ); ?></h1>
			<p><?php esc_html_e( 'Log in to your account and ask for a new confirmation email.', 'bookyzo' ); ?></p>
		<?php endif; ?>

		<p class="byzo-manage-contact">
			<?php
			printf(
				/* translators: 1: contact email link, 2: link to the site */
				esc_html__( 'Questions? Email %1$s or visit %2$s.', 'bookyzo' ),
				'<a href="mailto:' . esc_attr( $byzo_contact_email ) . '">' . esc_html( $byzo_contact_email ) . '</a>',
				'<a href="' . esc_url( home_url( '/' ) ) . '">' . esc_html( $byzo_business_name ) . '</a>'
			);
			?>
		</p>
	</div>
</body>
</html>
