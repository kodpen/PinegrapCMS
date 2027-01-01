<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the addresses under "Sources" of what the Site keeper writes
 * (includes/workspace/site_keeper_proof.php, site_keeper_twins.php): the
 * list a news item stood in is no source where the item has its own address,
 * and a second post from the same items is turned back.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_plan.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_proof.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_twins.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_gate.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// What a run was told by reads: the address read => the addresses of its facts.
function _site_keeper_sources_told($reads)
{
	$told = array();

	foreach ($reads as $read) {
		$told = ws_keeper_told_by($told, 'read_outside_source', array('source' => 'web'), array('source' => $read[0], 'addresses' => $read[1], 'data' => 'The fare is 45'), array());
	}

	return $told;
}

function _site_keeper_sources_unread($sources, $told, $type = 'record_new', $body = 'The ferry runs again.')
{
	$text = $body . "\nSources\n" . implode("\n", (array) $sources);
	$fields = ($type === 'record_new') ? array('form' => 12, 'answers' => array('text' => $text)) : array('description' => $text);

	return ws_keeper_change_unread(array('id' => 4, 'actor_id' => PG_SITE_KEEPER_ID), $told, array(), array('type' => $type, 'action' => 'create', 'id' => 0, 'fields' => $fields));
}

function test_site_keeper_sources_the_list_is_none_where_the_item_has_its_own()
{
	$feed = 'https://paper.example/feed';
	$told = _site_keeper_sources_told(array(array($feed, array('https://paper.example/A1', 'https://paper.example/2'))));

	pg_assert_same(array('about' => 'source', 'what' => $feed), _site_keeper_sources_unread($feed, $told));
	pg_assert_same('source', _site_keeper_sources_unread(array('https://paper.example/A1', $feed), $told)['about'] ?? null, 'beside the item\'s own too');
	pg_assert_same(null, _site_keeper_sources_unread('https://paper.example/A1', $told));
	pg_assert_same(null, _site_keeper_sources_unread($feed, $told, 'task'), 'a person may be told of the list');
	pg_assert_same(array('https://paper.example/A1', 'https://paper.example/2'), ws_keeper_sources_own($told), 'as the site read them');
}

function test_site_keeper_sources_the_list_stands_for_an_entry_without_its_own()
{
	$feed = 'https://paper.example/feed';

	pg_assert_same(null, _site_keeper_sources_unread($feed, _site_keeper_sources_told(array(array($feed, array($feed))))));
	pg_assert_same(null, _site_keeper_sources_unread($feed, _site_keeper_sources_told(array(array($feed, array('https://paper.example/1', $feed))))));
	// In whichever order the two were read.
	pg_assert_same(null, _site_keeper_sources_unread($feed, _site_keeper_sources_told(array(array($feed, array($feed)), array($feed, array('https://paper.example/1'))))));
	pg_assert_same(null, _site_keeper_sources_unread($feed, _site_keeper_sources_told(array(array($feed, array('https://paper.example/1')), array($feed, array($feed))))));
	// A page of the research is its own address; an answer without addresses is judged as before.
	pg_assert_same(null, _site_keeper_sources_unread('https://study.example/p', _site_keeper_sources_told(array(array('https://study.example/p', array('https://study.example/p'))))));
	pg_assert_same(null, _site_keeper_sources_unread($feed, _site_keeper_sources_told(array(array($feed, array())))));
}

// An address the site left out later in the run is neither offered nor a source.
function test_site_keeper_sources_an_address_left_out_is_none()
{
	$feed = 'https://paper.example/feed';
	$one = 'https://paper.example/A1';
	$two = 'https://paper.example/2';
	$read = function ($told, $result) {
		return ws_keeper_told_by($told, 'read_outside_source', array('source' => 'web'), $result, array());
	};
	$start = _site_keeper_sources_told(array(array($feed, array($one, $two))));
	$answers = array(
		'without data' => array('ok' => true, 'source' => 'https://other.example/feed', 'note' => 'Left out.', 'refused' => array('http://www.paper.example/A1/')),
		'with data'    => array('source' => 'https://other.example/feed', 'addresses' => array('https://other.example/7'), 'data' => 'The fare is 45', 'refused' => array($one)),
	);

	foreach ($answers as $label => $answer) {
		$told = $read($start, $answer);
		pg_assert_same(false, in_array($one, ws_keeper_sources_own($told), true), $label . ': not offered');
		pg_assert_same(true, in_array($two, ws_keeper_sources_own($told), true), $label . ': the other one is');
		pg_assert_same(true, _site_keeper_sources_unread($one, $told) !== null, $label . ': no source');
		pg_assert_same(true, _site_keeper_sources_unread(array($one, $two), $told) !== null, $label . ': not beside another');
		pg_assert_same(null, _site_keeper_sources_unread($two, $told), $label . ': the other one stands');
		pg_assert_same($start['web'], $told['web'], $label . ': the figures stay');
	}

	pg_assert_same(null, _site_keeper_sources_unread('https://other.example/7', $read($start, $answers['with data'])), 'what the same answer gives stands');

	// Read once more after that, it stands again.
	$again = $read($read($start, $answers['without data']), array('source' => $one, 'addresses' => array($one), 'data' => 'The fare is 45'));
	pg_assert_same(null, _site_keeper_sources_unread($one, $again));
	pg_assert_same(true, in_array($one, ws_keeper_sources_own($again), true));
}

