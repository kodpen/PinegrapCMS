<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Google Search Console rules that need no database
 * (includes/fn/search_console.php): the stored setup, which property is this
 * site, the page filter of a domain property, the verification code, the days
 * a download asks for and how Google's rows are kept.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/search_console.php');

function test_gsc_settings_parse_fills_and_types_every_key()
{
	$empty = pg_gsc_settings_parse('');

	pg_assert_same(0, $empty['connection_id'], 'no account');
	pg_assert_same('', $empty['property'], 'no property');
	pg_assert_same('', $empty['synced_to'], 'nothing read');

	$stored = pg_gsc_settings_parse(json_encode(array(
		'connection_id' => '7',
		'property'      => 'sc-domain:example.com',
		'synced_to'     => '2026-10-10',
		'synced_at'     => '1760000000',
		'unknown'       => 'x',
		'permission'    => array('owner'),
	)));

	pg_assert_same(7, $stored['connection_id'], 'id as a number');
	pg_assert_same('sc-domain:example.com', $stored['property'], 'property');
	pg_assert_same('2026-10-10', $stored['synced_to'], 'last day read');
	pg_assert_same(1760000000, $stored['synced_at'], 'time as a number');
	pg_assert_same('', $stored['permission'], 'a list where a word belongs is dropped');
	pg_assert_false(isset($stored['unknown']), 'unknown keys are not carried');

	pg_assert_same('', pg_gsc_settings_parse('{"synced_to":"yesterday"}')['synced_to'], 'a day that is not a date');
	pg_assert_same(0, pg_gsc_settings_parse('not json')['connection_id'], 'not JSON');
}

function test_gsc_permission_reads_both_spellings()
{
	pg_assert_same('owner', pg_gsc_permission('siteOwner'), 'API spelling');
	pg_assert_same('owner', pg_gsc_permission('SITE_OWNER'), 'discovery spelling');
	pg_assert_same('full', pg_gsc_permission('siteFullUser'), 'full');
	pg_assert_same('restricted', pg_gsc_permission('siteRestrictedUser'), 'restricted');
	pg_assert_same('unverified', pg_gsc_permission('siteUnverifiedUser'), 'unverified');
	pg_assert_same('', pg_gsc_permission('admin'), 'unknown');
}

function test_gsc_property_pick_prefers_the_exact_prefix_then_the_closest_domain()
{
	$site = 'https://shop.example.com/';

	$entries = array(
		array('siteUrl' => 'sc-domain:example.com', 'permissionLevel' => 'siteOwner'),
		array('siteUrl' => 'sc-domain:shop.example.com', 'permissionLevel' => 'siteRestrictedUser'),
		array('siteUrl' => 'https://other.example.com/', 'permissionLevel' => 'siteOwner'),
	);

	pg_assert_same(
		array('property' => 'sc-domain:shop.example.com', 'permission' => 'restricted', 'match' => 'domain'),
		pg_gsc_property_pick($entries, $site),
		'the closest domain wins over a parent domain');

	$entries[] = array('siteUrl' => 'HTTPS://Shop.Example.com', 'permissionLevel' => 'siteFullUser');

	pg_assert_same(
		array('property' => 'HTTPS://Shop.Example.com', 'permission' => 'full', 'match' => 'prefix'),
		pg_gsc_property_pick($entries, $site),
		'a prefix property for this address wins, however it is spelled');

	pg_assert_same(null, pg_gsc_property_pick(array(
		array('siteUrl' => 'https://shop.example.com/', 'permissionLevel' => 'siteUnverifiedUser'),
	), $site), 'an unverified property is no use');

	pg_assert_same(null, pg_gsc_property_pick(array(
		array('siteUrl' => 'http://shop.example.com/', 'permissionLevel' => 'siteOwner'),
		array('siteUrl' => 'https://shop.example.com/blog/', 'permissionLevel' => 'siteOwner'),
		array('siteUrl' => 'sc-domain:com', 'permissionLevel' => 'siteOwner'),
	), $site), 'another scheme, a deeper path and a bare top-level domain do not match');

	$pick = pg_gsc_property_pick(array(
		array('siteUrl' => 'https://shop.example.com/', 'permissionLevel' => 'siteRestrictedUser'),
		array('siteUrl' => 'https://shop.example.com', 'permissionLevel' => 'siteOwner'),
	), $site);

	pg_assert_same('owner', $pick['permission'], 'within a kind of match the higher permission wins');

	pg_assert_same(null, pg_gsc_property_pick('nope', $site), 'not a list');
	pg_assert_same(null, pg_gsc_property_pick($entries, 'not an address'), 'not an address');
}

