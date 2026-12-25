<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the links of a Workspace channel brought back from the archive
 * (includes/workspace/channel_back.php): who keeps them, what the window and
 * a dry run name, that they are ended before the channel is open, and that
 * each door hands its answer on.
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

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/channels.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/channel_back.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');

function channel_back_test_back($over = array())
{
	return array_merge(array(
		'guests' => array(array('id' => 4, 'name' => 'Deniz')),
		'links' => array(array('id' => 9, 'message_id' => 40, 'kind' => 'file', 'icon' => 'bi-file-earmark', 'name' => 'plan.png', 'line' => 'Ayşe', 'until_at' => 5000)),
		'may_keep' => true,
	), $over);
}

function test_channel_back_asks_only_when_something_would_work_again()
{
	pg_assert_true(ws_channel_back_any(channel_back_test_back()));
	pg_assert_true(ws_channel_back_any(channel_back_test_back(array('guests' => array()))));
	pg_assert_true(ws_channel_back_any(channel_back_test_back(array('links' => array()))));
	pg_assert_false(ws_channel_back_any(channel_back_test_back(array('guests' => array(), 'links' => array()))));
}

// The server decides: a call that keeps them without the right ends them.
function test_channel_back_keeps_only_for_who_may()
{
	pg_assert_true(ws_channel_back_kept(channel_back_test_back(), 'keep'));
	pg_assert_false(ws_channel_back_kept(channel_back_test_back(), 'end'));
	pg_assert_false(ws_channel_back_kept(channel_back_test_back(), ''));
	pg_assert_false(ws_channel_back_kept(channel_back_test_back(array('may_keep' => false)), 'keep'));
}

function test_channel_back_rehearsal_names_them_as_ended_or_kept()
{
	$links = array(array('id' => 9, 'kind' => 'file', 'name' => 'plan.png'));

	pg_assert_same(array('ended_guests' => array('Deniz'), 'ended_links' => $links), ws_channel_back_rehearsal(channel_back_test_back(), 'end'));
	pg_assert_same(array('kept_guests' => array('Deniz'), 'kept_links' => $links), ws_channel_back_rehearsal(channel_back_test_back(), 'keep'));
	pg_assert_same(array('ended_guests' => array('Deniz'), 'ended_links' => $links), ws_channel_back_rehearsal(channel_back_test_back(array('may_keep' => false)), 'keep'));
}

// Ended while the channel is archived, so no link answers in between; the
// lines come after the one that says the channel is back.
function test_channel_back_ends_before_the_channel_is_open()
{
	$body = pg_test_function_source('ws_channel_archive');
	$order = array('ws_channel_name_taken(', "'ask' => ws_channel_back_ask(", 'ws_channel_back_end(', 'UPDATE ws_channels SET archived_at', 'brought this channel back', 'ws_channel_back_ended_lines(');
	$at = -1;

	foreach ($order as $part) {
		$found = strpos($body, $part);
		pg_assert_true(($found !== false) && ($found > $at), $part . ' in its place');
		$at = (int) $found;
	}

	pg_assert_contains("\$archive = true, \$links = 'end')", $body, 'a door that says nothing ends them');
}

function test_channel_back_doors_hand_the_answer_on()
{
	$actions = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/actions.php');
	$api = pg_test_function_source('ws_api_channels_update');

	pg_assert_contains("array('end', 'keep'), true) ? (string) \$request['links'] : 'ask';", $actions);
	pg_assert_contains("empty(\$params['keep_links']) ? 'end' : 'keep'", $api);
	pg_assert_true(strpos($api, 'ws_channel_back_rehearsal(') < strpos($api, 'api_dry_run_stop('), 'the dry run names them');
	pg_assert_contains("\$archive, \$links);", $api);
	pg_assert_contains("'name' => 'keep_links', 'in' => 'body', 'type' => 'bool', 'default' => false", pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/api.php'));
}

// The menu's entry goes through the window's script, which shows the names
// and sends the choice; an unticked box alone keeps the links.
function test_channel_back_window_sends_the_choice()
{
	$menu = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');
	$window = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_channel_back.js');

	pg_assert_contains('window.PGWsChannelBack.bring(channel)', $menu);
	pg_assert_contains("api('ws_channel_archive', { channel_id: channel.id, archive: 1 })", $menu);
	pg_assert_contains('tick.checked = true;', $window);
	pg_assert_contains("(tick && !tick.checked) ? 'keep' : 'end'", $window);
	pg_assert_contains('if (ask.may_keep) {', $window);
}
