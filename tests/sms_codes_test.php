<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the codes sent by text message (includes/fn/sms_codes.php):
 * keeping one as a hash, checking it once, its binding to a purpose, a
 * subject and a number, the guess limit and the queue options. No database
 * and no provider.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/checkout_source.php');

// A code is six digits, kept only as a hash, used once.
function test_sms_codes_keep_and_check()
{
	for ($i = 0; $i < 20; $i++) {
		pg_assert_true((bool) preg_match('/^[0-9]{6}$/D', pg_sms_code_new()), 'six digits');
	}

	$store = null;
	pg_assert_true(pg_sms_code_keep($store, 'cod', 'order:12', '905321234567', '864209', 1000));
	pg_assert_false(strpos(serialize($store), '864209') !== false, 'only a hash is kept');
	pg_assert_same('code_wrong', pg_sms_code_check($store, 'cod', 'order:12', '905321234567', '654321', 1001), 'wrong code');
	pg_assert_same('code_wrong', pg_sms_code_check($store, 'cod', 'order:12', '905321234567', '', 1001), 'empty code');
	pg_assert_same('', pg_sms_code_check($store, 'cod', 'order:12', '905321234567', ' 864 209 ', 1002), 'spaces are ignored');
	pg_assert_same('code_expired', pg_sms_code_check($store, 'cod', 'order:12', '905321234567', '864209', 1003), 'used once');
}

// A code confirms only what it was sent for, and only the number it went to;
// a check for something else leaves it as it is.
function test_sms_codes_binding()
{
	$store = null;
	pg_sms_code_keep($store, 'cod', 'order:12', '905321234567', '123456', 1000);
	pg_assert_same('code_expired', pg_sms_code_check($store, 'signin', 'order:12', '905321234567', '123456', 1001), 'another purpose');
	pg_assert_same('code_expired', pg_sms_code_check($store, 'cod', 'order:13', '905321234567', '123456', 1001), 'another order');
	pg_assert_same('code_expired', pg_sms_code_check($store, 'cod', 'order:12', '905555555555', '123456', 1001), 'another number');
	pg_assert_same('', pg_sms_code_check($store, 'cod', 'order:12', '905321234567', '123456', 1001), 'the others did not use it up');

	pg_assert_false(pg_sms_code_keep($store, 'other', 'order:12', '905321234567', '123456', 1000), 'unknown purpose');
	pg_assert_false(pg_sms_code_keep($store, 'cod', '', '905321234567', '123456', 1000), 'no subject');
	pg_assert_false(pg_sms_code_keep($store, 'cod', 'order:12', '', '123456', 1000), 'no number');
}

// Ten minutes, a newer code replaces the older, the fifth wrong guess ends it.
function test_sms_codes_lifetime_and_guesses()
{
	$store = null;
	pg_sms_code_keep($store, 'signin', 'user:5', '905321234567', '123456', 1000);
	pg_assert_same('code_expired', pg_sms_code_check($store, 'signin', 'user:5', '905321234567', '123456', 1000 + pg_sms_code_lifetime() + 1), 'too old');
	pg_assert_same(null, $store, 'an old code is dropped');

	pg_sms_code_keep($store, 'signin', 'user:5', '905321234567', '123456', 1000);
	pg_assert_same('code_expired', pg_sms_code_check($store, 'signin', 'user:5', '905321234567', '123456', 999), 'kept in the future');

	pg_sms_code_keep($store, 'signin', 'user:5', '905321234567', '123456', 1000);
	pg_sms_code_keep($store, 'signin', 'user:5', '905321234567', '222222', 1010);
	pg_assert_same('code_wrong', pg_sms_code_check($store, 'signin', 'user:5', '905321234567', '123456', 1011), 'a newer code replaces the older');

	pg_sms_code_keep($store, 'signin', 'user:5', '905321234567', '123456', 1000);

	for ($i = 0; $i < 4; $i++) {
		pg_assert_same('code_wrong', pg_sms_code_check($store, 'signin', 'user:5', '905321234567', '000000', 1001), 'guess ' . ($i + 1));
	}

	pg_assert_same('code_expired', pg_sms_code_check($store, 'signin', 'user:5', '905321234567', '000000', 1001), 'fifth wrong guess ends it');
	pg_assert_same('code_expired', pg_sms_code_check($store, 'signin', 'user:5', '905321234567', '123456', 1001), 'right code after that');

	$store = 'broken';
	pg_assert_same('code_expired', pg_sms_code_check($store, 'signin', 'user:5', '905321234567', '123456', 1001), 'nothing kept');
}

