<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the rule that an erasure leaves a row where another record keeps
 * it: the row is no part of what goes, nor are the rows it lists itself, and
 * "Where the name may still stand" names it; it goes when every record that
 * lists it goes; the rows of an ordinary record go with it.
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
