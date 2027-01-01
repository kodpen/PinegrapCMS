<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the VAT id behind a subscription sold under the reverse charge
 * (includes/fn/subscription_vat.php): VIES is asked again before a charge; an
 * id no longer confirmed is told 14 days ahead and taxed from that date,
 * never earlier; VIES being down changes nothing; how many questions a run
 * puts. VIES itself is never called: every answer is a stand-in.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// A shop in Germany, a company in France: 100.00 EUR a month without VAT,
// 120.00 with it, charged on the 1st at ten in the morning.
function subscriptions_vat_test_order(array $over = array())
{
	return array_merge(array(
		'id' => '501', 'tax_exempt' => '1', 'vat_id' => 'FR40303265045', 'vat_checked_at' => (string) mktime(10, 0, 0, 12, 1, 2026),
		'vat_request_id' => '', 'billing_country' => 'FR', 'account_tax_number' => '',
	), $over);
}

function subscriptions_vat_test_check($id, $status, $now, $error = '')
{
	return array('id' => $id, 'country' => substr($id, 0, 2), 'number' => substr($id, 2), 'status' => $status, 'name' => '',
		'address' => '', 'request_id' => '', 'checked_at' => $now, 'error' => $error, 'cached' => false);
}

// The day's job on each date: the questions, the due renewal, the notice, in
// the job's own order. $days: Y-m-d => id => VIES's answer; an id it does not
// name is unavailable. Gives the notices told (amount@detail), the charges
// (amount@date, rate, the order's VAT id and the day of its check) and the
// ids asked on each day.
function subscriptions_vat_test_days(array $days, array $order = array(), array $over = array(), $numbers = array())
{
	$order = subscriptions_vat_test_order($order);
	$row = array_merge(array(
		'id' => '7', 'user_id' => '17', 'order_id' => '501', 'order_item_id' => '9001', 'product_id' => '44', 'driver' => 'stripe',
		'status' => 'active', 'period' => 'monthly', 'amount' => '10000', 'currency' => 'EUR', 'card_ref' => 'x', 'retry_count' => '0',
		'next_charge_at' => (string) mktime(10, 0, 0, 2, 1, 2027), 'created_at' => (string) mktime(10, 0, 0, 12, 1, 2026),
		'price' => '10000', 'product_price' => '10000', 'quantity' => '1', 'tax_total' => '0', 'tax_rate' => '0.000',
		'recurring_start_date' => '', 'recurring_number_of_payments' => '0', 'renewed_count' => '1', 'notice_amount' => null,
	), $over);
	$notices = array();
	$last = null;
	$detail = null;
	$out = array('told' => array(), 'charged' => array(), 'asked' => array());
	$now = 0;

	$today = function ($row) use (&$order, &$detail) {
		$state = pg_subscription_vat_state($order, $detail);
		$ended = $state['status'] === 'ended';

		return array('price' => $row['product_price'], 'rate' => $ended ? 20.0 : 0.0, 'step' => 1, 'vat' => $state, 'free_rate' => 0.0, 'taxed_rate' => 20.0);
	};

	$io = array(
		'lock' => function ($id, $wait = 0) { return true; },
		'unlock' => function ($id) {},
		'read' => function ($id) use (&$row) { return $row; },
		'notice_read' => function ($id) use (&$row) { return $row; },
		'today' => $today,
		'first_order' => function ($row) use (&$order, &$last, &$notices, &$detail, &$now, $today) {
			$item = $row;
			$item['today'] = $today($row) + array('last' => $last);
			$item['today']['charged_rate'] = pg_subscription_vat_charged_ended($row['amount'], $notices, date('Y-m-d', $now)) ? 20.0 : 0.0;
			return array('order' => $order, 'item' => $item, 'vat' => pg_subscription_vat_state($order, $detail));
		},
		'charge' => function ($driver, $driver_row) use (&$over) {
			return array('success' => true, 'status' => 'paid', 'transaction_id' => 'pi_1');
		},
		'seal' => function ($token) { return $token; },
		'save' => function ($old, $plan) use (&$row) { $row = array_merge($row, $plan['fields']); return true; },
		'write_order' => function ($row, $first, $answer, $now) use (&$out, &$last) {
			$figures = pg_subscription_renewal_figures($row, $first['item']);
			$written = pg_subscription_renewal_tax_columns(pg_subscription_renewal_tax_order($first['order'], $first['vat'], $first['item']['today']['rate'], $figures['rate']));
			$last = array('price' => $figures['price'], 'quantity' => 1, 'tax_total' => $figures['tax'], 'tax_rate' => $figures['rate']);
			$out['charged'][] = $row['amount'] . '@' . date('Y-m-d', $now) . ' tax ' . $figures['tax']
				. ($written['tax_exempt'] ? ' ' . $written['vat_id'] . ' ' . date('Y-m-d', $written['vat_checked_at']) : ' taxed' . $written['vat_id']);
			return 880;
		},
		'log' => function ($message) {},
		'mail' => function ($id, $event_id, $event, $before, $after, $order_id = 0, $detail = '') {},
		'price_notice' => function ($id) use (&$notices) { return $notices; },
		'event' => function ($id, $kind, $order_id, $amount, $text, $remote = '') use (&$notices, &$row, &$detail, &$out) {
			if ($kind === 'price_notice') {
				array_unshift($notices, array('amount' => (string) $amount, 'detail' => $text));
				$row['notice_amount'] = (string) $amount;
				$out['told'][] = $amount . '@' . $text;
			} elseif ($kind === 'vat_check') {
				$detail = $text;
			}
			return 900;
		},
	);

	foreach ($days as $day => $answers) {
		$now = strtotime($day . ' 03:00:00');

		if (isset($numbers[$day])) {
			$order = array_merge($order, is_array($numbers[$day]) ? $numbers[$day] : array('account_tax_number' => $numbers[$day]));
		}

		if (isset($answers['price'])) {
			$row['product_price'] = (string) $answers['price'];
		}

		pg_subscription_vat_run($now, $io, array(
			'rows' => function ($until) use (&$row, &$order, &$detail) {
				return (in_array($row['status'], array('active', 'past_due'), true) && ((int) $row['next_charge_at'] > 0) && ((int) $row['next_charge_at'] <= $until))
					? array(array('id' => $row['id'], 'next_charge_at' => $row['next_charge_at'], 'vat_detail' => $detail) + $order)
					: array();
			},
			'check' => function ($id, $country) use ($answers, $now, &$out) {
				$out['asked'][] = date('m-d', $now) . ' ' . $id;
				return subscriptions_vat_test_check($id, $answers[$id] ?? 'unavailable', $now, isset($answers[$id]) ? '' : 'MS_UNAVAILABLE');
			},
			'site_country' => function () { return 'DE'; },
			'clock' => function () { return 0; },
		), 90);

		if (pg_subscription_renewal_is_due($row, $now)) {
			pg_subscription_renewal_run_row(7, $now, $io);
		}

		pg_subscription_price_notice_run_row($row, $now, $io);
	}

	$out['row'] = $row;
	$out['detail'] = $detail;

	return $out;
}

