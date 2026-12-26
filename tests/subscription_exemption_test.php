<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the tax exemption behind a subscription
 * (includes/fn/subscription_exemption.php): a renewal is without tax while
 * the customer's certificate holds on its own day; an end is told 14 days
 * ahead and taxed from that date, never earlier; a certificate renewed or
 * added in time takes the notice back; a customer without one goes on as
 * before until the shop asks for certificates.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_exemption.php');

function subscription_exemption_test_rows($until, $country = 'US', $state = 'TX')
{
	return ($until === '') ? array() : array(array('country' => $country, 'state' => $state, 'valid_until' => $until));
}

// The day's job on each date, in its own order: the tax told for today taken
// back, the due renewal, the notice. $days: Y-m-d => what changes on it:
// until (the certificate's last day, '' for none), needs (the setting), price.
// A renewal goes to Texas and is charged on the 1st at ten, 100.00 without
// tax and 120.00 with it. Gives the notices (amount@detail), the charges and
// what My Account shows as the coming amount.
function subscription_exemption_test_days(array $days, array $over = array())
{
	$row = array_merge(array(
		'id' => '7', 'user_id' => '17', 'order_id' => '501', 'order_item_id' => '9001', 'product_id' => '44', 'driver' => 'stripe',
		'status' => 'active', 'period' => 'monthly', 'amount' => '10000', 'currency' => '', 'card_ref' => 'x', 'retry_count' => '0',
		'next_charge_at' => (string) mktime(10, 0, 0, 2, 1, 2027), 'created_at' => (string) mktime(10, 0, 0, 12, 1, 2026),
		'price' => '10000', 'product_price' => '10000', 'quantity' => '1', 'tax_total' => '0', 'tax_rate' => '0.000',
		'recurring_start_date' => '', 'recurring_number_of_payments' => '0', 'renewed_count' => '1', 'notice_amount' => null,
		'step' => 1, 'include_tax' => 0, 'own_rate' => 0,
	), $over);
	$order = array('id' => '501', 'tax_exempt' => '1', 'vat_id' => '', 'vat_checked_at' => '0', 'vat_request_id' => '');
	$case = array('until' => '', 'needs' => false, 'charge' => 'paid');
	$notices = array();
	$last = null;
	$out = array('told' => array(), 'charged' => array(), 'pending' => array());
	$now = 0;

	$today = function ($row, $day = null) use (&$case, &$notices, &$now) {
		$holds = function ($day) use (&$case) {
			$rows = subscription_exemption_test_rows($case['until']);

			return (!$case['needs'] && !$rows) || pg_tax_exemptions_hold($rows, 'US', 'TX', $day);
		};
		$state = pg_subscription_exemption_state($holds, $row, $notices, $now, $day);

		return array('price' => $row['product_price'], 'rate' => ($state['status'] === 'ended') ? 20.0 : 0.0, 'step' => $row['step'], 'exemption' => $state, 'free_rate' => 0.0, 'taxed_rate' => 20.0)
			+ ($row['include_tax'] ? array('include_tax' => 1, 'own_rate' => $row['own_rate']) : array());
	};
	$io = array(
		'lock' => function ($id, $wait = 0) { return true; },
		'unlock' => function ($id) {},
		'read' => function ($id) use (&$row) { return $row; },
		'notice_read' => function ($id) use (&$row) { return $row; },
		'today' => function ($row) use ($today) { return $today($row); },
		'first_order' => function ($row) use (&$order, &$last, &$notices, &$now, $today) {
			$item = $row;
			$item['today'] = $today($row, date('Y-m-d', $now)) + array('last' => $last);
			$item['today']['charged_rate'] = pg_subscription_vat_charged_ended($row['amount'], $notices, date('Y-m-d', $now)) ? 20.0 : 0.0;

			return array('order' => $order, 'item' => $item, 'vat' => $item['today']['exemption']);
		},
		'charge' => function ($driver, $driver_row) use (&$case) {
			return ($case['charge'] === 'paid') ? array('success' => true, 'status' => 'paid', 'transaction_id' => 'pi_1')
				: array('success' => false, 'status' => 'failed', 'charge' => 'refused', 'transaction_id' => '', 'error' => 'declined');
		},
		'seal' => function ($token) { return $token; },
		'save' => function ($old, $plan) use (&$row) {
			$row = array_merge($row, $plan['fields']);
			$row['status'] = ($plan['status'] !== '') ? $plan['status'] : $row['status'];

			return true;
		},
		'write_order' => function ($row, $first, $answer, $now) use (&$out, &$last) {
			$figures = pg_subscription_renewal_figures($row, $first['item']);
			$written = pg_subscription_renewal_tax_columns(pg_subscription_renewal_tax_order($first['order'], $first['vat'], $first['item']['today']['rate'], $figures['rate']));
			$last = array('price' => $figures['price'], 'quantity' => $figures['quantity'], 'tax_total' => $figures['tax'], 'tax_rate' => $figures['rate']);
			$out['charged'][] = $row['amount'] . '@' . date('m-d', $now) . ' tax ' . $figures['tax'] . ($written['tax_exempt'] ? ' exempt' : ' taxed');

			return 880;
		},
		'log' => function ($message) {},
		'mail' => function ($id, $event_id, $event, $before, $after, $order_id = 0, $detail = '') {},
		'price_notice' => function ($id) use (&$notices) { return $notices; },
		'event' => function ($id, $kind, $order_id, $amount, $text, $remote = '') use (&$notices, &$row, &$out) {
			if ($kind === 'price_notice') {
				array_unshift($notices, array('amount' => (string) $amount, 'detail' => $text));
				$row['notice_amount'] = (string) $amount;
				$out['told'][] = $amount . '@' . $text;
			}

			return 900;
		},
		'exemption_due' => function ($now) use (&$row, &$notices) {
			return (pg_subscription_renewal_is_due($row, $now) && $notices && (strpos($notices[0]['detail'], ' exemption_ended') !== false)) ? array(7) : array();
		},
	);

	foreach ($days as $day => $change) {
		$now = strtotime($day . ' 11:00:00');
		$case = $change + $case;
		$row['product_price'] = (string) ($change['price'] ?? $row['product_price']);

		pg_subscription_exemptions_run($now, $io);

		if (pg_subscription_renewal_is_due($row, $now)) {
			pg_subscription_renewal_run_row(7, $now, $io);
		}

		pg_subscription_price_notice_run_row($row, $now, $io);
		$next = pg_subscription_price_next_change($row['amount'], $notices, $day);
		$out['pending'][$day] = $next ? $next['amount'] . '@' . $next['date'] : '';
	}

	$out['row'] = $row;

	return $out;
}

