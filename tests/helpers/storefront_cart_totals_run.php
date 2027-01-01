<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The amounts of carts held in an in-memory SQLite database, worked out by
 * pg_cart_totals() with the product's own tax, discount and shipping code. A
 * process of its own, because a shop is made of constants. The cases are the
 * first argument, as JSON; the answers are printed as JSON.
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
define('PG_INIT_LOADED', true);
define('DB_CONNECTED', true);
define('ECOMMERCE', true);
define('ECOMMERCE_TAX', true);
define('ECOMMERCE_SHIPPING', true);
define('ECOMMERCE_CREDIT_DEBIT_CARD', false);
define('ECOMMERCE_PAYMENT_GATEWAY', '');
define('BASE_CURRENCY_CODE', 'USD');

require_once __DIR__ . '/sqlite.php';
$pdo = pg_test_sqlite();
$tables = array(
	'config_text' => 'name TEXT PRIMARY KEY, value TEXT',
	'countries' => 'id INTEGER, code TEXT, default_selected INTEGER',
	'currencies' => 'id INTEGER, code TEXT, exchange_rate TEXT',
	'markets' => 'id INTEGER, rounding TEXT',
	'tax_zones' => 'id INTEGER, tax_rate TEXT',
	'orders' => "id INTEGER, status TEXT DEFAULT 'incomplete', prices_include_tax INTEGER, charged_currency TEXT, charged_rate TEXT, market_id INTEGER, billing_country TEXT DEFAULT '', billing_state TEXT DEFAULT '',"
		. " billing_address_1 TEXT DEFAULT '', billing_city TEXT DEFAULT '', billing_zip_code TEXT DEFAULT '', tax_exempt INTEGER DEFAULT 0, discount INTEGER DEFAULT 0",
	'products' => 'id INTEGER, taxable INTEGER, tax_rate TEXT, recurring INTEGER DEFAULT 0, start INTEGER DEFAULT 0, selection_type TEXT, gift_card INTEGER DEFAULT 0, shippable INTEGER DEFAULT 1',
	'order_items' => 'id INTEGER PRIMARY KEY, order_id INTEGER, product_id INTEGER, ship_to_id INTEGER, quantity INTEGER, price INTEGER, tax_total INTEGER DEFAULT 0, tax_rate TEXT, recurring_start_date TEXT, saved_for_later INTEGER DEFAULT 0',
	'ship_tos' => "id INTEGER, order_id INTEGER, country TEXT DEFAULT '', state TEXT DEFAULT '', shipping_cost INTEGER DEFAULT 0, original_shipping_cost INTEGER DEFAULT 0",
	'applied_gift_cards' => 'order_id INTEGER, old_balance INTEGER',
);

foreach ($tables as $name => $columns) {
	$pdo->exec('CREATE TABLE ' . $name . ' (' . $columns . ')');
}

$pdo->exec("INSERT INTO countries VALUES (1, 'US', 1), (2, 'DE', 0)");
$pdo->exec("INSERT INTO currencies VALUES (1, 'USD', '1.00000000'), (2, 'EUR', '0.91370000')");
$pdo->exec("INSERT INTO markets VALUES (1, 'none')");
$pdo->exec("INSERT INTO tax_zones VALUES (1, '8.250')");

function pg_schema_has($table, $column = '')
{
	global $tables;

	return isset($tables[$table]) && (($column === '') || (preg_match('/(^|, ?)' . $column . ' /', $tables[$table]) === 1));
}
function waf_table_has_column($table, $column) { return pg_schema_has($table, $column); }
function e($value) { return str_replace("'", "''", (string) $value); }
function h($value) { return (string) $value; }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function pg_config_text($name) { return ''; }
// Every value a text, as MySQL answers it on every PHP version.
function db_items($sql)
{
	global $pdo;

	return array_map(function ($row) {
		return array_map(function ($value) { return ($value === null) ? null : (string) $value; }, $row);
	}, $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC));
}
function db_q_rows($sql, $values = array())
{
	foreach ($values as $value) {
		$sql = preg_replace('/\?/', "'" . e($value) . "'", $sql, 1);
	}

	return db_items($sql);
}
function db_item($sql) { return db_items($sql)[0] ?? null; }
function db_values($sql) { return array_map('current', db_items($sql)); }
function db_value($sql) { $row = db_item($sql); return $row ? reset($row) : ''; }

// The shop's one tax zone: Texas, which its own address is in.
function get_tax_rate_for_address($country, $state) { return (($country === 'US') && in_array($state, array('TX', ''), true)) ? '8.250' : false; }

