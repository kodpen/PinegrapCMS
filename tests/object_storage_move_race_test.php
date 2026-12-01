<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for two runs of the general job moving the same file to the object
 * store (includes/fn/file_storage.php, pg_file_move_run() and
 * pg_file_move_one()). The general job is not locked against itself, so a
 * tick that runs past the next minute (a large file going up in parts) and
 * the next tick read the same local row and both send it under the same
 * key. The first marked the row and deleted the local bytes; the second
 * then found the file gone, took it for a file that changed while it was
 * sent and deleted the object, which the row now named: the file was lost.
 * Run in a PHP process of its own with fake store, database and lock.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Runs the move job in a fresh PHP with the fakes below. $case names what
// the fake world does: 'moved_by_other' (another run marks the row and
// deletes the local file while this one sends it), 'changed' (the file is
// rewritten while it is sent, no row names the key), 'locked' (another tick
// holds the move job's lock) or 'sweep_locked' (the orphan sweep runs while
// another tick holds it). Returns the calls made, or null when PHP cannot be
// started again.
function object_storage_move_race_test_run($case)
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgosrace');
	$dir = @tempnam(sys_get_temp_dir(), 'pgosdir');

	if (($file === false) || ($dir === false)) {
		return null;
	}

	@unlink($dir);
	@mkdir($dir . '/files', 0755, true);

	$script = <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('FILE_DIRECTORY_PATH', $files_dir);

$GLOBALS['calls'] = array();
file_put_contents(FILE_DIRECTORY_PATH . '/photo.jpg', 'twelve bytes');

function lang($text) { return is_array($text) ? (string) $text['string'] : (string) $text; }
function e($value) { return addslashes((string) $value); }
function get_mime_type($type) { return 'image/jpeg'; }
function log_activity($text, $user) { $GLOBALS['calls'][] = 'log'; }
function pg_basename($name) { return basename((string) $name); }
function pg_file_withheld($name) { return false; }
function pg_schema_has($table, $column) { return true; }
function pg_config_text($name) { return ($name === 'object_storage_files') ? '1' : ''; }
function pg_config_text_save($name, $value) { $GLOBALS['calls'][] = 'state'; }
function pg_os_settings() { return array('enabled' => true); }
function pg_os_ready($config) { return true; }
function pg_os_fail($code, $message) { return array('ok' => false, 'code' => $code, 'message' => $message); }
function pg_cron_claim($name, $seconds = null) { $GLOBALS['calls'][] = 'claim'; return !in_array($GLOBALS['case'], array('locked', 'sweep_locked'), true); }
function pg_cron_release($name) { $GLOBALS['calls'][] = 'release'; }

function pg_os_put($config, $key, $file, $options = array())
{
	$GLOBALS['calls'][] = 'put ' . $key;

	if ($GLOBALS['case'] === 'moved_by_other') {
		// The other run finished first: row marked, local bytes deleted.
		$GLOBALS['marked'] = $key;
		unlink($file);
	} elseif ($GLOBALS['case'] === 'changed') {
		file_put_contents($file, 'twelve bytez');
		touch($file, time() + 60);
	}

	return array('ok' => true, 'size' => 12, 'etag' => 'x');
}

function pg_os_head($config, $key) { return array('ok' => true, 'size' => 12); }
function pg_os_delete($config, $key) { $GLOBALS['calls'][] = 'delete ' . $key; return array('ok' => true); }

function db_items($sql) { return array(array('id' => 5, 'name' => 'photo.jpg', 'type' => 'jpg', 'design' => 0, 'theme' => 0)); }

function db_value($sql)
{
	if (strpos($sql, 'storage_key') !== false) {
		$held = isset($GLOBALS['marked']) && (strpos($sql, "'" . $GLOBALS['marked'] . "'") !== false);
		return $held ? '1' : '0';
	}
	throw new Exception('unexpected db_value: ' . $sql);
}

function db_q($sql, $params = array()) { throw new Exception('unexpected db_q: ' . $sql); }

