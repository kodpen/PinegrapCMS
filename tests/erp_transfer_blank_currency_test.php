<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A transfer between two tills when one of them has no currency stored (tills
 * made before foreign currency had a blank default). The blank till skipped
 * the currency check, so a transfer from it to a USD till was written in the
 * store's currency into the USD till. A blank till now counts as the store's
 * currency, as the API's transfer check already did.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/money.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/cash.php');

function test_erp_transfer_blank_till_currency_is_the_base()
{
	pg_assert_same('TRY', erp_transfer_till_currency('', 'TRY'), 'a blank till is kept in the store currency');
	pg_assert_same('TRY', erp_transfer_till_currency('  ', 'TRY'), 'only spaces count as blank');
	pg_assert_same('USD', erp_transfer_till_currency(' usd ', 'TRY'), 'a stored code is trimmed and upper-cased');
	pg_assert_same('TRY', erp_transfer_till_currency(null, 'TRY'), 'a missing row reads as blank');
}

function test_erp_post_transfer_checks_a_blank_till()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/erp/cash.php');
	$start = strpos($source, 'function erp_transfer_money(');
	pg_assert_true($start !== false, 'erp_transfer_money() is found');

	$end = strpos($source, "\nfunction ", $start + 1);
	$body = substr($source, $start, ($end === false) ? strlen($source) : ($end - $start));

	pg_assert_true(strpos($body, 'erp_transfer_till_currency(') !== false, 'both tills are read through erp_transfer_till_currency()');
	pg_assert_true(strpos($body, "(\$from_currency !== '') && (\$to_currency !== '')") === false, 'a blank till no longer skips the check');
}
