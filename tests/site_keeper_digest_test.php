<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the daily digest the Site keeper writes (site_keeper_digest.php,
 * site_keeper_digest_job.php): which subjects its permission covers and how
 * the others are named, what a channel is told of the keeper's own work and
 * that a reader from outside is told none of it, and which of the keeper and
 * the site writes today's.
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

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_digest_job.php');
require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards/ai.php');
require_once(__DIR__ . '/helpers/source_reader.php');

function site_keeper_digest_test_duty($more = array())
{
	return $more + array('key' => 'dd', 'ready' => 'daily_digest', 'can' => true, 'assistant' => 'ai',
		'wakes' => array(array('type' => 'at', 'repeat' => 'daily', 'every' => 1, 'time' => '08:00')));
}

function site_keeper_digest_test_at($clock, $day = '2026-11-04')
{
	return (int) strtotime($day . ' ' . $clock);
}

function site_keeper_digest_test_state($clock, $more = array(), $duty = array())
{
	return ws_keeper_digest_state(site_keeper_digest_test_duty($duty), $more + array('acts' => true, 'allowed_at' => 1, 'job' => ''), site_keeper_digest_test_at($clock));
}

// A subject the permission does not cover is not on the sheet, and is named.
function test_site_keeper_digest_covers_what_the_permission_names()
{
	$all = array_keys(ws_digest_topics());
	$cover = ws_keeper_digest_cover($all, array('order', 'task', 'form', 'product', 'offer', 'page'), true);

	pg_assert_same(array('orders', 'tasks', 'stock', 'figures'), $cover['topics']);
	pg_assert_same(array(lang('E-mail'), lang('Waiting for approval'), lang('Flows that failed')), $cover['left'], 'nothing in a permission covers these');

	$none = ws_keeper_digest_cover($all, array(), true);
	pg_assert_same(array(), $none['topics']);
	pg_assert_same(array_values(array_column(ws_digest_topics(), 'label')), $none['left'], 'every subject by its name in the setting');

	$some = ws_keeper_digest_cover(array('tasks', 'stock'), array('form', 'product'), true);
	pg_assert_same(array('tasks', 'stock'), $some['topics']);
	pg_assert_same(array(lang('Tasks'), lang('Campaigns')), $some['left'], 'half a subject is named by the half that is left out');
}

function test_site_keeper_digest_names_no_subject_nobody_chose()
{
	$cover = ws_keeper_digest_cover(array('orders'), array('product', 'page'), true);
	pg_assert_same(array(), $cover['topics']);
	pg_assert_same(array(lang('Orders')), $cover['left']);

	$cover = ws_keeper_digest_cover(array('orders', 'stock', 'figures'), array('page'), false);
	pg_assert_same(array('figures'), $cover['topics']);
	pg_assert_same(array(), $cover['left'], 'a site with no shop has no orders to leave out');

	pg_assert_same('', ws_keeper_digest_left_line(array()));
	pg_assert_contains(lang('Orders') . ', ' . lang('E-mail'), ws_keeper_digest_left_line(array(lang('Orders'), lang('E-mail'))));
}

// The sheet's own gatherers ask what the duty may read, not what the
// keeper's role would give.
function test_site_keeper_digest_sheet_asks_the_duty()
{
	$asker = array('id' => 9, 'role' => 2, 'forms' => true, 'ecommerce' => true, 'sheet_types' => array('product' => true));

	pg_assert_same(array('product' => true), ws_digest_sheet_readable($asker, 'ai'));
	pg_assert_false(ws_digest_sheet_forms_readable($asker), 'forms are not in the duty');
	pg_assert_false(ws_digest_sheet_tasks_readable($asker, 4), 'nor are tasks');
	pg_assert_true(ws_digest_sheet_forms_readable(array('sheet_types' => array('form' => true)) + $asker));
}

function test_site_keeper_digest_drops_a_record_it_may_never_touch()
{
	$rows = array(
		ws_digest_sheet_row('waiting', 'orders', 'one', '<#order:12>'),
		ws_digest_sheet_row('waiting', 'orders', 'two', '<#order:13>'),
		ws_digest_sheet_row('changed', 'figures', 'visits'),
	);
	$kept = ws_keeper_digest_rows($rows, function ($type, $id) {
		return ($type === 'order') && ($id === 12);
	});

	pg_assert_same(array('two', 'visits'), array_column($kept, 'facts'));
}

