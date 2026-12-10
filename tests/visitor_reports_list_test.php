<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the saved visitor reports list (view_visitor_reports.php) and
 * its helpers in includes/fn/visitor_reports_list.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/visitor_reports_list.php');

// The Website Analytics button opens only an http(s) address, as the
// Visitors menu's link does: a value kept from before the setting was
// checked (no scheme, javascript:) gives no button.
function test_visitor_reports_stats_link_needs_http()
{
	pg_assert_same('', pg_visitor_reports_stats_link(''), 'empty');
	pg_assert_same('', pg_visitor_reports_stats_link('analytics.example.com'), 'no scheme');
	pg_assert_same('', pg_visitor_reports_stats_link('javascript:alert(1)'), 'javascript');
	pg_assert_same('', pg_visitor_reports_stats_link(null), 'null');
	pg_assert_true(pg_visitor_reports_stats_link('https://analytics.example.com/?a=1&b=2') !== '', 'https');
	pg_assert_true(pg_visitor_reports_stats_link('HTTP://analytics.example.com') !== '', 'http, any case');
}

// The button wears the toolbar's ghost look and opens in a new tab without
// handing the panel to the other site.
function test_visitor_reports_stats_link_markup()
{
	$html = pg_visitor_reports_stats_link('https://analytics.example.com/?a=1&b="2"');

	pg_assert_true(strpos($html, 'class="pg-button pg-button-ghost"') !== false, 'ghost button');
	pg_assert_true(strpos($html, 'href="https://analytics.example.com/?a=1&amp;b=&quot;2&quot;"') !== false, 'escaped address');
	pg_assert_true(strpos($html, 'target="_blank"') !== false, 'new tab');
	pg_assert_true(strpos($html, 'rel="noopener noreferrer"') !== false, 'noopener');
	pg_assert_true(strpos($html, 'btn-text') === false, 'no old button class');
}

// The screen takes the button from the helper, not from a link of its own.
function test_visitor_reports_screen_uses_stats_link()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_visitor_reports.php');

	pg_assert_true(strpos($source, 'pg_visitor_reports_stats_link(') !== false, 'helper called');
	pg_assert_true(strpos($source, 'btn-text') === false, 'old link gone');
}
