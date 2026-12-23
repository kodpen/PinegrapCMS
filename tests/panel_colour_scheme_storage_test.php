<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The panel's colour scheme where the browser refuses storage: the head's
 * script (includes/fn/output.php) and the scheme code of backend.src.js run
 * under Node against a fake document, localStorage and matchMedia. Reading
 * window.localStorage itself throws when all cookies are blocked, and
 * document.cookie throws in a sandboxed frame; the page then follows the
 * system's scheme and the scheme buttons work for the open page.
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

// The head's scheme script, read off the panel head's markup.
function panel_colour_scheme_storage_test_head()
{
	$source = (string) pg_test_read_source(dirname(__DIR__) . '/pinegrap/includes/fn/output.php');
	$key = strpos($source, '"pinegrap backend color scheme"');

	if ($key === false) {
		return '';
	}

	$start = strrpos(substr($source, 0, $key), '(function() {');
	$end = strpos($source, '</script>', $key);

	return (($start === false) || ($end === false)) ? '' : substr($source, $start, $end - $start);
}

// The scheme code of backend.src.js, its global functions included.
function panel_colour_scheme_storage_test_panel()
{
	$source = (string) pg_test_read_source(dirname(__DIR__) . '/pinegrap/assets/js/backend.src.js');
	$key = strpos($source, 'const getPreferredTheme = ');

	if ($key === false) {
		return '';
	}

	$start = strrpos(substr($source, 0, $key), '(() => {');
	$end = strpos($source, '// Lazy panel pictures', $key);

	return (($start === false) || ($end === false)) ? '' : substr($source, $start, $end - $start);
}

function panel_colour_scheme_storage_test_harness()
{
	return <<<'JS'
var vm = require('vm');

// mode: 'ok' keeps values, 'blocked' throws on window.localStorage itself,
// 'full' reads but refuses every write.
function page(mode, dark, kept, cookieThrows) {
    var store = kept ? { 'pinegrap backend color scheme': kept } : {};
    var attributes = {}, ready = [], change = [], errors = [];
    var query = { matches: dark, addEventListener: function (name, fn) { change.push(fn); } };

    function button(value) {
        var classes = { 'pg-um-themebtn': true }, clicks = [], own = { 'data-bs-theme-value': value };
        return {
            classList: {
                add: function (c) { classes[c] = true; },
                remove: function (c) { delete classes[c]; },
                contains: function (c) { return !!classes[c]; }
            },
            getAttribute: function (n) { return own[n]; },
            setAttribute: function (n, v) { own[n] = v; },
            addEventListener: function (n, fn) { clicks.push(fn); },
            press: function () { clicks.forEach(run); return clicks.length; }
        };
    }

    var buttons = { light: button('light'), dark: button('dark'), auto: button('auto') };
    var all = [buttons.light, buttons.dark, buttons.auto];
    var document = {
        documentElement: {
            setAttribute: function (n, v) { attributes[n] = v; },
            getAttribute: function (n) { return (n in attributes) ? attributes[n] : null; }
        },
        querySelectorAll: function () { return all; },
        getElementById: function (id) { return buttons[id.replace('theme-', '')] || null; },
        addEventListener: function (n, fn) { ready.push(fn); }
    };
    Object.defineProperty(document, 'cookie', {
        get: function () { return ''; },
        set: function () { if (cookieThrows) { throw new Error('SecurityError'); } }
    });

    var box = vm.createContext({
        document: document,
        matchMedia: function () { return query; }
    });
    box.window = box;
    Object.defineProperty(box, 'localStorage', {
        get: function () {
            if (mode === 'blocked') { throw new Error('SecurityError'); }
            return {
                getItem: function (k) { return (k in store) ? store[k] : null; },
                setItem: function (k, v) { if (mode === 'full') { throw new Error('QuotaExceededError'); } store[k] = String(v); }
            };
        }
    });

    function run(fn) { try { fn(); } catch (e) { errors.push(String(e.message || e)); } }

    var api = {
        theme: function () { return attributes['data-bs-theme'] || null; },
        active: function () {
            return Object.keys(buttons).filter(function (k) { return buttons[k].classList.contains('active'); }).join(',');
        },
        press: function (k) { return buttons[k].press(); },
        system: function (d) { query.matches = d; change.forEach(run); },
        eval: function (code) { var out = null; run(function () { out = vm.runInContext(code, box); }); return out; },
        kept: function () { return store['pinegrap backend color scheme'] || null; },
        errors: errors
    };

    api.eval(HEAD);
    api.early = api.theme();
    api.eval(PANEL);
    ready.forEach(run);

    return api;
}

function report(mode, dark, kept, cookieThrows) {
    var p = page(mode, dark, kept, cookieThrows), out = { early: p.early, theme: p.theme(), active: p.active() };
    out.colour = p.eval('getPreferredThemeColor()');
    out.preferred = p.eval('getPreferredTheme()');
    p.system(!dark);
    out.followed = p.theme();
    p.system(dark);
    out.handlers = p.press(dark ? 'light' : 'dark');
    out.pressed = p.theme();
    out.pressedActive = p.active();
    out.pressedColour = p.eval('getPreferredThemeColor()');
    p.system(!dark);
    p.system(dark);
    out.held = p.theme();
    p.press('auto');
    out.auto = p.theme();
    p.system(!dark);
    out.autoFollowed = p.theme();
    out.kept = p.kept();
    out.errors = p.errors;
    return out;
}

process.stdout.write(JSON.stringify({
    blockedDark: report('blocked', true),
    blockedLight: report('blocked', false),
    frameDark: report('blocked', true, null, true),
    fullDark: report('full', true),
    fullKept: report('full', false, 'light'),
    okDark: report('ok', true),
    okKept: report('ok', true, 'light'),
    okAuto: report('ok', true, 'auto')
}));
JS;
}

