<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * "Show earlier" in the Page Design Studio's Assistant tab: the page of
 * requests before the list's oldest card and whether more are left
 * (pg_design_ai_requests_cut()), and the list's pure rules in
 * assets/js/designer_ai.js (window.PgDesignerAIList): the earlier cards
 * joined in, the oldest asked before, the "New conversation" dividers in
 * their places. The JavaScript part runs in Node; skipped where Node
 * cannot run.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/designer_ai.php');

function designer_ai_earlier_test_rows($from, $to)
{
	$rows = array();

	for ($id = $from; $id >= $to; $id--) {
		$rows[] = array('id' => $id);
	}

	return $rows;
}

// A read of one past the page: the 10 before, and more are left.
function test_designer_ai_earlier_cut_more_left()
{
	$cut = pg_design_ai_requests_cut(designer_ai_earlier_test_rows(30, 20), 10);

	pg_assert_same(10, count($cut['rows']), 'the 10 before');
	pg_assert_same(30, $cut['rows'][0]['id'], 'newest first');
	pg_assert_same(21, $cut['rows'][9]['id'], 'the tenth');
	pg_assert_true($cut['more'], 'one is left: the row stays');
}

// Exactly 10, or fewer, left: none more, the row goes.
function test_designer_ai_earlier_cut_none_left()
{
	$cut = pg_design_ai_requests_cut(designer_ai_earlier_test_rows(10, 1), 10);

	pg_assert_same(10, count($cut['rows']), 'all 10');
	pg_assert_false($cut['more'], 'exactly ten: none left');

	$cut = pg_design_ai_requests_cut(designer_ai_earlier_test_rows(3, 1), 10);

	pg_assert_same(3, count($cut['rows']), 'the three there are');
	pg_assert_false($cut['more'], 'fewer: none left');

	$cut = pg_design_ai_requests_cut(array(), 10);

	pg_assert_same(array(), $cut['rows'], 'nothing');
	pg_assert_false($cut['more'], 'nothing left');
}

// Runs `$code` in Node with window.PgDesignerAIList loaded as L; its `out`
// comes back decoded. Null when Node cannot run.
function designer_ai_earlier_test_node($code)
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

	$file = PG_FUNCTIONS_DIR . '/assets/js/designer_ai.js';
	pg_assert_true(is_file($file), 'designer_ai.js exists');

	if (!is_file($file)) {
		return null;
	}

	// No editor: the file stops at its guard, after the list's rules.
	$script = "var window = {}, document = {};\n"
		. file_get_contents($file) . "\n"
		. "var L = window.PgDesignerAIList, out = null;\n"
		. $code . "\n"
		. 'console.log(JSON.stringify(out));';

	$tmp = @tempnam(sys_get_temp_dir(), 'pgai');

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

// The earlier cards go after the shown ones (newest first), none twice; the
// next "Show earlier" asks before the new oldest.
function test_designer_ai_earlier_js_joined()
{
	$res = designer_ai_earlier_test_node('var shown = [{ id: 40 }, { id: 35 }, { id: 31 }];'
		. ' var all = L.withEarlier(shown, [{ id: 31 }, { id: 28 }, { id: 20 }]);'
		. ' out = [all.map(function (r) { return r.id; }), L.oldest(shown), L.oldest(all), L.oldest([]), shown.length];');

	if ($res === null) {
		return;
	}

	pg_assert_same(array(40, 35, 31, 28, 20), $res[0], 'joined below, the shown one not twice');
	pg_assert_same(31, $res[1], 'asked before the oldest shown');
	pg_assert_same(20, $res[2], 'then before the new oldest');
	pg_assert_same(0, $res[3], 'nothing shown: nothing to ask before');
	pg_assert_same(3, $res[4], 'the shown list is not changed in place');
}

// A mark older than every shown card waits; once the earlier cards are in,
// it is drawn above the first card asked after it.
function test_designer_ai_earlier_js_dividers_in_place()
{
	$res = designer_ai_earlier_test_node('var marks = [{ after: 25, at: 1 }, { after: 33, at: 2 }, { after: 50, at: 3 }];'
		. ' var shown = [{ id: 40 }, { id: 35 }, { id: 31 }];'
		. ' var all = L.withEarlier(shown, [{ id: 28 }, { id: 20 }]);'
		. ' function keys(list) { var s = L.separators(list.slice().reverse(), marks), k = Object.keys(s).sort(); return k.map(function (x) { return [Number(x), s[x].at]; }); }'
		. ' out = [keys(shown), keys(all)];');

	if ($res === null) {
		return;
	}

	pg_assert_same(array(array(0, 3), array(35, 2)), $res[0], 'before: the mark older than every card is left out');
	pg_assert_same(array(array(0, 3), array(28, 1), array(35, 2)), $res[1], 'after: above request 28, the others where they were');
}

// Two marks in one gap are one row.
function test_designer_ai_earlier_js_one_row_a_gap()
{
	$res = designer_ai_earlier_test_node('var s = L.separators([{ id: 10 }, { id: 20 }], [{ after: 12, at: 1 }, { after: 15, at: 2 }]);'
		. ' out = Object.keys(s).map(function (k) { return [Number(k), s[k].at]; });');

	if ($res === null) {
		return;
	}

	pg_assert_same(array(array(20, 2)), $res);
}
