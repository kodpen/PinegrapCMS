<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the sentences of a live article the Site keeper's second check
 * asks no source for (includes/workspace/site_keeper_second_stood.php).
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_second_stood.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/answer_fields.php');
require_once(__DIR__ . '/helpers/php_run.php');

/** The sentences that count as old in a text that became another one. */
function site_keeper_second_stood_test_old($was, $is, $more = array())
{
	$roles = array('title' => 'title', 'summary' => 'summary', 'body' => 'text', 'color' => 'category');

	return ws_keeper_stood_of(array('body' => $was) + ($more['from'] ?? array()), array('body' => $is) + ($more['to'] ?? array()), $roles)['body'] ?? array();
}

function test_site_keeper_second_stood_keeps_what_was_added_to()
{
	$was = '<h2>Mill</h2><p>The mill was built by two brothers. It grinds <b>oats</b>.</p><p>We open at nine.</p>';
	$all = array('Mill', 'The mill was built by two brothers.', 'It grinds <b>oats</b>.', 'We open at nine.');

	pg_assert_same($all, site_keeper_second_stood_test_old($was, $was . '<p>A new wheel came in May.</p>'));
	pg_assert_same($all, site_keeper_second_stood_test_old($was, $was . "\n<h2>News</h2>\n<p>A new wheel came.</p>"));
	pg_assert_same(array('The mill is old.', 'We sell flour.'), site_keeper_second_stood_test_old("The mill is old.\nWe sell flour.", "The mill is old.\r\nWe sell flour.\r\n\r\nA new wheel came."));
	pg_assert_same(array('Çay &amp; kahve var.'), site_keeper_second_stood_test_old('<p>Çay &amp; kahve var.</p>', '<p>Çay &amp; kahve var.</p><p>Yeni.</p>'));

	// Space alone makes no other sentence; a word does.
	pg_assert_same(array('The mill is old.'), site_keeper_second_stood_test_old('<p>The mill is old.</p>', "<p>\n The  mill&nbsp;is old. </p>\n<p>New.</p>"));

	// Added between two, each of which stays.
	$lines = '<p>One.</p><hr><p>Two.</p><hr><p>Three.</p>';
	pg_assert_same(array('One.', 'Two.', 'Three.'), site_keeper_second_stood_test_old($lines, '<p>One.</p><hr><p>New.</p><hr><p>Two.</p><hr><p>Three.</p>'));
}

// A piece of news at the top, inside a paragraph and at the end leaves every other sentence old.
function test_site_keeper_second_stood_wherever_the_news_goes()
{
	$first = 'The mill is <b>old</b>.';
	$second = 'It grinds oats!';
	$third = 'We open early.';
	$all = array($first, $second, $third);
	$news = 'A new wheel came in May.';
	$was = '<p>' . $first . ' ' . $second . '</p><p>' . $third . '</p>';
	$places = array(
		'a paragraph on top'    => '<p>' . $news . '</p>' . $was,
		'first in a paragraph'  => '<p>' . $news . ' ' . $first . ' ' . $second . '</p><p>' . $third . '</p>',
		'inside a paragraph'    => '<p>' . $first . ' ' . $news . ' ' . $second . '</p><p>' . $third . '</p>',
		'last in a paragraph'   => '<p>' . $first . ' ' . $second . ' ' . $news . '</p><p>' . $third . '</p>',
		'between two'           => '<p>' . $first . ' ' . $second . '</p><p>' . $news . '</p><p>' . $third . '</p>',
		'last of all'           => $was . '<p>' . $news . '</p>',
	);

	foreach ($places as $place => $is) {
		pg_assert_same($all, site_keeper_second_stood_test_old($was, $is), $place);
	}

	// A short name or month at the end is no abbreviation.
	pg_assert_same(array('He lives in Rome.', 'Ask Ann.'), site_keeper_second_stood_test_old('<p>He lives in Rome. Ask Ann.</p>', '<p>He lives in Rome. ' . $news . ' Ask Ann.</p>'));

	// An altered sentence is new, and the one after it.
	pg_assert_same(array($first), site_keeper_second_stood_test_old($was, str_replace('oats', 'rye', $was)));
	pg_assert_same(array('The mill is old.', 'We open early.'), site_keeper_second_stood_test_old("The mill is old. We open early.", "The mill is old. " . $news . " We open early."), 'without tags');
}

