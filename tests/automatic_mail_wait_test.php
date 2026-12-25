<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for automatic e-mails that wait for the campaign job
 * (includes/fn/automatic_mail_wait.php): when nothing sends them, which are
 * late, when the managers' bell stands, what the setting, System Status and
 * the bell say in the reader's language. No database.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/automatic_mail_wait.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/translate.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/maintenance_scan.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/mail_sending_rows.php');

function test_automatic_mail_wait_state()
{
	$now = 1800000000;
	$day = 86400;

	pg_assert_same('off', pg_automatic_mail_wait_state(false, $now - 60, 0, 0, $now), 'the setting is off, whatever ran before');
	pg_assert_same('', pg_automatic_mail_wait_state(true, $now - 300, 0, $now - 9 * $day, $now), 'the job ran: nothing to say, however old a mail is');
	pg_assert_same('', pg_automatic_mail_wait_state(true, $now - $day, 0, 0, $now), 'exactly a day is not over a day');
	pg_assert_same('stalled', pg_automatic_mail_wait_state(true, $now - $day - 1, 0, 0, $now), 'over a day without a run');
	pg_assert_same('', pg_automatic_mail_wait_state(true, $now - 90 * $day, $now - 60, $now - 90 * $day, $now), 'just switched on: the job gets its day');
	pg_assert_same('stalled', pg_automatic_mail_wait_state(true, 0, $now - 2 * $day, 0, $now), 'switched on two days ago and never ran');
	pg_assert_same('stalled', pg_automatic_mail_wait_state(true, 0, 0, $now - 2 * $day, $now), 'never ran: the oldest waiting mail tells');
	pg_assert_same('', pg_automatic_mail_wait_state(true, 0, 0, 0, $now), 'never ran and nothing waits: no claim');
	pg_assert_same('', pg_automatic_mail_wait_state(true, null, 0, $now - 9 * $day, $now), 'without the run table nothing is known');
}

function test_automatic_mail_wait_which_are_late()
{
	$now = mktime(12, 0, 0, 12, 24, 2026);

	pg_assert_same(PG_CAMPAIGN_LATE_SECONDS, $now - strtotime(pg_automatic_mail_late_before($now)), 'the bulk rule\'s own 24 hours');

	$where = pg_automatic_mail_waiting_sql($now);
	pg_assert_contains("type = 'automatic'", $where, 'never a bulk campaign');
	pg_assert_contains("status = 'ready'", $where);
	pg_assert_contains("start_time <= '2026-12-24 12:00:00'", $where, 'one scheduled for later does not wait');
	pg_assert_contains("complete = '0'", $where, 'one with nobody left to mail does not wait');

	$pause = pg_automatic_mail_pause_sql($now);
	pg_assert_same(0, strpos($pause, 'UPDATE email_campaigns'), 'one statement');
	pg_assert_contains("status = 'paused'", $pause);
	pg_assert_contains($where, $pause, 'conditional: only what still waits');
	pg_assert_contains("start_time < '2026-12-23 12:00:00'", $pause);
}

function test_automatic_mail_wait_the_switch()
{
	pg_assert_true(pg_automatic_mail_switched_on(false, array('email_campaign_job' => 'true')), 'off to on');
	pg_assert_false(pg_automatic_mail_switched_on(true, array('email_campaign_job' => 'true')), 'a save with the job already on asks nothing');
	pg_assert_false(pg_automatic_mail_switched_on(false, array()), 'a save that leaves it off');
	pg_assert_false(pg_automatic_mail_switched_on(true, array()), 'switched off');

	pg_assert_false(pg_automatic_mail_send_late(array()), 'late ones are paused unless the person ticks');
	pg_assert_false(pg_automatic_mail_send_late(array('automatic_mail_send_late' => array('true'))));
	pg_assert_true(pg_automatic_mail_send_late(array('automatic_mail_send_late' => 'true')));
}

