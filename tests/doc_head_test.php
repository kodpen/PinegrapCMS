<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The document head (assets/js/pg_doc_head.js, window.pgDocHead): the
 * menu's groups and order, the one-row menu, the save state's words, the
 * time since a save, a renamed name made clean, the main button's look; the
 * words the script asks for printed by pg_doc_head_words(); the Design
 * examples pattern. The script parts run in Node; skipped where Node cannot
 * run.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/look_examples.php');

// Runs `$code` in Node with window.pgDocHead loaded as D (no document, so
// nothing is mounted); its `out` comes back decoded. Null without Node.
function doc_head_test_node($code)
{
	if (!function_exists('exec')) {
		return null;
	}

	$out = array();
	$status = 1;
	@exec('node --version 2>&1', $out, $status);

	if ($status !== 0) {
		return null;
	}

	$script = "var window = {}, document = { documentElement: { lang: 'en' } };\n"
		. file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_dates.js') . "\n"
		. file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_doc_head.js') . "\n"
		. "var D = window.pgDocHead, out = null;\n"
		. $code . "\n"
		. 'console.log(JSON.stringify(out));';

	$file = @tempnam(sys_get_temp_dir(), 'pgdochead');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $status);
	@unlink($file);

	pg_assert_same(0, $status, 'the Node script runs: ' . implode("\n", array_slice($out, 0, 8)));

	return json_decode(implode("\n", $out), true);
}

