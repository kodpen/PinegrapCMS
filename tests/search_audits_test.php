<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Search and audits screen's pure helpers
 * (includes/fn/search_audits.php): an engine's schedule state, the progress
 * share, the dispatch list one switch writes, and the pattern a translated
 * log line is looked up by.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/search_audits.php');

// A held lock is a run going, whether or not the job is switched on: a Run
// now or a crontab run takes the same lock.
function test_search_audits_status_running()
{
	pg_assert_same('running', pg_search_audits_status(1000, 86400, true, 1500, 900)['state']);
	pg_assert_same('running', pg_search_audits_status(1000, 86400, false, 1500, 900)['state'], 'off but running');
	pg_assert_same('due', pg_search_audits_status(1000, 60, true, 1000, 900)['state'], 'expired lock');
}

// Off: no next run is shown.
function test_search_audits_status_off()
{
	$status = pg_search_audits_status(1000, 86400, false, 0, 900);

	pg_assert_same('off', $status['state']);
	pg_assert_same(0, $status['next']);
}

// Due once the last tick plus the interval has come; never ran is due now.
// An unfinished pass moved its tick back (pg_cron_due_again()), so it reads
// due a minute later.
function test_search_audits_status_due_and_scheduled()
{
	$scheduled = pg_search_audits_status(1000, 86400, true, 0, 900);
	pg_assert_same('scheduled', $scheduled['state']);
	pg_assert_same(87300, $scheduled['next']);

	pg_assert_same('due', pg_search_audits_status(100000, 86400, true, 0, 900)['state'], 'past');
	pg_assert_same('due', pg_search_audits_status(1000, 86400, true, 0, 0)['state'], 'never ran');

	// due again in a minute: last_run_at = now - interval + 60
	$again = pg_search_audits_status(100000, 86400, true, 0, 100000 - 86400 + 60);
	pg_assert_same('scheduled', $again['state']);
	pg_assert_same(100060, $again['next']);
}

function test_search_audits_percent()
{
	pg_assert_same(null, pg_search_audits_percent(0, 0), 'nothing to count');
	pg_assert_same(0, pg_search_audits_percent(0, 4));
	pg_assert_same(50, pg_search_audits_percent(2, 4));
	pg_assert_same(33, pg_search_audits_percent(1, 3), 'rounded down');
	pg_assert_same(100, pg_search_audits_percent(9, 4), 'capped');
}

// The switch keeps the other jobs, writes catalogue order, and lets no name
// through that is not a dispatchable job.
function test_search_audits_switch_list()
{
	$jobs = array('email_campaign_job', 'update_search_index', 'seo_score_job', 'seo_a11y_job');

	pg_assert_same('email_campaign_job,update_search_index,seo_a11y_job', pg_search_audits_switch_list('seo_a11y_job, email_campaign_job', 'update_search_index', true, $jobs), 'on');
	pg_assert_same('email_campaign_job', pg_search_audits_switch_list('email_campaign_job,seo_a11y_job', 'seo_a11y_job', false, $jobs), 'off');
	pg_assert_same('seo_score_job', pg_search_audits_switch_list('', 'seo_score_job', true, $jobs), 'empty list');
	pg_assert_same('seo_score_job', pg_search_audits_switch_list('../evil,seo_score_job', 'nonsense', true, $jobs), 'unknown names dropped');
	pg_assert_same('update_search_index', pg_search_audits_switch_list('update_search_index', 'update_search_index', true, $jobs), 'already on');
}

