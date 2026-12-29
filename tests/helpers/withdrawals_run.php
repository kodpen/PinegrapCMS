<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs the real readers and the writer of includes/fn/withdrawals.php over an
 * SQLite database held in memory. Prints what each story leaves as JSON after
 * @@RESULT@@.
 *
 * Not a test file: tests/withdrawals_test.php runs it as a process of its
 * own. The module is read into a namespace where the stand-ins below take the
 * place of the database helpers; the pure rules it asks are the product's.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

namespace PgWithdrawals;

if (PHP_SAPI !== 'cli') {
	exit;
}

error_reporting(E_ALL);
ini_set('display_errors', '1');

require_once(__DIR__ . '/sqlite.php');
require_once(dirname(__DIR__, 2) . '/pinegrap/functions.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_line_title.php');

date_default_timezone_set('UTC');
define('ECOMMERCE_SHIPPING', true);

class db
{
	public static $con = null;
	public static $ready = true;
	public static $delivery = null;
	public static $legal = 14;
	public static $locked = true;
	public static $locks = array();
	public static $refused = '';
}

function pg_schema_has($table, $column = '') { return db::$ready; }
function pg_returns_ready() { return db::$ready; }
function mysqli_insert_id($con) { return (int) $con->lastInsertId(); }
function pg_return_lock_name($order_id) { return 'lock_' . $order_id; }
function e($value) { return $value; }
function pg_legal_withdrawal_of_order($order_id, $today) { return db::$delivery; }

function pg_return_period_days_of($day)
{
	return \pg_return_period_days_of($day, array('saved' => true, 'legal' => db::$legal, 'own' => 90, 'days' => 90));
}

function pg_order_item_active_sql($table) { return ' AND (' . $table . '.saved_for_later = 0)'; }

function db_q($sql, array $params = array())
{
	if ((db::$refused !== '') && (strpos($sql, db::$refused) === 0)) {
		return false;
	}

	$statement = db::$con->prepare(str_replace('START TRANSACTION', 'BEGIN', $sql));

	foreach (array_values($params) as $index => $value) {
		$statement->bindValue($index + 1, $value, is_int($value) ? \PDO::PARAM_INT : \PDO::PARAM_STR);
	}

	$statement->execute();

	return $statement;
}

function db_items($sql) { return db_q($sql)->fetchAll(\PDO::FETCH_ASSOC); }
function db_item($sql) { return db_q($sql)->fetch(\PDO::FETCH_ASSOC) ?: null; }

function db_value($sql)
{
	if (preg_match("/^SELECT (GET|RELEASE)_LOCK\('([^']+)'/", $sql, $lock)) {
		db::$locks[] = $lock[1] . ' ' . $lock[2];

		return db::$locked ? 1 : 0;
	}

	return db_q($sql)->fetchColumn();
}

