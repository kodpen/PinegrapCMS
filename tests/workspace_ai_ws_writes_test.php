<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Workspace writes Pinegrap AI proposes
 * (includes/workspace/ai_ws_writes.php): the permission each kind asks and
 * the words that ask for it, a task change's values turned into the task
 * functions' data, and the kinds of changes.php that carry them (a task
 * made, given to people, closed; a note changed in place).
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

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/scopes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_ws_writes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/agent_guide_hints.php');

// A task or a task note needs tasks:write, a note workspace:write; the
// refusal names what is missing, where it is granted and Claude's hint.
function test_ws_ai_ws_writes_scope_refusal_names_the_permission()
{
	pg_assert_same('', ws_ai_ws_writes_scope_refusal('task', array('tasks:write')), 'a task with tasks:write');
	pg_assert_same('', ws_ai_ws_writes_scope_refusal('task_note', array('tasks:write', 'workspace:write')), 'a task note with tasks:write');
	pg_assert_same('', ws_ai_ws_writes_scope_refusal('note', array('workspace:write')), 'a note with workspace:write');
	pg_assert_same('', ws_ai_ws_writes_scope_refusal('product', array()), 'a kind of the store is not asked here');

	$refused = ws_ai_ws_writes_scope_refusal('task', array('tasks:read', 'workspace:write'));
	pg_assert_contains('tasks:write', $refused, 'the missing write is named');
	pg_assert_contains('Site Settings > Assistants and agents', $refused, 'where it is granted');
	pg_assert_contains(pg_agent_guide_hint('insufficient_scope')['hint'], $refused, 'with the hint Claude gets');

	pg_assert_contains('workspace:write', ws_ai_ws_writes_scope_refusal('note', array('workspace:read', 'tasks:write')), 'reading notes is not writing them');
}

// Assistant keys are made with both writes, so a site set up as before
// keeps proposing tasks and notes.
function test_ws_ai_ws_writes_scopes_are_an_assistant_keys()
{
	$held = api_assistant_scopes(array(array('read' => 'tasks:read', 'write' => 'tasks:write'), array('read' => 'workspace:read', 'write' => 'workspace:write')));

	foreach (ws_ai_ws_writes_scopes() as $kind => $scope) {
		pg_assert_true(in_array($scope, $held, true), $kind . ': ' . $scope . ' is on an assistant key');
	}
}

// A change's values as the task functions take them: a channel is one id,
// people a list of ids, an empty date clears it, unknown names are dropped.
function test_ws_ai_ws_task_data_maps_the_values()
{
	$data = ws_ai_ws_task_data(array(
		'title'      => 'Call the supplier',
		'status'     => 'done',
		'assignees'  => array(7, 3),
		'channel_id' => array(12),
		'due_date'   => '',
		'start_date' => '2026-12-22',
		'other'      => 'x',
	));

	pg_assert_same('Call the supplier', $data['title'], 'title');
	pg_assert_same('done', $data['status'], 'status');
	pg_assert_same(array(7, 3), $data['assignees'], 'people as ids');
	pg_assert_same(12, $data['channel_id'], 'a channel is one id');
	pg_assert_same(null, $data['due_date'], 'an empty date clears it');
	pg_assert_same('2026-12-22', $data['start_date'], 'a date');
	pg_assert_false(array_key_exists('other', $data), 'an unknown name is dropped');
	pg_assert_same(array(), ws_ai_ws_task_data(array()), 'nothing sent, nothing set');
}

// The kinds that carry the writes: a task is made, changed (its people and
// its status, which closes it) and deleted into the bin, and a note changed
// in place.
function test_ws_ai_ws_writes_kinds_in_changes_php()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/changes.php');

	pg_assert_contains("'actions'  => array('update', 'create', 'delete'),\n            'required' => array('title'),", $source, 'a task is made, changed and deleted, a new one with its title');
	pg_assert_contains("'assignees'   => array('ids', 'person', lang('Assigned to'), '__assignees'),", $source, 'a task is given to people');
	pg_assert_contains("'channel_id' => array('ids', 'channel', lang('Channel'), ''),", $source, 'a new task stands in a channel');
	pg_assert_contains("'actions'  => array('create', 'update'),", $source, 'a note is changed in place');
	pg_assert_contains('$done = ws_task_delete($viewer, $task);', $source, 'a deleted task goes into the bin');
	pg_assert_contains("'person' => 'user'", $source, 'people are checked against the user table');
}

// A note change writes only the fields sent; a change in place names the
// note, a new one does not.
function test_ws_ai_ws_note_data_names_the_note_only_in_place()
{
	pg_assert_same(array('body' => 'All of it'), ws_ai_ws_note_data('create', array(), array('body' => 'All of it')), 'a new note');
	pg_assert_same(array('title' => 'Renamed', 'note_id' => 9), ws_ai_ws_note_data('update', array('id' => 9), array('title' => 'Renamed')), 'a rename keeps the text');
	pg_assert_same(array('title' => 'T', 'body' => 'B', 'note_id' => 4), ws_ai_ws_note_data('update', array('id' => 4), array('title' => 'T', 'body' => 'B', 'pinned' => true)), 'pinning is not an assistant\'s');
}

// The model is told how a task is closed and given to people, and that a
// note change replaces its whole text; other kinds get nothing more.
function test_ws_ai_ws_writes_guide_says_how()
{
	pg_assert_contains('status done', ws_ai_ws_writes_guide('task'), 'closing a task');
	pg_assert_contains('assignees is the whole list', ws_ai_ws_writes_guide('task'), 'the people on it');
	pg_assert_contains('whole new text', ws_ai_ws_writes_guide('note'), 'a note in place');
	pg_assert_same('', ws_ai_ws_writes_guide('product'), 'another kind');
}
