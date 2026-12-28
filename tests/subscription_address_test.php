<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the delivery address of a store-run subscription
 * (includes/fn/subscription_address.php): which address a renewal goes to,
 * who may choose which entry, what a choice writes, and how a tax of another
 * place reaches the amount.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function subscription_address_test_entry(array $over = array())
{
	return array_merge(array('id' => '31', 'user' => '17', 'ship_to_name' => 'myself', 'first_name' => 'Ada', 'last_name' => 'Kaya',
		'address_1' => 'Rue Neuve 4', 'city' => 'Lyon', 'state' => '', 'zip_code' => '69001', 'country' => 'FR', 'phone_number' => '555'), $over);
}

function subscription_address_test_row(array $over = array())
{
	return array_merge(array('id' => '7', 'user_id' => '17', 'status' => 'active', 'product_id' => '44', 'address_book_id' => null, 'ship_to_id' => '60'), $over);
}

// One stored subscription and the address books' entries by id; what was
// written in the order it was written.
function subscription_address_test_io(&$row, array $entries, array &$calls, array $facts = array(), $lock = true)
{
	return array(
		'lock' => function ($id, $wait = 0) use (&$calls, $lock) {
			$calls[] = 'lock';
			return $lock;
		},
		'unlock' => function ($id) use (&$calls) {
			$calls[] = 'unlock';
		},
		'read' => function ($id) use (&$row) {
			return $row;
		},
		'entry' => function ($entry_id) use ($entries) {
			return $entries[$entry_id] ?? null;
		},
		'facts' => function ($row, $entry) use ($facts) {
			return $facts + array('pickup' => false, 'complete' => true, 'delivered' => true);
		},
		'write' => function ($id, $entry_id) use (&$row, &$calls) {
			$calls[] = array('write', $entry_id);
			$row['address_book_id'] = ($entry_id > 0) ? (string) $entry_id : null;
			return true;
		},
		'event' => function ($id, $kind, $detail) use (&$calls) {
			$calls[] = array('event', $kind, $detail);
			return 5;
		},
		'notice' => function ($id) use (&$calls) {
			$calls[] = 'notice';
			return true;
		},
	);
}

function test_subscription_address_chosen_else_the_first_order()
{
	$first = array('id' => '60', 'first_name' => 'Ada', 'address_1' => 'Hauptstr. 1', 'city' => 'Berlin', 'country' => 'DE', 'shipping_method_id' => '2');
	$chosen = subscription_address_test_row(array('address_book_id' => '31'));

	$to = pg_subscription_address_of($chosen, subscription_address_test_entry(), $first, true);
	pg_assert_same(array('chosen', 31, false, 'Rue Neuve 4', '555'), array($to['source'], $to['entry_id'], $to['fell_back'], $to['address']['address_1'], $to['address']['phone_number']));
	pg_assert_same(pg_subscription_address_columns(), array_keys($to['address']), 'the entry without its id and owner');

	$to = pg_subscription_address_of(subscription_address_test_row(), null, $first, true);
	pg_assert_same(array('first_order', 0, false, 'Hauptstr. 1'), array($to['source'], $to['entry_id'], $to['fell_back'], $to['address']['address_1']), 'nothing chosen');

	foreach (array('deleted' => null, 'another customer\'s' => subscription_address_test_entry(array('user' => '18'))) as $why => $entry) {
		$to = pg_subscription_address_of($chosen, $entry, $first, true);
		pg_assert_same(array('first_order', 0, true, 'Hauptstr. 1'), array($to['source'], $to['entry_id'], $to['fell_back'], $to['address']['address_1']), $why);
	}

	$to = pg_subscription_address_of(array('user_id' => '0') + $chosen, subscription_address_test_entry(array('user' => '0')), $first, true);
	pg_assert_same('first_order', $to['source'], 'no account owns no entry');

	pg_assert_same(array('source' => 'none', 'entry_id' => 0, 'fell_back' => false, 'address' => null),
		pg_subscription_address_of($chosen, subscription_address_test_entry(), null, false), 'a digital product goes nowhere');
	pg_assert_same('chosen', pg_subscription_address_of($chosen, subscription_address_test_entry(), null, true)['source'], 'the first recipient is gone');
}

