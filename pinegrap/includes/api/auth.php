<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// Who is calling.
//
// Both halves of the credential belong to the application. The surface this
// replaces split them: the key identified an application but the secret
// identified a person, so any person's secret opened any application's key, the
// rights that applied were a collision of two unrelated things, and rotating a
// secret broke every integration its owner had ever created.
//
// Here the key names the application and the secret proves it, the application
// carries its own scopes, and the owner is consulted only to cap what those
// scopes can reach. Nothing about a browser session takes part: the public
// entry point runs with no session at all, so a signed-in operator's cookie can
// never decide what an unauthenticated call is allowed to do.

if (!defined('PG_API_ENTRY')) {
	exit;
}

// The authenticated application for this request, or null before authentication
// has run. The log writer reads it, which is why a refused request still logs
// with application zero rather than not at all. false takes it away again, for
// a route run inside a panel request, which has none of its own.
function api_current_app($app = null) {

	static $current = null;

	if ($app !== null) {

		$current = ($app === false) ? null : $app;

	}

	return $current;

}

function api_current_scopes($scopes = null) {

	static $current = array();

	if ($scopes !== null) {

		$current = $scopes;

	}

	return $current;

}

function api_require_scope($needed) {

	if (!api_has_scope(api_current_scopes(), $needed)) {

		api_fail_scope($needed);

	}

}

// Credentials off the wire, in order of preference.
//
// An application token (api_app_token(), Authorization: Bearer pgkt_...)
// first: it is the key and the secret in one value, taken exactly as Basic
// is, so the rate limit, the log line, the grace of a previous secret and the
// firewall's count of a wrong secret are the same. Only from the header,
// never from the body or the query string.
//
// HTTP Basic next, because every client speaks it - curl, Postman, Swagger UI,
// the automation tools people wire sites into - and because the header is not
// written to access logs the way a query string is. The two custom headers are
// for clients that cannot set an Authorization header.
//
// Credentials in the body or the query string are accepted only from a test key.
// A live secret in a URL ends up in the web server's access log, in any proxy in
// front of it, and in the browser history of whoever pasted it, and no amount of
// convenience is worth that.
function api_read_credentials($input) {

	$key    = '';
	$secret = '';

	$authorization = api_header('Authorization');

	$token = api_app_token_parse(api_read_bearer());

	if ($token !== null) {

		return $token;

	}

	if ($authorization !== '' && stripos($authorization, 'basic ') === 0) {

		$decoded = base64_decode(substr($authorization, 6), true);

		if ($decoded !== false && strpos($decoded, ':') !== false) {

			list($key, $secret) = explode(':', $decoded, 2);

		}

	}

	// Some server configurations hand Basic credentials to PHP directly instead
	// of leaving the header in place.
	if ($key === '' && isset($_SERVER['PHP_AUTH_USER'])) {

		$key    = (string)$_SERVER['PHP_AUTH_USER'];
		$secret = isset($_SERVER['PHP_AUTH_PW']) ? (string)$_SERVER['PHP_AUTH_PW'] : '';

	}

	if ($key === '') {

		$key    = api_header('X-Pinegrap-Key');
		$secret = api_header('X-Pinegrap-Secret');

	}

	// Only a test key is read from the body or the query string, as the note
	// above says. A live key offered this way is left where it is, so the
	// request is answered as one that carried no credentials at all.
	if ($key === '' && isset($input['api_key']) && strpos(trim((string)$input['api_key']), 'pg_test_') === 0) {

		$key    = (string)$input['api_key'];
		$secret = isset($input['api_secret']) ? (string)$input['api_secret'] : '';

	}

	return array('key' => trim($key), 'secret' => trim($secret));

}

// Tell the firewall that this address guessed wrong.
//
// The endpoint is outside the firewall's per address limit for sign-in and
// checkout scripts (waf.php, waf_handle_rate_sensitive), because an application
// calling it with the key it was given is not the thing that limit is for. This
// is: a caller working through keys or secrets it does not have. Same weight
// the firewall gives its own rate offences, so the same automatic ban follows a
// run of them.
//
// The firewall is loaded by init.php on every request and switched off by its
// own setting rather than by being absent, but it is a separate component and
// the API does not fail because it is missing. Its monitoring mode is honoured:
// an installation that is only watching stays watching.
function api_offence() {

	if (!function_exists('waf_register_offence')
		|| !function_exists('waf_client_ip')
		|| !function_exists('waf_mode')) {

		return;

	}

	waf_register_offence(waf_client_ip(), 5, (waf_mode() === 'block'));

}

