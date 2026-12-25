<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what a new campaign profile starts with by its action
 * (includes/fn/campaign_profile_start.php): every action of the form named a
 * notice or a follow-up, the start of each, the same through the Create form
 * (its script run in Node), the API and the import, how a stored profile's
 * timing is said, and the Site health hint of late notices.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/forms/email_campaign_profile_form.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/campaign_profiles.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/campaign_profile_start.php');

function campaign_profile_start_test_row($values = array())
{
	return $values + array('id' => '4', 'name' => 'Booked', 'action' => 'booking_confirmed', 'schedule_length' => '1', 'schedule_unit' => 'days',
		'schedule_time' => '00:00:00', 'schedule_period' => 'after', 'schedule_base' => 'action', 'purpose' => 'commercial');
}

// A new action is red here until it has its line in pg_campaign_profile_kinds().
function test_campaign_profile_start_names_every_action()
{
	$actions = pg_email_campaign_profile_actions();
	$named = array_keys(pg_campaign_profile_kinds());
	sort($actions);
	sort($named);

	pg_assert_same($actions, $named, 'every action of the form is a notice or a follow-up, and no other');
	pg_assert_same(array(), array_values(array_diff(pg_campaign_profile_kinds(), array('notice', 'follow_up'))), 'one of the two');
}

function test_campaign_profile_start_by_action()
{
	$at_once = array('schedule_length' => '0', 'schedule_unit' => 'days', 'purpose' => 'transactional');
	$day_later = array('schedule_length' => '1', 'schedule_unit' => 'days', 'purpose' => 'commercial');

	foreach (array('booking_confirmed', 'booking_reminder', 'booking_rescheduled', 'booking_cancelled', 'order_shipped', 'order_delivered', 'subscription_failed', 'subscription_renewed', 'credit_issued', 'calendar_event_reserved') as $action) {
		pg_assert_same($at_once, pg_campaign_profile_start($action), $action);
	}

	foreach (array('', 'order_abandoned', 'order_completed', 'order_review_request', 'product_ordered', 'custom_form_submitted', 'email_campaign_sent', 'contact_group_joined') as $action) {
		pg_assert_same($day_later, pg_campaign_profile_start($action), 'follow-up: ' . $action);
	}

	// Counted from another moment, 0 is that moment itself.
	$day_before = array('schedule_length' => '1', 'schedule_unit' => 'days', 'purpose' => 'transactional');
	pg_assert_same($day_before, pg_campaign_profile_start('access_ending'), 'a day before the last day');
	pg_assert_same($day_before, pg_campaign_profile_start('calendar_event_reserved', 'before', 'calendar_event_start_time'), 'a day before the event');
	pg_assert_same($day_before, pg_campaign_profile_start('calendar_event_reserved', 'after', 'calendar_event_end_time'), 'a day after its end');
	pg_assert_same($at_once, pg_campaign_profile_start('calendar_event_reserved', 'after', 'action'), 'the reservation itself');
	pg_assert_same($at_once, pg_campaign_profile_start('booking_confirmed', 'before', 'calendar_event_start_time'), 'another action has no such moment');
}

function test_campaign_profile_start_api_and_import()
{
	$sent = array('name' => 'Booked', 'action' => 'booking_confirmed', 'subject' => 'Booked', 'from_name' => 'Shop', 'from_email' => 'shop@example.com');

	$values = api_campaign_profile_values(null, $sent);
	pg_assert_same(array('0', 'transactional'), array($values['schedule_length'], $values['purpose']), 'a notice');
	pg_assert_same(pg_email_campaign_profile_columns(), array_keys($values), 'every column, in table order');

	$values = api_campaign_profile_values(null, array('action' => 'order_completed') + $sent);
	pg_assert_same(array('1', 'days', 'commercial'), array($values['schedule_length'], $values['schedule_unit'], $values['purpose']), 'a follow-up');

	$values = api_campaign_profile_values(null, $sent + array('schedule_length' => 3, 'schedule_unit' => 'hours', 'purpose' => 'commercial'));
	pg_assert_same(array('3', 'hours', 'commercial'), array($values['schedule_length'], $values['schedule_unit'], $values['purpose']), 'what is given is kept');

	$values = api_campaign_profile_values(null, array('action' => 'order_completed', 'schedule_length' => 0) + $sent);
	pg_assert_same('0', $values['schedule_length'], 'a given 0 is kept');

	$stored = campaign_profile_start_test_row(array('enabled' => '1', 'action_item_id' => '0', 'subject' => 'Booked', 'format' => 'plain_text', 'body' => '', 'page_id' => '0',
		'from_name' => 'Shop', 'from_email_address' => 'shop@example.com', 'reply_email_address' => '', 'bcc_email_address' => ''));
	$values = api_campaign_profile_values($stored, array('action' => 'order_shipped'));
	pg_assert_same(array('1', 'commercial'), array($values['schedule_length'], $values['purpose']), 'a stored profile keeps its own');

	$import = pg_test_read_source(PG_FUNCTIONS_DIR . '/import_email_campaign_profiles.php');
	pg_assert_contains('$starts = $existing_profile ? array() : array_diff_key(', $import, 'only a new profile, only what the file has no column for');
	pg_assert_contains('$write += $starts;', $import, 'written, not only checked');
}