// Every day from one date to another, with the changes given.
function subscription_exemption_test_daily($from, $to, array $changes, array $over = array())
{
	$days = array();

	for ($day = $from; $day <= $to; $day = date('Y-m-d', strtotime($day . ' +1 day'))) {
		$days[$day] = $changes[$day] ?? array();
	}

	return subscription_exemption_test_days($days, $over);
}

function test_subscription_exemption_without_a_certificate_goes_on_as_before()
{
	$run = subscription_exemption_test_daily('2027-01-01', '2027-04-02', array());

	pg_assert_same(array(), $run['told'], 'nobody is told anything');
	pg_assert_same(array('10000@02-01 tax 0 exempt', '10000@03-01 tax 0 exempt', '10000@04-01 tax 0 exempt'), $run['charged']);
}

function test_subscription_exemption_ended_is_told_ahead_and_taxed_after()
{
	$run = subscription_exemption_test_daily('2027-01-01', '2027-03-02', array('2027-01-01' => array('until' => '2027-01-31')));

	pg_assert_same(array('12000@2027-02-01 exemption_ended'), $run['told'], 'once');
	pg_assert_same('', $run['pending']['2027-01-14']);
	pg_assert_same('12000@2027-02-01', $run['pending']['2027-01-15'], '17 days before the charge, at least 14');
	pg_assert_same(array('12000@02-01 tax 2000 taxed', '12000@03-01 tax 2000 taxed'), $run['charged']);
}

function test_subscription_exemption_ending_on_the_day_of_the_renewal_still_holds()
{
	$run = subscription_exemption_test_daily('2027-01-01', '2027-03-02', array('2027-01-01' => array('until' => '2027-02-01')));

	pg_assert_same(array('12000@2027-03-01 exemption_ended'), $run['told']);
	pg_assert_same(array('10000@02-01 tax 0 exempt', '12000@03-01 tax 2000 taxed'), $run['charged']);
}

