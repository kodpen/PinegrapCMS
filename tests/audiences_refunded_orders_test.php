<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the contact group rules on orders (number of orders, has bought,
 * last order) and an order given back whole: it is no purchase any more,
 * whether a card, a gift card or both paid it, so a coupon tied to such a
 * group is not earned with it (includes/fn/audiences.php,
 * pg_audience_order_kept_sql()).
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

function test_audiences_an_order_given_back_whole_is_not_counted()
{
	if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		pg_assert_true(true, 'no pdo_sqlite on this runner');
		return;
	}

	// PDO's own sqliteCreateFunction() is deprecated from PHP 8.5 on.
	$class = class_exists('Pdo\\Sqlite') ? 'Pdo\\Sqlite' : 'PDO';
	$define = ($class === 'PDO') ? 'sqliteCreateFunction' : 'createFunction';
	$db = new $class('sqlite::memory:');
	$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
	$db->$define('GREATEST', 'max', 2);
	$db->exec('CREATE TABLE applied_gift_cards (order_id INT, amount INT)');
	$db->exec('CREATE TABLE order_refunds (order_id INT, amount_cents INT, refund_type TEXT, notes TEXT DEFAULT NULL)');
	$db->exec('CREATE TABLE orders (id INT, total INT, refunded_amount INT, refund_status TEXT)');
	// 1 kept; 2 card given back; 3 a part given back; 4 paid by gift card and
	// kept; 5 paid by gift card and given back; 6 both parts given back;
	// 7 the card's part only; 8 a free order;
	// 9 the refund was recorded as made by hand.
	$db->exec("INSERT INTO orders VALUES (1, 40000, 0, ''), (2, 40000, 40000, ''), (3, 40000, 10000, ''), (4, 0, 0, ''), (5, 0, 0, ''),
		(6, 5000, 5000, ''), (7, 5000, 5000, ''), (8, 0, 0, ''), (9, 40000, 0, 'refunded')");
	$db->exec('INSERT INTO applied_gift_cards VALUES (4, 40000), (5, 40000), (6, 35000), (7, 35000)');
	$db->exec("INSERT INTO order_refunds (order_id, amount_cents, refund_type) VALUES (5, 40000, 'return_gift_card'), (6, 35000, 'return_gift_card'), (6, 5000, 'return_manual'), (7, 5000, 'return_manual')");

	$sql = pg_audience_order_kept_sql(array('refunded_amount' => true, 'refund_status' => true, 'paid_at' => false, 'order_refunds' => true));
	$kept = $db->query('SELECT orders.id FROM orders WHERE 1 = 1' . $sql . ' ORDER BY orders.id')->fetchAll(PDO::FETCH_COLUMN);

	pg_assert_same(array(1, 3, 4, 7, 8), array_map('intval', $kept));
}

function test_audiences_the_order_rules_ask_it()
{
	$body = pg_test_function_source('pg_audience_sql_condition');

	pg_assert_contains('$sales = $complete . pg_order_own_sale_sql() . pg_audience_order_kept_sql();', $body);
	pg_assert_same('', pg_audience_order_kept_sql(), 'a site without the column is read as before');
}
