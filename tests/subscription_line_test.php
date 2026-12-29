<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the line a subscription is renewed by
 * (includes/fn/subscription_line.php): without a line of its own every
 * figure is the first order's line's, to the minor unit; with one its
 * product, quantity and form answers win in every reader, and the renewal's
 * line and the amount told before it are the same.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/functions.php');
require_once(__DIR__ . '/helpers/source_reader.php');

function subscription_line_test_item(array $over = array())
{
	return array_merge(array('price' => '1250', 'quantity' => '2', 'tax_total' => '500', 'tax_rate' => '20.000', 'include_tax' => 0), $over);
}

function test_subscription_line_without_an_own_one_is_the_first_orders()
{
	$item = subscription_line_test_item(array('id' => '9', 'product_id' => '44', 'ship_to_id' => '3'));

	pg_assert_same($item, pg_subscription_line_of($item, null), 'untouched');
	pg_assert_same($item, pg_subscription_line_own_item(array('id' => 1, 'product_id' => '44'), $item), 'a row of before the upgrade');
	pg_assert_same($item, pg_subscription_line_own_item(array('id' => 1, 'product_id' => '45', 'quantity' => null, 'line_answers' => null), $item), 'nor by the product alone');
	pg_assert_same($item, pg_subscription_line_of_row($item, null));

	$row = $item + array('own_quantity' => null, 'own_product_id' => '45', 'first_product_id' => '44');
	pg_assert_same($row, pg_subscription_line_of_row($row, array('price' => '9999', 'rate' => 20)));
	pg_assert_same(array(70, 80, 60, 9, 3), pg_subscription_renewal_answers_params($item, 70, 60, 80), 'the first line\'s answers are copied');
}

function test_subscription_line_own_quantity()
{
	$line = pg_subscription_line_of(subscription_line_test_item(), 3);

	pg_assert_same(array('1250', 3, 750), array($line['price'], $line['quantity'], $line['tax_total']), 'the tax moves with the quantity');
	pg_assert_same(4500, pg_subscription_price_amount($line, 1250));
	pg_assert_same(4500, pg_subscription_price_amount(array('today' => array('price' => '1250', 'rate' => 20.0, 'step' => 1)) + $line, 1250), 'with today\'s rate too');

	$figures = pg_subscription_renewal_figures(array('amount' => 4500, 'currency' => 'USD'), array('today' => array('price' => '1250', 'rate' => 20.0, 'step' => 1)) + $line);
	pg_assert_same(array(1250, 3, 3750, 750, 4500), array($figures['price'], $figures['quantity'], $figures['subtotal'], $figures['tax'], $figures['total']), 'the renewal order\'s line');

	$inside = pg_subscription_line_of(subscription_line_test_item(array('include_tax' => 1, 'price' => '1200', 'tax_total' => '400')), 1);
	pg_assert_same(array(1, 200, 1200), array($inside['quantity'], $inside['tax_total'], pg_subscription_price_amount($inside, 1200)), 'the tax inside the price');
}

function test_subscription_line_own_quantity_is_taxed_as_the_cart_taxes_it()
{
	// Three at 99 yen with 10% on top: 30 yen of tax, no third of which is whole yen.
	$yen = array('price' => '9900', 'quantity' => '3', 'tax_total' => '3000', 'tax_rate' => '10.000', 'include_tax' => 0);
	$today = array('price' => '9900', 'rate' => 10.0, 'step' => 100);

	foreach (array(1 => 1000, 2 => 2000, 4 => 4000, 10 => 9900) as $quantity => $tax) {
		$line = pg_subscription_line_of($yen, $quantity, null, 100);

		pg_assert_same($tax, $line['tax_total'], $quantity . ' pieces');
		pg_assert_same(9900 * $quantity + $tax, pg_subscription_price_amount(array('today' => $today) + $line, 9900), $quantity . ' pieces, the amount');
	}

	$old = pg_subscription_line_of(array('tax_rate' => null, 'tax_total' => '2500') + $yen, 1, null, 100);
	pg_assert_same(800, $old['tax_total'], 'a line without a stored rate: its share, in whole yen');

	// One at 9.99 with 20%: its 2.00 is rounded once, not ten times.
	$cents = pg_subscription_line_of(array('price' => '999', 'quantity' => '1', 'tax_total' => '200', 'tax_rate' => '20.000', 'include_tax' => 0), 10);
	pg_assert_same(1998, $cents['tax_total'], 'ten pieces');

	$same = pg_subscription_line_of(array('tax_total' => '3001') + $yen, 3, null, 100);
	pg_assert_same('3001', $same['tax_total'], 'the quantity of the first order keeps its tax');
}

