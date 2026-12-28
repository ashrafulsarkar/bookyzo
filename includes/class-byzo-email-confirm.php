<?php
defined( 'ABSPATH' ) || exit;

/**
 * Confirms that a customer account's email address belongs to the person
 * who registered it, before the account is linked to a customer record.
 *
 * A customer record holds every booking ever made with that email, so
 * linking on registration alone handed a guest's bookings (and the right
 * to cancel them) to anyone who typed the guest's address. Now an account
 * starts unlinked, and BYZO_Customer_Auth/the bookings controller only
 * create the login. This class is the ONLY place that sets
 * `customers.wp_user_id`; everything scoped by
 * BYZO_Customer::get_by_wp_user_id() stays empty until then.
 *
 * Confirming takes BOTH the emailed token (proof of the mailbox) and a
 * session for that same account. The token alone isn't enough on purpose:
 * the real owner of an address someone else registered may well click the
 * button, and that must not open their bookings to the other person.
 *
 * Same shape as BYZO_Booking_Cancel: a standalone GET page that changes
 * nothing, with a button that POSTs (mail scanners open links).
 */
class BYZO_Email_Confirm {

	const QUERY_VAR      = 'byzo_confirm_email';
	const ACTION_CONFIRM = 'byzo_confirm_email';
	const ACTION_RESEND  = 'byzo_resend_confirmation';
	const LIFETIME       = 3 * DAY_IN_SECONDS;

	public static function init() {
		add_action( 'template_redirect', array( __CLASS__, 'maybe_render_page' ) );
		add_action( 'admin_post_' . self::ACTION_CONFIRM, array( __CLASS__, 'handle_confirm' ) );
		add_action( 'admin_post_nopriv_' . self::ACTION_CONFIRM, array( __CLASS__, 'handle_confirm' ) );
		add_action( 'admin_post_' . self::ACTION_RESEND, array( __CLASS__, 'handle_resend' ) );
	}

	/**
	 * Whether this is a customer account whose email isn't confirmed yet.
	 * The link itself is the record of it, so there is no second flag that
	 * could disagree with what the account can actually see.
	 *
	 * @param WP_User $user
	 */
	public static function is_pending( $user ) {
		return $user instanceof WP_User
			&& in_array( 'byzo_customer', (array) $user->roles, true )
			&& ! BYZO_Customer::get_by_wp_user_id( $user->ID );
	}

	/**
	 * Bound to the account, its current email and an expiry. The prefix
	 * keeps it from ever matching another token signed with the same salt.
	 */
	private static function token( $user, $expires ) {
		return hash_hmac( 'sha256', 'confirm-email|' . $user->ID . '|' . strtolower( $user->user_email ) . '|' . $expires, wp_salt( 'auth' ) );
	}

	public static function verify( $user, $expires, $token ) {
		return $user instanceof WP_User
			&& (int) $expires >= time()
			&& hash_equals( self::token( $user, (int) $expires ), (string) $token );
	}

	private static function page_url( $user_id, $expires, $token ) {
		return add_query_arg(
			array(
				self::QUERY_VAR => 1,
				'uid'           => (int) $user_id,
				'expires'       => (int) $expires,
				'token'         => $token,
			),
			home_url( '/' )
		);
	}

	public static function build_link( $user ) {
		$expires = time() + self::LIFETIME;

		return self::page_url( $user->ID, $expires, self::token( $user, $expires ) );
	}

	/**
	 * Emails the confirmation link. The name the visitor typed is left out:
	 * the address is unproven, so nothing they wrote is mailed to it.
	 */
	public static function send( $user_id ) {
		$user = get_userdata( $user_id );
		if ( ! self::is_pending( $user ) ) {
			return;
		}

		$business = BYZO_Settings::get()['business_name'];

		/* translators: %s: business name */
		$subject = sprintf( __( 'Confirm your email address for %s', 'bookyzo' ), $business );

		$body = implode(
			"\n\n",
			array(
				/* translators: %s: business name */
				sprintf( __( 'An account at %s was created with this email address. To see your bookings in it, open this link and confirm:', 'bookyzo' ), $business ),
				self::build_link( $user ),
				__( 'The link works for 3 days, and you need to be logged in to the account.', 'bookyzo' ),
				__( "If you didn't create this account, ignore this email. The account can't see any of your bookings.", 'bookyzo' ),
			)
		);

		$message = byzo_get_template( 'emails/notification.php', array( 'body' => $body ) );

		wp_mail( $user->user_email, $subject, '' === $message ? $body : $message );
	}

