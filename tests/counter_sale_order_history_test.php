<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A counter sale (orders.type 'local') keeps the cashier in user_id and its
 * buyer in contact_id: My Account's Order History lists it for the buyer, the
 * pages that open from the list let the buyer in, and a channel takes the
 * buyer, not the cashier, as its customer.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(__DIR__ . '/helpers/php_run.php');

function _csoh_source($file)
{
	return pg_test_lf((string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file));
}

function _csoh_function($file, $name)
{
	$source = _csoh_source($file);
	$start = strpos($source, "\nfunction " . $name . '(');

	return ($start === false) ? '' : substr($source, $start, strpos($source, "\n}\n", $start) - $start + 3);
}

/**
 * Runs $script beside the readers of an order's buyer, on a shop in memory:
 * account 1 is the cashier (contact 10), 2 a buyer (contact 20), 3 a buyer
 * without a contact; contact 30 has no account.
 *
 * @param string $script
 * @return mixed null without SQLite or a PHP to start
 */
function _csoh_run($script)
{
	if (!extension_loaded('pdo_sqlite')) {
		return null;
	}

	return pg_test_php_run(<<<'PHP'
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec("CREATE TABLE user (user_id INTEGER, user_contact INTEGER)");
$pdo->exec("CREATE TABLE orders (id INTEGER, user_id INTEGER, contact_id INTEGER, type TEXT, status TEXT, erp_account_id INTEGER)");
$pdo->exec("INSERT INTO user VALUES (1, 10), (2, 20), (3, 0)");
$pdo->exec("INSERT INTO orders VALUES
	(101, 1, 10, NULL, 'complete', 0),
	(102, 1, 20, 'local', 'complete', 7),
	(103, 1, 0, 'local', 'complete', 0),
	(104, 1, 30, 'local', 'complete', 0),
	(105, 2, 20, '', 'complete', 0),
	(106, 1, 20, 'local', 'cancelled', 0),
	(109, 3, 0, NULL, 'complete', 0)");
function csoh_rows($sql) {
	global $pdo;
	return $pdo->query(str_replace('<=>', 'IS', $sql))->fetchAll(PDO::FETCH_ASSOC);
}
function db_item($sql) { $rows = csoh_rows($sql); return $rows ? $rows[0] : null; }
function db_value($sql) { $row = db_item($sql); return $row ? reset($row) : ''; }
function pg_schema_has($table, $column = '') { return true; }
function csoh_ids($user_id) {
	return array_map('intval', array_column(csoh_rows("SELECT id FROM orders WHERE " . pg_order_rights_orders_sql($user_id) . " ORDER BY id"), 'id'));
}
PHP
		. _csoh_function('includes/fn/order_completion.php', 'pg_order_rights_user_id')
		. _csoh_function('includes/fn/order_completion.php', 'pg_order_rights_orders_sql')
		. _csoh_function('includes/workspace/watch.php', 'ws_watch_order_customer')
		. "\n" . $script);
}

function test_counter_sale_order_history_whose_orders()
{
	$lists = _csoh_run(<<<'PHP'
$out = array('cashier' => csoh_ids(1), 'buyer' => csoh_ids(2), 'no_contact' => csoh_ids(3));
// Contact 30 opens an account later.
$pdo->exec("INSERT INTO user VALUES (4, 30)");
$out['later'] = csoh_ids(4);
echo json_encode($out);
PHP
	);

	if ($lists === null) {
		return;
	}

	pg_assert_same(array(
		'cashier'    => array(101),
		'buyer'      => array(102, 105, 106),
		'no_contact' => array(109),
		'later'      => array(104),
	), $lists, 'the cashier: own site orders only; the buyer: the counter sales too; a walk-in sale: nobody');
}

function test_counter_sale_order_history_lists_ask_the_buyer()
{
	$designed = _csoh_function('includes/fn/widgets_account.php', '_pg_my_account_extras');
	$classic = _csoh_source('get_my_account.php');

	pg_assert_contains('WHERE " . pg_order_rights_orders_sql($viewer[\'id\']) . " AND status IN (\'complete\', \'exported\', \'cancelled\')', $designed, 'the designed My Account');
	pg_assert_contains('$own_orders_sql = pg_order_rights_orders_sql(USER_ID);', $classic, 'the classic page');
	pg_assert_same(2, substr_count($classic, '" . $own_orders_sql . "'), 'its placed and its cancelled orders');
}

// The till's unfinished cart carries the cashier's own contact too, so the
// condition above would list it among their saved carts.
function test_counter_sale_order_history_a_till_cart_is_no_saved_cart()
{
	$classic = _csoh_source('get_my_account.php');

	pg_assert_contains("(user_id = '\" . USER_ID . \"')\" . \$no_till_sql . \"\n                AND (status = 'incomplete')", $classic);
	pg_assert_contains("\$no_till_sql = pg_schema_has('orders', 'type') ? \" AND NOT (type <=> 'local')\" : '';", $classic);
}

function test_counter_sale_channel_customer_is_the_buyer()
{
	$customers = _csoh_run(<<<'PHP'
$out = array();
foreach (array(101, 102, 103, 104, 999) as $id) { $out[] = array_values(ws_watch_order_customer($id)); }
echo json_encode($out);
PHP
	);

	if ($customers === null) {
		return;
	}

	pg_assert_same(array(
		array(10, 1, 0),
		array(20, 2, 7),
		array(0, 0, 0),
		array(30, 0, 0),
		array(0, 0, 0),
	), $customers, 'a site order, a counter sale, a walk-in sale, a contact without an account, no such order');
}

function test_counter_sale_printed_summary_asks_the_buyer()
{
	$source = _csoh_source('order_invoice_print.php');

	pg_assert_contains("\$order['user_id'] = pg_order_rights_user_id(\$order);", $source, 'the account the rights belong to');
	pg_assert_true(strpos($source, 'pg_order_rights_user_id($order)') < strpos($source, '$order_lookup_refused ='), 'before the check');
}
