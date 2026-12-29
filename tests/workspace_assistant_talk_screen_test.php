<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a person's talks with the assistants on the Workspace's screen
 * (includes/workspace/assistant_talk_side.php): the list's group
 * "Assistants" (its rows, unread dot and time, read only for its person),
 * the address that opens a talk, the talk left out of every channel list,
 * the search's heading, and the roads that open the talk in the panel's
 * Assistant column (assets/js/workspace.js, assets/js/workspace_side.js,
 * assets/js/pg_assistant_panel.js).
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/assistant_panel.php');
require_once(__DIR__ . '/helpers/source_reader.php');

function workspace_assistant_talk_screen_test_assistants()
{
	return array(
		array('key' => 'ai', 'name' => 'Pinegrap AI', 'avatar' => '/ai.svg'),
		array('key' => 'claude', 'name' => 'Claude', 'avatar' => '/claude.svg'),
	);
}

// The body of one method of the channel screen in workspace.js, or ''.
function workspace_assistant_talk_screen_test_method($name)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');

	if (!preg_match('/\n        ' . preg_quote($name, '/') . ': function \([^)]*\) \{\n(.*?)\n        \},\n/s', $source, $match)) {
		return '';
	}

	return $match[1];
}

function test_workspace_assistant_talk_screen_group_rows()
{
	$now = mktime(15, 30, 0, 12, 15, 2026);

	pg_assert_same(null, ws_talk_side(array(), array(), $now), 'no assistant to ask: no group');

	$side = ws_talk_side(workspace_assistant_talk_screen_test_assistants(), array(
		'ai' => array('id' => 7, 'last_message_id' => 40, 'last_message_at' => mktime(15, 6, 0, 12, 15, 2026), 'unread' => 2),
	), $now);

	pg_assert_same(2, count($side['rows']), 'a row for every assistant the person may ask, talked with or not');
	pg_assert_same('ai', $side['rows'][0]['key']);
	pg_assert_true($side['rows'][0]['unread'], 'an answer past the mark: the dot');
	pg_assert_same('15:06', $side['rows'][0]['time'], 'today: the hour');
	pg_assert_same(7, $side['rows'][0]['channel'], 'the talk\'s channel id: a road that names it opens the column');
	pg_assert_same(0, $side['rows'][1]['channel'], 'no talk yet: no channel');
	pg_assert_same('claude', $side['rows'][1]['key']);
	pg_assert_false($side['rows'][1]['unread'], 'no talk yet: no dot');
	pg_assert_same('', $side['rows'][1]['time'], 'no talk yet: no time');

	$empty = ws_talk_side(workspace_assistant_talk_screen_test_assistants(), array(
		'claude' => array('id' => 9, 'last_message_id' => 0, 'last_message_at' => $now, 'unread' => 1),
	), $now);

	pg_assert_false($empty['rows'][1]['unread'], 'a talk with no line yet shows nothing');
	pg_assert_same(lang('Yesterday'), ws_talk_side_time(mktime(9, 0, 0, 12, 14, 2026), $now));
	pg_assert_same('', ws_talk_side_time(0, $now));
}

function test_workspace_assistant_talk_screen_group_read_for_its_person()
{
	pg_assert_same(array(), ws_talk_side_assistants(array('id' => 3, 'member' => false)), 'not of the team: no group');
	pg_assert_same(null, ws_talk_side_for(array('id' => 3, 'member' => false)));
	pg_assert_same(array(), ws_talk_side_talks(array('id' => 0)), 'nobody: nothing read');

	$read = pg_test_function_source('ws_talk_side_talks');
	pg_assert_contains("c.kind = 'assistant' AND c.created_by = '\" . \$me . \"'", $read, 'only talks the person made');
	pg_assert_contains("WHERE m.user_id = '\" . \$me . \"'", $read, 'and is the member of');

	$who = pg_test_function_source('ws_talk_side_assistants');
	pg_assert_contains('ws_user_may_use_assistants(', $who, '"May use assistants" gates the group');
	pg_assert_contains('ws_talk_assistant_on(', $who, 'a switched-off assistant has no row');

	// The group rides the list's one read, beside the direct messages; the
	// Workspace off, the list of talks has none (no talk opens there).
	pg_assert_contains("'assistants' => ws_talk_side_for(\$viewer)", pg_test_function_source('ws_side_payload'));
	pg_assert_false(strpos(pg_test_function_source('ws_side_talks_payload'), 'assistants') !== false);
}

