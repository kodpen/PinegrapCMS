<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the pure rules of store-run subscriptions
 * (includes/fn/subscriptions.php) and the recurring part of the payment
 * driver contract (includes/payments/driver.php): period arithmetic at month
 * ends and in leap years, the 1/3/7-day retry ladder, the status moves that
 * are allowed and refused, which events the unique key de-duplicates, and
 * that a card token is never kept unsealed.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/php_run.php');

// A sealed value in the shape encrypt_string_with_iv() gives: ciphertext and
// a 16-byte IV, both base64, joined by a colon.
function subscriptions_test_sealed()
{
	return base64_encode(str_repeat('c', 32)) . ':' . base64_encode(str_repeat('i', 16));
}

function subscriptions_test_line(array $over = array())
{
	return array_merge(array(
		'order' => array('id' => '501', 'user_id' => '17'),
		'item'  => array('id' => '9001', 'product_id' => '44', 'price' => '14990', 'quantity' => '1', 'tax_total' => '2698'),
	), $over);
}

function test_subscription_period_month_end_keeps_the_anchor_day()
{
	$jan31 = mktime(10, 30, 0, 1, 31, 2027);
	$feb28 = pg_subscription_next_charge_at($jan31, 'monthly', 31);

	pg_assert_same(date('Y-m-d H:i', mktime(10, 30, 0, 2, 28, 2027)), date('Y-m-d H:i', $feb28), 'January 31 renews on the last day of February');
	pg_assert_same('2027-03-31', date('Y-m-d', pg_subscription_next_charge_at($feb28, 'monthly', 31)), 'the anchor day comes back in March');
	pg_assert_same('2027-04-30', date('Y-m-d', pg_subscription_next_charge_at(mktime(9, 0, 0, 3, 31, 2027), 'monthly', 31)));
	pg_assert_same('2027-02-15', date('Y-m-d', pg_subscription_next_charge_at(mktime(9, 0, 0, 1, 15, 2027), 'monthly', 15)));
}

function test_subscription_period_leap_years()
{
	pg_assert_same('2028-02-29', date('Y-m-d', pg_subscription_next_charge_at(mktime(9, 0, 0, 1, 31, 2028), 'monthly', 31)), 'a leap February has 29 days');
	pg_assert_same('2029-02-28', date('Y-m-d', pg_subscription_next_charge_at(mktime(9, 0, 0, 2, 29, 2028), 'yearly', 29)), 'February 29 renews on the 28th in a common year');
	pg_assert_same('2032-02-29', date('Y-m-d', pg_subscription_next_charge_at(mktime(9, 0, 0, 2, 28, 2031), 'yearly', 29)), 'and on the 29th again in the next leap year');
	pg_assert_same('2028-08-31', date('Y-m-d', pg_subscription_next_charge_at(mktime(9, 0, 0, 2, 29, 2028), 'twice_yearly', 31)));
	pg_assert_same('2028-05-31', date('Y-m-d', pg_subscription_next_charge_at(mktime(9, 0, 0, 2, 29, 2028), 'quarterly', 31)));
}

function test_subscription_period_day_based_and_unknown()
{
	$from = mktime(12, 0, 0, 2, 25, 2028);

	pg_assert_same('2028-03-03', date('Y-m-d', pg_subscription_next_charge_at($from, 'weekly')));
	pg_assert_same('2028-03-10', date('Y-m-d', pg_subscription_next_charge_at($from, 'every_two_weeks')));
	pg_assert_same('2028-03-11', date('Y-m-d', pg_subscription_next_charge_at($from, 'twice_monthly')));
	pg_assert_same('2028-03-24', date('Y-m-d', pg_subscription_next_charge_at($from, 'every_four_weeks')));
	pg_assert_same(0, pg_subscription_next_charge_at($from, 'fortnightly'), 'an unknown period gives no date');
	pg_assert_same(0, pg_subscription_next_charge_at(0, 'monthly'), 'no start, no date');
}

function test_subscription_period_from_legacy_names()
{
	pg_assert_same('monthly', pg_subscription_period_from_legacy('Monthly'));
	pg_assert_same('twice_yearly', pg_subscription_period_from_legacy('Twice every Year'));
	pg_assert_same('twice_monthly', pg_subscription_period_from_legacy('Twice every Month'));
	pg_assert_same('', pg_subscription_period_from_legacy('Daily'));

	foreach (array_keys(pg_subscription_periods()) as $period) {
		pg_assert_true(strlen($period) <= 16, $period . ' fits subscriptions.period');
	}
}

function test_subscription_retry_ladder_is_one_three_seven_days()
{
	pg_assert_same(1, pg_subscription_retry_delay_days(1), 'first failure: a day later');
	pg_assert_same(3, pg_subscription_retry_delay_days(2));
	pg_assert_same(7, pg_subscription_retry_delay_days(3));
	pg_assert_same(0, pg_subscription_retry_delay_days(4), 'the ladder ends after the third retry');
	pg_assert_same(0, pg_subscription_retry_delay_days(0), 'no failure, no retry');

	$failed = mktime(3, 0, 0, 2, 27, 2028);
	pg_assert_same('2028-03-01 03:00', date('Y-m-d H:i', pg_subscription_retry_at($failed, 2)), 'three days across a leap day');
	pg_assert_same(0, pg_subscription_retry_at($failed, 4));
}

