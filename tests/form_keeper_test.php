<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The keeper of typed work in the panel's forms (assets/js/pg_form_keeper.js):
 * what counts as a change, what a save does with session_state.php's answer,
 * and how the script is wired. The rules run in Node; without it only the
 * wiring is checked.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function form_keeper_source($file)
{
	return file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
}

function form_keeper_node($script)
{
	$node = trim((string) @shell_exec('command -v node 2>/dev/null'));

	if ($node === '') {
		return null;
	}

	$file = tempnam(sys_get_temp_dir(), 'pgk');
	file_put_contents($file, 'var K = require(' . json_encode(PG_FUNCTIONS_DIR . '/assets/js/pg_form_keeper.js') . ');' . "\n" . $script);
	$out = (string) shell_exec(escapeshellarg($node) . ' ' . escapeshellarg($file) . ' 2>&1');
	unlink($file);

	return json_decode($out, true);
}

function test_form_keeper_decides_what_a_save_does()
{
	$got = form_keeper_node('
		var page = { view: "a", user: 7 };
		console.log(JSON.stringify([
			K.decide({ signed_in: true, view: "a", user: 7 }, page),
			K.decide({ signed_in: false, view: "", user: 0 }, page),
			K.decide({ signed_in: true, view: "b", user: 7 }, page),
			K.decide({ signed_in: true, view: "b", user: 8 }, page),
			K.decide({ signed_in: true, view: "b", user: 0 }, { view: "a", user: 0 }),
			K.decide(null, page),
			K.decide({ signed_in: true, view: "b", user: 8 }, { view: "", user: 0 })
		]));');

	if ($got === null) {
		return;
	}

	pg_assert_same(array('send', 'ended', 'renew', 'other', 'other', 'offline', 'send'), $got, 'signed in, signed out, signed in again, somebody else, unknown person, no connection, a page without a view key');
}

function test_form_keeper_snapshot_reads_only_the_persons_work()
{
	$got = form_keeper_node('
		var no = function () { return false; };
		var snap = function (list) { return K.snapshot(list, function (c) { return !!c.rich; }, function (c) { return !!c.untyped; }); };
		var base = [
			{ name: "token", type: "hidden", value: "1" },
			{ name: "", type: "text", value: "x" },
			{ name: "find", type: "search", value: "x" },
			{ name: "save", type: "submit", value: "Save" },
			{ name: "body", type: "textarea", value: "x", rich: true },
			{ name: "pass", type: "password", value: "x", untyped: true },
			{ name: "off", type: "checkbox", value: "1", checked: false },
			{ name: "file", type: "file", files: [] }
		];
		console.log(JSON.stringify([
			snap(base),
			snap([{ name: "a", type: "text", value: "1\r\n2" }]) === snap([{ name: "a", type: "textarea", value: "1\n2" }]),
			snap([{ name: "on", type: "checkbox", value: "1", checked: true }]) !== "",
			snap([{ name: "file", type: "file", files: [{ name: "a.png", size: 3 }] }]) !== "",
			snap([{ name: "m", type: "select-multiple", options: [{ value: "1", selected: true }, { value: "2", selected: false }] }])
		]));');

	if ($got === null) {
		return;
	}

	pg_assert_same(array('', true, true, true, 'm=1'), $got, 'tokens, search boxes, buttons, editors and filled-in passwords are not work; ticks, files and choices are');
}

function test_form_keeper_is_wired_into_every_panel_screen()
{
	$keeper = form_keeper_source('assets/js/pg_form_keeper.js');
	$panel = form_keeper_source('assets/js/backend.src.js');
	$state = form_keeper_source('session_state.php');

	pg_assert_contains('assets/js/pg_form_keeper.js', form_keeper_source('includes/asset_lists/js/backend.txt'), 'in the panel bundle');
	pg_assert_contains("root.addEventListener('beforeunload'", $keeper, 'leaving asks');
	pg_assert_contains('window.pgSubmitGuardForget = ', $panel, 'a save held back can be pressed again at once');
	pg_assert_contains('unsaved: function () { return dirty; }', $panel, 'the settings dialog tells its unsaved pane');
	pg_assert_contains('renew: renew', form_keeper_source('assets/js/pg_token_retry.js'), 'the token renewal is offered to a form');
	pg_assert_contains("'user' => \$user", $state, 'who is signed in');

	foreach (array('title', 'ended', 'other', 'offline', 'sign_in', 'again', 'stay') as $text) {
		pg_assert_contains("'" . $text . "' => lang(", $state, 'the sentence ' . $text);
	}
}
