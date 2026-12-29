<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the lines and totals of a typed document,
 * erp_manual_lines_build() (includes/erp/invoice_manual.php): the VAT and the
 * withholding taken once per group of lines with one VAT rate and one
 * withholding rate (erp_rate_vat()), the discounts before them, and the
 * totals the document is written with. Invoices, purchase invoices, quotes,
 * purchase orders, the external API and the incoming e-invoices all build
 * their lines here.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/withholding.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/products.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/invoice_manual.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/edoc/ubl.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/edoc/inbox.php');

// Lines as erp_manual_lines_build() takes them: [unit price, VAT %, withholding
// code], one of each.
function pg_test_erp_manual_lines($rows)
{
	$lines = array();

	foreach ($rows as $index => $row) {
		$lines[] = array(
			'description' => 'Line ' . ($index + 1),
			'quantity' => 1,
			'unit_price' => $row[0],
			'tax_rate' => $row[1],
			'withholding_code' => $row[2] ?? '',
		);
	}

	return $lines;
}

// Two lines of 1.02 at 20% carry 0.41 of VAT, taken on 2.04, not 0.20 + 0.20;
// the lines add up to it and the document's total is 2.45.
function test_erp_invoice_manual_takes_vat_on_the_rate_total()
{
	$built = erp_manual_lines_build(pg_test_erp_manual_lines(array(array(102, 20), array(102, 20))));

	pg_assert_same('', $built['error']);
	pg_assert_same(array(21, 20), array($built['lines'][0]['tax_total'], $built['lines'][1]['tax_total']));
	pg_assert_same(41, $built['totals']['tax_total']);
	pg_assert_same(245, $built['totals']['grand_total']);
}

// The invoices Paraşüt worked out in the demo company (2026-10-21), as
// [lines, VAT, withholding, total]: the same figures come out here.
function test_erp_invoice_manual_reproduces_the_provider_totals()
{
	$cases = array(
		array(array(array(105, 20, '601'), array(110, 20, '603')), 43, 24, 234),
		array(array(array(105, 20, '601'), array(110, 10, '601')), 32, 13, 234),
		array(array(array(107, 20, '601'), array(107, 20)), 42, 8, 248),
		array(array(array(103, 20, '601'), array(103, 20, '603')), 42, 23, 225),
		array(array(array(103, 20, '601'), array(103, 20, '601')), 41, 16, 231),
		array(array(array(1245, 10), array(1250, 1)), 138, 0, 2633),
	);

	foreach ($cases as $index => $case) {
		$built = erp_manual_lines_build(pg_test_erp_manual_lines($case[0]));

		pg_assert_same('', $built['error'], 'error, case ' . $index);
		pg_assert_same($case[1], $built['totals']['tax_total'], 'VAT, case ' . $index);
		pg_assert_same($case[2], $built['totals']['withholding_total'], 'withholding, case ' . $index);
		pg_assert_same($case[3], $built['totals']['grand_total'], 'total, case ' . $index);
	}
}

// The lines carry the document's figures: their VAT and withholding add up to
// the totals, and a line stays within a kurus of what it would carry alone.
function test_erp_invoice_manual_lines_add_up_to_the_totals()
{
	$built = erp_manual_lines_build(pg_test_erp_manual_lines(array(
		array(105, 20, '601'), array(110, 20, '603'), array(107, 20), array(107, 20), array(999, 10), array(1, 20, '601'),
	)));

	$vat = 0;
	$withholding = 0;

	foreach ($built['lines'] as $line) {
		$vat += $line['tax_total'];
		$withholding += $line['withholding_amount'];
		pg_assert_true(abs($line['tax_total'] - erp_apply_rate($line['line_total'] - $line['discount_amount'], $line['tax_rate'])) <= 1, 'line VAT of ' . $line['description']);
	}

	pg_assert_same($built['totals']['tax_total'], $vat);
	pg_assert_same($built['totals']['withholding_total'], $withholding);
	pg_assert_same($built['totals']['subtotal'] - $built['totals']['discount_total'] + $vat - $withholding, $built['totals']['grand_total']);
}

// The VAT is taken on what the discounts leave: 3 x 33.34 with a 10%
// campaign then 5% typed comes to 85.52 before VAT on each of two lines, and
// the group's VAT is 34.21 on 171.04, not 17.10 + 17.10.
function test_erp_invoice_manual_takes_vat_after_the_discounts()
{
	$line = array('description' => 'Pen', 'quantity' => 3, 'unit_price' => 3334, 'tax_rate' => 20,
		'offer_id' => 5, 'offer_discount_rate' => 10, 'discount_rate' => 5);
	$built = erp_manual_lines_build(array($line, $line));

	pg_assert_same(array(1000, 450), array($built['lines'][0]['offer_discount_amount'], $built['lines'][0]['discount_amount'] - $built['lines'][0]['offer_discount_amount']));
	pg_assert_same(8552, $built['lines'][0]['line_total'] - $built['lines'][0]['discount_amount']);
	pg_assert_same(3421, $built['totals']['tax_total']);
	pg_assert_same(array(1711, 1710), array($built['lines'][0]['tax_total'], $built['lines'][1]['tax_total']));
	pg_assert_same(17104 + 3421, $built['totals']['grand_total']);
}

