<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Undo of a card of many tasks that is cut off in the middle
 * (ws_bulk_work_undo(), ws_bulk_work_undo_release() in
 * includes/workspace/bulk_work.php): what was put back is kept row by row,
 * and the rest can be undone afterwards (helpers/bulk_undo_run.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// A card that renamed three tasks, taken by an Undo that began at $at.
function pg_test_bulk_undo_file($at)
{
	$file = tempnam(sys_get_temp_dir(), 'pgundo');
	$pdo = new PDO('sqlite:' . $file);
	$pdo->exec("CREATE TABLE task (id INTEGER PRIMARY KEY, title TEXT, written INT DEFAULT 0);
		CREATE TABLE touched (id INT);
		CREATE TABLE ws_ai_changes (id INTEGER PRIMARY KEY, message_id INT, record_type TEXT, action TEXT, status TEXT, fields TEXT, snapshot TEXT, undone_by INT, undone_at INT)");
	$spec = array('type' => 'task', 'action' => 'update', 'rows' => array());
	$state = array('ids' => array(), 'rows' => array(), 'undo' => array());

	for ($id = 1; $id <= 3; $id++) {
		$pdo->exec("INSERT INTO task (id, title) VALUES ($id, 'New $id')");
		$spec['rows'][$id] = array('id' => $id, 'fields' => array());
		$state['rows'][$id] = array('done', '');
		$state['undo'][$id] = array('id' => $id, 'before' => array('title' => 'Old ' . $id), 'after' => array('title' => 'New ' . $id));
	}

	$pdo->prepare("INSERT INTO ws_ai_changes VALUES (1, 5, 'task', 'bulk', 'undone', ?, ?, 7, ?)")->execute(array(json_encode($spec), json_encode($state), $at));

	return $file;
}

function pg_test_bulk_undo_run($file, $does, $dies = 0)
{
	$said = (string) shell_exec(implode(' ', array_map('escapeshellarg', array(PHP_BINARY, __DIR__ . '/helpers/bulk_undo_run.php', $file, $does, (string) $dies))) . ' 2>&1');
	$pdo = new PDO('sqlite:' . $file);
	$row = $pdo->query('SELECT * FROM ws_ai_changes')->fetch(PDO::FETCH_ASSOC);

	return array('said' => json_decode($said, true), 'raw' => $said, 'status' => $row['status'], 'by' => (int) $row['undone_by'], 'state' => json_decode($row['snapshot'], true),
		'tasks' => $pdo->query('SELECT title FROM task ORDER BY id')->fetchAll(PDO::FETCH_COLUMN), 'written' => (int) $pdo->query('SELECT SUM(written) FROM task')->fetchColumn());
}

function test_ws_bulk_undo_cut_off_is_finished_afterwards()
{
	$now = 1800000000;
	$file = pg_test_bulk_undo_file($now - 700);

	// The last row goes back first; the process ends at the second.
	$cut = pg_test_bulk_undo_run($file, 'undo', 2);
	pg_assert_same(array('New 1', 'New 2', 'Old 3'), $cut['tasks'], $cut['raw']);
	pg_assert_same('back', $cut['state']['rows'][3][0], 'the row that went back is kept as such');
	pg_assert_same('done', $cut['state']['rows'][2][0]);

	$early = pg_test_bulk_undo_run($file, 'sweep', $now - 600);
	pg_assert_same('undone', $early['status'], 'an Undo that may still be running is left alone');

	$free = pg_test_bulk_undo_run($file, 'sweep', $now);
	pg_assert_same(array('applied', 0), array($free['status'], $free['by']), 'its Undo is offered again: ' . $free['raw']);

	$rest = pg_test_bulk_undo_run($file, 'undo');
	pg_assert_true($rest['said']['ok'], $rest['raw']);
	pg_assert_same(array('Old 1', 'Old 2', 'Old 3'), $rest['tasks']);
	pg_assert_same(3, $rest['written'], 'no task is written twice');
	pg_assert_same(array('done' => 3, 'left' => 0), $rest['state']['undone'], 'the count is of the whole card');
	pg_assert_false(isset($rest['state']['undoing']));
	unlink($file);
}

function test_ws_bulk_undo_cut_off_after_its_last_row_stays_undone()
{
	$file = pg_test_bulk_undo_file(1000);
	$pdo = new PDO('sqlite:' . $file);
	$state = json_decode($pdo->query('SELECT snapshot FROM ws_ai_changes')->fetchColumn(), true);
	$state['rows'] = array(1 => array('back', ''), 2 => array('back', ''), 3 => array('back', ''));
	$state['undoing'] = 1;
	$pdo->prepare('UPDATE ws_ai_changes SET snapshot = ?')->execute(array(json_encode($state)));
	$pdo = null;

	$out = pg_test_bulk_undo_run($file, 'sweep', 2000);
	pg_assert_same('undone', $out['status'], $out['raw']);
	pg_assert_same(array('done' => 3, 'left' => 0), $out['state']['undone']);
	pg_assert_false(isset($out['state']['undoing']));
	unlink($file);
}

// Nothing went back: the card stands as it was applied.
function test_ws_bulk_undo_that_puts_nothing_back()
{
	$file = pg_test_bulk_undo_file(1000);
	$pdo = new PDO('sqlite:' . $file);
	$pdo->exec("UPDATE task SET title = 'Mine'");
	$before = json_decode($pdo->query('SELECT snapshot FROM ws_ai_changes')->fetchColumn(), true);
	$pdo = null;

	$out = pg_test_bulk_undo_run($file, 'undo');
	pg_assert_false($out['said']['ok'], $out['raw']);
	pg_assert_same($before, $out['state']);
	pg_assert_same(array('Mine', 'Mine', 'Mine'), $out['tasks']);
	unlink($file);
}

function test_ws_bulk_undo_is_released_with_the_bulk_carry_on()
{
	pg_assert_contains('ws_bulk_work_undo_release(', pg_test_function_source('ws_bulk_continue'));
}

// A task the card made that somebody else worked on since stays, as after the
// Undo of one made task; the others go to the Recycle Bin.
function test_ws_bulk_undo_keeps_a_made_task_worked_on_since()
{
	$file = pg_test_bulk_undo_file(1000);
	$pdo = new PDO('sqlite:' . $file);
	$pdo->exec("ALTER TABLE ws_ai_changes ADD COLUMN requested_by INT DEFAULT 7; ALTER TABLE ws_ai_changes ADD COLUMN decided_at INT DEFAULT 900;
		CREATE TABLE ws_task_notes (task_id INT, sender_kind TEXT, sender_id INT, created_at INT, deleted_at INT DEFAULT 0);
		CREATE TABLE ws_messages (id INTEGER PRIMARY KEY, task_id INT, parent_id INT, kind TEXT, sender_kind TEXT, sender_id INT, created_at INT, deleted_at INT);
		INSERT INTO ws_task_notes (task_id, sender_kind, sender_id, created_at) VALUES (1, 'user', 7, 890), (2, 'user', 9, 950)");
	$state = json_decode($pdo->query('SELECT snapshot FROM ws_ai_changes')->fetchColumn(), true);

	foreach (array(1, 2, 3) as $id) {
		unset($state['undo'][$id]['before']);
	}

	$pdo->prepare('UPDATE ws_ai_changes SET snapshot = ?')->execute(array(json_encode($state)));
	$pdo = null;

	$out = pg_test_bulk_undo_run($file, 'undo');
	pg_assert_same(array('New 2'), $out['tasks'], 'the task another person wrote on stands: ' . $out['raw']);
	pg_assert_same(array('done' => 2, 'left' => 1), $out['state']['undone']);
	pg_assert_same('kept', $out['state']['rows'][2][0]);
	pg_assert_contains('Person 9', $out['state']['rows'][2][1], 'and says who');
	unlink($file);
}

// One colleague's Undo takes back what they may change; the other rows stay
// applied and the card keeps its Undo for whoever may change them.
function test_ws_bulk_undo_leaves_the_rows_of_others_to_them()
{
	$file = pg_test_bulk_undo_file(1000);
	$pdo = new PDO('sqlite:' . $file);
	$pdo->exec('CREATE TABLE hidden (id INT); INSERT INTO hidden VALUES (2)');
	$pdo = null;

	$out = pg_test_bulk_undo_run($file, 'undo');
	pg_assert_true($out['said']['ok'] && $out['said']['open'], $out['raw']);
	pg_assert_same(array('Old 1', 'New 2', 'Old 3'), $out['tasks']);
	pg_assert_same(array('back', 'done', 'back'), array($out['state']['rows'][1][0], $out['state']['rows'][2][0], $out['state']['rows'][3][0]));
	pg_assert_false(isset($out['state']['undone']) || isset($out['state']['undoing']));

	$pdo = new PDO('sqlite:' . $file);
	$pdo->exec('DELETE FROM hidden');
	$pdo = null;
	$rest = pg_test_bulk_undo_run($file, 'undo');
	pg_assert_same(array('Old 1', 'Old 2', 'Old 3'), $rest['tasks']);
	pg_assert_false($rest['said']['open']);
	pg_assert_same(array('done' => 3, 'left' => 0), $rest['state']['undone']);
	unlink($file);

	// A task that is gone is nobody's to put back: the card is closed.
	$file = pg_test_bulk_undo_file(1000);
	$pdo = new PDO('sqlite:' . $file);
	$pdo->exec('DELETE FROM task WHERE id = 2');
	$pdo = null;
	$out = pg_test_bulk_undo_run($file, 'undo');
	pg_assert_true($out['said']['ok'] && !$out['said']['open'], $out['raw']);
	pg_assert_same(array('done' => 2, 'left' => 1), $out['state']['undone']);
	unlink($file);

	pg_assert_true((bool) preg_match('/if \(!empty\(\$undone\[.open.\]\)\) \{\s+\$release\(\);/', pg_test_function_source('ws_agent_change_undo')), 'the card is given back');
}

// A run whose person is gone: what was written is said and can be undone.
function test_ws_bulk_run_that_cannot_go_on_keeps_what_it_wrote()
{
	$file = pg_test_bulk_undo_file(1000);
	$pdo = new PDO('sqlite:' . $file);
	$state = json_decode($pdo->query('SELECT snapshot FROM ws_ai_changes')->fetchColumn(), true);
	unset($state['rows'][2], $state['rows'][3], $state['undo'][2], $state['undo'][3]);
	$state = array('ids' => array(1, 2, 3), 'pos' => 1) + $state;
	$pdo->prepare('UPDATE ws_ai_changes SET snapshot = ?')->execute(array(json_encode($state)));

	$out = pg_test_bulk_undo_run($file, 'stop');
	pg_assert_same('applied', $out['said'], $out['raw']);
	pg_assert_same(array('done', 'left', 'left'), array($out['state']['rows'][1][0], $out['state']['rows'][2][0], $out['state']['rows'][3][0]));
	pg_assert_same(array(1, 2, 0), array($out['state']['done'], $out['state']['skipped'], $out['state']['failed']));

	// Nothing written: it failed.
	$state['rows'] = array();
	$pdo->prepare('UPDATE ws_ai_changes SET snapshot = ?')->execute(array(json_encode($state)));
	$pdo = null;
	$out = pg_test_bulk_undo_run($file, 'stop');
	pg_assert_same('failed', $out['said'], $out['raw']);
	pg_assert_same(array(), $out['state']['rows']);
	unlink($file);

	pg_assert_contains('ws_bulk_work_stopped(', pg_test_function_source('ws_bulk_step'));
}
