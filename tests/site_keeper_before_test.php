<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what the site looks at by code before an article of the Site
 * keeper goes on the site (includes/workspace/site_keeper_before.php): what
 * runs or asks a visitor for something, dead links, a second article that
 * came meanwhile.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_before.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_proof.php');
require_once(__DIR__ . '/helpers/source_reader.php');

function test_site_keeper_before_what_runs_or_asks_a_visitor()
{
	foreach (array(
		'<script>alert(1)</script>', '<SCRIPT src=//x.example/a.js>', '<script/x>', '<iframe src="https://x.example"></iframe>', '<form action="/pay">', '<input name=card>', '<object data="a.swf">', '<embed src=a>',
		'<svg onload=alert(1)>', '<img src=x onerror=alert(1)>', '<img src="x"onerror="alert(1)">', '<p/onclick=alert(1)>', "<p\nonclick = 'a()'>x</p>", '<a href="javascript:alert(1)">x</a>', '<a href=" java&#115;cript:alert(1)">x</a>',
		"<a href=\"java\tscript:alert(1)\">x</a>", '[x](javascript:alert(1))', '<a href="data:text/html,x">x</a>', '<a href="vbscript:x">x</a>', '<style>a{}</style>', '<base href="https://x.example/">', '<meta http-equiv=refresh>', '<link rel=stylesheet href=a>',
		'<iframe src="https://x.example"', '<div srcdoc="x">', '<svg><a><set attributeName="href" to="javascript:alert(1)"/></a></svg>', '<svg><script>a()</script></svg>', '<svg><foreignObject>', '<svg><a xlink:href="javascript:a()">',
	) as $text) {
		pg_assert_true(ws_keeper_embeds_in('<p>Tea</p>' . $text) !== array(), $text);
	}

	foreach (array(
		'<p class="lead">Tea &amp; water, in 3 steps.</p>', '<img src="/tea.png" alt="Tea on a table">', '<a href="/shop/tea">Tea</a>', '<h2>The form of a leaf</h2>', '<p>A script for a play, an input, one = two</p>', '<figure><figcaption>x</figcaption></figure>',
		'<table><tr><td>1</td></tr></table>', '<img src="data:image/png;base64,AAAA">', 'a < b and b > c', '<p title="tea on = good">x</p>', '<strong>onward</strong>', '[x](/shop/tea)', '<formula>', '<svg viewBox="0 0 1 1"><path d="M0 0"/></svg>', '<button type="button" class="btn">x</button>', '<settle>', '<a href="https://data.example">x</a>',
	) as $text) {
		pg_assert_same(array(), ws_keeper_embeds_in($text), $text);
	}
}

function test_site_keeper_before_a_text_keeps_the_player_it_had()
{
	$player = '<iframe src="https://video.example/1"></iframe>';
	$own = ws_keeper_embed_keys('<p>Tea</p>' . $player);

	pg_assert_same('', ws_keeper_embed_new('<p>Green tea</p>' . $player, $own));
	pg_assert_same('<iframe src="https://video.example/2">', ws_keeper_embed_new('<iframe src="https://video.example/2"></iframe>', $own), 'another one is new');

	$told = ws_keeper_told_by(array(), 'read_record', array('type' => 'form', 'id' => 4), array('name' => 'Tea', 'fields' => array('answers' => $player)), array('form:4'));
	$about = function ($type, $id, $text) use ($told) {
		return ws_keeper_change_unread(array('id' => 1, 'actor_id' => 1, 'config' => '{}'), $told, array('form:4'), array('type' => $type, 'action' => ($id > 0) ? 'update' : 'create', 'id' => $id, 'fields' => array('answers' => array('text' => $text))))['about'] ?? null;
	};

	pg_assert_same('embed', $about('record_new', 0, '<p>Tea</p>' . $player), 'a new article takes none');
	pg_assert_same('embed', $about('form', 4, '<script>a()</script>' . $player));
	pg_assert_true($about('form', 4, 'Tea ' . $player) !== 'embed', 'a player that stands there stays');
	pg_assert_true($about('live_page', 0, '<script>a()</script>') !== 'embed', 'a live page is made of one, in its own frame');
}

/** ws_keeper_before_held() with the record answered by $world: mark, text, links, twin. */
function _site_keeper_before_held($world, $fields = array('complete'), $type = 'form')
{
	if (!function_exists('PgKeeperBeforeTest\ws_keeper_before_held')) {
		eval('namespace PgKeeperBeforeTest; class S { public static $w; } ' . preg_replace('/^\s*require_once\(.*$/m', '', pg_test_function_source('ws_keeper_before_held')) . '
			function ws_keeper_own_entries($id) { return array($id); }
			function ws_keeper_own_mark($entries) { return S::$w["mark"]; }
			function db_values($sql) { return array("Tea", S::$w["text"]); }
			function ws_keeper_article_links_wrong($text, $own) { return S::$w["links"]; }
			function ws_change_record($type, $id) { return array("page_id" => 313, "__rn_answers" => array("title" => "Tea")); }
			function ws_content_look_home($home, $values) { return (($home === 313) && ($values === array("title" => "Tea"))) ? S::$w["twin"] : array("wrong home"); }');
	}

	\PgKeeperBeforeTest\S::$w = $world + array('mark' => array('duty' => 'd_blog'), 'text' => '<p>x</p>', 'links' => null, 'twin' => array());

	return \PgKeeperBeforeTest\ws_keeper_before_held(array('record_type' => $type, 'record_id' => 5, 'action' => 'update', 'fields' => json_encode(array_map(function ($name) {
		return array('name' => $name, 'to' => true);
	}, $fields))));
}

function test_site_keeper_before_an_article_goes_on_the_site()
{
	pg_assert_same('', _site_keeper_before_held(array()));
	pg_assert_same('embed', _site_keeper_before_held(array('text' => '<form>')));
	pg_assert_same('links', _site_keeper_before_held(array('links' => array('about' => 'unlisted'))), 'a link that went dead since');
	pg_assert_same('twin', _site_keeper_before_held(array('twin' => array(array('title' => 'Tea')))), 'another article came meanwhile');
	pg_assert_same('', _site_keeper_before_held(array('text' => '<form>', 'mark' => null)), 'what people wrote is theirs');
	pg_assert_same('', _site_keeper_before_held(array('text' => '<form>'), array('answers')), 'nothing is published');
	pg_assert_same('', _site_keeper_before_held(array('text' => '<form>'), array('complete'), 'product'));
	pg_assert_true(strpos(pg_test_function_source('ws_keeper_held_more'), 'ws_keeper_before_held($change)') !== false, 'asked before the write and once more right at it');
}