function test_gsc_prefix_key_compares_spellings()
{
	pg_assert_same('https://example.com/', pg_gsc_prefix_key('HTTPS://Example.COM'), 'case and the closing slash');
	pg_assert_same('https://example.com/shop/', pg_gsc_prefix_key('https://example.com/shop'), 'a path');
	pg_assert_same('http://example.com:8080/', pg_gsc_prefix_key('http://example.com:8080/'), 'a port');
	pg_assert_same('', pg_gsc_prefix_key('sc-domain:example.com'), 'a domain property');
	pg_assert_same('', pg_gsc_prefix_key('ftp://example.com/'), 'another scheme');
}

function test_gsc_page_filter_only_for_domain_properties()
{
	pg_assert_same('', pg_gsc_page_filter('https://example.com/', 'https://example.com/'), 'a prefix property needs none');
	pg_assert_same('^https?://shop\.example\.com/', pg_gsc_page_filter('sc-domain:example.com', 'https://Shop.example.com/'), 'host');
	pg_assert_same('^https?://example\.com/tr/', pg_gsc_page_filter('sc-domain:example.com', 'https://example.com/tr/'), 'host and path');
}

function test_gsc_meta_content_takes_the_tag_or_the_code()
{
	$code = 'abcDEF0123_-xyz';

	pg_assert_same($code, pg_gsc_meta_content('<meta name="google-site-verification" content="' . $code . '" />'), 'the tag');
	pg_assert_same($code, pg_gsc_meta_content("<meta content='" . $code . "' name='google-site-verification'>"), 'single quotes');
	pg_assert_same($code, pg_gsc_meta_content('  ' . $code . ' '), 'the code alone');
	pg_assert_same('', pg_gsc_meta_content('<meta content="a&quot;><script>">'), 'markup in the code');
	pg_assert_same('', pg_gsc_meta_content('short'), 'too short');
	pg_assert_same('', pg_gsc_meta_content(''), 'nothing');
}

function test_gsc_sync_range_rereads_the_last_days()
{
	pg_assert_same(array('from' => '2026-07-08', 'to' => '2026-10-12'), pg_gsc_sync_range('2026-10-13', ''), 'first time: the whole window');
	pg_assert_same(array('from' => '2026-10-07', 'to' => '2026-10-12'), pg_gsc_sync_range('2026-10-13', '2026-10-10'), 'three days before the last day read');
	pg_assert_same(array('from' => '2026-07-08', 'to' => '2026-10-12'), pg_gsc_sync_range('2026-10-13', '2025-01-01'), 'never older than the window');
	pg_assert_same(array('from' => '2026-10-12', 'to' => '2026-10-12'), pg_gsc_sync_range('2026-10-13', '2026-10-20'), 'a last day in the future');
	pg_assert_same(array('from' => '2026-10-06', 'to' => '2026-10-12'), pg_gsc_sync_range('2026-10-13', '', 7), 'a shorter window');
}

