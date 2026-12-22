<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the encryption key re-seal (includes/fn/reseal.php) and the key
 * parameters of the sealing helpers: each kind opens with the old key and is
 * sealed with the new one; a value that does not open with the old key is
 * skipped and keeps its stored text.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');

// encrypt_string_with_iv() and decode_ssl_keys() take an explicit key; a
// wrong key or a missing one opens to '' (pg_ssl_keys_open() to null).
function test_reseal_ssl_keys_explicit_key_round_trip()
{
	list($cipher, $iv) = encrypt_string_with_iv('s3cret', 'key-a');

	pg_assert_same('s3cret', decode_ssl_keys($cipher, $iv, 'key-a'));
	pg_assert_same('s3cret', pg_ssl_keys_open($cipher, $iv, 'key-a'));
	pg_assert_same(null, pg_ssl_keys_open($cipher, $iv, ''));
	pg_assert_same(null, pg_ssl_keys_open($cipher, 'short', 'key-a'));
	pg_assert_same('', decode_ssl_keys($cipher, $iv, ''));

	list($empty_cipher, $empty_iv) = encrypt_string_with_iv('', 'key-a');

	pg_assert_same('', pg_ssl_keys_open($empty_cipher, $empty_iv, 'key-a'));
}

// pg_connect_seal() and pg_connect_unseal() take an explicit key.
function test_reseal_connect_explicit_key_round_trip()
{
	$sealed = pg_connect_seal(array('token' => 'abc', 'n' => 1), 'key-a');

	pg_assert_true($sealed !== '');
	pg_assert_same(array('token' => 'abc', 'n' => 1), pg_connect_unseal($sealed, 'key-a'));
	pg_assert_same(array(), pg_connect_unseal($sealed, 'key-b'));
	pg_assert_same('', pg_connect_seal(array('token' => 'abc'), ''));
	pg_assert_false(pg_connect_can_seal(''));
	pg_assert_true(pg_connect_can_seal('key-a'));
}

// An "<ciphertext>:<iv>" value is opened with the old key and sealed with the
// new one in the same shape.
function test_reseal_iv_round_trip()
{
	$entry = array('area' => 't', 'kind' => 'iv');
	list($cipher, $iv) = encrypt_string_with_iv('token-1', 'old-key');

	$result = pg_reseal_value($entry, $cipher . ':' . $iv, '', 'old-key', 'new-key');
	$parts = explode(':', $result['value'], 2);

	pg_assert_same('done', $result['status']);
	pg_assert_same('token-1', decode_ssl_keys($parts[0], $parts[1], 'new-key'));
	pg_assert_false(pg_ssl_keys_open($parts[0], $parts[1], 'old-key') === 'token-1');
}

// An older value whose IV is kept in its own column is sealed again whole in
// the authenticated form, and the IV column is left empty.
function test_reseal_iv_own_column_round_trip()
{
	$entry = array('area' => 't', 'kind' => 'iv', 'iv_column' => 'secret_iv');
	$iv = random_bytes(16);
	$cipher = base64_encode(openssl_encrypt('client-secret', 'aes-256-cbc', hash('sha256', 'old-key', true), OPENSSL_RAW_DATA, $iv));

	$result = pg_reseal_value($entry, $cipher, base64_encode($iv), 'old-key', 'new-key');

	pg_assert_same('done', $result['status']);
	pg_assert_same(0, strpos($result['value'], 'pgenc2:'));
	pg_assert_same('', $result['iv']);
	pg_assert_same('client-secret', decode_ssl_keys($result['value'], $result['iv'], 'new-key'));
	pg_assert_same('skipped', pg_reseal_value($entry, $result['value'], '', 'old-key', 'new-key')['status'], 'a second run leaves it');
}

// A JSON entry treats a value that does not decode as not sealed with the old
// key: the garbage a wrong CBC key can give is never taken for a value.
function test_reseal_iv_json_checked()
{
	$entry = array('area' => 't', 'kind' => 'iv', 'json' => true);
	list($cipher, $iv) = encrypt_string_with_iv('not json', 'old-key');

	pg_assert_same('skipped', pg_reseal_value($entry, $cipher . ':' . $iv, '', 'old-key', 'new-key')['status']);

	list($cipher, $iv) = encrypt_string_with_iv('{"user":"u"}', 'old-key');
	$result = pg_reseal_value($entry, $cipher . ':' . $iv, '', 'old-key', 'new-key');
	$parts = explode(':', $result['value'], 2);

	pg_assert_same('done', $result['status']);
	pg_assert_same('{"user":"u"}', decode_ssl_keys($parts[0], $parts[1], 'new-key'));
}

function test_reseal_connect_round_trip()
{
	$entry = array('area' => 't', 'kind' => 'connect');
	$result = pg_reseal_value($entry, pg_connect_seal(array('access_token' => 'x'), 'old-key'), '', 'old-key', 'new-key');

	pg_assert_same('done', $result['status']);
	pg_assert_same(array('access_token' => 'x'), pg_connect_unseal($result['value'], 'new-key'));
}

