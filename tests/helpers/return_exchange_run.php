<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs includes/fn/return_exchange.php over an SQLite database held in
 * memory: what a line can be exchanged for, and which wish is refused.
 * Prints what each story answers as JSON after @@RESULT@@.
 *
 * Not a test file: tests/return_exchange_test.php runs it as a process of
 * its own. The module is read into a namespace where the stand-ins below
 * take the place of the database helpers, the web stock and the market.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

namespace PgReturnExchange;

if (PHP_SAPI !== 'cli') {
	exit;
}

error_reporting(E_ALL);
ini_set('display_errors', '1');

define('PG_FUNCTIONS_DIR', dirname(__DIR__, 2) . '/pinegrap');

class db
{
	public static $con = null;
	public static $queries = array();
	public static $ready = true;
	public static $offers = array();
	public static $refused = array();
	public static $market = '';
	public static $seen = array('at the screen');
	public static $as = array();
}

function h($value) { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); }

function lang($text)
{
	if (!is_array($text)) {
		return $text;
	}

	foreach (array_values($text['vars']) as $at => $value) {
		$text['string'] = str_replace('{var:' . ($at + 1) . '}', (string) $value, $text['string']);
	}

	return $text['string'];
}

// PHP 7.1 gives every column as text.
function db_items($sql)
{
	db::$queries[] = $sql;

	return array_map(function ($row) {
		return array_map(function ($value) { return ($value === null) ? null : (string) $value; }, $row);
	}, db::$con->query($sql)->fetchAll(\PDO::FETCH_ASSOC));
}

function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : null; }
// Member 3 has the account 1, 4 the account 2 and 5 the account 3.
function pg_contact_account_of_order(array $order) { return array('id' => (int) (array(3 => 1, 4 => 2, 5 => 3)[(int) $order['contact_id']] ?? 0)); }
function db_value($sql) { $rows = db_items($sql); return $rows ? reset($rows[0]) : ''; }
function pg_schema_has($table, $column = '') { return ($column !== 'exchange_product_id') || db::$ready; }
function pg_catalog_bin_ready() { return true; }
function pg_stock_web_sql($table, $asker) { return $table . '.inventory_quantity'; }
function pg_product_preorder_ready() { return false; }
function pg_preorder_select_sql($table, $ready) { return ', 0 AS preorder, NULL AS preorder_date'; }
function pg_preorder_today() { return '2026-12-25'; }
function pg_preorder_full($row, $today) { return (int) $row['id'] === 8; }
function pg_preorder_wanted_refusal($id, $wanted) { return isset(db::$refused[$id]) && ($wanted > db::$refused[$id]) ? 'full' : ''; }
function pg_product_several_rows($ids) { return array(); }
function pg_product_option_texts($rows) { return array(); }
function pg_tr_data_text($text) { return $text; }
function pg_market_cart($order_id) { return null; }
function pg_market_cart_codes($order_id) { return db::$market; }
// The offers of a view: what was set last, else everybody's.
function pg_market_visitor_offers($for_member, $set = null)
{
	if ($set !== null) {
		db::$seen = $set;
	}

	return $for_member ? db::$seen : db::$offers;
}
function pg_buyer($set = null)
{
	static $named = null;

	$named = ($set === null) ? $named : (is_array($set) ? $set : null);

	return array('named' => $named !== null, 'id' => (int) ($named['id'] ?? 77), 'contact_id' => 0, 'member' => false);
}
// A buyer of the group pays 400 less for the L; the cart of whoever is at
// the screen must not count.
function get_discounted_product_prices($for_member)
{
	db::$as[] = array(pg_buyer()['id'], isset($_SESSION['ecommerce']['order_id']));
	pg_market_visitor_offers(true, array(3 => array('amount' => 400)));
}
function pg_market_product_price_for($state, $base, $fixed, $offers, $member = null)
{
	$price = (int) $base - (int) ($offers['amount'] ?? 0);

	return array('price' => ($member !== null) ? min($price, $member['price']) : $price);
}
function erp_price_lists_ready() { return true; }
function erp_account_price_terms($account_id, $product_id)
{
	return ($product_id === 7) ? null : array('price' => 1600, 'rate' => 0, 'account' => $account_id);
}
function erp_storefront_price($list, $terms) { return (($terms !== null) && ($terms['price'] < $list)) ? array('price' => $terms['price'], 'source' => 'account') : array('price' => $list, 'source' => 'list'); }
function pg_order_money($order, $amount) { return '$' . number_format($amount / 100, 2); }

$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/return_exchange.php'));
eval('namespace PgReturnExchange; ' . preg_replace('/^<\?php/', '', $source));

// What a stored return shows is read by the return model.
eval('function pg_schema_has($table, $column = "") { return PgReturnExchange\\pg_schema_has($table, $column); }');

