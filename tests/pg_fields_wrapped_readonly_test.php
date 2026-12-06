<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for assets/js/pg_fields.js: a read-only date, date-and-time or time
 * field stays read-only in the box people type in, its calendar neither opens
 * nor writes a pick, and the box follows the field turning read-only or back.
 * Runs under Node on the fake document of tests/pg_fields_test.php (whose
 * file name sorts before this one, so its harness is loaded).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The scenarios' JSON; null without Node or the shared harness,
// array('error' => output) when the script fails.
function pg_fields_readonly_test_run()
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

	$file = @tempnam(sys_get_temp_dir(), 'pgfieldsro');

	if ($file === false) {
		return $result = null;
	}

	$script = 'var PG_FIELDS_SOURCE = require("fs").readFileSync(' . json_encode(PG_FUNCTIONS_DIR . '/assets/js/pg_fields.js') . ', "utf8");' . "\n"
		. 'var PG_DATETIME_SOURCE = require("fs").readFileSync(' . json_encode(PG_FUNCTIONS_DIR . '/assets/js/pg_datetime.js') . ', "utf8");' . "\n"
		. substr($harness, 0, $cut) . "\n"
		. pg_fields_readonly_test_scenarios();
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

function pg_fields_readonly_test_scenarios()
{
	return <<<'JS'
try {
    var out = {};
    // readOnly reflects the readonly attribute, as in a browser.
    Object.defineProperty(FakeElement.prototype, 'readOnly', {
        get: function () { return this.hasAttribute('readonly'); },
        set: function (v) { if (v) { this.setAttribute('readonly', ''); } else { this.removeAttribute('readonly'); } }
    });
    // A site page: native date, date-and-time and time inputs, read-only in
    // their markup, beside an open one; a site-text date read-only itself;
    // a store the settings guard shut (data-pgro) is open.
    var s = load({ noBootstrap: true, calendar: { site: true }, format: 'd/m/yy', fields: [
        ['input', { id: 'rd', type: 'date', value: '2026-10-26', readonly: '' }],
        ['input', { id: 'rdt', type: 'datetime-local', value: '2026-10-26T17:05', readonly: '' }],
        ['input', { id: 'rt', type: 'time', value: '17:05', readonly: '' }],
        ['input', { id: 'od', type: 'date', value: '2026-10-26' }],
        ['input', { id: 'gd', type: 'date', value: '2026-10-26', readonly: '', 'data-pgro': '' }],
        ['input', { id: 'td', 'data-pg-date': '', value: '26/10/2026', readonly: '' }]
    ] });
    var q = function (id) { return s.doc.querySelector('#' + id); };
    s.win.pgFields.init();
    var keys = function (id) { return s.calls.filter(function (c) { return c[0] === 'vcp-key' && c[1] === id; }).length; };
    out.box = ['rd', 'rdt', 'rt', 'od', 'gd'].map(function (id) { return !!q(id).nextSibling.readOnly; });
    // Picks on a shut box are dropped; the open one takes its pick.
    q('rd').nextSibling.instance.pick('2026-10-28');
    q('rdt').nextSibling.instance.pick('2026-10-28');
    q('rt').nextSibling.instance.setTime('09:00');
    q('od').nextSibling.instance.pick('2026-10-28');
    q('td').instance.pick('2026-10-28');
    out.values = ['rd', 'rdt', 'rt', 'od', 'td'].map(function (id) { return q(id).value; });
    // Keys on a shut box never reach the calendar's own listener.
    var rdBox = q('rd').nextSibling, odBox = q('od').nextSibling, k0 = keys(rdBox.className);
    rdBox.dispatchEvent({ type: 'keydown', key: 'Tab' });
    var k1 = keys(rdBox.className);
    odBox.dispatchEvent({ type: 'keydown', key: 'Tab' });
    var k2 = keys(odBox.className), t0 = keys('td');
    q('td').dispatchEvent({ type: 'keydown', key: 'Tab' });
    out.keys = [k1 - k0, k2 - k1, keys('td') - t0];
    // The field turns open, then read-only again; refresh() shows it.
    q('rd').readOnly = false;
    s.win.pgFields.refresh(q('rd'));
    var opened = !!rdBox.readOnly;
    rdBox.instance.pick('2026-10-29');
    var openedValue = q('rd').value;
    q('rd').readOnly = true;
    s.win.pgFields.refresh(q('rd'));
    rdBox.instance.pick('2026-10-30');
    out.follow = [opened, openedValue, !!rdBox.readOnly, q('rd').value];
    // A box the settings guard holds shut keeps its mark through a redraw.
    odBox.readOnly = true;
    odBox.setAttribute('data-pgro', '');
    s.win.pgFields.refresh(q('od'));
    out.guard = [!!odBox.readOnly, odBox.hasAttribute('data-pgro')];
    console.log(JSON.stringify(out));
} catch (e) { console.log('FAILED ' + (e && e.stack || e)); process.exit(1); }
JS;
}

function test_pg_fields_readonly_date_box_stays_readonly()
{
	$r = pg_fields_readonly_test_run();

	if (is_array($r) && isset($r['error'])) {
		pg_assert_same('', $r['error'], 'pg_fields.js under Node');
		return;
	}

	if (!is_array($r)) {
		return;
	}

	pg_assert_same(array(true, true, true, false, false), $r['box'], 'a read-only store gives a read-only box; the guard mark does not');
	pg_assert_same(array('2026-10-26', '2026-10-26T17:05', '17:05', '2026-10-28', '26/10/2026'), $r['values'], 'a pick on a read-only field is dropped');
	pg_assert_same(array(0, 1, 0), $r['keys'], 'keys on a read-only box never reach the calendar');
	pg_assert_same(array(false, '2026-10-29', true, '2026-10-29'), $r['follow'], 'the box follows the field turning read-only and back');
	pg_assert_same(array(true, true), $r['guard'], 'a box the settings guard shut keeps its mark');
}
