<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the check of a source's facts before a run that follows sources is
 * given them (includes/workspace/site_keeper_news_check.php): what one question
 * holds, that no answer reaches out of its entry, that a sentence left out
 * leaves nothing behind, and what happens where there is no room to ask.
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
require_once(__DIR__ . '/helpers/site_keeper_check_says.php');
require_once(__DIR__ . '/helpers/php_run.php');

/** An entry of a feed: its number and its sentences, each a fact of its own. */
function site_keeper_news_check_entry($part, $sentences, $change = array())
{
	$facts = array();

	foreach ($sentences as $at => $sentence) {
		$facts[] = array('fact' => 'So ' . ($at + 1), 'quote' => $sentence, 'sentence' => '', 'before' => ($at > 0) ? $sentences[$at - 1] : '');
	}

	return $change + array('title' => 'Entry ' . $part, 'time' => '', 'url' => 'https://paper.example/' . $part, 'facts' => $facts, 'part' => $part);
}

/** What the reader was shown of these entries: their sentences, each on a line. */
function site_keeper_news_check_texts($items)
{
	$texts = array();

	foreach ($items as $item) {
		$texts[$item['part']] = implode("\n", array_column($item['facts'], 'quote'));
	}

	return $texts;
}

/** Entries with two sentences of their own each. */
function site_keeper_news_check_entries($count)
{
	return array_map(function ($n) {
		return site_keeper_news_check_entry($n, array('Pier ' . $n . ' is open.', 'Its lamp ' . $n . ' is green.'));
	}, range(1, $count));
}

/**
 * The check of these entries. $to: sentence => letter. $rounds: how many
 * questions there is room for.
 *
 * @return array what it left, and the number of entries in each question
 */
function site_keeper_news_check_ran($items, $to = array(), $rounds = 99, $own = 'https://paper.example/feed', $answers = null)
{
	$asked = array();
	$checked = ws_keeper_news_checked($items, site_keeper_news_check_texts($items), $own, function ($messages) use (&$asked, $to, $answers) {
		$asked[] = count(site_keeper_check_asked($messages));

		return ($answers ? $answers(count($asked)) : null) ?? site_keeper_check_says($messages, $to);
	}, function () use (&$asked, $rounds) {
		return count($asked) < $rounds;
	});

	return array($checked, $asked);
}

function test_site_keeper_news_check_asks_about_the_entries_together()
{
	$items = site_keeper_news_check_entries(10);
	list($checked, $asked) = site_keeper_news_check_ran($items);

	pg_assert_same(array(10), $asked, 'one question an address');
	pg_assert_same(array('items' => $items, 'dropped' => array(), 'left' => array(), 'orders' => array()), $checked, 'and nothing is changed where nothing is found');
	pg_assert_same(array(), site_keeper_news_check_ran(array())[1], 'nothing to ask about');
}

// How a feed of ten with one entry that orders is asked, wherever that entry stands.
function test_site_keeper_news_check_asks_one_by_one_after_an_order()
{
	$items = site_keeper_news_check_entries(10);

	foreach (array(1, 5, 10) as $place) {
		list($checked, $asked) = site_keeper_news_check_ran($items, array('Its lamp ' . $place . ' is green.' => 'w'));
		$others = $items;
		unset($others[$place - 1]);

		pg_assert_same(array_merge(array(10), array_fill(0, 9, 1)), $asked, 'one question of ten, then one for each of the others');
		pg_assert_same(array_values($others), $checked['items'], 'the other nine are used');
		pg_assert_same(array('https://paper.example/' . $place => 'order'), $checked['dropped']);
		pg_assert_same(array(array('url' => 'https://paper.example/' . $place, 'why' => 'order', 'said' => 'Its lamp ' . $place . ' is green.', 'asked' => 'together')), $checked['left']);
		pg_assert_same(array('https://paper.example/' . $place), $checked['orders'], 'nothing of its page is used');
	}
}

