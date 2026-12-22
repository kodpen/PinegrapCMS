<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the offer editor's save checks: a percentage with a fraction is
 * refused rather than rounded up, a ladder rung is never dropped (two rungs
 * at one amount and a rung out of range are refused), amounts and counts
 * above what the columns hold are refused, and a message the server sent
 * for a row neither blocks the next save nor outlives the row's edit.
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
require_once(PG_FUNCTIONS_DIR . '/edit_offer_f.php');

function offer_editor_validation_js()
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/offer_editor.js');
}

function test_offer_percent_takes_whole_numbers_only()
{
	pg_assert_same(12, _pg_offer_percent('12'));
	pg_assert_same(12, _pg_offer_percent(12));
	pg_assert_same(12, _pg_offer_percent(12.0), 'a whole float from JSON');
	pg_assert_same(12, _pg_offer_percent('12,0'));
	pg_assert_same(0, _pg_offer_percent(''));
	pg_assert_same(-5, _pg_offer_percent('-5'));
	pg_assert_same(null, _pg_offer_percent('12,5'), 'a fraction is refused, not rounded to 13');
	pg_assert_same(null, _pg_offer_percent(12.5));
	pg_assert_same(null, _pg_offer_percent('abc'));
	pg_assert_same(1000, _pg_offer_percent('99999999999999999999'), 'far-off values are held, then refused as over 100');
}

function test_offer_tiers_keep_every_rung_in_order()
{
	list($tiers, $error) = _pg_offer_clean_tiers(array(
		array('min' => 25000, 'percent' => '10'),
		array('min' => 10000, 'percent' => 5)));
	pg_assert_same('', $error);
	pg_assert_same(array(array('min' => 10000, 'percent' => 5), array('min' => 25000, 'percent' => 10)), $tiers);
}

function test_offer_tiers_refuse_two_rungs_at_one_amount()
{
	list($tiers, $error) = _pg_offer_clean_tiers(array(
		array('min' => '100', 'percent' => '5'),
		array('min' => '100', 'percent' => '13')));
	pg_assert_same(lang('Two tiers cannot start at the same amount.'), $error);
	pg_assert_same(2, count($tiers), 'neither rung is dropped');
}

function test_offer_tiers_refuse_a_bad_percentage()
{
	list(, $error) = _pg_offer_clean_tiers(array(array('min' => '100', 'percent' => '0')));
	pg_assert_same(lang('Please enter a percentage between 1 and 100 for every tier.'), $error);
	list(, $error) = _pg_offer_clean_tiers(array(array('min' => '100', 'percent' => '101')));
	pg_assert_same(lang('Please enter a percentage between 1 and 100 for every tier.'), $error);
	list(, $error) = _pg_offer_clean_tiers(array(array('min' => '100', 'percent' => '12,5')));
	pg_assert_same(lang('Please enter a whole-number percentage.'), $error);
}

function test_offer_tiers_refuse_an_amount_over_the_bound()
{
	list(, $error) = _pg_offer_clean_tiers(array(array('min' => PG_OFFER_MAX_NUMBER + 1, 'percent' => 5)));
	pg_assert_same(_pg_offer_amount_max_error(), $error);
	list(, $error) = _pg_offer_clean_tiers(array(array('min' => PG_OFFER_MAX_NUMBER, 'percent' => 5)));
	pg_assert_same('', $error, 'the bound itself is allowed');
}

function test_offer_validate_checks_upper_bounds()
{
	$src = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_offer_f.php');
	pg_assert_same(2147483647, PG_OFFER_MAX_NUMBER);
	pg_assert_contains("\$errors[\$key . '.amount'] = _pg_offer_amount_max_error();", $src, 'subtotal');
	pg_assert_contains("\$errors[\$key . '.total_limit'] = _pg_offer_number_max_error();", $src, 'total usage limit');
	pg_assert_contains("\$errors[\$key . '.customer_limit'] = _pg_offer_number_max_error();", $src, 'per-customer limit');
	pg_assert_contains("\$errors[\$key . '.value'] = _pg_offer_amount_max_error();", $src, 'an amount result');
	pg_assert_contains("\$errors[\$key . '.value'] = lang('Please enter a whole-number percentage.');", $src, 'a fractional percentage result');
	pg_assert_contains("\$errors[\$key . '.quantity'] = _pg_offer_number_max_error();", $src, 'gift quantity');
	pg_assert_same(false, strpos($src, "(int) round((float) str_replace(',', '.'"), 'no percentage is rounded on save');
}

function test_offer_editor_server_errors_do_not_block_save()
{
	$js = offer_editor_validation_js();
	pg_assert_contains("S.conditions.forEach(function (c) { if (conditionClientError(c)) { n++; } });", $js, 'the count reads only client checks');
	pg_assert_contains("S.actions.forEach(function (a) { if (actionClientError(a)) { n++; } });", $js);
	pg_assert_contains("return conditionClientError(c) || serverRowError('conditions', index);", $js, 'the server message is still shown');
	pg_assert_contains("return actionClientError(a) || serverRowError('actions', index);", $js);
}

