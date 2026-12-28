<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Site keeper's look at what it wrote before and no visitor
 * finds yet (includes/workspace/site_keeper_twins.php): no second article on
 * the subject of its own draft, proposal or page; a draft of somebody else is
 * named and stops nothing; which titles a run is told.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_twins.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_waiting.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_gate.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// The functions that read the site, with its rows given by S::$w.
function _site_keeper_twins_world($world)
{
	if (!class_exists('PgKeeperTwinsTest\S', false)) {
		$source = '';

		foreach (array('ws_keeper_own_twin_refused', 'ws_keeper_drafts_beside', 'ws_keeper_waiting_titled') as $name) {
			$source .= pg_test_function_source($name) . "\n";
		}

		eval('namespace PgKeeperTwinsTest; class S { public static $w; public static $log; } ' . preg_replace('/^\s*require_once\(.*$/m', '', $source) . '
			function ws_keeper_article_words($home, $values) { return array("title" => $values["title"] ?? "", "text" => $values["text"] ?? ""); }
			function ws_keeper_change_words($change) { return json_decode($change["fields"], true); }
			function ws_keeper_own_unseen($job_id) { return S::$w["own"]; }
			function ws_keeper_others_drafts($home) { return S::$w["others"]; }
			function ws_assist_log($job, $kind, $values) { S::$log[] = $values; }
			function db_item($sql) { return S::$w["made"] ?? null; }
			function ws_outside_words_read($job) { return in_array($job["id"], S::$w["outside"], true); }');
	}

	\PgKeeperTwinsTest\S::$log = array();
	\PgKeeperTwinsTest\S::$w = $world + array('own' => array(), 'others' => array(), 'outside' => array());
}

function _site_keeper_twins_own($type, $id, $status, $title)
{
	return array('id' => 9, 'record_type' => $type, 'record_id' => $id, 'status' => $status, 'fields' => json_encode(array('title' => $title, 'text' => '')));
}

function _site_keeper_twins_propose($title)
{
	return \PgKeeperTwinsTest\ws_keeper_own_twin_refused(array('id' => 4), 'propose_record', array('type' => 'record_new', 'form' => 12, 'answers' => array('title' => $title)));
}

function test_site_keeper_twins_its_own_draft_stops_a_second_article()
{
	_site_keeper_twins_world(array('own' => array(_site_keeper_twins_own('record_new', 756, 'applied', 'How to begin a compost heap'))));
	$told = _site_keeper_twins_propose('Begin a compost heap');
	pg_assert_contains('<#form:756>', $told);
	pg_assert_same(false, strpos($told, 'compost'), 'the number, never the words');
	pg_assert_same(array(array('why' => 'own_twin', 'what' => '#form:756')), \PgKeeperTwinsTest\S::$log);
	pg_assert_same('', _site_keeper_twins_propose('Orchids in winter'));
	pg_assert_same('', \PgKeeperTwinsTest\ws_keeper_own_twin_refused(array('id' => 4), 'read_record', array('type' => 'form', 'id' => 756)));

	_site_keeper_twins_world(array('own' => array(_site_keeper_twins_own('page_new', 1142, 'applied', 'Strawberries in a pot'))));
	pg_assert_contains('<#page:1142>', _site_keeper_twins_propose('Strawberries in a pot'));

	_site_keeper_twins_world(array('own' => array(_site_keeper_twins_own('record_new', 0, 'pending', 'Strawberries in a pot'))));
	pg_assert_contains('waits for a person', _site_keeper_twins_propose('Strawberries in a pot'));
}

function test_site_keeper_twins_which_of_its_own_count()
{
	$source = pg_test_function_source('ws_keeper_own_unseen');

	pg_assert_contains("c.assist_job_id <> '", $source, 'a run may correct its own proposal');
	pg_assert_contains('f.complete = 0', $source, 'a published article is in the list of the site');
	pg_assert_contains('pg_recycle_bin_folder_ids', $source, 'a page a person threw away');
	pg_assert_same(false, strpos($source, 'dismissed'));
	pg_assert_true(strpos(pg_test_function_source('ws_keeper_call_refused'), 'ws_keeper_own_twin_refused($job, $name, $args)') !== false);
}

function test_site_keeper_twins_a_draft_of_somebody_else_is_named_and_stops_nothing()
{
	_site_keeper_twins_world(array('others' => array(array('type' => 'form', 'id' => 31, 'title' => 'Orchids in winter', 'text' => ''))));
	$call = array('type' => 'record_new', 'form' => 12, 'answers' => array('title' => 'Orchids in the winter'));

	pg_assert_same('', _site_keeper_twins_propose('Orchids in the winter'));
	$told = \PgKeeperTwinsTest\ws_keeper_drafts_beside('propose_record', $call);
	pg_assert_contains('<#form:31>', $told);
	pg_assert_same(false, strpos($told, 'Orchids'), 'its words may be a visitor\'s');
	pg_assert_same('', \PgKeeperTwinsTest\ws_keeper_drafts_beside('read_record', array('id' => 31)));
	pg_assert_contains('ws_keeper_drafts_beside($name, $args)', pg_test_function_source('ws_keeper_tool_run'));
}

function test_site_keeper_twins_the_nearest_on_the_subject()
{
	$others = array(array('title' => 'Winter care of roses', 'text' => ''), array('title' => 'Winter care of orchids', 'text' => ''));

	pg_assert_same('Winter care of orchids', ws_keeper_nearest_same('Winter care of orchids', '', $others)['title']);
	pg_assert_same(null, ws_keeper_nearest_same('Summer holidays', '', $others));
	pg_assert_same(null, ws_keeper_nearest_same('', '', $others));
}

function test_site_keeper_twins_a_run_is_told_the_titles_it_may_know()
{
	$row = function ($type, $id, $job) {
		return array('id' => 1, 'record_type' => $type, 'action' => 'create', 'record_id' => $id, 'fields' => json_encode(array('title' => 'Mint tea', 'text' => '')), 'assist_job_id' => $job, 'node_id' => 'd_blog', 'assistant' => 'ai');
	};

	_site_keeper_twins_world(array('outside' => array(8)));
	$titled = \PgKeeperTwinsTest\ws_keeper_waiting_titled(array($row('record_new', 0, 7), $row('record_new', 0, 8), $row('task', 0, 7), $row('form', 5, 7)));
	pg_assert_same('Mint tea', $titled[0]['title']);
	pg_assert_false(isset($titled[1]['title']), 'a run that knew words from outside');
	pg_assert_false(isset($titled[2]['title']), 'no article');
	pg_assert_false(isset($titled[3]['title']), 'a record the keeper did not make');

	_site_keeper_twins_world(array('made' => $row('record_new', 5, 7)));
	pg_assert_same('Mint tea', \PgKeeperTwinsTest\ws_keeper_waiting_titled(array($row('form', 5, 9)))[0]['title'], 'of its own draft, as the run wrote it');

	$told = ws_keeper_waiting_brief(array(array('record_type' => 'form', 'record_id' => 5, 'fields' => '[{"name":"complete","to":true}]', 'node_id' => 'd_blog', 'title' => 'Mint tea')), 'd_blog', 20);
	pg_assert_contains('- <#form:5> "Mint tea": complete', $told);
	pg_assert_contains('no request', $told);

	pg_assert_same('Mint tea at home', ws_keeper_title_cut(" Mint \"tea\"\n at <b>home</b> "));
	pg_assert_same(WS_KEEPER_TITLE_CHARS + 1, mb_strlen(ws_keeper_title_cut(str_repeat('ç', 400))));
}
