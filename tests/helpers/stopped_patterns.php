<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * For tests: what a function answers while patterns give up before the end of
 * a text, as they do on one they cannot read.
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
 * Drops the patterns PHP keeps compiled: one compiled with JIT goes on without
 * counting its steps, whatever pcre.jit says later. Once for each test.
 *
 * @param string $test
 * @return void
 */
function pg_test_patterns_dropped($test)
{
	static $dropped = array();

	if (isset($dropped[$test])) {
		return;
	}

	$dropped[$test] = true;

	// PHP keeps 4096 and drops an eighth of them, the oldest, when full.
	for ($i = 0; $i < 9000; $i++) {
		preg_match('/' . $i . '/', '');
	}
}

/**
 * What $do answers while a pattern gives up after $steps steps.
 *
 * @param callable $do
 * @param int      $steps pcre.backtrack_limit, 0 for every pattern at once
 * @return mixed
 */
function pg_test_patterns_stopped($do, $steps = 0)
{
	$limit = ini_get('pcre.backtrack_limit');
	$jit = ini_get('pcre.jit');
	ini_set('pcre.jit', '0');
	pg_test_patterns_dropped((string) (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 2)[1]['function'] ?? ''));
	ini_set('pcre.backtrack_limit', (string) $steps);

	try {
		return $do();
	} finally {
		ini_set('pcre.backtrack_limit', $limit);
		ini_set('pcre.jit', $jit);
	}
}
