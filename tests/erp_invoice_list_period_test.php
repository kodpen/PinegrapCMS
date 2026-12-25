<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the date range of the ERP invoice register
 * (erp_invoice_list_period() in includes/erp/invoice_search.php and
 * erp_invoices.php): each day is read on its own, an empty one leaves its
 * side open, and the rest of the screen keeps the range.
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

require_once(PG_FUNCTIONS_DIR . '/includes/erp/profit.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/invoice_search.php');

function _erp_invoice_list_period_source()
{
	return str_replace("\r", '', (string) file_get_contents(PG_FUNCTIONS_DIR . '/erp_invoices.php'));
}

function test_erp_invoice_list_period_open_sides()
{
	pg_assert_same(array('from' => '', 'to' => '', 'error' => ''), erp_invoice_list_period('', ''), 'no range');
	pg_assert_same(array('from' => '2024-03-01', 'to' => '', 'error' => ''), erp_invoice_list_period('2024-03-01', ''), 'open to the end');
	pg_assert_same(array('from' => '', 'to' => '2024-03-31', 'error' => ''), erp_invoice_list_period('', ' 2024-03-31 '), 'open to the beginning');
	pg_assert_same(array('from' => '', 'to' => '', 'error' => ''), erp_invoice_list_period(null, array('2024-03-01')), 'an array is no day');
}

// The reports' reader cuts a pair at two years; a list is not cut.
function test_erp_invoice_list_period_longer_than_two_years()
{
	pg_assert_same(array('from' => '2015-01-01', 'to' => '2026-12-31', 'error' => ''), erp_invoice_list_period('2015-01-01', '2026-12-31'));
}

function test_erp_invoice_list_period_swapped()
{
	pg_assert_same(array('from' => '2024-03-01', 'to' => '2024-03-31', 'error' => ''), erp_invoice_list_period('2024-03-31', '2024-03-01'));
}

function test_erp_invoice_list_period_day_that_does_not_exist()
{
	$error = lang('Please enter a valid date.');

	pg_assert_same(array('from' => '', 'to' => '2024-03-31', 'error' => $error), erp_invoice_list_period('2024-02-31', '2024-03-31'), 'the other day is still used');
	pg_assert_same(array('from' => '', 'to' => '', 'error' => $error), erp_invoice_list_period('soon', ''));
	pg_assert_same(array('from' => '', 'to' => '', 'error' => $error), erp_invoice_list_period('', '0202-03-31'), 'a year the reports do not read');
}

// A day typed the way the site writes dates is read like the picker's own.
function test_erp_invoice_list_period_site_format()
{
	$typed = (defined('DATE_FORMAT') && (DATE_FORMAT == 'month_day')) ? '3/31/2024' : '31.3.2024';

	pg_assert_same('2024-03-31', erp_invoice_list_period($typed, '')['from']);
}

function test_erp_invoice_list_period_sql()
{
	pg_assert_same(array(), erp_invoice_list_period_sql(array('from' => '', 'to' => ''), 'i'));
	pg_assert_same(array("i.issue_date >= '2024-03-01'"), erp_invoice_list_period_sql(array('from' => '2024-03-01', 'to' => ''), 'i'));
	pg_assert_same(array("i.issue_date >= '2024-03-01'", "i.issue_date <= '2024-03-31'"), erp_invoice_list_period_sql(array('from' => '2024-03-01', 'to' => '2024-03-31'), 'i'), 'both days are in the range');
}

// The address carries the range through a sort, a search, a filter and a bulk
// action, and nothing else remembers it.
function test_erp_invoice_list_period_on_the_screen()
{
	$source = _erp_invoice_list_period_source();

	pg_assert_contains("foreach (array('from', 'to') as \$self_key)", $source, 'the address of the view has the days');
	pg_assert_contains("'keep' => array('edoc', 'direction', 'account_id', 'as_of', 'closed', 'search', 'from', 'to')", $source, 'the due-date view keeps them');
	pg_assert_contains("erp_edoc_filter_counts(erp_invoice_list_period_sql(\$period, 'erp_invoices'))", $source, 'the badges count the list they open');
	pg_assert_contains('erp_invoice_list_period_text($period)', $source, 'the line over the list names the days');
	pg_assert_contains("lang('Start')", $source);
	pg_assert_contains("lang('End')", $source);
	pg_assert_same(0, preg_match('/\$_(SESSION|COOKIE)[^;]*period/', $source), 'not remembered unseen');
}
