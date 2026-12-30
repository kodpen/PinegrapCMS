<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Site keeper's own calls to the Pinegrap AI gateway
 * (includes/workspace/site_keeper_gateway.php): which calls carry its mark
 * and which never do, how it goes on with its extra allowance while the
 * day's hold stops everybody else, and what the kept licence answer holds of
 * campaigns (includes/workspace/ai_quota_more.php). The requests run through
 * ws_ai_kick() in helpers/site_keeper_gateway_run.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_quota_more.php');

// What a case of the helper leaves; null when PHP cannot be started again or
// has no SQLite.
function site_keeper_gateway_test_run($case)
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '') || !extension_loaded('pdo_sqlite')) {
		return null;
	}

	$lines = array();
	@exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/site_keeper_gateway_run.php') . ' ' . escapeshellarg($case) . ' 2>&1', $lines);
	$parts = explode('@@RESULT@@', implode("\n", $lines), 2);
	$read = json_decode($parts[1] ?? '', true);
	pg_assert_true(is_array($read) && (trim($parts[0]) === ''), $case . ' answers cleanly: ' . implode("\n", $lines));

	if (is_array($read)) {
		pg_assert_same(7, $read['stood_in'], 'the parts of ai.php stood in for are the ones meant');
	}

	return is_array($read) ? $read : null;
}

const SITE_KEEPER_GATEWAY_TEST_MARK = 'X-Pinegrap-Actor: site-keeper';

function test_site_keeper_gateway_mark_on_its_own_job_alone()
{
	$read = site_keeper_gateway_test_run('marks');

	if ($read === null) {
		return;
	}

	$mark = array(SITE_KEEPER_GATEWAY_TEST_MARK);
	$none = array('');

	pg_assert_same($mark, $read['marks']['keeper'], 'a run of the keeper');
	pg_assert_same($mark, $read['marks']['run_now'], 'a run a person started: the job is still the keeper\'s');
	pg_assert_same($none, $read['marks']['person'], 'a person\'s chat');
	pg_assert_same($none, $read['marks']['guest'], 'a guest\'s');
	pg_assert_same($none, $read['marks']['on_card'], 'a person\'s question on the keeper\'s card');
	pg_assert_same($none, $read['marks']['other_job'], 'another flow\'s job');
	pg_assert_same($none, $read['marks']['keeper_no_job'], 'the keeper\'s number without a job');
	pg_assert_same($none, $read['marks']['keeper_others'], 'the keeper\'s number on another\'s job');
	pg_assert_same($none, $read['marks']['claims'], 'a request whose words say it is the keeper');
	pg_assert_false($read['after'], 'nothing is left of the mark');
}

function test_site_keeper_gateway_calls_made_within_a_step()
{
	$read = site_keeper_gateway_test_run('within');

	if ($read === null) {
		return;
	}

	// Another part's call (a workflow's box, a note), the run's own, GET
	// /models, the step's.
	pg_assert_same(array('', SITE_KEEPER_GATEWAY_TEST_MARK, '', SITE_KEEPER_GATEWAY_TEST_MARK), $read['marks'], 'in a step of the keeper');
	pg_assert_same(array('', '', '', ''), $read['person'], 'in a step of a person\'s request, whatever the caller names itself');
	pg_assert_same(array(SITE_KEEPER_GATEWAY_TEST_MARK, '', SITE_KEEPER_GATEWAY_TEST_MARK), $read['held'], 'under the day\'s hold only the run\'s own go out');
}

function test_site_keeper_gateway_mark_ends_when_a_step_throws()
{
	$read = site_keeper_gateway_test_run('thrown');

	if ($read === null) {
		return;
	}

	pg_assert_same('cut', $read['thrown']);
	pg_assert_false($read['mark'], 'the next call does not carry it');
}

function test_site_keeper_gateway_goes_on_while_the_day_is_spent()
{
	$read = site_keeper_gateway_test_run('spent');

	if ($read === null) {
		return;
	}

	pg_assert_same(array(1 => 'failed', 2 => 'failed', 3 => 'queued'), $read['refused'], 'everybody\'s waiting requests close, the keeper\'s stays');
	pg_assert_same(array(1 => 'failed', 2 => 'failed', 3 => 'answered', 4 => 'queued'), $read['went_on'], 'the keeper is answered, a person waits');
	pg_assert_same(array(SITE_KEEPER_GATEWAY_TEST_MARK), $read['marks'], 'one call, the keeper\'s');
	pg_assert_true($read['hold_stands'], 'its answer does not lift the hold of the others');
	pg_assert_true($read['error_stands'], 'nor the reason they read');
	pg_assert_same('Waiting for Pinegrap AI', $read['line_keeper']);
	pg_assert_contains('Waiting: Today\'s Pinegrap AI allowance is used up.', $read['line_person']);
	pg_assert_same('held', $read['last'], 'the extra allowance used up');
	pg_assert_same('answered', $read['end'][5], 'the last that fitted');
	pg_assert_same('queued', $read['end'][6], 'the next waits');
	pg_assert_same(array(), $read['end_marks'], 'without asking the gateway in vain');
}

