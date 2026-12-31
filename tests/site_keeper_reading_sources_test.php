<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what the Site keeper's checks of a source, the facts behind an
 * article, a duty's plan, a second try and the second assistant's answer say
 * of a text a pattern could not read to its end: never that it is clean, nor
 * that nothing was said in it.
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

foreach (array('news_read', 'research', 'research_check', 'second_facts', 'plan', 'second', 'second_control', 'second_try_guard') as $keeper_file) {
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_' . $keeper_file . '.php');
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_outside.php');
require_once(__DIR__ . '/helpers/stopped_patterns.php');

/**
 * What $do answers at each limit that stops a pattern at another place, each
 * answer once. A test asks for whole answers before the first stopped one: a
 * pattern is kept as it was compiled.
 */
function _site_keeper_reading_sources_answers($do, $most = 60)
{
	$out = array();

	for ($steps = 0; $steps <= $most; $steps++) {
		$answer = pg_test_patterns_stopped($do, $steps);

		if (!in_array($answer, $out, true)) {
			$out[] = $answer;
		}
	}

	return $out;
}

function _site_keeper_reading_sources_items($fact, $quote, $title = 'A ferry')
{
	return array(array('part' => 1, 'title' => $title, 'facts' => array(array('fact' => $fact, 'quote' => $quote))));
}

function test_site_keeper_reading_sources_a_fact_not_read_is_not_proved()
{
	$source = ws_keeper_source_parts('The ferry costs 12 euro from May on.', 'https://a.example/1', array());
	$false = _site_keeper_reading_sources_items('The ferry costs 99 euro.', 'The ferry costs 12 euro');
	$true = _site_keeper_reading_sources_items('The ferry costs 12 euro.', 'The ferry costs 12 euro');

	pg_assert_same(array(), ws_keeper_source_checked($false, $source)['items']);
	$read = null;
	pg_assert_same(1, count(ws_keeper_source_checked($true, $source, $read)['items']));
	pg_assert_same(true, $read);

	pg_assert_same(array(array()), _site_keeper_reading_sources_answers(function () use ($false, $source) {
		return ws_keeper_source_checked($false, $source)['items'];
	}), 'wherever it stops, a figure no quote holds is no fact');

	foreach (_site_keeper_reading_sources_answers(function () use ($true, $source) {
		$read = null;

		return array(ws_keeper_source_checked($true, $source, $read)['items'], $read);
	}) as $answer) {
		pg_assert_same($answer[1], $answer[0] !== array(), 'nothing proved is said only of what was read');
	}

	$long = _site_keeper_reading_sources_items('The ferry costs 12 euro.', 'The ferry costs 12 euro', 'The ferry of 99 euro');
	pg_assert_same('', ws_keeper_source_checked($long, $source)['items'][0]['title']);

	foreach (_site_keeper_reading_sources_answers(function () use ($long, $source) {
		return array_column(ws_keeper_source_checked($long, $source)['items'], 'title');
	}) as $titles) {
		pg_assert_false(in_array('The ferry of 99 euro', $titles, true), 'nor is a title of a figure it could not read');
	}
}

function test_site_keeper_reading_sources_a_source_not_read_is_told_so()
{
	$source = ws_keeper_source_parts("The ferry costs 12 euro.\nThe bridge is closed.", 'https://a.example/1', array());
	pg_assert_same(true, ws_keeper_source_whole($source));
	pg_assert_same(false, pg_test_patterns_stopped(function () use ($source) {
		return ws_keeper_source_whole($source);
	}));
	pg_assert_same(false, ws_keeper_source_whole(ws_keeper_source_parts("not \xC3 UTF-8", 'https://a.example/1', array())), 'a broken letter');
	pg_assert_same(false, ws_keeper_source_whole(array('lines' => array("a \xC3 line")) + $source), 'a broken new line');

	// Asked before the reading call is paid for, and once more after it.
	$text = pg_test_function_source('ws_keeper_source_read');
	pg_assert_true(strpos($text, 'ws_keeper_source_whole($source)') < strpos($text, '$chat(ws_keeper_source_messages('));
	pg_assert_contains('($all === null) || !$whole', $text);
	pg_assert_same(0, substr_count(pg_test_function_source('ws_keeper_research_facts'), 'preg_'));
}

function test_site_keeper_reading_sources_a_line_not_read_is_not_quoted()
{
	$lines = array('The old bridge stays closed until spring', 'A storm closes the harbour tonight');
	$items = array(array('facts' => array(array('fact' => 'x', 'quote' => 'The old bridge stays closed'))));
	$whole = ws_keeper_source_quoted($lines, $items);
	pg_assert_same(1, count($whole));

	foreach (_site_keeper_reading_sources_answers(function () use ($lines, $items) {
		$read = null;

		return array(ws_keeper_source_quoted($lines, $items, $read), $read);
	}) as $answer) {
		pg_assert_same($answer[1] ? $whole : array(), $answer[0]);
	}
}

function test_site_keeper_reading_sources_a_day_not_read_is_no_day()
{
	$body = '<head><meta name="a" content="b"><meta property="article:published_time" content="2026-12-05"></head>';
	pg_assert_same('2026-12-05', ws_keeper_research_page_day($body, '2026-12-31'));
	pg_assert_same('', ws_keeper_research_page_day('<head></head>', '2026-12-31'), 'read, and none stands there');
	$other = $body . '<meta property="article:published_time" content="2025-01-01">';

	foreach (_site_keeper_reading_sources_answers(function () use ($other) {
		return ws_keeper_research_page_day($other, '2026-12-31');
	}, 200) as $day) {
		pg_assert_true(in_array($day, array(null, '2026-12-05'), true), 'never "none", nor another one: ' . var_export($day, true));
	}
}

function test_site_keeper_reading_sources_the_sheets_check_is_given_every_line_or_none()
{
	$sheet = array(array('url' => 'https://a.example/1', 'fact' => 'One.', 'quote' => "It is\none"), array('url' => 'https://a.example/1', 'fact' => 'Two.', 'quote' => 'It is two'));
	pg_assert_contains("1. One. | Quote: \"It is one\" | The quote is the whole sentence\n2. Two. | Quote: \"It is two\"", ws_keeper_research_check_messages($sheet)[1]['content']);
	pg_assert_same(array(), pg_test_patterns_stopped(function () use ($sheet) {
		return ws_keeper_research_check_messages($sheet);
	}));
	$sheet[1]['quote'] = "It is \xC3 two";
	pg_assert_same(array(), ws_keeper_research_check_messages($sheet), 'a broken letter');
}

function test_site_keeper_reading_sources_two_figures_not_read_are_apart()
{
	$facts = function ($one, $two) {
		return array(array('url' => 'u', 'quote' => $one), array('url' => 'u', 'quote' => $two));
	};
	$read = null;
	pg_assert_same(false, ws_keeper_facts_apart($facts('It costs 12 euro', 'It is open until 8'), $read));
	pg_assert_same(true, $read);
	pg_assert_same(false, ws_keeper_facts_apart($facts('It opened in 1990', 'It opened in 2001'), $read), 'a year is not asked');

	foreach (array($facts('It costs 12 euro', 'It costs 13 euro'), $facts('It costs 12 euro', 'It is open until 8')) as $at => $two) {
		foreach (_site_keeper_reading_sources_answers(function () use ($two) {
			$read = null;

			return array(ws_keeper_facts_apart($two, $read), $read);
		}) as $answer) {
			pg_assert_true($answer[0] || ($answer[1] && ($at === 1)), 'one that was not read is not said to agree');
		}
	}

	$why = pg_test_function_source('ws_keeper_facts_why');
	pg_assert_contains("return \$read ? 'apart' : 'sources';", $why);
}

function test_site_keeper_reading_sources_records_not_read_are_unknown()
{
	pg_assert_same(array('form:7'), ws_keeper_facts_in_text('<#form:7> A title'));
	pg_assert_same(array(), ws_keeper_facts_in_text('No record'));
	pg_assert_same(array('unknown:1'), pg_test_patterns_stopped(function () {
		return ws_keeper_facts_in_text('<#form:7> A title');
	}));

	$shown = array('articles' => "<#form:7> A title\n<#form:9> Another");
	pg_assert_same(array('form:7', 'form:9'), ws_keeper_facts_shown('read_posts', array(), $shown)['shown']);
	pg_assert_same(array('unknown:1'), pg_test_patterns_stopped(function () use ($shown) {
		return ws_keeper_facts_shown('read_posts', array(), $shown)['shown'];
	}));

	// The run is told such a text with its broken letter mended.
	$broken = ws_keeper_facts_shown('read_posts', array(), array('articles' => "<#form:7> A \xC3 title"))['shown'];
	pg_assert_same(array(defined('JSON_INVALID_UTF8_SUBSTITUTE') ? 'form:7' : 'unknown:1'), $broken);
	pg_assert_same(array('unknown:1'), ws_keeper_facts_shown('read_posts', array(), array('articles' => '<#form:7> A title', 'n' => INF))['shown'], 'one that could not be written down whole');

	$bare = array('articles' => "<#form:7> A\n<#form:9> B\n<#page:4> C", 'without_words' => array(7, '4'));
	pg_assert_same(array('form:9'), ws_keeper_facts_shown('read_posts', array(), $bare)['shown']);
}

function test_site_keeper_reading_sources_a_plan_not_read_permits_nothing()
{
	$text = 'Publish the news by yourself every morning';
	pg_assert_same(true, ws_keeper_words_stand('the  NEWS', $text));
	$read = null;
	pg_assert_same(false, ws_keeper_words_stand('the shop', $text, $read));
	pg_assert_same(true, $read, 'read, and they do not stand there');

	foreach (_site_keeper_reading_sources_answers(function () use ($text) {
		$read = null;

		return array(ws_keeper_words_stand('the shop', $text, $read), ws_keeper_words_stand('the news', $text, $read), $read);
	}) as $answer) {
		pg_assert_same(false, $answer[0]);
		pg_assert_true($answer[1] || !$answer[2], 'not read is told apart from not there');
	}

	pg_assert_same(false, ws_keeper_words_stand('the news', "the news \xC3", $read));
	pg_assert_same(false, $read, 'a broken letter');

	$duty = array('key' => 'news', 'ready' => 'news', 'text' => $text, 'can' => true, 'publish_day' => '3');
	$whole = ws_keeper_duty($duty);
	pg_assert_same(array('news', true, 3), array($whole['ready'], $whole['can'], $whole['publish_day']));
	// The shared line reader hands trim() a null then.
	set_error_handler(function () {
		return true;
	}, E_DEPRECATED);
	$stopped = pg_test_patterns_stopped(function () use ($duty) {
		return ws_keeper_duty($duty);
	});
	restore_error_handler();
	pg_assert_same(false, $stopped['can'], 'a duty nobody can tell apart from a ready one');
	pg_assert_same(1, $stopped['publish_day']);
	pg_assert_same(array(true, '', null, false), pg_test_patterns_stopped(function () {
		return array(ws_keeper_publish_day_large('3'), ws_keeper_key('news'), ws_keeper_wake(array('type' => 'event', 'event' => 'form.sent')), ws_keeper_may_delete('ai', 'page', function () {
			return 'site';
		}));
	}));
}

function test_site_keeper_reading_sources_a_right_whose_words_were_not_read_is_offered_off()
{
	$duty = function ($more) {
		return ws_keeper_duty($more + array('key' => 'a', 'ready' => 'news', 'text' => 'Look at the news.', 'can' => true, 'areas' => array('page_text' => 'propose')));
	};
	$new = $duty(array('text' => 'Look at the news. Mend the texts by yourself.', 'areas' => array('page_text' => 'apply')));
	$new['because'] = array('page_text' => 'Mend the texts by yourself');
	$new['areas'] = array('page_text' => 'apply');
	$old = $duty(array());
	$old['areas'] = array('page_text' => 'propose');
	$off = function () use ($old, $new) {
		return ws_keeper_plan_unticked(array('assistant' => 'ai', 'duties' => array($old)), array('assistant' => 'ai', 'duties' => array($new)))['duties']['a']['areas'] ?? array();
	};
	pg_assert_same(array(), $off(), 'asked for on new words');
	pg_assert_same(array('page_text' => 'propose'), pg_test_patterns_stopped($off));
}

function test_site_keeper_reading_sources_a_verdict_not_read_is_no_yes()
{
	$text = "#12 suitable\n#12 not suitable: it is made up\n#13 suitable";
	$ok = function ($text) {
		return array_column(ws_assist_second_verdicts($text, array(12, 13)), 'ok');
	};
	pg_assert_same(array(false, true), $ok($text));

	foreach (_site_keeper_reading_sources_answers(function () use ($ok, $text) {
		return $ok($text);
	}, 200) as $answer) {
		pg_assert_true(in_array($answer, array(array(false, true), array(false, false)), true), json_encode($answer));
	}

	pg_assert_same(array(false, false), $ok("#12 suitable\n#12 not suitable: \xC3\n#13 suitable"), 'a line with a broken letter may have been a no');
	pg_assert_same(array(), pg_test_patterns_stopped(function () {
		return ws_assist_second_ids(WS_ASSIST_SECOND_MARK . ' #12');
	}), 'still a review, which allows nothing');
	pg_assert_same(array('model:7', '', 'ai'), array(ws_assist_second_key('model:7'), ws_assist_second_key('other'), ws_assist_second_key('ai')));
	pg_assert_same('model:7', pg_test_patterns_stopped(function () {
		return ws_assist_second_key('model:7');
	}), 'a box that names a second assistant is not one without');
}

function test_site_keeper_reading_sources_the_added_text_stays_a_text()
{
	$text = '<p>' . str_repeat('The ferry runs every hour. ', 20) . '</p>';
	pg_assert_contains('The ferry runs', ws_keeper_second_excerpt($text, 'A breach.'));
	pg_assert_contains('The ferry runs', pg_test_patterns_stopped(function () use ($text) {
		return ws_keeper_second_excerpt($text, 'A breach.');
	}), 'or the breach alone would show which one is ours');
	pg_assert_contains('The ferry', ws_keeper_second_excerpt("The ferry \xC3 runs", 'A breach.'));

	foreach (_site_keeper_reading_sources_answers(function () {
		return ws_keeper_second_escaped('{"field":"f1","from":"a <b>","to":"c"}');
	}) as $said) {
		pg_assert_true(($said === '') || (json_decode($said, true) === array('field' => 'f1', 'from' => 'a <b>', 'to' => 'c')), 'whole or none: ' . $said);
	}
}

function test_site_keeper_reading_sources_a_second_text_not_read_is_held()
{
	$was = '<p>The table folds. It is new. It weighs 10 000 g and does not rust.</p>';
	$named = array('It weighs 10 000 g and does not rust.');
	$roles = array(1 => 'text');
	$broken = function ($is) use ($was, $named, $roles) {
		return ws_keeper_try_broken(array('answers' => array(1 => $was)), array('answers' => array(1 => $is)), $roles, $named);
	};

	foreach (array(
		'a sentence added'       => str_replace('</p>', ' It is ours.</p>', $was),
		'a number cut in two'    => str_replace('10 000 g', '000 g', $was),
		'turned round'           => str_replace('does not rust', 'does rust', $was),
		'more than was named'    => '<p>The table folds.</p>',
		'a long gap in it'       => str_replace('</p>', ' It' . str_repeat(' ', 400) . 'is ours.</p>', $was),
	) as $name => $is) {
		pg_assert_true($broken($is) !== '', $name);
		pg_assert_false(in_array('', _site_keeper_reading_sources_answers(function () use ($broken, $is) {
			return $broken($is);
		}, 500), true), 'wherever it stops: ' . $name);
	}

	$good = str_replace(' It weighs 10 000 g and does not rust.', '', $was);
	$found = ws_keeper_try_found(array(1 => $was), $roles, $named);
	pg_assert_same($named, $found);

	foreach (_site_keeper_reading_sources_answers(function () use ($was, $roles, $named) {
		return ws_keeper_try_found(array(1 => $was), $roles, $named);
	}, 120) as $answer) {
		pg_assert_true(in_array($answer, array($named, array()), true));
	}

	pg_assert_true($broken("<p>The table folds. It is \xC3 new.</p>") !== '', 'a broken letter');
	pg_assert_same($good, ws_keeper_try_tidy($good));
	pg_assert_true(pg_test_patterns_stopped(function () use ($good) {
		return ws_keeper_try_tidy($good);
	}) === $good, 'a text that could not be tidied stays');
}
