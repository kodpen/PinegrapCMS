<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what a duty of the Site keeper puts on the site by itself
 * (includes/workspace/site_keeper_publish.php): what counts as a publication,
 * how many a day, the quiet hours, and the pause after one is taken back.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/agent_tiers.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_card.php');
require_once(__DIR__ . '/helpers/source_reader.php');

foreach (array('publish', 'plan', 'permission', 'allowance', 'apply', 'report', 'tell', 'second', 'held', 'look_after') as $_site_keeper_publish_file) {
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_' . $_site_keeper_publish_file . '.php');
}

function test_site_keeper_publish_what_is_a_publication()
{
	pg_assert_same(true, ws_keeper_publication('form', 'update', array('complete' => true)));
	pg_assert_same(true, ws_keeper_publication('form', 'update', array('answers' => array(), 'complete' => 1)));
	pg_assert_same(true, ws_keeper_publication('form', 'update', array('complete' => 'yes')), 'a value the site may read as on');
	pg_assert_same(true, ws_keeper_publication('record_new', 'create', array('complete' => 'true')));
	pg_assert_same(true, ws_keeper_publication('page_publish', 'update', array()));

	foreach (array(false, 0, '0', '', 'false', null) as $off) {
		pg_assert_same(false, ws_keeper_publication('form', 'update', array('complete' => $off)));
	}

	pg_assert_same(false, ws_keeper_publication('form', 'update', array('answers' => array('complete' => true))));
	pg_assert_same(false, ws_keeper_publication('form', 'delete', array('complete' => true)));
	pg_assert_same(false, ws_keeper_publication('product', 'update', array('complete' => true)));

	$change = array('record_type' => 'form', 'action' => 'update');
	pg_assert_same(true, ws_keeper_change_publishes(array('fields' => '[{"name":"complete","from":false,"to":true}]') + $change));
	pg_assert_same(false, ws_keeper_change_publishes(array('fields' => '[{"name":"complete","from":true,"to":false}]') + $change));
	pg_assert_same(false, ws_keeper_change_publishes(array('fields' => 'x') + $change));
	pg_assert_same(false, ws_keeper_change_publishes(array('fields' => null) + $change));
}