// A device's access token, from Authorization: Bearer. Only the header is read:
// a token in a query string ends up in access logs exactly like a secret would.
function api_read_bearer() {

	$authorization = api_header('Authorization');

	if (($authorization !== '') && (stripos($authorization, 'bearer ') === 0)) {

		return trim(substr($authorization, 7));

	}

	return '';

}

// Authenticate, or answer and exit. Returns the application row with its
// effective scopes already worked out.
//
// A Bearer token is a person's own team devices session or an OAuth connection
// (includes/api/devices.php), unless it is an application token
// (api_app_token_is()); anything else is an application's key and
// secret. The two never mix: a
// device application carries no secret, so its key cannot be used as HTTP
// Basic credentials.
function api_authenticate($input) {

	$bearer = api_read_bearer();

	if (($bearer !== '') && !api_app_token_is($bearer)) {

		return api_device_authenticate($bearer);

	}

	// A token that carries the prefix but not a key and a secret is a wrong
	// credential, counted like a wrong secret, not a missing one.
	if (($bearer !== '') && (api_app_token_parse($bearer) === null)) {

		api_offence();

		api_fail_unauthorized();

	}

	$credentials = api_read_credentials($input);

	if ($credentials['key'] === '' || $credentials['secret'] === '') {

		// The MCP server is reached through OAuth: the AI application signs
		// a person in and calls with the token it was given (the challenge
		// on this 401 says where). Asking it for an API key would send its
		// user looking for the wrong thing.
		if (defined('PG_MCP_ENTRY')) {

			api_fail(401, 'credentials_missing', lang('Sign-in required. Connect your application to this site so it can sign you in and receive an access token.'));

		}

		// Challenged like a wrong key (api_fail_unauthorized()), so a client
		// library that waits for the challenge before it sends credentials
		// gets one.
		api_basic_challenge();

		api_fail(401, 'credentials_missing', lang('An API key and secret are required.'));

	}

	// One indexed lookup on the public identifier. The old surface hashed the
	// supplied key to find the row, which worked but meant the key could not be
	// shown in a list or searched for; here the key is the identifier and only
	// the secret is hashed.
	$app = api_row("SELECT id, name, api_key, api_secret_hash, api_secret_prev_hash,
			api_secret_prev_expires, owner_user_id, scopes, ip_allowlist,
			status, expires_at, rate_limit_per_min, last_used_timestamp
		FROM api_apps
		WHERE api_key = '" . escape($credentials['key']) . "'
		LIMIT 1");

	if ($app === null) {

		// Deliberately the same answer as a wrong secret. Telling the two apart
		// turns the endpoint into a way to find out which keys exist.
		api_offence();

		api_fail_unauthorized();

	}

	// The application is known from here on, so its identity goes on the log row
	// even when the call is about to be refused. A key being hammered with the
	// wrong secret is exactly the thing the log has to show.
	api_current_app($app);

	if (!api_secret_matches($app, $credentials['secret'])) {

		api_offence();

		api_fail_unauthorized();

	}

	if ($app['status'] !== 'active') {

		api_fail(403, 'application_disabled', lang('This application is not active.'));

	}

	if ((int)$app['expires_at'] > 0 && (int)$app['expires_at'] < time()) {

		api_fail(403, 'application_expired', lang('This application key has expired.'));

	}

	api_check_ip_allowlist($app);

	// A key whose owner is disabled answers like an invalid one. Not counted
	// as an offence: the caller holds a real key and only keeps retrying it.
	if (pg_user_id_is_disabled((int)$app['owner_user_id'])) {

		api_fail_unauthorized();

	}

	$owner = api_load_owner((int)$app['owner_user_id']);

	if ($owner === null) {

		// The account that delegated these rights is gone. The application
		// cannot outlive it, because there is no longer anything capping what
		// it may reach.
		api_fail(403, 'owner_unavailable', lang('The account that owns this application is no longer available.'));

	}

	$granted = json_decode((string)$app['scopes'], true);

	$app['owner']  = $owner;
	$app['scopes'] = api_effective_scopes(is_array($granted) ? $granted : array(), $owner);

	api_current_app($app);

	api_current_scopes($app['scopes']);

	return $app;

}

// The current secret, or the previous one while its grace period runs.
//
// Rotation is the reason for the second hash. Issuing a new secret and expecting
// every integration to be updated in the same instant is not how a live site
// works, so the old secret keeps answering for a while and the operator can move
// the sync over without a window of failing calls.
//
// A row with no stored hash is never matched (api_secret_hash_accepts()): a
// key made without a secret, as Pinegrap AI's is, cannot sign in this way.
function api_secret_matches($app, $supplied) {

	return api_secret_hash_matches_app($app, api_secret_hash($supplied), time());

}

// An empty list means no restriction. Entries may be plain addresses, wildcards
// or CIDR ranges; matching is the firewall's own, so an operator writes the same
// notation here that they already write there.
function api_check_ip_allowlist($app) {

	if (api_ip_allowlist_admits($app['ip_allowlist'], api_client_ip())) {

		return;

	}

	api_fail(403, 'ip_not_allowed', lang('This address is not on the allow list for this application.'));

}

// The owner, in the shape the scope rules expect. Signed-out, suspended,
// disabled or deleted accounts answer null.
function api_load_owner($user_id) {

	if ($user_id <= 0) {

		return null;

	}

	// Every other right on the account is read in the same query (the
	// loop below): one column a query cost fourteen round trips on every
	// API call.
	$extra = api_owner_permission_columns();

	$row = api_row("SELECT user_id, user_username, user_role,
			user_manage_ecommerce, user_manage_contacts, user_manage_forms"
			. (empty($extra) ? '' : ', ' . implode(', ', $extra)) . "
		FROM user
		WHERE user_id = '" . (int)$user_id . "'" . pg_user_enabled_sql() . "
		LIMIT 1");

	if ($row === null) {

		return null;

	}

	// The three rights are 'yes' or 'no' in the table, and every reader of the
	// owner compares them loosely, the way the panel compares its own booleans.
	// A non-empty string is true under that comparison - 'no' included - so the
	// raw column would grant every one of them to every account. They are
	// turned into booleans here, once, the way validate_user() turns them for
	// the panel; '1' is accepted as well because some releases wrote that.
	$flag = function ($value) {

		return in_array(strtolower(trim((string)$value)), array('yes', '1', 'true'), true);

	};

	$owner = array(
		'id'               => (int)$row['user_id'],
		'username'         => $row['user_username'],
		'role'             => (int)$row['user_role'],
		'manage_ecommerce' => $flag($row['user_manage_ecommerce']),
		'manage_contacts'  => $flag($row['user_manage_contacts']),
		'manage_forms'     => $flag($row['user_manage_forms'])
	);

	// Every other right on the account, whoever defined it.
	//
	// A module caps its own scopes at what the owner holds (see
	// includes/api/modules.php), and the right it looks at is one this file has
	// never heard of - manage_erp, manage_erp_cash, whatever comes next. Read
	// by shape rather than by name so the API does not have to learn a column
	// every time a module ships one, and probed rather than assumed because
	// those columns arrive with the upgrade that adds them.
	foreach ($extra as $column) {

		$owner[preg_replace('/^user_/', '', $column)] = array_key_exists($column, $row) ? $row[$column] : null;

	}

	return $owner;

}

// The account's permission columns beyond the three read by name. The
// column list comes from the schema cache (pg_schema_columns()), so a call
// asks no query for it once the cache knows the table; SHOW COLUMNS is the
// fallback where the cache cannot answer.
function api_owner_permission_columns() {

	static $columns = null;

	if ($columns !== null) {

		return $columns;

	}

	$names = function_exists('pg_schema_columns') ? pg_schema_columns('user') : null;

	if (!is_array($names)) {

		$names = array();

		foreach (api_rows("SHOW COLUMNS FROM user LIKE '%manage\\_%'") as $row) {

			$names[] = isset($row['Field']) ? (string)$row['Field'] : '';

		}

	}

	$columns = api_owner_permission_columns_pick($names);

	return $columns;

}

// The permission columns among a table's column names (pure): a name holding
// "manage_", other than the three api_load_owner() reads by name, and only a
// plain name, since each is written into the SELECT as it is.
function api_owner_permission_columns_pick($names) {

	$known = array('user_manage_ecommerce', 'user_manage_contacts', 'user_manage_forms');

	$picked = array();

	foreach ((array)$names as $name) {

		$name = (string)$name;

		if ((strpos($name, 'manage_') === false) || in_array($name, $known, true)
			|| (preg_match('/^[a-z0-9_]+$/', $name) !== 1) || in_array($name, $picked, true)) {

			continue;

		}

		$picked[] = $name;

	}

	return $picked;

}
