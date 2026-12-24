<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for advance orders that wait for their day: what the pick waves
 * (includes/fn/pick_waves.php) and the automatic carrier label
 * (includes/fn/shipment_label_auto.php) ask the database, and the day an
 * address counts from. No database is reached.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/pick_pack.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/pick_waves.php');

function preorder_address_wait_test_body($file, $function)
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/' . $file);
	$start = strpos($source, 'function ' . $function . '(');

	return ($start === false) ? '' : substr($source, $start, (int) strpos($source, "\n}\n", $start) - $start);
}

function test_preorder_address_wait_wave_leaves_it_out()
{
	$body = preorder_address_wait_test_body('pick_waves.php', 'pg_pick_waiting_addresses');

	pg_assert_contains('pg_preorder_address_waits_sql(', $body, 'an address with only unreleased books is not picked');
	pg_assert_contains('$ship_to_ids === null', $body, 'a scanned order still opens');
}

function test_preorder_address_wait_ship_by_counts_from_the_day()
{
	$paid = mktime(10, 0, 0, 11, 1, 2026);
	$out = mktime(0, 0, 0, 12, 15, 2026);

	pg_assert_same(mktime(0, 0, 0, 12, 17, 2026), pg_pick_waiting_ship_by(0, $paid, $out, 2), 'two handling days after the book is out');
	pg_assert_same(mktime(0, 0, 0, 11, 3, 2026), pg_pick_waiting_ship_by(0, $paid, 0, 2), 'an order from stock counts from its payment');
	pg_assert_same($out, pg_pick_waiting_ship_by(mktime(0, 0, 0, 11, 5, 2026), $paid, $out, 2), 'its own ship date before the day is the day');
	pg_assert_same(mktime(0, 0, 0, 12, 20, 2026), pg_pick_waiting_ship_by(mktime(0, 0, 0, 12, 20, 2026), $paid, $out, 2), 'a later ship date stays');
}
