<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs the dates of a counter sale (includes/fn/counter_sale_event.php) on the
 * shop of event_places_shop.php and prints what each story leaves as JSON
 * after @@RESULT@@.
 *
 * Not a test file: tests/counter_sale_event_test.php runs it as a process of its own.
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

require __DIR__ . '/event_places_shop.php';

const NOW = 1898582400;

// Product 9 is sold without a date too.
function pg_event_ticket_sold_by(array $ids) { return array_intersect_key(array(1 => array('event_id' => 1, 'only' => true), 2 => array('event_id' => 1, 'only' => true), 9 => array('event_id' => 1, 'only' => false)), array_flip($ids)); }
function lang($value)
{
	if (!empty($value['if_known'])) {
		return null;
	}

	$text = is_array($value) ? $value['string'] : $value;

	foreach (is_array($value) ? $value['vars'] : array() as $index => $var) {
		$text = str_replace('{var:' . ($index + 1) . '}', (string) $var, $text);
	}

	return $text;
}
function time() { return NOW; }
function h($text) { return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8'); }
function pg_calendar_event_notice_time_format() { return 'H:i'; }
function pg_calendar_event_notice_line($name) { return (string) $name; }
function pg_sw_default_date_format($type) { return 'Y-m-d'; }
function pg_format_number($number, $decimals) { return number_format($number, $decimals); }
function get_absolute_time(array $properties) { return date('Y-m-d', $properties['timestamp']); }
function local_sale_order_id() { return 7; }
function local_sale_product_label($row) { return $row['product_name']; }
function local_sale_ok($message = '', $extra = array()) { return array('ok' => true, 'message' => $message); }
function local_sale_fail($message, $extra = array()) { return array('ok' => false, 'message' => $message); }

take('event_ticket_move_html', array('pg_event_ticket_move_date', 'pg_event_ticket_move_from', 'pg_event_ticket_move_dates_html'));
take('counter_sale_event');

function row($id, $product, $quantity, $event = 0, $date = 0)
{
	return array('id' => $id, 'product_id' => $product, 'product_name' => 'P', 'quantity' => $quantity, 'calendar_event_id' => $event, 'recurrence_number' => $date);
}

function cart(array $rows)
{
	shop();
	db::$con->exec('ALTER TABLE order_items ADD COLUMN added_by_offer INT DEFAULT 0');
	db::$con->exec("INSERT INTO orders (id, order_number, status, contact_id) VALUES (7, 0, 'incomplete', 0)");
	db::$con->exec('INSERT INTO calendar_event_products (calendar_event_id, product_id, places) VALUES (1, 9, 1)');

	foreach ($rows as $row) {
		db_q("INSERT INTO order_items (id, order_id, product_id, product_name, quantity, calendar_event_id, recurrence_number) VALUES (?, 7, ?, ?, ?, ?, ?)", array_values($row));
	}
}

function rows()
{
	return array_map(function ($row) { return array_map('strval', array_values($row)); }, db_items('SELECT id, quantity, calendar_event_id, recurrence_number FROM order_items WHERE order_id = 7 ORDER BY id'));
}

function set($id, $value)
{
	$set = pg_counter_event_set($id, $value);

	return array($set['ok'], $set['message']);
}

$out = array();
$errors = function (array $lines, $complete = true) { return (object) pg_counter_event_errors($lines, $complete, NOW); };

shop();
$out['undated'] = $errors(array(row(5, 1, 2), row(6, 9, 1)));
$out['undated while adding'] = $errors(array(row(5, 1, 2)), false);
$out['no event in the row'] = $errors(array(array('id' => 5, 'product_id' => 1, 'quantity' => 1)));
$out['fits'] = $errors(array(row(1, 1, 6, 1, 3), row(2, 2, 1, 1, 3)));
$out['one too many'] = $errors(array(row(1, 1, 7, 1, 3), row(2, 2, 1, 1, 3)));
$out['some'] = $errors(array(row(1, 1, 11, 1, 3)));
$out['most a date'] = $errors(array(row(1, 1, 3, 2, 3)));

foreach (array('removed' => array(1, 5), 'past the series' => array(1, 21), 'not published' => array(5, 3), 'not sold there' => array(4, 3), 'over' => array(1, 0)) as $story => $date) {
	$out['gone'][$story] = (object) pg_counter_event_errors(array(row(1, 1, 1, $date[0], $date[1])), true, ($story === 'over') ? strtotime('2030-03-01 11:00:00') : NOW);
}

db::$con->exec('UPDATE calendar_event_products SET places = 0 WHERE calendar_event_id = 1 AND product_id = 2');
$out['alone'] = $errors(array(row(1, 2, 1, 1, 3), row(2, 1, 1, 1, 4)));
$out['alone while adding'] = $errors(array(row(1, 2, 1, 1, 3)), false);

cart(array(row(1, 1, 3, 1, 3), row(2, 1, 2)));
$out['joined'] = array(set(2, '1-3')[0], rows());
$out['no date for a ticket'] = set(2, '');
$out['raised'] = pg_counter_event_quantity_error(7, 2, 11);

cart(array(row(1, 9, 1, 1, 3)));
$out['without a date'] = array(set(1, '')[0], rows());
$out['raised without a date'] = pg_counter_event_quantity_error(7, 1, 500);

cart(array(row(1, 1, 1, 1, 3), row(2, 9, 10, 1, 4)));
$out['refused'] = array_merge(set(1, '1-4'), array(rows()));

// The window's own list, date => what it says of the places and whether it
// can be picked, beside a family of four and adults on date 4.
$window = function ($adults, $wanted) {
	cart(array(row(1, 2, 1, 1, 4), row(2, 1, $adults, 1, 4), row(3, 1, $wanted)));
	$html = pg_counter_event_window(3, '', '')['html'];
	$said = array();

	foreach (array('1-3', '1-4') as $date) {
		preg_match('/<li class="pg-list-row pg-dc-row"><input[^>]*value="' . $date . '"([^>]*)>.*?<span class="pg-text-2[^>]*>([^<]*)</s', $html, $found);
		$said[] = array($found[2] ?? '', strpos($found[1] ?? '', 'disabled') === false);
	}

	return array($said, set(3, '1-4'));
};
$out['window with room'] = $window(3, 1);
$out['window without enough'] = $window(4, 3);
$out['window of a full date'] = $window(6, 1);

$lines = array(row(1, 1, 1, 1, 4), row(2, 2, 1, 1, 4), row(3, 1, 1, 2, 3), row(4, 1, 1));
db::$locks = array();
$held = pg_counter_event_lock($lines);
$count = count(array_filter(db::$locks));
pg_counter_event_unlock($held);
$out['locks'] = array($count, array_sum(db::$locks));

// The second lock is held by somebody else.
db::$locks = array();
db::$on_lock = function () { db::$on_lock = function () { db::$busy = true; }; };
$held = pg_counter_event_lock($lines);
$out['busy'] = array($held, count(array_filter(db::$locks)) - 1);

echo '@@RESULT@@' . json_encode($out);
