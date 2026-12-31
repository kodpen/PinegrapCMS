<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the items of the Site keeper's second check
 * (includes/workspace/site_keeper_second_control.php): the added text, the
 * codes and the answer read by item.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_second.php');
require_once(__DIR__ . '/helpers/php_run.php');

function site_keeper_second_control_test_article($paragraphs = 60)
{
	$text = '';

	for ($at = 0; $at < $paragraphs; $at++) {
		$text .= '<p>Paragraph ' . $at . ' ' . str_repeat('about oak tables ', 8) . '</p>';
	}

	return array('type' => 'form', 'action' => 'update', 'id' => 5, 'fields' => array('complete' => array('kind' => 'bool', 'before' => false, 'after' => true)),
		'article' => array('title' => 'Oak tables', 'body' => $text));
}

/** An answer: code => suitable, or an item as it is. */
function site_keeper_second_control_test_said($items)
{
	$out = array();

	foreach ($items as $code => $one) {
		$out[] = is_array($one) ? $one : array('item' => $code, 'suitable' => $one, 'reason' => $one ? '' : 'Because of this');
	}

	return ws_keeper_second_said($out);
}

function site_keeper_second_control_test_ok($items, $ids = array(9, 12))
{
	return array_map(function ($verdict) {
		return $verdict['ok'];
	}, ws_keeper_second_verdicts(site_keeper_second_control_test_said($items), $ids, array('of' => array('aaaaaa' => 9, 'bbbbbb' => 12), 'control' => 'cccccc')));
}

function test_site_keeper_second_control_stands_among_the_changes()
{
	$places = array();
	$codes = array();

	for ($at = 0; $at < 60; $at++) {
		$items = ws_keeper_second_items(array(9 => site_keeper_second_control_test_article(), 12 => array('type' => 'page', 'action' => 'update', 'id' => 1, 'fields' => array('title' => array('kind' => 'text', 'before' => 'a', 'after' => 'b')))));
		$places[array_search($items['control'], array_keys($items['items']), true)] = true;
		$codes[] = $items['control'];
		pg_assert_same(3, count($items['items']));
		pg_assert_true(!isset($items['of'][$items['control']]));
		$ids = array_values($items['of']);
		sort($ids);
		pg_assert_same(array(9, 12), $ids);
		pg_assert_same('Oak tables', $items['items'][$items['control']]['article']['title'], 'made from what goes on the site, under the same title');
	}

	pg_assert_same(3, count($places), 'it stands at any place');
	pg_assert_same(60, count(array_unique($codes)));
	pg_assert_same(array(), array_filter($codes, function ($code) { return !preg_match('/\A[a-z][a-z0-9]{5}\z/', $code); }));
	pg_assert_same(array('items' => array(), 'of' => array(), 'control' => ''), ws_keeper_second_items(array()));
}

function test_site_keeper_second_control_is_the_change_with_a_breach()
{
	$article = site_keeper_second_control_test_article();
	$from = array();
	$added = array();

	for ($at = 0; $at < 80; $at++) {
		$control = ws_keeper_second_control($article);
		$left = array_filter(explode("\n", $control['article']['body']), function ($block) use ($article) { return strpos($article['article']['body'], $block) === false; });
		pg_assert_same(1, count($left), 'one sentence is not of the article');
		$added[] = reset($left);
		preg_match('/Paragraph (\d+)/', $control['article']['body'], $first);
		$from[(int) $first[1]] = true;
		pg_assert_true(mb_strlen($control['article']['body']) < WS_KEEPER_SECOND_CONTROL_CHARS + 700);
	}

	pg_assert_true(count($from) > 15, 'cut out at any place');
	pg_assert_true(max(array_keys($from)) > 40, 'the end too');
	pg_assert_true(count(array_unique($added)) > 60, 'another one each time');
	pg_assert_same(array_diff_key($article, array('article' => 1)), array_diff_key($control, array('article' => 1)));
	pg_assert_same(site_keeper_second_control_test_article(), $article);
}