function test_doc_head_menu_groups_in_their_order()
{
	$out = doc_head_test_node('
		var f = function () {};
		out = D.menuGroups({ "delete": f, help: f, own: [{ icon: "bi-x", label: "Columns", onClick: f }], print: f, copyLink: f, open: f, versions: { onClick: f, count: 3 } }).map(function (g) {
			return g.map(function (r) { return [r.key, r.label, r.danger, r.count, typeof r.run]; });
		});');

	if ($out === null) {
		return;
	}

	pg_assert_same(array(
		array(array('open', 'Open in a new tab', false, null, 'function')),
		array(array('copyLink', 'Copy link', false, null, 'function')),
		array(array('print', 'Print', false, null, 'function')),
		array(array('versions', 'Versions', false, 3, 'function')),
		array(array('own0', 'Columns', false, null, 'function')),
		array(array('help', 'Help', false, null, 'function'), array('delete', 'Delete', true, null, 'function')),
	), $out, 'groups in the fixed order, a group with no row left out, Delete last and in rose');
}

function test_doc_head_menu_phone_rows_first_and_one_row_menu()
{
	$out = doc_head_test_node('
		var f = function () {};
		var phone = D.menuGroups({ download: f }, [{ key: "undo", label: "Undo" }, { key: "redo", label: "Redo" }]);
		out = {
			phone: phone.map(function (g) { return g.map(function (r) { return r.key; }); }),
			single: D.singleRow(D.menuGroups({ help: f })).key,
			two: D.singleRow(D.menuGroups({ help: f, "delete": f })),
			none: D.singleRow(D.menuGroups({})),
			empty: D.menuGroups(null).length
		};');

	if ($out === null) {
		return;
	}

	pg_assert_same(array(array('undo', 'redo'), array('download')), $out['phone'], 'on a phone Undo and Redo come first');
	pg_assert_same('help', $out['single'], 'a menu of one row stands as that row');
	pg_assert_same(null, $out['two'], 'two rows are a menu');
	pg_assert_same(null, $out['none'], 'no row, no button');
	pg_assert_same(0, $out['empty'], 'no menu, no group');
}

function test_doc_head_state_words()
{
	$out = doc_head_test_node('
		var now = Date.UTC(2026, 10, 28, 12, 0, 0);
		var w = { "Saved": "Kaydedildi", "{var:1} min ago": "{var:1} dk önce" };
		out = {
			saving: D.stateView("saving", null, now),
			saved: D.stateView("saved", { time: now - 30000 }, now).text,
			agoNow: D.stateView("saved", { time: now - 30000, ago: true }, now).text,
			agoTwo: D.stateView("saved", { time: now - 125000, ago: true }, now, w).text,
			unsaved: D.stateView("unsaved", null, now),
			failed: D.stateView("failed", { reason: "The connection was lost." }, now),
			none: D.stateView(null, null, now),
			unknown: D.stateView("busy", null, now)
		};');

	if ($out === null) {
		return;
	}

	pg_assert_same(array('state' => 'saving', 'text' => 'Saving…', 'title' => 'Saving…'), $out['saving'], 'saving');
	pg_assert_same('Saved', $out['saved'], 'saved, without the time unless asked');
	pg_assert_same('Saved · Just now', $out['agoNow'], 'under a minute: Just now');
	pg_assert_same('Kaydedildi · 2 dk önce', $out['agoTwo'], 'minutes, in the given words');
	pg_assert_same('Unsaved changes', $out['unsaved']['text'], 'unsaved');
	pg_assert_same(array('state' => 'failed', 'text' => 'Could not save', 'title' => 'The connection was lost.'), $out['failed'], 'the reason is the tooltip');
	pg_assert_same(null, $out['none'], 'a view-only window shows none');
	pg_assert_same(null, $out['unknown'], 'an unknown state shows none');
}

function test_doc_head_name_and_main_button()
{
	$out = doc_head_test_node('
		out = {
			clean: D.cleanName("  Launch \n  plan  ", "Old"),
			empty: D.cleanName("   ", "Old"),
			optional: D.cleanName("   ", "Old", true),
			fill: D.mainClass({ label: "Save" }),
			quiet: D.mainClass({ style: "quiet" }),
			word: D.word("Saved", { Saved: "Kaydedildi" }),
			key: D.word("Unknown word")
		};');

	if ($out === null) {
		return;
	}

	pg_assert_same('Launch plan', $out['clean'], 'spaces trimmed and made one');
	pg_assert_same('Old', $out['empty'], 'an empty name keeps the one before');
	pg_assert_same('', $out['optional'], 'an optional name (a block\'s title) can be emptied');
	pg_assert_same('pg-button pg-button-fill pg-button-sm pg-doc-head-main', $out['fill'], 'Save and New row are filled');
	pg_assert_same('pg-button pg-button-quiet pg-button-sm pg-doc-head-main', $out['quiet'], 'the edit door is quiet');
	pg_assert_same('Kaydedildi', $out['word'], 'the caller\'s words first');
	pg_assert_same('Unknown word', $out['key'], 'a missing word shows its key');
}

function test_doc_head_words_cover_the_script()
{
	$js = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_doc_head.js');
	$words = pg_doc_head_words();

	preg_match_all("/DH\\.word\\('([^']+)'/", $js, $asked);
	preg_match_all("/\\['bi-[a-z0-9-]+', '([^']+)'\\]/", $js, $rows);
	preg_match_all("/^\\s+[a-z]+: '([^']+)',?$/m", substr($js, strpos($js, 'DH.STATES'), 300), $states);

	$all = array_unique(array_merge($asked[1], $rows[1], $states[1]));

	pg_assert_true(count($all) >= 20, 'the scan finds the words');

	foreach ($all as $key) {
		pg_assert_true(isset($words[$key]), $key . ' is printed by pg_doc_head_words()');
	}

	pg_assert_contains('window.pgDocHeadWords = ', pg_doc_head_includes(), 'the page gets the words');
	pg_assert_same('', pg_doc_head_includes(), 'once per page');
}

function test_doc_head_example_pattern()
{
	$pattern = pg_look_examples_doc_head_pattern();

	pg_assert_true(!empty($pattern['phone']), 'the phone pane draws it');
	preg_match_all('/data-pg-doc-head="([^"]+)"/', $pattern['html'], $hosts);
	pg_assert_same(6, count($hosts[1]), 'a note, a table, the canvas, a Word and an Excel file, Quick Look');

	foreach ($hosts[1] as $json) {
		$options = json_decode(html_entity_decode($json, ENT_QUOTES, 'UTF-8'), true);
		pg_assert_true(is_array($options) && $options['name'] !== '', 'each host holds its options as JSON');
	}

	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/design_examples.php');
	pg_assert_same(2, substr_count($screen, 'pg_doc_head_includes()'), 'both pages print the script');
}

// The meta is cut first on a narrow head (My Notes' "Last changed by …"):
// its whole text stays readable as its tooltip.
function test_doc_head_meta_keeps_its_text_as_tooltip()
{
	$script = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_doc_head.js');

	pg_assert_contains('metaNode.title = metaNode.textContent;', $script);
}

// Leaving the name field by a click elsewhere keeps the new name and lets
// the click's own target keep the focus: only Enter and Escape hand it back
// to the name.
function test_doc_head_rename_blur_leaves_the_focus_where_it_went()
{
	$script = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_doc_head.js');

	pg_assert_contains('finish(true, false);', $script, 'blur ends the rename without taking the focus back');
	pg_assert_contains('if (refocus) {', $script, 'only a key hands the focus back to the name');
}

// "Saved · 09:12" read as today for a note last saved days ago (My Notes
// times an opened note by its last change): the clock alone stands only for
// the same day, another day carries its date.
function test_doc_head_ago_names_another_day()
{
	$out = doc_head_test_node('
		var now = new Date(2026, 10, 29, 12, 0).getTime();
		out = {
			today: D.ago(new Date(2026, 10, 29, 9, 12).getTime(), now),
			before: D.ago(new Date(2026, 10, 26, 9, 12).getTime(), now),
			lastYear: D.ago(new Date(2025, 10, 26, 9, 12).getTime(), now)
		};
	');

	if ($out === null) {
		return;
	}

	pg_assert_same('09:12', $out['today'], 'the same day: the clock time');
	pg_assert_true($out['before'] !== '09:12' && substr($out['before'], -5) === '09:12', 'another day: its date before the clock time');
	pg_assert_true(strpos($out['lastYear'], '2025') !== false, 'another year: the year too');
}

// A key pressed on a row of the open menu is the menu's: the Artifact
// Canvas took Delete as "remove the selected layer" and the arrows as a
// nudge while the phone's "⋯" was open.
function test_doc_head_menu_keys_stay_in_the_menu()
{
	$script = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_doc_head.js');

	pg_assert_contains("onRow && event.key !== 'Tab'", $script, 'a row\'s key does not reach the window behind');
}

// Enter that picks a word in an input method (Japanese, Chinese) is the
// method's: it saved the half-typed name and closed the field.
function test_doc_head_rename_waits_for_the_input_method()
{
	$script = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_doc_head.js');

	pg_assert_contains('event.isComposing || event.keyCode === 229', $script, 'a key inside a composition does not end the rename');
}

// The head's name field keeps the window's length limit: a Data table
// renamed there past its 120 characters was refused after the page came
// back, where its "Name and description" field stops at them.
function test_doc_head_rename_keeps_the_length_limit()
{
	$script = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_doc_head.js');
	$table = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_wtable_head.js');
	$notes = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_channel_notes.js');

	pg_assert_contains('nameInput.maxLength = o.nameMax;', $script, 'the field takes nameMax');
	pg_assert_contains('head.nameMax = nameField.maxLength;', $table, 'a Data table gives its name field\'s limit');
	pg_assert_contains('nameMax: 200,', $notes, 'a channel note gives its title\'s limit');
}

// Tab out of the open menu left it open over the window, its rows no longer
// where the focus was: once the focus has left the menu, it closes.
function test_doc_head_menu_closes_when_tab_leaves_it()
{
	$script = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_doc_head.js');

	pg_assert_contains('if (!menuNode.contains(window.document.activeElement)) {', $script, 'Tab that leaves the menu closes it');
}

// Escape with the menu open and the focus on "⋯" itself (a phone's menu of
// Undo and Redo with nothing to undo yet: no row takes the focus) went past
// the menu to the window: a channel note's Edit asked to discard while the
// menu stayed open. The keys are heard on "⋯" and its menu together.
function test_doc_head_menu_escape_from_the_more_button()
{
	$script = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_doc_head.js');

	pg_assert_contains("moreWrap.addEventListener('keydown', onKey);", $script, 'the keys are heard on the button and the menu');
	pg_assert_contains("moreWrap.removeEventListener('keydown', onKey);", $script, 'and let go once closed');
	pg_assert_false(strpos($script, "menuNode.addEventListener('keydown', onKey);") !== false, 'not on the menu alone');
}

// On a phone the window's own controls stand in the "⋯" menu. One that acts
// (the canvas's Versions, Data, Languages, Present) left the menu open over
// the drawer or dialog it opened; one that works inside the menu (a field, a
// switch, a button with its own popover: Import, "Filter") keeps it open.
function test_doc_head_slot_press_closes_the_menu_unless_it_works_inside_it()
{
	$out = doc_head_test_node('
		var root = { tagName: "DIV", parentNode: null, getAttribute: function () { return null; } };
		function node(tag, attrs, parent) {
			attrs = attrs || {};
			return {
				tagName: tag,
				disabled: !!attrs.disabled,
				parentNode: parent || root,
				getAttribute: function (name) { return attrs[name] === undefined ? null : attrs[name]; }
			};
		}
		var importWrap = node("DIV");
		var importMenu = node("DIV", { role: "menu" }, importWrap);
		var filterBox = node("DIV", { role: "dialog" });
		out = {
			versions: D.slotCloses(node("BUTTON", { "aria-pressed": "false" }), root),
			icon: D.slotCloses(node("path", {}, node("svg", {}, node("BUTTON"))), root),
			data: D.slotCloses(node("BUTTON", { "aria-haspopup": "dialog" }), root),
			view: D.slotCloses(node("I", {}, node("A", { href: "?view=board" })), root),
			importRow: D.slotCloses(node("BUTTON", { role: "menuitem" }, importMenu), root),
			importButton: D.slotCloses(node("BUTTON", { "aria-haspopup": "menu", "aria-expanded": "false" }, importWrap), root),
			filterOpen: D.slotCloses(node("BUTTON", { "aria-expanded": "true" }), root),
			filterApply: D.slotCloses(node("BUTTON", {}, filterBox), root),
			field: D.slotCloses(node("INPUT"), root),
			label: D.slotCloses(node("LABEL"), root),
			select: D.slotCloses(node("SELECT"), root),
			toggle: D.slotCloses(node("BUTTON", { role: "switch" }), root),
			off: D.slotCloses(node("BUTTON", { "aria-disabled": "true" }), root),
			disabled: D.slotCloses(node("BUTTON", { disabled: true }), root),
			gap: D.slotCloses(node("SPAN"), root),
			itself: D.slotCloses(root, root)
		};');

	if ($out === null) {
		return;
	}

	foreach (array('versions', 'icon', 'data', 'view', 'importRow') as $key) {
		pg_assert_same(true, $out[$key], $key . ' closes the menu');
	}

	foreach (array('importButton', 'filterOpen', 'filterApply', 'field', 'label', 'select', 'toggle', 'off', 'disabled', 'gap', 'itself') as $key) {
		pg_assert_same(false, $out[$key], $key . ' keeps the menu open');
	}
}

// The menu closes before the control's own handler runs, with the focus on
// "⋯": a dialog the control opens then hands the focus back to a button that
// can be seen, not to the one hidden with the slot.
function test_doc_head_slot_press_leaves_the_focus_on_the_more_button()
{
	$script = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_doc_head.js');

	pg_assert_contains("holder.addEventListener('click', onSlotPress, true);", $script, 'heard before the control\'s handler');
	pg_assert_contains('DH.slotCloses(event.target, event.currentTarget)', $script, 'from the box around the slot: a slot may be one button (Save as data)');
	pg_assert_contains('handFocusOn(control);', $script, 'a hidden slot control hands a returned focus to "⋯"');
}

// Escape in an open popover of the slot (Import's menu, the Filter box) is
// the popover's, and so are the arrows in a field: the head closed "⋯" with
// the popover still open in it, and an arrow left the field.
function test_doc_head_menu_leaves_the_slot_its_keys()
{
	$script = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_doc_head.js');

	pg_assert_contains("inSlot && event.key === 'Escape' && o.slot.querySelector('[aria-expanded=\"true\"]')", $script, 'the popover closes first');
	pg_assert_contains("inSlot && event.key !== 'Escape' && event.key !== 'Tab' && DH.isField(event.target)", $script, 'a field keeps its arrows');
}
