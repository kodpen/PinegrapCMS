<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the per-record parts of a form feed item (includes/fn/widgets.php):
 * pg_sw_feed_guid_xml() gives every record its own guid, and
 * pg_sw_feed_url_enclosure_xml() writes an enclosure for an address typed
 * into a media field without making up its size or type; the channel
 * parts every feed carries (self link, lastBuildDate, validators and 304)
 * and an item's dc:creator; the pictures of every media field
 * (pg_sw_feed_pictures_xml()): the first sound or video, else the first file,
 * as the enclosure, each as Media RSS.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(__DIR__ . '/helpers/php_run.php');

function test_form_feed_guid_detail_page_is_permalink()
{
	pg_assert_same(
		'<guid>https://example.com/news-item?r=AB12</guid>',
		pg_sw_feed_guid_xml('https://example.com/news-item?r=AB12', 'https://example.com/menu', 'AB12'),
		'a record address stays the guid'
	);
	pg_assert_same(
		'<guid>https://example.com/a?r=1&amp;x=2</guid>',
		pg_sw_feed_guid_xml('https://example.com/a?r=1&x=2', 'https://example.com/menu', '1'),
		'escaped once'
	);
}

function test_form_feed_guid_without_detail_page_is_per_record()
{
	$a = pg_sw_feed_guid_xml('', 'https://example.com/menu', 'AB12');
	$b = pg_sw_feed_guid_xml('', 'https://example.com/menu', 'CD34');
	pg_assert_same('<guid isPermaLink="false">https://example.com/menu#AB12</guid>', $a, 'page address and the record code');
	pg_assert_true($a !== $b, 'two records, two guids');
	pg_assert_same(
		'<guid isPermaLink="false">https://example.com/menu#%3Cb%3E</guid>',
		pg_sw_feed_guid_xml('', 'https://example.com/menu', '<b>'),
		'the code is encoded'
	);
}

function test_form_feed_url_enclosure_type_from_extension()
{
	pg_assert_same(
		'<enclosure url="https://cdn.example.com/a/photo.JPG" length="0" type="image/jpeg"/>',
		pg_sw_feed_url_enclosure_xml(' https://cdn.example.com/a/photo.JPG '),
		'unknown size is 0, type from the extension'
	);
	pg_assert_same(
		'<enclosure url="https://example.com/p.png?w=1&amp;h=2" length="0" type="image/png"/>',
		pg_sw_feed_url_enclosure_xml('https://example.com/p.png?w=1&h=2'),
		'the query is not the extension'
	);
	pg_assert_same(
		'<enclosure url="https://example.com/files/talk.mp3" length="0" type="audio/mpeg"/>',
		pg_sw_feed_url_enclosure_xml('/files/talk.mp3', 'https://example.com'),
		'a site path is made absolute'
	);
	pg_assert_same('', pg_sw_feed_url_enclosure_xml('photo.jpg', 'https://example.com'), 'a relative name is not an address');
}

function test_form_feed_url_enclosure_unknown_type_left_out()
{
	pg_assert_same('', pg_sw_feed_url_enclosure_xml('https://picsum.photos/seed/x/600/400'), 'no extension');
	pg_assert_same('', pg_sw_feed_url_enclosure_xml('https://example.com/file.xyz'), 'an extension of no known type');
	pg_assert_same('', pg_sw_feed_url_enclosure_xml('   '), 'empty');
	pg_assert_same('', pg_sw_feed_url_enclosure_xml('javascript:alert(1).png'), 'not a web address');
}

