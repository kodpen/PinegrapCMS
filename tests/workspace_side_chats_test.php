<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Workspace list's "Chats" section and its neighbours
 * (assets/js/workspace_side.js), run under Node: sideUnreadCount() is the
 * Unread filter's own count, assistants with a waiting answer included;
 * sideSections() which sections are drawn under which fold key, "Site
 * visitors" only with a conversation; sideFolds() which kept keys are read;
 * sideChatsSum() what a shut "Chats" heading carries. Then what the list
 * draws with them: the empty group's one line, the Channels heading's "+".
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

function workspace_side_chats_test_source($file = 'assets/js/workspace_side.js')
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
}

// One function of the script's top level, from its line to the closing
// brace at its own indent; '' when it is not found.
function workspace_side_chats_test_function($name)
{
	$source = workspace_side_chats_test_source();
	$start = strpos($source, "\n    function " . $name . '(');

	if ($start === false) {
		return '';
	}

	$end = strpos($source, "\n    }\n", (int) $start);

	return (string) substr($source, (int) $start, (int) $end - (int) $start) . "\n    }\n";
}

// Runs the pure helpers under Node on the steps given and answers what each
// gave; null when Node is not installed.
function workspace_side_chats_test_run($steps)
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	$script = "'use strict';\n";

	foreach (array('sideUnread', 'sideUnreadCount', 'sideSections', 'sideFolds', 'sideChatsSum') as $name) {
		$part = workspace_side_chats_test_function($name);
		pg_assert_true($part !== '', $name . ' is found in workspace_side.js');

		if ($part === '') {
			return array();
		}

		$script .= $part;
	}

	$script .= "var steps = " . json_encode($steps) . ";\n"
		. "console.log(JSON.stringify(steps.map(function (step) {\n"
		. "  if (step[0] === 'count') { return sideUnreadCount(step[1], step[2], step[3], step[4]); }\n"
		. "  if (step[0] === 'sections') { return sideSections(step[1]); }\n"
		. "  if (step[0] === 'folds') { return sideFolds(step[1]); }\n"
		. "  if (step[0] === 'sum') { return sideChatsSum(step[1], step[2]); }\n"
		. "  return null;\n"
		. "})));\n";

	$file = tempnam(sys_get_temp_dir(), 'pgwschats');
	file_put_contents($file, $script);
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);

	$printed = implode("\n", $out);
	pg_assert_same(0, $code, $printed);
	$answer = json_decode($printed, true);
	pg_assert_true(is_array($answer), 'Node printed JSON: ' . $printed);

	return is_array($answer) ? $answer : array();
}

// Unread's own count adds the assistants with a waiting answer to the
// channels, discussions and people holding something new; a muted channel's
// unread and a read row are not counted, nor a missing part.
function test_workspace_side_chats_unread_count()
{
	$channels = array(
		array('id' => 1, 'joined' => true, 'notify' => 'all', 'unread' => 2, 'notices' => 0),
		array('id' => 2, 'joined' => true, 'notify' => 'none', 'unread' => 5, 'notices' => 0),
		array('id' => 3, 'joined' => false, 'unread' => 0, 'notices' => 1),
		array('id' => 4, 'joined' => true, 'notify' => 'all', 'unread' => 0, 'notices' => 0),
	);
	$threads = array(array('id' => 9, 'unread' => 1, 'notices' => 0), array('id' => 10, 'unread' => 0, 'notices' => 0));
	$directs = array('unread' => 3, 'rows' => array(array('id' => 20, 'unread' => 3), array('id' => 21, 'unread' => 0)));
	$assistants = array('rows' => array(array('key' => 'pinegrap', 'unread' => true), array('key' => 'claude', 'unread' => false)));
	$answer = workspace_side_chats_test_run(array(
		array('count', $channels, $threads, $directs, $assistants),
		array('count', $channels, $threads, $directs, null),
		array('count', array(), array(), null, $assistants),
		array('count', array(), array(), null, array('rows' => array(array('key' => 'a', 'unread' => 1), array('key' => 'b', 'unread' => 1)))),
		array('count', array(), array(), null, null),
	));

	if ($answer === null) {
		return;
	}

	pg_assert_same(array(5, 4, 1, 2, 0), $answer);
}

// The sections under Channels and their fold keys: "Chats" (directs) holds
// the people, the door to Chat, the assistants and AI Chat; "Site visitors"
// (visitors) only while a visitor conversation exists. The talks-only list
// has no channels and no assistants. The keys threads and assistants are
// never a section's.
function test_workspace_side_chats_sections()
{
	$answer = workspace_side_chats_test_run(array(
		array('sections', array('talks' => false, 'directs' => true, 'door' => false, 'assistants' => 2, 'ai' => true, 'visitors' => 0)),
		array('sections', array('talks' => false, 'directs' => true, 'door' => false, 'assistants' => 0, 'ai' => false, 'visitors' => 3)),
		array('sections', array('talks' => false, 'directs' => false, 'door' => true, 'assistants' => 0, 'ai' => false, 'visitors' => 0)),
		array('sections', array('talks' => false, 'directs' => false, 'door' => false, 'assistants' => 1, 'ai' => false, 'visitors' => 0)),
		array('sections', array('talks' => false, 'directs' => false, 'door' => false, 'assistants' => 0, 'ai' => false, 'visitors' => 0)),
		array('sections', array('talks' => true, 'directs' => false, 'door' => true, 'assistants' => 2, 'ai' => false, 'visitors' => 1)),
		array('sections', array('talks' => true, 'directs' => false, 'door' => false, 'assistants' => 0, 'ai' => true, 'visitors' => 0)),
	));

	if ($answer === null) {
		return;
	}

	pg_assert_same(array(
		array('channels', 'directs'),
		array('channels', 'directs', 'visitors'),
		array('channels', 'directs'),
		array('channels', 'directs'),
		array('channels'),
		array('visitors'),
		array('directs'),
	), $answer);
}

