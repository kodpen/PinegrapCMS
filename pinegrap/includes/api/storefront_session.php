<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The shopper behind a storefront call: the customer token, its refresh
 * token and the auth_tokens row (kind 'customer') both stand on.
 *
 * An application calls with its own credentials; the shopper rides on top in
 * the Pinegrap-Customer-Token header. The token holds no permission: the
 * application's storefront scopes open the routes, the token only says who
 * is shopping. The application's owner is never the shopper.
 *
 * The access token is cu1.<selector>.<exp>.<mac> and is stored nowhere: the
 * mac covers the application, the session and the hour. The refresh token is
 * selector:validator, as the website's cookie; the row keeps an HMAC of the
 * validator, so it can neither be read back nor be used as that cookie.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_API_ENTRY') && !defined('PG_API_PANEL')) {
	exit;
}

function api_storefront_access_lifetime() {

	return 3600;

}

function api_storefront_refresh_lifetime() {

	return 30 * 86400;

}

// How long a refresh token that was just exchanged is answered again: a
// retry after a dropped connection, or calls that ran out together.
function api_storefront_refresh_grace() {

	return 60;

}

// The customer sessions one person keeps; the least recently used gives way.
function api_storefront_sessions_per_user() {

	return 10;

}

/* ---------------------------------------------------------------------------
   The tokens (pure)
   --------------------------------------------------------------------------- */

function api_storefront_access_token($selector, $app_id, $expires, $key) {

	$mac = hash_hmac('sha256', "pg-storefront-access\n" . (int)$app_id . "\n" . $selector . "\n" . (int)$expires, (string)$key);

	return 'cu1.' . $selector . '.' . (int)$expires . '.' . $mac;

}

// What a customer token says of itself: 'ok', 'expired' or 'invalid', and
// the session it names. The session is named for an expired token too, since
// its mac is the site's own.
function api_storefront_access_read($token, $app_id, $now, $key) {

	$invalid = array('state' => 'invalid', 'selector' => '');

	if (((string)$key === '') || !is_string($token) || (preg_match('/\Acu1\.([0-9a-f]{24})\.([0-9]{1,12})\.[0-9a-f]{64}\z/', $token, $part) !== 1)) {

		return $invalid;

	}

	if (!hash_equals(api_storefront_access_token($part[1], $app_id, (int)$part[2], $key), $token)) {

		return $invalid;

	}

	return array('state' => ((int)$part[2] < (int)$now) ? 'expired' : 'ok', 'selector' => $part[1]);

}

// The first validator of a session. Worked out from the row rather than
// drawn, so that a retry of the sign-in under its Idempotency-Key can be
// given the first answer although neither the row nor the record holds it.
function api_storefront_refresh_first($selector, $user_id, $created_at, $app_id, $key) {

	return hash_hmac('sha256', "pg-storefront-refresh-first\n" . (int)$app_id . "\n" . $selector . "\n" . (int)$user_id . "\n" . (int)$created_at, (string)$key);

}

// The validator an exchange of $validator gives. Derived, as a device's is
// (api_device_token_next()), so every exchange of one token gives the same.
function api_storefront_refresh_next($selector, $validator, $app_id, $key) {

	return hash_hmac('sha256', "pg-storefront-refresh-next\n" . (int)$app_id . "\n" . $selector . "\n" . $validator, (string)$key);

}

// What the row keeps of a validator. The application is part of it, so a
// token works only through the application it was given to.
function api_storefront_refresh_hash($validator, $app_id, $key) {

	return hash_hmac('sha256', "pg-storefront-refresh-row\n" . (int)$app_id . "\n" . $validator, (string)$key);

}

