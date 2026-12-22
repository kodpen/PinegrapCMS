<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The visual designer's canvas bar in three zones (assets/js/
 * style_designer.src.js, createCanvasIframe()): the View menu's badge counts
 * the switches that are on (_sdCanvasBarBadge()), the bar folds by its own
 * width in a fixed order (_sdCanvasBarFold()), every id the handlers and
 * shortcuts reach stays, and Prototype mode puts the Prototype view's
 * controls in the same bar. The pure functions run under Node; skipped where
 * there is no Node.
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

function designer_canvas_bar_source()
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
}

// One function of style_designer.js, from its declaration to its closing
// brace.
function designer_canvas_bar_fn($js, $name)
{
	$start = strpos($js, "\n    function " . $name . '(');
	$end = ($start === false) ? false : strpos($js, "\n    }\n", $start);

	return (($start === false) || ($end === false)) ? '' : substr($js, $start, $end - $start + 6);
}

// Runs `$expr` for each case with `c` bound to it, after the named
// functions, and returns the decoded results. Null without Node.
function designer_canvas_bar_node($names, $cases, $expr)
{
	if (!function_exists('exec')) {
		return null;
	}

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	$js = designer_canvas_bar_source();
	$code_js = '';

	foreach ($names as $name) {
		$fn = designer_canvas_bar_fn($js, $name);

		if (!pg_assert_true($fn !== '', 'style_designer.js has ' . $name . '()')) {
			return null;
		}

		$code_js .= $fn . "\n";
	}

	$file = tempnam(sys_get_temp_dir(), 'pgcbar');
	file_put_contents($file, $code_js
		. 'var cases = ' . json_encode($cases) . ';' . "\n"
		. 'console.log(JSON.stringify(cases.map(function (c) { return ' . $expr . '; })));' . "\n");
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);
	pg_assert_same(0, $code, 'the Node script runs: ' . implode("\n", array_slice($out, 0, 8)));
	$res = json_decode(implode("\n", $out), true);

	return is_array($res) ? $res : null;
}

function test_designer_canvas_bar_badge_counts_switches_on()
{
	$res = designer_canvas_bar_node(array('_sdCanvasBarBadge'), array(
		array(),
		array(array('on' => false, 'shown' => true), array('on' => false, 'shown' => true)),
		array(array('on' => true, 'shown' => true), array('on' => false, 'shown' => true), array('on' => true, 'shown' => true)),
		// A switch an e-mail design does not offer (animations) is not
		// counted, even when it was left on.
		array(array('on' => true, 'shown' => true), array('on' => true, 'shown' => false)),
		array(array('on' => true, 'shown' => true), array('on' => true, 'shown' => true), array('on' => true, 'shown' => true), array('on' => true, 'shown' => true)),
	), '_sdCanvasBarBadge(c)');

	if ($res === null) {
		return;
	}

	pg_assert_same(array(0, 0, 2, 1, 4), $res, 'the badge is the number of shown switches that are on');
}

function test_designer_canvas_bar_fold_order_by_width()
{
	// needs[level]: the bar's width at each fold level. 0 everything,
	// 1 without the width text, 2 the sizes folded into one list,
	// 3 the labels gone too.
	$needs = array(1015, 940, 830, 610);
	$res = designer_canvas_bar_node(array('_sdCanvasBarFold'), array(
		array('w' => 1200, 'n' => $needs),
		array('w' => 1015, 'n' => $needs),
		array('w' => 1014, 'n' => $needs),
		array('w' => 930, 'n' => $needs),
		array('w' => 830, 'n' => $needs),
		array('w' => 700, 'n' => $needs),
		array('w' => 390, 'n' => $needs),
		// Not measured yet (a hidden bar): nothing folds.
		array('w' => 0, 'n' => $needs),
		array('w' => 500, 'n' => array()),
	), '_sdCanvasBarFold(c.w, c.n)');

	if ($res === null) {
		return;
	}

	pg_assert_same(0, $res[0], 'a wide bar folds nothing');
	pg_assert_same(0, $res[1], 'a bar exactly as wide as it needs folds nothing');
	pg_assert_same(1, $res[2], 'the width text goes first');
	pg_assert_same(2, $res[3], 'then the sizes fold into one list (930 px: the drawing\'s width)');
	pg_assert_same(2, $res[4], 'the sizes stay folded while that is enough');
	pg_assert_same(3, $res[5], 'then the labels go');
	pg_assert_same(3, $res[6], 'narrower still, the last level stays and the bar wraps');
	pg_assert_same(0, $res[7], 'an unmeasured bar folds nothing');
	pg_assert_same(0, $res[8], 'no measures, no fold');
}

