<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs the real pg_event_ticket_fewer_write() on the shop of
 * event_places_shop.php and prints what each story leaves as JSON after
 * @@RESULT@@. An order is placed with the functions the checkout takes its
 * tax with, so that a smaller one can be held against one placed small.
 *
 * Not a test file: tests/event_ticket_fewer_test.php runs it as a process of its own.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

namespace PgTicketMove;

if (PHP_SAPI !== 'cli') {
	exit;
}

define('PG_CHECK_IN_LIST_PAGE', 50);

require __DIR__ . '/event_places_shop.php';

class orders
{
	public static $locks = array();
	public static $busy = '';
	public static $held = array();
	public static $facts = array();
}

function lock($name, $take)
{
	if ($take && (orders::$busy === $name)) {
		return false;
	}

	orders::$held[] = ($take ? '+' : '-') . $name;

	return true;
}
function pg_order_cancel_lock($id) { return lock('cancel', true); }
function pg_order_cancel_unlock($id) { lock('cancel', false); }
function pg_order_ship_mark_lock($id) { return lock('order', true); }
function pg_order_ship_mark_unlock($id) { lock('order', false); }
function pg_payment_order_lock($id, $wait) { return lock('payment', true); }
function pg_payment_order_unlock($id) { lock('payment', false); }
function pg_order_tax_edit_document($order) { return !empty(orders::$facts['document']); }
function pg_order_send_again_marketplace($id) { return false; }
function pg_order_has_return($id) { return false; }
function pg_order_erp_received($id) { return orders::$facts['received'] ?? 0; }
function pg_order_cancel_received($order) { return null; }
function pg_order_charges_settle_rates() { return false; }
function pg_order_card_uncharged($order) { return false; }
function pg_transfer_payment_unknown($order) { return false; }
function pg_order_money_step($id) { return 1; }
function pg_order_made_forms_count($id) { return 0; }
function pg_order_line_title_sql() { return "''"; }
function pg_check_in_payment_columns_sql() { return '0 AS awaits'; }
function pg_check_in_search_where($text) { return array('sql' => '(orders.order_number = ?)', 'params' => array((int) $text)); }
function pg_check_in_series_overlay(array $tickets, $pick) { return $tickets; }
function pg_check_in_with_names(array $tickets) { return $tickets; }

foreach (array(
	'tax_inside'        => array(),
	'event_ticket_only' => array('pg_event_ticket_nothing_else_sql'),
	'order_status'      => array('pg_order_touch_sql'),
	'ecommerce'         => array('pg_order_line_taxes', 'pg_order_awaiting_payment', 'pg_order_payment_not_arrived', 'pg_order_gift_card_short_waits',
		'pg_order_pending_payment_methods', 'pg_order_pending_card_transaction_prefix', 'pg_order_payment_may_pend', 'pg_order_payment_pending',
		'pg_tax_by_rate', 'pg_tax_spread', 'pg_tax_apply_rate', 'pg_multiply_units', 'pg_decimal_units'),
	'tax_parts'         => array('pg_order_tax_parts', 'pg_orders_tax_parts', 'pg_tax_parts_split', 'pg_tax_parts_spread', 'pg_tax_parts_units', 'pg_tax_parts_rate_text'),
	'event_tickets'     => array('pg_event_ticket_unit_stands_sql', 'pg_event_tickets_order_restored', 'pg_event_tickets_line_read'),
	'event_ticket_fewer' => array(),
	'event_tickets_page' => array('pg_event_tickets_page_rows'),
	'event_check_in'    => array('pg_check_in_pick_where', 'pg_check_in_ticket_find'),
	'event_check_in_list' => array('pg_check_in_list_show', 'pg_check_in_list_sql'),
) as $file => $names) {
	take($file, $names);
}

