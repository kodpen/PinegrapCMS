<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Site keeper's posts over more than one run
 * (includes/workspace/site_keeper_posts.php): what the next
 * run is told of the articles made before it, and the line that says a text
 * was written with an assistant.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_posts.php');
require_once(__DIR__ . '/helpers/source_reader.php');

function test_site_keeper_posts_the_mark_is_said_in_the_articles_language()
{
	pg_assert_same('en', ws_keeper_mark_language('en', 'tr', array('tr', 'en')));
	pg_assert_same('de', ws_keeper_mark_language('other', 'de', array('de', 'en')), 'the site\'s own');
	pg_assert_same('de', ws_keeper_mark_language('other', 'tr', array('tr', 'en', 'de')), 'the only other one it serves');
	pg_assert_same('tr', ws_keeper_mark_language('other', 'tr', array('tr', 'de', 'fr')), 'which of two cannot be told');
	pg_assert_same('tr', ws_keeper_mark_language('', 'tr', array('tr', 'de')), 'nothing was told');
}

function test_site_keeper_posts_the_next_run_is_told_of_the_ones_before()
{
	pg_assert_same('', ws_keeper_posts_said(array(), array()), 'nothing made, nothing said');

	$said = ws_keeper_posts_said(array(array('id' => 7, 'title' => 'Tea')), array(array('id' => 9, 'title' => 'Coffee', 'url' => 'https://example.com/coffee')));
	pg_assert_true(strpos($said, '<#form:7> Tea') !== false);
	pg_assert_true(strpos($said, '<#form:9> Coffee https://example.com/coffee') !== false);
	pg_assert_true(strpos($said, 'complete') < strpos($said, 'no older text links to'));

	pg_assert_true(strpos(ws_keeper_posts_said(array(array('id' => 7, 'title' => 'Tea')), array()), 'no older text') === false);

	$held = ws_keeper_posts_said(array(array('id' => 7, 'title' => 'Tea', 'held' => true)), array());
	pg_assert_true(strpos($held, '<#form:7> Tea') !== false);
	pg_assert_true(strpos($held, 'propose its publication') === false, 'nothing is asked that the gate refuses');
	pg_assert_true(strpos($held, 'a person publishes') !== false);
	pg_assert_true(strpos(pg_test_function_source('ws_keeper_posts_brief'), "ws_assist_gate(\$job, 'form', 'update', \$id, array('complete'))") !== false);
}

function test_site_keeper_posts_an_article_ends_with_the_mark()
{
	$mark = function () {
		return 'Written with the help of AI.';
	};
	$long = str_repeat('Tea is good. ', 30);

	$marked = ws_keeper_marked_texts(array('title' => 'Tea', 'body' => '<p>' . $long . '</p>', 'summary' => 'Short.'), $mark);
	pg_assert_same("<p>" . $long . "</p>\n<p><em>Written with the help of AI.</em></p>", $marked['body']);
	pg_assert_same('Tea', $marked['title']);
	pg_assert_same($marked, ws_keeper_marked_texts($marked, $mark), 'one that has it gets no second');

	pg_assert_same(rtrim($long) . "\n\nWritten with the help of AI.", ws_keeper_marked_texts(array('body' => $long), $mark)['body'], 'plain text');
	pg_assert_same(array('title' => 'Tea', 'body' => 'Soon.'), ws_keeper_marked_texts(array('title' => 'Tea', 'body' => 'Soon.'), $mark), 'no article');
	pg_assert_same(array(), ws_keeper_marked_texts(array(), $mark));
}

function test_site_keeper_posts_stand_where_a_change_is_stored_and_a_run_starts()
{
	pg_assert_true(strpos(pg_test_function_source('ws_change_store_row'), 'ws_keeper_marked_fields($job_id, $row)') !== false);
	pg_assert_true(strpos(pg_test_function_source('ws_keeper_wake_brief'), 'ws_keeper_posts_brief($job, $duty, time())') !== false);
	pg_assert_true(strpos(pg_test_function_source('ws_keeper_marked_fields'), 'pg_user_id_is_keeper(') !== false, 'nobody else\'s text is marked');
}
