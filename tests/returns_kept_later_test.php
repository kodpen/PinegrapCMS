<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the later return of a part the buyer kept of a returned set
 * (includes/fn/returns_kept_later.php, includes/erp/return_kept_later.php):
 * how many units can come back, what they give back, who may ask, and how the
 * return invoice, the stock and the reports count them.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/returns_only_sent_test.php');
require_once(__DIR__ . '/helpers/source_reader.php');
require_once(__DIR__ . '/helpers/php_run.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/returns.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/return_kept_later.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/stock.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_profit_returns.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_exchange_lines.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/tax_report.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/returns_stock.php');

// A row of a returned set's part: $units of the part came with the sets (or
// come back now, with 0 sets) and $kept of them stayed with the buyer.
function returns_kept_later_test_row($return_id, $sets, $units, $kept, $amount = 0, array $more = array())
{
	return $more + array('return_id' => $return_id, 'status' => 'refunded', 'shipped_at' => 0, 'received_at' => 100 * $return_id, 'refunded_at' => 100 * $return_id,
		'order_item_id' => 12, 'item_quantity' => $sets, 'product_id' => 90, 'quantity' => $units, 'kept_quantity' => $kept, 'kept_amount' => $amount);
}

// What the later returns of one part give back, one after another.
function returns_kept_later_test_worths(array $rows, $step = 1)
{
	$state = pg_return_later_states($rows)[12][90];
	$worths = array();

	foreach (array_keys($state['later']) as $id) {
		$worths[$id] = pg_return_later_worth($state, $id, $step);
	}

	return $worths;
}

function test_returns_kept_later_units_left()
{
	$open = function (array $rows) {
		return pg_return_later_states($rows)[12][90]['open'] ?? null;
	};
	$first = returns_kept_later_test_row(1, 1, 3, 3, 3000);

	pg_assert_same(3, $open(array($first)));
	pg_assert_same(1, $open(array($first, returns_kept_later_test_row(2, 0, 2, 0))), 'some of them came back');
	pg_assert_same(0, $open(array($first, returns_kept_later_test_row(2, 0, 3, 0))), 'all of them');
	pg_assert_same(1, $open(array($first, returns_kept_later_test_row(2, 0, 3, 1))), 'one of the three did not arrive');
	pg_assert_same(3, $open(array($first, returns_kept_later_test_row(2, 0, 3, 0, 0, array('status' => 'rejected', 'received_at' => 0, 'refunded_at' => 0)))), 'refused');
	pg_assert_same(5, $open(array($first, returns_kept_later_test_row(2, 1, 3, 2, 2000))), 'two sets of one line, returned one by one');
	pg_assert_same(null, $open(array(returns_kept_later_test_row(1, 1, 3, 0))), 'nothing was kept');
}

function test_returns_kept_later_gives_back_the_share_taken_off()
{
	$first = returns_kept_later_test_row(1, 1, 3, 3, 1000);

	pg_assert_same(array(2 => 1000), returns_kept_later_test_worths(array($first, returns_kept_later_test_row(2, 0, 3, 0))), 'all units');
	pg_assert_same(array(2 => 667), returns_kept_later_test_worths(array($first, returns_kept_later_test_row(2, 0, 2, 0))), 'some');
	pg_assert_same(array(2 => 333, 3 => 334, 4 => 333), returns_kept_later_test_worths(array($first,
		returns_kept_later_test_row(2, 0, 1, 0), returns_kept_later_test_row(3, 0, 1, 0), returns_kept_later_test_row(4, 0, 1, 0))), 'one by one: 10.00, not a cent more');
	pg_assert_same(array(2 => 667), returns_kept_later_test_worths(array($first, returns_kept_later_test_row(2, 0, 3, 1))), 'what did not arrive is not paid');
}

function test_returns_kept_later_never_more_than_was_taken_off()
{
	foreach (array(1, 5, 100) as $step) {
		foreach (array(1, 2, 7, 100, 999, 10001, 33335) as $amount) {
			$amount *= $step;

			foreach (array(1, 2, 3, 7) as $units) {
				$rows = array(returns_kept_later_test_row(1, 1, $units, $units, $amount));

				for ($id = 2; $id < 2 + $units; $id++) {
					$rows[] = returns_kept_later_test_row($id, 0, 1, 0);
				}

				$worths = returns_kept_later_test_worths($rows, $step);
				pg_assert_same($amount, array_sum($worths), $units . ' units of ' . $amount);
				pg_assert_true(min($worths) >= 0);
				pg_assert_same(0, array_sum(array_map(function ($worth) use ($step) { return $worth % $step; }, $worths)), 'whole coins');
			}
		}
	}
}

