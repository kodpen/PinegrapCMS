<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The designer part 'versions' (assets/js/style_designer_versions.js): the
 * rows a started new version adds to the editor's versions block, and the
 * hooks the core gives it (the tab menu, the palette, the Publish sheet's
 * foot). Run in Node where it can.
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

// Runs `$code` with the part's API as `api`; its `out` comes back decoded.
// Null when Node cannot run.
function designer_versions_node($code)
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

	$part = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer_versions.js');
	$kit = 'var K = { _sdT: function (k, v) { var l = Array.isArray(v) ? v : [v]; return String(k).replace(/\{var(?::(\d+))?\}/g, function (m, n) { return String(l[n ? n - 1 : 0]); }); },'
		. ' esc: function (s) { return String(s); } };';
	$file = @tempnam(sys_get_temp_dir(), 'pgversions');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, $kit . "\nvar api = null;\nvar StyleDesigner = { definePart: function (n, f) { api = f(K); } };\n"
		. $part . "\nvar out = null;\n" . $code . "\nconsole.log(JSON.stringify(out));");
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $status);
	@unlink($file);
	pg_assert_same(0, $status, 'the Node script runs: ' . implode("\n", array_slice($out, 0, 8)));

	return json_decode(implode("\n", $out), true);
}

function test_designer_versions_entries()
{
	$out = designer_versions_node('out = api.entries({ bundle_id: 3, draft_page_id: 41, live_page_id: 12, draft_name: "about-copy" }, "about");');

	if ($out === null) {
		return;
	}

	$row = array('bundle_id' => 3, 'draft_page_id' => 41, 'live_page_id' => 12, 'draft_name' => 'about-copy', 'live_name' => 'about');
	pg_assert_same(array('role' => 'version') + $row, $out['41'], 'the draft is the version, naming its live page');
	pg_assert_same(array('role' => 'live') + $row, $out['12'], 'the live page names its draft');
	pg_assert_same(2, count($out), 'two rows, by page id');
}

function test_designer_versions_core_hooks()
{
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$sheet = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_designer_publish.js');
	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/designer_screen.php');

	pg_assert_true(strpos($js, "case 'version':  _pgVersionCall('start', key);") !== false, 'the tab menu starts or opens a version');
	pg_assert_true(strpos($js, "case 'version-discard': _pgVersionCall('discard', key);") !== false, 'the draft\'s tab menu discards it');
	pg_assert_true(strpos($js, "id: 'act_new_version'") !== false, 'the command palette has the row');
	pg_assert_true(strpos($js, "run: function (key) { _pgVersionCall('start', key); }") !== false, 'the Publish sheet\'s bridge runs the part');
	pg_assert_true(strpos($sheet, "act === 'new-version'") !== false, 'the sheet\'s foot button is bound');
	pg_assert_true(strpos($screen, 'data-sdp-act="new-version"') !== false, 'the sheet has the foot button');
	pg_assert_true(strpos($screen, "lang('The page on the site stays as it is.')") !== false, 'with its line under it');
	pg_assert_true(strpos($screen, "'versionsReady' => pg_page_bundles_ready()") !== false, 'the door waits for the upgrade');
}

// Publish from the sheet: the part posts version_publish, says a refusal
// other than a changed live page, and on success closes the draft's tab and
// lays the page as the site has it onto the live tab.
function test_designer_versions_publish()
{
	$part = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer_versions.js');
	$fn = substr($part, strpos($part, 'function publish('));

	pg_assert_contains("K._pgApiPost('version_publish', { page_id: p.page_id, replace: replace ? 1 : 0, session_key: K._collabKey() })", $fn, 'with the editor\'s own lock key');
	pg_assert_contains('if (!res.changed) K.sdToast(', $fn, 'a changed page is asked by the sheet, not toasted');
	$done = substr($part, strpos($part, 'function published('));
	pg_assert_true(strpos($done, 'forget(own)') < strpos($done, 'closeTab(p, own)'), 'the version leaves the state, then its tab');
	pg_assert_contains('layStored(live, sp)', $done);
	pg_assert_contains('publish: publish', $part);
}

