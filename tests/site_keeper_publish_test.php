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

foreach (array('publish', 'plan', 'permission', 'allowance', 'apply') as $_site_keeper_publish_file) {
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
	eval('namespace PgKeeperPageTest; ' . pg_test_function_source('ws_assist_pn_own_draft') . pg_test_function_source('ws_assist_pn_making') . pg_test_function_source('ws_keeper_second_made')
		. pg_test_function_source('ws_keeper_publishes_page') . pg_test_function_source('ws_keeper_publish_after_words') . '
		function db_value($sql) { return 0; }
		function db_item($sql) { return (strpos($sql, "id = \'21\'") !== false) ? array("id" => 21, "fields" => \'[{"name":"publish","to":true}]\') : null; }
		function ws_assist_job_settings($job) { return array("publish" => $job["may"] ?? true); }
		function ws_outside_words_read($job) { return !empty($job["words"]); }');
	$job = array('id' => 4);
	$change = array('record_type' => 'page_publish', 'record_id' => 9);

	pg_assert_same(false, \PgKeeperPageTest\ws_keeper_publishes_page($job, $change), 'a page nobody made');
	\PgKeeperPageTest\ws_assist_pn_making(array('job' => 4, 'page' => 9, 'change' => 21));
	pg_assert_same(true, \PgKeeperPageTest\ws_keeper_publishes_page($job, $change), 'its own, being made');
	pg_assert_same(21, \PgKeeperPageTest\ws_keeper_second_made($job, $change), 'the check saw it with its making');
	pg_assert_same(0, \PgKeeperPageTest\ws_keeper_second_made($job, array('record_type' => 'page_text') + $change), 'and nothing else');
	pg_assert_same(false, \PgKeeperPageTest\ws_keeper_publishes_page(array('id' => 5), $change), 'another job');
	pg_assert_same(false, \PgKeeperPageTest\ws_keeper_publishes_page($job, array('record_id' => 8) + $change), 'another page');
	pg_assert_same(false, \PgKeeperPageTest\ws_keeper_publish_after_words($job, $change));
	pg_assert_same(true, \PgKeeperPageTest\ws_keeper_publish_after_words(array('words' => true) + $job, $change), 'the words are the reason, not the permission');
	pg_assert_same(false, \PgKeeperPageTest\ws_keeper_publish_after_words(array('words' => true, 'may' => false) + $job, $change), 'which does not hold it here');
	\PgKeeperPageTest\ws_assist_pn_making(array());
	pg_assert_same(false, \PgKeeperPageTest\ws_keeper_publishes_page($job, $change), 'over');

	pg_assert_same('', ws_keeper_page_moved(PG_SITE_KEEPER_ID));
	pg_assert_same('changed', ws_keeper_page_moved(12), 'a person saved it since');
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
