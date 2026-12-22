<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Site Settings' Tools row after a job: the pane is read again through
 * pgSettingsModal.refresh() while it holds no unsaved change, so the row shows
 * its fresh facts (the CA bundle's date and count) and a Fix that has done its
 * work is drawn as the server now sees it; the job's answer is written into
 * the fresh row afterwards, as after the widget's redraw.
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

function settings_maintenance_tools_refresh_test_js()
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/backend.src.js');
}

// One function of the settings dialog, from its name to the next function
// written at the same depth.
function settings_maintenance_tools_refresh_test_dialog_function($name)
{
	$js = settings_maintenance_tools_refresh_test_js();
	$from = strpos($js, "var STORE = 'pg_settings_last_pane';");
	$at = strpos($js, '    function ' . $name . '(', ($from === false) ? 0 : (int) $from);

	pg_assert_true($at !== false, $name . '() is in the settings dialog');

	$end = strpos($js, "\n    function ", (int) $at + 10);

	return substr($js, (int) $at, ($end === false) ? 4000 : ($end - $at));
}

function settings_maintenance_tools_refresh_test_job()
{
	$js = settings_maintenance_tools_refresh_test_js();
	$at = strpos($js, '    function pg_health_job(');

	pg_assert_true($at !== false, 'pg_health_job() is there');

	$end = strpos($js, "\n    }\n", (int) $at);

	return substr($js, (int) $at, ($end === false) ? 4000 : ($end - $at));
}

function test_settings_modal_offers_refresh()
{
	$js = settings_maintenance_tools_refresh_test_js();

	pg_assert_true((bool) preg_match('/return \{ ready: ready, open: open, [^}]*refresh: refresh[^}]*\};/', $js), 'pgSettingsModal hands out refresh()');
}

function test_settings_modal_refresh_reads_only_a_clean_open_pane()
{
	$body = settings_maintenance_tools_refresh_test_dialog_function('refresh');

	pg_assert_contains('pgUI.dialog.isOpen(el)', $body, 'a closed dialog is not read again (it would take the address back)');
	pg_assert_contains('dirty', $body, 'an unsaved change is never thrown away');
	pg_assert_contains('working()', $body, 'nor a pane on its way in');
	pg_assert_contains('load(pane, spot(null), function', $body, 'the same pane, kept where the person is (scroll, open rows)');
	pg_assert_contains('confirmSave([text])', $body, 'an answer whose line has gone is told in the toast under the pane\'s head');
}

function test_settings_modal_load_calls_back_after_the_paint()
{
	$body = settings_maintenance_tools_refresh_test_dialog_function('load');

	pg_assert_contains('function load(key, place, after)', $body, 'load() takes a callback');
	pg_assert_true(substr_count($body, 'finish()') >= 3, 'called after the paint, after a failure and when a newer read wins');
}

function test_health_job_reads_the_settings_pane_again()
{
	$body = settings_maintenance_tools_refresh_test_job();

	pg_assert_contains("closest('#pg_settings_modal_pane')", $body, 'only a button of the Tools row reads the pane again');
	pg_assert_contains('window.pgSettingsModal.refresh(', $body, 'through the dialog\'s entry point');
	pg_assert_contains('window.pgHealthReload(', $body, 'the widget is still redrawn');
}

function test_health_job_tells_an_answer_whose_line_went()
{
	$body = settings_maintenance_tools_refresh_test_job();

	pg_assert_contains('if (!fresh && (typeof tell === \'function\'))', $body, 'a Fix that worked leaves the row: its answer still lands');
	pg_assert_contains("closest('.card[widget-id=\"2\"], #pg_settings_modal_pane')", $body, 'focus goes back to the fresh button in the row too');
}
