<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Publish check part (assets/js/style_designer_publishcheck.js):
 * it is a part of the designer loaded on first use, a page's checks are read
 * into one summary, the answer is kept until the page changes, a page not
 * saved yet is not sent to the server's render, and a check that fails
 * blocks nothing. The part runs under Node with a stand-in kit; on a machine
 * without Node the runs are skipped.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The decoded JSON lines $script prints after the part ran on a stand-in
// kit; null without Node. `api` is the part's entry points, `calls` the
// server calls made, `reply` what seo_check answers.
function designer_publish_check_test_run($script)
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	$dir = PG_FUNCTIONS_DIR . '/assets/js/';
	$js = 'var window = this; var document = {};'
		. 'var factory = null; var StyleDesigner = { definePart: function (n, f) { factory = f; } };'
		. file_get_contents($dir . 'pg_publish_findings.js') . "\n"
		. file_get_contents($dir . 'pg_publish_content.js') . "\n"
		. file_get_contents($dir . 'pg_publish_queue.js') . "\n"
		. 'window.PgPublishQueue = PgPublishQueue; window.PgPublishFindings = PgPublishFindings; window.PgPublishContent = PgPublishContent;'
		. file_get_contents($dir . 'style_designer_publishcheck.js') . "\n"
		. 'var calls = []; var bodies = []; var reply = { status: "success", checks: [{ code: "title_present", status: "fail", label: "The page has no title" }], findings: [], a11y: [], concepts: [] };'
		. 'var pages = {'
		. ' a: { key: "a", page_id: 4, page_name: "Home", tree: { _id: "r", type: "root", props: {}, children: ['
		. '   { _id: "h1", type: "semantic", props: { tag: "h1", text: "Lorem ipsum dolor" }, children: [] },'
		. '   { _id: "e", type: "semantic", props: { tag: "h2", text: "" }, children: [] },'
		. '   { _id: "img", type: "component", props: { componentType: "image", src: "/a.png", width: "", height: "" }, children: [] }] } },'
		. ' b: { key: "b", page_id: 0, page_name: "New", tree: { _id: "r2", type: "root", props: {}, children: [] } } };'
		. 'var K = { _sdT: function (s) { return s; }, esc: function (s) { return s; }, sdToast: function () {},'
		. ' COMPONENTS: { hero: { defaultProps: { title: "Build something amazing today" } } },'
		. ' _sdBlockFamilies: function () { return []; },'
		. ' _pgTabsPersistActive: function () {}, _pgPageByKey: function (k) { return pages[k] || null; },'
		. ' _pgTreeOf: function (p) { return p.tree; }, createDefaultTree: function () { return { type: "root", props: {}, children: [] }; },'
		. ' validateTree: function (t) { return t.children.some(function (c) { return c._id === "e"; }) ? [{ rule: "heading_empty", label: "The heading is empty", node: { _id: "e" } }] : []; },'
		. ' getNodeLabel: function (n) { return n.props.tag; }, edits: [],'
		. ' _sdPageEdit: function (k, fn) { K.edits.push(k); fn(pages[k].tree); return true; },'
		. ' _sdProtoTabs: function () { return []; }, sharedCache: {}, _cfWidgetsOn: function () { return []; }, collectSharedIds: function () {}, prefetchShared: function (ids, cb) { cb(); },'
		. ' _sdSeoCheckBody: function (p) { return { page_id: p.page_id }; },'
		. ' _pgApiPost: function (what, body) { calls.push(what); bodies.push(body); return what === "seo_check" ? Promise.resolve(reply) : Promise.reject(new Error("x")); } };'
		. 'var api = factory(K);'
		// Until then the links could not be read.
		. 'function linksAnswer() { window.PGProtoHotspots = { design: function () { return {}; }, canvasRequest: function () { return { hrefs: [], page_ids: [] }; }, mark: function () { return { pages: [] }; }, canvasMarks: function () { return []; } }; }'
		. 'function out(v) { console.log(JSON.stringify(v)); }'
		. 'function run(keys) { return new Promise(function (r) { var got = {}; api.check(keys, function (k, s) { got[k] = s; if (Object.keys(got).length === keys.length) r(got); }); }); }'
		. "\n" . $script;

	$file = tempnam(sys_get_temp_dir(), 'sdpc') . '.js';
	file_put_contents($file, $js);
	$lines = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $lines, $code);
	@unlink($file);
	pg_assert_same(0, $code, 'the part runs: ' . implode("\n", $lines));

	return array_map(function ($line) { return json_decode($line, true); }, $lines);
}

