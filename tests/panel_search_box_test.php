<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The panel's search box (assets/js/pg_panel_search.js) on the panel's
 * search window: which screens the words find and in what order, the records
 * under them with the name of their kind, Load More, the reason a failed
 * request shows, where a line leads (also from the bar over a site page) and
 * how the box opens. Runs in Node; skipped where Node cannot run.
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

function panel_search_box_test_run($body, $before = '')
{
	return search_window_run($body, file_get_contents(__DIR__ . '/js/panel_search_page.js') . "\n" . $before, array('assets/js/pg_panel_search.js'));
}

// A key that starts with the words matches; words that start with a key only
// when the key is a whole word of them or has four letters or more, so
// "adres" offers no Ads (key "ad") and "ipek" no IP settings (key "ip").
function test_panel_search_box_screens_by_their_keys()
{
	$cases = array(
		array('adres', array('reklam', 'ad', 'ads', 'rek'), false),
		array('ad', array('reklam', 'ad', 'ads', 'rek'), true),
		array('ad soyad', array('ad'), true),
		array('ipek', array('ip'), false),
		array('rek', array('reklam'), true),
		array('reklamlar', array('reklam'), true),
		array('kisayol', array('kis'), false),
		array('stil ekle yeni', array('stil ekle'), true),
		array('İADE', array('iade'), true),
		array('503', array(503), true),
	);
	$got = panel_search_box_test_run('
		panel.press();
		var out = [], cases = ' . json_encode($cases) . ';
		for (var i = 0; i < cases.length; i++) {
			panel.type(cases[i][0]);
			await panel.answer({ status: "success", results: [], actions: [{ label: "Screen", icon: "bi-x", url: "a.php", keys: cases[i][1] }] });
			out.push(panel.all("pg-search-window-item").length === 1);
		}
		return out;');

	if ($got === null) {
		return;
	}

	foreach ($cases as $i => $case) {
		pg_assert_same($case[2], $got[$i], $case[0] . ' by ' . implode(', ', $case[1]));
	}
}

// A screen is found by the name the menu gives it, whatever its keys are, and
// a settings section by the part after "Settings - ": the first word alone
// brings no section up.
function test_panel_search_box_screens_by_their_names()
{
	$got = panel_search_box_test_run('
		var screens = [
			{ label: "Ayarlar", icon: "bi-x", url: "s.php", keys: ["ayar"] },
			{ label: "Ayarlar - E-posta gönderimi", icon: "bi-x", url: "m.php", keys: ["smtp"] },
			{ label: "Ürünler", icon: "bi-x", url: "p.php", keys: ["urun"] },
			{ label: "Ürün Grupları", icon: "bi-x", url: "g.php", keys: ["grup"] },
			{ label: "Ayarlar - Hesaplar", icon: "bi-x", url: "h.php", keys: ["denetim izi"] },
			{ label: "Denetim izi", icon: "bi-x", url: "d.php", keys: ["audit"] }
		];
		panel.press();
		var out = {};
		for (var typed of ["ürün grupları", "URUN GRU", "e-posta gön", "ayarlar", "ayarlar - e", "gönderimi", "denetim izi"]) {
			panel.type(typed);
			await panel.answer({ status: "success", results: [], actions: screens });
			out[typed] = panel.lines();
		}
		return out;');

	if ($got === null) {
		return;
	}

	$firsts = array_map(function ($lines) { return array_values(preg_grep('/^(Ayarlar|Ürün|Denetim)/u', $lines)); }, $got);
	pg_assert_same(array('Ürün Grupları', 'Ürünler'), $firsts['ürün grupları'], 'the whole name comes first');
	pg_assert_same(array('Ürün Grupları', 'Ürünler'), $firsts['URUN GRU'], 'capitals without marks');
	pg_assert_same(array('Ayarlar - E-posta gönderimi'), $firsts['e-posta gön'], 'a section by its own name');
	pg_assert_same(array('Ayarlar'), $firsts['ayarlar'], 'the word every section begins with');
	pg_assert_same(array('Ayarlar - E-posta gönderimi', 'Ayarlar'), $firsts['ayarlar - e'], 'a section by its whole line');
	pg_assert_same(array('Denetim izi', 'Ayarlar - Hesaplar'), $firsts['denetim izi'], 'the name before a keyword that equals the words');
	pg_assert_same(array(), $firsts["gönderimi"], 'from the start of the name only');
}

// Screens first, the one whose key is the word before the others, six at
// once and the rest behind a line; the records under them in the server's
// order, each with its kind.
function test_panel_search_box_groups()
{
	$got = panel_search_box_test_run('
		var screens = ["A", "B", "C", "D", "E", "F", "G"].map(function (name) { return { label: name, icon: "bi-x", url: name + ".php", keys: ["orders " + name] }; });
		screens.push({ label: "Orders", icon: "bi-x", url: "orders.php", keys: ["order", "orders"] });
		panel.press();
		var out = { empty: panel.lines(), asked: panel.asked.length };
		panel.type("orders");
		await panel.answer({ status: "success", actions: screens, has_more: false, results: [
			{ type: "order", kind: "Order", id: 1, name: "#1", sub: "Ayşe", url: "view_order.php?id=1" },
			{ type: "product", kind: "Product", id: 2, name: "Mug", sub: "", url: "p.php", image: "/mug.jpg" },
			{ type: "page", kind: "Page", id: 3, name: "nowhere", sub: "" }
		] });
		out.lines = panel.lines(); out.active = panel.active();
		out.types = panel.all("pg-search-window-type").map(function (node) { return node.textContent; });
		var picture = panel.all("pg-search-window-picture")[0];
		out.picture = picture.src;
		picture.fire("error");
		out.broken = panel.all("pg-search-window-picture").length;
		panel.key("ArrowDown"); panel.key("ArrowDown"); panel.key("ArrowDown"); panel.key("ArrowDown"); panel.key("ArrowDown"); panel.key("ArrowDown");
		panel.key("Enter"); await new Promise(function (resolve) { setTimeout(resolve, 0); });
		out.all = panel.lines(); out.next = panel.active(); out.requests = panel.asked.length;
		panel.type("none"); await panel.answer({ status: "success", actions: screens, results: [] });
		out.none = panel.lines();
		return out;');

	if ($got === null) {
		return;
	}

	pg_assert_same(array('Type for results'), $got['empty']);
	pg_assert_same(0, $got['asked'], 'an empty field asks nothing');
	pg_assert_same(array('Screens and settings', 'Orders', 'A', 'B', 'C', 'D', 'E', 'Show all (8)', 'Best matches', '#1AyşeOrder', 'MugProduct'), $got['lines'], 'a result with no address is left out');
	pg_assert_same('Orders', $got['active'], 'Enter opens the best screen');
	pg_assert_same(array('Order', 'Product'), $got['types']);
	pg_assert_same('/mug.jpg', $got['picture']);
	pg_assert_same(0, $got['broken'], 'a picture that does not load gives way to the icon');
	pg_assert_same(array('Screens and settings', 'Orders', 'A', 'B', 'C', 'D', 'E', 'F', 'G', 'Best matches', '#1AyşeOrder', 'MugProduct'), $got['all']);
	pg_assert_same('F', $got['next'], 'the first of the new ones is active');
	pg_assert_same(1, $got['requests'], 'the rest of the screens needs no request');
	pg_assert_same(array('No Search Result'), $got['none']);
}

// Load More asks for the twenty after those shown; a failure says why and
// the same twenty can be asked again.
function test_panel_search_box_load_more()
{
	$got = panel_search_box_test_run('
		var page = function (name, more) { return { status: "success", actions: [], has_more: more, results: [{ type: "file", kind: "File", id: 1, name: name, url: "f.php" }] }; };
		panel.press();
		panel.type("a"); await panel.answer(page("one", true));
		var out = { first: panel.lines() };
		panel.key("ArrowDown"); panel.key("Enter"); await panel.answer({ status: "error", message: "Your session has expired." });
		out.failed = panel.lines();
		panel.key("Enter"); await panel.answer(page("two", true));
		panel.key("ArrowDown"); panel.key("Enter"); await panel.answer(page("three", false));
		out.last = panel.lines();
		out.asked = panel.asked;
		return out;');

	if ($got === null) {
		return;
	}

	pg_assert_same(array('Best matches', 'oneFile', 'Load More'), $got['first']);
	pg_assert_same(array('Best matches', 'oneFile', 'Your session has expired.', 'Load More'), $got['failed']);
	pg_assert_same(array('Best matches', 'oneFile', 'twoFile', 'threeFile'), $got['last']);
	pg_assert_same(array(0, 20, 20, 40), array_column($got['asked'], 'offset'));
	pg_assert_same(array('a'), array_values(array_unique(array_column($got['asked'], 'search'))));
	pg_assert_same('backend_search', $got['asked'][0]['action']);
}

// The server's reason where it gives one, else the panel's words; the same
// words are asked again when they are sent again.
function test_panel_search_box_failures()
{
	$got = panel_search_box_test_run('
		var out = { said: [] };
		panel.press();
		var answers = [{ status: "error", code: "session", message: "Your session has expired. Reload the page and sign in again." }, { status: "error" }, null, "<html>", new TypeError("Failed to fetch")];
		for (var i = 0; i < answers.length; i++) {
			panel.type("a");
			await panel.answer(answers[i]);
			out.said.push(panel.lines());
		}
		out.asked = panel.asked.length;
		return out;');

	if ($got === null) {
		return;
	}

	$plain = array('An error occurred.');
	pg_assert_same(array(array('Your session has expired. Reload the page and sign in again.'), $plain, $plain, $plain, $plain), $got['said']);
	pg_assert_same(5, $got['asked'], 'each is asked again');
}

// A record and a screen are walked to; a settings line and the keyboard
// shortcuts open their dialog once the box has closed. In the bar over a site
// page the page around it goes, to the dashboard for a setting.
function test_panel_search_box_where_a_line_leads()
{
	$body = '
		var out = [];
		var lead = async function (screen, record) {
			panel.log.length = 0;
			panel.press();
			panel.type("a");
			await panel.answer({ status: "success", actions: screen ? [{ label: "S", icon: "bi-x", url: screen, keys: ["a"] }] : [], results: record ? [{ type: "page", name: "R", url: record }] : [] });
			panel.key("Enter");
			out.push(panel.log.join("; "));
		};
		await lead("/pinegrap/view_pages.php", "");
		await lead("", "/pinegrap/edit_page.php?id=4");
		await lead("/pinegrap/settings_seo.php#robots", "");
		await lead("/pinegrap/settings_seo.php", "");
		await lead("#keyboard-shortcuts", "");
		return out;';
	$panel = panel_search_box_test_run($body);

	if ($panel === null) {
		return;
	}

	pg_assert_same(array(
		'page /pinegrap/view_pages.php',
		'page /pinegrap/edit_page.php?id=4',
		'settings seo/robots, box open false',
		'settings seo/, box open false',
		'shortcuts, box open false',
	), $panel);

	pg_assert_same(array(
		'parent /pinegrap/view_pages.php',
		'parent /pinegrap/edit_page.php?id=4',
		'parent /pinegrap/welcome.php#settings/seo/robots',
		'parent /pinegrap/welcome.php#settings/seo',
		'shortcuts, box open false',
	), panel_search_box_test_run($body, 'document.body.className = "page toolbar"; panel.noDialog = true;'), 'the bar over a site page');
}

// Ctrl+K with Caps Lock too, never AltGr; the header's button; the last
// words are searched again on reopening. No way in in the header, no box.
function test_panel_search_box_opens()
{
	$got = panel_search_box_test_run('
		var out = { shown: door.className };
		out.altgr = [panel.press({ altKey: true }), panel.isOpen()];
		out.other = [panel.press({ key: "j", which: 74 }), panel.isOpen()];
		out.caps = [panel.press({ key: "K" }), panel.isOpen()];
		panel.type("a"); await panel.answer({ status: "success", actions: [], results: [{ type: "page", name: "R", url: "r.php" }] });
		out.closed = [panel.press(), panel.isOpen()];
		panel.click(false); out.elsewhere = panel.isOpen();
		panel.click(true); out.button = panel.isOpen();
		out.again = [panel.asked.length, panel.asked[1].search, panel.lines()];
		return out;');

	if ($got === null) {
		return;
	}

	pg_assert_same('navbar-nav', $got['shown'], 'the way in shows once the box can open');
	pg_assert_same(array(false, false), $got['altgr'], 'AltGr types a character');
	pg_assert_same(array(false, false), $got['other']);
	pg_assert_same(array(true, true), $got['caps'], 'the browser\'s own Ctrl+K does not run');
	pg_assert_same(array(true, false), $got['closed'], 'the key closes it too');
	pg_assert_false($got['elsewhere']);
	pg_assert_true($got['button']);
	pg_assert_same(array(2, 'a', array('Best matches', 'R')), $got['again'], 'the last search, its lines there while it is asked again');

	pg_assert_same(array(false, 0), panel_search_box_test_run('return [panel.press(), document.body.children.length];', 'panel.noDoor = true;'), 'a screen with no way in keeps the browser\'s key');
}

// Every kind the server answers with has a name and a picture of its own.
function test_panel_search_box_names_every_kind()
{
	$names = pg_panel_search_kind_names();
	$js = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_panel_search.js');

	pg_assert_same(array(), array_diff(pg_panel_search_types(), array_keys($names)), 'no kind without a name');
	pg_assert_same(array(), array_diff(array_keys($names), pg_panel_search_types()), 'no name without a kind');
	pg_assert_contains("'kind' => \$kind_names[\$type]", pg_test_function_source('pg_panel_backend_search'), 'each result carries it');

	foreach (array_diff(pg_panel_search_types(), array('page', 'file')) as $type) {
		pg_assert_same(1, preg_match('/^        ' . $type . ': \'bi-/m', $js), $type . ': its icon');
	}
}
