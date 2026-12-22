<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A visitor on a phone: fields an iPhone does not zoom in on and the classic
 * pop-up menu by touch (frontend.src.js and the hand-patched
 * frontend.min.js), the close button of a pop-up, the date box without the
 * on-screen keyboard (assets/js/pg_datetime.js) and the cookie button.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/auto_dialog_script_test.php');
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

// Safari on an iPhone zooms the page in on a field drawn under 16px and
// leaves it zoomed. A page whose viewport starts at 0.9 draws 16px as 14.4.
function test_visitor_phone_fields_are_large_enough_for_an_iphone()
{
	foreach (array('frontend.src.js', 'frontend.min.js') as $script) {
		$body = auto_dialog_script_test_method((string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $script), 'keep_fields_from_zooming');
		pg_assert_true($body !== '', 'keep_fields_from_zooming is found in ' . $script);
		pg_assert_same(2, substr_count((string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $script), 'keep_fields_from_zooming'), $script . ': it is defined and called');

		$out = visitor_phone_test_node(str_replace('METHOD', $body, <<<'JS'
function field(tag, type, size) {
    return { tagName: tag, type: type, size: size, set: null, style: { setProperty: function (n, v) { this.owner.set = v; } },
        matches: function (s) { return s.indexOf(tag.toLowerCase()) !== -1; } };
}
function run(agent, platform, points, scale) {
    var fields = [field('INPUT', 'text', 14), field('SELECT', 'select-one', 11), field('TEXTAREA', 'textarea', 16), field('INPUT', 'checkbox', 13), field('INPUT', 'email', 20)];
    fields.forEach(function (f) { f.style.owner = f; });
    var touched = null, late = field('INPUT', 'text', 12);
    late.style.owner = late;
    var document = { querySelectorAll: function () { return fields; }, addEventListener: function (n, f) { touched = f; } };
    var window = { navigator: { userAgent: agent, platform: platform, maxTouchPoints: points }, visualViewport: { scale: scale },
        getComputedStyle: function (f) { return { fontSize: (f.set ? parseFloat(f.set) : f.size) + 'px' }; } };
    var navigator = window.navigator, getComputedStyle = window.getComputedStyle;
    (METHOD)();
    if (touched) { touched({ target: late }); touched({ target: { tagName: 'P', matches: function () { return false; } } }); }
    return fields.map(function (f) { return f.set; }).concat([late.set]);
}
out = {
    phone: run('Mozilla/5.0 (iPhone; CPU iPhone OS 26_0 like Mac OS X)', 'iPhone', 5, 1),
    pad: run('Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7)', 'MacIntel', 5, 1),
    mac: run('Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7)', 'MacIntel', 0, 1),
    android: run('Mozilla/5.0 (Linux; Android 16)', 'Linux armv8l', 5, 1),
    small: run('Mozilla/5.0 (iPhone; CPU iPhone OS 26_0 like Mac OS X)', 'iPhone', 5, 0.8),
    zoomed: run('Mozilla/5.0 (iPhone; CPU iPhone OS 26_0 like Mac OS X)', 'iPhone', 5, 3)
};
JS
		));

		if ($out === null) {
			return;
		}

		pg_assert_same(array('16px', '16px', null, null, null, '16px'), $out['phone'], $script . ': fields under 16px grow, one added later when it is touched');
		pg_assert_same($out['phone'], $out['pad'], $script . ': an iPad that calls itself a Mac too');
		pg_assert_same(array_fill(0, 6, null), $out['mac'], $script . ': a Mac keeps its sizes');
		pg_assert_same(array_fill(0, 6, null), $out['android'], $script . ': Android does not zoom and keeps its sizes');
		pg_assert_same(array('20px', '20px', '20px', null, null, '20px'), $out['small'], $script . ': a page drawn at 0.8 needs 20px');
		pg_assert_same($out['phone'], $out['zoomed'], $script . ': a page the visitor zoomed in still gets 16px');
	}
}

// A pop-up menu opens on hover; a tap on an item that has sub-items and a
// page of its own left for that page before the sub-items showed.
function test_visitor_phone_first_tap_opens_the_sub_items()
{
	foreach (array('frontend.src.js', 'frontend.min.js') as $script) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $script);
		$body = auto_dialog_script_test_method($source, 'open_sub_items_by_touch');
		pg_assert_true($body !== '', 'open_sub_items_by_touch is found in ' . $script);
		pg_assert_contains('open_sub_items_by_touch(', auto_dialog_script_test_method($source, 'init_menu'), $script . ': the pop-up menu calls it');

		$out = visitor_phone_test_node(str_replace('METHOD', $body, <<<'JS'
var said = [], page = null, document = { addEventListener: function (n, f) { page = f; } };
function open(a) { said.push('open'); a.sub.open = true; }
function close(a) { said.push('close'); a.sub.open = false; }
var on = {}, root = { addEventListener: function (n, f) { (on[n] = on[n] || []).push(f); } };
function link(sub, pencil) {
    var a = { classList: { contains: function () { return !!pencil; } }, closest: function () { return a; }, contains: function (n) { return n === a; } };
    a.sub = sub;
    a.parentNode = { children: sub ? [a, sub] : [a], contains: function (n) { return n === a || n === 'inside'; } };
    return a;
}
function ul(open) { return { nodeName: 'UL', open: open, getClientRects: function () { return this.open ? [1] : []; } }; }
function fire(n, a) { var e = { target: a, stopped: false, preventDefault: function () { this.stopped = true; } }; on[n].forEach(function (f) { f(e); }); return e.stopped; }
function tap(a) { fire('touchstart', a); return fire('click', a); }
(METHOD)(root, open, close);
(METHOD)(root, open, close);
var sub = ul(false), parent = link(sub), plain = link(null);
out = { first: tap(parent), mouse: fire('click', parent), plain: tap(plain), pencil: tap(link(ul(false), true)) };
page({ target: 'inside' });
out.second = tap(parent);
page({ target: 'elsewhere' });
page({ target: 'elsewhere' });
out.said = said.join();
fire('touchstart', parent); fire('touchmove', parent);
out.scrolled = fire('click', parent);
out.bound = on.click.length;
JS
		));

		if ($out === null) {
			return;
		}

		pg_assert_same(array('first' => true, 'mouse' => false, 'plain' => false, 'pencil' => false, 'second' => false, 'said' => 'open,close', 'scrolled' => false, 'bound' => 1), $out, $script . ': only the first tap on closed sub-items stays on the page');
	}
}

// The close button is drawn 20px large; the area that takes the finger is 44.
function test_visitor_phone_pop_up_close_button_takes_a_finger()
{
	foreach (array('frontend.src.js', 'frontend.min.js') as $script) {
		pg_assert_contains('dialog.pg-dialog .pg-dialog-close::after{content:"";position:absolute;inset:-13px}', str_replace('\\"', '"', (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $script)), $script);
	}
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
