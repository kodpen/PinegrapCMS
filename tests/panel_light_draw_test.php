<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The light drawing: the panel head's probe (pg_light_draw_script() in
 * includes/fn/output.php) puts pg-light-draw on <html> when the browser
 * draws in software (no WebGL context, or a SwiftShader, llvmpipe or Basic
 * Render renderer) or asks for less transparency, keeps the probe's answer
 * for the browser session, and the panel's sheets then draw no
 * backdrop-filter and no blurred layer. The probe runs under Node against a
 * fake document, canvas, sessionStorage and matchMedia.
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

function panel_light_draw_test_source($path)
{
	return (string) pg_test_read_source(dirname(__DIR__) . '/pinegrap/' . $path);
}

// The probe's JavaScript, read off the heredoc of pg_light_draw_script().
function panel_light_draw_test_script()
{
	$source = panel_light_draw_test_source('includes/fn/output.php');

	if (preg_match("/<<<'PGLIGHTDRAW'\n<script>\n(.*?)\n<\/script>\nPGLIGHTDRAW;/s", $source, $m) !== 1) {
		return '';
	}

	return $m[1];
}

// The scenarios' JSON; null without Node, array('error' => output) when the
// script fails.
function panel_light_draw_test_run()
{
	static $result = false;

	if ($result !== false) {
		return $result;
	}

	if (!function_exists('exec')) {
		return $result = null;
	}

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return $result = null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pglightdraw');

	if ($file === false) {
		return $result = null;
	}

	file_put_contents($file, 'var PROBE = ' . json_encode(panel_light_draw_test_script()) . ";\n" . panel_light_draw_test_harness());
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);
	$text = implode("\n", $out);
	$json = json_decode($text, true);

	return $result = ($code === 0 && is_array($json)) ? $json : array('error' => $text);
}

function panel_light_draw_test_harness()
{
	return <<<'JS'
// One page load: gl is the WebGL answer (null for none, a renderer name, or
// 'throw'), store the session's storage (null for one that throws), less
// whether less transparency is asked for.
function load(gl, store, less) {
    var list = [];
    var probes = 0;
    var lost = 0;
    var mq = { matches: !!less, listeners: [], addEventListener: function (t, f) { this.listeners.push(f); } };
    var document = {
        documentElement: { classList: {
            add: function (c) { if (list.indexOf(c) === -1) { list.push(c); } },
            remove: function (c) { list = list.filter(function (x) { return x !== c; }); }
        } },
        createElement: function () {
            return { getContext: function (kind) {
                if (kind !== 'webgl') { return null; }
                probes++;
                if (gl === 'throw') { throw new Error('no'); }
                if (gl === null) { return null; }
                return {
                    RENDERER: 7937,
                    getExtension: function (n) {
                        if (n === 'WEBGL_debug_renderer_info') { return { UNMASKED_RENDERER_WEBGL: 37446 }; }
                        if (n === 'WEBGL_lose_context') { return { loseContext: function () { lost++; } }; }
                        return null;
                    },
                    getParameter: function (p) { return p === 37446 ? gl : 'WebKit WebGL'; }
                };
            } };
        }
    };
    var window = {
        matchMedia: function (q) { return q === '(prefers-reduced-transparency: reduce)' ? mq : { matches: false }; },
        sessionStorage: store === null ? {
            getItem: function () { throw new Error('denied'); },
            setItem: function () { throw new Error('denied'); }
        } : {
            getItem: function (k) { return Object.prototype.hasOwnProperty.call(store, k) ? store[k] : null; },
            setItem: function (k, v) { store[k] = String(v); }
        }
    };
    new Function('document', 'window', PROBE)(document, window);
    return {
        light: list.indexOf('pg-light-draw') !== -1,
        probes: probes,
        lost: lost,
        change: function (m) { mq.matches = m; mq.listeners.forEach(function (f) { f(); }); return list.indexOf('pg-light-draw') !== -1; }
    };
}
var r = {};
r.noGl = load(null, {}, false).light;
r.swift = load('ANGLE (Google, Vulkan 1.3.0 (SwiftShader Device (Subzero)), SwiftShader driver)', {}, false).light;
r.llvm = load('llvmpipe (LLVM 15.0.7, 256 bits)', {}, false).light;
r.basic = load('ANGLE (Microsoft, Microsoft Basic Render Driver Direct3D11 vs_5_0 ps_5_0)', {}, false).light;
var gpu = load('ANGLE (NVIDIA, NVIDIA GeForce RTX 3060 Direct3D11 vs_5_0 ps_5_0)', {}, false);
r.gpu = gpu.light;
r.gpuLost = gpu.lost;
r.thrown = load('throw', {}, false).light;
var session = {};
var first = load(null, session, false);
var second = load('NVIDIA', session, false);
r.kept = [first.light, first.probes, second.light, second.probes, session['pinegrap light draw']];
var gpuSession = {};
load('NVIDIA', gpuSession, false);
r.keptGpu = gpuSession['pinegrap light draw'];
r.noStorage = load(null, null, false).light;
var less = load('NVIDIA', {}, true);
r.less = less.light;
r.lessOff = less.change(false);
var soft = load(null, {}, true);
r.softStays = soft.change(false);
process.stdout.write(JSON.stringify(r));
JS;
}

