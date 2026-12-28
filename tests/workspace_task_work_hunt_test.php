<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what happens inside a Workspace task while it is worked on
 * (includes/workspace/task_work.php): its notes as the drawer lists them,
 * an item added to its own checklist, the channel checklist it carries as
 * the drawer shows it, and that list moving into the task when its message
 * is deleted. Each case runs in a PHP process of its own on a fake db layer.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Runs one case in a PHP process of its own: the workspace text helpers and
// task_work.php loaded on fake db and workspace functions. The case's code
// echoes its result as JSON. Null when PHP cannot be started again.
function workspace_task_work_hunt_run($case)
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgtaskwork');

	if ($file === false) {
		return null;
	}

	$script = <<<'PHP'
define('PG_FUNCTIONS_DIR', $argv[1]);
define('OUTPUT_PATH', '/');
define('OUTPUT_SOFTWARE_DIRECTORY', 'pinegrap');

$GLOBALS['sql'] = array();
$GLOBALS['notes'] = array();
$GLOBALS['task'] = array();
$GLOBALS['message'] = null;
$GLOBALS['updated'] = null;
$GLOBALS['past'] = false;

function lang($text) { return is_array($text) ? $text['string'] : $text; }
function e($value) { return addslashes((string) $value); }
function pg_schema_has($table, $column = '') { return true; }
function db($sql) { $GLOBALS['sql'][] = $sql; return true; }
function db_item($sql) { return null; }
function db_value($sql) { $GLOBALS['locks'][] = (strpos($sql, 'RELEASE_LOCK(') !== false) ? 'back' : 'taken'; if ((end($GLOBALS['locks']) === 'taken') && isset($GLOBALS['meanwhile'])) { $GLOBALS['task'] = $GLOBALS['meanwhile']; } return 1; }
function db_values($sql) { return (strpos($sql, 'checklist_message_id') !== false) ? array((int) $GLOBALS['task']['id']) : array(); }
function db_items($sql)
{
	if (strpos($sql, 'FROM ws_task_notes') === false) {
		return array();
	}

	// The notes table, read as the query asks: oldest or newest first, at most LIMIT.
	$rows = $GLOBALS['notes'];

	if (preg_match('/ORDER BY created_at DESC/', $sql)) {
		$rows = array_reverse($rows);
	}

	preg_match('/LIMIT (\d+)/', $sql, $limit);

	return array_slice($rows, 0, isset($limit[1]) ? (int) $limit[1] : count($rows));
}
function ws_task($id) { return $GLOBALS['task']; }
function ws_task_update($viewer, $task, $data) { $GLOBALS['updated'] = $data; return array('ok' => true, 'error' => ''); }
function ws_task_update_check($viewer, $task, $data) { return array('ok' => true, 'error' => '', 'field' => ''); }
function ws_can_edit_task($viewer, $task) { return true; }
function ws_can_see_task($viewer, $task) { return true; }
function ws_message($id) { return $GLOBALS['message']; }
function ws_message_in_past($message) { return $GLOBALS['past']; }
function ws_subtask_ticks($ticks, $items) { return $ticks; }
function ws_subtask_items_of($task) { return array(); }
function ws_channel($id) { return array('id' => (int) $id, 'name' => 'support', 'kind' => 'public'); }
function ws_can_read_channel($viewer, $channel) { return true; }
function ws_can_post_channel($viewer, $channel) { return true; }
function ws_person_name($id) { return 'Person ' . (int) $id; }
function ws_app_sender($id) { return array('id' => 0, 'name' => 'Application ' . (int) $id, 'avatar' => ''); }
function ws_guest_sender($id) { return array('id' => 0, 'guest_id' => (int) $id, 'name' => 'Guest ' . (int) $id, 'avatar' => ''); }
function ws_people($ids) { $out = array(); foreach ($ids as $id) { $out[(int) $id] = array('id' => (int) $id, 'name' => 'Person ' . (int) $id, 'avatar' => ''); } return $out; }
function ws_time_label($time) { return (string) $time; }
function ws_message_via_names($rows) { return array(); }
function ws_tokens($body) { return array(); }
function ws_refs_resolve($viewer, $tokens) { return array(); }
function ws_code_fence_open($line) { return preg_match('/^\s*```\s*([A-Za-z0-9_+#.-]{0,20})\s*$/u', (string) $line, $m) ? $m[1] : null; }
function ws_code_fence_close($line) { return (bool) preg_match('/^\s*```\s*$/', (string) $line); }
function ws_render_body($body, $refs, $checks = null, $can_check = false, $calc = null, $item_tasks = null, $note = false) { return ($can_check ? '[can-check]' : '[read-only]') . $body; }

