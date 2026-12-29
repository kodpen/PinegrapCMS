<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs what staff do with a statement of withdrawal
 * (includes/fn/withdrawal_staff.php), the return it opens
 * (pg_return_create()) and the page of a shop that is switched off
 * (pg_withdrawal_online_on()) with the real modules over an SQLite database
 * held in memory. Prints what each story leaves as JSON after @@RESULT@@.
 *
 * Not a test file: tests/withdrawal_staff_test.php runs it as a process of
 * its own. The shop is tests/helpers/withdrawal_staff_world.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

namespace PgWithdrawalStaff;

if (PHP_SAPI !== 'cli') {
	exit;
}

require_once(__DIR__ . '/withdrawal_staff_world.php');

$out = array();

// Who is told of a new one, and what the mail says.
shop();
pg_withdrawal_tell_staff(state(array(11 => 2)));
$out['told'] = db::$told;
$out['body'] = db::$config['body'];

// Two of three mugs, delivered: the return takes those two and no more.
shop(array(9 => $now - 2 * $day));
$id = state(array(11 => 2));
$out['before'] = moves($id);
db::$told = array();
$out['opened'] = open($id, 9, array('carrier_code' => 'R1'));
$out['said'] = db::$told;
$out['row'] = returns();
$out['approval'] = array_values(db_item('SELECT carrier_code, requested_by, decided_by, reason FROM order_returns'));
$out['again'] = array(open($id, 9), status($id), count(returns()));
$out['refused after'] = pg_withdrawal_refuse($id, 'no', 7)['code'];

// The same press by somebody else while this one waited for the lock.
shop(array(9 => $now - 2 * $day));
$id = state(array(11 => 2));
db::$meanwhile = function () use ($id) { open($id, 9); };
$out['at once'] = array(open($id, 9), count(returns()), status($id));
shop(array(9 => $now - 2 * $day));
$id = state(array(11 => 2));
db::$meanwhile = function () use ($id) { pg_withdrawal_refuse($id, 'Too late', 8); };
$out['refused meanwhile'] = array(open($id, 9), count(returns()), status($id));

// The return that answered it is closed and nothing came: its pieces can be
// named and returned again; not while a parcel of it left, nor where staff
// answered with a note.
$free = function () { return array(pg_withdrawal_order_state(5)['lines'][11]['can'], pg_return_staff_lines(5, 9)[11]['returnable']); };
shop(array(9 => $now - 2 * $day));
$id = state(array(11 => 2));
open($id, 9);
$out['answered by its return'] = array($free());
db::$con->exec("UPDATE order_returns SET status = 'closed', closed_at = " . $now . ", shipped_at = " . $now);
$out['answered by its return'][] = $free();
db::$con->exec("UPDATE order_returns SET shipped_at = 0");
$out['answered by its return'][] = $free();
db::$con->exec("UPDATE order_withdrawals SET staff_note = 'Refunded by transfer'");
$out['answered by its return'][] = $free();

// The whole order, one address delivered and one not sent.
shop(array(9 => $now - 2 * $day));
$id = state('whole');
$out['two addresses'] = moves($id);
$out['two opened'] = array(open($id, 9), open($id, 10), status($id), moves($id));
$out['handled'] = array(pg_withdrawal_mark_handled($id, ' ', 7)['code'], pg_withdrawal_mark_handled($id, 'Rest refunded', 7)['ok'], pg_withdrawal_mark_handled($id, 'Once more', 8)['code'], pg_withdrawal_load($id)['staff_note']);

// Another statement of the same line, and a return of its own, keep theirs.
shop(array(9 => $now - 2 * $day));
$first = state(array(11 => 1));
$second = state(array(11 => 2), 120);
$out['two statements'] = array(open($first, 9), open($second, 9), array_column(returns(), 5));
$out['without a statement'] = array(pg_return_create(5, 9, array(12 => 1), 'changed_mind', '', array('source' => 'withdrawal'))['code'], pg_return_create(5, 9, array(12 => 1), 'changed_mind', '', array('source' => 'withdrawal', 'withdrawal_id' => 99))['code']);

