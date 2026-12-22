<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the bug hunt of Mailchimp's page on Connections: a pasted key
 * with invisible characters, a list or store id that is not one id, and
 * Mailchimp unreachable read as a refused key. The Mailchimp requests are
 * stubbed; no database.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/ecommerce.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/mailchimp_settings.php');

// A key-shaped test value, built at run time so no literal looks like a key.
function mailchimp_settings_hunt_key($dc = 'us12')
{
	return str_repeat('c', 32) . '-' . $dc;
}

function mailchimp_settings_hunt_post(array $extra = array())
{
	return array_merge(array(
		'mailchimp'          => '1',
		'mailchimp_key'      => mailchimp_settings_hunt_key(),
		'mailchimp_list_id'  => 'a1b2c3d4e5',
		'mailchimp_store_id' => 'shop.example.com',
	), $extra);
}

// A stubbed mailchimp_request(): answers by path prefix, records each call.
function mailchimp_settings_hunt_requester(array $answers, array &$calls)
{
	return function ($request) use ($answers, &$calls) {
		$calls[] = $request;
		$method = isset($request['method']) ? $request['method'] : 'get';

		foreach ($answers as $match => $answer) {
			list($want_method, $prefix) = explode(' ', $match, 2);

			if (($want_method === $method) && (strpos($request['path'], $prefix) === 0)) {
				return $answer;
			}
		}

		return array('status' => 'success', 'mailchimp_response' => array());
	};
}

function mailchimp_settings_hunt_error($status, $title = 'Error')
{
	return array(
		'status'             => 'error',
		'message'            => 'MailChimp Error: ' . $title . '. ',
		'mailchimp_response' => array('status' => $status, 'title' => $title),
	);
}

function mailchimp_settings_hunt_site()
{
	return array('name' => 'shop.example.com', 'email' => 'shop@example.com', 'currency' => 'EUR');
}

// A key pasted from Mailchimp's page often carries a zero-width space, a
// byte-order mark, a no-break space or a line break. Before, the zero-width
// space before the key passed the data-centre check and was sent inside the
// Basic auth value (refused as "not valid"), one after it refused the key.
function test_mailchimp_settings_hunt_pasted_key_is_cleaned()
{
	$key = mailchimp_settings_hunt_key();

	foreach (array(
		"\u{200B}" . $key,
		$key . "\u{200B}",
		"\u{FEFF}" . $key,
		"\u{00A0}" . $key . "\u{00A0}",
		$key . "\r\n",
		substr($key, 0, 10) . "\n" . substr($key, 10),
		' ' . substr($key, 0, 16) . ' ' . substr($key, 16) . ' ',
	) as $pasted) {
		$decision = pg_mailchimp_settings_decide(mailchimp_settings_hunt_post(array('mailchimp_key' => $pasted)), '');
		pg_assert_same($key, $decision['key'], 'the pasted key is saved without invisible characters: ' . json_encode($pasted));
		pg_assert_same(array(), $decision['marks'], 'and is not refused: ' . json_encode($pasted));
	}

	pg_assert_same('', pg_mailchimp_settings_clean_id("\u{200B}\u{FEFF}\u{00A0}", true), 'only invisible characters read as an empty box');
	pg_assert_same('', pg_mailchimp_settings_clean_id("\xff\xfe", true), 'a value that is not UTF-8 reads as empty');
}

// The request host is never another than <dc>.api.mailchimp.com.
function test_mailchimp_settings_hunt_data_centre_stays_a_host_label()
{
	foreach (array('us12.evil.test', 'us12/', 'US12', 'us12:443', 'us12?x', 'us12#') as $dc) {
		$decision = pg_mailchimp_settings_decide(mailchimp_settings_hunt_post(array('mailchimp_key' => mailchimp_settings_hunt_key($dc))), '');
		pg_assert_true(isset($decision['marks']['mailchimp_key']), 'a key ending in -' . $dc . ' is refused before any request');
	}

	$decision = pg_mailchimp_settings_decide(mailchimp_settings_hunt_post(array('mailchimp_key' => str_repeat('c', 32))), '');
	pg_assert_true(isset($decision['marks']['mailchimp_key']), 'a key without its data centre is refused');
}