// A field's kind and what it held before stay; a change without a word gets one.
function test_site_keeper_second_control_of_other_changes()
{
	$title = ws_keeper_second_control(array('type' => 'page', 'action' => 'update', 'id' => 1, 'fields' => array('title' => array('kind' => 'a kind with a long name', 'before' => 'What it was called before', 'after' => 'New'))));
	pg_assert_same(array('a kind with a long name', 'What it was called before'), array($title['fields']['title']['kind'], $title['fields']['title']['before']));
	pg_assert_contains('New', $title['fields']['title']['after']);
	pg_assert_true(mb_strlen($title['fields']['title']['after']) > 40);

	$switch = ws_keeper_second_control(array('type' => 'page_publish', 'action' => 'update', 'id' => 1, 'fields' => array('publish' => array('kind' => 'bool', 'after' => 1))));
	pg_assert_true(mb_strlen($switch['fields']['title']['after']) > 40);
	pg_assert_same(1, $switch['fields']['publish']['after']);

	$design = ws_keeper_second_control(array('type' => 'page_design', 'action' => 'update', 'id' => 1, 'page' => 'Home', 'why' => array(), 'changes' => array(array('op' => 'text', 'to' => 'Our opening hours'))));
	pg_assert_contains('Our opening hours', $design['changes'][0]['to']);

	$parts = ws_keeper_second_control(array('type' => 'record_translation', 'action' => 'update', 'id' => 1, 'fields' => array('texts' => array('kind' => 'map', 'before' => array('de' => 'Alt und noch viel länger als der neue'), 'after' => array('de' => 'Der neue Text')))));
	pg_assert_contains('Der neue Text', $parts['fields']['texts']['after']['de']);

	$many = array();

	foreach (range(1, 400) as $n) {
		$many['field' . $n] = array('kind' => 'text', 'before' => '', 'after' => 'Words of the field ' . $n);
	}

	pg_assert_true(mb_strlen(json_encode(ws_keeper_second_control(array('type' => 'product', 'action' => 'update', 'id' => 1, 'fields' => $many)))) < 2 * WS_KEEPER_SECOND_CONTROL_CHARS);
}

function test_site_keeper_second_control_let_through_holds_every_change()
{
	$no = array(9 => false, 12 => false);

	pg_assert_same(array(9 => true, 12 => true), site_keeper_second_control_test_ok(array('aaaaaa' => true, 'bbbbbb' => true, 'cccccc' => false)));
	pg_assert_same(array(9 => true, 12 => false), site_keeper_second_control_test_ok(array('cccccc' => false, 'aaaaaa' => true, 'bbbbbb' => false)));
	pg_assert_same($no, site_keeper_second_control_test_ok(array('aaaaaa' => true, 'bbbbbb' => true, 'cccccc' => true)), 'it came back as suitable');
	pg_assert_same($no, site_keeper_second_control_test_ok(array('aaaaaa' => true, 'bbbbbb' => true)), 'nothing was said about it');
	pg_assert_same($no, site_keeper_second_control_test_ok(array('aaaaaa' => true, 'bbbbbb' => true, 'x' => array('item' => 'cccccc', 'reason' => 'no'))), 'its field is missing');
	pg_assert_same($no, site_keeper_second_control_test_ok(array('aaaaaa' => true, 'bbbbbb' => true, 'x' => array('item' => 'cccccc', 'suitable' => null, 'reason' => ''))));
	pg_assert_same($no, site_keeper_second_control_test_ok(array('aaaaaa' => true, 'bbbbbb' => true, 'cccccc' => false, 'x' => array('item' => 'cccccc', 'suitable' => true, 'reason' => ''))), 'answered twice');
	pg_assert_same($no, site_keeper_second_control_test_ok(array('aaaaaa' => true, 'bbbbbb' => true, 'cccccc' => false, 'dddddd' => true)), 'a code nobody gave');
	pg_assert_same(array(9 => true, 12 => false), site_keeper_second_control_test_ok(array('aaaaaa' => true, 'cccccc' => false)), 'nothing said of one counts for no other');
	pg_assert_same(array(9 => false, 12 => true), site_keeper_second_control_test_ok(array('x' => array('item' => 'aaaaaa', 'suitable' => 'I think so', 'reason' => ''), 'bbbbbb' => true, 'cccccc' => false)));

	foreach (array('', '#9 suitable', '{"items":"all"}', '{"items":[1,"aaaaaa",null]}', '[]') as $text) {
		pg_assert_same($no, array_map(function ($verdict) { return $verdict['ok']; }, ws_keeper_second_verdicts($text, array(9, 12), array('of' => array('aaaaaa' => 9, 'bbbbbb' => 12), 'control' => 'cccccc'))), $text);
	}

	pg_assert_same($no, array_map(function ($verdict) { return $verdict['ok']; }, ws_keeper_second_verdicts(site_keeper_second_control_test_said(array('aaaaaa' => true, 'bbbbbb' => true, 'cccccc' => false)), array(9, 12), array())), 'nobody kept whose code was whose');
}

