<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Panel screens on paper: the print block of backend.src.css (no fixed bar,
 * no clipped box, a list that stays a table, whole rows and heading rows)
 * and the script that turns a dark panel light while it is printed.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function panel_print_page_source($path)
{
	return (string) file_get_contents(dirname(__DIR__) . '/pinegrap/' . $path);
}

// The print block with its comments taken out and its white space collapsed.
function panel_print_page_block()
{
	$css = panel_print_page_source('assets/css/backend.src.css');
	$start = strpos($css, '/* A panel screen on paper');

	if ($start === false) {
		return '';
	}

	return preg_replace('/\s+/', ' ', preg_replace('~/\*.*?\*/~s', '', substr($css, $start)));
}

function test_panel_print_page_hides_what_is_pressed()
{
	$block = panel_print_page_block();

	pg_assert_contains('@layer custom { @media print {', $block);
	$hidden = substr($block, 0, (int) strpos($block, 'display: none !important'));

	foreach (array('#button_bar', '.pg-toolbar', '.btn:not(.btn-check:has(:checked))', '.position-sticky.order-3', '.pg-list-table-bar', '.toast-container', '.ws-composer') as $part) {
		pg_assert_contains($part . ',', $hidden, $part);
	}
}

function test_panel_print_page_cuts_nothing()
{
	$block = panel_print_page_block();

	pg_assert_true((bool) preg_match('/\.pg-list-table-scroll,[^{}]*\.pg-report-frame-body,[^{}]*\.ws-pane,[^{}]*\{ max-height: none !important; overflow: visible !important;/', $block), 'scroll boxes are released');
	pg_assert_contains('thead { display: table-header-group; }', $block);
	pg_assert_contains('tfoot { display: table-row-group; }', $block);
	pg_assert_true((bool) preg_match('/ tr, .list-group-item, canvas,[^{}]*\{ break-inside: avoid;/', $block), 'rows and charts stay whole');
	pg_assert_contains(':is(.pg-sort-btn, .pg-list-table-sort) { display: contents !important; }', $block);
}

// Runs pg_print_light.js under Node over made-up boxes and tells the marks they
// carry while the page is printed and after it.
function panel_print_page_marks($boxes)
{
	if (!function_exists('exec')) {
		return null;
	}

	@exec('node --version 2>&1', $version, $status);

	if ($status !== 0) {
		return null;
	}

	$script = 'var on = {}, boxes = ' . json_encode($boxes) . ';'
		. 'boxes.forEach(function (b) { b.marks = {}; b.querySelector = function () { return null; }; b.setAttribute = function (n) { b.marks[n] = 1; }; b.removeAttribute = function (n) { delete b.marks[n]; };'
		. ' b.getClientRects = function () { return b.hidden ? [] : [{ width: b.width, height: b.clientHeight }]; }; });'
		. 'var window = { addEventListener: function (n, f) { on[n] = f; }, getComputedStyle: function (b) { return { overflowX: b.x || "visible", overflowY: b.y || "visible" }; } };'
		. 'var document = { documentElement: { getAttribute: function () { return null; }, setAttribute: function () {} },'
		. ' querySelectorAll: function (s) { return /iframe/.test(s) ? [] : boxes; } };'
		. "\n" . panel_print_page_source('assets/js/pg_print_light.js') . "\n"
		. 'function told() { return boxes.map(function (b) { return Object.keys(b.marks).sort().join("+") || "-"; }).join(" "); }'
		. 'on.beforeprint(); var out = told(); on.afterprint(); console.log(out + "|" + told());';
	$file = tempnam(sys_get_temp_dir(), 'pgprint');
	file_put_contents($file, $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $status);
	unlink($file);

	return implode("\n", $out);
}

// My Calendar's week printed the hours in view alone: whatever box scrolls on
// the screen is opened while the page is printed, so a new one needs no rule.
function test_panel_print_page_opens_every_scroll_box()
{
	$told = panel_print_page_marks(array(
		array('tagName' => 'DIV', 'width' => 900, 'clientHeight' => 600, 'scrollHeight' => 1150, 'y' => 'auto', 'x' => 'auto'),
		array('tagName' => 'DIV', 'width' => 900, 'clientHeight' => 130, 'scrollHeight' => 130, 'y' => 'auto', 'x' => 'auto'),
		array('tagName' => 'DIV', 'width' => 600, 'clientHeight' => 130, 'scrollHeight' => 400, 'y' => 'hidden', 'x' => 'hidden'),
		array('tagName' => 'TEXTAREA', 'width' => 600, 'clientHeight' => 130, 'scrollHeight' => 400, 'y' => 'auto', 'x' => 'auto'),
		array('tagName' => 'DIV', 'width' => 900, 'clientHeight' => 130, 'scrollHeight' => 400, 'y' => 'auto', 'x' => 'auto', 'hidden' => true),
	));

	if ($told !== null) {
		pg_assert_same('data-pg-paper-open+data-pg-paper-tall+data-pg-paper-whole data-pg-paper-open - - -|- - - - -', $told);
	}

	$block = panel_print_page_block();

	pg_assert_contains('[data-pg-paper-open] { max-height: none !important; overflow: visible !important; }', $block);
	pg_assert_contains('.ws-mycal-hours { --ws-mycal-hour: 2rem; } @media (orientation: landscape) { .ws-mycal-hours { --ws-mycal-hour: 1.2rem; } }', $block, 'a day of 24 hours fits a sheet');
	pg_assert_contains('[data-pg-paper-whole] { height: auto !important; }', $block);
	pg_assert_contains('[data-pg-paper-tall] { break-inside: auto !important; }', $block);
}

