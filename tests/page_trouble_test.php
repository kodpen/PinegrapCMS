<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Where visitors get stuck (includes/fn/page_trouble.php): rage clicks, dead
 * clicks and forms left after a field was filled, counted beside the clicks
 * in page_click_daily. The beacon part's refusals and folds, its rows, what
 * is drawn and answered of them, and the script's side
 * (assets/js/pg_clicks.src.js) in Node; skipped where Node cannot run. The
 * runner has no connection, so the writes are read from the source.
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
require_once(__DIR__ . '/page_clicks_script_test.php');
require_once(__DIR__ . '/visitors_clicks_test.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_clicks.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_clicks_count.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_trouble.php');

function page_trouble_test_parse(array $part)
{
	return pg_page_trouble_parse(json_encode($part), 'www.example.com');
}

function test_page_trouble_part_is_read_and_folded()
{
	$read = page_trouble_test_parse(array(
		'd' => 'mobile',
		'r' => array(array('main', 'button', '', 'Add to cart')),
		'x' => array(
			array('main', 'image', 'https://www.example.com/files/van.jpg?v=2', 'Our van'),
			array('main', 'title', '', "Our\n services"),
			array('main', 'text', '', ''),
		),
		'f' => array(array('main', 'field', 'https://www.example.com/contact?x=1', 'Phone')),
	));

	pg_assert_same('mobile', $read['device']);
	pg_assert_same(array(
		array('rage', 'main', 'button', '', 'Add to cart'),
		array('dead', 'main', 'image', '/files/van.jpg', 'Our van'),
		array('dead', 'main', 'title', '', 'Our services'),
		array('dead', 'main', 'text', '', ''),
		array('left', 'main', 'field', '/contact', 'Phone'),
	), $read['rows'], 'each with its kind, address and label folded as a click\'s; a text without words counts by its page part');
}

function test_page_trouble_refusals_drop_the_whole_part()
{
	$button = array('main', 'button', '', 'Send');

	pg_assert_same(null, pg_page_trouble_parse('{', ''), 'no JSON');
	pg_assert_same(null, pg_page_trouble_parse(array(), ''), 'an array in place of the part');
	pg_assert_same(null, pg_page_trouble_parse(json_encode(array('d' => 'mobile', 'r' => array($button), 'z' => str_repeat('a', 8200))), ''), 'over 8 KB');
	pg_assert_same(null, page_trouble_test_parse(array('d' => 'tv', 'r' => array($button))), 'an unknown device');
	pg_assert_same(null, page_trouble_test_parse(array('d' => 'mobile', 'r' => array(array('main', 'field', '', 'Phone')))), 'a field is no rage click');
	pg_assert_same(null, page_trouble_test_parse(array('d' => 'mobile', 'f' => array($button))), 'only a field is a form left');
	pg_assert_same(null, page_trouble_test_parse(array('d' => 'mobile', 'x' => array(array('nowhere', 'text', '', '')))), 'an unknown page part');
	pg_assert_same(null, page_trouble_test_parse(array('d' => 'mobile', 'x' => array(array('main', 'text', '')))), 'three parts');
	pg_assert_same(null, page_trouble_test_parse(array('d' => 'mobile', 'x' => 'main')), 'no list');

	$many = array();

	for ($i = 0; $i < 11; $i++) {
		$many[] = array('main', 'button', '', 'Button ' . chr(65 + $i));
	}

	pg_assert_same(null, page_trouble_test_parse(array('d' => 'mobile', 'r' => $many, 'x' => $many)), 'the three lists together hold no more than a beacon\'s clicks');
	pg_assert_same(11, count(page_trouble_test_parse(array('d' => 'mobile', 'r' => $many))['rows']));
}

function test_page_trouble_counts_an_element_once_and_keeps_nothing_personal()
{
	$button = array('main', 'button', '', 'Send');
	$read = page_trouble_test_parse(array('d' => 'desktop', 'r' => array($button, $button), 'x' => array($button)));

	pg_assert_same(2, count($read['rows']), 'once a kind');

	$read = page_trouble_test_parse(array('d' => 'desktop',
		'r' => array(array('main', 'button', '', 'Call 05551234567')),
		'x' => array(array('main', 'title', '', 'Write to ayse@example.com'), array('main', 'image', '', '')),
		'f' => array(array('main', 'field', '', ''))));

	pg_assert_same(array(array('dead', 'main', 'title', '', '')), $read['rows'],
		'an e-mail address or a long number is never a label; a heading then counts by its page part, what has no name left is dropped');
}

function test_page_trouble_rows_keep_the_counter_s_key()
{
	$rows = pg_page_trouble_rows('2026-12-27', 7, array('device' => 'mobile', 'rows' => array(array('dead', 'main', 'image', '/a.jpg', 'A'))));

	pg_assert_same(array(pg_page_clicks_row('2026-12-27', 7, 'mobile', 'dead', 0, 'main', 'image', '/a.jpg', 'A')), $rows);
}

