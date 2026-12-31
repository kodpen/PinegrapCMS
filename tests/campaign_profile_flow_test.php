<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the converter of e-mail campaign profiles into flows
 * (includes/fn/campaign_profile_flow.php): the start, Wait and e-mail box
 * each profile becomes, the fields no start fills, chains and their
 * followers, the owner, the limits, the graph a flow checks as valid, a
 * chain that stays whole, the report's lines, and the starting sites'
 * profiles as worked out by hand.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/templates.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flows.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_runs.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/steps.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/scheduled.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/watch.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_anchors.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_conditions.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_mail_person.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_mail_campaign.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_mail_fields.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/campaign_profile_flow.php');

// A profile row as the table keeps it, with what the test changes.
function campaign_profile_flow_test_row($id, $values = array())
{
	return $values + array(
		'id' => $id, 'name' => 'Profile ' . $id, 'enabled' => 1, 'action' => 'order_shipped', 'action_item_id' => 0,
		'subject' => 'Your order', 'format' => 'plain_text', 'body' => 'It is on its way.', 'page_id' => 0,
		'from_name' => '', 'from_email_address' => '', 'reply_email_address' => '', 'bcc_email_address' => '',
		'schedule_time' => '00:00:00', 'schedule_length' => 0, 'schedule_unit' => 'days', 'schedule_period' => 'after',
		'schedule_base' => 'action', 'purpose' => 'transactional', 'created_user_id' => 1,
	);
}

// What the converter is told besides the rows.
function campaign_profile_flow_test_facts($profiles, $stats = array())
{
	$facts = array('texts' => array(), 'stats' => $stats, 'outputs' => array(), 'owners' => array(),
		'limits' => array('delay_max' => 129600, 'max_nodes' => 100, 'starts_hourly' => 60, 'open_runs' => 500));

	foreach ($profiles as $id => $profile) {
		$facts['texts'][$id] = array($profile['subject'], $profile['body']);
		$event = pg_profile_flow_profile_event($profile);

		if ($event !== '') {
			$facts['outputs'][$event] = array_map(function ($output) {
				return $output['key'];
			}, ws_flow_trigger_outputs('event', array('event' => $event)));
			$facts['fields'][$event] = pg_profile_flow_family_names($event);
			$facts['owners'][$id] = array('id' => 1, 'name' => 'admin', 'changed' => false, 'reason' => '');
		}
	}

	return $facts;
}

function test_campaign_profile_flow_starts()
{
	pg_assert_same('order.shipped', pg_profile_flow_event('order_shipped'));
	pg_assert_same('', pg_profile_flow_event('booking_reminder'), 'no start for a booking reminder');
	pg_assert_same('', pg_profile_flow_event('email_campaign_sent'), 'a follower has none of its own');

	$form = pg_profile_flow_start(array('action' => 'custom_form_submitted', 'action_item_id' => 12));

	pg_assert_same(array('event' => 'form.submitted', 'page_id' => 12, 'status' => '', 'channel_id' => 0, 'tell' => 'failures'), $form['start']);
	pg_assert_same('7', pg_profile_flow_start(array('action' => 'contact_group_joined', 'action_item_id' => 7))['start']['status'], 'the group as the filter');

	$calendar = pg_profile_flow_start(array('action' => 'calendar_event_reserved', 'action_item_id' => 5));

	pg_assert_same(array('type' => 'value', 'ref' => '{{trigger.record_id}}', 'op' => 'eq', 'value' => '5'), $calendar['condition']['rule'], 'a Condition on the event');
	pg_assert_same(array(), ws_flow_condition_problems(ws_flow_condition_normalize($calendar['condition']), 'C'), 'one the Condition box takes');
}

