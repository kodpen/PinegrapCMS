<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the "Opens" row of a button's and a link's Options: the page's
 * modals and offcanvases it lists, what a button wired by hand shows (its
 * dialog, or a missing target), and the two attributes a choice writes or
 * "Nothing" removes. The functions are cut out of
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

// A page with a modal, an offcanvas, a collapse and a modal inside a shared
// component reference (not walked: its tree is drawn per request).
function designer_opens_row_page_js()
{
	return 'var md = sem("div", "modal fade", [{ name: "tabindex", value: "-1" }], [], { id: "md_a", customName: "Sign up" });'
		. 'var oc = sem("div", "offcanvas offcanvas-end", [], [], { id: "oc_b" });'
		. 'var co = sem("div", "collapse", [], [], { id: "c1" });'
		. 'var noid = sem("div", "modal", [], []);'
		. 'var ref = N("shared_ref", { sharedId: 3 }, [sem("div", "modal", [], [], { id: "md_in_ref" })]);'
		. 'var root = N("root", {}, [sem("section", "", [], [md, co, noid]), oc, ref]);';
}

// The row lists the page's modals and offcanvases in page order with their
// kind and name; a collapse, a dialog without an id and a shared
// component's own tree are not listed.
function test_designer_opens_row_lists_dialogs()
{
	$answer = designer_collapse_state_run(
		designer_opens_row_page_js()
		. 'out(_sdDialogTargets([root]));'
	);

	if ($answer === null) {
		return;
	}

	pg_assert_same(array(
		array('id' => 'md_a', 'kind' => 'modal', 'name' => 'Sign up'),
		array('id' => 'oc_b', 'kind' => 'offcanvas', 'name' => ''),
	), $answer, 'the modal and the offcanvas, in page order');
}

// An offcanvas that is a drawer below a width only (`offcanvas-lg` alone, as
// Bootstrap writes it) is one too: its button does not say it is gone.
function test_designer_opens_row_lists_a_responsive_offcanvas()
{
	$answer = designer_collapse_state_run(
		'var oc = sem("div", "offcanvas-lg offcanvas-end", [], [sem("div", "offcanvas-header", [], [], { id: "h" })], { id: "oc_r" });'
		. 'out(_sdDialogTargets([N("root", {}, [oc])]));'
	);

	if ($answer === null) {
		return;
	}

	pg_assert_same(array(array('id' => 'oc_r', 'kind' => 'offcanvas', 'name' => '')), $answer);
}

// A button wired by hand shows its dialog; a link wired through its href
// too; a button whose dialog is gone says the target is missing; a button
// with no toggle, or a collapse toggle, opens nothing.
function test_designer_opens_row_reads_the_wiring()
{
	$answer = designer_collapse_state_run(
		designer_opens_row_page_js()
		. 'var t = _sdDialogTargets([root]);'
		. 'var hand = con("button", "btn", [{ name: "data-bs-toggle", value: "modal" }, { name: "data-bs-target", value: "#md_a" }]);'
		. 'var link = N("content", { contentType: "link", href: "#oc_b", _attrs: [{ name: "data-bs-toggle", value: "offcanvas" }] });'
		. 'var gone = con("button", "btn", [{ name: "data-bs-toggle", value: "modal" }, { name: "data-bs-target", value: "#md_deleted" }]);'
		. 'var plain = con("button", "btn", []);'
		. 'var coll = con("button", "btn", [{ name: "data-bs-toggle", value: "collapse" }, { name: "data-bs-target", value: "#c1" }]);'
		. 'out([hand, link, gone, plain, coll].map(function (n) { return _sdOpensState(n, t); }));'
	);

	if ($answer === null) {
		return;
	}

	pg_assert_same(array('id' => 'md_a', 'missing' => false), $answer[0], 'a button wired by hand shows its modal');
	pg_assert_same(array('id' => 'oc_b', 'missing' => false), $answer[1], 'a link wired by its href shows its offcanvas');
	pg_assert_same(array('id' => 'md_deleted', 'missing' => true), $answer[2], 'a deleted target is missing, not "Nothing"');
	pg_assert_same(array('id' => '', 'missing' => false), $answer[3], 'a plain button opens nothing');
	pg_assert_same(array('id' => '', 'missing' => false), $answer[4], 'a collapse toggle is not a dialog opener');
}

// Choosing a dialog writes data-bs-toggle with its kind and data-bs-target
// to its id, replacing an earlier choice; "Nothing" removes both and leaves
// the other attributes; a collapse toggle is not touched by "Nothing".
function test_designer_opens_row_writes_the_pair()
{
	$answer = designer_collapse_state_run(
		'var b = con("button", "btn", [{ name: "type", value: "button" }]);'
		. '_sdSetOpens(b, "md_a", "modal"); var one = JSON.stringify(b.props._attrs);'
		. '_sdSetOpens(b, "oc_b", "offcanvas"); var two = JSON.stringify(b.props._attrs);'
		. '_sdSetOpens(b, "", ""); var none = JSON.stringify(b.props._attrs);'
		. 'var c = con("button", "btn", [{ name: "data-bs-toggle", value: "collapse" }, { name: "data-bs-target", value: "#c1" }]);'
		. '_sdSetOpens(c, "", ""); var coll = JSON.stringify(c.props._attrs);'
		. 'var bare = N("content", { contentType: "link", href: "#" }); _sdSetOpens(bare, "md_a", "modal");'
		. 'out({ one: one, two: two, none: none, coll: coll, bare: at(bare, "data-bs-target") });'
	);

	if ($answer === null) {
		return;
	}

	pg_assert_same('[{"name":"type","value":"button"},{"name":"data-bs-toggle","value":"modal"},{"name":"data-bs-target","value":"#md_a"}]', $answer['one'], 'the pair is written');
	pg_assert_same('[{"name":"type","value":"button"},{"name":"data-bs-toggle","value":"offcanvas"},{"name":"data-bs-target","value":"#oc_b"}]', $answer['two'], 'another choice replaces the pair');
	pg_assert_same('[{"name":"type","value":"button"}]', $answer['none'], '"Nothing" removes the pair only');
	pg_assert_same('[{"name":"data-bs-toggle","value":"collapse"},{"name":"data-bs-target","value":"#c1"}]', $answer['coll'], 'a collapse toggle stays');
	pg_assert_same('#md_a', $answer['bare'], 'a node with no attributes yet takes the pair');
}
