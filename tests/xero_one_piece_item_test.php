<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the item a line goes on at Xero when it is sent as one instead
 * of its quantity: a second item of the product that tracks no stock, so an
 * item the shop tracks there is not lowered by 1
 * (includes/fn/accounting_sync_xero.php). The documents are sent to a
 * stand-in Xero by tests/helpers/xero_one_piece_item_run.php.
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

require_once(PG_FUNCTIONS_DIR . '/includes/api/outbound/webhooks.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/accounting_sync_xero.php');

// A shop whose product 9 is an item tracked as inventory at Xero, 10,000 of it.
// $taken: whether every document is taken, null to leave the answers to the test.
function xero_one_piece_item_sent($steps, $shop = array(), $taken = true)
{
	$shop += array('products' => array(9 => 'SCREW'), 'items' => array(array('Code' => 'SCREW', 'IsTrackedAsInventory' => true, 'QuantityOnHand' => 10000)));
	$text = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/xero_one_piece_item_run.php') . ' '
		. escapeshellarg((string) json_encode($shop + array('steps' => $steps))) . ' 2>&1');
	$out = json_decode($text, true);
	pg_assert_true(is_array($out), 'the documents are sent: ' . mb_substr($text, 0, 600));

	foreach ((is_array($out) && ($taken !== null)) ? $out['answers'] : array() as $answer) {
		pg_assert_same($taken, $answer['ok'], 'Xero\'s answer: ' . ($answer['error'] ?? ''));
	}

	return is_array($out) ? $out : array('answers' => array(), 'documents' => array(), 'items' => array(array('QuantityOnHand' => null)), 'calls' => array(), 'pairs' => array());
}

// Each document's lines as "item × quantity = amount".
function xero_one_piece_item_lines($out)
{
	return array_map(function ($document) {
		return array_map(function ($line) { return $line['item'] . ' × ' . $line['quantity'] . ' = ' . number_format($line['amount'], 2, '.', ''); }, $document['lines']);
	}, $out['documents']);
}

// 8,430 at 0.012345: Xero takes four decimals.
function xero_one_piece_item_fine($more = array())
{
	return $more + array('product_id' => 9, 'quantity' => '8430.0000', 'unit_price' => 1, 'unit_price_fine' => 12345, 'line_total' => 10407);
}

// 3 for 14.99, a total three times the price does not come to.
function xero_one_piece_item_uneven($more = array())
{
	return $more + array('product_id' => 9, 'quantity' => '3.0000', 'unit_price' => 500, 'line_total' => 1499);
}

// 3 at 5.00 less 1.00, a discount an invoice takes as it is.
function xero_one_piece_item_discounted($more = array())
{
	return $more + array('product_id' => 9, 'quantity' => '3.0000', 'unit_price' => 500, 'line_total' => 1500, 'discount_amount' => 100);
}

function test_xero_one_piece_item_leaves_the_stock()
{
	$out = xero_one_piece_item_sent(array(
		array('invoice', 1, array(11 => xero_one_piece_item_fine())),
		array('invoice', 2, array(21 => xero_one_piece_item_uneven())),
		array('invoice', 3, array(31 => array('product_id' => 9, 'quantity' => '2.5000', 'unit_price' => 333, 'line_total' => 832))),
	));

	pg_assert_same(array(array('SCREW (pg-9-sum) × 1 = 104.07'), array('SCREW (pg-9-sum) × 1 = 14.99'), array('SCREW (pg-9-sum) × 1 = 8.32')), xero_one_piece_item_lines($out),
		'a price Xero cannot take, a total the quantity does not divide, a part of a unit');
	pg_assert_same(10000, $out['items'][0]['QuantityOnHand'], 'nothing is taken out of the item the shop tracks');
	pg_assert_same(2, count($out['items']), 'one second item for all three');
	pg_assert_same(array('products_one_piece'), array_column($out['pairs'], 'local_table'), 'paired apart; the product\'s own item is not looked for');
	pg_assert_same('3 × Cup', $out['documents'][1]['lines'][0]['text'] ?? '', 'the text as before');
}

