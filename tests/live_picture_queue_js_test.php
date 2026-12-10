<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The live pictures' frame queue (assets/js/pg_live_picture.js,
 * window.PGLivePicture.order): how many frames start at once and which
 * boxes go first. Runs in Node; skipped where Node cannot run.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Runs `$code` in Node with window.PGLivePicture loaded as P (no observers,
// an empty page); its `out` comes back decoded. Null when Node cannot run.
function live_picture_queue_js_node($code)
{
	if (!function_exists('exec')) {
		return null;
	}

	$out = array();
	$status = 1;
	@exec('node --version 2>&1', $out, $status);

	if ($status !== 0) {
		return null;
	}

	$file = PG_FUNCTIONS_DIR . '/assets/js/pg_live_picture.js';
	pg_assert_true(is_file($file), 'pg_live_picture.js exists');

	if (!is_file($file)) {
		return null;
	}

	$script = "var window = { addEventListener: function () {} };\n"
		. "var document = { readyState: 'complete', querySelectorAll: function () { return []; }, addEventListener: function () {} };\n"
		. file_get_contents($file) . "\n"
		. "var P = window.PGLivePicture || {}, out = null;\n"
		. $code . "\n"
		. 'console.log(JSON.stringify(out));';

	$tmp = @tempnam(sys_get_temp_dir(), 'pglp');

	if ($tmp === false) {
		return null;
	}

	file_put_contents($tmp, $script);
	$out = array();
	@exec('node ' . escapeshellarg($tmp) . ' 2>&1', $out, $status);
	@unlink($tmp);

	pg_assert_same(0, $status, 'the Node script runs: ' . implode("\n", array_slice($out, 0, 8)));

	return json_decode(implode("\n", $out), true);
}

// Two frames at a time: a screen of boxes never starts together.
function test_live_picture_queue_limit()
{
	$res = live_picture_queue_js_node('var v = function (n) { var a = []; for (var i = 0; i < n; i++) a.push({ view: 2 }); return a; };'
		. ' out = typeof P.order !== "function" ? "missing" : [P.LIMIT, P.order(v(21), 0, P.LIMIT), P.order(v(21), 1, P.LIMIT),'
		. ' P.order(v(21), 2, P.LIMIT), P.order(v(1), 0, P.LIMIT), P.order([], 0, P.LIMIT), P.order(v(5), 3, P.LIMIT)];');

	if ($res === null) {
		return;
	}

	pg_assert_same(array(2, array(0, 1), array(0), array(), array(0), array(), array()), $res, 'at most two loading; none while both places are taken');
}

// The boxes in view go first, then the ones just outside it, each in the
// order they asked; a box that left the view waits.
function test_live_picture_queue_order()
{
	$res = live_picture_queue_js_node('out = [P.order([{ view: 1 }, { view: 0 }, { view: 2 }, { view: 1 }, { view: 2 }], 0, 2),'
		. ' P.order([{ view: 1 }, { view: 0 }, { view: 2 }, { view: 1 }], 0, 2),'
		. ' P.order([{ view: 0 }, { view: 0 }], 0, 2),'
		. ' P.order([{ view: 0 }, { view: 1 }, null, { view: 2 }], 1, 2),'
		. ' P.order([{ view: 2 }, { view: 2 }, { view: 2 }], 0, 3)];');

	if ($res === null) {
		return;
	}

	pg_assert_same(array(array(2, 4), array(2, 0), array(), array(3), array(0, 1, 2)), $res);
}
