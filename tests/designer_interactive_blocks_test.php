<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the designer's interactive Bootstrap blocks (carousel, accordion,
 * tabs, dropdown, offcanvas, modal) as they are added, copied and edited:
 * a duplicated or pasted block takes fresh element ids, and its toggles,
 * indicators and aria references follow them, so the copy drives itself and
 * not the original. The functions are cut out of
 * assets/js/style_designer.src.js and run under Node by the runner of
 * designer_collapse_state_test.php; without Node the test is skipped.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once __DIR__ . '/designer_collapse_state_test.php';

// A copy of an accordion whose ids are on the page already: every id takes a
// new value, the toggle's target, aria-controls, aria-labelledby and
// data-bs-parent follow it, a link's href too; an id nothing in the copy
// names and that is no interactive part (a section anchor) stays; an id the
// page does not hold yet stays as it is (a paste into another page).
function test_designer_copy_fresh_ids_pairs_follow()
{
	$answer = designer_collapse_state_run(
		'function acc() { return sem("div", "accordion", [], ['
		. ' sem("div", "accordion-item", [], ['
		. '  sem("h2", "accordion-header", [], [con("button", "accordion-button", [{ name: "data-bs-toggle", value: "collapse" }, { name: "data-bs-target", value: "#a_c1" }, { name: "aria-controls", value: "a_c1" }])], { id: "a_h1" }),'
		. '  sem("div", "accordion-collapse collapse show", [{ name: "aria-labelledby", value: "a_h1" }, { name: "data-bs-parent", value: "#a" }], [], { id: "a_c1" })'
		. ' ]),'
		. ' N("content", { contentType: "link", href: "#a_c1", text: "x", _attrs: [{ name: "data-bs-toggle", value: "collapse" }] }),'
		. ' sem("section", "", [], [], { id: "about" })'
		. '], { id: "a" }); }'
		. 'var copy = acc();'
		. '_sdCopyFreshIds(copy, { a: true, a_c1: true, a_h1: true, about: true, a_2: true });'
		. 'var item = copy.children[0], btn = item.children[0].children[0], panel = item.children[1];'
		. 'var fresh = acc(); _sdCopyFreshIds(fresh, { other: true });'
		. 'out({ root: copy.props.id, head: item.children[0].props.id, panel: panel.props.id,'
		. ' target: at(btn, "data-bs-target"), controls: at(btn, "aria-controls"), labelled: at(panel, "aria-labelledby"),'
		. ' parent: at(panel, "data-bs-parent"), href: copy.children[1].props.href, anchor: copy.children[2].props.id,'
		. ' freshRoot: fresh.props.id, freshPanel: fresh.children[0].children[1].props.id });'
	);

	if ($answer === null) {
		return;
	}

	pg_assert_true($answer['root'] !== 'a' && $answer['root'] !== 'a_2', 'the copy\'s accordion takes a free id');
	pg_assert_true($answer['panel'] !== 'a_c1' && $answer['head'] !== 'a_h1', 'the panel and header take new ids');
	pg_assert_same('#' . $answer['panel'], $answer['target'], 'the toggle opens the copy\'s panel');
	pg_assert_same($answer['panel'], $answer['controls'], 'aria-controls names the copy\'s panel');
	pg_assert_same($answer['head'], $answer['labelled'], 'the panel is labelled by the copy\'s header');
	pg_assert_same('#' . $answer['root'], $answer['parent'], 'data-bs-parent names the copy\'s accordion');
	pg_assert_same('#' . $answer['panel'], $answer['href'], 'a link toggle follows its panel');
	pg_assert_same('about', $answer['anchor'], 'an id no part of the copy names stays');
	pg_assert_same(array('a', 'a_c1'), array($answer['freshRoot'], $answer['freshPanel']), 'ids the page does not hold stay');
}