function test_xero_one_piece_item_own_item_stays()
{
	$out = xero_one_piece_item_sent(array(
		array('invoice', 1, array(
			11 => xero_one_piece_item_discounted(),
			12 => xero_one_piece_item_fine(),
			13 => xero_one_piece_item_fine(array('quantity' => '1.0000', 'line_total' => 1)),
			14 => array('product_id' => 9, 'quantity' => '1.0000', 'unit_price' => 333, 'line_total' => 340),
			15 => array('product_id' => 9, 'quantity' => '100.0000', 'unit_price' => 9, 'unit_price_fine' => 85000, 'line_total' => 850),
			16 => array('product_id' => 0, 'quantity' => '3.0000', 'unit_price' => 100, 'line_total' => 299),
		)),
	));

	pg_assert_same(array(array('SCREW × 3 = 14.00', 'SCREW (pg-9-sum) × 1 = 104.07', 'SCREW × 1 = 0.01', 'SCREW × 1 = 3.40', 'SCREW × 100 = 8.50', ' × 1 = 2.99')),
		xero_one_piece_item_lines($out), 'a line that goes with its quantity and one of a single piece stay on the product\'s own item; a line without a product has none');
	pg_assert_same(9895, $out['items'][0]['QuantityOnHand'], '3 + 1 + 1 + 100 taken out');
}

function test_xero_one_piece_item_sent_again()
{
	$invoice = function ($id) { return array('invoice', $id, array($id * 10 => xero_one_piece_item_uneven())); };

	$out = xero_one_piece_item_sent(array($invoice(1), array('forget', 9), $invoice(2)));
	pg_assert_same(2, count($out['items']), 'found again by its code once the pairing is lost');

	$out = xero_one_piece_item_sent(array(array('lose', 'Items'), $invoice(1), array('again', 1), array('lose', 'Invoices'), $invoice(2)), array(), null);
	pg_assert_same(array(false, true, false), array_column($out['answers'], 'ok'), 'the answers to the item and to the second invoice lost');
	pg_assert_same(2, count($out['items']), 'the item whose answer was lost is found, no second one made');
	pg_assert_same(array(array('SCREW (pg-9-sum) × 1 = 14.99'), array('SCREW (pg-9-sum) × 1 = 14.99')), xero_one_piece_item_lines($out));

	$out = xero_one_piece_item_sent(array($invoice(1), array('change', 'SCREW (pg-9-sum)', array('inactive' => true)), $invoice(2)));
	pg_assert_same(array(array('SCREW (pg-9-sum) × 1 = 14.99'), array('SCREW (pg-9-sum) × 1 = 14.99')), xero_one_piece_item_lines($out), 'made inactive there: the same item by its pairing');
	pg_assert_same(2, count($out['items']));
}

function test_xero_one_piece_item_changed_there()
{
	$changes = array(
		'deleted'                    => array(null, 'SCREW (pg-9-sum)', 2),
		'given another code'         => array(array('Code' => 'SCREW SUM'), 'SCREW SUM', 2),
		'tracked, with none on hand' => array(array('IsTrackedAsInventory' => true, 'QuantityOnHand' => 0), 'SCREW (pg-9-sum-2)', 3),
	);

	foreach ($changes as $what => $change) {
		$out = xero_one_piece_item_sent(array(
			array('invoice', 1, array(11 => xero_one_piece_item_uneven())),
			array('change', 'SCREW (pg-9-sum)', $change[0]),
			array('invoice', 2, array(21 => xero_one_piece_item_uneven())),
			array('again', 2),
		), array(), null);

		pg_assert_same(array(true, false, true), array_column($out['answers'], 'ok'), $what . ': the refused document goes on the next try');
		pg_assert_same(900, $out['answers'][1]['wait'] ?? 0, $what . ': it waits past the time Xero keeps the refusal');
		pg_assert_same(array($change[1] . ' × 1 = 14.99'), xero_one_piece_item_lines($out)[1] ?? array(), $what);
		pg_assert_same($change[2], count($out['items']), $what . ': no item too many');
	}

	$out = xero_one_piece_item_sent(array(
		array('invoice', 1, array(11 => xero_one_piece_item_uneven(), 12 => array('product_id' => 9, 'quantity' => '20000.0000', 'unit_price' => 1, 'line_total' => 20000))),
	), array(), false);
	pg_assert_false(isset($out['answers'][0]['wait']), 'refused for another reason: Xero\'s own words, no wait');
}

