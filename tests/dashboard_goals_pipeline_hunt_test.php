<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the faults found in the new dashboard's My goals and Pipeline
 * cards: a box's link opens a list counting what the box counts, and the
 * Orders box's average is in the base currency.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_DASHBOARD_V2')) {
	define('PG_DASHBOARD_V2', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/widgets.php');
require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards.php');
require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards/pipeline.php');

// The Forms box counts every complete submission by its submitted time; the
// list it opens kept the Unread, Not answered, payment, last-24-hours and
// "Last modified" date filters of an earlier visit, so it could show fewer.
function test_dashboard_v2_pipeline_forms_link_resets_the_lists_filters()
{
	$url = pg_dashboard_v2_pipeline_forms_url(strtotime('2026-12-13 00:00:00'), strtotime('2026-12-19 15:00:00'));
	parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

	pg_assert_same('view_submitted_forms.php', strtok($url, '?'));
	pg_assert_same(
		array('false', '[All]', '', 'submitted', '0', 'any', 'any', '0'),
		array($query['advanced_filters'], $query['custom_form'], $query['query'], $query['date_type'], $query['unread'], $query['payment'], $query['answered'], $query['recent'])
	);
	pg_assert_same(array('12', '13', '2026', '12', '19', '2026'), array($query['start_month'], $query['start_day'], $query['start_year'], $query['stop_month'], $query['stop_day'], $query['stop_year']));
}

// The Orders box's "Average" is written in the base currency; it averaged the
// stored totals of orders charged in other currencies as if they were base.
function test_dashboard_v2_pipeline_orders_average_is_in_the_base_currency()
{
	$sql = pg_dashboard_v2_pipeline_average_sql(1765000000, function ($expr) {
		return 'BASE(' . $expr . ')';
	});

	pg_assert_same("SELECT AVG(BASE(orders.total)) FROM orders WHERE orders.order_date >= 1765000000 AND orders.status IN ('complete', 'exported')", $sql);
}