// What an old sentence says may hang on the one before it: without that one it is new.
function test_site_keeper_second_stood_without_the_one_before_it()
{
	$after = 'The mill burned down.';
	$cases = array(
		'the sentence before it went'        => array('<p>A rumour went round. ' . $after . ' Ask us.</p>', '<p>' . $after . ' Ask us.</p>'),
		'the sentence before it was altered' => array('<p>A rumour went round. ' . $after . ' Ask us.</p>', '<p>A report went round. ' . $after . ' Ask us.</p>'),
		'the paragraph before it went'       => array('<p>A rumour went round.</p><p>' . $after . '</p><p>Ask us.</p>', '<p>' . $after . '</p><p>Ask us.</p>'),
		'the heading before it went'         => array('<h2>Rumours</h2><p>' . $after . '</p><h2>More</h2><p>Ask us.</p>', '<p>' . $after . '</p><h2>More</h2><p>Ask us.</p>'),
		'news took its place'                => array('<p>A rumour went round. ' . $after . ' Ask us.</p>', '<p>A new wheel came. ' . $after . ' Ask us.</p>'),
		'it was moved'                       => array('<p>A rumour went round. ' . $after . ' Ask us.</p>', '<p>' . $after . ' Ask us. A rumour went round.</p>'),
		'a line of plain text went'          => array("A rumour went round.\n" . $after . "\nAsk us.", $after . "\nAsk us."),
	);

	foreach ($cases as $case => $texts) {
		$old = site_keeper_second_stood_test_old($texts[0], $texts[1]);
		pg_assert_same(false, in_array($after, $old, true), $case);
		pg_assert_same(true, in_array('Ask us.', $old, true), $case . ', the one after that');
	}

	pg_assert_same(array('A rumour went round.', $after), site_keeper_second_stood_test_old('<p>A rumour went round. ' . $after . '</p>', '<p>A rumour went round. A new wheel came. ' . $after . '</p>'), 'news in between');
	pg_assert_contains('Where a new sentence changes whom or what an old one speaks of, that old one is new too.', implode("\n", ws_keeper_stood_rules()));
}

// Where a sentence's end is not sure, the paragraph is one: untouched it is old, touched it is new.
function test_site_keeper_second_stood_a_paragraph_that_cannot_be_split()
{
	$cases = array(
		'an abbreviation'      => 'Ask for Dr. Miller. He is in.',
		'one of two letters'   => 'We sell oats, rye, e.g. Flour is out.',
		'one without a vowel'  => 'Oats bzw. Rye are here. Come in.',
		'one of the list'      => 'Ask for Prof. Miller. He is in.',
		'a date'               => 'We open on 3. May again. Come in.',
		'a year at the end'    => 'The mill was built in 1890. Come in.',
		'a small letter next'  => 'It costs ungef. two a bag. Come in.',
		'a number next'        => 'It costs ungef. 2 a bag. Come in.',
		'a tag over the end'   => 'The <b>mill is old. Come</b> in.',
		'a tag never closed'   => 'The <b>mill is old. Come in.',
		'a quotation over it'  => 'Ann said: &quot;It is old. Come in.&quot;',
		'brackets over it'     => 'It is open (not on Mondays. Or so).',
		'a line without an end' => 'The mill does not<br>Open on Mondays.',
		'a picture in between' => 'The mill does not <img src="/a.png"> Open on Mondays.',
	);

	foreach ($cases as $case => $text) {
		$was = '<p>' . $text . '</p><p>It is old here.</p>';
		pg_assert_same(2, count(site_keeper_second_stood_test_old($was, $was . '<p>New.</p>')), $case);
		pg_assert_same(array('Ask us.'), site_keeper_second_stood_test_old($was . '<p>Ask us.</p>', '<p>' . $text . ' A new wheel came.</p><p>It is old here.</p><p>Ask us.</p>'), $case . ', touched');
	}

	// A line of a text without tags that goes on in the next one.
	pg_assert_same(array('Ask us.'), site_keeper_second_stood_test_old("The mill does not\nopen on Mondays.\nCome in.\nAsk us.", "The mill does\nopen on Mondays.\nCome in.\nAsk us."));
}