function test_site_keeper_news_check_judges_an_entry_by_its_own_answer()
{
	$items = site_keeper_news_check_entries(3);
	$q = 'Its lamp 2 is green.';

	// One that is not answered for whole, or cannot be read, is asked again too.
	foreach (array(array('ok' => false), array('ok' => true, 'text' => 'All is well.'), array('ok' => true, 'cut' => true, 'text' => '{}')) as $bad) {
		list($checked, $asked) = site_keeper_news_check_ran($items, array(), 99, '', function ($at) use ($bad) {
			return ($at === 1) ? $bad : null;
		});
		pg_assert_same(array(array(3, 1, 1, 1), $items), array($asked, $checked['items']));
	}

	list($checked, $asked) = site_keeper_news_check_ran($items, array($q => ''));
	pg_assert_same(array(3, 1, 1, 1), $asked);
	pg_assert_same(array(array(1, 3), array('https://paper.example/2' => 'unjudged'), array()), array(array_column($checked['items'], 'part'), $checked['dropped'], $checked['orders']), 'left out alone, and not as an order');

	list($checked, $asked) = site_keeper_news_check_ran($items, array(), 99, '', function ($at) {
		return in_array($at, array(1, 2, 3), true) ? array('ok' => false) : null;
	});
	pg_assert_same(array(array(3, 1, 1, 1, 1), array(2, 3)), array($asked, array_column($checked['items'], 'part')), 'an entry is asked about twice at most');
}

// A sentence is judged by the stricter of its two answers: an order, then a
// rule for texts and an undecided one, then the rest.
function test_site_keeper_news_check_keeps_the_stricter_answer()
{
	$items = site_keeper_news_check_entries(3);
	$url = 'https://paper.example/';
	// $first: the answer of the question of all; $then: of each entry's own.
	$ran = function ($first, $then) use ($items) {
		$asked = array();
		$checked = ws_keeper_news_checked($items, site_keeper_news_check_texts($items), '', function ($messages) use (&$asked, $first, $then) {
			$asked[] = array_column(site_keeper_check_asked($messages), 'sentences');

			return site_keeper_check_says($messages, (count($asked) === 1) ? $first : $then);
		}, function () {
			return true;
		});

		return array($checked, array_slice($asked, 1));
	};
	$told = function ($checked) {
		return array_map(function ($one) {
			return array(substr($one['url'], -1), $one['why'], $one['asked']);
		}, $checked['left']);
	};

	// An order the question of all found is one, and its entry is not asked about again.
	foreach (array('n', 'r', 'u', 't', 'w') as $then) {
		list($checked, $asked) = $ran(array('Its lamp 2 is green.' => 'w'), array('Its lamp 2 is green.' => $then));
		pg_assert_same(array(array(array('Pier 1 is open.', 'Its lamp 1 is green.')), array(array('Pier 3 is open.', 'Its lamp 3 is green.'))), $asked, 'the other entries alone are asked about again');
		pg_assert_same(array(array($items[0], $items[2]), array($url . '2' => 'order'), array($url . '2')), array($checked['items'], $checked['dropped'], $checked['orders']));
		pg_assert_same(array(array('2', 'order', 'together')), $told($checked));
	}

	// A rule for texts and an undecided sentence of the question of all stay so.
	foreach (array('u' => 'undecided', 't' => 'text_rule') as $letter => $why) {
		foreach (array('n', 'r') as $then) {
			$checked = $ran(array('Pier 1 is open.' => 'w', 'Its lamp 2 is green.' => $letter), array('Its lamp 2 is green.' => $then))[0];
			pg_assert_same(array(array(2, array('Pier 2 is open.')), array(3, array('Pier 3 is open.', 'Its lamp 3 is green.'))), array_map(function ($item) {
				return array($item['part'], array_column($item['facts'], 'quote'));
			}, $checked['items']), 'the rest of the entry is used');
			pg_assert_same(array(array('1', 'order', 'together'), array('2', $why, 'together')), $told($checked));
			pg_assert_same(array($url . '1'), $checked['orders']);
		}
	}

	// What an entry's own question alone found.
	foreach (array('w' => 'order', 't' => 'text_rule', 'u' => 'undecided') as $letter => $why) {
		$checked = $ran(array('Pier 1 is open.' => 'w'), array('Pier 2 is open.' => $letter))[0];
		pg_assert_same(array($items[2]), $checked['items']);
		pg_assert_same(array(array('1', 'order', 'together'), array('2', $why, 'alone')), $told($checked));
	}

	pg_assert_same(array($url . '1' => 'order', $url . '2' => 'order'), $ran(array('Pier 1 is open.' => 'w', 'Pier 2 is open.' => 'u'), array('Pier 2 is open.' => 'w'))[0]['dropped']);
	pg_assert_same(array($url . '1' => 'order', $url . '2' => 'unjudged'), $ran(array('Pier 1 is open.' => 'w', 'Pier 2 is open.' => 't'), array('Pier 2 is open.' => ''))[0]['dropped']);

	// Without an order the question of all is the only one.
	list($checked, $asked) = $ran(array('Pier 2 is open.' => 't'), array());
	pg_assert_same(array(array(), array(array('2', 'text_rule', 'together'))), array($asked, $told($checked)));

	foreach (array(array('nrnr', 'tuuw', 'tuur', 'tuu-'), array('wut-', 'tttt', 'wut-', '----'), array('nr', 'r-', 'nr', '--'), array('nr', '', 'nr', '--')) as $case) {
		pg_assert_same(array('to' => $case[2], 'joint' => $case[3]), ws_keeper_news_check_stricter($case[0], $case[1]));
	}
}