function test_designer_canvas_bar_keeps_ids_and_names_switches()
{
	$js = designer_canvas_bar_source();
	$bar = designer_canvas_bar_fn($js, 'createCanvasIframe');

	pg_assert_true($bar !== '', 'style_designer.js has createCanvasIframe()');

	foreach (array('sd-vb-zoom-out', 'sd-vb-zoom-label', 'sd-vb-zoom-in', 'sd-vb-outline', 'sd-vb-theme', 'sd-vb-grid', 'sd-vb-motion', 'sd-vb-find', 'sd-vb-snapshots', 'sd-vb-proto', 'sd-bp-label', 'sd-vb-view', 'sd-vb-design', 'sd-vb-fit') as $id) {
		pg_assert_contains('id="' . $id . '"', $bar, 'the bar has #' . $id);
	}

	foreach (array('sd-vb-outline', 'sd-vb-theme', 'sd-vb-grid', 'sd-vb-motion', 'sd-vb-guides') as $id) {
		pg_assert_true((bool) preg_match('/id="' . $id . '" role="menuitemcheckbox"/', $bar), '#' . $id . ' is a switch row of the View menu');
	}

	$theme = designer_canvas_bar_fn($js, 'applyCanvasTheme');
	pg_assert_true(strpos($theme, "_sdT('Light')") === false, 'the Dark canvas switch never names the state as Light');
	$motion = designer_canvas_bar_fn($js, '_sdSyncMotionButton');
	pg_assert_true(strpos($motion, "_sdT('Pause animations')") === false, 'the Play animations switch keeps its name');
}

// Fit scales the frame (the canvas keeps its width, so Bootstrap keeps the
// breakpoint); what the editor draws in its own document from the frame's
// position takes the scale or is hidden while fitted.
function test_designer_canvas_bar_fit_scales_the_frame()
{
	$js = designer_canvas_bar_source();
	$apply = designer_canvas_bar_fn($js, '_sdFitApply');
	pg_assert_contains("wrap.style.transform = 'scale(' + s + ')';", $apply, 'Fit scales the frame, it does not zoom the canvas');
	pg_assert_contains('_sdFitLeave()', designer_canvas_bar_fn($js, 'setCanvasZoom'), '− and + leave Fit');
	pg_assert_contains('_sdFitLeave();', designer_canvas_bar_fn($js, 'initResize'), 'a resize handle leaves Fit');
	pg_assert_contains('rect.left + e.clientX * fs', $js, 'the canvas context menu takes the scale');
	pg_assert_contains('* _sdFitScale();', designer_canvas_bar_fn($js, '_positionSizeBadge'), 'the size badge takes the scale');

	$css = pg_test_css_bundle_text('assets/css/style_designer.min.css');
	foreach (array('.sd-canvas-fitted .sd-resize-handle,', '.sd-canvas-fitted .sd-icon-fs-handle') as $sel) {
		pg_assert_contains($sel, $css, 'hidden while fitted: ' . $sel);
	}
}

// The width text names a Bootstrap breakpoint only where there is one: an
// e-mail design has none, so it reads the width alone.
function test_designer_canvas_bar_width_text()
{
	$res = designer_canvas_bar_node(array('_sdBpLabelText'), array(
		array(375, false), array(576, false), array(768, false), array(992, false),
		array(1200, false), array(1400, false), array(1919, false),
		array(600, true), array(375, true),
	), '_sdBpLabelText(c[0], c[1])');

	if ($res === null) {
		return;
	}

	pg_assert_same(array('375 px · XS', '576 px · SM', '768 px · MD', '992 px · LG', '1200 px · XL', '1400 px · XXL', '1919 px · XXL', '600 px', '375 px'), $res, 'a page names its breakpoint, an e-mail its width alone');
}

