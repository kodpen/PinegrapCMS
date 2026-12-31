<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs the product's own apply_offers_to_cart() over carts held in an
 * in-memory SQLite copy of the tables it reads, and prints what each line is
 * charged as JSON. The functions of includes/fn/ecommerce.php are loaded from
 * a copy that reads a query's rows from SQLite; the market, the member's
 * prices and the visitor's country stand still. A process of its own, because
 * the test runner has the real db_*().
 *
 * The first argument is a list of cases, each with:
 *   products    id => price, or id => column => value
 *   groups      id => product ids
 *   offers      id => column => value, with 'rule' (products, quantity,
 *               subtotal), 'conditions' (type, int_value, text_value) and
 *               'actions' (offer_actions columns, 'methods': the shipping
 *               methods a delivery discount names)
 *   lines       product, quantity, to (the recipient's id, 0 for none)
 *   deliveries  recipient's id => ship_tos columns
 *   code        the order's offer code
 *   contact     the contact groups of the signed-in customer (a guest)
 *   passes      how often the offers are applied (2)
 *
 * The recipient mode is the second argument: 'multi-recipient' (the default)
 * or 'single recipient'.
 *
 * Not a test file.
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
set_error_handler(function ($severity, $message, $file, $line) {
	throw new ErrorException($message, 0, $severity, $file, $line);
});

define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');
require_once(__DIR__ . '/contact_since_none.php');
define('ECOMMERCE', true);
define('ECOMMERCE_SHIPPING', true);
define('ECOMMERCE_CREDIT_DEBIT_CARD', false);
define('ECOMMERCE_PAYMENT_GATEWAY', '');
define('ECOMMERCE_RECIPIENT_MODE', $argv[2] ?? 'multi-recipient');

$cases = json_decode((string) $argv[1], true);
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$tables = array(
	'products' => "id INTEGER PRIMARY KEY, name DEFAULT '', price INTEGER DEFAULT 0, enabled INTEGER DEFAULT 1, shippable INTEGER DEFAULT 1, gift_card INTEGER DEFAULT 0, selection_type DEFAULT 'quantity', recycled_timestamp INTEGER DEFAULT 0, recurring INTEGER DEFAULT 0, start INTEGER DEFAULT 0",
	'products_groups_xref' => 'product INTEGER, product_group INTEGER',
	'orders' => "id INTEGER PRIMARY KEY, special_offer_code DEFAULT '', discount_offer_id INTEGER DEFAULT 0, billing_email_address DEFAULT ''",
	'ship_tos' => 'id INTEGER PRIMARY KEY, order_id INTEGER, complete INTEGER DEFAULT 0, shipping_method_id INTEGER DEFAULT 0, shipping_cost INTEGER DEFAULT 0, original_shipping_cost INTEGER DEFAULT 0, offer_id INTEGER DEFAULT 0',
	'order_items' => 'id INTEGER PRIMARY KEY, order_id INTEGER, product_id INTEGER, ship_to_id INTEGER DEFAULT 0, quantity INTEGER, price INTEGER, added_by_offer INTEGER DEFAULT 0, discounted_by_offer INTEGER DEFAULT 0, offer_id INTEGER DEFAULT 0, offer_action_id INTEGER DEFAULT 0, saved_for_later INTEGER DEFAULT 0, recurring_start_date DEFAULT \'\'',
	'offers' => "id INTEGER PRIMARY KEY, code DEFAULT '', scope DEFAULT 'order', multiple_recipients INTEGER DEFAULT 0, description DEFAULT '', status DEFAULT 'enabled', require_code INTEGER DEFAULT 0, start_date DEFAULT '2000-01-01', end_date DEFAULT '2999-12-31',"
		. " offer_rule_id INTEGER DEFAULT 0, upsell INTEGER DEFAULT 0, upsell_message DEFAULT '', upsell_trigger_subtotal INTEGER DEFAULT 0, upsell_trigger_quantity INTEGER DEFAULT 0, upsell_action_button_label DEFAULT '', upsell_action_page_id INTEGER DEFAULT 0, only_apply_best_offer INTEGER DEFAULT 1",
	'offer_rules' => 'id INTEGER PRIMARY KEY, required_subtotal INTEGER DEFAULT 0, required_quantity INTEGER DEFAULT 0',
	'offer_rules_products_xref' => 'offer_rule_id INTEGER, product_id INTEGER',
	'offer_conditions' => "offer_id INTEGER, type, int_value INTEGER DEFAULT 0, text_value DEFAULT ''",
	'offers_offer_actions_xref' => 'offer_id INTEGER, offer_action_id INTEGER',
	'offer_actions' => "id INTEGER PRIMARY KEY, name DEFAULT '', type DEFAULT 'discount product', discount_order_amount INTEGER DEFAULT 0, discount_order_percentage INTEGER DEFAULT 0, discount_product_product_id INTEGER DEFAULT 0, discount_product_group_id INTEGER DEFAULT 0,"
		. " discount_product_target DEFAULT '', discount_product_amount INTEGER DEFAULT 0, discount_product_percentage INTEGER DEFAULT 0, add_product_product_id INTEGER DEFAULT 0, add_product_quantity INTEGER DEFAULT 0, add_product_discount_amount INTEGER DEFAULT 0,"
		. ' add_product_discount_percentage INTEGER DEFAULT 0, discount_shipping_percentage INTEGER DEFAULT 0',
	'offer_actions_shipping_methods_xref' => 'offer_action_id INTEGER, shipping_method_id INTEGER',
	'user' => 'user_id INTEGER PRIMARY KEY, user_email DEFAULT \'\', user_contact INTEGER DEFAULT 0',
	'contacts_contact_groups_xref' => 'contact_id INTEGER, contact_group_id INTEGER',
);

foreach ($tables as $name => $columns) {
	$pdo->exec('CREATE TABLE ' . $name . ' (' . $columns . ')');
}

function offer_cart_insert($table, $row)
{
	global $pdo;

	$pdo->prepare('INSERT INTO ' . $table . ' (' . implode(', ', array_keys($row)) . ') VALUES (' . implode(', ', array_fill(0, count($row), '?')) . ')')
		->execute(array_values($row));

	return (int) $pdo->lastInsertId();
}

// A query's rows, kept in an object the way a mysqli_result holds them, every
// value a string as MySQL answers it.
class offer_cart_rows
{
	public $rows;

	public function __construct($rows)
	{
		$this->rows = array_map(function ($row) {
			return array_map(function ($value) { return ($value === null) ? null : (string) $value; }, $row);
		}, $rows);
	}
}

function db_q($sql, $values = array())
{
	global $pdo;

	$statement = $pdo->prepare(str_replace(array('CURRENT_DATE()', 'AS signed)'), array("date('now')", 'AS INTEGER)'), $sql));
	$statement->execute(array_values($values));

	return $statement->columnCount() ? new offer_cart_rows($statement->fetchAll(PDO::FETCH_ASSOC)) : true;
}
function offer_cart_fetch($result) { return array_shift($result->rows); }
function offer_cart_count($result) { return count($result->rows); }
function db_q_rows($sql, $values = array()) { return db_q($sql, $values)->rows; }
function mysqli_fetch_items($result) { return $result->rows; }
function db($sql) { return db_q($sql); }
function db_items($sql) { return db_q($sql)->rows; }
function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : null; }
function db_values($sql) { return array_map(function ($row) { return reset($row); }, db_items($sql)); }
function db_value($sql) { $values = db_values($sql); return $values ? $values[0] : ''; }
function e($value) { return str_replace("'", "''", (string) $value); }
function escape($value) { return e($value); }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function output_error($message) { throw new RuntimeException($message); }
function pg_schema_has($table, $column = null)
{
	global $tables;

	return isset($tables[$table]) && (($column === null) || (strpos(', ' . $tables[$table], ', ' . $column . ' ') !== false));
}
function array_finder($rows, $key, $value)
{
	foreach ($rows as $row) {
		if ($row[$key] == $value) {
			return $row;
		}
	}

	return null;
}

