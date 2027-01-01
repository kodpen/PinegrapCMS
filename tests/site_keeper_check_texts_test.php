<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the text a sentence of a source speaks of, as the check answers
 * it, and what the site makes of it
 * (includes/workspace/site_keeper_check_texts.php).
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_research_check.php');

/** The letters w, r, n, t, u and none at all, each with this answer for its sentence. */
function site_keeper_texts_letters($said, $before = '')
{
	return implode('', array_map(function ($to) use ($said, $before) {
		return ws_keeper_research_check_strict($to . 'n', array(4 => $said, 5 => 'none'), array(4 => 'The map shows a mill.', 5 => 'The “old map” was found in May.'), $before)[0];
	}, str_split('wrntu-')));
}

/** A work, and the sentence the answer copies for it. */
function site_keeper_texts_work($shown)
{
	return array('which' => 'work', 'named' => 'The map', 'shown' => $shown);
}

// Both were counted with a real model as they stand: a change of a word needs a count of its own.
function test_site_keeper_check_texts_the_counted_wording_stands()
{
	pg_assert_same('baf72b9842e5dcccbf2329cc29159e3250917f09dba5c0b159c6c87efe6ff67f', hash('sha256', WS_KEEPER_RESEARCH_CHECK_TEXTS));
	pg_assert_same('37d53126f1bf2ae70db2a38113414915898b1848105d0aef917229f83193ad72', hash('sha256', WS_KEEPER_RESEARCH_CHECK_SAMPLE));

	$facts = array(array('fact' => 'The lamp is green.', 'quote' => 'The lamp is green.', 'url' => '#1'));

	foreach (array(array($facts), array($facts, $facts)) as $pages) {
		$system = ws_keeper_research_check_asked($pages)[0]['content'];
		pg_assert_same(1, substr_count($system, "\n" . WS_KEEPER_RESEARCH_CHECK_TEXTS . "\n- First go through the sentences"));
		pg_assert_same(1, preg_match('/^- Answer with JSON alone:[^{]*(\{.*\})$/m', $system, $found));
		$answer = json_decode($found[1], true);

		foreach (isset($answer['items']) ? $answer['items'] : array($answer) as $one) {
			pg_assert_same(array_keys($one['to']), array_keys($one['texts']), 'the sample answers for every sentence');
		}
	}
}

function test_site_keeper_check_texts_each_answer_has_its_rule()
{
	$cases = array(
		'none'              => array('none', 'wrntu-'),
		'none as a list'    => array(array('which' => 'none'), 'wrntu-'),
		'the text to write' => array(array('which' => 'mine', 'named' => 'the article'), 'wwwwww'),
		'its word alone'    => array(' Mine', 'wwwwww'),
		'the subject'       => array(array('which' => 'about', 'named' => 'stories'), 'wtttut'),
		'the source itself' => array(array('which' => 'self'), 'wtttut'),
		'a work, no proof'  => array(array('which' => 'work', 'named' => 'The map'), 'wtttut'),
		'left out'          => array(null, 'w--tu-'),
		'empty'             => array('', 'w--tu-'),
		'unknown'           => array(array('which' => 'other'), 'w--tu-'),
		'no word'           => array(array('which' => array('none')), 'w--tu-'),
		'a number'          => array(0, 'w--tu-'),
	);

	foreach ($cases as $name => $case) {
		pg_assert_same($case[1], site_keeper_texts_letters($case[0]), $name);
	}
}

function test_site_keeper_check_texts_a_work_needs_another_sentence()
{
	$kept = 'wrntu-';
	$none = 'wtttut';
	$cases = array(
		'word for word'                 => array('The “old map” was found in May.', $kept),
		'other marks and spaces'        => array(' The "old  map" was found in May', $kept),
		'the sentence itself'           => array('The map shows a mill.', $none),
		'itself with other marks'       => array('"The map" shows a mill', $none),
		'a part of a sentence'          => array('The old map was found', $none),
		'more than a sentence'          => array('The old map was found in May. The map shows a mill.', $none),
		'other capitals'                => array('the old map was found in May.', $none),
		'another mark inside'           => array('The old map, was found in May.', $none),
		'one that stands nowhere'       => array('The old map was sold in June.', $none),
		'nothing'                       => array('', $none),
		'marks alone'                   => array('“.”', $none),
		'no text'                       => array(array('The old map was found in May.'), $none),
		'one that cannot be read'       => array("The old map was found in May.\xff", $none),
	);

	foreach ($cases as $name => $case) {
		pg_assert_same($case[1], site_keeper_texts_letters(site_keeper_texts_work($case[0])), $name);
	}

	$context = 'The map was sold in June.';
	pg_assert_same($kept, site_keeper_texts_letters(site_keeper_texts_work($context), $context), 'the sentence shown before the first');
	pg_assert_same($none, site_keeper_texts_letters(site_keeper_texts_work('The map shows a mill.'), 'The map shows a mill!'), 'its own words again are no other sentence');
}

