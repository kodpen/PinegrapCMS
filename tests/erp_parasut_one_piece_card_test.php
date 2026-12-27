<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the card a product's line of one piece (a price finer than a
 * hundredth) goes on at Paraşüt: one of its own that tracks no stock, found
 * again on every later send, while the goods' own card keeps its link and its
 * count. The driver runs against a stand-in Paraşüt
 * (tests/helpers/parasut_one_piece_run.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Product 5, tracked, its own card 500 there with 10,000 in stock.
function erp_parasut_one_piece_run($steps, $more = array())
{
	$shop = $more + array(
		'products' => array(array('id' => 5, 'name' => 'SCREW-4', 'short_description' => 'Screw', 'price' => 9, 'inventory' => 1, 'inventory_quantity' => 1570, 'tax_rate' => 20, 'parasut_product_id' => '500')),
		'cards' => array('500' => array('name' => 'Screw', 'code' => 'SCREW-4', 'inventory_tracking' => true, 'stock_count' => 10000)),
		'steps' => $steps,
	);
	$text = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/parasut_one_piece_run.php') . ' ' . escapeshellarg(json_encode($shop)) . ' 2>&1');
	$out = json_decode($text, true);
	pg_assert_true(is_array($out), 'the run answers: ' . mb_substr($text, 0, 600));

	return is_array($out) ? $out : array_fill(0, count($steps), array('answer' => array('success' => false, 'error' => ''), 'asked' => array(), 'cards' => array(), 'records' => array(), 'linked' => array(), 'kept' => array(), 'witnesses' => array()));
}

// 8,430 pieces at 0.085, and an ordinary line of 3 at 8.50.
function erp_parasut_one_piece_fine($more = array())
{
	return $more + array('product_id' => 5, 'description' => 'Screw', 'quantity' => 8430, 'unit_code' => 'C62', 'unit_price' => 9, 'unit_price_fine' => 85000, 'tax_rate' => 20);
}

function erp_parasut_one_piece_plain($more = array())
{
	return $more + array('product_id' => 5, 'description' => 'Screw', 'quantity' => 3, 'unit_code' => 'C62', 'unit_price' => 850, 'tax_rate' => 20);
}

// The cards the last record's lines went on, in order.
function erp_parasut_one_piece_on($step)
{
	return $step['records'] ? array_column(end($step['records']), 'card') : array();
}

function erp_parasut_one_piece_opened($step)
{
	return count(array_keys($step['asked'], 'POST /products', true));
}

function test_erp_parasut_one_piece_card_of_its_own()
{
	list($sent) = erp_parasut_one_piece_run(array(array('send', 1, array(erp_parasut_one_piece_fine(), erp_parasut_one_piece_plain()))));

	pg_assert_same(array(true, ''), array($sent['answer']['success'], $sent['answer']['error']));
	pg_assert_same(array('1001', '500'), erp_parasut_one_piece_on($sent), 'the line of one piece on its own card, the other on the goods\' card');
	pg_assert_same(array('Screw', 'PG-5-SUM', false), array($sent['cards']['1001']['name'], $sent['cards']['1001']['code'], $sent['cards']['1001']['inventory_tracking']));
	pg_assert_same(array(false, false), array(isset($sent['cards']['1001']['list_price']), isset($sent['cards']['1001']['initial_stock_count'])), 'no price of a piece, no stock');
	pg_assert_same(9997, (int) $sent['cards']['500']['stock_count'], 'only the ordinary line\'s three went out');
	pg_assert_same('500', (string) $sent['linked'][5], 'the goods\' card keeps its link');

	$line = end($sent['records'])[0];
	pg_assert_same(array(1, 716.55, 'Screw (SCREW-4) (8,430 × 0.085)'), array((int) $line['quantity'], $line['unit_price'], $line['description']));
}

function test_erp_parasut_one_piece_card_is_found_again()
{
	$fine = array(erp_parasut_one_piece_fine());
	$steps = erp_parasut_one_piece_run(array(
		array('send', 1, array(erp_parasut_one_piece_fine(), erp_parasut_one_piece_fine(array('quantity' => 1000, 'tax_rate' => 10)))),
		array('send', 2, $fine),
		array('send', 1, $fine),
		array('card', '1001', array('name' => 'Other', 'code' => 'OTHER')),
		array('send', 3, $fine),
		array('card', '1001', array('archived' => true)),
		array('send', 4, $fine),
	));

	pg_assert_same(array('1001', '1001'), erp_parasut_one_piece_on($steps[0]), 'two such lines on one document');
	pg_assert_same(1, erp_parasut_one_piece_opened($steps[0]));

	foreach (array(1 => 'a second invoice', 2 => 'handed over again', 4 => 'renamed there', 6 => 'archived there') as $index => $label) {
		pg_assert_same(array(true, array('1001'), 0), array($steps[$index]['answer']['success'], erp_parasut_one_piece_on($steps[$index]), erp_parasut_one_piece_opened($steps[$index])), $label);
	}

	pg_assert_same(10000, (int) $steps[6]['cards']['500']['stock_count']);
}

// The link is lost, or never came back: the card is found by its code.
function test_erp_parasut_one_piece_card_after_no_answer()
{
	$fine = array(erp_parasut_one_piece_fine());
	$steps = erp_parasut_one_piece_run(array(
		array('fault', 'lost'),
		array('send', 1, $fine),
		array('fault', 'search'),
		array('send', 1, $fine),
		array('fault', ''),
		array('send', 1, $fine),
	), array('cards' => array(
		'400' => array('name' => 'Near', 'code' => 'PG-5-SUM-T624-20', 'inventory_tracking' => false, 'stock_count' => 0),
		'500' => array('name' => 'Screw', 'code' => 'SCREW-4', 'inventory_tracking' => true, 'stock_count' => 10000),
	)));

	pg_assert_same(array(false, array(), array()), array($steps[1]['answer']['success'], $steps[1]['records'], $steps[1]['kept']));
	pg_assert_same('Paraşüt did not open a product card for line "Screw": Operation timed out. The invoice was not written. Put right what Paraşüt names and send again.', $steps[1]['answer']['error']);
	pg_assert_same(array(false, 0), array($steps[3]['answer']['success'], erp_parasut_one_piece_opened($steps[3])), 'not known whether it is there: none is opened');
	pg_assert_same(array(true, array('1001'), 0), array($steps[5]['answer']['success'], erp_parasut_one_piece_on($steps[5]), erp_parasut_one_piece_opened($steps[5])));
}

function test_erp_parasut_one_piece_card_code_or_search_refused()
{
	$fine = array(erp_parasut_one_piece_fine());
	$steps = erp_parasut_one_piece_run(array(
		array('fault', 'code'),
		array('send', 1, $fine),
		array('send', 2, $fine),
	));
	pg_assert_same(array(true, false), array($steps[1]['answer']['success'], isset($steps[1]['cards']['1001']['code'])), 'a code never stops the invoice');
	pg_assert_same(array(array('1001'), 0), array(erp_parasut_one_piece_on($steps[2]), erp_parasut_one_piece_opened($steps[2])));

	$steps = erp_parasut_one_piece_run(array(array('fault', 'no filter'), array('send', 1, $fine)));
	pg_assert_same(array(true, array('1001')), array($steps[1]['answer']['success'], erp_parasut_one_piece_on($steps[1])));
}

// Deleted there: forgotten and opened anew, the goods' own link untouched;
// and the other way round.
function test_erp_parasut_one_piece_card_deleted_there()
{
	$both = array(erp_parasut_one_piece_fine(), erp_parasut_one_piece_plain());
	$steps = erp_parasut_one_piece_run(array(
		array('send', 1, $both),
		array('delete card', '1001'),
		array('send', 2, $both),
		array('delete card', '500'),
		array('send', 3, $both),
	));

	pg_assert_same(array(true, array('1003', '500'), '500'), array($steps[2]['answer']['success'], erp_parasut_one_piece_on($steps[2]), (string) $steps[2]['linked'][5]));
	pg_assert_contains('product card 1001', $steps[2]['answer']['message']);
	pg_assert_same(array(true, '1003'), array($steps[4]['answer']['success'], erp_parasut_one_piece_on($steps[4])[0]), 'the second card stays');
	pg_assert_same($steps[4]['linked'][5], erp_parasut_one_piece_on($steps[4])[1]);
	pg_assert_true((string) $steps[4]['linked'][5] !== '500', 'the goods get a new card');
}

// The invoice deleted at Paraşüt gives back what it took from the goods'
// card, which is the ordinary line's alone.
function test_erp_parasut_one_piece_card_invoice_taken_back()
{
	$steps = erp_parasut_one_piece_run(array(
		array('send', 1, array(erp_parasut_one_piece_fine(), erp_parasut_one_piece_plain())),
		array('delete invoice', '1002'),
	));

	pg_assert_same(array(9997, 10000), array((int) $steps[0]['cards']['500']['stock_count'], (int) $steps[1]['cards']['500']['stock_count']));
	pg_assert_same(0, (int) $steps[1]['cards']['1001']['stock_count']);
}

// The goods' own card opened by the same invoice: Pinegrap's count is 1,570
// after 8,433 went out, and so is Paraşüt's after the invoice took its three.
function test_erp_parasut_one_piece_card_opening_stock()
{
	$products = array(array('id' => 5, 'name' => 'SCREW-4', 'short_description' => 'Screw', 'price' => 9, 'inventory' => 1, 'inventory_quantity' => 1570, 'tax_rate' => 20));
	$steps = erp_parasut_one_piece_run(array(
		array('sql', 'INSERT INTO erp_stock_moves (invoice_id, product_id, quantity) VALUES (1, 5, 8430), (1, 5, 3)'),
		array('send', 1, array(erp_parasut_one_piece_fine(), erp_parasut_one_piece_plain())),
	), array('products' => $products, 'cards' => array()));
	$own = (string) $steps[1]['linked'][5];

	pg_assert_same(array('1001', $own), erp_parasut_one_piece_on($steps[1]));
	pg_assert_same(1570, (int) $steps[1]['cards'][$own]['stock_count']);

	// A line of one piece alone opens no card of the goods.
	list($sent) = erp_parasut_one_piece_run(array(array('send', 1, array(erp_parasut_one_piece_fine()))), array('products' => $products, 'cards' => array()));
	pg_assert_same(array('', 1), array((string) $sent['linked'][5], erp_parasut_one_piece_opened($sent)));
}

function test_erp_parasut_one_piece_card_other_lines()
{
	// A product deleted from the catalogue and a line without one go on the
	// default service, as before.
	list($sent) = erp_parasut_one_piece_run(array(array('send', 1, array(erp_parasut_one_piece_fine(array('product_id' => 77)), erp_parasut_one_piece_fine(array('product_id' => 0))))));
	pg_assert_same(array('99', '99'), erp_parasut_one_piece_on($sent));

	// A products row that cannot be read is refused before anything is written.
	$steps = erp_parasut_one_piece_run(array(array('fault', 'read'), array('send', 1, array(erp_parasut_one_piece_fine()))));
	pg_assert_same(array(false, array()), array($steps[1]['answer']['success'], $steps[1]['records']));
	pg_assert_contains('because of a database error', $steps[1]['answer']['error']);
}

// An invoice whose only card is the second one still names a record that
// tells a deleted invoice from another company.
function test_erp_parasut_one_piece_card_is_a_witness()
{
	$steps = erp_parasut_one_piece_run(array(
		array('sql', 'INSERT INTO erp_invoice_items VALUES (1, 5)'),
		array('sql', "UPDATE products SET parasut_product_id = ''"),
		array('send', 1, array(erp_parasut_one_piece_fine())),
	));

	pg_assert_same(array('/products/1001'), $steps[2]['witnesses']);
}
