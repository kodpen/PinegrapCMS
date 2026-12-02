<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that the installer's choices work from the keyboard: the backups
 * on the server are radio rows in a named group, and the design cards each
 * hold a visually hidden radio in a named group, so they take focus, show the panel ring and
 * are chosen with Space, Enter or the arrow keys, and a focused colour
 * swatch keeps the ring that marks it as chosen.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once PG_FUNCTIONS_DIR . '/includes/install/run.php';

function installer_choice_cards_source()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/install/index.php');

	foreach (glob(PG_FUNCTIONS_DIR . '/includes/install/*.php') as $file) {
		$source .= (string) file_get_contents($file);
	}

	return $source;
}

function test_installer_backup_rows_are_a_radio_group()
{
	$php = installer_choice_cards_source();

	pg_assert_contains('$output_starter_sites . $output_backup_source . $output_upload_area', $php, 'the backups, then the upload under them');
	pg_assert_contains('<input type="radio" class="visually-hidden pg-choice-input" name="pg_source_choice" value="starter" tabindex="-1"', $php, 'the new site holder keeps its radio, chosen by the toggle');
	pg_assert_contains('$output_backup_source = pg_install_ui_backup_rows($install_backup_rows, $install_backup_selected);', $php, 'the backups are rows');

	$rows = pg_install_ui_backup_rows(array(
		array('folder' => 'site-2026', 'modified' => 0, 'installable' => true, 'problem' => '', 'size' => '12 MB', 'version' => '2026.11.0'),
		array('folder' => 'broken', 'modified' => 0, 'installable' => false, 'problem' => 'no database file'),
	), 'site-2026');

	pg_assert_contains('role="radiogroup" aria-labelledby="pg_backups_heading"', $rows, 'one named group');
	pg_assert_contains('<input type="radio" class="pg-choice-input radio" name="pg_source_choice" value="backup" id="pg_backup_1" aria-describedby="pg_backup_1_line" checked>', $rows, 'the chosen backup is checked');
	pg_assert_contains('id="pg_backup_2" aria-describedby="pg_backup_2_line" disabled>', $rows, 'one that cannot be restored is disabled');
}

function test_installer_design_cards_are_a_radio_group()
{
	$php = installer_choice_cards_source();
	$step = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/install/design.php');

	pg_assert_contains('<div role="radiogroup" aria-label="\' . h(lang(\'Templates\')) . \'">', $step, 'the design cards are one named group');
	pg_assert_contains('<div class="pg-design-tiles" id="pg_design_tiles">\' . $args[\'tiles\'] . \'</div>', $step, 'the template tiles sit in the group');
	pg_assert_contains('name="pg_design_choice" value="later" aria-labelledby="pg_design_name_later"', $step, '"later" sits in the same group as a radio');
	pg_assert_contains('<input type="radio" class="visually-hidden pg-choice-input" name="pg_design_choice" value="\' . h($design_template[\'id\']) . \'" aria-labelledby="pg_design_name_\' . $design_template_number . \'"', $php, 'a template card holds a radio');
	pg_assert_contains('id="pg_design_standard" data-design="standard"', $step, 'the classic sample site is a small button in place of the standard row');
	pg_assert_contains('$(".pg-design-template .pg-choice-input").prop("disabled", !starter);', $php, 'a template that cannot be used is a disabled radio, skipped by the arrow keys');
}

function test_installer_choice_cards_follow_the_keyboard()
{
	$php = installer_choice_cards_source();

	pg_assert_contains('$(element).find(".pg-choice-input").prop("checked", true);', $php, 'choosing a card checks its radio');
	pg_assert_contains('$(".pg-source .pg-choice-input").on("change", function() {', $php, 'Space and the arrow keys choose through the radio');
	pg_assert_contains('$(".pg-source .pg-choice-input").on("keydown", function(event) {', $php, 'Enter chooses the focused card');
	pg_assert_contains('if (event.key !== "Enter") { return; }', $php, 'only Enter is taken over');
	pg_assert_contains('$("#install_from_folder").val($(element).attr("data-folder"));', $php, 'choosing a backup row restores its folder');
}

function test_installer_choice_cards_show_focus()
{
	$php = installer_choice_cards_source();

	$css = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/css/backend.src.css');

	pg_assert_contains(".pg-source:has(> .pg-choice-input:focus-visible) {\n  outline: 2px solid var(--pg-accent);\n  outline-offset: 2px;\n}", $css, 'a focused card shows the panel ring');
	pg_assert_true(strpos($php, '<style>') === false, 'the installer has no style block of its own');

	pg_assert_contains(".btn-check:focus-visible + .pg-design-swatch {\n  outline: 2px solid var(--pg-accent);\n  outline-offset: 3px;\n}", $css, 'a focused swatch is ringed with an outline');
	pg_assert_false(strpos($css, ".btn-check:focus-visible + .pg-design-swatch {\n  box-shadow") !== false, 'focus no longer replaces the chosen swatch\'s ring');
}

function test_installer_design_step_previews_and_tour()
{
	$php = installer_choice_cards_source();

	pg_assert_contains('$_GET[\'install_action\'] === \'design_tour\'', $php, 'the tour has its own action beside design_preview');
	pg_assert_contains('$design_tour_html = pg_design_tour_html($design_tour_options);', $php, 'the tour is printed by the shared helper');
	pg_assert_contains('pg_design_live_picture($design_template_picture, array(', $php, 'each tile is a live picture of its home page');
	pg_assert_contains('if ((apply_theme) && ($(element).hasClass("pg-design-template"))) { pg_install_apply_template_theme($(element)); }', $php, 'picking a template sets the pickers to its own look and palette');
	pg_assert_contains('$install_design_look = ($install_design_selected_theme[\'look\'] !== null) ? (string) $install_design_selected_theme[\'look\'] : pg_design_default_look();', $php, 'a template that names no look keeps the default look in the pickers');
	pg_assert_contains('$design_template_look = ($design_template_summary[\'look\'] !== null) ? (string) $design_template_summary[\'look\'] : pg_design_default_look();', $php, 'a tile of a template that names no look wears the default look');
	pg_assert_contains('var tour = window.open(this.href, "_blank");', $php, 'the tour opens from a script, so its button can close the tab');
	$css = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/css/backend.src.css');

	pg_assert_contains("main#content.pg-install {\n  max-width: 1440px;\n}", $css, 'the installer is as wide as the widest container');
	pg_assert_contains(".pg-install-column.pg-wide-step {\n  max-width: 1440px;\n}", $css, 'the design step takes the whole width');
}

function test_installer_designer_scripts_load_in_order()
{
	$php = installer_choice_cards_source();

	pg_assert_contains('$output_designer_scripts = json_encode(array_values(pg_js_bundle_urls(\'assets/js/style_designer.min.js\'))', $php, 'the designer\'s addresses travel as a list');
	pg_assert_contains('script.onload = function() { next(index + 1); };', $php, 'each source loads after the one before');
	pg_assert_false(strpos($php, 'implode(\'\', pg_js_bundle_urls(') !== false, 'the addresses are never glued into one');
}
