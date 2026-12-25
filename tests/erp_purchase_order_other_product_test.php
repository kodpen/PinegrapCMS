<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for another product on a purchase invoice line made from a purchase
 * order: the answer kept behind the order line's key (erp_source_line_read(),
 * erp_source_line_write()), which lines count for the order
 * (erp_source_line_counts(), erp_purchase_order_quantities_of()), what came
 * instead (erp_purchase_order_progress()), the ties an issue empties
 * (erp_purchase_order_loose_lines()), the question on the draft's form and the
 * field of the external API.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/source_line.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/invoice_manual.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/purchase_orders.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/invoice_form.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/api_resources.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/api_documents.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/api_purchase_orders.php');

// An order for 10 of product 1, and 5 typed without a product.
function erp_other_product_lines()
{
	return array(
		array('source_line' => 'aaaa1111', 'line_no' => 1, 'product_id' => 1, 'description' => 'Part 1', 'quantity' => 10),
		array('source_line' => 'bbbb2222', 'line_no' => 2, 'product_id' => 0, 'description' => 'Typed', 'quantity' => 5),
	);
}

function erp_other_product_row($source_line, $product_id, $quantity, $is_draft = 0)
{
	return array('source_line' => $source_line, 'product_id' => $product_id, 'description' => 'Part ' . $product_id,
		'unit_code' => 'C62', 'quantity' => $quantity, 'is_draft' => $is_draft);
}

function erp_other_product_progress($rows)
{
	$quantities = erp_purchase_order_quantities_of(erp_other_product_lines(), $rows);

	return erp_purchase_order_progress(erp_other_product_lines(), $quantities['received'], $quantities['drafted'], $quantities['instead']);
}

// The answer is one letter behind the key, and survives the key's cleaning.
function test_erp_other_product_answer_is_kept_behind_the_key()
{
	foreach (array('replacement', 'wrong', '') as $answer) {
		$stored = erp_source_line_key(erp_source_line_write('aaaa1111', $answer));

		pg_assert_same(array('key' => 'aaaa1111', 'answer' => $answer), erp_source_line_read($stored));
	}

	pg_assert_same('', erp_source_line_write('', 'replacement'));
	pg_assert_same('aaaa1111r', erp_source_line_write('aaaa1111w', 'replacement'));
}

// A task whose hours are billed is no order's key with an answer.
function test_erp_other_product_task_is_left_alone()
{
	pg_assert_same(array('key' => 'task12', 'answer' => ''), erp_source_line_read('task12'));
	pg_assert_same(12, erp_source_line_task('task12'));
	pg_assert_same(0, erp_source_line_task('aaaa1111r'));
}

function test_erp_other_product_what_counts()
{
	// The ordered product, or no product on either side.
	pg_assert_true(erp_source_line_counts(1, 1, '', false));
	pg_assert_true(erp_source_line_counts(1, 0, '', false));
	pg_assert_true(erp_source_line_counts(0, 41, '', false));
	// Another product: only a replacement, or an invoice older than the question.
	pg_assert_true(erp_source_line_counts(1, 41, 'replacement', false));
	pg_assert_false(erp_source_line_counts(1, 41, 'wrong', true));
	pg_assert_false(erp_source_line_counts(1, 41, '', false));
	pg_assert_true(erp_source_line_counts(1, 41, '', true));
}

// A replacement fills the order's line, which names what came.
function test_erp_other_product_replacement_counts_and_is_named()
{
	$progress = erp_other_product_progress(array(
		erp_other_product_row('aaaa1111', 1, 4),
		erp_other_product_row('aaaa1111r', 41, 6),
	));

	pg_assert_same(10.0, $progress[0]['received']);
	pg_assert_same(0.0, $progress[0]['open']);
	pg_assert_same(1, count($progress[0]['instead']));
	pg_assert_same(41, $progress[0]['instead'][0]['product_id']);
	pg_assert_same(6.0, $progress[0]['instead'][0]['quantity']);
}

// A line nobody was asked about, on a draft, leaves the order waiting: the
// next draft asks for the goods again.
function test_erp_other_product_unasked_draft_is_not_on_its_way()
{
	foreach (array('aaaa1111', 'aaaa1111w') as $source_line) {
		$progress = erp_other_product_progress(array(erp_other_product_row($source_line, 41, 10, 1)));

		pg_assert_same(0.0, $progress[0]['drafted']);
		pg_assert_same(10.0, $progress[0]['remaining']);
		pg_assert_same(array(), $progress[0]['instead']);
	}

	$replacement = erp_other_product_progress(array(erp_other_product_row('aaaa1111r', 41, 10, 1)));
	pg_assert_same(10.0, $replacement[0]['drafted']);
	pg_assert_same(array(), $replacement[0]['instead']);
}

// An invoice issued before the question existed goes on counting, and is named.
function test_erp_other_product_older_invoice_keeps_the_order_closed()
{
	$progress = erp_other_product_progress(array(
		erp_other_product_row('AAAA1111', 41, 10),
		erp_other_product_row('bbbb2222', 7, 5),
	));

	pg_assert_same('received', erp_purchase_order_receipt_state($progress));
	pg_assert_same(41, $progress[0]['instead'][0]['product_id']);
	// The order asked for no product here, so nothing came "instead".
	pg_assert_same(array(), $progress[1]['instead']);
}