// Where it was the only source, an article still has to name one.
function test_site_keeper_sources_an_address_left_out_frees_no_article_of_a_source()
{
	$one = 'https://paper.example/A1';
	$told = ws_keeper_told_by(_site_keeper_sources_told(array(array($one, array($one)))), 'read_outside_source', array('source' => 'web'), array('ok' => true, 'source' => 'https://other.example/feed', 'refused' => array($one)), array());
	$article = array('type' => 'record_new', 'action' => 'create', 'id' => 0, 'fields' => array('form' => 12, 'answers' => array('text' => str_repeat('The ferry runs again. ', 80))));

	pg_assert_same(array('about' => 'source', 'what' => ''), ws_keeper_change_unread(array('id' => 4, 'actor_id' => PG_SITE_KEEPER_ID), $told, array(), $article));
	pg_assert_same(array(), ws_keeper_sources_own($told));
}

function test_site_keeper_sources_a_text_keeps_the_list_it_named()
{
	$feed = 'https://paper.example/feed';
	$told = _site_keeper_sources_told(array(array($feed, array('https://paper.example/1'))));
	$told['own']['form:7'] = array('links' => ws_keeper_link_keys($feed));

	pg_assert_same(null, ws_keeper_change_unread(array('id' => 4), $told, array('form:7'), array('type' => 'form', 'action' => 'update', 'id' => 7, 'fields' => array('answers' => array('text' => "The ferry.\nSources\n" . $feed)))));
}

