<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The page editing box over a site page where the browser refuses storage:
 * the box's own script (get_page.php) runs under Node against a fake
 * document and sessionStorage. Reading window.sessionStorage itself throws
 * where storage is blocked, and a full one throws on writing; the arrow then
 * folds and opens the box for the open page, and the box still takes the
 * page's dark colours.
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

// The box's script, from its first statement to its closing tag.
function site_button_box_storage_test_script()
{
	$source = (string) pg_test_read_source(dirname(__DIR__) . '/pinegrap/get_page.php');
	$start = strpos($source, 'var button_container = document.querySelector("#software_pinegrap_button_container");');
	$end = ($start === false) ? false : strpos($source, '</script>', $start);

	return ($end === false) ? '' : substr($source, $start, $end - $start);
}

function site_button_box_storage_test_harness()
{
	return <<<'JS'
var vm = require('vm');

// mode: 'ok' keeps values, 'blocked' throws on window.sessionStorage itself,
// 'full' reads but refuses every write.
function report(mode, kept) {
    var store = kept ? { toggle_control_buttons: kept } : {}, errors = [];

    function node() {
        var classes = {}, own = {};
        return {
            classList: {
                toggle: function (c, on) { classes[c] = !!on; },
                contains: function (c) { return !!classes[c]; }
            },
            getAttribute: function (n) { return (n in own) ? own[n] : null; },
            setAttribute: function (n, v) { own[n] = v; },
            addEventListener: function () {}
        };
    }

    var box = node(), arrow = node(), html = node();
    html.setAttribute('data-bs-theme', 'dark');

    function run(fn) { try { fn(); } catch (e) { errors.push(String(e.message || e)); } }

    var world = vm.createContext({
        document: {
            documentElement: html,
            body: node(),
            querySelector: function (s) {
                return { '#software_pinegrap_button_container': box, '#softwareminimizebuttons': arrow }[s] || null;
            },
            addEventListener: function () {}
        },
        matchMedia: function () { return { matches: false, addEventListener: function () {} }; },
        getComputedStyle: function () { return { colorScheme: 'normal' }; }
    });
    world.window = world;
    Object.defineProperty(world, 'sessionStorage', {
        get: function () {
            if (mode === 'blocked') { throw new Error('SecurityError'); }
            return {
                getItem: function (k) { return (k in store) ? store[k] : null; },
                setItem: function (k, v) { if (mode === 'full') { throw new Error('QuotaExceededError'); } store[k] = String(v); }
            };
        }
    });

    function state() {
        return (box.classList.contains('collapsed') ? 'folded' : 'open') + ' ' + arrow.getAttribute('aria-expanded');
    }
    function press() { run(function () { arrow.onclick(); }); return state(); }

    run(function () { vm.runInContext(SCRIPT, world); });

    return {
        start: state(),
        dark: box.classList.contains('pg_seo_tb_dark'),
        presses: [press(), press(), press()],
        kept: store.toggle_control_buttons || null,
        errors: errors
    };
}

process.stdout.write(JSON.stringify({
    blocked: report('blocked'),
    full: report('full'),
    fullKept: report('full', 'hide'),
    ok: report('ok'),
    okKept: report('ok', 'hide')
}));
JS;
}

// The scenarios' answers; null without Node.
function site_button_box_storage_test_run()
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
	$file = ($code === 0) ? @tempnam(sys_get_temp_dir(), 'pgbox') : false;

	if ($file === false) {
		return $result = null;
	}

	file_put_contents($file, 'var SCRIPT = ' . json_encode(site_button_box_storage_test_script()) . ";\n"
		. site_button_box_storage_test_harness());

	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	$answer = json_decode(implode("\n", $out), true);

	return $result = is_array($answer) ? $answer : array('error' => implode("\n", $out));
}

// $start is "open true" or "folded false": the box, then aria-expanded.
function site_button_box_storage_test_check($name, $start, $kept)
{
	$run = site_button_box_storage_test_run();

	if ($run === null) {
		return;
	}

	pg_assert_true(isset($run[$name]), $name . ' ran: ' . ($run['error'] ?? ''));

	$other = ($start === 'open true') ? 'folded false' : 'open true';

	pg_assert_same(array(), $run[$name]['errors'], $name . ': no script fails');
	pg_assert_same($start, $run[$name]['start'], $name . ': the box as the page opens');
	pg_assert_true($run[$name]['dark'], $name . ': the box takes the dark colours of the page');
	pg_assert_same(array($other, $start, $other), $run[$name]['presses'], $name . ': each press of the arrow turns the box');
	pg_assert_same($kept, $run[$name]['kept'], $name . ': what the next page finds');
}

function test_site_button_box_script_is_found()
{
	pg_assert_true(strpos(site_button_box_storage_test_script(), 'function toggle_control_buttons') !== false, 'the script is read');
}

function test_site_button_box_works_without_storage()
{
	site_button_box_storage_test_check('blocked', 'open true', null);
}

// A full storage still gives the older choice; the arrow wins on this page.
function test_site_button_box_works_with_a_full_storage()
{
	site_button_box_storage_test_check('full', 'open true', null);
	site_button_box_storage_test_check('fullKept', 'folded false', 'hide');
}

function test_site_button_box_choice_is_kept_where_storage_works()
{
	site_button_box_storage_test_check('ok', 'open true', 'hide');
	site_button_box_storage_test_check('okKept', 'folded false', 'show');
}
