<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Site keeper's own draft (includes/workspace/
 * site_keeper_own_draft.php): what proves that a record is as its run left
 * it, and that only its publication alone goes on without a person.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_own_draft.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_apply.php');
require_once(__DIR__ . '/helpers/source_reader.php');

function _site_keeper_own_draft_facts($more = array())
{
	$mark = array('run' => 3, 'job' => 7, 'duty' => 'd_blog', 'rev' => 4, 'wrote' => array('form' => 'f1', 'answers' => 'a1', 'rows' => 'r1'));

	return array_replace_recursive(array(
		'record'  => array('complete' => '0', 'submitted_timestamp' => '1000', 'last_modified_timestamp' => '1000', 'last_modified_user_id' => (string) PG_SITE_KEEPER_ID),
		'entries' => array(array('status' => 'applied', 'requested_by' => (string) PG_SITE_KEEPER_ID, 'decided_at' => '1000', 'snapshot' => json_encode(array('keeper' => ($more['mark'] ?? array()) + $mark)))),
		'later'   => 0,
		'marks'   => array('form' => 'f1', 'answers' => 'a1', 'files' => 'x', 'rows' => 'r1'),
		'job'     => array('id' => '7', 'trial' => '0', 'outside' => false),
		'keeper'  => array('created_at' => 900, 'rev' => 4),
		'duty'    => 'd_blog',
	), array_diff_key($more, array('mark' => 1)));
}

function test_site_keeper_own_draft_whose_record_it_is()
{
	$entry = _site_keeper_own_draft_facts()['entries'][0];
	pg_assert_same('d_blog', ws_keeper_own_mark(array($entry))['duty']);
	pg_assert_same(null, ws_keeper_own_mark(array()));
	pg_assert_same(null, ws_keeper_own_mark(array($entry, $entry)), 'two that say they made it');
	pg_assert_same(null, ws_keeper_own_mark(array(array('requested_by' => '12') + $entry)), 'a person\'s');
	pg_assert_same(null, ws_keeper_own_mark(array(array('status' => 'undone') + $entry)));
	pg_assert_same(null, ws_keeper_own_mark(array(array('snapshot' => '{}') + $entry)), 'one a person applied');
}

function test_site_keeper_own_draft_as_its_run_left_it()
{
	pg_assert_same(true, ws_keeper_own_draft_holds(_site_keeper_own_draft_facts()));

	foreach (array(
		'one letter changed'           => array('marks' => array('answers' => 'a2')),
		'a second row of a field'      => array('marks' => array('rows' => 'r2')),
		'written before rows were kept' => array('mark' => array('wrote' => array('form' => 'f1', 'answers' => 'a1'))),
		'saved again by a person'      => array('record' => array('last_modified_timestamp' => '1005')),
		'saved in the same second'     => array('record' => array('last_modified_user_id' => '12')),
		'on the site already'          => array('record' => array('complete' => '1')),
		'taken off the site before'    => array('later' => 1),
		'a comment under it'           => array('later' => 2),
		'another duty opens it'        => array('duty' => 'd_shop'),
		'no duty'                      => array('duty' => '', 'mark' => array('duty' => '')),
		'another revision'             => array('keeper' => array('rev' => 5)),
		'no permission'                => array('keeper' => array('rev' => 0), 'mark' => array('rev' => 0)),
		'the keeper before this one'   => array('keeper' => array('created_at' => 1001)),
		'its run read from outside'    => array('job' => array('outside' => true)),
		'a trial'                      => array('job' => array('trial' => '1')),
		'another job'                  => array('job' => array('id' => '8')),
		'a person\'s proposal'         => array('entries' => array(array('requested_by' => '12'))),
		'undone'                       => array('entries' => array(array('status' => 'undone'))),
		'nothing kept of what it held' => array('mark' => array('wrote' => array())),
	) as $why => $more) {
		pg_assert_same(false, ws_keeper_own_draft_holds(_site_keeper_own_draft_facts($more)), $why);
	}

	$facts = _site_keeper_own_draft_facts();
	pg_assert_same(false, ws_keeper_own_draft_holds(array('job' => null) + $facts), 'the run\'s row is gone');
	pg_assert_same(false, ws_keeper_own_draft_holds(array('record' => null) + $facts), 'the record is gone');
	pg_assert_same(false, ws_keeper_own_draft_holds(array('marks' => null) + $facts));
	pg_assert_same(false, ws_keeper_own_draft_holds(array('entries' => array()) + $facts), 'a record nobody\'s journal knows');
	pg_assert_same(false, ws_keeper_own_draft_holds(array('entries' => array($facts['entries'][0], $facts['entries'][0])) + $facts), 'two that say they made it');
	pg_assert_same(false, ws_keeper_own_draft_holds(array('entries' => array(array('snapshot' => null) + $facts['entries'][0])) + $facts), 'one a person applied has no mark');
}