// A backup carries the last day read but not the rows (the table is dumped
// empty), so an empty table starts again from the whole window.
function test_gsc_resume_day_starts_over_on_an_empty_table()
{
	pg_assert_same('2026-10-10', pg_gsc_resume_day('2026-10-10', true), 'rows: continue');
	pg_assert_same('', pg_gsc_resume_day('2026-10-10', false), 'restored, no rows: the whole window');
	pg_assert_same('', pg_gsc_resume_day('', false), 'never read');
	pg_assert_same(array('from' => '2026-07-08', 'to' => '2026-10-12'), pg_gsc_sync_range('2026-10-13', pg_gsc_resume_day('2026-10-12', false)), 'the window after a restore');
}

function test_gsc_period_and_the_one_before()
{
	pg_assert_same(array(
		'from'          => '2026-09-13',
		'to'            => '2026-10-10',
		'previous_from' => '2026-08-16',
		'previous_to'   => '2026-09-12',
	), pg_gsc_period('2026-10-10', 28), '28 days');

	pg_assert_same(array(
		'from'          => '2026-10-10',
		'to'            => '2026-10-10',
		'previous_from' => '2026-10-09',
		'previous_to'   => '2026-10-09',
	), pg_gsc_period('2026-10-10', 0), 'at least one day');
}

function test_gsc_rows_from_api_keep_the_level()
{
	$rows = array(
		array('keys' => array('2026-10-10', 'pinegrap cms'), 'clicks' => 3, 'impressions' => 40, 'ctr' => 0.075, 'position' => 4.567),
		array('keys' => array('2026-10-10', ''), 'clicks' => 1, 'impressions' => 1, 'position' => 1),
		array('keys' => array('not a day', 'x'), 'clicks' => 1),
		'nope',
	);

	pg_assert_same(array(array(
		'day'         => '2026-10-10',
		'kind'        => 'query',
		'page'        => '',
		'query'       => 'pinegrap cms',
		'clicks'      => 3,
		'impressions' => 40,
		'position'    => 4.57,
	)), pg_gsc_rows_from_api('query', $rows), 'a query row; an empty key and a bad day are dropped');

	$site = pg_gsc_rows_from_api('site', array(array('keys' => array('2026-10-10'), 'clicks' => 5, 'impressions' => 90, 'position' => 7.2)));

	pg_assert_same(1, count($site), 'the day total');
	pg_assert_same('', $site[0]['page'], 'no page');
	pg_assert_same(5, $site[0]['clicks'], 'clicks');

	$page = pg_gsc_rows_from_api('page', array(array('keys' => array('2026-10-10', 'https://example.com/a'), 'clicks' => -2)));

	pg_assert_same('https://example.com/a', $page[0]['page'], 'page');
	pg_assert_same(0, $page[0]['clicks'], 'never below zero');
	pg_assert_same(array(), pg_gsc_rows_from_api('page', 'nope'), 'not a list');
}

function test_gsc_row_key_tells_levels_and_rows_apart()
{
	pg_assert_same(40, strlen(pg_gsc_row_key('site', '', '')), 'hex sha1');
	pg_assert_true(pg_gsc_row_key('page', 'a', '') !== pg_gsc_row_key('query', '', 'a'), 'the same text at two levels');
	pg_assert_true(pg_gsc_row_key('query', '', "a\nb") !== pg_gsc_row_key('query', "a", 'b'), 'the separator is part of the key');
	pg_assert_same(pg_gsc_row_key('query', '', 'x'), pg_gsc_row_key('query', '', 'x'), 'stable');
}

function test_gsc_figures_helpers()
{
	pg_assert_same(0.25, pg_gsc_ctr(1, 4), 'click rate');
	pg_assert_same(0.0, pg_gsc_ctr(3, 0), 'no impressions');

	pg_assert_same(0.5, pg_gsc_change(150, 100), 'up by half');
	pg_assert_same(-0.25, pg_gsc_change(75, 100), 'down by a quarter');
	pg_assert_same(null, pg_gsc_change(10, 0), 'nothing to compare with');

}

