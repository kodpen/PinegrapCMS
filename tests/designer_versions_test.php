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
	pg_assert_true(strpos($screen, "lang('The layout of the page on the site stays as it is. The design\\'s styles (User Styles, theme, fonts, colours, scripts) go on the site as soon as they are saved.')") !== false, 'with its line under it: the layout waits, the styles do not');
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

// The core's functions between two of its lines, run in Node with `$before`
// (what they read) ahead of `$code`; its `out` comes back decoded. Null when
// Node cannot run.
function designer_versions_core_node($before, $code)
{
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$a = strpos($js, '    // ── What a draft\'s save puts on the site ──');
	$b = ($a !== false) ? strpos($js, '    // Replaces the old isDirty()', $a) : false;
	pg_assert_true($b !== false, 'the functions are in style_designer.src.js');

	if (($b === false) || !function_exists('exec')) {
		return null;
	}

	$out = array();
	$status = 1;
	@exec('node --version 2>&1', $out, $status);
	$file = ($status === 0) ? @tempnam(sys_get_temp_dir(), 'pgversions') : false;

	if ($file === false) {
		return null;
	}

	file_put_contents($file, "function _sdT(s) { return s; }\n" . $before . "\n" . substr($js, $a, $b - $a) . "\nvar out = null;\n" . $code . "\nconsole.log(JSON.stringify(out));");
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $status);
	@unlink($file);
	pg_assert_same(0, $status, 'the Node script runs: ' . implode("\n", array_slice($out, 0, 8)));

	return json_decode(implode("\n", $out), true);
}

// A design's styles are shared by its pages: a draft's save puts a changed
// one on the site at once. What no page of the site loads is no change there.
function test_designer_versions_styles_go_live()
{
	$out = designer_versions_core_node('', "
		var row = function (content, more) { return Object.assign({ id: '1', name: 'a.css', type: 'css', content: content }, more || {}); };
		var text = function (css, more) { return JSON.stringify(Object.assign({ name: 'One', theme_id: '3', style_custom_css: JSON.stringify(css), style_custom_js: '' }, more || {})); };
		var off = function (ref) { return ref === '40' || ref === 'tab:new1'; };
		var base = text([row('x', { pages: ['12'] })]);
		var go = function (now, saved) { return _pgStylesGoLive(now, saved === undefined ? base : saved, off); };
		out = {
			rule: go(text([row('y', { pages: ['12'] })])),
			theme: go(text([row('x', { pages: ['12'] })], { theme_id: '4' })),
			same: go(base),
			named: go(text([row('x', { pages: ['12'] })], { name: 'Two' })),
			unread: go(base, null),
			copyNamed: go(text([row('x', { pages: ['12', '40'], locked: false, module: false })])),
			draftFile: go(text([row('x', { pages: ['12'] }), row('z', { pages: ['40', 'tab:new1'] })])),
			liveFile: go(text([row('x', { pages: ['12'] }), row('z', { pages: ['40', '13'] })])),
			offFile: go(text([row('x', { pages: ['12'] }), row('z', { enabled: false }), row('')])),
			switchedOff: go(text([row('x', { pages: ['12'], enabled: false })])),
			plain: go(JSON.stringify({ style_custom_css: 'b {}' }), JSON.stringify({ style_custom_css: 'a {}' }))
		};");

	if ($out === null) {
		return;
	}

	foreach (array('rule', 'theme', 'liveFile', 'switchedOff', 'plain') as $case) {
		pg_assert_same(true, $out[$case], $case . ' reaches the site');
	}

	foreach (array('same', 'named', 'unread', 'copyNamed', 'draftFile', 'offFile') as $case) {
		pg_assert_same(false, $out[$case], $case . ' changes nothing there');
	}
}

function test_designer_versions_save_says_what_goes_live()
{
	$out = designer_versions_core_node("var _state = null, _design = { styleId: 5 };
		var _pages = [{ page_id: 1, page_draft: 0 }, { page_id: 2, page_draft: 1 }];
		function _pgExperimentOf(p) { return _state; }
		function _pgScheduleDue(p) { return !!p.due; }", "
		var tips = [], said = [];
		var take = function () { tips.push(_pgDraftSaveTip(_pages[1], '')); };
		take();
		_state = { role: 'variant', status: 'draft', held: true }; take();
		_state = { role: 'variant', status: 'running', held: true }; take();
		said.push(_pgDraftSavedText(_pages[1], false, false, false), _pgDraftSavedText(_pages[1], false, false, true));
		_state = null;
		said.push(_pgDraftSavedText(_pages[1], false, false, false), _pgDraftSavedText(_pages[1], true, false, false), _pgDraftSavedText(_pages[1], false, true, false), _pgDraftSavedText(_pages[1], false, false, true), _pgDraftSavedText(_pages[1], true, true, true));
		tips.push(_pgDraftSaveTip(_pages[1], 'Goes on Friday.'));
		_pages[0].page_draft = 1; take();
		_pages[0].page_draft = 0; _design.styleId = 0; take();
		_pages[1].due = true; take();
		out = { tips: tips, said: said };");

	if ($out === null) {
		return;
	}

	$styles = ' Changed pages on the site wait for Publish; the design\'s styles go on the site at once.';
	$draft = 'Saves the design. This page stays a draft, off the site.';
	$running = 'Saves the design. Visitors who get this variant see the change at once.';
	pg_assert_same(array($draft . $styles, $draft . $styles, $running . $styles, 'Saves the design. Goes on Friday.' . $styles, $draft, $draft,
		'Saves the design. The publish time of this page has passed: it goes on the site with this save.'), $out['tips'], 'the button\'s tip');

	$changed = ' The changes to the design\'s styles and settings (such as User Styles, theme, fonts, colours, scripts) are on the site now: every page of the design uses them.';
	$kept = 'Saved. This page is a draft, off the site.';
	$pages = ' New pages that are not drafts are on the site now.';
	$shared = ' The changes to shared components show on every page that uses them.';
	$variant = 'Saved. Visitors who get this variant see it now.';
	pg_assert_same(array($variant, $variant . $changed, $kept, $kept . $pages, $kept . $shared, $kept . $changed, $kept . $pages . $shared . $changed), $out['said'], 'the styles are named only when one changed');
}
