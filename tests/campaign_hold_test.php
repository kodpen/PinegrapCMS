<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for scheduled messages whose time has passed
 * (includes/fn/campaign_hold.php): a bulk campaign more than 24 hours late
 * is held, one still being sent runs on, and a message set to go before an
 * event is closed once the event has begun. No database.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/campaign_hold.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/sms_campaigns.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/messages_campaigns.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');

function test_campaign_hold_after_a_day()
{
	$now = 1800000000;

	pg_assert_false(pg_campaign_too_late($now - 23 * 3600, $now), '23 hours late is sent');
	pg_assert_false(pg_campaign_too_late($now - 86400, $now), 'exactly 24 hours late is sent');
	pg_assert_true(pg_campaign_too_late($now - 25 * 3600, $now), '25 hours late is held');
	pg_assert_false(pg_campaign_too_late($now + 3600, $now), 'one still ahead is not late');
	pg_assert_false(pg_campaign_too_late(0, $now), 'as soon as possible is never late');
	pg_assert_same(0, pg_messages_campaign_start_time('1000-01-01 00:00:00'), 'the no-time marker reads as no start time');
	pg_assert_same(0, pg_messages_campaign_start_time('0000-00-00 00:00:00'), 'and so does the zero date');
}

function test_campaign_hold_half_sent()
{
	$now = 1800000000;

	pg_assert_true(pg_campaign_too_late($now - 25 * 3600, $now, 40, true), 'the rest is held after a standstill');
	pg_assert_false(pg_campaign_too_late($now - 25 * 3600, $now, 40, false), 'a long list still being sent runs on');
	pg_assert_false(pg_campaign_too_late($now - 23 * 3600, $now, 40, true), 'within the day the rest is sent');
	pg_assert_true(pg_campaign_too_late($now - 25 * 3600, $now, 0, false), 'one that has not begun is held in any case');
}

function test_campaign_hold_job_stood_still()
{
	$now = 1800000000;

	pg_assert_false(pg_campaign_job_stood_still(array('email_campaign_job' => $now - 300), $now, 21600), 'a job that ran five minutes ago');
	pg_assert_true(pg_campaign_job_stood_still(array('email_campaign_job' => $now - 21601), $now, 21600), 'a job over its allowed time');
	pg_assert_true(pg_campaign_job_stood_still(array(), $now, 21600), 'a job that never finished a run');
	pg_assert_false(pg_campaign_job_stood_still(null, $now, 21600), 'nothing known without the run table');
}

function test_campaign_event_message_before_the_event()
{
	$event = 1800000000;

	pg_assert_true(pg_campaign_event_begun($event - 86400, $event, $event, 'calendar_event_start_time'), 'set before and begun: closed');
	pg_assert_false(pg_campaign_event_begun($event - 86400, $event, $event - 1, 'calendar_event_start_time'), 'set before and not begun: sent');
	pg_assert_false(pg_campaign_event_begun($event + 3600, $event, $event + 30 * 86400, 'calendar_event_start_time'), 'set for after: sent however late');
	pg_assert_false(pg_campaign_event_begun($event - 60, $event, $event + 60, 'calendar_event_end_time'), 'counted from the end: sent however late');
	pg_assert_false(pg_campaign_event_begun($event, $event, $event + 60, 'calendar_event_start_time'), 'set for the start itself: sent');
	pg_assert_true(pg_campaign_event_begun($event - 86400, $event, $event + 60), 'without its profile the times decide');
	pg_assert_false(pg_campaign_event_begun($event - 3600, $event, $event + 60, 'action'), 'one counted from the reservation: sent');
	pg_assert_false(pg_campaign_event_begun($event - 86400, 0, $event), 'an unknown event start: sent');
	pg_assert_false(pg_campaign_event_begun($event + 6 * 86400, $event + 7 * 86400, $event + 6 * 86400 + 60, 'calendar_event_start_time'), 'the next occurrence is judged by its own start');
}

function test_campaign_hold_released_start()
{
	$now = 1800000000;
	$old = date('Y-m-d H:i:s', $now - 3 * 86400);
	$recent = date('Y-m-d H:i:s', $now - 3600);

	pg_assert_same(date('Y-m-d H:i:s', $now), pg_email_campaign_released_start($old, 'paused', 'ready', $now), 'made ready by a person: goes now');
	pg_assert_same($old, pg_email_campaign_released_start($old, 'ready', 'ready', $now), 'a save that does not change the status keeps the time');
	pg_assert_same($old, pg_email_campaign_released_start($old, 'paused', 'paused', $now), 'a save that keeps it paused keeps the time');
	pg_assert_same($recent, pg_email_campaign_released_start($recent, 'paused', 'ready', $now), 'a recent time is kept');
	pg_assert_same('', pg_email_campaign_released_start('', 'paused', 'ready', $now), 'as soon as possible is kept');
	pg_assert_false(pg_campaign_too_late($now, $now + 60), 'the released one is not held again');
}

function test_campaign_hold_bell_words()
{
	$bell = pg_campaign_held_bell_display(array('title' => 'Spring', 'order_total' => 'email:90000:40:60', 'reference_id' => '7'));

	pg_assert_contains('Spring', $bell['title'], 'the campaign is named');
	pg_assert_contains('25', $bell['description'], 'how late it is');
	pg_assert_contains('40', $bell['description'], 'how many have gone');
	pg_assert_contains('60', $bell['description'], 'how many wait');
	pg_assert_same('edit_email_campaign.php?id=7', $bell['url'], 'it opens the campaign');
}

