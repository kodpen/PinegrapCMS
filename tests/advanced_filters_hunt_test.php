<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for faults of the list screens' Advanced Filters: Submitted Forms
 * opening its filters on the form picked meanwhile, and the screen's request
 * loop leaving the toggle to that rule; the shipping report's heading links
 * opening every day it counted.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_list.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/shipping.php');

function test_advanced_filters_hunt_submitted_forms_open_on_the_picked_form()
{
	$state = array('advanced_filters' => false, 'custom_form' => '9', 'custom_forms' => array('5'));

	$opened = pg_submitted_form_list_advanced_toggle($state, 'true');
	pg_assert_true($opened['advanced_filters'] === true, 'turned on');
	pg_assert_false(isset($opened['custom_forms']), 'the forms ticked last time are dropped, so the picked form is ticked again');

	$_SESSION['software']['forms']['view_submitted_forms'] = $opened;
	unset($_SESSION['software']['list_state']['view_submitted_forms']);
	pg_submitted_form_list_defaults(array(array('id' => '5', 'name' => 'A'), array('id' => '9', 'name' => 'B')));
	pg_assert_same(array('9'), $_SESSION['software']['forms']['view_submitted_forms']['custom_forms'], 'the list opens on the picked form');

	$kept = pg_submitted_form_list_advanced_toggle(array('advanced_filters' => true, 'custom_forms' => array('5')), 'true');
	pg_assert_same(array('5'), $kept['custom_forms'], 'already on: the ticked forms stay');

	$closed = pg_submitted_form_list_advanced_toggle(array('advanced_filters' => true, 'custom_forms' => array('5')), 'false');
	pg_assert_true($closed['advanced_filters'] === false, 'turned off');

	pg_assert_same($state, pg_submitted_form_list_advanced_toggle($state, null), 'no toggle asked: nothing changes');
}

function test_advanced_filters_hunt_submitted_forms_toggle_not_copied_first()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/view_submitted_forms.php');

	pg_assert_true(strpos($source, "pg_submitted_form_list_advanced_toggle(") !== false, 'the screen turns the filters on and off through the rule');
	pg_assert_true(preg_match("/foreach \\(\\\$_REQUEST as \\\$key => \\\$value\\) \\{\\s*\\/\\/[^\\n]*\\n\\s*if \\(\\\$key === 'advanced_filters'\\) \\{\\s*continue;/", $source) === 1, 'the request loop leaves advanced_filters to the rule, which needs the value before');
}

function test_advanced_filters_hunt_shipping_report_links_cover_every_ship_date()
{
	$items = array(array('ship_date' => '1999-03-04'), array('ship_date' => '2026-12-10'), array('ship_date' => '2031-02-01'), array('ship_date' => '0000-00-00'));

	pg_assert_same(array('1999-03-04', '2031-02-01'), pg_shipping_report_link_bounds($items, '2026-12-06', '2026-12-19'), 'the earliest and latest ship date counted');
	pg_assert_same(array('2026-12-05', '2026-12-20'), pg_shipping_report_link_bounds(array(array('ship_date' => '2026-12-10')), '2026-12-06', '2026-12-19'), 'nothing outside the period: the day before and the day after');
	pg_assert_same(array('2026-12-31', '2027-01-02'), pg_shipping_report_link_bounds(array(), '2027-01-01', '2027-01-01'), 'across a year');

	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/view_shipping_report.php');
	pg_assert_true(strpos($source, 'start_year=2000') === false, 'Before starts at the earliest ship date, not in 2000');
	pg_assert_true(strpos($source, 'stop_year=2030') === false, 'After and Total end at the latest ship date, not in 2030');
	pg_assert_true(strpos($source, 'pg_shipping_report_link_bounds($order_items, $start_date, $end_date)') !== false, 'the screen reads the bounds of the lines it counted');
}