function test_subscription_transitions_allowed_and_refused()
{
	$allowed = array(
		array('active', 'past_due'), array('active', 'paused'), array('active', 'cancelled'), array('active', 'ended'),
		array('past_due', 'active'), array('past_due', 'paused'), array('past_due', 'cancelled'), array('past_due', 'ended'),
		array('paused', 'active'), array('paused', 'cancelled'), array('paused', 'ended'),
		array('cancelled', 'ended'),
	);

	foreach ($allowed as $move) {
		pg_assert_true(pg_subscription_transition_allowed($move[0], $move[1]), $move[0] . ' -> ' . $move[1]);
	}

	$refused = array(
		array('paused', 'past_due'), array('cancelled', 'active'), array('cancelled', 'past_due'),
		array('ended', 'active'), array('ended', 'cancelled'), array('active', 'active'),
		array('active', 'deleted'), array('', 'active'),
	);

	foreach ($refused as $move) {
		pg_assert_false(pg_subscription_transition_allowed($move[0], $move[1]), $move[0] . ' -> ' . $move[1]);
	}
}

function test_subscription_transition_fields()
{
	$now = 1900000000;
	$row = array('status' => 'past_due', 'retry_count' => '2', 'cancelled_at' => '0', 'ended_at' => '0');

	$back = pg_subscription_transition_fields($row, 'active', $now);
	pg_assert_same(array('status' => 'active', 'updated_at' => $now, 'retry_count' => 0), $back, 'paid again: the ladder starts over');

	$cancel = pg_subscription_transition_fields($row, 'cancelled', $now);
	pg_assert_same($now, $cancel['cancelled_at']);

	$end = pg_subscription_transition_fields(array('status' => 'cancelled', 'cancelled_at' => '1800000000'), 'ended', $now);
	pg_assert_same(array('status' => 'ended', 'updated_at' => $now, 'ended_at' => $now), $end, 'the cancel time stays');

	pg_assert_same(null, pg_subscription_transition_fields(array('status' => 'ended'), 'active', $now), 'a refused move writes nothing');
}

function test_subscription_resume_moves_a_passed_charge_date()
{
	$created = mktime(12, 0, 0, 1, 1, 2027);
	$feb = mktime(12, 0, 0, 2, 1, 2027);
	$now = mktime(12, 0, 0, 3, 28, 2027);
	$paused = array('status' => 'paused', 'retry_count' => '0', 'period' => 'monthly', 'created_at' => (string) $created, 'next_charge_at' => (string) $feb);

	$resumed = pg_subscription_transition_fields($paused, 'active', $now);
	pg_assert_same(pg_subscription_renewal_next_at($created, 'monthly', $now), $resumed['next_charge_at'], 'the next series date after now');
	pg_assert_same((int) date('Ymd', mktime(12, 0, 0, 4, 1, 2027)), (int) date('Ymd', $resumed['next_charge_at']), 'resumed 28 March: next charge 1 April, nothing due today');

	$ahead = $paused;
	$ahead['next_charge_at'] = (string) mktime(12, 0, 0, 4, 1, 2027);
	pg_assert_false(isset(pg_subscription_transition_fields($ahead, 'active', $now)['next_charge_at']), 'a date still to come stays');

	$unknown = $paused;
	$unknown['next_charge_at'] = '0';
	pg_assert_false(isset(pg_subscription_transition_fields($unknown, 'active', $now)['next_charge_at']), 'no date stays no date');

	$past_due = $paused;
	$past_due['status'] = 'past_due';
	pg_assert_false(isset(pg_subscription_transition_fields($past_due, 'active', $now)['next_charge_at']), 'a paid retry is not a resume: the renewal sets its date');
}

// A line that started later is charged on its start date's series, not the
// order day's (pg_subscription_renewal_plan()): a resume must land on that
// series too, or the customer is charged on the order day's date and again
// on the start date's a few days later.
function test_subscription_resume_keeps_a_later_start_series()
{
	$created = mktime(12, 0, 0, 1, 3, 2027);
	$now = mktime(12, 0, 0, 3, 25, 2027);
	$paused = array('status' => 'paused', 'retry_count' => '0', 'period' => 'monthly', 'created_at' => (string) $created,
		'next_charge_at' => (string) mktime(0, 0, 0, 2, 20, 2027), 'recurring_start_date' => '2027-01-20');

	$resumed = pg_subscription_transition_fields($paused, 'active', $now);
	pg_assert_same(mktime(0, 0, 0, 4, 20, 2027), $resumed['next_charge_at'], 'resumed 25 March: next charge 20 April, the start date series');

	$plan = pg_subscription_renewal_plan(array('status' => 'active', 'period' => 'monthly', 'created_at' => (string) $created), 'paid', array(), $resumed['next_charge_at'], array('recurring_start_date' => '2027-01-20'));
	pg_assert_same(mktime(0, 0, 0, 5, 20, 2027), $plan['fields']['next_charge_at'], 'the renewal on that date moves one period, never a second charge in the month');

	$today_start = $paused;
	$today_start['recurring_start_date'] = '2027-01-03';
	pg_assert_same(pg_subscription_renewal_next_at($created, 'monthly', $now), pg_subscription_transition_fields($today_start, 'active', $now)['next_charge_at'], 'a line started on the order day keeps the order day series');
}

