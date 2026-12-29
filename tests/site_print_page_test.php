<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A visitor's page on paper: the print block of the look engine
 * (assets/css/themes/base.css) leaves out what can only be pressed, opens
 * closed answers and prints a dark page in ink; pg_fx.src.js shows what the
 * visitor has not scrolled to yet before the page goes to the printer.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The @media print block with comments out and white space collapsed.
function site_print_page_block()
{
	$css = (string) file_get_contents(dirname(__DIR__) . '/pinegrap/assets/css/themes/base.css');
	$at = strpos($css, '@media print');

	return $at === false ? '' : preg_replace('/\s+/', ' ', preg_replace('~/\*.*?\*/~s', '', substr($css, $at)));
}

function test_site_print_page_is_the_content()
{
	$block = site_print_page_block();
	$hidden = substr($block, 0, (int) strpos($block, 'display: none !important'));

	foreach (array('.btn:not(.btn-check + .btn)', '.navbar-nav', '.navbar-toggler', 'main nav[class]', 'nav[class]:not(.navbar):has(~ main)', '.pg-marquee:has(~ main)', '.pagination', 'main aside:has(> [data-pg-ai-summary][hidden])', 'main ~ section:has(.btn)', 'main ~ footer nav[class]') as $part) {
		pg_assert_contains($part . ',', $hidden, $part);
	}

	pg_assert_contains('.accordion-collapse.collapse { display: block !important; height: auto !important; }', $block, 'closed answers');
	pg_assert_contains('.card { height: auto !important; overflow: visible !important; }', $block, 'a card keeps its text');
	pg_assert_true((bool) preg_match('/ article:has\(\+ article\), article \+ article,[^{}]*\{ break-inside: avoid;/', $block), 'a story of a list stays with its picture');
	pg_assert_contains('.card-img-overlay { position: static !important; background: none !important; }', $block, 'words on a picture');
	pg_assert_contains('[data-pg-fx="sticky"] { position: static !important; }', $block, 'no bar over the text');
}

// One under the other, the picture of a page's opening went to the second
// sheet and the first one stayed half empty.
function test_site_print_page_opening_stays_on_the_first_sheet()
{
	$block = site_print_page_block();

	pg_assert_contains('main > section:first-of-type > .container > .row:has(img):has(> :nth-child(2):last-child) > [class*="col-lg-"] { flex: 1 1 0; width: auto; }', $block, 'words beside the picture');
	pg_assert_contains('main > section:first-of-type > .container > .row img[height]:not(.ratio > *, [class*="object-fit-"]) { height: auto; }', $block, 'the picture keeps its shape');
}

function test_site_print_page_dark_page_is_ink()
{
	$block = site_print_page_block();

	pg_assert_true((bool) preg_match('/\[data-bs-theme="dark"\] \{ color-scheme: light; --bs-body-color: #212529 !important;[^{}]*--bs-body-bg: #fff !important;/', $block), 'dark colours');
	pg_assert_true((bool) preg_match('/\[class\*="text-bg-"\],[^{}]*\{ color: #212529 !important; background-color: transparent !important; \}/', $block), 'white text on a colour');
}

// The colours a dark page puts on in print, name => value, of a stylesheet.
function site_print_page_dark_colours($css)
{
	$css = preg_replace('~/\*.*?\*/~s', '', $css);
	$found = array();

	if (preg_match('/\[data-bs-theme="dark"\] \{([^}]*color-scheme: light;[^}]*)\}/', $css, $match) === 1) {
		preg_match_all('/(--[a-z-]+): ([^;]+) !important;/', $match[1], $rows, PREG_SET_ORDER);

		foreach ($rows as $row) {
			$found[$row[1]] = $row[2];
		}
	}

	return $found;
}

// A dark page of a design without a look printed its light text pale grey on
// white; a dark soft band kept its dark ground under the dark ink, and a
// palette's words the light shade they have on a dark page.
function test_site_print_page_dark_page_is_ink_in_both_stylesheets()
{
	$folder = dirname(__DIR__) . '/pinegrap/assets/css/';
	$base = site_print_page_dark_colours((string) file_get_contents($folder . 'themes/base.css'));
	$plain = site_print_page_dark_colours((string) file_get_contents($folder . 'site_print.css'));

	pg_assert_same('#212529', $plain['--bs-body-color'] ?? '', 'dark text without a look');
	pg_assert_same('#fff', $plain['--bs-body-bg'] ?? '', 'white ground without a look');
	pg_assert_same($base, $plain, 'the same colours in both');

	foreach (array('primary', 'secondary', 'success', 'info', 'warning', 'danger', 'light', 'dark') as $role) {
		pg_assert_same(array('#fff', '#212529'), array($base['--bs-' . $role . '-bg-subtle'] ?? '', $base['--bs-' . $role . '-text-emphasis'] ?? ''), $role . ' band');
	}

	pg_assert_same(array('33, 37, 41', '33, 37, 41', '220, 53, 69', 'initial'), array($base['--pg-primary-fg-rgb'] ?? '', $base['--pg-secondary-fg-rgb'] ?? '', $base['--pg-danger-fg-rgb'] ?? '', $base['--pg-success-fg-rgb'] ?? ''), 'coloured words');
}

