<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what an erasure says beforehand of the books it leaves open
 * (includes/fn/privacy_open_books.php): the orders nobody can invoice once
 * the contact is gone from them.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_bridge.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_open_books.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// The orders named are exactly the ones that are on the list "Orders without
// an Invoice" and leave it when the erasure takes the contact off them.
function test_privacy_open_books_names_the_orders_the_list_loses()
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	$pdo = new PDO('sqlite::memory:');
	$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
	$pdo->exec('CREATE TABLE contacts (id INTEGER)');
	$pdo->exec('CREATE TABLE erp_accounts (id INTEGER, contact_id INTEGER)');
	$pdo->exec('CREATE TABLE orders (id INTEGER, order_number TEXT, contact_id INTEGER, status TEXT, erp_invoice_id INTEGER, erp_invoiced_outside INTEGER, order_date INTEGER, follows_kind TEXT, erp_account_id INTEGER)');
	$pdo->exec('INSERT INTO contacts VALUES (1), (2)');
	// The account of contact 3 outlived the contact.
	$pdo->exec('INSERT INTO erp_accounts VALUES (7, 1), (8, 3)');
	$rows = array(
		'waiting'                => array(1, 'complete', 0, 0, 6000, '', 0),
		'invoiced'               => array(1, 'complete', 5, 0, 6000, '', 0),
		'invoiced elsewhere'     => array(1, 'complete', 0, 1, 6000, '', 0),
		'before the books'       => array(1, 'complete', 0, 0, 4000, '', 0),
		'cancelled'              => array(1, 'cancelled', 0, 0, 6000, '', 0),
		'account of its own'     => array(1, 'complete', 0, 0, 6000, '', 7),
		'another person'         => array(2, 'complete', 0, 0, 6000, '', 0),
		'account without contact' => array(3, 'exported', 0, 0, 6000, '', 0),
		'no buyer already'       => array(0, 'complete', 0, 0, 6000, '', 0),
	);
	$id = 0;

	foreach ($rows as $number => $row) {
		$pdo->prepare('INSERT INTO orders VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')->execute(array_merge(array(++$id, $number), $row));
	}

	$facts = array('start' => 5000, 'outside' => true, 'resent' => true);
	$list = function () use ($pdo, $facts) {
		return $pdo->query('SELECT orders.order_number FROM orders LEFT JOIN contacts ON contacts.id = orders.contact_id WHERE '
			. erp_order_to_invoice_sql('waiting', 'orders', $facts) . ' AND ' . erp_order_has_buyer_sql() . ' ORDER BY orders.id')->fetchAll(PDO::FETCH_COLUMN);
	};
	$named = $pdo->query(pg_privacy_orders_to_invoice_sql('orders.id IN (1, 2, 3, 4, 5, 6, 8, 9)', $facts))->fetchAll(PDO::FETCH_ASSOC);
	$before = $list();
	$pdo->exec('UPDATE orders SET contact_id = 0 WHERE id <> 7');
	$lost = array_values(array_diff($before, $list()));

	pg_assert_same(array('waiting', 'account without contact'), $lost, 'the list loses these');
	pg_assert_same($lost, array_column($named, 'order_number'), 'and these are named');
}

function test_privacy_open_books_says_it_with_links()
{
	pg_assert_same('', pg_privacy_open_books_html(array()), 'an older scope');
	pg_assert_same('', pg_privacy_open_books_html(array('to_invoice' => array())), 'nothing open');
	$html = pg_privacy_open_books_html(array('to_invoice' => array(12 => '10<4', 15 => '#15')));
	pg_assert_contains('Invoice them first.', $html, 'what to do');
	pg_assert_contains('<a href="view_order.php?id=12">10&lt;4</a>', $html, 'the first order');
	pg_assert_contains('<a href="view_order.php?id=15">#15</a>', $html, 'the second order');

	$many = pg_privacy_open_books_html(array('to_invoice' => array_fill(1, 103, 'N')));
	pg_assert_same(100, substr_count($many, 'view_order.php?id='), 'at most a hundred links');
	pg_assert_contains('and 3 more', $many, 'the rest as a number');
}

// The erasure reads it before it writes, and both screens draw it before it
// runs and not after.
function test_privacy_open_books_is_read_and_drawn()
{
	$state = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/privacy_erase_state.php');
	$read = strpos($state, 'pg_privacy_open_books_scope($scope)');
	pg_assert_true($read !== false, 'the erasure reads it');
	pg_assert_true($read < strpos($state, "\$result['tables'] = pg_privacy_erase_run(\$scope, false)"), 'before it writes');
	pg_assert_contains("\$done ? '' : pg_privacy_vat_unshown_html(\$scope) . pg_privacy_open_books_html(\$scope)", pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/privacy_names_left.php'), 'drawn before the erasure alone');
	pg_assert_contains("!empty(\$dry['scope']['to_invoice'])", pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/privacy_requests.php'), 'the Answer tab draws the card for it alone');
}
