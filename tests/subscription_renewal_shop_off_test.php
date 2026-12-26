<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the renewals of subscriptions while the shop is switched off
 * (includes/fn/subscription_renewal_shop_off.php): nothing is charged, a date
 * that comes moves to the next one of its series, a charge sent before is
 * asked about and booked, and nothing missed is charged once the shop is on.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_renewal_shop_off.php');

function renewal_shop_off_test_row(array $over = array())
{
	return array_merge(array(
		'id' => '7', 'user_id' => '17', 'product_id' => '44', 'order_id' => '501', 'order_item_id' => '9001',
		'driver' => 'stripe', 'status' => 'active', 'period' => 'monthly', 'amount' => '17688', 'currency' => 'TRY',
		'next_charge_at' => (string) mktime(15, 0, 0, 3, 10, 2027), 'retry_count' => '0', 'card_last4' => '4242',
		'card_ref' => '', 'created_at' => (string) mktime(15, 0, 0, 1, 10, 2027), 'cancelled_at' => '0', 'ended_at' => '0',
	), $over);
}

// One stored row, the switch, the charges, the events and the mails.
function renewal_shop_off_test_world(array $row = array())
{
	$world = new stdClass();
	$world->row = renewal_shop_off_test_row($row);
	$world->on = false;
	$world->start = '';
	$world->note = null;
	$world->asked = array('success' => true, 'status' => 'none');
	$world->charges = 0;
	$world->orders = 0;
	$world->events = array();
	$world->mails = array();
	$world->locks = 0;

	return $world;
}

function renewal_shop_off_test_io($world)
{
	return array(
		'lock' => function ($id, $wait = 0) use ($world) {
			$world->locks++;
			return true;
		},
		'unlock' => function ($id) use ($world) {
			$world->locks--;
		},
		'read' => function ($id) use ($world) {
			return $world->row;
		},
		'due' => function ($now, $after_at, $after_id, $count) use ($world) {
			$after = ((int) $world->row['next_charge_at'] > $after_at) || (((int) $world->row['next_charge_at'] === $after_at) && ((int) $world->row['id'] > $after_id));
			return ($after && pg_subscription_renewal_is_due($world->row, $now)) ? array($world->row) : array();
		},
		'first_order' => function ($row) use ($world) {
			return array(
				'order' => array('id' => '501', 'reference_code' => 'REF501', 'billing_email_address' => 'a@example.com'),
				'item'  => array('id' => '9001', 'ship_to_id' => '0', 'product_id' => '44', 'product_name' => 'Box', 'quantity' => '1', 'price' => '14990', 'recurring_start_date' => $world->start),
			);
		},
		'charge' => function ($driver, $driver_row) use ($world) {
			$world->charges++;
			return array('success' => true, 'status' => 'paid', 'transaction_id' => 'pi_' . $world->charges, 'amount' => 17688);
		},
		'ask' => function ($driver, $driver_row, $sent) use ($world) {
			return $world->asked;
		},
		'sent_open' => function ($id) use ($world) {
			return $world->note;
		},
		'sent_write' => function ($id, $reference, $amount) use ($world) {
			$world->note = array('id' => 1, 'detail' => $reference, 'amount' => $amount, 'created_at' => (int) $world->row['next_charge_at']);
			return true;
		},
		'sent_close' => function ($id) use ($world) {
			$world->note = null;
		},
		'seal' => function ($token) {
			return 'sealed:' . $token;
		},
		'shop_on' => function () use ($world) {
			return $world->on;
		},
		'save' => function ($row, $plan) use ($world) {
			if (((string) $world->row['status'] !== (string) $row['status']) || ((int) $world->row['next_charge_at'] !== (int) $row['next_charge_at'])) {
				return false;
			}

			$world->row = array_merge($world->row, $plan['fields'], ($plan['status'] !== '') ? array('status' => $plan['status']) : array());

			return true;
		},
		'write_order' => function ($row, $first, $answer, $now) use ($world) {
			return 880 + (++$world->orders);
		},
		'log' => function ($message) {
		},
		'event' => function ($id, $kind, $order_id, $amount, $detail, $remote_event_id = '') use ($world) {
			$world->events[] = $kind;
			return 900 + count($world->events);
		},
		'mail' => function () use ($world) {
			$args = func_get_args();
			$world->mails[] = $args[2];
		},
	);
}

// The nightly run of one day at 03:00, as the switch stands.
function renewal_shop_off_test_night($world, $month, $day, $year)
{
	$now = mktime(3, 0, 0, $month, $day, $year);

	return $world->on
		? pg_subscription_renewals_charge_due($now, 200, renewal_shop_off_test_io($world))
		: pg_subscription_renewals_shop_off_walk($now, renewal_shop_off_test_io($world));
}

function renewal_shop_off_test_date($world)
{
	return date('Y-m-d', (int) $world->row['next_charge_at']);
}