// A carousel copy: its indicators and controls follow the carousel's new id
// (kept in `_attrs` by the block carousels); a modal or offcanvas copy takes a
// new id even with nothing in it naming it.
function test_designer_copy_fresh_ids_carousel_and_dialogs()
{
	$answer = designer_collapse_state_run(
		'var car = sem("div", "carousel slide", [{ name: "id", value: "cr" }], ['
		. ' sem("div", "carousel-indicators", [], [con("button", "active", [{ name: "data-bs-target", value: "#cr" }, { name: "data-bs-slide-to", value: "0" }])]),'
		. ' sem("button", "carousel-control-next", [{ name: "data-bs-target", value: "#cr" }, { name: "data-bs-slide", value: "next" }])]);'
		. 'var md = sem("div", "modal fade", [], [], { id: "md" });'
		. 'var oc = sem("div", "offcanvas offcanvas-start", [], [], { id: "oc" });'
		. '_sdCopyFreshIds(car, { cr: true }); _sdCopyFreshIds(md, { md: true }); _sdCopyFreshIds(oc, { oc: true });'
		. 'var cid = at(car, "id");'
		. 'out({ cid: cid, ind: at(car.children[0].children[0], "data-bs-target"), next: at(car.children[1], "data-bs-target"), md: md.props.id, oc: oc.props.id });'
	);

	if ($answer === null) {
		return;
	}

	pg_assert_true(is_string($answer['cid']) && $answer['cid'] !== 'cr', 'the carousel copy takes a new id in its _attrs');
	pg_assert_same('#' . $answer['cid'], $answer['ind'], 'its indicator follows');
	pg_assert_same('#' . $answer['cid'], $answer['next'], 'its control follows');
	pg_assert_true($answer['md'] !== 'md' && $answer['oc'] !== 'oc', 'a modal and an offcanvas copy take new ids');
}

// Duplicate and Paste both pass their copy through it, with the ids the page
// and its shared components hold.
function test_designer_copy_fresh_ids_wiring()
{
	$source = _test_blocks_js();

	foreach (array('function onDuplicate(', 'function _sdDuplicateNodes(', 'function _sdPasteNodes(') as $fn) {
		$from = strpos($source, $fn);
		pg_assert_true($from !== false, $fn . ' exists');
		$body = substr($source, $from, 2500);
		pg_assert_true(strpos($body, '_sdCopyFreshIds(') !== false, $fn . ' gives its copy fresh ids');
	}
}

// Runs $script after the source cut between each pair of $cuts (start
// marker, end marker, optional text put after the cut) of assets/js/style_designer.src.js, with createNode(),
// gid(), cloneTree() and `_sdT()`; returns the JSON out() prints, null
// without Node.
function designer_interactive_run(array $cuts, $script)
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	$source = _test_blocks_js();
	$js = 'var nodeIdCounter = 0;'
		. 'function _sdT(s) { var a = Array.prototype.slice.call(arguments, 1); return String(s).replace(/\\{var(?::\\d+)?\\}/g, function () { return a.length ? String(a.shift()) : ""; }); }'
		. 'function cloneTree(n) { return JSON.parse(JSON.stringify(n)); }';
	$cuts[] = array('    function gid()', '    function colProps(');

	foreach ($cuts as $cut) {
		$from = strpos($source, $cut[0]);
		$to = ($from === false) ? false : strpos($source, $cut[1], $from);
		pg_assert_true(($from !== false) && ($to !== false), 'the designer has ' . trim($cut[0]));
		$js .= substr($source, (int) $from, (int) $to - (int) $from) . (isset($cut[2]) ? $cut[2] : '') . "\n";
	}

	$js .= 'function at(n, name) { var a = (n.props._attrs || []).filter(function (x) { return x.name === name; })[0]; return a ? a.value : null; }'
		. 'function out(v) { console.log(JSON.stringify(v)); }'
		. $script;

	$file = tempnam(sys_get_temp_dir(), 'pginteractive');
	file_put_contents($file, $js);
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);
	pg_assert_same(0, $code, implode("\n", $out));

	return json_decode(implode("\n", $out), true);
}

