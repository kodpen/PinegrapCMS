<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the API applications screen layout (api_settings.php): the
 * applications list, the OAuth clients and the event notifications in a form
 * column, and a Summary in a sticky status column written after it.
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

function api_settings_layout_source()
{
	return (string) pg_test_read_source(dirname(__DIR__) . '/pinegrap/api_settings.php');
}

function test_api_settings_has_form_and_status_columns()
{
	$source = api_settings_layout_source();

	$form = strpos($source, '<div class="col-12 xl:col-8 2xl:col-9 order-1">');
	$status = strpos($source, '<div class="col-12 xl:col-4 2xl:col-3 order-2">');

	pg_assert_true($form !== false, 'the form column is there');
	pg_assert_true($status !== false, 'the status column is there');
	pg_assert_true($form < $status, 'form column before status column');
	pg_assert_contains('<div class="position-sticky mt-5 lg:mt-0" style="top:3.3rem;">', $source, 'the status column sticks below the top bar');

	foreach (array('id="api_rows"', '$oauth_clients_card . \'', '$webhook_card . \'') as $part) {
		$at = strpos($source, $part, (int) strpos($source, '<main id="content"'));
		pg_assert_true($at !== false && $at > $form && $at < $status, $part . ' sits in the form column');
	}
}

function test_api_settings_status_column_reads_the_counts()
{
	$source = api_settings_layout_source();
	$status = substr($source, (int) strpos($source, '<div class="col-12 xl:col-4 2xl:col-3 order-2">'));
	$status = substr($status, 0, (int) strpos($status, '</main>'));

	pg_assert_contains("lang('Summary')", $status, 'the summary card has its title');
	foreach (array('count($apps)', "\$summary_counts['on']", "\$summary_counts['off']", "\$summary_counts['expired']", "\$summary_counts['unused']", "\$summary_counts['owner']", '$summary_requests', '$summary_failures', 'count($webhook_all)') as $count) {
		pg_assert_contains($count, $status, $count . ' is shown');
	}
	pg_assert_contains('The secret cannot be read back anywhere.', $status, 'the key note sits in the status column');
}

function test_api_settings_summary_counts_every_row_once()
{
	$source = api_settings_layout_source();
	$loop = substr($source, (int) strpos($source, 'foreach ($apps as $app) {'));
	$loop = substr($loop, 0, (int) strpos($loop, '$app_rows .= \''));

	pg_assert_contains('$state = api_app_state($app, time(), $oauth_served_id);', $loop, 'one state a row (api_app_state())');
	pg_assert_same(1, substr_count($loop, '$summary_counts['), 'a row is counted once');
	pg_assert_contains('$summary_counts[$state]++;', $loop, 'a row counts under its state');
	pg_assert_contains("\$summary_requests += \$stats['requests'];", $loop);
	pg_assert_contains("\$summary_failures += \$stats['failures'];", $loop);
}

function api_settings_drawer_view_source()
{
	return (string) pg_test_read_source(dirname(__DIR__) . '/pinegrap/includes/api/app_drawer_view.php');
}

function api_settings_drawer_tab_source($tab)
{
	$source = api_settings_drawer_view_source();
	$pane = substr($source, (int) strpos($source, 'id="' . $tab . '"'));

	return substr($pane, 0, (int) strpos($pane, '<div class="tab-pane fade"', 10));
}

function test_api_settings_drawer_general_fields_are_form_fields()
{
	$general = api_settings_drawer_tab_source('d_general');

	pg_assert_contains('<label class="form-label pg-field-label" for="d_name">', $general, 'the Name label names its box');
	pg_assert_contains('<label class="form-label pg-field-label" for="d_description">', $general, 'the Description label names its box');
	pg_assert_true(substr_count($general, '<div class="col-12 sm:col-6 form-field">') >= 2, 'name and description stack on a phone and pair from sm');
	foreach (array('id="d_secret_block"', 'id="d_nosecret_block"', 'id="d_key_row"') as $block) {
		pg_assert_true(preg_match('/<div class="pg-card-inner-row[^"]*" ' . preg_quote($block, '/') . '>/', $general) === 1, $block . ' is a row of an inner card');
	}
	pg_assert_true(strpos($general, '<div class="mb-5">') === false, 'no bare stacked block is left on the Overview tab');
}

function test_api_settings_drawer_advanced_fields_are_form_fields()
{
	$advanced = api_settings_drawer_view_source();
	$advanced = substr($advanced, (int) strpos($advanced, 'function api_app_drawer_advanced_html('));
	$advanced = substr($advanced, 0, (int) strpos($advanced, "\n}\n"));

	pg_assert_contains('<label class="form-label pg-field-label" for="d_ip">', $advanced, 'the address list label names its box');
	pg_assert_contains('<label class="form-label pg-field-label" for="d_rate">', $advanced, 'the rate label names its box');
	pg_assert_true(substr_count($advanced, '<div class="col-12 sm:col-6 form-field">') === 2, 'the expiry and the rate stack on a phone and pair from sm');
	pg_assert_true(strpos($advanced, '<div class="col-6">') === false, 'no fixed half column is left');
	// A stretched column shares its extra height between the .form-field rows,
	// so the expiry's label and date box grew beside the taller rate column.
	pg_assert_contains('<div class="row g-5 align-items-start">', $advanced, 'the expiry and rate columns keep their own height');
}