// A new install adds the campaign, index, structure and accessibility jobs to the
// stored list in catalogue order, keeps what was there and doubles nothing;
// the SEO score job stays off.
function test_search_audits_new_site_list()
{
	$jobs = array('email_campaign_job', 'update_search_index', 'seo_score_job', 'seo_analyze_job', 'seo_a11y_job');

	pg_assert_same(array('email_campaign_job', 'update_search_index', 'seo_analyze_job', 'seo_a11y_job'), pg_search_audits_new_site_jobs());
	pg_assert_same('email_campaign_job,update_search_index,seo_analyze_job,seo_a11y_job', pg_search_audits_new_site_list('', $jobs), 'empty list');
	pg_assert_same('email_campaign_job,update_search_index,seo_analyze_job,seo_a11y_job', pg_search_audits_new_site_list('seo_a11y_job,email_campaign_job', $jobs), 'kept and ordered');
	pg_assert_same('email_campaign_job,update_search_index,seo_analyze_job,seo_a11y_job', pg_search_audits_new_site_list('update_search_index,seo_analyze_job,seo_a11y_job', $jobs), 'nothing doubled');
	pg_assert_same('email_campaign_job,update_search_index,seo_score_job,seo_analyze_job,seo_a11y_job', pg_search_audits_new_site_list('seo_score_job,email_campaign_job', $jobs), 'a chosen score job kept');
	pg_assert_same('update_search_index,seo_a11y_job', pg_search_audits_new_site_list('', array('update_search_index', 'seo_a11y_job')), 'only dispatchable names');
}

// Every literal piece of the translated line, in its order, so a line that
// shares only one piece with another (the Turkish failure line and the
// "ran the accessibility check" line) is not taken for it.
function test_search_audits_log_like()
{
	$m = "\x01";

	pg_assert_same('%The search index could not read%item(s%', pg_search_audits_log_like('The search index could not read ' . $m . ' item(s): ' . $m, $m));
	pg_assert_same('%erişilebilirlik denetimi%sayfayı oluşturamadı%', pg_search_audits_log_like('erişilebilirlik denetimi ' . $m . ' sayfayı oluşturamadı', $m), 'current Turkish line');
	pg_assert_same('%100\%%done\_now%', pg_search_audits_log_like('100% ' . $m . ' done_now', $m), 'LIKE wildcards escaped');
	pg_assert_same('', pg_search_audits_log_like($m . ' x ' . $m, $m), 'too short to tell apart');
}

// The pattern finds the failure line and leaves the line of a run that went
// well, in both languages.
function test_search_audits_log_like_matches()
{
	$m = "\x01";
	$like = function ($pattern, $text) {
		$regex = '';
		foreach (preg_split('/(\\\\[%_\\\\]|%|_)/u', $pattern, -1, PREG_SPLIT_DELIM_CAPTURE) as $part) {
			$regex .= ($part === '%') ? '.*' : (($part === '_') ? '.' : preg_quote((strlen($part) === 2 && $part[0] === '\\') ? $part[1] : $part, '/'));
		}
		return (bool) preg_match('/^' . $regex . '$/su', $text);
	};

	$tr = pg_search_audits_log_like('erişilebilirlik denetimi ' . $m . ' sayfayı oluşturamadı', $m);
	pg_assert_same(true, $like($tr, 'erişilebilirlik denetimi 1 sayfayı oluşturamadı'), 'Turkish failure line');
	pg_assert_same(false, $like($tr, 'erişilebilirlik denetimini çalıştırdı'), 'Turkish run line');

	$en = pg_search_audits_log_like('accessibility check could not render ' . $m . ' page', $m);
	pg_assert_same(true, $like($en, 'accessibility check could not render 2 pages'), 'English failure line');
	pg_assert_same(false, $like($en, 'ran the accessibility check'), 'English run line');
}

// The failure lines worth showing start with the last finished pass: older
// ones belong to a run the card no longer speaks of.
function test_search_audits_log_since()
{
	pg_assert_same(1000000 - 8 * 86400, pg_search_audits_log_since(1000000, null), 'no pass start known');
	pg_assert_same(999000, pg_search_audits_log_since(1000000, array('last_started' => 999000)), 'last finished pass');
	pg_assert_same(999000, pg_search_audits_log_since(1000000, array('after' => 4, 'started' => 999500, 'last_started' => 999000)), 'a pass going keeps the last one');
	pg_assert_same(999500, pg_search_audits_log_since(1000000, array('after' => 4, 'started' => 999500)), 'first pass going');
	// pg_a11y_run() writes last_started 0 while no pass has finished yet.
	pg_assert_same(999500, pg_search_audits_log_since(1000000, array('after' => 4, 'started' => 999500, 'last_started' => 0)), 'first pass going, as the cursor stores it');
	pg_assert_same(1000000 - 8 * 86400, pg_search_audits_log_since(1000000, array('last_started' => 1)), 'never older than eight days');
}

