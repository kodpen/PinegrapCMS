<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the one form the Data screen's row, column and table actions
 * post through (ws_wtable_screen_action_form() in
 * includes/workspace/wtable_screen.php): it holds every field the click
 * handler of workspace_wtables.php sets, on the list of tables and on a
 * table's page, since a missing one stops the handler before it sends.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtables.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_screen.php');

if (!function_exists('get_token_field')) {
	function get_token_field() { return '<input type="hidden" name="token" value="t">'; }
}

// The fields that belong to the action form as a parser of the drawn HTML
// sees them, name => value, and how many fields stand outside every form.
function ws_wtable_action_form_test_read($html)
{
	$document = new DOMDocument();
	$before = libxml_use_internal_errors(true);
	$document->loadHTML('<?xml encoding="utf-8"?><html><body><main>' . $html . '</main></body></html>');
	libxml_clear_errors();
	libxml_use_internal_errors($before);

	$path = new DOMXPath($document);
	$fields = array();

	foreach ($path->query('//form[@id="ws_wt_action_form"]//input') as $input) {
		$fields[$input->getAttribute('name')] = $input->getAttribute('value');
	}

	return array('fields' => $fields, 'outside' => $path->query('//input[not(ancestor::form)]')->length);
}

// The field names the screen's script sets on a form it reads by that id.
function ws_wtable_action_form_test_set_names()
{
	$code = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/workspace_wtables.php'));
	$names = array();

	foreach (array_slice(explode('getElementById("ws_wt_action_form")', $code), 1) as $part) {
		preg_match_all('/form\.elements\.(\w+)\.value = /', substr($part, 0, (int) strpos($part, 'form.submit()')), $found);
		$names = array_merge($names, $found[1]);
	}

	return array_values(array_unique($names));
}

function test_workspace_wtable_action_form_holds_every_field_the_handler_sets()
{
	$names = ws_wtable_action_form_test_set_names();

	pg_assert_true(count($names) >= 10, 'the names the handler sets are read');
	pg_assert_true(in_array('wt_kept', $names, true), 'the import key is among them');

	$pages = array(
		'the list of tables' => ws_wtable_screen_action_form('/workspace_wtables.php', 0, 0, 0, '', 'mine'),
		'a table\'s page'    => ws_wtable_screen_action_form('/workspace_wtables.php', 7, 50, 91, '&sort=3', ''),
	);

	foreach ($pages as $page => $html) {
		$read = ws_wtable_action_form_test_read($html);

		pg_assert_same(array(), array_values(array_diff($names, array_keys($read['fields']))), 'fields missing from the form of ' . $page);
		pg_assert_same(0, $read['outside'], 'a field outside the form of ' . $page);
		pg_assert_true(isset($read['fields']['token']), 'the token on ' . $page);
	}
}

// The place on the page goes with the action, so the screen comes back to it.
function test_workspace_wtable_action_form_keeps_the_page_filter_and_sort()
{
	$table = ws_wtable_action_form_test_read(ws_wtable_screen_action_form('/workspace_wtables.php', 7, 50, 91, '&q[0][c]=3&q[0][v]="a"', 'mine'));

	pg_assert_same('7', $table['fields']['wt_table']);
	pg_assert_same('50', $table['fields']['after']);
	pg_assert_same('91', $table['fields']['after_id']);
	pg_assert_same('q[0][c]=3&q[0][v]="a"', $table['fields']['wt_back']);
	pg_assert_same('', $table['fields']['target'], 'a table\'s page sends no scope');

	$list = ws_wtable_action_form_test_read(ws_wtable_screen_action_form('/workspace_wtables.php', 0, 0, 0, '&sort=3', 'shared'));

	pg_assert_same('0', $list['fields']['wt_table']);
	pg_assert_same('', $list['fields']['wt_back'], 'the list has no page of a table');
	pg_assert_same('shared', $list['fields']['target']);
}

// The screen draws this form and no other of its id.
function test_workspace_wtable_action_form_is_the_one_the_screen_draws()
{
	$code = (string) file_get_contents(PG_FUNCTIONS_DIR . '/workspace_wtables.php');

	pg_assert_same(1, substr_count($code, 'ws_wtable_screen_action_form('));
	pg_assert_same(0, substr_count($code, 'id="ws_wt_action_form"'));
}