// Sets sold on one line, each with its own coupon share: the first returned
// set's units are given back first, at what they took off.
function test_returns_kept_later_two_returned_sets()
{
	$rows = array(returns_kept_later_test_row(1, 1, 1, 1, 900), returns_kept_later_test_row(2, 1, 1, 1, 899));

	pg_assert_same(array(3 => 900), returns_kept_later_test_worths(array_merge($rows, array(returns_kept_later_test_row(3, 0, 1, 0)))));
	pg_assert_same(array(3 => 1799), returns_kept_later_test_worths(array_merge($rows, array(returns_kept_later_test_row(3, 0, 2, 0)))));
	pg_assert_same(array(3 => 900, 4 => 899), returns_kept_later_test_worths(array_merge($rows, array(
		returns_kept_later_test_row(3, 0, 1, 0), returns_kept_later_test_row(4, 0, 1, 0, 0, array('refunded_at' => 0))))), 'the second is not paid yet');
}

// Two that wait beside each other read the same share; the one paid second
// reads what the first left.
function test_returns_kept_later_two_waiting_at_once()
{
	$waits = array('refunded_at' => 0);
	$rows = array(returns_kept_later_test_row(1, 1, 3, 3, 1000), returns_kept_later_test_row(2, 0, 1, 0, 0, $waits), returns_kept_later_test_row(3, 0, 1, 0, 0, $waits));

	pg_assert_same(array(2 => 333, 3 => 333), returns_kept_later_test_worths($rows));
	$rows[2]['refunded_at'] = 5000;
	pg_assert_same(array(2 => 334, 3 => 333), returns_kept_later_test_worths($rows));
}

// What a refund paid for stays paid for, whatever is said of the arrival
// afterwards: two kept units of 23.10 in all.
function test_returns_kept_later_paid_units_stay_paid()
{
	$first = returns_kept_later_test_row(1, 1, 2, 2, 2310);
	$paid = function ($units) { return array('refunded_quantity' => $units); };
	$waits = array('refunded_at' => 0);

	pg_assert_same(array(2 => 2310, 3 => 0), returns_kept_later_test_worths(array($first,
		returns_kept_later_test_row(2, 0, 2, 1, 0, $paid(2)), returns_kept_later_test_row(3, 0, 1, 0, 0, $waits))), 'refunded for both, then one said missing');
	pg_assert_same(array(2 => 2310, 3 => 0, 4 => 0), returns_kept_later_test_worths(array($first,
		returns_kept_later_test_row(2, 0, 2, 2, 0, $paid(2)), returns_kept_later_test_row(3, 0, 1, 0, 0, $paid(1)), returns_kept_later_test_row(4, 0, 1, 0, 0, $waits))), 'both missing, each comes by itself');
	pg_assert_same(array(2 => 1155, 3 => 1155), returns_kept_later_test_worths(array($first,
		returns_kept_later_test_row(2, 0, 2, 1, 0, $paid(1)), returns_kept_later_test_row(3, 0, 1, 0, 0, $waits))), 'said missing before the refund');
	pg_assert_same(array(2 => 1155), returns_kept_later_test_worths(array($first, returns_kept_later_test_row(2, 0, 2, 0, 0, $paid(1)))), 'refunded for one, then both are here');
	pg_assert_same(array(2 => 1155, 3 => 1155), returns_kept_later_test_worths(array($first,
		returns_kept_later_test_row(2, 0, 2, 1, 0, $paid(null)), returns_kept_later_test_row(3, 0, 1, 0, 0, $waits))), 'no figure kept: read by what arrived');
}

