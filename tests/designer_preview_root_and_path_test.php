<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the markup behind the Studio's Preview
 * (assets/js/style_designer.src.js, run in Node; skipped where Node cannot
 * run): a shared component whose tree starts with a root node is drawn as
 * its children, as _render_tree_node() draws it on the page, with the
 * markers of the system widgets inside it; what the code view prints is what
 * it printed; {path} and {software_directory} are filled in the finished
 * document, as the page fills them last.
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

// The named functions of the editor, each to the next declaration at its
// indent.
function _preview_root_js($names)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$cut = '';
	foreach ($names as $name) {
		$from = strpos($source, "\n    function " . $name . '(');
		pg_assert_true($from !== false, $name . '() is in the editor');
		if ($from === false) {
			return '';
		}
		$to = strpos($source, "\n    function ", $from + 10);
		$cut .= substr($source, $from, ($to === false ? strlen($source) : $to) - $from) . "\n";
	}
	return $cut;
}

// The JSON answer of a script run in Node, null without Node.
function _preview_root_node($script)
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);
	if ($code !== 0) {
		return null;
	}
	$file = tempnam(sys_get_temp_dir(), 'pgpvr');
	file_put_contents($file, $script);
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);
	pg_assert_same(0, $code, 'the Node script runs: ' . implode("\n", array_slice($out, 0, 8)));
	return json_decode(implode("\n", $out), true);
}

function _preview_root_block($tag, $children = array(), $text = '')
{
	return array('type' => 'semantic', 'props' => array('tag' => $tag, 'cssClass' => '', 'text' => $text), 'children' => $children);
}

function _preview_root_ref($id)
{
	return array('type' => 'shared_ref', 'props' => array('sharedId' => $id), 'children' => array());
}

function _preview_root_wrap($children)
{
	return array('type' => 'root', 'props' => array(), 'children' => $children);
}

// $script run with `draw(tree, markers, sink)` over the editor's emitter and
// these components: 1 starts with a root, 2 holds a system widget, 3 a
// component with a root in a component with a root, 4 a loop, 5 starts with
// its element, 9 the system widget. 7 is not in the cache.
function _preview_root_draw($script)
{
	$cache = array(
		1 => array('name' => 'Frame', 'tree' => _preview_root_wrap(array(_preview_root_block('header', array(), 'Top'), _preview_root_block('nav', array(), 'Menu')))),
		2 => array('name' => 'Shop', 'tree' => _preview_root_wrap(array(_preview_root_block('section', array(_preview_root_ref(9)))))),
		3 => array('name' => 'Outer', 'tree' => _preview_root_wrap(array(_preview_root_block('main', array(_preview_root_ref(1)))))),
		4 => array('name' => 'Loop', 'tree' => _preview_root_wrap(array(_preview_root_block('aside', array(), 'Once'), _preview_root_ref(4)))),
		5 => array('name' => 'Footer', 'tree' => _preview_root_block('footer', array(), 'End')),
		9 => array('name' => 'Catalog', 'system_region_config' => '{"type":"catalog"}', 'tree' => _preview_root_wrap(array(
			_preview_root_block('h2', array(), 'Products'),
			array('type' => 'loop_area', 'props' => array(), 'children' => array(_preview_root_block('p', array(), 'Card'))),
		))),
	);
	return _preview_root_node(
		"function esc(s) { return String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/\"/g, '&quot;'); }\n"
		. "function _sdUniqueClasses(s) { return String(s).split(/\\s+/).filter(Boolean).join(' '); }\n"
		. "function getNodeExtraClasses() { return ''; } function getNodeExtraStyle() { return ''; }\n"
		. "function _sdNodeExtraAttrs() { return ''; } function _sdNodeStyle() { return ''; } function _sdMailInline() { return ''; }\n"
		. "function _sdIsSentence() { return false; } function _sdCodeBoundProps(n) { return n.props; }\n"
		. "function _sdListIsSourced() { return false; } function _sdPlaceDraw(n, tree, draw) { return draw(tree); }\n"
		. "var _sdPicMarkers = false, _sdPicShared = 0, _sdRecEdit = { emit: false }, _sdSharedOpen = {}, _sdPreviewWidgetMarkers = false, COMPONENTS = {}, CONTENT = {};\n"
		. 'var _sharedCache = ' . json_encode($cache) . ";\n"
		. _preview_root_js(array('_sdEmitNode', '_sdIsPhrasing', '_sdInlineJoins', '_sdEmitKidsRuns', '_sdEmitPlaceKids', '_sdOwnTextFirst'))
		. "function ref(id) { return { type: 'shared_ref', props: { sharedId: id }, children: [] }; }\n"
		. "function draw(tree, markers, sink) { _sdPreviewWidgetMarkers = !!markers; try { return _sdEmitNode(tree, 0, 0, sink); } finally { _sdPreviewWidgetMarkers = false; } }\n"
		. "function flat(html) { return html.replace(/\\s+/g, ''); }\n"
		. $script
	);
}

