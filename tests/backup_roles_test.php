<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the backup roles in includes/fn/backup.php: the Designer and the
 * Administrator see, take and download backups (pg_backup_role_allowed());
 * only the Administrator changes a backup or restores one
 * (pg_backup_change_role_allowed()); a Manager sees none of it. The screens,
 * actions, handlers and menu rows that lead to backups ask these rules.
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
require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/layout.php');
require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards.php');
require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/figures.php');
if (!defined('PG_SETTINGS_MENU')) {
	define('PG_SETTINGS_MENU', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/settings/registry.php');

// See, take and download: roles 0 and 1. Change and restore: role 0. The
// role arrives as an integer or as the database's string; anything that is
// not a whole number is no role at all.
function test_backup_roles_rules()
{
	pg_assert_true(pg_backup_role_allowed(0), 'administrator sees');
	pg_assert_true(pg_backup_role_allowed('0'), 'administrator, as the database gives it');
	pg_assert_true(pg_backup_role_allowed(1), 'designer sees');
	pg_assert_true(pg_backup_role_allowed('1'), 'designer, as the database gives it');
	pg_assert_false(pg_backup_role_allowed(2), 'manager');
	pg_assert_false(pg_backup_role_allowed('2'), 'manager, as the database gives it');
	pg_assert_false(pg_backup_role_allowed(3), 'user');
	pg_assert_false(pg_backup_role_allowed(-1), 'negative');
	pg_assert_false(pg_backup_role_allowed(null), 'no role');
	pg_assert_false(pg_backup_role_allowed(''), 'empty');
	pg_assert_false(pg_backup_role_allowed(false), 'false');
	pg_assert_false(pg_backup_role_allowed(' 1'), 'not a whole number');
	pg_assert_false(pg_backup_role_allowed(array(0)), 'array');

	pg_assert_true(pg_backup_change_role_allowed(0), 'administrator changes');
	pg_assert_true(pg_backup_change_role_allowed('0'), 'administrator, as the database gives it');
	pg_assert_false(pg_backup_change_role_allowed(1), 'designer does not change');
	pg_assert_false(pg_backup_change_role_allowed('1'), 'designer, as the database gives it');
	pg_assert_false(pg_backup_change_role_allowed(2), 'manager');
	pg_assert_false(pg_backup_change_role_allowed(null), 'no role');
	pg_assert_false(pg_backup_change_role_allowed(''), 'empty');
	pg_assert_false(pg_backup_change_role_allowed(' 0'), 'not a whole number');
}

// The menu rows: the File Manager's Backups entry in the main menu and the
// Backup Manager link of System tools are drawn for the Designer and the
// Administrator.
function test_backup_roles_menu_rows()
{
	$keys = function ($rows) {
		return array_map(function ($row) {
			return $row['key'];
		}, $rows);
	};

	pg_assert_true(in_array('backups', $keys(pg_explorer_side_quick('files', 0, false)), true), 'administrator: Backups row');
	pg_assert_true(in_array('backups', $keys(pg_explorer_side_quick('files', 1, false)), true), 'designer: Backups row');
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
	pg_assert_true(in_array('backups.php', $urls(pg_settings_tool_groups(array('role' => 1))), true), 'designer: Backup Manager tool');
	pg_assert_false(in_array('backups.php', $urls(pg_settings_tool_groups(array('role' => 2))), true), 'manager: no Backup Manager tool');

	foreach (array(2) as $role) {
		foreach (pg_settings_tool_groups(array('role' => $role)) as $group) {
			pg_assert_true(count($group['items']) > 0, 'role ' . $role . ': no empty tool group (' . $group['label'] . ')');
		}
	}

	pg_assert_true(pg_dashboard_v2_figure_gate('backups', array('id' => 1, 'role' => 0)), 'administrator: Back up shortcut');
	pg_assert_true(pg_dashboard_v2_figure_gate('backups', array('id' => 3, 'role' => 1)), 'designer: Back up shortcut');
	pg_assert_false(pg_dashboard_v2_figure_gate('backups', array('id' => 2, 'role' => 2)), 'manager: no Back up shortcut');
	pg_assert_same('backups', pg_dashboard_v2_shortcuts()['back_up']['gate'], 'Back up shortcut under the backups gate');
}

// The doors: each screen and action that shows, takes or sends a backup asks
// pg_backup_role_allowed() (pg_backup_validate_access()); each handler that
// changes one asks pg_backup_change_role_allowed().
function test_backup_roles_doors()
{
	$read = function ($file) {
		return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
	};

	$manager = $read('backups.php');
	pg_assert_contains('pg_backup_validate_access($user);', $manager, 'Backup Manager screen');
	pg_assert_false(strpos($manager, "validate_area_access(\$user, 'administrator')") !== false, 'Backup Manager: no administrator-only door');
	pg_assert_contains("isset(\$_POST['delete_selected']) && \$backup_can_change", $manager, 'Backup Manager: delete for the administrator');
	pg_assert_contains('$backup_can_change = pg_backup_change_role_allowed($user[\'role\']);', $manager, 'Backup Manager: the change rule');

	$software = $read('includes/panel/software.php');
	$start = strpos($software, 'function pg_panel_software_backup(');
	$end = strpos($software, "\nfunction ", $start + 1);
	pg_assert_contains('pg_backup_validate_access($user);', substr($software, $start, $end - $start), 'software_backup action');

	$handlers = $read('includes/explorer/handle_backups.php');
	pg_assert_false(strpos($handlers, "\$user['role'] > 2") !== false, 'no backup handler lets a manager in');
	pg_assert_same(1, substr_count($handlers, "if (!pg_backup_role_allowed(\$user['role'])) {"), 'the list asks the see rule');
	pg_assert_same(5, substr_count($handlers, "if (!pg_backup_change_role_allowed(\$user['role'])) {"), 'every changing handler asks the change rule');
	$start = strpos($handlers, 'function pg_explorer_handle_backups_list(');
	$end = strpos($handlers, "\nfunction ", $start + 1);
	pg_assert_contains("pg_backup_role_allowed(\$user['role'])", substr($handlers, $start, $end - $start), 'the list');
	foreach (array('pg_explorer_handle_backup_chmod(', 'pg_explorer_handle_backup_extract(', 'pg_explorer_handle_backup_upload(', 'pg_explorer_handle_backup_rename_copy_delete(', 'pg_explorer_handle_backup_zip(') as $handler) {
		$start = strpos($handlers, 'function ' . $handler);
		pg_assert_true($start !== false, $handler . ' exists');
		$end = strpos($handlers, "\nfunction ", $start + 1);
		pg_assert_contains("pg_backup_change_role_allowed(\$user['role'])", substr($handlers, $start, ($end === false ? strlen($handlers) : $end) - $start), $handler . ' asks the change rule');
	}

	$archives = $read('includes/explorer/archives.php');
	$start = strpos($archives, 'function pg_explorer_backup_root(');
	$end = strpos($archives, "\nfunction ", $start + 1);
	pg_assert_contains("pg_backup_role_allowed(USER_ROLE)", substr($archives, $start, $end - $start), 'the backup directory resolves for the roles that see backups');

	// The File Manager screen: its Backups rows, its ?view=backups start and
	// its ?backup_download= download ask the see rule; its changing actions
	// are offered under the change rule.
	$folders = $read('view_folders.php');
	pg_assert_contains("\$explorer_backups = pg_backup_role_allowed(\$user['role']);", $folders, 'File Manager: the rule');
	$start = strpos($folders, "if (isset(\$_GET['backup_download'])) {");
	$end = strpos($folders, 'validate_token_field();', $start);
	pg_assert_contains('pg_backup_validate_access($user);', substr($folders, $start, $end - $start), 'File Manager: the download asks the rule before anything else');
	pg_assert_false(strpos(substr($folders, $start, $end - $start), "'manager'") !== false, 'File Manager: no manager gate on the download');
	pg_assert_contains("(\$_GET['view'] == 'backups') && \$explorer_backups)", $folders, 'File Manager: the Backups start');
	pg_assert_contains("var canChangeBackups = <?php echo pg_backup_change_role_allowed(\$user['role']) ? 'true' : 'false'; ?>;", $folders, 'File Manager: the change rule reaches the script');

	foreach (array('id="backups_menu_item"', 'id="backups_quick"') as $row) {
		$at = strpos($folders, $row);
		$gate = strrpos(substr($folders, 0, $at), '<?php if (');
		pg_assert_same('<?php if ($explorer_backups) { ?>', substr($folders, $gate, strlen('<?php if ($explorer_backups) { ?>')), 'File Manager: ' . $row . ' drawn under the rule');
	}
}
