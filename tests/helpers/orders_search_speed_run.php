<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Asks the search of Commerce > Orders for a list of words with its two forms
 * of the columns that stand in other tables, looked up order by order and
 * read table by table, in an in-memory SQLite copy of the tables, and prints
 * the order ids of each as JSON. A process of its own, because the SQL asks
 * the schema what it holds and the test runner has none.
 * Usage: php orders_search_speed_run.php <1 when order_items has product_title, else 0>
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');
define('AFFILIATE_PROGRAM', false);
define('ERP_ENABLED', false);
define('ECOMMERCE_SHIPPING', true);
define('DATE_FORMAT', 'month_day');
define('TITLES', ($argv[1] ?? '1') === '1');

require __DIR__ . '/sqlite.php';
require_once(__DIR__ . '/contact_since_none.php');

function pg_schema_has($table, $column = null) { return ($column !== 'product_title') || TITLES; }
function escape($text) { return str_replace("'", "''", (string) $text); }
function e($text) { return escape($text); }
function h($text) { return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8'); }
function lang($text) { return is_array($text) ? 'en' : $text; }
function pg_short_month_names() { return array_fill(1, 12, 'm'); }
function pg_date_pattern() { return 'd.m.Y'; }
// None of the words is an address.
function pg_email_search_spelling($term) { return ''; }

// Gives the numbers it was handed to the counts of orders, one by one, and ''
// to any other query; without a query, how many are left.
function db_value($sql, $numbers = null)
{
	static $left = array();

	if ($sql === null) {
		$left = ($numbers === null) ? $left : $numbers;

		return count($left);
	}

	return (strpos($sql, 'SELECT COUNT(') === 0) ? array_shift($left) : '';
}

foreach (array('cash_on_delivery', 'customer_values', 'ecommerce', 'list_paging', 'list_tab', 'name_search', 'order_currency', 'order_line_title', 'order_list', 'order_refund_state',
	'order_view', 'output', 'preorder', 'returns', 'shipping', 'site_time_sql', 'transfer_payment_known', 'order_list_figures', 'order_page_list') as $module) {
	require_once PG_FUNCTIONS_DIR . '/includes/fn/' . $module . '.php';
}

$db = pg_test_sqlite(array(
	'CONCAT' => function () { return implode('', func_get_args()); },
	// MySQL's: \ escapes, and capitals and the letters i of all kinds are one.
	'like' => function ($pattern, $text) {
		if (($pattern === null) || ($text === null)) {
			return null;
		}

		$fold = function ($value) {
			return str_replace(array('ı', "i\u{0307}"), 'i', mb_strtolower((string) $value, 'UTF-8'));
		};
		$regex = preg_replace_callback('/\\\\(.)|(.)/us', function ($match) {
			if (!isset($match[2])) {
				return preg_quote($match[1], '/');
			}

			return ($match[2] === '%') ? '.*' : (($match[2] === '_') ? '.' : preg_quote($match[2], '/'));
		}, $fold($pattern));

		return preg_match('/^' . $regex . '$/us', $fold($text));
	},
));

foreach (array(
	'CREATE TABLE orders (id INTEGER PRIMARY KEY, billing_first_name TEXT, billing_last_name TEXT, billing_company TEXT, contact_id INT, user_id INT)',
	'CREATE TABLE contacts (id INT, first_name TEXT, last_name TEXT, member_id TEXT)',
	'CREATE TABLE user (user_id INT, user_username TEXT)',
	'CREATE TABLE products (id INT, short_description TEXT)',
	'CREATE TABLE order_items (id INTEGER PRIMARY KEY, order_id INT, product_id INT, product_name TEXT, ' . (TITLES ? 'product_title TEXT, ' : '') . 'saved_for_later INT)',
	'CREATE TABLE shipping_tracking_numbers (id INTEGER PRIMARY KEY, order_id INT, number TEXT)',
) as $sql) {
	$db->exec($sql);
}

$fill = function ($table, array $rows) use ($db) {
	foreach ($rows as $row) {
		$db->prepare('INSERT INTO ' . $table . ' VALUES (' . implode(', ', array_fill(0, count($row), '?')) . ')')->execute($row);
	}
};
$fill('contacts', array(
	array(1, 'Işık', 'Yıldız', 'MI000001'), array(2, 'Hans', 'Weiß', 'MI000002'), array(3, 'Ayşe', null, null), array(4, '', '', 'MI_4%'),
));
$fill('user', array(array(1, 'ışıkyıldız'), array(2, 'buyer5001')));
$fill('products', array(array(1, 'Cotton tee'), array(2, 'Çay bardağı 50% off'), array(3, ''), array(4, null)));
$fill('orders', array(
	array(1, 'Ali', 'Veli', '', 1, 1),
	array(2, '', '', '', 1, 0),
	array(3, null, null, 'Yıldız Ltd', 2, 2),
	array(4, ' ', '', ' ', 2, 2),
	array(5, '', '', '', 3, 0),
	array(6, '', '', '', 0, 0),
	array(7, 'Hans', 'Weiss', '', 4, 0),
	array(8, '', '', '', 99, 99),
));
$lines = array(
	array(1, 1, 1, 'TEE-1', 'Name at the sale', 0),
	array(2, 1, 2, 'TEA-2', '', 0),
	// The first line is saved for later: the second one is named.
	array(3, 2, 1, 'TEE-1', 'Saved title', 1),
	array(4, 2, 2, 'TEA-2', '', 0),
	array(5, 3, 3, 'CODE_3', '', 0),
	array(6, 3, 1, 'TEE-1', '', 0),
	array(7, 4, 4, 'CODE-4', null, 0),
	array(8, 5, 77, 'Gone product', null, 0),
	array(9, 6, 1, 'TEE-1', null, 0),
	array(10, 7, 1, 'TEE-1', '0', 0),
	array(11, 99, 1, 'TEE-1', 'No order', 0),
);
$fill('order_items', TITLES ? $lines : array_map(function ($line) { unset($line[4]); return array_values($line); }, $lines));
$fill('shipping_tracking_numbers', array(array(1, 1, 'TRK0001'), array(2, 1, 'TRK0011'), array(3, 3, 'TRK_3'), array(4, 8, ''), array(5, 99, 'TRK0099')));

$find = function ($word, array $columns, $not) use ($db) {
	$where = pg_list_search_where(array($word), $columns, array(), '');
	// SQLite has one charset, and like() above does the collation's part.
	$where['sql'] = preg_replace(array('/\bCONVERT\(/', '/ USING \w+\)/', '/ COLLATE \w+/'), array('(', ')', ''), $where['sql']);
	$sql = $not ? 'NOT COALESCE(' . $where['sql'] . ', 0)' : $where['sql'];
	$found = $db->prepare('SELECT orders.id FROM orders LEFT JOIN user ON orders.user_id = user.user_id LEFT JOIN contacts ON orders.contact_id = contacts.id WHERE ' . $sql . ' ORDER BY orders.id');
	$found->execute($where['params']);

	return array_map('intval', $found->fetchAll(PDO::FETCH_COLUMN));
};
$answer = array();

foreach (array('ali', 'Ali Veli', 'li ve', 'ışık', 'ISIK', 'İŞIK', 'yıldız', 'YILDIZ', 'yildiz', 'Weiß', 'weiss', 'ss', 'Ayşe', 'MI0000', 'MI000002', 'MI_4%', '%', '_', '50%', '\\', 'buyer5001', 'buyer',
	'cotton', 'tee', 'TEE-1', 'çay bar', 'Name at the sale', 'Saved title', 'CODE', 'CODE_3', 'Gone', 'No order', '0', 'TRK', 'TRK0011', 'TRK0001,', '01,TRK', ',', 'TRK_3', 'TRK0099', 'zzz', 'a', ' ') as $word) {
	foreach (array(false, true) as $not) {
		$answer[($not ? '!' : '') . $word] = array(
			'looked_up' => $find($word, pg_order_page_list_search_looked_up(), $not),
			'tables' => $find($word, pg_order_page_list_search_tables(), $not),
		);
	}
}

// Which form a period asks: more than half of the shop's orders, or fewer.
$form = function ($in_period) {
	db_value(null, array($in_period, 100));
	$search = pg_order_page_list_search(array('where_period' => 'WHERE 1 = 1', 'start' => 1700000000, 'stop' => 1701000000, 'paid_known' => true, 'status_ready' => true, 'today' => '2026-12-24'));
	$before = db_value(null);
	$sql = pg_list_search_where(array('x'), $search['columns'], array(), '')['sql'];

	return array('read_before_a_word' => 2 - $before, 'tables' => strpos($sql, 'AS search_contact') !== false, 'looked_up' => preg_match('/(?<!_)user\\.user_username/', $sql) === 1);
};

echo json_encode(array('words' => $answer, 'long' => $form(51), 'short' => $form(50)));
