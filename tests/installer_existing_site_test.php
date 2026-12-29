<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that the installer opened on a database that already holds a Pinegrap
 * site says so before any step: a warning above the wizard, the hero line that
 * a new installation replaces the site, a way back to the control panel, and
 * the warning hidden while the upgrade of that site is the chosen action. The
 * first step's card is named after the step it belongs to.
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

function installer_existing_site_source()
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/install/index.php');
}

function test_installer_existing_site_is_detected_with_the_tables()
{
	$php = installer_existing_site_source();

	pg_assert_contains("\t\$install_site_exists = false;\n", $php, 'no site is assumed until the tables are read');
	pg_assert_contains("if (\$software_installed == true) {\n\n\t\t\t\$install_site_exists = true;", $php, 'the tables of a site mark it as existing');
}

function test_installer_existing_site_warning_comes_before_the_steps()
{
	$php = installer_existing_site_source();

	$warning = strpos($php, "' . \$output_existing_site_warning . '");
	$hero = strpos($php, 'id="pg_install_hero"');
	$rail = strpos($php, "' . pg_install_ui_stepper() . '");

	pg_assert_true($warning !== false, 'the warning is printed');
	pg_assert_true(($warning < $hero) && ($hero < $rail), 'the warning stands above the hero and the steps');
	pg_assert_contains("if ((\$install_site_exists == true) && (\$install_owed_result == false)) {\n\n\t\t\$output_existing_site_warning = pg_install_ui_existing_site(", $php, 'the warning is built only for an existing site, never on the result of owed steps');
	$php = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/install/states.php');

	pg_assert_contains("lang('A site is already installed in this database.')", $php, 'the warning says a site exists');
	pg_assert_contains("lang('Going on with the installation replaces it: its pages, content, users and settings are deleted. To keep the site, go back to the control panel.')", $php, 'the warning says what going on costs');
	pg_assert_contains('href="../welcome.php"><i class="bi bi-arrow-left" aria-hidden="true"></i>\' . h(lang(\'Back to the control panel\'))', $php, 'the warning leads back to the panel');
}

function test_installer_existing_site_warning_follows_the_upgrade_choice()
{
	$php = installer_existing_site_source();

	pg_assert_contains("pg_install_ui_existing_site((\$upgrade_option == true) && (\$liveform->get_field_value('install_type') != 'install'), (\$database_version == \$software_version) ? \$database_version : '')", $php, 'the warning starts hidden when the upgrade is chosen, and names the version when nothing is left to upgrade');
	pg_assert_contains("\$(\"#pg_existing_site_warning\").toggleClass(\"d-none\", upgrading);", $php, 'the warning hides and shows with the upgrade choice');

	$run = (int) strpos($php, 'function pg_install_run_start() {');
	$hides = strpos($php, "\$(\"#pg_existing_site_warning\").addClass(\"d-none\");", $run);
	pg_assert_true(($run > 0) && ($hides !== false) && ($hides < (int) strpos($php, 'function pg_install_run_heading(', $run)), 'and goes once the installation runs');
}

function test_installer_first_card_is_named_after_its_step()
{
	$php = installer_existing_site_source();

	pg_assert_contains("return pg_install_ui_panel(1, lang('Language and country'),", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/install/language.php'), 'the first step is headed Language and country');
	pg_assert_true(strpos($php, "<i class=\"bi bi-box-seam me-3\"></i>' . lang('Source')") === false, 'the Source step is gone');
	pg_assert_true(strpos($php, "lang('Installation Folder')") === false, 'the old heading is gone everywhere');
}

function test_installer_owed_result_draws_only_the_result()
{
	$php = installer_existing_site_source();

	pg_assert_contains("\$install_owed_result = pg_install_owed_is_result(\$install_owed_answer);", $php, 'the run that applied owed steps is marked as the result');
	pg_assert_contains("\$output_install_owed = pg_install_owed_notice_html(\$install_owed_answer, \$install_owed_result);", $php, 'its notice carries the panel button');

	// The hero, the wizard's form and its step line sit inside the branch drawn only
	// when the run is not the result.
	$open = strpos($php, "' . ((\$install_owed_result == true) ? '' : '");
	$hero = strpos($php, 'id="pg_install_hero"');
	$progress = strpos($php, "' . pg_install_ui_stepper() . '");
	$form = strpos($php, '<form method="post" enctype="multipart/form-data" id="install_form"');
	$close = strpos($php, "\t\t\t\t</form>\n\t\t\t\t') . '");
	pg_assert_true($open !== false, 'the screen has a result branch');
	pg_assert_true(($open < $hero) && ($hero < $form) && ($form < $progress) && ($progress < $close), 'the hero, the step line and the wizard are not drawn on the result run');
	pg_assert_contains("if (\$(\"#pg_install_result\").length > 0) { return; }", $php, 'the script of the result run sends the design template and stops there');
}
