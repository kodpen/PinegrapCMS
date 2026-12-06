<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the kind of a designed form field (form_fields.rules `kind`,
 * includes/fn/custom_form_kind.php) and the "Star rating" field: the kind's
 * one shape, what a field is without one, the rating's options and its
 * answer as plain text.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!function_exists('pg_cf_field_kind')) {
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/custom_form_kind.php');
}

function test_custom_form_rating_kind_clean()
{
	pg_assert_same(array('is' => 'rating', 'count' => 5, 'shape' => 'star'),
		pg_cf_kind_clean(array('is' => 'rating')), 'defaults: five stars');
	pg_assert_same(array('is' => 'rating', 'count' => 7, 'shape' => 'heart'),
		pg_cf_kind_clean(array('is' => 'rating', 'count' => '7', 'shape' => 'heart', 'extra' => 1), 'radio button'),
		'count as text, unknown keys dropped');
	pg_assert_same(3, pg_cf_kind_clean(array('is' => 'rating', 'count' => 1))['count'], 'count at least 3');
	pg_assert_same(10, pg_cf_kind_clean(array('is' => 'rating', 'count' => 40))['count'], 'count at most 10');
	pg_assert_same('star', pg_cf_kind_clean(array('is' => 'rating', 'shape' => 'moon'))['shape'], 'unknown shape is a star');
	pg_assert_same(null, pg_cf_kind_clean(array('is' => 'rating'), 'text box'), 'a rating is a radio group only');
	pg_assert_same(null, pg_cf_kind_clean(array('is' => 'slider')), 'unknown kind');
	pg_assert_same(null, pg_cf_kind_clean('rating'), 'not an array');
	pg_assert_same(null, pg_cf_kind_clean(array('count' => 5)), 'no is');
}

function test_custom_form_rating_field_kind()
{
	pg_assert_same(array('is' => 'rating', 'count' => 4, 'shape' => 'number'),
		pg_cf_field_kind(array('type' => 'radio button', 'rules' => '{"kind":{"is":"rating","count":4,"shape":"number"}}')),
		'kind from stored JSON');
	pg_assert_same(array('is' => 'rating', 'count' => 5, 'shape' => 'star'),
		pg_cf_field_kind(array('type' => 'radio button', 'rules' => array('kind' => array('is' => 'rating')))),
		'kind from an array');
	pg_assert_same(array('is' => 'text box'),
		pg_cf_field_kind(array('type' => 'text box', 'rules' => '{"kind":{"is":"rating"}}')),
		'a kind that does not fit the type is ignored');
	pg_assert_same(array('is' => 'radio button'), pg_cf_field_kind(array('type' => 'radio button', 'rules' => null)), 'no rules');
	pg_assert_same(array('is' => 'radio button'), pg_cf_field_kind(array('type' => 'radio button', 'rules' => 'not json')), 'broken JSON');
	pg_assert_same(array('is' => ''), pg_cf_field_kind(null), 'not a field');
}

function test_custom_form_rating_options()
{
	pg_assert_same(array('1', '2', '3', '4', '5'), pg_cf_rating_options(5), 'the numbers as text');
	pg_assert_same(3, count(pg_cf_rating_options(0)), 'at least 3');
	pg_assert_same(10, count(pg_cf_rating_options(99)), 'at most 10');
}

function test_custom_form_rating_answer_text()
{
	$rating = array('type' => 'radio button', 'rules' => '{"kind":{"is":"rating","count":5}}');
	pg_assert_same('4 / 5', pg_cf_kind_answer_text($rating, '4'), 'a rating shows "4 / 5"');
	pg_assert_same('5 / 5', pg_cf_kind_answer_text($rating, ' 5 '), 'spaces around the number');
	pg_assert_same('6', pg_cf_kind_answer_text($rating, '6'), 'past the count stays as stored');
	pg_assert_same('0', pg_cf_kind_answer_text($rating, '0'), 'zero stays as stored');
	pg_assert_same('', pg_cf_kind_answer_text($rating, ''), 'no answer stays empty');
}

// Parity: a field that is not a rating keeps its answer byte for byte.
function test_custom_form_rating_parity()
{
	$plain = array('type' => 'radio button', 'rules' => '{"shown_when":{"field":"a","answers":["b"]}}');
	pg_assert_same('4', pg_cf_kind_answer_text($plain, '4'), 'a plain radio group');
	pg_assert_same("Line 1\nLine 2", pg_cf_kind_answer_text(array('type' => 'text area', 'rules' => null), "Line 1\nLine 2"), 'a text area');
	pg_assert_same('3', pg_cf_kind_answer_text(array('type' => 'text box', 'rules' => '{"kind":{"is":"rating"}}'), '3'), 'a kind on the wrong type');
}

// ── Wiring: rules, derivation, the site's draw ────────────────────────

// A rating radio of the designer's markup: .btn-check and its label.
function _test_cf_rating_radio($value, $cf = null)
{
	$props = array('tag' => 'input', 'cssClass' => 'btn-check', 'id' => 'r_' . $value, '_attrs' => array(
		array('name' => 'type', 'value' => 'radio'),
		array('name' => 'name', 'value' => 'puan'),
		array('name' => 'value', 'value' => (string)$value),
	));
	if ($cf !== null) $props['_cf'] = $cf;
	return array('type' => 'semantic', 'props' => $props, 'children' => array());
}