function test_renewal_vat_id_still_valid_carries_the_new_check()
{
	$valid = array('FR40303265045' => 'valid');
	$run = subscriptions_vat_test_days(array('2027-01-10' => $valid, '2027-01-16' => $valid, '2027-01-17' => $valid, '2027-02-01' => $valid));

	pg_assert_same(array('01-16 FR40303265045'), $run['asked'], 'once for the charge, 17 days before it at the earliest');
	pg_assert_same(array(), $run['told'], 'nothing to tell');
	pg_assert_same(array('10000@2027-02-01 tax 0 FR40303265045 2027-01-16'), $run['charged']);
}

function test_renewal_vat_id_ended_is_told_fourteen_days_ahead()
{
	$gone = array('FR40303265045' => 'invalid');
	$run = subscriptions_vat_test_days(array('2027-01-16' => $gone, '2027-01-17' => $gone, '2027-02-01' => $gone, '2027-03-01' => $gone));

	pg_assert_same(array('12000@2027-02-01 vat_ended'), $run['told'], 'one notice, with its reason');
	pg_assert_same(array('12000@2027-02-01 tax 2000 taxed', '12000@2027-03-01 tax 2000 taxed'), $run['charged'], 'taxed from the date on, no VAT id on the order');
}

// Found five days before the charge: that charge still goes without tax.
function test_renewal_vat_id_ended_late_renews_once_without_tax()
{
	$gone = array('FR40303265045' => 'invalid');
	$run = subscriptions_vat_test_days(array('2027-01-27' => $gone, '2027-02-01' => $gone, '2027-03-01' => $gone));

	pg_assert_same(array('12000@2027-03-01 vat_ended'), $run['told']);
	pg_assert_same(array('10000@2027-02-01 tax 0 FR40303265045 2026-12-01', '12000@2027-03-01 tax 2000 taxed'), $run['charged'], 'the last confirmation stands on the untaxed one');
}

