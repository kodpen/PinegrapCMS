<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the parts of the Visitors overview that come after the page
 * (includes/visitors/later.php): which parts of a period do, their
 * addresses, the waiting frame, who may ask, the ids of the tables that
 * arrive, and the script asking for one part at a time.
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

require_once(PG_FUNCTIONS_DIR . '/includes/visitors/shell.php');
require_once(PG_FUNCTIONS_DIR . '/includes/visitors/later.php');
require_once(PG_FUNCTIONS_DIR . '/includes/visitors/traffic.php');

function visitors_later_test_period($from = '2025-12-26', $to = '2026-12-25')
{
	return pg_visitor_period(array('p' => 'custom', 'from' => $from, 'to' => $to), strtotime('2026-12-26 12:00:00'));
}

function test_visitors_later_parts_follow_the_table_they_read()
{
	$asked = array();
	$over = function ($tables) use (&$asked) {
		return function (array $part) use ($tables, &$asked) {
			$asked[] = $part['table'] . ' ' . $part['limit'];

			return in_array($part['table'], $tables, true);
		};
	};

	pg_assert_same(array(), pg_visitors_later(visitors_later_test_period(), array(), $over(array())), 'a small period is drawn whole');
	pg_assert_same(array('visitor_content_hourly 100000', 'page_vitals_hourly 10000'), $asked, 'each table is asked once');
	pg_assert_same(array('speed'), array_keys(pg_visitors_later(visitors_later_test_period(), array(), $over(array('page_vitals_hourly')))));
	pg_assert_same(array('content', 'pages', 'traffic'), array_keys(pg_visitors_later(visitors_later_test_period(), array(), $over(array('visitor_content_hourly')))));
	pg_assert_same(array(), pg_visitors_later(visitors_later_test_period(), array('whole' => '1'), $over(array('page_vitals_hourly'))), 'whole=1 leaves nothing out');
}

function test_visitors_later_address_keeps_the_period_and_the_choices()
{
	$later = pg_visitors_later(visitors_later_test_period(), array(
		'compare' => '0', 'speed_device' => 'mobile', 'speed_order' => array('x'), 'pages_sort' => 'a&b', 'other' => '1',
	), function () {
		return true;
	});

	pg_assert_same('visitors.php?p=custom&from=2025-12-26&to=2026-12-25&speed_device=mobile&pages_sort=a%26b&later=speed', $later['speed']);
}

function test_visitors_later_frame_waits_and_links_the_whole_page()
{
	$html = pg_visitors_later_frame('content', 'Content', 'visitors.php?p=90d&later=content');
	pg_assert_contains('id="content_section"', $html, 'the anchor of the section itself');
	pg_assert_contains('data-pg-visitors-later="visitors.php?p=90d&amp;later=content"', $html);
	pg_assert_contains('aria-busy="true"', $html);
	pg_assert_true((bool) preg_match('~<noscript>.*href="visitors\.php\?p=90d&amp;whole=1#content_section".*</noscript>~s', $html), 'without scripts a link to the whole page');
}

function test_visitors_later_asks_the_right_of_the_page()
{
	pg_assert_true(pg_visitors_later_may(array('role' => 2, 'manage_visitors' => false)));
	pg_assert_true(pg_visitors_later_may(array('role' => 3, 'manage_visitors' => true)));
	pg_assert_false(pg_visitors_later_may(array('role' => 3, 'manage_visitors' => false)));

	$screen = file_get_contents(PG_FUNCTIONS_DIR . '/visitors.php');
	$order = array_map(function ($text) use ($screen) {
		return strpos($screen, $text);
	}, array('!USER_LOGGED_IN', 'validate_user();' . "\n", 'pg_visitors_later_may($user)', 'validate_visitors_access($user);', 'pg_visitors_later_reply('));
	$sorted = $order;
	sort($sorted);
	pg_assert_true(!in_array(false, $order, true) && ($order === $sorted), 'the part is read after every check');
}

function test_visitors_later_points_are_those_of_the_chart()
{
	pg_assert_same('2025-12', pg_visitors_later_points(visitors_later_test_period())[0], 'a month as the series names it');
	pg_assert_same(13, count(pg_visitors_later_points(visitors_later_test_period())));
	pg_assert_same(30, count(pg_visitors_later_points(visitors_later_test_period('2026-11-26', '2026-12-25'))));

	$ranges = pg_visitors_traffic_ranges(visitors_later_test_period(), pg_visitors_later_points(visitors_later_test_period()));
	pg_assert_same(array('2026-01-01', '2026-01-31'), $ranges[1], 'whole months');
}