// Rows with nothing typed in them are skipped and take no part in a group.
function test_erp_invoice_manual_skips_empty_rows()
{
	$lines = pg_test_erp_manual_lines(array(array(102, 20), array(102, 20)));
	array_splice($lines, 1, 0, array(array('description' => '', 'quantity' => '', 'unit_price' => 0, 'tax_rate' => 20)));

	$built = erp_manual_lines_build($lines);

	pg_assert_same(2, count($built['lines']));
	pg_assert_same(41, $built['totals']['tax_total']);
}

// A quantity with more places than the four it is stored with is priced as
// stored: 1.3333333333 x 1,500.00 is 1.3333 x 1,500.00 = 1,999.95, and the
// lines rebuilt from what was stored, as an issue rebuilds them, come to the
// same totals. A large quantity (250,000 x 1.00) is kept whole, also on a
// 32-bit build, where its units are above PHP_INT_MAX.
function test_erp_invoice_manual_prices_the_stored_quantity()
{
	$cases = array(
		array('1.3333333333', 150000, 199995, 239994),
		array(0.33333, 30000, 9999, 11999),
		array(250000, 100, 25000000, 30000000),
	);

	foreach ($cases as $index => $case) {
		$built = erp_manual_lines_build(array(
			array('description' => 'Work', 'quantity' => $case[0], 'unit_price' => $case[1], 'tax_rate' => 20),
		));

		pg_assert_same('', $built['error'], 'error, case ' . $index);
		pg_assert_same($case[2], $built['lines'][0]['line_total'], 'line total, case ' . $index);
		pg_assert_same($case[3], $built['totals']['grand_total'], 'total, case ' . $index);

		$stored = $built['lines'][0];
		$stored['quantity'] = number_format($stored['quantity'], 4, '.', '');
		$rebuilt = erp_manual_lines_build(array($stored));

		pg_assert_same($built['totals'], $rebuilt['totals'], 'rebuilt, case ' . $index);
	}
}

// A quantity that is nothing at four places is refused, not priced at zero.
function test_erp_invoice_manual_refuses_a_quantity_below_the_stored_places()
{
	$built = erp_manual_lines_build(array(
		array('description' => 'Dust', 'quantity' => 0.00004, 'unit_price' => 100, 'tax_rate' => 20),
	));

	pg_assert_same('lines[0][quantity]', $built['field']);
}

// An incoming line of 0.12345 t at 400,000.00 is 49,380.00. Stored at four
// places, 0.1235 x 400,000.00 would be 49,400.00, so the line folds into one
// unit of its amount with the supplier's figures in its text; one whose
// quantity fits four places keeps its quantity and price.
function test_erp_invoice_manual_inbox_line_checks_the_stored_quantity()
{
	$line = function ($no, $quantity, $price, $amount) {
		return array('no' => $no, 'name' => 'Steel', 'description' => '', 'seller_code' => '', 'buyer_code' => '',
			'quantity' => $quantity, 'unit_code' => 'TNE', 'price' => $price, 'line_extension' => $amount,
			'allowances' => array(), 'withholdings' => array(),
			'taxes' => array(array('code' => '0015', 'name' => 'KDV', 'rate' => 20, 'amount' => (int) round($amount / 5),
				'exemption_code' => '', 'exemption_reason' => '')));
	};

	$energy = $line('3', 250000, '1.00', 25000000);
	$energy['unit_code'] = 'KWH';

	$read = erp_edoc_inbox_lines(array('lines' => array(
		$line('1', 0.12345, '400000.00', 4938000),
		$line('2', 0.125, '400000.00', 5000000),
		$energy,
	)));

	pg_assert_same(array('1'), $read['folded']);
	pg_assert_same(array(1.0, 'C62', 4938000), array($read['lines'][0]['quantity'], $read['lines'][0]['unit_code'], $read['lines'][0]['unit_price']));
	pg_assert_contains('0.12345', $read['lines'][0]['description']);
	pg_assert_same(array(0.125, 'TNE', 40000000), array($read['lines'][1]['quantity'], $read['lines'][1]['unit_code'], $read['lines'][1]['unit_price']));
	pg_assert_same(array(250000.0, 'KWH', 100), array($read['lines'][2]['quantity'], $read['lines'][2]['unit_code'], $read['lines'][2]['unit_price']));

	$built = erp_manual_lines_build($read['lines']);
	pg_assert_same(array(4938000, 5000000, 25000000), array($built['lines'][0]['line_total'], $built['lines'][1]['line_total'], $built['lines'][2]['line_total']));
}