// A record's trouble has rows of its own, so the page's own count is untouched.
function test_page_trouble_rows_of_a_record_stand_beside_the_page_s()
{
	$part = array('device' => 'mobile', 'rows' => array(array('rage', 'main', 'button', '', 'Buy')));
	$item = array('type' => 'product', 'id' => 55);
	$page = pg_page_trouble_rows('2026-12-27', 7, $part);
	$record = pg_page_trouble_rows('2026-12-27', 7, $part, $item);

	pg_assert_same(array('', 0), array($page[0]['item_type'], $page[0]['item_id']));
	pg_assert_same(array('product', 55), array($record[0]['item_type'], $record[0]['item_id']));
	pg_assert_true($page[0]['id'] !== $record[0]['id'], 'a key of its own');
	pg_assert_same(20, PG_PAGE_TROUBLE_RECORD_ELEMENTS, 'a record\'s bound a day');
}

// Words of the page's text are kept only where the page is drawn the same
// for everybody: a receipt or a cart can say a person's name or address.
function test_page_trouble_words_only_of_a_page_that_is_nobody_s()
{
	pg_assert_true(pg_page_trouble_words('standard', array()));
	pg_assert_true(pg_page_trouble_words('standard', array('captcha', 'calendar')), 'marks most pages carry, which tell nothing of a person');
	pg_assert_false(pg_page_trouble_words('standard', array('captcha', 'checkout')), 'a part of the page was drawn for this visitor');
	pg_assert_false(pg_page_trouble_words('standard', array('a_new_reason')), 'a reason nobody has judged');
	pg_assert_false(pg_page_trouble_words('order receipt', array()));
	pg_assert_false(pg_page_trouble_words('shopping cart', array()));

	pg_assert_contains(' data-w="1"', pg_page_clicks_beacon_tag('/s.js', '/page_view.php', 7, 'sig', true));
	pg_assert_true(strpos(pg_page_clicks_beacon_tag('/s.js', '/page_view.php', 7, 'sig'), 'data-w') === false, 'not said: no words');
}

function test_page_trouble_sums_by_page_and_kind()
{
	pg_assert_same(array(4 => array('rage' => 3, 'dead' => 0, 'left' => 2), 9 => array('rage' => 0, 'dead' => 5, 'left' => 0)),
		pg_page_trouble_by_page(array(
			array('page_id' => '4', 'kind' => 'rage', 'hits' => '3'),
			array('page_id' => '4', 'kind' => 'left', 'hits' => '2'),
			array('page_id' => '9', 'kind' => 'dead', 'hits' => '5'),
			array('page_id' => '9', 'kind' => 'view', 'hits' => '50'),
		)));
	pg_assert_same(array(), pg_page_trouble_pages(array(4), '2026-12-01', '2026-12-27'), 'nothing without the step');
	pg_assert_same(array(), pg_page_trouble_page(4, '2026-12-01', '2026-12-27', '', 10));
}

// A system layout draws no <label>, so the script sends the field's name,
// which holds the number of its form_fields row.
function test_page_trouble_reads_the_number_a_system_layout_sends()
{
	foreach (array('440' => 440, '440[]' => 440, 'field_12' => 12, 'field_12[]' => 12, 'shipping_3_field_12' => 12) as $label => $id) {
		pg_assert_same($id, pg_page_trouble_field_id((string) $label), (string) $label);
	}

	foreach (array('', '0', 'Konu', '440 TL', ' 440', "440\n", '-4', '4.5', 'first_name', 'field_x', 'my_field_12', 'field_12_b',
		'order_item_7_quantity_number_1_form_field_9') as $label) {
		pg_assert_same(0, pg_page_trouble_field_id($label), 'no field of the page: ' . $label);
	}
}

function page_trouble_test_row($label, $views, array $more = array())
{
	return $more + array('kind' => 'left', 'area' => 'main', 'role' => 'field', 'url' => '/custom_form.php', 'label' => $label, 'views' => $views);
}

function test_page_trouble_names_a_field_by_its_label()
{
	$fields = array(
		440 => array('label' => '<strong>Konu</strong>:', 'name' => 'subject'),
		441 => array('label' => ' ', 'name' => 'phone_2'),
		442 => array('label' => 'Size &amp; colour', 'name' => 'size'),
	);
	$button = page_trouble_test_row('440', 9, array('kind' => 'rage', 'role' => 'button'));
	$named = pg_page_trouble_name_fields(array($button, page_trouble_test_row('440', 7), page_trouble_test_row('field_441', 5),
		page_trouble_test_row('442[]', 4), page_trouble_test_row('999', 3), page_trouble_test_row('E-posta', 2)), $fields);

	pg_assert_same(array('440', 'Konu', 'phone_2', 'Size & colour', '999', 'E-posta'), array_column($named, 'label'),
		'the label as plain text, the name of a field without one; a button keeps its words, an unknown number stays');
	pg_assert_same(array(9, 7, 5, 4, 3, 2), array_column($named, 'views'));
}

