<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the exchange rate an incoming e-invoice carries
 * (includes/erp/edoc/inbox.php): the supplier's own rate is taken whichever
 * way the document writes the Turkish lira.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/edoc/inbox.php');

function test_erp_edoc_inbox_rate_is_kept_whichever_way_the_lira_is_written()
{
	foreach (array('TRY', 'TL', 'TRL', 'tl') as $target) {
		$rate = array('source' => 'USD', 'target' => $target, 'rate' => 42.1, 'date' => '2026-12-01');
		pg_assert_same(42.1, erp_edoc_inbox_rate($rate, 'USD', 'TRY'), $target);
	}
}

function test_erp_edoc_inbox_rate_of_other_currencies_is_not_taken()
{
	$rate = array('source' => 'USD', 'target' => 'TL', 'rate' => 42.1, 'date' => '');

	pg_assert_same(0.0, erp_edoc_inbox_rate($rate, 'EUR', 'TRY'), 'the rate of another currency');
	pg_assert_same(0.0, erp_edoc_inbox_rate($rate, 'USD', 'EUR'), 'a rate into another currency');
	pg_assert_same(0.0, erp_edoc_inbox_rate(array('source' => 'TL', 'target' => 'TL', 'rate' => 1.0), 'TRY', 'TRY'), 'the home currency has none');
	pg_assert_same(0.0, erp_edoc_inbox_rate(array('source' => 'USD', 'target' => 'TL', 'rate' => 0.0), 'USD', 'TRY'), 'no figure');
	pg_assert_same(0.0, erp_edoc_inbox_rate(array(), 'USD', 'TRY'), 'no rate on the document');
}

function test_erp_edoc_inbox_currency_code()
{
	pg_assert_same('TRY', erp_edoc_inbox_currency_code('TL'));
	pg_assert_same('TRY', erp_edoc_inbox_currency_code('trl'));
	pg_assert_same('USD', erp_edoc_inbox_currency_code('usd'));
}