// The scenarios' answers; null without Node.
function panel_colour_scheme_storage_test_run()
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

	$file = @tempnam(sys_get_temp_dir(), 'pgscheme');

	if ($file === false) {
		return $result = null;
	}

	file_put_contents($file, 'var HEAD = ' . json_encode(panel_colour_scheme_storage_test_head()) . ";\n"
		. 'var PANEL = ' . json_encode(panel_colour_scheme_storage_test_panel()) . ";\n"
		. panel_colour_scheme_storage_test_harness());

	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	$answer = json_decode(implode("\n", $out), true);

	return $result = is_array($answer) ? $answer : array('error' => implode("\n", $out));
}

function panel_colour_scheme_storage_test_case($name)
{
	$run = panel_colour_scheme_storage_test_run();

	if ($run === null) {
		return null;
	}

	pg_assert_true(isset($run[$name]), $name . ' ran: ' . ($run['error'] ?? ''));

	return $run[$name];
}

function test_panel_colour_scheme_scripts_are_found()
{
	pg_assert_true(strpos(panel_colour_scheme_storage_test_head(), 'data-bs-theme') !== false, 'the head script is read');
	pg_assert_true(strpos(panel_colour_scheme_storage_test_panel(), 'function getPreferredThemeColor') !== false, 'the panel script is read');
}

function test_panel_colour_scheme_works_without_storage()
{
	foreach (array('blockedDark' => true, 'blockedLight' => false, 'frameDark' => true, 'fullDark' => true) as $name => $dark) {
		$case = panel_colour_scheme_storage_test_case($name);

		if ($case === null) {
			return;
		}

		$system = $dark ? 'dark' : 'light';
		$other = $dark ? 'light' : 'dark';

		pg_assert_same(array(), $case['errors'], $name . ': no script fails');
		pg_assert_same($system, $case['early'], $name . ': the head follows the system before the page paints');
		pg_assert_same($system, $case['theme'], $name . ': the loaded page follows the system');
		pg_assert_same($system, $case['active'], $name . ': the button of the scheme is on');
		pg_assert_same($system, $case['preferred'], $name . ': getPreferredTheme()');
		pg_assert_same($dark ? '#fff' : '#000', $case['colour'], $name . ': getPreferredThemeColor()');
		pg_assert_same($other, $case['followed'], $name . ': a change of the system is followed while nothing is chosen');
		pg_assert_same(1, $case['handlers'], $name . ': a button has its click handler');
		pg_assert_same($other, $case['pressed'], $name . ': a pressed button changes the scheme');
		pg_assert_same($other, $case['pressedActive'], $name . ': the pressed button is on');
		pg_assert_same($dark ? '#000' : '#fff', $case['pressedColour'], $name . ': charts take the chosen scheme');
		pg_assert_same($other, $case['held'], $name . ': the choice holds when the system changes');
		pg_assert_same($system, $case['auto'], $name . ': System goes back to the system');
		pg_assert_same($other, $case['autoFollowed'], $name . ': System follows a change');
	}
}

// A full storage still reads the older choice; the one pressed on this page wins.
function test_panel_colour_scheme_choice_wins_over_a_kept_one_that_cannot_be_replaced()
{
	$case = panel_colour_scheme_storage_test_case('fullKept');

	if ($case === null) {
		return;
	}

	pg_assert_same(array(), $case['errors'], 'no script fails');
	pg_assert_same('light', $case['theme'], 'the kept choice');
	pg_assert_same('dark', $case['pressed'], 'the pressed one');
	pg_assert_same('#fff', $case['pressedColour'], 'charts take the pressed one');
	pg_assert_same('dark', $case['autoFollowed'], 'System follows a change');
}

function test_panel_colour_scheme_is_kept_where_storage_works()
{
	foreach (array('okDark' => 'dark', 'okKept' => 'light', 'okAuto' => 'dark') as $name => $theme) {
		$case = panel_colour_scheme_storage_test_case($name);

		if ($case === null) {
			return;
		}

		pg_assert_same(array(), $case['errors'], $name . ': no script fails');
		pg_assert_same($theme, $case['early'], $name . ': the head');
		pg_assert_same($theme, $case['theme'], $name . ': the loaded page');
		pg_assert_same($name === 'okAuto' ? 'auto' : $theme, $case['active'], $name . ': the button that is on');
		pg_assert_same($name === 'okAuto' ? 'light' : $theme, $case['followed'], $name . ': only System follows a change');
		pg_assert_same('auto', $case['kept'], $name . ': the last pressed button is kept');
	}
}