function test_site_keeper_second_stood_anything_altered_is_new()
{
	$was = '<p>First one.</p><p>The mill was built in 1890.</p><p>Last one.</p>';
	$cases = array(
		'a figure'             => '<p>First one.</p><p>The mill was built in 1891.</p><p>Last one.</p>',
		'a word'               => '<p>First one.</p><p>The barn was built in 1890.</p><p>Last one.</p>',
		'an end sign'          => '<p>First one.</p><p>The mill was built in 1890?</p><p>Last one.</p>',
		'a new half'           => '<p>First one.</p><p>The mill was built in 1890, and it heals colds.</p><p>Last one.</p>',
		'a link in it'         => '<p>First one.</p><p>The <a href="https://shop.example">mill</a> was built in 1890.</p><p>Last one.</p>',
		'a new half before it' => '<p>First one.</p><p>All doctors say: The mill was built in 1890.</p><p>Last one.</p>',
		'a half on its line'   => '<p>First one.</p><p>All doctors say<br>The mill was built in 1890.</p><p>Last one.</p>',
		'inside a quotation'   => '<p>First one.</p><p>Ann says: "No. The mill was built in 1890. Go."</p><p>Last one.</p>',
		'a tag over two'       => '<p>First one.</p><p><s>So it is. The mill was built in 1890. Yes.</s></p><p>Last one.</p>',
		'another tag'          => '<p>First one.</p><blockquote>The mill was built in 1890.</blockquote><p>Last one.</p>',
		'a class'              => '<p>First one.</p><p class="big">The mill was built in 1890.</p><p>Last one.</p>',
		'moved'                => '<p>First one.</p><p>Last one.</p><p>The mill was built in 1890.</p>',
		'an entity'            => '<p>First one.</p><p>The mill was built in&#32;1890.</p><p>Last one.</p>',
	);

	foreach ($cases as $case => $is) {
		pg_assert_same(false, in_array('The mill was built in 1890.', site_keeper_second_stood_test_old($was, $is), true), $case);
	}

	// What stands under another heading by now, near or further up.
	$was = '<h2>Oats</h2><h3>Price</h3><p>Two a bag.</p><p>Three for five.</p>';
	pg_assert_same(array('Oats', 'Price', 'Two a bag.', 'Three for five.'), site_keeper_second_stood_test_old($was, $was . '<p>New.</p>'));
	pg_assert_same(array(), site_keeper_second_stood_test_old($was, str_replace('Oats', 'Rye', $was)), 'the heading two levels up');
	pg_assert_same(array('Oats', 'Price', 'Two a bag.'), site_keeper_second_stood_test_old($was, str_replace('<p>Three', '<h3>Gifts</h3><p>Three', $was)));
}