function test_subscription_line_own_product()
{
	$today = array('price' => '1990', 'rate' => 10.0, 'step' => 1);
	$row = pg_subscription_line_of_row(subscription_line_test_item() + array('own_quantity' => '2', 'own_product_id' => '45', 'first_product_id' => '44'), $today);

	pg_assert_same(array(1990, 2, 398, 10.0), array($row['price'], $row['quantity'], $row['tax_total'], $row['tax_rate']), 'today\'s price and rate, not the first product\'s');
	pg_assert_same($row, pg_subscription_line_of_row($row, $today), 'made once');
	pg_assert_same(4378, pg_subscription_price_amount(array('today' => $today) + $row, $today['price']));

	$figures = pg_subscription_renewal_figures(array('amount' => 4378, 'currency' => 'USD'), array('today' => $today) + $row);
	pg_assert_same(array(1990, 2, 398, 4378), array($figures['price'], $figures['quantity'], $figures['tax'], $figures['total']), 'the charge is what the notice run works out');

	$gone = pg_subscription_line_of_row(subscription_line_test_item() + array('own_quantity' => '1', 'own_product_id' => '45', 'first_product_id' => '44'), null);
	pg_assert_same(array('1250', 1, 250), array($gone['price'], $gone['quantity'], $gone['tax_total']), 'no price of today: the first line\'s stands in');

	$inside = pg_subscription_line_of(subscription_line_test_item(array('include_tax' => 1)), 2, array('price' => '1100', 'rate' => 10.0, 'step' => 1, 'include_tax' => 1));
	pg_assert_same(array(1100, 200), array($inside['price'], $inside['tax_total']), 'the tax inside the price');
}

function test_subscription_line_answers()
{
	pg_assert_same(null, pg_subscription_line_answers(null), 'the first order\'s hold');
	pg_assert_same(array(), pg_subscription_line_answers('[]'), 'none');
	pg_assert_same(array(), pg_subscription_line_answers('not json'));

	$stored = json_encode(array(
		array('field_id' => 5, 'name' => 'Grind', 'type' => 'standard', 'data' => 'Filter', 'unit' => 2),
		array('field_id' => 0, 'data' => 'nobody\'s'), 'text', array('field_id' => 6),
	));
	pg_assert_same(array(
		array('field_id' => 5, 'name' => 'Grind', 'type' => 'standard', 'data' => 'Filter', 'unit' => 2),
		array('field_id' => 6, 'name' => '', 'type' => '', 'data' => '', 'unit' => 0),
	), pg_subscription_line_answers($stored));

	$item = pg_subscription_line_own_item(array('id' => 1, 'product_id' => '44', 'quantity' => null, 'line_answers' => $stored), array('id' => '9', 'product_id' => '44', 'ship_to_id' => '3'));
	pg_assert_same(2, count($item['answers']));
	pg_assert_same(array(70, 80, 60, -1, 3), pg_subscription_renewal_answers_params($item, 70, 60, 80), 'the recipient\'s are still copied, the line\'s are not');

	$item = pg_subscription_line_own_item(array('id' => 1, 'product_id' => '44', 'quantity' => null, 'line_answers' => '[]'), array('id' => '9', 'product_id' => '44', 'ship_to_id' => '3'));
	pg_assert_same(-1, pg_subscription_renewal_answers_params($item, 70, 60, 80)[3], 'none is none, not the first order\'s');
}

