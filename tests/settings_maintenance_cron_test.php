<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Site Settings > Updates and maintenance, the Scheduled jobs row opened: the
 * general job's command on one line, then one row a job with its line, its
 * schedule, its switch and the numbered steps of its own task; the names the
 * save reads stay.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_SETTINGS_ENTRY')) {
	define('PG_SETTINGS_ENTRY', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/settings/drawer.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/maintenance_cron_list.php');
require_once(PG_FUNCTIONS_DIR . '/includes/settings/search.php');

function test_settings_maintenance_cron_command()
{
	pg_assert_same('/usr/local/bin/php -q /srv/pg/job.php >/dev/null 2>&1', pg_maintenance_cron_command('Linux', '/srv/pg', 'job.php'), 'a unix-like server');
	pg_assert_same('/usr/local/bin/php -q /srv/pg/auto_backup.php >/dev/null 2>&1', pg_maintenance_cron_command('BSD', '/srv/pg', 'auto_backup.php'), 'every family but Windows takes the same form');
	pg_assert_same('C:\PHP\php.exe -q D:\pg\job.php', pg_maintenance_cron_command('Windows', 'D:\pg', 'job.php'), 'Windows');

	// A folder with a space split the path in two: the task ran PHP on a
	// file that does not exist and nothing was scheduled.
	pg_assert_same('/usr/local/bin/php -q \'/home/a b/pg/job.php\' >/dev/null 2>&1', pg_maintenance_cron_command('Linux', '/home/a b/pg', 'job.php'), 'a unix path with a space is quoted');
	pg_assert_same('/usr/local/bin/php -q \'/srv/it\'\\\'\'s/job.php\' >/dev/null 2>&1', pg_maintenance_cron_command('Linux', "/srv/it's", 'job.php'), 'a quote inside it is kept');
	pg_assert_same('C:\PHP\php.exe -q "C:\inetpub\my site\job.php"', pg_maintenance_cron_command('Windows', 'C:\inetpub\my site', 'job.php'), 'a Windows path with a space is quoted');
}

function test_settings_maintenance_cron_every_job_has_a_line()
{
	foreach (pg_cron_jobs() as $name => $job) {
		if (empty($job['dispatch'])) {
			continue;
		}

		$line = pg_maintenance_cron_job_line($name);
		pg_assert_true($line !== '', $name . ': one line of what it does');
		pg_assert_true(mb_strlen($line) <= 110, $name . ': one short line');
		pg_assert_same(false, strpos(rtrim($line, '.'), '. '), $name . ': one sentence');
	}

	pg_assert_same('', pg_maintenance_cron_job_line('no_such_job'), 'an unknown job has no line');
}

function test_settings_maintenance_cron_rows()
{
	$jobs = array(
		'job'    => array('label' => 'General job', 'interval' => 60, 'dispatch' => false),
		'backup' => array('label' => 'Auto backup', 'interval' => 604800, 'dispatch' => true),
		'hook'   => array('label' => 'Webhook delivery', 'interval' => 60, 'dispatch' => true, 'inline' => true),
		'seo'    => array('label' => 'SEO scores', 'interval' => 86400, 'dispatch' => true),
	);

	$rows = pg_maintenance_cron_rows($jobs, array('seo', 'gone'));

	pg_assert_same(array('backup', 'hook', 'seo'), array_keys($rows), 'the jobs with a switch, in the catalogue\'s order');
	pg_assert_same(false, $rows['backup']['on'], 'not selected');
	pg_assert_same(true, $rows['seo']['on'], 'selected');
	pg_assert_same('Auto backup', $rows['backup']['name'], 'its name');
	pg_assert_same('Recommended: once a week', $rows['backup']['schedule'], 'its schedule');
	pg_assert_same('With every run of the general job', $rows['hook']['schedule'], 'an inline job runs on every run');
	pg_assert_same('pgset-cron-auto-backup-guide', pg_maintenance_cron_guide_id('auto_backup'), 'the drawer id');
	pg_assert_contains('<li id="pgsub-cron-seo"', pg_maintenance_cron_list_html($rows, true), 'a row a link can land on');
}

function test_settings_maintenance_cron_steps()
{
	$job = array('label' => 'HTML structure', 'interval' => 86400, 'dispatch' => true);
	$steps = pg_maintenance_cron_steps('seo_analyze_job', $job, 'Linux', '/usr/local/bin/php -q /x/seo_analyze_job.php');

	pg_assert_true(count($steps) >= 4, 'open, add, schedule, its note and the general job');

	$commands = array();

	foreach ($steps as $step) {
		pg_assert_true(($step['title'] ?? '') !== '', 'every step has a title');
		pg_assert_true(mb_strlen($step['text'] ?? '') <= 160, 'a short step: ' . ($step['title'] ?? ''));

		if (!empty($step['command'])) {
			$commands[] = $step['command'];
		}
	}

	pg_assert_same(array('/usr/local/bin/php -q /x/seo_analyze_job.php'), $commands, 'the command once, in its own step');
	pg_assert_contains('once a day', $steps[2]['text'], 'the schedule step names it');
	pg_assert_contains('SEO score', implode(' ', array_column($steps, 'text')), 'its note: after the SEO score job');
	pg_assert_contains('Task Scheduler', pg_maintenance_cron_steps('seo_analyze_job', $job, 'Windows', 'x')[0]['text'], 'Windows says where');

	$inline = pg_maintenance_cron_steps('api_webhook_job', array('label' => 'Webhook delivery', 'interval' => 60, 'dispatch' => true, 'inline' => true), 'Linux', 'x');
	pg_assert_same('Usually not needed', $inline[0]['title'], 'an inline job first says it rarely needs a task');
}

function test_settings_maintenance_cron_search_index_task_once_a_day()
{
	// The general job runs the search index every hour, and between full
	// passes such a run only adds what changed. A task of its own always does
	// the full pass, so its drawer said "Run it every 1 hour" above a note
	// that a full read of the site is better once a day.
	$job = array('label' => 'Search index', 'interval' => 3600, 'dispatch' => true);
	$steps = pg_maintenance_cron_steps('update_search_index', $job, 'Linux', 'x');
	$schedule = '';

	foreach ($steps as $step) {
		if ($step['title'] === 'Set its schedule') {
			$schedule = $step['text'];
		}
	}

	pg_assert_same('Run it once a day.', $schedule, 'a task of its own runs the full pass once a day');
	pg_assert_same(false, strpos(implode(' ', array_column($steps, 'title')), 'once an hour'), 'no note that allows an hourly full pass');
	pg_assert_same('Recommended: once a day', pg_maintenance_cron_task_schedule('update_search_index', $job), 'the drawer\'s line says the same');
	pg_assert_same('Recommended: once a week', pg_maintenance_cron_task_schedule('auto_backup', array('interval' => 604800)), 'another job keeps its interval');
	pg_assert_same('With every run of the general job', pg_maintenance_cron_task_schedule('push_job', array('interval' => 60, 'inline' => true)), 'an inline job');
}

function test_settings_maintenance_cron_recurring_payment_note_names_the_gateway()
{
	// The job only works with the gateway Site Settings lists as PayPal
	// Payments Pro; the note named a product the payment gateway list has not.
	$text = implode(' ', array_column(pg_maintenance_cron_notes('recurring_payment_job'), 'text'));

	pg_assert_contains('PayPal Payments Pro', $text, 'the gateway as Site Settings names it');
	pg_assert_same(false, strpos($text, 'Website Payments Pro'), 'not a name the list lacks');
}

function test_settings_maintenance_cron_list_markup()
{
	$rows = array(
		'seo_score_job' => array('name' => 'SEO scores', 'line' => 'Line.', 'schedule' => 'Recommended: once a day', 'on' => true, 'active' => true),
		'email_campaign_job' => array('name' => 'Email <Campaigns>', 'line' => 'Line.', 'schedule' => 'Recommended: every 5 minutes', 'on' => false, 'active' => false),
	);

	$html = pg_maintenance_cron_list_html($rows, false);

	pg_assert_contains('name="job_dispatch_job[seo_score_job]"', $html, 'the field name the save reads');
	pg_assert_contains('id="job_dispatch_job_seo_score_job"', $html, 'its id');
	pg_assert_contains('value="1" checked="checked"', $html, 'a selected job stays selected');
	pg_assert_contains('data-pg-cron-switch class="d-none', $html, 'the switch hidden while the master is off');
	pg_assert_same(false, strpos($html, 'disabled="'), 'never disabled: the selection stays posted');
	pg_assert_contains('Email &lt;Campaigns&gt;', $html, 'names escaped');
	pg_assert_same(false, strpos($html, 'config.php'), 'a job switched off is not sent to config.php: its switch is in Site Settings');
	pg_assert_contains('href="' . h(pg_settings_link('email', 'pgset-mail-campaign')) . '"', $html, 'the campaign job links the card holding its switch');
	pg_assert_contains('Off under E-mail › Campaign mail', $html, 'and names it');
	pg_assert_same(false, strpos($html, '&middot;'), 'the note sits beside the name, not on a line of its own that starts with a dot');
	pg_assert_contains('data-bs-target="#pgset-cron-seo-score-job-guide"', $html, 'How to schedule it opens its drawer');
	pg_assert_same(false, strpos(pg_maintenance_cron_list_html($rows, true), 'data-pg-cron-switch class="d-none'), 'shown while the master is on');

	// Every other settings row draws its switches as pg-switch; the old
	// div.switch stood out beside them.
	pg_assert_contains('class="pg-switch"', $html, 'a job\'s switch is a pg-switch');
	pg_assert_same(false, strpos($html, 'switch"><input'), 'no old div.switch');
}

function test_settings_maintenance_cron_job_names_are_searched()
{
	// The settings search reads a card's labels: before the list, each job's
	// switch had its name as a label, and a job's name found Scheduled jobs.
	$rows = array(
		'seo_score_job' => array('name' => 'SEO scores', 'line' => 'Line.', 'schedule' => 'Recommended: once a day', 'on' => true, 'active' => true),
		'email_campaign_job' => array('name' => 'Email campaigns', 'line' => 'Line.', 'schedule' => 'Recommended: every 5 minutes', 'on' => false, 'active' => false),
	);

	$html = '<div id="pgset-cron" class="pg-set-card">' . pg_maintenance_cron_list_html($rows, true) . '</div>';
	$labels = pg_settings_card_labels($html, array('pgset-cron'));

	pg_assert_same(array('SEO scores', 'Email campaigns'), $labels['pgset-cron'], 'every job\'s name, without the config.php note');
	pg_assert_contains('<label class="pg-field-label mb-0" id="job_dispatch_job_seo_score_job_name">SEO scores</label>', $html, 'the name is a label');
	pg_assert_contains('aria-labelledby="job_dispatch_job_seo_score_job_name"', $html, 'and names its switch');
}

function test_settings_maintenance_cron_name_does_not_toggle_hidden_switch()
{
	// While Run the jobs with the general job is off a job's switch is
	// hidden; a label tied to it by for= still toggled it on a click on the
	// job's name, and Save stored a selection nobody saw change.
	$rows = array(
		'seo_score_job' => array('name' => 'SEO scores', 'line' => 'Line.', 'schedule' => 'Recommended: once a day', 'on' => true, 'active' => true),
	);

	pg_assert_same(false, strpos(pg_maintenance_cron_list_html($rows, false), ' for="job_dispatch_job_'), 'the name is not tied to the hidden switch');
}

function test_settings_maintenance_cron_drawer()
{
	$job = array('label' => 'Auto backup', 'interval' => 604800, 'dispatch' => true);
	$html = pg_maintenance_cron_guide_drawer('auto_backup', $job, 'Linux', '/usr/local/bin/php -q /x/auto_backup.php', true, 'Enable it.');
	$search = pg_maintenance_cron_guide_drawer('update_search_index', array('label' => 'Search index', 'interval' => 3600, 'dispatch' => true), 'Linux', 'x', true);

	pg_assert_contains('Recommended: once a day', $search, 'the search index drawer\'s line names the task\'s schedule');

	pg_assert_contains('id="pgset-cron-auto-backup-guide"', $html, 'its id');
	pg_assert_contains('stepper pg-stepper-cards', $html, 'the numbered steps');
	pg_assert_contains('data-pg-copy="/usr/local/bin/php -q /x/auto_backup.php"', $html, 'Copy');
	pg_assert_contains('Enable it.', $html, 'a missing extension at the top');
	pg_assert_contains('data-pgdrawer-close', $html, 'Close inside the dialog');
}

function test_settings_maintenance_cron_card()
{
	$card = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/settings/maintenance.php');

	pg_assert_contains("pg_maintenance_settings_switch('job_dispatch_enabled',", $card, 'the master keeps its name');
	pg_assert_contains("lang('Run the jobs with the general job')", $card, 'the master\'s label');
	pg_assert_contains('pg_maintenance_cron_list_html(', $card, 'the list');
	pg_assert_contains('pg_maintenance_cron_guide_drawer(', $card, 'a drawer a job');
	pg_assert_same(false, strpos($card, "pg_settings_drawer('cron_jobs'"), 'the long instructions drawer is gone');
	pg_assert_same(false, strpos($card, 'pg_code_editor_attach(array(\'id\' => \'cron_job_general_dispatch\''), 'the command is a line, not an editor');
}

// A screen that waits for a job says so when nothing runs it, and leads the
// person who may switch it on to its row; while it runs, nothing is said.
function test_settings_maintenance_cron_unkept_note()
{
	foreach (array('ok', 'aside') as $state) {
		pg_assert_same('', pg_maintenance_cron_unkept_note(array('state' => $state, 'last' => 5), 'Order profit'), $state);
	}

	pg_assert_same('Nothing is worked out here: no server task runs the scheduled job "Order profit".', pg_maintenance_cron_unkept_note(array('state' => 'task', 'last' => 0), 'Order profit'));
	pg_assert_same('Nothing is worked out here: the scheduled job "Order profit" is switched off.', pg_maintenance_cron_unkept_note(array('state' => 'off', 'last' => 0), 'Order profit'));
	pg_assert_same('Nothing is worked out here: the general job is not running.', pg_maintenance_cron_unkept_note(array('state' => 'general', 'last' => 0), 'Order profit'));

	pg_assert_same('Nobody is reminded before a refund falls due: no server task runs the scheduled job "Refund reminders".', pg_maintenance_cron_unkept_note(array('state' => 'task', 'last' => 0), 'Refund reminders', true));
	pg_assert_same('', pg_maintenance_cron_unkept_note(array('state' => 'ok', 'last' => 5), 'Refund reminders', true));

	$html = pg_maintenance_cron_unkept_html('No "task"', '?pane=maintenance&x=1');

	pg_assert_contains('No &quot;task&quot; <a href="?pane=maintenance&amp;x=1">Scheduled jobs</a>', $html, 'the way to the switch');
	pg_assert_same('No &quot;task&quot;', pg_maintenance_cron_unkept_html('No "task"', ''), 'no link for a person without that screen');
	pg_assert_same('', pg_maintenance_cron_unkept_html('', 'x'));
}

function test_settings_maintenance_cron_unkept_screens()
{
	foreach (array('erp_stock_plan.php' => 'erp_stock_plan_job', 'erp_profitability.php' => 'erp_order_profit_job', 'view_returns.php' => 'return_reminder_job') as $screen => $job) {
		pg_assert_contains("pg_maintenance_cron_unkept_now('" . $job . "'", (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $screen), $screen . ' asks whether its job runs');
	}
}