function test_automatic_mail_wait_bell_off()
{
	$now = 1800000000;

	$first = pg_automatic_mail_bell_step('', 'off', 214, $now);
	pg_assert_same('ring', $first['do'], 'the first tick rings');
	$next = pg_automatic_mail_bell_step($first['marker'], 'off', 215, $now + 300);
	pg_assert_same('count', $next['do'], 'one bell a state: the next mail only changes the number');
	pg_assert_same($first['marker'], $next['marker']);

	pg_assert_same('clear', pg_automatic_mail_bell_step($first['marker'], '', 0, $now + 600)['do'], 'the job runs: the bell goes');
	pg_assert_same('', pg_automatic_mail_bell_step($first['marker'], '', 0, $now + 600)['marker']);
	pg_assert_same('clear', pg_automatic_mail_bell_step($first['marker'], 'off', 0, $now + 600)['do'], 'nothing waits any more');
	pg_assert_same('none', pg_automatic_mail_bell_step('', 'off', 0, $now)['do'], 'no mail, no bell');
	pg_assert_same('none', pg_automatic_mail_bell_step('', '', 7, $now)['do']);
	pg_assert_same('ring', pg_automatic_mail_bell_step('nonsense', 'off', 3, $now)['do'], 'an unreadable marker is none');
}

// The first tick after an outage meets a job that has not run for a day and
// runs it moments later.
function test_automatic_mail_wait_bell_stalled()
{
	$now = 1800000000;

	$seen = pg_automatic_mail_bell_step('', 'stalled', 5, $now);
	pg_assert_same('mark', $seen['do'], 'seen, not rung yet');
	$wait = pg_automatic_mail_bell_step($seen['marker'], 'stalled', 5, $now + 3599);
	pg_assert_same('none', $wait['do']);
	pg_assert_same($seen['marker'], $wait['marker'], 'the hour counts from the first sight');
	$ring = pg_automatic_mail_bell_step($seen['marker'], 'stalled', 5, $now + 3600);
	pg_assert_same('ring', $ring['do']);
	pg_assert_same('count', pg_automatic_mail_bell_step($ring['marker'], 'stalled', 6, $now + 90000)['do']);

	pg_assert_same('mark', pg_automatic_mail_bell_step('off:' . $now . ':1', 'stalled', 5, $now)['do'], 'another state starts anew');
	pg_assert_same('ring', pg_automatic_mail_bell_step($ring['marker'], 'off', 5, $now)['do']);
}

function test_automatic_mail_wait_words()
{
	$now = mktime(12, 0, 0, 12, 24, 2026);
	$may = mktime(9, 0, 0, 5, 3, 2026);

	pg_assert_same('214 automatic e-mails are waiting, the oldest from 3 May.', pg_automatic_mail_wait_text(214, $may, $now));
	pg_assert_same('1 automatic e-mail is waiting, from 3 May.', pg_automatic_mail_wait_text(1, $may, $now));
	pg_assert_same('2 automatic e-mails are waiting, the oldest from 3 May 2025.', pg_automatic_mail_wait_text(2, mktime(9, 0, 0, 5, 3, 2025), $now), 'another year is written');
	pg_assert_same('2 automatic e-mails are waiting.', pg_automatic_mail_wait_text(2, 0, $now), 'no time known');

	// A shop in Germany and one in Turkey read their own words and dates.
	$german = pg_tr_hold_language('de', function () use ($may, $now) {
		return pg_automatic_mail_wait_text(214, $may, $now);
	});
	pg_assert_contains('3. Mai', $german);
	$turkish = pg_tr_hold_language('tr', function () use ($may, $now) {
		return pg_automatic_mail_wait_text(214, $may, $now);
	});
	pg_assert_contains('3 Mayıs', $turkish);
	pg_assert_contains('otomatik e-posta', $turkish);

	// Campaigns lists the bulk ones only; an automatic e-mail is found on Sends.
	foreach (array(1, 18) as $paused) {
		pg_assert_contains('listed under Sends;', pg_automatic_mail_paused_text($paused));
	}
}