function test_reseal_gateway_round_trip()
{
	$entry = array('area' => 'gateway', 'kind' => 'gateway', 'width' => 100);
	$result = pg_reseal_value($entry, pg_gateway_secret_seal('Tk-1', 'old-key'), '', 'old-key', 'new-key');

	pg_assert_same('done', $result['status']);
	pg_assert_same('Tk-1', pg_gateway_secret_open($result['value'], 'new-key'));

	// A plain value from before sealing is sealed for the first time.
	$plain = pg_reseal_value($entry, 'Tk-2', '', 'old-key', 'new-key');

	pg_assert_same('done', $plain['status']);
	pg_assert_same('Tk-2', pg_gateway_secret_open($plain['value'], 'new-key'));
}

function test_reseal_card_round_trip()
{
	$entry = array('area' => 'cards', 'kind' => 'card');
	$result = pg_reseal_value($entry, encrypt_credit_card_number('4111111111111111', 'old-key'), '', 'old-key', 'new-key');

	pg_assert_same('done', $result['status']);
	pg_assert_same('4111111111111111', decrypt_credit_card_number($result['value'], 'new-key'));

	// A plain number from before encryption is sealed for the first time.
	$plain = pg_reseal_value($entry, '4111111111111111', '', 'old-key', 'new-key');

	pg_assert_same('done', $plain['status']);
	pg_assert_same('4111111111111111', decrypt_credit_card_number($plain['value'], 'new-key'));
}

// A value sealed with another key is skipped and keeps its stored text,
// whatever its kind; an empty value is skipped too.
function test_reseal_value_that_does_not_open_is_skipped()
{
	list($cipher, $iv) = encrypt_string_with_iv('{"a":1}', 'other-key');

	$cases = array(
		array(array('kind' => 'iv', 'json' => true), $cipher . ':' . $iv, ''),
		array(array('kind' => 'iv', 'iv_column' => 'iv', 'json' => true), $cipher, $iv),
		array(array('kind' => 'iv'), 'no-colon-here', ''),
		array(array('kind' => 'connect'), pg_connect_seal(array('a' => 1), 'other-key'), ''),
		array(array('kind' => 'gateway', 'width' => 100), pg_gateway_secret_seal('Tk-1', 'other-key'), ''),
		array(array('kind' => 'card'), encrypt_credit_card_number('4111111111111111', 'other-key'), ''),
		array(array('kind' => 'iv'), '', ''),
	);

	foreach ($cases as $case) {
		$result = pg_reseal_value($case[0] + array('area' => 't'), $case[1], $case[2], 'old-key', 'new-key');

		pg_assert_same('skipped', $result['status']);
		pg_assert_same($case[1], $result['value']);
		pg_assert_same($case[2], $result['iv']);
	}
}

// The registry starts with the card numbers and the gateway secrets; every
// entry names what pg_reseal_run() needs.
function test_reseal_registry_shape()
{
	$registry = pg_reseal_registry();

	pg_assert_same('orders', $registry[0]['table']);
	pg_assert_same('card', $registry[0]['kind']);

	$gateway = array();

	foreach ($registry as $entry) {
		foreach (array('area', 'table', 'column', 'key', 'kind', 'where') as $field) {
			pg_assert_true(array_key_exists($field, $entry), $field);
		}

		pg_assert_true(in_array($entry['kind'], array('card', 'gateway', 'iv', 'connect'), true));

		if ($entry['kind'] === 'gateway') {
			$gateway[$entry['column']] = $entry['width'];
		}
	}

	pg_assert_same(pg_gateway_secret_fields(), $gateway);
	$areas = array_keys(pg_reseal_empty_counts($registry));

	pg_assert_same(array('cards', 'gateway'), array_slice($areas, 0, 2));

	// Every area the card warns about before a reset is one the re-seal covers.
	foreach (array_keys(pg_encryption_key_reset_counts(array('connect_accounts' => 1, 'marketplace_accounts' => 1, 'edoc_providers' => 1, 'mfa_keys' => 1, 'config' => array('parasut_credentials_enc' => 'x', 'backup_remote_settings' => 'x', 'oauth_google_client_secret' => 'x', 'product_feeds' => '{"formats":{"g":{"token_secret":"x"}}}')))) as $area) {
		pg_assert_true(in_array($area, $areas, true), $area);
	}
}

// The registry entry of a table and column, or null.
function reseal_test_entry($table, $column)
{
	foreach (pg_reseal_registry() as $entry) {
		if (($entry['table'] === $table) && ($entry['column'] === $column)) {
			return $entry;
		}
	}

	return null;
}

