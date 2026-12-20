<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the main menu's ways to screens that admit a person without the
 * row such a screen usually sits in (includes/fn/output.php): the row that
 * holds the Customers and Referrals reports (pg_menu_customer_reports_row())
 * and a row built for one screen alone (pg_menu_row_add_entries()).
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

function test_menu_customer_reports_follow_the_rows_built()
{
	pg_assert_same(6, pg_menu_customer_reports_row(true, true), 'with the Visitors row they stay in its panel');
	pg_assert_same(6, pg_menu_customer_reports_row(true, false), 'a reports user with the visitors right: Visitors');
	pg_assert_same(10, pg_menu_customer_reports_row(false, true), 'a store user without the visitors right: the Orders row');
	pg_assert_same(15, pg_menu_customer_reports_row(false, false), 'a reports-only user: the Order Reports row (15)');
}

function test_menu_customer_reports_entries_and_active_row_use_it()
{
	$menu = pg_test_function_source('output_menu');

	pg_assert_true(substr_count($menu, "/view_customer_report.php") >= 2, 'the Customers Report has an entry outside the Visitors panel');
	pg_assert_true(substr_count($menu, "/view_referral_report.php") >= 2, 'the Referrals Report has an entry outside the Visitors panel');
	pg_assert_contains('$active_menu = pg_menu_customer_reports_row(', $menu, 'the two screens mark the row that holds them');
}

function test_menu_row_add_entries_builds_a_missing_row()
{
	$defaults = array('id' => 7, 'href' => 'view_volunteer_programmes.php', 'menu_icon' => 'contacts', 'color_class' => 'contacts-color', 'title' => 'Contacts');
	$row = pg_menu_row_add_entries(null, $defaults, '<a href=\'x.php\'>X</a>');

	pg_assert_same(7, $row['id']);
	pg_assert_same('view_volunteer_programmes.php', $row['href'], 'the row opens the one screen');
	pg_assert_true($row['context'], 'its entries are drawn');
	pg_assert_same('<a href=\'x.php\'>X</a>', $row['data-bs-content'], 'no divider over the first entry');
}

function test_menu_row_add_entries_appends_under_a_divider()
{
	$row = array('id' => 4, 'href' => 'view_calendars.php', 'context' => true, 'data-bs-content' => '<a href=\'a.php\'>A</a>');
	$row = pg_menu_row_add_entries($row, array('id' => 4, 'href' => 'other.php'), '<a href=\'b.php\'>B</a>');

	pg_assert_same('view_calendars.php', $row['href'], 'a row already built keeps its address');
	pg_assert_same('<a href=\'a.php\'>A</a><hr class=\'divider my-3\' /><a href=\'b.php\'>B</a>', $row['data-bs-content']);

	$empty = pg_menu_row_add_entries(array('id' => 4, 'href' => 'q.php', 'context' => true, 'data-bs-content' => ''), array(), '<a href=\'b.php\'>B</a>');
	pg_assert_same('<a href=\'b.php\'>B</a>', $empty['data-bs-content'], 'an empty row gets no divider');
}

function test_menu_single_screen_rows_reach_their_role_3_users()
{
	$menu = pg_test_function_source('output_menu');

	// Bookings admits a role 3 staff member by pg_booking_agenda_user_scope()
	// alone, Volunteers a programme's coordinator by membership alone.
	pg_assert_contains("\$menu_items[4] = pg_menu_row_add_entries(", $menu, 'a booking staff member without calendars gets the Calendars row');
	pg_assert_contains("\$menu_items[7] = pg_menu_row_add_entries(", $menu, 'a coordinator without contacts gets the Contacts row');
}

function test_menu_form_field_screens_mark_the_form_owner_row()
{
	pg_assert_same(2, pg_menu_form_fields_row('12', '', ''), 'a page form: Pages');
	pg_assert_same(11, pg_menu_form_fields_row('', '7', ''), 'a product form: Products');
	pg_assert_same(12, pg_menu_form_fields_row('', '', '3'), "a variant set's form template: Catalog Manager");
	pg_assert_same(12, pg_menu_form_fields_row('0', '0', '3', 'product_group'), 'a template field read by its id');
	pg_assert_same(11, pg_menu_form_fields_row('0', '7', '3', 'product'), "a product's copy of the template: Products");
	pg_assert_same(2, pg_menu_form_fields_row(null, null, null), 'nothing given: Pages, as before');
}

function test_menu_form_field_screens_use_it()
{
	$menu = pg_test_function_source('output_menu');

	pg_assert_contains('$active_menu = pg_menu_form_fields_row(', $menu, 'the form field screens ask the form they belong to');
	pg_assert_false(strpos($menu, "if (isset(\$_GET['product_id']) == true) {\n                \$active_menu = 5;") !== false, 'a product form no longer marks Forms');
}
