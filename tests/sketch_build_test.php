<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * "Build the page" and "Build again" of a Prototype view sketch page
 * (assets/js/style_designer_sketchbuild.js, the part 'sketchbuild'): what
 * "Build again" does with each section, the page's children in the
 * sketch's order with what was added in Design kept in place, the
 * signatures, the part's file and the core's wiring. The pure functions run
 * in Node; skipped where Node cannot run.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Runs `$code` in Node with the part loaded through a stand-in
// definePart; `P` is its pure functions. `out` comes back decoded; null
// when Node cannot run.
function sketch_build_test_node($code)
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

	$script = "var window = {}, api = null;\n"
		. "var StyleDesigner = {definePart: function (name, f) { api = f({_sdT: function (s) { return s; }, esc: function (s) { return s; }}); }};\n"
		. file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer_sketchbuild.js') . "\n"
		. "var P = api.pure, out = null;\n"
		. "function sec(id, kind, more) { var s = {id: id, kind: kind, widget: null, columns: 1, buttons: 0, picture: false, heading: ''}; for (var k in (more || {})) s[k] = more[k]; return s; }\n"
		. "function n(id, text) { return {_id: 'sd_' + id, type: 'semantic', props: {_sketchId: id, text: text || ''}, children: []}; }\n"
		. $code . "\n"
		. 'console.log(JSON.stringify(out));';

	$file = @tempnam(sys_get_temp_dir(), 'pgsketchbuild');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $status);
	@unlink($file);

	pg_assert_same(0, $status, 'the Node script runs: ' . implode("\n", array_slice($out, 0, 8)));

	return json_decode(implode("\n", $out), true);
}

// Each section's fate: unchanged stays, changed and not edited is built
// again, changed and edited clashes, new is added, gone is removed; asked
// only for a removal or a clash.
function test_sketch_build_plan_sorts_the_sections()
{
	$out = sketch_build_test_node(<<<'JS'
var was = [sec(1, 'header'), sec(2, 'intro'), sec(3, 'features', {columns: 3}), sec(4, 'text'), sec(5, 'cta'), sec(6, 'footer')];
var nodes = {1: n(1), 2: n(2), 3: n(3), 4: n(4), 5: n(5), 6: n(6)};
var built = {}, now = {};
was.forEach(function (s) { built[s.id] = {sig: P.secSig(s), fp: P.nodeFp(nodes[s.id])}; now[s.id] = P.nodeFp(nodes[s.id]); });
// Intro edited in Design, its box changed; features gets four columns;
// text edited, box as it was; cta gone; a gallery new; the header has a
// button now (shared: stays).
now[2] = P.nodeFp(n(2, 'edited'));
now[4] = P.nodeFp(n(4, 'edited'));
var sections = [sec(1, 'header', {buttons: 1}), sec(2, 'intro', {heading: 'Hi'}), sec(3, 'features', {columns: 4}), sec(4, 'text'), sec(7, 'gallery'), sec(6, 'footer')];
var quiet = P.plan(sections.filter(function (s) { return s.id !== 7; }).concat([sec(5, 'cta')]), built, now);
var same = P.plan(was, built, (function () { var o = {}; was.forEach(function (s) { o[s.id] = P.nodeFp(nodes[s.id]); }); return o; })());
out = {plan: P.plan(sections, built, now), quiet: quiet.ask, same: [same.stay.length, same.ask]};
JS
	);

	if ($out === null) {
		return;
	}

	pg_assert_same(array('1', '4', '6'), $out['plan']['stay'], 'the shared header, the edited text whose box is the same and the footer stay');
	pg_assert_same(array('3'), $out['plan']['rebuild'], 'features changed and was not edited: built again');
	pg_assert_same(array('2'), $out['plan']['clash'], 'intro was edited and its box changed: a clash');
	pg_assert_same(array('7'), $out['plan']['add'], 'the gallery is new');
	pg_assert_same(array('5'), $out['plan']['remove'], 'the call to action left the sketch');
	pg_assert_true($out['plan']['ask'], 'a removal or a clash asks');
	pg_assert_true($out['quiet'], 'a clash alone asks too');
	pg_assert_same(array(6, false), $out['same'], 'nothing changed: everything stays and nothing is asked');
}