// A list or store id went into the request path as typed: "../ping" as the
// List ID asked /3.0/ping, which answers, so the list was accepted and
// saved; "x/../../lists/<id>" as the Store ID passed as a store.
function test_mailchimp_settings_hunt_ids_are_one_path_segment()
{
	foreach (array('../ping', 'abc/def', 'abc?fields=x', 'abc#x', 'a b', 'abc%2F', "abc\u{00E7}") as $id) {
		$list = pg_mailchimp_settings_decide(mailchimp_settings_hunt_post(array('mailchimp_list_id' => $id)), '');
		pg_assert_true(isset($list['marks']['mailchimp_list_id']), 'List ID ' . json_encode($id) . ' is refused');

		$store = pg_mailchimp_settings_decide(mailchimp_settings_hunt_post(array('mailchimp_store_id' => $id)), '');
		pg_assert_true(isset($store['marks']['mailchimp_store_id']), 'Store ID ' . json_encode($id) . ' is refused');
	}

	foreach (array('a1b2c3d4e5', 'shop.example.com', 'shop-1_main', 'shop.example.com:8080') as $id) {
		$decision = pg_mailchimp_settings_decide(mailchimp_settings_hunt_post(array('mailchimp_list_id' => $id, 'mailchimp_store_id' => $id)), '');
		pg_assert_same(array(), $decision['marks'], json_encode($id) . ' is a plain id');
	}

	$pasted = pg_mailchimp_settings_decide(mailchimp_settings_hunt_post(array('mailchimp_list_id' => "\u{200B}a1b2c3d4e5\u{00A0}")), '');
	pg_assert_same('a1b2c3d4e5', $pasted['list'], 'a pasted list id loses its invisible characters');

	$off = pg_mailchimp_settings_decide(array('mailchimp_list_id' => '../ping'), '');
	pg_assert_same(array(), $off['marks'], 'a switched-off sync asks for nothing, as before');
}

// Each switch combination of pg_mailchimp_settings_decide().
function test_mailchimp_settings_hunt_decide_switches()
{
	$off = pg_mailchimp_settings_decide(array('mailchimp_automation' => '1'), '');
	pg_assert_false($off['enabled']);
	pg_assert_true($off['automation'], 'automation is kept with the sync off');
	pg_assert_same(array(), $off['marks'], 'sync off with no key asks for nothing');

	$bad = pg_mailchimp_settings_decide(mailchimp_settings_hunt_post(array('mailchimp_key' => 'abc-evil.example/x')), '');
	pg_assert_same(array('mailchimp_key'), array_keys($bad['marks']), 'sync on with a refused key marks the key only');

	$kept = pg_mailchimp_settings_decide(mailchimp_settings_hunt_post(array('mailchimp_key' => '')), mailchimp_settings_hunt_key('us6'));
	pg_assert_same(mailchimp_settings_hunt_key('us6'), $kept['key'], 'an empty box keeps the stored key');
}

// Historical Sync and Limit Sync at their edges.
function test_mailchimp_settings_hunt_numbers()
{
	foreach (array(
		array('0', 0), array('65535', 65535), array(' 30 ', 30), array('', 0),
	) as $case) {
		$decision = pg_mailchimp_settings_decide(array('mailchimp_sync_days' => $case[0]), '');
		pg_assert_same($case[1], $decision['days'], 'Historical Sync ' . json_encode($case[0]));
		pg_assert_same(array(), $decision['marks']);
	}

	foreach (array('-1', '65536', '1.5', 'abc', '1e3', '99999999999999999999') as $raw) {
		$decision = pg_mailchimp_settings_decide(array('mailchimp_sync_days' => $raw), '');
		pg_assert_true(isset($decision['marks']['mailchimp_sync_days']), 'Historical Sync ' . json_encode($raw) . ' is refused');
		pg_assert_same(0, $decision['days']);
	}

	$top = pg_mailchimp_settings_decide(array('mailchimp_sync_limit' => '4294967295'), '');
	pg_assert_same(array(), $top['marks'], 'Limit Sync takes its column\'s top');

	$over = pg_mailchimp_settings_decide(array('mailchimp_sync_limit' => '4294967296'), '');
	pg_assert_true(isset($over['marks']['mailchimp_sync_limit']), 'one past it is refused');
}

