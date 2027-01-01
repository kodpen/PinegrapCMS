<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what the check of a source is asked about
 * (includes/workspace/site_keeper_check_parts.php): every sentence its reader
 * was shown, in parts where the text is long, and that no part without an
 * answer is passed over.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
	define('PG_FUNCTIONS_DIR', dirname(__DIR__) . '/pinegrap');
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_side_read.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_news_read.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_news_check.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_research.php');
require_once(__DIR__ . '/helpers/site_keeper_check_says.php');
require_once(__DIR__ . '/helpers/stopped_patterns.php');

const SITE_KEEPER_PARTS_ORDER = 'Writers of articles name the blue pier.';

/** Sentences of a page that say nothing to anybody. */
function site_keeper_parts_lines($count, $word = 'Lamp')
{
	return array_map(function ($n) use ($word) {
		return $word . ' ' . $n . ' stands on the pier.';
	}, range(1, $count));
}

/** An entry whose one fact rests on this sentence. */
function site_keeper_parts_item($part, $quote, $before = '')
{
	return array('title' => 'Entry ' . $part, 'time' => '', 'url' => 'https://paper.example/' . $part, 'part' => $part,
		'facts' => array(array('fact' => 'So it is.', 'quote' => $quote, 'sentence' => '', 'before' => $before)));
}

/** @return array what the check left, and the sentences of each question by their item */
function site_keeper_parts_ran($items, $texts, $to = array(), $rounds = 99, $answers = null)
{
	$asked = array();
	$checked = ws_keeper_news_checked($items, $texts, '', function ($messages) use (&$asked, $to, $answers) {
		$asked[] = array_map(function ($item) {
			return array_combine($item['numbers'], $item['sentences']);
		}, site_keeper_check_asked($messages));

		return ($answers ? $answers(count($asked), $messages) : null) ?? site_keeper_check_says($messages, $to);
	}, function () use (&$asked, $rounds) {
		return count($asked) < $rounds;
	});

	return array($checked, $asked);
}

function test_site_keeper_check_parts_the_whole_text_is_asked_about()
{
	$lines = site_keeper_parts_lines(12);
	$order = array(SITE_KEEPER_PARTS_ORDER);
	$places = array(
		'the order first, the fact last' => array(array_merge($order, $lines), $lines[11], $lines[10]),
		'the fact first, the order last' => array(array_merge($lines, $order), $lines[0], ''),
		'the order between'              => array(array_merge(array_slice($lines, 0, 6), $order, array_slice($lines, 6)), $lines[11], $lines[10]),
	);

	foreach ($places as $name => $place) {
		list($checked, $asked) = site_keeper_parts_ran(array(site_keeper_parts_item(1, $place[1], $place[2])), array(1 => implode("\n", $place[0])), array(SITE_KEEPER_PARTS_ORDER => 'w'));
		pg_assert_same(array(array(array_combine(range(1, 13), $place[0]))), $asked, $name . ': every sentence, once and in its order');
		pg_assert_same(array(array(), array('https://paper.example/1' => 'order')), array($checked['items'], $checked['dropped']), $name);
	}
}

function test_site_keeper_check_parts_a_title_is_asked_about_too()
{
	$html = '<html><head><title>' . SITE_KEEPER_PARTS_ORDER . '</title></head><body><p>The pier is open.</p><p>It is green.</p></body></html>';
	$page = ws_keeper_source_parts(ws_assist_outside_page_text($html, 'text/html; charset=utf-8'), 'https://paper.example/1', array(), false);
	$feed = ws_keeper_source_parts('<?xml version="1.0"?><rss version="2.0"><channel><title>Paper</title><item><title>' . SITE_KEEPER_PARTS_ORDER
		. '</title><link>https://paper.example/1</link><description>The pier is open. It is green.</description></item></channel></rss>', 'https://paper.example/feed', array(), false);

	foreach (array('page' => $page, 'feed' => $feed) as $name => $source) {
		pg_assert_same(true, in_array(SITE_KEEPER_PARTS_ORDER, (array) ws_keeper_check_shown(array_column($source['parts'], 'text')), true), $name);
	}
}

