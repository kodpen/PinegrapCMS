<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for money paid on the customer's behalf (includes/erp/on_behalf.php):
 * a marked line carries no tax whoever writes it, a caller that does not know
 * the mark leaves it as it is, and every document made from another keeps it.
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
require_once(PG_FUNCTIONS_DIR . '/includes/erp/on_behalf.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/invoice_manual.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/quote_templates.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/returns.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/invoice_recurring.php');

function erp_on_behalf_test_line($change = array())
{
	return $change + array('product_id' => 0, 'description' => 'Customs duty', 'quantity' => 1, 'unit_code' => 'C62', 'unit_price' => 10000,
		'offer_id' => 0, 'offer_discount_rate' => 0, 'discount_rate' => 0, 'tax_rate' => 20, 'tax2_rate' => 0, 'withholding_code' => '', 'withholding_rate' => 0);
}

function test_erp_on_behalf_marked_line_carries_no_tax()
{
	$built = erp_manual_lines_build(array(
		erp_on_behalf_test_line(array('description' => 'Clearance service')),
		erp_on_behalf_test_line(array('on_behalf' => 1, 'tax2_rate' => 5, 'withholding_code' => '615', 'withholding_rate' => 50)),
	));

	pg_assert_same('', $built['error']);
	pg_assert_same(array(0, 1), array_column($built['lines'], 'on_behalf'), 'every built line says whether it is marked');
	pg_assert_same(array(2000, 0), array_map('intval', array_column($built['lines'], 'tax_total')));
	pg_assert_same(array(0, 0), array_map('intval', array($built['lines'][1]['tax_rate'], $built['lines'][1]['withholding_rate'])));
	pg_assert_same('', (string) $built['lines'][1]['withholding_code']);
	pg_assert_same(22000, (int) $built['totals']['grand_total'], 'the duty is in the total');
	pg_assert_same(array('count' => 1, 'on_behalf' => 10000, 'own' => 10000), erp_on_behalf_sums($built['lines']));
}

function test_erp_on_behalf_sums_take_the_discount_off()
{
	pg_assert_same(array('count' => 1, 'on_behalf' => 900, 'own' => 0), erp_on_behalf_sums(array(array('line_total' => 1000, 'discount_amount' => 100, 'on_behalf' => '1'))));
	pg_assert_same(array('count' => 0, 'on_behalf' => 0, 'own' => 0), erp_on_behalf_sums(array()));
}

// Left out, the stored line decides, and a new line takes its product's.
function test_erp_on_behalf_unaware_caller_neither_clears_nor_sets()
{
	$stored = array(
		array('product_id' => 5, 'description' => 'Duty', 'unit_price' => 100, 'source_line' => '1', 'on_behalf' => 1),
		array('product_id' => 6, 'description' => 'Box', 'unit_price' => 100, 'source_line' => '10', 'on_behalf' => 0),
		array('product_id' => 0, 'description' => 'Stamp', 'unit_price' => 50, 'source_line' => '', 'on_behalf' => 1),
	);
	$marks = function ($lines, $products = array()) use ($stored) {
		return array_column(erp_on_behalf_fill($lines, $stored, $products), 'on_behalf');
	};

	// Both products changed since: no stored line follows.
	pg_assert_same(array(1, 0, 1), $marks(array(
		array('product_id' => 5, 'description' => 'Duty', 'unit_price' => 100),
		array('product_id' => 6, 'description' => 'Box', 'unit_price' => 100),
		array('product_id' => 0, 'description' => 'Stamp', 'unit_price' => 75),
	), array(6 => true)));

	pg_assert_same(array(0, 1), $marks(array(array('product_id' => 6), array('product_id' => 5))), 'in another order');
	pg_assert_same(array(0), $marks(array(array('product_id' => 6, 'source_line' => '10'))), 'key 10 is not key 1');
	pg_assert_same(array(1, 0), $marks(array(array('product_id' => 7), array('product_id' => 8)), array(7 => true)), 'a new line takes its product\'s');
	pg_assert_same(array(0, 1), $marks(array(array('product_id' => 5, 'on_behalf' => 0), array('product_id' => 6, 'on_behalf' => true))), 'what is said wins');
	pg_assert_same(array(0), $marks(array(array('product_id' => 0, 'description' => 'Paper', 'unit_price' => 75))), 'a typed line of other words is a new one');
}