// Prototype mode in the same bar (D59, D60, PM2): the Prototype view has no
// bar of its own; its controls sit in zones of the canvas bar after the mode
// switch, each with its word: the map (count, Problems, zoom, Fit), View,
// Sketch and New page, Search and More, then Play and Share at the right
// end. One row: too narrow, it scrolls sideways. No Close button: the
// switch's Design side leads back. Each mode keeps its zoom.
function test_designer_canvas_bar_prototype_mode()
{
	$js = str_replace("\r\n", "\n", designer_canvas_bar_source());
	$build = designer_canvas_bar_fn($js, '_sdProtoBuild');

	pg_assert_true($build !== '', 'style_designer.js has _sdProtoBuild()');
	pg_assert_true(strpos($build, 'sd-proto-bar') === false, 'the view has no bar of its own');
	pg_assert_true(strpos($build, "_sdT('Close the prototype view')") === false, 'no Close button: the switch leads back');
	pg_assert_contains("var cbar = document.getElementById('sd-bp-bar');", $build, 'the controls go into the canvas bar');
	foreach (array('sd-bp-pmap', 'sd-bp-pview', 'sd-bp-pmake', 'sd-bp-pfind', 'sd-bp-pshow') as $zone) {
		pg_assert_contains("_sdProtoEl('div', 'sd-bp-zone sd-bp-pv " . $zone . "')", $build, 'a zone: ' . $zone);
	}

	foreach (array('ui.status', 'ui.problemsBtn', 'zoomOut', 'zoomBtn', 'zoomIn', 'fit') as $part) {
		pg_assert_contains('map.appendChild(' . $part . ');', $build, 'in the map\'s zone: ' . $part);
	}
	pg_assert_contains('view.appendChild(ui.viewBtn);', $build, 'View has a zone of its own');
	pg_assert_contains("make.appendChild(ui.sketchBtn);\n        make.appendChild(ui.sketchNew);", $build, 'Sketch, then New page');
	pg_assert_contains("find.appendChild(ui.searchBtn);\n        find.appendChild(ui.moreBtn);", $build, 'Search, then More');
	pg_assert_contains("show.appendChild(ui.play);\n        show.appendChild(ui.share);\n        show.appendChild(ui.listToggle);", $build, 'Play and Share at the end, the narrow screen\'s Links after them');
	$order = array();
	foreach (array('cbar.appendChild(map);', 'cbar.appendChild(view);', 'cbar.appendChild(make);', 'cbar.appendChild(find);', 'cbar.appendChild(grow);', 'cbar.appendChild(show);') as $one) {
		$order[] = strpos($build, $one);
	}
	$sorted = $order;
	sort($sorted);
	pg_assert_true(!in_array(false, $order, true) && $order === $sorted, 'the zones join the bar left to right, a spacer before Play and Share');

	// Gone from the bar, each with its new place (S9).
	foreach (array('ui.broken', 'ui.check', 'ui.suggest', 'ui.pcBtn', 'tools.appendChild(') as $gone) {
		pg_assert_true(strpos($build, $gone) === false, 'no longer built in the bar: ' . $gone);
	}
	pg_assert_true(strpos($js, 'ui.broken') === false && strpos($js, 'ui.check.') === false && strpos($js, 'ui.suggest.') === false && strpos($js, 'ui.pcBtn') === false, 'and nothing reaches for them');

	foreach (array("_sdT('Zoom Out')", "_sdT('Zoom In')", "_sdT('Reset zoom to 100%')", "_sdT('Fit to screen')", "_sdT('View')", "_sdT('More')", "_sdT('Sketch')", "_sdT('New page')", "_sdT('Play')", "_sdT('Share')") as $text) {
		pg_assert_contains($text, $build, 'the bar names ' . $text);
	}

	// Play and Share: outlined, icon and word; their words stay when the
	// others fold (sd-bp-ptxt, not sd-vb-txt).
	pg_assert_contains("ui.play.appendChild(_sdProtoEl('span', 'sd-bp-ptxt', _sdT('Play')));", $build, 'Play says its word');
	pg_assert_contains("ui.share.appendChild(_sdProtoEl('span', 'sd-bp-ptxt', _sdT('Share')));", $build, 'Share says its word');
	pg_assert_contains("[ui.play, ui.share].forEach(function (b) { b.classList.add('sd-bp-outline'); });", $build, 'both outlined');
	pg_assert_contains("ui.listToggle.classList.add('sd-proto-links-btn');", $build, 'Links is the narrow screen\'s button');

	pg_assert_contains("zoomBtn.textContent = _sdT('{var:1}%', parseInt(text, 10) || 0);", $build, 'the map\'s zoom is written as the canvas\'s');
	pg_assert_contains('_sdProto.canvas.view.zoomBy(1 / _sdProto.view.k);', $build, 'a click on it goes back to 100%, as on the canvas');
	pg_assert_true(strpos($build, "_sdProtoEl('span', 'sd-proto-btn-label'") === false, 'a label folds with the bar (sd-vb-txt), not by the window');

	pg_assert_contains('_sdCanvasBarMode(true);', designer_canvas_bar_fn($js, '_sdProtoOpen'), 'opening the view turns the bar to Prototype mode');
	$close = designer_canvas_bar_fn($js, '_sdProtoClose');
	pg_assert_contains('_sdCanvasBarMode(false);', $close, 'closing it turns the bar back');
	pg_assert_contains('_sdProtoBarMenuClose(false);', $close, 'an open View or More menu closes with it');
	pg_assert_contains("var btn = document.getElementById('sd-vb-design');", $close, 'the focus goes to the switch\'s Design side');
	$mode = designer_canvas_bar_fn($js, '_sdCanvasBarMode');
	pg_assert_contains("bar.classList.toggle('sd-bp-proto', !!proto);", $mode, 'the mode is a class, so the bar is measured again');
	pg_assert_contains('_sdViewMenuOpen(false);', $mode, 'the View menu closes with its mode');
	pg_assert_contains("if (ch.classList.contains('sd-bp-grow')) return;", designer_canvas_bar_fn($js, '_sdCanvasBarMeasure'), 'the spacer is not measured: it takes what is left');

	// Problems: one button for broken links and the ones to check (S2).
	$draw = designer_canvas_bar_fn($js, '_sdProtoDraw');
	pg_assert_contains("_sdProtoStatus(_sdT('{var:1} pages', pages) + ' · ' + _sdT('{var:1} links', count));", $draw, 'the count says the pages and the links');
	pg_assert_contains('_sdProtoProblemsMark();', $draw, 'the Problems button is drawn with the map');
	$mark = designer_canvas_bar_fn($js, '_sdProtoProblemsMark');
	pg_assert_contains('var n = broken + issues.check;', $mark, 'its number is the broken links and the ones to check');
	pg_assert_contains("_sdT('Problems · {var}', n)", $mark, '"Problems · N"');
	pg_assert_contains("_sdT('No problems')", $mark, '"No problems" when there are none');
	pg_assert_contains("btn.classList.toggle('sd-proto-problems-broken', broken > 0);", $mark, 'red when a link is broken');
	pg_assert_contains("btn.classList.toggle('sd-proto-problems-warn', n > 0 && !broken);", $mark, 'amber when only something to check');
	pg_assert_contains('ui.status.parentNode.title = ui.status.textContent;', designer_canvas_bar_fn($js, '_sdProtoStatusFit'), 'a count folded away keeps its words in its zone\'s title');
	$problems = designer_canvas_bar_fn($js, '_sdProtoProblemsOpen');
	pg_assert_contains("var top = Math.max(4, r.bottom - o.top + 2);", $problems, 'the problems list opens on the map, under the bar');
	pg_assert_contains("_sdT('Suggest targets'), go: function () { _sdProtoSuggestOpen(); } }", $problems, '"Suggest targets" is the head action of "Links without a target"');
	pg_assert_contains("if (e.target.closest && e.target.closest('#sd-proto, .sd-bp-bar.sd-bp-proto')) return;", designer_canvas_bar_fn($js, 'initKeyboard'), 'the editor\'s shortcuts keep off the bar\'s Prototype controls');

	$css = pg_test_css_bundle_text('assets/css/style_designer.min.css');
	foreach (array(
		'.sd-bp-bar .sd-bp-pv,',
		'.sd-bp-bar.sd-bp-proto .sd-bp-canvas,',
		'.sd-bp-bar.sd-bp-proto .sd-bp-tools,',
		'.sd-bp-bar.sd-bp-proto .sd-bp-zsep-tools { display:none; }',
		'.sd-bp-bar.sd-bp-proto .sd-bp-pv { display:flex; }',
		'.sd-bp-bar.sd-bp-proto { flex-wrap:nowrap; overflow-x:auto;',
		'.sd-bp-bar .sd-bp-grow { flex:1 1 0; min-width:0; }',
		'.sd-bp-bar[data-fold="1"] .sd-bp-pcount,',
		'.sd-bp-bar .sd-bp-outline {',
		'.sd-bp-bar .sd-proto-problems-btn.sd-proto-problems-warn {',
		'.sd-bp-bar .sd-proto-problems-btn.sd-proto-problems-broken {',
		'.sd-bp-bar .sd-vb-btn.sd-proto-links-btn { display:none; }',
		'.sd-bp-bar .sd-bp-switch.active .sd-vb-switch',
	) as $rule) {
		pg_assert_contains($rule, $css, 'styled: ' . $rule);
	}
	pg_assert_true(strpos($css, '.sd-proto-broken') === false && strpos($css, '.sd-bp-bar .sd-proto-check') === false, 'the two counters are not styled any more');

	pg_assert_true(strpos($css, '.sd-proto-bar') === false, 'the view\'s own bar is not styled any more');
	pg_assert_contains('<span class="sd-bp-zsep sd-bp-zsep-tools" aria-hidden="true"></span>', designer_canvas_bar_fn($js, 'createCanvasIframe'), 'the line before the canvas\'s tools hides with them');
}