function test_page_trouble_joins_a_field_counted_by_label_and_by_number()
{
	$fields = array(440 => array('label' => 'Konu:', 'name' => 'subject'));
	$named = pg_page_trouble_name_fields(array(page_trouble_test_row('E-posta', 6), page_trouble_test_row('Konu*', 4), page_trouble_test_row('440', 3),
		page_trouble_test_row('440', 2, array('url' => '/other.php')), page_trouble_test_row('Konu', 1, array('kind' => 'rage'))), $fields);

	pg_assert_same(array(array('Konu*', 7), array('E-posta', 6), array('Konu', 2), array('Konu', 1)),
		array_map(function ($row) { return array($row['label'], $row['views']); }, $named),
		'one place, most counted first; the form of another address and another kind stay apart');
}

// The number is asked with the page's own id, once for all rows.
function test_page_trouble_asks_the_fields_of_the_page_alone()
{
	$source = page_clicks_test_source_of('includes/fn/page_trouble.php');
	$labels = substr($source, (int) strpos($source, 'function pg_page_trouble_field_labels('));
	$labels = substr($labels, 0, (int) strpos($labels, "\n}\n"));

	pg_assert_same(1, substr_count($labels, 'db_items('));
	pg_assert_contains('page_id = " . (int) $page_id', $labels, 'a number of another page\'s form tells nothing');
	pg_assert_same(array(), pg_page_trouble_field_labels(4, array(page_trouble_test_row('Konu', 1))), 'no number, no read');
	pg_assert_same(array(), pg_page_trouble_field_labels(4, array(page_trouble_test_row('440', 1, array('kind' => 'dead', 'role' => 'text')))), 'the words of a text are no field');
}

function test_page_trouble_call_sites()
{
	$view = page_clicks_test_source_of('page_view.php');
	$clicks = page_clicks_test_source_of('includes/fn/page_clicks.php');
	$trouble = page_clicks_test_source_of('includes/fn/page_trouble.php');

	pg_assert_contains("isset(\$_POST['ct'])", $view, 'a form left can come alone, after the clicks were sent');
	pg_assert_contains("!isset(\$_POST['ct'])", $view, 'the part reads who is signed in, so its request opens the session');

	$beacon = substr($clicks, (int) strpos($clicks, 'function pg_page_clicks_beacon(array $post)'));
	$gate = strpos($beacon, '!pg_page_clicks_allowed()');
	$signature = strpos($beacon, 'pg_page_clicks_verify(');
	$count = strpos($beacon, 'pg_page_trouble_record(');
	pg_assert_true(($gate !== false) && ($signature !== false) && ($count !== false) && ($gate < $signature) && ($signature < $count),
		'the switch, the visitor\'s refusal, the rate and the page\'s signature are asked before the part is counted');
	pg_assert_contains("array('view', 'depth', 'element', 'other', 'rage', 'dead', 'left')", $clicks, 'the 400 days hold for them');
	pg_assert_contains('PG_PAGE_TROUBLE_ELEMENTS', $trouble);
	pg_assert_same(100, PG_PAGE_TROUBLE_ELEMENTS, 'rows a page and day beside the clicks\' 200');
}

function page_clicks_test_source_of($relative)
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $relative);
}

function test_page_trouble_screen_prints_names_as_text()
{
	$row = array('kind' => 'dead', 'area' => 'main', 'role' => 'image', 'url' => '/files/van.jpg', 'label' => '<b>Our van</b>', 'views' => 9, 'share' => 0.045);
	$table = pg_visitors_table(array('Element', 'Views', 'Share'), pg_visitors_trouble_rows(array($row,
		array('kind' => 'dead', 'area' => 'main', 'role' => 'text', 'url' => '', 'label' => '', 'views' => 4, 'share' => 0.02),
		array('kind' => 'left', 'area' => 'main', 'role' => 'field', 'url' => '/contact', 'label' => 'Phone', 'views' => 3, 'share' => 0.015))));

	pg_assert_true(strpos($table, '<b>') === false, 'a visitor\'s browser sent it: text, never markup');
	pg_assert_contains('&lt;b&gt;Our van&lt;/b&gt;', $table);
	pg_assert_contains(h(lang('Dead click') . ' · ' . pg_visitors_clicks_area('main') . ' · ' . lang('Picture') . ' · /files/van.jpg'), $table);
	pg_assert_contains('<span class="text-break">' . h(lang('Text')) . '</span>', $table, 'a text without words is named by what it is');
	pg_assert_contains(h(lang('Form left')), $table);

	$page = array('page_id' => 4, 'page_name' => 'home', 'views' => 200, 'half_tenth' => 6, 'top' => null);
	$plain = pg_visitors_clicks_page_rows(array($page), visitors_clicks_test_period(), '');
	$stuck = pg_visitors_clicks_page_rows(array($page + array('trouble' => array('rage' => 3, 'dead' => 12, 'left' => 0))), visitors_clicks_test_period(), '');
	$line = h(lang(array('string' => 'Rage clicks: {var:1}', 'vars' => array('3'))) . ' · ' . lang(array('string' => 'Dead clicks: {var:1}', 'vars' => array('12'))));

	pg_assert_true(strpos($plain[0][0]['html'], $line) === false);
	pg_assert_contains($line, $stuck[0][0]['html'], 'the kinds that were counted, no zero');
}

