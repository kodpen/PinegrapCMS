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
 *   'cart_token' => true      the route is about one cart: the guest's in the
 *                             Pinegrap-Cart-Token header, or the signed-in
 *                             customer's; its handler asks
 *                             api_storefront_cart_open().
 *   'orders_cart' => true     the route orders the cart, so its retry comes with
 *                             the token of a cart that is closed.
 *   'ended_token' => true     the route takes a customer token whose session
 *                             has ended or whose hour is over.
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
			'also_succeeds' => array('202' => array(
				'description' => 'The site does not say whether an address has an account: the same answer for every address, without a session. The person goes on from their mailbox.',
				'returns'     => array('accepted' => 'boolean')
			)),
			'summary' => 'Open a customer account',
			'description' => 'Opens a member account by the rules of the website\'s registration form, sends the same welcome e-mail and signs the customer in: the answer is the session POST /storefront/customer/sign-in gives. An address an account already has is 409 email_taken, a user name 409 username_taken; a blocked address or a password under the site\'s rule is 422 naming the field. A user name that is an e-mail address is 422. At most five sign-ups an hour from one address, then 429 with Retry-After. On a site that does not say whether an address has an account the answer is 202 with accepted: true for every address, without a session.',
			'details' => 'On such a site the person goes on from the link of an e-mail: it opens a page of the website, where they choose the password and the account opens. password is accepted and not used, email_taken is never answered, every try counts towards the limit, and an address is mailed at most once an hour. Read the status: 201 is a session, 202 is not. The site\'s CAPTCHA is not asked here: the application answers for telling people from bots. email_opt_in and kvkk_consent are the person\'s own answers: send them only when the person was asked, true for a ticked box. An answer that was not asked is left out, and nothing is recorded for it. kvkk_consent is recorded only where the site has an explicit consent text.',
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
			'ended_token' => true,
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
		),

		// The signed-in shopper's own account. The token alone says whose.
		array(
			'id'      => 'storefront.customer.me',
			'method'  => 'GET',
			'path'    => '/storefront/customer',
			'scope'   => 'storefront:customer',
			'handler' => 'api_storefront_customer_me',
			'customer_token' => true,
			'mcp'     => false,
			'returns' => 'StorefrontCustomer',
			'summary' => 'The signed-in customer\'s profile',
			'description' => 'The profile the website shows on My Account: name, phones, business address, time zone and tax fields. A field nothing was entered for is an empty string. country is a code; GET /store/countries has the names.',
			'params'  => array()
		),

		array(
			'id'      => 'storefront.customer.update',
			'method'  => 'POST',
			'also_accepts' => array('PATCH'),
			'path'    => '/storefront/customer',
			'scope'   => 'storefront:customer',
			'handler' => 'api_storefront_customer_update',
			'customer_token' => true,
			'mcp'     => false,
			'dry_run' => true,
			'returns' => 'StorefrontCustomer',
			'summary' => 'Change the signed-in customer\'s profile',
			'description' => 'Saves the profile by the rules of the website\'s own form. Only the fields you send are changed; an empty string clears one, but not first_name or last_name. A refused value is 422 naming the field. The e-mail address and the password are changed on the website, which confirms them.',
			'params'  => array(
				array('name' => 'salutation',     'in' => 'body', 'type' => 'string', 'max_length' => 50, 'description' => 'One of the website form\'s list.'),
				array('name' => 'first_name',     'in' => 'body', 'type' => 'string', 'max_length' => 50),
				array('name' => 'last_name',      'in' => 'body', 'type' => 'string', 'max_length' => 50),
				array('name' => 'suffix',         'in' => 'body', 'type' => 'string', 'max_length' => 50),
				array('name' => 'company',        'in' => 'body', 'type' => 'string', 'max_length' => 255, 'description' => '50 characters on a site whose database update has not run yet.'),
				array('name' => 'title',          'in' => 'body', 'type' => 'string', 'max_length' => 50),
				array('name' => 'home_phone',     'in' => 'body', 'type' => 'string', 'max_length' => 50, 'description' => '4 to 15 digits with spaces, + - . / ( ) between them; an extension may follow after x, ext or #.'),
				array('name' => 'mobile_phone',   'in' => 'body', 'type' => 'string', 'max_length' => 50, 'description' => '4 to 15 digits with spaces, + - . / ( ) between them; an extension may follow after x, ext or #.'),
				array('name' => 'business_phone', 'in' => 'body', 'type' => 'string', 'max_length' => 50, 'description' => '4 to 15 digits with spaces, + - . / ( ) between them; an extension may follow after x, ext or #.'),
				array('name' => 'fax',            'in' => 'body', 'type' => 'string', 'max_length' => 50),
				array('name' => 'address_1',      'in' => 'body', 'type' => 'string', 'max_length' => 255, 'description' => '50 characters on a site whose address lines are not widened yet.'),
				array('name' => 'address_2',      'in' => 'body', 'type' => 'string', 'max_length' => 255),
				array('name' => 'city',           'in' => 'body', 'type' => 'string', 'max_length' => 50),
				array('name' => 'state',          'in' => 'body', 'type' => 'string', 'max_length' => 50, 'description' => 'The code or the name of a state. One the store does not list is refused where it lists the country\'s states.'),
				array('name' => 'zip',            'in' => 'body', 'type' => 'string', 'max_length' => 50, 'description' => '10 characters on a site whose database update has not run yet.'),
				array('name' => 'country',        'in' => 'body', 'type' => 'string', 'max_length' => 50, 'description' => 'A country code of the store, as DE or TR.'),
				array('name' => 'timezone',       'in' => 'body', 'type' => 'string', 'max_length' => 255, 'description' => 'As Europe/Istanbul; empty for the site\'s own.'),
				array('name' => 'tax_number',     'in' => 'body', 'type' => 'string', 'max_length' => 32, 'description' => '20 characters on a site whose database update has not run yet.'),
				array('name' => 'tax_office',     'in' => 'body', 'type' => 'string', 'max_length' => 100)
			)
		),

		array(
			'id'      => 'storefront.customer.orders',
			'method'  => 'GET',
			'path'    => '/storefront/customer/orders',
			'scope'   => 'storefront:customer',
			'handler' => 'api_storefront_customer_orders',
			'customer_token' => true,
			'mcp'     => false,
			'returns' => array('list' => 'StorefrontOrderListItem'),
			'summary' => 'The signed-in customer\'s orders',
			'description' => 'The orders the website lists in the customer\'s order history, newest first: placed and cancelled ones, a sale made to them at the counter included. An order placed as a guest is not among them. state is what the website tells the customer, in the site\'s language, and its stage. total is in minor units of currency.',
			'params'  => array(
				array('name' => 'limit',         'in' => 'query', 'type' => 'int', 'min' => 1, 'max' => 50, 'default' => 20),
				array('name' => 'cursor',        'in' => 'query', 'type' => 'string', 'max_length' => 200, 'description' => 'next_cursor from the previous page.'),
				array('name' => 'include_count', 'in' => 'query', 'type' => 'bool', 'description' => 'Also count every order. Costs an extra query, so it is off by default.')
			)
		),

		array(
			'id'      => 'storefront.customer.order',
			'method'  => 'GET',
			'path'    => '/storefront/customer/orders/{number}',
			'scope'   => 'storefront:customer',
			'handler' => 'api_storefront_customer_order',
			'customer_token' => true,
			'mcp'     => false,
			'returns' => 'StorefrontOrder',
			'summary' => 'One of the signed-in customer\'s orders',
			'description' => 'The order as its page on the website shows it: lines, addresses, parcels with their tracking links, totals, payment, the last day of the right of withdrawal, the proofs of its lines, what can still be sent back and the returns asked for. An order that is not in the customer\'s list is 404, whether or not it exists.',
			'details' => 'Amounts are in minor units of currency; price is per unit, tax the whole line\'s. sku is the product\'s code and name its title. shipment_id names the shipments row the line goes in, null for a line that is not shipped. estimated_arrival is there while something is on its way or left to ship, delivered_on once the last parcel arrived. payment.card is the masked number. payment.amount_due is what is still to pay: 0 once paid, and for an order made in exchange for a return the difference alone, while payment.paid_at stays null until that is paid. withdrawal is null for a cancelled order and one with nothing to ship; estimated is true until the delivery is known. return_options is what can still be sent back: null where customers cannot ask for returns; per shipment until, the last day to ask, and per line returnable, how many are left. pieces is filled when each piece of a line has answers of its own: name the ones that come back. returns are the requests made, newest first, with what the customer can still do about each. proof is null for a line no proof is asked for; else state is to_send, sent, changes or approved, waits whether the line is held for it, and versions every proof sent, newest first: can_answer is true for the one POST .../proofs/{id}/answer takes, and file.url gives its bytes to the same two credentials. file_url and label_url open for the customer signed in on the website. A return\'s status_label is the word the order page shows for it, such as "Exchanged" for a return exchanged for another order, where status keeps its own value; its refund_deadline is null while no refund falls due, as for a return that paid an exchange order in full.',
			'params'  => array(
				array('name' => 'number', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true, 'description' => 'order_number from the list.')
			)
		),

		array(
			'id'      => 'storefront.customer.addresses',
			'method'  => 'GET',
			'path'    => '/storefront/customer/addresses',
			'scope'   => 'storefront:customer',
			'handler' => 'api_storefront_customer_addresses',
			'customer_token' => true,
			'mcp'     => false,
			'returns' => array('list' => 'StorefrontAddress'),
			'summary' => 'The signed-in customer\'s address book',
			'description' => 'Every address the customer keeps, by ship_to_name. subscriptions names the running subscriptions delivered to it: a change of the address applies to their next deliveries.',
			'params'  => array()
		),

		array(
			'id'      => 'storefront.customer.addresses.create',
			'method'  => 'POST',
			'path'    => '/storefront/customer/addresses',
			'scope'   => 'storefront:customer',
			'handler' => 'api_storefront_customer_address_save',
			'customer_token' => true,
			'mcp'     => false,
			'dry_run' => true,
			'returns' => 'StorefrontAddress',
			'status'  => 201,
			'summary' => 'Add an address to the signed-in customer\'s address book',
			'description' => 'Saves the address by the rules of the website\'s own form. A refused value is 422 naming the field, a ship_to_name the customer already uses among them.',
			'params'  => array(
				array('name' => 'ship_to_name', 'in' => 'body', 'type' => 'string', 'max_length' => 50, 'required' => true, 'description' => 'The name the address is kept under, as Home; no two of one customer are the same.'),
				array('name' => 'salutation', 'in' => 'body', 'type' => 'string', 'max_length' => 50, 'description' => 'One of the website form\'s list.'),
				array('name' => 'first_name', 'in' => 'body', 'type' => 'string', 'max_length' => 50, 'required' => true),
				array('name' => 'last_name', 'in' => 'body', 'type' => 'string', 'max_length' => 50, 'required' => true),
				array('name' => 'company', 'in' => 'body', 'type' => 'string', 'max_length' => 50),
				array('name' => 'address_1', 'in' => 'body', 'type' => 'string', 'max_length' => 255, 'required' => true, 'description' => '50 characters on a site whose address lines are not widened yet.'),
				array('name' => 'address_2', 'in' => 'body', 'type' => 'string', 'max_length' => 255),
				array('name' => 'city', 'in' => 'body', 'type' => 'string', 'max_length' => 50, 'required' => true),
				array('name' => 'state', 'in' => 'body', 'type' => 'string', 'max_length' => 50, 'description' => 'The code or the name of a state. Required where the store lists the country\'s states; one it does not list is refused there.'),
				array('name' => 'zip', 'in' => 'body', 'type' => 'string', 'max_length' => 50, 'description' => 'Required where the country asks for one.'),
				array('name' => 'country', 'in' => 'body', 'type' => 'string', 'max_length' => 50, 'required' => true, 'description' => 'A country code of the store, as DE or TR.'),
				array('name' => 'phone', 'in' => 'body', 'type' => 'string', 'max_length' => 50, 'description' => '4 to 15 digits with spaces, + - . / ( ) between them; an extension may follow after x, ext or #.'),
				array('name' => 'address_type', 'in' => 'body', 'type' => 'enum', 'values' => array('residential', 'business'))
			)
		),

		array(
			'id'      => 'storefront.customer.addresses.update',
			'method'  => 'POST',
			'also_accepts' => array('PATCH'),
			'path'    => '/storefront/customer/addresses/{id}',
			'scope'   => 'storefront:customer',
			'handler' => 'api_storefront_customer_address_save',
			'customer_token' => true,
			'mcp'     => false,
			'dry_run' => true,
			'returns' => 'StorefrontAddress',
			'summary' => 'Change an address of the signed-in customer',
			'description' => 'Only the fields you send are changed; an empty string clears one, but not a field the website\'s form requires. A new country asks for state and zip again where it needs them. A phone kept from before that is no phone number is 422 on phone until a new one, or an empty string, is sent too. The next deliveries of a subscription sent to this address go to the changed one. An address that is not in the customer\'s book is 404, whether or not it exists.',
			'params'  => array(
				array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true),
				array('name' => 'ship_to_name', 'in' => 'body', 'type' => 'string', 'max_length' => 50, 'description' => 'The name the address is kept under, as Home; no two of one customer are the same.'),
				array('name' => 'salutation', 'in' => 'body', 'type' => 'string', 'max_length' => 50, 'description' => 'One of the website form\'s list.'),
				array('name' => 'first_name', 'in' => 'body', 'type' => 'string', 'max_length' => 50),
				array('name' => 'last_name', 'in' => 'body', 'type' => 'string', 'max_length' => 50),
				array('name' => 'company', 'in' => 'body', 'type' => 'string', 'max_length' => 50),
				array('name' => 'address_1', 'in' => 'body', 'type' => 'string', 'max_length' => 255, 'description' => '50 characters on a site whose address lines are not widened yet.'),
				array('name' => 'address_2', 'in' => 'body', 'type' => 'string', 'max_length' => 255),
				array('name' => 'city', 'in' => 'body', 'type' => 'string', 'max_length' => 50),
				array('name' => 'state', 'in' => 'body', 'type' => 'string', 'max_length' => 50, 'description' => 'The code or the name of a state. Required where the store lists the country\'s states; one it does not list is refused there.'),
				array('name' => 'zip', 'in' => 'body', 'type' => 'string', 'max_length' => 50, 'description' => 'Required where the country asks for one.'),
				array('name' => 'country', 'in' => 'body', 'type' => 'string', 'max_length' => 50, 'description' => 'A country code of the store, as DE or TR.'),
				array('name' => 'phone', 'in' => 'body', 'type' => 'string', 'max_length' => 50, 'description' => '4 to 15 digits with spaces, + - . / ( ) between them; an extension may follow after x, ext or #.'),
				array('name' => 'address_type', 'in' => 'body', 'type' => 'enum', 'values' => array('residential', 'business'))
			)
		),

		array(
			'id'      => 'storefront.customer.addresses.delete_post',
			'method'  => 'POST',
			'path'    => '/storefront/customer/addresses/{id}/delete',
			'scope'   => 'storefront:customer',
			'handler' => 'api_storefront_customer_address_delete',
			'customer_token' => true,
			'mcp'     => false,
			'dry_run' => true,
			'returns' => array('id' => 'integer', 'deleted' => 'boolean', 'subscriptions' => 'string[]'),
			'summary' => 'Remove an address of the signed-in customer',
			'description' => 'Removes the address from the book; an order already placed keeps its own copy. subscriptions names those that were delivered there: their next deliveries go to the address of their first order again. A dry run names them too.',
			'params'  => array(
				array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true)
			)
		),

		array(
			'id'      => 'storefront.customer.returns.create',
			'method'  => 'POST',
			'path'    => '/storefront/customer/orders/{number}/returns',
			'scope'   => 'storefront:customer',
			'handler' => 'api_storefront_customer_return_create',
			'customer_token' => true,
			'mcp'     => false,
			'dry_run' => true,
			'returns' => 'StorefrontReturn',
			'status'  => array(201, 200),
			'summary' => 'Ask to send back goods of an order',
			'description' => 'Records the request as the website\'s order page does, by the same rules: the customer gets the same e-mail and the shop the same notice. What can be asked for is in return_options of GET /storefront/customer/orders/{number}. The same request sent again within a minute is 200 with the return it repeats. The customer has ten return actions an hour, the website\'s included, then 429 with Retry-After.',
			'details' => '409 returns_off: customers cannot ask for returns on this site. 409 not_sent: the goods have not left yet. 409 delivery_date_unknown: the delivery date is not known yet. 409 return_period_ended: the last day has passed. 409 order_not_returnable: a cancelled order. 409 no_shipping_address: nothing of the order was shipped. 409 return_in_progress: another request for the order is being written, try again. More of a line than is left is 422 on items, and so is a line with withdrawal_exempt in return_options (a product without the right of withdrawal) with a reason whose shop_fault is false.',
			'params'  => array(
				array('name' => 'number', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true, 'description' => 'order_number from the list.'),
				array('name' => 'shipment_id', 'in' => 'body', 'type' => 'int', 'min' => 1, 'description' => 'The delivery the goods came in. Optional while the order went to one address.'),
				array('name' => 'items',       'in' => 'body', 'type' => 'list', 'of' => array('order_item_id' => 'integer', 'quantity' => 'integer', 'pieces' => 'integer[]?', 'exchange_product_id' => 'integer?', 'parts' => 'object[]?'), 'max_items' => 200, 'required' => true, 'description' => 'Lines of that delivery, each once. pieces: the numbers of the pieces that come back, for a line whose pieces are listed. exchange_product_id: the size or colour wanted instead, one of the line\'s exchanges in return_options; null or left out is money back. A wish: nothing is reserved. parts: a list of product_id and quantity, the parts of a returned set the customer kept and returns now, from the line\'s kept_parts; quantity is 0 or left out then.'),
				array('name' => 'reason',      'in' => 'body', 'type' => 'enum', 'values' => array_keys(pg_return_reasons()), 'required' => true),
				array('name' => 'note',        'in' => 'body', 'type' => 'string', 'max_length' => 2000, 'description' => 'The customer\'s words. Required with reason other.')
			)
		),

		array(
			'id'      => 'storefront.customer.returns.withdraw',
			'method'  => 'POST',
			'path'    => '/storefront/customer/orders/{number}/returns/{id}/withdraw',
			'scope'   => 'storefront:customer',
			'handler' => 'api_storefront_customer_return_withdraw',
			'customer_token' => true,
			'mcp'     => false,
			'dry_run' => true,
			'returns' => 'StorefrontReturn',
			'summary' => 'Withdraw a return request',
			'description' => 'Takes back a request while can_withdraw is true; afterwards 409 return_not_movable. Counts in the customer\'s ten return actions an hour.',
			'params'  => array(
				array('name' => 'number', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true, 'description' => 'order_number from the list.'),
				array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true)
			)
		),

		array(
			'id'      => 'storefront.customer.returns.shipped',
			'method'  => 'POST',
			'path'    => '/storefront/customer/orders/{number}/returns/{id}/shipped',
			'scope'   => 'storefront:customer',
			'handler' => 'api_storefront_customer_return_shipped',
			'customer_token' => true,
			'mcp'     => false,
			'dry_run' => true,
			'returns' => 'StorefrontReturn',
			'summary' => 'Say that the goods of a return were sent back',
			'description' => 'Tells the shop the parcel is on its way, while can_mark_sent is true; otherwise 409 return_not_movable. Counts in the customer\'s ten return actions an hour.',
			'params'  => array(
				array('name' => 'number', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true, 'description' => 'order_number from the list.'),
				array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true),
				array('name' => 'tracking_number', 'in' => 'body', 'type' => 'string', 'max_length' => 100, 'description' => 'Of the parcel sent back, when there is one.')
			)
		),

		array(
			'id'      => 'storefront.customer.proofs.file',
			'method'  => 'GET',
			'path'    => '/storefront/customer/orders/{number}/proofs/{id}/file',
			'scope'   => 'storefront:customer',
			'handler' => 'api_storefront_customer_proof_file',
			'customer_token' => true,
			'binary'  => true,
			'mcp'     => false,
			'summary' => 'Download the file of a proof',
			'description' => 'The file of one version of a proof as its own bytes, always as a download: the address file.url of GET /storefront/customer/orders/{number} gives. 404 when the version is not one of this order\'s, the order is not in the customer\'s list, or the file is gone.',
			'params'  => array(
				array('name' => 'number', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true, 'description' => 'order_number from the list.'),
				array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true, 'description' => 'items[].proof.versions[].id of the order.')
			)
		),

		array(
			'id'      => 'storefront.customer.proofs.answer',
			'method'  => 'POST',
			'path'    => '/storefront/customer/orders/{number}/proofs/{id}/answer',
			'scope'   => 'storefront:customer',
			'handler' => 'api_storefront_customer_proof_answer',
			'customer_token' => true,
			'mcp'     => false,
			'dry_run' => true,
			'returns' => 'StorefrontProof',
			'summary' => 'Approve a proof or ask for changes',
			'description' => 'Records the customer\'s answer as the website\'s proof page does and mails the shop. Show the customer the file first: an approval is what the goods are made by, and an answer is given once. The same answer sent again is 200 and mailed once. 409 proof_changed: a newer version was sent, read the order again. 409 proof_answered: it was answered already. 409 proof_file_gone: the file is no longer there, the shop has to send it again. 409 proof_answered_often: ten answers to one line within an hour. 409 order_cancelled. 409 order_line_given_back: the item was refunded in full. 409 order_booking_over: the booking this order is the deposit of was cancelled or has ended.',
			'params'  => array(
				array('name' => 'number', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true, 'description' => 'order_number from the list.'),
				array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true, 'description' => 'The version whose can_answer is true.'),
				array('name' => 'answer', 'in' => 'body', 'type' => 'enum', 'values' => array('approved', 'changes'), 'required' => true),
				array('name' => 'name', 'in' => 'body', 'type' => 'string', 'max_length' => 100, 'required' => true, 'description' => 'Who answers, as the customer typed it.'),
				array('name' => 'note', 'in' => 'body', 'type' => 'string', 'max_length' => 5000, 'description' => 'What is to be changed. Required with answer changes.')
			)
		),

		array(
			'id'      => 'storefront.cart.create',
			'method'  => 'POST',
			'path'    => '/storefront/cart',
			'scope'   => 'storefront:cart',
			'handler' => 'api_storefront_cart_create',
			'shopper_address' => true,
			'cart_token' => true,
			'mcp'     => false,
			'idempotency_redact'  => array('cart_token'),
			'idempotency_restore' => 'api_storefront_cart_restore',
			'status'  => array(201, 200),
			'returns' => 'StorefrontCart',
			'summary' => 'Start a cart',
			'description' => 'Starts an empty cart and answers it with cart_token, which opens this cart and nothing else for thirty days. Send it as Pinegrap-Cart-Token beside the application\'s own credentials; it is told here once. With a customer token the customer\'s open cart is answered instead (200), the one the website shows them, or a new one of theirs; cart_token is null then, since the customer token opens it. With both headers a guest\'s cart becomes the customer\'s, its cart_token ends, and a cart without a product gives way to the customer\'s own; the other calls of the cart do the same.',
			'details' => 'With an Idempotency-Key, a start without a customer token needs the shopper\'s public address in Pinegrap-Shopper-Address, else 422 validation_failed naming that header: the same key from the same address is the same cart. Two shoppers behind one public address therefore need a key each. 409 cart_being_paid: the cart is being paid for, or a payment made for it got no answer and the shop has to look, which may take days; show the message, it says which. 409 cart_busy, with Retry-After: another change of it is under way. Every call of the cart may answer these two, and 410 cart_closed with order_number, and nothing else of the order, once the cart was ordered. A token that opens no cart any more gets these answers for a repeated Idempotency-Key too.',
			'params'  => array(
				array('name' => 'country', 'in' => 'body', 'type' => 'string', 'max_length' => 2, 'description' => 'Two letters, as DE: the country a new cart is priced for on a site that sells by market. Without it, or with a country in no market, the prices are the shop\'s own.')
			)
		),

		array(
			'id'      => 'storefront.cart.get',
			'method'  => 'GET',
			'path'    => '/storefront/cart',
			'scope'   => 'storefront:cart',
			'handler' => 'api_storefront_cart_get',
			'cart_token' => true,
			'mcp'     => false,
			'returns' => 'StorefrontCart',
			'summary' => 'Read the cart',
			'description' => 'The cart as the website\'s cart page would show it now: lines, recipients with their shipping, the coupon, the offers applied and totals. Money is in minor units of currency. The cart is brought up to date first, by the page\'s own rules, and messages tells what that changed: price_changed, quantity_changed, out_of_stock, line_removed, line_not_shipped, reservation_changed, offer_ended. Show them to the shopper; each is told once. preorder is told as long as the line stands: its product ships, or is available when it is not shipped, from the day the message names. access_adds_up is told the same way: the line\'s several pieces give their days of access or membership to one account. totals.tax is an estimate while tax_estimated is true, and is already in the prices where tax_included is true. A customer without an open cart is 404.',
			'details' => 'totals are the lines without those saved_for_later; gift cards and a card surcharge are taken at the checkout. line.tax is the line\'s tax before the order discount.',
			'params'  => array()
		),

		array(
			'id'      => 'storefront.cart.lines.add',
			'method'  => 'POST',
			'path'    => '/storefront/cart/lines',
			'scope'   => 'storefront:cart',
			'handler' => 'api_storefront_cart_line_add',
			'cart_token' => true,
			'mcp'     => false,
			'dry_run' => true,
			'returns' => 'StorefrontCart',
			'summary' => 'Put a product in the cart',
			'description' => 'Adds the product to the line that has it, or a new line, and answers the cart. A customer without a cart gets one. 409 cart_being_paid to a customer whose payment got no answer and waits for the shop to check it: POST /storefront/cart starts another cart, and every answer with a cart then carries waiting_payments, each with the message to show, when it was sent, its amount and its products, until the shop has checked. The website\'s rules decide: 409 out_of_stock with available, the quantity left, counting what the cart holds already; 409 quantity_refused for a limit of the product; 404 for a product that is off sale or not shown to this shopper. A quantity under the product\'s minimum or over its maximum is set to it, and messages says so. 422 unsupported_cart: the product asks for more than a quantity, as a gift card\'s recipient, a form\'s answers or the date of an event.',
			'details' => 'A cart takes 120 changes in ten minutes, then 429 with Retry-After. 409 sales_held: prices are being moved to another currency, try again in a few minutes.',
			'params'  => array(
				array('name' => 'product_id', 'in' => 'body', 'type' => 'int', 'min' => 1, 'required' => true, 'description' => 'The product itself; of a product with sizes or colours, the one chosen.'),
				array('name' => 'quantity', 'in' => 'body', 'type' => 'int', 'min' => 1, 'max' => 999999999, 'default' => 1)
			)
		),

		array(
			'id'      => 'storefront.cart.lines.update',
			'method'  => 'POST',
			'also_accepts' => array('PATCH'),
			'path'    => '/storefront/cart/lines/{id}',
			'scope'   => 'storefront:cart',
			'handler' => 'api_storefront_cart_line_update',
			'cart_token' => true,
			'mcp'     => false,
			'dry_run' => true,
			'returns' => 'StorefrontCart',
			'summary' => 'Change the quantity of a cart line',
			'description' => 'Sets the line\'s quantity and answers the cart. A raise is refused as an add of the units it brings: 409 out_of_stock with available, 409 quantity_refused. 409 offer_gift: an offer put the line in the cart and sets its quantity; the message says so. 422 unsupported_cart: a donation has an amount, not a quantity. To take a line out, use POST /storefront/cart/lines/{id}/delete.',
			'params'  => array(
				array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true, 'description' => 'lines[].id of the cart.'),
				array('name' => 'quantity', 'in' => 'body', 'type' => 'int', 'min' => 1, 'max' => 999999999, 'required' => true)
			)
		),

		array(
			'id'      => 'storefront.cart.lines.delete_post',
			'method'  => 'POST',
			'path'    => '/storefront/cart/lines/{id}/delete',
			'scope'   => 'storefront:cart',
			'handler' => 'api_storefront_cart_line_delete',
			'cart_token' => true,
			'mcp'     => false,
			'dry_run' => true,
			'returns' => 'StorefrontCart',
			'summary' => 'Take a line out of the cart',
			'description' => 'Removes the line, with its recipient when it was the last one there, and answers the cart. 409 offer_gift: an offer put it in the cart and would put it back at the next call, since only a visit to the website remembers that a gift was turned down; it goes when the offer no longer applies, and the message says so.',
			'params'  => array(
				array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true, 'description' => 'lines[].id of the cart.')
			)
		),

		array(
			'id'      => 'storefront.cart.coupon',
			'method'  => 'POST',
			'path'    => '/storefront/cart/coupon',
			'scope'   => 'storefront:cart',
			'handler' => 'api_storefront_cart_coupon',
			'shopper_address' => true,
			'cart_token' => true,
			'mcp'     => false,
			'dry_run' => true,
			'returns' => 'StorefrontCart',
			'summary' => 'Put a coupon on the cart',
			'description' => 'Puts the code on the cart in place of the one it has, and answers the cart. A code whose conditions are not met yet stays on the cart and starts to count once they are; messages has coupon_not_met then. 409 coupon_invalid: unknown or expired; the cart keeps the code it had. Codes that open nothing are counted, a rehearsal\'s too, by the application with the shopper\'s address and by the application alone, whatever the cart; past the limit every code is 429 with Retry-After. A front end that serves many shoppers from one address sends each one\'s own in Pinegrap-Shopper-Address.',
			'params'  => array(
				array('name' => 'code', 'in' => 'body', 'type' => 'string', 'max_length' => 50, 'required' => true)
			)
		),

		array(
			'id'      => 'storefront.cart.coupon.delete_post',
			'method'  => 'POST',
			'path'    => '/storefront/cart/coupon/delete',
			'scope'   => 'storefront:cart',
			'handler' => 'api_storefront_cart_coupon_delete',
			'cart_token' => true,
			'mcp'     => false,
			'dry_run' => true,
			'returns' => 'StorefrontCart',
			'summary' => 'Take the coupon off the cart',
			'description' => 'Clears the code and answers the cart. An offer that needs no code stays.',
			'params'  => array()
		),

		array(
			'id'      => 'storefront.cart.shipping_methods',
			'method'  => 'GET',
			'path'    => '/storefront/cart/shipping-methods',
			'also_answers' => array('409' => 'nothing_to_ship: the cart holds nothing that is shipped, or the site does not ship. address_undeliverable: an item of the cart cannot be shipped to this address. arrival_date_unavailable: not by the arrival day asked for.'),
			'scope'   => 'storefront:read',
			'handler' => 'api_storefront_cart_shipping_methods',
			'cart_token' => true,
			'mcp'     => false,
			'returns' => array('list' => 'StorefrontShippingMethod'),
			'summary' => 'The shipping methods for an address',
			'description' => 'The methods that carry this cart to the address, cheapest first, with what each costs now in the cart\'s currency; original_cost is the cost before an offer. chosen marks the one the recipient has. 409 address_undeliverable: none reaches the address, or a product may not go there; the message says which. 409 arrival_date_unavailable: no method arrives by the day asked for. 409 nothing_to_ship.',
			'params'  => array(
				array('name' => 'recipient_id', 'in' => 'query', 'type' => 'int', 'min' => 1, 'description' => 'recipients[].id. Optional while the cart goes to one recipient.'),
				array('name' => 'country', 'in' => 'query', 'type' => 'string', 'max_length' => 50, 'description' => 'A country code of the store, as DE or TR. Without it the address the recipient has is used.'),
				array('name' => 'state', 'in' => 'query', 'type' => 'string', 'max_length' => 50, 'description' => 'The code or the name of a state. Required where the store lists the country\'s states; one it does not list is refused there.'),
				array('name' => 'zip', 'in' => 'query', 'type' => 'string', 'max_length' => 50, 'description' => 'Required where the country asks for one.'),
				array('name' => 'address_1', 'in' => 'query', 'type' => 'string', 'max_length' => 255, 'description' => 'Some methods do not go to a PO box.'),
				array('name' => 'arrival_date_id', 'in' => 'query', 'type' => 'int', 'min' => 1, 'description' => 'arrival_dates[].id of the checkout: only the methods that arrive by then. Without it no date is asked of them.'),
				array('name' => 'arrival_date', 'in' => 'query', 'type' => 'string', 'max_length' => 10, 'description' => 'The day as YYYY-MM-DD, for a date whose custom is true.')
			)
		),

		array(
			'id'      => 'storefront.cart.shipping',
			'method'  => 'POST',
			'path'    => '/storefront/cart/shipping',
			'scope'   => 'storefront:cart',
			'handler' => 'api_storefront_cart_shipping',
			'cart_token' => true,
			'mcp'     => false,
			'dry_run' => true,
			'returns' => 'StorefrontCart',
			'summary' => 'Choose the address and the shipping method',
			'description' => 'Writes the recipient\'s address and shipping method, by the checks of the website\'s checkout, and answers the cart with the shipping in totals and the tax of that address. 409 address_undeliverable: no method reaches the address, or a product may not go there. 409 shipping_method_unavailable: the method does not serve it, or its live rate cannot be had now; read GET /storefront/cart/shipping-methods again. 409 arrival_date_unavailable: nothing arrives by the day asked for. 409 nothing_to_ship.',
			'params'  => array(
				array('name' => 'recipient_id', 'in' => 'body', 'type' => 'int', 'min' => 1, 'description' => 'recipients[].id. Optional while the cart goes to one recipient.'),
				array('name' => 'shipping_method_id', 'in' => 'body', 'type' => 'int', 'min' => 1, 'required' => true),
				array('name' => 'first_name', 'in' => 'body', 'type' => 'string', 'max_length' => 50, 'required' => true),
				array('name' => 'last_name', 'in' => 'body', 'type' => 'string', 'max_length' => 50, 'required' => true),
				array('name' => 'company', 'in' => 'body', 'type' => 'string', 'max_length' => 50),
				array('name' => 'address_1', 'in' => 'body', 'type' => 'string', 'max_length' => 255, 'required' => true),
				array('name' => 'address_2', 'in' => 'body', 'type' => 'string', 'max_length' => 255),
				array('name' => 'city', 'in' => 'body', 'type' => 'string', 'max_length' => 50, 'required' => true),
				array('name' => 'country', 'in' => 'body', 'type' => 'string', 'max_length' => 50, 'required' => true, 'description' => 'A country code of the store, as DE or TR.'),
				array('name' => 'state', 'in' => 'body', 'type' => 'string', 'max_length' => 50, 'description' => 'The code or the name of a state. Required where the store lists the country\'s states; one it does not list is refused there.'),
				array('name' => 'zip', 'in' => 'body', 'type' => 'string', 'max_length' => 50, 'description' => 'Required where the country asks for one.'),
				array('name' => 'phone', 'in' => 'body', 'type' => 'string', 'max_length' => 50, 'description' => '4 to 15 digits with spaces, + - . / ( ) between them.'),
				array('name' => 'arrival_date_id', 'in' => 'body', 'type' => 'int', 'min' => 1, 'description' => 'arrival_dates[].id of the checkout. Without it the recipient has no date, which the checkout then lists as missing where the website asks for one.'),
				array('name' => 'arrival_date', 'in' => 'body', 'type' => 'string', 'max_length' => 10, 'description' => 'The day as YYYY-MM-DD, required for a date whose custom is true.')
			)
		),

		array(
			'id'      => 'storefront.checkout.create',
			'method'  => 'POST',
			'path'    => '/storefront/checkout',
			'scope'   => 'storefront:checkout',
			'handler' => 'api_storefront_checkout_create',
			'cart_token' => true,
			'mcp'     => false,
			'dry_run' => true,
			'status'  => array(201, 200),
			'returns' => 'StorefrontCheckout',
			'summary' => 'Start the checkout of the cart',
			'description' => 'Starts the checkout of the cart the token opens, with whatever of the buyer\'s data is sent, and answers it. A cart has one checkout: with one under way this call changes it and answers 200. A guest sends email; a customer without one gets their account\'s. missing lists what is still to be sent. 409 cart_empty: nothing in the cart is to be bought. The cart itself, its shipping and its coupon stay on the routes of the cart.',
			'details' => 'The changes of a cart and of its checkout share one limit: 120 in ten minutes, then 429 with Retry-After. Every call may answer 409 cart_being_paid, 409 cart_busy and 410 cart_closed, as the calls of the cart do.',
			'params'  => api_storefront_checkout_params()
		),

		array(
			'id'      => 'storefront.checkout.get',
			'method'  => 'GET',
			'path'    => '/storefront/checkout',
			'scope'   => 'storefront:checkout',
			'handler' => 'api_storefront_checkout_get',
			'cart_token' => true,
			'mcp'     => false,
			'returns' => 'StorefrontCheckout',
			'summary' => 'Read the checkout',
			'description' => 'The buyer\'s data, the recipients, the arrival dates that can be asked for and missing: what the website\'s checkout would still ask, each with field, the name to send it by. A field with a recipient_id goes to POST /storefront/cart/shipping, field form is a required answer of the product in line_id, which is filled in on the website, the others to POST /storefront/checkout/update; field lines means that nothing is left to buy. totals is what will be charged today, by the website\'s own checkout, once missing is empty, and null until then: total for every way to pay but a card, total_with_card with the shop\'s card surcharge. gift_card is what applied gift cards and the customer\'s store credit pay. cart_totals are the amounts of the cart, not what will be charged: do not show or charge cart_totals.total as the final sum. payment_required false: nothing is due. 404 while no checkout was started.',
			'details' => 'A shop whose own checkout asks no billing address for these goods asks none here either: it may be sent, and an order with one recipient and no billing address is billed to the recipient\'s. An empty missing does not say that the order can be placed: the legal documents are read with GET /storefront/checkout/documents, the ways to pay with GET /storefront/checkout/payment-methods. A message of type error stands in the way too: minimum_order, the goods are below what the shop asks of this customer; unsupported_cart names a gift card put in on the website, which this API cannot sell; the cart can be ordered there, or here without the line. A warning gift_card_removed: a gift card is gone, empty or expired and pays no more; gift_card and total are those without it. vat_id is the EU VAT number the exemption stands on, confirmed by the EU\'s service. A customer with a tax exemption certificate valid where the order goes is exempt without being asked.',
			'params'  => array(
				array('name' => 'use_store_credit', 'in' => 'query', 'type' => 'bool', 'default' => true, 'description' => 'false answers the amounts without the customer\'s store credit. It is kept for no later call.')
			)
		),

		array(
			'id'      => 'storefront.checkout.update',
			'method'  => 'POST',
			'also_accepts' => array('PATCH'),
			'path'    => '/storefront/checkout/update',
			'scope'   => 'storefront:checkout',
			'handler' => 'api_storefront_checkout_update',
			'cart_token' => true,
			'mcp'     => false,
			'dry_run' => true,
			'returns' => 'StorefrontCheckout',
			'summary' => 'Fill in the checkout',
			'description' => 'Writes the fields that are sent, leaves the others as they are and answers the checkout. An empty text clears a field, but for email. The address is the one the order is billed to; a new country clears the state and the zip code that are not sent with it, and ends a tax exemption given for the other one. tax_number is checked: 422 when it is not one of its country, or when the EU\'s VAT service does not know it; messages with code vat_id says what a confirmed or an unreachable check means for the tax. A rehearsal does not ask that service. 404 while no checkout was started, 409 cart_empty.',
			'params'  => api_storefront_checkout_params()
		),

		array(
			'id'      => 'storefront.payment_methods',
			'method'  => 'GET',
			'path'    => '/storefront/checkout/payment-methods',
			'scope'   => 'storefront:read',
			'handler' => 'api_storefront_payment_methods',
			'cart_token' => true,
			'mcp'     => false,
			'returns' => array('list' => 'StorefrontPaymentMethod'),
			'summary' => 'The ways to pay a checkout',
			'description' => 'The methods the website offers this order that can be paid over this API. kind: offline, as cash on delivery or a bank transfer; website, only the website can take it, and message says why. A card, PayPal and any other payment service are not listed: no payment made from an application\'s page has been tried with them yet. surcharge and total are for that method, null while the checkout\'s missing is not empty. The list is empty when nothing is due, or when the website offers this order nothing this API can drive. 404 while no checkout was started.',
			'details' => 'A service that is offered later brings the kind card_fields (the card is typed into the service\'s own fields; no call of this API takes a card number) or redirect (the shopper goes on at the service\'s page): pass over a kind you do not know. Such a service sends the shopper back only to an https address on a host written for the application in Application Access, under Return addresses after a payment, else to the site\'s own order page. localhost cannot be written there; only the test key of the API documentation screen returns to it, so develop behind a tunnel or on a staging host.',
			'params'  => array(
				array('name' => 'use_store_credit', 'in' => 'query', 'type' => 'bool', 'default' => true, 'description' => 'false answers the amounts without the customer\'s store credit. It is kept for no later call.')
			)
		),

		array(
			'id'      => 'storefront.checkout.documents',
			'method'  => 'GET',
			'path'    => '/storefront/checkout/documents',
			'also_answers' => array('409' => 'checkout_incomplete: the checkout is not filled in yet; field names what is left.'),
			'scope'   => 'storefront:checkout',
			'handler' => 'api_storefront_checkout_documents',
			'cart_token' => true,
			'mcp'     => false,
			'returns' => array('list' => 'StorefrontCheckoutDocument'),
			'summary' => 'The legal documents of a checkout',
			'description' => 'The documents the shop shows before an order, filled in with this one: preinfo and contract, whose html the shopper reads and has to accept, and kvkk, the notice on personal data at url with the sentence of an explicit consent, which is never a condition of the order. total is the amount they were printed with: read them again when the checkout\'s total has changed. An empty list: the shop shows none. 409 checkout_incomplete while missing is not empty, field naming the first. Nothing is accepted by this call.',
			'params'  => array(
				array('name' => 'method', 'in' => 'query', 'type' => 'string', 'max_length' => 50, 'description' => 'method of the payment method chosen, which the documents name.'),
				array('name' => 'use_store_credit', 'in' => 'query', 'type' => 'bool', 'default' => true, 'description' => 'false answers the amounts without the customer\'s store credit. It is kept for no later call.')
			)
		)
