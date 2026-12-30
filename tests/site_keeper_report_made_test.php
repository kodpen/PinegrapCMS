<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what a mail of the Site keeper says of an article or a page it
 * published (includes/workspace/site_keeper_report_made.php): what happened
 * in the subject, the address on the site, where to undo it, the sources of
 * the permission's list alone, and no word of the run.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_report.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_report_made.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_look_after.php');
require_once(__DIR__ . '/helpers/source_reader.php');

/**
 * Calls a function that writes the mail, with the site's address and its
 * clock as constants of the test's own.
 *
 * @param string $name
 * @param mixed  ...$args
 * @return mixed
 */
function site_keeper_report_made_test_call($name, ...$args)
{
	if (!function_exists('PgKeeperMadeTest\\ws_keeper_made_parts')) {
		eval('namespace PgKeeperMadeTest; const URL_SCHEME = "https://"; const HOSTNAME_SETTING = "example.test"; const PATH = "/"; const SOFTWARE_DIRECTORY = "pinegrap";
			function get_absolute_time($asked) { return date("Y-m-d H:i T", $asked["timestamp"]) . " " . $asked["timezone_type"]; }
			function pg_guest_page_html_attrs() { return ""; } '
			. implode(' ', array_map('pg_test_function_source', array('ws_keeper_report_codes', 'ws_keeper_made_run_url', 'ws_keeper_made_title', 'ws_keeper_made_parts', 'ws_keeper_report_url', 'ws_keeper_report_html'))));
	}

	return call_user_func_array('PgKeeperMadeTest\\' . $name, $args);
}

function site_keeper_report_made_test_item($more = array())
{
	return $more + array('state' => '', 'alone' => true, 'title' => '', 'unseen' => '', 'type' => 'form', 'id' => 5, 'where' => 'Blog', 'url' => 'https://a.test/blog/first', 'run' => 41, 'at' => 1767225600, 'sources' => array('news.example.org', 'example.com/feed'));
}

function test_site_keeper_report_made_sources_are_the_lists_own()
{
	$listed = array('https://news.example.org/', 'https://example.com/feed', 'https://quiet.example/');
	$read = array('https://news.example.org/2026/a?x=1', 'https://news.example.org/b', 'https://example.com/feed', 'https://stranger.example/order-now', array('x'), '');

	pg_assert_same(array('news.example.org', 'example.com/feed'), ws_keeper_made_sources($read, $listed), 'as a person listed them, once, and only those that were read');
	pg_assert_same(array(), ws_keeper_made_sources($read, array()));
	pg_assert_same(array(), ws_keeper_made_sources(null, $listed));
}

function test_site_keeper_report_made_says_what_happened()
{
	$parts = site_keeper_report_made_test_call('ws_keeper_made_parts', array(site_keeper_report_made_test_item()));

	pg_assert_same(1, count($parts));
	pg_assert_contains('Blog', $parts[0]['title']);
	pg_assert_contains('news.example.org, example.com/feed', implode("\n", $parts[0]['lines']));
	pg_assert_same(array('https://a.test/blog/first', site_keeper_report_made_test_call('ws_keeper_made_run_url', 41)), array_column($parts[0]['links'], 'url'));
	pg_assert_contains('/site_keeper.php?run=41', $parts[0]['links'][1]['url']);

	// The run's Undo takes back what the keeper did by itself, not what a person applied.
	$pressed = site_keeper_report_made_test_call('ws_keeper_made_parts', array(site_keeper_report_made_test_item(array('alone' => false))));
	pg_assert_same(array(lang('See this run or undo it in the panel'), lang('See this run in the panel')), array($parts[0]['links'][1]['text'], $pressed[0]['links'][1]['text']));

	// Not on the site any more, or with no run known: no link to nowhere.
	$parts = site_keeper_report_made_test_call('ws_keeper_made_parts', array(site_keeper_report_made_test_item(array('url' => '', 'run' => 0, 'sources' => array()))));
	pg_assert_same(array(), $parts[0]['links']);
	pg_assert_same(1, count($parts[0]['lines']), 'the time alone');

	pg_assert_same(site_keeper_report_made_test_call('ws_keeper_made_parts', array(site_keeper_report_made_test_item()))[0]['title'], ws_keeper_made_subject(array(site_keeper_report_made_test_item())));
	pg_assert_contains('2', ws_keeper_made_subject(array(site_keeper_report_made_test_item(), site_keeper_report_made_test_item(array('id' => 6)))));
	pg_assert_same('', ws_keeper_made_subject(array()));
}

