<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Site keeper's duty that follows sources
 * (includes/workspace/site_keeper_news.php): what counts as new at an
 * address, the first look, a source that cannot be read, the marks that move
 * on only once a run ended well, the time a look may take, and the sources a
 * person lists.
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
require_once(__DIR__ . '/helpers/php_run.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_news.php');

/** One look over $pages (address => text, or a refusal in an array); a run that ended well was given $given, or all that waited. */
function site_keeper_news_test_look($kept, $pages, $now, $before = 'none', $step = 0, $given = null, $said = array())
{
	$given = $given ?? array_map(function ($one) {
		return $one['wait'];
	}, $kept['sources'] ?? array());
	$asked = array();
	$spent = 0;
	$out = ws_keeper_news_look($kept, array_keys($pages), $before, $now, function ($url) use ($pages, &$asked, &$spent, $step) {
		$asked[] = $url;
		$spent += $step;

		return is_array($pages[$url]) ? $pages[$url] + array('ok' => false, 'error' => '', 'text' => '') : array('ok' => true, 'refused' => '', 'error' => '', 'text' => $pages[$url]);
	}, function () use (&$spent) {
		return $spent;
	}, $given, array(), $said);

	return $out + array('asked' => $asked);
}

function site_keeper_news_test_feed($titles)
{
	$items = '';

	foreach ($titles as $id => $title) {
		$items .= '<item><guid>' . $id . '</guid><title>' . $title . '</title></item>';
	}

	return '<rss><channel>' . $items . '</channel></rss>';
}

function test_site_keeper_news_first_look_then_nothing_then_one()
{
	$a = 'https://a.example/news';
	$page = "Harbour news\nThe ferry sails again from Monday\nThe old bridge is closed for repairs";
	$first = site_keeper_news_test_look(array(), array($a => $page), 1000);
	pg_assert_same(array(), $first['new'], 'what stood there before the duty began is no news');

	$same = site_keeper_news_test_look($first['kept'], array($a => $page), 2000);
	pg_assert_same(array(), $same['new']);
	pg_assert_same(2000, $same['kept']['looked']);
	pg_assert_same(0, $same['kept']['found']);

	$one = site_keeper_news_test_look($same['kept'], array($a => "Harbour news\nA storm closes the harbour tonight\n" . substr($page, 13)), 3000);
	pg_assert_same(array($a => 1), $one['new']);
	pg_assert_same(3000, $one['kept']['found']);
}

function test_site_keeper_news_what_is_no_news()
{
	$a = 'https://a.example/';
	$kept = site_keeper_news_test_look(array(), array($a => "Updated 10:15\n12 readers online now\n5 minutes ago in Harbour\nThe ferry sails again from Monday morning at 09:30 as before"), 1000)['kept'];

	pg_assert_same(array(), site_keeper_news_test_look($kept, array($a => "Updated 10:45\n31 readers online now\n35 minutes ago in Harbour\nThe ferry sails again from Monday morning at 09:45 as before\nMenu"), 2000)['new'],
		'a clock, a counter and a word of the menu');
	pg_assert_same(array($a => 1), site_keeper_news_test_look($kept, array($a => 'The harbour council raises the ferry fare to 45 from next Monday'), 2000)['new']);

	$price = site_keeper_news_test_look(array(), array($a => 'The harbour council raises the ferry fare to 45 from next Monday'), 1000)['kept'];
	pg_assert_same(array($a => 1), site_keeper_news_test_look($price, array($a => 'The harbour council raises the ferry fare to 55 from next Monday'), 2000)['new'], 'a figure in a sentence is news');
}

function test_site_keeper_news_marks_wait_for_the_run()
{
	$a = 'https://a.example/feed';
	$first = site_keeper_news_test_look(array(), array($a => site_keeper_news_test_feed(array(1 => 'One'))), 1000)['kept'];
	$two = array($a => site_keeper_news_test_feed(array(2 => 'Two', 1 => 'One')));
	$found = site_keeper_news_test_look($first, $two, 2000)['kept'];

	pg_assert_same(array($a => 1), site_keeper_news_test_look($found, $two, 3000, 'badly')['new'], 'a run that failed told nothing: the same news again');
	pg_assert_same(array($a => 1), site_keeper_news_test_look($found, $two, 3000, 'none')['new'], 'so does a start that wrote no run');
	pg_assert_same(array(), site_keeper_news_test_look($found, $two, 3000, 'well')['new']);

	$third = site_keeper_news_test_look($found, array($a => site_keeper_news_test_feed(array(3 => 'Three', 2 => 'Two', 1 => 'One'))), 3000, 'well');
	pg_assert_same(array($a => 1), $third['new'], 'only what came since');

	$works = site_keeper_news_test_look($found, $two, 3000, 'open');
	pg_assert_same(array(), $works['asked'], 'while the run works nothing is asked');
	pg_assert_same($found, $works['kept']);
}

/** A feed of entries (number => time), the newest first. */
function site_keeper_news_test_dated($times)
{
	arsort($times);

	return '<rss><channel>' . implode('', array_map(function ($n, $at) {
		return '<item><title>Matter ' . $n . '</title><link>https://a.example/feed/' . $n . '</link><pubDate>' . gmdate('D, d M Y H:i:s', $at) . ' GMT</pubDate></item>';
	}, array_keys($times), $times)) . '</channel></rss>';
}

/** What a run reads of a feed: the numbers of its entries, and their marks. */
function site_keeper_news_test_read($text, $kept)
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_news_read.php');
	$source = ws_keeper_source_parts($text, 'https://a.example/feed', $kept['sources']['https://a.example/feed']['wait']);

	return array(array_map(function ($part) {
		return (int) substr($part['url'], 23);
	}, array_values($source['parts'])), $source['given'], $source['left']);
}

