<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A small shop for tests/api_order_answers_test.php: the handler of
 * POST /orders/{id}/answers and the rules it asks (order_line_answers.php)
 * read into a namespace of their own, over an SQLite database held in memory.
 * The functions below stand in for the database, the answer and the logs.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

namespace PgApiOrderAnswersTest;

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/orders.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/forms.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_line_answers.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_answers.php');

class Answered extends \Exception
{
	public $status;
	public $body;

	public function __construct($status, $body)
	{
		parent::__construct('answered');
		$this->status = $status;
		$this->body = $body;
	}
}

class State
{
	public static $con;
	public static $units = array();
	public static $dry = false;
	public static $busy = false;
	public static $refuse_insert = false;
	public static $subscription = 0;
	public static $audit = array();
	public static $log = array();
}

function e($value) { return str_replace("'", "''", (string) $value); }
function escape($value) { return e($value); }

function db_q($sql, array $params = array())
{
	if (State::$refuse_insert && (strpos($sql, 'INSERT INTO form_data') === 0)) {
		return false;
	}

	$sql = preg_replace('/(?<![\w])IF\(/', 'IIF(', strtr($sql, array('START TRANSACTION' => 'BEGIN', 'UNIX_TIMESTAMP()' => '900')));
	$statement = State::$con->prepare($sql);
	$statement->execute($params);

	return $statement;
}

function db_items($sql) { return db_q($sql)->fetchAll(\PDO::FETCH_ASSOC); }
function db_item($sql) { return db_q($sql)->fetch(\PDO::FETCH_ASSOC) ?: null; }
function db_values($sql) { return db_q($sql)->fetchAll(\PDO::FETCH_COLUMN); }
function db_value($sql) { return db_q($sql)->fetchColumn(); }
function api_row($sql) { return db_item($sql); }

function api_order_item_answers($order_id)
{
	return \api_order_item_answers_present(db_items("SELECT order_item_id, quantity_number, form_field_id, data, file_id, name, name AS label FROM form_data WHERE order_id = '" . (int) $order_id . "' ORDER BY id"), api_order_answers_base());
}

function api_order_answers_base() { return 'https://shop.example' . PATH; }
function pg_subscription_answers_left($order_id, $item_id, $piece, array $fields, array $changes) { return $changes ? State::$subscription : 0; }
function pg_orders_units_to_send(array $ids) { return State::$units; }

function pg_product_form_order_pieces($item, $type, $quantity)
{
	return \pg_product_form_pieces($type, $quantity, (int) db_value("SELECT MAX(quantity_number) FROM form_data WHERE order_item_id = '" . (int) $item . "'"));
}

function pg_order_ship_mark_lock($order_id) { return !State::$busy; }
function pg_order_ship_mark_unlock($order_id) {}
function pg_audit($action, $type, $id, array $before, array $after, $label) { State::$audit[] = array($action, $type, $id, $before, $after, $label); }
function log_activity($text, $user = '') { State::$log[] = array($text, $user); }
function api_current_app() { return array('name' => 'Workshop', 'api_key' => 'pgak_1', 'owner' => array('id' => 4, 'username' => 'clerk')); }
function api_dry_run_requested() { return State::$dry; }
function api_dry_run_stop($would, $resource, $detail = array()) { throw new Answered(200, array('dry_run' => true, 'would' => $would, 'resource' => $resource, 'detail' => $detail)); }
function api_ok($body, $status = 200) { throw new Answered($status, $body); }
function api_fail($status, $code, $message, $field = null, $errors = null) { throw new Answered($status, array('code' => $code, 'message' => $message, 'field' => $field, 'errors' => $errors)); }
function api_fail_validation($message, $field = null) { api_fail(422, 'validation_failed', $message, $field); }
function api_fail_not_found($what = '') { api_fail(404, 'not_found', $what); }
function api_field_error($field, $code, $message) { return array('field' => $field, 'code' => $code, 'message' => $message); }

// The runner's own variables are in reach of this file: nothing is set outside
// a function.
array_map(function ($file) {
	eval('namespace ' . __NAMESPACE__ . '; ' . preg_replace(
		array('/^<\?php/', '/^\s*require_once.*$/m', '/^if \(!defined\(.*?^\}/ms'),
		'',
		str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file))
	));
}, array('includes/fn/order_line_answers.php', 'includes/api/resources/order_answers.php'));

