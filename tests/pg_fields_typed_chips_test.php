<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for assets/js/pg_fields.js: a chip a person adds, pastes or removes
 * is told to the Site Settings guard against password managers
 * (pgSettingsAdopt()), which put the value back and lost it at Save; a chip a
 * script made is not. Several pasted lines are a chip each. Runs under Node on
 * the fake document of tests/pg_fields_test.php (whose file name sorts before
 * this one, so its harness is loaded).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function pg_fields_typed_chips_test_scenarios()
{
	return <<<'JS'
try {
    var out = {};
    var s = load({ format: 'd/m/yy', jquery: true, fields: [['input', { id: 'tags', 'data-pg-chips': '', value: 'a,b', 'class': 'form-control tagin' }]] });
    var el = s.doc.querySelector('#tags'), box = el.nextSibling, ghost = box.children[box.children.length - 1];
    var told = [];
    s.win.pgSettingsAdopt = function (list) { told.push(list[0].id + '=' + list[0].value); };
    // An event on its way through the box: what Chips does with it runs
    // before its dispatch ends (eventPhase 0 after it).
    var send = function (type, trusted, then, more) {
        var e = { type: type, isTrusted: trusted, target: ghost, eventPhase: 1, preventDefault: function () { e.stopped = true; }, stopPropagation: function () {} };
        Object.keys(more || {}).forEach(function (k) { e[k] = more[k]; });
        box.dispatchEvent(e);
        if (then) { then(); }
        e.eventPhase = 0;
        return e;
    };
    var add = function (v) { return function () { box.instance.add(v); }; };
    var take = function (name, fn) { told.length = 0; fn(); out[name] = told.slice(); };

    take('drawn', function () {});
    take('script', function () { box.instance.add('s'); box.instance.remove('s'); });
    take('enter', function () { send('keydown', true, add('c')); });
    take('after_key', function () { box.instance.add('late'); box.instance.remove('late'); });
    take('script_key', function () { send('keydown', false, add('x')); box.instance.remove('x'); });
    take('cross', function () { send('click', true, function () { box.instance.remove('c'); }, { target: box.children[0] }); });
    take('script_click', function () { send('click', false, function () { box.instance.remove('b'); }); });
    // A phone keyboard: no key that names the letter, only beforeinput, input.
    take('typed', function () { send('beforeinput', true); ghost.value = 'd,'; send('input', true, add('d')); });
    take('filled_input', function () { ghost.value = 'admin,'; send('input', true, add('admin')); box.instance.remove('admin'); });
    take('left', function () { send('beforeinput', true); ghost.value = '/p'; send('input', true); send('blur', true, add('/p')); });
    // "e,f" in one go: Chips takes e and leaves f in the box. The fake runs
    // every listener at once, so the text is cut by one bound in between.
    take('rest_left', function () {
        var cut = function () { ghost.value = 'f'; };
        box.listeners.input.splice(1, 0, cut);
        send('beforeinput', true); ghost.value = 'e,f'; send('input', true, add('e'));
        box.removeEventListener('input', cut);
        send('blur', true, add('f'));
        box.instance.remove('e'); box.instance.remove('f');
    });
    take('filled_left', function () { ghost.value = 'admin'; send('input', false); send('blur', true, add('admin')); box.instance.remove('admin'); });
    take('overwritten_left', function () { send('beforeinput', true); ghost.value = 'q'; send('input', true); ghost.value = 'admin'; send('blur', true, add('admin')); box.instance.remove('admin'); });
    ghost.value = '';
    take('lines', function () {
        out.lines_kept = send('paste', true, null, { clipboardData: { getData: function () { return '/one\r\n/two, /three\n'; } } }).stopped === true;
    });
    take('one_line', function () {
        out.one_line_kept = send('paste', true, null, { clipboardData: { getData: function () { return '/four\n'; } } }).stopped === true;
    });
    // Drawn again, the old box tells nothing and the new one does.
    s.win.pgChips.set('#tags', ['z']);
    var old = box;
    box = el.nextSibling;
    ghost = box.children[box.children.length - 1];
    take('redrawn', function () { send('keydown', true, add('y')); });
    out.old_listeners = ['keydown', 'click', 'paste', 'beforeinput', 'input', 'blur'].map(function (t) { return (old.listeners[t] || []).length; });
    // No guard on the page: nothing breaks.
    delete s.win.pgSettingsAdopt;
    send('keydown', true, add('w'));
    out.value = el.value;
    console.log(JSON.stringify(out));
} catch (e) { console.log('FAILED ' + (e && e.stack || e)); process.exit(1); }
JS;
}

