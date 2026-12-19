<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the upgrade loop, install_run_upgrades() in
 * includes/migrations/runner.php, run in a child process against a fake
 * database: a version whose number cannot be written is reported as that
 * version's failure; a run that waited for the lock starts from the version
 * the database holds once it has the lock; and a reported failure carries no
 * path of the server.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Runs $body after runner.php is loaded with a fake db layer, and returns what the
// body printed as JSON, or array('raw' => output) when it printed something else.
// $GLOBALS['fake'] holds the stored version ('version'), a statement to fail
// ('fail' => array(statement start, errno, error)), the writes and the steps run.
function upgrade_runner_test_run($body)
{
	$file = @tempnam(sys_get_temp_dir(), 'pgrunner');
	$log = @tempnam(sys_get_temp_dir(), 'pgrunnerlog');

	if (($file === false) || ($log === false)) {
		return null;
	}

	$script = <<<'PHP'
define('INSTALL_OR_UPDATE', true);

$GLOBALS['fake'] = array('version' => '9001.1', 'fail' => array(), 'writes' => array(), 'ran' => array());

function e($value) { return addslashes((string) $value); }

function lang($text)
{
	if (!is_array($text)) {
		return $text;
	}
	$out = $text['string'];
	foreach (array_values((array) $text['vars']) as $i => $var) {
		$out = str_replace('{var:' . ($i + 1) . '}', (string) $var, $out);
	}
	return $out;
}

// As db() does on a real site: a failed statement goes to the runner's safety net.
function upgrade_runner_test_query($sql)
{
	$fail = $GLOBALS['fake']['fail'];
	if ((count($fail) == 3) && (strpos($sql, $fail[0]) === 0)) {
		if (function_exists('install_query_failed') && install_query_failed($sql, $fail[1], $fail[2])) {
			return true;
		}
		return false;
	}
	return null;
}

function db($sql)
{
	$failed = upgrade_runner_test_query($sql);
	if ($failed !== null) {
		return $failed;
	}
	if (preg_match("/^UPDATE config SET version = '([^']+)'$/", $sql, $m)) {
		$GLOBALS['fake']['version'] = $m[1];
	}
	$GLOBALS['fake']['writes'][] = $sql;
	return true;
}

function db_value($sql)
{
	$failed = upgrade_runner_test_query($sql);
	if ($failed !== null) {
		return null;
	}
	if (strpos($sql, 'SELECT GET_LOCK(') === 0) {
		return '1';
	}
	if (strpos($sql, 'SELECT RELEASE_LOCK(') === 0) {
		return '1';
	}
	if ($sql == 'SELECT DATABASE()') {
		return 'pinegrap_test';
	}
	if ($sql == 'SELECT VERSION()') {
		return '8.0.36';
	}
	if (strpos($sql, 'SELECT version FROM config') === 0) {
		return $GLOBALS['fake']['version'];
	}
	throw new Exception('unexpected db_value: ' . $sql);
}

function upgrade_to_9001_2() { $GLOBALS['fake']['ran'][] = '9001.2'; }
function upgrade_to_9001_3() { $GLOBALS['fake']['ran'][] = '9001.3'; }

$versions = array(array('number' => '9001.1'), array('number' => '9001.2'), array('number' => '9001.3'));

require $pg_dir . '/includes/migrations/runner.php';

// the runner's own files in data/temp are put back as they were
$keep = array();
foreach (array(install_last_marker_file(), install_lock_marker_file()) as $kept) {
	$keep[$kept] = is_file($kept) ? file_get_contents($kept) : null;
}

$out = (function () use ($versions) {
PHP;

	$script .= "\n" . $body . "\n";

	$script .= <<<'PHP'
})();

foreach ($keep as $kept => $contents) {
	if ($contents === null) {
		@unlink($kept);
	} else {
		file_put_contents($kept, $contents);
	}
}

echo json_encode($out);
PHP;

	file_put_contents($file, '<?php' . "\n"
		. '$pg_dir = ' . var_export(PG_FUNCTIONS_DIR, true) . ";\n"
		. $script . "\n");

	$out = array();
	$code = 1;
	@exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=stdout -d error_reporting=-1 -d error_log=' . escapeshellarg($log) . ' ' . escapeshellarg($file), $out, $code);
	@unlink($file);
	@unlink($log);

	$result = json_decode(implode("\n", $out), true);

	return is_array($result) ? $result : array('raw' => implode("\n", $out));
}

// A version whose number cannot be written (the connection went away under a long
// step) is that version's failure: reported, left for the next run, and the loop
// still answers. It used to leave the loop as an uncaught exception.
function test_upgrade_runner_version_write_failure_is_reported()
{
	$result = upgrade_runner_test_run(<<<'PHP'
$GLOBALS['fake']['fail'] = array("UPDATE config SET version = '9001.2'", 2006, 'MySQL server has gone away');
$result = install_run_upgrades($versions, 0);
$last = install_last_read();
return array('result' => $result, 'version' => $GLOBALS['fake']['version'], 'last' => $last, 'active' => $GLOBALS['install_runner']['active']);
PHP
	);

	pg_assert_true(isset($result['result']), 'the loop answers: ' . (isset($result['raw']) ? $result['raw'] : ''));

	if (!isset($result['result'])) {
		return;
	}

	pg_assert_false($result['result']['ok'], 'the run failed');
	pg_assert_same('9001.2', $result['result']['failed'], 'at the version that could not be written');
	pg_assert_same(array(), $result['result']['applied'], 'nothing is reported as applied');
	pg_assert_contains('2006', $result['result']['error'], 'the MySQL error is said');
	pg_assert_same('9001.1', $result['version'], 'config.version stays at the last written version');
	pg_assert_same('9001.2', $result['last']['version'], 'the next screen says where the run stopped');
	pg_assert_false($result['active'], 'the safety net is off again');
}