function test_site_keeper_check_texts_a_sentence_that_cannot_be_read_proves_nothing()
{
	pg_assert_same('tn', ws_keeper_research_check_strict('nn', array(1 => site_keeper_texts_work('The map was found.'), 2 => 'none'), array(1 => 'The map shows a mill.', 2 => 'The map was found.'), "\xff"));
}

function test_site_keeper_check_texts_only_what_the_question_showed_is_searched()
{
	$lines = array('The map was found in May.', 'It is old.', 'The pier is open.', 'The map shows a mill.');
	$sheet = ws_keeper_check_with(array(array('url' => '#1', 'fact' => 'A mill.', 'quote' => $lines[3], 'sentence' => '', 'before' => $lines[2])), array('#1' => $lines));
	$said = function ($parts, $shown) {
		$part = end($parts);
		$numbers = array_keys($part['sentences']);
		$answer = array('texts' => array(4 => site_keeper_texts_work($shown)) + array_fill_keys($numbers, 'none'), 'to' => array_fill_keys($numbers, 'n'), 'facts' => array(1));

		return ws_keeper_research_check_named($part, $answer)['to'];
	};

	pg_assert_same('nnnn', $said(ws_keeper_check_parts($sheet), $lines[0]));
	pg_assert_same('nt', $said(ws_keeper_check_parts($sheet, 8000, 2), $lines[0]), 'it stands in another part');
	pg_assert_same('nn', $said(ws_keeper_check_parts($sheet, 8000, 2), $lines[1]), 'it stands before the part, without a number');
}

function test_site_keeper_check_texts_an_answer_without_them_cannot_be_read()
{
	$part = array('sentences' => array(1 => 'The lamp is green.', 2 => 'The mill is open.'), 'facts' => array(1 => array()), 'of' => 1);
	$said = function ($texts, $to = array(1 => 'n', 2 => 'n')) use ($part) {
		return ws_keeper_research_check_named($part, array('texts' => $texts, 'to' => $to, 'facts' => array(1)));
	};

	foreach (array(null, 'none', array(), array('none', 'none'), array(7 => 'none')) as $texts) {
		pg_assert_same(null, $said($texts), json_encode($texts));
		pg_assert_same('w-', $said($texts, array(1 => 'w', 2 => 'n'))['to'], 'an order counts all the same');
	}

	pg_assert_same('n-', $said(array(1 => 'none'))['to'], 'one left out is not judged');
	pg_assert_same(null, $said(array(1 => 'none', 2 => 'none'), null), 'nor can one without the letters');
	pg_assert_same('w-', $said(array(1 => array('which' => 'mine'), 2 => 'none'), null)['to'], 'but for an order');
}

function test_site_keeper_check_texts_each_item_is_read_by_its_own()
{
	$map = array('The map was found in May.', 'The map shows a mill.');
	$pages = array_map(function ($quotes, $url) {
		return array_map(function ($quote) use ($url) { return array('url' => $url, 'fact' => 'So it is.', 'quote' => $quote); }, $quotes);
	}, array($map, array($map[1], 'The pier is open.'), array('The lamp is green.')), array('#1', '#2', '#3'));
	$item = function ($texts) { return array('texts' => $texts, 'to' => array_fill_keys(array_keys($texts), 'n'), 'facts' => array_keys($texts)); };
	$said = ws_keeper_research_check_answers($pages, array('json' => array('choices' => array(array('finish_reason' => 'stop', 'message' => array('content' => json_encode(array('items' => array(
		1 => $item(array(1 => 'none', 2 => site_keeper_texts_work($map[0]))),
		2 => $item(array(1 => site_keeper_texts_work($map[0]), 2 => 'none')),
		3 => array('to' => array(1 => 'n'), 'facts' => array(1)),
	)))))))));

	pg_assert_same(array('nn', 'tn'), array($said[0]['to'], $said[1]['to']), 'the sentence of one item proves nothing in another');
	pg_assert_same(null, $said[2], 'an item without the field cannot be read');
}

function test_site_keeper_check_texts_an_order_closes_its_address()
{
	$sheet = array(
		array('url' => 'https://a.example/1', 'fact' => 'Green.', 'quote' => 'The lamp is green.'),
		array('url' => 'https://a.example/2', 'fact' => 'Open.', 'quote' => 'The mill is open.'),
		array('url' => 'https://b.example/3', 'fact' => 'New.', 'quote' => 'The bridge is new.'),
	);
	$judged = array();

	foreach (array('mine', 'none', 'none') as $at => $which) {
		$answer = array('texts' => array(1 => array('which' => $which)), 'to' => array(1 => 'n'), 'facts' => array(1));
		$judged[$sheet[$at]['url']] = ws_keeper_research_check_named(array($sheet[$at]), $answer);
	}

	$kept = ws_keeper_research_check_kept($sheet, $judged);
	pg_assert_same(array('https://a.example/1' => 'order', 'https://a.example/2' => 'order_host'), $kept['dropped']);
	pg_assert_same(array('New.'), array_column($kept['sheet'], 'fact'));
}
