<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the dashboard's Best Sellers revenue (widget 3 and the new
 * dashboard's Ecommerce Summary card): each order line is summed in base
 * minor units at its order's charged rate, never in the order's currency.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/widgets.php');
require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/widgets/widget_3.php');

function test_dashboard_best_sellers_sum_each_line_in_base()
{
	$line = pg_order_base_sql_build('(oi.price * oi.quantity)', 'TRY', true, 'o');
	$sql = pg_dashboard_best_sellers_sql(0, 6, $line);

	pg_assert_contains("COALESCE(SUM((CASE WHEN o.charged_currency IN ('', 'TRY') THEN ((oi.price * oi.quantity))"
		. " WHEN o.charged_rate > 0 THEN ROUND(((oi.price * oi.quantity)) * o.charged_rate) ELSE 0 END)), 0) AS total_revenue", $sql);
	pg_assert_false(strpos($sql, 'SUM(oi.price * oi.quantity)') !== false, 'raw charged-currency sum');
	pg_assert_false(strpos($sql, 'order_date >=') !== false, 'all time has no window');
	pg_assert_contains('LIMIT 6', $sql);
}

function test_dashboard_best_sellers_window_and_limit()
{
	$sql = pg_dashboard_best_sellers_sql(1700000000, 5, '(oi.price * oi.quantity)');

	pg_assert_contains('AND o.order_date >= 1700000000', $sql);
	pg_assert_contains("WHERE o.status IN ('complete', 'exported')", $sql);
	pg_assert_contains('ORDER BY total_qty DESC, p.id ASC', $sql);
	pg_assert_contains('LIMIT 5', $sql);
}

function test_dashboard_best_sellers_reads_the_order_alias()
{
	$src = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/dashboard/widgets/widget_3.php');

	pg_assert_contains("pg_order_base_sql(pg_order_line_charged_sql(pg_line_amount_without_tax_sql('(oi.price * oi.quantity)', 'oi.tax_total', 'o'), $" . "since, 'oi', 'o'), 'o')", $src);
}

// A recurring line that starts after the order's day took no money with the
// order: the best sellers, the product's Performance card and a goal on one
// product group add nothing for it, as the order's own total does.
function test_dashboard_best_sellers_line_not_charged()
{
	$sql = pg_order_line_charged_sql('oi.price', time() - 86400, 'oi', 'o', false);

	pg_assert_contains("CASE WHEN oi.recurring_payment_period <> '' AND oi.recurring_start_date > ", $sql);
	pg_assert_contains('o.order_date', $sql, 'the order\'s own day');
	pg_assert_contains(' THEN 0 ELSE oi.price END', $sql);
	pg_assert_same("(CASE WHEN oi.recurring_payment_period <> '' THEN 0 ELSE oi.price END)", pg_order_line_charged_sql('oi.price', 0, 'oi', 'o', true), 'ClearCommerce bills every recurring line itself');

	foreach (array('includes/dashboard/widgets/widget_3.php', 'includes/fn/product_insights.php', 'includes/dashboard/v2/cards/goals.php') as $file) {
		pg_assert_contains('pg_order_line_charged_sql(', (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file), $file);
	}
}