function test_campaign_profile_flow_waits()
{
	$wait = function ($values) {
		return pg_profile_flow_wait($values + array('schedule_length' => 0, 'schedule_unit' => 'days', 'schedule_time' => '00:00:00', 'schedule_period' => 'after', 'schedule_base' => 'action'), 129600);
	};

	pg_assert_same(array('ok' => true, 'config' => null, 'minutes' => 0, 'reason' => ''), $wait(array()), 'at once, any time: no Wait box');

	$days = $wait(array('schedule_length' => 3, 'schedule_time' => '10:00:00'));

	pg_assert_same(array('mode' => 'for', 'side' => 'before', 'at' => '', 'amount' => 3, 'unit' => 'days', 'time' => '10:00', 'passed' => 'go'), $days['config']);
	pg_assert_same($days['config'], ws_flow_delay_normalize($days['config']), 'kept as the Wait box keeps it');
	pg_assert_same(array(), ws_flow_delay_problems($days['config'], 'W'), 'and valid');
	pg_assert_same(3 * 1440 + 1440, $days['minutes'], 'a send time may add a day');
	pg_assert_same('00:01', $wait(array('schedule_time' => '00:01:00'))['config']['time'], 'a chosen midnight as stored');
	pg_assert_same(5 * 60, $wait(array('schedule_length' => 5, 'schedule_unit' => 'hours'))['minutes']);
	pg_assert_false($wait(array('schedule_length' => 91))['ok'], 'longer than the Wait box may');
	pg_assert_false($wait(array('schedule_length' => 1, 'schedule_period' => 'before'))['ok'], 'before its action');

	$calendar = array('schedule_base' => 'calendar_event_start_time', 'schedule_period' => 'before');
	$until = $wait($calendar + array('schedule_length' => 2));

	pg_assert_same(array('mode' => 'until', 'side' => 'before', 'at' => '{{trigger.start_at}}', 'amount' => 2, 'unit' => 'days', 'time' => '', 'passed' => 'end'), $until['config'], 'until the start less two days; a passed moment ends the run');
	pg_assert_same(array(), ws_flow_delay_problems(ws_flow_delay_normalize($until['config']), 'W'));
	pg_assert_false($wait($calendar + array('schedule_length' => 2, 'schedule_time' => '09:00:00'))['ok'], 'a time of day before the start moves later');
	pg_assert_same(array('mode' => 'until', 'side' => 'after', 'at' => '{{trigger.start_at}}', 'amount' => 2, 'unit' => 'hours', 'time' => '', 'passed' => 'end'),
		$wait(array('schedule_base' => 'calendar_event_start_time', 'schedule_length' => 2, 'schedule_unit' => 'hours'))['config'], 'after the start');
	pg_assert_true($wait(array('schedule_base' => 'calendar_event_start_time', 'schedule_time' => '18:00:00'))['ok'], 'at the start, then a time of day');

	$end = array('schedule_base' => 'calendar_event_end_time');
	$at_end = $wait($end + array('schedule_time' => '10:00:00'));
	pg_assert_same(array('mode' => 'until', 'side' => 'before', 'at' => '{{trigger.end_at}}', 'amount' => 0, 'unit' => 'days', 'time' => '10:00', 'passed' => 'end'), $at_end['config'], 'at the end, then a time of day');
	pg_assert_same(array(), ws_flow_delay_problems(ws_flow_delay_normalize($at_end['config']), 'W'));
	$after_end = $wait($end + array('schedule_length' => 1, 'schedule_time' => '10:00:00'));
	pg_assert_same(array('mode' => 'until', 'side' => 'after', 'at' => '{{trigger.end_at}}', 'amount' => 1, 'unit' => 'days', 'time' => '10:00', 'passed' => 'end'), $after_end['config'], 'a day after the end');
	pg_assert_same($after_end['config'], ws_flow_delay_normalize($after_end['config']), 'kept as the Wait box keeps it');
	pg_assert_same('It waits longer than a flow\'s Wait box may.', $wait($end + array('schedule_length' => 91))['reason']['string'], 'longer than the box may');
	pg_assert_same('It waits longer than a flow\'s Wait box may.', $wait(array('schedule_base' => 'calendar_event_start_time', 'schedule_length' => 91))['reason']['string']);
	pg_assert_false($wait(array('schedule_period' => 'before', 'schedule_length' => 1) + $end)['ok'], 'before the end stays refused');
	pg_assert_false($wait(array('schedule_period' => 'before') + $end)['ok']);
	pg_assert_contains('plus', pg_profile_flow_box_line(array('kind' => 'delay', 'config' => $after_end['config'])), 'the report\'s line says after');

	// Before the start with no length: the profile sends at that time on
	// the day of the start or the day before, never after the start.
	pg_assert_false($wait($calendar + array('schedule_time' => '09:00:00'))['ok'], 'a time of day before the start, length 0, moves later');
	pg_assert_true($wait($calendar)['ok'], 'at the start itself');
	// A Wait box refuses to wait more than 90 days before its date too.
	$far = $wait($calendar + array('schedule_length' => 91));
	pg_assert_false($far['ok'], 'longer before the start than the Wait box may');
	pg_assert_same('It waits longer than a flow\'s Wait box may.', $far['reason']['string'] ?? '');
}

function test_campaign_profile_flow_email()
{
	$plain = pg_profile_flow_email(campaign_profile_flow_test_row(1, array('purpose' => 'commercial', 'from_name' => 'Shop', 'from_email_address' => 'info@example.com', 'bcc_email_address' => 'copy@example.com')));

	pg_assert_same(array('record_person', 'marketing', 'It is on its way.', 0), array($plain['recipient'], $plain['purpose'], $plain['body'], $plain['page_id']));
	pg_assert_same(array('Shop', 'info@example.com', '', 'copy@example.com'), array($plain['from_name'], $plain['from_email'], $plain['reply_to'], $plain['bcc']), 'the sender carried');
	pg_assert_same(array(), ws_step_config_problems('email', ws_step_config_normalize('email', $plain), 'Mail'), 'a box the flow takes');

	$page = pg_profile_flow_email(campaign_profile_flow_test_row(1, array('format' => 'html', 'page_id' => 40, 'body' => 'ignored')));

	pg_assert_same(array('info', 40, ''), array($page['purpose'], $page['page_id'], $page['body']));
}

function test_campaign_profile_flow_fields()
{
	pg_assert_same(array('name', 'order_number', 'x'), pg_profile_flow_fields_used(array('Hi [[^^name^^, ||]]', '^^order_number^^ ^^name^^', '<p>^^x^^%%d%%</p>')));
	pg_assert_same(array('order_reference_code'), pg_profile_flow_fields_missing(array('name', 'order_number', 'order_reference_code'), array('order_number')), 'name comes from the contact');
	// A form field may be named with a hyphen, a space or a letter outside
	// a-z; the campaign fills it, the flow's e-mail box never does.
	pg_assert_same(array('e-mail', 'ad soyad', 'şehir'), pg_profile_flow_fields_used(array('^^e-mail^^ ^^ad soyad^^', '<p>^^şehir^^%%d%%</p>')));
}