// Order 1: line 10 of three pieces, a form each. Order 2: line 20, one piece.
// Fields: 1 a required text of ten letters, 2 a check box group, 3 a date,
// 4 a list whose stored choice is gone, 5 rich text, 6 a file, 7 deleted since.
function shop($status = 'complete', $sent = 0, $to_send = 3)
{
	State::$con = new \PDO('sqlite::memory:');
	State::$con->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
	State::$dry = State::$busy = State::$refuse_insert = false;
	State::$subscription = 0;
	State::$audit = State::$log = array();
	State::$units = array(
		1 => array(10 => array('ordered' => 3, 'refunded' => 0, 'sent' => $sent, 'to_send' => $to_send, 'known' => true)),
		2 => array(20 => array('ordered' => 1, 'refunded' => 0, 'sent' => 0, 'to_send' => 1, 'known' => true)),
	);

	foreach (array(
		"CREATE TABLE orders (id INTEGER, order_number TEXT, status TEXT, last_modified_timestamp INTEGER)",
		"CREATE TABLE products (id INTEGER, short_description TEXT, form_quantity_type TEXT)",
		"CREATE TABLE order_items (id INTEGER, order_id INTEGER, ship_to_id INTEGER, product_id INTEGER, product_name TEXT, quantity INTEGER, saved_for_later INTEGER DEFAULT 0)",
		"CREATE TABLE files (id INTEGER, name TEXT, description TEXT, attachment INTEGER, folder INTEGER)",
		"CREATE TABLE form_fields (id INTEGER, name TEXT, label TEXT, type TEXT, multiple INTEGER DEFAULT 0, required INTEGER, maxlength INTEGER, size INTEGER DEFAULT 0, rows INTEGER DEFAULT 0, cols INTEGER DEFAULT 0, sort_order INTEGER)",
		"CREATE TABLE form_field_options (id INTEGER PRIMARY KEY, form_field_id INTEGER, label TEXT, value TEXT, sort_order INTEGER)",
		"CREATE TABLE form_data (id INTEGER PRIMARY KEY, form_id INTEGER DEFAULT 0, form_field_id INTEGER, data TEXT, file_id INTEGER DEFAULT 0, order_id INTEGER, order_item_id INTEGER, quantity_number INTEGER, name TEXT, type TEXT, ship_to_id INTEGER DEFAULT 0)",
		"INSERT INTO orders VALUES (1, '1001', '" . $status . "', 5), (2, '1002', 'complete', 5)",
		"INSERT INTO products VALUES (5, 'Cup', 'One Form per Quantity')",
		"INSERT INTO order_items (id, order_id, ship_to_id, product_id, product_name, quantity) VALUES (10, 1, 3, 5, 'CUP', 3), (20, 2, 4, 5, 'CUP', 1)",
		"INSERT INTO files VALUES (9, 'cup.jpg', '', 1, 1)",
		"INSERT INTO form_fields (id, name, label, type, required, maxlength, sort_order) VALUES (1, 'text', 'Text:', 'text box', 1, 10, 1), (2, 'sides', 'Sides', 'check box', 0, 0, 2),
			(3, 'day', 'Day', 'date', 0, 0, 3), (4, 'colour', 'Colour', 'pick list', 0, 0, 4), (5, 'story', 'Story', 'text area', 0, 0, 5), (6, 'photo', 'Photo', 'file upload', 0, 0, 6)",
		"INSERT INTO form_field_options (form_field_id, label, value, sort_order) VALUES (2, 'Front', 'Front', 1), (2, 'Back', 'Back', 2), (4, 'Red', 'Red', 1)",
	) as $sql) {
		db_q($sql);
	}

	foreach (array(array(1, 10, 1), array(1, 10, 2), array(1, 10, 3), array(2, 20, 1)) as $piece) {
		foreach (array(array(1, 'Ayse', 'standard', 0), array(2, 'Front', 'standard', 0), array(3, '2026-12-31', 'date', 0), array(4, 'Purple', 'standard', 0),
			array(5, '<p><a href="{path}us">us</a></p>', 'html', 0), array(6, 'cup.jpg', 'standard', 9), array(7, 'old', 'standard', 0)) as $row) {
			db_q("INSERT INTO form_data (order_id, order_item_id, quantity_number, form_field_id, data, type, file_id, name) VALUES (?, ?, ?, ?, ?, ?, ?, ?)", array_map('strval', array_merge($piece, $row, array('field_' . $row[0]))));
		}
	}
}

// [field id, value] pairs as the body's objects.
function items(array $pairs)
{
	return array_map(function ($pair) {
		return array('field_id' => $pair[0], 'value' => $pair[1]);
	}, $pairs);
}

function call(array $answers, array $was = array(), array $more = array())
{
	try {
		api_orders_answers_update($more + array('id' => 1, 'order_item_id' => 10, 'unit' => 2, 'answers' => items($answers)) + ($was ? array('answers_was' => items($was)) : array()));
	} catch (Answered $answer) {
		return array($answer->status, $answer->body);
	}

	return array(0, null);
}

function code(array $answer) { return $answer[0] . ' ' . (isset($answer[1]['code']) ? $answer[1]['code'] : '') . ' ' . (isset($answer[1]['field']) ? $answer[1]['field'] : ''); }

function stored($field, $unit = 2, $item = 10)
{
	return db_values("SELECT data FROM form_data WHERE order_item_id = " . $item . " AND quantity_number = " . $unit . " AND form_field_id = " . $field . " ORDER BY id");
}

// One piece of line 10 as the read gives it.
function api_order_answers_correctable_unit($unit)
{
	return api_order_answers_correctable(1, array(10))[10]['units'][$unit - 1];
}
