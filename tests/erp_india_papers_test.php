<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the invoice of a seller in India (includes/erp/india_papers.php):
 * the place of supply by the order's own addresses, the HS code under a line,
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