function test_panel_light_draw_probe()
{
	$r = panel_light_draw_test_run();

	if ($r === null) {
		pg_assert_true(true, 'node is not installed');
		return;
	}

	pg_assert_true(!isset($r['error']), 'harness ran: ' . (isset($r['error']) ? $r['error'] : ''));
	pg_assert_same(true, $r['noGl'], 'no WebGL context: light drawing');
	pg_assert_same(true, $r['swift'], 'SwiftShader: light drawing');
	pg_assert_same(true, $r['llvm'], 'llvmpipe: light drawing');
	pg_assert_same(true, $r['basic'], 'Microsoft Basic Render Driver: light drawing');
	pg_assert_same(false, $r['gpu'], 'a graphics card: the full drawing');
	pg_assert_same(1, $r['gpuLost'], 'the probe releases its context');
	pg_assert_same(false, $r['thrown'], 'a probe that throws counts as a graphics card');
	pg_assert_same(array(true, 1, true, 0, '1'), $r['kept'], 'the answer is kept for the browser session; the probe runs once');
	pg_assert_same('0', $r['keptGpu'], 'a graphics card is kept too');
	pg_assert_same(true, $r['noStorage'], 'storage that throws still probes');
	pg_assert_same(true, $r['less'], 'less transparency asked: light drawing');
	pg_assert_same(false, $r['lessOff'], 'followed when the person changes it back');
	pg_assert_same(true, $r['softStays'], 'software drawing stays light whatever the setting');
}

function test_panel_light_draw_in_head_before_stylesheets()
{
	$source = panel_light_draw_test_source('includes/fn/output.php');
	$start = strpos($source, 'function output_control_panel_header_includes(');
	pg_assert_true($start !== false, 'the panel head exists');
	$end = strpos($source, "\nfunction ", $start + 10);
	$head = substr($source, $start, ($end === false) ? strlen($source) : $end - $start);
	$probe = strpos($head, 'pg_light_draw_script()');
	$sheet = strpos($head, 'rel="stylesheet"');
	pg_assert_true($probe !== false && $sheet !== false && $probe < $sheet, 'the probe runs before the first stylesheet');
	$script = panel_light_draw_test_script();
	pg_assert_true($script !== '', 'the probe script is found');
	pg_assert_true(preg_match('/\b(let|const)\b|=>/', $script) === 0, 'the probe is ES5');
}

function test_panel_light_draw_css()
{
	$css = panel_light_draw_test_source('assets/css/backend.src.css');
	$start = strpos($css, 'The light drawing');
	pg_assert_true($start !== false, 'the light drawing section exists');
	$block = substr($css, $start);
	pg_assert_true(preg_match('/html\.pg-light-draw \*,\s*html\.pg-light-draw \*::before,\s*html\.pg-light-draw \*::after,\s*html\.pg-light-draw \*::backdrop \{[^}]*-webkit-backdrop-filter: none !important;\s*backdrop-filter: none !important;/s', $block) === 1, 'no backdrop-filter anywhere');
	pg_assert_true(preg_match('/--pg-surface-float: var\(--pg-surface-1\);/', $block) === 1, 'floating surfaces turn opaque');
	pg_assert_true(preg_match('/\.menu\.backdrop,[^{]*\.popover\.backdrop \{\s*--bs-bg-opacity: 1 !important;/s', $block) === 1, 'the acrylic menus and popovers take their plain surface');
	foreach (array('.pg-health-layer-glow', '.pg-health-layer-bloom', '.pg-health-flow-glow', '.pg-health-flow-bloom') as $layer) {
		pg_assert_true(strpos($block, 'html.pg-light-draw ' . $layer) !== false, $layer . ' is not drawn');
	}
	pg_assert_true(strpos($block, 'display: none !important') !== false, 'the blurred layers are hidden');
	pg_assert_true(preg_match('/html\.pg-light-draw[^{]*\{[^}]*animation[^}]*\}/s', $block) === 0, 'endless animations stay');

	$dash = panel_light_draw_test_source('assets/css/pg_dash.src.css');
	pg_assert_true(preg_match('/html\.pg-light-draw \[data-widget-theme="glass"\] \.pg-dash-card,[^{]*\{\s*background: color-mix\(in srgb, var\(--pg-surface-1\) 90%, transparent\);/s', $dash) === 1, 'Glass light: its tint at a higher opacity');
	pg_assert_true(preg_match('/html\.pg-light-draw\[data-bs-theme="dark"\] \[data-widget-theme="glass"\] \.pg-dash-card,[^{]*\{[^}]*var\(--pg-surface-1\) 84%, transparent\)/s', $dash) === 1, 'Glass dark: an opaque base under its tint');
}
