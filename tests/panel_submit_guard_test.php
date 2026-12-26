<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the panel's guard against a form sent twice (pgSubmitGuard in
 * assets/js/backend.src.js, run by Node with a window of its own): the same
 * button within 3 seconds sends once, another button is a request of its own.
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

function test_panel_submit_guard()
{
	$js = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/backend.src.js');
	$start = strpos($js, '    if (!window.pgSubmitGuard) {');
	pg_assert_true($start !== false, 'the guard is there');
	$guard = substr($js, (int) $start, strpos($js, "\n    }\n", (int) $start) - (int) $start) . "\n    }\n";

	if (trim((string) @shell_exec('command -v node 2>/dev/null')) === '') {
		return;
	}

	$file = tempnam(sys_get_temp_dir(), 'pgguard');
	file_put_contents($file, "
		var on = {}, now = 1000, said = 0;
		Date.now = function () { return now; };
		var window = { setTimeout: function (f) { f(); }, addEventListener: function (t, f) { on[t] = f; }, pgToast: function (o) { said += o.message ? 1 : 0; } };
		function lang(text) { return text; }
		function node(name, attrs) { return { nodeName: name, getAttribute: function (k) { return attrs[k] || null; }, hasAttribute: function (k) { return k in attrs; } }; }
		function fire(type, e) { var gone = true; e.preventDefault = function () { gone = false; }; e.defaultPrevented = false; on[type](e); return gone; }
		function press(form, button) { said = 0; return [fire('submit', { target: form, submitter: button }), said]; }
		" . $guard . "
		var form = node('FORM', {}), one = node('BUTTON', {}), two = node('BUTTON', {}), r = {};
		r.first = press(form, one); now += 1000; r.again = press(form, one);
		now += 1000; r.other = press(form, two); now += 1000; r.otherAgain = press(form, two); r.back = press(form, one);
		now += 3000; r.late = press(form, one); now += 3000; r.lateOther = press(form, two);
		window.pgSubmitGuardForget(form); r.forgotten = press(form, two);
		r.unknown = press(form, null);
		window.setTimeout = function (f) { later = f; };
		var later = null, sent = { target: form, submitter: one }; said = 0;
		fire('submit', sent); sent.defaultPrevented = true; later(); r.heldBehind = said;
		var link = node('A', { href: 'x.php' }); link.closest = function () { return link; };
		r.link = [fire('click', { button: 0, target: link }), fire('click', { button: 0, target: link })];
		console.log(JSON.stringify(r));");
	$out = array();
	$code = 1;
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);
	pg_assert_same(0, $code, 'the Node script runs: ' . implode("\n", array_slice($out, 0, 8)));

	pg_assert_same(array(
		'first' => array(true, 0), 'again' => array(false, 0),
		'other' => array(true, 1), 'otherAgain' => array(false, 0), 'back' => array(true, 1),
		'late' => array(true, 0), 'lateOther' => array(true, 0),
		'forgotten' => array(true, 0), 'unknown' => array(false, 0), 'heldBehind' => 0,
		'link' => array(true, false),
	), json_decode(implode("\n", $out), true));
}

// The scripts of the panel ask for a translation by the English text; one the
// page does not send along is shown in English.
function test_panel_submit_guard_line_is_translated()
{
	$text = 'This button is answered now. If the answer to the button you pressed just before has not come, press that button again.';

	pg_assert_contains("lang('" . $text . "')", pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/backend.src.js'));
	pg_assert_contains("'" . $text . "' => lang('" . $text . "')", pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/output.php'));
}
