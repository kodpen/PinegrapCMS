<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a Page Design Studio save on a slow line: what is changed
 * while the save is on its way was not in it, so the page (or the design's
 * settings) stays unsaved after it (_pgSentMark(), _pgChangedSince() and
 * _pgKeepUnsaved() in assets/js/style_designer.src.js). The Node part is
 * skipped without Node.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/workspace_agent_card_js_test.php');

function _test_dssl_source()
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
}

function test_designer_save_slow_line_keeps_later_changes_unsaved()
{
	$js = '';

	foreach (array('_pgStateOf', '_pgSentMark', '_pgChangedSince', '_pgKeepUnsaved') as $name) {
		$js .= preg_match('/\n    function ' . $name . '\([^)]*\) \{\n.*?\n    \}\n/s', _test_dssl_source(), $match) ? $match[0] : '';
		pg_assert_contains('function ' . $name . '(', $js);
	}

	$seen = workspace_agent_card_js_test_node('process.on("uncaughtException", function (e) { console.log(JSON.stringify({ error: String(e) })); process.exit(0); });

var _pages = [{ key: "a", text: "one", baseline: "" }, { key: "b", text: "two", baseline: "" }];
var style = "s1", _styleBaseline = "", drawn = 0;
function _pgActivePage() { return _pages[0]; }
function _pgReadFieldsIntoPage() {}
function _pgBaselineOf(p) { return p.text; }
function _pgStyleJSON() { return style; }
function _pgTabsRender() { drawn++; }
function _pgSyncDraftBox() {}
// What _pgTabsAfterSave() does with the baselines.
function saved() { _pages.forEach(function (p) { p.baseline = _pgBaselineOf(p); }); _styleBaseline = _pgStyleJSON(); }
function dirty() { return _pages.map(function (p) { return p.text !== p.baseline; }).concat(style !== _styleBaseline); }
' . $js . '
function run(meanwhile) { var mark = _pgSentMark(); meanwhile(); var changed = _pgChangedSince(mark); saved(); _pgKeepUnsaved(changed); return dirty(); }
var quiet = run(function () {});
var page = run(function () { _pages[1].text = "two and more"; });
var look = run(function () { style = "s2"; });
var gone = run(function () { _pages.pop(); });
// The answer puts the page on the site as sent; it was made a draft and renamed since.
_pages = [{ key: "a", text: "one", page_id: 5, page_name: "old", page_draft: 0, page_publish_at: "x" }];
var mark = _pgSentMark();
_pages[0].text = "two"; _pages[0].page_name = "new"; _pages[0].page_draft = 1;
var changed = _pgChangedSince(mark);
_pages[0].page_draft = 0; _pages[0].page_publish_at = ""; _pages[0].savedName = "new";
_pgKeepUnsaved(changed);
var state = [_pages[0].page_draft, _pages[0].page_publish_at, _pages[0].savedName];
console.log(JSON.stringify([quiet, page, look, gone, state]));');

	if ($seen !== null) {
		pg_assert_same(array(array(false, false, false), array(false, true, false), array(false, false, true), array(false, false), array(1, '', 'old')), $seen);
	}
}

function test_designer_save_slow_line_is_asked_around_the_reply()
{
	$source = _test_dssl_source();
	$sent = strpos($source, 'var _asSent = _pgSentMark();');
	$changed = strpos($source, 'var _changedOn = _pgChangedSince(_asSent);');
	$reply = strpos($source, '_pgTabsAfterSave(data);', (int) $changed);
	$kept = strpos($source, '_pgKeepUnsaved(_changedOn);');

	pg_assert_true(($sent !== false) && ($sent < $changed) && ($changed < $reply) && ($reply < $kept), 'marked with the save, compared before the reply is taken in, kept after it');
}