foreach (array('order_line_apart', 'returns', 'return_pieces') as $module) {
	eval('namespace PgReturnExchange; ' . preg_replace('/^<\?php/', '', str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/' . $module . '.php'))));
}

db::$con = new \PDO('sqlite::memory:');
db::$con->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
db::$con->exec('CREATE TABLE orders (id INT, charged_currency TEXT, contact_id INT, user_id INT, erp_account_id INT, type TEXT, order_date INT DEFAULT 0)');
db::$con->exec("INSERT INTO orders (id, charged_currency, contact_id, user_id, erp_account_id, type) VALUES (5, '', 0, 0, 0, ''), (6, '', 0, 0, 0, ''), (70, '', 3, 9, 0, ''), (71, '', 3, 0, 0, ''), (72, '', 4, 9, 0, ''), (73, '', 0, 0, 1, ''), (74, '', 5, 9, 0, ''), (75, '', 6, 11, 0, ''), (76, '', 7, 12, 0, '')");
// User 11's contact is in the group an offer of today names, user 12's in one
// whose offer is over.
db::$con->exec('CREATE TABLE user (user_id INT, user_contact INT)');
db::$con->exec('INSERT INTO user VALUES (9, 3), (11, 6), (12, 7)');
db::$con->exec('CREATE TABLE contacts_contact_groups_xref (contact_id INT, contact_group_id INT)');
db::$con->exec('INSERT INTO contacts_contact_groups_xref VALUES (3, 1), (6, 4), (7, 5)');
db::$con->exec('CREATE TABLE offers (id INT, status TEXT, start_date TEXT, end_date TEXT)');
db::$con->exec("INSERT INTO offers VALUES (1, 'enabled', '2020-01-01', '2999-12-31'), (2, 'enabled', '2020-01-01', '2020-12-31')");
db::$con->exec('CREATE TABLE offer_conditions (offer_id INT, type TEXT, int_value INT)');
db::$con->exec("INSERT INTO offer_conditions VALUES (1, 'contact group', 4), (2, 'contact group', 5)");
// A sale at the counter, and a marketplace's order that lost its row in the map.
db::$con->exec("INSERT INTO orders (id, charged_currency, contact_id, user_id, erp_account_id, type) VALUES (8, '', 0, 0, 0, 'local'), (9, '', 0, 0, 0, 'marketplace')");
// The first account is a member's, the second is closed, the third buys only for us.
db::$con->exec('CREATE TABLE erp_accounts (id INT, contact_id INT, kind TEXT, status TEXT)');
db::$con->exec("INSERT INTO erp_accounts VALUES (1, 3, 'customer', 'active'), (2, 4, 'customer', 'passive'), (3, 5, 'supplier', 'active')");
db::$con->exec('CREATE TABLE marketplace_order_map (id INT, order_id INT)');
db::$con->exec('INSERT INTO marketplace_order_map VALUES (1, 6)');
db::$con->exec('CREATE TABLE product_groups (id INT, display_type TEXT)');
db::$con->exec("INSERT INTO product_groups VALUES (1, 'browse'), (2, 'select'), (3, 'select'), (4, 'select')");
db::$con->exec('CREATE TABLE products_groups_xref (product INT, product_group INT, sort_order INT)');
db::$con->exec('CREATE TABLE products (id INT, name TEXT, short_description TEXT, price INT, enabled INT, selection_type TEXT, gift_card INT, inventory INT, backorder INT, recycled INT, inventory_quantity INT, recurring INT DEFAULT 0)');

// The shirt's set: S (1), M (2), L (3, dearer), XL (4, sold out), XXL (5, off
// sale), 3XL (6, in the bin), 4XL (7, sold out but on back order), 5XL (8,
// its pre-orders are full), M again under another code (9, one left).
// A mug (20) in no set, a set of its own alone (21), another set (30, 31).
foreach (array(
	array(1, 'S', 'Small', 2000, 1, 5, 0, 0), array(2, 'M', 'Medium', 2000, 1, 3, 0, 0), array(3, 'L', 'Large', 2500, 1, 5, 0, 0),
	array(4, 'XL', 'Extra large', 2000, 1, 0, 0, 0), array(5, 'XXL', 'Double', 2000, 0, 5, 0, 0), array(6, '3XL', 'Triple', 2000, 1, 5, 0, 1),
	array(7, '4XL', 'Four', 1500, 1, 0, 1, 0), array(8, '5XL', 'Five', 2000, 1, 5, 0, 0), array(9, 'M-B', 'Medium', 2000, 1, 1, 0, 0),
	array(20, 'MUG', 'Mug', 900, 1, 5, 0, 0), array(21, 'ONE', 'Alone', 900, 1, 5, 0, 0), array(30, 'CAP-R', 'Red cap', 700, 1, 5, 0, 0), array(31, 'CAP-B', 'Blue cap', 700, 1, 5, 0, 0),
) as $at => list($id, $name, $title, $price, $enabled, $stock, $backorder, $recycled)) {
	db::$con->exec("INSERT INTO products (id, name, short_description, price, enabled, selection_type, gift_card, inventory, backorder, recycled, inventory_quantity) VALUES (" . $id . ", '" . $name . "', '" . $title . "', " . $price . ", " . $enabled . ", 'quantity', 0, 1, " . $backorder . ", " . $recycled . ", " . $stock . ")");
	db::$con->exec('INSERT INTO products_groups_xref VALUES (' . $id . ', ' . (($id < 10) ? 2 : (($id === 20) ? 1 : (($id === 21) ? 3 : 4))) . ', ' . $at . ')');
}

// A refill sold once (50) and in rose (51), and as a subscription in two
// shades (52, 53), all in one set.
db::$con->exec("INSERT INTO product_groups VALUES (5, 'select')");

foreach (array(50 => array(3000, 0), 51 => array(3200, 0), 52 => array(2500, 1), 53 => array(2500, 1)) as $id => list($price, $recurring)) {
	db::$con->exec("INSERT INTO products VALUES (" . $id . ", 'R" . $id . "', 'Refill " . $id . "', " . $price . ", 1, 'quantity', 0, 1, 0, 0, 5, " . $recurring . ")");
	db::$con->exec('INSERT INTO products_groups_xref VALUES (' . $id . ', 5, ' . $id . ')');
}

function line($id, $product, array $change = array())
{
	return $change + array('id' => $id, 'name' => 'Line ' . $id, 'product_id' => $product, 'quantity' => 4, 'returnable' => 4, 'gift_card' => 0);
}

function wish(array $quantities, array $sent, array $products = array(11 => 1, 12 => 1, 13 => 20, 14 => 21), $order_id = 5, array $change = array())
{
	$lines = array();

	foreach ($products as $id => $product) {
		$lines[$id] = line($id, $product, $change);
	}

	db::$queries = array();
	$answer = pg_return_exchange_check(array('ok' => true, 'error' => '', 'lines' => $quantities, 'pieces' => array()), $lines, $sent, $order_id);

	return array('ok' => $answer['ok'], 'error' => $answer['error'], 'exchange' => $answer['exchange'], 'lines' => $answer['lines'], 'queries' => count(db::$queries),
		'writes' => count(preg_grep('/^\s*(?!SELECT)/', db::$queries)));
}

$out = array();
$lines = array(line(11, 1), line(13, 20), line(14, 21), line(15, 30), line(16, 1, array('returnable' => 0)), line(17, 1, array('gift_card' => 1)));
$got = pg_return_exchange_lines($lines, 5);
$out['offers'] = array($got[0]['exchanges'], $got[3]['exchanges']);
$out['queries'] = count(db::$queries);
$out['untouched'] = array($got[1] === $lines[1], $got[2] === $lines[2], $got[4] === $lines[4], $got[5] === $lines[5]);

// As many queries for thirty lines.
db::$queries = array();
$many = array();

for ($at = 1; $at <= 30; $at++) {
	$many[] = line(100 + $at, ($at % 2) ? 1 : 30);
}

pg_return_exchange_lines($many, 5);
$out['queries_many'] = count(db::$queries);
db::$queries = array();
$plain = array(line(13, 20));
$out['plain'] = array(pg_return_exchange_lines($plain, 5) === $plain, count(db::$queries));
$out['marketplace'] = pg_return_exchange_lines($lines, 6) === $lines;
$out['counter_sale'] = pg_return_exchange_lines($lines, 8) === $lines;
$out['open'] = array();

foreach (array('web' => 5, 'marketplace' => 6, 'marketplace, no map' => 9, 'counter sale' => 8, 'no order' => 0) as $name => $order_id) {
	$out['open'][$name] = pg_return_exchange_open($order_id);
}

db::$offers = array(3 => array('amount' => 300));
$out['with_offer'] = array_column(pg_return_exchange_lines(array(line(11, 1)), 5)[0]['exchanges'], 'difference', 'product_id')[3];
db::$market = 'eu';
$out['not_priceable'] = array_unique(array_column(pg_return_exchange_lines(array(line(11, 1)), 5)[0]['exchanges'], 'difference_text'));
db::$market = '';
db::$offers = array();

$_SESSION['ecommerce'] = array('order_id' => 900);
$difference = function ($order_id) { return array_column(pg_return_exchange_lines(array(line(11, 1)), $order_id)[0]['exchanges'], 'difference', 'product_id')[3]; };
$out['group'] = array('in the group' => $difference(75), 'its offer is over' => $difference(76), 'in none' => $difference(70), 'guest' => $difference(5),
	'asked as' => db::$as, 'left' => array(pg_buyer()['named'], $_SESSION['ecommerce'], db::$seen));

$out['refills'] = array();

foreach (array(50, 52) as $id) {
	$out['refills'][$id] = array_column(pg_return_exchange_lines(array(line(11, $id)), 5)[0]['exchanges'], 'product_id');
}

$out['refill_wish'] = array(wish(array(11 => 1), array(11 => 52), array(11 => 50)), wish(array(11 => 1), array(11 => 53), array(11 => 52)));

// What the order's customer has agreed prices the variants, while the shop
// charges agreed prices: nobody's before the setting is on.
$agreed = function ($order_id) {
	return array_column(pg_return_exchange_lines(array(line(11, 1)), $order_id)[0]['exchanges'], 'difference', 'product_id');
};
$out['agreed'] = array('off' => $agreed(70));
define('ERP_ENABLED', true);
define('ERP_STOREFRONT_ACCOUNT_PRICES', true);
$out['agreed'] += array('member' => $agreed(70), 'guest' => $agreed(71), 'closed' => $agreed(72), 'named' => $agreed(73), 'supplier' => $agreed(74));

db::$ready = false;
$out['before_update'] = array(pg_return_exchange_lines($lines, 5) === $lines, wish(array(11 => 1), array(11 => 2)), wish(array(11 => 1), array(11 => 0)));
db::$ready = true;

$out['taken'] = wish(array(11 => 2, 12 => 1), array(11 => 3, 12 => 0, 99 => 2));
$out['money_back'] = wish(array(11 => 2), array(11 => 0));
$out['refused'] = array(
	'not named'           => wish(array(11 => 1), array(11 => -1)),
	'nothing comes back'  => wish(array(11 => 1), array(11 => 2, 12 => 2)),
	'its own product'     => wish(array(11 => 1), array(11 => 1)),
	'of another product'  => wish(array(11 => 1), array(11 => 30)),
	'no such product'     => wish(array(11 => 1), array(11 => 4000)),
	'sold out'            => wish(array(11 => 1), array(11 => 4)),
	'off sale'            => wish(array(11 => 1), array(11 => 5)),
	'in the bin'          => wish(array(11 => 1), array(11 => 6)),
	'pre-orders full'     => wish(array(11 => 1), array(11 => 8)),
	'no variants'         => wish(array(13 => 1), array(13 => 1)),
	'alone in its set'    => wish(array(14 => 1), array(14 => 20)),
	'more than are left'  => wish(array(11 => 4), array(11 => 2)),
	'two lines, one left' => wish(array(11 => 1, 12 => 1), array(11 => 9, 12 => 9)),
	'gift card'           => wish(array(11 => 1), array(11 => 2), array(11 => 1), 5, array('gift_card' => 1)),
	'marketplace order'   => wish(array(11 => 1), array(11 => 2), array(11 => 1), 6),
	'counter sale'        => wish(array(11 => 1), array(11 => 2), array(11 => 1), 8),
	'counter sale, not named' => wish(array(11 => 1), array(11 => -1), array(11 => 1), 8),
);
db::$refused = array(7 => 1);
$out['refused']['more than can be pre-ordered'] = wish(array(11 => 2), array(11 => 7));
$out['counter_money_back'] = wish(array(11 => 1), array(11 => 0), array(11 => 1), 8);
$out['back_order'] = wish(array(11 => 1), array(11 => 7));
$out['names'] = array(pg_return_exchange_names(array(2, 9, 0, 777)), pg_return_exchange_names(array(0)));

// A return of the counter sale that was written with a wish.
db::$con->exec('CREATE TABLE order_items (id INT, order_id INT, product_id INT, product_name TEXT, product_title TEXT)');
db::$con->exec("INSERT INTO order_items VALUES (11, 8, 1, 'S', 'Small')");
db::$con->exec('CREATE TABLE order_return_items (id INT, return_id INT, order_item_id INT, quantity INT, pieces TEXT, exchange_product_id INT, fit_quantity INT, fit_location_id INT, unsent_quantity INT)');
db::$con->exec('CREATE TABLE order_returns (id INT, refunded_at INT)');
db::$con->exec('INSERT INTO order_return_items VALUES (1, 4, 11, 1, NULL, 2, NULL, NULL, NULL)');
$kept = pg_return_items_of(array(4))[4][0];
$out['kept_wish'] = array($kept['exchange_product_id'], $kept['exchange'], pg_return_pieces_told($kept));

echo '@@RESULT@@' . json_encode($out);
