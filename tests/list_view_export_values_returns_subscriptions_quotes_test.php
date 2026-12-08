<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests the typed export values of the Returns, Subscriptions and Cart Quotes
 * lists. Their rows are built in their screens, so the screens are read: each
 * date and amount column is given its value from the record, an amount only
 * while every row is in the base currency.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_list_view_export_values_returns()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_returns.php');

	pg_assert_contains("'datetime', (int) \$row['requested_at'] ?: null)", $source, 'the moment of the request');
	pg_assert_contains("'date', (\$refund_due !== '') ? \$refund_due : null)", $source, 'the refund\'s last day, a date');
}

function test_list_view_export_values_subscriptions()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_subscriptions.php');

	pg_assert_contains("\$one_currency ? pg_list_cell_export(\$amount, 'money', (int) \$row['amount'])", $source, 'the amount, only in one currency');
	pg_assert_contains("\$one_currency = \$one_currency && ((\$currency === '') || (\$currency === \$base));", $source, 'every row in the base currency');
	pg_assert_contains("'date', \$next ?: null)", $source, 'the day of the next charge');
}

function test_list_view_export_values_cart_quotes()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_cart_quotes.php');

	pg_assert_contains("pg_list_cell_export(\$valid_until, 'date', (int) \$row['valid_until'])", $source, 'the last valid day; no end keeps its words');
	pg_assert_contains("'datetime', (int) \$row['created_at'] ?: null)", $source, 'the moment it was made');
}
