<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs what a return opened from a statement of withdrawal says of its money
 * and of its period, day by day, on the shop of withdrawal_staff_world.php.
 * Prints one line of JSON.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

namespace PgWithdrawalStaff;

if (PHP_SAPI !== 'cli') {
	exit;
}

require_once(__DIR__ . '/withdrawal_staff_world.php');

function pg_return_order_payments($order_ids) { return array(); }
function pg_return_payment_unrecorded($return, $payment) { return false; }

// Every reader's answer about return $id on a day of December: its day and
// whether it may wait, the statement's, and the bells rung that day.
function read_on($day, $id = 1)
{
	db::$now = strtotime('2026-12-01 12:00:00') + ($day - 1) * 86400;
	db::$told = array();
	pg_return_remind_refunds();
	$return = pg_return_load($id);
	$statement = pg_withdrawal_load((int) $return['withdrawal_id']);

	return array((string) substr(pg_return_refund_due($return, 'complete', 1000), 5), pg_return_refund_waits($return),
		$statement ? (string) substr(pg_withdrawals_money_due(array($statement))[(int) $statement['id']]['day'], 5) : null,
		array_map(function ($line) { return (string) substr($line, strrpos($line, ' ') + 1); }, db::$told));
}

function stamp($column, $day, $status, $id = 1)
{
	db::$con->exec("UPDATE order_returns SET status = '" . $status . "', " . $column . ' = ' . (strtotime('2026-12-01 12:00:00') + ($day - 1) * 86400) . ' WHERE id = ' . $id);
}

$out = array();

// Stated on the 10th: due on the 24th. The goods leave on the 28th.
shop(array(9 => $now - 2 * $day));
$id = state(array(11 => 2));
open($id, 9);
$out['late goods'] = array('10' => read_on(10), '22' => read_on(22), '27' => read_on(27));
stamp('shipped_at', 28, 'shipped');
$out['late goods'] += array('28' => read_on(28), '29' => read_on(29), '30' => read_on(30));
stamp('refunded_at', 30, 'refunded');
$out['late goods']['31'] = read_on(31);

// The goods leave on the 12th.
db::$now = $now;
shop(array(9 => $now - 2 * $day));
open(state(array(11 => 2)), 9);
stamp('shipped_at', 12, 'shipped');
$out['early goods'] = array('12' => read_on(12), '21' => read_on(21), '24' => read_on(24), '25' => read_on(25));

// A return of its own keeps 14 days after its parcel.
db::$now = $now;
shop(array(9 => $now - 2 * $day));
pg_return_create(5, 9, array(11 => 1), 'changed_mind', '', array('source' => 'panel', 'user_id' => 7));
$out['own'] = array(read_on(11));
stamp('shipped_at', 12, 'shipped');
$out['own'][] = read_on(13);

// Two statements, each with its return: only the one whose goods left binds.
db::$now = $now;
shop(array(9 => $now - 2 * $day));
$first = state(array(11 => 1));
$second = state(array(11 => 2), 5 * $day);
open($first, 9);
open($second, 9);
stamp('shipped_at', 11, 'shipped', 2);
$out['two statements'] = array(read_on(11, 1), read_on(11, 2));

// Read for one statement and for both, the queries of each.
$both = pg_withdrawals_of_order(5);
$queries = function (callable $read) { $before = db::$queries; $read(); return db::$queries - $before; };
$rows = db_items('SELECT * FROM order_returns');
$out['queries'] = array(
	$queries(function () use ($both) { pg_withdrawals_money_due(array_slice($both, 0, 1)); }), $queries(function () use ($both) { pg_withdrawals_money_due($both); }),
	$queries(function () use ($rows) { pg_return_rows_stated(array_merge($rows, $rows, $rows)); }), $queries(function () { pg_return_rows_stated(array(array('id' => 1, 'withdrawal_id' => '0'), array('id' => 2))); }),
	$queries(function () use ($rows) { foreach (pg_return_rows_stated($rows) as $row) { pg_return_refund_due($row, 'complete', 1000); } }),
);

// The parts of a statement: one address's goods left, the other's were never
// sent, and staff have not answered.
db::$now = $now;
shop(array(9 => $now - 2 * $day));
$id = state('whole');
open($id, 9);
$due = function () use ($id) { return pg_withdrawals_money_due(array(pg_withdrawal_load($id)))[$id]; };
$out['part answered'] = array($due());
stamp('shipped_at', 11, 'shipped');
$out['part answered'][] = $due();
pg_withdrawal_mark_handled($id, 'Rest refunded', 7);
$out['part answered'][] = $due();
stamp('refunded_at', 12, 'refunded');
$out['part answered'][] = $due();

// The period: no arrival recorded, then one recorded long before it, then the
// order cancelled.
db::$now = $now;
shop(array(), array(9, 10));
open(state(array(11 => 1)), 9);
$timing = function () { $timing = pg_return_statement_timing(pg_return_load(1)); return $timing ? $timing['late'] : null; };
$out['period'] = array($timing());
db::$con->exec('UPDATE ship_tos SET delivered_told_at = ' . ($now - 30 * $day));
$out['period'][] = $timing();
db::$con->exec("UPDATE orders SET status = 'cancelled'");
$out['period'][] = $timing();
$out['period'][] = pg_return_statement_timing(array('withdrawal_id' => '0'));

echo '@@RESULT@@' . json_encode($out);
