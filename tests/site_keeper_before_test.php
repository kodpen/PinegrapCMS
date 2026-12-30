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

/** The shapes a tag is written in: each names what runs, asks or brings a page in. */
function _site_keeper_before_shapes()
{
	$link = '<a href="javascript:alert(1)">x</a>';
	$shapes = array();

	// What stands before a link, a handler and a tag.
	foreach (array(
		'href=" ', "href=' ", 'href= ', 'src="', "src='", 'data = "', 'say " ', "it's ", '<', '<<', '< ', '<b ', '<b title="', "<b title='", '<b title=', '<b title=x', '<b title="x"', '<b title="x', '<b x"', "<b x='\"' y=\"", '<b/', '<b =', '<!-- ', '<!-- " -->', '](', '[x](', '[x](/a "',
		'&lt;a href="', '<p title=">">', "\xC3", "\0", '<b title="<i title=\'', '<b title=\'<i title="',
	) as $before) {
		foreach (array($link, "<a href='javascript:alert(1)'>x</a>", '<a href=javascript:alert(1)>x</a>', '<img src=x onerror=alert(1)>', '<img alt=">" onerror="alert(1)">', '<iframe src="https://x.example"></iframe>') as $one) {
			$shapes[] = $before . $one;
			$shapes[] = $before . "\n" . $one;
		}
	}

	return array_merge($shapes, array(
		// A bracket or a quote inside a value.
		'<a title=">" href="javascript:alert(1)">', "<a title='>' href='javascript:alert(1)'>", '<img alt="a > b" onerror=alert(1)>', "<img alt='a > b' onerror=alert(1)>", '<img alt="it\'s >" onerror=alert(1)>', "<img alt='\">' onerror=alert(1)>", '<img alt=" onerror= " onerror=alert(1)>', '<button title=">" formaction="/x">',
		// Values without quotes, and what stands between the parts.
		'<a title=x href=javascript:alert(1)>', '<a title=x" href=javascript:alert(1)>', "<a title=it's href=javascript:alert(1)>", '<a title=a=b href=javascript:alert(1)>', '<a title=/ href=javascript:alert(1)>', '<a title= x href=javascript:alert(1)>', '<a title href=javascript:alert(1)>', '<a title = "x"href = "javascript:alert(1)">',
		'<a/href=javascript:alert(1)>', '<a//href="javascript:alert(1)">', "<a\fhref\f=\f'javascript:alert(1)'>", "<a\r\nhref\r\n=\r\n\"javascript:alert(1)\">", '<a "" href="javascript:alert(1)">', '<a = href="javascript:alert(1)">', '<a < href="javascript:alert(1)">', '<a b="c"d="e"onclick="f()">', '<x-tea onclick=a()>', '<a:b onclick=a()>',
		// Addresses in entities and with control characters.
		'<a href="&#106;avascript:alert(1)">', '<a href="&#106avascript:alert(1)">', '<a href="&#x6A;avascript:alert(1)">', '<a href="&#0000074&#x000061vascript:alert(1)">', '<a href="javascript&colon;alert(1)">', '<a href="javascript&#58alert(1)">', '<a href="java&Tab;script:alert(1)">', '<a href="java&NewLine;script:alert(1)">',
		'<a href="java&#9;script:alert(1)">', '<a href="java&#xAscript:alert(1)">', '<a href="java&#13;script:alert(1)">', '<a href="&#1;javascript:alert(1)">', "<a href=\"\x01javascript:alert(1)\">", '<a href="JaVaScRiPt:alert(1)">', '<a href="d&#97;ta:text/html,x">', '<img src="data:image/svg+xml,x">', '<svg><a xlink:href=" &#106;avascript:a()">',
		// Markdown.
		'[x]( javascript:alert(1))', "[x](\njavascript:alert(1))", '[x](<javascript:alert(1)>)', '[x](&#106;avascript:alert(1))', '[x](javascript\:alert(1))', '![x](javascript:a "b")', '[a](/a)](javascript:alert(1))', "[x][1]\n\n[1]: javascript:alert(1)", '<javascript:alert(1)>', '[x](data:text/html,x)',
		// Without an end.
		'<a href="javascript:alert(1)', '<a href=javascript:alert(1)', '<img title="" onerror=alert(1) alt="', '<script', '<form ',
	));
}

