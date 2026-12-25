<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the contact group rules that ask for people who did not do
 * something (sent no form, bought nothing): a visitor who is not signed in
 * gets a contact of their own with every form and order, so the act is looked
 * for on every contact with the address, not only on the one in the list
 * (includes/fn/audiences.php, pg_audience_sql_did()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// SQLite reads BINARY as a number type, so the queries run with BLOB.
// Contacts 1-6: 1 was imported and 2 is the contact the same person's form
// made; 3 sent nothing; 4 and 5 have no address, 5 sent the form; 6 bought.
function _audiences_did_not_ids(array $condition)
{
	$db = new PDO('sqlite::memory:');
	$db->exec('CREATE TABLE contacts (id INTEGER PRIMARY KEY, email_address TEXT COLLATE NOCASE)');
	$db->exec('CREATE TABLE forms (id INTEGER PRIMARY KEY, contact_id INT, complete INT, page_id INT)');
	$db->exec('CREATE TABLE orders (id INTEGER PRIMARY KEY, contact_id INT, status TEXT, order_date INT)');
	$db->exec('CREATE TABLE order_items (order_id INT, product_id INT)');
	$db->exec('CREATE TABLE order_item_components (order_id INT, product_id INT)');
	$db->exec("INSERT INTO contacts VALUES (1, 'ayse@firma.test'), (2, 'Ayse@Firma.test'), (3, 'can@firma.test'), (4, ''), (5, NULL), (6, 'deniz@firma.test'), (7, 'deniz@firma.test')");
	$db->exec('INSERT INTO forms VALUES (1, 2, 1, 44), (2, 5, 1, 44), (3, 3, 0, 44), (4, 3, 1, 45)');
	$db->exec("INSERT INTO orders VALUES (1, 7, 'complete', 1799999000)");
	$db->exec('INSERT INTO order_items VALUES (1, 12)');
	$db->exec('INSERT INTO order_item_components VALUES (1, 13)');

	$query = pg_audience_sql(array('conditions' => array($condition)), 1800000000);
	$result = $db->query(str_replace('AS BINARY)', 'AS BLOB)', pg_db_bind($query['sql'], $query['params'], 'addslashes')) . ' ORDER BY contacts.id');
	pg_assert_true($result !== false, 'runs: ' . $query['sql']);

	return $result ? array_map('intval', $result->fetchAll(PDO::FETCH_COLUMN)) : array();
}

function test_audiences_sent_no_form_leaves_out_every_contact_of_the_address()
{
	pg_assert_same(array(3, 4, 6, 7), _audiences_did_not_ids(array('key' => 'submitted_form', 'op' => 'no', 'value' => 44)), 'the imported contact of somebody who answered is no longer asked again; contacts without an address are judged alone');
	pg_assert_same(array(2, 5), _audiences_did_not_ids(array('key' => 'submitted_form', 'op' => 'yes', 'value' => 44)), 'sent the form: the contact that sent it');
}

function test_audiences_bought_nothing_leaves_out_every_contact_of_the_address()
{
	$rest = array(1, 2, 3, 4, 5);

	pg_assert_same($rest, _audiences_did_not_ids(array('key' => 'customer', 'op' => 'no')), 'has bought: no');
	pg_assert_same($rest, _audiences_did_not_ids(array('key' => 'last_order', 'op' => 'not_within', 'value' => 30)), 'no order within the days');
	pg_assert_same($rest, _audiences_did_not_ids(array('key' => 'bought_product', 'op' => 'no', 'value' => 12)), 'did not buy the product');
	pg_assert_same($rest, _audiences_did_not_ids(array('key' => 'bought_product', 'op' => 'no', 'value' => 13)), 'nor inside a bundle');
	pg_assert_same(array(7), _audiences_did_not_ids(array('key' => 'customer', 'op' => 'yes')), 'has bought: the contact of the order');
}