function test_form_feed_item_creator()
{
	pg_assert_same('<dc:creator>Ayşe &amp; Can</dc:creator>', pg_sw_feed_creator_xml(' Ayşe & Can '), 'escaped once, trimmed');
	pg_assert_same('', pg_sw_feed_creator_xml(''), 'the site as author writes none');
	pg_assert_same('', pg_sw_feed_creator_xml(null), 'nothing is none');
	$item = array(
		'title' => 'T', 'link' => 'https://example.com/a', 'guid' => '<guid>g</guid>', 'description' => 'D',
		'pubDate' => 'Tue, 01 Dec 2026 10:00:00 +0000', 'categories' => '', 'enclosure' => '', 'creator' => 'Ayşe',
	);
	pg_assert_true(strpos(pg_sw_feed_item_xml($item, false), '<dc:creator>Ayşe</dc:creator>') !== false, 'an item names its author');
	pg_assert_true(strpos(pg_sw_feed_item_xml($item, true), 'dc:creator') === false, 'a teaser names none');
	unset($item['creator']);
	pg_assert_true(strpos(pg_sw_feed_item_xml($item, false), 'dc:creator') === false, 'no author given, none written');
}

function test_feed_namespaces()
{
	pg_assert_same(' xmlns:atom="http://www.w3.org/2005/Atom"', pg_feed_namespaces_xml('', '<item></item>'), 'atom always');
	pg_assert_same(
		' xmlns:g="http://base.google.com/ns/1.0" xmlns:atom="http://www.w3.org/2005/Atom" xmlns:dc="http://purl.org/dc/elements/1.1/"',
		pg_feed_namespaces_xml(' xmlns:g="http://base.google.com/ns/1.0"', '<item><dc:creator>A</dc:creator></item>'),
		'dc only when an item names an author, beside what is declared'
	);
	pg_assert_same(
		' xmlns:atom="http://www.w3.org/2005/Atom" xmlns:media="http://search.yahoo.com/mrss/"',
		pg_feed_namespaces_xml('', '<item><media:content url="x" type="image/png" medium="image"/></item>'),
		'media only when an item carries Media RSS'
	);
}

function test_feed_url_picture()
{
	pg_assert_same(
		array('url' => 'https://example.com/a.png', 'length' => 0, 'type' => 'image/png', 'width' => 0, 'height' => 0),
		pg_sw_feed_url_picture('/a.png', 'https://example.com'),
		'a site path made absolute'
	);
	pg_assert_same(null, pg_sw_feed_url_picture('https://picsum.photos/seed/x/600/400'), 'no extension, no picture');
}

function test_feed_media_medium()
{
	pg_assert_same('image', pg_feed_media_medium('image/webp'));
	pg_assert_same('video', pg_feed_media_medium('video/mp4'));
	pg_assert_same('audio', pg_feed_media_medium('audio/mpeg'));
	pg_assert_same('document', pg_feed_media_medium('application/pdf'));
	pg_assert_same('document', pg_feed_media_medium(''));
}

function test_feed_pictures_xml()
{
	$a = array('url' => 'https://example.com/a b.jpg', 'length' => 1200, 'type' => 'image/jpeg', 'width' => 800, 'height' => 600);
	$b = array('url' => 'https://cdn.example.com/b.png?x=1&y=2', 'length' => 0, 'type' => 'image/png', 'width' => 0, 'height' => 0);

	pg_assert_same('', pg_sw_feed_pictures_xml(array(), true), 'no picture, nothing');
	pg_assert_same(
		'<enclosure url="https://example.com/a b.jpg" length="1200" type="image/jpeg"/>',
		pg_sw_feed_pictures_xml(array($a, $b), false),
		'without Media RSS only the first, as the enclosure'
	);
	pg_assert_same(
		'<enclosure url="https://example.com/a b.jpg" length="1200" type="image/jpeg"/>'
		. '<media:content url="https://example.com/a b.jpg" type="image/jpeg" medium="image" width="800" height="600"/>'
		. '<media:content url="https://cdn.example.com/b.png?x=1&amp;y=2" type="image/png" medium="image"/>',
		pg_sw_feed_pictures_xml(array($a, $b), true),
		'the first is the enclosure, each a media:content; a size only when both are known'
	);
	$half = $a;
	$half['height'] = 0;
	pg_assert_true(strpos(pg_sw_feed_media_content_xml($half), 'width=') === false, 'one edge alone is no size');

	$item = array('title' => 'T', 'link' => 'L', 'guid' => '<guid>L</guid>', 'description' => 'D', 'pubDate' => 'P', 'categories' => '', 'enclosure' => pg_sw_feed_pictures_xml(array($a), true));
	pg_assert_true(strpos(pg_sw_feed_item_xml($item, false), '<media:content ') !== false, 'an item carries its pictures');
	pg_assert_true(strpos(pg_sw_feed_item_xml($item, true), 'media:content') === false && strpos(pg_sw_feed_item_xml($item, true), 'enclosure') === false, 'a teaser carries none');
}