// Every module that seals with the site's key has its entry, and every table
// and column an entry names is one a migration step creates.
function test_reseal_registry_module_entries()
{
	$expected = array(
		'connect_apps.secret', 'connect_accounts.secret', 'marketplace_accounts.credentials',
		'erp_edoc_providers.credentials_enc', 'config.parasut_credentials_enc', 'config.backup_remote_settings',
		'config.product_feeds', 'config.oauth_google_client_secret', 'user_mfa.totp_secret', 'user_mfa.pending_secret',
		'subscriptions.card_ref', 'config.translation_google_key', 'ws_mcp_servers.secret', 'ws_calendar_feeds.token_secret',
		'ws_mail_boxes.settings', 'config.ws_claude_token', 'config_text.value', 'ws_agents.key_sealed',
		'ws_agents.door_secret_sealed',
	);

	pg_assert_true(is_array(reseal_test_config_text_entry('event_tickets_key')), 'config_text.event_tickets_key');
	$found = array();

	foreach (pg_reseal_registry() as $entry) {
		$found[] = $entry['table'] . '.' . $entry['column'];
	}

	foreach ($expected as $name) {
		pg_assert_true(in_array($name, $found, true), $name);
	}

	$migrations = '';

	foreach (glob(PG_FUNCTIONS_DIR . '/includes/migrations/*.php') as $file) {
		$migrations .= pg_test_read_source($file);
	}

	foreach (pg_reseal_registry() as $entry) {
		if ($entry['table'] === 'orders') {
			continue;
		}

		$columns = array($entry['column']);

		if (!empty($entry['iv_column'])) {
			$columns[] = $entry['iv_column'];
		}

		foreach ($columns as $column) {
			$created = (bool) preg_match('/(install_create_table\(\'' . preg_quote($entry['table'], '/') . '\'[^;]*\n\s*' . preg_quote($column, '/') . '\s|install_add_column\(\'' . preg_quote($entry['table'], '/') . '\', \'' . preg_quote($column, '/') . '\')/s', $migrations);
			$config = ($entry['table'] === 'config') || ($entry['table'] === 'config_text');

			pg_assert_true($created || $config, $entry['table'] . '.' . $column);
		}
	}
}

