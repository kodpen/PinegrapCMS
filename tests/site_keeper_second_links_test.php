<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the links to pages of the site's own that the Site keeper puts on
 * old sentences (includes/workspace/site_keeper_second_links.php).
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_second_links.php');

/** The old, the linked and the new sentences of a text that became another one; "/mill" and "/shop" are open pages. */
function site_keeper_second_links_test_of($was, $is)
{
	return ws_keeper_stood_sentences($was, $is, function () {
		return '';
	}, function ($href) {
		return in_array(ws_keeper_links_path($href, 'https://site.example', '/'), array('mill', 'shop'), true);
	});
}

function test_site_keeper_second_links_address()
{
	$path = function ($href, $root = '/') {
		return ws_keeper_links_path($href, 'https://site.example', $root);
	};

	foreach (array('/mill' => 'mill', '{path}mill' => 'mill', 'https://site.example/mill' => 'mill', '/news/the-old-mill' => 'news/the-old-mill', '/old%20mill' => 'old mill', '/de%C4%9Firmen' => 'değirmen', '/v1.2' => 'v1.2') as $href => $is) {
		pg_assert_same($is, $path($href), $href);
	}

	foreach (array(
		'empty' => '', 'home' => '/', 'no slash' => 'mill', 'another site' => 'https://other.example/mill', 'a host that begins the same' => 'https://site.example.other.example/mill',
		'no path' => 'https://site.example', 'another scheme' => 'http://site.example/mill', 'large letters' => 'HTTPS://SITE.example/mill', 'a host alone' => '//other.example/mill',
		'a port' => 'https://site.example:8080/mill', 'a user' => 'https://me@site.example/mill', 'the site as a user' => 'https://site.example@other.example/mill',
		'a query' => '/mill?r=1', 'an empty query' => '/mill?', 'a place' => '/mill#top', 'only a place' => '#top', 'a query in signs' => '/mill%3Fr=1', 'a place in signs' => '/mill%23top',
		'a backslash' => '/\\other.example', 'one in signs' => '/%5Cother.example', 'slashes in signs' => '/%2Fother.example', 'two slashes' => '/news//mill', 'a closing slash' => '/mill/',
		'up' => '/../mill', 'up in signs' => '/%2E%2E/mill', 'here' => '/./mill', 'signs twice' => '/%2525mill', 'a sign not needed' => '/%6Dill', 'small letters in signs' => '/de%c4%9firmen', 'as typed' => '/değirmen',
		'a tab' => "/mi\tll", 'a line' => '/mill%0A', 'a null' => '/mill%00', 'a space' => ' /mill', 'an entity' => '/mill&#47;x', 'an unseen sign' => '/mi%E2%80%8Bll', 'no letters' => '/%FF',
		'a script' => 'javascript:alert(1)', 'mail' => 'mailto:a@site.example', 'another placeholder' => '{software_directory}/index.php', 'one behind' => '/{path}mill',
	) as $case => $href) {
		pg_assert_same('', $path($href), $case);
	}

	// A site in a folder.
	pg_assert_same('mill', $path('/shop/mill', '/shop/'));
	pg_assert_same('', $path('/mill', '/shop/'));
}