/** The item $files give, read as a feed reader does: through an XML parser, by namespace. */
function _form_feed_media_read(array $files, $media_rss)
{
	$item = pg_sw_feed_item_xml(array('title' => 'T', 'link' => 'https://example.com/e/1', 'guid' => '<guid>https://example.com/e/1</guid>', 'description' => 'D',
		'pubDate' => 'Thu, 24 Dec 2026 07:00:00 -0500', 'categories' => '', 'enclosure' => pg_sw_feed_pictures_xml($files, $media_rss)), false);
	$doc = simplexml_load_string('<?xml version="1.0" encoding="utf-8" ?><rss version="2.0"' . pg_feed_namespaces_xml('', $item) . '><channel>' . $item . '</channel></rss>');
	$enclosures = array();
	foreach ($doc->channel->item->enclosure as $one) {
		$enclosures[] = array((string) $one['url'], (string) $one['length'], (string) $one['type']);
	}
	$media = array();
	foreach ($doc->channel->item->children('http://search.yahoo.com/mrss/')->content as $one) {
		$media[] = (string) $one->attributes()['medium'];
	}
	return array($enclosures, $media);
}

// RSS allows one enclosure, and a podcast app passes over an item whose
// enclosure is a picture.
function test_feed_enclosure_is_the_sound_before_the_picture()
{
	$picture = array('url' => 'https://example.com/cover.jpg', 'length' => 1200, 'type' => get_mime_type('jpg'), 'width' => 800, 'height' => 600);
	$sound = array('url' => 'https://example.com/one%20&%20two.m4a', 'length' => 94371840, 'type' => get_mime_type('m4a'), 'width' => 0, 'height' => 0);
	$second = array('url' => 'https://example.com/bonus.mp3', 'length' => 500, 'type' => get_mime_type('mp3'), 'width' => 0, 'height' => 0);
	$video = array('url' => 'https://example.com/talk.mp4', 'length' => 700, 'type' => get_mime_type('mp4'), 'width' => 0, 'height' => 0);
	$paper = array('url' => 'https://example.com/notes.pdf', 'length' => 90, 'type' => get_mime_type('pdf'), 'width' => 0, 'height' => 0);
	$sound_out = array(array('https://example.com/one%20&%20two.m4a', '94371840', 'audio/x-m4a'));

	foreach (array(
		array('picture first', array($picture, $sound), $sound_out, array('image', 'audio')),
		array('sound first', array($sound, $picture), $sound_out, array('audio', 'image')),
		array('only a picture', array($picture), array(array('https://example.com/cover.jpg', '1200', 'image/jpeg')), array('image')),
		array('two sounds: the upper one', array($picture, $second, $sound), array(array('https://example.com/bonus.mp3', '500', 'audio/mpeg')), array('image', 'audio', 'audio')),
		array('a video', array($picture, $video), array(array('https://example.com/talk.mp4', '700', 'video/mp4')), array('image', 'video')),
		array('a document is no sound', array($paper, $picture, $sound), $sound_out, array('document', 'image', 'audio')),
		array('none', array(), array(), array()),
	) as $case) {
		pg_assert_same(array($case[2], $case[3]), _form_feed_media_read($case[1], true), $case[0] . ', every file as Media RSS');
		pg_assert_same(array($case[2], array()), _form_feed_media_read($case[1], false), $case[0] . ', without Media RSS');
	}

	foreach (pg_media_types() as $extension => $type) {
		$file = array('url' => 'https://example.com/a.' . $extension, 'length' => 1, 'type' => get_mime_type($extension), 'width' => 0, 'height' => 0);
		pg_assert_same($type, _form_feed_media_read(array($picture, $file), false)[0][0][2], $extension);
	}
}

