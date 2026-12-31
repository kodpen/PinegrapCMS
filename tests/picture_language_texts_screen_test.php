<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the texts written in the Artifact Canvas's Languages list
 * (pg_image_editor_langtexts.js): the boxes of a language, which of them
 * changed, a save's answer put into them and into the list, the "Texts"
 * button, the status line, and that its labels are all there.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once __DIR__ . '/helpers/php_run.php';

// What $script (it fills the object out) made of the editor's model, or null
// without Node.
function picture_texts_screen_node($script)
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	$file = tempnam(sys_get_temp_dir(), 'pgpictx');
	file_put_contents($file, 'var M = require(' . json_encode(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor_model.js') . "), out = {};\n" . $script . "\nconsole.log(JSON.stringify(out));");
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);
	$read = json_decode(implode("\n", $out), true);
	pg_assert_true(is_array($read), implode("\n", $out));

	return is_array($read) ? $read : null;
}

function test_picture_texts_screen_boxes_and_changes()
{
	$r = picture_texts_screen_node('var boxes = M.languageTextBoxes([
			{ id: "a", field: "text", text: "Yaz", string: 1, source: "Summer", status: "machine" },
			{ id: "b", field: "text", text: null, string: 2, source: "Only today", status: "" },
			{ id: "c", field: "text", text: "Yaz", string: 1, source: "Summer", status: "machine" },
			{ id: "d", field: "label", text: "x", string: 0, source: "", status: "" } ]);
		out.boxes = JSON.parse(JSON.stringify(boxes));
		out.none = M.languageTextsChanged(boxes);
		boxes[0].text = " Yaz\r\n";
		out.spaces = M.languageTextsChanged(boxes);
		boxes[0].text = "";
		boxes[1].text = "Yalnız bugün";
		out.changed = M.languageTextsChanged(boxes);
		out.empty = [M.languageTextBoxes(null), M.languageTextsChanged(null)];');

	if ($r === null) {
		return;
	}

	pg_assert_same(array(
		array('string' => 1, 'source' => 'Summer', 'nodes' => array('a', 'c'), 'drawn' => 'Yaz', 'text' => 'Yaz', 'note' => ''),
		array('string' => 2, 'source' => 'Only today', 'nodes' => array('b'), 'drawn' => '', 'text' => '', 'note' => ''),
	), $r['boxes'], 'a text in two layers is one box; a text with no string has none');
	pg_assert_same(array(), $r['none']);
	pg_assert_same(array(), $r['spaces'], 'spaces around a text are no change');
	pg_assert_same(array(array('string' => 1, 'text' => '', 'drawn' => 'Yaz'), array('string' => 2, 'text' => 'Yalnız bugün', 'drawn' => '')), $r['changed'], 'drawn is always sent');
	pg_assert_same(array(array(), array()), $r['empty']);
}

