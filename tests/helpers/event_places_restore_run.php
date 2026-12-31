<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs the real pg_order_event_places_cancelled() and
 * pg_order_event_places_restored() on the shop of event_places_shop.php and
 * prints what each story leaves as JSON after @@RESULT@@. Entry 1 has ten
 * places; order 1 is sold on its date 3. Each restore is asked before it runs
 * what it would take (pg_order_event_places_restore_preview()).
 *
 * Not a test file: tests/event_places_restore_test.php runs it as a process of its own.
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

define('CALENDARS', true);

require __DIR__ . '/event_places_shop.php';

class tickets
{
	public static $on = true;
	public static $mailed = array();
	public static $asked = array();
	public static $wrong = array();
}

function pg_event_tickets_on() { return tickets::$on; }
function pg_stock_notify_event_freed(array $dates) { tickets::$mailed = $dates; return 0; }
function pg_config_text_save($name, $value)
{
	db_q('DELETE FROM config_text WHERE name = ?', array($name));

	if ($value !== '') {
		db_q('INSERT INTO config_text (name, value) VALUES (?, ?)', array($name, $value));
	}

	return true;
}

take('event_tickets', array('pg_event_tickets_places_left', 'pg_event_ticket_unit_stands_sql'));
take('ecommerce', array('pg_order_event_places', 'pg_order_event_places_lines', 'pg_order_event_places_on', 'pg_order_event_places_move', 'pg_order_event_places_cancelled',
	'pg_order_event_places_restored', 'pg_order_event_places_ticketed_lines'));

// What the question before a restore says: the places asked and free, a date a row.
function asked($id)
{
	return array_map(function ($place) {
		return array($place['asked'], $place['free']);
	}, pg_order_event_places_restore_preview($id));
}

