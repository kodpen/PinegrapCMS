<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for tools/sandbox_license_key.php and the lines of
 * tools/setup_sandbox.sh around it: the key of PINEGRAP_LICENSE_KEY is saved
 * normalised, and neither the value nor a part of it is printed or reaches
 * another command, also under bash -x. Every key here is made up. The save in
 * the database itself is not run here, there is none.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Returns before it saves anything when PG_TEST_RUNNER is set.
require_once(dirname(__DIR__) . '/tools/sandbox_license_key.php');

function sandbox_license_key_test_script()
{
	return (string) file_get_contents(dirname(__DIR__) . '/tools/setup_sandbox.sh');
}

// No four characters in a row of the value are in the text, dashes and case
// aside.
function sandbox_license_key_test_hidden($value, $text, $message)
{
	$value = pg_license_key_normalize($value);
	$text = strtoupper(str_replace('-', '', $text));

	for ($at = 0; $at <= (strlen($value) - 4); $at++) {
		if (strpos($text, substr($value, $at, 4)) !== false) {
			pg_assert_true(false, $message . ': a part of the value is in it');
			return;
		}
	}

	pg_assert_true(true, $message);
}

function test_sandbox_license_key_saves_the_normalised_key()
{
	$saved = array();
	$save = function ($key) use (&$saved) {
		$saved[] = $key;
		return true;
	};

	pg_assert_same(array('licence key set', 0), sandbox_license_key_run(' zq7x-wv8y-kj9h-tr6p ', $save));
	pg_assert_same(array('ZQ7XWV8YKJ9HTR6P'), $saved);
}

function test_sandbox_license_key_without_a_key_saves_nothing()
{
	$save = function () {
		throw new Exception('called');
	};

	pg_assert_same(array('no licence key in the environment', 0), sandbox_license_key_run(false, $save));
	pg_assert_same(array('no licence key in the environment', 0), sandbox_license_key_run('', $save));

	foreach (array('   ', 'ZQ7X-WV8Y-KJ9H', 'ZQ7X-WV8Y-KJ9H-TR6O', 'ZQ7X-WV8Y-KJ9H-TR6P-2') as $value) {
		list($line, $code) = sandbox_license_key_run($value, $save);

		pg_assert_same('PINEGRAP_LICENSE_KEY has not the shape of a licence key and was not saved', $line);
		pg_assert_same(0, $code);
	}
}

function test_sandbox_license_key_a_failed_save_says_nothing_of_the_key()
{
	$expected = array('the licence key could not be saved in the database', 1);

	pg_assert_same($expected, sandbox_license_key_run('ZQ7XWV8YKJ9HTR6P', function () {
		return false;
	}));
	pg_assert_same($expected, sandbox_license_key_run('ZQ7XWV8YKJ9HTR6P', function ($key) {
		throw new Exception('near ' . $key);
	}));
}

// bash -x shows every expansion, so the script only names the variable: once
// to take it out of the environment, before it starts anything, and once for
// the step that saves it.
function test_sandbox_license_key_script_never_expands_the_variable()
{
	$lines = array_values(preg_grep('/^\s*[^#\s].*PINEGRAP_LICENSE_KEY/', explode("\n", sandbox_license_key_test_script())));

	pg_assert_same(array('export -n PINEGRAP_LICENSE_KEY', "\texport PINEGRAP_LICENSE_KEY"), $lines);

	$script = sandbox_license_key_test_script();
	$out = strpos($script, "\nexport -n PINEGRAP_LICENSE_KEY\n");

	pg_assert_true($out < strpos($script, 'apt-get update'), 'before the first program');
	pg_assert_true(strpos($script, 'if [ "$TABLE_COUNT" -lt 50 ]') < strpos($script, 'tools/sandbox_license_key.php"'), 'saved after the schema is proven');
}

// The script's own lines, run by bash -x in a tree whose config.php names no
// database, so nothing can be saved wherever the suite runs.
function test_sandbox_license_key_script_lines_under_xtrace()
{
	if (DIRECTORY_SEPARATOR !== '/') {
		return;
	}

	preg_match('/^export -n PINEGRAP_LICENSE_KEY$/m', sandbox_license_key_test_script(), $out);
	preg_match('/^\(\n\texport PINEGRAP_LICENSE_KEY\n.*?^\) .*?$/ms', sandbox_license_key_test_script(), $save);
	pg_assert_true(isset($out[0], $save[0]), 'the lines were found');

	$root = sys_get_temp_dir() . '/pg_sandbox_key_' . bin2hex(random_bytes(6));
	$files = array(
		'tools/sandbox_license_key.php' => (string) file_get_contents(dirname(__DIR__) . '/tools/sandbox_license_key.php'),
		'pinegrap/data/config.php'      => '<?php ?>',
		'pinegrap/functions.php'        => '<?php require ' . var_export(PG_FUNCTIONS_DIR . '/functions.php', true) . ';',
		'run.sh'                        => "set -euo pipefail\nROOT=" . escapeshellarg($root) . "\nphp() { " . escapeshellarg(PHP_BINARY) . " \"\$@\"; }\n"
			. $out[0] . "\nenv > \"\$ROOT/seen\"\n" . str_replace('exec php', 'php', $save[0]) . "\nenv >> \"\$ROOT/seen\"\n",
	);

	foreach (array('tools', 'pinegrap/data') as $folder) {
		mkdir($root . '/' . $folder, 0700, true);
	}

	foreach ($files as $name => $content) {
		file_put_contents($root . '/' . $name, $content);
	}

	$run = function ($key) use ($root) {
		$env = getenv();
		unset($env['PINEGRAP_LICENSE_KEY']);

		if ($key !== null) {
			$env['PINEGRAP_LICENSE_KEY'] = $key;
		}

		$process = proc_open('bash -x ' . escapeshellarg($root . '/run.sh') . ' 2>&1', array(1 => array('pipe', 'w')), $pipes, null, $env);
		$output = stream_get_contents($pipes[1]);
		fclose($pipes[1]);

		return array($output, proc_close($process));
	};

	list($output, $code) = $run(null);
	pg_assert_contains('no licence key in the environment', $output);
	pg_assert_same(0, $code);

	foreach (array('ZQ7X-WV8Y-KJ9H-TR6P' => 'the licence key could not be saved in the database', 'ZQ7X-WV8Y-KJ9H' => 'has not the shape of a licence key') as $key => $line) {
		list($output, $code) = $run($key);

		pg_assert_contains($line, $output);
		pg_assert_same(0, $code, 'the script goes on');
		sandbox_license_key_test_hidden($key, $output, 'the output');
		pg_assert_false(strpos((string) file_get_contents($root . '/seen'), 'PINEGRAP_LICENSE_KEY'), 'no other command sees the variable');
	}

	foreach (array_merge(array_keys($files), array('seen')) as $name) {
		unlink($root . '/' . $name);
	}

	foreach (array('tools', 'pinegrap/data', 'pinegrap', '') as $folder) {
		rmdir(rtrim($root . '/' . $folder, '/'));
	}
}
