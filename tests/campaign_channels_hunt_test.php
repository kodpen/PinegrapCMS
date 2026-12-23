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

function test_campaign_channels_tags_are_read_before_the_visit_is_found()
{
	$seo = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/seo.php');
	$body = substr($seo, (int) strpos($seo, 'function init_tracking()'));

	pg_assert_true(strpos($body, "\$_SESSION['software']['utm_source'] = trim(") < strpos($body, 'pg_visitor_same_visit_query('), 'read first');
}
