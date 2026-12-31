<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs the real includes/fn/order_group_left.php over an SQLite database held
 * in memory, and prints what each story leaves as JSON after @@RESULT@@.
 *
 * Not a test file: tests/order_group_left_test.php runs it as a process of
 * its own. The modules are read into a namespace where the stand-ins below
 * take the place of the database helpers.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

namespace PgOrderGroupLeft;

if (PHP_SAPI !== 'cli') {
	exit;
}

error_reporting(E_ALL);
ini_set('display_errors', '1');

define('PG_FUNCTIONS_DIR', dirname(__DIR__, 2) . '/pinegrap');
require_once(__DIR__ . '/contact_since_none.php');

class db
{
	public static $con = null;
	public static $changed = 0;
	public static $missing = array();
	public static $said = array();
}

class form
{
	public $notices = array();
	public function add_notice($text) { $this->notices[] = $text; }
}

function e($value) { return str_replace("'", "''", (string) $value); }
function h($value) { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); }
function lang($value)
{
	$text = is_array($value) ? $value['string'] : $value;

	foreach (is_array($value) ? (array) $value['vars'] : array() as $index => $var) {
		$text = str_replace('{var:' . ($index + 1) . '}', (string) $var, $text);
	}

	return $text;
}
function pg_log_lang($value) { return lang($value); }
function log_activity($text) { db::$said[] = $text; }
function pg_audit($action, $type, $id, array $before, array $after, $label) { db::$said[] = array($action, $type, $id, $before, $after, $label); }
function pg_audit_label_of($table, array $row) { return $row['order_number']; }
function pg_announce_contact_group_members($group_id, $added, $removed, $name) { db::$said[] = array('members', $group_id, $added, $removed, $name); }
function pg_order_log_number(array $order) { return (string) $order['order_number']; }
function get_token_field() { return '<input name="token">'; }
function pg_schema_has($table, $column = '') { return !in_array(rtrim($table . '.' . $column, '.'), db::$missing, true) && !in_array($table, array('erp_settlements'), true); }
function pg_audience_hand_sql($column) { return '(' . $column . " <> 'dynamic')"; }
function mysqli_affected_rows($con) { return db::$changed; }

function pg_credit_points_order_refunded($order_id)
{
	$returned = array();

	foreach (db_items("SELECT * FROM returned WHERE order_id = '" . (int) $order_id . "'") as $row) {
		$returned[(int) $row['order_item_id']] = (int) $row['quantity'];
	}

	return array('returned' => $returned);
}

// A User's groups are the ones the story gives them.
function validate_contact_group_access($user, $group_id) { return ($user['role'] < 3) || in_array((int) $group_id, $user['groups'], true); }
function validate_contacts_access($user, $only_return = false) { return ($user['role'] < 3) || ($user['manage_contacts'] && $user['groups']); }
function validate_contact_access($user, $contact_id)
{
	foreach (pg_contact_quick_member_ids($contact_id) as $group_id) {
		if (validate_contact_group_access($user, $group_id)) {
			return true;
		}
	}

	return $user['role'] < 3;
}

function db_q($sql, array $params = array())
{
	$statement = db::$con->prepare(str_replace('<=>', 'IS', $sql));
	$statement->execute($params);
	db::$changed = $statement->rowCount();

	return $statement;
}
function db_items($sql) { return db_q($sql)->fetchAll(\PDO::FETCH_ASSOC); }
function db_item($sql) { return db_q($sql)->fetch(\PDO::FETCH_ASSOC) ?: null; }
function db_value($sql) { $value = db_q($sql)->fetchColumn(); return ($value === false) ? '' : $value; }
function db_values($sql) { return db_q($sql)->fetchAll(\PDO::FETCH_COLUMN); }

function source($path)
{
	return str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $path));
}