// Nobody pays more without 14 days' notice: the renewal in between is free.
function test_subscription_exemption_found_late_waits_for_the_next_renewal()
{
	$run = subscription_exemption_test_daily('2027-01-25', '2027-03-02', array('2027-01-25' => array('until' => '2027-01-26')));

	pg_assert_same(array('12000@2027-03-01 exemption_ended'), $run['told']);
	pg_assert_same(array('10000@02-01 tax 0 exempt', '12000@03-01 tax 2000 taxed'), $run['charged']);

	// The setting turned on, for a customer without a certificate.
	$run = subscription_exemption_test_daily('2027-01-10', '2027-03-02', array('2027-01-20' => array('needs' => true)));
	pg_assert_same(array('12000@2027-03-01 exemption_ended'), $run['told']);
	pg_assert_same('10000@02-01 tax 0 exempt', $run['charged'][0]);

	$run = subscription_exemption_test_daily('2027-01-10', '2027-02-02', array('2027-01-10' => array('needs' => true)));
	pg_assert_same(array('12000@02-01 tax 2000 taxed'), $run['charged']);
}

function test_subscription_exemption_renewed_in_time_takes_the_notice_back()
{
	$begin = array('until' => '2027-01-31');

	// Up to the very day of the charge, before the job charges.
	foreach (array('2027-01-20', '2027-02-01') as $given) {
		$run = subscription_exemption_test_daily('2027-01-10', '2027-03-02', array('2027-01-10' => $begin, $given => array('until' => '2028-01-31')));
		pg_assert_same(array('12000@2027-02-01 exemption_ended', '10000@2027-03-01 exemption_valid'), $run['told'], $given);
		pg_assert_same(array('10000@02-01 tax 0 exempt', '10000@03-01 tax 0 exempt'), $run['charged'], $given);
		pg_assert_same('', $run['pending'][$given], $given . ': no coming amount is shown any more');
	}

	// The setting turned off again.
	$run = subscription_exemption_test_daily('2027-01-10', '2027-02-02', array('2027-01-10' => array('needs' => true), '2027-01-20' => array('needs' => false)));
	pg_assert_same(array('10000@02-01 tax 0 exempt'), $run['charged']);
}

// Renewed, but only just past the date told: one notice with the later date.
function test_subscription_exemption_renewed_for_one_more_charge_moves_the_date()
{
	foreach (array('2027-02-01', '2027-02-03') as $until) {
		$run = subscription_exemption_test_daily('2027-01-10', '2027-03-02', array('2027-01-10' => array('until' => '2027-01-31'), '2027-01-20' => array('until' => $until)));

		pg_assert_same(array('12000@2027-02-01 exemption_ended', '12000@2027-03-01 exemption_ended'), $run['told'], $until);
		pg_assert_same('12000@2027-03-01', $run['pending']['2027-01-20'], $until);
		pg_assert_same(array('10000@02-01 tax 0 exempt', '12000@03-01 tax 2000 taxed'), $run['charged'], $until);
	}

	// Renewed, and still over on the date told: what was told is right.
	$run = subscription_exemption_test_daily('2027-01-10', '2027-02-02', array('2027-01-10' => array('until' => '2027-01-15'), '2027-01-20' => array('until' => '2027-01-31')));
	pg_assert_same(array('12000@2027-02-01 exemption_ended'), $run['told']);
}

function test_subscription_exemption_that_returns_after_the_tax_began()
{
	$run = subscription_exemption_test_daily('2027-01-10', '2027-04-02', array('2027-01-10' => array('until' => '2027-01-31'), '2027-02-20' => array('until' => '2028-01-31')));

	pg_assert_same(array('12000@2027-02-01 exemption_ended', '10000@2027-04-01 exemption_valid'), $run['told']);
	pg_assert_same(array('12000@02-01 tax 2000 taxed', '12000@03-01 tax 2000 taxed', '10000@04-01 tax 0 exempt'), $run['charged']);

	// One that is over again before the lower amount could be charged.
	$run = subscription_exemption_test_daily('2027-01-10', '2027-04-02', array('2027-01-10' => array('until' => '2027-01-31'), '2027-02-20' => array('until' => '2027-03-20')));
	pg_assert_same(array('12000@2027-02-01 exemption_ended'), $run['told']);
	pg_assert_same('12000@04-01 tax 2000 taxed', $run['charged'][2]);
}