// The page script under Node with a page of one entrance and one count that
// were not scrolled to: hidden and at zero on screen, whole on paper.
function test_site_print_page_shows_what_was_not_scrolled_to()
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);
	if ($code !== 0) {
		return;
	}

	$page = 'var on = {};'
		. 'function el(fx, text) { var a = { "data-pg-fx": fx, "data-pg-fx-trigger": "view" };'
		. ' var t = { nodeType: 3, data: text, nextSibling: null };'
		. ' return { nodeType: 1, tagName: "DIV", text: t, firstChild: t, children: [], style: {}, offsetWidth: 10, offsetHeight: 10, parentNode: null,'
		. ' classList: { add: function () {}, remove: function () {}, toggle: function () {} }, addEventListener: function () {},'
		. ' getAttribute: function (n) { return n in a ? a[n] : null; }, hasAttribute: function (n) { return n in a; } }; }'
		. 'var fade = el("fade", "Hello"), count = el("count", "1,250 seats");'
		. 'var window = { addEventListener: function (n, f) { on[n] = f; }, requestAnimationFrame: function () {},'
		. ' IntersectionObserver: function () { this.observe = this.unobserve = function () {}; } };'
		. 'var document = { readyState: "complete", body: { style: {} }, documentElement: { contains: function () { return true; } },'
		. ' addEventListener: function () {}, querySelectorAll: function () { return [fade, count]; } };';
	$look = '{ opacity: fade.style.opacity, count: count.text.data }';
	$file = tempnam(sys_get_temp_dir(), 'pgprint') . '.js';
	file_put_contents($file, $page . file_get_contents(dirname(__DIR__) . '/pinegrap/assets/js/pg_fx.src.js')
		. "\nvar before = " . $look . '; if (on.beforeprint) on.beforeprint(); var paper = ' . $look . ';'
		. ' if (on.afterprint) on.afterprint(); console.log(JSON.stringify({ before: before, paper: paper }));');
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);
	$got = json_decode(implode("\n", $out), true);

	pg_assert_true($code === 0 && is_array($got), 'node ran: ' . implode("\n", $out));
	pg_assert_same('0', $got['before']['opacity'], 'hidden until seen');
	pg_assert_same('0 seats', $got['before']['count'], 'zero until seen');
	pg_assert_true(empty($got['paper']['opacity']), 'shown on paper');
	pg_assert_same('1,250 seats', $got['paper']['count'], 'the whole number on paper');
}

// Who may edit the page has a fixed bar over it: it was printed on every
// sheet, over the text.
function test_site_print_page_leaves_the_editing_bar_out()
{
	$source = (string) file_get_contents(dirname(__DIR__) . '/pinegrap/seo.php');

	pg_assert_true((bool) preg_match('/@media print\{\s*#software_toolbar,\s*#software_pinegrap_button_container,\s*#software_seo_panel\{\s*display: none !important;/', $source));
}

function test_site_print_page_quote_is_a_document()
{
	$root = dirname(__DIR__) . '/pinegrap/';
	$css = (string) file_get_contents($root . 'assets/css/cart_quote.css');
	$print = substr($css, (int) strpos($css, '@media print'));

	pg_assert_true((bool) preg_match('/^@media print .*\.pg-cart-quote \.btn,[^{}]*\{\s*display: none !important;/s', $print), 'no buttons');
	pg_assert_true((bool) preg_match('/\$title = h\(lang\(\'Sales quote\'\)[^;]*\$quote\[\'full_number\'\]/', (string) file_get_contents($root . 'erp_quote.php')), 'the number names the file');
}

// Both stylesheets hide every .btn. A design that draws the events of a
// calendar's list as buttons printed the days with no event under them.
function test_site_print_page_keeps_the_events_of_a_calendar()
{
	$folder = dirname(__DIR__) . '/pinegrap/assets/css/';

	foreach (array('themes/base.css', 'site_print.css') as $name) {
		$css = (string) file_get_contents($folder . $name);
		$css = preg_replace('/\s+/', ' ', preg_replace('~/\*.*?\*/~s', '', substr($css, $name === 'site_print.css' ? 0 : (int) strpos($css, '@media print'))));

		pg_assert_true((bool) preg_match('/\.software_calendar \.upcoming a\.btn \{[^{}]*display: inline !important;/', $css), $name . ' prints the event');
	}

	// What is told apart is the markup of the list, so its names stay.
	$list = (string) file_get_contents(dirname(__DIR__) . '/pinegrap/includes/fn/calendar.php');
	pg_assert_contains('<div class="upcoming">', $list);
	pg_assert_contains('<div class="software_calendar">', $list);
}
