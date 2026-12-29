<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the prices and stock sent to Google Merchant Center product by
 * product (connectors/merchant_center.php, sync.php): what the other products
 * are told while the call of one gets an error each time.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// product id => array(status, attempts), and the calls made.
function merchant_push_bad_product_run($answers, $passes)
{
	$lines = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/marketplace_queue_run.php') . ' merchant '
		. escapeshellarg($answers) . ' ' . (int) $passes . ' 2>&1', $lines);
	$out = json_decode(implode("\n", $lines), true);

	pg_assert_true(is_array($out), 'the scenario ran: ' . implode("\n", $lines));

	$rows = array();
	foreach ($out['queue'] as $row) {
		$rows[(int) $row['product_id']] = array($row['status'], (int) $row['attempts']);
	}

	return array($rows, $out['told']);
}

// First in the batch it used up the attempts of all; after another it was
// asked first on the next pass, with the same end.
function test_merchant_push_bad_product_keeps_nobody_waiting()
{
	foreach (array(1, 3, 5) as $bad) {
		list($rows, $told) = merchant_push_bad_product_run($bad . '=500', 1);

		foreach ($rows as $product => $row) {
			pg_assert_same(($product === $bad) ? array('waiting', 1) : array('done', 1), $row, 'product ' . $product . ' beside ' . $bad);
		}
		pg_assert_same(5, count($told), 'each is sent once');
	}

	list($rows, $told) = merchant_push_bad_product_run('3=500', 8);
	pg_assert_same(array('failed', 6), $rows[3], 'only its own attempts run out');
	pg_assert_same(4 + 6, count($told), 'the good ones are not sent again');
}

function test_merchant_push_bad_product_a_service_that_is_down_is_not_asked_for_each()
{
	list($rows, $told) = merchant_push_bad_product_run('all=503', 1);

	pg_assert_same(3, count($told));
	pg_assert_same(array_fill(1, 5, array('waiting', 1)), $rows);
}

function test_merchant_push_bad_product_an_answer_for_the_account_stops_the_pass()
{
	list($rows, $told) = merchant_push_bad_product_run('2=429', 1);

	pg_assert_same(array('1:200', '2:429'), $told);
	pg_assert_same(array('waiting', 0), $rows[2], 'a rate limit counts no attempt');
	pg_assert_same(array('waiting', 0), $rows[5]);

	list($rows, $told) = merchant_push_bad_product_run('all=403', 1);
	pg_assert_same(array('1:403'), $told);
	pg_assert_same('failed', $rows[5][0]);
}
