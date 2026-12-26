<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the lines that lead from a settings card to the place a setting
 * is kept (includes/fn/settings_home_lines.php): who sees each link, that a
 * person who may not open the place sees none, where the links land, and
 * that every card named carries its line.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/settings_home_lines.php');

function test_settings_home_lines_period_lock_asks_the_erp_settings_right()
{
	$on = array('erp' => true);

	pg_assert_true(pg_settings_home_open('period_lock', array('role' => 2), $on));
	pg_assert_false(pg_settings_home_open('period_lock', array('role' => 0), array('erp' => false)), 'the ERP is off');
	pg_assert_true(pg_settings_home_open('period_lock', array('role' => 3, 'manage_erp' => 1, 'manage_erp_settings' => 1), $on));
	pg_assert_false(pg_settings_home_open('period_lock', array('role' => 3, 'manage_erp' => 1), $on));
	pg_assert_false(pg_settings_home_open('period_lock', array('role' => 3, 'manage_erp' => 1, 'manage_erp_settings' => 1, 'manage_erp_readonly' => 1), $on), 'the accountant only reads');
}

function test_settings_home_lines_cost_rates_need_the_erp_and_its_tables()
{
	pg_assert_true(pg_settings_home_open('cost_rates', array('role' => 2), array('erp' => true, 'order_profit' => true)));
	pg_assert_false(pg_settings_home_open('cost_rates', array('role' => 2), array('erp' => true, 'order_profit' => false)));
	pg_assert_false(pg_settings_home_open('cost_rates', array('role' => 2), array('erp' => false, 'order_profit' => true)));
	pg_assert_false(pg_settings_home_open('cost_rates', array('role' => 3), array('erp' => true, 'order_profit' => true)));
}

function test_settings_home_lines_browser_origins_are_not_a_managers()
{
	pg_assert_true(pg_settings_home_open('browser_origins', array('role' => 0), array()));
	pg_assert_true(pg_settings_home_open('browser_origins', array('role' => 1), array()));
	pg_assert_false(pg_settings_home_open('browser_origins', array('role' => 2), array()));
}

function test_settings_home_lines_no_person_or_place_opens_nothing()
{
	pg_assert_false(pg_settings_home_open('browser_origins', array(), array()));
	pg_assert_false(pg_settings_home_open('browser_origins', null, array()));
	pg_assert_false(pg_settings_home_open('nowhere', array('role' => 0), array()));
}

function test_settings_home_lines_refused_person_sees_no_line()
{
	pg_assert_same('', pg_settings_calendar_line(array('role' => 2), 'list', array('calendar' => false)));
	pg_assert_same('', pg_settings_calendar_line(array('role' => 2), 'check', array('calendar' => false)));
	pg_assert_same('', pg_settings_home_line('browser_origins', 'Under {link}.', 'Origins', array('role' => 2), array()));
}

function test_settings_home_lines_line_carries_the_link()
{
	$line = pg_settings_home_line('browser_origins', 'A & {link}.', 'B <c>', array('role' => 0), array());

	pg_assert_contains('A &amp; <a href="api_settings.php#api_cors">B &lt;c&gt;</a>.', $line);

	$line = pg_settings_calendar_line(array('role' => 2), 'list', array('calendar' => true));

	pg_assert_contains('settings_workspace_team.php#pgset-ws-calendar"', $line);
	pg_assert_false(strpos($line, '{link}'));
}

// The anchors are ids the places draw.
function test_settings_home_lines_anchors_are_drawn()
{
	$accountant = pg_test_read_source(PG_FUNCTIONS_DIR . '/erp_accountant.php');

	// The row is named in the address and the screen opens it.
	pg_assert_same('erp_accountant.php?tab=settings&row=lock#lock_date', pg_settings_home_url('period_lock'));
	pg_assert_contains("(\$_GET['row'] ?? '') === 'lock'", $accountant);
	pg_assert_contains('id="lock_date"', $accountant);
	pg_assert_contains('id="erp_profitability_settings"', pg_test_read_source(PG_FUNCTIONS_DIR . '/erp_profitability.php'));
	pg_assert_contains('id="api_cors"', pg_test_read_source(PG_FUNCTIONS_DIR . '/api_settings.php'));
	pg_assert_contains('id="pgset-ws-calendar"', pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/settings/workspace_team.php'));
}

function test_settings_home_lines_every_card_carries_its_line()
{
	$cards = array(
		'includes/settings/accounting.php' => array("pg_settings_home_line('period_lock'", "pg_settings_home_line('cost_rates'"),
		'includes/settings/api.php' => array("pg_settings_home_line('browser_origins'"),
		'includes/settings/bookings.php' => array("pg_settings_home_open('working_calendar'"),
		'edit_queue_place.php' => array('pg_settings_calendar_line($user)'),
		'add_shipping_method.php' => array('pg_settings_calendar_line($user)'),
		'edit_shipping_method.php' => array('pg_settings_calendar_line($user)'),
		'includes/fn/customer_rhythm_report.php' => array('pg_settings_calendar_line($user)'),
		'view_delivery_problems.php' => array("pg_settings_calendar_line(\$user, 'check')"),
	);

	foreach ($cards as $file => $needles) {
		$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);

		foreach ($needles as $needle) {
			pg_assert_contains($needle, $source, $file);
		}
	}
}
