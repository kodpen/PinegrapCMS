<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the buttons of the visual designer that wait for their own
 * request: `disabled` would drop the keyboard focus to the top of the page,
 * so they are only marked as off and a second press is turned down.
 * _sdButtonBusy(), _sdButtonIsBusy() and _sdButtonRest() are cut out of
 * assets/js/style_designer.src.js and busy() out of
 * assets/js/pg_designer_publish.js and run under Node on stub buttons; on a
 * machine without Node those tests are skipped.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function designer_button_busy_source($file = 'style_designer.src.js')
{
	return str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/' . $file));
}

function designer_button_busy_fn($source, $name)
{
	$from = strpos($source, "\n    function " . $name . '(');
	pg_assert_true($from !== false, 'there is ' . $name . '()');

	return substr($source, (int) $from, strpos($source, "\n    }\n", (int) $from) - $from + 7);
}

function designer_button_busy_run($functions, $steps)
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	$script = <<<'JS'
// A button as a browser keeps it: disabling the focused one blurs it.
function Btn() {
    var cls = {}, off = false, me = this;
    this.attrs = {}; this.heard = []; this.innerHTML = 'Go'; this.textContent = '';
    this.classList = {
        toggle: function (c, on) { if (on) cls[c] = 1; else delete cls[c]; },
        add: function (c) { cls[c] = 1; }, remove: function (c) { delete cls[c]; }, contains: function (c) { return !!cls[c]; }
    };
    Object.defineProperty(this, 'disabled', { get: function () { return off; }, set: function (v) { off = !!v; if (off && document.activeElement === me) document.activeElement = document.body; } });
}
Btn.prototype = {
    setAttribute: function (k, v) { this.attrs[k] = v; }, removeAttribute: function (k) { delete this.attrs[k]; },
    getAttribute: function (k) { return k in this.attrs ? this.attrs[k] : null; },
    addEventListener: function (t, fn) { this.heard.push(fn); }, appendChild: function () {},
    blur: function () { document.activeElement = document.body; this.heard.splice(0).forEach(function (fn) { fn(); }); }
};
var document = { body: {}, activeElement: null, createElement: function () { return new Btn(); }, createTextNode: function () { return {}; } };
function setTimeout(fn) { fn(); }
function state(b) { return [document.activeElement === b, b.disabled, b.classList.contains('disabled'), b.getAttribute('aria-disabled'), b.getAttribute('aria-busy')]; }
JS;
	$file = tempnam(sys_get_temp_dir(), 'pgbusy');
	file_put_contents($file, $script . $functions . "\n" . $steps);
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);
	pg_assert_same(0, $code, 'the Node script runs: ' . implode("\n", $out));

	return json_decode(implode("\n", $out), true);
}

function test_designer_button_busy_keeps_the_focus()
{
	$source = designer_button_busy_source();
	$r = designer_button_busy_run(
		designer_button_busy_fn($source, '_sdButtonBusy') . designer_button_busy_fn($source, '_sdButtonIsBusy'),
		'var b = new Btn(), out = []; document.activeElement = b;'
		. '_sdButtonBusy(b, true); out.push(state(b), _sdButtonIsBusy(b)); _sdButtonBusy(b, false); out.push(state(b), _sdButtonIsBusy(b), _sdButtonIsBusy(null)); _sdButtonBusy(null, true);'
		. 'process.stdout.write(JSON.stringify(out));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_same(array(true, false, true, 'true', 'true'), $r[0], 'while the request runs');
	pg_assert_true($r[1], 'a second press is turned down');
	pg_assert_same(array(true, false, false, null, null), $r[2], 'after it');
	pg_assert_false($r[3]);
	pg_assert_false($r[4]);
}

function test_designer_button_rest_waits_for_the_focus_to_leave()
{
	$source = designer_button_busy_source();
	$r = designer_button_busy_run(
		designer_button_busy_fn($source, '_sdButtonIsBusy') . designer_button_busy_fn($source, '_sdButtonRest'),
		'var b = new Btn(), out = [], same = true, off = function () { return same; }; document.activeElement = b;'
		. '_sdButtonRest(b, off); out.push(state(b)); b.blur(); out.push(state(b));'
		. 'same = false; _sdButtonRest(b, off); out.push(state(b));'
		. 'process.stdout.write(JSON.stringify(out));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_same(array(true, false, true, 'true', null), $r[0], 'nothing left to save: it keeps the focus and reads as off');
	pg_assert_same(array(false, true, false, null, null), $r[1], 'and is off once the focus left');
	pg_assert_same(array(false, false, false, null, null), $r[2], 'a changed text turns it on');
}

// No button of these functions is disabled for its own request.
function test_designer_button_busy_used_by_every_waiting_button()
{
	$source = designer_button_busy_source();
	$users = array(
		'_sdTrDraw' => 2, '_pgContentPop' => 1, '_pgContentWithdraw' => 0, '_sdPageTypeSave' => 1,
		'_sdMakeTemplateBind' => 1, '_sdThemeAction' => 2, '_pgPrototypeShareDialog' => 4,
	);

	foreach ($users as $name => $starts) {
		$fn = designer_button_busy_fn($source, $name);
		pg_assert_same(0, preg_match_all('/\.disabled = true;/', $fn), $name . '() disables no button');
		pg_assert_same($starts, preg_match_all('/_sdButtonBusy\(\w+, true\);/', $fn), $name . '() marks its buttons');
	}

	pg_assert_contains('if (_sdButtonIsBusy(cfAdoptBtn)) return;', $source);
	pg_assert_contains('_sdButtonBusy(cfAdoptBtn, true);', $source);
	pg_assert_contains("failed: function () { _sdButtonBusy(btn, false); }", $source, 'a copy that failed can be tried again');
}

function test_designer_button_busy_publish_window()
{
	$fn = designer_button_busy_fn(designer_button_busy_source('pg_designer_publish.js'), 'busy');
	$r = designer_button_busy_run(
		$fn,
		'var go = new Btn(), all = new Btn(), said = new Btn(), saving = false, out = [];'
		. 'function el() { return { querySelector: function (s) { return s === "[data-sdp-said]" ? said : go; }, querySelectorAll: function () { return [go, all]; } }; } function text(k) { return k; } function draw() {}'
		. 'document.activeElement = go; busy(true); out.push(state(go), all.disabled, saving); var heard = said.textContent; busy(false); out.push(state(go), all.disabled, saving, heard, said.textContent);'
		. 'process.stdout.write(JSON.stringify(out));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_same(array(true, false, true, 'true', 'true'), $r[0], 'Publish keeps the focus while its save runs');
	pg_assert_true($r[1], 'the other actions wait');
	pg_assert_true($r[2]);
	pg_assert_same(array(true, false, false, null, 'false'), $r[3]);
	pg_assert_false($r[4]);
	pg_assert_false($r[5]);
	pg_assert_same('busy', $r[6], 'a screen reader is told that it waits');
	pg_assert_same('', $r[7]);
	pg_assert_contains('role="status" data-sdp-said></span>', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/designer_screen.php'));
}

// The look of a waiting button that is no `.btn`: the class dims it as
// `disabled` does.
function test_designer_button_busy_is_dimmed()
{
	$css = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/css/style_designer.css'));

	pg_assert_true(strpos($css, '.sd-publish-main:disabled, .sd-publish-main.disabled {') !== false, 'Publish');
	pg_assert_true(strpos($css, '.sd-vb-btn:disabled, .sd-vb-btn[disabled], .sd-vb-btn.disabled {') !== false, 'the waiting-change card');
}