function test_renewal_vat_id_while_vies_is_down()
{
	$run = subscriptions_vat_test_days(array('2027-01-16' => array(), '2027-01-17' => array(), '2027-02-01' => array('FR40303265045' => 'valid')));

	pg_assert_same(array('01-16 FR40303265045', '01-17 FR40303265045', '02-01 FR40303265045'), $run['asked'], 'again the next day, and on the charge day');
	pg_assert_same(array('10000@2027-02-01 tax 0 FR40303265045 2027-02-01'), $run['charged'], 'the answer of the charge day counts');

	$run = subscriptions_vat_test_days(array('2027-01-16' => array(), '2027-02-01' => array()));
	pg_assert_same(null, $run['detail'], 'no answer, nothing kept');
	pg_assert_same(array(), $run['told']);
	pg_assert_same(array('10000@2027-02-01 tax 0 FR40303265045 2026-12-01'), $run['charged'], 'as it was');
}

function test_renewal_new_vat_id_in_time_stops_the_change()
{
	$gone = array('FR40303265045' => 'invalid', 'FR83404833048' => 'valid');

	foreach (array('2027-01-25', '2027-02-01') as $given) {
		$run = subscriptions_vat_test_days(array('2027-01-16' => $gone, $given => $gone, '2027-02-01' => $gone, '2027-03-01' => $gone), array(), array(), array($given => 'FR 83 404833048'));
		pg_assert_same(2, count($run['told']), $given);
		pg_assert_same(1, preg_match('/^10000@2027-03-01 vat_confirmed$/', $run['told'][1]), $given . ': the change is taken back');
		pg_assert_same('10000@2027-02-01 tax 0 FR83404833048 ' . $given, $run['charged'][0], $given . ': the new id stands on the order');
		pg_assert_same('10000', (string) $run['row']['amount']);
	}

	// The same id confirmed again does it too; a new one VIES does not know does not.
	$run = subscriptions_vat_test_days(array('2027-01-16' => $gone, '2027-01-20' => array('FR40303265045' => 'valid'), '2027-02-01' => array('FR40303265045' => 'valid')));
	pg_assert_same(array('10000@2027-02-01 tax 0 FR40303265045 2027-01-20'), $run['charged']);
	$none = array('FR40303265045' => 'invalid', 'FR83404833048' => 'invalid');
	$run = subscriptions_vat_test_days(array('2027-01-16' => $none, '2027-02-01' => $none), array('account_tax_number' => 'FR83404833048'));
	pg_assert_same(array('12000@2027-02-01 tax 2000 taxed'), $run['charged']);
	// VIES silent about the new id: what was told stays told.
	$run = subscriptions_vat_test_days(array('2027-01-16' => array('FR40303265045' => 'invalid'), '2027-02-01' => array()), array('account_tax_number' => 'FR83404833048'));
	pg_assert_same(array(), $run['told'], 'not called ended while the customer\'s own number is unanswered');
}

// A valid id given once tax is charged ends it by a notice of its own.
function test_renewal_new_vat_id_after_the_tax_began()
{
	$gone = array('FR40303265045' => 'invalid', 'FR83404833048' => 'valid');
	$run = subscriptions_vat_test_days(array('2027-01-16' => $gone, '2027-02-01' => $gone, '2027-02-20' => $gone, '2027-03-01' => $gone, '2027-04-01' => $gone),
		array(), array(), array('2027-02-20' => 'FR83404833048'));

	pg_assert_same(array('12000@2027-02-01 vat_ended', '10000@2027-04-01 vat_confirmed'), $run['told']);
	pg_assert_same(array('12000@2027-02-01 tax 2000 taxed', '12000@2027-03-01 tax 2000 taxed', '10000@2027-04-01 tax 0 FR83404833048 2027-04-01'), $run['charged']);
}