// The part is a bundle of its own with the finding shape and the content
// check, handed only where the Publish sheet is, and the core hands the
// sheet the check through its bridge.
function test_designer_publish_check_is_a_part()
{
	$parts = pg_designer_parts();
	pg_assert_same('assets/js/style_designer_publishcheck.min.js', $parts['publishcheck']);
	pg_assert_same(array('assets/js/pg_publish_findings.js', 'assets/js/pg_publish_content.js', 'assets/js/pg_publish_queue.js',
		'assets/js/style_designer_publishcheck.js'),
		pg_js_bundles()['assets/js/style_designer_publishcheck.min.js']);

	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/designer_screen.php');
	pg_assert_same('publishcheck', pg_designer_part_files()['publishcheck']['when'], 'handed where the sheet is');
	pg_assert_contains("'publishcheck' => \$access === PG_DESIGNER_ACCESS_FULL && pg_page_draft_ready() && !\$sd_component,", $screen, 'the condition on the screen is the sheet condition');
	pg_assert_false(strpos($screen, 'style_designer_publishcheck') !== false, 'no script tag');

	$js = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	pg_assert_contains("_sdPartCall('publishcheck', 'check', [keys, done, opts])", $js, 'the sheet checks through the part');
	pg_assert_contains("_pgApiPost('seo_check', _sdSeoCheckBody(p, tree))", $js, 'the audit panel sends the same body');
}

// A saved page: the canvas audit, the server's render and the content
// check in one summary; asked again unchanged, the kept answer and no new
// call; changed, checked again. A page not saved yet is not sent to the
// render; the failed links read blocks nothing.
function test_designer_publish_check_runs_and_keeps()
{
	$got = designer_publish_check_test_run('(async function () {'
		. 'var first = await run(["a", "b"]);'
		. 'out([first.a, first.b, calls.slice()]);'
		. 'var before = calls.length; await run(["a"]); out(calls.length > before);'
		. 'linksAnswer(); await run(["a"]); before = calls.length; await run(["a"]); out(calls.length - before);'
		. 'pages.a.page_title = "Home of ACME"; reply = { status: "success", checks: [], findings: [], a11y: [], concepts: [] };'
		. 'var again = await run(["a"]); out([again.a, calls.length - before]);'
		. 'var gone = await run(["zz"]); out(gone.zz);'
		. '})();');

	if ($got === null) {
		return;
	}

	pg_assert_same('block', $got[0][0]['state'], 'the missing title blocks');
	pg_assert_same(1, $got[0][0]['block']);
	pg_assert_same(2, $got[0][0]['look'], 'lorem ipsum and an empty heading left: two to look at');
	pg_assert_same(2, $got[0][0]['groups']['content']);
	pg_assert_same(1, $got[0][0]['failed'], 'the failed links read is counted apart');
	pg_assert_same('block', $got[0][1]['state'], 'a new page without a title is blocked at its first publish too');
	pg_assert_same(1, $got[0][1]['block']);
	pg_assert_same(array('seo_check'), array_values(array_filter($got[0][2], function ($c) { return $c === 'seo_check'; })), 'one render, for the saved page only');
	pg_assert_true($got[1], 'a check without an answer is asked again');
	pg_assert_same(0, $got[2], 'unchanged and answered: no new call');
	pg_assert_same('look', $got[3][0]['state'], 'checked again once the page changed');
	pg_assert_true($got[3][1] > 0);
	pg_assert_same(array('state' => 'failed'), $got[4], 'a page that is gone');
}