function test_subscription_address_who_may_choose_what()
{
	$row = subscription_address_test_row();
	$entry = subscription_address_test_entry();
	$good = array('pickup' => false, 'complete' => true, 'delivered' => true);

	pg_assert_same('', pg_subscription_address_refusal($row, $entry, false, 17, $good), 'the customer');
	pg_assert_same('', pg_subscription_address_refusal($row, $entry, false, null, $good), 'the shop');
	pg_assert_same('not_found', pg_subscription_address_refusal($row, $entry, false, 18, $good), 'another customer');
	pg_assert_same('not_found', pg_subscription_address_refusal($row, $entry, false, 0, $good), 'nobody signed in');
	pg_assert_same('not_found', pg_subscription_address_refusal(null, $entry, false, null, $good));

	foreach (array(null, array('user' => '18') + $entry) as $other) {
		pg_assert_same('entry', pg_subscription_address_refusal($row, $other, false, null, $good), 'the shop chooses among the customer\'s own too');
	}

	foreach (array('cancelled', 'ended') as $status) {
		pg_assert_same('closed', pg_subscription_address_refusal(array('status' => $status) + $row, $entry, false, 17, $good), $status);
		pg_assert_same('closed', pg_subscription_address_refusal(array('status' => $status) + $row, null, true, 17, array()), $status . ', taken back');
	}

	pg_assert_same('not_sent', pg_subscription_address_refusal(array('ship_to_id' => '0') + $row, $entry, false, 17, $good));
	pg_assert_same('pickup', pg_subscription_address_refusal($row, $entry, false, 17, array('pickup' => true) + $good));
	pg_assert_same('incomplete', pg_subscription_address_refusal($row, $entry, false, 17, array('complete' => false) + $good));
	pg_assert_same('not_delivered', pg_subscription_address_refusal($row, $entry, false, 17, array('delivered' => false) + $good));
	pg_assert_same('', pg_subscription_address_refusal(array('status' => 'paused') + $row, null, true, 17, array()), 'taking it back asks nothing of the entry');

	foreach (array('not_found', 'closed', 'not_sent', 'pickup', 'entry', 'incomplete', 'not_delivered', 'busy') as $code) {
		pg_assert_true(pg_subscription_address_refusal_text($code) !== '', $code . ' has its words');
	}
}

function test_subscription_address_set_writes_the_choice_and_its_event()
{
	$row = subscription_address_test_row();
	$entries = array(31 => subscription_address_test_entry(), 32 => subscription_address_test_entry(array('id' => '32', 'user' => '18')));
	$calls = array();
	$io = subscription_address_test_io($row, $entries, $calls);

	pg_assert_same(array('result' => 'done', 'reason' => '', 'noticed' => true), pg_subscription_address_set(7, 31, 17, 'customer', $io));
	pg_assert_same(array('lock', array('write', 31), array('event', 'address_changed', 'customer'), 'unlock', 'notice'), $calls, 'the notice takes the lock itself');

	$calls = array();
	pg_assert_same('unchanged', pg_subscription_address_set(7, 31, 17, 'customer', $io)['result']);
	pg_assert_same(array('lock', 'unlock'), $calls, 'the same address again writes nothing');

	$calls = array();
	pg_assert_same('entry', pg_subscription_address_set(7, 32, null, 'operator: x (#1)', $io)['result']);
	pg_assert_same(array(), $calls);

	pg_assert_same('done', pg_subscription_address_set(7, 0, null, 'operator: x (#1)', $io)['result']);
	pg_assert_same(array('lock', array('write', 0), array('event', 'address_cleared', 'operator: x (#1)'), 'unlock', 'notice'), $calls);
	pg_assert_same(null, $row['address_book_id']);

	$row['status'] = 'cancelled';
	$calls = array();
	pg_assert_same('closed', pg_subscription_address_set(7, 31, 17, 'customer', $io)['result']);
	pg_assert_same(array(), $calls);

	$row['status'] = 'active';
	pg_assert_same('busy', pg_subscription_address_set(7, 31, 17, 'customer', subscription_address_test_io($row, $entries, $calls, array(), false))['result'], 'a renewal holds the row');
	pg_assert_same(array('lock'), $calls);

	foreach (array('address_changed', 'address_cleared') as $kind) {
		pg_assert_true(pg_subscription_customer_event_label($kind) !== '', $kind . ' is named in the history');
	}
}

