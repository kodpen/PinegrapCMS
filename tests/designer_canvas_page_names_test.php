<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the names of a published page the visual editor's canvas gives a
 * design's own scripts: software_$, the software's own jQuery.
 *
 * _sdCanvasPageNames() is cut out of assets/js/style_designer.src.js and run
 * under Node, then the files it answers are run in their order with a
 * stand-in for jQuery; on a machine without Node those tests are skipped.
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

// Runs $scenario and returns what it passed to out(); null without Node.
// page(rows) runs the rows of a canvas as its browser would: a jQuery file
// makes window.jQuery and window.$, a file of the software is read from the
// disk, any other row's content is its code. It answers the errors.
function _test_canvas_page_names($scenario)
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);
	if ($code !== 0) {
		return null;
	}
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$from = strpos($js, '    function _sdCanvasPageNames(rows, always) {');
	pg_assert_true($from !== false, 'the designer adds the names of the page');
	$to = strpos($js, "\n    }\n", $from) + 7;
	$stand = 'var ROOT = ' . json_encode(PG_FUNCTIONS_DIR . '/') . ', _SD_ASSET_STAMP = "7", FW = "https://cdn.test/bootstrap.js";' . <<<'JS'

function _sdFrameworkInfo() { return { js: FW }; }
var vm = require('vm'), fs = require('fs');
function out(v) { process.stdout.write(JSON.stringify(v)); }
function page(rows) {
    var w = vm.createContext({}), errors = [];
    w.window = w;
    w.jq = function (version) {
        var had = [w.$, w.jQuery], q = function (s) { return { on: function () { return version + ' ' + s; } }; };
        q.version = version;
        q.noConflict = function (deep) { w.$ = had[0]; if (deep) w.jQuery = had[1]; return q; };
        w.jQuery = w.$ = q;
    };
    rows.forEach(function (f) {
        var file = f.content.replace('{path}{software_directory}/', ROOT).replace(/\?v=.*$/, '');
        var code = f.content;
        if (/\/jquery\.min\.js$/.test(file)) code = 'jq("the software\'s")';
        else if (/\/jquery-ui\.min\.js$/.test(file)) code = 'jQuery.ui = true';
        else if (file.indexOf(ROOT) === 0) code = fs.readFileSync(file, 'utf8');
        if (file.indexOf(ROOT) === 0 && !fs.existsSync(file)) errors.push('missing ' + file);
        try { vm.runInContext(code, w); } catch (e) { errors.push(e.message); }
    });
    return { errors: errors, w: w };
}
function own(code) { return { type: 'js', name: 'own.js', content: code }; }
JS;
	$file = tempnam(sys_get_temp_dir(), 'pgpn');
	file_put_contents($file, $stand . "\n" . substr($js, $from, $to - $from) . "\n" . $scenario . "\n");
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);
	pg_assert_same(0, $code, 'the Node script runs: ' . implode("\n", array_slice($out, 0, 6)));
	return json_decode(implode("\n", $out), true);
}

// software_$ is the software's jQuery with jQuery UI; $ and jQuery stay the design's.
function test_designer_canvas_names_software_jquery_beside_the_design_s_own()
{
	$got = _test_canvas_page_names(<<<'JS'
var p = page(_sdCanvasPageNames([own('var before = typeof jQuery; jq("the design\'s")'),
    own('var a = software_$(".code").on(), ui = software_$.ui, b = $.version, c = jQuery.version, reached = 1;')]));
out([p.errors, p.w.before, p.w.a, p.w.ui, p.w.b, p.w.c, p.w.reached]);
JS
	);
	if ($got === null) return;
	pg_assert_same(array(array(), 'undefined', "the software's .code", true, "the design's", "the design's", 1), $got, 'both copies, each under its name');
}

// A name nobody gives still stops its script with its error.
function test_designer_canvas_names_an_unknown_name_still_fails()
{
	$got = _test_canvas_page_names(<<<'JS'
out(page(_sdCanvasPageNames([own('software_unknown(1);'), own('software.load({});')])).errors);
JS
	);
	if ($got === null) return;
	pg_assert_same(array('software_unknown is not defined', 'software is not defined'), $got, 'no error is swallowed');
}

// A design without a script of its own loads nothing more on the canvas.
function test_designer_canvas_names_only_for_a_design_with_scripts()
{
	$got = _test_canvas_page_names(<<<'JS'
var none = [{ type: 'external-js', meta: 'bootstrap-js', content: 'b.js' }, { type: 'external-js', meta: 'jquery-js', content: 'q.js' },
    { type: 'external-js', content: ' ' + FW }, { type: 'json', name: 'data', content: '{}' }, { type: 'js', name: 'empty', content: ' ' }];
out([_sdCanvasPageNames([]).length, _sdCanvasPageNames(none).length,
    _sdCanvasPageNames(none.concat([{ type: 'external-js', content: '{path}scripts.js' }])).map(function (f) { return f.content; })]);
JS
	);
	if ($got === null) return;
	pg_assert_same(0, $got[0], 'no rows, none added');
	pg_assert_same(5, $got[1], 'the framework, its jQuery and data are no scripts of the design');
	pg_assert_same(array('{path}{software_directory}/assets/lib/Jquery/jquery.min.js?v=7',
		'{path}{software_directory}/assets/lib/Jquery/ui/jquery-ui.min.js?v=7',
		'{path}{software_directory}/assets/js/pg_canvas_names.js?v=7'), array_slice($got[2], 0, 3), 'ahead of every row of the design');
	pg_assert_same('{path}scripts.js', end($got[2]), 'the design\'s rows follow');
}

// The canvas loads the name alone, by the line the page has, and the public file never.
function test_designer_canvas_names_are_the_page_s_line_and_nothing_else()
{
	$names = (string) @file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_canvas_names.js');
	$code = trim(preg_replace('#/\*.*?\*/#s', '', $names));
	pg_assert_same('var software_$ = jQuery.noConflict(true);', $code, 'one statement');
	$page = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/frontend.src.js');
	pg_assert_true(strpos($page, "\n" . $code) !== false, 'the page makes it the same way');
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	pg_assert_true(strpos($js, '_sdCanvasPageNames(_sdAssetsInPlay(assets.jsFiles))') !== false, 'applyAssetsToIframe() uses it');
	pg_assert_true(preg_match('#/frontend\.(src|min)\.js#', $js) === 0, 'the public file is not loaded on the canvas');
}