function test_page_trouble_route_answers()
{
	$row = array('kind' => 'left', 'area' => 'main', 'role' => 'field', 'url' => '/contact', 'label' => 'Phone', 'views' => '3', 'share' => 0.015);
	$page = api_page_clicks_page_present(4, 'home', array('views' => 200, 'reach' => array(), 'elements' => array(), 'other' => 0, 'trouble' => array($row)));

	pg_assert_same(array(array('views' => 3) + $row), array(array('views' => $page['trouble'][0]['views']) + $row));
	pg_assert_same(array_keys(api_page_clicks_trouble_schema()), array_keys($page['trouble'][0]));

	$listed = api_page_clicks_row_present(array('page_id' => 4, 'page_name' => 'home', 'views' => 200, 'half_tenth' => null, 'top' => null));
	pg_assert_same(array('rage' => 0, 'dead' => 0, 'left' => 0), $listed['trouble']);
}

// ── The script ─────────────────────────────────────────────────────────────

// The clicks test's fake page with what the three counts ask of a browser:
// closest() for the plain selectors the script uses, an observer, a clock
// and timers run by hand. A real browser is asked in the PR's screen check.
function page_trouble_test_page($words = true)
{
	$page = page_clicks_script_test_page(true);
	$page = str_replace('"data-s": "sig" }', '"data-s": "sig", "data-w": "' . ($words ? '1' : '') . '" }', $page);
	$page = str_replace('setTimeout: function (f) { f(); }', 'setTimeout: function (f, ms) { timers.push([now + (ms || 0), f]); },
	MutationObserver: function (f) { this.observe = function () { watchers.push(f); }; this.disconnect = function () { watchers.splice(watchers.indexOf(f), 1); }; },
	getSelection: function () { return selection; }, getComputedStyle: function (e) { return { cursor: e.pointer ? "pointer" : "auto", textDecorationLine: "none" }; }', $page);
	$page = 'var now = 1000000, timers = [], watchers = [], selection = "", RealDate = Date; Date.now = function () { return now; };
function pass(ms) { now += ms; timers = timers.filter(function (t) { if (t[0] > now) { return true; } t[1](); return false; }); }
function mutate(record) { watchers.slice().forEach(function (f) { f([record || { type: "childList" }]); }); }' . "\n" . $page;

	return $page . '
function one(e, s) { var m = /^([a-z0-9]*)((?:\[[^\]]*\]|\.[\w-]+|:not\(.*\))*)$/i.exec(s.trim()); if (!m) { throw new Error("selector " + s); }
	if (m[1] && e.tagName.toLowerCase() !== m[1]) { return false; }
	return (m[2].match(/:not\([^)]*\)|\[[^\]]*\]|\.[\w-]+/g) || []).every(function (p) {
		if (p.indexOf(":not(") === 0) { return !one(e, p.slice(5, -1)); }
		if (p.charAt(0) === ".") { return (" " + (e.getAttribute("class") || "") + " ").indexOf(" " + p.slice(1) + " ") >= 0; }
		var a = /^\[([\w-]+)(?:(\^?)="?([^"\]]*)"?)?\]$/.exec(p), v = e.getAttribute(a[1]);
		return (v !== null) && ((a[3] === undefined) || (a[2] ? v.indexOf(a[3]) === 0 : v === a[3])); }); }
function real(tag, attrs, parent, text) { var e = el(tag, attrs, parent, text); e.parentNode = e.parentElement; e.childNodes = text ? [{ nodeType: 3, nodeValue: text }] : [];
	e.src = attrs.src; e.closest = function (s) { for (var n = e; n; n = n.parentElement) { if (n.tagName && s.split(",").some(function (p) { return one(n, p); })) { return n; } } return null; };
	e.contains = function (o) { for (; o; o = o.parentElement) { if (o === e) { return true; } } return false; }; return e; }
var place = real("MAIN", {}, null), heading = real("H2", {}, place, "Our services"), picture = real("IMG", { src: "https://www.example.com/files/van.jpg", alt: "Our van" }, place),
	words = real("P", {}, place, "Dear Jane"), blank = real("DIV", {}, place), send = real("BUTTON", { type: "button" }, place, "Send");
function tap(t, more) { var e = { target: t, detail: 1, isTrusted: true, clientX: 5, clientY: 5 }; for (var k in more || {}) { e[k] = more[k]; } listeners.dclick[0](e); return e; }
function stuck() { hide(); var c = beacons.map(function (b) { return b.f.ct ? JSON.parse(b.f.ct) : null; }); return c[c.length - 1] || "nothing"; }';
}

