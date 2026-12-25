<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The pure rules of the Page Design Studio home's script
 * (assets/js/designer_home.js, window.PgDesignerHome): which page chips stay
 * drafts after "Put on the site", what leaving the rename box does after a
 * refused name, which design takes the focus after a delete under a search,
 * and the address left once ?start= has opened the New design window. Runs
 * in Node; skipped where Node cannot run.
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

// Runs `$code` in Node with window.PgDesignerHome loaded as H (the page part
// of the script stops at once: there is no #sdh-config); its `out` comes
// back decoded. Null when Node cannot run.
function designer_home_js_test_node($code)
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

	$file = PG_FUNCTIONS_DIR . '/assets/js/designer_home.js';
	pg_assert_true(is_file($file), 'designer_home.js exists');

	if (!is_file($file)) {
		return null;
	}

	$script = "var window = {}, document = { getElementById: function () { return null; } };\n"
		. pg_test_read_source($file) . "\n"
		. "var H = window.PgDesignerHome || {}, out = null;\n"
		. $code . "\n"
		. 'console.log(JSON.stringify(out));';

	$tmp = @tempnam(sys_get_temp_dir(), 'pgdh');

	if ($tmp === false) {
		return null;
	}

	file_put_contents($tmp, $script);
	$out = array();
	@exec('node ' . escapeshellarg($tmp) . ' 2>&1', $out, $status);
	@unlink($tmp);

	pg_assert_same(0, $status, 'the Node script runs: ' . implode("\n", array_slice($out, 0, 8)));

	return json_decode(implode("\n", $out), true);
}

// "Put on the site": a draft a prototype link holds stays a draft, so its
// chip keeps the dashed outline; the answer lists the drafts left.
function test_designer_home_js_chip_draft_after_publish()
{
	$res = designer_home_js_test_node('out = typeof H.chipDraft !== "function" ? "missing" : ['
		. ' H.chipDraft("12", false, [12]), H.chipDraft("13", false, [12]),'
		. ' H.chipDraft("12", true, [13]), H.chipDraft("13", true, [13]),'
		. ' H.chipDraft("12", true, null), H.chipDraft("12", false, undefined)];');

	if ($res === null) {
		return;
	}

	pg_assert_same(array('1', '0', '0', '1', '1', '0'), $res, 'held draft stays; a page the move left keeps its state; an older answer paints as before');
}

// After a refused name, leaving the box with that name puts the old one
// back instead of sending it again and taking the focus back (a phone has
// no Escape); Enter still tries again, a changed name is sent.
function test_designer_home_js_rename_step_after_refusal()
{
	$res = designer_home_js_test_node('out = typeof H.renameStep !== "function" ? "missing" : ['
		. ' H.renameStep("  Kafe  ", "Kafe", "", true), H.renameStep("", "Kafe", "", false),'
		. ' H.renameStep("Yeni", "Kafe", "", true), H.renameStep("Yeni", "Kafe", "Yeni", true),'
		. ' H.renameStep("Yeni ", "Kafe", "Yeni", false), H.renameStep("Yeni 2", "Kafe", "Yeni", true)];');

	if ($res === null) {
		return;
	}

	pg_assert_same(array(
		array('act' => 'finish', 'value' => 'Kafe'),
		array('act' => 'finish', 'value' => ''),
		array('act' => 'save', 'value' => 'Yeni'),
		array('act' => 'finish', 'value' => 'Yeni'),
		array('act' => 'save', 'value' => 'Yeni'),
		array('act' => 'save', 'value' => 'Yeni 2'),
	), $res);
}

// A design deleted while a search is typed hands the focus to the next
// design the search shows, else the one before it; none when none shows.
function test_designer_home_js_next_shown_after_delete()
{
	$res = designer_home_js_test_node('out = typeof H.nextShown !== "function" ? "missing" : ['
		. ' H.nextShown([false, false, false], 1), H.nextShown([false, false, true, false], 1),'
		. ' H.nextShown([false, true, false, true], 2), H.nextShown([true, false, true], 1),'
		. ' H.nextShown([false], 0)];');

	if ($res === null) {
		return;
	}

	pg_assert_same(array(2, 3, 0, -1, -1), $res);
}

// ?start= opens the New design window once: the address keeps everything
// else, so a reload (the one after deleting the large design among them)
// does not open it again.
function test_designer_home_js_address_without_start()
{
	$res = designer_home_js_test_node('out = typeof H.withoutStart !== "function" ? "missing" : ['
		. ' H.withoutStart("https://x.test/pg/view_system_styles.php?start=template&from=pages"),'
		. ' H.withoutStart("https://x.test/pg/view_system_styles.php?start=blank"),'
		. ' H.withoutStart("https://x.test/pg/view_system_styles.php?from=pages#top"),'
		. ' H.withoutStart("https://x.test/pg/view_system_styles.php?a=1&start=zip&b=2")];');

	if ($res === null) {
		return;
	}

	pg_assert_same(array(
		'https://x.test/pg/view_system_styles.php?from=pages',
		'https://x.test/pg/view_system_styles.php',
		'https://x.test/pg/view_system_styles.php?from=pages#top',
		'https://x.test/pg/view_system_styles.php?a=1&b=2',
	), $res);
}

