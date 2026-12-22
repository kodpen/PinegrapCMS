<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the 2026.11.0 step that adds the indexes of the unread e-mail
 * count, the Blocked e-mail view and a person's folder rights
 * (upgrade_2026_11_0_screen_read_indexes(), 11.0.342): the three indexes and
 * nothing else, a second run changes nothing, a missing table is skipped and
 * the other one still gets its index, and a spent pass pauses before a missing
 * index only. The step runs in a child process on the real runner, against a
 * database layer answered from an array.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Runs the step twice on the given tables (table => index names). With $spent
// the pass has run a statement and used its budget before the step starts.
// Answers the statements of each run, the skips the runner counted, whether
// the run paused and the indexes left; null when PHP cannot be started again.
function screen_read_indexes_test_run($tables, $spent = false)
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgindexes');

	if ($file === false) {
		return null;
	}

	$script = <<<'PHP'
define('INSTALL_OR_UPDATE', true);

function e($value) { return addslashes((string) $value); }

function lang($text)
{
	return is_array($text) ? str_replace('{var:1}', (string) $text['vars'], $text['string']) : $text;
}

function db_value($sql)
{
	if (preg_match("/TABLE_NAME = '(\w+)'/", $sql, $m)) {
		return isset($GLOBALS['fake_tables'][$m[1]]) ? 1 : 0;
	}
	throw new Exception('unexpected db_value: ' . $sql);
}

function db_items($sql)
{
	if (!preg_match("/^SHOW INDEX FROM `?(\w+)`? WHERE Key_name = '(\w+)'$/", $sql, $m) || !isset($GLOBALS['fake_tables'][$m[1]])) {
		throw new Exception('unexpected db_items: ' . $sql);
	}
	return in_array($m[2], $GLOBALS['fake_tables'][$m[1]], true) ? array(array('Key_name' => $m[2])) : array();
}

function db_item($sql)
{
	$rows = db_items($sql);
	return $rows ? $rows[0] : array();
}

function db($sql)
{
	$GLOBALS['fake_writes'][] = $sql;
	if (!preg_match('/^ALTER TABLE `?(\w+)`? ADD INDEX (\w+) \([\w, ]+\)$/', $sql, $m) || !isset($GLOBALS['fake_tables'][$m[1]])
		|| in_array($m[2], $GLOBALS['fake_tables'][$m[1]], true)) {
		throw new Exception('unexpected db: ' . $sql);
	}
	$GLOBALS['fake_tables'][$m[1]][] = $m[2];
	return true;
}

require $pg_dir . '/includes/migrations/runner.php';
require $pg_dir . '/includes/migrations/2026.11.0.php';

if ($spent) {
	$install_runner['pass_executed'] = 0;
	$install_runner['executed'] = 1;
	$install_runner['pass_started'] = microtime(true) - 1000;
}

$answer = array('writes' => array(), 'skipped' => array(), 'paused' => array());
foreach (array(1, 2) as $run) {
	$GLOBALS['fake_writes'] = array();
	$before = (int) $install_runner['skipped'];
	$paused = false;
	try {
		upgrade_2026_11_0_screen_read_indexes();
	} catch (InstallPauseException $e) {
		$paused = true;
	}
	$answer['writes'][] = $GLOBALS['fake_writes'];
	$answer['skipped'][] = (int) $install_runner['skipped'] - $before;
	$answer['paused'][] = $paused;
}
$answer['tables'] = $GLOBALS['fake_tables'];

echo json_encode($answer);
PHP;

	file_put_contents($file, "<?php\n\$pg_dir = " . var_export(PG_FUNCTIONS_DIR, true) . ";\n\$spent = " . var_export($spent, true) . ";\n\$GLOBALS['fake_tables'] = " . var_export($tables, true) . ";\n" . $script);

	$output = array();
	@exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' 2>&1', $output);
	@unlink($file);

	$answer = json_decode((string) end($output), true);

	return is_array($answer) ? $answer : array('writes' => $output, 'skipped' => array(), 'paused' => array(), 'tables' => false);
}

function screen_read_indexes_test_mail_keys()
{
	return array('PRIMARY', 'uq_box_message', 'idx_conversation', 'idx_sender', 'idx_created', 'idx_later');
}

function test_screen_read_indexes_step_is_called_once_under_a_label_of_its_own()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/migrations/2026.11.0.php');

	pg_assert_same(1, substr_count($source, "\tupgrade_2026_11_0_screen_read_indexes();"), 'called once');
	pg_assert_same(1, preg_match('/upgrade_2026_11_0_screen_read_indexes\(\);\s+\/\/ 11\.0\.342\n/', $source), 'the label is beside the call');

	preg_match('/function upgrade_to_2026_11_0\(\) \{(.*?)\n\}\n/s', $source, $entry);
	preg_match_all('#// (11\.0\.\d+)\n#', isset($entry[1]) ? $entry[1] : '', $labels);
	pg_assert_same(1, count(array_keys($labels[1], '11.0.342', true)), 'no other step carries 11.0.342');
}

function test_screen_read_indexes_step_adds_the_three_and_runs_twice()
{
	$answer = screen_read_indexes_test_run(array('ws_mail_items' => screen_read_indexes_test_mail_keys(), 'aclfolder' => array()));

	if ($answer === null) {
		return;
	}

	pg_assert_same(array(
		array(
			'ALTER TABLE `ws_mail_items` ADD INDEX idx_conversation_direction (conversation_id, direction, id)',
			'ALTER TABLE `ws_mail_items` ADD INDEX idx_box_blocked (box_id, blocked_at)',
			'ALTER TABLE `aclfolder` ADD INDEX idx_user_folder (aclfolder_user, aclfolder_folder)',
		),
		array(),
	), $answer['writes'], 'three plain indexes, then nothing');
	pg_assert_same(array(0, 3), $answer['skipped'], 'the second run counts all three as in place');
	pg_assert_true(in_array('idx_conversation', $answer['tables']['ws_mail_items'], true), 'idx_conversation stays');
}

function test_screen_read_indexes_step_skips_a_missing_table()
{
	$no_mail = screen_read_indexes_test_run(array('aclfolder' => array()));

	if ($no_mail === null) {
		return;
	}

	pg_assert_same(array(array('ALTER TABLE `aclfolder` ADD INDEX idx_user_folder (aclfolder_user, aclfolder_folder)'), array()), $no_mail['writes'], 'the folder rights still get theirs');
	pg_assert_same(array(2, 3), $no_mail['skipped']);

	$none = screen_read_indexes_test_run(array());
	pg_assert_same(array(array(), array()), $none['writes'], 'no statement without the tables');
	pg_assert_same(array(3, 3), $none['skipped']);
}

function test_screen_read_indexes_step_pauses_before_a_missing_index_only()
{
	$missing = screen_read_indexes_test_run(array('ws_mail_items' => screen_read_indexes_test_mail_keys(), 'aclfolder' => array()), true);

	if ($missing === null) {
		return;
	}

	pg_assert_same(array(array(), array()), $missing['writes'], 'no ALTER starts in a spent pass');
	pg_assert_same(array(true, true), $missing['paused']);

	$mail_keys = array_merge(screen_read_indexes_test_mail_keys(), array('idx_conversation_direction', 'idx_box_blocked'));
	$done = screen_read_indexes_test_run(array('ws_mail_items' => $mail_keys, 'aclfolder' => array('idx_user_folder')), true);
	pg_assert_same(array(false, false), $done['paused'], 'indexes in place are passed');
	pg_assert_same(array(3, 3), $done['skipped']);
}
