<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for e-mail campaign profiles switched to their flows
 * (includes/fn/campaign_profile_switch.php): the window around the switch
 * second, the start box keeping the profile and the second as far as the
 * start rule, a chain already switched left out of the next run, and the
 * followers turned off once nothing above them waits.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/email_sql.php');

require_once(__DIR__ . '/helpers/source_reader.php');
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/task_events.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/campaign_profile_flow.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/campaign_profile_switch.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/install_first_day.php');

// A profile row with what the test changes.
function campaign_profile_switch_test_row($id, $values = array())
{
	return $values + array(
		'id' => $id, 'name' => 'Profile ' . $id, 'enabled' => 1, 'action' => 'order_shipped', 'action_item_id' => 0,
		'subject' => 'Your order', 'format' => 'plain_text', 'body' => 'It is on its way.', 'page_id' => 0,
		'from_name' => '', 'from_email_address' => '', 'reply_email_address' => '', 'bcc_email_address' => '',
		'schedule_time' => '00:00:00', 'schedule_length' => 0, 'schedule_unit' => 'days', 'schedule_period' => 'after',
		'schedule_base' => 'action', 'purpose' => 'transactional', 'created_user_id' => 1,
	);
}

// The decided window: before S - 60 never, after S + 60 always, in between
// only when the profile did not mail the person.
function test_campaign_profile_switch_window()
{
	$s = 1000000;

	pg_assert_true(!pg_profile_flow_switch_starts($s - 61, $s, false), 'before the window the profile served it');
	pg_assert_true(pg_profile_flow_switch_starts($s + 61, $s, true), 'after the window the flow always starts');
	pg_assert_true(pg_profile_flow_switch_starts($s - 60, $s, false), 'at the window\'s edge, not mailed: the flow starts');
	pg_assert_true(!pg_profile_flow_switch_starts($s + 60, $s, true), 'at the far edge, mailed: no second mail');
	pg_assert_true(!pg_profile_flow_switch_starts($s, $s, true), 'at the second, mailed by the profile');
	pg_assert_true(pg_profile_flow_switch_starts($s, $s, false), 'at the second, not mailed');
}

// The profile and the second reach the start rule; other event boxes carry
// neither.
function test_campaign_profile_switch_start_rule()
{
	$plain = ws_flow_anchor_normalize('event', array('event' => 'order.shipped'));

	pg_assert_true(!array_key_exists('profile_id', $plain) && !array_key_exists('switched_at', $plain), 'a drawn flow keeps its rule');

	$graph = array('nodes' => array(array('id' => 'start', 'kind' => 'event', 'config' => array('event' => 'order.shipped', 'page_id' => 0, 'status' => '', 'channel_id' => 0))));
	$graph = pg_profile_flow_graph_switched($graph, 7, 1234);
	$config = ws_flow_anchor_normalize('event', $graph['nodes'][0]['config']);
	$rule = ws_flow_anchor_rule('event', $config);

	pg_assert_same(7, $rule['profile_id']);
	pg_assert_same(1234, $rule['switched_at']);
	pg_assert_same(7, pg_profile_flow_graph_profile($graph));
	pg_assert_same(0, pg_profile_flow_graph_profile(array('nodes' => array(array('kind' => 'event', 'config' => $plain)))));
	pg_assert_true(!array_key_exists('profile_id', ws_flow_anchor_normalize('event', array('event' => 'order.shipped', 'profile_id' => 7))), 'a profile without its second carries nothing');
}

// A second run leaves a switched chain out, followers included.
function test_campaign_profile_switch_twice()
{
	$profiles = array(
		1 => campaign_profile_switch_test_row(1, array('enabled' => 0)),
		2 => campaign_profile_switch_test_row(2, array('action' => 'email_campaign_sent', 'action_item_id' => 1)),
	);
	$facts = array('texts' => array(1 => array('a'), 2 => array('b')), 'stats' => array(), 'owners' => array(),
		'outputs' => array('order.shipped' => array()), 'switched' => array(1 => 40),
		'limits' => array('delay_max' => 129600, 'max_nodes' => 100, 'starts_hourly' => 60, 'open_runs' => 500));
	$plan = pg_profile_flow_convert($profiles, $facts);

	pg_assert_same(array(), $plan['flows']);
	pg_assert_same(array(), $plan['left'], 'its follower is not left behind');
	pg_assert_same(array(1 => 40), $plan['done']);
	pg_assert_contains('became flow #40', implode("\n", pg_profile_flow_report_lines($plan, $profiles, array())));
}

// The flow the switch made keeps the profile: a start box pasted into
// another flow later copies profile_id, and that copy is not the profile's flow.
function test_campaign_profile_switch_first_flow_kept()
{
	$draft = function ($profile_id) {
		return json_encode(array('v' => 1, 'nodes' => array(array('id' => 'start', 'kind' => 'event', 'config' => array('event' => 'order.shipped', 'profile_id' => $profile_id, 'switched_at' => 1234)))));
	};
	$rows = array(
		array('id' => 55, 'draft' => $draft(1)),
		array('id' => 40, 'draft' => $draft(1)),
		array('id' => 41, 'draft' => $draft(2)),
		array('id' => 42, 'draft' => json_encode(array('v' => 1, 'nodes' => array()))),
	);

	pg_assert_same(array(1 => 40, 2 => 41), pg_profile_flow_switched_rows($rows));
}