// A new page's empty title: the finding of its first publish is the one of
// the next, once the page is saved; filled in, the page is ready.
function test_designer_publish_check_empty_title_same_at_each_publish()
{
	$got = designer_publish_check_test_run('(async function () {'
		. 'var pick = function () { return api.state("b").shown.filter(function (f) { return f.level === "block"; }).map(function (f) { return [f.id, f.text]; }); };'
		. 'await run(["b"]); out(pick()); out(api.state("b").sum.blocks);'
		. 'pages.b.page_id = 9; await run(["b"]); out(pick());'
		. 'pages.b.page_id = 0; pages.b.page_title = "News"; await run(["b"]); out(pick());'
		. '})();');

	if ($got === null) {
		return;
	}

	pg_assert_same(array(array('seo:title_present::0', 'The browser title is empty.')), $got[0], 'not saved yet');
	pg_assert_same(array('seo:title_present::0'), $got[1], 'the sheet is told which findings block');
	pg_assert_same($got[0], $got[2], 'saved');
	pg_assert_same(array(), $got[3], 'filled in');
}

// "Show me" on a finding of the page opens the settings on the tab of its
// field; one without a field opens the page's own tab.
function test_designer_publish_check_show_me_opens_the_fields_tab()
{
	$got = designer_publish_check_test_run('(async function () {'
		. 'var opened = []; K.activeKey = "a"; K._pgTabsSwitch = function (k) { opened.push("tab " + k); };'
		. 'K._pgTabsOpenPageSettings = function (pane, field) { opened.push(pane + ":" + field); };'
		. '["title_present", "desc_present", "keywords", "a11y_landmark"].forEach(function (c) { api.go("a", { code: c, node: "" }); });'
		. 'api.go("b", { code: "title_present", node: "" });'
		. 'out(opened);'
		. '})();');

	if ($got === null) {
		return;
	}

	pg_assert_same(array('seo:pg_page_title', 'seo:pg_page_meta_description', 'page:pg_search_keywords', 'page:', 'tab b', 'seo:pg_page_title'), $got[0]);
}

// The Publish check asks seo_check for the weight; its findings go to the
// Weight group. "Fix" changes the page's tree as one edit and the count
// drops at once; "Undo" puts it back; "Ignore" keeps the reason on the tree's
// root and takes the finding out of the count. Neither makes the check run
// again.
function test_designer_publish_check_fix_undo_and_ignore()
{
	$got = designer_publish_check_test_run('(async function () {'
		. 'reply.weight = { bytes: { markup: 1, styles: 2, scripts: 3, images: 4, total: 10 }, budget: { markup: 9, styles: 9, scripts: 9, images: 9, total: 9 },'
		. ' grades: { state: "amber", measures: {} }, unused: [], sizes: { img: [200, 80] },'
		. ' findings: [{ id: "weight:img_no_size:img:0", source: "weight", code: "img_no_size", group: "weight", level: "look", text: "No size", node: "img", count: 1 }] };'
		. 'linksAnswer(); var first = await run(["a"]); out([first.a, bodies[0].weight]);'
		. 'var ids = {}; api.state("a").shown.forEach(function (f) { ids[f.code] = f.id; });'
		. 'out(api.fix("a", ids.heading_empty)); var tr = pages.a.tree;'
		. 'out([tr.children.map(function (c) { return c._id; }), api.state("a").sum.look, api.state("a").fixed.length, K.edits.length]);'
		. 'out(api.undo("a", ids.heading_empty)); out([tr.children.map(function (c) { return c._id; }), api.state("a").sum.look]);'
		. 'out(api.fix("a", ids.img_no_size)); out([tr.children[2].props.width, tr.children[2].props.height]);'
		. 'out([api.ignore("a", ids.sample_text, "Kept on purpose"), tr.props._pcIgnored, api.state("a").sum.look, api.state("a").ignored.length]);'
		. 'out(api.ignore("a", ids.title_present, "no"));'
		. 'var n = calls.length; await run(["a"]); out(calls.length === n);'
		. 'out([api.unignore("a", ids.sample_text), tr.props._pcIgnored, api.state("a").sum.look]);'
		. '})();');

	if ($got === null) {
		return;
	}

	pg_assert_same(1, $got[0][0]['groups']['weight'], 'the weight is measured');
	pg_assert_same(3, $got[0][0]['look'], 'sample words, empty heading, picture without size');
	pg_assert_same(1, $got[0][1], 'seo_check is asked for the weight');
	pg_assert_same(true, $got[1]);
	pg_assert_same(array(array('h1', 'img'), 2, 1, 1), $got[2], 'the empty heading is gone, one edit');
	pg_assert_same(true, $got[3]);
	pg_assert_same(array(array('h1', 'e', 'img'), 3), $got[4], 'undone: back in its place');
	pg_assert_same(true, $got[5]);
	pg_assert_same(array('200', '80'), $got[6], 'the picture got its own width and height');
	pg_assert_same(true, $got[7][0]);
	pg_assert_same(array('content:sample_text:h1:0' => 'Kept on purpose'), $got[7][1], 'the reason is kept on the page');
	pg_assert_same(1, $got[7][2]);
	pg_assert_same(1, $got[7][3]);
	pg_assert_same(false, $got[8], 'a blocking finding is not ignored');
	pg_assert_same(true, $got[9], 'no new check after a fix or an ignore');
	pg_assert_same(array(true, null, 2), $got[10], 'stopped: the root keeps no empty list');
}

