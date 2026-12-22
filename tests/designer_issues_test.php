<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the "Check for issues" window's shape (assets/js/
 * pg_design_issues.js): each page's Publish check findings gathered into
 * the window's groups over the whole design, their counts and order, a
 * check that could not run kept apart, and the group shown at opening.
 * The script runs under Node; on a machine without Node the runs are
 * skipped.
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

// The decoded JSON `$expr` prints after the script is loaded; null without
// Node.
function designer_issues_test_eval($expr)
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

	$file = @tempnam(sys_get_temp_dir(), 'pgsdiss');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_design_issues.js')
		. "\nconsole.log(JSON.stringify(" . $expr . '));');
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	pg_assert_same(0, $code, implode("\n", $out));

	return json_decode(implode("\n", $out), true);
}

// As designer_issues_test_eval(), with the User Styles and custom style
// helpers loaded before the script.
function designer_issues_test_eval_styles($expr)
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

	$file = @tempnam(sys_get_temp_dir(), 'pgsdiss');

	if ($file === false) {
		return null;
	}

	$js = PG_FUNCTIONS_DIR . '/assets/js/';
	file_put_contents($file, "var window = globalThis;\n"
		. pg_test_read_source($js . 'pg_user_styles.js') . "\n"
		. pg_test_read_source($js . 'pg_custom_style.js') . "\n"
		. pg_test_read_source($js . 'pg_design_issues.js')
		. "\nconsole.log(JSON.stringify(" . $expr . '));');
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	pg_assert_same(0, $code, implode("\n", $out));

	return json_decode(implode("\n", $out), true);
}

// Two pages' findings in the shape PgPublishFindings gives them.
function designer_issues_test_pages()
{
	return '[{ key: "p1", name: "Home", found: ['
		. '{ id: "a", group: "a11y", level: "look", code: "img_alt" },'
		. '{ id: "b", group: "links", level: "block", code: "link_broken" },'
		. '{ id: "c", group: "weight", level: "look", code: "img_no_size" },'
		. '{ id: "d", group: "seo", level: "failed", code: "seo_failed" }'
		. '] }, { key: "p2", name: "About", found: ['
		. '{ id: "e", group: "content", level: "look", code: "sample_text" },'
		. '{ id: "f", group: "a11y", level: "block", code: "a11y_page_title" },'
		. '{ id: "g", group: "links", level: "look", code: "link_empty" }'
		. '] }, { key: "p3", name: "Contact", found: null }]';
}

// The window's groups, in order; the Publish check's groups map onto them,
// Weight and Content together under "Before publishing".
function test_designer_issues_groups()
{
	$got = designer_issues_test_eval('[PgDesignIssues.groups(), ["a11y", "links", "seo", "weight", "content", "other"].map(function (g) {'
		. ' return PgDesignIssues.groupOf({ group: g }); }), ["classes", "inline"].map(function (g) { return PgDesignIssues.groupOf({ group: g }); })]');

	if ($got === null) {
		return;
	}

	pg_assert_same(array('html', 'links', 'seo', 'publish', 'classes', 'inline'), $got[0]);
	pg_assert_same(array('html', 'links', 'seo', 'publish', 'publish', 'publish'), $got[1]);
	pg_assert_same(array('classes', 'inline'), $got[2], 'the window\'s own checks keep their groups');
}

// Every page's findings in one list: by group, blocking first, then the
// pages' order; counts per group; a failed check named per group, not
// counted; a page that could not be checked listed apart.
function test_designer_issues_gather()
{
	$got = designer_issues_test_eval('PgDesignIssues.gather(' . designer_issues_test_pages() . ')');

	if ($got === null) {
		return;
	}

	pg_assert_same(array('f', 'a', 'b', 'g', 'c', 'e'), array_map(function ($r) { return $r['finding']['id']; }, $got['rows']));
	pg_assert_same(array('html', 'p2', 'About', 'block'), array($got['rows'][0]['group'], $got['rows'][0]['key'], $got['rows'][0]['page'], $got['rows'][0]['level']));
	pg_assert_same(array('html' => 2, 'links' => 2, 'seo' => 0, 'publish' => 2, 'classes' => 0, 'inline' => 0), $got['counts']);
	pg_assert_same(6, $got['total']);
	pg_assert_same(2, $got['blocking']);
	pg_assert_same(array('html' => array(), 'links' => array(), 'seo' => array('Home'), 'publish' => array(), 'classes' => array(), 'inline' => array()), $got['failed']);
	pg_assert_same(array('Contact'), $got['unchecked']);
	pg_assert_same(2, $got['checked']);
}