function test_gsc_position_change_in_places()
{
	pg_assert_same(null, pg_gsc_position_change(5.0, 0.0), 'no position before');
	pg_assert_same(null, pg_gsc_position_change(0.0, 5.0), 'no position now');
	pg_assert_same(null, pg_gsc_position_change(5.0, null), 'not compared');

	$better = pg_gsc_position_change(11.7, 12.2);
	pg_assert_same('up', $better['direction'], 'a smaller position is a higher rank');
	pg_assert_same(0.5, $better['places'], 'in places, not in percent');
	pg_assert_same(true, $better['good'], 'a higher rank is good');
	pg_assert_true(strpos($better['text'], 'up') === 0, 'worded as up N places');

	$worse = pg_gsc_position_change(11.1, 9.9);
	pg_assert_same('down', $worse['direction'], 'a larger position is a lower rank');
	pg_assert_same(1.2, $worse['places'], 'the places are never negative');
	pg_assert_same(false, $worse['good'], 'a lower rank is bad');
	pg_assert_true(strpos($worse['text'], 'down') === 0, 'worded as down N places');

	$same = pg_gsc_position_change(4.02, 4.0);
	pg_assert_same('same', $same['direction'], 'rounds to one decimal');
	pg_assert_same(null, $same['good'], 'no change is neither good nor bad');
}

// The change is read between the positions as the tiles show them, to one
// decimal: 7.06 and 7.14 both read 7.1, so no change; 7.04 reads 7.0 and
// 7.06 reads 7.1, so up 0.1 places.
function test_gsc_position_change_between_shown_positions()
{
	$same = pg_gsc_position_change(7.06, 7.14);
	pg_assert_same('same', $same['direction'], 'both read 7.1');

	$up = pg_gsc_position_change(7.04, 7.06);
	pg_assert_same('up', $up['direction'], '7.1 to 7.0 is a higher rank');
	pg_assert_same(0.1, $up['places'], 'one tenth of a place');
}

function test_gsc_page_label()
{
	pg_assert_same('/blog/post?x=1', pg_gsc_page_label('https://example.com/blog/post?x=1', 'https://example.com/'), 'a page of this site');
	pg_assert_same('/post', pg_gsc_page_label('https://example.com/tr/post', 'https://example.com/tr/'), 'under the site path');
	pg_assert_same('/', pg_gsc_page_label('https://example.com', 'https://example.com/'), 'the home page');
	pg_assert_same('shop.example.com/a', pg_gsc_page_label('https://shop.example.com/a', 'https://example.com/'), 'another host of the domain');
}

// The page cache is made old only when the request ends
// (pg_page_cache_mark_dirty()), but Google reads the home page for the meta
// tag inside the same request: a cached home page without the new code would
// fail the first verification, so the link raises the cache generation itself
// between writing the code and asking Google to look.
function test_gsc_link_makes_cached_pages_old_before_google_reads_the_tag()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/search_console.php');
	$start = strpos($source, 'function pg_gsc_link(');
	$body = substr($source, $start, strpos($source, "\nfunction ", $start + 1) - $start);

	$write = strpos($body, 'UPDATE config SET google_site_verification');
	$bump = strpos($body, 'pg_page_cache_bump()');
	$verify = strpos($body, 'siteVerification/v1/webResource');

	pg_assert_true($write !== false, 'the code is written');
	pg_assert_true($bump !== false, 'the page cache is made old');
	pg_assert_true(($bump > $write) && ($bump < $verify), 'after the code is written, before Google is asked to verify');
}

function test_gsc_comparable_needs_the_whole_period_before()
{
	pg_assert_true(pg_gsc_comparable('2026-04-01', '2026-07-14'), 'read long before the period');
	pg_assert_true(pg_gsc_comparable('2026-07-14', '2026-07-14'), 'read from its first day');
	pg_assert_true(!pg_gsc_comparable('2026-07-24', '2026-07-14'), 'its first ten days never read');
	pg_assert_true(!pg_gsc_comparable('', '2026-07-14'), 'nothing read');
	pg_assert_true(!pg_gsc_comparable('2026-04-01', ''), 'no period');
}

