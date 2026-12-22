<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A visitor on a phone: the date box without the on-screen keyboard
 * (assets/js/pg_datetime.js) and the cookie button (assets/js/pg_consent.js,
 * assets/css/pg_consent.css).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/pg_datetime_hunt_test.php');

// Runs $code in Node and answers its `out`; null without Node.
function visitor_phone_test_node($code)
{
	$out = array();
	$status = 1;

	if (!function_exists('exec')) {
		return null;
	}

	@exec('node --version 2>&1', $out, $status);

	if ($status !== 0) {
		return null;
	}

	$file = tempnam(sys_get_temp_dir(), 'pgphone');
	file_put_contents($file, "var out = null;\n" . $code . "\nconsole.log(JSON.stringify(out));");
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $status);
	unlink($file);
	pg_assert_same(0, $status, 'the Node script runs: ' . implode("\n", array_slice($out, 0, 8)));

	return json_decode(implode("\n", $out), true);
}

// The first tap on a date box opens the calendar alone; a second one, on the
// box already in use, brings the keyboard to type or clear the date.
function test_visitor_phone_date_box_opens_without_the_keyboard()
{
	$harness = pg_datetime_hunt_test_harness();
	$harness = substr($harness, 0, strpos($harness, '// The time row of a calendar'));
	$out = visitor_phone_test_node('var SOURCE = require("fs").readFileSync(' . json_encode(PG_FUNCTIONS_DIR . '/assets/js/pg_datetime.js') . ', "utf8");' . "\n"
		. preg_replace('/, out = \{\};/', ';', $harness) . <<<'JS'

function box(inline) {
    var parent = new El(doc, 'div'), field = new El(doc, 'input');
    parent.appendChild(field);
    field.control = DT.attach(field, { mode: 'date', inline: inline });
    return field;
}
function press(field, type) { field.dispatch('pointerdown', { pointerType: type }); field.focus(); return field.getAttribute('inputmode'); }
var a = box(false), b = box(false), c = box(true);
out = { mouse: press(b, 'mouse'), first: press(a, 'touch') };
a.control.calendar.show();
out.second = press(a, 'touch');
a.control.calendar.opts.onHide();
out.closed = press(a, 'touch');
b.focus();
out.back = press(a, 'touch');
out.mouseAfter = press(a, 'mouse');
out.drawer = press(c, 'touch');
JS
	);

	if ($out === null) {
		return;
	}

	pg_assert_same(array('mouse' => null, 'first' => 'none', 'second' => null, 'closed' => 'none', 'back' => 'none', 'mouseAfter' => null, 'drawer' => null), $out, 'the keyboard stays away until the box is tapped again');
}

// A page shown in a pop-up's frame drew a cookie button of its own over the
// pop-up, beside the one of the page around it.
function test_visitor_phone_cookie_button_stays_out_of_a_pop_up()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_consent.js');

	foreach (array('null' => false, '{ classList: { contains: function (c) { return c === "pg-dialog-frame"; } } }' => true, '{ classList: { contains: function () { return false; } } }' => false) as $frame => $hidden) {
		$out = visitor_phone_test_node(str_replace(array('SOURCE', 'FRAME'), array($source, $frame), <<<'JS'
function el() { return { hidden: true, getAttribute: function () { return ''; }, setAttribute: function () {}, hasAttribute: function () { return false; }, querySelector: function () { return null; }, querySelectorAll: function () { return []; }, addEventListener: function () {}, contains: function () { return false; } }; }
var fab = el(), root = el(), card = el(), other = el();
root.querySelector = function (s) { return s === '.pg-cc-fab' ? fab : s === '.pg-cc-card' ? card : other; };
var window = { frameElement: FRAME, addEventListener: function () {} };
var document = { cookie: 'pg_consent=1.a0.m0', getElementById: function () { return root; }, querySelector: function () { return null; }, querySelectorAll: function () { return []; }, createElement: el, addEventListener: function () {}, dispatchEvent: function () {}, contains: function () { return false; } };
var location = { hostname: 'www.example.com', protocol: 'https:', hash: '' }, navigator = {};
function CustomEvent() {}
SOURCE
out = fab.hidden;
JS
		));

		if ($out === null) {
			return;
		}

		pg_assert_same($hidden, $out, 'framed by ' . $frame);
	}
}

// Over an open drawer or window of the design the button covered what stood
// in its lower left corner, a filter's last check box, and nothing moved it.
function test_visitor_phone_cookie_button_leaves_an_open_drawer()
{
	$css = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/css/pg_consent.css');
	pg_assert_true(preg_match('/body:has\(\.offcanvas\.show, \.modal\.show\) \.pg-cc \.pg-cc-fab \{\s*visibility: hidden;/', $css) === 1);
}
