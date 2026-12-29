<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Expenses with no category and those whose category is gone are one "No
 * category" line of the expenses by category and of the profit report, and
 * the line opens the list of those expenses, not of every one.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_erp_expense_no_category_filter()
{
	$none = erp_expenses_where(array('category_id' => -1));

	pg_assert_true(strpos($none, 'NOT EXISTS (SELECT 1 FROM erp_expense_categories known WHERE known.id = e.category_id)') !== false, 'the expenses of no known category');
	pg_assert_same('1 = 1', erp_expenses_where(array('category_id' => 0)), '0 is every category');
	pg_assert_same("1 = 1 AND e.category_id = '7'", erp_expenses_where(array('category_id' => 7)));
}

// Both readers fold a category that is gone into 0, so the marked expenses
// are taken off the line that counts them.
function test_erp_expense_no_category_is_one_line()
{
	$totals = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/expenses.php');
	$totals = substr($totals, (int) strpos($totals, 'function erp_expense_totals('), 1500);
	$marked = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/profit_on_behalf.php');
	$marked = substr($marked, (int) strpos($marked, 'function erp_profit_on_behalf_expenses('), 1700);

	pg_assert_true(strpos($totals, 'GROUP BY COALESCE(c.id, 0)') !== false, 'the totals');
	pg_assert_true(strpos($marked, "'%Y-%m'), COALESCE(c.id, 0)\"") !== false, 'the marked expenses');

	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/erp_expenses.php');
	pg_assert_true(strpos($screen, "((int) \$category['category_id'] > 0) ? (int) \$category['category_id'] : ERP_EXPENSE_NO_CATEGORY") !== false, 'the line opens its own expenses');
}
