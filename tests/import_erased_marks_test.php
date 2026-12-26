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

if (!defined('ENCRYPTION_KEY')) {
	define('ENCRYPTION_KEY', 'a key of the test');
}

function import_marks_test_path()
{
	$path = tempnam(sys_get_temp_dir(), 'pgmark');
	unlink($path);
	register_shutdown_function(function () use ($path) {
		@unlink($path);
	});

	return $path;
}

function test_import_mark_digest()
{
	$digest = pg_import_mark_digest('ada@x.test', 'secret');

	pg_assert_same(1, preg_match('/^[0-9a-f]{64}$/D', $digest), 'a hash');
	pg_assert_same($digest, pg_import_mark_digest(' ADA@X.test ', 'secret'), 'letter case does not count');
	pg_assert_true($digest !== pg_import_mark_digest('ada@x.test', 'other'), 'it is keyed');
	pg_assert_same('', pg_import_mark_digest('ada@x.test', ''), 'none without a secret');
	pg_assert_same('', pg_import_mark_digest('ada', 'secret'), 'none for no address');
}

function test_import_marked_rows()
{
	$marks = array(pg_import_mark_digest('ada@x.test'));

	foreach (array('ada@x.test', 'ADA@x.test', ' ada@x.test ', 'Ada <ada@x.test>', 'mailto:ada@x.test', 'bob@x.test; ada@x.test.', "ada@x.test\nbob@x.test", '"ada@x.test"') as $cell) {
		pg_assert_true(pg_import_marked($marks, array('Ada', $cell)), 'names them: ' . $cell);
	}

	foreach (array('', 'ada', 'bada@x.test', 'ada@x.test.tr', 'ada@x.testing', 'x.ada@x.test', 'ada @x.test') as $cell) {
		pg_assert_false(pg_import_marked($marks, array('Ada', $cell)), 'somebody else: ' . $cell);
	}

	pg_assert_true(pg_import_marked($marks, array('a' => array('b' => array('ada@x.test')))), 'however deep');
	pg_assert_true(pg_import_marked($marks, array('ada@x.test'), true), 'a cell that is the address');
	pg_assert_false(pg_import_marked($marks, array('Write to ada@x.test today'), true), 'a text that holds it is no such cell');
	pg_assert_false(pg_import_marked(array(), array('ada@x.test')), 'no mark');
}

function test_import_marks_are_added_read_and_taken_back()
{
	$path = import_marks_test_path();
	$ada = pg_import_mark_digest('ada@x.test');
	$bob = pg_import_mark_digest('bob@x.test');

	pg_assert_same(array(), pg_import_marks_read($path), 'none without a file');
	pg_assert_same(array($ada), pg_import_marks_add($path, array($ada)), 'one is new');
	pg_assert_same(array($bob), pg_import_marks_add($path, array($ada, $bob)), 'the other one');
	pg_assert_same(array($ada, $bob), pg_import_marks_read($path), 'both');
	pg_assert_false(strpos((string) file_get_contents($path), '@') !== false, 'no address in it');
	pg_import_marks_take($path, array($bob));
	pg_assert_same(array($ada), pg_import_marks_read($path), 'only what was added is taken back');
	pg_assert_same(null, pg_import_marks_add($path . '/no/folder', array($ada)), 'one that cannot be written says so');
}

// The erasure waits for the row another process is writing.
function test_import_mark_waits_for_the_row_at_hand()
{
	$path = import_marks_test_path();
	$code = 'define("PG_FUNCTIONS_DIR", ' . var_export(PG_FUNCTIONS_DIR, true) . '); require(PG_FUNCTIONS_DIR . "/includes/fn/import_erased_marks.php");'
		. '$held = pg_import_mark_hold(' . var_export($path, true) . '); echo "held\n"; usleep(400000); file_put_contents(' . var_export($path . '.row', true) . ', count(pg_import_marks_read(' . var_export($path, true) . '))); fclose($held);';
	$process = proc_open(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($code), array(1 => array('pipe', 'w')), $pipes);
	pg_assert_same("held\n", fgets($pipes[1]), 'a row is being written');
	pg_import_marks_add($path, array(pg_import_mark_digest('ada@x.test')));
	clearstatcache();
	pg_assert_true(is_file($path . '.row'), 'the erasure goes on once it is');
	fclose($pipes[1]);
	proc_close($process);
	@unlink($path . '.row');
}

