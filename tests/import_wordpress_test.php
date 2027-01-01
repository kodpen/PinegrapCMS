<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the WordPress export reader (includes/import/wordpress.php) on
 * tests/fixtures/import/wordpress.xml: what each item becomes, comment
 * threads, drafts, skipped internals, the cursor across requests, and the
 * pure helpers for dates, shortcodes and paragraphs.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/importers.php');
require_once(PG_FUNCTIONS_DIR . '/includes/import/wordpress.php');

function pg_test_import_wp_file()
{
	return dirname(__FILE__) . '/fixtures/import/wordpress.xml';
}

// Every item of the fixture, in file order.
function pg_test_import_wp_items($cursor = null)
{
	$cursor = ($cursor !== null) ? $cursor : pg_import_wordpress_open(pg_test_import_wp_file());
	$items = array();

	while (($item = pg_import_wordpress_next($cursor)) !== null) {
		$items[$item['source_key']] = $item;
	}

	return $items;
}

function test_import_wp_detected_as_wordpress()
{
	pg_assert_same('wordpress', pg_import_detect_kind((string) file_get_contents(pg_test_import_wp_file(), false, null, 0, 8192)));
}

// The authors are user items before every post, keyed by site and login.
function test_import_wp_author_items()
{
	$items = pg_import_wp_author_items(pg_import_wp_site(pg_test_import_wp_file()));

	pg_assert_same(2, count($items), 'count');
	pg_assert_same('user', $items[1]['kind'], 'kind');
	pg_assert_same('old.example.com:author:omer', $items[1]['source_key'], 'key');
	pg_assert_same('omer@example.com', $items[1]['data']['email'], 'email');
	pg_assert_same(array('title' => 'Ömer Yılmaz', 'detail' => 'omer@example.com'), pg_import_wordpress_plan($items[1]), 'plan');
}

// The site head: host as key prefix, the namespace version, authors by login.
function test_import_wp_site_head()
{
	$site = pg_import_wp_site(pg_test_import_wp_file());

	pg_assert_same('old.example.com', $site['key'], 'key');
	pg_assert_same('http://wordpress.org/export/1.2/', $site['ns'], 'ns');
	pg_assert_same(array('login' => 'omer', 'name' => 'Ömer Yılmaz', 'email' => 'omer@example.com', 'first' => 'Ömer', 'last' => 'Yılmaz'), $site['authors']['omer'], 'author');
}

// Counts per kind: two authors, three records (two posts and the custom post
// type), one page, two files, three comments; menu item, bin, pingback left
// out.
function test_import_wp_counts_per_kind()
{
	$counts = array();

	foreach (pg_test_import_wp_items() as $item) {
		$counts[$item['kind']] = ($counts[$item['kind']] ?? 0) + 1;
	}

	ksort($counts);

	pg_assert_same(array('comment' => 3, 'file' => 2, 'page' => 1, 'record' => 3, 'user' => 2), $counts);
}

// The post with a featured image and its comment thread.
function test_import_wp_post_with_picture_and_comments()
{
	$items = pg_test_import_wp_items();
	$post = $items['old.example.com:post:10'];

	pg_assert_same('record', $post['kind'], 'kind');
	pg_assert_same('A week by the sea', $post['title'], 'title');
	pg_assert_same('published', $post['data']['status'], 'status');
	pg_assert_same(1748856600, $post['data']['time'], 'gmt date');
	pg_assert_same('Seven days of sand.', $post['data']['excerpt'], 'excerpt');
	pg_assert_same(array('Travel'), $post['data']['categories'], 'categories');
	pg_assert_same(array('Sea'), $post['data']['tags'], 'tags');
	pg_assert_same('old.example.com:post:21', $post['data']['picture'], 'picture');
	pg_assert_same('Jane Doe', $post['data']['author']['name'], 'author');
	pg_assert_same('https://old.example.com/2025/06/a-week-by-the-sea/', $post['data']['link'], 'old address');

	// Caption kept as its content, gallery gone.
	pg_assert_contains('beach.jpg', $post['data']['body'], 'caption image');
	pg_assert_contains('The beach at dawn', $post['data']['body'], 'caption text');
	pg_assert_false(strpos($post['data']['body'], '[gallery') !== false, 'gallery removed');
	pg_assert_false(strpos($post['data']['body'], '[caption') !== false, 'caption tag removed');

	$reply = $items['old.example.com:comment:101'];

	pg_assert_same('comment', $reply['kind'], 'comment kind');
	pg_assert_same('old.example.com:post:10', $reply['data']['post'], 'comment post');
	pg_assert_same('old.example.com:comment:100', $reply['data']['parent'], 'thread');
	pg_assert_true($reply['data']['published'], 'approved');
	pg_assert_false($items['old.example.com:comment:102']['data']['published'], 'held comment kept unpublished');
	pg_assert_false(isset($items['old.example.com:comment:103']), 'pingback left out');
}

