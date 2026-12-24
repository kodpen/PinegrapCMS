<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for one campaign read through several doors: two people behind one
 * address keep a visit and a campaign each, a HEAD request is no visit, a
 * short link to an address of the site takes the e-mail's tracking code
 * along and is asked again after its address changed, and the screens say
 * what a figure counts.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_VISITORS_SCREEN')) {
	define('PG_VISITORS_SCREEN', true);
}

if (!defined('PG_DASHBOARD_V2')) {
	define('PG_DASHBOARD_V2', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/short_link_redirects.php');
require_once(PG_FUNCTIONS_DIR . '/includes/visitors/conversions.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/lead_touch.php');
require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/personal.php');
require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards/goals.php');

function test_campaign_channels_tagged_visit_joins_only_its_own_campaign()
{
	$plain = pg_visitor_same_visit_query('192.0.2.7', 1000, 'poster', '');

	pg_assert_false(strpos($plain[0], 'utm_') !== false, 'no tags: the address and the codes, as before');
	pg_assert_same(array('192.0.2.7', '1000', 'poster', ''), $plain[1]);

	$tagged = pg_visitor_same_visit_query('192.0.2.7', 1000, '', '', array('utm_source' => 'newsletter', 'utm_medium' => 'email', 'utm_campaign' => str_repeat('ç', 120)));

	foreach (array('utm_source', 'utm_medium', 'utm_campaign') as $tag) {
		pg_assert_contains('(' . $tag . ' = ?)', $tagged[0], $tag);
	}

	pg_assert_same(array('192.0.2.7', '1000', '', '', 'newsletter', 'email', str_repeat('ç', 100)), $tagged[1], 'cut as the column keeps it');
	pg_assert_same(substr_count($tagged[0], '?'), count($tagged[1]), 'a value for each placeholder');

	$source_only = pg_visitor_same_visit_query('192.0.2.7', 1000, '', '', array('utm_source' => 'fediverse'));
	pg_assert_same(array('fediverse', '', ''), array_slice($source_only[1], 4), 'a tag left out is stored empty');
}

// The tags have to be read before the visit is looked for.
function test_campaign_channels_tags_are_read_before_the_visit_is_found()
{
	$seo = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/seo.php');
	$body = substr($seo, (int) strpos($seo, 'function init_tracking()'));

	pg_assert_true(strpos($body, "\$_SESSION['software']['utm_source'] = trim(") < strpos($body, 'pg_visitor_same_visit_query('), 'read first');
}

function test_campaign_channels_head_request_is_no_visit()
{
	pg_assert_true(pg_request_is_head(array('REQUEST_METHOD' => 'HEAD')));
	pg_assert_true(pg_request_is_head(array('REQUEST_METHOD' => 'head')));
	pg_assert_false(pg_request_is_head(array('REQUEST_METHOD' => 'GET')));
	pg_assert_false(pg_request_is_head(array()), 'the command line');

	$seo = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/seo.php');

	foreach (array('function init_tracking()', 'function update_visitor_page_data(') as $name) {
		pg_assert_contains('pg_request_is_head($_SERVER)', substr($seo, (int) strpos($seo, $name), 900), $name);
	}
}

function test_campaign_channels_short_link_takes_the_code_along_on_this_site()
{
	$code = 'Open day_23/12/2026_09:00_AM';
	$query = 't=Open%20day_23%2F12%2F2026_09%3A00_AM';

	pg_assert_same($query, pg_short_link_carried_query('/open-day', $code, 'example.com'), 'a path');
	pg_assert_same($query, pg_short_link_carried_query('open-day', $code, 'example.com'), 'below the site');
	pg_assert_same($query, pg_short_link_carried_query('https://www.Example.com/open-day', $code, 'example.com'), 'the full address');
	pg_assert_same($query, pg_short_link_carried_query('http://example.com:8000/open-day', $code, 'example.com:8000'), 'a site on a port');
	pg_assert_same('', pg_short_link_carried_query('https://tickets.example.net/x', $code, 'example.com'), 'another site is told nothing');
	pg_assert_same('', pg_short_link_carried_query('/open-day', '', 'example.com'), 'no code');
	pg_assert_same('', pg_short_link_carried_query('/open-day', array('x'), 'example.com'), 'a list is no code');

	$link = array('destination_type' => 'url', 'name' => 'od', 'url' => '/open-day?utm_source=post#form');
	pg_assert_same('https://example.com/open-day?utm_source=post&t=mail', pg_strip_test_fragment(pg_short_link_location($link, array(), pg_short_link_carried_query($link['url'], 'mail', 'example.com'), 'https://example.com')), 'after the tags of the address');
}

function pg_strip_test_fragment($url)
{
	pg_assert_same('#form', (string) strstr($url, '#'), 'the fragment stays last');

	return substr($url, 0, (int) strpos($url, '#'));
}

// A corrected address reaches the people who opened the link before.
function test_campaign_channels_corrected_link_is_asked_again()
{
	$router = (string) file_get_contents(PG_FUNCTIONS_DIR . '/router.php');
	$router = substr($router, (int) strpos($router, 'function router_short_link_answer('));
	$send = strpos($router, "header('Location: ' . \$location, true, \$code)");

	pg_assert_true($send !== false);
	pg_assert_contains("header('Cache-Control: private, no-cache')", substr($router, (int) $send - 300, 300));
	pg_assert_contains('pg_short_link_carried_query(', substr($router, 0, (int) $send));
}

function test_campaign_channels_forms_tile_says_it_counts_visits()
{
	$tiles = pg_visitors_conversions_tiles(array('forms_submitted' => 4), null, false);

	pg_assert_same(lang('Visits in which a form was sent'), $tiles[0]['note']);
}

function test_campaign_channels_page_goal_says_it_counts_views()
{
	pg_assert_same('Only for open-day, in page views', pg_dashboard_v2_goal_only_text('visits', 'open-day'));
	pg_assert_same('Only for open-day', pg_dashboard_v2_goal_only_text('forms', 'open-day'));
}

// Visitors reads "OpenDay" and "openday" as one campaign; the Lead sources
// report listed them apart.
function test_campaign_channels_lead_sources_reads_a_campaign_in_any_case()
{
	$lead = array('kind' => PG_LEAD_JOURNEY_LEAD, 'channel' => 'email', 'landing_page' => 'open-day', 'converted' => false, 'revenue' => 0, 'gone' => false);
	$groups = pg_lead_sources_group(array(array('campaign' => 'OpenDay') + $lead, array('campaign' => 'openday') + $lead, array('campaign' => '') + $lead), 'campaign');

	pg_assert_same(array('OpenDay', ''), array_column($groups, 'key'), 'the first spelling is kept');
	pg_assert_same(array(2, 1), array_column($groups, 'leads'));
}
