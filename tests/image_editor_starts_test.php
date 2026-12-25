<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the image editor's "Start from a design" in the New image
 * dialog: the check of the designs index and of a design file, the purpose
 * filter, a text's fit and place, the "Your picture" box and the cut of a
 * picture filling it (run under Node), the shipped designs against the
 * labels and the font catalogue, and a design opened on an editor.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Runs $script with the model as M, the fonts catalogue as G and the
// shipped index as I and answers its JSON; null without Node.
function image_editor_starts_node($script)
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

	$file = @tempnam(sys_get_temp_dir(), 'pgiestarts');

	if ($file === false) {
		return null;
	}

	$dir = PG_FUNCTIONS_DIR . '/assets/canvas/';

	file_put_contents($file, 'global.window = global;' . "\n"
		. 'require(' . json_encode(PG_FUNCTIONS_DIR . '/assets/js/pg_google_fonts.js') . '); var G = window.PgGoogleFonts;' . "\n"
		. 'var M = require(' . json_encode(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor_model.js') . ');' . "\n"
		. 'var fs = require("fs"), I = JSON.parse(fs.readFileSync(' . json_encode($dir . 'designs.json') . ', "utf8"));' . "\n"
		. 'var D = function (id) { return JSON.parse(fs.readFileSync(' . json_encode($dir . 'designs/') . ' + id + ".json", "utf8")); };' . "\n"
		. 'var known = function (f) { return G.all().indexOf(f) >= 0; };' . "\n" . $script);

	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	return ($code === 0) ? json_decode(implode("\n", $out), true) : array('error' => implode("\n", $out));
}