function test_campaign_profile_start_create_form_only()
{
	$mark = 'data-pg-profile-starts="';
	pg_assert_contains($mark, pg_test_read_source(PG_FUNCTIONS_DIR . '/add_email_campaign_profile.php'));

	foreach (array('edit_email_campaign_profile.php', 'includes/forms/email_campaign_profile_form.php') as $file) {
		pg_assert_false(strpos(pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file), $mark) !== false, $file . ': nothing moves on Edit');
	}
}

// The Create form's script, run in Node on a form of plain objects: each step
// is a field and the value a person gives it, answered with the four fields.
function campaign_profile_start_test_script($values, $steps)
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/backend.src.js');
	pg_assert_same(1, preg_match('/^var pg_campaign_profile_starts = \{.*?^\};/ms', $source, $match), 'the script is found');

	$out = array();
	$status = 1;
	@exec('node --version 2>&1', $out, $status);
	$file = ($status === 0) ? @tempnam(sys_get_temp_dir(), 'pgps') : false;

	if ($file === false) {
		return null;
	}

	file_put_contents($file, 'var handlers = [], fields = {}, values = ' . json_encode($values) . ';
Object.keys(values).forEach(function (name) { fields[name] = { value: values[name] }; });
var form = { elements: fields, getAttribute: function () { return ' . json_encode(json_encode(pg_campaign_profile_starts())) . '; } };
function $() { return { on: function (events, selector, run) { handlers.push([events.split(" "), selector, run]); } }; }
$.each = function (map, run) { Object.keys(map).forEach(function (key) { run(key, map[key]); }); };
' . $match[0] . '
pg_campaign_profile_starts.bind(form);
console.log(JSON.stringify(' . json_encode($steps) . '.map(function (step) {
	fields[step[0]].value = step[1];
	handlers.forEach(function (handler) {
		if (handler[0].indexOf("change") !== -1 && handler[1].indexOf("\"" + step[0] + "\"") !== -1) { handler[2](); }
	});
	return [fields.schedule_length.value, fields.schedule_unit.value, fields.purpose.value].join(" ");
})));');

	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $status);
	@unlink($file);
	pg_assert_same(0, $status, 'the Node script runs: ' . implode("\n", array_slice($out, 0, 8)));

	return json_decode(implode("\n", $out), true);
}

function test_campaign_profile_start_script()
{
	$new = array('action' => '', 'schedule_length' => '1', 'schedule_unit' => 'days', 'purpose' => 'commercial', 'schedule_period' => '', 'schedule_base' => '');

	$answer = campaign_profile_start_test_script($new, array(
		array('action', 'booking_confirmed'), array('action', 'order_abandoned'), array('action', 'access_ending'),
		array('action', 'calendar_event_reserved'), array('schedule_period', 'before'), array('schedule_period', 'after'),
		array('schedule_base', 'calendar_event_start_time'), array('schedule_base', 'action'), array('schedule_base', 'calendar_event_end_time'), array('action', 'order_shipped')));

	if ($answer === null) {
		return;
	}

	pg_assert_same(array('0 days transactional', '1 days commercial', '1 days transactional', '0 days transactional', '1 days transactional', '0 days transactional', '1 days transactional', '0 days transactional', '1 days transactional', '0 days transactional'), $answer, 'untouched');

	pg_assert_same(
		array('0 days transactional', '2 days transactional', '2 days commercial', '2 days commercial', '2 days commercial'),
		campaign_profile_start_test_script($new, array(array('action', 'booking_confirmed'), array('schedule_length', '2'), array('action', 'order_abandoned'), array('purpose', 'commercial'), array('action', 'booking_cancelled'))),
		'the delay a person set stays, the purpose follows until it is set too');

	pg_assert_same(
		array('3 hours commercial'),
		campaign_profile_start_test_script(array('action' => 'booking_confirmed', 'schedule_length' => '3', 'schedule_unit' => 'hours') + $new, array(array('action', 'order_shipped'))),
		'back from a refused save: what was sent stays');
}