function site_keeper_digest_test_jobs()
{
	$job = function ($key, $more) {
		return $more + array('node_id' => 'd_' . $key, 'channel_id' => 7, 'message_id' => 0, 'applied' => 0, 'outcome' => 'nothing', 'status' => 'done', 'refused' => 0, 'waits' => 0);
	};

	// The newest first.
	return array(
		$job('aa', array('message_id' => 30, 'applied' => 3, 'outcome' => 'changed')),
		$job('bb', array('message_id' => 29, 'outcome' => 'failed', 'status' => 'failed')),
		$job('aa', array('message_id' => 28, 'applied' => 1, 'refused' => 4)),
		$job('cc', array('message_id' => 27, 'status' => 'waiting', 'outcome' => '', 'waits' => 2)),
		$job('dd', array('message_id' => 26, 'outcome' => 'failed')),
		$job('gone', array('message_id' => 25, 'applied' => 1)),
		$job('ee', array('message_id' => 24)),
	);
}

function test_site_keeper_digest_part_is_names_with_the_reason_behind_a_link()
{
	$names = array('aa' => "Mend [the]\npages", 'bb' => 'Watch the site', 'cc' => 'Catalogue', 'dd' => 'Daily digest', 'ee' => 'Quiet one');
	$part = ws_keeper_digest_part(site_keeper_digest_test_jobs(), $names, 'dd');

	pg_assert_same(array('aa'), array_keys($part['did']));
	pg_assert_same(30, $part['did']['aa']['message'], 'the newest run that did it');
	pg_assert_same(array('bb', 'aa'), array_keys($part['not']));
	pg_assert_same(28, $part['not']['aa']['message'], 'the run that was refused, not the newest');
	pg_assert_same(array('cc'), array_keys($part['waits']));

	$lines = ws_keeper_digest_part_lines($part, '/pinegrap/', false);
	$text = implode("\n", $lines);
	pg_assert_same(3, count($lines), 'a line for each: did, did not do, waits');
	pg_assert_contains('[Watch the site](/pinegrap/workspace.php?channel=7&message=29)', $text);
	pg_assert_contains('[Mend the pages](/pinegrap/workspace.php?channel=7&message=30)', $text, 'a name breaks neither its link nor its line');

	$stuck = ws_keeper_digest_part_lines($part, '/pinegrap/', false, array('bb' => 'It was cut.', 'cc' => 'It was cut too.'));
	pg_assert_same(4, count($stuck), 'and one for a duty that does not move on, where it could not finish');
	pg_assert_same('Watch the site: It was cut.', $stuck[2]);

	foreach (array('Daily digest', 'Quiet one', 'gone', 'failed') as $word) {
		pg_assert_false(strpos($text, $word) !== false, $word . ' is not told in the channel');
	}

	pg_assert_same(0, preg_match('/\d/', (string) preg_replace('/\([^)]*\)/', '', $text)), 'needs, never counts');
}

function test_site_keeper_digest_part_is_gone_for_a_reader_from_outside()
{
	$part = ws_keeper_digest_part(site_keeper_digest_test_jobs(), array('aa' => 'Mend the pages', 'bb' => 'Watch the site', 'cc' => 'Catalogue'), 'dd');

	pg_assert_true(count(ws_keeper_digest_part_lines($part, '/pinegrap/', false)) > 0);
	pg_assert_same(array(), ws_keeper_digest_part_lines($part, '/pinegrap/', true), 'a guest in the channel: the whole part is left out');
	pg_assert_contains('ws_change_channel_outsider(', pg_test_function_source('ws_keeper_digest_tail'), 'asked as the digest is posted');
}

function test_site_keeper_digest_holds_the_day_until_an_hour_after_its_time()
{
	pg_assert_same('holds', site_keeper_digest_test_state('00:10'));
	pg_assert_same('holds', site_keeper_digest_test_state('08:59'));
	pg_assert_same('missed', site_keeper_digest_test_state('09:00'), 'none came: the site writes it');
	pg_assert_same('holds', site_keeper_digest_test_state('08:20', array('job' => 'running')));
	pg_assert_same('missed', site_keeper_digest_test_state('08:20', array('job' => 'failed')), 'a run that failed holds nothing');
	pg_assert_same('missed', site_keeper_digest_test_state('08:20', array('job' => 'done')), 'nor one that ended without a digest');

	$late = array('wakes' => array(array('type' => 'at', 'repeat' => 'daily', 'every' => 1, 'time' => '23:30')));
	pg_assert_same('holds', site_keeper_digest_test_state('23:40', array(), $late));
	pg_assert_same('missed', site_keeper_digest_test_state('23:46', array(), $late), 'the day still has room for the site\'s own');
}

