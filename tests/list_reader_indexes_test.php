<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the 2026.11.0 step that adds seven indexes for lists and counts
 * that read a whole table (upgrade_2026_11_0_list_reader_indexes()): the seven
 * and nothing else, idx_item dropped only after the longer index is there, a
 * second run and a run after a cut, a missing table, a spent pass, and
 * baseline.sql in the same shape; the same for the later step of two
 * (upgrade_2026_11_0_content_date_index()). A step runs in a child process on
 * the real runner, against a database layer answered from an array.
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
function list_reader_indexes_test_run($tables, $spent = false, $step = 'list_reader_indexes')
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pglistidx');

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
	if (preg_match('/^ALTER TABLE `?(\w+)`? DROP INDEX `?(\w+)`?$/', $sql, $m) && in_array($m[2], $GLOBALS['fake_tables'][$m[1]], true)) {
		$GLOBALS['fake_tables'][$m[1]] = array_values(array_diff($GLOBALS['fake_tables'][$m[1]], array($m[2])));
		return true;
	}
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
		call_user_func('upgrade_2026_11_0_' . $step);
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

	file_put_contents($file, "<?php\n\$pg_dir = " . var_export(PG_FUNCTIONS_DIR, true) . ";\n\$step = " . var_export($step, true) . ";\n\$spent = " . var_export($spent, true) . ";\n\$GLOBALS['fake_tables'] = " . var_export($tables, true) . ";\n" . $script);

	$output = array();
	@exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' 2>&1', $output);
	@unlink($file);

	$answer = json_decode((string) end($output), true);

	return is_array($answer) ? $answer : array('writes' => $output, 'skipped' => array(), 'paused' => array(), 'tables' => false);
}

function list_reader_indexes_test_tables()
{
	return array(
		'visitor_content_hourly' => array('idx_item', 'idx_page_date'),
		'products' => array('idx_timestamp'),
		'email_recipients' => array('email_campaign_id', 'idx_pending'),
		'ws_mail_conversations' => array('idx_box'),
		'ws_messages' => array('idx_channel'),
		'files' => array('name'),
		'page' => array('page_folder'),
	);
}

function list_reader_indexes_test_statements()
{
	return array(
		'ALTER TABLE `visitor_content_hourly` ADD INDEX idx_item_date_views (item_type, item_id, stat_date, views)',
		'ALTER TABLE `products` ADD INDEX idx_seo_stale (seo_analysis_current, timestamp)',
		'ALTER TABLE `email_recipients` ADD INDEX idx_campaign_complete (email_campaign_id, complete)',
		'ALTER TABLE `ws_mail_conversations` ADD INDEX idx_user (user_id)',
		'ALTER TABLE `ws_messages` ADD INDEX idx_created (created_at)',
		'ALTER TABLE `files` ADD INDEX idx_folder (folder)',
		'ALTER TABLE `page` ADD INDEX idx_page_style (page_style)',
		'ALTER TABLE `visitor_content_hourly` DROP INDEX `idx_item`',
	);
}

function test_list_reader_indexes_step_adds_the_seven_and_runs_twice()
{
	$answer = list_reader_indexes_test_run(list_reader_indexes_test_tables());

	if ($answer === null) {
		return;
	}

	pg_assert_same(array(list_reader_indexes_test_statements(), array()), $answer['writes'], 'seven indexes, idx_item last, then nothing');
	pg_assert_same(array(0, 8), $answer['skipped'], 'the second run counts all as done');
	pg_assert_true(in_array('email_campaign_id', $answer['tables']['email_recipients'], true), 'the recipients in id order keep their index');
}

function test_list_reader_indexes_step_finishes_a_run_that_was_cut_off()
{
	$tables = list_reader_indexes_test_tables();
	$tables['visitor_content_hourly'][] = 'idx_item_date_views';
	$answer = list_reader_indexes_test_run($tables);

	if ($answer === null) {
		return;
	}

	pg_assert_same(array(array_slice(list_reader_indexes_test_statements(), 1), array()), $answer['writes'], 'the other six, then idx_item goes');
}

