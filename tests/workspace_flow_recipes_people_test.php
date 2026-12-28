<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the ready setups of Flows quick setup listed under Customers,
 * Reservations, Volunteers, By time and By hand: each is offered with its
 * own start alone, is a flow with nothing wrong once the person has given
 * what it asks, writes no moment or amount as the event carries it, and
 * writes nothing the site sends to that person by itself.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/workspace_flow_quick_test.php');

// key => area, the one start it is offered with, its steps in order.
function flow_recipes_people_test_list()
{
	return array(
		'hot_call'          => array('customers', 'event:customer.hot', array('task_open', 'notify')),
		'welcome_back'      => array('customers', 'event:customer.rhythm_stage_changed', array('email', 'notify')),
		'credit_given'      => array('customers', 'event:credit.issued', array('email')),
		'course_done'       => array('customers', 'event:course.completed', array('email', 'notify')),
		'affiliate_look'    => array('customers', 'event:affiliate.applied', array('task_open', 'notify')),
		'consent_withdrawn' => array('customers', 'event:customer.consent_changed', array('task_open')),
		'booking_moved'     => array('bookings', 'event:booking.rescheduled', array('notify')),
		'after_visit'       => array('bookings', 'event:booking.completed', array('delay', 'email')),
		'queue_missed'      => array('bookings', 'event:queue.no_show', array('task_open', 'email')),
		'seat_reserved'     => array('bookings', 'event:calendar_event.reserved', array('email', 'notify')),
		'big_group'         => array('bookings', 'event:calendar_event.reserved', array('task_open', 'notify')),
		'volunteer_applied' => array('volunteers', 'event:volunteer.applied', array('task_open', 'email')),
		'shift_short'       => array('volunteers', 'event:shift.unfilled', array('notify', 'task_open')),
		'shift_taken'       => array('volunteers', 'event:shift.signed_up', array('email')),
		'weekly_report'     => array('time', 'schedule', array('report')),
		'monthly_task'      => array('time', 'schedule', array('task_open', 'notify')),
		'daily_checkin'     => array('time', 'schedule', array('checkin')),
		'hand_task'         => array('hand', 'manual', array('task', 'notify')),
	);
}

// The setup's flow with what the person is asked given: a value of "Only
// when", a channel, a task's title.
function flow_recipes_people_test_built($catalogue, $recipe)
{
	$steps = array_map(function ($step) {
		$fill = array('channel_id' => 7, 'title' => 'Typed');

		foreach (array('report' => 'channel_id', 'checkin' => 'channel_id', 'task' => 'title', 'task_open' => 'title') as $kind => $key) {
			if (($step['kind'] === $kind) && empty($step['config'][$key])) {
				$step['config'][$key] = $fill[$key];
			}
		}

		return $step;
	}, $recipe['steps']);
	$when = array_map(function ($row) {
		return array('value' => ($row['value'] !== '') ? $row['value'] : '10') + $row;
	}, $recipe['only_when']);

	return ws_flow_quick_graph($catalogue, array('start' => $recipe['fits'][0], 'config' => $recipe['config'], 'only_when' => $when, 'steps' => $steps));
}

function test_flow_recipes_people_offered_with_their_start_alone()
{
	$catalogue = ws_flow_quick_test_catalogue();
	$recipes = array_column($catalogue['recipes'], null, 'key');
	$offered = array();

	foreach (array_keys($catalogue['starts']) as $start) {
		foreach (ws_flow_quick_recipes_for($catalogue, $start) as $recipe) {
			$offered[$recipe['key']][] = $start;
		}
	}

	foreach (flow_recipes_people_test_list() as $key => $expected) {
		pg_assert_true(isset($recipes[$key]), $key . ' is a ready setup');
		pg_assert_same($expected[0], $recipes[$key]['area'], $key . ' area');
		pg_assert_same(array($expected[1]), $offered[$key], $key . ' is offered with its start alone');
		pg_assert_same($expected[2], array_column($recipes[$key]['steps'], 'kind'), $key . ' steps');

		// Without the start it is not there.
		$event = str_replace('event:', '', $expected[1]);
		$events = array_diff_key(ws_flow_quick_test_fill()['events'], array($event => 1));
		$without = ws_flow_quick_test_catalogue(array('events' => $events, 'starts' => array_values(array_diff(array('manual', 'schedule'), array($expected[1])))));

		pg_assert_false(in_array($key, array_column(array_filter($without['recipes'], function ($recipe) {
			return $recipe['usable'];
		}), 'key'), true), $key . ' without its start');
	}
}

// Every value a text reads is one the start or an earlier box gives.
function test_flow_recipes_people_pass_the_flow_check()
{
	$catalogue = ws_flow_quick_test_catalogue();
	$recipes = array_column($catalogue['recipes'], null, 'key');

	foreach (array_keys(flow_recipes_people_test_list()) as $key) {
		$built = flow_recipes_people_test_built($catalogue, $recipes[$key]);

		pg_assert_true($built['ok'], $key . ' builds: ' . $built['error']);
		pg_assert_same(array(), array_column($built['ok'] ? ws_flow_graph_check($built['graph']) : array(), 'text'), $key . ' has nothing wrong');
	}
}