function test_subscription_event_dedupe_only_by_webhook_id()
{
	$store = pg_subscription_event_row(5, 'renewed', 900, 17688, '', 'Charged', 1900000000);
	pg_assert_same(null, $store['remote_event_id'], 'a store-side event keeps NULL, so the unique key never refuses it');
	pg_assert_same(null, pg_subscription_event_row(5, 'renewed', 901, 17688, '   ', '', 1900000000)['remote_event_id']);

	$hook = pg_subscription_event_row(5, 'renewed', 0, 0, ' evt_1AbC ', '', 1900000000);
	pg_assert_same('evt_1AbC', $hook['remote_event_id'], 'a webhook id is kept as the service sent it');
	pg_assert_same(100, strlen(pg_subscription_event_row(5, 'x', 0, 0, str_repeat('e', 140), '', 1)['remote_event_id']));

	pg_assert_same(255, mb_strlen(pg_subscription_event_row(5, 'x', 0, 0, '', str_repeat('ş', 300), 1)['detail']), 'detail fits its column');
	pg_assert_same(null, pg_subscription_event_row(5, 'Not A Kind', 0, 0, '', '', 1), 'a kind is a short lowercase name');
	pg_assert_same(null, pg_subscription_event_row(0, 'renewed', 0, 0, '', '', 1), 'an event belongs to a subscription');
	pg_assert_same(0, pg_subscription_event_row(5, 'failed', 0, -5, '', '', 1)['amount'], 'no negative amount in an unsigned column');
}

function test_subscription_card_ref_never_stored_unsealed()
{
	pg_assert_false(defined('ENCRYPTION_KEY'), 'no site key in the test runner');
	pg_assert_same('', pg_subscription_card_ref_seal('card_tok_123'), 'without a key nothing is sealed');

	$line = subscriptions_test_line();
	$refused = pg_subscription_row_from_order_line($line['order'], $line['item'], 'iyzico', 'monthly', 'TRY', 'card_tok_123', '4242', 1900000000);
	pg_assert_same(null, $refused, 'a plain token is refused, never written');
	pg_assert_same(null, pg_subscription_row_from_order_line($line['order'], $line['item'], 'iyzico', 'monthly', 'TRY', '', '4242', 1900000000), 'store mode needs a token');

	pg_assert_true(pg_subscription_card_ref_is_sealed(subscriptions_test_sealed()));
	pg_assert_false(pg_subscription_card_ref_is_sealed('pm_1N2b3C:abc'));
	pg_assert_false(pg_subscription_card_ref_is_sealed(str_repeat('A', 240) . ':' . base64_encode(str_repeat('i', 16))), 'longer than the column');
}

function test_subscription_row_from_order_line()
{
	$line = subscriptions_test_line(array('item' => array('id' => '9001', 'product_id' => '44', 'price' => '14990', 'quantity' => '2', 'tax_total' => '5396')));
	$sealed = subscriptions_test_sealed();
	$now = mktime(14, 0, 0, 1, 31, 2027);

	$row = pg_subscription_row_from_order_line($line['order'], $line['item'], 'stripe', 'monthly', 'try', $sealed, '4242', $now);

	pg_assert_same(17, $row['user_id']);
	pg_assert_same(44, $row['product_id']);
	pg_assert_same(501, $row['order_id']);
	pg_assert_same(9001, $row['order_item_id']);
	pg_assert_same('stripe', $row['driver']);
	pg_assert_same('', $row['remote_id'], 'store mode keeps no remote id');
	pg_assert_same('active', $row['status']);
	pg_assert_same(35376, $row['amount'], 'the line: unit price times quantity plus the line tax');
	pg_assert_same('TRY', $row['currency']);
	pg_assert_same('2027-02-28', date('Y-m-d', $row['next_charge_at']));
	pg_assert_same($sealed, $row['card_ref']);
	pg_assert_same('4242', $row['card_last4']);
	pg_assert_same(0, $row['retry_count']);

	pg_assert_same('', pg_subscription_row_from_order_line($line['order'], $line['item'], 'stripe', 'monthly', 'TRY', $sealed, '42x', $now)['card_last4'], 'only four digits are kept');
	pg_assert_same(null, pg_subscription_row_from_order_line($line['order'], $line['item'], 'stripe', 'daily', 'TRY', $sealed, '4242', $now), 'unknown period');
	pg_assert_same(null, pg_subscription_row_from_order_line($line['order'], $line['item'], 'stripe', 'monthly', 'TL', $sealed, '4242', $now), 'currency is three letters');
	pg_assert_same(null, pg_subscription_row_from_order_line(array('id' => '0'), $line['item'], 'stripe', 'monthly', 'TRY', $sealed, '4242', $now), 'a paid order is needed');
}