function test_site_keeper_publish_what_goes_out_silently()
{
	$mark = json_encode(array('keeper' => array('duty' => 'd_blog', 'job' => 7)));
	eval('namespace PgKeeperSilentTest; ' . pg_test_function_source('ws_keeper_publishes_silently') . '
		function ws_keeper_own_entries($id) { return ($id === 5) ? array(array("status" => "applied", "requested_by" => PG_SITE_KEEPER_ID, "decided_at" => 1000, "snapshot" => \'' . $mark . '\')) : array(); }');
	pg_assert_same(true, \PgKeeperSilentTest\ws_keeper_publishes_silently(PG_SITE_KEEPER_ID, 5), 'the keeper, a record it made');
	pg_assert_same(false, \PgKeeperSilentTest\ws_keeper_publishes_silently(PG_SITE_KEEPER_ID, 6), 'a visitor\'s');
	pg_assert_same(false, \PgKeeperSilentTest\ws_keeper_publishes_silently(12, 5), 'a person');
}

// A page's publication is asked while its making is still being written: the
// journal names no page for it yet, and the job is read anew.
function test_site_keeper_publish_a_page_right_after_it_was_made()
{
	eval('namespace PgKeeperPageLiveTest; ' . pg_test_function_source('ws_assist_pn_own_draft') . pg_test_function_source('ws_assist_pn_making') . pg_test_function_source('ws_keeper_second_made')
		. pg_test_function_source('ws_keeper_publishes_page') . pg_test_function_source('ws_keeper_publish_after_words') . '
		function db_value($sql) { return 0; }
		function db_item($sql) { return (strpos($sql, "id = \'21\'") !== false) ? array("id" => 21, "fields" => \'[{"name":"publish","to":true}]\') : null; }
		function ws_assist_job_settings($job) { return array("publish" => $job["may"] ?? true); }
		function ws_outside_words_read($job) { return !empty($job["words"]); }');
	$job = array('id' => 4);
	$change = array('record_type' => 'page_publish', 'record_id' => 9);

	pg_assert_same(false, \PgKeeperPageLiveTest\ws_keeper_publishes_page($job, $change), 'a page nobody made');
	\PgKeeperPageLiveTest\ws_assist_pn_making(array('job' => 4, 'page' => 9, 'change' => 21));
	pg_assert_same(true, \PgKeeperPageLiveTest\ws_keeper_publishes_page($job, $change), 'its own, being made');
	pg_assert_same(21, \PgKeeperPageLiveTest\ws_keeper_second_made($job, $change), 'the check saw it with its making');
	pg_assert_same(0, \PgKeeperPageLiveTest\ws_keeper_second_made($job, array('record_type' => 'page_text') + $change), 'and nothing else');
	pg_assert_same(false, \PgKeeperPageLiveTest\ws_keeper_publishes_page(array('id' => 5), $change), 'another job');
	pg_assert_same(false, \PgKeeperPageLiveTest\ws_keeper_publishes_page($job, array('record_id' => 8) + $change), 'another page');
	pg_assert_same(false, \PgKeeperPageLiveTest\ws_keeper_publish_after_words($job, $change));
	pg_assert_same(true, \PgKeeperPageLiveTest\ws_keeper_publish_after_words(array('words' => true) + $job, $change), 'the words are the reason, not the permission');
	pg_assert_same(false, \PgKeeperPageLiveTest\ws_keeper_publish_after_words(array('words' => true, 'may' => false) + $job, $change), 'which does not hold it here');
	\PgKeeperPageLiveTest\ws_assist_pn_making(array());
	pg_assert_same(false, \PgKeeperPageLiveTest\ws_keeper_publishes_page($job, $change), 'over');
}

// A draft lies in the drafts' folder, which no permission names: its
// publication is inside where the folder it goes to is.
function test_site_keeper_publish_a_page_into_the_named_folder()
{
	eval('namespace PgKeeperFolderTest; ' . pg_test_function_source('ws_assist_scope_reaches') . '
		function db_value($sql) { return (strpos($sql, "page_id = \'9\'") !== false) ? 99 : 7; }
		function pg_page_judged_folder($id, $folder) { return ($folder === 99) ? 5 : $folder; }
		function ws_assist_folder_tree($id) { return array($id, $id + 1); }');
	$scope = function ($folder) {
		return array('page_new' => array('folder' => $folder), 'page_info' => array('folder' => $folder));
	};

	pg_assert_same(true, \PgKeeperFolderTest\ws_assist_scope_reaches($scope(5), 'page_publish', 'update', 9), 'it goes into the folder');
	pg_assert_same(true, \PgKeeperFolderTest\ws_assist_scope_reaches($scope(4), 'page_publish', 'update', 9), 'or one below it');
	pg_assert_same(false, \PgKeeperFolderTest\ws_assist_scope_reaches($scope(6), 'page_publish', 'update', 9), 'and not elsewhere');
	pg_assert_same(false, \PgKeeperFolderTest\ws_assist_scope_reaches($scope(5), 'page_publish', 'update', 10), 'a page of another folder');
}

function test_site_keeper_publish_the_day_and_the_quiet_hours()
{
	$duty = ws_keeper_duty(array('key' => 'blog'));
	pg_assert_same(1, $duty['publish_day']);
	pg_assert_same('', ws_keeper_publish_why($duty, 0, 0));
	pg_assert_same('day', ws_keeper_publish_why($duty, 1, 0));
	pg_assert_same('quiet', ws_keeper_publish_why($duty, 0, 5000));

	$news = ws_keeper_duty(array('key' => 'news', 'publish_day' => 3));
	pg_assert_same('', ws_keeper_publish_why($news, 2, 0));
	pg_assert_same('day', ws_keeper_publish_why($news, 3, 0));

	pg_assert_same('', ws_keeper_publish_why(ws_keeper_duty(array('publish_day' => 500)), 499, 0), 'no ceiling');
	pg_assert_same(1, ws_keeper_duty(array('publish_day' => -4))['publish_day']);

	foreach (array('quiet', 'day') as $why) {
		pg_assert_true(ws_keeper_why_said($why) !== '');
	}
}

// The assistant that writes a plan cannot raise what a person chose.
function test_site_keeper_publish_a_persons_choice()
{
	$plan = function ($more) {
		return ws_keeper_plan(array('v' => WS_KEEPER_PLAN_VERSION, 'duties' => array($more + array('key' => 'blog', 'can' => true, 'text' => 'Write.'))));
	};
	$own = $plan(array('publish_day' => 3));
	$asked = ws_keeper_plan_over($own, $plan(array('publish_day' => 20, 'text' => 'Write more.')))['duties'][0];
	pg_assert_same(array(3, 'Write more.'), array($asked['publish_day'], $asked['text']));

	$new = ws_keeper_plan_over(null, $own)['duties'][0];
	pg_assert_same(1, $new['publish_day']);
}

function test_site_keeper_publish_what_paused_a_duty()
{
	$stops = array('failed' => array(), 'paused' => array('a' => 5, 'b' => 5, 'c' => 5), 'by' => array('a' => 12), 'undone' => array('b' => 77));
	pg_assert_same(array('person', 'undone', 'failed', ''), array_map(function ($key) use ($stops) {
		return ws_keeper_paused_by($stops, $key);
	}, array('a', 'b', 'c', 'd')));
	pg_assert_same(3, count(array_unique(array_map('ws_keeper_paused_said', array('person', 'undone', 'failed')))));
	pg_assert_same('', ws_keeper_paused_said(''));
}

// Completing a record writes to people and has no Undo; a post the keeper published by itself has one press.
function test_site_keeper_publish_one_press_takes_it_back()
{
	$change = array('id' => 5, 'record_type' => 'form', 'action' => 'update', 'record_id' => 9, 'requested_by' => (string) PG_SITE_KEEPER_ID, 'applied_by_kind' => 'assist', 'assist_job_id' => '7',
		'status' => 'applied', 'decided_at' => '1000', 'fields' => '[{"name":"complete","from":false,"to":true}]');
	pg_assert_same(array('action' => 'update', 'fields' => array(array('name' => 'complete', 'from' => true, 'to' => false))), ws_agent_undo_reverse($change));
	pg_assert_same(true, ws_agent_undo_open($change, 1000), 'the card offers it');

	// What its publication filled, so that the page shows it, belongs to it.
	$with = function ($from, $to, $filled) {
		return array('fields' => (string) json_encode(array(array('name' => 'complete', 'from' => false, 'to' => true), array('name' => 'answers', 'from' => $from, 'to' => $to) + (($filled === null) ? array() : array('filled' => $filled)))));
	};
	$was = array('title' => 'Spring', 'status' => 'Waits', 'publish_date' => '');
	$set = array('status' => 'Live', 'publish_date' => '2026-12-28 07:42') + $was;
	$both = array('status', 'publish_date');
	pg_assert_same(ws_agent_undo_reverse($change), ws_agent_undo_reverse($with($was, $set, $both) + $change), 'it comes off the site, whatever became of its date');
	pg_assert_true(ws_keeper_publication_own($with($was, $set, array('publish_date', 'status')) + $change), 'in any order');

	foreach (array(
		'its text too'            => $with($was, array('title' => 'Summer') + $set, $both),
		'a field it did not have' => $with($was, $set + array('body' => 'x'), $both),
		'a field that went'       => $with($was + array('body' => 'x'), $set, $both),
		'no word of what filled it' => $with($was, $set, null),
		'nothing filled'          => $with($was, $was, array()),
		'filled, not written'     => $with($was, array('publish_date' => '') + $set, $both),
		'no list'                 => $with($was, $set, 'status'),
		'no answers'              => $with(null, $set, $both),
		'a third field'           => array('fields' => str_replace('"name":"answers"', '"name":"files"', $with($was, $set, $both)['fields'])),
	) as $why => $more) {
		pg_assert_same(null, ws_agent_undo_reverse($more + $change), $why);
	}

	foreach (array(
		'a person\'s'                 => array('requested_by' => '12'),
		'a person applied it'         => array('applied_by_kind' => 'user'),
		'no run\'s'                   => array('assist_job_id' => '0'),
		'its words changed with it'   => array('fields' => '[{"name":"complete","from":false,"to":true},{"name":"answers","from":{},"to":{}}]'),
		'taken off the site'          => array('fields' => '[{"name":"complete","from":true,"to":false}]'),
	) as $why => $more) {
		pg_assert_same(null, ws_agent_undo_reverse($more + $change), $why);
	}

	$said = pg_test_function_source('ws_agent_undo_said');
	pg_assert_true((strpos($said, 'ws_keeper_lesson(') !== false) && (strpos($said, 'ws_keeper_publication_undone($change, time())') !== false), 'the press leaves its lesson and pauses the duty');
}

// What a publication filled in for its page stays on the draft: a date somebody corrected since does not hold the post on the site.
function test_site_keeper_publish_taken_back_keeps_the_status_and_the_date()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/answer_fields.php');
	$laid = ws_publish_lay(array(array('name' => 'complete', 'from' => false, 'to' => true)), array('title' => 'Spring', 'status' => 'Waits', 'publish_date' => ''),
		array('live' => array('status' => 'Live'), 'dates' => array('publish_date' => 'date and time')), 1798443720, 'UTC');
	pg_assert_same(array('status', 'publish_date'), array_keys($laid['set']));

	$change = array('id' => 5, 'record_type' => 'form', 'action' => 'update', 'record_id' => 9, 'requested_by' => (string) PG_SITE_KEEPER_ID, 'applied_by_kind' => 'assist', 'assist_job_id' => '7',
		'status' => 'applied', 'decided_at' => '1000', 'fields' => (string) json_encode($laid['fields']));
	pg_assert_same(array('action' => 'update', 'fields' => array(array('name' => 'complete', 'from' => true, 'to' => false))), ws_agent_undo_reverse($change));
}

/** ws_keeper_own_told() of a publication, with the run and the duty answered. */
function site_keeper_publish_test_told($outside, $report, $change = array(), $state = 'fine')
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_look_after.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_changed_told.php');

	if (!function_exists('PgKeeperPublishTold\ws_keeper_own_told')) {
		eval('namespace PgKeeperPublishTold; class S { public static $outside; public static $report; } ' . implode('', array_map('pg_test_function_source', array('ws_keeper_own_told', 'ws_keeper_own_at_once'))) . '
			function ws_outside_words_read($job) { return S::$outside; }
			function ws_keeper_job_duty($job) { return array("report" => S::$report); }
			function ws_keeper_tell_duty($key, $matter, $now) { return array($key, $matter); }');
	}

	\PgKeeperPublishTold\S::$outside = $outside;
	\PgKeeperPublishTold\S::$report = $report;

	return \PgKeeperPublishTold\ws_keeper_own_told(array('node_id' => 'd_blog'), array('saw' => array_values(ws_keeper_looks_told(array(1 => $change + array('state' => $state, 'type' => 'form', 'record' => '9'))))), 1000);
}

// An article written from the web is told at once whatever the summary says.
function test_site_keeper_publish_told_at_once_after_the_web()
{
	$mail = array('blog', array('saw' => array(array('code' => 'article_live', 'type' => 'post', 'id' => 9))));

	foreach (array('summary', 'at_once', 'daily', 'weekly', 'none', '', null) as $report) {
		pg_assert_same($mail, site_keeper_publish_test_told(true, $report), 'after the web: ' . var_export($report, true));
	}

	pg_assert_same($mail, site_keeper_publish_test_told(false, 'at_once'));
	pg_assert_same(array('sent' => false, 'why' => 'summary'), site_keeper_publish_test_told(false, 'summary'));
	pg_assert_same(array('code' => 'article_back', 'type' => 'page', 'id' => 4), site_keeper_publish_test_told(true, 'summary', array('type' => 'page_publish', 'record' => '4'), 'back')[1]['saw'][0]);

	$codes = ws_keeper_report_codes()['saw'];

	foreach (array('live', 'back', 'left', 'unseen') as $state) {
		pg_assert_true(isset($codes['article_' . $state]) && in_array('article_' . $state, ws_keeper_report_own(), true), 'the site says it, never the run: ' . $state);
	}
}

// The quiet hours hold a draft's publication, as they hold a page's; an ordinary change of a record goes on.
function test_site_keeper_publish_is_held_in_the_quiet_hours()
{
	$act = function ($type, $fields, $action = 'update') {
		return ws_keeper_held_act(array('record_type' => $type, 'action' => $action, 'fields' => json_encode($fields)));
	};

	pg_assert_same('publish', $act('form', array(array('name' => 'complete', 'from' => false, 'to' => true))));
	pg_assert_same('publish', $act('page_publish', array()));
	pg_assert_same('', $act('form', array(array('name' => 'complete', 'from' => true, 'to' => false))), 'taken off the site');
	pg_assert_same('', $act('form', array(array('name' => 'answers', 'from' => null, 'to' => array('title' => 'x')))));
}

// A job's new record is a draft in whatever collection it is made: one writer, never complete, and no field that says so.
function test_site_keeper_publish_a_new_record_is_a_draft()
{
	$write = pg_test_function_source('ws_change_write_record_new');
	pg_assert_same(1, substr_count($write, 'pg_rec_new_write('));
	pg_assert_true(strpos($write, 'pg_rec_new_write($user, $got[\'form\'], $got[\'fields\'], $prepared, false, \'workspace\'') !== false, 'complete is false');

	$kind = ws_change_types()['record_new'];
	pg_assert_same(false, isset($kind['fields']['complete']) || isset($kind['create']['complete']) || isset($kind['job']['complete']));
	pg_assert_same('', ws_keeper_held_act(array('record_type' => 'record_new', 'action' => 'create', 'fields' => '[]')), 'so the quiet hours do not hold it');
}

// The second check reads the article, not that it is complete.
function test_site_keeper_publish_the_second_check_reads_the_article()
{
	$rows = array(array('name' => 'title', 'data' => 'Paper'), array('name' => 'details', 'data' => '<p>Words</p>'), array('name' => 'summary', 'data' => ' '), array('name' => 'tags', 'data' => 'a'), array('name' => 'tags', 'data' => 'b'));
	$article = ws_keeper_second_answers($rows);
	pg_assert_same(array('title' => 'Paper', 'details' => '<p>Words</p>', 'tags' => "a\nb"), $article);

	$text = ws_keeper_second_text(array('text' => 'Write.'), '', array(), array(5 => array('type' => 'form', 'article' => $article)));
	pg_assert_contains('"title": "Paper"', $text);
	pg_assert_contains('judge the article', $text);
	pg_assert_same('', ws_keeper_second_text(array('text' => 'Write.'), '', array(), array(5 => array('type' => 'form', 'article' => array('details' => str_repeat('a', WS_KEEPER_SECOND_CHARS))))), 'one too long is held, never read in part');
	pg_assert_contains('ws_keeper_second_article($change)', pg_test_function_source('ws_keeper_second_start'));
}

// No ceiling, and never another number than the one written.
function test_site_keeper_publish_the_day_is_read_as_written()
{
	$most = (string) PHP_INT_MAX;

	foreach (array(array(1, 1), array('21', 21), array(' 500 ', 500), array('007', 7), array('1e3', 1000), array(40.0, 40), array($most, PHP_INT_MAX), array(PHP_INT_MAX, PHP_INT_MAX)) as $case) {
		pg_assert_same($case[1], ws_keeper_publish_day($case[0]), json_encode($case[0]));
		pg_assert_same(false, ws_keeper_publish_day_large($case[0]), json_encode($case[0]));
	}

	foreach (array(null, '', ' ', 0, '0', -3, '-3', 2.5, '2.5', 'many', '5 a', true, array(5), -1e30, '-99999999999999999999') as $value) {
		pg_assert_same(1, ws_keeper_publish_day($value), json_encode($value));
		pg_assert_same(false, ws_keeper_publish_day_large($value), json_encode($value));
	}

	foreach (array($most . '0', '9223372036854775808', '99999999999999999999', 1e20, '1e20', '1e999', (float) PHP_INT_MAX) as $value) {
		pg_assert_same(true, ws_keeper_publish_day_large($value), var_export($value, true));
		pg_assert_same(1, ws_keeper_publish_day($value), var_export($value, true));
	}

	// Through the stored text and back.
	$kept = json_decode((string) json_encode(ws_keeper_plan(array('v' => WS_KEEPER_PLAN_VERSION, 'duties' => array(array('key' => 'a', 'can' => true, 'publish_day' => $most))))), true);
	pg_assert_same(PHP_INT_MAX, ws_keeper_plan($kept)['duties'][0]['publish_day']);
	pg_assert_contains("publish_day = card.querySelector('[data-ws-keeper-day]').value;", (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/site_keeper.js'), 'sent as written');

	$html = ws_keeper_allow_publishing_html(ws_keeper_duty(array('key' => 'a', 'can' => true, 'publish' => true, 'publish_day' => 500)));
	pg_assert_contains('value="500"', $html);
	pg_assert_same(false, strpos($html, ' max='));
}

function test_site_keeper_publish_the_figure_a_person_writes()
{
	$plan = ws_keeper_plan(array('v' => WS_KEEPER_PLAN_VERSION, 'duties' => array(array('key' => 'a', 'can' => true), array('key' => 'b', 'can' => true, 'publish_day' => 4))));
	$days = function ($off) use ($plan) {
		return array_column(ws_keeper_plan_figures($plan, $off)['duties'], 'publish_day');
	};
	pg_assert_same(array(3, 4), $days(array('duties' => array('a' => array('publish_day' => '3')))));
	pg_assert_same(array(1, 900), $days(array('duties' => array('a' => true, 'b' => array('publish_day' => 900)))));

	foreach (array(null, array(), 'x', array('duties' => 'x'), array('duties' => array('b' => 'x')), array('duties' => array('b' => array()))) as $off) {
		pg_assert_same(array(1, 4), $days($off), json_encode($off));
	}

	foreach (array(-2, 0, '', array(5), 'many', '2.5') as $value) {
		pg_assert_same(array(1, 1), $days(array('duties' => array('b' => array('publish_day' => $value)))), json_encode($value));
	}

	$duty = array('key' => 'a', 'can' => true, 'areas' => array('records' => 'apply'), 'tier3' => array('form.update.complete'));
	pg_assert_same(true, ws_keeper_duty_publishes(ws_keeper_duty($duty)));
	pg_assert_same(false, ws_keeper_duty_publishes(ws_keeper_duty(array('areas' => array('records' => 'propose')) + $duty)));
	pg_assert_same(false, ws_keeper_duty_publishes(ws_keeper_duty(array('tier3' => array()) + $duty)));

	// The right to publish after reading the web alone: the figure holds it too.
	$web = array('key' => 'a', 'can' => true, 'after_web' => true, 'areas' => array('records' => 'apply'));
	pg_assert_same(true, ws_keeper_duty_publishes(ws_keeper_duty($web)));
	pg_assert_same(false, ws_keeper_duty_publishes(ws_keeper_duty(array('can' => false) + $web)));
	pg_assert_contains('data-ws-keeper-day', ws_keeper_allow_publishing_html(ws_keeper_duty(array('areas' => array('records' => 'off')) + $web)));
}

// Its card speaks of a post, never of a submission's status, and leads to it.
function test_site_keeper_publish_its_card_in_plain_words()
{
	$row = array('record_type' => 'form', 'action' => 'update', 'record_id' => 9, 'requested_by' => (string) PG_SITE_KEEPER_ID, 'applied_by_kind' => 'user', 'assist_job_id' => '7', 'status' => 'pending',
		'fields' => '[{"name":"complete","from":false,"to":true}]');
	$label = ws_change_field(ws_change_types()['form'], 'complete')[2];
	$entry = array('fields' => array(array('label' => $label, 'from' => lang('Incomplete'), 'to' => lang('Complete')), array('label' => 'Title', 'from' => lang('Incomplete'), 'to' => 'x')));
	$said = ws_keeper_publication_entry($row, $entry);
	pg_assert_same(array(lang('Draft'), lang('Published on the site')), array($said['fields'][0]['from'], $said['fields'][0]['to']));
	pg_assert_same($entry['fields'][1], $said['fields'][1], 'an answer that reads the same stays');
	pg_assert_same(false, isset($said['published']), 'a proposal has no address yet');
	pg_assert_same($entry, ws_keeper_publication_entry(array('fields' => '[{"name":"answers","from":null,"to":[]}]') + $row, $entry), 'another change of a record');

	$html = ws_assist_card_row_html(array('kind' => 'change', 'title' => 'A <b>', 'line' => '', 'tile' => array('tone' => 'blue', 'icon' => 'bi-x'), 'pill' => null, 'change' => 5, 'buttons' => array('undo'), 'link' => 'https://shop.example/post?a=1&b=2'), function () { return ''; });
	pg_assert_contains('href="https://shop.example/post?a=1&amp;b=2" target="_blank" rel="noopener"', $html);
	pg_assert_true(strpos($html, 'A <b>') === false);
	pg_assert_contains('data-ws-assist="undo"', $html);
}

// The channel reads "was published on the site" also when the site filled the
// Status and the date its page asks for, not when the run wrote words with it.
function test_site_keeper_publish_the_decision_of_a_filled_publication()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/answer_fields.php');
	$fields = array(array('name' => 'complete', 'from' => false, 'to' => true));
	$filled = ws_publish_lay($fields, array('title' => 'Tea', 'day' => ''), array('live' => array(), 'dates' => array('day' => 'date')), 1773313200, 'UTC')['fields'];
	pg_assert_same(array('complete', 'answers'), array_column($filled, 'name'), 'the site filled the date');
	pg_assert_true(ws_keeper_publication_alone($filled));
	$filled[1]['to']['title'] = 'Green tea';
	pg_assert_false(ws_keeper_publication_alone($filled), 'a word of the run');
	pg_assert_contains('ws_keeper_change_publishes($change) && ws_keeper_publication_alone($fields)', pg_test_function_source('ws_change_apply'));
}