require PG_FUNCTIONS_DIR . '/includes/workspace/interact.php';
require PG_FUNCTIONS_DIR . '/includes/workspace/task_work.php';

$viewer = array('id' => 7, 'role' => 3);
$case = $argv[2];

if ($case === 'notes_newest') {
	for ($i = 1; $i <= 520; $i++) {
		$GLOBALS['notes'][] = array('id' => $i, 'task_id' => 1, 'sender_kind' => 'user', 'sender_id' => 7, 'body' => 'Note ' . $i,
			'created_at' => 1000 + $i, 'edited_at' => 0, 'deleted_at' => 0);
	}

	$ids = array();

	foreach (ws_task_notes($viewer, array('id' => 1)) as $note) {
		$ids[] = $note['id'];
	}

	echo json_encode(array('count' => count($ids), 'first' => $ids[0], 'last' => end($ids)));
} elseif ($case === 'item_add_after_open_code') {
	$task = $GLOBALS['task'] = array('id' => 1, 'description' => "Run this:\n```\nphp tools/test.php");
	$result = ws_task_item_add($viewer, $task, 'Check the output');
	$items = ws_checklist_items($GLOBALS['updated']['description'] ?? '');

	echo json_encode(array('ok' => $result['ok'], 'items' => array_column($items, 'text'), 'description' => $GLOBALS['updated']['description'] ?? ''));
} elseif ($case === 'item_add_at_once') {
	// While this one waited, another item went in.
	$GLOBALS['meanwhile'] = array('id' => 1, 'description' => '- [ ] Of a colleague');
	$result = ws_task_item_add($viewer, array('id' => 1, 'description' => ''), 'Mine');

	echo json_encode(array('ok' => $result['ok'], 'description' => $GLOBALS['updated']['description'] ?? '', 'locks' => $GLOBALS['locks'] ?? array()));
} elseif (($case === 'detail_guest_author') || ($case === 'detail_past_message')) {
	$GLOBALS['past'] = ($case === 'detail_past_message');
	$GLOBALS['message'] = array('id' => 40, 'channel_id' => 3, 'sender_kind' => ($case === 'detail_guest_author') ? 'guest' : 'user', 'sender_id' => 12,
		'deleted_at' => 0, 'body' => "Before the visit:\n- [ ] Bring the form\n- [x] Call ahead");
	$detail = ws_task_checklist_detail($viewer, array('id' => 1, 'description' => '', 'checklist_message_id' => 40, 'items_total' => 2, 'items_done' => 1), true);

	echo json_encode(array('author' => $detail['message']['author'], 'html' => $detail['message']['html']));
} elseif (($case === 'detach_moves_updated_at') || ($case === 'detach_full_description')) {
	$description = ($case === 'detach_full_description') ? str_repeat('a', 7970) : 'Visit the customer.';
	$GLOBALS['task'] = array('id' => 1, 'description' => $description, 'checklist_message_id' => 0, 'items_total' => 2, 'items_done' => 1);
	$message = array('id' => 40, 'channel_id' => 3, 'sender_kind' => 'user', 'sender_id' => 12, 'deleted_at' => 0,
		'body' => "- [ ] Bring the form\n- [x] Call ahead\n- [ ] Take the spare parts with you");

	ws_checklist_tasks_detach($message);

	$update = '';

	foreach ($GLOBALS['sql'] as $sql) {
		if (strpos($sql, 'SET description') !== false) {
			$update = $sql;
		}
	}

	preg_match("/SET description = '(.*?)', checklist_message_id/s", $update, $match);
	$written = stripslashes($match[1] ?? '');

	echo json_encode(array('update' => $update, 'items' => array_column(ws_checklist_items($written), 'text'), 'length' => mb_strlen($written)));
}
PHP;

	file_put_contents($file, "<?php\n" . $script);
	$output = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' ' . escapeshellarg(PG_FUNCTIONS_DIR) . ' ' . escapeshellarg($case) . ' 2>&1', $output);
	@unlink($file);

	$result = json_decode(implode("\n", $output), true);

	return is_array($result) ? $result : array('error' => implode("\n", $output));
}

// More than 500 notes: the drawer lists the newest 500, oldest first, so a
// note just written shows.
function test_workspace_task_work_notes_show_the_newest()
{
	$result = workspace_task_work_hunt_run('notes_newest');

	if ($result === null) {
		return;
	}

	pg_assert_same(500, $result['count'] ?? null, (string) ($result['error'] ?? ''));
	pg_assert_same(21, $result['first'], 'the oldest of the newest 500 comes first');
	pg_assert_same(520, $result['last'], 'the note just written is listed');
}

