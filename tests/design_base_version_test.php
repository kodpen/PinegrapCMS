<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the version of a design's settings a window of the Page Design
 * Studio starts from (includes/fn/design_base_version.php): a save that did
 * not change them keeps what was saved from another window, two lists changed
 * in different entries keep both, the same entry or setting changed on both
 * sides is asked about, and a save without a base is written as it comes.
 * The editor's side is cut out of assets/js/style_designer.src.js and run
 * under Node; on a machine without Node those cases are skipped.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/design_base_version.php');
require_once(__DIR__ . '/helpers/source_reader.php');

function design_base_version_test_css($files)
{
	$list = array();

	foreach ($files as $id => $content) {
		$list[] = ($id === 'user')
			? array('id' => (string) mt_rand(), 'name' => 'User Styles', 'type' => 'css', 'content' => $content, 'enabled' => true, 'meta' => 'user-styles')
			: array('id' => (string) $id, 'name' => $id . '.css', 'type' => 'css', 'content' => $content, 'enabled' => true);
	}

	return json_encode($list);
}

// "id=content" of each entry, in order.
function design_base_version_test_read($json)
{
	$out = array();

	foreach (json_decode($json, true) as $file) {
		$out[] = (empty($file['meta']) ? $file['id'] : 'user') . '=' . $file['content'];
	}

	return implode(' ', $out);
}

// A save of $mine from a window that started from $was, over $stored.
function design_base_version_test_merge($was, $mine, $stored, $choice = '')
{
	$changed = array();

	foreach ($mine as $field => $value) {
		if ($value !== $was[$field]) {
			$changed[$field] = $was[$field];
		}
	}

	return pg_design_base_merge($mine, pg_design_base_text($was), $changed, $stored, $choice);
}

function test_design_base_a_save_that_changed_nothing_keeps_the_newer_settings()
{
	$was = array('name' => 'Site', 'style_head' => '', 'style_custom_css' => design_base_version_test_css(array('a' => '1')),
		'style_custom_js' => '[]', 'style_look' => '', 'style_variables' => '');
	$stored = array('name' => 'Site', 'style_head' => '<meta>', 'style_custom_css' => design_base_version_test_css(array('a' => '1', 'b' => '2')),
		'style_custom_js' => '[]', 'style_look' => 'soft', 'style_variables' => '{"colors":{}}');
	$merge = design_base_version_test_merge($was, $was, $stored);

	pg_assert_same('a=1 b=2', design_base_version_test_read($merge['values']['style_custom_css']));
	pg_assert_same('<meta>', $merge['values']['style_head']);
	pg_assert_same('soft', $merge['values']['style_look']);
	pg_assert_same('', $merge['values']['style_variables'], 'no posted variables: the save keeps the stored ones');
	pg_assert_same(array('style_head', 'style_custom_css', 'style_look', 'style_variables'), $merge['kept']);
	pg_assert_same(array(), $merge['conflicts']);
}

function test_design_base_nothing_moved_or_no_base_is_written_as_it_comes()
{
	$was = array('name' => 'Site', 'style_custom_css' => design_base_version_test_css(array('a' => '1')));
	$mine = array('name' => 'New', 'style_custom_css' => design_base_version_test_css(array('a' => '3')));

	pg_assert_same($mine, design_base_version_test_merge($was, $mine, $was)['values']);
	pg_assert_same($mine, pg_design_base_merge($mine, '', array(), array('name' => 'Other', 'style_custom_css' => '[]'), '')['values'], 'no base');
	pg_assert_same(array(), pg_design_base_read('name=xyz,nothing=0123456789,style_head'));
}

