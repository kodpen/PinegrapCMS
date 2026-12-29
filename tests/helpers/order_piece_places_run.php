<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs the stories of the places a ticket took at its sale
 * (tests/order_piece_places_test.php) over an in-memory database and prints
 * what the date, the lines and the readers say as JSON.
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

// Lines as "places got/places a piece took".
function kept()
{
	return db_values("SELECT IFNULL(places_taken, '-') || '/' || IFNULL(piece_places, '-') FROM order_items ORDER BY id");
}

function forget()
{
	db::$con->exec('UPDATE order_items SET piece_places = NULL');
}

// Entry 1 (10 places), date 3: a family of four and five adults leave one
// place, which a second family gets. The first family comes back.
function short_family($forget)
{
	shop();
	line(1, 2, 1, 1, 3);
	line(2, 1, 5, 1, 3);
	line(3, 2, 1, 1, 3);
	$sold = kept();

	if ($forget) {
		forget();
	}

	db::$con->exec("UPDATE orders SET status = 'cancelled' WHERE id = 1");
	pg_reservation_spots_write(1, 3, 'give', 4, 0, $had, 1);

	return array($sold, kept(), left(1, 3), pg_reservation_spots_recount(1, 3, 10));
}

$out = array('kept' => short_family(false), 'not kept' => short_family(true));

// The family ticket takes two places from now on: those sold hold four.
shop();
line(1, 2, 1, 1, 3);
line(2, 2, 1, 1, 3);
db::$con->exec('UPDATE order_items SET piece_places = NULL WHERE id = 2');
db::$con->exec('UPDATE calendar_event_products SET places = 2 WHERE calendar_event_id = 1 AND product_id = 2');
pg_event_ticket_kinds_cache(true);
$ticket = function ($line) { return array('order_item_id' => $line, 'calendar_event_id' => 1, 'product_id' => 2); };
$out['kind changed'] = array(
	pg_event_ticket_sold_places($ticket(1)), pg_event_ticket_sold_places($ticket(2)), pg_event_ticket_sold_places($ticket(0)),
	array_map('intval', db_values('SELECT ' . pg_event_ticket_places_sql(1) . ' FROM order_items ORDER BY id')));

// A moved ticket keeps the size it has where it went; a date without a
// limit keeps none.
shop();
line(1, 2, 1, 1, 3);
$out['moved'] = array(move(1, array(1, 3), array(2, 6))[0], kept());
shop();
line(1, 2, 1, 1, 3);
db::$con->exec('UPDATE calendar_events SET limit_reservations = 0 WHERE id = 2');
$out['moved to no limit'] = array(move(1, array(1, 3), array(2, 6))[0], kept());

echo '@@RESULT@@' . json_encode($out);