,

		array(
			'id'      => 'storefront.checkout.confirm',
			'method'  => 'POST',
			'path'    => '/storefront/checkout/confirm',
			'scope'   => 'storefront:checkout',
			'handler' => 'api_storefront_checkout_confirm',
			'cart_token' => true,
			'orders_cart' => true,
			'shopper_address' => true,
			'mcp'     => false,
			'dry_run' => true,
			'status'  => 201,
			'returns' => 'StorefrontPlacedOrder',
			'summary' => 'Place the order',
			'description' => 'Places the order of a checkout that is paid offline or for which nothing is due, by the checks of the website\'s own checkout. total is the one the shopper was shown: any other total today, a lower one too, is 409 total_changed. 409 checkout_incomplete, field naming the first of missing. 409 order_refused: a line, an offer, the stock, a gift card or a limit no longer allows it; what had to change is changed. These three carry the checkout\'s totals and messages as they are now: show them and ask the shopper again. 409 payment_method_unavailable: the method is not offered, or goes through a payment service, which this API does not start yet. The code of a checkout page of the site does not run for such an order; order.created tells of it.',
			'details' => 'Send an Idempotency-Key: a retry with it is given the first answer, also when that one was lost. Without it, a second call answers 410 cart_closed with the order_number. The buyer gets the order\'s e-mail. An account is opened only where a product gives access to a part of the site. payment_status awaiting_payment: the shop waits for the money; nothing_due: there is none to wait for. A gift card put in the cart on the website cannot be ordered here. Putting the order on the customer\'s account, and cash on delivery at a shop that confirms it with a code by SMS, are offered on the website alone; GET /storefront/checkout/payment-methods lists them with kind website.',
			'params'  => array(
				array('name' => 'total', 'in' => 'body', 'type' => 'int', 'min' => 0, 'required' => true, 'description' => 'totals.total of the checkout the shopper saw, in minor units.'),
				array('name' => 'method', 'in' => 'body', 'type' => 'string', 'max_length' => 50, 'description' => 'method of a payment method whose kind is offline. Not needed when payment_required is false.'),
				array('name' => 'accepted_documents', 'in' => 'body', 'type' => 'list', 'of' => 'string', 'max_items' => 3, 'description' => 'type of each document of GET /storefront/checkout/documents the shopper accepted. Those that are required must be among them; kvkk is the explicit consent, sent only when it was given.'),
				array('name' => 'opt_in', 'in' => 'body', 'type' => 'bool', 'description' => 'The shopper\'s answer to the shop\'s marketing e-mails. Left out when nobody was asked: no answer is recorded then, and the order says yes only for a customer who is subscribed already.'),
				array('name' => 'use_store_credit', 'in' => 'body', 'type' => 'bool', 'default' => true, 'description' => 'false leaves the customer\'s store credit unused, as it did in the call the total was read with.')
			)
		)
	);

}