function test_subscription_driver_recurring_mode()
{
	pg_assert_same(array('store', 'psp'), pg_payment_recurring_modes());
	pg_assert_same('store', pg_payment_recurring_mode_declared(array('installments', 'recurring' => 'store')));
	pg_assert_same('psp', pg_payment_recurring_mode_declared(array('recurring' => array('mode' => 'psp'))));
	pg_assert_same('', pg_payment_recurring_mode_declared(array('recurring')), 'recurring without a mode is not offered');
	pg_assert_same('', pg_payment_recurring_mode_declared(array('recurring' => 'cron')));
	pg_assert_same('', pg_payment_recurring_mode_declared(null));

	pg_assert_same(array('installments', 'recurring'), pg_payment_capabilities_normalize(array('installments', 'recurring' => 'store')), 'a mode declares the capability');
	pg_assert_same(array('installments'), pg_payment_capabilities_normalize(array('installments', 'recurring')), 'without a mode it does not');
	pg_assert_same(array('wallets'), pg_payment_capabilities_normalize(array('wallets', 'teleport' => 'store')));
}

function test_subscription_driver_operations_declared_not_supported_by_default()
{
	$operations = pg_payment_operations();

	foreach (array('charge_renewal', 'update_card', 'subscription_cancel') as $operation) {
		pg_assert_same(1, $operations[$operation] ?? null, $operation . ' takes the subscription');
	}

	pg_assert_same('This payment method is not available.', pg_payment_call('no_such_driver', 'charge_renewal', array(array()))['error']);

	pg_assert_true(pg_payment_answer('charge_renewal', array('success' => true, 'status' => 'paid', 'transaction_id' => 'x'))['success']);
	pg_assert_false(pg_payment_answer('charge_renewal', array('success' => true, 'status' => 'refunded'))['success'], 'a renewal is a charge');
	pg_assert_true(pg_payment_answer('update_card', array('success' => true, 'status' => 'redirect', 'redirect_url' => 'https://pay.example/card'))['success'], 'the card is updated on the service\'s page');
	pg_assert_true(pg_payment_answer('subscription_cancel', array('success' => true, 'status' => 'cancelled'))['success']);
	pg_assert_same('tok_9', pg_payment_answer('authorize', array('success' => true, 'status' => 'paid', 'card_ref' => ' tok_9 '))['card_ref'], 'the stored card\'s token comes back as card_ref');
	pg_assert_same('', pg_payment_answer('authorize', array('success' => true, 'status' => 'paid', 'card_ref' => str_repeat('t', 200)))['card_ref'], 'a token too long to seal is not kept');
}

function subscriptions_test_checkout_lines()
{
	return array(
		array('order_item_id' => '9001', 'product_id' => '44', 'recurring' => '1', 'price' => '14990', 'quantity' => '1', 'tax_total' => '2698', 'recurring_payment_period' => 'Monthly', 'recurring_start_date' => '2027-01-31'),
		array('order_item_id' => '9002', 'product_id' => '45', 'recurring' => '0', 'price' => '5000', 'quantity' => '1', 'tax_total' => '0', 'recurring_payment_period' => '', 'recurring_start_date' => '0000-00-00'),
		array('order_item_id' => '9003', 'product_id' => '46', 'recurring' => '1', 'price' => '9900', 'quantity' => '2', 'tax_total' => '0', 'recurring_payment_period' => 'Yearly', 'recurring_start_date' => '0000-00-00'),
		array('order_item_id' => '9004', 'product_id' => '47', 'recurring' => '1', 'price' => '0', 'quantity' => '1', 'tax_total' => '0', 'recurring_payment_period' => 'Monthly', 'recurring_start_date' => '2027-01-31'),
		array('order_item_id' => '9005', 'product_id' => '48', 'recurring' => '1', 'price' => '1000', 'quantity' => '1', 'tax_total' => '0', 'recurring_payment_period' => 'Monthly', 'recurring_start_date' => '2027-03-01'),
		array('order_item_id' => '9001', 'product_id' => '44', 'recurring' => '1', 'price' => '14990', 'quantity' => '1', 'tax_total' => '2698', 'recurring_payment_period' => 'Monthly', 'recurring_start_date' => '2027-01-31'),
	);
}

