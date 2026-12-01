<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The installer's five steps (install/index.php): Language, Database,
 * Administrator, Design, Summary; a backup chosen on the first step skips
 * the Design step; no starter folder name and no "What is new" card on a
 * new installation.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function installer_five_steps_source()
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/install/index.php');
}

function test_installer_five_steps_rail_order()
{
	$php = installer_five_steps_source();

	$order = array();

	foreach (array('Language', 'Database', 'Administrator', 'Design', 'Summary') as $number => $title) {
		$at = strpos($php, '<button type="button" class="pg-install-step" data-step="' . ($number + 1) . '"');
		pg_assert_true($at !== false, 'rail step ' . ($number + 1));
		pg_assert_contains("lang('" . $title . "')", substr($php, $at, 220), 'rail step ' . ($number + 1) . ' is ' . $title);
		$order[] = $at;
	}

	pg_assert_same($order, array_values(array_unique($order)), 'five distinct steps');
	pg_assert_true(strpos($php, 'data-step="6"') === false, 'no sixth step');
	pg_assert_contains('<li class="stepper-item" id="pg_rail_design">', $php, 'the Design step can be hidden from the rail');

	$panels = array();

	for ($panel = 1; $panel <= 5; $panel++) {
		$panels[] = strpos($php, 'data-panel="' . $panel . '">');
	}

	$sorted = $panels;
	sort($sorted);
	pg_assert_same($sorted, $panels, 'the panels stand in step order, also without a script');
	pg_assert_true(strpos($php, 'data-panel="6"') === false, 'no sixth panel');
}

function test_installer_five_steps_language_first()
{
	$php = installer_five_steps_source();

	$language = strpos($php, 'data-panel="1">');
	$database = strpos($php, 'data-panel="2">');
	$first = substr($php, $language, $database - $language);

	pg_assert_contains("'name' => 'default_software_language'", $first, 'the language is asked on the first step');
	pg_assert_contains('$output_starter_sites . $output_backup_source . $output_upload_source', $first, 'a new site or a backup on the same step');
	pg_assert_contains("lang('A new site')", $php);
	pg_assert_true(strpos($php, "' starter site', 'vars'") === false, 'no card per starter site');
	pg_assert_true(strpos($php, '<span class="font-monospace">\' . h($starter_site[\'folder\'])') === false, 'no starter folder name is shown');
	pg_assert_contains("pg_install_starter_for_language((string) \$liveform->get_field_value('default_software_language')", $php, 'the language chooses the starter on the server');
	pg_assert_contains('$("#default_software_language").on("change", pg_install_update_new_site);', $php, 'and in the browser');
}

function test_installer_five_steps_backup_skips_design()
{
	$php = installer_five_steps_source();

	pg_assert_contains('return pg_install_source_is_starter() ? [1, 2, 3, 4, 5] : [1, 2, 3, 5];', $php, 'a backup never sees the Design step');
	pg_assert_contains('if (steps.indexOf(step) < 0) { step = (step > pg_install_step) ? step + 1 : step - 1; }', $php, 'Continue and Back step over it');
	pg_assert_contains('$("#pg_rail_design").toggleClass("d-none", steps.indexOf(pg_install_design_step) < 0);', $php, 'and the rail does not show it');
	pg_assert_contains('<span id="pg_step_total">5</span>', $php, 'the count follows the steps walked');
}

function test_installer_five_steps_summary_and_side()
{
	$php = installer_five_steps_source();

	pg_assert_true(strpos($php, 'id="pg_review_folder"') === false, 'the summary names no folder');

	foreach (array('pg_review_language', 'pg_review_database', 'pg_review_admin', 'pg_review_design') as $row) {
		pg_assert_contains('id="' . $row . '"', $php, $row);
	}

	pg_assert_true(strpos($php, "lang('What is new in this version')") === false, 'no "What is new" card on a new installation');
	pg_assert_contains("<aside class=\"pg-side\">' . \$output_upgrade_changelog . '</aside>", $php, 'the upgrade screen keeps its own');
}
