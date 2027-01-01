<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A shop with events in an SQLite database held in memory, for the scripts
 * that run the real move of a ticket (event_ticket_move_run.php) and the real
 * dates of a counter sale (counter_sale_event_run.php) with the real write
 * path of the places and the real ticket kinds. The day is 1 March 2030;
 * entry 1 is daily with ten places, entry 2 with four.
 *
 * Not a test file. The files are read into a namespace where the stand-ins
 * below take the place of the database helpers.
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

error_reporting(E_ALL);
ini_set('display_errors', '1');
date_default_timezone_set('UTC');

define('PG_FUNCTIONS_DIR', dirname(__DIR__, 2) . '/pinegrap');
define('DB_DATABASE', 'shop');
define('PG_CHECK_IN_EVENTS_PART', 200);

require __DIR__ . '/sqlite.php';

class db
{
	public static $con = null;
	public static $locks = array();
	public static $busy = false;
	public static $on_lock = null;
	public static $audit = array();
	public static $log = array();
	public static $refunded = array();
}

function db_q($sql, array $params = array())
{
	$statement = db::$con->prepare(str_replace(array(' FOR UPDATE', 'START TRANSACTION', 'GREATEST(', ' AS SIGNED)'), array('', 'BEGIN', 'MAX(', ' AS INTEGER)'), $sql));
	$statement->execute($params);

	return $statement;
}
function db_items($sql) { return db_q($sql)->fetchAll(\PDO::FETCH_ASSOC); }
function db_item($sql) { return db_q($sql)->fetch(\PDO::FETCH_ASSOC) ?: null; }
function db_values($sql) { return db_q($sql)->fetchAll(\PDO::FETCH_COLUMN); }
function db_value($sql)
{
	if (preg_match("/^SELECT (GET|RELEASE)_LOCK\\('(\\w+)'/", $sql, $found)) {
		db::$locks[$found[2]] = (db::$locks[$found[2]] ?? 0) + (($found[1] === 'GET') ? 1 : -1);

		// What another request stored before this one got its turn.
		if (db::$on_lock) {
			$other = db::$on_lock;
			db::$on_lock = null;
			$other();
		}

		return db::$busy ? 0 : 1;
	}

	$value = db_q($sql)->fetchColumn();

	return ($value === false) ? null : $value;
}
function mysqli_fetch_assoc($result) { return $result->fetch(\PDO::FETCH_ASSOC) ?: null; }
function log_activity($text, $user = '') { db::$log[] = $text; }
function pg_log_lang($text) { return $text['vars']; }
function pg_audit($action, $type, $id, array $before, array $after, $label) { db::$audit[] = array($action, (int) $id, $after['places'], (string) $after['order_number']); return true; }
function pg_schema_has($table, $column = '') { return true; }
function pg_returns_ready() { return true; }
function pg_event_tickets_ready() { return true; }
function pg_event_ticket_checkins_ready() { return true; }
function pg_order_item_active_sql() { return ' AND (order_items.saved_for_later = 0)'; }
function pg_order_line_name_sql() { return 'order_items.product_name'; }
function pg_stock_web_sql($table) { return '0'; }
function pg_event_tickets_refunded_units($order_id) { return db::$refunded; }
function pg_page_cache_places_written($event_id, $date, $before) { return false; }
function pg_check_in_rows($sql, array $params) { return db_q($sql, $params)->fetchAll(\PDO::FETCH_ASSOC); }
function pg_check_in_day_allowed(array $user, array $ids) { return array_values(array_diff($ids, $user['closed'] ?? array())); }
function pg_check_in_allowed($event_id, array $user, $access) { return !in_array((int) $event_id, $user['closed'], true); }

// Reads a file, or some functions of it, into this namespace.
function take($path, array $names = array())
{
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/' . $path . '.php'));

	if (!$names) {
		eval('namespace PgTicketMove; ' . preg_replace(array('/^<\?php/', '/^\s*require_once.*$/m', "/^\\s*define\\('DB_.*$/m"), '', $source));
	}

	$code = '';

	foreach ($names as $name) {
		if (!preg_match('/^function ' . $name . '\(.*?^\}/ms', $source, $found)) {
			throw new \Exception('Not found: ' . $name);
		}

		$code .= "\n" . $found[0];
	}

	if ($code !== '') {
		eval('namespace PgTicketMove; ' . str_replace("'pg_check_in_rows'", "'PgTicketMove\\pg_check_in_rows'", $code));
	}
}

take('calendar', array('pg_calendar_occurrence_window', 'pg_calendar_occurrence_date', 'pg_calendar_event_place'));
take('calendar_event_notice', array('pg_calendar_event_notice_windows'));
take('stock_notify', array('pg_stock_notify_event_date', 'pg_stock_notify_event_shared'));
take('event_check_in', array('pg_check_in_events_read'));
take('seo', array('pg_text_without_tags'));
take('reservation_spots');
take('event_ticket_kinds');
take('event_ticket_move');