function test_erp_invoice_due_before_issue()
{
	pg_assert_true(erp_invoice_due_before_issue('2026-11-01', '2026-10-20'), 'a due date before the invoice date');
	pg_assert_false(erp_invoice_due_before_issue('2026-11-01', '2026-11-01'), 'the same day');
	pg_assert_false(erp_invoice_due_before_issue('2026-11-01', '2026-12-01'), 'a later day');
	pg_assert_false(erp_invoice_due_before_issue('2026-11-01', '0000-00-00'), 'no due date');
	pg_assert_false(erp_invoice_due_before_issue('2026-11-01', ''), 'an empty one');
}

function test_erp_invoice_due_date_follows_a_new_date()
{
	// Stored 1/11 due 1/11 (worked out from the term), redated to 15/11.
	pg_assert_same('2026-11-15', erp_invoice_due_date_redated('2026-11-15', '2026-11-01', '2026-11-01', '2026-11-01', '2026-11-01', '2026-11-15'), 'a worked-out due date moves with the date');
	pg_assert_same('2026-11-20', erp_invoice_due_date_redated('2026-11-15', '2026-11-20', '2026-11-01', '2026-11-01', '2026-11-01', '2026-11-15'), 'a due date typed now stays');
	pg_assert_same('2026-11-05', erp_invoice_due_date_redated('2026-11-15', '2026-11-05', '2026-11-01', '2026-11-05', '2026-11-01', '2026-11-15'), 'a due date typed before stays');
	pg_assert_same('2026-11-01', erp_invoice_due_date_redated('2026-11-01', '2026-11-01', '2026-11-01', '2026-11-01', '2026-11-01', '2026-11-01'), 'the same date changes nothing');
}

function test_erp_invoice_due_date_is_checked_on_save_and_issue()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/erp/invoice_manual.php');
	foreach (array('function erp_invoice_draft_save(', 'function erp_invoice_issue(') as $name) {
		$from = strpos($source, $name);
		$body = substr($source, $from, strpos($source, "\nfunction ", $from + 10) - $from);
		pg_assert_contains('erp_invoice_due_before_issue(', $body, $name . ' refuses a due date before the invoice date');
	}

	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_erp_invoice_draft.php');
	pg_assert_contains('erp_invoice_due_date_redated(', $screen, 'the draft screen moves a worked-out due date');
}

// A quantity or rate the form refused (read as -1) stops the line on its
// own box instead of saving 3 for -3 or 2% for 2O.
function test_erp_invoice_manual_refuses_negative_quantity_and_rates()
{
	$line = array('description' => 'pg-test', 'quantity' => -1.0, 'unit_price' => 10000, 'tax_rate' => 20);
	$built = erp_manual_lines_build(array($line));
	pg_assert_same('lines[0][quantity]', $built['field']);

	$line['quantity'] = 3;
	$line['discount_rate'] = -1.0;
	pg_assert_same('lines[0][discount_rate]', erp_manual_lines_build(array($line))['field']);

	unset($line['discount_rate']);
	$line['tax_rate'] = -1.0;
	pg_assert_same('lines[0][tax_rate]', erp_manual_lines_build(array($line))['field']);
}

// Quantity times price past the cap is refused on the line; nothing is
// multiplied into a wrapped total.
function test_erp_invoice_manual_refuses_an_overflowing_line()
{
	$line = array('description' => 'pg-test', 'quantity' => 99999999999, 'unit_price' => 99999999999999900, 'tax_rate' => 20, 'discount_rate' => 10);
	$built = erp_manual_lines_build(array($line));

	pg_assert_same('lines[0][unit_price]', $built['field']);
	pg_assert_same(array(), $built['lines']);

	$line['unit_price'] = 1e30;
	pg_assert_same('lines[0][unit_price]', erp_manual_lines_build(array($line))['field']);
}

// A line written while the store named a second tax is not built without it
// once the name is gone: a quote of 1,120.00 became an invoice of 1,050.00.
function test_erp_invoice_manual_refuses_a_second_tax_the_store_no_longer_names()
{
	pg_assert_same(false, erp_tax2_enabled(), 'no second tax is named here');

	$line = array('description' => 'Work', 'quantity' => 1, 'unit_price' => 100000, 'tax_rate' => 5, 'tax2_rate' => '7.000');
	$built = erp_manual_lines_build(array($line));

	pg_assert_same(array(array(), 'lines[0][tax2_rate]'), array($built['lines'], $built['field']));
	pg_assert_same(105000, erp_manual_lines_build(array(array('tax2_rate' => '0.000') + $line))['totals']['grand_total']);
	// A line paid on the customer's behalf carries no tax at all.
	pg_assert_same(100000, erp_manual_lines_build(array(array('on_behalf' => 1) + $line))['totals']['grand_total']);
}