foreach (array('widget_load', 'tax_inside', 'cart_tax_inside', 'ecommerce', 'order_completion', 'tax_eu_rates', 'tax_shop_rate', 'order_currency', 'currency_rates', 'markets', 'market_prices',
	'markets_site', 'market_cart', 'charges_untaxed', 'vat_checkout', 'tax_exemption', 'widgets_express_order', 'shipping', 'tax_parts', 'widgets_cart') as $module) {
	require_once PG_FUNCTIONS_DIR . '/includes/fn/' . $module . '.php';
}

$out = array();

foreach (json_decode((string) $argv[1], true) as $id => $case) {
	$id++;
	$_SESSION = array('ecommerce' => array('order_id' => $id, 'order_discount' => $case['discount']));
	$euro = ($case['currency'] === 'EUR');
	$pdo->exec("INSERT INTO orders (id, prices_include_tax, charged_currency, charged_rate, market_id) VALUES ($id, " . (int) $case['include'] . ", '" . ($euro ? 'EUR' : '') . "', '" . ($euro ? '1.09445113' : '0') . "', " . ($euro ? 1 : 0) . ')');

	foreach ($case['lines'] as $line) {
		$product_id = (int) db_value('SELECT COUNT(*) FROM products') + 1;
		// A fourth value: a subscription, first charged so many days from today.
		// A fifth: the product's own rate, or 'untaxed'.
		$own_rate = $line[4] ?? null;
		$pdo->exec("INSERT INTO products (id, taxable, selection_type, recurring, start, tax_rate) VALUES ($product_id, " . (($own_rate === 'untaxed') ? 0 : 1) . ", 'quantity', "
			. (isset($line[3]) ? 1 : 0) . ', ' . (int) ($line[3] ?? 0) . ', ' . ((($own_rate === null) || ($own_rate === 'untaxed')) ? 'NULL' : "'" . e($own_rate) . "'") . ')');
		$pdo->exec("INSERT INTO order_items (order_id, product_id, ship_to_id, quantity, price, recurring_start_date) VALUES ($id, $product_id, " . (($line[0] > 0) ? $id * 10 + $line[0] : 0) . ', ' . $line[1] . ', ' . $line[2] . ", '0000-00-00')");
	}

	foreach ($case['recipients'] as $number => $recipient) {
		$pdo->exec('INSERT INTO ship_tos (id, order_id, country, state, shipping_cost) VALUES (' . ($id * 10 + $number) . ", $id, '" . $recipient[0] . "', '" . $recipient[1] . "', " . $recipient[2] . ')');
	}

	if (!empty($case['gift_card'])) {
		$pdo->exec("INSERT INTO applied_gift_cards VALUES ($id, " . (int) $case['gift_card'] . ')');
	}

	$totals = pg_cart_totals($id);
	$answer = array_intersect_key($totals, array('subtotal' => 1, 'discount' => 1, 'tax' => 1, 'shipping' => 1, 'total' => 1, 'tax_included' => 1));

	if (!empty($case['split'])) {
		$answer['today'] = pg_cart_charged_today($id, $totals);
		// Each subscription charges its line and the line's tax again.
		$renewals = array();

		foreach ($totals['tax_lines'] as $line) {
			if (!empty($line['recurring'])) {
				$renewals[] = array('item' => (int) $line['item_id'], 'amount' => $line['price'] * $line['quantity']
					+ pg_order_tax_added($totals['tax_included'], $totals['line_taxes'][(int) $line['item_id']]['tax']));
			}
		}

		$answer['later'] = pg_cart_charged_later($totals, $renewals);

		// The checkout's tax pass on the same address, then its totals.
		$taxes = array();

		foreach ($totals['tax_lines'] as $line) {
			$rate = empty($line['taxable']) ? 0.0 : (float) ($line['today_rate'] ?? get_effective_tax_rate($line['tax_rate'], pg_shop_own_rate()));
			$taxes[(int) $line['item_id']] = array('amount' => $line['price'] * $line['quantity'], 'rate' => $rate,
				'alone' => !pg_order_line_charged_today(!empty($line['recurring']), $line['recurring_start_date'], $line['start_days'], date('Y-m-d'), false));
		}

		foreach (pg_order_line_taxes($taxes, pg_order_money_step($id), pg_order_include_tax($id)) as $item_id => $tax) {
			$pdo->exec("UPDATE order_items SET tax_total = " . (int) $tax . ", tax_rate = '" . number_format($taxes[$item_id]['rate'], 3, '.', '') . "' WHERE id = " . (int) $item_id);
		}

		$checkout = pg_express_order_items_totals($id, pg_express_order_total_items($id));
		$answer['checkout'] = array('total' => $checkout['total'], 'gift_card' => $checkout['gift_card_discount']);
		$answer['today_after'] = pg_cart_charged_today($id, pg_cart_totals($id));
	}

	$out[] = $answer;
}

echo '@@' . json_encode($out);
