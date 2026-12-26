<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the place of the design's theme file among the stylesheets of
 * the visual editor's canvas: the page prints it after everything the design
 * loads (User Styles included), so a rule both set is decided by the theme.
 * The canvas adds its stylesheets as the design opens and again whenever its
 * assets change; each of them goes ahead of the theme's link.
 *
 * The functions are cut out of assets/js/style_designer.src.js and run under
 * Node over a small stand-in for the canvas head; on a machine without Node
 * those tests are skipped.
 *
 * Run: php tools/test.php designer_canvas_theme_order
 *
 * @package     Pinegrap
 * @author      Kodpen
 * @link        https://www.kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');

function _test_theme_order_js()
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
}

function _test_theme_order_cut($js, $name)
{
	$from = strpos($js, '    function ' . $name . '(');
	$to = $from === false ? false : strpos($js, "\n    }\n", $from);
	pg_assert_true($to !== false, 'the editor has ' . $name . '()');
	return $to === false ? '' : substr($js, $from, $to - $from) . "\n    }\n";
}

function test_designer_canvas_sheets_go_ahead_of_the_theme_file()
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);
	if ($code !== 0) {
		return;
	}

	$js = _test_theme_order_js();
	$script = <<<'JS'
var kids = [];
var head = {
    insertBefore: function (el, ref) {
        if (kids.indexOf(el) !== -1) kids.splice(kids.indexOf(el), 1);
        el.parentNode = head;
        if (ref) kids.splice(kids.indexOf(ref), 0, el); else kids.push(el);
        return el;
    },
    appendChild: function (el) { return head.insertBefore(el, null); },
    removeChild: function (el) { kids.splice(kids.indexOf(el), 1); el.parentNode = null; }
};
function make(id) { return { id: id, getAttribute: function (n) { return this[n]; } }; }
var canvasDoc = {
    head: head,
    getElementById: function (id) { return kids.filter(function (k) { return k.id === id; })[0] || null; },
    querySelectorAll: function (sel) {
        var prefix = /\^="([^"]+)"/.exec(sel)[1];
        return kids.filter(function (k) { return k.id.indexOf(prefix) === 0; });
    },
    createElement: function () { return make(''); }
};
var ids = function () { return kids.map(function (k) { return k.id; }).join(' '); };
var out = [];

JS;
	$script .= _test_theme_order_cut($js, '_sdCanvasSheetAdd') . _test_theme_order_cut($js, '_sdSyncCanvasLinks') . <<<'JS'

// Without a theme file the sheets go to the end.
_sdSyncCanvasLinks('x', ['a.css']);
out.push(ids());
// The design opens: the theme's link is there before the design's sheets.
var theme = head.appendChild(make('sd-custom-theme'));
_sdSyncCanvasLinks('x', ['a.css', 'b.css']);
_sdCanvasSheetAdd(make('pg-user-styles'));
out.push(ids());
// The assets change: a link goes, others come.
_sdSyncCanvasLinks('x', ['c.css', 'd.css', 'e.css']);
out.push(ids());
out.push(kids[kids.length - 1] === theme);
process.stdout.write(JSON.stringify(out));
JS;

	$file = tempnam(sys_get_temp_dir(), 'pgto');
	file_put_contents($file, $script);
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);
	pg_assert_same(0, $code, 'the Node script runs: ' . implode("\n", array_slice($out, 0, 5)));

	pg_assert_same(array(
		'x0',
		'x0 x1 pg-user-styles sd-custom-theme',
		'pg-user-styles x0 x1 x2 sd-custom-theme',
		true,
	), json_decode(implode("\n", $out), true), 'the theme file stays last');
}

// No stylesheet of the design is put at the very end of the head past the
// helper, and the User Styles do not hop over the theme's link.
function test_designer_canvas_sheets_all_use_the_helper()
{
	$js = _test_theme_order_js();
	preg_match_all('/canvasDoc\.head\.appendChild\((lnk|link|pgStyle|usEl)\)/', $js, $found);
	pg_assert_same(array(), $found[0], 'none is appended after the theme file');
	pg_assert_contains("_after.id === 'sd-custom-theme'", $js, 'the User Styles are last when only the theme file follows them');
}

// The HTML tab lists the head in the page's order: the theme file after the
// design's own style blocks.
function test_designer_code_view_lists_the_theme_file_last()
{
	$rows = _test_theme_order_cut(_test_theme_order_js(), '_sdPageFrameRows');
	$theme = strpos($rows, 'themeFile.url');
	pg_assert_true($theme !== false, 'the theme file has its row');
	pg_assert_true($theme > strpos($rows, "'pg-page-css'") && $theme > strpos($rows, "'pg-user-styles'"), 'after both style blocks');
	pg_assert_same(false, strpos(substr($rows, $theme), 'head.push('), 'and nothing of the head after it');
}
