<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Memory screen (includes/workspace/channel_memory_panel.php,
 * assets/js/workspace_memory.js) that need no database: which tabs a person
 * has, that each tab lists its own memory alone, reading without writing, a
 * refusal in words, a record changed or gone while its drawer was open, who
 * wrote a row last and its mark "New".
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function workspace_memory_screen_test_row($id, $changes = array())
{
	return $changes + array('id' => $id, 'channel_id' => 0, 'user_id' => 0, 'title' => 'Record ' . $id, 'project' => '', 'text' => 'Text', 'tags' => '', 'pinned' => 0, 'expires_at' => 0,
		'author_kind' => 'user', 'author_id' => 1, 'updated_by_kind' => 'user', 'updated_by_id' => 1, 'written_via' => '', 'created_at' => 1000, 'updated_at' => 1000);
}

function workspace_memory_screen_test_run($role, $case)
{
	$case += array('viewer' => array('id' => 7, 'role' => $role, 'member' => true), 'rows' => array(
		1 => workspace_memory_screen_test_row(1),
		2 => workspace_memory_screen_test_row(2, array('channel_id' => 5)),
		3 => workspace_memory_screen_test_row(3, array('user_id' => 7, 'title' => 'My own')),
		4 => workspace_memory_screen_test_row(4, array('user_id' => 8, 'title' => 'Somebody else\'s')),
	));

	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/memory_screen_run.php') . ' ' . escapeshellarg(json_encode($case)) . ' 2>&1', $out);
	$result = json_decode(implode("\n", $out), true);
	pg_assert_true(is_array($result), 'the request was played: ' . implode("\n", $out));

	return $result;
}

function workspace_memory_screen_test_ids($result)
{
	$ids = array();

	foreach ($result['answer']['data']['part']['groups'] as $group) {
		$ids = array_merge($ids, array_column($group['entries'], 'id'));
	}

	return $ids;
}

function test_workspace_memory_screen_tabs_and_their_records()
{
	$general = workspace_memory_screen_test_run(3, array('request' => array('general' => 1)));
	pg_assert_same(array('general', 'person'), $general['answer']['data']['tabs'], 'outside a channel');
	pg_assert_same(array(1), workspace_memory_screen_test_ids($general), 'nobody\'s own record in the general list');
	pg_assert_false($general['answer']['data']['part']['can_post'], 'a member reads it');
	pg_assert_true($general['answer']['data']['part']['read_only'] !== '', 'and is told who writes it');

	$channel = workspace_memory_screen_test_run(3, array('request' => array('channel_id' => 5)));
	pg_assert_same(array('general', 'channel', 'person'), $channel['answer']['data']['tabs'], 'from a channel');
	pg_assert_same(array(2), workspace_memory_screen_test_ids($channel));

	// Even an administrator, naming somebody, gets their own alone.
	foreach (array(0, 1, 2, 3) as $role) {
		$mine = workspace_memory_screen_test_run($role, array('request' => array('mine' => 1, 'user_id' => 8, 'channel_id' => 5)));
		pg_assert_same(array(3), workspace_memory_screen_test_ids($mine), 'role ' . $role . ' lists their own');
		pg_assert_true($mine['answer']['data']['part']['can_post']);
	}

	$shared = workspace_memory_screen_test_run(0, array('shared' => true, 'request' => array('channel_id' => 5)));
	pg_assert_same(array('channel'), $shared['answer']['data']['tabs'], 'a channel a guest reads shows its own memory alone');
}

function test_workspace_memory_screen_without_assistants()
{
	$general = workspace_memory_screen_test_run(3, array('assistants' => false, 'request' => array('general' => 1)));
	pg_assert_same('error', $general['answer']['status']);
	pg_assert_true($general['answer']['message'] !== '', 'refused in words');

	$channel = workspace_memory_screen_test_run(3, array('assistants' => false, 'request' => array('channel_id' => 5)));
	pg_assert_same(array('channel', 'person'), $channel['answer']['data']['tabs']);
}

