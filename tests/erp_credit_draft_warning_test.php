<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the amount a sales draft adds to its account when the draft
 * screen weighs it against the credit limit (includes/erp/credit.php,
 * erp_credit_draft_adding()). A draft in another currency saved without a
 * rate keeps no base-currency total, and its total in its own currency was
 * weighed as if it were in the base currency: a 5,000.00 USD draft counted
 * as 5,000.00 of the store's currency.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/credit.php');

// A draft in the base currency adds its total.
function test_erp_credit_draft_adding_base_currency()
{
	$draft = array('currency' => 'TRY', 'grand_total' => 500000, 'grand_total_base' => 500000);

	pg_assert_same(500000, erp_credit_draft_adding($draft, 'TRY', false));
}

// A foreign draft saved with a rate adds the base total it stored.
function test_erp_credit_draft_adding_foreign_with_rate()
{
	$draft = array('currency' => 'USD', 'grand_total' => 500000, 'grand_total_base' => 17500000);

	pg_assert_same(17500000, erp_credit_draft_adding($draft, 'TRY', array('rate' => 36.0)));
}

// A foreign draft saved without a rate is converted at the rate recorded for
// its date, the one issuing it will take; never weighed as base currency.
function test_erp_credit_draft_adding_foreign_without_rate()
{
	$draft = array('currency' => 'USD', 'grand_total' => 500000, 'grand_total_base' => 0, 'exchange_rate' => 0);

	pg_assert_same(17500000, erp_credit_draft_adding($draft, 'TRY', array('rate' => 35.0)));
}

// Without a recorded rate either, nothing can be said about it.
function test_erp_credit_draft_adding_foreign_no_rate_at_all()
{
	$draft = array('currency' => 'USD', 'grand_total' => 500000, 'grand_total_base' => 0, 'exchange_rate' => 0);

	pg_assert_same(null, erp_credit_draft_adding($draft, 'TRY', false));
}

// An empty foreign draft adds nothing, rate or not.
function test_erp_credit_draft_adding_foreign_empty()
{
	$draft = array('currency' => 'USD', 'grand_total' => 0, 'grand_total_base' => 0, 'exchange_rate' => 0);

	pg_assert_same(0, erp_credit_draft_adding($draft, 'TRY', false));
}

// The draft screen's warning reads the amount from it, not the foreign total.
function test_erp_credit_draft_warning_uses_adding()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/credit.php');
	$start = strpos($source, 'function erp_credit_draft_warning(');
	$body = substr($source, $start);

	pg_assert_true(strpos($body, 'erp_credit_draft_adding(') !== false, 'the warning weighs erp_credit_draft_adding()');
	pg_assert_false(strpos($body, "(int) (\$draft['grand_total'] ?? 0)") !== false, 'not the total in the draft\'s own currency');
}