// The order names Jane, the card is John's and holds a valid id: the card is
// not asked, and a number written on it later does not take the tax back. One
// written on the order does. A company on the order, or the customer's own
// name, leaves the card in.
function test_renewal_vat_id_of_an_order_that_names_another_person()
{
	$answers = array('FR40303265045' => 'invalid', 'FR83404833048' => 'valid');
	$days = array('2027-01-16' => $answers, '2027-02-01' => $answers, '2027-02-20' => $answers, '2027-03-01' => $answers, '2027-04-01' => $answers);
	$jane = array('billing_first_name' => 'Jane', 'billing_last_name' => 'Doe', 'account_first_name' => 'John', 'account_last_name' => 'Smith');
	$card = array('account_tax_number' => 'FR83404833048');
	$own = array('FR40303265045');
	$asked = function ($run) {
		return array_values(array_unique(array_map(function ($line) { return substr($line, 6); }, $run['asked'])));
	};

	foreach (array('from the start' => array($jane + $card, array()), 'written later' => array($jane, array('2027-02-20' => $card))) as $name => $case) {
		$run = subscriptions_vat_test_days($days, $case[0], array(), $case[1]);
		pg_assert_same($own, $asked($run), $name . ': the card is not asked');
		pg_assert_same(array('12000@2027-02-01 vat_ended'), $run['told'], $name);
		pg_assert_same(array('12000@2027-02-01 tax 2000 taxed', '12000@2027-03-01 tax 2000 taxed', '12000@2027-04-01 tax 2000 taxed'), $run['charged'], $name);
	}

	$run = subscriptions_vat_test_days($days, $jane, array(), array('2027-02-20' => array('order_tax_number' => 'FR83404833048')));
	pg_assert_same(array('12000@2027-02-01 vat_ended', '10000@2027-04-01 vat_confirmed'), $run['told'], 'written on the order');
	pg_assert_contains('10000@2027-04-01 tax 0 FR83404833048', $run['charged'][2]);

	foreach (array('a company' => array('billing_company' => 'Doe SARL') + $jane, 'the customer' => array('billing_first_name' => ' JOHN', 'billing_last_name' => 'smith') + $jane) as $name => $order) {
		$run = subscriptions_vat_test_days($days, $order + $card);
		pg_assert_same(array(), $run['told'], $name);
		pg_assert_contains('10000@2027-02-01 tax 0 FR83404833048', $run['charged'][0], $name);
	}

	// VIES silent about the order's own number: nothing changes.
	$run = subscriptions_vat_test_days(array('2027-01-16' => array(), '2027-02-01' => array()), $jane + $card);
	pg_assert_same(array(null, array()), array($run['detail'], $run['told']));
	pg_assert_contains('10000@2027-02-01 tax 0 FR40303265045', $run['charged'][0]);
}

function test_renewal_vat_id_which_card_answers()
{
	$row = array('billing_first_name' => 'Jane', 'billing_last_name' => 'Doe', 'billing_company' => '',
		'account_tax_number' => ' 111 ', 'account_first_name' => 'John', 'account_last_name' => 'Smith',
		'contact_tax_number' => '222', 'contact_first_name' => 'Jane', 'contact_last_name' => 'Doe');

	pg_assert_same('222', pg_subscription_vat_card_number($row), 'the order\'s own contact is the person it names');
	pg_assert_same('111', pg_subscription_vat_card_number(array('billing_company' => 'Doe SARL') + $row), 'the account\'s first');
	pg_assert_same('222', pg_subscription_vat_card_number(array('billing_company' => 'Doe SARL', 'account_tax_number' => null) + $row));
	pg_assert_same('', pg_subscription_vat_card_number(array('contact_first_name' => 'Eve') + $row), 'neither card is');
	pg_assert_same('', pg_subscription_vat_card_number(array()), 'no card');
}

