<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The question before a bulk action of a list names how many rows are
 * selected. The list table driver writes the number for every list, on the
 * press, so a screen that words its question again meanwhile (Submitted
 * forms, for the rows that go with a form) keeps its own words. Skipped
 * where Node cannot run.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_table.php');
require_once(__DIR__ . '/list_table_js_test.php');

function test_list_question_names_the_selected_rows()
{
	$result = list_table_js_test_node(<<<'JS'
var document = { documentElement: { lang: 'en' } };
var attributes = { 'data-confirm-content': 'Selected contacts go.' }, out = {};
var button = {
    getAttribute: function (name) { return attributes[name]; },
    setAttribute: function (name, value) { attributes[name] = value; }
};
var list = { total: 1200, selection: new T.Selection(), texts: { question: 'Rows selected: %n' } };
function press() { T.Driver.prototype.countQuestion.call(list, button); return attributes['data-confirm-content']; }

list.selection.selectIds(['1', '2', '3']); out.three = press();
out.again = press();
list.selection.toggle('2'); out.two = press();
list.selection.selectAll(1700000000, 41); out.all = press();
list.selection.toggle('7'); out.except = press();
attributes['data-confirm-content'] = 'Selected forms go. 4 rows go with them.'; out.reworded = press();
list.selection.clear(); out.none = press();
console.log(JSON.stringify(out));
JS
	);

	if ($result === null) {
		return;
	}

	pg_assert_same('Selected contacts go. Rows selected: 3', $result['three']);
	pg_assert_same($result['three'], $result['again'], 'a second press does not count twice');
	pg_assert_same('Selected contacts go. Rows selected: 2', $result['two'], 'the number follows the selection');
	pg_assert_same('Selected contacts go. Rows selected: 1,200', $result['all'], 'Select all stands for the rows counted');
	pg_assert_same('Selected contacts go. Rows selected: 1,199', $result['except'], 'less the rows left out');
	pg_assert_same('Selected forms go. 4 rows go with them. Rows selected: 1,199', $result['reworded'], 'the words of the screen stay');
	pg_assert_same('Selected forms go. 4 rows go with them.', $result['none']);
}

function test_list_question_is_counted_before_it_is_asked()
{
	$result = list_table_js_test_node(<<<'JS'
var heard = null, counted = [];
var button = { name: 'delete' };
var actions = { addEventListener: function (type, run, capture) { heard = { type: type, run: run, capture: capture }; } };
T.Driver.prototype.watchQuestions.call({ countQuestion: function (control) { counted.push(control.name); } }, actions);
heard.run({ target: { closest: function () { return button; } } });
heard.run({ target: { closest: function () { return null; } } });
console.log(JSON.stringify({ type: heard.type, capture: heard.capture, counted: counted }));
JS
	);

	if ($result === null) {
		return;
	}

	pg_assert_same(array('type' => 'click', 'capture' => true, 'counted' => array('delete')), $result, 'on the way down, before the handler that asks');
	pg_assert_contains('%n', pg_list_table_texts()['question'] ?? '');
}