// The renewal takes the row's end while the choice waits for the lock.
function test_subscription_address_set_reads_again_inside_the_lock()
{
	$row = subscription_address_test_row();
	$calls = array();
	$io = subscription_address_test_io($row, array(31 => subscription_address_test_entry()), $calls);
	$io['lock'] = function () use (&$row) {
		$row['status'] = 'ended';
		return true;
	};

	pg_assert_same('closed', pg_subscription_address_set(7, 31, 17, 'customer', $io)['result']);
	pg_assert_same(array('unlock'), $calls);
}

// 119,00 with Germany's 19 % moves to France's 20 %, to Switzerland and back:
// until the notice's date the customer pays 119,00 with the tax of the place
// the parcel goes to.
function test_subscription_address_amount_waits_for_the_notice_with_the_new_tax()
{
	$first = array('price' => '10000', 'quantity' => '1', 'tax_total' => '1900', 'tax_rate' => '19.000', 'tax_place' => 'DE|');
	$split = function ($amount, $rate, $place, $last = null, $step = 1, array $line = array()) use ($first) {
		$item = $line + $first + array('today' => array('price' => '10000', 'rate' => (float) $rate, 'step' => $step, 'last' => $last, 'tax_place' => $place));
		$figures = pg_subscription_renewal_figures(array('amount' => (string) $amount), $item);

		return array($figures['price'], $figures['tax'], $figures['total'], pg_subscription_renewal_line_rate($item, $figures));
	};

	pg_assert_same(array(9917, 1983, 11900, 20.0), $split(11900, 20, 'FR|'), 'before the date: the old amount, the new place\'s tax inside it');
	pg_assert_same(array(10000, 2000, 12000, 20.0), $split(12000, 20, 'FR|'), 'from the date on');
	pg_assert_same(array(11900, 0, 11900, 0.0), $split(11900, 0, 'CH|'), 'no tax there');
	pg_assert_same(array(10000, 1900, 11900, 19.0), $split(11900, 19, 'AT|'), 'the same rate: the same line');
	pg_assert_same(array(10000, 1900, 11900, 19.0), $split(11900, 20, 'DE|'), 'the rate changed, not the place: as before');

	$last = array('price' => '10000', 'quantity' => '1', 'tax_total' => '2000', 'tax_rate' => '20.000', 'tax_place' => 'FR|');
	pg_assert_same(array(10084, 1916, 12000, 19.0), $split(12000, 19, 'DE|', $last), 'back home, the amount of France still charged');
	pg_assert_same(array(10000, 2000, 12000, 20.0), $split(12000, 21, 'FR|', $last), 'the last renewal\'s place');

	// A currency without decimals stays in whole units.
	$yen = array('tax_total' => '1000', 'tax_rate' => '10.000', 'price' => '10000');
	pg_assert_same(array(10200, 800, 11000, 8.0), $split(11000, 8, 'KR|', null, 100, $yen), 'whole units');

	$row = array('id' => '7', 'status' => 'active', 'period' => 'monthly', 'amount' => '11900', 'currency' => '', 'next_charge_at' => (string) mktime(10, 0, 0, 3, 31, 2027), 'created_at' => (string) mktime(10, 0, 0, 1, 31, 2027));
	$item = $first + array('today' => array('price' => '10000', 'rate' => 20.0, 'step' => 1));
	pg_assert_same(array('amount' => 12000, 'detail' => '2027-03-31'), pg_subscription_price_notice_plan($row, $item, '10000', null, mktime(10, 0, 0, 3, 1, 2027)), 'told 14 days ahead');
	pg_assert_same(array('amount' => 12000, 'detail' => '2027-04-30'), pg_subscription_price_notice_plan($row, $item, '10000', null, mktime(10, 0, 0, 3, 25, 2027)), 'too near: the payment after');
}

function test_subscription_address_same_place()
{
	$entry = subscription_address_test_entry();

	pg_assert_true(pg_subscription_address_same_place($entry, array('city' => ' LYON', 'phone_number' => '777', 'first_name' => 'Can') + $entry), 'another person or phone there');
	pg_assert_false(pg_subscription_address_same_place($entry, array('address_1' => 'Rue Neuve 5') + $entry));
	pg_assert_false(pg_subscription_address_same_place($entry, null));
}

