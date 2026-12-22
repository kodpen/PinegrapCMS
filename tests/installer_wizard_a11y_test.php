<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that the installer wizard works from the keyboard and a screen
 * reader: Continue, Back and the step rail move focus to the new step and
 * announce it, the rail says which steps are done and which is current, a
 * refused step and the install run are announced, and focus is never left
 * on a control that the run hides.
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
require_once PG_FUNCTIONS_DIR . '/includes/install/frame.php';
require_once PG_FUNCTIONS_DIR . '/includes/install/summary.php';

function installer_wizard_a11y_source()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/install/index.php');

	foreach (glob(PG_FUNCTIONS_DIR . '/includes/install/*.php') as $file) {
		$source .= (string) pg_test_read_source($file);
	}

	return $source;
}

function test_installer_wizard_step_change_moves_focus()
{
	$php = installer_wizard_a11y_source();

	pg_assert_contains('function pg_install_set_step(step, move_focus) {', $php, 'the step change knows whether a person asked for it');
	pg_assert_contains('pg_install_set_step(parseInt($(this).attr("data-step"), 10), true);', $php, 'a rail button moves focus');
	pg_assert_contains('pg_install_set_step(pg_install_step + 1, true);', $php, 'Continue moves focus');
	pg_assert_contains('pg_install_set_step(pg_install_step - 1, true);', $php, 'Back moves focus');
	pg_assert_contains('pg_install_set_step(pg_install_step);', $php, 'switching between install and upgrade leaves focus alone');
	pg_assert_contains('var header = $(".pg-step-panel[data-panel=" + step + "]").find(".pg-install-heading").first();', $php, 'the new step\'s heading is the focus target');
	pg_assert_contains('<h1 class="pg-install-heading" id="pg_step_heading_\' . $step . \'" tabindex="-1">', $php, 'the heading can take focus');
	pg_assert_contains('header.attr("tabindex", "-1");', $php, 'the header can take focus');
}

function test_installer_wizard_step_is_announced()
{
	$php = installer_wizard_a11y_source();

	pg_assert_contains('<span class="visually-hidden" id="pg_step_status" role="status">', $php, 'the step line has a polite status');
	pg_assert_contains("lang('{var:1} of {var:2}')", $php, 'the status reads the existing step count key');
	pg_assert_contains('$("#pg_step_status").text(', $php, 'every step change fills the status');
}

function test_installer_wizard_rail_says_current_and_done()
{
	$php = installer_wizard_a11y_source();

	$rail = pg_install_ui_stepper();

	pg_assert_contains('<li class="stepper-item" aria-current="step"><button type="button" class="pg-install-step" data-step="1">', $rail, 'the first step starts as the current one');
	pg_assert_contains('<button type="button" class="pg-install-step" data-step="2" disabled>', $rail, 'a later step is not reachable');
	pg_assert_contains('if (number === step) { item.attr("aria-current", "step"); } else { item.removeAttr("aria-current"); }', $php, 'aria-current sits on the step line item, as the Step line pattern draws it');
	pg_assert_contains('$(this).prop("disabled", number >= step);', $php, 'only a finished step is a button back to it');
	pg_assert_contains('<span class="visually-hidden pg-step-done-text" hidden> (' . h(lang('Completed')) . ')</span>', $rail, 'a finished step says Completed');
	pg_assert_contains('$(this).find(".pg-step-done-text").prop("hidden", number >= step);', $php, 'Completed shows only on finished steps');
}

function test_installer_wizard_problems_are_announced()
{
	$php = installer_wizard_a11y_source();

	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_install.js');

	pg_assert_contains("alert.setAttribute('role', 'alert');", $js, 'a problem without a field is an alert');
	pg_assert_contains("element.setAttribute('aria-invalid', 'true');", $js, 'a field with a fault is marked invalid');
	pg_assert_contains("element.removeAttribute('aria-invalid');", $js, 'and unmarked when it is right');
	pg_assert_contains('<div class="pg-field-help pg-field-error" id="\' . h($id) . \'_error" hidden></div>', $php, 'each field has the line its fault is said in');
	pg_assert_false(strpos($php, '.addClass("is-invalid");') !== false, 'no field is marked invalid only visually');
	pg_assert_contains('var invalid = $(".pg-step-panel[data-panel=" + step + "] [aria-invalid]").first();', $php, 'the first invalid field of the refused step is found');
}

function test_installer_wizard_run_is_announced()
{
	$php = installer_wizard_a11y_source();

	pg_assert_contains('<div class="d-none pg-install-run" id="pg_run_area" tabindex="-1"', $php, 'the run area can take focus');
	pg_assert_contains('id="pg_run_now" role="status"', $php, 'what the run is doing is a polite status');
	pg_assert_contains('<div class="progress pg-install-run-bar" aria-hidden="true"><div class="progress-bar" id="pg_run_bar"', $php, 'the bar is hidden beside its percent');
	pg_assert_contains('function pg_install_focus_run() {', $php, 'one helper moves focus into the run');
	pg_assert_contains("\$(\"#pg_upgrade_actions\").addClass(\"d-none\");\n\t\t\tpg_install_focus_run();", $php, 'the upgrade start focuses the run area');
	pg_assert_contains("\$(\".pg-install-step\").prop(\"disabled\", true);\n\t\t\t\t}\n\t\t\t\tpg_install_focus_run();", $php, 'the install start focuses the run area');
	pg_assert_contains('<div id="pg_run_result" tabindex="-1"></div>', $php, 'the result can take focus');
	pg_assert_contains('function pg_install_focus_result() {', $php, 'one helper focuses the result');
	pg_assert_true(substr_count($php, 'pg_install_focus_result();') >= 5, 'every result put into the run area is focused');
	pg_assert_contains('id="pg_reinstall_message" role="alert"', $php, 'the reinstall confirmation is announced');
	pg_assert_contains('$("#reinstall_software").trigger("focus");', $php, 'focus moves to the reinstall box');
}

function test_installer_wizard_console_glyphs_have_words()
{
	$php = installer_wizard_a11y_source();

	$word = 'var word = (state === "warning") ? "\' . escape_javascript(lang(\'Warning\')) . \'" : ((state === "error") ? "\' . escape_javascript(lang(\'Error\')) . \'" : "");';
	pg_assert_true(substr_count($php, $word) === 2, 'both copies of the step row say Warning and Error');
	pg_assert_true(substr_count($php, 'var icon = (state === "warning") ? "bi-exclamation-triangle-fill" : ((state === "error") ? "bi-x-circle-fill" : "bi-check-circle-fill");') === 2, 'the marks are icons');
	pg_assert_contains('hidden.className = "visually-hidden";', $php, 'the word is hidden beside the mark');
	pg_assert_contains('mark.setAttribute("aria-hidden", "true");', $php, 'the mark is decoration');
	pg_assert_contains('id="pg_stream_now" role="status"', $php, 'the stand-alone run page says what it is doing');
}