function test_campaign_profile_start_late_reminder()
{
	$row = campaign_profile_start_test_row(array('action' => 'booking_reminder'));

	pg_assert_same(array(24, 2), pg_campaign_profile_reminders_late($row, array(48, 24, 2)), 'a day spends 24 hours and fewer');
	pg_assert_same(array(2), pg_campaign_profile_reminders_late(array('schedule_length' => '3', 'schedule_unit' => 'hours') + $row, array(24, 2)), 'three hours');
	pg_assert_same(array(), pg_campaign_profile_reminders_late(array('schedule_length' => '0') + $row, array(24, 2)), 'at once');
}

function test_campaign_profile_start_late_notice()
{
	pg_assert_true(pg_campaign_profile_late_notice(campaign_profile_start_test_row()), 'a confirmation with the old values');
	pg_assert_true(pg_campaign_profile_late_notice(campaign_profile_start_test_row(array('action' => 'subscription_failed'))), 'a subscription notice');

	foreach (array(
		'a follow-up'                  => array('action' => 'order_completed'),
		'a day before the last day'    => array('action' => 'access_ending'),
		'a day before the event'       => array('action' => 'calendar_event_reserved', 'schedule_period' => 'before', 'schedule_base' => 'calendar_event_start_time'),
		'a length somebody chose'      => array('schedule_length' => '2'),
		'an hour'                      => array('schedule_unit' => 'hours'),
		'a purpose somebody chose'     => array('purpose' => 'transactional'),
	) as $what => $values) {
		pg_assert_false(pg_campaign_profile_late_notice(campaign_profile_start_test_row($values)), $what);
	}
}

function test_campaign_profile_start_late_rows()
{
	$names = array('booking_confirmed' => 'Booking Confirmed');
	$rows = pg_campaign_profile_late_rows(array(campaign_profile_start_test_row(), campaign_profile_start_test_row(array('id' => '5', 'name' => 'Booking Confirmed'))), $names, '/panel/');

	pg_assert_same(array('Booked (Booking Confirmed)', 'Booking Confirmed'), array($rows[0]['label'], $rows[1]['label']), 'a name that is the action is said once');
	pg_assert_same('/panel/edit_email_campaign_profile.php?id=4', $rows[0]['href']);

	$rows = pg_campaign_profile_late_rows(array_fill(0, PG_CAMPAIGN_PROFILE_LATE_NAMED + 3, campaign_profile_start_test_row()), $names, '/');
	pg_assert_same(PG_CAMPAIGN_PROFILE_LATE_NAMED + 1, count($rows), 'the rest are counted');
	pg_assert_same('3 more', $rows[PG_CAMPAIGN_PROFILE_LATE_NAMED]['label']);
}

// The hint is drawn, scored by nothing, says under its rows what they are,
// and a saved or deleted profile drops the kept answer.
function test_campaign_profile_start_site_health()
{
	$status = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/system_status.php');
	pg_assert_contains("'Late Notices'", $status);
	pg_assert_same(0, preg_match("/'Late Notices'\s*=> /", $status), 'reported, not scored');
	pg_assert_contains("'Late Notices'", pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/health_gauge.php'));
	pg_assert_same(3, substr_count(pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/email_campaign_profiles.php'), 'pg_system_status_forget();'), 'create, update, delete');
	pg_assert_contains('pg_system_status_forget();', pg_test_read_source(PG_FUNCTIONS_DIR . '/import_email_campaign_profiles.php'));
}