// Nothing found anywhere: empty rows and zero counts.
function test_designer_issues_gather_empty()
{
	$got = designer_issues_test_eval('PgDesignIssues.gather([{ key: "p1", name: "Home", found: [] }, null])');

	if ($got === null) {
		return;
	}

	pg_assert_same(array(), $got['rows']);
	pg_assert_same(0, $got['total']);
	pg_assert_same(array(), $got['unchecked']);
	pg_assert_same(1, $got['checked']);
}

// The group shown: the one asked for when it has something, else the first
// with findings, else the first with a failed check, else the first.
function test_designer_issues_pick()
{
	$got = designer_issues_test_eval('(function () { var s = PgDesignIssues.gather(' . designer_issues_test_pages() . ');'
		. ' var none = PgDesignIssues.gather([]);'
		. ' var failed = PgDesignIssues.gather([{ key: "p", name: "P", found: [{ id: "x", group: "seo", level: "failed" }] }]);'
		. ' return [PgDesignIssues.pick(s, "links"), PgDesignIssues.pick(s, "seo"), PgDesignIssues.pick(s, ""),'
		. ' PgDesignIssues.pick(none, "links"), PgDesignIssues.pick(failed, ""), PgDesignIssues.inGroup(s, "links").map(function (r) { return r.finding.id; })]; })()');

	if ($got === null) {
		return;
	}

	pg_assert_same(array('links', 'seo', 'html', 'html', 'seo', array('b', 'g')), $got);
}

// A page's tree with classes and inline styles, as the designer keeps it.
function designer_issues_test_tree()
{
	return '{ _id: "r", type: "root", props: {}, children: ['
		. '{ _id: 1, type: "section", props: { cssClass: "container hero-x pgs-ab12cd", _attrs: [{ name: "style", value: "color: red; padding: 4px" }] }, children: ['
		. '{ _id: 2, type: "p", props: { cssClass: "active pg-fx bi bi-star software_price sd-ghost lead ghost-y" } },'
		. '{ _id: 3, type: "p", props: { cssClass: "ghost-y", _attrs: [{ name: "style", value: "  " }] } },'
		. '{ _id: 4, type: "p", props: { cssClass: "{__kind}-x", _attrs: [{ name: "style", value: "color: {__colour}" }] } },'
		. '{ _id: 5, type: "p", props: { cssClass: "bound-z", _bindings: { cssClass: "kind", style: "colour" }, _attrs: [{ name: "Style", value: "margin: 0" }] } },'
		. '{ _id: 6, type: "shared_ref", props: { cssClass: "ref-only", _attrs: [{ name: "style", value: "margin: 0" }] }, children: [] }'
		. '] }] }';
}

// The classes any stylesheet defines, read from the selectors: escaped
// names unescaped, numbers and pseudo-classes not taken for classes.
function test_designer_issues_defined_classes()
{
	$got = designer_issues_test_eval('Object.keys(PgDesignIssues.definedClasses(['
		. '".container, .hero-x > a:hover", ".md\\\\:flex .w-1\\\\/2", "a[href$=\\".x\\"]", "@media (min-width: 1.5em)", ".a.b::before", "", null'
		. '])).sort()');

	if ($got === null) {
		return;
	}

	pg_assert_same(array('a', 'b', 'container', 'hero-x', 'md:flex', 'w-1/2', 'x'), $got);
}