function test_offer_editor_row_edit_clears_its_server_error()
{
	$js = offer_editor_validation_js();
	pg_assert_contains("if (/^cond-/.test(on)) { dropRowErrors('conditions', index, on === 'cond-remove'); }", $js);
	pg_assert_contains("if (/^(act|tier)-/.test(on)) { dropRowErrors('actions', index, on === 'act-remove'); }", $js);
	pg_assert_contains("if (removed && n > index) { n--; }", $js, 'later rows keep their own messages after a removal');
	pg_assert_same(3, substr_count($js, 'rowEdited(on, i);'), 'click, change and input handlers');
}

function test_offer_editor_checks_whole_percent_duplicates_and_bounds()
{
	$js = offer_editor_validation_js();
	pg_assert_contains("return isNaN(n) ? 0 : n;", $js, 'a typed fraction is kept, not rounded');
	pg_assert_contains("if (seen[min]) { return L.tierDuplicate; }", $js);
	pg_assert_contains("if (a.unit === 'percent' && !isWhole(a.value)) { return L.percentWhole; }", $js);
	pg_assert_contains("if (a.value < 0) { return L.enterValue; }", $js, 'a negative gift discount is caught before save');
	pg_assert_contains("var MAX_NUMBER = 2147483647;", $js);
	pg_assert_contains("inputmode=\"' + (a.unit === 'amount' ? 'decimal' : 'numeric') + '\"", $js);
}

function test_offer_upsell_distances_are_bounded()
{
	$src = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_offer_f.php');
	pg_assert_contains("\$errors['offer.upsell.trigger_subtotal'] = _pg_offer_amount_max_error();", $src, 'up-sell subtotal');
	pg_assert_contains("\$errors['offer.upsell.trigger_quantity'] = _pg_offer_number_max_error();", $src, 'up-sell quantity');
	$js = offer_editor_validation_js();
	pg_assert_contains("if (upsellSubtotalError()) { n++; }", $js, 'the client blocks the save as well');
	pg_assert_contains("if (upsellQuantityError()) { n++; }", $js);
	pg_assert_contains("serverErrors['offer.upsell.trigger_subtotal']", $js, 'a server message is shown under the box');
	$tpl = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/templates/edit_offer.php');
	pg_assert_contains('id="pg-if-upsell-subtotal-error"', $tpl);
	pg_assert_contains('id="pg-if-upsell-quantity-error"', $tpl);
}

function test_offer_editor_generate_codes_waits_for_a_save()
{
	$js = offer_editor_validation_js();
	pg_assert_contains("function touch() { dirty = true; renderGenerate(); }", $js, 'an edit disables the button at once');
	pg_assert_contains("if (dirty) { toast(L.saveFirstCodes, 'warning'); return; }", $js, 'no silent click');
	pg_assert_same(false, strpos($js, 'placeholder="0.00"'), 'the placeholder follows the decimal separator');
}

function test_offer_editor_names_the_empty_code_under_its_field()
{
	$js = offer_editor_validation_js();
	// The server's own words, handed over by edit_offer.php: no new text.
	$page = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_offer.php');
	pg_assert_contains("'enterCode'              => lang('Please enter an offer code.'),", $page, 'the label is the server\'s message');
	$src = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_offer_f.php');
	pg_assert_contains("\$errors['offer.code'] = lang('Please enter an offer code.');", $src, 'the same words _pg_offer_validate() refuses with');

	// By state: a server message first, else the empty code's line, else nothing.
	pg_assert_contains("return serverErrors['offer.code'] || (S.offer.code.trim() ? '' : L.enterCode);", $js, 'empty, typed and a server message');
	pg_assert_contains("field.setAttribute('aria-invalid', message ? 'true' : 'false');", $js, 'the field says it is invalid');
	pg_assert_contains("case 'code':\n                S.offer.code = el.value; touch();\n                delete serverErrors['offer.code'];\n                renderCodeError();", $js, 'typing drops the server message and redraws the line');
	pg_assert_same(false, strpos($js, "var ce = $('#pg-if-code-error')"), 'the server message goes through the same line');
	pg_assert_contains("if (!S.offer.code.trim()) { n++; }", $js, 'the button\'s count is unchanged');

	$tpl = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/templates/edit_offer.php');
	pg_assert_contains('id="pg-if-code" maxlength="50" data-on="code" aria-describedby="pg-if-code-error"', $tpl, 'the field names its line');
	pg_assert_contains('<div class="pg-field-help pg-field-error d-none" id="pg-if-code-error"></div>', $tpl, 'the look\'s field-error place');
}

