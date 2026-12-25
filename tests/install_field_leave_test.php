<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests when the installer checks a field that is left (pg_install.js): at
 * once from the keyboard, but only after the press is over when a button is
 * pressed, so an error line that goes away does not move the button from
 * under the pointer and swallow the click.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// What onLeave was called with after each move; null when there is no Node.
function install_field_leave_test_node()
{
	if (!function_exists('exec')) {
		return null;
	}

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);
	$file = ($code === 0) ? @tempnam(sys_get_temp_dir(), 'pgleave') : false;

	if ($file === false) {
		return null;
	}

	$script = <<<'JS'
var handlers = {};
var timers = [];
var win = {};
var doc = {
  readyState: "complete",
  addEventListener: function (type, handler) { (handlers[type] = handlers[type] || []).push(handler); },
  getElementById: function () { return null; },
  querySelector: function () { return null; },
  querySelectorAll: function () { return []; }
};
new Function("window", "document", "setTimeout", SOURCE)(win, doc, function (run) { timers.push(run); });
var left = [];
win.PGInstall.onLeave = function (field) { left.push(field); };
var field = { id: "admin_password", closest: function (what) { return what === ".pg-install-field" ? field : null; }, matches: function () { return false; }, hasAttribute: function () { return true; } };
function fire(type) { (handlers[type] || []).forEach(function (run) { run({ type: type, target: field }); }); }
function settle() { while (timers.length) { timers.shift()(); } }
var seen = {};
fire("focusout"); settle();
seen.keyboard = left.slice();
left = [];
fire("mousedown"); fire("focusout"); settle();
seen.pressed = left.slice();
fire("mouseup");
seen.beforeClick = left.slice();
settle();
seen.released = left.slice();
left = [];
fire("mousedown"); fire("mouseup"); settle();
seen.nothingLeft = left.slice();
fire("focusout"); settle();
seen.keyboardAgain = left.slice();
process.stdout.write(JSON.stringify(seen));
JS;
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_install.js');
	file_put_contents($file, str_replace('SOURCE', json_encode($source), $script));

	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);
	$seen = json_decode(implode("\n", $out), true);

	return (($code === 0) && is_array($seen)) ? $seen : array('error' => implode("\n", $out));
}

function test_install_field_leave_waits_for_the_press()
{
	$seen = install_field_leave_test_node();

	if ($seen === null) {
		return;
	}

	pg_assert_same(
		array(
			'keyboard' => array('admin_password'),
			'pressed' => array(),
			'beforeClick' => array(),
			'released' => array('admin_password'),
			'nothingLeft' => array(),
			'keyboardAgain' => array('admin_password'),
		),
		$seen,
		'a field left by pressing a button is checked after the click');
}