// A class starting with a digit, as the browser writes its selector
// (".\\32 col", ".-\\31 x"), is read whole: its escaped first letter takes
// its number and the space that ends it. A code point past the BMP is one
// letter.
function test_designer_issues_defined_classes_escaped_first_letter()
{
	$got = designer_issues_test_eval('Object.keys(PgDesignIssues.definedClasses(['
		. '".\\\\32 col", ".-\\\\31 x > p", ".\\\\1F600 a", ".\\\\0 z"'
		. '])).sort()');

	if ($got === null) {
		return;
	}

	pg_assert_same(array('-1x', '2col', "\u{1F600}a", "\u{FFFD}z"), $got);
}

// Classes an element carries that no stylesheet defines: one finding per
// element and class, each named (a custom style class whose rule is gone
// too); state classes, the site's and the icon
// families, a class built from a token, a bound class and a shared
// component's placement never listed.
function test_designer_issues_class_findings()
{
	$got = designer_issues_test_eval('PgDesignIssues.classFindings(' . designer_issues_test_tree() . ', { container: true, lead: true })');

	if ($got === null) {
		return;
	}

	pg_assert_same(array(
		array('1', 'hero-x'),
		array('1', 'pgs-ab12cd'),
		array('2', 'ghost-y'),
		array('3', 'ghost-y'),
	), array_map(function ($f) { return array($f['node'], $f['cls']); }, $got));
	pg_assert_same(array('classes', 'look', 'class_undefined'), array($got[0]['group'], $got[0]['level'], $got[0]['code']));
	pg_assert_same(4, count(array_unique(array_map(function ($f) { return $f['id']; }, $got))), 'each finding has its own id');
}

// Inline styles that can move into the element's own class: a written
// style only, never an empty one, one built from a token, a bound style or
// a shared component's placement.
function test_designer_issues_inline_findings()
{
	$got = designer_issues_test_eval('PgDesignIssues.inlineFindings(' . designer_issues_test_tree() . ')');

	if ($got === null) {
		return;
	}

	pg_assert_same(1, count($got));
	pg_assert_same(array('1', 'inline', 'look', 'inline_style', 'color: red; padding: 4px'),
		array($got[0]['node'], $got[0]['group'], $got[0]['level'], $got[0]['code'], $got[0]['style']));
}

// "Move into a class": the inline declarations come after what the class
// already holds, so they keep winning as they did inline; "Remove the
// class" drops one class and keeps the others' order.
function test_designer_issues_moved_body_and_class_removed()
{
	$got = designer_issues_test_eval('[PgDesignIssues.movedBody("margin: 0;\\n", [{ name: "color", value: "red" }, { name: "padding", value: "4px !important" }]),'
		. ' PgDesignIssues.movedBody("", [{ name: "color", value: "red" }]),'
		. ' PgDesignIssues.movedBody("margin: 0", [{ name: "", value: "x" }]),'
		. ' PgDesignIssues.withoutClass("a  ghost-y b ghost-y", "ghost-y"), PgDesignIssues.withoutClass("", "x")]');

	if ($got === null) {
		return;
	}

	pg_assert_same(array("margin: 0;\ncolor: red;\npadding: 4px !important;", 'color: red;', 'margin: 0', 'a b', ''), $got);
}

// The window's own findings gathered with the Publish check's: under
// Classes and Inline styles, after the other groups.
function test_designer_issues_gather_own_groups()
{
	$got = designer_issues_test_eval('PgDesignIssues.gather([{ key: "p1", name: "Home", found: ['
		. '{ id: "i", group: "inline", level: "look", code: "inline_style" },'
		. '{ id: "c", group: "classes", level: "look", code: "class_undefined" },'
		. '{ id: "a", group: "a11y", level: "look", code: "img_alt" },'
		. '{ id: "f", group: "classes", level: "failed", code: "classes_failed" }'
		. '] }])');

	if ($got === null) {
		return;
	}

	pg_assert_same(array('a', 'c', 'i'), array_map(function ($r) { return $r['finding']['id']; }, $got['rows']));
	pg_assert_same(array('Home'), $got['failed']['classes']);
	pg_assert_same(1, $got['counts']['inline']);
}