// Product feed tokens sit inside the JSON: the one sealed with the old key is
// re-sealed, one under another key is skipped, an empty one is not counted;
// the column keeps its unescaped slashes.
function test_reseal_product_feed_tokens()
{
	$entry = reseal_test_entry('config', 'product_feeds');
	list($c1, $i1) = encrypt_string_with_iv('tok-google', 'old-key');
	// AES-CBC has no MAC: about one IV in 256 lets a value sealed with another
	// key open with the old one as garbage (a valid padding byte), and a
	// token is not checked after opening. Draw until it does not open, so the
	// skipped count does not depend on the random IV.
	do {
		list($c2, $i2) = encrypt_string_with_iv('tok-meta', 'other-key');
	} while (pg_ssl_keys_open($c2, $i2, 'old-key') !== null);
	$stored = json_encode(array('formats' => array(
		'google' => array('token_hash' => 'h1', 'token_secret' => $c1 . ':' . $i1, 'url' => 'a/b'),
		'meta'   => array('token_hash' => 'h2', 'token_secret' => $c2 . ':' . $i2),
		'csv'    => array('token_hash' => '', 'token_secret' => ''),
	)), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

	$result = pg_reseal_value($entry, $stored, '', 'old-key', 'new-key');
	$data = json_decode($result['value'], true);
	$google = explode(':', $data['formats']['google']['token_secret'], 2);

	pg_assert_same('done', $result['status']);
	pg_assert_same(array('done' => 1, 'skipped' => 1, 'failed' => 0), $result['counts']);
	pg_assert_same('tok-google', decode_ssl_keys($google[0], $google[1], 'new-key'));
	pg_assert_same($c2 . ':' . $i2, $data['formats']['meta']['token_secret']);
	pg_assert_same('h1', $data['formats']['google']['token_hash']);
	pg_assert_contains('"a/b"', $result['value']);
}

// A JSON column with nothing that opens is skipped and keeps its text; one
// that is not JSON too.
function test_reseal_json_fields_nothing_opens()
{
	$entry = reseal_test_entry('ws_mail_boxes', 'settings');
	$stored = json_encode(array('host' => 'imap.example.com', 'secret' => pg_connect_seal(array('password' => 'p'), 'other-key')));

	foreach (array($stored, 'not json') as $value) {
		$result = pg_reseal_value($entry, $value, '', 'old-key', 'new-key');

		pg_assert_same('skipped', $result['status']);
		pg_assert_same($value, $result['value']);
	}
}

// The mailbox password and the ActivityPub private key are pg_connect_seal()
// values inside JSON.
function test_reseal_connect_fields()
{
	$mailbox = json_encode(array('host' => 'imap.example.com', 'secret' => pg_connect_seal(array('password' => 'p'), 'old-key')));
	$result = pg_reseal_value(reseal_test_entry('ws_mail_boxes', 'settings'), $mailbox, '', 'old-key', 'new-key');
	$data = json_decode($result['value'], true);

	pg_assert_same('done', $result['status']);
	pg_assert_same('imap.example.com', $data['host']);
	pg_assert_same(array('password' => 'p'), pg_connect_unseal($data['secret'], 'new-key'));

	$ap_entry = null;

	foreach (pg_reseal_registry() as $entry) {
		if (($entry['table'] === 'config_text') && (strpos($entry['where'], "'ap_keys'") !== false)) {
			$ap_entry = $entry;
		}
	}

	pg_assert_true(is_array($ap_entry), 'ap_keys entry');

	$keys = json_encode(array('public' => 'PUBLIC', 'private' => pg_connect_seal(array('pem' => 'PRIVATE'), 'old-key')));
	$result = pg_reseal_value($ap_entry, $keys, '', 'old-key', 'new-key');
	$data = json_decode($result['value'], true);

	pg_assert_same('PUBLIC', $data['public']);
	pg_assert_same(array('pem' => 'PRIVATE'), pg_connect_unseal($data['private'], 'new-key'));
}

// A re-sealed card reference keeps the shape the subscriptions module asks
// for, and its WHERE picks only that shape.
function test_reseal_subscription_card_ref()
{
	$entry = reseal_test_entry('subscriptions', 'card_ref');
	list($cipher, $iv) = encrypt_string_with_iv('cus_123/card_456', 'old-key');

	$result = pg_reseal_value($entry, $cipher . ':' . $iv, '', 'old-key', 'new-key');

	pg_assert_same('done', $result['status']);
	pg_assert_true(pg_subscription_card_ref_is_sealed($result['value']));
	pg_assert_contains("LIKE '%:%=='", $entry['where']);
	pg_assert_same('skipped', pg_reseal_value($entry, 'cus_plain_token', '', 'old-key', 'new-key')['status']);
}

// Whether a value matches the card_ref entry's WHERE: each "card_ref LIKE
// '<pattern>'" in it, joined by OR, with % as any run of characters.
function reseal_test_card_ref_where_matches($where, $value)
{
	preg_match_all("/card_ref LIKE '([^']*)'/", $where, $patterns);

	foreach ($patterns[1] as $pattern) {
		$regex = '/^' . str_replace('%', '.*', preg_quote($pattern, '/')) . '$/s';

		if (preg_match($regex, $value) === 1) {
			return true;
		}
	}

	return false;
}

// Reset Encryption Key picks every sealed card reference: an authenticated
// "pgenc2:" value ends in '==', '=' or no padding by its length, and each is
// read, as is an older "<ciphertext>:<iv>" one.
function test_reseal_subscription_card_ref_where_picks_every_sealed_form()
{
	$entry = reseal_test_entry('subscriptions', 'card_ref');

	foreach (array('cus_12345/card_1', 'cus_12345/card_12', 'cus_12345/card_123') as $token) {
		$sealed = reseal_test_card_ref_sealed($token);
		pg_assert_true(pg_subscription_card_ref_is_sealed($sealed), $token);
		pg_assert_true(reseal_test_card_ref_where_matches($entry['where'], $sealed), 'picked: ' . $sealed);
	}

	pg_assert_true(reseal_test_card_ref_where_matches($entry['where'], base64_encode(str_repeat('c', 32)) . ':' . base64_encode(str_repeat('i', 16))));
	pg_assert_false(reseal_test_card_ref_where_matches($entry['where'], 'cus_plain_token'));
}

// A card reference sealed as pg_subscription_card_ref_seal() writes it.
function reseal_test_card_ref_sealed($token)
{
	$sealed = encrypt_string_with_iv($token, 'old-key');

	return $sealed[0] . ':' . $sealed[1];
}

// A two-step key (base32 text) and the Google client secret, whose IV has its
// own column.
function test_reseal_mfa_and_google_entries()
{
	$mfa = reseal_test_entry('user_mfa', 'totp_secret');
	list($cipher, $iv) = encrypt_string_with_iv('JBSWY3DPEHPK3PXP', 'old-key');
	$result = pg_reseal_value($mfa, $cipher . ':' . $iv, '', 'old-key', 'new-key');
	$parts = explode(':', $result['value'], 2);

	pg_assert_same('user_id', $mfa['key']);
	pg_assert_same('JBSWY3DPEHPK3PXP', decode_ssl_keys($parts[0], $parts[1], 'new-key'));

	$google = reseal_test_entry('config', 'oauth_google_client_secret');
	list($cipher, $iv) = encrypt_string_with_iv('GOCSPX-abc', 'old-key');
	$result = pg_reseal_value($google, $cipher, $iv, 'old-key', 'new-key');

	pg_assert_same('oauth_google_secret_iv', $google['iv_column']);
	pg_assert_same('GOCSPX-abc', decode_ssl_keys($result['value'], $result['iv'], 'new-key'));
}

// The key reset runs last in the Accounts and sign-in save, after every write
// that seals a value with the constant (the old key in that request).
function test_reseal_runs_after_the_sealing_writes()
{
	$save = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/settings/security.save.php');
	$reset = strpos($save, 'pg_reseal_run(');

	pg_assert_true($reset !== false);

	foreach (array('pg_captcha_settings_save(', 'generate_encryption_key()') as $call) {
		pg_assert_true(strpos($save, $call) !== false, $call);
	}

	pg_assert_true(strpos($save, 'pg_captcha_settings_save(') < strpos($save, 'generate_encryption_key()'), 'the CAPTCHA switch runs before the key changes');

	// Sign in with Apple's application is sealed on its page of Connections,
	// never in the save that changes the key.
	pg_assert_false(strpos($save, 'pg_connect_app_save(') !== false, 'no application sealed here');

	// The Google client secret is sealed on Google's page of Connections,
	// never in the save that changes the key.
	pg_assert_false(strpos($save, 'encrypt_string_with_iv(') !== false, 'no Google secret sealed here');
}

function reseal_test_config_text_entry($name)
{
	foreach (pg_reseal_registry() as $entry) {
		if (($entry['table'] === 'config_text') && (strpos($entry['where'], "name = '" . $name . "'") !== false)) {
			return $entry;
		}
	}

	return null;
}

// The event tickets' own key is sealed again under the new site key and
// still opens as the same key.
function test_reseal_event_tickets_key()
{
	$entry = reseal_test_config_text_entry('event_tickets_key');

	pg_assert_true(is_array($entry), 'event_tickets_key entry');

	if (!is_array($entry)) {
		return;
	}

	$key = str_repeat('c4', 32);
	$result = pg_reseal_value($entry, pg_event_tickets_key_seal($key, 'old-key'), '', 'old-key', 'new-key');

	pg_assert_same('done', $result['status']);
	pg_assert_same($key, pg_event_tickets_key_open($result['value'], 'new-key'));
	pg_assert_same('', pg_event_tickets_key_open($result['value'], 'old-key'));
}

// The supplier feed's download secret, a GitHub channel link's webhook
// secret, the map tiles key and a prototype link's address are sealed with
// the site's key too: each is in the registry, under an area with a label,
// and opens with the new key after a reset.
function test_reseal_registry_covers_feeds_links_and_tiles()
{
	$labels = pg_encryption_key_reset_labels();

	$feed = reseal_test_entry('supplier_feeds', 'secret');
	pg_assert_true(is_array($feed), 'supplier_feeds.secret');

	if (is_array($feed)) {
		list($cipher, $iv) = encrypt_string_with_iv(json_encode(array('key' => 'k-1', 'key_param' => 'apikey')), 'old-key');
		$result = pg_reseal_value($feed, $cipher . ':' . $iv, '', 'old-key', 'new-key');
		$parts = explode(':', $result['value'], 2);

		pg_assert_same('done', $result['status']);
		pg_assert_same(array('key' => 'k-1', 'key_param' => 'apikey'), json_decode(decode_ssl_keys($parts[0], $parts[1], 'new-key'), true));
		pg_assert_true(isset($labels[$feed['area']]), $feed['area']);
	}

	$link = reseal_test_entry('ws_channel_links', 'secret');
	pg_assert_true(is_array($link), 'ws_channel_links.secret');

	if (is_array($link)) {
		$result = pg_reseal_value($link, pg_connect_seal(array('secret' => 'hook-1'), 'old-key'), '', 'old-key', 'new-key');

		pg_assert_same('done', $result['status']);
		pg_assert_same(array('secret' => 'hook-1'), pg_connect_unseal($result['value'], 'new-key'));
		pg_assert_same('id', $link['key']);
	}

	$proto = reseal_test_entry('prototype_links', 'token_secret');
	pg_assert_true(is_array($proto), 'prototype_links.token_secret');

	if (is_array($proto)) {
		list($cipher, $iv) = encrypt_string_with_iv('tok-1', 'old-key');
		$result = pg_reseal_value($proto, $cipher . ':' . $iv, '', 'old-key', 'new-key');
		$parts = explode(':', $result['value'], 2);

		pg_assert_same('tok-1', decode_ssl_keys($parts[0], $parts[1], 'new-key'));
		pg_assert_true(isset($labels[$proto['area']]), $proto['area']);
	}

	$tiles = reseal_test_config_text_entry('place_map_tiles');
	pg_assert_true(is_array($tiles), 'config_text.place_map_tiles');

	if (is_array($tiles)) {
		$stored = json_encode(array('url' => 'https://tiles.example.com/{z}/{x}/{y}.png', 'key' => pg_connect_seal(array('key' => 'map-1'), 'old-key')), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
		$result = pg_reseal_value($tiles, $stored, '', 'old-key', 'new-key');
		$data = json_decode($result['value'], true);

		pg_assert_same('done', $result['status']);
		pg_assert_same(array('key' => 'map-1'), pg_connect_unseal($data['key'], 'new-key'));
		pg_assert_contains('https://tiles.example.com/{z}', $result['value']);
		pg_assert_true(isset($labels[$tiles['area']]), $tiles['area']);
	}
}

// An old key longer than 32 characters (set by hand) never sealed a card
// number: the card is skipped instead of stopping the whole re-seal with the
// card cipher's "key is too large" error, which left every later area under a
// key that was already gone. The other kinds still carry over.
function test_reseal_long_old_key_does_not_stop_the_run()
{
	$long = str_repeat('k', 40);
	$card = encrypt_credit_card_number('4111111111111111', 'other-key');

	pg_assert_same('skipped', pg_reseal_value(array('area' => 'cards', 'kind' => 'card'), $card, '', $long, 'new-key')['status']);
	$plain = pg_reseal_value(array('area' => 'cards', 'kind' => 'card'), '4111111111111111', '', $long, 'new-key');
	pg_assert_same('4111111111111111', decrypt_credit_card_number($plain['value'], 'new-key'));

	list($cipher, $iv) = encrypt_string_with_iv('token-1', $long);
	$result = pg_reseal_value(array('area' => 't', 'kind' => 'iv'), $cipher . ':' . $iv, '', $long, 'new-key');
	$parts = explode(':', $result['value'], 2);

	pg_assert_same('token-1', decode_ssl_keys($parts[0], $parts[1], 'new-key'));
}

// A row changed between the run's read and its write: the UPDATE matches no
// row. The value now in the column may have been sealed with the old key by
// a request that started before the new key was written (a token refresh),
// so it is read again and sealed again, never counted done unwritten.
function test_reseal_row_changed_after_read_is_sealed_again()
{
	$entry = array('area' => 't', 'table' => 't', 'column' => 'secret', 'key' => 'id', 'kind' => 'iv', 'where' => "secret <> ''");
	list($cipher, $iv) = encrypt_string_with_iv('token-1', 'old-key');
	list($cipher2, $iv2) = encrypt_string_with_iv('token-2', 'old-key');
	$writes = array();

	$write = function ($entry, $row, $result) use (&$writes) {
		$writes[] = array($row['reseal_value'], $result['value']);

		return (count($writes) === 1) ? 0 : 1;
	};
	$reread = function ($entry, $row) use ($cipher2, $iv2) {
		return array('reseal_key' => $row['reseal_key'], 'reseal_value' => $cipher2 . ':' . $iv2);
	};

	$counts = pg_reseal_row($entry, array('reseal_key' => '7', 'reseal_value' => $cipher . ':' . $iv), 'old-key', 'new-key', $write, $reread);

	pg_assert_same(array('done' => 1), $counts);
	pg_assert_same(2, count($writes));
	pg_assert_same($cipher2 . ':' . $iv2, $writes[1][0], 'the second write is guarded by the value read again');
	$parts = explode(':', $writes[1][1], 2);
	pg_assert_same('token-2', decode_ssl_keys($parts[0], $parts[1], 'new-key'));
}

// A row the other request sealed with the new key already is left alone;
// a row deleted meanwhile counts as nothing; a write that fails, or a row
// that keeps changing, counts as failed.
function test_reseal_row_write_outcomes()
{
	$entry = array('area' => 't', 'table' => 't', 'column' => 'secret', 'key' => 'id', 'kind' => 'iv', 'where' => "secret <> ''");
	list($cipher, $iv) = encrypt_string_with_iv('token-1', 'old-key');
	list($cipher_new, $iv_new) = encrypt_string_with_iv('token-3', 'new-key');
	$row = array('reseal_key' => '7', 'reseal_value' => $cipher . ':' . $iv);

	$zero = function () {
		return 0;
	};
	$sealed_new = function ($entry, $row) use ($cipher_new, $iv_new) {
		return array('reseal_key' => $row['reseal_key'], 'reseal_value' => $cipher_new . ':' . $iv_new);
	};
	$gone = function () {
		return null;
	};
	$same = function ($entry, $row) {
		return $row;
	};
	$failed = function () {
		return false;
	};
	$unused = function () {
		throw new Exception('not read again');
	};

	pg_assert_same(array('skipped' => 1), pg_reseal_row($entry, $row, 'old-key', 'new-key', $zero, $sealed_new));
	pg_assert_same(array(), pg_reseal_row($entry, $row, 'old-key', 'new-key', $zero, $gone));
	pg_assert_same(array('failed' => 1), pg_reseal_row($entry, $row, 'old-key', 'new-key', $zero, $same));
	pg_assert_same(array('failed' => 1), pg_reseal_row($entry, $row, 'old-key', 'new-key', $failed, $unused));
	pg_assert_same(array('skipped' => 1), pg_reseal_row($entry, array('reseal_key' => '7', 'reseal_value' => $cipher_new . ':' . $iv_new), 'old-key', 'new-key', $failed, $unused));
}

// The new key is on disk before the run starts: a run cut by the time limit
// or a closed tab would leave every value it had not reached under a key
// that is gone. The run lifts both before its first read, and a failed read
// is not the fatal db_items() one.
function test_reseal_run_keeps_running_to_the_end()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/reseal.php');
	$run = substr($source, (int) strpos($source, 'function pg_reseal_run('));

	pg_assert_true(function_exists('pg_reseal_keep_running'));
	$keep = strpos($run, 'pg_reseal_keep_running();');
	pg_assert_true(($keep !== false) && ($keep < strpos($run, 'foreach ($registry')), 'kept running before the first read');
	pg_assert_false(strpos($run, 'db_items(') !== false, 'a failed read does not end the request');
}

// A read of an entry that fails leaves its values under the old key, which
// is gone. It was only logged: the notice said the reset went through and
// named nothing to enter again. It now counts as a failure of its area.
function test_reseal_run_counts_a_failed_read()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/reseal.php');
	$run = substr($source, (int) strpos($source, 'function pg_reseal_run('));
	$run = substr($run, 0, (int) strpos($run, "\n}\n"));
	$log = strpos($run, "could not read");

	pg_assert_true($log !== false, 'the failed read is logged');
	pg_assert_true(strpos(substr($run, (int) $log), "\$counts[\$area]['failed']++") !== false, 'and counted as failed');
}