function test_site_keeper_second_links_added_or_taken_away_is_old()
{
	$was = '<p>The mill was built in 1890.</p><p>We open at nine. The shop sells flour.</p>';

	foreach (array(
		'one'             => array('<p>The <a href="/mill">mill</a> was built in 1890.</p><p>We open at nine. The shop sells flour.</p>', array('The <a href="/mill">mill</a> was built in 1890.')),
		'a whole one'     => array('<p>The mill was built in 1890.</p><p>We open at nine. <a href="/shop">The shop sells flour.</a></p>', array('<a href="/shop">The shop sells flour.</a>')),
		'two in one'      => array('<p>The <a href="/mill">mill</a> was <a href="{path}shop">built</a> in 1890.</p><p>We open at nine. The shop sells flour.</p>', array('The <a href="/mill">mill</a> was <a href="{path}shop">built</a> in 1890.')),
		'one each'        => array('<p>The <a href="/mill">mill</a> was built in 1890.</p><p>We open at nine. The <a href="https://site.example/shop">shop</a> sells flour.</p>', array('The <a href="/mill">mill</a> was built in 1890.', 'The <a href="https://site.example/shop">shop</a> sells flour.')),
	) as $case => $one) {
		$found = site_keeper_second_links_test_of($was, $one[0]);
		pg_assert_same($one[1], $found['linked'], $case);
		pg_assert_same(array(), $found['fresh'], $case);
		pg_assert_same(3 - count($one[1]), count($found['stood']), $case);

		// And back.
		$found = site_keeper_second_links_test_of($one[0], $was);
		pg_assert_same(count($one[1]), count($found['linked']), $case . ', taken away');
		pg_assert_same(array(), $found['fresh'], $case . ', taken away');
	}

	// Beside a link that stays, round marked words, in a heading, in a paragraph that cannot be told apart.
	foreach (array(
		array('<p>See <a class="x" href="https://other.example/">this</a> and the mill.</p>', '<p>See <a class="x" href="https://other.example/">this</a> and the <a href="/mill">mill</a>.</p>'),
		array('<p>The <b>old</b> mill.</p>', '<p>The <a href="/mill"><b>old</b> mill</a>.</p>'),
		array('<h2>Our mill</h2>', '<h2>Our <a href="/mill">mill</a></h2>'),
		array('<p>It is by Dr. Hill. The mill is old.</p>', '<p>It is by Dr. Hill. The <a href="/mill">mill</a> is old.</p>'),
		array('<p>Flour &amp; bread.</p>', '<p>Flour &amp; <a href="/shop">bread</a>.</p>'),
	) as $one) {
		pg_assert_same(array(), site_keeper_second_links_test_of($one[0], $one[1])['fresh'], $one[1]);
		pg_assert_same(1, count(site_keeper_second_links_test_of($one[0], $one[1])['linked']), $one[1]);
	}
}