// Mailchimp unreachable (a timeout, 429, 5xx, a body that is not JSON) was
// marked "Sorry, the API key is not valid" on a good key.
function test_mailchimp_settings_hunt_unreachable_is_not_a_refused_key()
{
	$decision = pg_mailchimp_settings_decide(mailchimp_settings_hunt_post(), '');

	foreach (array(
		'timeout'  => array('status' => 'error', 'message' => "MailChimp Error\ncURL Error Number: 28."),
		'429'      => mailchimp_settings_hunt_error(429, 'Too Many Requests'),
		'503'      => mailchimp_settings_hunt_error(503, 'Service Unavailable'),
		'not JSON' => array('status' => 'error', 'message' => 'MailChimp Error: . ', 'mailchimp_response' => null),
	) as $label => $answer) {
		$calls = array();
		$marks = pg_mailchimp_settings_ask($decision, mailchimp_settings_hunt_requester(array('get /ping' => $answer), $calls), mailchimp_settings_hunt_site());
		pg_assert_same(array('mailchimp_key'), array_keys($marks), $label . ': the save is refused on the key field');
		pg_assert_contains(lang('Mailchimp could not be reached. Nothing was saved; try again in a few minutes.'), $marks['mailchimp_key'], $label . ': says Mailchimp could not be reached');
		pg_assert_false(strpos($marks['mailchimp_key'], lang('Sorry, the API key is not valid')) !== false, $label . ': does not call the key invalid');
		pg_assert_same(1, count($calls), $label . ': nothing more is asked');
	}

	foreach (array(401, 403) as $status) {
		$calls = array();
		$marks = pg_mailchimp_settings_ask($decision, mailchimp_settings_hunt_requester(array('get /ping' => mailchimp_settings_hunt_error($status, 'API Key Invalid')), $calls), mailchimp_settings_hunt_site());
		pg_assert_contains(lang('Sorry, the API key is not valid'), $marks['mailchimp_key'], $status . ' is a refused key');
	}

	$calls = array();
	$marks = pg_mailchimp_settings_ask($decision, mailchimp_settings_hunt_requester(array('get /lists/' => mailchimp_settings_hunt_error(404, 'Resource Not Found')), $calls), mailchimp_settings_hunt_site());
	pg_assert_same(array('mailchimp_list_id'), array_keys($marks), 'a list Mailchimp does not have is refused on List ID');

	$calls = array();
	$marks = pg_mailchimp_settings_ask($decision, mailchimp_settings_hunt_requester(array('get /ecommerce/stores/' => mailchimp_settings_hunt_error(500, 'Internal Server Error')), $calls), mailchimp_settings_hunt_site());
	pg_assert_contains(lang('Mailchimp could not be reached. Nothing was saved; try again in a few minutes.'), $marks['mailchimp_store_id'], 'a 500 on the store is not a refused Store ID');
	pg_assert_same(3, count($calls), 'and no store is created');
}

