<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The designer palette's search across its four lists (Components, Blocks,
 * Shared, System): what a row is matched by, how many rows a list is said to
 * hold, the line that names the other lists; and the notice (sdToast()) that
 * renews its copy on screen. The functions run under Node, cut out of
 * style_designer.src.js.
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

function _pps_js()
{
	static $js = null;
	if ($js === null) {
		$js = (string) pg_test_read_source(dirname(__DIR__) . '/pinegrap/assets/js/style_designer.src.js');
	}
	return $js;
}

// The source of a function of the editor's closure, up to its closing brace.
function _pps_fn($name)
{
	$js = _pps_js();
	$start = strpos($js, "\n    function " . $name . '(');
	pg_assert_true($start !== false, $name . '() is in the source');
	$end = strpos($js, "\n    }\n", (int) $start);
	return (string) substr($js, (int) $start, $end - $start + 7);
}

// Runs a script after the named functions; null where Node is missing.
function _pps_node(array $names, $script)
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);
	$source = "var esc = function (s) { return String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/\"/g, '&quot;'); };\n"
		. "var _sdT = function (s, v) { return v === undefined ? s : s.replace('{var}', v); };\n";
	foreach ($names as $name) {
		$source .= _pps_fn($name);
	}
	if ($code !== 0) {
		return null;
	}
	$file = tempnam(sys_get_temp_dir(), 'pgpps');
	file_put_contents($file, $source . "\n" . $script);
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);
	pg_assert_same(0, $code, 'the Node script runs: ' . implode("\n", array_slice($out, 0, 8)));
	return json_decode(implode("\n", $out), true);
}

function test_designer_palette_search_row_match()
{
	$res = _pps_node(array('_sdFold', '_sdPalQueryWords', '_sdPalRowHit'), <<<'JS'
var hit = function (text, q) { return _sdPalRowHit(text, _sdPalQueryWords(q)); };
console.log(JSON.stringify({
    name: hit('veri data', 'Veri'),
    folded: hit('baglanti link', 'BAĞLANTI'),
    order: hit('button group', 'group button'),
    inside: hit('captcha dogrulama verileri', 'veri'),
    short_start: hit('link a', 'a'),
    short_inside: hit('banner', 'a'),
    miss: hit('banner', 'veri'),
    nothing_typed: hit('', '  '),
    no_text: hit(undefined, 'veri')
}));
JS
	);
	if ($res === null) {
		return;
	}
	pg_assert_same(array('name' => true, 'folded' => true, 'order' => true, 'inside' => true, 'short_start' => true,
		'short_inside' => false, 'miss' => false, 'nothing_typed' => true, 'no_text' => false), $res);
}

function test_designer_palette_search_count()
{
	$res = _pps_node(array('_sdFold', '_sdPalQueryWords', '_sdPalRowHit', '_sdPalSearchCount'), <<<'JS'
var asked = '';
var list = { querySelectorAll: function (sel) { asked = sel; return ['veri data', 'veri tablosu', 'form'].map(function (t) { return { dataset: { search: t } }; }); } };
console.log(JSON.stringify({
    two: _sdPalSearchCount(list, _sdPalQueryWords('veri')),
    none: _sdPalSearchCount(list, _sdPalQueryWords('harita')),
    empty: _sdPalSearchCount(list, []),
    gone: _sdPalSearchCount(null, ['veri']),
    asked: asked
}));
JS
	);
	if ($res === null) {
		return;
	}
	pg_assert_same(2, $res['two']);
	pg_assert_same(0, $res['none']);
	pg_assert_same(0, $res['empty'], 'nothing typed counts nothing');
	pg_assert_same(0, $res['gone'], 'a list the design does not have');
	pg_assert_same('.sd-drag-item:not(.sd-recent-item)', $res['asked'], 'Recently used and Favourites repeat rows and are left out');
}