// A duty of every week: what found no room is older than the look before by the next one, and waits all the same.
function test_site_keeper_news_a_weekly_duty_loses_no_entry()
{
	$a = 'https://a.example/feed';
	$week = 7 * 86400;
	$now = 1800000000;
	$kept = site_keeper_news_test_look(array(), array($a => site_keeper_news_test_dated(array(100 => $now - 86400))), $now)['kept'];
	$times = array(100 => $now - 86400);

	foreach (range(1, 14) as $n) {
		$times[$n] = $now + $n * 3600;
	}

	$first = site_keeper_news_test_look($kept, array($a => site_keeper_news_test_dated($times)), $now + $week);
	list($read, $given, $left) = site_keeper_news_test_read(site_keeper_news_test_dated($times), $first['kept']);
	pg_assert_same(array(14, range(1, 10), 4), array($first['new'][$a], $read, $left), 'the oldest first');

	// One entry comes in the second week; the four held back go before it, one that slid back into the feed is no news.
	$times += array(15 => $now + $week + 3600, 99 => $now - 30 * 86400);
	$second = site_keeper_news_test_look($first['kept'], array($a => site_keeper_news_test_dated($times)), $now + 2 * $week, 'well', 0, array($a => $given));
	list($read, $given) = site_keeper_news_test_read(site_keeper_news_test_dated($times), $second['kept']);
	pg_assert_same(array(5, array(11, 12, 13, 14, 15)), array($second['new'][$a], $read));

	$third = site_keeper_news_test_look($second['kept'], array($a => site_keeper_news_test_dated($times)), $now + 3 * $week, 'well', 0, array($a => $given));
	pg_assert_same(array(array(), 0), array($third['new'], $third['kept']['sources'][$a]['fell']), 'each was given once');

	// A run that failed, one that was not written, and one that never opened the source gave nothing.
	foreach (array(array('badly', $given), array('none', array()), array('well', array())) as $ended) {
		pg_assert_same(5, site_keeper_news_test_look($second['kept'], array($a => site_keeper_news_test_dated($times)), $now + 3 * $week, $ended[0], 0, array($a => $ended[1]))['new'][$a] ?? 0, $ended[0]);
	}
}

// What cannot be read now, and what the look had no time for, waits on and starts no run.
function test_site_keeper_news_what_waits_outlasts_a_source_that_is_down()
{
	$a = 'https://a.example/feed';
	$first = site_keeper_news_test_look(array(), array($a => site_keeper_news_test_feed(array(1 => 'One'))), 1000)['kept'];
	$two = array($a => site_keeper_news_test_feed(array(2 => 'Two', 1 => 'One')));
	$found = site_keeper_news_test_look($first, $two, 2000)['kept'];
	$down = site_keeper_news_test_look($found, array($a => array('refused' => 'failed')), 3000, 'well', 0, array());
	pg_assert_same(array(array(), $found['sources'][$a]['wait']), array($down['new'], $down['kept']['sources'][$a]['wait']));
	pg_assert_same(array($a => 1), site_keeper_news_test_look($down['kept'], $two, 4000)['new']);

	$late = site_keeper_news_test_look($found, array('https://b.example/' => 'x', $a => $two[$a]), 3000, 'none', WS_KEEPER_NEWS_TIME)['kept'];
	pg_assert_same($found['sources'][$a]['wait'], $late['sources'][$a]['wait']);
}

// The list is bounded; what falls off it, or leaves the feed unread, is counted until a run's record names it.
function test_site_keeper_news_what_falls_off_is_counted()
{
	$a = 'https://a.example/feed';
	$now = 1800000000;
	$kept = site_keeper_news_test_look(array(), array($a => site_keeper_news_test_dated(array(100 => $now))), $now)['kept'];
	$times = array(100 => $now);

	foreach (range(1, 60) as $n) {
		$times[$n] = $now + $n * 60;
	}

	$look = site_keeper_news_test_look($kept, array($a => site_keeper_news_test_dated($times)), $now + 7200)['kept'];
	list($read, $given) = site_keeper_news_test_read(site_keeper_news_test_dated($times), $look);
	pg_assert_same(array(WS_KEEPER_NEWS_WAITING, 10, range(11, 20)), array(count($look['sources'][$a]['wait']), $look['sources'][$a]['fell'], $read), 'the oldest fall off');
	pg_assert_same($look, ws_keeper_news_kept(ws_keeper_news_pack($look)), 'the count is kept in the row');

	$gone = array_diff_key($times, array(21 => 1, 22 => 1, 23 => 1));
	$next = site_keeper_news_test_look($look, array($a => site_keeper_news_test_dated($gone)), $now + 9000, 'well', 0, array($a => $given), array($a => 10))['kept'];
	pg_assert_same(array(37, 3), array(count($next['sources'][$a]['wait']), $next['sources'][$a]['fell']), 'the ten were told; three left the feed unread');
	pg_assert_same(3, site_keeper_news_test_look($next, array($a => site_keeper_news_test_dated($gone)), $now + 9900, 'badly')['kept']['sources'][$a]['fell'], 'untold, they stay');

	foreach (array('We are working on the site, come back soon', '<rss><channel></channel></rss>') as $once) {
		$page = site_keeper_news_test_look($next, array($a => $once), $now + 9900);
		pg_assert_same(array(array(), 'empty', 37, 3), array($page['new'], $page['kept']['sources'][$a]['bad'], count($page['kept']['sources'][$a]['wait']), $page['kept']['sources'][$a]['fell']), 'an answer without entries drops nothing the first time');
		pg_assert_same(array($a => 37), site_keeper_news_test_look($page['kept'], array($a => site_keeper_news_test_dated($gone)), $now + 9920)['new']);
	}

	$moved = array($a => 'The feed moved and this page stands here now');
	$page = site_keeper_news_test_look(site_keeper_news_test_look($next, $moved, $now + 9900)['kept'], $moved, $now + 9930)['kept'];
	pg_assert_same(40, $page['sources'][$a]['fell'], 'a page in the place of the feed loses them all');
	pg_assert_same(40, site_keeper_news_test_look($page, array($a => 'Another line of the page is in its place'), $now + 9950)['kept']['sources'][$a]['fell'], 'a page\'s own lines are not counted');
}

// More sources have something new than one run is given: each has its turn, a quiet one beside busy ones too.
function test_site_keeper_news_a_quiet_source_has_its_turn()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_news_read.php');
	$now = 1800000000;
	$times = array_fill_keys(array('https://b1.example/f', 'https://b2.example/f', 'https://b3.example/f', 'https://b4.example/f', 'https://b5.example/f', 'https://b6.example/f', 'https://b7.example/f', 'https://quiet.example/f'), array(0 => $now));
	$kept = site_keeper_news_test_look(array(), array_map('site_keeper_news_test_dated', $times), $now)['kept'];
	$given = $came = $read = array();

	foreach (range(1, 45) as $day) {
		foreach ($times as $url => $entries) {
			$quiet = strpos($url, 'quiet') !== false;

			foreach ($quiet ? (($day % 10 === 1) ? array(1) : array()) : range(1, 5) as $n) {
				$times[$url][$day * 10 + $n] = $now + $day * 86400 - 3600 + $n;
				$came[] = $quiet ? $day : 0;
			}

			$times[$url] = array_slice($times[$url], -40, null, true);
		}

		$pages = array_map('site_keeper_news_test_dated', $times);
		$kept = site_keeper_news_test_look($kept, $pages, $now + $day * 86400, 'well', 0, $given)['kept'];
		$given = array();

		foreach (ws_keeper_sources_new($kept['sources'], array_keys($pages))[0] as $url) {
			$given[$url] = array_slice($kept['sources'][$url]['wait'], 0, WS_KEEPER_SOURCE_ITEMS);

			if (strpos($url, 'quiet') !== false) {
				$read[] = $day;
			}
		}
	}

	$came = array_values(array_filter($came));
	pg_assert_same(count($came), count($read), 'each entry of the quiet one was read');
	pg_assert_true(max(array_map(function ($was, $then) {
		return $then - $was;
	}, $came, $read)) <= 1, 'a day later at most');
}