// "Move into a class": an element without a custom style class gets the
// free one; its own class takes the declarations after its own; a class
// another element shares is split first, so the other element keeps its
// look and only the moved element gets the inline declarations.
function test_designer_issues_move_into_shared_class()
{
	$got = designer_issues_test_eval_styles('['
		. 'PgDesignIssues.moveInto("", "", 0, "pgs-bbbbbb", [{ name: "color", value: "red" }]),'
		. 'PgDesignIssues.moveInto(".pgs-aaaaaa {\\n  margin: 0;\\n}\\n", "pgs-aaaaaa", 1, "", [{ name: "color", value: "red" }]),'
		. 'PgDesignIssues.moveInto(".pgs-aaaaaa {\\n  margin: 0;\\n}\\n", "pgs-aaaaaa", 2, "pgs-bbbbbb", [{ name: "color", value: "red" }]),'
		. 'PgDesignIssues.moveInto("", "pgs-aaaaaa", 2, "", [{ name: "color", value: "red" }]),'
		. 'PgDesignIssues.moveInto("", "", 0, "pgs-bbbbbb", [])'
		. ']');

	if ($got === null) {
		return;
	}

	pg_assert_same(array('cls' => 'pgs-bbbbbb'), array('cls' => $got[0]['cls']));
	pg_assert_true(strpos($got[0]['text'], ".pgs-bbbbbb {\n  color: red;\n}") !== false, $got[0]['text']);
	pg_assert_same('pgs-aaaaaa', $got[1]['cls']);
	pg_assert_true(strpos($got[1]['text'], "margin: 0;\n  color: red;") !== false, $got[1]['text']);
	pg_assert_same('pgs-bbbbbb', $got[2]['cls']);
	pg_assert_true(strpos($got[2]['text'], ".pgs-aaaaaa {\n  margin: 0;\n}") !== false, $got[2]['text']);
	pg_assert_true(strpos($got[2]['text'], ".pgs-bbbbbb {\n  margin: 0;\n  color: red;\n}") !== false, $got[2]['text']);
	pg_assert_same(null, $got[3]);
	pg_assert_same(null, $got[4]);
}

// A fake canvas element for staying(): it carries `cls`; a selector
// matches when its last compound's classes are all on it (ancestors and
// states are taken as true: staying() writes a state as `:is(*)`).
function designer_issues_test_matcher($cls)
{
	return 'function (s) { var last = s.replace(/:is\\(\\*\\)/g, "").trim().split(/\\s*[\\s>+~]\\s*/).pop();'
		. ' return last.split(".").filter(Boolean).every(function (c) { return ' . json_encode($cls) . '.indexOf(c) >= 0; }); }';
}

