<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Starts tests/helpers/change_chain_run.php with a scene for the tests of a
 * chain of proposed changes. Not a test file: a test requires it.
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
 * @param string $scene PHP that returns a value, as change_chain_run.php says
 * @return array|null out (what it returned), did (what was written, in
 *                    order), told (the lines posted), log; null where PHP
 *                    cannot be started or has no SQLite
 */
function pg_test_change_chain($scene)
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '') || !extension_loaded('pdo_sqlite')) {
		return null;
	}

	$lines = array();
	// Before PHP 8 escapeshellarg() drops letters outside ASCII in the C locale.
	setlocale(LC_CTYPE, 'C.UTF-8');
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/change_chain_run.php') . ' ' . escapeshellarg($scene) . ' 2>&1', $lines);
	$ran = json_decode(implode("\n", $lines), true);
	pg_assert_true(is_array($ran), implode("\n", $lines));

	return $ran;
}

/**
 * Runs scenes at the same time, each a process of its own, on one site.
 *
 * @param string   $folder an empty folder, for the site's database and locks
 * @param string[] $scenes as of pg_test_change_chain(); each may call
 *                         together($folder, $how_many) to wait for the others
 * @return array[]|null each what pg_test_change_chain() answers
 */
function pg_test_change_chain_beside($folder, $scenes)
{
	if (!function_exists('proc_open') || !defined('PHP_BINARY') || (PHP_BINARY === '') || !extension_loaded('pdo_sqlite')) {
		return null;
	}

	$running = array();

	foreach ($scenes as $key => $scene) {
		setlocale(LC_CTYPE, 'C.UTF-8');
		$command = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/change_chain_run.php') . ' ' . escapeshellarg($scene) . ' ' . escapeshellarg($folder) . ' 2>&1';
		$running[$key] = array('process' => proc_open($command, array(1 => array('pipe', 'w')), $pipes), 'out' => $pipes[1]);
	}

	return array_map(function ($one) {
		$text = stream_get_contents($one['out']);
		fclose($one['out']);
		proc_close($one['process']);
		$ran = json_decode($text, true);

		return is_array($ran) ? $ran : array('out' => null, 'text' => $text);
	}, $running);
}