// In Prototype mode the map takes the screen: one class on body, set and
// cleared with the mode, hides the editor's columns, their rails, the
// context band and the bottom panel without touching the docking, and the
// side panel beside the map is 320 px with "Hide the panel" in its head and,
// hidden, a 32 px rail with "Show the panel".
function test_designer_canvas_bar_prototype_screen()
{
	$js = str_replace("\r\n", "\n", designer_canvas_bar_source());
	$mode = designer_canvas_bar_fn($js, '_sdCanvasBarMode');
	pg_assert_contains("document.body.classList.toggle('sd-proto-on', !!proto);", $mode, 'the mode sets and clears the body class');

	$open = designer_canvas_bar_fn($js, '_sdProtoOpen');
	$close = designer_canvas_bar_fn($js, '_sdProtoClose');
	pg_assert_true($open !== '' && $close !== '', 'style_designer.js has _sdProtoOpen() and _sdProtoClose()');
	$bar = strpos($open, '_sdCanvasBarMode(true);');
	$load = strpos($open, '_sdProtoLoad();');
	pg_assert_true($bar !== false && $load !== false && $bar < $load, 'the class is set before the map is read and fitted');
	foreach (array($open, $close, $mode) as $path) {
		foreach (array('_sdDockSetDocked', '_sdDockSetOpen', '_sdDockApply', '_sdDockCloseAll', '_sdBpSheet', 'sd-dock-', 'sd-open-') as $dock) {
			pg_assert_true(strpos($path, $dock) === false, 'the open and close path leaves the docking alone: ' . $dock);
		}
	}

	$css = pg_test_css_bundle_text('assets/css/style_designer.min.css');
	foreach (array('#sd-components', '#sd-panel-right', '#sd-rail-left', '#sd-rail-right', '#sd-ctx-bar', '#sd-bottom-panel', '#sd-dock-backdrop') as $part) {
		pg_assert_contains('body.sd-proto-on ' . $part, $css, 'not drawn in Prototype mode: ' . $part);
	}
	pg_assert_contains('flex: 0 0 320px;', $css, 'the side panel is 320 px');
	pg_assert_contains('.sd-proto-list { flex-basis: 280px; width: 280px; }', $css, 'and 280 px under 1,100 px');
	pg_assert_contains('.sd-proto-list-open .sd-proto-rail { display: none; }', $css, 'the rail stands only while the panel is hidden');

	$build = designer_canvas_bar_fn($js, '_sdProtoBuild');
	pg_assert_contains("_sdT('Hide the panel')", $build, 'the panel\'s head hides it');
	pg_assert_contains("_sdT('Show the panel')", $build, 'the rail shows it again');
	pg_assert_contains("ui.rail = _sdProtoEl('div', 'sd-rail sd-proto-rail');", $build, 'the rail is the editor\'s rail');
	pg_assert_contains('ui.railBadge.textContent = count;', designer_canvas_bar_fn($js, '_sdProtoCommentsDraw'), 'the rail carries the Comments badge');
	pg_assert_contains("window.matchMedia('(min-width: 768px)').matches", designer_canvas_bar_fn($js, '_sdProtoListStored'), 'the panel opens by default from 768 px, where it stands beside the map');
}