// A guest, or the customer of the case; one currency, no ladder of the ERP.
function pg_buyer() { global $buyer_id; return array('named' => ($buyer_id > 0), 'signed_in' => ($buyer_id > 0), 'id' => $buyer_id, 'contact_id' => $buyer_id, 'member' => false); }
function pg_market_cart_offer_row($row) { return $row; }
function pg_market_cart_step() { return 1; }
function pg_market_cart_member_prices($prices) { return $prices; }
function pg_round_to_step($amount, $step) { return $amount; }
function pg_market_cart_round($amount) { return $amount; }
function pg_cart_line_offer_row($row) { return $row; }
function pg_market_cart() { return array(); }
// The products track no stock: a gift is given in full.
function pg_offer_gift_units($order_id, $product_id, $wanted) { return $wanted; }
function pg_market_cart_tiers_for($market, $tiers) { return $tiers; }
function pg_cart_new_line_price($product_id, $ship_to_id, $price) { return $price; }
function pg_cart_line_price($line_id, $price) { return $price; }
function pg_live_page_name($id) { return ''; }

$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/ecommerce.php');
$source = str_replace("require_once(PG_FUNCTIONS_DIR . '/includes/fn/offer_gift_stock.php');", '', $source);
$source = str_replace(
	array('mysqli_fetch_assoc(', 'mysqli_num_rows(', 'mysqli_query(db::$con, ', 'function pg_erp_member_prices(', 'function pg_offer_products_by_group('),
	array('offer_cart_fetch(', 'offer_cart_count(', 'db_q(', 'function offer_cart_member_prices(', 'function offer_cart_products_by_group('),
	$source);

function pg_erp_member_prices() { return array(); }
function pg_offer_products_by_group($group_ids)
{
	$by_group = array();

	foreach ((array) $group_ids as $group_id) {
		$by_group[$group_id] = array_map('intval', db_values('SELECT product FROM products_groups_xref WHERE product_group = ' . (int) $group_id));
	}

	return $by_group;
}

