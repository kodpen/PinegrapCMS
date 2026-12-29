<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A marketplace order whose import is stopped by an error
 * (includes/api/outbound/orders.php, sync.php): the orders behind it are
 * still read, and the one that stopped is either taken again or shown with
 * its half-written order, never left without a word.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/outbound/sync.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/outbound/orders.php');
require_once(__DIR__ . '/helpers/marketplace_import_stopped_run.php');

function test_marketplace_import_stopped_reads_the_orders_behind_it()
{
	pg_import_stopped\start(array('P1' => 'before'));

	pg_assert_same(array('orders' => 2, 'order_errors' => 1), pg_import_stopped\pass());
	pg_assert_same('imported', pg_import_stopped\map('P2')[0]);
	pg_assert_same('imported', pg_import_stopped\map('P3')[0]);
	pg_assert_same(true, pg_import_stopped\run::$outcome, 'the pass was read to its end');
	pg_assert_same(array(array(true, true, true), false), array(pg_import_stopped\run::$throws_seen, pg_import_stopped\run::$throws),
		'an error is thrown while a package is read, and the switch is put back');
	pg_assert_same(array('UNLOCK TABLES'), pg_import_stopped\run::$statements);
}

function test_marketplace_import_stopped_before_the_order_is_taken_again()
{
	pg_import_stopped\start(array('P1' => 'before'));
	$cursor = pg_import_stopped\cursor();
	pg_import_stopped\pass();

	$map = pg_import_stopped\map('P1');
	pg_assert_same(array('failed', 0), array($map[0], $map[1]), 'no order was written, so Try again and the next pull may take it');
	pg_assert_contains('Lock wait timeout exceeded', $map[2]);
	pg_assert_same($cursor, pg_import_stopped\cursor(), 'the next run is handed the package again');
	pg_assert_same(array(), pg_import_stopped\run::$log);

	pg_import_stopped\run::$fail = array();
	pg_assert_same(array('orders' => 1, 'order_errors' => 0), pg_import_stopped\pass());
	pg_assert_same('imported', pg_import_stopped\map('P1')[0]);
	pg_assert_same(3, (int) pg_import_stopped\db_value('SELECT COUNT(*) FROM orders'), 'each order once');
	pg_assert_same(pg_import_stopped\run::$read_to, pg_import_stopped\cursor());
}

function test_marketplace_import_stopped_cursor_does_not_wait_for_ever()
{
	pg_import_stopped\start(array('P1' => 'before'), 2000);
	pg_import_stopped\pass();

	pg_assert_same(pg_import_stopped\run::$read_to, pg_import_stopped\cursor());
	pg_assert_same(1, count(pg_import_stopped\run::$log), 'the order that is left is named once');
	pg_assert_contains('R1', pg_import_stopped\run::$log[0]);

	pg_assert_same(true, mp_sync_orders_held(array(1), 1000, 1000 + 1799));
	pg_assert_same(false, mp_sync_orders_held(array(1), 1000, 1000 + 1800));
	pg_assert_same(false, mp_sync_orders_held(array(1), 0, 1000), 'a first pull has no cursor to stay at');
	pg_assert_same(false, (bool) mp_sync_orders_held(array(), 1000, 1001));
}

function test_marketplace_import_stopped_halfway_shows_its_order_and_writes_no_second()
{
	pg_import_stopped\start(array('P1' => 'after'));

	pg_assert_same(array('orders' => 2, 'order_errors' => 1), pg_import_stopped\pass());

	$map = pg_import_stopped\map('P1');
	pg_assert_same(array('imported', 1), array($map[0], $map[1]));
	pg_assert_contains('stopped halfway', $map[2]);
	pg_assert_contains('Lock wait timeout exceeded', $map[2]);
	pg_assert_same(array(1, 1), array(count(pg_import_stopped\run::$log), count(pg_import_stopped\run::$bell)));
	pg_assert_same(1, pg_import_stopped\run::$bell[0]['order_id']);
	pg_assert_same(pg_import_stopped\run::$read_to, pg_import_stopped\cursor(), 'there is nothing to wait for');

	pg_import_stopped\run::$fail = array();
	pg_import_stopped\pass();
	pg_assert_same(3, (int) pg_import_stopped\db_value('SELECT COUNT(*) FROM orders'));
	pg_assert_same(1, count(pg_import_stopped\run::$log));
}

function test_marketplace_import_stopped_status_of_a_known_order_is_tried_again()
{
	pg_import_stopped\start();
	pg_import_stopped\pass();
	pg_import_stopped\db('UPDATE marketplace_accounts SET last_order_pull = ' . (time() - 60));
	$cursor = pg_import_stopped\cursor();

	pg_import_stopped\run::$fail = array('P2' => 'known');
	pg_assert_same(array('orders' => 0, 'order_errors' => 1), pg_import_stopped\pass());
	pg_assert_same(array('imported', 2, ''), pg_import_stopped\map('P2'), 'the order of a known package is not touched');
	pg_assert_same($cursor, pg_import_stopped\cursor());
}

function test_marketplace_import_stopped_by_the_end_of_its_process()
{
	pg_import_stopped\start();
	$old = time() - 4000;
	$row = "INSERT INTO marketplace_order_map (order_id, status, remote_order_id, remote_package_id, last_error, imported_timestamp, updated_timestamp) VALUES ";
	pg_import_stopped\db($row . "(0, 'importing', 'R7', 'P7', '', $old, $old)");
	pg_import_stopped\db($row . "(0, 'importing', 'R8', 'P8', '', $old, $old)");
	pg_import_stopped\db($row . "(0, 'importing', 'R9', 'P9', '', $old, " . time() . ")");
	// The other package of R7 has an order of its own; an order older than the
	// map row is another account's.
	pg_import_stopped\db("INSERT INTO orders VALUES (20, 'marketplace', 'R7', $old), (21, 'marketplace', 'R7', $old), (22, 'marketplace', 'R8', " . ($old - 9000) . ")");
	pg_import_stopped\db("INSERT INTO marketplace_order_map (order_id, status, remote_order_id, remote_package_id, last_error) VALUES (20, 'imported', 'R7', 'P6', '')");

	pg_import_stopped\mp_import_settle_left();

	pg_assert_same(array('imported', 21), array_slice(pg_import_stopped\map('P7'), 0, 2));
	pg_assert_same(array('failed', 0), array_slice(pg_import_stopped\map('P8'), 0, 2));
	pg_assert_same(array('importing', 0, ''), pg_import_stopped\map('P9'), 'a write of the last hour may still go on');
}

function test_marketplace_import_stopped_is_caught_on_both_roads()
{
	foreach (array('sync.php', 'webhook_receiver.php') as $file) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/api/outbound/' . $file);
		pg_assert_true(strpos($source, 'mp_import_order_caught($account, $package)') !== false, $file);
		pg_assert_true(strpos($source, 'mp_import_order($account, $package)') === false, $file);
	}
}
