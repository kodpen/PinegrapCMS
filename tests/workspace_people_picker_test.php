<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Workspace people picker (peoplePicker() in workspace.js): a
 * list of rows with a search over eight people, Turkish letters folded, the
 * people chosen as it opens standing first, a row's department, the
 * strings it shows and its recipe on the Design examples screen. The Node
 * parts are skipped where Node cannot run.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The source of a file under pinegrap/.
function workspace_people_picker_test_source($path = 'assets/js/workspace.js')
{
	return str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $path));
}

// One "function name(" of workspace.js up to the closing brace at its own
// indent; '' when it is not there.
function workspace_people_picker_test_function($name)
{
	return preg_match('/\n    function ' . $name . '\([^)]*\) \{\n.*?\n    \}\n/s', workspace_people_picker_test_source(), $match) ? $match[0] : '';
}

// Runs a script with Node and answers what it printed as JSON; null without
// Node.
function workspace_people_picker_test_node($script)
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

	$file = @tempnam(sys_get_temp_dir(), 'pgpeoplejs');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	return ($code === 0) ? json_decode(implode("\n", $out), true) : null;
}

function test_workspace_people_picker_search_folds_turkish_letters()
{
	$fold = workspace_people_picker_test_function('peopleFold');
	$match = workspace_people_picker_test_function('peopleMatch');

	pg_assert_true($fold !== '', 'peopleFold() is in workspace.js');
	pg_assert_true($match !== '', 'peopleMatch() is in workspace.js');

	$result = workspace_people_picker_test_node($fold . $match . '
console.log(JSON.stringify({
	dotted: peopleMatch("İlker Şen", "il"),
	dotless: peopleMatch("Işık Kaya", "isi"),
	dotlessTyped: peopleMatch("Ilgın Ak", "ılg"),
	small: peopleMatch("Ayşe Demir", "AY"),
	inside: peopleMatch("Mehmet Kaya", "ay"),
	mark: peopleMatch("Deniz Şahin", "sah"),
	none: peopleMatch("Ayşe Demir", "xyz"),
	empty: peopleMatch("Ayşe Demir", ""),
	length: [peopleFold("İIışÇ").length, peopleFold("İIışÇ")]
}));');

	if ($result === null) {
		return;
	}

	pg_assert_same(0, $result['dotted'], 'a small i finds a dotted capital İ');
	pg_assert_same(0, $result['dotless'], 'i finds a dotless ı and a capital I');
	pg_assert_same(0, $result['dotlessTyped'], 'a typed ı finds a capital I');
	pg_assert_same(0, $result['small'], 'case does not count');
	pg_assert_same(8, $result['inside'], 'a match inside the name gives where it starts');
	pg_assert_same(6, $result['mark'], 's finds ş');
	pg_assert_same(-1, $result['none'], 'nobody matches');
	pg_assert_same(0, $result['empty'], 'an empty search matches everybody');
	pg_assert_same(array(5, 'iiisc'), $result['length'], 'one letter folds to one letter, so the match marks the right letters');
}

function test_workspace_people_picker_order_and_department()
{
	$order = workspace_people_picker_test_function('peopleOrder');
	$department = workspace_people_picker_test_function('peopleDepartment');

	pg_assert_true($order !== '', 'peopleOrder() is in workspace.js');
	pg_assert_true($department !== '', 'peopleDepartment() is in workspace.js');

	$result = workspace_people_picker_test_node($order . $department . '
var people = [{ id: 1, name: "Ayşe" }, { id: 2, name: "Burak" }, { id: 3, name: "Canan" }, { id: 4, name: "Deniz" }];
var departments = [{ id: 9, name: "Sales", members: [3, 1] }, { id: 8, name: "Stock", members: [3] }];
function ids(list) { return list.map(function (member) { return member.id; }); }
console.log(JSON.stringify({
	plain: ids(peopleOrder(people, [], null)),
	chosen: ids(peopleOrder(people, [4, 2], null)),
	allowed: ids(peopleOrder(people, [3], [1, 3, 4])),
	first: peopleDepartment(3, departments),
	one: peopleDepartment(1, departments),
	none: peopleDepartment(2, departments),
	noList: peopleDepartment(2, null)
}));');

	if ($result === null) {
		return;
	}

	pg_assert_same(array(1, 2, 3, 4), $result['plain'], 'by name, as the team list gives them');
	pg_assert_same(array(2, 4, 1, 3), $result['chosen'], 'the people chosen as it opens stand first, then the rest by name');
	pg_assert_same(array(3, 1, 4), $result['allowed'], 'only the people the caller allows');
	pg_assert_same('Sales', $result['first'], 'the first department holding the person');
	pg_assert_same('Sales', $result['one'], 'a department of one');
	pg_assert_same('', $result['none'], 'nothing for a person in no department');
	pg_assert_same('', $result['noList'], 'nothing without departments');
}

function test_workspace_people_picker_rows_keys_and_callers()
{
	$picker = workspace_people_picker_test_function('peoplePicker');

	pg_assert_true($picker !== '', 'peoplePicker() is in workspace.js');
	pg_assert_contains("el('div', 'ws-people-select ws-pp')", $picker, 'the box keeps its class for the refused state');
	pg_assert_contains("setAttribute('role', 'group')", $picker, 'the box stays a group');
	pg_assert_contains("setAttribute('role', 'checkbox')", $picker, 'each row is a checkbox');
	pg_assert_contains("setAttribute('aria-checked'", $picker, 'with its state');
	pg_assert_contains('list.length > 8', $picker, 'a search only above eight people');
	pg_assert_contains("'ArrowDown'", $picker, 'Down walks the rows');
	pg_assert_contains("'Escape'", $picker, 'Esc clears the search');
	pg_assert_contains('box.value = function', $picker, 'value() stays');
	pg_assert_contains('box.set = function', $picker, 'set() stays');
	pg_assert_contains("new Event('change')", $picker, 'the change event stays');
	pg_assert_contains("avatar(member, '24px', true)", $picker, 'the face with its presence dot');

	// A read-only task turns its rows off as it turned the pills off.
	pg_assert_contains("'input, textarea, select, .ws-person-toggle, .ws-pp-row, .ws-pp-chip button'", workspace_people_picker_test_source(), 'a read-only task turns the rows and chips off');

	$css = workspace_people_picker_test_source('assets/css/backend.src.css');

	pg_assert_true((bool) preg_match('/\n\.ws-pp \{[^}]*flex: none;/', $css), 'the box never shrinks in a drawer');
	pg_assert_true((bool) preg_match('/\n\.ws-pp-list \{[^}]*max-height: 248px;[^}]*overflow-y: auto;/', $css), 'six rows, then it scrolls inside');
	pg_assert_true((bool) preg_match('/\n\.ws-pp-row \{[^}]*height: 40px;/', $css), 'a row is 40 px high');
}

// A chip's cross taken by the keyboard keeps the focus in the picker: on
// the chip that takes its place, the one before it, or the search. The chips
// are drawn again on each turn, so the pressed button leaves the page and
// the focus fell to the page's body.
function test_workspace_people_picker_chip_out_keeps_focus()
{
	$picker = workspace_people_picker_test_function('peoplePicker');

	pg_assert_true($picker !== '', 'peoplePicker() is in workspace.js');
	pg_assert_contains('function chipOut(', $picker, 'a chip\'s cross has its own handler');
	pg_assert_contains("out.addEventListener('click', function () { chipOut(row, out); });", $picker, 'the cross takes the person out through it');
	pg_assert_true((bool) preg_match('/function chipOut\([^)]*\) \{.*?\.focus\(\).*?search\.focus\(\)/s', $picker), 'the focus goes to the next chip\'s cross, else the search');
}

function test_workspace_people_picker_strings_and_recipe()
{
	$strings = workspace_people_picker_test_source('includes/workspace/screen.php');

	foreach (array("'pp_search'", "'pp_selected'", "'pp_none'", "'pp_more'", "'pp_take_out'", "'pp_clear'") as $key) {
		pg_assert_contains($key, $strings, 'the picker has its text ' . $key);
	}

	$recipe = workspace_people_picker_test_source('includes/fn/look_examples.php');

	pg_assert_contains("'pattern-people-picker'", $recipe, 'a "People picker" recipe on the Design examples screen');
	pg_assert_contains('pg_look_examples_people_picker_pattern($p)', $recipe, 'drawn among the patterns');
}