function test_design_base_different_entries_keep_both()
{
	$was = array('style_custom_css' => design_base_version_test_css(array('a' => '1', 'b' => '1', 'c' => '1', 'user' => '')));
	$mine = array('style_custom_css' => design_base_version_test_css(array('a' => '1', 'new' => 'm', 'c' => '1', 'user' => 'mine')));
	$stored = array('style_custom_css' => design_base_version_test_css(array('a' => 't', 'b' => '1', 'c' => '1', 'other' => 't', 'user' => '')));
	$merge = design_base_version_test_merge($was, $mine, $stored);

	pg_assert_same(array(), $merge['conflicts']);
	pg_assert_same('a=t new=m c=1 other=t user=mine', design_base_version_test_read($merge['values']['style_custom_css']), 'b, removed here, stays removed');

	// Fonts go by family.
	$font = function ($list) {
		$out = array();
		foreach ($list as $family => $weights) $out[] = array('family' => $family, 'weights' => $weights, 'enabled' => true);
		return array('style_custom_fonts' => json_encode($out));
	};
	$merge = design_base_version_test_merge($font(array('Inter' => array(400))), $font(array('Inter' => array(400), 'Lora' => array(400))), $font(array('Inter' => array(400, 700))));
	pg_assert_same('[{"family":"Inter","weights":[400,700],"enabled":true},{"family":"Lora","weights":[400],"enabled":true}]', $merge['values']['style_custom_fonts']);
}

function test_design_base_the_same_thing_on_both_sides_is_asked()
{
	$was = array('name' => 'Site', 'style_look' => '', 'style_custom_css' => design_base_version_test_css(array('a' => '1', 'user' => '')));
	$mine = array('name' => 'Mine', 'style_look' => 'soft', 'style_custom_css' => design_base_version_test_css(array('a' => '2', 'user' => 'm')));
	$stored = array('name' => 'Theirs', 'style_look' => 'soft', 'style_custom_css' => design_base_version_test_css(array('a' => '2', 'user' => 't')));

	$merge = design_base_version_test_merge($was, $mine, $stored);
	pg_assert_same(array('name' => array(), 'style_custom_css' => array('User Styles')), $merge['conflicts'], 'the same value on both sides is no conflict');

	$merge = design_base_version_test_merge($was, $mine, $stored, 'mine');
	pg_assert_same(array(), $merge['conflicts']);
	pg_assert_same('Mine', $merge['values']['name']);
	pg_assert_same('a=2 user=m', design_base_version_test_read($merge['values']['style_custom_css']));

	$merge = design_base_version_test_merge($was, $mine, $stored, 'theirs');
	pg_assert_same(array(), $merge['conflicts']);
	pg_assert_same('Theirs', $merge['values']['name']);
	pg_assert_same('a=2 user=t', design_base_version_test_read($merge['values']['style_custom_css']));
	pg_assert_same(array('name', 'style_custom_css'), $merge['kept']);
}

// An entry changed here and removed there is a conflict; so is an order
// changed on both sides, and a list whose entries cannot be told apart.
function test_design_base_what_cannot_be_told_is_asked()
{
	$css = 'design_base_version_test_css';
	$list = function ($was, $mine, $stored) {
		return design_base_version_test_merge(array('style_custom_css' => $was), array('style_custom_css' => $mine), array('style_custom_css' => $stored))['conflicts'];
	};

	pg_assert_same(array('style_custom_css' => array('a.css')), $list($css(array('a' => '1')), $css(array('a' => '2')), '[]'));
	pg_assert_same(1, count($list($css(array('a' => '1', 'b' => '1', 'c' => '1')), $css(array('b' => '1', 'a' => '1', 'c' => '1')), $css(array('a' => '1', 'c' => '1', 'b' => '1')))));
	pg_assert_same(array('style_custom_css' => array()), $list('body{}', 'body{a:1}', 'body{b:1}'));
	pg_assert_same(array(), $list('body{}', 'body{a:1}', 'body{a:1}'));

	// One side's order wins over an untouched one.
	$merge = design_base_version_test_merge(array('style_custom_css' => $css(array('a' => '1', 'b' => '1'))), array('style_custom_css' => $css(array('b' => '1', 'a' => '1'))),
		array('style_custom_css' => $css(array('a' => '9', 'b' => '1'))));
	pg_assert_same('b=1 a=9', design_base_version_test_read($merge['values']['style_custom_css']));
}

