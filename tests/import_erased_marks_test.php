<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests of the mark an erasure leaves beside an import that waits or runs
 * (includes/fn/import_erased_marks.php) and of the importers that read it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/import_erased_marks.php');

// The parts that need the site's key, which the other tests run without.
function test_import_erased_marks_with_a_key()
{
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/import_erased_marks_run.php') . ' 2>&1', $lines);
	$checks = json_decode(implode("\n", $lines), true);
	pg_assert_true(is_array($checks) && (count($checks) > 40), 'the run answers: ' . substr(implode("\n", $lines), 0, 800));

	foreach ((array) $checks as $check) {
		pg_assert_same($check[0], $check[1], $check[2]);
	}
}

function test_import_erased_count_text()
{
	pg_assert_same('', pg_import_erased_count_text(0), 'nothing to say');
	pg_assert_same("1 row skipped: this person's data was erased.", pg_import_erased_count_text(1), 'one');
	pg_assert_same('2 rows skipped: the data of the people in them was erased.', pg_import_erased_count_text(2), 'more');
}

// Before the first reading it is asked whether an import goes on; once none
// does, the person is read again.
function test_privacy_erase_holds_the_imports_first()
{
	$erase = pg_test_function_source('pg_privacy_erase');

	pg_assert_true(strpos($erase, 'pg_privacy_imports_wait()') < strpos($erase, 'pg_privacy_export_find($input)'), 'asked before the first reading');
	pg_assert_true(strpos($erase, 'pg_privacy_imports_hold($scope)') < strpos($erase, 'pg_privacy_erase($input, $operator, true, $let_through, $held)'), 'then read again');
	pg_assert_true(strpos($erase, 'pg_privacy_imports_hold($scope)') < strpos($erase, 'pg_privacy_erase_run($scope, true)'), 'before anything is written');
}

function test_erp_import_holds_the_mark_for_a_batch()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/erp/import.php');
	$run = pg_test_function_source('erp_import_run');
	pg_assert_true(strpos($run, 'pg_import_mark_hold(') < strpos($run, 'erp_tx_begin()'), 'held before the batch');
	pg_assert_true(strpos($run, 'fclose($held)') > strpos($run, 'erp_tx_commit()'), 'until it is on file');
}