// What to do with a presented validator, given its row:
//
//   rotate   the current token: exchange it
//   again    the one before it, within the grace: the same pair once more
//   reused   the one before it, later: somebody holds a copy, end the session
//   expired  the current token, past its thirty days
//   invalid  anything else
//
// The row holds no second hash and no time of exchange. The token before is
// known by its successor being the row's, and an exchange always writes
// expires_at a full lifetime ahead, which says when it was.
function api_storefront_refresh_decision($row, $validator, $app_id, $now, $key) {

	if (((string)$key === '') || !is_array($row) || !isset($row['kind']) || ((string)$row['kind'] !== 'customer')) {

		return 'invalid';

	}

	$stored = (string)$row['validator_hash'];

	if (hash_equals($stored, api_storefront_refresh_hash($validator, $app_id, $key))) {

		return ((int)$row['expires_at'] < (int)$now) ? 'expired' : 'rotate';

	}

	$next = api_storefront_refresh_next((string)$row['selector'], $validator, $app_id, $key);

	if (!hash_equals($stored, api_storefront_refresh_hash($next, $app_id, $key))) {

		return 'invalid';

	}

	$exchanged = (int)$row['expires_at'] - api_storefront_refresh_lifetime();

	return (((int)$now - $exchanged) > api_storefront_refresh_grace()) ? 'reused' : 'again';

}

/* ---------------------------------------------------------------------------
   The row
   --------------------------------------------------------------------------- */