function test_campaign_profile_flow_chains()
{
	$profiles = array(
		1 => array('action' => 'order_shipped', 'action_item_id' => 0),
		2 => array('action' => 'email_campaign_sent', 'action_item_id' => 1),
		3 => array('action' => 'email_campaign_sent', 'action_item_id' => 2),
		4 => array('action' => 'email_campaign_sent', 'action_item_id' => 1),
		5 => array('action' => 'email_campaign_sent', 'action_item_id' => 99),
		6 => array('action' => 'email_campaign_sent', 'action_item_id' => 7),
		7 => array('action' => 'email_campaign_sent', 'action_item_id' => 6),
	);
	$split = pg_profile_flow_chains($profiles);

	pg_assert_same(array(1 => array(array(1, 0), array(2, 1), array(4, 1), array(3, 2))), $split['chains'], 'a tree, each after its leader');
	pg_assert_same(array(5, 6, 7), $split['orphans'], 'a gone leader and a ring send nothing');
}

function test_campaign_profile_flow_owner()
{
	$admin = array('id' => 1, 'name' => 'admin');

	pg_assert_same(array('id' => 4, 'name' => 'ayse', 'changed' => false, 'reason' => ''), pg_profile_flow_owner(array('id' => 4, 'name' => 'ayse', 'staff' => true, 'right' => true), $admin));
	pg_assert_same(1, pg_profile_flow_owner(array('id' => 4, 'name' => 'ayse', 'staff' => true, 'right' => false), $admin)['id'], 'without the start\'s right');
	pg_assert_same(1, pg_profile_flow_owner(array('id' => 4, 'name' => 'ayse', 'staff' => false, 'right' => true), $admin)['id'], 'off the staff');
	pg_assert_true(pg_profile_flow_owner(null, $admin)['changed'], 'an account gone');

	// An administrator keeps the flow, with no reason given, whatever the
	// start's right reads.
	pg_assert_same(array('id' => 118, 'name' => 'admin', 'changed' => false, 'reason' => ''),
		pg_profile_flow_owner(array('id' => 118, 'name' => 'admin', 'admin' => true, 'staff' => true, 'right' => false), $admin), 'an administrator keeps it');
}

// The start's right is read from ws_viewer(), which holds the module rights
// a start asks for; ws_rights() holds only the workspace's own.
function test_campaign_profile_flow_owner_reads_module_rights()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/campaign_profile_flow.php');

	pg_assert_true(strpos($source, 'ws_change_viewer_for_id(') !== false, 'the creator read as a viewer');
	pg_assert_true(strpos($source, 'ws_rights_for_id(') === false, 'never the workspace rights alone');
}

// The report tool starts like job.php: a request with HTTP_HOST set is a web
// request to init.php, which redirects it on a site with Secure Mode on.
function test_campaign_profile_flow_report_tool_bootstrap()
{
	$source = file_get_contents(dirname(PG_FUNCTIONS_DIR) . '/tools/campaign_profile_flow_report.php');
	$before = substr($source, 0, (int) strpos($source, "require './init.php';"));

	pg_assert_true(strpos($before, 'unset($_SERVER[\'HTTP_HOST\'])') !== false, 'HTTP_HOST unset before init.php');
	pg_assert_true(!preg_match('/\$_SERVER\[\'HTTP_HOST\'\]\s*=/', $before), 'no HTTP_HOST set');
}

function test_campaign_profile_flow_length_text()
{
	pg_assert_same('1 day', pg_profile_flow_length_text(1, 'days'));
	pg_assert_same('3 days', pg_profile_flow_length_text(3, 'days'));
	pg_assert_same('1 hour', pg_profile_flow_length_text(1, 'hours'));
	pg_assert_same('5 hours', pg_profile_flow_length_text(5, 'hours'));
}

function test_campaign_profile_flow_limits()
{
	$limits = array('starts_hourly' => 60, 'open_runs' => 500);

	pg_assert_same('', pg_profile_flow_limit_reason(array('made' => 300, 'busiest' => 48), 1440, $limits), '80% is still in');
	pg_assert_true(pg_profile_flow_limit_reason(array('made' => 300, 'busiest' => 49), 1440, $limits) !== '', 'over 80% of the hourly starts');
	pg_assert_same(70, pg_profile_flow_open_runs(300, 7 * 1440), 'a week of starts held open');
	pg_assert_true(pg_profile_flow_limit_reason(array('made' => 3000, 'busiest' => 10), 7 * 1440, $limits) !== '', 'over 80% of the open runs');
}