function test_renewal_is_not_charged_while_the_shop_is_off_and_goes_on_from_its_next_date()
{
	$world = renewal_shop_off_test_world();

	// Its day has not come: nothing happens.
	renewal_shop_off_test_night($world, 3, 9, 2027);
	pg_assert_same('2027-03-10', renewal_shop_off_test_date($world));
	pg_assert_same(array(), $world->events);

	// Its day, off: no charge, no mail, a line in the history.
	$counts = renewal_shop_off_test_night($world, 3, 10, 2027);
	pg_assert_same(1, $counts['moved']);
	pg_assert_same('2027-04-10', renewal_shop_off_test_date($world));
	pg_assert_same(array('renewal_shop_off'), $world->events);

	// On again the next day: the missed month is not charged, April is, once.
	$world->on = true;
	renewal_shop_off_test_night($world, 3, 11, 2027);
	pg_assert_same(0, $world->charges);
	renewal_shop_off_test_night($world, 4, 10, 2027);
	renewal_shop_off_test_night($world, 4, 11, 2027);
	pg_assert_same(1, $world->charges);
	pg_assert_same('2027-05-10', renewal_shop_off_test_date($world));
	pg_assert_same(array('renewed'), $world->mails, 'nothing is written about the gap');
	pg_assert_same(0, $world->locks, 'every lock is let go');
}

function test_renewal_long_gaps_never_pile_up()
{
	// Ten weeks off, one run a night.
	$weekly = renewal_shop_off_test_world(array('period' => 'weekly', 'created_at' => (string) mktime(15, 0, 0, 3, 3, 2027)));

	for ($day = 0; $day < 70; $day++) {
		renewal_shop_off_test_night($weekly, 3, 10 + $day, 2027);
	}

	pg_assert_same(10, count($weekly->events));
	$weekly->on = true;

	for ($day = 70; $day < 77; $day++) {
		renewal_shop_off_test_night($weekly, 3, 10 + $day, 2027);
	}

	pg_assert_same(1, $weekly->charges, 'one week, one charge');

	// Two years off with no run at all: at most one period is charged.
	$weekly = renewal_shop_off_test_world(array('period' => 'weekly', 'created_at' => (string) mktime(15, 0, 0, 3, 3, 2027)));
	$weekly->on = true;
	renewal_shop_off_test_night($weekly, 3, 12, 2029);
	renewal_shop_off_test_night($weekly, 3, 13, 2029);
	pg_assert_same(1, $weekly->charges);

	// Two years off with the nightly run on a monthly plan.
	$monthly = renewal_shop_off_test_world();
	renewal_shop_off_test_night($monthly, 3, 20, 2029);
	pg_assert_same('2029-04-10', renewal_shop_off_test_date($monthly), 'the billing day stays');
	pg_assert_same(0, $monthly->charges);
}

function test_renewal_yearly_plan_in_a_gap()
{
	$created = (string) mktime(15, 0, 0, 3, 10, 2026);
	$passed = renewal_shop_off_test_world(array('period' => 'yearly', 'created_at' => $created));
	renewal_shop_off_test_night($passed, 3, 10, 2027);
	pg_assert_same('2028-03-10', renewal_shop_off_test_date($passed));

	$ahead = renewal_shop_off_test_world(array('period' => 'yearly', 'created_at' => $created, 'next_charge_at' => (string) mktime(15, 0, 0, 6, 1, 2027)));
	renewal_shop_off_test_night($ahead, 3, 10, 2027);
	pg_assert_same('2027-06-01', renewal_shop_off_test_date($ahead));
	pg_assert_same(array(), $ahead->events);
}

function test_renewal_first_charge_of_a_later_start_keeps_its_series()
{
	$world = renewal_shop_off_test_world(array('created_at' => (string) mktime(15, 0, 0, 2, 25, 2027)));
	$world->start = '2027-03-10';
	renewal_shop_off_test_night($world, 3, 10, 2027);
	pg_assert_same('2027-04-10', renewal_shop_off_test_date($world), 'not the 25th of the order');
}

function test_renewal_retry_of_a_refused_payment_waits_too()
{
	$world = renewal_shop_off_test_world(array('status' => 'past_due', 'retry_count' => '3', 'next_charge_at' => (string) mktime(15, 0, 0, 3, 21, 2027)));
	renewal_shop_off_test_night($world, 3, 21, 2027);
	pg_assert_same('2027-04-10', renewal_shop_off_test_date($world));
	pg_assert_same('past_due', $world->row['status']);
	pg_assert_same(0, (int) $world->row['retry_count'], 'the next date has all its retries');
	pg_assert_same(array(), $world->mails);
}

function test_renewal_other_states_are_left_alone()
{
	foreach (array('paused', 'cancelled', 'ended') as $status) {
		$world = renewal_shop_off_test_world(array('status' => $status));
		$before = $world->row;
		renewal_shop_off_test_night($world, 3, 10, 2027);
		pg_assert_same($before, $world->row, $status);
	}
}

