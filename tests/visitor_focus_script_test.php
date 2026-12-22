<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the focus of a visitor who uses the keyboard, in the site's
 * scripts: a comment control that goes with its press (frontend.src.js and
 * its hand-made twin). The code runs under Node with a small stand-in for
 * the page; skips when Node is not available.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Runs $code in Node and gives what it left in `out`; null when Node cannot
// run.
function visitor_focus_script_test_run($code)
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

	$file = @tempnam(sys_get_temp_dir(), 'pgvf');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, $code);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $status);
	@unlink($file);

	pg_assert_same(0, $status, 'the Node script runs: ' . implode("\n", array_slice($out, 0, 8)));

	return json_decode(implode("\n", $out), true);
}

// The part of $source between $from (kept) and $to (left out).
function visitor_focus_script_test_part($source, $from, $to)
{
	$start = strpos($source, $from);
	$end = ($start === false) ? false : strpos($source, $to, $start);

	return ($end === false) ? '' : substr($source, $start, $end - $start);
}

// "View N more replies", the last "Show more comments" and Delete go away
// with their press; the comment that stands in for them takes the focus.
function test_visitor_focus_moves_to_a_comment_when_its_control_goes()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/frontend.src.js');
	$min = (string) file_get_contents(PG_FUNCTIONS_DIR . '/frontend.min.js');

	$scripts = array(
		'frontend.src.js' => visitor_focus_script_test_part($source, 'var focus_comment = ', '// "View N more replies"') . ' var F = focus_comment, B = comment_beside;',
		'frontend.min.js' => 'var ' . rtrim(visitor_focus_script_test_part($min, 'pgCF=', 'pgCR='), ',') . '; var F = pgCF, B = pgCB;',
	);

	foreach ($scripts as $name => $code) {
		$out = visitor_focus_script_test_run($code . <<<'JS'

var all = [];
function row(id, at, drawn) {
    var a = {}; var r = { id: id, at: at, a: a, inside: [], contains: function (n) { return n === r || r.inside.indexOf(n) !== -1; },
        getClientRects: function () { return drawn === false ? [] : [1]; }, compareDocumentPosition: function (n) { return n.at > at ? 4 : 2; },
        hasAttribute: function (n) { return n in a; }, setAttribute: function (n, v) { a[n] = v; }, focus: function (o) { r.focused = o; } };
    all.push(r); return r;
}
var document = { querySelectorAll: function () { return all; } };
var first = row('c-1', 1), mine = row('c-2', 2), reply = row('c-3', 3), closed = row('c-4', 4, false), other = row('c-box', 5), next = row('c-5', 6);
mine.inside = [reply]; mine.parentNode = { id: 'list' };
var out = [B(mine).id, B(next).id];
all = [mine, reply]; out.push(B(mine).id);
F(null); F(first); out.push(first.a.tabindex, first.focused);
console.log(JSON.stringify(out));
JS
		);

		if ($out === null) {
			return;
		}

		pg_assert_same(array('c-5', 'c-3', 'list', '-1', array('preventScroll' => true)), $out, $name);
	}

	pg_assert_same(3, substr_count($source, ' focus_comment('), 'frontend.src.js: the three controls hand the focus on');
	pg_assert_same(3, substr_count($min, 'pgCF('), 'frontend.min.js: the three controls hand the focus on');
}