// A follower goes off once no campaign above it waits; outside a switched
// chain nothing is touched.
function test_campaign_profile_switch_followers_done()
{
	$profiles = array(
		1 => array('action' => 'order_shipped', 'action_item_id' => 0, 'enabled' => 0),
		2 => array('action' => 'email_campaign_sent', 'action_item_id' => 1, 'enabled' => 1),
		3 => array('action' => 'email_campaign_sent', 'action_item_id' => 2, 'enabled' => 1),
		4 => array('action' => 'order_shipped', 'action_item_id' => 0, 'enabled' => 1),
		5 => array('action' => 'email_campaign_sent', 'action_item_id' => 4, 'enabled' => 1),
		6 => array('action' => 'email_campaign_sent', 'action_item_id' => 7, 'enabled' => 1),
		7 => array('action' => 'email_campaign_sent', 'action_item_id' => 6, 'enabled' => 1),
	);

	pg_assert_same(array(2, 3), pg_profile_flow_followers_done($profiles, array(1), array()), 'nothing waits: both off');
	pg_assert_same(array(), pg_profile_flow_followers_done($profiles, array(1), array(1 => 2)), 'the head\'s campaigns still feed 2, and through it 3');
	pg_assert_same(array(2), pg_profile_flow_followers_done($profiles, array(1), array(2 => 1)), 'campaigns of 2 still feed 3; 2 has nothing above it left');
	pg_assert_same(array(), pg_profile_flow_followers_done($profiles, array(), array()), 'no chain switched');
}

// An earlier beta's file opens with an exit, holds the state as JSON, and anything else is
// no state.
function test_campaign_profile_switch_file_text()
{
	$due = pg_profile_flow_switch_due(42, 1000);
	$text = pg_profile_flow_switch_guard() . json_encode($due);

	pg_assert_same(0, strpos($text, '<?php exit; ?>'));
	pg_assert_same($due, pg_profile_flow_switch_parse($text));
	pg_assert_same(null, pg_profile_flow_switch_parse(json_encode($due)), 'without the guard');
	pg_assert_same(null, pg_profile_flow_switch_parse(pg_profile_flow_switch_guard() . '{"status":"lost"}'), 'an unknown status');
	pg_assert_same(42, $due['ceiling']);
	pg_assert_same('due', $due['status']);
}

// A profile made after the update stays a profile, and keeps its chain.
function test_campaign_profile_switch_ceiling()
{
	$profiles = array(
		1 => campaign_profile_switch_test_row(1),
		2 => campaign_profile_switch_test_row(2, array('action' => 'email_campaign_sent', 'action_item_id' => 1)),
		3 => campaign_profile_switch_test_row(3, array('name' => 'Older')),
	);
	$facts = array('texts' => array(1 => array('a'), 2 => array('b'), 3 => array('c')), 'stats' => array(),
		'owners' => array(1 => array('id' => 1, 'name' => 'admin', 'changed' => false, 'reason' => ''), 3 => array('id' => 1, 'name' => 'admin', 'changed' => false, 'reason' => '')),
		'outputs' => array('order.shipped' => array()), 'ceiling' => 1,
		'limits' => array('delay_max' => 129600, 'max_nodes' => 100, 'starts_hourly' => 60, 'open_runs' => 500));
	$plan = pg_profile_flow_convert($profiles, $facts);

	pg_assert_same(array(), $plan['flows'], 'the chain holds a newer profile, and 3 is newer itself');
	pg_assert_contains('made after the update', pg_profile_flow_reason_text($plan['left'][2]));
	pg_assert_contains('Profile 2', pg_profile_flow_reason_text($plan['left'][1]), 'its head stays with it');
	pg_assert_contains('made after the update', pg_profile_flow_reason_text($plan['left'][3]));
}

// A chain whose flow could not be published is left with the reason.
function test_campaign_profile_switch_final()
{
	$plan = array('flows' => array(1 => array('members' => array(1, 2)), 5 => array('members' => array(5))), 'left' => array(), 'done' => array(7 => 70));
	$final = pg_profile_flow_switch_final($plan, array(1 => 'No owner.'), array(1 => array('name' => 'Shipped')));

	pg_assert_same(array(5), array_keys($final['flows']));
	pg_assert_same('No owner.', $final['left'][1]);
	pg_assert_contains('Shipped', pg_profile_flow_reason_text($final['left'][2]));
	pg_assert_same(array(7 => 70), $final['done']);
}

// The screen's notice: under way, then the report with the flows linked.
function test_campaign_profile_switch_notice()
{
	pg_assert_same('', pg_profile_flow_switch_notice(null, ''));

	// A reader of every profile who may open the flow made.
	$every = array('profiles' => null, 'flows' => array(70));

	$due = pg_profile_flow_switch_due(9, 1000);
	pg_assert_contains('Profiles are being turned into flows', pg_profile_flow_switch_notice($due, '', array(), false, $every));

	$done = array('status' => 'done', 'done_at' => 2000, 'switched' => array(1 => 70), 'failed' => array(), 'report' => array(
		'plan' => array('flows' => array(), 'left' => array(4 => 'No start box covers its action yet.'), 'orphans' => array(), 'done' => array(1 => 70)),
		'profiles' => array(1 => array('name' => 'Shipped <b>', 'action' => 'order_shipped', 'enabled' => 0, 'purpose' => 'transactional'),
			4 => array('name' => 'Left cart', 'action' => 'order_abandoned', 'enabled' => 1, 'purpose' => 'commercial')),
		'stats' => array()));
	$html = pg_profile_flow_switch_notice($done, '14.11.2026', array('order_abandoned' => 'Order Abandoned'), false, $every);

	pg_assert_contains('Profiles turned into flows on 14.11.2026', $html);
	pg_assert_contains('id="profile-flows" class="alert theme-success', $html, 'the panel\'s notice');
	pg_assert_contains('<a href="workspace_flows.php?flow=70">Shipped &lt;b&gt;</a>', $html, 'linked and escaped');
	pg_assert_contains('No start box covers its action yet.', $html);
	pg_assert_contains('Flows made: 1; profiles left: 1', $html);
	pg_assert_contains('<a href="edit_email_campaign_profile.php?id=4">“Left cart”</a> (Order Abandoned, on)', $html, 'a profile left leads to the profile, its action by the screen\'s name');
	pg_assert_true(strpos($html, 'Last 30 days') === false, 'no line of zeros');
}

