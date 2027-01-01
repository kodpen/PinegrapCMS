<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs the real writes of an event's places on the shop of
 * event_places_shop.php after Edit Event made the event smaller or larger or
 * switched its limit off and on, and after an order was deleted, and prints
 * what each story leaves as JSON after @@RESULT@@. Entry 1 has ten places on
 * each of its dates.
 *
 * Not a test file: tests/event_places_resized_test.php runs it as a process of its own.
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
}

function pg_event_tickets_on() { return tickets::$on; }
function pg_stock_notify_event_freed(array $dates) { tickets::$mailed = $dates; return 0; }
function pg_config_text_save($name, $value) { return true; }
function pg_calendar_event_date_gone_now($event_id, $date) { return false; }

eval('function pg_reservation_spots_counted($event_id, $date) { return true; }
	function pg_event_tickets_on() { return PgTicketMove\\pg_event_tickets_on(); }
	function pg_stock_notify_event_freed(array $dates) { return PgTicketMove\\pg_stock_notify_event_freed($dates); }');

take('event_tickets', array('pg_event_tickets_places_left', 'pg_event_ticket_unit_stands_sql'));
take('ecommerce', array('pg_order_event_places', 'pg_order_event_places_lines', 'pg_order_event_places_on', 'pg_order_event_places_move', 'pg_order_event_places_cancelled'));
take('calendar_event_changed', array('pg_calendar_event_spots_by_date', 'pg_calendar_event_spots_shift',
	'pg_calendar_event_spots_settings', 'pg_calendar_event_spots_follow'));

foreach (array('calendar_event_places', 'order_delete_places') as $file) {
	if (is_file(PG_FUNCTIONS_DIR . '/includes/fn/' . $file . '.php')) {
		take($file);
	}
}

// What Edit Event writes: the event's row, the places typed for one date, then
// what follows from them.
function save($set, $typed = null, $date = 3)
{
	$before = pg_calendar_event_spots_settings(1);
	$left = pg_calendar_event_places_left(1);
	db::$con->exec('UPDATE calendar_events SET ' . $set . ' WHERE id = 1');

	if ($typed !== null) {
		pg_reservation_spots_write(1, $date, 'set', $typed);
	}

	$except = ($typed === null) ? null : $date;

	return array_merge(pg_calendar_event_spots_follow(1, $before, $except), pg_calendar_event_places_settle(1, $before, $left, $except));
}

function cancel($id)
{
	db_q("UPDATE orders SET status = 'cancelled' WHERE id = ?", array($id));
	pg_order_event_places_cancelled($id);

	return left(1, 3);
}

// A sale: with the limit off the line takes no place, as at the completion.
function sell($id, $quantity = 1, $product = 1, $limited = true)
{
	$left = left(1, 3);
	line($id, $product, $quantity, 1, 3);

	if (!$limited) {
		db_q('DELETE FROM remaining_reservation_spots WHERE recurrence_number = 3');

		if ($left !== null) {
			db_q('INSERT INTO remaining_reservation_spots VALUES (1, 3, ?)', array($left));
		}

		db_q('UPDATE order_items SET places_taken = NULL, piece_places = NULL WHERE id = ?', array($id));
	}
}

function got() { return array_map(function ($row) { return ($row['places_taken'] === null) ? null : (int) $row['places_taken']; }, db_items('SELECT places_taken FROM order_items ORDER BY id')); }

$out = array();

// Eight sold of ten, the event made five places small: three of the orders
// have no place, so the first three cancels put none on sale.
shop();
foreach (range(1, 8) as $id) { sell($id); }
save('number_of_initial_spots = 5');
$out['smaller'] = array(left(1, 3), got(), cancel(1), tickets::$mailed, cancel(2), cancel(8), cancel(3), cancel(4), got());

// Then larger again: the orders without a place come first.
shop();
foreach (range(1, 8) as $id) { sell($id); }
save('number_of_initial_spots = 5');
save('number_of_initial_spots = 9');
$out['larger again'] = array(left(1, 3), got(), cancel(1));

// An event whose places left are typed: a smaller size with 0 typed, then a
// larger one with the right number typed.
shop();
foreach (range(1, 8) as $id) { sell($id); }
save('number_of_initial_spots = 5', 0);
$typed = array(left(1, 3), array_sum(got()));
save('number_of_initial_spots = 12', 4);
$out['typed'] = array_merge($typed, array(left(1, 3), array_sum(got()), cancel(1)));

// Places added by hand beyond the event's own: no order lacks one when the
// event becomes smaller and the hand's number keeps some free.
shop();
foreach (range(1, 9) as $id) { sell($id); }
pg_reservation_spots_write(1, 3, 'set', 6);
sell(10, 3);
save('number_of_initial_spots = 8', 1);
$out['added by hand'] = array(left(1, 3), array_sum(got()));
save('number_of_initial_spots = 9', 1);
$out['added by hand'][] = array_sum(got());

// A family of four keeps what is left of its places.
shop();
sell(1, 1, 2);
sell(2, 1, 2);
save('number_of_initial_spots = 6');
$out['family'] = array(left(1, 3), got(), cancel(1), got());

// The limit off for a while: one of two orders is cancelled and two of three
// pieces more are sold without a limit, on a date of its own as well.
shop();
sell(1, 2);
sell(2, 3);
save('limit_reservations = 0');
cancel(2);
sell(3, 4, 1, false);
line(4, 1, 3, 1, 4);
db_q('UPDATE order_items SET places_taken = NULL, piece_places = NULL WHERE id = 4');
db::$con->exec('DELETE FROM remaining_reservation_spots WHERE recurrence_number = 4');
$opened = save('limit_reservations = 1');
$out['limit again'] = array(left(1, 3), left(1, 4), left(1, 6), $opened, cancel(3));

// More sold without a limit than the event has.
shop();
sell(1, 12, 1, false);
sell(2, 2, 1, false);
db::$con->exec('UPDATE calendar_events SET limit_reservations = 0');
save('limit_reservations = 1');
$out['limit over'] = array(left(1, 3), cancel(2), cancel(1));

// Two families of four sold without a limit, one of eight places short by two:
// one family given back opens what the other one does not need.
shop();
sell(1, 2, 2, false);
db::$con->exec('UPDATE calendar_events SET limit_reservations = 0, number_of_initial_spots = 6');
save('limit_reservations = 1');
$out['limit family'] = array(left(1, 3), got(), (int) db_value('SELECT piece_places FROM order_items WHERE id = 1'));

// The same with the places of the date typed in the save.
shop();
sell(1, 2);
db::$con->exec('UPDATE calendar_events SET limit_reservations = 0');
save('limit_reservations = 1', 3);
$out['limit typed'] = left(1, 3);

// Another change of the event moves no place.
shop();
sell(1, 2);
pg_reservation_spots_write(1, 3, 'set', 4);
save("name = 'Renamed'");
$out['other change'] = array(left(1, 3), got());

// A deleted order.
function gone($id, $status = 'complete')
{
	tickets::$mailed = array();
	db::$audit = array();
	$held = pg_order_delete_places_held($id, (string) (1000 + $id));
	db_q('DELETE FROM orders WHERE id = ?', array($id));
	$dates = pg_order_delete_places_back($held);
	db_q('DELETE FROM order_items WHERE order_id = ?', array($id));

	return array(left(1, 3), $dates, tickets::$mailed);
}

shop();
sell(1, 3);
sell(2, 1, 2);
$out['deleted'] = array(gone(1), gone(2));
shop();
sell(1, 3);
cancel(1);
$out['deleted cancelled'] = gone(1);
shop();
sell(1, 3);
db::$con->exec("UPDATE orders SET status = 'incomplete'");
$out['deleted cart'] = gone(1);
shop();
tickets::$on = false;
sell(1, 3);
$out['deleted tickets off'] = gone(1);
tickets::$on = true;
shop();
sell(1, 9);
sell(2, 2);
$out['deleted covers'] = array_merge(gone(1), array(got(), db::$audit));
$out['locks'] = array_sum(db::$locks);

echo '@@RESULT@@' . json_encode($out);