// Both form feeds read every media field through the same helpers.
function test_feed_pictures_in_both_form_feeds()
{
	$designed = (string) pg_test_read_source(dirname(__DIR__) . '/pinegrap/includes/fn/widgets.php');
	$classic = (string) pg_test_read_source(dirname(__DIR__) . '/pinegrap/get_page.php');
	foreach (array('designed' => $designed, 'classic' => $classic) as $name => $source) {
		pg_assert_true(strpos($source, 'pg_sw_feed_media_field_ids(') !== false, $name . ' reads every media field');
		pg_assert_true(strpos($source, 'pg_sw_feed_pictures_xml(pg_sw_feed_record_pictures(') !== false, $name . ' writes them with the shared builder');
	}
}

function test_feed_newest_date()
{
	$now = strtotime('2026-12-02 12:00:00 UTC');
	$items = '<item><pubDate>Tue, 01 Dec 2026 10:00:00 +0000</pubDate></item>'
		. '<item><pubDate>Mon, 30 Nov 2026 10:00:00 +0000</pubDate></item>'
		. '<item><pubDate>Fri, 25 Dec 2026 10:00:00 +0000</pubDate></item>';
	pg_assert_same(strtotime('2026-12-01 10:00:00 UTC'), pg_feed_newest_date($items, $now), 'the newest date not after now');
	pg_assert_same(0, pg_feed_newest_date('<item><title>x</title></item>', $now), 'no date, 0');
	pg_assert_same(0, pg_feed_newest_date('<item><pubDate>not a date</pubDate></item>', $now), 'an unreadable date is none');
}

function test_feed_self_url_and_channel_extra()
{
	pg_assert_same('https://example.com/news?rss=true', pg_feed_self_url('https://example.com/news'), 'rss=true added');
	pg_assert_same('https://example.com/tag?tag=a b&rss=true', pg_feed_self_url('https://example.com/tag?tag=a b'), 'after the filter');
	pg_assert_same('https://example.com/tag?x=1&y=2&rss=true', pg_feed_self_url('https://example.com/tag?x=1&amp;y=2'), 'the escaped link is read once');
	pg_assert_same(
		'<atom:link href="https://example.com/t?x=1&amp;rss=true" rel="self" type="application/rss+xml"/>',
		pg_feed_channel_extra_xml('https://example.com/t?x=1&rss=true', 0),
		'no date, no lastBuildDate'
	);
	$xml = pg_feed_channel_extra_xml('https://example.com/n?rss=true', strtotime('2026-12-01 10:00:00 UTC'));
	pg_assert_true(strpos($xml, '<lastBuildDate>Tue, 01 Dec 2026 10:00:00 +0000</lastBuildDate>') !== false, 'RFC 822 in UTC');
}