// A draft: draft status, its local date in the old site's zone, an unknown
// shortcode kept as text, the embed as a link.
function test_import_wp_draft()
{
	$post = pg_test_import_wp_items()['old.example.com:post:11'];

	pg_assert_same('draft', $post['data']['status'], 'status');
	pg_assert_same(1751364000, $post['data']['time'], 'local date read as UTC without a zone');
	pg_assert_contains('[contact-form-7 id="5"]', $post['data']['body'], 'unknown shortcode kept');
	pg_assert_contains('<a href="https://video.example.com/1">', $post['data']['body'], 'embed as link');
}

function test_import_wp_page_file_and_custom_type()
{
	$items = pg_test_import_wp_items();

	pg_assert_same('page', $items['old.example.com:post:12']['kind'], 'page');
	pg_assert_same('https://old.example.com/wp-content/uploads/2025/06/harbour.png', $items['old.example.com:post:22']['data']['url'], 'file url');
	pg_assert_same(10, $items['old.example.com:post:22']['data']['parent'], 'file parent');
	pg_assert_same('portfolio', $items['old.example.com:post:30']['data']['post_type'], 'custom type');
	pg_assert_false(isset($items['old.example.com:post:40']), 'menu item left out');
	pg_assert_false(isset($items['old.example.com:post:41']), 'bin left out');
}

// A cursor saved after the first item and read back in a later request
// (JSON, the file opened again) gives the rest, nothing twice.
function test_import_wp_cursor_resumes()
{
	$cursor = pg_import_wordpress_open(pg_test_import_wp_file());
	$author = pg_import_wordpress_next($cursor);
	pg_import_wordpress_next($cursor);
	$first = pg_import_wordpress_next($cursor);
	pg_import_wordpress_next($cursor);

	$saved = json_decode(json_encode($cursor), true);

	// Another file in between drops the reader this request held open.
	$other = pg_import_wordpress_open(pg_test_import_wp_file());
	$other['index'] = 3;
	pg_import_wordpress_next($other);

	$rest = pg_test_import_wp_items($saved);
	$all = pg_test_import_wp_items();

	pg_assert_same('old.example.com:author:jane', $author['source_key'], 'authors first');
	pg_assert_same('old.example.com:post:10', $first['source_key'], 'first');
	pg_assert_same(array_slice(array_keys($all), 4), array_keys($rest), 'rest');
}

function test_import_wp_time()
{
	pg_assert_same(1748856600, pg_import_wp_time('2025-06-02 09:30:00', '2025-06-02 12:30:00', 'Europe/Istanbul'), 'gmt wins');
	pg_assert_same(1748856600, pg_import_wp_time('0000-00-00 00:00:00', '2025-06-02 12:30:00', 'Europe/Istanbul'), 'local in zone');
	pg_assert_same(0, pg_import_wp_time('', 'yesterday', ''), 'no date');
	pg_assert_same(1748856600, pg_import_wp_time('', '2025-06-02 09:30:00', 'No/Such_Zone'), 'unknown zone as UTC');
}

function test_import_wp_status()
{
	pg_assert_same('published', pg_import_wp_status('publish'));
	pg_assert_same('draft', pg_import_wp_status('pending'));
	pg_assert_same('draft', pg_import_wp_status('future'));
	pg_assert_same('', pg_import_wp_status('trash'));
	pg_assert_same('', pg_import_wp_status('auto-draft'));
}

// Classic editor text becomes paragraphs; block editor HTML stays.
function test_import_wp_autop()
{
	pg_assert_same("<p>One<br>\nline</p>\n<p>Two</p>\n<h2>Head</h2>", pg_import_wp_autop("One\nline\n\nTwo\n\n<h2>Head</h2>"), 'classic');
	pg_assert_same('<p>Already</p>', pg_import_wp_autop('<p>Already</p>'), 'block editor');
	pg_assert_same('', pg_import_wp_autop("  \n "), 'empty');
}

function test_import_wp_embed_only_web_addresses()
{
	pg_assert_same('', pg_import_wp_shortcodes('[embed]javascript:alert(1)[/embed]'));
}

