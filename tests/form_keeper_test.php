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

// A script that fails in Node answers null as well, so a test asks this.
function form_keeper_has_node()
{
	return trim((string) @shell_exec('command -v node 2>/dev/null')) !== '';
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

	pg_assert_contains('(cameBack() || (boxes.length && answersSend(', $source, 'the mark of a refused save asks for an error that is told');
	pg_assert_contains("box.closest('.d-none, [hidden]')", $source);
	pg_assert_contains("doc.querySelector('[data-pg-form-saved]') ? [] : Array", $source, 'a page that says the form was stored');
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
	$start = (int) strpos($panel, "url: endpoint,\n                method: 'POST'");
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

// After a refused save only the form that was sent counts as unsaved. It is
// found again on the page drawn anew by its marks (#20345).
function test_form_keeper_finds_the_refused_form_again()
{
	$got = form_keeper_node('
		var c = function (name, value, type) { return { name: name, type: type || "hidden", value: value }; };
		var row = function (id, more) { return K.markOf({ id: "", to: "/p/erp_x.php", controls: [c("token", "t" + Math.random()), c("id", id), c("act", "save")].concat(more || []) }); };
		var own = function (id, to) { return K.markOf({ id: id, to: to || "/p/api_settings.php", controls: [c("save", "Create", "submit")] }); };
		var button = function (name) { return K.markOf({ id: "", to: "/p/view_order.php", controls: [c("id", "7"), c(name, "1", "submit")] }); };
		var sent = function (marks, i) { return JSON.parse(JSON.stringify(K.sentMark(marks, i))); };
		var find = function (before, i, now) { return K.refusedForms(sent(before, i), now.map(function (mark) { return { mark: mark, shown: true, near: false }; })); };
		var out = {};

		out.id = find([own("a"), own("n_form")], 1, [own("n_form"), own("a"), own("b")]);
		out.button = find([button("mark_paid"), button("undo")], 1, [button("mark_paid"), button("undo")]);
		out.row = find([row("5"), row("6"), row("7")], 1, [row("5"), row("6"), row("7")]);
		out.row_moved = find([row("5"), row("6")], 0, [row("9"), row("6"), row("5")]);
		out.row_gone = find([row("5"), row("6"), row("7")], 0, [row("6"), row("7")]);
		out.one_left = find([row("5"), row("6")], 0, [row("6"), own("a")]);
		out.common_changed = find([row("5", [c("send_to", "/a")]), row("6", [c("send_to", "/a")])], 1, [row("5", [c("send_to", "")]), row("6", [c("send_to", "")])]);
		out.own_changed = find([row("5", [c("was", "1")]), own("a")], 0, [own("a"), row("5", [c("was", "2")])]);
		out.twins = find([row("5"), row("5")], 1, [own("a"), row("5"), row("5")]);
		out.twin_gone = find([row("5"), row("5"), row("5")], 1, [row("5"), row("5")]);
		out.single = find([row("5"), row("6")], 0, [own("z")]);
		console.log(JSON.stringify(out));');

	if (!form_keeper_has_node()) {
		return;
	}

	pg_assert_same(array(
		'id' => array(0),
		'button' => array(1),
		'row' => array(1),
		'row_moved' => array(2),
		'row_gone' => array(),
		'one_left' => array(),
		'common_changed' => array(1),
		'own_changed' => array(1),
		'twins' => array(2),
		'twin_gone' => array(),
		'single' => array(0),
	), $got, 'by its id, its button, its fixed values, its place among equals; a row that is gone marks no other row; the only form of a page is the one');
}

function test_form_keeper_falls_back_to_the_form_beside_the_error()
{
	$got = form_keeper_node('
		var form = function (id, shown, near) { return { mark: K.markOf({ id: id, to: "/p/x.php", controls: [] }), shown: shown, near: near }; };
		var gone = K.sentMark([form("gone").mark, form("a").mark], 0);
		console.log(JSON.stringify([
			K.refusedForms(gone, [form("a", true, false), form("b", true, true), form("c", false, true)]),
			K.refusedForms(gone, [form("a", true, false), form("b", true, false)]),
			K.refusedForms(gone, [])
		]));');

	if (form_keeper_has_node()) {
		pg_assert_same(array(array(1), array(), array()), $got, 'shown and beside the error, else none');
	}
}

// What is kept in the browser holds names and digests, no value.
function test_form_keeper_stores_no_value_of_a_field()
{
	$got = form_keeper_node('
		var mark = K.markOf({ id: "f", to: "/p/x.php?q=Zurich", controls: [
			{ name: "token", type: "hidden", value: "TOKENVALUE" },
			{ name: "note", type: "text", value: "TYPEDTEXT" },
			{ name: "pass", type: "password", value: "SECRETWORD" },
			{ name: "mirror", type: "hidden", value: "MIRROREDTEXT" }
		] });
		var kept = JSON.stringify(K.sentMark([mark], 0));
		console.log(JSON.stringify([/TOKENVALUE|TYPEDTEXT|SECRETWORD|MIRROREDTEXT|Zurich|token|note|pass/.test(kept), kept.indexOf("mirror") !== -1]));');

	if (form_keeper_has_node()) {
		pg_assert_same(array(false, true), $got);
	}
}

// A mark left by a download, or a tab closed on its send, meets a later
// visit to the same address: only the page the send itself opened answers it.
function test_form_keeper_tells_the_answer_of_a_send_from_a_later_visit()
{
	$got = form_keeper_node('
		var now = 1800000000000;
		console.log(JSON.stringify([
			K.answersSend(now, now + 40, 0),
			K.answersSend(now, now + 95000, 94800),
			K.answersSend(now, now + 95000, 300),
			K.answersSend(undefined, now, 0)
		]));');

	if (form_keeper_has_node()) {
		pg_assert_same(array(true, true, false, false), $got, 'at once, after a slow server, a visit later on, a mark without a time');
	}
}

// A form nobody typed in (the Backup Manager's list) is held for the same
// button alone; typed work goes once, whichever button sends it.
function test_form_keeper_holds_the_same_button()
{
	$got = form_keeper_node('
		var one = {}, two = {}, list = { until: 1000, pressed: one }, typed = { until: 1000, pressed: null };
		console.log(JSON.stringify([
			K.holds(list, one, 500), K.holds(list, two, 500), K.holds(list, null, 500), K.holds(list, one, 1000),
			K.holds(typed, one, 500), K.holds(typed, two, 500), K.holds(typed, two, 1000)
		]));');

	if (!form_keeper_has_node()) {
		return;
	}

	pg_assert_same(array(true, false, true, false, true, true, false), $got);
}

// A download leaves the page where it is: its button is free once the file has
// begun. Typed work is not, a file of another tab leaves the same cookie.
function test_form_keeper_frees_the_button_of_a_download()
{
	$js = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_form_keeper.js');
	pg_assert_contains("addEventListener('pg:file-came'", $js);
	// "last" is null after a form nobody changed, the very one to be freed.
	pg_assert_contains('fileCame(record(held)) && root.pgSubmitGuardForget', $js);
	pg_assert_contains('root.pgSubmitGuardForget(held);', $js, 'the guard of a double press lets go too');
	pg_assert_same(2, preg_match_all('/it\.until = Date\.now\(\) \+ HOLD_MS;\s+held = form;/', $js), 'both sends name the form');

	$got = form_keeper_node('
		var one = {}, list = { until: 1000, pressed: one }, typed = { until: 1000, pressed: null };
		var freed = [K.fileCame(list), K.fileCame(typed), K.fileCame(null)];
		console.log(JSON.stringify([K.holds(list, one, 500), K.holds(typed, one, 500)].concat(freed)));');

	if (!form_keeper_has_node()) {
		return;
	}

	pg_assert_same(array(false, true, true, false, false), $got);
}

// Ticked rows make a list's form changed; a button that only fetches a file
// for them is remembered all the same, so its file frees it.
function test_form_keeper_remembers_a_file_button_of_a_ticked_list()
{
	$got = form_keeper_node('
		var button = function (file) { return { hasAttribute: function (name) { return file && (name === "data-pg-file"); } }; };
		var file = button(true), save = button(false);
		console.log(JSON.stringify([K.pressedBy(file, true) === file, K.pressedBy(save, true), K.pressedBy(save, false) === save, K.pressedBy(null, false)]));');

	pg_assert_contains('value="bulk_zpl" data-pg-file ', pg_test_read_source(PG_FUNCTIONS_DIR . '/view_orders.php'));

	if (form_keeper_has_node()) {
		pg_assert_same(array(true, null, true, null), $got);
	}
}

// A button of a form nobody typed in (Mark as shipped) goes out at once, but
// not without a connection: the browser's own error page would take the
// place of the screen, with no address bar in an installed panel.
function test_form_keeper_asks_first_without_a_connection()
{
	$got = form_keeper_node('
		console.log(JSON.stringify([
			K.asksFirst("s", true, true), K.asksFirst("s", false, true),
			K.asksFirst("s", false, false), K.asksFirst("s", true, false),
			K.asksFirst("", true, false)
		]));');

	if (!form_keeper_has_node()) {
		return;
	}

	pg_assert_same(array(true, false, true, true, false), $got, 'typed work always asks, the rest only without a connection, nothing without an address to ask');
	pg_assert_contains('asksFirst(stateUrl, changed(form), root.navigator.onLine !== false)', form_keeper_source('assets/js/pg_form_keeper.js'), 'the submit asks it');
}
