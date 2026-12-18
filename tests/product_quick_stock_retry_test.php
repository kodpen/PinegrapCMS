<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Products list's stock refusal (product_builder.php,
 * pg_pb_quick_stock_changed_answer()) and the list driver's reading of it
 * (assets/js/pg_list_table_edit.js, refusedStored()): a stock cell refused
 * because the count moved takes the stored count as its opening value, so
 * the next count typed is judged against that stock and saved.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/product_builder.php');

function test_quick_stock_refusal_carries_the_stored_count()
{
	$answer = pg_pb_quick_stock_changed_answer('7');

	pg_assert_same(false, $answer['ok'], 'refused');
	pg_assert_same('changed', $answer['code'], 'the code stays changed');
	pg_assert_same(pg_pb_quick_stock_changed_text(7), $answer['message'], 'the message stays as it was');
	pg_assert_same('7', $answer['stored'], 'the stored count, as the cell holds it');
	pg_assert_same('0', pg_pb_quick_stock_changed_answer(null)['stored'], 'a missing count reads as 0');
}

function test_quick_stock_retry_after_refusal_is_saved()
{
	// Drawn with 10, a sale took it to 7: 12 over 10 is refused; 9 over
	// the reported 7 is written.
	$answer = pg_pb_quick_stock_changed_answer(7);

	pg_assert_same('conflict', pg_pb_stock_save_action('12', '10', 7), 'the first count is refused');
	pg_assert_same('write', pg_pb_stock_save_action('9', $answer['stored'], 7), 'the retry over the reported count is saved');
}

function test_quick_update_answers_both_refusals_with_the_stored_count()
{
	$function = new ReflectionFunction('pg_pb_quick_update');
	$body = implode('', array_slice(file($function->getFileName()), $function->getStartLine() - 1, $function->getEndLine() - $function->getStartLine() + 1));

	pg_assert_same(2, substr_count($body, 'pg_pb_quick_stock_changed_answer('), 'the read check and the guarded write both answer with the stored count');
	pg_assert_same(false, strpos($body, "'code' => 'changed'") !== false, 'no refusal without the count');
}

function test_list_driver_takes_the_stored_count_of_a_refusal()
{
	$out = array();
	$code = 1;

	if (!function_exists('exec')) {
		return;
	}

	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return;
	}

	$file = tempnam(sys_get_temp_dir(), 'pgqs');
	file_put_contents($file, "var window = {};\n" . file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_list_table.js')
		. "\n" . file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_list_table_edit.js')
		. "\nvar T = window.PGListTable;\nconsole.log(JSON.stringify(["
		. "T.refusedStored({ ok: false, code: 'changed', message: 'm', stored: '7' }),"
		. "T.refusedStored({ ok: false, code: 'changed', message: 'm', stored: 4 }),"
		. "T.refusedStored({ ok: false, message: 'm' }),"
		. "T.refusedStored({ ok: false, message: 'm', stored: null }),"
		. "T.refusedStored({ ok: false, message: 'm', stored: { a: 1 } }),"
		. "T.refusedStored({ ok: true, stored: '3' }),"
		. "T.refusedStored(null)"
		. "]));\n");
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	pg_assert_same(0, $code, 'the Node script runs: ' . implode("\n", array_slice($out, 0, 8)));
	pg_assert_same(array('7', '4', null, null, null, null, null), json_decode(implode("\n", $out), true), 'only a refusal naming a stored text or number is taken');
}