require $pg_dir . '/includes/fn/file_storage.php';

function pg_os_list($config, $prefix, $options = array()) { $GLOBALS['calls'][] = 'list'; return array('ok' => true, 'items' => array(), 'truncated' => false); }

if ($GLOBALS['case'] === 'sweep_locked') {
	pg_file_storage_orphan_sweep();
	echo json_encode(array('calls' => $GLOBALS['calls'], 'failed' => 0));
	exit;
}

$outcome = pg_file_move_run(20, 20);

echo json_encode(array('calls' => $GLOBALS['calls'], 'failed' => $outcome['failed']));
PHP;

	file_put_contents($file, '<?php' . "\n"
		. '$pg_dir = ' . var_export(PG_FUNCTIONS_DIR, true) . ";\n"
		. '$files_dir = ' . var_export($dir . '/files', true) . ";\n"
		. '$GLOBALS[\'case\'] = ' . var_export((string) $case, true) . ";\n"
		. $script . "\n");

	$lines = array();
	$code = 1;
	@exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=stderr -d error_reporting=-1 ' . escapeshellarg($file) . ' 2>&1', $lines, $code);
	@unlink($file);
	@unlink($dir . '/files/photo.jpg');
	@rmdir($dir . '/files');
	@rmdir($dir);

	$result = json_decode(implode("\n", $lines), true);

	if (($code !== 0) || !is_array($result) || !isset($result['calls'])) {
		return array('error' => implode("\n", $lines));
	}

	return $result;
}

// The other run stored and marked the file: this run's object is the one
// the row names now and stays.
function test_object_storage_move_race_keeps_the_object_another_run_marked()
{
	$run = object_storage_move_race_test_run('moved_by_other');

	if ($run === null) {
		pg_assert_true(true, 'PHP cannot be started again here');
		return;
	}

	pg_assert_false(isset($run['error']), isset($run['error']) ? $run['error'] : '');
	pg_assert_true(in_array('put files/5/photo.jpg', $run['calls'], true), 'the file was sent');
	pg_assert_false(in_array('delete files/5/photo.jpg', $run['calls'], true), 'the object a row names is not deleted');
}

// A file rewritten while it was sent, with no row naming the key: the
// object of the old bytes is deleted again, as before.
function test_object_storage_move_race_drops_the_object_of_a_changed_file()
{
	$run = object_storage_move_race_test_run('changed');

	if ($run === null) {
		pg_assert_true(true, 'PHP cannot be started again here');
		return;
	}

	pg_assert_false(isset($run['error']), isset($run['error']) ? $run['error'] : '');
	pg_assert_true(in_array('delete files/5/photo.jpg', $run['calls'], true));
	pg_assert_same(1, $run['failed']);
}

// While another tick holds the move job's lock, this tick sends nothing.
function test_object_storage_move_race_one_tick_at_a_time()
{
	$run = object_storage_move_race_test_run('locked');

	if ($run === null) {
		pg_assert_true(true, 'PHP cannot be started again here');
		return;
	}

	pg_assert_false(isset($run['error']), isset($run['error']) ? $run['error'] : '');
	pg_assert_true(in_array('claim', $run['calls'], true), 'the lock is asked for');
	pg_assert_same(array('claim'), $run['calls'], 'nothing sent while another tick holds it');
}

// The orphan sweep deletes what no row names; while a tick moves files it
// waits, as a key it read as unnamed may be named a moment later by the
// move, and its daily stamp is left for the next tick.
function test_object_storage_move_race_sweep_waits_for_the_move()
{
	$run = object_storage_move_race_test_run('sweep_locked');

	if ($run === null) {
		pg_assert_true(true, 'PHP cannot be started again here');
		return;
	}

	pg_assert_false(isset($run['error']), isset($run['error']) ? $run['error'] : '');
	pg_assert_same(array('claim'), $run['calls'], 'no listing, no stamp while the move runs');
}