function test_site_keeper_second_links_anything_else_is_new()
{
	$was = '<p>The mill was built in 1890.</p>';

	foreach (array(
		'another site'       => '<p>The <a href="https://other.example/">mill</a> was built in 1890.</p>',
		'a page not open'    => '<p>The <a href="/staff">mill</a> was built in 1890.</p>',
		'a title'            => '<p>The <a href="/mill" title="It burnt down">mill</a> was built in 1890.</p>',
		'a target'           => '<p>The <a href="/mill" target="_blank">mill</a> was built in 1890.</p>',
		'an attribute first' => '<p>The <a rel="x" href="/mill">mill</a> was built in 1890.</p>',
		'a word more'        => '<p>The <a href="/mill">old mill</a> was built in 1890.</p>',
		'another year'       => '<p>The <a href="/mill">mill</a> was built in 1891.</p>',
		'a letter'           => '<p>the <a href="/mill">mill</a> was built in 1890.</p>',
		'a mark more'        => '<p>The <a href="/mill"><b>mill</b></a> was built in 1890.</p>',
		'an empty link'      => '<p>The <a href="/mill"></a>mill was built in 1890.</p>',
		'round a sign'       => '<p>The mill was built in 1890<a href="/mill">.</a></p>',
		'a link in a link'   => '<p>The <a href="/mill">mill <a href="/shop">was</a></a> built in 1890.</p>',
		'not closed'         => '<p>The <a href="/mill">mill was built in 1890.</p>',
		'another heading'    => '<h2>The <a href="/mill">mill</a> was built in 1890.</h2>',
	) as $case => $is) {
		$found = site_keeper_second_links_test_of($was, $is);
		pg_assert_same(array(), $found['linked'], $case);
		pg_assert_same(array(), $found['stood'], $case);
	}

	foreach (array(
		'another address'        => array('<p>The <a href="/mill">mill</a> is old.</p>', '<p>The <a href="/shop">mill</a> is old.</p>'),
		'moved'                  => array('<p>The <a href="/mill">mill</a> is old.</p>', '<p>The mill is <a href="/mill">old</a>.</p>'),
		'one for another'        => array('<p>The <a href="/mill">mill</a> is old.</p>', '<p>The mill is <a href="/shop">old</a>.</p>'),
		'a strange one taken'    => array('<p>The <a href="https://other.example/">mill</a> is old.</p>', '<p>The mill is old.</p>'),
		'over two sentences'     => array('<p>The mill is old. We open at nine.</p>', '<p>The <a href="/mill">mill is old. We</a> open at nine.</p>'),
		'over a mark'            => array('<p>The <b>old mill</b> is open.</p>', '<p>The <b>old <a href="/mill">mill</b> is</a> open.</p>'),
		'through an entity'      => array('<p>Flour &amp; bread.</p>', '<p>Flour &<a href="/shop">amp; bread</a>.</p>'),
		'out of an entity'       => array('<p>Flour &<a href="/shop">amp; bread</a>.</p>', '<p>Flour &amp; bread.</p>'),
		'a tag out of two parts' => array('<p>The <<a href="/mill">b>mill</a> is old.</p>', '<p>The <b>mill is old.</p>'),
		'round a picture'        => array('<p>The mill <img src="/a.jpg"> is old.</p>', '<p>The mill <a href="/mill"><img src="/a.jpg"></a> is old.</p>'),
	) as $case => $one) {
		pg_assert_same(array(), site_keeper_second_links_test_of($one[0], $one[1])['linked'], $case);
	}

	// What comes after a linked sentence stays old, what comes after a new one does not.
	$found = site_keeper_second_links_test_of('<p>The mill is old. We open at nine.</p>', '<p>The <a href="/mill">mill</a> is old. We open at nine.</p>');
	pg_assert_same(array('We open at nine.'), $found['stood']);
	$found = site_keeper_second_links_test_of('<p>The mill is old.</p>', '<p>It burnt down.</p><p>The <a href="/mill">mill</a> is old.</p>');
	pg_assert_same(array(array(), array()), array($found['linked'], $found['stood']));
}

// Without the question for the address, and where no link differs, nothing is otherwise than before.
function test_site_keeper_second_links_off_changes_nothing()
{
	$was = '<p>The mill is old. We open at nine.</p>';
	$is = '<p>The <a href="/mill">mill</a> is old. We open at nine.</p>';
	$roles = array('title' => 'title', 'body' => 'text');
	$open = function ($href) {
		return $href === '/mill';
	};
	$linked = null;
	pg_assert_same(array(), ws_keeper_stood_of(array('body' => $was), array('body' => $is), $roles, null, $linked));
	pg_assert_same(array(), $linked);
	pg_assert_same(array('body' => array('We open at nine.')), ws_keeper_stood_of(array('body' => $was), array('body' => $is), $roles, $open, $linked));
	pg_assert_same(array('body' => array('The <a href="/mill">mill</a> is old.')), $linked);
	pg_assert_same(array(), ws_keeper_stood_of(array('title' => 'Mill', 'body' => $was), array('title' => 'The old mill', 'body' => $is), $roles, $open, $linked), 'a new title');
	pg_assert_same(array(), $linked, 'a new title');

	// An address is asked for only where a sentence differs.
	$asked = 0;
	$text = '<p>The <a href="/mill">mill</a> is old.</p>';
	ws_keeper_stood_of(array('body' => $text), array('body' => $text . '<p>New.</p>'), $roles, function () use (&$asked) {
		$asked++;

		return true;
	});
	pg_assert_same(0, $asked);
}