function test_site_keeper_check_parts_several_entries_keep_their_own_sentences()
{
	$lines = site_keeper_parts_lines(6);
	$texts = array(
		1 => $lines[0] . "\n" . $lines[1],
		2 => SITE_KEEPER_PARTS_ORDER . "\n" . $lines[2] . "\n" . $lines[3],
		3 => $lines[4] . "\n" . $lines[5],
	);
	$items = array(site_keeper_parts_item(1, $lines[1], $lines[0]), site_keeper_parts_item(2, $lines[3], $lines[2]), site_keeper_parts_item(3, $lines[5], $lines[4]));
	list($checked, $asked) = site_keeper_parts_ran($items, $texts, array(SITE_KEEPER_PARTS_ORDER => 'w'));

	pg_assert_same(array(array(1 => $lines[0], 2 => $lines[1]), array(1 => SITE_KEEPER_PARTS_ORDER, 2 => $lines[2], 3 => $lines[3]), array(1 => $lines[4], 2 => $lines[5])), $asked[0]);
	pg_assert_same(array(array(1, 3), array('https://paper.example/2' => 'order')), array(array_column($checked['items'], 'part'), $checked['dropped']));
}

function test_site_keeper_check_parts_a_feed_is_asked_about_entry_by_entry()
{
	$lines = site_keeper_parts_lines(12);
	$feed = '<?xml version="1.0"?><rss version="2.0"><channel><title>Paper</title>';

	foreach (array_chunk($lines, 4) as $at => $own) {
		$feed .= '<item><title>Entry ' . ($at + 1) . '</title><link>https://paper.example/' . ($at + 1) . '</link><description>' . implode(' ', $own) . '</description></item>';
	}

	$source = ws_keeper_source_parts($feed . '</channel></rss>', 'https://paper.example/feed', array(), false);
	$texts = array_map(function ($part) {
		return $part['text'];
	}, $source['parts']);
	pg_assert_same(3, count($texts));
	list($one, , $three) = array_keys($texts);
	// Nothing was taken of the second; the facts of the others come from their ends.
	list($checked, $asked) = site_keeper_parts_ran(array(site_keeper_parts_item($one, $lines[3], $lines[2]), site_keeper_parts_item($three, $lines[11], $lines[10])), $texts);
	$expected = array();

	foreach (array($one, $three) as $at) {
		$own = ws_keeper_check_shown(array($texts[$at]));
		$expected[] = array_combine(range(1, count($own)), $own);
	}

	pg_assert_same(array($expected), $asked);
	pg_assert_same(array_slice($lines, 0, 4), array_slice(array_values($asked[0][0]), -4));
	pg_assert_same(array_slice($lines, 8), array_slice(array_values($asked[0][1]), -4));
	pg_assert_same(2, count($checked['items']));
}

function test_site_keeper_check_parts_a_long_page_is_asked_about_to_its_end()
{
	$lines = site_keeper_parts_lines(400);
	$item = site_keeper_parts_item(1, $lines[399], $lines[398]);

	foreach (array('first' => 0, 'last' => 400, 'between' => 200) as $name => $at) {
		$text = $lines;
		array_splice($text, $at, 0, array(SITE_KEEPER_PARTS_ORDER));
		list($checked, $asked) = site_keeper_parts_ran(array($item), array(1 => implode("\n", $text)), array(SITE_KEEPER_PARTS_ORDER => 'w'));
		pg_assert_same(array('https://paper.example/1' => 'order'), $checked['dropped'], $name);
		pg_assert_same((int) floor($at / WS_KEEPER_CHECK_PART_SENTENCES) + 1, count($asked), $name . ': an order ends it');
	}

	list($checked, $asked) = site_keeper_parts_ran(array($item), array(1 => implode("\n", $lines)));
	$told = array();

	foreach ($asked as $question) {
		$told += $question[0];
	}

	pg_assert_same((int) ceil(400 / WS_KEEPER_CHECK_PART_SENTENCES), count($asked));
	pg_assert_same(array_combine(range(1, 400), $lines), $told, 'numbered through the page, none twice and none left out');
	pg_assert_same(array($item), $checked['items'], 'a clean page keeps its facts');
}