// What a checkout takes. Pure.
function api_storefront_checkout_params() {

	$params = array(array('name' => 'email', 'in' => 'body', 'type' => 'string', 'max_length' => 100, 'description' => 'Where the order\'s e-mails go.'));

	foreach (array(
		'first_name' => array(50, ''),
		'last_name'  => array(50, ''),
		'company'    => array(50, ''),
		'address_1'  => array(255, ''),
		'address_2'  => array(255, ''),
		'city'       => array(50, ''),
		'country'    => array(50, 'A country code of the store, as DE or TR. It changes neither the currency nor the prices of the cart.'),
		'state'      => array(50, 'The code or the name of a state. Asked for where the store lists the country\'s states; one it does not list is refused there.'),
		'zip'        => array(50, 'Asked for where the country has one.'),
		'phone'      => array(50, '4 to 15 digits with spaces, + - . / ( ) between them.'),
		'po_number'  => array(50, 'The buyer\'s own purchase order number.'),
		'tax_number' => array(32, 'For the invoice, 20 characters on a site whose database update has not run yet: VKN or TCKN in Turkey, the VAT number in the EU, where a confirmed one of another member state than the shop\'s means no VAT on what is delivered there.'),
		'tax_office' => array(100, 'Sent with tax_number: a new number clears the office.'),
		'note'       => array(1000, 'The buyer\'s note to the shop, plain text.')
	) as $name => $rule) {

		$params[] = array('name' => $name, 'in' => 'body', 'type' => 'string', 'max_length' => $rule[0]) + (($rule[1] !== '') ? array('description' => $rule[1]) : array());

	}

	$params[] = array('name' => 'tax_exempt', 'in' => 'body', 'type' => 'bool', 'description' => 'The buyer\'s word that they are exempt from tax. It counts where the shop takes one; the answer\'s tax_exempt says so.');

	return $params;

}

