<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Two requests of one visit pay the same order: runs what each leaves of the
 * order's stock hold, with the table as an array, and prints the units held
 * after each step as JSON.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

define('PG_FUNCTIONS_DIR', dirname(__DIR__, 2) . '/pinegrap');

$GLOBALS['held'] = array();
$_SESSION = array();

function pg_schema_has($table, $column = null)
{
	return true;
}

function pg_db_not_keeping($work)
{
	return $work();
}

function db($sql)
{
	if (preg_match("/^DELETE FROM stock_holds WHERE order_id = '(\d+)'$/", $sql, $part) === 1) {
		unset($GLOBALS['held'][$part[1]]);
	}
}

require PG_FUNCTIONS_DIR . '/includes/fn/stock_holds.php';

$steps = array();
$note = function ($step) use (&$steps) {
	$steps[$step] = $GLOBALS['held'][42] ?? 0;
};

// Another order's units are nobody's business here.
$GLOBALS['held'] = array(42 => 1, 43 => 5);

// The second request finds the order's lock taken, and its shopper is back at
// the cart while the first one still waits for the service.
pg_stock_hold_unclear(42, true);
pg_stock_hold_release_left(42);
$note('second came in between');

// The first request is refused for good (submit_order.php).
pg_stock_hold_unclear(42, false);
pg_stock_hold_release(42);
$note('first refused');

// A payment nobody knows the result of, then one that was only left.
$GLOBALS['held'][42] = 1;
pg_stock_hold_unclear(42, true);
pg_stock_hold_release_left(42);
$note('unclear');
pg_stock_hold_release_left(43);
$note('another cart opened');
pg_stock_hold_unclear(42, false);
pg_stock_hold_release_left(42);
$note('left');

echo json_encode(array('steps' => $steps, 'other' => $GLOBALS['held'][43] ?? 0));