// The queue drops a code it could not send before the code ends, and every
// send has a reference of its own the queue accepts.
function test_sms_codes_queue_options()
{
	$options = pg_sms_code_queue_options('cod', 'order:12', 1000, 'a1b2');
	pg_assert_same(1000 + pg_sms_code_lifetime(), $options['expires_at']);
	pg_assert_same('code:cod:order:12:1000:a1b2', $options['reference']);
	pg_assert_true((bool) preg_match('/^[A-Za-z0-9:._\/-]{1,64}$/D', $options['reference']), 'a reference the queue accepts');

	$other = pg_sms_code_queue_options('cod', 'order:12', 1000, 'c3d4');
	pg_assert_false($options['reference'] === $other['reference'], 'two sends in one second');

	$odd = pg_sms_code_queue_options('signin', 'user:5 x', 1000, 'é1');
	pg_assert_same('code:signin:user:5x:1000:1', $odd['reference'], 'characters the queue refuses are dropped');
}

// The cash-on-delivery code is asked for an offline payment only, never for
// an order put on the member's account, and only while the event is on.
function test_sms_codes_cod_applies()
{
	pg_assert_true(pg_sms_cod_applies('Offline Payment', false, true, true));
	pg_assert_false(pg_sms_cod_applies('Offline Payment', true, true, true), 'on account');
	pg_assert_false(pg_sms_cod_applies('Offline Payment', false, true, false), 'no goods: no code is asked for');
	pg_assert_false(pg_sms_cod_applies('Offline Payment', false, false, true), 'event off');
	pg_assert_false(pg_sms_cod_applies('Credit/Debit Card', false, true, true), 'card');
	pg_assert_false(pg_sms_cod_applies('Pay With Iyzico', false, true, true), 'redirect');
	pg_assert_same('cod_code', pg_sms_code_event('cod'));
	pg_assert_same('', pg_sms_code_event('other'));
}

// Cash on delivery is one rule: an Offline Payment order that hands goods
// over, not put on the ERP account, while the SMS Messages card's cod_code event is on.
function test_sms_codes_order_is_cod()
{
	pg_assert_true(pg_order_is_cod('Offline Payment', false, true, true));
	pg_assert_true(pg_order_is_cod('Offline Payment', 0, true, true), 'erp_on_account 0 as read from the row');
	pg_assert_false(pg_order_is_cod('Offline Payment', true, true, true), 'on account');
	pg_assert_false(pg_order_is_cod('Offline Payment', '1', true, true), 'erp_on_account 1 as read from the row');
	pg_assert_false(pg_order_is_cod('Offline Payment', false, false, true), 'event off: a bank transfer');
	pg_assert_false(pg_order_is_cod('Credit/Debit Card', false, true, true), 'card');
	pg_assert_false(pg_order_is_cod('On Account', false, true, true), 'the checkout choice of the ERP account');
	pg_assert_false(pg_order_is_cod('Offline Payment', false, true, false), 'no goods: a download or a booking');
}

// The event's stored switch decides, never the provider's readiness: an SMS
// provider that goes down must not turn waiting COD orders into bank
// transfers. The texted code keeps its own readiness check.
function test_sms_codes_cod_event_on_ignores_the_provider()
{
	$on = array('cod_code' => array('on' => true, 'text' => ''), 'signin_code' => array('on' => false, 'text' => ''));
	$off = array('cod_code' => array('on' => false, 'text' => ''));

	pg_assert_true(pg_cod_event_on($on), 'on while the provider is down');
	pg_assert_false(pg_cod_event_on($off));
	pg_assert_false(pg_cod_event_on(array()), 'no stored settings');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/cash_on_delivery.php');
	pg_assert_false(strpos($source, 'pg_sms_ready('), 'the COD rule never asks the provider');
	pg_assert_false(strpos($source, 'pg_sms_code_on('), 'nor the code\'s own switch');

	// The code is still sent only while the provider is ready.
	$codes = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/sms_codes.php');
	pg_assert_contains('pg_order_is_cod(', $codes, 'the code reads the one rule');
	pg_assert_contains('!pg_sms_ready()', $codes);
}