function test_site_keeper_second_links_counts_the_new_ones()
{
	$link = function ($words, $href = '/mill') {
		return '<a href="' . $href . '">' . $words . '</a>';
	};
	$count = function ($was, $is) {
		return ws_keeper_links_added(array('body' => $was), array('body' => $is));
	};
	pg_assert_same(0, $count('a b', 'a b'));
	pg_assert_same(3, $count('a b c', $link('a') . $link('b') . $link('c')));
	pg_assert_same(2, $count($link('a') . ' b a', $link('a') . $link('b') . $link('a')), 'the same words twice');
	pg_assert_same(0, $count($link('a', '/gone') . $link('b', '/gone'), $link('a') . $link('b', 'https://other.example/')), 'mended');
	pg_assert_same(1, $count($link('a') . ' b', 'a ' . $link('b')), 'another word');
	pg_assert_same(0, $count($link('a') . $link('b'), 'a b'));
	pg_assert_same(1, $count('a', '<A CLASS="x>y" href=/mill>a</A>'), 'however it is written');
	pg_assert_same(2, $count('a b', '<a href="/mill">a <a href="/mill">b'), 'not closed');
	pg_assert_same(4, ws_keeper_links_added(array('intro' => 'a b', 'body' => 'c d'), array('intro' => $link('a') . $link('b'), 'body' => $link('c') . $link('d'))), 'over all fields');
	pg_assert_same(1, ws_keeper_links_added(array(), array('body' => $link('a'), 'tags' => array('x'))));
	pg_assert_same(PHP_INT_MAX, $count('a', $link('a') . "\xFF"), 'not read');
}

