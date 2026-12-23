<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The storefront API: what a headless shop or an agent platform calls on a
 * shopper's behalf. The rows are written as those of api_schema(), which
 * merges them, so the router, the document and the permission screen see one
 * list.
 *
 * Marks of its own:
 *   'customer_token' => true  the route needs a signed-in customer in the
 *                             Pinegrap-Customer-Token header; its handler
 *                             asks api_storefront_customer().
 *   'shopper_address' => true the route counts tries by address, and reads
 *                             the shopper's from Pinegrap-Shopper-Address.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_API_ENTRY') && !defined('PG_API_PANEL')) {
	exit;
}

require_once(dirname(__FILE__) . '/storefront_limits.php');
require_once(dirname(__FILE__) . '/storefront_session.php');
require_once(dirname(__FILE__) . '/resources/storefront_customer.php');

// Everything here that takes a password or gives a token is closed to MCP
// ('mcp' => false): a person's password is not typed to a model.
function api_storefront_routes() {

	$tokens = array('customer_token', 'refresh_token');

	return array(

		array(
			'id'      => 'storefront.customer.sign_in',
			'method'  => 'POST',
			'path'    => '/storefront/customer/sign-in',
			'scope'   => 'storefront:customer',
			'handler' => 'api_storefront_customer_sign_in',
			'shopper_address' => true,
			'mcp'     => false,
			'idempotency_redact'  => $tokens,
			'idempotency_restore' => 'api_storefront_session_restore',
			'returns' => 'StorefrontSession',
			'status'  => 201,
			'summary' => 'Sign a customer in',
			'description' => 'Signs a member of the site in with the password they use on the website, for a shop front or an agent that sells on the site\'s behalf. The answer holds customer_token (one hour), sent as Pinegrap-Customer-Token beside the application\'s own credentials, and refresh_token (thirty days, replaced each time it is used). A wrong user name and a wrong password are both 401 sign_in_failed. The sign-in screen\'s own limits apply, an account\'s failures in the same counter: after a few the answer is 429 with Retry-After. An account with two-step verification also sends otp; without it the answer is 401 mfa_required.',
			'details' => 'A front end that serves many shoppers from one address sends each one\'s own in Pinegrap-Shopper-Address; without it they share one address\'s limits. The token says who is shopping and nothing else: what may be called is decided by the application\'s storefront permissions, and a staff member who signs in here is a shopper too. An account whose only second step is a passkey is 403 mfa_unsupported, and one whose role must set a second step up first is 403 mfa_setup_required; both are settled on the website. A person keeps ten customer sessions, and the least recently used one gives way. A new password, Sign out of all devices and the account\'s removal end them all at once. A retry under the same Idempotency-Key gets the first tokens again until they are renewed or the session ends; after that both are null.',
			'params'  => array(
				array('name' => 'email',    'in' => 'body', 'type' => 'string', 'max_length' => 190, 'required' => true, 'description' => 'E-mail address or user name, as on the sign-in screen.'),
				array('name' => 'password', 'in' => 'body', 'type' => 'string', 'max_length' => 1000, 'required' => true, 'secret' => true),
				array('name' => 'otp',      'in' => 'body', 'type' => 'string', 'max_length' => 20, 'secret' => true, 'description' => 'The current code from the authenticator app, or a recovery code, for an account that uses two-step verification.')
			)
		),

		array(
			'id'      => 'storefront.customer.sign_up',
			'method'  => 'POST',
			'path'    => '/storefront/customer/sign-up',
			'scope'   => 'storefront:customer',
			'handler' => 'api_storefront_customer_sign_up',
			'shopper_address' => true,
			'mcp'     => false,
			'idempotency_redact'  => $tokens,
			'idempotency_restore' => 'api_storefront_session_restore',
			'returns' => 'StorefrontSession',
			'status'  => 201,
			'summary' => 'Open a customer account',
			'description' => 'Opens a member account by the rules of the website\'s registration form, sends the same welcome e-mail and signs the customer in: the answer is the session POST /storefront/customer/sign-in gives. An address an account already has is 409 email_taken, a user name 409 username_taken; a blocked address or a password under the site\'s rule is 422 naming the field. At most five sign-ups an hour from one address, then 429 with Retry-After.',
			'details' => 'The site\'s CAPTCHA is not asked here: the application answers for telling people from bots. email_opt_in and kvkk_consent are the person\'s own answers: send them only when the person was asked, true for a ticked box. An answer that was not asked is left out, and nothing is recorded for it. kvkk_consent is recorded only where the site has an explicit consent text.',
			'params'  => array(
				array('name' => 'first_name',   'in' => 'body', 'type' => 'string', 'max_length' => 50, 'required' => true),
				array('name' => 'last_name',    'in' => 'body', 'type' => 'string', 'max_length' => 50, 'required' => true),
				array('name' => 'email',        'in' => 'body', 'type' => 'string', 'max_length' => 100, 'required' => true),
				array('name' => 'password',     'in' => 'body', 'type' => 'string', 'max_length' => 1000, 'required' => true, 'secret' => true),
				array('name' => 'username',     'in' => 'body', 'type' => 'string', 'max_length' => 100, 'description' => 'Left out: made from the address.'),
				array('name' => 'email_opt_in', 'in' => 'body', 'type' => 'bool', 'description' => 'The person\'s answer to the campaign e-mail question. Leave it out when it was not asked.'),
				array('name' => 'kvkk_consent', 'in' => 'body', 'type' => 'bool', 'description' => 'true when the person ticked the site\'s explicit personal data consent.')
			)
		),

		array(
			'id'      => 'storefront.customer.refresh',
			'method'  => 'POST',
			'path'    => '/storefront/customer/refresh',
			'scope'   => 'storefront:customer',
			'handler' => 'api_storefront_customer_refresh',
			'mcp'     => false,
			'idempotency_redact'  => $tokens,
			'idempotency_restore' => 'api_storefront_refresh_restore',
			'returns' => 'StorefrontSession',
			'summary' => 'Renew a customer\'s tokens',
			'description' => 'Exchanges the refresh token for a new customer token and a new refresh token. Keep the new one before doing anything else. The old one is answered with the same new pair for sixty seconds, for a retry after a dropped connection; presented later it ends the session, because by then somebody else holds a copy. 401 customer_token_invalid means sign in again.',
			'params'  => array(
				array('name' => 'refresh_token', 'in' => 'body', 'type' => 'string', 'max_length' => 100, 'required' => true, 'secret' => true)
			)
		),

		array(
			'id'      => 'storefront.customer.sign_out',
			'method'  => 'POST',
			'path'    => '/storefront/customer/sign-out',
			'scope'   => 'storefront:customer',
			'handler' => 'api_storefront_customer_sign_out',
			'customer_token' => true,
			'mcp'     => false,
			'returns' => array('signed_out' => 'boolean'),
			'summary' => 'Sign a customer out',
			'description' => 'Ends the session of the customer token at once, its refresh token with it. An expired token still names its session, so it need not be renewed first, and a session that has ended already answers the same.',
			'params'  => array()
		),

		array(
			'id'      => 'storefront.customer.password_reset',
			'method'  => 'POST',
			'path'    => '/storefront/customer/password-reset',
			'scope'   => 'storefront:customer',
			'handler' => 'api_storefront_customer_password_reset',
			'mcp'     => false,
			'returns' => array('accepted' => 'boolean'),
			'status'  => 202,
			'summary' => 'Send the password reset e-mail',
			'description' => 'Sends the website\'s own reset e-mail, whose link opens the website\'s set password page. The answer is the same whether or not the address has an account. At most three an hour for one address, then 429 with Retry-After. 503 service_unavailable when the site has no set password page.',
			'params'  => array(
				array('name' => 'email', 'in' => 'body', 'type' => 'string', 'max_length' => 190, 'required' => true)
			)
		)

	);

}
