<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Cloudflare connection (includes/fn/cloudflare_connection.php):
 * a typed token's form, the zones of an answer, the zone chosen for the
 * site's host, the Connections row's state, its registry row and the cards
 * of its page.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/cloudflare_connection.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/connections_screen.php');

function test_cloudflare_token_clean()
{
	$token = 'Ab3dEf6hIj9kLm2nOp5qRs8tUv1wXy4z-_Ab3dEf';

	pg_assert_same($token, pg_cloudflare_token_clean($token), 'a token');
	pg_assert_same($token, pg_cloudflare_token_clean(" " . $token . "\n"), 'spaces around it are dropped');
	pg_assert_same('', pg_cloudflare_token_clean(''), 'empty');
	pg_assert_same('', pg_cloudflare_token_clean('short'), 'too short');
	pg_assert_same('', pg_cloudflare_token_clean(str_repeat('a', 201)), 'too long');
	pg_assert_same('', pg_cloudflare_token_clean('Ab3dEf6hIj9kLm2n Op5qRs8tUv1w'), 'no space inside');
	pg_assert_same('', pg_cloudflare_token_clean('Bearer Ab3dEf6hIj9kLm2nOp5qRs8t'), 'not the header');
	pg_assert_same('', pg_cloudflare_token_clean(array($token)), 'not a string');
}

function test_cloudflare_id_clean()
{
	pg_assert_same('023e105f4ecef8ad9ca31a8372d0c353', pg_cloudflare_id_clean(' 023E105F4ECEF8AD9CA31A8372D0C353 '), 'an id, lower case');
	pg_assert_same('', pg_cloudflare_id_clean('023e105f4ecef8ad9ca31a8372d0c35'), 'one character short');
	pg_assert_same('', pg_cloudflare_id_clean('../../accounts/x'), 'no path');
	pg_assert_same('', pg_cloudflare_id_clean(null), 'nothing');
}

function test_cloudflare_zones_from_answer()
{
	$answer = array('success' => true, 'result' => array(
		array('id' => '023e105f4ecef8ad9ca31a8372d0c353', 'name' => 'Example.com', 'account' => array('id' => '01a7362d577a6c3019a474fd6f485823')),
		array('id' => 'not-an-id', 'name' => 'broken.com'),
		array('id' => '353c0d2783a13ac9da8fece4f501e320', 'name' => 'example.net<script>'),
		array('id' => '9a7806061c88ada191ed06f989cc3dac', 'name' => 'shop.example.com'),
	));

	pg_assert_same(array(
		array('id' => '023e105f4ecef8ad9ca31a8372d0c353', 'name' => 'example.com', 'account_id' => '01a7362d577a6c3019a474fd6f485823'),
		array('id' => '9a7806061c88ada191ed06f989cc3dac', 'name' => 'shop.example.com', 'account_id' => ''),
	), pg_cloudflare_zones_from_answer($answer), 'readable zones only, names in lower case');

	$one = array('success' => true, 'result' => array('id' => '023e105f4ecef8ad9ca31a8372d0c353', 'name' => 'example.com', 'account' => array('id' => '01a7362d577a6c3019a474fd6f485823')));

	pg_assert_same('example.com', pg_cloudflare_zones_from_answer($one)[0]['name'], 'one zone\'s answer');
	pg_assert_same(array(), pg_cloudflare_zones_from_answer(array('success' => false, 'result' => $answer['result'])), 'a failed answer');
	pg_assert_same(array(), pg_cloudflare_zones_from_answer(null), 'no answer');
}

function test_cloudflare_zone_for_host()
{
	$zones = array(
		array('id' => 'a', 'name' => 'example.net'),
		array('id' => 'b', 'name' => 'example.com'),
		array('id' => 'c', 'name' => 'shop.example.com'),
	);

	pg_assert_same('b', pg_cloudflare_zone_for_host($zones, 'www.example.com'), 'a host under the zone');
	pg_assert_same('b', pg_cloudflare_zone_for_host($zones, 'Example.com:8080'), 'the zone itself, a port and case aside');
	pg_assert_same('c', pg_cloudflare_zone_for_host($zones, 'www.shop.example.com'), 'the longest zone that matches');
	pg_assert_same('', pg_cloudflare_zone_for_host($zones, 'notexample.com'), 'a name ending the same is no match');
	pg_assert_same('', pg_cloudflare_zone_for_host($zones, 'example.org'), 'no zone matches');
	pg_assert_same('', pg_cloudflare_zone_for_host($zones, ''), 'no host');
	pg_assert_same('', pg_cloudflare_zone_for_host(array(), 'example.com'), 'no zones');
}

function test_cloudflare_row_state()
{
	$connection = array('token' => 'x', 'zone_id' => '023e105f4ecef8ad9ca31a8372d0c353');

	pg_assert_same('closed', pg_cloudflare_row_state(true, $connection), 'a hosted site is closed whatever is stored');
	pg_assert_same('connected', pg_cloudflare_row_state(false, $connection), 'a token and a zone');
	pg_assert_same('not_connected', pg_cloudflare_row_state(false, null), 'nothing stored');
	pg_assert_same('not_connected', pg_cloudflare_row_state(false, array('token' => 'x', 'zone_id' => '')), 'no zone');
}

function test_cloudflare_registry_row()
{
	$rows = pg_connections_registry();

	pg_assert_same('connections.php', $rows['cloudflare']['place'], 'its own page on Connections');
	pg_assert_same(array('kind' => 'reader', 'function' => 'pg_cloudflare_connected'), $rows['cloudflare']['state'], 'the reader answers its state');
	pg_assert_true(function_exists('pg_cloudflare_connected'), 'the reader exists');
}