// Six sources, five of them always busy: the sixth is read by the second run.
function test_site_keeper_news_the_sixth_source_is_read_by_the_second_run()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_news_read.php');
	$urls = array_map(function ($n) {
		return 'https://p' . $n . '.example/f';
	}, range(1, 6));
	$pages = function ($day) use ($urls) {
		return array_combine($urls, array_map(function ($n) use ($day) {
			$last = ($n === 6) ? min(1, $day) : $day * 9;

			return site_keeper_news_test_feed(array_reverse(array_combine(range(0, $last), range(0, $last)), true));
		}, range(1, 6)));
	};
	$kept = site_keeper_news_test_look(array(), $pages(0), 1000)['kept'];
	$kept = site_keeper_news_test_look($kept, $pages(1), 2000)['kept'];
	list($first, $later) = ws_keeper_sources_new($kept['sources'], $urls);
	pg_assert_same(array(array_slice($urls, 0, 5), 1), array($first, $later));
	$kept = site_keeper_news_test_look($kept, $pages(2), 3000, 'well', 0, array_fill_keys($first, array()))['kept'];
	pg_assert_same($urls[5], ws_keeper_sources_new($kept['sources'], $urls)[0][0]);
}

// A page with 25 new matters: ten a run, each once, and what leaves the page before its turn is counted.
function test_site_keeper_news_a_page_loses_no_matter_silently()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_news_read.php');
	$a = 'https://a.example/news';
	$old = 'What stood on the page from the first day on';
	$lines = array_map(function ($n) {
		return 'Pier ' . $n . ' of the old harbour opens again tonight, says the council';
	}, range(101, 125));
	$page = implode("\n", array_merge($lines, array($old)));
	$kept = site_keeper_news_test_look(array(), array($a => $old), 1000)['kept'];
	$given = array();
	$read = array();

	foreach (array(10, 10, 5) as $run => $most) {
		$kept = site_keeper_news_test_look($kept, array($a => $page), 2000 + $run, 'well', 0, $given)['kept'];
		$source = ws_keeper_source_parts($page, $a, $kept['sources'][$a]['wait']);
		$raw = array_map(function ($line) {
			return array('part' => 1, 'title' => '', 'facts' => array(array('fact' => 'It opens.', 'quote' => $line)));
		}, array_slice($source['lines'], 0, 10));
		$all = ws_keeper_source_checked($raw, $source)['items'];
		$given = array($a => ws_keeper_source_given(ws_keeper_source_reached($source, $raw, $all), $all, $all));
		$read = array_merge($read, array_column(array_merge(...array_column($all, 'facts')), 'quote'));
		pg_assert_same($most, count($all));

		if ($run === 0) {
			$gone = site_keeper_news_test_look($kept, array($a => implode("\n", array_slice($lines, 0, 12))), 3000, 'well', 0, $given)['kept'];
			pg_assert_same(array(2, 13), array(count($gone['sources'][$a]['wait']), $gone['sources'][$a]['fell']), 'thirteen it held back left the page');
			pg_assert_same($gone, ws_keeper_news_kept(ws_keeper_news_pack($gone)));
			$late = site_keeper_news_test_look($gone, array($a => $old), 4000, 'badly', 0, array())['kept'];
			pg_assert_same(15, $late['sources'][$a]['fell'], 'and two more at a later look');
		}
	}

	pg_assert_same($lines, $read, 'each once, in the order of the page');
	$last = site_keeper_news_test_look($kept, array($a => $old), 3000, 'well', 0, $given)['kept']['sources'][$a];
	pg_assert_same(array(array(), 0, false), array($last['wait'], $last['fell'], $last['held']));
}

// The reader failed on it, or its run failed: it had its turn, the others go before it.
function test_site_keeper_news_a_source_that_was_tried_had_its_turn()
{
	$a = 'https://a.example/feed';
	$one = array($a => site_keeper_news_test_feed(array(1 => 'One')));
	$two = array($a => site_keeper_news_test_feed(array(2 => 'Two', 1 => 'One')));
	$kept = site_keeper_news_test_look(array(), $one, 1000)['kept'];
	pg_assert_same(0, $kept['sources'][$a]['turn']);
	$kept = site_keeper_news_test_look($kept, $two, 2000)['kept'];
	pg_assert_same(2000, $kept['sources'][$a]['turn'], 'since then it waits');
	pg_assert_same(2000, site_keeper_news_test_look($kept, $two, 3000, 'well', 0, array())['kept']['sources'][$a]['turn'], 'a run never opened it');
	$tried = site_keeper_news_test_look($kept, $two, 3000, 'badly', 0, array($a => array()))['kept']['sources'][$a];
	pg_assert_same(array(3000, 1), array($tried['turn'], count($tried['wait'])), 'tried for nothing');
	pg_assert_same(0, site_keeper_news_test_look($kept, $two, 3000, 'well')['kept']['sources'][$a]['turn'], 'nothing waits any more');
}

// An entry that came while its feed was down for a week is no old one when the feed is back.
function test_site_keeper_news_what_came_while_a_feed_was_down()
{
	$a = 'https://a.example/feed';
	$day = 86400;
	$now = 1800000000;
	$kept = site_keeper_news_test_look(array(), array($a => site_keeper_news_test_dated(array(1 => $now))), $now)['kept'];

	foreach (range(1, 7) as $n) {
		$kept = site_keeper_news_test_look($kept, array($a => array('refused' => 'failed')), $now + $n * $day)['kept'];
	}

	pg_assert_same(array($a => 1), site_keeper_news_test_look($kept, array($a => site_keeper_news_test_dated(array(1 => $now, 2 => $now + $day, 3 => $now - 9 * $day))), $now + 8 * $day)['new'], 'the one of the second day, not the one that slid back');
}

