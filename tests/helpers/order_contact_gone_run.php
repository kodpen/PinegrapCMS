<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs pg_order_contact_there() (includes/fn/order_contact_gone.php) over an
 * SQLite database held in memory. Prints the contact each order is answered,
 * what the order holds afterwards and the contacts made, as JSON after
 * @@RESULT@@.
 *
 * Not a test file: tests/order_contact_gone_test.php runs it as a process of
 * its own.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

error_reporting(E_ALL);
ini_set('display_errors', '1');

define('PG_FUNCTIONS_DIR', dirname(__DIR__, 2) . '/pinegrap');

require_once(__DIR__ . '/sqlite.php');
require_once(__DIR__ . '/contact_insert_stand_in.php');

$GLOBALS['pdo'] = pg_test_sqlite(array('UNIX_TIMESTAMP' => function () { return 5000; }));
$GLOBALS['said'] = array();

function db($sql) { return $GLOBALS['pdo']->query($sql); }
function db_q($sql, $values = array()) { $statement = $GLOBALS['pdo']->prepare($sql); $statement->execute($values); return $statement; }
function db_item($sql) { $row = db($sql)->fetch(PDO::FETCH_ASSOC); return $row ? $row : array(); }
function db_value($sql) { $value = db($sql)->fetchColumn(); return ($value === false) ? '' : (string) $value; }
function pg_schema_has($table, $column = '') { return true; }
function pg_privacy_order_erased(array $order) { return preg_match('/^[0-9a-f]{64}$/D', (string) ($order['billing_email_address'] ?? '')) === 1; }
function pg_contact_opt_in_sql($asked, $new_contact, $answer) { return "opt_in = '0', opt_in_unasked = '1'"; }
function pg_contact_since_holds($contact_id, $at) { return ($contact_id !== 4) || ($at > 2000); }
function pg_audit_site_record($action, $table, $id) { $GLOBALS['said'][] = $action . ' ' . $id; }
function pg_audience_orders_group_id() { return 9; }
function pg_audience_door_join($contact_id, $group_id) { $GLOBALS['said'][] = 'group ' . $group_id . ' ' . $contact_id; }

// The stand-in above is the contact's writer here.
eval('?>' . str_replace(PG_TEST_CONTACT_NUMBER_LOAD, '', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/order_contact_gone.php')));

db("CREATE TABLE contacts (id INTEGER PRIMARY KEY, salutation TEXT, first_name TEXT, last_name TEXT, company TEXT, email_address TEXT, business_phone TEXT, business_address_1 TEXT, business_address_2 TEXT, business_city TEXT, business_state TEXT, business_zip_code TEXT, business_country TEXT, description TEXT, opt_in INT, opt_in_unasked INT, timestamp INT)");
db("CREATE TABLE user (user_id INTEGER PRIMARY KEY, user_contact INT)");
db("CREATE TABLE orders (id INTEGER PRIMARY KEY, user_id INT, contact_id INT, order_date INT, type TEXT, billing_salutation TEXT, billing_first_name TEXT, billing_last_name TEXT, billing_company TEXT, billing_address_1 TEXT, billing_address_2 TEXT, billing_city TEXT, billing_state TEXT, billing_zip_code TEXT, billing_country TEXT, billing_phone_number TEXT, billing_email_address TEXT)");
db("INSERT INTO contacts (id, first_name) VALUES (1, 'Defne'), (4, 'Somebody else'), (6, 'Account')");
db("INSERT INTO user VALUES (50, 6), (51, 3)");

foreach (array(
	// id, user_id, contact_id, order_date, type, first name, e-mail address.
	array(10, 0, 1, 1000, 'online', 'Defne', 'defne@example.test'),
	array(11, 0, 0, 1000, 'local', '', ''),
	array(12, 50, 3, 1000, 'online', 'Ada', 'ada@example.test'),
	array(13, 50, 3, 1000, 'local', 'Ada', 'ada@example.test'),
	array(14, 51, 3, 1000, 'online', 'Ece', 'ece@example.test'),
	array(15, 0, 3, 1000, 'online', 'Deleted customer', str_repeat('a', 64)),
	array(16, 0, 4, 1000, 'online', 'Mine', 'mine@example.test'),
	array(17, 0, 4, 3000, 'online', 'Somebody else', 'else@example.test'),
	array(18, 0, 4, 0, 'online', 'Somebody else', 'else@example.test'),
	array(19, 0, 3, 1000, 'local', '', ''),
) as $row) {
	db_q("INSERT INTO orders (id, user_id, contact_id, order_date, type, billing_first_name, billing_email_address, billing_city) VALUES (?, ?, ?, ?, ?, ?, ?, 'Izmir')", $row);
}

$result = array();

foreach (range(10, 20) as $id) {
	$answer = pg_order_contact_there($id);
	$result['orders'][$id] = array($answer, (int) db_value("SELECT contact_id FROM orders WHERE id = " . $id), pg_order_contact_there($id));
}

$result['contacts'] = db("SELECT id, first_name, email_address, business_city, opt_in, opt_in_unasked FROM contacts WHERE id > 6 ORDER BY id")->fetchAll(PDO::FETCH_NUM);
$result['said'] = $GLOBALS['said'];
$result['accounts'] = db("SELECT user_id, user_contact FROM user ORDER BY user_id")->fetchAll(PDO::FETCH_NUM);

echo '@@RESULT@@' . json_encode($result);
