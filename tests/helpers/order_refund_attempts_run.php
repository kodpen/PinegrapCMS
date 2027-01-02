<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs what becomes of a refund attempt, over the shop of
 * tests/helpers/order_refund_rights_run.php (the real modules, an SQLite
 * database held in memory): what is written before the service is asked, what
 * an open attempt holds back, how it is settled and what a refund that came
 * back leaves. Prints the stories as JSON after @@RESULT@@.
 *
 * Not a test file: tests/order_refund_attempts_test.php runs it as a process
 * of its own.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

namespace PgRefundRights;

if (PHP_SAPI !== 'cli') {
	exit;
}

ob_start();
require __DIR__ . '/order_refund_rights_run.php';
ob_end_clean();

// The rule of a currency's decimals, with the words left out.
function pg_money_fraction_refusal($label, $minor, $code, $stored = null, $typed = null)
{
	return (($code === 'JPY') && ($minor % 100) && ((int) $minor !== (int) $stored)) ? 'fraction' : '';
}

preg_match('/^function pg_order_cancel_gift_cards\(.*?^}$/ms', str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/ecommerce.php')), $cancel_cards);
eval('namespace PgRefundRights; ' . $cancel_cards[0]);

class Died extends \Exception {}

function the_order() { return db_item("SELECT * FROM orders WHERE id = 5"); }
function attempts() { return db_items("SELECT * FROM order_refund_attempts ORDER BY id"); }
function last_attempt() { $all = attempts(); return end($all) ?: null; }
function answered(array $answer) { db::$answer = $answer; }
function no_clear_answer() { answered(array('success' => false, 'unclear' => true, 'error' => 'No answer.', 'raw' => array('message' => 'Timed out'))); }
function older($seconds) { db("UPDATE order_refund_attempts SET created_at = created_at - " . (int) $seconds); }

// What order.refunded told since the shop was opened: it adds up to the
// order's refunded amount whenever an outcome is read.
$off = array();

function told_events() { return array_values(array_filter(db::$events, function ($event) { return $event['event'] === 'order.refunded'; })); }

function booked($done)
{
	$told = array_sum(array_column(told_events(), 'amount'));

	if ($told !== (int) the_order()['refunded_amount']) {
		$GLOBALS['off'][] = array(debug_backtrace()[0]['line'], $told, (int) the_order()['refunded_amount'], array_column(told_events(), 'amount'));
	}

	return array('ok' => $done['ok'], 'code' => $done['code'], 'calls' => count(db::$keys), 'refunded' => (int) the_order()['refunded_amount'], 'status' => the_order()['status'],
		'amounts' => array_map('intval', db_values("SELECT amount_cents FROM order_refunds ORDER BY id")), 'notes' => db_values("SELECT notes FROM order_refunds ORDER BY id"),
		'attempts' => array_column(attempts(), 'status'), 'mails' => db::$mails, 'cancels' => db::$cancels) + held();
}

function ask(array $ask)
{
	return $ask + array('cents' => null, 'user' => array('id' => 9), 'refunded_was' => null);
}

function send(array $ask) { return booked(pg_order_refund_send(5, ask($ask))); }

function settle($paid, array $how = array())
{
	return booked(pg_refund_attempt_settle((int) last_attempt()['id'], $paid, $how + array('by' => 'person', 'user_id' => 2)));
}

function unclear_shop(array $order = array(), array $ask = array('cents' => 100))
{
	shop($order);
	no_clear_answer();

	return send($ask);
}

$out = array();
$lines = array('quantities' => array(11 => 1, 12 => 1, 13 => 1));

// Written down, and committed, before the service is asked.
shop();
db::$during = function () use (&$out) {
	$out['before'] = array('row' => last_attempt(), 'in_transaction' => db::$con->inTransaction());
};
$out['done'] = send(array('mail' => array('send' => true, 'message' => 'Sorry.')) + $lines);
$out['done_row'] = last_attempt();
$out['done_key'] = db::$keys;

shop();
answered(array('success' => false, 'error' => 'No.', 'raw' => array('message' => 'Card closed')));
$out['refused'] = send(array('cents' => 100)) + array('row' => last_attempt());
answered(array());
$out['refused_then_sent'] = send(array('cents' => 100));

$out['unclear'] = unclear_shop() + array('row' => last_attempt());
$out['held'] = pg_order_refund_send(5, ask(array('cents' => 100)));
$out['held'] = array('error' => $out['held']['error'], 'attempt' => $out['held']['attempt']['id']) + booked($out['held']);
$out['held_dry'] = pg_order_refund_plan(5, ask(array('cents' => 100)))['code'];

// It cannot be written down: nothing is sent.
shop();
db::$broken = '/^INSERT INTO order_refund_attempts/';
$out['not_written'] = send(array('cents' => 100));

// Two presses at the same moment: the second finds the lock, or the row.
shop();
db::$during = function () use (&$out) {
	db::$busy = 'refund';
	$out['second_locked'] = pg_order_refund_send(5, ask(array('cents' => 100)))['code'];
	db::$busy = '';
	$held = pg_order_refund_send(5, ask(array('cents' => 100)));
	$out['second_past_the_lock'] = array($held['code'], $held['error']);
	$out['settle_while_sending'] = pg_refund_attempt_settle((int) last_attempt()['id'], false, array())['code'];
};
$out['first'] = send(array('cents' => 100));

// The process ends between the row and the answer, its card stopped.
function died(array $ask)
{
	shop();
	db::$during = function () { throw new Died(); };

	try {
		send($ask);
	} catch (Died $died) {
	}
}

died($lines);
$out['died'] = array('cards' => cards(), 'held' => pg_order_refund_send(5, ask(array('cents' => 100)))['code'], 'attempts' => array_column(attempts(), 'status'),
	'soon' => pg_refund_attempt_settle((int) last_attempt()['id'], true, array())['code']);
older(301);
$out['died_paid'] = settle(true);
died($lines);
older(301);
$out['died_not_paid'] = settle(false);

// It ends, or the database refuses, while the money is booked: all or nothing.
shop();
db::$broken = '/^INSERT INTO order_refunds/';
$out['not_booked'] = send(array('cents' => 100));
db::$broken = '';
older(301);
$out['not_booked_settled'] = settle(true);

// Settled by a person: as after a clear answer, once.
shop();
$out['sent'] = send($lines + array('mail' => array('send' => true, 'message' => 'Sorry.')));
unclear_shop(array(), $lines + array('mail' => array('send' => true, 'message' => 'Sorry.')));
$out['details'] = last_attempt()['details'];
$out['paid'] = settle(true) + array('row' => last_attempt(), 'log' => end(db::$log));
$out['paid_twice'] = settle(true);
$out['paid_then_not'] = settle(false);
unclear_shop(array(), $lines);
$out['not_paid'] = settle(false) + array('row' => last_attempt());
answered(array());
$out['not_paid_then_sent'] = send($lines);

// All of the money cancels the order, with what was said of its booking.
unclear_shop(array(), array('cents' => 9000, 'cancel_booking' => true));
$out['whole'] = settle(true);

// The order was cancelled while the attempt waited: the money alone.
unclear_shop(array(), $lines);
db("UPDATE orders SET status = 'cancelled', refund_status = 'manual_required'");
$before = held();
$out['cancelled_part'] = settle(true) + array('untouched' => ($before === held()), 'refund_status' => the_order()['refund_status']);
unclear_shop(array(), array('cents' => 9000));
db("UPDATE orders SET status = 'cancelled', refund_status = 'manual_required'");
$out['cancelled_whole'] = settle(true) + array('refund_status' => the_order()['refund_status']);

// A card used while the attempt waited holds nothing back.
unclear_shop(array(), array('quantities' => array(11 => 3)));
db("UPDATE gift_cards SET balance = 4000 WHERE id = 3");
$out['card_used_since'] = settle(true);

// Currencies without decimals and with three.
unclear_shop(array('total' => 500000, 'charged_currency' => 'JPY'), array('cents' => 100000));
$out['yen'] = settle(true);
unclear_shop(array('total' => 5000, 'charged_currency' => 'KWD'), array('cents' => 1235));
$out['dinar'] = settle(true);

// Asked again.
function asked_again(array $result, $age = 7200, $ask = array('cents' => 100))
{
	unclear_shop(array(), $ask);
	older($age);
	db::$result = $result;
	$sent = count(db::$keys);
	$answer = pg_refund_attempt_ask(last_attempt(), 4);

	return array('found' => $answer['found'], 'error' => $answer['error'], 'sent' => count(db::$keys) - $sent, 'row' => last_attempt()) + booked($answer);
}

$out['ask']['refunded'] = asked_again(array(), 7200, $lines);
$out['ask']['asked'] = end(db::$asked);
$out['ask']['pending'] = asked_again(array('status' => 'pending'));
$out['ask']['failed'] = asked_again(array('status' => 'failed'));
$out['ask']['none'] = asked_again(array('status' => 'none', 'refund_reference' => ''));
$out['ask']['none_soon'] = asked_again(array('status' => 'none', 'refund_reference' => ''), 600);
$out['ask']['unknown'] = asked_again(array('success' => false, 'unclear' => true, 'error' => 'Nobody knows.', 'raw' => array('message' => 'HTTP 502')));

// The scheduled run.
function waiting($count, $age)
{
	shop();

	for ($at = 1; $at <= $count; $at++) {
		db("INSERT INTO order_refund_attempts (order_id, amount, status, created_at, attempt_key, payment_service, source) VALUES (5, 100, 'unclear', " . (time() - $age) . ", 'key$at', 'bank', 'order')");
	}
}

function run_asked($now) { db::$asked = array(); $settled = pg_refund_attempts_run($now, 2); return array($settled, array_column(db::$asked, 1)); }

waiting(3, 7200);
db::$result = array('success' => false, 'unclear' => true);
$now = time();
$out['run'] = array(run_asked($now), run_asked($now + 60), run_asked($now + 901), run_asked($now + 1802));
unclear_shop();
older(7200);
$out['run_settles'] = array(pg_refund_attempts_run(time())) + booked(array('ok' => true, 'code' => ''));
waiting(1, 31 * 86400);
$out['run_old'] = run_asked(time());
waiting(1, 60);
db("UPDATE order_refund_attempts SET status = 'asked'");
$out['run_sending'] = run_asked(time());
waiting(1, 7200);
db::$cannot = 'refund_result';
$out['run_cannot'] = run_asked(time());

// A refund that comes back.
function came_back(array $refund = array('reference' => 're', 'message' => 'lost_or_stolen_card'))
{
	$back = pg_refund_attempt_came_back('bank', $refund);

	return array('told' => is_array($back) ? pg_refund_attempt_came_back_text($back['order'], $back['attempt'], 'RI-7') : $back, 'row' => last_attempt()) + booked(array('ok' => true, 'code' => ''));
}

shop();
send($lines);
$held = held();
$out['back'] = came_back() + array('untouched' => ($held === held()));
$out['back_again'] = came_back();
$out['back_told'] = told_events();
$out['back_offered'] = (int) (pg_refund_attempt_to_send_again(the_order())['id'] ?? 0);
// The return it was made for.
db("UPDATE order_refund_attempts SET return_id = 7");
db("INSERT INTO order_returns (id, order_id, refunded_at, refund_method, refund_reference) VALUES (7, 5, 1, 'driver', 're_failed')");
$of_return = array('id' => 7, 'order_id' => 5, 'status' => 'refunded', 'refund_method' => 'driver');
$out['back_return'] = array(
	pg_refund_attempt_return_came_back($of_return),
	pg_refund_attempt_return_came_back(array('id' => 8) + $of_return),
	pg_refund_attempt_return_came_back(array('refund_method' => 'manual') + $of_return),
	pg_refund_attempt_return_came_back(array('status' => 'received') + $of_return),
);
$again = pg_refund_attempt_send_again(1, 9);
$out['back_return'][] = pg_refund_attempt_return_came_back($of_return);
$out['back_return_names'] = db_value("SELECT refund_reference FROM order_returns WHERE id = 7");
$out['again'] = booked($again) + array('row' => last_attempt(), 'untouched' => ($held === held()), 'offered' => pg_refund_attempt_to_send_again(the_order()));
$out['again_twice'] = pg_refund_attempt_send_again(1, 9)['code'];
$out['again_told'] = told_events();

shop();
send(array('cents' => 100));
came_back();
answered(array('success' => false, 'error' => 'No.'));
$out['again_refused'] = booked(pg_refund_attempt_send_again(1, 9)) + array('offered' => (int) (pg_refund_attempt_to_send_again(the_order())['id'] ?? 0));
no_clear_answer();
$out['again_unclear'] = booked(pg_refund_attempt_send_again(1, 9));
$out['again_unclear_held'] = pg_order_refund_send(5, ask(array('cents' => 100)))['code'];
$out['again_unclear_paid'] = settle(true);

shop();
send(array('cents' => 100));
$out['back_by_key'] = came_back(array('key' => db::$keys[0], 'reference' => 'other'));
shop();
send(array('cents' => 100));
$out['back_of_others'] = came_back(array('reference' => 're_of_another_shop'));
unclear_shop();
older(301);
$out['back_while_open'] = came_back(array('key' => last_attempt()['attempt_key'], 'message' => 'declined'));

shop();
send(array('cents' => 9000));
db("UPDATE orders SET status = 'cancelled', refund_status = 'refunded', refund_reference = 're'");
$out['back_cancelled'] = came_back() + array('refund_status' => the_order()['refund_status']);
$out['back_cancelled_again'] = booked(pg_refund_attempt_send_again(1, 9)) + array('refund_status' => the_order()['refund_status']);

// Given another way since: no longer offered.
shop();
send(array('cents' => 9000));
db("UPDATE orders SET status = 'cancelled'");
came_back();
$out['back_waits'] = (int) (pg_refund_attempt_to_send_again(the_order())['id'] ?? 0);
db("UPDATE orders SET refund_status = 'refunded'");
$out['back_given_another_way'] = pg_refund_attempt_to_send_again(the_order());

// A return of the order paid an exchange order since: that part is not the
// payment service's to give back, until the exchange order is cancelled.
shop();
send(array('cents' => 9000));
came_back();
db::$exchanges = true;
$offered = function () { return (int) (pg_refund_attempt_to_send_again(the_order())['id'] ?? 0); };
$out['back_exchanged'] = array($offered());
db("INSERT INTO orders (id, status, total, refunded_amount, follows_order_id, follows_kind, return_paid) VALUES (6, 'complete', 1000, 0, 5, 'exchange', 1000)");
$out['back_exchanged'][] = $offered();
db("UPDATE orders SET status = 'cancelled' WHERE id = 6");
$out['back_exchanged'][] = $offered();
db::$exchanges = false;

// A cancellation's void.
function void_shop($status)
{
	shop(array('status' => 'cancelled', 'refund_status' => 'manual_required'));
	pg_refund_attempt_start(the_order(), 'bank', 9000, 'cancel', 9);
	db("UPDATE order_refund_attempts SET status = '" . $status . "'");
}

void_shop('unclear');
$out['void_paid'] = settle(true) + array('order' => the_order());
void_shop('unclear');
$out['void_not_paid'] = settle(false) + array('order' => the_order());

// Beside 4,000 that gift cards paid: the order goes on owing that part.
void_shop('unclear');
db::$card_owed = 4000;
$out['void_cards_paid'] = settle(true) + array('order' => the_order(), 'row' => last_attempt());
$out['void_cards_back'] = came_back(array('key' => last_attempt()['attempt_key'])) + array('order' => the_order());
void_shop('unclear');
db::$card_owed = 4000;
$out['void_cards_not_paid'] = settle(false) + array('order' => the_order());
// The cancellation's own void, answered at once; asked twice it is one.
shop(array('status' => 'cancelled', 'refund_status' => 'refunded', 'refund_reference' => 're_void'));
db::$card_owed = 4000;
$out['void_cards_at_once'] = array(pg_order_void_beside_cards(5, 9000, 're_void'), pg_order_void_beside_cards(5, 9000, 're_void'))
	+ array('order' => the_order(), 'refunds' => db_items("SELECT amount_cents, refund_type, transaction_id FROM order_refunds"));
shop(array('status' => 'cancelled', 'refund_status' => 'refunded', 'refund_reference' => 're_void'));
$out['void_no_cards'] = array(pg_order_void_beside_cards(5, 9000, 're_void'), 'order' => the_order());

// The order is cancelled while the service is asked for its money, which the
// cancellation then leaves to staff: what was all it owed, and a part.
foreach (array('all' => 9000, 'part' => 100) as $name => $cents) {
	shop();
	db::$during = function () {
		db("UPDATE orders SET status = 'cancelled'");
		// Its refund status comes last, once the refund is booked.
		db::$restoring = function () { db("UPDATE orders SET refund_status = 'manual_required'"); };
	};
	$done = pg_order_refund_send(5, ask(array('cents' => $cents)));
	pg_order_refund_follow($done, array('send' => false, 'message' => ''), 9, array());
	$out['cancelled_while_sent'][$name] = array((int) the_order()['refunded_amount'], the_order()['refund_status'], the_order()['refund_reference']);
}

// A refund recorded by hand beside a restore of the order.
function marked($lock, $restoring = null)
{
	shop(array('status' => 'cancelled', 'refund_status' => 'manual_required'));
	db::$cancel_lock = $lock;
	db::$restoring = $restoring;
	$done = pg_order_refund_mark_processed(5, 'by hand');

	return array($done['code'], the_order()['status'], the_order()['refund_status']);
}

$out['marked'] = array(
	'alone' => marked(true),
	'restored_first' => marked(true, function () { db("UPDATE orders SET status = 'complete', refund_status = ''"); }),
	'busy' => marked(false),
);

// The order is deleted, and one whose upgrade has not run.
unclear_shop();
pg_refund_attempts_delete_for_order(6);
$out['deleted'] = array(count(attempts()));
pg_refund_attempts_delete_for_order(5);
$out['deleted'][] = count(attempts());

// An erasure keeps the lines of one that waits.
unclear_shop(array(), $lines + array('mail' => array('send' => true, 'message' => 'Dear Ada')));
pg_refund_attempts_forget_message('order_id = 5');
$out['forgotten'] = pg_refund_attempt_details(last_attempt());

shop();
$out['spent'] = array('none' => pg_order_refund_cards_spent_texts(5));
db("UPDATE gift_cards SET balance = 4000 WHERE id = 3");
$out['spent']['one'] = array_map('PgRefundRights\\lang', pg_order_refund_cards_spent_texts(5));
$out['spent']['whole'] = send(array('cents' => 9000));

// The service gives back less than it was asked for.
shop();
answered(array('amount' => 180));
$short = pg_order_refund_send(5, ask($lines));
$out['short'] = booked($short) + array('row' => last_attempt(), 'cents' => $short['cents'], 'text' => pg_order_refund_short_text($short));
$out['short_came_back'] = came_back()['refunded'];
$back = pg_refund_attempt_send_again(1, 9);
$out['short_again'] = booked($back);
// The refund of a return comes back, and less of it goes out the second time.
shop();
answered(array());
send(array('cents' => 300));
db("UPDATE order_refund_attempts SET return_id = 7");
db("INSERT INTO order_returns (id, order_id, refunded_at, refund_method, refund_reference, refund_amount) VALUES (7, 5, 1, 'driver', 're_failed', 400)");
came_back();
answered(array('amount' => 180));
$back = pg_refund_attempt_send_again(1, 9);
$out['short_again_return'] = array($back['ok'], $back['short'], (int) the_order()['refunded_amount'], (int) db_value("SELECT refund_amount FROM order_returns WHERE id = 7"));
shop();
answered(array('amount' => 300));
$out['not_short'] = pg_order_refund_short_text(pg_order_refund_send(5, ask($lines)));

// The order is cancelled while the service thinks.
function cancelled_meanwhile(array $answer, array $ask)
{
	shop();
	answered($answer);
	db::$during = function () {
		db("UPDATE orders SET status = 'cancelled', refund_status = 'manual_required'");
		pg_order_cancel_gift_cards(5, '1005', time());
	};
	$done = pg_order_refund_send(5, ask($ask));
	$followed = $done['ok'] ? pg_order_refund_follow($done, array('send' => true, 'message' => ''), 9, array()) : null;

	return array('followed' => $followed, 'refund_status' => the_order()['refund_status'], 'card_notes' => db_values("SELECT notes FROM gift_cards ORDER BY id")) + booked($done);
}

$out['meanwhile'] = array(
	'part' => cancelled_meanwhile(array(), $lines),
	'whole' => cancelled_meanwhile(array(), array('cents' => 9000)),
	'refused' => cancelled_meanwhile(array('success' => false, 'error' => 'No.'), $lines),
	'unclear' => cancelled_meanwhile(array('success' => false, 'unclear' => true, 'error' => 'No answer.'), $lines),
);

// The same where the request ended before its answer.
died($lines);
db("UPDATE orders SET status = 'cancelled', refund_status = 'manual_required'");
older(301);
$out['meanwhile']['died'] = settle(false);

// A refund that came back is the last part of the order's money.
function again_last(array $answer)
{
	shop();
	send(array('cents' => 3000));
	came_back();
	send(array('cents' => 6000));
	answered($answer);

	return booked(pg_refund_attempt_send_again(1, 9));
}

$out['again_last'] = again_last(array());
again_last(array('success' => false, 'unclear' => true, 'error' => 'No answer.'));
$out['again_last_settled'] = settle(true);
again_last(array('amount' => 1000));
$out['again_last_short'] = booked(array('ok' => true, 'code' => ''));

// The refund that came back named lines, and gift cards paid a part: once the
// mug stays on the order, and once nothing does.
foreach (array('again_cards_goods' => array(12 => 2), 'again_cards_empty' => array(11 => 3, 12 => 2, 13 => 2, 14 => 1, 15 => 2)) as $name => $lines) {
	shop(array('total' => 100 * array_sum($lines)));
	db::$card_owed = 400;
	send(array('quantities' => $lines));
	came_back();
	db("UPDATE orders SET status = 'complete'");
	db::$cancels = array();
	$out[$name] = booked(pg_refund_attempt_send_again(1, 9));
}

echo '@@RESULT@@' . json_encode($out + array('told_off' => $off));