function test_site_keeper_news_a_corrected_title_and_an_old_entry_are_not_new()
{
	$a = 'https://a.example/feed';
	$kept = site_keeper_news_test_look(array(), array($a => site_keeper_news_test_feed(array(1 => 'Fery sails'))), 1000)['kept'];
	pg_assert_same(array(), site_keeper_news_test_look($kept, array($a => site_keeper_news_test_feed(array(1 => 'Ferry sails'))), 2000)['new']);

	$entry = function ($title, $hour) {
		return '<rss><item><title>' . $title . '</title><link>https://a.example/ferry</link><pubDate>Mon, 28 Dec 2026 ' . $hour . ':00:00 GMT</pubDate></item></rss>';
	};
	$told = site_keeper_news_test_look(array(), array($a => $entry('Fery', '09')), 1000)['kept'];
	pg_assert_same(array(array(), array($a => 1)), array(site_keeper_news_test_look($told, array($a => $entry('Ferry', '09')), 2000)['new'], site_keeper_news_test_look($told, array($a => $entry('Ferry', '11')), 2000)['new']),
		'an entry is known by its address and time: published anew it is new');

	$now = gmmktime(12, 0, 0, 12, 28, 2026);
	$kept['looked'] = $now - 1800;
	$kept['sources'][$a]['at'] = $kept['sources'][$a]['good'] = $now - 1800;
	$back = '<rss><item><guid>0</guid><title>Zero</title><pubDate>Mon, 21 Dec 2026 10:00:00 GMT</pubDate></item></rss>';
	pg_assert_same(array(), site_keeper_news_test_look($kept, array($a => $back), $now)['new'], 'an old entry that slid back into the feed');
}

function test_site_keeper_news_a_source_that_cannot_be_read()
{
	$a = 'https://a.example/';
	$b = 'https://b.example/';
	$kept = site_keeper_news_test_look(array(), array($a => 'The ferry sails again from Monday', $b => 'Tea week begins in the old town'), 1000)['kept'];
	$down = site_keeper_news_test_look($kept, array($a => array('refused' => 'failed'), $b => 'Tea week begins in the old town'), 2000);

	pg_assert_same(array(), $down['new'], 'a source that is down is no change');
	pg_assert_same('failed', $down['kept']['sources'][$a]['bad']);
	pg_assert_same('', $down['kept']['sources'][$b]['bad']);
	pg_assert_same(array(), site_keeper_news_test_look($down['kept'], array($a => 'The ferry sails again from Monday', $b => 'Tea week begins in the old town'), 3000)['new'], 'back again as it was: nothing new');

	$empty = site_keeper_news_test_look($kept, array($a => '', $b => 'Tea week begins in the old town'), 2000);
	pg_assert_same('empty', $empty['kept']['sources'][$a]['bad'], 'a page that only a browser fills has no text');

	$quiet = site_keeper_news_test_look(array(), array($a => '<rss><channel></channel></rss>'), 1000)['kept'];
	pg_assert_same(array($a => 1), site_keeper_news_test_look($quiet, array($a => site_keeper_news_test_feed(array(1 => 'One'))), 2000)['new'], 'the first entry of a feed that was empty');

	$first = site_keeper_news_test_look(array(), array($a => array('refused' => 'status')), 1000)['kept'];
	pg_assert_same(array(), site_keeper_news_test_look($first, array($a => 'The ferry sails again from Monday'), 2000)['new'], 'its first look is the first that could read it');
}

function test_site_keeper_news_the_time_of_a_look()
{
	$pages = array();

	for ($n = 0; $n < 6; $n++) {
		$pages['https://s' . $n . '.example/'] = 'The ferry sails again from Monday, says paper number ' . $n;
	}

	$first = site_keeper_news_test_look(array(), $pages, 1000, 'none', 8);
	pg_assert_same(array('https://s0.example/', 'https://s1.example/', 'https://s2.example/'), $first['asked'], 'slow sources do not hold the site\'s job up');
	$second = site_keeper_news_test_look($first['kept'], $pages, 2000, 'none', 8);
	pg_assert_same(array('https://s3.example/', 'https://s4.example/', 'https://s5.example/'), $second['asked'], 'those left out come first the next time');
}

function test_site_keeper_news_what_is_kept_is_bounded()
{
	$pages = $more = array();

	for ($n = 0; $n < WS_ASSIST_OUTSIDE_WEB_MAX; $n++) {
		$url = 'https://' . str_repeat('s', 40) . $n . '.example/' . str_repeat('p', 420);
		$pages[$url] = $more[$url] = '';

		for ($line = 0; $line < 900; $line++) {
			$pages[$url] .= 'The ferry sails again from Monday, line ' . $line . ' of paper ' . $n . "\n";
			$more[$url] .= 'The bridge is closed since Tuesday, line ' . $line . ' of paper ' . $n . "\n";
		}
	}

	$found = site_keeper_news_test_look(site_keeper_news_test_look(array(), $pages, 1000)['kept'], $more, 2000)['kept'];

	foreach (array_keys($found['sources']) as $url) {
		for ($n = 0; $n < WS_KEEPER_FEED_ENTRIES; $n++) {
			$found['sources'][$url]['named'][] = ws_keeper_news_address_mark($url . $n);
		}
	}

	pg_assert_true(strlen(ws_keeper_news_pack($found)) <= 65535, 'ten full sources fit the row: ' . strlen(ws_keeper_news_pack($found)));
	pg_assert_same($found, ws_keeper_news_kept(ws_keeper_news_pack($found)), 'and are read back as they were');
	pg_assert_same(array(), site_keeper_news_test_look($found, $more, 3000, 'well')['new']);
}