// Block editor content is never given paragraphs, also when it holds no
// paragraph block (a post of pictures and a list), as WordPress shows it.
function test_import_wp_autop_blocks_without_paragraph()
{
	$html = "<!-- wp:image -->\n<figure class=\"wp-block-image\"><img src=\"https://example.com/a.jpg\" alt=\"\"/></figure>\n<!-- /wp:image -->\n\n"
		. "<!-- wp:list -->\n<ul><li>One</li>\n<li>Two</li></ul>\n<!-- /wp:list -->";

	pg_assert_same($html, pg_import_wp_autop($html), 'blocks as written');
	pg_assert_same("<p>One<br>\ntwo</p>\n<p>Three</p>", pg_import_wp_autop("One\ntwo\n\nThree"), 'classic text still gets paragraphs');
}

// A real classic post: the editor writes a <p> only for the centred picture
// and leaves the other paragraphs bare.
function test_import_wp_autop_centred_picture_keeps_paragraphs()
{
	$picture = '<p style="text-align: center;"><a href="https://old.example.com/a.jpg"><img class="aligncenter" src="https://old.example.com/a.jpg" alt="Quay" /></a></p>';
	$html = "The ferry left at <strong>nine</strong>.\nWe were late.\n\n" . $picture . "\n\nNobody minded.\n\n<!--more-->\n\n"
		. "<h2>What we took</h2>\nThree things:\n<ul>\n \t<li>bread</li>\n \t<li>a map</li>\n</ul>\n"
		. "<blockquote>The sea is never full.\n\nNor are we.</blockquote>\n[contact-form-7 id=\"5\"]\n\n<pre>one\n\n  two</pre>\n&nbsp;\n\nThe end.";

	pg_assert_same("<p>The ferry left at <strong>nine</strong>.<br>\nWe were late.</p>\n" . $picture . "\n<p>Nobody minded.</p>\n<!--more-->\n"
		. "<h2>What we took</h2>\n<p>Three things:</p>\n<ul>\n \t<li>bread</li>\n \t<li>a map</li>\n</ul>\n"
		. "<blockquote><p>The sea is never full.</p>\n<p>Nor are we.</p></blockquote>\n<p>[contact-form-7 id=\"5\"]</p>\n<pre>one\n\n  two</pre>\n<p>&nbsp;</p>\n<p>The end.</p>", pg_import_wp_autop($html));
}

function test_import_wp_autop_shapes()
{
	foreach (array(
		'a paragraph of several lines' => array("<p class=\"c\">One\ntwo</p>\n\nThree", "<p class=\"c\">One<br>\ntwo</p>\n<p>Three</p>"),
		'a blank line in a paragraph'  => array("<p class=\"c\">One\n\ntwo</p>\n\nThree", "<p class=\"c\">One</p>\n<p>two</p>\n<p>Three</p>"),
		'a paragraph left open'        => array("<p class=\"c\">One\n<h2>Two</h2>\n\nThree", "<p class=\"c\">One</p>\n<h2>Two</h2>\n<p>Three</p>"),
		'a div with blank lines'       => array("<div class=\"box\">\n\nOne\n\nTwo\n\n</div>\nThree", "<div class=\"box\">\n<p>One</p>\n<p>Two</p>\n</div>\n<p>Three</p>"),
		'a div of one line'            => array("<div>One</div>\n\nTwo", "<div>One</div>\n<p>Two</p>"),
		'a list with a blank line'     => array("<ul>\n\n<li>One</li>\n\n<li>Two\n\nmore</li>\n\n</ul>\n\nEnd", "<ul>\n<li>One</li>\n<li><p>Two</p>\n<p>more</p></li>\n</ul>\n<p>End</p>"),
		'a script'                     => array("One\n\n<script>\nvar a = '<p>';\n\nb();\n</script>\n\nTwo", "<p>One</p>\n<script>\nvar a = '<p>';\n\nb();\n</script>\n<p>Two</p>"),
		'a picture before its text'    => array("<img src=\"a.jpg\" /> A quay\n\n<img src=\"b.jpg\" />\n\nEnd", "<p><img src=\"a.jpg\" /> A quay</p>\n<img src=\"b.jpg\" />\n<p>End</p>"),
		'a break written out'          => array("One<br />\ntwo\n\nThree", "<p>One<br />\ntwo</p>\n<p>Three</p>"),
		'a tag over two lines'         => array("One <a\nhref=\"b\">two</a>\n\nThree", "<p>One <a\nhref=\"b\">two</a></p>\n<p>Three</p>"),
		'a link around a block'        => array("<a href=\"b\"><h2>Two</h2></a>\n\nThree", "<a href=\"b\"><h2>Two</h2></a>\n<p>Three</p>"),
		'text right before a list'     => array("One\n<ol>\n<li>two</li>\n</ol>\nThree", "<p>One</p>\n<ol>\n<li>two</li>\n</ol>\n<p>Three</p>"),
	) as $what => $pair) {
		pg_assert_same($pair[1], pg_import_wp_autop($pair[0]), $what);
		pg_assert_same($pair[1], pg_import_wp_autop($pair[1]), $what . ', read again');
	}
}