// The save's notice names each area by its label: an area without one was
// shown by its code name ("event_tickets: 1"), untranslated.
function test_reseal_every_area_has_a_label()
{
	$labels = pg_encryption_key_reset_labels();

	foreach (pg_encryption_key_reset_carried_areas(pg_reseal_registry()) as $area) {
		pg_assert_true(isset($labels[$area]), $area);
	}
}

// AES-CBC has no MAC: a value already sealed with the new key opens with the
// old key to garbage about once in 256 tries, and that garbage is now and
// then valid UTF-8 without control characters. Fixed IVs keep the outcome
// the same on every run.
function test_reseal_new_key_value_opening_with_old_key_is_skipped()
{
	$entry = array('area' => 't', 'table' => 't', 'column' => 'secret', 'key' => 'id', 'kind' => 'iv', 'where' => "secret <> ''");
	$own_entry = $entry + array('iv_column' => 'secret_iv');

	// 'token-1280' sealed with the new key; the old key opens it to 15 bytes
	// of text with non-ASCII characters ("}BG.xI(\xCF\x99 VMD\xCD\xB6").
	$cipher = '1CgrnMlYZmKoVQQDiEFbMA==';
	$iv = '3uxy2efil9Lu+7Mzp2Qtcg==';
	pg_assert_true(pg_reseal_is_text((string) pg_ssl_keys_open($cipher, $iv, 'old-key')), 'the old key opens it to text');
	pg_assert_same('token-1280', pg_ssl_keys_open($cipher, $iv, 'new-key'));

	$result = pg_reseal_value($entry, $cipher . ':' . $iv, '', 'old-key', 'new-key');
	pg_assert_same('skipped', $result['status']);
	pg_assert_same($cipher . ':' . $iv, $result['value']);
	pg_assert_same('skipped', pg_reseal_value($own_entry, $cipher, $iv, 'old-key', 'new-key')['status']);

	// The other way: 'token-9463' sealed with the old key opens with the new
	// key to non-ASCII text; it is sealed again, to the same plain.
	$cipher = 'P2eW6vftI0lHIfOz49Dnpg==';
	$iv = 'I/+mlkpaJVDvpZ1/1pGdWw==';
	pg_assert_true(pg_reseal_is_text((string) pg_ssl_keys_open($cipher, $iv, 'new-key')), 'the new key opens it to text');

	$result = pg_reseal_value($entry, $cipher . ':' . $iv, '', 'old-key', 'new-key');
	pg_assert_same('done', $result['status']);
	$parts = explode(':', $result['value'], 2);
	pg_assert_same('token-9463', pg_ssl_keys_open($parts[0], $parts[1], 'new-key'));

	// Values sealed with the new key under fixed IVs: every one that opens
	// with the old key is skipped.
	$key = substr(hash('sha256', 'new-key', true), 0, 32);
	$found = 0;

	for ($i = 0; $i < 6000; $i++) {
		$fixed_iv = substr(hash('sha256', 'iv-' . $i, true), 0, 16);
		$cipher = base64_encode(openssl_encrypt('token-' . $i, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $fixed_iv));
		$iv = base64_encode($fixed_iv);

		if (pg_ssl_keys_open($cipher, $iv, 'old-key') === null) {
			continue;
		}

		$found++;
		pg_assert_same('skipped', pg_reseal_value($entry, $cipher . ':' . $iv, '', 'old-key', 'new-key')['status']);
		pg_assert_same('skipped', pg_reseal_value($own_entry, $cipher, $iv, 'old-key', 'new-key')['status']);
	}

	pg_assert_true($found > 0, 'new-key values that open with the old key were found');

	// A binary value under the old key is still sealed again: only a value
	// that opens to text with the new key is taken as sealed with it.
	$fixed_iv = substr(hash('sha256', 'binary-iv', true), 0, 16);
	$cipher = base64_encode(openssl_encrypt(hash('sha256', 'binary', true), 'aes-256-cbc', substr(hash('sha256', 'old-key', true), 0, 32), OPENSSL_RAW_DATA, $fixed_iv));
	pg_assert_same('done', pg_reseal_value($entry, $cipher . ':' . base64_encode($fixed_iv), '', 'old-key', 'new-key')['status']);
}

