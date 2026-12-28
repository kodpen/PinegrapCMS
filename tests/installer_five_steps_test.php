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

require_once PG_FUNCTIONS_DIR . '/includes/install/frame.php';
require_once PG_FUNCTIONS_DIR . '/includes/install/summary.php';

function installer_five_steps_source()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/install/index.php');

	foreach (glob(PG_FUNCTIONS_DIR . '/includes/install/*.php') as $file) {
		$source .= (string) file_get_contents($file);
	}

	return $source;
}

function test_installer_five_steps_rail_order()
{
	$names = pg_install_ui_step_names();

	pg_assert_same(array(1, 2, 3, 4, 5), array_keys($names), 'five steps');
	pg_assert_same(array(lang('Language'), lang('Database'), lang('Administrator'), lang('Design'), lang('Summary')), array_values($names), 'in this order');

	$rail = pg_install_ui_stepper();

	for ($step = 1; $step <= 5; $step++) {
		pg_assert_contains('<button type="button" class="pg-install-step" data-step="' . $step . '"', $rail, 'rail step ' . $step);
	}

	pg_assert_true(strpos($rail, 'data-step="6"') === false, 'no sixth step');
	pg_assert_contains('<li class="stepper-item" id="pg_rail_design">', $rail, 'the Design step can be hidden from the rail');

	$php = installer_five_steps_source();
	$panels = array(
		strpos($php, "' . pg_install_ui_language_step(array("),
		strpos($php, "' . pg_install_ui_database_step(\$liveform, in_array("),
		strpos($php, "' . pg_install_ui_administrator_step(\$liveform, in_array("),
		strpos($php, "' . pg_install_ui_design_step(array("),
		strpos($php, "' . pg_install_ui_summary_step(\$reinstallation_verification, pg_install_ui_run(), \$output_problem_report) . '"),
	);
	$sorted = $panels;
	sort($sorted);
	pg_assert_true(!in_array(false, $panels, true), 'every step is drawn');
	pg_assert_same($sorted, $panels, 'the panels stand in step order, also without a script');
	pg_assert_true(strpos($php, 'data-panel="6"') === false, 'no sixth panel');
}

function test_installer_five_steps_language_first()
{
	$php = installer_five_steps_source();

	$language = strpos($php, "' . pg_install_ui_language_step(array(");
	$database = strpos($php, "' . pg_install_ui_database_step(\$liveform, in_array(");
	$first = substr($php, $language, $database - $language);

	pg_assert_contains("'name' => 'default_software_language'", $first, 'the language is asked on the first step');
	pg_assert_contains('$output_starter_sites . $output_backup_source . $output_upload_area', $first, 'a new site or a backup on the same step');
	pg_assert_contains("lang('A new site')", $php);
	pg_assert_true(strpos($php, "' starter site', 'vars'") === false, 'no card per starter site');
	pg_assert_true(strpos($php, '<span class="font-monospace">\' . h($starter_site[\'folder\'])') === false, 'no starter folder name is shown');
	pg_assert_contains("pg_install_from_baseline(\$install_new_site_language, (string) \$liveform->get_field_value('design_template')", $php, 'a template or "later" starts from the baseline on the server');
	pg_assert_contains("pg_install_classic_starter(array_column(\$install_starter_sites, 'folder'))", $php, 'the new site card carries the classic folder whatever the language');
	pg_assert_true(strpos($php, 'pg_install_starter_folder(') === false, 'the browser no longer mirrors a starter folder');
	pg_assert_contains('$("#default_software_language").on("change", pg_install_update_new_site);', $php, 'the language follows into the card in the browser');
}

function test_installer_five_steps_backup_skips_design()
{
	$php = installer_five_steps_source();

	pg_assert_contains('return pg_install_source_is_starter() ? [1, 2, 3, 4, 5] : [1, 2, 3, 5];', $php, 'a backup never sees the Design step');
	pg_assert_contains('if (steps.indexOf(step) < 0) { step = (step > pg_install_step) ? step + 1 : step - 1; }', $php, 'Continue and Back step over it');
	pg_assert_contains('$("#pg_rail_design").toggleClass("d-none", steps.indexOf(pg_install_design_step) < 0);', $php, 'and the rail does not show it');
	pg_assert_contains('pg_install_step_count.replace("{var:1}", position).replace("{var:2}", steps.length)', $php, 'the count follows the steps walked');
}

function test_installer_five_steps_summary_and_side()
{
	$php = installer_five_steps_source();

	pg_assert_true(strpos($php, 'id="pg_review_folder"') === false, 'the summary names no folder');

	$summary = pg_install_ui_summary_step('', '');

	foreach (array('pg_review_language', 'pg_review_database', 'pg_review_admin', 'pg_review_design') as $row) {
		pg_assert_contains('id="' . $row . '"', $summary, $row);
		pg_assert_contains('id="' . $row . '_row"', $summary, $row . ' is a row');
	}

	pg_assert_contains('class="pg-value-row d-none" id="pg_review_backup_row"', $summary, 'a restored backup takes the design\'s row when chosen');
	pg_assert_contains('data-step="2"', $summary, 'each row\'s Change returns to its step');

	pg_assert_true(strpos($php, "lang('What is new in this version')") === false, 'no "What is new" card on a new installation');
	pg_assert_contains("'changes' => \$output_upgrade_changelog_rows,", $php, 'the upgrade screen keeps its own');
	pg_assert_true(strpos($php, 'pg-side') === false, 'no side column is left');
}

// The READMEs name the steps and the database server's field as the screen
// does in their language, and the refusal uses the field's own label.
function test_installer_five_steps_readmes_say_what_the_screen_says()
{
	$root = dirname(PG_FUNCTIONS_DIR);

	foreach (array('README.md' => '', 'README.tr.md' => 'tr', 'README.de.md' => 'de') as $file => $language) {
		$readme = (string) file_get_contents($root . '/' . $file);
		$names = array();

		foreach (array('Language', 'Database', 'Administrator', 'Design', 'Summary', 'Database server') as $english) {
			$names[$english] = $english;

			if ($language !== '') {
				$words = json_decode((string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/local/' . $language . '/' . strtolower($english[0]) . '.json'), true);
				$names[$english] = isset($words[$english]) ? $words[$english] : '';
			}
		}

		pg_assert_contains('**' . $names['Database server'] . '**', $readme, $file . ' names the database server\'s field');
		unset($names['Database server']);
		$steps = '/' . implode('.*', array_map(function ($name) {
			return preg_quote('**' . $name . '**', '/');
		}, $names)) . '/u';
		pg_assert_same(1, preg_match($steps, $readme), $file . ' names the five steps in order');
	}

	$php = installer_five_steps_source();
	pg_assert_contains("pg_install_ui_field(lang('Database server')", $php, 'the label');
	pg_assert_same(2, substr_count($php, "lang('Database server is required.')"), 'the browser and the server refuse with the label\'s name');
	pg_assert_false(strpos($php, 'Database Hostname') !== false, 'no second name');
}