// What the assistant is told holds the site's addresses, each whole.
function test_site_keeper_sources_the_refusal_gives_the_items_addresses()
{
	eval('namespace PgKeeperSourcesSaid; ' . preg_replace('/^\s*require_once\(.*$/m', '', pg_test_function_source('ws_keeper_unread_refused')) . '
		function ws_keeper_run_kept($id) { return array("opened" => array()); }
		function ws_keeper_change_not_given() { return array(); }
		function ws_keeper_found_words() { return ""; }
		function ws_keeper_unread_log() {}');
	$say = function ($sources, $told) {
		return \PgKeeperSourcesSaid\ws_keeper_unread_refused(array('id' => 4), array('keeper_told' => $told), 'propose_change', array('type' => 'record_new', 'action' => 'create', 'fields' => array('form' => 12, 'answers' => array('text' => str_repeat('The ferry runs again. ', 40) . $sources))));
	};
	$long = 'https://paper.example/' . str_repeat('a', 600);
	$told = _site_keeper_sources_told(array(array('https://paper.example/feed', array('https://paper.example/A1', $long))));

	foreach (array("\nSources\nhttps://paper.example/feed", '') as $sources) {
		$said = $say($sources, $told);
		pg_assert_contains('https://paper.example/A1', $said);
		pg_assert_same(false, strpos($said, 'aaaa'), 'none cut short');
	}

	pg_assert_same('', $say("\nSources\nhttps://paper.example/A1", $told));
}

// The functions that read the site, with its rows given by S::$w.
function _site_keeper_sources_twin($sources, $earlier, $told, $name = 'propose_record')
{
	if (!class_exists('PgKeeperSourcesTest\S', false)) {
		$source = '';

		foreach (array('ws_keeper_source_twin_refused', 'ws_keeper_change_sources') as $one) {
			$source .= pg_test_function_source($one) . "\n";
		}

		eval('namespace PgKeeperSourcesTest; class S { public static $own; public static $log = array(); } ' . preg_replace('/^\s*require_once\(.*$/m', '', $source) . '
			function ws_keeper_own_unseen($job_id, $all = false) { return $all ? S::$own : array(); }
			function ws_keeper_job_duty($job) { return array("key" => "a", "ready" => "news", "web" => array("https://paper.example/feed", "https://paper.example/listed")); }
			function ws_keeper_news_named_by($duty, $url) { return ($url === "https://paper.example/named") ? "https://paper.example/feed" : ""; }
			function ws_assist_log($job, $kind, $values) { S::$log[] = $values; }');
	}

	\PgKeeperSourcesTest\S::$log = array();
	\PgKeeperSourcesTest\S::$own = $earlier;
	$text = "The ferry.\nSources\n" . implode("\n", (array) $sources);

	return \PgKeeperSourcesTest\ws_keeper_source_twin_refused(array('id' => 4, 'node_id' => 'a'), array('keeper_told' => $told), $name, array('type' => 'record_new', 'form' => 12, 'answers' => array('title' => 'Quite another title', 'text' => $text)));
}

function _site_keeper_sources_post($id, $sources, $status = 'applied', $complete = 1)
{
	return array('id' => 90 + $id, 'record_type' => 'record_new', 'record_id' => $id, 'status' => $status, 'complete' => $complete, 'fields' => json_encode(array(
		array('name' => 'form', 'to' => 12), array('name' => 'answers', 'to' => array('title' => 'Ferry', 'text' => '<p>It runs.</p><h2>Sources</h2><ul><li><a href="' . implode('">x</a></li><li><a href="', (array) $sources) . '">x</a></li></ul>')))));
}

function test_site_keeper_sources_a_second_post_of_the_same_item_is_turned_back()
{
	$one = 'https://paper.example/1';
	$two = 'https://paper.example/2';
	$told = _site_keeper_sources_told(array(array('https://paper.example/feed', array($one, $two))));

	$said = _site_keeper_sources_twin($one, array(_site_keeper_sources_post(31, $two), _site_keeper_sources_post(30, $one)), $told);
	pg_assert_contains('<#form:30>', $said);
	pg_assert_contains('enew', $said);
	pg_assert_same(array(array('why' => 'twin', 'what' => '#form:30')), \PgKeeperSourcesTest\S::$log);

	pg_assert_contains('<#form:30>', _site_keeper_sources_twin($one, array(_site_keeper_sources_post(30, $one, 'applied', 0)), $told));
	pg_assert_same(array(array('why' => 'own_twin', 'what' => '#form:30')), \PgKeeperSourcesTest\S::$log, 'a draft');
	pg_assert_contains('waits for a person', _site_keeper_sources_twin($one, array(_site_keeper_sources_post(0, $one, 'pending')), $told));
	pg_assert_contains('<#form:30>', _site_keeper_sources_twin($one, array(_site_keeper_sources_post(30, array($one, $two))), $told));
	pg_assert_contains('<#form:30>', _site_keeper_sources_twin('https://paper.example/named', array(_site_keeper_sources_post(30, 'https://paper.example/named')), array()), 'by the site\'s last reading of the feed');
}

function test_site_keeper_sources_what_is_no_second_post()
{
	$feed = 'https://paper.example/feed';
	$one = 'https://paper.example/1';
	$two = 'https://paper.example/2';
	$told = _site_keeper_sources_told(array(array($feed, array($one, $two, $feed, 'https://paper.example/listed', 'https://paper.example/')), array('https://study.example/p', array('https://study.example/p'))));

	pg_assert_same('', _site_keeper_sources_twin($two, array(_site_keeper_sources_post(30, $one)), $told), 'another item of the list');
	pg_assert_same('', _site_keeper_sources_twin(array($one, $two), array(_site_keeper_sources_post(30, $one)), $told), 'one address more');
	pg_assert_same('', _site_keeper_sources_twin(array($one, $two), array(_site_keeper_sources_post(30, $one), _site_keeper_sources_post(31, $two)), $told), 'not in one post');

	foreach (array($feed, 'https://paper.example/listed', 'https://paper.example/', 'https://study.example/p') as $shared) {
		pg_assert_same('', _site_keeper_sources_twin($shared, array(_site_keeper_sources_post(30, $shared)), $told), $shared . ' is shared by all that stands there');
	}

	pg_assert_same('', _site_keeper_sources_twin(array(), array(_site_keeper_sources_post(30, $one)), $told), 'no source');
	pg_assert_same('', _site_keeper_sources_twin($one, array(), $told), 'the earlier post is deleted');
	pg_assert_same('', _site_keeper_sources_twin($one, array(_site_keeper_sources_post(30, $one)), $told, 'read_record'));
	pg_assert_same(null, ws_keeper_article_new('propose_change', array('type' => 'form', 'action' => 'update', 'id' => 30, 'fields' => array('answers' => array('text' => 'x')))), 'a post saved again is no new one');
}

function test_site_keeper_sources_which_posts_count()
{
	$source = pg_test_function_source('ws_keeper_own_unseen');

	pg_assert_contains("\$all ? '' : ", $source, 'the published ones where asked for');
	pg_assert_contains("\$row['form_there'] !== null", $source, 'never one that is gone');
	pg_assert_contains('ws_keeper_source_twin_refused($job, $state, $name, $args)', pg_test_function_source('ws_keeper_call_refused'));
}