function test_site_keeper_report_made_takes_publications_alone()
{
	$line = function ($code, $type, $id) { return array('code' => $code, 'type' => $type, 'id' => $id, 'count' => 1, 'about' => ''); };
	list($made, $rest) = ws_keeper_made_split(array($line('published', 'form', 5), $line('changed', 'form', 6), $line('published', 'page', 7), $line('published', 'product', 8), $line('published', 'form', 0), $line('published', 'form', 5)));

	pg_assert_same(array('form:5', 'page:7'), array_map(function ($one) { return $one['type'] . ':' . $one['id']; }, $made), 'each once');
	pg_assert_same(array(6, 8, 0), array_column($rest, 'id'));

	// Its making and the changes of its text are a part of the publication.
	list($made, $rest) = ws_keeper_made_split(array($line('changed', 'form', 5), $line('published', 'form', 5), $line('changed', 'form', 6)));
	pg_assert_same(array(1, array(6)), array(count($made), array_column($rest, 'id')));
}

// The run's own line and the look's name one article: one of them stays, and
// what the look found is said.
function test_site_keeper_report_made_joins_the_run_and_the_look()
{
	$line = function ($code, $type, $id) { return array('code' => $code, 'type' => $type, 'id' => $id, 'count' => 1, 'about' => ''); };
	list($made, $did, $saw) = ws_keeper_made_split(array($line('published', 'form', 5), $line('published', 'form', 6)),
		array($line('payment_failed', 'order', 3), $line('article_live', 'post', 5), $line('article_back', 'page', 5), $line('article_unseen', 'post', 0)));

	pg_assert_same(array('form:5 live', 'form:6 ', 'page:5 back'), array_map(function ($one) { return $one['type'] . ':' . $one['id'] . ' ' . $one['state']; }, $made));
	pg_assert_same(array(array(), array(3, 0)), array($did, array_column($saw, 'id')));

	$codes = ws_keeper_report_codes()['saw'];

	foreach (array('live', 'back', 'left') as $state) {
		$one = site_keeper_report_made_test_item(array('state' => $state));
		pg_assert_contains($codes['article_' . $state], implode("\n", site_keeper_report_made_test_call('ws_keeper_made_parts', array($one))[0]['lines']), $state);
		pg_assert_same($state !== 'live', ws_keeper_made_subject(array($one)) === $codes['article_' . $state], $state);
	}
}

// A title is a text of its own in quotation marks: no address, no markup, no
// line of its own, and never so long that it reads as the mail.
function test_site_keeper_report_made_cleans_a_title()
{
	foreach (array(
		'Spring at the harbour' => 'Spring at the harbour',
		"Two\nlines\t of  it" => 'Two lines of it',
		'Derby:2-1 at 10:30' => 'Derby:2-1 at 10:30',
		'Node.js 24 is out' => 'Node.js 24 is out',
		'What is new in Vue.js, main.css and report.pdf' => 'What is new in Vue.js, main.css and report.pdf',
		// Beside the title it goes alone; inside it, the title would be torn.
		'Spring sale (evil.example)' => 'Spring sale',
		'Spring sale – https://evil.example/pay?x=1' => 'Spring sale',
		'evil.example: Spring sale' => 'Spring sale',
		'Read https://evil.example/pay?x=1 now' => '',
		'Write to help@evil.example, please' => '',
		'Go to www.evil.example/x today' => '',
		'What is new at evil.example' => '',
		'Open javascript:alert(1)' => '',
		'Version 2.5 costs 1.200 €' => 'Version 2.5 costs 1.200 €',
		'He said “pay” and "go"' => "He said 'pay' and 'go'",
		'<a href="https://evil.example">Sale</a>' => 'Sale',
		"Safe\u{202E}txt\u{200B}" => 'Safetxt',
		'evil.example' => '',
		'...' => '',
	) as $title => $clean) {
		pg_assert_same($clean, ws_keeper_made_title_clean($title), $title);
	}

	pg_assert_same(120, mb_strlen(ws_keeper_made_title_clean(str_repeat('ş ', 200))));
}

