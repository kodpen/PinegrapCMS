<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The time of a piece of PHP weighed against a fixed piece of work done in
 * the same process, so that a speed test does not depend on the machine.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The process's own CPU time so far in seconds, user plus system, or null
// where getrusage() is missing or gives no times. Windows has the function
// since PHP 7 with fewer fields, so each one is read only when it is there.
function pg_test_cpu_seconds()
{
	$usage = function_exists('getrusage') ? @getrusage() : false;

	if (!is_array($usage) || !isset($usage['ru_utime.tv_sec'])) {
		return null;
	}

	$seconds = 0.0;

	foreach (array('ru_utime', 'ru_stime') as $kind) {
		if (isset($usage[$kind . '.tv_sec'])) {
			$seconds += (float) $usage[$kind . '.tv_sec'];
		}

		if (isset($usage[$kind . '.tv_usec'])) {
			$seconds += (float) $usage[$kind . '.tv_usec'] / 1000000;
		}
	}

	return $seconds;
}

// The fixed piece of work: function calls over a table of arrays, as the
// code weighed with it does.
function pg_test_fixed_work()
{
	$table = array();

	for ($i = 0; $i < 20000; $i++) {
		$table[$i] = array($i % 7 => (float) $i, 'k' . ($i % 11) => $i);
	}

	$total = 0.0;

	for ($round = 0; $round < 5; $round++) {
		foreach ($table as $key => $row) {
			foreach ($row as $value) {
				$total += max($value, $key);
			}
		}
	}

	return $total;
}

// How many times the fixed work $run takes, in CPU time (in wall clock time
// where the system gives none). The two are measured in turn, five times,
// and the fastest of each is weighed: other work on the machine only ever
// adds time.
function pg_test_cpu_weight($run)
{
	$fastest = array(null, null);

	for ($try = 0; $try < 5; $try++) {
		foreach (array('pg_test_fixed_work', $run) as $which => $work) {
			$wall = microtime(true);
			$cpu = pg_test_cpu_seconds();
			$work();
			$end = pg_test_cpu_seconds();
			$took = (($cpu !== null) && ($end !== null)) ? $end - $cpu : microtime(true) - $wall;
			$fastest[$which] = ($fastest[$which] === null) ? $took : min($fastest[$which], $took);
		}
	}

	return $fastest[1] / max($fastest[0], 0.000001);
}