function test_workspace_assistant_talk_screen_address()
{
	$assistants = workspace_assistant_talk_screen_test_assistants();

	pg_assert_same('', ws_talk_side_asked(array(), $assistants), 'not asked');
	pg_assert_same('claude', ws_talk_side_asked(array('assistant' => 'claude'), $assistants));
	pg_assert_same('ai', ws_talk_side_asked(array('assistant' => ''), $assistants), 'the top bar\'s button: the first');
	pg_assert_same('ai', ws_talk_side_asked(array('assistant' => 'model_3'), $assistants), 'an unknown tag: the first');
	pg_assert_same('ai', ws_talk_side_asked(array('assistant' => array('x')), $assistants));
	pg_assert_same('', ws_talk_side_asked(array('assistant' => 'ai'), array()), 'nobody to ask: the screen as without it');

	pg_assert_contains("'assistant_talk' =>", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/workspace.php'));
}

function test_workspace_assistant_talk_screen_left_out_of_channel_lists()
{
	pg_assert_contains("c.kind NOT IN ('thread', 'mailbox', 'direct', 'assistant')", pg_test_function_source('ws_channels_for'), 'the channel list');
	pg_assert_contains("c.kind = 'direct'", pg_test_function_source('ws_directs_for'), 'the direct messages');

	// Any road to a talk's channel id opens the column, never a channel: one
	// the list knows before anything of the open channel is left, another
	// once the server has said what it is.
	pg_assert_contains("\$brief['assistant_talk']", pg_test_function_source('ws_channel_detail'));
	$open = workspace_assistant_talk_screen_test_open();
	$known = strpos($open, 'self.talkWith(channelId)');
	$asked = strpos($open, 'data.channel.assistant_talk');
	pg_assert_true(($known !== false) && ($known < strpos($open, 'self.stop();')), 'known by the list: the channel on the screen stays as it is');
	pg_assert_true(($asked !== false) && ($asked < strpos($open, "self.view = 'channel';")), 'said by the server: nothing of it is drawn');
	pg_assert_false(strpos(workspace_assistant_talk_screen_test_method('drawCenter'), 'assistant_talk') !== false, 'the centre draws no talk');
}

function test_workspace_assistant_talk_screen_search_heading()
{
	$talk = ws_talk_side_search_hit(array('id' => 5, 'channel_id' => 7), array('id' => 7, 'kind' => 'assistant', 'assistant' => 'claude'));
	pg_assert_same('claude', $talk['assistant']);
	pg_assert_same(lang('Claude'), $talk['assistant_name']);

	$line = ws_talk_side_search_hit(array('id' => 6, 'channel_id' => 8), array('id' => 8, 'kind' => 'public', 'assistant' => ''));
	pg_assert_false(isset($line['assistant']), 'a channel\'s line stays a channel\'s');
	pg_assert_false(isset(ws_talk_side_search_hit(array('id' => 1), null)['assistant']));

	pg_assert_contains('ws_talk_side_search_hit(', pg_test_function_source('ws_message_search'));
	// Only the person reads a talk, so only their lines are found.
	pg_assert_contains('ws_can_read_channel($viewer', pg_test_function_source('ws_message_readable_rows'));
	pg_assert_contains('ws_message_readable_rows($viewer, ', pg_test_function_source('ws_message_search'));

	$search = workspace_assistant_talk_screen_test_method('search');
	pg_assert_contains("t('as_title')", $search, 'the heading "Assistants"');
	pg_assert_contains('hideOffcanvas(node, ', $search, 'the drawer keeps the page inert till it has closed');
	pg_assert_contains('self.openAssistant(message.assistant);', $search, 'a hit opens the talk in the column');
	pg_assert_same(lang('Assistants'), ws_talk_side_js_strings()['as_title']);
}

// The channel screen's open(), told from the task drawer's by its arguments.
function workspace_assistant_talk_screen_test_open()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');

	return preg_match('/\n        open: function \(channelId, messageId, eraId\) \{\n(.*?)\n        \},\n/s', $source, $match) ? $match[1] : '';
}

