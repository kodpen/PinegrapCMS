<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the unit beside a document line's quantity on the panel: the
 * invoice drawer, a quote that is only read and the return screen write
 * "1.62 kg", as the purchase order and the delivery note do.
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
	foreach (array('includes/erp/drawer.php' => 2, 'edit_erp_quote.php' => 1, 'add_erp_return.php' => 1) as $file => $count) {
		pg_assert_same($count, substr_count((string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file), "erp_quantity_unit_html(\$line['quantity'], (string) \$line['unit_code'])"), $file);
	}
}
