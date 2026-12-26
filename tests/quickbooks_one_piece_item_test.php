<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the item a line goes on at QuickBooks when it is sent as one
 * instead of its quantity: a second item of the product that tracks no
 * stock, so an item the shop tracks there is not lowered by 1
 * (includes/fn/accounting_sync_quickbooks.php). The documents are sent to a
 * stand-in QuickBooks by tests/helpers/quickbooks_one_piece_item_run.php.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/accounting_sync_quickbooks.php');

// A shop whose product 9 is an item tracked as stock at QuickBooks, 10,000 of it.
function quickbooks_one_piece_item_sent($steps, $shop = array(), $taken = true)
{
	$shop += array('products' => array(9 => 'SCREW'), 'items' => array(array('Name' => 'SCREW', 'Type' => 'Inventory', 'QtyOnHand' => 10000)));
	$text = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/quickbooks_one_piece_item_run.php') . ' '
		. escapeshellarg((string) json_encode($shop + array('steps' => $steps))) . ' 2>&1');
	$out = json_decode($text, true);
	pg_assert_true(is_array($out), 'the documents are sent: ' . mb_substr($text, 0, 600));

	foreach (is_array($out) ? $out['answers'] : array() as $answer) {
		pg_assert_same($taken, $answer['ok'], 'QuickBooks\' answer: ' . ($answer['error'] ?? ''));
	}

	return is_array($out) ? $out : array('documents' => array(), 'items' => array(array('QtyOnHand' => null)), 'calls' => array(), 'pairs' => array());
}

// Each document's lines as "item × qty".
function quickbooks_one_piece_item_lines($out)
{
	return array_map(function ($document) {
		return array_map(function ($line) { return $line['item'] . ' × ' . $line['qty']; }, $document['lines']);
	}, $out['documents']);
}

function quickbooks_one_piece_item_fine($more = array())
{
	return $more + array('product_id' => 9, 'quantity' => '8430.0000', 'unit_price' => 9, 'unit_price_fine' => 85000, 'line_total' => 71655);
}

// 3 at 5.00 less 1.00: 14.00 does not divide by 3.
function quickbooks_one_piece_item_discounted($more = array())
{
	return $more + array('product_id' => 9, 'quantity' => '3.0000', 'unit_price' => 500, 'line_total' => 1500, 'discount_amount' => 100);
}

function test_quickbooks_one_piece_item_leaves_the_stock()
{
	$out = quickbooks_one_piece_item_sent(array(
		array('invoice', 1, array(11 => quickbooks_one_piece_item_fine())),
		array('invoice', 2, array(21 => quickbooks_one_piece_item_discounted())),
		array('invoice', 3, array(31 => array('product_id' => 9, 'quantity' => '1.5000', 'unit_price' => 500, 'line_total' => 750))),
	));

	pg_assert_same(array(array('SCREW (pg-9-sum) × 1'), array('SCREW (pg-9-sum) × 1'), array('SCREW (pg-9-sum) × 1')), quickbooks_one_piece_item_lines($out),
		'a fine price, a discount that does not divide, a part of a unit');
	pg_assert_same(10000, $out['items'][0]['QtyOnHand'], 'nothing is taken out of the item the shop tracks');
	pg_assert_same(2, count($out['items']), 'one second item for all three');
	pg_assert_same('NonInventory', $out['items'][1]['Type'] ?? '');
	pg_assert_same(array('products_one_piece'), array_column($out['pairs'], 'local_table'), 'paired apart; the product\'s own item is not looked for');
	pg_assert_same('Cup (8,430 × 0.085)', $out['documents'][0]['lines'][0]['text'] ?? '', 'the text as before');
}

function test_quickbooks_one_piece_item_own_item_stays()
{
	$out = quickbooks_one_piece_item_sent(array(
		array('invoice', 1, array(
			11 => array('product_id' => 9, 'quantity' => '4.0000', 'unit_price' => 500, 'line_total' => 2000, 'discount_amount' => 200),
			12 => quickbooks_one_piece_item_fine(),
			13 => quickbooks_one_piece_item_fine(array('quantity' => '1.0000', 'line_total' => 9)),
			14 => array('product_id' => 9, 'quantity' => '1.0000', 'unit_price' => 333, 'line_total' => 333, 'discount_amount' => 10),
			15 => array('product_id' => 0, 'quantity' => '3.0000', 'unit_price' => 100, 'line_total' => 300, 'discount_amount' => 1),
		)),
	));

	pg_assert_same(array(array('SCREW × 4', 'SCREW (pg-9-sum) × 1', 'SCREW × 1', 'SCREW × 1', 'pg-charges × 1')), quickbooks_one_piece_item_lines($out),
		'a line that divides and one of a single piece stay on the product\'s own item; a line without a product on the charges');
	pg_assert_same(9994, $out['items'][0]['QtyOnHand'], '4 + 1 + 1 taken out');
}