function test_pg_fields_typed_chips_are_told_to_the_settings_guard()
{
	$r = pg_fields_typed_chips_test_run();

	if (is_array($r) && isset($r['error'])) {
		pg_assert_same('', $r['error'], 'pg_fields.js under Node');
		return;
	}

	if (!is_array($r)) {
		return;
	}

	pg_assert_same(array('tags=a,b,c'), $r['enter'], 'a chip made by a key');
	pg_assert_same(array('tags=a,b'), $r['cross'], 'a chip taken off with its cross');
	pg_assert_same(array('tags=a,d'), $r['typed'], 'a separator typed on a phone keyboard');
	pg_assert_same(array('tags=a,d,/p'), $r['left'], 'typed text, the box left');
	pg_assert_same(array('tags=a,d,/p,e', 'tags=a,d,/p,e,f'), $r['rest_left'], 'the rest of a text whose first entry became a chip');
	pg_assert_same(array('tags=a,d,/p,/one', 'tags=a,d,/p,/one,/two', 'tags=a,d,/p,/one,/two,/three'), $r['lines'], 'a chip a pasted line');
	pg_assert_same(true, $r['lines_kept'], 'several lines are not left to the one-line box');
	pg_assert_same(false, $r['one_line_kept'], 'one line is the box\'s own paste');
	pg_assert_same(array('tags=z,y'), $r['redrawn'], 'after a redraw');
	pg_assert_same(array(0, 0, 0, 0, 0, 0), $r['old_listeners'], 'a removed box listens to nothing');
	pg_assert_same('z,y,w', $r['value'], 'without a guard the value is written all the same');

	foreach (array('drawn', 'script', 'after_key', 'script_key', 'script_click', 'filled_input', 'filled_left', 'overwritten_left', 'one_line') as $name) {
		pg_assert_same(array(), $r[$name], $name . ': no person made this change');
	}
}

// A value the guard puts back is shown by the chips box as well.
function test_pg_fields_typed_chips_box_follows_what_the_guard_puts_back()
{
	$js = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/backend.src.js');

	pg_assert_same(2, preg_match_all('/function putBack\(entry\) \{.*?entry\[0\]\.value = entry\[1\];\s*pgSettingsFill\.redraw\(entry\[0\]\);/s', $js), 'the dialog and the settings page');
}

// The scenarios' JSON; null without Node or the shared harness,
// array('error' => output) when the script fails.
function pg_fields_typed_chips_test_run()
{
	static $result = false;

	if ($result !== false) {
		return $result;
	}

	if (!function_exists('exec') || !function_exists('pg_fields_test_harness')) {
		return $result = null;
	}

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return $result = null;
	}

	// The harness without its own run at the end: its fakes and load().
	$harness = pg_fields_test_harness();
	$cut = strrpos($harness, "\ntry {");

	if ($cut === false) {
		return $result = array('error' => 'harness of tests/pg_fields_test.php has no run block');
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgfieldschips');

	if ($file === false) {
		return $result = null;
	}

	$script = 'var PG_FIELDS_SOURCE = require("fs").readFileSync(' . json_encode(PG_FUNCTIONS_DIR . '/assets/js/pg_fields.js') . ', "utf8");' . "\n"
		. 'var PG_DATETIME_SOURCE = require("fs").readFileSync(' . json_encode(PG_FUNCTIONS_DIR . '/assets/js/pg_datetime.js') . ', "utf8");' . "\n"
		. substr($harness, 0, $cut) . "\n"
		. pg_fields_typed_chips_test_scenarios();
	file_put_contents($file, $script);

	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);
	$text = implode("\n", $out);
	$json = json_decode($text, true);

	if ($code !== 0 || !is_array($json)) {
		return $result = array('error' => $text);
	}

	return $result = $json;
}
