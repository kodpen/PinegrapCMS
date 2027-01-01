<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for deleting bell rows (includes/notifications.php): a workspace row
 * deleted, one or all, marks its Workspace inbox line read for the person it
 * was addressed to, so the Workspace counts stop counting it; and the
 * 2026.11.0 step (11.0.293) that marks read the lines whose bell row was
 * deleted before.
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
require_once(PG_FUNCTIONS_DIR . '/includes/notifications.php');

// Runs a script in a PHP process of its own and gives back what it printed as
// JSON. Null when PHP cannot be started again; an 'error' key when it failed.
function notification_bell_delete_test_run($script)
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgbelldel');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, '<?php' . "\n"
		. '$pg_dir = ' . var_export(PG_FUNCTIONS_DIR, true) . ";\n"
		. $script . "\n");

	$lines = array();
	$code = 1;
	@exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=stderr -d error_reporting=-1 ' . escapeshellarg($file) . ' 2>&1', $lines, $code);
	@unlink($file);

	$result = json_decode(implode("\n", $lines), true);

	if (($code !== 0) || !is_array($result)) {
		return array('error' => implode("\n", $lines));
	}

	return $result;
}

// Only workspace rows with a person and a line count, each line once, by the
// person the row is addressed to.
function test_notification_bell_delete_inbox_lines_by_person()
{
	$rows = array(
		array('action' => 'workspace', 'target_user_id' => '7', 'reference_id' => '40'),
		array('action' => 'workspace', 'target_user_id' => '7', 'reference_id' => '41'),
		array('action' => 'workspace', 'target_user_id' => '7', 'reference_id' => '40'),
		array('action' => 'workspace', 'target_user_id' => '9', 'reference_id' => '50'),
		array('action' => 'order', 'target_user_id' => '7', 'reference_id' => '60'),
		array('action' => 'workspace', 'target_user_id' => '0', 'reference_id' => '61'),
		array('action' => 'workspace', 'target_user_id' => '7', 'reference_id' => '0'),
		array('action' => 'workspace'),
		'not a row'
	);

	pg_assert_same(array(7 => array(40, 41), 9 => array(50)), pg_notification_inbox_lines($rows), 'workspace lines by person, each once');
	pg_assert_same(array(), pg_notification_inbox_lines(array()), 'no rows');
	pg_assert_same(array(), pg_notification_inbox_lines(null), 'not a list');
}

// The fake db layer: the notifications rows the delete reads, every write
// recorded.
function notification_bell_delete_test_fake()
{
	return <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('WORKSPACE_ENABLED', true);

$GLOBALS['fake_writes'] = array();
$GLOBALS['fake_rows'] = array(
	1 => array('action' => 'workspace', 'target_user_id' => 7, 'reference_id' => 40),
	2 => array('action' => 'workspace', 'target_user_id' => 7, 'reference_id' => 41),
	3 => array('action' => 'order', 'target_user_id' => 0, 'reference_id' => 99),
	4 => array('action' => 'workspace', 'target_user_id' => 9, 'reference_id' => 50),
);

function db_value($sql) { return 1; }

function db_items($sql)
{
	if (!preg_match("/^SELECT action, target_user_id, reference_id FROM notifications\s+WHERE action = 'workspace' AND id IN \(([0-9,]+)\)$/", trim($sql), $m)) {
		throw new Exception('unexpected db_items: ' . $sql);
	}

	$out = array();

	foreach (explode(',', $m[1]) as $id) {
		$row = $GLOBALS['fake_rows'][(int) $id] ?? null;

		if ($row && ($row['action'] === 'workspace')) {
			$out[] = $row;
		}
	}

	return $out;
}

function db($sql)
{
	$GLOBALS['fake_writes'][] = preg_replace('/\s+/', ' ', preg_replace("/read_at = '[0-9]+'/", "read_at = 'NOW'", trim($sql)));
	return true;
}

require $pg_dir . '/includes/notifications.php';
PHP;
}

// One row deleted marks its line read; Delete All Notifications marks every
// line in one statement per person and deletes the rows in one statement.
function test_notification_bell_delete_marks_the_inbox_line_read()
{
	$result = notification_bell_delete_test_run(notification_bell_delete_test_fake() . <<<'PHP'

$out = array();

pg_notification_delete(2);
$out['one'] = $GLOBALS['fake_writes'];

$GLOBALS['fake_writes'] = array();
pg_notification_delete(array(1, '2', 3, 4, 2, 0, -5));
$out['all'] = $GLOBALS['fake_writes'];

$GLOBALS['fake_writes'] = array();
pg_notification_delete(array(0));
$out['none'] = $GLOBALS['fake_writes'];

echo json_encode($out);
PHP
	);

	if ($result === null) {
		return;
	}

	pg_assert_false(isset($result['error']), (string) ($result['error'] ?? ''));

	pg_assert_same(array(
		"UPDATE ws_inbox SET read_at = 'NOW' WHERE read_at = 0 AND user_id = '7' AND id IN (41)",
		"DELETE FROM notifications WHERE id IN (2)",
		"DELETE FROM notification_reads WHERE notification_id IN (2)"
	), $result['one'] ?? null, 'one row');

	pg_assert_same(array(
		"UPDATE ws_inbox SET read_at = 'NOW' WHERE read_at = 0 AND user_id = '7' AND id IN (40,41)",
		"UPDATE ws_inbox SET read_at = 'NOW' WHERE read_at = 0 AND user_id = '9' AND id IN (50)",
		"DELETE FROM notifications WHERE id IN (1,2,3,4)",
		"DELETE FROM notification_reads WHERE notification_id IN (1,2,3,4)"
	), $result['all'] ?? null, 'all rows: one statement per person');

	pg_assert_same(array(), $result['none'] ?? null, 'nothing to delete writes nothing');
}