function test_xero_one_piece_item_credit_note()
{
	$out = xero_one_piece_item_sent(array(
		array('invoice', 1, array(11 => xero_one_piece_item_uneven(), 12 => xero_one_piece_item_discounted(), 13 => xero_one_piece_item_discounted())),
		array('credit note', 2, array(
			21 => array('product_id' => 9, 'parent_line_id' => 11, 'quantity' => '1.0000', 'unit_price' => 500, 'line_total' => 500),
			22 => xero_one_piece_item_discounted(array('parent_line_id' => 12, 'tax_rate' => 20, 'tax_total' => 280)),
			23 => xero_one_piece_item_discounted(array('parent_line_id' => 13, 'quantity' => '2.0000', 'line_total' => 1000, 'discount_amount' => 67)),
		)),
		array('credit note', 3, array(
			31 => array('product_id' => 9, 'parent_line_id' => 11, 'quantity' => '2.0000', 'unit_price' => 500, 'line_total' => 1000),
			32 => xero_one_piece_item_discounted(array('parent_line_id' => 13, 'quantity' => '1.0000', 'line_total' => 500, 'discount_amount' => 33)),
		)),
	));

	pg_assert_same(array(
		array('SCREW (pg-9-sum) × 1 = 14.99', 'SCREW × 3 = 14.00', 'SCREW × 3 = 14.00'),
		array('SCREW (pg-9-sum) × 1 = 5.00', 'SCREW × 2 = 9.34', 'SCREW × 1 = 4.66', 'SCREW × 1 = 4.67', 'SCREW × 1 = 4.66'),
		array('SCREW (pg-9-sum) × 2 = 10.00', 'SCREW × 1 = 4.67'),
	), xero_one_piece_item_lines($out), 'each line goes back to the item it was sold on; whole units of the own item with their count');
	pg_assert_same(10000, $out['items'][0]['QuantityOnHand'], 'the 6 sold came back, nothing of the line sold as one');
	pg_assert_same(array(1.87, 0.93), array_column(array_slice($out['documents'][1]['lines'] ?? array(), 1, 2), 'tax'), 'the line\'s tax shared, 2.80 in all');

	$out = xero_one_piece_item_sent(array(array('credit note', 2, array(21 => xero_one_piece_item_discounted()))));
	pg_assert_same(array(array('SCREW (pg-9-sum) × 1 = 14.00')), xero_one_piece_item_lines($out), 'the sold line not known: by its own figures');
}

function test_xero_one_piece_item_credit_lines()
{
	$line = array('product_id' => 9, 'quantity' => 8430, 'unit_price' => 9, 'unit_price_fine' => 85000, 'line_total' => 71655, 'discount_amount' => 1000, 'tax_total' => 14131);
	$parts = pg_accounting_sync_xero_credit_lines($line + array('sale_line' => array('quantity' => 1, 'unit_price' => 1)));

	pg_assert_same(array(8430, 70655, 14131), array(array_sum(array_column($parts, 'quantity')), array_sum(array_column($parts, 'line_total')), array_sum(array_column($parts, 'tax_total'))),
		'the units, the amount and the tax are the line\'s');
	pg_assert_same(array(9, 8), array_column($parts, 'unit_price'));

	$whole = array('product_id' => 9, 'quantity' => 2, 'unit_price' => 500, 'line_total' => 1000, 'discount_amount' => 100, 'sale_line' => array('quantity' => 1, 'unit_price' => 1));
	pg_assert_same(array($whole), pg_accounting_sync_xero_credit_lines($whole), 'one that divides stays one line');

	$part = array('quantity' => '0.5000', 'line_total' => 250) + $whole;
	pg_assert_same(array($part), pg_accounting_sync_xero_credit_lines($part), 'a part of a unit cannot be split');
}