function test_picture_texts_screen_the_answer_goes_into_the_boxes()
{
	$r = picture_texts_screen_node('var boxes = M.languageTextBoxes([1, 2, 3, 4, 5, 6].map(function (n) { return { id: "l" + n, text: "old" + n, string: n, source: "s" + n }; }));
		boxes.forEach(function (box) { if (box.string < 6) { box.text = "typed " + box.string; } });
		var taken = M.languageTextsTaken(boxes, [
			{ string: 1, result: "saved", text: "clean 1" }, { string: 2, result: "removed", text: "" }, { string: 3, result: "unchanged", text: "typed 3" },
			{ string: 4, result: "changed_elsewhere", text: "newer" }, { string: 5, result: "refused", message: "Not so." } ]);
		out.count = taken.count;
		out.boxes = taken.boxes.map(function (b) { return [b.text, b.drawn, b.note, b.elsewhere, b.refused]; });
		out.left = M.languageTextsChanged(taken.boxes);
		taken.boxes[4].text = "better";
		out.again = M.languageTextsTaken(taken.boxes, [{ string: 5, result: "saved", text: "better" }]).boxes[4];
		out.kept = boxes[4].text;
		out.list = M.languageRowPut([{ code: "de", translated: 1 }, { code: "fr", translated: 2 }], { code: "de", translated: 3 });
		out.same = M.languageRowPut([{ code: "de" }], null);');

	if ($r === null) {
		return;
	}

	pg_assert_same(array('saved' => 1, 'removed' => 1, 'unchanged' => 1, 'changed_elsewhere' => 1, 'refused' => 1), $r['count']);
	pg_assert_same(array(
		array('clean 1', 'clean 1', '', false, false),
		array('', '', '', false, false),
		array('typed 3', 'typed 3', '', false, false),
		array('newer', 'newer', '', true, false),
		array('typed 5', 'old5', 'Not so.', false, true),
		array('old6', 'old6', '', false, false),
	), $r['boxes'], 'the stored words, the newer words of a colleague, a refused text as typed');
	pg_assert_same(array(array('string' => 5, 'text' => 'typed 5', 'drawn' => 'old5')), $r['left'], 'the refused text alone is still to save');
	pg_assert_same(array('', false), array($r['again']['note'], $r['again']['refused']), 'its message goes once it is taken');
	pg_assert_same('typed 5', $r['kept'], 'the boxes given are not written on');
	pg_assert_same(array(array('code' => 'de', 'translated' => 3), array('code' => 'fr', 'translated' => 2)), $r['list']);
	pg_assert_same(array(array('code' => 'de')), $r['same']);
}

function test_picture_texts_screen_button_status_and_names()
{
	$r = picture_texts_screen_node('var b = M.languageTextsButton;
		out.button = [b({ total: 2, translated: 1 }, true), b({ total: 2, translated: 1 }, false), b({ total: 2, translated: 2 }, true), b({ total: 2, translated: 0, rtl: true }, true), b({ total: 0, translated: 0 }, true), b(null, true)];
		out.said = [M.languageTextsSaid({ saved: 1 }, false), M.languageTextsSaid({ saved: 3 }, true), M.languageTextsSaid({ saved: 2, removed: 1 }, false), M.languageTextsSaid({ removed: 2 }, false), M.languageTextsSaid({ unchanged: 2 }, false), M.languageTextsSaid({ refused: 1 }, false)];
		var layers = [{ id: "a", type: "text", name: "Headline" }, { id: "r", type: "rect" }, { id: "b", type: "text" }, { id: "s", type: "sticker", name: "x" }];
		out.names = M.languageTextNames({ layers: layers });
		out.one = M.languageTextNames({ layers: [{ id: "a", type: "text" }] });
		out.scenes = Object.keys(M.languageTextNames({ scene: "s1", layers: layers, scenes: [{ id: "s1" }, { id: "s2", layers: [{ id: "a", type: "text" }] }] }, true));
		out.none = M.languageTextNames(null);');

	if ($r === null) {
		return;
	}

	pg_assert_same(array(array('primary' => true), array('primary' => false), array('primary' => false), null, null, null), $r['button'], 'the main button while a text is missing, for who may write it; none for a language read right to left');
	pg_assert_same(array(
		array(array('key' => 'langTextsSavedOne', 'n' => 1)),
		array(array('key' => 'langTextsDrawn', 'n' => 3)),
		array(array('key' => 'langTextsSaved', 'n' => 2), array('key' => 'langTextsRemovedOne', 'n' => 1)),
		array(array('key' => 'langTextsRemoved', 'n' => 2)),
		array(array('key' => 'langTextsKept', 'n' => 2)),
		array(),
	), $r['said']);
	pg_assert_same(array(
		'a' => array('type' => 'text', 'name' => 'Headline', 'n' => 1),
		'b' => array('type' => 'text', 'name' => '', 'n' => 2),
		's' => array('type' => 'sticker', 'name' => '', 'n' => 0),
	), $r['names']);
	pg_assert_same(0, $r['one']['a']['n'], 'the only text has no number');
	pg_assert_same(array('s1:a', 's1:b', 's1:s', 's2:a'), $r['scenes'], 'an animation of scenes names each scene\'s texts');
	pg_assert_same(array(), $r['none']);
}

// An animation's row: the strings its save stores are the boxes of its row,
// scene after scene as they play whichever scene is open, and the words two
// scenes share are one box, at the first of them.
function test_picture_texts_screen_an_animations_texts_follow_its_scenes()
{
	pg_tr_load();
	$text = function ($id, $words) {
		return array('id' => $id, 'type' => 'text', 'text' => $words, 'x' => 10, 'y' => 10, 'w' => 200, 'h' => 40);
	};
	$layers = array(
		's1' => array($text('a', 'Summer opening'), $text('b', 'Free entry')),
		's2' => array($text('a', 'Bring a friend'), $text('c', ' Free entry ')),
		's3' => array($text('d', 'See you there'), $text('e', 'Summer opening')),
	);
	$listed = function ($order, $open) use ($layers) {
		$doc = array('v' => 1, 'artboard' => array('width' => 640, 'height' => 360), 'scene' => $open, 'layers' => $layers[$open], 'scenes' => array());

		foreach ($order as $id) {
			$doc['scenes'][] = ($id === $open) ? array('id' => $id) : array('id' => $id, 'layers' => $layers[$id]);
		}

		$texts = array();

		foreach (pg_picture_tr_anim_words($doc) as $word) {
			$texts[] = array('id' => $word['node_id'], 'field' => $word['field'], 'text' => null, 'string' => $word['position'] + 1, 'source' => $word['text']);
		}

		$r = picture_texts_screen_node('out.boxes = M.languageTextBoxes(' . json_encode($texts) . ').map(function (box) { return box.nodes.join() + "=" + box.source; });');

		return ($r === null) ? null : $r['boxes'];
	};
	$played = $listed(array('s1', 's2', 's3'), 's2');

	if ($played === null) {
		return;
	}

	pg_assert_same(array('s1:a=Summer opening', 's1:b=Free entry', 's2:a=Bring a friend', 's3:d=See you there'), $played, 'the scenes as they play, a word of two scenes once');
	pg_assert_same($played, $listed(array('s1', 's2', 's3'), 's3'), 'the open scene does not come first');
	pg_assert_same(array('s3:d=See you there', 's3:e=Summer opening', 's1:b=Free entry', 's2:a=Bring a friend'), $listed(array('s3', 's1', 's2'), 's2'), 'a scene moved to the front brings its words');
}

// In a picture of several scenes a text's name carries its scene's number, as
// the scene strip counts them whichever scene is open; a picture of one scene
// has the names alone.
function test_picture_texts_screen_an_animations_names_carry_their_scene()
{
	$r = picture_texts_screen_node('var text = function (id, name) { return name ? { id: id, type: "text", name: name } : { id: id, type: "text" }; };
		var layers = [[text("a"), text("b", "Title")], [text("a"), text("b", "Title")], [text("a"), text("b", "Title"), { id: "s", type: "sticker" }]];
		var doc = function (open) { return { scene: "s" + (open + 1), layers: layers[open], scenes: layers.map(function (l, i) { return (i === open) ? { id: "s" + (i + 1) } : { id: "s" + (i + 1), layers: l }; }) }; };
		out.names = M.languageTextNames(doc(1), true);
		out.last = M.languageTextNames(doc(2), true);
		out.single = M.languageTextNames({ scene: "s1", layers: layers[2], scenes: [{ id: "s1" }] }, true);
		out.still = M.languageTextNames({ layers: layers[2] });');

	if ($r === null) {
		return;
	}

	pg_assert_same(7, count($r['names']));
	pg_assert_same(7, count(array_unique(array_map('json_encode', $r['names']))), 'no two texts of three scenes are called the same');
	pg_assert_same(array('type' => 'text', 'name' => '', 'n' => 1, 'scene' => 2), $r['names']['s2:a'], 'the open scene has its place, not the first');
	pg_assert_same(array('type' => 'text', 'name' => 'Title', 'n' => 2, 'scene' => 3), $r['names']['s3:b'], 'a name the layer was given carries its scene too');
	pg_assert_same(array('type' => 'sticker', 'name' => '', 'n' => 0, 'scene' => 3), $r['names']['s3:s']);
	pg_assert_same($r['names'], $r['last'], 'the open scene changes no name');
	pg_assert_same(array(
		'a' => array('type' => 'text', 'name' => '', 'n' => 1),
		'b' => array('type' => 'text', 'name' => 'Title', 'n' => 2),
		's' => array('type' => 'sticker', 'name' => '', 'n' => 0),
	), $r['still']);
	pg_assert_same($r['still'], $r['single'], 'one scene is named as a picture without scenes');

	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor_langtexts.js');
	pg_assert_contains("(name.scene ? put('sceneName', { n: name.scene }) + ', ' : '')", $js, 'the row says it before the name');
}

// The open row's head stays at the top of the list that scrolls, over a
// ground of its own, and holds the help link, on a phone too.
function test_picture_texts_screen_the_head_stays_and_holds_the_help()
{
	$css = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/css/pg_image_editor.src.css');
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor_langtexts.js');
	$config = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/image_editor.php');

	pg_assert_same(1, preg_match('/^\.pgie-langtexts-head \{([^}]*position: sticky;[^}]*)\}/m', $css, $head), 'the head is sticky');
	pg_assert_contains('top: 0;', $head[1]);
	pg_assert_contains('background: var(--pgie-surface);', $head[1], 'the texts do not show through it');
	pg_assert_same(0, preg_match('/\.pgie-langtexts-head \{\s*display: none;/', $css), 'a phone keeps it');
	pg_assert_same(1, preg_match('/^\.pgie-langtext,\n\.pgie-langcell > \* \{[^}]*scroll-margin-top: /m', $css), 'a text scrolled to is not under the head');

	pg_assert_contains("'helpTexts'      => pg_help_url(array('topic' => 'translated-pictures#texts-in-place')),", $config);
	pg_assert_contains('X.config().helpTexts ? ', $js, 'no link where a private-labelled site has no address');
}

function test_picture_texts_screen_every_label_is_there()
{
	$js = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor_langtexts.js');
	preg_match_all("/(?:\\bt|\\bput)\\('(\\w+)'/", $js, $found);
	$labels = pg_image_editor_strings();

	foreach (array_unique($found[1]) as $key) {
		if ($key !== 'layer_') {
			pg_assert_true(isset($labels[$key]), $key);
		}
	}

	foreach (array('Saved', 'Drawn', 'Removed') as $kind) {
		pg_assert_true(isset($labels['langTexts' . $kind], $labels['langTexts' . $kind . 'One']), $kind);
	}

	pg_assert_true(isset($labels['langTextsKept'], $labels['layer_text'], $labels['layer_sticker']));
}

// The part pg_image_editor_langtexts.js over an editor of stubs: a save's
// answer of the document the list was read from, and of a newer one.
function test_picture_texts_screen_a_newer_document_is_read_before_the_draw()
{
	$r = picture_texts_screen_node('var log = [], row = function (doc) { return { code: "de", queued: true, total: 1, translated: 1, stamp: "stamp of " + doc, texts: [] }; };
		function Editor() {}
		Editor.inits = [];
		["showLanguages", "openLanguages", "closeConfirm", "onEscape", "correctLanguage", "save", "requestClose"].forEach(function (name) { Editor.prototype[name] = function () {}; });
		var next = null;
		Editor.prototype.loadLanguages = function () { log.push("read"); this.langData = next; return Promise.resolve(next); };
		Editor.prototype.drawLanguages = function (codes) { log.push("draw " + codes.join() + " of " + this.langData.hash + " with " + this.langData.languages[0].stamp + (this.langBusy ? " busy" : "")); };
		global.window = { PgImageEditor: { parts: { Editor: Editor, M: M, t: function (key) { return key; }, el: null } } };
		global.document = { activeElement: null };
		require(' . json_encode(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor_langtexts.js') . ');
		var ask = function (hash, read) {
			var e = new Editor(), box = { string: 1, source: "s", nodes: ["a"], drawn: "", text: "x", note: "" };
			log = [];
			next = read;
			e.langData = { hash: "one", kind: "canvas", languages: [Object.assign(row("one"), { translated: 0 })] };
			e.langList = { querySelectorAll: function () { return []; } };
			e.langStatus = {};
			e.langTexts = { code: "de", name: "German", boxes: [box], lines: [], saving: true };
			e.langTextsSaved({ status: "success", hash: hash, results: [{ string: 1, result: "saved", text: "x" }], language: row(hash) });
			return new Promise(function (done) { setTimeout(function () { done([log, e.langData && e.langData.languages[0].stamp, !!e.langBusy]); }, 5); });
		};
		(async function () {
			out.same = await ask("one", null);
			out.newer = await ask("two", { hash: "two", kind: "canvas", languages: [row("two")] });
			out.lost = await ask("two", null);
			console.log(JSON.stringify(out));
			process.exit(0);
		}());
		console.log = (function (was) { var first = true; return function (text) { if (first) { first = false; return; } was(text); }; }(console.log));');

	if ($r === null) {
		return;
	}

	pg_assert_same(array(array('draw de of one with stamp of one'), 'stamp of one', false), $r['same'], 'the document the list holds: drawn at once');
	pg_assert_same(array(array('read', 'draw de of two with stamp of two'), 'stamp of two', false), $r['newer'], 'saved by another person since: read, then drawn from the new document');
	pg_assert_same(array(array('read'), null, false), $r['lost'], 'never the earlier document with the newer stamp');
}

// A canvas of several scenes saved as a still keeps the open scene's texts
// alone, by their layers' own ids: they are named as those of any still.
function test_picture_texts_screen_a_still_of_scenes_names_its_texts()
{
	$doc = array('v' => 1, 'scene' => 's1', 'layers' => array(array('id' => 'a', 'type' => 'text', 'name' => 'Headline', 'text' => 'One'), array('id' => 'b', 'type' => 'text', 'text' => 'Two')),
		'scenes' => array(array('id' => 's1'), array('id' => 's2', 'layers' => array(array('id' => 'a', 'type' => 'text', 'text' => 'Closed')))));
	$r = picture_texts_screen_node('out.names = M.languageTextNames(' . json_encode($doc) . ', false);');

	if ($r === null) {
		return;
	}

	pg_assert_same(array_column(pg_picture_tr_doc_words($doc), 'node_id'), array_keys($r['names']), 'the node ids the store keeps for a still');
	pg_assert_same(array(array('type' => 'text', 'name' => 'Headline', 'n' => 1), array('type' => 'text', 'name' => '', 'n' => 2)), array_values($r['names']), 'no scene stands before them');
}

// A save that leaves the canvas open: the list, and with it the Languages
// button, follows what was saved.
function test_picture_texts_screen_the_button_follows_a_save()
{
	$source = str_replace("\r", '', (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor_artboard.js'));
	pg_assert_same(1, preg_match('/^    Editor\.keptHooks\.push\(function \(result, mode\) \{\n.*?^    \}\);/ms', $source, $hook), 'a hook of its own');

	$r = picture_texts_screen_node('var Editor = { keptHooks: [] };
		' . (isset($hook[0]) ? $hook[0] : 'Editor.keptHooks.push(function () {});') . '
		var kept = function (mode, id, more) {
			var log = [], e = Object.assign({ langBtn: { hidden: true }, langFileId: 0, langBusy: false, opts: { fileId: 0 },
				loadLanguages: function () { log.push("read " + this.langFileId); return { then: function (f) { f("list"); } }; },
				languagesButton: function (data) { log.push("button " + data); }, showLanguages: function () { log.push("show"); } }, more);
			Editor.keptHooks[0].call(e, { file: { id: id } }, mode);
			return log;
		};
		out.new = kept("new", 9, { opts: { fileId: 9 } });
		out.replace = kept("replace", 7, { langFileId: 7, opts: { fileId: 7 } });
		out.copy = kept("copy", 8, { langFileId: 7, opts: { fileId: 7 } });
		out.animation = kept("replace", 7, { langFileId: 5, opts: { fileId: 7 } });
		out.elsewhere = kept("replace", 7, { langFileId: 0, opts: { fileId: 7, src: "x" } });
		out.none = kept("new", 9, { langBtn: null, opts: { fileId: 9 } });
		out.unread = kept("replace", 7, { opts: { fileId: 7 } });');

	if ($r === null) {
		return;
	}

	pg_assert_same(array('read 9', 'button list', 'show'), $r['new'], 'a new canvas is its own file from its first save on');
	pg_assert_same(array('read 7', 'button list', 'show'), $r['replace'], 'the first text of a canvas, or the last taken out');
	pg_assert_same(array('read 7', 'button list', 'show'), $r['unread']);
	pg_assert_same(array(), $r['copy'], 'a copy leaves the canvas on its own file');
	pg_assert_same(array(), $r['animation'], 'the list of the animation the canvas was opened from stays');
	pg_assert_same(array(array(), array()), array($r['elsewhere'], $r['none']), 'a picture that is no file, an editor without the button');
}

// A row stands open while the picture is saved again: its boxes become the
// new texts, and what was typed stays with the texts that are still there.
function test_picture_texts_screen_an_open_row_follows_a_saved_picture()
{
	$r = picture_texts_screen_node('var text = function (n, words, node) { return { id: node || "l" + n, text: words || null, string: n, source: "s" + n }; };
		var boxes = M.languageTextBoxes([text(1), text(2, "zwei"), text(3, "drei"), text(4, "vier")]);
		boxes[0].text = "typed 1";
		boxes[1].text = "typed 2";
		Object.assign(boxes[1], { note: "Not so.", refused: true });
		var next = M.languageTextsFresh(boxes, [text(5), text(2, "newer"), text(3, "DREI", "m3"), text(1)]);
		out.next = next.map(function (b) { return [b.string, b.nodes.join(), b.drawn, b.text, b.note]; });
		out.same = [M.languageTextsAlike(boxes, boxes.slice()), M.languageTextsAlike(boxes, next), M.languageTextsAlike(boxes, boxes.slice(1))];
		out.kept = boxes[2].drawn;');

	if ($r === null) {
		return;
	}

	pg_assert_same(array(
		array(5, 'l5', '', '', ''),
		array(2, 'l2', 'zwei', 'typed 2', 'Not so.'),
		array(3, 'm3', 'DREI', 'DREI', ''),
		array(1, 'l1', '', 'typed 1', ''),
	), $r['next'], 'the texts of the saved picture; a typed one keeps the words its box was drawn with, so a newer translation is noticed');
	pg_assert_same(array(true, false, false), $r['same']);
	pg_assert_same('drei', $r['kept'], 'the boxes given are not written on');
}

// The part over an editor of stubs: a list read again under an open row, and
// a save refused because the picture changed meanwhile.
function test_picture_texts_screen_a_refused_save_reads_the_new_texts()
{
	$r = picture_texts_screen_node('function Editor() {}
		Editor.inits = [];
		["showLanguages", "openLanguages", "closeConfirm", "onEscape", "correctLanguage", "save", "requestClose"].forEach(function (name) { Editor.prototype[name] = function () {}; });
		var next = null, reads = 0;
		Editor.prototype.loadLanguages = function () { reads++; this.langData = next; return Promise.resolve(next); };
		global.window = { PgImageEditor: { parts: { Editor: Editor, M: M, t: function (key) { return key; }, el: null } } };
		global.document = { activeElement: null };
		require(' . json_encode(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor_langtexts.js') . ');
		var ask = function (answer, read) {
			var e = new Editor();
			next = read;
			reads = 0;
			e.langData = { hash: "one", may_write: true, languages: [{ code: "de", texts: [] }] };
			e.langList = { querySelectorAll: function () { return []; } };
			e.langStatus = { classList: { remove: function () {}, add: function () {} } };
			e.langTexts = { code: "de", boxes: [{ string: 1, source: "a", nodes: ["a"], drawn: "", text: "x", note: "" }, { string: 2, source: "b", nodes: ["b"], drawn: "", text: "y", note: "" }], lines: [], saving: false, error: { textContent: "", scrollIntoView: function () {} } };
			e.buildLangTexts = function () { this.built = true; };
			e.langTextsState = function () {};
			e.request = function () { return Promise.resolve(answer); };
			e.saveLangTexts();
			return new Promise(function (done) { setTimeout(function () {
				done([reads, e.langTexts.boxes.map(function (b) { return b.string + "=" + b.text; }).join(), e.langTexts.error.textContent, !!e.built, !!e.langBusy, e.langTexts.saving]);
			}, 5); });
		};
		(async function () {
			var read = { hash: "two", may_write: true, languages: [{ code: "de", texts: [{ id: "c", string: 3, source: "c", text: null }, { id: "b", string: 2, source: "b", text: null }] }] };
			out.changed = await ask({ status: "error", message: "said", changed: true }, read);
			out.unread = await ask({ status: "error", message: "said", changed: true }, null);
			out.refused = await ask({ status: "error", message: "said" }, read);
			console.log(JSON.stringify(out));
			process.exit(0);
		}());
		console.log = (function (was) { var first = true; return function (text) { if (first) { first = false; return; } was(text); }; }(console.log));');

	if ($r === null) {
		return;
	}

	pg_assert_same(array(1, '3=,2=y', 'langTextsChanged', true, false, false), $r['changed'], 'the new texts, with what was typed for the one still there');
	pg_assert_same(array(1, '1=x,2=y', 'said', false, false, false), $r['unread'], 'a list that cannot be read leaves the boxes');
	pg_assert_same(array(0, '1=x,2=y', 'said', false, false, false), $r['refused'], 'any other refusal reads nothing');
}

// "Changes not saved yet are not in these pictures." goes once Ctrl+S saved
// them under the open list.
function test_picture_texts_screen_the_unsaved_note_goes_with_a_save()
{
	$source = str_replace("\r", '', (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor_artboard.js'));
	pg_assert_same(1, preg_match('/^    Editor\.prototype\.showLanguages = function \(\) \{\n.*?^    \};/ms', $source, $show));

	$r = picture_texts_screen_node('function Editor() {}
		var t = function (key) { return key; }, langNote = function () { return ""; }, el = function () { return {}; };
		' . $show[0] . '
		var shown = function (dirty) {
			var e = new Editor(), list = { setAttribute: function () {}, appendChild: function () {} };
			Object.assign(e, { dirty: dirty, langList: list, confirmBox: { contains: function () { return true; } }, langData: null, langNoteEl: {}, langOldEl: {}, langUnsavedEl: {}, langAll: {} });
			e.showLanguages();
			return !e.langUnsavedEl.hidden;
		};
		out.shown = [shown(true), shown(false)];');

	if ($r !== null) {
		pg_assert_same(array(true, false), $r['shown']);
	}
}

// A source written right to left, or a phrase of it in another picture,
// reads in its own direction: its "!" stands at the end of the words.
function test_picture_texts_screen_a_source_reads_in_its_own_direction()
{
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor_langtexts.js');

	pg_assert_contains("el('span', { dir: 'auto', text: box.source })", $js);
	pg_assert_contains("el('textarea', { rows: '1', dir: 'auto', lang: o.code,", $js, 'and the same words kept with "Same"');
}