// Which inline declarations "Move into a class" moves: only those no rule
// of the canvas would set over the element's own class, its states taken
// as true. The cases of the decision on #15897.
function test_designer_issues_staying_keeps_the_look()
{
	$btn = '[{ selector: ".btn", props: [{ name: "background-color" }, { name: "padding-top" }], after: false },'
		. '{ selector: ".btn:hover, .btn:focus-visible", props: [{ name: "background-color" }, { name: "color" }], after: false },'
		. '{ selector: "p", props: [{ name: "margin-top" }], after: false },'
		. '{ selector: ".navbar-nav .nav-link.active, .navbar-nav .nav-link.show", props: [{ name: "color" }], after: false },'
		. '{ selector: ".text-danger", props: [{ name: "color", important: true }], after: false },'
		. '{ selector: ".btn::before", props: [{ name: "margin-top" }], after: false }]';
	$names = 'function (r) { return [r.move.map(function (d) { return d.name; }), r.stay.map(function (d) { return d.name; })]; }';
	$got = designer_issues_test_eval('[' .
		// A button's background: .btn:hover (0,2,0) beats the class.
		'PgDesignIssues.staying([{ name: "background-color", value: "#e11d48" }], ' . $btn . ', ' . designer_issues_test_matcher(array('btn', 'pgs-a')) . '),'
		// An active nav link's colour: (0,3,0).
		. 'PgDesignIssues.staying([{ name: "color", value: "#fff" }], ' . $btn . ', ' . designer_issues_test_matcher(array('nav-link', 'active')) . '),'
		// A plain block's margin-top: only `p` (0,0,1) sets it.
		. 'PgDesignIssues.staying([{ name: "margin-top", value: "2rem" }], ' . $btn . ', ' . designer_issues_test_matcher(array('lead')) . '),'
		// Both on a button: the margin moves, the background stays.
		. 'PgDesignIssues.staying([{ name: "background-color", value: "red" }, { name: "margin-top", value: "1rem" }], ' . $btn . ', ' . designer_issues_test_matcher(array('btn')) . '),'
		// A utility with !important on the property: it beat the inline value already.
		. 'PgDesignIssues.staying([{ name: "color", value: "#333" }], ' . $btn . ', ' . designer_issues_test_matcher(array('text-danger')) . '),'
		// A sheet that cannot be read: everything stays.
		. 'PgDesignIssues.staying([{ name: "margin-top", value: "2rem" }], null, ' . designer_issues_test_matcher(array('lead')) . ')'
		. '].map(' . $names . ')');

	if ($got === null) {
		return;
	}

	pg_assert_same(array(array(), array('background-color')), $got[0], 'button background stays');
	pg_assert_same(array(array(), array('color')), $got[1], 'active nav link colour stays');
	pg_assert_same(array(array('margin-top'), array()), $got[2], 'plain margin-top moves');
	pg_assert_same(array(array('margin-top'), array('background-color')), $got[3], 'one moves, one stays');
	pg_assert_same(array(array('color'), array()), $got[4], 'an !important utility does not hold it');
	pg_assert_same(array(array(), array('margin-top')), $got[5], 'unreadable sheet: stays');
}

// A shorthand meets its longhands, a rule of one class counts only when
// later than User Styles, an unsure selector counts as stronger, an
// inline !important meets only !important rules.
function test_designer_issues_staying_edges()
{
	$m = designer_issues_test_matcher(array('card', 'pgs-a'));
	$names = 'function (r) { return r.stay.map(function (d) { return d.name; }); }';
	$got = designer_issues_test_eval('[' .
		'PgDesignIssues.staying([{ name: "border-color", value: "red" }, { name: "margin", value: "0" }, { name: "color", value: "red" }],'
		. ' [{ selector: ".card.x, .card:hover", props: [{ name: "border-top-color" }, { name: "margin-left" }, { name: "background-color" }] }], ' . $m . '),'
		. 'PgDesignIssues.staying([{ name: "color", value: "red" }], [{ selector: ".card", props: [{ name: "color" }], after: false }], ' . $m . '),'
		. 'PgDesignIssues.staying([{ name: "color", value: "red" }], [{ selector: ".card", props: [{ name: "color" }], after: true }], ' . $m . '),'
		. 'PgDesignIssues.staying([{ name: "color", value: "red" }], [{ selector: ":is(.card)", props: [{ name: "color" }] }], ' . $m . '),'
		. 'PgDesignIssues.staying([{ name: "color", value: "red !important" }, { name: "gap", value: "1rem" }],'
		. ' [{ selector: "div .card", props: [{ name: "color" }, { name: "row-gap" }] }], ' . $m . '),'
		. 'PgDesignIssues.staying([{ name: "color", value: "red !important" }], [{ selector: "div .card", props: [{ name: "color", important: true }] }], ' . $m . '),'
		. 'PgDesignIssues.staying([{ name: "color", value: "red" }], [{ selector: ".nope:hover", props: [{ name: "color" }] }], ' . $m . ')'
		. '].map(' . $names . ')');

	if ($got === null) {
		return;
	}

	pg_assert_same(array('border-color', 'margin'), $got[0], 'shorthands meet longhands; color is not background-color');
	pg_assert_same(array(), $got[1], 'one class before User Styles loses');
	pg_assert_same(array('color'), $got[2], 'one class after the class rule wins');
	pg_assert_same(array('color'), $got[3], 'unsure selector counts as stronger');
	pg_assert_same(array('gap'), $got[4], 'inline !important beats a normal rule');
	pg_assert_same(array('color'), $got[5], 'inline !important meets an !important rule');
	pg_assert_same(array(), $got[6], 'a rule that does not match');
}