foreach (array('ecommerce' => array('pg_order_item_active_sql', 'pg_order_payment_settled_sql', 'pg_order_gift_card_short_ready', 'pg_order_gift_card_short_none_sql'),
	'order_access_paid' => array('pg_order_paid_access_ready', 'pg_order_paid_access_settled_sql'),
	'preorder_access' => array('pg_order_paid_access_waits_sql'),
	'order_completion' => array('pg_order_folder_access_held'),
	'contact_list' => array('pg_contact_list_organize_removals'),
	'contact_list_edit' => array('pg_contact_quick_member_ids')) as $module => $names) {
	foreach ($names as $name) {
		if (!preg_match('/^function ' . $name . '\(.*?^\}/ms', source('includes/fn/' . $module . '.php'), $found)) {
			throw new \Exception('Not found: ' . $name);
		}

		eval('namespace PgOrderGroupLeft; ' . $found[0]);
	}
}

preg_match_all("/^define\('PG_ACCESS_WAITS_.*$/m", source('includes/fn/preorder_access.php'), $marks);
eval(implode("\n", $marks[0]));
foreach (array('order_follow_counts', 'order_group_left') as $module) {
	eval('namespace PgOrderGroupLeft; ' . preg_replace(array('/^<\?php/', '/^\s*require_once.*$/m'), '', source('includes/fn/' . $module . '.php')));
}

function insert($table, array $row)
{
	db_q('INSERT INTO ' . $table . ' (' . implode(', ', array_keys($row)) . ') VALUES (' . implode(', ', array_fill(0, count($row), '?')) . ')', array_values($row));
}

// Contact 70 is in the groups 3 (Course) and 4 (Club & Co); product 1 joins
// 3, product 2 joins 4, product 3 none, product 4 joins 3 once paid, and
// product 5 joins a group filled by rules.
function shop(array $order = array(), array $lines = array(1), array $in = array(3, 4, 6))
{
	db::$con = new \PDO('sqlite::memory:');
	db::$con->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
	db::$missing = db::$said = array();

	foreach (array('orders (id INT, contact_id INT, type TEXT, status TEXT, total INT, paid_at INT, gift_card_short INT DEFAULT 0, order_number TEXT, follows_kind TEXT DEFAULT \'\')',
		'order_items (id INTEGER PRIMARY KEY, order_id INT, product_id INT, quantity INT, access_from TEXT, saved_for_later INT DEFAULT 0)',
		'products (id INT, contact_group_id INT, access_when_paid INT)', 'contact_groups (id INT, name TEXT, kind TEXT)',
		'contacts (id INT, first_name TEXT, last_name TEXT)', 'contacts_contact_groups_xref (contact_id INT, contact_group_id INT)',
		'config_text (name TEXT, value TEXT)', 'returned (order_id INT, order_item_id INT, quantity INT)') as $table) {
		db::$con->exec('CREATE TABLE ' . $table);
	}

	foreach (array(1 => array(3, 0), 2 => array(4, 0), 3 => array(0, 0), 4 => array(3, 1), 5 => array(6, 0)) as $id => $product) {
		insert('products', array('id' => $id, 'contact_group_id' => $product[0], 'access_when_paid' => $product[1]));
	}

	foreach (array(3 => array('Course', 'manual'), 4 => array('Club & Co', 'manual'), 6 => array('Big spenders', 'dynamic')) as $id => $group) {
		insert('contact_groups', array('id' => $id, 'name' => $group[0], 'kind' => $group[1]));
	}

	insert('contacts', array('id' => 70, 'first_name' => 'Ann', 'last_name' => 'Lee'));

	foreach ($in as $group_id) {
		insert('contacts_contact_groups_xref', array('contact_id' => 70, 'contact_group_id' => $group_id));
	}

	order(1, $order + array('status' => 'cancelled'), $lines);
}

function order($id, array $order, array $lines)
{
	insert('orders', $order + array('id' => $id, 'contact_id' => 70, 'type' => null, 'status' => 'complete', 'total' => 5000, 'paid_at' => 900, 'order_number' => (string) (1000 + $id)));

	foreach ($lines as $line) {
		insert('order_items', (is_array($line) ? $line : array('product_id' => $line)) + array('order_id' => $id, 'quantity' => 1));
	}
}

function named($order_ids = 1)
{
	return array_map(function ($note) { return $note['order_id'] . ' ' . $note['group_name']; }, pg_order_group_left_notes($order_ids));
}