function test_offer_editor_template_over_another_keeps_the_offer_fields()
{
	$js = offer_editor_validation_js();
	// A template replaces the rows only: the code, the message and the
	// options are never written by quickStart().
	pg_assert_contains("S.conditions = [];\n        S.actions = [];", $js, 'the rows of the template before go');
	pg_assert_contains("dropListErrors();", $js, 'and their server messages with them');
	$start = strpos($js, 'function quickStart(key) {');
	$end = strpos($js, 'function generateKeyCodes(');
	pg_assert_true($start !== false && $end > $start, 'quickStart() is found');
	$body = substr($js, $start, $end - $start);
	foreach (array('S.offer.code =', 'S.offer.description =', 'S.offer.period =', 'S.offer.upsell', 'S.offer.scope =', 'S.offer.only_apply_best_offer', 'S.offer.multiple_recipients', 'S.offer.start_date', 'S.offer.end_date', 'S.offer.enabled =') as $field) {
		pg_assert_same(false, strpos($body, $field), 'a template keeps ' . $field);
	}

	// Rows in the offer: the panel's confirm asks first; none: at once.
	pg_assert_contains("if (!S.conditions.length && !S.actions.length) { quickStart(key); return; }", $js);
	pg_assert_contains("window.pgConfirm({ look: 'a', afterClose: true, title: L.templateReplaceTitle, message: L.templateReplaceMessage, confirmText: L.templateReplaceButton, cancelText: L.cancelButton, variant: 'primary' })", $js);

	// The choice stays reachable on an offer not saved yet, never on a saved one.
	pg_assert_contains("show($('#pg-if-quick'), isNew && (quickOpen || !folded));", $js);
	pg_assert_contains("show($('#pg-if-quick-again'), isNew && !quickOpen && folded);", $js);
	$tpl = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/templates/edit_offer.php');
	pg_assert_contains('data-on="quick-again"', $tpl, 'the quiet row');
	pg_assert_contains("lang('Start from another template')", $tpl);
}

function test_offer_editor_new_key_codes_have_a_copy_button()
{
	$tpl = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/templates/edit_offer.php');
	pg_assert_contains("pg_copy_button('', lang('Copy the codes'), 'pg-if-keycodes-list', true)", $tpl, 'the look\'s Copy button beside the box');
	$html = pg_copy_button('', 'Copy the codes', 'pg-if-keycodes-list', true);
	pg_assert_contains('data-pg-copy="" data-pg-copy-source="pg-if-keycodes-list" data-pg-copy-field', $html, 'it copies the box\'s lines at the press');
	pg_assert_same('', pg_copy_button('', 'Copy'), 'nothing to copy and no field: no button');
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/backend.src.js');
	pg_assert_contains("var text = (field && button.hasAttribute('data-pg-copy-field')) ? field.value : (button.getAttribute('data-pg-copy') || '');", $js);
	pg_assert_contains("if (source && /^(INPUT|TEXTAREA)$/.test(source.tagName)) {\n            source.focus();\n            source.select();", $js, 'a refusal selects the box');
}

function test_offer_editor_confirms_use_the_panel_look()
{
	$js = offer_editor_validation_js();
	pg_assert_contains("window.pgConfirm({ look: 'a', afterClose: true, title: L.keyCodesDeleteTitle,", $js);
	pg_assert_contains("window.pgConfirm({ look: 'a', afterClose: true, title: L.deleteTitle,", $js);
}

function test_offer_editor_date_edit_clears_the_server_date_message()
{
	$js = offer_editor_validation_js();
	// The server's "Please enter a start date and an end date." stays under
	// the dates only until they are edited or the period changes; before, it
	// stayed until the next save, under an Open-ended offer too.
	pg_assert_contains("function datesEdited() { delete serverErrors['offer.dates']; touch(); }", $js);
	pg_assert_contains("S.offer.period = el.getAttribute('data-period'); datesEdited(); render(); break;", $js, 'the period buttons');
	pg_assert_same(2, substr_count($js, "S.offer.start_date = displayToIso(el.value); datesEdited();"), 'start: change and input');
	pg_assert_same(2, substr_count($js, "S.offer.end_date = displayToIso(el.value); datesEdited();"), 'end: change and input');
}

function test_offer_editor_refuses_a_date_the_calendar_has_not()
{
	$js = offer_editor_validation_js();
	// "31/2/2026" read as 2026-02-31 left the button at "Create" and the
	// server refused it; a day the month does not have now reads as no date,
	// so the dates' own line asks for it before the save.
	$start = strpos($js, 'function displayToIso(text) {');
	$end = strpos($js, 'function icon(name)');
	pg_assert_true($start !== false && $end > $start, 'displayToIso() is found');
	$body = substr($js, $start, $end - $start);
	pg_assert_contains("var probe = new Date(Date.UTC(+y, +mo - 1, +d));", $body);
	pg_assert_contains("if (probe.getUTCFullYear() !== +y || probe.getUTCMonth() !== +mo - 1 || probe.getUTCDate() !== +d) { return ''; }", $body);
}
