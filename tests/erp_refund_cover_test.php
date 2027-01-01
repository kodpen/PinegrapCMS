<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what of an order's refunds its return invoices leave uncovered
 * (includes/erp/refund_cover.php): told by the pieces, so a cent between two
 * workings of the same pieces asks for no second return invoice, and the
 * return form never opens with the goods the customer kept.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_bridge.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/returns.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_refund.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/returns_kept.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_invoice_found.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/store_credit_points.php');

// refund_cover.php over the scene in $GLOBALS['cover']: its readers of the
// tables are replaced, the arithmetic is the program's own.
if (!function_exists('PgRefundCover\\erp_order_refund_uncovered')) {
	eval('namespace PgRefundCover;
function db_item($sql) { return $GLOBALS["cover"]["order"]; }
function db_items($sql) {
	if (strpos($sql, "refund_amount = 0") !== false) { return $GLOBALS["cover"]["unpaid"] ?? array(); }
	if (strpos($sql, "FROM order_returns") !== false) { return array_map(function ($id) { return array("id" => $id); }, array_keys($GLOBALS["cover"]["returns"])); }
	return array_map(function ($note) { return array("notes" => $note); }, $GLOBALS["cover"]["notes"]);
}
function pg_schema_has($table, $column = "") { return true; }
function pg_returns_ready() { return true; }
function erp_invoice_line_orders_ready() { return isset($GLOBALS["cover"]["shared"]); }
function erp_invoice_shares_order($invoice, $order_id) { return isset($GLOBALS["cover"]["shared"]); }
function erp_invoice_order_returned($invoice_id, $order_id) { return $GLOBALS["cover"]["shared"]["returned"]; }
function erp_invoice_order_sold($invoice_id, $order_id) { return $GLOBALS["cover"]["shared"]["sold"]; }
function pg_order_in_move($order) { return $order; }
function pg_return_refund_figures($return, $order, $quantities) { return $GLOBALS["cover"]["figures"]; }
function pg_credit_points_lines_counted($order) { return $GLOBALS["cover"]["counts"]; }
function pg_return_kept_pieces($order) { return $GLOBALS["cover"]["kept"]; }
function erp_returnable_lines($invoice) { return $GLOBALS["cover"]["figures"]["source"]["lines"]; }
function pg_return_load($id) { return array("id" => $id); }
function pg_return_refund_quantities($return) { return $GLOBALS["cover"]["returns"][$return["id"]]; }
function pg_return_kept_of_return($order, $id) { return array("whole" => $GLOBALS["cover"]["whole"][$id] ?? array()); }
function pg_return_invoice_units($return, $map) {
	$units = array();
	foreach (array_diff_key(pg_return_refund_quantities($return), pg_return_kept_of_return(0, $return["id"])["whole"]) as $item => $count) { $units[$map[$item]] = (float) $count; }
	return $units ?: null;
}
' . pg_test_function_source('erp_order_refund_returnable') . pg_test_function_source('erp_order_refund_open_pieces')
	. preg_replace('/^<\?php/', '', str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/refund_cover.php'))));
}

// Order 7 with invoice 90. $sold: price, quantity, rate. $papers: the return
// invoices, line => pieces. $returns: the refunded returns, order item (100
// and the line) => pieces. Returns what the return invoices credit.
function erp_refund_cover_test_scene(array $sold, array $papers, array $returns, $include = 0, $step = 1, array $more = array())
{
	$lines = array();
	$items = array();
	$tax = 0;
	$none = array('returned_qty' => 0, 'returned_line_total' => 0, 'returned_discount' => 0, 'returned_tax' => 0, 'returned_tax2' => 0, 'returned_withholding' => 0);

	foreach ($sold as $id => list($price, $quantity, $rate)) {
		$total = $price * $quantity;
		$taxed = (int) (round($total * $rate / ($include ? 100 + $rate : 100) / $step) * $step);
		$tax += $taxed;
		$items[100 + $id] = array('id' => 100 + $id, 'product_id' => $id, 'price' => $price, 'quantity' => $quantity, 'tax_total' => $taxed, 'tax_rate' => $rate, 'donation' => false);
		$net = $include ? $total - $taxed : $total;
		$lines[$id] = $none + array('id' => $id, 'product_id' => $id, 'description' => 'Product ' . $id, 'unit_code' => 'C62', 'quantity' => $quantity, 'remaining_qty' => $quantity, 'unit_price' => (int) round($net / $quantity), 'discount_rate' => 0, 'discount_amount' => 0,
			'tax_rate' => $rate, 'tax_total' => $taxed, 'tax2_rate' => 0, 'tax2_amount' => 0, 'withholding_rate' => 0, 'withholding_amount' => 0, 'line_total' => $net, 'money_step' => $step);
	}

	$credited = 0;

	foreach ($papers as $units) {
		$built = erp_return_build(array_values($lines), $units, $step);
		pg_assert_same('', $built['error'], 'the scene is possible');
		$credited += $built['totals']['grand_total'];

		foreach ($built['lines'] as $line) {
			$id = $line['parent_line_id'];
			$lines[$id]['returned_qty'] += $units[$id];
			$lines[$id]['remaining_qty'] -= $units[$id];
			$lines[$id]['returned_line_total'] += $line['line_total'];
			$lines[$id]['returned_discount'] += $line['discount_amount'];
			$lines[$id]['returned_tax'] += $line['tax_total'];
		}
	}

	$counts = array();

	foreach ($returns as $quantities) {
		foreach ($quantities as $item => $count) {
			$counts[$item]['paid'] = ($counts[$item]['paid'] ?? 0) + $count;
		}
	}

	$ids = array_keys($sold);
	$GLOBALS['cover'] = $more + array(
		'order' => array('id' => 7, 'status' => 'complete', 'erp_invoice_id' => 90, 'refunded_amount' => $credited, 'discount' => 0, 'tax' => $tax, 'prices_include_tax' => $include),
		'returns' => $returns, 'notes' => array(), 'counts' => $counts, 'kept' => array(), 'whole' => array(),
		'figures' => array('lines' => $items, 'step' => $step, 'map' => array_combine(array_map(function ($id) { return 100 + $id; }, $ids), $ids),
			'source' => array('source' => 'invoice', 'invoice_id' => 90, 'invoice_number' => 'INV-90', 'lines' => array_values($lines), 'step' => $step)),
	);

	return $credited;
}

function erp_refund_cover_test_uncovered($credited, $over)
{
	return \PgRefundCover\erp_order_refund_uncovered(7, $credited + $over, $credited);
}

// 5 chairs at 281.59 with 8.25% on top, 3 back: the return invoice credits
// 914.46, the shop's estimate says 914.47.
function test_erp_refund_cover_a_cent_no_piece_explains_is_none()
{
	$credited = erp_refund_cover_test_scene(array(1 => array(28159, 5, 8.25)), array(array(1 => 3)), array(array(101 => 3)));

	pg_assert_same(91446, $credited);
	pg_assert_same(0, erp_refund_cover_test_uncovered($credited, 0));
	pg_assert_same(0, erp_refund_cover_test_uncovered($credited, 1), 'every refunded piece stands on a return invoice');
	pg_assert_same(100, erp_refund_cover_test_uncovered($credited, 100), 'a refund typed higher by hand is told');
	pg_assert_same(2, erp_refund_cover_test_uncovered($credited, 2), 'and so is more than the workings differ by');
}

function test_erp_refund_cover_a_piece_without_a_return_invoice_is_told()
{
	$credited = erp_refund_cover_test_scene(array(1 => array(28159, 5, 8.25)), array(array(1 => 3)), array(array(101 => 3), array(101 => 1)));

	pg_assert_same(30483, erp_refund_cover_test_uncovered($credited, 30483));
	pg_assert_same(1, erp_refund_cover_test_uncovered($credited, 1), 'refunded for a cent: its piece is still open');
	pg_assert_same(array(1 => 1.0), \PgRefundCover\erp_return_order_preset(array('id' => 90, 'grand_total' => 152411), 7), 'the form opens with that piece alone');
}

function test_erp_refund_cover_a_refund_that_names_no_pieces_is_told()
{
	$credited = erp_refund_cover_test_scene(array(1 => array(28159, 5, 8.25)), array(array(1 => 3)), array());

	pg_assert_same(1, erp_refund_cover_test_uncovered($credited, 1));
	pg_assert_same(5000, erp_refund_cover_test_uncovered($credited, 5000));
	$GLOBALS['cover']['figures']['map'] = null;
	pg_assert_same(1, erp_refund_cover_test_uncovered($credited, 1), 'nor one whose lines are not known');
}

// What the shop's estimate, asked again after the return invoice, gave over
// it is no goods, whatever the prices, the rate and the currency.
function test_erp_refund_cover_takes_the_estimate_of_the_same_pieces()
{
	$gaps = 0;

	foreach (array(array(0, 1), array(1, 1), array(0, 100), array(1, 100)) as list($include, $step)) {
		foreach (array(281, 334, 1997, 45, 7999) as $price) {
			foreach (array(8.25, 20, 7.7) as $rate) {
				$price_in = ($step === 1) ? $price * 100 + 59 : $price * 100;
				// Two returns of one order, each with its own return invoice.
				$credited = erp_refund_cover_test_scene(array(1 => array($price_in, 7, $rate), 2 => array($price_in + $step * 7, 2, 20)), array(array(1 => 2), array(1 => 3, 2 => 1)),
					array(array(101 => 2), array(101 => 3, 102 => 1)), $include, $step);
				$figures = $GLOBALS['cover']['figures'];
				$order = $GLOBALS['cover']['order'];
				$refunded = pg_return_refund_estimate($figures['lines'], array(101 => 2), 0, $step, $order['tax'], array(), $include)
					+ pg_return_refund_estimate($figures['lines'], array(101 => 3, 102 => 1), 0, $step, $order['tax'], array(101 => 2), $include);
				$gaps += ($refunded > $credited) ? 1 : 0;
				$case = json_encode(array($include, $step, $price_in, $rate));
				pg_assert_same(0, \PgRefundCover\erp_order_refund_uncovered(7, $refunded, $credited), $case);
				$typed = $credited + 10 * $step;
				pg_assert_same(10 * $step, \PgRefundCover\erp_order_refund_uncovered(7, $typed, $credited), 'typed higher: ' . $case);
			}
		}
	}

	pg_assert_true($gaps > 0, 'some of them do differ');
}

// A set of which one part stayed with the buyer comes back as a set; a set of
// which nothing came back stands on no paper and is no open piece.
function test_erp_refund_cover_a_set_kept_whole_is_no_open_piece()
{
	$sold = array(1 => array(28159, 5, 8.25), 2 => array(15000, 2, 8.25));
	$kept = array(array('quantity' => 1, 'whole' => true, 'parts' => array(9 => array('kept_quantity' => 1, 'kept_amount' => 16238))));
	$credited = erp_refund_cover_test_scene($sold, array(array(1 => 3)), array(array(101 => 3, 102 => 1)), 0, 1, array('kept' => array(102 => $kept), 'whole' => array(0 => array(102 => 16238))));

	pg_assert_same(0, erp_refund_cover_test_uncovered($credited, 1));
	pg_assert_same(500, erp_refund_cover_test_uncovered($credited, 500));

	$kept[0]['whole'] = false;
	$credited = erp_refund_cover_test_scene($sold, array(array(1 => 3)), array(array(101 => 3, 102 => 1)), 0, 1, array('kept' => array(102 => $kept)));
	pg_assert_same(1, erp_refund_cover_test_uncovered($credited, 1), 'one that came back in part has to be on one');
}

// The order screen's refund by lines names its pieces too.
function test_erp_refund_cover_a_refund_by_lines_is_counted()
{
	$counts = array(101 => array('screen' => 3));
	$notes = array('counts' => $counts, 'notes' => array(erp_order_refund_lines_note(array(1 => 3), 90) . ' points-lines:101=3'));
	$credited = erp_refund_cover_test_scene(array(1 => array(28159, 5, 8.25)), array(array(1 => 3)), array(), 0, 1, $notes);
	pg_assert_same(0, erp_refund_cover_test_uncovered($credited, 1));

	$credited = erp_refund_cover_test_scene(array(1 => array(28159, 5, 8.25)), array(), array(), 0, 1, $notes);
	pg_assert_same(91446, erp_refund_cover_test_uncovered($credited, 91446), 'no return invoice yet');
	$GLOBALS['cover']['order']['refunded_amount'] = 91446;
	pg_assert_same(array(1 => 3.0), \PgRefundCover\erp_return_order_preset(array('id' => 90, 'grand_total' => 152411), 7));
}

// The goods the customer kept are never filled in.
function test_erp_refund_cover_the_form_opens_with_what_was_refunded()
{
	$invoice = array('id' => 90, 'grand_total' => 152411);
	erp_refund_cover_test_scene(array(1 => array(28159, 5, 8.25)), array(array(1 => 3)), array(array(101 => 3)));

	pg_assert_same(array(), \PgRefundCover\erp_return_order_preset($invoice, 7), 'all on paper: the lines are empty');
	pg_assert_same(null, \PgRefundCover\erp_return_order_preset($invoice, 0), 'not asked from an order');
	pg_assert_same(null, \PgRefundCover\erp_return_order_preset(array('id' => 91, 'grand_total' => 152411), 7), 'another sale\'s invoice');

	foreach (array(array('status' => 'cancelled'), array('refunded_amount' => 0), array('refunded_amount' => 152411)) as $whole) {
		$order = $GLOBALS['cover']['order'];
		$GLOBALS['cover']['order'] = $whole + $order;
		pg_assert_same(null, \PgRefundCover\erp_return_order_preset($invoice, 7), 'everything goes back: ' . json_encode($whole));
		$GLOBALS['cover']['order'] = $order;
	}

	pg_assert_contains('erp_return_order_preset($invoice, $back_order_id)', (string) file_get_contents(PG_FUNCTIONS_DIR . '/add_erp_return.php'));
}

// Order 7 shares its invoice: the header's total and the returns of the other
// orders say nothing about it.
function test_erp_refund_cover_on_an_invoice_of_several_orders()
{
	$credited = erp_refund_cover_test_scene(array(1 => array(28159, 5, 8.25)), array(), array(array(101 => 3)), 0, 1, array('shared' => array('sold' => 152411, 'returned' => 0)));
	$GLOBALS['cover']['order'] = array('refunded_amount' => 91446) + $GLOBALS['cover']['order'];
	pg_assert_same(0, $credited);

	pg_assert_same(91446, \PgRefundCover\erp_order_refund_uncovered(7, 91446, 500000), 'a return of another order covers none of it');

	$GLOBALS['cover']['figures']['source']['lines'][0]['order_id'] = 7;
	$GLOBALS['cover']['figures']['source']['lines'][] = array('id' => 2, 'order_id' => 8) + $GLOBALS['cover']['figures']['source']['lines'][0];
	$invoice = array('id' => 90, 'order_id' => 0, 'grand_total' => 999999);

	foreach (array(array('status' => 'cancelled'), array('refunded_amount' => 0), array('refunded_amount' => 152411)) as $whole) {
		$order = $GLOBALS['cover']['order'];
		$GLOBALS['cover']['order'] = $whole + $order;
		pg_assert_same(array(1 => 5.0), \PgRefundCover\erp_return_order_preset($invoice, 7), 'everything left of this order alone: ' . json_encode($whole));
		$GLOBALS['cover']['order'] = $order;
	}
}

// The refund of a return whose document stands is what the document credits.
function test_erp_refund_cover_a_paper_credits_its_return()
{
	$row = function ($line, $quantity, $total, $tax, $grand) { return array('parent_line_id' => $line, 'quantity' => $quantity, 'line_total' => $total, 'discount_amount' => 0, 'tax_total' => $tax, 'withholding_amount' => 0, 'grand_total' => $grand); };

	pg_assert_same(91446, pg_return_invoice_share(array($row(1, 3, 84477, 6969, 91446)), array(1 => 3.0), array(1 => 3.0)));
	$rows = array($row(1, 3, 84477, 6969, 121446), $row(2, 1, 30000, 0, 121446));
	pg_assert_same(91446, pg_return_invoice_share($rows, array(1 => 3.0, 2 => 1.0), array(1 => 3.0)), 'one of two lines');
	pg_assert_same(30482, pg_return_invoice_share($rows, array(1 => 3.0, 2 => 1.0), array(1 => 1.0)), 'one of three pieces');
	$rows = array($row(1, 1, 10000, 0, 13500), $row(2, 1, 5000, 0, 13500), $row(0, 1, -1500, 0, 13500));
	pg_assert_same(9000, pg_return_invoice_share($rows, array(1 => 1.0, 2 => 1.0), array(1 => 1.0)), 'a line below zero in proportion');
	pg_assert_same(0, pg_return_invoice_share(array(), array(1 => 1.0), array(1 => 1.0)));
	pg_assert_contains("\$figures['credited'] ?? max(0", pg_test_function_source('pg_return_refund_plan'));
}

// Two returns of the same pieces, two return invoices: the first refunded has
// the first.
function test_erp_refund_cover_two_alike_have_a_paper_each()
{
	$papers = array(array('id' => 5, 'full_number' => 'R-5', 'units' => array(1 => 1.0)), array('id' => 6, 'full_number' => 'R-6', 'units' => array(1 => 1.0)));
	$other = array(array(1 => 1.0));

	pg_assert_same(5, pg_return_invoice_mine(array(1 => 1.0), $papers, $other, array())['paper']['id']);
	pg_assert_same(6, pg_return_invoice_mine(array(1 => 1.0), $papers, $other, $other)['paper']['id']);
}

// Three of ten balls of wool on the customer's account came back: nothing is
// paid, so the return is closed with 0 and its return invoice is the credit.
function test_erp_refund_cover_goods_back_on_account_wait_for_their_return_invoice()
{
	$invoice = array('id' => 90, 'grand_total' => 15925);
	$scene = function (array $papers, array $order = array()) {
		erp_refund_cover_test_scene(array(1 => array(662, 10, 0), 2 => array(100, 5, 0)), $papers, array(array(101 => 3)), 0, 1,
			array('unpaid' => array(array('id' => 1, 'status' => 'refunded', 'refund_method' => 'manual', 'refund_amount' => 0, 'refunded_at' => 1766966400))));
		$GLOBALS['cover']['order'] = $order + array('refunded_amount' => 0, 'erp_on_account' => 1) + $GLOBALS['cover']['order'];
	};

	$scene(array());
	pg_assert_same(true, \PgRefundCover\erp_order_returned_unpaid(7));
	pg_assert_same(true, \PgRefundCover\erp_order_credit_open(7, 0), 'no return invoice takes them off the account yet');
	pg_assert_same(array(1 => 3.0), \PgRefundCover\erp_return_order_preset($invoice, 7), 'the form opens with them, not with everything');

	$scene(array(array(2 => 5)));
	pg_assert_same(true, \PgRefundCover\erp_order_credit_open(7, 500), 'a return invoice of other goods is not theirs');

	$scene(array(array(1 => 3)));
	pg_assert_same(false, \PgRefundCover\erp_order_credit_open(7, 1986));

	$scene(array(), array('erp_on_account' => 0, 'payment_method' => 'Credit/Debit Card', 'transaction_id' => 'pi_1', 'paid_at' => 1766900000, 'total' => 15925));
	pg_assert_same(false, \PgRefundCover\erp_order_credit_open(7, 0), 'a paid order\'s return for 0 credits nothing');
	pg_assert_same(null, \PgRefundCover\erp_return_order_preset($invoice, 7));

	pg_assert_contains('erp_order_flow_returned_unpaid($order_id)', pg_test_function_source('erp_order_flow_state'));
	pg_assert_contains('erp_order_flow_credit_open($order_id, $returned)', pg_test_function_source('erp_order_flow_reverse_steps'));
}

// Nine wet bags of a pallet, credited on the account as a part of it: staff typed what the
// customer is given, so nothing of that pallet waits. A second one that came back does.
function test_erp_refund_cover_a_part_of_a_unit_credited_on_account_settles_it()
{
	$invoice = array('id' => 90, 'grand_total' => 15925);
	$scene = function ($back, $credited, $refunded = 0) {
		$given = erp_refund_cover_test_scene(array(1 => array(662, 10, 0), 2 => array(100, 5, 0)), array(array(1 => $credited)), array(array(101 => $back)), 0, 1,
			array('unpaid' => array(array('id' => 1, 'status' => 'refunded', 'refund_method' => 'manual', 'refund_amount' => 0, 'refunded_at' => 1766966400))));
		$GLOBALS['cover']['order'] = array('refunded_amount' => $refunded, 'erp_on_account' => 1) + $GLOBALS['cover']['order'];

		return $given;
	};

	$given = $scene(1, 0.1364);
	pg_assert_same(false, \PgRefundCover\erp_order_credit_open(7, $given), 'the card does not ask for the rest of the pallet');
	pg_assert_same(array(), \PgRefundCover\erp_return_order_preset($invoice, 7), 'nor does the form offer it');

	$given = $scene(2, 0.5);
	pg_assert_same(true, \PgRefundCover\erp_order_credit_open(7, $given));
	pg_assert_same(array(1 => 1.0), \PgRefundCover\erp_return_order_preset($invoice, 7), 'the second one alone');

	// Money given back says by itself how much of the piece is meant.
	$scene(1, 0.5, 662);
	pg_assert_same(array(1 => 0.5), \PgRefundCover\erp_return_order_preset($invoice, 7));
}

// Units of a counter sale nobody paid, taken off it by a refund of 0.
function test_erp_refund_cover_units_taken_off_an_unpaid_sale_wait_for_their_return_invoice()
{
	$invoice = array('id' => 90, 'grand_total' => 15925);
	$scene = function (array $papers) {
		erp_refund_cover_test_scene(array(1 => array(662, 10, 0), 2 => array(100, 5, 0)), $papers, array(), 0, 1,
			array('notes' => array('lines@90:1=2 points-lines:101=2'), 'counts' => array(101 => array('screen' => 2))));
		$GLOBALS['cover']['order'] = array('refunded_amount' => 0, 'type' => 'local') + $GLOBALS['cover']['order'];
	};

	$scene(array());
	pg_assert_same(true, \PgRefundCover\erp_order_returned_unpaid(7), 'the document step is drawn');
	pg_assert_same(true, \PgRefundCover\erp_order_credit_open(7, 0));
	pg_assert_same(array(1 => 2.0), \PgRefundCover\erp_return_order_preset($invoice, 7), 'the form opens with them alone');

	$scene(array(array(1 => 2)));
	pg_assert_same(false, \PgRefundCover\erp_order_credit_open(7, 1324), 'done once they are on it');
}