function page_trouble_test_run($code, $words = true)
{
	return page_clicks_script_test_node(page_trouble_test_page($words), $code);
}

function test_page_trouble_script_counts_rage_within_a_second()
{
	$out = page_trouble_test_run('tap(send); pass(400); tap(send); pass(400); tap(send); tap(send); out = stuck();');

	if ($out === null) {
		return;
	}

	pg_assert_same(array('d' => 'desktop', 'r' => array(array('main', 'button', '', 'Send'))), $out, 'three clicks within a second, once a page view');

	foreach (array(
		'tap(send); pass(600); tap(send); pass(600); tap(send);' => 'slower than a second',
		'tap(send); tap(send);' => 'a double click',
		'tap(send); tap(heading); tap(send); tap(heading); tap(send);' => 'not one element',
		'var f = { isTrusted: false }; tap(send, f); tap(send, f); tap(send, f);' => 'clicks of a script',
		'var k = { detail: 0 }; tap(send, k); tap(send, k); tap(send, k);' => 'a key held down',
		'var n = real("INPUT", { type: "text" }, place); tap(n); tap(n); tap(n);' => 'a field, clicked to select its text',
		'selection = "Our services"; tap(heading); tap(heading); tap(heading);' => 'a heading, clicked to select it',
	) as $code => $what) {
		pg_assert_same('nothing', page_trouble_test_run($code . ' out = stuck();'), 'no rage click: ' . $what);
	}
}

// With a mouse the second click in a row selects a word, the third the
// paragraph; tests/js/page_trouble_clicks.js asks a real browser.
function test_page_trouble_script_counts_clicks_that_select_a_text()
{
	$burst = 'function press(e, n, text) { listeners.dmousedown[0]({ detail: n, clientX: 5, clientY: 5 }); selection = text; tap(e, { detail: n }); pass(200); }
		function burst(e) { press(e, 1, ""); press(e, 2, "Our"); press(e, 3, "Our services"); } ';
	$title = array(array('main', 'title', '', 'Our services'));

	foreach (array(
		'burst(heading); pass(1100);' => array('d' => 'desktop', 'x' => $title),
		'press(heading, 1, ""); press(heading, 2, "Our"); pass(1100);' => array('d' => 'desktop', 'x' => $title),
		'burst(words); pass(1100);' => array('d' => 'desktop', 'x' => array(array('main', 'text', '', ''))),
		'heading.pointer = true; burst(heading); pass(1100);' => array('d' => 'desktop', 'r' => $title, 'x' => $title),
		'words.pointer = true; burst(words); pass(1100);' => array('d' => 'desktop', 'r' => array(array('main', 'text', '', 'Dear Jane')), 'x' => array(array('main', 'text', '', 'Dear Jane'))),
		'press(heading, 1, "Our services"); pass(1100);' => 'nothing',
		'selection = "Dear Jane"; press(heading, 1, ""); pass(1100);' => 'nothing',
		'heading.pointer = true; selection = "Dear Jane"; burst(heading); pass(1100);' => 'nothing',
		'press(heading, 1, ""); press(heading, 2, "Our"); selection = "Our services"; pass(1100);' => 'nothing',
		'press(heading, 1, ""); selection = "Our services"; tap(heading, { detail: 2, clientX: 90 }); pass(1100);' => 'nothing',
	) as $code => $expected) {
		$out = page_trouble_test_run($burst . $code . ' out = stuck();');

		if ($out === null) {
			return;
		}

		pg_assert_same($expected, $out, $code);
	}
}

function test_page_trouble_script_counts_a_dead_click()
{
	$out = page_trouble_test_run('[heading, picture, words, send].forEach(function (e) { tap(e); pass(1100); }); tap(picture); pass(1100); out = stuck();');

	if ($out === null) {
		return;
	}

	pg_assert_same(array('d' => 'desktop', 'x' => array(
		array('main', 'title', '', 'Our services'),
		array('main', 'image', '/files/van.jpg', 'Our van'),
		array('main', 'text', '', ''),
	)), $out, 'a heading, a picture, a text by its page part alone; a button is none; once a page view');

	$out = page_trouble_test_run('words.pointer = true; tap(words); pass(1100); tap(heading); pass(1100); out = stuck();', false);
	pg_assert_same(array(array('main', 'text', '', ''), array('main', 'title', '', '')), $out['x'], 'a page drawn for one person: no words of it');

	$out = page_trouble_test_run('words.pointer = true; tap(words); pass(1100); out = stuck();');
	pg_assert_same(array(array('main', 'text', '', 'Dear Jane')), $out['x'], 'a text that looks like a link is named');
}

