<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Source pins for Software Updater, Repair Software and Backup Manager:
 * every update step ends with a message when its request fails, step text
 * sits below the progress bar, icon ligatures stay out of accessible names,
 * Return in Backup Name starts the backup and buttons keep their labels.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function update_screen_names_source($path)
{
	return (string) file_get_contents(dirname(__DIR__) . '/pinegrap/' . $path);
}

function test_update_screen_steps_each_have_an_error_path()
{
	$source = update_screen_names_source('software_update.php');
	$runner = pg_update_steps_script();

	pg_assert_contains('window.pgUpdateRunSteps({', $source, 'update runs the shared steps');
	pg_assert_contains('function fail(message)', $runner, 'runner fail()');
	pg_assert_contains('function run(index, run_id)', $runner, 'runner run()');
	foreach (array('check', 'download', 'backup', 'replace') as $step) {
		pg_assert_contains('{ step: "' . $step . '"', $source, 'update step ' . $step);
	}
	pg_assert_same(1, substr_count($runner, 'action: "software_update"'), 'one request for every step');
	pg_assert_same(1, substr_count($runner, 'error: function(xhr)'), 'the one request has an error path');
}

function test_update_screen_button_keeps_label_and_icon()
{
	$source = update_screen_names_source('software_update.php');

	pg_assert_false(strpos($source, 'update_btn.html(') !== false, 'update button markup not replaced');
	pg_assert_false(strpos($source, 'update_btn.text(') !== false, 'update button label not replaced');
	pg_assert_false(strpos($source, 'Retry Update') !== false, 'no Retry Update label');
	pg_assert_contains('options.button.prop("disabled", false)', pg_update_steps_script(), 'update button enabled again');

	$repair = update_screen_names_source('software_repair.php');
	pg_assert_false(strpos($repair, "lang('Repairing')") !== false, 'repair label kept while it works');
	pg_assert_false(strpos($repair, 'repair_label.text(') !== false, 'repair label never replaced');

	$update_fn = update_screen_names_source('includes/fn/update.php');
	pg_assert_false(strpos($update_fn, 'data-busy-label') !== false, 'permissions button label kept');
}

function test_update_screen_step_text_below_the_bar()
{
	foreach (array('software_update.php', 'software_repair.php') as $path) {
		$source = update_screen_names_source($path);

		pg_assert_false(
			(bool) preg_match('/class="progress-bar[^"]*"[^>]*>\s*<span class="logbox/', $source),
			$path . ' log text outside the bar'
		);
		pg_assert_true(
			(bool) preg_match('/<div class="logbox[^"]*" role="status"><\/div>/', $source),
			$path . ' log line is a status'
		);
		pg_assert_contains('pg_update_steps_script()', $source, $path . ' loads the shared runner');
	}

	pg_assert_contains('.attr("aria-valuenow", ', pg_update_steps_script(), 'aria-valuenow follows the width');

	$backend = update_screen_names_source('assets/js/backend.src.js');
	pg_assert_contains('Progress.attr("style", "width: " + percent + "%").attr("aria-valuenow", percent)', $backend, 'backup bar value');
	pg_assert_contains('<div class="logbox form-text" role="status"></div>', update_screen_names_source('backups.php'), 'backup log line is a status');
}

function test_update_screen_icons_hidden()
{
	$source = update_screen_names_source('software_update.php');

	pg_assert_false(strpos($source, 'material-icons') !== false, 'no Material Icons ligatures');
	foreach (array('bi-cloud-arrow-down', 'bi-arrow-right', 'bi-arrow-repeat') as $icon) {
		pg_assert_true(
			(bool) preg_match('/<i class="bi ' . $icon . '[^"]*" aria-hidden="true"><\/i>/', $source),
			$icon . ' icon aria-hidden'
		);
	}
	pg_assert_contains('id="update" class="btn btn-solid theme-primary"', $source, 'Update is the primary button');
	pg_assert_false(strpos($source, 'fg-primary fw-bold h2 fg-success') !== false, 'one colour on the new version');
}

function test_backup_name_return_starts_the_backup()
{
	$source = update_screen_names_source('backups.php');

	pg_assert_false(strpos($source, 'addEventListener("keyup"') !== false, 'no keyup Return handler');
	pg_assert_contains('addEventListener("keydown"', $source, 'Return caught on keydown');
	pg_assert_contains('event.isComposing', $source, 'composition left alone');

	$backend = update_screen_names_source('assets/js/backend.src.js');
	pg_assert_false(strpos($backend, '$("#backup_folder_name").on("keyup"') !== false, 'no second Return handler');
	pg_assert_false(strpos($backend, '"Unexpected error"') !== false, 'error text translated');
	pg_assert_false(strpos($backend, 'lang("Backing up")') !== false, 'backup label kept while it works');
	pg_assert_false(strpos($backend, 'lang("Retry Backup")') !== false, 'no Retry Backup label');
}

function test_backup_rows_name_their_backup_and_times_follow_the_user()
{
	$source = update_screen_names_source('backups.php');

	pg_assert_contains("'string' => 'Download {var:1}'", $source, 'download button named by backup');
	pg_assert_contains("'string' => 'Delete {var:1}'", $source, 'delete button named by backup');
	pg_assert_true(
		(bool) preg_match('/<i class="bi bi-download" aria-hidden="true"><\/i>/', $source),
		'download icon hidden'
	);

	foreach (array('backups.php', 'software_repair.php') as $path) {
		pg_assert_false(strpos(update_screen_names_source($path), "date('d.m.Y H:i'") !== false, $path . ' no fixed time format');
	}
}

// A backup's kind and the Incomplete mark stand before its name: the list
// cuts a long name with an ellipsis at the cell's width, and what followed
// the name went with it, so an incomplete backup showed no reason for its
// missing Download button.
function test_backup_row_badges_come_before_the_name()
{
	$source = update_screen_names_source('backups.php');
	$cell = substr($source, strpos($source, "'name' => pg_list_cell_export(pg_list_cell("));
	$cell = substr($cell, 0, strpos($cell, "'last_modified' =>"));

	pg_assert_true(strpos($cell, "lang('Incomplete')") !== false, 'the cell carries the mark');
	pg_assert_true(strpos($cell, "lang('Incomplete')") < strpos($cell, 'h($backup_folder)'), 'Incomplete before the name');
	pg_assert_true(strpos($cell, "lang('Archive')") < strpos($cell, 'h($backup_folder)'), 'kind before the name');
}

// "There is no update available." and the Update Channel card name the
// installed version with its beta build, so a look tells which build runs.
function test_update_screens_name_the_installed_build()
{
	pg_assert_contains("lang(array('string' => 'There is no update available. Installed version: {var:1}', 'vars' => array(h(\$old_version))))", update_screen_names_source('software_update.php'));
	pg_assert_contains("\$old_version = pg_update_version_label(VERSION, pg_update_build_read()['build']);", update_screen_names_source('software_update.php'));
	pg_assert_contains("'Installed version: {var:1}', 'vars' => array(pg_update_version_label(VERSION, pg_update_build_read()['build']))", update_screen_names_source('includes/settings/maintenance.php'));
	pg_assert_same('2026.11.0 (bbd8a88.202612181245)', pg_update_version_label('2026.11.0', 'bbd8a88.202612181245'));
}