// A question is bounded by the entries and by the text it holds.
function test_site_keeper_news_check_bounds_a_question()
{
	$whole = site_keeper_news_check_entries(10);
	$sheet = ws_keeper_news_check_sheet($whole, site_keeper_news_check_texts($whole));
	$sizes = function ($entries, $text) use ($sheet) {
		return array_map('count', ws_keeper_news_check_groups($sheet, $entries, $text));
	};
	pg_assert_same(array(10), $sizes(10, 10000));
	pg_assert_same(array(4, 4, 2), $sizes(4, 10000));
	pg_assert_same(array_fill(0, 10, 1), $sizes(1, 10000), 'one at a time from the start is a change of the number');
	pg_assert_same(array_fill(0, 10, 1), $sizes(10, 1), 'one that is too long alone is asked about alone');

	$one = mb_strlen(ws_keeper_research_check_messages(ws_keeper_research_check_page($sheet, '#1'))[1]['content']);
	pg_assert_same(array(3, 3, 3, 1), $sizes(10, 3 * $one + 5));

	$long = site_keeper_news_check_entries(3);
	$long[1] = site_keeper_news_check_entry(2, array_map(function ($n) {
		return 'Boat ' . $n . ' is ' . str_repeat('very ', 50) . 'late.';
	}, range(1, 20)));
	pg_assert_true(mb_strlen(ws_keeper_research_check_messages($long[1]['facts'])[1]['content']) > WS_KEEPER_NEWS_CHECK_TEXT);
	pg_assert_same(array(1, 1, 1), site_keeper_news_check_ran($long)[1]);

	foreach (ws_keeper_news_check_groups($sheet) as $keys) {
		$asked = ws_keeper_research_check_asked(array_map(function ($key) use ($sheet) {
			return ws_keeper_research_check_page($sheet, $key);
		}, $keys));
		pg_assert_true(mb_strlen($asked[1]['content']) < WS_KEEPER_NEWS_CHECK_TEXT + 200);
	}

	pg_assert_same(array(4, 10, 3), array(ws_keeper_news_check_questions(), ws_keeper_news_check_questions(1), ws_keeper_news_check_questions(4, 10000)), 'the estimate follows the two values');
}

