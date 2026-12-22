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
