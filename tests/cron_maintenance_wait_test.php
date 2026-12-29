<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the scheduled sends that wait while maintenance mode holds
 * (pg_cron_maintenance_waiting() in includes/fn/cron.php): which jobs and
 * passes wait, and that a waiting job is passed over without being marked,
 * so the first run after maintenance sends from where it stopped.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/whatsapp.php');

// The sends that call a customer or visitor to the site wait.
function test_cron_maintenance_waiting_list()
{
	pg_assert_same(
		array('email_campaign_job', 'membership_job', 'erp_overdue_job', 'sms_marketing', 'site_push', 'whatsapp_marketing', 'store_credit_notice', 'access_ending_notice', 'stock_notify', 'volunteer_calls', 'order_proof_reminder'),
		pg_cron_maintenance_waiting());

	foreach (pg_cron_maintenance_waiting() as $name) {
		pg_assert_true(pg_cron_waits_in_maintenance($name, true), $name . ' waits in maintenance');
		pg_assert_false(pg_cron_waits_in_maintenance($name, false), $name . ' runs outside maintenance');
	}
}

// Housekeeping, backups, syncs, order import, İYS, payments, staff notices
// and the queues of messages that answer a person's own action keep running.
function test_cron_maintenance_keeps_running()
{
	foreach (array('job', 'auto_backup', 'iys_job', 'api_sync_job', 'recurring_payment_job', 'push_job', 'mail_job', 'erp_accountant_job', 'erp_stock_alert_job', 'return_reminder_job', 'shipment_tracking_job', 'update_search_index', 'workspace_mail_job') as $name) {
		pg_assert_false(pg_cron_waits_in_maintenance($name, true), $name . ' keeps running');
	}

	// Every waiting catalogue job exists in the catalogue.
	$jobs = pg_cron_jobs();

	foreach (array('email_campaign_job', 'membership_job', 'erp_overdue_job') as $name) {
		pg_assert_true(isset($jobs[$name]) && !empty($jobs[$name]['dispatch']), $name . ' is a dispatched job');
	}
}

// Passed over, not marked: with the waiting job left out of the candidates
// its run record stays as it was, so once maintenance ends it is the job due
// longest and goes first.
function test_cron_maintenance_waiting_job_not_marked()
{
	$jobs = array(
		'email_campaign_job' => array('dispatch' => true, 'interval' => 300, 'lane' => 'light'),
		'iys_job'            => array('dispatch' => true, 'interval' => 86400, 'lane' => 'light'),
	);
	$runs = array(
		'email_campaign_job' => array('last_run_at' => 1000, 'locked_until' => 0),
		'iys_job'            => array('last_run_at' => 1000, 'locked_until' => 0),
	);
	$now = 200000;

	$during = array();

	foreach (array_keys($jobs) as $name) {
		if (!pg_cron_waits_in_maintenance($name, true)) {
			$during[] = $name;
		}
	}

	$pick = pg_cron_pick($jobs, $runs, $now, $during);
	pg_assert_same('iys_job', $pick['light'], 'the waiting job is not handed out');

	// The İYS run stamped its own row; the campaign job's row is untouched.
	$runs['iys_job']['last_run_at'] = $now;
	pg_assert_same(1000, $runs['email_campaign_job']['last_run_at']);

	$pick = pg_cron_pick($jobs, $runs, $now + 60, array_keys($jobs));
	pg_assert_same('email_campaign_job', $pick['light'], 'after maintenance it goes first');
}