// A slide added to the Components-tab carousel is a copy of its last slide
// (a palette surface under its own light theme, title renumbered), not a
// bare paragraph that showed the dark controls of .carousel-dark on the
// page's own surface (black on black in a dark design); the indicator
// copied from the last one points at it.
function test_designer_carousel_new_slide_copies_the_last()
{
	$answer = designer_interactive_run(
		array(array('    var CAROUSEL_SURFACES = ', '    function createDefaultTree(')),
		'var inner = createNode("semantic", { tag: "div", cssClass: "carousel-inner" }, [makeCarouselSlide(1, true), makeCarouselSlide(2, false)]);'
		. 'var ind = createNode("semantic", { tag: "div", cssClass: "carousel-indicators" }, ['
		. ' createNode("content", { tag: "button", cssClass: "active", _attrs: [{ name: "data-bs-target", value: "#cr" }, { name: "data-bs-slide-to", value: "0" }, { name: "aria-current", value: "true" }] }),'
		. ' createNode("content", { tag: "button", cssClass: "", _attrs: [{ name: "data-bs-target", value: "#cr" }, { name: "data-bs-slide-to", value: "1" }] })]);'
		. 'var s = _sdCarouselAppendSlide(inner, ind, "cr"); var bg = s.children[0];'
		. 'var last = ind.children[2];'
		. 'out({ n: inner.children.length, cls: s.props.cssClass, bg: bg.props.cssClass, theme: at(bg, "data-bs-theme"),'
		. ' title: bg.children[0].children[0].props.text, to: at(last, "data-bs-slide-to"), target: at(last, "data-bs-target"), current: at(last, "aria-current") });'
	);

	if ($answer === null) {
		return;
	}

	pg_assert_same(3, $answer['n'], 'one slide is added');
	pg_assert_same('carousel-item', $answer['cls'], 'the new slide is not the active one');
	pg_assert_contains('bg-secondary-subtle', $answer['bg'], 'the third palette surface');
	pg_assert_same('light', $answer['theme'], 'the slide keeps its light theme');
	pg_assert_same('Slide 3 Title', $answer['title'], 'the title takes the new number');
	pg_assert_same(array('2', '#cr', null), array($answer['to'], $answer['target'], $answer['current']), 'the new indicator points at the new slide');
}

// The canvas bar's New Slide (the Slides node selected) adds the slide the
// same way as Carousel Options > Add slide.
function test_designer_carousel_new_slide_bar_uses_the_copy()
{
	$source = _test_blocks_js();
	$from = strpos($source, "} else if (type === 'carousel-slide') {");
	$to = strpos($source, "} else if (type === 'btn-group-item') {", (int) $from);
	pg_assert_true(($from !== false) && ($to !== false), 'the New Slide branch is found');
	$body = substr($source, (int) $from, (int) $to - (int) $from);
	pg_assert_contains('_sdCarouselAppendSlide(', $body, 'New Slide appends through _sdCarouselAppendSlide()');
	pg_assert_false(strpos($body, "cssClass: 'carousel-item'") !== false, 'New Slide builds no bare slide of its own');
}

// Runs $script with createFromPalette() of the designer loaded (see
// designer_block_sketch_test.php); null without Node.
function designer_interactive_palette_run($script)
{
	require_once __DIR__ . '/designer_block_sketch_test.php';

	return designer_interactive_run(
		array(
			array('    function makeCarouselSlide(', '    function _sdCopyCarouselNode('),
			array('    // ── Dialog openers', "    /* @pg-site-output */\n    function createFromPalette("),
			array('    function createFromPalette(type, extra)', "\n    }\n", "\n    }\n"),
		),
		'function _sdBlockFamilyOf() { return null; } var _sdPaletteDry = true, _SD_BLOCK_CSS_NEEDS = {};'
		. 'function _sdFlat(n, acc) { acc = acc || []; acc.push(n); (n.children || []).forEach(function (c) { _sdFlat(c, acc); }); return acc; }'
		. 'function idOf(n) { return n.props.id || at(n, "id"); }'
		. 'function byCls(root, c) { return _sdFlat(root).filter(function (n) { return String(n.props.cssClass || "").split(/\\s+/).indexOf(c) !== -1; }); }'
		. 'function byId(root, id) { return _sdFlat(root).filter(function (n) { return idOf(n) === id; })[0] || null; }'
		. $script
	);
}

