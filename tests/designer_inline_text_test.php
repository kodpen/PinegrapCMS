<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for in-place text editing on the visual designer's canvas: a space
 * typed into a button label is kept (written with the editing command, read
 * back as a plain space), a label of a colour, date or file input does not
 * open the browser's chooser, bound text does not advertise a double-click
 * edit, Ctrl+S in a text being written saves it and leaves it open, and the
 * canvas document carries the same <html lang> as the export.
 * The helpers are cut out of assets/js/style_designer.src.js and run under Node
 * with stub documents; on a machine without Node those cases are skipped.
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

function designer_inline_text_test_source()
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
}

// One function of the designer, from its declaration to the closing brace
// at its own indentation.
function designer_inline_text_test_fn($source, $name)
{
	$from = strpos($source, '    function ' . $name . '(');
	pg_assert_true($from !== false, 'the designer has ' . $name . '()');
	$to = strpos($source, "\n    }\n", $from);
	pg_assert_true($to !== false, $name . '() ends');

	return substr($source, $from, $to + 7 - $from);
}

// Runs the expressions in $cases against the in-place editing helpers and
// returns one value per case; null without Node.
function designer_inline_text_test_run($cases)
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	$source = designer_inline_text_test_source();
	$from = strpos($source, '// ── In-place text editing helpers');
	$to = strpos($source, 'function _createVirtualText(', (int) $from);
	pg_assert_true(($from !== false) && ($to !== false), 'the designer has the in-place editing helpers');

	$script = 'function _sdT(s) { return s; }'
		. 'var document = { documentElement: { lang: "tr" } };'
		// A stub text node, selection and range: enough for the hand-written
		// space of _sdInsertEditSpace().
		. 'function stubDoc(execResult, withSel) {'
		. ' var log = { exec: [], inserted: [], appended: [] };'
		. ' var range = { deleteContents: function () {}, insertNode: function (n) { log.inserted.push(n.data); },'
		. '  setStartAfter: function () {}, collapse: function () {} };'
		. ' var sel = { rangeCount: withSel ? 1 : 0, getRangeAt: function () { return range; }, removeAllRanges: function () {}, addRange: function () {} };'
		. ' var doc = { createTextNode: function (d) { return { data: d }; }, defaultView: { getSelection: function () { return sel; } } };'
		. ' if (execResult !== null) doc.execCommand = function (c, u, v) { log.exec.push(c + ":" + JSON.stringify(v)); if (execResult === "throw") throw new Error("no"); return execResult; };'
		. ' var el = { ownerDocument: doc, appendChild: function (n) { log.appended.push(n.data); } };'
		. ' return { el: el, log: log };'
		. '}'
		. 'function space(execResult, withSel) { var s = stubDoc(execResult, withSel); _sdInsertEditSpace(s.el); return s.log; }'
		. 'function lab(tag, type) { return { control: tag ? { tagName: tag, type: type } : null }; }'
		. designer_inline_text_test_fn($source, '_sdTextIsBound')
		. designer_inline_text_test_fn($source, '_sdDocLang')
		. substr($source, $from, $to - $from)
		. 'console.log(JSON.stringify([' . implode(',', array_map(function ($c) {
			return '(' . $c . ')';
		}, $cases)) . ']));';

	$file = tempnam(sys_get_temp_dir(), 'pginlinetext');
	file_put_contents($file, $script);
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);

	pg_assert_same(0, $code, implode("\n", $out));

	return json_decode(implode("\n", $out), true);
}

// The space goes in through the editing command, which writes it the way
// typing does; a browser without it gets a U+00A0 at the caret, or at the
// end when there is no selection. Never a plain space that collapses.
function test_designer_inline_text_space_in_button()
{
	$answer = designer_inline_text_test_run(array(
		'space(true, true)',
		'space(false, true)',
		'space("throw", true)',
		'space(null, false)',
	));

	if ($answer === null) {
		return;
	}

	pg_assert_same(array('exec' => array('insertText:" "'), 'inserted' => array(), 'appended' => array()), $answer[0], 'the editing command writes the space');
	pg_assert_same(array('exec' => array('insertText:" "'), 'inserted' => array("\u{00a0}"), 'appended' => array()), $answer[1], 'a refused command leaves a non-breaking space at the caret');
	pg_assert_same(array("\u{00a0}"), $answer[2]['inserted'], 'a command that throws leaves a non-breaking space at the caret');
	pg_assert_same(array('exec' => array(), 'inserted' => array(), 'appended' => array("\u{00a0}")), $answer[3], 'without a selection the space goes at the end');
}