// Named as callbacks, and asked for with function_exists(), which look outside the namespace.
eval('function pg_reservation_spots_counted($event_id, $date) { return PgTicketMove\\pg_reservation_spots_counted($event_id, $date); }
	function pg_event_tickets_on() { return PgTicketMove\\pg_event_tickets_on(); }
	function pg_stock_notify_event_freed(array $dates) { return PgTicketMove\\pg_stock_notify_event_freed($dates); }');

// A fresh shop with order 1, its quantity on date 3.
function sold($on, $quantity = 2, $product = 1)
{
	shop();
	db::$con->exec('CREATE TABLE config_text (name TEXT, value TEXT)');
	tickets::$mailed = array();
	order(1, $on, $quantity, $product);
}

function order($id, $on, $quantity, $product = 1)
{
	line($id, $product, $quantity, 1, 3);

	if (!$on) {
		db_q('DELETE FROM event_tickets WHERE order_item_id = ?', array($id));
	}
}

function cancel($id, $on)
{
	tickets::$on = $on;
	db_q("UPDATE orders SET status = 'cancelled' WHERE id = ?", array($id));

	if ($on) {
		db_q("UPDATE event_tickets SET state = 'void' WHERE order_item_id = ?", array($id));
	}

	pg_order_event_places_cancelled($id);

	return left(1, 3);
}

function restore($id, $on)
{
	tickets::$on = $on;
	$before = (int) db_value('SELECT SUM(number_of_remaining_spots) FROM remaining_reservation_spots');
	tickets::$asked = asked($id);
	db_q("UPDATE orders SET status = 'complete' WHERE id = ?", array($id));
	$back = (int) db_value("SELECT COUNT(*) FROM event_tickets WHERE state = 'void' AND order_item_id = " . (int) $id);
	db_q("UPDATE event_tickets SET state = 'valid' WHERE order_item_id = ?", array($id));
	pg_order_event_places_restored($id, $back ? array($id => $back) : array());
	$took = $before - (int) db_value('SELECT SUM(number_of_remaining_spots) FROM remaining_reservation_spots');
	$said = array_sum(array_map('min', tickets::$asked));

	if ($said !== $took) {
		tickets::$wrong[] = array($said, $took);
	}

	return left(1, 3);
}

function got($id) { return (int) db_value('SELECT places_taken FROM order_items WHERE id = ' . (int) $id); }
function notes() { return (int) db_value('SELECT COUNT(*) FROM config_text'); }

$out = array('switches' => array());

foreach (array(1, 0) as $sale) {
	foreach (array(1, 0) as $cancel) {
		foreach (array(1, 0) as $restore) {
			sold((bool) $sale);
			$left = array(left(1, 3));

			for ($round = 0; $round < 2; $round++) {
				$left[] = cancel(1, (bool) $cancel);
				$left[] = restore(1, (bool) $restore);
			}

			$out['switches'][$sale . $cancel . $restore] = array($left, got(1), notes());
		}
	}
}

// Three sold without tickets, one of them refunded and its place on sale again.
sold(false, 3);
db::$refunded = array(1 => 1);
pg_reservation_spots_write(1, 3, 'give', 1, 0);
$out['refund'] = array(left(1, 3), cancel(1, true), restore(1, true), cancel(1, true), restore(1, true), got(1));

// Two families of four, sold without tickets.
sold(false, 2, 2);
$out['family'] = array(left(1, 3), cancel(1, true), restore(1, true), got(1));

// The date fills up while the order is cancelled: the restore gets what is left.
sold(false, 2);
$out['taken meanwhile'] = array(cancel(1, true));
order(2, true, 9);
$out['taken meanwhile'][] = restore(1, true);
$out['taken meanwhile'][] = got(1);

// Cancelled before the note was kept, beside an order that stands.
foreach (array('gave' => true, 'kept' => false) as $name => $on) {
	sold(false, 2);
	order(2, false, 1);
	$out['older ' . $name] = array(cancel(1, $on));
	db::$con->exec('DELETE FROM config_text');
	$out['older ' . $name][] = restore(1, true);
}

sold(true, 2);
$out['older ticket'] = array(cancel(1, true));
db::$con->exec('DELETE FROM config_text');
$out['older ticket'][] = restore(1, true);

// A count that was too high stops at the event's places and says so.
sold(false, 2);
db::$con->exec('UPDATE remaining_reservation_spots SET number_of_remaining_spots = 9');
db::$log = array();
$out['above'] = array(cancel(1, true), tickets::$mailed, db::$log, restore(1, true));
sold(false, 2);
db::$con->exec('UPDATE remaining_reservation_spots SET number_of_remaining_spots = 10');
$out['full'] = array(cancel(1, true), tickets::$mailed);
sold(false, 2);
db::$con->exec('UPDATE remaining_reservation_spots SET number_of_remaining_spots = 15');
$out['typed higher'] = cancel(1, true);
sold(false, 2);
db::$log = array();
$out['quiet'] = array(cancel(1, true), tickets::$mailed, db::$log);

// A family of four, restored with one place free and with four.
foreach (array(9, 6) as $others) {
	sold(true, 1, 2);
	cancel(1, true);
	order(2, true, $others);
	restore(1, true);
	$out['question'][] = tickets::$asked;
}

// Two lines of one order on one date are one figure, another date its own.
sold(true, 1, 2);
line(2, 1, 2, 1, 3);
line(3, 1, 2, 1, 4);
db_q('UPDATE order_items SET order_id = 1');
db_q('UPDATE event_tickets SET order_id = 1');
cancel(1, true);
order(4, true, 7);
$out['question dates'] = array_map(function ($place) {
	return array($place['event_id'], $place['date'], $place['asked'], $place['free']);
}, pg_order_event_places_restore_preview(1));

// Several rows of a date count as the restore reads them.
sold(true, 1, 2);
cancel(1, true);
order(2, true, 8);
db_q('INSERT INTO remaining_reservation_spots VALUES (1, 3, 5)');
$out['question rows'] = asked(1);

// Nothing to take: tickets off, or a cancel that kept the places.
sold(true, 2);
cancel(1, true);
tickets::$on = false;
$out['question none'] = array(asked(1));
sold(true, 2);
cancel(1, false);
tickets::$on = true;
$out['question none'][] = asked(1);
$out['question wrong'] = tickets::$wrong;

echo '@@RESULT@@' . json_encode($out);
