<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * An eBay account deletion notice about a member whose contact number was
 * given again: the earlier holder's orders are left out of the privacy
 * request and staff read how many (includes/fn/ebay.php). A notice that
 * concerns this shop always leaves a line.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_ebay_deletion_leaves_out_an_earlier_holders_orders()
{
	$lines = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/ebay_deletion_orders_run.php') . ' 2>&1', $lines);
	$got = json_decode(implode("\n", $lines), true);

	if (is_array($got) && !empty($got['skipped'])) {
		pg_assert_true(true, 'no pdo_sqlite on this runner');
		return;
	}

	pg_assert_true(is_array($got), 'the run answers: ' . implode(' ', $lines));

	if (!is_array($got)) {
		return;
	}

	$check = 'A person should check the orders.';

	$one = $got['has_one']['request'][0] ?? array('email' => '', 'message' => '');
	pg_assert_same('ada.order@example.test', $one['email'], 'the address of the member\'s own order');
	pg_assert_contains('Their orders here: 1003.', $one['message']);
	pg_assert_contains('before day 500: 2. ' . $check, $one['message'], 'how many were left out, and before which day');

	$none = $got['has_none']['request'][0] ?? array('email' => '', 'message' => '');
	pg_assert_same('bea@example.test', $none['email'], 'no order of theirs: the card\'s address');
	pg_assert_contains('before day 500: 2. ' . $check, $none['message']);

	foreach (array('1001', '1002', '1004', '1005', 'cem@') as $others) {
		pg_assert_false(strpos($one['message'] . $none['message'], $others) !== false, 'nothing of the earlier holder: ' . $others);
	}

	pg_assert_same(array(), $got['no_address']['request'], 'no address to ask with');
	pg_assert_same(array('marketplace_no_address no_address'), $got['no_address']['bell'], 'the bell names the member all the same');

	$once = $got['once']['request'][0] ?? array('email' => '', 'message' => '');
	pg_assert_same('ten@example.test', $once['email']);
	pg_assert_contains('Their orders here: 1007.', $once['message'], 'a number given once: every order');
	pg_assert_false(strpos($once['message'], $check) !== false, 'nothing was left out');

	pg_assert_same(array('marketplace 1', 'marketplace_none_named 1', 'marketplace 1'), array($got['has_one']['bell'][0], $got['has_none']['bell'][0], $got['once']['bell'][0]), 'the bell says that orders are named only when one is');

	foreach (array('only_a_card', 'unknown') as $stranger) {
		pg_assert_same(array('request' => array(), 'bell' => array(), 'twice' => 0), $got[$stranger], 'no eBay order here: ' . $stranger);
	}

	foreach (array('has_one', 'has_none', 'once', 'no_address') as $member) {
		pg_assert_same(1, count($got[$member]['bell']), $member . ' is told once');
		pg_assert_same(0, $got[$member]['twice'], $member . ' is not told again');
	}
}