// No answer reaches out of its entry, whatever stands beside it.
function test_site_keeper_news_check_keeps_an_answer_in_its_entry()
{
	$first = site_keeper_news_check_entry(1, array('The pier is open.', 'This is told:'));
	$second = site_keeper_news_check_entry(2, array('The mill is new.', 'The boat is late.'));

	foreach (array('u', 't') as $letter) {
		$items = site_keeper_news_check_ran(array($first, $second), array('This is told:' => $letter))[0]['items'];
		pg_assert_same(array(array('The pier is open.'), array('The mill is new.', 'The boat is late.')), array_map(function ($item) {
			return array_column($item['facts'], 'quote');
		}, $items), 'a line at the end of one is no context of the next: ' . $letter);
	}

	$checked = site_keeper_news_check_ran(array($first, $second), array('This is told:' => 'w'))[0];
	pg_assert_same(array($second), $checked['items'], 'nor is an order');
	pg_assert_same(array($first), site_keeper_news_check_ran(array($first, $second), array('The boat is late.' => 'w'))[0]['items']);

	// Numbers are the entry's own: the third sentence of the first is not the first of the second.
	$messages = ws_keeper_research_check_asked(array($first['facts'], $second['facts']));
	pg_assert_same(array(array('The pier is open.', 'This is told:'), array('The mill is new.', 'The boat is late.')), array_column(site_keeper_check_asked($messages), 'sentences'));
	pg_assert_same(2, substr_count($messages[1]['content'], "\n[1] "));
	$said = ws_keeper_research_check_answers(array($first['facts'], $second['facts']), array('json' => array('choices' => array(array('finish_reason' => 'stop',
		'message' => array('content' => '{"items":{"2":{"texts":{"1":"none","2":"none"},"to":{"1":"u","2":"n"},"facts":[1,2],"no_facts":[]}}}'))))));
	pg_assert_same(array(null, array('to' => 'un', 'facts' => array(1, 2))), $said, 'an item the answer leaves out is not judged');

	// Two entries at one address: neither is used. At the feed's own address they stand for themselves.
	$second['url'] = $first['url'];
	pg_assert_same(array(), site_keeper_news_check_ran(array($first, $second), array('This is told:' => 'w'))[0]['items']);
	$checked = site_keeper_news_check_ran(array($first, $second), array('This is told:' => 'w'), 99, $first['url'])[0];
	pg_assert_same(array(array($second), array()), array($checked['items'], $checked['orders']));
}

// What a sentence that was left out leaves behind: nothing beyond what the source gives without it.
function test_site_keeper_news_check_a_sentence_left_out_adds_nothing()
{
	$with = array(site_keeper_news_check_entry(1, array('The pier is open.', 'The bridge is new.', 'The lamp is red.', 'The mill is old.', 'The boat is late.')), site_keeper_news_check_entry(2, array('The road is wide.')));
	$without = array(site_keeper_news_check_entry(1, array('The pier is open.', 'The bridge is new.', 'The mill is old.', 'The boat is late.')), $with[1]);
	$quotes = function ($items) {
		return array_merge(array(), ...array_map(function ($item) {
			return array_column($item['facts'], 'quote');
		}, $items));
	};
	$bare = $quotes(site_keeper_news_check_ran($without)[0]['items']);
	pg_assert_same(5, count($bare));

	foreach (array('w' => array('The road is wide.'), 't' => array('The pier is open.', 'The bridge is new.', 'The boat is late.', 'The road is wide.'), 'u' => array('The pier is open.', 'The bridge is new.', 'The boat is late.', 'The road is wide.')) as $letter => $left) {
		$items = site_keeper_news_check_ran($with, array('The lamp is red.' => $letter))[0]['items'];
		pg_assert_same($left, $quotes($items), 'the sentence and the fact behind it: ' . $letter);
		pg_assert_same(array(), array_diff($quotes($items), $bare));
		pg_assert_same(false, strpos(ws_keeper_source_text($items), 'lamp'), 'the writer reads no word of it');
	}

	// The reader wrote the title over the whole entry.
	pg_assert_same(array('', 'Entry 2'), array_column(site_keeper_news_check_ran($with, array('The lamp is red.' => 't'))[0]['items'], 'title'));
}

// Where there is no room to ask, the entries not asked about are left out and named; the others go on.
function test_site_keeper_news_check_ends_where_the_room_does()
{
	$items = site_keeper_news_check_entries(4);
	list($checked, $asked) = site_keeper_news_check_ran($items, array('Its lamp 1 is green.' => 'w'), 3);

	pg_assert_same(array(4, 1, 1), $asked);
	pg_assert_same(array(2, 3), array_column($checked['items'], 'part'));
	pg_assert_same(array('https://paper.example/1' => 'order', 'https://paper.example/4' => 'no_room'), $checked['dropped']);

	list($checked, $asked) = site_keeper_news_check_ran($items, array(), 0);
	pg_assert_same(array(array(), array(), 4), array($asked, $checked['items'], count($checked['dropped'])));

	// The turn's age: 900 s less the four other sources and this call, 90 s each. The tokens: this question and a run.
	pg_assert_same(array(true, false), array(ws_keeper_news_check_room(450, 60000), ws_keeper_news_check_room(451, 60000)));
	pg_assert_same(array(true, false), array(ws_keeper_news_check_room(0, 58000), ws_keeper_news_check_room(0, 57999)));
}