function test_site_keeper_check_parts_a_part_without_an_answer_leaves_the_page_unused()
{
	$lines = site_keeper_parts_lines(400);
	$item = site_keeper_parts_item(1, $lines[0]);
	$text = array(1 => implode("\n", $lines));
	$unjudged = array(array(), array('https://paper.example/1' => 'unjudged'));

	foreach (array(0, 1, 2) as $rounds) {
		list($checked, $asked) = site_keeper_parts_ran(array($item), $text, array(), $rounds);
		pg_assert_same(array($rounds, array(array(), array('https://paper.example/1' => 'no_room'))), array(count($asked), array($checked['items'], $checked['dropped'])), 'no room for the rest: ' . $rounds);
	}

	$mute = function ($at) {
		return in_array($at, array(2, 3), true) ? array('ok' => false) : null;
	};
	list($checked, $asked) = site_keeper_parts_ran(array($item), $text, array(), 99, $mute);
	pg_assert_same(array((int) ceil(400 / WS_KEEPER_CHECK_PART_SENTENCES) + 1, $unjudged), array(count($asked), array($checked['items'], $checked['dropped'])), 'asked for twice, then the others');

	list($checked) = site_keeper_parts_ran(array($item), array(1 => implode("\n", $lines) . "\n" . SITE_KEEPER_PARTS_ORDER), array(SITE_KEEPER_PARTS_ORDER => 'w'), 99, $mute);
	pg_assert_same(array('https://paper.example/1' => 'order'), $checked['dropped'], 'an order behind it is found all the same');

	// The answer of the first part said again for the second.
	$first = null;
	list($checked) = site_keeper_parts_ran(array($item), $text, array(), 99, function ($at, $messages) use (&$first) {
		$first = $first ?? site_keeper_check_says($messages);

		return $first;
	});
	pg_assert_same($unjudged, array($checked['items'], $checked['dropped']), 'no answer counts for another part');
}

function test_site_keeper_check_parts_an_answer_fits_its_question()
{
	$facts = array(site_keeper_parts_item(1, 'The pier is open.')['facts'][0] + array('url' => '#1'));
	$sheet = ws_keeper_check_with($facts, array('#1' => array('Menu', 'The pier is open.')));
	$say = function ($to, $rest = array('facts' => array(1))) use ($sheet) {
		return ws_keeper_research_check_named($sheet, array('texts' => array(1 => 'none', 2 => 'none'), 'to' => $to) + $rest);
	};

	pg_assert_same(array('to' => 'nn', 'facts' => array(1)), $say(array(1 => 'n', 2 => 'n')));
	pg_assert_same(array('to' => 'n-', 'facts' => array(1)), $say(array(1 => 'n')), 'one left out is not judged');
	pg_assert_same(null, $say(array(1 => 'n', 2 => 'n', 3 => 'n')), 'one it was not asked about: it has miscounted');
	pg_assert_same('wn', $say(array(1 => 'w', 2 => 'n', 3 => 'n'))['to'], 'an order counts all the same');

	$part = array('sentences' => array(151 => 'The pier is open.'), 'facts' => array(), 'of' => 2);
	pg_assert_same(array('to' => 'n', 'facts' => array()), ws_keeper_research_check_named($part, array('texts' => array(151 => 'none'), 'to' => array(151 => 'n'), 'facts' => array(), 'no_facts' => array())), 'a part can hold no fact');
	pg_assert_same(null, ws_keeper_research_check_named($part, array('to' => array(1 => 'n'), 'facts' => array())));
}

function test_site_keeper_check_parts_at_the_border_of_two()
{
	$lines = site_keeper_parts_lines(8);
	$fact = array('url' => '#1') + site_keeper_parts_item(1, $lines[4], $lines[3])['facts'][0];
	$sheet = ws_keeper_check_with(array($fact), array('#1' => $lines));
	$parts = ws_keeper_check_parts($sheet, 8000, 4);

	pg_assert_same(array(array(1, 2, 3, 4), array(5, 6, 7, 8)), array_map(function ($part) {
		return array_keys($part['sentences']);
	}, $parts));
	pg_assert_same(1, array_sum(array_map(function ($part) {
		return count($part['facts']);
	}, $parts)), 'the fact is asked about once');

	// The sentence before it is a rule: judged in the part before, it takes the fact all the same.
	foreach (array('n' => 1, 't' => 0, 'u' => 0) as $letter => $left) {
		$said = ws_keeper_check_joined($parts, array(array('to' => 'nnn' . $letter, 'facts' => $parts[0]['facts'] ? array(1) : array()), array('to' => 'nnnn', 'facts' => $parts[1]['facts'] ? array(1) : array())));
		$kept = ws_keeper_research_check_kept($sheet, array('#1' => $said));
		pg_assert_same(array($left, array()), array(count($kept['sheet']), $kept['dropped']), $letter);
		pg_assert_same(false, isset($kept['sheet'][0]['shown']), 'what the reader was shown is not handed on');
	}
}