function test_workspace_memory_screen_save_by_role()
{
	$new = array('general' => 1, 'title' => 'New', 'text' => 'x');

	foreach (array(0, 1, 2) as $role) {
		$saved = workspace_memory_screen_test_run($role, array('action' => 'save', 'request' => $new));
		pg_assert_true((bool) preg_grep('/^INSERT INTO ws_channel_memory/', $saved['writes']), 'role ' . $role . ' writes the general memory');
	}

	$member = workspace_memory_screen_test_run(3, array('action' => 'save', 'request' => $new));
	pg_assert_same(array('error', array()), array($member['answer']['status'], $member['writes']), 'a member does not');

	$mine = workspace_memory_screen_test_run(3, array('action' => 'save', 'request' => array('mine' => 1, 'user_id' => 8) + $new));
	pg_assert_contains("user_id = '7'", implode(' ', $mine['writes']), 'their own is written under their own id');

	// Somebody else's record is answered as one that is not there.
	$other = workspace_memory_screen_test_run(0, array('action' => 'save', 'request' => array('mine' => 1, 'id' => 4, 'title' => 'x')));
	$none = workspace_memory_screen_test_run(0, array('action' => 'save', 'request' => array('mine' => 1, 'id' => 99, 'title' => 'x')));
	pg_assert_same($none, $other);
	pg_assert_same(array('memory_gone', array()), array($other['answer']['code'], $other['writes']));
}

// Two people correct the same record: the second is told, nothing is
// written over, and the record as it stands comes along.
function test_workspace_memory_screen_record_changed_meanwhile()
{
	$opened = workspace_memory_screen_test_row(1);
	$now = workspace_memory_screen_test_row(1, array('title' => 'Theirs', 'updated_by_id' => 9));
	$request = array('general' => 1, 'id' => 1, 'title' => 'Mine', 'text' => 'Text');

	$second = workspace_memory_screen_test_run(2, array('action' => 'save', 'opened' => $opened, 'rows' => array(1 => $now), 'request' => $request));
	pg_assert_same('memory_changed', $second['answer']['code'] ?? '', 'changed within the same second too');
	pg_assert_same('Theirs', $second['answer']['entry']['title']);
	pg_assert_contains('Person 9', $second['answer']['message'], 'who changed it');
	pg_assert_same(array(), $second['writes']);

	$again = workspace_memory_screen_test_run(2, array('action' => 'save', 'opened' => $now, 'rows' => array(1 => $now), 'request' => $request));
	pg_assert_same('success', $again['answer']['status'], 'saved again over the version now seen');
	pg_assert_true((bool) preg_grep('/^UPDATE ws_channel_memory/', $again['writes']));

	// The same correction made by both is no conflict.
	$same = workspace_memory_screen_test_run(2, array('action' => 'save', 'opened' => $opened, 'rows' => array(1 => $now), 'request' => array('title' => 'Theirs') + $request));
	pg_assert_same('success', $same['answer']['status']);
}

function test_workspace_memory_screen_row_says_who_wrote_it()
{
	$rows = array(
		1 => workspace_memory_screen_test_row(1, array('written_via' => 'claude', 'updated_at' => time() - 60)),
		2 => workspace_memory_screen_test_row(2, array('written_via' => 'pinegrap_ai', 'updated_at' => time() - 8 * 86400)),
		3 => workspace_memory_screen_test_row(3, array('updated_at' => time() - 60)),
		4 => workspace_memory_screen_test_row(4, array('updated_by_kind' => 'app', 'updated_by_id' => 3, 'updated_at' => time() - 60)),
	);
	$list = workspace_memory_screen_test_run(0, array('rows' => $rows, 'request' => array('general' => 1)));
	$entries = array_column($list['answer']['data']['part']['groups'][0]['entries'], null, 'id');

	pg_assert_same(array(true, false, false, false), array($entries[1]['new'], $entries[2]['new'], $entries[3]['new'], $entries[4]['new']), 'New: an assistant wrote it, this week');
	pg_assert_same(array('Claude', 'Pinegrap AI', null), array($entries[1]['via']['name'], $entries[2]['via']['name'], $entries[3]['via']));
	pg_assert_same(array(true, 'App 3'), array($entries[4]['writer']['app'], $entries[4]['writer']['name']));
	pg_assert_false(isset($entries[1]['writer']['avatar']), 'letters are drawn, not sent as a picture');
}

// The drawer keeps what was typed at any refusal: its handler says the line
// and frees Save, and closes nothing.
function test_workspace_memory_screen_drawer_keeps_what_was_typed()
{
	$script = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_memory.js');
	$start = (int) strpos($script, 'var line = (problem && problem.field && errors[problem.field]) ? errors[problem.field] : error;');
	$refused = substr($script, $start, (int) strpos($script, "line.scrollIntoView", $start) - $start);

	pg_assert_true($start > 0, 'a refusal is said under its field');
	pg_assert_contains('save.disabled = false;', $refused);
	pg_assert_contains('merge(problem.entry);', $refused, 'a changed record is laid beside what was typed');
	pg_assert_false((bool) preg_match('/close\(|\.value = |list\(/', $refused), 'nothing typed is dropped');
	pg_assert_contains('error.entry = (json && json.entry) ? json.entry : null;', (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace.js'));
}