// A chain becomes one valid flow; one profile that stays keeps the chain.
function test_campaign_profile_flow_convert()
{
	$profiles = array(
		1 => campaign_profile_flow_test_row(1, array('name' => 'Shipped', 'enabled' => 0, 'subject' => 'Order ^^order_number^^ shipped')),
		2 => campaign_profile_flow_test_row(2, array('name' => 'How was it', 'action' => 'email_campaign_sent', 'action_item_id' => 1, 'schedule_length' => 7, 'schedule_time' => '10:00:00')),
		3 => campaign_profile_flow_test_row(3, array('name' => 'Booked', 'action' => 'calendar_event_reserved', 'action_item_id' => 5, 'schedule_base' => 'calendar_event_start_time', 'schedule_period' => 'before', 'schedule_length' => 1)),
		4 => campaign_profile_flow_test_row(4, array('name' => 'Reminder', 'action' => 'booking_reminder')),
		5 => campaign_profile_flow_test_row(5, array('name' => 'After it', 'action' => 'email_campaign_sent', 'action_item_id' => 4)),
		6 => campaign_profile_flow_test_row(6, array('name' => 'Ghost', 'action' => 'email_campaign_sent', 'action_item_id' => 99)),
	);
	$plan = pg_profile_flow_convert($profiles, campaign_profile_flow_test_facts($profiles));

	pg_assert_same(array(1, 3), array_keys($plan['flows']));
	pg_assert_same(array(1, 2), $plan['flows'][1]['members']);
	pg_assert_true($plan['flows'][1]['paused'], 'a disabled head becomes a paused flow');

	foreach ($plan['flows'] as $flow) {
		pg_assert_same(array(), ws_flow_graph_check($flow['graph']), 'a graph the flow takes: ' . $flow['name']);
	}

	pg_assert_same(array('start', 'mail_1', 'sent_2', 'wait_2', 'mail_2'), array_column($plan['flows'][1]['graph']['nodes'], 'id'));
	pg_assert_same('{{node.mail_1.sent}}', $plan['flows'][1]['graph']['nodes'][2]['config']['rule']['ref'], 'the follower after the e-mail sent');
	pg_assert_same(array('start', 'calendar', 'wait_3', 'mail_3'), array_column($plan['flows'][3]['graph']['nodes'], 'id'));

	pg_assert_same(array(6, 4, 5), array_keys($plan['left']));
	pg_assert_contains('No start box', pg_profile_flow_reason_text($plan['left'][4]));
	pg_assert_contains('Reminder', pg_profile_flow_reason_text($plan['left'][5]), 'a follower stays with its chain');

	$lines = implode("\n", pg_profile_flow_report_lines($plan, $profiles, array(1 => array('made' => 4, 'busiest' => 1, 'waiting' => 2))));

	pg_assert_contains('“Shipped” (off) becomes a flow, paused', $lines);
	pg_assert_contains('Wait 7 days · then at 10:00', $lines);
	pg_assert_contains('“Reminder” (booking_reminder, on) stays a profile', $lines);
	pg_assert_contains('2 of them ready or paused stay with the campaign job', $lines);
	pg_assert_same(1, substr_count($lines, 'Last 30 days'), 'a profile whose numbers are all 0 has no counts line');
	pg_assert_contains('When something happens: order.shipped', $lines, 'a key with no name is shown as it is');

	$named = implode("\n", pg_profile_flow_report_lines($plan, $profiles, array(), array('order.shipped' => 'An order is shipped')));

	pg_assert_contains('When something happens: An order is shipped', $named, 'the name the flow screen shows');
	pg_assert_contains('Wait until {{trigger.start_at}} less 1 day', $named, 'one day, singular');
}

// A field the start does not fill keeps the whole chain.
function test_campaign_profile_flow_unfilled_field()
{
	$profiles = array(1 => campaign_profile_flow_test_row(1, array('body' => 'Code ^^order_reference_code^^')),
		2 => campaign_profile_flow_test_row(2, array('action' => 'email_campaign_sent', 'action_item_id' => 1)));
	$plan = pg_profile_flow_convert($profiles, campaign_profile_flow_test_facts($profiles));

	pg_assert_same(array(), $plan['flows']);
	pg_assert_contains('^^order_reference_code^^', pg_profile_flow_reason_text($plan['left'][1]));
	pg_assert_contains('Profile 1', pg_profile_flow_reason_text($plan['left'][2]));
}

// The starting sites' profiles as MA9a worked them out by hand.
function test_campaign_profile_flow_starting_sites()
{
	$sender = array('from_email_address' => 'info@example.com', 'reply_email_address' => 'info@example.com', 'bcc_email_address' => 'info@example.com', 'format' => 'html', 'body' => '', 'enabled' => 0);
	$profiles = array(
		1 => campaign_profile_flow_test_row(1, $sender + array('name' => 'Sipariş Yardımı', 'action' => 'order_abandoned', 'page_id' => 10, 'schedule_time' => '10:00:00', 'purpose' => 'commercial')),
		2 => campaign_profile_flow_test_row(2, $sender + array('name' => 'Kargo Yola Çıktı', 'action' => 'order_shipped', 'page_id' => 11)),
	);
	$facts = campaign_profile_flow_test_facts($profiles);
	$facts['texts'][1][] = '<p><a href="/sepet?r=^^order_reference_code^^">Sepetim</a></p>';
	$facts['texts'][2][] = '<p>Merhaba [[^^name^^, ||]]</p>';
	$plan = pg_profile_flow_convert($profiles, $facts);

	pg_assert_same(array(2), array_keys($plan['flows']));
	pg_assert_true($plan['flows'][2]['paused']);

	$mail = $plan['flows'][2]['graph']['nodes'][1];

	pg_assert_same(array('email', 11, 'info', 'info@example.com'), array($mail['kind'], $mail['config']['page_id'], $mail['config']['purpose'], $mail['config']['bcc']));
	pg_assert_same(array(1), array_keys($plan['left']));
	pg_assert_contains('BCC', pg_profile_flow_reason_text($plan['left'][1]), 'a flow leaves the cart\'s link out of a mail with a copy');

	$profiles[1]['bcc_email_address'] = '';
	pg_assert_same(array(1, 2), array_keys(pg_profile_flow_convert($profiles, $facts)['flows']), 'without the copy it becomes a flow');
}