// The Components-tab modal and offcanvas are named by their title
// (aria-labelledby to the title's id), as Bootstrap writes them: without it
// a screen reader announced a dialog with no name.
function test_designer_palette_dialogs_named_by_title()
{
	$answer = designer_interactive_palette_run(
		'var res = {};'
		. '["modal", "offcanvas"].forEach(function (t) {'
		. ' var root = createFromPalette("component", { componentType: t });'
		. ' var title = byCls(root, t + "-title")[0];'
		. ' var lab = at(root, "aria-labelledby");'
		. ' res[t] = { lab: lab, title: idOf(title), text: title.props.text };'
		. '});'
		. 'out(res);'
	);

	if ($answer === null) {
		return;
	}

	foreach (array('modal', 'offcanvas') as $kind) {
		pg_assert_true(is_string($answer[$kind]['title']) && $answer[$kind]['title'] !== '', $kind . ' title has an id');
		pg_assert_same($answer[$kind]['title'], $answer[$kind]['lab'], $kind . ' is labelled by its title');
	}
}

// The Components-tab tabs: every tab button has an id and names its pane in
// aria-controls; every pane is labelled by its tab and can take focus
// (tabindex 0), as Bootstrap writes them. New Tab adds a pair of the same
// shape.
function test_designer_palette_tabs_paired()
{
	$answer = designer_interactive_palette_run(
		'var root = createFromPalette("component", { componentType: "tabs" });'
		. 'var pairs = byCls(root, "nav-link").map(function (b) {'
		. ' var paneId = String(at(b, "data-bs-target") || "").slice(1), pane = byId(root, paneId);'
		. ' return { id: idOf(b), controls: at(b, "aria-controls"), pane: paneId, lab: pane ? at(pane, "aria-labelledby") : null, tabindex: pane ? at(pane, "tabindex") : null };'
		. '});'
		. 'out(pairs);'
	);

	if ($answer === null) {
		return;
	}

	pg_assert_same(3, count($answer), 'three tabs');
	foreach ($answer as $i => $pair) {
		pg_assert_true(is_string($pair['id']) && $pair['id'] !== '', 'tab ' . $i . ' has an id');
		pg_assert_same($pair['pane'], $pair['controls'], 'tab ' . $i . ' controls its pane');
		pg_assert_same($pair['id'], $pair['lab'], 'pane ' . $i . ' is labelled by its tab');
		pg_assert_same('0', $pair['tabindex'], 'pane ' . $i . ' can take focus');
	}

	$source = _test_blocks_js();
	$from = strpos($source, "} else if (type === 'tab') {");
	$to = strpos($source, "} else if (type === 'list-item') {", (int) $from);
	pg_assert_true(($from !== false) && ($to !== false), 'the New Tab branch is found');
	$body = substr($source, (int) $from, (int) $to - (int) $from);
	foreach (array("name: 'aria-controls'", "name: 'aria-labelledby'", "name: 'tabindex', value: '0'") as $part) {
		pg_assert_contains($part, $body, 'New Tab writes ' . $part);
	}
}

// Builds a tab set (two tabs, fading panes, the first active) and a carousel
// (three slides, three indicators, the first current) for the active-state
// tests.
function designer_interactive_sets_js()
{
	return 'function tab(i, on) { return sem("li", "nav-item", [], [con("button", "nav-link" + (on ? " active" : ""), [{ name: "data-bs-toggle", value: "tab" }, { name: "data-bs-target", value: "#p" + i }, { name: "aria-selected", value: on ? "true" : "false" }])]); }'
		. 'function pane(i, on) { return sem("div", "tab-pane fade" + (on ? " show active" : ""), [], [], { id: "p" + i }); }'
		. 'var nav = sem("ul", "nav nav-tabs", [], [tab(1, true), tab(2, false)]);'
		. 'var content = sem("div", "tab-content", [], [pane(1, true), pane(2, false)]);'
		. 'function slide(on) { return sem("div", "carousel-item" + (on ? " active" : "")); }'
		. 'function dot(i, on) { return con("button", on ? "active" : "", [{ name: "data-bs-target", value: "#cr" }, { name: "data-bs-slide-to", value: String(i) }].concat(on ? [{ name: "aria-current", value: "true" }] : [])); }'
		. 'var inner = sem("div", "carousel-inner", [], [slide(true), slide(false), slide(false)]);'
		. 'var dots = sem("div", "carousel-indicators", [], [dot(0, true), dot(1, false), dot(2, false)]);'
		. 'var root = N("root", {}, [sem("div", "", [], [nav, content]), sem("div", "carousel slide", [], [dots, inner], { id: "cr" })]);'
		. 'function btn(i) { return nav.children[i].children[0]; }'
		. 'function state() { return { tabs: [0, 1].map(function (i) { return cls(btn(i)) + "|" + at(btn(i), "aria-selected"); }),'
		. ' panes: content.children.map(cls), dots: dots.children.map(function (d) { return cls(d) + "|" + at(d, "aria-current"); }) }; }';
}

