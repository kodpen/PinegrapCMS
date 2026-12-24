<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the unit beside a document line's quantity: the panel's screens,
 * the quote page a customer opens and the printed documents write
 * "1.62 kilogram", a figure alone does not say what it counts.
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
require_once(PG_FUNCTIONS_DIR . '/includes/erp/waybills.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/document.php');

function test_erp_line_unit_shown_beside_a_quantity()
{
	$html = erp_quantity_unit_html('1.6200', 'KGM');
	pg_assert_contains(erp_quantity_text(1.62), $html);
	pg_assert_contains('>' . h(erp_waybill_unit_label('KGM')) . '</span>', $html);
	pg_assert_same(h(erp_quantity_text(2)), erp_quantity_unit_html('2.0000', ''), 'a line without a unit');
	pg_assert_contains('&lt;b&gt;', erp_quantity_unit_html(1, '<b>'), 'an unknown code is escaped');
}

function test_erp_line_unit_shown_on_the_panel_screens()
{
	foreach (array('includes/erp/drawer.php' => 2, 'edit_erp_quote.php' => 1, 'add_erp_return.php' => 1,
		'edit_erp_invoice.php' => 1, 'erp_quote.php' => 1, 'erp_inbox_document.php' => 1) as $file => $count) {
		pg_assert_same($count, substr_count((string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file), "erp_quantity_unit_html(\$line['quantity'], "), $file);
	}
}

// The invoice's template also draws the return, the proforma, the quote and
// the customer's copies.
function test_erp_line_unit_shown_on_the_printed_documents()
{
	foreach (array('invoice_default', 'purchase_order') as $template) {
		$html = erp_template_render(
			(string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/templates/' . $template . '.html'),
			array('language' => 'en', 'lines' => array(
				array('no' => 1, 'description' => 'Cheese', 'quantity' => '1.62', 'unit' => 'KGM', 'unit_name' => 'kilogram'),
				array('no' => 2, 'description' => 'Service', 'quantity' => '7.77', 'unit' => '', 'unit_name' => ''),
			))
		);
		$text = preg_replace('/\s+/', ' ', strip_tags(str_replace('</td>', ' | ', $html)));

		pg_assert_contains('Cheese | 1.62 kilogram |', $text, $template);
		pg_assert_contains('Service | 7.77 |', $text, $template . ': a line without a unit prints as before');
	}
}
