<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The panel's screens and settings in the Workspace's search box
 * (assets/js/workspace_palette.js): the list the panel's box reads, matched
 * by the same rule (window.pgPanelScreens of assets/js/pg_panel_search.js),
 * as the last group, never in the way of what the Workspace finds. Runs in
 * Node; skipped where Node cannot run.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/search_window_run.php');
require_once(__DIR__ . '/helpers/source_reader.php');

if (!defined('PG_PANEL_ACTIONS')) {
	define('PG_PANEL_ACTIONS', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/panel/search.php');

// Runs $body with both boxes on the page: ws.open() opens the Workspace's,
// ws.found() answers its search, panel.answer() the request for the screens.
function workspace_palette_screens_run($body)
{
	$kit = '
		const ws = { asked: [], waiting: [] };
		window.localStorage = { getItem: () => null, setItem: () => {}, removeItem: () => {} };
		window.PGWsKit = {
			cfg: { me: 7 },
			t: (key) => key,
			here: () => ws.here || null,
			api: (action, data) => { ws.asked.push(data); return new Promise((resolve, reject) => ws.waiting.push({ resolve, reject })); }
		};
		const settle = () => new Promise((resolve) => setTimeout(resolve, 0));
		ws.open = (options) => window.PGWsPalette.open(options);
		ws.found = (names, mode) => {
			ws.waiting.pop().resolve({ mode: mode || "all", query: "", groups: names.length ? [{ key: "tasks", title: "Tasks", icon: "bi-x", items: names.map((name) => ({ type: "task", id: 1, title: name })) }] : [] });
			return settle();
		};
		ws.active = () => panel.all("pg-search-window-item").filter((node) => node.getAttribute("aria-selected") === "true").map((node) => node.textContent).join();
		ws.kind = (label) => panel.all("pg-search-window-kind").filter((node) => node.textContent === label)[0];
		const LIST = { status: "success", results: [], actions: [
			{ label: "Orders", icon: "bi-receipt", url: "/p/view_orders.php", keys: ["siparis", "order"] },
			{ label: "Settings - SEO", icon: "bi-gear", url: "/p/settings_seo.php#robots", keys: ["robots", "arama izi"] }
		] };';

	return search_window_run($body, file_get_contents(__DIR__ . '/js/panel_search_page.js') . "\n" . $kit, array('assets/js/pg_panel_search.js', 'assets/js/workspace_palette.js'));
}

// The last group, under what the Workspace found; the list is read once an
// opening and holds no record search. With nothing else found it stands
// alone, and Turkish letters fold as in the panel's box.
function test_workspace_palette_screens_are_the_last_group()
{
	$got = workspace_palette_screens_run('
		ws.open();
		var out = { list: panel.asked.slice() };
		await panel.answer(LIST);
		panel.type("order"); await ws.found(["Order paper"]);
		out.both = panel.lines(); out.active = ws.active(); out.said = panel.node.all("visually-hidden")[0].textContent;
		panel.type("SİPARİŞ"); await ws.found([]);
		out.turkish = panel.lines();
		panel.type("ARAMA IZI"); await ws.found([]);
		out.dotless = panel.lines();
		panel.type("zzz"); await ws.found([]);
		out.none = panel.lines();
		out.asked = panel.asked.length;
		window.PGWsPalette.close(); ws.open(); out.again = panel.asked.length;
		return out;');

	if ($got === null) {
		return;
	}

	pg_assert_same(array(array('action' => 'backend_search', 'search' => '', 'offset' => 0)), $got['list'], 'the list alone: no words, so no record is searched');
	pg_assert_same(array('Tasks1', 'Order paper', 'Screens and settings1', 'Orders'), $got['both']);
	pg_assert_same('Order paper', $got['active'], 'Enter opens what it opened before');
	pg_assert_same('pal_count', $got['said']);
	pg_assert_same(array('Screens and settings1', 'Orders'), $got['turkish']);
	pg_assert_same(array('Screens and settings1', 'Settings - SEO'), $got['dotless']);
	pg_assert_same(array('nothing_found'), $got['none']);
	pg_assert_same(1, $got['asked'], 'one request an opening, none a search');
	pg_assert_same(2, $got['again'], 'read again on the next opening: rights change');
}

// A list that is late or never comes holds nothing back: the lines found are
// drawn at once and the screens join them below, the active line kept.
function test_workspace_palette_screens_hold_nothing_back()
{
	$got = workspace_palette_screens_run('
		ws.open();
		panel.type("order"); await ws.found(["One", "Two"]);
		var out = { before: panel.lines() };
		panel.key("ArrowDown");
		await panel.answer(LIST); await settle();
		out.after = panel.lines(); out.active = ws.active();
		window.PGWsPalette.close(); ws.open();
		panel.type("order"); await ws.found(["One"]);
		await panel.answer(new TypeError("Failed to fetch")); await settle();
		out.failed = panel.lines();
		panel.type("orders"); out.retried = panel.asked.length;
		await panel.answer(LIST); await ws.found(["One"]);
		out.back = panel.lines();
		return out;');

	if ($got === null) {
		return;
	}

	pg_assert_same(array('Tasks2', 'One', 'Two'), $got['before']);
	pg_assert_same(array('Tasks2', 'One', 'Two', 'Screens and settings1', 'Orders'), $got['after']);
	pg_assert_same('Two', $got['active']);
	pg_assert_same(array('Tasks1', 'One'), $got['failed'], 'a list that failed is left out');
	pg_assert_same(3, $got['retried'], 'and asked again with the next words');
	pg_assert_same(array('Tasks1', 'One', 'Screens and settings1', 'Orders'), $got['back']);
}

// #, @ and / look for their own thing, a kind picked for that kind alone,
// and a channel holds no screen. Their own kind asks the Workspace nothing.
function test_workspace_palette_screens_only_where_everything_is_searched()
{
	$got = workspace_palette_screens_run('
		var out = {};
		ws.here = { id: 4, name: "general", canPost: true };
		ws.open(); await panel.answer(LIST);
		panel.type("#order"); await ws.found(["A"], "records"); out.records = panel.lines();
		panel.type("@order"); await ws.found(["A"], "people"); out.people = panel.lines();
		ws.kind("pal_kind_tasks").fire("click"); panel.type("order"); await ws.found(["A"]); out.tasks = panel.lines();
		var before = ws.asked.length;
		ws.kind("pal_kind_screens").fire("click"); await settle(); panel.type("order"); await settle(); out.screens = panel.lines();
		out.asked = ws.asked.length - before;
		panel.type("#order"); await ws.found(["A"], "records"); out.prefixed = [ws.asked[ws.asked.length - 1].types, panel.lines()];
		ws.open({ scope: "here" }); out.off = ws.kind("pal_kind_screens").disabled;
		panel.type("order"); await ws.found(["A"]); out.here = panel.lines();
		return out;');

	if ($got === null) {
		return;
	}

	$alone = array('Tasks1', 'A');
	pg_assert_same($alone, $got['records']);
	pg_assert_same($alone, $got['people']);
	pg_assert_same($alone, $got['tasks']);
	pg_assert_same(array('Screens and settings1', 'Orders'), $got['screens']);
	pg_assert_same(0, $got['asked']);
	pg_assert_same(array(array(), $alone), $got['prefixed']);
	pg_assert_true($got['off'], 'not in one channel');
	pg_assert_same($alone, $got['here']);
}

// A line leads where the panel's box leads: a settings line opens its dialog
// once the window has closed, a screen is walked to.
function test_workspace_palette_screens_lead_as_in_the_panel()
{
	$got = workspace_palette_screens_run('
		ws.open(); await panel.answer(LIST);
		panel.type("robots"); await ws.found([]); panel.key("Enter");
		ws.open(); await panel.answer(LIST);
		panel.type("order"); await ws.found([]); panel.key("Enter");
		return panel.log;');

	if ($got === null) {
		return;
	}

	pg_assert_same(array('settings seo/robots, box open false', 'page /p/view_orders.php'), $got);
}

// The Workspace's search on the server knows no such group, so whoever asks
// it without the panel's own right (the API, an assistant) finds none.
function test_workspace_palette_screens_stay_out_of_the_servers_answer()
{
	$php = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/palette.php');

	pg_assert_same(false, strpos($php, 'pg_panel_search_screens'), 'not read there');
	pg_assert_contains("\$strings['pal_kind_screens'] = lang('Screens and settings');", $php, 'the filter has its name');
	pg_assert_contains('if (!USER_LOGGED_IN) {', pg_test_function_source('pg_panel_backend_search'), 'a guest has no panel account');
}