function test_subscription_checkout_lines_one_per_paid_recurring_line()
{
	$planned = pg_subscription_checkout_lines(subscriptions_test_checkout_lines(), 'store', 'ukey-1|ctok-1');

	pg_assert_same(array(9001, 9003, 9005), array_map(function ($line) {
		return $line['item']['id'];
	}, $planned), 'recurring and priced, today or later; each line once');
	pg_assert_same(array('monthly', 'yearly', 'monthly'), array_column($planned, 'period'));
	pg_assert_same(array('id' => 9003, 'product_id' => 46, 'price' => '9900', 'quantity' => '2', 'tax_total' => '0', 'recurring_start_date' => '0000-00-00'), $planned[1]['item']);
	pg_assert_same('2027-03-01', $planned[2]['item']['recurring_start_date'], 'a later line keeps its start date');

	$line = subscriptions_test_line();
	pg_assert_same(17688, pg_subscription_row_from_order_line($line['order'], $planned[0]['item'], 'iyzico', $planned[0]['period'], 'TRY', subscriptions_test_sealed(), '0008', time())['amount'], 'the row takes the line as planned');
}

function test_subscription_checkout_lines_none_for_other_drivers()
{
	$lines = subscriptions_test_checkout_lines();

	pg_assert_same(array(), pg_subscription_checkout_lines($lines, '', 'ukey-1|ctok-1'), 'a driver without a recurring mode');
	pg_assert_same(array(), pg_subscription_checkout_lines($lines, 'psp', 'ukey-1|ctok-1'), 'the service runs its own');
	pg_assert_same(array(), pg_subscription_checkout_lines($lines, 'store', ''), 'no stored card');
	pg_assert_same(array(), pg_subscription_checkout_lines(null, 'store', 'ukey-1|ctok-1'));

	// No database in the runner: the writer makes nothing and never throws.
	pg_assert_same(array(), pg_subscription_checkout_create(501, 'iyzico', array('card_ref' => 'ukey-1|ctok-1'), $lines));
	pg_assert_same(array(), pg_subscription_checkout_create(501, '', array(), $lines), 'a legacy gateway has no driver');
}

function test_subscription_later_start_at()
{
	$now = mktime(15, 20, 0, 1, 31, 2027);

	pg_assert_same(mktime(0, 0, 0, 3, 1, 2027), pg_subscription_later_start_at('2027-03-01', $now), 'the start day, from its first second');
	pg_assert_same(mktime(0, 0, 0, 2, 1, 2027), pg_subscription_later_start_at('2027-02-01', $now), 'tomorrow');
	pg_assert_same(0, pg_subscription_later_start_at('2027-01-31', $now), 'today is not later');
	pg_assert_same(0, pg_subscription_later_start_at('2026-12-01', $now));
	pg_assert_same(0, pg_subscription_later_start_at('0000-00-00', $now), 'no start date');
	pg_assert_same(0, pg_subscription_later_start_at('', $now));
	pg_assert_same(0, pg_subscription_later_start_at('2027-02-30', $now), 'not a date');
}

function test_subscription_row_of_a_later_line_is_charged_on_its_start_date()
{
	$now = mktime(15, 20, 0, 1, 31, 2027);
	$sealed = subscriptions_test_sealed();
	$lines = subscriptions_test_checkout_lines();
	$lines[] = array('order_item_id' => '9006', 'product_id' => '49', 'recurring' => '1', 'price' => '2500', 'quantity' => '2', 'tax_total' => '900', 'recurring_payment_period' => 'Weekly', 'recurring_start_date' => '2027-02-10');
	$line = subscriptions_test_line();
	$rows = array();

	foreach (pg_subscription_checkout_lines($lines, 'store', 'ukey-1|ctok-1') as $planned) {
		$rows[$planned['item']['id']] = pg_subscription_row_from_order_line($line['order'], $planned['item'], 'iyzico', $planned['period'], 'TRY', $sealed, '0008', $now);
	}

	pg_assert_same(array(9001, 9003, 9005, 9006), array_keys($rows), 'a mixed order: the lines of today and the later ones');

	// Charged today: the next charge is one period on.
	pg_assert_same('2027-02-28', date('Y-m-d', $rows[9001]['next_charge_at']));
	pg_assert_same('2028-01-31', date('Y-m-d', $rows[9003]['next_charge_at']));

	// Starting later: active on today's card, first charged on the start date
	// at the line's price.
	foreach (array(9005 => array('2027-03-01', 1000), 9006 => array('2027-02-10', 5900)) as $id => $expected) {
		pg_assert_same('active', $rows[$id]['status']);
		pg_assert_same(mktime(0, 0, 0, (int) substr($expected[0], 5, 2), (int) substr($expected[0], 8, 2), 2027), $rows[$id]['next_charge_at'], $id . ' starts on its date');
		pg_assert_same($expected[1], $rows[$id]['amount'], $id . ' is the line price');
		pg_assert_same($now, $rows[$id]['created_at']);
		pg_assert_same($sealed, $rows[$id]['card_ref'], 'the card today\'s payment stored');
	}
}

