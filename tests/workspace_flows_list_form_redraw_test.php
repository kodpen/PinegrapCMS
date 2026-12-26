<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the List view of Workspace Flows (assets/js/workspace_flow.js):
 * the open box's form is drawn again after a change that adds, removes,
 * shows or hides a field (drawOutlineForm(), called by drawSettings()), once
 * a change, with the focus, the caret, the letters typed, the open folds and
 * the scroll kept. Run under Node with the script's own functions (skipped
 * without Node).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// A function of the canvas script, as written.
function ws_flows_list_form_test_function($name)
{
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow.js'));

	return preg_match('/\n    function ' . preg_quote($name, '/') . '\(.*?\n    \}\n/s', $source, $match) ? $match[0] : '';
}

// The script's functions and $script run under Node; what it printed as
// JSON, null without Node.
function ws_flows_list_form_test_node(array $names, $script)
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

	$body = '';

	foreach ($names as $name) {
		$function = ws_flows_list_form_test_function($name);

		pg_assert_true($function !== '', 'workspace_flow.js has ' . $name . '()');
		$body .= $function;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgwsform');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, $body . $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);
	pg_assert_same(0, $code, 'the Node script runs: ' . implode("\n", array_slice($out, 0, 8)));

	return json_decode(implode("\n", $out), true);
}

// drawSettings() draws the open form before it gives the focus back, so a
// control of the new form is found; a caller that draws the List view itself
// asks for the card alone; the canvas never draws the List view's form.
function test_workspace_flows_list_form_drawn_with_the_settings()
{
	$result = ws_flows_list_form_test_node(array('drawSettings'), <<<'JS'
var told = [];
var classes = { toggle: function () {}, remove: function () {} };
var ui = { side: {}, app: { classList: classes } };
var K = { clear: function () { told.push('card'); } };
var state = null;
function drawOutlineForm() { told.push('form'); }
function refocus() { told.push('focus'); }
function nodeById(id) { return { id: id }; }
function sideNode() { told.push('box'); }
function countShown() { return false; }
function markRunsButton() {}
function told_of(outline, cardOnly, form) {
    told = [];
    state = { outline: outline, selected: { type: 'node', id: 'split_1' }, flow: { id: 7 }, form: form || null };
    drawSettings(cardOnly);
    return told.join(' ');
}
console.log(JSON.stringify([
    told_of(true), told_of(true, true), told_of(false), told_of(true, false, { draw: function () { told.push('own'); } })
]));
JS
	);

	if ($result === null) {
		return;
	}

	pg_assert_same(array('form card focus', 'card focus', 'card box focus', 'own'), $result, 'List view, its card alone, the canvas, a form outside the editor');

	foreach (array('drawAll', 'changed', 'select') as $name) {
		$body = ws_flows_list_form_test_function($name);

		pg_assert_contains('drawOutline();', $body, $name . '() draws the List view');
		pg_assert_contains('drawSettings(true);', $body, $name . '() asks for the card alone beside it');
		pg_assert_false(strpos($body, 'drawSettings();') !== false, $name . '() draws no form twice');
	}

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow.js');

	pg_assert_false(strpos($source, 'keepFocus(drawSettings)') !== false, 'a list that arrives later draws the card alone, never a form being written in');
}

