<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the 2026.11.0 step that puts the hour first in the primary key of
 * perf_stats (upgrade_2026_11_0_perf_stats_key(), 11.0.341): one ALTER swaps
 * the key and drops idx_hour, a second run and a table that already has the
 * new key change nothing, a table without idx_hour, with another key or with
 * none passes, a missing table is skipped, and no statement touches a row.
 * The step runs in a child process on the real runner, against a database
 * layer answered from an array that refuses what MySQL would refuse.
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

// Runs the step twice on a perf_stats with the given keys (index name =>
// columns), or on no table when null. Answers the statements of each run, the
// skips the runner counted in each and the keys left; null when PHP cannot be
// started again.
function perf_stats_key_test_run($keys)
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgperfkey');

	if ($file === false) {
		return null;
	}

	$script = <<<'PHP'
define('INSTALL_OR_UPDATE', true);

$GLOBALS['fake_writes'] = array();

function e($value) { return addslashes((string) $value); }

function lang($text)
{
	return is_array($text) ? str_replace('{var:1}', (string) $text['vars'], $text['string']) : $text;
}

function db_value($sql)
{
	if (preg_match("/TABLE_NAME = 'perf_stats'/", $sql)) {
		return ($GLOBALS['fake_keys'] === null) ? 0 : 1;
	}
	throw new Exception('unexpected db_value: ' . $sql);
}

function db_items($sql)
{
	if (!preg_match("/^SHOW INDEX FROM `?perf_stats`? WHERE Key_name = '(\w+)'$/", $sql, $m) || ($GLOBALS['fake_keys'] === null)) {
		throw new Exception('unexpected db_items: ' . $sql);
	}
	$rows = array();
	foreach (isset($GLOBALS['fake_keys'][$m[1]]) ? $GLOBALS['fake_keys'][$m[1]] : array() as $i => $column) {
		$rows[] = array('Key_name' => $m[1], 'Seq_in_index' => (string) ($i + 1), 'Column_name' => $column);
	}
	return $rows;
}

function db_item($sql)
{
	$rows = db_items($sql);
	return $rows ? $rows[0] : array();
}

function db($sql)
{
	$GLOBALS['fake_writes'][] = $sql;
	if (!preg_match('/^ALTER TABLE `?perf_stats`? (.+)$/', $sql, $m)) {
		throw new Exception('unexpected db: ' . $sql);
	}
	foreach (preg_split('/, (?=ADD |DROP )/', $m[1]) as $change) {
		if (preg_match('/^DROP (?:INDEX `?(\w+)`?|PRIMARY KEY)$/', $change, $c)) {
			$name = isset($c[1]) ? $c[1] : 'PRIMARY';
			if (!isset($GLOBALS['fake_keys'][$name])) {
				throw new Exception('cannot drop ' . $name);
			}
			unset($GLOBALS['fake_keys'][$name]);
		} elseif (preg_match('/^ADD PRIMARY KEY \(([\w, ]+)\)$/', $change, $c)) {
			if (isset($GLOBALS['fake_keys']['PRIMARY'])) {
				throw new Exception('a second primary key');
			}
			$GLOBALS['fake_keys']['PRIMARY'] = explode(', ', $c[1]);
		} else {
			throw new Exception('unexpected change: ' . $change);
		}
	}
	return true;
}

require $pg_dir . '/includes/migrations/runner.php';
require $pg_dir . '/includes/migrations/2026.11.0.php';

$writes = array();
$skipped = array();
foreach (array(1, 2) as $run) {
	$GLOBALS['fake_writes'] = array();
	$before = (int) $install_runner['skipped'];
	upgrade_2026_11_0_perf_stats_key();
	$writes[] = $GLOBALS['fake_writes'];
	$skipped[] = (int) $install_runner['skipped'] - $before;
}

echo json_encode(array('writes' => $writes, 'skipped' => $skipped, 'keys' => $GLOBALS['fake_keys']));
PHP;

	file_put_contents($file, "<?php\n\$pg_dir = " . var_export(PG_FUNCTIONS_DIR, true) . ";\n\$GLOBALS['fake_keys'] = " . var_export($keys, true) . ";\n" . $script);

	$output = array();
	@exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' 2>&1', $output);
	@unlink($file);

	$answer = json_decode((string) end($output), true);

	return is_array($answer) ? $answer : array('writes' => $output, 'skipped' => array(), 'keys' => false);
}