// One of three mugs was sent and the ring was not: a return takes that mug
// alone, and only once the mugs that stayed cover no more of the statement.
$part = function () {
	shop(array(), array(9));
	db::$con->exec("UPDATE order_items SET shipped_quantity = 1, show_shipped_quantity = 1 WHERE id = 11");
	db::$con->exec("UPDATE order_items SET show_shipped_quantity = 1 WHERE id = 12");
};
$unsent = function ($id) {
	$delivery = pg_withdrawal_standing(pg_withdrawal_load($id))['deliveries'][9];

	return array(array_map(function ($line) { return $line['quantity']; }, $delivery['lines']), $delivery['unsent']);
};
$part();
$id = state(array(11 => 3, 12 => 1));
$out['sent in part'] = array($unsent($id), open($id, 9), array_slice(returns()[0], 4), status($id), $unsent($id), open($id, 9)[1]);
db::$con->exec("UPDATE order_items SET shipped_quantity = 3 WHERE id = 11");
$out['sent in part'][] = $unsent($id);
$part();
$first = state(array(11 => 2, 12 => 1), 120);
$awaited = function ($id) { return pg_withdrawal_goods_awaited(pg_withdrawal_standing(pg_withdrawal_load($id))); };
$second = state(array(11 => 1));
$out['what stayed first'] = array($unsent($first), open($first, 9)[1], count(returns()), $unsent($second), $awaited($first), $awaited($second));

// Nothing sent: the cancellation, from whatever door, answers it.
shop();
$id = state('whole');
$out['not sent'] = moves($id);
db::$con->exec("UPDATE orders SET status = 'cancelled'");
$out['cancelled'] = array(open($id, 9)[1], pg_withdrawals_order_cancelled(5, 7), status($id), pg_withdrawals_order_cancelled(5, 7));

// Restored: what that cancellation answered waits again, from the buyer's own
// day; what a person or an earlier cancellation answered stays.
$restored = function ($since) use ($id) {
	return array(pg_withdrawals_order_restored(5, $since), status($id));
};
$due = function () use ($id) { return pg_withdrawals_money_due(array($id => pg_withdrawal_load($id)))[$id]['day']; };
db::$now = $now + 3 * $day;
$out['restored'] = array(pg_withdrawal_money_due(pg_withdrawal_load($id)['submitted_at']), $restored($now + $day), pg_withdrawal_restored_text(5));
db::$told = array();
$out['restored'][] = $restored($now);
$out['restored'][] = array_values(array_intersect_key(pg_withdrawal_load($id), array('handled_at' => 1, 'handled_by' => 1, 'staff_note' => 1)));
$out['restored'][] = db::$told;
$out['restored'][] = array($due(), pg_withdrawal_restored_text(5) !== '', $restored($now));
db::$con->exec("UPDATE orders SET status = 'complete'");
pg_withdrawal_mark_handled($id, 'Refunded by transfer', 7);
$out['restored'][] = $restored($now);
db::$now = $now;
shop();
$out['some of it not sent'] = moves(state(array(11 => 3)))['cancel'];

// What was sent to no address, and an approval that would name no address.
shop();
db::$con->exec("UPDATE order_items SET ship_to_id = 0, calendar_event_id = 1 WHERE id = 13");
db::$con->exec("INSERT INTO calendar_events VALUES (1, 1)");
$id = state(array(13 => 2));
$out['no address'] = array(moves($id), open($id, 0), array_slice(returns()[0], 1, 1), status($id));
shop(array(9 => $now - 2 * $day));
db::$address = '';
$id = state(array(11 => 1));
$out['needs a note'] = array(open($id, 9), count(returns()), open($id, 9, array('note' => 'Send it to us'))[0]);

// Refused: the reason is asked for, mailed to both addresses, and the pieces
// can be named again; an erased address gets none.
shop(array(9 => $now - 2 * $day));
$id = state(array(11 => 3));
$out['no reason'] = pg_withdrawal_refuse($id, "\n", 7)['code'];
db::$told = array();
$done = pg_withdrawal_refuse($id, 'Late <b>', 7);
$out['refused'] = array($done['ok'], $done['mailed'], db::$told, strpos(db::$config['body'], 'Late &lt;b&gt;') !== false, pg_withdrawal_order_state(5)['lines'][11]['can']);
$out['erased'] = array_column(pg_withdrawal_buyer_messages(array('email' => str_repeat('a', 64)) + pg_withdrawal_load($id), function () { return array('subject' => '', 'body' => ''); }), 'to');

// The reminders: once at 3 days, once at 10, none once it is answered.
shop();
$id = state(array(11 => 1), 0);
$other = state(array(11 => 2), 60);
$rung = function ($days) use ($now, $day) { db::$told = array(); pg_withdrawals_remind($now + $days * $day); return db::$told; };
$out['reminded'] = array($rung(1), $rung(4), $rung(4), pg_withdrawal_mark_handled($other, 'done', 7)['ok'], $rung(11), $rung(12));
shop();
state(array(11 => 1), 0);
$out['reminded late'] = $rung(30);