// A number in the profile changes nothing for an order that names another
// person: the notice does not send the customer there.
function test_renewal_vat_id_notice_of_another_persons_order()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_vat_other.php');

	$row = array('billing_first_name' => 'Jane', 'billing_last_name' => 'Doe', 'billing_company' => '', 'account_card' => '7', 'contact_card' => '7',
		'account_first_name' => 'John', 'account_last_name' => 'Smith', 'contact_first_name' => 'John', 'contact_last_name' => 'Smith');
	$both = array('profile' => true, 'cards' => true);
	$none = array('profile' => false, 'cards' => false);

	pg_assert_same($both, pg_subscription_vat_idle_numbers($row));
	pg_assert_same($none, pg_subscription_vat_idle_numbers(array('billing_company' => 'Doe SARL') + $row), 'a company');
	pg_assert_same($none, pg_subscription_vat_idle_numbers(array('billing_first_name' => 'john', 'billing_last_name' => 'Smith') + $row), 'the customer');
	pg_assert_same(array('profile' => true, 'cards' => false), pg_subscription_vat_idle_numbers(array('contact_first_name' => 'Jane', 'contact_last_name' => 'Doe') + $row), 'the order\'s own card counts');
	pg_assert_same($both, pg_subscription_vat_idle_numbers(array('account_card' => null, 'account_first_name' => null, 'account_last_name' => null) + $row), 'no card of the account');
	pg_assert_same($none, pg_subscription_vat_idle_numbers(array('account_first_name' => null, 'account_last_name' => null, 'contact_card' => null) + $row), 'a card that names nobody');
	pg_assert_same($none, pg_subscription_vat_idle_numbers(array('billing_first_name' => 'Jane')), 'no card');

	$notice = array('amount' => '12000', 'detail' => '2027-02-01 vat_ended');
	$mail = array('currency' => 'EUR', 'vat_id' => 'FR40303265045');
	$idle = pg_subscription_price_mail_fields($mail + array('vat_profile_idle' => true), $notice)[2]['data'];
	pg_assert_contains('FR40303265045', $idle);
	pg_assert_contains('please write to us', $idle);
	pg_assert_same(false, strpos($idle, 'profile'));
	pg_assert_same(false, strpos($idle, 'without VAT'));

	$usual = pg_subscription_notice_reason_text('vat_ended', 'FR40303265045');
	pg_assert_contains('profile', $usual);
	pg_assert_same($usual, pg_subscription_price_mail_fields($mail + array('vat_profile_idle' => false), $notice)[2]['data']);

	foreach (array('vat_confirmed', 'exemption_ended', 'exemption_valid', '') as $reason) {
		pg_assert_same(pg_subscription_notice_reason_text($reason, 'FR1'), pg_subscription_notice_reason_of(array('vat_id' => 'FR1', 'vat_profile_idle' => true), $reason), $reason);
	}

	pg_assert_contains('"Correct the tax number"', pg_subscription_vat_ways_text('Correct the tax number'));
	pg_assert_same(false, strpos(pg_subscription_vat_ways_text(''), 'first order'), 'closed by a document');
	pg_assert_contains('cancel this subscription', pg_subscription_vat_ways_text(''));
}

// A told decrease that comes before the tax is charged without tax, and a
// price that moves again on the way to the tax keeps the tax inside.
function test_renewal_vat_id_ended_beside_a_price_change()
{
	$valid = array('FR40303265045' => 'valid');
	$gone = array('FR40303265045' => 'invalid');
	$run = subscriptions_vat_test_days(array('2027-01-10' => array('price' => 8000), '2027-01-25' => $gone, '2027-02-01' => $gone, '2027-03-01' => $gone));
	pg_assert_same(array('8000@2027-02-01', '9600@2027-03-01 vat_ended'), $run['told']);
	pg_assert_same(array('8000@2027-02-01 tax 0 FR40303265045 2026-12-01', '9600@2027-03-01 tax 1600 taxed'), $run['charged']);

	$run = subscriptions_vat_test_days(array('2027-01-16' => $gone, '2027-01-25' => $gone + array('price' => 9000), '2027-02-01' => $gone, '2027-03-01' => $gone));
	pg_assert_same(array('12000@2027-02-01 vat_ended', '10800@2027-03-01 vat_ended'), $run['told'], 'the reason again: the tax is still not charged');
	pg_assert_same('10800@2027-03-01 tax 1800 taxed', $run['charged'][1]);
	pg_assert_contains('10000@2027-02-01 tax 0', $run['charged'][0]);

	$run = subscriptions_vat_test_days(array('2027-01-16' => $gone, '2027-02-01' => $gone, '2027-02-02' => $gone + array('price' => 9000)));
	pg_assert_same('10800@2027-03-01', $run['told'][1], 'the tax is charged already: the price alone is the reason');
}