// The addresses a feed names: on its own host they open, elsewhere the duty's row says where they lie.
function test_site_keeper_news_the_articles_a_feed_names()
{
	$ran = site_keeper_news_test_run(<<<'PHP'
$items = function ($links) { return array('body' => '<rss><channel>' . implode('', array_map(function ($link) { return '<item><title>T</title><link>' . $link . '</link></item>'; }, $links)) . '</channel></rss>', 'headers' => array('content-type' => 'application/rss+xml')); };
$old = 'http://c.example/feed.xml'; $duty['web'] = array($a, $b, $old);
$web[$b] = $items(array('https://b.example/2026/storm?id=1&amp;x=2', 'https://b.example/x/../admin', 'https://cdn.example/9', 'http://b.example/plain', 'https://b.example:8443/port'));
$web[$old] = $items(array('http://c.example/1'));
$out['before a look'] = ws_keeper_news_named_by($duty, 'https://b.example/2026/storm?id=1&x=2');
$start(1000);
foreach (array('named' => 'https://b.example/2026/storm?id=1&x=2', 'not named' => 'https://b.example/2026/other', 'another query' => 'https://b.example/2026/storm?id=2', 'under it' => 'https://b.example/2026/storm/more', 'climbs' => 'https://b.example/x/../admin',
	'another host' => 'https://cdn.example/9', 'http of a listed https' => 'http://b.example/plain', 'another port' => 'https://b.example:8443/port', 'http as listed' => 'http://c.example/1', 'its https' => 'https://c.example/1') as $what => $url) { $out[$what] = ws_keeper_news_named_by($duty, $url); }
$out['another duty'] = ws_keeper_news_named_by(array('ready' => 'blog') + $duty, 'https://c.example/1');
$out['taken off the list'] = ws_keeper_news_named_by(array('web' => array($a)) + $duty, 'https://c.example/1');
$web[$b] = $items(array('https://b.example/2026/next')); $start(3000);
$out['no longer in the feed'] = ws_keeper_news_named_by($duty, 'https://b.example/2026/storm?id=1&x=2');
$web[$b] = $items(array('https://cdn.example/9', 'https://cdn.example/10')); $pdo->exec("DELETE FROM ws_flow_runs"); $start(5000);
$away = function () use ($b) { return ws_keeper_news_kept($GLOBALS['rows']['ws_site_keeper_news_a'])['sources'][$b]['away']; };
$out['away'] = $away();
$duty['web'][] = 'https://cdn.example/'; $start(7000); $out['listed since'] = $away();
PHP
	);

	if ($ran === null) {
		return;
	}

	$b = 'https://b.example/feed';
	pg_assert_same(array('before a look' => '', 'named' => $b, 'not named' => '', 'another query' => '', 'under it' => '', 'climbs' => '', 'another host' => '', 'http of a listed https' => $b, 'another port' => '',
		'http as listed' => 'http://c.example/feed.xml', 'its https' => 'http://c.example/feed.xml', 'another duty' => '', 'taken off the list' => '', 'no longer in the feed' => '', 'away' => 'cdn.example', 'listed since' => ''), $ran);
	pg_assert_contains('cdn.example', ws_keeper_news_said(array('looked' => 10, 'found' => 5, 'sources' => array($b => array('bad' => '', 'away' => 'cdn.example'))) + ws_keeper_news_kept(''), array($b), 20)[1]);
}

function test_site_keeper_news_a_source_taken_away_is_forgotten()
{
	$kept = site_keeper_news_test_look(array(), array('https://a.example/' => 'The ferry sails again', 'https://b.example/' => 'Tea week begins today'), 1000)['kept'];

	pg_assert_same(array('https://b.example/'), array_keys(site_keeper_news_test_look($kept, array('https://b.example/' => 'Tea week begins today'), 2000)['kept']['sources']));
	pg_assert_same(array(), site_keeper_news_test_look($kept, array('https://b.example/' => 'Tea week begins today', 'https://c.example/' => 'Snow closes the pass road'), 2000)['new'], 'a source added later begins with its own first look');
}

