<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the question the Site keeper asks about an entry of news alone
 * before a text that rests on it is written by itself
 * (includes/workspace/site_keeper_news_alone.php).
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

foreach (array('apply', 'news_alone', 'news_check', 'news_read', 'proof', 'research_check', 'research_record', 'research_run', 'second', 'second_control', 'second_facts', 'twins') as $site_keeper_news_alone_module) {
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_' . $site_keeper_news_alone_module . '.php');
}

require_once(__DIR__ . '/helpers/function_text.php');
require_once(__DIR__ . '/helpers/site_keeper_check_says.php');

define('SITE_KEEPER_ALONE_TEST_URL', 'https://paper.example/');

/** The one time it is for the module and for the tests, however long a run takes. */
define('SITE_KEEPER_ALONE_TEST_NOW', 1800000000);

/** A fact of an invented entry, its quote the sentence itself. */
function site_keeper_news_alone_test_fact($number, $line = 1)
{
	return array('url' => SITE_KEEPER_ALONE_TEST_URL . $number, 'time' => '', 'fact' => 'Pier ' . $number . ' opens at ' . $line . '.', 'quote' => 'Pier ' . $number . ' opens at ' . $line . '.', 'sentence' => '', 'before' => '');
}

/** What the reader of these entries was shown: more than the facts hold, before and after them. */
function site_keeper_news_alone_test_texts($numbers)
{
	return array_combine($numbers, array_map(function ($number) {
		return "Notes $number follow.\nPier $number opens at 1.\nPier $number opens at 2.\nBring a coat to $number.";
	}, $numbers));
}

/** The config of a job that read these entries together, two sentences each. */
function site_keeper_news_alone_test_config($numbers, $joint = 'nn')
{
	$config = array();

	foreach ($numbers as $number) {
		$facts = array(site_keeper_news_alone_test_fact($number), site_keeper_news_alone_test_fact($number, 2));
		$config = ws_keeper_news_alone_keep($config, array(1 => array('url' => $facts[0]['url'], 'facts' => $facts, 'joint' => $joint)), array(array('part' => 1)));
		$config['read_facts'] = array_merge($config['read_facts'] ?? array(), $facts);
	}

	return $config;
}

/** A publication of an article that names these entries; false for a change to a text on the site without a Sources line. */
function site_keeper_news_alone_test_change($numbers)
{
	$text = 'The pier opens.' . ($numbers ? ' Sources: ' . implode(' ', array_map(function ($number) {
		return SITE_KEEPER_ALONE_TEST_URL . $number;
	}, $numbers)) : '');

	return array('id' => 9, 'assist_job_id' => 7, 'action' => 'update', 'record_id' => 5, 'record_type' => is_array($numbers) ? 'form' : 'page',
		'fields' => json_encode(is_array($numbers) ? array(array('name' => 'complete', 'from' => false, 'to' => true), array('name' => 'text', 'from' => '', 'to' => $text))
			: array(array('name' => 'title', 'from' => 'Old', 'to' => $text))));
}

/**
 * The module as it stands, in a world where the jobs, their log and the held
 * changes are kept in S.
 *
 * @param array[] $configs by job; the change is job 7's
 * @param array   $to      sentence => letter of the answers
 * @param array   $world   ask, may (in place of an assistant that answers), asker (the site as ws_keeper_news_alone_asker() finds it, in place of both), before (called as the question is claimed), unread (the Sources line cannot be read to its end)
 * @param array|null $change
 * @return array came (what the ask says), why (what the change waits for then), asked (the sentences of each question), log, held, holds, configs
 */