function test_site_keeper_gateway_without_the_field_waits_with_the_others()
{
	$read = site_keeper_gateway_test_run('spent_no_extra');

	if ($read === null) {
		return;
	}

	pg_assert_same(array(1 => 'failed', 2 => 'failed', 3 => 'failed'), $read['refused'], 'every waiting request closes');
	pg_assert_same(array(), $read['marks'], 'nothing goes out');
	pg_assert_same(array(1 => 'failed', 2 => 'failed', 3 => 'failed', 4 => 'queued', 5 => 'queued', 6 => 'queued'), $read['end']);
}

function test_site_keeper_gateway_failed_call_waits_by_itself()
{
	$read = site_keeper_gateway_test_run('failed');

	if ($read === null) {
		return;
	}

	pg_assert_true($read['hold_stands'], 'the day\'s hold is not made shorter');
	pg_assert_same(array(), $read['asked_at_once'], 'a failed service is not asked at once');
	pg_assert_true(($read['waits'] > 50) && ($read['waits'] <= 60), 'a minute: ' . $read['waits']);
	pg_assert_same('answered', $read['end'][2], 'then it goes on');
}

function test_site_keeper_gateway_month_stops_the_keeper_too()
{
	$read = site_keeper_gateway_test_run('month');

	if ($read === null) {
		return;
	}

	pg_assert_same('This month\'s Pinegrap AI budget is used up.', $read['error']);
	pg_assert_true($read['held']);
	pg_assert_same('failed', $read['end'][3], 'the keeper\'s request');
	pg_assert_same('held', $read['status']);
	pg_assert_same(array(), $read['marks'], 'no call');
}

// ----------------------------------------------------------------------------
// The kept answer
// ----------------------------------------------------------------------------

function site_keeper_gateway_test_campaign($more = array())
{
	return array_merge(array('id' => 12, 'multiplier' => 2, 'applies_to' => 'all', 'starts_on' => '2027-01-01', 'ends_on' => '2027-01-31',
		'title' => array('tr' => 'Yeni yıl', 'en' => 'New year'), 'terms' => array('tr' => 'Günlük hak iki kat.', 'en' => 'Twice the day.')), $more);
}

function site_keeper_gateway_test_kept($ai)
{
	return pg_ai_quota_decode(json_encode(pg_ai_quota_from(array('ai' => $ai + array('enabled' => true, 'daily_tokens' => 100, 'used' => 5)), 9)));
}

function test_site_keeper_gateway_answer_kept_whole()
{
	$sent = array('base_daily_tokens' => 50, 'campaigns' => array(site_keeper_gateway_test_campaign(), site_keeper_gateway_test_campaign(array('applies_to' => 'site_keeper', 'ends_on' => null))),
		'site_keeper' => array('extra_tokens' => 1000, 'extra_used' => 10), 'searches_daily' => 0, 'searches_used' => 1, 'advisor_daily' => 2, 'advisor_used' => 3,
		'advisor_tokens' => 4, 'strong_daily_cents' => 5, 'strong_used_cents' => 6);
	$kept = site_keeper_gateway_test_kept($sent);

	foreach ($sent as $name => $value) {
		pg_assert_same($value, $kept[$name], $name . ', as sent');
	}

	pg_assert_same(100, $kept['limit'], 'today\'s allowance beside them');
	pg_assert_same(array(), array_diff(pg_ai_quota_more_names(), array_keys($sent)), 'no field is left unread here');
}

function test_site_keeper_gateway_answer_without_the_fields_as_before()
{
	pg_assert_same(array('enabled' => true, 'limit' => 100, 'used' => 5, 'resets_at' => 0, 'checked' => 9), site_keeper_gateway_test_kept(array()), 'an older gateway');
	pg_assert_same(array(), site_keeper_gateway_test_kept(array('campaigns' => array()))['campaigns'], 'no campaign now');
}

function test_site_keeper_gateway_odd_values_are_left_out()
{
	$plain = site_keeper_gateway_test_kept(array());

	foreach (array('12', -1, 1.5, null, true, array(3)) as $odd) {
		foreach (array_diff(pg_ai_quota_more_names(), array('campaigns', 'site_keeper')) as $name) {
			pg_assert_same($plain, site_keeper_gateway_test_kept(array($name => $odd)), $name . ' ' . json_encode($odd));
		}
	}

	foreach (array('yes', 5, array(), array('extra_tokens' => 0, 'extra_used' => 0), array('extra_tokens' => 9), array('extra_tokens' => '9', 'extra_used' => 0), array('extra_tokens' => 9, 'extra_used' => -1)) as $odd) {
		pg_assert_same($plain, site_keeper_gateway_test_kept(array('site_keeper' => $odd)), 'site_keeper ' . json_encode($odd));
	}

	pg_assert_same($plain, site_keeper_gateway_test_kept(array('campaigns' => 'none')), 'a list that is a word');

	foreach (array(array('applies_to' => 'everybody'), array('ends_on' => 'soon'), array('ends_on' => '2027-02-30'), array('ends_on' => 5), array('title' => 'New year'), array('title' => array('tr' => " \n", 'en' => array('x')))) as $odd) {
		pg_assert_same(array(), site_keeper_gateway_test_kept(array('campaigns' => array(site_keeper_gateway_test_campaign($odd), 'word', null)))['campaigns'], json_encode($odd));
	}
}