// A follower that is off while its chain is on keeps the chain as profiles: a
// flow would send its mail. A chain all off becomes a paused flow (#13360).
function test_campaign_profile_flow_off_follower()
{
	$profiles = array(
		1 => campaign_profile_flow_test_row(1, array('name' => 'Shipped')),
		2 => campaign_profile_flow_test_row(2, array('name' => 'How was it', 'enabled' => 0, 'action' => 'email_campaign_sent', 'action_item_id' => 1)),
		3 => campaign_profile_flow_test_row(3, array('name' => 'Again', 'action' => 'email_campaign_sent', 'action_item_id' => 2)),
	);
	$plan = pg_profile_flow_convert($profiles, campaign_profile_flow_test_facts($profiles));

	pg_assert_same(array(), $plan['flows'], 'no flow sends the follow-up that was off');
	pg_assert_contains('is off', pg_profile_flow_reason_text($plan['left'][2]));
	pg_assert_contains('How was it', pg_profile_flow_reason_text($plan['left'][1]));
	pg_assert_contains('How was it', pg_profile_flow_reason_text($plan['left'][3]));

	$profiles[1]['enabled'] = 0;
	$profiles[3]['enabled'] = 0;
	$plan = pg_profile_flow_convert($profiles, campaign_profile_flow_test_facts($profiles));

	pg_assert_same(array(1), array_keys($plan['flows']), 'a chain all off becomes a paused flow');
	pg_assert_true($plan['flows'][1]['paused']);

	$profiles[1]['enabled'] = 1;
	$profiles[2]['enabled'] = 1;
	$plan = pg_profile_flow_convert($profiles, campaign_profile_flow_test_facts($profiles));

	pg_assert_same(array(), $plan['flows'], 'an off follower further down keeps the chain too');
	pg_assert_contains('is off', pg_profile_flow_reason_text($plan['left'][3]));
}

// A calendar "before the start" profile is judged by how far ahead its last
// 30 days' reservations were: one over the Wait box's limit keeps it, and
// its runs held open until the start count against the open runs (#13361).
function test_campaign_profile_flow_calendar_ahead()
{
	$profiles = array(1 => campaign_profile_flow_test_row(1, array('name' => 'Booked', 'action' => 'calendar_event_reserved', 'action_item_id' => 5,
		'schedule_base' => 'calendar_event_start_time', 'schedule_period' => 'before', 'schedule_length' => 1)));
	$convert = function ($stats) use ($profiles) {
		return pg_profile_flow_convert($profiles, campaign_profile_flow_test_facts($profiles, array(1 => $stats)));
	};

	pg_assert_same(array(1), array_keys($convert(array('made' => 30, 'busiest' => 1, 'ahead' => 30 * 1440, 'farthest' => 60 * 1440))['flows']), 'all within 90 days');

	$far = $convert(array('made' => 30, 'busiest' => 1, 'ahead' => 30 * 1440, 'farthest' => 100 * 1440));

	pg_assert_same(array(), $far['flows'], 'a reservation over 90 days ahead');
	pg_assert_contains('90 days', pg_profile_flow_reason_text($far['left'][1]));

	$busy = $convert(array('made' => 1000, 'busiest' => 10, 'ahead' => 30 * 1440, 'farthest' => 60 * 1440));

	pg_assert_same(array(), $busy['flows'], 'runs open until the start count');
	pg_assert_contains('runs open', pg_profile_flow_reason_text($busy['left'][1]));

	pg_assert_same(array(1), array_keys($convert(array())['flows']), 'no reservation in 30 days: nothing to judge by');
}

// A profile whose action never fires for the item it names sends nothing
// today: an order, subscription, booking or credit action is asked for item
// 0 alone, a form, contact group or calendar event action for its item. Its
// flow would have mailed every order, or every form sent, so it stays.
function test_campaign_profile_flow_item_never_fired()
{
	$profiles = array(
		1 => campaign_profile_flow_test_row(1, array('name' => 'Old shipped', 'action' => 'order_shipped', 'action_item_id' => 7)),
		2 => campaign_profile_flow_test_row(2, array('name' => 'No form', 'action' => 'custom_form_submitted', 'action_item_id' => 0)),
		3 => campaign_profile_flow_test_row(3, array('name' => 'Shipped', 'action' => 'order_shipped', 'action_item_id' => 0)),
		4 => campaign_profile_flow_test_row(4, array('name' => 'Form', 'action' => 'custom_form_submitted', 'action_item_id' => 9)),
		5 => campaign_profile_flow_test_row(5, array('name' => 'After old', 'action' => 'email_campaign_sent', 'action_item_id' => 1)),
	);
	$plan = pg_profile_flow_convert($profiles, campaign_profile_flow_test_facts($profiles));

	pg_assert_same(array(3, 4), array_keys($plan['flows']), 'only the profiles that fire become flows');
	pg_assert_contains('never fires', pg_profile_flow_reason_text($plan['left'][1]));
	pg_assert_contains('never fires', pg_profile_flow_reason_text($plan['left'][2]));
	pg_assert_contains('Old shipped', pg_profile_flow_reason_text($plan['left'][5]), 'its follower stays with it');
	pg_assert_true(pg_profile_flow_item_fires(array('action' => 'order_shipped', 'action_item_id' => '')), 'an empty item is item 0');
	pg_assert_true(!pg_profile_flow_item_fires(array('action' => 'contact_group_joined', 'action_item_id' => 0)));
	pg_assert_true(pg_profile_flow_item_fires(array('action' => 'calendar_event_reserved', 'action_item_id' => 5)));
}