// A description that ends in a block of code left open: the new item is put
// after the block, where it is read as an item, not inside it as code.
function test_workspace_task_work_item_added_after_open_code_block()
{
	$result = workspace_task_work_hunt_run('item_add_after_open_code');

	if ($result === null) {
		return;
	}

	pg_assert_same(true, $result['ok'] ?? null, (string) ($result['error'] ?? ''));
	pg_assert_same(array('Check the output'), $result['items'], $result['description']);
	pg_assert_true(strpos($result['description'], "php tools/test.php\n```") !== false, 'the code keeps its lines');
}

// Two items added to one task at the same moment are both kept.
function test_workspace_task_work_two_items_added_at_once()
{
	$result = workspace_task_work_hunt_run('item_add_at_once');

	if ($result === null) {
		return;
	}

	pg_assert_same(array(true, "- [ ] Of a colleague\n- [ ] Mine"), array($result['ok'] ?? null, $result['description']));
	pg_assert_same(array('taken', 'back'), $result['locks']);
}

// A checklist a guest wrote in a guest room is shown by the guest's name.
function test_workspace_task_work_detail_names_a_guest_author()
{
	$result = workspace_task_work_hunt_run('detail_guest_author');

	if ($result === null) {
		return;
	}

	pg_assert_same('Guest 12', $result['author'] ?? null, (string) ($result['error'] ?? ''));
}

// A list in an earlier version of the conversation cannot be ticked
// (ws_check_check()), so the drawer draws it without tick boxes.
function test_workspace_task_work_detail_past_message_is_read_only()
{
	$result = workspace_task_work_hunt_run('detail_past_message');

	if ($result === null) {
		return;
	}

	pg_assert_same(0, strpos((string) ($result['html'] ?? ''), '[read-only]'), (string) ($result['error'] ?? $result['html']));
}

// The deleted message's list written into the task moves the task's
// updated_at, so the task list's updated_since and open screens see it.
function test_workspace_task_work_detach_moves_updated_at()
{
	$result = workspace_task_work_hunt_run('detach_moves_updated_at');

	if ($result === null) {
		return;
	}

	pg_assert_true(strpos((string) ($result['update'] ?? ''), 'updated_at') !== false, (string) ($result['error'] ?? $result['update']));
	pg_assert_same(array('Bring the form', 'Call ahead', 'Take the spare parts with you'), $result['items']);
}

// A description with little room left takes the whole items that fit, never
// an item cut in the middle of its words.
function test_workspace_task_work_detach_keeps_whole_items()
{
	$result = workspace_task_work_hunt_run('detach_full_description');

	if ($result === null) {
		return;
	}

	pg_assert_same(array('Bring the form'), $result['items'] ?? null, (string) ($result['error'] ?? ''));
	pg_assert_true($result['length'] <= 8000, 'the description stays within 8,000 characters');
}

// An item two calls make a task of at the same moment is made one: what was
// made while the second waited is read after the wait.
function test_workspace_task_work_item_made_a_task_once()
{
	$source = '
define("PG_FUNCTIONS_DIR", sys_get_temp_dir() . "/pg-none");
$made = false; $out = array(); $locks = array();
function e($text) { return addslashes($text); }
function db($sql) { return true; }
function db_value($sql) { $GLOBALS["locks"][] = (strpos($sql, "RELEASE_LOCK(") !== false) ? "back" : "taken"; if (end($GLOBALS["locks"]) === "taken") { $GLOBALS["made"] = true; } return 1; }
function ws_task($id) { return array("id" => $id); }
function pg_test_check() { return $GLOBALS["made"] ? array("ok" => false, "error" => "made", "data" => array()) : array("ok" => true, "error" => "", "data" => array(), "parsed" => array()); }
function ws_subtask_check($viewer, $task, $item) { return pg_test_check(); }
function ws_checklist_item_task_check($viewer, $message, $item) { return pg_test_check(); }
function ws_task_create($viewer, $data) { return array("ok" => false, "error" => "a second one", "task_id" => 0); }
';

	foreach (array('ws_checklist_in_turn', 'ws_subtask_create', 'ws_checklist_item_task') as $name) {
		$source .= str_replace("require_once(PG_FUNCTIONS_DIR . '/includes/workspace/task_work.php');", '', (string) pg_test_function_source($name)) . "\n";
	}

	$out = pg_test_php_run($source . '
foreach (array("ws_subtask_create", "ws_checklist_item_task") as $make) { $made = false; $out[] = $make(array("id" => 1), array("id" => 5), 0)["error"]; }
echo json_encode(array($out, $locks));');

	if ($out === null) {
		return;
	}

	pg_assert_same(array(array('made', 'made'), array('taken', 'back', 'taken', 'back')), $out);
}