// A section never built (its node deleted in Design, or new) is added, and
// a build with only changes to rebuild asks nothing.
function test_sketch_build_plan_rebuilds_without_asking()
{
	$out = sketch_build_test_node(<<<'JS'
var a = sec(1, 'intro'), b = sec(2, 'text');
var built = {1: {sig: P.secSig(a), fp: P.nodeFp(n(1))}, 2: {sig: P.secSig(b), fp: P.nodeFp(n(2))}};
var pl = P.plan([sec(1, 'intro', {picture: true}), b], built, {1: P.nodeFp(n(1))});
out = [pl.rebuild, pl.add, pl.remove, pl.ask];
JS
	);

	if ($out === null) {
		return;
	}

	pg_assert_same(array(array('1'), array('2'), array(), false), $out, 'intro built again, the deleted text added again, nothing asked');
}

// The children in the sketch's order; what was added in Design stays after
// the section it followed, after a removed one after the one before it.
function test_sketch_build_arrange_keeps_added_nodes()
{
	$out = sketch_build_test_node(<<<'JS'
var mine = {_id: 'sd_90', type: 'semantic', props: {customName: 'mine'}, children: []};
var top = {_id: 'sd_91', type: 'semantic', props: {customName: 'top'}, children: []};
var late = {_id: 'sd_92', type: 'semantic', props: {customName: 'late'}, children: []};
var kids = [top, n(1), n(2), mine, n(3), late, n(4)];
var fresh = {1: n(1, 'a'), 2: n(2, 'b'), 4: n(4, 'd'), 5: n(5, 'e')};
var list = P.arrange(kids, ['1', '5', '2', '4'], function (id) { return fresh[id]; });
out = list.map(function (c) { return c.props.customName || String(c.props._sketchId); });
JS
	);

	if ($out === null) {
		return;
	}

	pg_assert_same(array('top', '1', '5', '2', 'mine', 'late', '4'), $out, 'top first, mine after 2, late (after the removed 3) after 2 as well');
}

// A section duplicated in Design carries the same _sketchId as the one it
// was copied from: the copy stays after it as a node added in Design, never
// dropped by "Build again".
function test_sketch_build_arrange_keeps_a_duplicated_section()
{
	$out = sketch_build_test_node(<<<'JS'
var copy = n(2, 'my copy');
var kids = [n(1), n(2), copy, n(3)];
var fresh = {1: n(1, 'a'), 2: n(2, 'b'), 3: n(3, 'c')};
var list = P.arrange(kids, ['1', '2', '3'], function (id) { return fresh[id]; });
out = list.map(function (c) { return c.props.text || ''; });
JS
	);

	if ($out === null) {
		return;
	}

	pg_assert_same(array('a', 'b', 'my copy', 'c'), $out, 'the copy stays after the section it was copied from');
}

// A section "Build again" keeps on the page keeps the fingerprint it was
// built with, so an edit made in Design still counts as one afterwards and
// a later box change asks before it is built again.
function test_sketch_build_kept_sections_keep_their_fingerprint()
{
	$out = sketch_build_test_node(<<<'JS'
var built = n(2, 'sample'), edited = n(2, 'my words');
var was = {2: {sig: 's2', fp: P.nodeFp(built)}, 3: {sig: 's3', fp: 'f3'}};
var secs = {2: {sig: 's2b', fp: P.nodeFp(edited)}, 3: {sig: 's3b', fp: 'f3b'}};
P.keptFp(secs, was, {2: edited});
var after = P.plan([sec(2, 'intro', {heading: 'New'})], {2: {sig: 'other', fp: secs[2].fp}}, {2: P.nodeFp(edited)});
out = [secs[2].fp === P.nodeFp(built), secs[2].sig, secs[3].fp, after.clash];
JS
	);

	if ($out === null) {
		return;
	}

	pg_assert_same(array(true, 's2b', 'f3b', array('2')), $out, 'the kept section keeps its built fingerprint and clashes on its next box change; a rebuilt one takes its new one');
}