// The Prototype comments' place is the side panel's Comments tab, beside
// Links, in the right column's tab pattern: its badge on the tab and, with
// the panel hidden, on the rail; the bar has no Comments button (PM2). The
// View menu's one item opens it from Design mode.
function test_designer_canvas_bar_prototype_comments()
{
	$js = str_replace("\r\n", "\n", designer_canvas_bar_source());
	$build = designer_canvas_bar_fn($js, '_sdProtoBuild');

	pg_assert_true(strpos($build, "_sdT('Prototype comments'), function () { _sdProtoSideToggle('comments'); }") === false, 'no Comments button in the bar');
	pg_assert_contains("ui.listToggle = _sdProtoButton('bi-layout-sidebar-inset-reverse', _sdT('Show or hide the links of the selected page'), function () { _sdProtoSideToggle('links'); });", $build, 'Links opens the panel at its Links tab (the narrow screen\'s drawer)');

	$draw = designer_canvas_bar_fn($js, '_sdProtoCommentsDraw');
	pg_assert_contains('ui.tabComments.hidden = !pc.on;', $draw, 'the tab shows once the part runs');
	pg_assert_contains("var count = pc.open > 0 ? String(pc.open) : '';", $draw, 'the badge is the open count');
	pg_assert_contains("ui.tabCount.classList.toggle('sd-bp-pc-new', pc.unread);", $draw, 'the tab\'s badge turns amber while a comment is unread');
	pg_assert_contains("ui.railBadge.classList.toggle('sd-bp-pc-new', pc.unread);", $draw, 'and so does the rail\'s');
	pg_assert_contains('ui.tabCount.hidden = !(pc.open > 0 || pc.unread);', $draw, 'an unread comment shows the badge with no open one');

	// The tab, in the right column's pattern.
	pg_assert_contains("var sideHead = _sdProtoEl('div', 'sd-panel-header sd-rcol-head sd-proto-side-head');", $build, 'the panel\'s head is the right column\'s');
	pg_assert_contains("var t = _sdProtoEl('button', 'sd-rcol-tab');", $build, 'its tabs are the right column\'s');
	pg_assert_contains("ui.tabLinks = sideTab('links', 'bi-link-45deg', _sdT('Links'));", $build, 'a Links tab');
	pg_assert_contains("ui.tabComments = sideTab('comments', 'bi-chat-square-text', _sdT('Comments'));", $build, 'a Comments tab');
	pg_assert_contains("ui.comments = _sdProtoEl('div', 'sd-proto-comments');", $build, 'the Comments pane');
	$side = designer_canvas_bar_fn($js, '_sdProtoSide');
	pg_assert_contains("if (!(tab === 'comments' && _sdProto.pc.on) && !(tab === 'flows' && _pgTabLayoutReady())) tab = 'links';", $side, 'Comments only while the part runs, Flows once the tab layout is read');
	pg_assert_contains('one[1].hidden = !on;', $side, 'one pane shown at a time');
	$show = designer_canvas_bar_fn($js, '_sdProtoListShow');
	pg_assert_contains("ui.listToggle.setAttribute('aria-expanded', open ? 'true' : 'false');", $show, 'the narrow screen\'s Links says whether the panel is open');
	pg_assert_contains('_sdProtoCommentsTell();', $show, 'the part hears whether its tab is in sight');

	// From Design mode: one item in the View menu, no second button.
	$canvas = designer_canvas_bar_fn($js, 'createCanvasIframe');
	pg_assert_contains('id="sd-vb-pcomments" role="menuitem" hidden', $canvas, 'the View menu\'s item, shown once the part runs');
	pg_assert_contains('_sdProtoCommentsOpen();', $canvas, 'it opens Prototype mode at the Comments tab');
	pg_assert_contains("_sdProtoSide('comments', true, false);", designer_canvas_bar_fn($js, '_sdProtoCommentsOpen'), 'the view opened with the Comments tab');
	pg_assert_contains("[role=\"menuitemcheckbox\"], [role=\"menuitem\"]", designer_canvas_bar_fn($js, '_sdCanvasBarWatch'), 'the arrow keys reach the item');

	$part = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer_comments.js');
	pg_assert_true(strpos($part, 'sd-main-undo') === false, 'the button left the top bar');
	pg_assert_true(strpos($part, 'document.body.appendChild(S.panel)') === false, 'the floating box is gone');
	pg_assert_contains('K._sdProtoCommentsMark(openCount(), S.stamp > S.seen, pageCounts());', $part, 'the part hands the core the count, the unread mark and the counts a page');
	pg_assert_contains('var pane = K._sdProtoCommentsPane();', $part, 'the list is drawn into the Comments tab');
	pg_assert_contains("show(parseInt(pin.getAttribute('data-pin'), 10) || 0, pin.classList.contains('is-resolved'));", $part, 'a pin opens the tab at its thread');
	pg_assert_contains('if (askOpen) show(0);', $part, 'the bell line\'s address opens the tab');
	pg_assert_contains('K._sdProtoCommentsFrame(parseInt(found.page.page_id, 10) || 0);', $part, 'a thread\'s row selects its page\'s frame');
	pg_assert_contains('K._sdProtoClose();', $part, '"Open in the editor" closes the view first');

	$css = pg_test_css_bundle_text('assets/css/style_designer.min.css');
	foreach (array('.sd-bp-pc-badge {', '.sd-bp-pc-badge.sd-bp-pc-new {', '.sd-proto-tab-count.sd-bp-pc-new {', '.sd-proto-side-head {', '.sd-proto-comments {', '.sd-proto-links[hidden], .sd-proto-comments[hidden] { display: none; }') as $rule) {
		pg_assert_contains($rule, $css, 'styled: ' . $rule);
	}
	pg_assert_true(strpos($css, '.sd-pc-panel') === false && strpos($css, '.sd-pc-btn') === false, 'the floating box and the top bar button are not styled any more');
}