// The ship_tos row of a renewal: address_1, shipping method and its code.
function subscription_address_test_recipient(array $case)
{
	$lines = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/subscription_address_recipient_run.php') . ' ' . escapeshellarg(json_encode($case)) . ' 2>&1', $lines);
	$answer = json_decode(implode("\n", $lines), true);
	pg_assert_true(is_array($answer), implode("\n", $lines));

	return array_map('strval', (array) $answer);
}

// A courier that takes no post office box is not written on a parcel to one,
// nor a post service that takes only boxes on one to a street.
function test_subscription_address_method_takes_the_kind_of_address()
{
	$courier = array('id' => 2, 'code' => 'COURIER', 'po_box' => 0);
	$post = array('id' => 3, 'code' => 'POST');
	$boxes = array('id' => 2, 'code' => 'COURIER', 'street_address' => 0);

	pg_assert_same(array('PO Box 12', '3', 'POST'), subscription_address_test_recipient(array('entry' => 'PO Box 12', 'methods' => array($courier, $post))), 'to a box');
	pg_assert_same(array('PO Box 12', '0', ''), subscription_address_test_recipient(array('entry' => 'PO Box 12', 'methods' => array($courier, $post, array('id' => 4, 'code' => 'AIR')))), 'several take it: the packer chooses');
	pg_assert_same(array('Oak St 5', '3', 'POST'), subscription_address_test_recipient(array('first' => 'PO Box 9', 'entry' => 'Oak St 5', 'methods' => array($boxes, $post))), 'to a street');
	pg_assert_same(array('Oak St 5', '2', 'COURIER'), subscription_address_test_recipient(array('entry' => 'Oak St 5', 'methods' => array($courier, $post))), 'from street to street');
	pg_assert_same(array('Oak St 5', '2', 'COURIER'), subscription_address_test_recipient(array('entry' => 'Oak St 5', 'methods' => array(array('status' => 'disabled', 'street_address' => 0) + $courier, $post))),
		'the same kind of address keeps the method the customer chose');
}

// The payment service answers after seconds: an entry corrected or removed
// meanwhile does not part the parcel from the place its tax was worked out for.
function test_subscription_address_of_a_renewal_stands_from_the_charge_on()
{
	$courier = array(array('id' => 2, 'code' => 'COURIER'));
	$written = array('Oak St 5', '2', 'COURIER');

	pg_assert_same($written, subscription_address_test_recipient(array('entry' => 'Oak St 5', 'methods' => $courier, 'meanwhile' => 'removed')), 'removed: not to the first order\'s address');
	pg_assert_same($written, subscription_address_test_recipient(array('entry' => 'Oak St 5', 'methods' => $courier, 'meanwhile' => 'Elm St 6')), 'corrected: from the next renewal on');

	pg_assert_contains("'delivery' => pg_subscription_address((int) \$row['id'])", subscription_address_test_source('pg_subscription_renewal_first_order'), 'read before the charge');
	pg_assert_contains("(int) \$item['product_id'], \$first['delivery'] ?? null)", subscription_address_test_source('pg_subscription_renewal_order_write'));
}

function subscription_address_test_source($name)
{
	$function = new ReflectionFunction($name);
	$lines = file($function->getFileName());

	return implode('', array_slice($lines, $function->getStartLine() - 1, $function->getEndLine() - $function->getStartLine() + 1));
}

// The renewal's writer, its mails and the tax all ask the one place.
function test_subscription_address_is_read_by_the_renewal()
{
	$write = subscription_address_test_source('pg_subscription_renewal_order_write');
	pg_assert_contains('pg_subscription_address_write_recipient(', $write);
	pg_assert_contains('$order = pg_subscription_address_order($row, $first[\'order\']);', $write, 'the order and its receipt carry the current e-mail');

	pg_assert_contains('pg_subscription_address_sale(', subscription_address_test_source('pg_subscription_price_today'));
	pg_assert_contains('pg_subscription_address_tax_places(', subscription_address_test_source('pg_subscription_renewal_first_order'));

	$mail = subscription_address_test_source('pg_subscription_mail_send');
	pg_assert_contains('pg_subscription_account_email($row)', $mail);
	pg_assert_contains("'email_address_first'", $mail, 'the account\'s address goes before the contact\'s');
	pg_assert_contains("empty(\$properties['email_address_first'])", subscription_address_test_source('pg_auto_campaigns_write'));
}
