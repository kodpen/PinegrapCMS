<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a marketplace order line cancelled after import
 * (includes/fn/marketplace_line_cancel.php): which lines drop, what stops
 * a drop, and that a second pass over the same package drops nothing.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/outbound/orders.php');

function _mp_line_cancel_line($code, $quantity, $price = 1000, $discount = 0)
{
	return array(
		'remote_line_id' => 'r-' . $code,
		'code'           => $code,
		'sku'            => $code,
		'name'           => 'Product ' . $code,
		'quantity'       => $quantity,
		'price'          => $price,
		'tax'            => 0,
		'discount'       => $discount,
		'discount_total' => $discount * $quantity,
	);
}

function test_mp_line_cancel_a_cancelled_line_drops()
{
	$held = array(_mp_line_cancel_line('A', 1), _mp_line_cancel_line('B', 1, 2500));

	$result = mp_line_cancel_compare($held, array(_mp_line_cancel_line('A', 1)), array(_mp_line_cancel_line('B', 1, 2500)));

	pg_assert_same(1, count($result['drops']));
	pg_assert_same(1, $result['drops'][0]['index']);
	pg_assert_same(1, $result['drops'][0]['quantity']);
	pg_assert_false($result['all']);
	pg_assert_same(0, $result['lines'][1]['quantity'], 'the held line keeps no unit');
	pg_assert_same(1, $result['lines'][1]['dropped'], 'and records the unit dropped');
	pg_assert_same(1, $result['lines'][0]['quantity']);
}

function test_mp_line_cancel_a_missing_line_never_drops()
{
	$held = array(_mp_line_cancel_line('A', 1), _mp_line_cancel_line('B', 1));

	// B is not in the answer at all, and nothing says it was cancelled: a
	// partly read response must not delete an order line.
	$result = mp_line_cancel_compare($held, array(_mp_line_cancel_line('A', 1)), array());

	pg_assert_same(array(), $result['drops']);
	pg_assert_false($result['all']);
	pg_assert_same($held, $result['lines']);
}

function test_mp_line_cancel_a_reduced_quantity_drops_only_the_cancelled_units()
{
	$held = array(_mp_line_cancel_line('A', 3, 1000, 100));

	$result = mp_line_cancel_compare($held, array(_mp_line_cancel_line('A', 2, 1000, 100)), array(_mp_line_cancel_line('A', 1, 1000, 100)));

	pg_assert_same(1, count($result['drops']));
	pg_assert_same(1, $result['drops'][0]['quantity']);
	pg_assert_same(2, $result['lines'][0]['quantity']);
	pg_assert_same(200, $result['lines'][0]['discount_total'], 'the discount of the dropped unit leaves with it');
	pg_assert_false($result['all']);

	// A cancelled count larger than what the order holds beyond the live
	// lines drops only that difference.
	$result = mp_line_cancel_compare($held, array(_mp_line_cancel_line('A', 2, 1000, 100)), array(_mp_line_cancel_line('A', 5, 1000, 100)));
	pg_assert_same(1, $result['drops'][0]['quantity']);
}

function test_mp_line_cancel_every_line_cancelled_is_the_package_cancel()
{
	$held = array(_mp_line_cancel_line('A', 1), _mp_line_cancel_line('B', 2));

	$result = mp_line_cancel_compare($held, array(), array(_mp_line_cancel_line('A', 1), _mp_line_cancel_line('B', 2)));

	pg_assert_true($result['all']);
}

function test_mp_line_cancel_a_second_pass_drops_nothing()
{
	$held = array(_mp_line_cancel_line('A', 1), _mp_line_cancel_line('B', 2));
	$live = array(_mp_line_cancel_line('A', 1), _mp_line_cancel_line('B', 1));
	$cancelled = array(_mp_line_cancel_line('B', 1));

	$first = mp_line_cancel_compare($held, $live, $cancelled);
	pg_assert_same(1, count($first['drops']));

	// The webhook and the scheduled pull both see the package: the second
	// compares with what the first wrote, so the stock comes back once.
	$second = mp_line_cancel_compare($first['lines'], $live, $cancelled);
	pg_assert_same(array(), $second['drops']);
	pg_assert_same($first['lines'], $second['lines']);
	pg_assert_same(1, $second['lines'][1]['dropped']);
}

function test_mp_line_cancel_lines_match_on_price_and_code()
{
	$held = array(_mp_line_cancel_line('A', 1, 1000), _mp_line_cancel_line('A', 1, 1500));

	$result = mp_line_cancel_compare($held, array(_mp_line_cancel_line('A', 1, 1000)), array(_mp_line_cancel_line('A', 1, 1500)));

	pg_assert_same(1, count($result['drops']));
	pg_assert_same(1, $result['drops'][0]['index']);
}

function test_mp_line_cancel_block_conditions()
{
	pg_assert_same('', mp_line_cancel_block(false, false, false));
	pg_assert_same('shipped', mp_line_cancel_block(true, false, false), 'a ship date');
	pg_assert_same('shipped', mp_line_cancel_block(false, true, false), 'a tracking number');
	pg_assert_same('invoiced', mp_line_cancel_block(false, false, true), 'an invoice or e-document');
	pg_assert_same('shipped', mp_line_cancel_block(true, true, true));
}

function test_mp_line_cancel_amount_and_kept_lines()
{
	$line = _mp_line_cancel_line('A', 3, 1000, 100);
	$line['tax'] = 180;

	pg_assert_same(2 * (1000 - 100 + 180), mp_line_cancel_amount($line, 2));

	$held = array(array('quantity' => 0, 'dropped' => 1) + _mp_line_cancel_line('A', 1), _mp_line_cancel_line('B', 2));
	$held[0]['quantity'] = 0;

	pg_assert_same(array('B'), array_column(mp_line_cancel_kept($held), 'code'));
	pg_assert_same(array('A'), array_column(mp_line_cancel_dropped($held), 'code'));
}

function test_mp_line_cancel_dropped_reads_a_stored_text()
{
	pg_assert_same(array(), mp_line_cancel_dropped_json(''));
	pg_assert_same(array(), mp_line_cancel_dropped_json('not json'));

	$held = array(_mp_line_cancel_line('A', 0), _mp_line_cancel_line('B', 1));
	$held[0]['dropped'] = 2;

	$dropped = mp_line_cancel_dropped_json(json_encode($held));
	pg_assert_same(1, count($dropped));
	pg_assert_same(2, $dropped[0]['dropped']);
}