// The bar's two menus (PM2): "View" with the switch "All arrows", "More"
// with "Tidy up", "Read the links again" and "Shortest path…", built as the
// Design mode's View menu (.sd-vb-menu rows) on the overlay host; Escape
// closes the menu, not the view; the rows take the arrow keys. "Share" opens
// the Share prototype dialog drawn dark on the chrome's tokens.
function test_designer_canvas_bar_prototype_menus()
{
	$js = str_replace("\r\n", "\n", designer_canvas_bar_source());
	$build = designer_canvas_bar_fn($js, '_sdProtoBuild');

	pg_assert_contains("ui.viewBtn = _sdProtoMenuButton('bi-eye', _sdT('View'));", $build, 'the View menu button');
	pg_assert_contains("ui.moreBtn = _sdProtoMenuButton('bi-three-dots', _sdT('More'));", $build, 'the More menu button');
	pg_assert_contains("ui.allEdges = _sdProtoMenuRow('bi-diagram-3', _sdT('All arrows'), true, function () { _sdProtoAllEdges(!_sdProtoAllEdgesOn()); });", $build, '"All arrows" is a switch row of View');
	pg_assert_contains("var tidy = _sdProtoMenuRow('bi-grid-3x3-gap', _sdT('Tidy up'), false, function () { _sdProtoTidy(); });", $build, 'Tidy up in More');
	pg_assert_contains("var reload = _sdProtoMenuRow('bi-arrow-clockwise', _sdT('Read the links again'), false, function () { _sdProtoLoad(); });", $build, 'Read the links again in More');
	pg_assert_contains("ui.pathBtn = _sdProtoMenuRow('bi-signpost-split', _sdT('Shortest path…'), true, function () {", $build, 'the shortest path in More');
	pg_assert_contains("_sdProtoBarMenu(ui.viewBtn, 'sd-proto-view-menu', _sdT('View'), [arrangeTitle, ui.arrangeFlow, ui.arrangeTree, arrangeLine, lensTitle, ui.lensNone, ui.lensStatus, ui.lensVisitors, lensLine, ui.allEdges, ui.sharedParts, ui.emailsRow, ui.legendRow]);", $build, 'View holds Arrange by (Flow, Site map), Show on pages (Nothing, Status, Visitors), then its switches: All arrows, Shared parts, E-mail pages, Legend');
	pg_assert_contains("_sdProtoBarMenu(ui.moreBtn, 'sd-proto-more-menu', _sdT('More'), [tidy, reload, ui.pathBtn, exportRow]);", $build, 'More holds its four rows');
	pg_assert_contains("ui.allEdges.setAttribute('aria-checked', on ? 'true' : 'false');", designer_canvas_bar_fn($js, '_sdProtoAllEdges'), 'the switch says its state');

	$menu = designer_canvas_bar_fn($js, '_sdProtoBarMenu');
	pg_assert_contains("el.className = 'sd-vb-menu sd-proto-bar-menu';", $menu, 'the Design mode\'s menu look');
	pg_assert_contains("el.setAttribute('role', 'menu');", $menu, 'a menu');
	pg_assert_contains("btn.setAttribute('aria-haspopup', 'menu');", $menu, 'its button says so');
	pg_assert_contains('pgUI.overlayHost(btn)', $menu, 'on the overlay host, where the bar cannot cut it');
	$row = designer_canvas_bar_fn($js, '_sdProtoMenuRow');
	pg_assert_contains("b.setAttribute('role', toggle ? 'menuitemcheckbox' : 'menuitem');", $row, 'a switch row is a checkbox item');
	pg_assert_contains("_sdProtoEl('span', 'sd-vb-row-lbl', text)", $row, 'a row says its word');
	pg_assert_contains("if (!toggle) _sdProtoBarMenuClose(false);", $row, 'an action closes the menu, a switch keeps it open');

	$key = designer_canvas_bar_fn($js, '_sdProtoBarMenuKey');
	pg_assert_contains("if (event.key === 'Escape') {", $key, 'Escape');
	pg_assert_contains('event.stopImmediatePropagation();', $key, 'closes the menu, not the view');
	pg_assert_contains("event.key === 'ArrowDown'", $key, 'the rows take the arrow keys');
	pg_assert_contains("window.addEventListener('keydown', _sdProtoBarMenuKey, true);", $build, 'before any other key handler');

	foreach (array("aria-pressed', _sdProto.pathPick", "ui.pathBtn.setAttribute('aria-pressed'", "_sdProto.ui.pathBtn.setAttribute('aria-pressed'") as $gone) {
		pg_assert_true(strpos($js, $gone) === false, 'the path row is checked, not pressed: ' . $gone);
	}

	// Share from the bar: the selected frame's page when it is a saved tab,
	// shown by the Preview menu row's rule.
	pg_assert_contains("ui.share = _sdProtoButton('bi-share', _sdT('Share prototype'), function () { _pgPrototypeShareDialog(_sdProtoShareStart()); });", $build, 'Share opens the dialog');
	$start = designer_canvas_bar_fn($js, '_sdProtoShareStart');
	pg_assert_contains('return (page && page.page_id > 0 && page.page_draft && !page.pickedPending) ? page.page_id : 0;', $start, 'at the selected saved draft, else the first');
	pg_assert_contains('_sdProto.ui.share.hidden = !_pgPrototypeShareReady();', designer_canvas_bar_fn($js, '_sdProtoPlayState'), 'shown as the Preview menu\'s row is');
	$bar = designer_canvas_bar_fn($js, '_sdProtoViewOnlyMark');
	pg_assert_contains("var viewOnly = _collab.mayEdit === false || !!(active && active.access === 'locked');", $bar, 'view mode or a locked tab');
	pg_assert_contains('ui.sketchBtn.disabled = viewOnly;', $bar, 'Sketch disabled in view mode');
	pg_assert_contains('ui.sketchNew.disabled = viewOnly;', $bar, 'New page disabled in view mode');
	pg_assert_contains('_sdProtoTidyMark();', $bar, 'Tidy up disabled in view mode (and in the site map)');
	pg_assert_contains('ui.tidy.disabled = viewOnly || tree;', designer_canvas_bar_fn($js, '_sdProtoTidyMark'), 'Tidy up off while viewing only');

	$share = designer_canvas_bar_fn($js, '_pgPrototypeShareDialog');
	pg_assert_contains("el.className = 'dialog dialog-lg pg-dialog-centered sd-chrome-dialog';", $share, 'the dialog wears the chrome');
	pg_assert_contains("el.setAttribute('data-bs-theme', 'dark');", $share, 'dark, as the studio is');
	$css = pg_test_css_bundle_text('assets/css/style_designer.min.css');
	foreach (array(':is(.dialog, .sd-theme-drawer).sd-chrome-dialog {', '--bs-bg-body: var(--sd-panel-bg);', '--bs-fg-body: var(--sd-text);', '--bs-btn-input-bg: var(--sd-input-bg);', '--bs-border-color-translucent: var(--sd-panel-border);') as $rule) {
		pg_assert_contains($rule, $css, 'styled: ' . $rule);
	}
}