function test_quickbooks_one_piece_item_sent_again()
{
	$out = quickbooks_one_piece_item_sent(array(
		array('invoice', 1, array(11 => quickbooks_one_piece_item_fine())),
		array('again', 1),
		array('forget', 9),
		array('invoice', 2, array(21 => quickbooks_one_piece_item_fine())),
	));

	pg_assert_same(array(array('SCREW (pg-9-sum) × 1'), array('SCREW (pg-9-sum) × 1')), quickbooks_one_piece_item_lines($out), 'one document for the repeated send');
	pg_assert_same(2, count($out['items']), 'found again by its name once the pairing is lost');
	pg_assert_same($out['answers'][0]['remote_id'], $out['answers'][1]['remote_id']);
}

function test_quickbooks_one_piece_item_credit_note()
{
	$out = quickbooks_one_piece_item_sent(array(
		array('invoice', 1, array(11 => quickbooks_one_piece_item_discounted(), 12 => array('product_id' => 9, 'quantity' => '3.0000', 'unit_price' => 500, 'line_total' => 1500))),
		array('credit note', 2, array(
			21 => quickbooks_one_piece_item_discounted(array('parent_line_id' => 11, 'quantity' => '1.0000', 'line_total' => 500, 'discount_amount' => 33)),
			22 => array('product_id' => 9, 'parent_line_id' => 12, 'quantity' => '2.0000', 'unit_price' => 500, 'line_total' => 1000),
		)),
		array('credit note', 3, array(
			31 => quickbooks_one_piece_item_discounted(array('parent_line_id' => 11, 'quantity' => '2.0000', 'line_total' => 1000, 'discount_amount' => 67)),
			32 => array('product_id' => 9, 'parent_line_id' => 12, 'quantity' => '0.5000', 'unit_price' => 500, 'line_total' => 250),
		)),
	));

	pg_assert_same(array(
		array('SCREW (pg-9-sum) × 1', 'SCREW × 3'),
		array('SCREW (pg-9-sum) × 1', 'SCREW × 2'),
		array('SCREW (pg-9-sum) × 1', 'SCREW × 1'),
	), quickbooks_one_piece_item_lines($out), 'each line goes back to the item it was sold on, whatever its own quantity');
	pg_assert_same(10000, $out['items'][0]['QtyOnHand'], 'the 3 sold came back, nothing of the line sold as one');
}

function test_quickbooks_one_piece_item_name()
{
	pg_assert_same('SKU-1 (pg-9-sum)', pg_accounting_sync_quickbooks_one_piece_name('SKU-1', 9));
	pg_assert_same('SKU-1 (pg-9-sum-2)', pg_accounting_sync_quickbooks_one_piece_name('SKU-1', 9, true));

	$long = str_repeat('ş', 100);
	pg_assert_same(str_repeat('ş', 89) . ' (pg-9-sum)', pg_accounting_sync_quickbooks_one_piece_name($long, 9), 'the SKU is cut, never the product\'s id');
	pg_assert_same(100, mb_strlen(pg_accounting_sync_quickbooks_one_piece_name($long, 4294967295, true)), 'the longest');
	pg_assert_same(str_repeat('a', 88) . ' (pg-9-sum)', pg_accounting_sync_quickbooks_one_piece_name(str_repeat('a', 88) . ' bcdefghijkl', 9), 'no space left where it is cut');

	$out = quickbooks_one_piece_item_sent(array(
		array('invoice', 1, array(11 => quickbooks_one_piece_item_fine(), 12 => quickbooks_one_piece_item_fine(array('product_id' => 10)), 13 => quickbooks_one_piece_item_fine(array('product_id' => 12)))),
	), array('products' => array(9 => str_repeat('a', 99) . 'x', 10 => str_repeat('a', 99) . 'y', 12 => "Tom's: M4"), 'items' => array()));

	pg_assert_same(array(array(str_repeat('a', 89) . ' (pg-9-sum) × 1', str_repeat('a', 88) . ' (pg-10-sum) × 1', 'pg-12 (pg-12-sum) × 1')), quickbooks_one_piece_item_lines($out),
		'two long SKUs that begin alike keep an item each; one QuickBooks does not take goes by the product\'s id');
}