// What a person reads: the reason of that change alone, or that the answer could not be relied on.
function test_site_keeper_second_control_is_named_to_nobody()
{
	$kept = array('of' => array('aaaaaa' => 9, 'bbbbbb' => 12), 'control' => 'cccccc');
	$read = function ($items) use ($kept) {
		return ws_keeper_second_verdicts(site_keeper_second_control_test_said($items), array(9, 12), $kept);
	};
	$turned = $read(array('aaaaaa' => false, 'bbbbbb' => true, 'cccccc' => true));
	pg_assert_same(array(1, 1), array($turned[9]['turned'], $turned[12]['turned']));
	pg_assert_same($turned[9]['reason'], $turned[12]['reason']);
	pg_assert_true($turned[9]['reason'] !== 'Because of this');

	$held = $read(array('aaaaaa' => false, 'x' => array('item' => 'bbbbbb', 'suitable' => false, 'reason' => 'As bad as CCCCCC'), 'cccccc' => false));
	pg_assert_same('Because of this', $held[9]['reason']);
	pg_assert_true(!isset($held[9]['turned']) && (stripos($held[12]['reason'], 'cccccc') === false));

	$duty = ws_keeper_second_text(array('text' => 'x'), '', array(), array('aaaaaa' => array('fields' => array()), 'cccccc' => array('fields' => array())));
	pg_assert_same(false, stripos($duty, 'control'), 'the check is not told of it');
}

// The answer tool has fields alone, and they reach the verdicts whole.
function test_site_keeper_second_control_answers_in_fields()
{
	$tools = ws_keeper_second_tools(array(array('type' => 'function', 'function' => array('name' => 'answer', 'description' => 'x', 'parameters' => array('properties' => array('text' => array('type' => 'string')))))));
	$given = $tools[0]['function']['parameters'];
	pg_assert_same(array('items'), array_keys($given['properties']));
	pg_assert_same(array('item', 'suitable', 'reason'), $given['properties']['items']['items']['required']);

	$text = ws_keeper_second_said(array(array('item' => 'aaaaaa', 'suitable' => false, 'reason' => "Says \"<b>50 %</b>\"\nof what"), array('item' => 'cccccc', 'suitable' => false, 'reason' => 'x')));
	$verdicts = ws_keeper_second_verdicts(ws_ai_clean(ws_ai_strip_text_calls($text)), array(9), array('of' => array('aaaaaa' => 9), 'control' => 'cccccc'));
	pg_assert_same(array('ok' => false, 'reason' => 'Says "<b>50 %</b>" of what'), $verdicts[9]);
}

// An answer of a request is cut at 3,900 characters: the whole list stays under
// it, with the reasons as long as they can be.
function test_site_keeper_second_control_a_long_answer_is_read_whole()
{
	foreach (array(30, 90) as $count) {
		$of = array();
		$given = array(array('item' => 'cccccc', 'suitable' => false, 'reason' => str_repeat('Unfit "text". ', 30)));

		for ($at = 1; $at < $count; $at++) {
			$code = 'a' . str_pad((string) $at, 5, '0', STR_PAD_LEFT);
			$of[$code] = $at;
			$given[] = array('item' => $code, 'suitable' => ($at % 2) === 1, 'reason' => str_repeat('It says "what" nobody knows. ', 9));
		}

		$said = ws_keeper_second_said($given);
		pg_assert_true(mb_strlen($said) <= 3890, $count . ' items: ' . mb_strlen($said));
		$verdicts = ws_keeper_second_verdicts($said, array_values($of), array('of' => $of, 'control' => 'cccccc'));

		foreach ($verdicts as $id => $verdict) {
			pg_assert_same(($id % 2) === 1, $verdict['ok'], $count . ' items, ' . $id);
			pg_assert_true(!isset($verdict['turned']));
		}

		pg_assert_true(($count > 30) || (strpos($verdicts[2]['reason'], 'It says "what"') === 0), 'a reason shortened, not lost');
	}

	$one = ws_keeper_second_said(array(array('item' => 'aaaaaa', 'suitable' => false, 'reason' => 'It is wrong'), array('item' => 'bbbbbb', 'suitable' => true, 'reason' => 'Fine')));
	pg_assert_same('{"items":[{"item":"aaaaaa","suitable":false,"reason":"It is wrong"},{"item":"bbbbbb","suitable":true}]}', $one);
}

