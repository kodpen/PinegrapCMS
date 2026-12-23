<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs a piece of PHP as on a full disk, for the tests: a separate process
 * whose files cannot grow past a size (ulimit -f), so a write stores what
 * fits and fails for the rest, as it does when the space runs out.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

/**
 * Runs $code in a separate PHP process with the function modules loaded and
 * no file allowed past $kilobytes. $arguments reach it as $argv[1] and on; it
 * echoes its answer as JSON.
 *
 * @param string $code
 * @param array  $arguments
 * @param int    $kilobytes
 * @return mixed the decoded answer, what was printed when it is no JSON, or
 *               null where the limit cannot be set (Windows, no exec())
 */
function pg_test_full_disk_run($code, $arguments = array(), $kilobytes = 8)
{
	if ((DIRECTORY_SEPARATOR === '\\') || !function_exists('exec')) {
		return null;
	}

	$runner = tempnam(sys_get_temp_dir(), 'pg_full_disk_');
	file_put_contents($runner, '<?php error_reporting(0); require ' . var_export(PG_FUNCTIONS_DIR . '/functions.php', true) . '; ' . $code);

	// ulimit -f counts 512 byte blocks in sh. Without the trap the signal
	// that comes with the limit would end the process.
	$command = "trap '' XFSZ; ulimit -f " . ((int) $kilobytes * 2) . '; exec ' . escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($runner);

	foreach ($arguments as $argument) {
		$command .= ' ' . escapeshellarg((string) $argument);
	}

	$lines = array();
	exec('sh -c ' . escapeshellarg($command) . ' 2>&1', $lines);
	@unlink($runner);

	$output = implode("\n", $lines);
	$answer = json_decode($output, true);

	return ($answer === null) ? $output : $answer;
}

// A new empty folder for one test's files.
function pg_test_full_disk_folder()
{
	$folder = sys_get_temp_dir() . '/pg_full_disk_' . uniqid();
	mkdir($folder);

	return $folder;
}

// Removes the folder and lists what was in it, name => size.
function pg_test_full_disk_clean($folder)
{
	$left = array();

	foreach (array_diff(scandir($folder), array('.', '..')) as $name) {
		$left[$name] = filesize($folder . '/' . $name);
		unlink($folder . '/' . $name);
	}

	rmdir($folder);

	return $left;
}