function test_quickbooks_one_piece_item_name_held()
{
	foreach (array('tracked as stock' => array('Type' => 'Inventory', 'QtyOnHand' => 5), 'inactive' => array('Active' => false)) as $what => $held) {
		$out = quickbooks_one_piece_item_sent(array(
			array('invoice', 1, array(11 => quickbooks_one_piece_item_fine())),
			array('forget', 9),
			array('invoice', 2, array(21 => quickbooks_one_piece_item_fine())),
		), array('items' => array($held + array('Name' => 'SCREW (pg-9-sum)'))));

		pg_assert_same(array(array('SCREW (pg-9-sum-2) × 1'), array('SCREW (pg-9-sum-2) × 1')), quickbooks_one_piece_item_lines($out), 'an item of that name ' . $what . ' is not taken');
		pg_assert_same($held['QtyOnHand'] ?? null, $out['items'][0]['QtyOnHand'] ?? null);
		pg_assert_same(2, count($out['items']), 'and one second item is made');
	}

	$out = quickbooks_one_piece_item_sent(array(array('invoice', 1, array(11 => quickbooks_one_piece_item_fine()))), array('items' => array(
		array('Name' => 'SCREW (pg-9-sum)', 'Type' => 'Inventory', 'QtyOnHand' => 5), array('Name' => 'SCREW (pg-9-sum-2)', 'Type' => 'Inventory', 'QtyOnHand' => 5))), false);
	pg_assert_same('QuickBooks tracks the item SCREW (pg-9-sum-2) as stock, so a line sent as one cannot go on it.', $out['answers'][0]['error'] ?? '', 'both names held: refused with the reason');
	pg_assert_same(array(), $out['documents'], 'and nothing is sent');
}

function test_quickbooks_one_piece_item_account_change()
{
	$card = array('product_id' => 9, 'description' => 'Card', 'quantity' => 3, 'line_total' => 1500, 'discount_amount' => 100);
	$whole = array('discount_amount' => 0) + $card;
	$accounts = function ($out) { return array_column(array_column($out['items'], 'IncomeAccountRef'), 'value'); };
	$shop = array('items' => array());

	$out = quickbooks_one_piece_item_sent(array(array('receipt', 1, array($whole, $card), array(), '90')), $shop);
	pg_assert_same(array('79', '79'), $accounts($out), 'both on the income account');

	$out = quickbooks_one_piece_item_sent(array(
		array('receipt', 1, array($whole, $card), array(), '90'),
		array('receipt', 2, array($whole, $card), array(9), '90'),
	), $shop);
	pg_assert_same(array('90', '90'), $accounts($out), 'a gift card product: both moved to the Gift cards account');

	$out = quickbooks_one_piece_item_sent(array(
		array('receipt', 1, array($whole, $card), array(9), '90'),
		array('receipt', 2, array($card), array(9), '91'),
		array('receipt', 3, array($whole, $card), array(9), '91'),
	), $shop);
	pg_assert_same(array('91', '91'), $accounts($out), 'another account chosen: each moved, whichever is used first');
	pg_assert_same(2, count(preg_grep('#^GET item/#', $out['calls'])), 'each read once for its move');
}

function test_quickbooks_one_piece_item_gift_card_refund()
{
	$lines = array(array('product_id' => 7, 'quantity' => 1, 'line_total' => 100), array('product_id' => 9, 'quantity' => 3, 'line_total' => 1500, 'discount_amount' => 100));
	$refund = array('product_id' => 9, 'quantity' => 1, 'line_total' => 700);

	pg_assert_true(pg_accounting_sync_quickbooks_one_piece($refund + array('sale_line' => pg_accounting_sync_quickbooks_sale_line($lines, 9))), 'a refund goes back to the item the cards were sold on');
	pg_assert_false(pg_accounting_sync_quickbooks_one_piece(array('product_id' => 9) + $refund + array('sale_line' => pg_accounting_sync_quickbooks_sale_line($lines, 7))));
	pg_assert_same(null, pg_accounting_sync_quickbooks_sale_line($lines, 5));
	pg_assert_false(pg_accounting_sync_quickbooks_one_piece($refund + array('sale_line' => null)), 'no line of it: by its own quantity');
}
