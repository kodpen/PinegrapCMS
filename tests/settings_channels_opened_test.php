<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Site Settings > Channels, the four rows opened: a channel template as a
 * list row (grey pill, quiet buttons, a "More actions" menu on a phone, the
 * archive buttons' names and values kept), five rows then "Show all N", the
 * link preview and calls switches as switch rows, the calls fields shown
 * only while calls are on and posted either way, one label weight.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

function settings_channels_opened_test_source($file)
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
}

function settings_channels_opened_test_template($over)
{
	return $over + array(
		'id' => '7', 'builtin' => false, 'name' => 'Launch', 'description' => '', 'icon' => '', 'hex' => '',
		'tasks' => 3, 'notes' => 1, 'uses' => 2, 'archived' => false,
	);
}

function test_settings_channels_opened_template_row()
{
	$row = ws_templates_settings_row_html(settings_channels_opened_test_template(array()), '/software/workspace_template.php', 'pg_settings_modal_form');

	pg_assert_contains('class="pg-list-row"', $row, 'a template is a list row');
	pg_assert_contains('<span class="pg-list-row-title">Launch</span>', $row, 'its name');
	pg_assert_false(strpos($row, 'pg-pill') !== false, 'a template of the site\'s own in use has no pill');
	pg_assert_same(2, substr_count($row, 'name="ws_template_archive" value="7" form="pg_settings_modal_form"'), 'Move to the archive posts the settings form by name and value, beside and in the menu');
	pg_assert_contains('href="/software/workspace_template.php?id=7"', $row, 'Edit opens the template screen');
	pg_assert_contains('class="d-none sm:d-flex', $row, 'the quiet buttons from 576 px');
	pg_assert_contains('class="pg-menu-wrap sm:d-none', $row, 'the More actions menu on a phone');
	pg_assert_false(strpos($row, 'btn ') !== false || strpos($row, 'badge') !== false, 'no Bootstrap button or badge');

	$archived = ws_templates_settings_row_html(settings_channels_opened_test_template(array('archived' => true)), '/x', 'f');
	pg_assert_contains('<span class="pg-pill pg-tone-gray">In the archive</span>', $archived, 'the archive as a grey pill');
	pg_assert_contains('name="ws_template_restore" value="7"', $archived, 'Bring it back keeps its name');

	$builtin = ws_templates_settings_row_html(settings_channels_opened_test_template(array('builtin' => true, 'id' => 'standup')), '/x', 'f');
	pg_assert_contains('<span class="pg-pill pg-tone-gray">Built-in</span>', $builtin, 'a built-in one says so');
	pg_assert_contains('href="/x?copy=standup"', $builtin, 'and is copied');
	pg_assert_false(strpos($builtin, 'type="submit"') !== false, 'a built-in one is not archived');
}

function test_settings_channels_opened_template_cut_and_drawer()
{
	$card = settings_channels_opened_test_source('includes/workspace/templates.php');
	pg_assert_contains('if ($count < 5) {', $card, 'five rows in the pane');
	pg_assert_contains("ws_assistants_show_all_html('ws-templates', \$count)", $card, 'then "Show all N"');
	pg_assert_contains('<span class="pg-btn-label">\' . h(lang(\'New template\'))', $card, 'New template is a quiet button with a plus');
	pg_assert_contains('id="pgset-ws-templates"', $card, 'the card id stays');

	$pane = settings_channels_opened_test_source('includes/settings/workspace_channels.php');
	pg_assert_contains("pg_settings_drawer('pgset-ws-templates-all'", $pane, 'the drawer with every template');
}

function test_settings_channels_opened_switch_rows()
{
	$preview = settings_channels_opened_test_source('includes/workspace/link_preview.php');
	pg_assert_contains('<input type="checkbox" class="pg-switch" name="ws_link_preview_on" value="1" id="ws_link_preview_on"', $preview, 'the link preview switch is a look A switch, its name kept');
	pg_assert_contains('name="ws_link_preview_card" value="1"', $preview, 'its marker kept');

	$off = ws_calls_settings_card_html(ws_calls_settings_parse('') + array('secret_set' => false), true, '/api.php');
	pg_assert_contains('class="pg-switch" name="ws_calls_on" value="1" id="ws_calls_on"', $off, 'the calls switch');
	pg_assert_contains('<div data-ws-calls-more hidden>', $off, 'off, the fields under it are hidden');

	foreach (array('ws_calls_background', 'ws_calls_stun', 'ws_calls_turn_url', 'ws_calls_turn_user', 'ws_calls_turn_secret') as $name) {
		pg_assert_contains('name="' . $name . '"', $off, $name . ' still drawn, so it posts');
	}

	foreach (array('Background effects', 'Connection (STUN)', 'Relay server (TURN)') as $group) {
		pg_assert_contains('<h3 class="pg-group-label mt-5 mb-3">' . $group . '</h3>', $off, 'the group ' . $group);
	}

	pg_assert_false(strpos($off, 'form-field') !== false || strpos($off, 'class="switch"') !== false, 'no old switch markup');
	pg_assert_false(strpos($off, 'pg-set-fold-name') !== false, 'every label in the one label weight');

	$on = ws_calls_settings_card_html(array('on' => true) + ws_calls_settings_parse('') + array('secret_set' => false), true, '/api.php');
	pg_assert_contains('<div data-ws-calls-more>', $on, 'on, they are shown');
}

// A template used once reads in the singular.
function test_settings_channels_template_line_uses()
{
	$present = array('tasks' => 2, 'notes' => 1, 'builtin' => false, 'uses' => 1, 'description' => '');

	$line = ws_templates_settings_row_line($present);
	$once = lang(array('string' => 'used {var:1} time{suffix:1}', 'vars' => 1, 'suffix' => array('')));

	pg_assert_same($once, substr($line, -strlen($once)), 'used once ends the line');
	pg_assert_false(strpos($line, 'used 1 times') !== false, 'not "used 1 times"');

	$present['uses'] = 12;
	pg_assert_contains(lang(array('string' => 'used {var:1} time{suffix:1}', 'vars' => 12, 'suffix' => array('s'))), ws_templates_settings_row_line($present), 'used twelve times');
}
