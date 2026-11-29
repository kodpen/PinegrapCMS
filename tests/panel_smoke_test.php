<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the panel smoke check's pure parts (tools/panel_smoke.php): which
 * addresses of the main menu's HTML are opened, and which answers count as a
 * failure.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(dirname(PG_FUNCTIONS_DIR) . '/tools/panel_smoke.php');

// A dashboard in the shape output_header() draws: the bar's links, the main
// menu with its rows and panel entries, and a link after the menu.
function panel_smoke_test_page()
{
	return '<html><body>'
		. '<nav id="header"><a href="/pinegrap/settings.php">Settings</a><a href="/pinegrap/logout.php">Log Out</a></nav>'
		. '<nav id="menu" class="z-1" style="position:sticky">'
		. '<div class="pg-menu-main">'
		. '<a id="menu_item_0" class="list-group-item" title="Dashboard" href="/pinegrap/welcome.php" >Dashboard</a>'
		. '<a id="menu_item_11" data-pg-menu-panel="menu_panel_11" href="/pinegrap/view_products.php" >Products</a>'
		. '</div>'
		. '<nav class="pg-inner"><a href="/pinegrap/nested.php">Nested</a></nav>'
		. '<div class="pg-menu-panels">'
		. "<a href='/pinegrap/view_products.php?filter=all_products' data-pg-menu-label='Products'>All Products</a>"
		. "<a href='/pinegrap/view_products.php?filter=out_of_stock_products'>Out of stock</a>"
		. "<a href='/pinegrap/view_orders.php?status=any&amp;type=local'>Local</a>"
		. "<a href='/pinegrap/visitors.php#traffic'>Traffic</a>"
		. "<a href='/pinegrap/visitors.php#sources'>Sources</a>"
		. "<a href='/pinegrap/view_products.php' >Products again</a>"
		. "<a href='/pinegrap/calendars.php?date=&calendar_id=&view=monthly&status=' >Calendar</a>"
		. "<a href='/pinegrap/purge_cache.php?token=abc' data-confirm-content='All server-side caches will be cleared.'>Purge Cache</a>"
		. "<a href='/pinegrap/view_users.php?token=abc'>Token</a>"
		. "<a href='/pinegrap/si.php' target='_blank' rel='noopener'>System Informations</a>"
		. "<a href='http://www.google.com/analytics' target='_blank'>Google Analytics</a>"
		. "<a href='https://example.test/pinegrap/view_pages.php'>Other host</a>"
		. "<a href='/pinegrap/install' title='Reinstall or Upgrade'>Reinstall</a>"
		. "<a href='/pinegrap/privacy_export.php'>Export</a>"
		. "<a href='/pinegrap/delete_page.php?id=1'>Delete</a>"
		. "<a href='/pinegrap/sign_out.php'>Sign out</a>"
		. "<a href='/shop'>Public site</a>"
		. "<a data-pg-menu-skip>No address</a>"
		. '</div>'
		. '</nav>'
		. '<a href="/pinegrap/after_menu.php">After the menu</a>'
		. '</body></html>';
}

function test_panel_smoke_opens_the_menus_own_panel_screens()
{
	pg_assert_same(array(
		'/pinegrap/welcome.php',
		'/pinegrap/view_products.php',
		'/pinegrap/nested.php',
		'/pinegrap/view_products.php?filter=all_products',
		'/pinegrap/view_products.php?filter=out_of_stock_products',
		'/pinegrap/view_orders.php?status=any&type=local',
		'/pinegrap/visitors.php',
		'/pinegrap/calendars.php?date=&calendar_id=&view=monthly&status=',
	), panel_smoke_urls(panel_smoke_test_page(), '/pinegrap/'));
}

function test_panel_smoke_reads_no_link_outside_the_menu()
{
	pg_assert_same(array(), panel_smoke_urls('<nav id="header"><a href="/pinegrap/settings.php">Settings</a></nav>', '/pinegrap/'), 'no main menu');
	pg_assert_same(array('/pinegrap/a.php'), panel_smoke_urls('<nav id="menu"><a href="/pinegrap/a.php">A</a>', '/pinegrap/'), 'a menu that is never closed');
}