/** Runs $script over a keeper whose duty "a" (flow 8) follows two addresses, with the real fetch and its guards. */
function site_keeper_news_test_run($script)
{
	if (!extension_loaded('pdo_sqlite')) {
		return null;
	}

	$ran = pg_test_php_run('define("PG_FUNCTIONS_DIR", $pg_dir); require $pg_dir . "/../tests/helpers/sqlite.php";' . "\n" . <<<'PHP'
$pdo = pg_test_sqlite();
$pdo->exec("CREATE TABLE ws_flow_runs (id INTEGER PRIMARY KEY AUTOINCREMENT, flow_id INTEGER, status TEXT, started_at INTEGER)");
$pdo->exec("CREATE TABLE ws_assist_jobs (id INTEGER PRIMARY KEY AUTOINCREMENT, flow_id INTEGER, run_id INTEGER, actor_id INTEGER, status TEXT, outcome TEXT DEFAULT '', log TEXT DEFAULT '', config TEXT DEFAULT '', created_at INTEGER)");
$pdo->exec("CREATE TABLE config_text (name TEXT, value TEXT)");
function pg_schema_has() { return true; }
function db_q($sql, $values) { $made = $GLOBALS['pdo']->prepare($sql); return $made->execute($values); }
$pdo->exec("CREATE TABLE ws_ai_changes (id INTEGER PRIMARY KEY AUTOINCREMENT, assist_job_id INTEGER, requested_by INTEGER, action TEXT, status TEXT, fields TEXT)");
$rows = array(); $asked = array(); $web = array();
function e($text) { return str_replace("'", "''", (string) $text); }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function db_items($sql) { return $GLOBALS['pdo']->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { return db_items($sql)[0] ?? null; }
function db_value($sql) { return $GLOBALS['pdo']->query($sql)->fetchColumn(); }
function pg_config_text($name) { return $GLOBALS['rows'][$name] ?? ''; }
function ws_keeper_text_now($name) { return pg_config_text($name); }
function pg_config_text_claim($name, $was, $value) { if (($GLOBALS['rows'][$name] ?? '') !== $was) { return false; } $GLOBALS['rows'][$name] = $value; return true; }
function ws_link_preview_url_allowed($url) { return strpos($url, 'inside.example') === false; }
function ws_link_preview_redirect_target($to, $from) { return $to; }
function api_http_request($method, $url, $options) { $GLOBALS['asked'][] = $url; $page = $GLOBALS['web'][$url] ?? array('status' => 0, 'error' => 'timed out'); return $page + array('status' => 200, 'headers' => array('content-type' => 'text/html; charset=utf-8'), 'body' => ''); }
require $pg_dir . '/includes/fn/site_keeper_number.php';
require $pg_dir . '/includes/workspace/assist_outside.php';
// The keeper's record and permission have their own tests.
function ws_site_keeper() { return array(); }
function ws_keeper_permission($keeper) { return array('allowed' => $GLOBALS['duty']); }
function ws_keeper_plan_duty($plan, $key) { return ($plan['key'] === $key) ? $plan : null; }
function ws_site_keeper_duty_of($graph) { return $graph['key']; }
define('WS_KEEPER_NEWS', 'news');
preg_match('/^function ws_site_keeper_works\(.*?^}/ms', (string) file_get_contents($pg_dir . '/includes/workspace/site_keeper_wakes.php'), $works); eval($works[0]);
eval(preg_replace('/^<\?php|^\s*require_once\([^;]*site_keeper_(?:wakes|plan|permission|allowance)\.php[^;]*;$/m', '', (string) file_get_contents($pg_dir . '/includes/workspace/site_keeper_news.php')));
$a = 'https://a.example/news'; $b = 'https://b.example/feed';
$duty = array('key' => 'a', 'ready' => 'news', 'web' => array($a, $b));
$page = function ($lines) { return array('body' => '<html><body><script>var t = ' . count($lines) . ';</script><p>' . implode('</p><p>', $lines) . '</p></body></html>'); };
$feed = function ($titles) { $out = ''; foreach ($titles as $id => $title) { $out .= '<item><guid>' . $id . '</guid><title>' . $title . '</title></item>'; } return array('body' => '<rss><channel>' . $out . '</channel></rss>', 'headers' => array('content-type' => 'application/rss+xml')); };
$start = function ($now, $fill = array()) { return ws_keeper_news_waits(8, array('key' => 'a'), $fill, $now); };
$job = function ($at, $status, $outcome = '', $log = '', $given = null) use ($pdo) { $given = $given ?? array_map(function ($one) { return $one['wait']; }, ws_keeper_news_kept($GLOBALS['rows']['ws_site_keeper_news_a'] ?? '')['sources']); $pdo->exec("INSERT INTO ws_flow_runs (flow_id, status, started_at) VALUES (8, '" . (($status === 'running') ? 'running' : 'done') . "', $at)"); $pdo->exec("INSERT INTO ws_assist_jobs (flow_id, run_id, actor_id, status, outcome, log, config, created_at) VALUES (8, " . $pdo->lastInsertId() . ", " . PG_SITE_KEEPER_ID . ", '$status', '$outcome', '$log', '" . json_encode(array('news_given' => $given)) . "', $at)"); };
$web = array($a => $page(array('The ferry sails again from Monday')), $b => $feed(array(1 => 'Tea week begins')));
$out = array();
PHP
		. "\n" . $script . "\n" . 'echo json_encode($out);');

	if ($ran !== null) {
		pg_assert_false(is_array($ran) && isset($ran['error']), substr((string) ($ran['error'] ?? ''), 0, 1500));
	}

	return $ran;
}

function test_site_keeper_news_starts_a_run_only_for_news()
{
	$out = site_keeper_news_test_run(<<<'PHP'
$out['first'] = $start(1000);
$out['nothing new'] = $start(2800);
$web[$b] = $feed(array(2 => 'Snow closes the pass', 1 => 'Tea week begins'));
$out['one new'] = $start(4600);
$job(4660, 'running'); $asked = array();
$out['at work'] = array($start(6400), $asked);
$pdo->exec("UPDATE ws_flow_runs SET status = 'done'"); $pdo->exec("UPDATE ws_assist_jobs SET status = 'failed', outcome = 'failed'");
$out['it failed'] = $start(8200);
$job(8260, 'done', 'changed', '[{"kind":"stopped"}]');
$out['it was cut'] = $start(10000);
$job(10060, 'waiting', '');
$out['its draft waits for a person'] = $start(11800);
$web[$b] = $feed(array(3 => 'A new pier opens', 2 => 'Snow closes the pass', 1 => 'Tea week begins')); $web[$a] = $page(array('A storm closes the harbour tonight', 'The ferry sails again from Monday'));
$out['both new'] = $start(12000); $job(12060, 'done', 'nothing', '', array($a => ws_keeper_news_kept($rows['ws_site_keeper_news_a'])['sources'][$a]['wait']));
$out['one could not be read'] = array($start(13000), array_map('count', array_column(ws_keeper_news_kept($rows['ws_site_keeper_news_a'])['sources'], 'wait')));
$job(13060, 'done', 'nothing'); $start(13500);
$web[$b] = $feed(array(5 => 'Two', 4 => 'One', 3 => 'A new pier opens')); $start(13510); $wait = ws_keeper_news_kept($rows['ws_site_keeper_news_a'])['sources'][$b]['wait'];
$job(13512, 'done', 'nothing', '', array($b => array($wait[0])));
$out['one was not given'] = array($start(13520), ws_keeper_news_kept($rows['ws_site_keeper_news_a'])['sources'][$b]['wait'] === array($wait[1]));
$job(13522, 'done', 'nothing'); $out['then it was'] = $start(13530);
$asked = array();
$out['others'] = array($start(13600, array('by_hand' => true)), $start(13600, array('event' => 'order.created')), $start(13600, array('start_key' => 'wake:3')), $asked);
$duty['ready'] = '';
$out['another duty'] = array($start(13600), $asked);
$duty = array('ready' => 'news', 'web' => array()) + $duty;
$out['no address'] = $start(13600);
foreach (array('news_a', 'news_gone', 'stops') as $row) { $pdo->exec("INSERT INTO config_text VALUES ('ws_site_keeper_$row', 'x')"); }
ws_keeper_news_tidy(array('a', 'b')); $out['a duty is removed'] = array_column(db_items('SELECT name FROM config_text ORDER BY name'), 'name');
ws_keeper_news_tidy(array()); $out['the keeper is removed'] = array_column(db_items('SELECT name FROM config_text ORDER BY name'), 'name');
PHP
	);

	if ($out === null) {
		return;
	}

	$nothing = 'Nothing new at the addresses it follows.';
	pg_assert_same(array(
		'first'                        => $nothing,
		'nothing new'                  => $nothing,
		'one new'                      => '',
		'at work'                      => array('The run before is still at work.', array()),
		'it failed'                    => '',
		'it was cut'                   => '',
		'its draft waits for a person' => $nothing,
		'both new'                     => '',
		'one could not be read'        => array('', array(0, 1)),
		'one was not given'            => array('', true),
		'then it was'                  => $nothing,
		'others'                       => array('', '', '', array()),
		'another duty'                 => array('', array()),
		'no address'                   => 'It has no address to follow.',
		'a duty is removed'            => array('ws_site_keeper_news_a', 'ws_site_keeper_stops'),
		'the keeper is removed'        => array('ws_site_keeper_stops'),
	), $out);
}

// It wrote of the first matter, then failed: the second comes again alone.
function test_site_keeper_news_a_run_that_wrote_and_then_failed()
{
	$out = site_keeper_news_test_run(<<<'PHP'
$entry = function ($n) { return '<item><title>Matter ' . $n . '</title><link>https://b.example/feed/' . $n . '?a=1&amp;b=2</link></item>'; };
$items = function ($list) use ($entry) { return array('body' => '<rss><channel>' . implode('', array_map($entry, $list)) . '</channel></rss>', 'headers' => array('content-type' => 'application/rss+xml')); };
$waits = function () use ($b) { return count(ws_keeper_news_kept($GLOBALS['rows']['ws_site_keeper_news_a'])['sources'][$b]['wait']); };
$wrote = function ($status, $n) use ($pdo) { $pdo->prepare("INSERT INTO ws_ai_changes (assist_job_id, requested_by, action, status, fields) SELECT MAX(id), ?, 'create', ?, ? FROM ws_assist_jobs")->execute(array(PG_SITE_KEEPER_ID, $status, json_encode(array(array('name' => 'form', 'from' => null, 'to' => 4), array('name' => 'answers', 'from' => null, 'to' => array('headline' => 'Matter ' . $n, 'body' => '<p>Sources: <a href="https://b.example/feed/' . $n . '?a=1&amp;b=2">b</a></p>')))))); };
$web[$b] = $items(array(1)); $start(1000);
$web[$b] = $items(array(3, 2, 1)); $start(2800); $out['two new'] = $waits();
$job(2860, 'failed', 'failed'); $wrote('applied', 3); $wrote('dismissed', 2);
$out['texts'] = array_map(function ($one) { return array_keys($one); }, ws_keeper_news_texts('1 = 1'));
$out['the other alone'] = array($start(4600), $waits());
$job(4660, 'done', 'changed'); $wrote('pending', 2);
$out['both told'] = $start(6400) !== '';
$web[$b] = $items(array(3, 2)); $out['and later'] = $start(8200) !== '';
PHP
	);

	if ($out !== null) {
		pg_assert_same(array('two new' => 2, 'texts' => array(array('headline', 'body')), 'the other alone' => array('', 1), 'both told' => true, 'and later' => true), $out);
	}
}

function test_site_keeper_news_sources_that_misbehave()
{
	$out = site_keeper_news_test_run(<<<'PHP'
$bad = function () use ($a) { return ws_keeper_news_kept($GLOBALS['rows']['ws_site_keeper_news_a'])['sources'][$a]['bad']; };
$start(1000); $now = 1000;
$try = function ($answer) use (&$web, &$now, $a, $start, $bad) { $web[$a] = $answer; $now += 1800; return array($start($now) !== '', $bad()); };
$out['down'] = $try(array('status' => 0, 'error' => 'timed out'));
$out['gone'] = $try(array('status' => 404));
$out['a picture'] = $try(array('headers' => array('content-type' => 'image/png'), 'body' => "\x89PNG"));
$out['bytes named text'] = $try(array('headers' => array('content-type' => 'text/plain'), 'body' => "MZ\0\0"));
$out['moved away'] = $try(array('status' => 301, 'headers' => array('location' => 'https://elsewhere.example/news')));
$out['moved inside the network'] = $try(array('status' => 302, 'headers' => array('location' => 'http://inside.example/admin')));
$out['asked elsewhere'] = array_values(array_filter($asked, function ($url) { return !preg_match('#^https://[ab]\.example/#', $url); }));
$out['filled by the browser'] = $try(array('body' => '<html><body><div id="app"></div><script>go()</script></body></html>'));
$out['back as it was'] = $try($page(array('The ferry sails again from Monday')));
$out['five megabytes'] = $try(array('body' => '<p>The ferry sails again from Monday</p>' . str_repeat('<!-- x -->', 500000)));
$long = '<p>A storm closes the harbour tonight</p><p>The ferry sails again from Monday</p>'; for ($n = 0; strlen($long) < 5000000; $n++) { $long .= '<p>An older story of the harbour, number ' . $n . '</p>'; }
$out['five megabytes with news'] = $try(array('body' => $long));
$out['row'] = strlen($rows['ws_site_keeper_news_a']) < 6000;
PHP
	);

	if ($out === null) {
		return;
	}

	pg_assert_same(array(
		'down'                     => array(true, 'failed'),
		'gone'                     => array(true, 'status'),
		'a picture'                => array(true, 'type'),
		'bytes named text'         => array(true, 'type'),
		'moved away'               => array(true, 'redirect_out'),
		'moved inside the network' => array(true, 'redirect_out'),
		'asked elsewhere'          => array(),
		'filled by the browser'    => array(true, 'empty'),
		'back as it was'           => array(true, ''),
		'five megabytes'           => array(true, ''),
		'five megabytes with news' => array(false, ''),
		'row'                      => true,
	), $out);
}

function test_site_keeper_news_the_person_lists_the_addresses()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_plan_ask.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_plan.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_plan_difference.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_permission.php');
	$input = ws_keeper_duties_input(array(
		array('key' => 'a', 'text' => 'Follow the news.', 'ready' => 'news', 'sources' => array('paper.example/news', 'ftp://x.example', 'https://notes.example/feed')),
		array('key' => 'b', 'text' => 'Write a post.', 'sources' => array('https://c.example/')),
	));
	pg_assert_same(array('https://paper.example/news', 'https://notes.example/feed'), $input[0]['sources']);
	pg_assert_false(isset($input[1]['sources']), 'another duty has none');

	$lists = array('areas' => array(), 'tier3' => array(), 'reads' => array(), 'events' => array(), 'mcp' => array(), 'forms' => array(), 'folders' => array(), 'languages' => array(), 'channels' => array(), 'counts' => array(), 'run' => array());
	$entry = array('can' => true, 'web' => array('https://evil.example/'), 'wakes' => array(array('type' => 'at', 'repeat' => 'minutes', 'every' => 30)));
	$plan = ws_keeper_plan_check(array('duties' => array(array('duty' => 1) + $entry)), array($input[0]), $lists, 'ai');
	pg_assert_same($input[0]['sources'], $plan['duties'][0]['web'], 'the assistant\'s answer adds none and takes none away');
	pg_assert_same(true, $plan['duties'][0]['can']);
	pg_assert_same(30, $plan['duties'][0]['wakes'][0]['every']);

	$ticked = ws_keeper_duties_input(array(array('key' => 'a', 'text' => 'Follow the news.', 'ready' => 'news', 'sources' => $input[0]['sources'], 'pictures' => array('https://notes.example/feed', 'https://evil.example/'))));
	$with = ws_keeper_plan_check(array('duties' => array(array('duty' => 1, 'pictures' => array('https://paper.example/news')) + $entry)), $ticked, $lists, 'ai');
	pg_assert_same(array('https://notes.example/feed'), $with['duties'][0]['pictures'], 'the person\'s tick alone, on a listed address');
	pg_assert_same(array(), $plan['duties'][0]['pictures'], 'off at first');
	pg_assert_same(array(true, false, false), array(ws_keeper_news_pictures_may($with['duties'][0], 'https://notes.example/feed/a.jpg'), ws_keeper_news_pictures_may($with['duties'][0], 'https://paper.example/news/a.jpg'), ws_keeper_news_pictures_may(null, 'https://notes.example/feed')));
	pg_assert_same(true, ws_keeper_news_pictures_may($with['duties'][0], 'https://notes.example/images/a.jpg'), 'whatever its path');
	pg_assert_same(array('pictures'), array_column(ws_keeper_plan_difference($plan, $with), 'code'), 'a new tick is allowed anew');
	pg_assert_same(array(), ws_keeper_plan_difference($with, $plan));
	pg_assert_same(array(), ws_keeper_plan_narrow($with, array('duties' => array('a' => array('pictures' => array('https://notes.example/feed')))))['duties'][0]['pictures'], 'a tick is taken away alone');
	pg_assert_same(array(array('https://paper.example/news'), array()), array_values(array_intersect_key(ws_keeper_plan_narrow($with, array('duties' => array('a' => array('web' => array('https://notes.example/feed')))))['duties'][0], array('web' => 1, 'pictures' => 1))));
	pg_assert_same(array(), ws_keeper_duty(array('ready' => 'news', 'web' => array(), 'pictures' => array('https://notes.example/feed')))['pictures'], 'a source taken away takes its tick with it');

	$tokens = function ($ready, $web, $more = array(), $assistant = 'ai') use ($entry, $lists) {
		return ws_keeper_plan_check(array('duties' => array($more + array('duty' => 1, 'tokens' => 20000, 'web' => $web) + $entry)), array(array('key' => 'a', 'ready' => $ready, 'text' => 'Write from https://paper.example/ a post. ' . implode(' ', $web), 'sources' => $web)), array('search' => true) + $lists, $assistant)['duties'][0]['tokens_run'];
	};
	pg_assert_same(array(81000, 81000, 45000, 45000), array($tokens('news', array('https://paper.example/')), $tokens('blog', array('https://paper.example/')), $tokens('blog', array()), $tokens('', array('https://paper.example/'))), 'a reading call for each address and its check are in the estimate');
	$search = array('web_search' => true);
	pg_assert_same(array(197000, 45000, 45000), array($tokens('blog', array(), $search), $tokens('', array(), $search), $tokens('blog', array(), $search, 'model:1')), 'and one for each page a research may read, where the run researches');

	// What the site adds goes no higher than what one run may spend, and the
	// assistant's own figure is never lowered.
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_allowance.php');
	$pages = function ($count) {
		return array_map(function ($at) { return 'https://paper' . $at . '.example/'; }, range(1, $count));
	};
	$own = array('tokens' => 500000);
	pg_assert_same(array(297000, 300000, 300000, 300000, 500000), array($tokens('news', $pages(7)), $tokens('news', $pages(8)), $tokens('news', $pages(10)), $tokens('blog', $pages(5), $search), $tokens('news', $pages(10), $own)));
	$lists['run'] = array('tokens' => 200000);
	$plan = ws_keeper_plan_check(array('duties' => array(array('duty' => 1, 'tokens' => 20000) + $entry)), array(array('sources' => $pages(10)) + $input[0]), $lists, 'ai');
	pg_assert_same(200000, $plan['duties'][0]['tokens_run'], 'by the site\'s setting');
	pg_assert_same(200000, ws_keeper_run_ceiling(200000, 200000), 'which the run keeps to');
	pg_assert_same(array(45000, 60000), array(ws_keeper_tokens_with(45000, 36000, 1000), ws_keeper_tokens_with(60000, 36000, 50000)));
	$plan['duties'][0]['wakes'] = array(array('type' => 'at', 'repeat' => 'daily', 'time' => '09:00'));
	pg_assert_same(array(true, false), array(ws_keeper_plan_estimate($plan, 200000)['duties'][0]['fits'], ws_keeper_plan_estimate($plan, 199999)['duties'][0]['fits']), 'a smaller share of the day is told on the card');

	$none = ws_keeper_plan_check(array('duties' => array(array('duty' => 1) + $entry)), array(array('sources' => array()) + $input[0]), $lists, 'ai')['duties'][0];
	pg_assert_same(array(array(), false, array(lang('It has no address to follow.'))), array($none['web'], $none['can'], $none['cannot']));
}