function test_reseal_is_ascii_text()
{
	pg_assert_true(pg_reseal_is_ascii_text('JBSWY3DPEHPK3PXP'));
	pg_assert_true(pg_reseal_is_ascii_text("{\"a\":1}\n\t"));
	pg_assert_true(pg_reseal_is_ascii_text(''));
	pg_assert_false(pg_reseal_is_ascii_text('Şirket'));
	pg_assert_false(pg_reseal_is_ascii_text("abc\x7fdef"));
}

function test_reseal_is_text()
{
	pg_assert_true(pg_reseal_is_text('JBSWY3DPEHPK3PXP'));
	pg_assert_true(pg_reseal_is_text("{\"a\":\"Şirket\"}\n\t"));
	pg_assert_true(pg_reseal_is_text(''));
	pg_assert_false(pg_reseal_is_text("abc\x00def"));
	pg_assert_false(pg_reseal_is_text("abc\x1bdef"));
	pg_assert_false(pg_reseal_is_text("abc\xC3\x28"));
}

// An ERP document signature's seal is an HMAC of the record with the key.
// It was not carried over: after a reset every signed quote showed as
// unsigned. A record sealed with the old key now checks with the new one; a
// tampered record stays as it is and still does not check.
function reseal_test_erp_signature_record($key)
{
	require_once(PG_FUNCTIONS_DIR . '/includes/erp/signatures.php');

	$record = array(
		'id' => 5,
		'doc_type' => 'quote',
		'doc_id' => 7,
		'file_id' => 41,
		'image_hash' => str_repeat('a', 64),
		'document_hash' => str_repeat('b', 64),
		'signer_name' => 'Ayşe Yılmaz',
		'signed_at' => 1760000000,
		'ip_address' => '203.0.113.9',
		'user_agent' => 'Tablet',
		'user_id' => 1,
	);
	$record['seal'] = erp_signature_seal($record, $key);

	return $record;
}