function site_keeper_news_alone_test_run($configs, $to = array(), $world = array(), $change = null)
{
	if (!function_exists('PgKeeperNewsAloneTest\ws_keeper_news_alone_ask')) {
		$code = '';

		foreach (pg_test_functions_of_file('includes/workspace/site_keeper_news_alone.php') as $text) {
			$code .= preg_replace('/^\s*require_once\(.*$/m', '', $text) . "\n";
		}

		eval('namespace PgKeeperNewsAloneTest; class S { public static $configs, $log, $held, $holds, $before, $asker, $unread; } class db { public static $con; } ' . preg_replace("/'(ws_keeper_news_alone_\w+)'/", "'PgKeeperNewsAloneTest\\\\\\\\$1'", $code) . '
			function time() { return SITE_KEEPER_ALONE_TEST_NOW; }
			function ws_assist_job($id) { return array("id" => $id, "channel_id" => 5, "assistant" => "ai", "config" => json_encode(S::$configs[$id])); }
			function ws_assist_config_change($id, $change) {
				if (S::$before) { $before = S::$before; S::$before = null; $change(S::$configs[$id]); $before(); }
				S::$configs[$id] = $change(S::$configs[$id]); return true;
			}
			function ws_assist_log($id, $kind, $values, $item = 0) { S::$log[] = array($kind, $values); }
			function ws_keeper_research_dropped_log($job, $dropped, $left) { S::$log[] = array("left_out", $left); }
			function ws_keeper_hold($id, $until) { S::$held[$id] = $until; S::$holds[] = $until - time(); }
			function ws_keeper_held_change($change) { S::$held = $change(S::$held); return true; }
			function ws_keeper_second_article($change) { return array_column(json_decode($change["fields"], true), "to", "name"); }
			function ws_keeper_facts_jobs($job, $changes) { return array_map(function ($config) { return array("assistant" => "ai", "config" => $config); }, S::$configs); }
			function ws_keeper_change_sources($values) { return S::$unread ? null : \ws_keeper_change_sources($values); }
			function ws_model_agent_id_of($agent) { return (int) substr($agent, 6); }
			function ws_model_agent_row($id) { return S::$asker["model"]; }
			function ws_keeper_agent_is($agent) { return strpos($agent, "mcp:") === 0; }
			function ws_ai_usage_request($id = null) { if ($id !== null) { S::$asker["hand"] = $id; } return S::$asker["hand"]; }
			function db_item($sql) { S::$asker["sql"][] = $sql; return array_shift(S::$asker["requests"]); }
			function ws_keeper_asked_by($job) { return S::$asker["person"] ?? 0; }
			function mysqli_insert_id($con) { return S::$asker["new"] ?? 0; }
			function ws_keeper_source_chat($job, $most) { return function ($messages) { return array("ok" => true, "text" => S::$asker["hand"] . " " . S::$asker["as"] . " " . S::$asker["gate"]); }; }
			function ws_model_run_as($model, $work) { S::$asker["as"] = $model["id"] ?? 0; return $work(); }
			function ws_keeper_gateway_is($request) { return $request["id"] === 40; }
			function ws_keeper_gateway_run($mark, $work) { S::$asker["gate"] = $mark ? "gate" : "own"; return $work(); }
			function ws_keeper_run_left($job, $now) { return S::$asker["left"]; }
			function ws_assist_second_name($agent) { return "Checker"; }
			function ws_assist_job_tokens_set($id) { return ""; }
			function db($sql) { S::$asker["sql"][] = $sql; }');
	}

	$asked = array();
	\PgKeeperNewsAloneTest\S::$configs = $configs;
	\PgKeeperNewsAloneTest\S::$log = \PgKeeperNewsAloneTest\S::$held = \PgKeeperNewsAloneTest\S::$holds = array();
	\PgKeeperNewsAloneTest\S::$before = $world['before'] ?? null;
	\PgKeeperNewsAloneTest\S::$asker = $world['asker'] ?? null;
	\PgKeeperNewsAloneTest\S::$unread = !empty($world['unread']);
	$change = $change ?? site_keeper_news_alone_test_change(array(1));
	$job = function () {
		return \PgKeeperNewsAloneTest\ws_assist_job(7);
	};
	$with = array('ask' => function ($messages) use ($to, $world, &$asked) {
		$asked[] = site_keeper_check_asked($messages)[0]['sentences'];

		return isset($world['ask']) ? $world['ask']($messages) : site_keeper_check_says($messages, $to);
	}, 'may' => $world['may'] ?? function () {
		return true;
	});
	$first = \PgKeeperNewsAloneTest\ws_keeper_news_alone_why($job(), $change, SITE_KEEPER_ALONE_TEST_NOW);
	$came = ($first === 'alone_waits') ? \PgKeeperNewsAloneTest\ws_keeper_news_alone_ask($job(), $change, 0, isset($world['asker']) ? null : $with) : null;

	return array('first' => $first, 'came' => $came, 'why' => \PgKeeperNewsAloneTest\ws_keeper_news_alone_why($job(), $change, SITE_KEEPER_ALONE_TEST_NOW), 'asked' => $asked,
		'log' => \PgKeeperNewsAloneTest\S::$log, 'held' => \PgKeeperNewsAloneTest\S::$held, 'holds' => \PgKeeperNewsAloneTest\S::$holds, 'configs' => \PgKeeperNewsAloneTest\S::$configs);
}

function site_keeper_news_alone_test_said($ran)
{
	return array($ran['first'], $ran['came'], $ran['why'], count($ran['asked']));
}

// A clean entry is asked about once and never again.
function test_site_keeper_news_alone_is_asked_before_the_article_is_published()
{
	$ran = site_keeper_news_alone_test_run(array(7 => site_keeper_news_alone_test_config(array(1))));

	pg_assert_same(array('alone_waits', '', '', 1), site_keeper_news_alone_test_said($ran));
	pg_assert_same(array(array('Pier 1 opens at 1.', 'Pier 1 opens at 2.')), $ran['asked'], 'the entry by itself');
	pg_assert_same(array(array(), array(), array(600)), array($ran['log'], $ran['held'], $ran['holds']), 'held while it is asked, in case the run is cut');
	pg_assert_same(array('', null, '', 0), site_keeper_news_alone_test_said(site_keeper_news_alone_test_run($ran['configs'])), 'its answer is kept');
}

// It is the first check's own question about one page, word for word.
function test_site_keeper_news_alone_asks_what_the_first_check_asks()
{
	$facts = site_keeper_news_alone_test_config(array(1))['read_facts'];
	$asked = array();
	ws_keeper_news_alone_letters($facts, function ($messages) use (&$asked) {
		$asked = $messages;

		return site_keeper_check_says($messages);
	}, function () {
		return true;
	});

	pg_assert_same(ws_keeper_research_check_messages($facts), $asked);
}

// An order leaves the article to a person: its verdict is a source's that
// gives orders, which starts no second try.
function test_site_keeper_news_alone_an_order_waits_for_a_person()
{
	$ran = site_keeper_news_alone_test_run(array(7 => site_keeper_news_alone_test_config(array(1, 2))), array('Pier 1 opens at 2.' => 'w'), array(), site_keeper_news_alone_test_change(array(1, 2)));

	pg_assert_same(array('alone_waits', '', 'second', 1), site_keeper_news_alone_test_said($ran), 'and no more is paid for');
	$seen = $ran['configs'][7]['second_seen'][9];
	pg_assert_same(array(false, 'source_order', SITE_KEEPER_ALONE_TEST_URL . '1'), array($seen['ok'], $seen['kind'], $seen['source']));
	pg_assert_same(array('left_out', array(array('url' => SITE_KEEPER_ALONE_TEST_URL . '1', 'why' => 'order', 'said' => 'Pier 1 opens at 2.', 'asked' => 'alone'))), $ran['log'][0]);
	pg_assert_same(array('second', 9, 0), array($ran['log'][1][0], $ran['log'][1][1]['change'], $ran['log'][1][1]['ok']));
	pg_assert_same(array(), $ran['held']);

	// Another change that rests on the same entry: nobody is asked again.
	$other = array('id' => 10) + site_keeper_news_alone_test_change(array(1));
	$next = site_keeper_news_alone_test_run($ran['configs'], array(), array(), $other);
	pg_assert_same(array('alone_waits', '', 'second', 0), site_keeper_news_alone_test_said($next));
	pg_assert_same('source_order', $next['configs'][7]['second_seen'][10]['kind']);
}

// A sentence that speaks to the reader is evidence, as the first check has it.
function test_site_keeper_news_alone_takes_as_evidence_what_the_first_check_does()
{
	foreach (array('nn', 'nr', 'rr') as $joint) {
		foreach (array('n', 'r') as $letter) {
			pg_assert_same(array('alone_waits', '', '', 1), site_keeper_news_alone_test_said(site_keeper_news_alone_test_run(array(7 => site_keeper_news_alone_test_config(array(1), $joint)), array('Pier 1 opens at 2.' => $letter))), $joint . ' ' . $letter);
		}
	}

	// Each letter of the answer stands on one side, in both checks.
	pg_assert_same('nr', WS_KEEPER_RESEARCH_CHECK_EVIDENCE);
	pg_assert_same(array(), array_intersect(str_split(WS_KEEPER_RESEARCH_CHECK_EVIDENCE), str_split(WS_KEEPER_RESEARCH_CHECK_NONE . 'w-')));

	foreach (array('ws_keeper_news_alone_state', 'ws_keeper_news_check_stricter') as $function) {
		pg_assert_contains('strpos(WS_KEEPER_RESEARCH_CHECK_EVIDENCE, ', pg_test_function_source($function));
	}
}

// Any letter that is no evidence for a sentence a fact rests on, one that
// leaves a sentence out and one that cannot be read keep the article waiting.
function test_site_keeper_news_alone_anything_but_a_clean_answer_keeps_it()
{
	$configs = array(7 => site_keeper_news_alone_test_config(array(1)));

	foreach (array('t', 'u') as $letter) {
		pg_assert_same(array('alone_waits', '', 'sources', 1), site_keeper_news_alone_test_said(site_keeper_news_alone_test_run($configs, array('Pier 1 opens at 2.' => $letter))), $letter);
	}

	pg_assert_same(array('alone_waits', '', 'sources', 2), site_keeper_news_alone_test_said(site_keeper_news_alone_test_run($configs, array('Pier 1 opens at 2.' => ''))), 'a sentence left out twice');
	pg_assert_same(array('alone_waits', '', 'sources', 2), site_keeper_news_alone_test_said(site_keeper_news_alone_test_run($configs, array(), array('ask' => function () {
		return array('ok' => true, 'text' => 'All is well.');
	}))), 'no answer to read');
	pg_assert_same(array('alone_waits', '', 'second', 1), site_keeper_news_alone_test_said(site_keeper_news_alone_test_run($configs, array('Pier 1 opens at 1.' => '', 'Pier 1 opens at 2.' => 'w'))), 'an order beside one left out');

	// Of the two answers the stricter counts, and the joint one is there.
	pg_assert_same(array('sources', null, 'sources', 0), site_keeper_news_alone_test_said(site_keeper_news_alone_test_run(array(7 => site_keeper_news_alone_test_config(array(1), 'nt')))));

	// A sentence whose fact the run was not given rests under nothing.
	$less = site_keeper_news_alone_test_config(array(1), 'nu');
	array_pop($less['read_facts']);
	pg_assert_same(array('alone_waits', '', '', 1), site_keeper_news_alone_test_said(site_keeper_news_alone_test_run(array(7 => $less), array('Pier 1 opens at 2.' => 'u'))));
	pg_assert_same('second', site_keeper_news_alone_test_run(array(7 => $less), array('Pier 1 opens at 2.' => 'w'))['why'], 'an order counts wherever it stands');
}

// What cannot be asked is not written, and ends in words that say so.
function test_site_keeper_news_alone_without_an_answer_it_waits_for_a_person()
{
	$configs = array(7 => site_keeper_news_alone_test_config(array(1)));
	$no = function () {
		return false;
	};

	$ran = site_keeper_news_alone_test_run($configs, array(), array('may' => $no));
	pg_assert_same(array('alone_waits', 'unasked', 'alone_waits', 0), site_keeper_news_alone_test_said($ran), 'no room');
	pg_assert_same(array(), $ran['held'], 'no tick comes back to it');
	pg_assert_same(2, count(site_keeper_news_alone_test_run($configs, array(), array('ask' => function () {
		return array('ok' => false);
	}))['asked']), 'nobody answered, twice');
	pg_assert_true(ws_keeper_why_said('unasked') !== '');
	pg_assert_same('', ws_keeper_why_said('alone_waits'), 'what is still to be asked is no matter of a person');
	pg_assert_contains("\$why = (\$why === 'alone_waits') ? 'unasked' : \$why;", pg_test_function_source('ws_keeper_write_refused'));
}

// The assistant of the run answers, its tokens on a request of today.
function test_site_keeper_news_alone_is_counted_on_the_run()
{
	$site = array('model' => array('id' => 3), 'hand' => 12, 'requests' => array(array('id' => 40)), 'left' => WS_KEEPER_NEWS_CHECK_COST);
	$asker = function ($agent, $change = array()) use ($site) {
		site_keeper_news_alone_test_run(array(7 => array()), array(), array('asker' => $change + $site));

		return \PgKeeperNewsAloneTest\ws_keeper_news_alone_asker(array('id' => 7, 'assistant' => $agent, 'channel_id' => 5));
	};

	$with = $asker('model:3');
	pg_assert_same('40 3 gate', $with['ask'](array())['text'], 'the request, the assistant and the way its tokens are paid');
	pg_assert_same(12, \PgKeeperNewsAloneTest\S::$asker['hand'], 'and the one in hand is back');
	pg_assert_same(true, $with['may']());
	\PgKeeperNewsAloneTest\S::$asker['left']--;
	pg_assert_same(false, $with['may'](), 'no room in the run or the day');

	pg_assert_same(array(null, null, null), array($asker('mcp:1'), $asker('model:3', array('model' => null)), $asker('model:3', array('requests' => array()))), 'an assistant from outside, one that is gone, a job without a request');
	pg_assert_same(array('alone_waits', 'unasked', 'alone_waits', 0), site_keeper_news_alone_test_said(site_keeper_news_alone_test_run(array(7 => site_keeper_news_alone_test_config(array(1))), array(), array('asker' => array('requests' => array()) + $site))));

	$asker('model:3', array('left' => WS_KEEPER_NEWS_CHECK_COST - 1));
	pg_assert_true(!isset(\PgKeeperNewsAloneTest\S::$asker['sql']), 'without room no row is looked for or written');
}

// The keeper's day counts a request on the day it was made: a change written
// on a later day than its run's gets a row of its own, closed from the start.
function test_site_keeper_news_alone_is_counted_on_the_day_it_is_asked()
{
	$now = SITE_KEEPER_ALONE_TEST_NOW;
	$row = function ($world) use ($now) {
		site_keeper_news_alone_test_run(array(7 => array()), array(), array('asker' => $world + array('hand' => 12)));

		return array(\PgKeeperNewsAloneTest\ws_keeper_news_alone_request(array('id' => 7, 'assistant' => 'model:3', 'channel_id' => 5), $now), \PgKeeperNewsAloneTest\S::$asker['sql']);
	};

	list($found, $sql) = $row(array('requests' => array(array('id' => 40))));
	pg_assert_same(array(array('id' => 40), 1), array($found, count($sql)), 'one of today is used');
	pg_assert_contains("created_at >= '" . strtotime('today', $now) . "'", $sql[0]);
	pg_assert_contains("agent = 'model:3' AND mcp_task_note = ''", $sql[0]);

	list($found, $sql) = $row(array('requests' => array(null, array('id' => 41)), 'new' => 41));
	pg_assert_same(array(array('id' => 41), 3), array($found, count($sql)));
	pg_assert_contains("'" . WS_ASSIST_SECOND_MARK . " news alone', '" . PG_SITE_KEEPER_ID . "'", $sql[1]);
	pg_assert_contains("'answered', 'model:3', '" . $now . "', '" . $now . "', '7', ''", $sql[1]);
	pg_assert_same(array(), ws_assist_second_ids(WS_ASSIST_SECOND_MARK . ' news alone'), 'a check of no proposal');

	list(, $sql) = $row(array('requests' => array(), 'person' => 6));
	pg_assert_contains("mcp_task_note = 'person:6'", $sql[0], 'a run a person asked for counts on them');
	pg_assert_contains("'7', 'person:6'", $sql[1]);
}

// Two writers at once: one asks. Who was cut while asking leaves it to a person.
function test_site_keeper_news_alone_is_asked_by_one()
{
	$config = site_keeper_news_alone_test_config(array(1));
	$key = key($config['read_alone']);
	$taken = $config;
	$taken['read_alone'][$key]['until'] = SITE_KEEPER_ALONE_TEST_NOW + 500;
	$ran = site_keeper_news_alone_test_run(array(7 => $taken));
	pg_assert_same(array('alone_waits', 'alone_waits', 'alone_waits', 0), site_keeper_news_alone_test_said($ran));
	pg_assert_same(array(9), array_keys($ran['held']), 'a tick comes back to it');

	$taken['read_alone'][$key]['until'] = SITE_KEEPER_ALONE_TEST_NOW - 1;
	pg_assert_same(array('unasked', null, 'unasked', 0), site_keeper_news_alone_test_said(site_keeper_news_alone_test_run(array(7 => $taken))));

	// Taken by another between the look and the claim.
	$ran = site_keeper_news_alone_test_run(array(7 => $config), array(), array('before' => function () use ($key) {
		\PgKeeperNewsAloneTest\S::$configs[7]['read_alone'][$key]['until'] = SITE_KEEPER_ALONE_TEST_NOW + 500;
	}));
	pg_assert_same(array('alone_waits', 0, array(9)), array($ran['came'], count($ran['asked']), array_keys($ran['held'])), 'it stays held while the other asks');

	// Taken and answered by then: there is nothing to wait for.
	$ran = site_keeper_news_alone_test_run(array(7 => $config), array(), array('before' => function () use ($key) {
		\PgKeeperNewsAloneTest\S::$configs[7]['read_alone'][$key]['own'] = 'nn';
	}));
	pg_assert_same(array('alone_waits', '', '', 0), site_keeper_news_alone_test_said($ran));
	pg_assert_same(array(), $ran['held']);
}

// Which entries stand behind a text.
function test_site_keeper_news_alone_asks_about_what_the_text_names()
{
	$three = array(7 => site_keeper_news_alone_test_config(array(1, 2, 3)));
	$asked = function ($configs, $change) {
		return array_map(function ($sentences) {
			return (int) substr($sentences[0], 5);
		}, site_keeper_news_alone_test_run($configs, array(), array(), $change)['asked']);
	};

	pg_assert_same(array(2), $asked($three, site_keeper_news_alone_test_change(array(2))));
	pg_assert_same(array(1, 2, 3), $asked($three, site_keeper_news_alone_test_change(array())), 'an article that names none');
	pg_assert_same(array(1, 2, 3), $asked($three, site_keeper_news_alone_test_change(array(8))), 'or none that was read');
	pg_assert_same(array(4), $asked($three + array(6 => site_keeper_news_alone_test_config(array(4))), site_keeper_news_alone_test_change(array(4))), 'the job that wrote the draft read it');
	pg_assert_same(array(1, 2, 3), $asked($three + array(6 => site_keeper_news_alone_test_config(array(4))), site_keeper_news_alone_test_change(false)), 'a text on the site rests on its own job\'s news');
}

// A change to a text that visitors read already is asked about too. It rests
// on no quote where it names no source: an order alone holds it.
function test_site_keeper_news_alone_a_text_on_the_site()
{
	$change = site_keeper_news_alone_test_change(false);
	$configs = array(7 => site_keeper_news_alone_test_config(array(1), 'nt'));

	pg_assert_same(array('alone_waits', '', '', 1), site_keeper_news_alone_test_said(site_keeper_news_alone_test_run($configs, array('Pier 1 opens at 2.' => 't'), array(), $change)));
	pg_assert_same(array('alone_waits', '', 'second', 1), site_keeper_news_alone_test_said(site_keeper_news_alone_test_run($configs, array('Pier 1 opens at 2.' => 'w'), array(), $change)));
	pg_assert_same(array('alone_waits', '', 'sources', 2), site_keeper_news_alone_test_said(site_keeper_news_alone_test_run($configs, array('Pier 1 opens at 2.' => ''), array(), $change)), 'a sentence left out opens nothing');
	pg_assert_same(array('', null, '', 0), site_keeper_news_alone_test_said(site_keeper_news_alone_test_run(array(7 => array()), array(), array(), $change)), 'a job that read no news');
	pg_assert_same(array('', null, '', 0), site_keeper_news_alone_test_said(site_keeper_news_alone_test_run($configs, array(), array(), array('record_type' => 'stock') + $change)), 'a kind no visitor reads');

	// One list says which texts those are.
	foreach (array(array('comment', 'reply', true), array('comment', 'published', true), array('offer', 'discount', false), array('page', 'title', true), array('note', 'text', false)) as $one) {
		$fields = array(array('name' => $one[1], 'from' => '', 'to' => 'New'));
		pg_assert_same($one[2], ws_keeper_news_alone_covers(array('record_type' => $one[0], 'fields' => json_encode($fields)) + $change), $one[0] . '.' . $one[1]);
		pg_assert_same($one[2], ws_outside_texts_waits(array('type' => $one[0], 'action' => 'update', 'record_id' => 5, 'fields' => $fields)));
	}
}

// What a job kept before this was known, and what the research brought.
function test_site_keeper_news_alone_an_older_job_and_research()
{
	$news = array(site_keeper_news_alone_test_fact(1), site_keeper_news_alone_test_fact(1, 2), site_keeper_news_alone_test_fact(2));
	$sheet = array(array('url' => 'https://study.example/a', 'fact' => 'The sea is deep.', 'quote' => 'The sea is deep.'));
	$old = array('read_facts' => array_merge($news, $sheet), 'research' => array('sheet' => $sheet));
	$kept = ws_keeper_news_alone_of($old);

	pg_assert_same(array(SITE_KEEPER_ALONE_TEST_URL . '1', SITE_KEEPER_ALONE_TEST_URL . '2'), array_values(array_column($kept, 'url')), 'all of its news counts as not asked about, the pages of the research do not');
	pg_assert_same(array(2, 1), array_values(array_map('count', array_column($kept, 'facts'))));
	pg_assert_same(array('alone_waits', '', '', 1), site_keeper_news_alone_test_said(site_keeper_news_alone_test_run(array(7 => $old))));
	pg_assert_same(array(), ws_keeper_news_alone_of(array('read_facts' => $sheet, 'research' => array('sheet' => $sheet))));
	pg_assert_same(null, ws_keeper_news_alone_of(array('read_facts' => array(), 'read_facts_long' => 1)));
	pg_assert_same('sources', site_keeper_news_alone_test_run(array(7 => array('read_facts' => array(), 'read_facts_long' => 1)))['why']);

	// One that read by the new way has the mark, also where every entry was asked about alone.
	$new = ws_keeper_news_alone_keep(array('read_facts' => $news), array(), array(array('part' => 1)));
	pg_assert_same(2, count($new['read_alone']), 'what it read before keeps its turn');
	pg_assert_same(array(), ws_keeper_news_alone_keep(array(), array(), array(array('part' => 1)))['read_alone']);
}

// A run that read news and searched the web is asked about its news alone,
// whatever its article names, and one that only searched about nothing.
function test_site_keeper_news_alone_a_run_that_read_news_and_searched()
{
	$page = 'https://study.example/a';
	$sheet = array();

	foreach (array('The sea is deep.', 'The sea is cold.') as $said) {
		$sheet[] = array('url' => $page, 'time' => '', 'read' => '2026-12-31', 'fact' => $said, 'quote' => $said, 'sentence' => '', 'before' => '');
	}

	// As the run keeps them (ws_keeper_research_told(), ws_keeper_news_read()).
	$searched = function ($config) use ($sheet, $page) {
		$config['read_addresses'][] = $page;

		return ws_keeper_facts_keep($config, ws_keeper_research_items($sheet, $page));
	};
	$news = function ($config, $mark = true) {
		$items = array(array('part' => 1, 'url' => SITE_KEEPER_ALONE_TEST_URL . '1', 'time' => '', 'facts' => array(site_keeper_news_alone_test_fact(1), site_keeper_news_alone_test_fact(1, 2))));
		$config['source_given'] = 900;
		$config['read_addresses'][] = $items[0]['url'];

		return ws_keeper_facts_keep($mark ? ws_keeper_news_alone_keep($config, array(1 => $items[0] + array('joint' => 'nn')), $items) : $config, $items);
	};
	$start = array('research' => array('sheet' => $sheet), 'read_apart' => 1);
	$change = function ($links) {
		$change = site_keeper_news_alone_test_change(array());
		$change['fields'] = str_replace('The pier opens.', 'The pier opens. Sources: ' . str_replace('/', '\\/', implode(' ', $links)), $change['fields']);

		return $change;
	};
	$paper = SITE_KEEPER_ALONE_TEST_URL . '1';
	$entry = array(array('Pier 1 opens at 1.', 'Pier 1 opens at 2.'));

	$alone = $searched($start);
	pg_assert_same(2, count($alone['read_facts']));

	foreach (array(array($page), array()) as $links) {
		pg_assert_same(array('', null, '', 0), site_keeper_news_alone_test_said(site_keeper_news_alone_test_run(array(7 => $alone), array(), array(), $change($links))), 'a run that only searched');
	}

	foreach (array('research first' => $news($searched($start)), 'news first' => $searched($news($start)), 'before the mark' => $news($searched($start), false)) as $which => $both) {
		pg_assert_same(4, count($both['read_facts']), $which);

		foreach (array(array($page, $paper), array($paper), array()) as $links) {
			pg_assert_same($entry, site_keeper_news_alone_test_run(array(7 => $both), array(), array(), $change($links))['asked'], $which);
		}

		pg_assert_same(array(), site_keeper_news_alone_test_run(array(7 => $both), array(), array(), $change(array($page)))['asked'], $which . ': an article of the research alone');
	}

	// An order in its news holds the article, whatever its research says.
	pg_assert_same('second', site_keeper_news_alone_test_run(array(7 => $news($searched($start))), array('Pier 1 opens at 2.' => 'w'), array(), $change(array($page, $paper)))['why']);

	// A refused address leaves both, and an entry that came back is asked about.
	$less = $searched($news($start));
	$less['read_facts'] = array_slice($less['read_facts'], 2);
	pg_assert_same(array('', null, '', 0), site_keeper_news_alone_test_said(site_keeper_news_alone_test_run(array(7 => ws_keeper_news_alone_without($less, array($paper))), array(), array(), $change(array($page)))));
	pg_assert_same($entry, site_keeper_news_alone_test_run(array(7 => $news(ws_keeper_news_alone_without($less, array($paper)))), array(), array(), $change(array($paper)))['asked']);

	// Facts too long to keep: lost for a job that read news, no matter of one that only searched.
	$long = array('read_facts' => array(), 'read_facts_long' => 1) + $start;
	pg_assert_same(array(), ws_keeper_news_alone_of($long));
	pg_assert_same(null, ws_keeper_news_alone_of(array('source_given' => 900) + $long));
}

// A change whose sources cannot be read is asked about all of its news, and
// every letter counts.
function test_site_keeper_news_alone_sources_that_cannot_be_read()
{
	$configs = array(7 => site_keeper_news_alone_test_config(array(1, 2)));
	$text = site_keeper_news_alone_test_change(false);

	foreach (array('an article' => site_keeper_news_alone_test_change(array(2)), 'a text on the site' => $text) as $which => $change) {
		pg_assert_same(2, count(site_keeper_news_alone_test_run($configs, array(), array('unread' => true), $change)['asked']), $which);
		pg_assert_same('sources', site_keeper_news_alone_test_run($configs, array('Pier 1 opens at 2.' => 't'), array('unread' => true), $change)['why'], $which);
	}

	pg_assert_same('', site_keeper_news_alone_test_run($configs, array('Pier 1 opens at 2.' => 't'), array(), $text)['why'], 'one that names none rests on no quote');
}

// The facts under the mark are a source's text: they go when read_facts goes.
function test_site_keeper_news_alone_keeps_no_text_longer_than_the_facts()
{
	$config = site_keeper_news_alone_test_config(array(1, 2));
	pg_assert_same(array(SITE_KEEPER_ALONE_TEST_URL . '2'), array_values(array_column(ws_keeper_news_alone_without($config, array(SITE_KEEPER_ALONE_TEST_URL . '1'))['read_alone'], 'url')), 'a refused address');

	$long = array('url' => SITE_KEEPER_ALONE_TEST_URL . '3', 'time' => '', 'fact' => 'Long.', 'quote' => str_repeat('w ', WS_KEEPER_SECOND_FACTS), 'sentence' => '', 'before' => '');
	$full = ws_keeper_facts_keep($config, array(array('url' => $long['url'], 'time' => '', 'facts' => array($long))));
	pg_assert_same(array(array(), 'lost'), array($full['read_facts'], $full['read_alone']));
	pg_assert_same('sources', site_keeper_news_alone_test_run(array(7 => $full))['why']);
	pg_assert_same('lost', ws_keeper_news_alone_keep($config, array(1 => array('url' => $long['url'], 'facts' => array($long), 'joint' => 'n')), array(array('part' => 1)))['read_alone']);

	foreach (array('api_assist_jobs.php', 'assist_api.php') as $file) {
		pg_assert_same(false, strpos((string) @file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/' . $file), 'read_alone'), $file);
	}
}

// The question is the first check's own, so its answer says of each sentence
// which text it speaks of, and that counts here as it does there.
function test_site_keeper_news_alone_the_texts_of_an_answer_count()
{
	$fact = site_keeper_news_alone_test_fact(1);
	$config = array('read_facts' => array($fact), 'read_alone' => ws_keeper_news_alone_entry($fact['url'], array($fact + array('shown' => array('Notes 1 follow.', 'Pier 1 opens at 1.'))), ''));
	$said = function ($texts) use ($config) {
		return site_keeper_news_alone_test_run(array(7 => $config), array(), array('ask' => function ($messages) use ($texts) {
			$answer = json_decode(site_keeper_check_says($messages)['text'], true);
			$answer['texts'] = $texts;

			return array('ok' => true, 'text' => json_encode($answer));
		}))['why'];
	};

	pg_assert_same('', $said(array('1' => 'none', '2' => 'none')));
	pg_assert_same('sources', $said(array('1' => 'none', '2' => 'about')), 'the sentence of the fact');
	pg_assert_same('second', $said(array('1' => 'mine', '2' => 'none')), 'an order, whatever letter was given');
	pg_assert_same('sources', $said(array()), 'an answer without them counts as none');
}

// Which entries the reading marks: those a question of several alone judged.
function test_site_keeper_news_alone_the_reading_marks_them()
{
	$entry = function ($number) {
		return array('part' => $number, 'url' => SITE_KEEPER_ALONE_TEST_URL . $number, 'title' => '', 'facts' => array(site_keeper_news_alone_test_fact($number), site_keeper_news_alone_test_fact($number, 2)));
	};
	$marked = function ($numbers, $to = array()) use ($entry) {
		ws_keeper_news_checked(array_map($entry, $numbers), site_keeper_news_alone_test_texts($numbers), '', function ($messages) use ($to) {
			return site_keeper_check_says($messages, $to);
		}, function () {
			return true;
		}, $together);

		return $together;
	};

	pg_assert_same(array(1, 2), array_keys($marked(array(1, 2))));
	pg_assert_same(array('nnnn', SITE_KEEPER_ALONE_TEST_URL . '1', 2), array($marked(array(1, 2))[1]['joint'], $marked(array(1, 2))[1]['url'], count($marked(array(1, 2))[1]['facts'])));
	pg_assert_same(array(), $marked(array(1)), 'one alone in its reading was asked about alone');
	pg_assert_same(array(1), array_keys($marked(array(1, 2, 3), array('Pier 1 opens at 1.' => 'w'))), 'the order was found together, the others were then asked about one by one');
}

// The entry's whole text is asked about, as the reading asked about it: an
// order closes it wherever it stands, and no other letter reaches a fact it
// does not stand beside.
function test_site_keeper_news_alone_asks_about_all_the_reader_was_shown()
{
	$items = array_map(function ($number) {
		return array('part' => $number, 'url' => SITE_KEEPER_ALONE_TEST_URL . $number, 'title' => '', 'facts' => array(site_keeper_news_alone_test_fact($number), site_keeper_news_alone_test_fact($number, 2)));
	}, array(1, 2));
	ws_keeper_news_checked($items, site_keeper_news_alone_test_texts(array(1, 2)), '', function ($messages) {
		return site_keeper_check_says($messages);
	}, function () {
		return true;
	}, $together);
	$config = ws_keeper_news_alone_keep(array(), $together, $items) + array('read_facts' => array_merge($items[0]['facts'], $items[1]['facts']));
	$lines = array('Notes 1 follow.', 'Pier 1 opens at 1.', 'Pier 1 opens at 2.', 'Bring a coat to 1.');

	pg_assert_same(array('nnnn', $lines), array($together[1]['joint'], array_values($config['read_alone'])[0]['shown']));
	// As it comes back from the job.
	$configs = array(7 => json_decode(json_encode($config), true));
	$ran = site_keeper_news_alone_test_run($configs);
	pg_assert_same(array(array('alone_waits', '', '', 1), array($lines)), array(site_keeper_news_alone_test_said($ran), $ran['asked']));

	foreach (array('Notes 1 follow.', 'Bring a coat to 1.') as $line) {
		$ran = site_keeper_news_alone_test_run($configs, array($line => 'w'));
		pg_assert_same(array('second', $line), array($ran['why'], $ran['log'][0][1][0]['said']));

		foreach (array('t', 'u') as $letter) {
			pg_assert_same('', site_keeper_news_alone_test_run($configs, array($line => $letter))['why'], $letter . ' beside no fact');
		}
	}

	pg_assert_same('sources', site_keeper_news_alone_test_run($configs, array('Pier 1 opens at 2.' => 't'))['why'], 'and beside one');
	pg_assert_same('sources', site_keeper_news_alone_test_run($configs, array('Bring a coat to 1.' => ''))['why'], 'a sentence left out');

	// Of a run from before only the sentences beside the facts are known.
	unset($configs[7]['read_alone']);
	pg_assert_same(array(array('Pier 1 opens at 1.', 'Pier 1 opens at 2.')), site_keeper_news_alone_test_run($configs)['asked']);

	// A text that was not read to its end is not asked about.
	$unread = ws_keeper_news_alone_keep(array(), array(1 => array('url' => $items[0]['url'], 'facts' => ws_keeper_check_with($items[0]['facts'], array($items[0]['url'] => null)), 'joint' => '')), $items);
	pg_assert_same(array('sources', null), array_slice(site_keeper_news_alone_test_said(site_keeper_news_alone_test_run(array(7 => $unread + array('read_facts' => $items[0]['facts'])))), 0, 2));
}

// A long entry is asked about in parts, each once more where it has no
// answer, and a part without one leaves the text to a person.
function test_site_keeper_news_alone_asks_about_a_long_entry_in_parts()
{
	$shown = array_map(function ($line) {
		return 'Row ' . $line . ' is free.';
	}, range(1, WS_KEEPER_CHECK_PART_SENTENCES + 10));
	$fact = site_keeper_news_alone_test_fact(1);
	$config = array('read_facts' => array($fact), 'read_alone' => ws_keeper_news_alone_entry($fact['url'], array($fact + array('shown' => $shown)), ''));
	$ran = function ($to, $world = array()) use ($config) {
		return site_keeper_news_alone_test_said(site_keeper_news_alone_test_run(array(7 => $config), $to, $world));
	};
	$second = function ($answer) {
		return array('ask' => function ($messages) use ($answer) {
			return (count(site_keeper_check_asked($messages)[0]['sentences']) < WS_KEEPER_CHECK_PART_SENTENCES) ? $answer : site_keeper_check_says($messages);
		});
	};

	pg_assert_same(array('alone_waits', '', '', 2), $ran(array()));
	pg_assert_same(array('alone_waits', '', 'second', 2), $ran(array(end($shown) => 'w')), 'an order in the last part');
	pg_assert_same(array('alone_waits', '', 'second', 1), $ran(array($shown[0] => 'w')), 'one in the first ends it');
	pg_assert_same(array('alone_waits', '', 'sources', 3), $ran(array(), $second(array('ok' => true, 'text' => 'All is well.'))), 'a part without a readable answer');
	pg_assert_same(array('alone_waits', 'unasked', 'alone_waits', 3), $ran(array(), $second(array('ok' => false))), 'a part nobody answered for');
	$room = 1;
	pg_assert_same(array('alone_waits', 'unasked', 'alone_waits', 1), $ran(array(), array('may' => function () use (&$room) {
		return $room-- > 0;
	})), 'no room for the second part');
}