function test_subscription_checkout_refuses_an_order_that_starts_only_later()
{
	$later = array(
		array('order_item_id' => '9005', 'recurring' => '1', 'price' => '1000', 'recurring_start_date' => '2027-03-01'),
		array('order_item_id' => '9004', 'recurring' => '1', 'price' => '0', 'recurring_start_date' => '2027-01-31'),
	);

	// iyzico (stored-card renewals on) and Stripe both run store mode.
	pg_assert_true(pg_subscription_checkout_starts_later_only($later, 'store', false, '2027-01-31'), 'nothing charged today, no card can be stored');

	pg_assert_false(pg_subscription_checkout_starts_later_only($later, 'store', true, '2027-01-31'), 'something is charged today: the card is stored');
	pg_assert_false(pg_subscription_checkout_starts_later_only(array_merge($later, array(
		array('order_item_id' => '9001', 'recurring' => '1', 'price' => '14990', 'recurring_start_date' => '2027-01-31'),
	)), 'store', false, '2027-01-31'), 'a recurring line starts today');
	pg_assert_false(pg_subscription_checkout_starts_later_only($later, '', false, '2027-01-31'), 'a legacy gateway keeps its own profiles');
	pg_assert_false(pg_subscription_checkout_starts_later_only($later, 'psp', false, '2027-01-31'));
	pg_assert_false(pg_subscription_checkout_starts_later_only(array(
		array('order_item_id' => '9002', 'recurring' => '0', 'price' => '5000', 'recurring_start_date' => '2027-03-01'),
	), 'store', false, '2027-01-31'), 'no recurring line');
	pg_assert_false(pg_subscription_checkout_starts_later_only(null, 'store', false, '2027-01-31'));

	pg_assert_same('iyzico', pg_payment_order_driver('Credit/Debit Card', 'Iyzipay'), 'the card driver asked at checkout');
	pg_assert_same('stripe', pg_payment_order_driver('Credit/Debit Card', 'Stripe PaymentIntents'));
	pg_assert_same('', pg_payment_order_driver('Credit/Debit Card', 'Stripe'), 'the classic Stripe Charges code is a legacy gateway');
	pg_assert_same('', pg_payment_order_driver('Credit/Debit Card', 'Authorize.Net'), 'a legacy gateway has no driver');
}

// What a checkout asks of the payment method: a payment, the card alone, or
// nothing that could renew the subscription.
function test_subscription_checkout_card_step()
{
	$today = array('order_item_id' => '9001', 'recurring' => '1', 'price' => '14990', 'recurring_start_date' => '0000-00-00');
	$later = array('order_item_id' => '9005', 'recurring' => '1', 'price' => '1000', 'recurring_start_date' => '2027-03-01');
	$free = array('order_item_id' => '9004', 'recurring' => '1', 'price' => '0', 'recurring_start_date' => '2027-01-31');
	$plain = array('order_item_id' => '9002', 'recurring' => '0', 'price' => '5000', 'recurring_start_date' => '0000-00-00');

	foreach (array('today' => array($today), 'later' => array($later), 'mixed' => array($plain, $free, $later, $today)) as $name => $lines) {
		pg_assert_same('pay', pg_subscription_checkout_card_step($lines, 'store', true, true), $name . ': the payment keeps the card');
		pg_assert_same('pay', pg_subscription_checkout_card_step($lines, 'store', false, true), $name);
		pg_assert_same('no_renewal', pg_subscription_checkout_card_step($lines, '', false, true), $name . ': the service that charges runs no renewals');
		pg_assert_same('pay', pg_subscription_checkout_card_step($lines, 'psp', false, true), $name . ': the service renews it');
		pg_assert_same('save_card', pg_subscription_checkout_card_step($lines, 'store', true, false), $name . ': the card is saved alone');
		pg_assert_same('no_renewal', pg_subscription_checkout_card_step($lines, 'store', false, false), $name . ': the driver cannot save a card');
		pg_assert_same('no_renewal', pg_subscription_checkout_card_step($lines, '', true, false), $name . ': the store runs no renewals on it (iyzico with the switch off)');
		pg_assert_same('no_renewal', pg_subscription_checkout_card_step($lines, 'psp', true, false), $name);
	}

	pg_assert_same('pay', pg_subscription_checkout_card_step(array($plain), 'store', true, true));
	pg_assert_same('pay', pg_subscription_checkout_card_step(array($plain), '', false, true), 'nothing to renew');

	foreach (array(array($plain, $free), array(), null) as $lines) {
		pg_assert_same('', pg_subscription_checkout_card_step($lines, 'store', true, false), 'nothing to charge now or later: no card is asked for');
	}
}

function test_subscription_checkout_later_start_is_let_through_where_the_card_can_be_saved()
{
	$later = array(array('order_item_id' => '9005', 'recurring' => '1', 'price' => '1000', 'recurring_start_date' => '2027-03-01'));

	pg_assert_false(pg_subscription_checkout_starts_later_only($later, 'store', false, '2027-01-31', true), 'the driver saves the card');
	pg_assert_true(pg_subscription_checkout_starts_later_only($later, 'store', false, '2027-01-31', false));
	pg_assert_true(pg_subscription_checkout_starts_later_only($later, 'store', false, '2027-01-31'), 'a checkout that does not ask for a saved card refuses as before');
}

