<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The first batch of a list: a search with no result, or with less than one
 * batch, is read once; the rows are counted only when there is a next batch.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

/** @return array|null the helper's answer; null where it cannot run */
function pg_test_list_first_batch(array $case)
{
	if (!function_exists('exec') || !extension_loaded('pdo_sqlite')) {
		return null;
	}

	$lines = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/list_table_first_batch_run.php') . ' ' . escapeshellarg(json_encode($case)) . ' 2>&1', $lines);
	$answer = json_decode(implode("\n", $lines), true);
	pg_assert_true(is_array($answer), implode("\n", $lines));

	return $answer;
}

function test_list_first_batch_that_holds_the_list_is_read_once()
{
	foreach (array('nowhere' => array(), 'rare' => array('4', '8', '12'), '' => array_map('strval', range(1, 12))) as $word => $ids) {
		$a = pg_test_list_first_batch(array('word' => $word, 'batch' => 12));

		if ($a === null) {
			return;
		}

		sort($a['page']['ids'], SORT_NUMERIC);
		pg_assert_same(1, $a['queries'], 'one read for "' . $word . '"');
		pg_assert_same($ids, $a['page']['ids']);
		pg_assert_same(count($ids), $a['page']['total'], 'the total is the rows read');
		pg_assert_same($ids ? 12 : null, $a['page']['newest'], 'the highest id a whole-list selection goes up to');
		pg_assert_true($a['page']['counted']);
		pg_assert_false($a['page']['more']);
	}
}

function test_list_first_batch_with_a_next_one_is_counted()
{
	$a = pg_test_list_first_batch(array('word' => '', 'batch' => 5));

	if ($a === null) {
		return;
	}

	pg_assert_same(array(2, 1), array($a['queries'], $a['counts']));
	pg_assert_same(array(5, true, 12, 12, true), array(count($a['page']['ids']), $a['page']['more'], $a['page']['total'], $a['page']['newest'], $a['page']['counted']), 'counted over the whole list');

	$a = pg_test_list_first_batch(array('word' => '', 'batch' => 5, 'created' => true));
	pg_assert_same(array(12, null), array($a['page']['total'], $a['page']['newest']), 'a list with a creation time names no id');

	$a = pg_test_list_first_batch(array('word' => 'rare', 'batch' => 12, 'created' => true));
	pg_assert_same(array(3, null), array($a['page']['total'], $a['page']['newest']));
}

function test_list_next_batch_and_a_failed_read()
{
	$a = pg_test_list_first_batch(array('word' => '', 'batch' => 5, 'next' => true));

	if ($a === null) {
		return;
	}

	pg_assert_same(array(1, null, false), array($a['queries'], $a['page']['total'], $a['page']['counted']), 'a later batch is never counted');

	foreach (array(1, 2) as $fail) {
		$a = pg_test_list_first_batch(array('word' => '', 'batch' => 5, 'fail' => $fail));
		pg_assert_same(false, $a['page'], 'query ' . $fail . ' failed');
	}

	$a = pg_test_list_first_batch(array('word' => '', 'batch' => 5, 'all' => true));
	pg_assert_same(array(1, 12, false), array($a['queries'], $a['page']['total'], $a['page']['more']), 'a list printed whole');
}

// A source read as branches counts each of them: also only when needed.
function test_list_first_batch_of_branches()
{
	foreach (array('nowhere' => array(), 'rare' => array('4', '8', '12')) as $word => $ids) {
		$a = pg_test_list_first_batch(array('word' => $word, 'batch' => 5, 'branches' => true));

		if ($a === null) {
			return;
		}

		sort($a['page']['ids'], SORT_NUMERIC);
		pg_assert_same(array(1, $ids, count($ids)), array($a['queries'], $a['page']['ids'], $a['page']['total']), $word);
	}

	$a = pg_test_list_first_batch(array('word' => '', 'batch' => 5, 'branches' => true));
	pg_assert_same(array(2, 5, true, 12), array($a['queries'], count($a['page']['ids']), $a['page']['more'], $a['page']['total']));

	foreach (array(1, 2) as $fail) {
		$a = pg_test_list_first_batch(array('word' => '', 'batch' => 5, 'branches' => true, 'fail' => $fail));
		pg_assert_same(false, $a['page'], 'query ' . $fail . ' failed');
	}
}