// The core hands the part a page edit (one undo step on any page) and the
// sheet a way to redraw a row's result; Show me opens the page's settings
// for a finding of the page.
function test_designer_publish_check_editor_wiring()
{
	$js = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	pg_assert_contains('function _sdPageEdit(key, fn)', $js);
	pg_assert_contains('_sdPageEdit: _sdPageEdit,', $js);
	pg_assert_contains('_pgTabsOpenPageSettings: _pgTabsOpenPageSettings,', $js);

	$sheet = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_designer_publish.js');
	pg_assert_contains('update: update', $sheet);

	// The card over the canvas: an Escape in a window over it is that
	// window's, and Page Settings closed gives the focus to the card.
	$part = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer_publishcheck.js');
	pg_assert_contains("e.target.closest('dialog[open]'))) _pcWalkOff();", $part);
	pg_assert_contains("pgUI.dialog.on(settings, 'hidden', function () {", $part);
}

// A missing H1: "Make it the H1" sets the chosen heading's level (the first
// of the page's headings unless another is chosen) in one page edit, the
// card turns into its "Fixed" line, and Undo puts the level back. A page
// with no heading has no fix: "Show me".
function test_designer_publish_check_h1_fix()
{
	$got = designer_publish_check_test_run('(async function () {'
		. 'pages.c = { key: "c", page_id: 7, page_name: "Sale", tree: { _id: "r3", type: "root", props: {}, children: ['
		. ' { _id: "s", type: "shared_ref", props: { sharedId: 2 }, children: [] },'
		. ' { _id: "t", type: "content", props: { contentType: "heading", tag: "h3", text: "Summer sale" }, children: [] },'
		. ' { _id: "u", type: "content", props: { contentType: "heading", tag: "h4", text: "How it works" }, children: [] }] } };'
		. 'pages.d = { key: "d", page_id: 8, page_name: "Bare", tree: { _id: "r4", type: "root", props: {}, children: [] } };'
		. 'var noH1 = function (t) { return JSON.stringify(t).indexOf("\"h1\"") === -1 ? [{ rule: "h1_missing", label: "The page has no H1", seo: "h1_missing" }] : []; };'
		. 'K.validateTree = noH1; reply.checks = [];'
		. 'await run(["c", "d"]);'
		. 'var id = api.state("c").shown.filter(function (f) { return f.code === "h1_missing"; })[0].id;'
		. 'api.choose("c", "u");'
		. 'var n = K.edits.length;'
		. 'out([api.fix("c", id), pages.c.tree.children[1].props.tag, pages.c.tree.children[2].props.tag, K.edits.length - n, api.state("c").fixed.length]);'
		. 'out([api.undo("c", id), pages.c.tree.children[2].props.tag, api.state("c").fixed.length]);'
		. 'var did = api.state("d").shown.filter(function (f) { return f.code === "h1_missing"; })[0].id;'
		. 'out(api.fix("d", did));'
		. '})();');

	if ($got === null) {
		return;
	}

	pg_assert_same(array(true, 'h3', 'h1', 1, 1), $got[0], 'the chosen heading is the H1, one edit, a Fixed line');
	pg_assert_same(array(true, 'h4', 0), $got[1], 'undone: its level is back');
	pg_assert_same(false, $got[2], 'no heading on the page: nothing to fix');
}