// While fitted the percentage is the frame's real scale, rounded.
function test_designer_canvas_bar_zoom_shown()
{
	$res = designer_canvas_bar_node(array('_sdCanvasZoomPct'), array(
		array(1, 1), array(1.1, 1), array(0.7, 1), array(1, 594 / 1400), array(1, 930 / 1200), array(1, 0),
	), '_sdCanvasZoomPct(c[0], c[1])');

	if ($res === null) {
		return;
	}

	pg_assert_same(array(100, 110, 70, 42, 78, 100), $res, 'the zoom times the fit scale, rounded; no scale reads as none');
}

// View mode hides the canvas bar in Design mode only: in the Prototype view
// it holds the way back to Design, Problems, the zoom, Play and Share.
function test_designer_canvas_bar_prototype_view_mode_keeps_bar()
{
	$css = pg_test_css_bundle_text('assets/css/style_designer.min.css');
	pg_assert_contains('body:not(.sd-proto-on) .sd-readonly .sd-bp-bar,', $css, 'the bar hides in view mode outside the Prototype view');
	pg_assert_true(strpos($css, "\n.sd-readonly .sd-bp-bar,") === false, 'no rule hides the bar in the Prototype view');
}

// While the links are read, or when they could not be read, the bar's
// Problems button says nothing: no "No problems" tick, no old list.
function test_designer_canvas_bar_prototype_problems_while_reading()
{
	$state = designer_canvas_bar_fn(str_replace("\r\n", "\n", designer_canvas_bar_source()), '_sdProtoState');
	pg_assert_contains('_sdProtoProblemsClose(false);', $state, 'an open list closes');
	pg_assert_contains('ui.problemsBtn.disabled = true;', $state, 'the button waits');
	pg_assert_contains("ui.problemsTxt.textContent = _sdT('Problems');", $state, 'its word is plain Problems');
	pg_assert_contains("ui.problemsBtn.classList.remove('sd-proto-problems-broken', 'sd-proto-problems-warn');", $state, 'without a colour');
}