// What the built draft was built from is read from the draft itself: an
// undo in Design of a "Build again" brings back the older sketch, so
// "Build again" is offered again.
function test_sketch_build_built_sig_comes_from_the_draft()
{
	$out = sketch_build_test_node(<<<'JS'
var page = {id: 1, built: {uid: 'u', sig: 'new'}, boxes: []};
out = [
	P.keptSig(page, {props: {_sketch: {uid: 'u', sig: 'old'}}}),
	P.keptSig(page, {props: {}}),
	P.keptSig(page, null)
];
JS
	);

	if ($out === null) {
		return;
	}

	pg_assert_same(array('old', 'new', 'new'), $out, 'the draft\'s kept sketch first, the browser\'s mark when the draft has none');
}

// The signatures: a moved box changes the sketch's, not the section's; an
// edit changes the node's, its ids and open marks do not.
function test_sketch_build_signatures()
{
	$out = sketch_build_test_node(<<<'JS'
var page = {id: 1, boxes: [{id: 2, x: 0, y: 0, w: 100, h: 40, kind: '', text: ''}]};
var moved = {id: 1, boxes: [{id: 2, x: 8, y: 0, w: 100, h: 40, kind: '', text: ''}]};
var typed = {id: 1, boxes: page.boxes, details: {type: 'catalog'}};
var a = n(3, 'x'), b = JSON.parse(JSON.stringify(a));
b._id = 'sd_77'; b.props._expanded = true;
out = [
	P.boxSig(page) === P.boxSig(moved), P.boxSig(page) === P.boxSig(typed),
	P.secSig(sec(1, 'intro')) === P.secSig(sec(1, 'intro', {top: 40})),
	P.nodeFp(a) === P.nodeFp(b), P.nodeFp(a) === P.nodeFp(n(3, 'y'))
];
JS
	);

	if ($out === null) {
		return;
	}

	pg_assert_same(array(false, false, true, true, false), $out, 'box moved and page type change the sketch; place not the section; ids not the node; text does');
}

// The arrow keys of a row in the unsure list: round the options; a kind
// chosen under "Something else" goes to the first option on the right and
// the last on the left.
function test_sketch_build_arrow_keys_step_the_kinds()
{
	$out = sketch_build_test_node(<<<'JS'
var k = ['cards', 'features', 'text'];
out = [
	P.stepKind(k, 'cards', 1), P.stepKind(k, 'text', 1), P.stepKind(k, 'cards', -1), P.stepKind(k, 'features', -1),
	P.stepKind(k, 'form', 1), P.stepKind(k, 'form', -1), P.stepKind([], 'form', 1)
];
JS
	);

	if ($out === null) {
		return;
	}

	pg_assert_same(array('features', 'cards', 'text', 'cards', 'cards', 'text', ''), $out, 'next and previous round the end; from another kind right is the first, left the last');
}

// A form the host cannot make a widget falls back to its spare block, marked
// loose; a made widget keeps the spare out of the block styles.
function test_sketch_build_form_widget_or_spare()
{
	$out = sketch_build_test_node(<<<'JS'
var failed = {catch: function (f) { return f(); }};
var fine = {catch: function () { return 'widget'; }};
var spare = {type: 'semantic'};
var a = {kind: 'form', widget: 'form', block: 'contact-form', spare: spare};
var b = {kind: 'form', widget: 'form', block: 'contact-form', spare: spare};
var c = {kind: 'catalog', widget: 'catalog', block: null, spare: null};
var gotA = P.widgetOr(failed, a);
var gotB = P.widgetOr(fine, b);
var gotC = P.widgetOr(failed, c);
var placed = [b, {kind: 'intro', block: 'hero-centered'}];
placed.blocks = ['contact-form', 'hero-centered'];
var drawn = [a];
drawn.blocks = ['contact-form'];
out = {
	a: [gotA === spare, !!a.loose],
	b: [gotB, !!b.loose],
	c: gotC === failed,
	blocks: [P.usedBlocks(placed), P.usedBlocks(drawn)],
	loose: [P.loose(placed), P.loose(drawn)]
};
JS
	);

	if ($out === null) {
		return;
	}

	pg_assert_same(array(true, true), $out['a'], 'a widget not made: the spare block, marked loose');
	pg_assert_same(array('widget', false), $out['b'], 'a widget made is placed');
	pg_assert_true($out['c'], 'a widget with no spare is the host\'s answer as it is');
	pg_assert_same(array(array('hero-centered'), array('contact-form')), $out['blocks'], 'the spare block\'s styles only when it was placed');
	pg_assert_same(array(false, true), $out['loose'], 'the page says when its form is loose');

	$core = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js'));
	pg_assert_contains("form: 'custom_form' }", $core, 'the form band is a Custom Form widget');
	pg_assert_contains("if (form) cfg.form_source = 'page';", $core, 'its fields are the page\'s own form');
	pg_assert_contains("{ name: 'email', label: _sdT('Email'), type: 'email address', required: true, contact_field: 'email_address' }", $core, 'name, email, subject and message');
	pg_assert_same(2, substr_count($core, '_sdSketchSeedForm(p, children);'), 'a new page and a page built again are told at the site\'s address');
}

