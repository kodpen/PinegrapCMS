<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for pg_backup_role_allowed() in includes/fn/backup.php: backups are
 * the Administrator's (role 0). The Backup Manager screen, the backup steps,
 * the File Manager's Backups browser and its download, and the menu rows that
 * lead to them all ask it, or the 'administrator' area that means the same.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/layout.php');
require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards.php');
require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/figures.php');
if (!defined('PG_SETTINGS_MENU')) {
	define('PG_SETTINGS_MENU', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/settings/registry.php');

// Role 0 only; the role arrives as an integer or as the database's string.
// Anything that is not a whole number is no role at all, not role 0.
function test_backup_administrator_only_role()
{
	pg_assert_true(pg_backup_role_allowed(0), 'administrator');
	pg_assert_true(pg_backup_role_allowed('0'), 'administrator, as the database gives it');
	pg_assert_false(pg_backup_role_allowed(1), 'designer');
	pg_assert_false(pg_backup_role_allowed(2), 'manager');
	pg_assert_false(pg_backup_role_allowed('2'), 'manager, as the database gives it');
	pg_assert_false(pg_backup_role_allowed(3), 'user');
	pg_assert_false(pg_backup_role_allowed(null), 'no role');
	pg_assert_false(pg_backup_role_allowed(''), 'empty');
	pg_assert_false(pg_backup_role_allowed(false), 'false');
	pg_assert_false(pg_backup_role_allowed(' 0'), 'not a whole number');
	pg_assert_false(pg_backup_role_allowed(array(0)), 'array');
}

// The menu rows: the File Manager's Backups entry in the main menu and the
// Backup Manager link of System tools are drawn for the Administrator only.
function test_backup_administrator_only_menu_rows()
{
	$keys = function ($rows) {
		return array_map(function ($row) {
			return $row['key'];
		}, $rows);
	};

	pg_assert_true(in_array('backups', $keys(pg_explorer_side_quick('files', 0, false)), true), 'administrator: Backups row');
	pg_assert_false(in_array('backups', $keys(pg_explorer_side_quick('files', 1, false)), true), 'designer: no Backups row');
	pg_assert_false(in_array('backups', $keys(pg_explorer_side_quick('files', 2, false)), true), 'manager: no Backups row');

	$urls = function ($groups) {
		$found = array();

		foreach ($groups as $group) {
			foreach ($group['items'] as $item) {
				$found[] = $item['url'];
			}
		}

		return $found;
	};

	pg_assert_true(in_array('backups.php', $urls(pg_settings_tool_groups(array('role' => 0))), true), 'administrator: Backup Manager tool');
	pg_assert_false(in_array('backups.php', $urls(pg_settings_tool_groups(array('role' => 1))), true), 'designer: no Backup Manager tool');
	pg_assert_false(in_array('backups.php', $urls(pg_settings_tool_groups(array('role' => 2))), true), 'manager: no Backup Manager tool');

	foreach (array(1, 2) as $role) {
		foreach (pg_settings_tool_groups(array('role' => $role)) as $group) {
			pg_assert_true(count($group['items']) > 0, 'role ' . $role . ': no empty tool group (' . $group['label'] . ')');
		}
	}

	pg_assert_true(pg_dashboard_v2_figure_gate('backups', array('id' => 1, 'role' => 0)), 'administrator: Back up shortcut');
	pg_assert_false(pg_dashboard_v2_figure_gate('backups', array('id' => 2, 'role' => 2)), 'manager: no Back up shortcut');
	pg_assert_same('backups', pg_dashboard_v2_shortcuts()['back_up']['gate'], 'Back up shortcut under the backups gate');
}

// The doors: each screen, action and handler asks for the Administrator.
function test_backup_administrator_only_doors()
{
	$read = function ($file) {
		return (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
	};

	pg_assert_contains("validate_area_access(\$user, 'administrator');", $read('backups.php'), 'Backup Manager screen');

	$software = $read('includes/panel/software.php');
	$start = strpos($software, 'function pg_panel_software_backup(');
	$end = strpos($software, "\nfunction ", $start + 1);
	pg_assert_contains("validate_area_access(\$user, 'administrator');", substr($software, $start, $end - $start), 'software_backup action');

	$handlers = $read('includes/explorer/handle_backups.php');
	pg_assert_false(strpos($handlers, "\$user['role'] > 2") !== false, 'no backup handler lets a manager in');
	pg_assert_same(6, substr_count($handlers, "if (!pg_backup_role_allowed(\$user['role'])) {"), 'every backup handler asks the rule');

	$archives = $read('includes/explorer/archives.php');
	$start = strpos($archives, 'function pg_explorer_backup_root(');
	$end = strpos($archives, "\nfunction ", $start + 1);
	pg_assert_contains("pg_backup_role_allowed(USER_ROLE)", substr($archives, $start, $end - $start), 'the backup directory resolves for the administrator only');

	// The File Manager screen: its Backups rows, its ?view=backups start and
	// its ?backup_download= download all ask the rule.
	$folders = $read('view_folders.php');
	pg_assert_contains("\$explorer_backups = pg_backup_role_allowed(\$user['role']);", $folders, 'File Manager: the rule');
	$start = strpos($folders, "if (isset(\$_GET['backup_download'])) {");
	$end = strpos($folders, 'validate_token_field();', $start);
	pg_assert_contains('if (!$explorer_backups) {', substr($folders, $start, $end - $start), 'File Manager: the download asks the rule before anything else');
	pg_assert_false(strpos(substr($folders, $start, $end - $start), "'manager'") !== false, 'File Manager: no manager gate on the download');
	pg_assert_contains("(\$_GET['view'] == 'backups') && \$explorer_backups)", $folders, 'File Manager: the Backups start');

	foreach (array('id="backups_menu_item"', 'id="backups_quick"') as $row) {
		$at = strpos($folders, $row);
		$gate = strrpos(substr($folders, 0, $at), '<?php if (');
		pg_assert_same('<?php if ($explorer_backups) { ?>', substr($folders, $gate, strlen('<?php if ($explorer_backups) { ?>')), 'File Manager: ' . $row . ' drawn under the rule');
	}
}