function test_site_keeper_report_made_quotes_the_title_of_what_is_public()
{
	$one = site_keeper_report_made_test_item(array('title' => 'Spring & <b>sale</b>'));
	$quoted = ws_keeper_made_title($one);
	pg_assert_contains('“Spring & <b>sale</b>”', $quoted);
	pg_assert_same($quoted, ws_keeper_made_subject(array($one)));

	$html = site_keeper_report_made_test_call('ws_keeper_report_html', 'T', site_keeper_report_made_test_call('ws_keeper_made_parts', array(array('url' => 'https://a.test/x"y') + $one)), false);
	pg_assert_contains('Spring &amp; &lt;b&gt;sale', $html);
	pg_assert_same(false, strpos($html, '<b>'));
	pg_assert_same(false, strpos($html, 'x"y'));

	// Taken off meanwhile: the kind and the number, whatever title it had.
	$off = ws_keeper_made_title(array('url' => '') + $one);
	pg_assert_same(false, strpos($off, 'Spring'));
	pg_assert_contains('5', $off);

	// No title, or one that was an address alone: the site's own sentence.
	pg_assert_contains('Blog', ws_keeper_made_title(array('title' => '') + $one));
}

function test_site_keeper_report_made_says_what_could_not_be_checked()
{
	$lines = function ($why) { return implode("\n", site_keeper_report_made_test_call('ws_keeper_made_parts', array(site_keeper_report_made_test_item(array('unseen' => $why))))[0]['lines']); };

	pg_assert_contains(ws_keeper_look_why_said('shut'), $lines('shut'));
	pg_assert_same(false, strpos($lines(''), ws_keeper_look_why_said('shut')));
}

// What it did not manage of the cover goes out with the article.
function test_site_keeper_report_made_says_what_it_left_out()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_record_new.php');
	$plain = site_keeper_report_made_test_call('ws_keeper_made_parts', array(site_keeper_report_made_test_item()))[0]['lines'];
	$told = site_keeper_report_made_test_call('ws_keeper_made_parts', array(site_keeper_report_made_test_item(array('left' => array('No cover.', 'No logo.')))))[0]['lines'];
	pg_assert_same(array('No cover.', 'No logo.'), array_values(array_diff($told, $plain)));

	$fields = array(array('name' => 'answers', 'to' => array('Title' => 'A')));
	$note = array(ws_assist_rn_left_key(array('Title' => 'A')) => array('why' => 'Gone.'));
	$other = array('other' => array('why' => 'Not this one.'), 'more' => array('why' => ''));

	pg_assert_same(array(), ws_keeper_made_left_said(array(), $fields, false));
	pg_assert_same(array(ws_assist_rn_left_said($note)), ws_keeper_made_left_said(array('pictures_left' => $note + $other), $fields, false), 'its own reason alone');
	pg_assert_same(array(), ws_keeper_made_left_said(array('pictures_left' => $other), $fields, false), 'the notes of other articles');
	pg_assert_same(array(ws_assist_making_missing_said('failed')), ws_keeper_made_left_said(array('said' => array('undrawn' => 'failed')), $fields, false));
	pg_assert_same(array(), ws_keeper_made_left_said(array('pictures_left' => $note, 'said' => array('undrawn' => 'failed')), $fields, true), 'somebody gave it a cover since');
	pg_assert_same(array(ws_assist_making_logo_said(true)), ws_keeper_made_left_said(array('said' => array('no_logo' => true)), $fields, true));
	pg_assert_same(array(), ws_keeper_made_left_said(array('said' => array('no_logo' => true)), $fields, false), 'no cover that a logo could be on');
}
