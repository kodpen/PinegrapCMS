<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the feeds the Site keeper follows
 * (includes/workspace/site_keeper_feed.php): RSS, RDF and Atom entries with
 * their title, address, time and short text, a feed cut at the read limit,
 * and what a hostile feed cannot do.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_feed.php');

function test_site_keeper_feed_rss_entries()
{
	$entries = ws_keeper_feed_entries('<?xml version="1.0"?><rss version="2.0"><channel><title>The paper</title><link>https://paper.example/</link>
		<lastBuildDate>Mon, 28 Dec 2026 10:00:00 GMT</lastBuildDate>
		<item><title>Ferries &amp; bridges</title><link>https://paper.example/ferries</link><guid isPermaLink="false">n-1</guid>
			<pubDate>Mon, 28 Dec 2026 09:30:00 +0000</pubDate><description>&lt;p&gt;The &lt;b&gt;new&lt;/b&gt; ferry sails.&lt;/p&gt;</description></item>
		<item><media:title>Not this</media:title><title><![CDATA[Tea <i>week</i>]]></title><link>https://paper.example/tea</link><description><![CDATA[<script>x()</script><p>Tea &amp; cake</p>]]></description></item>
		</channel></rss>');

	pg_assert_same(2, count($entries), 'the channel itself is no entry');
	pg_assert_same(array('id' => 'n-1', 'title' => 'Ferries & bridges', 'url' => 'https://paper.example/ferries', 'at' => gmmktime(9, 30, 0, 12, 28, 2026), 'text' => 'The new ferry sails.'), $entries[0]);
	pg_assert_same('Tea week', $entries[1]['title']);
	pg_assert_same('Tea & cake', $entries[1]['text'], 'a script is no text');
	pg_assert_same('https://paper.example/tea', $entries[1]['id'], 'its address where it has no id');
	pg_assert_same(0, $entries[1]['at'], 'no time given is none');
}

function test_site_keeper_feed_atom_and_rdf()
{
	$atom = ws_keeper_feed_entries('<feed xmlns="http://www.w3.org/2005/Atom"><title>Notes</title><entry>
		<source><title>Another paper</title><id>other</id></source>
		<title type="html">Snow &amp;amp; ice</title><link rel="edit" href="https://notes.example/edit/1"/><link href="https://notes.example/snow?a=1&amp;b=2" rel="alternate"/>
		<id>tag:notes.example,2026:1</id><updated>2026-12-28T11:00:00Z</updated><published>2026-12-28T10:00:00Z</published><summary>Roads are closed.</summary></entry></feed>');

	pg_assert_same(array(array('id' => 'tag:notes.example,2026:1', 'title' => 'Snow & ice', 'url' => 'https://notes.example/snow?a=1&b=2', 'at' => gmmktime(10, 0, 0, 12, 28, 2026), 'text' => 'Roads are closed.')), $atom);

	$rdf = ws_keeper_feed_entries('<rdf:RDF><channel><title>x</title></channel><item rdf:about="u"><title>Old form</title><link>http://old.example/1</link><dc:date>2026-12-28T08:00:00+01:00</dc:date></item></rdf:RDF>');
	pg_assert_same('Old form', $rdf[0]['title']);
	pg_assert_same(gmmktime(7, 0, 0, 12, 28, 2026), $rdf[0]['at']);
}

function test_site_keeper_feed_is_told_from_a_page()
{
	pg_assert_same(null, ws_keeper_feed_entries("Harbour news\nThe <item> tag is explained here"), 'a page\'s text is no feed');
	pg_assert_same(null, ws_keeper_feed_entries('<?xml version="1.0"?><urlset><url/></urlset>'));
	pg_assert_same(array(), ws_keeper_feed_entries('<rss><channel><title>Empty</title></channel></rss>'), 'a feed with no entry is a feed');
}

function test_site_keeper_feed_cut_and_hostile()
{
	$cut = ws_keeper_feed_entries('<rss><channel><item><title>Whole one</title><guid>1</guid></item><item><title>Half of');
	pg_assert_same(array('Whole one'), array_column($cut, 'title'), 'a feed cut at the read limit gives its whole entries');

	$bomb = ws_keeper_feed_entries('<!DOCTYPE r [<!ENTITY f SYSTEM "file:///etc/passwd"><!ENTITY a "&a;&a;">]><rss><item><title>See &f; and &a;</title><link>javascript:alert(1)</link><pubDate>tomorrow</pubDate></item></rss>');
	pg_assert_same('See &f; and &a;', $bomb[0]['title'], 'an entity of the feed itself is never opened');
	pg_assert_same('', $bomb[0]['url'], 'only a web address is one');
	pg_assert_same(0, $bomb[0]['at'], 'a time that is counted from today is none');

	$many = ws_keeper_feed_entries('<rss>' . str_repeat('<item><title>One</title></item>', 300) . '</rss>');
	pg_assert_same(WS_KEEPER_FEED_ENTRIES, count($many));

	$long = ws_keeper_feed_entries('<rss><item><title>' . str_repeat('ş', 900) . '</title><description>' . str_repeat('ğ ', 2000) . '</description></item></rss>');
	pg_assert_true(mb_strlen($long[0]['title']) <= WS_KEEPER_FEED_TITLE);
	pg_assert_true(mb_strlen($long[0]['text']) <= WS_KEEPER_FEED_TEXT);
}

function test_site_keeper_feed_in_its_own_charset()
{
	$body = mb_convert_encoding('<?xml version="1.0" encoding="ISO-8859-9"?><rss><item><title>Çığ düştü, yol kapalı</title></item></rss>', 'Windows-1254', 'UTF-8');

	pg_assert_same('Çığ düştü, yol kapalı', ws_keeper_feed_entries(ws_assist_outside_page_text($body, 'application/rss+xml'))[0]['title'], 'the charset the feed\'s own first line names');
}