// A user-role reader (role 3) reads only the profiles they made, as My
// Campaign Profiles lists them; a flow made is linked only when the Flows
// screen opens it to the reader.
function test_campaign_profile_switch_notice_reader()
{
	$done = array('status' => 'done', 'done_at' => 2000, 'switched' => array(1 => 70, 2 => 71), 'failed' => array(), 'report' => array(
		'plan' => array('flows' => array(), 'left' => array(4 => 'No start box covers its action yet.', 5 => 'No start box covers its action yet.'), 'orphans' => array(), 'done' => array(1 => 70, 2 => 71)),
		'profiles' => array(1 => array('name' => 'Shipped', 'action' => 'order_shipped', 'enabled' => 0, 'purpose' => 'transactional'),
			2 => array('name' => 'Delivered', 'action' => 'order_delivered', 'enabled' => 0, 'purpose' => 'transactional'),
			4 => array('name' => 'Left cart', 'action' => 'order_abandoned', 'enabled' => 1, 'purpose' => 'commercial'),
			5 => array('name' => 'Someone else', 'action' => 'order_abandoned', 'enabled' => 1, 'purpose' => 'commercial')),
		'stats' => array()));

	$html = pg_profile_flow_switch_notice($done, '14.11.2026', array(), false, array('profiles' => array(2, 4), 'flows' => array()));

	pg_assert_contains('Flows made: 1; profiles left: 1', $html, 'counted for the reader');
	pg_assert_true(strpos($html, 'Shipped') === false, 'another user\'s flow is not listed');
	pg_assert_true(strpos($html, 'Someone else') === false, 'another user\'s profile is not listed');
	pg_assert_contains('<li>Delivered</li>', $html, 'a flow the Flows screen does not open to the reader is plain text');
	pg_assert_true(strpos($html, 'workspace_flows.php') === false, 'no link to the Flows screen');
	pg_assert_contains('<a href="edit_email_campaign_profile.php?id=4">“Left cart”</a>', $html, 'their own profile left leads to it');

	$html = pg_profile_flow_switch_notice($done, '14.11.2026', array(), false, array('profiles' => null, 'flows' => array(71)));

	pg_assert_contains('Flows made: 2; profiles left: 2', $html, 'roles 0-2 read every profile');
	pg_assert_contains('<li>Shipped</li>', $html, 'a flow they may not open is plain text');
	pg_assert_contains('<a href="workspace_flows.php?flow=71">Delivered</a>', $html, 'a flow they may open is linked');

	pg_assert_same('', pg_profile_flow_switch_notice($done, '14.11.2026', array(), false, array('profiles' => array(9), 'flows' => array())), 'nothing of the report is the reader\'s');
	pg_assert_same('', pg_profile_flow_switch_notice($done, '14.11.2026', array(), true, array('profiles' => array(), 'flows' => array())), 'nor as the quiet line');

	$running = array('status' => 'running', 'switched' => array(1 => 70, 2 => 71));

	pg_assert_contains('Flows made so far: 1.', pg_profile_flow_switch_notice($running, '', array(), false, array('profiles' => array(2), 'flows' => array())), 'under way, their own counted');
	pg_assert_contains('Flows made so far: 2.', pg_profile_flow_switch_notice($running, '', array(), false, array('profiles' => null, 'flows' => array())));

	// With no profile id in the report a user-role reader needs no query,
	// and no flow is asked about.
	pg_assert_same(array('profiles' => array(), 'flows' => array()), pg_profile_flow_report_reader(array('status' => 'done', 'switched' => array(), 'report' => array()), array('id' => 5, 'role' => 3)));
	pg_assert_same(array('profiles' => null, 'flows' => array()), pg_profile_flow_report_reader(null, array('id' => 1, 'role' => 0)));
}

// The bell line is the administrators' alone.
function test_campaign_profile_switch_bell()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/notifications.php');

	$row = array('action' => 'profile_flows', 'title' => '3');

	pg_assert_true(pg_notification_visible($row, array('id' => 1, 'role' => '0')), 'an administrator');
	pg_assert_true(!pg_notification_visible($row, array('id' => 2, 'role' => 1)), 'a designer');
	// The report is on the Automatic sends tab always; the profiles screen
	// leaves once no profile is left, and the bell said the report was there.
	pg_assert_contains('messages_automatic.php#profile-flows', pg_notification_display($row)['url']);
	pg_assert_contains('Automatic sends', pg_notification_display($row)['description']);
}