function perf_stats_key_test_released_keys()
{
	return array(
		'PRIMARY'       => array('bucket_key', 'hour_start'),
		'idx_hour'      => array('hour_start'),
		'idx_area_hour' => array('area', 'hour_start'),
		'idx_entity'    => array('entity_type', 'entity_id'),
	);
}

function test_perf_stats_key_step_is_called_once_under_a_label_of_its_own()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/migrations/2026.11.0.php');

	pg_assert_same(1, substr_count($source, "\tupgrade_2026_11_0_perf_stats_key();"), 'called once');
	pg_assert_same(1, preg_match('/upgrade_2026_11_0_perf_stats_key\(\);\s+\/\/ 11\.0\.341\n/', $source), 'the label is beside the call');

	preg_match('/function upgrade_to_2026_11_0\(\) \{(.*?)\n\}\n/s', $source, $entry);
	preg_match_all('#// (11\.0\.\d+)\n#', isset($entry[1]) ? $entry[1] : '', $labels);
	pg_assert_same(1, count(array_keys($labels[1], '11.0.341', true)), 'no other step carries 11.0.341');
}

function test_perf_stats_key_step_swaps_the_key_in_one_alter_and_runs_twice()
{
	$answer = perf_stats_key_test_run(perf_stats_key_test_released_keys());

	if ($answer === null) {
		return;
	}

	pg_assert_same(array(
		array('ALTER TABLE perf_stats DROP PRIMARY KEY, ADD PRIMARY KEY (hour_start, bucket_key), DROP INDEX idx_hour'),
		array(),
	), $answer['writes'], 'one ALTER of the keys alone, then nothing');
	pg_assert_same(array(0, 2), $answer['skipped'], 'the second run counts both as in place');
	pg_assert_same(array(
		'idx_area_hour' => array('area', 'hour_start'),
		'idx_entity'    => array('entity_type', 'entity_id'),
		'PRIMARY'       => array('hour_start', 'bucket_key'),
	), $answer['keys'], 'the other indexes stay');
}

function test_perf_stats_key_step_passes_a_table_changed_by_hand()
{
	$released = perf_stats_key_test_released_keys();

	$no_hour = $released;
	unset($no_hour['idx_hour']);
	$no_key = $released;
	unset($no_key['PRIMARY']);
	$other_key = array_merge($released, array('PRIMARY' => array('bucket_key', 'hour_start', 'area')));
	$new_key = array_merge($released, array('PRIMARY' => array('hour_start', 'bucket_key')));
	$done = $new_key;
	unset($done['idx_hour']);

	$cases = array(
		'idx_hour already gone'           => array($no_hour, array('ALTER TABLE perf_stats DROP PRIMARY KEY, ADD PRIMARY KEY (hour_start, bucket_key)')),
		'no primary key'                  => array($no_key, array('ALTER TABLE perf_stats ADD PRIMARY KEY (hour_start, bucket_key), DROP INDEX idx_hour')),
		'another key'                     => array($other_key, array('ALTER TABLE perf_stats DROP PRIMARY KEY, ADD PRIMARY KEY (hour_start, bucket_key), DROP INDEX idx_hour')),
		'the new key, idx_hour left'      => array($new_key, array('ALTER TABLE `perf_stats` DROP INDEX `idx_hour`')),
		'the new key, idx_hour gone'      => array($done, array()),
	);

	foreach ($cases as $name => $case) {
		$answer = perf_stats_key_test_run($case[0]);

		if ($answer === null) {
			return;
		}

		pg_assert_same(array($case[1], array()), $answer['writes'], $name);
		pg_assert_same(array('hour_start', 'bucket_key'), isset($answer['keys']['PRIMARY']) ? $answer['keys']['PRIMARY'] : null, $name . ': the key left');
		pg_assert_false(isset($answer['keys']['idx_hour']), $name . ': idx_hour is gone');
	}
}

function test_perf_stats_key_step_skips_a_missing_table()
{
	$answer = perf_stats_key_test_run(null);

	if ($answer === null) {
		return;
	}

	pg_assert_same(array(array(), array()), $answer['writes'], 'no statement');
	pg_assert_same(array(1, 1), $answer['skipped']);
}

function test_perf_stats_key_table_is_on_the_heavy_table_list()
{
	$runner = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/migrations/runner.php');

	pg_assert_same(1, preg_match("/'2026\\.11\\.0' => array\\([^)]*'perf_stats'/", $runner), 'the preflight warns about perf_stats for 2026.11.0');
}