function test_page_trouble_script_leaves_what_answers()
{
	$cases = array(
		'tap(heading); mutate(); pass(1100);' => 'the page changed',
		'var e = tap(heading); e.defaultPrevented = true; pass(1100);' => 'a script took the click',
		'tap(heading); pass(200); scrollTo(300); pass(1100);' => 'the page scrolled after it',
		'scrollTo(300); pass(100); tap(heading); pass(1100);' => 'the tap that ends a scroll',
		'tap(heading); selection = "services"; pass(1100);' => 'a text selected',
		'listeners.dfocusout[0]({}); tap(heading); pass(1100);' => 'a field left by clicking beside it',
		'heading.onclick = function () {}; tap(heading); pass(1100);' => 'a handler of its own',
		'place.onclick = function () {}; tap(heading); pass(1100);' => 'a handler of the part it is in',
		'window.jQuery = function (e) { return { closest: function (s) { return { length: e.closest(s) ? 1 : 0 }; } }; }; window.jQuery._data = function (n) { return (n === doc) ? { click: [{ selector: "h2" }] } : null; }; heading.parentNode.parentNode = doc; tap(heading); pass(1100);' => 'a jQuery handler handed down from the document',
		'tap(heading);' => 'the page left before the second is over',
		'tap(blank); pass(1100);' => 'an empty place',
		'tap(heading, { isTrusted: false }); pass(1100);' => 'a click of a script',
	);

	foreach (array('LABEL' => '{}', 'SUMMARY' => '{}', 'VIDEO' => '{}', 'CANVAS' => '{}', 'SELECT' => '{}', 'MODEL-VIEWER' => '{}',
		'DIV' => '{ "class": "leaflet-container" }', 'LI' => '{ role: "tab" }', 'SPAN' => '{ "data-bs-toggle": "tooltip" }', 'P' => '{ contenteditable: "true" }') as $tag => $attrs) {
		$cases['tap(real("SPAN", {}, real("' . $tag . '", ' . $attrs . ', place), "Words")); pass(1100);'] = 'inside ' . $tag . ' ' . $attrs;
	}

	foreach ($cases as $code => $what) {
		$out = page_trouble_test_run($code . ' out = stuck();');

		if ($out === null) {
			return;
		}

		pg_assert_same('nothing', $out, 'no dead click: ' . $what);
	}
}