// The shop: adult (1) takes a place, family (2) four of entry 1 and three of
// entry 2, a lecture (3) is sold by entry 4 alone. Entry 5 is not published.
function shop()
{
	pg_event_ticket_kinds_cache(true);
	db::$locks = array();
	db::$busy = false;
	db::$on_lock = null;
	db::$log = array();
	db::$refunded = array();
	db::$con = \pg_test_sqlite(array('UNIX_TIMESTAMP' => 'time', 'IF' => function ($if, $then, $else) { return $if ? $then : $else; }));

	foreach (array(
		'calendar_events (id INT, name TEXT, location TEXT, published INT, product_id INT, all_day INT, start_time TEXT, end_time TEXT, recurrence INT, recurrence_number INT, separate_reservations INT, recurrence_type TEXT,
			recurrence_month_type TEXT, reservations INT, limit_reservations INT, number_of_initial_spots INT, recurrence_day_sun INT DEFAULT 1, recurrence_day_mon INT DEFAULT 1, recurrence_day_tue INT DEFAULT 1,
			recurrence_day_wed INT DEFAULT 1, recurrence_day_thu INT DEFAULT 1, recurrence_day_fri INT DEFAULT 1, recurrence_day_sat INT DEFAULT 1)',
		'calendar_event_products (id INTEGER PRIMARY KEY, calendar_event_id INT, product_id INT, places INT, sort_order INT DEFAULT 1, max_per_date INT DEFAULT 0)',
		'calendar_event_exceptions (calendar_event_id INT, recurrence_number INT)',
		'calendar_events_calendar_event_locations_xref (calendar_event_id INT, calendar_event_location_id INT)',
		'calendar_event_locations (id INT, name TEXT)',
		'products (id INT, enabled INT, recycled INT, inventory INT DEFAULT 0, backorder INT DEFAULT 0, out_of_stock_message TEXT)',
		'remaining_reservation_spots (calendar_event_id INT, recurrence_number INT, number_of_remaining_spots INT)',
		'orders (id INT, order_number INT, status TEXT, contact_id INT, order_date INT DEFAULT 0)',
		'order_items (id INT, order_id INT, product_id INT, product_name TEXT, quantity INT, price INT, tax_total INT, calendar_event_id INT, recurrence_number INT, places_taken INT, piece_places INT, saved_for_later INT DEFAULT 0)',
		'event_tickets (id INTEGER PRIMARY KEY, order_id INT, order_item_id INT, unit INT, calendar_event_id INT, recurrence_number INT, state TEXT, code_hash TEXT)',
		'event_ticket_checkins (ticket_id INT, recurrence_number INT)',
		'order_refunds (order_id INT, refund_type TEXT, notes TEXT)',
		'order_returns (id INT, refunded_at INT)',
		'order_return_items (return_id INT, order_item_id INT, quantity INT)') as $table) {
		db::$con->exec('CREATE TABLE ' . $table);
	}

	db::$con->exec('INSERT INTO products (id, enabled, recycled) VALUES (1, 1, 0), (2, 1, 0), (3, 1, 0)');

	foreach (array(array(1, 1, 1, '10:00', 10, 1), array(2, 1, 1, '14:00', 4, 1), array(3, 1, 1, '18:00', 10, 0), array(4, 1, 3, '20:00', 10, 1), array(5, 0, 1, '16:00', 10, 1)) as $e) {
		db_q("INSERT INTO calendar_events (id, name, location, published, product_id, all_day, start_time, end_time, recurrence, recurrence_number, separate_reservations, recurrence_type, recurrence_month_type, reservations, limit_reservations, number_of_initial_spots)
			VALUES (?, ?, '', ?, ?, 0, ?, ?, 1, 20, ?, 'day', 'day_of_the_month', 1, 1, ?)", array($e[0], 'Entry ' . $e[0], $e[1], $e[2], '2030-03-01 ' . $e[3] . ':00', '2030-03-01 ' . $e[3] . ':30', $e[5], $e[4]));
	}

	db::$con->exec('INSERT INTO calendar_event_products (calendar_event_id, product_id, places, max_per_date) VALUES (1, 1, 1, 0), (1, 2, 4, 0), (2, 1, 1, 2), (2, 2, 3, 0)');
	db::$con->exec('INSERT INTO calendar_event_exceptions VALUES (1, 5)');
}

// A placed order's line with its tickets and places.
function line($id, $product, $quantity, $event, $date, $status = 'complete')
{
	db_q('INSERT INTO orders (id, order_number, status, contact_id) VALUES (?, ?, ?, 0)', array($id, 1000 + $id, $status));
	db_q("INSERT INTO order_items (id, order_id, product_id, product_name, quantity, price, tax_total, calendar_event_id, recurrence_number) VALUES (?, ?, ?, 'P', ?, 1500, 101, ?, ?)", array($id, $id, $product, $quantity, $event, $date));
	$initial = (int) db_value('SELECT number_of_initial_spots FROM calendar_events WHERE id = ' . (int) $event);
	$piece = pg_event_ticket_piece_places($event, $product);
	pg_reservation_spots_write($event, $date, 'take', $quantity * $piece, $initial, $had, $id, 0, $piece);

	for ($unit = 1; $unit <= $quantity; $unit++) {
		db_q("INSERT INTO event_tickets (order_id, order_item_id, unit, calendar_event_id, recurrence_number, state, code_hash) VALUES (?, ?, ?, ?, ?, 'valid', ?)", array($id, $id, $unit, $event, $date, $id . ':' . $unit));
	}
}

function left($event, $date)
{
	$left = db_value('SELECT number_of_remaining_spots FROM remaining_reservation_spots WHERE calendar_event_id = ' . (int) $event . ' AND recurrence_number = ' . (int) $date);

	return ($left === null) ? null : (int) $left;
}

function move($id, array $from, array $to, array $closed = array())
{
	$moved = pg_event_ticket_move_write($id, $from, $to, array('closed' => $closed), strtotime('2030-03-01 08:00:00'));

	return array($moved['refusal'], $moved['freed'], array_sum(db::$locks));
}