// The checks below answer seo_check by hand: `held` is the list of the
// open requests, [page id, answer]; ten saved pages p1 to p10.
function designer_publish_check_test_queue($script)
{
	return designer_publish_check_test_run('var held = []; var most = 0;'
		. 'for (var i = 1; i <= 10; i++) pages["p" + i] = { key: "p" + i, page_id: 100 + i, page_name: "P" + i, page_title: "P" + i, tree: { _id: "r" + i, type: "root", props: {}, children: [] } };'
		. 'reply = { status: "success", checks: [], findings: [], a11y: [], concepts: [] };'
		. 'linksAnswer();'
		. 'K._pgApiPost = function (what, body) { return new Promise(function (ok, no) { held.push([body.page_id, ok, no]); most = Math.max(most, held.length); }); };'
		. 'function open() { return held.map(function (h) { return h[0] - 100; }); }'
		. 'function answer(n, v) { var h = held.filter(function (x) { return x[0] === 100 + n; })[0]; held.splice(held.indexOf(h), 1); if (v === "no") h[2](new Error("x")); else h[1](v || reply); return turn(); }'
		. 'function turn() { return new Promise(function (r) { setTimeout(r, 0); }); }'
		// A request left open keeps its timer, which would hold the run.
		. '(async function () {' . $script . '})().then(function () { process.exit(0); });');
}

// Ten pages: four are asked about at once, each answer is handed on as it
// comes and lets the next page begin, and the sheet is told which waits.
function test_designer_publish_check_four_at_a_time()
{
	$got = designer_publish_check_test_queue('var done = []; var told = [];'
		. 'var keys = Object.keys(pages).filter(function (k) { return k.charAt(0) === "p"; });'
		. 'api.check(keys, function (k, s) { done.push(k + ":" + s.state); }, { state: function (k, s) { told.push(k + ":" + s); } });'
		. 'await turn(); out([open(), done, told]);'
		. 'await answer(3); out([open(), done]);'
		. 'while (held.length) await answer(open()[0]);'
		. 'out([done.length, most]);');

	if ($got === null) {
		return;
	}

	pg_assert_same(array(array(1, 2, 3, 4), array(), array('p1:run', 'p2:run', 'p3:run', 'p4:run')), $got[0], 'four begin');
	pg_assert_same(array(array(1, 2, 4, 5), array('p3:ready')), $got[1], 'the answer is there at once, the fifth page begins');
	pg_assert_same(array(10, 4), $got[2], 'every page is answered, never more than four at once');
}

// A page changed while it is asked about is asked again, and its old answer
// is written nowhere; one changed while it waits is read at its turn; one
// closed while it runs or waits is not checked and holds no place.
function test_designer_publish_check_changed_or_gone_page()
{
	$got = designer_publish_check_test_queue('var done = {}; var count = {};'
		. 'var keys = ["p1","p2","p3","p4","p5","p6"];'
		. 'api.check(keys, function (k, s) { done[k] = s.state; count[k] = (count[k] || 0) + 1; });'
		. 'await turn(); pages.p1.tree.children.push({ _id: "e", type: "semantic", props: { tag: "h2", text: "" }, children: [] });'
		. 'pages.p5.tree.children.push({ _id: "e", type: "semantic", props: { tag: "h2", text: "" }, children: [] });'
		. 'delete pages.p2; delete pages.p6;'
		. 'await answer(1); out(done.p1 || "none");'
		. 'await answer(2); while (held.length) await answer(open()[0]);'
		. 'out(done); out(count);');

	if ($got === null) {
		return;
	}

	pg_assert_same('none', $got[0], 'the answer of the page as it was is not written');
	ksort($got[1]);
	pg_assert_same(array('p1' => 'look', 'p2' => 'failed', 'p3' => 'ready', 'p4' => 'ready', 'p5' => 'look', 'p6' => 'failed'), $got[1]);
	pg_assert_same(array(1, 1, 1, 1, 1, 1), array_values($got[2]), 'one answer a page');
}