// A form with a fee starts its profile at the payment, and so does the flow;
// one that may ask for no fee has two moments, which no start box has.
function test_campaign_profile_flow_form_with_a_fee()
{
	$form = array('action' => 'custom_form_submitted', 'action_item_id' => 9);
	$profiles = array(
		1 => campaign_profile_flow_test_row(1, array('name' => 'Paid', 'form_fee' => 'always', 'schedule_length' => 3) + $form),
		2 => campaign_profile_flow_test_row(2, array('name' => 'Sometimes', 'form_fee' => 'maybe') + $form),
		3 => campaign_profile_flow_test_row(3, array('name' => 'After sometimes', 'action' => 'email_campaign_sent', 'action_item_id' => 2)),
		4 => campaign_profile_flow_test_row(4, array('name' => 'Free', 'form_fee' => '') + $form),
		5 => campaign_profile_flow_test_row(5, array('name' => 'No form', 'form_fee' => '', 'action_item_id' => 0) + $form),
	);
	$plan = pg_profile_flow_convert($profiles, campaign_profile_flow_test_facts($profiles));
	$start = function ($id) use ($plan) {
		return array($plan['flows'][$id]['graph']['nodes'][0]['config']['event'], $plan['flows'][$id]['graph']['nodes'][0]['config']['page_id']);
	};

	pg_assert_same(array(1, 4), array_keys($plan['flows']));
	pg_assert_same(array('form.paid', 9), $start(1));
	pg_assert_same(array('form.submitted', 9), $start(4));
	pg_assert_contains('does not always ask for a fee', pg_profile_flow_reason_text($plan['left'][2]));
	pg_assert_contains('Sometimes', pg_profile_flow_reason_text($plan['left'][3]), 'its follower stays with it');
	pg_assert_contains('never fires', pg_profile_flow_reason_text($plan['left'][5]));
}

// A profile counted from its action but set "before" it with a send time
// (a row from before the form forced "after") moves its moment to that time
// on the action's day or the day before, always past: it makes no campaign.
// Its flow would wait for the send time and mail every action, so it stays.
// Before with no send time sends at once, as after does.
function test_campaign_profile_flow_before_action_send_time()
{
	$row = array('schedule_length' => 0, 'schedule_unit' => 'days', 'schedule_time' => '10:00:00', 'schedule_period' => 'before', 'schedule_base' => 'action');
	$never = pg_profile_flow_wait($row, 129600);

	pg_assert_false($never['ok'], 'a send time before its action never comes');
	pg_assert_contains('sends nothing today', $never['reason']['string'] ?? '');
	pg_assert_same(array('ok' => true, 'config' => null, 'minutes' => 0, 'reason' => ''), pg_profile_flow_wait(array('schedule_time' => '00:00:00') + $row, 129600), 'before with no send time: at once');

	$profiles = array(1 => campaign_profile_flow_test_row(1, $row), 2 => campaign_profile_flow_test_row(2, array('action' => 'email_campaign_sent', 'action_item_id' => 1)));
	$plan = pg_profile_flow_convert($profiles, campaign_profile_flow_test_facts($profiles));

	pg_assert_same(array(), $plan['flows'], 'no flow mails what the profile never sent');
	pg_assert_contains('Profile 1', pg_profile_flow_reason_text($plan['left'][2]));
}

// The e-mail box keeps a subject of 250 characters and a text of 20,000;
// a profile's subject (255) or plain text (no limit) beyond them would be
// cut without a word, so the chain stays.
function test_campaign_profile_flow_text_cut()
{
	$long = array(
		1 => campaign_profile_flow_test_row(1, array('body' => str_repeat('Line of text. ', 1500))),
		2 => campaign_profile_flow_test_row(2, array('subject' => str_repeat('y', 253))),
		3 => campaign_profile_flow_test_row(3, array('body' => "Kept whole\r\n\r\n", 'subject' => '  Spaced  subject ')),
	);
	$plan = pg_profile_flow_convert($long, campaign_profile_flow_test_facts($long));

	pg_assert_same(array(3), array_keys($plan['flows']), 'spaces and line ends are no cut');
	pg_assert_contains('longer than', pg_profile_flow_reason_text($plan['left'][1]));
	pg_assert_contains('longer than', pg_profile_flow_reason_text($plan['left'][2]));
}

// What the switch writer's publish would refuse (the flow's problems: a
// plain text profile without a subject or text, a sender that is no
// address) the dry run says too: the chain stays with that reason, never
// "becomes a flow" in the report and fails at the switch.
function test_campaign_profile_flow_publish_problems()
{
	$profiles = array(
		1 => campaign_profile_flow_test_row(1, array('name' => 'No subject', 'subject' => '')),
		2 => campaign_profile_flow_test_row(2, array('name' => 'Bad sender', 'from_email_address' => 'info@')),
		3 => campaign_profile_flow_test_row(3, array('name' => 'After it', 'action' => 'email_campaign_sent', 'action_item_id' => 2)),
		4 => campaign_profile_flow_test_row(4, array('name' => 'Fine')),
	);
	$plan = pg_profile_flow_convert($profiles, campaign_profile_flow_test_facts($profiles));

	pg_assert_same(array(4), array_keys($plan['flows']));
	pg_assert_contains('subject', pg_profile_flow_reason_text($plan['left'][1]));
	pg_assert_contains('From address', pg_profile_flow_reason_text($plan['left'][2]));
	pg_assert_contains('Bad sender', pg_profile_flow_reason_text($plan['left'][3]), 'its follower stays with it');
	pg_assert_same(array(), ws_flow_problems($plan['flows'][4]['graph']), 'what becomes a flow publishes');
}

// Both columns of the difference can be unsigned, and an unsigned difference
// below zero fails the query (error 1690) before GREATEST(0, …) reads it: the
// larger of the two has to be taken before the subtraction.
function test_campaign_profile_flow_ahead_never_below_zero()
{
	$sql = pg_profile_flow_ahead_sql();

	pg_assert_same(1, preg_match('/^\(GREATEST\((.+), ([a-z_]+)\) - ([a-z_]+)\)$/', $sql, $parts), 'the larger is taken before the subtraction: ' . $sql);
	pg_assert_same('UNIX_TIMESTAMP(start_time)', $parts[1]);
	pg_assert_same('created_timestamp', $parts[2]);
	pg_assert_same($parts[2], $parts[3], 'what is taken off is one of the two compared');

	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/campaign_profile_flow.php');
	pg_assert_same(0, preg_match('/UNIX_TIMESTAMP\([a-z_.]+\) - /', $source), 'no bare difference is left in the file');
	pg_assert_same(2, preg_match_all('/\(" \. pg_profile_flow_ahead_sql\(\) \. "\)/', $source), 'the average and the farthest both read it');
}