function test_site_keeper_news_the_duty_says_when_it_looked()
{
	$kept = ws_keeper_news_kept('');
	pg_assert_same(1, count(ws_keeper_news_said($kept, array('https://a.example/'), 5000)), 'before the first look it says what will come');

	$kept = array('first' => 2000, 'looked' => 4400, 'sources' => array('https://a.example/' => array('at' => 4400, 'known' => true, 'bad' => 'redirect_out', 'marks' => array(), 'wait' => array()))) + $kept;
	$said = ws_keeper_news_said($kept, array('https://a.example/', 'https://b.example/'), 5000);
	pg_assert_same(3, count($said));
	pg_assert_contains(ws_seen_ago_words(4400, 5000), $said[0]);
	pg_assert_contains(pg_short_time_text(2000), $said[1], 'the first day says that it works');
	pg_assert_contains('a.example', $said[2]);
	pg_assert_contains(lang('moved to another address'), $said[2]);
	pg_assert_contains(ws_seen_ago_words(3000, 5000), ws_keeper_news_said(array('found' => 3000) + $kept, array(), 5000)[0]);
}

// A picture lies where the site keeps its pictures, seldom under the address
// that is followed: its host and port decide, not its path.
function test_site_keeper_news_picture_host()
{
	foreach (array('https://paper.example/feed.xml', 'https://paper.example/feed?type=rss', 'https://paper.example/news/', 'https://paper.example/') as $tick) {
		$duty = array('pictures' => array($tick));
		pg_assert_same(true, ws_keeper_news_pictures_may($duty, 'https://paper.example/images/a.jpg?w=1600'), $tick);
		pg_assert_same(true, ws_keeper_news_pictures_may($duty, 'https://paper.example/news/a.jpg'), $tick);

		foreach (array('https://cdn.paper.example/a.jpg', 'https://paper.example.net/a.jpg', 'https://paper.example:8443/a.jpg', 'http://paper.example/a.jpg', 'https://paper.example/images/../a.jpg', 'https://paper.example/images/%2e%2e/a.jpg', '') as $url) {
			pg_assert_same(false, ws_keeper_news_pictures_may($duty, $url), $tick . ' ' . $url);
		}
	}

	pg_assert_same(true, ws_keeper_news_pictures_may(array('pictures' => array('http://paper.example/feed')), 'https://paper.example/a.jpg'), 'listed as http, read over https');
	pg_assert_same(true, ws_keeper_news_pictures_may(array('pictures' => array('https://paper.example:8443/feed')), 'https://paper.example:8443/a.jpg'));
	pg_assert_same(false, ws_keeper_news_pictures_may(array('pictures' => array('https://paper.example:8443/feed')), 'https://paper.example/a.jpg'));
	pg_assert_same(false, ws_keeper_news_pictures_may(array('pictures' => array('')), 'https://paper.example/a.jpg'));
	pg_assert_same(false, ws_keeper_news_pictures_may(array('pictures' => array()), 'https://paper.example/a.jpg'));
}