// A Send an e-mail box to the record's person is checked at publish with a
// stand-in address; the address a run puts in is kept. Before, every such
// flow was refused "Write the address to send it to."
function test_campaign_profile_switch_record_person_check()
{
	pg_assert_same('person@example.com', ws_step_check_stand_in('email', array('recipient' => 'record_person', 'to' => ''))['to']);
	pg_assert_same('ayse@example.org', ws_step_check_stand_in('email', array('recipient' => 'record_person', 'to' => 'ayse@example.org'))['to'], 'the run\'s address is kept');
	pg_assert_same('', ws_step_check_stand_in('email', array('recipient' => 'typed', 'to' => ''))['to'], 'a typed box still needs its address');
	pg_assert_same(array('recipient' => 'record_person'), ws_step_check_stand_in('sms', array('recipient' => 'record_person')), 'other boxes untouched');
	pg_assert_contains('ws_step_check_stand_in($kind, $config)', pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/steps.php'), 'ws_step_check() asks it');
}

// The checked event rule the anchor keeps carries the profile and the
// second; before, ws_scheduled_rule_input() dropped them and the window
// never applied.
function test_campaign_profile_switch_checked_rule()
{
	pg_assert_same(array('profile_id' => 7, 'switched_at' => 1234), ws_scheduled_event_switch(array('type' => 'event', 'event' => 'order.shipped', 'profile_id' => 7, 'switched_at' => 1234)));
	pg_assert_same(array(), ws_scheduled_event_switch(array('type' => 'event', 'event' => 'order.shipped')), 'a drawn flow');
	pg_assert_same(array(), ws_scheduled_event_switch(array('profile_id' => 7)), 'without its second');
	pg_assert_contains("'rule' => \$out + ws_scheduled_event_switch(\$rule)", pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/scheduled.php'), 'the event branch of ws_scheduled_rule_input() keeps them');
}

// A reason is kept as the lang() spec it is drawn from, so a report the job
// stored is read in the reader's language; a plain sentence is shown as is.
function test_campaign_profile_switch_reason_codes()
{
	$profiles = array(1 => campaign_profile_switch_test_row(1, array('action' => 'booking_reminder')));
	$facts = array('texts' => array(1 => array('a')), 'stats' => array(), 'owners' => array(), 'outputs' => array(),
		'limits' => array('delay_max' => 129600, 'max_nodes' => 100, 'starts_hourly' => 60, 'open_runs' => 500));
	$plan = pg_profile_flow_convert($profiles, $facts);

	pg_assert_same(array('string' => 'No start box covers its action yet.'), $plan['left'][1], 'stored untranslated');
	pg_assert_same('No start box covers its action yet.', pg_profile_flow_reason_text($plan['left'][1]));
	pg_assert_same('Its page is gone.', pg_profile_flow_reason_text(array('string' => 'Its page is gone.')));
	pg_assert_same('A refusal.', pg_profile_flow_reason_text('A refusal.'), 'a sentence stored as it was');
	pg_assert_same(array('string' => 'It waits longer than a flow\'s Wait box may.'), pg_profile_flow_wait(array('schedule_length' => 400, 'schedule_unit' => 'days'), 129600)['reason']);

	$json = json_decode(json_encode($plan), true);
	pg_assert_contains('No start box covers its action yet.', implode("\n", pg_profile_flow_report_lines($json, $profiles, array())), 'drawn from the stored plan');
}

// Every profile of a chain a flow was made of belongs to that flow.
function test_campaign_profile_switch_members()
{
	$profiles = array(
		1 => array('action' => 'order_shipped', 'action_item_id' => 0),
		2 => array('action' => 'email_campaign_sent', 'action_item_id' => 1),
		3 => array('action' => 'email_campaign_sent', 'action_item_id' => 2),
		4 => array('action' => 'order_abandoned', 'action_item_id' => 0),
	);

	pg_assert_same(array(1 => 70, 2 => 70, 3 => 70), pg_profile_flow_members($profiles, array(1 => 70)));
	pg_assert_same(array(), pg_profile_flow_members($profiles, array()));
}

// Where a profile screen sends its visitor: a converted profile to its flow,
// any screen on a site with none left to the Automatic sends tab.
function test_campaign_profile_switch_screen_door()
{
	$converted = array(1 => 70, 2 => 70);

	pg_assert_same('workspace_flows.php?flow=70', pg_profile_flow_screen_door(2, $converted, 3));
	pg_assert_same('', pg_profile_flow_screen_door(4, $converted, 3), 'a profile left draws');
	pg_assert_same('', pg_profile_flow_screen_door(0, $converted, 1), 'the list with one left draws');
	pg_assert_same('messages_automatic.php', pg_profile_flow_screen_door(0, $converted, 0), 'none left');
	pg_assert_same('messages_automatic.php', pg_profile_flow_screen_door(0, array(), 0), 'a site with no profile at all');
	pg_assert_same(" AND email_campaign_profiles.id NOT IN ('1', '2')", pg_profile_flow_left_sql($converted));
	pg_assert_same('', pg_profile_flow_left_sql(array()));
	pg_assert_same('Order Abandoned', pg_profile_flow_action_names()['order_abandoned']);

	foreach (array('view_email_campaign_profiles.php' => 'pg_profile_flow_screen_go();', 'add_email_campaign_profile.php' => 'pg_profile_flow_screen_go();',
		'import_email_campaign_profiles.php' => 'pg_profile_flow_screen_go();', 'edit_email_campaign_profile.php' => 'pg_profile_flow_screen_go($id);',
		'duplicate_email_campaign_profile.php' => 'pg_profile_flow_screen_go($id);') as $file => $call) {
		pg_assert_contains($call, pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file), $file . ' sends its visitor on');
	}

	pg_assert_contains('pg_profile_flow_switch_notice(', pg_test_read_source(PG_FUNCTIONS_DIR . '/messages_automatic.php'), 'the report on the flows side');
}

// On Automatic sends the done report is a notice for 30 days, then a quiet
// line under the list opening to the same details.
function test_campaign_profile_switch_quiet_after_thirty_days()
{
	$done = array('status' => 'done', 'done_at' => 1000000, 'switched' => array(1 => 70), 'failed' => array(), 'report' => array(
		'plan' => array('flows' => array(), 'left' => array(4 => array('string' => 'No start box covers its action yet.')), 'orphans' => array(), 'done' => array(1 => 70)),
		'profiles' => array(1 => array('name' => 'Shipped', 'action' => 'order_shipped', 'enabled' => 0, 'purpose' => 'transactional'),
			4 => array('name' => 'Left cart', 'action' => 'order_abandoned', 'enabled' => 1, 'purpose' => 'commercial')),
		'stats' => array()));
	$day = 86400;

	pg_assert_true(!pg_profile_flow_switch_quiet($done, 1000000 + 30 * $day), 'a notice through its 30th day');
	pg_assert_true(pg_profile_flow_switch_quiet($done, 1000000 + 30 * $day + 1), 'quiet after it');
	pg_assert_true(!pg_profile_flow_switch_quiet(array('status' => 'running', 'done_at' => 0) + $done, 1000000 + 90 * $day), 'a conversion under way is never quiet');
	pg_assert_true(!pg_profile_flow_switch_quiet(null, 1000000), 'no conversion');

	$quiet = pg_profile_flow_switch_notice($done, '14.11.2026', array(), true, array('profiles' => null, 'flows' => array(70)));

	pg_assert_true(strpos($quiet, 'alert') === false, 'no alert');
	pg_assert_contains('<details id="profile-flows" class="mt-3 small fg-secondary"><summary>Profiles turned into flows on 14.11.2026 · Flows made: 1; profiles left: 1</summary>', $quiet);
	pg_assert_contains('<a href="workspace_flows.php?flow=70">Shipped</a>', $quiet, 'the flows made, linked');
	pg_assert_contains('<a href="edit_email_campaign_profile.php?id=4">“Left cart”</a>', $quiet, 'the profiles left, linked');
	pg_assert_contains('!empty($profile_flows_quiet) ? $profile_flows_html', pg_test_read_source(PG_FUNCTIONS_DIR . '/messages_automatic.php'), 'drawn under the list');
}

// Two general-job ticks side by side (the job is not locked against itself)
// both read no flow for a chain and both switched it: a second flow, live
// until its head update found the head off, and a second bell line. A tick
// switches only while it holds the conversion's lock, and reads the state
// again once it holds it.
function test_campaign_profile_switch_tick_locked()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/campaign_profile_switch.php');
	$tick = substr($source, strpos($source, 'function pg_profile_flow_switch_tick('));
	$tick = substr($tick, 0, strpos($tick, "\n}\n"));
	$claim = strpos($tick, 'pg_cron_claim(PG_PROFILE_FLOW_SWITCH_LOCK');

	pg_assert_true($claim !== false, 'the tick claims the lock');
	pg_assert_true($claim < strpos($tick, 'pg_profile_flow_dry_run('), 'before it plans a chain');
	pg_assert_true(strpos($tick, 'pg_profile_flow_switch_state()', $claim) !== false, 'the state read again under the lock');
	pg_assert_true(substr_count($tick, 'pg_cron_release(PG_PROFILE_FLOW_SWITCH_LOCK)') >= 2, 'given back on both ways out');
}