// Both dispatchers pass a waiting job over before choosing, and the stopped-
// job checks leave it out.
function test_cron_maintenance_dispatchers_ask()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/cron.php');

	pg_assert_contains('pg_cron_candidates($jobs, $allowed)', pg_test_function_source('pg_cron_dispatch_next'));

	foreach (array('pg_cron_candidates', 'pg_cron_dispatch_next_legacy') as $function) {
		$start = strpos($source, 'function ' . $function . '(');
		$end = strpos($source, "\n}\n", $start);
		$body = substr($source, $start, $end - $start);

		$ask = strpos($body, 'if (pg_cron_waits($name)) {');
		pg_assert_true($ask !== false, $function . ' asks pg_cron_waits()');
		pg_assert_true($ask < strpos($body, 'pg_cron_claim(') || (strpos($body, 'pg_cron_claim(') === false), $function . ': asked before any lock is taken');
	}

	$start = strpos($source, 'function pg_cron_inactive_jobs()');
	pg_assert_true(strpos(substr($source, $start, 400), 'pg_cron_waits($name)') !== false, 'stopped-job checks leave waiting jobs out');

	// The script's end records nothing.
	$start = strpos($source, 'function pg_cron_wait_for_maintenance(');
	$body = substr($source, $start, strpos($source, "\n}\n", $start) - $start);
	pg_assert_false(strpos($body, 'pg_cron_ran(') !== false || strpos($body, 'pg_cron_stamp(') !== false, 'a waiting script records no run');
}

// Each waiting script ends before its lock, its work and its run record.
function test_cron_maintenance_scripts_ask_first()
{
	$scripts = array(
		'email_campaign_job' => 'UPDATE email_campaigns',
		'membership_job'     => '$current_date = date(',
		'erp_overdue_job'    => 'erp_overdue_check(',
	);

	foreach ($scripts as $name => $work) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $name . '.php');
		$wait = strpos($source, "pg_cron_wait_for_maintenance('" . $name . "');");

		pg_assert_true($wait !== false, $name . ' asks');

		foreach (array("pg_cron_claim('" . $name . "')", $work, "pg_cron_ran('" . $name . "')") as $later) {
			$at = strpos($source, $later);
			pg_assert_true(($at === false) || ($wait < $at), $name . ': asks before ' . $later);
		}
	}

	// The dashboard's attempt at the overdue reminders waits too.
	$notify = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/erp/notify.php');
	$check = strpos($notify, 'function erp_overdue_check(');
	$wait = strpos($notify, "pg_cron_waits('erp_overdue_job')", $check);
	pg_assert_true(($wait !== false) && ($wait < strpos($notify, 'erp_overdue_send($result', $check)), 'erp_overdue_check() waits before sending');
}

// The SMS pass keeps the service lane and leaves marketing queued; the visitor
// notifications pass is not run.
function test_cron_maintenance_sms_and_site_push()
{
	$lanes = pg_sms_queue_lanes();

	pg_assert_same(array($lanes[0]), pg_sms_queue_pass_lanes(0, 0.0, 15, false), 'marketing waits, service goes');
	pg_assert_same($lanes, pg_sms_queue_pass_lanes(0, 0.0, 15, true), 'both lanes outside maintenance');
	pg_assert_same($lanes, pg_sms_queue_pass_lanes(0, 0.0, 15), 'default unchanged');

	$job = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/job.php');

	pg_assert_same(1, preg_match("/\\\$sms_marketing = !pg_cron_waits\('sms_marketing'\);\s*if \(\\\$sms_marketing\) \{\s*require_once\([^;]+sms_campaigns\.php'\);\s*pg_sms_campaigns_run_due\(\);\s*\}\s*pg_sms_queue_run\(15, \\\$sms_marketing\);/", $job), 'job.php: a due SMS campaign stays ready, the queue leaves marketing');

	foreach (array('job.php', 'push_job.php') as $file) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
		pg_assert_same(1, preg_match("/if \(pg_site_push_ready\(\) && pg_site_push_switch_on\(\) && !pg_cron_waits\('site_push'\)\) \{\s*(\\\$woken \+= )?pg_site_push_queue_run\(/", $source), $file . ': visitor notifications wait');
	}
}