function test_site_keeper_gateway_campaign_texts_are_plain_and_bounded()
{
	$sent = site_keeper_gateway_test_campaign(array(
		'title' => array('tr' => str_repeat('ş', 200), 'en' => "<b>New</b>\n\tyear \u{202E}now\u{0007}"),
		'terms' => array('tr' => str_repeat('ğ', 700), 'en' => "\xC3\x28 broken"),
		'link'  => 'https://else.example',
	));
	$kept = pg_ai_campaign($sent);

	pg_assert_same(120, mb_strlen($kept['title']['tr']), 'a title');
	pg_assert_same(600, mb_strlen($kept['terms']['tr']), 'the terms');
	pg_assert_same('<b>New</b> year now', $kept['title']['en'], 'one line, its markup only letters');
	pg_assert_same('', $kept['terms']['en'], 'a text that is not UTF-8');
	pg_assert_false(isset($kept['link']), 'nothing else is kept');

	$many = array_fill(0, 50, site_keeper_gateway_test_campaign(array('title' => array('tr' => str_repeat('😀', 200), 'en' => str_repeat('😀', 200)), 'terms' => array('tr' => str_repeat('😀', 700), 'en' => str_repeat('😀', 700)))));
	$row = json_encode(site_keeper_gateway_test_kept(array('campaigns' => $many)));

	pg_assert_true(count(json_decode($row, true)['campaigns']) >= 1, 'the first are kept');
	pg_assert_true(strlen($row) < 65535, 'the row holds them: ' . strlen($row));
	pg_assert_same(10, count(site_keeper_gateway_test_kept(array('campaigns' => array_fill(0, 50, site_keeper_gateway_test_campaign())))['campaigns']), 'ten at most');
}

function test_site_keeper_gateway_every_caller_is_known()
{
	// A new place that calls the gateway decides whether it is the run's own.
	$own = array();

	foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR . '/includes', FilesystemIterator::SKIP_DOTS)) as $file) {
		if (($file->getExtension() === 'php') && (strpos((string) file_get_contents($file->getPathname()), "'own_run' => true") !== false)) {
			$own[] = $file->getFilename();
		}
	}

	pg_assert_same(array('site_keeper_news_read.php'), $own, 'the callers that name their call the run\'s own');
}

function test_site_keeper_gateway_the_extra_lasts_until_its_own_refusal()
{
	$run = function ($left, $hold, $kept, $keeper = true) {
		$script = "define('PG_FUNCTIONS_DIR', \$pg_dir);\n" . '$case = json_decode(' . var_export(json_encode(array($left, $hold, $kept, $keeper)), true) . ', true);' . <<<'PHP'

function pg_ai_quota() { return array('enabled' => true, 'limit' => 1000, 'used' => 1000, 'resets_at' => time() + 3600) + (($GLOBALS['case'][0] === null) ? array() : array('site_keeper' => array('extra_tokens' => 500, 'extra_used' => 500 - $GLOBALS['case'][0]))); }
function ws_ai_config($fresh = false) { return array('hold_until' => $GLOBALS['hold']); }
function pg_config_text($name) { return json_encode(array('until' => $GLOBALS['hold'], 'extra' => $GLOBALS['case'][2])); }
function ws_assist_site_ai_spent() { return false; }
$hold = $case[1] ? time() + 600 : 0;
PHP;
		$script .= "\n" . pg_test_function_source('ws_assist_tokens_spent') . "\n" . pg_test_function_source('ws_assist_made_day_spent')
			. "\necho json_encode(array(ws_assist_made_day_spent('ai', \$case[3])));";

		return pg_test_php_run($script);
	};

	pg_assert_same(array(true), $run(null, false, 0), 'without the allowance the day is the end');
	pg_assert_same(array(false), $run(300, false, 0), 'the extra goes on');
	pg_assert_same(array(false), $run(300, true, 0), 'also while everybody waits');
	pg_assert_same(array(true), $run(300, true, 300), 'what was left was too little for its call');
	pg_assert_same(array(true), $run(0, false, 0), 'the extra is used up');
	pg_assert_same(array(true), $run(300, false, 0, false), 'a job of somebody else stops at the day');
}