// A yearly one: told when the end is near, not at every change a year ahead.
function test_subscription_exemption_of_a_yearly_subscription()
{
	$yearly = array('period' => 'yearly', 'next_charge_at' => (string) mktime(10, 0, 0, 12, 1, 2027));
	$run = subscription_exemption_test_daily('2027-01-01', '2027-12-02', array('2027-01-01' => array('until' => '2027-11-15')), $yearly);

	pg_assert_same(array('12000@2027-12-01 exemption_ended'), $run['told']);
	pg_assert_same('', $run['pending']['2027-10-28']);
	pg_assert_same('12000@2027-12-01', $run['pending']['2027-10-30']);
	pg_assert_same(array('12000@12-01 tax 2000 taxed'), $run['charged']);
}

function test_subscription_exemption_beside_a_price_change()
{
	$run = subscription_exemption_test_daily('2027-01-10', '2027-03-02', array('2027-01-10' => array('until' => '2027-01-31'), '2027-01-25' => array('price' => 11000)));

	pg_assert_same(array('12000@2027-02-01 exemption_ended', '13200@2027-03-01 exemption_ended'), $run['told'], 'the reason again: the tax is still not charged');
	pg_assert_same(array('10000@02-01 tax 0 exempt', '13200@03-01 tax 2200 taxed'), $run['charged']);
}

// A failed charge is tried again at the amount it was tried at.
function test_subscription_exemption_ends_while_a_charge_is_tried_again()
{
	$run = subscription_exemption_test_daily('2027-01-20', '2027-03-02', array('2027-01-20' => array('until' => '2027-02-01'), '2027-02-01' => array('charge' => 'declined'), '2027-02-02' => array('charge' => 'paid')));

	pg_assert_same('10000', explode('@', $run['charged'][0])[0]);
	pg_assert_contains(' exempt', $run['charged'][0]);
	pg_assert_contains('12000@03-01 tax 2000 taxed', $run['charged'][1]);
}

// 120.00 with the tax inside: the exempt customer pays 100.00.
function test_subscription_exemption_where_prices_hold_their_tax()
{
	$run = subscription_exemption_test_daily('2027-01-10', '2027-03-02', array('2027-01-10' => array('until' => '2027-02-01')),
		array('include_tax' => 1, 'own_rate' => 20.0, 'product_price' => '12000'));

	pg_assert_same(array('12000@2027-03-01 exemption_ended'), $run['told']);
	pg_assert_same(array('10000@02-01 tax 0 exempt', '12000@03-01 tax 2000 taxed'), $run['charged']);
}

// 1,999 yen: no half yen is told or charged.
function test_subscription_exemption_in_a_currency_without_cents()
{
	$run = subscription_exemption_test_daily('2027-01-10', '2027-03-02', array('2027-01-10' => array('until' => '2027-01-31')),
		array('step' => 100, 'amount' => '199900', 'price' => '199900', 'product_price' => '199900'));

	pg_assert_same(array('239900@2027-02-01 exemption_ended'), $run['told']);
	pg_assert_same('239900@02-01 tax 40000 taxed', $run['charged'][0]);
}

function test_subscription_exemption_words()
{
	pg_assert_same(array('date' => '2027-02-01', 'reason' => 'exemption_ended', 'currency' => 'JPY', 'net' => 200000), pg_subscription_notice_parts('2027-02-01 exemption_ended JPY 200000'));
	pg_assert_same('tax_exemption_ended', pg_subscription_notice_reason_code('exemption_ended'));
	pg_assert_same('tax_exemption_valid', pg_subscription_notice_reason_code('exemption_valid'));
	pg_assert_contains('no tax exemption certificate', pg_subscription_notice_reason_text('exemption_ended', ''));
	pg_assert_contains('no tax is charged', pg_subscription_notice_reason_text('exemption_valid', ''));

	$date = function ($time) { return date('Y-m-d', $time); };
	$order = array('tax_exempt' => '1', 'vat_id' => '');
	pg_assert_same('Tax-Exempt', pg_subscription_tax_fact($order, null, false, null, $date));
	pg_assert_contains('Tax is charged from the date of the new amount on.', pg_subscription_tax_fact($order, null, false, array('reason' => 'exemption_ended'), $date));
	pg_assert_contains('tax is charged.', pg_subscription_tax_fact($order, null, true, null, $date));
	pg_assert_contains('No tax is charged from', pg_subscription_tax_fact($order, null, true, array('reason' => 'exemption_valid'), $date));
	pg_assert_contains('no tax exemption certificate is valid', pg_subscription_operator_event_detail('price_notice', '2027-02-01 exemption_ended', $date));
}