// A row paused over its date keeps what was told; a retry keeps its amount.
function test_renewal_vat_id_paused_and_retried_rows()
{
	$gone = array('FR40303265045' => 'invalid');
	$run = subscriptions_vat_test_days(array('2027-01-16' => $gone, '2027-02-01' => $gone), array(), array('status' => 'paused'));
	pg_assert_same(array(array(), array(), array()), array($run['asked'], $run['told'], $run['charged']), 'paused: not asked, not charged');

	// Resumed ten days before its next charge.
	$run = subscriptions_vat_test_days(array('2027-02-19' => $gone, '2027-03-01' => $gone, '2027-04-01' => $gone), array(), array('next_charge_at' => (string) mktime(10, 0, 0, 3, 1, 2027)));
	pg_assert_same(array('12000@2027-04-01 vat_ended'), $run['told']);
	pg_assert_same(array('10000@2027-03-01 tax 0 FR40303265045 2026-12-01', '12000@2027-04-01 tax 2000 taxed'), $run['charged']);

	// Held rows (no next charge) are not read.
	$run = subscriptions_vat_test_days(array('2027-02-01' => $gone), array(), array('next_charge_at' => '0'));
	pg_assert_same(array(), $run['asked']);

	$sql = pg_subscription_vat_rows_sql();
	pg_assert_contains("s.status IN ('active', 'past_due') AND (s.next_charge_at > 0)", $sql);
	pg_assert_contains('(o.tax_exempt = 1) AND (o.vat_id NOT IN (\'\', \'*erased*\'))', $sql, 'reverse charge alone');
}

// The box's exemption stays for ever; a sale in the shop's own country is no
// question for VIES and is taxed by the line's own rule.
function test_renewal_without_tax_has_one_reason()
{
	$order = subscriptions_vat_test_order();
	$ended = array('status' => 'ended') + pg_subscription_vat_state($order, null);
	pg_assert_same('reverse_charge', pg_subscription_tax_free_reason($order, pg_subscription_vat_state($order, null)));
	pg_assert_same('', pg_subscription_tax_free_reason($order, $ended));
	pg_assert_same('exempt', pg_subscription_tax_free_reason(array('tax_exempt' => '1', 'vat_id' => ''), null));
	pg_assert_same('', pg_subscription_tax_free_reason(array('tax_exempt' => '0', 'vat_id' => ''), null));
	pg_assert_same(null, pg_subscription_vat_state(array('tax_exempt' => '1', 'vat_id' => ''), 'ended FR40303265045 1 1'), 'the box');

	$run = subscriptions_vat_test_days(array('2027-01-16' => array('DE129273398' => 'valid')), array('billing_country' => 'DE', 'vat_id' => 'DE129273398'));
	pg_assert_same(array(), $run['asked']);

	// Today's rate is not known (the product is gone): as it was.
	$kept = pg_subscription_renewal_tax_order($order, $ended, null, 0.0);
	pg_assert_same(array('1', 'FR40303265045'), array($kept['tax_exempt'], $kept['vat_id']));
	pg_assert_same($order, pg_subscription_renewal_tax_order($order, null, 20.0, 20.0));
}

