<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the update package's download on a slow line: a limit on a
 * transfer that stands still in place of a short one on the whole, and what
 * the update screen says when no answer arrives.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

require_once PG_FUNCTIONS_DIR . '/includes/fn/update.php';
require_once PG_FUNCTIONS_DIR . '/includes/fn/vendor_api.php';

function test_update_download_stall_option()
{
	$env = array('user_agent' => 'x', 'proxy' => '', 'resolve' => '');

	$plain = pg_curl_run_options('GET', 'https://example.com/', array(), $env);
	pg_assert_false(isset($plain['CURLOPT_LOW_SPEED_TIME']) || isset($plain['CURLOPT_LOW_SPEED_LIMIT']), 'other calls have no such limit');

	$options = pg_curl_run_options('GET', 'https://example.com/', array('timeout' => 3600, 'stall' => 30), $env);
	pg_assert_same(3600, $options['CURLOPT_TIMEOUT']);
	pg_assert_same(30, $options['CURLOPT_LOW_SPEED_TIME']);
	pg_assert_same(1024, $options['CURLOPT_LOW_SPEED_LIMIT']);

	$options = pg_curl_run_options('GET', 'https://example.com/', array('stall' => 30, 'stall_bytes' => 5), $env);
	pg_assert_same(5, $options['CURLOPT_LOW_SPEED_LIMIT']);
}

function test_update_download_stall_passes_the_api_client()
{
	pg_assert_false(isset(pg_vendor_api_options('', '', array())['stall']), 'a JSON call keeps its 8 seconds alone');

	$options = pg_vendor_api_options('', '', array('timeout' => 3600, 'stall' => 30, 'stall_bytes' => 2048));
	pg_assert_same(3600, $options['timeout']);
	pg_assert_same(30, $options['stall']);
	pg_assert_same(2048, $options['stall_bytes']);
}

// A line of 3 Mbit/s brings a package of 70 MB in about 190 seconds.
function test_update_download_ceiling_is_for_slow_lines()
{
	pg_assert_true(PG_UPDATE_DOWNLOAD_SECONDS >= 1800);
	pg_assert_true(PG_UPDATE_DOWNLOAD_STALL_SECONDS < 60, 'a transfer that stands still ends before a usual gateway gives up');
}

// The screen of a download that got no answer names the way by hand; a
// refusal the server answered does not.
function test_update_download_screen_names_the_way_by_hand()
{
	$version = array();
	$status = 1;

	if (function_exists('exec')) {
		@exec('node --version 2>&1', $version, $status);
	}

	if ($status !== 0) {
		return;
	}

	$script = pg_update_steps_script();
	$start = strpos($script, '<script>') + strlen('<script>');
	$code = 'var window = { setTimeout: function(f, ms) { timers.push({ f: f, ms: ms }); return timers.length; }, clearTimeout: function(n) { if (n) { timers[n - 1] = null; } } }, timers = [], software_token = "t";' . "\n"
		. substr($script, $start, strrpos($script, '</script>') - $start) . "\n"
		. 'function play(answers, slow) {' . "\n"
		. '  var lines = [], limits = [], pending = null, bar = {};' . "\n"
		. '  ["css", "attr", "addClass", "removeClass"].forEach(function(n) { bar[n] = function() { return bar; }; });' . "\n"
		. '  timers = [];' . "\n"
		. '  global.$ = { ajax: function(o) { limits.push(o.timeout); var a = answers.shift(); if (slow && /download/.test(o.data)) { timers.forEach(function(t) { if (t) { t.f(); } }); } if (a.status === "success" || a.status === "error") { o.success(a); } else { o.error(a); } } };' . "\n"
		. '  window.pgUpdateRunSteps({ steps: [{ step: "check", width: 40 }, { step: "download", width: 60 }], button: { prop: function() {} }, progress: bar, log: { text: function(t) { lines.push(t); } }, done_url: "", done_delay: 0, backup_failed: "" });' . "\n"
		. '  return { last: lines[lines.length - 1], lines: lines, limits: limits, left: timers.filter(function(t) { return t && t.ms === 20000; }).length }; }' . "\n"
		. 'var ok = { status: "success", message: "ok" };' . "\n"
		. 'console.log(JSON.stringify([play([ok, { status: 504, responseText: "<html><head><title>504 Gateway Time-out</title></head></html>" }]),' . "\n"
		. '  play([ok, { status: 0 }]), play([{ status: 0 }]), play([ok, { status: "error", message: "refused." }]), play([ok, ok], true)]));';
	$file = @tempnam(sys_get_temp_dir(), 'pgupdslow');
	file_put_contents($file, $code);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $status);
	@unlink($file);

	$seen = json_decode(implode("\n", $out), true);
	pg_assert_true(is_array($seen), implode("\n", array_slice($out, 0, 8)));

	if (!is_array($seen)) {
		return;
	}

	$by_hand = pg_update_by_hand_text();
	pg_assert_contains('/install/', $by_hand);
	pg_assert_contains('504 Gateway Time-out. ' . $by_hand, $seen[0]['last']);
	pg_assert_contains($by_hand, $seen[1]['last'], 'a lost connection too');
	pg_assert_false(strpos($seen[2]['last'], $by_hand), 'the check step does not');
	pg_assert_same('refused.', $seen[3]['last'], 'nor a refusal of the server');
	pg_assert_same(array(0, (PG_UPDATE_DOWNLOAD_SECONDS + 60) * 1000), $seen[0]['limits'], 'the browser waits longer than the server');
	pg_assert_contains('Still downloading.', implode('|', $seen[4]['lines']));

	foreach ($seen as $play) {
		pg_assert_same(0, $play['left'], 'the line about a slow connection never comes after the answer');
	}
}

// The person's other pages do not wait for the session meanwhile, and a run
// started again keeps its own pin.
function test_update_download_lets_the_session_go()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/panel/software.php');
	$release = strpos($source, '$held = pg_session_release();');
	$fetch = strpos($source, 'pg_vendor_update_download($pin);');
	$open = strpos($source, 'pg_session_install_open();');
	$write = strpos($source, "\$_SESSION['software']['update'] = \$download['pin'];");

	pg_assert_true(($release !== false) && ($release < $fetch) && ($fetch < $open) && ($open < $write));
	pg_assert_contains("if (\$current !== \$pin['package_file'])", substr($source, $open, $write - $open));
}