// The readers themselves, over a database, on today's date.
function subscription_exemption_test_read(array $case)
{
	$lines = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/subscription_exemption_run.php') . ' ' . escapeshellarg(json_encode($case)) . ' 2>&1', $lines);
	$answer = json_decode(implode("\n", $lines), true);
	pg_assert_true(is_array($answer), implode("\n", $lines));

	return (array) $answer;
}

function test_subscription_exemption_is_read_for_its_own_place_and_day()
{
	$free = array('notice' => '10000 valid', 'charge' => '10000 valid', 'order' => 1, 'tax' => 0);

	pg_assert_same($free, subscription_exemption_test_read(array()), 'no certificate, the setting off');
	pg_assert_same($free, subscription_exemption_test_read(array('certificates' => array(array('US', 'TX', null)))));
	pg_assert_same($free, subscription_exemption_test_read(array('certificates' => array(array('', '', null)), 'needs' => true, 'allow' => false)), 'the switch for new sales ends nothing');
	pg_assert_same('12000 ended', subscription_exemption_test_read(array('needs' => true))['notice']);
	pg_assert_same('12000 ended', subscription_exemption_test_read(array('certificates' => array(array('US', 'CA', null))))['notice'], 'another state');

	// The last day is the day of the charge, in the site's own time zone.
	foreach (array('Pacific/Kiritimati', 'Pacific/Pago_Pago') as $zone) {
		$read = subscription_exemption_test_read(array('zone' => $zone, 'certificates' => array(array('US', 'TX', 'today'))));
		pg_assert_same('10000 valid', $read['charge'], $zone);
		pg_assert_same('12000 ended', $read['notice'], $zone . ': the next one is told');
		$read = subscription_exemption_test_read(array('zone' => $zone, 'certificates' => array(array('US', 'TX', 'yesterday'))));
		pg_assert_same(array('12000 ended', '1', '0'), array($read['charge'], (string) $read['order'], (string) $read['tax']), $zone . ': over, and not told: this one is still charged without tax');
	}

	// Told, and its day has come.
	$told = array('certificates' => array(array('US', 'TX', 'yesterday')), 'amount' => 12000, 'told' => 'exemption_ended');
	pg_assert_same(array(0, 2000), array_values(array_intersect_key(subscription_exemption_test_read($told), array('order' => 1, 'tax' => 1))), 'taxed, and no longer marked exempt');
}

function test_subscription_exemption_of_a_mixed_order_and_a_vat_id()
{
	// The line itself was taxed beside exempt ones: a certificate changes nothing.
	$read = subscription_exemption_test_read(array('line_tax' => 2000, 'amount' => 12000, 'certificates' => array(array('US', 'TX', null))));
	pg_assert_same(array('notice' => '12000 none', 'charge' => '12000 none', 'order' => 0, 'tax' => 2000), $read);

	// A reverse charge is not asked for a certificate.
	$read = subscription_exemption_test_read(array('vat_id' => 'FR40303265045', 'needs' => true));
	pg_assert_same('none', explode(' ', $read['notice'])[1]);
}

function test_subscription_exemption_runs_before_the_charges()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/subscription_renewal.php');
	$run = substr($source, strpos($source, 'function pg_subscription_renewals_run('));
	pg_assert_true(strpos($run, 'pg_subscription_exemptions_run(') < strpos($run, 'pg_subscription_renewals_charge_due('));
	pg_assert_contains("s.status IN ('active', 'past_due') AND (s.next_charge_at > 0) AND (s.next_charge_at <= ?)", pg_subscription_exemption_due_sql());
}