// -- a component that starts with a root node (#22062) --------------------------

function test_preview_draws_a_component_that_starts_with_a_root()
{
	$got = _preview_root_draw(<<<'JS'
console.log(JSON.stringify({
    frame: flat(draw(ref(1), true)),
    plain: flat(draw(ref(5), true)),
    nested: flat(draw(ref(3), true)),
    twice: flat(draw({ type: 'semantic', props: { tag: 'div', cssClass: '' }, children: [ref(1), ref(1)] }, true)),
    missing: draw(ref(7), true),
    loop: flat(draw(ref(4), true)),
    open: Object.keys(_sdSharedOpen).length
}));
JS
	);
	if ($got === null) {
		return;
	}
	$frame = '<header>Top</header><nav>Menu</nav>';
	pg_assert_same($frame, $got['frame'], 'the children stand without a wrapper');
	pg_assert_same('<footer>End</footer>', $got['plain'], 'a component that starts with its element is as before');
	pg_assert_same('<main>' . $frame . '</main>', $got['nested'], 'a root inside a root');
	pg_assert_same('<div>' . $frame . $frame . '</div>', $got['twice'], 'both places are drawn');
	pg_assert_same('', $got['missing'], 'a component that is gone draws nothing');
	pg_assert_same('<aside>Once</aside>', $got['loop'], 'a component inside itself stops at the open one');
	pg_assert_same(0, $got['open'], 'no component is left open');
}

// The page draws the same trees the same way.
function test_preview_root_is_the_pages()
{
	$html = _render_tree_node(_preview_root_wrap(array(_preview_root_block('header', array(), 'Top'), _preview_root_block('nav', array(), 'Menu'))), 0, 0);
	pg_assert_same('<header>Top</header><nav>Menu</nav>', preg_replace('/\s+/', '', $html));
}

// The server is asked for the widgets that stand in the markup, so one
// inside such a component needs its marker. Without markers (the SEO check,
// Compare, the style guide) a widget's own tree, which holds sample texts,
// stays out.
function test_preview_marks_the_widget_inside_such_a_component()
{
	$got = _preview_root_draw("console.log(JSON.stringify([flat(draw(ref(2), true)), flat(draw(ref(2), false)), draw(ref(9), false)]));");
	if ($got === null) {
		return;
	}
	pg_assert_same('<section><!--pg-sw-preview:9--></section>', $got[0]);
	pg_assert_same('<section></section>', $got[1]);
	pg_assert_same('', $got[2]);
}

// The code view asks with sink.full: its text and its ranges, letter for
// letter as they were.
function test_preview_root_leaves_the_code_view()
{
	$got = _preview_root_draw(<<<'JS'
var out = [3, 2].map(function (id) {
    var sink = { ranges: [], scope: 0, full: true };
    var text = draw(ref(id), false, sink);
    return { text: text, parts: sink.ranges.map(function (r) { return r.node.type + ' ' + r.sid + ' ' + r.from + '-' + r.to; }) };
});
console.log(JSON.stringify(out));
JS
	);
	if ($got === null) {
		return;
	}
	pg_assert_same("<main>\n    <header>\n        Top\n    </header>\n    <nav>\n        Menu\n    </nav>\n</main>\n", $got[0]['text']);
	pg_assert_same(array(
		'shared_ref 0 0-88', 'root 3 0-88', 'semantic 3 0-88', 'shared_ref 3 7-80', 'root 1 7-80', 'semantic 1 7-46', 'semantic 1 46-80',
	), $got[0]['parts']);
	pg_assert_same("<section>\n    <h2>\n        Products\n    </h2>\n    <!-- loop -->\n        <p>\n            Card\n        </p>\n    <!-- /loop -->\n</section>\n", $got[1]['text']);
	pg_assert_same(array(
		'shared_ref 0 0-136', 'root 2 0-136', 'semantic 2 0-136', 'shared_ref 2 10-125', 'root 9 10-125', 'semantic 9 10-46', 'loop_area 9 46-125', 'semantic 9 64-106',
	), $got[1]['parts']);
}

// -- the placeholders of an address (#22063) ------------------------------------