// "Active" on a tab pane in the Options panel: its tab button turns active
// and selected, the other button not, and a fading pane is shown (without
// `show` it stayed at opacity 0). "Active" on a tab button: its pane opens,
// the other pane and button close. Before, only the switched element
// changed: the page opened on pane 2 under a highlighted tab 1, and two tab
// buttons could be active at once.
function test_designer_active_tab_moves_its_pair()
{
	$answer = designer_collapse_state_run(
		designer_interactive_sets_js()
		. 'var res = {};'
		. 'content.children[0].props.cssClass = "tab-pane fade"; content.children[1].props.cssClass = "tab-pane fade active";'
		. '_sdSyncActivePair(root, content.children[1]); res.pane = state();'
		. 'btn(0).props.cssClass = "nav-link active";'
		. '_sdSyncActivePair(root, btn(0)); res.tab = state();'
		. 'out(res);'
	);

	if ($answer === null) {
		return;
	}

	pg_assert_same(array('nav-link|false', 'nav-link active|true'), $answer['pane']['tabs'], 'the second pane\'s button turns active');
	pg_assert_same(array('tab-pane fade', 'tab-pane fade active show'), $answer['pane']['panes'], 'the active fading pane is shown');
	pg_assert_same(array('nav-link active|true', 'nav-link|false'), $answer['tab']['tabs'], 'one tab button is active');
	pg_assert_same(array('tab-pane fade active show', 'tab-pane fade'), $answer['tab']['panes'], 'the first button\'s pane opens, the other closes');
}

// "Active" on a slide: the indicator of that slide turns current
// (aria-current="true"), the others lose it.
function test_designer_active_slide_moves_its_indicator()
{
	$answer = designer_collapse_state_run(
		designer_interactive_sets_js()
		. 'inner.children[0].props.cssClass = "carousel-item"; inner.children[2].props.cssClass = "carousel-item active";'
		. '_sdSyncActivePair(root, inner.children[2]);'
		. 'out(state().dots);'
	);

	if ($answer === null) {
		return;
	}

	pg_assert_same(array('|null', '|null', 'active|true'), $answer, 'the third indicator is the current one');
}

// The switch's change handler calls it after the siblings are switched off.
function test_designer_active_pair_wiring()
{
	$source = _test_blocks_js();
	$from = strpos($source, "document.querySelectorAll('#sd-properties input[data-ctx-state-cls]')");
	pg_assert_true($from !== false, 'the state switch handler is found');
	$body = substr($source, (int) $from, 4500);
	pg_assert_contains('_sdSyncActivePair(', $body, 'the handler moves the pair');
}

// Delete (key, toolbar, context menu) of the current slide: the next slide
// left in front of it is not chosen by Bootstrap, so the page showed an empty
// carousel; its indicator stayed, pointing past the last slide. Now the
// slide's indicator goes, the others are renumbered, and the first slide is
// the current one with its indicator.
function test_designer_delete_current_slide()
{
	$answer = designer_collapse_state_run(
		designer_interactive_sets_js()
		. 'var gone = inner.children[0]; inner.children = inner.children.filter(function (c) { return c !== gone; });'
		. '_sdAfterChildRemoved(root, inner, gone, 0);'
		. 'var a = { slides: inner.children.map(cls), dots: dots.children.map(function (d) { return cls(d) + "|" + at(d, "data-bs-slide-to") + "|" + at(d, "aria-current"); }) };'
		. 'out(a);'
	);

	if ($answer === null) {
		return;
	}

	pg_assert_same(array('carousel-item active', 'carousel-item'), $answer['slides'], 'the first slide left is the current one');
	pg_assert_same(array('active|0|true', '|1|null'), $answer['dots'], 'one indicator a slide, numbered from 0, the first current');
}