// A row the editor adds by itself, not stored yet, is no removal.
function test_design_base_rows_of_the_editor_stay()
{
	$css = 'design_base_version_test_css';
	$was = array('style_custom_css' => $css(array('a' => '1', 'user' => '')));
	$merge = design_base_version_test_merge($was, $was, array('style_custom_css' => $css(array('a' => '2'))));

	pg_assert_same('a=2 user=', design_base_version_test_read($merge['values']['style_custom_css']));
}

function design_base_version_test_node($names, $steps)
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	$source = str_replace("\r\n", "\n", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js'));
	$js = '';

	foreach ($names as $name) {
		$found = preg_match('/\n    function ' . $name . '\([^)]*\) \{\n.*?\n    \}\n/s', $source, $match);
		pg_assert_same(1, $found, $name . '() is in the editor');
		$js .= $found ? $match[0] : '';
	}

	$file = tempnam(sys_get_temp_dir(), 'pgbase');
	file_put_contents($file, $js . "\n" . $steps);
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);
	pg_assert_same(0, $code, implode("\n", $out));

	return json_decode(implode("\n", $out), true);
}

// The window's side: what it says it changed, and how it takes the answer.
function test_design_base_the_window_takes_the_answer_in()
{
	$answer = design_base_version_test_node(array('_pgStyleBase', '_pgStyleBaseWith', '_pgStyleStart', '_pgStyleWas', '_pgStyleStartFrom', '_pgStyleAdopt', '_sdUndoSteps'), <<<'JS'
var fields = { name: 'Site', style_head: 'h', style_custom_css: 'css1' }, base = { value: 'name=1,style_head=1,style_custom_css=1' };
var document = { getElementById: function (id) { return id === 'sd-style-base' ? base : null; } };
function _pgStyleJSON() { return JSON.stringify(fields); }
function _pgStyleFieldsSet(v) { Object.assign(fields, v); }
function _sdThemes() { return null; }
function _pgTabsRender() {}
var _styleBaseline = '{"name":"Site","style_head":"h","style_custom_css":""}', _design = { styleId: 7 };
var _pgLeaveStart = { style: _pgStyleJSON() };
var undoStack = [{ assets: { css: 'css1', js: '', fonts: '' } }, 'old'], redoStack = [], _pages = [{ undoStack: undoStack }, { redoStack: [{ assets: { css: 'css0' } }] }];
var out = { opened: _pgStyleWas() };
fields.name = 'Mine';
out.changed = _pgStyleWas();
var sent = _pgStyleJSON();
_pgLeaveStart = null; _styleBaseline = sent;
fields.style_head = 'typed since';
_pgStyleAdopt({ design: { base: 'name=2,style_head=2,style_custom_css=2', values: { style_custom_css: 'css2', style_head: 'theirs' } } }, sent);
out.fields = fields; out.base = base.value; out.was = _pgStyleWas();
out.undo = [undoStack[0].assets.css, _pages[1].redoStack[0].assets.css];
console.log(JSON.stringify(out));
JS
	);

	if ($answer === null) {
		return;
	}

	pg_assert_same('{}', $answer['opened'], 'the rows the editor adds when it opens are not a change');
	pg_assert_same('{"name":"Site"}', $answer['changed']);
	pg_assert_same(array('name' => 'Mine', 'style_head' => 'typed since', 'style_custom_css' => 'css2'), $answer['fields']);
	pg_assert_same('name=2,style_head=1,style_custom_css=2', $answer['base'], 'a setting typed since keeps the version it started from');
	pg_assert_same('{"style_head":"h"}', $answer['was']);
	pg_assert_same(array('css2', 'css2'), $answer['undo'], 'an undo step does not bring the older list back');
}

