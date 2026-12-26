<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the notes lock on the My Notes screen
 * (assets/js/workspace_note_lock.js, window.PGWsNoteLock.pure): which notes
 * are behind the lock, the PIN's shape, when an open lock runs out and the
 * minutes of a pause; and that the script, its texts and its hooks are in
 * place. The Node parts are skipped where Node cannot run.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Runs $body against the script in Node and answers what it printed as JSON;
// null when Node cannot run.
function workspace_note_lock_js_test_node($body)
{
	if (!function_exists('exec')) {
		return null;
	}

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	$script = "var window = {};\n" . file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_note_lock.js') . "\n"
		. "var P = window.PGWsNoteLock.pure;\n"
		. 'console.log(JSON.stringify((function () {' . $body . '}())));';

	$file = @tempnam(sys_get_temp_dir(), 'pglock');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	pg_assert_same(0, $code, 'the Node script runs: ' . implode("\n", array_slice($out, 0, 8)));

	// The last line: a script that waits prints its answer after the body's.
	return json_decode((string) end($out), true);
}

// Enter in a field presses the dialog's button; the choice of the time keeps
// its own Enter, and an input method's Enter ends the word it composes.
function test_workspace_note_lock_js_enter_presses_the_button()
{
	$result = workspace_note_lock_js_test_node('
		var pin = { tagName: "INPUT" };
		return [
			{ key: "Enter", target: pin },
			{ key: "Enter", target: { tagName: "SELECT" } },
			{ key: "a", target: pin },
			{ key: "Enter", target: pin, isComposing: true },
			{ key: "Enter", target: pin, keyCode: 229 },
			{ key: "Enter", target: pin, repeat: true },
			{ key: "Enter", target: pin, ctrlKey: true }
		].map(P.pressesOk);');

	if ($result === null) {
		return;
	}

	pg_assert_same(array(true, false, false, false, false, false, false), $result);
}

function test_workspace_note_lock_js_behind()
{
	$result = workspace_note_lock_js_test_node('
		return [
			P.behind({ locked: true }),
			P.behind({ lock_group: true }),
			P.behind({ locked: false, lock_group: false }),
			P.behind({}),
			P.behind(null)
		];
	');

	if ($result === null) {
		return;
	}

	pg_assert_same(array(true, true, false, false, false), $result, 'an own locked note or one in a locked group');
}

function test_workspace_note_lock_js_pin_shape()
{
	$result = workspace_note_lock_js_test_node('
		return ["1234", "12345678", "123", "123456789", "12a4", "", null, 1234, " 1234"].map(P.pinOk);
	');

	if ($result === null) {
		return;
	}

	pg_assert_same(array(true, true, false, false, false, false, false, true, false), $result, '4 to 8 digits, as the server takes them');
}

function test_workspace_note_lock_js_expired()
{
	$result = workspace_note_lock_js_test_node('
		var minute = 60000;
		return {
			five_in: P.expired(5, 0, 4 * minute),
			five_out: P.expired(5, 0, 5 * minute),
			every_time: P.expired(P.EVERY_TIME, 0, 999 * minute),
			sign_out: P.expired(P.UNTIL_SIGN_OUT, 0, 99999 * minute),
			text: P.expired("1", 0, minute)
		};
	');

	if ($result === null) {
		return;
	}

	pg_assert_same(false, $result['five_in'], 'used within the time: still open');
	pg_assert_same(true, $result['five_out'], 'the time passed with nothing done: shut');
	pg_assert_same(false, $result['every_time'], 'every time: the server asks for any other note');
	pg_assert_same(false, $result['sign_out'], 'until sign-out never runs out here');
	pg_assert_same(true, $result['text'], 'minutes as text count too');
}

function test_workspace_note_lock_js_wait_minutes()
{
	$result = workspace_note_lock_js_test_node('return [P.waitMinutes(0), P.waitMinutes(59), P.waitMinutes(60), P.waitMinutes(61), P.waitMinutes(900)];');

	if ($result === null) {
		return;
	}

	pg_assert_same(array(1, 1, 1, 2, 15), $result, 'whole minutes, rounded up, at least one');
}

function test_workspace_note_lock_js_bundled_with_texts()
{
	$bundles = pg_js_bundles();
	$list = $bundles['assets/js/workspace.min.js'];
	$lock = array_search('assets/js/workspace_note_lock.js', $list, true);

	pg_assert_true($lock !== false, 'the lock script is bundled');
	pg_assert_true($lock < array_search('assets/js/workspace.js', $list, true), 'before workspace.js');

	$strings = ws_note_lock_js_strings();
	preg_match_all("/kit\\.t\\('(nlock_[a-z_]+)'/", file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_note_lock.js'), $used);
	preg_match_all("/t\\('(nlock_[a-z_]+)'/", file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace.js'), $used_screen);

	foreach (array_unique(array_merge($used[1], $used_screen[1])) as $key) {
		pg_assert_true(isset($strings[$key]), 'the text ' . $key . ' is sent to the screen');
	}
}

function test_workspace_note_lock_js_asks_pin()
{
	$result = workspace_note_lock_js_test_node('return ["note_locked", "pin", "wait", "confirm", "", null, undefined].map(P.asksPin);');

	if ($result === null) {
		return;
	}

	// Unlock with the lock closed is refused with code note_locked
	// (ws_note_lock_unlock_proof()); a wrong PIN typed with it with pin.
	pg_assert_same(array(true, true, false, false, false, false, false), $result, 'Unlock asks for the PIN when the lock is closed');
}

function test_workspace_note_lock_js_open_after_new_pin()
{
	$result = workspace_note_lock_js_test_node('
		return [
			P.openAfterNewPin(P.EVERY_TIME, 12),
			P.openAfterNewPin("0", 12),
			P.openAfterNewPin(P.EVERY_TIME, 0),
			P.openAfterNewPin(5, 12),
			P.openAfterNewPin(P.UNTIL_SIGN_OUT, 12),
			P.openAfterNewPin(undefined, 12)
		];
	');

	if ($result === null) {
		return;
	}

	// A new PIN opens the lock for the list (note 0); "every time" holds
	// only for what it was opened for, so the note is opened with the PIN.
	pg_assert_same(array(true, true, false, false, false, false), $result, 'a note asked for under "every time" is opened with the new PIN');
}

function test_workspace_note_lock_js_group_menu_offers_lock()
{
	$groups = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_note_groups.js');
	$start = strpos($groups, 'function groupMenu(');
	$menu = substr($groups, $start, strpos($groups, 'function folder(') - $start);

	pg_assert_true(strpos($menu, 'ctx.groupMenuExtra') !== false, 'an own group\'s menu takes Lock / Unlock and Share the group (groupMenuExtra)');
	pg_assert_true(strpos(file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace.js'), 'groupMenuExtra: function (group)') !== false, 'the screen hands groupMenuExtra over');
}

function test_workspace_note_lock_js_wait_said_in_dialogs()
{
	$script = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_note_lock.js');
	$start = strpos($script, 'function form(');
	$form = substr($script, $start, strpos($script, 'function setUp(') - $start);

	// The server's wait text always says 15 minutes; the dialogs say the
	// minutes left, as the pane does.
	pg_assert_true(strpos($form, 'reason(kit, error)') !== false, 'a refused dialog says the minutes of the pause left');
}

// A refused dialog stays open with what was typed: the reason is told in the
// open question, never in a second one opened while the first is closing.
function test_workspace_note_lock_js_refusal_keeps_the_dialog()
{
	$result = workspace_note_lock_js_test_node('
		var made = function () {
			return { children: [], attrs: {}, addEventListener: function () {}, setAttribute: function (k, v) { this.attrs[k] = v; }, appendChild: function (c) { this.children.push(c); c.parentNode = this; }, querySelector: function () { return null; } };
		};
		var asked = 0, said = [], closed = 0;
		var kit = {
			el: made,
			t: function (k) { return k; },
			ask: function (title, ok, danger, box, options) {
				asked++;
				made().appendChild(box);

				return options.run().then(null, function (error) {
					said.push(error.message);

					return options.run();
				}).then(function () { return true; });
			},
			askClosed: function () { closed++; return Promise.resolve(); }
		};
		var sent = 0;
		window.setTimeout = function () {};
		window.PGWsNoteLock.withPin({ kit: kit }, "title", "ok", function () {
			sent++;

			return (sent === 1) ? Promise.reject({ code: "pin", message: "That PIN is not right." }) : Promise.resolve({ done: 1 });
		}).then(function (data) {
			console.log(JSON.stringify([asked, said, closed, data]));
			process.exit(0);
		});

		return null;
	');

	if ($result === null) {
		return;
	}

	pg_assert_same(array(1, array('That PIN is not right.'), 1, array('done' => 1)), $result);
}