// The delete confirmation names at most five pages a row, then "+N more":
// a footer placed on 150 pages stays one line.
function test_designer_home_js_usage_line_cut()
{
	$res = designer_home_js_test_node('var many = []; for (var i = 1; i <= 150; i++) { many.push("P" + i); }'
		. ' out = typeof H.usageLine !== "function" ? "missing" : ['
		. ' H.usageLine(["A", "B"], 5, "+{var} more"),'
		. ' H.usageLine(["A", "B", "C", "D", "E"], 5, "+{var} more"),'
		. ' H.usageLine(many, 5, "+{var} more"),'
		. ' H.usageLine([], 5, "+{var} more")];');

	if ($res === null) {
		return;
	}

	pg_assert_same(array('A, B', 'A, B, C, D, E', 'P1, P2, P3, P4, P5, +145 more', ''), $res, 'five pages, then the rest counted');
}

// pgConfirm()'s dialog scrolls its body: its buttons stay on the screen
// however long the message is, and the message keeps its lines.
function test_designer_home_confirm_body_scrolls()
{
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/backend.src.js');
	$start = strpos($js, 'window.pgConfirm = function');
	pg_assert_true($start !== false, 'pgConfirm is found');
	$fn = substr($js, $start, 4200);

	// Its body scrolls by the rule every dialog follows
	// (tests/dialog_tall_content_test.php); no class of its own is needed.
	pg_assert_contains("'dialog pg-dialog-centered pg-confirm'", $fn, 'the dialog is a plain centred one');
	pg_assert_contains('class="dialog-body pg-confirm-body"', $fn, 'the body carries its own class');

	$css = (string) pg_test_css_bundle_text('assets/css/backend.min.css');
	pg_assert_true((bool) preg_match('/\.pg-confirm-body\s*\{[^}]*white-space:\s*pre-line/', $css), 'the message keeps its lines');
}

// The rows of a design's menu: a classic style listed as a design is opened,
// viewed and put on or taken off the site, but never renamed, turned into a
// template or deleted here (the server refuses each of them for a style
// that is not a visual design); a content role gets no design row at all.
function test_designer_home_js_design_acts_classic_style()
{
	$res = designer_home_js_test_node('out = typeof H.designActs !== "function" ? "missing" : ['
		. ' H.designActs({ canChange: true, canDraft: true, canTemplate: true, classic: false, view: true, pages: 3, drafts: 1, offable: 1 }),'
		. ' H.designActs({ canChange: true, canDraft: true, canTemplate: true, classic: true, view: true, pages: 3, drafts: 1, offable: 1 }),'
		. ' H.designActs({ canChange: false, canDraft: false, canTemplate: false, classic: false, view: true, pages: 3, drafts: 1, offable: 1 }),'
		. ' H.designActs({ canChange: true, canDraft: true, canTemplate: true, classic: false, view: false, pages: 0, drafts: 0, offable: 0 })];');

	if ($res === null) {
		return;
	}

	pg_assert_same(array(
		array(array('open', 'newtab', 'add'), array('view', 'on', 'off'), array('rename', 'template'), array('delete')),
		array(array('open', 'newtab', 'add'), array('view', 'on', 'off'), array(), array()),
		array(array('open', 'newtab'), array('view'), array(), array()),
		array(array('open', 'newtab', 'add'), array(), array('rename'), array('delete')),
	), $res);
}

// A name put into a message is put in as typed: "$&", "$'" and "$$" are
// not the replacement patterns of String.prototype.replace.
function test_designer_home_js_fill_keeps_dollar_signs()
{
	$res = designer_home_js_test_node('out = typeof H.fill !== "function" ? "missing" : ['
		. ' H.fill("The design \"{name}\" will be deleted.", "{name}", "Shop $& co"),'
		. ' H.fill("No design matches “{var}”.", "{var}", "$\'x$$"),'
		. ' H.fill("{n} page(s)", "{n}", 4)];');

	if ($res === null) {
		return;
	}

	pg_assert_same(array('The design "Shop $& co" will be deleted.', 'No design matches “$\'x$$”.', '4 page(s)'), $res);
}

// A row chosen from the menu hands the focus back to the card, the chip or
// the ⋯ button before it runs: the menu it was in is hidden, and the
// keyboard would otherwise start again at the page's top.
function test_designer_home_js_menu_row_returns_the_focus()
{
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/designer_home.js');
	$at = strpos($js, "menu.addEventListener('click'");
	pg_assert_true($at !== false, 'the menu click handler is found');
	$fn = substr($js, $at, 900);
	pg_assert_true((bool) preg_match('/closeMenu\(true\);\s*run\(button\.dataset\.act, target\);/', $fn), 'the focus returns before the row runs');
}

// A design renamed while a search is typed is searched again under its new
// name, as a deleted one is: a tile the search no longer matches leaves.
function test_designer_home_js_rename_runs_the_search_again()
{
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/designer_home.js');
	$at = strpos($js, "sub_action: 'design_rename'");
	pg_assert_true($at !== false, 'the rename request is found');
	$fn = substr($js, $at, 1800);
	pg_assert_true((bool) preg_match("/column\\.dataset\\.name = res\\.name;[\\s\\S]*filter\\.dispatchEvent\\(new Event\\('input'\\)\\)/", $fn), 'the search runs again after a rename');
}
