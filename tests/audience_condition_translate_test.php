<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that an audience condition's compared text is a code, never words
 * for the site translation (pg_sw_cond_operand_is_words()): a visitor's
 * device, country, campaign or experiment version reads the same in every
 * language, so a translated compared text would never match it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function _aud_cond_tr_props($token, $op, $value)
{
	return array('text' => 'x',
		'_bindings' => array('show_if' => $token),
		'_bindParams' => array('show_if' => array('op' => $op, 'value' => $value)));
}

function test_audience_condition_compared_code_is_not_words()
{
	$cases = array(
		array('__audience_device', 'eq', 'phone'),
		array('__AUDIENCE_DEVICE', 'neq', 'tablet'),
		array('__audience_country', 'eq', 'TR'),
		array('__audience_utm_source', 'eq', 'newsletter'),
		array('__audience_utm_campaign', 'contains', 'spring sale'),
		array('__audience_experiment_7', 'eq', 'b'),
	);
	foreach ($cases as $c) {
		pg_assert_false(pg_sw_cond_operand_is_words(_aud_cond_tr_props($c[0], $c[1], $c[2])), $c[0] . ' compares a code');
	}
}

function test_audience_condition_plain_value_stays_words()
{
	pg_assert_true(pg_sw_cond_operand_is_words(_aud_cond_tr_props('__product_name', 'eq', 'phone')), 'a plain value is words');
	pg_assert_true(pg_sw_cond_operand_is_words(_aud_cond_tr_props('__audience_devicex', 'eq', 'phone')), 'not an audience token');
}

function test_audience_condition_editor_twin_skips_audience_tokens()
{
	$js = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$at = strpos($js, 'function _sdTrCandidate(');
	pg_assert_true($at !== false, '_sdTrCandidate() is there');
	$end = strpos($js, 'function _sdTrSection(', $at);
	pg_assert_true(strpos(substr($js, $at, $end - $at), '_sdAudienceToken(') !== false,
		'the editor leaves an audience condition out of the translatable texts');
}
