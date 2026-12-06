<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the "Scale question" form field (form_fields.rules `kind` =
 * scale, includes/fn/custom_form_kind.php): the kind's one shape, its
 * numbers as the field's options, its answer as plain text, the stylesheet
 * shared with the designer's canvas, and that a field without it is
 * unchanged.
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

function test_custom_form_scale_kind_clean()
{
	pg_assert_same(array('is' => 'scale', 'from' => 0, 'to' => 10, 'left' => '', 'right' => ''),
		pg_cf_kind_clean(array('is' => 'scale')), 'defaults: 0 to 10');
	pg_assert_same(array('is' => 'scale', 'from' => 1, 'to' => 7, 'left' => 'Bad', 'right' => 'Good'),
		pg_cf_kind_clean(array('is' => 'scale', 'from' => '1', 'to' => '7', 'left' => ' Bad ', 'right' => 'Good', 'x' => 1), 'radio button'),
		'numbers as text, unknown keys dropped');
	pg_assert_same(0, pg_cf_kind_clean(array('is' => 'scale', 'from' => 3))['from'], 'From is 0 or 1');
	pg_assert_same(5, pg_cf_kind_clean(array('is' => 'scale', 'to' => 2))['to'], 'To at least 5');
	pg_assert_same(10, pg_cf_kind_clean(array('is' => 'scale', 'to' => 99))['to'], 'To at most 10');
	pg_assert_same(null, pg_cf_kind_clean(array('is' => 'scale'), 'check box'), 'a scale is a radio group only');
}

function test_custom_form_scale_end_clean()
{
	pg_assert_same('Not at all', pg_cf_scale_end_clean("  Not <b>at</b>\n all "), 'plain, one line');
	pg_assert_same(80, mb_strlen(pg_cf_scale_end_clean(str_repeat('ş', 120)), 'UTF-8'), 'at most 80 characters');
	pg_assert_same('', pg_cf_scale_end_clean(array('x')), 'not a text');
}

function test_custom_form_scale_numbers()
{
	pg_assert_same(array('0', '1', '2', '3', '4', '5', '6', '7', '8', '9', '10'),
		pg_cf_kind_numbers(pg_cf_kind_clean(array('is' => 'scale'))), 'eleven numbers 0 to 10');
	pg_assert_same(array('1', '2', '3', '4', '5'),
		pg_cf_kind_numbers(pg_cf_kind_clean(array('is' => 'scale', 'from' => 1, 'to' => 5))), '1 to 5');
	pg_assert_same(array('1', '2', '3'), pg_cf_kind_numbers(pg_cf_kind_clean(array('is' => 'rating', 'count' => 3))), 'a rating');
	pg_assert_same(array(), pg_cf_kind_numbers(array('is' => 'radio button')), 'no kind');
}

function test_custom_form_scale_answer_text()
{
	$scale = array('type' => 'radio button', 'rules' => '{"kind":{"is":"scale","from":0,"to":10}}');
	pg_assert_same('7 / 10', pg_cf_kind_answer_text($scale, '7'), 'a scale shows "7 / 10"');
	pg_assert_same('0 / 10', pg_cf_kind_answer_text($scale, '0'), 'zero is an answer of a 0 scale');
	pg_assert_same('11', pg_cf_kind_answer_text($scale, '11'), 'past To stays as stored');
	pg_assert_same('', pg_cf_kind_answer_text($scale, ''), 'no answer stays empty');
	$one = array('type' => 'radio button', 'rules' => '{"kind":{"is":"scale","from":1,"to":5}}');
	pg_assert_same('0', pg_cf_kind_answer_text($one, '0'), 'zero stays on a scale from 1');
	pg_assert_same('5 / 5', pg_cf_kind_answer_text($one, '5'), 'the last number');
}