	/**
	 * Links the account to its customer record: the one its guest bookings
	 * already made, or a new one.
	 *
	 * @param int    $user_id The account the link was made for.
	 * @param int    $expires
	 * @param string $token
	 * @return true|WP_Error
	 */
	public static function confirm( $user_id, $expires, $token ) {
		$user = get_userdata( $user_id );

		if ( ! BYZO_Customer_Auth::enabled() || ! self::verify( $user, $expires, $token ) ) {
			return new WP_Error( 'byzo_invalid_token', __( 'This link is invalid or has expired.', 'bookyzo' ), array( 'status' => 403 ) );
		}
		if ( get_current_user_id() !== (int) $user->ID ) {
			return new WP_Error( 'byzo_login_required', __( 'Log in to this account to confirm its email address.', 'bookyzo' ), array( 'status' => 403 ) );
		}
		if ( ! self::is_pending( $user ) ) {
			return true;
		}

		$customer_id = BYZO_Customer::upsert_by_email( $user->display_name, $user->user_email );
		if ( ! $customer_id ) {
			return new WP_Error( 'byzo_db_error', __( 'Could not confirm your email address. Please try again.', 'bookyzo' ) );
		}

		return BYZO_Customer::update( $customer_id, array( 'wp_user_id' => $user->ID ) );
	}

	public static function maybe_render_page() {
		if ( ! isset( $_GET[ self::QUERY_VAR ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only page render; confirming is a POST with its own nonce.
			return;
		}

		$user_id = isset( $_GET['uid'] ) ? absint( $_GET['uid'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- same.
		$expires = isset( $_GET['expires'] ) ? absint( $_GET['expires'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- same.
		$token   = isset( $_GET['token'] ) ? sanitize_text_field( wp_unslash( $_GET['token'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- same.

		nocache_headers();
		echo self::render( $user_id, $expires, $token ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the template escapes everything it outputs, see templates/confirm-email.php.

		exit;
	}

	/**
	 * The page's state is worked out fresh on every request, like
	 * BYZO_Booking_Cancel::render(). Public for the same testability reason.
	 */
	public static function render( $user_id, $expires, $token ) {
		$user  = get_userdata( $user_id );
		$state = 'error';

		if ( BYZO_Customer_Auth::enabled() && self::verify( $user, $expires, $token ) ) {
			if ( get_current_user_id() !== (int) $user->ID ) {
				$state = 'login';
			} else {
				$state = self::is_pending( $user ) ? 'confirm' : 'done';
			}
		}

		byzo_enqueue_standalone_page_style();

		return byzo_get_template(
			'confirm-email.php',
			array(
				'state'     => $state,
				'email'     => 'error' === $state ? '' : $user->user_email,
				'user_id'   => $user_id,
				'expires'   => $expires,
				'token'     => $token,
				'action'    => self::ACTION_CONFIRM,
				'login_url' => wp_login_url( self::page_url( $user_id, $expires, $token ) ),
			)
		);
	}

	public static function handle_confirm() {
		$nonce   = isset( $_POST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ) : '';
		$user_id = isset( $_POST['uid'] ) ? absint( $_POST['uid'] ) : 0;
		$expires = isset( $_POST['expires'] ) ? absint( $_POST['expires'] ) : 0;
		$token   = isset( $_POST['token'] ) ? sanitize_text_field( wp_unslash( $_POST['token'] ) ) : '';

		// A stale nonce only skips the confirm: the page below shows itself
		// again with a fresh one. So does any other failure, with its reason.
		if ( wp_verify_nonce( $nonce, self::ACTION_CONFIRM ) ) {
			self::confirm( $user_id, $expires, $token );
		}

		wp_safe_redirect( self::page_url( $user_id, $expires, $token ) );
		exit;
	}

	/**
	 * "Send it again" on the account page, at most once a minute.
	 */
	public static function handle_resend() {
		check_admin_referer( self::ACTION_RESEND );

		$user = wp_get_current_user();
		$key  = 'byzo_confirm_sent_' . $user->ID;
		if ( BYZO_Customer_Auth::enabled() && self::is_pending( $user ) && ! get_transient( $key ) ) {
			set_transient( $key, 1, MINUTE_IN_SECONDS );
			self::send( $user->ID );
		}

		wp_safe_redirect( BYZO_Customer_Auth::build_redirect_target( array( 'confirm' => 'sent' ) ) );
		exit;
	}
}