// Delete of the open tab pane, or of the active tab's item: the first tab
// left opens with its pane, so the tab set never shows nothing.
function test_designer_delete_open_tab()
{
	$answer = designer_collapse_state_run(
		designer_interactive_sets_js()
		. 'var res = {};'
		. 'var gone = content.children[0]; content.children = content.children.filter(function (c) { return c !== gone; });'
		. '_sdAfterChildRemoved(root, content, gone, 0); res.pane = { tabs: nav.children.map(function (li) { return cls(li.children[0]) + "|" + at(li.children[0], "aria-selected"); }), panes: content.children.map(cls) };'
		. 'out(res);'
	);

	if ($answer === null) {
		return;
	}

	pg_assert_same(array('tab-pane fade active show'), $answer['pane']['panes'], 'the pane left opens');
	pg_assert_same(array('nav-link active|true'), $answer['pane']['tabs'], 'its tab button turns active, the deleted pane\'s is gone');

	$answer = designer_collapse_state_run(
		designer_interactive_sets_js()
		. 'var gone = nav.children[0]; nav.children = nav.children.filter(function (c) { return c !== gone; });'
		. '_sdAfterChildRemoved(root, nav, gone, 0);'
		. 'out({ tab: cls(btn(0)) + "|" + at(btn(0), "aria-selected"), panes: content.children.map(cls) });'
	);

	if ($answer === null) {
		return;
	}

	pg_assert_same('nav-link active|true', $answer['tab'], 'the tab left turns active');
	pg_assert_same(array('tab-pane fade', 'tab-pane fade active show'), $answer['panes'], 'its pane opens');
}

// Delete of a tab pane, open or not: the tab button that opened it goes with
// its list item, as a slide's indicator does. Before, the button stayed and
// a click on the published page closed the open pane and showed nothing. A
// button that shares its item with other content goes alone, and one whose
// pane id another pane still has stays.
function test_designer_delete_pane_takes_its_tab()
{
	$answer = designer_collapse_state_run(
		designer_interactive_sets_js()
		. 'var third = tab(3, false); third.children.push(con("span", "badge")); nav.children.push(third); nav.children.push(tab(4, false));'
		. 'content.children.push(pane(3, false)); content.children.push(pane(4, false)); content.children.push(pane(4, false));'
		. 'function drop(i) { var gone = content.children[i]; content.children = content.children.filter(function (c) { return c !== gone; }); _sdAfterChildRemoved(root, content, gone, i); }'
		. 'function items() { return nav.children.map(function (li) { return li.children.map(function (c) { return at(c, "data-bs-target") || cls(c); }).join("+"); }); }'
		. 'var res = {}; drop(1); res.closed = items(); drop(1); res.shared = items(); drop(1); res.twin = items(); drop(0); res.open = items(); res.active = cls(btn(1));'
		. 'out(res);'
	);

	if ($answer === null) {
		return;
	}

	pg_assert_same(array('#p1', '#p3+badge', '#p4'), $answer['closed'], 'the closed pane\'s tab goes');
	pg_assert_same(array('#p1', 'badge', '#p4'), $answer['shared'], 'only the button goes from an item with other content');
	pg_assert_same(array('#p1', 'badge', '#p4'), $answer['twin'], 'a tab whose pane id is still on the page stays');
	pg_assert_same(array('badge', '#p4'), $answer['open'], 'the open pane\'s tab goes');
	pg_assert_same('nav-link active', $answer['active'], 'the tab left is the active one');
}

// Every delete path runs it: one element and a selection of several.
function test_designer_delete_wiring()
{
	$source = _test_blocks_js();
	$from = strpos($source, '    function onDelete(node) {');
	pg_assert_true($from !== false, 'onDelete() is found');
	pg_assert_contains('_sdAfterChildRemoved(', substr($source, (int) $from, 1500), 'onDelete() repairs the pair');
	$from = strpos($source, "var _had_protected = selectedNodes.some(_isDeleteProtected);");
	pg_assert_true($from !== false, 'the multi-delete is found');
	pg_assert_contains('_sdAfterChildRemoved(', substr($source, (int) $from, 1500), 'the multi-delete repairs the pair');
}

