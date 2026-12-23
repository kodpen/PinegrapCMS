<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the log screens' shared filters (includes/fn/log_filters.php):
 * the rolling periods, the check against the choices, the address without the
 * default values, and that the three screens draw from them.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/log_filters.php');

function test_log_periods()
{
	pg_assert_same(array(1, 7, 30), array_keys(pg_log_periods()), 'a day, a week, a month');
	pg_assert_same(array(1, 7, 30, 90), array_keys(pg_log_periods(array(1, 7, 30, 90))), 'ninety days for a screen that asks');
	pg_assert_same(lang('Last 90 days'), pg_log_periods(array(90))[90]);
	pg_assert_same(array(), pg_log_periods(array(14)), 'a period without a label is not offered');
}

function test_log_filters_checked()
{
	$choices = array('range' => pg_log_periods(), 'area' => array('' => 'All', 'backend' => 'Backend'));
	$defaults = array('range' => '7', 'area' => '', 'search' => '');

	pg_assert_same(array('range' => '7', 'area' => ''), pg_log_filters_checked(array(), $choices, $defaults), 'nothing given');
	pg_assert_same(array('range' => '30', 'area' => 'backend'), pg_log_filters_checked(array('range' => 30, 'area' => 'backend', 'x' => 'y'), $choices, $defaults), 'a number reads as its text, an unknown name is dropped');
	pg_assert_same(array('range' => '7', 'area' => ''), pg_log_filters_checked(array('range' => '90', 'area' => "x' OR 1"), $choices, $defaults), 'not one of the choices');
	pg_assert_same(array('range' => '7', 'area' => ''), pg_log_filters_checked(array('range' => array('30'), 'area' => null), $choices, $defaults), 'not one value');
}

function test_log_filters_address()
{
	$defaults = array('range' => '7', 'area' => '', 'search' => '', 'slow_sort' => 'avg_ms');

	pg_assert_same('a.php', pg_log_filters_url('a.php', $defaults, $defaults), 'defaults leave the address bare');
	pg_assert_same('a.php', pg_log_filters_url('a.php', array('range' => '', 'x' => 'y', 'area' => array('z')), $defaults), 'empty, unknown and nested values too');
	pg_assert_same('a.php?range=30&search=a%20b%26c%C5%9F&slow_sort=hits', pg_log_filters_url('a.php', array('slow_sort' => 'hits', 'search' => 'a b&cş', 'range' => 30), $defaults), 'the rest encoded, in one order');
	pg_assert_same(array('search' => '0'), pg_log_filters_set(array('search' => '0', 'range' => '7'), $defaults), 'a search for 0 is a search');
}

function test_log_filters_hidden()
{
	$defaults = array('range' => '7', 'area' => '', 'search' => '');

	pg_assert_same('<input type="hidden" name="range" value="30">', pg_log_filters_hidden(array('range' => '30', 'area' => '', 'search' => 'x'), $defaults, 'search'), 'the set filters but its own');
	pg_assert_contains('value="&quot;&gt;"', pg_log_filters_hidden(array('search' => '">'), $defaults, 'range'), 'escaped');
}

// The search box of a log's list is the shared one, and a search in the
// address is cut and repaired by one function.
function test_log_screens_share_the_search()
{
	foreach (array('view_log.php' => 'view_log', 'view_audit_log.php' => 'view_audit_log') as $file => $list) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);

		pg_assert_contains("pg_list_table_search_box('" . $list . "')", $source, $file);
		pg_assert_false(strpos($source, 'data-pg-list-search') !== false, $file . ': no box by hand');
	}

	foreach (array('view_performance_log.php', 'includes/fn/waf_log_list.php') as $file) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);

		pg_assert_contains('pg_log_search_term(', $source, $file);
		pg_assert_false(strpos($source, 'mb_convert_encoding(') !== false, $file . ': no repair of its own');
	}
}

// The three screens keep no filter or figure of their own.
function test_log_screens_share_filters_and_figures()
{
	foreach (array('view_performance_log.php', 'view_waf_log.php', 'messages_sends.php') as $file) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);

		pg_assert_contains('pg_filter_select(', $source, $file . ': selects');
		pg_assert_contains('pg_report_figures_html(', $source, $file . ': figure cards');
		pg_assert_false(strpos($source, '<select') !== false, $file . ': no select by hand');
		pg_assert_false(strpos($source, "lang('Last 7 days')") !== false, $file . ': no period list of its own');
	}
}