// The SQL twin keeps the same orders as the pure rule.
function test_sms_codes_order_is_cod_sql()
{
	pg_assert_same('(0 = 1)', pg_order_is_cod_sql(false, true));
	pg_assert_same("((orders.payment_method = 'Offline Payment') AND (orders.erp_on_account = 0) AND " . pg_order_hands_over_sql() . ")", pg_order_is_cod_sql(true, true));
	pg_assert_same("((o.payment_method = 'Offline Payment') AND " . pg_order_hands_over_sql('o') . ")", pg_order_is_cod_sql(true, false, 'o'), 'no erp_on_account column: nothing is on account');
	pg_assert_contains('(handed.order_id = o.id) AND (handed.ship_to_id > 0)', pg_order_hands_over_sql('o'), 'a line that points to a recipient');
}

// What is left to collect: the total until paid_at is set, plus what the
// gift cards left unpaid; never below 0.
function test_sms_codes_cod_remainder()
{
	pg_assert_same(15000, pg_order_cod_remainder(array('total' => 15000, 'paid_at' => 0)));
	pg_assert_same(0, pg_order_cod_remainder(array('total' => 15000, 'paid_at' => 1765000000)), 'marked paid');
	pg_assert_same(17550, pg_order_cod_remainder(array('total' => '15000', 'paid_at' => '0', 'gift_card_short' => '2550')), 'the gift cards\' short part');
	pg_assert_same(2550, pg_order_cod_remainder(array('total' => 15000, 'paid_at' => 1765000000, 'gift_card_short' => 2550)));
	pg_assert_same(1000, pg_order_cod_remainder(array('total' => '999.6', 'paid_at' => 0)), 'rounded, never cut');
	pg_assert_same(0, pg_order_cod_remainder(array('total' => -5, 'paid_at' => 0)));
	pg_assert_same(0, pg_order_cod_remainder(array()));
}

// A part the customer paid ahead (a receipt on the order's ERP invoice) is
// not collected a second time at the door.
function test_sms_codes_cod_remainder_less_what_was_received()
{
	pg_assert_same(10000, pg_order_cod_remainder(array('total' => 15000, 'paid_at' => 0, 'received' => 5000)));
	pg_assert_same(12550, pg_order_cod_remainder(array('total' => 15000, 'paid_at' => 0, 'gift_card_short' => 2550, 'received' => 5000)), 'with the gift cards\' short part');
	pg_assert_same(0, pg_order_cod_remainder(array('total' => 15000, 'paid_at' => 0, 'received' => 16000)), 'never below 0');
	pg_assert_same(2550, pg_order_cod_remainder(array('total' => 15000, 'paid_at' => 1765000000, 'gift_card_short' => 2550, 'received' => 15000)), 'a recorded payment: the receipts are that payment');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/shipment_labels.php');
	pg_assert_contains("\$order['received'] = pg_order_erp_received((int) \$order_id);", $source, 'the label reads the receipts');
	pg_assert_contains("\$order['returned'] = pg_order_erp_returned((int) \$order_id);", $source, 'and the goods taken back on a return invoice');
	pg_assert_same(10000, pg_order_cod_remainder(array('total' => 15000, 'paid_at' => 0, 'received' => 0, 'returned' => 5000)), 'the carrier collects what is left');
}

