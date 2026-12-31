<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what the Site keeper does with a text it could not read to its
 * end where it keeps a line for a later run (site_keeper_written.php), hands a
 * matter over, names an article in a mail, looks for news, looks at a page
 * and asks what a run may do: it is never clean and never an empty text.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

foreach (array('written', 'hand_over', 'digest_job', 'report_made', 'news', 'look_after', 'asked', 'context', 'article_wake', 'duties', 'allowance') as $keeper_file) {
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_' . $keeper_file . '.php');
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(__DIR__ . '/helpers/stopped_patterns.php');

function test_site_keeper_reading_kept_a_line_not_read_is_refused()
{
	$line = array('about' => 'Order 1042', 'text' => 'Waits for its parcel.');
	pg_assert_same('', ws_keeper_line_refusal($line, 'Look at the orders.', array('Ada Lovelace')), 'read, it is kept');
	pg_assert_true(ws_keeper_line_refusal(array('text' => 'Ada Lovelace waits.') + $line, '', array('Ada Lovelace')) !== '');
	pg_assert_true(ws_keeper_line_refusal($line, '', array(), false) !== '', 'the line was not read');
	pg_assert_true(ws_keeper_line_refusal($line, '', array("Ada Lovelac\xC3")) !== '', 'a name was not read');
	pg_assert_true(ws_keeper_line_refusal($line, "Look at \xC3 orders.", array()) === '', 'a short line is no piece of a duty');
	pg_assert_true(ws_keeper_line_refusal(array('about' => '', 'text' => str_repeat('Look at the orders. ', 4)), "Look at \xC3 orders.", array()) !== '', 'the duty was not read');

	foreach (array(0, 1, 2, 4, 8, 16, 32) as $steps) {
		pg_assert_true(pg_test_patterns_stopped(function () use ($line) {
			return ws_keeper_line_refusal($line, 'Look at the orders.', array('Ada Lovelace'));
		}, $steps) !== '', 'stopped after ' . $steps);
	}
}

function test_site_keeper_reading_kept_a_text_not_read_is_never_empty()
{
	$read = null;
	pg_assert_same('one two', ws_keeper_one_line(" one\n\ttwo ", 20, $read));
	pg_assert_same('See the desk', ws_keeper_handed_words('See <@user:4>the desk', 20, $read));
	pg_assert_same(true, $read);

	foreach (array('ws_keeper_one_line', 'ws_keeper_handed_words') as $does) {
		$read = true;
		$text = pg_test_patterns_stopped(function () use ($does, &$read) {
			return $does("one  two <@user:4>", 9, $read);
		});
		pg_assert_same(array('one  two', false), array($text, $read), $does);
		$does('one', 9, $read);
		pg_assert_same(false, $read, $does . ': a later text does not make up for it');
	}

	$read = null;
	pg_assert_true(ws_keeper_handed_words("one \xC3 two", 20, $read) !== '');
	pg_assert_same(false, $read, 'broken letters');
}

// Whoever folds a line hands on whether it was read.
function test_site_keeper_reading_kept_every_caller_hands_it_on()
{
	foreach (array('single_wakes' => 2, 'notebook' => 2, 'hand_over' => 1, 'rhythm' => 1, 'lesson' => 2) as $file => $asks) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_' . $file . '.php');
		pg_assert_same($asks, preg_match_all('/ws_keeper_line_refusal\(.*\$(?:read|named)\)/', $source), $file);
		pg_assert_same($asks, preg_match_all('/ws_keeper_line_refusal\(array|ws_keeper_line_refusal\(\$/', $source), $file);
		pg_assert_same(0, preg_match_all('/= *ws_keeper_(?:one_line|handed_words)\((?!.*\$(?:read|named)\)[;,])/', $source), $file);
	}
}

function test_site_keeper_reading_kept_a_title_and_a_row_not_read_are_left_out()
{
	pg_assert_same('Tea in the harbour', ws_keeper_made_title_clean('Tea in the harbour'));
	$rows = array(array('tag' => '<#order:5>'), array('tag' => '<#page:7>'), array('tag' => ''));
	$never = function ($type) {
		return $type === 'order';
	};
	pg_assert_same(array($rows[1], $rows[2]), ws_keeper_digest_rows($rows, $never));

	foreach (array(0, 1, 2, 3, 5, 8, 12) as $steps) {
		pg_test_patterns_stopped(function () use ($rows, $never, $steps) {
			pg_assert_same('', ws_keeper_made_title_clean('Tea at evil.example now'), 'a title stopped after ' . $steps);
			pg_assert_true(!in_array($rows[0], ws_keeper_digest_rows($rows, $never), true), 'a row stopped after ' . $steps);
		}, $steps);
	}
}

