<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the "Offer" level of the Order Report
 * (includes/fn/order_report.php): an order stands under every offer that
 * changed it, the totals above count it once, and a level the saved report
 * cannot store is refused.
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

function order_report_offer_test_order($id, $total)
{
	return pg_order_report_order(array('id' => $id, 'order_number' => 1000 + $id, 'order_date' => 1, 'status' => 'complete', 'subtotal' => $total, 'total' => $total));
}

// The report asks the three marks the offer's use count asks.
function test_order_report_offer_marks_are_the_use_counts_marks()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/ecommerce.php');
	$start = strpos($source, "function pg_offer_used_orders_sql(");
	$counts = substr($source, $start, strpos($source, "\n}", $start) - $start);
	$sql = pg_order_report_offer_marks_sql('SELECT 7', ' AND (order_items.saved_for_later = 0)');

	pg_assert_true(strpos($counts, 'orders.discount_offer_id = ') !== false, 'the order discount is counted');
	pg_assert_true(strpos($counts, 'FROM order_items WHERE offer_id = ') !== false, 'the line is counted');
	pg_assert_true(strpos($counts, 'FROM ship_tos WHERE offer_id = ') !== false, 'the shipping discount is counted');
	pg_assert_true(strpos($counts, 'pg_order_item_active_sql()') !== false, 'a line saved for later is not');
	pg_assert_same(3, preg_match_all('/offer_id = \'" \. \$offer_id \./', $counts), 'no fourth mark');

	pg_assert_true(strpos($sql, 'orders.discount_offer_id AS offer_id') !== false, 'the order discount');
	pg_assert_true(strpos($sql, 'order_items.offer_id') !== false, 'the line');
	pg_assert_true(strpos($sql, 'ship_tos.offer_id') !== false, 'the shipping discount');
	pg_assert_same(1, substr_count($sql, 'saved_for_later = 0'), 'an active line only');
	pg_assert_same(3, substr_count($sql, 'IN (SELECT 7)'), 'the orders of the report only');
	pg_assert_same(2, preg_match_all('/\bUNION\b(?! ALL)/', $sql), 'an offer that marked an order twice comes once');
}

function test_order_report_offer_paths()
{
	$levels = array('year', 'offer');

	pg_assert_same(array(array('2026', '3'), array('2026', '8')), pg_order_report_offer_paths($levels, array('2026', ''), array(3, 8)));
	pg_assert_same(array(array('2026', '')), pg_order_report_offer_paths($levels, array('2026', ''), array()), 'no offer');
	pg_assert_same(array(array('2026', '10')), pg_order_report_offer_paths(array('year', 'month'), array('2026', '10'), array(3, 8)), 'no offer level');
	pg_assert_same(array(array('3', '3'), array('8', '8')), pg_order_report_offer_paths(array('offer', 'offer'), array('', ''), array(3, 8)), 'the level twice names one offer');
}

// An order of two offers is once in the year, once in each offer.
function test_order_report_counts_an_order_once_per_group()
{
	$results = array();
	$index = array();

	pg_order_report_file($results, $index, array(array('2026', '3', '10'), array('2026', '8', '10')), order_report_offer_test_order(1, 500));
	pg_order_report_file($results, $index, array(array('2026', '3', '11')), order_report_offer_test_order(2, 200));
	pg_order_report_file($results, $index, array(array('2026', '', '11')), order_report_offer_test_order(3, 40));

	pg_assert_same(array(1), array_keys($results));
	pg_assert_same(3, $results[1]['count'], 'the year counts the orders');
	pg_assert_same(740, $results[1]['total']);

	$offers = $results[1]['results'];

	pg_assert_same(array('3', '8', ''), array_column($offers, 'name'));
	pg_assert_same(array(2, 1, 1), array_column($offers, 'count'));
	pg_assert_same(array(700, 500, 40), array_column($offers, 'total'));
	pg_assert_same(array(500, 200), array_column($offers[0]['results'], 'total'));
	pg_assert_same(1, count($offers[0]['results'][0]['orders']), 'the order stands on the last level');
	pg_assert_false(isset($offers[0]['orders']), 'and on no level above');
}