function test_reseal_erp_signature_carried_over()
{
	$record = reseal_test_erp_signature_record('old-key');
	$result = pg_reseal_erp_signature($record, 'old-key', 'new-key');

	pg_assert_same('done', $result['status']);
	$record['seal'] = $result['seal'];
	pg_assert_true(hash_equals(erp_signature_seal($record, 'new-key'), $record['seal']), 'checks with the new key');
	pg_assert_false(hash_equals(erp_signature_seal($record, 'old-key'), $record['seal']), 'no longer with the old one');
}

function test_reseal_erp_signature_tampered_left_as_it_is()
{
	$record = reseal_test_erp_signature_record('old-key');
	$record['signer_name'] = 'Someone else';
	$result = pg_reseal_erp_signature($record, 'old-key', 'new-key');

	pg_assert_same('skipped', $result['status']);
	pg_assert_same($record['seal'], $result['seal']);
	pg_assert_false(hash_equals(erp_signature_seal($record, 'new-key'), $result['seal']), 'still does not check');

	// Already under the new key, empty, or the same key: nothing to do.
	pg_assert_same('skipped', pg_reseal_erp_signature(reseal_test_erp_signature_record('new-key'), 'old-key', 'new-key')['status']);
	pg_assert_same('skipped', pg_reseal_erp_signature(array('seal' => '') + reseal_test_erp_signature_record('old-key'), 'old-key', 'new-key')['status']);
	pg_assert_same('skipped', pg_reseal_erp_signature(reseal_test_erp_signature_record('old-key'), 'old-key', 'old-key')['status']);
}