// Inside the window the profile's campaign is found by the address or by the
// contact: a profile writes to the order's contact's address, which may not
// be the billing address the event's person reads; before, such an order
// caught at the switch was mailed by the profile and by the flow.
function test_campaign_profile_switch_mailed_person_sql()
{
	pg_assert_same("(r.email_address = 'ayse@example.org' OR r.contact_id = '12')", pg_test_email_sql_plain(pg_profile_flow_event_person_sql('ayse@example.org', 12)));
	pg_assert_same("(r.email_address = 'ayse@example.org')", pg_test_email_sql_plain(pg_profile_flow_event_person_sql('ayse@example.org', 0)), 'no contact');
	pg_assert_same("(r.contact_id = '12')", pg_profile_flow_event_person_sql('', 12), 'no address');
	pg_assert_same('', pg_profile_flow_event_person_sql('', 0), 'nobody: nothing to find');
	pg_assert_same("(r.email_address = 'o\\'neil@example.org')", pg_test_email_sql_plain(pg_profile_flow_event_person_sql("o'neil@example.org", 0)), 'escaped');
}

// A tick switches at least one chain whatever its plan cost: the budget is
// counted from before the dry run, and on a site whose plan took the whole
// second the job gave it, every tick stopped before its first chain and the
// conversion never went on.
function test_campaign_profile_switch_tick_moves_on()
{
	pg_assert_true(pg_profile_flow_switch_goes_on(100.0, 105.0, 1, 0), 'the first chain even past the budget');
	pg_assert_true(!pg_profile_flow_switch_goes_on(100.0, 105.0, 1, 1), 'no second one past it');
	pg_assert_true(pg_profile_flow_switch_goes_on(100.0, 100.5, 1, 3), 'within it');

	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/campaign_profile_switch.php');
	$tick = substr($source, strpos($source, 'function pg_profile_flow_switch_tick('));
	$tick = substr($tick, 0, strpos($tick, "\n}\n"));

	pg_assert_contains('pg_profile_flow_switch_goes_on(', $tick, 'the tick asks it');
}

// A tick cut between the flow's publish and the head's turning off left
// the head on; the next tick found the chain switched (its flow carries the
// profile) and never turned it off, so the profile and the flow both mailed
// every event from then on. A head of a switched chain still on is turned
// off by the next tick.
function test_campaign_profile_switch_head_left_on()
{
	$profiles = array(
		1 => campaign_profile_switch_test_row(1),
		2 => campaign_profile_switch_test_row(2, array('enabled' => 0)),
		3 => campaign_profile_switch_test_row(3),
	);

	pg_assert_same(array(1), pg_profile_flow_heads_left_on(array(1 => 40, 2 => 41), $profiles), 'the switched head still on');
	pg_assert_same(array(), pg_profile_flow_heads_left_on(array(), $profiles), 'nothing switched');
	pg_assert_same(array(), pg_profile_flow_heads_left_on(array(9 => 42), $profiles), 'a head gone');

	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/campaign_profile_switch.php');
	$tick = substr($source, strpos($source, 'function pg_profile_flow_switch_tick('));
	$tick = substr($tick, 0, strpos($tick, "\n}\n"));

	pg_assert_contains('pg_profile_flow_heads_left_on(', $tick, 'the tick turns them off');
}

