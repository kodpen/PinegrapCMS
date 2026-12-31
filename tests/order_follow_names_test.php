<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for an order and the order that follows it naming each other
 * (includes/fn/order_follow_names.php): which orders a buyer is told of and
 * may open, what an exchanged return says to the buyer, and when its refund
 * date is over (includes/fn/returns.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_view.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_completion.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/returns.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_follow_names.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_exchange_order.php');
require_once(__DIR__ . '/helpers/php_run.php');

// The list of orders says what is left of an open exchange, and asks the
// database about no other order.
function test_order_follow_list_says_what_is_left_to_pay()
{
	$run = order_follow_names_test_run('
		$rows = db_items("SELECT id, status, total" . pg_order_exchange_to_pay_sql() . " FROM orders WHERE id IN (5, 6, 8, 14) ORDER BY id");
		$reads = 0;
		$out = array(array_map("pg_order_exchange_to_pay_text", $rows), $reads > 0);
		$reads = 0; pg_order_exchange_to_pay_text($rows[0]); pg_order_exchange_to_pay_text($rows[3]); $out[] = $reads;');

	pg_assert_same(($run === null) ? null : array(array('', '20.00 to pay', '', ''), true, 0), $run);
}

function order_follow_names_test_source($function)
{
	$it = new ReflectionFunction($function);

	return implode('', array_slice(file($it->getFileName()), $it->getStartLine() - 1, $it->getEndLine() - $it->getStartLine() + 1));
}

// Account 7 bought order 5; its return was exchanged into 6 and into 8, which
// was cancelled; 9 was sent again after it, 10 is not placed yet. Order 11
// follows 5 too but is account 8's. Order 13 is a counter sale the cashier 7
// rang up for contact 70, account 8.
function order_follow_names_test_run($steps)
{
	if (!extension_loaded('pdo_sqlite')) {
		return null;
	}

	return pg_test_php_run(<<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
require_once(PG_FUNCTIONS_DIR . '/../tests/helpers/contact_since_none.php');
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec("CREATE TABLE orders (id INTEGER, order_number TEXT, status TEXT, user_id INTEGER, type TEXT DEFAULT '', contact_id INTEGER DEFAULT 0, follows_order_id INTEGER DEFAULT 0, follows_kind TEXT DEFAULT '',
	total INTEGER DEFAULT 0, return_paid INTEGER DEFAULT 0, gift_card_short INTEGER DEFAULT 0, charged_currency TEXT DEFAULT '', order_date INTEGER DEFAULT 0)");
$pdo->exec("INSERT INTO orders (id, order_number, status, user_id, follows_order_id, follows_kind, total, return_paid, gift_card_short) VALUES
	(5, '1005', 'complete', 7, 0, '', 10000, 0, 0), (6, '1006', 'complete', 7, 5, 'exchange', 12000, 10000, 2000), (8, '1008', 'cancelled', 7, 5, 'exchange', 10000, 10000, 0),
	(9, '1009', 'complete', 7, 5, 'resend_wrong', 0, 0, 0), (10, '1010', 'incomplete', 7, 5, 'exchange', 10000, 0, 0), (11, '1011', 'complete', 8, 5, 'exchange', 10000, 10000, 0),
	(14, '1014', 'complete', 7, 0, '', 100, 0, 0), (15, '1015', 'complete', 7, 99, 'exchange', 100, 0, 0)");
$pdo->exec("INSERT INTO orders (id, order_number, status, user_id, type, contact_id, follows_order_id, follows_kind) VALUES (13, '1013', 'complete', 7, 'local', 70, 5, 'exchange')");
$page = '/my-order';
$reads = 0;
function db_items($sql) { $GLOBALS['reads']++; return array_map(function ($row) { return array_map('strval', $row); }, $GLOBALS['pdo']->query($sql)->fetchAll(PDO::FETCH_ASSOC)); }
function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : null; }
function db_value($sql) { $rows = db_items($sql); return $rows ? reset($rows[0]) : ''; }
function pg_schema_has($table, $column = '') { return strncmp($table, 'erp_', 4) !== 0; }
function h($text) { return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8'); }
function lang($text) { if (!is_array($text)) { return $text; } foreach ($text['vars'] as $i => $var) { $text['string'] = str_replace('{var:' . ($i + 1) . '}', $var, $text['string']); } return $text['string']; }
function get_page_type_url($type) { return $GLOBALS['page']; }
function pg_order_rights_contact_account_sql($contact) { return "CASE WHEN " . $contact . " = '70' THEN 8 ELSE 0 END"; }
function pg_order_money($order, $amount, $symbol = '') { return number_format($amount / 100, 2) . (empty($order['charged_currency']) ? '' : ' ' . $order['charged_currency']); }
function pg_order_charged_ready() { return true; }
function pg_order_gift_card_short_ready() { return true; }
function pg_return_money_text($cents, $order = null) { return number_format($cents / 100, 2); }
function pg_return_refund_plan($return) { return $GLOBALS['plan']; }
function pg_order_item_active_sql($table) { return ''; }
function pg_order_line_given_back_sql($line) { return $GLOBALS['back']; }
$back = '';
PHP
	. "\n" . order_follow_names_test_source('pg_order_view_owner_matches') . order_follow_names_test_source('pg_order_rights_user_id') . order_follow_names_test_source('pg_order_log_number') . order_follow_names_test_source('pg_order_gift_card_short_waits') . order_follow_names_test_source('pg_return_refund_estimate')
	. pg_test_function_source('pg_order_exchange_unpaid')
	. 'require $pg_dir . "/includes/fn/order_follow_names.php";' . "\n" . $steps . "\necho json_encode(\$out);");
}

function order_follow_names_test_check($steps, $expected, $label)
{
	$run = order_follow_names_test_run($steps);

	pg_assert_same(($run === null) ? null : $expected, $run, $label);
}

function test_order_follow_names_only_the_buyers_own_orders()
{
	order_follow_names_test_check('$out = array_map(function ($at) { return strip_tags(str_replace("<br>", "|", pg_order_follow_buyer_html(array("id" => $at[0]), $at[1]))); },
		array(array(5, 7), array(6, 7), array(9, 7), array(5, 8), array(11, 8), array(5, 0), array(14, 7), array(15, 7)));', array(
		'Exchanged with order #1006|Sent again with order #1009',
		'Exchange for order #1005|Paid by a return: 100.00|Awaiting 20.00 (exchange difference)',
		'Sent again for order #1005',
		'Exchanged with order #1011, #1013',
		'',
		'',
		'',
		'Exchange for order a deleted order',
	), 'another account\'s order, a cancelled one and one not placed are not named; nor is the reason goods were sent again');
}

// Order 1008 was an exchange of 1005 too, until it was cancelled.
function test_order_follow_names_staff_are_not_told_of_a_cancelled_exchange()
{
	order_follow_names_test_check('$out = array_map("strip_tags", pg_order_follow_head(array("id" => 5)));', array(
		'Exchanged with order #1006, #1011, #1013',
		'Sent again with order #1009',
	), 'the header of View Order names the orders that stand');
}

// Order 6 costs 120.00 and its return paid 100.00: the page's notice and the
// receipt e-mail say what is left, also to a guest, who has no page.
function test_order_follow_names_what_an_exchange_left_to_pay()
{
	$page = 'strip_tags(str_replace("<br>", "|", pg_order_follow_buyer_html(array("id" => 6), (int) db_value("SELECT user_id FROM orders WHERE id = 6"))))';
	$open = array('Exchange for order #1005', 'Paid by a return: 100.00', 'Awaiting 20.00 (exchange difference)');
	$cases = array(
		array('', implode('|', $open), $open, 'the difference is open'),
		array('UPDATE orders SET gift_card_short = 0 WHERE id = 6', $open[0], array(), 'paid, of the same price or cheaper'),
		array("UPDATE orders SET status = 'exported' WHERE id = 6", implode('|', $open), $open, 'downloaded by the shop'),
		array("UPDATE orders SET status = 'cancelled' WHERE id = 6", $open[0], array(), 'cancelled'),
		array("UPDATE orders SET charged_currency = 'EUR' WHERE id = 6", 'Exchange for order #1005|Paid by a return: 100.00 EUR|Awaiting 20.00 EUR (exchange difference)',
			array($open[0], 'Paid by a return: 100.00 EUR', 'Awaiting 20.00 EUR (exchange difference)'), 'in the order\'s own currency'),
		array('UPDATE orders SET user_id = 0', '', $open, 'a guest'),
		array('UPDATE orders SET user_id = 8 WHERE id = 5', 'Paid by a return: 100.00|Awaiting 20.00 (exchange difference)', array_slice($open, 1), 'the first order is another account\'s'),
		array('DELETE FROM orders WHERE id = 5', 'Exchange for order a deleted order|Paid by a return: 100.00|Awaiting 20.00 (exchange difference)', array_slice($open, 1), 'the first order is gone'),
		array("UPDATE orders SET follows_kind = '', return_paid = 0 WHERE id = 6", 'Sent again for order #1005', array(), 'a rest gift cards left is told elsewhere'),
	);

	foreach ($cases as $case) {
		order_follow_names_test_check('if (' . var_export($case[0], true) . ' !== "") { $pdo->exec(' . var_export($case[0], true) . '); }
			$out = array(' . $page . ', pg_order_exchange_mail_lines(6));', array($case[1], $case[2]), $case[3]);
	}

	order_follow_names_test_check('$back = "1"; $pdo->exec("CREATE TABLE order_items (order_id INTEGER, quantity INTEGER)"); $pdo->exec("INSERT INTO order_items VALUES (6, 1)");
		$out = array(' . $page . ', pg_order_exchange_mail_html(6));', array($open[0], ''), 'the goods came back: nothing is asked for');
	order_follow_names_test_check('$out = array(pg_order_exchange_mail_html(6), pg_order_exchange_mail_html(5), pg_order_exchange_mail_html(0));',
		array('<div class="alert alert-info pg-order-follow" style="margin-bottom: 15px">' . implode('<br>', $open) . '</div>', '', ''), 'the HTML e-mail, without a link');
}

function test_order_follow_names_the_receipt_is_drawn_with_the_rest()
{
	$read = function ($file) {
		return (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
	};

	pg_assert_same(2, substr_count($read('get_order_receipt.php'), 'pg_order_exchange_mail_html($order_id)'), 'system and custom layout');
	pg_assert_contains('pg_order_exchange_mail_lines($order_id)', $read('get_order_receipt_in_plain_text.php'));
	pg_assert_contains("elseif (!empty(\$sw_ctx['email']))", $read('includes/fn/widgets.php'));
	pg_assert_contains('$exchange_due = pg_order_exchange_due($order_id);', $read('order_invoice_print.php'));
}

function test_order_follow_names_link_goes_to_the_buyers_page()
{
	$out = array();

	foreach (array('/my-order', '/shop?view=order', false) as $page) {
		$out[] = order_follow_names_test_run('$page = ' . var_export($page, true) . '; $pdo->exec("UPDATE orders SET gift_card_short = 0"); $out = preg_replace("~^.*for order |</div>.*$~", "", pg_order_follow_buyer_html(array("id" => 6, "follows_order_id" => 5, "follows_kind" => "exchange"), 7));');
	}

	pg_assert_same(extension_loaded('pdo_sqlite') ? array('<a href="/my-order?id=5">#1005</a>', '<a href="/shop?view=order&amp;id=5">#1005</a>', '#1005') : array(null, null, null), $out, 'a page of its own, one with a query, and a site without an order page');
}

function test_order_follow_names_cost_one_read_where_nothing_follows()
{
	order_follow_names_test_check('pg_order_follow_buyer_html(array("id" => 14, "follows_order_id" => 0, "follows_kind" => ""), 7); $out = $reads;', 1, 'the followers, by their index');
}

function test_order_follow_names_an_exchanged_return_to_the_buyer()
{
	$ask = 'require $pg_dir . "/includes/fn/return_exchange_order.php";
		$first = array("id" => 5, "user_id" => 7, "type" => "", "contact_id" => 0);
		$ask = function ($return, $made) use ($first) {
			$return += array("id" => 1, "exchange_order_id" => $made, "items" => array());
			$shown = pg_return_exchange_shown(array("status_label" => "Money refunded", "refund_deadline" => "3 May"), $return, $first);
			return array($shown["status_label"], $shown["refund_deadline"], strip_tags($shown["exchange_html"] ?? "none"));
		};
		$plan = array("exchanged" => 10000, "rest" => 0);';

	order_follow_names_test_check($ask . '$out = array(
		$ask(array("refunded_at" => 0), 6),
		$ask(array("refunded_at" => 9, "refund_amount" => 0), 6),
		$ask(array("refunded_at" => 9, "refund_amount" => 0), 11),
		$ask(array("refunded_at" => 0), 8));
		$plan["rest"] = 500; $out[] = $ask(array("refunded_at" => 0), 6);
		$pdo->exec("CREATE TABLE order_items (order_id INTEGER, quantity INTEGER)"); $pdo->exec("INSERT INTO order_items VALUES (6, 1)"); $back = "1"; $out[] = $ask(array("refunded_at" => 9, "refund_amount" => 0), 6);
		$pdo->exec("UPDATE orders SET gift_card_short = 0 WHERE id = 6"); $out[] = $ask(array("refunded_at" => 9, "refund_amount" => 500), 6);', array(
		array('Money refunded', '', 'Exchanged with order #1006. Still to pay: 20.00.'),
		array('Exchanged', '3 May', 'Exchanged with order #1006. Still to pay: 20.00.'),
		array('Exchanged', '3 May', 'Exchanged. Your return paid for it in full.'),
		array('Money refunded', '3 May', 'none'),
		array('Money refunded', '3 May', 'Exchanged with order #1006. Still to pay: 20.00.'),
		array('Exchanged', '3 May', 'Exchanged with order #1006.'),
		array('Exchanged', '3 May', 'Exchanged with order #1006. Paid for the difference: 20.00. Given back: 5.00.'),
	), 'on the way, finished, another account\'s order, a cancelled one, money left, the new goods given back with the difference unpaid, and the difference paid');
}

function test_order_follow_names_no_refund_date_once_the_exchange_took_it_all()
{
	$return = array('id' => 1, 'status' => 'shipped', 'shipped_at' => strtotime('2026-05-01'), 'received_at' => 0, 'refunded_at' => 0, 'exchange_order_id' => 6);

	pg_assert_same('', pg_return_refund_due(array('exchange_settled' => true) + $return, 'complete', 100), 'the goods are on the way');
	pg_assert_same('', pg_return_refund_due(array('exchange_settled' => true, 'status' => 'received', 'received_at' => strtotime('2026-05-03')) + $return, 'complete', 100));
	pg_assert_true(pg_return_refund_due(array('exchange_settled' => false) + $return, 'complete', 100) !== '', 'money is left, or the exchange order was cancelled');
	pg_assert_true(pg_return_refund_due(array('exchange_order_id' => 0) + $return, 'complete', 100) !== '', 'a wish alone changes nothing');
}

/**
 * Exchange order 6 stands and is older than the refund, 8 was cancelled, 11
 * was made only after it, in the place of a cancelled one.
 */
function test_order_follow_names_a_cancelled_exchange_owes_the_money_again()
{
	order_follow_names_test_check('require $pg_dir . "/includes/fn/return_exchange_order.php";
		$pdo->exec("UPDATE orders SET order_date = 200 WHERE id = 11");
		$return = function ($made, $more = array()) { return $more + array("id" => 1, "status" => "refunded", "refunded_at" => 100, "received_at" => 90, "exchange_order_id" => $made, "refund_unclear" => 0, "items" => array()); };
		' . pg_test_function_source('pg_return_exchange_freed') . '
		' . pg_test_function_source('pg_return_without_goods') . '
		function pg_return_refund_order_open($status) { return $status === "complete"; }
		$ask = function ($return, $rest, $left = 9000, $order = "complete") {
			$GLOBALS["plan"] = array("rest" => $rest, "credit_remaining" => $left, "order" => array("status" => $order));
			$row = pg_return_exchange_reopened($return);
			return array(pg_return_exchange_owes($return), $row["status"], $row["refunded_at"]);
		};
		$out = array($ask($return(8), 5000), $ask($return(8, array("received_at" => 0)), 5000), $ask($return(8), 0), $ask($return(8), 5000, 0), $ask($return(8), 5000, 9000, "cancelled"),
			$ask($return(6), 5000), $ask($return(11), 500), $ask($return(8, array("status" => "received", "refunded_at" => 0)), 5000), $ask($return(8, array("refund_unclear" => 1)), 5000), $ask($return(0), 5000));
		foreach (pg_return_exchange_rows(array($return(6), $return(8), $return(11))) as $row) { $out[] = $row["exchange_owes"] ?? null; }', array(
		array(true, 'received', 0),
		array(true, 'approved', 0),
		array(false, 'refunded', 100),
		array(false, 'refunded', 100),
		array(false, 'refunded', 100),
		array(false, 'refunded', 100),
		array(true, 'received', 0),
		array(false, 'received', 0),
		array(false, 'refunded', 100),
		array(false, 'refunded', 100),
		false,
		null,
		null,
	), 'cancelled; its goods waived; nothing left of it; nothing left of the order; the order cancelled too; standing; replaced for less; not refunded; unclear; no exchange; and the rows know at once which cannot');
}

function test_order_follow_names_money_owed_again_has_its_day_and_its_place()
{
	$return = array('id' => 1, 'status' => 'refunded', 'shipped_at' => strtotime('2026-05-01'), 'received_at' => strtotime('2026-05-03'), 'refunded_at' => strtotime('2026-05-04'), 'exchange_order_id' => 8);

	pg_assert_same(pg_return_refund_deadline('2026-05-01', '2026-05-03'), pg_return_refund_due(array('exchange_owes' => true) + $return, 'complete', 100), 'the day the goods set');
	pg_assert_same('', pg_return_refund_due(array('exchange_owes' => false) + $return, 'complete', 100));
	pg_assert_same('', pg_return_refund_due(array('exchange_order_id' => 0) + $return, 'complete', 100), 'its money went back');
	pg_assert_same(array(lang(array('string' => 'Open ({var:1})', 'vars' => array(5))), lang(array('string' => 'All ({var:1})', 'vars' => array(7)))),
		array_values(array_intersect_key(pg_return_filter_options(array('received' => 3, 'refunded' => 4), 2), array('open' => 0, 'all' => 0))), 'counted among the open ones, once among all');
	pg_assert_contains('$return = pg_return_exchange_reopened($return);', pg_test_function_source('pg_return_customer_view'), 'the buyer reads that the goods are back, not that money is');
	pg_assert_contains('$owing = pg_return_exchange_owing_ids();', pg_test_function_source('pg_return_remind_refunds'), 'the bell reminds of it');
	pg_assert_contains("pg_returns_panel_rows(pg_return_filter_statuses(\$filter), PG_RETURN_PANEL_LIMIT, (\$filter === 'open') ? \$owing", pg_test_read_source(PG_FUNCTIONS_DIR . '/view_returns.php'), 'the Returns list shows it as open');
}

function test_order_follow_names_settled_asks_the_refund_plan()
{
	order_follow_names_test_check('require $pg_dir . "/includes/fn/return_exchange_order.php";
		$ask = function ($made, $exchanged, $rest) { $GLOBALS["plan"] = ($exchanged === null) ? null : array("exchanged" => $exchanged, "rest" => $rest); return pg_return_exchange_settled(array("id" => 1, "exchange_order_id" => $made, "items" => array())); };
		$out = array($ask(6, 100, 0), $ask(6, 100, 1), $ask(6, 0, 0), $ask(6, null, 0), $ask(8, 100, 0), $ask(10, 100, 0), $ask(0, 100, 0));
		$worth = function ($estimate, $rest) { $GLOBALS["plan"] = array("exchanged" => 0, "estimate" => $estimate, "rest" => $rest); return pg_return_exchange_settled(array("id" => 1, "exchange_order_id" => 6, "items" => array())); };
		array_push($out, $worth(0, 0), $worth(500, 500), $worth(500, 0));
		// Order 6 waits for 20.00 of its price: goods of it exchanged again.
		$owed = function ($order, $rest, $left) { $GLOBALS["plan"] = array("exchanged" => 10000, "estimate" => 10000 + $rest, "rest" => $rest, "credit_remaining" => $left, "order" => array("id" => $order)); return pg_return_exchange_settled(array("id" => 1, "exchange_order_id" => 6, "items" => array())); };
		array_push($out, $owed(6, 2000, 0), $owed(6, 2001, 0), $owed(6, 2000, 1), $owed(5, 2000, 0));',
		array(true, false, false, false, false, false, false, true, false, false, true, false, false, false), 'only a standing exchange order that left nothing, of goods that cost nothing too; what the buyer never paid is not left');
}

// 2,000.00 of goods with 1,700.00 received: 500.00 came back, 200.00 of it paid
// the exchange order and the other 300.00 was never paid.
function test_order_follow_names_a_rest_that_was_never_paid_is_settled()
{
	order_follow_names_test_check('require $pg_dir . "/includes/fn/return_exchange_order.php";
		$ask = function ($left, $part) { $GLOBALS["plan"] = array("exchanged" => 20000, "estimate" => 50000, "rest" => 30000, "credit_remaining" => $left, "part" => $part, "order" => array("id" => 5)); return pg_return_exchange_settled(array("id" => 1, "exchange_order_id" => 6, "items" => array())); };
		$part = array("received" => 170000, "kept" => 150000, "open" => 30000);
		$out = array($ask(0, $part), $ask(1000, $part), $ask(0, null));',
		array(true, false, false), 'nothing left to give back; money still left; an order paid in full');
}

// Returns 1 to 5 of order 5 (two lines of 100.00, ten pieces each) were all
// exchanged; 6 follows it with 100.00 paid, 16 with 50.00 paid of 50.00.
function test_order_follow_names_rows_are_answered_in_one_read()
{
	order_follow_names_test_check('foreach (array("discount INTEGER DEFAULT 0", "tax INTEGER DEFAULT 0", "prices_include_tax INTEGER DEFAULT 0", "erp_invoice_id INTEGER DEFAULT 0") as $column) { $pdo->exec("ALTER TABLE orders ADD COLUMN " . $column); }
		$pdo->exec("INSERT INTO orders (id, order_number, status, user_id, follows_order_id, follows_kind, total, return_paid) VALUES (16, \'1016\', \'complete\', 7, 5, \'exchange\', 5000, 5000)");
		$pdo->exec("CREATE TABLE products (id INTEGER, selection_type TEXT)");
		$pdo->exec("CREATE TABLE order_items (id INTEGER, order_id INTEGER, product_id INTEGER, price INTEGER, quantity INTEGER, tax_total INTEGER, tax_rate INTEGER, saved_for_later INTEGER)");
		$pdo->exec("INSERT INTO order_items VALUES (1, 5, 0, 10000, 10, 0, NULL, 0), (2, 5, 0, 10000, 10, 0, NULL, 0)");
		$pdo->exec("CREATE TABLE order_returns (id INTEGER, order_id INTEGER, refunded_at INTEGER)");
		$pdo->exec("CREATE TABLE order_return_items (id INTEGER, return_id INTEGER, order_item_id INTEGER, quantity INTEGER)");
		$pdo->exec("CREATE TABLE order_return_item_parts (id INTEGER, return_item_id INTEGER, product_id INTEGER, quantity INTEGER, kept_quantity INTEGER, fit_quantity INTEGER, kept_amount INTEGER)");
		$pdo->exec("INSERT INTO order_returns VALUES (1, 5, 0), (2, 5, 0), (3, 5, 0), (4, 5, 9), (5, 5, 0)");
		$pdo->exec("INSERT INTO order_return_items VALUES (1, 1, 1, 1), (2, 2, 1, 1), (3, 3, 2, 1), (4, 4, 1, 1), (5, 5, 1, 1)");
		$pdo->exec("INSERT INTO order_return_item_parts VALUES (1, 5, 3, 1, 1, 0, 6000)");
		function pg_returns_ready() { return true; }
		function pg_order_open_move() { return null; }
		function pg_order_currency_code($code) { return $code; }
		function pg_shop_money_step() { return 1; }
		function pg_order_discount_order_lines($lines, $order_id) { return $lines; }
		function pg_order_discount_shares() { return array(); }
		function pg_order_line_discounts() { return array(); }
		function pg_order_discount_own() { return false; }
		require $pg_dir . "/includes/fn/return_exchange_order.php";
		$row = function ($id, $made) { return array("id" => $id, "order_id" => 5, "refunded_at" => ($id === 4) ? 9 : 0, "exchange_order_id" => $made, "items" => array()); };
		$told = function ($rows) { return array_map(function ($row) { return array($row["exchange_made"]["order_number"] ?? null, $row["exchange_settled"] ?? null); }, $rows); };
		$plan = null;
		$one = $told(pg_return_exchange_rows(array($row(1, 6)))); $first = $reads; $reads = 0;
		$out = array($told(pg_return_exchange_rows(array("a" => $row(1, 6), "b" => $row(2, 16), "c" => $row(3, 8), "d" => $row(4, 6), "e" => $row(5, 16), "f" => $row(1, 0)))), $reads === $first, $one);
		$pdo->exec("INSERT INTO orders (id, order_number, status, user_id, follows_order_id, follows_kind, total, return_paid) VALUES (26, \'1026\', \'complete\', 7, 5, \'exchange\', 0, 0)");
		$pdo->exec("INSERT INTO order_items VALUES (3, 5, 0, 0, 1, 0, NULL, 0)");
		$pdo->exec("INSERT INTO order_returns VALUES (6, 5, 0)");
		$pdo->exec("INSERT INTO order_return_items VALUES (6, 6, 3, 1)");
		$out[] = $told(pg_return_exchange_rows(array($row(6, 26), $row(1, 26))));
		$pdo->exec("UPDATE orders SET gift_card_short = 5000 WHERE id = 5");
		$out[] = $told(pg_return_exchange_rows(array($row(2, 16))));
		$reads = 0; pg_return_exchange_rows(array($row(1, 0))); $out[] = $reads;', array(
		array('a' => array('1006', true), 'b' => array('1016', false), 'c' => array(null, null), 'd' => array('1006', null), 'e' => array('1016', null), 'f' => array(null, null)),
		true,
		array(array('1006', true)),
		array(array('1026', true), array('1026', false)),
		array(array('1016', null)),
		0,
	), 'all of it paid, half of it, a cancelled exchange order, a refunded return, a set with a kept part (its plan is asked), and none; goods that cost nothing, and goods whose exchange order says no payment; and an order still short of a payment asks the plan');
}