/** Why a change of an article waits by its links. */
function site_keeper_second_links_test_held($links, $config = array(), $more = array(), $live = true)
{
	if (!function_exists('PgKeeperLinks\ws_keeper_links_held')) {
		eval('namespace PgKeeperLinks; const URL_SCHEME = "https://"; const HOSTNAME_SETTING = "site.example"; const PATH = "/"; class S { public static $live = true; public static $page = array(); public static $ids = array(); public static $url = array(); }
			function ws_keeper_sources_read($id) { return S::$live; }
			function pg_tr_prefix_map() { return array("tr" => "tr"); }
			function pg_short_link_address_target($name) { return S::$page[$name] ?? null; }
			function db_values($sql) { return S::$ids; }
			function e($text) { return addslashes($text); }
			function ws_keeper_look_address($change, $kind) { return array("url" => S::$url[$kind . $change["record_id"]] ?? "", "why" => ""); }
			' . preg_replace('/^\s*require_once\(.*$/m', '', pg_test_function_source('ws_keeper_links_held') . pg_test_function_source('ws_keeper_links_open')));
	}

	\PgKeeperLinks\S::$live = $live;
	$to = implode(' ', array_map(function ($at) {
		return '<a href="/mill">word' . $at . '</a>';
	}, range(1, $links)));

	return \PgKeeperLinks\ws_keeper_links_held(array('id' => 7, 'config' => is_string($config) ? $config : json_encode((object) $config)), $more + array('id' => 3, 'record_type' => 'form', 'action' => 'update', 'record_id' => 9,
		'fields' => json_encode(array(array('name' => 'answers', 'from' => array('body' => strip_tags($to)), 'to' => array('body' => $to))))));
}

function test_site_keeper_second_links_more_than_three_wait()
{
	pg_assert_same('', site_keeper_second_links_test_held(3));
	pg_assert_same('many_links', site_keeper_second_links_test_held(4));
	pg_assert_same('', site_keeper_second_links_test_held(4, array('read_facts' => array('x'))), 'read on the web: as before');
	pg_assert_same('', site_keeper_second_links_test_held(4, 'not read'), 'a config that cannot be read');
	pg_assert_same('', site_keeper_second_links_test_held(4, array(), array(), false), 'not on the site');
	pg_assert_same('', site_keeper_second_links_test_held(4, array(), array('action' => 'create')));
	pg_assert_same('', site_keeper_second_links_test_held(4, array(), array('record_type' => 'page')));
	pg_assert_contains('ws_keeper_links_held($job, $change)', pg_test_function_source('ws_keeper_held_more'));
	pg_assert_true(ws_keeper_why_said('many_links') !== '');
}

function test_site_keeper_second_links_what_a_run_read()
{
	foreach (array('read_apart', 'read_facts', 'read_facts_long', 'read_whole', 'web_search') as $name) {
		pg_assert_same(true, ws_keeper_facts_read_outside(array($name => array('x'))), $name);
		pg_assert_same(false, ws_keeper_facts_read_outside(array($name => array())), $name . ', nothing');
	}

	pg_assert_same(true, ws_keeper_facts_read_outside(array('research' => array())));
	pg_assert_same(true, ws_keeper_facts_read_outside(null));
	pg_assert_same(false, ws_keeper_facts_read_outside(array('outside_words' => 1)));
}

function test_site_keeper_second_links_page_is_open()
{
	site_keeper_second_links_test_held(1);
	$site = 'https://site.example/';
	$open = array('script' => 'page', 'open' => true, 'item' => false, 'access' => 'public');
	$ask = function ($href, $page, $url, $ids = array(5)) {
		\PgKeeperLinks\S::$page = $page;
		\PgKeeperLinks\S::$url = $url;
		\PgKeeperLinks\S::$ids = $ids;

		return \PgKeeperLinks\ws_keeper_links_open($href);
	};
	pg_assert_same(true, $ask('{path}mill', array('mill' => $open), array('page5' => $site . 'mill')));
	pg_assert_same(true, $ask('{path}news/mill', array('news/mill' => array('item' => true) + $open), array('post6' => $site . 'news/mill'), array(5, 6)), 'an article');
	pg_assert_same(false, $ask('{path}mill', array(), array('page5' => $site . 'mill')), 'no page, or a short link');
	pg_assert_same(false, $ask('{path}mill', array('mill' => array('script' => 'file') + $open), array('page5' => $site . 'mill')), 'a file');
	pg_assert_same(false, $ask('{path}mill', array('mill' => array('access' => 'private') + $open), array('page5' => $site . 'mill')), 'a sign-in');
	pg_assert_same(false, $ask('{path}mill', array('mill' => $open), array()), 'a page nobody opens');
	pg_assert_same(false, $ask('{path}Mill', array('Mill' => $open), array('page5' => $site . 'mill')), 'another name');
	pg_assert_same(false, $ask('{path}news/mill', array('news/mill' => array('item' => true) + $open), array('post5' => $site . 'blog/mill')), 'an article of another page');
	pg_assert_same(false, $ask('{path}news/mill', array('news/mill' => array('item' => true) + $open), array(), array()), 'a product');
	pg_assert_same(false, $ask('{path}tr/mill', array('tr/mill' => array('item' => true) + $open), array('post5' => $site . 'tr/mill')), 'another language');
	pg_assert_same(false, $ask('{path}mill?x=1', array('mill' => $open), array('page5' => $site . 'mill')));
}

function test_site_keeper_second_links_are_told_to_the_check()
{
	$change = array('type' => 'form', 'action' => 'update', 'id' => 5, 'fields' => array('answers' => array('kind' => 'answers', 'after' => array('body' => 'The <a href="/mill">mill</a> is old.'))));
	$ask = function ($change) {
		return ws_keeper_second_text(array('text' => 'Link.'), '', array(), array('aaaaaa' => $change));
	};
	pg_assert_same(false, strpos($ask($change), 'page of this site'));
	pg_assert_same(false, strpos($ask($change + array(WS_KEEPER_STOOD_KEY => array('body' => array('x')))), WS_KEEPER_LINKED_KEY));
	$with = $change + array(WS_KEEPER_LINKED_KEY => array('body' => array('The <a href="/mill">mill</a> is old.')));
	pg_assert_contains(implode("\n", ws_keeper_links_rules()), $ask($with));
	pg_assert_contains(WS_KEEPER_LINKED_KEY, json_encode(ws_keeper_second_control($with)), 'the added item has the list too');
	$source = pg_test_function_source('ws_keeper_stood_listed');
	pg_assert_contains('ws_keeper_facts_read_outside(', $source);
	pg_assert_contains('WS_KEEPER_LINKED_KEY => $linked', $source);
}