// The switch is a conversion, not a person's move: its flow's made,
// published and paused went out as workspace.flow.changed with the owner as
// by, and a refused publish deleted the draft with no deleted after made, so
// a receiver kept a flow that never existed. The whole switch runs under
// ws_events_hush(), released afterwards whatever happened.
function test_campaign_profile_switch_announces_nothing()
{
	$chain = (new ReflectionFunction('pg_profile_flow_switch_chain'));
	$lines = pg_test_read_source_lines($chain->getFileName());
	$chain = implode('', array_slice($lines, $chain->getStartLine() - 1, $chain->getEndLine() - $chain->getStartLine() + 1));
	$write = (new ReflectionFunction('pg_profile_flow_switch_chain_write'));
	$write = implode('', array_slice($lines, $write->getStartLine() - 1, $write->getEndLine() - $write->getStartLine() + 1));

	$hush = strpos($chain, 'ws_events_hush(true);');
	$call = strpos($chain, 'pg_profile_flow_switch_chain_write(');
	pg_assert_true(($hush !== false) && ($call > $hush), 'the switch writes under the hush');
	pg_assert_true(strpos($chain, 'finally') > $call, 'the hush is released afterwards');
	pg_assert_contains('ws_events_hush($held);', $chain, 'as it was before');

	foreach (array('ws_flow_save(', 'ws_flow_publish(', 'ws_flow_pause(', 'DELETE FROM ws_flows') as $move) {
		pg_assert_contains($move, $write, $move . ' inside the hushed write');
		pg_assert_same(false, strpos($chain, $move), $move . ' not outside it');
	}

	// Under the hush nothing is recorded or queued.
	pg_assert_false(ws_events_hush(), 'not held before');
	ws_events_hush(true);
	pg_assert_same(0, pg_announce('workspace.flow.changed', array('id' => 1, 'change' => 'made')), 'made is not queued');
	pg_assert_same(0, pg_announce('workspace.flow.changed', array('id' => 1, 'change' => 'published')), 'published is not queued');
	ws_events_hush(false);
}

// A tick cut between a flow's save and its publish left a draft carrying the
// profile; it counted as switched, so the next tick turned the head off with
// no live flow behind it and neither the profile nor a flow mailed again.
// A never-published draft is no switch, and the tick deletes it.
function test_campaign_profile_switch_unpublished_draft()
{
	$draft = function ($profile_id) {
		return json_encode(array('v' => 1, 'nodes' => array(array('id' => 'start', 'kind' => 'event', 'config' => array('event' => 'order.shipped', 'profile_id' => $profile_id, 'switched_at' => 1234)))));
	};
	$rows = array(
		array('id' => 40, 'draft' => $draft(1), 'version_id' => 0),
		array('id' => 41, 'draft' => $draft(2), 'version_id' => 7),
		array('id' => 42, 'draft' => $draft(2), 'version_id' => 0),
		array('id' => 43, 'draft' => $draft(1), 'version_id' => 9),
	);

	pg_assert_same(array(2 => 41, 1 => 43), pg_profile_flow_switched_rows($rows), 'the cut draft 40 is no switch');
	pg_assert_same(array(40), pg_profile_flow_switch_orphans($rows), 'only the draft before its profile\'s first live flow; 42 is a pasted copy');
	pg_assert_same(array(), pg_profile_flow_switch_orphans(array_slice($rows, 1, 2)));

	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/campaign_profile_switch.php');
	$tick = substr($source, strpos($source, 'function pg_profile_flow_switch_tick('));
	$tick = substr($tick, 0, strpos($tick, "\n}\n"));

	pg_assert_contains('pg_profile_flow_switch_orphans(', $tick, 'the tick deletes them');
	pg_assert_true(strpos($tick, 'pg_profile_flow_switch_orphans(') < strpos($tick, 'pg_profile_flow_dry_run('), 'before it plans');
}

// The drain turned a follower off while its head was still on (a switch under
// way, or a head a cut tick left on): the head's campaigns made after that
// got no follow-up. A follower waits for its head to be off.
function test_campaign_profile_switch_followers_wait_for_head()
{
	$profiles = array(
		1 => array('action' => 'order_shipped', 'action_item_id' => 0, 'enabled' => 1),
		2 => array('action' => 'email_campaign_sent', 'action_item_id' => 1, 'enabled' => 1),
		3 => array('action' => 'email_campaign_sent', 'action_item_id' => 2, 'enabled' => 1),
	);

	pg_assert_same(array(), pg_profile_flow_followers_done($profiles, array(1), array()), 'the head still on');

	$profiles[1]['enabled'] = 0;

	pg_assert_same(array(2, 3), pg_profile_flow_followers_done($profiles, array(1), array()), 'the head off');
}

// A tick cut after a chain was switched whole but before the file was written
// left it out of the file: "Flows made so far" and the bell counted fewer
// flows than the report listed.
function test_campaign_profile_switch_recorded()
{
	$profiles = array(
		1 => campaign_profile_switch_test_row(1, array('enabled' => 0)),
		2 => campaign_profile_switch_test_row(2, array('enabled' => 0)),
		3 => campaign_profile_switch_test_row(3),
	);

	pg_assert_same(array(1 => 40, 2 => 41), pg_profile_flow_switch_recorded(array(1 => 40), array(1 => 40, 2 => 41, 3 => 42), $profiles), 'head 3 is still on');
	pg_assert_same(array(5 => 9), pg_profile_flow_switch_recorded(array(5 => 9), array(), $profiles));

	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/campaign_profile_switch.php');
	$tick = substr($source, strpos($source, 'function pg_profile_flow_switch_tick('));
	$tick = substr($tick, 0, strpos($tick, "\n}\n"));

	pg_assert_contains('pg_profile_flow_switch_recorded(', $tick, 'the tick records them');
}