function api_settings_new_dialog_source()
{
	$source = (string) pg_test_read_source(dirname(__DIR__) . '/pinegrap/includes/api/app_new_view.php');
	$dialog = substr($source, (int) strpos($source, '<dialog class="dialog md-down:dialog-fullscreen" id="api_new"'));

	return substr($dialog, 0, (int) strpos($dialog, '</dialog>'));
}

function test_api_settings_new_dialog_fields_are_form_fields()
{
	$dialog = api_settings_new_dialog_source();

	pg_assert_contains('<div class="col-12 sm:col-6 form-field">' . "\n\t\t\t\t\t\t" . '<label class="form-label pg-field-label" for="n_name">', $dialog, 'Name is a form field');
	pg_assert_contains('<div class="col-12 sm:col-6 form-field">' . "\n\t\t\t\t\t\t" . '<label class="form-label pg-field-label" for="n_description">', $dialog, 'Description is a form field');
	pg_assert_true(strpos($dialog, '<div class="mb-5">') === false, 'no bare stacked block is left in the dialog');
}

function test_api_settings_new_dialog_kind_is_a_named_choice_group()
{
	$dialog = api_settings_new_dialog_source();
	$view = (string) pg_test_read_source(dirname(__DIR__) . '/pinegrap/includes/api/app_new_view.php');

	pg_assert_contains('<legend class="visually-hidden">\' . lang(\'What connects to this site?\') . \'</legend>', $dialog, 'the starting points are a fieldset named by its legend');
	pg_assert_contains('<div class="form-field form-field-card">', $view, 'each starting point is a choice card');
	pg_assert_contains('aria-describedby="\' . $id . \'_help \' . $id . \'_acts"', $view, 'a card is described by its text and its acts-as lines');
	pg_assert_contains('<div class="form-text mt-1" id="\' . $id . \'_help">', $view, 'its text is a form text');
	pg_assert_contains('<div role="group" aria-labelledby="n_scope_title" class="mb-5">', $dialog, 'the permission rows are a group named by their title');
	pg_assert_contains('id="n_scope_title"', $dialog);
}

function test_api_settings_sheets_and_guide_boxes_are_labelled()
{
	$source = api_settings_drawer_view_source();

	pg_assert_contains('<div class="pg-list-row-title" id="\' . $id . \'_label">\' . h($label) . \'</div>', $source, 'each one-time value is named by its row');
	pg_assert_contains('api_app_value_box($id, $value, $id . \'_label\', $masked)', $source, 'and its Copy button says what it copies');
	pg_assert_contains('<div class="pg-list-row-title text-wrap"\' . (($step[\'value_id\'] !== \'\') ? \' id="\' . $id . \'_label"\' : \'\') . \'>', $source, 'a guide step with a value names it');
	pg_assert_true(strpos($source, '<div class="pg-start-copy mb-5">') === false, 'no value box carries its own spacing');
}

function test_api_settings_head_links_connections()
{
	$source = api_settings_layout_source();
	$shell = substr($source, (int) strpos($source, 'echo pg_page_shell(array('), 1500);

	pg_assert_contains("'pre_main_html'", $shell, 'the link is drawn under the screen\'s head');
	pg_assert_contains('<a href="connections.php">\' . h(lang(\'Open Connections\'))', $shell, 'it leads to Connections');
}

// The rows go to the page inside a <script>: "<!--<script" in a name or a
// description kept that script open to the end of the page, so no script
// after it ran and the agent's fields never showed.
function test_api_settings_the_rows_never_open_a_script_state()
{
	pg_assert_contains("var APPS = ' . json_encode(\$app_data, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS) . ';", api_settings_layout_source(), 'the angle brackets go out as escapes');
}

// A refused copy writes its sentence on a line of its own. The General tab's
// Key row did not wrap, so the sentence pushed the key out of the window.
function test_api_settings_a_refused_copy_wraps_the_key_row()
{
	pg_assert_contains('.pg-card-inner-row:has(> .api-copy-refused) { flex-wrap: wrap; }', api_settings_layout_source(), 'the row wraps');
}

// "Errors only" on an application whose calls all succeeded said that no
// request was recorded.
function test_api_settings_errors_only_says_that_none_failed()
{
	$source = api_settings_layout_source();

	pg_assert_contains("lang('No failed request recorded.')", $source, 'its own sentence');
	pg_assert_contains('(errorsOnly && current && current.log.length)', $source, 'only while there are other calls');
}

// The Owner fact was empty once the account was deleted.
function test_api_settings_a_deleted_owner_is_named()
{
	pg_assert_contains("'owner'       => (\$app['owner_username'] === null) ? lang('Deleted account') : \$app['owner_username'],", api_settings_layout_source(), 'the fact says so');
}