// A site's menu script writes aria-expanded="false" at every tap beside the
// menu: an attribute written with the value it had changed nothing.
function test_page_trouble_script_takes_no_unchanged_value_for_an_answer()
{
	$out = page_trouble_test_run('var menu = real("DIV", { "aria-expanded": "false" }, null);
		tap(heading); mutate({ type: "attributes", attributeName: "aria-expanded", oldValue: "false", target: menu }); pass(1100);
		tap(picture); mutate({ type: "attributes", attributeName: "aria-expanded", oldValue: "true", target: menu }); pass(1100);
		out = stuck();');

	if ($out === null) {
		return;
	}

	pg_assert_same(array(array('main', 'title', '', 'Our services')), $out['x'], 'the menu that closed is an answer, the same value again is none');
}

// An empty layer over a button takes its click: the button is named.
function test_page_trouble_script_names_the_button_under_a_layer()
{
	$out = page_trouble_test_run('doc.elementsFromPoint = function () { return [blank, send, place]; }; tap(blank); pass(1100); out = stuck();');

	if ($out === null) {
		return;
	}

	pg_assert_same(array(array('main', 'button', '', 'Send')), $out['x']);

	$out = page_trouble_test_run('var box = real("DIV", { role: "dialog" }, place), inside = real("DIV", {}, box); doc.elementsFromPoint = function () { return [inside, box, send]; }; tap(inside); pass(1100); out = stuck();');
	pg_assert_same('nothing', $out, 'an open window stands over the page on purpose');
}

function page_trouble_test_form($attrs = '{ action: "/contact", method: "post" }')
{
	return 'var form = real("FORM", ' . $attrs . ', place); form.action = "https://www.example.com" + (form.getAttribute("action") || "/"); form.method = form.getAttribute("method") || "get"; form.querySelector = function () { return null; };
	var phone = real("INPUT", { type: "text", name: "field_12", placeholder: "Phone" }, form); phone.form = form; phone.value = "";
	function type(e, v) { e.value = v; doc.activeElement = e; listeners.dinput[0]({ target: e, isTrusted: true }); }
	function away() { listeners.wpagehide[0]({}); }';
}

function test_page_trouble_script_names_the_field_of_a_form_left()
{
	$out = page_trouble_test_run(page_trouble_test_form() . ' type(phone, "0555 123"); away(); out = beacons;');

	if ($out === null) {
		return;
	}

	pg_assert_same(1, count($out), 'with the clicks, in one request');
	pg_assert_same(array('d' => 'desktop', 'f' => array(array('main', 'field', '/contact', 'Phone'))), json_decode($out[0]['f']['ct'], true));
	pg_assert_true(strpos(json_encode($out), '0555') === false, 'what was typed never leaves the page');

	foreach (array(
		'type(phone, "x"); listeners.dsubmit[0]({ target: form }); away();' => 'sent',
		'type(phone, "x"); type(phone, ""); away();' => 'emptied again',
		'type(phone, "x"); listeners.dreset[0]({ target: form }); away();' => 'reset',
		'type(phone, "x"); hide = function () {}; doc.visibilityState = "hidden"; listeners.dvisibilitychange[0]();' => 'a look at another tab',
		'phone.value = "x"; doc.activeElement = null; listeners.dinput[0]({ target: phone, isTrusted: true }); away();' => 'filled by the browser',
	) as $code => $what) {
		pg_assert_same(array(null), page_trouble_test_run(page_trouble_test_form() . $code . ' out = [beacons[0].f.ct || null];'), 'no form left: ' . $what);
	}

	pg_assert_same(array(null), page_trouble_test_run(page_trouble_test_form('{ action: "/search" }') . 'type(phone, "x"); away(); out = [beacons[0].f.ct || null];'), 'a search or a filter is no form left');
}

// A visitor who looked at another tab sent the clicks then; the form left
// later goes alone, with no second view.
function test_page_trouble_script_sends_a_form_left_after_the_clicks()
{
	$out = page_trouble_test_run(page_trouble_test_form() . ' type(phone, "x"); doc.visibilityState = "hidden"; listeners.dvisibilitychange[0](); away(); away(); out = beacons;');

	if ($out === null) {
		return;
	}

	pg_assert_same(2, count($out));
	pg_assert_same(array('cp', 'cs', 'ct'), array_keys($out[1]['f']), 'no "c": the view was counted');
	pg_assert_same(array('Phone'), array_column(json_decode($out[1]['f']['ct'], true)['f'], 3));
}

// The label of a radio button, or of one of several check boxes, is the answer.
function test_page_trouble_script_never_names_the_answer_picked()
{
	$form = page_trouble_test_form() . ' var set = real("FIELDSET", {}, form), legend = real("LEGEND", {}, set, "Do you smoke?"), boxes = [];
	function box(type, name, answer) { var b = real("INPUT", { type: type, name: name }, set); b.type = type; b.form = form; b.checked = true; b.labels = [real("LABEL", {}, set, answer)]; boxes.push(b); return b; }
	set.querySelector = function () { return legend; }; set.querySelectorAll = function () { return boxes; }; form.elements = boxes;
	function left() { away(); return JSON.parse(beacons[0].f.ct).f[0][3]; }';

	foreach (array(
		'var yes = box("radio", "smoke", "Yes, every day"); box("radio", "smoke", "No"); type(yes, "1"); out = left();' => array('Do you smoke?', 'the legend of the question'),
		'var tea = box("checkbox", "drinks[]", "Tea"); box("checkbox", "drinks[]", "Beer"); type(tea, "1"); out = left();' => array('Do you smoke?', 'one of several check boxes'),
		'var first = box("radio", "smoke", "Yes"); box("radio", "drink", "No"); type(first, "1"); out = left();' => array('smoke', 'a legend over several questions names none of them'),
		'var alone = box("radio", "440", "Yes"); set.tagName = "DIV"; type(alone, "1"); out = left();' => array('440', 'the number of its row, which the server names'),
		'var terms = box("checkbox", "terms", "I accept the terms"); type(terms, "1"); out = left();' => array('I accept the terms', 'a check box that stands alone is the field itself'),
	) as $code => $expected) {
		$out = page_trouble_test_run($form . $code);

		if ($out === null) {
			return;
		}

		pg_assert_same($expected[0], $out, $expected[1]);
	}
}

// A label can show what was typed or the name of the file picked.
function test_page_trouble_script_names_a_field_before_its_label_repeats_what_was_typed()
{
	$out = page_trouble_test_run(page_trouble_test_form() . ' var label = real("LABEL", {}, form, "Budget"); phone.labels = [label];
		type(phone, "7"); label.innerText = "Budget 7"; type(phone, "75"); label.innerText = "Budget 75"; away(); out = beacons;');

	if ($out === null) {
		return;
	}

	pg_assert_same(array('Budget'), array_column(json_decode($out[0]['f']['ct'], true)['f'], 3));
}

// "Found 3 results for: jane doe" says what the visitor typed.
function test_page_trouble_script_keeps_no_words_of_the_address()
{
	foreach (array(
		array('?query=Jane+DOE&page=2', 'Found 3 results for: jane doe', ''),
		array('?query=J%C3%BCrgen', "Results for\n  J\u{00FC}rgen", ''),
		array('?q=100%', 'Sold 100%', ''),
		array('?page=2&sort=', '2 rooms by the sea', '2 rooms by the sea'),
		array('', 'Our services', 'Our services'),
	) as $case) {
		$out = page_trouble_test_run('window.location.search = ' . json_encode($case[0]) . '; heading.innerText = ' . json_encode($case[1]) . '; tap(heading); pass(1001); out = stuck();');

		if ($out === null) {
			return;
		}

		pg_assert_same(array(array('main', 'title', '', $case[2])), $out['x'], $case[1]);
	}
}

// A theme's wrapper that closes the menu listens to every click of the page.
function test_page_trouble_script_takes_no_wrapper_s_handler_for_the_element_s()
{
	$handler = 'doc.documentElement.scrollWidth = 1400; var kept = null;
		window.jQuery = function () { return { closest: function () { return []; } }; }; window.jQuery._data = function (n) { return n === kept ? { click: [{}] } : null; };
		kept = place; place.offsetWidth = 1400; place.offsetHeight = HEIGHT; tap(heading); pass(1001); out = stuck();';
	$out = page_trouble_test_run(str_replace('HEIGHT', '3900', $handler));

	if ($out === null) {
		return;
	}

	pg_assert_same(array('d' => 'desktop', 'x' => array(array('main', 'title', '', 'Our services'))), $out, 'a handler on the whole page');
	pg_assert_same('nothing', page_trouble_test_run(str_replace('HEIGHT', '600', $handler)), 'a handler on the card it stands in');
}

// A form whose own script refuses it was not sent, whatever its submit event.
function test_page_trouble_script_counts_a_form_its_script_refused()
{
	$send = ' type(phone, "x"); form.querySelector = function (s) { return (WRONG && s.indexOf("input:invalid") >= 0) ? phone : null; };
		var sending = { target: form }; listeners.dsubmit[0](sending); sending.defaultPrevented = HELD; pass(1); away(); out = [beacons[0].f.ct || null];';
	$out = page_trouble_test_run(page_trouble_test_form() . str_replace(array('WRONG', 'HELD'), 'true', $send));

	if ($out === null) {
		return;
	}

	pg_assert_same(array('Phone'), array_column(json_decode((string) $out[0], true)['f'] ?? array(), 3), 'held back over a wrong field');
	pg_assert_same(array(null), page_trouble_test_run(page_trouble_test_form() . str_replace(array('WRONG', 'HELD'), array('false', 'true'), $send)), 'a script sends it itself');
	pg_assert_same(array(null), page_trouble_test_run(page_trouble_test_form() . str_replace(array('WRONG', 'HELD'), array('true', 'false'), $send)), 'the browser sends it');
}

// Arrows are clicked fast to get somewhere, not because they fail.
function test_page_trouble_script_counts_no_arrow_as_rage()
{
	foreach (array('"data-pg-scroll": "next"', '"data-pg-qty-action": "inc"', '"data-slide": "next"', '"data-vc-arrow": "next"', '"class": "slick-arrow"') as $attribute) {
		$out = page_trouble_test_run('var arrow = real("BUTTON", { type: "button", ' . $attribute . ' }, place, "Next"); tap(arrow); tap(arrow); tap(arrow); out = stuck();');

		if ($out === null) {
			return;
		}

		pg_assert_same('nothing', $out, $attribute);
	}

	pg_assert_same('nothing', page_trouble_test_run('var viewer = real("DIV", { "class": "pgl-overlay pgl-open", role: "dialog" }, null), zoom = real("BUTTON", { type: "button" }, viewer, "Zoom in"); tap(zoom); tap(zoom); tap(zoom); out = stuck();'), 'the picture viewer');
}

// A design that loads its own jQuery stands beside the software's copy.
function test_page_trouble_script_asks_both_copies_of_jquery()
{
	$out = page_trouble_test_run('var none = function () { return { closest: function () { return []; } }; }, own = function () { return { closest: function () { return []; } }; };
		none._data = function () { return null; }; own._data = function (n) { return n === heading ? { click: [{}] } : null; };
		window.jQuery = none; window.software_$ = own; tap(heading); pass(1001); out = stuck();');

	if ($out === null) {
		return;
	}

	pg_assert_same('nothing', $out);
}

// Safari gives a box, a slider or a file button no focus when it is clicked.
function test_page_trouble_script_counts_a_box_that_took_no_focus()
{
	$out = page_trouble_test_run(page_trouble_test_form() . ' phone.type = "checkbox"; phone.checked = true; doc.activeElement = null; listeners.dinput[0]({ target: phone, isTrusted: true }); away(); out = [beacons[0].f.ct || null];');

	if ($out === null) {
		return;
	}

	pg_assert_same(array('Phone'), array_column(json_decode((string) $out[0], true)['f'] ?? array(), 3));
}

// The script and the server hold the same lines: what one sends the other reads.
function test_page_trouble_server_reads_what_the_script_sends()
{
	$out = page_trouble_test_run('[heading, picture, words].forEach(function (e) { tap(e); pass(1100); }); tap(send); tap(send); tap(send); hide(); out = beacons[0].f.ct;');

	if ($out === null) {
		return;
	}

	$read = pg_page_trouble_parse($out, 'www.example.com');
	pg_assert_same(array('rage', 'dead', 'dead', 'dead'), array_column($read['rows'], 0));
}