function test_site_keeper_second_stood_in_doubt_is_new()
{
	$was = '<p>The mill is open.</p><p>It is old.</p>';

	// The same sentence stands once more, alone or inside a new one.
	pg_assert_same(array('It is old.'), site_keeper_second_stood_test_old($was, $was . '<h2>Now</h2><p>The mill is open!</p>'));
	pg_assert_same(array('It is old.'), site_keeper_second_stood_test_old($was, $was . '<p>Nobody says that the mill is open. The mill is open.</p>'));
	pg_assert_same(array('It is old.'), site_keeper_second_stood_test_old($was, $was . '<p>New.</p>', array('from' => array('summary' => 'x'), 'to' => array('summary' => 'The mill is open.'))));

	// Another title turns what stands under it.
	pg_assert_same(array(), site_keeper_second_stood_test_old($was, $was . '<p>New.</p>', array('from' => array('title' => 'Mill'), 'to' => array('title' => 'Lies about the mill'))));

	// Another field's old text is none of this one.
	pg_assert_same(array(), ws_keeper_stood_of(array('note' => 'For staff alone.'), array('body' => 'For staff alone.', 'note' => 'For staff alone. New.'), array('body' => 'text')));
	pg_assert_same(array(), ws_keeper_stood_of(array('note' => 'For staff alone.'), array('note' => "For staff alone.\nNew."), array('body' => 'text')), 'no field of the article');

	// Tags that do not fit, and a text that is no UTF-8, are not read.
	pg_assert_same(array(), site_keeper_second_stood_test_old('<p>One.</div><p>Two.</p>', '<p>One.</div><p>Two.</p><p>New.</p>'));
	pg_assert_same(array(), site_keeper_second_stood_test_old("<p>One \xC3.</p>", "<p>One \xC3.</p><p>New.</p>"));
	pg_assert_same(array(), ws_keeper_stood_of(null, array('body' => 'One.'), array('body' => 'text')));
}

function test_site_keeper_second_stood_of_a_very_large_article()
{
	$was = '';

	for ($at = 0; $at < 1500; $at++) {
		$was .= '<p>Number ' . $at . ' here.</p>';
	}

	$old = site_keeper_second_stood_test_old($was, $was . '<p>New.</p>');
	pg_assert_same(WS_KEEPER_STOOD_MOST, count($old), 'what is past the limit counts as new');
	pg_assert_same('Number 0 here.', $old[0]);
}

// The list is for the question alone: a refusal stays one, whatever it names.
function test_site_keeper_second_stood_never_turns_a_refusal()
{
	$of = array('of' => array('aaaaaa' => 9), 'control' => 'cccccc', 'sources' => array());

	foreach (array(array('The mill was built in 1890.'), array()) as $named) {
		$text = ws_keeper_second_said(array(array('item' => 'aaaaaa', 'suitable' => false, 'reason' => 'No quote states this.', 'kind' => 'unsourced', 'sentence' => $named), array('item' => 'cccccc', 'suitable' => false, 'reason' => 'It breaks a rule.')));
		$verdict = ws_keeper_second_verdicts($text, array(9), $of)[9];
		pg_assert_same(array(false, 'No quote states this.'), array($verdict['ok'], $verdict['reason']));
	}

	foreach (array('ws_keeper_second_verdicts', 'ws_keeper_second_items_keep') as $function) {
		pg_assert_same(false, stripos(pg_test_function_source($function), 'stood'), $function);
	}
}

/** The old sentences a handed text lists for the change; the added item lists no more of them. */
function site_keeper_second_stood_test_listed($text)
{
	preg_match_all('/"' . preg_quote(WS_KEEPER_STOOD_KEY, '/') . '": (\{.*?\n\s*\})/s', $text, $found);
	$lists = array_map(function ($list) {
		return json_decode($list, true)['body'];
	}, $found[1]);
	usort($lists, function ($a, $b) {
		return count($b) - count($a);
	});

	return $lists[0] ?? array();
}

