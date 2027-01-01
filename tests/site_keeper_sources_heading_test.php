<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the heading over the sources of what the Site keeper writes
 * (includes/workspace/site_keeper_proof.php): a heading for one source counts
 * as one for several does, but only as a heading, and nothing the second
 * check is handed depends on it.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_second.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_news_alone.php');
require_once(__DIR__ . '/helpers/source_reader.php');

define('_SK_HEADING_URL', 'https://paper.example/A1');

// What is wrong with a new article, null for nothing; one address was read.
function _site_keeper_heading_wrong($text, $more = array())
{
	$told = ws_keeper_told_by(array(), 'read_outside_source', array('source' => 'web'), array('source' => 'https://paper.example/feed', 'addresses' => array(_SK_HEADING_URL), 'data' => 'The fare is 45'), array());

	return ws_keeper_change_unread(array('id' => 4, 'actor_id' => PG_SITE_KEEPER_ID), $told, array(),
		array('type' => 'record_new', 'action' => 'create', 'id' => 0, 'fields' => array('form' => 12, 'answers' => array('text' => $text) + $more)));
}

function _site_keeper_heading_article()
{
	return str_repeat('The ferry runs again. ', 40);
}

function test_site_keeper_heading_for_one_source_counts_in_each_language()
{
	$none = array('about' => 'source', 'what' => '');

	foreach (explode('|', WS_KEEPER_SOURCES_HEADS_ONE . '|' . WS_KEEPER_SOURCES_HEADS) as $word) {
		foreach (array($word, mb_convert_case($word, MB_CASE_TITLE, 'UTF-8')) as $head) {
			$text = _site_keeper_heading_article() . "\n" . $head . ': ';
			pg_assert_same(null, _site_keeper_heading_wrong($text . _SK_HEADING_URL), $head);
			pg_assert_same($none, _site_keeper_heading_wrong($text), $head . ': the address must stand there');
			pg_assert_same('link', _site_keeper_heading_wrong($text . 'https://other.example/x')['about'] ?? null, $head . ': and be one that was read');
		}
	}
}

function test_site_keeper_heading_for_one_source_is_one_only_as_a_heading()
{
	$url = _SK_HEADING_URL;
	$link = '<a href="' . $url . '">' . $url . '</a>';
	$is = array(
		"\nSource: " . $url, "\nSource\n" . $url, "\r\nSource " . $url, "\n**Source:** " . $url, "\n## Source\n" . $url,
		'<p>Source: ' . $link . '</p>', '<h2>Source</h2><p>' . $link . '</p>', '<p><strong>Source</strong>: ' . $link . '</p>', '<br>Source ' . $link, '<br />&nbsp;Source&nbsp;: ' . $link,
	);
	$not = array(
		' The source: ' . $url, "\nSource of the news is " . $url, "\nSourced: " . $url, "\nResource: " . $url, "\nThe source\n" . $url,
		'<p>A <b>source</b>: ' . $link . '</p>', '<p>Source, as told: ' . $link . '</p>',
	);

	foreach ($is as $end) {
		pg_assert_same(null, _site_keeper_heading_wrong(_site_keeper_heading_article() . $end), $end);
	}

	foreach ($not as $end) {
		pg_assert_same(array('about' => 'source', 'what' => ''), _site_keeper_heading_wrong(_site_keeper_heading_article() . $end), $end);
	}

	pg_assert_same('source', _site_keeper_heading_wrong(_site_keeper_heading_article() . '<a href="' . $url . '">told</a>' . "\nSource: the paper")['about'] ?? null, 'an address before it is none under it');
}

// What a word for several found before is found unchanged.
function test_site_keeper_heading_for_several_sources_is_read_as_before()
{
	foreach (array("A\nSources: x\nSource: y" => "Sources: x\nSource: y", "A\nSource: x\nSources: y" => 'Sources: y', 'By sources told x' => 'sources told x', 'No heading' => '', "A\nSource: x\nSource: y" => 'Source: y') as $text => $part) {
		pg_assert_same($part, ws_keeper_sources_part($text), $text);
	}
}

