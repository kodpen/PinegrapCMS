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

	foreach (array('function onDuplicate(', 'function _sdPasteNodes(') as $fn) {
		$from = strpos($source, $fn);
		pg_assert_true($from !== false, $fn . ' exists');
		$body = substr($source, $from, 2500);
		pg_assert_true(strpos($body, '_sdCopyFreshIds(') !== false, $fn . ' gives its copy fresh ids');
	}
}
