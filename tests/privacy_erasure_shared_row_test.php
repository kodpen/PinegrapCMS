<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the rule that an erasure leaves a row where another record keeps
 * it: the row is no part of what goes, nor are the rows it lists itself, and
 * "Where the name may still stand" names it; its record no longer points to
 * the person and keeps another sender; it goes when every record that lists it
 * goes; the rows of an ordinary record go with it; the export's list is whole.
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
function _privacy_erasure_shared_row()
{
	static $out = null;

	if ($out === null) {
		$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/privacy_erasure_shared_row_run.php') . ' 2>&1');
		$out = json_decode($output, true);
		pg_assert_true(is_array($out), 'the run answers: ' . substr($output, 0, 500));
	}

	return empty($out['skipped']) ? $out : null;
}

function test_privacy_erasure_leaves_a_row_another_record_keeps()
{
	if (!($out = _privacy_erasure_shared_row())) return;

	pg_assert_same(array(1, 6, 11), $out['first']['go'], 'the record, its own row and that row\'s row');
	pg_assert_same(array(3), $out['first']['stay']);
	pg_assert_same(array(2, 12), $out['second']['go'], 'the other record in its place');
	pg_assert_same(array(3), $out['second']['stay']);
	pg_assert_same(array(1, 6, 11), $out['first, row too']['go'], 'a row under the person\'s own account stays too');
	pg_assert_same(array(3), $out['first, row too']['stay']);
}

function test_privacy_erasure_names_the_row_that_stays()
{
	if (!($out = _privacy_erasure_shared_row())) return;

	$left = array('shared_rows' => array('rows' => 1, 'more' => false, 'ids' => array(3)));
	pg_assert_same($left, $out['first']['left']);
	pg_assert_same($left, $out['first, row too']['left']);
	pg_assert_same(array(), $out['both']['left']);
	pg_assert_same(array(), $out['ordinary']['left']);
}

function test_privacy_erasure_cuts_the_person_off_a_row_that_stays()
{
	if (!($out = _privacy_erasure_shared_row())) return;

	pg_assert_same(array(1, 3, 4, 5, 6), $out['linked']['before'], 'the count of the dry run');
	pg_assert_same(array(), $out['linked']['after']);
	pg_assert_same(array(), $out['linked']['nobody']);
	// id, account, contact, last editor, address, referrer, address name.
	pg_assert_same(array(
		'1 0 0 0 0  a',
		'2 2 20 2 7 r a',
		'3 2 0 2 7 r a',
		'4 0 20 2 0  a',
		'5 0 0 0 0  a',
		'6 2 0 0 7 r a',
		'7 0 0 0 7 r a',
		'8 1 10 1 7 r a',
	), $out['linked']['rows'], 'another sender stays, a row outside the list is not touched');

	pg_assert_same(array(), array_diff(array('user_id', 'contact_id', 'last_modified_user_id'), array_keys(pg_privacy_erase_tables()['shared_rows']['fields'])));
	pg_assert_same(array('deleted' => array(), 'kept' => array(), 'shared' => array(), 'answered' => array()),
		pg_privacy_request_gather_lists('erase', array('tables' => array('shared_rows' => array('action' => 'anonymise', 'rows' => 1)))), 'no law keeps the row');
}

function test_privacy_export_holds_what_the_records_list()
{
	if (!($out = _privacy_erasure_shared_row())) return;

	pg_assert_same(array(1, 3, 6, 7, 11), $out['first']['listed'], 'the shared row and the rows it lists too');
	pg_assert_same(array(4, 5, 13), $out['ordinary']['listed']);
	pg_assert_true(strpos(pg_test_function_source('pg_privacy_export_collect'), 'pg_privacy_erase_scope($found, true)') !== false, 'the export asks for the full list');
}

function test_the_forms_rule_takes_a_shared_row_with_its_last_record()
{
	if (!($out = _privacy_erasure_shared_row())) return;

	// The rule takes one submission at a time.
	pg_assert_same(array(3), $out['first']['stay']);
	pg_assert_same(array(2, 3, 7, 12), $out['second, first gone']['go']);
	pg_assert_same(array(), $out['second, first gone']['stay']);
	pg_assert_true(strpos(pg_test_function_source('pg_privacy_rule_one'), 'pg_privacy_erase_form_scope(array($id), $sender)') !== false);
	pg_assert_true(!in_array('shared_rows', pg_privacy_rule_entries('forms'), true), 'the sender is not erased and stays the sender');
}

function test_privacy_erasure_takes_a_row_with_all_its_records()
{
	if (!($out = _privacy_erasure_shared_row())) return;

	pg_assert_same(array(1, 2, 3, 6, 7, 11, 12), $out['both']['go']);
	pg_assert_same(array(), $out['both']['stay']);
}

function test_privacy_erasure_takes_the_rows_of_an_ordinary_record()
{
	if (!($out = _privacy_erasure_shared_row())) return;

	pg_assert_same(array(4, 5, 13), $out['ordinary']['go']);
	pg_assert_same(array(), $out['ordinary']['stay']);
	pg_assert_same(array(3, 7), $out['row alone']['go'], 'a submission of the person with rows of its own');
	pg_assert_same(array(), $out['none']['go']);
	pg_assert_same(array(11), $out['failed read'], 'a failed read ends the search');
}