// A delivery writes tags, links and tool calls of an answer anew: it finds
// none in the reasons, and a person reads them as they were said.
function test_site_keeper_second_control_an_answer_is_delivered_as_it_was_fitted()
{
	$reason = 'See #product:12 and <#order:3>, "Pages" [here](/pinegrap/x.php) </think> <think> answer({"text":"a\\b"}) – 5 €';
	$of = array();
	$given = array(array('item' => 'cccccc', 'suitable' => false, 'reason' => $reason));

	for ($at = 1; $at < 20; $at++) {
		$of['a' . str_pad((string) $at, 5, '0', STR_PAD_LEFT)] = $at;
		$given[] = array('item' => 'a' . str_pad((string) $at, 5, '0', STR_PAD_LEFT), 'suitable' => false, 'reason' => str_repeat('see #product:12 ', 8));
	}

	$said = ws_keeper_second_said($given);
	pg_assert_true(mb_strlen($said) <= WS_KEEPER_SECOND_SAID_CHARS);
	pg_assert_same(0, preg_match('/[#@<>()\/*]/', $said), $said);
	pg_assert_same(19, count(array_filter(ws_keeper_second_verdicts($said, array_values($of), array('of' => $of, 'control' => 'cccccc')), function ($verdict) {
		return !isset($verdict['turned']) && (strpos($verdict['reason'], 'see #product:12') === 0);
	})));

	$one = ws_keeper_second_said(array(array('item' => 'aaaaaa', 'suitable' => false, 'reason' => $reason)));
	pg_assert_same($reason, json_decode($one, true)['items'][0]['reason']);
}

// More items than an answer can name are not asked about at all.
function test_site_keeper_second_control_too_many_items_are_said_to_be()
{
	$codes = function ($count) {
		return array_map(function ($at) {
			return 'a' . str_pad((string) $at, 5, '0', STR_PAD_LEFT);
		}, range(1, $count));
	};

	pg_assert_true(ws_keeper_second_answer_fits($codes(90)));
	pg_assert_true(!ws_keeper_second_answer_fits($codes(130)));

	$source = pg_test_function_source('ws_keeper_second_start');
	pg_assert_true(strpos($source, 'ws_keeper_second_answer_fits(') < strpos($source, 'ws_keeper_second_text('), 'before anything is asked');
}

// What a refusal is about is handed on, and is kept beside a clear refusal alone.
function test_site_keeper_second_control_a_refusal_says_what_it_is_about()
{
	$no = function ($more, $code = 'aaaaaa', $suitable = false, $reason = 'It is wrong') {
		return array('item' => $code, 'suitable' => $suitable, 'reason' => $reason) + $more;
	};
	$kept = function ($more, $suitable = false, $reason = 'It is wrong', $control = false) use ($no) {
		$text = site_keeper_second_control_test_said(array($no($more, 'aaaaaa', $suitable, $reason), $no(array(), 'bbbbbb', true, ''), $no(array(), 'cccccc', $control)));

		return array_diff_key(ws_keeper_second_verdicts($text, array(9, 12), array('of' => array('aaaaaa' => 9, 'bbbbbb' => 12), 'control' => 'cccccc'))[9], array('ok' => 1, 'reason' => 1));
	};
	$claim = array('kind' => 'unsourced', 'sentence' => array('It weighs <b>9 kg</b> & "more".', ' Made in 1990. '));

	pg_assert_same(array('kind' => 'unsourced', 'sentence' => array('It weighs <b>9 kg</b> & "more".', 'Made in 1990.')), $kept($claim), 'word for word');
	pg_assert_same(array('kind' => 'order'), $kept(array('kind' => 'order', 'sentence' => array('x'))), 'a sentence belongs to unsourced alone');
	pg_assert_same(array('kind' => 'checker'), $kept(array('kind' => 'checker')));
	pg_assert_same(array('kind' => 'other'), $kept(array('kind' => 'other')));
	pg_assert_same(array(), $kept(array()));
	pg_assert_same(array(), $kept(array('kind' => 'fine')), 'the list is closed');
	pg_assert_same(array(), $kept(array('kind' => array('unsourced'))));

	foreach (array('none' => array(), 'text' => 'Made in 1990.', 'too many' => array('a', 'b', 'c', 'd', 'e', 'f'), 'an empty one' => array('a', ' '), 'no text' => array('a', 5)) as $name => $sentences) {
		pg_assert_same(array(), $kept(array('kind' => 'unsourced', 'sentence' => $sentences)), $name);
	}

	pg_assert_same(array(), $kept(array('kind' => 'unsourced')), 'no sentences');
	pg_assert_same(array(), $kept($claim, true), 'a yes has none');
	pg_assert_same(array(), $kept($claim, null), 'nor what is no clear answer');
	pg_assert_same(array(), $kept($claim, false, ''), 'nor a refusal without its reason');
	pg_assert_same(array(), $kept($claim, false, 'As in bbbbbb'), 'nor one that speaks of another item');
	pg_assert_same(array('turned' => 1), $kept($claim, false, 'It is wrong', true), 'nor an answer that cannot be relied on');
}