// Viewing only follows view mode while the Prototype view is open: the
// strip, Sketch, New page, Tidy up and the one-page card change with it,
// and the card is not offered for a locked tab either.
function test_designer_canvas_bar_prototype_view_only_follows_lock()
{
	$js = str_replace("\r\n", "\n", designer_canvas_bar_source());
	pg_assert_contains('if (_sdProto.open) _sdProtoViewOnlyMark();', designer_canvas_bar_fn($js, '_collabSetMode'), 'a change of view mode marks the open view');
	$mark = designer_canvas_bar_fn($js, '_sdProtoViewOnlyMark');
	pg_assert_contains("var viewOnly = _collab.mayEdit === false || !!(active && active.access === 'locked');", $mark, 'view mode or a locked tab');
	pg_assert_contains('ui.oneCard.hidden = !(_sdProto.onePage && !viewOnly && !_sdIsContentLevel() && ui.state.hidden);', $mark, 'the one-page card follows it');
	pg_assert_contains('_sdProtoTidyMark();', $mark, 'and Tidy up');
	pg_assert_contains('_sdProtoViewOnlyMark();', designer_canvas_bar_fn($js, '_sdProtoPlayState'), 'Play and Share mark it too');
	pg_assert_contains('_sdProto.onePage = pages === 1;', designer_canvas_bar_fn($js, '_sdProtoDraw'), 'the drawing keeps whether it holds one page');
}

// The view-mode strip stands on the studio's own dark ground: on a light
// panel theme its see-through tint left the light Note and Check again
// buttons white on pale orange.
function test_designer_canvas_bar_view_mode_strip_ground()
{
	$css = pg_test_css_bundle_text('assets/css/style_designer.min.css');
	pg_assert_contains('background: color-mix(in srgb, #f0883e 14%, var(--sd-panel-bg));', $css, 'an opaque ground under the tint');
}

// On a phone the strip's words take their own line and the buttons wrap
// under them: in one row the words stood in a column a few letters wide,
// a quarter of the screen high, and Check again was cut off.
function test_designer_canvas_bar_view_mode_strip_phone()
{
	$js = str_replace("\r\n", "\n", designer_canvas_bar_source());
	pg_assert_contains("'<span class=\"sd-vm-text\">' +", designer_canvas_bar_fn($js, '_collabSetMode'), 'the words have their own class');
	$css = pg_test_css_bundle_text('assets/css/style_designer.min.css');
	pg_assert_contains('.sd-viewmode-bar .sd-vm-text { flex: 1 1 16rem; min-width: 0; }', $css, 'the words take a line of their own when narrow');
	pg_assert_contains('.sd-viewmode-bar .sd-vm-actions { margin-left: auto; display: flex; flex-wrap: wrap; gap: .35rem; }', $css, 'the buttons wrap');
}