// Only money: the gift card's own settlement is off orders.total already.
function test_sms_codes_cod_received_sql()
{
	if (!extension_loaded('pdo_sqlite')) {
		pg_assert_true(true, 'no SQLite here');
		return;
	}

	$pdo = new PDO('sqlite::memory:');
	$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
	$pdo->exec("CREATE TABLE orders (id INTEGER, erp_invoice_id INTEGER)");
	$pdo->exec("CREATE TABLE erp_settlements (invoice_id INTEGER, account_txn_id INTEGER, amount INTEGER)");
	$pdo->exec("CREATE TABLE erp_account_transactions (id INTEGER, doc_type TEXT)");
	$pdo->exec("INSERT INTO orders VALUES (1, 9), (2, 0), (3, 10)");
	$pdo->exec("INSERT INTO erp_account_transactions VALUES (1, 'gift_card'), (2, 'receipt'), (3, 'receipt')");
	$pdo->exec("INSERT INTO erp_settlements VALUES (9, 1, 2000), (9, 2, 3000), (9, 3, 500), (0, 3, 700)");

	pg_assert_same(3500, (int) $pdo->query(pg_order_erp_received_sql(1))->fetchColumn());
	pg_assert_same(0, (int) $pdo->query(pg_order_erp_received_sql(2))->fetchColumn(), 'no invoice');
	pg_assert_same(0, (int) $pdo->query(pg_order_erp_received_sql(3))->fetchColumn(), 'nothing received');
}

// A request without the session's token sends nothing.
function test_sms_codes_token()
{
	pg_assert_true(pg_sms_code_token_ok('abc123', 'abc123'));
	pg_assert_false(pg_sms_code_token_ok('abc123', 'abc124'), 'another token');
	pg_assert_false(pg_sms_code_token_ok('abc123', ''), 'no token');
	pg_assert_false(pg_sms_code_token_ok('', ''), 'no session token');
	pg_assert_false(pg_sms_code_token_ok('abc123', array('abc123')), 'an array');
	pg_assert_false(pg_sms_code_token_ok(null, null), 'no session');
}

// The session wrapper: the order's stored number decides, a missing or
// wrong code is refused, and the right one is used once.
function test_sms_codes_verify_in_session()
{
	$saved = isset($_SESSION) ? $_SESSION : null;
	$_SESSION = array('software' => array());

	pg_assert_same('number', pg_sms_code_verify('cod', 'order:7', '0212 555 12 12', '123456'), 'landline');
	pg_assert_same('code_missing', pg_sms_code_verify('cod', 'order:7', '0532 123 45 67', ' '));
	pg_assert_same('code_expired', pg_sms_code_verify('cod', 'order:7', '0532 123 45 67', '123456'), 'none sent');

	pg_sms_code_keep($_SESSION['software']['sms_code']['cod'], 'cod', 'order:7', '905321234567', '123456', time());
	pg_assert_same('code_expired', pg_sms_code_verify('cod', 'order:7', '0533 123 45 67', '123456'), 'another number');
	pg_assert_same('code_wrong', pg_sms_code_verify('cod', 'order:7', '0532 123 45 67', '654321'));
	pg_assert_same('', pg_sms_code_verify('cod', 'order:7', '0532 123 45 67', '123456'));
	pg_assert_same('code_expired', pg_sms_code_verify('cod', 'order:7', '0532 123 45 67', '123456'), 'used');

	$_SESSION = $saved;
}

// Sends are limited per subject, number and address; the number shown keeps
// only its last two digits.
function test_sms_codes_limits_and_mask()
{
	$limits = pg_sms_code_limits();
	pg_assert_same(array(3, 600), $limits['subject']);
	pg_assert_true($limits['number'][0] > 0 && $limits['address'][0] >= $limits['number'][0]);
	pg_assert_same('•••• 67', pg_sms_code_masked('905321234567'));
	pg_assert_same('', pg_sms_code_masked('12'));
}

// The sign-in code is offered to a member with a second factor and a mobile
// number, while the event is on; never to staff, never as a factor of its own.
function test_sms_codes_signin_offered()
{
	pg_assert_true(pg_sms_signin_offered(3, true, true, '905321234567'));
	pg_assert_true(pg_sms_signin_offered('3', true, true, '905321234567'), 'role as read from the database');
	foreach (array(0, 1, 2) as $role) {
		pg_assert_false(pg_sms_signin_offered($role, true, true, '905321234567'), 'staff role ' . $role);
	}
	pg_assert_false(pg_sms_signin_offered(3, false, true, '905321234567'), 'no factor');
	pg_assert_false(pg_sms_signin_offered(3, true, false, '905321234567'), 'event off');
	pg_assert_false(pg_sms_signin_offered(3, true, true, ''), 'no mobile number');
	pg_assert_same('signin_code', pg_sms_code_event('signin'));
}

