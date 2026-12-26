<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// People signed in to the API from their own device.
//
// An application key and secret belong to a server. A phone in a staff
// member's pocket is a different kind of caller on both counts: it cannot keep
// a secret - whatever ships inside an app can be read back out of it - and it
// should not act as whoever happened to create the key. It acts as the person
// who signed in on it, with that person's rights, and it can be taken away from
// them without touching anybody else's.
//
// So a device holds two tokens and no secret. The access token is sent on every
// call and lives an hour, which bounds what a copied token is worth. The
// refresh token only ever travels to /auth/refresh and is replaced each time it
// is used; the one it replaced is remembered for a moment, so an app whose
// connection dropped between the request and the answer is not signed out, and
// recognised afterwards, when seeing it again means somebody else holds a copy.
//
// Neither token is stored. The rows keep their HMACs, keyed with the site's
// ENCRYPTION_KEY exactly like an application secret (includes/api/keys.php), so
// a copy of the database alone does not sign anybody in.
//
// The operator's control is an application of the 'device' kind. Its status is
// the switch for signing in from devices at all, its scopes are the ceiling of
// what any device may reach, and its rate limit is applied to each device on
// its own.
//
// Loaded by the API entry point and, for the revocations, by the panel screens
// that end a person's sessions - which is why it is gated on init rather than
// on the API constant, and why those functions use the shared db helpers.

if (!defined('PG_INIT_LOADED')) {
	exit;
}

require_once(dirname(__FILE__) . '/pairing.php');

// How long each token lives, in seconds.
function api_device_access_lifetime() {

	return 3600;

}

function api_device_refresh_lifetime() {

	return 30 * 86400;

}

// How long the refresh token that was just replaced keeps working. Long enough
// for a retry after a dropped connection, short enough that a stolen copy used
// later is caught rather than honoured.
function api_device_refresh_grace() {

	return 60;

}

// The most devices one person may keep signed in through one application. The
// least recently used one gives way to a new sign-in rather than the sign-in
// being refused: a person replacing their phone should not have to find the
// old one first.
function api_device_limit_per_user() {

	return 20;

}