// A card taller than a sheet was moved whole to the next one: the first sheet
// held the heading alone. The height is reckoned at the width of the paper.
function test_panel_print_page_lets_a_tall_card_break()
{
	$told = panel_print_page_marks(array(
		array('tagName' => 'DIV', 'width' => 1100, 'clientHeight' => 700, 'scrollHeight' => 700),
		array('tagName' => 'DIV', 'width' => 1100, 'clientHeight' => 200, 'scrollHeight' => 200),
		array('tagName' => 'DIV', 'width' => 300, 'clientHeight' => 300, 'scrollHeight' => 300),
	));

	pg_assert_contains('.ws-shell, .ws-cal.card, #content .row:has(> .col-12:only-child) { display: block; }', panel_print_page_block());

	if ($told !== null) {
		pg_assert_same('data-pg-paper-tall - -|- - -', $told);
	}
}

// The task board: a due date, a title and a figure's name are printed whole,
// a card stays in one piece, and what is only typed or pressed is left out.
function test_panel_print_page_board_words_are_whole()
{
	$block = panel_print_page_block();
	$hidden = substr($block, 0, (int) strpos($block, 'display: none !important'));

	foreach (array('.ws-cb-line', '.ws-cb-add-col', '.ws-news') as $part) {
		pg_assert_contains($part . ',', $hidden, $part);
	}

	pg_assert_contains('.ws-cal-day, .ws-cb-card, .ws-msg { break-inside: avoid; }', $block);
	pg_assert_contains('.ws-pane-board :is(.ws-cb-title, .ws-cb-meta > .ws-cb-due, .ws-cb-due-text), .ws-cb-figure-label { overflow: visible; max-width: none; -webkit-line-clamp: none; line-clamp: none; white-space: normal; }', $block);
	pg_assert_contains(':is(.ws-cal-span, .ws-legend-swatch,', $block, 'the legend keeps its colours');
	pg_assert_contains('.ws-pane-board .ws-cb-meta > .ws-cb-due { flex: 0 1 auto; }', $block);
}

// The panes of the flow editor float over its canvas: on paper they covered
// the boxes.
function test_panel_print_page_flow_panes_do_not_cover_boxes()
{
	$block = panel_print_page_block();
	$hidden = substr($block, 0, (int) strpos($block, 'display: none !important'));

	foreach (array('.wsf-strip', '.wsf-palette', '.wsf-side', '.wsf-setup', '.wsf-plus') as $part) {
		pg_assert_contains($part . ',', $hidden, $part);
	}
}

// What a list or a conversation leaves off the paper is said on it.
function test_panel_print_page_says_what_is_missing()
{
	$block = panel_print_page_block();
	$css = panel_print_page_source('assets/css/backend.src.css');

	pg_assert_contains('.pg-paper-note { display: block !important;', $block);
	pg_assert_true((bool) preg_match('/\.pg-paper-note \{\s*display: none;/', $css), 'not on the screen');

	$js = panel_print_page_source('assets/js/workspace.js');
	$at = (int) strpos($js, "older.addEventListener('click', function () { self.loadOlder(older); });");
	pg_assert_contains("el('div', 'pg-paper-note', t('older_on_paper'))", substr($js, $at, 300));
	pg_assert_contains("'older_on_paper'", panel_print_page_source('includes/workspace/screen.php'));

	require_once dirname(__DIR__) . '/pinegrap/includes/fn/site_log_list.php';
	$folded = pg_site_log_list_description(str_repeat("A long line of a message.\n", 20), false, 'a');
	pg_assert_contains('class="pg-paper-note" data-pg-note="', $folded);
	pg_assert_true(strpos(strip_tags($folded), 'before printing') === false, "the row's search does not read the note");
	pg_assert_contains('.pg-paper-note[data-pg-note]::before { content: attr(data-pg-note);', $block);
	pg_assert_contains('.pg-log-msg:not(.pg-log-clip) + .pg-paper-note { display: none !important; }', panel_print_page_source('view_log.php'), 'nor one that is unfolded');
	pg_assert_true(strpos(pg_site_log_list_description('Short.', false, 'b'), 'pg-paper-note') === false, 'a short message carries no note');
}