// The WhatsApp pass leaves marketing rows queued while maintenance holds:
// queued as MARKETING, a template Meta has moved to MARKETING, a key made for
// an offer code or a template with an offer. Service rows and answers go.
function test_cron_maintenance_whatsapp_marketing_waits()
{
	pg_assert_same('', pg_whatsapp_queue_due_condition(true), 'outside maintenance every due row is picked');

	$lane = pg_whatsapp_queue_due_condition(false);

	foreach (array(
		"UPPER(whatsapp_outbox.category) <> 'MARKETING'",
		'whatsapp_outbox.key_code_id = 0',
		"UPPER(COALESCE(whatsapp_templates.category, '')) <> 'MARKETING'",
		"COALESCE(whatsapp_templates.offer, '') = ''",
		"whatsapp_outbox.kind = 'reply'",
	) as $part) {
		pg_assert_contains($part, $lane, 'the service lane names ' . $part);
	}

	// The run picks through that condition, asked of pg_cron_waits(), with
	// the template joined for its category and offer.
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/whatsapp.php');
	$start = strpos($source, 'function pg_whatsapp_queue_run(');
	$body = substr($source, $start, strpos($source, "\n}\n", $start) - $start);

	pg_assert_contains("\$due = pg_whatsapp_queue_due_condition(!pg_cron_waits('whatsapp_marketing'));", $body);
	pg_assert_contains('LEFT JOIN whatsapp_templates ON whatsapp_templates.id = whatsapp_outbox.template_id', $body);
	pg_assert_contains('. $due . "', $body);

	// A row's own expiry is not moved: the run writes no expires_at.
	pg_assert_false(strpos($body, 'expires_at =') !== false, 'a waiting row keeps its expiry');
}

// The credit_expiring notices wait while maintenance holds, the closing of
// ended cards does not; the pass time is not moved, so the notices whose
// moment fell meanwhile go at the first pass after.
function test_cron_maintenance_store_credit_notice_waits()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/store_credit_mails.php');

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/store_credit_mails.php');
	$start = strpos($source, 'function pg_credit_mails_run(');
	$body = substr($source, $start, strpos($source, "\n}\n", $start) - $start);

	$wait = strpos($body, "pg_cron_waits('store_credit_notice')");
	pg_assert_true($wait !== false, 'the notice pass asks pg_cron_waits()');
	pg_assert_true($wait < strpos($body, "pg_config_text_claim('credit_mails_at'"), 'asked before the pass time is claimed');
	pg_assert_true($wait < strpos($body, "'credit_expiring'"), 'asked before a notice is sent');
	pg_assert_true(strpos($body, 'pg_credit_expire_card(') !== false, 'ended cards are still closed');

	// Maintenance from day 0 to day 5; a card whose notice falls on day 1.
	$day = 86400;
	$start_at = 1760000000;
	$card = array('balance' => 500, 'expires_at' => $start_at + $day + PG_CREDIT_EXPIRING_DAYS * $day, 'expiration_date' => '0000-00-00', 'created_timestamp' => $start_at - 30 * $day);
	$after = $start_at + 5 * $day;

	$last = pg_credit_mail_window_start((string) $start_at, $after);
	pg_assert_true(pg_credit_expiring_due($card, $last, $after), 'the notice goes at the first pass after maintenance');
	pg_assert_false(pg_credit_expiring_due($card, $after, $after + 60), 'and once');
}

// The source of one function, for the order checks below.
function cron_maintenance_wait_test_body($file, $function)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
	$start = strpos($source, 'function ' . $function . '(');

	return ($start === false) ? '' : substr($source, $start, strpos($source, "\n}\n", $start) - $start);
}