// Two requests read config.version, one gets the lock and applies a version, the
// other gets the lock once it is free: it starts from what the database holds then,
// not from what it read before, so no version runs twice.
function test_upgrade_runner_starts_from_the_version_held_under_the_lock()
{
	$result = upgrade_runner_test_run(<<<'PHP'
// read as 9001.1 (key 0) before the lock; the other request has written 9001.2 since
$GLOBALS['fake']['version'] = '9001.2';
$result = install_run_upgrades($versions, 0, array('one' => true));
return array('result' => $result, 'ran' => $GLOBALS['fake']['ran'], 'version' => $GLOBALS['fake']['version']);
PHP
	);

	pg_assert_true(isset($result['result']), 'the loop answers: ' . (isset($result['raw']) ? $result['raw'] : ''));

	if (!isset($result['result'])) {
		return;
	}

	pg_assert_same(array('9001.3'), $result['ran'], 'the version the other request applied is not run again');
	pg_assert_same(array('9001.3'), $result['result']['applied'], 'only the next one is applied');
	pg_assert_true($result['result']['done'], 'and the database is at the last version');
	pg_assert_same('9001.3', $result['version'], 'config.version');
}

// What the database holds is only taken when it is a later version of the list: an
// unknown number, an earlier one or a failed read keep the key the caller gave.
function test_upgrade_runner_keeps_the_given_key_otherwise()
{
	$result = upgrade_runner_test_run(<<<'PHP'
$answers = array();
foreach (array('9001.1', '1999.9', '') as $stored) {
	$GLOBALS['fake'] = array_merge($GLOBALS['fake'], array('version' => $stored, 'ran' => array()));
	install_run_upgrades($versions, 0, array('one' => true));
	$answers[] = $GLOBALS['fake']['ran'];
}
$GLOBALS['fake'] = array_merge($GLOBALS['fake'], array('version' => '9001.1', 'ran' => array(), 'fail' => array('SELECT version FROM config', 1054, "Unknown column 'version'")));
$failed_read = install_run_upgrades($versions, 0, array('one' => true));
$answers[] = $GLOBALS['fake']['ran'];
return array('answers' => $answers, 'failed_read_ok' => $failed_read['ok']);
PHP
	);

	pg_assert_true(isset($result['answers']), 'the loop answers: ' . (isset($result['raw']) ? $result['raw'] : ''));

	if (!isset($result['answers'])) {
		return;
	}

	pg_assert_same(array('9001.2'), $result['answers'][0], 'the same version: from the given key');
	pg_assert_same(array('9001.2'), $result['answers'][1], 'a number the list does not hold: from the given key');
	pg_assert_same(array('9001.2'), $result['answers'][2], 'no number: from the given key');
	pg_assert_same(array('9001.2'), $result['answers'][3], 'a read that fails: from the given key');
	pg_assert_true($result['failed_read_ok'], 'and the run goes on');
}

// A failure is shown on the screen, written to data/temp/upgrade_last.json and to the
// progress file: the paths of the server in a PHP message are cut down to the file
// inside the software, and a stack trace is left out.
function test_upgrade_runner_failure_text_has_no_server_path()
{
	$result = upgrade_runner_test_run(<<<'PHP'
$root = realpath($GLOBALS['pg_dir']);
$plain = install_error_text('Call to undefined function x() in ' . $root . '/includes/migrations/2026.11.0.php:12' . "\nStack trace:\n#0 " . $root . '/install/index.php(7127): y()');
$windows = install_error_text('Cannot redeclare f() (previously declared in ' . str_replace('/', '\\', $root) . '\\includes\\fn\\core.php:3)');
$site = install_error_text('include(' . dirname($root) . '/index.php): Failed to open stream');
return array('plain' => $plain, 'windows' => $windows, 'site' => $site, 'root' => $root);
PHP
	);

	pg_assert_true(isset($result['plain']), 'the helper answers: ' . (isset($result['raw']) ? $result['raw'] : ''));

	if (!isset($result['plain'])) {
		return;
	}

	pg_assert_same('Call to undefined function x() in includes/migrations/2026.11.0.php:12', $result['plain'], 'the file inside the software, no stack trace');
	pg_assert_same('Cannot redeclare f() (previously declared in includes\\fn\\core.php:3)', $result['windows'], 'a Windows path');
	pg_assert_same('include(index.php): Failed to open stream', $result['site'], 'a path of the site above the software');
}

function test_upgrade_runner_failed_step_message_has_no_server_path()
{
	$result = upgrade_runner_test_run(<<<'PHP'
$GLOBALS['step_root'] = realpath($GLOBALS['pg_dir']);
function upgrade_to_9001_4() { throw new InstallUpgradeException('failed in ' . $GLOBALS['step_root'] . '/includes/fn/core.php'); }
$GLOBALS['fake']['version'] = '9001.3';
$versions[] = array('number' => '9001.4');
$result = install_run_upgrades($versions, 2);
return array('result' => $result, 'last' => install_last_read(), 'root' => $GLOBALS['step_root']);
PHP
	);

	pg_assert_true(isset($result['result']), 'the loop answers: ' . (isset($result['raw']) ? $result['raw'] : ''));

	if (!isset($result['result'])) {
		return;
	}

	pg_assert_same('9001.4', $result['result']['failed'], 'the step failed');
	pg_assert_same('failed in includes/fn/core.php', $result['result']['error'], 'the answer names the file inside the software');
	pg_assert_false(strpos($result['last']['message'], $result['root']) !== false, 'upgrade_last.json holds no server path');
}