function test_designer_palette_search_line()
{
	$res = _pps_node(array('_sdPalSearchLineHTML'), <<<'JS'
console.log(JSON.stringify({
    one: _sdPalSearchLineHTML(1, [{ which: 'system', label: 'System', n: 1 }]),
    two: _sdPalSearchLineHTML(0, [{ which: 'blocks', label: 'Blocks', n: 4 }, { which: 'shared', label: 'A<b', n: 1 }]),
    alone: _sdPalSearchLineHTML(3, []),
    nowhere: _sdPalSearchLineHTML(0, [])
}));
JS
	);
	if ($res === null) {
		return;
	}
	pg_assert_contains('data-pal-go="system">System: 1 result</button>', $res['one']);
	pg_assert_same(false, strpos($res['one'], 'No results in this list.'), 'the list has a result of its own');
	pg_assert_contains('No results in this list.', $res['two']);
	pg_assert_contains('data-pal-go="blocks">Blocks: 4 results</button>', $res['two']);
	pg_assert_contains('A&lt;b: 1 result', $res['two']);
	pg_assert_same('', $res['alone'], 'nothing to say');
	pg_assert_same(false, strpos($res['nowhere'], '<button'), 'no other list to open');
}

function test_designer_palette_search_is_in_every_list()
{
	$js = _pps_js();
	foreach (array('sd-search', 'sd-blocks-search', 'sd-shared-search', 'sd-system-search') as $id) {
		pg_assert_contains('<input type="text" id="' . $id . '"', $js, $id . ' box');
		pg_assert_contains('id="' . $id . '-clear"', $js, $id . ' clear button');
	}
	pg_assert_contains("_sdPalSearchDrawn('shared');", $js, 'a redrawn Shared list keeps its search');
	pg_assert_contains("_sdPalSearchDrawn('system');", $js, 'a redrawn System list keeps its search');
	pg_assert_contains("var on = (act === 'none' || el.style.display === 'none') ? false", $js, 'Select all leaves out what the search hides');
	pg_assert_contains("tab.style.display !== 'none'", _pps_fn('_sdPalSearchOpens'), 'a tab hidden in content mode is not named');
}

function test_designer_notice_renews_its_copy()
{
	$res = _pps_node(array('sdToast', '_sdToastShown'), <<<'JS'
var made = 0, renewed = 0;
var stack = { children: [] };
var document = { getElementById: function () { return stack; } };
var pgUI = { toast: { find: function (el) { return { show: function () { renewed++; } }; } } };
var window = { pgUI: pgUI, pgToast: { make: function (o) {
    made++;
    var el = { key: o.variant + '\n' + o.html, on: true,
        getAttribute: function () { return this.key; }, classList: { contains: function () { return el.on; } } };
    stack.children.push(el);
    return { element: el };
} } };
var first = sdToast('Bound', 'warning');
var again = sdToast('Bound', 'warning');
var out = { same: first === again, made: made, renewed: renewed };
sdToast('Other', 'warning'); sdToast('Bound', 'info');
out.others = made;
first.on = false;
sdToast('Bound', 'warning');
out.leaving = made;
sdToast('Note', 'info', 9000, true); sdToast('Note', 'info', 9000, true);
out.apart = made;
console.log(JSON.stringify(out));
JS
	);
	if ($res === null) {
		return;
	}
	pg_assert_same(true, $res['same'], 'the copy on screen is handed back');
	pg_assert_same(1, $res['made'], 'no second copy');
	pg_assert_same(1, $res['renewed'], 'its time starts again');
	pg_assert_same(3, $res['others'], 'another text or kind is a notice of its own');
	pg_assert_same(4, $res['leaving'], 'a copy on its way out is not renewed');
	pg_assert_same(6, $res['apart'], 'two notes with the same words stay two');
}

// The question that deletes a widget calls it one thing throughout, the word
// of the Options panel ("Sistem Widget"); "bileşen" is a component.
function test_designer_delete_question_names_the_widget_with_one_word()
{
	$dir = dirname(__DIR__) . '/pinegrap/includes/local/tr/';
	$tr = json_decode((string) file_get_contents($dir . 'd.json'), true) + json_decode((string) file_get_contents($dir . 't.json'), true);
	foreach (array(
		'Delete the widget', 'Delete the widget?', 'Delete the widget…',
		'This part cannot be deleted on its own: the widget draws in it. Delete the whole widget "{var}" from this page?',
		'To delete the widget, select only its outer, green box and press Delete.',
		'The widget is deleted from a page that shows it, by its outer, green box.',
	) as $key) {
		pg_assert_true(isset($tr[$key]), $key);
		pg_assert_true(stripos($tr[$key], 'widget') !== false, 'says widget: ' . $tr[$key]);
		pg_assert_true(mb_stripos($tr[$key], 'bileşen') === false, 'one word: ' . $tr[$key]);
	}
}
