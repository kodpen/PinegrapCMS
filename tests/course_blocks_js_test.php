<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the learner's course blocks script (assets/js/pg_course.js),
 * run in Node: the words a refused "Mark as done" shows and the one retry
 * with a fresh token after the session was renewed.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/course_blocks.php');

// Runs `$code` in Node with pg_course.js's helpers loaded as C; its `out`
// comes back decoded. Null when Node cannot run.
function course_blocks_js_test_node($code)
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

	$file = PG_FUNCTIONS_DIR . '/assets/js/pg_course.js';
	$tmp = @tempnam(sys_get_temp_dir(), 'pgcb');

	if ($tmp === false) {
		return null;
	}

	file_put_contents($tmp, 'var C = require(' . json_encode($file) . "), out = null;\n" . $code . "\nconsole.log(JSON.stringify(out));");
	$out = array();
	@exec('node ' . escapeshellarg($tmp) . ' 2>&1', $out, $status);
	@unlink($tmp);

	pg_assert_same(0, $status, 'the Node script runs: ' . implode("\n", array_slice($out, 0, 8)));

	return json_decode(implode("\n", $out), true);
}

// The fill gets its share, and holds open a bar its theme left without a
// height, at 0% too; a least height the fill already has is kept.
function test_course_blocks_js_fill_holds_the_bar_open()
{
	$res = course_blocks_js_test_node('function f(h, c) { var s = {style: {minHeight: h}}; C.drawFill(s, c); return [s.style.width, s.style.minHeight]; }'
		. ' out = typeof C.drawFill !== "function" ? "missing" : ['
		. ' f("", {done: 0, total: 2}), f("", {done: 1, total: 2}), f("20px", {done: 2, total: 2})];');

	if ($res === null) {
		return;
	}

	pg_assert_same(array(array('0%', '.75rem'), array('50%', '.75rem'), array('100%', '20px')), $res);
}

// A member whose session ended, or whose access ended, is told why the
// press was refused: "Please try again" cannot help them.
function test_course_blocks_js_refusal_words()
{
	$labels = array('Quiz' => 'Q %1', 'Closed' => 'closed', 'Sign in' => 'sign in', 'Access' => 'access', 'Rate' => 'rate', 'Failed' => 'failed');
	$res = course_blocks_js_test_node('var L = ' . json_encode($labels) . '; out = typeof C.refusal !== "function" ? "missing" : ['
		. ' C.refusal(L, {error: "sign_in"}, 401), C.refusal(L, {error: "access"}, 403), C.refusal(L, {error: "quiz", need: 70}, 403),'
		. ' C.refusal(L, {error: "closed"}, 403), C.refusal(L, null, 429), C.refusal(L, {error: "token"}, 403), C.refusal(L, null, 500)];');

	if ($res === null) {
		return;
	}

	pg_assert_same(array('sign in', 'access', 'Q 70', 'closed', 'rate', 'failed', 'failed'), $res);
}

// A press the site firewall (or a busy database) refused says its sentence,
// which names the reason and the reference: "Please try again" would not.
function test_course_blocks_js_refusal_says_the_firewalls_sentence()
{
	$res = course_blocks_js_test_node('var L = {"Rate": "rate", "Failed": "failed"}; out = ['
		. ' C.refusal(L, {status: "error", code: "firewall_refused", error: "Blocked until 10:00.", message: "Blocked until 10:00."}, 403),'
		. ' C.refusal(L, {status: "error", code: "rate_limited", error: "Wait.", message: "Wait."}, 429)];');

	if ($res === null) {
		return;
	}

	pg_assert_same(array('Blocked until 10:00.', 'Wait.'), $res);
}