// With Unread "Chats" is drawn only with something under or on its heading:
// direct messages on (the heading's "+"), an assistant whose answer waits
// (assistants counts those then), AI Chat while it is open. The door to the
// Chat switch and a closed AI Chat are not drawn there, so they alone drew
// a bare heading over nothing.
function test_workspace_side_chats_sections_with_unread()
{
	$answer = workspace_side_chats_test_run(array(
		array('sections', array('directs' => false, 'door' => true, 'assistants' => 0, 'ai' => false, 'visitors' => 0, 'unread' => true)),
		array('sections', array('directs' => false, 'door' => false, 'assistants' => 0, 'ai' => true, 'visitors' => 0, 'unread' => true)),
		array('sections', array('directs' => false, 'door' => false, 'assistants' => 0, 'ai' => true, 'aiOpen' => true, 'visitors' => 0, 'unread' => true)),
		array('sections', array('directs' => false, 'door' => true, 'assistants' => 1, 'ai' => true, 'visitors' => 0, 'unread' => true)),
		array('sections', array('directs' => true, 'door' => false, 'assistants' => 0, 'ai' => false, 'visitors' => 0, 'unread' => true)),
		array('sections', array('directs' => false, 'door' => true, 'assistants' => 0, 'ai' => true, 'visitors' => 2, 'unread' => true)),
	));

	if ($answer === null) {
		return;
	}

	pg_assert_same(array(
		array('channels'),
		array('channels'),
		array('channels', 'directs'),
		array('channels', 'directs'),
		array('channels', 'directs'),
		array('channels', 'visitors'),
	), $answer);
}

// The kept folds read only the sections' keys: a shut "My discussions"
// (threads) or "Assistants" (assistants) of before shuts nothing now.
function test_workspace_side_chats_fold_keys()
{
	$answer = workspace_side_chats_test_run(array(
		array('folds', array('threads' => 1, 'assistants' => 1)),
		array('folds', array('directs' => 1, 'assistants' => 1)),
		array('folds', array('channels' => 1, 'visitors' => 1, 'join' => 1)),
		array('folds', array()),
	));

	if ($answer === null) {
		return;
	}

	pg_assert_same(array(
		array('channels' => false, 'directs' => false, 'visitors' => false),
		array('channels' => false, 'directs' => true, 'visitors' => false),
		array('channels' => true, 'directs' => false, 'visitors' => true),
		array('channels' => false, 'directs' => false, 'visitors' => false),
	), $answer);
}

// Shut, "Chats" carries the unread direct messages' count, else a dot while
// an assistant's answer waits.
function test_workspace_side_chats_shut_sum()
{
	$waiting = array('rows' => array(array('key' => 'claude', 'unread' => true)));
	$answer = workspace_side_chats_test_run(array(
		array('sum', array('unread' => 4, 'rows' => array()), $waiting),
		array('sum', array('unread' => 0, 'rows' => array()), $waiting),
		array('sum', null, $waiting),
		array('sum', array('unread' => 0, 'rows' => array()), array('rows' => array(array('key' => 'a', 'unread' => false)))),
		array('sum', null, null),
	));

	if ($answer === null) {
		return;
	}

	pg_assert_same(array(
		array('unread' => 4, 'dot' => false),
		array('unread' => 0, 'dot' => true),
		array('unread' => 0, 'dot' => true),
		array('unread' => 0, 'dot' => false),
		array('unread' => 0, 'dot' => false),
	), $answer);
}

// What the list draws: one "Chats" heading with its two runs, AI Chat among
// the assistants and out of the chat's frame list; one quiet line in an
// empty group; the Channels heading's "+" with its menu; no "New group" row.
function test_workspace_side_chats_drawing()
{
	$side = workspace_side_chats_test_source();
	$chat = workspace_side_chats_test_source('assets/js/chat_backend.src.js');
	$words = ws_side_js_strings();

	pg_assert_contains("t('side_chats')", $side, 'one heading, "Chats"');
	pg_assert_false(strpos($side, "t('as_title')") !== false, 'no "Assistants" heading');
	pg_assert_false(strpos($side, "'section:assistants'") !== false);
	pg_assert_false(strpos($side, "closedParts.assistants") !== false, 'the assistants key is no longer read');
	pg_assert_contains("'ws-side-run", $side, 'people and assistants in runs');
	pg_assert_contains("ai: false", $side, 'the frame list leaves AI Chat to the list');
	pg_assert_contains('frame.ai !== false', $chat);
	pg_assert_contains('frame.rows', $chat, 'the frame says how many conversations it holds');
	pg_assert_contains("'ws-group-empty ws-group-empty-line'", $side);
	pg_assert_contains("t('side_group_none')", $side);
	pg_assert_false(strpos($side, "t('grp_empty')") !== false, 'no two-line help');
	pg_assert_false(strpos($side, "'ws-group-new") !== false, 'no "New group" row');
	pg_assert_contains("'section-add:channels'", $side, 'the Channels heading has its "+"');
	pg_assert_same('Chats', isset($words['side_chats']) ? $words['side_chats'] : '');
	pg_assert_same('No channels yet', isset($words['side_group_none']) ? $words['side_group_none'] : '');
}