// A search's find needs its words beside it under either heading.
function test_site_keeper_heading_a_found_address_still_says_so()
{
	$found = array(ws_keeper_link_key(_SK_HEADING_URL) => 'found');

	foreach (array('Source', 'Sources') as $head) {
		$part = ws_keeper_sources_part("A\n" . $head . ': ' . _SK_HEADING_URL);
		pg_assert_same(_SK_HEADING_URL, ws_keeper_found_unsaid($part, $found), $head);
		pg_assert_same('', ws_keeper_found_unsaid($part . ' ' . ws_keeper_found_words(), $found), $head);
	}
}

function test_site_keeper_heading_the_other_readers_find_the_same_addresses()
{
	$change = function ($head) {
		return array('record_type' => 'record_new', 'action' => 'create', 'record_id' => 0, 'fields' => json_encode(array(array('name' => 'text', 'to' => "The ferry runs.\n" . $head . ': ' . _SK_HEADING_URL))));
	};
	$key = ws_keeper_link_key(_SK_HEADING_URL);

	pg_assert_same(array($key => _SK_HEADING_URL), ws_keeper_change_sources(array('text' => "A\nSource: " . _SK_HEADING_URL)));
	pg_assert_same(array($key), ws_keeper_news_alone_named($change('Source')));
	pg_assert_same(ws_keeper_news_alone_named($change('Sources')), ws_keeper_news_alone_named($change('Source')));
}

// The second check is handed the article whole, letter for letter: which heading stands in it changes nothing else.
function test_site_keeper_heading_leaves_the_second_checks_text_alone()
{
	$asked = function ($head) {
		return ws_keeper_second_text(array('text' => 'Write.'), 'Short.', array('form:12'), array('aaaaaa' => array('type' => 'record_new', 'fields' => array('text' => "The ferry runs.\n" . $head . ': ' . _SK_HEADING_URL))),
			array(array('url' => _SK_HEADING_URL, 'fact' => 'The ferry runs', 'quote' => 'The ferry runs again')));
	};

	pg_assert_contains('The ferry runs.\nKaynak: ' . _SK_HEADING_URL, $asked('Kaynak'));
	pg_assert_same($asked('Kaynaklar'), str_replace('\nKaynak: ', '\nKaynaklar: ', $asked('Kaynak')));

	$readers = array();

	foreach (array_merge(glob(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_second*.php'), array(PG_FUNCTIONS_DIR . '/includes/workspace/assist_second.php', PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_own_quotes.php')) as $path) {
		if (preg_match('/ws_keeper_(?:sources_part|sources_heads|change_sources)\(/', file_get_contents($path))) {
			$readers[] = basename($path);
		}
	}

	pg_assert_same(array(), $readers, 'none of its files reads the sources part');
}

function test_site_keeper_heading_the_run_is_told_what_is_looked_for()
{
	$rule = ws_keeper_sources_rule();
	pg_assert_contains('in the language of the text', $rule);
	pg_assert_same(false, strpos($rule, 'Kaynak'), 'short beside the facts');

	foreach (explode('|', WS_KEEPER_SOURCES_HEADS_ONE . '|' . WS_KEEPER_SOURCES_HEADS) as $word) {
		pg_assert_contains($word, ws_keeper_sources_rule(true));
	}

	pg_assert_contains('ws_keeper_sources_rule(true)', pg_test_function_source('ws_keeper_unread_refused'));
	pg_assert_contains('in the language of the text', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_context.php'), 'in the brief too');
	pg_assert_contains('ws_keeper_sources_rule()', pg_test_function_source('ws_keeper_source_read'));
	pg_assert_contains('ws_keeper_sources_rule()', pg_test_function_source('ws_keeper_research_told'));
}
