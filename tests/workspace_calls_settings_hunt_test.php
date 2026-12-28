<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for faults found in the Calls card of the Workspace settings
 * (includes/workspace/calls_settings.php): the address checks, the typed
 * relay secret and the relay user.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

function test_workspace_calls_settings_hunt_stun_query_is_trimmed()
{
	// A STUN URI has no query part (RFC 7064) and Chromium refuses to build an
	// RTCPeerConnection with one: the part is dropped, the row is kept.
	pg_assert_same('stun:stun.example.com:3478', ws_call_stun_line_trim('stun:stun.example.com:3478?transport=udp'), 'the transport is dropped');
	pg_assert_same('stuns:a.example.org', ws_call_stun_line_trim('stuns:a.example.org?transport=tcp'), 'from stuns: too');
	pg_assert_same('stun:a.example.org', ws_call_stun_line_trim('stun:a.example.org'), 'a row without a query is kept as it is');
	pg_assert_same('turn:relay.example.com?transport=udp', ws_call_stun_line_trim('turn:relay.example.com?transport=udp'), 'a relay row is not touched');

	// The save trims, never refuses.
	$stun = ws_call_ice_lines('stun:stun.example.com:3478?transport=udp stuns:a.example.org?transport=tcp stun:stun.example.com:3478', array('stun', 'stuns'));
	pg_assert_same(array('stun:stun.example.com:3478', 'stuns:a.example.org'), $stun['list'], 'kept trimmed, once');
	pg_assert_same(array(), $stun['bad'], 'nothing refused');

	$stored = ws_calls_settings_parse('') + array('secret_set' => false);
	$saved = ws_calls_settings_from_post($stored, array('ws_calls_stun' => 'stun:own.example.com:3478?transport=udp'), false);
	pg_assert_same(true, $saved['ok'], 'the card saves');
	pg_assert_same(array('stun:own.example.com:3478'), $saved['settings']['stun'], 'the trimmed row is saved and shown');

	$turn = ws_call_ice_lines('turn:relay.example.com:3478?transport=udp', array('turn', 'turns'));
	pg_assert_same(array('turn:relay.example.com:3478?transport=udp'), $turn['list'], 'a relay keeps its transport');

	// A row saved before: the site's own server is used, trimmed, never
	// replaced by the default.
	$settings = array('on' => true, 'stun' => array('stun:old.example.com?transport=udp', 'stun:good.example.com'), 'turn_url' => array('turn:relay.example.com', 'http://x'), 'turn_user' => '');
	$ice = ws_call_ice_servers_from($settings, 'secret', 1000);
	pg_assert_same(array('stun:old.example.com', 'stun:good.example.com'), $ice[0]['urls'], 'a stored STUN row with a transport is used trimmed');
	pg_assert_same(array('turn:relay.example.com'), $ice[1]['urls'], 'a stored line that is no relay address is left out');

	$only_old = array('on' => true, 'stun' => array('stun:old.example.com:3478?transport=udp'), 'turn_url' => array('http://x'), 'turn_user' => '');
	pg_assert_same(array(array('urls' => array('stun:old.example.com:3478'))), ws_call_ice_servers_from($only_old, 'secret', 1000), 'the own server, not the default; no relay');
}