function _test_cf_rating_tree($count, $kind)
{
	$kids = array();
	for ($i = 1; $i <= $count; $i++) {
		$kids[] = _test_cf_rating_radio($i, ($i === 1 && $kind !== null) ? array('rules' => array('kind' => $kind)) : null);
		$kids[] = array('type' => 'semantic', 'children' => array(), 'props' => array('tag' => 'label', 'cssClass' => 'btn btn-outline-secondary rounded-circle',
			'text' => (string)$i, '_attrs' => array(array('name' => 'for', 'value' => 'r_' . $i))));
	}
	return array('type' => 'semantic', 'props' => array('tag' => 'fieldset'), 'children' => array(
		array('type' => 'semantic', 'props' => array('tag' => 'legend', 'text' => 'Puan'), 'children' => array()),
		array('type' => 'semantic', 'props' => array('tag' => 'div', 'cssClass' => 'pg-rating',
			'_attrs' => array(array('name' => 'data-pg-rating', 'value' => 'star'))), 'children' => $kids),
	));
}

function test_custom_form_rating_rules_clean_keeps_kind()
{
	pg_assert_same(array('kind' => array('is' => 'rating', 'count' => 6, 'shape' => 'heart')),
		pg_cf_rules_clean(array('kind' => array('is' => 'rating', 'count' => 6, 'shape' => 'heart')), 'radio button'), 'kept on a radio group');
	pg_assert_same(array(), pg_cf_rules_clean(array('kind' => array('is' => 'rating')), 'pick list'), 'dropped elsewhere');
	pg_assert_same('{"kind":{"is":"rating","count":5,"shape":"star"}}',
		pg_cf_rules_json(array('kind' => array('is' => 'rating')), 'radio button'), 'the stored JSON');
}

function test_custom_form_rating_controls_options()
{
	// Three radios drawn, a count of 5: the options are 1 to 5 all the same.
	$fields = _pg_cf_controls(_test_cf_rating_tree(3, array('is' => 'rating', 'count' => 5)), 0);
	pg_assert_same('radio button', $fields['puan']['type']);
	pg_assert_same(array('1', '2', '3', '4', '5'), array_column($fields['puan']['options'], 'value'), 'the numbers 1 to the count');
	pg_assert_same(array('1', '2', '3', '4', '5'), array_column($fields['puan']['options'], 'label'), 'labelled by the number');
	pg_assert_same(array('is' => 'rating', 'count' => 5, 'shape' => 'star'), pg_cf_field_kind($fields['puan']), 'the derived kind');

	// Parity: the same markup without a kind keeps its drawn options.
	$plain = _pg_cf_controls(_test_cf_rating_tree(3, null), 0);
	pg_assert_same(array('1', '2', '3'), array_column($plain['puan']['options'], 'value'), 'a plain radio group');
	pg_assert_same(array(), $plain['puan']['rules'], 'no rules');
}

function test_custom_form_rating_kind_options_default()
{
	$control = array('type' => 'radio button', 'rules' => array('kind' => array('is' => 'rating', 'count' => 3)),
		'options' => array(array('value' => '2', 'default' => true)));
	$out = pg_cf_kind_options($control);
	pg_assert_same(array(false, true, false), array_column($out['options'], 'default'), 'the chosen default kept');
	$other = array('type' => 'radio button', 'rules' => array(), 'options' => array(array('value' => 'x')));
	pg_assert_same($other, pg_cf_kind_options($other), 'a field without a kind unchanged');
}

function test_custom_form_rating_draw_shape()
{
	$tree = _test_cf_rating_tree(5, null);
	$row = $tree['children'][1];
	pg_cf_rating_draw($row, array('puan' => array('type' => 'radio button', 'rules' => '{"kind":{"is":"rating","shape":"heart"}}')));
	pg_assert_same(array(array('name' => 'data-pg-rating', 'value' => 'heart')), $row['props']['_attrs'], 'the stored shape wins');

	$plain = $tree['children'][1];
	pg_cf_rating_draw($plain, array('puan' => array('type' => 'radio button', 'rules' => null)));
	pg_assert_same($tree['children'][1], $plain, 'a field without a kind is left as drawn');

	$other = $tree['children'][0];
	pg_cf_rating_draw($other, array('puan' => array('type' => 'radio button', 'rules' => '{"kind":{"is":"rating"}}')));
	pg_assert_same($tree['children'][0], $other, 'only a pg-rating row');
}

function test_custom_form_rating_assets_once()
{
	$first = pg_cf_rating_assets();
	pg_assert_true(strpos($first, '<style>' . pg_cf_rating_css() . '</style>') === 0, 'the stylesheet first');
	pg_assert_true(strpos($first, '.pg-rating>label') !== false, 'the clearing script');
	pg_assert_same('', pg_cf_rating_assets(), 'once per page');
}

// The canvas draws a rating with the site's stylesheet text.
function test_custom_form_rating_canvas_css_twin()
{
	$js = (string)file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$want = "'" . str_replace('\\', '\\\\', pg_cf_rating_css()) . "',";
	pg_assert_true(strpos($js, $want) !== false, 'IFRAME_CSS carries pg_cf_rating_css()');
	pg_assert_true(strpos($js, "rating:     { label: _sdT('Star rating')") !== false, 'the palette item');
}

function test_custom_form_rating_wiring_sources()
{
	$content = (string)file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/content.php');
	pg_assert_true(strpos($content, "pg_cf_kind_answer_text(\$field, \$field['data'])") !== false, 'record pages and mails show "4 / 5"');
	$widgets = (string)file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets.php');
	pg_assert_true(strpos($widgets, "strpos(\$rendered, 'data-pg-rating=') !== false ? pg_cf_rating_assets()") !== false, 'assets only with a rating');
	$cf = (string)file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/custom_form.php');
	pg_assert_true(strpos($cf, 'pg_cf_rating_draw($tree, $map);') !== false, 'the site draw');
}