function source($path) { return str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/' . $path)); }

eval('namespace PgWithdrawals; ' . preg_replace('/^<\?php/', '', source('withdrawals.php')));

// The readers of an order's refunds and of a line's name, the product's own.
foreach (array('store_credit_points.php' => 'pg_credit_points_(?:lines|orders)_counted', 'order_line_title.php' => 'pg_order_line_title_(?:ready|sql)') as $path => $names) {
	preg_match_all('/^function ' . $names . '\(.*?^\}/ms', source($path), $found);
	eval('namespace PgWithdrawals; ' . implode("\n", $found[0]));
}

db::$con = \pg_test_sqlite();

// 1 is a mug, 2 an engraved ring without the right, 3 a download. Order 10
// holds three mugs and a ring sent to an address and a download; 11 is a cart,
// 12 cancelled, 13 a counter sale, 14 of a marketplace, 15 the ring alone.
$day = strtotime('2026-12-01 10:00:00');

foreach (array(
	"CREATE TABLE orders (id INTEGER PRIMARY KEY, status TEXT, type TEXT, order_date INT)",
	"CREATE TABLE products (id INTEGER PRIMARY KEY, short_description TEXT, withdrawal_exempt TEXT, shippable INT, selection_type TEXT, membership_renewal INT DEFAULT 0, grant_private_access INT DEFAULT 0, recurring INT DEFAULT 0, gives_tickets INT DEFAULT 0)",
	"CREATE TABLE order_items (id INTEGER PRIMARY KEY, order_id INT, ship_to_id INT, product_id INT, product_name TEXT, product_title TEXT DEFAULT '', quantity INT, saved_for_later INT DEFAULT 0)",
	"CREATE TABLE order_returns (id INTEGER PRIMARY KEY, order_id INT, status TEXT, shipped_at INT DEFAULT 0, received_at INT DEFAULT 0, refunded_at INT DEFAULT 0, refund_amount INT DEFAULT 0, withdrawal_id INT DEFAULT 0)",
	"CREATE TABLE order_refunds (id INTEGER PRIMARY KEY, order_id INT, refund_type TEXT, notes TEXT)",
	"CREATE TABLE order_return_items (return_id INT, order_item_id INT, quantity INT)",
	"CREATE TABLE order_withdrawals (id INTEGER PRIMARY KEY, order_id INT, user_id INT, name TEXT, email TEXT, whole INT, note TEXT, source TEXT, language TEXT, status TEXT, staff_note TEXT, submitted_at INT, updated_at INT)",
	"CREATE TABLE order_withdrawal_items (id INTEGER PRIMARY KEY, withdrawal_id INT, order_item_id INT, quantity INT)",
	"INSERT INTO products (id, short_description, withdrawal_exempt, shippable, selection_type) VALUES (1, 'Mug', '', 1, 'quantity'), (2, 'Ring', 'made_to_order', 1, 'quantity'), (3, 'Song', '', 0, 'quantity')",
	"INSERT INTO orders VALUES (10, 'complete', 'online', " . $day . "), (11, 'incomplete', 'online', " . $day . "), (12, 'cancelled', 'online', " . $day . "), (13, 'complete', 'local', " . $day . "), (14, 'exported', 'marketplace', " . $day . "), (15, 'exported', 'online', " . $day . ")",
	"INSERT INTO order_items (id, order_id, ship_to_id, product_id, product_name, quantity, saved_for_later) VALUES (101, 10, 5, 1, 'MUG', 3, 0), (102, 10, 5, 2, 'RING', 1, 0), (103, 10, 0, 3, 'SONG', 1, 0), (104, 10, 5, 1, 'MUG', 9, 1), (151, 15, 6, 2, 'RING', 1, 0)",
) as $sql) {
	db::$con->exec($sql);
}

$ada = array('name' => ' Ada  Lovelace ', 'email' => 'ada@example.com', 'note' => '');
$at = function ($day_and_time) { return strtotime('2026-12-' . $day_and_time); };
$short = function ($answer) { return array($answer['ok'], $answer['code'], $answer['id'] ?? null, $answer['repeat'], $answer['lines']); };
$look = function ($order_id, $today) {
	$state = pg_withdrawal_order_state($order_id, $today);

	return array($state['open'], $state['code'], $state['until'], array_map(function ($line) {
		return array($line['name'], $line['left'], $line['can'], $line['exempt'], $line['until']);
	}, $state['lines']));
};
$count = function () { return array((int) db_value("SELECT COUNT(*) FROM order_withdrawals"), (int) db_value("SELECT COUNT(*) FROM order_withdrawal_items")); };
$result = array();

foreach (array(11, 12, 13, 14, 99, 0) as $id) {
	$result['no statement'][$id] = pg_withdrawal_order_state($id)['code'];
}

$result['exempt alone'] = $look(15, '2026-12-05');

// No date of the delivery is known yet.
$result['before a date'] = $look(10, '2026-12-16');
db::$delivery = array('deadline' => '2026-12-20', 'estimated' => false, 'open' => true);
$result['delivered'] = $look(10, '2026-12-15');
$result['download ended'] = $look(10, '2026-12-16');
db::$delivery['open'] = false;
$result['ended'] = $look(10, '2026-12-21');
db::$legal = 0;
$result['no legal period'] = $look(10, '2026-12-02');
db::$legal = 14;
db::$delivery['open'] = true;

// The page's first step writes nothing.
$checked = pg_withdrawal_check(10, $ada + array('lines' => array(101 => '1')), $at('10 09:00:00'));
$result['checked'] = array($checked['ok'], $checked['lines'], $checked['statement']['name'], $count());

$options = array('source' => 'link', 'user_id' => 7, 'language' => 'de', 'time' => $at('10 09:00:00'));
$result['part'] = $short(pg_withdrawal_create(10, $ada + array('lines' => array(101 => '1', 103 => '')), $options));
$result['row'] = pg_withdrawal_load(1);
$result['locks'] = db::$locks;
$result['repeated'] = $short(pg_withdrawal_create(10, $ada + array('lines' => array('101' => 1)), array('time' => $at('10 09:01:00')) + $options));
$result['a minute later'] = $short(pg_withdrawal_create(10, $ada + array('lines' => array(101 => '1')), array('time' => $at('10 09:01:01')) + $options));
$result['too many'] = $short(pg_withdrawal_create(10, $ada + array('lines' => array(101 => '2')), array('time' => $at('10 09:02:00')) + $options));

// A write that breaks half way leaves nothing.
db::$refused = 'INSERT INTO order_withdrawal_items';
$result['broken'] = array($short(pg_withdrawal_create(10, $ada + array('whole' => 1), array('time' => $at('10 09:03:00')) + $options)), $count());
db::$refused = '';
db::$locked = false;
$result['busy'] = $short(pg_withdrawal_create(10, $ada + array('whole' => 1), $options));
db::$locked = true;

// The whole order is what is left of it; sent twice it is one.
$result['whole'] = $short(pg_withdrawal_create(10, $ada + array('whole' => '1'), array('source' => 'elsewhere', 'time' => $at('10 09:04:00'))));
$result['whole again'] = $short(pg_withdrawal_create(10, $ada + array('whole' => '1'), array('time' => $at('10 09:04:30'))));
$result['nothing left'] = $short(pg_withdrawal_create(10, $ada + array('whole' => '1'), array('time' => $at('10 09:06:00'))));
$result['of the order'] = array(array_keys(pg_withdrawals_of_order(10)), pg_withdrawal_load(3)['source'], array_keys(pg_withdrawals_of_order(10, $at('10 09:01:01'))));

// A refused statement gives its pieces back; a return opened from one that
// holds counts with it, a return of its own beside it.
db::$con->exec("UPDATE order_withdrawals SET status = 'refused' WHERE id = 3");
$result['refused'] = pg_withdrawal_taken_of_order(10);
db::$con->exec("INSERT INTO order_returns (id, order_id, status, withdrawal_id) VALUES (1, 10, 'approved', 1), (2, 10, 'requested', 0), (3, 10, 'rejected', 0)");
db::$con->exec("INSERT INTO order_return_items VALUES (1, 101, 1), (2, 103, 1), (3, 101, 1)");
$result['with returns'] = array(pg_withdrawal_taken_of_order(10), pg_withdrawal_returns_of_order(10));

// Pieces the order screen refunded by lines, beside the two taken: 1 and 2
// are about the same pieces, 3 are more. A refund of an amount names none.
$refund = function ($notes) {
	db::$con->exec("DELETE FROM order_refunds");
	db::$con->exec("INSERT INTO order_refunds (order_id, refund_type, notes) VALUES (10, 'refund', '" . $notes . "')");

	return pg_withdrawal_taken_of_order(10);
};
$result['refunded by lines'] = array($refund(''), $refund('lines:101=1'), $refund('gift-cards:4 lines:101=3,-1=1'));
$result['refunded, nothing left'] = $short(pg_withdrawal_create(10, $ada + array('lines' => array(101 => 1)), array('time' => $at('10 09:07:00'))));
$refund('');

// The name the buyer read when the order was placed.
db::$con->exec("UPDATE order_items SET product_title = 'Mug, blue' WHERE id = 101");
db::$con->exec("UPDATE products SET short_description = 'Mug 2027' WHERE id = 1");
$result['names'] = array_column(pg_withdrawal_order_state(10, '2026-12-11')['lines'], 'name', 'code');

// Five in an hour, a sixth when the first is older than that.
db::$con->exec("UPDATE order_items SET quantity = 30 WHERE id = 101");

foreach (array('10 09:10:00', '10 09:20:00', '10 09:30:00', '10 10:00:30') as $time) {
	$result['often'][] = $short(pg_withdrawal_create(10, $ada + array('lines' => array(101 => 2)), array('time' => $at($time))))[1];
}

// The mark of today holds for the order that is placed: set after it, taken
// off after it, and with the product gone.
$lines = function () use ($at) {
	$state = pg_withdrawal_order_state(15, '2026-12-05');

	return array($state['open'], $state['code'], $state['lines'][151]['exempt'], $state['lines'][151]['can'], pg_withdrawal_sent_goods_have_right(15),
		pg_withdrawal_check(15, array('name' => 'Ada', 'email' => 'ada@example.com', 'lines' => array(151 => 1)), $at('05 09:00:00'))['code']);
};
db::$delivery = null;
$result['mark there'] = $lines();
db::$con->exec("UPDATE products SET withdrawal_exempt = '' WHERE id = 2");
$result['mark taken off'] = $lines();
db::$con->exec("UPDATE products SET withdrawal_exempt = 'dated' WHERE id = 2");
$result['mark set'] = $lines();
// A donation or a payment on an account is no purchase, marked or not.
db::$con->exec("UPDATE products SET withdrawal_exempt = '', selection_type = 'donation' WHERE id = 2");
$result['donation'] = $lines();
db::$con->exec("UPDATE products SET withdrawal_exempt = 'purchase' WHERE id = 2");
$result['donation, a purchase'] = $lines();
db::$con->exec("UPDATE products SET selection_type = 'quantity' WHERE id = 2");
$result['purchase of another kind'] = $lines();
db::$con->exec("DELETE FROM products WHERE id = 2");
$result['product gone'] = $lines();
$result['ordered'] = array(pg_withdrawal_product_ordered(1), pg_withdrawal_product_ordered(3), pg_withdrawal_product_ordered(4), pg_withdrawal_product_ordered(0));

// An estimate that has passed closes nothing, a recorded day does.
db::$delivery = array('deadline' => '2026-12-20', 'estimated' => true, 'open' => false);
$state = pg_withdrawal_order_state(15, '2027-02-01');
$result['estimate passed'] = array($state['open'], $state['until'], $state['estimated']);
$statement = array('order_id' => 15, 'submitted_at' => strtotime('2027-02-01'), 'lines' => array(151 => 1));
$result['timing'] = array(pg_withdrawal_timing($statement));
db::$delivery['estimated'] = false;
$result['timing'][] = pg_withdrawal_timing($statement);
$result['period'] = array(pg_withdrawal_period_set());
db::$legal = 0;
$result['period'][] = pg_withdrawal_period_set();
db::$legal = 14;

db::$ready = false;
$result['right before the upgrade'] = pg_withdrawal_sent_goods_have_right(15);
$result['before the upgrade'] = array(pg_withdrawal_order_state(10), $short(pg_withdrawal_create(10, $ada, $options)), pg_withdrawals_of_order(10), pg_withdrawal_load(1), pg_withdrawal_taken_of_order(10), pg_withdrawal_returns_of_order(10), pg_withdrawals_delete_for_order(10));

echo '@@RESULT@@' . json_encode($result);
