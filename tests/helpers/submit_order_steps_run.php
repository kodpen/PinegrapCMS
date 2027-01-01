<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs the steps submit_order() shares with other doors as they are written:
 * the contact a checkout takes and writes (includes/fn/checkout_contact.php),
 * over an in-memory SQLite copy of its tables, and the checks before the
 * payment (includes/fn/order_checks.php), with what each of them says played
 * by the test. Prints the rows and the steps as JSON. A process of its own,
 * because the stand-ins take names the test runner has. Usage:
 * php submit_order_steps_run.php <1 for a signed-in buyer, else 0>
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

namespace Steps;

use PDO;

if (PHP_SAPI !== 'cli') {
	exit;
}

error_reporting(E_ALL);
ini_set('display_errors', '1');
require_once __DIR__ . '/sqlite.php';

define('PG_FUNCTIONS_DIR', '');
define('Steps\USER_LOGGED_IN', ($argv[1] ?? '') === '1');

class db
{
	public static $con;
	public static $steps = array();
	public static $says = array();
}

class liveform
{
	public $values;
	public $notices = array();
	public $errors = array();
	public function __construct($values) { $this->values = $values; }
	public function get_field_value($field) { return $this->values[$field] ?? ''; }
	public function get($field) { return $this->get_field_value($field); }
	public function field_in_session($field) { return array_key_exists($field, $this->values); }
	public function mark_error($field, $text) { $this->errors[] = $field; }
	public function add_notice($text) { $this->notices[] = $text; }
	public function check_field_error($field) { return in_array($field, $this->errors, true); }
	public function check_form_errors() { return (bool) $this->errors; }
	public function check_form_notices() { return (bool) $this->notices; }
}

// The database: MySQL's INSERT ... SET is written the way SQLite reads it.
function run($sql, $params = array())
{
	if (preg_match('/^\s*INSERT INTO (\w+)\s+SET\s+(.*)$/s', $sql, $insert) === 1) {
		$columns = array_map('trim', explode(',', $insert[2]));
		$sql = 'INSERT INTO ' . $insert[1] . ' (' . implode(', ', array_map(function ($set) { return trim(explode('=', $set)[0]); }, $columns)) . ') VALUES ('
			. implode(', ', array_map(function ($set) { return trim(explode('=', $set, 2)[1]); }, $columns)) . ')';
	}

	$statement = db::$con->prepare($sql);
	$statement->execute($params);

	return (object) array('rows' => preg_match('/^\s*SELECT/', $sql) ? $statement->fetchAll(PDO::FETCH_ASSOC) : array(), 'at' => 0);
}
function db_q($sql, $params) { return run($sql, $params); }
function mysqli_query($con, $sql) { return run($sql); }
function mysqli_fetch_assoc($result) { return $result->rows[$result->at++] ?? null; }
function mysqli_num_rows($result) { return count($result->rows); }
function pg_contact_insert($set, array $params = array()) { run('INSERT INTO contacts SET ' . $set, $params); return (int) db::$con->lastInsertId(); }
function db($sql) { $row = run($sql)->rows[0] ?? array(''); return reset($row); }
function db_value($sql) { return db($sql); }
function db_item($sql) { return run($sql)->rows[0] ?? array(); }
function db_values($sql) { return db::$says['lines'] ?? array(1, 2); }
function e($value) { return str_replace("'", "''", (string) $value); }
function escape($value) { return e($value); }
function pg_tr_data_text($text) { return $text; }
function pg_cart_notice_product_name($short_description, $name) { return ($short_description !== '') ? $short_description : $name; }
function h($value) { return $value; }
function output_error($text) { echo $text; exit(1); }
function lang($text) { return is_array($text) ? strtr($text['string'], array('{var:1}' => $text['vars'][0])) : $text; }