function test_site_keeper_digest_day_it_does_not_wake_is_the_sites()
{
	$weekly = array('wakes' => array(array('type' => 'at', 'repeat' => 'weekly', 'every' => 1, 'time' => '08:00', 'days' => array(3))));
	pg_assert_same('holds', site_keeper_digest_test_state('07:00', array(), $weekly), 'a Wednesday');
	pg_assert_same('missed', ws_keeper_digest_state(site_keeper_digest_test_duty($weekly), array('acts' => true, 'allowed_at' => 1, 'job' => ''), site_keeper_digest_test_at('07:00', '2026-11-05')));

	$workdays = array('wakes' => array(array('type' => 'at', 'repeat' => 'workdays', 'every' => 1, 'time' => '08:00')));
	pg_assert_same('missed', ws_keeper_digest_state(site_keeper_digest_test_duty($workdays), array('acts' => true, 'allowed_at' => 1, 'job' => ''), site_keeper_digest_test_at('07:00', '2026-11-07')), 'a Saturday');

	foreach (array(array(array('type' => 'event', 'event' => 'order.created')), array(array('type' => 'at', 'repeat' => 'daily', 'every' => 2, 'time' => '08:00')), array()) as $wakes) {
		pg_assert_same('missed', site_keeper_digest_test_state('07:00', array(), array('wakes' => $wakes)), 'not every day is held by it');
	}
}

function test_site_keeper_digest_of_a_paused_or_new_keeper()
{
	pg_assert_same('missed', site_keeper_digest_test_state('07:00', array('acts' => false)), 'paused: the site writes and says so');
	pg_assert_same('none', site_keeper_digest_test_state('10:00', array('allowed_at' => site_keeper_digest_test_at('09:30'))), 'allowed after today\'s time: nothing was missed');
	pg_assert_same('holds', site_keeper_digest_test_state('07:30', array('allowed_at' => site_keeper_digest_test_at('07:00'))), 'allowed before it');
	pg_assert_same('none', ws_keeper_digest_state(null, array('acts' => true, 'allowed_at' => 1, 'job' => ''), site_keeper_digest_test_at('10:00')), 'no such duty');
	pg_assert_same(null, ws_keeper_ready_duty(array('assistant' => 'ai', 'duties' => array(site_keeper_digest_test_duty(array('can' => false)), site_keeper_digest_test_duty(array('ready' => '')))), 'daily_digest'));
	pg_assert_same('dd', ws_keeper_ready_duty(array('assistant' => 'ai', 'duties' => array(site_keeper_digest_test_duty())), 'daily_digest')['key']);
	pg_assert_same(null, ws_keeper_ready_duty(array('assistant' => 'claude', 'duties' => array(site_keeper_digest_test_duty())), 'daily_digest'), 'an outside assistant is handed no sheet');
}

// One digest a day: both writers of the site ask, and the keeper's looks
// for today's under the same lock.
function test_site_keeper_digest_is_the_days_only_one()
{
	pg_assert_contains('ws_keeper_digest_holds(', pg_test_function_source('ws_digest_ai_wanted'));
	pg_assert_contains('ws_keeper_digest_holds(', pg_test_function_source('ws_claude_summary_wanted'));
	pg_assert_contains('ws_keeper_digest_missed_said(', pg_test_function_source('ws_digest_ai_deliver'));

	$post = pg_test_function_source('ws_keeper_digest_post');
	$look = strpos($post, 'ws_keeper_digest_written(');
	pg_assert_contains('ws_digest_queue_once($post)', $post, 'the look and the message are one step under the lock');
	pg_assert_true(($look !== false) && (strpos($post, 'ws_message_send(') > $look), 'the look, then the message');
}