// Opens a session for a person who has passed the website's door.
function api_storefront_session_open($app, $user_id) {

	$app_id = (int)$app['id'];
	$user_id = (int)$user_id;
	$selector = bin2hex(random_bytes(12));
	$now = time();
	$validator = api_storefront_refresh_first($selector, $user_id, $now, $app_id, pg_encryption_key_own());

	// user_agent carries the application's name: the caller is its server,
	// and the name is what the person knows the session by.
	api_exec("INSERT INTO auth_tokens
		(selector, validator_hash, user_id, expires_at, created_at, last_used_at, user_agent, ip_address, kind)
		VALUES (
			'" . escape($selector) . "',
			'" . escape(api_storefront_refresh_hash($validator, $app_id, pg_encryption_key_own())) . "',
			'" . $user_id . "',
			'" . ($now + api_storefront_refresh_lifetime()) . "',
			'" . $now . "',
			'" . $now . "',
			'" . escape(mb_substr(api_storefront_app_name($app), 0, 255)) . "',
			'" . escape(mb_substr(api_client_ip(), 0, 45)) . "',
			'customer'
		)");

	$older = api_rows("SELECT selector FROM auth_tokens
		WHERE user_id = '" . $user_id . "' AND kind = 'customer' AND selector <> '" . escape($selector) . "'
		ORDER BY GREATEST(last_used_at, created_at) DESC, created_at DESC
		LIMIT 1000");

	foreach (array_slice($older, api_storefront_sessions_per_user() - 1) as $row) {

		pg_auth_token_revoke((string)$row['selector']);

	}

	return api_storefront_session_tokens($selector, $validator, $user_id, $app_id, $now + api_storefront_refresh_lifetime());

}

// The application's own name. A connection's name holds the username of the
// person who approved it, which a shopper has no business reading.
function api_storefront_app_name($app) {

	if (isset($app['oauth_client']['name'])) {

		return (string)$app['oauth_client']['name'];

	}

	return isset($app['name']) ? (string)$app['name'] : '';

}

function api_storefront_session_tokens($selector, $validator, $user_id, $app_id, $refresh_expires) {

	$expires = time() + api_storefront_access_lifetime();

	return array(
		'error'           => '',
		'selector'        => $selector,
		'user_id'         => (int)$user_id,
		'access_token'    => api_storefront_access_token($selector, $app_id, $expires, pg_encryption_key_own()),
		'access_expires'  => $expires,
		'refresh_token'   => $selector . ':' . $validator,
		'refresh_expires' => (int)$refresh_expires
	);

}

// The session row with its person, null when either is gone or the account is
// disabled.
function api_storefront_session_row($selector) {

	return api_row("SELECT auth_tokens.*, user.user_contact, user.user_username
		FROM auth_tokens
		INNER JOIN user ON user.user_id = auth_tokens.user_id
		WHERE auth_tokens.selector = '" . escape($selector) . "' AND auth_tokens.kind = 'customer'" . pg_user_enabled_sql('user') . "
		LIMIT 1");

}

// Exchanges a refresh token. 'error' is '' with the new pair, 'invalid',
// 'expired', or 'setup' for an account whose role now needs a second step it
// does not have.
function api_storefront_session_exchange($presented, $app) {

	$app_id = (int)$app['id'];

	if (preg_match('/\A([0-9a-f]{24}):([0-9a-f]{64})\z/', trim((string)$presented), $part) !== 1) {

		return array('error' => 'invalid');

	}

	list(, $selector, $validator) = $part;

	// Read again when another exchange of the same token wrote first: the row
	// then holds this token's successor, and the answer is the same pair.
	for ($round = 0; $round < 3; $round++) {

		$row = api_storefront_session_row($selector);
		$decision = api_storefront_refresh_decision($row, $validator, $app_id, time(), pg_encryption_key_own());

		if ($decision === 'reused') {

			pg_auth_token_revoke($selector);

			log_activity(lang('a shopper was signed out because a used refresh token was presented again'), (string)$row['user_username']);

		}

		if ($decision === 'expired') {

			pg_auth_token_revoke($selector);

			return array('error' => 'expired');

		}

		if (($decision !== 'rotate') && ($decision !== 'again')) {

			return array('error' => 'invalid');

		}

		// Asked before the exchange, as a remembered browser is: a refusal
		// that may pass must not cost the application its token.
		$refusal = pg_auth_remembered_signin_refusal((int)$row['user_id']);

		if ($refusal !== '') {

			return array('error' => ($refusal === 'factor') ? 'setup' : 'invalid');

		}

		$next = api_storefront_refresh_next($selector, $validator, $app_id, pg_encryption_key_own());

		if ($decision === 'again') {

			return api_storefront_session_tokens($selector, $next, $row['user_id'], $app_id, $row['expires_at']);

		}

		$now = time();

		$written = api_exec("UPDATE auth_tokens SET
				validator_hash = '" . escape(api_storefront_refresh_hash($next, $app_id, pg_encryption_key_own())) . "',
				expires_at = '" . ($now + api_storefront_refresh_lifetime()) . "',
				last_used_at = '" . $now . "',
				ip_address = '" . escape(mb_substr(api_client_ip(), 0, 45)) . "'
			WHERE selector = '" . escape($selector) . "'
				AND validator_hash = '" . escape((string)$row['validator_hash']) . "'");

		if ($written === 1) {

			return api_storefront_session_tokens($selector, $next, $row['user_id'], $app_id, $now + api_storefront_refresh_lifetime());

		}

	}

	return array('error' => 'invalid');

}

// The 'idempotency_restore' function of sign-in and sign-up: a retry answered
// from its record gets the tokens the record leaves out, while the session
// still stands on its first refresh token. Once it was exchanged or ended
// they stay null, and the application signs the person in again.
function api_storefront_session_restore($stored) {

	$selector = (is_array($stored) && isset($stored['session_id']) && is_string($stored['session_id'])) ? $stored['session_id'] : '';

	if ($selector === '') {

		return $stored;

	}

	$app = api_current_app();
	$app_id = (int)$app['id'];
	$row = api_storefront_session_row($selector);

	if ($row === null) {

		return $stored;

	}

	$first = api_storefront_refresh_first($selector, $row['user_id'], $row['created_at'], $app_id, pg_encryption_key_own());

	if ((api_storefront_refresh_decision($row, $first, $app_id, time(), pg_encryption_key_own()) !== 'rotate')
		|| (pg_auth_remembered_signin_refusal((int)$row['user_id']) !== '')) {

		return $stored;

	}

	require_once(dirname(__FILE__) . '/resources/storefront_customer.php');

	return array_merge($stored, api_storefront_session_token_fields(
		api_storefront_session_tokens($selector, $first, $row['user_id'], $app_id, $row['expires_at'])));

}

/* ---------------------------------------------------------------------------
   Who is shopping
   --------------------------------------------------------------------------- */

// A presented customer token against its row: 'error' is '' or the error code
// it is refused with.
function api_storefront_token_check($token, $app_id) {

	$read = api_storefront_access_read($token, $app_id, time(), pg_encryption_key_own());

	if ($read['state'] !== 'ok') {

		return array('error' => ($read['state'] === 'expired') ? 'customer_token_expired' : 'customer_token_invalid');

	}

	$row = api_storefront_session_row($read['selector']);

	if ($row === null) {

		return array('error' => 'customer_token_invalid');

	}

	return array('error' => '', 'row' => $row);

}

// The answer to a customer token that does not hold.
function api_storefront_token_refused($error) {

	if ($error === 'customer_token_expired') {

		api_fail(401, 'customer_token_expired', lang('The customer token has expired. Renew it with the refresh token.'));

	}

	api_fail(401, 'customer_token_invalid', lang('The customer token is not valid. Sign the customer in again.'));

}

// The shopper of this call:
//
//   array('kind' => 'guest'|'customer', 'user_id', 'contact_id', 'order_id')
//
// A guest without a customer token; a token that was sent and does not hold
// is refused rather than read as a guest, or a basket would change hands
// without a word. A handler reads the buyer here and nowhere else.
function api_storefront_shopper() {

	$token = trim((string)api_header('Pinegrap-Customer-Token'));

	if ($token === '') {

		return array('kind' => 'guest', 'user_id' => 0, 'contact_id' => 0, 'order_id' => 0);

	}

	$app = api_current_app();
	$check = api_storefront_token_check($token, (int)$app['id']);

	if ($check['error'] !== '') {

		api_storefront_token_refused($check['error']);

	}

	$row = $check['row'];

	// Last use, at most once a minute, as a device's.
	if ((time() - (int)$row['last_used_at']) >= 60) {

		api_exec("UPDATE auth_tokens SET last_used_at = '" . time() . "' WHERE selector = '" . escape($row['selector']) . "'");

	}

	return array(
		'kind'       => 'customer',
		'user_id'    => (int)$row['user_id'],
		'contact_id' => (int)$row['user_contact'],
		'order_id'   => 0
	);

}

// The signed-in customer, for a route marked 'customer_token'.
function api_storefront_customer() {

	$shopper = api_storefront_shopper();

	if ($shopper['kind'] !== 'customer') {

		api_storefront_customer_required();

	}

	return $shopper;

}

function api_storefront_customer_required() {

	api_fail(401, 'customer_token_required', lang('Send the customer token in the Pinegrap-Customer-Token header.'));

}

// Whose name an Idempotency-Key is kept under, so that two shoppers behind
// one application who happen to use one key are never answered with each
// other's answer (api_idempotency_scoped_key()): the customer's session, else
// the guest's cart, else, for the call that starts a cart, the address the
// application states.
//
// Asked before a recorded answer is given back, so a token that opens nothing
// (any more) is refused here, by the routes that read it: a record is no way
// round it. '' where the route reads no token, or none was sent; the handler
// then asks for it.
function api_storefront_key_shopper() {

	$app = api_current_app();
	$route = (array)api_current_route();

	if (!is_array($app) || (empty($route['customer_token']) && empty($route['cart_token']))) {

		return '';

	}

	$token = trim((string)api_header('Pinegrap-Customer-Token'));

	if ($token !== '') {

		// Signing out twice is answered alike, also once the token ran out.
		if (!empty($route['ended_token'])) {

			$read = api_storefront_access_read($token, (int)$app['id'], time(), pg_encryption_key_own());
			$check = array('error' => ($read['state'] === 'invalid') ? 'customer_token_invalid' : '', 'row' => $read);

		} else {

			$check = api_storefront_token_check($token, (int)$app['id']);

		}

		if ($check['error'] !== '') {

			api_storefront_token_refused($check['error']);

		}

		return (string)$check['row']['selector'];

	}

	if (empty($route['cart_token'])) {

		return '';

	}

	require_once(dirname(__FILE__) . '/storefront_cart.php');

	$order = api_storefront_cart_of_token(!empty($route['orders_cart']));

	if ($order !== null) {

		return 'cart:' . (int)$order['id'];

	}

	if ($route['id'] !== 'storefront.cart.create') {

		return '';

	}

	$address = api_storefront_stated_address(api_header('Pinegrap-Shopper-Address'));

	if ($address === '') {

		api_fail_validation(lang('Send the shopper\'s own public IP address in the Pinegrap-Shopper-Address header with an Idempotency-Key.'), 'Pinegrap-Shopper-Address');

	}

	return 'address:' . $address;

}
