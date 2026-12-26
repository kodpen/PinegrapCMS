<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the rule that a row stands in one record's list only, on the
 * panel's saves: the text box of codes and the rows editor refuse a row
 * another record lists, on Edit and on Add Submitted Form, in the API's
 * words; a free row and the record's own rows pass; two records that list
 * one row already both still save, and a row another record still lists is
 * taken off, not deleted; a content import fills no rows field.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The cases of the helper, null where PHP has no SQLite.
function _collections_rows_one_record()
{
	static $out = null;

	if ($out === null) {
		$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/collections_rows_one_record_run.php') . ' 2>&1');
		$out = json_decode($output, true);
		pg_assert_true(is_array($out), 'the run answers: ' . substr($output, 0, 500));
	}

	return empty($out['skipped']) ? $out : null;
}

function _collections_rows_one_record_refusal()
{
	return 'The field Steps &amp; more names rows another record keeps: OWN2.';
}

function test_collections_rows_one_record_text_box_on_edit()
{
	if (!($out = _collections_rows_one_record())) return;

	pg_assert_same(array(32 => _collections_rows_one_record_refusal()), $out['text']['edit takes a row']);
	pg_assert_same('The field Steps & more names rows another record keeps: OWN2.', $out['api'], 'the words of the API');
	pg_assert_same(array(), $out['text']['edit free'], 'a row no record lists');
	pg_assert_same(array(), $out['text']['own'], 'its own row');
	pg_assert_same(array(), $out['text']['empty'], 'an empty list');
}

function test_collections_rows_one_record_text_box_on_add()
{
	if (!($out = _collections_rows_one_record())) return;

	pg_assert_same(array(32 => _collections_rows_one_record_refusal()), $out['text']['add takes a row']);
	pg_assert_same(array(), $out['text']['add free'], 'a row no record lists');
}

function test_collections_rows_one_record_text_box_names_a_record()
{
	if (!($out = _collections_rows_one_record())) return;

	pg_assert_contains('only reference codes of records of its rows collection', (string) ($out['text']['no record'][32] ?? ''));
	pg_assert_same(array(), $out['text']['stored row gone'], 'a listed row whose record is gone may stay beside a free one');
}

function test_collections_rows_one_record_rows_editor_on_edit()
{
	if (!($out = _collections_rows_one_record())) return;

	pg_assert_same(array('rows_32' => _collections_rows_one_record_refusal()), $out['editor']['edit takes a row']);
	pg_assert_same(array(), $out['editor']['own'], 'its own rows, in another order');
	pg_assert_same(array(), $out['editor']['new row'], 'a new row');
	pg_assert_same(array('rows_32'), array_keys($out['editor']['no record']), 'a row that is not there');
	pg_assert_false(strpos((string) ($out['editor']['no record']['rows_32'] ?? ''), 'another record'), 'is not another record\'s');
}

function test_collections_rows_one_record_rows_editor_on_add()
{
	if (!($out = _collections_rows_one_record())) return;

	pg_assert_same(array('rows_32' => _collections_rows_one_record_refusal()), $out['editor']['add takes a row']);
}

// A visitor is refused as before, and not told whose row it is.
function test_collections_rows_one_record_visitor_learns_nothing()
{
	if (!($out = _collections_rows_one_record())) return;

	pg_assert_same(array('rows_32'), array_keys($out['editor']['visitor takes a row']));
	pg_assert_false(strpos((string) ($out['editor']['visitor takes a row']['rows_32'] ?? ''), 'another record'));
}

function test_collections_rows_one_record_shared_pair_still_saves()
{
	if (!($out = _collections_rows_one_record())) return;

	pg_assert_same(14, count($out['shared']), 'seven saves of each record');

	foreach ($out['shared'] as $case => $errors) {
		pg_assert_same(array(), $errors, $case);
	}
}

function test_collections_rows_one_record_required_mark_is_lifted()
{
	if (!($out = _collections_rows_one_record())) return;

	pg_assert_same(array(), $out['required mark']);
}

function test_collections_rows_one_record_no_query_a_row()
{
	if (!($out = _collections_rows_one_record())) return;

	pg_assert_same(array(array('', 3), array('', 3)), $out['queries'], 'one row, then ninety-nine');
}

function test_collections_rows_one_record_import_fills_no_rows_field()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/importers.php');

	pg_assert_true(!pg_import_field_fits('text box', array('text box'), 'rows'), 'not offered');
	pg_assert_true(pg_import_field_fits('text box', array('text box'), 'number'), 'another kind is');
	pg_assert_true(strpos((string) file_get_contents(PG_FUNCTIONS_DIR . '/import.php'), "pg_import_field_fits(\$choice['type'] ?? '', \$types, \$choice['kind'] ?? '')") !== false, 'the screen passes the kind');

	if (!($out = _collections_rows_one_record())) return;

	pg_assert_same(array(31), $out['import fields'], 'not written');
}

// A row another record still lists is taken off, not deleted; the last record
// that lists it deletes it. One read finds them, however many go.
function test_collections_rows_one_record_shared_row_is_taken_off()
{
	if (!($out = _collections_rows_one_record())) return;

	pg_assert_same(array(true, '', array('OWN1'), array()), array_slice($out['write']['11 all off'], 0, 4), 'the first record');
	pg_assert_same(array(true, '', array('OWN2'), array()), array_slice($out['write']['12 all off'], 0, 4), 'the second record');
	pg_assert_same(array(true, 'OWN1', array(), array()), array_slice($out['write']['11 shared off'], 0, 4), 'the shared row alone');
	pg_assert_same(array(true, 'SHARED', array('OWN1'), array()), array_slice($out['write']['11 own off'], 0, 4), 'a row of its own');
	pg_assert_same(array(true, '', array('OWN2', 'SHARED'), array()), array_slice($out['write']['12 last'], 0, 4), 'the last record that lists it');
	pg_assert_same($out['write']['nothing off'][4] + 1, $out['write']['11 all off'][4], 'one read for two rows');
	pg_assert_same($out['write']['nothing off'][4] + 1, $out['write']['11 own off'][4], 'one read for one');
}

// So with a deleted record: the row stays while another record lists it, and
// goes with a selection that holds both.
function test_collections_rows_one_record_delete_keeps_a_shared_row()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_writes.php');
	pg_assert_true(strpos($source, 'pg_coll_rows_held_ids(array($form_id), true)') !== false, 'the record delete asks for the rows that go');

	if (!($out = _collections_rows_one_record())) return;

	pg_assert_same(array(1), $out['delete']['11'], 'the first record');
	pg_assert_same(array(2), $out['delete']['12'], 'the second record');
	pg_assert_same(array(1, 2, 3), $out['delete']['both'], 'both at once');
	pg_assert_same(array(2, 3), $out['delete']['12 last'], 'the last record that lists it');
	pg_assert_same(array(1, 3), $out['delete']['all'], 'every row listed');
}