// The columns the door reads a ticket with, as its file defines them.
preg_match("/^define\\('PG_CHECK_IN_TICKET_COLUMNS'.*?\\);$/ms", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/event_check_in.php'), $columns);
eval('namespace PgTicketMove; ' . $columns[0]);

// Named as a callback, which is looked up outside the namespace.
eval('function pg_tax_parts_units($rate) { return PgTicketMove\\pg_tax_parts_units($rate); }');

// An order as the checkout leaves it: lines of price, quantity and rate, the
// first one the reservation.
function place($id, array $lines, $include = 0, $event = 1, $product = 1)
{
	line($id, $product, $lines[0][1], $event, 3);

	foreach (array('orders' => array('subtotal INT DEFAULT 0', 'tax INT DEFAULT 0', 'total INT DEFAULT 0', 'shipping INT DEFAULT 0', 'payment_method TEXT', "transaction_id TEXT DEFAULT ''", 'paid_at INT DEFAULT 0', "type TEXT DEFAULT 'online'",
			'prices_include_tax INT DEFAULT 0', 'last_modified_timestamp INT DEFAULT 0'),
		'order_items' => array('tax_rate TEXT', 'ship_to_id INT DEFAULT 0'),
		'products' => array('shippable INT DEFAULT 0', 'gift_card INT DEFAULT 0', 'selection_type TEXT DEFAULT \'\'', 'recurring INT DEFAULT 0', 'membership_renewal INT DEFAULT 0', 'grant_private_access INT DEFAULT 0', 'bundle INT DEFAULT 0'),
		'event_tickets' => array('order_id INT', 'used_at INT DEFAULT 0', 'voided_at INT DEFAULT 0')) as $table => $columns) {
		$has = array_column(db_items("PRAGMA table_info(" . $table . ")"), 'name');

		foreach ($columns as $column) {
			if (!in_array(explode(' ', $column)[0], $has, true)) {
				db::$con->exec('ALTER TABLE ' . $table . ' ADD COLUMN ' . $column);
			}
		}
	}

	foreach (array('commissions (order_id INT)', 'forms (made_by_order_item_id INT)', 'order_tax_parts (id INTEGER PRIMARY KEY, order_id INT, order_item_id INT, name TEXT, rate TEXT, amount INT, position INT)') as $table) {
		db::$con->exec('CREATE TABLE IF NOT EXISTS ' . $table);
	}

	$has = array_column(db_items('PRAGMA table_info(order_returns)'), 'name');

	if (!in_array('order_id', $has, true)) {
		db::$con->exec('ALTER TABLE order_returns ADD COLUMN order_id INT');
	}

	$taxed = array();

	foreach ($lines as $index => $line) {
		$item = $id + $index;

		if ($index > 0) {
			db_q("INSERT INTO order_items (id, order_id, product_id, product_name, quantity, calendar_event_id, recurrence_number) VALUES (?, ?, 9, 'Other', ?, 0, 0)", array($item, $id, $line[1]));
		}

		db_q('UPDATE order_items SET price = ?, tax_rate = ? WHERE id = ?', array($line[0], $line[2], $item));
		$taxed[$item] = array('amount' => $line[0] * $line[1], 'rate' => (float) $line[2]);
	}

	$taxes = pg_order_line_taxes($taxed, 1, $include);

	foreach ($taxes as $item => $tax) {
		db_q('UPDATE order_items SET tax_total = ? WHERE id = ?', array($tax, $item));
	}

	$subtotal = array_sum(array_column($taxed, 'amount'));
	db_q("UPDATE orders SET payment_method = 'Offline Payment', prices_include_tax = ?, shipping = 500, subtotal = ?, tax = ?, total = ? WHERE id = ?",
		array($include, $subtotal, array_sum($taxes), $subtotal + ($include ? 0 : array_sum($taxes)) + 500, $id));
	db_q('UPDATE event_tickets SET order_id = order_item_id WHERE order_item_id = ?', array($id));
	orders::$held = array();
	orders::$busy = '';
	orders::$facts = array();
}

function amounts($id)
{
	return array_map('intval', array_merge(array_values(db_item('SELECT subtotal, tax, total FROM orders WHERE id = ' . (int) $id)),
		db_values('SELECT tax_total FROM order_items WHERE order_id = ' . (int) $id . ' ORDER BY id')));
}

function fewer($id, $was, $keep, $total = null)
{
	$total = ($total === null) ? (int) db_value('SELECT total FROM orders WHERE id = ' . (int) $id) : $total;
	$done = pg_event_ticket_fewer_write($id, $was, $total, $keep);

	return array($done['refusal'], $done['freed']);
}

// What a refused change must leave alone.
function standing($id)
{
	return array(amounts($id)[2], (int) db_value('SELECT quantity FROM order_items WHERE id = ' . (int) $id), left(1, 3), db_values("SELECT DISTINCT state FROM event_tickets"));
}

$out = array();

// Each basket is made smaller and held against the same one placed small.
$out['same'] = array();
$baskets = array(
	'one line'           => array(array(array(1500, 5, '20.000')), 0),
	'tax inside'         => array(array(array(1999, 5, '10.000')), 1),
	'one rate together'  => array(array(array(333, 5, '18.000'), array(777, 1, '18.000')), 0),
	'spread'             => array(array(array(101, 5, '18.000'), array(102, 1, '18.000')), 0),
	'two rates'          => array(array(array(1255, 5, '10.000'), array(1999, 3, '20.000')), 0),
	'two rates inside'   => array(array(array(1255, 5, '1.000'), array(1999, 3, '20.000')), 1),
	'no tax'             => array(array(array(1255, 5, '0.000')), 0),
);

foreach ($baskets as $name => $basket) {
	foreach (array(4, 3, 2, 1) as $keep) {
		shop();
		place(1, $basket[0], $basket[1]);
		$done = fewer(1, 5, $keep);
		$got = amounts(1);
		$small = $basket[0];
		$small[0][1] = $keep;
		shop();
		place(1, $small, $basket[1]);
		$out['same'][] = array($name . ' ' . $keep, $done[0], $got, amounts(1));
	}
}

shop();
place(1, array(array(1500, 5, '20.000'), array(1000, 1, '20.000')));
db::$con->exec("INSERT INTO order_tax_parts (order_id, order_item_id, name, rate, amount, position) VALUES (1, 1, 'State', '15.000', 1125, 0), (1, 1, 'City', '5.000', 375, 1), (1, 2, 'State', '15.000', 150, 0), (1, 2, 'City', '5.000', 50, 1)");
$out['smaller'] = array(fewer(1, 5, 2), amounts(1), array_map('intval', array_values(db_item('SELECT quantity, places_taken FROM order_items WHERE id = 1'))), left(1, 3),
	db_values("SELECT unit || ' ' || state FROM event_tickets ORDER BY unit"), orders::$held, array_sum(db::$locks),
	array_map('intval', db_values('SELECT amount FROM order_tax_parts ORDER BY id')));
// Only tried: judged as the real one, nothing kept.
$tried = pg_event_ticket_fewer_write(1, 2, 5300, 1, true);
$out['tried'] = array($tried['refusal'], $tried['amounts']['total'], amounts(1)[2], left(1, 3), db_values("SELECT unit || ' ' || state FROM event_tickets ORDER BY unit"), pg_event_ticket_fewer_write(1, 2, 5300, 2, true)['refusal']);
// A press sent twice: the second person saw five tickets.
$out['twice'] = array(fewer(1, 5, 2), left(1, 3), amounts(1)[2]);
$out['again'] = array(fewer(1, 2, 1), left(1, 3), pg_reservation_spots_recount(1, 3, 10));
// A cancel voids the rest and a restore brings back what the line still has.
db::$con->exec("UPDATE event_tickets SET state = 'void'");
pg_event_tickets_order_restored(1, function ($sql, $params) { return db_q($sql, $params)->rowCount(); });
$out['restored'] = db_values("SELECT unit || ' ' || state FROM event_tickets ORDER BY unit");
$out['line read'] = count(pg_event_tickets_line_read(1, 1));

shop();
place(1, array(array(6000, 2, '20.000')), 0, 1, 2);
$out['family'] = array(left(1, 3), fewer(1, 2, 1), left(1, 3), (int) db_value('SELECT places_taken FROM order_items'));

shop();
place(1, array(array(1500, 5, '20.000')));
$out['count'] = array(fewer(1, 5, 0)[0], fewer(1, 5, 5)[0], fewer(1, 5, 6)[0], fewer(1, 5, -1)[0], fewer(1, 5, 3, 1)[0], fewer(9, 5, 3, 1)[0], standing(1));

foreach (array('cancel', 'order', 'payment') as $lock) {
	orders::$held = array();
	orders::$busy = $lock;
	$out['busy ' . $lock] = array(fewer(1, 5, 3)[0], orders::$held, standing(1));
}

orders::$busy = '';
db::$busy = true;
$out['busy date'] = array(fewer(1, 5, 3)[0], standing(1));

// What another request stores while this one waits for its turn.
foreach (array(
	'paid'      => "UPDATE orders SET paid_at = 5",
	'started'   => "UPDATE orders SET payment_method = 'PayPal Checkout', transaction_id = 'X'",
	'cancelled' => "UPDATE orders SET status = 'cancelled'",
	'smaller'   => "UPDATE order_items SET quantity = 4",
	'moved'     => "UPDATE order_items SET recurrence_number = 4",
	'let in'    => "UPDATE event_tickets SET state = 'used', used_at = 5 WHERE unit = 1",
) as $name => $sql) {
	shop();
	place(1, array(array(1500, 5, '20.000')));
	db::$on_lock = function () use ($sql) { db::$con->exec($sql); };
	$out['meanwhile'][$name] = array(fewer(1, 5, 3)[0], amounts(1)[2], left(1, 3));
}

foreach (array('received' => array('received' => 100), 'invoiced' => array('document' => true)) as $name => $facts) {
	shop();
	place(1, array(array(1500, 5, '20.000')));
	$on = function () use ($facts) { orders::$facts = $facts; };
	db::$on_lock = $on;
	$out['meanwhile'][$name] = array(fewer(1, 5, 3)[0], amounts(1)[2], left(1, 3));
}

// Two lines of three tickets on one date: one made smaller to a single ticket,
// one whose second ticket a refunded return took. What the door's list and its
// search, a scan and the buyer's page read of them.
function tickets_read()
{
	$pick = array('kind' => 'event', 'event_id' => 1, 'recurrence_number' => 3, 'product_id' => 0);
	$read = array();

	foreach (array('list' => '', 'search 1' => '1001', 'search 2' => '1002') as $name => $q) {
		$list = pg_check_in_list_sql($pick, array('q' => $q));
		$read[$name] = pg_check_in_rows($list['sql'], $list['params']);
	}

	return $read + array('scan' => pg_check_in_ticket_find('code_hash', '1:3'), 'page 1' => pg_event_tickets_page_rows(1), 'page 2' => pg_event_tickets_page_rows(2));
}

shop();
place(1, array(array(1500, 3, '20.000')));
place(2, array(array(1500, 3, '20.000')));

foreach (array('billing_first_name', 'billing_last_name', 'billing_country') as $column) {
	db::$con->exec('ALTER TABLE orders ADD COLUMN ' . $column . " TEXT DEFAULT 'A'");
}

db::$con->exec("ALTER TABLE event_tickets ADD COLUMN code_salt TEXT DEFAULT 'S'");
db::$con->exec('ALTER TABLE event_tickets ADD COLUMN product_id INT DEFAULT 1');
db::$con->exec('ALTER TABLE event_tickets ADD COLUMN used_by INT DEFAULT 0');
db::$con->exec('CREATE TABLE user (user_id INT, user_username TEXT)');
fewer(1, 3, 1);
db::$con->exec("UPDATE event_tickets SET state = 'void' WHERE (order_item_id = 2) AND (unit = 2)");
$out['tickets'] = tickets_read();
db::$con->exec("UPDATE orders SET status = 'cancelled' WHERE id = 1");
db::$con->exec("UPDATE event_tickets SET state = 'void' WHERE order_id = 1");
$out['tickets cancelled'] = tickets_read();
db::$con->exec("UPDATE orders SET status = 'complete' WHERE id = 1");
pg_event_tickets_order_restored(1, function ($sql, $params) { return db_q($sql, $params)->rowCount(); });
$out['tickets restored'] = tickets_read();

echo '@@RESULT@@' . json_encode($out);