// The checkout asks the one rule, refuses a later start only where the driver
// cannot save the card.
function test_subscription_checkout_saves_the_card_of_an_order_that_charges_nothing()
{
	$submit = file_get_contents(PG_FUNCTIONS_DIR . '/submit_order.php');

	pg_assert_same(1, substr_count($submit, 'pg_subscription_checkout_card_step($products,'), 'the one rule');
	pg_assert_same(1, substr_count($submit, "pg_payment_call(\$payment_driver, 'save_card', array(\$payment_order, \$payment_request))"));
	pg_assert_same(1, preg_match("/pg_subscription_checkout_starts_later_only\\([^;]+pg_payment_can\\(\\\$later_start_driver, 'save_card'\\)\\)/", $submit));
	pg_assert_contains("'card_saved' => (\$payment_status === 'saved'),", $submit, 'the receipt e-mail knows it');
}

function test_subscription_driver_saves_a_card_without_a_payment()
{
	pg_assert_same(2, pg_payment_operations()['save_card'] ?? null, 'the order and what the visitor submitted');
	pg_assert_true(in_array('saved', pg_payment_statuses(), true));

	$saved = pg_payment_answer('save_card', array('success' => true, 'status' => 'saved', 'card_ref' => 'cus_1|pm_1', 'card_last4' => '4242'));
	pg_assert_true($saved['success']);
	pg_assert_same(array('saved', 'cus_1|pm_1', '4242'), array($saved['status'], $saved['card_ref'], $saved['card_last4']));
	pg_assert_true(pg_payment_answer('save_card', array('success' => true, 'status' => 'saved', 'card_ref' => 'cus_1|pm_1'))['success'], 'a wallet may give no last four digits');

	$redirect = pg_payment_answer('save_card', array('success' => true, 'status' => 'redirect', 'redirect_url' => 'https://pay.example/3ds', 'state' => array('setup' => 'seti_1')));
	pg_assert_true($redirect['success']);
	pg_assert_same(array('setup' => 'seti_1'), $redirect['state']);
	pg_assert_false(pg_payment_answer('save_card', array('success' => true, 'status' => 'redirect'))['success'], 'nowhere to go');

	$refused = pg_payment_answer('save_card', array('success' => false, 'error' => 'Your card was declined.'));
	pg_assert_same(array(false, '', 'Your card was declined.'), array($refused['success'], $refused['status'], $refused['error']));

	// Money it was not asked to take: somebody has to look.
	$paid = pg_payment_answer('save_card', array('success' => true, 'status' => 'paid', 'card_ref' => 'cus_1|pm_1'));
	pg_assert_same(array(false, true), array($paid['success'], $paid['unclear']));

	// No card to charge later is no saved card, and nothing was taken.
	foreach (array('save_card', 'complete', 'notify') as $operation) {
		foreach (array('', str_repeat('t', 200)) as $card_ref) {
			$empty = pg_payment_answer($operation, array('success' => true, 'status' => 'saved', 'card_ref' => $card_ref, 'order_reference' => '501'));
			pg_assert_same(array(false, false, ''), array($empty['success'], $empty['unclear'], $empty['status']), $operation . ': no token');
			pg_assert_same('Your card could not be saved. Please try again or use another card.', $empty['error']);
		}
	}

	pg_assert_true(pg_payment_answer('complete', array('success' => true, 'status' => 'saved', 'card_ref' => 'cus_1|pm_1'))['success'], 'back from the confirmation page');
	pg_assert_true(pg_payment_answer('notify', array('success' => true, 'status' => 'saved', 'card_ref' => 'cus_1|pm_1', 'order_reference' => '501'))['success']);
	pg_assert_false(pg_payment_answer('notify', array('success' => true, 'status' => 'saved', 'card_ref' => 'cus_1|pm_1'))['success'], 'a message names its order');
	pg_assert_false(pg_payment_answer('authorize', array('success' => true, 'status' => 'saved', 'card_ref' => 'cus_1|pm_1'))['success'], 'a payment that only saved the card is no payment');
}