// "Only when": a value of the start, a fixed one among the few it can be,
// so the dialog shows its name and not its code; one is asked.
function test_flow_recipes_people_only_when()
{
	$catalogue = ws_flow_quick_test_catalogue();
	$asked = array();
	$fixed = array();

	foreach (array_column($catalogue['recipes'], null, 'key') as $key => $recipe) {
		if (!isset(flow_recipes_people_test_list()[$key])) {
			continue;
		}

		$fields = array_column($catalogue['starts'][$recipe['fits'][0]]['fields'], null, 'key');

		foreach ($recipe['only_when'] as $row) {
			pg_assert_true(isset($fields[$row['field']]), $key . ' reads ' . $row['field']);
			pg_assert_true(in_array($row['op'], ws_flow_quick_operators($fields[$row['field']]['type']), true), $key . ' compares as its type does');

			if ($row['value'] === '') {
				$asked[] = $key;
			} else {
				$fixed[$key][] = array($row['field'], $row['op'], $row['value']);
				pg_assert_true(isset($fields[$row['field']]['values'][$row['value']]), $key . ' names ' . $row['value']);
			}
		}
	}

	pg_assert_same(array('big_group'), $asked);
	pg_assert_same(array(
		'welcome_back'      => array(array('trigger.stage', 'eq', 'won_back')),
		'credit_given'      => array(array('trigger.kind', 'eq', 'manual')),
		'consent_withdrawn' => array(array('trigger.consent_status', 'eq', 'refused'), array('trigger.consent_source', 'neq', 'signup'),
			array('trigger.consent_source', 'neq', 'checkout'), array('trigger.consent_source', 'neq', 'form')),
		'shift_taken'       => array(array('trigger.how', 'eq', 'sign_up')),
	), $fixed);
}

// The raw values of an event are for conditions: a reader gets the site's
// time and money.
function test_flow_recipes_people_no_raw_moment_or_amount()
{
	foreach (ws_flow_quick_recipes(array('me' => 5)) as $recipe) {
		pg_assert_same(0, preg_match('/\{\{trigger\.(?:[a-z_]*_at|amount|balance)[}|]/', (string) json_encode($recipe['steps'])), $recipe['key']);
	}
}

// The site writes these by itself: the e-mail of an application, of a moved
// booking, of a called number, of a referral's reward.
function test_flow_recipes_people_write_nothing_the_site_writes()
{
	foreach (ws_flow_quick_recipes(array('me' => 5)) as $recipe) {
		if (array_intersect($recipe['fits'], array('event:affiliate.applied', 'event:affiliate.approved', 'event:booking.rescheduled', 'event:booking.cancelled',
			'event:queue.joined', 'event:queue.called', 'event:referral.rewarded', 'event:volunteer.approved', 'event:user.created'))) {
			pg_assert_same(array(), array_values(array_intersect(array_column($recipe['steps'], 'kind'), array('email', 'sms', 'whatsapp'))), $recipe['key']);
		}
	}
}

// The start's settings: each kind of repeat.
function test_flow_recipes_people_repeats()
{
	$recipes = array_column(ws_flow_quick_recipes(array('me' => 5, 'today' => '2026-12-26')), null, 'key');

	pg_assert_same(array('2026-12-28', 'weekly', array(1)), array($recipes['weekly_report']['config']['date'], $recipes['weekly_report']['config']['repeat'], $recipes['weekly_report']['config']['days']));
	pg_assert_same(array('2027-01-01', 'monthly'), array($recipes['monthly_task']['config']['date'], $recipes['monthly_task']['config']['repeat']));
	pg_assert_same(array('2026-12-27', 'daily'), array($recipes['daily_checkin']['config']['date'], $recipes['daily_checkin']['config']['repeat']));
}

function test_flow_trigger_worded()
{
	$zone = date_default_timezone_get();
	date_default_timezone_set('Europe/Berlin');

	pg_assert_same(pg_short_time_text(gmmktime(8, 30, 0, 1, 4, 2027)), ws_flow_trigger_worded('moment', '2027-01-04T08:30:00Z'), 'the site\'s own hour');
	pg_assert_same('09:30', date('H:i', strtotime('2027-01-04T08:30:00Z')));
	// Midnight in Berlin: the credit's last day is the day before.
	pg_assert_same(pg_short_time_text(gmmktime(12, 0, 0, 12, 31, 2026), 'date'), ws_flow_trigger_worded('last_day', '2026-12-31T23:00:00Z'));
	pg_assert_same(ws_money_out(2550), ws_flow_trigger_worded('money', 2550));

	foreach (array('moment', 'last_day', 'money') as $as) {
		pg_assert_same('', ws_flow_trigger_worded($as, null), $as . ' of nothing');
		pg_assert_same('', ws_flow_trigger_worded($as, 'soon'), $as . ' of a word');
	}

	$values = ws_step_trigger_values(array('trigger' => 'event', 'event' => 'credit.issued',
		'event_payload' => array('id' => 3, 'customer_id' => 9, 'amount' => 2550, 'expires_at' => null)), true);

	pg_assert_same(array('2550', ws_money_out(2550), ''), array($values['amount'], $values['amount_text'], $values['last_day_text']));

	$values = ws_step_trigger_values(array('trigger' => 'event', 'event' => 'shift.signed_up',
		'event_payload' => array('id' => 3, 'contact_id' => 9, 'start_at' => '2027-01-04T08:30:00Z', 'end_at' => '2027-01-04T11:30:00Z')), false);

	pg_assert_same('', $values['start_text'], 'an owner who may not see the record reads nothing');
	date_default_timezone_set($zone);
}
