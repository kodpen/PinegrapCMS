<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a completion and an Emmet expansion asked before the code editor
 * (assets/js/pg_code_editor.js) has parsed the text as far as the cursor. They
 * run the facade's own code under Node on the engine from the bundle and are
 * skipped where there is no Node. The clock is the test's: standing still, a
 * parse always ends within its limit; leaping, it never does, so the speed of
 * the machine has no say.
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

// Runs $script after the facade's language, completion and Emmet blocks. It
// has `clock(leap)`: the clock stands still, or leaps a second at each look;
// `LONG`: 102,000 characters of paragraphs; `open(doc)`: a new HTML editor's
// state and the | in the document, { state, pos }; `ask(at, view)`: what each
// slot answers; `labels(results)`: the labels of all of them. Prints the
// script's JSON; null when there is no Node, ['error' => …] when a block is
// not found or the script fails.
function code_editor_parse_node($script)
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

	$facade = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_code_editor.js');
	$a = strpos($facade, '    function _languageObject(');
	$b = ($a !== false) ? strpos($facade, '    // Syntax errors as diagnostics:', $a) : false;
	$c = strpos($facade, '    // ── Emmet ');
	$d = ($c !== false) ? strpos($facade, '    // ── Instance ', $c) : false;

	if (($b === false) || ($d === false)) {
		return array('error' => 'the completion or Emmet block of the facade was not found');
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgceparse');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, 'global.window = global;' . "\n"
		. '(0, eval)(require("fs").readFileSync(' . json_encode(PG_FUNCTIONS_DIR . '/assets/lib/code_editor/cm6.bundle.js') . ', "utf8"));' . "\n"
		// The engine's CSS property list is read from document.body.style.
		. 'global.document = { body: { style: { color: "", columns: "", margin: "" } } };' . "\n"
		. 'var cm = PgCM, _completions = {}, _rankers = {}, _cfg = { emmet: true };' . "\n"
		. substr($facade, $a, $b - $a) . "\n"
		. substr($facade, $c, $d - $c) . "\n"
		. 'var now = Date.now(), leaps = 0;' . "\n"
		. 'Date.now = function () { return now += leaps; };' . "\n"
		. 'function clock(leap) { leaps = leap ? 1000 : 0; }' . "\n"
		. 'var LONG = new Array(3001).join("<p>Some words in here, short.</p>\n");' . "\n"
		. 'function open(doc) {' . "\n"
		. '    var pos = doc.indexOf("|");' . "\n"
		. '    return { pos: pos, state: cm.state.EditorState.create({ doc: doc.replace("|", ""), extensions: [cm.langHtml.html(), _completionExtensions(cm, "html")] }) };' . "\n"
		. '}' . "\n"
		. 'function ask(at, view) {' . "\n"
		. '    return _completionSlots(cm).map(function (slot) {' . "\n"
		. '        at.context = new cm.autocomplete.CompletionContext(at.state, at.pos, true, view);' . "\n"
		. '        return slot(at.context);' . "\n"
		. '    });' . "\n"
		. '}' . "\n"
		. 'function labels(results) {' . "\n"
		. '    var all = [];' . "\n"
		. '    results.forEach(function (r) { if (r && r.options) r.options.forEach(function (o) { all.push(o.label); }); });' . "\n"
		. '    return all;' . "\n"
		. '}' . "\n"
		. 'function has(list, label) { return list.indexOf(label) >= 0; }' . "\n"
		. $script);

	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	if ($code !== 0) {
		return array('error' => implode("\n", $out));
	}

	return json_decode(implode("\n", $out), true);
}

// Asked right after opening a long text, the completion parses up to the
// cursor first: CSS inside a <style> far down, and a registered source gets
// the CSS node there.
function test_code_editor_parse_completion_right_after_opening()
{
	$result = code_editor_parse_node(
		'clock(false);' . "\n"
		. '_completions = { css: [function (context, info) { return { from: context.pos, options: [{ label: "pg-css", detail: info.node.name }] }; }],' . "\n"
		. '    html: [function (context) { return { from: context.pos, options: [{ label: "pg-html" }] }; }] };' . "\n"
		. 'var at = open(LONG + "<style>\n.a { col|: red }\n</style>\n");' . "\n"
		. 'var reached = cm.language.syntaxTree(at.state).length;' . "\n"
		. 'var results = ask(at), all = labels(results);' . "\n"
		. 'var own = results.filter(function (r) { return r && r.options[0].label === "pg-css"; })[0];' . "\n"
		. 'console.log(JSON.stringify({ early: reached < at.pos, color: has(all, "color"), css: own ? own.options[0].detail : null, html: has(all, "pg-html"), tag: has(all, "/style") || has(all, "div") }));'
	);

	if ($result === null) {
		return;
	}

	pg_assert_false(isset($result['error']), isset($result['error']) ? $result['error'] : 'ran');
	pg_assert_true($result['early'] === true, 'the opening parse ends before the cursor');
	pg_assert_true($result['color'] === true, 'CSS properties are offered');
	pg_assert_same('PropertyName', $result['css'], 'the registered CSS source gets the node at the cursor');
	pg_assert_true($result['html'] === false, 'the registered HTML source stays out');
	pg_assert_true($result['tag'] === false, 'no HTML tags inside the CSS');
}

