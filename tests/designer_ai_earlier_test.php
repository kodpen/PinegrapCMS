<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * "Show earlier" in the Page Design Studio's Assistant tab: the lines of
 * the person's talk before the list's oldest, joined in once, and the cards
 * of the page with them, in assets/js/designer_ai.js
 * (window.PgDesignerAIList). The JavaScript runs in Node; skipped where
 * Node cannot run.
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

// The earlier lines join above the shown ones, oldest first, none twice;
// the next "Show earlier" asks before the new oldest.
function test_designer_ai_earlier_js_lines_joined()
{
	$res = designer_ai_earlier_test_node('var shown = [{ id: 31 }, { id: 35 }, { id: 40 }];'
		. ' var all = L.lines(shown, [{ id: 20 }, { id: 28 }, { id: 31 }]);'
		. ' out = [all.map(function (l) { return l.id; }), all[0].id, L.lines([], []).length, shown.length];');

	if ($res === null) {
		return;
	}

	pg_assert_same(array(20, 28, 31, 35, 40), $res[0], 'joined above, the shown one not twice');
	pg_assert_same(20, $res[1], 'the next read asks before the new oldest');
	pg_assert_same(0, $res[2], 'nothing shown, nothing read: none');
	pg_assert_same(3, $res[3], 'the shown list is not changed in place');
}

// The cards of an earlier page go after the shown ones (newest first).
function test_designer_ai_earlier_js_cards_joined()
{
	$res = designer_ai_earlier_test_node('var all = L.withEarlier([{ id: 40 }, { id: 35 }], [{ id: 35 }, { id: 20 }]);'
		. ' out = all.map(function (r) { return r.id; });');

	if ($res === null) {
		return;
	}

	pg_assert_same(array(40, 35, 20), $res);
}