// What was typed is saved with plain spaces.
function test_designer_inline_text_plain_spaces()
{
	$answer = designer_inline_text_test_run(array(
		'_sdInlinePlainText("Hemen\u00a0Ara")',
		'_sdInlinePlainText("A\u00a0\u00a0B ")',
		'_sdInlinePlainText(null)',
		'_sdInlinePlainText("Ara")',
	));

	if ($answer === null) {
		return;
	}

	pg_assert_same(array('Hemen Ara', 'A  B ', '', 'Ara'), $answer);
}

// Colour, date/time and file inputs open a chooser; checkbox, radio, text
// and select labels keep their native click.
function test_designer_inline_text_label_chooser()
{
	$answer = designer_inline_text_test_run(array(
		'_sdLabelOpensChooser(lab("INPUT", "color"))',
		'_sdLabelOpensChooser(lab("INPUT", "date"))',
		'_sdLabelOpensChooser(lab("INPUT", "time"))',
		'_sdLabelOpensChooser(lab("INPUT", "datetime-local"))',
		'_sdLabelOpensChooser(lab("INPUT", "month"))',
		'_sdLabelOpensChooser(lab("INPUT", "week"))',
		'_sdLabelOpensChooser(lab("INPUT", "FILE"))',
		'_sdLabelOpensChooser(lab("INPUT", "checkbox"))',
		'_sdLabelOpensChooser(lab("INPUT", "radio"))',
		'_sdLabelOpensChooser(lab("INPUT", "text"))',
		'_sdLabelOpensChooser(lab("INPUT", "range"))',
		'_sdLabelOpensChooser(lab("SELECT", "select-one"))',
		'_sdLabelOpensChooser(lab(null))',
		'_sdLabelOpensChooser(null)',
	));

	if ($answer === null) {
		return;
	}

	pg_assert_same(array(true, true, true, true, true, true, true, false, false, false, false, false, false, false), $answer);
}

// Bound text and an element with a title or tooltip of its own get no hint.
function test_designer_inline_text_edit_hint()
{
	$answer = designer_inline_text_test_run(array(
		'_sdInlineEditHint({ props: { text: "Title", _bindings: { text: "__result_title" } } }, false)',
		'_sdInlineEditHint({ props: { text: "Title", _bindings: { href: "__result_url" } } }, false)',
		'_sdInlineEditHint({ props: { text: "Title" } }, true)',
		'_sdInlineEditHint({ props: { text: "Title", title: "Own" } }, false)',
		'_sdInlineEditHint({ props: { text: "Title", tooltipEnabled: true, tooltipTitle: "Tip" } }, false)',
		'_sdInlineEditHint({ props: { text: "Title", tooltipEnabled: true } }, false)',
	));

	if ($answer === null) {
		return;
	}

	pg_assert_same(array('', 'Double-click to edit', 'Double-click to edit (rich text)', '', '', 'Double-click to edit'), $answer);
}

// The page language comes from the panel's <html lang>, English without one.
function test_designer_inline_text_doc_lang()
{
	$answer = designer_inline_text_test_run(array(
		'_sdDocLang()',
		'(function () { document.documentElement.lang = ""; var l = _sdDocLang(); document.documentElement.lang = "tr"; return l; })()',
	));

	if ($answer === null) {
		return;
	}

	pg_assert_same(array('tr', 'en'), $answer);
}