function test_campaign_hold_asked_before_recipients_are_picked()
{
	$job = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/email_campaign_job.php');
	$held = strpos($job, 'pg_email_campaigns_hold_late(time()');
	$closed = strpos($job, 'pg_email_campaigns_close_begun(time()');

	pg_assert_true(($held !== false) && ($held > strpos($job, "pg_cron_wait_for_maintenance('email_campaign_job')")), 'after the maintenance wait');
	pg_assert_true(($held !== false) && ($closed !== false) && (max($held, $closed) < strpos($job, 'pg_email_retry_ready()')), 'before either sending flow picks recipients');
}

// A held SMS campaign: named Paused, listed with the active ones, edited like
// a scheduled one, never due.
function test_campaign_hold_sms_paused_is_known()
{
	$statuses = pg_sms_campaign_statuses();
	$listed = pg_messages_campaign_state_statuses();

	pg_assert_same(lang('Paused'), $statuses['paused'] ?? null, 'the name e-mail campaigns use');
	pg_assert_true(in_array('paused', $listed['sms']['active'], true), 'listed with the active ones');
	pg_assert_true(pg_sms_campaign_update_landed(0, 'paused'), 'the same values saved again');
	pg_assert_false(pg_sms_campaign_due(array('status' => 'paused', 'start_at' => 1), 1000), 'never queued');

	$listed_by_api = null;

	foreach (api_schema() as $endpoint) {
		if ($endpoint['id'] === 'campaigns.sms.list') {
			$listed_by_api = $endpoint['params'][0]['values'];
		}
	}

	pg_assert_same(array(), array_diff(array_keys($statuses), (array) $listed_by_api), 'the API filters by every status');
}

function test_campaign_hold_sms_asked_before_due_ones_are_read()
{
	$source = pg_test_function_source('pg_sms_campaigns_run_due');
	$held = strpos($source, 'pg_sms_campaigns_hold_late($now');

	pg_assert_true(($held !== false) && ($held < strpos($source, 'SELECT')), 'held before the due campaigns are read');
	$save = pg_test_function_source('pg_sms_campaign_save');
	pg_assert_contains("array('draft', 'ready', 'paused')", $save, 'a held one is edited');
	pg_assert_contains("implode(\"', '\", \$from)", $save, 'by an UPDATE that names the statuses');
}

// Scheduled again with its old time: the screen asks for a new one.
function test_campaign_hold_sms_rescheduled_needs_a_time()
{
	$now = 1800000000;
	$post = array('name' => 'Spring', 'body' => 'Text', 'send' => 'at', 'contact_group_3' => 'included');

	$old = pg_sms_campaign_decide($post, array(3), $now, $now - 2 * 86400);
	pg_assert_same(1, count($old['errors']), 'the old time is refused');

	$sent = pg_sms_campaign_decide(array('send' => 'now') + $post, array(3), $now, $now - 2 * 86400);
	pg_assert_false(pg_campaign_too_late($sent['values']['start_at'], $now + 60), 'Send now is not held again');
}

function test_campaign_hold_sms_bell_opens_the_sms_campaign()
{
	$bell = pg_campaign_held_bell_display(array('title' => 'Spring', 'order_total' => 'sms:90000:0:60', 'reference_id' => '7'));

	pg_assert_same('edit_sms_campaign.php?id=7', $bell['url']);
}

function test_campaign_hold_bell_is_drawn_and_seen()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/notifications.php');

	$row = array('id' => '1', 'action' => 'campaign_held', 'title' => 'Spring <b>', 'order_total' => 'sms:90000:0:60', 'reference_id' => '7', 'target_user_id' => '0', 'timestamp' => '1');
	$display = pg_notification_display($row);

	pg_assert_contains('Spring &lt;b&gt;', $display['title'], 'the name is escaped');
	pg_assert_same('', $display['short'], 'the drawer shows the title that names the campaign');
	pg_assert_contains('60', $display['description'], 'how many wait');
	pg_assert_same('edit_sms_campaign.php?id=7', $display['url']);

	pg_assert_true(pg_notification_visible($row, array('id' => 4, 'role' => 2)), 'a manager sees it');
	pg_assert_false(pg_notification_visible($row, array('id' => 5, 'role' => 3)), 'a user does not see the shared line');

	$row['target_user_id'] = '5';

	pg_assert_true(pg_notification_visible($row, array('id' => 5, 'role' => 3)), 'the maker sees their own');
	pg_assert_false(pg_notification_visible($row, array('id' => 6, 'role' => 3)), 'another user does not');
}

function test_privacy_request_bell_says_the_days_really_left()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/notifications.php');

	$title = function ($left) {
		$display = pg_notification_display(array('id' => '1', 'action' => 'privacy_request', 'title' => '3', 'order_total' => $left, 'timestamp' => '1'));

		pg_assert_same($display['title'], $display['brief'], 'the drawer shows the sentence under the short title');

		return $display['title'];
	};

	pg_assert_same(h(lang(array('string' => 'A privacy request ends within {var:1} days', 'vars' => array(3)))), $title('3'));
	pg_assert_same(h(lang('A privacy request must be answered within a day.')), $title('1'), 'the last day');
	pg_assert_same(h(lang('The time to answer a privacy request has passed: answer it now.')), $title('0'), 'overdue');
}