// The names and codes, run as SQL over the three rows a reader joins.
function test_subscription_line_names_the_product_it_is_changed_to()
{
	if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		return;
	}

	$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/subscription_line_run.php') . ' 2>&1');
	$got = json_decode($output, true);

	pg_assert_true(is_array($got), 'ran: ' . substr($output, 0, 600));
	pg_assert_same(array('First title', 'FIRST'), $got['1'] ?? null, 'as before');
	pg_assert_same(array('First title', 'FIRST'), $got['2'] ?? null, 'another product_id without an own line changes nothing');
	pg_assert_same(array('First title', 'FIRST'), $got['3'] ?? null, 'an own quantity');
	pg_assert_same(array('Second', 'SECOND'), $got['4'] ?? null, 'another product');
	pg_assert_same($got['1'], $got['old'] ?? null, 'before the upgrade');
}

// A reader that takes the first order's quantity or product name by itself
// would show and charge what the customer has changed.
function test_subscription_line_readers_ask_the_one_place()
{
	foreach (glob(PG_FUNCTIONS_DIR . '/includes/fn/subscription*.php') as $file) {
		foreach (preg_split('/^function /m', pg_test_read_source($file)) as $part) {
			if (!preg_match('/FROM subscriptions AS s\b/', $part) || !preg_match('/\boi\.(quantity|product_name|price)\b/', $part)) {
				continue;
			}

			pg_assert_contains('pg_subscription_line_', $part, basename($file) . ': ' . strtok($part, '('));
		}
	}
}

// The person's own words leave with the rest and are handed out with it.
function test_subscription_line_answers_are_personal_data()
{
	$fields = pg_privacy_erase_tables()['subscriptions']['fields'];

	pg_assert_true(array_key_exists('line_answers', $fields) && ($fields['line_answers'] === null));
	pg_assert_contains("', quantity, line_answers'", pg_test_function_source('pg_privacy_export_subscriptions_sql'));
}

// The old amount goes over the new pieces while a rise waits. What does not
// divide is the order's discount: no tax appears where none is due, and the
// order adds up to what is charged.
function test_subscription_line_old_amount_over_more_pieces()
{
	$cases = array(
		'10.00 over 3, tax exempt'     => array(1000, 'USD', 1, 3, 0.0, array(334, 1002, 2, 0)),
		'JPY 100 over 150'             => array(10000, 'JPY', 100, 150, 0.0, array(100, 15000, 5000, 0)),
		'0.02 over 3'                  => array(2, 'USD', 1, 3, 0.0, array(1, 3, 1, 0)),
		'12.00 over 7 at 20 percent'   => array(1200, 'USD', 1, 7, 20.0, array(143, 1001, 1, 200)),
		'12.00 over 5, divides'        => array(1200, 'USD', 1, 5, 20.0, array(200, 1000, 0, 200)),
	);

	foreach ($cases as $name => $c) {
		$today = array('price' => '900000', 'rate' => $c[4], 'step' => $c[2]);

		foreach (array('today' => array('today' => $today), 'own currency' => array('today' => array('price' => '0', 'currency' => $c[1]) + $today)) as $way => $item) {
			$got = pg_subscription_renewal_figures(array('amount' => $c[0], 'currency' => $c[1]), subscription_line_test_item($item + array('price' => '900000', 'quantity' => (string) $c[3], 'tax_total' => '0')));
			pg_assert_true(is_array($got), $name . ', ' . $way . ': a renewal is never held back for it');
			pg_assert_same($c[5], array($got['price'], $got['subtotal'], $got['discount'] ?? 0, $got['tax']), $name . ', ' . $way);
			pg_assert_same($c[0], $got['subtotal'] - ($got['discount'] ?? 0) + $got['tax'], $name . ' adds up');
		}
	}

	pg_assert_contains("'discount'                => \$figures['discount'] ?? 0", file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/subscription_renewal.php'), 'the order keeps it');
}