// Whether the tables are there. Files land before the schema does.
function api_devices_ready() {

	static $ready = null;

	if ($ready === null) {

		$ready = ((int)db_value("SELECT COUNT(*) FROM information_schema.TABLES
			WHERE TABLE_SCHEMA = DATABASE()
			AND TABLE_NAME = 'api_devices'") > 0);

	}

	return $ready;

}

// A fresh token. The prefix says on sight which of the two it is - in a log, a
// crash report, a support message - and gives secret scanners something to
// match.
function api_device_token_new($kind) {

	return (($kind === 'refresh') ? 'pgrt_' : 'pgat_') . bin2hex(random_bytes(24));

}

// The token an exchange of $refresh_token hands out, in the same shape as a
// fresh one. It is derived rather than drawn so that every exchange of the
// same refresh token gives the same pair: requests that arrive together with
// one token (an app whose calls all ran into an expired access token at once)
// and a retry after a dropped answer all end up holding the pair that is on
// the row, instead of each overwriting the one handed to the others. Keyed
// with the site key, so the next token cannot be worked out from the last
// one without it.
function api_device_token_next($kind, $refresh_token, $key) {

	$label = ($kind === 'refresh') ? 'refresh' : 'access';

	$mac = hash_hmac('sha256', 'pg-device-next-' . $label . "\n" . trim((string)$refresh_token), (string)$key);

	return (($kind === 'refresh') ? 'pgrt_' : 'pgat_') . substr($mac, 0, 48);

}

// The application that devices sign in through.
//
// A client that names its key gets that application, provided it is a device
// application. A client that names none - a general mobile app that only knows
// the site's address - gets the site's device application; with more than one,
// the oldest usable one (api_device_app_usable_where()), so the answer does not
// change when a second is added for testing, and an older application past its
// expiry does not hide a newer usable one the Team devices switch counts as on.
function api_device_app($client_key = '') {

	$client_key = trim((string)$client_key);

	$where = ($client_key !== '')
		? "api_key = '" . escape($client_key) . "'"
		: api_device_app_usable_where(time());

	return api_row("SELECT id, name, api_key, owner_user_id, scopes, ip_allowlist,
			status, expires_at, rate_limit_per_min, kind
		FROM api_apps
		WHERE kind = 'device' AND " . $where . "
		ORDER BY id ASC
		LIMIT 1");

}

// The SQL condition for a device application usable at $now: active and not
// past expires_at (0 means no expiry). The same test as api_device_app_check()
// and api_device_switch_app_usable(); sign-in without a key, the discovery
// document and pairing all pick the oldest application that passes it.
function api_device_app_usable_where($now) {

	return "status = 'active' AND (expires_at <= 0 OR expires_at >= " . (int)$now . ")";

}

// Whether a device application may be used right now. Answers and exits when it
// may not.
function api_device_app_check($app) {

	if (($app === null) || ($app['status'] !== 'active')) {

		api_fail(403, 'device_signin_unavailable', lang('Signing in from a device is not switched on for this site.'));

	}

	if (((int)$app['expires_at'] > 0) && ((int)$app['expires_at'] < time())) {

		api_fail(403, 'application_expired', lang('This application key has expired.'));

	}

	api_check_ip_allowlist($app);

}

// What a device may do: the application's ceiling narrowed to what the person
// may delegate today, recomputed on every call so a demotion takes effect on
// the next request, then adjusted by api_device_scopes_adjust().
function api_device_scopes($app, $owner) {

	$granted = json_decode((string)$app['scopes'], true);

	$scopes = api_effective_scopes(is_array($granted) ? $granted : array(), $owner);

	return api_device_scopes_adjust($scopes, api_owner_scopes($owner));

}

// The adjustments on top of a device's narrowed ceiling, given what the owner
// may delegate ($owner_scopes, api_owner_scopes()):
//
//   * webhooks:manage never. A subscription sends the site's events to an
//     address; that is set up once by an integration, not by a phone.
//   * storefront:* never. The person signed in here is staff, not a shopper.
//   * account:read and account:write always. They cover the person's own
//     notifications, devices and push registration, which is what signing in
//     from a device is for in the first place.
//   * workspace:mail_send and workspace:personal_plans with workspace:write,
//     each within the owner's rights. The person's own sign-in on their device
//     stands in for the tick an OAuth connection asks for on its consent
//     screen; the plans routes serve only the caller's own plans.
function api_device_scopes_adjust(array $scopes, array $owner_scopes) {

	$scopes = array_values(array_filter($scopes, function ($scope) {
		return ($scope !== 'webhooks:manage') && (strpos((string)$scope, 'storefront:') !== 0);
	}));

	foreach (array('account:read', 'account:write') as $scope) {

		if (!in_array($scope, $scopes, true)) {

			$scopes[] = $scope;

		}

	}

	if (in_array('workspace:write', $scopes, true)) {

		foreach (array('workspace:mail_send', 'workspace:personal_plans') as $scope) {

			if (!in_array($scope, $scopes, true) && in_array($scope, $owner_scopes, true)) {

				$scopes[] = $scope;

			}

		}

	}

	sort($scopes);

	return array_values($scopes);

}

// Whether an account may hold a team device's session or an OAuth connection:
// it has a right of the panel, or a folder it may edit. A member of a
// membership site is a row in the same table and signs in with the same form,
// and has no business holding a staff token. Asked at every sign-in and on
// every call, so a right taken away counts from the next one.
//
// The folders are read last, for a user (role 3) with nothing else, and once
// a request.
function api_device_account_has_rights($owner) {

	static $edits = array();

	$scopes = api_owner_scopes($owner);
	$role = (int)$owner['role'];

	if (api_device_rights_suffice($scopes, $role, false)) {

		return true;

	}

	if ($role !== 3) {

		return false;

	}

	$user_id = isset($owner['id']) ? (int)$owner['id'] : 0;

	if (!isset($edits[$user_id])) {

		$edits[$user_id] = ($user_id > 0) && (count(get_folders_that_user_has_access_to($user_id)) > 0);

	}

	return api_device_rights_suffice($scopes, $role, $edits[$user_id]);

}

// The rule itself (pure). $scopes is api_owner_scopes() of the account. What
// every user may delegate says nothing about the panel: the site information,
// their own account, and the content review pair, whose rows are the items
// they are the person of - which takes a folder they may edit
// (pg_content_review_person_may_edit()).
function api_device_rights_suffice($scopes, $role, $edits_a_folder) {

	$role = (int)$role;

	if (($role < 0) || ($role > 3)) {

		return false;

	}

	$own = array_diff((array)$scopes, array('meta:read', 'account:read', 'account:write', 'content_review:read', 'content_review:write'));

	return ($role < 3) || !empty($own) || (bool)$edits_a_folder;

}

// Signs a device in: writes its row and hands back both tokens. The only moment
// either token exists in the clear.
//
// $oauth carries what an OAuth connection adds to the row (includes/oauth/):
// the client it belongs to, the scopes the person agreed to and the resource
// the tokens are for. Empty for a device.
function api_device_issue($app, $user_id, $name, $platform, $app_version, $oauth = array()) {

	$access  = api_device_token_new('access');
	$refresh = api_device_token_new('refresh');

	$now = time();

	$access_expires  = $now + api_device_access_lifetime();
	$refresh_expires = $now + api_device_refresh_lifetime();

	// Room for this one first, so the count never passes the limit.
	$keep = api_device_limit_per_user() - 1;

	$older = api_rows("SELECT id FROM api_devices
		WHERE user_id = '" . (int)$user_id . "' AND app_id = '" . (int)$app['id'] . "'
		ORDER BY GREATEST(last_used_timestamp, created_timestamp) DESC, id DESC
		LIMIT 1000");

	foreach (array_slice($older, $keep) as $row) {

		api_device_revoke((int)$row['id']);

	}

	$oauth_columns = '';

	$oauth_values = '';

	if (!empty($oauth)) {

		$oauth_columns = ', oauth_client_id, scopes, resource';

		$oauth_values = ",
			'" . (int)$oauth['client_id'] . "',
			'" . escape(json_encode(array_values($oauth['scopes']))) . "',
			'" . escape(mb_substr((string)$oauth['resource'], 0, 255)) . "'";

	}

	api_exec("INSERT INTO api_devices
		(app_id, user_id, name, platform, app_version, access_hash, access_expires,
		 refresh_hash, refresh_expires, created_timestamp, last_used_timestamp, last_used_ip" . $oauth_columns . ")
		VALUES (
			'" . (int)$app['id'] . "',
			'" . (int)$user_id . "',
			'" . escape(mb_substr((string)$name, 0, 100)) . "',
			'" . escape(mb_substr((string)$platform, 0, 20)) . "',
			'" . escape(mb_substr((string)$app_version, 0, 40)) . "',
			'" . escape(api_secret_hash($access)) . "',
			'" . $access_expires . "',
			'" . escape(api_secret_hash($refresh)) . "',
			'" . $refresh_expires . "',
			'" . $now . "',
			'" . $now . "',
			'" . escape(mb_substr(api_client_ip(), 0, 45)) . "'" . $oauth_values . "
		)");

	return array(
		'device_id'       => api_insert_id(),
		'access_token'    => $access,
		'access_expires'  => $access_expires,
		'refresh_token'   => $refresh,
		'refresh_expires' => $refresh_expires
	);

}

// Exchanges a refresh token for a new pair. Answers and exits when the token is
// not one that may be exchanged.
function api_device_rotate($refresh_token) {

	$rotated = api_device_rotate_pair($refresh_token);

	if ($rotated['error'] === 'expired') {

		api_fail(401, 'unauthorized', lang('The device has been signed out for too long. Sign in again.'));

	}

	if ($rotated['error'] !== '') {

		api_fail(401, 'unauthorized', lang('The refresh token is not valid. Sign in again.'));

	}

	return $rotated;

}

// The row a refresh token belongs to, current or just replaced, without
// touching it. Null when it belongs to none.
function api_device_find_refresh($refresh_token) {

	$hash = api_secret_hash(trim((string)$refresh_token));

	$row = api_row("SELECT * FROM api_devices WHERE refresh_hash = '" . escape($hash) . "' LIMIT 1");

	if ($row === null) {

		$row = api_row("SELECT * FROM api_devices WHERE refresh_prev_hash = '" . escape($hash) . "' LIMIT 1");

	}

	return $row;

}

// The exchange itself, for callers that answer in their own shape - the
// device sign-in above, and the OAuth token endpoint, which has to say
// invalid_grant rather than unauthorized. 'error' is '' on success,
// 'invalid' or 'expired' otherwise.
//
// The token is looked up among the current ones first. Found among the
// previous ones instead, it was already exchanged: within the grace period that
// is the same app retrying, or a request that ran alongside the one that
// exchanged it, and it gets the same pair again; after it, somebody else is
// holding a copy, and the device is ended so that neither copy works.
//
// $access_scopes is what an OAuth refresh narrowed the new access token to,
// or null for all the connection holds (always null for a team device). It is
// written with the pair, so the row's last exchange decides it: concurrent
// refreshes asking for different sets get the same token, which carries the
// set of whichever wrote last.
function api_device_rotate_pair($refresh_token, $access_scopes = null) {

	$hash = api_secret_hash(trim((string)$refresh_token));

	$row = api_row("SELECT * FROM api_devices WHERE refresh_hash = '" . escape($hash) . "' LIMIT 1");

	if ($row === null) {

		$replayed = api_row("SELECT id, user_id, refresh_rotated_at FROM api_devices
			WHERE refresh_prev_hash = '" . escape($hash) . "' LIMIT 1");

		if ($replayed === null) {

			return array('error' => 'invalid');

		}

		if ((time() - (int)$replayed['refresh_rotated_at']) > api_device_refresh_grace()) {

			api_device_revoke((int)$replayed['id']);

			log_activity(lang(array(
				'string' => 'a device was signed out because a used refresh token was presented again (device {var:1})',
				'vars'   => (int)$replayed['id']
			)), (string)api_value("SELECT user_username FROM user WHERE user_id = '" . (int)$replayed['user_id'] . "' LIMIT 1"));

			return array('error' => 'invalid');

		}

		$row = api_row("SELECT * FROM api_devices WHERE id = '" . (int)$replayed['id'] . "' LIMIT 1");

		if ($row === null) {

			return array('error' => 'invalid');

		}

	} elseif ((int)$row['refresh_expires'] < time()) {

		api_device_revoke((int)$row['id']);

		return array('error' => 'expired');

	}

	// The same refresh token always gives the same pair, so concurrent
	// exchanges and a retry within the grace period agree on it.
	$access  = api_device_token_next('access', $refresh_token, ENCRYPTION_KEY);
	$refresh = api_device_token_next('refresh', $refresh_token, ENCRYPTION_KEY);

	$refresh_hash = api_secret_hash($refresh);

	$now = time();

	$access_expires  = $now + api_device_access_lifetime();
	$refresh_expires = $now + api_device_refresh_lifetime();

	// The hash the caller just presented becomes the previous one. On a retry
	// within the grace period that is the same hash again, which is right: it
	// is still the one this app last held.
	//
	// Written only while the row still holds the presented token or the pair
	// it gives. A request that read the row before a concurrent exchange and
	// is only now writing finds the app already one exchange further on, and
	// leaves that newer pair in place rather than putting the older one back.
	//
	// The exchange time is the time of the first exchange of the presented
	// token. A repeat of that token within the grace period, or a concurrent
	// writer that finds the row already on the derived pair, keeps that time,
	// so presenting a used token again cannot extend the grace period and a
	// copy seen after it still ends the device. It is assigned before
	// refresh_hash because MySQL evaluates single-table UPDATE assignments
	// left to right: placed after, the IF would see the new hash.
	// Probed: the files land before the upgrade adds the column.
	$access_scopes_sql = '';

	if (pg_schema_has('api_devices', 'access_scopes')) {

		$access_scopes_sql = 'access_scopes = ' . (is_array($access_scopes)
			? "'" . escape(json_encode(array_values($access_scopes))) . "'"
			: 'NULL') . ',';

	}

	api_exec("UPDATE api_devices SET
			refresh_rotated_at = IF(refresh_hash = '" . escape($refresh_hash) . "', refresh_rotated_at, '" . $now . "'),
			access_hash = '" . escape(api_secret_hash($access)) . "',
			access_expires = '" . $access_expires . "',
			" . $access_scopes_sql . "
			refresh_prev_hash = '" . escape($hash) . "',
			refresh_hash = '" . escape($refresh_hash) . "',
			refresh_expires = '" . $refresh_expires . "',
			last_used_timestamp = '" . $now . "',
			last_used_ip = '" . escape(mb_substr(api_client_ip(), 0, 45)) . "'
		WHERE id = '" . (int)$row['id'] . "'
		AND refresh_hash IN ('" . escape($hash) . "', '" . escape($refresh_hash) . "')");

	$row['access_expires']  = $access_expires;
	$row['refresh_expires'] = $refresh_expires;
	$row['access_scopes']   = is_array($access_scopes) ? json_encode(array_values($access_scopes)) : null;

	return array(
		'error'           => '',
		'row'             => $row,
		'access_token'    => $access,
		'access_expires'  => $access_expires,
		'refresh_token'   => $refresh,
		'refresh_expires' => $refresh_expires
	);

}

// A call made with an access token. Returns the application in the shape every
// handler already reads - owner, scopes, rate limit - with the person who
// signed in as its owner, or answers and exits.
function api_device_authenticate($token) {

	if (!api_devices_ready()) {

		api_fail(401, 'unauthorized', lang('Invalid credentials.'));

	}

	$row = api_row("SELECT * FROM api_devices
		WHERE access_hash = '" . escape(api_secret_hash($token)) . "' LIMIT 1");

	if ($row === null) {

		// Not told apart from a token that was never issued, for the same reason
		// a wrong secret is not told apart from an unknown key.
		//
		// Unlike a wrong secret it is not reported to the firewall. A token is
		// 192 random bits, so there is no guessing to stop, and the usual way
		// to arrive here is a phone whose device was signed out from the panel
		// and has not noticed yet - counted as offences, one confused app would
		// get its whole office's address banned.
		api_fail(401, 'unauthorized', lang('The access token is not valid. Renew it, or sign in again.'));

	}

	if ((int)$row['access_expires'] < time()) {

		// Expected an hour after every sign-in, so not an offence: the client
		// renews and carries on.
		api_fail(401, 'token_expired', lang('The access token has expired. Renew it with the refresh token.'));

	}

	// An OAuth connection is a row like any other device's, under the
	// operator's OAuth application rather than a team devices one
	// (includes/oauth/server.php).
	$oauth = (isset($row['oauth_client_id']) && ((int)$row['oauth_client_id'] > 0));

	$app = api_row("SELECT id, name, api_key, owner_user_id, scopes, ip_allowlist,
			status, expires_at, rate_limit_per_min, kind, last_used_timestamp
		FROM api_apps
		WHERE id = '" . (int)$row['app_id'] . "' AND kind = '" . ($oauth ? 'oauth' : 'device') . "'
		LIMIT 1");

	api_device_app_check($app);

	// Known from here on, so a refusal below still logs under the application.
	api_current_app($app);

	$client = null;

	if ($oauth) {

		$client = api_device_oauth_check($row);

	}

	// A token of a disabled account answers like one that was never issued.
	if (pg_user_id_is_disabled((int)$row['user_id'])) {

		api_fail(401, 'unauthorized', lang('The access token is not valid. Renew it, or sign in again.'));

	}

	$owner = api_load_owner((int)$row['user_id']);

	if ($owner === null) {

		api_fail(403, 'owner_unavailable', lang('The account that signed in on this device is no longer available.'));

	}

	if (!api_device_account_has_rights($owner)) {

		api_fail(403, 'forbidden', lang('This account has no rights that can be used from a device.'));

	}

	// Last use, at most once a minute: the row is read on every call, and
	// writing it on every call as well would double the cost of a busy phone
	// for a figure nobody reads to the second.
	if ((time() - (int)$row['last_used_timestamp']) >= 60) {

		api_exec("UPDATE api_devices SET
				last_used_timestamp = UNIX_TIMESTAMP(),
				last_used_ip = '" . escape(mb_substr(api_client_ip(), 0, 45)) . "'
			WHERE id = '" . (int)$row['id'] . "'");

		// The client's own last use moves with its connections, not only
		// when it is issued a token: the operator's list of clients would
		// otherwise call a client in use right now idle since its last
		// refresh.
		if ($oauth) {

			api_exec("UPDATE oauth_clients SET last_used_timestamp = UNIX_TIMESTAMP()
				WHERE id = '" . (int)$row['oauth_client_id'] . "'");

		}

	}

	// A connection holds what the person agreed to on the consent screen and
	// nothing it was not offered, narrowed to what its last refresh asked for
	// (access_scopes, absent before the upgrade adds it); a device holds the
	// device ceiling.
	if ($oauth) {

		$scopes = pg_oauth_connection_scopes($app, $owner, $row);

	} else {

		$scopes = api_device_scopes($app, $owner);

	}

	// The name every activity line and audit row uses for the caller. The
	// person comes first because that is who did it; the device says from
	// where.
	$app['name'] = mb_substr($owner['username'] . ' (' . (($row['name'] !== '') ? $row['name'] : $app['name']) . ')', 0, 100);

	$app['owner']         = $owner;
	$app['owner_user_id'] = $owner['id'];
	$app['scopes']        = $scopes;
	$app['device']        = $row;

	if ($client !== null) {

		$app['oauth_client'] = $client;

	}

	api_current_app($app);

	api_current_scopes($scopes);

	return $app;

}

// The checks an OAuth connection adds to a device's: its client must still be
// switched on, and the token must have been issued for this resource. A token
// issued for another resource of the site (RFC 8707) is refused here rather
// than honoured, so a token handed to one service cannot be replayed at
// another. Returns the client row.
function api_device_oauth_check($row) {

	$client = pg_oauth_ready()
		? db_item("SELECT id, client_id, name, status FROM oauth_clients
			WHERE id = '" . (int)$row['oauth_client_id'] . "' LIMIT 1")
		: null;

	if (!is_array($client) || ($client['status'] !== 'active')) {

		api_fail(401, 'unauthorized', lang('The access token is not valid. Renew it, or sign in again.'));

	}

	$resource = (string)$row['resource'];

	// The entry point that is answering says which resource it is; the
	// external API is the one that exists today.
	$here = defined('PG_OAUTH_RESOURCE') ? PG_OAUTH_RESOURCE : 'integration';

	if (($resource !== '') && (pg_oauth_resource_key($resource) !== $here)) {

		api_fail(401, 'unauthorized', lang('The access token was not issued for this address.'));

	}

	return $client;

}

// The calls one device made this minute, against its application's ceiling.
// The same single upsert as the application bucket: see ratelimit.php.
function api_device_rate_hits($device_id) {

	$window = time() - (time() % 60);

	api_exec("INSERT INTO api_device_rate (device_id, window_start, hits)
		VALUES ('" . (int)$device_id . "', '" . $window . "', 1)
		ON DUPLICATE KEY UPDATE hits = hits + 1");

	return array(
		'window' => $window,
		'hits'   => (int)api_value("SELECT hits FROM api_device_rate
			WHERE device_id = '" . (int)$device_id . "' AND window_start = '" . $window . "'")
	);

}

// The device a call was made from, or null when it was made with an
// application key.
//
// The panel loads this file alone (pg_api_panel_require('devices') for the
// account menu's "Pair a device"), without includes/api/auth.php. No API call
// is running there, so there is no device: null, which keeps the callers'
// function_exists('api_current_device') guards right.
function api_current_device() {

	if (!function_exists('api_current_app')) {
		return null;
	}

	$app = api_current_app();

	return (is_array($app) && isset($app['device']) && is_array($app['device'])) ? $app['device'] : null;

}

// One device as the API shows it.
function api_device_present($row, $current_id = 0) {

	return array(
		'id'             => (int)$row['id'],
		'name'           => (string)$row['name'],
		'platform'       => (string)$row['platform'],
		'app_version'    => (string)$row['app_version'],
		'current'        => ((int)$row['id'] === (int)$current_id),
		'application'    => array(
			'id'   => (int)$row['app_id'],
			'name' => isset($row['app_name']) ? (string)$row['app_name'] : ''
		),
		'created_at'     => api_time($row['created_timestamp']),
		'last_used_at'   => api_time($row['last_used_timestamp']),
		'last_used_ip'   => (string)$row['last_used_ip'],
		'signed_in_until' => api_time($row['refresh_expires'])
	);

}

function api_device_schema() {

	return array(
		'id'              => 'integer',
		'name'            => 'string',
		'platform'        => 'string',
		'app_version'     => 'string',
		'current'         => 'boolean',
		'application'     => array('id' => 'integer', 'name' => 'string'),
		'created_at'      => 'datetime',
		'last_used_at'    => 'datetime?',
		'last_used_ip'    => 'string',
		'signed_in_until' => 'datetime?'
	);

}

/* ---------------------------------------------------------------------------
   Ending sessions. These run from panel screens as well as from the API, so
   they use the shared helpers and ask for the table first.
   --------------------------------------------------------------------------- */

// Ends one device: its row, its rate counters and the push registration it
// made, so a phone that was signed out stops being woken as well.
function api_device_revoke($device_id) {

	$device_id = (int)$device_id;

	if (($device_id < 1) || !api_devices_ready()) {

		return;

	}

	db("DELETE FROM api_devices WHERE id = '" . $device_id . "'");

	db("DELETE FROM api_device_rate WHERE device_id = '" . $device_id . "'");

	api_device_forget_push('api:' . $device_id);

}

// Every device a person holds - called wherever the panel ends all of their
// sessions: a password change or reset, "sign out everywhere", a deleted or
// blocked account. $keep_id is one that stays, 0 for none: the device whose
// own request ends the others.
function api_devices_revoke_user($user_id, $keep_id = 0) {

	$user_id = (int)$user_id;

	// A code shown but not yet scanned would still open a new session.
	api_pairings_forget_user($user_id);

	// Likewise an OAuth code issued but not yet exchanged for its tokens.
	require_once(dirname(dirname(__FILE__)) . '/oauth/server.php');

	pg_oauth_codes_forget_user($user_id);

	if (($user_id < 1) || !api_devices_ready()) {

		return;

	}

	foreach (db_values("SELECT id FROM api_devices WHERE user_id = '" . $user_id . "'") as $device_id) {

		if ((int)$device_id === (int)$keep_id) {

			continue;

		}

		api_device_revoke((int)$device_id);

	}

}

// Every device signed in through one application - when it is deleted.
function api_devices_revoke_app($app_id) {

	$app_id = (int)$app_id;

	api_pairings_forget_app($app_id);

	if (($app_id < 1) || !api_devices_ready()) {

		return;

	}

	foreach (db_values("SELECT id FROM api_devices WHERE app_id = '" . $app_id . "'") as $device_id) {

		api_device_revoke((int)$device_id);

	}

}

function api_device_forget_push($selector) {

	if (!defined('PG_FUNCTIONS_DIR')) {

		return;

	}

	require_once(PG_FUNCTIONS_DIR . '/includes/push.php');

	if (!pg_push_schema_available() || !pg_push_has_selector()) {

		return;

	}

	// A native push row is an endpoint at the push broker: the broker is told
	// to forget it before the row goes.
	if (pg_push_has_provider()) {

		$endpoints = db_values("SELECT endpoint FROM push_subscriptions
			WHERE auth_selector = '" . escape($selector) . "' AND provider <> ''");

		if ($endpoints) {

			require_once(PG_FUNCTIONS_DIR . '/includes/fn/push_broker.php');

			pg_push_broker_forget_endpoints($endpoints);

		}

	}

	db("DELETE FROM push_subscriptions WHERE auth_selector = '" . escape($selector) . "'");

}
