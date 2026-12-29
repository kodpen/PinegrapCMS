<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A product that requires another one, sold on Create Order
 * (includes/fn/counter_sale_required.php): the required product comes onto
 * the cart by the site's rule, says which product asks for it, may be taken
 * off and does not come back by itself, and the order's history says who
 * took it off.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/local_sale.php');

// Runs the cart steps in a PHP process of their own on an SQLite store: the
// real rule, with the writers of the site and the till stood in for. Null
// when SQLite or a second PHP is not there.
function counter_sale_required_test_run()
{
	static $result = false;

	if ($result !== false) {
		return $result;
	}

	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '') || !extension_loaded('pdo_sqlite')) {
		return $result = null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgcreq');

	if ($file === false) {
		return $result = null;
	}

	$script = <<<'PHP'
define('PG_FUNCTIONS_DIR', $argv[1]);

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec("CREATE TABLE products (id INTEGER PRIMARY KEY, name TEXT, short_description TEXT DEFAULT '', enabled INTEGER DEFAULT 1, selection_type TEXT DEFAULT 'default',
	inventory INTEGER DEFAULT 0, inventory_quantity INTEGER DEFAULT 0, backorder INTEGER DEFAULT 0, gift_card INTEGER DEFAULT 0, price INTEGER DEFAULT 100, required_product INTEGER DEFAULT 0)");
$pdo->exec("CREATE TABLE order_items (id INTEGER PRIMARY KEY AUTOINCREMENT, order_id INTEGER, product_id INTEGER, product_name TEXT DEFAULT '', quantity INTEGER, added_by_offer INTEGER DEFAULT 0, saved_for_later INTEGER DEFAULT 0, ship_to_id INTEGER DEFAULT 0)");
$pdo->exec('ALTER TABLE products ADD COLUMN bundle INTEGER DEFAULT 0');
$pdo->exec('CREATE TABLE product_bundle_items (bundle_id INTEGER, product_id INTEGER, quantity INTEGER)');
$pdo->exec('CREATE TABLE ship_tos (id INTEGER, ship_to_name TEXT)');
$pdo->exec("INSERT INTO products (id, name, required_product) VALUES (1, 'Deposit', 0), (2, 'Keg', 1), (3, 'Stout', 1),
	(4, 'Drink', 5), (5, 'Cup', 6), (6, 'Lid', 4), (8, 'Crate asker', 7), (10, 'Off asker', 9), (11, 'Ghost asker', 99), (13, 'Card asker', 12)");
$pdo->exec("INSERT INTO products (id, name, enabled, inventory, inventory_quantity, gift_card) VALUES (7, 'Crate', 1, 1, 4, 0), (9, 'Old crate', 0, 0, 0, 0), (12, 'Card', 1, 0, 0, 1)");

function db_items($sql) { global $pdo; return $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { return db_items($sql)[0] ?? null; }
function db_value($sql) { $row = db_item($sql); return $row ? reset($row) : null; }
// db() answers a SELECT with its value, as the site's does for one column.
function db($sql) { global $pdo; if (stripos($sql, 'SELECT') === 0) { return db_value($sql); } $pdo->exec($sql); return true; }
function pg_schema_has($table, $column = null) { return false; }
function pg_bundles_ready() { return true; }
function pg_order_item_active_sql($table) { return ' AND (' . $table . '.saved_for_later = 0)'; }
function pg_preorder_add_refusal($product_id, $quantity) { return ((int) $product_id === 15) ? 'full' : ''; }
function pg_stock_web_sql($table) { return $table . '.inventory_quantity'; }
function pg_base_move_sale_held() { return false; }
function pg_cart_add_stock_refusal($product, $wanted) { return ($product['inventory'] && ($product['inventory_quantity'] < $wanted)) ? 'sold out' : ''; }
function lang($text) { return is_array($text) ? str_replace(array('{var:1}', '{var:2}', '{var:3}', '{var:4}'), array_pad($text['vars'], 4, ''), $text['string']) : $text; }
function pg_log_lang($text) { return lang($text); }
function h($text) { return htmlspecialchars((string) $text); }
function log_activity($text, $user) { $GLOBALS['log'][] = array($user, $text); }
function pg_audit($action, $type, $id, $before, $after, $label) { $GLOBALS['audit'][] = array($id, $before, $after, $label); }
function local_sale_order_id() { return 50; }
function local_sale_with_cart($writer) { return $writer(); }
function local_sale_product_label($row) { return (string) (($row['short_description'] ?? '') ?: (($row['name'] ?? '') ?: ($row['product_name'] ?? ''))); }
function local_sale_product_refusal($product) { return $product['gift_card'] ? 'gift card' : ''; }
function local_sale_product_stock($product) { return $GLOBALS['till_stock']; }
function local_sale_stock_error($product, $wanted) { return ($product['inventory'] && (local_sale_product_stock($product) < $wanted)) ? 'sold out' : ''; }
function add_order_item($product_id, $quantity, $amount, $ship_to, $add_name)
{
	db('INSERT INTO order_items (order_id, product_id, quantity) VALUES (50, ' . (int) $product_id . ', ' . (int) $quantity . ')');
	return true;
}

require PG_FUNCTIONS_DIR . '/includes/fn/counter_sale_required.php';

// A product scanned by hand, as local_sale_add_item() puts it there.
function put($id)
{
	add_order_item($id, 1, 0, '', '');
	return pg_counter_required_add(db_item('SELECT * FROM products WHERE id = ' . $id), (int) db_value('SELECT MAX(id) FROM order_items'));
}
function take($id, $by = 'ayse')
{
	db('DELETE FROM order_items WHERE product_id = ' . $id);
	return pg_counter_required_removed(50, $id, $by);
}
function cart() { return array_map('intval', array_column(db_items('SELECT product_id FROM order_items ORDER BY id'), 'product_id')); }
function fresh() { db('DELETE FROM order_items'); $_SESSION = array('ecommerce' => array()); $GLOBALS['log'] = $GLOBALS['audit'] = array(); $GLOBALS['till_stock'] = 0; }

// 14 a set with the deposit in it; 15 a game whose pre-order is full, 16 its add-on.
db("INSERT INTO products (id, name, bundle, required_product, backorder) VALUES (14, 'Keg set', 1, 0, 0), (15, 'Game', 0, 0, 1), (16, 'Extra', 0, 15, 0)");
db('INSERT INTO product_bundle_items VALUES (14, 1, 2)');

$out = array();
fresh(); put(14); $out['in_set'] = array(put(2), cart(), pg_counter_required_left_out(50));
fresh(); $out['saved_set'] = array(put(14), db('UPDATE order_items SET saved_for_later = 1'), pg_required_products_held(50));
fresh(); $out['full'] = array(put(16), cart());
fresh(); $out['add'] = array(put(2), cart());
put(3); $out['shared'] = cart();
$out['first_gone'] = array(take(2), cart());
$out['last_gone'] = array(take(3), cart());

fresh(); put(2); take(1); $out['off'] = array(cart(), pg_counter_required_left_out(50));
pg_counter_required_log(array('order_id' => 50, 'order_number' => 1001), pg_counter_required_left_out(50), 'mehmet');
$out['history'] = array($GLOBALS['log'], $GLOBALS['audit']);
add_order_item(1, 1, 0, '', ''); $out['back'] = pg_counter_required_left_out(50);

fresh(); put(1); put(2); take(2); $out['own_line_stays'] = cart();
fresh(); put(2); db('UPDATE order_items SET quantity = 3 WHERE product_id = 1'); take(2); $out['changed_line_stays'] = cart();
fresh(); put(4); $out['chain'] = cart(); take(4); $out['chain_gone'] = cart();

foreach (array(8 => 'sold_out', 10 => 'disabled', 11 => 'deleted', 13 => 'gift_card') as $id => $key) {
	fresh(); $out[$key] = array(put($id), cart());
}
fresh(); put(8); pg_counter_required_log(array('order_id' => 50, 'order_number' => 1002), pg_counter_required_left_out(50), 'mehmet');
$out['never_there'] = $GLOBALS['log'];
fresh(); $GLOBALS['till_stock'] = 4; put(8); $out['till_stock'] = cart();
fresh(); $_SESSION['ecommerce']['local_sale_required'] = array('cart' => 49, 'added' => array(1 => true), 'off' => array(1 => 'ayse'));
$out['other_cart'] = pg_counter_required_kept(50);
echo json_encode($out);
PHP;

	file_put_contents($file, "<?php\n" . $script . "\n");
	$lines = array();
	$code = 1;
	@exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=stderr -d error_reporting=-1 ' . escapeshellarg($file) . ' ' . escapeshellarg(PG_FUNCTIONS_DIR) . ' 2>&1', $lines, $code);
	@unlink($file);

	$decoded = json_decode(implode("\n", $lines), true);

	return $result = is_array($decoded) ? $decoded : array('error' => implode("\n", $lines));
}

function counter_sale_required_test_result()
{
	$result = counter_sale_required_test_run();

	if ($result === null) {
		pg_assert_true(true, 'no SQLite or no second PHP here');
		return null;
	}

	pg_assert_same('', (string) ($result['error'] ?? ''), 'the steps ran');

	return isset($result['error']) ? null : $result;
}

// One unit, once: a second product that asks for it finds it there.
function test_counter_sale_required_comes_onto_the_cart()
{
	if (($r = counter_sale_required_test_result()) === null) {
		return;
	}

	pg_assert_same(array(2, 1), $r['add'][1], 'the deposit comes with the keg');
	pg_assert_same('Keg requires Deposit, so Deposit was added too.', $r['add'][0]['notice'], 'and it is said');
	pg_assert_same('success', $r['add'][0]['level'], 'not as a fault');
	pg_assert_same(array(2, 1, 3), $r['shared'], 'one deposit for two products, as on the site');
	pg_assert_same(array(4, 5, 6), $r['chain'], 'what it requires in turn; a circle ends');
	pg_assert_same(array(8, 7), $r['till_stock'], 'four at the till\'s location');
}

function test_counter_sale_required_goes_with_the_product_that_asked()
{
	if (($r = counter_sale_required_test_result()) === null) {
		return;
	}

	pg_assert_same(array('', array(1, 3)), $r['first_gone'], 'it stays while another product asks for it');
	pg_assert_same(array(), $r['last_gone'][1], 'and goes with the last one');
	pg_assert_contains('Deposit', $r['last_gone'][0], 'by name');
	pg_assert_same(array(), $r['chain_gone'], 'a whole chain');
	pg_assert_same(array(1), $r['own_line_stays'], 'a line somebody scanned is theirs');
	pg_assert_same(array(1), $r['changed_line_stays'], 'so is one whose quantity was set');
}

function test_counter_sale_required_taken_off_is_in_the_history()
{
	if (($r = counter_sale_required_test_result()) === null) {
		return;
	}

	pg_assert_same(array(2), $r['off'][0], 'staff may take it off');
	pg_assert_same('ayse', $r['off'][1][0]['by'], 'and it is known who did');
	pg_assert_same(array(), $r['back'], 'scanned again by hand, nothing is missing');
	pg_assert_same(array(array('ayse', 'Order (1001) was sold at the counter without Deposit, which is required by Keg: ayse took it off the sale.')), $r['history'][0], 'the Site Log');
	pg_assert_same(array(50, array('required_product' => 'Deposit', 'required_by' => 'Keg'), array('required_product' => '', 'required_by' => '', 'taken_off_by' => 'ayse'), '1001'), $r['history'][1][0], 'the audit trail');
	pg_assert_same(array(array('mehmet', 'Order (1002) was sold at the counter without Crate, which is required by Crate asker.')), $r['never_there'], 'nobody took off what never was there');
	pg_assert_same(array('added' => array(), 'off' => array()), $r['other_cart'], 'another cart\'s notes are not this one\'s');
}

// A set that holds the product holds it for the add-on too.
function test_counter_sale_required_is_found_inside_a_set()
{
	if (($r = counter_sale_required_test_result()) === null) {
		return;
	}

	pg_assert_same(array(14, 2), $r['in_set'][1], 'no second deposit');
	pg_assert_same('', $r['in_set'][0]['notice'], 'and nothing to say');
	pg_assert_same(array(), $r['in_set'][2], 'nothing is missing at the end');
	pg_assert_same(array(), $r['saved_set'][2], 'a set saved for later holds nothing');
}

// The cart's check takes a product of a full pre-order out again, so the
// rule must not put it in.
function test_counter_sale_required_of_a_full_preorder_is_not_added()
{
	if (($r = counter_sale_required_test_result()) === null) {
		return;
	}

	pg_assert_same(array(16), $r['full'][1], 'the game stays out');
	pg_assert_same('warning', $r['full'][0]['level']);
}

function test_counter_sale_required_that_cannot_be_sold_is_told()
{
	if (($r = counter_sale_required_test_result()) === null) {
		return;
	}

	// The crate's four units are elsewhere: the till has none.
	foreach (array('sold_out' => array(8, 'sold out'), 'disabled' => array(10, 'disabled'), 'deleted' => array(11, 'no longer in the catalog'), 'gift_card' => array(13, 'gift card')) as $key => $expected) {
		pg_assert_same(array($expected[0]), $r[$key][1], $key . ': the product is sold alone');
		pg_assert_same('warning', $r[$key][0]['level'], $key . ': as a warning');
		pg_assert_contains($expected[1], $r[$key][0]['notice'], $key . ': with the reason');
	}
}

function test_counter_sale_required_lines_say_who_asks()
{
	$requirements = array(2 => array('id' => 1, 'name' => 'Deposit <b>'), 3 => array('id' => 1, 'name' => 'Deposit <b>'));
	$lines = pg_counter_required_marks(array(
		array('product_id' => 1, 'name' => 'Deposit <b>'),
		array('product_id' => 2, 'name' => 'Keg'),
		array('product_id' => 3, 'name' => 'Stout'),
	), $requirements);

	pg_assert_same(array('Keg', 'Stout'), $lines[0]['required_by'], 'both askers');
	pg_assert_same(null, $lines[1]['required_missing'], 'nothing is missing');
	pg_assert_same('', pg_counter_required_text($lines[1]), 'and nothing is written');
	pg_assert_contains('Keg, Stout', pg_counter_required_text($lines[0]), 'the line names them');

	$alone = pg_counter_required_marks(array(array('product_id' => 2, 'name' => 'Keg')), $requirements);
	pg_assert_same(1, $alone[0]['required_missing']['id'], 'the asker says what is not there');
	pg_assert_contains('Deposit &lt;b&gt;', pg_counter_required_text($alone[0]), 'escaped');
}

// Once, as the product comes onto the cart, so a line taken off stays off;
// the API writes its lines without coming through here.
function test_counter_sale_required_is_asked_by_the_till_alone()
{
	$till = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/local_sale.php'));

	pg_assert_contains('$required = ($in_cart === 0) ? pg_counter_required_add($product, $line_id) : array();', $till, 'only a product new to the cart');
	pg_assert_same(1, substr_count($till, 'pg_counter_required_add('), 'one place adds');
	pg_assert_same(false, strpos((string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/local_order.php'), 'pg_counter_required_'), 'not the writer the API shares');
}