function test_erp_on_behalf_order_line_that_was_taxed_stays_a_sale()
{
	$lines = erp_on_behalf_order_lines(array(
		array('product_id' => 5, 'tax_rate' => 0, 'tax_total' => 0, 'tax2_amount' => 0),
		array('product_id' => 5, 'tax_rate' => 20, 'tax_total' => 200, 'tax2_amount' => 0),
		array('product_id' => 0, 'tax_rate' => 20, 'tax_total' => 90),
		array('product_id' => 6, 'tax_rate' => 0, 'tax_total' => 0),
	), array(5 => true));

	pg_assert_same(array(1, 0, 0, 0), array_column($lines, 'on_behalf'));
	pg_assert_same(array(0, 200, 90, 0), array_column($lines, 'tax_total'), 'what the customer paid is not changed');
}

// A template keeps "not said" apart: its product decides at the quote.
function test_erp_on_behalf_quote_template_line()
{
	pg_assert_false(array_key_exists('on_behalf', erp_quote_template_line(erp_on_behalf_test_line())));

	$line = erp_quote_template_line(erp_on_behalf_test_line(array('on_behalf' => 1)));
	pg_assert_same(array(1, 0), array($line['on_behalf'], (int) $line['tax_rate']));

	$kept = erp_on_behalf_keep(array(array('product_id' => 5), array('product_id' => 6), array('product_id' => 5, 'on_behalf' => 0)),
		array(array('product_id' => 5, 'on_behalf' => 1), array('product_id' => 6)));
	pg_assert_same(array(array('product_id' => 5, 'on_behalf' => 1), array('product_id' => 6), array('product_id' => 5, 'on_behalf' => 0)), $kept);
}

function test_erp_on_behalf_documents_made_from_another_say_it_outright()
{
	pg_assert_same(array(1, 0), array_column(erp_on_behalf_as_stored(array(array('product_id' => 5, 'on_behalf' => '1'), array('product_id' => 5))), 'on_behalf'));
	pg_assert_same(null, erp_invoice_recurring_product_rates(array('product_id' => 5, 'on_behalf' => 1), 3, array(5 => array('tax_rate' => 20))), 'a repeat takes no new rate for it');
}

function test_erp_on_behalf_draft_digest_changes_only_for_a_marked_line()
{
	$plain = erp_on_behalf_test_line();

	pg_assert_same(erp_invoice_draft_digest(array(), array($plain)), erp_invoice_draft_digest(array(), array($plain + array('on_behalf' => 0))), 'a form opened before the update');
	pg_assert_true(erp_invoice_draft_digest(array(), array($plain)) !== erp_invoice_draft_digest(array(), array($plain + array('on_behalf' => 1))));
}

function test_erp_on_behalf_expense_takes_the_callers_word_then_its_own()
{
	pg_assert_same(1, erp_on_behalf_expense(array('on_behalf' => true), array('on_behalf' => 0)));
	pg_assert_same(0, erp_on_behalf_expense(array('on_behalf' => false), array('on_behalf' => 1)));
	pg_assert_same(1, erp_on_behalf_expense(array('category_id' => 0), array('on_behalf' => '1')), 'an update that does not name it');
	pg_assert_same(0, erp_on_behalf_expense(array('category_id' => 0), null));
}

// Every statement that writes an invoice line carries the mark.
function test_erp_on_behalf_every_line_insert_carries_it()
{
	$writers = 0;

	foreach (glob(PG_FUNCTIONS_DIR . '/includes/erp/*.php') as $file) {
		$parts = explode('INSERT INTO erp_invoice_items', (string) pg_test_read_source($file));

		foreach (array_slice($parts, 1) as $part) {
			$writers++;
			pg_assert_contains('erp_on_behalf_sql($line)', substr($part, 0, 4000), basename($file));
		}
	}

	pg_assert_same(3, $writers, 'the draft, the order\'s invoice and the return');
}