// The finished document of the Preview for $raw, with the site in $base.
function _preview_path_doc($raw, $css, $js, $base = '/', $widgets = array())
{
	return _preview_root_node(
		'var window = { OUTPUT_PATH: ' . json_encode($base) . ' }, location = { protocol: "https:", host: "example.test" }, software_directory = "pinegrap";'
		. 'var canvasDarkTheme = false;'
		. 'var _SD_OFFCANVAS_RESP = { pattern: /(?!)/, css: "" };'
		. 'var _SD_OVERLINE = { pattern: /(?!)/, css: "" };'
		. 'function esc(s) { return String(s).replace(/&/g, "&amp;").replace(/"/g, "&quot;").replace(/</g, "&lt;"); }'
		. 'function _sdT(s) { return s; } function _sdSetLookAttr(h) { return h; } function _sdThemeWornLook() { return ""; }'
		. 'function _sdMetaTagsEffective() { return [{ name: "og:image", content: "{path}share.jpg" }]; } function _sdMetaTagAttr() { return "property"; }'
		. 'function _readAssetsFromFields() { return { cssFiles: ' . json_encode($css) . ', jsFiles: ' . json_encode($js) . ', gfFonts: [] }; }'
		. 'function _sdAssetsInPlay(list) { return list; }'
		. 'function _sdFrameworkInfo() { return { css: "", js: "" }; } function _sdThemeHeadHtml() { return ""; } function _sdThemes() { return null; }'
		. 'function _sdThemeInUse() { return null; } function _sdIconsUrl() { return "https://cdn.test/icons.css"; }'
		. 'function _sdDocRtl() { return false; } function _sdDirSheet(h) { return h; } function _sdRtlSheet() { return ""; }'
		. 'function _sdIsBootstrapCssHref() { return false; } function _sdPageScriptFiles() { return []; }'
		. 'function _sdPreviewHarness() { return "<script>/* harness {path} */<\/script>"; } function _sdPreviewPlayHarness() { return ""; }'
		. 'function _sdPreviewPageNames() { return ""; }'
		. _preview_root_js(array('_sdPathFill', '_sdSitePath', '_sdInsertBeforeBodyEnd', '_sdPreviewDocHtml'))
		. 'console.log(JSON.stringify(_sdPreviewDocHtml(' . json_encode((object) $widgets) . ', ' . json_encode($raw) . ')));'
	);
}

function _preview_path_row($type, $content, $more = array())
{
	return array_merge(array('type' => $type, 'name' => 'row', 'content' => $content), $more);
}

function test_preview_fills_the_addresses_of_the_rows()
{
	$css = array(
		_preview_path_row('external-css', '{path}{software_directory}/livesite.src.css'),
		_preview_path_row('css', '.hero { background: url({path}bg.jpg) }'),
		_preview_path_row('css', '.user { background: url({PATH}user.jpg) }', array('meta' => 'user-styles')),
	);
	$js = array(
		_preview_path_row('external-js', '{path}scripts.js'),
		_preview_path_row('js', 'var at = "{path}{software_directory}/x";'),
		_preview_path_row('js', 'import "{path}m.js";', array('module' => true)),
		_preview_path_row('json', '{"file":"{path}data.json"}'),
	);
	$doc = _preview_path_doc('<html><head><meta charset="utf-8"><meta_tags></meta_tags><stylesheet></stylesheet></head><body><p>x</p></body></html>', $css, $js);
	if ($doc === null) {
		return;
	}
	pg_assert_contains('<link rel="stylesheet" href="/pinegrap/livesite.src.css">', $doc);
	pg_assert_contains('url(/bg.jpg)', $doc);
	pg_assert_contains('url(/user.jpg)', $doc);
	pg_assert_contains('src="/scripts.js"', $doc);
	pg_assert_contains('var at = "/pinegrap/x";', $doc);
	pg_assert_contains('import "/m.js";', $doc);
	pg_assert_contains('{"file":"/data.json"}', $doc);
	pg_assert_contains('content="/share.jpg"', $doc);
	pg_assert_same(1, substr_count(strtolower($doc), '{path}'), 'only the Preview\'s own script keeps its braces');
}

// A picture, a link and a background in the markup, the server's drawing of
// a widget among them: filled, then given the site's host as any other
// address of the site.
function test_preview_fills_the_addresses_of_the_markup()
{
	$raw = '<html><head><meta charset="utf-8"><stylesheet></stylesheet></head><body>'
		. '<img src="{path}cover22.jpg"><a href="{path}about">About</a><i style="background:url({path}i.png)"></i>'
		. '<b>{ kept } {paths}</b><!--pg-sw-preview:9--></body></html>';
	foreach (array('/' => 'https://example.test/', '/shop/' => 'https://example.test/shop/') as $base => $site) {
		$doc = _preview_path_doc($raw, array(), array(), $base, array('9' => '<img src="{path}product.jpg">'));
		if ($doc === null) {
			return;
		}
		pg_assert_contains('<img src="' . $site . 'cover22.jpg">', $doc);
		pg_assert_contains('<a href="' . $site . 'about">', $doc);
		pg_assert_contains('url(' . $site . 'i.png)', $doc);
		pg_assert_contains('<img src="' . $site . 'product.jpg">', $doc);
		pg_assert_contains('<b>{ kept } {paths}</b>', $doc);
	}
}