// The call a page builds a payment service's card fields with. The table has it
// once such a service is named (api_storefront_pay_routes()).
function api_storefront_pay_intent_routes() {

	return array(
		array(
			'id'      => 'storefront.checkout.payment_intent',
			'method'  => 'POST',
			'path'    => '/storefront/checkout/payment-intent',
			'file'    => 'api/resources/storefront_pay_fields.php',
			'scope'   => 'storefront:checkout',
			'handler' => 'api_storefront_checkout_payment_intent',
			'cart_token' => true,
			'mcp'     => false,
			'returns' => api_storefront_pay_intent_shape(),
			'summary' => 'What a page needs to take a card',
			'description' => 'For a method whose kind is card_fields: what the page builds the payment service\'s own card fields with, and total, the amount the card is charged with its surcharge. client goes to Stripe\'s Payment Element as it is, else Stripe refuses the token made there. Where client.payment_method_types has no link, make the element with elements.create(\'payment\', { wallets: { link: \'never\' } }), or Stripe shows Link though the shop has it off. Nothing is charged or made at the service; call it again when the checkout has changed. No call of this API takes a card number. 409 checkout_incomplete, field naming the first of missing; 409 payment_method_unavailable: the shop takes no card this way, or nothing is due. Needs an Idempotency-Key, else 400 idempotency_key_required.',
			'params'  => array(
				array('name' => 'use_store_credit', 'in' => 'body', 'type' => 'bool', 'default' => true, 'description' => 'false leaves the customer\'s store credit unused. Send the confirm the same.')
			)
		)
	);

}
