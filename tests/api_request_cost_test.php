<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what every Site API call pays before its route runs
 * (includes/api/auth.php, includes/api/log.php): the owner's permission
 * columns picked from the table's column list, read in one query, and the
 * application's last use stamped at most once a minute.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_ENTRY')) {
	define('PG_API_ENTRY', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/router.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/keys.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/auth.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/log.php');

// The rights beyond the three read by name, each once, plain names only.
function test_api_request_cost_permission_columns_pick()
{
	pg_assert_same(
		array('user_manage_emails', 'manage_erp', 'manage_workspace_board'),
		api_owner_permission_columns_pick(array(
			'user_id', 'user_username', 'user_manage_ecommerce', 'user_manage_contacts', 'user_manage_forms',
			'user_manage_emails', 'manage_erp', 'manage_workspace_board', 'manage_erp', 'Manage_X; DROP', 'user_role'
		))
	);

	pg_assert_same(array(), api_owner_permission_columns_pick(array()));
}

// The owner and its rights are read in one SELECT, not one query a column.
function test_api_request_cost_owner_read_once()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/owner.php');

	pg_assert_true(strpos($source, '$value = api_value("SELECT " . $column') === false, 'no query a column');
	pg_assert_true(strpos($source, "implode(', ', \$extra)") !== false, 'the columns join the owner SELECT');
}

// Stamped when the row carries no stamp, once a minute otherwise, and again
// when the stamp lies in the future (a clock that moved back).
function test_api_request_cost_last_used_due()
{
	$now = 1800000000;

	pg_assert_same(true, api_app_last_used_due(array('id' => 1), $now), 'no stamp read');
	pg_assert_same(true, api_app_last_used_due(null, $now), 'no application');
	pg_assert_same(false, api_app_last_used_due(array('last_used_timestamp' => $now - 5), $now), 'five seconds ago');
	pg_assert_same(false, api_app_last_used_due(array('last_used_timestamp' => (string) ($now - 59)), $now), 'a string from the row');
	pg_assert_same(true, api_app_last_used_due(array('last_used_timestamp' => $now - 60), $now), 'a minute ago');
	pg_assert_same(true, api_app_last_used_due(array('last_used_timestamp' => 0), $now), 'never used');
	pg_assert_same(true, api_app_last_used_due(array('last_used_timestamp' => $now + 30), $now), 'in the future');
}

// Both reads of the application carry the stamp, so the check can skip.
function test_api_request_cost_app_reads_carry_stamp()
{
	foreach (array('includes/api/auth.php', 'includes/api/devices.php') as $file) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);

		pg_assert_true(strpos($source, 'rate_limit_per_min, last_used_timestamp') !== false
			|| strpos($source, 'kind, last_used_timestamp') !== false, $file);
	}
}
