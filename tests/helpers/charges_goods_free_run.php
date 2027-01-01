<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Orders through the shipped checkout, invoice and Tax Report readers over an
 * in-memory database, printed as JSON: what the checkout charges for the
 * shipping of each, and the tax its invoice, the order's own taxes by name
 * and the report take out of it. The first argument is a JSON file: include
 * (the prices hold their tax), texts (the kept settings texts), and orders,
 * each with lines, shipping, surcharge, discount, type and date (0: placed
 * now, as the checkout leaves it). A process of its own, because a shop is
 * made of constants and of the real database functions the runner has loaded.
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

$case = json_decode((string) file_get_contents((string) $argv[1]), true);
$texts = $case['texts'] ?? array();

define('PG_FUNCTIONS_DIR', $argv[2] ?? dirname(__DIR__, 2) . '/pinegrap');
define('PG_INIT_LOADED', true);
define('PG_ERP_ENTRY', true);
define('DB_CONNECTED', true);
define('ECOMMERCE', true);
define('ECOMMERCE_TAX', true);
define('ERP_ENABLED', true);
define('BASE_CURRENCY_CODE', 'EUR');

$tables = array(
	'orders' => "id INTEGER, status DEFAULT 'incomplete', order_date INTEGER DEFAULT 0, billing_country DEFAULT 'DE', tax_exempt INTEGER DEFAULT 0, discount INTEGER DEFAULT 0, tax INTEGER DEFAULT 0,
		shipping INTEGER DEFAULT 0, surcharge INTEGER DEFAULT 0, installment_charges INTEGER DEFAULT 0, total INTEGER DEFAULT 0, prices_include_tax INTEGER DEFAULT 0, refund_status DEFAULT '',
		refunded_at INTEGER DEFAULT 0, type DEFAULT 'online'",
	'order_items' => "id INTEGER, order_id INTEGER, ship_to_id INTEGER DEFAULT 0, product_id INTEGER DEFAULT 1, product_name DEFAULT 'Goods', price INTEGER, quantity INTEGER DEFAULT 1, tax INTEGER DEFAULT 0,
		tax_total INTEGER DEFAULT 0, tax_rate, recurring_payment_period DEFAULT '', recurring_start_date DEFAULT '0000-00-00', saved_for_later INTEGER DEFAULT 0",
	'order_tax_parts' => 'id INTEGER PRIMARY KEY, order_id INTEGER, order_item_id INTEGER, name, rate, amount INTEGER, position INTEGER DEFAULT 0',
	'ship_tos' => 'id INTEGER, order_id INTEGER, country, shipping_cost INTEGER DEFAULT 0, original_shipping_cost INTEGER DEFAULT 0',
	'products' => "id INTEGER, start INTEGER DEFAULT 0, selection_type DEFAULT '', taxable INTEGER DEFAULT 1, tax_rate",
	'config' => 'erp_shipping_tax',
	'countries' => 'id INTEGER, code, default_selected INTEGER',
);

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

foreach ($tables as $name => $columns) {
	$pdo->exec('CREATE TABLE ' . $name . ' (' . $columns . ')');
}

$pdo->exec("CREATE INDEX of_order ON order_items (order_id); CREATE INDEX of_id ON order_items (id); CREATE INDEX orders_id ON orders (id); CREATE INDEX ship_tos_id ON ship_tos (id)");
$pdo->exec("INSERT INTO config VALUES ('included'); INSERT INTO countries VALUES (1, 'DE', 1); INSERT INTO products (id, selection_type) VALUES (1, ''), (2, 'donation')");

function put($table, array $row)
{
	global $pdo;

	$pdo->prepare('INSERT INTO ' . $table . ' (' . implode(', ', array_keys($row)) . ') VALUES (' . implode(', ', array_fill(0, count($row), '?')) . ')')->execute(array_values($row));
}
function db_items($sql)
{
	global $pdo;

	return array_map(function ($row) {
		return array_map(function ($value) { return ($value === null) ? null : (string) $value; }, $row);
	}, $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC));
}
function db_values($sql) { return array_map('current', db_items($sql)); }
function db_item($sql) { return db_items($sql)[0] ?? null; }
function db_value($sql) { $row = db_item($sql); return $row ? reset($row) : ''; }
function e($value) { return str_replace("'", "''", (string) $value); }
function escape($value) { return e($value); }
function h($value) { return (string) $value; }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function pg_config_text($name) { global $texts; return (string) ($texts[$name] ?? ''); }
function pg_config_text_claim($name, $expected, $value) { global $texts; $texts[$name] = $value; return true; }
function pg_market_cart_step($order_id) { return 1; }
function pg_schema_has($table, $column = null)
{
	global $tables;

	return isset($tables[$table]) && (($column === null) || (preg_match('/(^|,)\s*' . $column . '\b/', $tables[$table]) === 1));
}

foreach (array('tax_inside', 'cart_tax_inside', 'tax_parts', 'tax_eu_rates', 'tax_shop_rate', 'order_currency', 'order_discount_donation', 'store_credit_points', 'tax_exemption', 'charges_untaxed', 'order_list', 'ecommerce', 'tax_oss_report', 'tax_report') as $module) {
	require_once PG_FUNCTIONS_DIR . '/includes/fn/' . $module . '.php';
}

foreach (array('money', 'products', 'order_bridge', 'document_taxes', 'order_refund', 'returns') as $module) {
	require_once PG_FUNCTIONS_DIR . '/includes/erp/' . $module . '.php';
}

$include = (int) ($case['include'] ?? 0);
$out = array();
$item_id = 0;

