<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs a piece of a test inside one minute or one day, for a test whose
 * product code reads the clock itself and so cannot be given a fixed time.
 * Not a test file: a test requires it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// A day turns on a quarter of an hour of UTC in every time zone, whichever
// one the run or a process it starts works in.
const PG_TEST_ONE_MINUTE = 60;
const PG_TEST_ONE_DAY = 900;

/**
 * What $run gives when the clock did not turn while it ran: a run that a turn
 * fell into is made again. The last of five is given back as it is.
 *
 * @param int           $seconds PG_TEST_ONE_MINUTE or PG_TEST_ONE_DAY
 * @param callable      $run     prepares, runs and reads what is expected
 * @param callable|null $clock   the clock, for this helper's own test
 */
function pg_test_in_one($seconds, $run, $clock = null)
{
	$clock = ($clock === null) ? 'time' : $clock;

	for ($try = 1; ; $try++) {
		$before = intdiv((int) $clock(), $seconds);
		$result = $run();

		if (($try === 5) || (intdiv((int) $clock(), $seconds) === $before)) {
			return $result;
		}
	}
}
