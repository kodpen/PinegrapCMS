<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A visitor on a phone: fields an iPhone does not zoom in on, the classic
 * pop-up menu by touch and the close button of a pop-up (frontend.src.js and
 * the hand-patched frontend.min.js), pinch zoom on the sign-in screens, the
 * date box without the on-screen keyboard (assets/js/pg_datetime.js) and the
 * cookie button (assets/js/pg_consent.js, assets/css/pg_consent.css).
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
// leaves it zoomed. A page whose viewport starts at 0.8 draws 16px as 12.8.
function test_visitor_phone_fields_are_large_enough_for_an_iphone()
{
	foreach (array('frontend.src.js', 'frontend.min.js') as $script) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $script);
		$body = auto_dialog_script_test_method($source, 'keep_fields_from_zooming');
		pg_assert_true($body !== '', 'keep_fields_from_zooming is found in ' . $script);
		pg_assert_same(2, substr_count($source, 'keep_fields_from_zooming'), $script . ': it is defined and called');

		$out = visitor_phone_test_node(str_replace('METHOD', $body, <<<'JS'
var wide = false;
function field(type, css, own, rule) {
    var f = { type: type }, inline = own || '', important = rule === 'inline';
    f.style = { transition: 'color 1s', getPropertyPriority: function () { return important ? 'important' : ''; } };
    Object.defineProperty(f.style, 'fontSize', { get: function () { return inline; }, set: function (v) { inline = v; } });
    // The size the page draws: a rule marked !important beats the attribute.
    f.drawn = function () { return parseFloat((rule !== 'sheet' && inline) || (wide && css.wide) || css.size || css); };
    f.matches = function (s) { return s.indexOf('input') !== -1; };
    return f;
}
function run(agent, platform, points, content) {
    wide = false;
    var fields = [field('text', 14), field('select-one', 11), field('textarea', 16), field('checkbox', 13), field('email', 20),
        field('text', 12, '', 'sheet'), field('text', 12, '12px', 'inline'), field('text', { size: 14, wide: 22 }), field('text', 18, '13px')];
    var late = field('text', 12), on = {}, turned = null;
    var document = { querySelectorAll: function () { return fields; }, addEventListener: function (n, f) { on[n] = f; },
        querySelector: function () { return content === null ? null : { getAttribute: function () { return content; } }; } };
    var window = { innerWidth: 390, getComputedStyle: function (f) { return { fontSize: f.drawn() + 'px' }; }, addEventListener: function (n, f) { turned = f; } };
    var navigator = { userAgent: agent, platform: platform, maxTouchPoints: points };
    function sizes() { return fields.map(function (f) { return f.drawn(); }).join(); }
    (METHOD)();
    fields.push(late);
    if (on.touchstart) { on.touchstart({ target: late }); on.touchstart({ target: { matches: function () { return false; } } }); }
    var first = sizes();
    wide = true; window.innerWidth = 844;
    if (turned) { turned(); }
    var turn = sizes();
    wide = false; window.innerWidth = 390;
    if (turned) { turned(); }
    return [first, turn, sizes()].concat(fields.some(function (f) { return f.style.transition !== 'color 1s'; }) ? 'transition lost' : []);
}
var iphone = 'Mozilla/5.0 (iPhone; CPU iPhone OS 26_0 like Mac OS X)', mac = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7)';
out = {
    phone: run(iphone, 'iPhone', 5, 'width=device-width, initial-scale=1'),
    plain: run(iphone, 'iPhone', 5, 'width=device-width,minimum-scale=1'),
    pad: run(mac, 'MacIntel', 5, 'width=device-width, initial-scale=1'),
    small: run(iphone, 'iPhone', 5, 'width=device-width, initial-scale=0.8')[0],
    mac: run(mac, 'MacIntel', 0, 'width=device-width, initial-scale=1')[0],
    android: run('Mozilla/5.0 (Linux; Android 16)', 'Linux armv8l', 5, 'width=device-width, initial-scale=1')[0],
    desk: run(iphone, 'iPhone', 5, null)[0],
    fixed: run(iphone, 'iPhone', 5, 'width=1100')[0]
};
JS
		));

		if ($out === null) {
			return;
		}

		$phone = '16,16,16,13,20,12,12,16,16,16';
		$kept = '14,11,16,13,20,12,12,14,13,12';
		pg_assert_same(array($phone, '16,16,16,13,20,12,12,22,16,16', $phone), $out['phone'], $script . ': small fields grow, an !important size stays, and a turned phone takes the size the page has for it');
		pg_assert_same($out['phone'], $out['plain'], $script . ': a viewport that names no first scale');
		pg_assert_same($out['phone'], $out['pad'], $script . ': an iPad that calls itself a Mac too');
		pg_assert_same('20,20,20,13,20,12,12,20,20,20', $out['small'], $script . ': a page drawn at 0.8 needs 20px');

		foreach (array('mac', 'android', 'desk', 'fixed') as $other) {
			pg_assert_same($kept, $out[$other], $script . ': ' . $other . ' keeps its sizes');
		}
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
var on = {}, up = 0, root = { addEventListener: function (n, f, o) { up += (o === true || (o && o.capture)) ? 0 : 1; (on[n] = on[n] || []).push(f); } };
function link(sub, pencil) {
    var a = { classList: { contains: function () { return !!pencil; } }, closest: function () { return a; }, contains: function (n) { return n === a; } };
    a.sub = sub;
    a.parentNode = { children: sub ? [a, sub] : [a], contains: function (n) { return n === a || n === 'inside'; } };
    return a;
}
function ul(open) { return { nodeName: 'UL', open: open, getClientRects: function () { return this.open ? [1] : []; } }; }
function fire(n, a, key) { var e = { target: a, detail: key ? 0 : 1, stopped: false, preventDefault: function () { this.stopped = true; } }; on[n].forEach(function (f) { f(e); }); return e.stopped; }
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
fire('touchstart', parent);
out.key = fire('click', parent, true);
out.bound = on.click.length;
out.up = up;
JS
		));

		if ($out === null) {
			return;
		}

		pg_assert_same(array('first' => true, 'mouse' => false, 'plain' => false, 'pencil' => false, 'second' => false, 'said' => 'open,close', 'scrolled' => false, 'key' => false, 'bound' => 1, 'up' => 0), $out, $script . ': only the first tap on closed sub-items stays on the page');
	}
}