// Both delete actions of the bell go through pg_notification_delete(), and
// Delete All Notifications passes the rows at once; both answers carry the
// Workspace count, which the bell paints (pg_bell_notice_count()).
function test_notification_bell_delete_panel_actions()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/panel/notifications.php');
	$remove_all = substr($source, (int) strpos($source, 'function pg_panel_remove_notifications('));
	$remove_all = substr($remove_all, 0, (int) strpos($remove_all, "\nfunction "));

	pg_assert_contains('pg_notification_delete($ids);', $remove_all, 'Delete All passes the rows at once');
	pg_assert_same(3, substr_count($source, "'notices' => pg_notification_notice_count(\$user['id'])"), 'a change of one row, Mark all as read and Delete All carry the count');

	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/backend.src.js');

	pg_assert_same(2, substr_count($js, 'pg_bell_notice_count(response);'), 'the bell paints the count after a change and after Delete All');
	pg_assert_contains('window.PGWsSide.notices(response.notices, response.menu_notices)', $js, 'through the Workspace list');
	// A number is the menu row's count; a cell's key comes with its counts.
	$side = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_side.js');
	$api = substr($side, (int) strpos($side, "\n    function setNotices("));

	pg_assert_contains('notices: function (count, cellCount, menuCount)', $side, 'the list paints it');
	pg_assert_contains('setNotices(count, cellCount);', $side, 'a number goes to setNotices()');
	pg_assert_contains('paintRowBadge(count + rowSum(current()) - (current().notices || 0));', substr($api, 0, (int) strpos($api, "\n    }\n")), 'a number paints the menu row, the direct messages and the chat kept');
}

// The step marks read only unread lines with no workspace bell row addressed
// to their person; a second run changes nothing.
function test_notification_bell_delete_repair_step()
{
	$result = notification_bell_delete_test_run(<<<'PHP'
define('INSTALL_OR_UPDATE', true);

function e($value) { return addslashes((string) $value); }
function lang($text) { return is_array($text) ? $text['string'] : $text; }

require $pg_dir . '/includes/migrations/runner.php';
require $pg_dir . '/includes/migrations/2026.11.0.php';

$out = array('sql' => preg_replace('/\s+/', ' ', upgrade_2026_11_0_ws_inbox_bell_deleted_sql(1000)), 'runs' => null);

if (class_exists('PDO') && in_array('sqlite', PDO::getAvailableDrivers(), true)) {
	$pdo = new PDO('sqlite::memory:');
	$pdo->exec('CREATE TABLE ws_inbox (id INTEGER PRIMARY KEY, user_id INTEGER, read_at INTEGER)');
	$pdo->exec('CREATE TABLE notifications (id INTEGER PRIMARY KEY, action TEXT, target_user_id INTEGER, reference_id INTEGER)');
	// 1: unread, its bell row stands. 2: unread, its bell row deleted.
	// 3: read already. 4: unread, a bell row of another person names it.
	// 5: unread, an order row with the same reference.
	$pdo->exec('INSERT INTO ws_inbox VALUES (1, 7, 0), (2, 7, 0), (3, 7, 500), (4, 7, 0), (5, 7, 0)');
	$pdo->exec("INSERT INTO notifications VALUES (10, 'workspace', 7, 1), (11, 'workspace', 9, 4), (12, 'order', 7, 5)");

	$out['runs'] = array();

	foreach (array(1000, 2000) as $now) {
		$out['runs'][] = $pdo->exec(upgrade_2026_11_0_ws_inbox_bell_deleted_sql($now));
	}

	$out['rows'] = array_map('intval', $pdo->query('SELECT id, read_at FROM ws_inbox ORDER BY id')->fetchAll(PDO::FETCH_KEY_PAIR));
}

echo json_encode($out);
PHP
	);

	if ($result === null) {
		return;
	}

	pg_assert_false(isset($result['error']), (string) ($result['error'] ?? ''));

	pg_assert_same("UPDATE ws_inbox SET read_at = '1000' WHERE read_at = 0 AND NOT EXISTS (SELECT 1 FROM notifications WHERE notifications.action = 'workspace' AND notifications.reference_id = ws_inbox.id AND notifications.target_user_id = ws_inbox.user_id)", $result['sql'] ?? null, 'the statement');

	if (is_array($result['runs'] ?? null)) {
		pg_assert_same(array(3, 0), $result['runs'], 'three lines the first time, none the second');
		pg_assert_same(array(1 => 0, 2 => 1000, 3 => 500, 4 => 1000, 5 => 1000), $result['rows'], 'a line with its bell row is left alone');
	}

	$step = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/migrations/2026.11.0.php');

	pg_assert_contains("upgrade_2026_11_0_ws_inbox_bell_deleted();   // 11.0.293", $step, 'called with its label');
	pg_assert_contains("install_column_exists('notifications', 'target_user_id')", $step, 'only where the bell carries addressed rows');
}