// The screen shows the code field only while a code for this account was
// sent in the session and still works; a sign-in code never checks an order.
function test_sms_codes_signin_sent()
{
	$saved = isset($_SESSION) ? $_SESSION : null;
	$_SESSION = array('software' => array());

	pg_assert_false(pg_sms_signin_sent(5, '905321234567'), 'none');
	pg_sms_code_keep($_SESSION['software']['sms_code']['signin'], 'signin', 'user:5', '905321234567', '123456', time());
	pg_assert_true(pg_sms_signin_sent(5, '905321234567'));
	pg_assert_false(pg_sms_signin_sent(6, '905321234567'), 'another account');
	pg_assert_same('code_expired', pg_sms_code_verify('cod', 'user:5', '0532 123 45 67', '123456'), 'another purpose');
	pg_assert_same('', pg_sms_code_verify('signin', 'user:5', '0532 123 45 67', '123456'));
	pg_assert_false(pg_sms_signin_sent(5, '905321234567'), 'used');

	pg_sms_code_keep($_SESSION['software']['sms_code']['signin'], 'signin', 'user:5', '905321234567', '123456', time() - pg_sms_code_lifetime() - 1);
	pg_assert_false(pg_sms_signin_sent(5, '905321234567'), 'too old');

	$_SESSION = $saved;
}

// The code goes to the number the session keeps it for: E.164 digits handed
// to the queue with their plus. Bare, a foreign number is refused (44…) or
// read as a Turkish mobile (Cuba's 53 5…).
function test_sms_codes_queued_with_plus()
{
	pg_assert_same('', pg_sms_number('447911123456'), 'bare foreign digits are no number');
	pg_assert_same('905351234567', pg_sms_number('5351234567'), 'bare Cuban digits read as Turkish');
	pg_assert_same('5351234567', pg_sms_number(pg_sms_dial('5351234567')));

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/sms_codes.php');
	pg_assert_contains('pg_sms_enqueue(pg_sms_dial($number), ', $source);
}

// A right cash-on-delivery code is not used up by a submit that the offer
// check or the stock hold sends back: the code is checked after the offers
// are asked again, and given back when the units cannot be held.
function test_sms_codes_cod_checked_after_the_order_checks()
{
	$source = pg_test_checkout_source('submit_order.php');
	$verify = strpos($source, "pg_sms_code_verify('cod'");
	$offers = strpos($source, 'pg_order_offer_use_check(');
	$hold = strpos($source, 'pg_stock_hold_place(');
	pg_assert_true(($verify !== false) && ($offers !== false) && ($hold !== false), 'the three checks are there');
	pg_assert_true($verify > $offers, 'the code is checked after the offers');

	$hold_failed = substr($source, $hold, (int) strpos($source, 'exit();', $hold) - $hold);
	pg_assert_contains("\$_SESSION['software']['sms_code']['cod'] = \$sms_code_kept;", $hold_failed, 'a units refusal gives the code back');
}

// A code sent to the account's earlier mobile number is no longer shown as
// sent once the contact's number changed: it can only read as expired.
function test_sms_codes_signin_sent_to_the_number()
{
	$saved = isset($_SESSION) ? $_SESSION : null;
	$_SESSION = array('software' => array());

	pg_sms_code_keep($_SESSION['software']['sms_code']['signin'], 'signin', 'user:5', '905321234567', '123456', time());
	pg_assert_true(pg_sms_signin_sent(5, '905321234567'));
	pg_assert_false(pg_sms_signin_sent(5, '905555555556'), 'the number changed since');
	pg_assert_same('code_expired', pg_sms_code_verify('signin', 'user:5', '0555 555 55 56', '123456'), 'and the code reads as expired');

	$_SESSION = $saved;
}
