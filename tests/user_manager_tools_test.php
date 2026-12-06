<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the gate of the manager tools that sign nobody in (the audit
 * buttons, the search index run, the Search and audits JSON calls): a
 * manager or above whose account is not disabled.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// An account disabled while its session is open is refused, whatever its role.
function test_user_row_runs_manager_tools()
{
	pg_assert_same(true, pg_user_row_runs_manager_tools(array('user_role' => '0')), 'administrator before the column');
	pg_assert_same(true, pg_user_row_runs_manager_tools(array('user_role' => '1', 'user_disabled_at' => '0')), 'designer');
	pg_assert_same(true, pg_user_row_runs_manager_tools(array('user_role' => '2', 'user_disabled_at' => '0')), 'manager');
	pg_assert_same(false, pg_user_row_runs_manager_tools(array('user_role' => '3', 'user_disabled_at' => '0')), 'user');
	pg_assert_same(false, pg_user_row_runs_manager_tools(array('user_role' => '2', 'user_disabled_at' => '1764000000')), 'disabled manager');
	pg_assert_same(false, pg_user_row_runs_manager_tools(array('user_role' => '0', 'user_disabled_at' => '1764000000')), 'disabled administrator');
	pg_assert_same(false, pg_user_row_runs_manager_tools(null), 'deleted account');
	pg_assert_same(false, pg_user_row_runs_manager_tools(array()), 'row without a role');
}

// Both scripts ask the shared gate, not a role-only lookup.
function test_manager_tool_scripts_ask_disabled_gate()
{
	foreach (array('audit_run.php', 'update_search_index.php') as $file) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);

		pg_assert_same(true, strpos($source, 'pg_user_row_runs_manager_tools(pg_session_manager_row(') !== false, $file . ' asks the gate');
		pg_assert_same(false, strpos($source, "AND (user_role < '3')") !== false, $file . ' has no role-only lookup');
	}
}