/** What the check is handed of one stored change, every reading of the site made up. */
function site_keeper_second_stood_test_start($row, $facts = array())
{
	if (!function_exists('PgKeeperStood\ws_keeper_second_start')) {
		$strip = function ($name) {
			return preg_replace('/^\s*require_once\(.*$/m', '', pg_test_function_source($name));
		};
		eval('namespace PgKeeperStood; class S { public static $row = array(); public static $facts = array(); public static $url = "https://site.example/mill"; public static $now = array(); public static $same = 0; public static $asked = ""; public static $began = ""; public static $written = 900; public static $article = null; }
			function ws_keeper_job_duty($job) { return array("text" => "Write about the mill."); }
			function ws_assist_second_ids($note) { return array(3); }
			function db_items($sql) { return (strpos($sql, "FROM ws_ai_changes") !== false) ? array(S::$row) : array(); }
			function db_value($sql) { if (strpos($sql, "MIN(created_at)") !== false) { S::$began = $sql; return 1000; } if (strpos($sql, "COUNT(*)") === false) { return 4; } S::$asked = $sql; return S::$same; }
			function ws_keeper_second_article($change) { return S::$article; }
			function ws_assist_pl_record($id) { return array(); }
			function ws_keeper_pictures_all($job, $change, $stored) { return array(); }
			function ws_keeper_design_changes($job, $ids) { return array(); }
			function ws_content_rules() { return ""; }
			function ws_keeper_facts_given($job, $rows) { return array("facts" => S::$facts, "why" => ""); }
			function ws_keeper_own_fields_listed($job, $changes) { return $changes; }
			function ws_keeper_own_quotes_given() { return array(); }
			function ws_keeper_own_quotes_text() { return ""; }
			function ws_keeper_names_text() { return ""; }
			function ws_keeper_facts_jobs() { return array(); }
			function ws_keeper_facts_given_keep($job, $rows) { return true; }
			function ws_keeper_second_items_keep($job, $request, $items) { return true; }
			function ws_keeper_unmarked_changes($changes, $rows) { return \ws_keeper_unmarked_changes($changes, $rows, "Written by an AI."); }
			function ws_keeper_second_change($change, $types, $duty) { $types = \ws_change_types(); $fields = array(); foreach (\ws_keeper_second_fields($change) as $name => $field) { $fields[$name] = array("kind" => $name) + (((string) $change["action"] === "create") ? array() : array("before" => "(may hold a visitor\'s words, left out)")) + array("after" => $field["to"]); } return array("type" => $change["record_type"], "action" => $change["action"], "id" => (int) $change["record_id"], "fields" => $fields); }
			function ws_keeper_look_address($change, $kind) { return array("url" => S::$url, "why" => ""); }
			function ws_change_record($type, $id) { return array("__answers" => S::$now, "last_modified_timestamp" => S::$written); }
			function ws_keeper_article_form($form, $closed) { return array("writes" => array("title" => "title", "body" => "text")); }
			function ws_assist_second_state($system, $text) { return array("text" => $text); }
			' . $strip('ws_keeper_stood_on_site') . $strip('ws_keeper_stood_listed') . $strip('ws_keeper_second_start'));
	}

	\PgKeeperStood\S::$row = $row;
	\PgKeeperStood\S::$facts = $facts;
	$start = \PgKeeperStood\ws_keeper_second_start(array('id' => 1, 'note_text' => ''), array('id' => 7, 'run_id' => 5, 'config' => '{}'));
	pg_assert_same('', $start['error']);

	return (string) $start['state']['text'];
}

function site_keeper_second_stood_test_row($more = array(), $fields = array())
{
	$was = array('title' => 'Mill', 'body' => '<p>The mill was built in 1890.</p><p>We open at nine.</p>');
	\PgKeeperStood\S::$now = $was;
	\PgKeeperStood\S::$url = 'https://site.example/mill';
	\PgKeeperStood\S::$same = 0;
	\PgKeeperStood\S::$written = 900;
	\PgKeeperStood\S::$article = null;

	return $more + array('id' => 3, 'assist_job_id' => 7, 'record_type' => 'form', 'action' => 'update', 'record_id' => 9,
		'fields' => json_encode(array_merge(array(array('name' => 'answers', 'from' => $was, 'to' => array('title' => 'Mill', 'body' => $was['body'] . '<p>A new wheel came in May.</p>'))), $fields)));
}

function test_site_keeper_second_stood_is_handed_over_for_a_live_article_alone()
{
	$facts = array(array('url' => 'https://news.example/mill', 'time' => '2026-11-03 09:00', 'dated' => true, 'fact' => 'A wheel came.', 'quote' => 'A new wheel came in May.', 'sentence' => '', 'before' => ''));
	site_keeper_second_stood_test_start(array('id' => 3, 'record_type' => 'record_new', 'action' => 'create', 'record_id' => 0, 'fields' => json_encode(array(array('name' => 'answers', 'to' => array('title' => 'Mill'))))));
	$says = function ($text) {
		return strpos($text, WS_KEEPER_STOOD_KEY) !== false;
	};

	$text = site_keeper_second_stood_test_start(site_keeper_second_stood_test_row(), $facts);
	pg_assert_same(true, $says($text));
	pg_assert_contains("left out", $text, 'nothing of the text before');
	pg_assert_same(array('The mill was built in 1890.', 'We open at nine.'), site_keeper_second_stood_test_listed($text));
	pg_assert_contains(implode("\n", ws_keeper_stood_rules()), $text);

	$cases = array(
		'not on the site'          => function () { \PgKeeperStood\S::$url = ''; },
		'changed since by a person' => function () { \PgKeeperStood\S::$now = array('title' => 'Mill', 'body' => '<p>The mill burnt down.</p>'); },
		'written on since the run began' => function () { \PgKeeperStood\S::$written = 1000; },
		'no time it was written'   => function () { \PgKeeperStood\S::$written = 0; },
		'written by the same run'  => function () { \PgKeeperStood\S::$same = 1; },
	);

	foreach ($cases as $case => $turn) {
		$row = site_keeper_second_stood_test_row();
		$turn();
		pg_assert_same(false, $says(site_keeper_second_stood_test_start($row, $facts)), $case);
	}

	// What goes on the site, a new record and every other kind.
	$row = site_keeper_second_stood_test_row(array(), array(array('name' => 'complete', 'from' => false, 'to' => true)));
	\PgKeeperStood\S::$article = array('title' => 'Mill');
	pg_assert_same(false, $says(site_keeper_second_stood_test_start($row)), 'a publication');

	foreach (array('comment', 'submission', 'page', 'product') as $type) {
		pg_assert_same(false, $says(site_keeper_second_stood_test_start(site_keeper_second_stood_test_row(array('record_type' => $type)))), $type);
	}
}

// A sentence of a first draft that was sent back and comes again as it was is not
// one of the site's: the text before is the site's own, whatever waits or was refused.
function test_site_keeper_second_stood_a_draft_of_the_run_is_no_text_before()
{
	site_keeper_second_stood_test_start(array('id' => 3, 'record_type' => 'record_new', 'action' => 'create', 'record_id' => 0, 'fields' => '[]'));
	$row = site_keeper_second_stood_test_row();
	$live = \PgKeeperStood\S::$now;
	$draft = array('body' => $live['body'] . '<p>The wheel heals colds.</p>') + $live;
	$again = array('body' => $draft['body'] . '<p>A new wheel came in May.</p>') + $live;
	$row['fields'] = json_encode(array(array('name' => 'answers', 'from' => $live, 'to' => $again)));
	pg_assert_same(array('The mill was built in 1890.', 'We open at nine.'), site_keeper_second_stood_test_listed(site_keeper_second_stood_test_start($row)), 'not the one sent back and left as it was');

	// A change that calls the draft the text before is held against the site.
	$row['fields'] = json_encode(array(array('name' => 'answers', 'from' => $draft, 'to' => $again)));
	pg_assert_same(array(), site_keeper_second_stood_test_listed(site_keeper_second_stood_test_start($row)));
}

// Which earlier changes of the record are the run's own.
function test_site_keeper_second_stood_asks_for_what_the_run_wrote()
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	$pdo = new PDO('sqlite::memory:');
	$pdo->exec('CREATE TABLE ws_ai_changes (id INTEGER, assist_job_id INTEGER, record_type TEXT, record_id INTEGER, status TEXT)');
	$pdo->exec('CREATE TABLE ws_assist_jobs (id INTEGER, run_id INTEGER, created_at INTEGER)');
	$pdo->exec('INSERT INTO ws_assist_jobs VALUES (7, 5, 700), (6, 5, 600), (2, 4, 200), (1, 0, 100)');
	site_keeper_second_stood_test_start(array('id' => 3, 'record_type' => 'record_new', 'action' => 'create', 'record_id' => 0, 'fields' => '[]'));
	site_keeper_second_stood_test_start(site_keeper_second_stood_test_row());
	pg_assert_same(600, (int) $pdo->query(\PgKeeperStood\S::$began)->fetchColumn(), 'a run begins with its first job');
	$cases = array(
		array(0, 3, 7, 'form', 9, 'applied', 'the change itself'),
		array(1, 4, 7, 'form', 9, 'applied', 'this job'),
		array(1, 4, 6, 'record_new', 9, 'applied', 'the job before it in the run'),
		array(1, 4, 6, 'form', 9, 'undone', 'written and put back'),
		array(0, 4, 6, 'form', 9, 'pending', 'one that waits wrote nothing'),
		array(0, 4, 2, 'form', 9, 'applied', 'another run'),
		array(0, 4, 1, 'form', 9, 'applied', 'a job of no run'),
		array(0, 4, 7, 'form', 8, 'applied', 'another record'),
		array(0, 4, 7, 'page', 9, 'applied', 'another kind'),
	);

	foreach ($cases as $case) {
		$pdo->exec('DELETE FROM ws_ai_changes');
		$pdo->prepare('INSERT INTO ws_ai_changes VALUES (?, ?, ?, ?, ?)')->execute(array_slice($case, 1, 5));
		pg_assert_same($case[0], (int) $pdo->query(\PgKeeperStood\S::$asked)->fetchColumn(), $case[6]);
	}
}

