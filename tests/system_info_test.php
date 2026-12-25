<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the System Info page's gate and switch (includes/fn/system_info.php),
 * the database error page's pass/fail lines that replaced its PHP Check link,
 * and pi.php leaving the package.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_system_info_switch_value()
{
	pg_assert_true(pg_system_info_public_on('1'));
	pg_assert_true(pg_system_info_public_on(" 1\n"), 'surrounding space');
	pg_assert_false(pg_system_info_public_on(''), 'no row is off');
	pg_assert_false(pg_system_info_public_on('0'));
	pg_assert_false(pg_system_info_public_on('yes'), 'only the written value');
	pg_assert_false(pg_system_info_public_on(null), 'unreadable is off');
}

// Off, only a signed-in Administrator; on, everybody.
function test_system_info_gate()
{
	pg_assert_true(pg_system_info_open(false, 0), 'an Administrator');
	pg_assert_false(pg_system_info_open(false, 1), 'not a Designer');
	pg_assert_false(pg_system_info_open(false, 2), 'not a Manager');
	pg_assert_false(pg_system_info_open(false, 3), 'not a member');
	pg_assert_false(pg_system_info_open(false, null), 'nobody signed in');
	pg_assert_true(pg_system_info_open(true, null), 'on: a visitor');
	pg_assert_true(pg_system_info_open(true, 3), 'on: a member');
}

// With no database the row cannot be read, and the page counts as off.
function test_system_info_unreadable_setting_is_off()
{
	if (class_exists('db') && !empty(db::$con)) {
		return;
	}

	pg_assert_false(pg_system_info_public());
}

function test_system_info_page_checks_its_gate_first()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/si.php');
	$gate = strpos($source, 'if (!pg_system_info_public()) {');

	pg_assert_true($gate !== false, 'the gate');
	pg_assert_contains("validate_user()", $source, 'off: signed in');
	pg_assert_contains("pg_system_info_open(false, (int) \$user['role'])", $source, 'off: an Administrator');
	pg_assert_true($gate < strpos($source, 'phpinfo();'), 'before PHP\'s information');
	pg_assert_true($gate < strpos($source, 'output_header_secure('), 'before the page');
	pg_assert_contains('src="si.php?part=php"', file_get_contents(PG_FUNCTIONS_DIR . '/includes/templates/si.php'), 'the frame asks si.php');
}

function test_system_info_pi_php_left_the_package()
{
	pg_assert_false(file_exists(PG_FUNCTIONS_DIR . '/pi.php'), 'no pi.php');
	pg_assert_true(in_array('pi.php', pg_clean_up_file_list(), true), 'Clean Up removes one left behind');
	pg_assert_contains('upgrade_2026_11_0_pi_php_removed();', file_get_contents(PG_FUNCTIONS_DIR . '/includes/migrations/2026.11.0.php'), 'the upgrade removes it');

	$router = file_get_contents(PG_FUNCTIONS_DIR . '/router.php') . file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/not_installed.php');
	pg_assert_false(strpos($router, 'pi.php') !== false, 'the error page links no pi.php');
	pg_assert_contains('pg_system_info_error_checks(', $router, 'it lists the checks instead');
}

// The error page is shown to anybody: pass or fail, never a version or path.
function test_system_info_error_checks_pass_and_fail_only()
{
	$checks = pg_system_info_error_checks(array('php_version' => '8.3.6', 'mysqli' => true, 'config_read' => true, 'connected' => false, 'config_table' => null));

	pg_assert_same(array(
		array(lang('PHP version is supported'), true),
		array(lang('MySQL support in PHP'), true),
		array(lang('Configuration file read'), true),
		array(lang('Database server reached'), false),
	), $checks, 'no tables line without a connection');

	$checks = pg_system_info_error_checks(array('php_version' => '7.0.33', 'mysqli' => false, 'config_read' => false, 'connected' => true, 'config_table' => false));
	pg_assert_same(false, $checks[0][1], 'PHP below 7.1');
	pg_assert_same(array(lang('Software tables found'), false), $checks[4], 'connected, no config table');

	$html = pg_system_info_error_checks_html($checks);
	pg_assert_false(strpos($html, '7.0.33') !== false, 'no version printed');
	pg_assert_contains(h(lang('Failed')), $html);
	pg_assert_contains(h(lang('Passed')), $html);
	pg_assert_same('', pg_system_info_error_checks_html(array()), 'nothing to list');
}