function test_workspace_calls_settings_hunt_the_typed_secret_is_trimmed()
{
	// The stored secret is read back trimmed (ws_calls_turn_secret()), so a
	// secret saved with a space around it gave credentials the relay refused,
	// while the card's test, made from the typed value, said it worked.
	$stored = ws_calls_settings_parse('') + array('secret_set' => false);
	$post = array('ws_calls_turn_url' => 'turn:relay.example.com', 'ws_calls_turn_secret' => " s3cr3t \t");
	pg_assert_same('s3cr3t', ws_calls_settings_from_post($stored, $post, true)['secret'], 'the secret is saved without its spaces');

	$blank = ws_calls_settings_from_post($stored, array('ws_calls_turn_url' => 'turn:relay.example.com', 'ws_calls_turn_secret' => '   '), true);
	pg_assert_same(array(false, 'ws_calls_turn_secret'), array($blank['ok'], $blank['field']), 'a secret of spaces alone is no secret');

	$kept = ws_calls_settings_from_post(array('secret_set' => true) + $stored, array('ws_calls_turn_url' => 'turn:relay.example.com', 'ws_calls_turn_secret' => '  '), true);
	pg_assert_same('keep', $kept['secret'], 'spaces alone keep the stored secret');

	$admin = array('member' => true, 'settings' => true, 'role' => 0);
	$test = ws_calls_test_ice($admin, array('turn_url' => 'turn:relay.example.com', 'turn_secret' => ' s3cr3t '));
	// The user name begins with the moment the credentials end.
	$made = (int) ($test['ice'][1]['username'] ?? '') - WS_CALL_TURN_LIFE;
	pg_assert_true(abs(time() - $made) <= 60, 'made now');
	pg_assert_same(ws_call_turn_credentials('s3cr3t', '', $made)['credential'], $test['ice'][1]['credential'] ?? '', 'the test uses the secret as it is saved');
}

function test_workspace_calls_settings_hunt_one_address_too_many_says_so()
{
	// A sixth valid address was refused as "Not a STUN address: …", which
	// sent the person looking for a typing error in a valid line.
	$stored = ws_calls_settings_parse('') + array('secret_set' => true);
	$six = 'stun:a1.x stun:a2.x stun:a3.x stun:a4.x stun:a5.x stun:a6.x';
	$result = ws_calls_settings_from_post($stored, array('ws_calls_stun' => $six), true);
	pg_assert_same(array(false, 'ws_calls_stun'), array($result['ok'], $result['field']), 'six STUN addresses refuse the card');
	pg_assert_true(strpos($result['error'], 'Not a STUN address') === false, 'not as a bad address');
	pg_assert_true(strpos($result['error'], (string) WS_CALL_ICE_MAX) !== false, 'it names the limit');

	$relay = ws_calls_settings_from_post($stored, array('ws_calls_turn_url' => str_replace('stun:', 'turn:', $six)), true);
	pg_assert_same(array(false, 'ws_calls_turn_url'), array($relay['ok'], $relay['field']), 'six relay addresses refuse the card');
	pg_assert_true(strpos($relay['error'], 'Not a relay address') === false, 'not as a bad address either');

	$admin = array('member' => true, 'settings' => true, 'role' => 0);
	$test = ws_calls_test_ice($admin, array('stun' => $six));
	pg_assert_true(!$test['ok'] && (strpos($test['error'], 'Not a STUN address') === false), 'the test says the same');
}

function test_workspace_calls_settings_hunt_duplicates_in_another_case()
{
	// Scheme and host are case-insensitive: the same address in another case
	// took a second place of the five.
	$lines = ws_call_ice_lines("STUN:Stun.Example.com:3478\nstun:stun.example.com:3478\nstun:[2001:DB8::1]", array('stun', 'stuns'));
	pg_assert_same(array('stun:stun.example.com:3478', 'stun:[2001:db8::1]'), $lines['list'], 'kept once, in small letters');

	$turn = ws_call_ice_lines('turn:Relay.example.com?transport=TCP turn:relay.example.com?transport=tcp', array('turn', 'turns'));
	pg_assert_same(array('turn:relay.example.com?transport=tcp'), $turn['list'], 'a relay with its transport too');
}

function test_workspace_calls_settings_hunt_the_relay_user_is_bounded()
{
	// The box has maxlength 64, the save had none: a longer user posted past
	// the form made a username the relay refuses.
	$stored = ws_calls_settings_parse('') + array('secret_set' => true);
	$result = ws_calls_settings_from_post($stored, array('ws_calls_turn_user' => str_repeat('a', 600)), true);
	pg_assert_same(64, strlen($result['settings']['turn_user']), 'the save keeps 64 characters');
	pg_assert_same(64 + strlen('1000:'), strlen(ws_call_turn_credentials('s', str_repeat('b', 600), 1000, 0)['username']), 'the credentials too');
}