// A portrait page is narrower than the phone width, where a list is drawn as
// cards: the print block makes it a table again.
function test_panel_print_page_lists_stay_tables()
{
	$block = panel_print_page_block();
	$list = ':is(.pg-list-table-grid, .wsf-flow-table)';

	pg_assert_contains($list . ' { display: table !important;', $block);
	pg_assert_contains($list . ' > thead { display: table-header-group !important; position: static !important;', $block);
	pg_assert_contains($list . ' > * > tr:not([hidden]) { display: table-row !important;', $block);
	pg_assert_contains(':not([hidden], [data-pg-col="actions"], .pg-list-table-card-more) { display: table-cell !important;', $block);
	pg_assert_contains('white-space: normal !important; overflow-wrap: break-word !important; }', $block, 'a name is not split into letters');
	pg_assert_contains('th:nth-child(12 of :not([hidden]))) > :is(thead, tbody, tfoot) > tr > :is(th, td) { padding: 3px 3px !important; font-size: 11px !important;', $block, 'a list of many columns fits the sheet');
	pg_assert_contains($list . ' > tbody > tr > td::before { content: none !important; }', $block, 'no column name in front of a value');
}

// A stretched card moved to the next sheet kept its earlier height, and the
// days after a full one were drawn over its bookings.
function test_panel_print_page_cards_do_not_overlap()
{
	$block = panel_print_page_block();

	pg_assert_contains('.card.h-100 { height: auto !important; }', $block);
	pg_assert_contains('.pg-bookings-week { display: block; }', $block);
	pg_assert_contains(' tr, .list-group-item,', $block, 'a booking stays whole');
	pg_assert_contains('.mb-12 { margin-bottom: 1rem !important; }', $block, 'no empty last sheet');
}

// The margin under the last card stood in a flex column, which keeps it at the
// foot of a sheet, and the two unseen lines a screen reader hears lay after
// it: the queue desk printed one more sheet with nothing on it.
function test_panel_print_page_ends_with_its_last_card()
{
	$block = panel_print_page_block();
	$hidden = substr($block, 0, (int) strpos($block, 'display: none !important'));

	pg_assert_contains('.software-container.expanded, .software-content { display: block !important; }', $block);
	pg_assert_contains('#pg_live_polite, #pg_live_assertive,', $hidden);
}

// The shared board's page: the room under its last card, kept by the column,
// the row of columns and the page, went to a sheet of its own.
function test_panel_print_page_shared_board_ends_with_its_last_card()
{
	$css = panel_print_page_source('assets/css/workspace_guest.css');
	$print = preg_replace('/\s+/', ' ', preg_replace('~/\*.*?\*/~s', '', substr($css, (int) strrpos($css, '@media print {'))));

	pg_assert_contains('gap: 1.25rem .75rem;', $print);
	pg_assert_contains('.pg-sb-col { width: auto; min-width: 0; margin-bottom: -.5rem; }', $print);
	pg_assert_contains('.pg-guest-shared, .pg-sb, .pg-sb-cols, .pg-sb-col { padding-bottom: 0; }', $print);
}

// The printed order: its payment lines follow the totals, without the gap
// that sent them to a sheet of their own.
function test_panel_print_page_order_payment_follows_totals()
{
	$source = panel_print_page_source('print_order.php');
	$start = (int) strpos($source, '$output_payment_information =' . "\n");
	$part = substr($source, $start, (int) strpos($source, '$output_user_row', $start) - $start);

	pg_assert_contains("lang('Payment Method')", $part);
	pg_assert_true(strpos($part, 'mt-5') === false, 'no gap above');
	pg_assert_true(strpos($part, '<br/>') === false, 'no empty line below');
}

function test_panel_print_page_dark_panel_prints_light()
{
	if (!function_exists('exec')) {
		return;
	}

	@exec('node --version 2>&1', $version, $status);

	if ($status !== 0) {
		return;
	}

	$source = panel_print_page_source('assets/js/pg_print_light.js');

	$script = 'var on = {}, attrs = {}, box = { clientHeight: 200, style: { height: "200px" } };'
		. 'var frame = { parentElement: box, contentDocument: { body: { scrollHeight: 900 } } };'
		. 'var window = { addEventListener: function (n, f) { on[n] = f; } };'
		. 'var document = { documentElement: { getAttribute: function (n) { return attrs[n] || null; }, setAttribute: function (n, v) { attrs[n] = v; } }, querySelectorAll: function (s) { return /iframe/.test(s) ? [frame] : []; } };'
		. "\n" . $source . "\n"
		. 'var out = [];'
		. 'function step(n) { on[n](); out.push(attrs["data-bs-theme"] + " " + box.style.height); }'
		. 'attrs["data-bs-theme"] = "dark"; step("beforeprint"); step("beforeprint"); step("afterprint");'
		. 'attrs["data-bs-theme"] = "light"; step("beforeprint"); step("afterprint");'
		. 'console.log(out.join("|"));';
	$file = tempnam(sys_get_temp_dir(), 'pgprint');
	file_put_contents($file, $script);
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $status);
	unlink($file);

	pg_assert_same('light 940px|light 940px|dark 200px|light 940px|light 200px', implode("\n", $out));
}