// What the contact's steps ask and tell.
function pg_contact_opt_in_sql() { return "opt_in = '0', opt_in_unasked = '1'"; }
function pg_audience_orders_group_id() { return 21; }
function pg_audience_door_join($contact_id, $group) { db::$steps[] = 'joins ' . $contact_id . ' to ' . $group; }
function pg_audit_fetch($table, $id) { return array('id' => $id); }
function pg_audit_site_record($action, $table, $id, $before = null) { db::$steps[] = $action . ' ' . $id . ' ' . (string) db("SELECT first_name FROM contacts WHERE id = '" . $id . "'"); }
function pg_order_tax_save_typed($order_id, $form) { db::$steps[] = 'tax number of ' . $order_id; }
function pg_checkout_opt_in($drawn, $made, $posted, $contact_id, $email, $user_id) { return array('set' => $drawn ? "opt_in = '" . $posted . "', " : '', 'answered' => $drawn); }
function pg_email_given($old, $new) { return ($new !== '') && ((string) $old !== $new); }
function pg_email_keep_opt_out($id, $email, $asked, $own) { db::$steps[] = 'opt-out kept'; }
function pg_checkout_opt_in_spread() {}
function pg_email_move_waiting_mail($old, $new) { db::$steps[] = 'mail from ' . $old . ' to ' . $new; }
function pg_consent_checkout_sms_answers() { return array(); }
function pg_contact_postcode_length() { return 10; }
function pg_checkout_sms_answers() { return array(); }
function pg_consent_log_checkout($email, $user_id, $contact_id, $answered) { db::$steps[] = 'consent ' . $contact_id . ' ' . $answered; }
function pg_announce_contact_created($id) { db::$steps[] = 'announces ' . $id . ' ' . (string) db("SELECT email_address FROM contacts WHERE id = '" . $id . "'"); }
function pg_checkout_fill_contact_tax($id, $number, $office, $country, $user_id, $audit) { db::$steps[] = 'fills tax ' . $number . ($audit ? ' traced' : ''); }
function pg_checkout_fill_contact_phone($id, $phone, $drawn, $user_id, $audit) { db::$steps[] = 'fills phone ' . $phone . ($audit ? ' traced' : ''); }
function pg_checkout_opt_in_alone($form, $id, $made, $user_id, $audit) { db::$steps[] = 'answers alone' . ($made ? ' new' : '') . ($audit ? ' traced' : ''); }

// What the checks before the payment ask.
function said($step, $answer) { db::$steps[] = $step; return db::$says[$step] ?? $answer; }
function remove_order_item($id) { db::$steps[] = 'removes ' . $id; }
function pg_base_move_cart_confirm($id) { return said('base currency', false); }
function pg_cart_tax_rule_notices($id) { return said('tax rule', array()); }
function check_quantity($form) { said('quantity', null); }
function pg_order_gift_card_lines_over_limit($id) { return said('gift card limit', 0); }
function pg_gift_card_line_quantity_error() { return 'too many'; }
function check_inventory($form) { said('stock', null); }
function check_reservations($form) { said('places', null); }
function pg_product_form_lines_over_limit($id) { return said('pieces', array()); }
function pg_bundle_part_answers_gone_drop($id) { said('answers gone', null); }
function pg_product_form_missing_told($id) { return said('answers missing', array()); }
function pg_order_item_active_sql() { return ''; }
function pg_required_products_held($id) { return array_fill_keys(array_column(run('SELECT product_id FROM order_items WHERE order_id = ' . (int) $id)->rows, 'product_id'), true); }
function pg_required_product_add($product, $line) { return said('adds ' . $product, true); }
function pg_required_product_error($name) { return $name; }
function pg_required_product_notice($product, $required) { return 'added'; }
function pg_cart_free_lines_alone($id) { return said('free lines', array()); }
function pg_stock_pickup_free_lines_alone($id) { return $id === 9; }
function pg_minimum_order_customer() { return array(); }
function get_order_subtotal() { return 100.4; }
function pg_minimum_order_check($customer, $goods, $rate) { return said('minimum', array('ok' => true)) + array('asked' => $goods); }
function pg_order_log_money($amount) { return (string) $amount; }
function pg_log_lang($text) { return $text['string']; }
function log_activity($text) { db::$steps[] = 'logged'; }
function pg_order_offer_use_check($id) { return said('offers', 'ok'); }
function pg_customer_quantity_check_order($id) { return said('customer', array('over' => array(), 'state' => 'ok')); }
function pg_stock_hold_place($id) { return said('hold', array('placed' => true)); }
function update_order_item_prices() { said('priced', null); }
function apply_offers_to_cart() { said('offers applied', null); }