// The Components-tab modal's title is no heading element: the modal sits
// anywhere on the page, and an <h5> there broke the page's outline (the
// designer's audit: "heading level skipped, h2 -> h5"). Like the offcanvas,
// a `p` with the h5 class keeps the look; aria-labelledby names the dialog.
function test_designer_palette_modal_title_not_a_heading()
{
	$answer = designer_interactive_palette_run(
		'var res = {};'
		. '["modal", "offcanvas"].forEach(function (t) { var title = byCls(createFromPalette("component", { componentType: t }), t + "-title")[0]; res[t] = title.props.tag + "|" + title.props.cssClass; });'
		. 'out(res);'
	);

	if ($answer === null) {
		return;
	}

	pg_assert_same('p|modal-title h5', $answer['modal'], 'the modal title is a p with the h5 look');
	pg_assert_same('p|offcanvas-title h5', $answer['offcanvas'], 'the offcanvas title is a p with the h5 look');
}

// Slides reordered (dragged, or moved with the tree's arrows): the save and
// load pass puts the current indicator on the active slide's place; a
// carousel left with no active slide shows its first one. Before, the page
// opened on the moved slide with the first indicator current.
function test_designer_save_pass_lines_up_indicators()
{
	$answer = designer_collapse_state_run(
		designer_interactive_sets_js()
		. 'var moved = inner.children.shift(); inner.children.push(moved);'
		. '_normalizeToggleableShowState(root); var a = state().dots;'
		. 'inner.children.forEach(function (s) { s.props.cssClass = "carousel-item"; });'
		. '_normalizeToggleableShowState(root);'
		. 'out({ moved: a, none: [inner.children.map(cls), state().dots] });'
	);

	if ($answer === null) {
		return;
	}

	pg_assert_same(array('|null', '|null', 'active|true'), $answer['moved'], 'the third indicator is current, where the active slide now is');
	pg_assert_same(array(array('carousel-item active', 'carousel-item', 'carousel-item'), array('active|true', '|null', '|null')), $answer['none'], 'no active slide: the first one is, with its indicator');
}

// A Modal or Offcanvas taken from the Components tab comes with its opener:
// once the dialog is in the tree, a button goes right before it with
// data-bs-toggle and data-bs-target written to the dialog's id (and
// aria-controls on the offcanvas, as Bootstrap writes it). Before, the
// palette added the dialog alone and nothing on the published page opened it.
function test_designer_palette_dialog_comes_with_its_opener()
{
	$answer = designer_interactive_palette_run(
		'var page = createNode("semantic", { tag: "section", cssClass: "" }, []);'
		. 'function _findParentAnywhere(n) { return page.children.indexOf(n) !== -1 ? { parent: page, sid: 0 } : null; }'
		. 'var res = {};'
		. '["modal", "offcanvas"].forEach(function (t) {'
		. ' page.children = [];'
		. ' var dlg = createFromPalette("component", { componentType: t });'
		. ' page.children.push(dlg);'
		. ' var btn = _sdPlaceDialogOpener(dlg);'
		. ' var again = _sdPlaceDialogOpener(dlg);'
		. ' res[t] = { id: dlg.props.id, n: page.children.length, first: page.children[0] === btn, last: page.children[1] === dlg,'
		. '  tag: btn && btn.props.tag, cls: btn && btn.props.cssClass, text: btn && btn.props.text, type: btn && at(btn, "type"),'
		. '  toggle: btn && at(btn, "data-bs-toggle"), target: btn && at(btn, "data-bs-target"), controls: btn && at(btn, "aria-controls"), again: again };'
		. '});'
		. 'var loose = createFromPalette("component", { componentType: "modal" });'
		. 'res.notPlaced = _sdPlaceDialogOpener(loose);'
		. 'res.other = _sdPlaceDialogOpener(createFromPalette("component", { componentType: "dropdown" }));'
		. 'out(res);'
	);

	if ($answer === null) {
		return;
	}

	foreach (array('modal' => 'Open modal', 'offcanvas' => 'Open menu') as $kind => $text) {
		$a = $answer[$kind];
		pg_assert_same(2, $a['n'], $kind . ': the opener is added beside the dialog');
		pg_assert_true($a['first'] && $a['last'], $kind . ': the opener goes right before the dialog');
		pg_assert_same('button', $a['tag'], $kind . ': the opener is a button');
		pg_assert_contains('btn', (string) $a['cls'], $kind . ': the opener has the button look');
		pg_assert_same('button', $a['type'], $kind . ': the opener submits nothing');
		pg_assert_same($text, $a['text'], $kind . ': the opener says what it opens');
		pg_assert_same($kind, $a['toggle'], $kind . ': the opener toggles a ' . $kind);
		pg_assert_same('#' . $a['id'], $a['target'], $kind . ': the opener targets the dialog\'s id');
		pg_assert_same(null, $a['again'], $kind . ': the opener is added once');
	}
	pg_assert_same($answer['offcanvas']['id'], $answer['offcanvas']['controls'], 'the offcanvas opener names it in aria-controls');
	pg_assert_same(null, $answer['notPlaced'], 'a dialog not in the tree gets no opener');
	pg_assert_same(null, $answer['other'], 'another component gets no opener');
}