// Google publishes a day two or three days late, sometimes later. The day the
// download has reached is the last one Google gave figures for, not the last
// one asked for: otherwise a day published after the three-day re-read is
// never downloaded and counts as zero in every report.
function test_gsc_synced_day_is_the_last_day_with_figures()
{
	$rows = pg_gsc_rows_from_api('site', array(
		array('keys' => array('2026-10-08'), 'clicks' => 4, 'impressions' => 50),
		array('keys' => array('2026-10-09'), 'clicks' => 2, 'impressions' => 40),
	));

	pg_assert_same('2026-10-09', pg_gsc_synced_day($rows, '2026-10-05'), 'the last day Google gave');
	pg_assert_same('2026-10-09', pg_gsc_synced_day(array_reverse($rows), ''), 'in any order');
	pg_assert_same('2026-10-05', pg_gsc_synced_day(array(), '2026-10-05'), 'no figures yet: where it was');
	pg_assert_same('', pg_gsc_synced_day(array(), ''), 'never any figures');
	pg_assert_same('2026-10-09', pg_gsc_synced_day($rows, '2026-10-12'), 'an older run that wrote the day asked for');
	pg_assert_same(
		array('from' => '2026-10-06', 'to' => '2026-10-12'),
		pg_gsc_sync_range('2026-10-13', pg_gsc_synced_day($rows, '2026-10-05')),
		'the next run reads the days Google had not published yet');
}

// The screen's 90-day period ends on the last day with figures, which Google
// publishes two or three days late. The first download must reach back to
// that period's first day, or its first days count as zero for three months
// after linking (and after a restore).
function test_gsc_first_window_covers_the_90_day_period_despite_the_delay()
{
	$today = '2026-10-13';
	$range = pg_gsc_sync_range($today, '');

	// Google a week late: the latest day with figures is a week ago.
	$period = pg_gsc_period(date('Y-m-d', strtotime($today . ' 12:00:00') - (7 * 86400)), 90);

	pg_assert_true($range['from'] <= $period['from'], 'the first download reaches the first day of the 90-day period');
	pg_assert_same('2026-10-12', $range['to'], 'up to yesterday');
}

// seo_search_daily compares text with utf8mb4_unicode_ci, which takes "ödev"
// and "odev", "ılık" and "ilik", "/Page" and "/page" for the same word. Google
// counts them apart, so the top lists group by the row's own key, which keeps
// every spelling Google gave apart, never by the text column.
function test_gsc_top_lists_keep_every_spelling_apart()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/search_console.php');
	$start = strpos($source, 'function pg_gsc_top(');
	$body = substr($source, $start);

	pg_assert_true(strpos($body, 'GROUP BY row_key') !== false, 'grouped by the row key');
	pg_assert_true(strpos($body, 'GROUP BY " . $column') === false, 'not by the folded text');
	pg_assert_same(true, pg_gsc_row_key('query', '', 'ödev') !== pg_gsc_row_key('query', '', 'odev'), 'the keys tell the spellings apart');
	pg_assert_same(true, pg_gsc_row_key('page', 'https://example.com/Page', '') !== pg_gsc_row_key('page', 'https://example.com/page', ''), 'and the cases of an address');
}

// Two searches with the same clicks and impressions came back in whatever
// order MySQL read them, so the dashboard card's top three and the Search
// Console screen's first rows could name different searches for the same
// days; the row key settles every tie.
function test_gsc_top_lists_settle_ties()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/search_console.php');
	$start = strpos($source, 'function pg_gsc_top(');
	$body = substr($source, $start, 2000);

	pg_assert_true(strpos($body, 'ORDER BY clicks DESC, impressions DESC, name ASC, row_key ASC') !== false, 'ties ordered by name, then the row key');
}
