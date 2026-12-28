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
require_once(__DIR__ . '/helpers/source_reader.php');

foreach (array('publish', 'plan', 'permission', 'allowance', 'apply', 'report', 'tell', 'second', 'held') as $_site_keeper_publish_file) {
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

	pg_assert_same(WS_KEEPER_PUBLISH_DAY_MAX, ws_keeper_duty(array('publish_day' => 500))['publish_day']);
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

/** ws_keeper_publication_told() with the run and the duty answered. */
function site_keeper_publish_test_told($outside, $report, $change = array(), $state = 'live')
{
	if (!function_exists('PgKeeperPublishTold\ws_keeper_publication_told')) {
		eval('namespace PgKeeperPublishTold; class S { public static $outside; public static $report; } ' . pg_test_function_source('ws_keeper_publication_told') . '
			function ws_outside_words_read($job) { return S::$outside; }
			function ws_keeper_job_duty($job) { return array("report" => S::$report); }
			function ws_keeper_tell_duty($key, $matter, $now) { return array($key, $matter); }');
	}

	\PgKeeperPublishTold\S::$outside = $outside;
	\PgKeeperPublishTold\S::$report = $report;

	return \PgKeeperPublishTold\ws_keeper_publication_told(array('node_id' => 'd_blog'), $change + array('record_type' => 'form', 'record_id' => '9'), $state, 1000);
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
	pg_assert_same(array('code' => 'article_back', 'type' => 'page', 'id' => 4), site_keeper_publish_test_told(true, 'summary', array('record_type' => 'page_publish', 'record_id' => '4'), 'back')[1]['saw'][0]);

	$codes = ws_keeper_report_codes()['saw'];

	foreach (array('live', 'back', 'left') as $state) {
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
	$rows = array(array('name' => 'title', 'data' => 'Paper'), array('name' => 'details', 'data' => str_repeat('Words "here". ', 400)), array('name' => 'summary', 'data' => ' '), array('name' => 'tags', 'data' => 'a'), array('name' => 'tags', 'data' => 'b'));
	pg_assert_same(array('title', 'details', 'tags'), array_keys(ws_keeper_second_cut($rows, 40000)));
	pg_assert_same("a\nb", ws_keeper_second_cut($rows, 40000)['tags']);

	$cut = ws_keeper_second_cut($rows, 1000);
	pg_assert_same(array('Paper', "a\nb"), array($cut['title'], $cut['tags']), 'the long body gives way');
	pg_assert_contains('(cut here: the article goes on)', $cut['details']);
	pg_assert_true(mb_strlen(json_encode($cut, JSON_UNESCAPED_UNICODE)) < 1200);

	$text = ws_keeper_second_text(array('text' => 'Write.'), '', array(), array(5 => array('type' => 'form', 'article' => ws_keeper_second_cut($rows, WS_KEEPER_SECOND_CHARS - 4000))));
	pg_assert_contains('"title": "Paper"', $text);
	pg_assert_contains('judge the article', $text);
	pg_assert_true(ws_keeper_second_text(array('text' => 'Write.'), '', array(), array(5 => array('type' => 'form', 'article' => ws_keeper_second_cut(array(array('name' => 'b', 'data' => str_repeat("<p>\"é\"</p>\n", 9000))), WS_KEEPER_SECOND_CHARS - 4000)))) !== '', 'a long one is still handed over');
}

function test_site_keeper_publish_the_figure_a_person_writes()
{
	$plan = ws_keeper_plan(array('v' => WS_KEEPER_PLAN_VERSION, 'duties' => array(array('key' => 'a', 'can' => true), array('key' => 'b', 'can' => true, 'publish_day' => 4))));
	$days = function ($off) use ($plan) {
		return array_column(ws_keeper_plan_figures($plan, $off)['duties'], 'publish_day');
	};
	pg_assert_same(array(3, 4), $days(array('duties' => array('a' => array('publish_day' => '3')))));
	pg_assert_same(array(1, WS_KEEPER_PUBLISH_DAY_MAX), $days(array('duties' => array('a' => true, 'b' => array('publish_day' => 900)))));

	foreach (array(null, array(), 'x', array('duties' => 'x'), array('duties' => array('b' => array('publish_day' => -2))), array('duties' => array('b' => array('publish_day' => array(5)))), array('duties' => array('b' => array('publish_day' => 'many')))) as $off) {
		pg_assert_same(array(1, 4), $days($off), json_encode($off));
	}

	$duty = array('key' => 'a', 'can' => true, 'areas' => array('records' => 'apply'), 'tier3' => array('form.update.complete'));
	pg_assert_same(true, ws_keeper_duty_publishes(ws_keeper_duty($duty)));
	pg_assert_same(false, ws_keeper_duty_publishes(ws_keeper_duty(array('areas' => array('records' => 'propose')) + $duty)));
	pg_assert_same(false, ws_keeper_duty_publishes(ws_keeper_duty(array('tier3' => array()) + $duty)));
}