function test_feed_not_modified()
{
	$etag = pg_feed_etag('<rss/>');
	pg_assert_same('"' . md5('<rss/>') . '"', $etag, 'a strong tag over the bytes');
	$lm = strtotime('2026-12-01 10:00:00 UTC');
	pg_assert_true(pg_feed_not_modified($etag, '', $etag, $lm), 'the same tag');
	pg_assert_true(pg_feed_not_modified('"x", W/' . $etag, '', $etag, $lm), 'a weak tag in a list');
	pg_assert_true(pg_feed_not_modified('*', '', $etag, $lm), 'any');
	pg_assert_true(!pg_feed_not_modified('"x"', 'Tue, 01 Dec 2026 10:00:00 GMT', $etag, $lm), 'a tag that differs decides alone');
	// The newest item's date does not move when an item is edited, removed
	// or published with an older date: only the tag tells.
	pg_assert_true(!pg_feed_not_modified('', 'Tue, 01 Dec 2026 10:00:00 GMT', $etag, $lm), 'a date alone never answers 304');
	pg_assert_true(!pg_feed_not_modified('', 'Mon, 30 Nov 2026 10:00:00 GMT', $etag, $lm), 'modified since');
	pg_assert_true(!pg_feed_not_modified('', 'Tue, 01 Dec 2026 10:00:00 GMT', $etag, 0), 'a feed without a date');
	pg_assert_true(!pg_feed_not_modified('', '', $etag, $lm), 'nothing sent');
}

// A server that compresses the answer (Apache mod_deflate, mod_brotli) adds
// its coding to the tag it sends; the reader sends that tag back.
function test_feed_not_modified_compressed_tag()
{
	$etag = pg_feed_etag('<rss/>');
	$bare = trim($etag, '"');
	pg_assert_true(pg_feed_not_modified('"' . $bare . '-gzip"', '', $etag, 0), 'mod_deflate');
	pg_assert_true(pg_feed_not_modified('"' . $bare . '-br"', '', $etag, 0), 'mod_brotli');
	pg_assert_true(pg_feed_not_modified('W/"' . $bare . '-gzip"', '', $etag, 0), 'weak and compressed');
	pg_assert_true(!pg_feed_not_modified('"' . $bare . 'x-gzip"', '', $etag, 0), 'another tag stays another');
}

// The field with the RSS role "content" as the item's full text: rich text
// cleaned as the page prints it, addresses absolute.
function test_feed_content_html()
{
	$site = 'https://example.com';
	pg_assert_same('', pg_feed_content_html('', 'html', $site, '/'), 'empty, nothing');
	pg_assert_same('', pg_feed_content_html("  \n", 'text', $site, '/'), 'blank, nothing');
	pg_assert_same("a &amp; b<br />\nc", pg_feed_content_html("a & b\nc", '', $site, '/'), 'plain text escaped, line breaks kept');

	$html = pg_feed_content_html(
		'<p onclick="x()">Hi <a href="{path}about">about</a> <img src="/files/a.jpg"> <a href="docs/x">x</a>'
		. ' <a href="https://other.org/y">y</a> <a href="#top">t</a> <a href="mailto:a@b.c">m</a></p>'
		. '<script>alert(1)</script>',
		'html', $site, '/blog/'
	);
	pg_assert_contains('href="https://example.com/blog/about"', $html, '{path} filled with the site address');
	pg_assert_contains('src="https://example.com/files/a.jpg"', $html, 'a root-relative address takes the site');
	pg_assert_contains('href="https://example.com/blog/docs/x"', $html, 'a relative address takes the base');
	pg_assert_contains('href="https://other.org/y"', $html, 'an absolute address stays');
	pg_assert_contains('href="#top"', $html, 'a fragment stays');
	pg_assert_contains('href="mailto:a@b.c"', $html, 'another scheme stays');
	pg_assert_true(strpos($html, 'script') === false && strpos($html, 'onclick') === false, 'cleaned as the page prints it');
}