// The whole text handed over for a new article and a publication, sign for sign as it was.
function test_site_keeper_second_stood_leaves_the_other_questions_as_they_were()
{
	foreach (array('record_new', 'form') as $type) {
		$change = array('type' => $type, 'action' => 'update', 'id' => 5, 'fields' => array('complete' => array('kind' => 'bool', 'before' => false, 'after' => true)), 'article' => array('title' => 'Mill', 'body' => 'It is old.'));
		$text = ws_keeper_second_text(array('text' => 'Write.'), '', array(), array('aaaaaa' => $change), array(array('url' => 'https://news.example/a', 'time' => '', 'dated' => false, 'fact' => 'x', 'quote' => 'x', 'sentence' => '', 'before' => '')));
		pg_assert_same(false, strpos($text, 'stood on the site'));
		pg_assert_same(1, preg_match('/at most 5\.\z/', $text));
		$change[WS_KEEPER_STOOD_KEY] = array('body' => array('It is old.'));
		$with = ws_keeper_second_text(array('text' => 'Write.'), '', array(), array('aaaaaa' => $change));
		pg_assert_contains(implode("\n", ws_keeper_stood_rules()), $with);
	}
}

// The added text is handed over as any other: with the old sentences it still holds, never its own.
function test_site_keeper_second_stood_in_the_added_text()
{
	$old = array();

	for ($at = 0; $at < 200; $at++) {
		$old[] = 'Number ' . $at . ' says that the old wheel of the mill turned on and on.';
	}

	$change = array('type' => 'form', 'action' => 'update', 'id' => 5, 'fields' => array('answers' => array('kind' => 'answers', 'before' => 'x', 'after' => array('body' => '<p>' . implode('</p><p>', $old) . '</p><p>New.</p>'))),
		WS_KEEPER_STOOD_KEY => array('body' => $old));

	for ($try = 0; $try < 20; $try++) {
		$control = ws_keeper_second_control($change);
		$body = $control['fields']['answers']['after']['body'];
		$listed = $control[WS_KEEPER_STOOD_KEY]['body'] ?? array();
		pg_assert_true(count($listed) < 60);

		foreach ($listed as $sentence) {
			pg_assert_contains($sentence, $body);
		}
	}

	pg_assert_same(false, isset(ws_keeper_second_control(array_diff_key($change, array(WS_KEEPER_STOOD_KEY => 1)))[WS_KEEPER_STOOD_KEY]));
}
