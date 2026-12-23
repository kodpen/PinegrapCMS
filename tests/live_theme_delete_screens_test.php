<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that the screens and requests outside the File Manager refuse to
 * delete the site's live theme too: Edit Theme, All Design Files, the older
 * panel requests, the design clean-up, a trial design's take-back, the
 * external API's file delete and a file delete proposed in the Workspace.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The part of a source file between two markers.
function live_theme_screens_source($file, $from, $to)
{
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file));
	$start = strpos($source, $from);
	pg_assert_true($start !== false, $file . ': ' . $from . ' found');
	$end = strpos($source, $to, $start);
	pg_assert_true($end !== false, $file . ': ' . $to . ' found');

	return substr($source, $start, $end - $start);
}

// The refusal is asked with both activation columns read, with the file that
// defines it loaded, and before anything of the theme goes.
function live_theme_screens_asks_first($code, $writes, $label)
{
	$asked = strpos($code, 'pg_recycle_live_theme_refusal(');
	pg_assert_true($asked !== false, $label . ': asks');

	$loaded = strpos($code, "/view_folder_and_files_f.php'");
	pg_assert_true(($loaded !== false) && ($loaded < $asked), $label . ': the check is loaded');

	foreach (array('activated_desktop_theme', 'activated_mobile_theme') as $column) {
		$read = strpos($code, $column);
		pg_assert_true(($read !== false) && ($read < $asked), $label . ': reads ' . $column);
	}

	foreach ($writes as $write) {
		$at = strpos($code, $write);
		pg_assert_true($at !== false, $label . ': ' . $write . ' found');
		pg_assert_true($asked < $at, $label . ': asked before ' . $write);
	}
}

function test_live_theme_screens_edit_theme()
{
	$code = live_theme_screens_source('edit_theme_file.php', "if (!empty(\$_POST['delete'])) {", '// else then the file was selected to be saved');
	live_theme_screens_asks_first($code, array('DELETE FROM files', 'DELETE FROM system_theme_css_rules', '@unlink('), 'Edit Theme');

	$refused = live_theme_screens_source('edit_theme_file.php', "if (\$live_theme_refusal !== '') {", 'exit();');
	pg_assert_contains('$liveform->add_error(h($live_theme_refusal));', $refused, 'the reason is shown');
	pg_assert_contains('/edit_theme_file.php?id=', $refused, 'back on the theme');
}

// Only the live theme stays: the loop goes on to the next file.
function test_live_theme_screens_all_design_files()
{
	$code = live_theme_screens_source('edit_files.php', "case 'delete':", '// If there is a send to value');
	live_theme_screens_asks_first($code, array('DELETE FROM files', 'DELETE FROM system_theme_css_rules', '@unlink('), 'All Design Files');
	pg_assert_true(strpos($code, 'You do not have access to delete the files') < strpos($code, 'pg_recycle_live_theme_refusal('), 'the access check stays first');

	$refused = live_theme_screens_source('edit_files.php', "if (\$live_theme_refusal !== '') {", '}');
	pg_assert_contains('h($live_theme_refusal)', $refused, 'named among the errors');
	pg_assert_contains('continue;', $refused, 'the others are deleted');
}

function test_live_theme_screens_panel_requests()
{
	$code = live_theme_screens_source('includes/panel/designer.php', "// DELETE — destructive", "case 'save':");
	live_theme_screens_asks_first($code, array('@unlink(', 'DELETE FROM files'), 'designer_file delete');

	$code = live_theme_screens_source('includes/panel/explorer.php', "case 'delete_file':", "case 'get_folder_id':");
	live_theme_screens_asks_first($code, array('DELETE FROM files', '@unlink('), 'delete_file');
}

// A design file that is no classic theme can be opened in Edit Theme by its
// id and activated there, so the clean-up's list may hold a live one.
function test_live_theme_screens_design_cleanup()
{
	$code = live_theme_screens_source('includes/fn/design_cleanup_remove.php', 'function pg_cleanup_bin_file(', "\n}\n");
	live_theme_screens_asks_first($code, array('UPDATE files'), 'Clean Up Design');
}

// A trial design's copy of the theme is listed in All Themes and can be
// activated; it stays when the trial is taken back.
function test_live_theme_screens_trial_design()
{
	$code = live_theme_screens_source('includes/fn/legacy_bootstrap_trial.php', 'function pg_lbs_trial_take_back(', "\n}\n");
	live_theme_screens_asks_first($code, array('pg_delete_file_record('), 'trial design');
}

// The external API answers the reason before its rehearsal stop, so a dry
// run meets the same refusal.
function test_live_theme_screens_external_api()
{
	$code = live_theme_screens_source('includes/api/resources/files.php', 'function api_files_delete(', "\n}\n");
	live_theme_screens_asks_first($code, array("api_dry_run_stop('recycled'", 'pg_recycle_folder_id(true', 'UPDATE files'), 'External API');
	pg_assert_true(strpos($code, 'cannot edit this folder') < strpos($code, 'pg_recycle_live_theme_refusal('), 'the access check stays first');
	pg_assert_contains("api_fail(409, 'live_theme', \$live_theme_refusal);", $code, 'the reason is the message');
}

// A proposed file delete is refused when it is proposed, applied and run in
// bulk: each of them asks ws_change_delete_blocked() with the whole row.
function test_live_theme_screens_workspace_change()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/changes.php');

	$row = array('id' => 5, 'name' => 'site.css', 'folder' => 3, 'activated_desktop_theme' => '1', 'activated_mobile_theme' => '0');
	$reason = ws_change_delete_blocked('file', $row);
	pg_assert_contains('site.css', $reason, 'desktop');
	pg_assert_same(pg_recycle_live_theme_refusal($row), $reason, 'the words of the File Manager');

	$mobile = array('activated_desktop_theme' => '0', 'activated_mobile_theme' => '1') + $row;
	pg_assert_contains('site.css', ws_change_delete_blocked('file', $mobile), 'mobile');

	$other = array('activated_desktop_theme' => '0', 'activated_mobile_theme' => '0') + $row;
	pg_assert_same('', ws_change_delete_blocked('file', $other), 'a theme that is not live');
}