function test_list_reader_indexes_step_skips_a_missing_table()
{
	$answer = list_reader_indexes_test_run(array('page' => array()));

	if ($answer === null) {
		return;
	}

	pg_assert_same(array(array('ALTER TABLE `page` ADD INDEX idx_page_style (page_style)'), array()), $answer['writes']);
}

function test_list_reader_indexes_step_pauses_before_a_missing_index_only()
{
	$answer = list_reader_indexes_test_run(list_reader_indexes_test_tables(), true);

	if ($answer === null) {
		return;
	}

	pg_assert_same(array(array(), array()), $answer['writes'], 'no ALTER starts in a spent pass');
	pg_assert_same(array(true, true), $answer['paused']);

	$done = list_reader_indexes_test_run(array_map(function ($names) {
		return array_merge($names, array('idx_item_date_views', 'idx_seo_stale', 'idx_campaign_complete', 'idx_user', 'idx_created', 'idx_folder', 'idx_page_style'));
	}, list_reader_indexes_test_tables()), true);
	pg_assert_same(array(false, false), $done['paused'], 'indexes in place are passed');
}

function test_list_reader_indexes_are_in_the_baseline()
{
	$sql = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/install/baseline.sql');

	foreach (list_reader_indexes_test_statements() as $statement) {
		if (!preg_match('/^ALTER TABLE `(\w+)` ADD INDEX (\w+) \(([^)]*)\)$/', $statement, $m)) {
			continue;
		}

		preg_match('/CREATE TABLE `' . $m[1] . '` \((.*?)\n\) ENGINE/s', $sql, $table);
		$key = 'KEY `' . $m[2] . '` (`' . str_replace(', ', '`,`', $m[3]) . '`)';
		pg_assert_true(strpos($table[1], $key) !== false, $m[1] . ' has ' . $key);
		pg_assert_false(strpos($table[1], '`idx_item`') !== false, $m[1] . ' has no idx_item');
	}
}

function test_content_date_index_step_replaces_the_shorter_index()
{
	$tables = array('visitor_content_hourly' => array('idx_date_hour', 'idx_date_views'), 'page' => array('idx_page_style'));
	$content = 'ALTER TABLE `visitor_content_hourly` ADD INDEX idx_date_content (stat_date, item_type, item_id, page_id, stat_hour, views)';
	$page = 'ALTER TABLE `page` ADD INDEX idx_seo_stale (seo_analysis_current, page_timestamp)';
	$drop = 'ALTER TABLE `visitor_content_hourly` DROP INDEX `idx_date_views`';
	$answer = list_reader_indexes_test_run($tables, false, 'content_date_index');

	if ($answer === null) {
		return;
	}

	pg_assert_same(array(array($content, $page, $drop), array()), $answer['writes'], 'both indexes, the shorter one last, then nothing');
	pg_assert_same(array(0, 3), $answer['skipped'], 'the second run counts all as done');

	$tables['visitor_content_hourly'][] = 'idx_date_content';
	$answer = list_reader_indexes_test_run($tables, false, 'content_date_index');
	pg_assert_same(array(array($page, $drop), array()), $answer['writes'], 'a run that was cut off is finished');

	unset($tables['visitor_content_hourly'][2]);
	$answer = list_reader_indexes_test_run($tables, true, 'content_date_index');
	pg_assert_same(array(array(array(), array()), array(true, true)), array($answer['writes'], $answer['paused']), 'no ALTER starts in a spent pass');

	$answer = list_reader_indexes_test_run(array('page' => array()), false, 'content_date_index');
	pg_assert_same(array(array($page), array()), $answer['writes'], 'a missing table is passed');
}

function test_content_date_index_is_in_the_baseline()
{
	$sql = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/install/baseline.sql');

	preg_match('/CREATE TABLE `visitor_content_hourly` \((.*?)\n\) ENGINE/s', $sql, $views);
	preg_match('/CREATE TABLE `page` \((.*?)\n\) ENGINE/s', $sql, $page);

	pg_assert_contains('KEY `idx_date_content` (`stat_date`,`item_type`,`item_id`,`page_id`,`stat_hour`,`views`)', $views[1]);
	pg_assert_false(strpos($views[1], 'idx_date_views') !== false, 'the index it replaces is gone');
	pg_assert_contains('KEY `idx_seo_stale` (`seo_analysis_current`,`page_timestamp`)', $page[1]);
}