// Where the helpers are wired in: the canvas document, the export and the
// code view print the same lang; both Space branches use the shared helper;
// the canvas click guard stops a chooser label; the hint skips bound text.
// Ctrl+S in a text being written. $kind 'label' types in the label span of a
// button (_createVirtualText()), 'text' in a plain text and 'rich' in a rich
// one (setupInlineEditing()); each expression in $steps answers one value.
// null without Node.
function designer_inline_text_test_save($kind, $steps)
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	$source = designer_inline_text_test_source();
	$inline = designer_inline_text_test_fn($source, 'setupInlineEditing');
	$from = strpos($inline, 'var origText = ');
	$to = strpos($inline, 'item.el._sdEditKeydown = _ieKeydown;');
	pg_assert_true(($from !== false) && ($to !== false) && ($from < $to), 'the in-place edit session is found');

	$script = 'var tree = { props: { text: "old" } }, node = tree, undoStack = [], saves = [], observer = null, edited = 0;'
		. 'function saveState() { undoStack.push(node.props.text); }'
		. 'function updateUndoRedoState() {} function renderProperties() {} function renderHtmlTree() {} function renderCanvas() {}'
		. 'function _sdTreeRefresh() {} function _sdLivePreviewSchedule() {} function _sdRenderNode() {}'
		. 'function _sdSharedMarkEdited() { edited++; } function _sdInlineSelect() {} function _sdMayEdit() { return true; }'
		. 'function _sdInsertEditSpace() {} function _ensureRteToolbar() { return { style: {} }; }'
		. 'function _sdInlinePlainText(s) { return String(s); } function _sdTextIsBound() { return false; }'
		. 'function _sdInlineEditValue(el) { return el._text; }'
		. 'function _sdKeyTyped() { return true; }'
		// The save takes what the tree holds.
		. 'function _sdSaveShortcut() { saves.push(node.props.text); }'
		. 'function setTimeout() {}'
		. 'function Obs(fn) { observer = fn; this.observe = function () {}; this.disconnect = function () { observer = null; }; }'
		. 'var canvasDoc = {}, canvasIframe = { contentWindow: { MutationObserver: Obs } };'
		. 'function stubEl() { var el = { _text: "old", _on: {}, _attr: {}, style: {}, isConnected: true, tagName: "SPAN", ownerDocument: {},'
		. '  addEventListener: function (t, f) { (el._on[t] = el._on[t] || []).push(f); }, setAttribute: function (k, v) { el._attr[k] = v; },'
		. '  removeAttribute: function (k) { delete el._attr[k]; }, closest: function () { return null; }, focus: function () {},'
		. '  fire: function (t, e) { (el._on[t] || []).slice().forEach(function (f) { f.call(el, e); }); }, blur: function () { el.fire("blur", {}); } };'
		. ' ["textContent", "innerHTML"].forEach(function (k) { Object.defineProperty(el, k, { get: function () { return el._text; }, set: function (v) { el._text = v; } }); });'
		. ' return el; }'
		. designer_inline_text_test_fn($source, '_sdKeyLetter')
		. (strpos($source, 'function _sdIsSaveKey(') !== false ? designer_inline_text_test_fn($source, '_sdIsSaveKey') : '')
		. substr($source, $f = strpos($source, '    function _sdShortcutKeydown('), strpos($source, '            // View mode: every shortcut below', $f) - $f) . '}'
		. designer_inline_text_test_fn($source, '_createVirtualText')
		. 'var el;'
		. ($kind === 'label'
			? 'el = _createVirtualText({ createElement: stubEl, createRange: function () { throw 1; } }, node);'
				. ' el.fire("dblclick", { preventDefault: function () {}, stopPropagation: function () {} });'
			: 'el = stubEl(); (function (item, isRichText) { var keepsMarkup = false, _labelFor = null, _chrome = [], _restoreChrome = function () {};'
				. ' el.contentEditable = "true"; ' . substr($inline, $from, $to - $from) . ' })({ el: el, prop: "text" }, ' . ($kind === 'rich' ? 'true' : 'false') . ');')
		. 'function type(t) { el._text = t; if (observer) observer(); return t; }'
		. 'function open() { return el.contentEditable === "true" || el._attr.contenteditable === "true"; }'
		// A key goes to the text first, then to the canvas unless stopped.
		. 'function key(k, mods) { var e = { key: k, code: "", stopped: false, prevented: false,'
		. '  preventDefault: function () { e.prevented = true; }, stopPropagation: function () { e.stopped = true; } };'
		. ' Object.keys(mods || {}).forEach(function (m) { e[m] = mods[m]; });'
		. ' el.fire("keydown", e); if (!e.stopped && e.key !== "Escape") _sdShortcutKeydown(e); return e; }'
		. 'var ctrl = { ctrlKey: true }, cmd = { metaKey: true };'
		. 'console.log(JSON.stringify([' . implode(',', array_map(function ($c) {
			return '(' . $c . ')';
		}, $steps)) . ']));';

	$file = tempnam(sys_get_temp_dir(), 'pginlinesave');
	file_put_contents($file, $script);
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);

	pg_assert_same(0, $code, $kind . ': ' . implode("\n", $out));

	return json_decode(implode("\n", $out), true);
}

// The key reaches the editor's one save, once, with the words just typed;
// the browser's own dialog stays closed and the text stays open.
function test_designer_inline_text_save_key_saves()
{
	foreach (array('label', 'text', 'rich') as $kind) {
		$answer = designer_inline_text_test_save($kind, array(
			'type("one"), key("s", ctrl).prevented',
			'saves.slice()',
			'open()',
			'edited > 0',
			'type("two"), key("S", cmd).prevented',
			'saves.slice()',
			'open()',
		));

		if ($answer === null) {
			return;
		}

		pg_assert_same(array(true, array('one'), true, true, true, array('one', 'two'), true), $answer, $kind . ': Ctrl+S and Cmd+S save the typed words once and leave the text open');
	}
}