function test_order_follow_names_returns_say_it_where_the_layout_has_a_place()
{
	$returns = array(array('id' => 7, 'exchange_html' => 'Exchanged with order <a href="/o?id=6">#6</a>.'), array('id' => 8));

	pg_assert_same(array(), pg_return_exchange_unplaced($returns, '{"text":"__return_exchange_html"}'));
	pg_assert_same(array('Return request #7: Exchanged with order <a href="/o?id=6">#6</a>.'), pg_return_exchange_unplaced($returns, '{}'), 'a layout saved before');
	pg_assert_same(array(), pg_return_exchange_unplaced(array(array('id' => 8)), '{}'));
}

function test_order_follow_names_every_door_asks_who_reads()
{
	$classic = file_get_contents(PG_FUNCTIONS_DIR . '/get_view_order_screen_content.php');
	$widget = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets.php');

	pg_assert_true(preg_match('~if \(pg_return_classic_visible\([^{]*\{\s*require_once\([^;]*order_follow_names\.php\'\);\s*\$output_order_state \.= pg_order_follow_buyer_html\(\$order_followed, \(int\) USER_ID\);~', $classic) === 1, 'the classic page, for the owner and never in an e-mail');
	pg_assert_true(preg_match('~if \(\$is_owner && empty\(\$sw_ctx\[\'email\'\]\)\) \{\s*require_once\([^;]*order_follow_names\.php\'\);\s*\$_ov_tree_told \.= pg_order_follow_buyer_html\(~', $widget) === 1, 'the widget, the same');
}