function test_site_keeper_before_every_shape_of_a_tag()
{
	$read = null;

	foreach (_site_keeper_before_shapes() as $text) {
		pg_assert_true(ws_keeper_embeds_in('<p>Tea</p>' . $text, $read) !== array(), json_encode($text, JSON_INVALID_UTF8_SUBSTITUTE));
		pg_assert_same(true, $read, 'read');
	}

	foreach (array(
		'<p>Write &lt;script&gt; to begin, &lt;form action="/pay"&gt; to ask.</p>', '<pre><code>&lt;a href="javascript:void(0)" onclick="a()"&gt;x&lt;/a&gt;</code></pre>', '<code>&lt;img src="x" onerror="a()"&gt;</code>', '<p>The <code>href=""</code> of a link, src = "a", data="b"</p>',
		'He said "it\'s on = good" (or > so) and [left] (the room).', '<p>"Tea" is \'tea\', 5" wide, 6\' tall; a<b, b>c, 1 < 2 > 0</p>', '<p title="a > b">on = off</p>', "<p title='onclick=\"a()\"'>x</p>", '<p title=x>onclick="a()"</p>', '<img alt="Tea, 5&quot; cup" src="/tea.png"> on="x"', '<a href="/shop?data=javascript:x">Tea</a>',
		'<a href="https://x.example/?on=1&amp;src=javascript">x</a>', '<a title="javascript: what it is" href="/js">x</a>', '<p>In javascript: a language. Data: a word.</p>', '[javascript: a guide](/js "on = off")', '[x](</a b>)', "[1]: /tea\n[2]: https://x.example/data:x", '<a href="mailto:a@shop.example">x</a>', '<a href="javascripts/x">x</a>', '<a href="&#1060;x">x</a>',
		'<img src="data:image/png;base64,AAAA" alt="on = x">', "<img src='data:image/webp,x'>", '<!-- on = off --><br/><hr class="a"/>', '<scripted> <styles> <x-form>', "Tea \xC3 water", '',
	) as $text) {
		pg_assert_same(array(), ws_keeper_embeds_in($text, $read), $text);
		pg_assert_same(true, $read, 'read');
	}
}

function test_site_keeper_before_a_long_text_is_read_to_its_end()
{
	$jit = ini_get('pcre.jit');
	$one = '<a href="javascript:alert(1)">x</a>';
	$slow = array();
	$read = null;

	foreach (array('1', '0') as $with) {
		ini_set('pcre.jit', $with);

		foreach (array('a', ' ', '"', "'", '<', '<a', '<a ', '<a b', '<a b="', "<a b='", '<a b="<a b=\'', '<a b=c', '<a/b=c', '<a href=', '<a href="', 'href=', 'href="', "href='", '=', '/', '&#0', '&#9;', '<a href="&#9;', '](', '[', "[x]:\n", '<script ', '<style>', '<p title="x">Tea</p>') as $piece) {
			$text = str_repeat($piece, (int) (100000 / strlen($piece)));
			$from = microtime(true);
			$found = ws_keeper_embeds_in($text . "\n" . $one, $read);
			$took = microtime(true) - $from;
			pg_assert_true($found !== array(), 'found after ' . json_encode($piece));
			pg_assert_same(true, $read, 'read: ' . json_encode($piece));

			if ($took > 1) {
				$slow[] = $piece . ' ' . round($took, 2);
			}
		}
	}

	ini_set('pcre.jit', $jit);
	pg_assert_same(array(), $slow, 'no more than its length');
}

function test_site_keeper_before_an_unread_text_is_not_clean()
{
	$limit = ini_get('pcre.backtrack_limit');
	$jit = ini_get('pcre.jit');
	$text = '<p title="x">Tea</p> [x](/tea)';
	$read = null;
	pg_assert_same('', _site_keeper_before_held(array('text' => $text)));
	ini_set('pcre.jit', '0');
	ini_set('pcre.backtrack_limit', '1');
	$found = ws_keeper_embeds_in($text, $read);
	$new = ws_keeper_embed_new($text, ws_keeper_embed_keys($text));
	$held = _site_keeper_before_held(array('text' => $text));
	ini_set('pcre.backtrack_limit', $limit);
	ini_set('pcre.jit', $jit);

	pg_assert_same(array(array(), false), array($found, $read));
	pg_assert_same($text . '…', $new, 'unread before and after');
	pg_assert_same('embed', $held);
	pg_assert_same('', ws_keeper_embed_new($text, array()), 'read, it is clean');
}

function test_site_keeper_before_an_embed_stays_as_it_stood()
{
	foreach (array(
		array('<script>a()</script>', '<script>b()</script>'), array('<style>a{}</style>', '<style>b{}</style>'), array('<iframe title=">" src="/a"></iframe>', '<iframe title=">" src="/b"></iframe>'), array('<b title=">" onclick="a()">', '<b title=">" onclick="b()">'), array('[x](javascript:a())', '[x](javascript:b())'),
	) as list($stood, $other)) {
		$own = ws_keeper_embed_keys('<p>Tea</p>' . $stood . "\n<p>x</p>");
		pg_assert_same('', ws_keeper_embed_new('<h2>Green</h2>' . $stood . "\n<p>y</p>", $own), $stood);
		pg_assert_true(ws_keeper_embed_new('<p>Tea</p>' . $other . "\n<p>x</p>", $own) !== '', $other);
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