function test_order_report_offer_names()
{
	$names = pg_order_report_offer_names(array('3', '8', '9', '12', '13', ''), array(
		array('id' => '3', 'code' => 'SUMMER', 'description' => 'Ten percent off'),
		array('id' => '8', 'code' => 'summer', 'description' => ''),
		array('id' => '9', 'code' => 'Free shipping', 'description' => 'x'),
		array('id' => '13', 'code' => '', 'description' => 'Only a message'),
	));

	pg_assert_same('SUMMER (Ten percent off)', $names['3'], 'two offers of one code are told apart');
	pg_assert_same('summer (8)', $names['8']);
	pg_assert_same('Free shipping', $names['9'], 'the name All Offers shows');
	pg_assert_true(strpos($names['12'], '12') !== false, 'a deleted offer keeps a readable name');
	pg_assert_same('Only a message', $names['13']);
	pg_assert_true($names[''] !== '');
}

// Offers sort by the name shown, the orders without one last.
function test_order_report_offer_groups_are_named_and_sorted()
{
	$results = array();
	$index = array();

	foreach (array('', '8', '3') as $id => $offer) {
		pg_order_report_file($results, $index, array(array('2026', $offer, 'x')), order_report_offer_test_order($id + 1, 100));
	}

	$results = pg_order_report_name_offers($results, array('year', 'offer', 'utm_source'), array('3' => 'autumn', '8' => 'Winter', '' => 'None'));

	pg_assert_same('2026', $results[1]['name']);
	pg_assert_same(array('autumn', 'Winter', 'None'), array_column($results[1]['results'], 'name'));
	pg_assert_same('x', array_values($results[1]['results'])[0]['results'][0]['name'], 'the level under it is left');
}

// What the columns do not list is refused; an empty level is none.
function test_report_levels_the_columns_do_not_list()
{
	$type = "enum('','year','special_offer_code')";

	pg_assert_same(array(2), pg_report_levels_refused(array(1 => 'year', 2 => 'offer', 3 => ''), array(1 => $type, 2 => $type, 3 => $type)));
	pg_assert_same(array(), pg_report_levels_refused(array(1 => 'offer'), array(1 => "enum('','year','offer')")), 'saved once the column lists it');
	pg_assert_same(array(1), pg_report_levels_refused(array(1 => 'offer_code'), array(1 => $type)), 'a part of a name is no level');
	pg_assert_same(array(1), pg_report_levels_refused(array(1 => 'year'), array(1 => '')), 'an unread column stores nothing');
}

function test_report_screens_refuse_a_level_before_they_save()
{
	foreach (array('order_reports' => 'view_order_report.php', 'visitor_reports' => 'view_visitor_report.php') as $table => $file) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
		$check = strpos($source, "pg_report_levels_mark_refused(\$liveform, '" . $table . "'");

		pg_assert_true($check !== false, $file . ' asks');
		pg_assert_true($check < strpos($source, 'INSERT INTO ' . $table), $file . ' asks before it writes');
	}
}

// On a phone the stylesheet wraps a row's name; text-nowrap on the cell beat
// it and a long name ran over the figures.
function test_report_row_names_can_wrap_on_a_phone()
{
	foreach (array('view_order_report.php', 'view_visitor_report.php') as $file) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);

		pg_assert_same(0, preg_match('/<th scope="row" class="[^"]*text-nowrap/', $source), $file);
	}
}

// The chart's shares are of the report's total, as the table's are.
function test_order_report_offer_chart_shares_are_of_the_grand_total()
{
	$groups = array(array('total' => 500, 'count' => 1), array('total' => 500, 'count' => 1));
	$shares = function ($whole) use ($groups) {
		return array_column(pg_report_view_chart('bars', $groups, array('A', 'B'), 'Offer', '$', array(), $whole)['rows'], 'share');
	};

	pg_assert_same(array(pg_order_report_share_text(500, 500), pg_order_report_share_text(500, 500)), $shares(500));
	pg_assert_same(array(pg_order_report_share_text(500, 1000), pg_order_report_share_text(500, 1000)), $shares(null), 'of the groups without one');
}