function test_workspace_assistant_talk_screen_opens_the_column()
{
	$workspace = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');
	$side = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_side.js');

	pg_assert_contains('column.open(null, false, key)', workspace_assistant_talk_screen_test_method('openAssistant'), 'one road to the column on an assistant');
	pg_assert_contains('window.pgAssistantPanel.open(item, false, row.key);', $side, 'a row of the list opens it');
	pg_assert_contains("document.addEventListener('pg-assistant-shown'", $side, 'and is marked while the column shows its talk');

	// ?assistant=<tag> and ?channel=<a talk's id>: the centre is what the
	// screen shows without them, the talk opens beside it.
	$start = workspace_assistant_talk_screen_test_method('start');
	pg_assert_contains('self.talkWith(target)', $start);
	pg_assert_contains('self.openAssistant(', $start);
	pg_assert_false(strpos($start, '!CFG.assistant_talk') !== false, 'the pinned channel or Today is drawn all the same');

	// The flow layer over a channel stays: the column goes into it.
	$panel = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_assistant_panel.js');
	pg_assert_contains('.ws-flow-layer:not(.hiding)', $panel);
	pg_assert_same(2, substr_count($workspace, 'window.pgAssistantPanel.place();'), 'as it opens and as it closes');
	pg_assert_false(strpos($workspace, 'onAssistant') !== false, 'the layer no longer closes for the talk');

	// Nothing of the centre's talk is left.
	foreach (array('showAssistant', 'bindAssistantButton', 'ws_assistant', 'pgAssistantTalk', "view = 'assistant'") as $gone) {
		pg_assert_false(strpos($workspace, $gone) !== false, $gone);
	}
	pg_assert_false(strpos((string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/css/backend.src.css'), '.ws-assistant-talk') !== false);
	pg_assert_same(array('as_title', 'as_ask', 'as_drop', 'as_left'), array_keys(ws_talk_side_js_strings()));

	$chats = strpos($side, "'ws-side-section ws-side-directs ws-side-chats'");
	$people = strpos($side, "'ws-side-run ws-side-people'");
	$group = strpos($side, "'ws-side-run ws-side-assistants'");
	$door = strpos($side, "'ws-channel-link ws-side-direct-door no-popover'");
	$visitors = strpos($side, "'ws-side-section ws-side-visitors'");
	pg_assert_true(($chats !== false) && ($people > $chats) && ($group > $people) && ($door > $people) && ($visitors > $group), 'the assistants stand in "Chats" under the people and their door, over "Site visitors"');
}

function test_workspace_assistant_talk_screen_column_and_its_place()
{
	// The Workspace screen draws the column and its toggle as every screen.
	$output = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/output.php');
	pg_assert_false(strpos($output, "'workspace.php')") !== false, 'the header makes no exception of the Workspace');
	pg_assert_false(function_exists('pg_assistant_panel_workspace_button'), 'no link in the toggle\'s place');

	$there = pg_assistant_panel_column(false, 'workspace.php');
	$elsewhere = pg_assistant_panel_column(false, 'view_orders.php');
	pg_assert_contains('data-pg-assistant-place="workspace"', $there, 'its lines carry the place Workspace');
	pg_assert_contains('data-pg-assistant-place=""', $elsewhere);
	pg_assert_false(strpos($there . $elsewhere, 'workspace.php?assistant') !== false, 'no "Open in Workspace"');

	// The one switch and its menu, on every screen that has the column.
	foreach (array($there, $elsewhere) as $column) {
		pg_assert_same(1, substr_count($column, 'data-pg-assistant-watch '), 'the eye button');
		pg_assert_contains('data-pg-assistant-picture>', $column);
		pg_assert_contains('data-pg-assistant-picture-unseen hidden>', $column, 'what an assistant without pictures gets');
	}
	pg_assert_same('', ws_talk_screen_view_of_request(array('screen_view' => 'Heading: x'), 'workspace'), 'the switch is off: nothing is taken');

	pg_assert_contains('pg_assistant_panel_place(', pg_test_function_source('pg_assistant_talk_send'));
	pg_assert_same('workspace', pg_assistant_panel_place('workspace'));
	pg_assert_same('panel', pg_assistant_panel_place('workspace.php'), 'any other text: the panel');
	pg_assert_contains('ws_talk_side_read(', pg_test_function_source('pg_assistant_talk_open'), 'shown, the talk is read');
	pg_assert_contains('ws_talk_side_read(', pg_test_function_source('pg_assistant_talk_sync'));
}

// Runs a function taken out of a script under Node and gives its answer.
function workspace_assistant_talk_screen_test_node($file, $name, $call)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/' . $file);

	if (!preg_match('/\n    function ' . $name . '\(.*?\n    \}\n/s', $source, $match)) {
		return null;
	}

	$path = tempnam(sys_get_temp_dir(), 'pg_js');
	file_put_contents($path, $match[0] . "\nconsole.log(JSON.stringify(" . $call . '));');
	$out = shell_exec('node ' . escapeshellarg($path) . ' 2>&1');
	unlink($path);

	return json_decode((string) $out, true);
}

function test_workspace_assistant_talk_screen_lines_of_one_column_stay_open()
{
	// The Workspace shows the same column as the other screens: a talk begun
	// on one of them is not folded away on the other. The Studio's is.
	$lines = '[{id:1,day:"a",origin:"panel",place:"Orders"},{id:2,day:"a",origin:"workspace",place:"Workspace"},{id:3,day:"a",origin:"",place:""},{id:4,day:"a",origin:"studio",place:"Studio"}]';
	$rows = workspace_assistant_talk_screen_test_node('pg_assistant_talk.js', 'rows', 'rows(' . $lines . ', "panel").map(function (row) { return row.fold ? "fold" : row.id; })');
	pg_assert_same(array(1, 2, 3, 'fold'), $rows);
}

function test_workspace_assistant_talk_screen_column_over_a_narrow_centre()
{
	// window, the root's left edge, the column, the open right panel, the
	// centre's least width: over the page only where the centre would fall
	// under it.
	$over = function ($call) {
		return workspace_assistant_talk_screen_test_node('workspace.js', 'columnOver', 'columnOver(' . $call . ')');
	};
	pg_assert_same(false, $over('1920, 260, 360, 416, 400'), 'room for all three');
	pg_assert_same(true, $over('1200, 260, 288, 352, 400'), 'a centre of 300: the column lies over the page');
	pg_assert_same(false, $over('1200, 260, 288, 0, 400'), 'no panel of the Workspace open: docked');
	pg_assert_same(false, $over('1308, 260, 288, 360, 400'), 'the least width itself is enough');
}