foreach ($case['orders'] as $index => $wanted) {
	$id = $index + 1;
	$wanted += array('shipping' => 595, 'surcharge' => 0, 'discount' => 0, 'type' => 'online', 'date' => 0, 'installment' => 0);
	$lines = array();

	foreach ($wanted['lines'] as $line) {
		$line += array('quantity' => 1, 'sent' => 1, 'donation' => 0, 'names' => array());
		$lines[++$item_id] = array('amount' => $line['price'] * $line['quantity'], 'rate' => $line['rate'], 'donation' => (bool) $line['donation']) + $line;
	}

	$taxes = pg_tax_lines_by_rule($include, $lines);
	$subtotal = array_sum(array_column($lines, 'amount'));
	$discount = min($wanted['discount'], array_sum(pg_order_discount_amounts($lines)));
	put('orders', array('id' => $id, 'type' => $wanted['type'], 'prices_include_tax' => $include));
	put('ship_tos', array('id' => $id, 'order_id' => $id, 'country' => 'DE', 'shipping_cost' => $wanted['shipping']));

	foreach ($lines as $line_id => $line) {
		put('order_items', array('id' => $line_id, 'order_id' => $id, 'ship_to_id' => $line['sent'] ? $id : 0, 'product_id' => $line['donation'] ? 2 : 1,
			'price' => $line['price'], 'quantity' => $line['quantity'], 'tax_total' => $taxes[$line_id], 'tax_rate' => number_format((float) $line['rate'], 3, '.', '')));

		foreach (pg_tax_parts_split($taxes[$line_id], $line['names'], $line['rate']) as $part) {
			put('order_tax_parts', array('order_id' => $id, 'order_item_id' => $line_id) + $part);
		}
	}

	// The checkout, unless the order was placed on an earlier day.
	$charges = array('shipping' => $wanted['shipping'], 'surcharge' => $wanted['surcharge'], 'installment' => $wanted['installment']);

	if (!$wanted['date']) {
		$charges = pg_order_items_charges_reachable(array_keys($lines), $discount, $charges);
	}

	$tax = $discount ? pg_order_charged_tax($lines, $discount, 1, $include) : array_sum($taxes);
	$total = $subtotal - $discount + pg_order_tax_added($include, $tax) + array_sum($charges);
	$pdo->exec("UPDATE orders SET status = 'complete', order_date = " . ($wanted['date'] ?: time()) . ", discount = " . $discount . ", tax = " . $tax . ", shipping = " . $charges['shipping']
		. ", surcharge = " . $charges['surcharge'] . ", installment_charges = " . $charges['installment'] . ", total = " . $total . " WHERE id = " . $id);

	$order = db_item("SELECT * FROM orders WHERE id = " . $id);
	$items = db_items("SELECT order_items.*, '' AS short_description, NULL AS product_tax_rate, products.selection_type AS product_selection_type FROM order_items
		LEFT JOIN products ON products.id = order_items.product_id WHERE order_id = " . $id . " ORDER BY order_items.id");
	$built = erp_order_lines($order, $items);
	$lowered = erp_order_lines($order, $items, null, true);
	$answer = array('charged' => $charges, 'total' => $total, 'invoice' => $built['totals']['grand_total'], 'left' => $lowered['totals']['charges_left'], 'lines' => array(), 'taxes' => array());

	foreach ($built['lines'] as $line) {
		if (empty($line['order_item_id'])) {
			$answer['lines'][] = array($line['tax_rate'], $line['line_total'], $line['tax_total']);

			if ($line['tax_total']) {
				$rate = number_format($line['tax_rate'], 3, '.', '');
				$answer['taxes'][$rate] = ($answer['taxes'][$rate] ?? 0) + $line['tax_total'];
			}
		}
	}

	// Everything given back: the credit note's total and the tax of its charge lines.
	$back = erp_order_refund_order_lines($built['lines'], $items);
	$returned = erp_return_build($back, array_column($back, 'quantity', 'id'));
	$answer['back'] = array($returned['totals']['grand_total'] ?? null, array_sum(array_column(array_slice($returned['lines'] ?? array(), count($items)), 'tax_total')));

	// The order's own taxes by name, and the same on the invoice.
	$sale = pg_order_tax_parts_sale($id);
	$order_parts = pg_order_tax_parts($id);

	if ($sale !== null) {
		$of_order = pg_order_shipping_apart($id, $sale['lines']);
		$names = pg_order_charge_tax_parts(pg_order_charge_taxes($of_order, $charges), $of_order);
		$answer['names'] = array_column($names, 'amount', 'name');
		$answer['invoice_names'] = array();

		foreach (array_diff_key(erp_order_invoice_taxes($order_parts, $built['lines']), $items) as $parts) {
			foreach ($parts as $part) {
				$answer['invoice_names'][$part['name']] = ($answer['invoice_names'][$part['name']] ?? 0) + $part['amount'];
			}
		}
	}

	$out[$id] = $answer;
}

// The Tax Report reads the orders together.
foreach (pg_tax_report_orders(array_keys($out)) as $id => $order) {
	$out[$id]['report'] = array();

	foreach (pg_tax_report_sale($order['row'], $order['lines'], null, BASE_CURRENCY_CODE)['entries'] as $entry) {
		if ($entry['charge'] && $entry['tax']) {
			$out[$id]['report'][$entry['rate']] = ($out[$id]['report'][$entry['rate']] ?? 0) + $entry['tax'];
		}
	}
}

echo json_encode(array('orders' => array_values($out), 'texts' => $texts));