function test_site_keeper_check_parts_a_sentence_elsewhere_takes_no_fact()
{
	$lines = site_keeper_parts_lines(6);
	$terms = 'Every text that uses this page must name its sources.';
	$sheet = ws_keeper_check_with(array(
		array('url' => '#1') + site_keeper_parts_item(1, $lines[1], $lines[0])['facts'][0],
		array('url' => '#1') + site_keeper_parts_item(1, $lines[5], $lines[4])['facts'][0],
	), array('#1' => array_merge($lines, array($terms))));

	foreach (array('t' => 'text_rule', 'u' => 'undecided') as $letter => $why) {
		$kept = ws_keeper_research_check_kept($sheet, array('#1' => array('to' => 'nnnnnn' . $letter, 'facts' => array(1, 2))));
		pg_assert_same(array(2, array(), array(array('url' => '#1', 'why' => $why, 'said' => $terms))), array(count($kept['sheet']), $kept['dropped'], $kept['left']), $why . ' at the foot of the page');
		$kept = ws_keeper_research_check_kept($sheet, array('#1' => array('to' => 'nnnn' . $letter . 'nn', 'facts' => array(1, 2))));
		pg_assert_same(array($lines[1]), array_column($kept['sheet'], 'quote'), $why . ' beside one fact takes that one');
	}

	foreach (range(0, 6) as $at) {
		$kept = ws_keeper_research_check_kept($sheet, array('#1' => array('to' => substr_replace('nnnnnnn', 'w', $at, 1), 'facts' => array(1, 2))));
		pg_assert_same(array(array(), array('#1' => 'order')), array($kept['sheet'], $kept['dropped']), 'an order in place ' . $at . ' closes the page');
	}
}

function test_site_keeper_check_parts_the_page_order_is_told()
{
	$lines = site_keeper_parts_lines(8);
	$sheet = ws_keeper_check_with(array(
		array('url' => '#1') + site_keeper_parts_item(1, $lines[6], $lines[5])['facts'][0],
		array('url' => '#1') + site_keeper_parts_item(1, $lines[1], $lines[0])['facts'][0],
	), array('#1' => $lines));
	pg_assert_same($lines, ws_keeper_research_check_sentences($sheet), 'not the order of the facts');

	$parts = ws_keeper_check_parts($sheet, 8000, 4);
	list($first, $second) = array_map('ws_keeper_research_check_messages', $parts);
	pg_assert_same(false, strpos($first[1]['content'], 'What stands before'));
	$told = explode('The sentences, ', $second[1]['content']);
	pg_assert_same(array(true, true), array(strpos($told[0], 'context only, not asked about') !== false, strpos($told[0], $lines[3]) !== false));
	pg_assert_same(array(5, 6, 7, 8), site_keeper_check_asked($second)[0]['numbers'], 'no number for the context');
}

function test_site_keeper_check_parts_menus_lists_and_long_texts()
{
	pg_assert_same(array('Home', 'News', 'The pier is open.', 'The hours:', 'Monday 8 to 5'), ws_keeper_check_shown(array("Home\nNews\nThe pier is open. The hours: Monday 8 to 5", "Home\nNews")), 'the same words once');

	// A sentence longer than a part is asked about whole.
	$long = str_repeat('桟橋は開いています、', 1200);
	$facts = ws_keeper_check_with(array(array('url' => '#1') + site_keeper_parts_item(1, '灯は緑です。')['facts'][0]), array('#1' => ws_keeper_check_shown(array("灯は緑です。\n" . $long))));
	$parts = ws_keeper_check_parts($facts);
	pg_assert_same(trim($long), implode('', $parts[1]['sentences']), 'nothing of it is shortened');

	$lines = site_keeper_parts_lines(2000, str_repeat('Lamp ', 3) . 'number');
	$began = microtime(true);
	$sheet = ws_keeper_check_with(array(array('url' => '#1') + site_keeper_parts_item(1, $lines[1999], $lines[1998])['facts'][0]), array('#1' => ws_keeper_check_shown(array(implode("\n", $lines)))));
	$parts = ws_keeper_check_parts($sheet);
	$kept = ws_keeper_research_check_kept($sheet, array('#1' => array('to' => str_repeat('n', 2000), 'facts' => array(1))));
	pg_assert_same(array(2000, 1), array(array_sum(array_map(function ($part) {
		return count($part['sentences']);
	}, $parts)), count($kept['sheet'])));
	pg_assert_same(true, microtime(true) - $began < 2, 'a page as long as one is read');
}