function test_subscription_checkout_record_from_either_completion()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/subscriptions.php');
	$create = substr($source, strpos($source, 'function pg_subscription_checkout_create('), 2400);

	// The visitor's return and the payment service's message may both make
	// them: one at a time, and the second finds the rows the first made.
	pg_assert_contains("GET_LOCK(CONCAT('pg_subscription_checkout_', MD5(CONCAT(DATABASE(), ", $create);
	pg_assert_contains("RELEASE_LOCK(CONCAT('pg_subscription_checkout_', MD5(CONCAT(DATABASE(), ", $create);
	pg_assert_true(strpos($create, 'GET_LOCK') < strpos($create, 'pg_subscription_create_from_order_line('), 'the lock comes before the rows are looked for');

	// The visitor's return that finds the order completed by the message
	// still makes the subscriptions: that message may have carried no card.
	$submit = file_get_contents(PG_FUNCTIONS_DIR . '/submit_order.php');
	$second = substr($submit, strpos($submit, 'if ($order_number === null) {'), 1400);
	pg_assert_contains('pg_subscription_checkout_record(', $second);
	pg_assert_true(strpos($second, 'pg_subscription_checkout_record(') < strpos($second, 'exit();'));

	// No database in the runner: nothing is made and nothing throws.
	pg_assert_same(0, pg_subscription_checkout_record(501, 'stripe', array('card_ref' => 'cus_1|pm_1')));
}

function test_subscription_of_a_market_order_is_in_the_order_currency()
{
	// A market's order keeps its line amounts in its charged currency: the
	// subscription made from a line is charged in that currency, not the base.
	pg_assert_same('EUR', pg_subscription_order_currency(array('id' => '501', 'charged_currency' => 'eur'), 'TRY'), 'a market order in euros');
	pg_assert_same('TRY', pg_subscription_order_currency(array('id' => '501', 'charged_currency' => ''), 'TRY'), 'an order in the base currency');
	pg_assert_same('TRY', pg_subscription_order_currency(array('id' => '501'), 'TRY'), 'a site without the column');

	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/subscriptions.php');
	$create = substr($source, strpos($source, 'function pg_subscription_checkout_create('), 2400);
	pg_assert_contains("pg_order_charged_ready() ? ', charged_currency' : ''", $create, 'the order is read with its charged currency');
	pg_assert_contains('pg_subscription_order_currency($order)', $create);
}

function test_subscription_confirm_link_is_kept_whole_or_not_at_all()
{
	pg_assert_same(2048, pg_subscription_confirm_link_limit());
	pg_assert_same(255, pg_subscription_confirm_link_room(255), 'the column as an older site has it');
	pg_assert_same(2048, pg_subscription_confirm_link_room(2048));
	pg_assert_same(2048, pg_subscription_confirm_link_room(65535), 'never above the limit');
	pg_assert_same(255, pg_subscription_confirm_link_room(0), 'a column that could not be read');

	$link = function ($length) {
		return str_pad('https://hooks.stripe.com/', $length, 'a');
	};
	$kept = function ($length, $room) use ($link) {
		return strlen(pg_subscription_event_row(5, 'confirm_needed', 0, 0, '', $link($length), 1, $room)['detail']);
	};

	pg_assert_same(array(255, 0), array($kept(255, 255), $kept(256, 255)));
	pg_assert_same(array(2048, 0), array($kept(2048, 2048), $kept(2049, 2048)));
	pg_assert_same($link(2048), pg_subscription_event_row(5, 'confirm_needed', 0, 0, '', $link(2048), 1, 2048)['detail']);
	pg_assert_same(255, strlen(pg_subscription_event_row(5, 'renewal_failed', 0, 0, '', $link(2048), 1, 2048)['detail']), 'any other text is cut as before');
}

function test_subscription_confirm_link_left_out_is_in_the_site_log()
{
	$out = pg_test_php_run(<<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function pg_log_lang($text) { return json_encode($text); }
function log_activity($text) { $GLOBALS['log'][] = $text; }
function pg_schema_has($table, $column) { return true; }
function db_value($sql) { $GLOBALS['asked']++; return $GLOBALS['width']; }
function db_q($sql, $params = array()) { $GLOBALS['written'] = $params; return false; }
require($pg_dir . '/includes/fn/subscriptions.php');

$out = array();

foreach (array(array(255, 255), array(255, 600), array(2048, 600), array(2048, 2049), array(false, 600)) as list($width, $length)) {
	$log = array();
	$asked = 0;
	pg_subscription_event_write(7, 'confirm_needed', 0, 0, '', str_pad('https://hooks.stripe.com/secret', $length, 'a'));
	$out[] = array('kept' => strlen($written[4]), 'asked' => $asked, 'vars' => array_map(function ($line) { return json_decode($line, true)['vars']; }, $log), 'link' => strpos(implode('', $log), 'hooks') !== false);
}

echo json_encode($out);
PHP
	);

	if ($out === null) {
		return;
	}

	pg_assert_same(array(
		array('kept' => 255, 'asked' => 0, 'vars' => array(), 'link' => false),
		array('kept' => 0, 'asked' => 1, 'vars' => array(array(7, 600, 255)), 'link' => false),
		array('kept' => 600, 'asked' => 1, 'vars' => array(), 'link' => false),
		array('kept' => 0, 'asked' => 1, 'vars' => array(array(7, 2049, 2048)), 'link' => false),
		array('kept' => 0, 'asked' => 1, 'vars' => array(array(7, 600, 255)), 'link' => false),
	), $out);
}
