<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what My Tasks keeps current on its own screen
 * (startTasks() in assets/js/workspace.js, assets/js/workspace_my_tasks.js):
 * the Workspace list's count of tasks due today or before follows every
 * reading of the list or the board, and a title cut at the row's end can
 * still be read whole.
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

// The body of a top-level function of a Workspace script, or ''.
function workspace_my_tasks_screen_test_function($file, $signature)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/' . $file);

	if (!preg_match('/\n    function ' . preg_quote($signature, '/') . ' \{\n(.*?)\n    \}\n/s', $source, $match)) {
		return '';
	}

	return $match[1];
}

function test_workspace_my_tasks_screen_ws_tasks_answers_the_due_count()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/actions.php');

	pg_assert_true((bool) preg_match("/case 'ws_tasks':(.*?)case 'ws_board':/s", $source, $match), 'the ws_tasks case is found');
	pg_assert_contains("'tasks_due'      => ws_tasks_due_counts((int) \$viewer['id'], ws_task_reader_today())['due']", $match[1], 'the count the side list and ws_sync use');
}

function test_workspace_my_tasks_screen_hands_the_count_to_the_side_list()
{
	$body = workspace_my_tasks_screen_test_function('workspace.js', 'startTasks(root)');

	pg_assert_true($body !== '', 'startTasks() is found');

	// Each reading of ws_tasks, from its own start to the next one's: the
	// list, a task that left "Deleted tasks", the board.
	$starts = array(
		'the list' => "api('ws_tasks', Object.assign({}, state, { after: after })).then(function (data) {",
		'Deleted tasks' => "api('ws_tasks', Object.assign({}, state, { scope: 'mine' })).then(function (data) {",
		'the board' => "api('ws_tasks', Object.assign({}, state, { layout: 'board', rows: boardOpen.rows })).then(function (data) {",
	);

	pg_assert_same(count($starts), substr_count($body, "api('ws_tasks',"), 'every reading is named here');

	foreach ($starts as $reading => $start) {
		$from = strpos($body, $start);
		pg_assert_true($from !== false, $reading . ': the reading is found');

		$part = substr($body, (int) $from, 1600);
		$end = strpos($part, '}).catch(', 1);
		$next = strpos($part, "api('ws_tasks',", 1);
		$stops = array_filter(array($end, $next, strpos($part, 'return data.board;')));
		$part = substr($part, 0, empty($stops) ? 1600 : min($stops));

		pg_assert_contains('sideDue(data);', $part, $reading . ' passes the count on');
	}

	pg_assert_contains('window.PGWsSide.due(data.tasks_due)', $body);

	$side = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_side.js');

	pg_assert_true((bool) preg_match('/\n        due: function \(count\) \{\n(.*?)\n        \},\n/s', $side, $match), 'PGWsSide.due() is found');
	pg_assert_contains('state.data.tasks_due = count;', $match[1]);
	pg_assert_contains('draw();', $match[1], 'the list is drawn again when the count changed');
}

function test_workspace_my_tasks_screen_row_title_is_readable_whole()
{
	$body = workspace_my_tasks_screen_test_function('workspace_my_tasks.js', 'row(task, h, onChange)');

	pg_assert_true($body !== '', 'row() is found');
	pg_assert_contains('name.title = task.title;', $body, 'the title cut by the ellipsis shows whole on hover');
}

// The group "With a notification": over the list and the board, drawn only
// when it holds a task, folded as the date groups are and open at first.
function test_workspace_my_tasks_screen_noticed_group_only_with_a_task()
{
	$body = workspace_my_tasks_screen_test_function('workspace_my_tasks.js', 'noticed(pane, tasks, h, onChange)');

	pg_assert_true($body !== '', 'noticed() is found');
	pg_assert_contains('pane.hidden = !(tasks && tasks.length);', $body, 'no heading and no text when empty');
	pg_assert_contains("group('noticed', h.t('mt_noticed'), tasks, h, onChange, !!readFolded().noticed)", $body, 'unfolded until the reader folds it');

	$start = workspace_my_tasks_screen_test_function('workspace.js', 'startTasks(root)');

	pg_assert_contains("root.appendChild(noticePane);\n        root.appendChild(list);", $start, 'over the list card, so over "Add a task…" and the first date group');
	pg_assert_same(2, substr_count($start, 'drawNoticed(data);'), 'in List and in Board alike');
	pg_assert_same(2, substr_count($start, 'agentNames(data);'), 'a noticed row names its agent channel over the Board too');
}

// Opened means the server answered: a task that failed to open keeps its dot
// and its row, whose notification is still unread.
function test_workspace_my_tasks_screen_read_after_the_answer()
{
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace.js'));

	pg_assert_same(1, preg_match("/api\('ws_task_get', \{ task_id: taskId \}\)\.then\(function \(data\) \{\n(.*?)\n                \}\)\.catch\(fail\);/s", $source, $match), 'the drawer\'s opening is found');
	pg_assert_contains('window.PGWsMyTasks.read(taskId);', $match[1] ?? '', 'read once the task came');
	pg_assert_same(1, substr_count($source, 'PGWsMyTasks.read(taskId)'), 'and nowhere before');
}

function test_workspace_my_tasks_screen_row_carries_the_unread_dot()
{
	$body = workspace_my_tasks_screen_test_function('workspace_my_tasks.js', 'row(task, h, onChange)');

	pg_assert_contains("(notice ? ' is-noticed' : '')", $body, 'a heavier title');
	pg_assert_contains("head.appendChild(noticeDot(h, h.t('mt_notices', notice), 'ws-mt-dot'));", $body, 'after the title, named with its lines');
	pg_assert_false(strpos($body, 'read(task.id)') !== false, 'its dots go when the drawer has the task, not at the press');

	$read = workspace_my_tasks_screen_test_function('workspace_my_tasks.js', 'read(taskId)');

	pg_assert_contains("node.closest('[data-ws-due-group=\"noticed\"]')", $read, 'its row leaves the group');
	pg_assert_contains("pane.hidden = true;", $read, 'the group goes with its last row');
	pg_assert_contains("'[data-ws-cb-card=\"task:' + id + '\"] .pg-unread-dot'", $read, 'and the Board card\'s dot');
	pg_assert_contains("var dot = k.el('span', 'pg-unread-dot ws-cb-dot');", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_board_channel.js'), 'a Board card carries the dot after its title');
}

function test_workspace_my_tasks_screen_flow_row_carries_the_unread_dot()
{
	$flow = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow.js');

	pg_assert_true((bool) preg_match('/\n    function flowRow\(flow\) \{\n(.*?)\n    \}\n/s', $flow, $match), 'flowRow() is found');
	pg_assert_contains("var dot = el('span', 'pg-unread-dot wsf-flow-dot');", $match[1]);
	pg_assert_contains("dot.title = t('fl_notices', flow.notice);", $match[1]);
	pg_assert_contains("item.notice = 0;", $flow, 'opened, its row loses the dot');
}