// A placed widget is the same widget whatever its box's heading or
// buttons: its edits live in the widget, never on the page, so "Build
// again" keeps it unless its kind changed. A spare placed for a widget not
// made is built again as any section.
function test_sketch_build_again_keeps_a_placed_widget()
{
	$out = sketch_build_test_node(<<<'JS'
var form = sec(3, 'form', {widget: 'form', heading: 'Contact'});
var ref = {_id: 'sd_9', type: 'shared_ref', props: {sharedId: 9, sharedName: 'Form', _sketchId: 3}, children: []};
var spare = n(3, 'spare');
var page = {id: 1, boxes: []};
var placed = P.meta('u1', page, {sections: [form]}, [ref]).secs;
var loose = P.meta('u1', page, {sections: [form]}, [spare]).secs;
var renamed = sec(3, 'form', {widget: 'form', heading: 'Write to us', buttons: 1});
var other = sec(3, 'text', {heading: 'Write to us'});
out = {
	meta: [placed[3].widget || '', loose[3].widget || ''],
	kinds: [placed[3].kind, loose[3].kind],
	renamed: P.plan([renamed], placed, {3: P.nodeFp(ref)}).stay,
	kind: P.plan([other], placed, {3: P.nodeFp(ref)}).rebuild,
	spare: P.plan([renamed], loose, {3: P.nodeFp(spare)}).rebuild
};
JS
	);

	if ($out === null) {
		return;
	}

	pg_assert_same(array('form', ''), $out['meta'], 'the draft keeps which sections are placed widgets');
	pg_assert_same(array('form', 'form'), $out['kinds'], 'the draft keeps each section\'s kind, sent with its texts');
	pg_assert_same(array('3'), $out['renamed'], 'a placed form whose box changed heading and buttons stays');
	pg_assert_same(array('3'), $out['kind'], 'a placed form whose box is now another kind is built again');
	pg_assert_same(array('3'), $out['spare'], 'a spare block is built again when its box changed');
}

// The part is handed to every editor, loads the reader and the builder
// first, and the core loads it when the switch goes on, draws through it
// and keeps a built sketch.
function test_sketch_build_wiring()
{
	$part = pg_designer_part_files();
	pg_assert_true(isset($part['sketchbuild']), 'the part sketchbuild exists');
	pg_assert_same('always', $part['sketchbuild']['when'], 'every editor may build');
	pg_assert_same(array('assets/js/pg_sketch_reader.js', 'assets/js/pg_sketch_builder.js', 'assets/js/style_designer_sketchbuild.js'), $part['sketchbuild']['sources'], 'the reader and builder before the part');

	$core = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js'));
	pg_assert_contains("_sdPartLoad('sketchbuild')", $core, 'the switch loads the part');
	pg_assert_contains("_sdPartApis.sketchbuild.fill(_sdSketchBuildHost()", $core, 'the frame is drawn through the part');
	pg_assert_contains("_sdPartApis.sketchbuild.escape()", $core, 'Escape closes the list or the question');
	pg_assert_contains("id: 'act_sketch_build'", $core, 'the command palette lists Build the page');
	pg_assert_contains("if (p.built && /^[a-z0-9]{4,40}$/", $core, 'the stored sketch keeps what was built');
	pg_assert_contains("function _sdSketchRoot(meta, children) {\n        var props = { _sketch: meta };", $core, 'the root keeps the sketch');
	pg_assert_contains('tree: _sdSketchRoot(meta, children),', $core, 'the draft is made with that root');
	pg_assert_false(strpos($core, "pg_sketch_reader.js") !== false && strpos($core, '<script') !== false && preg_match('#<script[^>]+pg_sketch_reader#', $core) === 1, 'no script tag for the reader');
}
