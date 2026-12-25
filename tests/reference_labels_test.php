<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the name of a stored product or page answer
 * (pg_sw_feed_reference_label(), includes/fn/reference_labels.php): read by
 * its id however many newer ones there are, what the reader may not be told
 * stays without a name, and a list is read together.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

/**
 * The names of $ask (array(kind, id) each) in a shop of ten products and
 * five pages, $newer more of both on top. Null without pdo_sqlite.
 */
function _reference_labels_run(array $ask, $newer = 0, array $bars = array(), $recycled = true)
{
	$products = array(
		array(1, 'RC-1', 'Rain coat', '1', '0'),
		array(2, 'HAT-2', '', '1', '0'),
		array(3, 'OLD-3', 'Withdrawn boots', '0', '0'),
		array(4, 'BIN-4', 'Binned gloves', '1', '1'),
		array(5, 'SH-S', 'Shirt', '1', '0'),
		array(6, 'SH-M', 'Shirt', '1', '0'),
		array(7, 'SC-7', 'Scarf', '1', '0'),
		array(8, 'SC-8', 'Scarf', '0', '0'),
		array(9, "O'NEIL", "O'Neil's cap", '1', '0'),
		array(10, '', '', '1', '0'),
	);
	$pages = array(array(1, 'about', 1), array(2, 'board-minutes', 2), array(3, 'last-year', 3), array(4, 'thrown-away', 4), array(5, 'contact', 1));

	for ($i = 1; $i <= $newer; $i++) {
		$products[] = array(1000 + $i, 'N-' . $i, 'New product ' . $i, '1', '0');
		$pages[] = array(1000 + $i, 'new-page-' . $i, 1);
	}

	$output = shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/reference_labels_run.php') . ' '
		. escapeshellarg((string) json_encode(array('products' => $products, 'pages' => $pages, 'recycled' => $recycled, 'bars' => $bars, 'ask' => $ask))) . ' 2>&1');
	$seen = json_decode((string) $output, true);

	if (!is_array($seen)) {
		return array('labels' => array((string) $output), 'bars' => array(), 'queries' => -1);
	}

	return empty($seen['skipped']) ? $seen : null;
}

function test_reference_labels_in_a_large_shop()
{
	$seen = _reference_labels_run(array(array('product', 1), array('page', 1), array('product', 1005)), 510);

	if ($seen === null) {
		pg_assert_true(true, 'no pdo_sqlite on this runner');
		return;
	}

	pg_assert_same(array('Rain coat', 'about', 'New product 5'), $seen['labels'], 'an answer older than the newest 500 has its name');
}

// The same answers whether the shop is small, where the pick list held
// them all, or large.
function test_reference_labels_keep_what_the_reader_may_not_see()
{
	$ask = array(
		array('product', 2), array('product', 3), array('product', 4), array('product', 5), array('product', 7), array('product', 9),
		array('product', 10), array('product', 99), array('product', '01'), array('product', 'abc'), array('product', '99999999999999999999'),
		array('page', 2), array('page', 3), array('page', 4), array('page', 5), array('number', 5),
	);
	$expected = array(
		'HAT-2', null, null, 'Shirt (5)', 'Scarf', "O'Neil's cap",
		'10', null, null, null, null,
		null, null, null, 'contact', null,
	);

	foreach (array(0, 510) as $newer) {
		$seen = _reference_labels_run($ask, $newer);

		if ($seen === null) {
			pg_assert_true(true, 'no pdo_sqlite on this runner');
			return;
		}

		pg_assert_same($expected, $seen['labels'], $newer . ' newer: disabled, binned, unknown and closed ones have no name; a shared name has its id');
	}

	$seen = _reference_labels_run(array(array('product', 4)), 0, array(), false);
	pg_assert_same(array('Binned gloves'), $seen['labels'], 'before the recycle bin column there is no bin');
}

function test_reference_labels_read_a_list_together()
{
	$bars = array('1', '2', '3', '5', '6', '7, 9');
	$seen = _reference_labels_run(array(array('product', 1), array('product', 3)), 510, $bars);

	if ($seen === null) {
		pg_assert_true(true, 'no pdo_sqlite on this runner');
		return;
	}

	pg_assert_same(array('Rain coat', 'HAT-2', '3', 'Shirt (5)', 'Shirt (6)', "Scarf, O'Neil's cap"), $seen['bars'], 'the Summary names each bar');
	pg_assert_same(2, $seen['queries'], 'one query for the ids, one for their namesakes, nothing again for a name known or refused');
}