function test_visitors_later_table_ids_do_not_meet_those_of_the_page()
{
	$rows = array(array('a'), array('b'), array('c'));
	$page = pg_visitors_table(array('x'), $rows, array('limit' => 1));
	pg_visitors_table_id('speed');
	$late = pg_visitors_table(array('x'), $rows, array('limit' => 1));
	pg_visitors_table_id('');

	pg_assert_true((bool) preg_match('/id="pg_visitors_table_\d+"/', $page));
	pg_assert_true((bool) preg_match('/id="(pg_visitors_table_speed_\d+)"/', $late, $match));
	pg_assert_contains('data-pg-more="' . $match[1] . '"', $late, 'the button opens its own table');
}

// Runs the screen's script in Node on a page with the four waiting parts,
// answers each request with the next of $answers ('ok', 'refuse', 'broken')
// and presses "Try again" once at the end when a part failed.
function visitors_later_test_script(array $answers, $hash = '')
{
	if (!function_exists('exec')) {
		return null;
	}

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	$script = 'var answers = ' . json_encode($answers) . ', asked = [], open = 0, most = 0, failed = [], placed = [], retry = null;
		function node() {
			return { attrs: {}, children: [], hidden: true, textContent: "", listeners: {},
				getAttribute: function (n) { return this.attrs[n]; }, setAttribute: function (n, v) { this.attrs[n] = v; }, removeAttribute: function (n) { delete this.attrs[n]; },
				appendChild: function (c) { this.children.push(c); }, remove: function () {}, addEventListener: function (t, f) { this.listeners[t] = f; }, querySelector: function () { return null; } };
		}
		function box(part, anchor) {
			var b = node(), line = node();
			b.attrs = { "data-pg-visitors-later": part, "data-part": part, "data-failed": "FAILED", "data-again": "AGAIN" };
			b.querySelector = function (s) { return s === "[data-pg-visitors-wait]" ? line : null; };
			b.closest = function () { return { id: anchor, replaceWith: function () { placed.push(part); }, remove: function () {} }; };
			b.appendChild = function (p) { failed.push(part + ": " + p.textContent.trim()); retry = p.children[0]; };
			return b;
		}
		var boxes = [box("traffic", "traffic"), box("content", "content_section"), box("pages", "pages"), box("speed", "speed")];
		var window = { location: { hash: ' . json_encode($hash) . ' }, addEventListener: function () {} };
		var document = { readyState: "complete", documentElement: {}, addEventListener: function () {}, getElementById: function () { return null; },
			createElement: function () { var n = node(); n.firstElementChild = { querySelector: function () { return null; } }; return n; },
			querySelector: function () { return null; }, querySelectorAll: function (s) { return s === "[data-pg-visitors-later]" ? boxes : []; } };
		function fetch(url) {
			asked.push(url); open++; most = Math.max(most, open);
			var answer = answers.shift() || "ok";
			return new Promise(function (go) { setTimeout(function () { open--; go({ json: function () {
				return answer === "broken" ? Promise.reject(new Error("no JSON")) : Promise.resolve(answer === "refuse" ? { status: "error", message: "NO" } : { status: "success", html: "<section></section>" });
			} }); }, 2); });
		}
		' . file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_visitors.src.js') . '
		setTimeout(function () { if (retry) { retry.listeners.click(); } }, 80);
		setTimeout(function () { console.log(JSON.stringify({ asked: asked, most: most, failed: failed, placed: placed })); }, 160);';

	$file = @tempnam(sys_get_temp_dir(), 'pgvl');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);
	pg_assert_same(0, $code, 'the Node script runs: ' . implode("\n", array_slice($out, 0, 8)));

	return json_decode(implode("\n", $out), true);
}

function test_visitors_later_script_asks_one_at_a_time_and_goes_on_after_a_refusal()
{
	$run = visitors_later_test_script(array('refuse', 'broken'));

	if ($run === null) {
		return;
	}

	pg_assert_same(1, $run['most'], 'never two at once');
	pg_assert_same(array('content', 'pages', 'speed', 'traffic', 'pages'), $run['asked'], 'the last failure is asked for again');
	pg_assert_same(array('content: NO', 'pages: FAILED'), $run['failed'], 'the server\'s sentence, else the frame\'s own');
	pg_assert_same(array('speed', 'traffic', 'pages'), $run['placed']);

	$run = visitors_later_test_script(array(), '#speed');
	pg_assert_same(array('speed', 'content', 'pages', 'traffic'), $run['asked'], 'the section the address names comes first');
}