// The installer writes its shipping e-mail after the update steps marked the
// starter's rows: its own mark covers every profile there is, keeps the
// chains already switched and starts nothing over.
function test_campaign_profile_switch_new_site_state()
{
	$state = pg_profile_flow_switch_new_site(9, 2000, array(8 => 41));

	pg_assert_same('due', $state['status']);
	pg_assert_same(9, $state['ceiling']);
	pg_assert_same(array(8 => 41), $state['switched']);
	pg_assert_same(array(), $state['failed'], 'an earlier installation\'s refusal of the same id says nothing here');
	pg_assert_same(true, $state['new_site']);
	pg_assert_same($state, pg_profile_flow_switch_parse(pg_profile_flow_switch_guard() . json_encode($state)));
}

// A tick under way while the installer marks again keeps the newer mark, and
// what the tick itself switched; its "done" waits for the next tick.
function test_campaign_profile_switch_marked_again()
{
	$mine = array('status' => 'done', 'switched' => array(8 => 41), 'done_at' => 1500, 'report' => array('plan' => array())) + pg_profile_flow_switch_due(8, 1000);
	$file = pg_profile_flow_switch_new_site(9, 1400, array());

	$kept = pg_profile_flow_switch_marked_again($mine, $file);
	pg_assert_same('due', $kept['status']);
	pg_assert_same(9, $kept['ceiling']);
	pg_assert_same(0, $kept['done_at']);
	pg_assert_same(null, $kept['report']);
	pg_assert_same(true, $kept['new_site']);
	pg_assert_same(array(8 => 41), $kept['switched']);

	$own = array('status' => 'running') + pg_profile_flow_switch_due(8, 1000);
	pg_assert_same($mine, pg_profile_flow_switch_marked_again($mine, $own), 'the mark it began from');
	pg_assert_same($mine, pg_profile_flow_switch_marked_again($mine, null), 'none kept');

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/campaign_profile_switch.php');
	$tick = substr($source, strpos($source, 'function pg_profile_flow_switch_tick('));
	$tick = substr($tick, 0, strpos($tick, "\n}\n"));
	pg_assert_false(strpos($tick, 'pg_profile_flow_switch_write(') !== false, 'every write of the tick looks at the kept state first');
	pg_assert_contains('pg_profile_flow_switch_bell($state)', $tick);
}

// How many flows the bell tells of, and when it is silent.
function test_campaign_profile_switch_bell_count()
{
	$three = array(1 => 11, 2 => 12, 3 => 13);

	pg_assert_same(3, pg_profile_flow_switch_bell(array('switched' => $three)));
	pg_assert_same(0, pg_profile_flow_switch_bell(array('switched' => array())), 'a first conversion that made none says so');
	pg_assert_same(null, pg_profile_flow_switch_bell(array('switched' => $three, 'new_site' => true)), 'no bell line on a new site');
	pg_assert_same(1, pg_profile_flow_switch_bell(array('switched' => $three, 'before' => 2)), 'the new ones alone after an earlier conversion');
	pg_assert_same(null, pg_profile_flow_switch_bell(array('switched' => $three, 'before' => 3)), 'none more is no news');
}

// The profiles the converter learned to turn, and no other, ask for another
// conversion.
function test_campaign_profile_switch_learned()
{
	pg_assert_true(pg_profile_flow_switch_learned(array(4 => array('action' => 'order_abandoned')), array()));
	pg_assert_true(pg_profile_flow_switch_learned(array(4 => array('action' => 'credit_issued')), array()), 'its text may hold a field only the box builds');
	pg_assert_false(pg_profile_flow_switch_learned(array(4 => array('action' => 'order_abandoned')), array(4 => 9)), 'a flow already');
	pg_assert_false(pg_profile_flow_switch_learned(array(4 => array('action' => 'booking_reminder'), 5 => array('action' => 'email_campaign_sent'), 6 => array('action' => 'subscription_failed')), array()));

	foreach (pg_event_mail_starts() as $event) {
		$action = array_search($event, array_combine(array_keys(pg_profile_flow_action_names()), array_map('pg_profile_flow_event', array_keys(pg_profile_flow_action_names()))), true);
		pg_assert_true(pg_profile_flow_switch_learned(array(4 => array('action' => $action)), array()), $event);
	}
}

// A new site has no history of profiles to read about.
function test_campaign_profile_switch_new_site_notice()
{
	$every = array('profiles' => null, 'flows' => array());
	$new = pg_profile_flow_switch_new_site(9, 1000, array());

	pg_assert_same('', pg_profile_flow_switch_notice($new, '', array(), false, $every));

	$done = array('status' => 'done', 'done_at' => 1100, 'switched' => array(9 => 41),
		'report' => array('plan' => array('done' => array(9 => 41), 'left' => array()), 'profiles' => array(9 => array('name' => 'Order Shipped', 'action' => 'order_shipped')), 'stats' => array())) + $new;

	pg_assert_same('', pg_profile_flow_switch_notice($done, '25.12.2026', array(), false, $every));
	pg_assert_same('', pg_profile_flow_switch_notice($done, '25.12.2026', array(), true, $every));
	pg_assert_contains('Order Shipped', pg_profile_flow_switch_notice(array('new_site' => false) + $done, '25.12.2026', array(), false, $every), 'an upgraded site reads it');
}

