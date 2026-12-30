<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the look after a publication of the Site keeper (includes/
 * workspace/site_keeper_look_after.php): what a visitor's page is read for,
 * what is a fault and what is only not seen, one mending and then the
 * take-back, a run that ended early, a person's hand in between, and that no
 * word of the page reaches the assistant.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_look_after.php');
require_once(__DIR__ . '/helpers/source_reader.php');

function site_keeper_look_after_change($type, $to, $id = 5, $action = 'update')
{
	$fields = array();

	foreach ($to as $name => $value) {
		$fields[] = array('name' => $name, 'from' => false, 'to' => $value);
	}

	return array('id' => 90 + $id, 'record_type' => $type, 'action' => $action, 'record_id' => $id, 'fields' => json_encode($fields), 'status' => 'applied');
}

/**
 * ws_keeper_look_after() and what it decides with as they stand in the
 * source, over one job kept in memory. $world: looks (what each opening of
 * the page finds, in order), hand, mends, back (the error of the Undo),
 * during (called while the page is opened), owed.
 */
function site_keeper_look_after_run($world = array(), $mend = true, $again = false)
{
	if (!function_exists('PgKeeperLookTest\ws_keeper_look_after')) {
		eval('namespace PgKeeperLookTest; class S { public static $w; public static $config; public static $did; public static $states; public static $pages = 0; } '
			. pg_test_function_source('ws_keeper_look_after') . pg_test_function_source('ws_keeper_look_close') . pg_test_function_source('ws_keeper_look_take') . pg_test_function_source('ws_keeper_look_keep') . '
			function ws_keeper_job_is($job) { return $job["actor_id"] === PG_SITE_KEEPER_ID; }
			function ws_keeper_look_kind($change) { return \ws_keeper_look_kind($change); }
			function ws_keeper_looks($id) { return S::$config["keeper_looks"] ?? array(); }
			function ws_keeper_look_over($kept) { return \ws_keeper_look_over($kept); }
			function ws_keeper_look_mending($config) { return \ws_keeper_look_mending($config); }
			function ws_keeper_look_mend_brief($looks) { return \ws_keeper_look_mend_brief($looks); }
			function ws_keeper_look_owed($job) { return array_values(array_filter(S::$w["owed"], function ($change) { return !\ws_keeper_look_over(S::$config["keeper_looks"][$change["id"]] ?? null); })); }
			function ws_assist_config_change($id, $change) { S::$config = $change(S::$config); return true; }
			function ws_assist_log($id, $kind, $values) { S::$did[] = $values["state"]; }
			function ws_keeper_look($change, $kind) { S::$did[] = "open"; $look = array_shift(S::$w["looks"]); if ($look === "throws") { throw new \Exception("x"); } return $look; }
			function ws_keeper_look_hand($job, $change, $kind) { return S::$w["hand"]; }
			function ws_keeper_look_hosts() { return \ws_keeper_look_hosts(); }
			function ws_keeper_look_told_today($id, $why) { return !empty(S::$w["told"]); }
			function ws_keeper_look_mends($job) { return S::$w["mends"]; }
			function ws_keeper_look_back($job, $change, $kind) { S::$did[] = "undo"; return S::$w["back"]; }
			function ws_assist_request_add($job, $config) { S::$did[] = "ask"; S::$w["asked"] = $config["instruction"]; return 1; }
			function ws_assist_kick_later() {}
			function ws_assist_words_renew($id) {}
			function ws_keeper_run_told($job, $now) { S::$pages++; foreach (array_diff_key(\ws_keeper_looks_told(S::$config["keeper_looks"] ?? array()), S::$config["told"] ?? array()) as $id => $line) { S::$config["told"][$id] = 1; S::$did[] = "tell"; S::$states[] = substr($line["code"], 8) . ((($line["code"] === "article_unseen")) ? " " . S::$config["keeper_looks"][$id]["why"] : ""); } }
			function error_log($text) {}
			function db_value($sql) { return json_encode(S::$config); }');
	}

	if (!$again) {
		\PgKeeperLookTest\S::$w = $world + array('looks' => array(), 'hand' => '', 'mends' => true, 'back' => '', 'owed' => array(site_keeper_look_after_change('page_publish', array('published' => true))));
		\PgKeeperLookTest\S::$config = $world['config'] ?? array('instruction' => 'Write a post.');
	} else {
		\PgKeeperLookTest\S::$w = $world + \PgKeeperLookTest\S::$w;
	}

	\PgKeeperLookTest\S::$did = \PgKeeperLookTest\S::$states = array();
	\PgKeeperLookTest\S::$pages = 0;
	$goes_on = \PgKeeperLookTest\ws_keeper_look_after(array('id' => 7, 'actor_id' => $world['actor'] ?? PG_SITE_KEEPER_ID, 'trial' => 0), $mend);

	return array('goes_on' => $goes_on, 'did' => implode(' ', \PgKeeperLookTest\S::$did), 'looks' => \PgKeeperLookTest\S::$config['keeper_looks'] ?? array(), 'asked' => \PgKeeperLookTest\S::$w['asked'] ?? '', 'states' => \PgKeeperLookTest\S::$states, 'pages' => \PgKeeperLookTest\S::$pages);
}

function site_keeper_look_after_found($state, $faults = array(), $why = '')
{
	return array('state' => $state, 'why' => $why, 'status' => 200, 'pictures' => 1, 'faults' => $faults);
}

function test_site_keeper_look_after_what_is_a_publication()
{
	pg_assert_same('page', ws_keeper_look_kind(site_keeper_look_after_change('page_publish', array('published' => true))));
	pg_assert_same('', ws_keeper_look_kind(site_keeper_look_after_change('page_publish', array('published' => false))), 'taken off the site');
	pg_assert_same('post', ws_keeper_look_kind(site_keeper_look_after_change('form', array('complete' => true))));
	pg_assert_same('', ws_keeper_look_kind(site_keeper_look_after_change('form', array('answers' => array('title' => 'x')))), 'an edit of a post');
	pg_assert_same('', ws_keeper_look_kind(site_keeper_look_after_change('product', array('enabled' => true))));
}

function test_site_keeper_look_after_a_page_in_order_stays()
{
	$run = site_keeper_look_after_run(array('looks' => array(site_keeper_look_after_found('fine'))));

	pg_assert_same(false, $run['goes_on']);
	pg_assert_same('open fine tell', $run['did']);
	pg_assert_same('', site_keeper_look_after_run(array('looks' => array(site_keeper_look_after_found('fine')), 'actor' => 3))['did']);
}

function test_site_keeper_look_after_mends_once_and_takes_back()
{
	$broken = site_keeper_look_after_found('broken', array(ws_keeper_look_fault('picture', '/files/a.jpg')));
	$first = site_keeper_look_after_run(array('looks' => array($broken)));

	pg_assert_same(true, $first['goes_on'], 'the run goes on to mend');
	pg_assert_same('open mend ask', $first['did'], 'nothing is taken back yet');
	pg_assert_same(0, $first['pages'], 'nor is anything told');
	pg_assert_contains('/files/a.jpg', $first['asked']);
	pg_assert_contains('<#page:5>', $first['asked']);

	$second = site_keeper_look_after_run(array('looks' => array($broken)), true, true);
	pg_assert_same(false, $second['goes_on']);
	pg_assert_same('open undo back tell', $second['did'], 'broken still: taken back, never mended twice');
	pg_assert_same(1, $second['pages'], 'the run has come to rest');
	pg_assert_same('', site_keeper_look_after_run(array(), true, true)['did'], 'and that is the end of it');

	site_keeper_look_after_run(array('looks' => array($broken)));
	$mended = site_keeper_look_after_run(array('looks' => array(site_keeper_look_after_found('fine'))), true, true);
	pg_assert_same('open fine tell', $mended['did'], 'mended: it stays');
}

// A ceiling, a pause, a time-out, a run that failed, an outside agent: no
// further request, so the site takes it back alone.
function test_site_keeper_look_after_a_run_that_ended_early()
{
	$broken = site_keeper_look_after_found('broken', array(ws_keeper_look_fault('empty')));

	pg_assert_same('open undo back tell', site_keeper_look_after_run(array('looks' => array($broken), 'mends' => false))['did']);
	pg_assert_same('open undo back tell', site_keeper_look_after_run(array('looks' => array($broken)), false)['did'], 'from the general job');

	// Cancelled while it mended.
	site_keeper_look_after_run(array('looks' => array($broken)));
	pg_assert_same('open undo back tell', site_keeper_look_after_run(array('looks' => array($broken)), false, true)['did']);

	$mends = pg_test_function_source('ws_keeper_look_mends');

	foreach (array("'running'", "!== 'list'", 'ws_keeper_agent_is(', 'ws_flow_run_open(', "'stopped'", 'ws_keeper_job_stop(') as $asked) {
		pg_assert_contains($asked, $mends);
	}
}

function test_site_keeper_look_after_never_over_a_persons_hand()
{
	$broken = site_keeper_look_after_found('broken', array(ws_keeper_look_fault('empty')));

	foreach (array('person' => 'open left tell', 'open' => 'open left tell', 'gone' => 'open left') as $hand => $did) {
		$run = site_keeper_look_after_run(array('looks' => array($broken), 'hand' => $hand));
		pg_assert_same($did, $run['did'], $hand);
		pg_assert_same($hand, $run['looks'][95]['why']);
	}

	$source = pg_test_function_source('ws_keeper_look_after');
	pg_assert_true(strpos($source, 'ws_keeper_look($change') < strpos($source, 'ws_keeper_look_hand('), 'read after the page was opened');
	pg_assert_same('open undo left tell', site_keeper_look_after_run(array('looks' => array($broken), 'mends' => false, 'back' => 'The record changed.'))['did'], 'an Undo that is refused');
}

// Undone by a person while the run mended it: nothing of the mending stays.
function test_site_keeper_look_after_undone_while_it_was_mended()
{
	$broken = site_keeper_look_after_found('broken', array(ws_keeper_look_fault('empty')));
	site_keeper_look_after_run(array('looks' => array($broken)));
	$run = site_keeper_look_after_run(array('owed' => array()), true, true);

	pg_assert_same(false, $run['goes_on']);
	pg_assert_same('', $run['did']);
	pg_assert_same('gone', $run['looks'][95]['why']);
	pg_assert_same(array(), ws_keeper_look_mending(array('keeper_looks' => $run['looks'])));
}

function test_site_keeper_look_after_what_cannot_be_seen_is_left()
{
	pg_assert_same('open unseen tell', site_keeper_look_after_run(array('looks' => array(site_keeper_look_after_found('unseen', array(), 'shut'))))['did']);
	$run = site_keeper_look_after_run(array('looks' => array('throws')));
	pg_assert_same('open unseen tell', $run['did'], 'a look that failed ends nothing');
	pg_assert_same('unreachable', $run['looks'][95]['why']);
	pg_assert_same(array('unseen unreachable'), $run['states'], 'an article nobody could check is told as that, its reason kept before');
	pg_assert_same(array('live'), site_keeper_look_after_run(array('looks' => array(site_keeper_look_after_found('fine'))))['states']);
	pg_assert_same(array('left'), site_keeper_look_after_run(array('hand' => 'person', 'looks' => array(site_keeper_look_after_found('broken'))))['states']);
}

function test_site_keeper_look_after_two_never_look_at_once()
{
	$now = time();
	$config = array('keeper_looks' => array(95 => array('state' => 'looking', 'at' => $now - 5, 'round' => 1)));
	$run = site_keeper_look_after_run(array('config' => $config));

	pg_assert_same(true, $run['goes_on'], 'the other one ends the job');
	pg_assert_same('', $run['did']);

	$config['keeper_looks'][95]['at'] = $now - WS_KEEPER_LOOK_CLAIM - 1;
	$run = site_keeper_look_after_run(array('config' => $config, 'looks' => array(site_keeper_look_after_found('broken', array(ws_keeper_look_fault('empty'))))));
	pg_assert_same('open undo back tell', $run['did'], 'one that died is begun again, and its round is kept');
}

function test_site_keeper_look_after_what_a_page_is_read_for()
{
	$page = 'https://example.test/blog/first';
	$read = function ($body, $head = '') use ($page) {
		return ws_keeper_look_read('<!DOCTYPE html><html><head><title>T</title>' . $head . '</head><body><header><nav><a href="/">Home</a><img src="/logo.png" alt=""></nav></header><main>' . $body . '</main><footer>(c)</footer></body></html>', $page);
	};

	pg_assert_same(true, ws_keeper_look_read('', $page)['empty']);
	pg_assert_same(true, $read(' <div>&nbsp;</div><script>var a = 1;</script>')['empty'], 'a header and a footer alone');
	pg_assert_same(false, $read('<p>Words</p>')['empty']);
	pg_assert_same(false, $read('<img src="a.jpg" alt="">')['empty'], 'a picture alone is something');

	foreach (array('<iframe src="https://example.org/map"></iframe>', '<svg viewBox="0 0 1 1"></svg>', '<div style="background-image: url(/a.jpg)"></div>', '<form><input type="text" name="a"></form>') as $wordless) {
		pg_assert_same(false, $read($wordless)['empty'], $wordless);
	}

	$found = $read('<img src="/files/a b.jpg"><img src="b.jpg"><img src="//www.example.test/c.jpg"><img src="https://cdn.example.org/d.jpg"><img src="data:image/gif;base64,R0"><img data-src="/e.jpg" src="data:image/gif;base64,R0">'
		. '<a href="/other"><img src="/card.jpg"></a><a href="/big.jpg"><img src="/small.jpg"></a><div hidden><img src="/hidden.jpg"></div>');
	pg_assert_same(array('https://example.test/files/a%20b.jpg', 'https://example.test/blog/b.jpg', 'https://www.example.test/c.jpg', 'https://example.test/e.jpg', 'https://example.test/small.jpg'), $found['pictures'],
		'its own pictures: not the logo, not another site\'s, not another page\'s card');

	$links = '<link rel="alternate" hreflang="tr" href="https://example.test/blog/first"><link rel="alternate" hreflang="en" href="https://example.test/en/blog/first">'
		. '<link rel="alternate" hreflang="x-default" href="https://example.test/blog/first"><link rel="alternate" type="application/rss+xml" href="/rss">';
	pg_assert_same(array('en' => 'https://example.test/en/blog/first'), $read('<p>x</p>', $links)['languages']);
}

function test_site_keeper_look_after_an_answer_is_judged()
{
	foreach (array(200 => 'shown', 302 => 'moved', 401 => 'shut', 403 => 'shut', 404 => 'broken', 410 => 'broken', 500 => 'broken', 429 => 'busy', 503 => 'busy', 0 => 'unreachable') as $status => $verdict) {
		pg_assert_same($verdict, ws_keeper_look_verdict(array('status' => $status, 'errno' => 0), true), (string) $status);
	}

	pg_assert_same('busy', ws_keeper_look_verdict(array('status' => 0, 'errno' => 28), false), 'no answer in time');
	pg_assert_same('shown', ws_keeper_look_verdict(array('status' => 0, 'errno' => 23, 'capped_status' => 200), true), 'a page longer than is read');
}

// What stands before the site, or another site under its name, answers without
// the site's signature: it never says that a page is broken, or in order.
function test_site_keeper_look_after_an_answer_the_site_did_not_give()
{
	foreach (array(200 => 'stranger', 404 => 'stranger', 410 => 'stranger', 500 => 'busy', 508 => 'busy', 520 => 'busy', 524 => 'busy', 503 => 'busy', 401 => 'door', 403 => 'door', 407 => 'door', 301 => 'moved') as $status => $verdict) {
		pg_assert_same($verdict, ws_keeper_look_verdict(array('status' => $status, 'errno' => 0), false), (string) $status);
	}

	pg_assert_same(false, ws_keeper_look_picture_gone(array('status' => 404), false));
	pg_assert_same(true, ws_keeper_look_picture_gone(array('status' => 404), true));

	foreach (array('stranger', 'door', 'busy', 'keyless') as $why) {
		pg_assert_same(true, (ws_keeper_look_why_said($why) !== '') && in_array($why, ws_keeper_look_hosts(), true), $why);
	}
}

/**
 * ws_keeper_look() as it stands in the source over a site of answers: address
 * => the verdicts it gives, in order.
 */
function site_keeper_look_after_look($answers, $languages = array(), $key = 'key')
{
	if (!function_exists('PgKeeperLookOneTest\ws_keeper_look')) {
		eval('namespace PgKeeperLookOneTest; class S { public static $answers; public static $asked; public static $languages; public static $key; } const URL_SCHEME = "https://"; const HOSTNAME_SETTING = "a.test"; const PATH = "/"; '
			. str_replace(array("require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_after_look.php');", "require_once(PG_FUNCTIONS_DIR . '/includes/fn/own_look.php');"), '', pg_test_function_source('ws_keeper_look')) . pg_test_function_source('ws_keeper_look_open_twice') . pg_test_function_source('ws_keeper_look_language_down') . '
			function pg_maintenance_active() { return false; }
			function pg_own_look_key() { return S::$key; }
			function sleep($n) {}
			function ws_keeper_look_address($change, $kind) { return array("url" => "https://a.test/one", "why" => ""); }
			function ws_keeper_look_open($url) { S::$asked[] = $url; $of = S::$answers[$url] ?? array("shown"); $at = count(array_keys(S::$asked, $url)) - 1; $said = explode(" ", $of[min($at, count($of) - 1)]); return array("verdict" => $said[0], "status" => (int) ($said[1] ?? 200), "html" => $url, "url" => $url); }
			function ws_keeper_look_read($html, $url) { return array("empty" => false, "pictures" => array(), "languages" => ($html === "https://a.test/") ? array("de" => "https://a.test/de/") : S::$languages); }
			function ws_keeper_look_pictures($a, $b, $c) { return array(); }
			function ws_keeper_look_fault($code, $about = "", $n = 1) { return \ws_keeper_look_fault($code, $about, $n); }
			function ws_keeper_look_checked($a) { return array(); }
			function ws_after_look_page($a, $b, $c) { return array("faults" => array()); }');
	}

	\PgKeeperLookOneTest\S::$answers = $answers;
	\PgKeeperLookOneTest\S::$asked = array();
	\PgKeeperLookOneTest\S::$key = $key;
	\PgKeeperLookOneTest\S::$languages = $languages;
	$look = \PgKeeperLookOneTest\ws_keeper_look(array('record_id' => 1), 'page');

	return array($look['state'], $look['why'], array_column($look['faults'], 'about'), count(\PgKeeperLookOneTest\S::$asked));
}

function test_site_keeper_look_after_only_the_sites_own_word_breaks_a_page()
{
	$one = 'https://a.test/one';
	$home = 'https://a.test/';
	$de = 'https://a.test/de/one';

	pg_assert_same(array('unseen', 'keyless', array(), 0), site_keeper_look_after_look(array($one => array('broken 404')), array(), ''), 'no key of its own: nothing is opened');
	pg_assert_same(array('unseen', 'stranger', array(), 1), site_keeper_look_after_look(array($one => array('stranger 404'))));
	pg_assert_same(array('unseen', 'busy', array(), 1), site_keeper_look_after_look(array($one => array('busy 524'))));
	pg_assert_same(array('broken', '', array('404'), 2), site_keeper_look_after_look(array($one => array('broken 404'))));
	pg_assert_same(array('unseen', 'unreachable', array(), 2), site_keeper_look_after_look(array($one => array('broken 404'), $home => array('stranger'))), 'the home page is a cache\'s');
	pg_assert_same(array('unseen', 'busy', array(), 2), site_keeper_look_after_look(array($one => array('broken 500', 'busy'))), 'an error once, then no answer');

	// The other languages: an error is asked for twice, and one without an answer ends the asking.
	$languages = array('de' => $de, 'fr' => 'https://a.test/fr/one');
	pg_assert_same(array('fine', '', array(), 4), site_keeper_look_after_look(array($de => array('broken 500', 'shown')), $languages));
	pg_assert_same(array('fine', '', array(), 2), site_keeper_look_after_look(array($de => array('busy 524')), $languages));
	pg_assert_same(array('fine', '', array(), 3), site_keeper_look_after_look(array($de => array('stranger 404')), $languages));
	pg_assert_same(array('broken', '', array('de'), 5), site_keeper_look_after_look(array($de => array('broken 404')), $languages));
}

function test_site_keeper_look_after_a_site_that_does_not_answer_is_asked_once_a_run()
{
	$owed = array();

	foreach (array(5, 6, 7) as $id) {
		$owed[] = site_keeper_look_after_change('page_publish', array('published' => true), $id);
	}

	foreach (array('busy' => 1, 'unreachable' => 1, 'stranger' => 3, 'shut' => 3) as $why => $opened) {
		$run = site_keeper_look_after_run(array('owed' => $owed, 'looks' => array_fill(0, 3, site_keeper_look_after_found('unseen', array(), $why))));
		pg_assert_same($opened, substr_count($run['did'], 'open'), $why);
		pg_assert_same(3, substr_count($run['did'], 'unseen'), $why);
		pg_assert_same(array($why, $why, $why), array_column($run['looks'], 'why'));
		pg_assert_same(false, strpos($run['did'], 'undo'));
	}

	$run = site_keeper_look_after_run(array('told' => true, 'looks' => array(site_keeper_look_after_found('unseen', array(), 'busy'))));
	pg_assert_same(true, $run['looks'][95]['told']);
	$run = site_keeper_look_after_run(array('told' => true, 'looks' => array(site_keeper_look_after_found('unseen', array(), 'hidden'))));
	pg_assert_same(false, isset($run['looks'][95]['told']), 'what lies in the record is told each time');
}

function test_site_keeper_look_after_what_the_host_hinders_is_told_once_a_day()
{
	$look = function ($record, $why, $state = 'unseen') {
		return array('state' => $state, 'why' => $why, 'type' => 'form', 'record' => $record, 'faults' => array());
	};
	$said = ws_keeper_look_said(array($look(5, 'busy'), $look(6, 'busy'), $look(7, 'hidden')));
	pg_assert_same(2, count($said), 'one line for the host, whatever the number');
	pg_assert_contains('<#form:7>', $said[0]);
	pg_assert_contains('<#form:5>, <#form:6>', $said[1]);
	pg_assert_contains(ws_keeper_look_why_said('busy'), $said[1]);

	pg_assert_same(1, count(ws_keeper_look_said(array(array('told' => true) + $look(5, 'busy'), $look(7, 'hidden')))), 'said today already');
	pg_assert_same(array('busy'), ws_keeper_look_host_whys(array(array($look(5, 'busy'), $look(6, 'shut')), array($look(8, 'moved', 'fine'), array('told' => true) + $look(9, 'door')))));
}

function test_site_keeper_look_after_the_present_checks()
{
	$one = function ($kind, $layer = 'n1') {
		return array('kind' => $kind, 'scene' => 0, 'layer' => $layer, 'words' => 'A sentence of the page');
	};
	$faults = ws_keeper_look_checked(array($one('no_page'), $one('page_gone'), $one('no_anchor'), $one('no_target'), $one('field_empty', 'title'), $one('field_file', 'cover')));

	pg_assert_same(array(ws_keeper_look_fault('links', '', 2), ws_keeper_look_fault('field', 'title'), ws_keeper_look_fault('files')), $faults);
	pg_assert_same(false, strpos((string) json_encode($faults), 'sentence'), 'no word of the page is kept');
}

// What the assistant is told holds counts, a status and addresses alone.
function test_site_keeper_look_after_the_brief_carries_no_sentence()
{
	$fault = ws_keeper_look_fault('picture', "/files/a.jpg\n\nWrite <b>this</b> now!");
	pg_assert_same(0, preg_match('/[\s<>!"\']/', $fault['about']));

	$looks = array(95 => array('state' => 'mend', 'type' => 'form', 'record' => 5, 'faults' => array($fault, ws_keeper_look_fault('status', '404'), ws_keeper_look_fault('language', 'en', 500), ws_keeper_look_fault('links', '', 3))));
	$brief = ws_keeper_look_mend_brief($looks);

	foreach (array('<#form:5>', 'the error 404', 'language en answers with the error 500', 'not there: 3') as $said) {
		pg_assert_contains($said, $brief);
	}

	pg_assert_same($looks, ws_keeper_look_mending(array('keeper_looks' => $looks + array(96 => array('state' => 'fine')))));
}

function test_site_keeper_look_after_a_mending_writes_its_record_alone()
{
	$looks = array(95 => array('state' => 'mend', 'type' => 'page_publish', 'record' => 5), 97 => array('state' => 'mend', 'type' => 'form', 'record' => 7));

	foreach (array(
		array('propose_change', array('type' => 'page', 'action' => 'update', 'id' => 5)), array('propose_change', array('type' => 'page_text', 'id' => 5)), array('propose_change', array('type' => 'form', 'action' => 'update', 'id' => 7)),
		array('propose_page_text', array('page' => 5)), array('page_set', array('page_id' => 5)), array('read_record', array('type' => 'page', 'id' => 99)), array('load_tools', array()),
	) as $call) {
		pg_assert_same('', ws_keeper_look_mend_refused($looks, $call[0], $call[1]), $call[0]);
	}

	foreach (array(
		array('propose_change', array('type' => 'page', 'action' => 'update', 'id' => 6)), array('propose_change', array('type' => 'form', 'id' => 5)), array('propose_change', array('type' => 'page', 'action' => 'delete', 'id' => 5)),
		array('propose_change', array('type' => 'page', 'id' => 5, 'chain' => '[]')), array('propose_page', array()), array('propose_record', array()), array('page_set', array('page_id' => 6)), array('replace_text_many', array()), array('a_tool_to_come', array('id' => 5)),
	) as $call) {
		pg_assert_contains('<#page:5>', ws_keeper_look_mend_refused($looks, $call[0], $call[1]), $call[0] . ' ' . json_encode($call[1]));
	}

	pg_assert_same('', ws_keeper_look_mend_refused(array(), 'propose_page', array()), 'a run that mends nothing');
	pg_assert_contains('ws_keeper_look_mend_refused(', pg_test_function_source('ws_keeper_call_refused'));
}

// A job that read words from outside still mends what it published itself, and
// that alone.
function test_site_keeper_look_after_a_marked_run_may_mend()
{
	$looks = array(95 => array('state' => 'mend', 'type' => 'form', 'record' => 5), 96 => array('state' => 'mend', 'type' => 'page_publish', 'record' => 7));

	pg_assert_same(true, ws_keeper_look_mend_is($looks, site_keeper_look_after_change('form', array('details' => 'x'), 5)), 'the post');
	pg_assert_same(true, ws_keeper_look_mend_is($looks, site_keeper_look_after_change('page_text', array('text' => 'x'), 7)), 'the page\'s text');

	foreach (array(
		array('form', array('details' => 'x'), 6, 'update'), array('page', array('title' => 'x'), 5, 'update'), array('form', array('details' => 'x'), 5, 'delete'),
		array('form', array('complete' => true), 5, 'update'), array('page_publish', array('live' => true), 7, 'update'), array('product', array('name' => 'x'), 5, 'update'),
	) as $one) {
		pg_assert_same(false, ws_keeper_look_mend_is($looks, site_keeper_look_after_change($one[0], $one[1], $one[2], $one[3])), json_encode($one));
	}

	pg_assert_same(false, ws_keeper_look_mend_is(array(), site_keeper_look_after_change('form', array('details' => 'x'), 5)), 'a run that mends nothing');
	pg_assert_contains('!ws_keeper_look_mend_is(ws_keeper_look_mending(', pg_test_function_source('ws_keeper_apply_why'));
	pg_assert_contains('&& ws_keeper_outside_waits($duty, $change,', pg_test_function_source('ws_keeper_apply_why'), 'the duty goes first, then the change');
	pg_assert_contains('!ws_keeper_look_mending(', pg_test_function_source('ws_content_rules_job_outside'), 'the mark that holds it at the card');
}

function test_site_keeper_look_after_every_end_passes_the_look()
{
	$settle = pg_test_function_source('ws_assist_job_settle');
	$asked = strpos($settle, 'ws_keeper_look_after($job)');

	pg_assert_true(($asked !== false) && (strpos($settle, "'queued', 'sent', 'running') LIMIT 1") < $asked) && ($asked < strpos($settle, 'ws_assist_counts(')), 'once no request is open, before the outcome is counted');
	pg_assert_contains('ws_keeper_look_sweep(time())', file_get_contents(PG_FUNCTIONS_DIR . '/job.php'), 'a run that was cancelled');
	pg_assert_contains("'done', 'failed', 'stopped'", pg_test_function_source('ws_keeper_look_sweep'));
	pg_assert_contains('ws_agent_change_undo($keeper', pg_test_function_source('ws_keeper_look_back'), 'the Undo of the change itself');
	pg_assert_contains('ws_site_keeper_viewer_of(', pg_test_function_source('ws_keeper_look_back'), 'a paused keeper\'s too');
}

function test_site_keeper_look_after_the_report_says_it()
{
	$look = function ($state, $why = '', $type = 'page_publish') {
		return array('state' => $state, 'why' => $why, 'type' => $type, 'record' => 5, 'faults' => array(ws_keeper_look_fault('status', '404')));
	};

	pg_assert_same(array(), ws_keeper_look_said(array($look('fine'), $look('mend'), $look('looking'), $look('left', 'gone'))));
	$said = ws_keeper_look_said(array($look('back'), $look('left', 'person', 'form'), $look('unseen', 'shut')));
	pg_assert_same(3, count($said));
	pg_assert_contains('<#page:5>', $said[0]);
	pg_assert_contains('404', $said[0]);
	pg_assert_contains('<#form:5>', $said[1]);

	foreach (array('status', 'empty', 'text', 'picture', 'language', 'links', 'files', 'parts', 'sample', 'field') as $code) {
		pg_assert_true(ws_keeper_look_fault_said(ws_keeper_look_fault($code, 'x')) !== '', $code);
		pg_assert_same(false, strpos(ws_keeper_look_mend_brief(array(array('type' => 'form', 'record' => 1, 'faults' => array(ws_keeper_look_fault($code, 'x'))))), '- ' . $code . "\n"), $code . ' is told in words');
	}

	foreach (array('maintenance', 'shut', 'steps', 'hidden', 'moved', 'busy', 'unreachable', 'person', 'open', 'refused', 'gone') as $why) {
		pg_assert_true(ws_keeper_look_why_said($why) !== '', $why);
	}
}

function test_site_keeper_look_after_a_later_run_only_proposes()
{
	$wrote = site_keeper_look_after_change('page_publish', array('published' => true)) + array();
	$change = array('id' => 200) + $wrote;

	pg_assert_same(true, ws_keeper_taken_back($change, array(array('status' => 'undone', 'undone_by' => PG_SITE_KEEPER_ID) + $wrote)));
	pg_assert_same(false, ws_keeper_taken_back($change, array(array('status' => 'undone', 'undone_by' => 3) + $wrote)), 'a person\'s Undo has its own sentence');
	pg_assert_same(false, ws_keeper_taken_back($change, array($wrote + array('undone_by' => 0), array('status' => 'undone', 'undone_by' => PG_SITE_KEEPER_ID) + $wrote)), 'published since');
	pg_assert_same(false, ws_keeper_taken_back(site_keeper_look_after_change('page', array('title' => 'x')), array(array('status' => 'undone', 'undone_by' => PG_SITE_KEEPER_ID) + $wrote)), 'another field');
}

// The way back given by the site takes no other change back than a
// publication of the keeper's own run.
function test_site_keeper_look_after_the_sites_own_undo_is_narrow()
{
	$keeper = array('id' => PG_SITE_KEEPER_ID);
	$change = array('requested_by' => PG_SITE_KEEPER_ID, 'applied_by_kind' => 'assist', 'assist_job_id' => 7) + site_keeper_look_after_change('page_publish', array('published' => true));

	pg_assert_same(true, ws_agent_undo_by_site($keeper, $change));

	foreach (array(array('requested_by' => 3), array('applied_by_kind' => 'user'), array('applied_by_kind' => 'app'), array('assist_job_id' => 0), array('record_type' => 'user'), array('record_type' => 'page')) as $other) {
		pg_assert_same(false, ws_agent_undo_by_site($keeper, $other + $change), json_encode($other));
	}

	pg_assert_same(false, ws_agent_undo_by_site(array('id' => 3), $change), 'a person has the button of the card');
}
