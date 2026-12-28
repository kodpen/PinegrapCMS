<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Site Settings dialog's guard against password-manager fills
 * (assets/js/backend.src.js, pgSettingsModal) counts only a person: a
 * script's keydown, pointerdown, paste or drop is no gesture, a focus opens a
 * shut field only right after a trusted key or press, a focus alone makes no
 * fill the operator's (the shared rule: settings_drawer_autofill_test.php),
 * and the press that asked for a pane is forgotten once it is painted.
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

function settings_modal_autofill_test_dialog()
{
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/backend.src.js');
	$from = strpos($js, "var STORE = 'pg_settings_last_pane';");

	pg_assert_true($from !== false, 'the settings dialog is in backend.src.js');

	$end = strpos($js, 'return { ready: ready, open: open', (int) $from);

	return substr($js, (int) $from, ($end === false) ? 200000 : ($end - $from));
}

// The listener bound in the capture phase for one event, up to its close.
function settings_modal_autofill_test_listener($dialog, $event)
{
	// The gesture listeners follow the note saying a script's event is no
	// person; the dialog's Escape handler is a keydown listener of its own.
	$note = strpos($dialog, 'Only a trusted event is a person.');
	$at = ($note === false) ? false : strpos($dialog, "document.addEventListener('" . $event . "', function (event) {", $note);

	pg_assert_true($at !== false, $event . ' is listened on the document');

	$end = strpos($dialog, '}, true);', (int) $at);

	return substr($dialog, (int) $at, ($end === false) ? 2000 : ($end - $at));
}

function test_settings_modal_autofill_script_events_are_no_gesture()
{
	$dialog = settings_modal_autofill_test_dialog();

	foreach (array('pointerdown', 'keydown') as $event) {
		$listener = settings_modal_autofill_test_listener($dialog, $event);
		$guard = strpos($listener, 'if (!event.isTrusted) {');

		pg_assert_true($guard !== false, $event . ' from a script is ignored');
		pg_assert_true($guard < strpos($listener, 'unlatch(event.target);'), $event . ': before it opens a field');
		pg_assert_true($guard < strpos($listener, 'land(controlOf(event.target), '), $event . ': before it starts the clock');
	}

	$paste = strpos($dialog, "$(el).on('paste drop', function (event) {");
	pg_assert_true($paste !== false, 'paste and drop read their event');
	$body = substr($dialog, (int) $paste, 400);
	pg_assert_true(strpos($body, '!event.originalEvent.isTrusted') < strpos($body, 'gesture = Date.now();'), 'a paste or drop from a script is ignored');
}

function test_settings_modal_autofill_focus_opens_only_after_a_person()
{
	$listener = settings_modal_autofill_test_listener(settings_modal_autofill_test_dialog(), 'focusin');

	pg_assert_contains('((Date.now() - gesture) < 1200)', $listener, 'a focus right after a trusted gesture');
	pg_assert_contains('(gestureKey || !gestureControl || (gestureControl === control))', $listener, 'a key, or a press on this field or on no field');
	pg_assert_contains("if (led) {\n                unlatch(event.target);", $listener, 'only a led focus opens the field');
	pg_assert_false(strpos($listener, 'focusControl') !== false, 'a focus claims no field: a manager fills the field taking the focus (#13020)');
	pg_assert_true(!preg_match('/^\s{12}unlatch\(event\.target\);/m', $listener), 'no focus opens a field unconditionally');
}

function test_settings_modal_autofill_focus_alone_is_not_ownership()
{
	$dialog = settings_modal_autofill_test_dialog();
	$at = strpos($dialog, '    function sweep(');
	$sweep = substr($dialog, (int) $at, (int) strpos($dialog, "\n    function ", (int) $at + 10) - $at);

	pg_assert_contains('hand.typed = typed.has(control);', $sweep, 'the field a person\'s own input reached counts');
	pg_assert_contains('pgSettingsFill.owns(control, hand)', $sweep, 'the shared rule decides');
	pg_assert_false(strpos($sweep, 'document.activeElement') !== false, 'the focus alone makes no fill the operator\'s');
}

function test_settings_modal_autofill_pane_forgets_the_press_that_asked_for_it()
{
	$dialog = settings_modal_autofill_test_dialog();
	$hold = strpos($dialog, "baseline = snapshot();\n        hold();");

	pg_assert_true($hold !== false, 'the pane is held when it is painted');

	$after = substr($dialog, (int) $hold, 600);
	foreach (array('gesture = 0;', 'gestureControl = null;', 'gestureKey = false;', 'gestureWriter = false;', 'typed.clear();') as $reset) {
		pg_assert_contains($reset, $after, 'after the paint: ' . $reset);
	}
}

// A code field (Additional robots.txt Content, the site-wide JSON-LD, Panel
// CSS) is a CodeMirror editor over a hidden textarea. The guard holds only
// controls on screen, so an edit in the editor never counted as the
// operator's: Save stayed disabled when a code field was the only change, and
// SEO's "Block All Search Engines" wrote its rule into a pane that could not
// be saved.
function test_settings_modal_autofill_code_field_edit_is_the_operators()
{
	$dialog = settings_modal_autofill_test_dialog();

	foreach (array('keydown', 'beforeinput') as $event) {
		$listener = settings_modal_autofill_test_listener($dialog, $event);
		pg_assert_contains('if (event.isTrusted && inCodeField(event.target)) {', $listener, $event . ' in a code field\'s editor');
		pg_assert_contains('touched = true;', $listener, $event . ' in a code field marks the pane touched');
	}

	// A text area in a folded row or a drawer is shut as the pane is painted,
	// so it is not held either: typing in it left Save disabled.
	pg_assert_contains("(control.tagName === 'TEXTAREA') && form && (control.form === form) && heldSet && !heldSet.has(control)", $listener, 'an edit in a text area that is not held marks the pane touched');

	$at = strpos($dialog, 'window.pgSettingsAdopt = function (list) {');
	pg_assert_true($at !== false, 'the dialog publishes pgSettingsAdopt()');
	$adopt = substr($dialog, (int) $at, 1200);
	pg_assert_contains('if (control && (control.form === form)) {', $adopt, 'a control of the pane that is not held (a code field\'s textarea) is adopted too');
	pg_assert_contains('review();', $adopt, 'and the pane is reviewed, so Save follows');

	$seo = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/settings/seo.php');
	$block = strpos($seo, 'function pgRobotsNoIndex() {');
	pg_assert_contains('window.pgSettingsAdopt([textarea]);', substr($seo, (int) $block, 2500), 'Block All Search Engines says the rule it wrote is the operator\'s');
}