// An installation in one request leaves its mark under the database's name
// alone; the site reads it unless its own file is newer.
function test_campaign_profile_switch_installed_file()
{
	$folder = sys_get_temp_dir() . '/pg_switch_' . getmypid() . '_';
	$own = $folder . 'own.php';
	$installed = $folder . 'installed.php';

	pg_assert_same($own, pg_profile_flow_switch_newer($own, $installed), 'neither is there');
	touch($installed, 2000);
	pg_assert_same($installed, pg_profile_flow_switch_newer($own, $installed), 'the installation\'s alone');
	touch($own, 1000);
	pg_assert_same($installed, pg_profile_flow_switch_newer($own, $installed), 'a reinstallation over an older site');
	touch($own, 3000);
	pg_assert_same($own, pg_profile_flow_switch_newer($own, $installed), 'the site\'s own is newer');
	unlink($installed);
	pg_assert_same($own, pg_profile_flow_switch_newer($own, $installed));
	unlink($own);
}

// A profile as the installer of a beta wrote it, at $at.
function campaign_profile_switch_test_installer_row($id, $at, $language = 'en', $values = array())
{
	return $values + array('id' => (string) $id, 'created_timestamp' => (string) $at, 'last_modified_timestamp' => (string) $at)
		+ array('body' => 'Hello, an older wording') + pg_install_order_shipped_profile($language, 'Shop', 'shop@example.test');
}

// Which profile is the installer's: its name, subject and settings in an
// offered language, whatever the body says.
function test_campaign_profile_switch_installer_made()
{
	pg_assert_true(pg_profile_flow_installer_made(campaign_profile_switch_test_installer_row(9, 1000)));
	pg_assert_true(pg_profile_flow_installer_made(campaign_profile_switch_test_installer_row(9, 1000, 'tr')), 'in Turkish');
	pg_assert_true(pg_profile_flow_installer_made(campaign_profile_switch_test_installer_row(9, 1000, 'de')), 'in German');

	foreach (array('subject' => 'On its way', 'name' => 'Shipping', 'enabled' => '0', 'action_item_id' => '4', 'format' => 'html', 'schedule_length' => '2', 'action' => 'order_delivered') as $column => $value) {
		pg_assert_false(pg_profile_flow_installer_made(campaign_profile_switch_test_installer_row(9, 1000, 'en', array($column => $value))), $column);
	}

	pg_assert_false(pg_profile_flow_installer_made(array()));
}

// A site installed from a beta: its profiles are as the installation left
// them and the last one, the installer's, stands above the old mark.
function test_campaign_profile_switch_beta_site()
{
	$t = 1798158994;
	$starter = array('id' => 8, 'action' => 'order_abandoned', 'created_timestamp' => $t - 8, 'last_modified_timestamp' => $t - 7);
	$rows = array($starter, campaign_profile_switch_test_installer_row(9, $t + 120));

	pg_assert_true(pg_profile_flow_switch_beta_site($t, $rows, 8, array()));
	pg_assert_true(pg_profile_flow_switch_beta_site($t, array_reverse($rows), 8, array()), 'whatever the order of the rows');
	pg_assert_true(pg_profile_flow_switch_beta_site($t, $rows, 0, array()), 'no mark was ever written');
	pg_assert_true(pg_profile_flow_switch_beta_site($t, array(array('id' => 9, 'action' => 'booking_confirmed') + $starter, campaign_profile_switch_test_installer_row(10, $t + 120)), 8, array()), 'a design template made its booking e-mail first');
	pg_assert_false(pg_profile_flow_switch_beta_site(0, $rows, 8, array()), 'not a new installation');
	pg_assert_false(pg_profile_flow_switch_beta_site($t, $rows, 9, array()), 'marked already');
	pg_assert_false(pg_profile_flow_switch_beta_site($t, $rows, 8, array(9 => 41)), 'turned already');
	pg_assert_false(pg_profile_flow_switch_beta_site($t, array(), 0, array()));
	pg_assert_false(pg_profile_flow_switch_beta_site($t, array($starter), 0, array()), 'the installer\'s was deleted');
}

// One profile a person made or changed since leaves the site as it is.
function test_campaign_profile_switch_beta_site_touched()
{
	$t = 1798158994;
	$starter = array('id' => 8, 'action' => 'order_abandoned', 'created_timestamp' => $t - 8, 'last_modified_timestamp' => $t - 8);
	$rows = array($starter, campaign_profile_switch_test_installer_row(9, $t + 120));

	pg_assert_false(pg_profile_flow_switch_beta_site($t, array_merge($rows, array(array('id' => 10, 'action' => 'order_completed', 'created_timestamp' => $t + 86400, 'last_modified_timestamp' => $t + 86400))), 8, array()), 'one made later');
	pg_assert_false(pg_profile_flow_switch_beta_site($t, array_merge($rows, array(array('id' => 10, 'action' => 'order_completed', 'created_timestamp' => $t + 600, 'last_modified_timestamp' => $t + 600))), 8, array()), 'one made within the first hour');
	pg_assert_false(pg_profile_flow_switch_beta_site($t, array($starter, array('last_modified_timestamp' => $t + 86400) + $rows[1]), 8, array()), 'the installer\'s changed later');
	pg_assert_false(pg_profile_flow_switch_beta_site($t, array($starter, array('last_modified_timestamp' => $t + 300) + $rows[1]), 8, array()), 'the installer\'s changed within the first hour');
	pg_assert_false(pg_profile_flow_switch_beta_site($t, array(array('last_modified_timestamp' => $t + 86400) + $starter, $rows[1]), 8, array()), 'the starter\'s own changed');
}

// The step calls the shared mark behind its table checks and is in the
// open version's call list after the step for upgraded sites.
function test_campaign_profile_switch_beta_step_wired()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/migrations/2026.11.0.php');

	pg_assert_same(1, substr_count($source, 'pg_profile_flow_switch_mark_beta_site(time())'));
	pg_assert_same(1, substr_count($source, "\tupgrade_2026_11_0_beta_shipping_mail_flow();"));
	pg_assert_true(strpos($source, "\tupgrade_2026_11_0_beta_shipping_mail_flow();") > strpos($source, "\tupgrade_2026_11_0_campaign_profile_flows();"));
}