// The JSON gate lets a manager or above through, and never an account that
// was disabled while its session was still open.
function test_search_audits_gate_allows()
{
	pg_assert_same(true, pg_search_audits_gate_allows(array('user_role' => '0')), 'administrator');
	pg_assert_same(true, pg_search_audits_gate_allows(array('user_role' => '2', 'user_disabled_at' => '0')), 'manager');
	pg_assert_same(false, pg_search_audits_gate_allows(array('user_role' => '3')), 'user');
	pg_assert_same(false, pg_search_audits_gate_allows(null), 'deleted account');
	pg_assert_same(false, pg_search_audits_gate_allows(array('user_role' => '0', 'user_disabled_at' => '1764000000')), 'disabled administrator');
}

// Run now on the HTML structure marks every audited kind for a new pass,
// public records (seo_record) too once the table exists: else a record kept
// its old audit for up to a week after Run now said everything was checked.
function test_search_audits_structure_run_marks_records()
{
	$tables = array('page' => array('type' => 'page', 'timestamp' => 'page_timestamp'));

	pg_assert_same(array('page', 'seo_record'), pg_search_audits_structure_tables($tables, true), 'records once the table exists');
	pg_assert_same(array('page'), pg_search_audits_structure_tables($tables, false), 'before the upgrade step');
}

// A tick's budget runs out: the SEO score tick then only counts the tables
// left instead of building their context and scoring a row in each.
function test_search_audits_seconds_left()
{
	pg_assert_same(20, pg_search_audits_seconds_left(20, 0.0), 'fresh tick');
	pg_assert_same(1, pg_search_audits_seconds_left(20, 19.5), 'part of a second left');
	pg_assert_same(0, pg_search_audits_seconds_left(20, 20.0), 'spent');
	pg_assert_same(0, pg_search_audits_seconds_left(20, 31.2), 'past its budget');
}

// A job is switched in one place: the card says how it stands and leads to
// the job's own row in Scheduled jobs, and draws no switch of its own.
function test_search_audits_card_leads_to_the_job()
{
	$engines = pg_search_audits_engines();

	$card = function ($master, $selected) use ($engines) {
		return pg_search_audits_card(array(
			'key'       => 'structure',
			'job'       => 'seo_analyze_job',
			'engine'    => $engines['structure'],
			'status'    => array('state' => 'off', 'next' => 0),
			'running'   => false,
			'master'    => $master,
			'selected'  => $selected,
			'last_done' => 0,
			'progress'  => array('unfinished' => false, 'percent' => null, 'text' => '', 'changed' => '', 'failures' => array()),
			'log'       => array(),
		));
	};

	$on = $card(true, true);
	pg_assert_contains('<div class="small">Scheduled &middot;', $on, 'switched on');
	pg_assert_contains('settings_maintenance.php#pgsub-cron-seo-analyze-job"', $on, 'lands on the job\'s row');
	pg_assert_same('pgsub-cron-seo-analyze-job', pg_maintenance_cron_row_id('seo_analyze_job'), 'the id the row carries');
	pg_assert_same(false, strpos($on, 'type="checkbox"'), 'no second switch');
	pg_assert_contains('data-pg-audit-run="structure"', $on, 'Run now stays');
	pg_assert_contains('<div class="small">Not scheduled &middot;', $card(true, false), 'switched off');
	pg_assert_contains('<div class="small">Not scheduled &middot;', $card(false, true), 'the general job runs no jobs');
}

// One job, one name on both screens.
function test_search_audits_names_are_the_jobs_names()
{
	$jobs = pg_cron_jobs();

	foreach (pg_search_audits_engines() as $key => $engine) {
		pg_assert_same($jobs[$engine['job']]['label'], $engine['label'], $key);
	}
}