function test_panel_smoke_skips_links_that_act_or_leave()
{
	$base = '/pinegrap/';

	pg_assert_same('', panel_smoke_skip_reason(array('href' => '/pinegrap/view_pages.php'), $base));
	pg_assert_same('', panel_smoke_skip_reason(array('href' => '/pinegrap/view_pages.php', 'target' => '_parent'), $base), 'the toolbar opens in the parent frame');
	pg_assert_same('opens in another window', panel_smoke_skip_reason(array('href' => '/pinegrap/si.php', 'target' => '_blank'), $base));
	pg_assert_same('asks to confirm', panel_smoke_skip_reason(array('href' => '/pinegrap/clean.php', 'data-confirm-content' => 'Sure?'), $base));
	pg_assert_same('outside the panel', panel_smoke_skip_reason(array('href' => 'https://example.test/pinegrap/a.php'), $base));
	pg_assert_same('outside the panel', panel_smoke_skip_reason(array('href' => '/about-us'), $base));
	pg_assert_same('not a panel screen', panel_smoke_skip_reason(array('href' => '/pinegrap/install'), $base));
	pg_assert_same('not a panel screen', panel_smoke_skip_reason(array('href' => '/pinegrap/install/index.php'), $base));
	pg_assert_same('no address', panel_smoke_skip_reason(array(), $base));
	pg_assert_same('carries a token', panel_smoke_skip_reason(array('href' => '/pinegrap/a.php?x=1&csrf_token=abc'), $base));

	foreach (array('logout.php', 'log_out.php', 'sign_out.php', 'signout.php', 'delete_page.php', 'remove_file.php', 'privacy_export.php', 'privacy_erase.php', 'purge_cache.php', 'download_backup.php') as $file) {
		pg_assert_same('acts', panel_smoke_skip_reason(array('href' => '/pinegrap/' . $file), $base), $file);
	}

	// A word inside another word is not an action.
	pg_assert_same('', panel_smoke_skip_reason(array('href' => '/pinegrap/view_exporters.php'), $base));
}

function test_panel_smoke_attributes_decode_both_quotes()
{
	pg_assert_same(
		array('href' => '/a.php?x=1&y=2', 'target' => '_blank', 'data-pg-menu-skip' => '', 'title' => "It's"),
		panel_smoke_attributes("<a href='/a.php?x=1&amp;y=2' target=_blank data-pg-menu-skip title=\"It&#039;s\">"));
}

function test_panel_smoke_fails_only_on_a_fatal_error()
{
	pg_assert_same('', panel_smoke_failure(200, '<html>ok</html>', '', ''), 'a page');
	pg_assert_same('', panel_smoke_failure(302, '', '', ''), 'a redirect');
	pg_assert_same('', panel_smoke_failure(404, 'Not found', '', ''), 'not found');
	pg_assert_same('', panel_smoke_failure(403, 'This module is off', '', ''), 'a module that is off');
	pg_assert_same('', panel_smoke_failure(200, '<b>Warning</b>: Undefined variable $x', "[date] PHP Warning:  Undefined variable \$x\n[date] PHP Notice:  x", '[2026-11-28 10:00:00] {"level":"warning","type":"E_WARNING","message":"x"}'), 'a warning or a notice');

	pg_assert_same('no answer', panel_smoke_failure(0, '', '', ''));
	pg_assert_same('status 500', panel_smoke_failure(500, 'An unexpected error occurred.', '', ''));
	pg_assert_same('status 503', panel_smoke_failure(503, '', '', ''));
	pg_assert_same('body: Fatal error: Call to undefined function x() in /a.php on line 3', panel_smoke_failure(200, "<html>\n<b>Fatal error</b>: Call to undefined function x() in /a.php on line 3\n</html>", '', ''));
	pg_assert_same('body: Uncaught Error: y', panel_smoke_failure(200, 'Uncaught Error: y', '', ''));
	pg_assert_same('server log: [date] PHP Fatal error:  Uncaught Error: z', panel_smoke_failure(500, 'An unexpected error occurred.', "[date] 127.0.0.1 Accepted\n[date] PHP Fatal error:  Uncaught Error: z\n", ''));
}

function test_panel_smoke_reads_the_panels_error_log()
{
	$log = '[2026-11-28 17:52:37] {"level":"warning","type":"E_WARNING","message":"w","file":"/a.php","line":1}' . "\n"
		. '[2026-11-28 17:52:37] {"level":"fatal","type":"Error","message":"Call to undefined function pg_seo_schema_ready()","file":"/x/includes/fn/product_list.php","line":70,"trace":[]}' . "\n";

	pg_assert_same('Error: Call to undefined function pg_seo_schema_ready() in /x/includes/fn/product_list.php:70', panel_smoke_error_log_fatal($log));
	pg_assert_same('', panel_smoke_error_log_fatal("not json\n"));
	pg_assert_same('error log: Error: Call to undefined function pg_seo_schema_ready() in /x/includes/fn/product_list.php:70', panel_smoke_failure(500, 'An unexpected error occurred.', '', $log), 'the log line comes before the status');
}