// A job begun before midnight and answered after it writes the old day's
// digest: the new day still gets its own.
function test_site_keeper_digest_answered_after_midnight_is_the_old_days()
{
	$job = array('id' => 1, 'created_at' => site_keeper_digest_test_at('23:50', '2026-12-31'));
	$after = ws_keeper_digest_moment($job, site_keeper_digest_test_at('00:02', '2027-01-01'));
	pg_assert_same('2026-12-31 23:59:59', date('Y-m-d H:i:s', $after));

	$same = site_keeper_digest_test_at('23:58', '2026-12-31');
	pg_assert_same($same, ws_keeper_digest_moment($job, $same), 'on its own day: now');
	pg_assert_same($same, ws_keeper_digest_moment(array('id' => 1), $same), 'a job with no time: now');

	pg_assert_contains('ws_keeper_digest_moment($job, $now)', pg_test_function_source('ws_keeper_digest_answered'));
	$ends = pg_test_function_source('ws_keeper_digest_ends');
	pg_assert_contains('ws_keeper_digest_written($day)', $ends);
	pg_assert_contains('ws_digest_sheet_mark_quiet($day)', $ends, 'the new day is not marked quiet for the old one');
}

// The setting's row and the dashboard name who writes it now.
function test_site_keeper_digest_is_named_on_the_setting_and_the_dashboard()
{
	$digest = array('on' => true, 'writer' => 'ai', 'hour' => 9, 'channel_id' => 4, 'topics' => array());
	$keeper = array('state' => 'holds', 'when' => '08:00', 'before' => true, 'avatar' => 's.svg');
	$fold = ws_digest_fold($digest, false, 'general', '', $keeper);

	pg_assert_contains(lang('Written by the Site keeper'), $fold['line']);
	pg_assert_contains('08:00', $fold['line']);
	pg_assert_false($fold['attention'], 'the writer that stands in is not what is missing');
	pg_assert_true(ws_digest_fold($digest, true, '', '', $keeper)['attention'], 'a digest still needs its channel');

	$facts = array('digest' => $digest, 'reads' => true, 'writer' => 'Pinegrap AI', 'ready' => false, 'now_hour' => 7, 'settings_url' => '');
	$card = pg_dashboard_v2_ai_digest_data($facts + array('keeper' => $keeper));
	pg_assert_same('waiting', $card['state']);
	pg_assert_same('08:00 · ' . lang('Site keeper'), $card['meta']);
	pg_assert_contains('08:00', $card['text']);
	pg_assert_same('s.svg', $card['avatar'], 'its own face beside its name');
	pg_assert_same(lang('Today\'s digest is being written.'), pg_dashboard_v2_ai_digest_data($facts + array('keeper' => array('before' => false) + $keeper))['text']);
	pg_assert_same('failed', pg_dashboard_v2_ai_digest_data($facts)['state'], 'with no keeper the setting\'s writer is what counts');
}

// The job's card stands in another channel: it does not repeat the digest,
// which may name a task of the digest's own.
function test_site_keeper_digest_card_does_not_repeat_it()
{
	$source = pg_test_function_source('ws_keeper_digest_answered');
	pg_assert_contains('UPDATE ws_assist_jobs SET summary', $source);
	pg_assert_contains('ws_keeper_digest_answered(', pg_test_function_source('ws_assist_answered'));
}

// The dashboard's card and the digest's ticks load nothing of the keeper
// themselves: asking whose digest it is brings along all that reads it.
function test_site_keeper_digest_brings_what_reads_the_permission()
{
	$code = '$dir = ' . var_export(PG_FUNCTIONS_DIR, true) . '; define("PG_FUNCTIONS_DIR", $dir);'
		. 'function pg_schema_has() { return false; } function db_value() { return ""; } function lang($t) { return $t; }'
		. 'require $dir . "/includes/workspace/site_keeper_digest.php";'
		. 'try { ws_keeper_digest_today(time()); } catch (Throwable $e) {}'
		. 'echo json_encode(array_map("function_exists", array("ws_site_keeper", "ws_site_keeper_acts", "ws_keeper_permission", "ws_keeper_plan", "ws_site_keeper_duty_node", "ws_site_keeper_duty_start")));';
	$said = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($code) . ' 2>&1');

	pg_assert_same(array(true, true, true, true, true, true), json_decode($said, true), $said);
}
