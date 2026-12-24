<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the New customers metric of the dashboard's My goals card
 * (includes/dashboard/v2/cards/goals.php): the query is run on a made-up
 * orders table, one case each.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/layout.php');
require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/run.php');
require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/personal.php');
require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards/goals.php');

// The new customers counted from each of the times on, over orders given as
// array(order_date, contact_id, billing_email_address, status); null
// without SQLite.
function goal_new_customers_test_count(array $orders, array $sinces)
{
	if (!extension_loaded('pdo_sqlite')) {
		return null;
	}

	// PDO::sqliteCreateFunction() is deprecated from PHP 8.5; its replacement
	// is a method of a class PHP has from 8.4.
	$class = class_exists('Pdo\\Sqlite') ? 'Pdo\\Sqlite' : 'PDO';
	$define = $class === 'PDO' ? 'sqliteCreateFunction' : 'createFunction';
	$pdo = new $class('sqlite::memory:');
	$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
	$pdo->$define('CONCAT', function (...$parts) {
		return in_array(null, $parts, true) ? null : implode('', $parts);
	});
	$pdo->$define('LPAD', function ($text, $length, $pad) {
		return str_pad((string) $text, $length, $pad, STR_PAD_LEFT);
	}, 3);
	$pdo->$define('IF', function ($condition, $yes, $no) {
		return $condition ? $yes : $no;
	}, 3);
	$pdo->exec('CREATE TABLE orders (id INTEGER PRIMARY KEY, order_date INTEGER, contact_id INTEGER, billing_email_address TEXT, status TEXT)');
	$insert = $pdo->prepare('INSERT INTO orders (order_date, contact_id, billing_email_address, status) VALUES (?, ?, ?, ?)');

	foreach ($orders as $order) {
		$insert->execute(array($order[0], $order[1], $order[2], $order[3] ?? 'complete'));
	}

	$counts = array();

	foreach ($sinces as $since) {
		$counts[] = (int) $pdo->query(pg_dashboard_v2_goal_sql('customers', $since, 0, 'strval'))->fetchColumn();
	}

	return $counts;
}

function goal_new_customers_test_same(array $expected, array $orders, array $sinces, $message)
{
	$counts = goal_new_customers_test_count($orders, $sinces);

	if ($counts === null) {
		pg_assert_true(true, 'no SQLite here');
		return;
	}

	pg_assert_same($expected, $counts, $message);
}

function test_goal_new_customers_phone_first_then_address()
{
	$orders = array(array(1100, 7, ''), array(1150, 7, null), array(1200, 7, 'Ann@example.test'), array(1300, 7, 'ann@example.test '));

	goal_new_customers_test_same(array(1, 1, 0), $orders, array(1000, 1100, 1101), 'once, at the first order');
}

function test_goal_new_customers_address_first_then_phone()
{
	$orders = array(array(1100, 7, 'ann@example.test'), array(1200, 7, ''));

	goal_new_customers_test_same(array(1, 0), $orders, array(1000, 1150), 'the later order without an address is no new customer');
}

function test_goal_new_customers_first_order_before_the_span()
{
	goal_new_customers_test_same(array(0), array(array(900, 7, ''), array(1100, 7, 'ann@example.test')), array(1000), 'the address given in the span is no new customer');
}

function test_goal_new_customers_two_contacts_one_address()
{
	goal_new_customers_test_same(array(1), array(array(1100, 7, 'ann@example.test'), array(1200, 8, 'ANN@example.test')), array(1000), 'one address, one customer');
	goal_new_customers_test_same(array(1, 0), array(array(900, 7, ''), array(1100, 8, 'ann@example.test'), array(1200, 7, 'ann@example.test')), array(800, 1000), 'with the orders of both that have none');
}

function test_goal_new_customers_two_addresses_of_one_contact()
{
	$orders = array(array(900, 7, ''), array(1100, 7, 'ann@example.test'), array(1200, 7, 'work@example.test'), array(1300, 7, ''));

	goal_new_customers_test_same(array(2, 1), $orders, array(800, 1000), 'the older order joins the first address only');

	$same_time = array(array(900, 7, ''), array(1100, 7, 'zoe@example.test'), array(1100, 7, 'ann@example.test'), array(950, 8, 'ann@example.test'));

	goal_new_customers_test_same(array(1), $same_time, array(920), 'two addresses at one moment: the order made first tells');
}

function test_goal_new_customers_neither_contact_nor_address()
{
	goal_new_customers_test_same(array(0), array(array(1100, 0, ''), array(1200, 0, null)), array(1000), 'nobody to count');
	goal_new_customers_test_same(array(2), array(array(900, 0, ''), array(1100, 0, 'ann@example.test'), array(1200, 0, 'bob@example.test')), array(1000), 'guests are told apart by their address');
}

function test_goal_new_customers_contact_who_never_gives_an_address()
{
	goal_new_customers_test_same(array(2, 1), array(array(1100, 7, ''), array(1200, 7, ''), array(1300, 8, '')), array(1000, 1200), 'counted under the contact');
}

function test_goal_new_customers_order_that_does_not_count()
{
	foreach (array('cancelled', 'incomplete') as $status) {
		goal_new_customers_test_same(array(1), array(array(900, 7, '', $status), array(1100, 7, 'ann@example.test')), array(1000), $status . ': not the first order');
		goal_new_customers_test_same(array(1), array(array(1100, 7, ''), array(1200, 7, 'ann@example.test', $status)), array(1000), $status . ': tells no address');
	}

	goal_new_customers_test_same(array(1), array(array(0, 7, ''), array(1100, 7, 'ann@example.test', 'exported')), array(1000), 'an order with no date is not the first');
}
