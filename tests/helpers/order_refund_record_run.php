<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs what becomes of a refund that got no clear answer, over the shop of
 * tests/helpers/order_refund_rights_run.php (the real modules, an SQLite
 * database held in memory): when it is offered to be recorded, what the
 * recording books and takes back, and what is refused. Prints the stories as
 * JSON after @@RESULT@@.
 *
 * Not a test file: tests/order_refund_record_test.php runs it as a process of
 * its own.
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

function the_order() { return db_item("SELECT * FROM orders WHERE id = 5"); }
function offer() { return pg_order_refund_unclear(the_order()); }

function answered(array $answer) { db::$answer = $answer; }
function no_clear_answer() { answered(array('success' => false, 'unclear' => true, 'error' => 'No answer.')); }

function booked(array $done)
{
	return array('ok' => $done['ok'], 'code' => $done['code'], 'calls' => count(db::$asked), 'refunded' => the_order()['refunded_amount'],
		'amounts' => db_values("SELECT amount_cents FROM order_refunds"), 'notes' => db_values("SELECT notes FROM order_refunds")) + held();
}

function ask(array $ask)
{
	return $ask + array('cents' => null, 'user' => array(), 'refunded_was' => null);
}

function send(array $ask) { return booked(pg_order_refund_send(5, ask($ask))); }

// As the box posts it: with the refund it offered.
function record(array $ask, $id = null)
{
	return booked(pg_order_refund_record(5, ask($ask), array('id' => ($id === null) ? (offer()['id'] ?? 0) : $id)));
}

// A shop whose refund got no clear answer.
function unclear_shop(array $order = array(), array $ask = array('cents' => 100))
{
	shop($order);
	no_clear_answer();
	send($ask);
}

$out = array();

shop();
$out['offers']['no_refund'] = offer();
send(array('cents' => 100));
$out['offers']['paid'] = offer();
db("UPDATE order_refunds SET created_at = '-1 hour'");
no_clear_answer();
send(array('cents' => 100));
$out['offers']['paid_then_unclear'] = offer();

shop();
answered(array('success' => false, 'error' => 'No.'));
send(array('cents' => 100));
$out['offers']['refused'] = offer();

unclear_shop();
$out['offers']['unclear'] = offer();
answered(array('success' => false, 'error' => 'No.'));
send(array('cents' => 100));
$out['offers']['then_refused'] = offer();
answered(array());
send(array('cents' => 100));
$out['offers']['then_paid'] = offer();

unclear_shop();
record(array('cents' => 100));
$out['offers']['recorded'] = offer();
// A clock put back an hour, as at the end of summer time.
db("UPDATE order_refunds SET created_at = '-1 hour'");
$out['offers']['recorded_clock_back'] = offer();

foreach (array('cancelled' => "status = 'cancelled'", 'nothing_left' => 'refunded_amount = total', 'other_order' => "order_number = '05'") as $name => $change) {
	unclear_shop();
	db("UPDATE orders SET " . $change);
	$out['offers'][$name] = offer();
}

unclear_shop();
db("UPDATE log SET log_timestamp = log_timestamp - " . (PG_ORDER_REFUND_UNCLEAR_OFFER + 60));
$out['offers']['long_ago'] = offer();

// The same lines, sent and answered, and recorded after no answer.
$lines = array('quantities' => array(11 => 1, 12 => 1, 13 => 1));
shop();
$out['sent'] = send($lines);
unclear_shop(array(), $lines);
$out['by_lines'] = record($lines);

unclear_shop(array(), $lines);
$press = array('refunded_was' => 0, 'quantities' => $lines['quantities']);
$id = offer()['id'];
$out['twice'] = array(record($press, $id), record($press, $id));
$out['again'] = record($lines, $id);

shop();
$out['never_offered'] = array('before' => '0') + record(array('cents' => 100), 1);
send(array('cents' => 100));
$out['after_paid'] = array('before' => '100') + record(array('cents' => 100), 1);
unclear_shop();
$out['other_id'] = array('before' => '0') + record(array('cents' => 100), 999);

unclear_shop();
$out['too_much'] = record(array('cents' => 9001));

// 120.00 of goods, 30.00 of it paid by gift card: total is the payment's part.
unclear_shop(array('total' => 9000));
$out['card_part'] = record(array('cents' => 12000));
$out['card_part_whole'] = record(array('cents' => 9000));

unclear_shop(array('total' => 500000, 'charged_currency' => 'JPY'), array('cents' => 100000));
$out['yen_part'] = record(array('cents' => 100050));
$out['yen'] = record(array('cents' => 100000));
unclear_shop(array('total' => 5000, 'charged_currency' => 'KWD'), array('cents' => 1235));
$out['dinar'] = record(array('cents' => 1235));

// The third card was used after the refund.
unclear_shop(array(), array('quantities' => array(11 => 3)));
db("UPDATE gift_cards SET balance = 4000 WHERE id = 3");
$all = array('quantities' => array(11 => 3));
$source = pg_order_refund_source(5, array());
$out['used'] = array(
	'send' => send($all),
	'box' => pg_order_refund_back_texts(5, $source, $all['quantities'], true),
	'box_send' => pg_order_refund_back_texts(5, $source, $all['quantities']),
	'record' => record($all),
);

shop();
$out['spent'] = array('none' => pg_order_refund_cards_spent_texts(5));
db("UPDATE gift_cards SET balance = 4000 WHERE id = 3");
$out['spent']['one'] = array_map('PgRefundRights\\lang', pg_order_refund_cards_spent_texts(5));
$out['spent']['whole'] = send(array('cents' => 9000));

echo '@@RESULT@@' . json_encode($out);