// The index: an id [a-z0-9-] once, a purpose but 'all', a label key start…;
// the purposes in the chips' order; the filter.
function test_image_editor_starts_index()
{
	$r = image_editor_starts_node(
		'var d = function (id, o) { return Object.assign({ id: id, purpose: "sale", label: "startX" }, o || {}); };'
		. 'var list = M.startIndex({ designs: [d("a"), d("a"), d("B b"), d("all", { purpose: "all" }), d("p", { purpose: "poster" }), d("k", { label: "elementX" }), d("q", { purpose: "quote" }), null] });'
		. 'var many = []; for (var i = 0; i < 70; i++) { many.push(d("d" + i)); }'
		. 'console.log(JSON.stringify({ list: list, many: M.startIndex({ designs: many }).length, none: M.startIndex(null), purposes: M.START_PURPOSES,'
		. ' quote: M.startPurposeList(list, "quote").map(function (x) { return x.id; }), all: M.startPurposeList(list, "all").length }));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same(array(array('id' => 'a', 'purpose' => 'sale', 'label' => 'startX'), array('id' => 'q', 'purpose' => 'quote', 'label' => 'startX')), $r['list'], 'only well-formed entries, ids once');
	pg_assert_same(60, $r['many'], 'sixty at most');
	pg_assert_same(array(), $r['none'], 'no file is no design');
	pg_assert_same(array('all', 'post', 'story', 'banner', 'announcement', 'sale', 'event', 'quote', 'invitation'), $r['purposes'], 'the chips in order');
	pg_assert_same(array('q'), $r['quote'], 'a chip shows its purpose');
	pg_assert_same(2, $r['all'], 'All shows every design');
}

// A design file: its id must be the entry's, its size 16-8000, every layer
// well formed (one bad layer refuses the design); a text's font must be in
// the catalogue; defaults fill what a layer leaves out.
function test_image_editor_starts_design()
{
	$r = image_editor_starts_node(
		'var e = { id: "x", purpose: "sale", label: "startX" };'
		. 'var text = function (o) { return Object.assign({ type: "text", text: "startHead", font: "g:Montserrat", size: 60, weight: 700, color: "#FF0000", align: "center", x: 500, y: 100 }, o || {}); };'
		. 'var f = function (layers, o) { return Object.assign({ id: "x", width: 1000, height: 800, background: "#ABCDEF", layers: layers }, o || {}); };'
		. 'var good = M.startDesign(f([{ type: "slot", x: 0, y: 0, w: 400, h: 300, radius: 20 }, { type: "rect", x: 10, y: 10, w: 50, h: 50, color: "#000000", radius: 99 },'
		. ' { type: "star", x: 1, y: 1, w: 9, h: 9, color: "#000000" }, text()]), e, known);'
		. 'var bad = function (layer, o) { return M.startDesign(f([layer], o), e, known); };'
		. 'console.log(JSON.stringify({ good: good, wrongId: M.startDesign(f([text()], { id: "y" }), e, known), noLayers: M.startDesign(f([]), e, known),'
		. ' size: bad(text(), { width: 9000 }), font: bad(text({ font: "g:Not A Font" })), sysfont: bad(text({ font: "serif" })).layers[0].font, key: bad(text({ text: "Hello" })),'
		. ' color: bad(text({ color: "red" })), outside: bad(text({ x: 2000 })), shape: bad({ type: "path", x: 0, y: 0, w: 5, h: 5, color: "#000000" }),'
		. ' empty: bad({ type: "rect", x: 0, y: 0, w: 5, h: 5, color: "#000000", fill: "none" }), transparent: bad(text(), { background: "transparent" }).background,'
		. ' room: [bad(text({ align: "left", x: 100 })).layers[0].maxW, bad(text({ align: "right", x: 100 })).layers[0].maxW, bad(text({ x: 300 })).layers[0].maxW] }));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same(array(1000, 800, '#abcdef', 'sale', 'startX'), array($r['good']['width'], $r['good']['height'], $r['good']['background'], $r['good']['purpose'], $r['good']['label']), 'size, colour and the entry\'s purpose and label');
	$slot = $r['good']['layers'][0];
	ksort($slot);
	pg_assert_same(array('h' => 300, 'opacity' => 1, 'radius' => 20, 'rot' => 0, 'type' => 'slot', 'w' => 400, 'x' => 0, 'y' => 0), $slot, 'a slot');
	pg_assert_same(array(0, 'solid', 0, 'solid'), array($r['good']['layers'][1]['radius'], $r['good']['layers'][1]['fill'], $r['good']['layers'][1]['stroke'], $r['good']['layers'][1]['dash']), 'a rect: a radius beyond half a side dropped, solid fill');
	pg_assert_same(array(5, 0.48), array($r['good']['layers'][2]['points'], $r['good']['layers'][2]['inner']), 'a star\'s defaults');
	$t = $r['good']['layers'][3];
	pg_assert_same(array('startHead', 'g:Montserrat', '#ff0000', 'center', 1.2, 0, false, 1000), array($t['text'], $t['font'], $t['color'], $t['align'], $t['lineHeight'], $t['spacing'], $t['italic'], $t['maxW']), 'a text with its defaults');
	foreach (array('wrongId', 'noLayers', 'size', 'font', 'key', 'color', 'outside', 'shape', 'empty') as $k) {
		pg_assert_same(null, $r[$k], $k . ' refuses the design');
	}
	pg_assert_same('serif', $r['sysfont'], 'a system font is kept');
	pg_assert_same('transparent', $r['transparent'], 'a transparent board');
	pg_assert_same(array(900, 100, 600), $r['room'], 'the room a text has by its align');
}

// A text's layer, fit and place; the "Your picture" box; a picture's cut.
function test_image_editor_starts_layers()
{
	$r = image_editor_starts_node(
		'var d = { type: "text", text: "startHead", font: "serif", size: 60, weight: 700, italic: true, align: "center", color: "#112233", lineHeight: 1.1, spacing: 0.1, opacity: 1, x: 500, y: 40 };'
		. 'var l = M.startText(d, "Hello"), slot = M.startSlotLayer({ x: 10, y: 20, w: 600, h: 300, radius: 30, rot: 0, opacity: 1 }, "Your <picture>");'
		. 'console.log(JSON.stringify({ text: [l.type, l.text, l.font, l.size, l.weight, l.italic, l.align, l.color, l.lineHeight, l.spacing, l.rot],'
		. ' fit: [M.startTextFit(60, 400, 500), M.startTextFit(60, 1000, 500), M.startTextFit(60, 10000, 500)],'
		. ' place: [M.startTextPlace(d, 200), M.startTextPlace({ align: "left", x: 50, y: 7 }, 200), M.startTextPlace({ align: "right", x: 950, y: 7 }, 200)],'
		. ' slot: [slot.type, slot.kind, slot.slot, slot.name, slot.x, slot.y, slot.w, slot.h, slot.vb], escaped: slot.markup.indexOf("Your &lt;picture&gt;") > 0, dashed: slot.markup.indexOf("stroke-dasharray") > 0, rx: slot.markup.indexOf(\'rx="30"\') > 0,'
		. ' cover: [M.startCover(4000, 2000, 300, 300), M.startCover(1000, 3000, 400, 200), M.startCover(100, 100, 50, 100)] }));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same(array('text', 'Hello', 'serif', 60, 700, true, 'center', '#112233', 1.1, 0.1, 0), $r['text'], 'a text layer with the words');
	pg_assert_same(array(60, 30, 8), $r['fit'], 'a wide translation gets smaller, never under 8 px');
	pg_assert_same(array(array('x' => 400, 'y' => 40), array('x' => 50, 'y' => 7), array('x' => 750, 'y' => 7)), $r['place'], 'the anchor by the align');
	pg_assert_same(array('svg', 'g', true, 'Your <picture>', 10, 20, 600, 300, array('x' => 0, 'y' => 0, 'w' => 600, 'h' => 300)), $r['slot'], 'the box as an svg layer marked slot');
	pg_assert_true($r['escaped'] && $r['dashed'] && $r['rx'], 'dashed, rounded, its words escaped');
	pg_assert_same(array('sx' => 1000, 'sy' => 0, 'sw' => 2000, 'sh' => 2000, 'w' => 2000, 'h' => 2000), $r['cover'][0], 'a wide picture cut to a square in its middle');
	pg_assert_same(array('sx' => 0, 'sy' => 1250, 'sw' => 1000, 'sh' => 500, 'w' => 1000, 'h' => 500), $r['cover'][1], 'a tall picture cut to a wide box');
	pg_assert_same(array('sx' => 25, 'sy' => 0, 'sw' => 50, 'sh' => 100, 'w' => 50, 'h' => 100), $r['cover'][2], 'never more pixels than the picture has');
}

// The shipped designs: forty-four, each in the index, passing the check with
// its fonts in the catalogue, every text and name a label, the size a preset
// of the dialog; every purpose has three or more, in sizes that fit it, and
// every size is used.
function test_image_editor_starts_shipped()
{
	$r = image_editor_starts_node(
		'var out = M.startIndex(I).map(function (e) { var d = M.startDesign(D(e.id), e, known);'
		. ' return { id: e.id, purpose: e.purpose, label: e.label, ok: !!d, preset: d ? M.boardPreset(d.width, d.height) : "",'
		. ' texts: d ? d.layers.filter(function (l) { return l.type === "text"; }).map(function (l) { return l.text; }) : [],'
		. ' slots: d ? d.layers.filter(function (l) { return l.type === "slot"; }).length : 0 }; });'
		. 'console.log(JSON.stringify({ raw: I.designs.length, list: out }));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same(44, $r['raw'], 'forty-four designs in the index');
	pg_assert_same(44, count($r['list']), 'every entry passes the check');

	$strings = pg_image_editor_strings_starts();
	$presets = array();
	$purposes = array();
	// The sizes a purpose may take: a story is tall, a banner wide, the
	// others any but the story's where it reads as one.
	$fits = array(
		'post'         => array('square', 'portrait', 'share'),
		'story'        => array('story'),
		'banner'       => array('banner', 'share'),
		'announcement' => array('square', 'portrait', 'share', 'story'),
		'sale'         => array('square', 'portrait', 'share', 'story', 'banner'),
		'event'        => array('square', 'portrait', 'story', 'banner', 'share'),
		'quote'        => array('square', 'portrait', 'share', 'story'),
		'invitation'   => array('square', 'portrait', 'story', 'share'),
	);

	foreach ($r['list'] as $d) {
		pg_assert_true($d['ok'], $d['id'] . ': its file passes the check');
		pg_assert_true(isset($strings[$d['label']]), $d['id'] . ': its name is a label');
		pg_assert_true(isset($strings['startPurpose_' . $d['purpose']]), $d['id'] . ': its purpose has a chip');
		pg_assert_true($d['preset'] !== 'custom', $d['id'] . ': a size of the dialog');
		pg_assert_true(count($d['texts']) >= 3, $d['id'] . ': three texts or more');
		pg_assert_true(in_array($d['preset'], $fits[$d['purpose']], true), $d['id'] . ': a size that fits ' . $d['purpose']);
		$presets[$d['preset']] = true;
		$purposes[$d['purpose']] = isset($purposes[$d['purpose']]) ? $purposes[$d['purpose']] + 1 : 1;

		foreach ($d['texts'] as $key) {
			pg_assert_true(isset($strings[$key]), $d['id'] . ': ' . $key . ' is a label');
		}
	}

	pg_assert_same(5, count($presets), 'the designs use the five sizes');

	foreach (array_keys($fits) as $purpose) {
		pg_assert_true(isset($purposes[$purpose]) && ($purposes[$purpose] >= 3), $purpose . ': three designs or more');
	}
}

// The part is listed, bundled after the svg layers and before the menu,
// and its addresses reach the editor; the dialog has its head row hook.
function test_image_editor_starts_part()
{
	pg_assert_true(in_array('starts', pg_image_editor_parts(), true), 'the part is listed');

	$bundles = pg_js_bundles();
	$files = $bundles['assets/js/pg_image_editor.min.js'];
	$at = array_search('assets/js/pg_image_editor_starts.js', $files, true);

	pg_assert_true($at !== false, 'bundled');
	pg_assert_true($at > array_search('assets/js/pg_image_editor_svg.js', $files, true), 'after the svg layers');
	pg_assert_true($at > array_search('assets/js/pg_image_editor_artboard.js', $files, true), 'after the New image dialog');

	$urls = pg_image_editor_starts_urls();

	pg_assert_true(strpos($urls['index'], 'assets/canvas/designs.json?v=') !== false, 'the index address');
	pg_assert_true(substr($urls['base'], -strlen('assets/canvas/designs/')) === 'assets/canvas/designs/', 'the designs folder');
}

// A design opened on an editor: its board, its texts in the panel's words,
// fitted and placed, its box an svg slot; a picture fills the box as a
// picture layer in its place, in one undo step.
function test_image_editor_starts_open()
{
	if (!function_exists('exec')) {
		return;
	}

	$js = PG_FUNCTIONS_DIR . '/assets/js/';
	$head = 'global.document = { activeElement: null, addEventListener: function () {} }; global.navigator = { platform: "Linux" };' . "\n"
		. 'window.PgImageEditorModel = M;' . "\n";

	foreach (array('', '_layers', '_sticker', '_artboard', '_svg', '_starts') as $part) {
		$head .= 'require(' . json_encode($js . 'pg_image_editor' . $part . '.js') . ');' . "\n";
	}

	$r = image_editor_starts_node($head
		. 'var X = window.PgImageEditor.parts, Editor = X.Editor, none = function () {};' . "\n"
		. 'X.t = function (k) { return "[" + k + "]"; };' . "\n"
		. 'var e = Object.create(Editor.prototype); e.opts = {}; e.tools = { list: ["select", "sticker"], mini: false };' . "\n"
		. 'Editor.inits.forEach(function (fn) { try { fn.call(e); } catch (err) {} });' . "\n"
		. 'e.doc = M.newDocument({ blank: { width: 1080, height: 1080 } });' . "\n"
		. 'e.render = none; e.sheetOpen = false; e.layersOpen = true; e.slotPick("s1"); var pick = [e.tool, e.slotTarget, e.sheetOpen, e.layersOpen, e.stickerFiles.open];' . "\n"
		. 'e.textLayout = function (l) { return { w: l.text.length * l.size * 0.5, h: l.size * 1.2 }; };' . "\n"
		. 'var entry = M.startIndex(I).filter(function (x) { return x.id === "sale-square"; })[0], design = M.startDesign(D(entry.id), entry, known);' . "\n"
		. 'var made = e.startDocument(design), texts = made.layers.filter(function (l) { return l.type === "text"; }), slot = made.layers.filter(function (l) { return l.slot; })[0];' . "\n"
		. 'var ids = made.layers.map(function (l) { return l.id; });' . "\n"
		. 'e.doc.layers = made.layers; e.sel = []; e.steps = 0; e.change = function (fn) { this.steps++; fn(this.doc); }; e.select = function (s) { this.sel = s; }; e.render = e.renderPanel = none;' . "\n"
		. 'e.slotPut(slot.id, "data:image/png;base64,AAAA", "photo.png"); var put = e.doc.layers.filter(function (l) { return l.id === slot.id; })[0];' . "\n"
		. 'console.log(JSON.stringify({ board: made.artboard, count: made.layers.length, unique: ids.filter(function (id, i) { return ids.indexOf(id) === i; }).length,'
		. ' first: [texts[0].text, texts[0].x, texts[0].y, texts[0].size], slot: [slot.type, slot.name, slot.x, slot.w], order: e.doc.layers.indexOf(put),'
		. ' put: [put.type, put.src, put.fileName, put.x, put.y, put.w, put.h], steps: e.steps, sel: e.sel, pick: pick }));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same(array('width' => 1080, 'height' => 1080, 'background' => '#fff4e6'), $r['board'], 'the design\'s board');
	pg_assert_same(7, $r['count'], 'every layer');
	pg_assert_same(7, $r['unique'], 'each its own id');
	// "[startSaleHead]" is 15 letters at 130 px: 975 px under the stub, so
	// it shrinks to the 440 px it may take.
	pg_assert_same(array('[startSaleHead]', 70, 200, 58), $r['first'], 'the words, fitted, at the anchor');
	pg_assert_same(array('svg', '[startPicture]', 540, 540), $r['slot'], 'the box, named');
	pg_assert_same(0, $r['order'], 'the picture keeps the box\'s place in the stack');
	pg_assert_same(array('image', 'data:image/png;base64,AAAA', 'photo.png', 540, 0, 540, 1080), $r['put'], 'a picture layer in the box');
	pg_assert_same(1, $r['steps'], 'one undo step');
	pg_assert_same(array('image', 's1', true, false, true), $r['pick'], 'Choose a picture opens the Image panel with Picture from Files, the rail without Image, the sheet open');
}

// Every shipped design opened on an editor as the New image dialog's Create
// does, its document kept as a canvas save keeps it in Files, then opened
// again: the same board, every layer back, the texts editable words.
function test_image_editor_starts_each_opened_and_saved()
{
	if (!function_exists('exec')) {
		return;
	}

	$js = PG_FUNCTIONS_DIR . '/assets/js/';
	$head = 'global.document = { activeElement: null, addEventListener: function () {} }; global.navigator = { platform: "Linux" };' . "\n"
		. 'window.PgImageEditorModel = M;' . "\n";

	foreach (array('', '_layers', '_sticker', '_artboard', '_svg', '_starts') as $part) {
		$head .= 'require(' . json_encode($js . 'pg_image_editor' . $part . '.js') . ');' . "\n";
	}

	$r = image_editor_starts_node($head
		. 'var X = window.PgImageEditor.parts, Editor = X.Editor;' . "\n"
		. 'X.t = function (k) { return "[" + k + "]"; };' . "\n"
		. 'var e = Object.create(Editor.prototype); e.opts = {}; e.tools = { list: ["select", "image"] };' . "\n"
		. 'Editor.inits.forEach(function (fn) { try { fn.call(e); } catch (err) {} });' . "\n"
		. 'e.textLayout = function (l) { return { w: l.text.length * l.size * 0.5, h: l.size * 1.2 }; };' . "\n"
		. 'console.log(JSON.stringify(M.startIndex(I).map(function (entry) { var design = M.startDesign(D(entry.id), entry, known);' . "\n"
		. ' if (!design) { return { id: entry.id, doc: null }; }' . "\n"
		. ' var doc = M.newDocument({ blank: { width: 1080, height: 1080 } }), made = e.startDocument(design);' . "\n"
		. ' Object.keys(made.artboard).forEach(function (k) { doc.artboard[k] = made.artboard[k]; }); doc.layers = made.layers;' . "\n"
		. ' return { id: entry.id, doc: doc }; })));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_true(count($r) >= 6, 'the shipped designs');

	$kept = array();

	foreach ($r as $d) {
		pg_assert_true(is_array($d['doc']), $d['id'] . ': opens');
		$json = pg_image_editor_canvas_doc_json(json_decode(json_encode($d['doc'], JSON_UNESCAPED_SLASHES)));
		pg_assert_true($json !== '', $d['id'] . ': its document is kept as a canvas save keeps it');
		$kept[$d['id']] = $json;
	}

	$back = image_editor_starts_node('var K = ' . json_encode($kept) . ', out = {};' . "\n"
		. 'Object.keys(K).forEach(function (id) { var doc = M.canvasOpenDoc(JSON.parse(K[id]));' . "\n"
		. ' out[id] = doc ? { board: [doc.artboard.width, doc.artboard.height, doc.artboard.background], ground: [doc.artboard.grad || null, doc.artboard.texture || null], types: doc.layers.map(function (l) { return l.type; }),'
		. ' looks: doc.layers.map(function (l) { var o = {}; ' . json_encode(image_editor_starts_look_keys()) . '.forEach(function (k) { if (l[k] !== undefined && l[k] !== null) { o[k] = l[k]; } }); return o; }),'
		. ' texts: doc.layers.filter(function (l) { return l.type === "text"; }).map(function (l) { return l.text; }), slots: doc.layers.filter(function (l) { return l.slot; }).length } : null; });' . "\n"
		. 'console.log(JSON.stringify(out));'
	);

	pg_assert_false(isset($back['error']), isset($back['error']) ? $back['error'] : 'ran');

	foreach ($r as $d) {
		$o = $back[$d['id']];
		pg_assert_true(is_array($o), $d['id'] . ': opens again');
		pg_assert_same(array($d['doc']['artboard']['width'], $d['doc']['artboard']['height'], $d['doc']['artboard']['background']), $o['board'], $d['id'] . ': the same board');
		pg_assert_same(array_map(function ($l) { return $l['type']; }, $d['doc']['layers']), $o['types'], $d['id'] . ': every layer back in its order');
		pg_assert_same(array(isset($d['doc']['artboard']['grad']) ? $d['doc']['artboard']['grad'] : null, isset($d['doc']['artboard']['texture']) ? $d['doc']['artboard']['texture'] : null), $o['ground'], $d['id'] . ': the ground\'s gradient and texture kept');
		pg_assert_same(array_map(function ($l) { return image_editor_starts_looks_of($l); }, $d['doc']['layers']), $o['looks'], $d['id'] . ': every layer\'s looks kept');
		pg_assert_same(array_values(array_map(function ($l) { return $l['text']; }, array_filter($d['doc']['layers'], function ($l) { return $l['type'] === 'text'; }))), $o['texts'], $d['id'] . ': the texts as words');
		pg_assert_same(count(array_filter($d['doc']['layers'], function ($l) { return !empty($l['slot']); })), $o['slots'], $d['id'] . ': the "Your picture" boxes kept');
	}
}

// A picture filling a "Your picture" box is kept as a JPEG only when it came
// as one: a GIF or WebP (a logo, a sticker) keeps its see-through parts as a
// PNG instead of turning black.
function test_image_editor_starts_picture_type()
{
	$r = image_editor_starts_node(
		'console.log(JSON.stringify([M.startPictureType("photo.JPG", "/photo.JPG"), M.startPictureType("a.jpeg", ""), M.startPictureType("", "data:image/jpeg;base64,AA"),'
		. ' M.startPictureType("logo.webp", "/logo.webp"), M.startPictureType("spin.gif", "data:image/gif;base64,AA"), M.startPictureType("a.png", ""), M.startPictureType("", "")]));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same(array('image/jpeg', 'image/jpeg', 'image/jpeg', 'image/png', 'image/png', 'image/png', 'image/png'), $r, 'JPEG only for a JPEG');
}

// A purpose chip that hides the picked design drops the pick: Create never
// opens a design the dialog no longer shows.
function test_image_editor_starts_pick_after_chip()
{
	$r = image_editor_starts_node(
		'var list = [{ id: "a", purpose: "sale" }, { id: "b", purpose: "quote" }];'
		. 'console.log(JSON.stringify([M.startPickAfter(list, "sale", "a"), M.startPickAfter(list, "quote", "a"), M.startPickAfter(list, "all", "b"), M.startPickAfter(list, "sale", null), M.startPickAfter(null, "all", "a")]));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same(array('a', null, 'b', null, null), $r, 'the pick stays only while its tile shows');
}

// A filled box keeps what the box had beside its drawing: its own motion,
// its groups' look and motion, a hidden state.
function test_image_editor_starts_slot_keeps_motion()
{
	if (!function_exists('exec')) {
		return;
	}

	$js = PG_FUNCTIONS_DIR . '/assets/js/';
	$head = 'global.document = { activeElement: null, addEventListener: function () {} }; global.navigator = { platform: "Linux" };' . "\n"
		. 'window.PgImageEditorModel = M;' . "\n";

	foreach (array('', '_layers', '_sticker', '_artboard', '_svg', '_starts') as $part) {
		$head .= 'require(' . json_encode($js . 'pg_image_editor' . $part . '.js') . ');' . "\n";
	}

	$r = image_editor_starts_node($head
		. 'var X = window.PgImageEditor.parts, Editor = X.Editor, none = function () {};' . "\n"
		. 'X.t = function (k) { return "[" + k + "]"; };' . "\n"
		. 'var e = Object.create(Editor.prototype); e.opts = {}; e.tools = { list: ["select", "image"] };' . "\n"
		. 'Editor.inits.forEach(function (fn) { try { fn.call(e); } catch (err) {} });' . "\n"
		. 'var slot = M.startSlotLayer({ x: 10, y: 20, w: 300, h: 200, opacity: 0.8 }, "[startPicture]"); slot.id = "s"; slot.grp = ["g1"];' . "\n"
		. 'slot.gfx = { g1: { opacity: 0.5, keys: [{ t: 0, x: 0, y: 0 }, { t: 1000, x: 100, y: 0 }] } }; slot.anim = { in: "fade" }; slot.hidden = true;' . "\n"
		. 'e.doc = M.newDocument({ blank: { width: 1080, height: 1080 } }); e.doc.layers = [slot];' . "\n"
		. 'e.sel = []; e.change = function (fn) { fn(this.doc); }; e.select = function (s) { this.sel = s; }; e.render = e.renderPanel = none;' . "\n"
		. 'e.slotPut("s", "data:image/png;base64,AAAA", "photo.png"); var p = e.doc.layers[0];' . "\n"
		. 'console.log(JSON.stringify({ type: p.type, grp: p.grp, gfx: p.gfx, anim: p.anim, hidden: p.hidden, opacity: p.opacity, box: [p.x, p.y, p.w, p.h],'
		. ' svg: [p.hasOwnProperty("markup"), p.hasOwnProperty("slot"), p.hasOwnProperty("vb"), p.hasOwnProperty("kind"), p.hasOwnProperty("name")] }));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same('image', $r['type'], 'a picture layer');
	pg_assert_same(array('g1'), $r['grp'], 'its group');
	pg_assert_same(array('g1' => array('opacity' => 0.5, 'keys' => array(array('t' => 0, 'x' => 0, 'y' => 0), array('t' => 1000, 'x' => 100, 'y' => 0)))), $r['gfx'], 'its group\'s look and motion');
	pg_assert_same(array('in' => 'fade'), $r['anim'], 'its own motion');
	pg_assert_same(true, $r['hidden'], 'hidden stays hidden');
	pg_assert_same(0.8, $r['opacity'], 'its opacity');
	pg_assert_same(array(10, 20, 300, 200), $r['box'], 'its place and size');
	pg_assert_same(array(false, false, false, false, false), $r['svg'], 'nothing of the box\'s drawing');
}

// The look fields a design's layer may carry, in the order they are read.
function image_editor_starts_look_keys()
{
	return array('fill', 'grad', 'glass', 'texture', 'blend', 'shadow', 'hollow', 'arc', 'echo', 'splice', 'filter', 'duo', 'marks', 'anim', 'shape', 'tone', 'layout', 'grp');
}

// A layer's look fields as set, in that order.
function image_editor_starts_looks_of($l)
{
	$o = array();

	foreach (image_editor_starts_look_keys() as $k) {
		if (isset($l[$k])) {
			$o[$k] = $l[$k];
		}
	}

	return $o;
}

// The looks a design's layer may carry: each checked by the norm the
// canvas draws it with and kept in that form; one not usable refuses the
// design; a ground's gradient, blobs and texture; a Site colour's place.
function test_image_editor_starts_looks()
{
	$r = image_editor_starts_node(
		'var e = { id: "x", purpose: "post", label: "startX" };'
		. 'var text = function (o) { return Object.assign({ type: "text", text: "startHead", font: "g:Montserrat", size: 60, color: "#ffffff", x: 100, y: 100 }, o || {}); };'
		. 'var box = function (o) { return Object.assign({ type: "rect", x: 10, y: 10, w: 200, h: 100, color: "#123456" }, o || {}); };'
		. 'var f = function (layers, o) { return Object.assign({ id: "x", width: 1000, height: 800, background: "#000000", layers: layers }, o || {}); };'
		. 'var one = function (layer, o) { var d = M.startDesign(f([layer], o), e, known); return d ? d.layers[0] : null; };'
		. 'var grad = { kind: "linear", angle: 90, stops: [{ at: 0, color: "#FF0000" }, { at: 1, color: "#0000ff" }] };'
		. 'var shadow = { color: "rgba(0,0,0,0.3)", blur: 20, dx: 0, dy: 8 };'
		. 'console.log(JSON.stringify({'
		. ' shape: one(box({ blend: "multiply", shadow: shadow, texture: { kind: "dots", amount: 30 }, fill: "gradient", grad: grad })),'
		. ' glass: one(box({ type: "ellipse", fill: "glass" })).glass, glassOwn: one(box({ fill: "glass", glass: { blur: 99, tint: { color: "#ffffff", amount: 45 }, edge: true } })).glass,'
		. ' text: one(text({ grad: grad, arc: 120, echo: { count: 3, dx: 0.04, dy: 0.04 }, shadow: { color: "#000000", blur: 0.2, dy: 0.05 } })),'
		. ' splice: one(text({ splice: { dx: 0.04, dy: 0.04, color: "#4DABF7" }, hollow: true })),'
		. ' slot: one({ type: "slot", x: 0, y: 0, w: 100, h: 100, filter: "duotone", duo: ["#1B1B5E", "#ff8fab"] }),'
		. ' site: one(box({ site: 2 })).site,'
		. ' bad: [one(box({ blend: "darken" })), one(box({ shadow: { color: "#000000" } })), one(box({ texture: { kind: "wood" } })), one(box({ fill: "gradient" })),'
		. '  one(box({ type: "star", fill: "glass" })), one(box({ site: 4 })), one(box({ site: 1, fill: "gradient", grad: grad })), one(text({ arc: 0 })), one(text({ arc: 400 })),'
		. '  one(text({ echo: { count: 2 } })), one(text({ echo: { dx: 0.1 }, splice: { dx: 0.1 } })), one(text({ grad: grad, hollow: true })), one(text({ grad: { stops: [] } })),'
		. '  one({ type: "slot", x: 0, y: 0, w: 9, h: 9, filter: "sepia" }), one({ type: "slot", x: 0, y: 0, w: 9, h: 9, filter: "duotone", duo: ["#000000"] })],'
		. ' ground: M.startDesign(f([box()], { grad: grad, texture: { kind: "grain" } }), e, known),'
		. ' blobs: M.startDesign(f([box()], { grad: { kind: "blobs", seed: 7, colors: ["#845ef7", "#ff8787", "#ffd43b"] } }), e, known).grad,'
		. ' groundBad: [M.startDesign(f([box()], { grad: { kind: "blobs", colors: ["#000000"] } }), e, known), M.startDesign(f([box()], { texture: { kind: "grain", amount: 0 } }), e, known),'
		. '  M.startDesign(f([box()], { background: "transparent", texture: { kind: "grain" } }), e, known)],'
		. ' plain: Object.keys(one(box())).sort(),'
		. ' siteColor: [M.startSiteColor({ color: "#123456", site: 2 }, [{ color: "#111111" }, { color: "#ABCDEF" }]), M.startSiteColor({ color: "#123456", site: 3 }, [{ color: "#111111" }]),'
		. '  M.startSiteColor({ color: "#123456" }, [{ color: "#111111" }]), M.startSiteColor({ color: "#123456", site: 1 }, [{ color: "red" }])] }));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	$g = array('kind' => 'linear', 'angle' => 90, 'stops' => array(array('at' => 0, 'color' => '#ff0000'), array('at' => 1, 'color' => '#0000ff')));
	pg_assert_same(array('multiply', 'gradient', $g, 'dots', 30), array($r['shape']['blend'], $r['shape']['fill'], $r['shape']['grad'], $r['shape']['texture']['kind'], $r['shape']['texture']['amount']), 'a shape\'s blend, gradient and texture');
	pg_assert_same(array('color' => 'rgba(0,0,0,0.3)', 'blur' => 20, 'dx' => 0, 'dy' => 8), $r['shape']['shadow'], 'a shape\'s shadow');
	pg_assert_same(array('blur' => 12, 'tint' => array('color' => '#ffffff', 'amount' => 20), 'edge' => true), $r['glass'], 'a glass fill with no value takes the default');
	pg_assert_same(array('blur' => 40, 'tint' => array('color' => '#ffffff', 'amount' => 45), 'edge' => true), $r['glassOwn'], 'a glass value cut to its range');
	pg_assert_same(array($g, 120, array('count' => 3, 'dx' => 0.04, 'dy' => 0.04)), array($r['text']['grad'], $r['text']['arc'], $r['text']['echo']), 'a text\'s gradient, curve and echo');
	pg_assert_same(array(array('dx' => 0.04, 'dy' => 0.04, 'color' => '#4dabf7'), true), array($r['splice']['splice'], $r['splice']['hollow']), 'a hollow text\'s splice');
	pg_assert_same(array('duotone', array('#1b1b5e', '#ff8fab')), array($r['slot']['filter'], $r['slot']['duo']), 'a box\'s duotone');
	pg_assert_same(2, $r['site'], 'a Site colour\'s place');

	foreach ($r['bad'] as $i => $bad) {
		pg_assert_same(null, $bad, 'bad look ' . $i . ' refuses the design');
	}

	pg_assert_same(array($g, 'grain'), array($r['ground']['grad'], $r['ground']['texture']['kind']), 'a ground\'s gradient and texture');
	pg_assert_same(array('kind' => 'blobs', 'seed' => 7, 'colors' => array('#845ef7', '#ff8787', '#ffd43b'), 'soft' => 70), $r['blobs'], 'colour blobs');
	pg_assert_same(array(null, null, null), $r['groundBad'], 'a ground look not usable, or a texture on a transparent board, refuses the design');
	pg_assert_same(array('color', 'dash', 'fill', 'h', 'opacity', 'radius', 'rot', 'stroke', 'type', 'w', 'x', 'y'), $r['plain'], 'a shape without looks keeps none');
	pg_assert_same(array('#abcdef', '#123456', '#123456', '#123456'), $r['siteColor'], 'the site\'s colour at its place, else the design\'s');
}

// A design opened: a shape naming a Site colour takes it and drops the
// place; the ground's gradient and texture reach the board, and Create
// puts them on the canvas (a blank size drops them); a "Your
// picture" box's duotone, blend and shadow go to the picture filling it.
function test_image_editor_starts_looks_opened()
{
	if (!function_exists('exec')) {
		return;
	}

	$js = PG_FUNCTIONS_DIR . '/assets/js/';
	$head = 'global.document = { activeElement: null, addEventListener: function () {} }; global.navigator = { platform: "Linux" };' . "\n"
		. 'window.PgImageEditorModel = M;' . "\n";

	foreach (array('', '_layers', '_sticker', '_artboard', '_svg', '_starts') as $part) {
		$head .= 'require(' . json_encode($js . 'pg_image_editor' . $part . '.js') . ');' . "\n";
	}

	$r = image_editor_starts_node($head
		. 'var X = window.PgImageEditor.parts, Editor = X.Editor, none = function () {};' . "\n"
		. 'X.t = function (k) { return "[" + k + "]"; }; X.siteColorList = function () { return [{ color: "#2f9e44", name: "Brand" }]; };' . "\n"
		. 'var e = Object.create(Editor.prototype); e.opts = {}; e.tools = { list: ["select", "image"] };' . "\n"
		. 'Editor.inits.forEach(function (fn) { try { fn.call(e); } catch (err) {} });' . "\n"
		. 'e.textLayout = function (l) { return { w: l.text.length * l.size * 0.5, h: l.size * 1.2 }; };' . "\n"
		. 'var open = function (id) { var entry = M.startIndex(I).filter(function (x) { return x.id === id; })[0]; return e.startDocument(M.startDesign(D(id), entry, known)); };' . "\n"
		. 'var bento = open("post-bento"), blobs = open("story-blobs"), duo = open("quote-duotone");' . "\n"
		. 'var tile = bento.layers.filter(function (l) { return l.texture; })[0], pill = blobs.layers.filter(function (l) { return l.blend === "soft-light"; })[0];' . "\n"
		. 'var slot = duo.layers.filter(function (l) { return l.slot; })[0];' . "\n"
		. 'e.doc = M.newDocument({ blank: { width: 1080, height: 1080 } }); e.doc.layers = duo.layers; e.sel = []; e.change = function (fn) { fn(this.doc); }; e.select = function (s) { this.sel = s; }; e.render = e.renderPanel = none;' . "\n"
		. 'e.slotPut(slot.id, "data:image/png;base64,AAAA", "photo.png"); var put = e.doc.layers.filter(function (l) { return l.id === slot.id; })[0];' . "\n"
		. 'var c = Object.create(Editor.prototype); c.doc = M.newDocument({ blank: { width: 1080, height: 1080 } }); c.doc.artboard.texture = { kind: "dots", amount: 9, size: 1, seed: 1 };' . "\n"
		. 'c.board = { dialog: { parentNode: { removeChild: none } } }; c.settleDirty = c.renderMeta = c.fit = c.render = none; c.stage = { focus: none };' . "\n"
		. 'c.closeNewImage({ design: function () { return blobs; } }); var created = [c.doc.artboard.grad.kind, c.doc.artboard.texture.kind, c.doc.layers.length];' . "\n"
		. 'c.board = { dialog: { parentNode: { removeChild: none } } }; c.closeNewImage({ preset: "square", bg: "#ffffff" }); var blank = [c.doc.artboard.hasOwnProperty("grad"), c.doc.artboard.hasOwnProperty("texture")];' . "\n"
		. 'console.log(JSON.stringify({ created: created, blank: blank, tile: [tile.color, tile.hasOwnProperty("site")], pill: [pill.color, pill.hasOwnProperty("site")],'
		. ' ground: [blobs.artboard.grad.kind, blobs.artboard.texture.kind, bento.artboard.hasOwnProperty("grad"), bento.artboard.hasOwnProperty("texture")],'
		. ' put: [put.type, put.filter, put.duo], colored: !!M.layerColor(put) }));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same(array('#2f9e44', false), $r['tile'], 'the first Site colour on the tile naming it');
	pg_assert_same(array('#ffffff', false), $r['pill'], 'a place the site has no colour for keeps the design\'s');
	pg_assert_same(array('blobs', 'grain', false, false), $r['ground'], 'the ground\'s blobs and texture, none where the design names none');
	pg_assert_same(array('blobs', 'grain', 8), $r['created'], 'Create puts the design\'s blobs and grain on the board with its layers');
	pg_assert_same(array(false, false), $r['blank'], 'a blank size drops them');
	pg_assert_same(array('image', 'duotone', array('#1b1b5e', '#ff8fab')), $r['put'], 'the picture filling the box takes its duotone');
	pg_assert_true($r['colored'], 'and is drawn in it');
}

// Every unfilled "Your picture" box of every shipped design is picked by a
// press in its middle, a mouse's and a finger's, on the design as Create
// opens it. "Duotone quote" is filled, kept as a canvas save keeps it and
// opened again: its tint still lies over the picture as the design has it.
function test_image_editor_starts_boxes_picked_on_canvas()
{
	if (!function_exists('exec')) {
		return;
	}

	$js = PG_FUNCTIONS_DIR . '/assets/js/';
	$head = 'global.document = { activeElement: null, addEventListener: function () {} }; global.navigator = { platform: "Linux" };' . "\n"
		. 'window.PgImageEditorModel = M; window.cancelAnimationFrame = function () {};' . "\n";

	foreach (array('', '_layers', '_draw', '_text', '_sticker', '_artboard', '_svg', '_starts') as $part) {
		$head .= 'require(' . json_encode($js . 'pg_image_editor' . $part . '.js') . ');' . "\n";
	}

	$r = image_editor_starts_node($head
		. 'var X = window.PgImageEditor.parts, Editor = X.Editor, none = function () {};' . "\n"
		. 'X.t = function (k) { return "[" + k + "]"; };' . "\n"
		. 'function open(entry) {' . "\n"
		. ' var e = Object.create(Editor.prototype), design = M.startDesign(D(entry.id), entry, known), made; e.opts = {}; e.tools = { list: ["select", "image"] };' . "\n"
		. ' Editor.inits.forEach(function (fn) { try { fn.call(e); } catch (err) {} });' . "\n"
		. ' e.textLayout = function (l) { return { w: l.text.length * l.size * 0.5, h: l.size * 1.2 }; };' . "\n"
		. ' made = e.startDocument(design); e.doc = M.newDocument({ blank: { width: 1080, height: 1080 } }); e.doc.artboard = made.artboard; e.doc.layers = made.layers;' . "\n"
		. ' e.tool = "select"; e.sel = []; e.pointers = {}; e.view = { k: 0.4, x: 0, y: 0 }; e.history = {}; e.ready = true; e.board = {};' . "\n"
		. ' e.stage = { setPointerCapture: none, classList: { add: none, remove: none } }; e.toDoc = function (x, y) { return [x, y]; };' . "\n"
		. ' e.render = e.renderView = e.renderLayers = e.renderPanel = e.applyMotion = e.updateBar = none; e.change = function (fn) { fn(this.doc); }; e.pictureOn = function () { return false; };' . "\n"
		. ' return e;' . "\n"
		. '}' . "\n"
		. 'function press(e, x, y, kind) { var ev = function (type) { return { type: type, clientX: x, clientY: y, button: 0, pointerId: 1, pointerType: kind, target: { getAttribute: function () { return null; } }, preventDefault: none }; };' . "\n"
		. ' e.sel = []; e.onDown(ev("pointerdown")); e.onUp(ev("pointerup")); return e.sel.slice(); }' . "\n"
		. 'var boxes = 0, missed = [], locked = [], duo = null;' . "\n"
		. 'M.startIndex(I).forEach(function (entry) { var e = open(entry);' . "\n"
		. ' e.doc.layers.forEach(function (l) { if (l.locked) { locked.push(entry.id); } if (!l.slot) { return; } boxes++;' . "\n"
		. '  ["mouse", "touch"].forEach(function (kind) { var got = press(e, l.x + l.w / 2, l.y + l.h / 2, kind), over;' . "\n"
		. '   if (got.length !== 1 || got[0] !== l.id) { over = e.doc.layers.filter(function (o) { return o.id === got[0]; })[0]; missed.push(entry.id + " (" + kind + "): " + (over ? over.type : "nothing")); } }); });' . "\n"
		. ' if (entry.id === "quote-duotone") { duo = e; } });' . "\n"
		. 'var box = duo.doc.layers[0], tint = M.clone(duo.doc.layers[1]); duo.select = function (s) { this.sel = s; };' . "\n"
		. 'duo.slotPut(box.id, "/photo.png", "photo.png"); var again = press(duo, 540, 300, "mouse");' . "\n"
		. 'console.log(JSON.stringify({ boxes: boxes, missed: missed, locked: locked, tint: tint, box: box.id, again: again, doc: duo.doc }));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_true($r['boxes'] >= 23, 'the shipped boxes');
	pg_assert_same(array(), $r['missed'], 'a press in the middle of each box picks it');
	pg_assert_same(array('quote-duotone'), $r['locked'], 'only a tint over a whole box is locked');
	pg_assert_same(array($r['box']), $r['again'], 'the picture in the box is picked by a press too');

	$json = pg_image_editor_canvas_doc_json(json_decode(json_encode($r['doc'], JSON_UNESCAPED_SLASHES)));
	pg_assert_true($json !== '', 'the filled design is kept');
	$back = image_editor_starts_node('var doc = M.canvasOpenDoc(' . $json . '); console.log(JSON.stringify(doc.layers.slice(0, 2)));');
	pg_assert_false(isset($back['error']), isset($back['error']) ? $back['error'] : 'ran');
	pg_assert_same(array('image', 'duotone', array('#1b1b5e', '#ff8fab')), array($back[0]['type'], $back[0]['filter'], $back[0]['duo']), 'opened again, the picture in its duotone');

	foreach (array('type' => 'rect', 'x' => 0, 'y' => 0, 'w' => 1080, 'h' => 1080, 'color' => '#1b1b5e', 'blend' => 'multiply', 'opacity' => 0.55, 'locked' => true) as $k => $v) {
		pg_assert_same($v, $r['tint'][$k], 'the tint as the design has it: ' . $k);
		pg_assert_same($v, $back[1][$k], 'and opened again: ' . $k);
	}
}

// The seven designs drawn with the modern looks each use the look they
// are named for.
function test_image_editor_starts_modern_designs()
{
	$r = image_editor_starts_node(
		'var out = {}; M.startIndex(I).forEach(function (e) { var d = M.startDesign(D(e.id), e, known); out[e.id] = d ? { grad: d.grad ? d.grad.kind : "", texture: d.texture ? d.texture.kind : "",'
		. ' layers: d.layers.map(function (l) { return [l.type, l.fill || "", l.blend || "", l.shadow ? 1 : 0, l.texture ? 1 : 0, l.grad ? 1 : 0, l.arc || 0, l.echo ? 1 : 0, l.splice ? 1 : 0, l.hollow ? 1 : 0, l.filter || "", l.site || 0].join(","); }) } : null; });'
		. 'console.log(JSON.stringify(out));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');

	$has = function ($id, $pattern) use ($r) {
		return (bool) preg_grep($pattern, $r[$id]['layers']);
	};

	pg_assert_same(array('linear', 'grain'), array($r['post-grain-poster']['grad'], $r['post-grain-poster']['texture']), 'the poster: a grainy gradient ground');
	pg_assert_true($has('post-grain-poster', '/^ellipse,[a-z]*,(overlay|soft-light),/'), 'the poster: a blended circle');
	pg_assert_true(count(preg_grep('/^slot,/', $r['post-bento']['layers'])) === 2 && $has('post-bento', '/^rect,solid,,1,1,/'), 'the bento board: two picture cells, a textured tile with a shadow');
	pg_assert_true($has('post-bento', '/,1$/'), 'the bento board: a Site colour');
	pg_assert_true($has('quote-duotone', '/^slot,.*,duotone,0$/') && $has('quote-duotone', '/^rect,solid,multiply,/'), 'the quote: a duotone picture under a multiply tint');
	pg_assert_true($has('announce-big-type', '/^text,.*,0,1,,0$/') && $has('announce-big-type', '/^text,.*,1,0,,0$/') && $has('announce-big-type', '/^text,[^,]*,,0,0,1,/'), 'big type: a splice, a hollow line and a gradient fill');
	pg_assert_same('grain', $r['announce-big-type']['texture'], 'big type: a grainy ground');
	pg_assert_true($has('sale-curved-badge', '/^text,,,0,0,0,120,/') && $has('sale-curved-badge', '/^star,solid,,1,/'), 'the badge: curved words on a star with a shadow');
	pg_assert_true($has('event-glass', '/^rect,glass,,1,/') && $has('event-glass', '/^slot,/'), 'the glass card over a picture');
	pg_assert_same(array('blobs', 'grain'), array($r['story-blobs']['grad'], $r['story-blobs']['texture']), 'the story: grainy colour blobs');
	pg_assert_true($has('story-blobs', '/^text,.*,1,0,0,,0$/'), 'the story: an echoed title');
}

// The layout, device, text and motion looks a design may carry: a device
// frame of a kind and tone, a layout grid's cells and values, a highlight
// over the whole text, an entrance by word or letter; one not usable
// refuses the design.
function test_image_editor_starts_more_looks()
{
	$r = image_editor_starts_node(
		'var e = { id: "x", purpose: "post", label: "startX" };'
		. 'var text = function (o) { return Object.assign({ type: "text", text: "startHead", font: "g:Montserrat", size: 60, color: "#ffffff", x: 100, y: 100 }, o || {}); };'
		. 'var dev = function (o) { return Object.assign({ type: "device", kind: "phone", x: 10, y: 10, w: 200, h: 408 }, o || {}); };'
		. 'var cells = [[0, 0, 0.5, 1], [0.5, 0, 0.5, 1]];'
		. 'var lay = function (o) { return Object.assign({ type: "layout", grid: "collage-strips", cells: cells, x: 0, y: 0, w: 1000, h: 800 }, o || {}); };'
		. 'var f = function (layers) { return { id: "x", width: 1000, height: 800, background: "#000000", layers: layers }; };'
		. 'var one = function (layer) { var d = M.startDesign(f([layer]), e, known); return d ? d.layers[0] : null; };'
		. 'var marked = one(text({ mark: { kind: "brush" } })), moving = one(text({ anim: { "in": { kind: "rise", unit: "word", gap: 0.2, delay: 400 } } }));'
		. 'console.log(JSON.stringify({'
		. ' device: one(dev({ tone: "#3B5BDB", shadow: { color: "rgba(0,0,0,0.3)", blur: 20, dx: 0, dy: 8 } })), plainDevice: one(dev()),'
		. ' layout: one(lay({ gap: 500, radius: 10 })), mark: [marked.mark, one(text({ mark: { kind: "underline", color: "#FF0000" } })).mark],'
		. ' anim: moving.anim, words: M.startText(marked, "Big news").marks, none: M.startText(marked, "").marks || null,'
		. ' frames: M.startLayoutLayers(one(lay({ shadow: { color: "#000000", blur: 10 } })), 800, "g1", "Your picture").map(function (l) { return [l.type, l.name, l.grp, l.layout.id, l.layout.cell, l.x, l.w, !!l.shadow]; }),'
		. ' phone: (function (l) { return [l.type, l.shape, l.tone, l.name, l.x, l.w, l.vw, l.vh, !!l.d, M.deviceKind(l)]; })(M.startDeviceLayer(one(dev()), "Phone")),'
		. ' bad: [one(dev({ kind: "watch" })), one(dev({ tone: "blue" })), one(lay({ grid: "Bad Id" })), one(lay({ cells: [[0, 0, 1, 1]] })), one(lay({ cells: [[0, 0, 0.5, 1], [0.6, 0, 0.5, 1]] })),'
		. '  one(lay({ rot: 10 })), one(text({ mark: { kind: "neon" } })), one(text({ mark: { kind: "marker", color: "yellow" } })), one(text({ mark: { kind: "marker" }, arc: 90 })),'
		. '  one(text({ anim: { "in": { kind: "spin", unit: "word" } } })), one(text({ anim: { "in": { kind: "rise", unit: "whole" } } })), one(text({ anim: { "in": { kind: "rise", unit: "word", gap: 3 } } })),'
		. '  one(text({ anim: { "in": { kind: "rise", unit: "word" }, loop: { kind: "pulse" } } })), one(text({ anim: { "in": { kind: "rise", unit: "word", ease: "jump" } } }))] }));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same(array('device', 'phone', '#3b5bdb', array('color' => 'rgba(0,0,0,0.3)', 'blur' => 20, 'dx' => 0, 'dy' => 8)), array($r['device']['type'], $r['device']['kind'], $r['device']['tone'], $r['device']['shadow']), 'a device, its tone and shadow');
	pg_assert_false(isset($r['plainDevice']['tone']), 'a device without a tone takes its own on opening');
	pg_assert_same(array('layout', 'collage-strips', array(array(0, 0, 0.5, 1), array(0.5, 0, 0.5, 1)), 100, 10, 40), array($r['layout']['type'], $r['layout']['grid'], $r['layout']['cells'], $r['layout']['gap'], $r['layout']['radius'], $r['layout']['margin']), 'a layout\'s grid, cells and values held to their ranges');
	pg_assert_same(array(array('kind' => 'brush', 'color' => '#ff8fab'), array('kind' => 'underline', 'color' => '#ff0000')), $r['mark'], 'a highlight, its kind\'s colour when it names none');
	pg_assert_same(array('kind' => 'rise', 'ms' => 800, 'delay' => 400, 'ease' => 'out', 'dir' => 'up', 'unit' => 'word', 'gap' => 0.2), $r['anim']['in'], 'an entrance by word on the panel\'s start');
	pg_assert_same(array(array('from' => 0, 'to' => 8, 'kind' => 'brush', 'color' => '#ff8fab')), $r['words'], 'the highlight covers the words');
	pg_assert_same(null, $r['none'], 'no highlight on no words');
	pg_assert_same(array(array('frame', 'Your picture 1', array('g1'), 'collage-strips', array(0, 0, 0.5, 1), 32, 461.6, true), array('frame', 'Your picture 2', array('g1'), 'collage-strips', array(0.5, 0, 0.5, 1), 506.4, 461.6, true)), $r['frames'], 'the layout as a laid group of named frames with the shadow');
	pg_assert_same(array('frame', 'phone', 'dark', 'Phone', 10, 200, 100, 204, true, 'phone'), $r['phone'], 'the device as an empty device frame');

	foreach ($r['bad'] as $i => $bad) {
		pg_assert_same(null, $bad, 'bad look ' . $i . ' refuses the design');
	}
}

// The seven designs drawn with layout, device, text and motion looks each
// use the look they are named for; opened, the device is a device frame,
// the collage a laid group of a shipped grid, the highlight covers the
// words, the title appears word by word.
function test_image_editor_starts_more_designs()
{
	if (!function_exists('exec')) {
		return;
	}

	$js = PG_FUNCTIONS_DIR . '/assets/js/';
	$head = 'global.document = { activeElement: null, addEventListener: function () {} }; global.navigator = { platform: "Linux" };' . "\n"
		. 'window.PgImageEditorModel = M;' . "\n";

	foreach (array('', '_layers', '_sticker', '_artboard', '_svg', '_starts') as $part) {
		$head .= 'require(' . json_encode($js . 'pg_image_editor' . $part . '.js') . ');' . "\n";
	}

	$r = image_editor_starts_node($head
		. 'var X = window.PgImageEditor.parts, Editor = X.Editor;' . "\n"
		. 'X.t = function (k) { return "[" + k + "]"; };' . "\n"
		. 'var e = Object.create(Editor.prototype); e.opts = {}; e.tools = { list: ["select", "image"] };' . "\n"
		. 'Editor.inits.forEach(function (fn) { try { fn.call(e); } catch (err) {} });' . "\n"
		. 'e.textLayout = function (l) { return { w: l.text.length * l.size * 0.5, h: l.size * 1.2 }; };' . "\n"
		. 'var grids = M.layoutGrids(JSON.parse(fs.readFileSync(' . json_encode(PG_FUNCTIONS_DIR . '/assets/canvas/layouts.json') . ', "utf8")));' . "\n"
		. 'var open = function (id) { var entry = M.startIndex(I).filter(function (x) { return x.id === id; })[0]; return e.startDocument(M.startDesign(D(id), entry, known)); };' . "\n"
		. 'var launch = open("announce-app-launch"), mood = open("post-mood-board"), mark = open("post-highlight-headline"), echo = open("banner-echo-cover"),'
		. ' tag = open("sale-price-tag"), paper = open("invite-paper"), words = open("story-word-by-word");' . "\n"
		. 'var frames = mood.layers.filter(function (l) { return l.type === "frame"; }), grid = grids.filter(function (g) { return g.id === frames[0].layout.id; })[0];' . "\n"
		. 'var phone = launch.layers.filter(function (l) { return l.type === "frame"; })[0], marked = mark.layers.filter(function (l) { return l.marks; });' . "\n"
		. 'var moving = words.layers.filter(function (l) { return M.motionSplit(l) === "word"; });' . "\n"
		. 'console.log(JSON.stringify({ phone: [M.deviceKind(phone), phone.tone, !!phone.shadow, phone.name],'
		. ' mood: [frames.length, frames.every(function (l) { return l.grp && l.grp[0] === frames[0].grp[0] && l.layout.g === l.grp[0]; }), grid ? grid.kind : "", grid ? JSON.stringify(grid.cells) === JSON.stringify(frames.map(function (l) { return l.layout.cell; })) : false, mood.artboard.texture.kind],'
		. ' layoutOf: M.layoutOf(mood.layers, frames[0].grp[0]),'
		. ' marks: marked.map(function (l) { return [l.marks.length, l.marks[0].from, l.marks[0].to === Array.from(l.text).length, l.marks[0].kind]; }),'
		. ' echo: echo.layers.filter(function (l) { return l.echo; }).length, tag: tag.layers.filter(function (l) { return l.type === "triangle" || (l.type === "rect" && l.shadow); }).length,'
		. ' paper: [paper.artboard.texture.kind, paper.layers.filter(function (l) { return l.type === "text"; }).length],'
		. ' words: [moving.length, words.artboard.grad.kind, M.motionSpans(moving[1], 5000).inStart] }));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same(array('phone', 'dark', true, '[devicePhone]'), $r['phone'], 'the launch: a dark phone with a shadow, named');
	pg_assert_same(array(6, true, 'collage', true, 'paper'), $r['mood'], 'the mood board: six frames laid as one group of a shipped collage grid on paper');
	pg_assert_same(array('id' => 'collage-mosaic', 'gap' => 14, 'radius' => 10, 'margin' => 40), $r['layoutOf'], 'the mood board: its layout for Gap, Corners and Margin');
	pg_assert_same(array(array(1, 0, true, 'marker'), array(1, 0, true, 'underline')), $r['marks'], 'the headline: a marker and an underline over whole lines');
	pg_assert_same(1, $r['echo'], 'the cover: an echoed title');
	pg_assert_same(2, $r['tag'], 'the tag: a point and a body with a shadow');
	pg_assert_same(array('paper', 6), $r['paper'], 'the invitation: on paper texture');
	pg_assert_same(array(4, 'linear', 400), $r['words'], 'the story: four texts appearing word by word, the title after the small line');
}

