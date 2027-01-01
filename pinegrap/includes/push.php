<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// Web push: the site's identity, and the browsers that have asked to hear from
// it.
//
// A subscription belongs to a browser rather than to a person - the same
// operator on a laptop and on a phone is two rows - and the browser's endpoint
// at its push service is what identifies it. Nothing here sends anything yet;
// this is the half that lets a browser say "notify me" and be remembered.
//
// Loaded on demand from api.php, which has already run init.php.
if (!defined('PG_FUNCTIONS_DIR')) {
	exit;
}

// Web push needs an elliptic-curve key pair on prime256v1, which is the only
// curve the specification allows. A shared host can remove any of these
// functions with disable_functions, and on PHP 8 a removed function is an
// undefined one, so each is asked for rather than assumed.
function pg_push_available()
{
	static $available = null;

	if ($available === null) {
		$available = (function_exists('openssl_pkey_new')
			&& function_exists('openssl_pkey_get_details')
			&& function_exists('openssl_get_curve_names')
			&& in_array('prime256v1', openssl_get_curve_names()));
	}

	return $available;
}

// The push_subscriptions table arrives with the upgrade, and files land before
// the schema does. Probed once per request against information_schema, because
// '_' is a wildcard in LIKE.
function pg_push_schema_available()
{
	static $available = null;

	if ($available === null) {
		$count = db_value("SELECT COUNT(*) FROM information_schema.TABLES
			WHERE TABLE_SCHEMA = DATABASE()
			AND TABLE_NAME = 'push_subscriptions'");
		$available = ((int) $count > 0);
	}

	return $available;
}

// The column that ties a subscription to a browser arrives with the upgrade,
// and files land before the schema does.
function pg_push_has_selector()
{
	static $available = null;

	if ($available === null) {
		$count = db_value("SELECT COUNT(*) FROM information_schema.COLUMNS
			WHERE TABLE_SCHEMA = DATABASE()
			AND TABLE_NAME = 'push_subscriptions'
			AND COLUMN_NAME = 'auth_selector'");
		$available = ((int) $count > 0);
	}

	return $available;
}

// The column that records why a device last refused a delivery arrives with the
// upgrade, and files land before the schema does.
function pg_push_has_last_error()
{
	static $available = null;

	if ($available === null) {
		$count = db_value("SELECT COUNT(*) FROM information_schema.COLUMNS
			WHERE TABLE_SCHEMA = DATABASE()
			AND TABLE_NAME = 'push_subscriptions'
			AND COLUMN_NAME = 'last_error'");
		$available = ((int) $count > 0);
	}

	return $available;
}

// The column that tells a native push row from a browser's (step 11.0.215)
// arrives with the upgrade, and files land before the schema does.
function pg_push_has_provider()
{
	static $available = null;

	if ($available === null) {
		$count = db_value("SELECT COUNT(*) FROM information_schema.COLUMNS
			WHERE TABLE_SCHEMA = DATABASE()
			AND TABLE_NAME = 'push_subscriptions'
			AND COLUMN_NAME = 'provider'");
		$available = ((int) $count > 0);
	}

	return $available;
}

function pg_push_base64url_encode($value)
{
	return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
}

function pg_push_base64url_decode($value)
{
	$value = strtr($value, '-_', '+/');
	$padding = strlen($value) % 4;

	if ($padding > 0) {
		$value .= str_repeat('=', 4 - $padding);
	}

	return base64_decode($value);
}

// The public half of the site's VAPID pair, in the form the browser wants:
// the uncompressed curve point, base64url, no padding. Generated the first time
// it is asked for and then kept, because handing out a new public key silently
// invalidates every subscription already given away.
function pg_push_vapid_public_key()
{
	if ((!pg_push_available()) || (!pg_push_schema_available())) {
		return '';
	}

	$row = db_item("SELECT push_vapid_public, push_vapid_private FROM config LIMIT 1");

	if (!$row) {
		return '';
	}

	if ((trim((string) $row['push_vapid_public']) != '') && (trim((string) $row['push_vapid_private']) != '')) {
		return $row['push_vapid_public'];
	}

	return pg_push_create_vapid_keys();
}

// Makes the pair once. Two requests arriving together would each write a pair
// and the second would win, so the write only fills a row that is still empty -
// whichever pair lands first is the one every browser is then told about.
function pg_push_create_vapid_keys()
{
	// On a server without an OpenSSL configuration file the key is made with
	// the one shipped beside this file (pg_openssl_key_new()).
	$made = pg_openssl_key_new(array(
		'curve_name'       => 'prime256v1',
		'private_key_type' => OPENSSL_KEYTYPE_EC
	));

	if (!$made) {
		return '';
	}

	$key = $made['key'];
	$details = @openssl_pkey_get_details($key);

	if ((!$details) || (!isset($details['ec']['x'])) || (!isset($details['ec']['y'])) || (!isset($details['ec']['d']))) {
		return '';
	}

	// The point the browser is given is 0x04 followed by X and Y, each padded to
	// the curve's 32 bytes. OpenSSL returns them without leading zeroes, so a
	// coordinate that happens to start with one would otherwise be a byte short
	// and the subscription would be rejected as malformed.
	$public = "\x04"
		. str_pad($details['ec']['x'], 32, "\0", STR_PAD_LEFT)
		. str_pad($details['ec']['y'], 32, "\0", STR_PAD_LEFT);

	$public = pg_push_base64url_encode($public);

	// PEM is the convenient form for signing later, but exporting one needs an
	// OpenSSL configuration file and shared hosts do not always have a usable
	// one. The raw private scalar always exists, so it is what gets stored when
	// the export is refused; both forms are recognised when the key is read
	// back, and the 'raw:' marker is what tells them apart.
	$private = '';

	if ((!function_exists('openssl_pkey_export')) || (!@openssl_pkey_export($key, $private, null, $made['arguments'])) || (trim((string) $private) == '')) {
		$private = 'raw:' . pg_push_base64url_encode(str_pad($details['ec']['d'], 32, "\0", STR_PAD_LEFT));
	}

	db("UPDATE config
		SET push_vapid_public = '" . escape($public) . "',
			push_vapid_private = '" . escape($private) . "'
		WHERE push_vapid_public = '' OR push_vapid_private = '' OR push_vapid_private IS NULL");

	return (string) db_value("SELECT push_vapid_public FROM config LIMIT 1");
}

// Remembers one browser. The endpoint is the natural key but runs past what an
// index can carry, so the unique key is over its digest; re-subscribing the same
// browser therefore updates the row it already has instead of adding a second.
//
// The row is re-pointed at whoever is signed in now: a browser shared by two
// people must stop delivering the previous account's notifications the moment
// the second one subscribes.
function pg_push_subscription_save($user_id, $endpoint, $p256dh, $auth, $user_agent)
{
	if (!pg_push_schema_available()) {
		return false;
	}

	$user_id  = (int) $user_id;
	$endpoint = trim((string) $endpoint);

	// Only an https address from the browser's own push service is stored. This
	// is not the send-time check - that one belongs to the sender, which resolves
	// the name and pins it - but a subscription that could never be delivered has
	// no business being written down.
	if (($user_id < 1) || (strlen($endpoint) > 500) || (stripos($endpoint, 'https://') !== 0)) {
		return false;
	}

	if (filter_var($endpoint, FILTER_VALIDATE_URL) === false) {
		return false;
	}

	$now = time();

	// Which browser this is, in the software's own terms: the selector half of
	// the remember-me cookie, or the row a session without one is bound to.
	// Stored so that signing out here - or an operator ending this session from
	// the list - can take the subscription with it.
	$selector = pg_account_current_selector(pg_sign_in_cookie_selector());

	$selector_column = (pg_push_has_selector()) ? ', auth_selector' : '';
	$selector_value = (pg_push_has_selector()) ? ", '" . escape($selector) . "'" : '';

	db("INSERT INTO push_subscriptions
			(user_id, endpoint, endpoint_hash, p256dh, auth, user_agent, created_timestamp, last_seen_timestamp" . $selector_column . ")
		VALUES (
			'" . $user_id . "',
			'" . escape($endpoint) . "',
			'" . escape(hash('sha256', $endpoint)) . "',
			'" . escape(substr((string) $p256dh, 0, 255)) . "',
			'" . escape(substr((string) $auth, 0, 64)) . "',
			'" . escape(substr((string) $user_agent, 0, 255)) . "',
			'" . $now . "',
			'" . $now . "'" . $selector_value . ")
		ON DUPLICATE KEY UPDATE
			user_id = VALUES(user_id),
			p256dh = VALUES(p256dh),
			auth = VALUES(auth),
			user_agent = VALUES(user_agent),
			last_seen_timestamp = VALUES(last_seen_timestamp),
			fail_count = 0"
		. ((pg_push_has_selector()) ? ", auth_selector = VALUES(auth_selector)" : "") . "");

	return true;
}

// Forgetting a browser. Keyed on the endpoint rather than on the person,
// because the browser is what unsubscribed - and a browser whose subscription
// the push service has already retired reports the same endpoint back.
function pg_push_subscription_delete($endpoint)
{
	if (!pg_push_schema_available()) {
		return;
	}

	$endpoint = trim((string) $endpoint);

	if ($endpoint == '') {
		return;
	}

	db("DELETE FROM push_subscriptions
		WHERE endpoint_hash = '" . escape(hash('sha256', $endpoint)) . "'");
}

// Does the site send this person's news to this endpoint? A browser two people
// sign in to is one endpoint, held by whoever turned the notifications on last.
// The person is always named: a caller is answered about its own device only.
function pg_push_subscription_exists($endpoint, $user_id)
{
	if (!pg_push_schema_available()) {
		return false;
	}

	$endpoint = trim((string) $endpoint);

	if ($endpoint == '') {
		return false;
	}

	return ((int) db_value(pg_push_subscription_exists_sql($endpoint, $user_id)) > 0);
}

// The count pg_push_subscription_exists() reads; $user_id 0 holds nothing. Pure.
function pg_push_subscription_exists_sql($endpoint, $user_id)
{
	return "SELECT COUNT(*) FROM push_subscriptions
		WHERE endpoint_hash = '" . hash('sha256', (string) $endpoint) . "'
		AND user_id = '" . (int) $user_id . "'";
}

function pg_push_subscriptions_for_user($user_id)
{
	if (!pg_push_schema_available()) {
		return array();
	}

	return db_items("SELECT id, endpoint, p256dh, auth, user_agent, last_seen_timestamp, last_ok_timestamp, "
		. ((pg_push_has_provider()) ? "provider" : "'' AS provider") . ", "
		. ((pg_push_has_last_error()) ? "last_error" : "'' AS last_error") . ", "
		. ((pg_push_has_selector()) ? "auth_selector" : "'' AS auth_selector") . "
		FROM push_subscriptions
		WHERE user_id = '" . (int) $user_id . "'");
}

// The team device or OAuth connection a row was registered from: its
// auth_selector is 'api:<device id>' (api_push_subscribe(),
// api_push_device_register()). 0 for a browser's row. Pure.
function pg_push_api_device_id($selector)
{
	if (!is_string($selector) || !preg_match('/\Aapi:([1-9][0-9]{0,18})\z/', $selector, $match)) {
		return 0;
	}

	return (int) $match[1];
}

// May a row registered from a device still be woken? Only while that device
// could still call the site: its api_devices row is there, its refresh token
// has not run out, and the application it signed in through is active and not
// past its expiry. With the Team devices switch off the rows are kept, so the
// phones are woken again once it is back on. $device is
// pg_push_api_device()'s row, or null. Pure.
function pg_push_api_device_wakeable($device, $now)
{
	if (!is_array($device) || empty($device)) {
		return false;
	}

	if ((int) ($device['refresh_expires'] ?? 0) <= (int) $now) {
		return false;
	}

	if ((string) ($device['app_status'] ?? '') !== 'active') {
		return false;
	}

	$app_expires = (int) ($device['app_expires_at'] ?? 0);

	return ($app_expires === 0) || ($app_expires > (int) $now);
}

// The device row pg_push_api_device_wakeable() reads, or null when the device
// is gone.
function pg_push_api_device($device_id)
{
	$row = db_item("SELECT api_devices.refresh_expires,
			api_apps.status AS app_status, api_apps.expires_at AS app_expires_at
		FROM api_devices
		LEFT JOIN api_apps ON api_apps.id = api_devices.app_id
		WHERE api_devices.id = '" . (int) $device_id . "'");

	return (is_array($row) && !empty($row)) ? $row : null;
}

// ---------------------------------------------------------------------------
// Sending
// ---------------------------------------------------------------------------

// The push is sent with no body at all.
//
// A push service will carry an encrypted payload, but then the text of every
// notification passes through Google's or Apple's servers. An empty push is
// only a signal to wake up; the worker then asks this site what to show, over
// the operator's own session. Nothing about the notification leaves the site,
// and the encryption layer - a second key agreement per message - is not
// needed at all.
//
// The cost is that a device whose panel session has expired gets the generic
// wording instead of the detail. That is the right way round: the detail is
// what needed protecting.
function pg_push_private_key()
{
	$private = trim((string) db_value("SELECT push_vapid_private FROM config LIMIT 1"));

	if ($private == '') {
		return false;
	}

	if (strpos($private, 'raw:') === 0) {
		return pg_push_key_from_scalar(pg_push_base64url_decode(substr($private, 4)));
	}

	return @openssl_pkey_get_private($private);
}

// Rebuilds a usable key from the bare private scalar, for the servers where the
// PEM export was refused when the pair was made. The structure is the SEC1
// private key OpenSSL would have written itself: version 1, the 32 byte scalar,
// then the curve it belongs to.
function pg_push_key_from_scalar($scalar)
{
	if (strlen($scalar) != 32) {
		return false;
	}

	$sequence = "\x02\x01\x01"
		. "\x04\x20" . $scalar
		. "\xa0\x0a" . "\x06\x08\x2a\x86\x48\xce\x3d\x03\x01\x07";

	$der = "\x30" . chr(strlen($sequence)) . $sequence;

	$pem = "-----BEGIN EC PRIVATE KEY-----\n"
		. chunk_split(base64_encode($der), 64, "\n")
		. "-----END EC PRIVATE KEY-----\n";

	return @openssl_pkey_get_private($pem);
}

// OpenSSL signs into ASN.1: a sequence of two integers. JWS wants the two
// numbers laid out flat, 32 bytes each. The integers are stored signed, so one
// that begins above 0x7f carries a leading zero byte that has to come off, and
// one shorter than 32 bytes has to be padded back up.
function pg_push_der_to_signature($der)
{
	$length = strlen($der);

	if (($length < 8) || (ord($der[0]) != 0x30)) {
		return '';
	}

	$offset = 1;
	$header = ord($der[$offset]);
	$offset++;

	if ($header & 0x80) {
		$offset += ($header & 0x7f);
	}

	$parts = array();

	for ($part = 0; $part < 2; $part++) {

		if (($offset + 2 > $length) || (ord($der[$offset]) != 0x02)) {
			return '';
		}

		$offset++;
		$size = ord($der[$offset]);
		$offset++;

		if ($offset + $size > $length) {
			return '';
		}

		$value = ltrim(substr($der, $offset, $size), "\x00");
		$offset += $size;

		if (strlen($value) > 32) {
			return '';
		}

		$parts[] = str_pad($value, 32, "\0", STR_PAD_LEFT);
	}

	return $parts[0] . $parts[1];
}

// The token that proves the push came from this site. Signed per push service
// rather than per subscription: the audience is the service's origin, so one
// token covers every browser that uses the same service.
function pg_push_vapid_token($endpoint)
{
	static $tokens = array();

	$parts = parse_url($endpoint);

	if ((!$parts) || (!isset($parts['scheme'])) || (!isset($parts['host']))) {
		return '';
	}

	$audience = $parts['scheme'] . '://' . $parts['host']
		. (isset($parts['port']) ? ':' . $parts['port'] : '');

	if (isset($tokens[$audience])) {
		return $tokens[$audience];
	}

	$key = pg_push_private_key();

	if (!$key) {
		return '';
	}

	$header = pg_push_base64url_encode(json_encode(array('typ' => 'JWT', 'alg' => 'ES256')));

	// Who to complain to. The specification accepts an https address or a
	// mailto, and Apple's service has been the fussy one: a contact address is
	// what it expects, so the site's own e-mail is preferred and the site
	// address is only the fallback for an installation that has none.
	$subject = URL_SCHEME . HOSTNAME_SETTING;

	if ((defined('EMAIL_ADDRESS')) && (filter_var(EMAIL_ADDRESS, FILTER_VALIDATE_EMAIL) !== false)) {
		$subject = 'mailto:' . EMAIL_ADDRESS;
	}

	// Twelve hours: a push service refuses a token that claims more than a day,
	// and a short life limits what a copied token is worth.
	$claims = pg_push_base64url_encode(json_encode(array(
		'aud' => $audience,
		'exp' => time() + (12 * 60 * 60),
		'sub' => $subject
	), JSON_UNESCAPED_SLASHES));

	$signature = '';

	if (!@openssl_sign($header . '.' . $claims, $signature, $key, OPENSSL_ALGO_SHA256)) {
		return '';
	}

	$signature = pg_push_der_to_signature($signature);

	if ($signature == '') {
		return '';
	}

	$tokens[$audience] = $header . '.' . $claims . '.' . pg_push_base64url_encode($signature);

	return $tokens[$audience];
}

// The body of one push. A browser's push is empty: it wakes the service
// worker, which asks the site what to show. A native push row (provider 'fcm'
// or 'apns', the push broker's endpoint) carries the version and the person's
// unread count for the app's badge, and still no text, title or name. Pure.
function pg_push_body($subscription, $badge)
{
	if ((string) ($subscription['provider'] ?? '') === '') {
		return '';
	}

	return json_encode(array('v' => 1, 'badge' => max(0, (int) $badge)));
}

// What a push service's status means: ok, gone (404 and 410: the device is
// gone for good), busy (429: asked to wait) or failed. Pure.
function pg_push_outcome($status)
{
	$status = (int) $status;

	if (($status >= 200) && ($status < 300)) {
		return 'ok';
	}

	if (($status === 404) || ($status === 410)) {
		return 'gone';
	}

	return ($status === 429) ? 'busy' : 'failed';
}

// How many seconds a Retry-After value asks for: delta seconds or an HTTP
// date, kept between a second and a day; a minute when it says neither. Pure.
function pg_push_retry_after($value, $now)
{
	$value = trim((string) $value);

	if (ctype_digit($value)) {
		return max(1, min(86400, (int) $value));
	}

	$when = ($value !== '') ? strtotime($value) : false;

	if (($when !== false) && preg_match('/[A-Za-z]{3}, \d{2} [A-Za-z]{3} \d{4} \d{2}:\d{2}:\d{2} GMT\z/', $value)) {
		return max(1, min(86400, $when - (int) $now));
	}

	return 60;
}

// A row held back by a 429 says until when in last_error, which the sessions
// screen shows as it is; pg_push_held_until() reads it back. Pure.
function pg_push_hold_text($until)
{
	return 'HTTP 429, retry after ' . gmdate('Y-m-d H:i:s', (int) $until) . ' UTC';
}

// Until when a row is held back, from its last_error; 0 when it is not. Pure.
function pg_push_held_until($last_error)
{
	if (!preg_match('/\AHTTP 429, retry after (\d{4})-(\d{2})-(\d{2}) (\d{2}):(\d{2}):(\d{2}) UTC\z/', (string) $last_error, $match)) {
		return 0;
	}

	return (int) gmmktime((int) $match[4], (int) $match[5], (int) $match[6], (int) $match[2], (int) $match[3], (int) $match[1]);
}

// How soon the push service is to deliver a wake-up (RFC 8030 Urgency): high
// when one of the lines it wakes the device for is a Workspace call, normal
// for everything else. Android delivers a normal push to a dozing phone at
// its next maintenance window, minutes later, while a call rings for 45
// seconds; high is the level the RFC names for an incoming call. Pure.
//
// @param string[] $ws_kinds the kinds of the Workspace inbox lines due
// @return string high | normal
function pg_push_urgency($ws_kinds)
{
	return in_array('call', array_map('strval', (array) $ws_kinds), true) ? 'high' : 'normal';
}

// The kinds of the Workspace inbox lines a wake-up is sent for, from the
// queue rows about to go (source ws, reference_id the inbox line).
function pg_push_queue_ws_kinds($rows)
{
	$ids = array();

	foreach ((array) $rows as $row) {
		if ((string) ($row['source'] ?? '') === 'ws') {
			$ids[] = (int) $row['reference_id'];
		}
	}

	if (!$ids) {
		return array();
	}

	return array_map('strval', (array) db_values("SELECT DISTINCT kind FROM ws_inbox WHERE id IN (" . implode(',', array_unique($ids)) . ")"));
}

// One delivery. The address is a URL the browser gave us, so it goes out
// through the outbound client that resolves the name once and calls the address
// it resolved - the same protection the webhook sender uses. $badge is the
// person's unread count, sent only to a native push row (pg_push_body());
// $urgency pg_push_urgency().
function pg_push_send_to_subscription($subscription, $badge = 0, $urgency = 'normal')
{
	include_once(dirname(__FILE__) . '/api/outbound/http.php');

	$id = (int) $subscription['id'];
	$now = time();

	// A 429 asked this device's service to be left alone until then.
	$held = pg_push_held_until($subscription['last_error'] ?? '');

	if ($held > $now) {
		return array('ok' => false, 'status' => 429, 'error' => (string) $subscription['last_error'], 'retry_after' => $held - $now);
	}

	$token = pg_push_vapid_token($subscription['endpoint']);

	if ($token == '') {
		return array('ok' => false, 'status' => 0, 'error' => 'The VAPID token could not be signed.', 'retry_after' => 0);
	}

	$body = pg_push_body($subscription, $badge);

	$headers = array(
		'Authorization: vapid t=' . $token . ', k=' . pg_push_vapid_public_key(),
		'TTL: 3600',
		'Urgency: ' . (($urgency === 'high') ? 'high' : 'normal'),
		'Content-Length: ' . strlen($body)
	);

	if ($body !== '') {
		$headers[] = 'Content-Type: application/json';
	}

	$result = api_http_request('POST', $subscription['endpoint'], array(
		'body'             => $body,
		'headers'          => $headers,
		'timeout'          => 10,
		'agent'            => 'webhook',
		'response_headers' => true
	));

	// A database restarted while the push service answered would leave the
	// queue row in place, and the device would be woken again.
	if (function_exists('pg_db_guard_wait_back')) {
		pg_db_guard_wait_back((PHP_SAPI === 'cli') ? 120 : 20);
	}

	$result['retry_after'] = 0;

	$outcome = pg_push_outcome($result['status']);

	// Gone is the push service saying this device is gone for good - the
	// application was uninstalled, or the subscription was replaced. Keeping
	// the row would mean failing on it forever.
	if ($outcome === 'gone') {

		pg_push_subscription_delete($subscription['endpoint']);

	} elseif ($result['ok']) {

		db("UPDATE push_subscriptions
			SET last_ok_timestamp = '" . $now . "', fail_count = 0" . ((pg_push_has_last_error()) ? ", last_error = ''" : "") . "
			WHERE id = '" . $id . "'");

	} else {

		$reason = ($result['error'] != '') ? $result['error'] : ('HTTP ' . (int) $result['status']);

		if ($outcome === 'busy') {
			$result['retry_after'] = pg_push_retry_after($result['headers']['retry-after'] ?? '', $now);
			$reason = pg_push_hold_text($now + $result['retry_after']);
		}

		db("UPDATE push_subscriptions
			SET fail_count = fail_count + 1" . ((pg_push_has_last_error()) ? ", last_error = '" . escape(mb_substr($reason, 0, 255, 'UTF-8')) . "'" : "") . "
			WHERE id = '" . $id . "'");
	}

	return $result;
}

// The badge a native push row shows: the person's unread notifications as the
// panel counts them for their own row (pg_notification_visible_to_user()).
function pg_push_badge($user_id)
{
	include_once(dirname(__FILE__) . '/notifications.php');
	include_once(dirname(__FILE__) . '/authentication.php');

	$user_row = pg_load_user_row((int) $user_id);

	if (!$user_row) {
		return 0;
	}

	$count = 0;

	foreach (pg_notification_rows_ahead(pg_notification_unread_rows((int) $user_id), (int) $user_id) as $notification) {
		if (pg_notification_visible_to_user($notification, $user_row)) {
			$count++;
		}
	}

	return $count;
}

// Can this account's browsers still be woken? Only while the account exists
// and is not disabled: a disabled person signs in nowhere, so the banner
// could only open a refused panel. A subscription made in a session without
// "remember me" carries no auth_selector, so disabling the account
// (pg_auth_token_revoke_user()) does not take it away; the queue does, here.
// A row read before user_disabled_at existed is enabled. Pure.
function pg_push_account_wakeable($account)
{
	return is_array($account) && !empty($account) && ((int) ($account['user_disabled_at'] ?? 0) <= 0);
}

// The account row pg_push_account_wakeable() reads, or null when it is gone.
function pg_push_account($user_id)
{
	$disabled = (function_exists('pg_user_has_disabled_at') && pg_user_has_disabled_at())
		? 'user_disabled_at'
		: '0 AS user_disabled_at';

	$row = db_item("SELECT user_id, " . $disabled . " FROM user WHERE user_id = '" . (int) $user_id . "'");

	return (is_array($row) && !empty($row)) ? $row : null;
}

// Whether a device was already woken for every one of these queue rows: each
// was tried before and the device took a push since the row was written, so
// only the devices that did not are left. A row on its first try is for every
// device, and so is a push that names no row. Pure.
function pg_push_device_woken($last_ok, $rows)
{
	if (!$rows) {
		return false;
	}

	foreach ($rows as $row) {
		if (((int) ($row['attempts'] ?? 0) < 1) || ((int) $last_ok < (int) ($row['created_timestamp'] ?? 0))) {
			return false;
		}
	}

	return true;
}

// Did a device stay unreached: one that answered, and neither took the push
// nor is gone for good (pg_push_outcome())? Its news waits for the next try.
// $sent is pg_push_notify_user()'s answer. Pure.
function pg_push_unreached($sent)
{
	foreach ((array) $sent as $result) {
		if (empty($result['ok']) && (pg_push_outcome($result['status'] ?? 0) !== 'gone')) {
			return true;
		}
	}

	return false;
}

// Wakes every browser one person has subscribed. Answers a row per device so a
// caller can say which one refused. $urgency: pg_push_urgency(). $rows: the
// queue rows it is about; a device already woken for all of them is passed
// over (pg_push_device_woken()).
function pg_push_notify_user($user_id, $urgency = 'normal', $rows = array())
{
	$sent = array();
	$badge = null;

	foreach (pg_push_subscriptions_for_user($user_id) as $subscription) {

		// A row a device registered is woken only while that device can still
		// call the site: a phone whose application was switched off or whose
		// session ran out would show a badge it cannot open.
		$device_id = pg_push_api_device_id((string) ($subscription['auth_selector'] ?? ''));

		if (($device_id > 0) && !pg_push_api_device_wakeable(pg_push_api_device($device_id), time())) {
			continue;
		}

		if (pg_push_device_woken($subscription['last_ok_timestamp'] ?? 0, $rows)) {
			continue;
		}

		// Counted once, and only when a native push row is there to show it.
		if (($badge === null) && ((string) ($subscription['provider'] ?? '') !== '')) {
			$badge = pg_push_badge($user_id);
		}

		$result = pg_push_send_to_subscription($subscription, (int) $badge, $urgency);

		$sent[] = array(
			'device'      => substr((string) $subscription['user_agent'], 0, 60),
			'status'      => $result['status'],
			'ok'          => $result['ok'],
			'error'       => $result['error'],
			'retry_after' => (int) ($result['retry_after'] ?? 0)
		);
	}

	return $sent;
}

// ---------------------------------------------------------------------------
// The queue
// ---------------------------------------------------------------------------

// How long, in seconds, a run of the queue holds the rows it is sending.
if (!defined('PG_PUSH_CLAIM')) {
	define('PG_PUSH_CLAIM', 120);
}

// The tries after which a row is given up.
if (!defined('PG_PUSH_TRIES')) {
	define('PG_PUSH_TRIES', 6);
}

function pg_push_queue_available()
{
	static $available = null;

	if ($available === null) {
		$count = db_value("SELECT COUNT(*) FROM information_schema.TABLES
			WHERE TABLE_SCHEMA = DATABASE()
			AND TABLE_NAME = 'push_queue'");
		$available = ((int) $count > 0);
	}

	return $available;
}

// How long a chat message waits before it counts as unanswered.
//
// The wait is the whole mechanism: a minute is long enough that somebody
// reading the message on the screen in front of them is not buzzed as well, and
// short enough that a real absence is noticed while the sender is still
// waiting. A development installation can shorten it in data/config.php to make
// the path testable without sitting through the wait; the product default is
// not affected by that constant being absent, which it is everywhere else.
function pg_push_chat_delay()
{
	if ((defined('PUSH_CHAT_DELAY')) && (((int) PUSH_CHAT_DELAY) > 0)) {
		return (int) PUSH_CHAT_DELAY;
	}

	return 60;
}

// Asks for one person to be woken about one thing.
//
// INSERT ... ON DUPLICATE KEY is what lets the callers be careless: the same
// event queued twice is one row, and the later delay wins - a chat message
// re-sent by a retried request pushes its own wait out rather than arriving
// twice. A row still waiting for a device that could not be reached starts
// over, so the event sent again wakes the devices that had it as well.
function pg_push_enqueue($user_id, $source, $reference_id, $delay = 0)
{
	if (!pg_push_queue_available()) {
		return;
	}

	$user_id = (int) $user_id;

	if ($user_id < 1) {
		return;
	}

	$now = time();
	$due = $now + (int) $delay;

	db("INSERT INTO push_queue (user_id, source, reference_id, send_after, created_timestamp)
		VALUES (
			'" . $user_id . "',
			'" . escape($source) . "',
			'" . (int) $reference_id . "',
			'" . $due . "',
			'" . $now . "')
		ON DUPLICATE KEY UPDATE send_after = VALUES(send_after), created_timestamp = VALUES(created_timestamp), attempts = 0");
}

// Queues everybody who is allowed to see a panel notification.
//
// The visibility test is the one the bell uses, asked once per account against
// that account's own row - so a device is only ever woken about something its
// owner could have opened the panel and read.
//
// $wakes, when given, is asked with the user id of each person who may see the
// row and answers whether their devices are woken for it (a burst of messages).
function pg_push_enqueue_notification($notification, $wakes = null)
{
	if ((!pg_push_queue_available()) || (!pg_push_schema_available())) {
		return;
	}

	include_once(dirname(__FILE__) . '/notifications.php');
	include_once(dirname(__FILE__) . '/authentication.php');

	// Only the accounts that have a device subscribed are worth asking about.
	// On a site where nobody turned notifications on this is a single indexed
	// read and nothing else happens.
	$user_ids = db_values("SELECT DISTINCT user_id FROM push_subscriptions");

	foreach ($user_ids as $user_id) {

		$user_row = pg_load_user_row((int) $user_id);

		if (!$user_row) {
			continue;
		}

		if (pg_notification_visible_to_user($notification, $user_row) && (($wakes === null) || $wakes((int) $user_id))) {
			pg_push_enqueue($user_id, 'notification', $notification['id']);
		}
	}
}

// Seconds after which somebody outside the team who writes again, while what
// they wrote before is still unread, wakes the devices once more: a guest of a
// Workspace room (ws_notify()), a customer on WhatsApp.
if (!defined('PG_NOTICE_AGAIN_AFTER')) {
	define('PG_NOTICE_AGAIN_AFTER', 3600);
}

// What notifications.send_to holds on a row that wakes no device and is not
// drawn by the wake-up of another one: the bell alone shows it.
if (!defined('PG_NOTICE_BELL_ONLY')) {
	define('PG_NOTICE_BELL_ONLY', 'bell-only');
}

// The latest moment a notice may be from for its line to be sent again now.
// The clock is the notice's, not the message's. Pure.
function pg_notice_again_before($now)
{
	return (int) $now - PG_NOTICE_AGAIN_AFTER;
}

// Does a notice of a sender whose every message has a bell row of its own wake
// a person now? $unread holds the times of that sender's earlier rows the
// person has not read. The first of them woke the devices, and so did each one
// that came an hour or more after the last that did; the rest were a burst.
// With nothing unread the notice always wakes. Pure.
function pg_notice_wakes($unread, $now)
{
	$unread = array_map('intval', array_values((array) $unread));
	sort($unread);

	$woke = null;

	foreach ($unread as $at) {
		if (($woke === null) || ($woke <= pg_notice_again_before($at))) {
			$woke = $at;
		}
	}

	return ($woke === null) || ($woke <= pg_notice_again_before($now));
}

// Whether the thing a row was queued for still deserves a banner.
//
// Checked at send time rather than at queue time, because the wait is the whole
// point: somebody who read the message on their screen in the meantime should
// not be told about it again by their phone.
function pg_push_queue_still_relevant($row)
{
	$user_id = (int) $row['user_id'];
	$reference_id = (int) $row['reference_id'];

	if ($row['source'] == 'notification') {

		include_once(dirname(__FILE__) . '/notifications.php');

		$notification = db_item("SELECT " . pg_notification_ladder_columns() . ", readed FROM notifications WHERE id = '" . $reference_id . "'");

		// A row that only carries this banner is read from the start.
		if (!$notification || (pg_notification_is_read($notification, $user_id) && !pg_notification_banner_only($reference_id, $user_id))) {
			return false;
		}

		// Asked again at send time: a row waits here through hours of retries,
		// and somebody whose rights were taken in the meantime (an order
		// right, a form folder, a channel left) is not woken about it.
		include_once(dirname(__FILE__) . '/authentication.php');

		$user_row = pg_load_user_row($user_id);

		return (is_array($user_row) && !empty($user_row) && pg_notification_visible_to_user($notification, $user_row));
	}

	if ($row['source'] == 'chat') {

		// The reference is the message. It is still worth a banner while the
		// person it was sent to has not read past it.
		$message = db_item("SELECT id, conversation_id, sender_user_id FROM chat_messages
			WHERE id = '" . $reference_id . "'");

		if ((!$message) || ((int) $message['sender_user_id'] == $user_id)) {
			return false;
		}

		$conversation = db_item("SELECT initiator_user_id, target_user_id,
				initiator_last_read_id, target_last_read_id
			FROM chat_conversations
			WHERE id = '" . (int) $message['conversation_id'] . "'");

		if (!$conversation) {
			return false;
		}

		$read_id = ((int) $conversation['initiator_user_id'] == $user_id)
			? (int) $conversation['initiator_last_read_id']
			: (int) $conversation['target_last_read_id'];

		return ($read_id < $reference_id);
	}

	if ($row['source'] == 'ws') {

		// The reference is the workspace inbox row: worth a banner while it
		// is unread, its kind gets through the bell's ladder (every kind with
		// the Workspace on; with it off a flow's, mail's or Data's line,
		// pg_notification_off_kinds()) and its channel or task is still the
		// person's to see (ws_push_still_relevant()).
		include_once(dirname(__FILE__) . '/notifications.php');
		require_once(dirname(__FILE__) . '/workspace/bootstrap.php');

		return ws_ready() && ws_push_still_relevant($user_id, $reference_id);
	}

	return false;
}

// Works the queue for as long as it is allowed to.
//
// Everything due for one person collapses into a single wake-up: the push
// carries no text, so two reasons to look are still one look. The rows are
// claimed first and the send follows: the general job, every open Workspace
// screen and the request that queued a row work the same queue, and a push
// service that answers slowly would let each of them wake the device again.
function pg_push_queue_run($budget_seconds = 10)
{
	if ((!pg_push_queue_available()) || (!pg_push_schema_available())) {
		return 0;
	}

	$started = microtime(true);
	$now = time();
	$woken = 0;

	// Banners held for a day off that is not one any more (ws_push_held_look()).
	// Asked only while a Workspace banner waits.
	if ((int) db_value("SELECT COUNT(*) FROM push_queue WHERE source = 'ws' AND send_after > '" . $now . "'") > 0) {
		require_once(dirname(__FILE__) . '/workspace/bootstrap.php');

		if (ws_ready()) {
			ws_push_held_look($now);
		}
	}

	$due = db_items("SELECT user_id, MIN(id) AS first_id, COUNT(*) AS items
		FROM push_queue
		WHERE send_after <= '" . $now . "'
		GROUP BY user_id
		ORDER BY first_id
		LIMIT 20");

	foreach ($due as $person) {

		if ((microtime(true) - $started) > $budget_seconds) {
			break;
		}

		$user_id = (int) $person['user_id'];

		// A disabled or deleted account: its waiting rows and its browsers
		// go, so the device is not woken now or on any later event.
		if (!pg_push_account_wakeable(pg_push_account($user_id))) {
			db("DELETE FROM push_queue WHERE user_id = '" . $user_id . "'");
			db("DELETE FROM push_subscriptions WHERE user_id = '" . $user_id . "'");
			continue;
		}

		$rows = db_items("SELECT id, user_id, source, reference_id, attempts, created_timestamp
			FROM push_queue
			WHERE user_id = '" . $user_id . "' AND send_after <= '" . $now . "'");

		$relevant = array();
		$relevant_rows = array();
		$stale = array();
		$held = array();
		$quiet = null;

		foreach ($rows as $row) {

			// A row whose claims alone have used up the tries (the outcome
			// of the last one was never written) is given up unsent.
			if (((int) $row['attempts'] >= PG_PUSH_TRIES) || !pg_push_queue_still_relevant($row)) {
				$stale[] = (int) $row['id'];
				continue;
			}

			// A Workspace row that came due inside the person's quiet hours
			// (queued just before them, a late run of the queue, a retry)
			// waits for the range's end, as ws_notify() would have held it.
			// The range is asked once per person, and only for such a row.
			if ($row['source'] == 'ws') {

				if ($quiet === null) {
					$quiet = function_exists('ws_quiet_hours_delay') ? (int) ws_quiet_hours_delay($user_id, $now) : 0;
				}

				if (pg_quiet_hours_push_held($row['source'], $quiet)) {
					$held[] = (int) $row['id'];
					continue;
				}
			}

			$relevant[] = (int) $row['id'];
			$relevant_rows[] = $row;
		}

		if ($stale) {
			db("DELETE FROM push_queue WHERE id IN (" . implode(',', $stale) . ")");
		}

		if ($held) {
			db("UPDATE push_queue SET send_after = '" . ($now + (int) $quiet) . "' WHERE id IN (" . implode(',', $held) . ")");
		}

		if (!$relevant) {
			continue;
		}

		// Claimed: a second run that read the same rows moves none of them
		// and leaves the person to this one. A run that dies here leaves the
		// rows to the next one after the claim. The try is counted here,
		// before any device is woken, so PG_PUSH_TRIES holds when the outcome
		// cannot be written.
		$claimed = db("UPDATE push_queue SET send_after = '" . ($now + PG_PUSH_CLAIM) . "', attempts = attempts + 1
			WHERE id IN (" . implode(',', $relevant) . ") AND send_after <= '" . $now . "'");

		if (!$claimed || (mysqli_affected_rows(db::$con) < 1)) {
			continue;
		}

		$sent = pg_push_notify_user($user_id, pg_push_urgency(pg_push_queue_ws_kinds($relevant_rows)), $relevant_rows);
		$delivered = false;
		$error = '';
		$wait = 0;

		foreach ($sent as $result) {

			if ($result['ok']) {
				$delivered = true;
			} elseif ($error == '') {
				$error = (string) $result['error'];
			}

			$wait = max($wait, (int) $result['retry_after']);
		}

		if ($delivered) {
			$woken++;
		}

		// Every device had it, or none is left: the person unsubscribed, or
		// the push service retired the subscriptions they had. A device that
		// could not be reached keeps the rows, also when another one took
		// the push; that one is passed over on the next try.
		if (!pg_push_unreached($sent)) {

			db("DELETE FROM push_queue WHERE id IN (" . implode(',', $relevant) . ")");

		} else {

			// The push service is having a moment. Six tries over about eight
			// and a half hours, then the row is given up: a banner nobody
			// could be shown for that long is not news any more. The waits are
			// 1, 5 and 30 minutes, 2 and 6 hours, by the count the claim
			// raised. A service that answered 429 is not asked again before
			// its Retry-After.
			db("UPDATE push_queue
				SET send_after = '" . $now . "' + GREATEST(" . (int) $wait . ", CASE
						WHEN attempts < 2 THEN 60
						WHEN attempts < 3 THEN 300
						WHEN attempts < 4 THEN 1800
						WHEN attempts < 5 THEN 7200
						ELSE 21600 END),
					last_error = '" . escape(mb_substr($error, 0, 255, 'UTF-8')) . "'
				WHERE id IN (" . implode(',', $relevant) . ")");

			db("DELETE FROM push_queue WHERE attempts >= " . PG_PUSH_TRIES . " AND id IN (" . implode(',', $relevant) . ")");
		}
	}

	return $woken;
}
