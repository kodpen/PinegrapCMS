<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the faults found reading asking in a person's talk with an
 * assistant (includes/workspace/assistant_talk_ask.php): the questions of
 * one talk are answered one after the other by Pinegrap AI as well, an edit
 * or a browser's answer holding the earlier one included, and the place
 * tags the server reads stay the ones it builds. The queue needs the
 * database and is held in source here.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(__DIR__ . '/helpers/source_reader.php');

function test_workspace_talk_ask_hunt_ai_picks_no_question_behind_an_open_one()
{
	$kick = pg_test_function_source('ws_ai_kick');

	// The queued pick keeps a talk's later question out while an earlier one
	// is open, as Claude's list, dispatch and claim do: the running pick
	// above passes a held request by, so without it the next one ran first.
	pg_assert_true((bool) preg_match('/status = \'queued\'"[^;]*ws_edit_hold_free_sql|\$free = [^;]*ws_edit_hold_free_sql/', $kick), 'a held request is still passed by');
	pg_assert_true((bool) preg_match('/status = \'queued\'"\s*\.\s*\$free\s*\.\s*ws_talk_queue_free_sql\(\)/', $kick), 'the queued pick waits behind an open question of the same talk');

	// Claude keeps the same rule in its three places.
	pg_assert_contains('ws_talk_queue_free_sql()', pg_test_function_source('ws_claude_routine_ids'));
	pg_assert_contains('ws_talk_queue_free_sql()', pg_test_function_source('ws_api_claude_requests_list'));
	pg_assert_contains('ws_talk_request_waits($row)', pg_test_function_source('ws_api_claude_claim'));
}

function test_workspace_talk_ask_hunt_queue_sql_names_no_alias()
{
	// Appended to a WHERE on ws_ai_requests with no alias: it reads the outer
	// row by the table's own name and only a talk's earlier open requests.
	$sql = pg_test_function_source('ws_talk_queue_free_sql');

	pg_assert_contains('ahead.channel_id = ws_ai_requests.channel_id', $sql);
	pg_assert_contains('ahead.id < ws_ai_requests.id', $sql);
	pg_assert_contains("talk.kind = 'assistant'", $sql);
	pg_assert_contains("ahead.status IN ('queued', 'sent', 'running')", $sql);
}

function test_workspace_talk_ask_hunt_place_tags_refused()
{
	$long = 'panel:' . str_repeat('a', 95) . '.php';

	foreach (array('panel:123', 'studio:edit_page.php', 'workspace:5', 'dashboard:x.php', 'studio <#page:1>', 'canvas:0',
		'panel:view_orders.php <#order:0>', 'panel <#Order:5>', 'mail', ' panel', 'panel:../x.php', $long, array('panel'), 5) as $tag) {
		pg_assert_same(null, ws_talk_place_parse($tag), 'not a tag: ' . (is_string($tag) ? $tag : gettype($tag)));
		pg_assert_same('', ws_talk_place_clean($tag));
	}

	pg_assert_same(array('origin' => 'studio', 'screen' => '', 'kind' => 'page', 'id' => 7), ws_talk_place_parse('studio:7'));
	pg_assert_same(array('origin' => 'panel', 'screen' => 'view_order.php', 'kind' => 'order', 'id' => 12), ws_talk_place_parse('panel:view_order.php <#order:12>'));

	// A screen the server does not know, or an origin it does not, is no place.
	$screens = array('view_orders.php' => 'Orders');
	pg_assert_same('panel', ws_talk_place_tag('panel', 'secret.php', null, $screens));
	pg_assert_same('', ws_talk_place_tag('mail', '', null, $screens));
	pg_assert_same('studio', ws_talk_place_tag('studio', '', array('kind' => 'file', 'id' => 3), $screens), 'the studio names a page only');
}