// The seven automatic e-mails that got a flow start with PF1 to PF5.
function test_campaign_profile_flow_seven_starts()
{
	$starts = array(
		'order_abandoned'            => 'order.abandoned',
		'order_review_request'       => 'order.review_due',
		'product_ordered'            => 'order.product_ordered',
		'credit_expiring'            => 'credit.expiring',
		'access_ending'              => 'access.ending',
		'subscription_price_changed' => 'subscription.price_changed',
		'subscription_updated'       => 'subscription.updated',
	);

	pg_assert_same(array_values($starts), array_values(array_intersect($starts, pg_event_mail_starts())), 'every start of the automatic e-mails has its profile');

	foreach ($starts as $action => $event) {
		$item = ($action === 'product_ordered') ? 12 : 0;
		$profiles = array(1 => campaign_profile_flow_test_row(1, array('name' => $action, 'action' => $action, 'action_item_id' => $item, 'schedule_length' => ($action === 'access_ending') ? 7 : 0)));
		$plan = pg_profile_flow_convert($profiles, campaign_profile_flow_test_facts($profiles));

		pg_assert_same(array(), $plan['left'], $action);
		pg_assert_same($event, $plan['flows'][1]['graph']['nodes'][0]['config']['event'] ?? '', $action);
		pg_assert_same(array(), ws_flow_graph_check($plan['flows'][1]['graph']), 'a graph the flow takes: ' . $action);
	}
}

// The start hears every product; the profile is of one.
function test_campaign_profile_flow_one_product()
{
	$profiles = array(
		1 => campaign_profile_flow_test_row(1, array('name' => 'Machine', 'action' => 'product_ordered', 'action_item_id' => 12, 'schedule_length' => 1)),
		2 => campaign_profile_flow_test_row(2, array('name' => 'No product', 'action' => 'product_ordered', 'action_item_id' => 0)),
	);
	$plan = pg_profile_flow_convert($profiles, campaign_profile_flow_test_facts($profiles));
	$nodes = $plan['flows'][1]['graph']['nodes'];

	pg_assert_same(array('start', 'product', 'wait_1', 'mail_1'), array_column($nodes, 'id'));
	pg_assert_same(array('type' => 'value', 'ref' => '{{trigger.product_id}}', 'op' => 'eq', 'value' => '12'), $nodes[1]['config']['rule']);
	pg_assert_same(array('from' => 'product', 'to' => 'wait_1', 'on' => 'yes'), $plan['flows'][1]['graph']['edges'][1]);
	pg_assert_contains('never fires', pg_profile_flow_reason_text($plan['left'][2]));
}

// "Before the last day" is the start box's days; a send time a Wait box.
function test_campaign_profile_flow_access_days()
{
	$start = function ($values) {
		return pg_profile_flow_start(campaign_profile_flow_test_row(1, $values + array('action' => 'access_ending')))['start'];
	};
	$wait = function ($values) {
		return pg_profile_flow_wait(campaign_profile_flow_test_row(1, $values + array('action' => 'access_ending')), 129600);
	};

	pg_assert_same(7, $start(array('schedule_length' => 7))['days_before']);
	pg_assert_same(7, ws_flow_anchor_normalize('event', $start(array('schedule_length' => 7)))['days_before'], 'kept as the start box keeps it');
	pg_assert_same(2, $start(array('schedule_length' => 48, 'schedule_unit' => 'hours'))['days_before'], 'whole days written in hours');
	pg_assert_same(array('ok' => true, 'config' => null, 'minutes' => 0, 'reason' => ''), $wait(array('schedule_length' => 7)), 'the days are the start\'s, not a Wait box');

	$timed = $wait(array('schedule_length' => 7, 'schedule_time' => '10:00:00', 'schedule_period' => 'before'));

	pg_assert_same(array('mode' => 'for', 'side' => 'before', 'at' => '', 'amount' => 0, 'unit' => 'days', 'time' => '10:00', 'passed' => 'go'), $timed['config']);
	pg_assert_same(1440, $timed['minutes']);
	// The start comes with the first job run after midnight: a Wait box to
	// 00:01 would find it gone by and take the next day's.
	pg_assert_same(null, $wait(array('schedule_length' => 7, 'schedule_time' => '00:01:00'))['config']);

	foreach (array(array('schedule_length' => 0), array('schedule_length' => 91), array('schedule_length' => 36, 'schedule_unit' => 'hours')) as $values) {
		pg_assert_false($wait($values)['ok'], json_encode($values));
	}

	pg_assert_true($wait(array('schedule_length' => 90))['ok']);

	$line = pg_profile_flow_box_line(array('kind' => 'event', 'config' => $start(array('schedule_length' => 7))));

	pg_assert_contains('7 days before the last day', $line);
}

