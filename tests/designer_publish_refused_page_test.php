<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a page the server refused while others were published in the
 * same save (_pgSetDraft() in assets/js/style_designer.src.js): it goes back
 * to the state it had and stays unsaved. The functions are cut out of the
 * script and run under Node (skipped without Node).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');

// Publishes the drafts a, b and c with an answer that took a, refused b (no
// state) and wrote c but left it a draft. As _pgTabsAfterSave() does, the
// baseline of the written ones is renewed before onSuccess runs.
function test_designer_publish_refused_page_stays_unsaved()
{
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$from = strpos($js, '    function _pgSetDraft(keys, on, hold, report) {');
	$to = ($from !== false) ? strpos($js, '    // The draft switch of Page Settings shows the active page;', $from) : false;
	$ask = strpos($js, '    function _pgSaveRefused(data, keys) {');
	$end = ($ask !== false) ? strpos($js, "\n    }\n", $ask) : false;
	pg_assert_true(($to !== false) && ($end !== false), 'the functions are in style_designer.src.js');

	$out = array();
	$status = 1;

	if (($to === false) || ($end === false) || !function_exists('exec')) {
		return;
	}

	@exec('node --version 2>&1', $out, $status);
	$file = ($status === 0) ? @tempnam(sys_get_temp_dir(), 'pgrefused') : false;

	if ($file === false) {
		return;
	}

	file_put_contents($file, '
		var _sdT = function (s) { return s; }, esc = _sdT, sdToast = function () {};
		var _sharedLoadInFlight = 0, _collab = { mayEdit: true };
		function _pgDraftsCanChange() { return true; }
		function _pgTabsPersistActive() {} function _pgSyncDraftBox() {} function _pgTabsRender() {} function _pgActivePage() {}
		function _pgExperimentHeld() { return false; }
		function _pgSaveHoldNow() { return []; }
		function _pgBaselineOf(p) { return p.text + "|" + p.page_draft; }
		function page(key) { var p = { key: key, page_id: 1, text: "old", page_draft: 1, page_publish_at: "" }; p.baseline = _pgBaselineOf(p); p.text = "new"; return p; }
		var _pages = [page("a"), page("b"), page("c")];
		function _pgPageByKey(k) { return _pages.filter(function (p) { return p.key === k; })[0]; }
		function saveAjax(opts) {
			_pages[0].baseline = _pgBaselineOf(_pages[0]);
			_pages[2].page_draft = 1; _pages[2].baseline = _pgBaselineOf(_pages[2]);
			opts.onSuccess({ pages: [{ key: "a", page_id: 1, draft: 0 }, { key: "b", page_id: 1 }, { key: "c", page_id: 1, draft: 1 }] });
		}
		' . substr($js, $ask, $end - $ask + 7) . substr($js, $from, $to - $from) . '
		_pgSetDraft(["a", "b", "c"], false, []);
		console.log(JSON.stringify(_pages.map(function (p) { return [p.key, p.page_draft, _pgBaselineOf(p) !== p.baseline]; })));');
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $status);
	@unlink($file);
	pg_assert_same(0, $status, implode("\n", array_slice($out, 0, 8)));

	pg_assert_same(array(
		array('a', 0, false),
		array('b', 1, true),
		array('c', 1, false),
	), json_decode(implode("\n", $out), true), 'key, draft, unsaved');
}