// A draft written after the web is this duty's own, but only where the web is asked for; every other proof stands.
function test_site_keeper_own_draft_of_a_run_that_read_the_web()
{
	$web = array('job' => array('outside' => true));
	pg_assert_same(false, ws_keeper_own_draft_holds(_site_keeper_own_draft_facts($web)), 'opened it is a reading from outside');
	pg_assert_same(true, ws_keeper_own_draft_holds(array('web' => true) + _site_keeper_own_draft_facts($web)));

	foreach (array(
		'one letter changed'    => array('marks' => array('answers' => 'a2')),
		'saved by a person'     => array('record' => array('last_modified_timestamp' => '1005')),
		'on the site already'   => array('record' => array('complete' => '1')),
		'taken back before'     => array('later' => 1),
		'another duty\'s'       => array('duty' => 'd_shop'),
		'another permission'    => array('keeper' => array('rev' => 5)),
		'a trial'               => array('job' => array('trial' => '1')),
	) as $why => $more) {
		pg_assert_same(false, ws_keeper_own_draft_holds(array('web' => true) + _site_keeper_own_draft_facts(array_replace_recursive($web, $more))), $why);
	}

	// Without the right nothing is even looked up.
	foreach (array(null, array(), array('after_web' => false), array('after_web' => 1), array('after_web' => 'yes')) as $duty) {
		pg_assert_same(false, ws_keeper_own_web_draft($duty, array('node_id' => 'd_blog'), 5));
	}
}