// A press refused for its token (the session was renewed by "Remember me"
// while the lesson stayed open) is sent once more with a fresh token, and
// only once; no other refusal is sent again.
function test_course_blocks_js_retry_with_new_token()
{
	$res = course_blocks_js_test_node('out = typeof C.retryWithNewToken !== "function" ? "missing" : ['
		. ' C.retryWithNewToken({error: "token"}, false), C.retryWithNewToken({error: "token"}, true),'
		. ' C.retryWithNewToken({error: "sign_in"}, false), C.retryWithNewToken({error: "quiz"}, false), C.retryWithNewToken(null, false)];');

	if ($res === null) {
		return;
	}

	pg_assert_same(array(true, false, false, false, false), $res);
}

// The page gives the script the words of both new refusals.
function test_course_blocks_js_refusal_labels()
{
	$labels = pg_course_blocks_labels();
	pg_assert_true(isset($labels['Sign in']), 'the sign-in refusal has its words');
	pg_assert_true(isset($labels['Access']), 'the ended access has its words');
}

// The pressed button is not disabled while it holds the focus: a browser
// takes the focus from it and Tab starts again at the top of the page.
function test_course_blocks_js_pressed_button_keeps_the_focus()
{
	$res = course_blocks_js_test_node('function b() { var a = {}, c = {}; return { disabled: false, a: a, c: c,'
		. ' setAttribute: function (n, v) { a[n] = v; }, removeAttribute: function (n) { delete a[n]; }, getAttribute: function (n) { return a.hasOwnProperty(n) ? a[n] : null; },'
		. ' classList: { add: function (n) { c[n] = 1; }, remove: function (n) { delete c[n]; } } }; }'
		. ' function say(x) { return [x.disabled, x.a["aria-disabled"] || "", !!x.c.disabled, C.locked(x)]; }'
		. ' var held = b(), other = b(); C.lock(held, true, held); C.lock(other, true, held); out = [say(held), say(other)];'
		. ' C.lock(held, false); C.lock(other, false); out.push(say(held), say(other));');

	if ($res === null) {
		return;
	}

	pg_assert_same(array(false, 'true', true, true), $res[0], 'the focused button is marked, not disabled, and takes no second press');
	pg_assert_same(array(true, '', false, true), $res[1], 'any other is disabled');
	pg_assert_same(array(false, '', false, false), $res[2], 'the marks go with the lock');
	pg_assert_same(array(false, '', false, false), $res[3]);
}

// A lesson taken out of the course or off the site while a member has it open
// is said so, and a draft lesson has a badge of its own.
function test_course_blocks_js_lesson_not_available()
{
	$labels = pg_course_blocks_labels();
	pg_assert_true(isset($labels['Gone'], $labels['Away']), 'both have their words');

	$res = course_blocks_js_test_node('var L = {Gone: "gone", Away: "away", Failed: "failed", Open: "open"};'
		. ' out = [C.refusal(L, {error: "lesson"}, 404), C.refusal(L, {error: "off"}, 404), C.stateText(L, {state: "away"})];');

	if ($res === null) {
		return;
	}

	pg_assert_same(array('gone', 'failed', 'away'), $res);
}

// "Opens on 1 January 2027" on a site whose dates start with the day: an
// English page writes the month first by itself. A language that starts with
// the day or the year keeps its own order.
function test_course_blocks_js_day_follows_the_sites_order()
{
	$res = course_blocks_js_test_node('out = [C.day("2027-01-04", "en", true), C.day("2027-01-04", "en", false), C.day("2027-01-04", "de", true), C.day("2027-01-04", "ja", true), C.day("", "en", true)];');

	if ($res === null) {
		return;
	}

	pg_assert_same('4 January 2027', $res[0], 'day first');
	pg_assert_same('January 4, 2027', $res[1], 'month first');
	pg_assert_same('4. Januar 2027', $res[2], 'German keeps its own form');
	pg_assert_true(strpos($res[3], '2027') === 0, 'the year stays first in Japanese');
	pg_assert_same('', $res[4], 'no day');
}

function test_course_blocks_settings_carry_the_date_order()
{
	pg_assert_same(true, pg_course_blocks_settings('/x', 4, array(), 'day_month')['dayFirst']);
	pg_assert_same(false, pg_course_blocks_settings('/x', 4, array(), 'month_day')['dayFirst']);
}
