<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for My Notes' list order and section labels
 * (assets/js/workspace_note_list.js): the order picked in the bar's "⋯"
 * (its pure part run in Node, skipped where Node cannot run), the rows drawn
 * as .pg-list-row with the chosen one tinted, the sections' group labels,
 * the text keys, and the script in its bundle.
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

function workspace_note_list_test_source($path)
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $path);
}

// Runs $body against the script in Node and answers what it printed as JSON;
// null when Node cannot run.
function workspace_note_list_test_node($body)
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

	$script = "var window = {};\n" . workspace_note_list_test_source('assets/js/workspace_note_list.js') . "\n"
		. "var L = window.PGWsNoteList;\n"
		. "function ids(notes) { return notes.map(function (note) { return note.id; }); }\n"
		. "var notes = [\n"
		. "  { id: 1, name: 'beta', updated_at: 300, created_at: 10 },\n"
		. "  { id: 2, name: 'Alpha', updated_at: 100, created_at: 30 },\n"
		. "  { id: 3, name: 'note 10', updated_at: 200, created_at: 20, pinned: 1 },\n"
		. "  { id: 4, name: 'note 9', updated_at: 200, created_at: 40 },\n"
		. "  { id: 5, name: 'alpha', updated_at: 50, created_at: 30 }\n"
		. "];\n"
		. 'console.log(JSON.stringify((function () {' . $body . '}())));';

	$file = @tempnam(sys_get_temp_dir(), 'pglist');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	pg_assert_same(0, $code, 'the Node script runs: ' . implode("\n", array_slice($out, 0, 8)));

	return json_decode(implode("\n", $out), true);
}