function test_feed_content_encoded_xml()
{
	pg_assert_same('', pg_feed_content_encoded_xml(''), 'no text, no element');
	pg_assert_same('<content:encoded><![CDATA[<p>A &amp; B</p>]]></content:encoded>', pg_feed_content_encoded_xml('<p>A &amp; B</p>'), 'markup in CDATA');
	pg_assert_same(
		'<content:encoded><![CDATA[a]]]]><![CDATA[>b]]></content:encoded>',
		pg_feed_content_encoded_xml('a]]>b'),
		'a CDATA end inside is split'
	);
	pg_assert_same(
		' xmlns:atom="http://www.w3.org/2005/Atom" xmlns:content="http://purl.org/rss/1.0/modules/content/"',
		pg_feed_namespaces_xml('', '<item><content:encoded><![CDATA[x]]></content:encoded></item>'),
		'content only when an item carries its full text'
	);
	pg_assert_true(strpos(pg_feed_namespaces_xml('', '<item></item>'), 'xmlns:content') === false, 'no full text, no namespace');

	$item = array('title' => 'T', 'link' => 'L', 'guid' => '<guid>L</guid>', 'description' => 'D', 'pubDate' => 'P', 'categories' => '', 'enclosure' => '',
		'content' => pg_feed_content_encoded_xml('<p>Full</p>'));
	pg_assert_contains('<content:encoded><![CDATA[<p>Full</p>]]></content:encoded>', pg_sw_feed_item_xml($item, false), 'an item carries its full text');
	pg_assert_true(strpos(pg_sw_feed_item_xml($item, true), 'content:encoded') === false, 'a teaser carries none');
	unset($item['content']);
	pg_assert_true(strpos(pg_sw_feed_item_xml($item, false), 'content:encoded') === false, 'no field with the role, none written');
	pg_assert_same('', pg_feed_item_content_xml(5, 0, false, 'https://example.com'), 'no field, no element');
	pg_assert_same('', pg_feed_item_content_xml(5, 7, true, 'https://example.com'), 'a teaser reads nothing');
}

// Both form feeds write the full text through the same helper, and the role
// is offered where the other roles are chosen.
function test_feed_content_in_both_form_feeds_and_editors()
{
	$designed = (string) pg_test_read_source(dirname(__DIR__) . '/pinegrap/includes/fn/widgets.php');
	$classic = (string) pg_test_read_source(dirname(__DIR__) . '/pinegrap/get_page.php');
	foreach (array('designed' => $designed, 'classic' => $classic) as $name => $source) {
		pg_assert_true(strpos($source, 'pg_feed_content_field_id($') !== false, $name . ' reads the content field');
		pg_assert_true(strpos($source, 'pg_feed_item_content_xml($') !== false, $name . ' writes it with the shared builder');
	}
	pg_assert_same(lang('Content'), pg_cf_rss_fields()['content'], 'the designer offers the role');
	pg_assert_true(pg_cf_rss_role_single('content'), 'one field holds it');
	pg_assert_contains('value="content"', select_rss_field('content'), 'the field screen offers it');
	pg_assert_contains('selected', select_rss_field('content'), 'and shows it chosen');
	pg_assert_contains('>' . h(lang('Content')) . ' (content)</option>', select_rss_field(''), 'labelled from the capitalised key, never ucwords()');
	pg_assert_same('', pg_rss_field_label('nope'), 'an unknown role has no label');
	pg_assert_contains("'description', 'media', 'content') as \$element", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/field_list.php'), 'the field list offers it');
	$node = pg_cf_with_role(array('type' => 'input'), 'content');
	pg_assert_same('content', $node['props']['_cf']['rss_field'], 'a template may give it');
}

// The migration step appends the role and leaves the stored ones alone; it
// is checked before it is added, so a second run changes nothing.
function test_feed_content_migration_step()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/migrations/2026.11.0.php');
	pg_assert_contains('upgrade_2026_11_0_rss_field_content();       // 11.0.300', $source);
	pg_assert_contains("\",'content') \"", $source);
	pg_assert_same(1, preg_match("/install_column_info\\('form_fields', 'rss_field'\\);\\s*\\n\\s*if \\(!is_array\\(\\\$column\\)\\) \\{\\s*\\n\\s*install_skipped\\(lang\\('form_fields.rss_field does not exist, skipped'\\)\\);\\s*\\n\\s*\\} elseif \\(stripos\\(\\(string\\) \\\$column\\['Type'\\], \"'content'\"\\)/", $source), 'checked before it is added');
	pg_assert_true(strpos($source, "db(\"ALTER TABLE form_fields") === false, 'only through the helpers');
}

