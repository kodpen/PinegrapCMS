<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A form of a site page pressed twice on a slow line is posted once
 * (assets/js/pg_send_once.js, run by Node with a window of its own).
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

function test_visitor_send_once()
{
	$out = array();
	$code = 1;

	if (!function_exists('exec')) {
		return;
	}

	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return;
	}

	$file = tempnam(sys_get_temp_dir(), 'pgsendonce');
	file_put_contents($file, "
		var on = {}, timers = [], lines = [];
		var window = { name: '', addEventListener: function (t, f) { on[t] = f; } };
		function setTimeout(f, ms) { timers.push({ f: f, ms: ms, live: true }); return timers.length; }
		function clearTimeout(n) { if (timers[n - 1]) { timers[n - 1].live = false; } }
		function pass(ms) { timers.forEach(function (t) { if (t.live && t.ms <= ms) { t.live = false; t.f(); } }); }
		function node(name, attrs) { return { nodeName: name, style: {}, textContent: '', files: [], querySelectorAll: function () { return this.files; }, setAttribute: function () {}, getAttribute: function (k) { return attrs[k] || null; } }; }
		var document = { currentScript: node('SCRIPT', { 'data-text': 'wait', 'data-offline': 'no line' }), createElement: function () { var n = node('DIV', {}); lines.push(n); return n; }, body: { appendChild: function () {} } };
		function said() { return lines.length ? lines[0].textContent : ''; }
		function press(form, button, stopped) { var gone = !stopped; on.submit({ target: form, submitter: button, defaultPrevented: !!stopped, preventDefault: function () { gone = false; } }); return gone; }
		" . pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_send_once.js') . "
		var form = node('FORM', { method: 'POST' }), add = node('BUTTON', {}), other = node('BUTTON', {}), r = {};
		r.stopped = press(form, add, true); r.first = press(form, add); r.quiet = said();
		r.again = press(form, add); r.word = said();
		r.other = press(form, other); on.pageshow({}); r.cleared = said(); r.back = press(form, other);
		pass(3000); r.slow = said(); pass(20000); r.after = said(); r.late = press(form, other); on.pageshow({});
		form.files = [{ value: 'a.pdf' }]; press(form, add); pass(20000); r.file = press(form, add); pass(180000); r.fileLate = press(form, add); on.pageshow({});
		var get = node('FORM', { method: 'get' }), tab = node('FORM', { method: 'post', target: '_blank' });
		r.get = [press(get, null), press(get, null)]; r.tab = [press(tab, null), press(tab, null)];
		on.pageshow({});
		var net = 'down', asked = 0, sentAgain = null;
		window.navigator = { onLine: false };
		window.fetch = function () { asked++; return { then: function (ok, no) { if (net === 'down') { no(); } else { ok({}); } } }; };
		form.files = []; form.requestSubmit = function (b) { sentAgain = press(form, b); };
		r.offline = press(form, add); r.offlineWord = said(); r.offlineAgain = press(form, add); r.asked = asked;
		on.online({}); r.online = said();
		net = 'local'; press(form, add); r.local = sentAgain; on.pageshow({});
		window.navigator.onLine = true; r.backOnline = press(form, add);
		on.pageshow({}); on['pg-send-held']({ detail: { on: true } }); r.held = said(); on['pg-send-held']({ detail: { on: false } }); r.letGo = said();
		console.log(JSON.stringify(r));");
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);
	pg_assert_same(0, $code, 'the Node script runs: ' . implode("\n", array_slice($out, 0, 8)));

	pg_assert_same(array(
		'stopped' => false, 'first' => true, 'quiet' => '', 'again' => false, 'word' => 'wait',
		'other' => true, 'cleared' => '', 'back' => true, 'slow' => 'wait', 'after' => '', 'late' => true,
		'file' => false, 'fileLate' => true,
		'get' => array(true, true), 'tab' => array(true, true),
		// Without a connection the form stays with what was typed; a site
		// on the same machine still answers, and then it goes.
		'offline' => false, 'offlineWord' => 'no line', 'offlineAgain' => false, 'asked' => 2, 'online' => '', 'local' => true, 'backOnline' => true,
		// pg_form_values.js holds a press until the form has its values.
		'held' => 'wait', 'letGo' => '',
	), json_decode(implode("\n", $out), true));
}

function test_visitor_send_once_is_printed_on_site_pages()
{
	$page = pg_test_read_source(PG_FUNCTIONS_DIR . '/get_page_content.php');

	pg_assert_contains('/assets/js/pg_send_once.js?v=', $page);
	pg_assert_contains("data-text=\"' . h(lang('It is being sent. Please wait, there is no need to press again.')) . '\"", $page);
	pg_assert_contains("data-offline=\"' . h(lang('There is no connection. What you typed is still here; send it again when the connection is back.')) . '\"", $page);
}