// The issue empties the tie of a wrong delivery and of an unasked line only.
function test_erp_other_product_issue_lets_go_of_loose_lines()
{
	$rows = array(
		array('id' => 1, 'source_line' => 'aaaa1111', 'product_id' => 1),
		array('id' => 2, 'source_line' => 'aaaa1111', 'product_id' => 41),
		array('id' => 3, 'source_line' => 'aaaa1111w', 'product_id' => 41),
		array('id' => 4, 'source_line' => 'aaaa1111r', 'product_id' => 41),
		array('id' => 5, 'source_line' => 'bbbb2222', 'product_id' => 41),
		array('id' => 6, 'source_line' => '', 'product_id' => 41),
	);

	pg_assert_same(array(2, 3), erp_purchase_order_loose_lines(erp_other_product_lines(), $rows));
}

// Stock Planning reads the open units off the same progress.
function test_erp_other_product_stock_plan_waits_for_the_ordered_product()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/erp/stock_plan.php');

	$wrong = erp_stock_plan_open_quantities(array(erp_other_product_progress(array(erp_other_product_row('aaaa1111', 41, 10, 1)))));
	$replaced = erp_stock_plan_open_quantities(array(erp_other_product_progress(array(erp_other_product_row('aaaa1111r', 41, 10)))));

	pg_assert_same(10.0, (float) ($wrong[1] ?? 0));
	pg_assert_same(0.0, (float) ($replaced[1] ?? 0));
}

// What the form does with a posted line.
function test_erp_other_product_form_line_answer()
{
	$ordered = array('aaaa1111' => array('product_id' => 1, 'label' => 'Part 1'));
	$line = function ($product_id, $answer) {
		return array('source_line' => 'aaaa1111', 'product_id' => $product_id, 'replacement' => $answer);
	};

	pg_assert_same(array('asked' => true, 'source_line' => 'aaaa1111r'), erp_invoice_form_line_tie($line(41, 'replacement'), $ordered));
	pg_assert_same(array('asked' => true, 'source_line' => 'aaaa1111w'), erp_invoice_form_line_tie($line(41, 'wrong'), $ordered));
	pg_assert_same(array('asked' => true, 'source_line' => 'aaaa1111'), erp_invoice_form_line_tie($line(41, 'x'), $ordered));
	// The ordered product again, or none: an answer left behind is dropped.
	pg_assert_same(array('asked' => false, 'source_line' => 'aaaa1111'), erp_invoice_form_line_tie($line(1, 'wrong'), $ordered));
	pg_assert_same(array('asked' => false, 'source_line' => 'aaaa1111'), erp_invoice_form_line_tie($line(0, 'wrong'), $ordered));
	// A draft from no order.
	pg_assert_same(array('asked' => false, 'source_line' => ''), erp_invoice_form_line_tie(array('product_id' => 41), array()));
}

// A stored line comes back with its key plain and its answer beside it.
function test_erp_other_product_form_line_shows_the_stored_answer()
{
	$line = erp_invoice_form_line(array('product_id' => 41, 'source_line' => 'aaaa1111w'), true);

	pg_assert_same('aaaa1111', $line['source_line']);
	pg_assert_same('wrong', $line['replacement']);
	pg_assert_same('task12', erp_invoice_form_line(array('source_line' => 'task12'), true)['source_line']);
}

function test_erp_other_product_api_line_present()
{
	$row = array_fill_keys(array('id', 'line_no', 'product_id', 'description', 'quantity', 'unit_code', 'unit_price', 'discount_rate',
		'discount_amount', 'tax_rate', 'tax_total', 'vat_exemption_code', 'withholding_rate', 'withholding_code', 'line_total', 'returned_qty'), 0);

	$replacement = erp_api_invoice_line_present(array('source_line' => 'aaaa1111r') + $row);
	pg_assert_same('aaaa1111', $replacement['purchase_order_line']);
	pg_assert_same(true, $replacement['purchase_order_replacement']);

	$plain = erp_api_invoice_line_present(array('source_line' => 'aaaa1111') + $row);
	pg_assert_same('aaaa1111', $plain['purchase_order_line']);
	pg_assert_same(false, $plain['purchase_order_replacement']);

	$wrong = erp_api_invoice_line_present(array('source_line' => 'aaaa1111w') + $row);
	pg_assert_same('', $wrong['purchase_order_line']);
	pg_assert_same(false, $wrong['purchase_order_replacement']);
}

// The API's field, over the order's lines: true marks a replacement, anything
// else leaves the line unasked, and the ordered product needs no mark.
function test_erp_other_product_api_line_tie()
{
	$ordered = erp_purchase_order_ordered_ids(erp_other_product_lines());

	pg_assert_same(array('aaaa1111' => 1), $ordered);
	pg_assert_same('aaaa1111r', erp_api_draft_line_tie('aaaa1111', 41, true, $ordered));
	pg_assert_same('aaaa1111', erp_api_draft_line_tie('aaaa1111', 41, false, $ordered));
	pg_assert_same('aaaa1111', erp_api_draft_line_tie('aaaa1111r', 41, false, $ordered));
	pg_assert_same('aaaa1111', erp_api_draft_line_tie('aaaa1111', 1, true, $ordered));
}