// A page that changes at every answer ends as not checked instead of being
// asked about for ever.
function test_designer_publish_check_keeps_changing()
{
	$got = designer_publish_check_test_queue('var done = []; var asked = 0;'
		. 'api.check(["p1"], function (k, s) { done.push(s.state); });'
		. 'await turn(); while (held.length && asked < 20) { asked++; pages.p1.page_title = "T" + asked; await answer(1); }'
		. 'out([done, asked, api.findings("p1") === null]);');

	if ($got === null) {
		return;
	}

	pg_assert_same(array(array('failed'), 3, true), $got[0]);
}

// A check started again while one runs joins it: one request a page, both
// answered. "Check again" (forget()) makes the running one old.
function test_designer_publish_check_started_again()
{
	$got = designer_publish_check_test_queue('var one = []; var two = [];'
		. 'api.check(["p1", "p2"], function (k) { one.push(k); });'
		. 'await turn(); api.check(["p1", "p2"], function (k) { two.push(k); });'
		. 'await turn(); out(open());'
		. 'await answer(1); out([one, two]);'
		. 'api.forget(["p2"]); await answer(2); out([one, two, open()]);'
		. 'await answer(2); out([one, two, open()]);');

	if ($got === null) {
		return;
	}

	pg_assert_same(array(1, 2), $got[0], 'no page is asked about twice');
	pg_assert_same(array(array('p1'), array('p1')), $got[1], 'both checks are answered');
	pg_assert_same(array(array('p1'), array('p1'), array(2)), $got[2], 'forgotten while it ran: asked again');
	pg_assert_same(array(array('p1', 'p2'), array('p1', 'p2'), array()), $got[3]);
}

// The sheet closed: the waiting pages are not asked about, the running ones
// end, and the next check begins at once.
function test_designer_publish_check_nobody_waits()
{
	$got = designer_publish_check_test_queue('var up = true; var done = [];'
		. 'api.check(["p1","p2","p3","p4","p5","p6"], function (k) { done.push(k); }, { wanted: function () { return up; } });'
		. 'await turn(); up = false; for (var n = 1; n <= 4; n++) await answer(n);'
		. 'out([open(), done]);'
		. 'api.check(["p5"], function (k) { done.push(k); }); await turn(); out(open());');

	if ($got === null) {
		return;
	}

	pg_assert_same(array(), $got[0][0], 'the fifth and the sixth never began');
	pg_assert_same(array(5), $got[1], 'a page left behind can be checked again');
}

// A check whose answer did not come (the request failed, or the server
// answered with something else) is not clean: its page says so and is asked
// about again by the next check, while an answered page keeps its answer. A
// draft that did not render is another thing and is not asked again alone.
function test_designer_publish_check_unanswered_is_not_clean()
{
	$got = designer_publish_check_test_queue('var done = {};'
		. 'var ask = function (o) { api.check(["p1", "p2", "p3", "p4"], function (k, s) { done[k] = [s.state, s.unread, s.unrendered]; }, o); return turn(); };'
		. 'await ask(); await answer(1, "no"); await answer(2, { status: "error", message: "The server is busy." });'
		. 'await answer(3, { status: "success", checks: [], findings: [], a11y: null, concepts: [], weight: false }); await answer(4);'
		. 'out(done);'
		. 'await ask({ kept: true }); out(open());'
		. 'await ask(); out(open());'
		. 'await answer(1); await answer(2); out(done);'
		. 'api.check(["p3"], function () {}, { fresh: true }); await turn(); out(open());');

	if ($got === null) {
		return;
	}

	pg_assert_same(array('unread', 2, 0), $got[0]['p1'], 'the request failed');
	pg_assert_same(array('unread', 2, 0), $got[0]['p2'], 'the server refused');
	pg_assert_same(array('unread', 0, 1), $got[0]['p3'], 'the draft did not render');
	pg_assert_same(array('ready', 0, 0), $got[0]['p4']);
	pg_assert_same(array(), $got[1], 'the card over the canvas goes on with what is known');
	pg_assert_same(array(1, 2), $got[2], 'the next check asks about the unanswered ones only');
	pg_assert_same(array('ready', 0, 0), $got[3]['p1'], 'answered now');
	pg_assert_same(array(3), $got[4], '"Check again" asks whatever is kept');
}
