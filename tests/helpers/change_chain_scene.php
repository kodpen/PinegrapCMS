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
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/change_chain_run.php') . ' ' . escapeshellarg($scene) . ' 2>&1', $lines);
	$ran = json_decode(implode("\n", $lines), true);
	pg_assert_true(is_array($ran), implode("\n", $lines));

	return $ran;
}