// The files as they are, in this namespace; what they load is played above.
foreach (array('checkout_contact', 'order_checks') as $module) {
	$source = (string) file_get_contents(dirname(__DIR__, 2) . '/pinegrap/includes/fn/' . $module . '.php');
	$source = (string) preg_replace('/^\s*require_once\(PG_FUNCTIONS_DIR[^;]*;\r?$/m', '', $source);
	eval('namespace Steps;' . substr($source, 5));
}

function fresh()
{
	db::$con = pg_test_sqlite(array('UNIX_TIMESTAMP' => function () { return '1'; }));
	db::$steps = array();
	db::$says = array();
	$_SESSION = array();
	$columns = 'salutation, first_name, last_name, company, business_address_1, business_address_2, business_city, business_state, business_zip_code, business_country, business_phone, business_fax, tax_number, tax_office, email_address, lead_source, description';
	db::$con->exec('CREATE TABLE contacts (id INTEGER PRIMARY KEY, ' . $columns . ", opt_in, opt_in_unasked, user, timestamp)");
	db::$con->exec('CREATE TABLE user (user_id INTEGER PRIMARY KEY, user_contact INT)');
	db::$con->exec('CREATE TABLE orders (id INTEGER PRIMARY KEY, user_id INT, contact_id INT DEFAULT 0, billing_complete INT DEFAULT 0)');
	db::$con->exec('CREATE TABLE order_items (id INTEGER PRIMARY KEY, order_id INT, product_id INT)');
	db::$con->exec('CREATE TABLE products (id INTEGER PRIMARY KEY, name TEXT, short_description TEXT)');
	// 1 an order's guest; 2 the account 5's.
	db::$con->exec("INSERT INTO contacts (id, first_name, email_address, business_fax, tax_number, opt_in) VALUES (1, 'Gil', 'gil@example.com', '11', 'T1', 1), (2, 'Own', 'own@example.com', '22', 'T2', 1)");
	db::$con->exec('INSERT INTO user VALUES (5, 2), (6, 0)');
	db::$con->exec('INSERT INTO orders (id) VALUES (7)');
	db::$con->exec("INSERT INTO products VALUES (30, 'CUP', 'Cup')");
}

// One checkout: the contact taken and written, as submit_order() ('submit')
// or express_order.php ('express') does it.
function checkout($door, $user_id, $contact_id, $order_contact, array $form, $sql = '')
{
	fresh();

	if ($sql !== '') {
		db::$con->exec($sql);
	}

	db::$con->exec('UPDATE orders SET contact_id = ' . (int) $order_contact);
	$form = new liveform($form + array('billing_first_name' => 'Ann', 'billing_last_name' => "O'Neil", 'billing_city' => 'Austin', 'billing_phone_number' => '555', 'billing_email_address' => 'ann@example.com'));
	$form->errors = isset($form->values['refused']) ? array('billing_zip_code') : array();
	$taken = pg_checkout_contact_take(7, $user_id, $contact_id, $door === 'express');
	pg_checkout_contact_write(7, $taken['contact_id'], $user_id, $taken['made'], '1', false, $form, ($door === 'submit') || !$taken['made']);
	$row = run('SELECT first_name, last_name, business_city, business_phone, business_fax, tax_number, email_address, opt_in, user FROM contacts WHERE id = ' . (int) $taken['contact_id'])->rows[0];

	return array(
		'contact' => (int) $taken['contact_id'],
		'made'    => $taken['made'],
		'row'     => array_map('strval', array_values($row)),
		'order'   => array_map('strval', array_values(run('SELECT user_id, contact_id, billing_complete FROM orders')->rows[0])),
		'user'    => (int) db('SELECT user_contact FROM user WHERE user_id = 6'),
		'steps'   => db::$steps,
	);
}

$box = array('opt_in_displayed' => 'true');
$undrawn = array('update_contact_displayed' => 'false');
$out = array('checkouts' => array());

