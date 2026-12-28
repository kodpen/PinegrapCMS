<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the page cache after a look at a calendar
 * (includes/fn/page_cache.php): the calendar's address, kept for the event
 * page's "Back to Calendar", leaves the session anonymous, so the other pages
 * of the visit still come from the cache; the calendar page, which writes it,
 * is not kept unless its event page reads it from the browser, nor is a page
 * that prints it (page_cache_event_test.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Runs $code in a PHP of its own, since the first reason given for a personal
// page stays for the whole request, and returns what it printed as JSON.
function page_cache_calendar_run($code)
{
	$setup = 'define("PG_FUNCTIONS_DIR", ' . var_export(PG_FUNCTIONS_DIR, true) . ');'
		. 'function pg_config_text() { return ""; }'
		. 'function get_request_uri() { return $_SERVER["REQUEST_URI"]; }'
		. 'require PG_FUNCTIONS_DIR . "/includes/fn/page_cache.php";'
		. '$source = (string) file_get_contents(PG_FUNCTIONS_DIR . "/includes/fn/widgets.php");'
		. 'foreach (array("pg_sw_page_address_kept", "pg_sw_keep_calendar_address") as $name) {'
		. ' $from = strpos($source, "\nfunction " . $name . "(");'
		. ' eval(substr($source, $from, strpos($source, "\n}\n", $from) + 3 - $from)); }';
	$lines = array();
	exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=stderr -r ' . escapeshellarg($setup . $code) . ' 2>&1', $lines);

	return json_decode(implode("\n", $lines), true) ?? implode("\n", $lines);
}

function test_page_cache_calendar_address_keeps_the_visit_anonymous()
{
	$software = array('token' => str_repeat('b', 64), 'visitor_id' => '12');

	foreach (array('/calendar', '/en/calendar?view=weekly&date=12-01-2026') as $address) {
		$session = array('software' => $software + array('last_calendar_view_url' => $address));
		pg_assert_true(pg_page_cache_session_anonymous($session), $address);
		pg_assert_same('', pg_page_cache_marker_action(pg_page_cache_session_anonymous($session), false, false), 'no pg_nc');
	}
}

function test_page_cache_calendar_address_with_anything_more_is_personal()
{
	$seen = array('token' => 'x', 'last_calendar_view_url' => '/calendar');

	foreach (array(
		'a basket' => array('software' => $seen, 'ecommerce' => array('order_id' => 4)),
		'a sign-in' => array('software' => $seen, 'sessionusername' => 'x'),
		'a currency' => array('software' => $seen + array('currency_code' => 'EUR')),
		'a form sent' => array('software' => $seen + array('form_sent' => 1)),
		'a form error' => array('software' => $seen + array('liveforms' => array('5' => array(array('12' => array('value' => 'a@example.com', 'error' => true)))))),
		'the classic calendar\'s own choice' => array('software' => $seen + array('calendar_views' => array(5 => array('date' => '12-01-2026')))),
		'an address that is a list' => array('software' => array('token' => 'x', 'last_calendar_view_url' => array('/calendar'))),
	) as $label => $session) {
		pg_assert_false(pg_page_cache_session_anonymous($session), $label);
	}
}

// The page with the calendar must reach the server each time, or the address
// would not be written and the event page would lose its way back.
function test_page_cache_calendar_page_is_never_kept()
{
	pg_assert_same(array('/calendar?view=weekly', 'calendar', true), page_cache_calendar_run(
		'$_SESSION = array("software" => array("token" => "x")); $_SERVER["REQUEST_METHOD"] = "GET"; $_SERVER["REQUEST_URI"] = "/calendar?view=weekly";'
		. 'pg_sw_keep_calendar_address();'
		. 'echo json_encode(array($_SESSION["software"]["last_calendar_view_url"], pg_page_cache_personal(), pg_page_cache_session_anonymous($_SESSION)), JSON_UNESCAPED_SLASHES);'));
}

// An event page that prints the address says so: the classic one always, the
// widget wherever its page is not an event's own address.
function test_page_cache_calendar_event_page_that_prints_it_is_never_kept()
{
	$widgets = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets.php');
	$from = strpos($widgets, "\nfunction _render_system_widget_calendar_event_view(");
	$widget = substr($widgets, $from, strpos($widgets, "\n}\n", $from) - $from);
	$classic = (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_calendar_event_view_screen_content.php');

	foreach (array('the widget' => $widget, 'the classic page' => $classic) as $label => $source) {
		pg_assert_contains("pg_page_cache_personal('calendar_back')", $source, $label);
	}
}

// Every reader of the address is one of the two above.
function test_page_cache_calendar_address_has_no_other_reader()
{
	$readers = array();

	foreach (array_merge(glob(PG_FUNCTIONS_DIR . '/*.php'), glob(PG_FUNCTIONS_DIR . '/includes/*.php'), glob(PG_FUNCTIONS_DIR . '/includes/*/*.php')) as $file) {
		if (strpos((string) file_get_contents($file), 'last_calendar_view_url') !== false) {
			$readers[] = basename($file);
		}
	}

	sort($readers);
	pg_assert_same(array('get_calendar_event_view_screen_content.php', 'page_cache.php', 'widgets.php'), $readers);
}