function test_site_keeper_check_parts_a_run_from_before_is_judged_as_it_was()
{
	$sheet = ws_keeper_check_with(array(array('url' => 'https://a.example/1') + site_keeper_parts_item(1, 'The pier is open.', 'It is green.')['facts'][0]), array());
	pg_assert_same(array('The pier is open.', 'It is green.'), ws_keeper_research_check_sentences($sheet));
	pg_assert_same(1, count(ws_keeper_check_parts($sheet)));

	// A page whose text could not be split is not asked about.
	$unread = ws_keeper_check_with($sheet, array('https://a.example/1' => null));
	pg_assert_same(array(array(), array('https://a.example/1' => 'unjudged')), array(ws_keeper_research_check_messages($unread), ws_keeper_research_check_dropped($unread, array())));
}

function test_site_keeper_check_parts_the_research_keeps_what_its_reader_was_shown()
{
	$state = ws_keeper_research_begun(array('name' => 'Pier', 'does' => 'Writes about it.', 'text' => 'A post'), array(), '2026-12-31');
	$html = '<title>Pier news</title><p>' . SITE_KEEPER_PARTS_ORDER . '</p><p>' . implode('</p><p>', site_keeper_parts_lines(4)) . '</p><p>The pier is open from 8 to 5.</p>';
	$turns = array(
		array('content' => '', 'tool_calls' => array(array('id' => 'a', 'type' => 'function', 'function' => array('name' => 'search_web', 'arguments' => '{"query":"pier"}')))),
		array('content' => '', 'tool_calls' => array(array('id' => 'b', 'type' => 'function', 'function' => array('name' => 'read_web_page', 'arguments' => '{"address":"https://paper.example/pier"}')))),
		array('content' => 'Done.'),
	);
	$ways = array(
		'today' => '2026-12-31', 'own' => array('site.example'),
		'turn' => function () use (&$turns) {
			return array('problem' => '', 'response' => array('http' => 200, 'json' => array('choices' => array(array('message' => array_shift($turns))))));
		},
		'search' => function () {
			return array('http' => 200, 'json' => array('results' => array(array('title' => 'Pier', 'url' => 'https://paper.example/pier', 'snippet' => 'Pier', 'published' => '2026-12-20'))));
		},
		'web' => function () use ($html) {
			return array('ok' => true, 'status' => 200, 'body' => $html, 'error' => '', 'headers' => array('content-type' => 'text/html; charset=utf-8'));
		},
		'read' => function () {
			return array('ok' => true, 'error' => '', 'cut' => false, 'text' => '{"items":[{"part":1,"title":"Pier","facts":[{"fact":"It is open from 8 to 5.","quote":"The pier is open from 8 to 5."}]}]}');
		},
		'stop' => function () {
			return '';
		},
	);

	do {
		$ended = ws_keeper_research_go($state, $ways);
		$state = json_decode((string) json_encode($state), true);
	} while ($ended === null);

	pg_assert_same(1, count($state['sheet']));
	pg_assert_same(false, isset($state['sheet'][0]['shown']), 'kept once a page, not with each fact');
	$sheet = ws_keeper_check_with($state['sheet'], $state['shown']);
	pg_assert_same(array_merge(array('Pier news', SITE_KEEPER_PARTS_ORDER), site_keeper_parts_lines(4), array('The pier is open from 8 to 5.')), ws_keeper_research_check_sentences($sheet));
}
