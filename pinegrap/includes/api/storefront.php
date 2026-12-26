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
				array('name' => 'company',        'in' => 'body', 'type' => 'string', 'max_length' => 50),
				array('name' => 'title',          'in' => 'body', 'type' => 'string', 'max_length' => 50),
				array('name' => 'home_phone',     'in' => 'body', 'type' => 'string', 'max_length' => 50, 'description' => '4 to 15 digits with spaces, + - . / ( ) between them; an extension may follow after x, ext or #.'),
				array('name' => 'mobile_phone',   'in' => 'body', 'type' => 'string', 'max_length' => 50, 'description' => '4 to 15 digits with spaces, + - . / ( ) between them; an extension may follow after x, ext or #.'),
				array('name' => 'business_phone', 'in' => 'body', 'type' => 'string', 'max_length' => 50, 'description' => '4 to 15 digits with spaces, + - . / ( ) between them; an extension may follow after x, ext or #.'),
				array('name' => 'fax',            'in' => 'body', 'type' => 'string', 'max_length' => 50),
				array('name' => 'address_1',      'in' => 'body', 'type' => 'string', 'max_length' => 255, 'description' => '50 characters on a site whose address lines are not widened yet.'),
				array('name' => 'address_2',      'in' => 'body', 'type' => 'string', 'max_length' => 255),
				array('name' => 'city',           'in' => 'body', 'type' => 'string', 'max_length' => 50),
				array('name' => 'state',          'in' => 'body', 'type' => 'string', 'max_length' => 50),
				array('name' => 'zip',            'in' => 'body', 'type' => 'string', 'max_length' => 10),
				array('name' => 'country',        'in' => 'body', 'type' => 'string', 'max_length' => 50, 'description' => 'A country code of the store, as DE or TR.'),
				array('name' => 'timezone',       'in' => 'body', 'type' => 'string', 'max_length' => 255, 'description' => 'As Europe/Istanbul; empty for the site\'s own.'),
				array('name' => 'tax_number',     'in' => 'body', 'type' => 'string', 'max_length' => 20),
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
			'details' => 'Amounts are in minor units of currency; price is per unit, tax the whole line\'s. sku is the product\'s code and name its title. shipment_id names the shipments row the line goes in, null for a line that is not shipped. estimated_arrival is there while something is on its way or left to ship, delivered_on once the last parcel arrived. payment.card is the masked number. withdrawal is null for a cancelled order and one with nothing to ship; estimated is true until the delivery is known. return_options is what can still be sent back: null where customers cannot ask for returns; per shipment until, the last day to ask, and per line returnable, how many are left. pieces is filled when each piece of a line has answers of its own: name the ones that come back. returns are the requests made, newest first, with what the customer can still do about each. proof is null for a line no proof is asked for; else state is to_send, sent, changes or approved, waits whether the line is held for it, and versions every proof sent, newest first: can_answer is true for the one POST .../proofs/{id}/answer takes, and file.url gives its bytes to the same two credentials. file_url and label_url open for the customer signed in on the website.',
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
				array('name' => 'state', 'in' => 'body', 'type' => 'string', 'max_length' => 50, 'description' => 'Required where the store lists the country\'s states.'),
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
				array('name' => 'state', 'in' => 'body', 'type' => 'string', 'max_length' => 50, 'description' => 'Required where the store lists the country\'s states.'),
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
			'details' => '409 returns_off: customers cannot ask for returns on this site. 409 not_sent: the goods have not left yet. 409 delivery_date_unknown: the delivery date is not known yet. 409 return_period_ended: the last day has passed. 409 order_not_returnable: a cancelled order. 409 no_shipping_address: nothing of the order was shipped. 409 return_in_progress: another request for the order is being written, try again. More of a line than is left is 422 on items.',
			'params'  => array(
				array('name' => 'number', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true, 'description' => 'order_number from the list.'),
				array('name' => 'shipment_id', 'in' => 'body', 'type' => 'int', 'min' => 1, 'description' => 'The delivery the goods came in. Optional while the order went to one address.'),
				array('name' => 'items',       'in' => 'body', 'type' => 'list', 'of' => array('order_item_id' => 'integer', 'quantity' => 'integer', 'pieces' => 'integer[]?', 'exchange_product_id' => 'integer?'), 'max_items' => 200, 'required' => true, 'description' => 'Lines of that delivery, each once. pieces: the numbers of the pieces that come back, for a line whose pieces are listed. exchange_product_id: the size or colour wanted instead, one of the line\'s exchanges in return_options; null or left out is money back. A wish: nothing is reserved.'),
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
			'description' => 'Records the customer\'s answer as the website\'s proof page does and mails the shop. Show the customer the file first: an approval is what the goods are made by, and an answer is given once. The same answer sent again is 200 and mailed once. 409 proof_changed: a newer version was sent, read the order again. 409 proof_answered: it was answered already. 409 proof_file_gone: the file is no longer there, the shop has to send it again. 409 proof_answered_often: ten answers to one line within an hour. 409 order_cancelled.',
			'params'  => array(
				array('name' => 'number', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true, 'description' => 'order_number from the list.'),
				array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true, 'description' => 'The version whose can_answer is true.'),
				array('name' => 'answer', 'in' => 'body', 'type' => 'enum', 'values' => array('approved', 'changes'), 'required' => true),
				array('name' => 'name', 'in' => 'body', 'type' => 'string', 'max_length' => 100, 'required' => true, 'description' => 'Who answers, as the customer typed it.'),
				array('name' => 'note', 'in' => 'body', 'type' => 'string', 'max_length' => 5000, 'description' => 'What is to be changed. Required with answer changes.')
			)
		)

	);

}