// Past the limit nothing is offered at once, never the entries of another
// language; the list comes when the parse has reached the cursor.
function test_code_editor_parse_completion_past_the_limit()
{
	$result = code_editor_parse_node(
		'clock(true);' . "\n"
		. 'var at = open(LONG + "<style>\n.a { col| }\n</style>\n");' . "\n"
		. 'var view = { state: at.state, dom: { isConnected: true } };' . "\n"
		. 'var results = ask(at, view);' . "\n"
		. 'var waits = results.every(function (r) { return r && typeof r.then === "function"; });' . "\n"
		. 'var voided = at.context.abortOnDocChange;' . "\n"
		. 'clock(false);' . "\n"
		. 'Promise.all(results).then(function (done) {' . "\n"
		. '    var all = labels(done);' . "\n"
		. '    console.log(JSON.stringify({ alone: labels(ask(open("<style>\n.a { col| }\n</style>"))).length > 0, waits: waits, voided: voided, color: has(all, "color"), tag: has(all, "/style") || has(all, "div") }));' . "\n"
		. '});'
	);

	if ($result === null) {
		return;
	}

	pg_assert_false(isset($result['error']), isset($result['error']) ? $result['error'] : 'ran');
	pg_assert_true($result['waits'] === true, 'nothing is offered while the parse goes on');
	pg_assert_true($result['voided'] === true, 'a key typed meanwhile makes the ask void');
	pg_assert_true($result['color'] === true, 'the CSS properties come when the cursor is reached');
	pg_assert_true($result['tag'] === false, 'and no HTML tags');
	pg_assert_true($result['alone'] === true, 'a short text answers at once');
}

// A wait ends without a list when the text changed, when the editor was taken
// off the page, and when the parse takes too long.
function test_code_editor_parse_completion_wait_ends()
{
	$result = code_editor_parse_node(
		'function wait(change, leap) {' . "\n"
		. '    clock(true);' . "\n"
		. '    var at = open(LONG + "<style>\n.a { col| }\n</style>\n");' . "\n"
		. '    var view = { state: at.state, dom: { isConnected: true } };' . "\n"
		. '    var results = ask(at, view);' . "\n"
		. '    change(view, at);' . "\n"
		. '    clock(leap);' . "\n"
		. '    return Promise.all(results).then(function (done) { return done.every(function (r) { return r === null; }); });' . "\n"
		. '}' . "\n"
		. 'wait(function (view, at) { view.state = at.state.update({ changes: { from: at.pos, insert: "o" } }).state; }, false).then(function (typed) {' . "\n"
		. '    return wait(function (view) { view.dom.isConnected = false; }, false).then(function (gone) {' . "\n"
		. '        return wait(function () {}, true).then(function (late) {' . "\n"
		. '            console.log(JSON.stringify({ typed: typed, gone: gone, late: late }));' . "\n"
		. '        });' . "\n"
		. '    });' . "\n"
		. '});'
	);

	if ($result === null) {
		return;
	}

	pg_assert_false(isset($result['error']), isset($result['error']) ? $result['error'] : 'ran');
	pg_assert_true($result['typed'] === true, 'the text changed');
	pg_assert_true($result['gone'] === true, 'the editor is gone');
	pg_assert_true($result['late'] === true, 'the parse takes too long');
}

// Emmet reads the place at the cursor from a parsed tree: a stylesheet in a
// <style>, nothing in a comment or a <script>, and nothing anywhere past the
// limit (`m10` in a rule became <m10></m10>).
function test_code_editor_parse_emmet_right_after_opening()
{
	$result = code_editor_parse_node(
		'function type(doc, leap) {' . "\n"
		. '    clock(leap);' . "\n"
		. '    var at = open(LONG + doc), snip = _emmetSnippet(cm, at.state, at.pos);' . "\n"
		. '    return snip ? snip.type : null;' . "\n"
		. '}' . "\n"
		. 'var css = "<style>\n.a { m10| }\n</style>", comment = "<!-- x\nul>li|\n-->", script = "<script>\nvar a = 1;\nul>li|\n</script>", text = "<ul>\n.item|\n</ul>";' . "\n"
		. 'console.log(JSON.stringify({ css: type(css, false), comment: type(comment, false), script: type(script, false), text: type(text, false), late: [css, comment, script, text].map(function (doc) { return type(doc, true); }) }));'
	);

	if ($result === null) {
		return;
	}

	pg_assert_false(isset($result['error']), isset($result['error']) ? $result['error'] : 'ran');
	pg_assert_same('stylesheet', $result['css'], 'a rule in a <style>');
	pg_assert_same(null, $result['comment'], 'a comment');
	pg_assert_same(null, $result['script'], 'a <script>');
	pg_assert_same('markup', $result['text'], 'HTML text');
	pg_assert_same(array(null, null, null, null), $result['late'], 'past the limit');
}