function test_automatic_mail_wait_bell_words()
{
	$now = time();
	$row = array('title' => '', 'reference_id' => 0, 'order_total' => pg_automatic_mail_bell_value('off', 214, $now - 40 * 86400));
	pg_assert_true(strlen($row['order_total']) <= 100, 'fits the column');

	$line = pg_campaign_held_bell_display($row);
	pg_assert_same('214 automatic e-mails are waiting; nothing sends them', $line['title']);
	pg_assert_contains('Enable Email Campaign Job', $line['description']);
	pg_assert_contains('pgset-mail-campaign', $line['url'], 'the link opens the setting');

	$row['order_total'] = pg_automatic_mail_bell_value('stalled', 1, $now - 3 * 86400);
	$line = pg_campaign_held_bell_display($row);
	pg_assert_same('1 automatic e-mail is waiting; nothing sends it', $line['title']);
	pg_assert_contains('has not run for more than a day', $line['description']);

	$held = pg_campaign_held_bell_display(array('title' => 'Spring', 'reference_id' => 7, 'order_total' => 'email:90000:0:12'));
	pg_assert_same('edit_email_campaign.php?id=7', $held['url'], 'a held campaign\'s line stays as it was');
}

function test_automatic_mail_wait_health_text()
{
	$text = pg_automatic_mail_status_text('off', array('Order Shipped', 'Booking Confirmed'));
	pg_assert_contains('Order Shipped, Booking Confirmed', $text, 'names the kinds');
	pg_assert_contains('Enable Email Campaign Job', $text);
	pg_assert_contains('has not run for more than a day', pg_automatic_mail_status_text('stalled', array('Order Shipped')));

	pg_assert_same(array('Order Shipped', 'Booking Confirmed'), pg_automatic_mail_kind_names(array('order_shipped', 'booking_confirmed', 'order_shipped')));

	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/system_status.php');
	pg_assert_contains("'Automatic E-mails'", $source);
	pg_assert_true(isset(pg_maintenance_scan_fix_map()['check']['Automatic E-mails']));
	pg_assert_true(in_array('check:Automatic E-mails', pg_maintenance_scan_untold_ids(), true), 'the bell tells it already');
}

function test_automatic_mail_wait_card()
{
	pg_assert_same('', pg_automatic_mail_wait_note(array('count' => 0, 'oldest' => 0, 'late' => 0), 100), 'nothing waits: no note');

	$note = pg_automatic_mail_wait_note(array('count' => 30, 'oldest' => 0, 'late' => 0), 100);
	pg_assert_contains('30 automatic e-mails are waiting', $note);
	pg_assert_same('', pg_automatic_mail_late_field(array('count' => 30, 'oldest' => 0, 'late' => 0)), 'none late: nothing to tick');

	$field = pg_automatic_mail_late_field(array('count' => 30, 'oldest' => 0, 'late' => 12));
	pg_assert_contains('name="automatic_mail_send_late"', $field);
	pg_assert_false(strpos($field, 'checked') !== false, 'not ticked by itself');
	pg_assert_contains('12', $field);

	$row = pg_mail_sending_fold_campaign(false, 0, 30);
	pg_assert_same('Scheduled sending off · 30 waiting', $row['line'], 'the folded row says it too');
	pg_assert_true($row['attention']);
	pg_assert_same('Scheduled sending off', pg_mail_sending_fold_campaign(false, 0)['line']);
}

// The save, the general job and the campaign job call the module.
function test_automatic_mail_wait_is_called()
{
	$save = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/settings/mail_sending.save.php');
	pg_assert_true(strpos($save, 'if ($mail_saved !== false)') < strpos($save, 'pg_automatic_mail_job_switched_on('), 'only after config.php took the setting');

	$job = pg_test_read_source(PG_FUNCTIONS_DIR . '/job.php');
	pg_assert_true(strpos($job, 'pg_automatic_mail_bell_run(') !== false);
	pg_assert_true(strpos($job, 'pg_automatic_mail_bell_run(') < strpos($job, "pg_job_part('finish')"));

	$campaign = pg_test_read_source(PG_FUNCTIONS_DIR . '/email_campaign_job.php');
	pg_assert_true(strpos($campaign, "pg_cron_ran('email_campaign_job')") < strpos($campaign, 'pg_automatic_mail_bell_clear('), 'a finished run takes the bell away');

	$switched = pg_test_function_source('pg_automatic_mail_job_switched_on');
	pg_assert_contains("pg_search_audits_switch('email_campaign_job', true)", $switched, 'the general job runs it from now on');
	pg_assert_true(strpos($switched, 'pg_automatic_mail_pause_sql(') < strpos($switched, 'pg_search_audits_switch('), 'paused before the general job may start it');
}