// A record text pasted from a word processor can hold a control byte (a
// vertical tab, a form feed) or a cut-off UTF-8 sequence. XML 1.0 cannot
// carry either, and a reader then drops the whole feed, not the one item.
function test_feed_xml_clean_drops_what_xml_cannot_carry()
{
	pg_assert_same(
		'<title>Pastedfrom Word</title>',
		pg_feed_xml_clean("<title>Pasted\x0Bfrom\x0C\x00\x1F Word</title>"),
		'control bytes go'
	);
	pg_assert_same(
		"<a>\tline\r\nnext</a>",
		pg_feed_xml_clean("<a>\tline\r\nnext</a>"),
		'tab and line breaks stay'
	);
	pg_assert_same(
		"<a>Çay \xEF\xBF\xBD</a>",
		pg_feed_xml_clean("<a>Çay \xC3</a>"),
		'a broken UTF-8 byte becomes U+FFFD'
	);
	pg_assert_same(
		'<a>ab</a>',
		pg_feed_xml_clean("<a>a\xEF\xBF\xBEb</a>"),
		'U+FFFE goes'
	);
	$xml = '<?xml version="1.0" encoding="utf-8" ?><rss><t>Görüş — ok</t></rss>';
	pg_assert_same($xml, pg_feed_xml_clean($xml), 'valid text is untouched');
}

// get_page.php cleans the whole ?rss=true answer, whichever builder wrote it.
function test_feed_xml_clean_runs_on_the_rss_answer()
{
	$source = (string) pg_test_read_source(dirname(__DIR__) . '/pinegrap/get_page.php');
	pg_assert_true(
		(bool) preg_match('~\$content = pg_feed_xml_clean\(\'<\?xml version="1\.0" encoding="utf-8" \?>\s*<rss version="2\.0"~', $source),
		'the RSS document passes pg_feed_xml_clean()'
	);
}

// A classic list, calendar or catalog page saved without a browser title or
// description named its feed "[No Web Browser Title property found for …]",
// a notice for the editor, in every reader and in the <link rel="alternate">
// of each page that holds it. The channel takes the page name and the title.
function test_feed_channel_names_fall_back_without_a_notice()
{
	pg_assert_same(
		array('title' => 'News &amp; views', 'description' => 'All the news'),
		pg_feed_channel_names(' News & views ', ' All the news ', 'news'),
		'title and description as saved, escaped once'
	);
	pg_assert_same(
		array('title' => 'blog-widget', 'description' => 'blog-widget'),
		pg_feed_channel_names('', '  ', 'blog-widget'),
		'no title: the page name; no description: the title'
	);
	pg_assert_same(
		array('title' => 'Blog', 'description' => 'Blog'),
		pg_feed_channel_names('Blog', '', 'blog'),
		'no description: the title'
	);
	foreach (array('get_page.php', 'get_page_content.php') as $file) {
		$source = (string) pg_test_read_source(dirname(__DIR__) . '/pinegrap/' . $file);
		pg_assert_same(false, strpos($source, 'property found for {var:1}'), $file . ' writes no notice into a feed');
	}
}

// A page that holds one feed's page twice (two regions showing the same
// widget page) announced that feed twice; the links go once before the
// head's end only, not before a "</head>" a script or a sample further down
// writes.
function test_feed_alternate_links_once_each()
{
	$html = pg_feed_alternate_links_html(array(
		array('sort' => 1, 'output_title' => 'h - Widget', 'output_url' => '/blog-widget?rss=true'),
		array('sort' => 0, 'output_title' => 'h - Blog', 'output_url' => '/blog?rss=true'),
		array('sort' => 1, 'output_title' => 'h - Widget', 'output_url' => '/blog-widget?rss=true'),
	));
	pg_assert_same(2, substr_count($html, '<link rel="alternate"'), 'each address once');
	pg_assert_true(strpos($html, '/blog?rss=true') < strpos($html, '/blog-widget?rss=true'), 'the page\'s own feed first');
	pg_assert_same('', pg_feed_alternate_links_html(array()), 'no feed, no link');

	$source = (string) pg_test_read_source(dirname(__DIR__) . '/pinegrap/get_page_content.php');
	pg_assert_true(
		(bool) preg_match('~pg_regex_replacement\(pg_feed_alternate_links_html\(\$rss_feeds\)\) \. \'</head>\', \$content, 1\)~', $source),
		'spliced once, before the head\'s end'
	);
}

