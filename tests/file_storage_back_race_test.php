<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the general job's passes that set a stored file back to local
 * (includes/fn/file_storage.php): pg_file_back_one() while the file is
 * renamed or deleted during its fetch, and pg_file_storage_reconcile_run()
 * beside a move. Run in a PHP process of its own with fake store, database
 * and lock.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Runs one pass in a fresh PHP with the fakes below. $case: 'back' (a plain
// bring-back), 'back_renamed' (the row is renamed while the bytes are
// fetched), 'back_taken' (a file appears under the name during the fetch,
// the row renamed meanwhile), 'reconcile' (the reconcile pass with the lock
// free) or 'reconcile_locked' (another tick holds the move job's lock).
// Returns calls, result and the files left, or null when PHP cannot be
// started again.
function file_storage_back_race_test_run($case)
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgfsback');
	$dir = @tempnam(sys_get_temp_dir(), 'pgfsdir');

	if (($file === false) || ($dir === false)) {
		return null;
	}

	@unlink($dir);
	@mkdir($dir . '/files', 0755, true);

	$script = <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('FILE_DIRECTORY_PATH', $files_dir);

$GLOBALS['calls'] = array();
$GLOBALS['row_name'] = 'photo.jpg';

function lang($text) { return is_array($text) ? (string) $text['string'] : (string) $text; }
function e($value) { return addslashes((string) $value); }
function log_activity($text, $user) { $GLOBALS['calls'][] = 'log'; }
function pg_basename($name) { return basename((string) $name); }
function pg_file_withheld($name) { return false; }
function pg_schema_has($table, $column) { return true; }
function pg_config_text($name) { return ''; }
function pg_config_text_save($name, $value) { $GLOBALS['calls'][] = 'state ' . $name; }
function pg_os_fail($code, $message) { return array('ok' => false, 'code' => $code, 'message' => $message); }
function pg_cron_claim($name, $seconds = null) { $GLOBALS['calls'][] = 'claim'; return ($GLOBALS['case'] !== 'reconcile_locked'); }
function pg_cron_release($name) { $GLOBALS['calls'][] = 'release'; }

function pg_os_get($config, $key, $target = null, $options = array())
{
	$GLOBALS['calls'][] = 'get ' . $key;
	file_put_contents($target, 'twelve bytes');

	if (in_array($GLOBALS['case'], array('back_renamed', 'back_taken'), true)) {
		// The rename door skips the missing file and renames the row only.
		$GLOBALS['row_name'] = 'renamed.jpg';
	}

	if ($GLOBALS['case'] === 'back_taken') {
		// A new upload took the freed name.
		file_put_contents(FILE_DIRECTORY_PATH . '/photo.jpg', 'new upload');
	}

	return array('ok' => true, 'size' => 12);
}

function db_items($sql)
{
	$GLOBALS['calls'][] = 'rows';
	return array(array('id' => 5, 'name' => 'photo.jpg'));
}

function db_q($sql, $params = array())
{
	if (strpos($sql, 'UPDATE files') === 0) {
		$GLOBALS['calls'][] = 'mark';

		if (isset($params[2]) && ($params[2] === $GLOBALS['row_name'])) {
			$GLOBALS['row_local'] = true;
		}

		return true;
	}
	throw new Exception('unexpected db_q: ' . $sql);
}

function db_value($sql)
{
	$home = !empty($GLOBALS['row_local']) && (strpos($sql, "name = '" . $GLOBALS['row_name'] . "'") !== false);
	return $home ? '1' : '0';
}

require $pg_dir . '/includes/fn/file_storage.php';

if (strpos($GLOBALS['case'], 'reconcile') === 0) {
	file_put_contents(FILE_DIRECTORY_PATH . '/photo.jpg', 'replaced');
	$result = pg_file_storage_reconcile_run(500);
} else {
	$result = pg_file_back_one(array('enabled' => true), array('id' => 5, 'name' => 'photo.jpg', 'storage_key' => 'files/5/photo.jpg'));
}

$left = array();

foreach (scandir(FILE_DIRECTORY_PATH) as $entry) {
	if (($entry !== '.') && ($entry !== '..')) {
		$left[$entry] = file_get_contents(FILE_DIRECTORY_PATH . '/' . $entry);
		unlink(FILE_DIRECTORY_PATH . '/' . $entry);
	}
}

echo json_encode(array('calls' => $GLOBALS['calls'], 'result' => $result, 'left' => $left));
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
	@rmdir($dir . '/files');
	@rmdir($dir);

	$result = json_decode(implode("\n", $lines), true);

	if (($code !== 0) || !is_array($result) || !isset($result['calls'])) {
		return array('error' => implode("\n", $lines));
	}

	return $result;
}

// A plain bring-back writes the bytes under the name and marks the row.
function test_file_storage_back_race_plain_bring_back()
{
	$run = file_storage_back_race_test_run('back');

	if ($run === null) {
		pg_assert_true(true, 'PHP cannot be started again here');
		return;
	}

	pg_assert_false(isset($run['error']), isset($run['error']) ? $run['error'] : '');
	pg_assert_true(!empty($run['result']['ok']));
	pg_assert_same(array('photo.jpg' => 'twelve bytes'), $run['left']);
}

// Renamed while fetched: the row is not set local under a name with no
// file; the bytes written under the old name go again, and the row stays
// stored for the next pass.
function test_file_storage_back_race_rename_during_fetch_keeps_the_row_stored()
{
	$run = file_storage_back_race_test_run('back_renamed');

	if ($run === null) {
		pg_assert_true(true, 'PHP cannot be started again here');
		return;
	}

	pg_assert_false(isset($run['error']), isset($run['error']) ? $run['error'] : '');
	pg_assert_true(empty($run['result']['ok']), 'the bring-back fails');
	pg_assert_same('changed', $run['result']['code']);
	pg_assert_same(array(), $run['left'], 'no file left under a name no row holds');
}

// A file another door wrote under the name during the fetch is never
// written over nor deleted.
function test_file_storage_back_race_keeps_a_file_written_meanwhile()
{
	$run = file_storage_back_race_test_run('back_taken');

	if ($run === null) {
		pg_assert_true(true, 'PHP cannot be started again here');
		return;
	}

	pg_assert_false(isset($run['error']), isset($run['error']) ? $run['error'] : '');
	pg_assert_true(empty($run['result']['ok']));
	pg_assert_same(array('photo.jpg' => 'new upload'), $run['left']);
}

// The reconcile pass takes the move job's lock and gives it back.
function test_file_storage_back_race_reconcile_takes_the_lock()
{
	$run = file_storage_back_race_test_run('reconcile');

	if ($run === null) {
		pg_assert_true(true, 'PHP cannot be started again here');
		return;
	}

	pg_assert_false(isset($run['error']), isset($run['error']) ? $run['error'] : '');
	pg_assert_same('claim', $run['calls'][0]);
	pg_assert_true(in_array('mark', $run['calls'], true), 'the replaced file is set back to local');
	pg_assert_same('release', end($run['calls']));
	pg_assert_same(1, $run['result']);
}

// While a move holds the lock, the reconcile pass reads and changes nothing.
function test_file_storage_back_race_reconcile_waits_for_the_move()
{
	$run = file_storage_back_race_test_run('reconcile_locked');

	if ($run === null) {
		pg_assert_true(true, 'PHP cannot be started again here');
		return;
	}

	pg_assert_false(isset($run['error']), isset($run['error']) ? $run['error'] : '');
	pg_assert_same(array('claim'), $run['calls']);
	pg_assert_same(0, $run['result']);
}
