<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the invoice of a seller in India (includes/erp/india_papers.php):
 * the place of supply by the order's own addresses, the HS code under a line,
 * the title that follows why the goods were sold without tax,
 * and the same page to the last byte for a seller anywhere else.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_ERP_ENTRY')) {
	define('PG_ERP_ENTRY', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/document.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/india_papers.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_tax_reason.php');
require_once(__DIR__ . '/helpers/source_reader.php');

/** The built-in template with an invoice of one line. */
function erp_india_papers_test_html($template, array $invoice, array $line)
{
	return erp_template_render($template, array(
		'invoice' => $invoice + array('title' => 'INVOICE', 'full_number' => 'PGF1', 'po_number' => 'PO-7', 'currency' => 'INR'),
		'lines' => array($line + array('no' => 1, 'description' => 'Tea', 'product_code' => 'TEA-1', 'quantity' => '2', 'total' => '100.00')),
		'totals' => array('subtotal' => '100.00', 'grand_total' => '100.00'),
		'label' => array('place_of_supply' => 'Place of Supply', 'hs_code' => 'HS Code', 'currency' => 'Currency'),
	));
}

// A line sent to a recipient is supplied where it goes, one without at the
// billing address, each place once in the order of the lines.
function test_erp_india_supply_places_follow_the_addresses()
{
	$order = array('type' => 'online', 'billing_country' => 'IN', 'billing_state' => 'Delhi');
	$to = function ($id, $country, $state) {
		return array('ship_to_id' => $id, 'country' => $country, 'state' => $state);
	};

	pg_assert_same(array(array('country' => 'IN', 'state' => 'Kerala')),
		erp_india_supply_places($order, array($to(4, 'IN', 'Kerala'), $to(4, 'IN', 'Kerala')), 'Goa'));
	pg_assert_same(array(array('country' => 'IN', 'state' => 'Delhi')),
		erp_india_supply_places($order, array($to(0, null, null)), 'Goa'), 'nothing is sent');
	pg_assert_same(array(array('country' => 'IN', 'state' => 'Kerala'), array('country' => 'IN', 'state' => 'Punjab')),
		erp_india_supply_places($order, array($to(4, 'IN', 'Kerala'), $to(5, 'IN', 'Punjab')), 'Goa'), 'two recipients');
	pg_assert_same(array(array('country' => 'IN', 'state' => 'Goa')),
		erp_india_supply_places(array('type' => 'local') + $order, array($to(0, null, null)), 'Goa'), 'a counter sale is taxed at the shop');
	pg_assert_same(array(), erp_india_supply_places($order, array(), 'Goa'));
}

// The state is printed; a place that names none is not guessed.
function test_erp_india_supply_text()
{
	pg_assert_same('Kerala, Punjab', erp_india_supply_text(array(
		array('country' => 'IN', 'state' => 'Kerala'), array('country' => 'in', 'state' => ' Punjab '))));
	pg_assert_same('Goa', erp_india_supply_text(array(array('country' => '', 'state' => 'Goa'), array('country' => 'IN', 'state' => 'Goa'))));
	pg_assert_same('', erp_india_supply_text(array(array('country' => 'IN', 'state' => ''))), 'an address without a state');
	pg_assert_same('', erp_india_supply_text(array()));
}

// Both stand on the paper when they are set.
function test_erp_india_papers_print_the_code_and_the_place()
{
	$html = erp_india_papers_test_html(erp_invoice_default_template(), array('place_of_supply' => 'Kerala & Goa'), array('hs_code' => '0902.10'));

	pg_assert_contains('<td class="k">Place of Supply</td>', $html);
	pg_assert_contains('Kerala &amp; Goa</td>', $html, 'escaped');
	pg_assert_contains('<div class="muted">HS Code: <span dir="ltr">0902.10</span></div>', $html);
	pg_assert_true(strpos($html, 'TEA-1') < strpos($html, '0902.10'), 'under the product\'s code');
}

// Empty, as they are for a seller outside India, they leave the page as the
// template without them draws it, byte for byte.
function test_erp_india_papers_leave_every_other_paper_as_it_was()
{
	$template = erp_invoice_default_template();
	$before = preg_replace(array(
		'/\{\{#invoice\.place_of_supply\}\}.*?\{\{\/invoice\.place_of_supply\}\}/s',
		'/\{\{#hs_code\}\}.*?\{\{\/hs_code\}\}/s',
	), '', $template, -1, $taken);

	pg_assert_same(2, $taken, 'the template has the two blocks');
	pg_assert_same(erp_india_papers_test_html($before, array(), array()),
		erp_india_papers_test_html($template, array('place_of_supply' => ''), array('hs_code' => '')));
	pg_assert_same(false, strpos(erp_india_papers_test_html($template, array('place_of_supply' => ''), array('hs_code' => '')), 'HS Code'));
}

// Every writer of a document's lines keeps the code, and a returned line
// takes the sold line's.
function test_erp_india_papers_code_is_kept_by_every_writer()
{
	foreach (array('order_bridge.php' => 1, 'returns.php' => 1, 'invoice_manual.php' => 2) as $file => $writers) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/erp/' . $file);

		pg_assert_same($writers, substr_count($source, 'erp_india_line_hs_code_sql('), $file);
		pg_assert_contains("require_once(PG_FUNCTIONS_DIR . '/includes/erp/india_papers.php');", $source, $file);
	}

	pg_assert_contains("'gtip' => (string) (\$parent['gtip'] ?? '')", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/erp/returns.php'));
}

function erp_india_papers_test_line($reason, array $with = array())
{
	return $with + array('tax_reason' => $reason, 'tax_rate' => ($reason === '') ? '18.000' : '0.000', 'price' => '1000', 'ship_to_id' => '4', 'ship_country' => 'IN', 'pickup' => null);
}

function erp_india_papers_test_title(array $lines, $tax = 0, $buyer = '', array $order = array())
{
	return erp_india_title_of_goods($order + array('type' => 'online', 'tax_exempt' => '0', 'billing_country' => 'IN'), $lines, $tax, $buyer);
}

function test_erp_india_papers_title_of_a_seller_in_india()
{
	$exempt = erp_india_papers_test_line('goods_exempt');
	$nil = erp_india_papers_test_line('goods_zero');
	$taxed = erp_india_papers_test_line('');
	$gstin = '27AAPFU0939F1ZV';

	pg_assert_same('bill', erp_india_papers_test_title(array($exempt, $nil)));
	pg_assert_same('bill', erp_india_papers_test_title(array($exempt), 0, $gstin), 'whoever buys');
	pg_assert_same('invoice_and_bill', erp_india_papers_test_title(array($exempt, $taxed), 180));
	pg_assert_same('invoice_and_bill', erp_india_papers_test_title(array($nil, $taxed), 180, 'AAPFU0939F'), 'a PAN is no GSTIN');
	pg_assert_same('', erp_india_papers_test_title(array($exempt, $taxed), 180, $gstin), 'a registered buyer');
	pg_assert_same('', erp_india_papers_test_title(array($exempt, $taxed), 180, '27 AAPFU 0939 F1ZV'), 'typed with spaces');
	pg_assert_same('invoice_and_bill', erp_india_papers_test_title(array($exempt), 90), 'the shipping was taxed');
	pg_assert_same('', erp_india_papers_test_title(array($taxed), 180));
	pg_assert_same('', erp_india_papers_test_title(array()));
}

function test_erp_india_papers_title_keeps_the_invoice()
{
	$exempt = erp_india_papers_test_line('goods_exempt');
	$abroad = array('ship_country' => 'AE');

	pg_assert_same('', erp_india_papers_test_title(array(erp_india_papers_test_line('no_zone', $abroad))), 'an export');
	pg_assert_same('', erp_india_papers_test_title(array(erp_india_papers_test_line('goods_exempt', $abroad))), 'an export of exempt goods');
	pg_assert_same('', erp_india_papers_test_title(array($exempt, erp_india_papers_test_line('goods_exempt', $abroad))), 'one recipient abroad');
	pg_assert_same('', erp_india_papers_test_title(array(array('ship_to_id' => '0') + $exempt), 0, '', array('billing_country' => 'AE')), 'nothing is sent, the buyer is abroad');
	pg_assert_same('', erp_india_papers_test_title(array($exempt), 0, '', array('tax_exempt' => '1')), 'sold as Tax-Exempt');

	foreach (array('no_zone', 'zone_zero', 'buyer_exempt', 'reverse_charge') as $reason) {
		pg_assert_same('', erp_india_papers_test_title(array($exempt, erp_india_papers_test_line($reason))), $reason);
	}

	pg_assert_same('', erp_india_papers_test_title(array(erp_india_papers_test_line('', array('tax_rate' => '0.000')))), 'an older order');
	pg_assert_same('', erp_india_papers_test_title(array($exempt, erp_india_papers_test_line('', array('tax_rate' => null)))), 'one line is not told');

	pg_assert_same('bill', erp_india_papers_test_title(array(erp_india_papers_test_line('goods_exempt', $abroad + array('pickup' => '2')))), 'collected at the shop');
	pg_assert_same('bill', erp_india_papers_test_title(array(array('ship_to_id' => '0') + $exempt), 0, '', array('type' => 'local', 'billing_country' => 'AE')), 'a counter sale');
}

// The seller's country is asked before anything is read, so a paper of any
// other country is made as it was.
function test_erp_india_papers_leaves_the_other_countries()
{
	$body = pg_test_function_source('erp_india_invoice_titles');
	pg_assert_true(strpos($body, '!erp_seller_in_india()') < strpos($body, 'db_items('));

	$document = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/erp/document.php');
	pg_assert_contains('$goods_title = $in_india ? (erp_india_invoice_titles(array($invoice_id))', $document);

	foreach (array('includes/erp/mail.php' => 'erp_mail_india_title', 'includes/fn/widgets_account.php' => '_render_system_widget_account_invoices') as $file => $function) {
		pg_assert_contains('erp_india_invoice_titles(', pg_test_function_source($function), $file);
	}
}