// The store: created once with the site's name, found the second time,
// refused when it belongs to another list.
function test_mailchimp_settings_hunt_store()
{
	$decision = pg_mailchimp_settings_decide(mailchimp_settings_hunt_post(array('mailchimp_automation' => '1')), '');

	$calls = array();
	$marks = pg_mailchimp_settings_ask($decision, mailchimp_settings_hunt_requester(array('get /ecommerce/stores/' => mailchimp_settings_hunt_error(404, 'Resource Not Found')), $calls), mailchimp_settings_hunt_site());
	pg_assert_same(array(), $marks, 'a missing store is no refusal');
	$posts = array_values(array_filter($calls, function ($call) { return isset($call['method']) && ($call['method'] === 'post'); }));
	pg_assert_same(1, count($posts), 'it is created once');
	pg_assert_same('shop.example.com', $posts[0]['data']['name'], 'with the site\'s name');
	pg_assert_same('a1b2c3d4e5', $posts[0]['data']['list_id'], 'on the list typed');
	pg_assert_false($posts[0]['data']['is_syncing'], 'automation on: not syncing');

	$calls = array();
	$marks = pg_mailchimp_settings_ask($decision, mailchimp_settings_hunt_requester(array('get /ecommerce/stores/' => array('status' => 'success', 'mailchimp_response' => array('id' => 'shop.example.com', 'list_id' => 'a1b2c3d4e5', 'is_syncing' => false))), $calls), mailchimp_settings_hunt_site());
	pg_assert_same(array(), $marks);
	pg_assert_same(3, count($calls), 'a second save creates no second store and patches nothing');
	pg_assert_same('/ecommerce/stores/shop.example.com?fields=id,is_syncing,list_id', $calls[2]['path'], 'the store is asked for by its id');

	$calls = array();
	$marks = pg_mailchimp_settings_ask($decision, mailchimp_settings_hunt_requester(array('get /ecommerce/stores/' => array('status' => 'success', 'mailchimp_response' => array('id' => 'shop.example.com', 'list_id' => 'other', 'is_syncing' => false))), $calls), mailchimp_settings_hunt_site());
	pg_assert_same(array('mailchimp_store_id'), array_keys($marks), 'a store of another list is refused');
	pg_assert_same(3, count($calls), 'and nothing is written at Mailchimp');

	$calls = array();
	$marks = pg_mailchimp_settings_ask($decision, mailchimp_settings_hunt_requester(array('get /ecommerce/stores/' => array('status' => 'success', 'mailchimp_response' => array('id' => 'shop.example.com', 'list_id' => 'a1b2c3d4e5', 'is_syncing' => true))), $calls), mailchimp_settings_hunt_site());
	pg_assert_same(array(), $marks);
	pg_assert_same(array('is_syncing' => false), $calls[3]['data'], 'automation switched on patches is_syncing');
}

// A refusal sentence never carries the key, and is escaped.
function test_mailchimp_settings_hunt_refusal_hides_the_key()
{
	$key = mailchimp_settings_hunt_key();
	$decision = pg_mailchimp_settings_decide(mailchimp_settings_hunt_post(), '');
	$answer = array('status' => 'error', 'message' => 'MailChimp Error: Bad <b>key</b> ' . $key . '. ', 'mailchimp_response' => array('status' => 401));
	$calls = array();
	$marks = pg_mailchimp_settings_ask($decision, mailchimp_settings_hunt_requester(array('get /ping' => $answer), $calls), mailchimp_settings_hunt_site());
	pg_assert_false(strpos($marks['mailchimp_key'], $key) !== false, 'the key is not in the sentence');
	pg_assert_false(strpos($marks['mailchimp_key'], '<b>') !== false, 'Mailchimp\'s text is escaped');
}

// Disconnect clears the switch and the key only; the running claim is the
// job's own.
function test_mailchimp_settings_hunt_forget_clears_switch_and_key()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/mailchimp_settings.php');
	$at = strpos($source, 'function pg_mailchimp_settings_forget(');
	$body = substr($source, $at, strpos($source, "\n}", $at) - $at);
	preg_match_all('/\b(mailchimp\w*)\s*=/', $body, $match);
	pg_assert_same(array('mailchimp', 'mailchimp_key'), $match[1], 'only the switch and the key are cleared');
}

// List and store names come back from the config row: escaped in the page.
function test_mailchimp_settings_hunt_fields_escape()
{
	$html = pg_mailchimp_settings_fields(array('enabled' => true, 'key_stored' => false, 'list' => '"><script>x</script>', 'store' => '<img src=x>', 'days' => 0, 'limit' => 0, 'automation' => false));
	pg_assert_false(strpos($html, '<script>') !== false, 'the list id is escaped');
	pg_assert_false(strpos($html, '<img') !== false, 'the store id is escaped');
}