// Pinned notes first, then the order asked; the higher id breaks a tie, an
// unknown order is the server's own, and the list handed in is left as it is.
function test_workspace_note_list_order()
{
	$result = workspace_note_list_test_node('
		var before = ids(notes);

		return {
			changed: ids(L.order(notes, "changed", "en")),
			name: ids(L.order(notes, "name", "en")),
			created: ids(L.order(notes, "created", "en")),
			unknown: ids(L.order(notes, "size", "en")),
			none: ids(L.order(notes)),
			empty: L.order(null, "name", "en"),
			kept: ids(notes).join() === before.join()
		};
	');

	if ($result === null) {
		return;
	}

	pg_assert_same(array(3, 1, 4, 2, 5), $result['changed'], 'the newest change first, the pinned note above all');
	pg_assert_same(array(3, 5, 2, 1, 4), $result['name'], 'by name, case and numbers read as a person reads them; a tie to the higher id');
	pg_assert_same(array(3, 4, 5, 2, 1), $result['created'], 'the newest note first; a tie to the higher id');
	pg_assert_same($result['changed'], $result['unknown'], 'an unknown order is the last change');
	pg_assert_same($result['changed'], $result['none'], 'no order given is the last change');
	pg_assert_same(array(), $result['empty'], 'no notes, an empty list');
	pg_assert_true($result['kept'], 'the notes handed in keep their order');
}

// The screen opens on the note the address names, else the one last open
// while it is listed, else the first of the list as ordered (My notes, then
// Shared with me); deleting the open note opens the one after it, else the
// one before it.
function test_workspace_note_list_note_to_open()
{
	$result = workspace_note_list_test_node('
		var lists = { mine: notes.slice(0, 3), shared: notes.slice(3) };

		return {
			first: L.firstOpen(lists, 0, 0, "changed", "en"),
			byName: L.firstOpen(lists, 0, 0, "name", "en"),
			kept: L.firstOpen(lists, 0, 4, "changed", "en"),
			keptGone: L.firstOpen(lists, 0, 9, "changed", "en"),
			wanted: L.firstOpen(lists, 9, 4, "changed", "en"),
			wantedText: L.firstOpen(lists, "2", 0, "changed", "en"),
			none: L.firstOpen({ mine: [], shared: [] }, 0, 4, "changed", "en"),
			noLists: L.firstOpen(null, 0, 0),
			next: L.nextOpen(lists, 1, "changed", "en"),
			nextAcross: L.nextOpen(lists, 2, "changed", "en"),
			nextLast: L.nextOpen(lists, 5, "changed", "en"),
			nextByName: L.nextOpen(lists, 2, "name", "en"),
			nextUnknown: L.nextOpen(lists, 9, "changed", "en"),
			nextNone: L.nextOpen({ mine: [notes[0]], shared: [] }, 1, "changed", "en"),
			kept5: ids(lists.mine).concat(ids(lists.shared)).join()
		};
	');

	if ($result === null) {
		return;
	}

	pg_assert_same(3, $result['first'], 'nothing remembered: the first of the list, the pinned note');
	pg_assert_same(3, $result['byName'], 'the pinned note heads every order');
	pg_assert_same(4, $result['kept'], 'the note last open, a shared one');
	pg_assert_same(3, $result['keptGone'], 'the note last open is gone: the first of the list');
	pg_assert_same(9, $result['wanted'], 'the address wins over the note last open, listed or not');
	pg_assert_same(2, $result['wantedText'], 'the address is read as a number');
	pg_assert_same(0, $result['none'], 'no note: nothing to open');
	pg_assert_same(0, $result['noLists'], 'no lists: nothing to open');
	pg_assert_same(2, $result['next'], 'the note after it');
	pg_assert_same(4, $result['nextAcross'], 'the last of My notes: the first shared one');
	pg_assert_same(4, $result['nextLast'], 'the last of the list: the one before it');
	pg_assert_same(1, $result['nextByName'], 'the next in the order picked');
	pg_assert_same(3, $result['nextUnknown'], 'a note not listed: the first of the list');
	pg_assert_same(0, $result['nextNone'], 'the only note: none left');
	pg_assert_same('1,2,3,4,5', $result['kept5'], 'the lists handed in are left as they are');
}

// No "pick a note" place: the screen opens on a note (wide screens only),
// the note last open is kept per person, a deleted open note gives way to
// the next, and with no note one card starts the first.
function test_workspace_note_list_screen_opens_on_a_note()
{
	$main = workspace_note_list_test_source('assets/js/workspace.js');
	$notes = workspace_note_list_test_source('includes/workspace/notes.php');
	$css = pg_test_css_bundle_text('assets/css/backend.min.css');

	pg_assert_false(strpos($main, 'placeholder()') !== false, 'no empty pane with its own New note');
	pg_assert_false(strpos($main, 'ws-nb-placeholder') !== false, 'no placeholder class drawn');
	pg_assert_false(strpos($css, '.ws-nb-placeholder') !== false, 'no placeholder rule');
	pg_assert_false(strpos($notes, "'notes_pick'") !== false, 'no "pick a note" text');
	pg_assert_contains("window.matchMedia('(min-width: 1024px)')", $main, 'one card at a time below 1024 px: the list alone');
	pg_assert_contains("window.PGWsNoteList.firstOpen(lists, 0, window.PGWsNoteList.openRead(CFG.me)", $main, 'the note last open, kept per person');
	pg_assert_contains("window.PGWsNoteList.openWrite(CFG.me, noteId);", $main, 'an opened note is kept');
	pg_assert_contains("window.PGWsNoteList.nextOpen(lists, note.id", $main, 'the next note after a delete');
	pg_assert_contains("title: t('notes_first_title')", $main, 'the first note\'s card');
	pg_assert_contains("'notes_first_title'     => lang('Write your first note')", $notes);
	pg_assert_contains("display: none;", workspace_note_list_test_rule($css, '.ws-nb.ws-nb-none > .ws-nb-list-col'), 'no empty list beside the first note\'s card');
	pg_assert_contains("var OPEN_KEY = 'pg_ws_notes_open_';", workspace_note_list_test_source('assets/js/workspace_note_list.js'));
}

// The row is the look's list row; the open note is the chosen row, tinted
// with an accent edge, not a filled box.
function test_workspace_note_list_row_is_a_list_row()
{
	$main = workspace_note_list_test_source('assets/js/workspace.js');
	$css = pg_test_css_bundle_text('assets/css/backend.min.css');

	pg_assert_contains("el('div', 'pg-list-row ws-nb-item' + (open ? ' is-chosen pg-chosen' : '')", $main, 'the open note takes the Chosen item look');
	pg_assert_contains("item.setAttribute('aria-current', 'true');", $main, 'the open note is named to a screen reader');
	pg_assert_contains("el('span', 'pg-list-row-quick')", $main, 'the ⋯ sits in the quick actions');
	pg_assert_contains("el('div', 'pg-list-row-text ws-nb-item-excerpt', note.excerpt)", $main, 'the two-line excerpt');
	pg_assert_contains("el('span', 'pg-unread-dot ws-nb-item-dot')", $main, 'the unread dot');
	pg_assert_false(strpos($main, "'ws-nb-item' + (open ? ' active'") !== false, 'no filled box for the open note');

	$chosen = '.ws-nb-list .ws-nb-item.is-chosen {';
	$at = strpos($css, $chosen);

	pg_assert_true($at !== false, 'the chosen row has its rule');

	$rule = substr($css, $at, (int) strpos($css, '}', (int) $at) - $at);

	pg_assert_contains('border-radius: var(--pg-radius-chip);', $rule, 'rounded, no square edge');
	pg_assert_false(strpos($rule, 'box-shadow') !== false, 'no accent line on its edge: .pg-chosen draws the fill and frame');
	pg_assert_false(strpos($rule, 'background') !== false, 'no fill of its own');
	pg_assert_false(strpos($css, '.ws-nb-item.active') !== false, 'no rule for the old filled box');
	pg_assert_same(1, substr_count($css, "\n.pg-list-row {"), 'one definition of the list row');
}

// My notes, Shared with me and the folders stand under group labels that
// fold; the sections' state is kept in this browser, inside try/catch.
function test_workspace_note_list_sections_fold()
{
	$list = workspace_note_list_test_source('assets/js/workspace_note_list.js');

	pg_assert_contains("kit.el('button', 'pg-group-label ws-nb-fold')", $list);
	pg_assert_contains("kit.el('span', 'pg-group-label-count', String(count))", $list);
	pg_assert_contains("toggle.setAttribute('aria-expanded'", $list);
	pg_assert_contains("var FOLD_KEY = 'pg_ws_notes_folded';", $list);
	pg_assert_contains("var ORDER_KEY = 'pg_ws_notes_order';", $list);
	pg_assert_same(6, substr_count($list, 'try {'), 'every read and write of the browser store is guarded');

	foreach (array('assets/js/workspace_note_groups.js', 'assets/js/workspace_note_group_shares.js') as $path) {
		$source = workspace_note_list_test_source($path);

		pg_assert_contains("kit.el('button', 'pg-group-label ws-nb-fold ws-nb-group-toggle')", $source, $path . ': the folder is a group label');
		pg_assert_contains('ctx.section(', $source, $path . ': the section folds');
		pg_assert_false(strpos($source, 'ws-nb-count') !== false, $path . ': no old count');
	}
}

// The order's words are Workspace text keys, and the script is bundled
// before the folders that draw with its section().
function test_workspace_note_list_in_the_bundle()
{
	$notes = workspace_note_list_test_source('includes/workspace/notes.php');

	foreach (array('notes_order', 'notes_order_changed', 'notes_order_name', 'notes_order_created') as $key) {
		pg_assert_contains("'" . $key . "'", $notes, 'the text key ' . $key);
	}

	$bundles = pg_js_bundles();
	$sources = $bundles['assets/js/workspace.min.js'];
	$at = array_search('assets/js/workspace_note_list.js', $sources, true);

	pg_assert_true($at !== false, 'the list script is bundled');
	pg_assert_true($at < array_search('assets/js/workspace_note_groups.js', $sources, true), 'before the folders');
	pg_assert_true($at < array_search('assets/js/workspace.js', $sources, true), 'before workspace.js');
}

// The list is a card of its own with a head (Notes, the count, New group,
// the order) beside the note's card: 372 px from 1200 px up with 20 px
// between them, 300 px and 16 px below; the list card sticky with its own
// scroll; each row with a hairline under it, an unread one with a heavier
// title.
function test_workspace_note_list_is_a_card_beside_the_note()
{
	$main = workspace_note_list_test_source('assets/js/workspace.js');
	$groups = workspace_note_list_test_source('assets/js/workspace_note_groups.js');
	$css = pg_test_css_bundle_text('assets/css/backend.min.css');

	pg_assert_contains("el('section', 'pg-card ws-nb-list-card')", $main, 'the list is the look\'s card');
	pg_assert_contains("el('h2', 'ws-nb-list-title', t('notes_list_head'))", $main, 'the head names it');
	pg_assert_contains("window.PGWsNoteGroups.addButton(groups)", $main, 'New group stands in the head');
	pg_assert_contains("'bi-sort-down', t('notes_order')", $main, 'the order stands in the head');
	pg_assert_contains("el('div', 'card pg-card ws-nb-card ws-nb-page')", $main, 'the note is the look\'s card');
	pg_assert_false(strpos($main, "'row g-7 ws-nb'") !== false, 'no grid row of columns');
	pg_assert_false(strpos($groups, 'parts.head.appendChild(add)') !== false, 'New group left the My notes band');
	pg_assert_contains("'notes_list_head'", workspace_note_list_test_source('includes/workspace/notes.php'), 'the head\'s text key');

	pg_assert_contains("grid-template-columns: 300px minmax(0, 1fr);", $css, '300 px below 1200 px');
	pg_assert_contains("grid-template-columns: 372px minmax(0, 1fr);\n        gap: 20px;", $css, '372 px and 20 px from 1200 px up');
	pg_assert_contains("position: sticky;\n        top: calc(var(--pg-navbar-h) + 16px);", $css, 'the list card is sticky');
	pg_assert_contains("overflow-y: auto;", workspace_note_list_test_rule($css, '.ws-nb-list-card > .ws-nb-list'), 'its body scrolls');
	pg_assert_contains('min-height: 46px;', workspace_note_list_test_rule($css, '.ws-nb-list-head'), 'the list head is 46 px');
	pg_assert_contains('height: 46px;', workspace_note_list_test_rule($css, '.ws-nb-page > .ws-nb-doc-head > .pg-doc-head'), 'the note head is 46 px');
	$row = workspace_note_list_test_rule($css, '.ws-nb-list .ws-nb-item');
	pg_assert_contains('border-bottom: 1px solid', $row, 'a hairline under each row');
	pg_assert_contains("padding: 12px;\n    padding-inline-start: 16px;", $row, 'the row padded 12 px, 16 px at its start');
	pg_assert_contains('border-radius: 0;', $row, 'the row square in the card');
	pg_assert_contains('font-weight: var(--pg-weight-title);', workspace_note_list_test_rule($css, '.ws-nb-item-unread .ws-nb-item-name'), 'unread: a heavier title');
}

// The body of the first rule whose line starts with the selector, indented
// or not.
function workspace_note_list_test_rule($css, $selector)
{
	$found = preg_match('/\n[ ]*' . preg_quote($selector, '/') . ' \{/', $css, $match, PREG_OFFSET_CAPTURE);

	pg_assert_true($found === 1, 'the rule ' . $selector);

	$at = $found ? (int) $match[0][1] : 0;

	return substr($css, $at, (int) strpos($css, '}', $at) - $at);
}

// The list's redraw (every 30 s, a return to the tab, a save) keeps the
// keyboard focus: a row by its note, a control in a row or folder by its
// place there, a fold button by what it folds; nothing outside the list.
function test_workspace_note_list_focus_kept_on_redraw()
{
	$result = workspace_note_list_test_node('
		var focused = null;

		function make(attrs, kids) {
			var made = {
				attrs: attrs || {},
				children: kids || [],
				parentNode: null,
				getAttribute: function (key) { return (this.attrs[key] === undefined) ? null : String(this.attrs[key]); },
				focus: function (opts) { focused = this; this.opts = opts; },
				all: function () {
					var out = [];
					this.children.forEach(function (kid) { out = out.concat([kid], kid.all()); });
					return out;
				},
				querySelectorAll: function () { return this.all().filter(function (kid) { return kid.attrs.tab; }); },
				querySelector: function (selector) {
					var match = /^\[([a-z-]+)="([^"]*)"\]$/.exec(selector);

					return this.all().filter(function (kid) { return kid.getAttribute(match[1]) === match[2]; })[0] || null;
				}
			};

			made.children.forEach(function (kid) { kid.parentNode = made; });

			return made;
		}

		function draw() {
			var more = make({ tab: 1, name: "more" });
			var row = make({ tab: 1, "data-note-id": 7, name: "row" }, [make({}, [more])]);
			var toggle = make({ tab: 1, "aria-controls": "ws-nb-group-3", "data-group-id": 3, name: "toggle" });
			var shared = make({ "data-group-id": 9 }, [make({ tab: 1, name: "a" }), make({ tab: 1, name: "b" })]);

			return { list: make({}, [make({}, [toggle, row]), shared]), row: row, more: more, toggle: toggle, shared: shared };
		}

		var first = draw();
		var spots = {
			row: L.focusSpot(first.list, first.row),
			more: L.focusSpot(first.list, first.more),
			toggle: L.focusSpot(first.list, first.toggle),
			inFolder: L.focusSpot(first.list, first.shared.children[1]),
			outside: L.focusSpot(first.list, make({ "data-note-id": 7 })),
			list: L.focusSpot(first.list, first.list),
			none: L.focusSpot(first.list, null)
		};
		var again = draw();
		var back = {};

		["row", "more", "toggle", "inFolder"].forEach(function (key) {
			focused = null;
			L.focusBack(again.list, spots[key]);
			back[key] = focused ? focused.attrs.name : null;
		});

		var gone = L.focusBack(make({}, []), spots.row);
		var lost = { selector: spots.more.selector, index: 5 };

		focused = null;
		L.focusBack(again.list, lost);

		return {
			spots: spots,
			back: back,
			gone: gone,
			lostControl: focused ? focused.attrs.name : null,
			noScroll: again.row.opts
		};
	');

	if ($result === null) {
		return;
	}

	pg_assert_same(array('selector' => '[data-note-id="7"]', 'index' => -1), $result['spots']['row'], 'a row by its note');
	pg_assert_same(array('selector' => '[data-note-id="7"]', 'index' => 0), $result['spots']['more'], 'the ⋯ of a row by its place in the row');
	pg_assert_same(array('selector' => '[aria-controls="ws-nb-group-3"]', 'index' => -1), $result['spots']['toggle'], 'a fold button by what it folds');
	pg_assert_same(array('selector' => '[data-group-id="9"]', 'index' => 1), $result['spots']['inFolder'], 'a control in a shared folder by its place there');
	pg_assert_same(null, $result['spots']['outside'], 'the focus outside the list: nothing kept');
	pg_assert_same(null, $result['spots']['list'], 'the list itself: nothing kept');
	pg_assert_same(null, $result['spots']['none'], 'no focus: nothing kept');
	pg_assert_same(array('row' => 'row', 'more' => 'more', 'toggle' => 'toggle', 'inFolder' => 'b'), $result['back'], 'the focus back on the same place in the list drawn anew');
	pg_assert_same(null, $result['gone'], 'the note gone from the list: nothing focused');
	pg_assert_same('row', $result['lostControl'], 'the control gone: the row itself');
	pg_assert_same(array('preventScroll' => true), $result['noScroll'], 'the list keeps its own scroll place');
}

// startNotes() in workspace.js: a failed save keeps the note open with its
// words (no other note, New note, My highlights, Import or lock pane takes
// its place), deleting another note leaves the open note's save waiting,
// a ?note= that is refused falls back to the screen's own opening, and
// every row carries its note for the focus kept on a redraw.
function test_workspace_note_list_screen_keeps_words_link_focus()
{
	$main = workspace_note_list_test_source('assets/js/workspace.js');
	$start = strpos($main, 'function startNotes(root)');

	pg_assert_true($start !== false, 'startNotes() is there');

	$notes = substr($main, (int) $start, (int) strpos($main, 'function viewBack(', (int) $start) - (int) $start);

	pg_assert_contains("return !(current && dirty && editable());", $notes, 'leaving waits for the words to be saved');
	pg_assert_contains("return (fresh ? Promise.resolve(true) : savedToLeave()).then(function (ok) {", $notes, 'another note opens only once the open one is saved');
	pg_assert_contains("myHighlights.addEventListener('click', function () { savedToLeave().then(function (ok) { if (ok) { openHighlights(); } }); });", $notes);
	pg_assert_contains("action: function () { savedToLeave().then(function (ok) { if (ok) { openImport(); } }); } });", $notes);
	pg_assert_same(7, substr_count($notes, 'savedToLeave().then('), 'New note, My highlights, Import, the lock pane, words typed while another note was opening and a version put back (before and after) wait for the save');
	pg_assert_false(strpos($notes, 'save().then(openHighlights)') !== false, 'no My highlights over unsaved words');
	pg_assert_contains("if (current && current.id === note.id) {\n                    clearTimeout(saveTimer);", $notes, 'only the deleted note\'s own save is stopped');
	pg_assert_contains("openNote(wanted).then(function (opened) {\n                    if (!opened && !current) {\n                        remember(0);\n                        openFirst();", $notes, 'a refused ?note= opens as with no address');
	pg_assert_contains("item.dataset.noteId = String(note.id);", $notes, 'every row carries its note');
	pg_assert_contains("var focusAt = window.PGWsNoteList.focusSpot(list, document.activeElement);", $notes, 'the focus is read before the list is emptied');
	pg_assert_contains("window.PGWsNoteList.focusBack(list, focusAt);", $notes, 'and put back after the redraw');
}

// Board L4 of the rounder look: My notes' bar is the list bar of L1 under
// 576 px (the round filled New note, the search, "⋯" holding My
// highlights and Lock), no "new" in the bar while the empty card holds
// it, the screen in the .pg-round scope, and on a phone an open note
// takes the screen without the bar.
function test_workspace_notes_bar_rounder_look()
{
	$main = workspace_note_list_test_source('assets/js/workspace.js');
	$lock = workspace_note_list_test_source('assets/js/workspace_note_lock.js');
	$css = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/css/backend.src.css');

	pg_assert_contains("var frame = el('div', 'ws-bar-frame pg-round');", $main);
	pg_assert_contains("var bar = el('nav', 'pg-toolbar ws-bar ws-bar-list');", $main);
	pg_assert_contains("var layout = el('div', 'ws-nb pg-round');", $main);
	pg_assert_contains("button('pg-icon-button pg-icon-button-fill ws-bar-new sm:d-none', '', 'bi-plus-lg', t('notes_new'))", $main, 'the round New note, named');
	pg_assert_contains("lockButton.classList.add('d-none', 'sm:d-inline-flex');", $main, 'Lock goes into "⋯" on a phone');
	pg_assert_contains("items.push({ icon: 'bi-lock', label: t('nlock_lock'), action: function () { lockButton.wsAnchor = barMore; lockButton.click(); } });", $main);
	pg_assert_contains('node.wsAnchor', $lock, 'the lock menu opens under "⋯"');
	pg_assert_contains("button('pg-icon-button ws-nb-bar-more ws-more', '', 'bi-three-dots', t('more'))", $main);
	pg_assert_contains('newNote.hidden = on;', $main, 'no New note in the bar of an empty screen');
	pg_assert_contains("fill: true, onClick: function () { startNew(); }", $main, 'the empty card\'s New note is filled');
	pg_assert_contains("#ws-root.ws-nb-open > .ws-bar-frame:not(.ws-bar-none) {\n    display: none;", $css, 'an open note on a phone has no bar over it');
	pg_assert_false(strpos($main, "barLabel(window.PGWsNoteLock.button(") !== false, 'no icon-only Lock on a phone');
}
