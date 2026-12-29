<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a sales quote whose invoice draft does not add up to it
 * (erp_quote_invoice_differs(), includes/erp/quotes.php): the person who
 * invoices it is told both totals on the screen, in the API's answer and its
 * rehearsal, and on the Workspace card.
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
require_once(PG_FUNCTIONS_DIR . '/includes/erp/quotes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/money.php');

function test_erp_quote_invoice_differs_is_silent_when_the_totals_agree()
{
	$quote = array('currency' => '', 'grand_total' => '25400', 'tax2_total' => '1400');

	pg_assert_same('', erp_quote_invoice_differs($quote, 25400, true));
	pg_assert_same('', erp_quote_invoice_differs($quote, 25400, false), 'the totals decide, not the setting');
}

function test_erp_quote_invoice_differs_names_both_totals_and_the_second_tax()
{
	$quote = array('currency' => '', 'grand_total' => '25400', 'tax2_total' => '1400');
	$said = erp_quote_invoice_differs($quote, 24000, false);

	pg_assert_contains(erp_money_out_currency(25400, ''), $said, 'the quote\'s total');
	pg_assert_contains(erp_money_out_currency(24000, ''), $said, 'the draft\'s total');
	pg_assert_contains('no longer names a second tax', $said, 'and why');

	pg_assert_false(strpos(erp_quote_invoice_differs($quote, 24000, true), 'second tax') !== false, 'a second tax still named is not the reason');

	$quote['tax2_total'] = '0';
	pg_assert_false(strpos(erp_quote_invoice_differs($quote, 24000, false), 'second tax') !== false, 'nor one the quote never had');
}

function test_erp_quote_invoice_differs_is_said_at_every_door()
{
	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_erp_quote.php');
	$api = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/erp/api_documents.php');
	$workspace = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/changes.php');

	pg_assert_contains("add_warning(h(\$result['notice']))", $screen, 'the draft\'s screen opens with it');

	$noted = strpos($api, 'api_answer_warnings($differs)');
	pg_assert_true(($noted !== false) && ($noted < strpos($api, "'quote_id' => (int) \$quote['id'], 'issue_date'")), 'noted before the rehearsal stops, so both answers carry it');

	pg_assert_contains("'notice' => (string) (\$made['notice'] ?? '')", $workspace, 'the card\'s decision says it');
}