// The form drawn again takes the old one's place; the focus goes back to
// the same control with its caret and letters, else to the box's heading.
function test_workspace_flows_list_form_keeps_the_focus()
{
	$result = ws_flows_list_form_test_node(array('drawOutlineForm', 'foldName', 'formFolds', 'controlName', 'formControls', 'formFocus', 'formRefocus'), <<<'JS'
var window = {};
var document = { activeElement: null, getElementById: function () { return null; } };
function control(tag, attributes, value) {
    var node = {
        tagName: tag, type: attributes.type || '', value: value || '', disabled: !!attributes.disabled, scrollTop: 0, labels: attributes.label ? [{ textContent: attributes.label }] : [], textContent: attributes.text || '',
        selectionStart: 0, selectionEnd: 0,
        getAttribute: function (name) { return attributes[name] || null; },
        focus: function (options) { document.activeElement = node; node.still = !!(options && options.preventScroll); },
        setSelectionRange: function (start, end) { node.selectionStart = start; node.selectionEnd = end; }
    };
    return node;
}
function fold(name, open) { return { open: open, querySelector: function () { return { textContent: name }; } }; }
function formOf(controls, folds) {
    return {
        controls: controls, folds: folds || [],
        contains: function (node) { return controls.indexOf(node) !== -1; },
        querySelectorAll: function (css) { return (css === 'details') ? this.folds : ((css.charAt(0) === '.') ? [] : controls); }
    };
}
var shown = null, next = null, item = { scrollTop: 0, parentNode: { scrollTop: 340, parentNode: null } };
item.replaceChild = function (form, old) { shown = form; form.parentNode = item; item.parentNode.scrollTop = 0; };
var ui = { outlineBox: { querySelector: function () { return shown; } } };
var state = { run: null, refocus: '' };
var open = 'delay_1';
function outlineOpen() { return open; }
function nodeById(id) { return { id: id }; }
function nodeForm() { return next; }
function run(old, active, again, refocus, folds, foldsNext) {
    shown = formOf(old, folds);
    shown.parentNode = item;
    next = formOf(again, foldsNext);
    item.parentNode.scrollTop = 340;
    document.activeElement = active;
    state.refocus = refocus || '';
    drawOutlineForm();
    return again.indexOf(document.activeElement);
}
var out = {};
var mode = function (value) { return control('SELECT', { type: 'select-one', label: 'Wait' }, value); };
var title = function (value) { return control('INPUT', { type: 'text', 'data-refocus': 'title-delay_1' }, value); };
var old = [title('A'), mode('until')];
out.byLabel = [run(old, old[1], [title('A'), control('INPUT', { type: 'text', label: 'Until' }), mode('until')]), document.activeElement.still, state.refocus, item.parentNode.scrollTop];
old = [title('Thank th'), mode('for')];
old[0].selectionStart = 2;
old[0].selectionEnd = 5;
var again = [title('Thank'), mode('for')];
out.typed = [run(old, old[0], again), again[0].value, again[0].selectionStart, again[0].selectionEnd];
var remove = function () { return control('BUTTON', { type: 'button', text: 'Remove' }); };
old = [remove(), remove(), remove()];
out.second = run(old, old[1], [remove(), remove()]);
old = [remove()];
out.gone = [run(old, old[0], [title('')]), state.refocus];
old = [title(''), remove()];
out.asked = [run(old, old[1], [title('')], 'split-arm-add-delay_1'), state.refocus];
var elsewhere = control('INPUT', {});
out.elsewhere = [run([title('')], elsewhere, [title('')]), document.activeElement === elsewhere, state.refocus];
var folds = [fold('Sender', false), fold('Hours', false)];
run([title('')], elsewhere, [title('')], '', [fold('Hours', true), fold('Sender', false)], folds);
out.folds = folds.map(function (one) { return one.open; });
shown = 'kept';
open = '';
drawOutlineForm();
out.none = shown;
console.log(JSON.stringify(out));
JS
	);

	if ($result === null) {
		return;
	}

	pg_assert_same(array(2, true, '', 340), $result['byLabel'], 'the same select by its label, a field shown before it; no scroll');
	pg_assert_same(array(0, 'Thank th', 2, 5), $result['typed'], 'the letters typed and the caret');
	pg_assert_same(1, $result['second'], 'the second of controls named alike');
	pg_assert_same(array(-1, 'outline-open-delay_1'), $result['gone'], 'a control that went leaves the focus to the heading');
	pg_assert_same(array(-1, 'split-arm-add-delay_1 outline-open-delay_1'), $result['asked'], 'a control asked for comes first, the heading after it');
	pg_assert_same(array(-1, true, ''), $result['elsewhere'], 'a focus outside the form stays');
	pg_assert_same(array(false, true), $result['folds'], 'an open fold stays open, by its name');
	pg_assert_same('kept', $result['none'], 'no box open: nothing drawn');
}

// The Wait box's time of day tells its change as the field is left or its
// calendar moved: only the amount's field is drawn again, so the control
// pressed next is still there. A constant's keypad follows its type.
function test_workspace_flows_list_form_changes_in_place()
{
	$delay = ws_flows_list_form_test_function('delayFields');
	$clock = (string) strstr($delay, "dateInput('time'");
	$clock = substr($clock, 0, (int) strpos($clock, "\n        });"));

	$redraw = (string) strstr($delay, 'var redrawAmount = ');
	$redraw = substr($redraw, 0, (int) strpos($redraw, "\n        };"));

	pg_assert_contains('redrawAmount()', $clock, 'the amount\'s field follows the time of day');
	pg_assert_contains('insertBefore(amountField(), before)', $redraw, 'only the amount\'s field is drawn again');
	pg_assert_false(strpos($clock . $redraw, 'drawSettings(') !== false, 'the form is not drawn under the calendar');
	pg_assert_same(2, substr_count(ws_flows_list_form_test_function('constantsFields'), "value.inputMode = (row.type === 'number') ? 'decimal' : 'text';"), 'the keypad follows the type chosen');
}