function test_xero_one_piece_item_code()
{
	pg_assert_same('SKU-1 (pg-9-sum)', pg_accounting_sync_xero_one_piece_code(' SKU-1 ', 9));
	pg_assert_same('SKU-1 (pg-9-sum-2)', pg_accounting_sync_xero_one_piece_code('SKU-1', 9, true));
	pg_assert_same('pg-9 (pg-9-sum)', pg_accounting_sync_xero_one_piece_code('A "B"', 9));
	pg_assert_same('pg-9 (pg-9-sum)', pg_accounting_sync_xero_one_piece_code('', 9));
	pg_assert_same(str_repeat('ş', 19) . ' (pg-9-sum)', pg_accounting_sync_xero_one_piece_code(str_repeat('ş', 60), 9), 'the SKU is cut, never the product\'s id');
	pg_assert_same(30, mb_strlen(pg_accounting_sync_xero_one_piece_code(str_repeat('a', 60), 4294967295, true)), 'the longest');

	$out = xero_one_piece_item_sent(array(
		array('invoice', 1, array(11 => xero_one_piece_item_uneven(), 12 => xero_one_piece_item_uneven(array('product_id' => 10)))),
	), array('products' => array(9 => str_repeat('a', 40) . 'x', 10 => str_repeat('a', 40) . 'y'), 'items' => array()));

	pg_assert_same(array(array(str_repeat('a', 19) . ' (pg-9-sum) × 1 = 14.99', str_repeat('a', 18) . ' (pg-10-sum) × 1 = 14.99')), xero_one_piece_item_lines($out),
		'two long SKUs that begin alike keep an item each');
}

function test_xero_one_piece_item_code_held()
{
	foreach (array('tracked as inventory' => array('IsTrackedAsInventory' => true, 'QuantityOnHand' => 5), 'inactive' => array('inactive' => true)) as $what => $held) {
		$out = xero_one_piece_item_sent(array(
			array('invoice', 1, array(11 => xero_one_piece_item_uneven())),
			array('forget', 9),
			array('invoice', 2, array(21 => xero_one_piece_item_uneven())),
		), array('items' => array($held + array('Code' => 'SCREW (pg-9-sum)'))));

		pg_assert_same(array(array('SCREW (pg-9-sum-2) × 1 = 14.99'), array('SCREW (pg-9-sum-2) × 1 = 14.99')), xero_one_piece_item_lines($out), 'an item of that code ' . $what . ' is not taken');
		pg_assert_same($held['QuantityOnHand'] ?? null, $out['items'][0]['QuantityOnHand'] ?? null);
		pg_assert_same(2, count($out['items']), 'and one second item is made');
	}

	$out = xero_one_piece_item_sent(array(array('invoice', 1, array(11 => xero_one_piece_item_uneven()))), array('items' => array(
		array('Code' => 'SCREW (pg-9-sum)', 'IsTrackedAsInventory' => true, 'QuantityOnHand' => 5),
		array('Code' => 'SCREW (pg-9-sum-2)', 'IsTrackedAsInventory' => true, 'QuantityOnHand' => 5))), false);
	pg_assert_same('Xero tracks the item SCREW (pg-9-sum-2) as stock, so a line sent as one cannot go on it.', $out['answers'][0]['error'] ?? '', 'both codes held: refused with the reason');
	pg_assert_same(array(), $out['documents'], 'and nothing is sent');
}

function test_xero_one_piece_item_gift_card_refund()
{
	$refund = array('product_id' => 9, 'quantity' => 1, 'unit_price' => 700);
	$out = xero_one_piece_item_sent(array(
		array('order', 1, array(xero_one_piece_item_uneven()), array(9), 'ACCREC'),
		array('order', 2, array($refund + array('sale_line' => xero_one_piece_item_uneven())), array(9), 'ACCRECCREDIT'),
		array('order', 3, array($refund + array('sale_line' => xero_one_piece_item_discounted())), array(9), 'ACCRECCREDIT'),
		array('order', 4, array($refund + array('sale_line' => null)), array(9), 'ACCRECCREDIT'),
	));

	pg_assert_same(array(array('SCREW (pg-9-sum) × 1 = 14.99'), array('SCREW (pg-9-sum) × 1 = 7.00'), array('SCREW × 1 = 7.00'), array('SCREW × 1 = 7.00')), xero_one_piece_item_lines($out),
		'a refund goes back to the item the cards were sold on');
}
