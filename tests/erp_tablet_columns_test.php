<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the columns of the panel's table screens on a turned tablet (1024 to
 * 1279 px): a table of amounts takes the whole width there, and its card
 * goes beside another one only from xl (1280 px) up.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_erp_tablet_columns_tables()
{
	foreach (array('edit_erp_invoice.php', 'erp_expense_categories.php', 'erp_cheques.php', 'api_settings.php') as $file) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);

		pg_assert_contains('<div class="col-12 xl:col-8 2xl:col-9 order-1">', $source, $file . ': the table column parts from xl');
		pg_assert_contains('<div class="col-12 xl:col-4 2xl:col-3 order-2">', $source, $file . ': the summary column parts from xl');
	}
}

// A quote that is no longer changed: its Line total is the last column.
function test_erp_tablet_columns_read_quote()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_erp_quote.php');

	pg_assert_contains("(\$editable ? '' : 'xl:col-8 ') . '2xl:col-9 order-1", $source, 'the lines part from xl');
	pg_assert_contains("(\$editable ? '' : 'xl:col-4 ') . '2xl:col-3 order-2", $source, 'the summary parts from xl');
}

function test_erp_tablet_columns_dashboard()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/erp_dashboard.php');
	$start = (int) strpos($source, "lang('All tills')");
	$end = (int) strpos($source, '$output_edoc_card . $output_movements_card', $start);
	$cards = substr($source, $start, $end - $start);

	pg_assert_true($start > 0 && $end > $start, 'The row of cards is found');
	pg_assert_same(2, substr_count($cards, "\$can_see_cash ? 'lg:col-6 xl:col-4' : 'lg:col-6'"), 'Receivables by age and Top overdue accounts share a row, three abreast from xl');
	pg_assert_contains("\$can_see_cash ? '<div class=\"col-12 xl:col-4\">", $source, 'Cash and Bank takes the row until xl');
}