// RSS asks for a title or a description. An item without a title leaves the
// element out beside a description, else it takes the page's name; no
// sentence for the site's owner reaches a reader.
function test_form_feed_item_without_a_title()
{
	$item = array('title' => '', 'page_title' => 'Notes & more', 'link' => 'https://example.com/a', 'guid' => '', 'description' => 'Text',
		'pubDate' => '', 'categories' => '', 'enclosure' => '');

	pg_assert_true(strpos(pg_sw_feed_item_xml($item, false), '<title>') === false, 'left out beside a description');
	pg_assert_contains('<title>Notes &amp; more</title>', pg_sw_feed_item_xml(array('description' => ' ') + $item, false), 'nothing else to show');
	pg_assert_contains('<title>Notes &amp; more</title>', pg_sw_feed_item_xml($item, true), 'a teaser prints no description');
	pg_assert_contains('<title>A &lt; B</title>', pg_sw_feed_item_xml(array('title' => 'A < B') + $item, false), 'its own title');

	foreach (array('/get_page.php', '/includes/fn/widgets.php') as $file) {
		$source = pg_test_read_source(PG_FUNCTIONS_DIR . $file);
		foreach (array('There is not an RSS', 'There is not a Calendar Event View Page') as $sentence) {
			pg_assert_true(strpos($source, $sentence) === false, $file . ': ' . $sentence);
		}
	}
}

// The first names of a feed's records, one query for all: the oldest row of
// each. Without a record or the table nothing is asked.
function test_form_feed_guid_reads_the_first_names_once()
{
	$run = pg_test_php_run(<<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
$GLOBALS['asked'] = array();
function pg_schema_has($table, $column = null) { return true; }
function db_items($sql) {
	$GLOBALS['asked'][] = trim(preg_replace('/\s+/', ' ', $sql));
	return array(array('form_id' => '5', 'address_name' => 'second'), array('form_id' => '7', 'address_name' => 'only'), array('form_id' => '5', 'address_name' => 'first'));
}
require $pg_dir . '/includes/fn/record_old_address.php';
echo json_encode(array('none' => pg_record_first_address_names(array('', 0)), 'names' => pg_record_first_address_names(array('5', '7', '9')), 'asked' => $GLOBALS['asked']));
PHP
	);
	if ($run === null) {
		return;
	}
	pg_assert_same(array(), $run['none'] ?? $run);
	pg_assert_same(array(5 => 'first', 7 => 'only'), $run['names']);
	pg_assert_same(1, count($run['asked']), 'one query for the feed');
	pg_assert_contains('kept.form_id IN (5,7,9)', $run['asked'][0]);
	pg_assert_contains('live.id != kept.form_id AND live.complete = 1', $run['asked'][0], 'not a name another record has now');
	pg_assert_contains('later.form_id != kept.form_id AND later.id > kept.id', $run['asked'][0], 'nor one another record had later');

	$widgets = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/widgets.php');
	pg_assert_contains('$detail_pretty ? pg_record_first_address_names(', $widgets, 'the designed list\'s feed');
	pg_assert_contains('pg_record_first_address_names(array_column($submitted_forms, \'id\'))', pg_test_read_source(PG_FUNCTIONS_DIR . '/get_page.php'), 'the classic list\'s feed');
}
