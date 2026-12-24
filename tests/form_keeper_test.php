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

// The 503 of a site whose database is away (db_guard.php) says nothing about
// the sign-in: the save waits and the dialog names the site, not the sign-in.
function test_form_keeper_reads_a_503_as_a_site_that_cannot_be_reached()
{
	$got = form_keeper_node('
		var page = { view: "a", user: 7 };
		Promise.all([
			K.heard({ status: 503, json: function () { return Promise.resolve({ status: "error" }); } }),
			K.heard({ status: 503, json: function () { return Promise.reject(new SyntaxError("html")); } }),
			K.heard({ status: 200, json: function () { return Promise.resolve({ signed_in: true, view: "a", user: 7 }); } })
		]).then(function (all) {
			console.log(JSON.stringify(all.map(function (answer) { return K.decide(answer, page); })));
		});');

	if (trim((string) @shell_exec('command -v node 2>/dev/null')) === '') {
		return;
	}

	pg_assert_same(array('offline', 'offline', 'send'), $got);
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

// Application Access keeps an empty, hidden error box in its drawer. Taken
// for the error of a refused save, it made the screen ask before leaving
// after every save, a new key's included.
function test_form_keeper_an_error_box_kept_for_later_refuses_nothing()
{
	$got = form_keeper_node('
		console.log(JSON.stringify([
			K.tellsError("", true),
			K.tellsError(" \\n ", false),
			K.tellsError("The address is not valid.", true),
			K.tellsError("The address is not valid.", false)
		]));');

	if ($got !== null) {
		pg_assert_same(array(false, false, false, true), $got);
	}

	$source = form_keeper_source('assets/js/pg_form_keeper.js');

	pg_assert_contains('(cameBack() || showsError())', $source, 'the mark of a refused save asks for an error that is told');
	pg_assert_contains("box.closest('.d-none, [hidden]')", $source);
	pg_assert_contains("!doc.querySelector('[data-pg-form-saved]') && Array", $source, 'a page that says the form was stored');
	pg_assert_contains("' data-pg-form-saved data-done=", form_keeper_source('includes/api/app_new_view.php'), 'the sheet with a new key says so');
	pg_assert_contains('d-none" id="d_hook_form_error"', form_keeper_source('includes/api/app_drawer_view.php'), 'a box kept for later is what the screen has');
}

function test_form_keeper_is_wired_into_every_panel_screen()
{
	$keeper = form_keeper_source('assets/js/pg_form_keeper.js');
	$panel = form_keeper_source('assets/js/backend.src.js');
	$state = form_keeper_source('session_state.php');

	pg_assert_contains('assets/js/pg_form_keeper.js', form_keeper_source('includes/asset_lists/js/backend.txt'), 'in the panel bundle');
	pg_assert_contains("root.addEventListener('beforeunload'", $keeper, 'leaving asks');
	pg_assert_contains('window.pgSubmitGuardForget = ', $panel, 'a save held back can be pressed again at once');
	pg_assert_contains('unsaved: unsaved };', $panel, 'the settings dialog tells its unsaved pane');
	pg_assert_contains('renew: renew', form_keeper_source('assets/js/pg_token_retry.js'), 'the token renewal is offered to a form');
	pg_assert_contains("'user' => \$user", $state, 'who is signed in');

	foreach (array('title', 'ended', 'other', 'offline', 'sign_in', 'again', 'stay', 'unsaved', 'drop', 'discard', 'edit') as $text) {
		pg_assert_contains("'" . $text . "' => lang(", $state, 'the sentence ' . $text);
	}
}

function test_form_keeper_workspace_drawers_ask_and_save_once()
{
	$source = form_keeper_source('assets/js/workspace.js');

	pg_assert_contains('window.pgFormKeeper.guardWindow(node, {', $source, 'a drawer with a form asks before it drops a typed text');
	pg_assert_contains("querySelectorAll('dialog.ws-wt-drawer')", form_keeper_source('assets/js/workspace_wtable_grid.js'), 'the drawers of a Data table ask too');
	pg_assert_contains('window.pgFormKeeper.windowDone(node);', $source, 'a drawer the screen closes after its save does not ask');

	foreach (array('ws-task-drawer', 'ws-poll-form', 'ws-event-form', 'ws-mail-compose', 'ws-plan-drawer') as $id) {
		pg_assert_contains("'" . $id . "'", substr($source, (int) strpos($source, 'var OFFCANVAS_FORMS'), 600), $id . ' is one of them');
	}

	$start = (int) strpos($source, '    var saves = {};');
	$code = substr($source, $start, (int) strpos($source, '    function apiSend(') - $start);
	$got = form_keeper_node('
		var sent = [];
		function apiSend(action, data) {
			sent.push(action + data.t);
			return data.fail ? Promise.reject(new Error("no")) : Promise.resolve(data.t);
		}
		' . $code . '
		var quiet = function () {};
		(async function () {
			apiSave("a_save", { t: 1 }); apiSave("a_save", { t: 1 });
			await apiSave("a_save", { t: 1 });
			await apiSave("a_save", { t: 1 });
			await apiSave("a_save", { t: 2 });
			await apiSave("a_save", { t: 1 });
			await apiSave("b_save", { t: 1, fail: 1 }).catch(quiet);
			await apiSave("b_save", { t: 1, fail: 1 }).catch(quiet);
			console.log(JSON.stringify(sent));
			process.exit(0);
		}());');

	if ($got === null) {
		return;
	}

	pg_assert_same(array('a_save1', 'a_save2', 'a_save1', 'b_save1', 'b_save1'), $got, 'the same save goes out once, a different one and a refused one again');
}

function test_form_keeper_notes_and_settings_keep_a_failed_save()
{
	$notes = form_keeper_source('assets/js/workspace.js');
	$panel = form_keeper_source('assets/js/backend.src.js');
	$start = (int) strpos($panel, "url: endpoint,\n            method: 'POST'");
	$send = substr($panel, $start, (int) strpos($panel, 'function spot(', $start) - $start);

	pg_assert_contains('if (current && dirty && unreached && editable()) {', $notes, 'a note whose save failed asks before the page is left');
	pg_assert_contains('window.pgFormKeeper.maySend(', $panel, 'the settings dialog asks whether a save can go out');
	pg_assert_true($start > 0 && strpos($send, 'expired(xhr)') === false, 'a refused settings save does not load the page again over the typed values');
}

// A drawer's typed text is guarded, but not against the send of its own form.
function test_form_keeper_window_form_sent()
{
	$source = form_keeper_source('assets/js/pg_form_keeper.js');
	$typed = substr($source, (int) strpos($source, 'function windowTyped('), 900);

	pg_assert_contains('record(control.form).sent', $typed, 'a form just sent is not unsaved work');
	pg_assert_contains('!sent && node.contains(control)', $typed);
}