// The page of a shop that is switched off.
$on = function ($time) { $asked = db::$queries; $answer = pg_withdrawal_online_on(); return array($answer, db::$queries > $asked, db::$config['withdrawal_order_open'] ?? ''); };
shop(array(9 => $now - 40 * $day, 10 => $now - 40 * $day));
db::$con->exec('UPDATE orders SET order_date = ' . ($now - 50 * $day));
$out['shop on'] = $on($now);
db::$off = true;
$out['off, none'] = array(array_slice($on($now), 0, 2), array_slice($on($now), 0, 2));
$at = function ($time) { return pg_withdrawal_order_still_open($time); };
db::$con->exec('UPDATE ship_tos SET delivered_told_at = ' . ($now - 14 * $day) . ' WHERE id = 10');
$out['off, the last day'] = array($at($now + 60), $at($now + 3700), $at($now + 3700 + $day), $at($now + 3700 + 3 * $day));
db::$config['withdrawal_order_open'] = '';
db::$con->exec("UPDATE products SET withdrawal_exempt = 'perishable'");
$out['off, no right'] = $at($now);
// The kept "no" ends with the period, a new order and a changed delivery.
$look = function () { $asked = db::$queries; pg_withdrawal_order_still_open(db::$now); return db::$queries - $asked > 1; };
$out['off, kept no'] = array($look());
db::$config['return_period_days'] = '-1';
db::$config['return_legal_days'] = '30';
$country = db::$country;
db::$country = '';
$out['off, kept no'][] = $look();
$out['off, kept no'][] = $look();
db::$country = $country;
$look();
db::$con->exec("INSERT INTO orders (id, status, type) VALUES (6, 'incomplete', 'online')");
$out['off, kept no'][] = $look();
$out['off, kept no'][] = $look();
pg_shop_off_delivery_changed();
$out['off, kept no'][] = $look();
db::$config['withdrawal_order_open'] = '';
db::$con->exec("UPDATE products SET withdrawal_exempt = ''");
db::$con->exec("UPDATE orders SET type = 'marketplace'");
$out['off, a marketplace'] = $at($now);
db::$config = array('withdrawal_online' => '');
$out['off, switch off'] = $on($now);

// More orders than are asked one by one, none of which has anything left.
shop();
db::$off = true;
db::$con->exec("UPDATE order_items SET quantity = 0");
$many = function ($to) { for ($id = (int) db_value('SELECT MAX(id) FROM orders') + 1; $id < $to; $id++) {
	db::$con->exec("INSERT INTO orders (id, status, type, order_date) VALUES (" . $id . ", 'complete', 'online', " . db::$now . ")");
	db::$con->exec("INSERT INTO order_items (id, order_id, ship_to_id, product_id, quantity) VALUES (" . (100 + $id) . ', ' . $id . ', 0, 1, 0)');
} };
$many(105);
$out['a hundred with nothing left'] = array((int) db_value('SELECT COUNT(*) FROM orders'), pg_withdrawal_open_order_id($now));
$many(106);
$out['one more than asked'] = pg_withdrawal_open_order_id($now) > 0;
db::$con->exec("UPDATE products SET selection_type = 'donation'");
$out['donations alone'] = pg_withdrawal_open_order_id($now);
db::$con->exec("UPDATE products SET withdrawal_exempt = 'purchase'");
$out['purchases at a typed amount'] = pg_withdrawal_open_order_id($now) > 0;
db::$con->exec("UPDATE products SET withdrawal_exempt = ''");
db::$con->exec("UPDATE products SET selection_type = ''");

// Another run of the job was quicker; one made while the bell rings waits
// for its own day.
shop();
$id = state(array(11 => 1), 3 * $day);
db::$quicker = true;
$out['two runs'] = array($rung(0));
db::$quicker = false;
$out['two runs'][] = $rung(0);
$out['two runs'][] = $rung(0);
shop();
state(array(11 => 1), 3 * $day);
db::$at_bell = function () { state(array(11 => 1)); };
$out['made at the bell'] = array($rung(0), $rung(3));

// A part refunded or a return from another door is no answer to it.
shop(array(9 => $now - 2 * $day));
$id = state(array(11 => 1));
$before = pg_return_create(5, 9, array(12 => 1), 'changed_mind', '', array('source' => 'panel', 'user_id' => 7));
pg_return_staff_move($before['id'], 'approved', array(), 7);
db::$con->exec("INSERT INTO order_refunds (order_id, refund_type, notes, created_at) VALUES (5, 'refund', 'part', " . $now . ")");
$out['a part elsewhere'] = array($before['ok'], status($id), pg_withdrawals_order_cancelled(5, 7), status($id));

echo '@@RESULT@@' . json_encode($out);