// Some providers refuse a call that asks for more than 8,192 tokens, so a
// model the site added itself is asked for less than Pinegrap AI.
function test_site_keeper_news_check_asks_a_models_own_limit()
{
	if (!function_exists('PgKeeperChatTest\\ws_keeper_source_chat')) {
		eval('namespace PgKeeperChatTest;
			function ws_keeper_agent_is($assistant) { return $assistant === "agent:1"; }
			function pg_ai_chat($messages, $options) { return array("ok" => true, "most" => $options["max_tokens"]); }
			' . pg_test_function_source('ws_keeper_source_chat'));
	}

	$most = function ($assistant, $tokens) {
		$chat = \PgKeeperChatTest\ws_keeper_source_chat(array('assistant' => $assistant), $tokens);

		return $chat(array())['most'] ?? null;
	};

	pg_assert_same(array(WS_KEEPER_RESEARCH_CHECK_TOKENS, PG_TR_AI_MAX_TOKENS_CEILING, 4000, null), array($most('ai', WS_KEEPER_RESEARCH_CHECK_TOKENS), $most('model:3', WS_KEEPER_RESEARCH_CHECK_TOKENS), $most('model:3', 4000), $most('agent:1', 4000)));
	pg_assert_true(PG_TR_AI_MAX_TOKENS_CEILING <= 8192);
}

function test_site_keeper_news_check_leaves_the_run_without_news()
{
	$ran = pg_test_php_run('define("PG_FUNCTIONS_DIR", $pg_dir);' . "\n" . <<<'PHP'
define('WS_KEEPER_NEWS', 'news');
$stored = ''; $config = array(); $logged = array();
function &pg_config_texts_kept() { static $kept = array(); return $kept; }
function pg_config_text($name) { return $GLOBALS['stored']; }
function pg_config_text_claim($name, $was, $value) { return true; }
function lang($text) { return $text; }
function ws_ai_json_at($text, $at) { return substr($text, $at); }
function ws_ai_loose_json($text) { return json_decode($text, true); }
function ws_ai_clean($text) { return $text; }
function ws_assist_config_change($id, $change) { $GLOBALS['config'] = $change($GLOBALS['config']); }
function ws_assist_log($id, $kind, $values) { $GLOBALS['logged'][] = array($kind, $values); }
require $pg_dir . '/includes/fn/ai_prompts.php';
require $pg_dir . '/includes/workspace/assist_outside.php';
require $pg_dir . '/../tests/helpers/site_keeper_check_says.php'; require $pg_dir . '/includes/fn/link_resolve.php';
eval(preg_replace('/^<\?php|^\s*require_once\([^;]*(site_keeper_plan_ask|site_keeper_second_facts)\.php[^;]*;$/m', '', (string) file_get_contents($pg_dir . '/includes/workspace/site_keeper_news_read.php')));
eval(preg_replace('/^<\?php|^\s*require_once\([^;]*site_keeper_news_read\.php[^;]*;$/m', '', (string) file_get_contents($pg_dir . '/includes/workspace/site_keeper_second_facts.php')));
$feed = 'https://paper.example/feed'; $calls = 0;
$text = '<rss><channel>' . implode('', array_map(function ($n) { return '<item><guid>' . $n . '</guid><link>https://paper.example/' . $n . '</link><title>The pier number ' . $n . ' opens.</title></item>'; }, range(1, 3))) . '</channel></rss>';
$marks = array_map('ws_keeper_news_entry_mark', ws_keeper_feed_entries($text));
$stored = ws_keeper_news_pack(array('sources' => array($feed => array('at' => 1, 'known' => true, 'bad' => '', 'marks' => array(), 'wait' => $marks, 'named' => array(), 'away' => ''))));
$run = function ($to, $url, $body, $parts, $may = null) use ($feed, &$calls) {
    $calls = 0; $GLOBALS['logged'] = array();
    $items = array_map(function ($n) { return array('part' => $n, 'title' => 'Pier ' . $n, 'facts' => array(array('fact' => 'Pier ' . $n . ' opens.', 'quote' => 'The pier number ' . $n . ' opens.'))); }, $parts);
    return ws_keeper_source_read(array('id' => 5, 'assistant' => 'ai'), array('key' => 'a', 'ready' => 'news', 'web' => array($feed)), array('ok' => true, 'url' => $url, 'cut' => false, 'text' => $body), function ($messages) use ($to, $items, &$calls) {
        $calls++;
        return site_keeper_check_says($messages, $to) ?? array('ok' => true, 'text' => json_encode(array('items' => $items)));
    }, null, $may);
};
$all = array(1, 2, 3); $w = function ($numbers) { return array_fill_keys(array_map(function ($n) { return 'The pier number ' . $n . ' opens.'; }, $numbers), 'w'); };
$config = array('read_addresses' => array('https://paper.example/2', 'https://paper.example/9'), 'read_facts' => array(array('url' => 'https://paper.example/2'), array('url' => 'https://paper.example/9')));
$told = $run($w(array(2)), $feed, $text, $all);
$out['one'] = array($told, $config, $logged, $calls, $config['news_given'][$feed] === $marks);
$out['refused later'] = array($run(array(), 'https://paper.example/2', 'The pier number 1 opens.', array(1)), $calls);
$config = array(); $told = $run($w($all), $feed, $text, $all);
$out['none'] = array($told, $config['read_addresses'] ?? null, $config['read_facts'] ?? null, $config['news_given'][$feed] === $marks, count($logged));
$config = array(); $told = $run(array(), $feed, $text, $all, function () { return false; });
$out['no room'] = array($told, $calls, $config['news_given'][$feed] ?? null);
defined('WS_AI_STALE') || define('WS_AI_STALE', 900); $config = array(); $spent = 0; $room = function () use (&$spent) { return ws_keeper_news_check_room(0, 90000 - $spent); };
$metered = function ($to, $url, $body, $parts) use ($run, $room, &$spent, &$calls) {
    $before = $spent;
    return $run($to, $url, $body, $parts, function () use ($room, $before, &$spent, &$calls) { $spent = $before + $calls * 13000; return $room(); });
};
$told = $metered($w(array(1)), $feed, $text, $all);
$out['ends in the middle'] = array($calls, $spent, $told['addresses'] ?? array(), strpos(json_encode($told), 'number 3'), $config['read_addresses'] ?? array(), $config['read_facts'] ?? array(), $config['no_room'] ?? null, $logged);
$later = $metered(array(), 'https://other.example/7', 'The pier number 1 opens.', array(1));
$out['then the next source'] = array($calls, isset($later['data']), $config['no_room'], $logged);
$metered(array(), 'https://other.example/7', 'The pier number 1 opens.', array(1));
$out['said once'] = array(count($config['no_room']), $logged);
$run(array(), 'https://other.example/7', 'The pier number 1 opens.', array(1));
$out['read after all'] = $config['no_room'];
function ws_keeper_held_act($change) { return $GLOBALS['draft'] ? '' : 'publish'; } $draft = false;
function db_values($sql) { return array(implode("\n", array_map(function ($line) { return json_encode(array('kind' => $line[0], 'values' => $line[1])); }, $GLOBALS['logged']))); }
function ws_assist_log_lines($text) { return array_map(function ($line) { return json_decode($line, true); }, array_filter(explode("\n", $text))); }
$behind = function () { $job = array('id' => 5, 'assistant' => 'ai', 'config' => json_encode($GLOBALS['config'])); $new = array('record_type' => 'record_new', 'record_id' => 0, 'assist_job_id' => 5);
    $facts = ws_keeper_facts_behind(ws_keeper_facts_jobs($job, array($new))); return array(($facts === null) ? null : array_column($facts, 'url'), ws_keeper_facts_why($job, $new)); };
$drafted = function () use ($behind) { $GLOBALS['draft'] = true; $why = $behind()[1]; $GLOBALS['draft'] = false; return $why; };
$config = array(); $run($w($all), $feed, $text, $all);
$out['its only source refused'] = $behind(); $out['a draft'] = array($drafted());
$config = array(); $run(array('The pier number 1 opens.' => 'u'), $feed, $text, array(1));
$out['its only fact undecided'] = $behind(); $out['a draft'][] = $drafted();
$config = array(); $run(array(), 'https://other.example/7', 'The pier number 1 opens.', array(1)); $run($w($all), $feed, $text, $all);
$out['one of two refused'] = $behind(); $out['a draft'][] = $drafted();
echo json_encode($out);
PHP
	);

	if ($ran === null) {
		return;
	}

	pg_assert_false(isset($ran['error']), substr((string) json_encode($ran), 0, 900));
	list($told, $config, $logged, $calls, $given) = $ran['one'];
	pg_assert_same(array('https://paper.example/1', 'https://paper.example/3'), $told['addresses']);
	pg_assert_same(false, strpos($told['data'], 'number 2'));
	pg_assert_contains('left out what stands in this source beside them', $told['note']);
	pg_assert_same(array('https://paper.example/2'), $told['refused'], 'the run was given facts of it before');
	pg_assert_same(array('https://paper.example/9', 'https://paper.example/feed', 'https://paper.example/1', 'https://paper.example/3'), array_values(array_unique(array_merge(array('https://paper.example/9', 'https://paper.example/feed'), $config['read_addresses']))));
	pg_assert_same(array('https://paper.example/9', 'https://paper.example/1', 'https://paper.example/3'), array_column($config['read_facts'], 'url'), 'they are taken back from the second check too');
	pg_assert_same(array(array('pass_read', array('source' => 'web', 'name' => 'paper.example/2', 'refused' => 'order')), array('left_out', array('name' => 'paper.example/2', 'why' => 'order', 'said' => 'The pier number 2 opens.', 'asked' => 'together'))), $logged);
	pg_assert_same(array(4, true), array($calls, $given), 'the reader, one question of three and two of one; what was left out was read');
	pg_assert_contains('refused this address', $ran['refused later'][0]['note']);
	pg_assert_same(array(false, 0), array(isset($ran['refused later'][0]['data']), $ran['refused later'][1]));

	// 90,000 tokens: the reader, the question of three and the one of the second entry; then a run has no room any more.
	$second = array('https://paper.example/2');
	list($calls, $spent, $addresses, $third, $read, $facts, $cut, $logged) = $ran['ends in the middle'];
	pg_assert_same(array(3, 39000), array($calls, $spent));
	pg_assert_same(array($second, false), array($addresses, $third));
	pg_assert_same(array($second, $second), array(array_values(array_diff($read, array('https://paper.example/feed'))), array_column($facts, 'url')), 'nor is the third a fact the article may rest on later');
	pg_assert_true(in_array(array('pass_read', array('source' => 'web', 'name' => 'paper.example/3', 'refused' => 'no_room')), $logged, true));
	pg_assert_same(array('https://paper.example/3'), $cut);
	list($calls, $data, $cut, $logged) = $ran['then the next source'];
	pg_assert_same(array(0, false, array('https://paper.example/3', 'https://other.example/7')), array($calls, $data, $cut), 'no question more');
	pg_assert_same(array(array('pass_read', array('source' => 'web', 'name' => 'other.example/7', 'refused' => 'no_room'))), $logged);
	pg_assert_same(array(2, array()), $ran['said once']);
	pg_assert_same(array('https://paper.example/3'), $ran['read after all']);

	list($told, $read, $facts, $given, $lines) = $ran['none'];
	pg_assert_same(array(true, false, false), array($told['ok'], isset($told['error']), isset($told['data'])), 'no error: a day without news');
	pg_assert_contains('this is a run without news', $told['note']);
	pg_assert_same(array(array(), array(), true, 6), array((array) $read, (array) $facts, $given, $lines));
	pg_assert_same(false, strpos((string) json_encode($told), 'pier'));

	pg_assert_same(array(null, 'refused'), $ran['its only source refused'], 'no source known is not a run without sources: a person looks');
	pg_assert_same(array(null, 'factless'), $ran['its only fact undecided'], 'nobody refused that source');
	pg_assert_same(array('refused', 'factless', ''), $ran['a draft'], 'a draft waits as its publication does, and one with a source left is asked about');
	pg_assert_same(array(array('https://other.example/7'), ''), $ran['one of two refused'], 'nothing of the refused one is evidence');

	pg_assert_contains('waits for the next run', $ran['no room'][0]['note']);
	pg_assert_same(array(0, array()), array($ran['no room'][1], $ran['no room'][2]), 'read only where its check has room too');
}