// How many units the buyer still has follows the arrival, not the money.
function test_returns_kept_later_open_follows_the_arrival()
{
	$first = returns_kept_later_test_row(1, 1, 2, 2, 2310);
	$open = function ($missing, $paid) use ($first) {
		return pg_return_later_states(array($first, returns_kept_later_test_row(2, 0, 2, $missing, 0, array('refunded_quantity' => $paid))))[12][90]['open'];
	};

	pg_assert_same(array(1, 0), array($open(1, 2), $open(0, 1)));
}

// Units said missing when the money went back and here after all: no return
// can name them again, so the screen says what they are worth.
function test_returns_kept_later_arrived_and_never_paid()
{
	$first = returns_kept_later_test_row(1, 1, 3, 3, 1000);
	$paid = function ($units, $refunded_at = null) { return array('refunded_quantity' => $units) + (($refunded_at === null) ? array() : array('refunded_at' => $refunded_at)); };
	$unpaid = function ($id, array $rows) use ($first) {
		return pg_return_later_unpaid(pg_return_later_states(array_merge(array($first), $rows))[12][90], $id);
	};
	$none = array('units' => 0, 'amount' => 0);

	pg_assert_same(array('units' => 1, 'amount' => 334), $unpaid(2, array(returns_kept_later_test_row(2, 0, 2, 0, 0, $paid(1)))), 'refunded for one, both are here');
	pg_assert_same(array('units' => 2, 'amount' => 667), $unpaid(2, array(returns_kept_later_test_row(2, 0, 2, 0, 0, $paid(0)))), 'refunded for none of them');
	pg_assert_same($none, $unpaid(2, array(returns_kept_later_test_row(2, 0, 2, 1, 0, $paid(1)))), 'still missing');
	pg_assert_same($none, $unpaid(2, array(returns_kept_later_test_row(2, 0, 2, 1, 0, $paid(2)))), 'paid and missing');
	pg_assert_same($none, $unpaid(2, array(returns_kept_later_test_row(2, 0, 2, 0, 0, $paid(null)))), 'no figure kept');
	pg_assert_same($none, $unpaid(2, array(returns_kept_later_test_row(2, 0, 2, 0, 0, $paid(null, 0)))), 'not refunded yet');
	pg_assert_same($none, $unpaid(1, array(returns_kept_later_test_row(2, 0, 2, 0, 0, $paid(1)))), 'the return of the set itself');
	pg_assert_same($none, $unpaid(3, array(returns_kept_later_test_row(2, 0, 1, 1, 0, $paid(1)), returns_kept_later_test_row(3, 0, 2, 0, 0, $paid(1)))), 'another refund paid for a unit that never came');

	// What the returns gave and what is told add up to what was taken off.
	$rows = array($first, returns_kept_later_test_row(2, 0, 2, 0, 0, $paid(1)), returns_kept_later_test_row(3, 0, 1, 0, 0, $paid(1)));
	pg_assert_same(1000, array_sum(returns_kept_later_test_worths($rows)) + $unpaid(2, array_slice($rows, 1))['amount'], 'not a cent lost');
}