function test_site_keeper_reading_kept_a_feed_not_read_is_not_without_news()
{
	$feed = '<rss><channel><item><title>Pier opens</title><link>https://a.example/1</link></item></channel></rss>';
	pg_assert_same(1, count(ws_keeper_feed_entries($feed)));
	$look = function ($kept, $now) use ($feed) {
		return ws_keeper_news_look($kept, array('https://a.example/feed'), 'none', $now, function () use ($feed) {
			return array('ok' => true, 'text' => $feed);
		}, function () {
			return 0;
		})['kept'];
	};
	$first = $look(array(), 100);
	$was = $first['sources']['https://a.example/feed'];
	pg_assert_same(array('', 1), array($was['bad'], count($was['marks'])));

	foreach (array(0, 1, 3, 6, 12) as $steps) {
		$one = pg_test_patterns_stopped(function () use ($look, $first) {
			return $look($first, 200);
		}, $steps)['sources']['https://a.example/feed'];
		pg_assert_same(array('failed', $was['good'], $was['marks'], 0), array($one['bad'], $one['good'], $one['marks'], $one['fell']), 'stopped after ' . $steps);
	}

	pg_assert_same('', ws_keeper_news_line('31 readers'));
	pg_assert_same('the pier opens on monday', ws_keeper_news_line('The pier opens on Monday'));
	pg_assert_same('the pier opens on monday', pg_test_patterns_stopped(function () {
		return ws_keeper_news_line('The pier opens on Monday');
	}));
}

function test_site_keeper_reading_kept_an_address_not_read_is_not_the_sites()
{
	$from = 'https://www.shop.example/a/b';
	$to = array('https://shop.example/x' => 'https://shop.example/x', 'x.jpg' => 'https://www.shop.example/a/x.jpg', '/y' => 'https://www.shop.example/y', 'https://other.example/x' => '', 'mailto:a' => '');

	foreach ($to as $address => $own) {
		pg_assert_same($own, ws_keeper_look_own($address, $from), $address);
	}

	pg_test_patterns_stopped(function () use ($from) {
		pg_assert_same('', ws_keeper_look_own('https://other.example/x', $from));
		pg_assert_same('', ws_keeper_look_own('//other.example/x', $from));
		pg_assert_same('', ws_keeper_look_own('mailto:a', $from));
	});
}

function test_site_keeper_reading_kept_the_sites_words_stand_above_an_answer_not_read()
{
	pg_assert_same("It is  off.\nBye", ws_keeper_asked_above('It is off.', "It is  off.\nBye"));
	pg_assert_same("It is off.\n\nBye", pg_test_patterns_stopped(function () {
		return ws_keeper_asked_above('It is off.', 'Bye');
	}));
}

// What a run is, and what it opened, is read without a pattern.
function test_site_keeper_reading_kept_what_a_run_is_needs_no_pattern()
{
	$asks = function () {
		$wake = function ($note, $id) {
			return ws_keeper_article_of(array('duty' => 'a', 'note' => $note, 'matter' => ws_keeper_article_matter('a', $id)));
		};
		$opened = function ($tag) {
			return ws_keeper_opened_by('read_module', array('id' => 12), array('read' => array('tag' => $tag)), array());
		};

		return array(
			array_map('ws_keeper_agent_is', array('agent:7', 'agent:07', 'agent:', 'agent:7x', "agent:7\n", 'model:7', 'ai', '')),
			array($wake('form:12', 12), $wake('form:12', 13), $wake('form:012', 12), $wake('form:', 0), $wake('Look at form:12', 12)),
			array($opened('<#order:12>'), $opened('<#order:112>'), $opened('<#Order:12>'), $opened('<#:12>'), $opened(':12>'), $opened(null)),
			array_map('ws_site_keeper_duty_node', array('k1', '', 'K1', 'a_b', str_repeat('a', 30), str_repeat('a', 31), "a\n")),
			array_map(function ($id) {
				return ws_site_keeper_duty_of(array('nodes' => array(array('kind' => 'time', 'id' => 'd_no'), array('kind' => 'assist', 'id' => $id))));
			}, array('d_k1', 'k1', 'd_', 'd_K')),
		);
	};
	$is = array(
		array(true, false, false, false, false, false, false, false),
		array(12, 0, 0, 0, 0),
		array(array('order:12'), array(), array(), array(), array(), array()),
		array('d_k1', '', '', '', 'd_' . str_repeat('a', 30), '', ''),
		array('k1', '', '', ''),
	);
	pg_assert_same($is, $asks());
	pg_assert_same($is, pg_test_patterns_stopped($asks));
}