foreach (array('submit', 'express') as $door) {
	$out['checkouts'][$door] = USER_LOGGED_IN
		? array(
			'own, box ticked'     => checkout($door, 5, 2, 0, $box + array('update_contact' => '1', 'tax_number' => 'N9', 'billing_fax_number' => '99')),
			'own, not updated'    => checkout($door, 5, 2, 0, $box + array('tax_number' => 'N9')),
			'none yet'            => checkout($door, 6, '', 0, $box + $undrawn + array('tax_number' => 'N9')),
			'none yet, unticked'  => checkout($door, 6, '', 0, $box + array('update_contact_displayed' => 'true')),
			'made by a refused one' => checkout($door, 6, 3, 0, $undrawn, "INSERT INTO contacts (id, first_name, last_name, company, email_address, business_address_1, business_city, business_phone, tax_number, opt_in) VALUES (3, '', '', '', '', '', '', '111', 'T3', 0)"),
			'none yet, refused'   => checkout($door, 6, '', 0, $undrawn + array('refused' => '1')),
			'own, not drawn'      => checkout($door, 5, 2, 0, $undrawn),
			'own, company alone'  => checkout($door, 6, 3, 0, $undrawn, "INSERT INTO contacts (id, first_name, last_name, company, email_address, business_address_1, business_city, business_phone, tax_number, opt_in) VALUES (3, '', '', 'Shop', '', '', '', '111', 'T3', 0)"),
		)
		: array(
			'new'                 => checkout($door, '', '', 0, $box),
			'the order\'s'        => checkout($door, '', '', 1, array()),
			'an account\'s'       => checkout($door, '', '', 2, $box),
			'gone'                => checkout($door, '', '', 99, $box),
		);
}

// The submits of one visit: each finds the contact as the one before left it.
function visit(array $submits)
{
	fresh();
	$told = array();

	foreach ($submits as $whole) {
		$form = new liveform(array('billing_email_address' => $whole ? 'ann@example.com' : ''));
		$taken = pg_checkout_contact_take(7, '', '', false);
		db::$steps = array();
		pg_checkout_contact_write(7, $taken['contact_id'], '', $taken['made'], '1', false, $form, false);
		pg_checkout_contact_announce($taken['contact_id'], $taken['made'], $whole);
		$told[] = array_values(preg_grep('/^announces/', db::$steps));
	}

	return $told;
}

$out['announced'] = array('whole' => visit(array(true, true)), 'refused first' => visit(array(false, true, true)));

// The lines: two, the first of a product that is off and the second one that requires another.
function lines(array $says = array(), $returned = false, $off = false)
{
	fresh();
	db::$says = $says;
	$form = new liveform(array());
	$line = array('id' => 10, 'enabled' => 1, 'product_name' => 'PEN', 'short_description' => 'Pen', 'required_product' => 0);
	pg_order_lines_check(7, array(array('order_item_id' => 1, 'enabled' => $off ? 0 : 1) + $line, array('order_item_id' => 2, 'required_product' => $off ? 30 : 0) + $line), $form, $returned);

	return array('steps' => db::$steps, 'errors' => $form->errors, 'notices' => count($form->notices));
}

$out['lines'] = array(
	'fine'     => lines(),
	'returned' => lines(array(), true, true),
	'off'      => lines(array(), false, true),
	'told'     => lines(array('base currency' => true, 'tax rule' => array('a', 'b'), 'gift card limit' => 1, 'pieces' => array(4 => 'x'), 'answers missing' => array('f' => 'y'),
		'free lines' => array(array('ship_to_id' => 9), array('ship_to_id' => 8, 'short_description' => 'Pen')))),
	'not sold' => lines(array('adds 30' => false), false, true),
);

function step($does, array $says = array())
{
	fresh();
	db::$says = $says;
	$form = new liveform(array());
	$answer = $does($form);

	return array('answer' => $answer, 'steps' => db::$steps, 'errors' => $form->errors, 'notices' => count($form->notices));
}

$minimum = function ($form) { return pg_order_minimum_check(7, $form); };
$uses = function ($form) { return pg_order_uses_check(7, $form); };
$hold = function ($form) { return pg_order_stock_hold_check(7, $form); };
$out['steps'] = array(
	'minimum met'     => step($minimum),
	'under it'        => step($minimum, array('minimum' => array('ok' => false, 'message' => 'm', 'minimum' => 5))),
	'uses fine'       => step($uses),
	'offer gone'      => step($uses, array('offers' => 'changed', 'customer' => array('over' => array(array('sentence' => 's')), 'state' => 'ok'))),
	'both busy'       => step($uses, array('offers' => 'busy', 'customer' => array('over' => array(), 'state' => 'busy'))),
	'held'            => step($hold),
	'not held'        => step($hold, array('hold' => array('placed' => false, 'product_id' => 3))),
);

echo json_encode($out);
