<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a form of the Data screen the store refused: what was typed is
 * kept for the page drawn next (ws_wtable_screen_typed() in
 * includes/workspace/wtable_screen.php), so that its window opens again with
 * every field as it was and the field at fault marked.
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

function test_workspace_wtable_typed_keeps_what_was_typed()
{
	$kept = ws_wtable_screen_typed(
		array('token' => 'secret', 'wt_action' => 'table_create', 'wt_table' => '0', 'name' => '', 'description' => "Stock of <b>the shop</b>\nby hand", 'samples' => '1'),
		ws_wtable_refusal('name_empty', 'name')
	);

	pg_assert_same('table_create', $kept['action']);
	pg_assert_same(0, $kept['table']);
	pg_assert_same(0, $kept['column']);
	pg_assert_same('name', $kept['field']);
	pg_assert_same(ws_wtable_screen_refusal_text(ws_wtable_refusal('name_empty', 'name')), $kept['text']);
	pg_assert_same(array('name' => '', 'description' => "Stock of <b>the shop</b>\nby hand", 'samples' => '1'), $kept['values'], 'the form token and the wt_ fields stay out');
}

function test_workspace_wtable_typed_array_fields_by_their_form_name()
{
	$kept = ws_wtable_screen_typed(
		array('wt_action' => 'column_create', 'wt_table' => '7', 'wt_column' => '0', 'type' => 'money', 'options' => array('decimals' => '3', 'choices' => array('a'))),
		ws_wtable_refusal('name_empty', 'name'),
		true
	);

	pg_assert_same(7, $kept['table']);
	pg_assert_same(array('type' => 'money', 'options[decimals]' => '3'), $kept['values'], 'a deeper array is not a field of these forms');
	pg_assert_same('', $kept['text'], 'the page says the reason beside the form itself');
}

function test_workspace_wtable_typed_a_refused_file_column_marks_no_field()
{
	$kept = ws_wtable_screen_typed(array('wt_action' => 'import_write', 'col_name' => array('0' => 'City')), ws_wtable_refusal('name_taken', 'name') + array('column' => 'City'));

	pg_assert_same('', $kept['field']);
	pg_assert_same(0, strpos($kept['text'], 'City: '), 'the reason names the column');
	pg_assert_same(array('col_name[0]' => 'City'), $kept['values']);
	pg_assert_same('', ws_wtable_screen_typed(array(), array(), true)['field'], 'a refusal without a code');
}

function test_workspace_wtable_typed_every_form_with_fields_keeps_them()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/workspace_wtables.php');

	pg_assert_same(7, substr_count($source, "['ws_wtable_typed'] = ws_wtable_screen_typed("), 'New table (two ways), a table\'s details, a column, an import (three refusals)');
	pg_assert_contains("unset(\$_SESSION['software']['ws_wtable_typed']);", $source, 'told once');
	pg_assert_contains("str_replace('</', '<\\\\/', (string) pg_json_encode_answer(\$typed_state))", $source, 'typed text cannot close the script');
}
