<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the day told of an address that waits for a pre-order whose day
 * was moved (includes/fn/preorder_address_day.php): in the Shipping Report,
 * in the order lists its headings open and in GET /orders/{id}.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/preorder.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/preorder_address_day.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/shipping_report.php');

/** tests/helpers/preorder_address_day_run.php, run once. Null without pdo_sqlite. */
function _preorder_address_day_run()
{
	static $answer = null;

	if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		pg_assert_true(true, 'no pdo_sqlite on this runner');

		return null;
	}

	if ($answer === null) {
		$out = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/preorder_address_day_run.php') . ' 2>&1');
		$answer = json_decode($out, true);
		pg_assert_true(is_array($answer), 'the run answers: ' . substr($out, 0, 400));
		$answer = (array) $answer;
	}

	return $answer;
}

function test_preorder_address_day_of_each_address()
{
	$run = _preorder_address_day_run();

	if (!$run) {
		return;
	}

	$expected = array(
		'put off' => array('2027-03-10', '2027-03-16', true),
		'put off, no delivery day' => array('2027-03-10', '', true),
		'put off, no ship date' => array('', '', false),
		'never moved' => array('2027-03-08', '2027-03-12', true),
		'moved earlier' => array('2027-03-22', '2027-03-26', true),
		'a later day typed' => array('2027-03-25', '2027-03-30', true),
		'from stock' => array('2027-01-18', '2027-01-22', false),
		'stock beside it' => array('2027-01-18', '2027-03-10', true),
		'stock beside it was sent' => array('2027-03-10', '2027-03-18', true),
		'the goods were given' => array('2027-01-20', '2027-01-26', false),
		'a part was given' => array('2027-03-10', '2027-03-16', true),
		'set, the later part' => array('2027-04-01', '2027-04-07', true),
		'taken off by hand' => array('2027-01-20', '2027-01-26', false),
	);

	foreach ($expected as $name => $dates) {
		pg_assert_same($dates, $run['dates'][$name], $name);
	}

	pg_assert_true($run['kept'], 'the dates on the order are not written');
}

// The rule is asked address by address and, for a list, in SQL: both name the
// same day, and the SQL names no address whose date stands.
function test_preorder_address_day_list_and_address_agree()
{
	$run = _preorder_address_day_run();

	if (!$run) {
		return;
	}

	$moved = array('put off', 'put off, no delivery day', 'stock beside it was sent', 'a part was given', 'a part was sent', 'set, the later part', 'cancelled');
	pg_assert_same($moved, array_keys($run['moved']), 'the addresses told by another day');

	foreach ($run['moved'] as $name => $day) {
		pg_assert_same($run['dates'][$name][0], $day, $name . ': one day');
	}
}

function test_preorder_address_day_report_and_its_lists()
{
	$run = _preorder_address_day_run();

	if (!$run) {
		return;
	}

	pg_assert_same(array('after' => 16, 'before' => 7, 'no_date' => 1), $run['report']['unshipped'], 'units that wait are not overdue');
	pg_assert_same(array('after' => 18, 'before' => 12, 'no_date' => 1), $run['report']['any'], 'what was sent stays on its date');
	pg_assert_same(array('before' => 7), $run['report']['shipped'], 'nothing sent is ahead');

	$before = array('from stock', 'stock beside it', 'the goods were given', 'a parcel stands for it', 'taken off by hand');
	$after = array('put off', 'put off, no delivery day', 'never moved', 'moved earlier', 'a later day typed', 'stock beside it was sent', 'a part was given', 'a part was sent', 'set, the later part');

	pg_assert_same(array('before' => $before, 'after' => $after), $run['lists']['unshipped'], 'the lists of Unshipped');
	pg_assert_same($after, $run['lists']['any']['after'], 'After');
	pg_assert_same(array('from stock', 'stock beside it', 'stock beside it was sent', 'the goods were given', 'a part was sent', 'a parcel stands for it', 'taken off by hand'), $run['lists']['any']['before'], 'Before, with what was sent on that date');
}

function test_preorder_address_day_asks_little_without_a_preorder()
{
	$run = _preorder_address_day_run();

	if (!$run) {
		return;
	}

	pg_assert_same('', $run['idle'][0], 'no address is told by another day');
	pg_assert_same(1, $run['idle'][1], 'one question');
	pg_assert_same("(ship_tos.ship_date >= '2027-01-01') AND (ship_tos.ship_date <= '2027-01-31')", $run['idle'][2], 'the list reads the stored date as before');
	pg_assert_true(strpos(pg_shipping_report_sql('shipped', '2027-02-01', '2027-02-14', true, true, 'SELECT 1 AS ship_to_id, 1 AS day'), 'moved') === false, 'units that were sent ask no day of now');
}

function test_preorder_address_day_in_the_api()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/orders.php');

	$row = array('id' => 0, 'ship_date' => '2027-01-20', 'delivery_date' => '2027-01-26');

	foreach (array('shipped', 'delivered', 'returned', null) as $state) {
		pg_assert_same(array('ship_date' => '2027-01-20', 'delivery_date' => '2027-01-26', 'estimated' => false), api_order_shipment_dates($row, $state), 'sent, or cancelled: as stored');
	}

	$schema = api_order_schema();
	pg_assert_same('boolean', $schema['shipments'][0]['dates_estimated'], 'the mark is declared');

	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/api/resources/orders.php');
	pg_assert_contains("(\$dates['estimated'] ? array('dates_estimated' => true) : array())", $source, 'the key is there only while the address waits');
}