// A component written elsewhere is asked about; the answer is sent with the
// version the person was told of.
function test_design_base_a_changed_component_is_asked()
{
	$answer = design_base_version_test_node(array('_flushDirtyShared'), <<<'JS'
var _sharedCache = { 4: { name: 'Header', tree: { type: 'root', t: 'mine' } } }, _sharedDirty = { 4: true }, _sharedSnapshots = { 4: 'old' }, _sharedBase = { 4: 'v1' };
var _sdFormAnswersWord = [], _sdFormAnswersKeep = [], _sdFormAnswersStop = {}, _sdChangedStop = {}, sent = [], asked = [], word = true;
function _collabKey() { return 'k'; } function _sdFormMessages() {}
function _sdCoVarFinish() {} function _sdIsContentLevel() { return false; } function _sdSharedTreeJSON(t) { return JSON.stringify(t); }
function _sdSharedChangedAsk(list) { asked.push(list.map(function (r) { return r.name; })); if (word) _sharedBase[4] = list[0].seen; return Promise.resolve(word); }
function fetch(url, o) {
	var b = JSON.parse(o.body); sent.push(b.base_hash);
	var r = b.base_hash === 'v2' ? { status: 'success', base_hash: 'v3' } : { status: 'error', code: 'component_changed', id: 4, name: 'Header', seen: 'v2' };
	return Promise.resolve({ json: function () { return Promise.resolve(r); } });
}
_flushDirtyShared().then(function () {
	var first = { sent: sent.slice(), base: _sharedBase[4], dirty: !!_sharedDirty[4] };
	word = false; _sharedBase[4] = 'v1'; _sharedDirty[4] = true; _sharedSnapshots[4] = 'old';
	return _flushDirtyShared().then(function () { return 'went on'; }, function (e) { return e === _sdChangedStop ? 'stopped' : 'other'; })
		.then(function (end) { console.log(JSON.stringify({ first: first, end: end, dirty: !!_sharedDirty[4], asked: asked.length })); });
});
JS
	);

	if ($answer === null) {
		return;
	}

	pg_assert_same(array('sent' => array('v1', 'v2'), 'base' => 'v3', 'dirty' => false), $answer['first']);
	pg_assert_same('stopped', $answer['end']);
	pg_assert_true($answer['dirty'], 'the change stays unsaved');
	pg_assert_same(2, $answer['asked']);
}

// Where the server asks: before anything is written, and only of a window
// that sends its version.
function test_design_base_doors()
{
	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/designer_screen.php');
	$asked = strpos($screen, 'pg_design_base_refusal($style_id');
	pg_assert_true(($asked !== false) && ($asked < strpos($screen, 'save_system_style($style_data)')), 'the question comes before the write');
	pg_assert_contains("&& \$_POST['design_seen'] === pg_design_base_text(\$design_stored)", $screen, 'an answer counts for what it was given on');

	pg_assert_contains("if (!pg_designer_is_full(\$user)) \$shared_held = array_filter(\$shared_held);", $screen, 'a content editor learns no version they did not hold');

	$panel = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/panel/shared_component.php');
	pg_assert_same(2, substr_count($panel, 'pg_shared_component_base_refusal($sc_id'), 'update and content_update');
	pg_assert_same(null, pg_shared_component_base_refusal(1, null), 'no base: not compared');
	pg_assert_same(null, pg_shared_component_base_refusal(1, ''));
}

// A template published as the site's design has its components relinked on
// the server and in the window: the window's push holds what already stands.
function test_design_base_the_same_component_tree_is_not_asked_about()
{
	$stored = '{"type":"root","props":{},"children":[{"type":"link","props":{"href":"\/blog","text":"G\u00fcnl\u00fck"}}]}';
	$sent = '{"children":[{"type":"link","props":{"text":"Günlük","href":"/blog"}}],"props":{},"type":"root"}';
	pg_assert_true(pg_shared_component_tree_same($stored, $sent), 'the same tree, encoded another way');
	pg_assert_true(pg_shared_component_tree_same($stored, json_decode($sent, true)), 'a decoded tree');
	pg_assert_same(false, pg_shared_component_tree_same($stored, str_replace('/blog', '/blog-2', $sent)), 'another link');
	pg_assert_same(false, pg_shared_component_tree_same('{"a":"1"}', '{"a":1}'), 'another type');
	pg_assert_same(false, pg_shared_component_tree_same('{"a":null}', '{"b":null}'), 'another key');
	pg_assert_same(false, pg_shared_component_tree_same('', ''), 'no tree');
	$panel = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/panel/shared_component.php');
	pg_assert_same(2, preg_match_all('/pg_shared_component_base_refusal\(\$sc_id, .*, \$sc_tree\);/', $panel), 'both writers send the tree');
}