// Back-in-stock notices wait while maintenance holds: no row is claimed, at
// a stock change, a freed event place or the general job's pass. Afterwards
// the pass sends the products in stock, and the event dates freed meanwhile
// (kept in config_text) are mailed.
function test_cron_maintenance_stock_notify_waits()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/stock_notify.php');

	foreach (array(
		'pg_stock_notify_send'         => 'pg_stock_notify_send_rows(',
		'pg_stock_notify_send_waiting' => 'pg_stock_notify_pass_run(',
		'pg_stock_notify_event_freed'  => 'pg_stock_notify_event_send(',
	) as $function => $send) {
		$body = cron_maintenance_wait_test_body('includes/fn/stock_notify.php', $function);
		$wait = strpos($body, "pg_cron_waits('stock_notify')");

		pg_assert_true($wait !== false, $function . ' asks pg_cron_waits()');
		pg_assert_true($wait < strpos($body, $send), $function . ': asked before any row is claimed');
	}

	// A freed date is kept while maintenance holds and read back after.
	$body = cron_maintenance_wait_test_body('includes/fn/stock_notify.php', 'pg_stock_notify_event_freed');
	pg_assert_contains('pg_stock_notify_event_hold($dates)', $body);

	$body = cron_maintenance_wait_test_body('includes/fn/stock_notify.php', 'pg_stock_notify_send_waiting');
	pg_assert_true(strpos($body, 'pg_stock_notify_event_held_run()') > strpos($body, "pg_cron_waits('stock_notify')"), 'the held dates are mailed by the pass after maintenance');

	$raw = pg_stock_notify_event_held_add('', array(array(7, 2), array('8', '0')));
	$raw = pg_stock_notify_event_held_add($raw, array(array(7, 2), array(0, 1), 'x', array(9, 3)));
	pg_assert_same(array(array(7, 2), array(8, 0), array(9, 3)), pg_stock_notify_event_held_read($raw), 'each date once, no empty event');
	pg_assert_same(array(), pg_stock_notify_event_held_read(''));
	pg_assert_same(array(), pg_stock_notify_event_held_read('[]'));
	pg_assert_same(array(), pg_stock_notify_event_held_read('{bad'));

	$many = array();

	for ($i = 1; $i <= PG_STOCK_NOTIFY_EVENT_HELD + 20; $i++) {
		$many[] = array($i, 0);
	}

	pg_assert_same(PG_STOCK_NOTIFY_EVENT_HELD, count(pg_stock_notify_event_held_read(pg_stock_notify_event_held_add('', $many))), 'the list is bounded');
}

// Volunteer shift calls and the day-before reminders wait while maintenance
// holds; afterwards the coming shifts get them, a shift that started meanwhile
// does not. The waiting list and the document notices keep running.
function test_cron_maintenance_volunteer_calls_wait()
{
	$body = cron_maintenance_wait_test_body('includes/fn/volunteer_messages.php', 'pg_volunteer_job_run');
	$wait = strpos($body, "pg_cron_waits('volunteer_calls')");

	pg_assert_true($wait !== false, 'pg_volunteer_job_run() asks pg_cron_waits() once');
	pg_assert_same(1, substr_count($body, 'pg_cron_waits('));
	pg_assert_true($wait < strpos($body, 'pg_volunteer_calls_run('), 'asked before the calls');
	pg_assert_contains("'asked'     => \$calls ? pg_volunteer_calls_run(\$now) : 0,", $body);
	pg_assert_contains("'reminded'  => \$calls ? pg_volunteer_reminders_run(\$now) : 0,", $body);
	pg_assert_contains("'moved'     => pg_volunteer_waitlist_run(\$now),", $body);

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/volunteer_messages.php');

	// Maintenance ended at 10:00; the passes read from the shift's start, so
	// nothing is marked during maintenance and a passed shift is not sent.
	$after = '2026-12-20 10:00:00';
	pg_assert_true(pg_volunteer_reminder_due(array('start' => '2026-12-21 09:00:00', 'reminded_at' => 0), $after), 'a coming shift is reminded after');
	pg_assert_false(pg_volunteer_reminder_due(array('start' => '2026-12-20 08:00:00', 'reminded_at' => 0), $after), 'a shift that started meanwhile is not');
}
