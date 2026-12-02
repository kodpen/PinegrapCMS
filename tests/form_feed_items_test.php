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
 * (pg_sw_feed_pictures_xml()): the first as the enclosure, each as Media RSS.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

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

// Both form feeds read every media field through the same helpers.
function test_feed_pictures_in_both_form_feeds()
{
	$designed = (string) file_get_contents(dirname(__DIR__) . '/pinegrap/includes/fn/widgets.php');
	$classic = (string) file_get_contents(dirname(__DIR__) . '/pinegrap/get_page.php');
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
	pg_assert_true(pg_feed_not_modified('', 'Tue, 01 Dec 2026 10:00:00 GMT', $etag, $lm), 'not modified since');
	pg_assert_true(!pg_feed_not_modified('', 'Mon, 30 Nov 2026 10:00:00 GMT', $etag, $lm), 'modified since');
	pg_assert_true(!pg_feed_not_modified('', 'Tue, 01 Dec 2026 10:00:00 GMT', $etag, 0), 'a feed without a date');
	pg_assert_true(!pg_feed_not_modified('', '', $etag, $lm), 'nothing sent');
}