$file = tempnam(sys_get_temp_dir(), 'pgoffer');
file_put_contents($file, $source);
require $file;
unlink($file);
require PG_FUNCTIONS_DIR . '/includes/fn/widgets_lists_checkout.php';

$out = array();
// Offers, rules and orders keep their ids apart from one case to the next: the
// product remembers an offer's conditions and results for the whole request.
$offset = 0;

foreach ($cases as $name => $case) {
	foreach (array_keys($tables) as $table) {
		$pdo->exec('DELETE FROM ' . $table);
	}

	$offset += 100;
	$_SESSION = array('ecommerce' => array('order_id' => $offset));
	offer_cart_insert('orders', array('id' => $offset, 'special_offer_code' => $case['code'] ?? ''));

	$buyer_id = isset($case['contact']) ? $offset : 0;

	if ($buyer_id) {
		offer_cart_insert('user', array('user_id' => $buyer_id, 'user_contact' => $buyer_id));

		foreach ($case['contact'] as $group_id) {
			offer_cart_insert('contacts_contact_groups_xref', array('contact_id' => $buyer_id, 'contact_group_id' => $group_id));
		}
	}

	foreach ($case['products'] as $id => $product) {
		offer_cart_insert('products', array('id' => $id, 'name' => 'P' . $id) + (is_array($product) ? $product : array('price' => $product)));
	}

	foreach ($case['groups'] ?? array() as $id => $product_ids) {
		foreach ($product_ids as $product_id) {
			offer_cart_insert('products_groups_xref', array('product' => $product_id, 'product_group' => $id));
		}
	}

	foreach ($case['offers'] as $id => $offer) {
		$offer_id = $offset + $id;
		$row = array_diff_key($offer, array('rule' => 1, 'conditions' => 1, 'actions' => 1));

		if (isset($offer['rule'])) {
			$row['offer_rule_id'] = $offer_id;
			offer_cart_insert('offer_rules', array('id' => $offer_id, 'required_subtotal' => $offer['rule']['subtotal'] ?? 0, 'required_quantity' => $offer['rule']['quantity'] ?? 0));

			foreach ($offer['rule']['products'] ?? array() as $product_id) {
				offer_cart_insert('offer_rules_products_xref', array('offer_rule_id' => $offer_id, 'product_id' => $product_id));
			}
		}

		offer_cart_insert('offers', array('id' => $offer_id) + $row + array('code' => 'O' . $id));

		foreach ($offer['conditions'] ?? array() as $condition) {
			offer_cart_insert('offer_conditions', array('offer_id' => $offer_id) + $condition);
		}

		foreach ($offer['actions'] as $action) {
			$action_id = offer_cart_insert('offer_actions', array_diff_key($action, array('methods' => 1)));
			offer_cart_insert('offers_offer_actions_xref', array('offer_id' => $offer_id, 'offer_action_id' => $action_id));

			foreach ($action['methods'] ?? array() as $method_id) {
				offer_cart_insert('offer_actions_shipping_methods_xref', array('offer_action_id' => $action_id, 'shipping_method_id' => $method_id));
			}
		}
	}

	$ids = array();

	foreach ($case['lines'] as $line) {
		$to = $line['to'] ?? 0;

		if ($to && !db_value('SELECT id FROM ship_tos WHERE id = ' . (int) $to)) {
			offer_cart_insert('ship_tos', array('id' => $to, 'order_id' => $offset) + ($case['deliveries'][$to] ?? array()));
		}

		$ids[] = offer_cart_insert('order_items', array(
			'order_id' => $offset, 'product_id' => $line['product'], 'quantity' => $line['quantity'] ?? 1, 'ship_to_id' => $to,
			'price' => $line['price'] ?? db_value('SELECT price FROM products WHERE id = ' . (int) $line['product']),
		));
	}

	for ($pass = 0; $pass < ($case['passes'] ?? 2); $pass++) {
		$result = apply_offers_to_cart();
	}

	$offer_ids = array_map('intval', db_values('SELECT DISTINCT offer_id FROM order_items WHERE offer_id > 0 ORDER BY offer_id'));

	$out[$name] = array(
		// What each line of the case comes to, in the order it was given.
		'totals' => array_map(function ($id) { return (int) db_value('SELECT price * quantity FROM order_items WHERE id = ' . $id); }, $ids),
		'prices' => array_map(function ($id) { return (int) db_value('SELECT price FROM order_items WHERE id = ' . $id); }, $ids),
		'offers' => array_map(function ($id) use ($offset) { return $id - $offset; }, $offer_ids),
		// The offers the cart, the checkout and the storefront API name.
		'shown'  => array_map(function ($offer) use ($offset) { return (int) $offer['id'] - $offset; }, pg_sw_list_checkout_applied_offers($offset)),
		'used'   => array_map(function ($offer) use ($offset) { return (int) $offer['id'] - $offset; }, pg_order_used_offers($offset)),
		'pending' => array_map(function ($id) use ($offset) { return (int) $id - $offset; }, array_keys($result['pending_offers'])),
		'upsell' => array_map(function ($id) use ($offset) { return (int) $id - $offset; }, array_keys($result['upsell_offers'])),
	);
}

echo json_encode($out);
