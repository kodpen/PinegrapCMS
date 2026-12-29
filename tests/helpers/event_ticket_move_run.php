<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs the real pg_event_ticket_move_write() on the shop of
 * event_places_shop.php and prints what each story leaves as JSON after
 * @@RESULT@@.
 *
 * Not a test file: tests/event_ticket_move_test.php runs it as a process of its own.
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

$out = array();

shop();
line(1, 1, 2, 1, 3);
$tried = pg_event_ticket_move_write(1, array(1, 3), array(2, 6), array('closed' => array()), strtotime('2030-03-01 08:00:00'), true);
$out['tried'] = array($tried['refusal'], left(1, 3), left(2, 6), db_value('SELECT calendar_event_id FROM order_items'), array_sum(db::$locks),
	pg_event_ticket_move_write(1, array(1, 3), array(4, 6), array('closed' => array()), strtotime('2030-03-01 08:00:00'), true)['refusal']);
$out['moved'] = array(move(1, array(1, 3), array(2, 6)), left(1, 3), left(2, 6),
	array_map('strval', array_values(db_item('SELECT calendar_event_id, recurrence_number, quantity, price, tax_total, places_taken FROM order_items'))),
	db_values("SELECT calendar_event_id || '-' || recurrence_number || ' ' || code_hash || ' ' || state FROM event_tickets"));
$out['twice'] = array(move(1, array(1, 3), array(2, 6)), left(1, 3), left(2, 6));

shop();
line(1, 2, 1, 1, 3);
$out['family'] = array(move(1, array(1, 3), array(2, 6)), left(1, 3), left(2, 6), (int) db_value('SELECT places_taken FROM order_items'));
line(2, 2, 1, 1, 3);
$out['full'] = array(move(2, array(1, 3), array(2, 6)), left(1, 3), left(2, 6));

shop();
line(1, 1, 1, 1, 3);
line(2, 1, 2, 2, 6);
$out['most a date'] = array(move(1, array(1, 3), array(2, 6)), left(2, 6));

// The last places go while this request waits for the date's lock.
shop();
line(1, 2, 1, 1, 3);
db::$on_lock = function () { line(2, 2, 1, 2, 6); };
$out['last place'] = array(move(1, array(1, 3), array(2, 6)), left(1, 3), left(2, 6));

shop();
line(1, 1, 1, 1, 3);
db::$on_lock = function () { db::$con->exec("UPDATE orders SET status = 'cancelled'"); };
$out['cancelled meanwhile'] = array(move(1, array(1, 3), array(2, 6)), left(1, 3), left(2, 6));

shop();
line(1, 1, 1, 1, 3);
db::$busy = true;
$out['busy'] = move(1, array(1, 3), array(2, 6));

foreach (array('removed date' => array(1, 5), 'past the series' => array(1, 21), 'not sold there' => array(4, 6), 'not published' => array(5, 6), 'one date of a series' => array(3, 2), 'same' => array(1, 3)) as $name => $to) {
	shop();
	line(1, 1, 1, 1, 3);
	$out[$name] = array(move(1, array(1, 3), $to)[0], left(1, 3));
}

shop();
line(1, 1, 1, 1, 3);
$out['series'] = array(move(1, array(1, 3), array(3, 0)), left(1, 3), left(3, 0));
$out['no right'] = array(move(1, array(3, 0), array(1, 3), array(3))[0], move(1, array(3, 0), array(1, 3), array(1))[0]);
db::$con->exec('INSERT INTO event_ticket_checkins VALUES (1, 2)');
$out['series entered'] = move(1, array(3, 0), array(1, 3))[0];

shop();
line(1, 1, 2, 1, 3);
db::$con->exec("UPDATE event_tickets SET state = 'used' WHERE unit = 1");
$out['used'] = array(move(1, array(1, 3), array(1, 6))[0], left(1, 3));

// One of three was refunded: its place came back then.
shop();
line(1, 1, 3, 1, 3);
db::$con->exec("INSERT INTO order_returns VALUES (1, 5)");
db::$con->exec("INSERT INTO order_return_items VALUES (1, 1, 1)");
db::$con->exec("UPDATE event_tickets SET state = 'void' WHERE unit = 3");
pg_reservation_spots_write(1, 3, 'give', 1);
$out['refunded'] = array(move(1, array(1, 3), array(1, 6)), left(1, 3), left(1, 6), pg_reservation_spots_recount(1, 6, 10), db_values('SELECT state FROM event_tickets'));

shop();
line(1, 1, 1, 1, 3);
db::$con->exec('UPDATE calendar_events SET limit_reservations = 0 WHERE id = 2');
$out['no limit'] = array(move(1, array(1, 3), array(2, 6)), left(1, 3), left(2, 6), db_value('SELECT places_taken FROM order_items'));

// Entry 2 has four places. Order 1 has them; orders 2 to 5 were sold without
// one: 2 cancelled, 3 not recorded, 4 placed after 5. Order 6 is a basket.
shop();
db::$con->exec('UPDATE calendar_event_products SET max_per_date = 0');
line(1, 1, 2, 2, 6);
line(9, 1, 2, 2, 6);

foreach (array(2, 3, 4, 5) as $id) {
	line($id, 1, 1, 2, 6);
}

line(6, 1, 1, 2, 6, 'incomplete');
line(7, 1, 1, 2, 7);
db::$con->exec("UPDATE orders SET status = 'cancelled' WHERE id = 2");
db::$con->exec('UPDATE order_items SET places_taken = NULL WHERE id = 3');
db::$con->exec('UPDATE orders SET order_date = 100 - id');
db::$audit = array();
$taken = function () { return db_values('SELECT id || \':\' || IFNULL(places_taken, \'-\') FROM order_items ORDER BY id'); };
$out['covers'] = array(move(1, array(2, 6), array(1, 6)), left(2, 6), $taken(), db::$audit);
db::$audit = array();
$out['nobody left to cover'] = array(move(9, array(2, 6), array(1, 6)), left(2, 6), db::$audit);

// The dates offered: enough places, not its own, not over, not removed.
shop();
line(1, 2, 1, 1, 3);
line(2, 2, 1, 2, 1);
$dates = function ($from, $limit) {
	$found = pg_event_ticket_move_dates(pg_event_ticket_move_line(1), array('closed' => array()), $from, $limit, strtotime('2030-03-01 10:45:00'));

	return array(array_map(function ($date) { return $date['event_id'] . '-' . $date['number'] . ' ' . $date['spots']; }, $found['dates']), $found['more']);
};
$out['dates'] = array($dates('2030-03-01', 9), $dates('2030-03-20', 9));

echo '@@RESULT@@' . json_encode($out);