// What the e-mail box builds at send counts as filled; what none builds not.
function test_campaign_profile_flow_family_fields()
{
	$text = array(
		'subscription_price_changed' => '^^subscription_product^^ ^^subscription_new_amount^^ ^^subscription_new_date^^ ^^subscription_change_reason^^ ^^order_number^^ ^^subscription_card_url^^',
		'subscription_updated'       => '^^subscription_amount^^ ^^subscription_next_date^^ ^^subscription_new_amount^^',
		'subscription_renewed'       => '^^subscription_product^^ ^^subscription_quantity^^ ^^order_number^^',
		'credit_issued'              => '^^credit_amount^^ ^^credit_left^^ ^^credit_balance^^ ^^credit_source^^ ^^credit_reason^^ ^^credit_last_day^^ ^^credit_name^^ ^^credit_account_url^^',
		'credit_expiring'            => '^^credit_left^^ ^^credit_account_url^^',
		'access_ending'              => '^^access_product^^ ^^access_last_day^^ ^^access_buy_url^^ ^^access_name^^',
		'order_review_request'       => '^^order_number^^ ^^review_url^^ ^^review_links^^',
		'order_abandoned'            => '^^order_reference_code^^ ^^action_date_and_time^^ ^^name^^',
	);

	foreach ($text as $action => $body) {
		$row = array('action' => $action, 'body' => $body, 'schedule_length' => ($action === 'access_ending') ? 7 : 0);
		$profiles = array(1 => campaign_profile_flow_test_row(1, $row), 2 => campaign_profile_flow_test_row(2, array('body' => $body . ' ^^action_date^^') + $row));
		$plan = pg_profile_flow_convert($profiles, campaign_profile_flow_test_facts($profiles));

		pg_assert_same(array(1), array_keys($plan['flows']), $action);
		pg_assert_same('No value of its start fills ^^action_date^^.', pg_profile_flow_reason_text($plan['left'][2]));
	}
}

// A customer's link goes in the text of a mail to them alone: with it in the
// subject, or a copy to somebody else, the flow's mail would lack it.
function test_campaign_profile_flow_link_left_out()
{
	$stays = function ($values) {
		$profiles = array(1 => campaign_profile_flow_test_row(1, $values));

		return pg_profile_flow_reason_text(pg_profile_flow_convert($profiles, campaign_profile_flow_test_facts($profiles))['left'][1] ?? '');
	};
	$copy = array('bcc_email_address' => 'shop@example.com');

	pg_assert_contains('^^credit_account_url^^', $stays($copy + array('action' => 'credit_expiring', 'body' => '^^credit_left^^ ^^credit_account_url^^')));
	pg_assert_same('', $stays($copy + array('action' => 'credit_expiring', 'body' => '^^credit_left^^')), 'a copy without a link');
	pg_assert_same('', $stays($copy + array('action' => 'order_review_request', 'body' => '^^review_links^^')), 'the review links go in a copy too');
	pg_assert_contains('subject', $stays(array('action' => 'order_review_request', 'subject' => 'Review: ^^review_url^^', 'body' => 'Hello')));
	pg_assert_same('', $stays($copy + array('action' => 'subscription_updated', 'body' => '[[Card: ^^subscription_card_url^^||]]')), 'a link the action never had');
}

// A flow writes its words as they are; a profile's follow the order.
function test_campaign_profile_flow_translated_words()
{
	$profiles = array(1 => campaign_profile_flow_test_row(1), 2 => campaign_profile_flow_test_row(2, array('action' => 'product_ordered', 'action_item_id' => 3)));
	$facts = campaign_profile_flow_test_facts($profiles) + array('translated' => array(2 => true));
	$plan = pg_profile_flow_convert($profiles, $facts);

	pg_assert_same(array(1), array_keys($plan['flows']));
	pg_assert_contains('another language', pg_profile_flow_reason_text($plan['left'][2]));
}

// Two of the five subscription actions write at moments no flow start is told
// of, so their profiles stay, whatever happened on the site; the other three
// convert.
function test_campaign_profile_flow_subscription_moments()
{
	$profiles = array(
		1 => campaign_profile_flow_test_row(1, array('action' => 'subscription_failed')),
		2 => campaign_profile_flow_test_row(2, array('action' => 'subscription_cancelled', 'enabled' => 0)),
		3 => campaign_profile_flow_test_row(3, array('action' => 'subscription_renewed')),
		4 => campaign_profile_flow_test_row(4, array('action' => 'subscription_price_changed')),
		5 => campaign_profile_flow_test_row(5, array('action' => 'subscription_updated')),
	);
	$plan = pg_profile_flow_convert($profiles, campaign_profile_flow_test_facts($profiles));

	pg_assert_same(array(3, 4, 5), array_keys($plan['flows']));
	pg_assert_contains('does not know the saved card', pg_profile_flow_reason_text($plan['left'][1]));
	pg_assert_contains('its last failed charge ends it and when it ends by itself', pg_profile_flow_reason_text($plan['left'][2]));

	// The rule is the difference of the two lists: a moment that mails the
	// action and announces another event, or none.
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_renewal.php');
	$moments = array(array('renewed', 'active', 'active'), array('renewal_failed', 'active', 'past_due'), array('renewal_failed', 'past_due', 'ended'), array('confirm_needed', 'active', 'past_due'),
		array('card_unknown', 'active', 'active'), array('status_cancelled', 'active', 'cancelled'), array('status_ended', 'active', 'ended'));
	$unheard = array();

	foreach ($moments as $moment) {
		$action = pg_subscription_mail_action($moment[0], $moment[1], $moment[2]);

		if (pg_profile_flow_event($action) !== pg_subscription_webhook_event($moment[0], $moment[1], $moment[2])) {
			$unheard[$action][] = $moment[0];
		}
	}

	pg_assert_same(array('subscription_cancelled' => array('renewal_failed', 'status_ended'), 'subscription_failed' => array('card_unknown')), $unheard);

	foreach (array_keys($unheard) as $action) {
		pg_assert_true(pg_profile_flow_moment_reason($action) !== '', $action);
	}

	pg_assert_same('', pg_profile_flow_moment_reason('subscription_renewed'));
}
