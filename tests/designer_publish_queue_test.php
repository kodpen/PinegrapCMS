<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Publish check's queue (assets/js/pg_publish_queue.js): how
 * many jobs run at once, their order, and that a place is always given
 * back. The script runs under Node; on a machine without Node the runs are
 * skipped.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The decoded JSON lines `$script` prints with out(), the queue loaded;
// null without Node. `job(name)` is a job answered by hand: end[name](got).
function designer_publish_queue_test_run($script)
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	$file = tempnam(sys_get_temp_dir(), 'sdpq') . '.js';
	file_put_contents($file, file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_publish_queue.js') . "\n"
		. 'var began = []; var end = {}; var fail = {}; var now = 0; var most = 0;'
		. 'function job(name) { return function () { began.push(name); now++; most = Math.max(most, now);'
		. ' return new Promise(function (ok, no) { end[name] = function (v) { now--; ok(v); }; fail[name] = function () { now--; no(new Error("x")); }; }); }; }'
		. 'function turn() { return new Promise(function (r) { setTimeout(r, 0); }); }'
		. 'function out(v) { console.log(JSON.stringify(v)); }'
		. "\n(async function () {\n" . $script . "\n})();");
	$lines = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $lines, $code);
	@unlink($file);
	pg_assert_same(0, $code, 'the queue runs: ' . implode("\n", $lines));

	return array_map(function ($line) { return json_decode($line, true); }, $lines);
}

// Never more than the limit at once, in the order they were added; a job
// that ends lets the next one begin, without waiting for its neighbours.
function test_designer_publish_queue_limit_and_order()
{
	$got = designer_publish_queue_test_run('var q = PgPublishQueue.make(4);'
		. '["a","b","c","d","e","f","g"].forEach(function (n) { q.add(job(n)); });'
		. 'await turn(); out(began.slice());'
		. 'end.c(); await turn(); out(began.slice());'
		. 'end.a(); end.b(); await turn(); out(began.slice());'
		. '["d","e","f","g"].forEach(function (n) { end[n](); }); await turn();'
		. 'q.add(job("h")); await turn(); out([began.slice(), most]);');

	if ($got === null) {
		return;
	}

	pg_assert_same(array('a', 'b', 'c', 'd'), $got[0], 'four begin');
	pg_assert_same(array('a', 'b', 'c', 'd', 'e'), $got[1], 'one ended, the next one begins');
	pg_assert_same(array('a', 'b', 'c', 'd', 'e', 'f', 'g'), $got[2]);
	pg_assert_same(array(array('a', 'b', 'c', 'd', 'e', 'f', 'g', 'h'), 4), $got[3], 'an emptied queue takes the next, never more than four at once');
}

// A job that fails, throws or answers nothing gives its place back.
function test_designer_publish_queue_place_given_back()
{
	$got = designer_publish_queue_test_run('var q = PgPublishQueue.make(1);'
		. 'q.add(job("a")); q.add(function () { began.push("thrown"); throw new Error("x"); });'
		. 'q.add(function () { began.push("bare"); }); q.add(job("b"));'
		. 'await turn(); fail.a(); await turn(); await turn(); out(began);');

	if ($got === null) {
		return;
	}

	pg_assert_same(array('a', 'thrown', 'bare', 'b'), $got[0]);
}

// A job nobody waits for any more at its turn never begins, and is told so;
// the next one takes its place.
function test_designer_publish_queue_unwanted()
{
	$got = designer_publish_queue_test_run('var q = PgPublishQueue.make(1); var want = true; var dropped = [];'
		. 'q.add(job("a"));'
		. 'q.add(job("b"), function () { return want; }, function () { dropped.push("b"); });'
		. 'q.add(job("c"), function () { throw new Error("x"); }, function () { dropped.push("c"); });'
		. 'q.add(job("d"), function () { return true; }, function () { dropped.push("d"); });'
		. 'await turn(); want = false; end.a(); await turn(); out([began, dropped]);');

	if ($got === null) {
		return;
	}

	pg_assert_same(array(array('a', 'd'), array('b', 'c')), $got[0]);
}

// A job that answers AGAIN runs once more, after the ones waiting.
function test_designer_publish_queue_again()
{
	$got = designer_publish_queue_test_run('var q = PgPublishQueue.make(1);'
		. 'q.add(job("a")); q.add(job("b"));'
		. 'await turn(); end.a(PgPublishQueue.AGAIN); await turn(); out(began.slice());'
		. 'end.b(); await turn(); out(began.slice());');

	if ($got === null) {
		return;
	}

	pg_assert_same(array('a', 'b'), $got[0]);
	pg_assert_same(array('a', 'b', 'a'), $got[1]);
}