// A scale's radio group as the designer draws it: 0 to $last, the kind on
// the first radio.
function _test_cf_scale_tree($last, $kind)
{
	$kids = array();
	for ($i = 0; $i <= $last; $i++) {
		$props = array('tag' => 'input', 'cssClass' => 'btn-check', 'id' => 's_' . $i, '_attrs' => array(
			array('name' => 'type', 'value' => 'radio'),
			array('name' => 'name', 'value' => 'olcek'),
			array('name' => 'value', 'value' => (string)$i),
		));
		if ($i === 0 && $kind !== null) $props['_cf'] = array('rules' => array('kind' => $kind));
		$kids[] = array('type' => 'semantic', 'props' => $props, 'children' => array());
		$kids[] = array('type' => 'semantic', 'children' => array(), 'props' => array('tag' => 'label', 'cssClass' => 'btn btn-outline-primary',
			'text' => (string)$i, '_attrs' => array(array('name' => 'for', 'value' => 's_' . $i))));
	}
	return array('type' => 'semantic', 'props' => array('tag' => 'fieldset'), 'children' => array(
		array('type' => 'semantic', 'props' => array('tag' => 'legend', 'text' => 'Olcek'), 'children' => array()),
		array('type' => 'semantic', 'props' => array('tag' => 'div', 'cssClass' => 'pg-scale',
			'_attrs' => array(array('name' => 'data-pg-scale', 'value' => ''))), 'children' => $kids),
	));
}

function test_custom_form_scale_controls_options()
{
	// Four radios drawn, a kind of 1 to 6: the options are 1 to 6 all the same.
	$fields = _pg_cf_controls(_test_cf_scale_tree(3, array('is' => 'scale', 'from' => 1, 'to' => 6, 'left' => 'A', 'right' => 'B')), 0);
	pg_assert_same('radio button', $fields['olcek']['type']);
	pg_assert_same(array('1', '2', '3', '4', '5', '6'), array_column($fields['olcek']['options'], 'value'), 'From to To');
	pg_assert_same(array('is' => 'scale', 'from' => 1, 'to' => 6, 'left' => 'A', 'right' => 'B'), pg_cf_field_kind($fields['olcek']), 'the derived kind');
	pg_assert_same('{"kind":{"is":"scale","from":1,"to":6,"left":"A","right":"B"}}',
		pg_cf_rules_json($fields['olcek']['rules'], 'radio button'), 'the stored JSON');

	// Parity: the same markup without a kind keeps its drawn options.
	$plain = _pg_cf_controls(_test_cf_scale_tree(3, null), 0);
	pg_assert_same(array('0', '1', '2', '3'), array_column($plain['olcek']['options'], 'value'), 'a plain radio group');
	pg_assert_same(array(), $plain['olcek']['rules'], 'no rules');
}

function test_custom_form_scale_kind_options_default()
{
	$control = array('type' => 'radio button', 'rules' => array('kind' => array('is' => 'scale', 'to' => 5)),
		'options' => array(array('value' => '3', 'default' => true)));
	$out = pg_cf_kind_options($control);
	pg_assert_same(array(false, false, false, true, false, false), array_column($out['options'], 'default'), 'the chosen default kept');
}

function test_custom_form_scale_assets_once()
{
	pg_assert_same('<style>' . pg_cf_scale_css() . '</style>', pg_cf_scale_assets(), 'the stylesheet, no script');
	pg_assert_same('', pg_cf_scale_assets(), 'once per page');
}

// The canvas draws a scale with the site's stylesheet text; the palette
// item and the site's asset hook are in place.
function test_custom_form_scale_wiring_sources()
{
	$js = (string)file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	pg_assert_true(strpos($js, "'" . pg_cf_scale_css() . "',") !== false, 'IFRAME_CSS carries pg_cf_scale_css()');
	pg_assert_true(strpos($js, "scale:      { label: _sdT('Scale question')") !== false, 'the palette item');
	pg_assert_true(strpos($js, "'radiogroup', 'rating', 'scale',") !== false, 'in the palette order');
	$widgets = (string)file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets.php');
	pg_assert_true(strpos($widgets, "strpos(\$rendered, 'data-pg-scale') !== false ? pg_cf_scale_assets()") !== false, 'assets only with a scale');
}
