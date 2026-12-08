<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Workspace team: a disabled account is not in it, and a department's
 * save and its row in Team and working hours touch only the people in the
 * team, so somebody taken out of it keeps their departments for their return.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('WS_DAY_MINUTES')) {
	define('WS_DAY_MINUTES', 480);
}

if (!defined('WS_WORKDAYS')) {
	define('WS_WORKDAYS', 31);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/team_settings.php');

function test_workspace_team_people_disabled_out()
{
	pg_assert_contains('u.user_disabled_at = 0', ws_team_condition(true), 'enabled accounts only');
	pg_assert_contains('(u.user_role < 3) OR (u.manage_workspace = 1)', ws_team_condition(true), 'staff and the right holders');
	pg_assert_false(strpos(ws_team_condition(false), 'user_disabled_at'), 'no column before its step');
	pg_assert_contains('u.user_disabled_at = 0', ws_settings_candidates_condition(true), 'Team members lists no disabled account');
	pg_assert_false(strpos(ws_settings_candidates_condition(true), 'excluded'), 'the ones taken out are still listed');
}

function test_workspace_team_people_department_replaced_rows()
{
	pg_assert_same("department_id = '7' AND user_id IN (3,5)", ws_settings_department_replaced_where(7, array(3, '5', 3)), 'the team\'s rows');
	pg_assert_same('', ws_settings_department_replaced_where(7, array()), 'nobody in the team: nothing replaced');
}

function test_workspace_team_people_department_row()
{
	$department = array('members' => array(3, 9, 5), 'leads' => array(9, 5));
	$part = ws_settings_department_in_team($department, array(3, 5));

	pg_assert_same(array(3, 5), $part['members'], 'the one taken out is left out');
	pg_assert_same(array(5), $part['leads'], 'a lead taken out is not named');

	$html = ws_settings_department_row_html(array('name' => 'Sales', 'color' => '#112233', 'archived' => false) + $department, array(3 => array('name' => 'Ada'), 5 => array('name' => 'Bo')), null, '');

	pg_assert_contains(lang(array('string' => '{var:1} people', 'vars' => 2)), $html, 'the drawer\'s two ticked people');
	pg_assert_contains(lang(array('string' => 'Lead: {var:1}', 'vars' => 'Bo')), $html, 'the lead in the team');
}