function other($group = 0)
{
	$other = pg_order_group_left_other_order(pg_order_group_left_notes(1)[$group]);

	return ($other === null) ? null : $other['order_number'];
}

$taken_back = function ($name) { insert('config_text', array('name' => $name, 'value' => '1')); };
$waits = array('product_id' => 4, 'access_from' => PG_ACCESS_WAITS_PAYMENT);
$owed = array('status' => 'complete', 'paid_at' => 0);
$result = array();

shop(array(), array(1, 2, 3, 5, 1));
$result['two products two groups'] = named();
shop(array(), array(1), array(4));
$result['not in it'] = named();
shop(array('status' => 'complete'));
$result['paid'] = named();
shop($owed);
$result['never paid'] = named();
$taken_back('order_payment_taken_back_1');
$result['taken back'] = named();
$result['another order'] = pg_order_group_left_undone(array(11));
db_q('UPDATE orders SET paid_at = 950');
$result['paid again'] = named();
shop($owed);
$taken_back('order_payment_undone_1');
$result['counter receipt undone'] = named();
db::$missing = array('config_text');
$result['before the upgrade'] = named();
shop(array(), array($waits));
$result['cancelled, never joined'] = named();
shop(array(), array(array('access_from' => '2026-12-01') + $waits));
$result['cancelled, opened'] = named();
shop(array(), array(array('access_from' => PG_ACCESS_WAITS_PAYMENT, 'product_id' => 1)));
$result['gift card line, group at once'] = named();
shop(array(), array(array('product_id' => 1, 'saved_for_later' => 1)));
$result['saved for later'] = named();
shop(array('type' => 'marketplace'));
$result['marketplace'] = named();
shop();
db_q('DELETE FROM contact_groups WHERE id = 3');
$result['group deleted'] = named();
shop();
db_q('DELETE FROM contacts');
$result['contact deleted'] = named();
shop(array('contact_id' => 71));
$result['another contact'] = named();
shop(array('status' => 'complete'));
insert('returned', array('order_id' => 1, 'order_item_id' => 1, 'quantity' => 1));
$result['a line refunded'] = named();

shop();
$result['other']['none'] = other();
order(2, array('paid_at' => 0), array(1));
order(3, array('status' => 'cancelled'), array(1));
order(4, array(), array(2));
order(5, array('contact_id' => 71), array(1));
$result['other']['owed, cancelled, another group, another buyer'] = other();
order(6, array(), array(1));
insert('returned', array('order_id' => 6, 'order_item_id' => 6, 'quantity' => 1));
$result['other']['returned'] = other();
order(7, array(), array(4));
$result['other']['paid'] = other();

shop(array(), array(1, 2));
$note = pg_order_group_left_notes(1)[1];
$user = array('role' => 3, 'manage_contacts' => true, 'groups' => array(3, 4));
foreach (array('manager' => array('role' => 2), 'both groups' => $user, 'last group' => array('groups' => array(3)) + $user,
	'other group' => array('groups' => array(4)) + $user, 'no contacts' => array('manage_contacts' => false) + $user) as $who => $asks) {
	$result['may'][$who] = pg_order_group_left_may_take_out($asks, $note);
	$result['button'][$who] = strpos(pg_order_group_left_html(1, $asks), 'name="submit_leave_group" value="3"') !== false;
}
$order = db_item('SELECT * FROM orders');
$result['refused'] = array(pg_order_group_left_take_out(array('groups' => array(4)) + $user, $order, 3), pg_order_group_left_take_out($user, $order, 6), count(named()), db::$said);
$result['html'] = pg_order_group_left_html(1, $user, 'a"b');
$result['out'] = array(pg_order_group_left_take_out($user, $order, 3), named(), db::$said, pg_order_group_left_take_out($user, $order, 3), count(db::$said));

shop(array(), array(1, 2));
order(2, array('status' => 'cancelled'), array(2));
$one = new form();
pg_order_group_left_tell($one, 1);
$many = new form();
pg_order_group_left_tell($many, array(1, 2));
$none = new form();
pg_order_group_left_tell($none, array());
$result['told'] = array($one->notices, $many->notices, $none->notices);

echo '@@RESULT@@' . json_encode($result);