// The update adds the column once and fills no row.
function test_returns_kept_later_step_adds_the_column_once()
{
	$ran = pg_test_php_run('
define("INSTALL_OR_UPDATE", true);
$out = array("added" => array(), "columns" => array());
function install_note($text, $kind = "") {}
function install_add_column($table, $column, $definition) {
	if (!isset($GLOBALS["out"]["columns"][$table . "." . $column])) { $GLOBALS["out"]["added"][] = array($table, $column, $definition); }
	$GLOBALS["out"]["columns"][$table . "." . $column] = 1;
}
require $pg_dir . "/includes/migrations/2026.11.0.php";
upgrade_2026_11_0_return_paid_units();
upgrade_2026_11_0_return_paid_units();
echo json_encode($out["added"]);');

	if ($ran !== null) {
		pg_assert_same(array(array('order_return_item_parts', 'refunded_quantity', 'INT UNSIGNED NULL DEFAULT NULL')), $ran);
	}
}

function test_returns_kept_later_everyone_may_ask()
{
	$got = array(array('line' => 12, 'sets' => 0, 'part' => 90, 'units' => 2));
	$both = array_merge($got, array(array('line' => 12, 'sets' => 0, 'part' => 90, 'units' => 1)));

	foreach (array('customer', 'staff', 'app') as $who) {
		list($open, $two, $then, $one, $none) = returns_only_sent_test_run('later_' . $who);
		pg_assert_same(array(array(90 => 3), array(90 => 1), array()), array($open[12], $then[12], $none[12]), $who);
		pg_assert_same(array(true, '', $got), array($two[0], $two[1], $two[3]), $who . ': two of three');
		pg_assert_same(array(true, '', $both), array($one[0], $one[1], $one[3]), $who . ': the last one');
	}
}

function test_returns_kept_later_refusals()
{
	$none = 'Lid: no kept part of this set can be returned.';

	foreach (array(
		'later_again'         => array($none, 'lines'),
		'later_more'          => array('Knob: at most 3 can be returned.', 'lines'),
		'later_text'          => array('Knob: enter the number of items to return as a whole number.', 'lines'),
		'later_not_kept'      => array($none, 'lines'),
		'later_other_line'    => array('Box: no kept part of this set can be returned.', 'lines'),
		'later_other_address' => array('An item is not part of this delivery.', 'lines'),
		'later_nothing'       => array('Choose at least one item to return.', 'lines'),
		'later_late'          => array('The return period for this delivery has ended.', 'window_closed'),
		'later_meanwhile'     => array('Knob: at most 1 can be returned.', 'lines'),
		'later_with_the_set'  => array('Lid: return the set and the part you kept of another one separately.', 'lines'),
	) as $story => $said) {
		$got = returns_only_sent_test_run($story);
		pg_assert_same(array(false, $said[0], $said[1]), array_slice($got, 0, 3), $story);
	}
}

function test_returns_kept_later_other_stories()
{
	pg_assert_same(true, returns_only_sent_test_run('later_beside')[0], 'beside another line of the delivery');

	list($open, $again) = returns_only_sent_test_run('later_rejected');
	pg_assert_same(array(array(90 => 1), true), array($open[12], $again), 'a refused return gives its units free');

	list($first, $second, $left) = returns_only_sent_test_run('later_twice');
	pg_assert_same(array(true, true, 1, array(90 => 2)), array($first[0], $second[0], count($second[3]), $left), 'a second press makes no second return');
	pg_assert_same(array(), returns_only_sent_test_run('later_given_back'), 'the first return holds nothing any more');
	pg_assert_same(array(0, 1), returns_only_sent_test_run('later_reads'), 'not read without a held line, once with two');
}

function test_returns_kept_later_stock_of_the_first_return()
{
	$check = function ($kept_now, $kept_then, $taken) {
		$rows = array(returns_kept_later_test_row(1, 1, 3, $kept_then, 1000), returns_kept_later_test_row(2, 0, $taken, 0));

		return pg_return_later_stock_check(array('ok' => true, 'error' => '', 'targets' => array(12 => array('kept' => array(90 => $kept_now)))),
			array(12 => array('parts' => array(90 => array('name' => 'Knob', 'kept' => $kept_then)))), pg_return_later_states($rows));
	};

	pg_assert_same(true, $check(3, 3, 2)['ok']);
	pg_assert_same(true, $check(2, 3, 2)['ok'], 'one of them had come after all');
	pg_assert_same(array(false, 'Knob: units the buyer kept are already in another return, so fewer cannot be kept here.'),
		array($check(1, 3, 2)['ok'], $check(1, 3, 2)['error']));
}

function test_returns_kept_later_first_return_cannot_go_back()
{
	$first = returns_kept_later_test_row(1, 1, 3, 3, 1000);
	pg_assert_same(false, pg_return_later_in_the_way(1, pg_return_later_states(array($first))));
	$states = pg_return_later_states(array($first, returns_kept_later_test_row(2, 0, 1, 0)));
	pg_assert_same(array(true, false), array(pg_return_later_in_the_way(1, $states), pg_return_later_in_the_way(2, $states)));
}

function test_returns_kept_later_said_in_stock_at_once()
{
	$lines = array(12 => array('later' => true, 'parts' => array(90 => array('product_id' => 90, 'units' => 2, 'asks' => true))));

	pg_assert_same(array(12 => array('parts' => array(90 => 2), 'location' => 3)), pg_return_later_stock_said($lines, '3'));
	pg_assert_same(array(), pg_return_later_stock_said($lines, ''), 'not into stock');
	pg_assert_same(array(), pg_return_later_stock_said(array(12 => array('later' => false) + $lines[12]), '3'), 'a whole line has boxes of its own');
}

function test_returns_kept_later_forms()
{
	$line = array('id' => 12, 'returnable' => 0, 'kept_parts' => array(90 => array('product_id' => 90, 'name' => 'Knob <b>', 'open' => 3)));
	$site = pg_return_later_form_html($line, array());
	$staff = pg_return_later_form_html($line, array(90 => '9'), function ($field) { return $field === 'kept_part_12_90'; });

	pg_assert_contains('name="parts[12][90]"', $site);
	pg_assert_contains('Knob &lt;b&gt;, up to 3', $site);
	pg_assert_contains('name="kept_part_12_90"', $staff);
	pg_assert_contains('is-invalid', $staff);
	pg_assert_contains('value="9"', $staff, 'what was typed stays');
	pg_assert_same('', pg_return_later_form_html(array('id' => 11, 'kept_parts' => array()), array()));
	pg_assert_same(array(12 => array(90 => '2')), pg_return_later_typed(array($line), array('kept_part_12_90' => '2', 'kept_part_12_91' => '1')));
	pg_assert_same(5, pg_return_later_left(array($line, array('returnable' => 2))));
}

function test_returns_kept_later_shown_as_parts()
{
	$item = array('name' => 'Tea set', 'quantity' => 0, 'coming' => array(array('name' => 'Cup', 'quantity' => 2), array('name' => 'Pot', 'quantity' => 1)));

	pg_assert_same(array('Kept parts of Tea set', 3), array(pg_return_later_shown($item)['name'], pg_return_later_shown($item)['quantity']));
	pg_assert_same(array('name' => 'Cup', 'quantity' => 1), pg_return_later_shown(array('name' => 'Cup', 'quantity' => 1)));
}

function returns_kept_later_test_sold(array $more = array())
{
	return $more + array('id' => 51, 'product_id' => 71, 'unit_code' => 'C62', 'tax_rate' => 20, 'line_total' => 10000, 'discount_amount' => 1000,
		'tax_total' => 1800, 'tax2_amount' => 0, 'withholding_amount' => 0);
}

function returns_kept_later_test_payable(array $line)
{
	return $line['line_total'] - $line['discount_amount'] + $line['tax_total'] - $line['withholding_amount'];
}

// A set of 100.00 with a coupon of 10.00 and 18.00 of tax: 108.00 was paid.
function test_returns_kept_later_invoice_line_with_coupon_and_tax()
{
	$nothing = array_fill_keys(array('line_total', 'discount_amount', 'tax_total', 'tax2_amount', 'withholding_amount'), 0);
	$line = erp_return_part_line(returns_kept_later_test_sold(), $nothing, 90, array('units' => 2, 'amount' => 2160), 'Knob');

	pg_assert_same(array(51, 90, 2, 360, 2160), array($line['parent_line_id'], $line['product_id'], $line['quantity'], $line['tax_total'], returns_kept_later_test_payable($line)));
	pg_assert_same($line['unit_price'] * 2, $line['line_total']);
	pg_assert_true(($line['discount_amount'] >= 0) && ($line['discount_amount'] < 2), 'no more than the rounding of the unit price');

	// 86.40 came back with the set; the knobs are offered for more than is left.
	$back = array('line_total' => 7200, 'tax_total' => 1440) + $nothing;
	$last = erp_return_part_line(returns_kept_later_test_sold(), $back, 90, array('units' => 3, 'amount' => 9999), 'Knob');
	pg_assert_same(array(2160, 360), array(returns_kept_later_test_payable($last), $last['tax_total']), 'the last of the money and of the tax');

	$all = array('line_total' => 9000, 'tax_total' => 1800) + $nothing;
	pg_assert_same(null, erp_return_part_line(returns_kept_later_test_sold(), $all, 90, array('units' => 1, 'amount' => 1), 'Knob'));
}

function test_returns_kept_later_hands_over_only_parts_with_money()
{
	$figures = array('erp' => array('invoice_id' => 0, 'invoice_number' => '', 'quantities' => array()), 'credited' => null, 'map' => array(7 => 51),
		'source' => array('source' => 'invoice', 'invoice_id' => 3, 'invoice_number' => 'A3'));
	$handed = function ($amount) use ($figures) {
		return pg_return_later_hand_off($figures, array(7 => array(90 => array('units' => 1, 'amount' => $amount))));
	};

	pg_assert_same(array(3, array(51 => 0)), array($handed(720)['invoice_id'], $handed(720)['quantities']));
	pg_assert_same($figures['erp'], $handed(0), 'its money went back with the set: no return invoice opens');
}

// The person who issues the return invoice is not always the one who refunded:
// the order's own button finds the parts that wait, the first refunded first.
function test_returns_kept_later_found_from_the_order()
{
	if (!function_exists('PgKeptWaiting\\erp_return_later_waiting')) {
		eval('namespace PgKeptWaiting;
function pg_returns_ready() { return true; }
function db_items($sql) { return array_map(function ($id) { return array("id" => $id); }, array_keys($GLOBALS["kept_waiting"])); }
function erp_return_later_parts(array $parent, array $lines, $id) { return $GLOBALS["kept_waiting"][$id]; }
' . pg_test_function_source('erp_return_later_waiting'));
	}

	$parts = array(51 => array(90 => array('units' => 1, 'amount' => 1155)));

	$GLOBALS['kept_waiting'] = array(4 => array(), 6 => $parts, 8 => $parts);
	pg_assert_same(array('return_id' => 6, 'quantities' => array(51 => 0)), \PgKeptWaiting\erp_return_later_waiting(array(), array(), 5), 'the fourth stands on its paper');
	$GLOBALS['kept_waiting'] = array(4 => array());
	pg_assert_same(array('return_id' => 0, 'quantities' => array()), \PgKeptWaiting\erp_return_later_waiting(array(), array(), 5));
	unset($GLOBALS['kept_waiting']);

	$screen = pg_test_read_source(PG_FUNCTIONS_DIR . '/add_erp_return.php');
	pg_assert_same(1, preg_match("/erp_return_later_waiting\\(.*?erp_return_hand_off_keep\\(\\\$invoice_id, \\\$waiting\\['quantities'\\], \\\$waiting\\['return_id'\\]\\)/s", $screen), 'the form opens as after the refund');
}

// Whatever the rounding, the lines of a set never add up to more than it was
// sold for, nor their taxes to more than its tax.
function test_returns_kept_later_invoice_lines_add_up()
{
	foreach (array(array(3333, 0, 667), array(10001, 7, 1799), array(100, 1, 18)) as $figures) {
		$sold = returns_kept_later_test_sold(array('line_total' => $figures[0], 'discount_amount' => $figures[1], 'tax_total' => $figures[2]));
		$back = array_fill_keys(array('line_total', 'discount_amount', 'tax_total', 'tax2_amount', 'withholding_amount'), 0);
		$paid = returns_kept_later_test_payable($sold);

		foreach (array(3, 3, 3) as $part) {
			$line = erp_return_part_line($sold, $back, 90, array('units' => 3, 'amount' => (int) ceil($paid / $part)), 'Knob');

			foreach ($back as $field => $sum) {
				$back[$field] = $sum + $line[$field];
			}
		}

		pg_assert_same(array($paid, $figures[2]), array(returns_kept_later_test_payable($back), $back['tax_total']));
	}
}

// Two sets of 47.99 with 8.00 tax each: the first came back without two mugs,
// 24.89 with 4.15 tax. The mugs come one by one, then the second set.
function test_returns_kept_later_tax_of_a_set_given_back_part_by_part()
{
	$sold = returns_kept_later_test_sold(array('line_total' => 7998, 'discount_amount' => 0, 'tax_total' => 1600));
	$back = array('line_total' => 2074, 'tax_total' => 415) + array_fill_keys(array('discount_amount', 'tax2_amount', 'withholding_amount'), 0);

	foreach (array(1155, 1155) as $amount) {
		$line = erp_return_part_line($sold, $back, 90, array('units' => 1, 'amount' => $amount), 'Mug');
		pg_assert_same($amount, returns_kept_later_test_payable($line));

		foreach ($back as $field => $sum) {
			$back[$field] = $sum + $line[$field];
		}
	}

	pg_assert_same(array(4799, 800), array(returns_kept_later_test_payable($back), $back['tax_total']), 'the first set is back with its own tax, no cent more');
}

function test_returns_kept_later_stock_moves_of_the_part()
{
	$move = function ($product, $quantity) {
		return array('id' => $product, 'product_id' => $product, 'quantity' => $quantity, 'unit_cost' => 500, 'location_id' => 1, 'kind' => 'sale', 'cost_total' => 500 * $quantity, 'stock_wanted' => 1);
	};
	$parents = array($move(90, 6), $move(91, 2));
	$units = function ($asked, $before) use ($parents) {
		$moves = erp_return_part_moves($parents, 90, $asked, $before);

		return array(array_sum(array_column($moves, 'quantity')), array_values(array_unique(array_column($moves, 'product_id'))));
	};

	pg_assert_same(2.0, (float) $units(2, 0)[0]);
	pg_assert_same(1.0, (float) $units(3, 5)[0], 'no more than was sold');
	pg_assert_same(array(), erp_return_part_moves($parents, 90, 1, 6));
	pg_assert_same(array(), erp_return_part_moves($parents, 92, 1, 0), 'a product the set did not hold');
}

function test_returns_kept_later_tax_report()
{
	$sale = array('lines' => array(12 => array('taxable' => 9000, 'tax' => 1800)), 'entries' => array(
		'a' => array('line' => 12, 'tax' => 1500), 'b' => array('line' => 12, 'tax' => 300), 'c' => array('line' => 11, 'tax' => 700)));

	pg_assert_same(array('price' => 2160, 'tax' => array('a' => 300.0, 'b' => 60.0)), pg_tax_report_parts($sale, array(12 => 2160), array('price' => 0, 'tax' => array())), 'a fifth of the line\'s own taxes');
}

// Two sets of 50.00 with 18 % of tax and a tenth off: 106.20 was paid.
function test_returns_kept_later_exchanged()
{
	$row = array('price' => 5000, 'sold' => 2, 'tax_total' => 1800, 'units' => 0, 'subtotal' => 10000, 'discount' => 1000, 'prices_include_tax' => 0, 'kept_amount' => 0);

	pg_assert_same(array('line' => 0, 'net' => 0), pg_order_exchange_line_amounts($row));
	pg_assert_same(array('line' => 1000, 'net' => 900), pg_order_exchange_line_amounts(array('later' => 1062) + $row), 'a tenth of the line');
}

function test_returns_kept_later_told()
{
	$coming = array(array('name' => 'Cup', 'quantity' => 2));

	pg_assert_same(array('Parts that come back: 2 × Cup'), pg_return_pieces_told(array('coming' => $coming, 'kept' => array())));
	pg_assert_same(array('Parts that come back: 2 × Cup', 'Did not arrive: 1 × Cup'),
		pg_return_pieces_told(array('coming' => $coming, 'kept' => array(array('units' => 1, 'name' => 'Cup')), 'kept_whole' => false)));
}

// The profit of an order: a set of 150.00 given back but for a cup of 27.00,
// then the cup. Its price and its cost come off once.
function test_returns_kept_later_order_profit()
{
	$sold = array(701 => array('units' => 1.0, 'gross' => 15000, 'item' => 12));
	$set = array('units' => 1.0, 'net' => 12300, 'gross' => 12300, 'cost' => 6000, 'gift_card' => false);
	$cup = array('of' => 701, 'product_id' => 90, 'units' => 1.0, 'net' => 2700, 'gross' => 2700, 'cost' => 1000, 'gift_card' => false);
	$returned = function (array $lines) use ($sold) {
		$back = erp_order_profit_returned_units(array('sold' => $sold, 'lines' => $lines))[12];

		return array(round($back['units'], 2), $back['cost']);
	};

	pg_assert_same(array(0.82, 6000), $returned(array(701 => $set)));
	pg_assert_same(array(1.0, 7000), $returned(array(701 => $set, '701:90' => $cup)), 'the whole set, once');
	pg_assert_same(array(1.0, 7000), $returned(array('701:90' => $cup, 701 => $set)), 'whichever is read first');
	pg_assert_same(array(0.18, 1000), $returned(array('701:90' => $cup)), 'the cup alone');
}
