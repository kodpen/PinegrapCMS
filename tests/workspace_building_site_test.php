<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for faults a job of several months meets on the guest page of a
 * shared channel (includes/workspace/guests.php, workspace_guest.js): the
 * page reads back past the newest lines, and a guest's message whose answer
 * was lost is posted once.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/panel/sent_once.php');
require_once(__DIR__ . '/workspace_agent_card_js_test.php');

// The body of one function of guests.php.
function workspace_building_site_test_function($name)
{
	preg_match('/\nfunction ' . preg_quote($name, '/') . '\(.*?\n\{\n(.*?)\n\}\n/s', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/guests.php'), $match);

	return $match[1] ?? '';
}

// One function of the guest page's script, called; null without Node.
function workspace_building_site_test_js($name, $call)
{
	preg_match('/^    function ' . preg_quote($name, '/') . '\(.*?^    \}$/ms', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_guest.js'), $match);

	return workspace_agent_card_js_test_node(($match[0] ?? '') . "\nconsole.log(JSON.stringify(" . $call . '));');
}

function test_ws_guest_signature_read_gives_the_pages_last_read()
{
	pg_assert_same(array('last_id' => 480, 'changed' => 1790000000), ws_guest_signature_read(ws_guest_signature_mark(array('last_id' => 480, 'total' => 470, 'changed' => 1790000000), 5)));
	pg_assert_same(array('last_id' => 0, 'changed' => 0), ws_guest_signature_read(''));
}

function test_ws_guest_earlier_lines_stay_only_when_they_join_the_newest()
{
	pg_assert_same(true, ws_guest_earlier_stays(200, 400, 479, 0), 'the newest lines go on from what the page holds');
	pg_assert_same(false, ws_guest_earlier_stays(200, 600, 479, 0), 'lines between the two were not read');
	pg_assert_same(false, ws_guest_earlier_stays(200, 400, 479, 300), 'the conversation was cleared after them');
	pg_assert_same(false, ws_guest_earlier_stays(200, 0, 479, 0), 'no line is left');
}

function test_ws_guest_rows_sql_keeps_to_the_conversation_and_its_people()
{
	$sql = ws_guest_rows_sql(7, 300, array(4 => array(array(0, 0))));

	pg_assert_contains("channel_id = '7'", $sql);
	pg_assert_contains("id > '300'", $sql, 'nothing from before a clear');
	pg_assert_contains(ws_guest_lines_sql(array(4 => array(array(0, 0)))), $sql);

	foreach (array('ws_guest_messages', 'ws_guest_has_earlier', 'ws_guest_earlier_changed') as $name) {
		pg_assert_contains('ws_guest_rows_sql(', workspace_building_site_test_function($name), $name);
	}
}

function test_ws_guest_page_is_told_that_there_is_more()
{
	$body = workspace_building_site_test_function('ws_guest_state');

	pg_assert_contains("\$state['more'] = ws_guest_has_earlier(", $body);
	pg_assert_contains("case 'earlier':", workspace_building_site_test_function('ws_guest_handle'));
}

function test_guest_page_joins_the_earlier_lines_to_the_newest()
{
	$ids = '.map(function (one) { return String(one.id) + (one.now || ""); })';
	$held = '[{id:1},{id:2},{id:3},{id:4},{id:5}]';

	// Line 2 was edited, line 3 deleted, 4 is among the newest again.
	$joined = workspace_building_site_test_js('joinLines', 'joinLines(' . $held . ', { ids: [2, 3], messages: [{id:2,now:"b"}] }, 4, [{id:4,now:"n"},{id:5,now:"n"},{id:6}])' . $ids);

	if ($joined !== null) {
		pg_assert_same(array('1', '2b', '4n', '5n', '6'), $joined);
		pg_assert_same(array('4', '6'), workspace_building_site_test_js('joinLines', 'joinLines(' . $held . ', null, 4, [{id:4},{id:6}])' . $ids), 'let go: the newest alone');
	}
}

function test_guest_message_sent_again_is_one_message()
{
	$key = str_repeat('a1', 16);

	pg_assert_same(64, strlen(pg_panel_sent_once_slot('ws_guest_send', array('send_key' => $key), 3)));
	pg_assert_true(pg_panel_sent_once_slot('ws_guest_send', array('send_key' => $key), 3) !== pg_panel_sent_once_slot('ws_send', array('send_key' => $key), 3), 'a guest is never given the answer of the user with the same number');
	pg_assert_contains("pg_panel_sent_once('ws_guest_send', \$request, (int) \$context['guest']['id'],", workspace_building_site_test_function('ws_guest_handle'));
	pg_assert_true(in_array('assets/js/workspace_send_key.js', pg_js_bundles()['assets/js/workspace_guest.min.js'], true), 'the page has the script that names the write');
}
