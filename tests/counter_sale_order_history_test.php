<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A counter sale (orders.type 'local') keeps the cashier in user_id and its
 * buyer in contact_id. It belongs to its buyer: My Account's Order History, the
 * order's page, its summary and its files, and the customer a channel names.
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
define('PG_FUNCTIONS_DIR', $pg_dir);
require_once(PG_FUNCTIONS_DIR . '/../tests/helpers/contact_since_none.php');
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec("CREATE TABLE form_data (order_id INTEGER, order_item_id INTEGER, file_id INTEGER, form_id INTEGER)");
$pdo->exec("INSERT INTO form_data VALUES (101, 1, 501, 0), (102, 2, 502, 0), (103, 3, 503, 0), (105, 4, 505, 0), (888, 5, 508, 0), (102, 0, 509, 0)");
$pdo->exec("CREATE TABLE user (user_id INTEGER, user_contact INTEGER)");
$pdo->exec("CREATE TABLE orders (id INTEGER, order_date INTEGER, user_id INTEGER, contact_id INTEGER, type TEXT, status TEXT, erp_account_id INTEGER, follows_kind TEXT DEFAULT '')");
$pdo->exec("INSERT INTO user VALUES (1, 10), (2, 20), (3, 0)");
$pdo->exec("INSERT INTO orders (id, user_id, contact_id, type, status, erp_account_id) VALUES
	(101, 1, 10, NULL, 'complete', 0),
	(102, 1, 20, 'local', 'complete', 7),
	(103, 1, 0, 'local', 'complete', 0),
	(104, 1, 30, 'local', 'complete', 0),
	(105, 2, 20, '', 'complete', 0),
	(106, 1, 20, 'local', 'cancelled', 0),
	(109, 3, 0, NULL, 'complete', 0)");
function csoh_rows($sql) {
	global $pdo;
	$GLOBALS['asked'] = ($GLOBALS['asked'] ?? 0) + 1;
	if (strpos($sql, 'SHOW COLUMNS') === 0) { return array(array('Field' => 'type')); }
	return $pdo->query(str_replace('<=>', 'IS', $sql))->fetchAll(PDO::FETCH_ASSOC);
}
function db_items($sql) { return csoh_rows($sql); }
function db_item($sql) { $rows = csoh_rows($sql); return $rows ? $rows[0] : null; }
function db_value($sql) { $row = db_item($sql); return $row ? reset($row) : ''; }
function pg_schema_has($table, $column = '') { return true; }
function pg_audit_ready() { return false; }
function csoh_ids($user_id) {
	return array_map('intval', array_column(csoh_rows("SELECT id FROM orders WHERE " . pg_order_rights_orders_sql($user_id) . " ORDER BY id"), 'id'));
}
PHP
		. _csoh_function('includes/fn/order_completion.php', 'pg_order_rights_contact_account_sql')
		. _csoh_function('includes/fn/order_completion.php', 'pg_order_rights_user_id')
		. _csoh_function('includes/fn/order_completion.php', 'pg_order_rights_sales_contact_id')
		. _csoh_function('includes/fn/order_completion.php', 'pg_order_rights_orders_sql')
		. _csoh_function('includes/fn/order_completion.php', 'pg_order_account_orders_sql')
		. _csoh_function('includes/fn/order_completion.php', 'pg_order_given_orders_sql')
		. str_replace("require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_completion.php');", '', _csoh_function('includes/fn/product_form_uploads.php', 'pg_pfu_files_lines'))
		. _csoh_function('includes/fn/product_form_uploads.php', 'pg_pfu_file_lines')
		. _csoh_function('includes/workspace/watch.php', 'ws_watch_order_customer')
		. _csoh_function('includes/fn/courses_admin.php', 'pg_course_first_orders_sources')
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

	pg_assert_contains('$history_sql = pg_order_history_sql($viewer[\'id\']);', $designed, 'the designed My Account');
	pg_assert_same(2, substr_count($designed, 'FROM orders'), 'the list and its count');
	pg_assert_same(2, substr_count($designed, 'WHERE " . $history_sql'), 'by the one condition');
	pg_assert_contains('pg_order_rights_orders_sql($user_id) . " AND (orders.status IN (\'complete\', \'exported\', \'cancelled\'))', _csoh_function('includes/fn/order_completion.php', 'pg_order_history_sql'), 'its condition');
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

function test_counter_sale_files_belong_to_the_buyer()
{
	$lines = _csoh_run(<<<'PHP'
$out = array();
foreach (array(501, 502, 503, 505, 508, 509) as $id) {
	$out[] = array_map(function ($line) { return array((int) $line['order_id'], (int) $line['order_user_id'], (string) $line['order_status']); }, pg_pfu_file_lines($id));
}
echo json_encode($out);
PHP
	);

	if ($lines === null) {
		return;
	}

	pg_assert_same(array(
		array(array(101, 1, 'complete')),
		array(array(102, 2, 'complete')),
		array(array(103, 0, 'complete')),
		array(array(105, 2, 'complete')),
		array(array(888, 0, '')),
		array(),
	), $lines, 'a site order, a counter sale, a walk-in sale, a second site order, an order that is gone, no cart line');
}

function test_counter_sale_order_pages_belong_to_the_buyer()
{
	$designed = _csoh_function('includes/fn/widgets.php', '_render_system_widget_order_view');
	$read = "\$order['user_id'] = pg_order_rights_user_id(\$order);";

	pg_assert_contains($read, $designed, 'the Order View widget');
	pg_assert_true(strpos($designed, $read) < strpos($designed, '$is_owner = '), 'before the check');

	$classic = _csoh_source('get_view_order_screen_content.php');
	$read = "\$order_user_id = pg_order_rights_user_id(array('id' => \$order_id, 'user_id' => \$row['user_id']));";

	pg_assert_contains($read, $classic, 'the classic page');
	pg_assert_true(strpos($classic, $read) < strpos($classic, 'pg_order_view_owner_matches('), 'before the check');
}

// The list's condition and the single order's account are one answer: for two
// accounts of one contact, one account, a walk-in sale and a site order.
function test_counter_sale_belongs_to_one_account_in_a_list_as_on_its_page()
{
	$answers = _csoh_run(<<<'PHP'
$pdo->exec("INSERT INTO user VALUES (5, 20), (6, 20)");
$pdo->exec("INSERT INTO orders (id, user_id, contact_id, type, status, erp_account_id) VALUES (110, 5, 20, '', 'complete', 0), (111, 6, 20, NULL, 'complete', 0)");
$answers = function () {
	$out = array('page' => array(), 'list' => array(), 'given' => array(), 'course' => array());
	$accounts = array_map('intval', array_column(csoh_rows("SELECT user_id FROM user"), 'user_id'));
	foreach (csoh_rows("SELECT * FROM orders ORDER BY id") as $order) {
		$owner = pg_order_rights_user_id($order);
		if (in_array($owner, $accounts, true)) { $out['page'][$owner][] = (int) $order['id']; }
	}
	foreach ($accounts as $account) {
		$ids = csoh_ids($account);
		if ($ids) { $out['list'][$account] = $ids; }
		$ids = array_map('intval', array_column(csoh_rows("SELECT id FROM orders WHERE " . pg_order_given_orders_sql($account) . " ORDER BY id"), 'id'));
		if ($ids) { $out['given'][$account] = $ids; }
	}
	foreach (pg_course_first_orders_sources(implode(',', $accounts), true) as $source) {
		foreach (csoh_rows("SELECT orders.id AS id, " . $source['account'] . " AS account FROM orders " . $source['join'] . " WHERE " . $source['where'] . " ORDER BY orders.id") as $row) {
			$out['course'][(int) $row['account']][] = (int) $row['id'];
		}
	}
	foreach ($out as $reader => $lists) { ksort($lists); $out[$reader] = array_map(function ($ids) { sort($ids); return $ids; }, $lists); }
	return $out;
};
$out = array('two' => $answers());
$pdo->exec("DELETE FROM user WHERE user_id = 2");
$out['left'] = $answers();
echo json_encode($out);
PHP
	);

	if ($answers === null) {
		return;
	}

	$with = array('1' => array(101), '2' => array(102, 105, 106), '3' => array(109), '5' => array(110), '6' => array(111));
	pg_assert_same($with, $answers['two']['page'], 'the single order');
	pg_assert_same($with, $answers['two']['list'], 'the lists');

	// What an account was given is another question: every sale of its contact.
	$given = array('1' => array(101), '2' => array(102, 105, 106), '3' => array(109), '5' => array(102, 106, 110), '6' => array(102, 106, 111));
	pg_assert_same($given, $answers['two']['given'], 'what each account was given');
	pg_assert_same($given, $answers['two']['course'], 'a course\'s learners: the same');

	$left = array('1' => array(101), '3' => array(109), '5' => array(102, 106, 110), '6' => array(111));
	pg_assert_same($left, $answers['left']['page'], 'the account is gone: the single order');
	pg_assert_same($left, $answers['left']['list'], 'the account is gone: the lists');
}

// A list asks for its account's condition once, with one query.
function test_counter_sale_list_condition_is_one_query()
{
	$count = _csoh_run(<<<'PHP'
$pdo->exec("INSERT INTO user VALUES (5, 20)");
$GLOBALS['asked'] = 0;
pg_order_rights_orders_sql(5);
echo json_encode($GLOBALS['asked']);
PHP
	);

	if ($count === null) {
		return;
	}

	pg_assert_same(1, $count, 'the account\'s contact and whose its counter sales are, together');
}

function test_counter_sale_account_is_named_in_one_place()
{
	$source = _csoh_source('includes/fn/order_completion.php');

	foreach (array('pg_order_rights_user_id', 'pg_order_rights_sales_contact_id') as $reader) {
		pg_assert_contains('pg_order_rights_contact_account_sql(', _csoh_function('includes/fn/order_completion.php', $reader), $reader);
	}

	pg_assert_contains('pg_order_rights_sales_contact_id($user_id)', _csoh_function('includes/fn/order_completion.php', 'pg_order_rights_orders_sql'), 'the lists');

	pg_assert_same(1, substr_count($source, 'SELECT MIN(rights_account.user_id)'), 'the rule itself');
}

// The order's screen names the account that holds the sale's rights when the
// contact has more than one, with a link for who may open it.
function test_counter_sale_screen_names_its_account()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_view.php');

	$account = array('user_id' => '2', 'user_username' => 'ayse<b>', 'user_role' => '3', 'accounts' => '2');
	$plain = pg_order_view_sale_account_html($account, false);

	pg_assert_contains('ayse&lt;b&gt;<span class="pg-kv-note">', $plain, 'the name, escaped');
	pg_assert_same(false, strpos($plain, '<a '), 'no link for who may not open it');
	pg_assert_contains('<a class="pg-link-secondary" href="edit_user.php?id=2">ayse&lt;b&gt;</a>', pg_order_view_sale_account_html($account, true), 'a link for who may');
	pg_assert_same('', pg_order_view_sale_account_html(null, true), 'one account: no line');

	$screen = _csoh_source('view_order.php');
	pg_assert_contains('$order_is_local ? pg_order_view_sale_account($contact_id, $order_customer_id) : null', $screen, 'a counter sale alone');
	pg_assert_contains("pg_can_open_user(\$user, \$sale_account['user_role'])", $screen, 'the screen\'s own rule for a link');

	$found = _csoh_run(_csoh_function('includes/fn/order_view.php', 'pg_order_view_sale_account') . <<<'PHP'
$pdo->exec("ALTER TABLE user ADD COLUMN user_username TEXT DEFAULT 'name'");
$pdo->exec("ALTER TABLE user ADD COLUMN user_role INTEGER DEFAULT 3");
$pdo->exec("INSERT INTO user (user_id, user_contact) VALUES (5, 20)");
$ask = function ($contact_id, $user_id) { $row = pg_order_view_sale_account($contact_id, $user_id); return $row ? array((int) $row['user_id'], (int) $row['accounts']) : null; };
echo json_encode(array($ask(20, 2), $ask(10, 1), $ask(30, 0), $ask('', 0)));
PHP
	);

	if ($found !== null) {
		pg_assert_same(array(array(2, 2), null, null, null), $found, 'two accounts, one account, no account, a walk-in sale');
	}
}