// Each record is written only where seal still holds the value read; a
// write that changes no row reads the record again.
function test_reseal_erp_signature_records_counts()
{
	$good = reseal_test_erp_signature_record('old-key');
	$tampered = $good;
	$tampered['id'] = 6;
	$tampered['user_agent'] = 'Changed';
	$writes = array();
	$write = function ($record, $seal) use (&$writes) {
		$writes[(int) $record['id']] = $seal;

		return 1;
	};
	$unused = function () {
		throw new Exception('not read again');
	};

	pg_assert_same(array('done' => 1, 'skipped' => 1, 'failed' => 0), pg_reseal_erp_signature_records(array($good, $tampered), 'old-key', 'new-key', $write, $unused));
	pg_assert_same(array(5), array_keys($writes), 'only the intact record is written');
	pg_assert_same(erp_signature_seal($good, 'new-key'), $writes[5]);

	$zero = function () {
		return 0;
	};
	$failed = function () {
		return false;
	};
	$same = function ($record) {
		return $record;
	};
	$gone = function () {
		return null;
	};

	pg_assert_same(array('done' => 0, 'skipped' => 0, 'failed' => 1), pg_reseal_erp_signature_records(array($good), 'old-key', 'new-key', $failed, $unused));
	pg_assert_same(array('done' => 0, 'skipped' => 0, 'failed' => 1), pg_reseal_erp_signature_records(array($good), 'old-key', 'new-key', $zero, $same));
	pg_assert_same(array('done' => 0, 'skipped' => 0, 'failed' => 0), pg_reseal_erp_signature_records(array($good), 'old-key', 'new-key', $zero, $gone));
}

// The counts go under their own area, named in the save's notice and warning.
function test_reseal_run_counts_erp_signatures()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/reseal.php');
	$run = substr($source, (int) strpos($source, 'function pg_reseal_run('));
	$run = substr($run, 0, (int) strpos($run, "\n}\n"));

	pg_assert_true(strpos($run, "\$counts['erp_signatures'] = pg_reseal_erp_signatures(") !== false);
	pg_assert_true(isset(pg_encryption_key_reset_labels()['erp_signatures']), 'the area has a label');
}
