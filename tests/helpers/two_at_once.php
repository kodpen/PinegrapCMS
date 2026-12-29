<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Two requests at the same moment, in the second process of a test with an
 * SQLite database in $pdo: test_at_once() runs the first one and lets the
 * other in just before a named statement of it. A named lock the first one
 * holds makes the other wait until the first is done, as the database server
 * does. The including script has PG_FUNCTIONS_DIR.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

require_once __DIR__ . '/sqlite.php';

$test_locks = array();
$test_other = null;
$test_inside = $test_waits = false;

/**
 * The locks of the database server, on an SQLite connection. A request that
 * meets a held lock is stopped here and run again by test_at_once().
 */
function test_locks_on($pdo)
{
	pg_test_sqlite_function($pdo, 'GET_LOCK', function ($name) {
		global $test_locks, $test_inside, $test_waits;

		if ($test_inside && isset($test_locks[$name])) {
			$test_waits = true;

			throw new RuntimeException('waits');
		}

		$test_locks[$name] = true;

		return 1;
	});
	pg_test_sqlite_function($pdo, 'RELEASE_LOCK', function ($name) {
		global $test_locks;

		$held = isset($test_locks[$name]);
		unset($test_locks[$name]);

		return $held ? 1 : null;
	});
}

/**
 * The connection, told of each statement before it runs.
 */
class test_two_connection
{
	private $pdo;

	function __construct($pdo) { $this->pdo = $pdo; }

	function __call($name, $values) { return $this->pdo->$name(...$values); }

	function prepare($sql) { test_statement($sql); return $this->pdo->prepare($sql); }

	function query($sql) { test_statement($sql); return $this->pdo->query($sql); }
}

function test_statement($sql)
{
	global $test_other, $test_inside, $test_waits;

	if (($test_other === null) || !preg_match($test_other[0], ltrim($sql))) {
		return;
	}

	$other = $test_other[1];
	$test_other = null;
	$test_inside = true;

	try {
		$other();
	} catch (Throwable $stopped) {
		if (!$test_waits) {
			throw $stopped;
		}
	}

	$test_inside = false;
}

/**
 * Runs $first and lets $other in before its first statement like $before.
 *
 * @return string 'waited' when the other one was held back until the first
 *                was done, 'met' when it ran in the middle, 'missed' when no
 *                such statement came
 */
function test_at_once($before, $first, $other)
{
	global $test_other, $test_waits, $test_locks;

	$test_other = array($before, $other);
	$test_waits = false;
	$first();
	$missed = ($test_other !== null);
	$test_other = null;

	if ($test_waits) {
		$other();
	}

	return ($test_locks ? 'left a lock: ' : '') . ($missed ? 'missed' : ($test_waits ? 'waited' : 'met'));
}

test_locks_on($pdo);
pg_test_sqlite_function($pdo, 'GREATEST', 'max');
$pdo = new test_two_connection($pdo);