// Every other key stays with the text.
function test_designer_inline_text_save_key_alone_passes()
{
	foreach (array('label', 'text', 'rich') as $kind) {
		$answer = designer_inline_text_test_save($kind, array(
			'["z", "n", "y"].map(function (k) { return key(k, ctrl).stopped; })',
			'["n", "s", "Delete", "Backspace", "ArrowUp"].map(function (k) { return key(k).stopped; })',
			'key("s", { ctrlKey: true, altKey: true }).stopped',
			'saves.length',
		));

		if ($answer === null) {
			return;
		}

		pg_assert_same(array(array(true, true, true), array(true, true, true, true, true), true, 0), $answer, $kind . ': the other keys do not reach the canvas');
	}
}

// After a save Escape goes back to the saved words, not to the ones before
// them, and the undo steps still lead back to the first text.
function test_designer_inline_text_escape_after_save()
{
	foreach (array('label', 'text', 'rich') as $kind) {
		$answer = designer_inline_text_test_save($kind, array(
			'type("one"), key("s", ctrl), key("Escape"), [el._text, node.props.text, undoStack]',
		));

		if ($answer === null) {
			return;
		}

		pg_assert_same(array(array('one', 'one', array('old'))), $answer, $kind . ': Escape right after a save keeps the saved words');

		$answer = designer_inline_text_test_save($kind, array(
			'type("one"), key("s", ctrl), type("two"), key("Escape"), [el._text, node.props.text, undoStack]',
		));
		pg_assert_same(array(array('one', 'one', array('old'))), $answer, $kind . ': Escape takes back only what was typed after the save');

		$answer = designer_inline_text_test_save($kind, array(
			'type("one"), key("s", ctrl), type("two"), el.blur(), [node.props.text, undoStack]',
		));
		pg_assert_same(array(array('two', array('old', 'one'))), $answer, $kind . ': the words typed after the save are a step of their own');

		$answer = designer_inline_text_test_save($kind, array(
			'key("s", ctrl), el.blur(), [saves, node.props.text, undoStack]',
			'edited',
		));
		pg_assert_same(array(array(array('old'), 'old', array()), 0), $answer, $kind . ': a save with nothing typed leaves no undo step');
	}
}

function test_designer_inline_text_wiring()
{
	$source = designer_inline_text_test_source();

	pg_assert_contains("doc.write('<!DOCTYPE html><html lang=\"' + esc(_sdDocLang()) + '\"' + (_sdDocRtl() ? ' dir=\"rtl\"' : '') + (canvasDarkTheme", $source, 'the canvas document carries the page language');
	pg_assert_contains("<html lang=\"' + esc(_sdDocLang()) + '\">\\n\\n    <head>", $source, 'the HTML export prints the same language');
	// The code view's document is built in its part (style_designer_code.js).
	pg_assert_contains("var lang = _sdDocLang();", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer_code.js'), 'the code view prints the same language');
	pg_assert_false(strpos($source, "document.documentElement.lang || 'en'") !== false, 'no second copy of the page language');

	$virtual = designer_inline_text_test_fn($source, '_createVirtualText');
	pg_assert_contains('_sdInsertEditSpace(s);', $virtual, 'the virtual label writes the space through the helper');
	pg_assert_contains('_sdInlinePlainText(s.textContent)', $virtual, 'the virtual label is saved with plain spaces');
	pg_assert_false(strpos($virtual, "createTextNode(' ')") !== false, 'the virtual label writes no plain space node');

	$inline = designer_inline_text_test_fn($source, 'setupInlineEditing');
	pg_assert_contains('_sdInsertEditSpace(item.el);', $inline, 'the in-place edit writes the space through the helper');
	pg_assert_false(strpos($inline, "createTextNode(' ')") !== false, 'the in-place edit writes no plain space node');
	$bound = strpos($inline, 'if (_sdTextIsBound(node)) return;');
	$cursor = strrpos($inline, "item.el.style.cursor = 'text';");
	pg_assert_true(($bound !== false) && ($cursor !== false) && ($bound < $cursor), 'bound text gets no text cursor or hint');
	pg_assert_contains('_sdInlineEditHint(node, isRichText)', $inline, 'the hint comes from the shared helper');

	$value = designer_inline_text_test_fn($source, '_sdInlineEditValue');
	pg_assert_contains('_sdInlinePlainText(src.textContent).trim()', $value, 'plain text edits are read with plain spaces');

	pg_assert_contains("if (_cLab && t !== _cLab.control && _sdLabelOpensChooser(_cLab)) e.preventDefault();", $source, 'the canvas click guard keeps a chooser closed, but not for a click on the control itself');
}
