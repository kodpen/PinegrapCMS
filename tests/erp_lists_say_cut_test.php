<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that an ERP list that leaves rows out says so, and that the stock
 * counts leave none out.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The Summary beside the list counts its rows: with the 201st count the
// oldest was in neither, and no other screen lists it.
function test_erp_lists_stock_counts_leave_none_out()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/stock_counts.php');
	$start = (int) strpos($source, 'function erp_stock_count_list(');
	$body = substr($source, $start, strpos($source, "\n}\n", $start) - $start);

	pg_assert_contains('ORDER BY c.id DESC', $body);
	pg_assert_true(strpos($body, 'LIMIT') === false, 'every count is read');
}

function test_erp_lists_incoming_invoices_say_they_are_cut()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/erp_inbox.php');

	pg_assert_contains('LIMIT " . $list_limit', $source);
	pg_assert_contains('if ($view_count > $list_limit)', $source);
	pg_assert_contains("lang('Incoming e-invoices')) . \$output_cut_note", $source);
}

function test_erp_lists_profit_lists_say_they_are_cut()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/erp_profit.php');

	foreach (array('products', 'accounts') as $list) {
		pg_assert_contains("array_slice(\$report['" . $list . "'], 0, \$list_limit)", $source);
		pg_assert_contains("\$cut_note(\$report['" . $list . "'])", $source);
	}
}
