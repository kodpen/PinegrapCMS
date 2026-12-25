<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the "Over their credit limit" figures (includes/erp/credit.php):
 * the ERP Dashboard's card and the API's dashboard count every account the
 * Accounts list shows under that filter, not the first hundred.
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

require_once(PG_FUNCTIONS_DIR . '/includes/erp/credit.php');

// The count and the sum are the database's, over every account past its
// limit: a list read with a LIMIT stopped both at a hundred accounts.
function test_erp_credit_over_summary_has_no_cap()
{
	pg_assert_true(function_exists('erp_credit_over_summary_sql'), 'the figures have a query of their own');

	$sql = erp_credit_over_summary_sql();

	pg_assert_contains('COUNT(*) AS count', $sql);
	pg_assert_contains('SUM(' . erp_credit_owed_sql() . ' - credit_limit)', $sql);
	pg_assert_contains("credit_limit > 0 AND status = 'active' AND " . erp_credit_owed_sql() . ' > credit_limit', $sql);
	pg_assert_false(strpos($sql, 'LIMIT 1') !== false, 'no cap');
}

// Both readers take the summary.
function test_erp_credit_over_summary_is_read_by_both_dashboards()
{
	foreach (array('/erp_dashboard.php', '/includes/erp/api_reports.php') as $file) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . $file);

		pg_assert_contains('erp_credit_over_summary()', $source, $file);
		pg_assert_false(strpos($source, 'erp_credit_over_accounts') !== false, $file . ' counts a capped list');
	}
}