// The specificity reader: [ids, classes, types], null when it cannot be
// read for certain; selector lists split at the top level.
function test_designer_issues_specificity()
{
	$got = designer_issues_test_eval('[".btn", ".btn:hover", ".navbar-nav .nav-link.active", "#a > li a[href]", "a::before", "p:first-letter",'
		. ' "li:nth-child(2n+1)", "svg|rect", ".\\\\32 col", ":is(.a)", ".a:not(.b)", "& .x", "li:nth-child(2 of .x)", "*", "[data-x=\\"a,b\\"] .y"].map(PgDesignIssues.specificity)'
		. '.concat([PgDesignIssues.complexSelectors(".a, .b:is(.c, .d), [x=\\",\\"]")])');

	if ($got === null) {
		return;
	}

	pg_assert_same(array(
		array(0, 1, 0), array(0, 2, 0), array(0, 3, 0), array(1, 1, 2), array(0, 0, 2), array(0, 0, 2),
		array(0, 1, 1), array(0, 0, 1), array(0, 1, 0), null, null, null, null, array(0, 0, 0), array(0, 2, 0),
		array('.a', '.b:is(.c, .d)', '[x=","]'),
	), $got);
}

// The declarations that stay, written back as the element's style.
function test_designer_issues_style_text()
{
	$got = designer_issues_test_eval('[PgDesignIssues.styleText([{ name: "color", value: "red" }, { name: "margin", value: "0 !important" }]), PgDesignIssues.styleText([])]');

	if ($got === null) {
		return;
	}

	pg_assert_same(array('color: red; margin: 0 !important', ''), $got);
}

// The class's own base rule drops out; a User Styles rule after it, or a
// rule of the class in @media (a size's length), counts as later; a fresh
// class goes last, so only a later sheet is after it.
function test_designer_issues_cascade_after()
{
	$rules = '[{ selector: ".btn", props: [], us: -1 }, { selector: ".x", props: [], us: 0 }, { selector: ".pgs-a", props: [], us: 1 },'
		. ' { selector: ".y", props: [], us: 2 }, { selector: ".pgs-a", props: [], us: 3, media: true }, { selector: ".z", props: [], us: -1, late: true }]';
	$sel = 'function (l) { return l.map(function (r) { return r.selector + (r.after ? "+" : ""); }); }';
	$got = designer_issues_test_eval('[(' . $sel . ')(PgDesignIssues.cascadeAfter(' . $rules . ', "pgs-a")),'
		. ' (' . $sel . ')(PgDesignIssues.cascadeAfter(' . $rules . ', "")),'
		. ' (' . $sel . ')(PgDesignIssues.cascadeAfter([{ selector: ".x", props: [], us: 0 }, { selector: ".pgs-b", props: [], us: 1, media: true }], "pgs-b")),'
		. ' PgDesignIssues.cascadeAfter(null, "pgs-a")]');

	if ($got === null) {
		return;
	}

	pg_assert_same(array('.btn', '.x', '.y+', '.pgs-a+', '.z+'), $got[0]);
	pg_assert_same(array('.btn', '.x', '.pgs-a', '.y', '.pgs-a', '.z+'), $got[1]);
	pg_assert_same(array('.x', '.pgs-b+'), $got[2]);
	pg_assert_same(null, $got[3]);
}
