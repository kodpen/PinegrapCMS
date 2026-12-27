<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * "Edit content here" on a formatted text: what a letter typed in place
 * holds, which value a change that waits is compared with, and the save
 * that refuses a formatted text sent as its own markup in words. The part's
 * functions run in Node; skipped where Node cannot run.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/record_edit.php');

function record_edit_rich_text_cut($name)
{
	$src = str_replace("\r\n", "\n", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer_recordedit.js'));
	$at = strpos($src, 'function ' . $name . '(');
	pg_assert_true($at !== false, $name . ' is in the part');
	$end = strpos($src, "\n    }\n", (int) $at);

	return substr($src, (int) $at, (int) $end - (int) $at + 6) . "\n";
}

// The functions of the part, then $code, in Node; null where it cannot run.
function record_edit_rich_text_node($names, $code)
{
	if (!function_exists('exec')) {
		return null;
	}

	$out = array();
	$status = 1;
	@exec('node --version 2>&1', $out, $status);
	$file = ($status === 0) ? @tempnam(sys_get_temp_dir(), 'pgrer') : false;

	if ($file === false) {
		return null;
	}

	file_put_contents($file, implode('', array_map('record_edit_rich_text_cut', $names)) . $code);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $status);
	@unlink($file);
	pg_assert_same(0, $status, 'the Node script runs: ' . implode("\n", array_slice($out, 0, 8)));

	return json_decode(implode("\n", $out), true);
}

// A letter typed holds the element's markup for a formatted text, never its
// words escaped; one typed and taken back holds the value it began with.
function test_record_edit_rich_text_typed()
{
	$got = record_edit_rich_text_node(array('held', 'typed'),
		'var kept = [], multi = false; function field() { return { multiline: multi }; } function change(fid, v) { kept.push(v); }' . "\n"
		. 'var R = {}; function type(control, before, start, now) { var el = {}; el[control === "rich" ? "innerHTML" : "textContent"] = now;'
		. ' R.open = { el: el, fid: 1, before: before, same: start, s: { control: control, prop: "text" } }; typed(el); }' . "\n"
		. 'type("rich", "<p>One</p><p>Two</p>", "<p>One</p><p>Two</p>", "<p>One</p><p>Two!</p>");'
		. 'type("rich", "<p>A&nbsp;<img src=\'a.png\'/></p>", "<p>A&nbsp;<img src=\"a.png\"></p>", "<p>A&nbsp;<img src=\"a.png\"></p>");'
		. 'type("text", "A & <b>", "A & <b>", "A & <b>\n!");'
		. 'multi = true; type("text", "a\r\nb", "a\nb", "a\nb!"); type("text", "a\r\nb", "a\nb", "a\nb"); type("text", "a\nb", "a\nb", "a\nb!");' . "\n"
		. 'console.log(JSON.stringify(kept));');

	if ($got !== null) {
		pg_assert_same(array('<p>One</p><p>Two!</p>', "<p>A&nbsp;<img src='a.png'/></p>", 'A & <b> !', "a\r\nb!", "a\r\nb", "a\nb!"), $got);
	}
}

// An answered save: a change it did not carry keeps the value it started
// from, so someone else's value meets it as a conflict.
function test_record_edit_rich_text_take_fields()
{
	$got = record_edit_rich_text_node(array('takeFields'),
		'var R = { base: { 1: "a", 2: "b", 3: "c", 4: "d" }, edits: { 1: "a2", 2: "b2", 4: "new" }, names: {} };' . "\n"
		. 'takeFields([{ id: 1, value: "a1" }, { id: 2, value: "theirs" }, { id: 3, value: "theirs" }, { id: 4, value: "new" }, { id: 5, value: "e" }], { 1: "a1" });' . "\n"
		. 'console.log(JSON.stringify(R.base));');

	if ($got !== null) {
		pg_assert_same(array('1' => 'a1', '2' => 'b', '3' => 'theirs', '4' => 'new', '5' => 'e'), $got);
	}

	pg_assert_contains('takeFields(R.read.fields, R.sent);', record_edit_rich_text_cut('saved'));
}

// The value the page drew is put back as the page drew it; a formatted text
// is edited in its formatted form wherever it stands, in the element that
// holds it, and is left to the panel when none does.
function test_record_edit_rich_text_in_place()
{
	pg_assert_contains('if (s.drawn !== undefined && v === s.was) { s.el.innerHTML = s.drawn; return; }', record_edit_rich_text_cut('show'));
	pg_assert_contains("var rich = s.control === 'rich';", record_edit_rich_text_cut('startEdit'));
	pg_assert_contains('if (!el) return;', record_edit_rich_text_cut('spots'));
	pg_assert_contains("el.tagName !== 'P'", record_edit_rich_text_cut('drawnRich'));
}

function test_record_edit_rich_text_markup_as_words()
{
	$stored = '<p>Two <strong>hundred</strong> singers</p><p class="x">Next</p>';

	pg_assert_true(pg_rec_edit_markup_as_words(htmlspecialchars($stored, ENT_QUOTES, 'UTF-8') . 'x', $stored), 'the markup in words');
	pg_assert_true(pg_rec_edit_markup_as_words('&lt;p class="a"&gt;A&lt;/p&gt;', '<p class="a">A</p>'), 'quotes as the reader writes them');
	pg_assert_false(pg_rec_edit_markup_as_words('Two hundred singers', $stored), 'the formatting taken off is the person\'s choice');
	pg_assert_false(pg_rec_edit_markup_as_words('', $stored), 'emptied');
	pg_assert_false(pg_rec_edit_markup_as_words('<p>The &lt;p&gt; tag</p>', $stored), 'a formatted text about tags');
	pg_assert_false(pg_rec_edit_markup_as_words('a &lt; b', $stored));
	pg_assert_false(pg_rec_edit_markup_as_words('&lt;p&gt;', 'plain words'), 'a field without tags');
}