function test_renewal_vat_questions_are_few()
{
	$asked = array();
	$answer = array();
	$check = function ($id, $country) use (&$asked, &$answer) {
		$asked[] = $id;
		$state = substr($id, 0, 2);
		return subscriptions_vat_test_check($id, isset($answer[$state]) ? 'unavailable' : 'valid', 5, $answer[$state] ?? '');
	};
	$clock = function () { return 0; };

	$ask = pg_subscription_vat_asker($check, 300, 90, $clock);
	pg_assert_same($ask('FR1', 'FR'), $ask('FR1', 'FR'));
	pg_assert_same(array('FR1'), $asked, 'one id, one question');

	// A member state that is down does not hold up the others.
	$asked = array();
	$answer = array('IT' => 'MS_UNAVAILABLE', 'ES' => 'TIMEOUT', 'PL' => 'MS_MAX_CONCURRENT_REQ');
	$ask = pg_subscription_vat_asker($check, 300, 90, $clock);

	foreach (array('IT1', 'IT2', 'IT3', 'ES1', 'ES2', 'ES3', 'PL1', 'PL2', 'PL3', 'FR1') as $id) {
		$last = $ask($id, '');
	}

	pg_assert_same(array('IT1', 'IT2', 'ES1', 'ES2', 'PL1', 'PL2', 'FR1'), $asked);
	pg_assert_same('valid', $last['status']);

	// VIES itself down: three tries.
	$asked = array();
	$answer = array('FR' => 'network');
	$ask = pg_subscription_vat_asker($check, 300, 90, $clock);

	for ($i = 0; $i < 10; $i++) {
		$ask('FR' . $i, 'FR');
	}

	pg_assert_same(3, count($asked));

	// 5,000 subscriptions: at most 300 questions, and none after the time.
	$answer = array();
	$asked = array();
	$ask = pg_subscription_vat_asker($check, PG_SUBSCRIPTION_VAT_QUESTIONS, 90, $clock);

	for ($i = 0; $i < 5000; $i++) {
		$ask('FR' . $i, 'FR');
	}

	pg_assert_same(300, count($asked));
	$asked = array();
	$time = 0;
	$ask = pg_subscription_vat_asker($check, 300, 90, function () use (&$time) { return $time += 10; });

	for ($i = 0; $i < 50; $i++) {
		$ask('FR' . $i, 'FR');
	}

	pg_assert_same(8, count($asked), 'ten seconds each: the time ends them');
}

// All subscriptions of one id: one question, an answer kept for each; a row
// not asked yet comes before one refused before.
function test_renewal_vat_run_asks_an_id_once_for_all_its_subscriptions()
{
	$now = strtotime('2027-01-20 03:00:00');
	$rows = array();

	foreach (array(1 => 'FR40303265045', 2 => 'FR83404833048', 3 => 'FR83404833048', 4 => 'FR83404833048') as $id => $vat_id) {
		$rows[] = array('id' => $id, 'next_charge_at' => $now + $id * 3600, 'vat_detail' => ($id === 1) ? 'ended FR40303265045 5 4' : null) + subscriptions_vat_test_order(array('vat_id' => $vat_id));
	}

	$asked = array();
	$written = array();
	$counts = pg_subscription_vat_run($now, array('event' => function ($id, $kind, $order_id, $amount, $detail) use (&$written) {
		$written[] = $id . ' ' . $kind . ' ' . $detail;
		return 1;
	}), array(
		'rows' => function ($until) use ($rows) { return $rows; },
		'check' => function ($id, $country) use (&$asked, $now) { $asked[] = $id; return subscriptions_vat_test_check($id, 'invalid', $now); },
		'site_country' => function () { return 'DE'; },
		'clock' => function () { return 0; },
	), 90);

	pg_assert_same(array('FR83404833048', 'FR40303265045'), $asked);
	pg_assert_same(3, count($written), 'the same refusal is not written again');
	pg_assert_same('2 vat_check ended FR83404833048 ' . $now . ' ' . mktime(10, 0, 0, 12, 1, 2026), $written[0]);
	pg_assert_same(array('valid' => 0, 'ended' => 3, 'unanswered' => 0), $counts);
}

function test_renewal_vat_details_read_back()
{
	$state = array('status' => 'valid', 'id' => 'IE1234567WA', 'checked_at' => 20, 'confirmed_at' => 20, 'request_id' => 'WAPIAAAAX1');
	pg_assert_same($state, pg_subscription_vat_parts(pg_subscription_vat_detail($state)));
	pg_assert_same('', pg_subscription_vat_parts('ended EL123456789 20 10')['request_id']);
	pg_assert_same(null, pg_subscription_vat_parts('customer'));
	pg_assert_same(array('date' => '2027-02-01', 'reason' => 'vat_ended', 'currency' => '', 'net' => 0), pg_subscription_notice_parts('2027-02-01 vat_ended'));
	pg_assert_same(array('date' => '2027-02-01', 'reason' => '', 'currency' => '', 'net' => 0), pg_subscription_notice_parts('2027-02-01'));
	pg_assert_same(array('date' => '', 'reason' => '', 'currency' => '', 'net' => 0), pg_subscription_notice_parts('2027-02-01 x'));
}

