<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs the real report "Visitors by kind" (pg_event_visitors_read()) on the
 * shop of event_places_shop.php and prints its answers as JSON after
 * @@RESULT@@.
 *
 * Not a test file: tests/event_visitors_test.php runs it as a process of its own.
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

take('event_check_in', array('pg_check_in_event_day'));
take('calendar_event_names');
take('event_visitors');

// Named as a callback, which is looked up outside the namespace.
eval('function pg_event_ticket_piece_places($event, $product) { return PgTicketMove\\pg_event_ticket_piece_places($event, $product); }');

function open_shop()
{
	shop();

	foreach (array('products ADD COLUMN name TEXT', 'products ADD COLUMN short_description TEXT', 'event_tickets ADD COLUMN product_id INT') as $column) {
		db::$con->exec('ALTER TABLE ' . $column);
	}
}

// The figures as lines of text: event/kind sold refunded people.
function report($month, $event = 0, array $closed = array())
{
	db::$con->exec('UPDATE event_tickets SET product_id = (SELECT product_id FROM order_items WHERE order_items.id = event_tickets.order_item_id)');
	$read = pg_event_visitors_read(pg_event_visitors_month($month, '2030-03-01'), array('closed' => $closed), $event);

	return array(array_map(function ($line) {
		return $line['event_id'] . '/' . $line['product_id'] . ' ' . $line['sold'] . ' ' . $line['refunded'] . ' ' . $line['people'];
	}, $read['lines']), array_map(function ($kind) {
		return $kind['name'] . ' ' . $kind['sold'] . ' ' . $kind['refunded'] . ' ' . $kind['people'];
	}, $read['kinds']), array_values($read['total']), array_keys($read['events']));
}

$out = array();

open_shop();
db::$con->exec("UPDATE products SET name = 'P' || id, short_description = CASE id WHEN 1 THEN '<p>Adult</p>' WHEN 2 THEN 'Family' ELSE '' END");
$out['empty'] = report('2030-03');

// March: three adults (one refunded, one in) and a family that came, on two
// events; a cancelled order and one on 1 April are no visit of March.
line(1, 1, 3, 1, 3);
db::$con->exec('INSERT INTO order_returns VALUES (1, 5), (2, 0)');
db::$con->exec('INSERT INTO order_return_items VALUES (1, 1, 1), (2, 1, 1)');
db::$con->exec("UPDATE event_tickets SET state = 'void' WHERE unit = 3");
db::$con->exec("UPDATE event_tickets SET state = 'used' WHERE unit = 1");
line(2, 2, 1, 1, 4);
line(3, 1, 2, 2, 0);
line(4, 1, 5, 1, 6, 'cancelled');
line(5, 1, 4, 1, 31);
db::$con->exec("UPDATE event_tickets SET state = 'used' WHERE order_item_id IN (2, 5)");
$out['march'] = report('2030-03');
$out['april'] = report('2030-04');
db::$con->exec('UPDATE order_items SET piece_places = 5 WHERE product_id = 2');
$out['kept size'] = report('2030-03')[0];
db::$con->exec('UPDATE order_items SET piece_places = NULL');
$out['no size'] = report('2030-03')[0];
$out['one event'] = report('2030-03', 2);
$out['not allowed'] = report('2030-03', 0, array(1));

// Two products deleted since: each keeps the name its order lines have.
db::$con->exec("UPDATE order_items SET product_name = 'Adult at the door' WHERE product_id = 1");
db::$con->exec("UPDATE order_items SET product_name = '<b>Family</b> of four' WHERE product_id = 2");
db::$con->exec('DELETE FROM products');
$out['deleted'] = report('2030-03')[1];

// A series is sold on its first date and entered on each: twice in March,
// once in April.
open_shop();
line(1, 1, 2, 3, 0);
db::$con->exec('INSERT INTO event_ticket_checkins VALUES (1, 0), (1, 5), (1, 31)');
$out['series'] = array(report('2030-03')[0], report('2030-04')[0]);

echo '@@RESULT@@' . json_encode($out);
