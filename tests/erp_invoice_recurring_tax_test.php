<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the tax rate of a repeating invoice's lines
 * (includes/erp/invoice_recurring.php): which lines follow their product's
 * rate, the rate a new invoice's line takes, the list's warning and total.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/money.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/products.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/expense_recurring.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/invoice_recurring.php');

function erp_recurring_tax_line($more = array())
{
	return $more + array('product_id' => 4, 'description' => 'Hosting', 'quantity' => 1.0, 'unit_price' => 10000, 'discount_rate' => 10.0,
		'offer_id' => 2, 'offer_discount_rate' => 5.0, 'tax_rate' => 18.0, 'tax2_rate' => 0.0, 'withholding_code' => '601', 'withholding_rate' => 40.0);
}

// A line at its product's rate is marked as following it, nothing else on it
// changes.
function test_erp_invoice_recurring_mark_line_at_the_products_rate()
{
	$line = erp_recurring_tax_line();

	pg_assert_same($line + array('tax_rate_follows' => true), erp_invoice_recurring_mark_line($line, array('tax_rate' => 18.0)), 'marked');
	pg_assert_same($line + array('tax_rate_follows' => true), erp_invoice_recurring_mark_line($line, array('tax_rate' => '18.000')), 'the rate as the database writes it');

	$zero = erp_recurring_tax_line(array('tax_rate' => 0.0));
	pg_assert_same($zero + array('tax_rate_follows' => true), erp_invoice_recurring_mark_line($zero, array('tax_rate' => 0.0)), 'a product sold at 0%');
}

function test_erp_invoice_recurring_mark_line_leaves_the_others()
{
	$line = erp_recurring_tax_line();
	pg_assert_same($line, erp_invoice_recurring_mark_line($line, array('tax_rate' => 20.0)), 'a rate typed by hand');
	pg_assert_same($line, erp_invoice_recurring_mark_line($line, null), 'a product that is gone');
	pg_assert_same($line, erp_invoice_recurring_mark_line($line, array('tax_rate' => null)), 'a rate that cannot be read');

	$typed = erp_recurring_tax_line(array('product_id' => 0));
	pg_assert_same($typed, erp_invoice_recurring_mark_line($typed, array('tax_rate' => 18.0)), 'a line without a product');
}

// Each tax has a mark of its own, and a product without a second rate marks
// none.
function test_erp_invoice_recurring_mark_line_second_tax()
{
	$line = erp_recurring_tax_line(array('tax2_rate' => 7.0));

	pg_assert_same($line + array('tax2_rate_follows' => true), erp_invoice_recurring_mark_line($line, array('tax_rate' => 20.0, 'tax2_rate' => 7.0)), 'the second only');
	pg_assert_same($line + array('tax_rate_follows' => true), erp_invoice_recurring_mark_line($line, array('tax_rate' => 18.0)), 'the first only');

	$today = erp_invoice_recurring_line_today($line + array('tax2_rate_follows' => true), array('tax_rate' => 20.0, 'tax2_rate' => 8.0));
	pg_assert_same(array(18.0, 8.0), array($today['line']['tax_rate'], $today['line']['tax2_rate']), 'only the marked one moves');
}

// A following line takes the day's rate; price, discount, campaign and
// withholding stay, and the mark is not handed on to the invoice.
function test_erp_invoice_recurring_line_today()
{
	$line = erp_recurring_tax_line();
	$marked = $line + array('tax_rate_follows' => true);

	pg_assert_same(array('line' => array('tax_rate' => 20.0) + $line, 'unread' => false),
		array('line' => array('tax_rate' => 20.0) + erp_invoice_recurring_line_today($marked, array('tax_rate' => 20.0))['line'], 'unread' => false), 'the rest is untouched');
	pg_assert_same(20.0, erp_invoice_recurring_line_today($marked, array('tax_rate' => '20.000'))['line']['tax_rate'], 'the day\'s rate');
	pg_assert_same(array('line' => $line, 'unread' => false), erp_invoice_recurring_line_today($line, array('tax_rate' => 20.0)), 'an unmarked line is copied');
	pg_assert_same(array('line' => $line, 'unread' => true), erp_invoice_recurring_line_today($marked, null), 'a product that is gone: the stored rate, and said so');
	pg_assert_same(array('line' => $line, 'unread' => false), erp_invoice_recurring_line_today($line, null), 'an unmarked line asks for no product');
}

// The list warns about a product line that does not follow and is off the
// product's rate today.
function test_erp_invoice_recurring_rate_differs()
{
	$line = erp_recurring_tax_line();
	pg_assert_true(erp_invoice_recurring_rate_differs($line, array('tax_rate' => 20.0)), 'an old rate');
	pg_assert_false(erp_invoice_recurring_rate_differs($line, array('tax_rate' => 18.0)), 'the same rate');
	pg_assert_false(erp_invoice_recurring_rate_differs($line + array('tax_rate_follows' => true), array('tax_rate' => 20.0)), 'a following line');
	pg_assert_false(erp_invoice_recurring_rate_differs($line, null), 'a product that is gone');
	pg_assert_false(erp_invoice_recurring_rate_differs(erp_recurring_tax_line(array('product_id' => 0)), array('tax_rate' => 20.0)), 'no product');
}

// The product's rate is one function for the invoice form and the repeats:
// its own, a zero of its own included.
function test_erp_product_line_rate_is_the_products_own()
{
	pg_assert_same(array('rate' => 8.0, 'source' => 'product'), erp_product_line_rate(array('tax_rate' => '8.000')), 'its own');
	pg_assert_same(array('rate' => 0.0, 'source' => 'product'), erp_product_line_rate(array('tax_rate' => '0.000')), 'exempt');
}

// A product marked as paid on the customer's behalf loses its own rate. The
// zone's rate is not its rate, so a line agreed before keeps what it has.
function test_erp_invoice_recurring_product_marked_on_behalf_later()
{
	$line = erp_recurring_tax_line(array('tax_rate' => 10.0));
	$own = array(4 => array('id' => 4, 'tax_rate' => '10.000', 'on_behalf' => '0'));
	$marked = array(4 => array('id' => 4, 'tax_rate' => null, 'on_behalf' => '1'));

	pg_assert_same(array('tax_rate' => 10.0), erp_invoice_recurring_product_rates($line, 0, $own), 'before the mark: its own rate');
	pg_assert_same(null, erp_invoice_recurring_product_rates($line, 0, $marked), 'after it: none');

	$today = erp_invoice_recurring_line_today($line + array('tax_rate_follows' => true), erp_invoice_recurring_product_rates($line, 0, $marked));
	pg_assert_same(10.0, $today['line']['tax_rate'], 'the agreed rate stays');
	pg_assert_false(erp_invoice_recurring_rate_differs($line, erp_invoice_recurring_product_rates($line, 0, $marked)), 'no warning about another rate');
}