/** ws_keeper_own_held() and ws_keeper_own_opened() with the proof answered. */
function _site_keeper_own_draft_of($function)
{
	if (!function_exists('PgKeeperOwnTest\ws_keeper_own_held')) {
		eval('namespace PgKeeperOwnTest; class S { public static $own = true; public static $switch = false; public static $kept = array(); }'
			. pg_test_function_source('ws_keeper_own_held') . pg_test_function_source('ws_keeper_own_opened') . '
			function ws_assist_job_settings($job) { return array("outside_texts" => S::$switch); }
			function ws_keeper_own_draft($id, $duty) { return S::$own && ($duty === "d_blog"); }
			function ws_keeper_job_is($job) { return $job["id"] === 7; }
			function ws_keeper_look_mending($config) { return \ws_keeper_look_mending($config); }
			function ws_keeper_look_mend_is($looks, $change) { return \ws_keeper_look_mend_is($looks, $change); }
			function ws_assist_config_change($id, $change) { S::$kept = $change(S::$kept); }');
	}

	return 'PgKeeperOwnTest\\' . $function;
}

function test_site_keeper_own_draft_only_its_publication_goes_on()
{
	$held = _site_keeper_own_draft_of('ws_keeper_own_held');
	$job = array('id' => 7, 'node_id' => 'd_blog', 'config' => '{"keeper_own":[5]}');
	$change = function ($fields, $more = array()) {
		return $more + array('record_type' => 'form', 'action' => 'update', 'record_id' => 5, 'fields' => json_encode(array_map(function ($name) {
			return array('name' => $name, 'from' => null, 'to' => true);
		}, $fields)));
	};

	pg_assert_same('', $held($job, $change(array('complete'))));
	pg_assert_same('own', $held($job, $change(array('answers'))), 'a mended text');
	pg_assert_same('own', $held($job, $change(array('answers', 'complete'))), 'mended and published at once');
	pg_assert_same('own', $held($job, $change(array('complete'), array('action' => 'delete'))));
	pg_assert_same('', $held($job, $change(array('answers'), array('record_id' => 6))), 'one it did not open as its own is held by the words from outside');
	pg_assert_same('', $held($job, $change(array('title'), array('record_type' => 'page'))));

	// Broken for a visitor once it was published: its mend is a part of that publication.
	$mends = array('config' => json_encode(array('keeper_own' => array(5), 'keeper_looks' => array(95 => array('state' => 'mend', 'type' => 'form', 'record' => 5))))) + $job;
	pg_assert_same('', $held($mends, $change(array('answers'))), 'the mend of what it has just published');
	pg_assert_same('own', $held($mends, $change(array('answers', 'complete'))));
	pg_assert_same('own', $held($mends, $change(array('answers'), array('action' => 'delete'))));
	pg_assert_same('own', $held(array('config' => str_replace('"mend"', '"fine"', $mends['config'])) + $mends, $change(array('answers'))), 'the look is over');

	\PgKeeperOwnTest\S::$switch = true;
	pg_assert_same('', $held($job, $change(array('answers'))), 'a person turned the duty\'s switch on');
	\PgKeeperOwnTest\S::$switch = false;

	\PgKeeperOwnTest\S::$own = false;
	pg_assert_same('own', $held($job, $change(array('complete'))), 'changed since the run opened it');
	\PgKeeperOwnTest\S::$own = true;
}

function test_site_keeper_own_draft_is_opened_by_its_record_alone()
{
	$opened = _site_keeper_own_draft_of('ws_keeper_own_opened');
	$job = array('id' => 7, 'node_id' => 'd_blog');

	pg_assert_same(true, $opened($job, 'read_record', array('type' => ' Form ', 'id' => '5')));
	pg_assert_same(array('keeper_own' => array(5)), \PgKeeperOwnTest\S::$kept);
	pg_assert_same(false, $opened(array('id' => 8, 'node_id' => 'd_blog'), 'read_record', array('type' => 'form', 'id' => 5)), 'a job of anybody else');

	foreach (array(array('read_record', array('type' => 'comment', 'id' => 5)), array('read_site', array('kind' => 'form', 'id' => 5)), array('read_posts', array('home' => 5)), array('search_records', array('type' => 'form')), array('read_record', array('type' => array('form'), 'id' => 5))) as $call) {
		pg_assert_same(false, $opened($job, $call[0], $call[1]), $call[0]);
	}

	\PgKeeperOwnTest\S::$own = false;
	pg_assert_same(false, $opened($job, 'read_record', array('type' => 'form', 'id' => 5)), 'a visitor\'s record');
	\PgKeeperOwnTest\S::$own = true;
}

function test_site_keeper_own_draft_stands_where_words_are_marked_and_before_the_write()
{
	$run = pg_test_function_source('ws_assist_tool_run');
	// The mark of all rows is no field: among the run's own marks a deletion would find it changed.
	$written = pg_test_function_source('ws_keeper_written');
	pg_assert_true((strpos($written, '\'wrote\' => $now + $rows)') !== false) && (substr_count($written, '$rows') === 4));
	pg_assert_true(strpos($run, 'if (!$judged && !ws_keeper_own_opened($job, $opens, (array) $args) && !ws_keeper_site_read($job, $opens, $args)) {') !== false);
	pg_assert_true(strpos(pg_test_function_source('ws_keeper_held_more'), 'ws_keeper_own_held($job, $change)') !== false, 'asked before the write and once more right at it');
	pg_assert_true(strpos(pg_test_function_source('ws_keeper_apply_why'), 'ws_keeper_outside_waits(') < strpos(pg_test_function_source('ws_keeper_apply_why'), 'ws_keeper_held_more('), 'words from outside read beside it still hold');
}
