<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Site keeper's duty that follows sources: new entries that
 * stand below those a look reads of a feed are counted as left unread, once
 * and up to a bound, and an article an https feed names as http is asked
 * over https alone (includes/workspace/site_keeper_news.php).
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_news.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_news_read.php');

/** A feed of entries in the order given: number => time, 0 for none. */
function site_keeper_news_below_test_feed($times)
{
	$items = '';

	foreach ($times as $n => $at) {
		$items .= '<item><link>https://a.example/' . $n . '</link>' . ($at ? '<pubDate>' . gmdate('D, d M Y H:i:s', $at) . ' GMT</pubDate>' : '') . '</item>';
	}

	return '<rss><channel>' . $items . '</channel></rss>';
}

/** A look at one feed; a run before it was given nothing. $said: how many fallen entries its record names, null for no word of it. */
function site_keeper_news_below_test_look($kept, $times, $now, $said = null)
{
	$feed = 'https://a.example/feed';
	$look = ws_keeper_news_look($kept, array($feed), 'none', $now, function () use ($times) {
		return array('ok' => true, 'refused' => '', 'error' => '', 'text' => site_keeper_news_below_test_feed($times));
	}, function () {
		return 0;
	}, array(), array(), ($said === null) ? array() : array($feed => $said));

	// As the next look reads it from the row.
	return ws_keeper_news_kept(ws_keeper_news_pack($look['kept']));
}

/** How many entries wait, fell, and whether more of them may stand further down. */
function site_keeper_news_below_test_counts($kept)
{
	$one = $kept['sources']['https://a.example/feed'];

	return array(count($one['wait']), $one['fell'], $one['more']);
}

function test_site_keeper_news_below_every_new_entry_waits_or_is_counted()
{
	$now = 1800000000;
	$old = array_fill_keys(range(9001, 9003), $now - 5 * 86400);
	$kept = site_keeper_news_below_test_look(array(), $old, $now);

	foreach (array(105, 125, 160, 400) as $many) {
		$times = array();

		foreach (range($many, 1) as $n) {
			$times[$n] = $now + $n * 60;
		}

		$look = site_keeper_news_below_test_look($kept, $times + $old, $now + 5 * 86400);
		pg_assert_same(array(50, $many - 50, false), site_keeper_news_below_test_counts($look), $many . ' new ones');
		pg_assert_same(array(50, $many - 50, false), site_keeper_news_below_test_counts(site_keeper_news_below_test_look($look, $times + $old, $now + 5 * 86400 + 600)), $many . ', none counted twice');
		pg_assert_same(array(50, 0, false), site_keeper_news_below_test_counts(site_keeper_news_below_test_look($look, $times + $old, $now + 5 * 86400 + 600, $many - 50)), $many . ', told once');
	}
}

function test_site_keeper_news_below_an_entry_that_slid_down_is_counted_once()
{
	$now = 1800000000;
	$kept = site_keeper_news_below_test_look(array(), array(1 => $now), $now);
	$three = array(4 => $now + 40, 3 => $now + 30, 2 => $now + 20, 1 => $now);
	$kept = site_keeper_news_below_test_look($kept, $three, $now + 100);
	pg_assert_same(array(3, 0, false), site_keeper_news_below_test_counts($kept));
	$times = array();

	foreach (range(105, 5) as $n) {
		$times[$n] = $now + 1000 + $n;
	}

	$kept = site_keeper_news_below_test_look($kept, $times + $three, $now + 2000);
	pg_assert_same(array(50, 54, false), site_keeper_news_below_test_counts($kept), '104 new in all: 101 of now and the three that waited');
	pg_assert_same(array(50, 54, false), site_keeper_news_below_test_counts(site_keeper_news_below_test_look($kept, $times + $three, $now + 2600)));
}

function test_site_keeper_news_below_a_full_list_of_marks_counts_none_twice()
{
	$now = 1800000000;
	$kept = site_keeper_news_below_test_look(array(), array_fill_keys(range(5001, 5400), 0), $now);
	pg_assert_same(WS_KEEPER_NEWS_MARKS, count($kept['sources']['https://a.example/feed']['marks']));
	$other = array_fill_keys(range(1, 400), 0);
	$kept = site_keeper_news_below_test_look($kept, $other, $now + 600);
	pg_assert_same(array(50, 350, false), site_keeper_news_below_test_counts($kept));
	pg_assert_same(array(50, 350, false), site_keeper_news_below_test_counts(site_keeper_news_below_test_look($kept, $other, $now + 1200)));
}

function test_site_keeper_news_below_without_a_date_the_address_decides()
{
	$plain = array_fill_keys(range(1, 300), 0);
	$kept = site_keeper_news_below_test_look(array(), $plain, 1000);
	pg_assert_same(array(0, 0, false), site_keeper_news_below_test_counts(site_keeper_news_below_test_look($kept, $plain, 2000)), 'all stood there at the first look');
	pg_assert_same(array(0, 2, false), site_keeper_news_below_test_counts(site_keeper_news_below_test_look($kept, $plain + array(901 => 0, 902 => 0), 2000)));
	pg_assert_same(array(2, 0, false), site_keeper_news_below_test_counts(site_keeper_news_below_test_look($kept, array(901 => 0, 902 => 0) + $plain, 2000)), 'what they push down is known');
}