function test_cloudflare_page_cards()
{
	pg_assert_same(array('status', 'details', 'uses'), pg_connections_screen_page_cards('cloudflare', array('cloudflare' => true)), 'an administrator types the token');
	pg_assert_same(array('status', 'uses'), pg_connections_screen_page_cards('cloudflare', array('manager' => true)), 'anyone else sees its state');
	pg_assert_true(pg_connections_screen_page_here('cloudflare', array()), 'its settings are on its page');
}

function test_cloudflare_purge_together()
{
	pg_assert_true(pg_cloudflare_purge_together(array()), 'on when never set');
	pg_assert_true(pg_cloudflare_purge_together(array('zone_id' => 'x')), 'on for a row saved before the switch');
	pg_assert_true(pg_cloudflare_purge_together(null), 'on without options');
	pg_assert_true(pg_cloudflare_purge_together(array('purge_together' => 1)), 'on');
	pg_assert_same(false, pg_cloudflare_purge_together(array('purge_together' => 0)), 'off');
	pg_assert_same(false, pg_cloudflare_purge_together(array('purge_together' => false)), 'off as false');
}

function test_cloudflare_purge_due()
{
	$connection = array('token' => 'x', 'zone_id' => '023e105f4ecef8ad9ca31a8372d0c353', 'purge_together' => true);

	pg_assert_true(pg_cloudflare_purge_due($connection), 'connected, switch on: Cloudflare is asked');
	pg_assert_same(false, pg_cloudflare_purge_due(array_merge($connection, array('purge_together' => false))), 'switch off: not asked');
	pg_assert_same(false, pg_cloudflare_purge_due(null), 'not connected (or a hosted site): not asked');
	pg_assert_same(false, pg_cloudflare_purge_due(array_merge($connection, array('token' => ''))), 'no token: not asked');
	pg_assert_same(false, pg_cloudflare_purge_due(array_merge($connection, array('zone_id' => ''))), 'no zone: not asked');
	pg_assert_same(false, pg_cloudflare_purge_due(array('token' => 'x', 'zone_id' => 'y')), 'a connection without the key is not asked');
}

function test_cloudflare_purge_with_pinegrap_wired()
{
	// pg_purge_caches() and the end of an upgrade both ask; neither stops on
	// Cloudflare's refusal.
	$purge = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/system_status.php');
	pg_assert_contains('pg_cloudflare_purge_with_pinegrap()', $purge, 'Purge Cache asks Cloudflare');
	pg_assert_contains("'failed'  => \$failed,", $purge, 'a refusal is named in the result');

	$runner = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/migrations/runner.php');
	pg_assert_contains('pg_cloudflare_purge_with_pinegrap()', $runner, 'the end of an upgrade asks Cloudflare');
}

function test_cloudflare_token_verdict()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/cloudflare_tools.php');

	$answer = function ($status, $code, $message) {
		return array('status' => $status, 'json' => array('success' => false, 'errors' => array(array('code' => $code, 'message' => $message))));
	};
	$verified = function ($state) {
		return array('status' => 200, 'json' => array('success' => true, 'result' => array('id' => 'ab', 'status' => $state)));
	};

	pg_assert_same('active', pg_cloudflare_token_verdict($verified('active')), 'a user token it knows');
	pg_assert_same('inactive', pg_cloudflare_token_verdict($verified('disabled')), 'a disabled token');
	pg_assert_same('inactive', pg_cloudflare_token_verdict($verified('expired')), 'an expired token');
	pg_assert_same('active', pg_cloudflare_token_verdict(array('status' => 200, 'json' => array('success' => true, 'result' => array()))), 'no state given');

	// user/tokens/verify refuses an account-owned token this way: the
	// account's own verify endpoint is asked before "unknown" is said.
	pg_assert_same('unknown', pg_cloudflare_token_verdict($answer(401, 1000, 'Invalid API Token')), 'code 1000, HTTP 401');
	pg_assert_same('unknown', pg_cloudflare_token_verdict($answer(400, 6003, 'Invalid request headers')), 'a malformed token');

	pg_assert_same('failed', pg_cloudflare_token_verdict($answer(403, 9109, 'Unauthorized to access requested resource')), 'a missing permission is shown as Cloudflare says it');
	pg_assert_same('failed', pg_cloudflare_token_verdict($answer(429, 10000, 'Rate limited')), 'rate limit');
	pg_assert_same('failed', pg_cloudflare_token_verdict(array('status' => 0, 'json' => null)), 'no answer');
}

function test_cloudflare_token_account()
{
	$a = '023e105f4ecef8ad9ca31a8372d0c353';
	$b = '9a7806061c88ada191ed06f989cc3dac';

	pg_assert_same($a, pg_cloudflare_token_account(array(
		array('id' => $b, 'name' => 'example.com', 'account_id' => $a),
		array('id' => $a, 'name' => 'example.org', 'account_id' => $a),
	)), 'the account of its zones');
	pg_assert_same($a, pg_cloudflare_token_account(array(
		array('id' => $b, 'name' => 'example.com', 'account_id' => ''),
		array('id' => $a, 'name' => 'example.org', 'account_id' => $a),
	)), 'a zone without its account is passed over');
	pg_assert_same('', pg_cloudflare_token_account(array(
		array('id' => $b, 'name' => 'example.com', 'account_id' => $a),
		array('id' => $a, 'name' => 'example.org', 'account_id' => $b),
	)), 'zones of two accounts: not one account\'s token');
	pg_assert_same('', pg_cloudflare_token_account(array()), 'no zone');
}
