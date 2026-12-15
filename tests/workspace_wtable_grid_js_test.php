<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The script that changes a Data table's cells in its grid
 * (assets/js/workspace_wtable_grid.js) in Node: whether a field still
 * holds the value its cell opened with, and the cell Tab and Shift+Tab go
 * to. Skipped where Node cannot run.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Loads the script as a module and answers what $script printed as JSON;
// null without Node.
function workspace_wtable_grid_js_test_node($script)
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

	$file = @tempnam(sys_get_temp_dir(), 'pgwtgridjs');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, 'var G = require(' . json_encode(PG_FUNCTIONS_DIR . '/assets/js/workspace_wtable_grid.js') . ");\n" . $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	return ($code === 0) ? json_decode(implode("\n", $out), true) : null;
}

// A field unchanged sends nothing: spaces around a value do not count, a
// box counts as ticked or not.
function test_workspace_wtable_grid_js_same_value()
{
	$result = workspace_wtable_grid_js_test_node('console.log(JSON.stringify([
	G.sameValue("text", "abc", " abc "),
	G.sameValue("text", "abc", "abd"),
	G.sameValue("text", "", null),
	G.sameValue("number", "1,5", "1,50"),
	G.sameValue("checkbox", "1", "1"),
	G.sameValue("checkbox", "", "0"),
	G.sameValue("checkbox", "", "1"),
	G.sameValue("status", "s1", "")
]));');

	if ($result === null) {
		return;
	}

	pg_assert_same(array(true, false, true, false, true, true, false, false), $result);
}

// Tab goes to the next cell, Shift+Tab to the one before; none past the ends
// or from a cell that is not in the list.
function test_workspace_wtable_grid_js_step()
{
	$result = workspace_wtable_grid_js_test_node('console.log(JSON.stringify([
	G.step(3, 0, 1), G.step(3, 2, 1), G.step(3, 2, -1), G.step(3, 0, -1), G.step(3, -1, 1), G.step(0, 0, 1)
]));');

	if ($result === null) {
		return;
	}

	pg_assert_same(array(1, -1, 1, -1, -1, -1), $result);
}

// A date or date-and-time field the browser cannot read (a date typed in
// part) answers an empty value: it is held back, not saved as an empty cell.
function test_workspace_wtable_grid_js_incomplete()
{
	$result = workspace_wtable_grid_js_test_node('console.log(JSON.stringify(typeof G.incomplete !== "function" ? "missing" : [
	G.incomplete("date", true), G.incomplete("datetime", true), G.incomplete("date", false),
	G.incomplete("datetime", undefined), G.incomplete("text", true)
]));');

	if ($result === null) {
		return;
	}

	pg_assert_same(array(true, true, false, false, false), $result);
}

// Typing kind:id in a picker's search keeps working: the kinds it takes,
// written kind:id or kind #id; anything else is a search.
function test_workspace_wtable_grid_js_typed_link()
{
	$result = workspace_wtable_grid_js_test_node('console.log(JSON.stringify([
	G.typedLink("contact:12", ["contact", "order"]),
	G.typedLink(" Order #7 ", ["contact", "order"]),
	G.typedLink("invoice:3", ["contact"]),
	G.typedLink("invoice:3", []),
	G.typedLink("Ayşe", ["contact"]),
	G.typedLink("contact:0", ["contact"])
]));');

	if ($result === null) {
		return;
	}

	pg_assert_same(array('contact:12', 'order:7', '', 'invoice:3', '', ''), $result);
}

// The people picker's rows: names holding the typed words, case and
// Turkish letters folded, the chosen person first, eight at most.
function test_workspace_wtable_grid_js_match_people()
{
	$result = workspace_wtable_grid_js_test_node('var team = [
	{ id: 1, name: "Ayşe Kaya" }, { id: 2, name: "İlker Şen" }, { id: 3, name: "Can" },
	{ id: 4, name: "a4" }, { id: 5, name: "a5" }, { id: 6, name: "a6" }, { id: 7, name: "a7" }, { id: 8, name: "a8" }, { id: 9, name: "a9" }
];
console.log(JSON.stringify([
	G.matchPeople(team, "ayse", "").map(function (p) { return p.id; }),
	G.matchPeople(team, "ilker", "").map(function (p) { return p.id; }),
	G.matchPeople(team, "", "3").map(function (p) { return p.id; }),
	G.matchPeople(team, "zzz", "").length
]));');

	if ($result === null) {
		return;
	}

	pg_assert_same(array(array(1), array(2), array(3, 1, 2, 4, 5, 6, 7, 8), 0), $result);
}