function test_import_erased_count_text()
{
	pg_assert_same('', pg_import_erased_count_text(0), 'nothing to say');
	pg_assert_same("1 row skipped: this person's data was erased.", pg_import_erased_count_text(1), 'one');
	pg_assert_same('2 rows skipped: the data of the people in them was erased.', pg_import_erased_count_text(2), 'more');
}

function test_import_item_digests_by_kind()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_imports.php');
	$ada = array(pg_import_mark_digest('ada@x.test'));

	pg_assert_same($ada, pg_import_item_digests(array('kind' => 'contact', 'data' => array('columns' => array('col_4' => 'ada@x.test')))), 'a customer, in whichever column');
	pg_assert_same($ada, pg_import_item_digests(array('kind' => 'user', 'data' => array('email' => 'ada@x.test'))), 'an author');
	pg_assert_same($ada, pg_import_item_digests(array('kind' => 'comment', 'data' => array('email' => 'ada@x.test', 'message' => 'bob@x.test'))), 'who wrote a comment, not whom it names');
	pg_assert_same($ada, pg_import_item_digests(array('kind' => 'record', 'data' => array('columns' => array('col_1' => 'ada@x.test', 'col_2' => 'Write to bob@x.test')))), 'a field that is an address');
	pg_assert_same(array(), pg_import_item_digests(array('kind' => 'record', 'data' => array('body' => 'ada@x.test', 'author' => array('email' => 'ada@x.test')))), 'an article stays, whoever wrote it');
	pg_assert_same(array(), pg_import_item_digests(array('kind' => 'product', 'data' => array('sku' => 'ada@x.test'))), 'a product is nobody\'s');
}

// The ERP accounts file: the row is left out by any cell, also of a column
// that is not mapped, and no other row counts as its repeat.
function test_import_marked_row_of_the_accounts_file()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/erp/import.php');
	$rows = array(array('line' => 2, 'cells' => array('Ada', 'ada@x.test')));
	$plan = erp_import_plan($rows, array(0 => 'title', 1 => ''), array(), array(pg_import_mark_digest('ada@x.test')));

	pg_assert_true($plan[0]['erased'], 'left out');
	pg_assert_same(array(), $plan[0]['account'], 'nothing of the row is kept in the plan');

	$run = pg_test_function_source('erp_import_run');
	pg_assert_true(strpos($run, 'pg_import_mark_hold(') < strpos($run, 'erp_tx_begin()'), 'held before the batch');
	pg_assert_true(strpos($run, 'fclose($held)') > strpos($run, 'erp_tx_commit()'), 'until it is on file');
}

function test_import_marked_rows_of_a_workbook()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_import_run.php');
	$book = import_marks_test_path();
	file_put_contents($book, 'PK');
	pg_sheet_import_made($book);
	pg_sheet_import_made($book . '.erased');
	pg_import_marks_add($book . '.erased', array(pg_import_mark_digest('ada@x.test')));
	$handle = fopen('php://temp', 'w+b');
	$total = pg_list_run_keep_rows($handle, array(2 => array('Ada', 'ada@x.test'), 3 => array('Bob', 'bob@x.test')), array(0));
	rewind($handle);

	pg_assert_same(2, $total, 'the place is kept');
	pg_assert_same("[2,null]\n[3,{\"0\":\"Bob\"}]\n", stream_get_contents($handle), 'nothing else of the row, also when the address is in a column that is not read');
	@unlink($book . '.erased');
	@unlink($book);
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