// HTML that has its paragraphs, whatever its line breaks, stays as written.
function test_import_wp_autop_finished_html_stays()
{
	foreach (array(
		"<p>One\nline</p>\n\n<p>Two</p>",
		"<div class=\"sqs-block\">\n\n  <p>One</p>\n\n  <ul>\n\n<li>Two</li>\n\n</ul>\n\n</div>",
		"<p>One</p>\nbare\n<p>Two\nlines</p>",
		"<p>One\nline</p>\n\n<img src=\"a.jpg\" alt=\"\"/>\n\n<!-- end -->",
		"<div>One\nline</div>\n\n<h2>Two</h2>",
		"<!-- wp:paragraph -->\n<p>One</p>\n<!-- /wp:paragraph -->\n\nBare\n\nText",
	) as $html) {
		pg_assert_same($html, pg_import_wp_autop($html));
	}
}

// An export whose addresses were all rewritten to https:// reads the same,
// whole or broken off, as does one with a single namespace rewritten.
function test_import_wp_https_namespaces()
{
	$xml = (string) file_get_contents(pg_test_import_wp_file());
	$names = array('wordpress.org/export/', 'purl.org/rss/1.0/modules/content/', 'purl.org/dc/elements/1.1/');
	$forms = array(array($names[0]), array($names[1]), array($names[2]), $names);
	$read = function ($text) {
		$file = (string) tempnam(sys_get_temp_dir(), 'pgwxr');
		file_put_contents($file, $text);
		$cursor = pg_import_wordpress_open($file);
		$items = pg_test_import_wp_items($cursor);
		unlink($file);

		return $items;
	};

	foreach (array($xml, substr($xml, 0, (int) strrpos($xml, '</item>') + 7)) as $text) {
		$expected = $read($text);
		pg_assert_true(count($expected) > 5, 'items');

		foreach ($forms as $form) {
			$https = $text;

			foreach ($form as $name) {
				$https = str_replace('="http://' . $name, '="https://' . $name, $https, $count);
				pg_assert_true($count > 0, $name);
			}

			pg_assert_same('wordpress', pg_import_detect_kind(substr($https, 0, 8192)), 'kind');
			pg_assert_same($expected, $read($https), implode(' ', $form));
		}
	}
}

// WordPress writes a name with its entities inside CDATA. The check and the
// report show it as it reads; the writers, which take tags out and decode
// again, store the same name as before.
function test_import_wp_names_read_without_entities()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/import/write_record.php');

	foreach (array(
		'Tips &amp; Tricks'             => 'Tips & Tricks',
		'Tips &#038; Tricks &#8211; 2'  => "Tips & Tricks \u{2013} 2",
		'It&#8217;s &quot;here&quot;'   => "It\u{2019}s \"here\"",
		'Using the &lt;h1&gt; tag'      => 'Using the &lt;h1&gt; tag',
		'What &amp;lt; and &#38;amp; say' => 'What &amp;lt; and &#38;amp; say',
		'R&D; 5 < 6'                    => 'R&D; 5 < 6',
	) as $written => $shown) {
		pg_assert_same($shown, pg_import_wp_name($written), $written);
		pg_assert_same(pg_import_record_plain_text($written), pg_import_record_plain_text($shown), $written . ', stored');
	}

	foreach (array('post', 'page', 'attachment', 'product') as $type) {
		$item = simplexml_load_string('<item xmlns:wp="http://wordpress.org/export/1.2/"><title><![CDATA[Tips &amp; Tricks]]></title><link>https://old.example.com/tips/</link>'
			. '<wp:post_id>5</wp:post_id><wp:status>publish</wp:status><wp:post_type>' . $type . '</wp:post_type>'
			. '<wp:postmeta><wp:meta_key>_stock_status</wp:meta_key><wp:meta_value>instock</wp:meta_value></wp:postmeta></item>');
		$read = pg_import_wp_item($item, array('key' => 'old.example.com', 'authors' => array()))[0];

		pg_assert_same('Tips & Tricks', $read['title'], $type);
		pg_assert_same('Tips & Tricks', pg_import_wordpress_plan($read)['title'], $type . ', first items');
	}
}
