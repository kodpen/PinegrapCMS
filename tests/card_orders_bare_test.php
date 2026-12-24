<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the System Status line of card orders that carry neither a card
 * nor a payment (includes/fn/card_charge.php): which orders count, run on an
 * SQLite copy of the columns, and what the line says.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_card_orders_bare_counts_only_what_carries_neither()
{
	if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		return;
	}

	$columns = array('payment_method' => 'Credit/Debit Card', 'status' => 'complete', 'type' => 'online', 'total' => 4714, 'card_type' => '', 'card_number' => '', 'transaction_id' => '', 'authorization_code' => '', 'paid_at' => 0);
	$cases = array(
		'neither'                => array(true, array()),
		'exported'               => array(true, array('status' => 'exported')),
		'no transaction value'   => array(true, array('transaction_id' => null)),
		'still a cart'           => array(false, array('status' => 'incomplete')),
		'cancelled'              => array(false, array('status' => 'cancelled')),
		'a card kept to charge'  => array(false, array('card_type' => 'Visa', 'card_number' => 'x')),
		'card number removed'    => array(false, array('card_type' => 'Visa')),
		'paid, live or test'     => array(false, array('transaction_id' => 'pi_3Abc')),
		'authorized'             => array(false, array('authorization_code' => '123456')),
		'payment recorded'       => array(false, array('paid_at' => 1761720000)),
		'nothing to pay'         => array(false, array('total' => 0)),
		'bank transfer'          => array(false, array('payment_method' => 'Offline Payment')),
		'gift card or credit'    => array(false, array('payment_method' => '', 'total' => 0)),
		'marketplace'            => array(false, array('type' => 'marketplace')),
		'entered by the store'   => array(false, array('type' => 'local')),
	);

	$db = new PDO('sqlite::memory:');
	$db->exec('CREATE TABLE orders (id INTEGER PRIMARY KEY, payment_method TEXT, status TEXT, type TEXT, total INT, card_type TEXT, card_number TEXT, transaction_id TEXT, authorization_code TEXT, paid_at INT)');
	$insert = $db->prepare('INSERT INTO orders (payment_method, status, type, total, card_type, card_number, transaction_id, authorization_code, paid_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
	$expected = array();

	foreach (array_keys($cases) as $index => $label) {
		$insert->execute(array_values(array_merge($columns, $cases[$label][1])));

		if ($cases[$label][0]) {
			$expected[] = $label;
		}
	}

	$found = array_map(function ($id) use ($cases) {
		return array_keys($cases)[(int) $id - 1];
	}, $db->query('SELECT id FROM orders WHERE ' . pg_card_orders_bare_sql(true) . ' ORDER BY id')->fetchAll(PDO::FETCH_COLUMN));

	pg_assert_same($expected, $found);
	pg_assert_false(strpos(pg_card_orders_bare_sql(false), 'paid_at'), 'a schema without the column');
}

function test_card_orders_bare_text_names_the_orders()
{
	$orders = array(array('id' => 9, 'number' => '1009'), array('id' => 7, 'number' => '1007'));

	pg_assert_same(lang(array('string' => '1 card order carries neither a card nor a payment: {var:1}.', 'vars' => array('1009'))), pg_card_orders_bare_text(array('count' => 1, 'orders' => array($orders[0]))));
	pg_assert_contains('1009, 1007', pg_card_orders_bare_text(array('count' => 2, 'orders' => $orders)));
	pg_assert_same(lang(array('string' => '{var:1} card orders carry neither a card nor a payment. The newest are {var:2}.', 'vars' => array('12', '1009, 1007'))), pg_card_orders_bare_text(array('count' => 12, 'orders' => $orders)));
}

function test_card_orders_bare_stands_in_system_status()
{
	$source = pg_test_function_source('get_system_status_checks');

	pg_assert_contains('pg_card_orders_bare()', $source);
	pg_assert_contains("'Card Orders'", $source);
}