function test_site_keeper_news_below_a_feed_with_its_oldest_first()
{
	$now = 1800000000;
	$old = array_fill_keys(range(1, 140), $now - 9 * 86400);
	$kept = site_keeper_news_below_test_look(array(), $old, $now);
	$look = site_keeper_news_below_test_look($kept, $old + array_fill_keys(range(141, 150), $now + 60), $now + 600);
	pg_assert_same(array(0, 10, false), site_keeper_news_below_test_counts($look), 'no run starts for them, the row tells');
}

function test_site_keeper_news_below_the_counting_is_bounded()
{
	$now = 1800000000;
	$kept = site_keeper_news_below_test_look(array(), array(9001 => $now), $now);
	$times = array();

	foreach (range(3000, 1) as $n) {
		$times[$n] = $now + $n;
	}

	$began = microtime(true);
	$look = site_keeper_news_below_test_look($kept, $times, $now + 5000);
	pg_assert_true(microtime(true) - $began < 2, 'a long feed costs no time');
	$counted = 50 + WS_KEEPER_NEWS_BELOW;
	pg_assert_same(array(50, $counted, true), site_keeper_news_below_test_counts($look));
	pg_assert_same(WS_KEEPER_NEWS_MARKS, WS_KEEPER_FEED_ENTRIES + WS_KEEPER_NEWS_BELOW, 'every entry looked at has room for its mark');
	pg_assert_same(array(50, 0, false), site_keeper_news_below_test_counts(site_keeper_news_below_test_look($look, $times, $now + 5600, $counted)), 'told once');

	// Where the counting ended among old entries nothing new stands further down.
	$old = array_fill_keys(range(8000, 9000), $now - 9 * 86400);
	pg_assert_same(array(50, 70, false), site_keeper_news_below_test_counts(site_keeper_news_below_test_look($kept, array_slice($times, 0, 120, true) + $old, $now + 5000)));
}

function test_site_keeper_news_below_is_told()
{
	$url = 'https://a.example/feed';
	$said = function ($fell, $more) use ($url) {
		return implode("\n", ws_keeper_news_said(array('looked' => 10, 'found' => 5, 'sources' => array($url => array('bad' => '', 'fell' => $fell, 'more' => $more))) + ws_keeper_news_kept(''), array($url), 20));
	};
	pg_assert_contains('17 waiting articles left the source or were too many', $said(17, false));
	pg_assert_contains('More than 350 waiting articles left the source or were too many', $said(350, true));
	pg_assert_false(strpos($said(0, false), 'too many') !== false);
	$line = ws_assist_record_source_read(array('source' => 'web', 'name' => 'a.example', 'fell' => 350, 'more' => 1));
	pg_assert_same('More than 350 waiting articles left the source or were too many', $line['detail'][1]);
}

function test_site_keeper_news_below_an_http_article_of_an_https_feed()
{
	$feed = 'https://a.example/feed';
	pg_assert_same('https://a.example/1?x=2', ws_assist_outside_safer('http://a.example/1?x=2', array($feed)));
	pg_assert_same('http://a.example/1', ws_assist_outside_safer('http://a.example/1', array('http://a.example/feed')), 'listed as http');
	pg_assert_same('http://a.example/1', ws_assist_outside_safer('http://a.example/1', array($feed, 'http://a.example/')), 'listed as both');
	pg_assert_same('http://b.example/1', ws_assist_outside_safer('http://b.example/1', array($feed)), 'another host');
	pg_assert_same('http://a.example:8080/1', ws_assist_outside_safer('http://a.example:8080/1', array($feed)), 'a port of its own');

	$text = '<rss><channel><item><title>T</title><link>http://a.example/1</link></item></channel></rss>';
	pg_assert_same(array('named' => array(ws_keeper_news_address_mark('https://a.example/1')), 'away' => ''), ws_keeper_news_names($text, $feed, array($feed)), 'its own host is no other host to be listed');
	pg_assert_same('https://a.example/1', ws_keeper_source_parts($text, $feed, array())['parts'][1]['url'], 'the run is told the address it may ask');
	$entry = ws_keeper_feed_entries($text)[0];
	pg_assert_same(array(ws_keeper_news_entry_mark($entry)), array_values(ws_keeper_news_told_marks($text, array('https://a.example/1'))), 'an article that names it so has told it');
}

function test_site_keeper_news_below_a_listed_host_named_as_http_is_not_asked_for_again()
{
	$feed = 'https://feeds.a.example/rss';
	$text = '<rss><channel><item><title>T</title><link>http://www.b.example/1</link></item></channel></rss>';
	pg_assert_same('', ws_keeper_news_names($text, $feed, array($feed, 'https://www.b.example/'))['away'], 'listed as https, read over https');
	pg_assert_same('www.b.example', ws_keeper_news_names($text, $feed, array($feed))['away'], 'not listed');
	pg_assert_same('www.b.example', ws_keeper_news_names($text, $feed, array($feed, 'https://www.b.example/news/'))['away'], 'another part of the host is listed');
}