// The mail names the reason, also in a profile written before the field was.
function test_renewal_vat_notice_mail_names_the_reason()
{
	$fields = pg_subscription_price_mail_fields(array('currency' => 'EUR', 'vat_id' => 'FR40303265045'), array('amount' => '12000', 'detail' => '2027-02-01 vat_ended'));
	pg_assert_same('2027-02-01', $fields[1]['data']);
	pg_assert_same('subscription_change_reason', $fields[2]['name']);
	pg_assert_contains('FR40303265045', $fields[2]['data']);
	pg_assert_same(true, array_key_exists('subscription_change_reason', pg_email_campaign_profile_subscription_fields()));

	$names = array('subscription_change_reason');
	pg_assert_same("Hello\n\n^^subscription_change_reason^^", pg_auto_campaign_unless_named("Hello\n", 'plain_text', $fields, $names));
	pg_assert_same('Why: ^^subscription_change_reason^^', pg_auto_campaign_unless_named('Why: ^^subscription_change_reason^^', 'plain_text', $fields, $names));
	$page = pg_auto_campaign_unless_named('<body>Hi<div class="software_email_footer">x</div></body>', 'html', $fields, $names);
	pg_assert_same(1, preg_match('#^<body>Hi<p [^>]*>\^\^subscription_change_reason\^\^</p><div class="software_email_footer">x</div></body>$#', $page), 'before the footer');
	$price = pg_subscription_price_mail_fields(array('currency' => 'EUR'), array('amount' => '12000', 'detail' => '2027-02-01'));
	pg_assert_same('Hello', pg_auto_campaign_unless_named('Hello', 'plain_text', $price, $names), 'a changed price: nothing added');
}

function test_renewal_vat_reason_on_the_screens()
{
	$date = function ($time) { return date('Y-m-d', $time); };
	$order = subscriptions_vat_test_order();
	$valid = pg_subscription_vat_state($order, null);
	$ended = pg_subscription_vat_parts('ended FR40303265045 ' . mktime(3, 0, 0, 1, 16, 2027) . ' 1');
	$pending = array('amount' => 12000, 'date' => '2027-02-01', 'reason' => 'vat_ended');

	pg_assert_contains('2026-12-01', pg_subscription_tax_fact($order, $valid, false, null, $date));
	pg_assert_contains('VAT is charged from the date of the new amount on.', pg_subscription_tax_fact($order, $ended, false, $pending, $date));
	pg_assert_contains('2027-01-16', pg_subscription_tax_fact($order, $ended, false, $pending, $date));
	pg_assert_contains('VAT is charged.', pg_subscription_tax_fact($order, $ended, true, null, $date));
	pg_assert_contains('The customer is told 14 days before VAT is charged.', pg_subscription_tax_fact($order, $ended, false, null, $date), 'in every currency');
	pg_assert_same('Tax-Exempt', pg_subscription_tax_fact(array('tax_exempt' => '1', 'vat_id' => ''), null, false, null, $date));
	pg_assert_same('', pg_subscription_tax_fact(array('tax_exempt' => '0', 'vat_id' => ''), null, false, null, $date));

	pg_assert_contains('no longer confirmed', pg_subscription_operator_event_detail('price_notice', '2027-02-01 vat_ended', $date));
	pg_assert_same('2027-02-01', pg_subscription_operator_event_detail('price_notice', '2027-02-01', $date));
	pg_assert_contains('FR40303265045', pg_subscription_operator_event_detail('vat_check', 'valid FR40303265045 5 5', $date));

	$change = pg_subscription_price_next_change(10000, array(array('amount' => '12000', 'detail' => '2027-02-01 vat_ended')), '2027-01-20');
	pg_assert_same($pending, $change);
	$told = pg_subscription_price_pending_fields(array('status' => 'active', 'price_pending' => $change));
	pg_assert_same('vat_id_not_confirmed', $told['new_amount_reason']);
	pg_assert_same('string?', api_subscription_schema()['new_amount_reason'] ?? null);
}