function test_renewal_switch_off_and_on_the_same_day_charges_once_and_loses_nothing()
{
	// Charged in the night, off and on in the day.
	$world = renewal_shop_off_test_world();
	$world->on = true;
	renewal_shop_off_test_night($world, 3, 10, 2027);
	$world->on = false;
	$world->on = true;
	renewal_shop_off_test_night($world, 3, 10, 2027);
	pg_assert_same(1, $world->charges);

	// Off and on again before the night: charged as if nothing had happened.
	$world = renewal_shop_off_test_world();
	$world->on = true;
	renewal_shop_off_test_night($world, 3, 10, 2027);
	pg_assert_same(1, $world->charges);
}

function test_renewal_switch_moved_while_the_run_is_under_way()
{
	$now = mktime(3, 0, 0, 3, 10, 2027);

	// Off after the run began: the row is not charged and keeps its date.
	$world = renewal_shop_off_test_world();
	pg_subscription_renewals_charge_due($now, 200, renewal_shop_off_test_io($world));
	pg_assert_same(0, $world->charges);
	pg_assert_same('2027-03-10', renewal_shop_off_test_date($world));

	// Off while the card is being charged: the payment is booked, once.
	$world = renewal_shop_off_test_world();
	$world->on = true;
	$io = renewal_shop_off_test_io($world);
	$charge = $io['charge'];
	$io['charge'] = function ($driver, $driver_row) use ($world, $charge) {
		$world->on = false;
		return $charge($driver, $driver_row);
	};
	pg_subscription_renewals_charge_due($now, 200, $io);
	renewal_shop_off_test_night($world, 3, 10, 2027);
	pg_assert_same(array(1, 1), array($world->charges, $world->orders));
	pg_assert_same(array('renewed'), $world->events);

	// On after the off run began: the row is left for the next run.
	$world = renewal_shop_off_test_world();
	$world->on = true;
	pg_subscription_renewals_shop_off_walk($now, renewal_shop_off_test_io($world));
	pg_assert_same('2027-03-10', renewal_shop_off_test_date($world));
	pg_assert_same(0, $world->locks);
}

function test_renewal_charge_sent_before_the_shop_went_off_is_settled()
{
	$note = function ($world) {
		return array('id' => 1, 'amount' => 17688, 'created_at' => mktime(3, 0, 0, 3, 10, 2027),
			'detail' => pg_subscription_renewal_reference($world->row, array('reference_code' => 'REF501')));
	};

	// A run cut short after the charge: the service has it, so it is booked.
	$world = renewal_shop_off_test_world();
	$world->note = $note($world);
	$world->asked = array('success' => true, 'status' => 'paid', 'transaction_id' => 'pi_9', 'amount' => 17688);
	$counts = renewal_shop_off_test_night($world, 3, 11, 2027);
	pg_assert_same(array(0, 1), array($world->charges, $world->orders));
	pg_assert_same(array('renewed'), $world->events);
	pg_assert_same(1, $counts['paid']);
	pg_assert_same('2027-04-10', renewal_shop_off_test_date($world));

	// The service has no such charge: none is sent, the date moves.
	$world = renewal_shop_off_test_world();
	$world->note = $note($world);
	renewal_shop_off_test_night($world, 3, 11, 2027);
	pg_assert_same(array(0, 0), array($world->charges, $world->orders));
	pg_assert_same(array('renewal_shop_off'), $world->events);
	pg_assert_same(null, $world->note);
	pg_assert_same('2027-04-10', renewal_shop_off_test_date($world));

	// Nobody can ask (no keys): the row stays with its charge.
	$world = renewal_shop_off_test_world();
	$world->note = $note($world);
	$io = renewal_shop_off_test_io($world) + array('keys_missing' => function () {
		return true;
	});
	pg_subscription_renewals_shop_off_walk(mktime(3, 0, 0, 3, 11, 2027), $io);
	pg_assert_same('2027-03-10', renewal_shop_off_test_date($world));
	pg_assert_true($world->note !== null);
	pg_assert_same(0, $world->locks);
}

function test_renewal_daily_run_asks_the_shop_first()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/subscription_renewal.php');
	$run = substr($source, strpos($source, 'function pg_subscription_renewals_run('));
	$off = strpos($run, 'if (!pg_subscription_renewal_shop_on())');
	pg_assert_true($off !== false);
	pg_assert_true($off < strpos($run, 'pg_subscription_vat_daily('));
	pg_assert_true($off < strpos($run, 'pg_subscription_renewals_charge_due('));
	pg_assert_same(false, strpos((string) file_get_contents(PG_FUNCTIONS_DIR . '/functions.php'), 'subscription_renewal_shop_off'), 'loaded only by the run that needs it');
}

function test_renewal_shop_off_event_has_words()
{
	pg_assert_same('Not charged: Commerce was switched off', pg_subscription_operator_event_label('renewal_shop_off'));
	pg_assert_same('Not charged: the shop was closed', pg_subscription_customer_event_label('renewal_shop_off'));
	pg_assert_same('', pg_subscription_mail_action('renewal_shop_off', 'active', 'active'));
}