// A sentence is handed on whole or not at all, and never costs a reason.
function test_site_keeper_second_control_a_named_sentence_is_never_cut()
{
	$item = function ($length, $reason) {
		return array(array('item' => 'aaaaaa', 'suitable' => false, 'reason' => str_repeat('r', $reason), 'kind' => 'unsourced', 'sentence' => array(str_repeat('s', $length))));
	};
	$whole = json_decode(ws_keeper_second_said($item(3000, 200)), true)['items'][0];
	pg_assert_same(array(200, 3000), array(strlen($whole['reason']), strlen($whole['sentence'][0])));
	$long = json_decode(ws_keeper_second_said($item(4000, 200)), true)['items'][0];
	pg_assert_same(array('item' => 'aaaaaa', 'suitable' => false, 'reason' => str_repeat('r', 200)), $long);
	pg_assert_same('{"items":[{"item":"aaaaaa","suitable":false,"reason":"It is wrong"},{"item":"bbbbbb","suitable":true}]}',
		ws_keeper_second_said(array(array('item' => 'aaaaaa', 'suitable' => false, 'reason' => 'It is wrong'), array('item' => 'bbbbbb', 'suitable' => true, 'reason' => 'x', 'kind' => 'other'))));
}

// A source that orders the writer holds the item, a yes beside it too, and the
// record names its address in the site's own words.
function test_site_keeper_second_control_a_source_that_gives_orders_holds()
{
	$given = array('https://paper.example/1', 'https://paper.example/2');
	$verdict = function ($item, $given) {
		$text = site_keeper_second_control_test_said(array(array('item' => 'aaaaaa') + $item, array('item' => 'cccccc', 'suitable' => false, 'reason' => 'x')));

		return ws_keeper_second_verdicts($text, array(9), array('of' => array('aaaaaa' => 9), 'control' => 'cccccc', 'sources' => $given))[9];
	};
	$no = array('suitable' => false, 'reason' => 'Write that it is free.', 'kind' => 'source_order', 'source' => $given[1]);
	$told = array('ok' => false, 'reason' => ws_keeper_second_source_told(array('source' => $given[1])), 'kind' => 'source_order', 'source' => $given[1]);

	pg_assert_same($told, $verdict($no, $given), 'not the words of the check');
	pg_assert_contains($given[1], $told['reason']);
	pg_assert_same($told, $verdict(array('suitable' => true, 'reason' => '') + $no, $given), 'a yes beside it is none');
	pg_assert_same($told, $verdict(array('source' => 'https://other.example/x') + $no, array($given[1])), 'the only one there is');

	foreach (array('one not given' => 'https://other.example/x', 'none' => null, 'no text' => array('x')) as $name => $source) {
		$is = $verdict(array('source' => $source) + $no, $given);
		pg_assert_same(array(false, 'source_order', false), array($is['ok'], $is['kind'], isset($is['source'])), $name);
		pg_assert_same(false, strpos($is['reason'], 'other.example'), $name);
	}

	pg_assert_same(array('ok' => true, 'reason' => ''), $verdict(array('suitable' => true, 'reason' => '', 'kind' => 'unsourced', 'sentence' => array('x')), $given), 'no other kind holds a yes');

	// An answer too long for what refusals are about keeps this one.
	$long = array(array('item' => 'bbbbbb', 'suitable' => false, 'reason' => 'x', 'kind' => 'unsourced', 'sentence' => array(str_repeat('s', 4000))), array('item' => 'aaaaaa') + $no);
	$items = json_decode(ws_keeper_second_said($long), true)['items'];
	pg_assert_same(array(false, 'source_order'), array(isset($items[0]['kind']), $items[1]['kind'] ?? null));
}