// Every Components-tab insert (drop, click, palette search, drop into a
// widget's tree, the document's place) puts the opener in once the dialog is
// in the tree.
function test_designer_palette_dialog_opener_wiring()
{
	$source = _test_blocks_js();

	foreach (array('    function handleDrop(', '    function _paletteInsert(', "                var _nNode = createFromPalette(dragData.type", "                var n = createFromPalette(type, extra);", '            place: function (list, skip) {') as $fn) {
		$from = strpos($source, $fn);
		pg_assert_true($from !== false, trim($fn) . ' exists');
		$body = substr($source, (int) $from, $fn === '    function handleDrop(' ? 9000 : 3600);
		pg_assert_true(strpos($body, '_sdPlaceDialogOpener(') !== false, trim($fn) . ' puts in the dialog\'s opener');
	}
}

// The opener and its dialog copied or pasted together keep opening each
// other: the paste gives the set fresh ids as one copy, so the button's
// target follows the dialog's new id. A button copied alone keeps opening
// the dialog it named.
function test_designer_paste_dialog_with_its_opener()
{
	$answer = designer_collapse_state_run(
		'function pair() { return [con("button", "btn btn-primary", [{ name: "type", value: "button" }, { name: "data-bs-toggle", value: "modal" }, { name: "data-bs-target", value: "#md_a" }]),'
		. ' sem("div", "modal fade", [{ name: "aria-labelledby", value: "md_a_title" }], [con("p", "modal-title h5", [], { id: "md_a_title" })], { id: "md_a" })]; }'
		. 'var set = pair(); _sdCopyFreshIds({ children: set }, { md_a: true, md_a_title: true });'
		. 'var alone = pair()[0]; _sdCopyFreshIds(alone, { md_a: true, md_a_title: true });'
		. 'out({ id: set[1].props.id, target: at(set[0], "data-bs-target"), lab: at(set[1], "aria-labelledby"), title: set[1].children[0].props.id, alone: at(alone, "data-bs-target") });'
	);

	if ($answer === null) {
		return;
	}

	pg_assert_true($answer['id'] !== 'md_a', 'the pasted dialog takes a new id');
	pg_assert_same('#' . $answer['id'], $answer['target'], 'the pasted opener follows its dialog');
	pg_assert_same($answer['title'], $answer['lab'], 'the pasted dialog stays named by its title');
	pg_assert_same('#md_a', $answer['alone'], 'a button copied alone opens the same dialog');

	$source = _test_blocks_js();
	$from = strpos($source, 'function _sdPasteNodes(');
	pg_assert_true($from !== false, '_sdPasteNodes exists');
	pg_assert_true(strpos(substr($source, (int) $from, 2500), '_sdCopyFreshIds({ children: ') !== false, 'a paste gives its nodes fresh ids as one set');
}