// The close button is drawn 20px large; under a finger the area that takes
// the press is 44px, and a mouse keeps the button's own edge.
function test_visitor_phone_pop_up_close_button_takes_a_finger()
{
	foreach (array('frontend.src.js', 'frontend.min.js') as $script) {
		pg_assert_contains('@media (any-pointer:coarse){dialog.pg-dialog .pg-dialog-close::after{content:"";position:absolute;inset:-13px}}', str_replace('\\"', '"', (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $script)), $script);
	}
}

// Chrome on Android obeys user-scalable=no and maximum-scale: two fingers
// did nothing on the sign-in screens and in the one column mobile layout.
function test_visitor_phone_pinch_zoom_is_left_on()
{
	$output = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/output.php');
	$start = (int) strpos($output, 'function output_header_secure(');
	$secure = substr($output, $start, (int) strpos($output, "\nfunction ", $start + 10) - $start);
	$designer = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/designer.php');
	$start = (int) strpos($designer, 'function get_system_style_code(');
	$style = substr($designer, $start, (int) strpos($designer, '<!DOCTYPE', $start) - $start);

	foreach (array('sign-in screens' => $secure, 'one column mobile' => $style) as $name => $source) {
		pg_assert_contains('name="viewport" content="width=device-width', $source, $name . ': the tag is there');
		pg_assert_same(0, preg_match('/user-scalable|maximum-scale/', $source), $name . ': the page may be zoomed');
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