// The page laid back onto a live tab (after a publish, or a start that took
// its changes) brings the stored tree's base hash: the bundle rewrote the
// tree, and the tab's old base would refuse its next save as written over
// by somebody else. page_load answers the hash the editor's first load
// gives each page.
function test_designer_versions_lay_takes_the_base_hash()
{
	$part = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer_versions.js');
	$lay = substr($part, strpos($part, 'function layStored('));
	$lay = substr($lay, 0, strpos($lay, "\n    }\n") + 6);

	pg_assert_contains('K._pgContentLay(p, sp.tree || K.createDefaultTree(), sp, true)', $lay);
	pg_assert_contains('p.baseHash = String(sp.baseHash)', $lay);
	pg_assert_contains('layStored(p, got[1])', $part, 'a start lays the stored page the same way');

	$panel = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/panel/designer.php');
	$load = substr($panel, strpos($panel, "case 'page_load':"));
	$load = substr($load, 0, strpos($load, "'page' => \$found"));
	pg_assert_contains("\$found['baseHash'] = pg_page_base_hash(", $load);
}

// "Preview on a phone" asks the window again only when start() ends with
// the version's draft selected: it resolves true then, false otherwise.
function test_designer_versions_start_says_whether_the_draft_opened()
{
	$out = designer_versions_node(
		'var tabs = { p12: { key: "p12", page_id: 12, page_draft: 0 }, p41: { key: "p41", page_id: 41, page_draft: 1 }, p9: { key: "p9", page_id: 9, page_draft: 1 } };'
		. ' K._pgPageByKey = function (k) { return tabs[k] || null; };'
		. ' K._pgVersionOf = function (p) { return p.page_id === 12 ? { role: "live", draft_page_id: 41, live_page_id: 12 } : null; };'
		. ' K.activeKey = "p12"; K._pgTabsSwitch = function (k) { K.activeKey = k; };'
		. ' var got = [], say = console.log; console.log = function () {};'
		. ' api.start("nope").then(function (v) { got.push(v); return api.start("p9"); })'
		. '.then(function (v) { got.push(v); return api.start("p12"); })'
		. '.then(function (v) { got.push(v, K.activeKey); say(JSON.stringify(got)); });'
	);

	if ($out === null && !function_exists('exec')) {
		return;
	}

	pg_assert_same(array(false, false, true, 'p41'), $out, 'no page or a plain draft: false; the open version selected: true');
}

// "Compare with the live page" on a version's tab: the core sends the live
// page it replaces, and the part draws the page on the site from it.
function test_designer_versions_compare_with_the_replaced_page()
{
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$cmp = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer_compare.js');

	pg_assert_contains("case 'compare':  _sdCompareLive(p); break;", $js, 'the tab menu');
	pg_assert_contains('_sdCompareLive(_pgActivePage());', $js, 'the command palette');
	pg_assert_contains('_sdCompareLive(_pgPageByKey(key));', $js, 'the Publish sheet');
	pg_assert_contains("(state === 'live' && changed || state === 'version') && p.page_id > 0", $js, 'a version\'s row of the sheet carries the compare icon');
	pg_assert_contains("var livePageId = parseInt(opts.livePageId, 10) || 0;", $cmp);
	pg_assert_contains('if (w.livePageId > 0) return !!(w.livePage ? L.liveTree(w.livePage.baseline) : w.liveRevisions.length);', $cmp, 'a version has a page on the site');
	pg_assert_contains("K._sdRevisionFetch(w.livePageId, w.liveRevisions[0].revision_no)", $cmp, 'drawn from the live page\'s last revision when its tab is closed');
	pg_assert_contains("var id = (s.kind === 'live' && w.livePageId > 0) ? w.livePageId : w.pageId;", $cmp, 'and rendered as that page');
}

// The files the design keeps to one page follow the version: to its draft
// when it is started, to the live page when it is published.
function test_designer_versions_share_the_page_files()
{
	$part = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer_versions.js');

	pg_assert_contains('shareFiles(p.page_id, res.draft_page_id)', $part, 'at the start');
	pg_assert_contains('shareFiles(own.draft_page_id, own.live_page_id)', $part, 'once published');
}
